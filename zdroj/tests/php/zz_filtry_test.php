<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;

/** 2.9.96 – Závodníci: rozšířené filtry a řazení (jako 0.21.8). */
return [
    'Závodníci: filtry profilu, aktivity a údajů, řazení' => function () {
        T::fresh();
        $r = zt_race();
        $y = (int)date('Y');
        zt_entry($r, ['first_name' => 'Adam', 'last_name' => 'Starý', 'birth_year' => $y - 45, 'club' => 'Klub A', 'email' => 'a@example.cz']);
        zt_entry($r, ['first_name' => 'Bára', 'last_name' => 'Mladá', 'birth_year' => $y - 10, 'gender' => 'F'] + [], ['category_id' => zt_cat($r, 'Děti – Dívky')]);
        Db::insert('persons', ['id' => \Sup\Core\Ulid::new(), 'first_name' => 'Cyril', 'last_name' => 'Bezzávodu', 'gender' => 'M', 'birth_year' => null, 'nation' => 'SVK',
            'para_class' => 'PD2', 'source' => 'admin', 'created_at' => time(), 'updated_at' => time(), 'consent_gdpr' => 0, 'consent_publish' => 0]);
        $names = fn(array $f, string $m = '', string $sort = 'name') => array_map(fn($x) => $x['last_name'], Kernel::call('personsList', ['f' => $f, 'member' => $m, 'sort' => $sort])['rows']);
        T::eq(['Bezzávodu', 'Mladá', 'Starý'], $names([]));
        T::eq(['Mladá'], $names(['gender' => 'F']));
        T::eq(['Starý'], $names(['cat' => 'Master 40+']));
        T::eq(['Bezzávodu'], $names(['cat' => 'none']));
        T::eq(['Bezzávodu'], $names(['pd' => 'any']));
        T::eq(['Bezzávodu'], $names(['nat' => 'SVK']));
        T::eq(['Starý'], $names(['club' => 'Klub A']));
        T::eq(['Bezzávodu', 'Mladá'], $names(['club' => '-']));
        T::eq(['Mladá'], $names(['y_from' => (string)($y - 12)]));
        T::eq(['Mladá', 'Starý'], $names(['year' => substr((string)$r['date_from'], 0, 4)]));
        T::eq(['Bezzávodu'], $names(['act' => 'none']));
        T::eq(['Bezzávodu', 'Mladá'], $names(['miss' => 'email']));
        T::eq(['Bezzávodu'], $names(['miss' => 'birth_year']));
        T::eq(['Bezzávodu', 'Mladá', 'Starý'], $names(['cons' => 'public']));
        T::eq([], $names(['acc' => 'yes']));
        T::eq(['Starý', 'Mladá', 'Bezzávodu'], $names([], '', '-name'));
        T::eq(['Starý', 'Mladá'], array_slice($names([], '', 'year'), 1), 'ročník vzestupně (bez ročníku první)');
        $o = Kernel::call('personsFilterOptions', []);
        T::ok(in_array('Klub A', $o['clubs'], true) && $o['nats'][0]['nat'] !== '' && in_array('Děti 9', $o['cats'], true));
    },
];
