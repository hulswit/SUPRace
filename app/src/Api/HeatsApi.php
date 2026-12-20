<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Domain\Heats;
use Sup\Domain\Planner;

/** Rozjížďky: nastavení formátu, plány, nasazení, další kolo. Výsledky se zapisují událostmi (TimingApi::timingPush). */
final class HeatsApi
{
    private const CFG = '{ format: "A" | "B"; size: number; hmin: number; tol: number; fsize: number; finals: number; ll: number; timed: boolean; min_races: number; style: string; qrounds: number; max_finals: number; rounds: number; para_runs: number; pick: string }';
    public const PLAN = '{ rounds: { n: number; heats: number[]; Q: number; q: number; adv: number; type: string; label: string; rule: string }[]; finals: { n: number; Q: number; q: number; ll: number; a: number; b: number; name: string; from: string }[]; text: string; kind: string; races: number; heats: number; out: number; score: number; rec?: boolean; unmet?: boolean }';
    public const HEV = '{ id: string; code: string; name: string; name_en: string | null; kind: "heats"; base: ' . self::CFG . '; '
        . 'groups: { key: string; name: string; over: { format?: "A" | "B"; size?: number; fsize?: number; finals?: number; ll?: number; rounds?: number; pick?: string; style?: "fast" | "bal" | "more"; qrounds?: number; max_finals?: number }; n: number; seeded: number; para_run: boolean; unseeded: string[]; cfg: ' . self::CFG . ' & { points: boolean; run: boolean }; plan: ' . self::PLAN . ' | null; fits: boolean; rounds: number; final: boolean; round_done: boolean; can_advance: boolean; touched: boolean; '
        . 'standings: { complete: boolean; rows: { rank: number | null; pos: number | null; entry_id: string; detail: string; status: string; ll: boolean; fin: string; pts: number | null; val: number | null }[] } }[]; '
        . 'starts: { id: string; grp: string; grp_name: string; type: "heat" | "semi" | "final" | "pts" | "run"; round: number; heat: number; name: string; at: number | null; timed: boolean; done: boolean; touched: boolean; seq: number; '
        . 'rows: { id: string; pos: number; place: number | null; time: number | null; status: "" | "DNS" | "DNF" | "DSQ"; mk: string; ll: boolean }[] }[]; '
        . 'entrants: Record<string, { id: string; bib: number | null; first: string; last: string; club: string | null; color: string; cancelled: boolean }> }';
    private const GRP_ARGS = ['key' => ['type' => 'string', 'max' => 40], 'format' => ['type' => 'enum', 'values' => ['', 'A', 'B'], 'opt' => true, 'def' => ''],
        'size' => ['type' => 'int', 'min' => 0, 'max' => 30, 'opt' => true, 'def' => 0], 'fsize' => ['type' => 'int', 'min' => 0, 'max' => 30, 'opt' => true, 'def' => 0],
        'finals' => ['type' => 'int', 'min' => -1, 'max' => 10, 'opt' => true, 'def' => -1], 'll' => ['type' => 'int', 'min' => -1, 'max' => 10, 'opt' => true, 'def' => -1],
        'rounds' => ['type' => 'int', 'min' => 0, 'max' => 6, 'opt' => true, 'def' => 0], 'pick' => ['type' => 'string', 'max' => 300, 'opt' => true, 'def' => ''],
        'style' => ['type' => 'enum', 'values' => ['', 'fast', 'bal', 'more'], 'opt' => true, 'def' => ''], 'qrounds' => ['type' => 'int', 'min' => -1, 'max' => 3, 'opt' => true, 'def' => -1],
        'max_finals' => ['type' => 'int', 'min' => 0, 'max' => 10, 'opt' => true, 'def' => 0]];

    private static function ev(string $raceId, string $eventId): array
    {
        return Db::one("SELECT * FROM race_events WHERE id = ? AND race_id = ? AND kind = 'heats'", [$eventId, $raceId]) ?? throw new ApiError('NOT_FOUND');
    }

