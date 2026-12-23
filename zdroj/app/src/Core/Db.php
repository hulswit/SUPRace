<?php
declare(strict_types=1);

namespace Sup\Core;

use PDO;

/** SQLite (WAL, cizí klíče). Jedna instance na požadavek. */
final class Db
{
    private static ?PDO $pdo = null;
    private static ?string $path = null;
    private static bool $inTx = false;

    public static function path(): string { return self::$path ?? DATA_DIR . '/sup.sqlite'; }

    /** Pro testy a nástroje: jiný soubor databáze. */
    public static function use(string $path): void { self::$pdo = null; self::$path = $path; self::$inTx = false; }

    public static function pdo(): PDO
    {
        if (self::$pdo) return self::$pdo;
        $dir = dirname(self::path());
        if (!is_dir($dir) && !@mkdir($dir, 0770, true)) throw new \RuntimeException('Nelze založit složku dat ' . $dir);
        $pdo = new PDO('sqlite:' . self::path(), null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        return self::$pdo = $pdo;
    }

    public static function exists(): bool { return is_file(self::path()); }

    /** @return list<array<string,mixed>> */
    public static function all(string $sql, array $p = []): array
    {
        $st = self::pdo()->prepare($sql); $st->execute($p); return $st->fetchAll();
    }

    public static function one(string $sql, array $p = []): ?array
    {
        $st = self::pdo()->prepare($sql); $st->execute($p); $r = $st->fetch(); return $r === false ? null : $r;
    }

    public static function val(string $sql, array $p = []): mixed
    {
        $st = self::pdo()->prepare($sql); $st->execute($p); $r = $st->fetchColumn(); return $r === false ? null : $r;
    }

    public static function exec(string $sql, array $p = []): int
    {
        $st = self::pdo()->prepare($sql); $st->execute($p); return $st->rowCount();
    }

    /** Vloží řádek; názvy sloupců jen z kódu (ne od uživatele). */
    public static function insert(string $table, array $row): void
    {
        $cols = array_keys($row);
        self::exec("INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($row));
    }

    public static function update(string $table, array $row, string $where, array $p = []): int
    {
        $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($row)));
        return self::exec("UPDATE $table SET $set WHERE $where", [...array_values($row), ...$p]);
    }

    /** Transakce (vnořené volání jede v té vnější). */
    public static function tx(callable $fn): mixed
    {
        $pdo = self::pdo();
        if (self::$inTx) return $fn();
        $pdo->exec('BEGIN IMMEDIATE');
        self::$inTx = true;
        try { $r = $fn(); $pdo->exec('COMMIT'); return $r; }
        catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
        finally { self::$inTx = false; }
    }

    /** Spustí čekající migrace (app/migrations/NNN_nazev.php vrací funkci). @return list<string> provedené */
    public static function migrate(): array
    {
        $pdo = self::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (name TEXT PRIMARY KEY, at INTEGER NOT NULL)');
        $done = array_flip(array_column(self::all('SELECT name FROM migrations'), 'name'));
        $files = glob(APP_DIR . '/migrations/*.php') ?: [];
        sort($files);
        $ran = [];
        $pending = array_filter($files, fn($f) => !isset($done[basename($f, '.php')]));
        // před aktualizací databáze záloha (jen živé databáze s daty, ne čerstvé instalace ani obnovované zálohy)
        if ($pending && $done && self::path() === DATA_DIR . '/sup.sqlite' && !self::$inTx) {
            try { \Sup\Ops\Backup::create('pred-migraci'); }
            catch (\Throwable $e) { @file_put_contents(DATA_DIR . '/error.log', date('c') . ' záloha před migrací: ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX); }
        }
        foreach ($files as $f) {
            $name = basename($f, '.php');
            if (isset($done[$name])) continue;
            $fn = require $f;
            // 2.9.49: souběžné požadavky (telefony časomíry) mohly migraci spustit dvakrát – po získání zámku zápisu se znovu ověří,
            // jestli ji mezitím neprovedl jiný požadavek
            $did = self::tx(function () use ($fn, $name) {
                if (self::val('SELECT 1 FROM migrations WHERE name = ?', [$name])) return false;
                $fn(self::pdo());
                self::insert('migrations', ['name' => $name, 'at' => time()]);
                return true;
            });
            if ($did) $ran[] = $name;
        }
        return $ran;
    }
}
