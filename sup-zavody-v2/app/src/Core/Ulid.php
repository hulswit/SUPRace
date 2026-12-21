<?php
declare(strict_types=1);

namespace Sup\Core;

/**
 * ULID – 26 znaků (Crockford base32): 48 bitů čas v ms + 80 bitů náhoda. Řadí se podle času vzniku.
 * Vzniká na serveru i v zařízení (web/shared/ulid.ts), proto se data z offline zařízení nikdy nepřečíslovávají.
 */
final class Ulid
{
    private const ENC = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    private static int $lastMs = 0;
    private static array $lastRand = [];

    public static function new(?int $ms = null): string
    {
        $ms ??= (int)floor(microtime(true) * 1000);
        if ($ms === self::$lastMs && self::$lastRand) {
            // stejná milisekunda → náhodná část +1 (monotónní pořadí)
            $r = self::$lastRand;
            for ($i = 15; $i >= 0; $i--) { if (++$r[$i] < 32) break; $r[$i] = 0; }
        } else {
            $r = [];
            $bytes = random_bytes(16);
            for ($i = 0; $i < 16; $i++) $r[] = ord($bytes[$i]) & 31;
        }
        self::$lastMs = $ms; self::$lastRand = $r;
        $t = '';
        for ($i = 9; $i >= 0; $i--) { $t = self::ENC[$ms % 32] . $t; $ms = intdiv($ms, 32); }
        $out = $t;
        foreach ($r as $v) $out .= self::ENC[$v];
        return $out;
    }

    public static function valid(mixed $s): bool
    {
        return is_string($s) && strlen($s) === 26 && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/', $s) === 1;
    }

    /** Čas vzniku v ms. */
    public static function time(string $id): int
    {
        $ms = 0;
        for ($i = 0; $i < 10; $i++) $ms = $ms * 32 + strpos(self::ENC, $id[$i]);
        return $ms;
    }
}
