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
        . 'line: { ax: number; ay: number; bx: number; by: number; w: number; dir: string } | null; pf: { url: string; w: number; h: number } | null; ext: { src: string; est: string; synced: { by: string; no?: number; name?: string; clock?: string; at: number } | null; slow: number } | null }';
    private const TAG = '{ f: string; label: string; start_id?: string; man?: boolean }';
    private const LIST = '{ clips: (' . self::CLIP . ' & { paired: boolean; tags: ' . self::TAG . '[] })[]; loose: { t: number; clip: number }[]; summary: { n: number; mb: number; last: number | null; part: number }; can_delete: boolean; archived: boolean }';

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

    private static function race(string $raceId): array
    {
        return Db::one('SELECT * FROM races WHERE id = ?', [$raceId]) ?? throw new ApiError('NOT_FOUND');
    }

    /** Videa zařazená do programu (rozjížďka, dojezd) – jako „k dojezdu“ (nepřiřazená se dají smazat hromadně). */
    private static function keep(string $raceId): array
    {
        $out = [];
        foreach (Camera::program(self::race($raceId))['tags'] as $id => $tg) if ($tg) $out[(int)$id] = true;
        return $out;
    }

    public static function listOf(string $raceId): array
    {
        $paired = Camera::pairedIds($raceId);
        $tags = Camera::program(self::race($raceId))['tags'];
        $clips = array_map(fn($c) => $c + ['paired' => isset($paired[$c['id']]) || !empty($tags[$c['id']]), 'tags' => $tags[$c['id']] ?? []], Camera::list($raceId));
        // can_delete: pořadatel nebo PIN správy (2.9.46), ne PIN časomíry
        return ['clips' => $clips, 'loose' => Camera::loose($raceId), 'summary' => Camera::summary($raceId),
            'can_delete' => Auth::canRace($raceId), 'archived' => Db::val('SELECT status FROM races WHERE id = ?', [$raceId]) === 'archive'];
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
            'ext' => ['type' => 'any', 'opt' => true, 'null' => true, 'def' => null],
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
            // 2.9.17: pás foto finiše (z telefonu nebo vytvořený z videa v prohlížeči)
            'camStrip' => [
                'auth' => 'race', 'pin' => true, 'write' => true, 'tx' => false,
                'args' => ['race_id' => 'ulid', 'id' => ['type' => 'int', 'min' => 1], 'mime' => ['type' => 'string', 'max' => 40], 'b64' => ['type' => 'string', 'max' => 4_000_000]],
                'ret' => self::CLIP,
                'run' => function (array $a) {
                    self::writable($a['race_id']);
                    return Camera::strip($a['race_id'], $a['id'], $a['mime'], $a['b64']);
                },
            ],
            // 2.9.31: foto finiš z aplikace pro Android (jen pás a časy sloupců), volitelně rovnou spárovaný s rozjížďkou
            'camAppStrip' => [
                'auth' => 'race', 'pin' => true, 'write' => true, 'tx' => false,
                'args' => ['race_id' => 'ulid', 'clip' => ['type' => 'object', 'props' => [
                    'uid' => ['type' => 'string', 'max' => 40], 'device' => ['type' => 'string', 'max' => 60, 'opt' => true, 'def' => ''],
                    'started_at' => ['type' => 'int', 'min' => 0], 'ended_at' => ['type' => 'int', 'min' => 0], 'frames' => ['type' => 'any'],
                    'fps' => ['type' => 'int', 'min' => 0, 'max' => Camera::APP_MAX_FPS, 'opt' => true, 'def' => 0],
                    'width' => ['type' => 'int', 'min' => 0, 'max' => 8000, 'opt' => true, 'def' => 0], 'height' => ['type' => 'int', 'min' => 0, 'max' => 8000, 'opt' => true, 'def' => 0],
                    'line' => ['type' => 'any', 'opt' => true, 'null' => true, 'def' => null], 'events' => ['type' => 'any', 'opt' => true, 'def' => []],
                    'lrot' => ['type' => 'int', 'min' => 0, 'max' => 270, 'opt' => true, 'null' => true, 'def' => null]]],
                    'start_id' => ['type' => 'ulid', 'opt' => true, 'null' => true, 'def' => null],
                    'mime' => ['type' => 'string', 'max' => 40], 'b64' => ['type' => 'string', 'max' => 4_000_000]],
                'ret' => '(' . self::CLIP . ' & { heat: string })',
                'run' => function (array $a) {
                    self::writable($a['race_id']);
                    if ($a['start_id'] !== null && !Db::val('SELECT 1 FROM starts WHERE id = ? AND race_id = ?', [$a['start_id'], $a['race_id']]))
                        throw new ApiError('VALIDATION', 'Rozjížďka neexistuje (mezitím se nasadilo znovu?).');
                    $r = Camera::appStrip($a['race_id'], $a['clip'], $a['mime'], $a['b64'], self::who());
                    if ($r['new']) Audit::log('cam.app', (string)$r['id'], ['detail' => Camera::label(['reason' => 'app', 'trig_at' => null, 'started_at' => $r['started_at']])], $a['race_id']);
                    unset($r['new']);
                    $heat = '';
                    if ($a['start_id'] !== null) {
                        $race = self::race($a['race_id']);
                        Camera::pairHeat($race, $r['id'], $a['start_id'], true);
                        $heat = Camera::program($race)['starts'][$a['start_id']]['label'] ?? '';
                        Audit::log('cam.pair', (string)$r['id'], ['detail' => Camera::label(['reason' => 'app', 'trig_at' => null, 'started_at' => $r['started_at']]) . ' → ' . $heat], $a['race_id']);
                    }
                    return $r + ['heat' => $heat];
                },
            ],
            // 2.9.74: stav záznamů z aplikace (seznam Záznamy v telefonu): je pás na serveru, je tam video, kolik se ho nahrálo
            'camAppStatus' => [
                'auth' => 'race', 'pin' => true,
                'args' => ['race_id' => 'ulid', 'uids' => ['type' => 'array', 'max' => 200, 'of' => ['type' => 'string', 'max' => 40]]],
                'ret' => '{ uid: string; id: number; strip: boolean; video: boolean; received: number; size: number; heat: string }[]',
                'run' => fn(array $a) => Camera::appStatus($a['race_id'], $a['uids']),
            ],
            // 2.9.73: video k foto finiši z aplikace – ohlášení (pak camChunk po částech)
            'camAppVideo' => [
                'auth' => 'race', 'pin' => true, 'write' => true, 'tx' => false,
                'args' => ['race_id' => 'ulid', 'uid' => ['type' => 'string', 'max' => 40], 'size' => ['type' => 'int', 'min' => 0],
                    'mime' => ['type' => 'string', 'max' => 60], 'vt' => ['type' => 'any', 'opt' => true, 'def' => []]],
                'ret' => self::CLIP,
                'run' => function (array $a) {
                    self::writable($a['race_id']);
                    $was = (int)Db::val('SELECT size FROM cam_clips WHERE race_id = ? AND uid = ?', [$a['race_id'], $a['uid']]);
                    $r = Camera::appVideo($a['race_id'], $a['uid'], $a['size'], $a['mime'], $a['vt']);
                    if ($was !== $a['size'] && $r['url'] === null)
                        Audit::log('cam.app_video', (string)$r['id'], ['detail' => Camera::label(['reason' => 'app', 'trig_at' => $r['trig_at'], 'started_at' => $r['started_at']]) . ' – video ' . number_format($a['size'] / 1048576, 1, ',', '') . ' MB'], $a['race_id']);
                    return $r;
                },
            ],
            // 2.9.78: dojezdy klepnuté v časomíře (jen signál pro kamery – výsledek se ukládá až Uložit): první, poslední, počet, kolik závodníků
            'camFinPing' => [
                'auth' => 'race', 'pin' => true, 'rate' => [600, 60, 'ip'],
                'args' => ['race_id' => 'ulid', 'start_id' => 'ulid', 'n' => ['type' => 'int', 'min' => 0, 'max' => 500], 'of' => ['type' => 'int', 'min' => 0, 'max' => 500]],
                'ret' => '{ ok: boolean }',
                'run' => function (array $a) {
                    self::race($a['race_id']);
                    Camera::finPing($a['race_id'], $a['start_id'], $a['n'], $a['of']);
                    return ['ok' => true];
                },
            ],
            // 2.9.78: stav dojezdů pro natáčení podle dojezdů (aplikace pro Android, kamera v časomíře); bez start_id nejnovější rozjížďka
            'camPing' => [
                'auth' => 'race', 'pin' => true,
                'args' => ['race_id' => 'ulid', 'start_id' => ['type' => 'ulid', 'opt' => true, 'null' => true, 'def' => null]],
                'ret' => '{ now: number; sid: string | null; first: number | null; last: number | null; n: number; of: number }',
                'run' => fn(array $a) => Camera::pingState($a['race_id'], $a['start_id']),
            ],
            // 2.9.17: rozjížďky k výběru při spárování a údaje rozjížďky pro foto finiš (videa, start, klepnutí časoměřiče)
            'camHeats' => [
                'auth' => 'race', 'pin' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ id: string; label: string; done: boolean; clips: number[]; man: boolean; at: number | null }[]',
                'run' => function (array $a) {
                    $p = Camera::program(self::race($a['race_id']))['starts'];
                    $out = [];
                    foreach (HeatsApi::states(self::race($a['race_id'])) as $H) foreach ($H['starts'] as $s)
                        $out[] = ['id' => $s['id'], 'label' => $p[$s['id']]['label'] ?? $s['name'], 'done' => (bool)$s['done'], 'clips' => $p[$s['id']]['clips'] ?? [], 'man' => (bool)($p[$s['id']]['man'] ?? false),
                            'at' => $s['at'] !== null ? (int)$s['at'] : null];   // 2.9.34: start rozjížďky – automatické natáčení v aplikaci
                    return $out;
                },
            ],
            'camStart' => [
                'auth' => 'race', 'pin' => true,
                'args' => ['race_id' => 'ulid', 'start_id' => 'ulid'],
                'ret' => '{ clips: number[]; at: number | null; taps: { id: string; t: number }[]; label: string; man: boolean }',
                'run' => fn(array $a) => Camera::program(self::race($a['race_id']))['starts'][$a['start_id']] ?? throw new ApiError('NOT_FOUND'),
            ],
            // 2.9.24: zpomalení a cílová čára videa z externí kamery (foto finiš ze zpomaleného videa)
            'camExt' => [
                'auth' => 'race', 'pin' => true, 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => ['type' => 'int', 'min' => 1], 'slow' => ['type' => 'int', 'min' => 1, 'max' => 16, 'opt' => true, 'null' => true, 'def' => null],
                    'line' => ['type' => 'any', 'opt' => true, 'null' => true, 'def' => null]],
                'ret' => '(' . self::LIST . ' & { message: string })',
                'run' => function (array $a) {
                    self::writable($a['race_id']);
                    $msg = Camera::extSet($a['race_id'], $a['id'], $a['slow'], $a['line']);
                    Audit::log('cam.ext', (string)$a['id'], ['detail' => $msg], $a['race_id']);
                    return self::listOf($a['race_id']) + ['message' => $msg];
                },
            ],
            // 2.9.74: otočení videa o 90° (hlavička MP4 / MOV) – video z aplikace pro Android nebo kamery uložené na bok
            'camRotate' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => ['type' => 'int', 'min' => 1]],
                'ret' => '{ rot: number }',
                'run' => function (array $a) {
                    self::writable($a['race_id']);
                    $deg = Camera::rotate($a['race_id'], $a['id']);
                    Audit::log('cam.rotate', (string)$a['id'], ['detail' => 'otočeno na ' . $deg . '°'], $a['race_id']);
                    return ['rot' => $deg];
                },
            ],
            // 2.9.18: srovnání času videa z externí kamery (pořadatel a časomíra)
            'camSync' => [
                'auth' => 'race', 'pin' => true, 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => ['type' => 'int', 'min' => 1], 'pos_ms' => ['type' => 'int', 'min' => 0],
                    'no' => ['type' => 'string', 'max' => 6, 'opt' => true, 'def' => ''], 'clock' => ['type' => 'string', 'max' => 16, 'opt' => true, 'def' => '']],
                'ret' => '(' . self::LIST . ' & { message: string })',
                'run' => function (array $a) {
                    $msg = Camera::sync(self::race($a['race_id']), $a['id'], $a['pos_ms'], $a['no'], $a['clock']);
                    Audit::log('cam.sync', (string)$a['id'], ['detail' => $msg], $a['race_id']);
                    return self::listOf($a['race_id']) + ['message' => $msg];
                },
            ],
            'camPair' => [
                'auth' => 'race', 'pin' => true, 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => ['type' => 'int', 'min' => 1], 'start_id' => 'ulid', 'on' => 'bool'],
                'ret' => self::LIST,
                'run' => function (array $a) {
                    $msg = Camera::pairHeat(self::race($a['race_id']), $a['id'], $a['start_id'], $a['on']);
                    Audit::log($a['on'] ? 'cam.pair' : 'cam.unpair', (string)$a['id'], ['detail' => $msg], $a['race_id']);
                    return self::listOf($a['race_id']);
                },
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
                // 2.9.78: ids = vybraná videa
                'args' => ['race_id' => 'ulid', 'what' => ['type' => 'enum', 'values' => ['all', 'loose', 'ids']],
                    'ids' => ['type' => 'array', 'of' => ['type' => 'int', 'min' => 1], 'max' => 500, 'opt' => true, 'def' => []]],
                'ret' => '(' . self::LIST . ' & { deleted: number })',
                'run' => function (array $a) {
                    $n = Camera::deleteMany($a['race_id'], $a['what'], $a['what'] === 'loose' ? self::keep($a['race_id']) : [], $a['ids']);
                    if ($n) Audit::log('cam.delete_many', null, ['what' => $a['what'], 'count' => $n], $a['race_id']);
                    return self::listOf($a['race_id']) + ['deleted' => $n];
                },
            ],
        ];
    }
}
