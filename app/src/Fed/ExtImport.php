<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Api\ApiError;
use Sup\Core\Db;
use Sup\Core\Ulid;
use Sup\Domain\Clubs;
use Sup\Domain\Persons;

/**
 * Výsledky závodů mimo aplikaci (převzato z 0.21): rozpozná české i anglické názvy sloupců, kategorii a pohlaví v jednom sloupci
 * („Open muži“, „Ž Sport“, „Men Open“), jména „Novák, Petr“ i „Příjmení a jméno“. Bez sloupce disciplíny se zvolí pro celý soubor,
 * bez kategorie = Open. Chybí-li pořadí v kategorii, dopočítá se z celkového pořadí nebo z času (shodný čas = shodné místo).
 * DNF / DNS / DSQ ve sloupci pořadí, čas nebo stav. Každý řádek se napojí na osobu v evidenci (členské číslo, jméno + rok), jinak vznikne nová.
 */
final class ExtImport
{
    private const ST_ALIAS = ['DQ' => 'DSQ', 'DISQ' => 'DSQ', 'DSQ' => 'DSQ', 'DNF' => 'DNF', 'DNS' => 'DNS', 'NS' => 'DNS', 'NF' => 'DNF',
        'NEDOJEL' => 'DNF', 'NEDOJELA' => 'DNF', 'NESTARTOVAL' => 'DNS', 'NESTARTOVALA' => 'DNS', 'DISK' => 'DSQ'];
    private const COLS = [
        'overall' => '/^(celkove poradi|celkove misto|absolutni poradi|absolutne|celkove|overall|overall place|overall rank|abs|absolute)$/',
        'disc' => '/^(disciplina|discipline|disc|discipl)/',
        'gen' => '/^(pohlavi|pohl|gender|sex|m z|muz zena)$/',
        'cat' => '/^(kategorie|kat|category|cat|class|trida|skupina|group)$/',
        'place' => '/^(poradi v kategorii|poradi|misto|umisteni|place|rank|pos|position|pozice|cat place|category place)$/',
        'time' => '/^(cas|vysledny cas|cilovy cas|vysledek|time|result|final time|net time|finish time)$/',
        'name' => '/^(jmeno a prijmeni|prijmeni a jmeno|cele jmeno|zavodnik|zavodnice|name|full name|athlete|rider|paddler|competitor)$/',
        'last' => '/^(prijmeni|last name|lastname|surname|family name|last)$/',
        'first' => '/^(jmeno|krestni jmeno|first name|firstname|first|given name)$/',
        'year' => '/^(rok narozeni|rok nar|rok|narozen|narozeni|rocnik|yob|year of birth|birth year|year|born|datum narozeni)$/',
        'club' => '/^(klub|oddil|club|team|tym)$/',
        'mem' => '/(clensk|member|cislo cfsas|licen)/',
        'st' => '/^(stav|status|state|pozn|poznamka|note)$/',
        'nat' => '/^(statni prislusnost|prislusnost|narodnost|stat|zeme|nat|nationality|country|nation)$/',
    ];
    public const TEMPLATE_HEAD = ['Disciplína', 'Kategorie', 'Pohlaví', 'Pořadí', 'Jméno', 'Příjmení', 'Rok narození', 'Klub', 'Členské číslo', 'Stát', 'Čas'];

    public static function status(mixed $v): string
    {
        $k = preg_replace('/\s+/', '', strtoupper(Parse::norm($v)));
        return self::ST_ALIAS[$k] ?? '';
    }

    /** Čas „1:02:03.4“ / „62:03,4“ / „45.2“ / excelový zlomek dne → sekundy (null = není čas). */
    public static function time(mixed $v): ?float
    {
        $t = str_replace(',', '.', trim((string)$v));
        if ($t === '') return null;
        if (preg_match('/^0?\.\d+$/', $t) && (float)$t < 1) return round((float)$t * 86400, 1);
        if (!preg_match('/^\d{1,3}(:\d{1,2}){0,2}(\.\d+)?$/', $t)) return null;
        $s = 0.0;
        foreach (explode(':', $t) as $x) $s = $s * 60 + (float)$x;
        return $s;
    }

