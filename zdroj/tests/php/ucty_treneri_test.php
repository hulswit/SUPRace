<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Domain\ImportV1;

/** Závod s přihláškami, klub JBC se dvěma členy (Adam s e-mailem), Eva přihlášená sama přes web. */
function tr_setup(bool $online = true): array
{
    uc_setup();
    $r = uc_race('Klubový závod');
    if (!$online) { $s = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r['id']]), true); $s['reg_online'] = false; Db::exec('UPDATE races SET settings = ? WHERE id = ?', [json_encode($s), $r['id']]); }
    $cat = array_column($r['categories'], 'id', 'name');
    foreach ([['Adam', 'M', 1990, 'adam@jbc.cz'], ['Bára', 'F', 1995, '']] as [$n, $g, $y, $m])
        Kernel::call('personSave', ['id' => \Sup\Domain\Persons::save(null, ['first_name' => $n, 'last_name' => 'Klubová', 'gender' => $g, 'birth_year' => $y, 'club' => 'JBC', 'email' => $m], 'admin'),
            'first_name' => $n, 'last_name' => 'Klubová', 'gender' => $g, 'birth_year' => $y, 'club' => 'JBC', 'email' => $m]);
    Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Eva', 'last_name' => 'Sama', 'gender' => 'F', 'birth_year' => 1992, 'club' => 'JBC'],
        'category_id' => $cat['Open – Ženy'], 'events' => ['S']]);
    Db::exec("UPDATE entries SET source = 'web' WHERE race_id = ?", [$r['id']]);
    return $r;
}
/** Účet závodníka trenéra (založený a potvrzený), přihlášený na veřejném webu. */
function tr_coach(string $email = 'trener@example.cz'): array
{
    uc_public();
    Kernel::call('racerSignup', ['first_name' => 'Tomáš', 'last_name' => 'Trenér', 'birth_year' => 1975, 'gender' => 'M', 'email' => $email, 'password' => 'Trener-heslo-1', 'password2' => 'Trener-heslo-1', 'consent_gdpr' => true]);
    $v = Kernel::call('racerVerify', ['token' => uc_mail()[3]]);
    uc_racer_csrf($v);
    return $v;
}

