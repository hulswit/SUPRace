<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\I18n;
use Sup\Domain\ImportV1;

/**
 * Převod dat z 0.21 v administraci (jen správce): nahrání souboru databáze po částech (base64, 1,5 MB),
 * náhled počtů a spuštění převodu. Soubor zůstane v data/import-v1.sqlite pro další etapy převodu.
 */
final class ImportApi
{
    private const PREVIEW = '{ users: number; clubs: number; persons: number; persons_merged: number; races: number; races_ext: number; entries: number; teams: number; consents: number; memberships: number; accounts: number; version: number }';

    public static function fns(): array
    {
        return [
            'importStatus' => [
                'auth' => 'admin',
                'ret' => '{ file: boolean; size: number; uploaded_at: number | null; preview: ' . self::PREVIEW . ' | null; target_empty: boolean }',
                'run' => function () {
                    $p = ImportV1::path();
                    $ok = is_file($p) && ImportV1::check($p) === null;
                    return ['file' => $ok, 'size' => $ok ? filesize($p) : 0, 'uploaded_at' => $ok ? filemtime($p) : null,
                        'preview' => $ok ? (new ImportV1($p))->preview() : null, 'target_empty' => ImportV1::targetEmpty()];
                },
            ],
            'importUpload' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['index' => ['type' => 'int', 'min' => 0, 'max' => 400], 'total' => ['type' => 'int', 'min' => 1, 'max' => 400],
                    'data' => ['type' => 'string', 'min' => 1, 'max' => 2_100_000]],
                'ret' => '{ done: boolean; error: string | null }',
                'run' => function (array $a) {
                    $part = ImportV1::path() . '.part';
                    $bin = base64_decode($a['data'], true);
                    if ($bin === false) throw new ApiError('VALIDATION');
                    if ($a['index'] === 0) @unlink($part);
                    elseif (!is_file($part)) throw new ApiError('VALIDATION', I18n::t('import.chunk'));
                    file_put_contents($part, $bin, FILE_APPEND);
                    if ($a['index'] < $a['total'] - 1) return ['done' => false, 'error' => null];
                    $err = ImportV1::check($part);
                    if ($err) { @unlink($part); return ['done' => true, 'error' => I18n::t('import.' . $err)]; }
                    rename($part, ImportV1::path());
                    @chmod(ImportV1::path(), 0660);
                    Audit::log('import.upload', null, ['size' => filesize(ImportV1::path())]);
                    return ['done' => true, 'error' => null];
                },
            ],
            'importRun' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['replace' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => 'Record<string, number>',
                'run' => function (array $a) {
                    $p = ImportV1::path();
                    if (!is_file($p) || ImportV1::check($p) !== null) throw new ApiError('VALIDATION', I18n::t('import.no_file'));
                    if (!ImportV1::targetEmpty()) {
                        if (!$a['replace']) throw new ApiError('CONFLICT', I18n::t('import.target'));
                        ImportV1::wipeTarget();
                    }
                    @set_time_limit(300);
                    return (new ImportV1($p))->run();
                },
            ],
            // 2.9.1: doplnění účtů závodníků z 0.21 do už převedených dat (osoby podle mapy převodu)
            'importAccounts' => [
                'auth' => 'admin', 'write' => true, 'tx' => false,
                'ret' => 'Record<string, number>',
                'run' => function () {
                    $p = ImportV1::path();
                    if (!is_file($p) || ImportV1::check($p) !== null) throw new ApiError('VALIDATION', I18n::t('import.no_file'));
                    return (new ImportV1($p))->runAccounts();
                },
            ],
        ];
    }
}
