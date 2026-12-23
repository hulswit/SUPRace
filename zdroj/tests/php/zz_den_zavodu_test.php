<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Domain\NotifyRace;

/** Upozornění druhu: [titulek => text]. */
function dz_list(string $owner, string $id, string $kind): array
{
    return array_column(Db::all('SELECT title, body FROM notifs WHERE owner = ? AND owner_id = ? AND kind = ? ORDER BY id', [$owner, $id, $kind]), 'body', 'title');
}
function dz_scan(string $rid): int { return NotifyRace::scan(Db::one('SELECT * FROM races WHERE id = ?', [$rid])); }

return [
    'Den závodu (2.9.13): nasazení, za chvíli startujete, výsledek s postupem jen po potvrzení, dojezd long distance; pořadateli čekající potvrzení' => function () {
        uc_setup();
        NotifyRace::$now = (int)strtotime(date('Y-m-d') . ' 06:00:00');   // před harmonogramem – „za chvíli“ jen podle fronty jízd
        $admin = (string)Db::val("SELECT id FROM users WHERE email = 'admin@example.cz'");
        $r = Kernel::call('raceCreate', ['name' => 'Den závodu', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['S', 'L']]);
        Db::exec("UPDATE races SET settings = json_patch(settings, '{\"results\":{\"confirm_all\":true}}') WHERE id = ?", [$r['id']]);   // 2.9.68: přísný režim (vše potvrzovat)
        $rid = $r['id'];
        $cat = array_column($r['categories'], 'id', 'name');
        $ev = array_column($r['events'], 'id', 'code');
        [$acc, $pid] = nt_racer('Petr', 'petr@example.cz');
        uc_admin();
        $petr = Kernel::call('entrySave', ['race_id' => $rid, 'person_id' => $pid, 'person' => ['first_name' => 'Petr', 'last_name' => 'Upozorněný', 'gender' => 'M', 'birth_year' => 1988],
            'category_id' => $cat['Open – Muži'], 'events' => ['S', 'L'], 'bib' => 99, 'seed' => 16, 'consent_publish' => true])['id'];
        for ($i = 1; $i <= 15; $i++) Kernel::call('entrySave', ['race_id' => $rid, 'person' => ['first_name' => 'Muž' . $i, 'last_name' => 'Test', 'gender' => 'M'],
            'category_id' => $cat['Open – Muži'], 'events' => ['S', 'L'], 'bib' => $i, 'seed' => $i]);
        T::eq([], dz_list('racer', $acc, 'raceday'), 'před nasazením nic');
        Kernel::call('heatsSeed', ['race_id' => $rid, 'event_id' => $ev['S']]);
        dz_scan($rid);
        $l = dz_list('racer', $acc, 'raceday');
        T::ok(isset($l['Vaše rozjížďka: Sprint']), json_encode($l, JSON_UNESCAPED_UNICODE));
        T::ok(str_contains($l['Vaše rozjížďka: Sprint'], 'Open – Muži') && str_contains($l['Vaše rozjížďka: Sprint'], 'jízda č.') && str_contains($l['Vaše rozjížďka: Sprint'], 'dráha'), $l['Vaše rozjížďka: Sprint']);
        T::eq(0, dz_scan($rid), 'stejné upozornění jen jednou');
        // první jízda bez Petra dojede (zápis v administraci = potvrzený) → Petr je nejvýš 2 jízdy před startem
        $starts = hz_state($rid, $ev['S'])['starts'];
        $mine = array_values(array_filter($starts, fn($s) => in_array($petr, array_column($s['rows'], 'id'), true)))[0];
        $other = array_values(array_filter($starts, fn($s) => $s['id'] !== $mine['id'] && $s['round'] === 1))[0];
        $rows = array_map(fn($id, $i) => ['id' => $id, 'place' => $i + 1, 'time' => 60000 + $i * 1000, 'status' => ''], array_column($other['rows'], 'id'), array_keys($other['rows']));
        pt_push($rid, $ev['S'], [['type' => 'result', 'start_id' => $other['id'], 'data' => ['rows' => $rows]]], 'admin');
        dz_scan($rid);
        $l = dz_list('racer', $acc, 'raceday');
        T::ok((bool)array_filter(array_keys($l), fn($t) => str_starts_with($t, 'Za chvíli startujete: Sprint') || str_starts_with($t, 'Jste na řadě: Sprint')), json_encode($l, JSON_UNESCAPED_UNICODE));
        // Petrova jízda z mobilní časomíry: čeká na potvrzení → závodník nic, pořadatel upozornění
        $order = array_column($mine['rows'], 'id');
        usort($order, fn($a, $b) => ($b === $petr) <=> ($a === $petr));   // Petr vyhraje
        $rows = array_map(fn($id, $i) => ['id' => $id, 'place' => $i + 1, 'time' => 60000 + $i * 1000, 'status' => ''], $order, array_keys($order));
        pt_push($rid, $ev['S'], [['type' => 'result', 'start_id' => $mine['id'], 'data' => ['rows' => $rows]]]);
        dz_scan($rid);
        T::ok(!array_filter(array_keys(dz_list('racer', $acc, 'raceday')), fn($t) => str_contains($t, 'místo')), 'nepotvrzený výsledek závodník nedostane');
        $o = dz_list('user', $admin, 'race_ops');
        T::ok(isset($o['Výsledek čeká na potvrzení: Sprint']), json_encode($o, JSON_UNESCAPED_UNICODE));
        // potvrzení → výsledek s postupem
        pt_push($rid, $ev['S'], [['type' => 'confirm', 'start_id' => $mine['id']]], 'admin');
        dz_scan($rid);
        $l = dz_list('racer', $acc, 'raceday');
        T::ok(isset($l['Sprint: 1. místo']), json_encode($l, JSON_UNESCAPED_UNICODE));
        T::ok(str_contains($l['Sprint: 1. místo'], '1:00.0') && str_contains($l['Sprint: 1. místo'], 'postup'), $l['Sprint: 1. místo']);
        // long distance: dojezd zapsaný v administraci
        pt_push($rid, $ev['L'], [['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => (int)floor(microtime(true) * 1000) - 3600000]], 'admin');
        pt_push($rid, $ev['L'], [['type' => 'time', 'entrant_id' => $petr, 'data' => ['ms' => 3725000]]], 'admin');
        dz_scan($rid);
        $l = dz_list('racer', $acc, 'raceday');
        T::ok(isset($l['Long distance: v cíli']), json_encode($l, JSON_UNESCAPED_UNICODE));
        T::ok(str_contains($l['Long distance: v cíli'], '1:02:05') && str_contains($l['Long distance: v cíli'], 'průběžně 1. v kategorii Open – Muži'), $l['Long distance: v cíli']);
        // vypnutý druh → nic dalšího
        uc_public();
        $before = count(Db::all("SELECT id FROM notifs WHERE owner = 'racer' AND owner_id = ?", [$acc]));
        Db::exec("INSERT OR REPLACE INTO notif_prefs (owner, owner_id, prefs) VALUES ('racer', ?, ?)", [$acc, json_encode(['raceday' => false])]);
        T::eq(false, \Sup\Domain\Notify::prefs('racer', $acc)['raceday']);
        uc_admin();
        Kernel::call('heatsAdvance', ['race_id' => $rid, 'event_id' => $ev['S'], 'grp' => $mine['grp']]);
        dz_scan($rid);
        T::ok((bool)array_filter(hz_state($rid, $ev['S'])['starts'], fn($s) => $s['round'] === 2 && in_array($petr, array_column($s['rows'], 'id'), true)), 'Petr je nasazený do dalšího kola');
        T::eq($before, count(Db::all("SELECT id FROM notifs WHERE owner = 'racer' AND owner_id = ?", [$acc])), 'vypnuté upozornění v den závodu');
        // mimo den závodu se nic nepočítá
        NotifyRace::$now = (int)strtotime('+5 days');
        T::eq(false, NotifyRace::active(Db::one('SELECT * FROM races WHERE id = ?', [$rid])));
        NotifyRace::$now = null;
    },
];