    /** Kategorie a pohlaví z textu „Open muži“, „Ž Sport“, „Men Open“, „Děti – dívky“… */
    public static function catGen(mixed $v): array
    {
        $cat = ''; $gen = '';
        foreach (explode(' ', Parse::norm($v)) as $w) {
            if ($w === '') continue;
            if ($cat === '') {
                if ($w === 'open') $cat = 'Open';
                elseif ($w === 'sport') $cat = 'Sport';
                elseif (preg_match('/^(deti|dite|kids|children|youth|chlapci|divky)$/', $w)) $cat = 'Děti';
                elseif (preg_match('/^(para|parasup)$/', $w)) $cat = 'ParaSup';
            }
            if ($gen === '') $gen = Parse::gender($w) ?: (preg_match('/^(h|d)$/', $w) ? ($w === 'h' ? 'M' : 'F') : '');
        }
        return ['cat' => $cat, 'gen' => $gen];
    }

    /**
     * Rozbor tabulky výsledků. $disc = disciplína pro celý soubor, když chybí sloupec.
     * @return array{rows: list<array>, info: list<string>, cols: list<string>}
     */
    public static function parse(array $table, string $disc = ''): array
    {
        $optDisc = isset(Source::DISCS[$disc]) ? $disc : '';
        $hi = null; $C = [];
        foreach (array_slice($table, 0, 10, true) as $i => $row) {
            $C = self::columns($row);
            if (($C['last'] ?? -1) >= 0 || ($C['name'] ?? -1) >= 0) { $hi = $i; break; }
        }
        if ($hi === null) throw new ApiError('VALIDATION', 'Nenašel jsem řádek se záhlavím – potřebné sloupce: Jméno a Příjmení (nebo Jméno a příjmení), Pořadí nebo Čas, Kategorie nebo Pohlaví.');
        $head = $table[$hi];
        $lastFirst = isset($C['name']) && preg_match('/^(prijmeni a jmeno|last first|surname first)/', Parse::norm($head[$C['name']]));
        $missing = [];
        if (!isset($C['disc']) && $optDisc === '') $missing[] = 'Disciplína (nebo ji vyberte pro celý soubor)';
        if (!isset($C['gen']) && !isset($C['cat'])) $missing[] = 'Pohlaví nebo Kategorie';
        if (!isset($C['place']) && !isset($C['overall']) && !isset($C['time'])) $missing[] = 'Pořadí, Celkové pořadí nebo Čas';
        if ($missing) throw new ApiError('VALIDATION', 'V záhlaví chybí sloupce: ' . implode(', ', $missing) . '. Nalezené sloupce: ' . implode(' | ', array_filter($head, fn($h) => $h !== '')) . '.');
        $info = [];
        if (!isset($C['cat'])) $info[] = 'Sloupec Kategorie chybí – všichni se počítají jako Open.';
        if (!isset($C['disc'])) $info[] = 'Disciplína pro celý soubor: ' . Source::DISCS[$optDisc] . '.';
        if (isset($C['name']) && !$lastFirst && !isset($C['last'])) {
            $va = 0; $vb = 0;
            foreach (array_slice($table, $hi + 1) as $v) {
                $nm = trim((string)preg_replace('/\s+/', ' ', (string)($v[$C['name']] ?? '')));
                if ($nm === '' || str_contains($nm, ',')) continue;
                $p = explode(' ', $nm);
                if (count($p) !== 2) continue;
                if (Parse::looksSwapped($p[0], $p[1])) $vb++;
                elseif (Parse::looksSwapped($p[1], $p[0])) $va++;
            }
            if ($vb >= 2 && $vb > 2 * $va) {
                $lastFirst = true;
                $info[] = 'Sloupec „' . $head[$C['name']] . '“ má podle jmen pořadí Příjmení Jméno – tak se načetl.';
            }
        }
        $rows = [];
        foreach (array_slice($table, $hi + 1, null, true) as $i => $v) {
            if (!array_filter($v, fn($c) => trim((string)$c) !== '')) continue;
            $g = fn(string $k) => isset($C[$k]) ? trim((string)($v[$C[$k]] ?? '')) : '';
            $r = ['line' => $i + 1, 'err' => ''];
            $r['disc'] = isset($C['disc']) && $g('disc') !== '' ? Parse::disc($g('disc')) : $optDisc;
            $cg = self::catGen($g('cat'));
            $r['cat'] = !isset($C['cat']) ? 'Open' : (Parse::category($g('cat')) ?: $cg['cat']);
            $r['gen'] = Parse::gender($g('gen')) ?: self::catGen($g('gen'))['gen'] ?: $cg['gen'];
            $first = $g('first'); $last = $g('last');
            if (isset($C['name']) && $last === '') {
                $nm = trim((string)preg_replace('/\s+/', ' ', $g('name')));
                $p = explode(' ', $nm);
                if (str_contains($nm, ',')) { $q = explode(',', $nm, 2); $last = trim($q[0]); $first = trim($q[1]); }
                elseif ($lastFirst) { $last = $p[0] ?? ''; $first = implode(' ', array_slice($p, 1)); }
                else { $last = (string)array_pop($p); $first = implode(' ', $p); }
            }
            $r['first'] = $first; $r['last'] = $last; $r['name'] = trim($first . ' ' . $last);
            preg_match('/\d{4}/', Parse::year($g('year')), $y);
            $r['year'] = $y[0] ?? '';
            $club = $g('club');
            $cid = $club !== '' ? Clubs::find($club) : null;
            $r['club'] = $cid ? (string)Db::val('SELECT name FROM clubs WHERE id = ?', [$cid]) : $club;
            $r['mem'] = (string)preg_replace('/\D/', '', $g('mem'));
            $r['nat'] = $g('nat') !== '' ? Parse::nat($g('nat')) : '';
            if ($r['nat'] === '-') $r['nat'] = '';
            $r['status'] = self::status($g('st')) ?: self::status($g('place')) ?: self::status($g('time')) ?: self::status($g('overall'));
            $pl = (int)$g('place');
            $r['place'] = $r['status'] !== '' ? null : ($pl >= 1 ? $pl : null);
            $ov = (int)$g('overall');
            $r['overall'] = $ov >= 1 ? $ov : null;
            $r['secs'] = self::time($g('time'));
            $r['time'] = $r['secs'] === null ? '' : self::fmt($r['secs']);
            if ($r['disc'] === '') $r['err'] = isset($C['disc']) && $g('disc') !== '' ? 'neznámá disciplína „' . $g('disc') . '“' : 'chybí disciplína';
            elseif ($r['cat'] === '') $r['err'] = 'neznámá kategorie „' . $g('cat') . '“';
            elseif ($r['gen'] === '') $r['err'] = 'chybí pohlaví' . ($g('gen') . $g('cat') !== '' ? ' („' . ($g('gen') ?: $g('cat')) . '“)' : '');
            elseif ($r['last'] === '') $r['err'] = 'chybí jméno';
            $rows[] = $r;
        }
        $groups = [];
        foreach ($rows as $k => $r) if ($r['err'] === '') $groups[$r['disc'] . '|' . $r['cat'] . '|' . $r['gen']][] = $k;
        $computed = '';
        foreach ($groups as $keys) {
            $L = array_values(array_filter($keys, fn($k) => $rows[$k]['status'] === ''));
            if (!array_filter($L, fn($k) => $rows[$k]['place'] === null)) continue;
            $by = !array_filter($L, fn($k) => $rows[$k]['overall'] === null) ? 'overall' : (!array_filter($L, fn($k) => $rows[$k]['secs'] === null) ? 'secs' : '');
            if ($by === '') { foreach ($L as $k) if ($rows[$k]['place'] === null) $rows[$k]['err'] = 'chybí pořadí (ani celkové pořadí či čas)'; continue; }
            usort($L, fn($a, $b) => $rows[$a][$by] <=> $rows[$b][$by]);
            foreach ($L as $i => $k) $rows[$k]['place'] = $i > 0 && $rows[$L[$i - 1]][$by] === $rows[$k][$by] ? $rows[$L[$i - 1]]['place'] : $i + 1;
            $computed = $by;
        }
        if ($computed) $info[] = 'Pořadí v kategoriích dopočteno z ' . ($computed === 'overall' ? 'celkového pořadí' : 'času') . '.';
        if (!$rows) throw new ApiError('VALIDATION', 'Pod záhlavím nejsou žádné řádky s výsledky.');
        return ['rows' => $rows, 'info' => $info, 'cols' => array_keys($C)];
    }

