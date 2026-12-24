<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;

/** 2.9.86 – rychlá změna čísla v tabulce Registrace: jen číslo, prohození, stálé číslo (jiné pro závod samo), souběžná změna, záznam změn. */
return [
    'Rychlá čísla: změna, obsazené číslo a prohození, stálé číslo, souběžná změna' => function () {
        T::fresh();
        $r = zt_race();
        $rid = $r['id'];
        $a = zc_person('Adam', 'Stálý', 'M', ['perm_open' => 7]);
        $ea = Kernel::call('entrySave', ['race_id' => $rid, 'person_id' => $a, 'person' => ['first_name' => 'Adam', 'last_name' => 'Stálý', 'gender' => 'M', 'birth_year' => 1990],
            'category_id' => zt_cat($r, 'Open – Muži'), 'events' => ['S']]);
        T::eq([7, false], [$ea['bib'], $ea['perm_off']]);
        $b = zt_entry($r, ['first_name' => 'Bob', 'last_name' => 'Druhý'], ['bib' => 3]);
        $c = zt_entry($r, ['first_name' => 'Cyril', 'last_name' => 'Třetí']);
        // jiné číslo než stálé → „jiné číslo pro tento závod“ samo, bez upozornění
        $x = Kernel::call('entryBib', ['race_id' => $rid, 'id' => $ea['id'], 'bib' => 15, 'expect' => 7]);
        T::eq([15, true, '', null], [$x['rows'][0]['bib'], $x['perm_off'], $x['rows'][0]['bib_warn'], $x['swapped']]);
        // zpět na stálé číslo → perm_off pryč
        $x = Kernel::call('entryBib', ['race_id' => $rid, 'id' => $ea['id'], 'bib' => 7, 'expect' => 15]);
        T::eq([7, false], [$x['rows'][0]['bib'], $x['perm_off']]);
        // cizí stálé číslo nejde ani tady
        T::err('VALIDATION', fn() => Kernel::call('entryBib', ['race_id' => $rid, 'id' => $c['id'], 'bib' => 7, 'expect' => null]));
        // obsazené číslo: chyba s držitelem
        try { Kernel::call('entryBib', ['race_id' => $rid, 'id' => $c['id'], 'bib' => 3, 'expect' => null]); T::ok(false, 'čekal jsem chybu'); }
        catch (\Sup\Api\ApiError $e) { T::eq(['VALIDATION', $b['id'], 'Druhý Bob', null], [$e->errCode, $e->extra['dup']['id'], $e->extra['dup']['name'], $e->extra['dup']['gets']]); }
        // prohození: Cyril (bez čísla) dostane 3, Bob zůstane bez čísla
        $x = Kernel::call('entryBib', ['race_id' => $rid, 'id' => $c['id'], 'bib' => 3, 'expect' => null, 'swap' => true]);
        T::eq($b['id'], $x['swapped']);
        $by = array_column($x['rows'], 'bib', 'id');
        T::eq([3, null], [$by[$c['id']], $by[$b['id']]]);
        // prohození, po kterém by Cyril dostal cizí stálé číslo 7 (Adamovo) – celé se odmítne, nic se nezmění
        $e = T::err('VALIDATION', fn() => Kernel::call('entryBib', ['race_id' => $rid, 'id' => $ea['id'], 'bib' => 3, 'expect' => 7, 'swap' => true]));
        T::ok(str_contains($e->getMessage(), 'Třetí Cyril'), $e->getMessage());
        T::eq([7, 3], [(int)Db::val('SELECT bib FROM entries WHERE id = ?', [$ea['id']]), (int)Db::val('SELECT bib FROM entries WHERE id = ?', [$c['id']])]);
        // prohození dvou bez stálého čísla: Cyril 3 ↔ Bob (dá mu 4, pak prohodí)
        Kernel::call('entryBib', ['race_id' => $rid, 'id' => $b['id'], 'bib' => 4, 'expect' => null]);
        $x = Kernel::call('entryBib', ['race_id' => $rid, 'id' => $c['id'], 'bib' => 4, 'expect' => 3, 'swap' => true]);
        T::eq([4, 3], [(int)Db::val('SELECT bib FROM entries WHERE id = ?', [$c['id']]), (int)Db::val('SELECT bib FROM entries WHERE id = ?', [$b['id']])]);
        // souběžná změna: uživatel viděl 99, ve skutečnosti 4
        T::err('CONFLICT', fn() => Kernel::call('entryBib', ['race_id' => $rid, 'id' => $c['id'], 'bib' => 5, 'expect' => 99]));
        // bez čísla
        $x = Kernel::call('entryBib', ['race_id' => $rid, 'id' => $c['id'], 'bib' => null, 'expect' => 4]);
        T::eq(null, $x['rows'][0]['bib']);
        // záznam změn
        $n = (int)Db::val("SELECT COUNT(*) FROM audit WHERE action = 'entry.save' AND target = ? AND data LIKE '%\"bib\"%'", [$c['id']]);
        T::ok($n >= 3, 'změny čísla v záznamu změn: ' . $n);
    },
    'Rychlá čísla: PIN časomíry číslo nezmění, PIN správy ano' => function () {
        T::fresh();
        $r = zt_race();
        $x = zt_entry($r, ['first_name' => 'Pin', 'last_name' => 'Test'], ['bib' => 1]);
        $t = ['race_id' => $r['id'], 'valid_from' => time() - 60, 'valid_to' => time() + 3600];
        Kernel::call('pinCreate', $t + ['label' => 'Cíl', 'pin' => '6666']);
        Kernel::call('pinCreate', $t + ['label' => 'Správa', 'pin' => '5555', 'kind' => 'manage']);
        cz_pin($r['slug'], '6666');
        T::err('FORBIDDEN', fn() => Kernel::call('entryBib', ['race_id' => $r['id'], 'id' => $x['id'], 'bib' => 2]));
        cz_pin($r['slug'], '5555', ['manage' => true]);
        T::eq(2, Kernel::call('entryBib', ['race_id' => $r['id'], 'id' => $x['id'], 'bib' => 2, 'expect' => 1])['rows'][0]['bib']);
    },
    'Stálá čísla (2.9.87): Přidělit jen stálá čísla, stálé číslo hned u online přihlášky' => function () {
        T::fresh();
        $r = pr_race();
        $jana = zc_person('Jana', 'Nová', 'F', ['perm_open' => 21]);
        $eva = zc_person('Eva', 'Stálá', 'F', ['perm_open' => 22]);
        // online přihláška majitelky stálého čísla – číslo hned
        $_COOKIE = []; \Sup\Core\Auth::reset();
        Kernel::call('regSubmit', ['slug' => $r['slug'], 'entry' => pr_entry()]);
        Kernel::call('regSubmit', ['slug' => $r['slug'], 'entry' => pr_entry(['first_name' => 'Olga', 'last_name' => 'Bezčísla', 'email' => 'olga@example.cz'])]);
        T::eq(21, (int)Db::val('SELECT bib FROM entries WHERE person_id = ?', [$jana]), 'online přihláška se stálým číslem');
        T::eq(null, Db::val("SELECT e.bib FROM entries e JOIN persons p ON p.id = e.person_id WHERE p.last_name = 'Bezčísla'"));
        T::as('admin@example.cz', 'Admin-heslo-1');
        // přihláška bez čísla (stálé obsazené / zrušené) → Přidělit stálá čísla dá jen majitelům, ostatní bez čísla
        $ee = Kernel::call('entrySave', ['race_id' => $r['id'], 'person_id' => $eva, 'person' => ['first_name' => 'Eva', 'last_name' => 'Stálá', 'gender' => 'F', 'birth_year' => 1990],
            'category_id' => array_column($r['categories'], 'id', 'name')['Open – Ženy'], 'events' => ['S'], 'bib' => null]);
        T::eq(22, $ee['bib']);
        Db::exec('UPDATE entries SET bib = NULL WHERE id = ?', [$ee['id']]);
        $x = Kernel::call('bibsAssign', ['race_id' => $r['id'], 'what' => 'perm']);
        T::eq(1, $x['count']);
        T::eq(22, (int)Db::val('SELECT bib FROM entries WHERE id = ?', [$ee['id']]));
        T::eq(null, Db::val("SELECT e.bib FROM entries e JOIN persons p ON p.id = e.person_id WHERE p.last_name = 'Bezčísla'"), 'ostatní bez čísla');
        T::eq(1, Kernel::call('bibsAssign', ['race_id' => $r['id']])['count'], 'Přidělit všem dá číslo i ostatním');
    },
];
