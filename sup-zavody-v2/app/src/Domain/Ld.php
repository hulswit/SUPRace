<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;
use Sup\Core\I18n;

/**
 * Long distance (disciplíny L a PL) – výsledky se počítají ze záznamu událostí (tabulka events, jen přidávání), pravidla jako 0.21 (Race\Ld):
 *  - vlny: kategorie → číslo vlny (race_events.format.waves), výchozí všichni ve vlně 1; start vlny = událost start,
 *  - cíl podle čísla: jediný takový na trati → dojezd; víc stejných čísel (různé sady) → čas bez čísla s výběrem; nikdo → čas bez čísla,
 *  - dojezd už dojetého = čas bez čísla (nic se neztratí), ruční čas, stavy DNF/DNS/DSQ, penalizace, prohození, ukončení (auto DNF/DNS),
 *  - pořadí v kategorii: výsledný čas (čas na trati + penalizace) × faktor para třídy v para závodě; pak DNF, DSQ, DNS.
 * Zrušení libovolné události = událost void (VRÁTIT). Pořadí zpracování = pořadí příjmu na serveru (cursor).
 */
final class Ld
{
    public const STATUSES = ['DNF', 'DNS', 'DSQ'];
    private const ST_ORDER = ['' => 0, 'DNF' => 1, 'DSQ' => 2, 'DNS' => 3];
    public const PD_FACTORS = ['PD1' => 0.6782, 'PD2' => 0.7405, 'PD3' => 0.8236, 'PD4' => 0.8536];

    /** Vlny disciplíny: category_id => číslo vlny (chybějící = 1). */
    public static function waves(array $ev): array
    {
        $f = json_decode((string)($ev['format'] ?? '{}'), true) ?: [];
        return array_map('intval', (array)($f['waves'] ?? []));
    }

