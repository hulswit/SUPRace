<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;

/** 2.9.96 – přenos závodníků do jiné instalace (export → nová instalace → import). */
return [
    'Přenos závodníků: export, import jen do prázdné instalace, kluby, souhlasy, závody mimo aplikaci' => function () {
        T::fresh();
        $r = zt_race();
        $e = zt_entry($r, ['first_name' => 'Jan', 'last_name' => 'Přenosný', 'birth_year' => 1985, 'club' => 'Klub Přenos', 'email' => 'jan@example.cz', 'member_no' => '777'], ['consent_publish' => true]);
        Db::exec("INSERT INTO club_aliases (alias, club_id) SELECT 'kp', id FROM clubs WHERE name = 'Klub Přenos'");
        Db::exec('UPDATE persons SET perm_open = 12 WHERE id = ?', [$e['person_id']]);
        $ext = Kernel::call('extSave', ['name' => 'Mimo Cup', 'date_from' => '2026-06-01', 'status' => 'done', 'country' => 'CZE', 'discs' => ['L'], 'place' => '', 'web' => '', 'desc' => '', 'hidden' => false]);
        Db::insert('ext_results', ['id' => \Sup\Core\Ulid::new(), 'race_id' => $ext['id'], 'disc' => 'L', 'cat' => 'Open', 'gender' => 'M', 'place' => 1, 'first_name' => 'Jan', 'last_name' => 'Přenosný',
            'birth_year' => 1985, 'person_id' => $e['person_id'], 'pub' => 1, 'seq' => 1]);
        $x = Kernel::call('transferExport', []);
        T::eq([1, 1], [$x['counts']['persons'], $x['counts']['races']]);
        T::ok((bool)Db::val("SELECT 1 FROM audit WHERE action = 'transfer.export'"));
        $st = Kernel::call('transferState', []);
        T::eq($x['name'], $st['files'][0]['name']);
        T::ok($st['blocked'] !== '', 'zdrojová instalace má data – import ne');
        T::err('CONFLICT', fn() => Kernel::call('transferImport', ['name' => $x['name'], 'confirm' => 'PŘENÉST']));
        $file = file_get_contents(\Sup\Ops\Transfer::path($x['name']));
        // nová instalace
        T::fresh();
        $parts = str_split(base64_encode($file), 1_000_000);
        $up = null;
        foreach ($parts as $i => $p) $up = Kernel::call('transferUpload', ['index' => $i, 'total' => count($parts), 'data' => $p]);
        T::ok($up['done'] && str_ends_with($up['name'], '-nahrany.json.gz'));
        $pv = Kernel::call('transferPreview', ['name' => $up['name']]);
        T::eq(['', 1], [$pv['blocked'], $pv['counts']['persons']]);
        T::err('VALIDATION', fn() => Kernel::call('transferImport', ['name' => $up['name'], 'confirm' => 'ano']));
        $res = Kernel::call('transferImport', ['name' => $up['name'], 'confirm' => 'přenést']);
        T::eq(1, $res['counts']['persons']);
        $p = Db::one('SELECT p.*, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id');
        T::eq(['Přenosný', 'jan@example.cz', 'Klub Přenos', 12, '777', 1], [$p['last_name'], $p['email'], $p['club'], (int)$p['perm_open'], $p['member_no'], (int)$p['consent_publish']]);
        T::eq(1, (int)Db::val("SELECT COUNT(*) FROM club_aliases WHERE alias = 'kp'"));
        T::ok((int)Db::val('SELECT COUNT(*) FROM consents WHERE person_id = ? AND race_id IS NULL', [$p['id']]) >= 1, 'souhlasy bez vazby na závod');
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM entries'));
        T::eq(['Mimo Cup', 1], [Db::val('SELECT name FROM races'), (int)Db::val('SELECT COUNT(*) FROM ext_results')]);
        T::ok((bool)Db::val("SELECT 1 FROM audit WHERE action = 'transfer.import'"));
        T::ok(Kernel::call('transferState', [])['blocked'] !== '', 'po importu už další import ne');
    },
];
