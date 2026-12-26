<?php
declare(strict_types=1);

namespace Sup\Core;

use Sup\Api\ApiError;

/**
 * Přihlášení: náhodný token v cookie (HttpOnly, SameSite=Lax, Secure na https), v databázi jen jeho sha256.
 * Relace účtu platí 14 dní od poslední aktivity, relace PINu do konce platnosti PINu (od 2.2).
 */
final class Auth
{
    public const COOKIE = 'sup2';
    public const TTL = 14 * 86400;
    public const ROLES = ['admin', 'organizer', 'judge', 'coach'];

    private static ?array $sess = null;
    private static bool $loaded = false;

    /** Aktuální relace: [id, kind, user_id, race_id, csrf, user => row|null] nebo null. */
    public static function session(): ?array
    {
        if (self::$loaded) return self::$sess;
        self::$loaded = true;
        $tok = $_COOKIE[self::COOKIE] ?? '';
        if (!is_string($tok) || strlen($tok) !== 64 || !ctype_xdigit($tok)) return null;
        $now = time();
        $s = Db::one('SELECT * FROM sessions WHERE id = ? AND expires_at > ?', [hash('sha256', $tok), $now]);
        if (!$s) return null;
        if ($s['kind'] === 'user') {
            $u = Db::one('SELECT id, email, name, role, lang, active FROM users WHERE id = ?', [$s['user_id']]);
            if (!$u || !$u['active']) return null;
            $s['user'] = $u;
            if ($now - $s['seen_at'] > 300) Db::exec('UPDATE sessions SET seen_at = ?, expires_at = ? WHERE id = ?', [$now, $now + self::TTL, $s['id']]);
        } else {
            $s['user'] = null;
            // 2.9.46: druh PINu – timing (časomíra) nebo manage (správa jednoho závodu jako pořadatel)
            $p = Db::one('SELECT kind, label FROM pins WHERE id = ?', [$s['pin_id']]);
            if (!$p) return null;
            $s['pin_kind'] = (string)$p['kind'];
            $s['pin_label'] = (string)$p['label'];
        }
        return self::$sess = $s;
    }

    public static function user(): ?array { return self::session()['user'] ?? null; }

    /** Kdo jedná za účet závodníka (2.9.1): 'r:<id účtu>' – nastavuje Kernel u funkcí auth 'racer'. */
    public static ?string $as = null;

    public static function actor(): string
    {
        if (self::$as !== null) return self::$as;
        $s = self::session();
        if (!$s) return 'sys';
        return $s['kind'] === 'user' ? 'u:' . $s['user_id'] : 'p:' . $s['pin_id'];
    }

    public static function isAdmin(): bool { return (self::user()['role'] ?? '') === 'admin'; }

    /** Je přihlášený účet s jednou z rolí? */
    public static function hasRole(string ...$roles): bool
    {
        $u = self::user();
        return $u !== null && in_array($u['role'], $roles, true);
    }

    /**
     * Smí uživatel spravovat závod? Jen pořadatel a rozhodčí přiřazení k závodu – i správce federace (jako v 0.21.31+).
     * Výjimka: závody mimo aplikaci (jen výsledky pro seriály a ranking) spravuje správce.
     */
    public static function canRace(string $raceId): bool
    {
        if (self::managePin($raceId)) return true;   // 2.9.46: PIN správy závodu = pořadatel tohoto závodu
        if (self::deskPin($raceId)) return true;     // 2.9.95: PIN Registrace (funkce omezuje Kernel::DESK_FNS)
        $u = self::user();
        if (!$u) return false;
        if (Db::val('SELECT 1 FROM user_races WHERE user_id = ? AND race_id = ?', [$u['id'], $raceId])) return true;
        return $u['role'] === 'admin' && (bool)Db::val('SELECT external FROM races WHERE id = ?', [$raceId]);
    }

    /** Relace PINu správy (2.9.46); s $raceId jen pro tento závod. */
    /** 2.9.89: relace PINu prezentace (stolek u registrace). */
    public static function deskPin(?string $raceId = null): bool
    {
        $s = self::session();
        return $s !== null && $s['kind'] === 'pin' && ($s['pin_kind'] ?? '') === 'desk' && ($raceId === null || $s['race_id'] === $raceId);
    }

