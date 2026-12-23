<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Ops\DataDir;

/** Falešná instalace: <tmp>/web/app-root/data (= data uvnitř aplikace) s nainstalovanou databází. */
function dd_setup(): array
{
    $base = sys_get_temp_dir() . '/sup2-dd-' . bin2hex(random_bytes(3));
    $root = "$base/web/sup";
    $from = "$root/data";
    mkdir($from, 0770, true);
    T::fresh();
    // přesunout čistou instalaci testu do „data/ uvnitř aplikace“
    Db::pdo()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    foreach (glob(DATA_DIR . '/*') as $f) copy($f, $from . '/' . basename($f));
    Db::use("$from/sup.sqlite");
    Kernel::call('meSave', ['name' => 'Admin Přesun', 'lang' => 'cs']);
    file_put_contents("$from/import-v1.sqlite", str_repeat('x', 3000));
    return [$base, $root, $from];
}
function dd_rm(string $d): void { foreach (array_diff(scandir($d) ?: [], ['.', '..']) as $f) { is_dir("$d/$f") ? dd_rm("$d/$f") : unlink("$d/$f"); } @rmdir($d); }

return [
    'Kontrola cíle: cesta, mimo aplikaci, zápis, neprázdná složka' => function () {
        [$base, $root, $from] = dd_setup();
        T::ok(!DataDir::checkOk(DataDir::check('relativni/cesta', $root, $from)));
        $in = DataDir::check("$root/jinde", $root, $from);
        T::eq(false, $in[1]['ok'], 'uvnitř aplikace');
        T::ok(DataDir::checkOk(DataDir::check("$base/web/sup-data-v2", $root, $from)));
        mkdir("$base/plna"); file_put_contents("$base/plna/x", '1');
        T::ok(!DataDir::checkOk(DataDir::check("$base/plna", $root, $from)), 'neprázdná');
        T::ok(!DataDir::checkOk(DataDir::check('/neexistuje/hluboko/x', $root, $from)), 'nelze zapisovat');
        dd_rm($base);
    },
    'Přesun do sup-data-v2 vedle aplikace: databáze, soubory, značka, stará složka, bootstrap ji najde' => function () {
        [$base, $root, $from] = dd_setup();
        $t = "$base/web/sup-data-v2";
        $r = DataDir::move($t, 'test', $root, $from, 'inside');
        T::eq(DataDir::norm($t), $r['target']);
        T::eq(false, $r['pointer']);
        T::ok(is_file("$t/sup.sqlite") && is_file("$t/config.json") && is_file("$t/import-v1.sqlite") && is_file("$t/.sup-data") && is_file("$t/.htaccess"));
        T::ok(!is_file("$t/maintenance.json"), 'údržba v nové složce není');
        T::ok(!is_dir($from) && is_dir("$root/" . $r['old']), 'stará složka přejmenovaná');
        T::eq([$t, 'sibling'], sup_data_dir($root, null));
        $n = new PDO('sqlite:' . $t . '/sup.sqlite');
        T::eq('Admin Přesun', $n->query('SELECT name FROM users')->fetchColumn());
        T::eq('ops.data_moved', $n->query('SELECT action FROM audit ORDER BY id DESC LIMIT 1')->fetchColumn());
        T::eq(1, count(DataDir::olds($root)));
        Db::use("$t/sup.sqlite");
        DataDir::deleteOld($r['old'], $root);
        T::eq(0, count(DataDir::olds($root)));
        dd_rm($base);
    },
    'Přesun jinam zapíše data-path.php; neplatný cíl nic nezmění' => function () {
        [$base, $root, $from] = dd_setup();
        mkdir("$base/plna"); file_put_contents("$base/plna/x", '1');
        T::err('VALIDATION', fn() => DataDir::move("$base/plna", 'test', $root, $from, 'inside'));
        T::ok(is_file("$from/sup.sqlite") && !is_file("$from/maintenance.json") && !is_file("$root/data-path.php"), 'nic se nezměnilo');
        $t = "$base/jinde/data";
        mkdir("$base/jinde");
        $r = DataDir::move($t, 'test', $root, $from, 'inside');
        T::eq(true, $r['pointer']);
        T::eq([DataDir::norm($t), 'path'], sup_data_dir($root, null));
        T::err('VALIDATION', fn() => DataDir::move("$base/dalsi", 'test', $root, $t, 'path'));
        dd_rm($base);
    },
    'API: přesun jen správce a s potvrzením' => function () {
        T::fresh();
        T::err('VALIDATION', fn() => Kernel::call('dataMove', ['target' => '/tmp/x', 'confirm' => 'ano']));
        T::eq('env', Kernel::call('dataInfo', [])['loc']);
        T::err('VALIDATION', fn() => Kernel::call('dataMove', ['target' => '/tmp/x', 'confirm' => 'přesunout']));   // data nejsou uvnitř aplikace
        Kernel::call('userSave', ['email' => 'olga@example.cz', 'name' => 'Olga', 'role' => 'organizer', 'password' => 'Olga-heslo-12']);
        T::as('olga@example.cz', 'Olga-heslo-12');
        T::err('FORBIDDEN', fn() => Kernel::call('dataInfo', []));
    },
];
