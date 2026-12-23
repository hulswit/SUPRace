<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Auth;
use Sup\Core\Db;

/** 2.9.46: vlastní PIN 4–6 číslic, zobrazení PINu pořadatelem, PIN správy závodu (jako 0.21). */
function pn_login(string $slug, string $pin, bool $manage = false): array
{
    $_COOKIE = []; Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
    $me = Kernel::call('loginPin', ['slug' => $slug, 'pin' => $pin] + ($manage ? ['manage' => true] : []));
    $_SERVER['HTTP_X_CSRF_TOKEN'] = $me['csrf'];
    return $me;
}

return [
    'Vlastní PIN, jedinečnost, zobrazení PINu, druh' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Piny', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['S']]);
        $rid = $r['id'];
        $t = ['race_id' => $rid, 'valid_from' => time() - 60, 'valid_to' => time() + 3600];
        // vlastní PIN 4–6 číslic bez kontroly složitosti
        $a = Kernel::call('pinCreate', $t + ['label' => 'Start', 'pin' => '1111']);
        T::eq('1111', $a['pin']);
        T::err('VALIDATION', fn() => Kernel::call('pinCreate', $t + ['label' => 'x', 'pin' => '123']));
        T::err('VALIDATION', fn() => Kernel::call('pinCreate', $t + ['label' => 'x', 'pin' => '1234567']));
        T::err('VALIDATION', fn() => Kernel::call('pinCreate', $t + ['label' => 'x', 'pin' => '12a4']));
        T::err('VALIDATION', fn() => Kernel::call('pinCreate', $t + ['label' => 'x', 'pin' => '1111']), 'stejný PIN u závodu');
        $m = Kernel::call('pinCreate', $t + ['label' => 'Ředitel', 'pin' => '654321', 'kind' => 'manage']);
        $g = Kernel::call('pinCreate', $t + ['label' => 'Cíl']);
        T::ok((bool)preg_match('/^\d{6}$/', $g['pin']), 'náhodný PIN 6 číslic');
        // v databázi jen otisk a zašifrovaný PIN, ne čitelný
        $row = Db::one('SELECT * FROM pins WHERE id = ?', [$a['id']]);
        T::ok(!str_contains(json_encode($row), '"1111"') && str_starts_with($row['pin_enc'], 'v1:'), 'PIN není v databázi čitelně');
        T::eq('1111', Kernel::call('pinShow', ['race_id' => $rid, 'id' => $a['id']])['pin'], 'pořadatel PIN zobrazí');
        T::eq('654321', Kernel::call('pinShow', ['race_id' => $rid, 'id' => $m['id']])['pin']);
        T::ok((bool)Db::val("SELECT 1 FROM audit WHERE action = 'pin.show' AND target = ?", [$a['id']]), 'zobrazení je v záznamu změn');
        $list = array_column(Kernel::call('pinsList', ['race_id' => $rid]), null, 'id');
        T::eq('manage', $list[$m['id']]['kind']);
        T::ok($list[$a['id']]['can_show'], 'lze zobrazit');
        // starší PIN bez zašifrované podoby zobrazit nejde
        Db::exec("UPDATE pins SET pin_enc = '' WHERE id = ?", [$g['id']]);
        T::ok(!array_column(Kernel::call('pinsList', ['race_id' => $rid]), null, 'id')[$g['id']]['can_show']);
        T::err('VALIDATION', fn() => Kernel::call('pinShow', ['race_id' => $rid, 'id' => $g['id']]));
    },
    'PIN správy = pořadatel jednoho závodu; PIN časomíry jen časomíra' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Správa PINem', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['S']]);
        $o = Kernel::call('raceCreate', ['name' => 'Jiný závod', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['S']]);
        $rid = $r['id'];
        $cat = array_column($r['categories'], 'id', 'name');
        $t = ['race_id' => $rid, 'valid_from' => time() - 60, 'valid_to' => time() + 3600];
        $tp = Kernel::call('pinCreate', $t + ['label' => 'Start', 'pin' => '2222']);
        $mp = Kernel::call('pinCreate', $t + ['label' => 'Ředitel', 'pin' => '3333', 'kind' => 'manage']);
        $races = array_column(Kernel::call('pinRaces', ['manage' => true]), 'slug');
        T::ok(in_array($r['slug'], $races, true) && !in_array($o['slug'], $races, true), 'pinRaces manage jen závody s PINem správy');
        // PIN časomíry se do administrace nepřihlásí
        T::err('VALIDATION', fn() => pn_login($r['slug'], '2222', true));
        $me = pn_login($r['slug'], '2222');
        T::eq('timing', $me['pin']['kind']);
        T::err('FORBIDDEN', fn() => Kernel::call('entriesList', ['race_id' => $rid]), 'časomíra nevidí registraci');
        // PIN správy: registrace, nastavení, PINy časomíry
        $me = pn_login($r['slug'], '3333', true);
        T::eq('manage', $me['pin']['kind']);
        T::eq($rid, $me['race']['id']);
        $e = Kernel::call('entrySave', ['race_id' => $rid, 'person' => ['first_name' => 'Pin', 'last_name' => 'Správce', 'gender' => 'M', 'email' => 'p@example.cz'], 'category_id' => $cat['Open – Muži'], 'events' => ['S']]);
        T::eq('p@example.cz', array_column(Kernel::call('entriesList', ['race_id' => $rid]), null, 'id')[$e['id']]['person']['email'], 'vidí kontakty jako pořadatel');
        Kernel::call('raceGet', ['race_id' => $rid]);
        Kernel::call('personSearch', ['q' => 'Spr']);
        Kernel::call('clubsList', []);
        T::ok(count(Kernel::call('auditList', ['race_id' => $rid])['items']) > 0, 'záznam změn svého závodu');
        T::err('FORBIDDEN', fn() => Kernel::call('auditList', []), 'ne celý záznam změn');
        T::err('FORBIDDEN', fn() => Kernel::call('raceGet', ['race_id' => $o['id']]), 'jiný závod ne');
        T::err('FORBIDDEN', fn() => Kernel::call('usersList', []));
        T::err('FORBIDDEN', fn() => Kernel::call('racesList', []));
        T::err('FORBIDDEN', fn() => Kernel::call('raceMessageSend', ['race_id' => $rid, 'to' => 'all', 'via' => 'push', 'title' => 'x', 'text' => 'y']), 'zprávy jen přihlášený pořadatel');
        // PINy: jen časomíra, ne déle než vlastní PIN
        T::err('FORBIDDEN', fn() => Kernel::call('pinCreate', $t + ['label' => 'x', 'kind' => 'manage']));
        $n = Kernel::call('pinCreate', ['race_id' => $rid, 'label' => 'Cíl 2', 'valid_from' => time() - 60, 'valid_to' => time() + 99999]);
        T::ok((int)Db::val('SELECT valid_to FROM pins WHERE id = ?', [$n['id']]) <= time() + 3600, 'platnost zkrácena na PIN správy');
        T::eq('2222', Kernel::call('pinShow', ['race_id' => $rid, 'id' => $tp['id']])['pin'], 'PIN časomíry zobrazí');
        T::err('FORBIDDEN', fn() => Kernel::call('pinShow', ['race_id' => $rid, 'id' => $mp['id']]), 'PIN správy ne');
        $l = array_column(Kernel::call('pinsList', ['race_id' => $rid]), null, 'id');
        T::ok($l[$mp['id']]['mine'] && !$l[$mp['id']]['can_show']);
        T::err('FORBIDDEN', fn() => Kernel::call('pinDelete', ['race_id' => $rid, 'id' => $mp['id']]));
        Kernel::call('pinDelete', ['race_id' => $rid, 'id' => $n['id']]);
        // potvrzení výsledků z administrace PINem správy platí jako pořadatel
        Kernel::call('heatsSeed', ['race_id' => $rid, 'event_id' => $r['events'][0]['id']]);
        $st = Kernel::call('heatsState', ['race_id' => $rid])['heats'][0]['starts'][0];
        $res = Kernel::call('timingPush', ['race_id' => $rid, 'device' => ['id' => '01JADMNDEV0000000000000000', 'name' => 'admin'], 'events' => [['id' => \Sup\Core\Ulid::new(), 'event_id' => $r['events'][0]['id'],
            'type' => 'result', 'start_id' => $st['id'], 'at_raw' => (int)floor(microtime(true) * 1000), 'offset' => 0, 'data' => ['rows' => [['id' => $e['id'], 'place' => 1, 'time' => null, 'status' => '']]]]]]);
        T::ok($res['results'][0]['ok']);
        T::eq('ok', Kernel::call('heatsState', ['race_id' => $rid])['heats'][0]['starts'][0]['conf'], 'zápis PINem správy v administraci je potvrzený');
        $res = Kernel::call('timingPush', ['race_id' => $rid, 'device' => ['id' => '01JADMNDEV0000000000000000', 'name' => 'admin'], 'events' => [['id' => \Sup\Core\Ulid::new(), 'event_id' => $r['events'][0]['id'],
            'type' => 'confirm', 'start_id' => $st['id'], 'at_raw' => (int)floor(microtime(true) * 1000), 'offset' => 0, 'data' => []]]]);
        T::ok($res['results'][0]['ok'], 'PIN správy smí potvrdit');
        // smazání PINu správy pořadatelem ukončí relaci
        T::as('admin@example.cz', 'Admin-heslo-1');
        Kernel::call('pinDelete', ['race_id' => $rid, 'id' => $mp['id']]);
        T::eq(0, (int)Db::val("SELECT COUNT(*) FROM sessions WHERE pin_id = ?", [$mp['id']]));
    },
    'Migrace 016 dvakrát (2.9.49): souběžné spuštění neselže na existujícím sloupci' => function () {
        T::fresh();
        Db::exec("DELETE FROM migrations WHERE name = '016_piny'");
        T::eq(['016_piny'], Db::migrate(), 'migrace proběhne znovu bez chyby');
        T::eq([], Db::migrate(), 'podruhé už nic');
        $cols = array_column(Db::all('PRAGMA table_info(pins)'), 'name');
        T::ok(in_array('kind', $cols, true) && in_array('pin_enc', $cols, true));
    },
];
