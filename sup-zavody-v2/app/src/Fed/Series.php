<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Api\ApiError;
use Sup\Core\Db;
use Sup\Domain\Clubs;

/**
 * Seriály (Český pohár a další) – převzato z 0.21.x (Fed\Cup) beze změny pravidel.
 *
 * Body za umístění v disciplíně a skupině podle bodovacího systému seriálu z bodů vítěze závodu. Jen konečné výsledky skupin,
 * boduje se od `min` startujících (DNS se nepočítá), DNF / DSQ / DNS = 0. ParaSup v běžném závodě boduje jako Sport (je ve skupině Sport);
 * samostatné skupiny ParaSup se nepočítají – kromě para seriálu (rules.para), který boduje jen ParaSup z para závodů a ze závodů mimo aplikaci.
 * Z jednoho závodu a disciplíny jen nejlepší výsledek. Pořadí: disciplíny (4 nejlepší) a celkově (8 nejlepších) zvlášť pro SUP a Prone;
 * třídy Muži, Ženy (Open + Sport), Chlapci, Dívky (Děti); prone jen Muži a Ženy; podkategorie celkového podle věku v roce seriálu.
 * Shoda: víc lepších výsledků, pak body z finále seriálu, jinak dělené místo.
 */
final class Series
{
    public const POOLS = ['SUP' => ['L', 'T', 'S'], 'Prone' => ['PL', 'PT', 'PS']];
    public const CLASSES = ['Muži', 'Ženy', 'Chlapci', 'Dívky'];
    /** Podkategorie celkového hodnocení: [název, třída, věk od, věk do] (věk = rok seriálu − rok narození). */
    public const SUBS = [['Junioři', 'Muži', 0, 18], ['Juniorky', 'Ženy', 0, 18], ['Master – muži', 'Muži', 40, 999], ['Master – ženy', 'Ženy', 40, 999],
        ['Senior – muži', 'Muži', 50, 999], ['Senior – ženy', 'Ženy', 50, 999], ['Veterán – muži', 'Muži', 60, 999], ['Veterán – ženy', 'Ženy', 60, 999],
        ['Mladí – chlapci', 'Chlapci', 0, 12], ['Mladí – dívky', 'Dívky', 0, 12]];
    /** Výchozí pravidla; open / sport = výchozí body vítěze nově zařazeného závodu. */
    public const RULES = ['disc' => 4, 'all' => 8, 'min' => 3, 'open' => 2000, 'sport' => 500];
    public const STATUSES = ['active', 'archive', 'hidden'];

    public static function rules(array $series): array
    {
        $r = is_array($series['rules'] ?? null) ? $series['rules'] : (json_decode((string)($series['rules'] ?? ''), true) ?: []);
        return ['disc' => max(1, (int)($r['disc'] ?? 0) ?: self::RULES['disc']), 'all' => max(1, (int)($r['all'] ?? 0) ?: self::RULES['all']),
            'min' => isset($r['min']) ? max(1, (int)$r['min']) : self::RULES['min'], 'para' => !empty($r['para']),
            'open' => max(1, (int)($r['open'] ?? 0) ?: self::RULES['open']), 'sport' => max(0, (int)($r['sport'] ?? self::RULES['sport'])),
            'fq' => FieldQuality::params($r)];
    }

    /** Třída ze skupiny („Open – Muži“ → Muži, „Děti – Dívky“ → Dívky). */
    public static function cls(string $group): string
    {
        $g = explode(' – ', $group)[1] ?? '';
        return in_array($g, self::CLASSES, true) ? $g : '';
    }

