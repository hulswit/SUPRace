<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Privacy\Privacy;

/**
 * Výsledky závodu (pravidla 0.21 Race\Results): pořadí disciplín po skupinách (rozjížďky – finále a vyřazení, long distance – výsledný
 * čas se ztrátou, štafeta – čas týmu), pořadí podkategorií (Junior, Master 40+…; od počtu sub_min, vnořeně: do Master 40+ patří i Senior
 * a Veterán, do Děti 12 i Děti 9), celkové pořadí za víc disciplín (body = umístění nebo vlastní řada; DNF / DSQ = body za poslední místo,
 * DNS = nefiguruje, shoda podle umístění v disciplíně s vyšší vahou).
 *
 * Výstup odkazuje na závodníky jen ID; jména dodá people() podle pohledu (veřejně jen se souhlasem se zveřejněním).
 */
final class Results
{
    public const AGE_SUBS = ['Master 40+', 'Senior 50+', 'Veterán 60+'];
    public const KIDS_SUBS = ['Děti 9', 'Děti 12'];
    public const SUBS = ['Děti 9', 'Děti 12', 'Junior', 'Master 40+', 'Senior 50+', 'Veterán 60+'];

    /** Nastavení výsledků (race.settings.results, jinak hodnoty z 0.21, jinak výchozí). */
    public static function cfg(array $settings): array
    {
        $v1 = (array)($settings['v1'] ?? []);
        $r = (array)($settings['results'] ?? []);
        $o = (array)($r['overall'] ?? $v1['overall'] ?? []);
        return [
            'sub_min' => max(0, min(50, (int)($r['sub_min'] ?? $v1['sub_min'] ?? 3))),
            'sub_nested' => (bool)($r['sub_nested'] ?? $v1['sub_nested'] ?? true),
            'reduced_nat' => strtoupper((string)($r['reduced_nat'] ?? $v1['reduced_nat'] ?? '')),
            'confirm_all' => !empty($r['confirm_all']),   // 2.9.68: všechny výsledky z časomíry vždy potvrzovat (jinak jen „K potvrzení“)
            'overall' => ['on' => (bool)($o['on'] ?? true), 'discs' => array_values(array_intersect(['S', 'T', 'L'], (array)($o['discs'] ?? ['S', 'T', 'L']))),
                'points' => (string)($o['points'] ?? ''), 'weights' => ['S' => (int)($o['weights']['S'] ?? 1), 'T' => (int)($o['weights']['T'] ?? 2), 'L' => (int)($o['weights']['L'] ?? 3)]],
        ];
    }

    public static function inSub(string $own, string $sub, bool $nested): bool
    {
        if ($own === $sub) return true;
        if (!$nested) return false;
        $a = array_search($own, self::AGE_SUBS, true); $b = array_search($sub, self::AGE_SUBS, true);
        if ($a !== false && $b !== false) return $a > $b;
        $a = array_search($own, self::KIDS_SUBS, true); $b = array_search($sub, self::KIDS_SUBS, true);
        return $a !== false && $b !== false && $a < $b;
    }

