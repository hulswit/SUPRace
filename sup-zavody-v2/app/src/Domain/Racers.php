<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Api\OpsApi;
use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Mailer;
use Sup\Core\Throttle;
use Sup\Core\Ulid;

/**
 * Účty závodníků (2.9.1, jako 0.21): přihlášení na veřejném webu, vlastní relace (cookie sup2r, oddělená od administrace),
 * jednorázové odkazy e-mailem a napojení účtu na osobu registru.
 *
 * Založení účtu:
 *  - z přihlášky: po odeslání přihlášky stránka dostane krátkodobý lístek (offerTicket); tlačítko „Vytvořit účet“ pošle
 *    na e-mail z přihlášky odkaz pro nastavení hesla. Kliknutím je e-mail ověřený a účet se napojí na osobu té přihlášky.
 *  - bez závodu (signup): jméno, ročník, pohlaví, e-mail, heslo → potvrzovací odkaz. Po potvrzení se účet napojí na nalezenou
 *    osobu jen tehdy, když má osoba stejný e-mail; jinak vznikne žádost o propojení pro správce (person_changes 'claim'),
 *    a když osoba neexistuje, založí se nová.
 * Odpovědi na žádosti s e-mailem jsou vždy stejné – z nich nejde poznat, jestli účet s daným e-mailem existuje.
 * V databázi je jen hash hesla, hash tokenu relace i hash jednorázových odkazů.
 */
final class Racers
{
    public const COOKIE = 'sup2r';
    public const TTL = 30 * 86400;        // relace: 30 dní od poslední aktivity
    public const SETUP_TTL = 2 * 86400;   // nastavení hesla z přihlášky
    public const VERIFY_TTL = 2 * 86400;  // potvrzení nového účtu
    public const LINK_TTL = 20 * 60;      // přihlášení odkazem
    public const RESET_TTL = 2 * 3600;    // obnova hesla
    public const EMAIL_TTL = 2 * 86400;   // potvrzení nového e-mailu
    public const TICKET_TTL = 3600;       // lístek z odeslané přihlášky
    private const DUMMY = '$2y$10$elTBPZi9mUvfPeHYlzW5Y.OxdeETmG/NMgY2RGp8tmOcQ32QQy2JK';

    private static ?array $cur = null;
    private static bool $loaded = false;

    // ---------- relace ----------

    /** Přihlášený závodník: ['session' => …, 'account' => …] nebo null. */
    public static function load(): ?array
    {
        if (self::$loaded) return self::$cur;
        self::$loaded = true;
        $tok = $_COOKIE[self::COOKIE] ?? '';
        if (!is_string($tok) || !preg_match('/^[a-f0-9]{64}$/', $tok)) return self::$cur = null;
        $now = time();
        $s = Db::one('SELECT * FROM racer_sessions WHERE id = ? AND expires_at > ?', [hash('sha256', $tok), $now]);
        if (!$s) return self::$cur = null;
        $a = Db::one('SELECT * FROM racer_accounts WHERE id = ? AND active = 1 AND verified_at IS NOT NULL', [$s['account_id']]);
        if (!$a) return self::$cur = null;
        if ($now - (int)$s['seen_at'] > 60) Db::exec('UPDATE racer_sessions SET seen_at = ?, expires_at = ? WHERE id = ?', [$now, $now + self::TTL, $s['id']]);
        return self::$cur = ['session' => $s, 'account' => $a];
    }

    public static function require(): array { return self::load() ?? throw new ApiError('AUTH', I18n::t('racer.auth')); }

    public static function reset(): void { self::$cur = null; self::$loaded = false; }

