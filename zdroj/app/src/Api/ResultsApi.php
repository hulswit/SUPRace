<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Domain\Org;
use Sup\Domain\Results;
use Sup\Fed\Source;
use Sup\Ops\Xlsx;

/** Výsledky pro pořadatele: nastavení (podkategorie, celkové pořadí), export Excel / CSV (pohled export – bez kontaktů). */
final class ResultsApi
{
    private static function race(string $id): array
    {
        return Db::one('SELECT * FROM races WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
    }

    /** Listy exportu: výsledky disciplín, celkové pořadí, přihlášky. */
    public static function sheets(array $race, string $nat = ''): array
    {
        $people = Results::people($race, 'export');
        $res = Results::forRace($race, $people);
        $all = Results::people($race, 'organizer');
        foreach ($people as $id => &$p) $p['nat_real'] = $all[$id]['nat_real'] ?? '';
        unset($p);
        $people += Results::teams($race, $people);   // 2.8.23: štafeta – číslo a název týmu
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
        if ($res['para'] && $res['para']['groups']) {
            $rows = [$head];
            foreach ($res['para']['groups'] as $g) foreach ($g['rows'] as $r) $rows[] = $line($g, $r);
            $sheets[I18n::t('res.para')] = $rows;
        }
        // redukované pořadí (0.21): stejné listy jen se závodníky vybraného státu, přečíslované
        if ($nat !== '') {
            $red = Results::reduced($race, $res, $people, $nat);
            $suf = ' – ' . I18n::t('res.reduced', ['n' => $nat]);
            foreach ($red['events'] as $ev) {
                $rows = [$head];
                foreach ($ev['groups'] as $g) foreach ($g['rows'] as $r) $rows[] = $line($g, $r);
                if (count($rows) > 1) $sheets[mb_substr($ev['name'] . $suf, 0, 31)] = $rows;
            }
            if ($red['overall']) {
                $rows = [$head];
                foreach ($red['overall']['groups'] as $g) foreach ($g['rows'] as $r) $rows[] = $line($g, $r);
                $sheets[mb_substr(I18n::t('res.overall') . $suf, 0, 31)] = $rows;
            }
        }
        // 2.9.3 (jako 0.21): Komplet – formát importu závodu mimo aplikaci; Kluby – výsledky seřazené po klubech
        $sheets['Komplet'] = self::complete($res, $people);
        if ($cl = self::clubs($res, $people)) $sheets[I18n::t('x.clubs')] = $cl;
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

    /** List Komplet: výsledky všech disciplín v jedné tabulce ve formátu importu výsledků (ExtImport::TEMPLATE_HEAD). */
    public static function complete(array $res, array $people): array
    {
        $rows = [\Sup\Fed\ExtImport::TEMPLATE_HEAD];
        foreach ($res['events'] as $ev) {
            if ($ev['kind'] === 'relay' || !isset(Source::DISCS[$ev['code']])) continue;
            foreach ($ev['groups'] as $g) foreach ($g['rows'] as $r) {
                $p = $people[$r['id']] ?? null;
                if (!$p || !empty($p['team']) || in_array($r['status'], ['RUN', 'WAIT'], true)) continue;
                $st = in_array($r['status'], ['DNF', 'DSQ', 'DNS'], true) ? $r['status'] : null;
                if ($st === null && $r['rank'] === null) continue;
                $rows[] = [Source::DISCS[$ev['code']], $p['code'], ($p['gender'] ?? '') === 'F' ? 'Žena' : 'Muž', $st ?? (int)$r['rank'], $p['first'], $p['last'],
                    $p['birth_year'] !== null ? (int)$p['birth_year'] : null, $p['club'], $p['member_no'], $p['nat'], $ev['kind'] === 'wave' && $st === null ? $r['res'] : null];
            }
        }
        return $rows;
    }

    /** List Kluby: výsledky seřazené po klubech (klub z karty závodníka), průběžné skupiny označené. */
    public static function clubs(array $res, array $people): array
    {
        $t = fn(string $k) => I18n::t($k);
        $list = [];
        foreach ($res['events'] as $ev) {
            if ($ev['kind'] === 'relay') continue;
            foreach ($ev['groups'] as $g) foreach ($g['rows'] as $r) {
                $p = $people[$r['id']] ?? null;
                if (!$p || in_array($r['status'], ['RUN', 'WAIT'], true) || ($r['rank'] === null && $r['status'] === '')) continue;
                $list[] = [(string)($p['club'] ?? ''), $ev['name'], $g['name'], $r['rank'], $r['rank'] === null ? $r['status'] : '', $p['bib'], $p['last'], $p['first'], $p['sub_real'] ?? '', $r['res'], $g['complete'] ? $t('x.yes') : $t('x.no')];
            }
        }
        if (!$list) return [];
        usort($list, fn($a, $b) => [$a[0] === '' ? 1 : 0, mb_strtolower($a[0]), mb_strtolower((string)$a[6]), mb_strtolower((string)$a[7])] <=> [$b[0] === '' ? 1 : 0, mb_strtolower($b[0]), mb_strtolower((string)$b[6]), mb_strtolower((string)$b[7])]);
        return [[$t('x.club'), $t('x.event'), $t('x.group'), $t('x.rank'), $t('x.status'), $t('x.bib'), $t('x.last'), $t('x.first'), $t('x.sub'), $t('x.result'), $t('x.final')], ...$list];
    }

    public static function fns(): array
    {
        return [
            'resultsCfg' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ sub_min: number; sub_nested: boolean; reduced_nat: string; confirm_all: boolean; overall: { on: boolean; discs: ("S" | "T" | "L")[]; points: string; weights: { S: number; T: number; L: number } } }',
                'run' => fn(array $a) => Results::cfg(json_decode((string)self::race($a['race_id'])['settings'], true) ?: []),
            ],
            'resultsCfgSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'sub_min' => ['type' => 'int', 'min' => 0, 'max' => 50], 'sub_nested' => 'bool',
                    'reduced_nat' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => ''],
                    'confirm_all' => ['type' => 'bool', 'opt' => true, 'def' => false],
                    'overall' => ['type' => 'object', 'props' => ['on' => 'bool', 'discs' => ['type' => 'array', 'of' => ['type' => 'enum', 'values' => ['S', 'T', 'L']], 'max' => 3],
                        'points' => ['type' => 'string', 'max' => 200], 'weights' => ['type' => 'object', 'props' => ['S' => ['type' => 'int', 'min' => 1, 'max' => 9], 'T' => ['type' => 'int', 'min' => 1, 'max' => 9], 'L' => ['type' => 'int', 'min' => 1, 'max' => 9]]]]]],
                'ret' => 'null',
                'run' => function (array $a) {
                    if (trim($a['overall']['points']) !== '' && !preg_match('/^\s*\d+([\s,;]+\d+)*\s*$/', $a['overall']['points']))
                        throw new ApiError('VALIDATION', I18n::t('res.bad_points'), ['points' => I18n::t('res.bad_points')]);
                    $nat = strtoupper(trim($a['reduced_nat']));
                    if ($nat !== '' && !preg_match('/^[A-Z]{3}$/', $nat)) throw new ApiError('VALIDATION', I18n::t('res.bad_nat'), ['reduced_nat' => I18n::t('res.bad_nat')]);
                    $race = self::race($a['race_id']);
                    $s = json_decode((string)$race['settings'], true) ?: [];
                    $s['results'] = ['sub_min' => $a['sub_min'], 'sub_nested' => $a['sub_nested'], 'reduced_nat' => $nat, 'confirm_all' => $a['confirm_all'], 'overall' => $a['overall']];
                    Db::update('races', ['settings' => json_encode($s, JSON_UNESCAPED_UNICODE)], 'id = ?', [$race['id']]);
                    Audit::log('results.cfg', $race['id'], $s['results'], $race['id']);
                    return null;
                },
            ],
            'resultsView' => [
                'auth' => 'race', 'fed' => true,
                'args' => ['race_id' => 'ulid', 'nat' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => '']],
                'ret' => '{ nat: string; nats: { nat: string; n: number }[]; nat_hint: string; org: string; '
                    . 'para: { discs: string[]; groups: { key: string; name: string; complete: boolean; para?: boolean; rows: { id: string; rank: number | null; status: string; res: string; gap?: string; fin?: string; pen?: number; sum?: number | null; parts?: Record<string, { place: number | null; status: string; pts: number | null }> }[]; subs?: { sub: string; rows: { id: string; rank: number | null; status: string; res: string }[] }[] }[] } | null; '
                    . 'events: { code: string; kind: string; name: string; groups: { key: string; name: string; complete: boolean; para?: boolean; rows: { id: string; rank: number | null; status: string; res: string; gap?: string; fin?: string; pen?: number; sum?: number | null; parts?: Record<string, { place: number | null; status: string; pts: number | null }> }[]; subs?: { sub: string; rows: { id: string; rank: number | null; status: string; res: string }[] }[] }[] }[]; '
                    . 'overall: { discs: string[]; groups: { key: string; name: string; complete: boolean; para?: boolean; rows: { id: string; rank: number | null; status: string; res: string; gap?: string; fin?: string; pen?: number; sum?: number | null; parts?: Record<string, { place: number | null; status: string; pts: number | null }> }[]; subs?: { sub: string; rows: { id: string; rank: number | null; status: string; res: string }[] }[] }[] } | null; '
                    . 'medals: { code: string; event: string; group: string; sub: string | null; complete: boolean; rows: { id: string; rank: number | null; res: string }[] }[]; '
                    . 'people: Record<string, { bib: number | null; first: string | null; last: string | null; club: string | null; nat: string | null; sub: string; color: string; cat: string; pub: boolean; team?: boolean }> }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $people = Results::people($race, 'organizer');
                    $res = Results::forRace($race, $people);
                    $nats = Results::nats($res, $people);
                    $nat = strtoupper($a['nat']);
                    if ($nat !== '' && in_array($nat, array_column($nats, 'nat'), true)) $res = Results::reduced($race, $res, $people, $nat); else $nat = '';
                    $res['nat'] = $nat; $res['nats'] = count($nats) > 1 ? $nats : [];
                    $res['nat_hint'] = Results::cfg(json_decode((string)$race['settings'], true) ?: [])['reduced_nat'];
                    $pp = [];
                    foreach ($people + Results::teams($race, $people) as $id => $p) $pp[$id] = ['bib' => $p['bib'], 'first' => $p['first'], 'last' => $p['last'], 'club' => $p['club'], 'nat' => $p['nat'], 'sub' => (string)$p['sub_real'], 'color' => $p['color'], 'cat' => (string)$p['cat'], 'pub' => (bool)$p['consent']] + (!empty($p['team']) ? ['team' => true] : []);
                    return $res + ['medals' => Results::medals($res, false), 'people' => (object)$pp, 'org' => (string)Org::public()['name']];
                },
            ],
            'resultsExport' => [
                'auth' => 'race', 'fed' => true,
                'args' => ['race_id' => 'ulid', 'format' => ['type' => 'enum', 'values' => ['xlsx', 'csv']], 'nat' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => '']],
                'ret' => '{ name: string; data: string }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $sheets = self::sheets($race, preg_match('/^[A-Z]{3}$/', strtoupper($a['nat'])) ? strtoupper($a['nat']) : '');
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
