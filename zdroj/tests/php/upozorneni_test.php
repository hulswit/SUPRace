<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Core\WebPush;
use Sup\Domain\Notify;
use Sup\Domain\Racers;

/** Účet závodníka (založení + potvrzení odkazem z e-mailu); relace závodníka zůstane přihlášená. @return array{0: string, 1: string} id účtu, id osoby */
function nt_racer(string $first, string $email): array
{
    uc_public();
    Kernel::call('racerSignup', ['first_name' => $first, 'last_name' => 'Upozorněný', 'birth_year' => 1988, 'gender' => 'M', 'email' => $email, 'password' => 'Heslo-12345', 'password2' => 'Heslo-12345', 'consent_gdpr' => true]);
    uc_racer_csrf(Kernel::call('racerVerify', ['token' => uc_mail()[3]]));
    $a = Db::one('SELECT id, person_id FROM racer_accounts WHERE email = ?', [$email]);
    return [(string)$a['id'], (string)$a['person_id']];
}
/** Upozornění ve zvonečku účtu: [druh => titulek]. */
function nt_list(string $owner, string $id): array
{
    return array_column(Db::all('SELECT kind, title FROM notifs WHERE owner = ? AND owner_id = ? AND hidden_at IS NULL ORDER BY id', [$owner, $id]), 'title', 'kind');
}

