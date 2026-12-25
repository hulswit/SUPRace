<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Domain\Confirm;
use Sup\Domain\Heats;
use Sup\Domain\Planner;
use Sup\Domain\Schedule;

/** Rozjížďky: nastavení formátu, plány, nasazení, další kolo. Výsledky se zapisují událostmi (TimingApi::timingPush). */
final class HeatsApi
{
    private const CFG = '{ format: "A" | "B"; size: number; hmin: number; tol: number; fsize: number; finals: number; ll: number; timed: boolean; min_races: number; style: string; qrounds: number; max_finals: number; rounds: number; para_runs: number; pick: string }';
    public const SCHEME = '{ n: number; cols: { type: string; label: string; people: number; heats: { name: string; n: number; ll: number }[]; out: number | null; rule: string }[]; heats: number; ll: number; timed: boolean; text: string; foot: string }';
    public const PLAN = '{ rounds: { n: number; heats: number[]; Q: number; q: number; adv: number; type: string; label: string; rule: string }[]; finals: { n: number; Q: number; q: number; ll: number; a: number; b: number; name: string; from: string }[]; text: string; kind: string; races: number; heats: number; out: number; score: number; rec?: boolean; unmet?: boolean }';
    public const HEV = '{ id: string; code: string; name: string; name_en: string | null; kind: "heats"; base: ' . self::CFG . '; '
        . 'groups: { key: string; name: string; over: { format?: "A" | "B"; size?: number; fsize?: number; finals?: number; ll?: number; rounds?: number; pick?: string; style?: "fast" | "bal" | "more"; qrounds?: number; max_finals?: number }; n: number; seeded: number; para_run: boolean; unseeded: string[]; cfg: ' . self::CFG . ' & { points: boolean; run: boolean }; plan: ' . self::PLAN . ' | null; fits: boolean; rounds: number; final: boolean; round_done: boolean; can_advance: boolean; touched: boolean; '
        . 'standings: { complete: boolean; rows: { rank: number | null; pos: number | null; entry_id: string; detail: string; status: string; ll: boolean; fin: string; pts: number | null; val: number | null }[] } }[]; '
        . 'starts: { id: string; grp: string; grp_name: string; type: "heat" | "semi" | "final" | "pts" | "run"; round: number; heat: number; name: string; at: number | null; timed: boolean; ce: number | null; done: boolean; touched: boolean; seq: number; time: string; para: boolean; conf: "" | "ok" | "wait"; hold: string; hold_note: string; '
        . 'rows: { id: string; pos: number; place: number | null; time: number | null; status: "" | "DNS" | "DNF" | "DSQ"; mk: string; ll: boolean }[] }[]; '
        . 'entrants: Record<string, { id: string; bib: number | null; first: string; last: string; club: string | null; color: string; cancelled: boolean }> }';
    public const SCHED = 'items: { uid: string; code: string; grp: string; grp_name: string; round: number; heat: number; type: string; name: string; planned: boolean; start_id: string | null; n: number | null; started: boolean; done: boolean; live: boolean; seq: number; time: string; end: string; dur: number; laps: number; kind: string; phase: string; pause: boolean; warn: string; bad: boolean; rest: number | null }[]; '
        . 'warn: string[]; end: string | null; groups: { key: string; name: string }[]; '
        . 'cfg: { start: string; step: number; change: number; pause_from: string; pause_to: string; delay: number; mode: "group" | "alt"; order: string[]; laps: Record<string, { mpl?: number; R?: number; SF?: number; A?: number; B?: number; C?: number; D?: number }>; roundStart: Record<string, string>; rest: number; end: string; manual: string[] }';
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
    public static function states(array $race, ?array $settings = null, ?array &$sched = null): array
    {
        $P = Schedule::projects($race, $settings);
        $sched = Schedule::forRace($race, $P);
        $pos = [];
        foreach ($sched as $b) foreach ($b['items'] as $it) if ($it['start_id']) $pos[$it['start_id']] = [$it['seq'], $it['time']];
        $out = [];
        foreach ($P as [$ev, $p]) {
            $starts = $p['starts'];
            $set = $settings ?? (json_decode((string)$race['settings'], true) ?: []);
            $on = Confirm::on($race, $set);
            $cf = $on ? Confirm::heats($ev, Confirm::strict($set))['state'] : [];
            $hold = $on ? Confirm::holds($ev) : [];   // 2.9.68: důvod „K potvrzení“ od časoměřiče
            // 2.9.48: para jízdy para závodu mimo harmonogram – vlastní číslování 1, 2, 3… v disciplíně (kolo, jízda)
            $paraG = [];
            foreach ($p['groups'] as $g) if (!empty($g['para_run'])) $paraG[$g['key']] = true;
            $pn = [];
            $ps = array_values(array_filter($starts, fn($x) => isset($paraG[$x['grp']])));
            usort($ps, fn($a, $b) => [$a['round'], $a['heat'], $a['grp']] <=> [$b['round'], $b['heat'], $b['grp']]);
            foreach ($ps as $i => $x) $pn[$x['id']] = $i + 1;
            foreach ($starts as &$st) {
                $st['para'] = isset($pn[$st['id']]);
                [$st['seq'], $st['time']] = $st['para'] ? [$pn[$st['id']], ''] : ($pos[$st['id']] ?? [$st['seq'] + 1000, '']);
                $st['conf'] = $cf[$st['id']] ?? '';
                $st['hold'] = ($st['conf'] === 'wait' ? ($hold[$st['id']][0] ?? '') : '');
                $st['hold_note'] = ($st['conf'] === 'wait' ? ($hold[$st['id']][1] ?? '') : '');
            }
            unset($st);
            usort($starts, fn($a, $b) => [$a['para'], $a['seq']] <=> [$b['para'], $b['seq']]);
            $out[] = ['id' => $ev['id'], 'code' => $ev['code'], 'name' => $ev['name'], 'name_en' => $ev['name_en'], 'kind' => 'heats', 'base' => Heats::base($ev),
                'groups' => $p['groups'], 'starts' => $starts, 'entrants' => (object)$p['entrants']];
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
                'ret' => '{ rev: number; heats: ' . self::HEV . '[]; schedule: { base: string; ' . self::SCHED . ' }[] }',
                'run' => function (array $a) {
                    $h = self::states(self::race($a['race_id']), null, $sched);
                    $sc = [];
                    foreach ($sched as $b => $x) $sc[] = ['base' => $b] + $x;
                    return ['rev' => (int)Db::val('SELECT rev FROM races WHERE id = ?', [$a['race_id']]), 'heats' => $h, 'schedule' => $sc];
                },
            ],
            'heatsFormatSave' => [
                'auth' => 'race', 'write' => true,
                'args' => $id + [
                    'base' => ['type' => 'object', 'props' => [
                        'format' => ['type' => 'enum', 'values' => ['A', 'B']], 'size' => ['type' => 'int', 'min' => 2, 'max' => 30],
                        'hmin' => ['type' => 'int', 'min' => 0, 'max' => 30, 'opt' => true, 'def' => -1], 'tol' => ['type' => 'int', 'min' => 0, 'max' => 2, 'opt' => true, 'def' => -1],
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
                    foreach ($a['base'] as $k => $v) if (!in_array($k, ['hmin', 'tol'], true) || $v >= 0) $f[$k] = $v;   // 2.8.25: hmin, tol (-1 = beze změny)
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
            // 2.8.25: schéma kol (jako 0.21 heatsScheme) – plány plánovače pro skupinu nebo vlastní počet, i s neuloženými hodnotami (náhled)
            'heatsScheme' => [
                'auth' => 'race',
                'args' => $id + ['grp' => ['type' => 'string', 'max' => 40, 'opt' => true, 'def' => ''], 'n' => ['type' => 'int', 'min' => 0, 'max' => 500, 'opt' => true, 'def' => 0],
                    'base' => ['type' => 'any', 'opt' => true, 'def' => null], 'over' => ['type' => 'any', 'opt' => true, 'def' => null]],
                'ret' => '{ n: number; points: boolean; cfg: { format: string; size: number; hmin: number; tol: number; fsize: number; finals: number; ll: number; timed: boolean; style: string; qrounds: number; min_races: number; max_finals: number; rounds: number; pick: string }; '
                    . 'plans: (' . self::PLAN . ' & { scheme: ' . self::SCHEME . ' })[]; bscheme: ' . self::SCHEME . ' | null; cur: number; stored: string }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $ev = self::ev($a['race_id'], $a['event_id']);
                    $E = Heats::entrants($race, $ev);
                    $grp = (string)$a['grp'];
                    $f = Heats::format($ev);
                    if (is_array($a['base'])) foreach ($a['base'] as $k => $v) if (array_key_exists($k, Heats::DEFAULTS) && $k !== 'para_runs') $f[$k] = $v;
                    if ($grp !== '' && is_array($a['over'])) {
                        $g = (array)(($f['groups'] ?? [])[$grp] ?? []);
                        $o = isset($g['plan']) ? ['plan' => $g['plan']] : [];
                        foreach ($a['over'] as $k => $v) if (in_array($k, Heats::GRP_KEYS, true) && $v !== '' && $v !== null) $o[$k] = $v;
                        $f['groups'] = (array)($f['groups'] ?? []);
                        $f['groups'][$grp] = $o;
                    }
                    $ev2 = ['format' => json_encode($f, JSON_UNESCAPED_UNICODE)] + $ev;
                    $cfg = Heats::cfg($ev2, $grp, $E['groups'][$grp]['para_run'] ?? false);
                    $n = $a['n'] ?: count(array_filter($E['rows'], fn($r) => $r['grp'] === $grp && $r['ok']));
                    $lim = Heats::limits($cfg);
                    $plans = $cfg['points'] || $n < 1 ? [] : Planner::plans($n, $lim, 3);
                    $cur = 0;
                    if ($cfg['pick'] !== '') foreach ($plans as $i => $p) if ($p['text'] === $cfg['pick']) $cur = $i;
                    return ['n' => $n, 'points' => $cfg['points'], 'cfg' => array_diff_key($cfg, ['plan' => 1, 'points' => 1, 'run' => 1, 'para_runs' => 1]),
                        'plans' => array_map(fn($p) => $p + ['scheme' => Planner::toScheme($p, $n, $lim)], $plans), 'cur' => $cur,
                        'bscheme' => $cfg['points'] && !$cfg['run'] && $n > 0 ? Heats::pointsScheme($n, $cfg) : null,
                        'stored' => !$a['n'] && $cfg['plan'] ? (string)($cfg['plan']['text'] ?? '') : ''];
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
                'args' => $id + ['grp' => ['type' => 'string', 'max' => 40, 'opt' => true, 'null' => true], 'force' => ['type' => 'bool', 'opt' => true, 'def' => false],
                    'all' => ['type' => 'bool', 'opt' => true, 'def' => false]],   // 2.9.89: i nepřipravené
                'ret' => '{ people: number; heats: number; skipped: number; message: string }',
                'run' => function (array $a) {
                    $ev = self::ev($a['race_id'], $a['event_id']);
                    \Sup\Fed\Seeding::refresh(self::race($a['race_id']));   // nasazení z rankingu zmrazeného k datu závodu
                    $r = Heats::seed(self::race($a['race_id']), $ev, $a['grp'] ?? null, $a['force'], $a['all']);
                    Schedule::dropManual($a['race_id'], $ev['code'], $a['grp'] ?? null);
                    Audit::log('heats.seed', $a['event_id'], ['grp' => $a['grp'] ?? null, 'force' => $a['force']] + $r, $a['race_id']);
                    return $r + ['message' => I18n::t('heats.seeded', ['p' => $r['people'], 'h' => $r['heats']]) . ($r['skipped'] ? ' ' . I18n::t('heats.skipped', ['n' => $r['skipped']]) : '')];
                },
            ],
            // 2.9.89: kdo se nenasadí (nepřipravení: číslo, zaplaceno, prezentace)
            'heatsNotReady' => [
                'auth' => 'race',
                'args' => $id + ['grp' => ['type' => 'string', 'max' => 40, 'opt' => true, 'null' => true]],
                'ret' => '{ id: string; bib: number | null; name: string; grp: string; miss: ("bib" | "paid" | "present")[] }[]',
                'run' => fn(array $a) => Heats::notReady(self::race($a['race_id']), self::ev($a['race_id'], $a['event_id']), $a['grp'] ?? null),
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
            'scheduleSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'base' => ['type' => 'enum', 'values' => ['S', 'T']], 'cfg' => ['type' => 'object', 'props' => [
                    'start' => ['type' => 'string', 'max' => 5, 'opt' => true], 'step' => ['type' => 'int', 'min' => 0, 'max' => 120, 'opt' => true],
                    'change' => ['type' => 'int', 'min' => 0, 'max' => 60, 'opt' => true], 'pause_from' => ['type' => 'string', 'max' => 5, 'opt' => true],
                    'pause_to' => ['type' => 'string', 'max' => 5, 'opt' => true], 'mode' => ['type' => 'enum', 'values' => ['group', 'alt'], 'opt' => true],
                    'order' => ['type' => 'array', 'of' => ['type' => 'string', 'max' => 40], 'max' => 40, 'opt' => true], 'rest' => ['type' => 'int', 'min' => 0, 'max' => 240, 'opt' => true],
                    'end' => ['type' => 'string', 'max' => 5, 'opt' => true], 'laps' => ['type' => 'any', 'opt' => true], 'roundStart' => ['type' => 'any', 'opt' => true],
                ]]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $cfg = array_filter($a['cfg'], fn($v) => $v !== null);
                    Schedule::save(self::race($a['race_id']), $a['base'], $cfg);
                    Audit::log('schedule.save', null, ['base' => $a['base']] + $cfg, $a['race_id']);
                    return null;
                },
            ],
            'scheduleOrder' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'base' => ['type' => 'enum', 'values' => ['S', 'T']], 'op' => ['type' => 'enum', 'values' => ['move', 'place', 'auto', 'delay']],
                    'uid' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''], 'dir' => ['type' => 'int', 'min' => -1, 'max' => 1, 'opt' => true, 'def' => 0],
                    'before' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''], 'minutes' => ['type' => 'int', 'min' => -240, 'max' => 240, 'opt' => true, 'def' => 0],
                    'reset' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => '{ message: string }',
                'run' => function (array $a) {
                    $m = Schedule::order(self::race($a['race_id']), $a['base'], $a);
                    Audit::log('schedule.order', null, array_diff_key($a, ['race_id' => 1]), $a['race_id']);
                    return ['message' => $m];
                },
            ],
            'heatsMove' => [
                'auth' => 'race', 'write' => true,
                'args' => $id + ['entry_id' => 'ulid', 'start_id' => 'ulid'],
                'ret' => '{ message: string }',
                'run' => function (array $a) {
                    $m = Heats::move(self::race($a['race_id']), self::ev($a['race_id'], $a['event_id']), $a['entry_id'], $a['start_id']);
                    Audit::log('heats.move', $a['entry_id'], ['to' => $a['start_id']], $a['race_id']);
                    return ['message' => $m];
                },
            ],
            'heatsAddOptions' => [
                'auth' => 'race',
                'args' => $id + ['entry_id' => 'ulid'],
                'ret' => '{ grp: string; blocked: string; rounds: { round: number; suggest: string; heats: { id: string; name: string; n: number; touched: boolean }[] }[] }',
                'run' => fn(array $a) => Heats::addOptions(self::race($a['race_id']), self::ev($a['race_id'], $a['event_id']), $a['entry_id']),
            ],
            'heatsAdd' => [
                'auth' => 'race', 'write' => true,
                'args' => $id + ['entry_id' => 'ulid', 'start_ids' => ['type' => 'array', 'of' => 'ulid', 'max' => 10]],
                'ret' => '{ message: string }',
                'run' => function (array $a) {
                    $m = Heats::add(self::race($a['race_id']), self::ev($a['race_id'], $a['event_id']), $a['entry_id'], $a['start_ids']);
                    Audit::log('heats.add', $a['entry_id'], ['starts' => $a['start_ids']], $a['race_id']);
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
