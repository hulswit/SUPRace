<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Api\OpsApi;
use Sup\Api\RegApi;
use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Mailer;
use Sup\Core\Throttle;
use Sup\Core\Ulid;

/**
 * Trenéři / správci klubu (2.9.2, jako 0.21 Race\Coaches). Role je navázaná na účet závodníka: závodník o ni požádá (open), správce
 * federace schválí (active) nebo zamítne (rejected), později může odebrat (revoked). Klub = klub z registru (clubs).
 * Odkaz pro klub (club_links) je doplněk bez účtu: pořadatel ho vytvoří pro jeden závod a jeden klub, v databázi je jen sha256 tokenu.
 */
final class Coaches
{
    private static function org(): string { return (string)(Config::get('org', [])['name'] ?? 'SUP'); }

    private static function accName(string $accId): string
    {
        $a = Db::one('SELECT a.email, p.first_name, p.last_name FROM racer_accounts a LEFT JOIN persons p ON p.id = a.person_id WHERE a.id = ?', [$accId]);
        return $a ? trim(($a['first_name'] ? $a['first_name'] . ' ' . $a['last_name'] . ' ' : '') . '<' . $a['email'] . '>') : '';
    }

    /** Žádost o roli správce klubu z účtu závodníka. */
    public static function request(array $acc, string $club, string $note): void
    {
        $club = trim($club);
        $bad = fn(string $k) => new ApiError('VALIDATION', I18n::t($k), ['club' => I18n::t($k)]);
        if ($club === '') throw $bad('coach.club_empty');
        $cid = Clubs::find($club) ?? throw $bad('coach.club_unknown');
        $name = (string)Db::val('SELECT name FROM clubs WHERE id = ?', [$cid]);
        $dup = Db::one("SELECT status FROM club_coaches WHERE account_id = ? AND club_id = ? AND status IN ('open', 'active')", [$acc['id'], $cid]);
        if ($dup) throw $bad($dup['status'] === 'active' ? 'coach.have' : 'coach.waiting');
        if ((int)Db::val('SELECT COUNT(*) FROM club_coaches WHERE account_id = ? AND created_at > ?', [$acc['id'], time() - 86400]) >= 5) throw new ApiError('VALIDATION', I18n::t('coach.too_many'));
        $note = mb_substr(trim($note), 0, 1000);
        $id = Ulid::new();
        Db::insert('club_coaches', ['id' => $id, 'account_id' => $acc['id'], 'club_id' => $cid, 'club' => $name, 'status' => 'open', 'note' => $note, 'answer' => '', 'created_at' => time()]);
        Audit::log('coach.request', $id, ['club' => $name] + ($note !== '' ? ['note' => $note] : []));
        Notify::admins('admin_req', ['Žádost o roli trenéra: ' . $name, self::accName($acc['id']) . ($note !== '' ? ' – ' . mb_substr($note, 0, 200) : '')],
            ['Coach role request: ' . $name, self::accName($acc['id']) . ($note !== '' ? ' – ' . mb_substr($note, 0, 200) : '')], Notify::adminUrl('accounts'));   // 2.9.7
        // e-mail správcům federace (best effort)
        if (Mailer::ready()) {
            $url = OpsApi::baseUrl() . 'administrace#accounts';
            foreach (Db::all("SELECT email, lang FROM users WHERE role = 'admin' AND active = 1") as $u) {
                try { Mailer::send($u['email'], self::tl($u['lang'], 'cm.req.subj', ['club' => $name]), self::tl($u['lang'], 'cm.req.text', ['who' => self::accName($acc['id']), 'club' => $name,
                    'note' => $note !== '' ? "\n" . $note . "\n" : '', 'url' => $url])); } catch (\Throwable $e) { error_log('[sup2] coach mail: ' . $e->getMessage()); }
            }
        }
    }

    private static function tl(string $lang, string $key, array $p = []): string
    {
        $prev = I18n::lang();
        I18n::set($lang);
        try { return I18n::t($key, $p + ['org' => self::org()]); } finally { I18n::set($prev); }
    }

    public static function ofAccount(string $accId): array
    {
        return array_map(fn($r) => ['id' => $r['id'], 'club_id' => $r['club_id'], 'club' => $r['club'], 'status' => $r['status'], 'note' => $r['note'], 'answer' => $r['answer'], 'at' => (int)$r['created_at']],
            Db::all('SELECT * FROM club_coaches WHERE account_id = ? ORDER BY created_at DESC LIMIT 20', [$accId]));
    }

    /** Schválené kluby účtu: [{id, name}]. */
    public static function clubsOf(string $accId): array
    {
        return Db::all("SELECT DISTINCT c.id, c.name FROM club_coaches x JOIN clubs c ON c.id = x.club_id WHERE x.account_id = ? AND x.status = 'active' ORDER BY c.name", [$accId]);
    }

