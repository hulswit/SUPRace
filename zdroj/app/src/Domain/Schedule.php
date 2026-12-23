<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Core\Db;
use Sup\Core\I18n;

/**
 * Harmonogram dne (pravidla 0.21 Race\Schedule) – jeden společný pro Sprint s Prone Sprintem (S) a jeden pro Technical s Prone Technical (T).
 *
 * Nastavení v races.settings.schedule[S|T]: start, step (délka jízdy bez kol okruhu), change (přechod mezi jízdami), pause_from / pause_to
 * (polední pauza – jízda, která by ji nestihla, se posune za ni), delay (zpoždění čekajících jízd), mode (group = po kategoriích, alt =
 * střídavě), order (pořadí skupin), laps {'*' | skupina: {mpl, R, SF, A…J}} (minut na kolo okruhu a počet kol okruhu), roundStart
 * (pevný začátek kola R1, R2…, SF, F), rest (pauza mezi koly kategorie – upozornění), end (konec dne – upozornění),
 * manual (ruční pořadí uid jízd 'kód|skupina|kolo|rozjížďka'; nová kola se zařadí za předchůdce v automatickém pořadí).
 * Do harmonogramu patří i kola, která ještě nejsou nasazená (podle plánu skupiny).
 */
final class Schedule
{
    public const KINDS = ['R', 'SF', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];
    public const BASES = ['S' => ['S', 'PS'], 'T' => ['T', 'PT']];
    private const HM = '/^\d{1,2}:\d{2}$/';

    public static function hm(string $v): int { [$h, $m] = array_map('intval', explode(':', $v)); return $h * 60 + $m; }
    public static function clock(int $t): string { return sprintf('%02d:%02d', intdiv($t, 60) % 24, $t % 60); }

    public static function baseOf(string $code): string { return ['PS' => 'S', 'PT' => 'T'][$code] ?? $code; }

    private static function lapRow(array $in, bool $def): array
    {
        $o = [];
        if (isset($in['mpl']) && trim((string)$in['mpl']) !== '') $o['mpl'] = round(max(0, min(60, (float)str_replace(',', '.', (string)$in['mpl']))), 1);
        foreach (self::KINDS as $k) if (isset($in[$k]) && trim((string)$in[$k]) !== '') $o[$k] = max(1, min(20, (int)$in[$k]));
        if ($def) $o += ['mpl' => 0.0, 'R' => 1, 'SF' => 1, 'A' => 1, 'B' => 1];
        return $o;
    }

    /** Nastavení harmonogramu základu s výchozími hodnotami. */
    public static function cfg(array $settings, string $base): array
    {
        $c = (array)(((array)($settings['schedule'] ?? []))[$base] ?? []);
        $rs = [];
        foreach ((array)($c['roundStart'] ?? []) as $k => $v) if (preg_match('/^(R\d+|SF|F)$/', (string)$k) && preg_match(self::HM, (string)$v)) $rs[$k] = (string)$v;
        $laps = ['*' => self::lapRow((array)(((array)($c['laps'] ?? []))['*'] ?? []), true)];
        foreach ((array)($c['laps'] ?? []) as $g => $row) if ($g !== '*' && ($r = self::lapRow((array)$row, false))) $laps[(string)$g] = $r;
        $pf = (string)($c['pause_from'] ?? ''); $pt = (string)($c['pause_to'] ?? '');
        $pauseOk = preg_match(self::HM, $pf) && preg_match(self::HM, $pt) && self::hm($pt) > self::hm($pf);
        return ['start' => preg_match(self::HM, (string)($c['start'] ?? '')) ? (string)$c['start'] : '', 'step' => max(0, (int)($c['step'] ?? 0)),
            'change' => max(0, min(60, (int)($c['change'] ?? 0))), 'pause_from' => $pauseOk ? $pf : '', 'pause_to' => $pauseOk ? $pt : '',
            'delay' => max(0, min(240, (int)($c['delay'] ?? 0))), 'mode' => ($c['mode'] ?? '') === 'alt' ? 'alt' : 'group',
            'order' => array_values(array_filter((array)($c['order'] ?? []), 'is_string')), 'laps' => $laps, 'roundStart' => $rs,
            'rest' => max(0, min(240, (int)($c['rest'] ?? 0))), 'end' => preg_match(self::HM, (string)($c['end'] ?? '')) ? (string)$c['end'] : '',
            'manual' => array_values(array_filter((array)($c['manual'] ?? []), 'is_string'))];
    }

