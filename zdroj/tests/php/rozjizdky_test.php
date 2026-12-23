<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Core\Ulid;
use Sup\Domain\Heats;
use Sup\Domain\Planner as PL;

/** Závod se sprintem: n mužů Open, m žen Open (nasazení podle pořadí), čísla 1… */
function hz_setup(int $men, int $women = 0, array $events = ['S', 'T']): array
{
    $r = Kernel::call('raceCreate', ['name' => 'Sprint test', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => $events]);
    $cat = array_column($r['categories'], 'id', 'name');
    $ev = array_column($r['events'], 'id', 'code');
    $e = [];
    for ($i = 1; $i <= $men; $i++) $e['M' . $i] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Muž' . $i, 'last_name' => 'Test', 'gender' => 'M'],
        'category_id' => $cat['Open – Muži'], 'events' => [$events[0]], 'bib' => $i, 'seed' => $i])['id'];
    for ($i = 1; $i <= $women; $i++) $e['F' . $i] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Žena' . $i, 'last_name' => 'Test', 'gender' => 'F'],
        'category_id' => $cat['Open – Ženy'], 'events' => [$events[0]], 'bib' => 100 + $i, 'seed' => $i])['id'];
    return [$r, $ev[$events[0]], $e, $cat];
}
function hz_state(string $rid, string $evId): array
{
    foreach (Kernel::call('heatsState', ['race_id' => $rid])['heats'] as $h) if ($h['id'] === $evId) return $h;
    throw new RuntimeException('ev');
}
function hz_push(string $rid, string $evId, array $list): array
{
    $now = (int)floor(microtime(true) * 1000);
    $events = array_map(fn($x) => $x + ['id' => Ulid::new(), 'event_id' => $evId, 'at_raw' => $now, 'offset' => 0, 'data' => []], $list);
    $res = Kernel::call('timingPush', ['race_id' => $rid, 'device' => ['id' => '01JDEVCE000000000000000000', 'name' => 'Test'], 'events' => $events]);
    return array_map(fn($r, $i) => $r + ['sent_id' => $events[$i]['id']], $res['results'], array_keys($res['results']));
}
/** Výsledek rozjížďky: pořadí podle seznamu ID (časy po sekundách). */
function hz_result(string $rid, string $evId, array $start, array $order, array $status = []): void
{
    $rows = [];
    foreach ($order as $i => $id) $rows[] = ['id' => $id, 'place' => $i + 1, 'time' => 60000 + $i * 1000, 'status' => ''];
    foreach ($status as $id => $s) $rows[] = ['id' => $id, 'place' => null, 'time' => null, 'status' => $s];
    hz_push($rid, $evId, [['type' => 'result', 'start_id' => $start['id'], 'data' => ['rows' => $rows]]]);
}
/** Dojede všechny rozjížďky kola podle pořadí na startu (dráha 1 vyhraje). */
function hz_ride(string $rid, string $evId, string $grp, int $round): void
{
    foreach (hz_state($rid, $evId)['starts'] as $s) if ($s['grp'] === $grp && $s['round'] === $round)
        hz_result($rid, $evId, $s, array_column($s['rows'], 'id'));
}