    /** Kontext trenéra pro klub (ověří schválenou roli). */
    public static function coachCtx(array $r, string $clubId): array
    {
        $c = Db::one("SELECT c.id, c.name FROM club_coaches x JOIN clubs c ON c.id = x.club_id WHERE x.account_id = ? AND x.club_id = ? AND x.status = 'active'", [$r['account']['id'], $clubId])
            ?? throw new ApiError('FORBIDDEN', I18n::t('coach.not_yours'));
        $p = $r['account']['person_id'] ? Db::one('SELECT first_name, last_name FROM persons WHERE id = ?', [$r['account']['person_id']]) : null;
        $who = $p ? $p['first_name'] . ' ' . $p['last_name'] : $r['account']['email'];
        return ['club_id' => $c['id'], 'club' => $c['name'], 'race_id' => null, 'link' => false, 'via' => 'trenér ' . $who . ' (' . $c['name'] . ')', 'by' => $c['name'] . ' (' . $who . ')'];
    }

    /** Přehled pro správce federace: čekající žádosti, aktivní role, posledních 30 vyřízených. */
    public static function admin(): array
    {
        $row = fn(array $r) => ['id' => $r['id'], 'club' => $r['club'], 'status' => $r['status'], 'note' => $r['note'], 'answer' => $r['answer'], 'at' => (int)$r['created_at'],
            'resolved_at' => $r['resolved_at'] === null ? null : (int)$r['resolved_at'], 'email' => (string)$r['email'],
            'person' => $r['first_name'] !== null ? trim($r['last_name'] . ' ' . $r['first_name']) : '', 'person_club' => (string)($r['pclub'] ?? '')];
        $q = "SELECT x.*, a.email, p.first_name, p.last_name, c.name AS pclub FROM club_coaches x JOIN racer_accounts a ON a.id = x.account_id
            LEFT JOIN persons p ON p.id = a.person_id LEFT JOIN clubs c ON c.id = p.club_id WHERE ";
        return [
            'open' => array_map($row, Db::all($q . "x.status = 'open' ORDER BY x.created_at")),
            'active' => array_map($row, Db::all($q . "x.status = 'active' ORDER BY x.club, x.created_at")),
            'done' => array_map($row, Db::all($q . "x.status IN ('rejected', 'revoked') ORDER BY x.resolved_at DESC LIMIT 30")),
        ];
    }