    private static function startSession(array $acc, string $how): array
    {
        $tok = bin2hex(random_bytes(32));
        $now = time();
        $csrf = bin2hex(random_bytes(16));
        Db::insert('racer_sessions', ['id' => hash('sha256', $tok), 'account_id' => $acc['id'], 'csrf' => $csrf, 'created_at' => $now, 'seen_at' => $now, 'expires_at' => $now + self::TTL,
            'ip' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64), 'ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200)]);
        Db::exec('UPDATE racer_accounts SET last_login = ? WHERE id = ?', [$now, $acc['id']]);
        if (isset($acc['_pw']) && password_needs_rehash((string)$acc['pw_hash'], PASSWORD_DEFAULT)) Db::exec('UPDATE racer_accounts SET pw_hash = ? WHERE id = ?', [Auth::hashPassword($acc['_pw']), $acc['id']]);
        self::cookie($tok, $now + self::TTL);
        $_COOKIE[self::COOKIE] = $tok;
        self::reset();
        self::as($acc['id'], fn() => Audit::log('racer.login', $acc['id'], ['how' => $how]));
        return ['csrf' => $csrf, 'email' => $acc['email']];
    }

    public static function logout(): void
    {
        $r = self::load();
        if ($r) Db::exec('DELETE FROM racer_sessions WHERE id = ?', [$r['session']['id']]);
        self::cookie('', 1);
        unset($_COOKIE[self::COOKIE]);
        self::reset();
    }

    public static function logoutOthers(string $accId, string $keep = ''): int
    {
        return Db::exec('DELETE FROM racer_sessions WHERE account_id = ? AND id <> ?', [$accId, $keep]);
    }

    private static function cookie(string $val, int $exp): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) return;
        $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
        setcookie(self::COOKIE, $val, ['expires' => $exp, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    }

    /** Zápis do záznamu změn jménem účtu. */
    public static function as(string $accId, callable $fn): mixed
    {
        $prev = Auth::$as;
        Auth::$as = 'r:' . $accId;
        try { return $fn(); } finally { Auth::$as = $prev; }
    }

    // ---------- přihlášení heslem ----------

    public static function login(string $email, string $pw): array
    {
        $email = mb_strtolower(trim($email));
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'cli');
        Throttle::hit('rpw|' . $email, 10, 900);
        Throttle::hit('rpwip|' . $ip, 30, 900);
        $a = Db::one('SELECT * FROM racer_accounts WHERE email = ?', [$email]);
        $ok = password_verify($pw, (string)($a['pw_hash'] ?? self::DUMMY)) && $a && (int)$a['active'] && $a['pw_hash'] && $a['verified_at'] !== null;
        if (!$ok) throw new ApiError('VALIDATION', I18n::t('auth.bad'), ['password' => I18n::t('auth.bad')]);
        Throttle::clear('rpw|' . $email);
        return self::startSession($a + ['_pw' => $pw], 'password');
    }

    // ---------- jednorázové odkazy ----------

    private static function issue(string $accId, string $purpose, int $ttl, array $data = []): string
    {
        $now = time();
        Db::exec('UPDATE racer_tokens SET used_at = ? WHERE account_id = ? AND purpose = ? AND used_at IS NULL', [$now, $accId, $purpose]);
        $tok = bin2hex(random_bytes(24));
        Db::insert('racer_tokens', ['id' => hash('sha256', $tok), 'account_id' => $accId, 'purpose' => $purpose,
            'data' => $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null, 'expires_at' => $now + $ttl, 'used_at' => null, 'created_at' => $now]);
        return $tok;
    }

    /** @return array{0: array, 1: array} [účet, data odkazu + purpose] */
    private static function find(string $tok, array $purposes, bool $consume): array
    {
        $bad = new ApiError('VALIDATION', I18n::t('racer.bad_token'));
        if (!preg_match('/^[a-f0-9]{48}$/', $tok)) throw $bad;
        $t = Db::one('SELECT * FROM racer_tokens WHERE id = ?', [hash('sha256', $tok)]);
        if (!$t || !in_array($t['purpose'], $purposes, true) || $t['used_at'] !== null || (int)$t['expires_at'] < time()) throw $bad;
        $a = Db::one('SELECT * FROM racer_accounts WHERE id = ? AND active = 1', [$t['account_id']]) ?? throw $bad;
        if ($consume && Db::exec('UPDATE racer_tokens SET used_at = ? WHERE id = ? AND used_at IS NULL', [time(), $t['id']]) !== 1) throw $bad;
        return [$a, ['purpose' => $t['purpose']] + (json_decode((string)$t['data'], true) ?: [])];
    }

    /** Odkaz do účtu (v angličtině s ?lang=en). */
    public static function url(string $route, string $lang): string
    {
        return OpsApi::baseUrl() . 'ucet.php' . ($lang === 'en' ? '?lang=en' : '') . '#/' . $route;
    }

