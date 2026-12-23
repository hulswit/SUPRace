<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Core\Ulid;

/** Soutěž klubů (2.7.0, pravidla 0.21): nastavení, soupisky, redukované pořadí, body, náhrady, pořadí, export, převod z 0.21. */
function sk_setup(): array
{
    $year = (int)date('Y');
    $r = Kernel::call('raceCreate', ['name' => 'Klubový pohár', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['L']]);
    $cat = array_column($r['categories'], 'id', 'name');
    $e = [];
    foreach ([['A1', 'M', 'Alfa', 'CZE', 1], ['A2', 'M', 'Alfa', 'CZE', 2], ['B1', 'M', 'Beta', 'CZE', 3], ['X', 'M', 'Alfa', 'AUT', 4], ['A3', 'F', 'Alfa', 'CZE', 5], ['B2', 'F', 'Beta', '', 6]] as [$n, $g, $club, $nat, $bib])
        $e[$n] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => $n, 'last_name' => 'Pádlo', 'gender' => $g, 'birth_year' => $year - 30, 'club' => $club, 'nation' => $nat],
            'category_id' => $cat[$g === 'M' ? 'Open – Muži' : 'Open – Ženy'], 'events' => ['L'], 'bib' => $bib, 'consent_publish' => true])['id'];
    $clubs = array_column(Db::all('SELECT id, name FROM clubs'), 'id', 'name');
    return [$r, $e, $clubs];
}

