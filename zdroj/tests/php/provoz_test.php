<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\Maintenance;
use Sup\Ops\Backup;
use Sup\Ops\Cron;

function pv_race(string $name): array
{
    return Kernel::call('raceCreate', ['name' => $name, 'date_from' => '2027-05-01', 'status' => 'reg', 'events' => ['L']]);
}

return [
    'Zálohy: vytvoření, seznam, rotace, obnova (přihlášení zůstanou), novější záloha se odmítne' => function () {
        T::fresh();
        pv_race('Před zálohou');
        $b = Kernel::call('backupCreate', []);
        T::eq('rucni', $b['kind']);
        T::ok(is_file(Backup::dir() . '/' . $b['name']) && $b['size'] > 0);
        T::ok(is_file(Backup::dir() . '/.htaccess'), 'složka záloh chráněná');
        pv_race('Po záloze');
        T::eq(2, (int)Db::val('SELECT COUNT(*) FROM races'));
        T::err('VALIDATION', fn() => Kernel::call('backupRestore', ['name' => $b['name'], 'confirm' => 'ano']));
        T::err('VALIDATION', fn() => Kernel::call('backupRestore', ['name' => '../sup.sqlite', 'confirm' => 'OBNOVIT']));
        $r = Kernel::call('backupRestore', ['name' => $b['name'], 'confirm' => 'OBNOVIT']);
        T::eq(false, $r['relogin'], 'kdo obnovuje, zůstane přihlášený');
        T::eq(['Před zálohou'], array_column(Db::all('SELECT name FROM races'), 'name'));
        T::ok(str_contains($r['before'], 'pred-obnovou'));
        T::eq(1, (int)Db::val("SELECT COUNT(*) FROM audit WHERE action = 'backup.restore'"));
        Kernel::call('status', []);   // aplikace dál běží
        // rotace automatických
        for ($i = 0; $i < 4; $i++) Backup::create('auto');
        T::eq(2, Backup::rotate(2));
        T::eq(2, count(array_filter(Backup::list(), fn($x) => $x['kind'] === 'auto')));
        // záloha z novější verze (migrace, kterou aplikace nezná)
        Db::insert('migrations', ['name' => '999_budoucnost', 'at' => time()]);
        $nb = Backup::create('rucni');
        Db::exec("DELETE FROM migrations WHERE name = '999_budoucnost'");
        T::err('VALIDATION', fn() => Kernel::call('backupRestore', ['name' => $nb['name'], 'confirm' => 'OBNOVIT']));
        Kernel::call('backupDelete', ['name' => $nb['name']]);
        T::ok(!is_file(Backup::dir() . '/' . $nb['name']));
    },
    'Záloha před migrací: jen u živé databáze s daty' => function () {
        T::fresh();
        T::eq(0, count(Backup::list()), 'čerstvá instalace bez zálohy');
        Db::exec("DELETE FROM migrations WHERE name = '010_provoz'");
        Db::exec('DROP TABLE cron_runs');
        T::eq(['010_provoz'], Db::migrate());
        T::eq(['pred-migraci'], array_column(Backup::list(), 'kind'));
    },
    'Plánované úlohy: denní běh se zálohou a archivací, nastavení, klíč, údržba je zastaví' => function () {
        T::fresh();
        $old = Kernel::call('raceCreate', ['name' => 'Loňský', 'date_from' => '2020-05-01', 'status' => 'done', 'events' => ['L']]);
        T::err('VALIDATION', fn() => Kernel::call('opsSave', ['backup_auto' => true, 'cron_lazy' => true, 'backup_keep' => 0, 'auto_archive_days' => 30]));
        Kernel::call('opsSave', ['backup_auto' => true, 'cron_lazy' => false, 'backup_keep' => 3, 'auto_archive_days' => 30]);
        T::eq(['backup_auto' => true, 'backup_keep' => 3, 'auto_archive_days' => 30, 'cron_lazy' => false, 'notif_daily_hour' => 18], Cron::settings());
        $r = Kernel::call('cronRun', ['daily' => true]);
        T::eq(true, $r['ok'], json_encode($r['report'], JSON_UNESCAPED_UNICODE));
        T::eq(['cleanup', 'notify', 'series', 'seeding', 'archive', 'backup', 'logs', 'optimize'], array_keys((array)$r['report']));
        T::eq('archive', Db::val('SELECT status FROM races WHERE id = ?', [$old['id']]));
        T::eq(['auto'], array_column(Backup::list(), 'kind'));
        // bez vynucení a krátce po denním běhu jen průběžné úlohy
        $r2 = Cron::run('cli');
        T::eq(false, $r2['daily']);
        T::eq(['cleanup', 'notify'], array_keys($r2['report']));
        $st = Kernel::call('opsState', []);
        T::eq(2, count($st['cron']['runs']));
        T::ok(str_contains($st['cron']['url'], 'cron.php?key=' . Cron::key()));
        T::eq(24, strlen(Cron::key()));
        T::eq(APP_VERSION, $st['app']['version']);
        T::eq($st['app']['schema_latest'], $st['app']['schema']);
        Maintenance::set(true, 'test');
        T::eq('maintenance', Cron::run('cli')['skipped']);
        Maintenance::set(false);
        // náhradní spouštění: vypnuté nastavením
        Config::set('cron_last', 0);
        T::eq(false, Cron::lazyDue());
    },
    'Údržba: záloha při zapnutí, varování, prodloužení, kontrola a ukončení, automatický konec' => function () {
        T::fresh();
        Kernel::call('raceCreate', ['name' => 'Dnešní', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['L']]);
        $e = T::err('CONFLICT', fn() => Kernel::call('maintStart', ['eta' => 30]));
        T::ok(count($e->extra['warnings']) === 1, 'varování: závod dnes');
        $st = Kernel::call('maintStart', ['eta' => 20, 'force' => true]);
        T::eq(true, $st['active']);
        T::ok(str_contains($st['backup'], 'pred-udrzbou'));
        T::err('MAINTENANCE', fn() => pv_race('Během údržby'));
        $st2 = Kernel::call('maintExtend', ['min' => 30]);
        T::eq($st['until'] + 1800, $st2['until']);
        // nová chyba v logu → kontrola neprojde, údržba běží dál
        file_put_contents(DATA_DIR . '/error.log', date('c') . " test: chyba\n", FILE_APPEND);
        $f = Kernel::call('maintFinish', []);
        T::eq([false, false], [$f['ok'], $f['off']]);
        T::eq(true, Maintenance::on());
        $f2 = Kernel::call('maintFinish', ['force' => true]);
        T::eq(true, $f2['off']);
        T::eq(false, Maintenance::on());
        // pojistka: po automatickém konci údržba neběží, stav ukáže „skončila automaticky“
        Maintenance::set(true, 'test');
        $d = json_decode(file_get_contents(DATA_DIR . '/maintenance.json'), true);
        $d['until'] = time() - 5;
        file_put_contents(DATA_DIR . '/maintenance.json', json_encode($d));
        T::eq(false, Maintenance::on());
        T::eq(true, Maintenance::state()['expired']);
        pv_race('Po automatickém konci');
        Kernel::call('logClear', []);
        clearstatcache();
        T::eq(0, filesize(DATA_DIR . '/error.log'));
    },
    'Provoz jen pro správce; export záznamu změn' => function () {
        T::fresh();
        $o = Kernel::call('userSave', ['email' => 'olga@example.cz', 'name' => 'Olga', 'role' => 'organizer', 'password' => 'Olga-heslo-12']);
        $x = Kernel::call('auditExport', ['format' => 'csv']);
        $csv = base64_decode($x['data']);
        T::ok(str_contains($csv, 'user.new') && str_contains($csv, ';Admin;') && str_contains($csv, 'Nový uživatel'));
        T::ok(!str_contains($csv, 'Olga-heslo'), 'bez hesel');
        T::as('olga@example.cz', 'Olga-heslo-12');
        foreach (['opsState', 'auditExport'] as $fn) T::err('FORBIDDEN', fn() => Kernel::call($fn, []));
        T::err('FORBIDDEN', fn() => Kernel::call('backupCreate', []));
    },
    'Údržba: zastaralé ikony aplikace se při ukončení smažou (2.8.9)' => function () {
        $dir = ROOT_DIR . '/public/assets/icons';
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        file_put_contents("$dir/icon-192.png", 'x'); file_put_contents("$dir/icon-8.png", 'x');
        $keep = is_file("$dir/timing-192.png");
        $gone = \Sup\Core\Maintenance::cleanup();
        T::ok(in_array('assets/icons/icon-192.png', $gone, true) && in_array('assets/icons/icon-8.png', $gone, true), 'smazané');
        T::ok(!is_file("$dir/icon-8.png"));
        T::eq($keep, is_file("$dir/timing-192.png"), 'nové ikony zůstanou');
    },
];
