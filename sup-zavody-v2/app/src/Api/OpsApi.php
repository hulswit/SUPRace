<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Maintenance;
use Sup\Ops\Backup;
use Sup\Ops\Cron;
use Sup\Ops\Transfer;
use Sup\Ops\Xlsx;

/**
 * Provoz (správce, 2.8.2 jako 0.21): stav serveru a databáze, aktualizace verze (údržba se zálohou, kontrolou a automatickým koncem),
 * plánované úlohy (nastavení, spuštění, běhy, adresa a příkaz pro cron hostingu), zálohy databáze (vytvoření, stažení, obnova,
 * smazání), export záznamu změn, chybový log.
 */
final class OpsApi
{
    private const BACKUP = '{ name: string; at: number; size: number; kind: string }';
    private const MAINT = '{ active: boolean; expired: boolean; since: number | null; by: string; eta: number | null; until: number | null; backup: string; from_version: string; version: string; schema: string; schema_latest: string; warnings: string[]; now: number }';
    private const CHECK = '{ label: string; ok: boolean; msg: string }';
    private const SETTINGS = '{ backup_auto: boolean; backup_keep: number; auto_archive_days: number; cron_lazy: boolean; notif_daily_hour: number }';

    /** Adresa aplikace podle požadavku (kořen webu = public/). */
    public static function baseUrl(): string
    {
        $https = ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off';
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/api.php'))), '/');
        return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
    }

    private static function tail(string $file, int $n): array
    {
        $fh = @fopen($file, 'rb');
        if (!$fh) return [];
        $size = (int)filesize($file);
        fseek($fh, max(0, $size - 32768));
        $txt = (string)stream_get_contents($fh);
        fclose($fh);
        $lines = array_values(array_filter(explode("\n", $txt), fn($l) => trim($l) !== ''));
        return array_map(fn($l) => mb_substr($l, 0, 400), array_slice($lines, -$n));
    }

    public static function state(): array
    {
        $db = Db::path();
        $ext = [];
        foreach (['pdo_sqlite' => 'ops.e_sqlite', 'mbstring' => 'ops.e_mb', 'zip' => 'ops.e_zip', 'zlib' => 'ops.e_zlib', 'openssl' => 'ops.e_ssl'] as $e => $why)
            $ext[] = ['name' => $e, 'ok' => extension_loaded($e), 'why' => $why];
        $count = fn(string $sql) => (int)Db::val($sql);
        $err = DATA_DIR . '/error.log';
        $runs = array_map(fn($r) => ['id' => (int)$r['id'], 'at' => (int)$r['started_at'], 'took' => $r['finished_at'] === null ? null : (int)$r['finished_at'] - (int)$r['started_at'],
            'source' => (string)$r['source'], 'daily' => (bool)$r['daily'], 'ok' => (bool)$r['ok'], 'done' => $r['finished_at'] !== null,
            'report' => (object)(json_decode((string)$r['report'], true) ?: [])], Db::all('SELECT * FROM cron_runs ORDER BY id DESC LIMIT 15'));
        $oc = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        return [
            'app' => ['version' => APP_VERSION, 'schema' => Maintenance::schema(), 'schema_latest' => Backup::latest(), 'php' => PHP_VERSION, 'sapi' => PHP_SAPI,
                'opcache' => is_array($oc) && !empty($oc['opcache_enabled']), 'sqlite' => (string)Db::val('SELECT sqlite_version()'), 'journal' => strtolower((string)Db::val('PRAGMA journal_mode')),
                'db_size' => (int)@filesize($db), 'wal_size' => is_file("$db-wal") ? (int)filesize("$db-wal") : 0, 'disk_free' => ($f = @disk_free_space(DATA_DIR)) === false ? null : (int)$f,
                'data_writable' => is_writable(DATA_DIR), 'ext' => $ext, 'timezone' => date_default_timezone_get(), 'time' => time(),
                'finish' => function_exists('fastcgi_finish_request') ? 'fastcgi' : (function_exists('litespeed_finish_request') ? 'litespeed' : '')],
            'counts' => ['races' => $count('SELECT COUNT(*) FROM races WHERE external = 0'), 'ext' => $count('SELECT COUNT(*) FROM races WHERE external = 1'),
                'entries' => $count("SELECT COUNT(*) FROM entries WHERE status <> 'cancelled'"), 'persons' => $count('SELECT COUNT(*) FROM persons'),
                'clubs' => $count('SELECT COUNT(*) FROM clubs'), 'series' => $count('SELECT COUNT(*) FROM series'), 'users' => $count('SELECT COUNT(*) FROM users'),
                'sessions' => $count('SELECT COUNT(*) FROM sessions WHERE expires_at > ' . time()), 'audit' => $count('SELECT COUNT(*) FROM audit'), 'events' => $count('SELECT COUNT(*) FROM events')],
            'cron' => ['last' => (int)Config::get('cron_last', 0) ?: null, 'last_source' => (string)Config::get('cron_last_source', ''), 'last_daily' => (int)Config::get('cron_last_daily', 0) ?: null,
                'url' => self::baseUrl() . 'cron.php?key=' . Cron::key(), 'cli' => 'php ' . APP_DIR . '/cli.php cron', 'runs' => $runs, 'settings' => Cron::settings()],
            'backups' => Backup::list(),
            'maint' => Maintenance::state(),
            'errors' => ['size' => is_file($err) ? (int)filesize($err) : 0, 'tail' => is_file($err) ? self::tail($err, 40) : []],
        ];
    }