    private static function columns(array $row): array
    {
        $head = array_map(fn($h) => Parse::norm($h), $row);
        $used = []; $C = [];
        foreach (self::COLS as $k => $re) {
            foreach ($head as $i => $h) {
                if ($h === '' || isset($used[$i]) || !preg_match($re, $h)) continue;
                $C[$k] = $i; $used[$i] = true;
                break;
            }
        }
        if (isset($C['first']) && !isset($C['last']) && !isset($C['name'])) { $C['name'] = $C['first']; unset($C['first']); }
        return $C;
    }

    public static function fmt(float $s): string
    {
        $h = (int)floor($s / 3600); $m = (int)floor(fmod($s, 3600) / 60); $sec = $s - $h * 3600 - $m * 60;
        $ss = fmod($sec, 1) > 0.001 ? sprintf('%04.1f', $sec) : sprintf('%02d', (int)round($sec));
        return ($h ? $h . ':' . sprintf('%02d', $m) : (string)$m) . ':' . $ss;
    }

    /**
     * Napojení na osoby v evidenci. picks: {řádek: person_id | 'new'} – ruční výběr z náhledu.
     * reg: {st: reg (člen podle čísla) | known (stejné jméno a rok) | similar (kandidáti) | new, pid?, cands?}
     */
    public static function match(array &$rows, array $picks = [], ?string $raceId = null): void
    {
        $all = People::all();
        // stejný řádek už jednou nahraný do tohoto závodu → stejná osoba (opakovaný import opraveného souboru)
        $prev = [];
        if ($raceId) foreach (Db::all('SELECT first_name, last_name, birth_year, person_id FROM ext_results WHERE race_id = ? AND person_id IS NOT NULL', [$raceId]) as $x)
            $prev[Parse::norm($x['first_name'] . ' ' . $x['last_name']) . '|' . $x['birth_year']] = $x['person_id'];
        $byM = []; $byN = [];
        foreach ($all as $id => $p) {
            $m = (string)preg_replace('/\D/', '', $p['member']);
            if ($m !== '') $byM[$m] = $id;
            $byN[Parse::norm($p['name'])][] = $id;
        }
        $sur = function (string $n): string { $p = explode(' ', Parse::norm($n)); return end($p) . '|' . substr($p[0] ?? '', 0, 1); };
        $bySur = [];
        foreach ($all as $id => $p) $bySur[$sur($p['name'])][] = $id;
        $cand = fn(string $id, string $why = '') => ['pid' => $id, 'name' => $all[$id]['name'], 'year' => $all[$id]['year'], 'club' => $all[$id]['club'], 'm' => $all[$id]['member'], 'why' => $why];
        foreach ($rows as &$r) {
            if ($r['err'] !== '') continue;
            $pk = $picks[$r['line']] ?? $picks[(string)$r['line']] ?? null;
            if ($pk === 'new') { $r['reg'] = ['st' => 'new', 'picked' => true]; continue; }
            if (is_string($pk) && isset($all[$pk])) { $r['reg'] = ['st' => 'known', 'pid' => $pk, 'picked' => true] + $cand($pk); continue; }
            if ($r['mem'] !== '' && isset($byM[$r['mem']])) { $r['reg'] = ['st' => 'reg'] + $cand($byM[$r['mem']]); continue; }
            $pk2 = $prev[Parse::norm($r['name']) . '|' . $r['year']] ?? null;
            if ($pk2 && isset($all[$pk2])) { $r['reg'] = ['st' => $all[$pk2]['member'] !== '' ? 'reg' : 'known'] + $cand($pk2); continue; }
            $k = Parse::norm($r['name']);
            $ex = $byN[$k] ?? [];
            $same = array_values(array_filter($ex, fn($id) => $r['year'] === '' || $all[$id]['year'] === null || (string)$all[$id]['year'] === $r['year']));
            if (count($same) === 1) { $r['reg'] = ['st' => $all[$same[0]]['member'] !== '' ? 'reg' : 'known'] + $cand($same[0]); continue; }
            $cs = count($same) > 1 ? array_map($cand, $same) : array_map($cand, $ex);
            if (!$cs) {
                $sw = Parse::norm($r['last'] . ' ' . $r['first']);
                foreach ($byN[$sw] ?? [] as $id) if ($r['year'] === '' || $all[$id]['year'] === null || (string)$all[$id]['year'] === $r['year']) $cs[] = $cand($id, 'prohozené jméno');
            }
            if (!$cs) foreach ($bySur[$sur($r['name'])] ?? [] as $id) $cs[] = $cand($id);
            $r['reg'] = $cs ? ['st' => 'similar', 'cands' => array_slice($cs, 0, 4)] : ['st' => 'new'];
        }
        unset($r);
    }

