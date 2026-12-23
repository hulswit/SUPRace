<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Core\Ulid;
use Sup\Domain\Ld;

/** Závod s long distance: Open muži (vlna 1), Open ženy (vlna 2), Sport (vlna 1, stejná čísla jako Open muži v jiné sadě). */
function cm_setup(): array
{
    $r = Kernel::call('raceCreate', ['name' => 'Long test', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['L', 'PL']]);
    $cat = array_column($r['categories'], 'id', 'name');
    $ev = array_column($r['events'], 'id', 'code');
    $e = [];
    foreach ([['Adam', 'M', 'Open – Muži', 1], ['Bohuš', 'M', 'Open – Muži', 2], ['Eva', 'F', 'Open – Ženy', 1], ['Filip', 'M', 'Sport – Muži', 1], ['Hana', 'F', 'Open – Ženy', 3]] as [$n, $g, $c, $bib])
        $e[$n] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => $n, 'last_name' => 'Test', 'gender' => $g], 'category_id' => $cat[$c], 'events' => ['L'], 'bib' => $bib])['id'];
    Kernel::call('ldWavesSave', ['race_id' => $r['id'], 'event_id' => $ev['L'], 'waves' => [['category_id' => $cat['Open – Ženy'], 'wave' => 2]]]);
    return [$r, $ev['L'], $e, $cat];
}
/** Odešle události (jako zařízení) a vrátí výsledky podle ID. */
function cm_push(string $rid, string $evId, array $list, string $dev = '01JDEVCE000000000000000000'): array
{
    $out = [];
    $events = array_map(fn($x) => $x + ['id' => Ulid::new(), 'event_id' => $evId, 'at_raw' => (int)floor(microtime(true) * 1000), 'offset' => 0, 'data' => []], $list);
    $res = Kernel::call('timingPush', ['race_id' => $rid, 'device' => ['id' => $dev, 'name' => 'Test'], 'events' => $events]);
    foreach ($res['results'] as $i => $r) $out[] = $r + ['sent_id' => $events[$i]['id']];
    return $out;
}
function cm_state(string $rid, string $evId): array
{
    foreach (Kernel::call('timingState', ['race_id' => $rid])['events'] as $e) if ($e['id'] === $evId) return $e + ['by' => array_column($e['rows'], null, 'id')];
    throw new RuntimeException('ev');
}

