<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Core\Ulid;

/** Závod se sprintem: muži a ženy Open (nasazení podle pořadí). */
function hg_setup(int $men, int $women, array $events = ['S', 'R']): array
{
    $r = Kernel::call('raceCreate', ['name' => 'Den test', 'date_from' => '2030-06-01', 'status' => 'live', 'events' => $events]);
    $cat = array_column($r['categories'], 'id', 'name');
    $e = [];
    for ($i = 1; $i <= $men; $i++) $e['M' . $i] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Muž' . $i, 'last_name' => 'Test', 'gender' => 'M', 'birth_year' => 1990],
        'category_id' => $cat['Open – Muži'], 'events' => ['S'], 'bib' => $i, 'seed' => $i])['id'];
    for ($i = 1; $i <= $women; $i++) $e['F' . $i] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Žena' . $i, 'last_name' => 'Test', 'gender' => 'F', 'birth_year' => 1990],
        'category_id' => $cat['Open – Ženy'], 'events' => ['S'], 'bib' => 100 + $i, 'seed' => $i])['id'];
    return [$r, array_column($r['events'], 'id', 'code'), $e, $cat];
}
function hg_state(string $rid): array { return Kernel::call('heatsState', ['race_id' => $rid]); }

return [
    'Přesun závodníka mezi rozjížďkami a dodatečné zařazení' => function () {
        T::fresh();
        [$r, $ev, $e, $cat] = hg_setup(12, 0);
        Kernel::call('heatsFormatSave', ['race_id' => $r['id'], 'event_id' => $ev['S'], 'base' => ['format' => 'A', 'size' => 6, 'fsize' => 0, 'finals' => 0, 'll' => 0, 'timed' => true,
            'style' => 'bal', 'rounds' => 3, 'para_runs' => 3, 'min_races' => 1, 'qrounds' => 0, 'max_finals' => 4], 'groups' => []]);
        Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $ev['S']]);
        $st = hg_state($r['id'])['heats'][0]['starts'];
        T::eq(2, count($st));
        [$a, $b] = $st;
        $who = $a['rows'][0]['id'];
        Kernel::call('heatsMove', ['race_id' => $r['id'], 'event_id' => $ev['S'], 'entry_id' => $who, 'start_id' => $b['id']]);
        $st = array_column(hg_state($r['id'])['heats'][0]['starts'], null, 'id');
        T::eq([5, 7], [count($st[$a['id']]['rows']), count($st[$b['id']]['rows'])]);
        T::eq(range(1, 5), array_column($st[$a['id']]['rows'], 'pos'), 'dráhy přečíslované');
        // pozdní přihláška → nenasazený → zařazení do méně plné rozjížďky
        $late = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Pozdní', 'last_name' => 'Test', 'gender' => 'M'], 'category_id' => $cat['Open – Muži'], 'events' => ['S'], 'bib' => 50])['id'];
        $g = hg_state($r['id'])['heats'][0]['groups'][0];
        T::eq([$late], $g['unseeded']);
        $o = Kernel::call('heatsAddOptions', ['race_id' => $r['id'], 'event_id' => $ev['S'], 'entry_id' => $late]);
        T::eq($a['id'], $o['rounds'][0]['suggest']);
        Kernel::call('heatsAdd', ['race_id' => $r['id'], 'event_id' => $ev['S'], 'entry_id' => $late, 'start_ids' => [$a['id']]]);
        T::eq([], hg_state($r['id'])['heats'][0]['groups'][0]['unseeded']);
        // rozjížďka s výsledkem se už nemění
        Kernel::call('timingPush', ['race_id' => $r['id'], 'device' => ['id' => Ulid::new(), 'name' => 't'], 'events' => [['id' => Ulid::new(), 'event_id' => $ev['S'], 'type' => 'hstart', 'start_id' => $a['id'], 'at_raw' => (int)(microtime(true) * 1000)]]]);
        T::err('VALIDATION', fn() => Kernel::call('heatsMove', ['race_id' => $r['id'], 'event_id' => $ev['S'], 'entry_id' => $who, 'start_id' => $a['id']]));
    },
    'Harmonogram: časy, pauza, plánovaná kola, ruční pořadí, zpoždění, kontrola kol' => function () {
        T::fresh();
        [$r, $ev, $e, $cat] = hg_setup(12, 4);
        Kernel::call('heatsFormatSave', ['race_id' => $r['id'], 'event_id' => $ev['S'], 'base' => ['format' => 'A', 'size' => 6, 'fsize' => 0, 'finals' => 0, 'll' => 0, 'timed' => true,
            'style' => 'bal', 'rounds' => 3, 'para_runs' => 3, 'min_races' => 1, 'qrounds' => 0, 'max_finals' => 4], 'groups' => []]);
        // před nasazením: plánovaná kola podle plánu skupin
        $sc = hg_state($r['id'])['schedule'][0];
        T::eq('S', $sc['base']);
        T::ok(count($sc['items']) >= 4 && $sc['items'][0]['planned']);
        Kernel::call('scheduleSave', ['race_id' => $r['id'], 'base' => 'S', 'cfg' => ['start' => '10:00', 'step' => 10, 'change' => 0, 'pause_from' => '10:25', 'pause_to' => '11:00',
            'laps' => ['*' => ['mpl' => '', 'R' => 1]], 'rest' => 30, 'end' => '10:30']]);
        T::err('VALIDATION', fn() => Kernel::call('scheduleSave', ['race_id' => $r['id'], 'base' => 'S', 'cfg' => ['start' => '25:99']]));
        Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $ev['S']]);
        $H = hg_state($r['id']);
        $sc = $H['schedule'][0];
        T::eq(['10:00', '10:10', '11:00'], array_slice(array_column($sc['items'], 'time'), 0, 3), 'jízda, která by nestihla pauzu, je až po ní');
        T::ok($sc['items'][2]['pause']);
        T::ok(count($sc['warn']) >= 1, 'konec po nastaveném konci');
        // čísla jízd z harmonogramu i v časomíře
        T::eq(array_column(array_filter($sc['items'], fn($x) => $x['start_id']), 'seq'), array_column($H['heats'][0]['starts'], 'seq'));
        // ruční pořadí: první jízda o místo dolů; finále nejde před rozjížďky
        $u0 = $sc['items'][0]['uid'];
        Kernel::call('scheduleOrder', ['race_id' => $r['id'], 'base' => 'S', 'op' => 'move', 'uid' => $u0, 'dir' => 1]);
        T::eq($u0, hg_state($r['id'])['schedule'][0]['items'][1]['uid']);
        $fin = array_values(array_filter($sc['items'], fn($x) => $x['type'] === 'final' && $x['planned']));
        T::ok(count($fin) > 0, 'finále je v harmonogramu jako plánované');
        T::err('VALIDATION', fn() => Kernel::call('scheduleOrder', ['race_id' => $r['id'], 'base' => 'S', 'op' => 'place', 'uid' => end($fin)['uid'], 'before' => $u0]));
        Kernel::call('scheduleOrder', ['race_id' => $r['id'], 'base' => 'S', 'op' => 'delay', 'minutes' => 15]);
        T::eq('10:15', hg_state($r['id'])['schedule'][0]['items'][0]['time']);
        Kernel::call('scheduleOrder', ['race_id' => $r['id'], 'base' => 'S', 'op' => 'auto']);
        T::eq($u0, hg_state($r['id'])['schedule'][0]['items'][0]['uid']);
        // přenasazení vrátí skupinu do automatického pořadí
        Kernel::call('scheduleOrder', ['race_id' => $r['id'], 'base' => 'S', 'op' => 'move', 'uid' => $u0, 'dir' => 1]);
        Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $ev['S'], 'grp' => explode('|', $u0)[1]]);
        T::eq([], array_values(array_filter(json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r['id']]), true)['schedule']['S']['manual'], fn($u) => str_contains($u, explode('|', $u0)[1]))));
    },
    'Harmonogram 2.9.4 (jako 0.21): odpočinek, souhrn po kolech, závodník ve dvou kategoriích, kola pro každé finále' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Odpočinek test', 'date_from' => '2030-06-01', 'status' => 'live', 'events' => ['S', 'PS']]);
        $cat = array_column($r['categories'], 'id', 'name');
        $ev = array_column($r['events'], 'id', 'code');
        for ($i = 1; $i <= 12; $i++) Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Muž' . $i, 'last_name' => 'Dvojí', 'gender' => 'M', 'birth_year' => 1990],
            'category_id' => $cat['Open – Muži'], 'events' => $i <= 4 ? ['S', 'PS'] : ['S'], 'bib' => $i, 'seed' => $i]);
        $fmt = ['format' => 'A', 'size' => 6, 'fsize' => 0, 'finals' => 0, 'll' => 0, 'timed' => true, 'style' => 'bal', 'rounds' => 3, 'para_runs' => 3, 'min_races' => 1, 'qrounds' => 0, 'max_finals' => 4];
        foreach (['S', 'PS'] as $c) { Kernel::call('heatsFormatSave', ['race_id' => $r['id'], 'event_id' => $ev[$c], 'base' => $fmt, 'groups' => []]); Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $ev[$c]]); }
        Kernel::call('scheduleSave', ['race_id' => $r['id'], 'base' => 'S', 'cfg' => ['start' => '10:00', 'step' => 10, 'change' => 0, 'laps' => ['*' => ['mpl' => '', 'R' => 1]], 'rest' => 30]]);
        $sc = hg_state($r['id'])['schedule'][0];
        $it = $sc['items'];
        // odpočinek od předchozího kola kategorie se počítá vždy (první kolo nemá)
        T::eq(null, $it[0]['rest']);
        $later = array_values(array_filter($it, fn($x) => $x['type'] !== 'heat' || $x['round'] > 1));
        T::ok($later && is_int($later[0]['rest']), 'další kolo má odpočinek v minutách');
        // Muž1–4 jedou Sprint i Prone Sprint: prone rozjížďka hned po sprintu → upozornění u řádku i v souhrnu
        $twice = array_values(array_filter($it, fn($x) => str_contains($x['warn'], 'jede i')));
        T::ok(count($twice) >= 1, 'upozornění u jízdy');
        T::ok((bool)array_filter($sc['warn'], fn($w) => str_contains($w, 'start ve dvou kategoriích potřebuje aspoň 30 min')), 'souhrn');
        // souhrn po kolech: pauza 30 min se mezi koly nevejde
        T::ok((bool)array_filter($sc['warn'], fn($w) => str_contains($w, 'min pauzy (nastaveno 30 min)')), 'pauza mezi koly v souhrnu');
        // kola pro každé finále: C má vlastní hodnotu, D bez hodnoty jede jako B
        $c = \Sup\Domain\Schedule::cfg(['schedule' => ['S' => ['change' => 1, 'laps' => ['*' => ['mpl' => '2', 'A' => 3, 'B' => 2, 'C' => 4]]]]], 'S');
        T::eq([7, 3], \Sup\Domain\Schedule::duration($c, 'x', 'final', 1));
        T::eq([5, 2], \Sup\Domain\Schedule::duration($c, 'x', 'final', 2));
        T::eq([9, 4], \Sup\Domain\Schedule::duration($c, 'x', 'final', 3));
        T::eq([5, 2], \Sup\Domain\Schedule::duration($c, 'x', 'final', 4));
    },
    'Tabule 2.9.5: Právě dojeto = poslední zapsaná rozjížďka (i bez startu z časomíry)' => function () {
        T::fresh();
        [$r, $ev] = hg_setup(12, 0);
        Kernel::call('heatsFormatSave', ['race_id' => $r['id'], 'event_id' => $ev['S'], 'base' => ['format' => 'A', 'size' => 6, 'fsize' => 0, 'finals' => 0, 'll' => 0, 'timed' => true,
            'style' => 'bal', 'rounds' => 3, 'para_runs' => 3, 'min_races' => 1, 'qrounds' => 0, 'max_finals' => 4], 'groups' => []]);
        Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $ev['S']]);
        [$a, $b] = hg_state($r['id'])['heats'][0]['starts'];
        $now = (int)(microtime(true) * 1000);
        $dev = ['id' => Ulid::new(), 'name' => 't'];
        $res = fn(array $s, int $at) => ['id' => Ulid::new(), 'event_id' => $ev['S'], 'type' => 'result', 'start_id' => $s['id'], 'at_raw' => $at,
            'data' => ['rows' => array_map(fn($x) => ['id' => $x['id'], 'place' => $x['pos'], 'time' => null, 'status' => ''], $s['rows'])]];
        // rozjížďka 1: start z časomíry a výsledek; rozjížďka 2 později jen zapsaná v administraci (bez startu)
        Kernel::call('timingPush', ['race_id' => $r['id'], 'device' => $dev, 'events' => [['id' => Ulid::new(), 'event_id' => $ev['S'], 'type' => 'hstart', 'start_id' => $a['id'], 'at_raw' => $now - 600000], $res($a, $now - 300000)]]);
        Kernel::call('timingPush', ['race_id' => $r['id'], 'device' => $dev, 'events' => [$res($b, $now - 60000)]]);
        Kernel::call('resultsCfgSave', ['race_id' => $r['id'], 'sub_min' => 3, 'sub_nested' => true, 'confirm_all' => false, 'overall' => ['on' => false, 'discs' => [], 'points' => '', 'weights' => ['S' => 1, 'T' => 2, 'L' => 3]]]);
        $slug = Db::val('SELECT slug FROM races WHERE id = ?', [$r['id']]);
        $pub = Kernel::call('publicRace', ['slug' => $slug]);
        $st = array_column($pub['heats'][0]['starts'], null, 'id');
        T::ok($st[$a['id']]['done'] && $st[$b['id']]['done']);
        T::ok($st[$b['id']]['at'] === null && $st[$b['id']]['last'] > $st[$a['id']]['last'], 'rozjížďka 2 zapsaná později, bez startu');
    },
    'Štafeta: složení týmu, kontrola mužů / žen / dětí, měření jako long distance' => function () {
        T::fresh();
        [$r, $ev, $e, $cat] = hg_setup(4, 3);
        $kid = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Dítě', 'last_name' => 'Test', 'gender' => 'M', 'birth_year' => 2018],
            'category_id' => $cat['Děti – Chlapci'], 'events' => ['S'], 'bib' => 7])['id'];
        Kernel::call('relayCfgSave', ['race_id' => $r['id'], 'size' => 4, 'max_m' => 2, 'max_f' => 2, 'fee' => 400]);
        T::err('VALIDATION', fn() => Kernel::call('teamSave', ['race_id' => $r['id'], 'name' => 'Moc mužů', 'members' => [$e['M1'], $e['M2'], $e['M3'], $e['F1']]]));
        T::err('VALIDATION', fn() => Kernel::call('teamSave', ['race_id' => $r['id'], 'name' => 'Málo', 'members' => [$e['M1'], $e['F1']]]));
        $a = Kernel::call('teamSave', ['race_id' => $r['id'], 'name' => 'Rychlíci', 'members' => [$e['M1'], $e['F1'], $kid, $e['M2']]])['id'];
        T::err('VALIDATION', fn() => Kernel::call('teamSave', ['race_id' => $r['id'], 'name' => 'Druzí', 'members' => [$e['M1'], $e['F2'], $e['F3'], $e['M3']]]), 'M1 už je v týmu');
        $b = Kernel::call('teamSave', ['race_id' => $r['id'], 'name' => 'Druzí', 'members' => [$e['M3'], $e['F2'], $e['F3'], $e['M4']]])['id'];
        $st = Kernel::call('relayState', ['race_id' => $r['id']]);
        T::eq(2, $st['teams'][0]['bib'], 'číslo týmu = číslo posledního úseku');
        T::ok($st['teams'][0]['members'][2]['kid']);
        // měření: start, cíl číslem (barva sady posledního úseku), pořadí
        $now = (int)(microtime(true) * 1000);
        $R = $ev['R'];
        $push = fn(array $list) => Kernel::call('timingPush', ['race_id' => $r['id'], 'device' => ['id' => '01JDEVCE000000000000000000', 'name' => 't'],
            'events' => array_map(fn($x) => $x + ['id' => Ulid::new(), 'event_id' => $R, 'offset' => 0, 'data' => []], $list)])['results'];
        $push([['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $now - 600000]]);
        $res = $push([['type' => 'finish', 'entrant_id' => $b, 'at_raw' => $now - 100000], ['type' => 'finish', 'entrant_id' => $a, 'at_raw' => $now - 90000]]);
        T::eq(['finish', 'finish'], array_column($res, 'kind'));
        $tm = array_values(array_filter(Kernel::call('timingState', ['race_id' => $r['id']])['events'], fn($x) => $x['kind'] === 'relay'))[0];
        T::eq('Druzí', $tm['rows'][0]['last']);
        $st = Kernel::call('relayState', ['race_id' => $r['id']]);
        T::eq([1, 2], array_column($st['results'], 'rank'));
        T::err('VALIDATION', fn() => Kernel::call('teamDelete', ['race_id' => $r['id'], 'id' => $a]), 'tým s měřením nejde smazat');
        Kernel::call('teamPaid', ['race_id' => $r['id'], 'id' => $a, 'paid' => true]);
        T::ok(Kernel::call('relayState', ['race_id' => $r['id']])['teams'][0]['paid']);
    },
];
