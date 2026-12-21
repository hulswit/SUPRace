<?php
declare(strict_types=1);

namespace Sup\Core;

/**
 * Údržbový režim při nahrávání nové verze: soubor DATA_DIR/maintenance.json
 * { on, since, by, eta, until, backup, from_version, from_schema, log_size }.
 * Zápisy vrací MAINTENANCE (časomíra je nechá ve frontě v zařízení), čtení a přihlášení správce fungují.
 * Od 2.8.2 jako 0.21: záloha při zapnutí, předpokládaný konec, automatický konec (pojistka, 2 h, lze prodloužit),
 * „Zkontrolovat a ukončit“ (migrace, verze, sestavení, nové chyby v logu). Soubor jde v nouzi smazat přes FTP.
 */
final class Maintenance
{
    public const MAX_DEFAULT = 120;
    public const EXTEND = 30;

    private static function path(): string { return DATA_DIR . '/maintenance.json'; }

    public static function raw(): ?array
    {
        if (!is_file(self::path())) return null;
        $d = json_decode((string)@file_get_contents(self::path()), true);
        return is_array($d) ? $d + ['on' => true, 'since' => 0, 'until' => 0] : ['on' => true, 'since' => 0, 'until' => 0];
    }

    /** Běží údržba? (po automatickém konci už ne) */
    public static function on(): bool
    {
        $d = self::raw();
        return $d !== null && !empty($d['on']) && (empty($d['until']) || (int)$d['until'] > time());
    }

    public static function info(): ?array { return self::on() ? self::raw() : null; }

    private static function write(array $d): void
    {
        $tmp = self::path() . '.tmp';
        if (@file_put_contents($tmp, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) === false || !@rename($tmp, self::path()))
            throw new \RuntimeException('Nelze zapsat maintenance.json – zkontrolujte oprávnění složky dat.');
    }

    /** Jednoduché zapnutí / vypnutí (funkce API maintenance, nástroje). */
    public static function set(bool $on, string $by = ''): void
    {
        if ($on) self::write(['on' => true, 'since' => time(), 'by' => $by, 'eta' => time() + 30 * 60, 'until' => time() + self::MAX_DEFAULT * 60,
            'backup' => '', 'from_version' => APP_VERSION, 'from_schema' => self::schema(), 'log_size' => self::logSize()]);
        elseif (is_file(self::path())) @unlink(self::path());
    }

    /** Co by se mohlo údržbou pokazit: závod dnes, časomíra zapisovala v posledních 15 minutách. */
    public static function warnings(): array
    {
        $today = date('Y-m-d');
        $out = [];
        foreach (Db::all("SELECT name FROM races WHERE external = 0 AND status IN ('reg', 'live') AND date_from <= ? AND COALESCE(date_to, date_from) >= ? ORDER BY date_from LIMIT 5", [$today, $today]) as $r)
            $out[] = I18n::t('maint.w_race', ['n' => $r['name']]);
        foreach (Db::all('SELECT r.name, MAX(e.server_at) AS at FROM events e JOIN races r ON r.id = e.race_id WHERE e.server_at > ? GROUP BY r.id, r.name', [time() - 15 * 60]) as $t)
            $out[] = I18n::t('maint.w_timing', ['n' => $t['name'], 'm' => max(1, (int)round((time() - (int)$t['at']) / 60))]);
        return $out;
    }

    public static function schema(): string { return (string)(Db::exists() ? Db::val('SELECT MAX(name) FROM migrations') : ''); }

    private static function logSize(): int { clearstatcache(true, DATA_DIR . '/error.log'); return is_file(DATA_DIR . '/error.log') ? (int)filesize(DATA_DIR . '/error.log') : 0; }

    /** Stav pro kartu Provoz → Aktualizace verze. */
    public static function state(): array
    {
        $d = self::raw();
        $on = self::on();
        return [
            'active' => $on,
            'expired' => !$on && $d !== null && !empty($d['on']),
            'since' => (int)($d['since'] ?? 0) ?: null,
            'by' => (string)($d['by'] ?? ''),
            'eta' => (int)($d['eta'] ?? 0) ?: null,
            'until' => (int)($d['until'] ?? 0) ?: null,
            'backup' => (string)($d['backup'] ?? ''),
            'from_version' => (string)($d['from_version'] ?? ''),
            'version' => APP_VERSION,
            'schema' => self::schema(),
            'schema_latest' => \Sup\Ops\Backup::latest(),
            'warnings' => $on ? [] : self::warnings(),
            'now' => time(),
        ];
    }

