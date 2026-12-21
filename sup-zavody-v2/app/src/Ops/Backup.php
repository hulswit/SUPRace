<?php
declare(strict_types=1);

namespace Sup\Ops;

use Sup\Api\ApiError;
use Sup\Core\Db;

/**
 * Zálohy databáze do DATA_DIR/backups (převzato z 0.21). Konzistentní snímek za běhu: VACUUM INTO (SQLite 3.27+),
 * jinak kopie souboru pod zámkem zápisu. Soubory sup-RRRR-MM-DD-HHMMSS-druh.sqlite.gz (bez zlib .sqlite).
 * Druhy: auto (denně z plánovaných úloh, rotace), rucni, pred-migraci, pred-obnovou, pred-udrzbou.
 * Volá se mimo transakci (VACUUM ani ATTACH v transakci nejdou) – funkce API mají 'tx' => false.
 */
final class Backup
{
    public const KINDS = ['auto' => 'automatická', 'rucni' => 'ruční', 'pred-migraci' => 'před aktualizací', 'pred-obnovou' => 'před obnovou', 'pred-udrzbou' => 'před údržbou'];
    public const KINDS_EN = ['auto' => 'automatic', 'rucni' => 'manual', 'pred-migraci' => 'before update', 'pred-obnovou' => 'before restore', 'pred-udrzbou' => 'before maintenance'];
    private const RE = '/^sup-(\d{4})-(\d{2})-(\d{2})-(\d{6})-(auto|rucni|pred-migraci|pred-obnovou|pred-udrzbou)\.sqlite(\.gz)?$/';
    /** Tabulky, které obnova nepřepíše: přihlášení (kdo obnovuje, zůstane přihlášený) a běhy úloh. */
    private const KEEP = ['sessions', 'cron_runs', 'throttle'];

    public static function dir(): string { return DATA_DIR . '/backups'; }

    /** Ověří název souboru zálohy (žádné cesty) a vrátí plnou cestu. */
    public static function path(string $name): string
    {
        if (!preg_match(self::RE, $name)) throw new ApiError('VALIDATION', 'Neplatný název zálohy.');
        $p = self::dir() . '/' . $name;
        if (!is_file($p)) throw new ApiError('NOT_FOUND');
        return $p;
    }