    /** Popis kola v souhrnu kontrol: „1. kolo“, „semifinále“, „finále“. */
    private static function roundLabel(string $type, int $round): string
    {
        return $type === 'final' ? I18n::t('sch.r_final') : ($type === 'semi' ? I18n::t('sch.r_semi') : I18n::t('sch.r_round', ['n' => $round]));
    }

    public static function kind(string $type, int $heat): string
    {
        return $type === 'final' ? chr(64 + max(1, min(10, $heat))) : ($type === 'semi' ? 'SF' : 'R');
    }

    /** Délka jízdy (min) a počet kol okruhu (0 = podle výchozí délky jízdy). */
    public static function duration(array $c, string $grp, string $type, int $heat): array
    {
        $l = ($c['laps'][$grp] ?? []) + $c['laps']['*'];
        $n = (int)($l[self::kind($type, $heat)] ?? $l['B']);
        if ($l['mpl'] > 0) return [(int)ceil($n * $l['mpl'] - 1e-9) + $c['change'], $n];
        return [$c['step'], 0];
    }

    public static function rank(string $type, int $round): int { return $type === 'final' ? 1000 : ($type === 'semi' ? 500 : $round); }
    public static function phase(string $type, int $round): string { return $type === 'final' ? 'F' : ($type === 'semi' ? 'SF' : 'R' . $round); }

    private static function name(string $type, int $round, int $heat): string
    {
        return match ($type) {
            'final' => I18n::t('heats.final', ['f' => Heats::finalLetter($heat)]),
            'pts' => I18n::t('heats.pts_round', ['r' => $round, 'h' => $heat]),
            'run' => I18n::t('heats.run_round', ['r' => $round, 'h' => $heat]),
            'semi' => I18n::t('heats.semi', ['h' => $heat]),
            default => I18n::t('heats.heat', ['h' => $heat]) . ($round > 1 ? ' (' . I18n::t('heats.round_n', ['r' => $round]) . ')' : ''),
        };
    }

    /** Kola skupiny, která ještě nejsou nasazená: [{round, type, count}]. */
    private static function planned(array $ev, array $g, array $starts): array
    {
        $cfg = Heats::cfg($ev, $g['key'], $g['para_run']);
        $mine = array_values(array_filter($starts, fn($s) => $s['grp'] === $g['key']));
        $n = $mine ? $g['seeded'] : $g['n'];
        if (!$n) return [];
        if ($mine && array_filter($mine, fn($s) => $s['type'] === 'final')) return [];
        $h = max(1, (int)ceil($n / $cfg['size']));
        $finals = fn() => $cfg['run'] || $h < 2 ? [] : [['round' => $cfg['rounds'] + 1, 'type' => 'final', 'count' => count(Heats::splitFinals(range(1, $n), $cfg['fsize'], $cfg['finals'], $cfg['ll']))]];
        if ($cfg['points']) {
            if ($mine) return $finals();
            $out = [];
            for ($r = 1; $r <= $cfg['rounds']; $r++) $out[] = ['round' => $r, 'type' => $cfg['run'] ? 'run' : 'pts', 'count' => $h];
            return array_merge($out, $finals());
        }
        $plan = $mine ? $cfg['plan'] : Heats::choose($n, $cfg);
        if (!$plan) return [];
        $all = [];
        foreach ($plan['rounds'] as $i => $r) $all[] = ['round' => $i + 1, 'type' => $r['type'], 'count' => count($r['heats'])];
        $all[] = ['round' => count($plan['rounds']) + 1, 'type' => 'final', 'count' => count($plan['finals'])];
        if (!$mine) return $all;
        $maxR = max(array_column($mine, 'round'));
        $rows = [];
        foreach ($mine as $s) foreach ($s['rows'] as $x) $rows[] = (object)['round' => $s['round'], 'heat' => $s['heat'], 'type' => $s['type']];
        if (!Heats::fits($rows, $plan)) return [];
        return array_values(array_filter($all, fn($p) => $p['round'] > $maxR));
    }