    /**
     * Skutečné vlny kategorií (2.8.12): nastavené vlny (format.waves), ale para kategorie se řídí druhem závodu –
     *  - para závod s long distance: para kategorie mají vlastní start – vlnu za posledními vlnami ostatních (nastavená vlna se nechá,
     *    jen když v ní nejede nikdo jiný), takže se s normálním longem nemíchají,
     *  - běžný závod: ParaSup patří pod Sport – jede ve vlně Sportu téhož pohlaví (bez Sportu ve vlně nastavené).
     * @return array{waves: array<string, int>, para: string} para = 'own' | 'sport' | ''
     */
    public static function effWaves(array $race, array $ev, array $settings, ?array $cats = null): array
    {
        $conf = self::waves($ev);
        $cats ??= Db::all('SELECT * FROM categories WHERE race_id = ?', [$race['id']]);
        $out = [];
        foreach ($cats as $c) $out[$c['id']] = $conf[$c['id']] ?? 1;
        if ($ev['code'] !== 'L' || ($ev['kind'] ?? 'wave') !== 'wave') return ['waves' => $out, 'para' => ''];
        $para = array_values(array_filter($cats, fn($c) => (int)$c['para'] === 1 && !(int)$c['prone']));
        if (!$para) return ['waves' => $out, 'para' => ''];
        $normal = array_values(array_filter($cats, fn($c) => !(int)$c['para'] && !(int)$c['prone']));
        // vlna, která už odstartovala, se zpětně nemění (proběhlé závody a závod v běhu drží dosavadní vlny)
        $started = [];
        foreach (Db::all("SELECT type, data FROM events WHERE event_id = ? AND type IN ('start', 'start_cancel') ORDER BY at_ms, cursor", [$ev['id']]) as $x) {
            $w = (int)((json_decode((string)$x['data'], true) ?: [])['wave'] ?? 1);
            if ($x['type'] === 'start') $started[$w] = true; else unset($started[$w]);
        }
        // para závodníci už mají ve vlně zápis (proběhlý nebo běžící závod) → dosavadní vlna platí, dokud nová neodstartovala
        $paraIds = array_column($para, 'id');
        $paraRes = (bool)Db::val('SELECT 1 FROM events x JOIN entries e ON e.id = x.entrant_id WHERE x.event_id = ? AND e.category_id IN ('
            . implode(',', array_fill(0, count($paraIds), '?')) . ") AND x.type IN ('finish', 'time', 'status', 'assign') LIMIT 1", [$ev['id'], ...$paraIds]);
        $keep = fn(array $c, int $to) => $paraRes && isset($started[$out[$c['id']]]) && !isset($started[$to]);
        if (Para::race($settings) && in_array('L', Para::discs($settings, Para::codes($race['id'])), true)) {
            // vlny, ve kterých jedou přihlášení závodníci ostatních kategorií
            $withRiders = array_flip(array_column(Db::all('SELECT DISTINCT e.category_id FROM entries e JOIN entry_events ee ON ee.entry_id = e.id
                WHERE ee.event_id = ? AND e.status <> ?', [$ev['id'], 'cancelled']), 'category_id'));
            $used = array_values(array_unique(array_map(fn($c) => $out[$c['id']], array_filter($normal, fn($c) => isset($withRiders[$c['id']])))));
            $all = array_map(fn($c) => $out[$c['id']], $normal);
            $own = ($all ? max($all) : 0) + 1;
            foreach ($para as $c) if (in_array($out[$c['id']], $used, true) && !$keep($c, $own)) $out[$c['id']] = $own;
            return ['waves' => $out, 'para' => 'own'];
        }
        $sport = [];
        foreach ($normal as $c) if (($c['code'] ?? '') === 'Sport' || str_starts_with((string)$c['name'], 'Sport')) $sport[$c['gender']] ??= $out[$c['id']];
        if (!$sport) return ['waves' => $out, 'para' => ''];
        foreach ($para as $c) { $to = $sport[$c['gender']] ?? reset($sport); if (!$keep($c, $to)) $out[$c['id']] = $to; }
        return ['waves' => $out, 'para' => 'sport'];
    }

    /** Závodníci disciplíny: přihlášky s touto disciplínou (odhlášené jen když už mají zápis – doplní project). */
    private static function entrants(array $race, array $ev, array $settings): array
    {
        if (($ev['kind'] ?? '') === 'relay') return Relay::entrants($race, $ev);
        $prone = in_array($ev['code'], Template::PRONE, true);
        $cats = [];
        foreach (Db::all('SELECT * FROM categories WHERE race_id = ?', [$race['id']]) as $c) $cats[$c['id']] = $c;
        $proneCat = [];
        foreach ($cats as $c) if ($c['prone']) $proneCat[$c['gender']] = $c;
        $sets = array_column(Db::all('SELECT id, name, name_en, color FROM start_groups WHERE race_id = ?', [$race['id']]), null, 'id');
        $eff = self::effWaves($race, $ev, $settings, array_values($cats));
        $waves = $eff['waves'];
        $own = $eff['para'] === 'own';   // 2.8.21: para závod – para long je samostatná část (vlastní start, cíl i ukončení)
        $para = in_array('L', Para::discs($settings, Para::codes($race['id'])), true) && !$prone;
        $factors = Para::cfg($settings)['factors'];
        $out = [];
        foreach (Db::all("SELECT e.id, e.bib, e.status, e.category_id, e.group_id, p.first_name, p.last_name, p.gender, p.para_class, c.name AS club
            FROM entries e JOIN entry_events ee ON ee.entry_id = e.id JOIN persons p ON p.id = e.person_id LEFT JOIN clubs c ON c.id = p.club_id
            WHERE e.race_id = ? AND ee.event_id = ?", [$race['id'], $ev['id']]) as $e) {
            $cat = $prone ? ($proneCat[$e['gender']] ?? null) : ($cats[$e['category_id']] ?? null);
            if (!$cat) continue;
            $set = $e['group_id'] ? ($sets[$e['group_id']] ?? null) : null;
            $out[$e['id']] = [
                'id' => $e['id'], 'bib' => $e['bib'] !== null ? (int)$e['bib'] : null, 'first' => $e['first_name'], 'last' => $e['last_name'], 'club' => $e['club'],
                'cat' => $cat['id'], 'cat_name' => I18n::lang() === 'en' && $cat['name_en'] ? $cat['name_en'] : $cat['name'],
                'set' => $e['group_id'], 'color' => $set['color'] ?? '#dddddd',
                'wave' => $waves[$cat['id']] ?? 1, 'part' => $own && (int)$cat['para'] ? 'para' : 'main', 'cancelled' => $e['status'] === 'cancelled',
                'factor' => $para && $cat['para'] && isset($factors[$e['para_class'] ?? '']) ? (float)$factors[$e['para_class']] : 1.0,
                'start' => null, 'fin' => null, 'status' => '', 'auto' => false, 'pen' => 0, 'reason' => '', 'touched' => false,
            ];
        }
        return $out;
    }

    /**
     * Stav disciplíny z událostí. $upTo = zpracovat jen události s cursor <= $upTo (pro odpověď na právě přijatou událost).
     * @return array{rows: list<array>, free: list<array>, waves: list<array>, closed: bool, outcome: array<string, array>}
     */
    public static function project(array $race, array $ev, ?array $settings = null): array
    {
        $settings ??= json_decode((string)$race['settings'], true) ?: [];
        $rows = self::entrants($race, $ev, $settings);
        foreach ($rows as &$x) $x['part'] ??= 'main';   // štafeta
        unset($x);
        $events = Db::all('SELECT id, type, at_ms, entrant_id, data, cursor FROM events WHERE race_id = ? AND event_id = ? ORDER BY at_ms, cursor', [$race['id'], $ev['id']]);
        // 2.8.17: veřejný pohled jen s potvrzenými výsledky (změny z časomíry po posledním potvrzení se vynechají)
        if ($skip = Confirm::skip($race, $ev, $settings)) $events = array_values(array_filter($events, fn($e) => !isset($skip[$e['id']])));
        $voided = [];
        foreach ($events as $e) if ($e['type'] === 'void') { $d = json_decode($e['data'], true) ?: []; if (!empty($d['ref'])) $voided[$d['ref']] = $e['id']; }
        $starts = []; $free = []; $outcome = [];
        // 2.8.21: ukončení po částech – v para závodě se para long ukončuje zvlášť (událost close/reopen s data.part); bez části = celá disciplína
        $closedP = ['main' => false, 'para' => false];
        $isClosed = function (?string $p) use (&$closedP): bool { return $p ? $closedP[$p] : $closedP['main'] && $closedP['para']; };
        $wavePart = function (int $w) use (&$rows): string { foreach ($rows as $x) if ($x['wave'] === $w) return $x['part']; return 'main'; };
        $fp = null;
        $state = function (array $r) use (&$starts): string {
            if ($r['status'] !== '' || $r['fin'] !== null) return 'done';
            return isset($starts[$r['wave']]) ? 'course' : 'wait';
        };
        $label = fn(array $r) => trim(($r['bib'] ? $r['bib'] . ' ' : '') . $r['last'] . ' ' . $r['first']);
        $toFree = function (string $id, int $at, ?int $hint, array $choose, string $msg) use (&$free, &$outcome, &$fp) {
            $free[$id] = ['id' => $id, 'at' => $at, 'hint' => $hint, 'choose' => $choose, 'part' => $fp ?? ''];
            $outcome[$id] = ['kind' => 'free', 'msg' => $msg, 'free' => $id, 'choose' => $choose];
        };
        foreach ($events as $e) {
            $id = $e['id'];
            if ($e['type'] === 'void') { $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('ld.voided')]; continue; }
            if (isset($voided[$id])) { $outcome[$id] = ['kind' => 'voided', 'msg' => I18n::t('ld.voided')]; continue; }
            if ($e['type'] === 'confirm') { $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('res.confirmed')]; continue; }
            $d = json_decode($e['data'], true) ?: [];
            $at = (int)$e['at_ms'];
            $r = $e['entrant_id'] && isset($rows[$e['entrant_id']]) ? $rows[$e['entrant_id']] : null;
            $ent = $e['entrant_id'];
            $fp = in_array($d['part'] ?? null, ['main', 'para'], true) ? $d['part'] : null;
            switch ($e['type']) {
                case 'start':
                    $w = (int)($d['wave'] ?? 1);
                    if ($isClosed($wavePart($w)) || isset($starts[$w])) { $outcome[$id] = ['kind' => 'ignored', 'msg' => I18n::t('ld.start_dup', ['w' => $w]), 'check' => true]; break; }
                    $starts[$w] = $at;
                    $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('ld.started', ['w' => $w, 't' => self::clock($at)])];
                    break;
                case 'start_edit':
                    $w = (int)($d['wave'] ?? 1);
                    if (isset($starts[$w]) && isset($d['at'])) $starts[$w] = (int)$d['at'];
                    $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('ld.start_edited', ['w' => $w])];
                    break;
                case 'start_cancel':
                    $w = (int)($d['wave'] ?? 1);
                    $was = $starts[$w] ?? null;
                    unset($starts[$w]);
                    // 2.8.12: časy bez čísla po zrušeném startu zmizí, když nemohou patřit jiné vlně, která jede dál (ta odstartovala před nimi)
                    if ($was !== null) foreach ($free as $fid => $f) if ($f['at'] >= $was && !array_filter($starts, fn($st) => $st <= $f['at'])) unset($free[$fid]);
                    foreach ($rows as $k => $x) if ($x['wave'] === $w) { $rows[$k] = array_merge($x, ['fin' => null, 'status' => '', 'auto' => false, 'pen' => 0, 'reason' => '']); }
                    $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('ld.start_cancelled', ['w' => $w])];
                    break;
                case 'finish':
                    if ($isClosed($r ? $r['part'] : $fp)) { $toFree($id, $at, null, [], I18n::t('ld.closed_free')); break; }
                    if ($r) {
                        if ($state($r) === 'course') { $rows[$ent]['fin'] = max($at, (int)$starts[$r['wave']]); $rows[$ent]['touched'] = true; $outcome[$id] = ['kind' => 'finish', 'msg' => I18n::t('ld.finish', ['n' => $label($r)]), 'entrant' => $ent]; }
                        else { $toFree($id, $at, $r['bib'], [], I18n::t($state($r) === 'done' ? 'ld.already' : 'ld.not_started', ['n' => $label($r)])); if ($state($r) === 'done') $outcome[$id]['check'] = true; }
                        break;
                    }
                    $no = isset($d['no']) && $d['no'] !== '' ? (int)$d['no'] : null;
                    if ($no === null) { $toFree($id, $at, isset($d['hint']) ? (int)$d['hint'] : null, [], I18n::t('ld.free', ['t' => self::clock($at)])); break; }
                    $sets = (array)($d['sets'] ?? []);
                    $same = array_filter($rows, fn($x) => $x['bib'] === $no && !$x['cancelled'] && (!$sets || in_array($x['set'], $sets, true)) && (!$fp || $x['part'] === $fp));
                    $course = array_values(array_filter($same, fn($x) => $state($x) === 'course'));
                    if (count($course) === 1) {
                        $k = $course[0]['id'];
                        $rows[$k]['fin'] = max($at, (int)$starts[$course[0]['wave']]); $rows[$k]['touched'] = true;
                        $outcome[$id] = ['kind' => 'finish', 'msg' => I18n::t('ld.finish', ['n' => $label($course[0])]), 'entrant' => $k];
                    } elseif (count($course) > 1) {
                        $toFree($id, $at, $no, array_column($course, 'id'), I18n::t('ld.choose', ['n' => $no]));
                    } else {
                        $why = !$same ? 'ld.nobody' : (array_filter($same, fn($x) => $state($x) === 'done') ? 'ld.no_done' : 'ld.no_wait');
                        $toFree($id, $at, $no, [], I18n::t($why, ['n' => $no]) . ' ' . I18n::t('ld.saved_free', ['t' => self::clock($at)]));
                        if ($why === 'ld.no_done') $outcome[$id]['check'] = true;
                    }
                    break;
                case 'assign':
                    $f = $free[$d['free'] ?? ''] ?? null;
                    if (!$f || !$r) { $outcome[$id] = ['kind' => 'ignored', 'msg' => I18n::t('ld.assign_bad')]; break; }
                    if ($state($r) !== 'course' || $f['at'] < $starts[$r['wave']]) { $outcome[$id] = ['kind' => 'ignored', 'msg' => I18n::t('ld.assign_not_course', ['n' => $label($r)]), 'check' => true]; break; }
                    $rows[$ent]['fin'] = $f['at']; $rows[$ent]['touched'] = true;
                    unset($free[$f['id']]);
                    $outcome[$id] = ['kind' => 'finish', 'msg' => I18n::t('ld.assigned', ['t' => self::clock($f['at']), 'n' => $label($r)]), 'entrant' => $ent];
                    break;
                case 'free_delete':
                    unset($free[$d['free'] ?? '']);
                    $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('ld.free_deleted')];
                    break;
                case 'time':
                    if (!$r) break;
                    if (($d['ms'] ?? null) === null) $rows[$ent]['fin'] = null;
                    elseif (isset($starts[$r['wave']])) $rows[$ent]['fin'] = $starts[$r['wave']] + (int)$d['ms'];
                    $rows[$ent]['touched'] = true;
                    $outcome[$id] = ['kind' => 'ok', 'msg' => $label($r) . ': ' . (($d['ms'] ?? null) === null ? I18n::t('ld.fin_cleared') : self::fmt((int)$d['ms']))];
                    break;
                case 'status':
                    if (!$r) break;
                    $rows[$ent]['status'] = in_array($d['status'] ?? '', self::STATUSES, true) ? $d['status'] : '';
                    $rows[$ent]['auto'] = false; $rows[$ent]['touched'] = true;
                    $outcome[$id] = ['kind' => 'ok', 'msg' => $label($r) . ': ' . ($rows[$ent]['status'] ?: I18n::t('ld.no_status'))];
                    break;
                case 'penalty':
                    if (!$r) break;
                    $sec = max(0, (int)($d['sec'] ?? 0));
                    $tot = !empty($d['add']) ? $rows[$ent]['pen'] + $sec : $sec;
                    $rows[$ent]['pen'] = min($tot, 86400);
                    $rows[$ent]['reason'] = $tot ? ((string)($d['reason'] ?? '') ?: $rows[$ent]['reason']) : '';
                    $rows[$ent]['touched'] = true;
                    $outcome[$id] = ['kind' => 'ok', 'msg' => $label($r) . ': ' . ($tot ? I18n::t('ld.pen', ['p' => self::fmt($tot * 1000)]) : I18n::t('ld.no_pen'))];
                    break;
                case 'swap':
                    $a = $rows[$d['a'] ?? ''] ?? null; $b = $rows[$d['b'] ?? ''] ?? null;
                    if (!$a || !$b || $a['fin'] === null || $a['status'] !== '' || $b['status'] !== '') { $outcome[$id] = ['kind' => 'ignored', 'msg' => I18n::t('ld.swap_bad')]; break; }
                    if ($b['fin'] !== null) { [$rows[$a['id']]['fin'], $rows[$b['id']]['fin']] = [$b['fin'], $a['fin']]; }
                    elseif ($state($b) === 'course') { $rows[$b['id']]['fin'] = $a['fin']; $rows[$a['id']]['fin'] = null; }
                    else { $outcome[$id] = ['kind' => 'ignored', 'msg' => I18n::t('ld.swap_bad')]; break; }
                    $rows[$a['id']]['touched'] = $rows[$b['id']]['touched'] = true;
                    $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('ld.swapped', ['a' => $label($a), 'b' => $label($b)])];
                    break;
                case 'close':
                    if ($isClosed($fp)) break;
                    foreach ($rows as $k => $x) {
                        if (($x['cancelled'] && !$x['touched']) || ($fp && $x['part'] !== $fp)) continue;
                        $st = $state($x);
                        if ($st === 'course') { $rows[$k]['status'] = 'DNF'; $rows[$k]['auto'] = true; }
                        elseif ($st === 'wait') { $rows[$k]['status'] = 'DNS'; $rows[$k]['auto'] = true; }
                    }
                    if ($fp) $closedP[$fp] = true; else $closedP = ['main' => true, 'para' => true];
                    $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('ld.closed')];
                    break;
                case 'reopen':
                    foreach ($rows as $k => $x) if ($x['auto'] && (!$fp || $x['part'] === $fp)) { $rows[$k]['status'] = ''; $rows[$k]['auto'] = false; }
                    if ($fp) $closedP[$fp] = false; else $closedP = ['main' => false, 'para' => false];
                    $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('ld.reopened')];
                    break;
            }
        }
        // výstup
        $out = [];
        foreach ($rows as $x) {
            if ($x['cancelled'] && !$x['touched'] && $x['status'] === '') continue;   // odhlášený bez zápisu
            $x['start'] = $starts[$x['wave']] ?? null;
            $x['state'] = $state($x);
            $x['net'] = $x['fin'] !== null && $x['start'] !== null ? $x['fin'] - $x['start'] : null;
            $x['result'] = $x['net'] !== null ? (int)round(($x['net'] + $x['pen'] * 1000) * $x['factor']) : null;
            $x['rank'] = null; $x['gap'] = null; $x['gpos'] = 0;
            unset($x['touched']);
            $out[] = $x;
        }
        self::rank($out);
        $waves = [];
        foreach ($out as $x) {
            $w = &$waves[$x['wave']];
            $w ??= ['wave' => $x['wave'], 'part' => $x['part'], 'start' => $starts[$x['wave']] ?? null, 'cats' => [], 'count' => 0, 'course' => 0];
            $w['cats'][$x['cat_name']] = true; $w['count']++; if ($x['state'] === 'course') $w['course']++;
            unset($w);
        }
        ksort($waves);
        $waves = array_values(array_map(fn($w) => ['cats' => array_keys($w['cats'])] + $w, $waves));
        // 2.8.15: vlny všech kategorií disciplíny (i bez přihlášených) – průvodce a záložka Long distance je nastaví předem
        $pw = ''; $cw = [];
        if (($ev['kind'] ?? 'wave') === 'wave') {
            $eff = self::effWaves($race, $ev, $settings);
            $pw = $eff['para'];
            $prone = in_array($ev['code'], Template::PRONE, true);
            foreach (Db::all('SELECT id, prone FROM categories WHERE race_id = ? ORDER BY sort', [$race['id']]) as $c)
                if ((bool)$c['prone'] === $prone) $cw[$c['id']] = $eff['waves'][$c['id']] ?? 1;
        }
        // celá disciplína je ukončená, když jsou ukončené všechny její části (bez závodníků = podle hlavní části)
        $present = array_values(array_unique(array_column($out, 'part'))) ?: ['main'];
        $closed = !array_filter($present, fn($p) => !$closedP[$p]);
        return ['rows' => $out, 'free' => array_values($free), 'waves' => $waves, 'closed' => $closed, 'parts' => $closedP, 'outcome' => $outcome, 'para_wave' => $pw, 'cat_waves' => (object)$cw];
    }

    /** Pořadí v kategoriích (jako 0.21): s výsledkem podle výsledného času, pak DNF, DSQ, DNS, na trati, na startu. */
    private static function rank(array &$rows): void
    {
        $key = fn(array $r) => [$r['status'] === '' && $r['result'] !== null ? 0 : ($r['status'] !== '' ? 1 : 2), self::ST_ORDER[$r['status']] ?? 0,
            $r['result'] ?? PHP_INT_MAX, $r['state'] === 'course' ? 0 : 1, $r['bib'] ?? 9999];
        usort($rows, fn($a, $b) => [$a['cat']] <=> [$b['cat']] ?: $key($a) <=> $key($b));
        $by = [];
        foreach ($rows as $i => $r) $by[$r['cat']][] = $i;
        foreach ($by as $idx) {
            $best = null; $rank = 0; $prev = null;
            foreach ($idx as $pos => $i) {
                $rows[$i]['gpos'] = $pos + 1;
                if ($rows[$i]['status'] === '' && $rows[$i]['result'] !== null) {
                    $best ??= $rows[$i]['result'];
                    if ($prev === null || $rows[$i]['result'] !== $prev) $rank = $pos + 1;
                    $prev = $rows[$i]['result'];
                    $rows[$i]['rank'] = $rank;
                    $rows[$i]['gap'] = $rows[$i]['result'] - $best;
                }
            }
        }
    }

    /** Čas v ms → „1:02:03“, pod hodinu „45:12“, s desetinami „45:12.3“. */
    public static function fmt(?int $ms, bool $tenths = false): string
    {
        if ($ms === null) return '';
        $t = $tenths ? (int)round(abs($ms) / 100) : intdiv(abs($ms), 1000) * 10;
        $h = intdiv($t, 36000); $m = intdiv($t % 36000, 600); $s = intdiv($t % 600, 10); $d = $t % 10;
        return ($ms < 0 ? '−' : '') . ($h ? $h . ':' . str_pad((string)$m, 2, '0', STR_PAD_LEFT) : (string)$m) . ':' . str_pad((string)$s, 2, '0', STR_PAD_LEFT) . ($tenths ? '.' . $d : '');
    }

    public static function clock(?int $ms): string { return $ms === null ? '' : date('H:i:s', intdiv($ms, 1000)); }

    /** Penalizace: „30“, „0:30“, „2 min“, „1 min 30“, „45 s“ → sekundy; '' / bez = 0; neplatné → null. */
    public static function parsePenalty(mixed $v): ?int
    {
        $s = mb_strtolower(trim((string)$v));
        $s = ltrim($s, '+ ');
        if ($s === '' || $s === 'bez' || $s === '0') return 0;
        $s = (string)preg_replace('/\s+/', ' ', str_replace(',', '.', $s));
        if (preg_match('/^(\d+)$/', $s, $m)) return (int)$m[1];
        if (preg_match('/^(\d+) ?s(ek(und[ay]?)?)?\.?$/u', $s, $m)) return (int)$m[1];
        if (preg_match('/^(\d+):([0-5]?\d)$/', $s, $m)) return (int)$m[1] * 60 + (int)$m[2];
        if (preg_match('/^(\d+) ?min(ut[ay]?)?\.?( (\d+) ?(s(ek(und[ay]?)?)?)?)?$/u', $s, $m)) return (int)$m[1] * 60 + (int)($m[4] ?? 0);
        return null;
    }

    /** Čas na trati „h:mm:ss(.d)“ / „mm:ss(.d)“ → ms; neplatné → null. */
    public static function parseTime(string $v): ?int
    {
        if (!preg_match('/^(?:(\d+):)?(\d{1,2}):(\d{2})(?:[.,](\d{1,3}))?$/', trim($v), $m)) return null;
        if ((int)$m[3] > 59 || ($m[1] !== '' && (int)$m[2] > 59)) return null;
        $frac = isset($m[4]) ? (int)round((float)('0.' . $m[4]) * 1000) : 0;
        return (((int)($m[1] ?: 0) * 3600) + (int)$m[2] * 60 + (int)$m[3]) * 1000 + $frac;
    }
}
