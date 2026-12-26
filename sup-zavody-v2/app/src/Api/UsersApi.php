<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Core\Config;
use Sup\Core\I18n;
use Sup\Core\Ulid;

/** Uživatelské účty (správce) a vlastní účet. */
final class UsersApi
{
    private const USER = '{ id: string; email: string; name: string; role: "admin" | "organizer" | "judge" | "coach"; lang: "cs" | "en"; active: boolean; last_login: number | null }';

    public static function fns(): array
    {
        return [
            'usersList' => [
                'auth' => 'admin',
                'ret' => self::USER . '[]',
                'run' => fn() => array_map([self::class, 'row'], Db::all('SELECT id, email, name, role, lang, active, last_login FROM users ORDER BY name COLLATE NOCASE')),
            ],
            'userSave' => [
                'auth' => 'admin', 'write' => true,
                'args' => [
                    'id' => ['type' => 'ulid', 'opt' => true],
                    'email' => 'email',
                    'name' => ['type' => 'string', 'min' => 2, 'max' => 120],
                    'role' => ['type' => 'enum', 'values' => Auth::ROLES],
                    'lang' => ['type' => 'enum', 'values' => I18n::LANGS, 'opt' => true, 'def' => 'cs'],
                    'active' => ['type' => 'bool', 'opt' => true, 'def' => true],
                    'password' => ['type' => 'string', 'max' => 200, 'opt' => true],
                ],
                'ret' => self::USER,
                'run' => function (array $a) {
                    $me = Auth::user();
                    $dup = Db::val('SELECT id FROM users WHERE email = ? AND id IS NOT ?', [$a['email'], $a['id'] ?? null]);
                    if ($dup) throw new ApiError('VALIDATION', I18n::t('user.exists'), ['email' => I18n::t('user.exists')]);
                    $pw = $a['password'] ?? '';
                    if ($pw !== '') SystemApi::checkPassword($pw, 'password');
                    if (isset($a['id'])) {
                        $old = Db::one('SELECT * FROM users WHERE id = ?', [$a['id']]) ?? throw new ApiError('NOT_FOUND');
                        if ($a['id'] === $me['id'] && ($a['role'] !== 'admin' || !$a['active'])) throw new ApiError('VALIDATION', I18n::t('user.self'));
                        $row = ['email' => $a['email'], 'name' => $a['name'], 'role' => $a['role'], 'lang' => $a['lang'], 'active' => (int)$a['active']];
                        if ($pw !== '') $row['pw_hash'] = Auth::hashPassword($pw);
                        Db::update('users', $row, 'id = ?', [$a['id']]);
                        if ($pw !== '' || !$a['active'] || $old['role'] !== $a['role']) Auth::killUser($a['id'], $a['id'] === $me['id'] ? Auth::session()['id'] : null);
                        $id = $a['id'];
                        $ch = \Sup\Core\AuditText::diff($old, $row, ['email', 'name', 'role', 'lang', 'active']);
                        if ($pw !== '') $ch['password'] = ['', '***'];
                        Audit::log('user.save', $id, ['changes' => $ch]);
                    } else {
                        if ($pw === '') throw new ApiError('VALIDATION', I18n::t('auth.pw_weak'), ['password' => I18n::t('auth.pw_weak')]);
                        $id = Ulid::new();
                        Db::insert('users', ['id' => $id, 'email' => $a['email'], 'name' => $a['name'], 'pw_hash' => Auth::hashPassword($pw),
                            'role' => $a['role'], 'lang' => $a['lang'], 'active' => (int)$a['active'], 'created_at' => time()]);
                        Audit::log('user.new', $id, ['email' => $a['email'], 'role' => $a['role']]);
                    }
                    return self::row(Db::one('SELECT id, email, name, role, lang, active, last_login FROM users WHERE id = ?', [$id]));
                },
            ],
            // 2.9.96: pozvánka e-mailem – uživatel si heslo nastaví sám (odkaz platí 7 dní, jednorázový)
            'userInvite' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => ['type' => 'ulid', 'opt' => true], 'email' => ['type' => 'email', 'opt' => true], 'name' => ['type' => 'string', 'max' => 120, 'opt' => true],
                    'role' => ['type' => 'enum', 'values' => Auth::ROLES, 'opt' => true], 'lang' => ['type' => 'enum', 'values' => I18n::LANGS, 'opt' => true, 'def' => 'cs'],
                    'races' => ['type' => 'array', 'of' => 'ulid', 'max' => 200, 'opt' => true, 'def' => []]],
                'ret' => '{ user: ' . self::USER . '; link: string; sent: boolean }',
                'run' => fn(array $a) => self::invite($a),
            ],
            'inviteCheck' => [
                'auth' => 'public', 'rate' => [20, 600],
                'args' => ['token' => ['type' => 'string', 'min' => 20, 'max' => 100]],
                'ret' => '{ email: string; name: string }',
                'run' => function (array $a) {
                    $u = self::byToken($a['token']);
                    return ['email' => (string)$u['email'], 'name' => (string)$u['name']];
                },
            ],
            'inviteAccept' => [
                'auth' => 'public', 'write' => true, 'rate' => [10, 600],
                'args' => ['token' => ['type' => 'string', 'min' => 20, 'max' => 100], 'password' => ['type' => 'string', 'max' => 200]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $u = self::byToken($a['token']);
                    SystemApi::checkPassword($a['password'], 'password');
                    Db::exec('UPDATE users SET pw_hash = ?, active = 1 WHERE id = ?', [Auth::hashPassword($a['password']), $u['id']]);
                    Db::exec('DELETE FROM user_tokens WHERE user_id = ?', [$u['id']]);
                    Auth::killUser($u['id']);
                    Audit::log('user.invite_accept', $u['id'], [], null);
                    Auth::login($u['id']);
                    return null;
                },
            ],
            'passwordChange' => [
                'auth' => 'user', 'write' => true, 'rate' => [8, 600],
                'args' => ['old' => ['type' => 'string', 'min' => 1, 'max' => 200], 'new' => ['type' => 'string', 'max' => 200]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $u = Auth::user();
                    $hash = (string)Db::val('SELECT pw_hash FROM users WHERE id = ?', [$u['id']]);
                    if (!password_verify($a['old'], $hash)) throw new ApiError('VALIDATION', I18n::t('auth.bad'), ['old' => I18n::t('auth.bad')]);
                    SystemApi::checkPassword($a['new'], 'new');
                    Db::exec('UPDATE users SET pw_hash = ? WHERE id = ?', [Auth::hashPassword($a['new']), $u['id']]);
                    Auth::killUser($u['id'], Auth::session()['id']);
                    Audit::log('user.password', $u['id']);
                    return null;
                },
            ],
            'meSave' => [
                'auth' => 'user', 'write' => true,
                'args' => ['name' => ['type' => 'string', 'min' => 2, 'max' => 120], 'lang' => ['type' => 'enum', 'values' => I18n::LANGS]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $ch = \Sup\Core\AuditText::diff(Auth::user(), $a, ['name', 'lang']);
                    Db::update('users', ['name' => $a['name'], 'lang' => $a['lang']], 'id = ?', [Auth::user()['id']]);
                    Audit::log('user.me', Auth::user()['id'], $ch ? ['changes' => $ch] : []);
                    return null;
                },
            ],
        ];
    }

    private static function row(array $r): array
    {
        $r['active'] = (bool)$r['active'];
        return $r;
    }

    /** 2.9.96: založí (nebo najde) uživatele a pošle mu odkaz pro nastavení hesla. */
    private static function invite(array $a): array
    {
        if (isset($a['id'])) {
            $u = Db::one('SELECT * FROM users WHERE id = ?', [$a['id']]) ?? throw new ApiError('NOT_FOUND');
        } else {
            $email = (string)($a['email'] ?? ''); $name = trim((string)($a['name'] ?? ''));
            if ($email === '') throw new ApiError('VALIDATION', I18n::t('err.VALIDATION'), ['email' => I18n::t('err.VALIDATION')]);
            if (mb_strlen($name) < 2) throw new ApiError('VALIDATION', I18n::t('err.VALIDATION'), ['name' => I18n::t('err.VALIDATION')]);
            if (Db::val('SELECT 1 FROM users WHERE email = ?', [$email])) throw new ApiError('VALIDATION', I18n::t('user.exists'), ['email' => I18n::t('user.exists')]);
            $id = Ulid::new();
            Db::insert('users', ['id' => $id, 'email' => $email, 'name' => $name, 'pw_hash' => '', 'role' => $a['role'] ?? 'organizer', 'lang' => $a['lang'], 'active' => 1, 'created_at' => time()]);
            foreach (array_unique($a['races']) as $rid) if (Db::val('SELECT 1 FROM races WHERE id = ?', [$rid])) Db::insert('user_races', ['user_id' => $id, 'race_id' => $rid]);
            Audit::log('user.new', $id, ['email' => $email, 'role' => $a['role'] ?? 'organizer', 'invite' => 1]);
            $u = Db::one('SELECT * FROM users WHERE id = ?', [$id]);
        }
        $tok = bin2hex(random_bytes(24));
        $now = time();
        Db::exec('DELETE FROM user_tokens WHERE user_id = ? OR expires_at < ?', [$u['id'], $now]);
        Db::insert('user_tokens', ['id' => hash('sha256', $tok), 'user_id' => $u['id'], 'kind' => 'invite', 'created_at' => $now, 'expires_at' => $now + 7 * 86400]);
        $link = OpsApi::baseUrl() . 'administrace#pozvanka/' . $tok;
        $org = (string)(Config::get('org', [])['name'] ?? 'SUP');
        $sent = false;
        if (\Sup\Core\Mailer::ready()) {
            $en = $u['lang'] === 'en';
            \Sup\Core\Mailer::send((string)$u['email'], I18n::t($en ? 'invite.subj_en' : 'invite.subj', ['org' => $org]),
                I18n::t($en ? 'invite.text_en' : 'invite.text', ['org' => $org, 'name' => $u['name'], 'link' => $link, 'by' => (string)(Auth::user()['name'] ?? '')]));
            $sent = true;
        }
        Audit::log('user.invite', $u['id'], ['email' => $u['email'], 'sent' => (int)$sent]);
        return ['user' => self::row(Db::one('SELECT id, email, name, role, lang, active, last_login FROM users WHERE id = ?', [$u['id']])), 'link' => $link, 'sent' => $sent];
    }

    private static function byToken(string $tok): array
    {
        $t = Db::one('SELECT * FROM user_tokens WHERE id = ? AND expires_at > ?', [hash('sha256', $tok), time()]);
        $u = $t ? Db::one('SELECT * FROM users WHERE id = ?', [$t['user_id']]) : null;
        if (!$u) throw new ApiError('NOT_FOUND', I18n::t('invite.bad'));
        return $u;
    }
}
