<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Domain\Chips;

/**
 * 2.9.80 – čipová časomíra (etapa 1): nastavení formátu průjezdů, čísla čipů u přihlášek (jednotlivě i hromadně),
 * načtení souboru průjezdů a vyhodnocení do long distance. Jen pořadatel / PIN správy (ne PIN časomíry).
 */
final class ChipApi
{
    private const CFG = '{ preset: string; bib: boolean; delim: string; header: boolean; c_chip: number; c_date: number; c_time: number; c_loc: number; tfmt: string; offset: number; locs: string; dedup: number; min: number; sets: Record<string, { pre: string; add: number }> }';
    private const N = '{ finish: number; dup: number; done: number; early: number; unknown: number; other: number }';

    /** Nastavení ven (prázdná pravidla sad jako objekt). */
    public static function out(array $cfg): array { $cfg['sets'] = (object)$cfg['sets']; return $cfg; }

    private static function race(string $id): array { return Db::one('SELECT * FROM races WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND'); }

    public static function fns(): array
    {
        return [
            'chipState' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ cfg: ' . self::CFG . '; presets: Record<string, { delim: string; header: boolean; c_chip: number; c_date: number; c_time: number; c_loc: number; tfmt: string }>; chips: number; reads: Record<string, number>; '
                    . 'live: { ago: number; since: number; src: string; host: string; mode: string; ver: string; dec_n: number | null; clock: number | null; queue: number; err: string; total: number; last_ago: number | null } | null; last: { id: number; chip: string; at: number; loc: string; status: string; src: string }[] }',
                'run' => fn(array $a) => Chips::state(self::race($a['race_id'])),
            ],
            'chipCfgSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'cfg' => ['type' => 'object', 'props' => [
                    'preset' => ['type' => 'enum', 'values' => ['raceresult', 'csv', 'custom']], 'bib' => 'bool',
                    'delim' => ['type' => 'enum', 'values' => Chips::DELIM], 'header' => 'bool',
                    'c_chip' => ['type' => 'int', 'min' => 1, 'max' => 50], 'c_date' => ['type' => 'int', 'min' => 0, 'max' => 50],
                    'c_time' => ['type' => 'int', 'min' => 1, 'max' => 50], 'c_loc' => ['type' => 'int', 'min' => 0, 'max' => 50],
                    'tfmt' => ['type' => 'enum', 'values' => Chips::TFMT], 'offset' => ['type' => 'int', 'min' => -86400000, 'max' => 86400000],
                    'locs' => ['type' => 'string', 'max' => 100, 'opt' => true, 'def' => ''],
                    'dedup' => ['type' => 'int', 'min' => 0, 'max' => 600], 'min' => ['type' => 'int', 'min' => 0, 'max' => 7200],
                    // 2.9.83: kódy sad pro čipy s číslem – čip = předpona + (číslo + posun)
                    'sets' => ['type' => 'array', 'max' => 50, 'opt' => true, 'def' => [], 'of' => ['type' => 'object', 'props' => [
                        'group_id' => 'ulid', 'pre' => ['type' => 'string', 'max' => 8, 'opt' => true, 'def' => ''], 'add' => ['type' => 'int', 'min' => 0, 'max' => 999999, 'opt' => true, 'def' => 0]]]]]]],
                'ret' => self::CFG,
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $s = json_decode((string)$race['settings'], true) ?: [];
                    $old = Chips::cfg($s);
                    $groups = array_column(Db::all('SELECT id, name FROM start_groups WHERE race_id = ?', [$a['race_id']]), 'name', 'id');
                    $sets = [];
                    foreach ($a['cfg']['sets'] as $r) {
                        if (!isset($groups[$r['group_id']])) throw new ApiError('VALIDATION');
                        if (preg_match('/[^0-9A-Za-z]/', $r['pre'])) { $m = I18n::t('chip.pre_bad'); throw new ApiError('VALIDATION', $m, ['pre_' . $r['group_id'] => $m]); }
                        $sets[$r['group_id']] = ['pre' => $r['pre'], 'add' => $r['add']];
                    }
                    $s['chip'] = ['sets' => $sets] + $a['cfg'];
                    $new = Chips::cfg($s);
                    $s['chip'] = $new;
                    if ($new['offset'] !== $old['offset']) Chips::reoffset($race, $new['offset']);   // 2.9.81
                    Db::update('races', ['settings' => json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => time()], 'id = ?', [$a['race_id']]);
                    $ch = [];
                    foreach ($new as $k => $v) if (($old[$k] ?? null) !== $v) $ch[$k] = [$old[$k] ?? null, $v];
                    $txt = fn(array $x) => implode(', ', array_map(fn($g, $r) => ($groups[$g] ?? '?') . ' ' . $r['pre'] . ($r['add'] ? '+' . $r['add'] : ''), array_keys($x), $x)) ?: '–';
                    if (isset($ch['sets'])) $ch['sets'] = [$txt($old['sets']), $txt($new['sets'])];
                    if ($ch) Audit::log('chip.cfg', $a['race_id'], ['changes' => $ch], $a['race_id']);
                    return self::out($new);
                },
            ],
            // čip jedné přihlášky (párování při výdeji čísel – čtečka čipů jako klávesnice)
            'chipSet' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'entry_id' => 'ulid', 'chip' => ['type' => 'string', 'max' => 40, 'null' => true]],
                'ret' => '{ chip: string | null }',
                'run' => function (array $a) {
                    $e = Db::one('SELECT id, bib, chip FROM entries WHERE id = ? AND race_id = ?', [$a['entry_id'], $a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $chip = Chips::norm($a['chip']);
                    Chips::checkFree($a['race_id'], $chip, $e['id']);
                    if ($chip !== $e['chip']) {
                        Db::update('entries', ['chip' => $chip, 'updated_at' => time()], 'id = ?', [$e['id']]);
                        Audit::log('entry.save', $e['id'], ['changes' => ['chip' => [$e['chip'], $chip]]], $a['race_id']);
                    }
                    return ['chip' => $chip];
                },
            ],
            'chipPairs' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'text' => ['type' => 'string', 'max' => 400000], 'save' => 'bool',
                    // 2.9.83: sloupce čísla, čipu a sady (0 = bez sady) – soubory od poskytovatelů časomíry
                    'cols' => ['type' => 'object', 'opt' => true, 'def' => [], 'props' => ['bib' => ['type' => 'int', 'min' => 1, 'max' => 50], 'chip' => ['type' => 'int', 'min' => 1, 'max' => 50], 'set' => ['type' => 'int', 'min' => 0, 'max' => 50]]]],
                'ret' => '{ rows: { id: string; bib: number; chip: string; old: string | null }[]; count: number; changed: number; errors: string[] }',
                'run' => function (array $a) {
                    $r = Chips::pairs(self::race($a['race_id']), $a['text'], $a['save'], $a['cols']);
                    if ($a['save'] && !$r['errors'] && $r['changed']) Audit::log('chip.pairs', $a['race_id'], ['count' => $r['changed']], $a['race_id']);
                    return $r;
                },
            ],
            // 2.9.83: párování „číslo;čip;sada“ pro emulátor dekodéru / poskytovatele časomíry (jen pořadatel; v záznamu změn)
            'chipExport' => [
                'auth' => 'race', 'write' => true, 'rev' => false,
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ name: string; text: string; count: number }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $r = Chips::export($race);
                    Audit::log('chip.export', $a['race_id'], ['count' => $r['count']], $a['race_id']);
                    return ['name' => 'parovani-cipu-' . $race['slug'] . '.txt'] + $r;
                },
            ],
            'chipClear' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'what' => ['type' => 'enum', 'values' => ['chips', 'reads']]],
                'ret' => '{ count: number }',
                'run' => function (array $a) {
                    if ($a['what'] === 'chips') {
                        $n = Db::exec('UPDATE entries SET chip = NULL WHERE race_id = ? AND chip IS NOT NULL', [$a['race_id']]);
                        Audit::log('chip.clear', $a['race_id'], ['what' => 'chips', 'count' => $n], $a['race_id']);
                    } else {
                        // průjezdy se smažou, zapsané dojezdy v long distance zůstanou (opravují se tam)
                        $n = Db::exec('DELETE FROM chip_reads WHERE race_id = ?', [$a['race_id']]);
                        Audit::log('chip.clear', $a['race_id'], ['what' => 'reads', 'count' => $n], $a['race_id']);
                    }
                    return ['count' => $n];
                },
            ],
            // soubor průjezdů (dekodér, software časomíry): náhled, nebo uložit a vyhodnotit do long distance
            'chipImport' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'text' => ['type' => 'string', 'max' => 6000000], 'src' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''], 'save' => 'bool'],
                'ret' => '{ n: { lines: number; reads: number; bad: number; loc: number; known: number; unknown: number; dup: number; new: number }; rows: { chip: string; at: number; loc: string; bib: number | null; entry_id: string | null; dup: boolean }[]; applied: ' . self::N . ' | null }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    if ($race['status'] === 'archive') throw ApiError::of('VALIDATION', 'timing.archived');
                    $r = Chips::import($race, $a['text'], $a['src'], $a['save']);
                    if (!$r['n']['reads'] && !$r['n']['dup']) throw new ApiError('VALIDATION', I18n::t('chip.empty'));
                    $r['applied'] = null;
                    if ($a['save']) {
                        $r['applied'] = Chips::apply($race);
                        Audit::log('chip.import', $a['race_id'], ['count' => $r['n']['new'], 'results' => $r['applied']['finish']], $a['race_id']);
                    }
                    return $r;
                },
            ],
            // 2.9.81: průjezdy živě z mostu u dekodéru (PIN čipové časomíry nebo pořadatel); prázdné = průběžné hlášení mostu
            'chipPush' => [
                'auth' => 'race', 'write' => true, 'chip' => true, 'rev' => false, 'rate' => [400, 60],
                'args' => ['race_id' => 'ulid', 'lines' => ['type' => 'array', 'of' => ['type' => 'string', 'max' => 500], 'max' => 500],
                    'src' => ['type' => 'string', 'max' => 80, 'opt' => true, 'def' => ''],
                    'info' => ['type' => 'object', 'opt' => true, 'def' => [], 'props' => [
                        'host' => ['type' => 'string', 'max' => 80, 'opt' => true, 'def' => ''], 'mode' => ['type' => 'string', 'max' => 20, 'opt' => true, 'def' => ''],
                        'ver' => ['type' => 'string', 'max' => 20, 'opt' => true, 'def' => ''], 'dec_n' => ['type' => 'int', 'min' => 0, 'opt' => true, 'null' => true],
                        'dec' => ['type' => 'string', 'max' => 40, 'opt' => true, 'def' => ''], 'age' => ['type' => 'int', 'min' => 0, 'max' => 3600000, 'opt' => true, 'def' => 0],
                        'queue' => ['type' => 'int', 'min' => 0, 'opt' => true, 'def' => 0], 'err' => ['type' => 'string', 'max' => 200, 'opt' => true, 'def' => '']]]],
                'ret' => '{ n: { lines: number; saved: number; dup: number; bad: number; loc: number }; applied: ' . self::N . ' | null; now: number }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    if ($race['status'] === 'archive') throw ApiError::of('VALIDATION', 'timing.archived');
                    return Chips::push($race, $a['lines'], $a['src'], $a['info']);
                },
            ],
            // znovu vyhodnotit nezpracované průjezdy (po doplnění čipů, po startu vlny, po změně pravidel)
            'chipApply' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => self::N,
                'run' => function (array $a) {
                    $n = Chips::apply(self::race($a['race_id']));
                    if ($n['finish']) Audit::log('chip.apply', $a['race_id'], ['results' => $n['finish']], $a['race_id']);
                    return $n;
                },
            ],
        ];
    }
}
