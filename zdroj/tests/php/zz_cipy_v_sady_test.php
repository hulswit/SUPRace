<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Domain\Chips;

/** 2.9.83 – čipy s číslem a opakující se čísla v sadách: kódy sad (předpona, posun), sloupce párování, export párování. */
return [
    'Čipy: kódy sad – čip s číslem při opakujících se číslech' => function () {
        $o = 'O0000000000000000000000000'; $s = 'S0000000000000000000000000'; $k = 'K0000000000000000000000000';
        $c = Chips::cfg(['chip' => ['bib' => true, 'sets' => [$s => ['pre' => 's', 'add' => 0], $k => ['pre' => '', 'add' => 1000]]]]);
        T::eq([$s => ['pre' => 'S', 'add' => 0], $k => ['pre' => '', 'add' => 1000]], $c['sets']);
        $g = [$o, $s, $k];
        T::eq(['bib' => 12, 'sets' => [$s]], Chips::bibOf($c, 'S12', $g));
        T::eq(['bib' => 12, 'sets' => [$k]], Chips::bibOf($c, '1012', $g), 'větší posun vyhrává');
        T::eq(['bib' => 12, 'sets' => [$o]], Chips::bibOf($c, '12', $g), 'holé číslo = sady bez pravidla');
        T::eq(null, Chips::bibOf($c, 'X12', $g));
        T::eq(['bib' => 12, 'sets' => null], Chips::bibOf(Chips::cfg(['chip' => ['bib' => true]]), '12', $g), 'bez pravidel kterákoli sada');
        T::eq(['S12', '1012', '12'], [Chips::chipOfBib($c, 12, $s), Chips::chipOfBib($c, 12, $k), Chips::chipOfBib($c, 12, $o)]);
        $all = Chips::cfg(['chip' => ['bib' => true, 'sets' => [$o => ['pre' => 'O'], $s => ['pre' => 'S']]]]);
        T::eq(null, Chips::bibOf($all, '12', [$o, $s]), 'všechny sady s předponou – holé číslo nikomu');
    },
    'Čipy: čip s číslem a kód sady do long distance, sloupce párování, export' => function () {
        T::fresh();
        [$r, $L, $e] = cp_setup();
        $rid = $r['id'];
        $race = Kernel::call('raceGet', ['race_id' => $rid]);
        $grp = array_column($race['groups'], 'id', 'name');
        $sport = $grp[array_values(array_filter(array_keys($grp), fn($n) => str_contains($n, 'Sport')))[0]];
        $cfg = array_merge(Kernel::call('chipState', ['race_id' => $rid])['cfg'], ['bib' => true, 'sets' => [['group_id' => $sport, 'pre' => 's', 'add' => 0]]]);
        $saved = Kernel::call('chipCfgSave', ['race_id' => $rid, 'cfg' => $cfg]);
        T::eq(['pre' => 'S', 'add' => 0], ((array)$saved['sets'])[$sport]);
        T::err('VALIDATION', fn() => Kernel::call('chipCfgSave', ['race_id' => $rid, 'cfg' => ['sets' => [['group_id' => $sport, 'pre' => 'Š']]] + $cfg]));
        $start = (int)floor(microtime(true) * 1000) - 3600_000;
        cp_ld_start($rid, $L, $start);
        // Adam = Open 1, Filip = Sport 1: „1“ = Open, „S1“ = Sport
        $x = Kernel::call('chipImport', ['race_id' => $rid, 'text' => implode("\n", [cp_rr(1, 'S1', $start + 1500_000), cp_rr(2, '1', $start + 1600_000)]), 'src' => 't', 'save' => true]);
        T::eq(2, $x['applied']['finish']);
        $ld = cp_ld_state($rid, $L);
        T::eq([1500_000, 1600_000], [$ld[$e['Filip']]['net'], $ld[$e['Adam']]['net']]);
        // export: v režimu čip = číslo i čipy podle kódů sad
        $ex = Kernel::call('chipExport', ['race_id' => $rid]);
        T::eq(3, $ex['count']);
        T::ok(str_contains($ex['text'], "1;S1;") && str_contains($ex['text'], "1;1;") && str_starts_with($ex['name'], 'parovani-cipu-'), $ex['text']);
        T::ok((bool)Db::val("SELECT 1 FROM audit WHERE action = 'chip.export' AND race_id = ?", [$rid]), 'export v záznamu změn');
        // párování ze souboru poskytovatele: čip;sada;číslo
        $p = Kernel::call('chipPairs', ['race_id' => $rid, 'text' => "Transponder;Kategorie;Startovni cislo\nT-77;Sport – Muži;1\nT-78;Open – Muži;1", 'save' => true, 'cols' => ['bib' => 3, 'chip' => 1, 'set' => 2]]);
        T::eq([2, []], [$p['count'], $p['errors']]);
        T::eq('T-77', Db::val('SELECT chip FROM entries WHERE id = ?', [$e['Filip']]));
        $ex = Kernel::call('chipExport', ['race_id' => $rid]);
        T::ok(str_contains($ex['text'], '1;T-77;') && str_contains($ex['text'], '2;2;'), $ex['text']);
    },
];
