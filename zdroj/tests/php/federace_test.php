<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Core\Ulid;
use Sup\Fed\FieldQuality;
use Sup\Fed\PointSystems;
use Sup\Fed\Series;
use Sup\Ops\Xlsx;

/** Závod mimo aplikaci s výsledky (vložená tabulka). */
function fd_ext(string $name, string $date, array $rows, ?string $sid = null, int $open = 2000, bool $rank = true): string
{
    $id = Kernel::call('extSave', ['name' => $name, 'date_from' => $date, 'status' => 'done', 'discs' => ['L'], 'series' => $sid ? [['series_id' => $sid, 'open' => $open, 'sport' => 500]] : []])['id'];
    $tsv = "Disciplína\tKategorie\tPohlaví\tPořadí\tJméno\tPříjmení\tRok narození\tKlub\n";
    foreach ($rows as $r) $tsv .= implode("\t", $r) . "\n";
    Kernel::call('extImport', ['race_id' => $id, 'text' => $tsv]);
    if ($rank) Kernel::call('rankingRaces', ['items' => [['id' => $id, 'on' => true]]]);
    return $id;
}

return [
    'Bodovací systémy: tabulka ČFSAS (i poměrem), poměrná řada, konec řady, rozbor vložené řady' => function () {
        T::fresh();
        $def = PointSystems::defaultId();
        T::ok($def !== '', 'vestavěná tabulka se založí sama');
        T::eq(2000, PointSystems::pts($def, 1, 2000));
        T::eq(1720, PointSystems::pts($def, 2, 2000));
        T::eq(150, PointSystems::pts($def, 1, 150), 'hodnota mimo tabulku poměrem z řádku 1000');
        T::eq(0, PointSystems::pts($def, 999, 1000));
        $p = PointSystems::parse([['Místo', 'Body'], ['1', '100'], ['2', '80'], ['3', '60']]);
        T::eq([100, 80, 60], $p['row']);
        T::eq([], $p['errors']);
        T::ok((bool)PointSystems::parse([['100, 120']])['errors'], 'horší místo s víc body');
        $id = Kernel::call('pointSystemSave', ['name' => 'Procenta', 'tail' => 'last', 'row' => [100, 80, 60]])['id'];
        T::eq(1600, PointSystems::pts($id, 2, 2000));
        T::eq(1200, PointSystems::pts($id, 9, 2000), 'za koncem body posledního místa');
        Kernel::call('pointSystemDefault', ['id' => $id]);
        T::eq($id, PointSystems::defaultId());
        T::err('VALIDATION', fn() => Kernel::call('pointSystemDelete', ['id' => $id]));
        Kernel::call('pointSystemDelete', ['id' => $def]);
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM point_systems'));
    },
    'Kvalita startovního pole: vzorec se strmostí a stropem' => function () {
        T::eq(1000, FieldQuality::formula(0, 0, [1000, 2000, 3000]));
        T::eq(2000, FieldQuality::formula(50, 100, [1000, 2000, 3000]));
        T::eq(1500, FieldQuality::formula(50, 100, [1000, 2000, 3000], 2.0));
        T::eq(3000, FieldQuality::formula(300, 100, [1000, 2000, 3000]));
        T::err('VALIDATION', fn() => FieldQuality::validate(['top' => 5, 'exp' => 5, 'open' => [1000, 2000, 3000], 'kids' => [1000, 2000, 3000], 'sport' => [250, 500, 750]]));
    },
    'Seriál: body ze závodů mimo aplikaci i v aplikaci, min. startujících, nejlepší výsledky, podkategorie, shoda, finále, spojení osob' => function () {
        T::fresh();
        $y = (int)date('Y');
        $sid = Kernel::call('seriesSave', ['name' => 'Testovací pohár', 'year' => $y, 'status' => 'active', 'main' => true,
            'rules' => ['disc' => 1, 'all' => 2, 'min' => 2, 'para' => false, 'open' => 2000, 'sport' => 500]])['id'];
        $A = fd_ext('Jarní', "$y-03-01", [['L', 'Open', 'M', 1, 'Adam', 'Prvni', 1980, 'Klub A'], ['L', 'Open', 'M', 2, 'Bedřich', 'Druhy', 1990, ''], ['L', 'Open', 'F', 1, 'Eva', 'Sama', 1995, '']], $sid);
        $B = fd_ext('Letní', "$y-04-01", [['L', 'Open', 'M', 1, 'Bedřich', 'Druhy', 1990, ''], ['L', 'Open', 'M', 2, 'Adam', 'Prvni', 1980, ''], ['L', 'Open', 'M', 3, 'Cyril', 'Treti', 2000, '']], $sid, 1000);
        Kernel::call('seriesRace', ['series_id' => $sid, 'race_id' => $B, 'final' => true]);
        $d = Kernel::call('seriesGet', ['id' => $sid]);
        // Eva sama → málo startujících (min 2), ženy nebodují
        T::ok(!array_filter($d['tables'], fn($t) => $t['cls'] === 'Ženy'));
        $men = array_values(array_filter($d['tables'], fn($t) => $t['pool'] === 'SUP' && $t['disc'] === '' && $t['cls'] === 'Muži'))[0];
        // Adam 2000 + 860 = 2860, Bedřich 1720 + 1000 = 2720, Cyril 750
        T::eq(['Prvni Adam', 'Druhy Bedřich', 'Treti Cyril'], array_column($men['rows'], 'name'));
        T::eq([2860, 2720, 750], array_column($men['rows'], 'sum'));
        $master = array_values(array_filter($d['tables'], fn($t) => $t['cls'] === 'Master – muži'))[0];
        T::eq(['Prvni Adam'], array_column($master['rows'], 'name'), 'věk v roce seriálu ≥ 40');
        $disc = array_values(array_filter($d['tables'], fn($t) => $t['disc'] === 'L' && $t['cls'] === 'Muži'))[0];
        T::eq([2000, 1720, 750], array_column($disc['rows'], 'sum'), 'v disciplíně jen 1 nejlepší');
        // shoda bodů: rozhoduje finále (Bedřich vyhrál finále)
        Kernel::call('seriesRace', ['series_id' => $sid, 'race_id' => $A, 'open' => 1000]);
        $men = array_values(array_filter(Kernel::call('seriesGet', ['id' => $sid])['tables'], fn($t) => $t['disc'] === '' && $t['cls'] === 'Muži'))[0];
        T::eq([1860, 1860], [$men['rows'][0]['sum'], $men['rows'][1]['sum']]);
        T::eq('Druhy Bedřich', $men['rows'][0]['name']);
        T::eq([1, 2], [$men['rows'][0]['rank'], $men['rows'][1]['rank']]);
        // spojení dvou záznamů téhož závodníka
        $p1 = Db::val("SELECT id FROM persons WHERE last_name = 'Treti'");
        $p2 = Ulid::new();
        Db::insert('persons', ['id' => $p2, 'first_name' => 'Cyril', 'last_name' => 'Třetí', 'gender' => 'M', 'birth_year' => 2001, 'nation' => 'CZE', 'created_at' => time(), 'updated_at' => time()]);
        Db::exec("UPDATE ext_results SET person_id = ? WHERE last_name = 'Treti'", [$p2]);
        Kernel::call('seriesRecalc', ['id' => $sid]);
        T::eq(true, Kernel::call('seriesLink', ['a' => $p1, 'b' => $p2])['merged']);
        T::ok(!Db::val('SELECT 1 FROM persons WHERE id = ?', [$p2]));
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM ext_results WHERE person_id = ?', [$p2]));
        // export
        $x = Kernel::call('seriesExport', ['id' => $sid, 'format' => 'csv']);
        T::ok(str_contains(base64_decode($x['data']), 'Prvni Adam'));
    },
    'Para seriál: boduje jen ParaSup z para závodů' => function () {
        T::fresh();
        $y = (int)date('Y');
        $sid = Kernel::call('seriesSave', ['name' => 'Para pohár', 'year' => $y, 'status' => 'active', 'main' => false,
            'rules' => ['disc' => 4, 'all' => 8, 'min' => 1, 'para' => true, 'open' => 1000, 'sport' => 250]])['id'];
        fd_ext('Para mimo', "$y-05-01", [['L', 'ParaSup', 'M', 1, 'Pavel', 'Para', 1970, ''], ['L', 'Open', 'M', 1, 'Otto', 'Open', 1970, '']], $sid, 1000, false);
        $t = Kernel::call('seriesGet', ['id' => $sid])['tables'];
        T::eq(['Para Pavel'], array_column($t[0]['rows'], 'name'));
        T::eq(500, $t[0]['rows'][0]['sum'], 'ParaSup boduje hodnotou Sport');
    },
    'Ranking: období, N nejlepších, hodnota podle seriálu / vlastní, počáteční ranking, k datu, stát, nasazení přihlášky' => function () {
        T::fresh();
        $y = date('Y');
        $sid = Kernel::call('seriesSave', ['name' => 'Pohár R', 'year' => (int)$y, 'status' => 'active', 'main' => true,
            'rules' => ['disc' => 4, 'all' => 8, 'min' => 1, 'para' => false, 'open' => 2000, 'sport' => 500]])['id'];
        $d1 = date('Y-m-d', strtotime('-20 days')); $d2 = date('Y-m-d', strtotime('-10 days')); $old = date('Y-m-d', strtotime('-400 days'));
        fd_ext('Starý', $old, [['L', 'Open', 'M', 1, 'Adam', 'Prvni', 1980, '']], $sid);
        fd_ext('R1', $d1, [['L', 'Open', 'M', 1, 'Adam', 'Prvni', 1980, ''], ['L', 'Open', 'M', 2, 'Bob', 'Druhy', 1985, '']], $sid);
        $r2 = fd_ext('R2', $d2, [['L', 'Open', 'M', 1, 'Bob', 'Druhy', 1985, ''], ['L', 'Open', 'M', 2, 'Adam', 'Prvni', 1980, '']]);
        Db::exec("UPDATE persons SET rank_open = 3 WHERE last_name = 'Novak'");
        Db::insert('persons', ['id' => Ulid::new(), 'first_name' => 'Karel', 'last_name' => 'Novak', 'gender' => 'M', 'birth_year' => 1970, 'nation' => 'SVK', 'rank_open' => 3, 'created_at' => time(), 'updated_at' => time()]);
        $s = Kernel::call('rankingState', []);
        $men = array_values(array_filter($s['tables'], fn($t) => $t['name'] === 'Muži'))[0]['rows'];
        // R1 hodnota ze seriálu 2000; R2 bez seriálu = výchozí 1000 → Adam 2000 + 860, Bob 1720 + 1000; Starý mimo období
        T::eq(['Prvni Adam', 'Druhy Bob', 'Novak Karel'], array_column($men, 'name'));
        T::eq([2860, 2720, 0], array_column($men, 'pts'));
        T::eq(5, $men[2]['rank'], 'počáteční ranking: 2 s body + 3');
        // vlastní hodnota závodu
        Kernel::call('rankingRaces', ['items' => [['id' => $r2, 'on' => true, 'open' => 3000]]]);
        $men = array_values(array_filter(Kernel::call('rankingState', [])['tables'], fn($t) => $t['name'] === 'Muži'))[0]['rows'];
        T::eq('Druhy Bob', $men[0]['name']);
        T::eq(3000 + 1720, $men[0]['pts']);
        // jen 1 nejlepší
        Kernel::call('rankingSettings', ['weeks' => 52, 'best' => 1]);
        $men = array_values(array_filter(Kernel::call('rankingState', [])['tables'], fn($t) => $t['name'] === 'Muži'))[0]['rows'];
        T::eq([3000, 2580], [$men[0]['pts'], $men[1]['pts']]);
        // k datu před R2
        $men = array_values(array_filter(Kernel::call('rankingState', ['date' => date('Y-m-d', strtotime('-15 days'))])['tables'], fn($t) => $t['name'] === 'Muži'))[0]['rows'];
        T::eq('Prvni Adam', $men[0]['name']);
        // stát
        $sk = Kernel::call('rankingState', ['nat' => 'SVK']);
        T::eq(['Novak Karel'], array_column(array_values(array_filter($sk['tables'], fn($t) => $t['name'] === 'Muži'))[0]['rows'], 'name'));
        // nasazení přihlášky budoucího závodu z rankingu (ruční má přednost)
        $race = Kernel::call('raceCreate', ['name' => 'Budoucí', 'date_from' => date('Y-m-d', strtotime('+30 days')), 'status' => 'reg', 'events' => ['S']]);
        $cat = array_column($race['categories'], 'id', 'name')['Open – Muži'];
        $pa = Db::val("SELECT id FROM persons WHERE last_name = 'Prvni'"); $pb = Db::val("SELECT id FROM persons WHERE last_name = 'Druhy'");
        $base = ['race_id' => $race['id'], 'category_id' => $cat, 'events' => ['S']];
        $ea = Kernel::call('entrySave', $base + ['person_id' => $pa, 'person' => ['first_name' => 'Adam', 'last_name' => 'Prvni', 'gender' => 'M', 'birth_year' => 1980]]);
        $eb = Kernel::call('entrySave', $base + ['person_id' => $pb, 'person' => ['first_name' => 'Bob', 'last_name' => 'Druhy', 'gender' => 'M', 'birth_year' => 1985]]);
        T::eq([2, 1], [(int)Db::val('SELECT seed FROM entries WHERE id = ?', [$ea['id']]), (int)Db::val('SELECT seed FROM entries WHERE id = ?', [$eb['id']])]);
        Kernel::call('entrySave', $base + ['id' => $ea['id'], 'seed' => 1, 'person' => ['first_name' => 'Adam', 'last_name' => 'Prvni', 'gender' => 'M', 'birth_year' => 1980]]);
        T::eq(['manual', 1], array_values(Db::one('SELECT seed_src, seed FROM entries WHERE id = ?', [$ea['id']])));
        T::eq(2, (int)Db::val('SELECT seed FROM entries WHERE id = ?', [$eb['id']]), 'ruční číslo se přeskočí');
        // export
        T::ok(strlen(base64_decode(Kernel::call('rankingExport', [])['data'])) > 1000);
    },
    'Body podle kvality startovního pole: odhad u nadcházejícího závodu (veřejně, přehled, kalendář, rozpis)' => function () {
        T::fresh();
        $y = (int)date('Y');
        $sid = Kernel::call('seriesSave', ['name' => 'Pohár Q', 'year' => $y, 'status' => 'active', 'main' => true,
            'rules' => ['disc' => 4, 'all' => 8, 'min' => 1, 'para' => false, 'open' => 2000, 'sport' => 500]])['id'];
        fd_ext('Q1', date('Y-m-d', strtotime('-20 days')), [['L', 'Open', 'M', 1, 'Adam', 'Prvni', 1980, ''], ['L', 'Open', 'M', 2, 'Bob', 'Druhy', 1985, '']], $sid);
        $race = Kernel::call('raceCreate', ['name' => 'Budoucí Q', 'date_from' => date('Y-m-d', strtotime('+30 days')), 'status' => 'reg', 'events' => ['L']]);
        $cat = array_column($race['categories'], 'id', 'name');
        $pid = Db::val("SELECT id FROM persons WHERE last_name = 'Prvni'");
        Kernel::call('entrySave', ['race_id' => $race['id'], 'person_id' => $pid, 'person' => ['first_name' => 'Adam', 'last_name' => 'Prvni', 'gender' => 'M', 'birth_year' => 1980],
            'category_id' => $cat['Open – Muži'], 'events' => ['L']]);
        Kernel::call('seriesRace', ['series_id' => $sid, 'race_id' => $race['id'], 'value_mode' => 'field']);
        \Sup\Fed\Ranking::reset();
        $pub = Kernel::call('publicRace', ['slug' => $race['slug']]);   // čerstvý výpočet rankingu (dřív chyba: mapa spojení jako objekt)
        T::eq(1, count($pub['cups_fq']));
        T::eq(true, $pub['cups_fq'][0]['est'], 'do dne závodu odhad');
        $men = array_values(array_filter($pub['cups_fq'][0]['tables'], fn($x) => $x['table'] === 'Muži'))[0];
        T::eq(1, $men['n']);
        T::ok($men['v'] > 0);
        $ov = Kernel::call('raceOverview', ['race_id' => $race['id']]);
        T::eq([true, $men['v']], [$ov['series'][0]['fq'], array_values(array_filter($ov['series'][0]['fqt'], fn($x) => $x['table'] === 'Muži'))[0]['v']]);
        $cal = array_values(array_filter(Kernel::call('publicCalendar', [])['races'], fn($r) => $r['id'] === $race['id']))[0];
        T::ok($cal['cups'][0]['fq'] && count($cal['cups'][0]['fqt']) === 1);
        $sg = array_values(array_filter(Kernel::call('seriesGet', ['id' => $sid])['races'], fn($r) => $r['id'] === $race['id']))[0];
        T::eq(['Prvni Adam'], array_column($sg['fq']['tables']['Muži']['top'] ?? array_values($sg['fq']['tables'])[0]['top'], 'name'));
        // závod mimo aplikaci: způsob bodů se uloží
        $ext = Kernel::call('extSave', ['name' => 'Cizí Q', 'date_from' => date('Y-m-d', strtotime('+40 days')), 'series' => [['series_id' => $sid, 'value_mode' => 'field']]])['id'];
        T::eq('field', Db::val('SELECT value_mode FROM series_races WHERE race_id = ?', [$ext]));
    },
    'Import výsledků: xlsx, pořadí z času, chyby, napojení na osobu, opakovaný import nahradí jen disciplínu' => function () {
        T::fresh();
        $id = Kernel::call('extSave', ['name' => 'Cizí', 'date_from' => date('Y-m-d'), 'country' => 'at', 'discs' => ['S', 'L']])['id'];
        T::eq('AUT', Db::val('SELECT country FROM races WHERE id = ?', [$id]));
        $bin = Xlsx::build(['List' => [['Name', 'Category', 'Time', 'Year', 'Country'], ['Novák, Petr', 'Men Open', '1:02:15', '1990', 'Czechia'], ['Anna Malá', 'Women Open', '1:10:00', 1992, 'SK'],
            ['Jan Rychlý', 'Men Open', '58:00', 1988, 'CZE'], ['Bez Kategorie', 'Xyz', '1:00:00', '', '']]]);
        $file = ['name' => 'v.xlsx', 'data' => base64_encode($bin)];
        $p = Kernel::call('extPreview', ['race_id' => $id, 'file' => $file, 'disc' => 'L']);
        T::eq(['ok' => 3, 'err' => 1], array_intersect_key($p['sum'], ['ok' => 1, 'err' => 1]));
        $by = array_column($p['rows'], null, 'name');
        T::eq(2, $by['Petr Novák']['place'], 'pořadí v kategorii z času');
        T::eq(1, $by['Jan Rychlý']['place']);
        T::eq('CZE', $by['Petr Novák']['nat']);
        T::eq('SVK', $by['Anna Malá']['nat']);
        $r = Kernel::call('extImport', ['race_id' => $id, 'file' => $file, 'disc' => 'L']);
        T::eq([3, 1, 3], [$r['count'], $r['skipped'], $r['persons']]);
        // opakovaný import stejného souboru: stejné osoby, žádné nové
        $r = Kernel::call('extImport', ['race_id' => $id, 'file' => $file, 'disc' => 'L']);
        T::eq(0, $r['persons']);
        Kernel::call('extImport', ['race_id' => $id, 'text' => "Disciplína\tPohlaví\tPořadí\tJméno\tPříjmení\nSprint\tM\t1\tJan\tRychlý"]);
        T::eq(['L' => 3, 'S' => 1], array_column(Db::all('SELECT disc, COUNT(*) n FROM ext_results WHERE race_id = ? GROUP BY disc', [$id]), 'n', 'disc'));
        Kernel::call('extDelete', ['race_id' => $id, 'disc' => 'S']);
        T::eq(3, (int)Db::val('SELECT COUNT(*) FROM ext_results WHERE race_id = ?', [$id]));
        $x = Kernel::call('extExport', ['race_id' => $id, 'format' => 'xlsx']);
        $rows = \Sup\Ops\Sheet::read(base64_decode($x['data']));
        T::eq('Disciplína', $rows[0][0]);
        T::err('VALIDATION', fn() => Kernel::call('extRaceDelete', ['race_id' => $id, 'confirm' => 'jiný']));
        Kernel::call('extRaceDelete', ['race_id' => $id, 'confirm' => 'Cizí']);
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM ext_results'));
    },
    'Veřejně: kalendář bez skrytých, seriál a ranking bez ročníků a čísel, bez souhlasu jen „jméno nezveřejněno“' => function () {
        T::fresh();
        $y = (int)date('Y');
        $sid = Kernel::call('seriesSave', ['name' => 'Veřejný pohár', 'year' => $y, 'status' => 'active', 'main' => true,
            'rules' => ['disc' => 4, 'all' => 8, 'min' => 1, 'para' => false, 'open' => 2000, 'sport' => 500]])['id'];
        // závod v aplikaci: long distance, dva závodníci, jeden bez souhlasu
        $race = Kernel::call('raceCreate', ['name' => 'Domácí', 'date_from' => date('Y-m-d', strtotime('-3 days')), 'status' => 'done', 'events' => ['L']]);
        $cat = array_column($race['categories'], 'id', 'name')['Open – Muži'];
        $ev = array_column($race['events'], 'id', 'code')['L'];
        foreach ([['Veřejný', 1, true], ['Tajný', 2, false]] as [$n, $bib, $pub])
            Kernel::call('entrySave', ['race_id' => $race['id'], 'category_id' => $cat, 'events' => ['L'], 'bib' => $bib, 'consent_publish' => $pub,
                'person' => ['first_name' => $n, 'last_name' => 'Závodník', 'gender' => 'M', 'birth_year' => 1977, 'member_no' => '9' . $bib . '77', 'email' => "x$bib@example.cz"]]);
        $t0 = (int)floor(microtime(true) * 1000) - 3600000;
        $push = fn(array $l) => Kernel::call('timingPush', ['race_id' => $race['id'], 'device' => ['id' => '01JDEVFED00000000000000000', 'name' => 'T'],
            'events' => array_map(fn($x) => $x + ['id' => Ulid::new(), 'event_id' => $ev, 'offset' => 0, 'data' => []], $l)]);
        $push([['type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $t0]]);
        $push([['type' => 'finish', 'data' => ['no' => '2'], 'at_raw' => $t0 + 1000000], ['type' => 'finish', 'data' => ['no' => '1'], 'at_raw' => $t0 + 1100000]]);
        Kernel::call('seriesRace', ['series_id' => $sid, 'race_id' => $race['id']]);
        Kernel::call('rankingRaces', ['items' => [['id' => $race['id'], 'on' => true]]]);
        $hid = Kernel::call('extSave', ['name' => 'Skrytý', 'date_from' => date('Y-m-d'), 'hidden' => true])['id'];
        // nepřihlášený návštěvník
        $_COOKIE = []; \Sup\Core\Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
        $cal = Kernel::call('publicCalendar', []);
        T::eq(['Domácí'], array_column($cal['races'], 'name'));
        T::eq('VP', $cal['races'][0]['cups'][0]['short']);
        $s = Kernel::call('publicSeries', []);
        $men = array_values(array_filter($s['cup']['tables'], fn($t) => $t['disc'] === '' && $t['cls'] === 'Muži'))[0]['rows'];
        T::eq([null, 'Závodník Veřejný'], array_column($men, 'name'), 'Tajný vyhrál, ale jméno se nezveřejní');
        $json = json_encode([$s, Kernel::call('publicRanking', [])], JSON_UNESCAPED_UNICODE);
        foreach (array_merge($men, ...array_column(Kernel::call('publicRanking', [])['tables'], 'rows')) as $row) T::ok(!array_intersect_key($row, ['year' => 1, 'member' => 1, 'p' => 1]), 'veřejný řádek bez ročníku a čísla');
        foreach (['1977', '9177', '9277', 'example.cz', 'Tajný'] as $bad) T::ok(!str_contains($json, $bad), "veřejně: $bad");
        T::err('NOT_FOUND', fn() => Kernel::call('publicExt', ['slug' => Db::val('SELECT slug FROM races WHERE id = ?', [$hid])]));
        T::err('AUTH', fn() => Kernel::call('seriesList', []));
    },
    'Federace skutečné databáze: body seriálů jako v 0.21 (SUP_V1_DB, jen lokálně)' => function () {
        $real = getenv('SUP_V1_DB');
        if (!$real || !is_file($real)) { T::ok(true); return; }
        T::fresh();
        copy($real, \Sup\Domain\ImportV1::path());
        Kernel::call('importRun', []);
        $v1 = new PDO('sqlite:' . $real);
        $want = [];
        foreach ($v1->query('SELECT s.name, s.year, COUNT(r.id) n, COALESCE(SUM(r.pts), 0) p FROM series s LEFT JOIN series_results r ON r.series_id = s.id GROUP BY s.id') as $r) $want[$r['name'] . ' ' . $r['year']] = [(int)$r['n'], (int)$r['p']];
        foreach (Db::all('SELECT id, name, year FROM series') as $s) {
            Series::recalc($s['id']);
            $got = Db::one('SELECT COUNT(*) n, COALESCE(SUM(pts), 0) p FROM series_results WHERE series_id = ?', [$s['id']]);
            $k = $s['name'] . ' ' . $s['year'];
            echo "      $k: v2 {$got['n']} / {$got['p']} b., 0.21 {$want[$k][0]} / {$want[$k][1]} b.\n";
            if (!str_contains($k, 'Parapaddle')) T::eq($want[$k], [(int)$got['n'], (int)$got['p']], $k);
        }
        $R = \Sup\Fed\Ranking::compute();
        echo '      ranking: ' . count($R['races']) . ' závodů, ' . implode(', ', array_map(fn($t, $rows) => "$t " . count($rows), array_keys($R['tables']), $R['tables'])) . "\n";
    },
];
