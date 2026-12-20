<?php
declare(strict_types=1);

namespace Sup\Core;

/**
 * Údržbový režim při nahrávání nové verze: soubor DATA_DIR/maintenance.json { since, by }.
 * Zápisy vrací MAINTENANCE (časomíra je nechá ve frontě v zařízení), čtení a přihlášení správce fungují.
 */
final class Maintenance
{
    private static function path(): string { return DATA_DIR . '/maintenance.json'; }

    public static function on(): bool { return is_file(self::path()); }

    public static function info(): ?array
    {
        return self::on() ? (json_decode((string)file_get_contents(self::path()), true) ?: ['since' => 0]) : null;
    }

    public static function set(bool $on, string $by = ''): void
    {
        if ($on) file_put_contents(self::path(), json_encode(['since' => time(), 'by' => $by]));
        elseif (self::on()) unlink(self::path());
    }
}
