<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Core\Mailer;
use Sup\Domain\ImportV1;
use Sup\Domain\Racers;

require_once dirname(__DIR__) . '/fixtures/v1-mini.php';

/** Poslední e-mail z mail.log: [komu, předmět, text, token z odkazu]. */
function uc_mail(): array
{
    $lines = array_filter(explode("\n", (string)@file_get_contents(DATA_DIR . '/mail.log')));
    $m = json_decode((string)end($lines), true) ?: [];
    preg_match('~#/\w+/([a-f0-9]{48})~', (string)($m['text'] ?? ''), $t);
    return [$m['to'] ?? '', $m['subject'] ?? '', $m['text'] ?? '', $t[1] ?? ''];
}
function uc_mails(): int { return count(array_filter(explode("\n", (string)@file_get_contents(DATA_DIR . '/mail.log')))); }

/** Přepnutí na veřejný web (bez relace administrace) – relace závodníka zůstává. */
function uc_public(): void
{
    global $ucAdmin;
    $ucAdmin = $_COOKIE[Auth::COOKIE] ?? $ucAdmin ?? null;
    unset($_COOKIE[Auth::COOKIE]);
    Auth::reset(); Racers::reset();
    $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
}
function uc_racer_csrf(array $r): void { $_SERVER['HTTP_X_CSRF_TOKEN'] = $r['csrf']; Racers::reset(); }
/** Zpět do administrace (relace závodníka pryč). */
function uc_admin(): void
{
    global $ucAdmin;
    $_COOKIE = [Auth::COOKIE => $ucAdmin];
    Auth::reset(); Racers::reset();
    $_SERVER['HTTP_X_CSRF_TOKEN'] = Auth::session()['csrf'];
}
function uc_setup(): void
{
    T::fresh();
    Kernel::call('mailSave', ['transport' => 'log', 'host' => '', 'port' => 587, 'secure' => 'tls', 'user' => '', 'from' => 'zavody@example.cz', 'from_name' => 'Závody']);
}
function uc_race(string $name = 'Účtový závod'): array
{
    $r = Kernel::call('raceCreate', ['name' => $name, 'date_from' => '2030-07-10', 'status' => 'reg', 'events' => ['S', 'L']]);
    Kernel::call('raceRegSave', ['race_id' => $r['id'], 'reg_online' => true, 'reg_until' => '', 'consent_required' => false, 'privacy_text' => '', 'gdpr' => [],
        'disc_days' => [], 'fees' => ['table' => ['Open' => ['1' => [400]]], 'tiers' => [], 'subs' => [], 'per' => [], 'member' => 0, 'onsite' => 0, 'default_pay' => 'online',
            'account' => '19-2000145399/0800', 'iban_intl' => '', 'swift' => '', 'recipient' => 'Klub', 'msg' => 'Startovne', 'vs_prefix' => '', 'due' => '']]);
    return $r;
}

