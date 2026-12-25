<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Maintenance;
use Sup\Core\Throttle;
use Sup\Core\Ulid;
use Sup\Domain\Org;
use Sup\Ops\DataDir;
use Sup\Ops\Offline;

/** Stav aplikace, instalace, přihlášení, organizace, údržba. */
final class SystemApi
{
    public const ME = '{ kind: "user" | "pin" | null; csrf: string; user: { id: string; email: string; name: string; role: "admin" | "organizer" | "judge" | "coach"; lang: "cs" | "en" } | null; race: { id: string; slug: string; name: string } | null; pin: { kind: "timing" | "manage" | "chip" | "desk"; label: string } | null }';
    private const ORG = '{ name: string; color: string; ink: string; accent: string; langs: ("cs" | "en")[]; logo: string; nat: string }';

    public static function fns(): array
    {
        return [
            'status' => [
                'auth' => 'public', 'pre' => true,
                'ret' => '{ installed: boolean; version: string; maintenance: boolean; org: ' . self::ORG . ' | null; me: ' . self::ME . '; warnings: string[]; local: { race_id: string; name: string; src: string; at: number } | null }',
                'run' => fn() => [
                    'installed' => Config::installed(),
                    'version' => APP_VERSION,
                    'maintenance' => Maintenance::on(),
                    'org' => Config::installed() ? Org::public() : null,
                    'me' => self::me(),
                    'warnings' => Config::installed() && Auth::isAdmin() && !Offline::local() ? self::warnings() : [],
                    'local' => ($l = Offline::local()) ? ['race_id' => (string)$l['race_id'], 'name' => (string)($l['name'] ?? ''), 'src' => (string)($l['src'] ?? ''), 'at' => (int)($l['at'] ?? 0)] : null,
                ],
            ],
            'install' => [
                'auth' => 'public', 'pre' => true, 'write' => true,
                'args' => [
                    'org_name' => ['type' => 'string', 'min' => 2, 'max' => 120],
                    'name' => ['type' => 'string', 'min' => 2, 'max' => 120],
                    'email' => 'email',
                    'password' => ['type' => 'string', 'min' => 1, 'max' => 200],
                    'lang' => ['type' => 'enum', 'values' => I18n::LANGS, 'opt' => true, 'def' => 'cs'],
                ],
                'ret' => self::ME,
                'run' => function (array $a) {
                    if (Config::installed()) throw new ApiError('INSTALLED');
                    self::checkPassword($a['password'], 'password');
                    if (!is_dir(DATA_DIR) && !@mkdir(DATA_DIR, 0770, true)) throw new \RuntimeException('Nelze založit složku dat ' . DATA_DIR);
                    Db::migrate();
                    $id = Ulid::new();
                    Db::insert('users', ['id' => $id, 'email' => $a['email'], 'name' => $a['name'], 'pw_hash' => Auth::hashPassword($a['password']),
                        'role' => 'admin', 'lang' => $a['lang'], 'active' => 1, 'created_at' => time()]);
                    Config::set('org', ['name' => $a['org_name'], 'color' => Org::COLOR, 'accent' => Org::ACCENT, 'langs' => ['cs', 'en']]);
                    Config::writeFile(['secret' => bin2hex(random_bytes(32)), 'installed_at' => time(), 'version' => APP_VERSION]);
                    Auth::login($id);
                    Audit::log('install', $id, ['org' => $a['org_name']]);
                    return self::me();
                },
            ],
            'login' => [
                'auth' => 'public', 'write' => true, 'maint' => true, 'rate' => [8, 600, 'ip+email'],
                'args' => ['email' => 'email', 'password' => ['type' => 'string', 'min' => 1, 'max' => 200]],
                'ret' => self::ME,
                'run' => function (array $a) {
                    $u = Db::one('SELECT id, pw_hash, active FROM users WHERE email = ?', [$a['email']]);
                    // stejná práce i pro neexistující účet (časování neprozradí, že e-mail existuje)
                    $ok = password_verify($a['password'], $u['pw_hash'] ?? '$2y$10$elTBPZi9mUvfPeHYlzW5Y.OxdeETmG/NMgY2RGp8tmOcQ32QQy2JK');
                    if (!$u || !$ok || !$u['active']) throw ApiError::of('VALIDATION', 'auth.bad');
                    if (password_needs_rehash($u['pw_hash'], PASSWORD_DEFAULT)) Db::exec('UPDATE users SET pw_hash = ? WHERE id = ?', [Auth::hashPassword($a['password']), $u['id']]);
                    Auth::logout();
                    Auth::login($u['id']);
                    // úspěšné přihlášení vynuluje počítadlo pokusů (limit hlídá jen neúspěšné pokusy)
                    Throttle::clear('login|' . ($_SERVER['REMOTE_ADDR'] ?? 'cli') . '|' . $a['email']);
                    Audit::log('login', $u['id']);
                    return self::me();
                },
            ],
            'logout' => [
                'auth' => 'public', 'write' => true, 'maint' => true, 'ret' => 'null',
                'run' => function () { if (Auth::session()) Auth::checkCsrf(); Auth::logout(); return null; },
            ],
            'orgSave' => [
                'auth' => 'admin', 'write' => true,
                'args' => [
                    'name' => ['type' => 'string', 'min' => 2, 'max' => 120],
                    'color' => ['type' => 'string', 'max' => 7],
                    'accent' => ['type' => 'string', 'max' => 7, 'opt' => true, 'def' => Org::ACCENT],
                    'langs' => ['type' => 'array', 'of' => ['type' => 'enum', 'values' => I18n::LANGS], 'max' => 2],
                    // 2.9.71: výchozí státní příslušnost závodníků bez státu (prázdné = CZE); null = beze změny
                    'nat' => ['type' => 'string', 'max' => 3, 'opt' => true, 'null' => true, 'def' => null],
                ],
                'ret' => self::ORG,
                'run' => function (array $a) {
                    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $a['color'])) throw new ApiError('VALIDATION', '', ['color' => I18n::t('val.type', ['f' => 'color'])]);
                    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $a['accent'])) throw new ApiError('VALIDATION', '', ['accent' => I18n::t('val.type', ['f' => 'accent'])]);
                    $langs = array_values(array_unique(['cs', ...$a['langs']]));
                    if ($a['nat'] !== null) {
                        $nat = strtoupper(trim($a['nat']));
                        if ($nat !== '' && !preg_match('/^[A-Z]{3}$/', $nat)) throw new ApiError('VALIDATION', '', ['nat' => I18n::t('org.bad_nat')]);
                        $fed = (array)Config::get('fed', []);
                        if (($fed['nat'] ?? '') !== $nat) { $fed['nat'] = $nat; Config::set('fed', $fed); Audit::log('fed.settings', null, ['nat' => $nat ?: 'CZE']); }
                    }
                    Config::set('org', ['name' => $a['name'], 'color' => strtolower($a['color']), 'accent' => strtolower($a['accent']), 'langs' => $langs] + array_intersect_key(Config::get('org', []), ['logo' => 1]));
                    Audit::log('org.save', null, ['name' => $a['name'], 'color' => $a['color'], 'accent' => $a['accent'], 'langs' => $langs]);
                    return Org::public();
                },
            ],
            // 2.9.12: logo organizace (hlavička administrace, tabule, veřejné stránky)
            'orgLogo' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['data' => ['type' => 'string', 'max' => 1500000]],
                'ret' => self::ORG,
                'run' => function (array $a) {
                    $err = Org::saveLogo($a['data']);
                    if ($err !== '') throw new ApiError('VALIDATION', I18n::t($err), ['logo' => I18n::t($err)]);
                    Audit::log('org.logo', null, ['logo' => 'nahráno', 'size' => (int)filesize(Org::logoPath())]);
                    return Org::public();
                },
            ],
            'orgLogoDelete' => [
                'auth' => 'admin', 'write' => true,
                'ret' => self::ORG,
                'run' => function () { Org::deleteLogo(); Audit::log('org.logo', null, ['logo' => 'odebráno']); return Org::public(); },
            ],
            'maintenance' => [
                'auth' => 'admin', 'write' => true, 'maint' => true,
                'args' => ['on' => 'bool'],
                'ret' => '{ maintenance: boolean }',
                'run' => function (array $a) {
                    Maintenance::set($a['on'], Auth::user()['email']);
                    Audit::log($a['on'] ? 'maint.on' : 'maint.off');
                    return ['maintenance' => Maintenance::on()];
                },
            ],
            'dataInfo' => [
                'auth' => 'admin',
                'ret' => '{ path: string; loc: "env" | "path" | "sibling" | "inside"; web: boolean | null; doc_root: string | null; can_move: boolean; target: string; default: string; check: { ok: boolean; label: string; msg: string; warn: boolean }[]; old: { name: string; size: number; files: number }[]; basedir: string }',
                'run' => fn() => DataDir::info(),
            ],
            'dataCheck' => [
                'auth' => 'admin',
                'args' => ['target' => ['type' => 'string', 'min' => 1, 'max' => 500]],
                'ret' => '{ ok: boolean; label: string; msg: string; warn: boolean }[]',
                'run' => fn(array $a) => DataDir::check($a['target']),
            ],
            'dataMove' => [
                'auth' => 'admin', 'write' => true, 'maint' => true, 'tx' => false,
                'args' => ['target' => ['type' => 'string', 'max' => 500], 'confirm' => ['type' => 'string', 'max' => 20]],
                'ret' => '{ target: string; old: string; pointer: boolean; steps: string[]; message: string }',
                'run' => function (array $a) {
                    if (mb_strtoupper(trim($a['confirm'])) !== 'PŘESUNOUT') throw new ApiError('VALIDATION', I18n::t('dd.confirm'), ['confirm' => I18n::t('dd.confirm')]);
                    @set_time_limit(300);
                    return DataDir::move($a['target'], Auth::user()['email']);
                },
            ],
            'dataOldDelete' => [
                'auth' => 'admin', 'write' => true, 'maint' => true,
                'args' => ['name' => ['type' => 'string', 'max' => 40]],
                'ret' => 'null',
                'run' => function (array $a) { DataDir::deleteOld($a['name']); return null; },
            ],
            // 2.9.8: čitelný záznam změn (jako 0.21) – správce vše, pořadatel jen záznamy svého závodu
            'auditList' => [
                'auth' => 'roles:admin,organizer',
                'args' => ['race_id' => ['type' => 'ulid', 'opt' => true], 'before' => ['type' => 'ulid', 'opt' => true], 'limit' => ['type' => 'int', 'min' => 1, 'max' => 500, 'opt' => true, 'def' => 100],
                    'group' => ['type' => 'string', 'max' => 20, 'opt' => true, 'def' => '']],
                'ret' => '{ items: { id: string; at: number; actor: string; actor_name: string; race_id: string | null; race_name: string; action: string; label: string; subject: string; text: string; target: string | null; data: unknown }[]; '
                    . 'more: boolean; groups: { key: string; label: string }[] }',
                'run' => function (array $a) {
                    if (!Auth::isAdmin() && (!isset($a['race_id']) || !Auth::canRace($a['race_id']))) throw new ApiError('FORBIDDEN');
                    $w = []; $p = [];
                    if (isset($a['race_id'])) { $w[] = 'a.race_id = ?'; $p[] = $a['race_id']; }
                    if (isset($a['before'])) { $w[] = 'a.id < ?'; $p[] = $a['before']; }
                    if ($a['group'] !== '' && ($g = \Sup\Core\AuditText::groupWhere($a['group'], $p)) !== null) $w[] = $g;
                    $rows = \Sup\Core\AuditText::rows($w, $p, $a['limit'] + 1);
                    $more = count($rows) > $a['limit'];
                    $en = I18n::lang() === 'en';
                    return ['items' => array_slice($rows, 0, $a['limit']), 'more' => $more,
                        'groups' => array_map(fn($k, $g) => ['key' => $k, 'label' => $g[$en ? 1 : 0]], array_keys(\Sup\Core\AuditText::GROUPS), \Sup\Core\AuditText::GROUPS)];
                },
            ],
        ];
    }

    public static function me(): array
    {
        $s = Config::installed() ? Auth::session() : null;
        return [
            'kind' => $s['kind'] ?? null,
            'csrf' => $s['csrf'] ?? '',
            'user' => isset($s['user']) ? ['id' => $s['user']['id'], 'email' => $s['user']['email'], 'name' => $s['user']['name'], 'role' => $s['user']['role'], 'lang' => $s['user']['lang']] : null,
            'race' => ($s['kind'] ?? '') === 'pin' ? Db::one('SELECT id, slug, name FROM races WHERE id = ?', [$s['race_id']]) : null,
            // 2.9.46: druh PINu (manage = správa závodu v administraci)
            'pin' => ($s['kind'] ?? '') === 'pin' ? ['kind' => in_array($s['pin_kind'] ?? '', ['manage', 'chip', 'desk'], true) ? $s['pin_kind'] : 'timing', 'label' => (string)($s['pin_label'] ?? '')] : null,
        ];
    }

    /** Upozornění pro správce: data ve webu, stará verze PHP. */
    public static function warnings(): array
    {
        $w = [];
        $pub = realpath(ROOT_DIR . '/public') ?: '';
        $data = realpath(DATA_DIR) ?: DATA_DIR;
        if ($pub !== '' && str_starts_with($data . '/', $pub . '/')) $w[] = I18n::t('warn.data_public');
        elseif ($dw = DataDir::warning()) $w[] = $dw;
        if (PHP_VERSION_ID < 80200) $w[] = I18n::t('warn.php', ['v' => PHP_VERSION]);
        return $w;
    }

    public static function checkPassword(string $pw, string $field): void
    {
        if (mb_strlen($pw) < 10) throw new ApiError('VALIDATION', I18n::t('auth.pw_weak'), [$field => I18n::t('auth.pw_weak')]);
    }
}
