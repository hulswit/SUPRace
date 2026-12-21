<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Domain\Ld;
use Sup\Domain\Relay;

/** Štafety: nastavení (velikost týmu, muži / ženy, startovné), týmy, zaplaceno, výsledky (měření přes TimingApi jako long distance). */
final class RelayApi
{
    private const TEAM = '{ id: string; name: string; paid: boolean; bib: number | null; color: string; members: { id: string; leg: number; bib: number | null; first: string; last: string; gender: string; kid: boolean; club: string | null; color: string }[] }';

    private static function ctx(string $raceId): array
    {
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$raceId]) ?? throw new ApiError('NOT_FOUND');
        $ev = Db::one("SELECT * FROM race_events WHERE race_id = ? AND kind = 'relay'", [$raceId]) ?? throw ApiError::of('VALIDATION', 'relay.none');
        return [$race, $ev];
    }

    public static function fns(): array
    {
        return [
            'relayState' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ event_id: string; cfg: { size: number; max_m: number; max_f: number; fee: number; info: string }; teams: ' . self::TEAM . '[]; '
                    . 'results: { id: string; rank: number | null; status: string; net: number | null; pen: number; result: number | null; state: string }[]; closed: boolean }',
                'run' => function (array $a) {
                    [$race, $ev] = self::ctx($a['race_id']);
                    $p = Ld::project($race, $ev);
                    return ['event_id' => $ev['id'], 'cfg' => Relay::cfg($ev), 'teams' => Relay::teams($race, $ev), 'closed' => $p['closed'],
                        'results' => array_map(fn($r) => ['id' => $r['id'], 'rank' => $r['rank'], 'status' => $r['status'], 'net' => $r['net'], 'pen' => $r['pen'], 'result' => $r['result'], 'state' => $r['state']], $p['rows'])];
                },
            ],
            'relayCfgSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'size' => ['type' => 'int', 'min' => 2, 'max' => 8], 'max_m' => ['type' => 'int', 'min' => 0, 'max' => 8],
                    'max_f' => ['type' => 'int', 'min' => 0, 'max' => 8], 'fee' => ['type' => 'int', 'min' => 0, 'max' => 100000], 'info' => ['type' => 'string', 'max' => 300, 'opt' => true, 'def' => '']],
                'ret' => 'null',
                'run' => function (array $a) {
                    [, $ev] = self::ctx($a['race_id']);
                    if ($a['max_m'] + $a['max_f'] < $a['size']) throw ApiError::of('VALIDATION', 'relay.cfg_sum');
                    $f = json_decode((string)$ev['format'], true) ?: [];
                    foreach (['size', 'max_m', 'max_f', 'fee', 'info'] as $k) $f[$k] = $a[$k];
                    Db::update('race_events', ['format' => json_encode($f, JSON_UNESCAPED_UNICODE)], 'id = ?', [$ev['id']]);
                    Audit::log('relay.cfg', $ev['id'], array_diff_key($a, ['race_id' => 1]), $a['race_id']);
                    return null;
                },
            ],
            'teamSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => ['type' => 'ulid', 'opt' => true, 'null' => true], 'name' => ['type' => 'string', 'max' => 80],
                    'members' => ['type' => 'array', 'of' => 'ulid', 'max' => 8]],
                'ret' => '{ id: string; message: string }',
                'run' => function (array $a) {
                    [$race, $ev] = self::ctx($a['race_id']);
                    $id = Relay::save($race, $ev, $a['id'] ?? null, $a['name'], $a['members']);
                    Audit::log('relay.team', $id, ['name' => $a['name'], 'members' => $a['members']], $a['race_id']);
                    return ['id' => $id, 'message' => I18n::t('ok.saved')];
                },
            ],
            'teamDelete' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => 'ulid'],
                'ret' => 'null',
                'run' => function (array $a) {
                    [, $ev] = self::ctx($a['race_id']);
                    if (Db::val('SELECT 1 FROM events WHERE event_id = ? AND entrant_id = ?', [$ev['id'], $a['id']])) throw ApiError::of('VALIDATION', 'relay.has_results');
                    $n = Db::exec('DELETE FROM teams WHERE id = ? AND event_id = ?', [$a['id'], $ev['id']]);
                    if (!$n) throw new ApiError('NOT_FOUND');
                    Audit::log('relay.delete', $a['id'], [], $a['race_id']);
                    return null;
                },
            ],
            'teamPaid' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => 'ulid', 'paid' => 'bool'],
                'ret' => 'null',
                'run' => function (array $a) {
                    [, $ev] = self::ctx($a['race_id']);
                    Db::update('teams', ['paid' => (int)$a['paid']], 'id = ? AND event_id = ?', [$a['id'], $ev['id']]);
                    Audit::log('relay.paid', $a['id'], ['paid' => $a['paid']], $a['race_id']);
                    return null;
                },
            ],
        ];
    }
}