return [
    'E-maily (2.9.1): heslo SMTP zašifrované, nikdy se nevrací; zkušební e-mail; bez nastavení nejde účet založit' => function () {
        T::fresh();
        T::eq(false, Kernel::call('mailSettings', [])['ready']);
        T::err('VALIDATION', fn() => Kernel::call('racerSignup', ['first_name' => 'A', 'last_name' => 'B', 'birth_year' => 1990, 'gender' => 'M', 'email' => 'a@example.cz',
            'password' => 'Heslo-12345', 'password2' => 'Heslo-12345', 'consent_gdpr' => true]));
        $v = Kernel::call('mailSave', ['transport' => 'smtp', 'host' => 'smtp.example.cz', 'port' => 587, 'secure' => 'tls', 'user' => 'zavody@example.cz', 'from' => '', 'from_name' => '', 'pass' => 'Tajne-SMTP-heslo']);
        T::eq([true, true], [$v['has_pass'], $v['ready']], 'odesílatel = přihlašovací jméno');
        T::ok(!array_key_exists('pass', $v));
        $raw = (string)Db::val("SELECT v FROM settings WHERE k = 'mail'");
        T::ok(!str_contains($raw, 'Tajne-SMTP-heslo') && str_contains($raw, 'v1:'), 'v databázi jen zašifrované');
        T::eq('Tajne-SMTP-heslo', Mailer::open(Mailer::cfg()['pass']));
        T::ok(!str_contains(json_encode(Db::all("SELECT data FROM audit WHERE action = 'mail.settings'")), 'Tajne'), 'heslo ani v záznamu změn');
        // beze změny hesla zůstane, '' smaže
        Kernel::call('mailSave', ['transport' => 'smtp', 'host' => 'smtp2.example.cz', 'port' => 465, 'secure' => 'ssl', 'user' => 'zavody@example.cz', 'from' => '', 'from_name' => '']);
        T::eq('Tajne-SMTP-heslo', Mailer::open(Mailer::cfg()['pass']));
        T::eq(false, Kernel::call('mailSave', ['transport' => 'smtp', 'host' => 'smtp2.example.cz', 'port' => 465, 'secure' => 'ssl', 'user' => 'x', 'from' => 'a@example.cz', 'from_name' => '', 'pass' => ''])['has_pass']);
        Kernel::call('mailSave', ['transport' => 'log', 'host' => '', 'port' => 587, 'secure' => 'tls', 'user' => '', 'from' => 'zavody@example.cz', 'from_name' => '']);
        Kernel::call('mailTest', ['to' => 'test@example.cz']);
        T::eq('test@example.cz', uc_mail()[0]);
    },

    'Účet (2.9.1): založení, potvrzení, nová osoba, přihlášení heslem i odkazem, obnova hesla, stejné odpovědi' => function () {
        uc_setup();
        uc_public();
        $in = ['first_name' => 'Karel', 'last_name' => 'Účetní', 'birth_year' => 1985, 'gender' => 'M', 'email' => 'Karel@Example.cz', 'password' => 'Karel-heslo-1', 'password2' => 'Karel-heslo-1', 'consent_gdpr' => true];
        T::err('VALIDATION', fn() => Kernel::call('racerSignup', ['password2' => 'jine'] + $in));
        T::err('VALIDATION', fn() => Kernel::call('racerSignup', ['consent_gdpr' => false] + $in));
        $r = Kernel::call('racerSignup', $in);
        T::eq('ka•••@example.cz', $r['email']);
        T::eq(false, Kernel::call('racerMe', [])['logged']);
        T::err('VALIDATION', fn() => Kernel::call('racerLogin', ['email' => 'karel@example.cz', 'password' => 'Karel-heslo-1']), 'před potvrzením se nepřihlásí');
        [$to, , $text, $tok] = uc_mail();
        T::eq('karel@example.cz', $to);
        T::ok(str_contains($text, 'ucet.php#/overit/'));
        T::eq('verify', Kernel::call('racerTokenCheck', ['token' => $tok])['purpose']);
        $v = Kernel::call('racerVerify', ['token' => $tok]);
        T::eq(false, $v['claim']);
        uc_racer_csrf($v);
        T::err('VALIDATION', fn() => Kernel::call('racerVerify', ['token' => $tok]), 'odkaz jen jednou');
        $me = Kernel::call('racerMe', []);
        T::eq([true, 'Karel Účetní'], [$me['logged'], $me['name']]);
        $pid = (string)Db::val("SELECT person_id FROM racer_accounts WHERE email = 'karel@example.cz'");
        T::eq(['karel@example.cz', 1], array_values(Db::one('SELECT email, consent_gdpr FROM persons WHERE id = ?', [$pid])));
        T::eq('r:', substr((string)Db::val("SELECT actor FROM audit WHERE action = 'racer.create'"), 0, 2), 'záznam změn jménem účtu');
        T::eq(0, (int)Db::val("SELECT COUNT(*) FROM racer_sessions WHERE id = ?", [$_COOKIE[Racers::COOKIE]]), 'token relace jen jako hash');
        T::ok(!str_contains(json_encode(Db::all('SELECT id FROM racer_tokens')), $tok), 'odkaz jen jako hash');
        Kernel::call('racerLogout', []);
        T::eq(false, Kernel::call('racerMe', [])['logged']);
        T::err('VALIDATION', fn() => Kernel::call('racerLogin', ['email' => 'karel@example.cz', 'password' => 'spatne-heslo']));
        uc_racer_csrf(Kernel::call('racerLogin', ['email' => 'KAREL@example.cz', 'password' => 'Karel-heslo-1']));
        T::eq(true, Kernel::call('racerMe', [])['logged']);
        // stejná odpověď pro neznámý e-mail, nic se neodešle
        $n = uc_mails();
        T::eq(['sent' => true], Kernel::call('racerLinkRequest', ['email' => 'nikdo@example.cz', 'purpose' => 'login']));
        T::eq($n, uc_mails());
        // přihlášení odkazem a obnova hesla
        Kernel::call('racerLinkRequest', ['email' => 'karel@example.cz', 'purpose' => 'login']);
        $_COOKIE = []; Racers::reset();
        uc_racer_csrf(Kernel::call('racerLinkUse', ['token' => uc_mail()[3]]));
        T::eq(true, Kernel::call('racerMe', [])['logged']);
        Kernel::call('racerLinkRequest', ['email' => 'karel@example.cz', 'purpose' => 'reset']);
        T::err('VALIDATION', fn() => Kernel::call('racerSetPassword', ['token' => uc_mail()[3], 'password' => 'kratke', 'password2' => 'kratke']));
        Kernel::call('racerSetPassword', ['token' => uc_mail()[3], 'password' => 'Nove-heslo-123', 'password2' => 'Nove-heslo-123']);
        T::err('VALIDATION', fn() => Kernel::call('racerLogin', ['email' => 'karel@example.cz', 'password' => 'Karel-heslo-1']));
        uc_racer_csrf(Kernel::call('racerLogin', ['email' => 'karel@example.cz', 'password' => 'Nove-heslo-123']));
        // existující účet: znovu založit nejde, přijde jen upozornění majiteli
        Kernel::call('racerSignup', $in);
        T::ok(str_contains(uc_mail()[2], 'Účet už ale máte'));
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM racer_accounts'));
    },

    'Účet (2.9.1): jiný e-mail u existující osoby = žádost o propojení, správce schválí; oprava údajů na žádost' => function () {
        uc_setup();
        $r = uc_race();
        $cat = array_column($r['categories'], 'id', 'name');
        $e = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Jana', 'last_name' => 'Stará', 'gender' => 'F', 'birth_year' => 1991, 'email' => 'jana@stara.cz'],
            'category_id' => $cat['Open – Ženy'], 'events' => ['S'], 'consent_publish' => true]);
        uc_public();
        Kernel::call('racerSignup', ['first_name' => 'Jana', 'last_name' => 'Stara', 'birth_year' => 1991, 'gender' => 'F', 'email' => 'jana@nova.cz', 'password' => 'Jana-heslo-12', 'password2' => 'Jana-heslo-12', 'consent_gdpr' => true]);
        $v = Kernel::call('racerVerify', ['token' => uc_mail()[3]]);
        T::eq(true, $v['claim']);
        uc_racer_csrf($v);
        $h = Kernel::call('racerHome', []);
        T::eq([null, true], [$h['person'], $h['claim']]);
        T::err('VALIDATION', fn() => Kernel::call('racerConsent', ['kind' => 'photo', 'value' => true]), 'bez osoby nic');
        uc_admin();
        $l = Kernel::call('racerAccounts', []);
        T::eq(1, count($l['changes']));
        T::eq(['claim', 'jana@nova.cz', 'Stará Jana'], [$l['changes'][0]['field'], $l['changes'][0]['account'], $l['changes'][0]['person']]);
        Kernel::call('personChangeResolve', ['id' => $l['changes'][0]['id'], 'accept' => true]);
        uc_public();
        uc_racer_csrf(Kernel::call('racerLogin', ['email' => 'jana@nova.cz', 'password' => 'Jana-heslo-12']));
        $h = Kernel::call('racerHome', []);
        T::eq(['Stará', false, 1], [$h['person']['last_name'], $h['claim'], count($h['entries'])]);
        T::eq($e['id'], $h['entries'][0]['id']);
        // žádost o opravu ročníku
        T::err('VALIDATION', fn() => Kernel::call('racerChange', ['field' => 'birth_year', 'value' => '1991']));
        $h = Kernel::call('racerChange', ['field' => 'birth_year', 'value' => '1992', 'note' => 'překlep']);
        T::eq([['field' => 'birth_year', 'old' => '1991', 'new' => '1992', 'status' => 'open']], array_map(fn($c) => array_diff_key($c, ['at' => 1]), $h['changes']));
        uc_admin();
        $c = Kernel::call('racerAccounts', [])['changes'][0];
        Kernel::call('personChangeResolve', ['id' => $c['id'], 'accept' => true]);
        T::eq(1992, (int)Db::val('SELECT birth_year FROM persons WHERE id = ?', [$c['person_id']]));
        T::eq([], Kernel::call('racerAccounts', [])['changes']);
    },

    'Účet (2.9.1): z přihlášky „Vytvořit účet“, přehled přihlášek s platbou, změna disciplín, odhlášení, přihláška z účtu' => function () {
        uc_setup();
        $r = uc_race();
        $r2 = uc_race('Druhý závod');
        uc_public();
        $d = Kernel::call('regSubmit', ['slug' => $r['slug'], 'entry' => ['first_name' => 'Ota', 'last_name' => 'Přihlášený', 'gender' => 'M', 'birth_year' => 1980, 'email' => 'ota@example.cz',
            'category' => 'Open', 'events' => ['S'], 'consent_gdpr' => true, 'consent_publish' => true, 'phone' => '777111222']]);
        T::ok($d['offer'] !== '');
        T::err('VALIDATION', fn() => Kernel::call('racerOffer', ['ticket' => substr($d['offer'], 0, -1) . 'x']));
        T::eq('ot•@example.cz', Kernel::call('racerOffer', ['ticket' => $d['offer']])['email']);
        $tok = uc_mail()[3];
        T::eq(['purpose' => 'setup', 'email' => 'ota@example.cz', 'has_password' => false], Kernel::call('racerTokenCheck', ['token' => $tok]));
        uc_racer_csrf(Kernel::call('racerSetPassword', ['token' => $tok, 'password' => 'Ota-heslo-123', 'password2' => 'Ota-heslo-123']));
        $h = Kernel::call('racerHome', []);
        T::eq('777111222', $h['person']['phone']);
        T::eq(1, count($h['entries']));
        $en = $h['entries'][0];
        T::eq([['S'], true, 400, 'ok'], [$en['events'], $en['can_edit'], $en['fee']['amount'], $en['status']]);
        T::ok($en['pay'] !== null && $en['pay']['amount'] == 400, 'platební údaje');
        T::eq([$r2['slug']], array_column($h['open'], 'slug'));
        // me se závodem: předvyplnění a stávající přihláška
        $me = Kernel::call('racerMe', ['slug' => $r['slug']]);
        T::eq(['Open', ['S']], [$me['entry']['category'], $me['entry']['events']]);
        // změna disciplín, odhlášení, znovu přihlášení změnou disciplín
        T::err('VALIDATION', fn() => Kernel::call('racerEntryEvents', ['id' => $en['id'], 'events' => []]));
        $h = Kernel::call('racerEntryEvents', ['id' => $en['id'], 'events' => ['S', 'L']]);
        T::eq(['S', 'L'], $h['entries'][0]['events']);
        $h = Kernel::call('racerEntryOff', ['id' => $en['id']]);
        T::eq(['cancelled', null], [$h['entries'][0]['status'], $h['entries'][0]['pay']]);
        T::eq('ok', Kernel::call('racerEntryEvents', ['id' => $en['id'], 'events' => ['L']])['entries'][0]['status']);
        // cizí přihláška
        T::err('NOT_FOUND', fn() => Kernel::call('racerEntryOff', ['id' => \Sup\Core\Ulid::new()]));
        // přihláška z účtu na druhý závod: jméno a ročník z registru, e-mail účtu
        $d2 = Kernel::call('racerEnter', ['slug' => $r2['slug'], 'entry' => ['category' => 'Open', 'events' => ['L'], 'consent_gdpr' => true, 'consent_publish' => true, 'phone' => '777999888']]);
        T::eq(['Ota Přihlášený', ''], [$d2['name'], $d2['offer']]);
        $pid = (string)Db::val("SELECT person_id FROM racer_accounts WHERE email = 'ota@example.cz'");
        T::eq(2, (int)Db::val('SELECT COUNT(*) FROM entries WHERE person_id = ?', [$pid]));
        T::eq('777999888', (string)Db::val('SELECT phone FROM persons WHERE id = ?', [$pid]));
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM persons'), 'žádná nová osoba');
        // uzavřená přihláška: změny jen pořadatel
        uc_admin();
        $s = Kernel::call('raceGet', ['race_id' => $r['id']]);
        Db::exec("UPDATE races SET status = 'live' WHERE id = ?", [$r['id']]);
        uc_public();
        uc_racer_csrf(Kernel::call('racerLogin', ['email' => 'ota@example.cz', 'password' => 'Ota-heslo-123']));
        T::err('VALIDATION', fn() => Kernel::call('racerEntryOff', ['id' => $en['id']]));
        T::eq(false, Kernel::call('racerHome', [])['entries'][1]['can_edit'] ?? Kernel::call('racerHome', [])['entries'][0]['can_edit']);
    },

    'Účet (2.9.1): souhlasy pro všechny přihlášky, fotka jen se souhlasem, export, zrušení účtu smaže kontakty a fotku' => function () {
        uc_setup();
        $r = uc_race();
        uc_public();
        $d = Kernel::call('regSubmit', ['slug' => $r['slug'], 'entry' => ['first_name' => 'Iva', 'last_name' => 'Fotková', 'gender' => 'F', 'birth_year' => 1995, 'email' => 'iva@example.cz',
            'category' => 'Open', 'events' => ['S'], 'consent_gdpr' => true, 'consent_publish' => true, 'phone' => '777']]);
        Kernel::call('racerOffer', ['ticket' => $d['offer']]);
        uc_racer_csrf(Kernel::call('racerSetPassword', ['token' => uc_mail()[3], 'password' => 'Iva-heslo-123', 'password2' => 'Iva-heslo-123']));
        $pid = (string)Db::val("SELECT person_id FROM racer_accounts WHERE email = 'iva@example.cz'");
        Kernel::call('racerConsent', ['kind' => 'publish', 'value' => false]);
        T::eq([0, 0], [(int)Db::val('SELECT consent_publish FROM persons WHERE id = ?', [$pid]), (int)Db::val('SELECT consent_publish FROM entries WHERE person_id = ?', [$pid])]);
        T::eq('public', (string)Db::val("SELECT kind FROM consents WHERE person_id = ? AND source = 'account'", [$pid]));
        // fotka: PNG → JPEG v DATA_DIR/photos
        $im = imagecreatetruecolor(300, 200); imagefill($im, 0, 0, imagecolorallocate($im, 200, 30, 30));
        ob_start(); imagepng($im); $png = ob_get_clean();
        T::err('VALIDATION', fn() => Kernel::call('racerPhoto', ['photo' => 'data:image/png;base64,' . base64_encode('nesmysl' . str_repeat('x', 200))]));
        $h = Kernel::call('racerPhoto', ['photo' => 'data:image/png;base64,' . base64_encode($png)]);
        $ph = (string)Db::val('SELECT photo FROM persons WHERE id = ?', [$pid]);
        T::ok(str_contains($h['person']['photo'], $ph) && is_file(DATA_DIR . "/photos/$ph.jpg") && is_file(DATA_DIR . "/photos/{$ph}_s.jpg"));
        T::eq([160, 160], array_slice(getimagesize(DATA_DIR . "/photos/{$ph}_s.jpg"), 0, 2), 'čtvercový náhled');
        // offline balíček ani veřejný web fotku neobsahují
        T::ok(!str_contains(json_encode(Kernel::call('publicRace', ['slug' => $r['slug']])), $ph));
        $x = Kernel::call('racerExport', []);
        T::eq(['iva@example.cz', 'Fotková', 1], [$x['account']['email'], $x['person']['last_name'], count($x['entries'])]);
        T::err('VALIDATION', fn() => Kernel::call('racerDelete', ['password' => 'spatne']));
        T::eq(['deleted' => true], Kernel::call('racerDelete', ['password' => 'Iva-heslo-123']));
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM racer_accounts'));
        T::eq([null, null, null, 0, 0], array_values(Db::one('SELECT email, phone, photo, consent_publish, consent_photo FROM persons WHERE id = ?', [$pid])));
        T::ok(!is_file(DATA_DIR . "/photos/$ph.jpg"), 'fotka smazána');
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM entries WHERE person_id = ?', [$pid]), 'přihláška a výsledky zůstávají');
        T::eq(false, Kernel::call('racerMe', [])['logged']);
    },

    'Účet (2.9.1): oddělené relace – závodník nesmí do administrace, CSRF, správce potvrdí a propojí účet' => function () {
        uc_setup();
        uc_public();
        Kernel::call('racerSignup', ['first_name' => 'Petr', 'last_name' => 'Bezpošty', 'birth_year' => 1970, 'gender' => 'M', 'email' => 'petr@example.cz', 'password' => 'Petr-heslo-12', 'password2' => 'Petr-heslo-12', 'consent_gdpr' => true]);
        uc_admin();
        $acc = Kernel::call('racerAccounts', [])['accounts'][0];
        T::eq([false, 'Bezpošty Petr', 'signup'], [$acc['verified'], $acc['pending'], $acc['kind']]);
        Kernel::call('racerAdminVerify', ['id' => $acc['id']]);
        $acc = Kernel::call('racerAccounts', [])['accounts'][0];
        T::eq([true, 'Bezpošty Petr'], [$acc['verified'], $acc['person']]);
        uc_public();
        $l = Kernel::call('racerLogin', ['email' => 'petr@example.cz', 'password' => 'Petr-heslo-12']);
        T::err('AUTH', fn() => Kernel::call('racerAccounts', []), 'relace závodníka není relace administrace');
        T::err('AUTH', fn() => Kernel::call('personsList', []));
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'spatne';
        T::err('CSRF', fn() => Kernel::call('racerConsent', ['kind' => 'photo', 'value' => true]));
        uc_racer_csrf($l);
        Kernel::call('racerConsent', ['kind' => 'photo', 'value' => true]);
        // správce odpojí a znovu připojí jinou osobu
        uc_admin();
        Kernel::call('racerAdminLink', ['id' => $acc['id'], 'person_id' => null]);
        T::eq(null, Db::val('SELECT person_id FROM racer_accounts WHERE id = ?', [$acc['id']]));
        Kernel::call('racerAdminLink', ['id' => $acc['id'], 'person_id' => $acc['person_id']]);
        Kernel::call('racerAdminDelete', ['id' => $acc['id']]);
        T::eq([], Kernel::call('racerAccounts', [])['accounts']);
    },

    'Převod účtů závodníků z 0.21 (2.9.1): hash hesla, ověření, osoba přes sloučení, otevřené žádosti; doplnění do převedených dat' => function () {
        T::fresh();
        pv_make(ImportV1::path());
        T::eq(2, Kernel::call('importStatus', [])['preview']['accounts']);
        $r = Kernel::call('importRun', []);
        T::eq([2, 1, 1], [$r['accounts'], $r['accounts_linked'], $r['person_changes']]);
        $a = Db::one("SELECT a.*, p.last_name FROM racer_accounts a LEFT JOIN persons p ON p.id = a.person_id WHERE a.email = 'adam@example.cz'");
        T::eq(['Adámek', 'en'], [$a['last_name'], $a['lang']], 'sloučená osoba 3 → Adámek');
        T::eq(null, Db::val("SELECT verified_at FROM racer_accounts WHERE email = 'novy@example.cz'"));
        T::eq(0, (int)Db::val("SELECT COUNT(*) FROM racer_accounts WHERE email = 'pryc@example.cz'"), 'vypnutý účet ne');
        // přihlášení původním heslem
        uc_public();
        T::eq('adam@example.cz', Kernel::call('racerLogin', ['email' => 'adam@example.cz', 'password' => 'Zavodnik-heslo-1'])['email']);
        // doplnění do už převedených dat: existující se přeskočí, smazaný se doplní
        uc_admin();
        Db::exec("DELETE FROM racer_accounts WHERE email = 'adam@example.cz'");
        $x = Kernel::call('importAccounts', []);
        T::eq([1, 1, 1], [$x['accounts'], $x['accounts_existing'], $x['accounts_linked']]);
        T::eq('Adámek', (string)Db::val("SELECT p.last_name FROM racer_accounts a JOIN persons p ON p.id = a.person_id WHERE a.email = 'adam@example.cz'"));
    },
];
