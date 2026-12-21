<?php
declare(strict_types=1);

namespace Sup\Ops;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\Maintenance;
use Sup\Core\Throttle;

/**
 * Plánované úlohy (převzato z 0.21). Spouští je cron hostingu (php app/cli.php cron, nebo adresa cron.php?key=…), tlačítko
 * v Provozu, a když cron nastavený není, i náhradně po požadavku přihlášeného uživatele (nejvýš 1× za hodinu).
 * Každý běh: úklid (relace, limity pokusů, staré dočasné soubory). Denně (aspoň 20 h od posledního denního běhu): přepočet seriálů,
 * nasazení z rankingu, archivace proběhlých závodů (je-li zapnutá), záloha databáze s rotací, zkrácení logu, optimalizace databáze.
 * Během údržby se nespouští.
 */
final class Cron
{
    public const SETTINGS = [
        'backup_auto' => true,         // denní automatická záloha
        'backup_keep' => 14,           // kolik automatických záloh ponechat
        'auto_archive_days' => 0,      // archivovat proběhlé závody po N dnech (0 = ne)
        'cron_lazy' => true,           // náhradní spouštění bez cronu hostingu
        'notif_daily_hour' => 18,      // 2.9.7: hodina denních souhrnů (pořadatel, trenér, správce)
    ];
    public const TASKS = ['cleanup', 'notify', 'series', 'seeding', 'archive', 'backup', 'logs', 'optimize'];
    private const DAILY_GAP = 20 * 3600;
    private const LAZY_GAP = 3600;

    /** @return array{backup_auto: bool, backup_keep: int, auto_archive_days: int, cron_lazy: bool} */
    public static function settings(): array
    {
        $s = (array)Config::get('ops', []);
        $out = [];
        foreach (self::SETTINGS as $k => $def) $out[$k] = isset($s[$k]) ? (is_bool($def) ? (bool)$s[$k] : (int)$s[$k]) : $def;
        return $out;
    }

    /** Klíč do adresy cron.php (odvozený z tajného klíče instalace). */
    public static function key(): string { return substr(Config::sign('cron'), 0, 24); }