    /**
     * Harmonogram jednoho základu. $P = kód disciplíny => [ev, project] (Heats::project).
     * @return array{items: list<array>, warn: list<string>, end: ?string, cfg: array, groups: list<array{key: string, name: string}>}
     */
    public static function build(array $settings, string $base, array $P): array
    {
        $c = self::cfg($settings, $base);
        $items = []; $groups = [];
        $codes = array_values(array_filter(self::BASES[$base] ?? [$base], fn($k) => isset($P[$k])));
        foreach ($codes as $di => $code) {
            [$ev, $p] = $P[$code];
            $seen = [];
            // 2.9.48: para jízdy para závodu nejsou v harmonogramu ostatních rozjížděk (samostatně v záložce Para, vlastní číslování)
            $para = [];
            foreach ($p['groups'] as $g) if (!empty($g['para_run'])) $para[$g['key']] = true;
            $p['groups'] = array_values(array_filter($p['groups'], fn($g) => !isset($para[$g['key']])));
            $p['starts'] = array_values(array_filter($p['starts'], fn($s) => !isset($para[$s['grp']])));
            foreach ($p['groups'] as $g) if ($g['n'] || $g['rounds']) $groups[$g['key']] ??= ['key' => $g['key'], 'name' => $g['name'] . ($di ? ' · ' . $code : '')];
            foreach ($p['starts'] as $s) {
                $k = $s['grp'] . '|' . $s['round'] . '|' . $s['heat'];
                $seen[$k] = true;
                $items[] = ['uid' => "$code|$k", 'code' => $code, 'di' => $di, 'grp' => $s['grp'], 'grp_name' => $s['grp_name'], 'round' => $s['round'], 'heat' => $s['heat'], 'type' => $s['type'],
                    'name' => $s['name'], 'planned' => false, 'start_id' => $s['id'], 'n' => count($s['rows']), 'started' => $s['touched'], 'done' => $s['done'],
                    'ids' => array_column($s['rows'], 'id')];
            }
            foreach ($p['groups'] as $g) foreach (self::planned($ev, $g, $p['starts']) as $pl) for ($hh = 1; $hh <= $pl['count']; $hh++) {
                $k = $g['key'] . '|' . $pl['round'] . '|' . $hh;
                if (isset($seen[$k])) continue;
                $seen[$k] = true;
                $items[] = ['uid' => "$code|$k", 'code' => $code, 'di' => $di, 'grp' => $g['key'], 'grp_name' => $g['name'], 'round' => $pl['round'], 'heat' => $hh, 'type' => $pl['type'],
                    'name' => self::name($pl['type'], $pl['round'], $hh), 'planned' => true, 'start_id' => null, 'n' => null, 'started' => false, 'done' => false, 'ids' => []];
            }
        }
        // pořadí skupin: uložené, chybějící podle pořadí kategorií
        $order = array_values(array_filter($c['order'], fn($k) => isset($groups[$k])));
        foreach (array_keys($groups) as $k) if (!in_array($k, $order, true)) $order[] = $k;
        $gi = fn($g) => ($i = array_search($g, $order, true)) === false ? 99 : $i;
        usort($items, function ($a, $b) use ($gi, $c) {
            if ($p = self::rank($a['type'], $a['round']) <=> self::rank($b['type'], $b['round'])) return $p;
            $fin = $a['type'] === 'final';
            $ha = $fin ? -$a['heat'] : $a['heat']; $hb = $fin ? -$b['heat'] : $b['heat'];
            $r = $c['mode'] === 'alt' || $fin ? (($ha <=> $hb) ?: ($gi($a['grp']) <=> $gi($b['grp']))) : (($gi($a['grp']) <=> $gi($b['grp'])) ?: ($ha <=> $hb));
            return $r ?: ($a['di'] <=> $b['di']);
        });
        $items = self::merge($items, $c['manual']);
        // časy
        $t = $c['start'] !== '' ? self::hm($c['start']) : null;
        $pf = $c['pause_from'] !== '' ? self::hm($c['pause_from']) : null; $pt = $c['pause_to'] !== '' ? self::hm($c['pause_to']) : null;
        $phSeen = []; $delayed = false; $liveSet = false;
        foreach ($items as $i => &$it) {
            [$dur, $laps] = self::duration($c, $it['grp'], $it['type'], $it['heat']);
            $it['dur'] = $dur; $it['laps'] = $laps; $it['kind'] = self::kind($it['type'], $it['heat']);
            $ph = self::phase($it['type'], $it['round']);
            $it['phase'] = $ph; $it['live'] = false; $it['pause'] = false;
            if (!$liveSet && !$it['done']) { $it['live'] = true; $liveSet = true; }
            if ($t !== null) {
                if (!isset($phSeen[$ph]) && isset($c['roundStart'][$ph])) $t = max($t, self::hm($c['roundStart'][$ph]));
                if (!$delayed && !$it['started']) { $t += $c['delay']; $delayed = true; }
                if ($pf !== null) {
                    if ($t >= $pf && $t < $pt) { $t = $pt; $it['pause'] = true; }
                    elseif ($t < $pf && $dur > 0 && $t + $dur > $pf) { $t = $pt; $it['pause'] = true; }
                }
                $it['t0'] = $t; $it['t1'] = $t + $dur; $t += $dur;
            } else { $it['t0'] = null; $it['t1'] = null; }
            $phSeen[$ph] = true;
            $it['seq'] = $i + 1;
        }
        unset($it);
        // kontroly (jako 0.21): kola v kategorii za sebou; odpočinek od předchozího kola kategorie (vždy, upozornění pod nastavenou pauzu)
        $warn = [];
        foreach ($items as $i => &$it) {
            $it['warn'] = ''; $it['bad'] = false; $it['rest'] = null;
            $rk = self::rank($it['type'], $it['round']);
            for ($k = $i + 1, $n = count($items); $k < $n; $k++) {
                $o = $items[$k];
                if ($o['code'] === $it['code'] && $o['grp'] === $it['grp'] && self::rank($o['type'], $o['round']) < $rk) { $it['bad'] = true; $it['warn'] = I18n::t('sch.before', ['x' => $o['name']]); break; }
            }
            if ($it['bad'] || $it['t0'] === null) continue;
            for ($j = $i - 1; $j >= 0; $j--) {
                $o = $items[$j];
                if ($o['code'] !== $it['code'] || $o['grp'] !== $it['grp'] || self::rank($o['type'], $o['round']) >= $rk || $o['t1'] === null) continue;
                $it['rest'] = $it['t0'] - $o['t1'];
                if ($c['rest'] && $it['rest'] < $c['rest']) $it['warn'] = I18n::t('sch.rest', ['m' => $it['rest'], 'x' => $o['name'], 'r' => $c['rest']]);
                break;
            }
        }
        unset($it);
        // souhrn po kolech (0.21 restWarn): mezi poslední jízdou jednoho kola kategorie a první jízdou dalšího méně než nastavená pauza
        if ($c['rest']) {
            $by = [];
            foreach ($items as $it) {
                if ($it['t0'] === null) continue;
                $g = &$by[$it['code'] . '|' . $it['grp']][self::rank($it['type'], $it['round'])];
                $g ??= ['ph' => $it['phase'], 'type' => $it['type'], 'round' => $it['round'], 'name' => $it['grp_name'] . (str_starts_with($it['code'], 'P') ? ' · ' . $it['code'] : ''), 'first' => $it['t0'], 'last' => $it['t0'], 'lastEnd' => $it['t1']];
                $g['first'] = min($g['first'], $it['t0']);
                if ($it['t0'] >= $g['last']) { $g['last'] = $it['t0']; $g['lastEnd'] = $it['t1']; }
                unset($g);
            }
            foreach ($by as $ph) {
                ksort($ph);
                $prev = null;
                foreach ($ph as $p) {
                    if ($prev !== null && ($gap = $p['first'] - $prev['lastEnd']) < $c['rest'])
                        $warn[] = I18n::t('sch.rest_sum', ['g' => $p['name'], 'a' => self::roundLabel($prev['type'], $prev['round']), 'at' => self::clock($prev['last']),
                            'b' => self::roundLabel($p['type'], $p['round']), 'bt' => self::clock($p['first']), 'm' => $gap, 'r' => $c['rest']]);
                    $prev = $p;
                }
            }
        }
        // 0.21.0: týž závodník ve dvou kategoriích harmonogramu (např. Sprint i Prone Sprint) – jeho jízdy příliš blízko (méně než pauza, nejméně 10 min)
        $occ = [];
        foreach ($items as $i => $it) if ($it['t0'] !== null) foreach ($it['ids'] as $id) $occ[$id][] = $i;
        $occ = array_filter($occ, fn($l) => count(array_unique(array_map(fn($i) => $items[$i]['code'] . '|' . $items[$i]['grp'], $l))) > 1);
        if ($occ) {
            $gapMin = max(10, $c['rest']);
            $names = [];
            $ids = array_keys($occ);
            foreach (Db::all('SELECT e.id, p.first_name, p.last_name FROM entries e JOIN persons p ON p.id = e.person_id WHERE e.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $x)
                $names[$x['id']] = trim($x['last_name'] . ' ' . $x['first_name']);
            $lab = fn(array $x) => $x['grp_name'] . (str_starts_with($x['code'], 'P') ? ' · ' . $x['code'] : '') . ' ' . $x['name'];
            foreach ($occ as $id => $list) {
                usort($list, fn($a, $b) => $items[$a]['t0'] <=> $items[$b]['t0']);
                for ($k = 1, $n = count($list); $k < $n; $k++) {
                    $a = $items[$list[$k - 1]]; $ib = $list[$k]; $b = $items[$ib];
                    if ($a['code'] === $b['code'] && $a['grp'] === $b['grp']) continue;
                    $gap = $b['t0'] - $a['t1'];
                    if ($gap >= $gapMin) continue;
                    $nm = $names[$id] ?? '?';
                    if ($items[$ib]['warn'] === '') $items[$ib]['warn'] = $gap < 0 ? I18n::t('sch.twice_same', ['n' => $nm, 'x' => $lab($a)]) : I18n::t('sch.twice', ['n' => $nm, 'x' => $lab($a), 'm' => $gap]);
                    $warn[] = I18n::t('sch.twice_sum', ['n' => $nm, 'a' => $lab($a), 'at' => self::clock($a['t0']), 'b' => $lab($b), 'bt' => self::clock($b['t0']),
                        'how' => $gap < 0 ? I18n::t('sch.overlap') : I18n::t('sch.only', ['m' => $gap]), 'r' => $gapMin]);
                }
            }
        }
        $end = null;
        foreach ($items as $it) if ($it['t1'] !== null && ($end === null || $it['t1'] > $end)) $end = $it['t1'];
        if ($c['end'] !== '' && $end !== null && $end > self::hm($c['end'])) $warn[] = I18n::t('sch.late', ['e' => self::clock($end), 'w' => $c['end']]);
        foreach ($items as $it) if ($it['bad']) $warn[] = $it['grp_name'] . ' · ' . $it['name'] . ': ' . $it['warn'];
        $out = array_map(fn($it) => ['uid' => $it['uid'], 'code' => $it['code'], 'grp' => $it['grp'], 'grp_name' => $it['grp_name'], 'round' => $it['round'], 'heat' => $it['heat'],
            'type' => $it['type'], 'name' => $it['name'], 'planned' => $it['planned'], 'start_id' => $it['start_id'], 'n' => $it['n'], 'started' => $it['started'], 'done' => $it['done'],
            'live' => $it['live'], 'seq' => $it['seq'], 'time' => $it['t0'] === null ? '' : self::clock($it['t0']), 'end' => $it['t1'] === null ? '' : self::clock($it['t1']),
            'dur' => $it['dur'], 'laps' => $it['laps'], 'kind' => $it['kind'], 'phase' => $it['phase'], 'pause' => $it['pause'], 'warn' => $it['warn'], 'bad' => $it['bad'], 'rest' => $it['rest']], $items);
        return ['items' => $out, 'warn' => $warn, 'end' => $end === null ? null : self::clock($end), 'cfg' => $c, 'groups' => array_map(fn($k) => $groups[$k], $order)];
    }

    /** Ruční pořadí: jízdy z něj v jeho pořadí, chybějící se zařadí za svého předchůdce v automatickém pořadí. */
    private static function merge(array $auto, array $manual): array
    {
        if (!$manual) return $auto;
        $byUid = array_column($auto, null, 'uid');
        $list = array_values(array_unique(array_filter($manual, fn($u) => isset($byUid[$u]))));
        if (!$list) return $auto;
        $in = array_flip($list);
        $prev = null;
        foreach ($auto as $it) {
            $u = $it['uid'];
            if (!isset($in[$u])) {
                $pos = $prev === null ? 0 : array_search($prev, $list, true) + 1;
                array_splice($list, $pos, 0, [$u]);
                $in[$u] = true;
            }
            $prev = $u;
        }
        return array_map(fn($u) => $byUid[$u], $list);
    }

    /** Projekce všech disciplín s rozjížďkami závodu: kód => [ev, project]. */
    public static function projects(array $race, ?array $settings = null): array
    {
        $out = [];
        foreach (Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind = 'heats' ORDER BY sort", [$race['id']]) as $ev) $out[$ev['code']] = [$ev, Heats::project($race, $ev, $settings)];
        return $out;
    }

    /** Harmonogramy všech základů závodu (S, T), které se konají. */
    public static function forRace(array $race, ?array $P = null): array
    {
        $settings = json_decode((string)$race['settings'], true) ?: [];
        $P ??= self::projects($race, $settings);
        $out = [];
        foreach (array_keys(self::BASES) as $b) {
            $sub = array_intersect_key($P, array_flip(self::BASES[$b]));
            if ($sub) $out[$b] = self::build($settings, $b, $sub);
        }
        return $out;
    }

    // ---------- ukládání ----------

    private static function raw(string $raceId): array
    {
        return json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$raceId]), true) ?: [];
    }