    /** @return list<array{name: string, at: int, size: int, kind: string}> nejnovější první */
    public static function list(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/sup-*.sqlite*') ?: [] as $f) {
            $n = basename($f);
            if (!preg_match(self::RE, $n, $m)) continue;
            $at = mktime((int)substr($m[4], 0, 2), (int)substr($m[4], 2, 2), (int)substr($m[4], 4, 2), (int)$m[2], (int)$m[3], (int)$m[1]);
            $out[] = ['name' => $n, 'at' => (int)$at, 'size' => (int)filesize($f), 'kind' => $m[5]];
        }
        usort($out, fn($a, $b) => $b['at'] <=> $a['at'] ?: strcmp($b['name'], $a['name']));
        return $out;
    }

    private static function ensureDir(): void
    {
        $d = self::dir();
        if (!is_dir($d) && !@mkdir($d, 0770, true) && !is_dir($d)) throw new \RuntimeException('Nelze založit složku zálohy (' . $d . ').');
        if (!is_file("$d/.htaccess")) @file_put_contents("$d/.htaccess", "Require all denied\nDeny from all\n");
        if (!is_file("$d/index.html")) @file_put_contents("$d/index.html", '');
    }

    /** Vytvoří zálohu a vrátí její popis. */
    public static function create(string $kind = 'rucni'): array
    {
        if (!isset(self::KINDS[$kind])) $kind = 'rucni';
        if (!Db::exists()) throw new ApiError('VALIDATION', 'Databáze zatím neexistuje.');
        self::ensureDir();
        $stamp = date('Y-m-d-His');
        $base = self::dir() . "/sup-$stamp-$kind.sqlite";
        for ($i = 1; is_file($base) || is_file("$base.gz"); $i++) {   // dvě zálohy v jedné sekundě
            $stamp = date('Y-m-d-His', time() + $i);
            $base = self::dir() . "/sup-$stamp-$kind.sqlite";
        }
        $tmp = $base . '.' . bin2hex(random_bytes(4)) . '.tmp';
        try {
            self::snapshot($tmp);
            if (function_exists('gzopen')) {
                $in = fopen($tmp, 'rb');
                $out = gzopen("$tmp.gz", 'wb6');
                if (!$in || !$out) throw new \RuntimeException('Zálohu nelze zapsat.');
                while (!feof($in)) if (gzwrite($out, (string)fread($in, 1 << 20)) === false) throw new \RuntimeException('Zápis zálohy se nezdařil.');
                fclose($in);
                if (!gzclose($out)) throw new \RuntimeException('Zápis zálohy se nezdařil.');
                if (!rename("$tmp.gz", "$base.gz")) throw new \RuntimeException('Zálohu nelze uložit.');
                $file = "$base.gz";
            } else {
                if (!rename($tmp, $base)) throw new \RuntimeException('Zálohu nelze uložit.');
                $file = $base;
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException($e->getMessage() . self::spaceNote(), 0, $e);
        } finally {
            @unlink($tmp); @unlink("$tmp.gz");
        }
        @chmod($file, 0640);
        $n = basename($file);
        return array_values(array_filter(self::list(), fn($b) => $b['name'] === $n))[0];
    }

    /** Konzistentní kopie databáze: VACUUM INTO, jinak kopie souboru po zápisu WAL pod zámkem zápisu. */
    private static function snapshot(string $tmp): void
    {
        $pdo = Db::pdo();
        $ver = (string)Db::val('SELECT sqlite_version()');
        if (version_compare($ver, '3.27', '>=')) {
            try { $pdo->exec('VACUUM INTO ' . $pdo->quote($tmp)); return; }
            catch (\Throwable $e) {
                @unlink($tmp);
                @file_put_contents(DATA_DIR . '/error.log', date('c') . ' záloha: VACUUM INTO selhal (' . $e->getMessage() . '), kopie souboru' . "\n", FILE_APPEND | LOCK_EX);
            }
        }
        $pdo->exec('PRAGMA wal_checkpoint(FULL)');
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if (!@copy(Db::path(), $tmp)) throw new \RuntimeException('Kopie databáze se nezdařila.');
            $wal = Db::path() . '-wal';
            if (is_file($wal) && filesize($wal) > 0) {
                if (!@copy($wal, $tmp . '-wal')) throw new \RuntimeException('Kopie databáze se nezdařila.');
                $c = new \PDO('sqlite:' . $tmp);
                $c->exec('PRAGMA wal_checkpoint(TRUNCATE)');
                $c->exec('PRAGMA journal_mode = DELETE');
                $c = null;
                @unlink($tmp . '-wal'); @unlink($tmp . '-shm');
            }
        } finally {
            $pdo->exec('COMMIT');
        }
    }

    private static function spaceNote(): string
    {
        $free = @disk_free_space(DATA_DIR);
        $size = @filesize(Db::path());
        if ($free === false || !$size) return '';
        $mb = fn($b) => number_format($b / 1048576, 1, ',', ' ') . ' MB';
        return ' (volné místo ' . $mb($free) . ', databáze ' . $mb($size) . ($free < $size * 2 ? ' – na zálohu nemusí stačit místo; smažte staré zálohy' : '') . ')';
    }

    /** Smaže staré automatické zálohy nad počet $keep (ostatní druhy nad 20). @return int počet smazaných */
    public static function rotate(int $keep): int
    {
        $n = 0; $seen = [];
        foreach (self::list() as $b) {
            $grp = $b['kind'] === 'auto' ? 'auto' : 'other';
            $seen[$grp] = ($seen[$grp] ?? 0) + 1;
            if ($seen[$grp] > ($grp === 'auto' ? max(1, $keep) : 20)) { @unlink(self::dir() . '/' . $b['name']); $n++; }
        }
        return $n;
    }

    public static function delete(string $name): void
    {
        if (!@unlink(self::path($name))) throw new \RuntimeException('Zálohu se nepodařilo smazat.');
    }

    /** Poslední migrace v souborech aplikace. */
    public static function latest(): string
    {
        $f = glob(APP_DIR . '/migrations/*.php') ?: [];
        sort($f);
        return $f ? basename(end($f), '.php') : '';
    }

    /** Rozbalí zálohu do dočasného souboru a ověří ji. @return array{0: string, 1: string} cesta, poslední migrace zálohy */
    public static function unpack(string $name): array
    {
        $src = self::path($name);
        $tmp = self::dir() . '/restore-' . bin2hex(random_bytes(4)) . '.sqlite';
        if (str_ends_with($name, '.gz')) {
            if (!function_exists('gzopen')) throw new ApiError('VALIDATION', 'Hosting nemá rozšíření zlib – zálohu .gz nelze rozbalit.');
            $in = gzopen($src, 'rb'); $out = fopen($tmp, 'wb');
            while (!gzeof($in)) fwrite($out, (string)gzread($in, 1 << 20));
            gzclose($in); fclose($out);
        } else {
            copy($src, $tmp);
        }
        try {
            $pdo = new \PDO('sqlite:' . $tmp, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $ok = (string)$pdo->query('PRAGMA integrity_check')->fetchColumn();
            $ver = (string)$pdo->query('SELECT MAX(name) FROM migrations')->fetchColumn();
            $users = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            $pdo = null;
        } catch (\Throwable) {
            @unlink($tmp);
            throw new ApiError('VALIDATION', 'Soubor zálohy není platná databáze aplikace.');
        }
        if ($ok !== 'ok') { @unlink($tmp); throw new ApiError('VALIDATION', 'Záloha je poškozená (kontrola databáze: ' . mb_substr($ok, 0, 80) . ').'); }
        if ($ver === '' || $users < 1) { @unlink($tmp); throw new ApiError('VALIDATION', 'Soubor zálohy není platná databáze aplikace.'); }
        if (strcmp($ver, self::latest()) > 0) { @unlink($tmp); throw new ApiError('VALIDATION', 'Záloha je z novější verze aplikace – nejdřív aplikaci aktualizujte.'); }
        return [$tmp, $ver];
    }

    /**
     * Obnoví databázi ze zálohy: nejdřív záloha současného stavu, starší záloha se zmigruje na aktuální schéma a data se do živé
     * databáze přepíšou tabulku po tabulce v jedné transakci (soubor se nevyměňuje). Přihlášení zůstanou.
     */
    public static function restore(string $name): array
    {
        [$tmp, $ver] = self::unpack($name);
        $n = 0;
        $orig = Db::path();
        try {
            Db::use($tmp);
            $migrated = Db::migrate();
            Db::pdo()->exec('PRAGMA journal_mode = DELETE');
            Db::use($orig);
            $before = self::create('pred-obnovou');
            $pdo = Db::pdo();
            $pdo->exec('ATTACH DATABASE ' . $pdo->quote($tmp) . ' AS bk');
            $pdo->exec('PRAGMA foreign_keys = OFF');
            try {
                $pdo->exec('BEGIN IMMEDIATE');
                $tables = array_column(Db::all("SELECT name FROM bk.sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"), 'name');
                $live = array_column(Db::all("SELECT name FROM main.sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"), 'name');
                foreach ($tables as $t) {
                    if (!in_array($t, $live, true) || in_array($t, self::KEEP, true)) continue;
                    $cols = array_values(array_intersect(array_column(Db::all("PRAGMA main.table_info(\"$t\")"), 'name'), array_column(Db::all("PRAGMA bk.table_info(\"$t\")"), 'name')));
                    if (!$cols) continue;
                    $list = implode(', ', array_map(fn($c) => '"' . $c . '"', $cols));
                    $pdo->exec("DELETE FROM main.\"$t\"");
                    $pdo->exec("INSERT INTO main.\"$t\" ($list) SELECT $list FROM bk.\"$t\"");
                    $n++;
                }
                foreach (array_diff($live, $tables, self::KEEP) as $t) $pdo->exec("DELETE FROM main.\"$t\"");
                // kdo obnovuje, musí zůstat přihlášený jen pokud jeho účet v záloze je
                $pdo->exec('DELETE FROM sessions WHERE user_id IS NOT NULL AND user_id NOT IN (SELECT id FROM users WHERE active = 1)');
                $pdo->exec('COMMIT');
            } catch (\Throwable $e) {
                try { $pdo->exec('ROLLBACK'); } catch (\Throwable) { }
                throw $e;
            } finally {
                $pdo->exec('PRAGMA foreign_keys = ON');
                try { $pdo->exec('DETACH DATABASE bk'); } catch (\Throwable) { }
            }
        } finally {
            if (Db::path() !== $orig) Db::use($orig);
            foreach (['', '-wal', '-shm', '-journal'] as $x) @unlink($tmp . $x);
        }
        \Sup\Core\Config::reset();
        foreach (glob(DATA_DIR . '/cache/*.json') ?: [] as $f) @unlink($f);
        return ['restored' => $name, 'schema' => $ver, 'migrated' => $migrated, 'tables' => $n, 'before' => $before['name']];
    }
}
