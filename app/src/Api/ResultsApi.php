<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Domain\Results;
use Sup\Ops\Xlsx;

/** Výsledky pro pořadatele: nastavení (podkategorie, celkové pořadí), export Excel / CSV (pohled export – bez kontaktů). */
final class ResultsApi
{
    private static function race(string $id): array
    {
        return Db::one('SELECT * FROM races WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
    }

    /** Listy exportu: výsledky disciplín, celkové pořadí, přihlášky. */
    public static function sheets(array $race): array
    {
        $people = Results::people($race, 'export');
        $res = Results::forRace($race, $people);
        $t = fn(string $k) => I18n::t($k);
        $head = [$t('x.group'), $t('x.rank'), $t('x.status'), $t('x.bib'), $t('x.last'), $t('x.first'), $t('x.year'), $t('x.club'), $t('x.nat'), $t('x.sub'), $t('x.result'), $t('x.gap'), $t('x.final')];
        $line = function (array $g, array $r) use ($people) {
            $p = $people[$r['id']] ?? ['bib' => null, 'last' => $r['id'], 'first' => '', 'birth_year' => null, 'club' => null, 'nat' => null, 'sub_real' => ''];
            return [$g['name'], $r['rank'], in_array($r['status'], ['RUN', 'WAIT'], true) ? '' : $r['status'], $p['bib'], $p['last'], $p['first'], $p['birth_year'] ?? null,
                $p['club'], $p['nat'], $p['sub_real'] ?? '', $r['res'], $r['gap'] ?? '', $g['complete'] ? I18n::t('x.yes') : I18n::t('x.no')];
        };
        $sheets = [];
        foreach ($res['events'] as $ev) {
            $rows = [$head];
            foreach ($ev['groups'] as $g) foreach ($g['rows'] as $r) $rows[] = $line($g, $r);
            if (count($rows) > 1) $sheets[$ev['name']] = $rows;
        }
        if ($res['overall']) {
            $rows = [$head];
            foreach ($res['overall']['groups'] as $g) foreach ($g['rows'] as $r) $rows[] = $line($g, $r);
            $sheets[I18n::t('res.overall')] = $rows;
        }
        if ($cup = CupApi::sheet($race)) $sheets[I18n::t('cup.title')] = $cup;
        $rows = [[$t('x.bib'), $t('x.last'), $t('x.first'), $t('x.year'), $t('x.club'), $t('x.nat'), $t('x.cat'), $t('x.sub'), $t('x.events'), $t('x.status')]];
        $ev = [];
        foreach (Db::all('SELECT ee.entry_id, re.code FROM entry_events ee JOIN race_events re ON re.id = ee.event_id WHERE re.race_id = ? ORDER BY re.sort', [$race['id']]) as $x) $ev[$x['entry_id']][] = $x['code'];
        $ps = array_values($people);
        usort($ps, fn($a, $b) => [$a['cat'], $a['bib'] ?? 9999, $a['last']] <=> [$b['cat'], $b['bib'] ?? 9999, $b['last']]);
        foreach ($ps as $p) $rows[] = [$p['bib'], $p['last'], $p['first'], $p['birth_year'], $p['club'], $p['nat'], $p['cat'], $p['sub_real'], implode(' ', $ev[$p['id']] ?? []), $p['cancelled'] ? I18n::t('x.cancelled') : ''];
        $sheets[I18n::t('x.entries')] = $rows;
        return $sheets;
    }

    public static function fns(): array
    {
        return [
            'resultsCfg' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ sub_min: number; sub_nested: boolean; overall: { on: boolean; discs: ("S" | "T" | "L")[]; points: string; weights: { S: number; T: number; L: number } } }',
                'run' => fn(array $a) => Results::cfg(json_decode((string)self::race($a['race_id'])['settings'], true) ?: []),
            ],
            'resultsCfgSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'sub_min' => ['type' => 'int', 'min' => 0, 'max' => 50], 'sub_nested' => 'bool',
                    'overall' => ['type' => 'object', 'props' => ['on' => 'bool', 'discs' => ['type' => 'array', 'of' => ['type' => 'enum', 'values' => ['S', 'T', 'L']], 'max' => 3],
                        'points' => ['type' => 'string', 'max' => 200], 'weights' => ['type' => 'object', 'props' => ['S' => ['type' => 'int', 'min' => 1, 'max' => 9], 'T' => ['type' => 'int', 'min' => 1, 'max' => 9], 'L' => ['type' => 'int', 'min' => 1, 'max' => 9]]]]]],
                'ret' => 'null',
                'run' => function (array $a) {
                    if (trim($a['overall']['points']) !== '' && !preg_match('/^\s*\d+([\s,;]+\d+)*\s*$/', $a['overall']['points']))
                        throw new ApiError('VALIDATION', I18n::t('res.bad_points'), ['points' => I18n::t('res.bad_points')]);
                    $race = self::race($a['race_id']);
                    $s = json_decode((string)$race['settings'], true) ?: [];
                    $s['results'] = ['sub_min' => $a['sub_min'], 'sub_nested' => $a['sub_nested'], 'overall' => $a['overall']];
                    Db::update('races', ['settings' => json_encode($s, JSON_UNESCAPED_UNICODE)], 'id = ?', [$race['id']]);
                    Audit::log('results.cfg', $race['id'], $s['results'], $race['id']);
                    return null;
                },
            ],
            'resultsView' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ events: { code: string; kind: string; name: string; groups: { key: string; name: string; complete: boolean; rows: { id: string; rank: number | null; status: string; res: string; gap?: string; fin?: string }[]; '
                    . 'subs?: { sub: string; rows: { id: string; rank: number | null; status: string; res: string }[] }[] }[] }[]; '
                    . 'overall: { discs: string[]; groups: { key: string; name: string; complete: boolean; rows: { id: string; rank: number | null; status: string; res: string }[]; subs?: { sub: string; rows: { id: string; rank: number | null; status: string; res: string }[] }[] }[] } | null; '
                    . 'medals: { code: string; event: string; group: string; sub: string | null; rows: { id: string; rank: number | null; res: string }[] }[]; '
                    . 'people: Record<string, { bib: number | null; first: string | null; last: string | null; club: string | null; nat: string | null; sub: string; color: string; cat: string }> }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $people = Results::people($race, 'organizer');
                    $res = Results::forRace($race, $people);
                    $pp = [];
                    foreach ($people as $id => $p) $pp[$id] = ['bib' => $p['bib'], 'first' => $p['first'], 'last' => $p['last'], 'club' => $p['club'], 'nat' => $p['nat'], 'sub' => (string)$p['sub_real'], 'color' => $p['color'], 'cat' => (string)$p['cat']];
                    return $res + ['medals' => Results::medals($res, false), 'people' => (object)$pp];
                },
            ],
            'resultsExport' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid', 'format' => ['type' => 'enum', 'values' => ['xlsx', 'csv']]],
                'ret' => '{ name: string; data: string }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $sheets = self::sheets($race);
                    Audit::log('results.export', $race['id'], ['format' => $a['format']], $race['id']);
                    if ($a['format'] === 'xlsx') return ['name' => $race['slug'] . '-vysledky.xlsx', 'data' => base64_encode(Xlsx::build($sheets))];
                    // CSV: všechny listy pod sebou s názvem listu v prvním sloupci
                    $rows = [];
                    foreach ($sheets as $name => $list) foreach ($list as $i => $r) $rows[] = array_merge([$i === 0 ? I18n::t('x.sheet') : $name], $r);
                    return ['name' => $race['slug'] . '-vysledky.csv', 'data' => base64_encode(Xlsx::csv($rows))];
                },
            ],
        ];
    }
}
