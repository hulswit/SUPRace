<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Api\Schema;
use Sup\Core\Db;
use Sup\Core\Ulid;
use Sup\Domain\Org;

return [
    'ULID: formát, čas, monotónní v rámci ms' => function () {
        $a = Ulid::new(1_700_000_000_000);
        $b = Ulid::new(1_700_000_000_000);
        T::ok(Ulid::valid($a) && Ulid::valid($b));
        T::eq(1_700_000_000_000, Ulid::time($a));
        T::ok(strcmp($a, $b) < 0, 'stejná ms → rostoucí');
        T::ok(strcmp(Ulid::new(), $a) > 0);
        T::ok(!Ulid::valid('01ARZ3NDEKTSV4RRFFQ69G5FAI'), 'písmeno I není v abecedě');
    },
    'Schema: typy, povinnost, neznámá pole, převody' => function () {
        $s = ['n' => ['type' => 'int', 'min' => 1, 'max' => 9], 'e' => 'email', 'o' => ['type' => 'string', 'opt' => true, 'def' => 'x'],
            'l' => ['type' => 'array', 'of' => ['type' => 'enum', 'values' => ['a', 'b']]], 'd' => 'date?'];
        $r = Schema::check($s, ['n' => '5', 'e' => ' A@B.cz ', 'l' => ['a', 'b']]);
        T::eq(['n' => 5, 'e' => 'a@b.cz', 'o' => 'x', 'l' => ['a', 'b']], $r);
        $e = T::err('VALIDATION', fn() => Schema::check($s, ['n' => 10, 'e' => 'x', 'l' => ['c'], 'z' => 1, 'd' => '2026-02-30']));
        T::eq(['z', 'n', 'e', 'l', 'd'], array_keys($e->fields));
        T::err('VALIDATION', fn() => Schema::check(['s' => 'string'], ['s' => "a\x01b"]));
        T::eq('{ a: string; b?: number; c: ("x" | "y")[] }', Schema::tsObject(['a' => 'ulid', 'b' => 'int?', 'c' => ['type' => 'array', 'of' => ['type' => 'enum', 'values' => ['x', 'y']]]]));
    },
    'Kontrast: text na barvě organizace' => function () {
        T::eq('#ffffff', Org::inkOn('#111111'));
        T::eq('#111111', Org::inkOn('#ffe14d'));
        T::eq('#ffffff', Org::inkOn('#0e7490'));
    },
    'Před instalací jen status a install' => function () {
        T::fresh(false);
        $s = Kernel::call('status', []);
        T::eq(false, $s['installed']);
        T::err('NOT_INSTALLED', fn() => Kernel::call('login', ['email' => 'a@b.cz', 'password' => 'x']));
        T::err('VALIDATION', fn() => Kernel::call('install', ['org_name' => 'X', 'name' => 'Admin', 'email' => 'a@b.cz', 'password' => 'kratke']));
        T::ok(!is_file(DATA_DIR . '/config.json') || !\Sup\Core\Config::installed(), 'po chybě není nainstalováno');
    },
    'Instalace: správce, tajný klíč, migrace, podruhé nejde' => function () {
        T::fresh();
        T::eq(true, Kernel::call('status', [])['installed']);
        T::eq(64, strlen(\Sup\Core\Config::secret()));
        T::eq('admin', Db::val('SELECT role FROM users'));
        T::ok(str_starts_with((string)Db::val('SELECT pw_hash FROM users'), '$2y$') || str_starts_with((string)Db::val('SELECT pw_hash FROM users'), '$argon'), 'heslo jen jako hash');
        T::err('INSTALLED', fn() => Kernel::call('install', ['org_name' => 'X', 'name' => 'Admin', 'email' => 'b@b.cz', 'password' => 'Admin-heslo-1']));
        T::eq('001_zaklad', Db::val('SELECT name FROM migrations'));
    },
    'Relace: token jen jako hash, CSRF u zápisů' => function () {
        T::fresh();
        $tok = $_COOKIE[\Sup\Core\Auth::COOKIE];
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM sessions WHERE id = ?', [$tok]), 'token v DB není');
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM sessions WHERE id = ?', [hash('sha256', $tok)]));
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'spatny';
        T::err('CSRF', fn() => Kernel::call('meSave', ['name' => 'Jiný', 'lang' => 'cs']));
        T::ok(is_array(Kernel::call('usersList', [])), 'čtení bez CSRF jde');
    },
    'Role: pořadatel nesmí spravovat uživatele ani organizaci' => function () {
        T::fresh();
        Kernel::call('userSave', ['email' => 'olga@example.cz', 'name' => 'Olga', 'role' => 'organizer', 'password' => 'Olga-heslo-12']);
        T::as('olga@example.cz', 'Olga-heslo-12');
        T::err('FORBIDDEN', fn() => Kernel::call('usersList', []));
        T::err('FORBIDDEN', fn() => Kernel::call('orgSave', ['name' => 'X', 'color' => '#000000', 'langs' => []]));
        T::err('FORBIDDEN', fn() => Kernel::call('maintenance', ['on' => true]));
        Kernel::call('meSave', ['name' => 'Olga Nová', 'lang' => 'en']);
        T::eq('Olga Nová', Db::val('SELECT name FROM users WHERE email = ?', ['olga@example.cz']));
    },
    'Uživatelé: duplicita, sám sobě nesebere správce, vypnutí odhlásí' => function () {
        T::fresh();
        $o = Kernel::call('userSave', ['email' => 'olga@example.cz', 'name' => 'Olga', 'role' => 'organizer', 'password' => 'Olga-heslo-12']);
        $e = T::err('VALIDATION', fn() => Kernel::call('userSave', ['email' => 'OLGA@example.cz', 'name' => 'Xaver', 'role' => 'judge', 'password' => 'Jine-heslo-12']));
        T::ok(isset($e->fields['email']));
        $me = Db::val("SELECT id FROM users WHERE role = 'admin'");
        T::err('VALIDATION', fn() => Kernel::call('userSave', ['id' => $me, 'email' => 'admin@example.cz', 'name' => 'Admin', 'role' => 'organizer']));
        $adminCookie = $_COOKIE; $adminCsrf = $_SERVER['HTTP_X_CSRF_TOKEN'];
        T::as('olga@example.cz', 'Olga-heslo-12');
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM sessions WHERE user_id = ?', [$o['id']]));
        $_COOKIE = $adminCookie; $_SERVER['HTTP_X_CSRF_TOKEN'] = $adminCsrf; \Sup\Core\Auth::reset();
        Kernel::call('userSave', ['id' => $o['id'], 'email' => 'olga@example.cz', 'name' => 'Olga', 'role' => 'organizer', 'active' => false]);
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM sessions WHERE user_id = ?', [$o['id']]), 'vypnutý účet je odhlášený');
        $_COOKIE = []; \Sup\Core\Auth::reset();
        T::err('VALIDATION', fn() => Kernel::call('login', ['email' => 'olga@example.cz', 'password' => 'Olga-heslo-12']));
    },
    'Přihlášení: limit pokusů' => function () {
        T::fresh();
        $_COOKIE = []; \Sup\Core\Auth::reset();
        for ($i = 0; $i < 8; $i++) T::err('VALIDATION', fn() => Kernel::call('login', ['email' => 'admin@example.cz', 'password' => 'spatne']));
        T::err('RATE', fn() => Kernel::call('login', ['email' => 'admin@example.cz', 'password' => 'Admin-heslo-1']));
    },
    'Údržba: zápisy stojí, správce ji vypne' => function () {
        T::fresh();
        Kernel::call('maintenance', ['on' => true]);
        T::err('MAINTENANCE', fn() => Kernel::call('meSave', ['name' => 'X Y', 'lang' => 'cs']));
        T::eq(true, Kernel::call('status', [])['maintenance']);
        Kernel::call('maintenance', ['on' => false]);
        Kernel::call('meSave', ['name' => 'X Y', 'lang' => 'cs']);
    },
    'Audit: hesla se nezapisují' => function () {
        T::fresh();
        Kernel::call('userSave', ['email' => 'olga@example.cz', 'name' => 'Olga', 'role' => 'organizer', 'password' => 'Olga-heslo-12']);
        $o = Db::val('SELECT id FROM users WHERE email = ?', ['olga@example.cz']);
        Kernel::call('userSave', ['id' => $o, 'email' => 'olga@example.cz', 'name' => 'Olga', 'role' => 'judge', 'password' => 'Nove-heslo-123']);
        $all = implode("\n", array_column(Db::all('SELECT data FROM audit'), 'data'));
        T::ok(!str_contains($all, 'Olga-heslo') && !str_contains($all, 'Nove-heslo'), 'heslo v auditu');
        T::eq(['user.save', 'user.new', 'install'], array_column(Kernel::call('auditList', [])['items'], 'action'));
    },
    'Zámek offline: zápis do zamčeného závodu jen ze zařízení se zámkem' => function () {
        T::fresh();
        $rid = Ulid::new();
        Db::insert('races', ['id' => $rid, 'slug' => 'test', 'name' => 'Test', 'date_from' => '2027-06-01', 'created_at' => time(), 'updated_at' => time(), 'lock_device' => 'NOTEBOOK']);
        Db::insert('user_races', ['user_id' => \Sup\Core\Auth::user()['id'], 'race_id' => $rid]);
        // dočasná funkce se zápisem do závodu
        $ref = new ReflectionProperty(Kernel::class, 'fns');
        $fns = Kernel::fns();
        $fns['_t'] = ['auth' => 'race', 'write' => true, 'args' => ['race_id' => 'ulid'], 'ret' => 'null', 'pre' => false, 'run' => fn() => null];
        $ref->setValue(null, $fns);
        T::err('OFFLINE', fn() => Kernel::call('_t', ['race_id' => $rid]));
        $_SERVER['HTTP_X_DEVICE'] = 'NOTEBOOK';
        Kernel::call('_t', ['race_id' => $rid]);
        T::eq(1, (int)Db::val('SELECT rev FROM races WHERE id = ?', [$rid]), 'rev závodu se zvýší');
        Kernel::reset();
    },
];