    private static function race(string $id): array
    {
        return Db::one('SELECT * FROM races WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
    }

    /** Stav všech disciplín s rozjížďkami (bez kontaktů – jen jméno, číslo, klub). */
    public static function states(array $race, ?array $settings = null): array
    {
        $out = [];
        foreach (Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind = 'heats' ORDER BY sort", [$race['id']]) as $ev) {
            $p = Heats::project($race, $ev, $settings);
            $out[] = ['id' => $ev['id'], 'code' => $ev['code'], 'name' => $ev['name'], 'name_en' => $ev['name_en'], 'kind' => 'heats', 'base' => Heats::base($ev),
                'groups' => $p['groups'], 'starts' => $p['starts'], 'entrants' => (object)$p['entrants']];
        }
        return $out;
    }

    public static function fns(): array
    {
        $id = ['race_id' => 'ulid', 'event_id' => 'ulid'];
        return [
            'heatsState' => [
                'auth' => 'race', 'pin' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ rev: number; heats: ' . self::HEV . '[] }',
                'run' => fn(array $a) => ['rev' => (int)Db::val('SELECT rev FROM races WHERE id = ?', [$a['race_id']]), 'heats' => self::states(self::race($a['race_id']))],
            ],
            'heatsFormatSave' => [
                'auth' => 'race', 'write' => true,
                'args' => $id + [
                    'base' => ['type' => 'object', 'props' => [
                        'format' => ['type' => 'enum', 'values' => ['A', 'B']], 'size' => ['type' => 'int', 'min' => 2, 'max' => 30],
                        'fsize' => ['type' => 'int', 'min' => 0, 'max' => 30], 'finals' => ['type' => 'int', 'min' => 0, 'max' => 10], 'll' => ['type' => 'int', 'min' => 0, 'max' => 10],
                        'timed' => 'bool', 'style' => ['type' => 'enum', 'values' => Planner::STYLES], 'rounds' => ['type' => 'int', 'min' => 1, 'max' => 6],
                        'para_runs' => ['type' => 'int', 'min' => 1, 'max' => 6], 'min_races' => ['type' => 'int', 'min' => 1, 'max' => 2],
                        'qrounds' => ['type' => 'int', 'min' => 0, 'max' => 3], 'max_finals' => ['type' => 'int', 'min' => 1, 'max' => 10],
                    ]],
                    'groups' => ['type' => 'array', 'max' => 30, 'of' => ['type' => 'object', 'props' => self::GRP_ARGS]],
                ],
                'ret' => 'null',
                'run' => function (array $a) {
                    $ev = self::ev($a['race_id'], $a['event_id']);
                    $f = Heats::format($ev);
                    foreach ($a['base'] as $k => $v) $f[$k] = $v;
                    $old = (array)($f['groups'] ?? []);
                    $f['groups'] = [];
                    foreach ($a['groups'] as $g) {
                        $o = isset($old[$g['key']]['plan']) ? ['plan' => $old[$g['key']]['plan']] : [];
                        if ($g['format'] !== '') $o['format'] = $g['format'];
                        foreach (['size', 'fsize', 'rounds'] as $k) if ($g[$k] > 0) $o[$k] = $g[$k];
                        foreach (['finals', 'll'] as $k) if ($g[$k] >= 0) $o[$k] = $g[$k];
                        if ($g['pick'] !== '') $o['pick'] = $g['pick'];
                        if ($g['style'] !== '') $o['style'] = $g['style'];
                        if ($g['qrounds'] >= 0) $o['qrounds'] = $g['qrounds'];
                        if ($g['max_finals'] > 0) $o['max_finals'] = $g['max_finals'];
                        if ($o) $f['groups'][$g['key']] = $o;
                    }
                    foreach ($old as $k => $o) if (!isset($f['groups'][$k]) && isset($o['plan'])) $f['groups'][$k] = ['plan' => $o['plan']];
                    Db::update('race_events', ['format' => json_encode($f, JSON_UNESCAPED_UNICODE)], 'id = ?', [$ev['id']]);
                    Audit::log('heats.format', $ev['id'], ['base' => $a['base'], 'groups' => $a['groups']], $a['race_id']);
                    return null;
                },
            ],
            'heatsPlans' => [
                'auth' => 'race',
                'args' => $id + ['grp' => ['type' => 'string', 'max' => 40]],
                'ret' => '{ n: number; plans: ' . self::PLAN . '[] }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $ev = self::ev($a['race_id'], $a['event_id']);
                    $E = Heats::entrants($race, $ev);
                    $n = count(array_filter($E['rows'], fn($r) => $r['grp'] === $a['grp'] && $r['ok']));
                    $cfg = Heats::cfg($ev, $a['grp'], $E['groups'][$a['grp']]['para_run'] ?? false);
                    return ['n' => $n, 'plans' => $cfg['points'] ? [] : Planner::plans($n, Heats::limits($cfg), 3)];
                },
            ],
            'heatsSeed' => [
                'auth' => 'race', 'write' => true,
                'args' => $id + ['grp' => ['type' => 'string', 'max' => 40, 'opt' => true, 'null' => true], 'force' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => '{ people: number; heats: number; message: string }',
                'run' => function (array $a) {
                    $r = Heats::seed(self::race($a['race_id']), self::ev($a['race_id'], $a['event_id']), $a['grp'] ?? null, $a['force']);
                    Audit::log('heats.seed', $a['event_id'], ['grp' => $a['grp'] ?? null, 'force' => $a['force']] + $r, $a['race_id']);
                    return $r + ['message' => I18n::t('heats.seeded', ['p' => $r['people'], 'h' => $r['heats']])];
                },
            ],
            'heatsAdvance' => [
                'auth' => 'race', 'write' => true,
                'args' => $id + ['grp' => ['type' => 'string', 'max' => 40]],
                'ret' => '{ message: string }',
                'run' => function (array $a) {
                    $m = Heats::advance(self::race($a['race_id']), self::ev($a['race_id'], $a['event_id']), $a['grp']);
                    Audit::log('heats.advance', $a['event_id'], ['grp' => $a['grp']], $a['race_id']);
                    return ['message' => $m];
                },
            ],
            'heatsUndo' => [
                'auth' => 'race', 'write' => true,
                'args' => $id + ['grp' => ['type' => 'string', 'max' => 40], 'force' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => '{ message: string }',
                'run' => function (array $a) {
                    $m = Heats::undoRound(self::race($a['race_id']), self::ev($a['race_id'], $a['event_id']), $a['grp'], $a['force']);
                    Audit::log('heats.undo', $a['event_id'], ['grp' => $a['grp']], $a['race_id']);
                    return ['message' => $m];
                },
            ],
        ];
    }
}