    /** Body v každém seriálu závodu (náhled; skutečně počítá přepočet seriálu se stejnými pravidly). */
    public static function previewPts(array &$rows, array $race): void
    {
        $cups = Series::ofRace($race['id']);
        foreach ($cups as &$c) $c['rules'] = Series::rules(Series::find($c['id']));
        unset($c);
        $by = [];
        foreach ($rows as $k => $r) if ($r['err'] === '') $by[$r['disc'] . '|' . Source::group($r['cat'], $r['gen'])][] = $k;
        foreach ($by as $key => $keys) {
            $g = explode('|', $key, 2)[1];
            $starters = count(array_filter($keys, fn($k) => $rows[$k]['status'] !== 'DNS'));
            foreach ($keys as $k) {
                $r = &$rows[$k];
                $r['group'] = $g;
                $all = [];
                foreach ($cups as $c) {
                    if (Series::cls($g) === '' || ($r['cat'] === 'ParaSup') !== $c['rules']['para']) $all[] = ['s' => $c['short'], 'v' => 0, 'note' => 'mimo seriál'];
                    elseif ($starters < $c['rules']['min']) $all[] = ['s' => $c['short'], 'v' => 0, 'note' => 'málo závodníků (' . $starters . ')'];
                    else $all[] = ['s' => $c['short'], 'v' => $r['place'] ? PointSystems::pts(PointSystems::ofSeries($c['id']), (int)$r['place'], in_array($r['cat'], ['Sport', 'ParaSup'], true) ? $c['sport'] : $c['pts']) : 0, 'note' => ''];
                }
                $r['pts_all'] = $all;
                unset($r);
            }
        }
    }