    /** Text e-mailu v jazyce účtu. */
    private static function tl(string $lang, string $key, array $p = []): string
    {
        $prev = I18n::lang();
        I18n::set($lang);
        try { return I18n::t($key, $p + ['org' => self::org()]); } finally { I18n::set($prev); }
    }

    private static function org(): string { return (string)(Config::get('org', [])['name'] ?? 'SUP'); }

    /** E-mail v jazyce stránky, ze které závodník žádá ($l), jinak v jazyce účtu. */
    private static function mail(array $acc, string $to, string $kind, array $p, ?string $l = null): void
    {
        $l ??= self::lang($acc);
        Mailer::send($to, self::tl($l, "rm.$kind.subj", $p), self::tl($l, "rm.$kind.text", $p));
    }

    private static function lang(?array $acc): string { return isset($_SERVER['HTTP_X_LANG']) ? I18n::lang() : (string)($acc['lang'] ?? 'cs'); }

    private static function needMail(): void { if (!Mailer::ready()) throw new ApiError('VALIDATION', I18n::t('racer.no_mail')); }

    private static function mailThrottle(string $email): void
    {
        Throttle::hit('rmail|' . $email, 5, 3600);
        Throttle::hit('rmailip|' . ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 20, 3600);
    }

    private static function newAccount(string $email): array
    {
        $now = time();
        $id = Ulid::new();
        Db::insert('racer_accounts', ['id' => $id, 'email' => $email, 'pw_hash' => null, 'active' => 1, 'verified_at' => null, 'pending_email' => '',
            'lang' => I18n::lang(), 'created_at' => $now, 'updated_at' => $now]);
        return Db::one('SELECT * FROM racer_accounts WHERE id = ?', [$id]);
    }

    public static function email(string $email): string
    {
        $e = mb_strtolower(trim($email));
        if (!filter_var($e, FILTER_VALIDATE_EMAIL)) throw new ApiError('VALIDATION', I18n::t('racer.bad_email'), ['email' => I18n::t('racer.bad_email')]);
        return $e;
    }

    /** Přihlášení odkazem, obnova hesla, nové potvrzení – odpověď je vždy stejná. purpose: login | reset | verify */
    public static function requestMail(string $email, string $purpose): void
    {
        self::needMail();
        $email = self::email($email);
        self::mailThrottle($email);
        $a = Db::one('SELECT * FROM racer_accounts WHERE email = ? AND active = 1', [$email]);
        if (!$a) return;
        // neověřený účet (potvrzovací e-mail se ztratil): místo přihlášení / obnovy pošleme potvrzení znovu
        if ($a['verified_at'] === null) { self::resendPending($a); return; }
        if ($purpose === 'verify') return;
        $l = self::lang($a);
        if ($purpose === 'login') self::mail($a, $email, 'login', ['url' => self::url('odkaz/' . self::issue($a['id'], 'login', self::LINK_TTL), $l), 'min' => self::LINK_TTL / 60]);
        else self::mail($a, $email, 'reset', ['url' => self::url('heslo/' . self::issue($a['id'], 'reset', self::RESET_TTL), $l), 'h' => self::RESET_TTL / 3600]);
    }

    private static function lastData(string $accId, string $purpose): ?array
    {
        $t = Db::one('SELECT data FROM racer_tokens WHERE account_id = ? AND purpose = ? ORDER BY created_at DESC, rowid DESC LIMIT 1', [$accId, $purpose]);
        return $t ? (json_decode((string)$t['data'], true) ?: []) : null;
    }

    private static function sendVerify(array $a, array $data): void
    {
        self::mail($a, $a['email'], 'verify', ['url' => self::url('overit/' . self::issue($a['id'], 'verify', self::VERIFY_TTL, $data), self::lang($a))]);
    }

