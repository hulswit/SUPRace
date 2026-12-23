<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Domain\Notify;
use Sup\Domain\NotifyDaily;

/** Upozornění účtu: titulky (v pořadí). */
function sm_titles(string $owner, string $id, ?string $kind = null): array
{
    return array_column(Db::all('SELECT title FROM notifs WHERE owner = ? AND owner_id = ?' . ($kind ? ' AND kind = ?' : '') . ' ORDER BY id', $kind ? [$owner, $id, $kind] : [$owner, $id]), 'title');
}
function sm_body(string $owner, string $id, string $kind): string
{
    return (string)Db::val('SELECT body FROM notifs WHERE owner = ? AND owner_id = ? AND kind = ? ORDER BY id DESC LIMIT 1', [$owner, $id, $kind]);
}
function sm_set(string $raceId, array $set): void
{
    $s = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$raceId]), true);
    Db::exec('UPDATE races SET settings = ? WHERE id = ?', [json_encode(array_merge($s, $set)), $raceId]);
}

return [
    'Denní souhrny (2.9.7): pořadateli souhrn přihlášek, uzávěrka zítra a proběhla, kontrola den před závodem; jednou denně od hodiny' => function () {
        uc_setup();
        $r = uc_race('Souhrnový závod');
        $admin = (string)Db::val("SELECT id FROM users WHERE email = 'admin@example.cz'");
        $cat = array_column($r['categories'], 'id', 'name');
        Config::set('notif_digest_last', time() - 3600);
        foreach (['Anna', 'Běla'] as $n) Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => $n, 'last_name' => 'Souhrnná', 'gender' => 'F', 'birth_year' => 1990],
            'category_id' => $cat['Open – Ženy'], 'events' => ['S'], 'pay_method' => 'online']);
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]);
        $now = time();
        T::eq(1, NotifyDaily::digest($race, Notify::orgs($r['id']), $now - 3600, $now));
        T::eq(['Přihlášky za den: Souhrnový závod'], sm_titles('user', $admin, 'digest'));
        T::ok(str_contains(sm_body('user', $admin, 'digest'), 'Nové přihlášky: 2 (Souhrnná Anna, Souhrnná Běla) · odhlášky: 0 · celkem 2 · nezaplaceno: 2'), sm_body('user', $admin, 'digest'));
        T::eq(0, NotifyDaily::digest($race, Notify::orgs($r['id']), $now - 3600, $now), 'jednou za den');
        T::eq(0, NotifyDaily::digest($race, Notify::orgs($r['id']), $now + 10, $now + 86400), 'bez změn nic');
        // uzávěrka zítra
        sm_set($r['id'], ['reg_until' => date('Y-m-d\TH:i', $now + 20 * 3600)]);
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]);
        T::eq(1, NotifyDaily::deadline($race, Notify::orgs($r['id']), $now));
        T::ok(str_contains(sm_body('user', $admin, 'deadline'), 'Přihlášeno: 2, nezaplaceno: 2'));
        // uzávěrka proběhla (okamžitě v cronu, jednou)
        sm_set($r['id'], ['reg_until' => date('Y-m-d\TH:i', $now - 3600)]);
        T::eq(1, Notify::deadlinePassed());
        T::eq(0, Notify::deadlinePassed());
        T::eq('Přihlášky uzavřeny: Souhrnový závod', sm_titles('user', $admin, 'deadline')[1]);
        T::ok(str_contains(sm_body('user', $admin, 'deadline'), 'přihlášeno 2 (online 0) · nezaplaceno 2'));
        // kontrola den před závodem: čísla, platby, PIN, správce údajů
        Db::exec('UPDATE races SET date_from = ? WHERE id = ?', [date('Y-m-d', $now + 86400), $r['id']]);
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]);
        T::eq(1, NotifyDaily::checklist($race, Notify::orgs($r['id']), $now));
        $b = sm_body('user', $admin, 'checklist');
        foreach (['správce osobních údajů', 'bez startovního čísla: 2', 'nezaplaceno: 2', 'PIN časomíry platný v den závodu', 'přihlášeno 2'] as $x) T::ok(str_contains($b, $x), "$x – $b");
        // anglicky podle jazyka uživatele
        Db::exec("UPDATE users SET lang = 'en' WHERE id = ?", [$admin]);
        Db::exec("DELETE FROM notifs");
        T::eq(1, NotifyDaily::checklist($race, Notify::orgs($r['id']), $now));
        T::ok(str_starts_with(sm_titles('user', $admin)[0], 'Race tomorrow:'));
        // spouštění: jednou denně od hodiny
        Kernel::call('opsSave', ['backup_auto' => true, 'cron_lazy' => true, 'backup_keep' => 14, 'auto_archive_days' => 0, 'notif_daily_hour' => 6]);
        T::eq(6, NotifyDaily::hour());
        Config::set('notif_daily_day', '');
        $at = strtotime(date('Y-m-d') . ' 07:00');
        T::ok(NotifyDaily::due($at) && !NotifyDaily::due(strtotime(date('Y-m-d') . ' 05:00')));
        NotifyDaily::run($at);
        T::ok(!NotifyDaily::due($at), 'dnes už ne');
        T::err('VALIDATION', fn() => Kernel::call('opsSave', ['backup_auto' => true, 'cron_lazy' => true, 'backup_keep' => 14, 'auto_archive_days' => 0, 'notif_daily_hour' => 24]));
    },

    'Trenér a správce (2.9.7): druhy jen pro roli; žádosti správcům; trenérům nový závod, uzávěrka, zaplacený klub, výsledky klubu; chyby v logu' => function () {
        $r = tr_setup();
        $admin = (string)Db::val("SELECT id FROM users WHERE email = 'admin@example.cz'");
        T::ok(in_array('admin_req', array_column(Notify::kinds('user', 'cs', $admin), 'key'), true), 'správce vidí druhy správce');
        $v = tr_coach();
        $acc = (string)Db::val("SELECT id FROM racer_accounts WHERE email = 'trener@example.cz'");
        T::ok(!in_array('club', array_column(Kernel::call('racerNotifState', [])['kinds'], 'key'), true), 'bez role trenéra druh club není');
        Kernel::call('racerCoachRequest', ['club' => 'JBC', 'note' => 'mládež']);
        T::eq(['Žádost o roli trenéra: JBC'], sm_titles('user', $admin, 'admin_req'));
        T::ok(str_contains(sm_body('user', $admin, 'admin_req'), 'Tomáš Trenér <trener@example.cz> – mládež'), sm_body('user', $admin, 'admin_req'));
        Kernel::call('racerChange', ['field' => 'birth_year', 'value' => '1976', 'note' => '']);
        T::ok(str_contains(sm_body('user', $admin, 'admin_req'), 'ročník: 1975 → 1976'), sm_body('user', $admin, 'admin_req'));
        $rc = $_COOKIE;
        uc_admin();
        Kernel::call('coachResolve', ['id' => (string)Db::val("SELECT id FROM club_coaches WHERE status = 'open'"), 'ok' => true]);
        $_COOKIE = $rc; \Sup\Core\Auth::reset();
        uc_racer_csrf($v);
        T::ok(in_array('club', array_column(Kernel::call('racerNotifState', [])['kinds'], 'key'), true), 'trenér vidí druh club');
        T::ok(!in_array('admin_req', array_column(Kernel::call('racerNotifState', [])['kinds'], 'key'), true));
        uc_admin();
        // uzávěrka do 3 dnů – počet přihlášených z klubu (Eva Sama je v JBC)
        sm_set($r['id'], ['reg_until' => date('Y-m-d\TH:i', time() + 2 * 86400)]);
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]);
        T::eq(1, NotifyDaily::coachDeadline($race, time()));
        T::ok(str_contains(sm_body('racer', $acc, 'club'), 'Zatím přihlášeno – JBC: 1.'), sm_body('racer', $acc, 'club'));
        // zaplacený klub: po zaplacení poslední přihlášky klubu
        $eid = (string)Db::val('SELECT id FROM entries WHERE race_id = ?', [$r['id']]);
        Kernel::call('entriesBulk', ['race_id' => $r['id'], 'ids' => [$eid], 'action' => 'paid']);
        T::eq('Klub zaplacen: Klubový závod', sm_titles('racer', $acc, 'club')[1] ?? '');
        T::ok(str_contains(sm_body('racer', $acc, 'club'), 'přihlášek: 1, celkem 400 Kč'), sm_body('racer', $acc, 'club'));
        // nový závod s otevřenými přihláškami → trenérům
        Config::set('notif_new_init', 1);
        uc_race('Nový závod pro kluby');
        Notify::newRaces();
        T::ok(in_array('Nový závod: Nový závod pro kluby', sm_titles('racer', $acc, 'club'), true));
        // chyby v logu → správcům (jen nové řádky)
        Config::set('notif_err_off', 0);
        @unlink(DATA_DIR . '/error.log');
        T::eq(0, NotifyDaily::errors(time()));
        file_put_contents(DATA_DIR . '/error.log', date('c') . " x: první\n" . date('c') . " y: druhá chyba\n");
        T::eq(1, NotifyDaily::errors(time()));
        T::eq(['Nové chyby v logu: 2'], sm_titles('user', $admin, 'admin_ops'));
        T::ok(str_contains(sm_body('user', $admin, 'admin_ops'), 'y: druhá chyba'));
        T::eq(0, NotifyDaily::errors(time() + 86400), 'žádné nové řádky');
        // týdenní souhrn jen v pondělí
        $mon = strtotime('monday this week 19:00');
        T::eq(0, NotifyDaily::weekly($mon + 86400));
        // úkoly rozcestníku: závod bez pořadatele
        Db::exec('DELETE FROM user_races WHERE race_id = ?', [$r['id']]);
        T::eq(1, NotifyDaily::weekly($mon));
        T::ok(str_contains(sm_body('user', $admin, 'admin_week'), 'Závody bez pořadatele: '));
        unlink(DATA_DIR . '/error.log');
    },

    'Výsledky klubu (2.9.7): po konečných výsledcích trenérům souhrn klubu se stupni' => function () {
        $r = tr_setup();
        $v = tr_coach();
        Kernel::call('racerCoachRequest', ['club' => 'JBC']);
        uc_admin();
        Kernel::call('coachResolve', ['id' => (string)Db::val("SELECT id FROM club_coaches WHERE status = 'open'"), 'ok' => true]);
        $acc = (string)Db::val("SELECT id FROM racer_accounts WHERE email = 'trener@example.cz'");
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]);
        $eid = (string)Db::val('SELECT id FROM entries WHERE race_id = ?', [$r['id']]);
        // klubové výsledky přímo (jeden řádek, 1. místo ve sprintu)
        $m = new ReflectionMethod(Notify::class, 'clubResults');
        T::eq(1, $m->invoke(null, $race, [$eid => [['Sprint', '1.', '']]]));
        T::eq(['Výsledky klubu JBC: Klubový závod'], sm_titles('racer', $acc, 'club'));
        T::ok(str_contains(sm_body('racer', $acc, 'club'), '1 závodníků · na stupních: Sama Eva Sprint 1.'), sm_body('racer', $acc, 'club'));
        T::eq(0, $m->invoke(null, $race, [$eid => [['Sprint', '1.', '']]]), 'jednou');
    },
];