    /** Schválení / zamítnutí žádosti; trenér dostane e-mail. */
    public static function resolve(string $id, bool $ok, string $answer): void
    {
        $r = Db::one('SELECT * FROM club_coaches WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
        if ($r['status'] !== 'open') throw new ApiError('VALIDATION', I18n::t('coach.resolved'));
        $answer = mb_substr(trim($answer), 0, 1000);
        if (!$ok && $answer === '') throw new ApiError('VALIDATION', I18n::t('coach.reason'), ['answer' => I18n::t('coach.reason')]);
        Db::update('club_coaches', ['status' => $ok ? 'active' : 'rejected', 'answer' => $answer, 'resolved_at' => time(), 'resolved_by' => Auth::actor()], 'id = ?', [$id]);
        Audit::log($ok ? 'coach.approve' : 'coach.reject', $id, ['club' => $r['club'], 'who' => self::accName($r['account_id'])] + ($answer !== '' ? ['answer' => $answer] : []));
        // 2.9.6: vyřízení žádosti i ve zvonečku účtu (push); e-mail jako dosud
        Notify::account((string)$r['account_id'], [$ok ? 'Role trenéra schválena: ' . $r['club'] : 'Žádost o roli trenéra zamítnuta: ' . $r['club'], $ok ? 'Klub spravujete v účtu → Můj klub.' : $answer],
            [$ok ? 'Coach role approved: ' . $r['club'] : 'Coach role request rejected: ' . $r['club'], $ok ? 'Manage your club in your account → My club.' : $answer], Notify::base() . 'ucet.php#/klub');
        $acc = Db::one('SELECT email, lang FROM racer_accounts WHERE id = ?', [$r['account_id']]);
        if (!$acc || !Mailer::ready()) return;
        $l = $acc['lang'] === 'en' ? 'en' : 'cs';
        $url = Racers::url('klub', $l);
        try { Mailer::send($acc['email'], self::tl($l, $ok ? 'cm.ok.subj' : 'cm.no.subj', ['club' => $r['club']]),
            self::tl($l, $ok ? 'cm.ok.text' : 'cm.no.text', ['club' => $r['club'], 'url' => $url, 'answer' => $answer])); } catch (\Throwable $e) { error_log('[sup2] coach mail: ' . $e->getMessage()); }
    }

    public static function revoke(string $id): void
    {
        $r = Db::one("SELECT * FROM club_coaches WHERE id = ? AND status = 'active'", [$id]) ?? throw new ApiError('NOT_FOUND');
        Db::update('club_coaches', ['status' => 'revoked', 'resolved_at' => time(), 'resolved_by' => Auth::actor()], 'id = ?', [$id]);
        Audit::log('coach.revoke', $id, ['club' => $r['club'], 'who' => self::accName($r['account_id'])]);
    }

    // ---------- odkaz pro klub (bez účtu) ----------

    /** Konec platnosti: uzávěrka přihlášek, jinak konec prvního dne závodu; nejvýš 120 dní. */
    private static function linkExpiry(array $race): int
    {
        $s = json_decode((string)$race['settings'], true) ?: [];
        $u = (string)($s['reg_until'] ?? '');
        $end = $u !== '' ? (int)strtotime(strlen($u) === 10 ? "$u 23:59:59" : str_replace('T', ' ', $u) . ':59') : (int)strtotime($race['date_from'] . ' 23:59:59');
        return (int)min(max($end, time() + 3600), time() + 120 * 86400);
    }

    public static function linkUrl(string $token): string { return OpsApi::baseUrl() . 'klub.php?k=' . $token; }

    public static function linkCreate(array $race, string $club): array
    {
        $cid = Clubs::find(trim($club)) ?? throw new ApiError('VALIDATION', I18n::t('coach.club_unknown'), ['club' => I18n::t('coach.club_unknown')]);
        $name = (string)Db::val('SELECT name FROM clubs WHERE id = ?', [$cid]);
        $token = bin2hex(random_bytes(24));
        $exp = self::linkExpiry($race);
        $id = Ulid::new();
        Db::insert('club_links', ['id' => $id, 'race_id' => $race['id'], 'club_id' => $cid, 'club' => $name, 'token_hash' => hash('sha256', $token), 'created_by' => Auth::actor(),
            'created_at' => time(), 'expires_at' => $exp]);
        Audit::log('club_link.create', $id, ['club' => $name, 'expires' => date('Y-m-d H:i', $exp)], $race['id']);
        return ['id' => $id, 'club' => $name, 'url' => self::linkUrl($token), 'expires_at' => $exp];
    }

    public static function links(string $raceId): array
    {
        return array_map(fn($r) => ['id' => $r['id'], 'club' => $r['club'], 'created_at' => (int)$r['created_at'], 'created_by' => (string)$r['who'],
            'expires_at' => (int)$r['expires_at'], 'revoked' => $r['revoked_at'] !== null, 'used_at' => $r['used_at'] === null ? null : (int)$r['used_at'],
            'valid' => $r['revoked_at'] === null && (int)$r['expires_at'] > time()],
            Db::all("SELECT l.*, COALESCE(u.name, l.created_by) AS who FROM club_links l LEFT JOIN users u ON l.created_by = 'u:' || u.id WHERE l.race_id = ? ORDER BY l.created_at DESC", [$raceId]));
    }

    public static function linkRevoke(string $raceId, string $id): void
    {
        $r = Db::one('SELECT * FROM club_links WHERE id = ? AND race_id = ?', [$id, $raceId]) ?? throw new ApiError('NOT_FOUND');
        if ($r['revoked_at'] !== null) return;
        Db::exec('UPDATE club_links SET revoked_at = ? WHERE id = ?', [time(), $id]);
        Audit::log('club_link.revoke', $id, ['club' => $r['club']], $raceId);
    }

    /** Kontext odkazu pro klub podle tokenu; chybné pokusy z jedné IP se omezují. */
    public static function linkCtx(string $token): array
    {
        $l = preg_match('/^[a-f0-9]{48}$/', $token) ? Db::one('SELECT * FROM club_links WHERE token_hash = ?', [hash('sha256', $token)]) : null;
        if (!$l) { Throttle::hit('clublink|' . ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 30, 3600); throw new ApiError('VALIDATION', I18n::t('coach.link_bad')); }
        if ($l['revoked_at'] !== null || (int)$l['expires_at'] < time()) throw new ApiError('VALIDATION', I18n::t('coach.link_expired'));
        if (!$l['club_id']) throw new ApiError('VALIDATION', I18n::t('coach.link_bad'));
        if ($l['used_at'] === null) Db::exec('UPDATE club_links SET used_at = ? WHERE id = ?', [time(), $l['id']]);
        $club = (string)Db::val('SELECT name FROM clubs WHERE id = ?', [$l['club_id']]) ?: $l['club'];
        return ['club_id' => $l['club_id'], 'club' => $club, 'race_id' => $l['race_id'], 'link' => true, 'link_id' => $l['id'], 'expires_at' => (int)$l['expires_at'],
            'via' => 'klub ' . $club . ' (odkaz od pořadatele)', 'by' => $club];
    }

    /** Stav přihlašování pro klub: trenér jen při otevřené online přihlášce, odkaz do uzávěrky i bez online přihlášky (příprava / přihlášky). */
    public static function state(array $race, bool $link): array
    {
        $s = json_decode((string)$race['settings'], true) ?: [];
        $st = RegApi::state($race, $s);
        if ($link && !$st['open'] && in_array($st['why'], ['off', 'status'], true) && in_array($race['status'], ['prep', 'reg'], true) && empty($race['lock_device'])) {
            $u = (string)($s['reg_until'] ?? '');
            $end = $u !== '' ? strtotime(strlen($u) === 10 ? "$u 23:59:59" : str_replace('T', ' ', $u) . ':59') : false;
            if ($end === false || time() <= $end) $st = ['open' => true, 'why' => ''];
        }
        return $st + ['until' => (string)($s['reg_until'] ?? '')];
    }
}