    /** Zapnout: záloha, předpokládaná doba (min), automatický konec. $force = i přes varování. */
    public static function start(int $eta, bool $force, string $by): array
    {
        if (self::on()) throw new \Sup\Api\ApiError('VALIDATION', I18n::t('maint.already'));
        $warn = self::warnings();
        if ($warn && !$force) throw new \Sup\Api\ApiError('CONFLICT', implode(' ', $warn), [], ['warnings' => $warn]);
        $eta = max(5, min(240, $eta ?: 30));
        $max = max(self::MAX_DEFAULT, $eta);
        $backup = \Sup\Ops\Backup::create('pred-udrzbou')['name'];
        $now = time();
        self::write(['on' => true, 'since' => $now, 'by' => $by, 'eta' => $now + $eta * 60, 'until' => $now + $max * 60, 'backup' => $backup,
            'from_version' => APP_VERSION, 'from_schema' => self::schema(), 'log_size' => self::logSize()]);
        Audit::log('maint.on', null, ['eta' => $eta, 'backup' => $backup, 'warnings' => $warn]);
        return self::state();
    }

    public static function extend(int $min = self::EXTEND): array
    {
        $d = self::raw();
        if (!self::on() || !$d) throw new \Sup\Api\ApiError('VALIDATION', I18n::t('maint.not_on'));
        $min = max(5, min(240, $min));
        $now = time();
        $d['until'] = max((int)$d['until'], $now) + $min * 60;
        $d['eta'] = min($d['until'], max((int)($d['eta'] ?? 0), $now) + $min * 60);
        self::write($d);
        Audit::log('maint.extend', null, ['min' => $min]);
        return self::state();
    }

    /**
     * Kontrola po nahrání nové verze: migrace databáze, sestavené soubory administrace, nové chyby v logu.
     * Když je vše v pořádku (nebo $force), údržba se vypne. @return array{ok: bool, off: bool, checks: list<array{label: string, ok: bool, msg: string}>, state: array}
     */
    public static function finish(bool $force): array
    {
        $d = self::raw() ?? [];
        $checks = [];
        try {
            $ran = Db::migrate();
            $checks[] = ['label' => I18n::t('maint.c_db'), 'ok' => true, 'msg' => (self::schema() ?: '–') . ($ran ? ' (' . I18n::t('maint.c_migrated', ['n' => implode(', ', $ran)]) . ')' : '')];
        } catch (\Throwable $e) {
            $checks[] = ['label' => I18n::t('maint.c_db'), 'ok' => false, 'msg' => $e->getMessage()];
        }
        $from = (string)($d['from_version'] ?? '');
        $checks[] = ['label' => I18n::t('maint.c_version'), 'ok' => true, 'msg' => ($from !== '' && $from !== APP_VERSION ? $from . ' → ' : '') . APP_VERSION . ($from === APP_VERSION ? ' (' . I18n::t('maint.c_same') . ')' : '')];
        $man = ROOT_DIR . '/public/assets/.vite/manifest.json';
        $mOk = is_file($man) && is_array(json_decode((string)file_get_contents($man), true));
        $checks[] = ['label' => I18n::t('maint.c_assets'), 'ok' => $mOk, 'msg' => $mOk ? 'public/assets ✓' : I18n::t('maint.c_assets_bad')];
        // 2.8.9: FTP nahrání staré soubory nemaže – zastaralé ikony aplikace (před 2.8.8) by prohlížeč mohl dál použít
        $gone = self::cleanup();
        $checks[] = ['label' => I18n::t('maint.c_cleanup'), 'ok' => true, 'msg' => $gone ? I18n::t('maint.c_cleaned', ['f' => implode(', ', $gone)]) : I18n::t('maint.c_clean')];
        $log = DATA_DIR . '/error.log';
        clearstatcache(true, $log);
        $new = '';
        if (is_file($log) && filesize($log) > (int)($d['log_size'] ?? 0)) {
            $fh = fopen($log, 'rb'); fseek($fh, (int)($d['log_size'] ?? 0)); $new = trim((string)fread($fh, 4000)); fclose($fh);
        }
        $checks[] = ['label' => I18n::t('maint.c_errors'), 'ok' => $new === '', 'msg' => $new === '' ? I18n::t('maint.c_no_errors') : mb_substr($new, 0, 600)];
        $ok = !array_filter($checks, fn($c) => !$c['ok']);
        $off = $ok || $force;
        if ($off) {
            self::set(false);
            Audit::log('maint.off', null, ['ok' => $ok, 'version' => APP_VERSION, 'from' => $from]);
        }
        return ['ok' => $ok, 'off' => $off, 'checks' => $checks, 'state' => self::state()];
    }

    /** Smaže zastaralé soubory, které nové nahrání nepřepíše (ikony aplikace před 2.8.8). @return list<string> smazané */
    public static function cleanup(): array
    {
        $gone = [];
        foreach (glob(ROOT_DIR . '/public/assets/icons/*') ?: [] as $f) {
            $b = basename($f);
            if (is_file($f) && !preg_match('/^(admin|timing)-[a-z0-9-]+\.png$/', $b) && @unlink($f)) $gone[] = 'assets/icons/' . $b;
        }
        return $gone;
    }
}
