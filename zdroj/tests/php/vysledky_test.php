<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Api\PublicApi;
use Sup\Core\Db;
use Sup\Core\Ulid;
use Sup\Domain\Results;

/** Závod s long distance: 5 mužů Open (různé ročníky), 1 žena; souhlas se zveřejněním jen někteří. */
function vy_setup(string $status = 'live'): array
{
    $year = (int)date('Y');
    $r = Kernel::call('raceCreate', ['name' => 'Výsledky test', 'date_from' => date('Y-m-d'), 'status' => $status, 'events' => ['L', 'S']]);
    $cat = array_column($r['categories'], 'id', 'name');
    $ev = array_column($r['events'], 'id', 'code');
    $e = [];
    foreach ([['Adam', 'M', 1, $year - 45, true], ['Bohuš', 'M', 2, $year - 30, false], ['Cyril', 'M', 3, $year - 52, true], ['David', 'M', 4, $year - 44, true],
        ['Emil', 'M', 5, $year - 61, false], ['Eva', 'F', 6, $year - 25, true]] as [$n, $g, $bib, $by, $pub])
        $e[$n] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => $n, 'last_name' => 'Tajný', 'gender' => $g, 'birth_year' => $by, 'email' => 'c' . $bib . '@x.cz', 'phone' => '777123456'],
            'category_id' => $cat[$g === 'M' ? 'Open – Muži' : 'Open – Ženy'], 'events' => ['L', 'S'], 'bib' => $bib, 'consent_publish' => $pub])['id'];
    return [$r, $ev, $e];
}
function vy_push(string $rid, string $evId, array $list): void
{
    $events = array_map(fn($x) => $x + ['id' => Ulid::new(), 'event_id' => $evId, 'offset' => 0, 'data' => []], $list);
    Kernel::call('timingPush', ['race_id' => $rid, 'device' => ['id' => '01JDEVCE000000000000000000', 'name' => 'Test'], 'events' => $events]);
}