    /** Řádek náhledu pro prohlížeč. */
    public static function view(array $r): array
    {
        return ['line' => $r['line'], 'err' => $r['err'], 'disc' => $r['disc'], 'group' => $r['group'] ?? ($r['cat'] !== '' && $r['gen'] !== '' ? Source::group($r['cat'], $r['gen']) : ''),
            'place' => $r['place'], 'status' => $r['status'], 'time' => $r['time'], 'name' => $r['name'], 'year' => $r['year'], 'club' => $r['club'], 'mem' => $r['mem'], 'nat' => $r['nat'],
            'reg' => $r['reg'] ?? null, 'pts' => $r['pts_all'] ?? []];
    }

    /** Uloží výsledky (nahradí jen disciplíny obsažené v souboru), napojí osoby, zapíše evidenci a přepočítá seriály. */
    public static function save(array $race, array $rows, string $file, string $actor): array
    {
        $ok = array_values(array_filter($rows, fn($r) => $r['err'] === ''));
        $errs = array_values(array_filter($rows, fn($r) => $r['err'] !== ''));
        if (!$ok) throw new ApiError('VALIDATION', 'Žádný řádek nešel načíst (' . implode('; ', array_map(fn($r) => 'ř. ' . $r['line'] . ': ' . $r['err'], array_slice($errs, 0, 5))) . ').');
        $discs = [];
        foreach ($ok as $r) $discs[$r['disc']] = ($discs[$r['disc']] ?? 0) + 1;
        $rid = $race['id'];
        Db::exec('DELETE FROM ext_results WHERE race_id = ? AND disc IN (' . implode(',', array_fill(0, count($discs), '?')) . ')', array_merge([$rid], array_keys($discs)));
        $seq = (int)Db::val('SELECT COALESCE(MAX(seq), 0) FROM ext_results WHERE race_id = ?', [$rid]);
        $created = 0;
        foreach ($ok as $r) {
            $pid = $r['reg']['pid'] ?? null;
            if (!$pid) {
                $pid = Persons::match($r['first'], $r['last'], $r['year'] !== '' ? (int)$r['year'] : null);
                if (!$pid) {
                    $pid = Persons::save(null, ['first_name' => mb_substr($r['first'], 0, 80), 'last_name' => mb_substr($r['last'], 0, 80), 'gender' => $r['gen'],
                        'birth_year' => $r['year'] !== '' ? (int)$r['year'] : null, 'nation' => $r['nat'] ?: People::nat(), 'club' => $r['club'], 'member_no' => $r['mem']], 'ext');
                    $created++;
                }
            }
            Db::insert('ext_results', ['id' => Ulid::new(), 'race_id' => $rid, 'disc' => $r['disc'], 'cat' => $r['cat'], 'gender' => $r['gen'], 'place' => $r['place'], 'status' => $r['status'],
                'first_name' => mb_substr($r['first'], 0, 80), 'last_name' => mb_substr($r['last'], 0, 80), 'birth_year' => $r['year'] !== '' ? (int)$r['year'] : null,
                'club' => mb_substr($r['club'], 0, 190), 'member_no' => mb_substr($r['mem'], 0, 30), 'nat' => $r['nat'], 'time' => $r['time'], 'person_id' => $pid, 'pub' => 1, 'seq' => ++$seq]);
        }
        Db::insert('ext_imports', ['id' => Ulid::new(), 'race_id' => $rid, 'created_at' => time(), 'actor' => mb_substr($actor, 0, 255), 'action' => 'import',
            'file' => mb_substr($file ?: 'vloženo z Excelu', 0, 190), 'discs' => implode(', ', array_map(fn($d) => $d . ' ' . $discs[$d], array_keys($discs))), 'rows_n' => count($ok), 'skipped' => count($errs)]);
        Db::exec('UPDATE races SET updated_at = ? WHERE id = ?', [time(), $rid]);
        People::reset(); Source::reset();
        Series::recalcRace($rid);
        return ['count' => count($ok), 'skipped' => count($errs), 'persons' => $created, 'discs' => $discs, 'skipped_lines' => array_map(fn($r) => $r['line'], array_slice($errs, 0, 20))];
    }
}
