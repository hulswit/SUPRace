<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Domain\Camera;

/**
 * Kamera v cíli (2.9.16, jako 0.21.30+): nahrávání klipů z mobilní časomíry (pořadatel nebo PIN časomíry), seznam a přehrávání
 * (pořadatel, rozhodčí a PIN časomíry), mazání jen pořadatel (účet, ne PIN). Závodníci videa zatím nevidí.
 * Nahrávání po částech nezvyšuje rev závodu (telefony časomíry kvůli němu nemusí stahovat stav znovu).
 */
final class CamApi
{
    private const CLIP = '{ id: number; uid: string; device: string; started_at: number; ended_at: number; trig_at: number | null; events: number[]; fps: number; width: number; height: number; '
        . 'mime: string; size: number; received: number; reason: string; status: string; created_at: number; created_by: string; url: string | null; '
        . 'line: { ax: number; ay: number; bx: number; by: number; w: number; dir: string } | null }';
    private const LIST = '{ clips: (' . self::CLIP . ' & { paired: boolean })[]; loose: { t: number; clip: number }[]; summary: { n: number; mb: number; last: number | null; part: number }; can_delete: boolean; archived: boolean }';

    private static function who(): string
    {
        $u = Auth::user();
        if ($u) return (string)($u['name'] ?: $u['email']);
        return 'PIN ' . (string)(Db::val('SELECT label FROM pins WHERE id = ?', [Auth::session()['pin_id'] ?? '']) ?? '');
    }

    /** Zápis videa: závod nesmí být archivovaný. */
    private static function writable(string $raceId): void
    {
        $st = Db::val('SELECT status FROM races WHERE id = ?', [$raceId]);
        if ($st === null) throw new ApiError('NOT_FOUND');
        if ($st === 'archive') throw new ApiError('VALIDATION', 'Závod je archivovaný – video už nejde nahrát.');
    }

    public static function listOf(string $raceId): array
    {
        $paired = Camera::pairedIds($raceId);
        $clips = array_map(fn($c) => $c + ['paired' => isset($paired[$c['id']])], Camera::list($raceId));
        $s = Auth::session();
        return ['clips' => $clips, 'loose' => Camera::loose($raceId), 'summary' => Camera::summary($raceId),
            'can_delete' => ($s['kind'] ?? '') === 'user' && Auth::canRace($raceId), 'archived' => Db::val('SELECT status FROM races WHERE id = ?', [$raceId]) === 'archive'];
    }

    public static function fns(): array
    {
        $clipIn = ['type' => 'object', 'props' => [
            'uid' => ['type' => 'string', 'max' => 40], 'device' => ['type' => 'string', 'max' => 60, 'opt' => true, 'def' => ''],
            'started_at' => ['type' => 'int', 'min' => 0], 'ended_at' => ['type' => 'int', 'min' => 0], 'trig_at' => ['type' => 'int', 'min' => 0, 'opt' => true, 'null' => true, 'def' => null],
            'events' => ['type' => 'any', 'opt' => true, 'def' => []], 'frames' => ['type' => 'any', 'opt' => true, 'def' => []], 'vt' => ['type' => 'any', 'opt' => true, 'def' => []],
            'line' => ['type' => 'any', 'opt' => true, 'null' => true, 'def' => null],
            'fps' => ['type' => 'int', 'min' => 0, 'max' => 240, 'opt' => true, 'def' => 0], 'width' => ['type' => 'int', 'min' => 0, 'max' => 8000, 'opt' => true, 'def' => 0],
            'height' => ['type' => 'int', 'min' => 0, 'max' => 8000, 'opt' => true, 'def' => 0], 'mime' => ['type' => 'string', 'max' => 60],
            'size' => ['type' => 'int', 'min' => 0], 'reason' => ['type' => 'enum', 'values' => ['cross', 'manual'], 'opt' => true, 'def' => 'manual'],
        ]];
        return [
            'camBegin' => [
                'auth' => 'race', 'pin' => true, 'write' => true, 'tx' => false,
                'args' => ['race_id' => 'ulid', 'clip' => $clipIn],
                'ret' => self::CLIP,
                'run' => function (array $a) {
                    self::writable($a['race_id']);
                    $r = Camera::begin($a['race_id'], $a['clip'], self::who());
                    if ($r['new']) Audit::log('cam.upload', (string)$r['id'], ['detail' => Camera::label(['trig_at' => $r['trig_at'], 'started_at' => $r['started_at'], 'size' => $r['size']])], $a['race_id']);
                    unset($r['new']);
                    return $r;
                },
            ],
            'camChunk' => [
                'auth' => 'race', 'pin' => true, 'write' => true, 'tx' => false,
                'args' => ['race_id' => 'ulid', 'id' => ['type' => 'int', 'min' => 1], 'offset' => ['type' => 'int', 'min' => 0], 'b64' => ['type' => 'string', 'max' => 2_900_000]],
                'ret' => self::CLIP,
                'run' => function (array $a) {
                    self::writable($a['race_id']);
                    return Camera::chunk($a['race_id'], $a['id'], $a['offset'], $a['b64']);
                },
            ],
            'camList' => [
                'auth' => 'race', 'pin' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => self::LIST,
                'run' => fn(array $a) => self::listOf($a['race_id']),
            ],
            'camGet' => [
                'auth' => 'race', 'pin' => true,
                'args' => ['race_id' => 'ulid', 'id' => ['type' => 'int', 'min' => 1]],
                'ret' => '(' . self::CLIP . ' & { frames: number[]; vt: number[] })',
                'run' => fn(array $a) => Camera::get($a['race_id'], $a['id']),
            ],
            // mazání jen pořadatel (účet přiřazený k závodu), i u archivovaného závodu
            'camDelete' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => ['type' => 'int', 'min' => 1]],
                'ret' => self::LIST,
                'run' => function (array $a) {
                    $msg = Camera::delete($a['race_id'], $a['id']);
                    Audit::log('cam.delete', (string)$a['id'], ['detail' => $msg], $a['race_id']);
                    return self::listOf($a['race_id']);
                },
            ],
            'camDeleteMany' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'what' => ['type' => 'enum', 'values' => ['all', 'loose']]],
                'ret' => '(' . self::LIST . ' & { deleted: number })',
                'run' => function (array $a) {
                    $n = Camera::deleteMany($a['race_id'], $a['what']);
                    if ($n) Audit::log('cam.delete_many', null, ['what' => $a['what'], 'count' => $n], $a['race_id']);
                    return self::listOf($a['race_id']) + ['deleted' => $n];
                },
            ],
        ];
    }
}