    /** Neověřený účet: znovu potvrzovací odkaz (účet s heslem), nebo odkaz pro nastavení hesla (účet z přihlášky). */
    private static function resendPending(array $a): bool
    {
        if ($a['verified_at'] !== null) return false;
        $v = self::lastData($a['id'], 'verify');
        if ($a['pw_hash'] !== null || $v !== null) self::sendVerify($a, $v ?? []);
        else self::mail($a, $a['email'], 'setup', ['url' => self::url('heslo/' . self::issue($a['id'], 'setup', self::SETUP_TTL, self::lastData($a['id'], 'setup') ?? []), self::lang($a))]);
        self::as($a['id'], fn() => Audit::log('racer.verify_resend', $a['id']));
        return true;
    }

    public static function useLoginLink(string $tok): array
    {
        [$a, $d] = self::find($tok, ['login'], true);
        if (!empty($d['person_id'])) self::attach($a['id'], $d['person_id'], 'přihláška');
        return self::startSession($a, 'link');
    }

    /** Údaje pro stránku s odkazem (nastavení hesla, potvrzení e-mailu) – odkaz se nespotřebuje. */
    public static function checkToken(string $tok): array
    {
        [$a, $d] = self::find($tok, ['setup', 'reset', 'verify', 'email'], false);
        return ['purpose' => $d['purpose'], 'email' => $d['purpose'] === 'email' ? (string)($d['email'] ?? '') : $a['email'], 'has_password' => $a['pw_hash'] !== null];
    }

    // ---------- účet z přihlášky ----------

    /** Krátkodobý lístek pro stránku po odeslání přihlášky (tlačítko „Vytvořit účet“ mačká ten, kdo přihlášku poslal). */
    public static function offerTicket(string $entryId): string
    {
        $ts = time();
        return $entryId . '.' . $ts . '.' . substr(Config::sign('racer-offer:' . $entryId . ':' . $ts), 0, 32);
    }

    /** „Vytvořit účet“ po přihlášce: odkaz pro nastavení hesla (nový účet), nebo odkaz pro přihlášení (účet už je). @return string zamaskovaný e-mail */
    public static function offer(string $ticket): string
    {
        self::needMail();
        $bad = new ApiError('VALIDATION', I18n::t('racer.offer_expired'));
        if (!preg_match('/^([0-9A-HJKMNP-TV-Z]{26})\.(\d+)\.([a-f0-9]{32})$/', $ticket, $m)) throw $bad;
        [, $eid, $ts, $sig] = $m;
        if ((int)$ts < time() - self::TICKET_TTL || !hash_equals(substr(Config::sign('racer-offer:' . $eid . ':' . $ts), 0, 32), $sig)) throw $bad;
        $e = Db::one('SELECT e.person_id, e.race_id, p.email FROM entries e JOIN persons p ON p.id = e.person_id WHERE e.id = ?', [$eid]) ?? throw $bad;
        $email = mb_strtolower(trim((string)$e['email']));
        if ($email === '') throw new ApiError('VALIDATION', I18n::t('racer.offer_no_mail'));
        self::mailThrottle($email);
        $a = Db::one('SELECT * FROM racer_accounts WHERE email = ?', [$email]);
        if (!$a || ($a['verified_at'] === null && $a['pw_hash'] === null)) {
            $a ??= self::newAccount($email);
            self::mail($a, $email, 'offer', ['url' => self::url('heslo/' . self::issue($a['id'], 'setup', self::SETUP_TTL, ['person_id' => $e['person_id']]), self::lang($a))]);
            self::as($a['id'], fn() => Audit::log('racer.offer', $a['id'], [], $e['race_id']));
        } else {
            self::mail($a, $email, 'have', ['url' => self::url('odkaz/' . self::issue($a['id'], 'login', self::LINK_TTL * 3, ['person_id' => $e['person_id']]), self::lang($a))]);
        }
        return self::mask($email);
    }

    public static function mask(string $email): string
    {
        [$u, $d] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($u, 0, 2) . str_repeat('•', max(1, min(6, mb_strlen($u) - 2))) . '@' . $d;
    }