return [
    'Plánovač (0.21): vlastnosti plánů a konkrétní případy' => function () {
        $bad = [];
        foreach ([[6, false, 0], [10, true, 1], [10, false, 2], [8, true, 3]] as [$hmax, $timed, $fin]) {
            $c = PL::norm(['hmax' => $hmax, 'timed' => $timed, 'finals' => $fin]);
            for ($n = 1; $n <= 60; $n++) foreach (PL::plans($n, $c, 3) as $p) {
                $prev = $n;
                foreach ($p['rounds'] as $r) { if ($r['n'] !== $prev || array_sum($r['heats']) !== $r['n'] || (!$timed && $r['q'])) $bad[] = "$n {$p['text']}"; $prev = $r['adv']; }
                if (array_sum(array_column($p['finals'], 'n')) !== $prev) $bad[] = "$n finále {$p['text']}";
            }
        }
        T::eq([], array_slice($bad, 0, 3));
        $tx = fn(int $n, array $c) => PL::best($n, $c)['text'] ?? '';
        T::eq('Rozjížďky 2× (11, 10) → finále A 10', $tx(21, ['hmax' => 10, 'timed' => false, 'finals' => 1]));
        T::eq('finále A 8', $tx(8, ['hmax' => 10, 'finals' => 1]));
        T::eq('Rozjížďky 2× (7) → finále A 10 + B 4', $tx(14, ['hmax' => 10, 'timed' => false, 'finals' => 0]));
        T::eq(3, count(PL::plans(30, ['hmax' => 10, 'timed' => false, 'finals' => 1], 3)));
    },
    'Had, rozdělení finále, bodovaná kola (různí soupeři, stálý los)' => function () {
        $l = array_map(fn($i) => (object)['id' => "e$i", 'seed' => $i], range(1, 7));
        T::eq([['e1', 'e6', 'e7'], ['e2', 'e5'], ['e3', 'e4']], array_map(fn($h) => array_column($h, 'id'), Heats::snake($l, 3)));
        T::eq([7, 7, 6], array_map('count', Heats::splitFinals(range(1, 20), 8, 0)), 'co nejrovnoměrněji');
        T::eq([7, 8], array_map('count', Heats::splitFinals(range(1, 15), 8, 0, 1)));
        $list = array_map(fn($i) => (object)['id' => sprintf('e%02d', $i)], range(1, 16));
        $a = Heats::pointsRounds($list, 2, 3, 'x');
        T::eq($a, Heats::pointsRounds($list, 2, 3, 'x'), 'stálý los');
        T::eq(3, count($a));
        T::eq([8, 8], array_map('count', $a[1]));
        // 2. kolo: nejlepší dva v různých rozjížďkách
        $where = [];
        foreach ($a[1] as $hi => $h) foreach ($h as $x) $where[$x->id] = $hi;
        T::ok($where['e01'] !== $where['e02']);
    },
    'Formát A: nasazení podle plánu, zápis výsledků, značky Q, další kolo, finále, pořadí' => function () {
        T::fresh();
        [$r, $S, $e, $cat] = hz_setup(14);
        Kernel::call('heatsFormatSave', ['race_id' => $r['id'], 'event_id' => $S, 'base' => ['format' => 'A', 'size' => 10, 'fsize' => 0, 'finals' => 0, 'll' => 0, 'timed' => false,
            'style' => 'bal', 'rounds' => 3, 'para_runs' => 3, 'min_races' => 1, 'qrounds' => 0, 'max_finals' => 4], 'groups' => []]);
        $g = $cat['Open – Muži'];
        $plans = Kernel::call('heatsPlans', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g]);
        T::eq(14, $plans['n']);
        T::eq('Rozjížďky 2× (7) → finále A 10 + B 4', $plans['plans'][0]['text']);
        // 2.8.25: schéma kol – sloupce kol, vlastní počet, neuložené hodnoty kategorie
        $sc = Kernel::call('heatsScheme', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g]);
        T::eq([14, 0, ''], [$sc['n'], $sc['cur'], $sc['stored']]);
        T::eq(['heat', 'final'], array_column($sc['plans'][0]['scheme']['cols'], 'type'));
        T::eq([7, 7], array_column($sc['plans'][0]['scheme']['cols'][0]['heats'], 'n'));
        T::eq(['A', 'B'], array_map(fn($h) => substr($h['name'], -1), $sc['plans'][0]['scheme']['cols'][1]['heats']));
        T::eq(40, Kernel::call('heatsScheme', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g, 'n' => 40])['n']);
        $o = Kernel::call('heatsScheme', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g, 'over' => ['size' => 6, 'finals' => 1]]);
        T::eq([6, 1], [$o['cfg']['size'], $o['cfg']['finals']]);
        T::ok(count($o['plans'][0]['scheme']['cols'][0]['heats']) >= 3, 'menší rozjížďky → víc rozjížděk');
        T::eq(1, count(end($o['plans'][0]['scheme']['cols'])['heats']), 'jen finále A');
        T::eq(10, Kernel::call('heatsScheme', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g])['cfg']['size'], 'náhled nic neuloží');
        T::eq(true, Kernel::call('heatsScheme', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g, 'base' => ['format' => 'B']])['points']);
        $res = Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $S]);
        T::eq([14, 2], [$res['people'], $res['heats']]);
        T::ok(Kernel::call('heatsScheme', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g])['stored'] !== '', 'nasazený plán');
        $st = hz_state($r['id'], $S);
        T::eq(2, count($st['starts']));
        // had podle nasazení: 1, 4, 5, 8… v rozjížďce 1
        $first = array_map(fn($x) => ((array)$st['entrants'])[$x['id']]['bib'], $st['starts'][0]['rows']);
        T::eq([1, 4, 5, 8, 9, 12, 13], $first);
        T::eq(false, $st['groups'][0]['can_advance']);
        // dojetá 1. rozjížďka: Q pro 5 prvních (bez časů: místa z každé rozjížďky)
        hz_result($r['id'], $S, $st['starts'][0], array_column($st['starts'][0]['rows'], 'id'));
        $st = hz_state($r['id'], $S);
        T::eq(['>A', '>A', '>A', '>A', '>A', '>B', '>B'], array_column($st['starts'][0]['rows'], 'mk'));
        hz_ride($r['id'], $S, $g, 1);
        $st = hz_state($r['id'], $S);
        T::ok($st['groups'][0]['can_advance']);
        // přenasazení s výsledky jen s potvrzením
        T::err('CONFLICT', fn() => Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g]));
        $m = Kernel::call('heatsAdvance', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g]);
        T::ok(str_contains($m['message'], 'finále'));
        $st = hz_state($r['id'], $S);
        $fin = array_values(array_filter($st['starts'], fn($s) => $s['type'] === 'final'));
        T::eq([2, 1], array_column($fin, 'heat'), 'finále B jede před A');
        T::eq([4, 10], [count($fin[0]['rows']), count($fin[1]['rows'])]);
        T::err('VALIDATION', fn() => Kernel::call('heatsAdvance', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g]));
        foreach ($fin as $f) hz_result($r['id'], $S, $f, array_column($f['rows'], 'id'));
        $st = hz_state($r['id'], $S);
        $stand = $st['groups'][0]['standings'];
        T::ok($stand['complete']);
        T::eq(range(1, 14), array_column($stand['rows'], 'rank'));
        T::eq('A', $stand['rows'][0]['fin']);
        T::eq('B', $stand['rows'][13]['fin']);
        // smazání finále a znovu
        Kernel::call('heatsUndo', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g, 'force' => true]);
        T::eq(2, count(hz_state($r['id'], $S)['starts']));
        T::err('VALIDATION', fn() => Kernel::call('heatsUndo', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g]));
    },
    'Lucky losers: nejlepší z dojetého finále B do finále A' => function () {
        T::fresh();
        [$r, $S, $e, $cat] = hz_setup(15);
        Kernel::call('heatsFormatSave', ['race_id' => $r['id'], 'event_id' => $S, 'base' => ['format' => 'A', 'size' => 8, 'fsize' => 0, 'finals' => 0, 'll' => 1, 'timed' => false,
            'style' => 'bal', 'rounds' => 3, 'para_runs' => 3, 'min_races' => 1, 'qrounds' => 0, 'max_finals' => 4], 'groups' => []]);
        $g = $cat['Open – Muži'];
        Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $S]);
        hz_ride($r['id'], $S, $g, 1);
        Kernel::call('heatsAdvance', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g]);
        $st = hz_state($r['id'], $S);
        $fb = array_values(array_filter($st['starts'], fn($s) => $s['type'] === 'final' && $s['heat'] === 2))[0];
        $fa = array_values(array_filter($st['starts'], fn($s) => $s['type'] === 'final' && $s['heat'] === 1))[0];
        $nA = count($fa['rows']);
        hz_result($r['id'], $S, $fb, array_column($fb['rows'], 'id'));
        $st = hz_state($r['id'], $S);
        $fa2 = array_values(array_filter($st['starts'], fn($s) => $s['id'] === $fa['id']))[0];
        T::eq($nA + 1, count($fa2['rows']));
        $ll = array_values(array_filter($fa2['rows'], fn($x) => $x['ll']));
        T::eq($fb['rows'][0]['id'], $ll[0]['id'], 'vítěz finále B je lucky loser');
    },
    'Formát B: bodovaná kola, body se škrtem, finále podle bodů' => function () {
        T::fresh();
        [$r, $S, $e, $cat] = hz_setup(12);
        Kernel::call('heatsFormatSave', ['race_id' => $r['id'], 'event_id' => $S, 'base' => ['format' => 'B', 'size' => 6, 'fsize' => 6, 'finals' => 0, 'll' => 0, 'timed' => true,
            'style' => 'bal', 'rounds' => 3, 'para_runs' => 3, 'min_races' => 1, 'qrounds' => 0, 'max_finals' => 4], 'groups' => []]);
        $g = $cat['Open – Muži'];
        // 2.8.26: schéma kol formátu B – 3 bodovaná kola po 2 rozjížďkách, finále A + B podle bodů; kategorie může mít vlastní hodnoty
        $sc = Kernel::call('heatsScheme', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g]);
        T::eq(true, $sc['points']);
        T::eq(['pts', 'pts', 'pts', 'final'], array_column($sc['bscheme']['cols'], 'type'));
        T::eq([[6, 6], [6, 6]], [array_column($sc['bscheme']['cols'][0]['heats'], 'n'), array_column($sc['bscheme']['cols'][3]['heats'], 'n')]);
        T::eq(8, $sc['bscheme']['heats']);
        T::eq(['pts', 'pts', 'final'], array_column(Kernel::call('heatsScheme', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g, 'over' => ['rounds' => 2]])['bscheme']['cols'], 'type'));
        T::eq(false, Kernel::call('heatsScheme', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g, 'over' => ['format' => 'A']])['points'], 'kategorie může mít formát A');
        $res = Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $S]);
        T::eq(6, $res['heats'], '3 kola × 2 rozjížďky');
        foreach ([1, 2, 3] as $rd) hz_ride($r['id'], $S, $g, $rd);
        $st = hz_state($r['id'], $S);
        T::ok($st['groups'][0]['can_advance']);
        T::ok(str_contains($st['groups'][0]['standings']['rows'][0]['detail'], 'b.'));
        Kernel::call('heatsAdvance', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g]);
        $fin = array_values(array_filter(hz_state($r['id'], $S)['starts'], fn($s) => $s['type'] === 'final'));
        T::eq(2, count($fin));
        T::eq(6, count($fin[1]['rows']));
    },
    'Časomíra: start, pořadí klepnutím s časy, stav, VRÁTIT, PIN jen rozjížďky závodu' => function () {
        T::fresh();
        [$r, $S, $e, $cat] = hz_setup(4);
        Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $S]);
        $s = hz_state($r['id'], $S)['starts'][0];
        T::eq('final', $s['type']);
        $now = (int)floor(microtime(true) * 1000);
        [$a] = hz_push($r['id'], $S, [['type' => 'hstart', 'start_id' => $s['id'], 'at_raw' => $now - 90000]]);
        T::eq('ok', $a['kind']);
        $taps = hz_push($r['id'], $S, [
            ['type' => 'tap', 'start_id' => $s['id'], 'entrant_id' => $e['M3'], 'at_raw' => $now - 30000],
            ['type' => 'tap', 'start_id' => $s['id'], 'entrant_id' => $e['M1'], 'at_raw' => $now - 29000],
            ['type' => 'tap', 'start_id' => $s['id'], 'entrant_id' => $e['M3'], 'at_raw' => $now - 28000],
            ['type' => 'hstatus', 'start_id' => $s['id'], 'entrant_id' => $e['M4'], 'data' => ['status' => 'DNF']],
        ]);
        T::eq(['tap', 'tap', 'ignored', 'ok'], array_column($taps, 'kind'));
        $s = hz_state($r['id'], $S)['starts'][0];
        $by = array_column($s['rows'], null, 'id');
        T::eq([1, 60000], [$by[$e['M3']]['place'], $by[$e['M3']]['time']]);
        T::eq([2, 61000], [$by[$e['M1']]['place'], $by[$e['M1']]['time']]);
        T::eq('DNF', $by[$e['M4']]['status']);
        // VRÁTIT prvního dojezdu → M1 je první, M3 platí až druhé klepnutí
        hz_push($r['id'], $S, [['type' => 'void', 'data' => ['ref' => $taps[0]['sent_id']]]]);
        $by = array_column(hz_state($r['id'], $S)['starts'][0]['rows'], null, 'id');
        T::eq([1, 2, 62000], [$by[$e['M1']]['place'], $by[$e['M3']]['place'], $by[$e['M3']]['time']]);
        // neplatná rozjížďka
        [$x] = hz_push($r['id'], $S, [['type' => 'tap', 'start_id' => Ulid::new(), 'entrant_id' => $e['M2']]]);
        T::eq(false, $x['ok']);
        // PIN smí stav i zápis, ne nasazení
        $pin = Kernel::call('pinCreate', ['race_id' => $r['id'], 'label' => 'Cíl', 'valid_from' => time() - 10, 'valid_to' => time() + 3600]);
        $_COOKIE = []; \Sup\Core\Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
        $me = Kernel::call('loginPin', ['slug' => $r['slug'], 'pin' => $pin['pin']]);
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $me['csrf'];
        T::eq('tap', hz_push($r['id'], $S, [['type' => 'tap', 'start_id' => $s['id'], 'entrant_id' => $e['M2']]])[0]['kind']);
        T::eq(2, count(Kernel::call('heatsState', ['race_id' => $r['id']])['heats']), 'S i T');
        T::err('FORBIDDEN', fn() => Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $S]));
    },
    'Para závod: časované jízdy, součet bez nejhorší × faktor' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Para', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['S']]);
        Db::update('races', ['settings' => json_encode(['v1' => ['para' => ['mode' => 'race']]])], 'id = ?', [$r['id']]);
        $cat = array_column($r['categories'], 'id', 'name');
        $S = $r['events'][0]['id'];
        $ids = [];
        foreach (['PD1', 'PD4', ''] as $i => $pd) $ids[] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => "P$i", 'last_name' => 'Para', 'gender' => 'M', 'para_class' => $pd],
            'category_id' => $cat['ParaSup – Muži'], 'events' => ['S'], 'bib' => $i + 1])['id'];
        $res = Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $S]);
        T::eq(3, $res['heats'], '3 jízdy');
        $st = hz_state($r['id'], $S);
        T::ok($st['groups'][0]['para_run']);
        T::eq('run', $st['starts'][0]['type']);
        foreach ($st['starts'] as $k => $s) hz_push($r['id'], $S, [['type' => 'result', 'start_id' => $s['id'], 'data' => ['rows' => [
            ['id' => $ids[0], 'place' => null, 'time' => 100000 + $k * 10000, 'status' => ''], ['id' => $ids[1], 'place' => null, 'time' => 80000, 'status' => ''],
            ['id' => $ids[2], 'place' => null, 'time' => 70000, 'status' => '']]]]]);
        $stand = hz_state($r['id'], $S)['groups'][0]['standings'];
        T::ok($stand['complete']);
        // P0: (100 + 110) × 0,6782 = 142,4 s; P1: 160 × 0,8536 = 136,6 s; P2 bez třídy 140 s
        T::eq([$ids[1], $ids[2], $ids[0]], array_column($stand['rows'], 'entry_id'));
        T::eq(142400, $stand['rows'][2]['val']);
        // 2.8.6: start a cíl klepnutím zapíšou čas jízdy i u Sprintu bez měření časů (formát B)
        $f = json_decode((string)Db::val('SELECT format FROM race_events WHERE id = ?', [$S]), true) ?: [];
        Db::update('race_events', ['format' => json_encode(['timed' => false, 'format' => 'B'] + $f)], 'id = ?', [$S]);
        hz_push($r['id'], $S, [['type' => 'hcancel', 'start_id' => $st['starts'][0]['id']]]);
        $t0 = (int)floor(microtime(true) * 1000) + 500;   // po zrušení startu (server přijme nejvýš 5 s do budoucna)
        hz_push($r['id'], $S, [['type' => 'hstart', 'start_id' => $st['starts'][0]['id'], 'at_raw' => $t0],
            ['type' => 'tap', 'start_id' => $st['starts'][0]['id'], 'entrant_id' => $ids[1], 'at_raw' => $t0 + 3700]]);
        $row = array_values(array_filter(hz_state($r['id'], $S)['starts'][0]['rows'], fn($x) => $x['id'] === $ids[1]))[0];
        T::eq(3700, $row['time'], 'čas z klepnutí');
    },
    'Para jízdy para závodu (2.9.48): mimo harmonogram ostatních, vlastní číslování' => function () {
        T::fresh();
        [$r, $S, $e, $cat] = hz_setup(8, 0, ['S']);
        $s = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r['id']]), true) ?: [];
        $s['para']['mode'] = 'race';
        Db::exec('UPDATE races SET settings = ? WHERE id = ?', [json_encode($s), $r['id']]);
        foreach (['PD1', 'PD2', 'PD3'] as $i => $pd) Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Para' . $i, 'last_name' => 'T', 'gender' => 'M', 'para_class' => $pd],
            'category_id' => $cat['ParaSup – Muži'], 'events' => ['S'], 'bib' => 50 + $i]);
        $st = hz_state($r['id'], $S);
        foreach ($st['groups'] as $g) Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $S, 'grp' => $g['key']]);
        $st = hz_state($r['id'], $S);
        $para = array_values(array_filter($st['starts'], fn($x) => $x['para']));
        $other = array_values(array_filter($st['starts'], fn($x) => !$x['para']));
        T::ok(count($para) >= 3 && count($other) >= 1, 'para i běžné jízdy');
        T::eq(range(1, count($para)), array_column($para, 'seq'), 'para jízdy číslované 1, 2, 3…');
        T::eq(range(1, count($other)), array_column($other, 'seq'), 'běžné rozjížďky bez para jízd v číslování');
        T::eq(['', ''], [$para[0]['time'], $para[1]['time']], 'para jízdy bez času z harmonogramu');
        $sc = Kernel::call('heatsState', ['race_id' => $r['id']])['schedule'];
        $ids = array_column($para, 'id');
        T::ok(!str_contains(json_encode($sc), $ids[0]), 'para jízda není v harmonogramu');
    },
];