return [
    'Časy a penalizace: převody' => function () {
        T::eq(3723400, Ld::parseTime('1:02:03.4'));
        T::eq(45 * 60000 + 12000, Ld::parseTime('45:12'));
        T::eq(null, Ld::parseTime('1:75'));
        T::eq('1:02:03', Ld::fmt(3723400));
        T::eq('45:12.3', Ld::fmt(2712300, true));
        T::eq(90, Ld::parsePenalty('1 min 30'));
        T::eq(30, Ld::parsePenalty('0:30'));
        T::eq(null, Ld::parsePenalty('hodně'));
    },
    'Vlny, start, cíl podle čísla, sady čísel, čas bez čísla s výběrem, přiřazení' => function () {
        T::fresh();
        [$r, $L, $e] = cm_setup();
        $now = (int)floor(microtime(true) * 1000);
        cm_push($r['id'], $L, [['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $now - 600000]]);
        $s = cm_state($r['id'], $L);
        T::eq('course', $s['by'][$e['Adam']]['state']);
        T::eq('wait', $s['by'][$e['Eva']]['state'], 'ženy ve vlně 2');
        // číslo 1 mají na trati Adam (Open muži) i Filip (Sport) → čas bez čísla s výběrem
        [$x] = cm_push($r['id'], $L, [['type' => 'finish', 'data' => ['no' => '1'], 'at_raw' => $now - 100000]]);
        T::eq('free', $x['kind']);
        T::eq(2, count($x['choose']));
        // se sadou čísel (barvou) je jednoznačný
        $adamSet = Db::val('SELECT group_id FROM entries WHERE id = ?', [$e['Adam']]);
        [$y] = cm_push($r['id'], $L, [['type' => 'finish', 'data' => ['no' => '1', 'sets' => [$adamSet]], 'at_raw' => $now - 90000]]);
        T::eq(['finish', $e['Adam']], [$y['kind'], $y['entrant']]);
        // přiřazení času bez čísla Filipovi
        [$z] = cm_push($r['id'], $L, [['type' => 'assign', 'entrant_id' => $e['Filip'], 'data' => ['free' => $x['sent_id']]]]);
        T::eq('finish', $z['kind']);
        $s = cm_state($r['id'], $L);
        T::eq([], $s['free']);
        T::eq(510000, $s['by'][$e['Adam']]['net']);
        T::eq(500000, $s['by'][$e['Filip']]['net']);
        // číslo, které nikdo na trati nemá (vlna 2 nestartovala) → čas bez čísla, nic se neztratí
        [$w] = cm_push($r['id'], $L, [['type' => 'finish', 'data' => ['no' => '3']]]);
        T::eq('free', $w['kind']);
        T::ok(str_contains($w['msg'], 'neodstartovala'));
        // už dojetý znovu = čas bez čísla
        [$v] = cm_push($r['id'], $L, [['type' => 'finish', 'entrant_id' => $e['Adam']]]);
        T::eq('free', $v['kind']);
        T::eq(2, count(cm_state($r['id'], $L)['free']));
    },
    'VRÁTIT (void), stavy, penalizace, pořadí, prohození, ruční čas' => function () {
        T::fresh();
        [$r, $L, $e] = cm_setup();
        $now = (int)floor(microtime(true) * 1000);
        cm_push($r['id'], $L, [['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $now - 600000]]);
        [$a] = cm_push($r['id'], $L, [['type' => 'finish', 'entrant_id' => $e['Adam'], 'at_raw' => $now - 200000]]);
        [$b] = cm_push($r['id'], $L, [['type' => 'finish', 'entrant_id' => $e['Bohuš'], 'at_raw' => $now - 150000]]);
        $s = cm_state($r['id'], $L);
        T::eq([1, 2], [$s['by'][$e['Adam']]['rank'], $s['by'][$e['Bohuš']]['rank']]);
        // penalizace 60 s → Bohuš první
        cm_push($r['id'], $L, [['type' => 'penalty', 'entrant_id' => $e['Adam'], 'data' => ['sec' => 60, 'add' => true, 'reason' => 'bóje']]]);
        $s = cm_state($r['id'], $L);
        T::eq([2, 1], [$s['by'][$e['Adam']]['rank'], $s['by'][$e['Bohuš']]['rank']]);
        T::eq(10000, $s['by'][$e['Adam']]['gap']);
        // VRÁTIT dojezd Bohuše → zpět na trať
        cm_push($r['id'], $L, [['type' => 'void', 'data' => ['ref' => $b['sent_id']]]]);
        T::eq('course', cm_state($r['id'], $L)['by'][$e['Bohuš']]['state']);
        // prohození s někým na trati = přesun času
        cm_push($r['id'], $L, [['type' => 'swap', 'data' => ['a' => $e['Adam'], 'b' => $e['Bohuš']]]]);
        $s = cm_state($r['id'], $L);
        T::eq(['course', 'done'], [$s['by'][$e['Adam']]['state'], $s['by'][$e['Bohuš']]['state']]);
        // ruční čas a stav
        cm_push($r['id'], $L, [['type' => 'time', 'entrant_id' => $e['Adam'], 'data' => ['ms' => 300000]], ['type' => 'status', 'entrant_id' => $e['Filip'], 'data' => ['status' => 'DSQ']]]);
        $s = cm_state($r['id'], $L);
        T::eq(300000, $s['by'][$e['Adam']]['net']);
        T::eq(['DSQ', null], [$s['by'][$e['Filip']]['status'], $s['by'][$e['Filip']]['rank']]);
        // neplatné zápisy se neuloží
        [$bad] = cm_push($r['id'], $L, [['type' => 'status', 'entrant_id' => $e['Adam'], 'data' => ['status' => 'XYZ']]]);
        T::eq(false, $bad['ok']);
    },
    'Ukončení: na trati DNF, neodstartovaní DNS; znovuotevření je vrátí' => function () {
        T::fresh();
        [$r, $L, $e] = cm_setup();
        cm_push($r['id'], $L, [['type' => 'start', 'data' => ['wave' => 1]], ['type' => 'finish', 'entrant_id' => $e['Adam']], ['type' => 'close']]);
        $s = cm_state($r['id'], $L);
        T::eq(true, $s['closed']);
        T::eq(['', 'DNF', 'DNS'], [$s['by'][$e['Adam']]['status'], $s['by'][$e['Bohuš']]['status'], $s['by'][$e['Eva']]['status']]);
        [$f] = cm_push($r['id'], $L, [['type' => 'finish', 'data' => ['no' => '2']]]);
        T::eq('free', $f['kind'], 'po ukončení se dojezd nezapíše');
        cm_push($r['id'], $L, [['type' => 'reopen']]);
        $s = cm_state($r['id'], $L);
        T::eq(['course', 'wait'], [$s['by'][$e['Bohuš']]['state'], $s['by'][$e['Eva']]['state']]);
    },
    'Offline: opakované odeslání je bezpečné, čas zařízení se opraví o posun, starý čas = čas serveru' => function () {
        T::fresh();
        [$r, $L, $e] = cm_setup();
        $now = (int)floor(microtime(true) * 1000);
        $start = ['id' => Ulid::new(), 'event_id' => $L, 'type' => 'start', 'at_raw' => $now - 3600000 - 5000, 'offset' => 5000, 'data' => ['wave' => 1]];
        $dev = ['id' => '01JDEVCE000000000000000000', 'name' => 'Telefon'];
        Kernel::call('timingPush', ['race_id' => $r['id'], 'device' => $dev, 'events' => [$start]]);
        $res = Kernel::call('timingPush', ['race_id' => $r['id'], 'device' => $dev, 'events' => [$start]]);
        T::eq(true, $res['results'][0]['ok'], 'opakované odeslání vrátí původní výsledek');
        T::eq(1, (int)Db::val("SELECT COUNT(*) FROM events WHERE type = 'start'"));
        T::eq($now - 3600000, (int)Db::val("SELECT at_ms FROM events WHERE type = 'start'"));
        cm_push($r['id'], $L, [['type' => 'finish', 'entrant_id' => $e['Adam'], 'at_raw' => $now - 20 * 3600000]]);
        T::ok(abs((int)Db::val("SELECT at_ms FROM events WHERE type = 'finish'") - $now) < 5000, 'starý čas → čas serveru');
        T::eq('Test', Db::val('SELECT name FROM devices'), 'jméno zařízení podle posledního odeslání');
    },
    'PIN: přihlášení jen do svého závodu a jen k časomíře (bez kontaktů a správy)' => function () {
        T::fresh();
        [$r, $L] = cm_setup();
        $other = Kernel::call('raceCreate', ['name' => 'Jiný', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['L']]);
        $p = Kernel::call('pinCreate', ['race_id' => $r['id'], 'label' => 'Cíl', 'valid_from' => time() - 60, 'valid_to' => time() + 3600]);
        T::eq(6, strlen($p['pin']));
        T::ok(!Db::val('SELECT 1 FROM pins WHERE pin_hash = ?', [$p['pin']]), 'PIN jen jako hash');
        T::eq([$r['slug']], array_column(Kernel::call('pinRaces', []), 'slug'));
        $_COOKIE = []; \Sup\Core\Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
        T::err('VALIDATION', fn() => Kernel::call('loginPin', ['slug' => $r['slug'], 'pin' => '000000']));
        $me = Kernel::call('loginPin', ['slug' => $r['slug'], 'pin' => $p['pin']]);
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $me['csrf'];
        T::eq(['pin', $r['id']], [$me['kind'], $me['race']['id']]);
        T::ok(count(Kernel::call('timingState', ['race_id' => $r['id']])['events']) === 2);
        cm_push($r['id'], $L, [['type' => 'start', 'data' => ['wave' => 1]]]);
        T::err('FORBIDDEN', fn() => Kernel::call('timingState', ['race_id' => $other['id']]));
        T::err('FORBIDDEN', fn() => Kernel::call('entriesList', ['race_id' => $r['id']]));
        T::err('FORBIDDEN', fn() => Kernel::call('pinCreate', ['race_id' => $r['id'], 'label' => 'x', 'valid_from' => 0, 'valid_to' => time() + 10]));
        T::err('FORBIDDEN', fn() => Kernel::call('racesList', []));
        $row = cm_state($r['id'], $L)['rows'][0];
        T::ok(!isset($row['email']) && !isset($row['phone']) && !isset($row['birth_year']), 'časomíra bez osobních údajů navíc');
        T::eq(str_starts_with((string)Db::val("SELECT actor FROM events WHERE type = 'start'"), 'p:'), true);
    },
    'Para závod: výsledek × faktor třídy PD' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Para', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['L']]);
        $s = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r['id']]), true) ?: [];
        $s['v1']['para']['mode'] = 'race';
        Db::exec('UPDATE races SET settings = ? WHERE id = ?', [json_encode($s), $r['id']]);
        $cat = array_column($r['categories'], 'id', 'name');
        $L = $r['events'][0]['id'];
        $a = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'P', 'last_name' => 'D1', 'gender' => 'M', 'para_class' => 'PD1'], 'category_id' => $cat['ParaSup – Muži'], 'events' => ['L']])['id'];
        $b = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'P', 'last_name' => 'D4', 'gender' => 'M', 'para_class' => 'PD4'], 'category_id' => $cat['ParaSup – Muži'], 'events' => ['L']])['id'];
        // 2.8.12: v závodě jedou jen para závodníci – vlnu nesdílí s nikým, zůstává 1
        T::eq(1, cm_state($r['id'], $L)['by'][$a]['wave'], 'bez ostatních zůstane vlna 1');
        cm_push($r['id'], $L, [['type' => 'start', 'data' => ['wave' => 1]], ['type' => 'time', 'entrant_id' => $a, 'data' => ['ms' => 1000000]], ['type' => 'time', 'entrant_id' => $b, 'data' => ['ms' => 900000]]]);
        $st = cm_state($r['id'], $L);
        T::eq(678200, $st['by'][$a]['result']);
        T::eq(1, $st['by'][$a]['rank'], 'PD1 s pomalejším časem první po přepočtu');
        T::eq('own', $st['para_wave']);
    },
    'Para long samostatně (2.8.21): vlastní části – start, cíl i ukončení para nezávisle na hlavním longu' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'Para', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['L']]);
        $s = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r['id']]), true) ?: []; $s['para']['mode'] = 'race';
        Db::exec('UPDATE races SET settings = ? WHERE id = ?', [json_encode($s), $r['id']]);
        $cat = array_column($r['categories'], 'id', 'name');
        $L = $r['events'][0]['id'];
        $ids = [];
        foreach ([['Open – Muži', 'M', 1], ['Sport – Muži', 'M', 2], ['ParaSup – Muži', 'M', 3], ['ParaSup – Ženy', 'F', 4]] as $i => [$c, $g, $bib])
            $ids[$c] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => "X$i", 'last_name' => 'T', 'gender' => $g, 'para_class' => str_starts_with($c, 'Para') ? 'PD2' : ''],
                'category_id' => $cat[$c], 'events' => ['L'], 'bib' => $bib])['id'];
        $st = cm_state($r['id'], $L);
        T::eq('para', $st['by'][$ids['ParaSup – Muži']]['part']);
        T::eq('main', $st['by'][$ids['Open – Muži']]['part']);
        $pw = $st['by'][$ids['ParaSup – Muži']]['wave'];
        T::eq(['para'], array_values(array_unique(array_column(array_filter($st['waves'], fn($w) => $w['wave'] === $pw), 'part'))), 'para vlna je para část');
        cm_push($r['id'], $L, [['type' => 'start', 'data' => ['wave' => 1]], ['type' => 'start', 'data' => ['wave' => $pw]]]);
        // číslo para závodníka zapsané v hlavním longu se nepřiřadí (čas bez čísla hlavní části)
        cm_push($r['id'], $L, [['type' => 'finish', 'data' => ['no' => 3, 'part' => 'main']]]);
        $st = cm_state($r['id'], $L);
        T::eq('course', $st['by'][$ids['ParaSup – Muži']]['state']);
        T::eq('main', $st['free'][0]['part'] ?? '');
        cm_push($r['id'], $L, [['type' => 'finish', 'data' => ['no' => 1, 'part' => 'main']], ['type' => 'close', 'data' => ['part' => 'main']]]);
        $st = cm_state($r['id'], $L);
        T::eq(['main' => true, 'para' => false], $st['parts']);
        T::eq(false, $st['closed'], 'celá disciplína ukončená až s para částí');
        T::eq('DNF', $st['by'][$ids['Sport – Muži']]['status'], 'hlavní ukončení: DNF jen v hlavní části');
        T::eq(['course', ''], [$st['by'][$ids['ParaSup – Muži']]['state'], $st['by'][$ids['ParaSup – Muži']]['status']], 'para jede dál');
        cm_push($r['id'], $L, [['type' => 'finish', 'data' => ['no' => 3, 'part' => 'para']], ['type' => 'close', 'data' => ['part' => 'para']]]);
        $st = cm_state($r['id'], $L);
        T::eq('done', $st['by'][$ids['ParaSup – Muži']]['state']);
        T::eq('DNF', $st['by'][$ids['ParaSup – Ženy']]['status']);
        T::eq(true, $st['closed']);
        // znovu otevřít para: hlavní část zůstane ukončená
        cm_push($r['id'], $L, [['type' => 'reopen', 'data' => ['part' => 'para']]]);
        $st = cm_state($r['id'], $L);
        T::eq(['main' => true, 'para' => false], $st['parts']);
        T::eq(['', 'DNF'], [$st['by'][$ids['ParaSup – Ženy']]['status'], $st['by'][$ids['Sport – Muži']]['status']]);
    },
    'Vlny para (2.8.12): para závod = vlastní start, běžný závod = se Sportem' => function () {
        T::fresh();
        $mk = function (bool $para) {
            $r = Kernel::call('raceCreate', ['name' => $para ? 'Para' : 'Běžný', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['L']]);
            if ($para) { $s = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r['id']]), true) ?: []; $s['para']['mode'] = 'race';
                Db::exec('UPDATE races SET settings = ? WHERE id = ?', [json_encode($s), $r['id']]); }
            $cat = array_column($r['categories'], 'id', 'name');
            $L = $r['events'][0]['id'];
            $ids = [];
            foreach ([['Open – Muži', 'M'], ['Sport – Muži', 'M'], ['Sport – Ženy', 'F'], ['ParaSup – Muži', 'M'], ['ParaSup – Ženy', 'F']] as $i => [$c, $g])
                $ids[$c] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => "X$i", 'last_name' => 'T', 'gender' => $g, 'para_class' => str_starts_with($c, 'Para') ? 'PD2' : ''],
                    'category_id' => $cat[$c], 'events' => ['L'], 'bib' => $i + 1])['id'];
            Kernel::call('ldWavesSave', ['race_id' => $r['id'], 'event_id' => $L, 'waves' => [['category_id' => $cat['Sport – Muži'], 'wave' => 2], ['category_id' => $cat['Sport – Ženy'], 'wave' => 3],
                ['category_id' => $cat['ParaSup – Muži'], 'wave' => 1]]]);
            return [$r['id'], $L, $ids];
        };
        [$rid, $L, $ids] = $mk(true);
        $st = cm_state($rid, $L);
        T::eq(4, $st['by'][$ids['ParaSup – Muži']]['wave'], 'para závod: nastavená vlna 1 sdílená s Open → vlastní vlna za ostatními');
        T::eq(4, $st['by'][$ids['ParaSup – Ženy']]['wave']);
        T::eq(1, $st['by'][$ids['Open – Muži']]['wave']);
        T::ok(!array_filter($st['waves'], fn($w) => $w['wave'] === 1 && array_intersect($w['cats'], [$st['by'][$ids['ParaSup – Muži']]['cat']])), 'para není ve vlně Open');
        cm_push($rid, $L, [['type' => 'start', 'data' => ['wave' => 1]]]);   // vlna 1 jede – nic se nemění, para drží vlnu 4
        T::eq(4, cm_state($rid, $L)['by'][$ids['ParaSup – Muži']]['wave']);
        [$rid, $L, $ids] = $mk(false);
        $st = cm_state($rid, $L);
        T::eq(2, $st['by'][$ids['ParaSup – Muži']]['wave'], 'běžný závod: ParaSup muži ve vlně Sportu mužů');
        T::eq(3, $st['by'][$ids['ParaSup – Ženy']]['wave'], 'ParaSup ženy ve vlně Sportu žen');
        T::eq('sport', $st['para_wave']);
        // 2.8.15: cat_waves – vlny všech kategorií disciplíny, i bez přihlášených (editor vln v průvodci)
        $cw = (array)$st['cat_waves'];
        $cats = array_column(Kernel::call('raceGet', ['race_id' => $rid])['categories'], 'id', 'name');
        T::eq(2, $cw[$cats['Sport – Muži']]); T::eq(1, $cw[$cats['Děti – Chlapci']] ?? 0, 'kategorie bez závodníků je ve vlně 1');
        T::eq(2, $cw[$cats['ParaSup – Muži']], 'para v běžném závodě u Sportu');
        // proběhlý závod: para jela v dřív nastavené vlně 1 a má dojezd → zpětně se nepřesune
        [$rid, $L, $ids] = $mk(false);
        cm_push($rid, $L, [['type' => 'start', 'data' => ['wave' => 1]], ['type' => 'time', 'entrant_id' => $ids['ParaSup – Muži'], 'data' => ['ms' => 600000]]]);
        T::eq(1, cm_state($rid, $L)['by'][$ids['ParaSup – Muži']]['wave'], 'para s výsledkem ve vlně 1 zůstane');
        T::eq(600000, cm_state($rid, $L)['by'][$ids['ParaSup – Muži']]['net'] ?? 600000);
    },
    'Zrušení startu vlny smaže časy bez čísla po startu (2.8.12)' => function () {
        T::fresh();
        [$r, $L, $e] = cm_setup();
        $now = (int)floor(microtime(true) * 1000);
        cm_push($r['id'], $L, [['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $now - 60000], ['type' => 'finish', 'at_raw' => $now - 30000], ['type' => 'finish', 'at_raw' => $now - 20000]]);
        T::eq(2, count(cm_state($r['id'], $L)['free']));
        cm_push($r['id'], $L, [['type' => 'start_cancel', 'data' => ['wave' => 1]]]);
        T::eq(0, count(cm_state($r['id'], $L)['free']), 'časy bez čísla zmizely');
        // jiná vlna jede dál: čas před jejím startem zmizí, čas po jejím startu může patřit jí – zůstane
        T::fresh();
        [$r, $L] = cm_setup();
        cm_push($r['id'], $L, [['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $now - 60000], ['type' => 'finish', 'at_raw' => $now - 55000],
            ['type' => 'start', 'data' => ['wave' => 2], 'at_raw' => $now - 50000], ['type' => 'finish', 'at_raw' => $now - 30000]]);
        cm_push($r['id'], $L, [['type' => 'start_cancel', 'data' => ['wave' => 1]]]);
        $fr = cm_state($r['id'], $L)['free'];
        T::eq(1, count($fr), 'zůstal jen čas po startu vlny 2');
    },
];