return [
    'Soutěž klubů: nastavení, soupisky, výpočet a export' => function () {
        T::fresh();
        [$r, $e, $cl] = sk_setup();
        $rid = $r['id'];
        $st = Kernel::call('cupState', ['race_id' => $rid]);
        T::eq(false, $st['cfg']['on']);
        T::eq(8, $st['cfg']['max']);
        T::eq(null, $st['result']);
        $cfg = ['race_id' => $rid, 'on' => true, 'discs' => ['L', 'S'], 'groups' => ['Open – Muži', 'Open – Ženy', 'Děti – Chlapci', 'Děti – Dívky'], 'max' => 4, 'min' => 2, 'count' => 3, 'cats' => 2, 'fill' => 50, 'first' => 0, 'mode' => 'closed', 'nat' => ''];
        T::eq('cats', array_key_first(T::err('VALIDATION', fn() => Kernel::call('cupCfgSave', ['count' => 1] + $cfg))->fields));
        T::eq('min', array_key_first(T::err('VALIDATION', fn() => Kernel::call('cupCfgSave', ['min' => 5] + $cfg))->fields));
        T::eq('nat', array_key_first(T::err('VALIDATION', fn() => Kernel::call('cupCfgSave', ['nat' => 'C1'] + $cfg))->fields));
        Kernel::call('cupCfgSave', $cfg);
        $st = Kernel::call('cupState', ['race_id' => $rid]);
        T::eq('CZE', $st['nat']);
        T::eq(['L'], $st['result']['cfg']['discs'], 'jen konané disciplíny');
        // soupisky
        $cand = Kernel::call('cupCandidates', ['race_id' => $rid, 'club_id' => $cl['Alfa']]);
        T::eq(4, count($cand));
        $x = array_values(array_filter($cand, fn($c) => $c['first'] === 'X'))[0];
        T::ok($x['why'] !== '', 'cizinec v uzavřené soutěži nejde nominovat');
        T::err('VALIDATION', fn() => Kernel::call('cupTeamSave', ['race_id' => $rid, 'club_id' => $cl['Alfa'], 'ids' => [$e['A1'], $e['X']]]));
        T::err('VALIDATION', fn() => Kernel::call('cupTeamSave', ['race_id' => $rid, 'club_id' => $cl['Alfa'], 'ids' => [$e['B1']]]));
        Kernel::call('cupTeamSave', ['race_id' => $rid, 'club_id' => $cl['Alfa'], 'ids' => [$e['A1'], $e['A2'], $e['A3']]]);
        Kernel::call('cupTeamSave', ['race_id' => $rid, 'club_id' => $cl['Beta'], 'ids' => [$e['B1'], $e['B2']]]);
        Kernel::call('cupCfgSave', ['max' => 2] + $cfg);
        T::err('VALIDATION', fn() => Kernel::call('cupTeamSave', ['race_id' => $rid, 'club_id' => $cl['Alfa'], 'ids' => [$e['A1'], $e['A2'], $e['A3']]]));
        Kernel::call('cupCfgSave', $cfg);
        // výsledky long distance: X nejrychlejší (AUT – v redukovaném pořadí vypadne)
        $ev = $r['events'][0]['id'];
        $t0 = (int)floor(microtime(true) * 1000) - 3600000;
        $push = function (array $list) use ($rid, $ev) {
            Kernel::call('timingPush', ['race_id' => $rid, 'device' => ['id' => '01JDEVCE000000000000000000', 'name' => 'Test'],
                'events' => array_map(fn($x) => $x + ['id' => Ulid::new(), 'event_id' => $ev, 'offset' => 0, 'data' => []], $list)]);
        };
        $push([['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $t0]]);
        foreach (['4' => 1700, '3' => 1800, '1' => 1900, '2' => 2000, '6' => 2100, '5' => 2200] as $no => $sec) $push([['type' => 'finish', 'data' => ['no' => (string)$no], 'at_raw' => $t0 + $sec * 1000]]);
        $res = Kernel::call('cupState', ['race_id' => $rid])['result'];
        T::eq(['Alfa', 'Beta'], array_column($res['clubs'], 'club'));
        T::eq([7, 50], array_column($res['clubs'], 'total'));
        T::eq([1, 2], array_column($res['clubs'], 'rank'));
        $a = $res['clubs'][0]['discs']['L'];
        T::eq([2, 2, 3], array_column($a['items'], 'pts'), 'A1 2. (bez cizince), A3 2., A2 3.');
        T::eq(3, $a['items'][0]['orig'] ?? $a['items'][1]['orig'], 'původní umístění A1 = 3.');
        $b = $res['clubs'][1]['discs']['L'];
        T::eq([0, 0], array_column($b['items'], 'pts'), '1. místo = 0 bodů');
        T::eq(1, $b['fills'], 'chybí třetí výsledek → náhrada 50');
        // otevřená soutěž: úplné pořadí, B1 2., A1 3.
        Kernel::call('cupCfgSave', ['mode' => 'open'] + $cfg);
        $res = Kernel::call('cupState', ['race_id' => $rid])['result'];
        T::eq('', $res['cfg']['nat']);
        $a = array_values(array_filter($res['clubs'], fn($c) => $c['club'] === 'Alfa'))[0];
        T::eq([2, 3, 4], array_column($a['discs']['L']['items'], 'pts'));
        // min. startujících
        Kernel::call('cupCfgSave', ['mode' => 'closed', 'min' => 3] + $cfg);
        $res = Kernel::call('cupState', ['race_id' => $rid])['result'];
        T::eq([true, false], array_column($res['clubs'], 'eligible'));
        T::eq([1, null], array_column($res['clubs'], 'rank'));
        // změna klubu ruší nominaci
        $pid = Db::val('SELECT person_id FROM entries WHERE id = ?', [$e['A1']]);
        Db::exec('UPDATE persons SET club_id = ? WHERE id = ?', [$cl['Beta'], $pid]);
        $st = Kernel::call('cupState', ['race_id' => $rid]);
        $alfa = array_values(array_filter($st['teams'], fn($t) => $t['club'] === 'Alfa'))[0];
        T::eq(2, count($alfa['ids']));
        // export
        $x = Kernel::call('resultsExport', ['race_id' => $rid, 'format' => 'xlsx']);
        T::ok(strlen($x['data']) > 100);
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$rid]);
        T::ok(isset(\Sup\Api\ResultsApi::sheets($race)['Soutěž klubů']), 'list soutěže v exportu');
        T::ok((bool)Db::val("SELECT 1 FROM audit WHERE action = 'cup.team'"), 'záznam změn');
    },
    'Soutěž klubů: převod nominací z 0.21 (team_name = klíč klubu)' => function () {
        T::fresh();
        [$r, $e, $cl] = sk_setup();
        Db::exec("UPDATE entries SET team_name = 'alfa' WHERE id IN (?, ?)", [$e['A1'], $e['B1']]);
        T::eq(1, \Sup\Domain\ClubCup::adoptLegacy(Db::pdo()), 'B1 je v jiném klubu');
        T::eq($cl['Alfa'], Db::val('SELECT cup_club_id FROM entries WHERE id = ?', [$e['A1']]));
    },
];