    public static function fns(): array
    {
        $mail = '{ transport: "off" | "smtp" | "mail" | "log"; host: string; port: number; secure: "tls" | "ssl" | ""; user: string; from: string; from_name: string; has_pass: boolean; ready: boolean }';
        return [
            // 2.9.1: odesílání e-mailů (účty závodníků) – heslo SMTP se nikdy nevrací, v databázi je zašifrované
            'mailSettings' => ['auth' => 'admin', 'ret' => $mail, 'run' => fn() => \Sup\Core\Mailer::view()],
            'mailSave' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['transport' => ['type' => 'enum', 'values' => \Sup\Core\Mailer::TRANSPORTS], 'host' => ['type' => 'string', 'max' => 190], 'port' => ['type' => 'int', 'min' => 1, 'max' => 65535],
                    'secure' => ['type' => 'enum', 'values' => ['tls', 'ssl', '']], 'user' => ['type' => 'string', 'max' => 190], 'from' => ['type' => 'string', 'max' => 190],
                    'from_name' => ['type' => 'string', 'max' => 120], 'pass' => ['type' => 'string', 'max' => 300, 'opt' => true, 'null' => true]],
                'ret' => $mail,
                'run' => function (array $a) {
                    if ($a['from'] !== '' && !filter_var($a['from'], FILTER_VALIDATE_EMAIL)) throw new ApiError('VALIDATION', I18n::t('val.email'), ['from' => I18n::t('val.email')]);
                    $pass = $a['pass'] ?? null;
                    unset($a['pass']);
                    $v = \Sup\Core\Mailer::save(array_map(fn($x) => is_string($x) ? trim($x) : $x, $a), $pass);
                    Audit::log('mail.settings', null, ['transport' => $a['transport'], 'host' => $a['host'], 'user' => $a['user'], 'from' => $a['from']] + ($pass !== null ? ['password' => 1] : []));
                    return $v;
                },
            ],
            'mailTest' => [
                'auth' => 'admin', 'write' => true, 'rate' => [10, 600],
                'args' => ['to' => 'email'],
                'ret' => 'null',
                'run' => function (array $a) {
                    $org = (string)(Config::get('org', [])['name'] ?? 'SUP');
                    \Sup\Core\Mailer::send($a['to'], I18n::t('mail.test_subj', ['org' => $org]), I18n::t('mail.test_text', ['org' => $org]));
                    Audit::log('mail.test', null, ['to' => $a['to']]);
                    return null;
                },
            ],
            'opsState' => [
                'auth' => 'admin',
                'ret' => '{ app: { version: string; schema: string; schema_latest: string; php: string; sapi: string; opcache: boolean; sqlite: string; journal: string; db_size: number; wal_size: number; disk_free: number | null; '
                    . 'data_writable: boolean; ext: { name: string; ok: boolean; why: string }[]; timezone: string; time: number; finish: string }; '
                    . 'counts: { races: number; ext: number; entries: number; persons: number; clubs: number; series: number; users: number; sessions: number; audit: number; events: number }; '
                    . 'cron: { last: number | null; last_source: string; last_daily: number | null; url: string; cli: string; runs: { id: number; at: number; took: number | null; source: string; daily: boolean; ok: boolean; done: boolean; report: Record<string, { ok: boolean; msg: string }> }[]; settings: ' . self::SETTINGS . ' }; '
                    . 'backups: ' . self::BACKUP . '[]; maint: ' . self::MAINT . '; errors: { size: number; tail: string[] } }',
                'run' => fn() => self::state(),
            ],
            'opsSave' => [
                'auth' => 'admin', 'write' => true, 'maint' => true,
                'args' => ['backup_auto' => 'bool', 'cron_lazy' => 'bool', 'backup_keep' => ['type' => 'int', 'min' => 1, 'max' => 90], 'auto_archive_days' => ['type' => 'int', 'min' => 0, 'max' => 365],
                    'notif_daily_hour' => ['type' => 'int', 'min' => 0, 'max' => 23, 'opt' => true, 'def' => 18]],
                'ret' => self::SETTINGS,
                'run' => function (array $a) {
                    $old = Cron::settings();
                    $new = array_intersect_key($a, Cron::SETTINGS);
                    $new = array_merge(Cron::SETTINGS, $new);
                    $diff = array_filter($new, fn($v, $k) => $old[$k] !== $v, ARRAY_FILTER_USE_BOTH);
                    if ($diff) { Config::set('ops', $new); Audit::log('ops.settings', null, $diff); }
                    return Cron::settings();
                },
            ],
            'cronRun' => [
                'auth' => 'admin', 'write' => true, 'tx' => false,
                'args' => ['daily' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => '{ ok: boolean; skipped: string; daily: boolean; report: Record<string, { ok: boolean; msg: string }> }',
                'run' => function (array $a) {
                    $r = Cron::run('manual', $a['daily'] ? true : null);
                    if ($r['skipped'] === 'running') throw new ApiError('CONFLICT', I18n::t('ops.cron_running'));
                    $r['report'] = (object)$r['report'];
                    return $r;
                },
            ],
            'backupCreate' => [
                'auth' => 'admin', 'write' => true, 'tx' => false, 'maint' => true,
                'ret' => self::BACKUP,
                'run' => function () {
                    $b = Backup::create('rucni');
                    Audit::log('backup.create', $b['name'], ['size' => $b['size']]);
                    return $b;
                },
            ],
            // 2.9.96: přenos závodníků do jiné instalace (jako 0.21)
            'transferState' => [
                'auth' => 'admin',
                'ret' => '{ files: { name: string; size: number; at: number; uploaded: boolean }[]; blocked: string }',
                'run' => fn() => ['files' => Transfer::files(), 'blocked' => Transfer::blocked()],
            ],
            'transferExport' => [
                'auth' => 'admin', 'write' => true, 'tx' => false,
                'ret' => '{ name: string; counts: Record<string, number> }',
                'run' => fn() => Transfer::export(),
            ],
            'transferUpload' => [
                'auth' => 'admin', 'write' => true, 'tx' => false,
                'args' => ['index' => ['type' => 'int', 'min' => 0, 'max' => 400], 'total' => ['type' => 'int', 'min' => 1, 'max' => 400],
                    'data' => ['type' => 'string', 'min' => 1, 'max' => 2_100_000]],
                'ret' => '{ done: boolean; name: string }',
                'run' => function (array $a) {
                    if (!is_dir(Transfer::dir())) mkdir(Transfer::dir(), 0770, true);
                    $part = Transfer::dir() . '/prenos-upload.part';
                    $bin = base64_decode($a['data'], true);
                    if ($bin === false) throw new ApiError('VALIDATION');
                    if ($a['index'] === 0) @unlink($part);
                    elseif (!is_file($part)) throw new ApiError('VALIDATION', I18n::t('import.chunk'));
                    file_put_contents($part, $bin, FILE_APPEND);
                    if ($a['index'] < $a['total'] - 1) return ['done' => false, 'name' => ''];
                    try { $name = Transfer::saveUpload($part); } catch (\Throwable $e) { @unlink($part); throw $e; }
                    Audit::log('transfer.upload', $name, ['size' => (int)filesize(Transfer::path($name))]);
                    return ['done' => true, 'name' => $name];
                },
            ],
            'transferPreview' => [
                'auth' => 'admin',
                'args' => ['name' => ['type' => 'string', 'max' => 80]],
                'ret' => '{ counts: Record<string, number>; version: string; created_at: number; blocked: string }',
                'run' => fn(array $a) => Transfer::preview($a['name']),
            ],
            'transferImport' => [
                'auth' => 'admin', 'write' => true, 'tx' => false,
                'args' => ['name' => ['type' => 'string', 'max' => 80], 'confirm' => ['type' => 'string', 'max' => 20]],
                'ret' => '{ counts: Record<string, number>; ranking_same: boolean }',
                'run' => function (array $a) {
                    if (mb_strtoupper(trim($a['confirm'])) !== 'PŘENÉST') throw new ApiError('VALIDATION', 'Pro potvrzení napište PŘENÉST.', ['confirm' => 'Napište PŘENÉST.']);
                    return Transfer::import($a['name']);
                },
            ],
            'transferDelete' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['name' => ['type' => 'string', 'max' => 80]],
                'ret' => 'null',
                'run' => function (array $a) { Transfer::delete($a['name']); return null; },
            ],
            'backupDelete' => [
                'auth' => 'admin', 'write' => true, 'maint' => true,
                'args' => ['name' => ['type' => 'string', 'max' => 80]],
                'ret' => 'null',
                'run' => function (array $a) {
                    Backup::delete($a['name']);
                    Audit::log('backup.delete', $a['name']);
                    return null;
                },
            ],
            'backupRestore' => [
                'auth' => 'admin', 'write' => true, 'tx' => false, 'maint' => true,
                'args' => ['name' => ['type' => 'string', 'max' => 80], 'confirm' => ['type' => 'string', 'max' => 20]],
                'ret' => '{ restored: string; schema: string; migrated: string[]; tables: number; before: string; relogin: boolean }',
                'run' => function (array $a) {
                    if (trim($a['confirm']) !== 'OBNOVIT') throw new ApiError('VALIDATION', I18n::t('ops.restore_confirm'), ['confirm' => I18n::t('ops.restore_confirm')]);
                    $me = Auth::user();
                    $r = Backup::restore($a['name']);
                    Auth::reset();
                    $still = Auth::user() !== null;
                    // zápis do záznamu změn obnovené databáze (kdo obnovil, i když jeho účet v záloze není)
                    Db::insert('audit', ['id' => \Sup\Core\Ulid::new(), 'at' => time(), 'actor' => 'u:' . $me['id'], 'race_id' => null, 'action' => 'backup.restore', 'target' => $a['name'],
                        'data' => json_encode(['before' => $r['before'], 'by' => $me['email'], 'schema' => $r['schema']], JSON_UNESCAPED_UNICODE)]);
                    return $r + ['relogin' => !$still];
                },
            ],
            'maintStart' => [
                'auth' => 'admin', 'write' => true, 'tx' => false, 'maint' => true,
                'args' => ['eta' => ['type' => 'int', 'min' => 5, 'max' => 240, 'opt' => true, 'def' => 30], 'force' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => self::MAINT,
                'run' => fn(array $a) => Maintenance::start($a['eta'], $a['force'], (string)Auth::user()['name']),
            ],
            'maintExtend' => [
                'auth' => 'admin', 'write' => true, 'maint' => true,
                'args' => ['min' => ['type' => 'int', 'min' => 5, 'max' => 240, 'opt' => true, 'def' => 30]],
                'ret' => self::MAINT,
                'run' => fn(array $a) => Maintenance::extend($a['min']),
            ],
            'maintFinish' => [
                'auth' => 'admin', 'write' => true, 'tx' => false, 'maint' => true,
                'args' => ['force' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => '{ ok: boolean; off: boolean; checks: ' . self::CHECK . '[]; state: ' . self::MAINT . ' }',
                'run' => fn(array $a) => Maintenance::finish($a['force']),
            ],
            'logClear' => [
                'auth' => 'admin', 'write' => true, 'maint' => true,
                'ret' => 'null',
                'run' => function () {
                    $p = DATA_DIR . '/error.log';
                    if (is_file($p)) { $size = (int)filesize($p); @file_put_contents($p, ''); Audit::log('log.clear', null, ['size' => $size]); }
                    return null;
                },
            ],
            'auditExport' => [
                'auth' => 'admin',
                'args' => ['from' => ['type' => 'string', 'max' => 10, 'opt' => true, 'def' => ''], 'to' => ['type' => 'string', 'max' => 10, 'opt' => true, 'def' => ''],
                    'race_id' => ['type' => 'string', 'max' => 26, 'opt' => true, 'def' => ''], 'format' => ['type' => 'enum', 'values' => ['xlsx', 'csv'], 'opt' => true, 'def' => 'csv']],
                'ret' => '{ name: string; data: string }',
                'run' => function (array $a) {
                    $w = ['1 = 1']; $p = [];
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $a['from'])) { $w[] = 'a.at >= ?'; $p[] = strtotime($a['from'] . ' 00:00:00'); }
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $a['to'])) { $w[] = 'a.at < ?'; $p[] = strtotime($a['to'] . ' 00:00:00') + 86400; }
                    if ($a['race_id'] !== '') { $w[] = 'a.race_id = ?'; $p[] = $a['race_id']; }
                    // 2.9.8: čitelně (akce, koho se týká, podrobnosti) + původní data pro dohledání
                    $rows = [[I18n::t('ax.at'), I18n::t('ax.who'), I18n::t('ax.race'), I18n::t('ax.action'), I18n::t('ax.subject'), I18n::t('ax.detail'), I18n::t('ax.code'), I18n::t('ax.data')]];
                    foreach (array_reverse(\Sup\Core\AuditText::rows($w, $p, 100000)) as $r)
                        $rows[] = [date('Y-m-d H:i:s', $r['at']), $r['actor_name'], $r['race_name'], $r['label'], $r['subject'], $r['text'], $r['action'],
                            $r['data'] === null ? '' : (string)json_encode($r['data'], JSON_UNESCAPED_UNICODE)];
                    Audit::log('audit.export', null, ['rows' => count($rows) - 1, 'format' => $a['format']]);
                    $name = 'zaznam-zmen-' . date('Y-m-d');
                    return $a['format'] === 'xlsx' ? ['name' => "$name.xlsx", 'data' => base64_encode(Xlsx::build([I18n::t('ax.sheet') => $rows]))]
                        : ['name' => "$name.csv", 'data' => base64_encode(Xlsx::csv($rows))];
                },
            ],
        ];
    }
}
