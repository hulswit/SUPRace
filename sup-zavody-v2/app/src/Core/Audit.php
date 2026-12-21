<?php
declare(strict_types=1);

namespace Sup\Core;

/** Záznam změn v administraci (měření má historii přímo v tabulce events). Hesla a tokeny se nezapisují. */
final class Audit
{
    private const SECRET = ['password', 'pw', 'pin', 'token', 'pw_hash', 'pin_hash', 'csrf'];

    public static function log(string $action, ?string $target = null, array $data = [], ?string $raceId = null): void
    {
        foreach (self::SECRET as $k) if (array_key_exists($k, $data)) $data[$k] = '***';
        Db::insert('audit', [
            'id' => Ulid::new(), 'at' => time(), 'actor' => Auth::actor(), 'race_id' => $raceId,
            'action' => $action, 'target' => $target, 'data' => $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }
}