    /** Nastavení hesla odkazem (z přihlášky nebo obnova): ověří e-mail, napojí osobu a přihlásí. */
    public static function setPassword(string $tok, string $pw, string $pw2): array
    {
        if ($pw !== $pw2) throw new ApiError('VALIDATION', I18n::t('racer.pw_mismatch'), ['password2' => I18n::t('racer.pw_mismatch')]);
        \Sup\Api\SystemApi::checkPassword($pw, 'password');
        [$a, $d] = self::find($tok, ['setup', 'reset'], true);
        Db::exec('UPDATE racer_accounts SET pw_hash = ?, verified_at = COALESCE(verified_at, ?), updated_at = ? WHERE id = ?', [Auth::hashPassword($pw), time(), time(), $a['id']]);
        self::logoutOthers($a['id']);
        Throttle::clear('rpw|' . $a['email']);
        if (!empty($d['person_id'])) self::attach($a['id'], $d['person_id'], 'přihláška');
        self::as($a['id'], fn() => Audit::log($d['purpose'] === 'setup' ? 'racer.create' : 'racer.password_reset', $a['id'], ['email' => $a['email']]));
        return self::startSession(Db::one('SELECT * FROM racer_accounts WHERE id = ?', [$a['id']]), $d['purpose']);
    }

    /** Napojí účet na osobu, když účet ještě žádnou nemá a osoba nepatří jinému účtu. */
    public static function attach(string $accId, string $personId, string $how): bool
    {
        $acc = Db::one('SELECT * FROM racer_accounts WHERE id = ?', [$accId]);
        if (!$acc || $acc['person_id'] || !Db::val('SELECT 1 FROM persons WHERE id = ?', [$personId])) return false;
        if (Db::val('SELECT 1 FROM racer_accounts WHERE person_id = ?', [$personId])) return false;
        Db::exec('UPDATE racer_accounts SET person_id = ?, updated_at = ? WHERE id = ?', [$personId, time(), $accId]);
        Db::exec("UPDATE persons SET email = ?, updated_at = ? WHERE id = ? AND (email IS NULL OR email = '')", [$acc['email'], time(), $personId]);
        Audit::log('racer.link', $personId, ['account' => $acc['email'], 'how' => $how]);
        return true;
    }

    // ---------- účet bez přihlášky na závod ----------

    public static function signup(array $in): string
    {
        self::needMail();
        $y = (int)$in['birth_year'];
        if ($y < (int)date('Y') - 100 || $y > (int)date('Y') - 3) throw new ApiError('VALIDATION', I18n::t('reg.birth_year'), ['birth_year' => I18n::t('reg.birth_year')]);
        $email = self::email($in['email']);
        if ($in['password'] !== $in['password2']) throw new ApiError('VALIDATION', I18n::t('racer.pw_mismatch'), ['password2' => I18n::t('racer.pw_mismatch')]);
        \Sup\Api\SystemApi::checkPassword($in['password'], 'password');
        if (!$in['consent_gdpr']) throw new ApiError('VALIDATION', I18n::t('reg.need_gdpr'), ['consent_gdpr' => I18n::t('reg.need_gdpr')]);
        self::mailThrottle($email);
        $a = Db::one('SELECT * FROM racer_accounts WHERE email = ?', [$email]);
        if ($a && $a['verified_at'] !== null) {
            // účet už existuje – nic neprozradíme, jen pošleme e-mail majiteli adresy
            self::mail($a, $email, 'exists', ['url' => self::url('prihlaseni', self::lang($a))]);
            return self::mask($email);
        }
        $a ??= self::newAccount($email);
        Db::exec('UPDATE racer_accounts SET pw_hash = ?, lang = ?, updated_at = ? WHERE id = ?', [Auth::hashPassword($in['password']), I18n::lang(), time(), $a['id']]);
        self::sendVerify($a, ['first_name' => trim(preg_replace('/\s+/u', ' ', $in['first_name'])), 'last_name' => trim(preg_replace('/\s+/u', ' ', $in['last_name'])),
            'birth_year' => $y, 'gender' => $in['gender']]);
        return self::mask($email);
    }

    /** Potvrzení nového účtu: napojení na osobu (stejný e-mail), jinak žádost o propojení / nová osoba. Přihlásí. */
    public static function verify(string $tok): array
    {
        [$a, $d] = self::find($tok, ['verify'], true);
        Db::exec('UPDATE racer_accounts SET verified_at = ?, updated_at = ? WHERE id = ?', [time(), time(), $a['id']]);
        $claim = self::as($a['id'], fn() => self::linkPerson($a, $d));
        self::as($a['id'], fn() => Audit::log('racer.create', $a['id'], ['email' => $a['email'], 'claim' => $claim]));
        return self::startSession(Db::one('SELECT * FROM racer_accounts WHERE id = ?', [$a['id']]), 'verify') + ['claim' => $claim];
    }