    /**
     * Spustí úlohy. $source: cli | web | lazy | manual. $daily: null = podle času, true = vynutit denní úlohy, false = jen průběžné.
     * @return array{ok: bool, skipped: string, daily: bool, report: array<string, array{ok: bool, msg: string}>}
     */
    public static function run(string $source, ?bool $daily = null): array
    {
        if (!Db::exists()) return ['ok' => false, 'skipped' => 'no-data', 'daily' => false, 'report' => []];
        if (Maintenance::on()) return ['ok' => false, 'skipped' => 'maintenance', 'daily' => false, 'report' => []];
        $lock = fopen(DATA_DIR . '/cron.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return ['ok' => false, 'skipped' => 'running', 'daily' => false, 'report' => []];
        @set_time_limit(300);
        $now = time();
        $daily ??= $now - (int)Config::get('cron_last_daily', 0) >= self::DAILY_GAP;
        Db::insert('cron_runs', ['started_at' => $now, 'source' => $source, 'daily' => $daily ? 1 : 0]);
        $runId = (int)Db::val('SELECT last_insert_rowid()');
        Config::set('cron_last', $now);
        Config::set('cron_last_source', $source);
        $tasks = ['cleanup' => [self::class, 'cleanup'], 'notify' => [\Sup\Domain\Notify::class, 'cron']];   // 2.9.6: upozornění (připomenutí, výsledky, fronta)
        if ($daily) $tasks += ['series' => [self::class, 'series'], 'seeding' => [self::class, 'seeding'], 'archive' => [self::class, 'archive'],
            'backup' => [self::class, 'backup'], 'logs' => [self::class, 'logs'], 'optimize' => [self::class, 'optimize']];
        $report = []; $ok = true;
        foreach ($tasks as $name => $fn) {
            try {
                $report[$name] = ['ok' => true, 'msg' => (string)$fn()];
            } catch (\Throwable $e) {
                $ok = false;
                $report[$name] = ['ok' => false, 'msg' => $e->getMessage()];
                try { \Sup\Domain\Notify::admins('admin_ops', ["Plánovaná úloha selhala: $name", mb_substr($e->getMessage(), 0, 300)], ["Scheduled task failed: $name", mb_substr($e->getMessage(), 0, 300)],
                    \Sup\Domain\Notify::adminUrl('ops'), 'ops:' . $name . ':' . date('Y-m-d')); } catch (\Throwable) { }   // 2.9.7
                @file_put_contents(DATA_DIR . '/error.log', date('c') . " cron/$name: " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n", FILE_APPEND | LOCK_EX);
            }
        }
        Db::update('cron_runs', ['finished_at' => time(), 'ok' => $ok ? 1 : 0, 'report' => json_encode($report, JSON_UNESCAPED_UNICODE)], 'id = ?', [$runId]);
        if ($daily) Config::set('cron_last_daily', $now);
        Db::exec('DELETE FROM cron_runs WHERE id <= ?', [$runId - 200]);
        flock($lock, LOCK_UN);
        fclose($lock);
        return ['ok' => $ok, 'skipped' => '', 'daily' => $daily, 'report' => $report];
    }

    /** Je čas na náhradní spuštění? */
    public static function lazyDue(): bool
    {
        try {
            return self::settings()['cron_lazy'] && !Maintenance::on() && time() - (int)Config::get('cron_last', 0) >= self::LAZY_GAP;
        } catch (\Throwable) { return false; }
    }

    /** Den závodu (závod dnes nebo měřený): náhradní spuštění pak vynechá denní úlohy, ať nebrzdí zápisy. */
    public static function raceDay(): bool
    {
        $d = date('Y-m-d');
        return (bool)Db::val("SELECT 1 FROM races WHERE external = 0 AND (status = 'live' OR (status <> 'archive' AND date_from <= ? AND COALESCE(date_to, date_from) >= ?)) LIMIT 1", [$d, $d]);
    }

    /** Náhradní spuštění po odeslané odpovědi (Kernel::serve), když cron dlouho neběžel. */
    public static function lazy(): void
    {
        try {
            if (!self::lazyDue()) return;
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
            else return;   // bez uzavření odpovědi by uživatel čekal na úlohy
            self::run('lazy', self::raceDay() ? false : null);
        } catch (\Throwable $e) {
            @file_put_contents(DATA_DIR . '/error.log', date('c') . ' cron/lazy: ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
        }
    }

    // ---------- úlohy ----------

    public static function cleanup(): string
    {
        $sess = (int)Db::val('SELECT COUNT(*) FROM sessions WHERE expires_at < ?', [time()]);
        Auth::prune();
        Throttle::prune();
        $files = 0;
        foreach (glob(DATA_DIR . '/cache/*.json') ?: [] as $f) if (filemtime($f) < time() - 2 * 86400 && @unlink($f)) $files++;
        foreach (glob(Backup::dir() . '/restore-*.sqlite*') ?: [] as $f) if (filemtime($f) < time() - 3600) @unlink($f);
        foreach (glob(Backup::dir() . '/*.tmp*') ?: [] as $f) if (filemtime($f) < time() - 3600) @unlink($f);
        return "relací: $sess, cache: $files";
    }

    public static function series(): string
    {
        $out = [];
        foreach (Db::all("SELECT id, name, year FROM series WHERE status = 'active' ORDER BY year DESC, name") as $s)
            $out[] = $s['name'] . ' ' . $s['year'] . ': ' . (\Sup\Fed\Series::recalc($s['id'])['results'] ?? 0);
        return $out ? implode(', ', $out) : 'žádný aktivní seriál';
    }

    public static function seeding(): string
    {
        $n = (int)Db::val("SELECT COUNT(*) FROM races WHERE external = 0 AND status <> 'archive' AND date_from >= ?", [date('Y-m-d')]);
        \Sup\Fed\Seeding::upcoming();
        return 'nadcházejících závodů: ' . $n;
    }

    public static function archive(): string
    {
        $days = (int)self::settings()['auto_archive_days'];
        if ($days <= 0) return 'vypnuto';
        $limit = date('Y-m-d', time() - $days * 86400);
        $n = 0;
        foreach (Db::all("SELECT id FROM races WHERE status <> 'archive' AND lock_device IS NULL AND COALESCE(date_to, date_from) < ?", [$limit]) as $r) {
            Db::exec("UPDATE races SET status = 'archive', updated_at = ?, rev = rev + 1 WHERE id = ?", [time(), $r['id']]);
            Audit::log('race.archive', $r['id'], ['how' => 'auto', 'days' => $days], $r['id']);
            $n++;
        }
        return "archivováno: $n";
    }

    public static function backup(): string
    {
        $s = self::settings();
        if (!$s['backup_auto']) return 'vypnuto';
        $b = Backup::create('auto');
        $del = Backup::rotate((int)$s['backup_keep']);
        return $b['name'] . ' (' . max(1, (int)round($b['size'] / 1024)) . ' kB)' . ($del ? ", smazáno starých: $del" : '');
    }

    /** Log nad 2 MB se přesune do .1 (předchozí .1 se smaže). */
    public static function logs(): string
    {
        $p = DATA_DIR . '/error.log';
        if (is_file($p) && filesize($p) > 2 * 1024 * 1024) { @unlink("$p.1"); if (@rename($p, "$p.1")) return 'zkráceno'; }
        return 'v pořádku';
    }

    public static function optimize(): string
    {
        Db::pdo()->exec('PRAGMA optimize');
        try { Db::pdo()->exec('PRAGMA wal_checkpoint(PASSIVE)'); } catch (\Throwable) { }
        return 'ok';
    }
}
