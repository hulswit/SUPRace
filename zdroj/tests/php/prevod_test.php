<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Domain\ImportV1;

require_once dirname(__DIR__) . '/fixtures/v1-mini.php';

return [
    'Převod 0.21: kontrola souboru' => function () {
        $p = sys_get_temp_dir() . '/pv-bad.sqlite';
        file_put_contents($p, str_repeat('x', 2000));
        T::eq('not_sqlite', ImportV1::check($p));
        $db = new PDO('sqlite:' . $p . '2'); $db->exec('CREATE TABLE a (x)'); $db->exec('INSERT INTO a VALUES (' . str_repeat('1', 3000) . ')');
        T::eq('not_v1', ImportV1::check($p . '2'));
        @unlink($p); @unlink($p . '2');
    },
    'Převod 0.21: osoby, sloučení, kluby, závody, přihlášky, štafety, souhlasy, přístupy' => function () {
        T::fresh();
        pv_make(ImportV1::path());
        $st = Kernel::call('importStatus', []);
        T::eq(true, $st['file']);
        T::eq(3, $st['preview']['persons']);
        $r = Kernel::call('importRun', []);
        T::eq(2, $r['users'], 'admin@example.cz už existuje');
        T::eq(3, $r['persons']);
        T::eq(1, $r['persons_merged']);
        // sloučená osoba 3 → 1: přihláška patří Adámkovi
        $race = Db::one("SELECT * FROM races WHERE slug = 'jbc-2027'");
        T::eq('reg', $race['status']);
        $s = json_decode($race['settings'], true);
        T::eq('Popis', $s['description']);
        T::eq(['size' => 8], $s['v1']['fmt']['S']);
        T::eq(['S', 'T', 'L', 'PT', 'R'], array_column(Db::all('SELECT code FROM race_events WHERE race_id = ? ORDER BY sort', [$race['id']]), 'code'));
        // správce bez přiřazení vidí registraci jen bez kontaktů a plateb (jako 0.21.31)
        $fv = Kernel::call('entriesList', ['race_id' => $race['id']]);
        T::eq([null, null, ''], [$fv[0]['vs'], $fv[0]['person']['email'], $fv[0]['pay_method']], 'správce bez přiřazení');
        T::eq(true, Kernel::call('raceGet', ['race_id' => $race['id']])['fed_view']);
        Db::insert('user_races', ['user_id' => \Sup\Core\Auth::user()['id'], 'race_id' => $race['id']]);
        $ent = Kernel::call('entriesList', ['race_id' => $race['id']]);
        T::eq(['Adámek', 'Erbenová', 'Para'], array_map(fn($e) => $e['person']['last_name'], $ent));
        T::eq(['S', 'L', 'PT'], $ent[0]['events']);
        T::eq('Open – Muži', Db::val('SELECT name FROM categories WHERE id = ?', [$ent[0]['category_id']]));
        T::eq('3270001', $ent[0]['vs']);
        T::eq('Tým A', $ent[0]['team_name']);
        T::eq('cancelled', $ent[2]['status']);
        T::eq('ParaSup – Muži', Db::val('SELECT name FROM categories WHERE id = ?', [$ent[2]['category_id']]));
        // kontakt z přihlášky jen doplní prázdný (Eva už e-mail má), para třída na osobu
        T::eq('eva@example.cz', $ent[1]['person']['email']);
        T::eq('PD3', $ent[2]['person']['para_class']);
        T::eq('petr@example.cz', $ent[2]['person']['email']);
        // klub „Bez oddílu“ = bez klubu; nový klub Kotva; alias JBC
        T::eq(null, $ent[2]['person']['club']);
        T::eq('Kotva', $ent[1]['person']['club']);
        T::eq('jbc', Db::val('SELECT alias FROM club_aliases'));
        // štafeta s členy
        T::eq(2, (int)Db::val('SELECT COUNT(*) FROM team_members'));
        // souhlasy navázané na osobu, závod i přihlášku
        T::eq(2, (int)Db::val('SELECT COUNT(*) FROM consents WHERE person_id = ?', [$ent[0]['person_id']]));
        T::eq($ent[0]['id'], Db::val("SELECT entry_id FROM consents WHERE source = 'web'"));
        // externí závod, členství, přístup pořadatele, uživatel bez hesla se nepřihlásí
        T::eq(1, (int)Db::val('SELECT external FROM races WHERE slug = ?', ['stary']));
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM race_events WHERE race_id = (SELECT id FROM races WHERE slug = ?)', ['stary']));
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM memberships'));
        T::eq('org@example.cz', Db::val('SELECT u.email FROM user_races ur JOIN users u ON u.id = ur.user_id'));
        T::eq('!', Db::val("SELECT pw_hash FROM users WHERE email = 'bez@example.cz'"));
        T::eq('Česká Federace Surf & SUP', Kernel::call('status', [])['org']['name']);
        // SMTP heslo ani jiná nastavení se nepřevádí
        T::ok(!Db::val("SELECT 1 FROM settings WHERE v LIKE '%tajne%'"));
        // mapa ID pro další etapy
        T::eq($ent[0]['person_id'], Db::val("SELECT new_id FROM v1_map WHERE kind = 'person' AND old_id = '3'"));
    },
    'Převod 0.21: podruhé jen se smazáním dosavadních dat' => function () {
        T::fresh();
        pv_make(ImportV1::path());
        Kernel::call('importRun', []);
        T::err('CONFLICT', fn() => Kernel::call('importRun', []));
        Kernel::call('importRun', ['replace' => true]);
        T::eq(3, (int)Db::val('SELECT COUNT(*) FROM persons'));
        T::eq(3, (int)Db::val('SELECT COUNT(*) FROM users'), 'uživatelé se neduplikují');
    },
    'Převod 0.21: nahrání po částech' => function () {
        T::fresh();
        $src = sys_get_temp_dir() . '/pv-up.sqlite';
        pv_make($src);
        $bin = file_get_contents($src);
        $parts = str_split($bin, (int)ceil(strlen($bin) / 3));
        foreach ($parts as $i => $chunk) $r = Kernel::call('importUpload', ['index' => $i, 'total' => count($parts), 'data' => base64_encode($chunk)]);
        T::eq(['done' => true, 'error' => null], $r);
        T::eq($bin, file_get_contents(ImportV1::path()));
        T::eq(true, Kernel::call('importStatus', [])['file']);
        // chybějící začátek
        T::err('VALIDATION', fn() => Kernel::call('importUpload', ['index' => 1, 'total' => 2, 'data' => base64_encode('x')]));
        $r = Kernel::call('importUpload', ['index' => 0, 'total' => 1, 'data' => base64_encode(str_repeat('y', 5000))]);
        T::ok($r['error'] !== null, 'neplatný soubor');
        @unlink($src);
    },
    'Převod skutečné databáze (SUP_V1_DB, jen lokálně)' => function () {
        $real = getenv('SUP_V1_DB');
        if (!$real || !is_file($real)) { T::ok(true); return; }
        T::fresh();
        copy($real, ImportV1::path());
        $r = Kernel::call('importRun', []);
        T::ok($r['persons'] > 0 && $r['entries'] > 0);
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM entries WHERE category_id IS NULL OR person_id NOT IN (SELECT id FROM persons)'));
        foreach (Kernel::call('racesList', ['external' => true]) as $race) if (!$race['external']) Kernel::call('entriesList', ['race_id' => $race['id']]);
        echo "      převedeno: " . json_encode($r) . "\n";
        foreach (Kernel::call('racesList', ['external' => false]) as $race) Db::exec('INSERT OR IGNORE INTO user_races (user_id, race_id) VALUES (?, ?)', [\Sup\Core\Auth::user()['id'], $race['id']]);   // správce jako pořadatel všech závodů
        foreach (Kernel::call('racesList', ['external' => false]) as $race) foreach (Kernel::call('heatsState', ['race_id' => $race['id']])['heats'] as $h) {
            if (!$h['starts']) continue;
            $sum = [];
            foreach ($h['groups'] as $g) if ($g['rounds']) $sum[] = $g['name'] . ': ' . count(array_filter($h['starts'], fn($s) => $s['grp'] === $g['key'])) . ' rozj., '
                . count(array_filter($g['standings']['rows'], fn($x) => $x['pos'] !== null)) . ' s pořadím' . ($g['fits'] ? '' : ' (jiný plán)');
            echo "      {$race['name']} {$h['code']}: " . implode('; ', $sum) . "\n";
        }
        foreach (Kernel::call('racesList', ['external' => false]) as $race) {
            foreach (Kernel::call('heatsState', ['race_id' => $race['id']])['schedule'] as $sc) if ($sc['cfg']['start'] !== '')
                echo "      harmonogram {$race['name']} {$sc['base']}: " . count($sc['items']) . ' jízd, ' . implode(', ', array_map(fn($x) => $x['time'] . ' ' . $x['grp_name'] . ' ' . $x['name'], array_slice($sc['items'], 0, 3))) . " … konec {$sc['end']}\n";
            if (in_array('R', $race['events'], true)) { $rs = Kernel::call('relayState', ['race_id' => $race['id']]); echo "      štafeta {$race['name']}: " . count($rs['teams']) . ' týmů, ' . implode(', ', array_column($rs['teams'], 'name')) . "\n"; }
        }
    },
];
