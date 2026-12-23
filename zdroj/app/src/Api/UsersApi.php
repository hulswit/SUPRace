<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Db;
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
}