    private static function put(string $raceId, string $base, array $cur): void
    {
        $raw = self::raw($raceId);
        $raw['schedule'] = (array)($raw['schedule'] ?? []);
        $raw['schedule'][$base] = $cur;
        Db::update('races', ['settings' => json_encode($raw, JSON_UNESCAPED_UNICODE)], 'id = ?', [$raceId]);
    }

    private static function stored(string $raceId, string $base): array
    {
        return (array)(((array)(self::raw($raceId)['schedule'] ?? []))[$base] ?? []);
    }

    /** Uložení parametrů (jen předané klíče). */
    public static function save(array $race, string $base, array $in): void
    {
        $cur = self::stored($race['id'], $base);
        $bad = fn(string $k, string $key) => new ApiError('VALIDATION', I18n::t($key), [$k => I18n::t($key)]);
        foreach (['start', 'pause_from', 'pause_to', 'end'] as $k) if (array_key_exists($k, $in)) {
            $v = trim((string)$in[$k]);
            if ($v !== '' && (!preg_match(self::HM, $v) || self::hm($v) >= 1440)) throw $bad($k, 'sch.bad_time');
            $cur[$k] = $v;
        }
        if (($cur['pause_from'] ?? '') !== '' xor ($cur['pause_to'] ?? '') !== '') throw $bad('pause_to', 'sch.pause_both');
        if (($cur['pause_from'] ?? '') !== '' && self::hm($cur['pause_to']) <= self::hm($cur['pause_from'])) throw $bad('pause_to', 'sch.pause_order');
        foreach (['step' => 120, 'change' => 60, 'rest' => 240] as $k => $max) if (array_key_exists($k, $in)) $cur[$k] = max(0, min($max, (int)$in[$k]));
        if (array_key_exists('mode', $in)) $cur['mode'] = $in['mode'] === 'alt' ? 'alt' : 'group';
        if (array_key_exists('order', $in)) $cur['order'] = array_values(array_filter((array)$in['order'], 'is_string'));
        if (array_key_exists('roundStart', $in)) {
            $rs = [];
            foreach ((array)$in['roundStart'] as $k => $v) {
                $v = trim((string)$v);
                if ($v === '') continue;
                if (!preg_match('/^(R\d+|SF|F)$/', (string)$k) || !preg_match(self::HM, $v)) throw $bad('roundStart', 'sch.bad_time');
                $rs[$k] = $v;
            }
            $cur['roundStart'] = $rs;
        }
        if (array_key_exists('laps', $in)) {
            $laps = [];
            foreach ((array)$in['laps'] as $g => $row) if ($r = self::lapRow((array)$row, false)) $laps[(string)$g] = $r;
            $cur['laps'] = $laps;
        }
        self::put($race['id'], $base, $cur);
    }