return [
    'Výsledky LD: pořadí, ztráty, podkategorie (vnořené), stav nedojetých' => function () {
        T::fresh();
        [$r, $ev, $e] = vy_setup();
        $t0 = (int)floor(microtime(true) * 1000) - 3600000;
        vy_push($r['id'], $ev['L'], [['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $t0]]);
        foreach (['1' => 1800, '2' => 1700, '3' => 1900, '4' => 2000] as $no => $sec) vy_push($r['id'], $ev['L'], [['type' => 'finish', 'data' => ['no' => (string)$no], 'at_raw' => $t0 + $sec * 1000]]);
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]);
        $res = Results::forRace($race);
        $L = array_values(array_filter($res['events'], fn($x) => $x['code'] === 'L'))[0];
        $men = array_values(array_filter($L['groups'], fn($g) => str_contains($g['name'], 'Muži')))[0];
        T::eq([$e['Bohuš'], $e['Adam'], $e['Cyril'], $e['David'], $e['Emil']], array_column($men['rows'], 'id'));
        T::eq('+1:40', $men['rows'][1]['gap']);
        T::eq('RUN', $men['rows'][4]['status'], 'Emil je na trati');
        T::ok(!$men['complete']);
        $subs = array_column($men['subs'], 'rows', 'sub');
        // Master 40+ vnořeně: Adam 45, Cyril 52, David 44, Emil 61 → 4 (min 3)
        T::eq([$e['Adam'], $e['Cyril'], $e['David'], $e['Emil']], array_column($subs['Master 40+'], 'id'));
        T::eq([1, 2, 3, null], array_column($subs['Master 40+'], 'rank'));
        T::ok(!isset($subs['Senior 50+']), 'jen 2 senioři < 3');
        // bez vnoření a s minimem 1
        Kernel::call('resultsCfgSave', ['race_id' => $r['id'], 'sub_min' => 1, 'sub_nested' => false, 'overall' => ['on' => true, 'discs' => ['S', 'L'], 'points' => '', 'weights' => ['S' => 1, 'T' => 2, 'L' => 3]]]);
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]);
        $men = array_values(array_filter(array_values(array_filter(Results::forRace($race)['events'], fn($x) => $x['code'] === 'L'))[0]['groups'], fn($g) => str_contains($g['name'], 'Muži')))[0];
        $subs = array_column($men['subs'], 'rows', 'sub');
        T::eq([$e['Adam'], $e['David']], array_column($subs['Master 40+'], 'id'));
        T::eq([$e['Cyril']], array_column($subs['Senior 50+'], 'id'));
        T::err('VALIDATION', fn() => Kernel::call('resultsCfgSave', ['race_id' => $r['id'], 'sub_min' => 3, 'sub_nested' => true, 'overall' => ['on' => true, 'discs' => ['S', 'L'], 'points' => 'abc', 'weights' => ['S' => 1, 'T' => 2, 'L' => 3]]]));
        T::eq(1, Kernel::call('resultsCfg', ['race_id' => $r['id']])['sub_min']);
    },
    'Body za umístění a celkové pořadí' => function () {
        T::eq(1, Results::points(1, []));
        T::eq(4, Results::points(4, []));
        T::eq(0, Results::points(1, [0, 2, 3, 4]));
        T::eq(4, Results::points(4, [0, 2, 3, 4]));
        T::eq(6, Results::points(6, [0, 2, 3, 4]));
    },
    'Veřejný web: příprava není veřejná, bez souhlasu jen číslo, nikdy ročník ani kontakty' => function () {
        T::fresh();
        [$prep] = vy_setup('prep');
        T::err('NOT_FOUND', fn() => Kernel::call('publicRace', ['slug' => $prep['slug']]));
        [$r, $ev, $e] = vy_setup('live');
        $slugs = array_column(Kernel::call('publicRaces', []), 'slug');
        T::ok(in_array($r['slug'], $slugs, true) && !in_array($prep['slug'], $slugs, true));
        $t0 = (int)floor(microtime(true) * 1000) - 3600000;
        vy_push($r['id'], $ev['L'], [['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $t0]]);
        foreach ([1, 2, 3, 4, 5] as $no) vy_push($r['id'], $ev['L'], [['type' => 'finish', 'data' => ['no' => (string)$no], 'at_raw' => $t0 + (1000 + $no * 60) * 1000]]);
        vy_push($r['id'], $ev['L'], [['type' => 'close', 'at_raw' => $t0 + 2000000]]);
        $_COOKIE = []; \Sup\Core\Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = '';   // nepřihlášený návštěvník
        $d = Kernel::call('publicRace', ['slug' => $r['slug']]);
        $json = json_encode($d, JSON_UNESCAPED_UNICODE);
        foreach (['@x.cz', '777123456', 'birth_year', 'member_no', 'phone', 'email', 'note', (string)((int)date('Y') - 45)] as $bad) T::ok(!str_contains($json, $bad), "veřejně: $bad");
        $p = (array)$d['people'];
        T::eq('Tajný Adam', $p[$e['Adam']]['name']);
        T::eq(null, $p[$e['Bohuš']]['name']);
        T::eq(2, $p[$e['Bohuš']]['bib']);
        T::eq(null, $p[$e['Bohuš']]['sub']);
        // podkategorie: Emil (61, bez souhlasu) v seznamu Master 40+ chybí, Adam/Cyril/David ano
        $L = array_values(array_filter($d['results']['events'], fn($x) => $x['code'] === 'L'))[0];
        $men = array_values(array_filter($L['groups'], fn($g) => str_contains($g['name'], 'Muži')))[0];
        T::ok($men['complete']);
        $m40 = array_column($men['subs'], 'rows', 'sub')['Master 40+'];
        T::eq([$e['Adam'], $e['Cyril'], $e['David']], array_column($m40, 'id'));
        T::eq(1, count($d['ld']));
        T::eq('done', $d['ld'][0]['rows'][0]['state']);
        T::ok(Kernel::call('publicPoll', ['slug' => $r['slug'], 'rev' => -1])['changed']);
        T::ok(!Kernel::call('publicPoll', ['slug' => $r['slug'], 'rev' => $d['rev']])['changed']);
        T::err('AUTH', fn() => Kernel::call('resultsExport', ['race_id' => $r['id'], 'format' => 'csv']));
    },
    'Export výsledků: Excel a CSV s ročníkem, bez kontaktů' => function () {
        T::fresh();
        [$r, $ev, $e] = vy_setup();
        $x = Kernel::call('resultsExport', ['race_id' => $r['id'], 'format' => 'xlsx']);
        $f = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($f, base64_decode($x['data']));
        $z = new ZipArchive();
        T::eq(true, $z->open($f));
        T::ok($z->locateName('xl/workbook.xml') !== false && $z->locateName('xl/worksheets/sheet1.xml') !== false);
        $all = '';
        for ($i = 0; $i < $z->numFiles; $i++) $all .= $z->getFromIndex($i);
        $z->close(); unlink($f);
        T::ok(str_contains($all, 'Tajný') && str_contains($all, '>' . ((int)date('Y') - 45) . '<'), 'jméno a ročník');
        T::ok(!str_contains($all, '@x.cz') && !str_contains($all, '777123456'), 'bez kontaktů');
        $csv = base64_decode(Kernel::call('resultsExport', ['race_id' => $r['id'], 'format' => 'csv'])['data']);
        T::ok(str_starts_with($csv, "\xEF\xBB\xBF") && str_contains($csv, 'Tajný;') && !str_contains($csv, '@x.cz'));
        T::ok((int)Db::val("SELECT COUNT(*) FROM audit WHERE action = 'results.export'") === 2);
    },
    'Export 2.9.3: list Komplet (formát importu) a Kluby, zpětný import do závodu mimo aplikaci' => function () {
        T::fresh();
        [$r, $ev, $e] = vy_setup();
        $t0 = (int)floor(microtime(true) * 1000) - 3600000;
        vy_push($r['id'], $ev['L'], [['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $t0]]);
        foreach (['1' => 1800, '2' => 1700, '6' => 2100] as $no => $sec) vy_push($r['id'], $ev['L'], [['type' => 'finish', 'data' => ['no' => (string)$no], 'at_raw' => $t0 + $sec * 1000]]);
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]);
        $sh = \Sup\Api\ResultsApi::sheets($race);
        T::ok(isset($sh['Komplet'], $sh['Kluby']), 'listy Komplet a Kluby');
        T::eq(\Sup\Fed\ExtImport::TEMPLATE_HEAD, $sh['Komplet'][0]);
        $k = array_slice($sh['Komplet'], 1);
        T::eq(3, count($k), 'jen dojetí (na trati se nevypisují)');
        $by = array_column($k, null, 4);
        T::eq(['Long distance', 'Open', 'Muž', 1, 'Bohuš', 'Tajný'], array_slice($by['Bohuš'], 0, 6));
        T::eq('28:20', $by['Bohuš'][10]);
        T::eq(['Žena', 1], [$by['Eva'][2], $by['Eva'][3]]);
        T::eq(2, $by['Adam'][3]);
        // zpětný import: soubor s více listy – import si vybere Komplet
        $bin = \Sup\Ops\Xlsx::build($sh);
        $rows = \Sup\Ops\Sheet::read($bin);
        T::eq('Disciplína', $rows[0][0]);
        $ext = Kernel::call('extSave', ['name' => 'Mimo aplikaci', 'date_from' => date('Y-m-d'), 'status' => 'done', 'discs' => ['L'], 'series' => []]);
        $imp = Kernel::call('extImport', ['race_id' => $ext['id'], 'file' => ['name' => 'v.xlsx', 'data' => base64_encode($bin)]]);
        T::eq(3, $imp['count']);
        // pohled pro tisk: souhlas, para skupiny, dokončenost medailistů
        $v = Kernel::call('resultsView', ['race_id' => $r['id']]);
        $pp = (array)$v['people'];
        T::eq(false, $pp[$e['Bohuš']]['pub']);
        T::eq(true, $pp[$e['Adam']]['pub']);
        T::ok($v['org'] !== '');
        $cm = array_column($v['medals'], 'complete', 'group');
        T::ok($cm['Open – Ženy'] === true && $cm['Open – Muži'] === false, 'konečné ženy, průběžní muži');
    },
    'Veřejná data skutečné databáze (SUP_V1_DB, jen lokálně)' => function () {
        $real = getenv('SUP_V1_DB');
        if (!$real || !is_file($real)) { T::ok(true); return; }
        T::fresh();
        copy($real, \Sup\Domain\ImportV1::path());
        Kernel::call('importRun', []);
        foreach (Db::all("SELECT * FROM races WHERE external = 0 AND status <> 'prep'") as $race) {
            $d = PublicApi::data($race);
            $sum = [];
            foreach ($d['results']['events'] as $ev) $sum[] = $ev['code'] . ':' . count($ev['groups']) . 'sk/' . array_sum(array_map(fn($g) => count($g['rows']), $ev['groups']));
            echo "      {$race['name']}: " . strlen(json_encode($d)) . " B, " . implode(' ', $sum) . ($d['results']['overall'] ? ', celkově ' . count($d['results']['overall']['groups']) . ' sk.' : '') . "\n";
            T::ok(!str_contains(json_encode($d), '"birth_year"'));
            Sup\Ops\Xlsx::build(\Sup\Api\ResultsApi::sheets($race));
        }
    },
];
