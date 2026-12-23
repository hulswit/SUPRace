<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Api\PublicApi;
use Sup\Core\Db;
use Sup\Core\Ulid;

/** 2.8.17: potvrzení výsledků z časomíry – veřejný web ukazuje jen potvrzené. */
function pt_push(string $rid, string $evId, array $list, string $dev = 'Test'): array
{
    $now = (int)floor(microtime(true) * 1000);
    $events = array_map(fn($x) => $x + ['id' => Ulid::new(), 'event_id' => $evId, 'at_raw' => $now, 'offset' => 0, 'data' => []], $list);
    $id = $dev === 'admin' ? '01JADMNDEV0000000000000000' : '01JDEVCE000000000000000000';
    return Kernel::call('timingPush', ['race_id' => $rid, 'device' => ['id' => $id, 'name' => $dev], 'events' => $events])['results'];
}
function pt_pub(string $rid): array
{
    $race = Db::one('SELECT * FROM races WHERE id = ?', [$rid]);
    $d = PublicApi::data($race);
    return array_column($d['ld'][0]['rows'], null, 'id');
}
function pt_ld(string $rid, string $evId): array
{
    foreach (Kernel::call('timingState', ['race_id' => $rid])['events'] as $e) if ($e['id'] === $evId) return array_column($e['rows'], null, 'id');
    throw new RuntimeException('ev');
}

