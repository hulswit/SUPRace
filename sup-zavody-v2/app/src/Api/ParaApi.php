<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Domain\Ld;
use Sup\Domain\Para;

/** Para (2.8.0): nastavení para závodu – druh, disciplíny, počet časovaných jízd, faktory tříd PD. */
final class ParaApi
{
    private const CFG = '{ mode: "race" | "cat"; discs: ("S" | "T" | "L")[] | null; factors: Record<string, number>; runs: { S: number; T: number }; codes: string[]; defaults: Record<string, number> }';

    private static function state(array $race): array
    {
        $s = json_decode((string)$race['settings'], true) ?: [];
        $c = Para::cfg($s);
        $runs = ['S' => 3, 'T' => 3];
        foreach (Db::all("SELECT code, format FROM race_events WHERE race_id = ? AND code IN ('S', 'T')", [$race['id']]) as $e)
            $runs[$e['code']] = max(1, min(6, (int)((json_decode((string)$e['format'], true) ?: [])['para_runs'] ?? 3)));
        return $c + ['runs' => $runs, 'codes' => Para::codes($race['id']), 'defaults' => Ld::PD_FACTORS];
    }

    public static function fns(): array
    {
        return [
            'paraCfg' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => self::CFG,
                'run' => fn(array $a) => self::state(Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND')),
            ],
            'paraCfgSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'mode' => ['type' => 'enum', 'values' => ['race', 'cat']],
                    'discs' => ['type' => 'array', 'of' => ['type' => 'enum', 'values' => Para::DISCS], 'max' => 3, 'opt' => true, 'null' => true],
                    'runs' => ['type' => 'object', 'props' => ['S' => ['type' => 'int', 'min' => 1, 'max' => 6], 'T' => ['type' => 'int', 'min' => 1, 'max' => 6]]],
                    'factors' => ['type' => 'object', 'props' => array_fill_keys(Para::CLASSES, ['type' => 'any'])]],
                'ret' => self::CFG,
                'run' => function (array $a) {
                    $race = Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $f = [];
                    foreach (Para::CLASSES as $k) {
                        $v = str_replace(',', '.', trim((string)($a['factors'][$k] ?? '')));
                        if (!is_numeric($v) || (float)$v <= 0 || (float)$v > 1) throw new ApiError('VALIDATION', 'Faktor ' . $k . ' musí být číslo větší než 0 a nejvýš 1.', ['f_' . $k => '0 < f ≤ 1']);
                        $f[$k] = round((float)$v, 4);
                    }
                    $s = json_decode((string)$race['settings'], true) ?: [];
                    $s['para'] = ['mode' => $a['mode'], 'discs' => $a['discs'] ?? null, 'factors' => $f];
                    Db::update('races', ['settings' => json_encode($s, JSON_UNESCAPED_UNICODE), 'updated_at' => time()], 'id = ?', [$race['id']]);
                    foreach (Db::all("SELECT id, code, format FROM race_events WHERE race_id = ? AND code IN ('S', 'T')", [$race['id']]) as $e) {
                        $fm = json_decode((string)$e['format'], true) ?: [];
                        $fm['para_runs'] = $a['runs'][$e['code']];
                        Db::update('race_events', ['format' => json_encode($fm, JSON_UNESCAPED_UNICODE)], 'id = ?', [$e['id']]);
                    }
                    Audit::log('para.cfg', $race['id'], $s['para'] + ['runs' => $a['runs']], $race['id']);
                    $race['settings'] = json_encode($s);
                    return self::state($race);
                },
            ],
        ];
    }
}