    public static function find(string $id): array
    {
        $s = Db::one('SELECT * FROM series WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
        $s['year'] = (int)$s['year'];
        return $s;
    }

    /** Zkratka seriálu z názvu: počáteční písmena slov (bez předložek, spojek a letopočtů), např. Český pohár → ČP. */
    public static function shortOf(string $name): string
    {
        $skip = ['a', 'i', 'v', 've', 'na', 'do', 'od', 'z', 'ze', 'se', 's', 'k', 'ke', 'u', 'o', 'pro', 'the', 'of', 'and'];
        $out = '';
        foreach (preg_split('/[\s\-–]+/u', trim($name)) ?: [] as $w) {
            if ($w === '' || preg_match('/^\d+$/', $w) || in_array(mb_strtolower($w), $skip, true)) continue;
            $out .= mb_strtoupper(mb_substr($w, 0, 1));
        }
        return mb_substr($out ?: mb_strtoupper(mb_substr($name, 0, 3)), 0, 12);
    }

    /** @return list<array> závody seriálu (podle data) s body vítěze v tomto seriálu */
    public static function races(string $sid): array
    {
        $out = Db::all('SELECT r.id, r.slug, r.name, r.date_from, r.date_to, r.place, r.status, r.external, r.hidden, r.settings, r.rev, r.updated_at, sr.final, sr.open, sr.sport, sr.value_mode
            FROM series_races sr JOIN races r ON r.id = sr.race_id WHERE sr.series_id = ? ORDER BY r.date_from, r.name', [$sid]);
        foreach ($out as &$r) foreach (['external', 'hidden', 'open', 'sport', 'final', 'rev'] as $k) $r[$k] = (int)$r[$k];
        return $out;
    }

    private const ORDER = 's.main DESC, s.year DESC, s.name, s.id';

    /** Zápis členství pro výstup (štítky, kalendář). */
    public static function label(array $m): array
    {
        $fq = ($m['value_mode'] ?? '') === 'field';
        $pts = (int)$m['open']; $sport = (int)$m['sport']; $est = false; $fqt = [];
        if ($fq) {
            $c = FieldQuality::display(['id' => $m['race_id'], 'date_from' => $m['date_from'] ?? null, 'external' => (int)($m['external'] ?? 0)], $m['id']);
            $pts = $c['open']; $sport = $c['sport']; $est = $c['est'];
            $fqt = array_map(fn($t, $x) => ['table' => $t, 'n' => $x['n'], 'v' => $x['v']], array_keys($c['tables']), $c['tables']);
        }
        return ['id' => $m['id'], 'slug' => $m['slug'], 'name' => $m['name'], 'year' => (int)$m['year'], 'short' => (string)$m['short'] ?: self::shortOf((string)$m['name']),
            'main' => (int)$m['main'] === 1, 'final' => (int)$m['final'] === 1, 'pts' => $pts, 'sport' => $sport, 'fq' => $fq, 'hidden' => $m['status'] === 'hidden',
            'fixed_open' => (int)$m['open'], 'fixed_sport' => (int)$m['sport'], 'est' => $est, 'fqt' => $fqt];
    }

    /** Seriály závodu (hlavní první); veřejně bez skrytých. */
    public static function ofRace(string $raceId, bool $public = false): array
    {
        $rows = Db::all('SELECT sr.race_id, s.id, s.slug, s.name, s.year, s.short, s.main, s.status, sr.final, sr.open, sr.sport, sr.value_mode, r.date_from, r.external
            FROM series_races sr JOIN series s ON s.id = sr.series_id JOIN races r ON r.id = sr.race_id WHERE sr.race_id = ?' . ($public ? " AND s.status <> 'hidden'" : '') . ' ORDER BY ' . self::ORDER, [$raceId]);
        return array_map([self::class, 'label'], $rows);
    }

    /** Seriály všech závodů najednou: závod => seznam (hlavní první). */
    public static function byRace(bool $public = false): array
    {
        $out = [];
        FieldQuality::enter();
        try {
            foreach (Db::all('SELECT sr.race_id, s.id, s.slug, s.name, s.year, s.short, s.main, s.status, sr.final, sr.open, sr.sport, sr.value_mode, r.date_from, r.external
                FROM series_races sr JOIN series s ON s.id = sr.series_id JOIN races r ON r.id = sr.race_id' . ($public ? " WHERE s.status <> 'hidden'" : '') . ' ORDER BY ' . self::ORDER) as $r)
                $out[$r['race_id']][] = self::label($r);
        } finally { FieldQuality::leave(); }
        return $out;
    }

    /** Para závod v para seriálu: upozornění, když závod v aplikaci není para závod ('' = bez konfliktu). */
    public static function paraConflict(array $race): string
    {
        if ((int)($race['external'] ?? 0) || Source::isParaRace($race)) return '';
        $ps = [];
        foreach (Db::all('SELECT s.name, s.year, s.rules FROM series_races sr JOIN series s ON s.id = sr.series_id WHERE sr.race_id = ? ORDER BY s.year, s.name', [$race['id']]) as $x)
            if (self::rules($x)['para']) $ps[] = $x['name'] . ' ' . $x['year'];
        return $ps ? 'Závod je v para seriálu ' . implode(', ', $ps) . ', ale v nastavení není para závod – do seriálu se nezapočítá.' : '';
    }

    public static function recalcRace(string $raceId): void
    {
        foreach (Db::all('SELECT series_id FROM series_races WHERE race_id = ?', [$raceId]) as $r) self::recalc($r['series_id']);
    }

    public static function freshRace(string $raceId): void
    {
        foreach (Db::all('SELECT series_id FROM series_races WHERE race_id = ?', [$raceId]) as $r) self::fresh($r['series_id']);
    }

    /** Přepočet seriálu: bodované výsledky všech zařazených závodů do series_results a stav závodů. */
    public static function recalc(string $sid): array
    {
        $series = self::find($sid);
        $rules = self::rules($series);
        $sys = PointSystems::ofSeries($sid);
        $rows = []; $sum = [];
        FieldQuality::enter();
        try {
            foreach (self::races($sid) as $race) {
                $st = [];
                try {
                    if ($rules['para'] && !$race['external'] && !Source::isParaRace($race)) { $sum[$race['id']] = ['_note' => 'není para závod']; continue; }
                    [$res, $st] = Source::results($race);
                    $fq = $race['value_mode'] === 'field' ? FieldQuality::calc($race, $sid) : null;
                    foreach ($res as $disc => $groups) foreach ($groups as $grp => $list) {
                        $cls = self::cls($grp); $cat = explode(' – ', $grp)[0];
                        if (Source::isProne((string)$disc)) $cls = ['Chlapci' => 'Muži', 'Dívky' => 'Ženy'][$cls] ?? $cls;
                        if ($cls === '' || ($cat === 'ParaSup') !== $rules['para'] || !isset(Source::DISCS[$disc])) continue;
                        $starters = count(array_filter($list, fn($x) => $x['status'] !== 'DNS'));
                        if ($starters < $rules['min']) { if (($st[$disc] ?? '') !== 'ok') $st[$disc] = 'málo závodníků'; continue; }
                        $st[$disc] = 'ok';
                        $value = $fq ? FieldQuality::groupValue($fq, $grp, $disc) : ($cat === 'Sport' || $cat === 'ParaSup' ? $race['sport'] : $race['open']);
                        foreach ($list as $x) {
                            $pts = $x['place'] > 0 ? PointSystems::pts($sys, $x['place'], $value) : 0;
                            if (!$pts) continue;
                            $rows[] = ['series_id' => $sid, 'race_id' => $race['id'], 'disc' => $disc, 'cls' => $cls, 'cat' => $cat, 'place' => $x['place'], 'pts' => $pts,
                                'person_id' => $x['pid'], 'pub' => $x['pub'] ? 1 : 0];
                        }
                    }
                } catch (\Throwable $e) {
                    $st['_err'] = $e->getMessage();
                }
                $sum[$race['id']] = $st;
            }
        } finally { FieldQuality::leave(); }
        $sig = self::sig($sid);
        Db::tx(function () use ($sid, $rows, $sum, $sig) {
            Db::exec('DELETE FROM series_results WHERE series_id = ?', [$sid]);
            foreach ($rows as $r) Db::insert('series_results', $r);
            Db::update('series', ['race_state' => json_encode($sum, JSON_UNESCAPED_UNICODE), 'recalc_at' => time(), 'sig' => $sig], 'id = ?', [$sid]);
        });
        return ['results' => count($rows), 'races' => $sum];
    }

    /** Otisk všeho, na čem body závisí (závody a jejich data, body vítěze, pravidla, systém, osoby). */
    public static function sig(string $sid): string
    {
        $s = Db::one('SELECT rules, year, updated_at, point_system_id FROM series WHERE id = ?', [$sid]) ?? [];
        $races = Db::all('SELECT r.id, r.status, r.external, r.date_from, r.rev, r.settings, sr.final, sr.open, sr.sport, sr.value_mode
            FROM series_races sr JOIN races r ON r.id = sr.race_id WHERE sr.series_id = ? ORDER BY r.id', [$sid]);
        FieldQuality::enter();
        try {
            foreach ($races as &$r) {
                $r['src'] = Source::rev($r);
                $r['para'] = Source::isParaRace($r);
                unset($r['settings']);
                if ($r['value_mode'] === 'field') $r['fq'] = FieldQuality::calc($r, $sid)['vals'];
            }
            unset($r);
        } finally { FieldQuality::leave(); }
        return md5(json_encode([$s, $races, People::sig(), PointSystems::sig(), APP_VERSION]));
    }

    /** Přepočítá seriál, jen když se od posledního přepočtu něco změnilo. */
    public static function fresh(string $sid): bool
    {
        $cur = (string)Db::val('SELECT sig FROM series WHERE id = ?', [$sid]);
        if ($cur !== '' && $cur === self::sig($sid)) return false;
        self::recalc($sid);
        return true;
    }

    /** Výsledky seriálu (řádky series_results). */
    public static function results(string $sid): array
    {
        $res = Db::all('SELECT * FROM series_results WHERE series_id = ?', [$sid]);
        foreach ($res as &$x) { $x['pts'] = (int)$x['pts']; $x['place'] = (int)$x['place']; }
        return $res;
    }

    /** Možné duplicity osob: stejné jméno s rokem ±1 (nebo bez roku), nebo stejné příjmení, iniciála a rok u jiného zápisu jména. */
    public static function dupes(array $res): array
    {
        $canon = People::canon();
        $P = [];
        foreach ($res as $x) {
            $p = $canon($x['person_id']);
            $o = People::get($p);
            if (!$o) continue;
            $P[$p] ??= ['p' => $p, 'name' => $o['name'], 'year' => $o['year'] === null ? '' : (string)$o['year'], 'club' => $o['club'], 'member' => $o['member'], 'n' => 0];
            $P[$p]['n']++;
        }
        $list = array_values($P); $out = [];
        $nl = count($list);
        $norm = array_map(fn($x) => Clubs::norm($x['name']), $list);
        for ($i = 0; $i < $nl; $i++) {
            $a = $list[$i]; $na = $norm[$i]; $pa = explode(' ', $na);
            for ($j = $i + 1; $j < $nl; $j++) {
                $b = $list[$j];
                $nb = $norm[$j];
                $same = $na === $nb;
                $near = $a['year'] !== '' && $b['year'] !== '' && abs((int)$a['year'] - (int)$b['year']) <= 1;
                $pb = explode(' ', $nb);
                $sur = end($pa) === end($pb) && $a['year'] === $b['year'] && ($na[0] ?? '') === ($nb[0] ?? '');
                if (($same && ($near || $a['year'] === '' || $b['year'] === '')) || ($sur && !$same)) $out[] = [$a, $b];
                if (count($out) >= 50) return $out;
            }
        }
        return $out;
    }

    /**
     * Tabulky seriálu: [{pool, disc ('' = celkově), cls (třída nebo podkategorie), base?, n, rows: [{rank, p, name, club, year, nat, member, pub, sport, sum, res: [{r, d, v, pl, c}]}]}].
     */
    public static function rank(array $series): array
    {
        $sid = $series['id'];
        $rules = self::rules($series);
        $year = (int)$series['year'];
        $res = self::results($sid);
        $canon = People::canon();
        $finals = [];
        foreach (self::races($sid) as $r) if ($r['final']) $finals[$r['id']] = true;
        $ppl = []; $best = [];
        foreach ($res as $x) {   // z jednoho závodu a disciplíny max. jeden (nejlepší) výsledek
            $p = $canon($x['person_id']);
            $k = $p . '|' . $x['race_id'] . '|' . $x['disc'];
            if (!isset($best[$k]) || $x['pts'] > $best[$k]['v']) $best[$k] = ['p' => $p, 'r' => $x['race_id'], 'd' => $x['disc'], 'v' => $x['pts'], 'pl' => $x['place'], 'cls' => $x['cls'], 'cat' => $x['cat']];
            $o = &$ppl[$p];
            $d = People::get($p) ?? ['name' => '?', 'club' => '', 'year' => null, 'nat' => '', 'member' => ''];
            $o ??= ['name' => $d['name'], 'club' => $d['club'], 'year' => $d['year'] ?? 0, 'pub' => false, 'sport' => false, 'nat' => $d['nat'], 'member' => $d['member']];
            if ((int)$x['pub']) $o['pub'] = true;
            if ($x['cat'] === 'Sport') $o['sport'] = true;
            unset($o);
        }
        $items = array_values($best);
        // řazení podle data závodu (pro pořadí výsledků se stejnými body)
        $rord = [];
        foreach (self::races($sid) as $i => $r) $rord[$r['id']] = $i;
        $table = function (string $pool, string $disc, string $cls, int $n, ?callable $filt = null) use ($items, $ppl, $finals, $rord): array {
            $by = [];
            foreach ($items as $it) {
                if ($it['cls'] !== $cls) continue;
                if ($disc !== '' ? $it['d'] !== $disc : !in_array($it['d'], self::POOLS[$pool], true)) continue;
                if ($filt && !$filt($ppl[$it['p']])) continue;
                $by[$it['p']][] = $it;
            }
            $rows = [];
            foreach ($by as $p => $rs) {
                usort($rs, fn($a, $b) => $b['v'] <=> $a['v'] ?: ($rord[$a['r']] ?? 0) <=> ($rord[$b['r']] ?? 0));
                $cnt = array_slice($rs, 0, $n);
                $rows[] = ['p' => (string)$p, 'rs' => $rs, 'cnt' => array_column($cnt, 'v'), 'sum' => array_sum(array_column($cnt, 'v')),
                    'fin' => array_sum(array_map(fn($x) => isset($finals[$x['r']]) ? $x['v'] : 0, $rs))];
            }
            $cmp = function ($a, $b): int {
                if ($a['sum'] !== $b['sum']) return $b['sum'] <=> $a['sum'];
                for ($i = 0; $i < max(count($a['cnt']), count($b['cnt'])); $i++) {
                    $k = ($b['cnt'][$i] ?? 0) <=> ($a['cnt'][$i] ?? 0);
                    if ($k) return $k;
                }
                return $b['fin'] <=> $a['fin'];
            };
            usort($rows, fn($a, $b) => $cmp($a, $b) ?: strcmp(Clubs::norm($ppl[$a['p']]['name']), Clubs::norm($ppl[$b['p']]['name'])));
            $out = []; $rank = 0;
            foreach ($rows as $i => $x) {
                if ($i === 0 || $cmp($x, $rows[$i - 1]) !== 0) $rank = $i + 1;
                $o = $ppl[$x['p']];
                if ($x['sum'] <= 0) continue;
                $out[] = ['rank' => $rank, 'p' => $x['p'], 'name' => People::label($x['p'], $o['name']), 'club' => $o['club'], 'year' => $o['year'] ?: null, 'nat' => $o['nat'] !== '' ? $o['nat'] : People::nat(), 'member' => $o['member'],
                    'pub' => $o['pub'], 'sport' => $o['sport'], 'sum' => $x['sum'],
                    'res' => array_map(fn($it, $j) => ['r' => $it['r'], 'd' => $it['d'], 'v' => $it['v'], 'pl' => $it['pl'], 'c' => $j < $n ? 1 : 0], $x['rs'], array_keys($x['rs']))];
            }
            return ['pool' => $pool, 'disc' => $disc, 'cls' => $cls, 'base' => $cls, 'n' => $n, 'rows' => $out];
        };
        $out = [];
        foreach (self::POOLS as $pool => $discs) {
            if (!array_filter($items, fn($it) => in_array($it['d'], $discs, true))) continue;
            $classes = $pool === 'Prone' ? ['Muži', 'Ženy'] : self::CLASSES;
            foreach ($classes as $cls) $out[] = $table($pool, '', $cls, $rules['all']);
            foreach (self::SUBS as [$name, $cls, $from, $to]) {
                if (!in_array($cls, $classes, true)) continue;
                $t = $table($pool, '', $cls, $rules['all'], function ($o) use ($year, $from, $to) { $age = $year - (int)$o['year']; return $o['year'] && $age >= $from && $age <= $to; });
                $t['cls'] = $name; $t['base'] = $cls;
                $out[] = $t;
            }
            foreach ($discs as $d) foreach ($classes as $cls) $out[] = $table($pool, $d, $cls, $rules['disc']);
        }
        return array_values(array_filter($out, fn($t) => $t['rows']));
    }

    /**
     * Data seriálu pro web i administraci (s přepočtem, je-li potřeba). Veřejně: bez skrytých závodů, bez ročníku a členského čísla,
     * jméno bez souhlasu se zveřejněním skryté.
     */
    public static function data(string $sid, bool $admin): array
    {
        self::fresh($sid);
        $s = self::find($sid);
        $state = json_decode((string)$s['race_state'], true) ?: [];
        $counts = [];
        foreach (Db::all('SELECT race_id, COUNT(*) AS n FROM series_results WHERE series_id = ? GROUP BY race_id', [$sid]) as $r) $counts[$r['race_id']] = (int)$r['n'];
        $ext = [];
        foreach (Db::all('SELECT race_id, COUNT(*) AS n FROM ext_results GROUP BY race_id') as $r) $ext[$r['race_id']] = (int)$r['n'];
        $races = [];
        $rules = self::rules($s);
        FieldQuality::enter();
        try {
            $mem = self::byRace(!$admin);
            foreach (self::races($sid) as $r) {
                if (!$admin && $r['hidden']) continue;
                $also = array_values(array_filter($mem[$r['id']] ?? [], fn($m) => $m['id'] !== $sid));
                $races[] = ['id' => $r['id'], 'slug' => $r['slug'], 'name' => $r['name'], 'date_from' => $r['date_from'], 'date_to' => $r['date_to'] ?: $r['date_from'], 'place' => (string)$r['place'],
                    'status' => $r['status'], 'final' => (bool)$r['final'], 'open' => $r['open'], 'sport' => $r['sport'], 'external' => (bool)$r['external'],
                    'mode' => $r['value_mode'], 'fq' => $r['value_mode'] === 'field' ? FieldQuality::view(FieldQuality::display($r, $sid), $admin) : null,
                    'para_conflict' => $admin && $rules['para'] && !$r['external'] && !Source::isParaRace($r),
                    'st' => (object)($state[$r['id']] ?? []), 'results' => $counts[$r['id']] ?? 0, 'imported' => $ext[$r['id']] ?? 0,
                    'also' => array_map(fn($m) => ['slug' => $m['slug'], 'name' => $m['name'], 'short' => $m['short'], 'main' => $m['main'], 'final' => $m['final'], 'pts' => $m['pts']], $also)];
            }
        } finally { FieldQuality::leave(); }
        $tables = self::rank($s);
        if (!$admin) {
            foreach ($tables as &$t) foreach ($t['rows'] as &$row) {
                $pub = $row['pub'];
                $row['name'] = $pub ? $row['name'] : null;
                $row['club'] = $pub ? $row['club'] : '';
                $row['nat'] = $pub ? $row['nat'] : '';
                $row['prof'] = $pub ? Profiles::linkOf((string)$row['p']) : '';   // 2.9.0: odkaz na veřejný profil
                unset($row['year'], $row['member'], $row['p']);
            }
            unset($t, $row);
        }
        $ps = PointSystems::get($s['point_system_id']);
        return ['series' => ['id' => $s['id'], 'slug' => $s['slug'], 'name' => $s['name'], 'year' => $s['year'], 'status' => $s['status'], 'rules' => $rules,
            'short' => (string)$s['short'] ?: self::shortOf($s['name']), 'main' => (int)$s['main'] === 1,
            'points' => $ps ? ['id' => $ps['id'], 'name' => $ps['name'], 'kind' => $ps['kind']] : null,
            'recalc_at' => $s['recalc_at'] === null ? null : (int)$s['recalc_at']], 'races' => $races, 'tables' => $tables,
            'subs' => array_column(self::SUBS, 0)] + ($admin ? ['dupes' => self::dupes(self::results($sid))] : []);
    }
}