    /** @return bool čeká na propojení správcem */
    private static function linkPerson(array $a, array $d): bool
    {
        if (Db::val('SELECT person_id FROM racer_accounts WHERE id = ?', [$a['id']])) return false;
        if (($d['first_name'] ?? '') === '') return false;
        $pid = Persons::match($d['first_name'], $d['last_name'], $d['birth_year'] ?? null);
        if ($pid) {
            $pe = mb_strtolower((string)Db::val('SELECT email FROM persons WHERE id = ?', [$pid]));
            if ($pe === mb_strtolower($a['email']) && self::attach($a['id'], $pid, 'e-mail')) return false;
            Db::exec("UPDATE person_changes SET status = 'dropped', resolved_at = ? WHERE field = 'claim' AND status = 'open' AND account_id = ?", [time(), $a['id']]);
            Db::insert('person_changes', ['id' => Ulid::new(), 'person_id' => $pid, 'account_id' => $a['id'], 'field' => 'claim', 'old_value' => '', 'new_value' => $a['email'],
                'status' => 'open', 'note' => '', 'created_at' => time()]);
            Audit::log('racer.claim', $pid, ['account' => $a['email']]);
            $who = trim($d['first_name'] . ' ' . $d['last_name']);
            Notify::admins('admin_req', ['Žádost o propojení účtu: ' . $who, $a['email'] . ' – závodník v registru má jiný e-mail.'],
                ['Account link request: ' . $who, $a['email'] . ' – the athlete in the register has a different e-mail.'], Notify::adminUrl('accounts'));   // 2.9.7
            return true;
        }
        $pid = Persons::save(null, ['first_name' => $d['first_name'], 'last_name' => $d['last_name'], 'gender' => $d['gender'] ?? 'X', 'birth_year' => $d['birth_year'] ?? null,
            'nation' => \Sup\Fed\People::nat(), 'email' => $a['email']], 'web');
        Db::exec('UPDATE persons SET consent_gdpr = 1 WHERE id = ?', [$pid]);
        Persons::consent($pid, 'gdpr', true, 'account');
        self::attach($a['id'], $pid, 'nový závodník');
        return false;
    }

    /** Potvrzení změny e-mailu. */
    public static function confirmEmail(string $tok): array
    {
        [$a, $d] = self::find($tok, ['email'], true);
        $new = mb_strtolower((string)($d['email'] ?? ''));
        if ($new === '' || Db::val('SELECT 1 FROM racer_accounts WHERE email = ? AND id <> ?', [$new, $a['id']])) throw new ApiError('VALIDATION', I18n::t('racer.email_taken'));
        Db::exec("UPDATE racer_accounts SET email = ?, pending_email = '', updated_at = ? WHERE id = ?", [$new, time(), $a['id']]);
        if ($a['person_id']) Db::exec('UPDATE persons SET email = ?, updated_at = ? WHERE id = ?', [$new, time(), $a['person_id']]);
        self::as($a['id'], fn() => Audit::log('racer.email', $a['id'], ['email' => [$a['email'], $new]]));
        $cur = self::load();
        return ['email' => $new, 'logged' => $cur !== null && $cur['account']['id'] === $a['id']];
    }

    public static function requestEmailChange(array $acc, string $email): void
    {
        self::needMail();
        $email = self::email($email);
        if ($email === mb_strtolower($acc['email'])) return;
        if (Db::val('SELECT 1 FROM racer_accounts WHERE email = ?', [$email])) throw new ApiError('VALIDATION', I18n::t('racer.email_taken'), ['email' => I18n::t('racer.email_taken')]);
        self::mailThrottle($email);
        Db::exec('UPDATE racer_accounts SET pending_email = ?, updated_at = ? WHERE id = ?', [$email, time(), $acc['id']]);
        self::mail($acc, $email, 'email', ['url' => self::url('email/' . self::issue($acc['id'], 'email', self::EMAIL_TTL, ['email' => $email]), self::lang($acc))]);
    }

    // ---------- správce ----------