return [
    'Trenér (2.9.2): žádost, schválení, Můj klub – přihlášení členů i nového závodníka, společný VS, úpravy jen vlastních přihlášek, výsledky' => function () {
        $r = tr_setup();
        tr_coach();
        T::err('VALIDATION', fn() => Kernel::call('racerCoachRequest', ['club' => 'Neexistující klub']));
        $c = Kernel::call('racerCoachRequest', ['club' => 'jbc', 'note' => 'trénuji mládež']);
        T::eq([[], 'open', 'JBC'], [$c['clubs'], $c['requests'][0]['status'], $c['requests'][0]['club']]);
        T::err('VALIDATION', fn() => Kernel::call('racerCoachRequest', ['club' => 'JBC']), 'už čeká');
        T::ok(str_contains(uc_mail()[1], 'Žádost o roli správce klubu'), 'e-mail správci');
        uc_admin();
        $l = Kernel::call('coachesList', []);
        T::eq(['JBC', 'trener@example.cz', 'Trenér Tomáš'], [$l['open'][0]['club'], $l['open'][0]['email'], $l['open'][0]['person']]);
        T::err('VALIDATION', fn() => Kernel::call('coachResolve', ['id' => $l['open'][0]['id'], 'ok' => false]), 'zamítnutí s důvodem');
        Kernel::call('coachResolve', ['id' => $l['open'][0]['id'], 'ok' => true]);
        T::ok(str_contains(uc_mail()[2], 'ucet.php#/klub'));
        uc_public();
        uc_racer_csrf(Kernel::call('racerLogin', ['email' => 'trener@example.cz', 'password' => 'Trener-heslo-1']));
        $c = Kernel::call('racerClub', []);
        T::eq('JBC', $c['club']['name']);
        $cid = $c['club']['id'];
        T::eq([$r['id']], array_column($c['races'], 'id'));
        $race = $c['races'][0];
        T::eq([['Sama Eva'], false], [array_column($race['entries'], 'name'), $race['entries'][0]['can_edit']], 'přihláška podaná sama – jen ke čtení');
        $ro = Kernel::call('racerClubRoster', ['club_id' => $cid, 'race_id' => $r['id']]);
        T::eq(['Klubová', 'Klubová', 'Sama'], array_column($ro['persons'], 'last_name'));
        T::ok(!str_contains(json_encode($ro), '@'), 'bez kontaktů');
        $pid = array_column($ro['persons'], 'id', 'first_name');
        // přihlášení: dva členové + nový závodník; Eva už je přihlášená
        T::err('VALIDATION', fn() => Kernel::call('racerClubEnter', ['club_id' => $cid, 'race_id' => $r['id'], 'pay' => 'online', 'items' => [['person_id' => $pid['Eva'], 'code' => 'Open', 'events' => ['S']]]]));
        $res = Kernel::call('racerClubEnter', ['club_id' => $cid, 'race_id' => $r['id'], 'pay' => 'online', 'consent' => true, 'items' => [
            ['person_id' => $pid['Adam'], 'code' => 'Open', 'events' => ['S', 'L']], ['person_id' => $pid['Bára'], 'code' => 'Open', 'events' => ['L']],
            ['new' => ['first_name' => 'Cyril', 'last_name' => 'Nový', 'gender' => 'M', 'birth_year' => 2015], 'code' => 'Děti', 'events' => ['S']]]]);
        T::eq(3, $res['done']['count']);
        $vs = $res['done']['vs'];
        T::ok($vs !== '');
        T::ok(str_contains(uc_mail()[2], 'JBC (Tomáš Trenér) vás přihlásil') || str_contains(file_get_contents(DATA_DIR . '/mail.log'), 'vás přihlásil'), 'e-mail závodníkovi');
        T::eq('JBC', (string)Db::val("SELECT c.name FROM persons p JOIN clubs c ON c.id = p.club_id WHERE p.first_name = 'Cyril'"), 'nový závodník v klubu');
        T::eq(3, (int)Db::val("SELECT COUNT(*) FROM entries WHERE race_id = ? AND source = 'club' AND vs = ? AND via LIKE 'trenér Tomáš Trenér%'", [$r['id'], $vs]));
        T::eq('r:', substr((string)Db::val("SELECT actor FROM audit WHERE action = 'entry.club'"), 0, 2));
        $race = $res['club']['races'][0];
        T::eq(1, count($race['pays']));
        T::eq([2, 800.0], [$race['pays'][0]['count'], (float)$race['pays'][0]['due']], 'Adam a Bára po 400, Děti bez ceny v ceníku');
        $adam = array_values(array_filter($race['entries'], fn($e) => $e['name'] === 'Klubová Adam'))[0];
        T::eq([true, ['S', 'L']], [$adam['can_edit'], $adam['events']]);
        // úpravy
        Kernel::call('racerClubEntry', ['club_id' => $cid, 'id' => $adam['id'], 'set' => ['events' => ['L']]]);
        $c = Kernel::call('racerClubEntry', ['club_id' => $cid, 'id' => $adam['id'], 'set' => ['off' => true]]);
        T::eq('cancelled', (string)Db::val('SELECT status FROM entries WHERE id = ?', [$adam['id']]));
        T::ok(str_contains(uc_mail()[1], 'Odhlášení'), 'e-mail o odhlášení');
        $eva = array_values(array_filter($c['races'][0]['entries'], fn($e) => $e['name'] === 'Sama Eva'))[0];
        T::err('FORBIDDEN', fn() => Kernel::call('racerClubEntry', ['club_id' => $cid, 'id' => $eva['id'], 'set' => ['off' => true]]), 'cizí přihláška');
        // výsledky klubu (zatím žádné)
        T::eq(0, Kernel::call('racerClubResults', ['club_id' => $cid])['stats']['starts']);
        // jiný účet bez role
        tr_coach('jiny@example.cz');
        T::err('FORBIDDEN', fn() => Kernel::call('racerClubRoster', ['club_id' => $cid, 'race_id' => $r['id']]));
        // odebrání role
        uc_admin();
        Kernel::call('coachRevoke', ['id' => Kernel::call('coachesList', [])['active'][0]['id']]);
        uc_public();
        uc_racer_csrf(Kernel::call('racerLogin', ['email' => 'trener@example.cz', 'password' => 'Trener-heslo-1']));
        T::eq([], Kernel::call('racerClub', [])['clubs']);
    },

    'Odkaz pro klub (2.9.2): pořadatel vytvoří, klub přihlašuje i bez online přihlášky, zrušení, uzávěrka' => function () {
        $r = tr_setup(false);
        $l = Kernel::call('clubLinkCreate', ['race_id' => $r['id'], 'club' => 'jbc']);
        T::ok(preg_match('~klub\.php\?k=([a-f0-9]{48})$~', $l['url'], $m) === 1);
        $k = $m[1];
        T::ok(!str_contains(json_encode(Db::all('SELECT * FROM club_links')), $k), 'v databázi jen otisk');
        uc_public();
        $g = Kernel::call('clubLinkGet', ['k' => $k]);
        T::eq(['JBC', true], [$g['club'], $g['races'][0]['open']], 'online přihláška vypnutá, odkaz funguje');
        $ro = Kernel::call('clubLinkRoster', ['k' => $k]);
        $pid = array_column($ro['persons'], 'id', 'first_name');
        $res = Kernel::call('clubLinkEnter', ['k' => $k, 'pay' => 'cash', 'items' => [['person_id' => $pid['Bára'], 'code' => 'Open', 'events' => ['S']]]]);
        T::eq(1, $res['done']['count']);
        T::eq('l:', substr((string)Db::val("SELECT actor FROM audit WHERE action = 'entry.club'"), 0, 2));
        $bara = array_values(array_filter($res['link']['races'][0]['entries'], fn($e) => $e['name'] === 'Klubová Bára'))[0];
        Kernel::call('clubLinkEntry', ['k' => $k, 'id' => $bara['id'], 'set' => ['code' => 'Sport']]);
        T::eq('Sport', (string)Db::val('SELECT c.code FROM entries e JOIN categories c ON c.id = e.category_id WHERE e.id = ?', [$bara['id']]));
        T::err('VALIDATION', fn() => Kernel::call('clubLinkGet', ['k' => str_repeat('0', 48)]));
        // odkaz z jiného závodu nejde použít na jiný závod; zrušení
        uc_admin();
        T::eq([true], array_column(Kernel::call('clubLinks', ['race_id' => $r['id']])['links'], 'valid'));
        Kernel::call('clubLinkRevoke', ['race_id' => $r['id'], 'id' => $l['id']]);
        uc_public();
        T::err('VALIDATION', fn() => Kernel::call('clubLinkGet', ['k' => $k]));
        // po uzávěrce nový odkaz nepřihlásí
        uc_admin();
        $l2 = Kernel::call('clubLinkCreate', ['race_id' => $r['id'], 'club' => 'JBC']);
        $s = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r['id']]), true); $s['reg_until'] = '2020-01-01';
        Db::exec('UPDATE races SET settings = ? WHERE id = ?', [json_encode($s), $r['id']]);
        uc_public();
        preg_match('~k=([a-f0-9]{48})~', $l2['url'], $m2);
        T::eq(false, Kernel::call('clubLinkGet', ['k' => $m2[1]])['races'][0]['open']);
        T::err('VALIDATION', fn() => Kernel::call('clubLinkEnter', ['k' => $m2[1], 'pay' => 'cash', 'items' => [['person_id' => $pid['Adam'], 'code' => 'Open', 'events' => ['S']]]]));
    },

    'Převod trenérů a odkazů pro kluby z 0.21 (2.9.2): role i odkaz (stejný token) fungují' => function () {
        T::fresh();
        pv_make(ImportV1::path());
        $r = Kernel::call('importRun', []);
        T::eq([1, 1], [$r['coaches'], $r['club_links']]);
        T::eq(['adam@example.cz', 'JBC SUP Club', 'active'], array_values(Db::one('SELECT a.email, c.name, x.status FROM club_coaches x JOIN racer_accounts a ON a.id = x.account_id JOIN clubs c ON c.id = x.club_id')));
        uc_public();
        T::eq('JBC SUP Club', Kernel::call('clubLinkGet', ['k' => str_repeat('ab', 24)])['club']);
        // doplnění podruhé nic nezdvojí
        uc_admin();
        $x = Kernel::call('importAccounts', []);
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM club_coaches'));
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM club_links'));
        T::ok(!isset($x['coaches']));
    },
];
