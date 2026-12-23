<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;

function zt_race(array $over = []): array
{
    return Kernel::call('raceCreate', $over + ['name' => 'Jarní sprint', 'date_from' => '2027-05-01', 'status' => 'reg', 'events' => ['S', 'L', 'PT']]);
}
function zt_cat(array $race, string $name): string
{
    foreach ($race['categories'] as $c) if ($c['name'] === $name) return $c['id'];
    throw new RuntimeException("kategorie $name");
}
function zt_entry(array $race, array $person, array $over = []): array
{
    return Kernel::call('entrySave', $over + ['race_id' => $race['id'], 'person' => $person + ['gender' => 'M'], 'category_id' => zt_cat($race, 'Open – Muži'), 'events' => ['S']]);
}

return [
    'Nový závod: slug, disciplíny, kategorie a sady čísel podle šablony' => function () {
        T::fresh();
        $r = zt_race();
        T::eq('jarni-sprint-2027', $r['slug']);
        T::eq(['S', 'L', 'PT'], array_column($r['events'], 'code'));
        T::eq(10, count($r['categories']));
        T::eq(6, count($r['groups']));
        T::eq('jarni-sprint-2027-2', zt_race()['slug'], 'druhý se stejným názvem');
        // odebrání disciplíny bez přihlášek ji smaže
        $u = Kernel::call('raceUpdate', ['race_id' => $r['id'], 'name' => 'Jarní sprint', 'date_from' => '2027-05-01', 'status' => 'reg', 'events' => ['S', 'L']]);
        T::eq(['S', 'L'], array_column($u['events'], 'code'));
    },
    'Přihláška: osoba, klub podle názvu, disciplíny, duplicita čísla v sadě' => function () {
        T::fresh();
        $r = zt_race();
        $e = zt_entry($r, ['first_name' => 'Adam', 'last_name' => 'Adámek', 'birth_year' => 1990, 'club' => 'JBC SUP Club', 'email' => 'adam@example.cz'], ['bib' => 7, 'events' => ['S', 'L']]);
        T::eq(['S', 'L'], $e['events']);
        T::eq('JBC SUP Club', $e['person']['club']);
        T::eq('adam@example.cz', $e['person']['email']);
        // stejné číslo ve stejné sadě (Open – Muži) nejde, v jiné sadě (Open – Ženy) ano
        $err = T::err('VALIDATION', fn() => zt_entry($r, ['first_name' => 'Bohuš', 'last_name' => 'Bárta'], ['bib' => 7]));
        T::ok(str_contains($err->fields['bib'] ?? '', 'Adámek'));
        zt_entry($r, ['first_name' => 'Eva', 'last_name' => 'Erbenová', 'gender' => 'F'], ['bib' => 7, 'category_id' => zt_cat($r, 'Open – Ženy')]);
        // stejná osoba (jméno + ročník) podruhé = duplicita v závodě
        T::err('VALIDATION', fn() => zt_entry($r, ['first_name' => 'adam', 'last_name' => 'ADÁMEK', 'birth_year' => 1990]));
        // klub podle aliasu / bez diakritiky = stejný klub
        zt_entry($r, ['first_name' => 'Cyril', 'last_name' => 'Cibulka', 'club' => 'jbc sup club']);
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM clubs'));
        T::eq(2, count(array_filter(Kernel::call('entriesList', ['race_id' => $r['id']]), fn($x) => $x['person']['gender'] === 'M')));
    },
    'Přihláška: kategorie a disciplíny musí patřit k závodu' => function () {
        T::fresh();
        $r = zt_race(); $r2 = zt_race(['name' => 'Jiný']);
        T::err('VALIDATION', fn() => zt_entry($r, ['first_name' => 'A', 'last_name' => 'B'], ['category_id' => zt_cat($r2, 'Open – Muži')]));
        T::err('VALIDATION', fn() => zt_entry($r, ['first_name' => 'A', 'last_name' => 'B'], ['events' => ['T']]));
    },
    'Souhlasy: změna se zapíše do historie' => function () {
        T::fresh();
        $r = zt_race();
        $e = zt_entry($r, ['first_name' => 'Adam', 'last_name' => 'Adámek', 'consent_gdpr' => true], ['consent_publish' => true]);
        Kernel::call('entrySave', ['race_id' => $r['id'], 'id' => $e['id'], 'person' => ['first_name' => 'Adam', 'last_name' => 'Adámek', 'gender' => 'M'],
            'category_id' => $e['category_id'], 'events' => ['S'], 'consent_publish' => false]);
        $h = Kernel::call('personGet', ['id' => $e['person_id']])['consents'];
        T::eq(['public:0', 'public:1', 'gdpr:1'], array_map(fn($c) => $c['kind'] . ':' . (int)$c['value'], $h));
    },
    'Pořadatel vidí jen své závody, registr osob jen bez kontaktů' => function () {
        T::fresh();
        $mine = zt_race(['name' => 'Můj']);
        $other = zt_race(['name' => 'Cizí']);
        zt_entry($mine, ['first_name' => 'Adam', 'last_name' => 'Adámek', 'email' => 'adam@example.cz', 'phone' => '777']);
        $o = Kernel::call('userSave', ['email' => 'olga@example.cz', 'name' => 'Olga', 'role' => 'organizer', 'password' => 'Olga-heslo-12']);
        Kernel::call('raceAccess', ['race_id' => $mine['id'], 'user_ids' => [$o['id']]]);
        T::as('olga@example.cz', 'Olga-heslo-12');
        T::eq(['Můj'], array_column(Kernel::call('racesList', []), 'name'));
        T::err('FORBIDDEN', fn() => Kernel::call('entriesList', ['race_id' => $other['id']]));
        T::err('FORBIDDEN', fn() => Kernel::call('personsList', []));
        $found = Kernel::call('personSearch', ['q' => 'adam']);
        T::eq(1, count($found));
        T::ok(!isset($found[0]['email']) && !isset($found[0]['phone']), 'hledání bez kontaktů');
        // vlastní závod pořadatele: kontakty přihlášených vidí
        T::eq('adam@example.cz', Kernel::call('entriesList', ['race_id' => $mine['id']])[0]['person']['email']);
        // 2.9.58 (jako 0.21): nový závod zakládá jen správce
        T::err('FORBIDDEN', fn() => zt_race(['name' => 'Olžin']));
        T::eq(1, count(Kernel::call('racesList', [])));
    },
    'Správce bez přiřazení: registrace a výsledky jen ke čtení, bez kontaktů a plateb (jako 0.21.31)' => function () {
        T::fresh();
        $r = zt_race(['name' => 'Cizí']);
        zt_entry($r, ['first_name' => 'Adam', 'last_name' => 'Adámek', 'email' => 'adam@example.cz', 'phone' => '777']);
        Kernel::call('raceAccess', ['race_id' => $r['id'], 'user_ids' => []]);   // správce se odebere z pořadatelů
        $g = Kernel::call('raceGet', ['race_id' => $r['id']]);
        T::eq(true, $g['fed_view']);
        T::ok(!isset(((array)$g['settings'])['fees']), 'bez startovného v nastavení');
        $e = Kernel::call('entriesList', ['race_id' => $r['id']])[0];
        T::eq([null, null, null, false, ''], [$e['person']['email'], $e['person']['phone'], $e['fee']['amount'], $e['paid'], $e['vs_eff']]);
        Kernel::call('resultsView', ['race_id' => $r['id']]);
        foreach (['raceOverview', 'heatsState', 'timingState', 'resultsCfg', 'offlineInfo', 'pinsList'] as $fn) T::err('FORBIDDEN', fn() => Kernel::call($fn, ['race_id' => $r['id']]));
        T::err('FORBIDDEN', fn() => Kernel::call('entryCancel', ['race_id' => $r['id'], 'id' => $e['id'], 'cancel' => true]));
        // stane se pořadatelem → vidí a spravuje vše
        Kernel::call('raceAccess', ['race_id' => $r['id'], 'user_ids' => [\Sup\Core\Auth::user()['id']]]);
        T::eq(false, Kernel::call('raceGet', ['race_id' => $r['id']])['fed_view']);
        T::eq('adam@example.cz', Kernel::call('entriesList', ['race_id' => $r['id']])[0]['person']['email']);
        Kernel::call('raceOverview', ['race_id' => $r['id']]);
    },
    'Kluby: sloučení přesune osoby a název se stane aliasem' => function () {
        T::fresh();
        $r = zt_race();
        zt_entry($r, ['first_name' => 'A', 'last_name' => 'Aa', 'club' => 'Aloha bar']);
        zt_entry($r, ['first_name' => 'B', 'last_name' => 'Bb', 'club' => 'AWH Aloha bar']);
        $cl = array_column(Kernel::call('clubsList', []), 'id', 'name');
        Kernel::call('clubMerge', ['from' => $cl['Aloha bar'], 'into' => $cl['AWH Aloha bar']]);
        $list = Kernel::call('clubsList', []);
        T::eq(1, count($list));
        T::eq(2, $list[0]['persons']);
        T::eq(['aloha bar'], $list[0]['aliases']);
        zt_entry($r, ['first_name' => 'C', 'last_name' => 'Cc', 'club' => 'Aloha  Bar']);
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM clubs'), 'nový zápis najde klub přes alias');
    },
    'Osoby: sloučení přesune přihlášky a souhlasy, doplní chybějící údaje' => function () {
        T::fresh();
        $r = zt_race(); $r2 = zt_race(['name' => 'Druhý']);
        $a = zt_entry($r, ['first_name' => 'Jan', 'last_name' => 'Novák', 'birth_year' => 1980]);
        $b = zt_entry($r2, ['first_name' => 'Jan', 'last_name' => 'Novák', 'email' => 'jan@example.cz']);
        Kernel::call('personMerge', ['from' => $b['person_id'], 'into' => $a['person_id']]);
        $g = Kernel::call('personGet', ['id' => $a['person_id']]);
        T::eq(2, count($g['entries']));
        T::eq('jan@example.cz', $g['person']['email']);
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM persons'));
        // obě osoby ve stejném závodě sloučit nejde
        $c = zt_entry($r, ['first_name' => 'Jan', 'last_name' => 'Novák', 'birth_year' => 1999]);
        T::err('VALIDATION', fn() => Kernel::call('personMerge', ['from' => $c['person_id'], 'into' => $a['person_id']]));
    },
    'Založení s pořadateli a smazání závodu (2.9.51, práva jako 0.21 od 2.9.58)' => function () {
        T::fresh();
        $o = Kernel::call('userSave', ['email' => 'olga@example.cz', 'name' => 'Olga', 'role' => 'organizer', 'password' => 'Olga-heslo-12']);
        $oid = $o['id'] ?? Db::val("SELECT id FROM users WHERE email = 'olga@example.cz'");
        // správce bez výběru: závod bez pořadatele
        $a = zt_race(['users' => []]);
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM user_races WHERE race_id = ?', [$a['id']]), 'výchozí bez pořadatele');
        $b = zt_race(['users' => [$oid]]);
        T::eq([$oid], array_column(Db::all('SELECT user_id FROM user_races WHERE race_id = ?', [$b['id']]), 'user_id'));
        // 2.9.58 (jako 0.21): pořadatel závod nezaloží ani nesmaže – ani svůj
        T::as('olga@example.cz', 'Olga-heslo-12');
        T::err('FORBIDDEN', fn() => zt_race(['users' => []]));
        $c = $b;
        zt_entry($c, ['first_name' => 'Adam', 'last_name' => 'Adámek'], ['bib' => 5]);
        T::err('FORBIDDEN', fn() => Kernel::call('raceDelete', ['race_id' => $b['id'], 'confirm' => 'Jarní sprint']));
        // správce smaže i závod, kde není pořadatelem
        T::as('admin@example.cz', 'Admin-heslo-1');
        T::err('VALIDATION', fn() => Kernel::call('raceDelete', ['race_id' => $c['id'], 'confirm' => 'něco']));
        Kernel::call('raceDelete', ['race_id' => $c['id'], 'confirm' => ' Jarní sprint ']);
        T::eq(null, Db::val('SELECT 1 FROM races WHERE id = ?', [$c['id']]));
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM entries WHERE race_id = ?', [$c['id']]), 'přihlášky smazané');
        T::eq(1, (int)Db::val("SELECT COUNT(*) FROM audit WHERE action = 'race.delete' AND target = ?", [$c['id']]), 'v záznamu změn');
    },
    'Rok závodu pro věk jako 0.21 (2.9.62)' => function () {
        T::fresh();
        // zimní závod v prosinci 2026 počítaný do sezóny 2027
        $r = zt_race(['name' => 'Zimní', 'date_from' => '2026-12-28', 'year' => 2027]);
        T::eq(2027, \Sup\Domain\Races::year(Db::one('SELECT * FROM races WHERE id = ?', [$r['id']])));
        T::eq(2027, $r['settings']->year ?? ((array)$r['settings'])['year']);
        // rok shodný s datem se neukládá – sleduje datum
        $u = Kernel::call('raceUpdate', ['race_id' => $r['id'], 'name' => 'Zimní', 'date_from' => '2026-12-28', 'status' => 'reg', 'events' => ['S', 'L', 'PT'], 'year' => 2026]);
        T::eq(null, ((array)$u['settings'])['year'] ?? null);
        T::eq(2026, \Sup\Domain\Races::year(Db::one('SELECT * FROM races WHERE id = ?', [$r['id']])));
        // dítě do 15 let v roce závodu: ročník 2011 v roce 2027 je 16 → kategorie Děti nejde
        Kernel::call('raceUpdate', ['race_id' => $r['id'], 'name' => 'Zimní', 'date_from' => '2026-12-28', 'status' => 'reg', 'events' => ['S', 'L', 'PT'], 'year' => 2027]);
        $kid = zt_entry($r, ['first_name' => 'Kuba', 'last_name' => 'Malý', 'birth_year' => 2011], [])['id'];
        $x = Kernel::call('entriesEdit', ['race_id' => $r['id'], 'ids' => [$kid], 'set' => ['code' => 'Děti'], 'preview' => true]);
        T::eq('error', $x['items'][0]['status']);
        // podle roku začátku (2026) je mu 15 → Děti jdou
        Kernel::call('raceUpdate', ['race_id' => $r['id'], 'name' => 'Zimní', 'date_from' => '2026-12-28', 'status' => 'reg', 'events' => ['S', 'L', 'PT'], 'year' => null]);
        $x = Kernel::call('entriesEdit', ['race_id' => $r['id'], 'ids' => [$kid], 'set' => ['code' => 'Děti'], 'preview' => true]);
        T::eq('change', $x['items'][0]['status']);
        T::err('VALIDATION', fn() => Kernel::call('raceUpdate', ['race_id' => $r['id'], 'name' => 'Zimní', 'date_from' => '2026-12-28', 'status' => 'reg', 'events' => ['S'], 'year' => 1999]));
    },
];