    /** Ruční potvrzení účtu (pošta na adresu nechodí). Napojí osobu stejně jako potvrzovací odkaz. */
    public static function adminVerify(string $id): bool
    {
        $a = Db::one('SELECT * FROM racer_accounts WHERE id = ? AND active = 1', [$id]) ?? throw new ApiError('NOT_FOUND');
        if ($a['verified_at'] !== null) throw new ApiError('VALIDATION', I18n::t('racer.already'));
        $d = self::lastData($id, 'verify');
        $s = self::lastData($id, 'setup');
        Db::exec("UPDATE racer_tokens SET used_at = ? WHERE account_id = ? AND purpose = 'verify' AND used_at IS NULL", [time(), $id]);
        Db::exec('UPDATE racer_accounts SET verified_at = ?, updated_at = ? WHERE id = ?', [time(), time(), $id]);
        $claim = false;
        if ($d !== null) $claim = self::linkPerson($a, $d);
        elseif (!empty($s['person_id'])) self::attach($id, $s['person_id'], 'správce');
        Audit::log('racer.verify_admin', $id, ['email' => $a['email'], 'claim' => $claim]);
        if (Mailer::ready()) {
            try { self::mail($a, $a['email'], 'confirmed', ['url' => self::url('prihlaseni', $a['lang'])], $a['lang']); } catch (ApiError $e) { error_log('[sup2] racer mail: ' . $e->getMessage()); }
        }
        return $claim;
    }

    public static function adminResend(string $id): void
    {
        self::needMail();
        $a = Db::one('SELECT * FROM racer_accounts WHERE id = ? AND active = 1', [$id]) ?? throw new ApiError('NOT_FOUND');
        self::mailThrottle($a['email']);
        if (!self::resendPending($a)) throw new ApiError('VALIDATION', I18n::t('racer.already'));
    }

    /** Jméno osoby z dat potvrzovacího odkazu (pro přehled neověřených účtů). */
    public static function pendingName(string $accId): string
    {
        $d = self::lastData($accId, 'verify') ?? self::lastData($accId, 'setup') ?? [];
        $n = trim(($d['last_name'] ?? '') . ' ' . ($d['first_name'] ?? ''));
        if ($n === '' && !empty($d['person_id'])) $n = (string)Db::val("SELECT last_name || ' ' || first_name FROM persons WHERE id = ?", [$d['person_id']]);
        return $n;
    }

    /** Smaže účet (závodník sám nebo správce): kontakty a fotka osoby pryč, souhlasy se zveřejněním odvolané. Výsledky zůstávají. */
    public static function delete(array $acc, string $by): void
    {
        $pid = $acc['person_id'];
        if ($pid) {
            $p = Db::one('SELECT photo, consent_publish, consent_photo FROM persons WHERE id = ?', [$pid]);
            Photos::delete($p['photo'] ?? null);
            Db::exec('UPDATE persons SET email = NULL, phone = NULL, photo = NULL, consent_publish = 0, consent_photo = 0, updated_at = ? WHERE id = ?', [time(), $pid]);
            Db::exec('UPDATE entries SET consent_publish = 0, consent_photo = 0, updated_at = ? WHERE person_id = ?', [time(), $pid]);
            foreach (['public', 'photo'] as $k) Persons::consent($pid, $k, false, 'account-delete');
            foreach (Db::all('SELECT DISTINCT race_id FROM entries WHERE person_id = ?', [$pid]) as $r) Db::exec('UPDATE races SET rev = rev + 1 WHERE id = ?', [$r['race_id']]);
        }
        Db::exec("UPDATE person_changes SET status = 'dropped', resolved_at = ? WHERE account_id = ? AND status = 'open'", [time(), $acc['id']]);
        Audit::log('racer.delete', $acc['id'], ['email' => $acc['email'], 'person' => $pid, 'by' => $by]);
        \Sup\Fed\RankRequests::forgetAccount((string)$acc['id']);   // 2.9.14: doklady žádostí o ranking
        Notify::forget('racer', (string)$acc['id']);   // 2.9.6: zařízení, volby a zvoneček
        Db::exec('DELETE FROM racer_accounts WHERE id = ?', [$acc['id']]);
    }
}
