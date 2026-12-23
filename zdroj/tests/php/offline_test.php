<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Core\Ulid;

/** Nahraje balíček po částech (jako prohlížeč). */
function of_upload(string $fn, array $args, string $bin): array
{
    $parts = str_split(base64_encode($bin), 300_000);
    $r = [];
    foreach ($parts as $i => $p) $r = Kernel::call($fn, $args + ['index' => $i, 'total' => count($parts), 'data' => $p]);
    return $r;
}
function of_push(string $rid, string $ev, array $list): array
{
    return Kernel::call('timingPush', ['race_id' => $rid, 'device' => ['id' => '01JDEVCE000000000000000000', 'name' => 'Telefon'],
        'events' => array_map(fn($x) => $x + ['id' => Ulid::new(), 'event_id' => $ev, 'at_raw' => (int)(microtime(true) * 1000), 'offset' => 0, 'data' => []], $list)])['results'];
}

return [
    'Notebook: převzetí, místní instalace, závod na notebooku, vrácení výsledků online' => function () {
        global $tmp;
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Offline test', 'date_from' => '2030-07-01', 'status' => 'reg', 'events' => ['S', 'L']]);
        $cat = array_column($r['categories'], 'id', 'name');
        $ev = array_column($r['events'], 'id', 'code');
        $a = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Anna', 'last_name' => 'Online', 'gender' => 'F', 'birth_year' => 1990, 'email' => 'anna@example.cz'],
            'category_id' => $cat['Open – Ženy'], 'events' => ['L'], 'bib' => 1]);
        // osoba v evidenci, která na závod přihlášená není (kontakty se do balíčku nedostanou)
        $other = Kernel::call('entrySave', ['race_id' => Kernel::call('raceCreate', ['name' => 'Jiný', 'date_from' => '2030-05-01', 'status' => 'done', 'events' => ['L']])['id'],
            'person' => ['first_name' => 'Petr', 'last_name' => 'Evidence', 'gender' => 'M', 'birth_year' => 1985, 'email' => 'petr@example.cz', 'phone' => '777'],
            'category_id' => Db::val("SELECT id FROM categories WHERE name = 'Open – Muži' AND race_id <> ?", [$r['id']]), 'events' => ['L']]);
        // převzetí → zámek
        $co = Kernel::call('offlineCheckout', ['race_id' => $r['id']]);
        T::ok(str_ends_with($co['name'], '.sup2zavod'));
        $pkg = json_decode(gzdecode(base64_decode($co['data'])), true);
        $byName = array_column($pkg['tables']['persons'], null, 'last_name');
        T::eq(['anna@example.cz', null, null], [$byName['Online']['email'], $byName['Evidence']['email'], $byName['Evidence']['phone']], 'kontakty jen u přihlášených');
        T::err('OFFLINE', fn() => Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'X', 'last_name' => 'Y', 'gender' => 'M'], 'category_id' => $cat['Open – Muži'], 'events' => ['L']]));
        T::eq(false, Kernel::call('regInfo', ['slug' => $r['slug']])['open'], 'online přihláška zavřená');
        T::eq($pkg['key'], json_decode(gzdecode(base64_decode(Kernel::call('offlineCheckout', ['race_id' => $r['id']])['data'])), true)['key'], 'opakované stažení = stejný klíč');
        // online stav stranou, notebook = čistá instalace z balíčku
        $bak = "$tmp-online"; @mkdir($bak);
        foreach (glob("$tmp/*") as $f) if (is_file($f)) copy($f, "$bak/" . basename($f));
        T::wipe();
        $up = of_upload('localUpload', [], gzdecode(base64_decode($co['data'])) === false ? '' : base64_decode($co['data']));
        T::eq(['Offline test', true], [$up['race'], $up['same_version']]);
        $me = Kernel::call('localInstall', ['name' => 'Notebook', 'email' => 'nb@example.cz', 'password' => 'Notebook-heslo-1']);
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $me['csrf'];
        $st = Kernel::call('status', []);
        T::eq($r['id'], $st['local']['race_id']);
        // na místě: nová přihláška (nová osoba), přihláška osoby z evidence, měření
        $n1 = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Nový', 'last_name' => 'Místní', 'gender' => 'M', 'birth_year' => 2000],
            'category_id' => $cat['Open – Muži'], 'events' => ['L'], 'bib' => 2]);
        $petrId = $byName['Evidence']['id'];
        $n2 = Kernel::call('entrySave', ['race_id' => $r['id'], 'person_id' => $petrId, 'person' => ['first_name' => 'Petr', 'last_name' => 'Evidence', 'gender' => 'M', 'birth_year' => 1985],
            'category_id' => $cat['Open – Muži'], 'events' => ['L'], 'bib' => 3]);
        $now = (int)(microtime(true) * 1000);
        of_push($r['id'], $ev['L'], [['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $now - 600000]]);
        of_push($r['id'], $ev['L'], [['type' => 'finish', 'entrant_id' => $a['id'], 'at_raw' => $now - 100000], ['type' => 'finish', 'entrant_id' => $n1['id'], 'at_raw' => $now - 90000]]);
        T::err('VALIDATION', fn() => Kernel::call('offlineCheckout', ['race_id' => $r['id']]));
        $ret = Kernel::call('offlineReturn', ['race_id' => $r['id']]);
        // zpět online
        T::wipe();
        foreach (glob("$bak/*") as $f) copy($f, "$tmp/" . basename($f));
        \Sup\Core\Db::use("$tmp/sup.sqlite"); \Sup\Core\Config::reset();
        T::as('admin@example.cz', 'Admin-heslo-1');
        T::err('VALIDATION', fn() => of_upload('offlineUpload', ['race_id' => $r['id']], base64_decode($co['data'])) && Kernel::call('offlineImport', ['race_id' => $r['id'], 'confirm' => 'NAHRÁT']), 'balíček převzetí nejde nahrát jako výsledky');
        of_upload('offlineUpload', ['race_id' => $r['id']], base64_decode($ret['data']));
        $info = Kernel::call('offlineInfo', ['race_id' => $r['id']]);
        T::eq([3, 2, 1], [$info['file']['entries'], $info['file']['entries_new'], $info['file']['persons_new']]);
        T::err('VALIDATION', fn() => Kernel::call('offlineImport', ['race_id' => $r['id'], 'confirm' => 'ano']));
        $res = Kernel::call('offlineImport', ['race_id' => $r['id'], 'confirm' => 'NAHRÁT']);
        T::eq([2, 3], [$res['entries_new'], $res['events_new']]);
        T::ok(!Kernel::call('offlineInfo', ['race_id' => $r['id']])['locked'], 'odemčeno');
        T::eq(1, (int)Db::val("SELECT COUNT(*) FROM persons WHERE last_name = 'Evidence'"), 'osoba z evidence se nezdvojila');
        T::eq('petr@example.cz', Db::val("SELECT email FROM persons WHERE last_name = 'Evidence'"), 'kontakty osoby zůstaly');
        $L = array_values(array_filter(Kernel::call('timingState', ['race_id' => $r['id']])['events'], fn($x) => $x['code'] === 'L'))[0];
        T::eq(2, count(array_filter($L['rows'], fn($x) => $x['state'] === 'done')), 'dojezdy z notebooku');
        T::ok((int)Db::val("SELECT COUNT(*) FROM audit WHERE action = 'offline.install' AND race_id = ?", [$r['id']]) === 1, 'záznam změn z notebooku připojen');
        Kernel::call('entrySave', ['race_id' => $r['id'], 'id' => $n2['id'], 'person' => ['first_name' => 'Petr', 'last_name' => 'Evidence', 'gender' => 'M', 'birth_year' => 1985],
            'category_id' => $cat['Open – Muži'], 'events' => ['L'], 'bib' => 3]);
        foreach (glob("$bak/*") as $f) unlink($f); rmdir($bak);
    },
    'Zrušení převzetí: odemkne závod, balíček z notebooku pak nejde nahrát' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Zrušení', 'date_from' => '2030-07-01', 'status' => 'live', 'events' => ['L']]);
        $co = Kernel::call('offlineCheckout', ['race_id' => $r['id']]);
        T::err('VALIDATION', fn() => Kernel::call('offlineCancel', ['race_id' => $r['id'], 'confirm' => 'ne']));
        Kernel::call('offlineCancel', ['race_id' => $r['id'], 'confirm' => 'zrušit']);
        T::ok(!Kernel::call('offlineInfo', ['race_id' => $r['id']])['locked']);
        // podvržený „return“ se starým klíčem
        $pkg = json_decode(gzdecode(base64_decode($co['data'])), true);
        $pkg['kind'] = 'return';
        of_upload('offlineUpload', ['race_id' => $r['id']], gzencode(json_encode($pkg)));
        T::err('VALIDATION', fn() => Kernel::call('offlineImport', ['race_id' => $r['id'], 'confirm' => 'NAHRÁT']));
    },
    'Víc zařízení: zápisy podle času zařízení, kolize ke kontrole, seznam zařízení' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Dva telefony', 'date_from' => '2030-07-01', 'status' => 'live', 'events' => ['L']]);
        $cat = array_column($r['categories'], 'id', 'name');
        $L = $r['events'][0]['id'];
        $e = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Jan', 'last_name' => 'Dvojí', 'gender' => 'M'], 'category_id' => $cat['Open – Muži'], 'events' => ['L'], 'bib' => 5])['id'];
        $now = (int)(microtime(true) * 1000);
        $push = fn(string $dev, string $name, array $list) => Kernel::call('timingPush', ['race_id' => $r['id'], 'device' => ['id' => $dev, 'name' => $name],
            'events' => array_map(fn($x) => $x + ['id' => Ulid::new(), 'event_id' => $L, 'offset' => 0, 'data' => []], $list)])['results'];
        $A = Ulid::new(); $B = Ulid::new();
        $push($A, 'Telefon A', [['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $now - 600000]]);
        // B (online) zapíše cíl v 10:05, A (bez signálu) zapsal tentýž cíl dřív a odešle ho až teď → platí dřívější čas, pozdější ke kontrole
        $push($B, 'Telefon B', [['type' => 'finish', 'entrant_id' => $e, 'at_raw' => $now - 100000]]);
        $push($A, 'Telefon A', [['type' => 'finish', 'entrant_id' => $e, 'at_raw' => $now - 130000]]);
        $row = array_values(array_filter(Kernel::call('timingState', ['race_id' => $r['id']])['events'][0]['rows'], fn($x) => $x['id'] === $e))[0];
        T::eq(470000, $row['net'], 'platí dřívější dojezd');
        $ch = Kernel::call('timingChecks', ['race_id' => $r['id']]);
        T::eq(1, count($ch));
        T::ok(str_starts_with($ch[0]['device'], 'Telefon B'));
        $dev = array_column(Kernel::call('timingDevices', ['race_id' => $r['id']]), 'events', 'name');
        T::eq(['Telefon A' => 2, 'Telefon B' => 1], [$dev['Telefon A'] => 0] ? ['Telefon A' => $dev['Telefon A'], 'Telefon B' => $dev['Telefon B']] : []);
    },
];
