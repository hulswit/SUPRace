<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;

/** Osoba v registru se stálými čísly (přes personSave). */
function zc_person(string $first, string $last, string $g, array $perm): string
{
    $id = \Sup\Domain\Persons::save(null, ['first_name' => $first, 'last_name' => $last, 'gender' => $g, 'birth_year' => 1990], 'admin');
    Kernel::call('personSave', ['id' => $id, 'first_name' => $first, 'last_name' => $last, 'gender' => $g, 'birth_year' => 1990] + $perm);
    return $id;
}

require_once dirname(__DIR__) . '/fixtures/v1-mini.php';

return [
    'Převod z 0.21 (2.9.65): stálá čísla osob, jiné číslo pro závod, režim „nepoužívat“ → vlastní čísla; i doplnění do převedených dat' => function () {
        T::fresh();
        $path = \Sup\Domain\ImportV1::path();
        pv_make($path);
        $db = new PDO('sqlite:' . $path);
        $db->exec('ALTER TABLE persons ADD COLUMN perm_kids INTEGER; ALTER TABLE persons ADD COLUMN perm_open INTEGER; ALTER TABLE persons ADD COLUMN perm_sport INTEGER;');
        $db->exec('ALTER TABLE entries ADD COLUMN perm_off INTEGER NOT NULL DEFAULT 0');
        $db->exec("UPDATE persons SET perm_open = 12 WHERE id = 1");
        $db->exec("UPDATE entries SET perm_off = 1 WHERE id = 100");
        $s = json_decode((string)$db->query('SELECT settings FROM races ORDER BY id LIMIT 1')->fetchColumn(), true) ?: [];
        $db->exec("UPDATE races SET settings = " . $db->quote(json_encode($s + ['perm_mode' => 'off'])) . " WHERE id = (SELECT MIN(id) FROM races)");
        $db = null;
        Kernel::call('importRun', []);
        T::eq(12, (int)Db::val("SELECT perm_open FROM persons WHERE last_name = 'Adámek'"));
        T::eq(1, (int)Db::val("SELECT e.perm_off FROM entries e JOIN persons p ON p.id = e.person_id WHERE p.last_name = 'Adámek' LIMIT 1"));
        $rid = Db::val("SELECT new_id FROM v1_map WHERE kind = 'race' ORDER BY old_id LIMIT 1");
        T::eq('own', \Sup\Domain\Bibs::cfgOf($rid)['mode']);
        // doplnění do už převedených dat (Doplnit účty a trenéry)
        Db::exec('UPDATE persons SET perm_open = NULL');
        Kernel::call('importAccounts', []);
        T::eq(12, (int)Db::val("SELECT perm_open FROM persons WHERE last_name = 'Adámek'"));
    },
    'Stálá čísla (2.9.65): osoba, rezervace, automatické číslo, cizí stálé číslo, jiné číslo pro závod, Přidělit čísla' => function () {
        T::fresh();
        $r = zt_race();
        $a = zc_person('Adam', 'Stálý', 'M', ['perm_open' => 7, 'perm_kids' => 3]);
        zc_person('Bára', 'Stálá', 'F', ['perm_open' => 7]);   // stejné číslo jiné pohlaví (jiná sada) – smí
        $e = T::err('VALIDATION', fn() => zc_person('Cyril', 'Dvojník', 'M', ['perm_open' => 7]));
        T::ok(str_contains($e->getMessage(), 'Stálý'), 'duplicita stálého čísla');
        $rows = Kernel::call('personsList', ['q' => 'Stálý'])['rows'];
        T::eq('D 3 · O 7', $rows[0]['perm']);
        T::eq(1, count(Kernel::call('personSearch', ['q' => 'stály 7'])), 'hledání podle stálého čísla');
        // nová přihláška bez čísla → stálé číslo
        $ea = Kernel::call('entrySave', ['race_id' => $r['id'], 'person_id' => $a, 'person' => ['first_name' => 'Adam', 'last_name' => 'Stálý', 'gender' => 'M', 'birth_year' => 1990],
            'category_id' => zt_cat($r, 'Open – Muži'), 'events' => ['S']]);
        T::eq(7, $ea['bib']);
        T::eq(7, $ea['perm_no']);
        T::eq('', $ea['bib_warn']);
        // cizí stálé číslo nejde
        T::err('VALIDATION', fn() => zt_entry($r, ['first_name' => 'Dan', 'last_name' => 'Cizí'], ['bib' => 7]));
        // Přidělit čísla přeskočí rezervovaná (7) – ostatní 1…
        for ($i = 0; $i < 7; $i++) zt_entry($r, ['first_name' => 'X' . $i, 'last_name' => 'Plný' . $i]);
        $res = Kernel::call('bibsAssign', ['race_id' => $r['id']]);
        T::eq(7, $res['count']);
        $bibs = array_map('intval', array_column(Db::all("SELECT bib FROM entries WHERE race_id = ? AND person_id <> ? ORDER BY bib", [$r['id'], $a]), 'bib'));
        T::eq([1, 2, 3, 4, 5, 6, 8], $bibs, 'číslo 7 je rezervované');
        // jiné číslo pro tento závod: stálé číslo zůstane volné, s ním uložit nejde
        T::err('VALIDATION', fn() => Kernel::call('entrySave', ['race_id' => $r['id'], 'id' => $ea['id'], 'person' => ['first_name' => 'Adam', 'last_name' => 'Stálý', 'gender' => 'M', 'birth_year' => 1990],
            'category_id' => zt_cat($r, 'Open – Muži'), 'events' => ['S'], 'bib' => 7, 'perm_off' => true]));
        $ea2 = Kernel::call('entrySave', ['race_id' => $r['id'], 'id' => $ea['id'], 'person' => ['first_name' => 'Adam', 'last_name' => 'Stálý', 'gender' => 'M', 'birth_year' => 1990],
            'category_id' => zt_cat($r, 'Open – Muži'), 'events' => ['S'], 'bib' => null, 'perm_off' => true]);
        T::eq(null, $ea2['bib']);
        Kernel::call('bibsAssign', ['race_id' => $r['id']]);
        T::eq(9, (int)Db::val('SELECT bib FROM entries WHERE id = ?', [$ea['id']]), 'jiné číslo – 7 zůstává volné');
        // upozornění: majitel s jiným číslem bez volby
        Db::exec('UPDATE entries SET perm_off = 0 WHERE id = ?', [$ea['id']]);
        $l = array_column(Kernel::call('entriesList', ['race_id' => $r['id']]), null, 'id');
        T::ok(str_contains($l[$ea['id']]['bib_warn'], '7'), 'má stálé číslo 7');
        // přehled sad
        $o = Kernel::call('raceBibs', ['race_id' => $r['id']]);
        T::eq('fed', $o['mode']);
        $om = array_column($o['sets'], null, 'group_id')[$ea['group_id']];
        T::eq(8, $om['entries']);
        T::eq(1, $om['reserved']);
        T::eq(1, $om['bad']);
    },
    'Vlastní čísla (2.9.65): rozsahy sad, přidělení od začátku rozsahu, upozornění mimo rozsah, stálá čísla se nepoužijí' => function () {
        T::fresh();
        $r = zt_race();
        $a = zc_person('Adam', 'Stálý', 'M', ['perm_open' => 7]);
        $gm = null; $gf = null;
        foreach ($r['groups'] as $g) { if ($g['name'] === 'Open – Muži') $gm = $g['id']; if ($g['name'] === 'Open – Ženy') $gf = $g['id']; }
        T::err('VALIDATION', fn() => Kernel::call('raceBibsSave', ['race_id' => $r['id'], 'mode' => 'own', 'ranges' => [['group_id' => $gm, 'from' => 200, 'to' => 100]]]));
        Kernel::call('raceBibsSave', ['race_id' => $r['id'], 'mode' => 'own', 'ranges' => [['group_id' => $gm, 'from' => 100, 'to' => 102], ['group_id' => $gf, 'from' => null, 'to' => null]]]);
        $o = Kernel::call('raceBibs', ['race_id' => $r['id']]);
        T::eq('own', $o['mode']);
        T::eq(['from' => 100, 'to' => 102], (array)((array)$o['ranges'])[$gm]);
        $ea = Kernel::call('entrySave', ['race_id' => $r['id'], 'person_id' => $a, 'person' => ['first_name' => 'Adam', 'last_name' => 'Stálý', 'gender' => 'M', 'birth_year' => 1990],
            'category_id' => zt_cat($r, 'Open – Muži'), 'events' => ['S']]);
        T::eq(null, $ea['bib'], 'vlastní čísla – stálé se nepřidělí');
        T::eq(null, $ea['perm_no']);
        for ($i = 0; $i < 3; $i++) zt_entry($r, ['first_name' => 'X' . $i, 'last_name' => 'Muž' . $i]);
        zt_entry($r, ['first_name' => 'Eva', 'last_name' => 'Žena', 'gender' => 'F'], ['category_id' => zt_cat($r, 'Open – Ženy')]);
        $res = Kernel::call('bibsAssign', ['race_id' => $r['id']]);
        T::eq(4, $res['count'], '3 muži v rozsahu 100–102 + žena, čtvrtý muž se nevejde');
        T::ok(str_contains($res['message'], 'Open – Muži'), 'hlášení o plné sadě');
        T::eq([100, 101, 102], array_map('intval', array_column(Db::all("SELECT bib FROM entries WHERE race_id = ? AND group_id = ? AND bib IS NOT NULL ORDER BY bib", [$r['id'], $gm]), 'bib')));
        T::eq(1, (int)Db::val("SELECT bib FROM entries WHERE race_id = ? AND group_id = ?", [$r['id'], $gf]), 'sada bez rozsahu od 1');
        // ruční číslo mimo rozsah = upozornění (uložení projde)
        $x = zt_entry($r, ['first_name' => 'Mimo', 'last_name' => 'Rozsah'], ['bib' => 5]);
        T::ok(str_contains($x['bib_warn'], '100–102'), 'mimo rozsah');
        T::eq(1, array_column(Kernel::call('raceBibs', ['race_id' => $r['id']])['sets'], null, 'group_id')[$gm]['bad']);
    },
];
