<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Ops\Offline;

/** Závod bez internetu: převzetí do notebooku, místní instalace z balíčku, vrácení výsledků, adresy notebooku pro telefony. */
final class OfflineApi
{
    private const PREVIEW = '{ created_at: number; version: string; same_version: boolean; entries: number; entries_new: number; persons_new: number; events: number; events_new: number; starts: number; teams: number; audit: number }';

    private static function race(string $id): array
    {
        return Db::one('SELECT * FROM races WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
    }

    private static function confirm(string $got, string $want): void
    {
        if (mb_strtoupper(trim($got)) !== $want) throw new ApiError('VALIDATION', I18n::t('off.confirm', ['w' => $want]), ['confirm' => I18n::t('off.confirm', ['w' => $want])]);
    }

    private static function localPart(): string { return DATA_DIR . '/local-install.sup2zavod'; }

    public static function fns(): array
    {
        $org = 'roles:admin,organizer';
        return [
            'offlineInfo' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ locked: boolean; lock_at: number | null; lock_by: string | null; local: { key: string; src: string; at: number } | null; file: ' . self::PREVIEW . ' | null; file_error: string }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $l = Offline::local();
                    $file = null; $err = '';
                    if (is_file(Offline::path($race['id']))) { try { $file = Offline::preview($race); } catch (ApiError $e) { $err = $e->getMessage(); } }
                    return ['locked' => (bool)$race['lock_device'], 'lock_at' => $race['lock_at'] !== null ? (int)$race['lock_at'] : null, 'lock_by' => $race['lock_by'] ?? null,
                        'local' => $l && $l['race_id'] === $race['id'] ? ['key' => (string)$l['key'], 'src' => (string)$l['src'], 'at' => (int)$l['at']] : null, 'file' => $file, 'file_error' => $err];
                },
            ],
            'offlineCheckout' => [
                'auth' => 'race', 'write' => true, 'lockOk' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ name: string; data: string }',
                'run' => function (array $a) {
                    if (Auth::session()['kind'] === 'pin' || !Auth::hasRole('admin', 'organizer')) throw new ApiError('FORBIDDEN');
                    $pkg = Offline::checkout(self::race($a['race_id']));
                    return ['name' => Offline::fileName($pkg), 'data' => base64_encode(Offline::encode($pkg))];
                },
            ],
            'offlineCancel' => [
                'auth' => 'race', 'write' => true, 'lockOk' => true,
                'args' => ['race_id' => 'ulid', 'confirm' => ['type' => 'string', 'max' => 20]],
                'ret' => 'null',
                'run' => function (array $a) {
                    if (!Auth::hasRole('admin', 'organizer')) throw new ApiError('FORBIDDEN');
                    self::confirm($a['confirm'], 'ZRUŠIT');
                    Offline::cancel(self::race($a['race_id']));
                    @unlink(Offline::path($a['race_id']));
                    return null;
                },
            ],
            'offlineUpload' => [
                'auth' => 'race', 'write' => true, 'lockOk' => true, 'tx' => false,
                'args' => ['race_id' => 'ulid', 'index' => ['type' => 'int', 'min' => 0, 'max' => 60], 'total' => ['type' => 'int', 'min' => 1, 'max' => 60],
                    'data' => ['type' => 'string', 'min' => 1, 'max' => 2_100_000]],
                'ret' => '{ done: boolean }',
                'run' => function (array $a) {
                    if (!Auth::hasRole('admin', 'organizer')) throw new ApiError('FORBIDDEN');
                    return ['done' => Offline::upload($a['race_id'], $a['index'], $a['total'], $a['data'])];
                },
            ],
            'offlineImport' => [
                'auth' => 'race', 'write' => true, 'lockOk' => true, 'tx' => false,
                'args' => ['race_id' => 'ulid', 'confirm' => ['type' => 'string', 'max' => 20]],
                'ret' => 'Record<string, number>',
                'run' => function (array $a) {
                    if (!Auth::hasRole('admin', 'organizer')) throw new ApiError('FORBIDDEN');
                    self::confirm($a['confirm'], 'NAHRÁT');
                    @set_time_limit(300);
                    $r = Offline::import(self::race($a['race_id']));
                    Db::exec('UPDATE races SET rev = rev + 1 WHERE id = ?', [$a['race_id']]);
                    return $r;
                },
            ],
            'offlineReturn' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ name: string; data: string }',
                'run' => function (array $a) {
                    if (!Auth::hasRole('admin', 'organizer')) throw new ApiError('FORBIDDEN');
                    $l = Offline::local();
                    if (!$l || $l['race_id'] !== $a['race_id']) throw ApiError::of('VALIDATION', 'off.not_local');
                    $pkg = Offline::returnPack();
                    return ['name' => Offline::fileName($pkg), 'data' => base64_encode(Offline::encode($pkg))];
                },
            ],
            // ---------- notebook před instalací ----------
            'localUpload' => [
                'auth' => 'public', 'pre' => true, 'write' => true, 'tx' => false,
                'args' => ['index' => ['type' => 'int', 'min' => 0, 'max' => 60], 'total' => ['type' => 'int', 'min' => 1, 'max' => 60], 'data' => ['type' => 'string', 'min' => 1, 'max' => 2_100_000]],
                'ret' => '{ done: boolean; race: string; version: string; same_version: boolean; persons: number; entries: number }',
                'run' => function (array $a) {
                    if (Config::installed()) throw new ApiError('INSTALLED');
                    if (!is_dir(DATA_DIR) && !@mkdir(DATA_DIR, 0770, true)) throw new \RuntimeException('Nelze založit složku dat ' . DATA_DIR);
                    $part = self::localPart() . '.part';
                    $bin = base64_decode($a['data'], true);
                    if ($bin === false) throw new ApiError('VALIDATION');
                    if ($a['index'] === 0) @unlink($part);
                    elseif (!is_file($part)) throw ApiError::of('VALIDATION', 'import.chunk');
                    file_put_contents($part, $bin, FILE_APPEND);
                    if ($a['index'] < $a['total'] - 1) return ['done' => false, 'race' => '', 'version' => '', 'same_version' => true, 'persons' => 0, 'entries' => 0];
                    try { $d = Offline::decode((string)file_get_contents($part), 'checkout'); } catch (ApiError $e) { @unlink($part); throw $e; }
                    rename($part, self::localPart());
                    return ['done' => true, 'race' => (string)$d['race_name'], 'version' => (string)$d['version'], 'same_version' => $d['version'] === APP_VERSION,
                        'persons' => count($d['tables']['persons'] ?? []), 'entries' => count($d['tables']['entries'] ?? [])];
                },
            ],
            'localInstall' => [
                'auth' => 'public', 'pre' => true, 'write' => true, 'tx' => false,
                'args' => ['name' => ['type' => 'string', 'min' => 2, 'max' => 120], 'email' => 'email', 'password' => ['type' => 'string', 'min' => 1, 'max' => 200]],
                'ret' => SystemApi::ME,
                'run' => function (array $a) {
                    if (Config::installed()) throw new ApiError('INSTALLED');
                    SystemApi::checkPassword($a['password'], 'password');
                    if (!is_file(self::localPart())) throw ApiError::of('VALIDATION', 'off.no_file');
                    Offline::installLocal((string)file_get_contents(self::localPart()), $a['name'], $a['email'], $a['password']);
                    @unlink(self::localPart());
                    return SystemApi::me();
                },
            ],
            'localInfo' => [
                'auth' => 'user',
                'ret' => '{ local: boolean; ips: string[]; port: number }',
                'run' => fn() => ['local' => (bool)Offline::local(), 'ips' => Offline::lanIps(), 'port' => (int)($_SERVER['SERVER_PORT'] ?? 80)],
            ],
        ];
    }
}
