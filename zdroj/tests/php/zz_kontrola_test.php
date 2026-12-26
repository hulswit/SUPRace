<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;

/** 2.9.96 – kontrola přihlášky proti databázi závodníků (jméno, ročník, členské číslo). */
return [
    'Kontrola přihlášek: členské číslo, prohozené jméno, ročník, pohlaví; ✓ Údaje jsou správně' => function () {
        T::fresh();
        $r = zt_race();
        $why = fn(array $e) => [(string)Db::val('SELECT status FROM entries WHERE id = ?', [$e['id']]), (string)Db::val('SELECT check_why FROM entries WHERE id = ?', [$e['id']])];
        $a = zt_entry($r, ['first_name' => 'Jan', 'last_name' => 'Novák', 'birth_year' => 1980, 'member_no' => '123']);
        T::eq(['ok', ''], $why($a), 'první přihláška bez nesouladu');
        $b = zt_entry($r, ['first_name' => 'Novák', 'last_name' => 'Jan', 'birth_year' => 1980]);
        [$st, $w] = $why($b);
        T::eq('check', $st); T::ok(str_contains($w, 'prohozeným') && str_contains($w, 'Novák Jan (1980)'), $w);
        $c = zt_entry($r, ['first_name' => 'Jan', 'last_name' => 'Novak', 'birth_year' => 1981]);
        T::ok(str_contains($why($c)[1], 'jiným nebo chybějícím ročníkem'), $why($c)[1]);
        $d = zt_entry($r, ['first_name' => 'Petr', 'last_name' => 'Svoboda', 'birth_year' => 1990, 'member_no' => '123']);
        T::ok(str_contains($why($d)[1], 'Členské číslo 123 má v databázi Novák Jan (1980)'), $why($d)[1]);
        $e = zt_entry($r, ['first_name' => 'Karel', 'last_name' => 'Dvořák', 'birth_year' => 1975]);
        T::eq(['ok', ''], $why($e), 'nikdo podobný');
        // vybraný z databáze (person_id) se nekontroluje
        $pid = (string)Db::val("SELECT id FROM persons WHERE last_name = 'Novák' AND first_name = 'Jan'");
        $r2 = zt_race(['name' => 'Letní sprint']);
        $f = zt_entry($r2, ['first_name' => 'Jan', 'last_name' => 'Novák', 'birth_year' => 1980, 'member_no' => '123'], ['person_id' => $pid]);
        T::eq('ok', $why($f)[0]);
        // napojená osoba (jméno + ročník) s jiným členským číslem a jiným pohlavím
        $iss = \Sup\Domain\EntryCheck::issues($pid, ['first_name' => 'Jan', 'last_name' => 'Novák', 'birth_year' => 1980, 'member_no' => '999', 'gender' => 'F']);
        T::eq(2, count($iss)); T::ok(str_contains($iss[0], 'členské číslo 123'), $iss[0]); T::ok(str_contains($iss[1], 'muž'), $iss[1]);
        // ✓ Údaje jsou správně (V pořádku) důvod smaže
        Kernel::call('entriesBulk', ['race_id' => $r['id'], 'ids' => [$b['id']], 'action' => 'ok']);
        T::eq(['ok', ''], $why($b));
        // uložení karty se stavem V pořádku důvod také smaže
        $row = Kernel::call('entriesList', ['race_id' => $r['id']]);
        $cx = array_values(array_filter($row, fn($x) => $x['id'] === $c['id']))[0];
        T::ok($cx['check_why'] !== null && $cx['check_why'] !== '', 'důvod v seznamu přihlášek');
        Kernel::call('entrySave', ['race_id' => $r['id'], 'id' => $c['id'], 'person' => ['first_name' => 'Jan', 'last_name' => 'Novak', 'birth_year' => 1981, 'gender' => 'M'],
            'category_id' => $c['category_id'], 'events' => ['S'], 'status' => 'ok']);
        T::eq(['ok', ''], $why($c));
    },
];