    /**
     * Závodníci závodu: id => {bib, first, last, club, nat, cat_id, cat, code, sub, color, consent, birth_year, member_no, gender}.
     * $view = public: jméno, klub, stát a podkategorie jen se souhlasem se zveřejněním (jinak null) – Privacy::view.
     */
    public static function people(array $race, string $view = 'public'): array
    {
        $year = Races::year($race);
        $sets = array_column(Db::all('SELECT id, color FROM start_groups WHERE race_id = ?', [$race['id']]), 'color', 'id');
        $en = I18n::lang() === 'en';
        $out = [];
        $home = \Sup\Fed\People::nat();   // 2.9.71: závodník bez státu = výchozí státní příslušnost
        foreach (Db::all("SELECT e.id, e.bib, e.status, e.consent_publish, e.group_id, c.id AS cat_id, c.code, c.name AS cat_name, c.name_en AS cat_en,
            p.first_name, p.last_name, p.gender, p.birth_year, p.nation, p.member_no, cl.name AS club
            FROM entries e JOIN persons p ON p.id = e.person_id LEFT JOIN categories c ON c.id = e.category_id LEFT JOIN clubs cl ON cl.id = p.club_id
            WHERE e.race_id = ?", [$race['id']]) as $e) {
            $consent = (bool)$e['consent_publish'];
            $pv = Privacy::view('person', ['first_name' => $e['first_name'], 'last_name' => $e['last_name'], 'club' => $e['club'], 'nation' => $e['nation'] ?: $home,
                'birth_year' => $e['birth_year'], 'member_no' => $e['member_no']], $view, ['consent' => $consent]);
            $age = $e['birth_year'] ? $year - (int)$e['birth_year'] : null;
            $sub = Fees::subcategory((string)$e['code'], $age);
            $out[$e['id']] = ['id' => $e['id'], 'bib' => $e['bib'] !== null ? (int)$e['bib'] : null, 'first' => $pv['first_name'] ?? null, 'last' => $pv['last_name'] ?? null,
                'club' => $pv['club'] ?? null, 'nat' => $pv['nation'] ?? null, 'birth_year' => $pv['birth_year'] ?? null, 'member_no' => $pv['member_no'] ?? null,
                'cat_id' => $e['cat_id'], 'cat' => $en && $e['cat_en'] ? $e['cat_en'] : $e['cat_name'], 'code' => (string)$e['code'],
                'sub' => isset($pv['first_name']) ? $sub : null, 'sub_real' => $sub, 'color' => $sets[$e['group_id'] ?? ''] ?? '#dddddd',
                'cancelled' => $e['status'] === 'cancelled', 'consent' => $consent, 'nat_real' => strtoupper((string)($e['nation'] ?: $home)), 'gender' => (string)$e['gender']];
        }
        return $out;
    }

    /**
     * Týmy štafety jako „závodníci“ výsledků (2.8.23): číslo týmu, název, členové (příjmení podle pohledu $people – bez souhlasu jen #číslo).
     * Výsledky štafety odkazují na ID týmu, ne přihlášky; bez tohoto doplnění by v administraci a exportu chybělo číslo i název.
     */
    public static function teams(array $race, array $people): array
    {
        $en = I18n::lang() === 'en';
        $out = [];
        foreach (Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind = 'relay'", [$race['id']]) as $rev)
            foreach (Relay::teams($race, $rev) as $t)
                $out[$t['id']] = ['id' => $t['id'], 'bib' => $t['bib'], 'first' => '', 'last' => $t['name'],
                    'club' => implode(', ', array_map(fn($m) => ($people[$m['id']]['last'] ?? null) ?? ('#' . ($m['bib'] ?? '?')), $t['members'])),
                    'nat' => null, 'birth_year' => null, 'member_no' => null, 'cat_id' => null, 'cat' => $en && $rev['name_en'] ? $rev['name_en'] : $rev['name'], 'code' => '',
                    'sub' => null, 'sub_real' => '', 'color' => $t['color'], 'cancelled' => false, 'consent' => true, 'nat_real' => '', 'team' => true];
        return $out;
    }

    /** Pořadí podkategorií skupiny. $rows = [{id, rank, status, res, gap?}] v pořadí skupiny. */
    public static function subs(array $rows, array $people, int $min, bool $nested): array
    {
        if ($min <= 0 || !$rows) return [];
        $out = [];
        foreach (self::SUBS as $sub) {
            $mine = array_values(array_filter($rows, fn($r) => self::inSub((string)($people[$r['id']]['sub_real'] ?? ''), $sub, $nested)));
            if (count($mine) < $min || count($mine) === count($rows)) continue;
            $list = []; $place = 0; $i = 0; $prev = null;
            foreach ($mine as $r) {
                if ($r['rank'] !== null) { $i++; if ($prev === null || $r['rank'] !== $prev) $place = $i; $prev = $r['rank']; }
                $list[] = ['id' => $r['id'], 'rank' => $r['rank'] !== null ? $place : null, 'overall' => $r['rank'], 'status' => $r['status'], 'res' => $r['res']];
            }
            $out[] = ['sub' => $sub, 'rows' => $list];
        }
        return $out;
    }

    /** Výsledky všech disciplín a celkové pořadí. @return array{events: list<array>, overall: ?array} */
    public static function forRace(array $race, ?array $people = null): array
    {
        $settings = json_decode((string)$race['settings'], true) ?: [];
        $cfg = self::cfg($settings);
        $people ??= self::people($race, 'organizer');
        $en = I18n::lang() === 'en';
        $events = [];
        $paraRace = Para::race($settings);
        $catName = []; $paraCat = [];
        foreach (Db::all('SELECT id, name, name_en, para FROM categories WHERE race_id = ?', [$race['id']]) as $c) { $catName[$c['id']] = $en && $c['name_en'] ? $c['name_en'] : $c['name']; if ((int)$c['para']) $paraCat[$c['id']] = true; }
        foreach (Db::all('SELECT * FROM race_events WHERE race_id = ? ORDER BY sort', [$race['id']]) as $ev) {
            $groups = [];
            if ($ev['kind'] === 'heats') {
                $p = Heats::project($race, $ev, $settings);
                foreach ($p['groups'] as $g) {
                    if (!$g['rounds']) continue;
                    $rows = array_map(fn($r) => ['id' => $r['entry_id'], 'rank' => $r['rank'], 'pos' => $r['pos'], 'status' => $r['status'], 'res' => $r['detail'],
                        'fin' => $r['fin'], 'pts' => $r['pts'], 'll' => $r['ll'], 'gap' => '', 'val' => $r['val'] ?? null], $g['standings']['rows']);
                    if ($paraRace && $g['para_run']) {
                        // společné časované jízdy para závodu: pořadí zvlášť po kategoriích (ženy, muži)
                        $byCat = [];
                        foreach ($rows as $r) $byCat[$people[$r['id']]['cat_id'] ?? ''][] = $r;
                        foreach ($byCat as $cid => $rs) $groups[] = ['key' => $g['key'] . ':' . $cid, 'name' => $catName[$cid] ?? $g['name'], 'complete' => $g['standings']['complete'], 'rows' => self::rerank($rs)];
                        continue;
                    }
                    $groups[] = ['key' => $g['key'], 'name' => $g['name'], 'complete' => $g['standings']['complete'], 'rows' => $rows];
                }
            } else {
                $p = Ld::project($race, $ev, $settings);
                $by = [];
                foreach ($p['rows'] as $r) $by[$r['cat']][] = $r;
                foreach ($by as $cat => $rs) {
                    $complete = ($p['parts'][$rs[0]['part'] ?? 'main'] ?? $p['closed']) || $p['closed'] || !array_filter($rs, fn($r) => $r['state'] !== 'done');
                    $rows = array_map(fn($r) => ['id' => $r['id'], 'rank' => $r['rank'], 'pos' => $r['rank'], 'status' => $r['status'] !== '' ? $r['status'] : ($r['state'] === 'done' ? '' : ($r['state'] === 'course' ? 'RUN' : 'WAIT')),
                        'res' => $r['result'] !== null ? Ld::fmt($r['result']) : '', 'pen' => $r['pen'], 'gap' => $r['gap'] ? '+' . Ld::fmt($r['gap']) : '',
                        'fin' => '', 'pts' => null, 'll' => false, 'val' => $r['result']], $rs);
                    $groups[] = ['key' => $cat, 'name' => $rs[0]['cat_name'], 'complete' => $complete, 'rows' => $rows];
                }
            }
            if ($ev['kind'] !== 'relay') foreach ($groups as &$g) {
                $g['subs'] = self::subs($g['rows'], $people, $cfg['sub_min'], $cfg['sub_nested']);
                // 2.9.3: skupina para kategorií (výsledková listina para závodu)
                $g['para'] = $g['rows'] !== [] && !array_filter($g['rows'], fn($r) => !isset($paraCat[$people[$r['id']]['cat_id'] ?? '']));
            }
            unset($g);
            $events[] = ['code' => $ev['code'], 'kind' => $ev['kind'], 'name' => $en && $ev['name_en'] ? $ev['name_en'] : $ev['name'], 'groups' => $groups];
        }
        $para = Para::overall($race, $settings, $events, $people);
        if ($para) foreach ($para['groups'] as &$g) $g['subs'] = self::subs($g['rows'], $people, $cfg['sub_min'], $cfg['sub_nested']);
        unset($g);
        return ['events' => $events, 'overall' => self::overall($cfg, $events, $people, $race), 'para' => $para];
    }

    /** Přečíslování podmnožiny řádků (dělená místa zůstávají dělená); ztráta u časů se přepočte od nového vítěze. */
    public static function rerank(array $rows): array
    {
        $i = 0; $place = 0; $prev = null; $base = null;
        foreach ($rows as $r) if ($r['rank'] !== null && isset($r['val'])) { $base = $r['val']; break; }
        foreach ($rows as &$r) {
            $r['orig'] = $r['rank'];
            if ($r['rank'] === null) { if (($r['pos'] ?? null) !== null) $r['pos'] = null; continue; }
            $i++;
            if ($prev === null || $r['rank'] !== $prev) $place = $i;
            $prev = $r['rank'];
            $r['rank'] = $place; $r['pos'] = $place;
            if (($r['gap'] ?? '') !== '' && $base !== null && isset($r['val'])) $r['gap'] = $r['val'] > $base ? '+' . Ld::fmt((int)$r['val'] - (int)$base) : '';
            elseif ($place === 1) $r['gap'] = '';
        }
        unset($r);
        return $rows;
    }

    /** Státní příslušnosti závodníků ve výsledcích podle počtu: [{nat, n}]. */
    public static function nats(array $res, array $people): array
    {
        $ids = [];
        foreach ($res['events'] as $ev) foreach ($ev['groups'] as $g) foreach ($g['rows'] as $r) $ids[$r['id']] = true;
        $cnt = [];
        foreach (array_keys($ids) as $id) { $n = (string)($people[$id]['nat_real'] ?? ''); if (preg_match('/^[A-Z]{3}$/', $n)) $cnt[$n] = ($cnt[$n] ?? 0) + 1; }
        uksort($cnt, fn($x, $y) => ($cnt[$y] <=> $cnt[$x]) ?: strcmp($x, $y));
        return array_map(fn($n) => ['nat' => $n, 'n' => $cnt[$n]], array_keys($cnt));
    }

    /**
     * Redukované pořadí (0.21 Results::reduced): jen závodníci dané státní příslušnosti, přečíslovaní; podkategorie a celkové pořadí z redukovaných.
     */
    public static function reduced(array $race, array $res, array $people, string $nat): array
    {
        $settings = json_decode((string)$race['settings'], true) ?: [];
        $cfg = self::cfg($settings);
        $mine = array_filter($people, fn($p) => ($p['nat_real'] ?? '') === $nat);
        $f = function (array $groups) use ($mine, $people, $cfg) {
            $out = [];
            foreach ($groups as $g) {
                $rows = array_values(array_filter($g['rows'], fn($r) => isset($mine[$r['id']])));
                if (!$rows) continue;
                $rows = self::rerank($rows);
                $out[] = ['rows' => $rows, 'subs' => self::subs($rows, $people, $cfg['sub_min'], $cfg['sub_nested'])] + $g;
            }
            return $out;
        };
        $events = array_map(fn($ev) => ['groups' => $f($ev['groups'])] + $ev, $res['events']);
        $para = $res['para'] ? ['groups' => $f($res['para']['groups'])] + $res['para'] : null;
        return ['events' => $events, 'overall' => self::overall($cfg, $events, $mine, $race), 'para' => $para, 'nat' => $nat];
    }

    /** Body za umístění: pořadí, nebo vlastní řada („0, 2, 3, 4“ – dál +1 za každé místo). */
    public static function points(int $place, array $series): int
    {
        if (!$series) return $place;
        $n = count($series);
        return $place <= $n ? $series[$place - 1] : $series[$n - 1] + ($place - $n);
    }

    /** Celkové pořadí po kategoriích (0.21 Results::overall). */
    public static function overall(array $cfg, array $events, array $people, array $race): ?array
    {
        $o = $cfg['overall'];
        $codes = array_column($events, 'code');
        $discs = array_values(array_filter($o['discs'], fn($d) => in_array($d, $codes, true)));
        if (!$o['on'] || count($discs) < 2) return null;
        $series = trim($o['points']) === '' ? [] : array_map('intval', preg_split('/[\s,;]+/', trim($o['points']), -1, PREG_SPLIT_NO_EMPTY));
        $w = fn(string $d) => max(1, (int)($o['weights'][$d] ?? 1));
        $byDisc = []; $complete = [];
        foreach ($events as $ev) {
            if (!in_array($ev['code'], $discs, true)) continue;
            foreach ($ev['groups'] as $g) {
                $starters = count(array_filter($g['rows'], fn($r) => $r['status'] !== 'DNS' && $r['status'] !== 'WAIT'));
                foreach ($g['rows'] as $r) { $byDisc[$ev['code']][$r['id']] = $r + ['starters' => $starters]; $complete[$ev['code']][$people[$r['id']]['cat_id'] ?? ''] = $g['complete']; }
            }
        }
        $enrolled = [];
        foreach (Db::all('SELECT ee.entry_id, re.code FROM entry_events ee JOIN race_events re ON re.id = ee.event_id WHERE re.race_id = ?', [$race['id']]) as $x) $enrolled[$x['entry_id']][] = $x['code'];
        $wOrder = $discs;
        usort($wOrder, fn($a, $b) => $w($b) <=> $w($a));
        $cats = Db::all('SELECT id, name, name_en, sort FROM categories WHERE race_id = ? AND prone = 0 ORDER BY sort', [$race['id']]);
        $en = I18n::lang() === 'en';
        $out = [];
        foreach ($cats as $cat) {
            $list = [];
            foreach ($people as $p) {
                if ($p['cat_id'] !== $cat['id'] || $p['cancelled'] || array_diff($discs, $enrolled[$p['id']] ?? [])) continue;
                $parts = []; $sum = 0; $wsum = 0; $missing = false; $dns = false;
                foreach ($discs as $d) {
                    $r = $byDisc[$d][$p['id']] ?? null;
                    if ($r && $r['status'] === 'DNS') { $dns = true; break; }
                    if ($r && $r['rank'] !== null && !in_array($r['status'], ['DNF', 'DSQ'], true)) $pt = self::points($r['rank'], $series);
                    elseif ($r && in_array($r['status'], ['DNF', 'DSQ'], true)) $pt = self::points(max(1, $r['starters']), $series);
                    else { $pt = null; $missing = true; }
                    $parts[$d] = ['pts' => $pt, 'place' => $r['rank'] ?? null, 'status' => $r['status'] ?? ''];
                    if ($pt !== null) { $sum += $pt; $wsum += $pt * $w($d); }
                }
                if ($dns) continue;
                $list[] = ['id' => $p['id'], 'parts' => $parts, 'sum' => $missing ? null : $sum, 'wsum' => $wsum, 'rank' => null, 'bib' => $p['bib'] ?? 9999];
            }
            if (!$list) continue;
            $key = function ($x) use ($wOrder) {
                $k = [$x['sum'] === null ? 1 : 0, $x['sum'] ?? 0, $x['wsum']];
                foreach ($wOrder as $d) $k[] = $x['parts'][$d]['place'] ?? 999;
                return $k;
            };
            usort($list, fn($a, $b) => $key($a) <=> $key($b) ?: $a['bib'] <=> $b['bib']);
            $prev = null;
            foreach ($list as $i => &$x) {
                $txt = implode(' · ', array_map(fn($d) => $d . ' ' . (in_array($x['parts'][$d]['status'], ['DNF', 'DSQ'], true) ? $x['parts'][$d]['status'] . ' ' : '') . ($x['parts'][$d]['pts'] ?? '?'), $discs));
                $x['res'] = $x['sum'] !== null ? $txt . ' = ' . I18n::t('heats.pts', ['p' => $x['sum']]) : $txt;
                if ($x['sum'] === null) continue;
                $k = $key($x);
                $x['rank'] = $prev !== null && $prev[0] === $k ? $prev[1] : $i + 1;
                $prev = [$k, $x['rank']];
            }
            unset($x);
            $isComplete = !array_filter($discs, fn($d) => !($complete[$d][$cat['id']] ?? false));
            $rows = array_map(fn($x) => ['id' => $x['id'], 'rank' => $x['rank'], 'pos' => $x['rank'], 'status' => '', 'res' => $x['res'], 'sum' => $x['sum'], 'gap' => '', 'fin' => '', 'pts' => $x['sum'], 'll' => false, 'parts' => $x['parts']], $list);
            $out[] = ['key' => $cat['id'], 'name' => $en && $cat['name_en'] ? $cat['name_en'] : $cat['name'], 'complete' => $isComplete, 'rows' => $rows,
                'subs' => self::subs($rows, $people, $cfg['sub_min'], $cfg['sub_nested'])];
        }
        return ['discs' => $discs, 'series' => $series, 'weights' => array_combine($discs, array_map($w, $discs)), 'groups' => $out];
    }

    /** Medailisté: 1.–3. ve všech skupinách a podkategoriích. */
    public static function medals(array $res, bool $onlyComplete = true): array
    {
        $out = [];
        $add = function (string $code, string $name, array $groups) use (&$out, $onlyComplete) {
            foreach ($groups as $g) {
                if ($onlyComplete && !$g['complete']) continue;
                $top = array_values(array_filter($g['rows'], fn($r) => $r['rank'] !== null && $r['rank'] <= 3));
                if ($top) $out[] = ['code' => $code, 'event' => $name, 'group' => $g['name'], 'sub' => null, 'rows' => $top, 'complete' => (bool)$g['complete']];
                foreach ($g['subs'] ?? [] as $s) {
                    $t2 = array_values(array_filter($s['rows'], fn($r) => $r['rank'] !== null && $r['rank'] <= 3));
                    if ($t2) $out[] = ['code' => $code, 'event' => $name, 'group' => $g['name'], 'sub' => $s['sub'], 'rows' => $t2, 'complete' => (bool)$g['complete']];
                }
            }
        };
        foreach ($res['events'] as $ev) $add($ev['code'], $ev['name'], $ev['groups']);
        if ($res['overall']) $add('overall', I18n::t('res.overall'), $res['overall']['groups']);
        if (!empty($res['para'])) $add('para', I18n::t('res.para'), $res['para']['groups']);
        return $out;
    }
}