    /** Ruční pořadí a zpoždění: op = move (uid, dir), place (uid, before), auto, delay (minutes / reset). */
    public static function order(array $race, string $base, array $a): string
    {
        $cur = self::stored($race['id'], $base);
        $op = (string)($a['op'] ?? '');
        if ($op === 'auto') { $cur['manual'] = []; self::put($race['id'], $base, $cur); return I18n::t('sch.auto'); }
        if ($op === 'delay') {
            $d = !empty($a['reset']) ? 0 : max(0, min(240, (int)($cur['delay'] ?? 0) + (int)($a['minutes'] ?? 0)));
            $cur['delay'] = $d;
            self::put($race['id'], $base, $cur);
            return $d ? I18n::t('sch.delayed', ['m' => $d]) : I18n::t('sch.no_delay');
        }
        $b = self::forRace($race)[$base] ?? throw new ApiError('NOT_FOUND');
        $list = $b['items'];
        $uids = array_column($list, 'uid');
        $i = array_search((string)($a['uid'] ?? ''), $uids, true);
        if ($i === false) throw ApiError::of('VALIDATION', 'sch.gone');
        $x = $list[$i];
        if ($x['started']) throw ApiError::of('VALIDATION', 'sch.started');
        if ($op === 'move') {
            $j = $i + ((int)($a['dir'] ?? 0) < 0 ? -1 : 1);
            if ($j < 0 || $j >= count($list)) throw ApiError::of('VALIDATION', 'sch.edge');
            if ($list[$j]['started']) throw ApiError::of('VALIDATION', 'sch.started');
            $y = $list[$j];
            if ($x['code'] === $y['code'] && $x['grp'] === $y['grp'] && self::rank($x['type'], $x['round']) !== self::rank($y['type'], $y['round']))
                throw new ApiError('VALIDATION', I18n::t('sch.rounds', ['g' => $x['grp_name']]));
            [$uids[$i], $uids[$j]] = [$uids[$j], $uids[$i]];
        } elseif ($op === 'place') {
            $before = (string)($a['before'] ?? '');
            $rest = $list; array_splice($rest, $i, 1);
            $ru = array_column($rest, 'uid');
            $p = $before === '' ? count($rest) : array_search($before, $ru, true);
            if ($p === false) throw ApiError::of('VALIDATION', 'sch.gone');
            $last = -1;
            foreach ($rest as $k => $it) if ($it['started']) $last = $k;
            if ($p <= $last) throw ApiError::of('VALIDATION', 'sch.started');
            $rk = self::rank($x['type'], $x['round']);
            foreach ($rest as $k => $it) {
                if ($it['code'] !== $x['code'] || $it['grp'] !== $x['grp']) continue;
                $r = self::rank($it['type'], $it['round']);
                if (($k < $p && $r > $rk) || ($k >= $p && $r < $rk)) throw new ApiError('VALIDATION', I18n::t('sch.rounds', ['g' => $x['grp_name']]));
            }
            array_splice($rest, $p, 0, [$x]);
            $uids = array_column($rest, 'uid');
        } else throw ApiError::of('VALIDATION', 'timing.bad_data');
        $cur['manual'] = $uids;
        self::put($race['id'], $base, $cur);
        return '';
    }

    /** Přenasazená skupina se vrátí do automatického pořadí (ruční pořadí ostatních zůstane). */
    public static function dropManual(string $raceId, string $code, ?string $grp): void
    {
        $base = self::baseOf($code);
        $cur = self::stored($raceId, $base);
        $man = (array)($cur['manual'] ?? []);
        if (!$man) return;
        $keep = array_values(array_filter($man, function ($u) use ($code, $grp) {
            $p = explode('|', (string)$u);
            return ($p[0] ?? '') !== $code || ($grp !== null && ($p[1] ?? '') !== $grp);
        }));
        if ($keep === $man) return;
        $cur['manual'] = $keep;
        self::put($raceId, $base, $cur);
    }
}
