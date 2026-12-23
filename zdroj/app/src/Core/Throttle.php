<?php
declare(strict_types=1);

namespace Sup\Core;

use Sup\Api\ApiError;

/** Limit pokusů na klíč (např. přihlášení podle IP a e-mailu) v okně $sec sekund. */
final class Throttle
{
    public static function hit(string $key, int $max, int $sec): void
    {
        $now = time();
        $k = hash('sha256', $key);
        $row = Db::one('SELECT n, reset_at FROM throttle WHERE k = ?', [$k]);
        if (!$row || $row['reset_at'] <= $now) {
            Db::exec('INSERT INTO throttle (k, n, reset_at) VALUES (?, 1, ?) ON CONFLICT(k) DO UPDATE SET n = 1, reset_at = excluded.reset_at', [$k, $now + $sec]);
            return;
        }
        if ($row['n'] >= $max) throw ApiError::of('RATE', 'err.RATE', ['sec' => $row['reset_at'] - $now]);
        Db::exec('UPDATE throttle SET n = n + 1 WHERE k = ?', [$k]);
    }

    public static function clear(string $key): void { Db::exec('DELETE FROM throttle WHERE k = ?', [hash('sha256', $key)]); }

    public static function prune(): void { Db::exec('DELETE FROM throttle WHERE reset_at < ?', [time()]); }
}