return [
    'Web Push (2.9.6): šifrování aes128gcm se dešifruje klíčem prohlížeče, podpis VAPID, klíč VAPID v nastavení zašifrovaný, jen známé push služby' => function () {
        T::fresh();
        $ua = WebPush::newKey();
        $auth = WebPush::b64u(random_bytes(16));
        $body = WebPush::encrypt('{"t":"Ahoj"}', WebPush::b64u(WebPush::rawPub($ua)), $auth);
        T::eq('{"t":"Ahoj"}', WebPush::decrypt($body, $ua, $auth));
        $v = WebPush::vapid();
        T::eq(65, strlen(WebPush::unb64u($v['public'])));
        T::eq($v['public'], WebPush::vapid()['public'], 'klíč se vytvoří jednou');
        $raw = json_encode(Db::all('SELECT * FROM settings'));
        T::ok(!str_contains($raw, 'PRIVATE KEY'), 'soukromý klíč VAPID jen zašifrovaný');
        // JWT: podpis ES256 ověřitelný veřejným klíčem VAPID
        [$h, $c, $s] = explode('.', WebPush::jwt('https://fcm.googleapis.com', 'mailto:a@example.cz'));
        $sig = WebPush::unb64u($s);
        $der = fn(string $x) => "\x02" . chr(strlen($x = (ord($x[0]) & 0x80 ? "\0" : '') . ltrim($x, "\0") ?: "\0")) . $x;
        $r = $der(substr($sig, 0, 32)); $ss = $der(substr($sig, 32));
        $seq = "\x30" . chr(strlen($r . $ss)) . $r . $ss;
        T::eq(1, openssl_verify("$h.$c", $seq, WebPush::pubFromRaw(WebPush::unb64u($v['public'])), OPENSSL_ALGO_SHA256));
        T::ok(WebPush::endpointOk('https://fcm.googleapis.com/fcm/send/abc') && WebPush::endpointOk('https://web.push.apple.com/x'));
        T::ok(!WebPush::endpointOk('http://fcm.googleapis.com/x') && !WebPush::endpointOk('https://evil.example.com/x') && !WebPush::endpointOk('https://u@fcm.googleapis.com/x'));
    },

    'Upozornění (2.9.6): přihláška z účtu → závodník i pořadatel (změna v registraci), odhlášení, volby druhů, zvoneček, smazání' => function () {
        uc_setup();
        $r = uc_race('Závod s upozorněním');
        $admin = (string)Db::val("SELECT id FROM users WHERE email = 'admin@example.cz'");
        Kernel::call('raceAccess', ['race_id' => $r['id'], 'user_ids' => [$admin]]);
        T::eq([], nt_list('user', $admin), 'kdo změnu udělal, nedostane nic');
        [$acc] = nt_racer('Petr', 'petr@example.cz');
        $slug = $r['slug'];
        Kernel::call('racerEnter', ['slug' => $slug, 'entry' => ['category' => 'Open', 'events' => ['S'], 'pay_method' => 'online', 'consent_gdpr' => true, 'consent_publish' => true]]);
        $l = nt_list('racer', $acc);
        T::eq('Přihláška přijata: Závod s upozorněním', $l['entry'] ?? '');
        $n = Db::one("SELECT * FROM notifs WHERE owner = 'racer' AND owner_id = ?", [$acc]);
        T::ok(str_contains($n['body'], 'Sprint') && str_contains($n['body'], 'startovné 400 Kč'), $n['body']);
        $o = Db::one("SELECT * FROM notifs WHERE owner = 'user' AND owner_id = ? AND kind = 'reg'", [$admin]);
        T::ok(str_contains($o['title'], 'Změna v registraci') && str_contains($o['body'], 'Nová přihláška: Upozorněný Petr') && str_contains($o['body'], 'z účtu závodníka'), $o['body']);
        // změna disciplín (před → po) a odhlášení z účtu
        $eid = (string)Db::val('SELECT id FROM entries WHERE race_id = ?', [$r['id']]);
        Kernel::call('racerEntryEvents', ['id' => $eid, 'events' => ['S', 'L']]);
        T::ok(str_contains((string)Db::val("SELECT body FROM notifs WHERE owner = 'user' ORDER BY id DESC LIMIT 1"), 'Změna disciplín: Upozorněný Petr (#1) · Sprint → Sprint, Long distance'));
        // vypnutý druh: do zvonečku nic
        Kernel::call('racerNotifPrefs', ['prefs' => ['entry' => false]]);
        T::eq(false, ((array)Kernel::call('racerNotifState', [])['prefs'])['entry']);
        $before = (int)Db::val("SELECT COUNT(*) FROM notifs WHERE owner = 'racer'");
        Kernel::call('racerEntryOff', ['id' => $eid]);
        T::eq($before, (int)Db::val("SELECT COUNT(*) FROM notifs WHERE owner = 'racer'"));
        T::ok(str_contains((string)Db::val("SELECT body FROM notifs WHERE owner = 'user' ORDER BY id DESC LIMIT 1"), 'Odhlášení: Upozorněný Petr'));
        // zvoneček: nepřečtené, označit, smazat přečtené
        $st = Kernel::call('racerNotifState', []);
        T::ok($st['unread'] >= 2 && count($st['list']) === $st['unread']);
        Kernel::call('racerNotifRead', ['ids' => [$st['list'][0]['id']]]);
        T::eq($st['unread'] - 1, Kernel::call('racerNotifUnread', []));
        $st2 = Kernel::call('racerNotifRemove', ['what' => 'read']);
        T::eq(count($st['list']) - 1, count($st2['list']));
        Kernel::call('racerNotifRemove', ['what' => 'all']);
        T::eq(0, Kernel::call('racerNotifUnread', []));
        // zrušení účtu smaže i zvoneček a volby
        Racers::delete(Db::one('SELECT * FROM racer_accounts WHERE id = ?', [$acc]), 'test');
        T::eq(0, (int)Db::val("SELECT COUNT(*) FROM notifs WHERE owner = 'racer' AND owner_id = ?", [$acc]) + (int)Db::val("SELECT COUNT(*) FROM notif_prefs WHERE owner_id = ?", [$acc]));
    },

    'Upozornění (2.9.6): pořadatel přihlásí a označí zaplaceno → push na účet a e-mail; pořadatelé přidáni / odebráni; fronta e-mailů' => function () {
        uc_setup();
        $r = uc_race('Platební závod');
        $cat = array_column($r['categories'], 'id', 'name');
        [$acc, $pid] = nt_racer('Jan', 'jan@example.cz');
        uc_admin();
        $e = Kernel::call('entrySave', ['race_id' => $r['id'], 'person_id' => $pid, 'person' => ['first_name' => 'Jan', 'last_name' => 'Upozorněný', 'gender' => 'M', 'birth_year' => 1988, 'email' => 'jan@example.cz'],
            'category_id' => $cat['Open – Muži'], 'events' => ['S']]);
        T::ok(str_contains(nt_list('racer', $acc)['entry'] ?? '', 'Přihláška přijata'));
        T::ok(str_contains((string)Db::val("SELECT body FROM notifs WHERE owner = 'racer' AND kind = 'entry'"), '(pořadatel)'));
        // bez účtu: platba jen e-mailem
        $e2 = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Bez', 'last_name' => 'Účtu', 'gender' => 'F', 'birth_year' => 1990, 'email' => 'bez@example.cz'],
            'category_id' => $cat['Open – Ženy'], 'events' => ['S']]);
        Kernel::call('entriesBulk', ['race_id' => $r['id'], 'ids' => [$e['id'], $e2['id']], 'action' => 'paid', 'how' => 'transfer']);
        T::ok(str_contains(nt_list('racer', $acc)['pay'] ?? '', 'Platba přijata: Platební závod'));
        T::eq(2, (int)Db::val("SELECT COUNT(*) FROM notif_queue WHERE channel = 'mail'"), 'e-mail i závodníkovi s účtem');
        $n0 = uc_mails();
        $f = Notify::flush(50);
        T::eq(2, $f['sent']);
        T::eq($n0 + 2, uc_mails());
        [$to, $subj, $text] = uc_mail();
        T::ok(in_array($to, ['bez@example.cz', 'jan@example.cz'], true) && $subj === 'Platba přijata: Platební závod' && str_contains($text, 'Startovné 400 Kč zaplaceno převodem'), $text);
        // znovu stejná platba se neopakuje (stejný klíč)
        Notify::paid(Db::one('SELECT * FROM races WHERE id = ?', [$r['id']]), $e['id']);
        T::eq(2, (int)Db::val("SELECT COUNT(*) FROM notif_queue WHERE channel = 'mail'"));
        // pořadatelé: přidaný dostane organizer, stávající org_team
        Kernel::call('userSave', ['name' => 'Pořadatel Jedna', 'email' => 'p1@example.cz', 'role' => 'organizer', 'password' => 'Poradatel-heslo-1', 'active' => true, 'lang' => 'cs']);
        Kernel::call('userSave', ['name' => 'Pořadatel Dva', 'email' => 'p2@example.cz', 'role' => 'organizer', 'password' => 'Poradatel-heslo-2', 'active' => true, 'lang' => 'en']);
        $u = array_column(Db::all('SELECT id, email FROM users'), 'id', 'email');
        Kernel::call('raceAccess', ['race_id' => $r['id'], 'user_ids' => [$u['p1@example.cz']]]);
        T::eq('Jste pořadatelem závodu Platební závod', nt_list('user', $u['p1@example.cz'])['organizer'] ?? '');
        Kernel::call('raceAccess', ['race_id' => $r['id'], 'user_ids' => [$u['p1@example.cz'], $u['p2@example.cz']]]);
        T::eq('You are an organizer of Platební závod', nt_list('user', $u['p2@example.cz'])['organizer'] ?? '', 'v jazyce uživatele');
        T::ok(str_contains(nt_list('user', $u['p1@example.cz'])['org_team'] ?? '', 'Nový pořadatel závodu Platební závod: Pořadatel Dva'));
        T::eq([], nt_list('user', $u['admin@example.cz']), 'kdo změnu udělal, nedostane nic');
    },

    'Zpráva účastníkům (2.9.6): komu a kudy, počty, e-mail i bez účtu, limit 10 za den, jen přihlášený pořadatel' => function () {
        uc_setup();
        $r = uc_race('Zprávový závod');
        $cat = array_column($r['categories'], 'id', 'name');
        [$acc, $pid] = nt_racer('Ota', 'ota@example.cz');
        uc_admin();
        Kernel::call('entrySave', ['race_id' => $r['id'], 'person_id' => $pid, 'person' => ['first_name' => 'Ota', 'last_name' => 'Upozorněný', 'gender' => 'M', 'birth_year' => 1988, 'email' => 'ota@example.cz'],
            'category_id' => $cat['Open – Muži'], 'events' => ['S']]);
        Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Iva', 'last_name' => 'Bezúčtová', 'gender' => 'F', 'birth_year' => 1990, 'email' => 'iva@example.cz'],
            'category_id' => $cat['Open – Ženy'], 'events' => ['L']]);
        Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Ema', 'last_name' => 'Bezkontaktní', 'gender' => 'F', 'birth_year' => 1991],
            'category_id' => $cat['Open – Ženy'], 'events' => ['L']]);
        $i = Kernel::call('raceMessageInfo', ['race_id' => $r['id'], 'to' => 'all', 'via' => 'both']);
        T::eq([2, 1, 2, 1, 10], [$i['n'], $i['acc'], $i['mail'], $i['none'], $i['left']]);
        T::eq(1, Kernel::call('raceMessageInfo', ['race_id' => $r['id'], 'to' => 'S', 'via' => 'both'])['n']);
        T::eq(1, Kernel::call('raceMessageInfo', ['race_id' => $r['id'], 'to' => 'all', 'via' => 'push'])['n']);
        T::err('VALIDATION', fn() => Kernel::call('raceMessageInfo', ['race_id' => $r['id'], 'to' => 'X', 'via' => 'both']));
        $s = Kernel::call('raceMessageSend', ['race_id' => $r['id'], 'to' => 'all', 'via' => 'both', 'title' => 'Změna startu', 'text' => 'Start se posouvá na 10:30.']);
        T::eq(2, $s['sent']);
        T::eq('Zprávový závod: Změna startu', nt_list('racer', $acc)['message'] ?? '');
        Notify::flush(50);
        T::ok(str_contains((string)file_get_contents(DATA_DIR . '/mail.log'), 'Start se posouvá na 10:30.'));
        T::eq('Změna startu', $s['history'][0]['title']);
        T::eq(9, $s['left']);
        // jen e-mail: bez zvonečku
        $before = (int)Db::val("SELECT COUNT(*) FROM notifs WHERE owner = 'racer' AND hidden_at IS NULL");
        Kernel::call('raceMessageSend', ['race_id' => $r['id'], 'to' => 'L', 'via' => 'mail', 'title' => 'Long', 'text' => 'Info k longu.']);
        T::eq($before, (int)Db::val("SELECT COUNT(*) FROM notifs WHERE owner = 'racer' AND hidden_at IS NULL"));
        for ($k = 0; $k < 8; $k++) Kernel::call('raceMessageSend', ['race_id' => $r['id'], 'to' => 'all', 'via' => 'push', 'title' => 'Z' . $k, 'text' => 'x']);
        T::err('VALIDATION', fn() => Kernel::call('raceMessageSend', ['race_id' => $r['id'], 'to' => 'all', 'via' => 'push', 'title' => 'Moc', 'text' => 'x']));
        T::ok(str_contains(json_encode(Db::all("SELECT data FROM audit WHERE action = 'race.message'"), JSON_UNESCAPED_UNICODE), 'Změna startu'), 'v záznamu změn');
    },

    'Plánované (2.9.6): konečné výsledky jednou, připomenutí nezaplaceného, nový závod, úklid zastaralých' => function () {
        uc_setup();
        $r = uc_race('Výsledkový závod');
        $cat = array_column($r['categories'], 'id', 'name');
        [$acc, $pid] = nt_racer('Leo', 'leo@example.cz');
        uc_admin();
        $e = Kernel::call('entrySave', ['race_id' => $r['id'], 'person_id' => $pid, 'person' => ['first_name' => 'Leo', 'last_name' => 'Upozorněný', 'gender' => 'M', 'birth_year' => 1988, 'email' => 'leo@example.cz'],
            'category_id' => $cat['Open – Muži'], 'events' => ['L'], 'bib' => 7, 'pay_method' => 'online']);
        // připomenutí: uzávěrka za 2 dny, nezaplaceno převodem
        $s = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r['id']]), true);
        $s['reg_until'] = date('Y-m-d', time() + 2 * 86400);
        Db::update('races', ['settings' => json_encode($s), 'date_from' => date('Y-m-d', time() + 5 * 86400)], 'id = ?', [$r['id']]);
        T::eq(1, Notify::payDue());
        T::eq(0, Notify::payDue(), 'jen jednou');
        T::ok(str_contains(nt_list('racer', $acc)['pay_due'] ?? '', 'Nezaplacené startovné'));
        Kernel::call('entriesBulk', ['race_id' => $r['id'], 'ids' => [$e['id']], 'action' => 'paid']);
        Notify::expire();
        T::ok(!isset(nt_list('racer', $acc)['pay_due']), 'po zaplacení připomenutí zmizí');
        // nový závod: první běh jen zapamatuje, další otevřený závod přijde těm, kdo si ho zapnuli
        Notify::newRaces();
        Db::exec("INSERT INTO notif_prefs (owner, owner_id, prefs) VALUES ('racer', ?, '{\"new_race\":true}') ON CONFLICT(owner, owner_id) DO UPDATE SET prefs = excluded.prefs", [$acc]);
        $r2 = uc_race('Nový závod');
        Db::update('races', ['date_from' => date('Y-m-d', time() + 30 * 86400)], 'id = ?', [$r2['id']]);
        T::eq(1, Notify::newRaces());
        T::eq(0, Notify::newRaces());
        T::eq('Nový závod: Nový závod', nt_list('racer', $acc)['new_race'] ?? '');
        // konečné výsledky (long distance dojetý) – každému jeho umístění, jen jednou
        Db::update('races', ['date_from' => date('Y-m-d'), 'status' => 'live'], 'id = ?', [$r['id']]);
        Kernel::call('resultsCfgSave', ['race_id' => $r['id'], 'sub_min' => 3, 'sub_nested' => true, 'confirm_all' => false, 'overall' => ['on' => false, 'discs' => [], 'points' => '', 'weights' => ['S' => 1, 'T' => 2, 'L' => 3]]]);
        $ev = array_column($r['events'], 'id', 'code')['L'];
        $t0 = (int)floor(microtime(true) * 1000) - 3600000;
        $dev = ['id' => '01JDEVN0T00000000000000000', 'name' => 'T'];
        Kernel::call('timingPush', ['race_id' => $r['id'], 'device' => $dev, 'events' => [['id' => \Sup\Core\Ulid::new(), 'event_id' => $ev, 'type' => 'start', 'data' => ['wave' => 1], 'at_raw' => $t0, 'offset' => 0]]]);
        T::eq(0, Notify::results(), 'dokud nedojeli, nic');
        Kernel::call('timingPush', ['race_id' => $r['id'], 'device' => $dev, 'events' => [['id' => \Sup\Core\Ulid::new(), 'event_id' => $ev, 'type' => 'finish', 'data' => ['no' => '7'], 'at_raw' => $t0 + 1800000, 'offset' => 0]]]);
        T::eq(1, Notify::results());
        T::eq(0, Notify::results());
        $b = (string)Db::val("SELECT body FROM notifs WHERE kind = 'results'");
        T::ok(str_contains($b, 'Long distance: 1. (30:00') || str_contains($b, 'Long distance: 1.'), $b);
        // cron: vše dohromady, bez chyby
        T::ok(str_contains(Notify::cron(), 'výsledky 0'));
    },

    'Zařízení (2.9.6): přihlášení jen u známé push služby, nejvýš 10 na účet, zkušební odeslání, nedoručitelné se odebere' => function () {
        uc_setup();
        $u = Kernel::call('notifState', []);
        T::ok($u['vapid'] !== null && $u['devices'] === []);
        $key = fn() => WebPush::b64u(WebPush::rawPub(WebPush::newKey()));
        $sub = fn(string $ep) => ['endpoint' => $ep, 'keys' => ['p256dh' => $key(), 'auth' => WebPush::b64u(random_bytes(16))]];
        T::err('VALIDATION', fn() => Kernel::call('notifSubscribe', ['sub' => $sub('https://evil.example.com/push/1')]));
        T::err('VALIDATION', fn() => Kernel::call('notifSubscribe', ['sub' => ['endpoint' => 'https://fcm.googleapis.com/fcm/send/x', 'keys' => ['p256dh' => 'abc', 'auth' => 'x']]]));
        for ($i = 0; $i < 11; $i++) $st = Kernel::call('notifSubscribe', ['sub' => $sub('https://fcm.googleapis.com/fcm/send/dev' . $i)]);
        T::eq(10, count($st['devices']), 'nejstarší zařízení pryč');
        T::eq(hash('sha256', 'https://fcm.googleapis.com/fcm/send/dev10'), $st['devices'][0]['ep']);
        $st = Kernel::call('notifUnsubscribe', ['ep' => $st['devices'][0]['ep']]);
        T::eq(9, count($st['devices']));
        // místní „push služba“ (SUP_PUSH_TEST): odpověď 410 = zařízení už neexistuje → odebere se
        Db::exec('DELETE FROM push_subs');
        putenv('SUP_PUSH_TEST=127.0.0.1:9');
        Kernel::call('notifSubscribe', ['sub' => $sub('http://127.0.0.1:9/gone')]);
        $t = Kernel::call('notifTest', []);
        T::eq(0, $t['test']['sent']);
        T::eq(1, $t['test']['failed'], 'nedostupná služba = opakuje se později');
        T::ok((int)Db::val("SELECT attempts FROM notif_queue WHERE channel = 'push'") === 1);
        putenv('SUP_PUSH_TEST');
        Db::exec('UPDATE notif_queue SET send_after = 0');
        Notify::flush(10);
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM push_subs'), 'služba už zařízení nepovoluje → odebráno');
    },
];
