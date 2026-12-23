<?php
declare(strict_types=1);

use Sup\Api\Kernel;

return [
    'Výchozí státní příslušnost (2.9.71): Nastavení → Organizace, závodník bez státu = výchozí (jinak CZE)' => function () {
        T::fresh();
        T::eq('CZE', \Sup\Fed\People::nat(), 'bez nastavení CZE');
        T::eq('CZE', Kernel::call('status', [])['org']['nat'], 'status: CZE');
        $race = zt_race();
        $e = zt_entry($race, ['first_name' => 'Bez', 'last_name' => 'Státu', 'nation' => '']);
        T::eq('', $e['person']['nation'], 'stát se neuloží');
        $r = \Sup\Core\Db::one('SELECT * FROM races WHERE id = ?', [$race['id']]);
        T::eq('CZE', \Sup\Domain\Results::people($r, 'organizer')[$e['id']]['nat_real'], 've výsledcích CZE');
        T::err('VALIDATION', fn() => Kernel::call('orgSave', ['name' => 'Test', 'color' => '#000000', 'langs' => ['cs'], 'nat' => 'SK']));
        $o = Kernel::call('orgSave', ['name' => 'Test', 'color' => '#000000', 'langs' => ['cs'], 'nat' => 'svk']);
        T::eq('SVK', $o['nat'], 'uloženo SVK');
        T::eq('SVK', \Sup\Domain\Results::people($r, 'organizer')[$e['id']]['nat_real'], 've výsledcích SVK');
        $o = Kernel::call('orgSave', ['name' => 'Test2', 'color' => '#000000', 'langs' => ['cs']]);
        T::eq('SVK', $o['nat'], 'bez pole nat se nemění');
        $o = Kernel::call('orgSave', ['name' => 'Test', 'color' => '#000000', 'langs' => ['cs'], 'nat' => '']);
        T::eq('CZE', $o['nat'], 'prázdné = CZE');
        ob_start(); \Sup\Core\Page::render('web', 'T'); $h = (string)ob_get_clean();
        T::ok(str_contains($h, '"nat":"CZE"'), 'výchozí stát v boot datech stránky');
    },
];
