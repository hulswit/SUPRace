<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;

/** 2.9.96 – pozvánka uživatele e-mailem, úprava PINu, bodovací systém do Excelu. */
return [
    'Pozvánka uživatele: odkaz, nastavení hesla, přihlášení, jednorázový' => function () {
        T::fresh();
        $r = zt_race();
        $x = Kernel::call('userInvite', ['email' => 'nova@example.cz', 'name' => 'Nová Pořadatelka', 'role' => 'organizer', 'races' => [$r['id']]]);
        T::eq(false, $x['sent'], 'bez nastavených e-mailů se neodešle, odkaz je k dispozici');
        T::ok(str_contains($x['link'], 'administrace#pozvanka/'));
        $tok = substr($x['link'], strpos($x['link'], '#pozvanka/') + 10);
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM user_races WHERE user_id = ?', [$x['user']['id']]));
        T::eq('', Db::val('SELECT pw_hash FROM users WHERE id = ?', [$x['user']['id']]));
        T::err('VALIDATION', fn() => Kernel::call('userInvite', ['email' => 'nova@example.cz', 'name' => 'Znovu']), 'e-mail už existuje');
        T::ok(Db::val('SELECT 1 FROM user_tokens WHERE id = ?', [$tok]) === null, 'v databázi jen otisk');
        $_COOKIE = []; \Sup\Core\Auth::reset();
        T::eq('nova@example.cz', Kernel::call('inviteCheck', ['token' => $tok])['email']);
        T::err('VALIDATION', fn() => Kernel::call('inviteAccept', ['token' => $tok, 'password' => 'kratke']));
        Kernel::call('inviteAccept', ['token' => $tok, 'password' => 'Nove-heslo-123']);
        T::eq('nova@example.cz', \Sup\Core\Auth::user()['email'], 'po nastavení hesla přihlášena');
        T::err('NOT_FOUND', fn() => Kernel::call('inviteCheck', ['token' => $tok]), 'odkaz jen jednou');
        T::as('nova@example.cz', 'Nove-heslo-123');
        // znovu poslat pozvánku existujícímu uživateli (správce)
        T::as('admin@example.cz', 'Admin-heslo-1');
        $y = Kernel::call('userInvite', ['id' => $x['user']['id']]);
        T::ok($y['link'] !== $x['link']);
        T::ok((bool)Db::val("SELECT 1 FROM audit WHERE action = 'user.invite' AND target = ?", [$x['user']['id']]));
    },
    'PIN: změna označení a platnosti, relace přihlášených zařízení, PIN správy jen PINy časomíry' => function () {
        T::fresh();
        $r = zt_race();
        $now = time();
        $t = ['race_id' => $r['id'], 'valid_from' => $now - 60, 'valid_to' => $now + 3600];
        $tp = Kernel::call('pinCreate', $t + ['label' => 'Cíl', 'pin' => '1111']);
        $mp = Kernel::call('pinCreate', $t + ['label' => 'Správa', 'pin' => '2222', 'kind' => 'manage']);
        Kernel::call('pinUpdate', ['race_id' => $r['id'], 'id' => $tp['id'], 'label' => 'Cíl – Jana', 'valid_from' => $now - 60, 'valid_to' => $now + 7200]);
        T::eq(['Cíl – Jana', $now + 7200], [Db::val('SELECT label FROM pins WHERE id = ?', [$tp['id']]), (int)Db::val('SELECT valid_to FROM pins WHERE id = ?', [$tp['id']])]);
        T::err('VALIDATION', fn() => Kernel::call('pinUpdate', ['race_id' => $r['id'], 'id' => $tp['id'], 'label' => 'x', 'valid_from' => $now, 'valid_to' => $now - 1]));
        T::ok((bool)Db::val("SELECT 1 FROM audit WHERE action = 'pin.save' AND target = ?", [$tp['id']]));
        // PIN správy: jen PIN časomíry, ne déle než platí sám
        $_COOKIE = []; \Sup\Core\Auth::reset();
        $me = cz_pin($r['slug'], '2222', ['manage' => true]);
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $me['csrf'];
        Kernel::call('pinUpdate', ['race_id' => $r['id'], 'id' => $tp['id'], 'label' => 'Cíl', 'valid_from' => $now - 60, 'valid_to' => $now + 99999]);
        T::eq($now + 3600, (int)Db::val('SELECT valid_to FROM pins WHERE id = ?', [$tp['id']]));
        T::err('FORBIDDEN', fn() => Kernel::call('pinUpdate', ['race_id' => $r['id'], 'id' => $mp['id'], 'label' => 'x', 'valid_from' => $now, 'valid_to' => $now + 60]));
        // přihlášené zařízení PINu časomíry – relace se zkrátí
        T::as('admin@example.cz', 'Admin-heslo-1');
        Db::insert('sessions', ['id' => 'x' . bin2hex(random_bytes(8)), 'kind' => 'pin', 'user_id' => null, 'pin_id' => $tp['id'], 'race_id' => $r['id'], 'csrf' => 'c', 'created_at' => $now, 'seen_at' => $now, 'expires_at' => $now + 3600, 'ip' => '', 'ua' => '']);
        Kernel::call('pinUpdate', ['race_id' => $r['id'], 'id' => $tp['id'], 'label' => 'Cíl', 'valid_from' => $now - 60, 'valid_to' => $now + 600]);
        T::eq($now + 600, (int)Db::val("SELECT expires_at FROM sessions WHERE pin_id = ?", [$tp['id']]));
    },
    'Bodovací systém do Excelu a šablona – jde nahrát zpět' => function () {
        T::fresh();
        $id = Kernel::call('pointSystemSave', ['name' => 'Můj systém', 'tail' => 'zero', 'row' => [100, 80, 60, 50]])['id'];
        $x = Kernel::call('pointSystemExport', ['id' => $id]);
        T::eq('bodovani-muj-system.xlsx', $x['name']);
        $p = Kernel::call('pointSystemParse', ['file' => ['name' => $x['name'], 'data' => $x['data']]]);
        T::eq([100, 80, 60, 50], array_map('intval', $p['row']));
        $c = Kernel::call('pointSystemExport', ['id' => $id, 'format' => 'csv']);
        T::ok(str_contains(base64_decode($c['data']), 'Místo;Body'));
        $tp = Kernel::call('pointSystemTemplate', []);
        $p = Kernel::call('pointSystemParse', ['file' => ['name' => $tp['name'], 'data' => $tp['data']]]);
        T::eq(10, count($p['row']));
        T::eq([], $p['errors']);
    },
];
