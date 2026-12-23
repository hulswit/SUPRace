<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Fed\Ranking;

return [
    'Žádosti o ranking (2.9.14): podání s dokladem, kontroly, správce vidí doklad, schválení do nového závodu mimo aplikaci → ranking a upozornění; zamítnutí; zrušení; zrušení účtu smaže doklad' => function () {
        uc_setup();
        $admin = (string)Db::val("SELECT id FROM users WHERE email = 'admin@example.cz'");
        [$acc, $pid] = nt_racer('Petr', 'petr@example.cz');
        $d = date('Y-m-d', strtotime('-10 days'));
        $pdf = 'data:application/pdf;base64,' . base64_encode("%PDF-1.4\n% výsledky\n");
        $base = ['race_name' => 'Austrian SUP Open', 'date_from' => $d, 'place' => 'Wien', 'disc' => 'L', 'category' => 'Open', 'place_no' => 3, 'starters' => 20, 'file' => $pdf, 'file_name' => 'vysledky.pdf'];
        // kontroly
        T::err('VALIDATION', fn() => Kernel::call('racerRankReqCreate', ['date_from' => date('Y-m-d', strtotime('+3 days'))] + $base));
        T::err('VALIDATION', fn() => Kernel::call('racerRankReqCreate', ['date_from' => date('Y-m-d', strtotime('-' . (Ranking::weeks() * 7 + 10) . ' days'))] + $base));
        T::err('VALIDATION', fn() => Kernel::call('racerRankReqCreate', ['starters' => 2] + $base));
        T::err('VALIDATION', fn() => Kernel::call('racerRankReqCreate', ['file' => '', 'result_url' => ''] + $base));
        T::err('VALIDATION', fn() => Kernel::call('racerRankReqCreate', ['file' => 'data:text/html;base64,' . base64_encode('<b>x</b>')] + $base));
        T::err('VALIDATION', fn() => Kernel::call('racerRankReqCreate', ['result_url' => 'ftp://x', 'file' => ''] + $base));
        $m = Kernel::call('racerRankReqCreate', $base);
        T::eq(1, count($m['list']));
        T::eq('open', $m['list'][0]['status']);
        T::ok($m['list'][0]['has_file'] && !isset($m['list'][0]['person']), 'závodník vidí jen svou žádost');
        T::err('VALIDATION', fn() => Kernel::call('racerRankReqCreate', $base), 'stejný závod a disciplína jen jednou');
        $m = Kernel::call('racerRankReqCreate', ['disc' => 'S', 'file' => '', 'result_url' => 'https://example.com/vysledky', 'place_no' => 9, 'starters' => null] + $base);
        $sprintId = $m['list'][0]['id'];
        // správce: upozornění, úkol na přehledu, seznam, doklad
        T::ok((bool)Db::val("SELECT 1 FROM notifs WHERE owner = 'user' AND owner_id = ? AND kind = 'admin_req' AND title LIKE 'Žádost o ranking%'", [$admin]));
        uc_admin();
        T::ok((bool)array_filter(Kernel::call('fedHome', [])['tasks'], fn($t) => $t['kind'] === 'rank_requests' && count($t['items']) === 2));
        $st = Kernel::call('rankReqs', []);
        T::eq(2, count($st['open']));
        $long = array_values(array_filter($st['open'], fn($x) => $x['disc'] === 'L'))[0];
        T::eq('petr@example.cz', $long['email']);
        T::eq('Upozorněný Petr', $long['person']['name']);
        $f = Kernel::call('rankReqFile', ['id' => $long['id']]);
        T::eq(['vysledky.pdf', 'application/pdf'], [$f['name'], $f['mime']]);
        T::ok(str_starts_with(base64_decode($f['data']), '%PDF-'));
        T::ok(!glob(ROOT_DIR . '/public/**/*.pdf'), 'doklad není ve webu');
        // schválení do nového závodu mimo aplikaci
        T::err('VALIDATION', fn() => Kernel::call('rankReqApprove', ['id' => $long['id'], 'open' => 0, 'sport' => 250]));
        $res = Kernel::call('rankReqApprove', ['id' => $long['id'], 'race' => ['name' => 'Austrian SUP Open', 'country' => 'AUT'], 'open' => 800, 'sport' => 200, 'answer' => 'Díky.']);
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$res['race_id']]);
        T::eq([1, 1, 800, 200, 'AUT', 1], [(int)$race['external'], (int)$race['rank_on'], (int)$race['rank_open'], (int)$race['rank_sport'], $race['country'], (int)$race['hidden']]);
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM ext_results WHERE race_id = ? AND person_id = ? AND disc = ? AND place = 3', [$res['race_id'], $pid, 'L']));
        Ranking::reset();
        $row = array_values(array_filter(Ranking::compute()['tables']['Muži'] ?? [], fn($r) => ($r['res'][0]['r'] ?? '') === $res['race_id']));
        T::ok((bool)$row, 'výsledek je v rankingu');
        T::err('VALIDATION', fn() => Kernel::call('rankReqApprove', ['id' => $long['id'], 'race_id' => $res['race_id'], 'open' => 800, 'sport' => 200]), 'vyřízená žádost');
        $n = Db::one("SELECT * FROM notifs WHERE owner = 'racer' AND owner_id = ? AND kind = 'account' ORDER BY id DESC", [$acc]);
        T::eq('Žádost o ranking schválena', $n['title']);
        T::ok(str_contains($n['body'], '3. místo') && str_contains($n['body'], 'hodnota závodu 800') && str_contains($n['body'], 'Díky.'), $n['body']);
        T::ok((bool)Db::val("SELECT 1 FROM notif_queue WHERE notif_id = ? AND channel = 'mail' AND mail_to = 'petr@example.cz'", [$n['id']]), 'i e-mailem');
        // zamítnutí vyžaduje důvod
        T::err('VALIDATION', fn() => Kernel::call('rankReqReject', ['id' => $sprintId, 'answer' => ' ']));
        Kernel::call('rankReqReject', ['id' => $sprintId, 'answer' => 'Závod není v kalendáři ICF.']);
        $st = Kernel::call('rankReqs', []);
        T::eq([0, 2], [count($st['open']), count($st['done'])]);
        $txt = implode(' | ', array_column(Kernel::call('auditList', ['limit' => 50])['items'], 'label'));
        T::ok(str_contains($txt, 'Schválena žádost o ranking') && str_contains($txt, 'Zamítnuta žádost o ranking'), $txt);
        // závodník: stav, body, zrušení otevřené žádosti
        uc_public();
        uc_racer_csrf(Kernel::call('racerLogin', ['email' => 'petr@example.cz', 'password' => 'Heslo-12345']));
        $m = Kernel::call('racerRankReqs', []);
        $byDisc = array_column($m['list'], null, 'disc');
        T::eq(['approved', 800], [$byDisc['L']['status'], $byDisc['L']['value']]);
        T::ok($byDisc['L']['pts'] > 0);
        T::eq(['rejected', 'Závod není v kalendáři ICF.'], [$byDisc['S']['status'], $byDisc['S']['answer']]);
        $m = Kernel::call('racerRankReqCreate', ['disc' => 'T'] + $base);
        $tid = array_values(array_filter($m['list'], fn($x) => $x['disc'] === 'T'))[0]['id'];
        $file = json_decode((string)Db::val('SELECT data FROM rank_requests WHERE id = ?', [$tid]), true)['file'];
        T::ok(is_file(DATA_DIR . '/requests/' . $file));
        Kernel::call('racerRankReqCancel', ['id' => $tid]);
        T::ok(!is_file(DATA_DIR . '/requests/' . $file), 'zrušení smaže doklad');
        // zrušení účtu: otevřené žádosti zrušené, doklady smazané
        $m = Kernel::call('racerRankReqCreate', ['disc' => 'PL'] + $base);
        $pl = array_values(array_filter($m['list'], fn($x) => $x['disc'] === 'PL'))[0]['id'];
        $file = json_decode((string)Db::val('SELECT data FROM rank_requests WHERE id = ?', [$pl]), true)['file'];
        Kernel::call('racerDelete', ['password' => 'Heslo-12345']);
        T::eq('dropped', Db::val('SELECT status FROM rank_requests WHERE id = ?', [$pl]));
        T::ok(!is_file(DATA_DIR . '/requests/' . $file));
        T::eq('approved', Db::val("SELECT status FROM rank_requests WHERE race_id = ?", [$res['race_id']]), 'schválená zůstává');
    },
];