return [
    'Long distance: výsledek z časomíry čeká na potvrzení, zápis v administraci je potvrzený' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Potvrzení', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['L']]);
        Db::exec("UPDATE races SET settings = json_patch(settings, '{\"results\":{\"confirm_all\":true}}') WHERE id = ?", [$r['id']]);   // 2.9.68: přísný režim (vše potvrzovat)
        $cat = array_column($r['categories'], 'id', 'name');
        $L = $r['events'][0]['id'];
        $a = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'A', 'last_name' => 'T', 'gender' => 'M'], 'category_id' => $cat['Open – Muži'], 'events' => ['L'], 'bib' => 1])['id'];
        $b = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'B', 'last_name' => 'T', 'gender' => 'M'], 'category_id' => $cat['Open – Muži'], 'events' => ['L'], 'bib' => 2])['id'];
        pt_push($r['id'], $L, [['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => (int)floor(microtime(true) * 1000) - 600000]]);
        pt_push($r['id'], $L, [['type' => 'finish', 'data' => ['no' => '1']]]);
        T::eq('wait', pt_ld($r['id'], $L)[$a]['conf'], 'dojezd z časomíry čeká');
        T::eq('done', pt_ld($r['id'], $L)[$a]['state']);
        T::eq('course', pt_pub($r['id'])[$a]['state'], 'veřejně zatím na trati');
        // zápis v administraci (zařízení admin, přihlášený uživatel) = potvrzený
        pt_push($r['id'], $L, [['type' => 'time', 'entrant_id' => $b, 'data' => ['ms' => 700000]]], 'admin');
        T::eq('ok', pt_ld($r['id'], $L)[$b]['conf']);
        T::eq(700000, pt_pub($r['id'])[$b]['net'], 'zápis z administrace je veřejně hned');
        // potvrzení
        pt_push($r['id'], $L, [['type' => 'confirm', 'data' => ['ids' => [$a]]]], 'admin');
        T::eq('ok', pt_ld($r['id'], $L)[$a]['conf']);
        $net = pt_pub($r['id'])[$a]['net'];
        T::ok($net > 0, 'po potvrzení veřejně v cíli');
        // další změna z časomíry: veřejně zůstává poslední potvrzený stav
        pt_push($r['id'], $L, [['type' => 'time', 'entrant_id' => $a, 'data' => ['ms' => 650000]]]);
        T::eq('wait', pt_ld($r['id'], $L)[$a]['conf']);
        T::eq(650000, pt_ld($r['id'], $L)[$a]['net']);
        T::eq($net, pt_pub($r['id'])[$a]['net'], 'veřejně poslední potvrzený čas');
        // 2.9.68: vypnuté „vše potvrzovat“ → dojezdy long distance z telefonu platí hned
        Kernel::call('resultsCfgSave', ['race_id' => $r['id'], 'sub_min' => 3, 'sub_nested' => true, 'confirm_all' => false, 'overall' => ['on' => true, 'discs' => ['S', 'T', 'L'], 'points' => '', 'weights' => ['S' => 1, 'T' => 2, 'L' => 3]]]);
        T::eq(650000, pt_pub($r['id'])[$a]['net'], 'bez potvrzování veřejně hned');
        T::eq('', pt_ld($r['id'], $L)[$a]['conf']);
        Kernel::call('resultsCfgSave', ['race_id' => $r['id'], 'sub_min' => 3, 'sub_nested' => true, 'confirm_all' => true, 'overall' => ['on' => true, 'discs' => ['S', 'T', 'L'], 'points' => '', 'weights' => ['S' => 1, 'T' => 2, 'L' => 3]]]);
        T::eq($net, pt_pub($r['id'])[$a]['net'], 'vše potvrzovat');
        // proběhlý závod se zveřejní celý
        Db::exec("UPDATE races SET status = 'done' WHERE id = ?", [$r['id']]);
        T::eq(650000, pt_pub($r['id'])[$a]['net'], 'proběhlý závod: vše');
        // PIN potvrzovat nesmí
        Db::exec("UPDATE races SET status = 'live' WHERE id = ?", [$r['id']]);
        $p = Kernel::call('pinCreate', ['race_id' => $r['id'], 'label' => 'Cíl', 'valid_from' => time() - 60, 'valid_to' => time() + 3600]);
        $_COOKIE = []; \Sup\Core\Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
        $_SERVER['HTTP_X_CSRF_TOKEN'] = Kernel::call('loginPin', ['slug' => $r['slug'], 'pin' => $p['pin']])['csrf'];
        $res = pt_push($r['id'], $L, [['type' => 'confirm', 'data' => ['ids' => [$a]]]]);
        T::ok(!$res[0]['ok'], 'PIN nepotvrzuje');
    },
    'Rozjížďka: výsledek z časomíry čeká na potvrzení' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Potvrzení S', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['S']]);
        Db::exec("UPDATE races SET settings = json_patch(settings, '{\"results\":{\"confirm_all\":true}}') WHERE id = ?", [$r['id']]);   // 2.9.68: přísný režim (vše potvrzovat)
        $cat = array_column($r['categories'], 'id', 'name');
        $S = $r['events'][0]['id'];
        $e = [];
        for ($i = 1; $i <= 4; $i++) $e[] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'M' . $i, 'last_name' => 'T', 'gender' => 'M'], 'category_id' => $cat['Open – Muži'], 'events' => ['S'], 'bib' => $i])['id'];
        Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $S]);
        $start = Kernel::call('heatsState', ['race_id' => $r['id']])['heats'][0]['starts'][0];
        $rows = array_map(fn($id, $i) => ['id' => $id, 'place' => $i + 1, 'time' => null, 'status' => ''], array_column($start['rows'], 'id'), array_keys($start['rows']));
        pt_push($r['id'], $S, [['type' => 'result', 'start_id' => $start['id'], 'data' => ['rows' => $rows]]]);
        $st = fn() => Kernel::call('heatsState', ['race_id' => $r['id']])['heats'][0]['starts'][0];
        T::eq('wait', $st()['conf']);
        T::ok($st()['done']);
        $pub = fn() => PublicApi::data(Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]))['heats'][0]['starts'][0];
        T::ok(!$pub()['done'], 'veřejně bez výsledku');
        pt_push($r['id'], $S, [['type' => 'confirm', 'start_id' => $start['id']]], 'admin');
        T::eq('ok', $st()['conf']);
        T::ok($pub()['done'], 'po potvrzení veřejně');
        T::eq(1, $pub()['rows'][0]['place'] ?? null);
    },
    '2.9.68: výsledek z telefonu platí hned, „K potvrzení“ čeká s důvodem; veřejně neoficiální pořadí; long distance hned' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Mírné', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['S', 'L']]);
        $cat = array_column($r['categories'], 'id', 'name');
        $ev = array_column($r['events'], 'id', 'code');
        for ($i = 1; $i <= 8; $i++) Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'M' . $i, 'last_name' => 'T', 'gender' => 'M'], 'category_id' => $cat['Open – Muži'], 'events' => ['S', 'L'], 'bib' => $i]);
        Kernel::call('heatsFormatSave', ['race_id' => $r['id'], 'event_id' => $ev['S'], 'base' => ['format' => 'A', 'size' => 4, 'fsize' => 4, 'finals' => 1, 'll' => 0, 'timed' => false, 'style' => 'fast', 'rounds' => 3, 'para_runs' => 3, 'min_races' => 1, 'qrounds' => 2, 'max_finals' => 3], 'groups' => []]);
        Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $ev['S']]);
        $hs = fn() => Kernel::call('heatsState', ['race_id' => $r['id']])['heats'][0]['starts'];
        [$h1, $h2] = $hs();
        $rows = fn($s) => array_map(fn($id, $i) => ['id' => $id, 'place' => $i + 1, 'time' => null, 'status' => ''], array_column($s['rows'], 'id'), array_keys($s['rows']));
        // Uložit: platí hned
        T::ok(pt_push($r['id'], $ev['S'], [['type' => 'result', 'start_id' => $h1['id'], 'data' => ['rows' => $rows($h1)]]])[0]['ok']);
        // K potvrzení: čeká, s důvodem a poznámkou
        T::ok(pt_push($r['id'], $ev['S'], [['type' => 'result', 'start_id' => $h2['id'], 'data' => ['rows' => $rows($h2), 'hold' => 'close', 'note' => 'fotofiniš']]])[0]['ok']);
        T::ok(!pt_push($r['id'], $ev['S'], [['type' => 'result', 'start_id' => $h2['id'], 'data' => ['rows' => $rows($h2), 'hold' => 'nesmysl']]])[0]['ok'], 'neznámý důvod');
        $st = array_column($hs(), null, 'id');
        T::eq('ok', $st[$h1['id']]['conf']);
        T::eq(['wait', 'close', 'fotofiniš'], [$st[$h2['id']]['conf'], $st[$h2['id']]['hold'], $st[$h2['id']]['hold_note']]);
        $pub = fn() => array_column(PublicApi::data(Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]))['heats'][0]['starts'], null, 'id');
        $p = $pub();
        T::ok($p[$h1['id']]['done'] && !$p[$h1['id']]['wait'], 'uložený výsledek veřejně hned');
        T::ok(!$p[$h2['id']]['done'] && $p[$h2['id']]['wait'], 'K potvrzení veřejně čeká');
        T::eq('close', $p[$h2['id']]['hold']);
        T::eq(4, count($p[$h2['id']]['prov']), 'neoficiální pořadí');
        T::ok(!isset($p[$h2['id']]['hold_note']), 'poznámka časoměřiče veřejně ne');
        // PIN časomíry potvrdit nesmí (pt_push je přihlášený správce – potvrzení jako pořadatel z administrace)
        pt_push($r['id'], $ev['S'], [['type' => 'confirm', 'start_id' => $h2['id']]], 'admin');
        $st = array_column($hs(), null, 'id');
        T::eq(['ok', ''], [$st[$h2['id']]['conf'], $st[$h2['id']]['hold']]);
        T::ok($pub()[$h2['id']]['done']);
        // long distance: dojezd z telefonu veřejně hned
        $L = $ev['L'];
        pt_push($r['id'], $L, [['type' => 'start', 'data' => ['wave' => 1]]]);
        $a = Db::val("SELECT e.id FROM entries e WHERE e.race_id = ? AND e.bib = 1", [$r['id']]);
        pt_push($r['id'], $L, [['type' => 'finish', 'data' => ['no' => '1', 'sets' => []]]]);
        T::eq('', pt_ld($r['id'], $L)[$a]['conf']);
        T::ok(pt_pub($r['id'])[$a]['net'] !== null, 'dojezd veřejně hned');
    },
    '2.9.42: měřená rozjížďka dojetá v časomíře čeká na potvrzení – veřejně ne „Na vodě“' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Potvrzení T', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['S']]);
        Db::exec("UPDATE races SET settings = json_patch(settings, '{\"results\":{\"confirm_all\":true}}') WHERE id = ?", [$r['id']]);   // 2.9.68: přísný režim (vše potvrzovat)
        $cat = array_column($r['categories'], 'id', 'name');
        $S = $r['events'][0]['id'];
        for ($i = 1; $i <= 4; $i++) Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'M' . $i, 'last_name' => 'T', 'gender' => 'M'], 'category_id' => $cat['Open – Muži'], 'events' => ['S'], 'bib' => $i]);
        Kernel::call('heatsSeed', ['race_id' => $r['id'], 'event_id' => $S]);
        $start = Kernel::call('heatsState', ['race_id' => $r['id']])['heats'][0]['starts'][0];
        $now = (int)floor(microtime(true) * 1000);
        $pub = fn() => PublicApi::data(Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]))['heats'][0]['starts'][0];
        pt_push($r['id'], $S, [['type' => 'hstart', 'start_id' => $start['id'], 'at_raw' => $now - 60000]]);
        $ids = array_column($start['rows'], 'id');
        pt_push($r['id'], $S, [['type' => 'tap', 'start_id' => $start['id'], 'entrant_id' => $ids[0], 'at_raw' => $now - 30000]]);
        $p = $pub();
        T::ok($p['at'] !== null && !$p['done'] && !$p['wait'], 'část dojezdů: stále na vodě');
        foreach (array_slice($ids, 1) as $k => $id) pt_push($r['id'], $S, [['type' => 'tap', 'start_id' => $start['id'], 'entrant_id' => $id, 'at_raw' => $now - 29000 + $k * 1000]]);
        $p = $pub();
        T::ok(!$p['done'] && $p['wait'], 'všichni dojeli → čeká na potvrzení');
        T::eq(null, $p['rows'][0]['place'], 'bez výsledků');
        pt_push($r['id'], $S, [['type' => 'confirm', 'start_id' => $start['id']]], 'admin');
        $p = $pub();
        T::ok($p['done'] && !$p['wait'], 'po potvrzení dojeto');
        T::ok($p['rows'][0]['time'] !== null, 's časem');
    },
];
