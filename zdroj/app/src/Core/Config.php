<?php
declare(strict_types=1);

namespace Sup\Core;

/**
 * Konfigurace instalace v DATA_DIR/config.json (tajný klíč, čas instalace) a nastavení organizace v tabulce settings.
 */
final class Config
{
    private static ?array $file = null;
    private static array $cache = [];

    public static function file(): array
    {
        if (self::$file !== null) return self::$file;
        $p = DATA_DIR . '/config.json';
        self::$file = is_file($p) ? (json_decode((string)file_get_contents($p), true) ?: []) : [];
        return self::$file;
    }

    public static function writeFile(array $cfg): void
    {
        if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0770, true);
        $p = DATA_DIR . '/config.json';
        file_put_contents($p . '.tmp', json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        rename($p . '.tmp', $p);
        @chmod($p, 0660);
        self::$file = $cfg;
    }

    public static function installed(): bool { return !empty(self::file()['installed_at']); }

    public static function secret(): string
    {
        $s = self::file()['secret'] ?? '';
        if ($s === '') throw new \RuntimeException('Aplikace není nainstalovaná.');
        return $s;
    }

    /** Podpis HMAC (odkazy, tokeny). */
    public static function sign(string $data): string { return hash_hmac('sha256', $data, self::secret()); }

    public static function get(string $k, mixed $def = null): mixed
    {
        if (!array_key_exists($k, self::$cache)) {
            $v = Db::val('SELECT v FROM settings WHERE k = ?', [$k]);
            self::$cache[$k] = $v === null ? null : json_decode((string)$v, true);
        }
        return self::$cache[$k] ?? $def;
    }

    public static function set(string $k, mixed $v): void
    {
        Db::exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', [$k, json_encode($v, JSON_UNESCAPED_UNICODE)]);
        self::$cache[$k] = $v;
    }

    /** Pro testy. */
    public static function reset(): void { self::$file = null; self::$cache = []; }
}