    public static function managePin(?string $raceId = null): bool
    {
        $s = self::session();
        return $s !== null && $s['kind'] === 'pin' && ($s['pin_kind'] ?? '') === 'manage' && ($raceId === null || $s['race_id'] === $raceId);
    }

    /** Čitelný PIN zašifrovaný pro pozdější zobrazení pořadateli (2.9.46). */
    public static function sealPin(string $pin): string
    {
        $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'v1:' . base64_encode($n . sodium_crypto_secretbox($pin, $n, self::pinKey()));
    }

    public static function openPin(string $sealed): string
    {
        if (!str_starts_with($sealed, 'v1:')) return '';
        $raw = base64_decode(substr($sealed, 3), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
        $p = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::pinKey());
        return $p === false ? '' : $p;
    }

    private static function pinKey(): string { return hash('sha256', 'race-pin:' . Config::secret(), true); }

    /** Správce federace, který závod nespravuje: vidí jen registraci (bez kontaktů a startovného) a výsledky, vše jen ke čtení. */
    public static function fedViewer(string $raceId): bool
    {
        $s = self::session();
        return $s !== null && $s['kind'] === 'user' && self::isAdmin() && !self::canRace($raceId);
    }

    public static function login(string $userId): array
    {
        $tok = bin2hex(random_bytes(32));
        $now = time();
        $s = ['id' => hash('sha256', $tok), 'kind' => 'user', 'user_id' => $userId, 'pin_id' => null, 'race_id' => null,
            'csrf' => bin2hex(random_bytes(16)), 'created_at' => $now, 'seen_at' => $now, 'expires_at' => $now + self::TTL,
            'ip' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64), 'ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200)];
        Db::insert('sessions', $s);
        Db::exec('UPDATE users SET last_login = ? WHERE id = ?', [$now, $userId]);
        self::cookie($tok, $now + self::TTL);
        $_COOKIE[self::COOKIE] = $tok;
        self::$loaded = false; self::$sess = null;
        return self::session() ?? throw new ApiError('SERVER');
    }

    /** Relace PINu časomíry: jen pro jeden závod, platí do konce platnosti PINu. */
    public static function loginPin(array $pin): array
    {
        $tok = bin2hex(random_bytes(32));
        $now = time();
        Db::insert('sessions', ['id' => hash('sha256', $tok), 'kind' => 'pin', 'user_id' => null, 'pin_id' => $pin['id'], 'race_id' => $pin['race_id'],
            'csrf' => bin2hex(random_bytes(16)), 'created_at' => $now, 'seen_at' => $now, 'expires_at' => (int)$pin['valid_to'],
            'ip' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64), 'ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200)]);
        self::cookie($tok, (int)$pin['valid_to']);
        $_COOKIE[self::COOKIE] = $tok;
        self::$loaded = false; self::$sess = null;
        return self::session() ?? throw new ApiError('SERVER');
    }

    public static function logout(): void
    {
        $s = self::session();
        if ($s) Db::exec('DELETE FROM sessions WHERE id = ?', [$s['id']]);
        self::cookie('', 1);
        unset($_COOKIE[self::COOKIE]);
        self::$loaded = true; self::$sess = null;
    }

    /** Odhlásí všechny relace uživatele (změna hesla, vypnutí účtu). */
    public static function killUser(string $userId, ?string $keepSessionId = null): void
    {
        Db::exec('DELETE FROM sessions WHERE user_id = ? AND id IS NOT ?', [$userId, $keepSessionId]);
    }

    public static function checkCsrf(): void
    {
        $s = self::session();
        $h = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!$s || !hash_equals($s['csrf'], $h)) throw new ApiError('CSRF');
    }

    public static function hashPassword(string $pw): string { return password_hash($pw, PASSWORD_DEFAULT); }

    public static function prune(): void { Db::exec('DELETE FROM sessions WHERE expires_at < ?', [time()]); }

    private static function cookie(string $val, int $exp): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) return;
        $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
        setcookie(self::COOKIE, $val, ['expires' => $exp, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    }

    /** Pro testy. */
    public static function reset(): void { self::$loaded = false; self::$sess = null; self::$as = null; }
}
