<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Ulid;

/**
 * Rozjížďky (disciplíny S, T, PS, PT) – pravidla převzatá z 0.21 (Race\Heats, Race\Knockout, Race\Planner):
 *  - formát A (vyřazovací): plán kol z plánovače (pravidlo Q + q), nasazení hadem podle nasazení (ranking), další kola podle plánu,
 *    finále A, B…, lucky losers z nižšího finále do vyššího,
 *  - formát B (bodovaná kola): všechna kola nasazená najednou (co nejvíc různých soupeřů), body = umístění, nejhorší kolo se škrtá,
 *    pak finále podle bodů,
 *  - para skupiny v para závodě: časované jízdy (součet časů bez nejhorší jízdy × faktor třídy PD).
 *
 * Složení rozjížděk (kdo jede kde) je v tabulkách starts / start_slots – mění ho jen pořadatel (nasazení, další kolo).
 * Výsledky se počítají ze záznamu událostí (jen přidávání) jako u long distance:
 *   hstart / hcancel (start rozjížďky), tap (dojezd závodníka – pořadí klepnutím), hstatus (DNS/DNF/DSQ), result (celé výsledky
 *   rozjížďky z formuláře – nahradí předchozí), void (zrušení události).
 *
 * Řádek rozjížďky (objekt jako v 0.21): start_id, grp, round, type (heat|semi|final|pts|run), heat (u finále 1 = A…), pos, entry_id,
 * place, time (ms od startu), status ('' | DNF | DNS | DSQ), adv ('' | Y | LL), ll (přidán jako lucky loser).
 */
final class Heats
{
    public const STATUSES = ['DNS', 'DNF', 'DSQ'];
    public const TYPES = ['heat', 'semi', 'final', 'pts', 'run'];
    public const DEFAULTS = ['format' => 'A', 'size' => 8, 'hmin' => 0, 'tol' => 1, 'fsize' => 0, 'finals' => 0, 'll' => 0, 'timed' => true,
        'min_races' => 1, 'style' => 'bal', 'qrounds' => 0, 'max_finals' => 4, 'rounds' => 3, 'para_runs' => 3];
    /** Hodnoty, které jde nastavit zvlášť pro skupinu. */
    public const GRP_KEYS = ['format', 'size', 'fsize', 'finals', 'll', 'pick', 'style', 'qrounds', 'max_finals', 'rounds'];

    // ---------- nastavení ----------

    public static function format(array $ev): array
    {
        $f = json_decode((string)($ev['format'] ?? '{}'), true);
        return is_array($f) ? $f : [];
    }

    /** Nastavení disciplíny (bez skupin) s výchozími hodnotami. */
    public static function base(array $ev): array
    {
        $f = self::format($ev);
        $out = [];
        foreach (self::DEFAULTS as $k => $d) $out[$k] = $f[$k] ?? $d;
        return self::norm($out);
    }

    public static function norm(array $f): array
    {
        $size = max(2, min(30, (int)($f['size'] ?? 8)));
        return [
            'format' => ($f['format'] ?? 'A') === 'B' ? 'B' : 'A',
            'size' => $size, 'hmin' => max(0, min($size, (int)($f['hmin'] ?? 0))), 'tol' => max(0, min(2, (int)($f['tol'] ?? 1))),
            'fsize' => max(0, min(30, (int)($f['fsize'] ?? 0))), 'finals' => max(0, min(10, (int)($f['finals'] ?? 0))),
            'll' => max(0, min($size - 1, (int)($f['ll'] ?? 0))), 'timed' => (bool)($f['timed'] ?? true),
            'min_races' => max(1, min(2, (int)($f['min_races'] ?? 1))),
            'style' => in_array($f['style'] ?? 'bal', Planner::STYLES, true) ? (string)$f['style'] : 'bal',
            'qrounds' => max(0, min(3, (int)($f['qrounds'] ?? 0))), 'max_finals' => max(1, min(10, (int)($f['max_finals'] ?? 4))),
            'rounds' => max(1, min(6, (int)($f['rounds'] ?? 3))), 'para_runs' => max(1, min(6, (int)($f['para_runs'] ?? 3))),
            'pick' => (string)($f['pick'] ?? ''),
        ];
    }

    /** Nastavení skupiny: disciplína + vlastní hodnoty skupiny + uložený plán; para skupina para závodu = časované jízdy. */
    public static function cfg(array $ev, string $grp, bool $paraRun = false): array
    {
        $f = self::format($ev);
        $base = self::base($ev);
        $o = (array)(($f['groups'] ?? [])[$grp] ?? []);
        foreach (self::GRP_KEYS as $k) if (array_key_exists($k, $o) && $k !== 'plan') $base[$k] = $o[$k];
        $c = self::norm($base);
        $c['plan'] = isset($o['plan']) && is_array($o['plan']) && $o['plan'] ? $o['plan'] : null;
        $c['points'] = $c['format'] === 'B';
        $c['run'] = false;
        $c['fsize'] = $c['fsize'] ?: $c['size'];
        if ($paraRun) { $c['points'] = true; $c['run'] = true; $c['timed'] = true; $c['rounds'] = $c['para_runs']; $c['finals'] = 0; $c['ll'] = 0; }   // 2.8.6: časovaná jízda měří čas vždy
        return $c;
    }

    /** Omezení plánovače (jako 0.21 Planner::limits). */
    public static function limits(array $c): array
    {
        return Planner::limits(['size' => $c['size'], 'hmin' => $c['hmin'], 'tol' => $c['tol'], 'fsize' => $c['fsize'], 'finals' => $c['finals'], 'll' => $c['ll'],
            'timed' => $c['timed'], 'min_races' => $c['min_races'], 'style' => $c['style'], 'qrounds' => $c['qrounds'], 'max_finals' => $c['max_finals']]);
    }

    /** Plán pro n závodníků: zvolená alternativa (pick = text plánu), když pro tento počet existuje, jinak doporučený. */
    public static function choose(int $n, array $c): ?array
    {
        $ps = Planner::plans($n, self::limits($c), 3);
        if ($c['pick'] !== '') foreach ($ps as $p) if ($p['text'] === $c['pick']) return $p;
        return $ps[0] ?? null;
    }

    // ---------- závodníci a skupiny ----------

    public static function paraRace(array $settings): bool
    {
        return Para::race($settings);
    }

    /**
     * Závodníci disciplíny podle skupin (skupina = kategorie; prone disciplína = Prone ženy / muži; ParaSup mimo para závod společně).
     * @return array{groups: array<string, array{key: string, name: string, sort: int, para_run: bool}>, rows: array<string, array>}
     */
    public static function entrants(array $race, array $ev, ?array $settings = null): array
    {
        $settings ??= json_decode((string)$race['settings'], true) ?: [];
        $prone = in_array($ev['code'], Template::PRONE, true);
        $paraRace = self::paraRace($settings);
        $factors = Para::cfg($settings)['factors'];
        $base = ['PS' => 'S', 'PT' => 'T'][$ev['code']] ?? $ev['code'];
        $paraHere = $paraRace && in_array($base, Para::discs($settings, Para::codes($race['id'])), true);
        // para závod nasazený dřív po kategoriích (ženy / muži zvlášť) si dosavadní rozjížďky nechá (0.21.9)
        $paraLegacy = $paraHere && (bool)Db::val("SELECT 1 FROM starts s JOIN categories c ON c.id = s.grp WHERE s.event_id = ? AND c.para = 1 LIMIT 1", [$ev['id']]);
        $cats = [];
        foreach (Db::all('SELECT * FROM categories WHERE race_id = ? ORDER BY sort', [$race['id']]) as $c) $cats[$c['id']] = $c;
        $proneCat = [];
        foreach ($cats as $c) if ($c['prone']) $proneCat[$c['gender']] = $c;
        $sets = array_column(Db::all('SELECT id, color FROM start_groups WHERE race_id = ?', [$race['id']]), 'color', 'id');
        $en = I18n::lang() === 'en';
        $groups = []; $rows = [];
        foreach (Db::all("SELECT e.id, e.bib, e.status, e.seed, e.category_id, e.group_id, p.first_name, p.last_name, p.gender, p.para_class, c.name AS club
            FROM entries e JOIN entry_events ee ON ee.entry_id = e.id JOIN persons p ON p.id = e.person_id LEFT JOIN clubs c ON c.id = p.club_id
            WHERE e.race_id = ? AND ee.event_id = ?", [$race['id'], $ev['id']]) as $e) {
            $cat = $prone ? ($proneCat[$e['gender']] ?? null) : ($cats[$e['category_id']] ?? null);
            if (!$cat) continue;
            // ParaSup: mimo para závod společně (běžné jízdy); v para závodě společné časované jízdy mužů a žen (pořadí zvlášť – Results)
            if ($cat['para'] && !$prone && (!$paraRace || ($paraHere && !$paraLegacy))) { $key = 'para'; $name = 'ParaSup'; }
            else { $key = $cat['id']; $name = $en && $cat['name_en'] ? $cat['name_en'] : $cat['name']; }
            $groups[$key] ??= ['key' => $key, 'name' => $name, 'sort' => (int)$cat['sort'], 'para_run' => $paraHere && (bool)$cat['para'] && !$prone];
            $rows[$e['id']] = ['id' => $e['id'], 'bib' => $e['bib'] !== null ? (int)$e['bib'] : null, 'first' => $e['first_name'], 'last' => $e['last_name'],
                'club' => $e['club'], 'grp' => $key, 'color' => $sets[$e['group_id'] ?? ''] ?? '#dddddd', 'seed' => $e['seed'] !== null ? (int)$e['seed'] : null,
                'ok' => $e['status'] === 'ok', 'cancelled' => $e['status'] === 'cancelled',
                'factor' => $paraHere && $cat['para'] && isset($factors[$e['para_class'] ?? '']) ? (float)$factors[$e['para_class']] : 1.0];
        }
        uasort($groups, fn($a, $b) => $a['sort'] <=> $b['sort'] ?: strcmp($a['name'], $b['name']));
        return ['groups' => $groups, 'rows' => $rows];
    }

    /** Pořadí nasazení: podle nasazení (ranking, 1 = nejlepší), bez něj stálým losem. Prvek: objekt s ->id. */
    public static function bySeed(array $list, string $salt): array
    {
        usort($list, fn($a, $b) => [$a->seed === null ? 1 : 0, $a->seed ?? 0, crc32($salt . $a->id)] <=> [$b->seed === null ? 1 : 0, $b->seed ?? 0, crc32($salt . $b->id)]);
        return array_values($list);
    }

    // ---------- nasazovací algoritmy (0.21) ----------

    /** Had: 1→A, 2→B, 3→C, 4→C, 5→B, 6→A, 7→A… */
    public static function snake(array $list, int $n): array
    {
        $heats = array_fill(0, max(1, $n), []);
        foreach (array_values($list) as $i => $x) {
            $row = intdiv($i, $n); $k = $i % $n;
            $heats[$row % 2 === 0 ? $k : $n - 1 - $k][] = $x;
        }
        return $heats;
    }

    /** Další kolo: had podle výsledků, výměny jen mezi stejně umístěnými, aby se co nejméně sešli ze stejné rozjížďky. */
    public static function seedAvoid(array $list, int $n, array $heatOf): array
    {
        $list = array_values($list);
        $heats = self::snake($list, $n);
        if ($n < 2) return $heats;
        $tierOf = [];
        foreach ($list as $i => $x) $tierOf[$x->entry_id] = intdiv($i, $n);
        $clash = function (array $h) use ($heatOf): int {
            $c = 0;
            for ($i = 0, $k = count($h); $i < $k; $i++) for ($j = $i + 1; $j < $k; $j++) if (isset($heatOf[$h[$i]->entry_id]) && $heatOf[$h[$i]->entry_id] === ($heatOf[$h[$j]->entry_id] ?? null)) $c++;
            return $c;
        };
        $improved = true; $guard = 0;
        while ($improved && $guard++ < 30) {
            $improved = false;
            for ($a = 0; $a < $n; $a++) for ($b = $a + 1; $b < $n; $b++) {
                for ($i = 0; $i < count($heats[$a]); $i++) for ($j = 0; $j < count($heats[$b]); $j++) {
                    $x = $heats[$a][$i]; $y = $heats[$b][$j];
                    if ($tierOf[$x->entry_id] !== $tierOf[$y->entry_id]) continue;
                    $before = $clash($heats[$a]) + $clash($heats[$b]);
                    $heats[$a][$i] = $y; $heats[$b][$j] = $x;
                    if ($clash($heats[$a]) + $clash($heats[$b]) < $before) $improved = true;
                    else { $heats[$a][$i] = $x; $heats[$b][$j] = $y; }
                }
            }
        }
        return $heats;
    }

    /**
     * Bodovaná kola (formát B): 1. kolo had; od 2. kola N nejlepších každý v jiné rozjížďce, totéž N nejslabších, prostřední v pásmech
     * po 2·N; výměny uvnitř pásem minimalizují opakovaná setkání a rozdíl síly rozjížděk (0.21 pointsRounds). Los je stálý (salt).
     * @return list<list<list<object>>> kola → rozjížďky → závodníci
     */
    public static function pointsRounds(array $list, int $n, int $rounds, string $salt = ''): array
    {
        mt_srand(crc32('pts|' . $salt));
        $shuffle = function (array $a): array { for ($i = count($a) - 1; $i > 0; $i--) { $j = mt_rand(0, $i); [$a[$i], $a[$j]] = [$a[$j], $a[$i]]; } return $a; };
        $list = array_values($list);
        $meet = []; $rank = [];
        foreach ($list as $i => $x) $rank[$x->id] = $i;
        $key = fn($a, $b) => strcmp((string)$a, (string)$b) < 0 ? "$a|$b" : "$b|$a";
        $B = 2 * $n; $tiers = []; $single = [];
        $bottom = max($n, count($list) - $n);
        $tiers[] = array_slice($list, 0, $n); $single[] = true;
        for ($t = $n; $t < $bottom; $t += $B) { $tiers[] = array_slice($list, $t, min($t + $B, $bottom) - $t); $single[] = false; }
        if ($bottom < count($list)) { $tiers[] = array_slice($list, $bottom); $single[] = true; }
        $mid = (count($list) - 1) / 2;
        $members = function (array $perms, int $h) use ($n): array {
            $m = [];
            foreach ($perms as $p) { if ($p[$h] ?? null) $m[] = $p[$h]; if ($p[$h + $n] ?? null) $m[] = $p[$h + $n]; }
            return $m;
        };
        $heatCost = function (array $perms, int $h) use ($members, &$meet, $rank, $key, $mid): float {
            $m = $members($perms, $h);
            $c = 0; $strength = 0; $cnt = count($m);
            for ($i = 0; $i < $cnt; $i++) {
                $strength += $rank[$m[$i]->id];
                for ($j = $i + 1; $j < $cnt; $j++) { $x = $meet[$key($m[$i]->id, $m[$j]->id)] ?? 0; $c += $x * $x; }
            }
            return $c * 1000 + (($strength / max(1, $cnt) - $mid) ** 2) * 0.01;
        };
        $out = [];
        for ($r = 0; $r < $rounds; $r++) {
            if ($r === 0 || $n === 1) $heats = self::snake($list, $n);
            else {
                $best = null; $bestCost = INF;
                $attempts = $n <= 5 ? 20 : ($n <= 10 ? 8 : 3);
                for ($attempt = 0; $attempt < $attempts; $attempt++) {
                    $perms = [];
                    foreach ($tiers as $tier) {
                        $m = $shuffle($tier); $order = $shuffle(range(0, $n - 1)); $p = array_fill(0, $B, null);
                        foreach ($m as $k => $x) $p[$k < $n ? $order[$k] : $order[$k - $n] + $n] = $x;
                        $perms[] = $p;
                    }
                    $costs = [];
                    for ($h = 0; $h < $n; $h++) $costs[$h] = $heatCost($perms, $h);
                    $improved = true; $guard = 0;
                    while ($improved && $guard++ < 50) {
                        $improved = false;
                        foreach ($perms as $t => $_) {
                            $len = $single[$t] ? $n : $B;
                            for ($i = 0; $i < $len; $i++) for ($j = $i + 1; $j < $len; $j++) {
                                $hi = $i % $n; $hj = $j % $n;
                                if ($hi === $hj || !$perms[$t][$i] || !$perms[$t][$j]) continue;
                                [$perms[$t][$i], $perms[$t][$j]] = [$perms[$t][$j], $perms[$t][$i]];
                                $ci = $heatCost($perms, $hi); $cj = $heatCost($perms, $hj);
                                if ($ci + $cj < $costs[$hi] + $costs[$hj] - 1e-9) { $costs[$hi] = $ci; $costs[$hj] = $cj; $improved = true; }
                                else [$perms[$t][$i], $perms[$t][$j]] = [$perms[$t][$j], $perms[$t][$i]];
                            }
                        }
                    }
                    $total = array_sum($costs);
                    if ($total < $bestCost) { $bestCost = $total; $best = $perms; }
                }
                $heats = [];
                for ($h = 0; $h < $n; $h++) {
                    $m = $members($best, $h);
                    usort($m, fn($a, $b) => $rank[$a->id] <=> $rank[$b->id]);
                    $heats[] = $m;
                }
            }
            foreach ($heats as $h) foreach ($h as $a) foreach ($h as $b) if (strcmp((string)$a->id, (string)$b->id) < 0) { $k = $key($a->id, $b->id); $meet[$k] = ($meet[$k] ?? 0) + 1; }
            $out[] = $heats;
        }
        mt_srand();
        return $out;
    }

    /** Finále A, B, C… (limit 0 = tolik, aby jeli všichni), co nejrovnoměrněji; s lucky losers zůstanou ve vyšších finále volná místa. */
    /**
     * Schéma kol formátu B (2.8.26) ve tvaru Planner::toScheme: bodovaná kola (všichni v každém kole, rozjížďky po max. size), pak finále podle bodů.
     */
    public static function pointsScheme(int $n, array $c): array
    {
        $h = max(1, (int)ceil($n / max(2, $c['size'])));
        $sizes = Planner::sizes($n, $h);
        $cols = [];
        for ($r = 1; $r <= $c['rounds']; $r++)
            $cols[] = ['type' => 'pts', 'label' => I18n::t('heats.b_round', ['r' => $r]), 'people' => $n, 'heats' => array_map(fn($k, $j) => ['name' => $r . '/' . ($j + 1), 'n' => $k, 'll' => 0], $sizes, array_keys($sizes)),
                'out' => null, 'rule' => $r < $c['rounds'] ? I18n::t('heats.b_again') : I18n::t('heats.b_by_points')];
        $fin = $h > 1 ? self::splitFinals(range(1, $n), $c['fsize'] ?: $c['size'], $c['finals'], $c['ll']) : [];
        if ($fin) {
            $last = count($fin) - 1;
            $cols[] = ['type' => 'final', 'label' => I18n::t('heats.b_finals'), 'people' => array_sum(array_map('count', $fin)),
                'heats' => array_map(fn($f, $i) => ['name' => I18n::t('heats.b_final', ['f' => chr(65 + $i)]), 'n' => count($f) + ($i < $last ? $c['ll'] : 0), 'll' => $i < $last ? $c['ll'] : 0], $fin, array_keys($fin)),
                'out' => null, 'rule' => ''];
            $cols[count($cols) - 2]['out'] = $n - array_sum(array_map('count', $fin)) ?: null;
        }
        $heats = $h * $c['rounds'] + count($fin);
        return ['n' => $n, 'cols' => $cols, 'heats' => $heats, 'll' => $c['ll'], 'timed' => (bool)$c['timed'], 'text' => '',
            'foot' => I18n::t('heats.b_foot', ['h' => $heats])];
    }

    public static function splitFinals(array $sorted, int $size, int $limit, int $ll = 0): array
    {
        $sorted = array_values($sorted);
        if (!$sorted) return [];
        $capUp = max(1, $size - $ll);
        $k = 1;
        while ($capUp * ($k - 1) + $size < count($sorted)) $k++;
        if ($limit > 0) $k = min($k, $limit);
        $caps = [];
        for ($f = 0; $f < $k; $f++) $caps[] = $f < $k - 1 ? $capUp : $size;
        $sum = array_sum($caps);
        $take = min(count($sorted), $sum);
        $counts = $caps;
        for ($excess = $sum - $take; $excess > 0; $excess--) {
            $idx = $k - 1;
            for ($f = $k - 1; $f >= 0; $f--) if ($counts[$f] > $counts[$idx]) $idx = $f;
            $counts[$idx]--;
        }
        $out = []; $i = 0;
        foreach ($counts as $cnt) { if ($cnt > 0) $out[] = array_slice($sorted, $i, $cnt); $i += $cnt; }
        return $out;
    }

    // ---------- pomocné ----------

    public static function finalLetter(int $n): string { return chr(64 + $n); }

    public static function isDone(object $h): bool { return $h->place !== null || $h->status !== '' || ($h->type === 'run' && $h->time !== null); }

    public static function hasResult(object $h): bool { return self::isDone($h) || $h->time !== null; }

    public static function row(string $grp, int $round, string $type, int $heat, int $pos, string $entryId): object
    {
        return (object)['start_id' => '', 'grp' => $grp, 'round' => $round, 'type' => $type, 'heat' => $heat, 'pos' => $pos,
            'entry_id' => $entryId, 'place' => null, 'time' => null, 'status' => '', 'adv' => '', 'll' => false, 'mk' => null];
    }

    private static ?array $seedTb = null;

    /** Shoda umístění: s časomírou čas, bez ní pořadí nasazení (0.21 tieBreak). */
    private static function tb(object $h): float
    {
        return self::$seedTb === null ? (float)($h->time ?? 1e12) : (float)(self::$seedTb[$h->entry_id] ?? 1e12);
    }

    public static function byPlaceTime(object $a, object $b): int
    {
        $st = ['' => 0, 'DNF' => 1, 'DNS' => 2, 'DSQ' => 3];
        return [$st[$a->status] ?? 0, $a->place ?? 999, self::tb($a), $a->heat] <=> [$st[$b->status] ?? 0, $b->place ?? 999, self::tb($b), $b->heat];
    }

    // ---------- vyřazovací systém (0.21 Knockout) ----------

    /** Odpovídají nasazená kola plánu? */
    public static function fits(array $rows, ?array $plan): bool
    {
        if (!$plan || !$rows) return (bool)$plan;
        $by = [];
        foreach ($rows as $h) $by[$h->round][$h->heat] = $h->type;
        $R = count($plan['rounds']);
        foreach ($by as $r => $heats) {
            $type = reset($heats);
            if ($r <= $R) { if ($type === 'final' || count($heats) > count($plan['rounds'][$r - 1]['heats'])) return false; }
            elseif ($r === $R + 1) { if ($type !== 'final') return false; }
            else return false;
        }
        return true;
    }

    private static function finishers(array $heat): array
    {
        $ok = array_values(array_filter($heat, fn($h) => $h->status === '' && $h->place !== null));
        usort($ok, fn($a, $b) => [$a->place, $a->time ?? 1e12] <=> [$b->place, $b->time ?? 1e12]);
        return $ok;
    }

    private static function byHeat(array $cur): array
    {
        $by = [];
        foreach ($cur as $h) $by[$h->heat][] = $h;
        ksort($by);
        return $by;
    }

    private static function fastest(array $pool, int $k): array
    {
        if ($k <= 0) return [];
        usort($pool, fn($a, $b) => [$a->time ?? 1e12, $a->place ?? 999, $a->heat] <=> [$b->time ?? 1e12, $b->place ?? 999, $b->heat]);
        return array_slice($pool, 0, $k);
    }

    private static function order(array $list): array
    {
        usort($list, fn($a, $b) => [$a->place ?? 999, $a->time ?? 1e12, $a->heat] <=> [$b->place ?? 999, $b->time ?? 1e12, $b->heat]);
        return $list;
    }

    public static function qualifiers(array $cur, int $Q, int $q, bool $timed): array
    {
        $adv = []; $pool = []; $miss = 0;
        foreach (self::byHeat($cur) as $heat) {
            $f = self::finishers($heat);
            $take = array_slice($f, 0, $Q);
            $miss += $Q - count($take);
            $adv = array_merge($adv, $take);
            $pool = array_merge($pool, array_slice($f, $Q));
        }
        if ($timed) $adv = array_merge($adv, self::fastest($pool, $q + $miss));
        return self::order($adv);
    }

    public static function finals(array $cur, array $plan, bool $timed): array
    {
        $by = self::byHeat($cur);
        $fin = []; $ptr = [];
        foreach ($by as $hn => $heat) { $fin[$hn] = self::finishers($heat); $ptr[$hn] = 0; }
        $taken = [];
        $out = [];
        $last = count($plan['finals']) - 1;
        foreach ($plan['finals'] as $i => $f) {
            $list = []; $miss = 0;
            if (!$f['Q'] && !$f['q']) {
                foreach ($by as $heat) foreach ($heat as $h) if (!isset($taken[spl_object_id($h)]) && $h->status !== 'DNS' && $h->status !== 'DSQ' && ($h->status !== '' || $h->place !== null)) $list[] = $h;
            } else {
                foreach ($fin as $hn => $f2) {
                    $take = array_slice($f2, $ptr[$hn], $f['Q']);
                    $ptr[$hn] += count($take);
                    $miss += $f['Q'] - count($take);
                    $list = array_merge($list, $take);
                }
                if ($timed && ($f['q'] || $miss)) {
                    $pool = [];
                    foreach ($fin as $hn => $f2) foreach (array_slice($f2, $ptr[$hn]) as $h) $pool[] = $h;
                    foreach (self::fastest($pool, $f['q'] + $miss) as $h) {
                        $list[] = $h;
                        $pos = array_search($h, $fin[$h->heat], true);
                        array_splice($fin[$h->heat], $pos, 1);
                    }
                }
            }
            foreach ($list as $h) $taken[spl_object_id($h)] = true;
            $out[] = self::order($list);
            if ($i === $last) break;
        }
        return array_values(array_filter($out));
    }

    /** Je kolo dojeto? Pak označí postupující (adv = Y). */
    public static function mark(array $cur, array $cfg): bool
    {
        if (!$cur || in_array($cur[0]->type, ['final', 'pts', 'run'], true) || array_filter($cur, fn($h) => !self::isDone($h))) return false;
        $plan = $cfg['plan'] ?? null;
        if (!$plan || !self::fits($cur, $plan)) return false;
        $r = $cur[0]->round;
        $R = count($plan['rounds']);
        if ($r < $R) { $st = $plan['rounds'][$r - 1]; $q = self::qualifiers($cur, $st['Q'], $st['q'], (bool)$cfg['timed']); }
        else $q = self::finals($cur, $plan, (bool)$cfg['timed'])[0] ?? [];
        foreach ($cur as $h) $h->adv = in_array($h, $q, true) ? 'Y' : '';
        return true;
    }

    /** Značky postupu (0.21.22): Q, q, q? (kandidát časem), >A, >B… */
    public static function marks(array $gr, array $cfg): void
    {
        foreach ($gr as $h) $h->mk = null;
        if ($cfg['points'] || empty($cfg['plan']) || !self::fits($gr, $cfg['plan'])) return;
        $plan = $cfg['plan'];
        $timed = (bool)$cfg['timed'];
        $rounds = [];
        foreach ($gr as $h) if ($h->type === 'heat' || $h->type === 'semi') { $h->mk = ''; $rounds[$h->round][] = $h; }
        foreach ($rounds as $r => $cur) self::markRound($cur, (int)$r, $plan, $timed);
    }

    private static function markRound(array $cur, int $r, array $plan, bool $timed): void
    {
        $all = !array_filter($cur, fn($h) => !self::isDone($h));
        $R = count($plan['rounds']);
        if ($r < $R) {
            $st = $plan['rounds'][$r - 1];
            $adv = $all ? self::qualifiers($cur, $st['Q'], $st['q'], $timed) : [];
            foreach (self::byHeat($cur) as $heat) {
                if (array_filter($heat, fn($h) => !self::isDone($h))) continue;
                foreach (self::finishers($heat) as $i => $h) {
                    if ($i < $st['Q']) $h->mk = 'Q';
                    elseif (!$timed) $h->mk = '';
                    elseif ($all) $h->mk = in_array($h, $adv, true) ? 'q' : '';
                    elseif ($st['q'] > 0) $h->mk = 'q?';
                }
            }
            return;
        }
        if ($all) {
            foreach (self::finals($cur, $plan, $timed) as $i => $list) foreach ($list as $h) $h->mk = '>' . self::finalLetter($i + 1);
            return;
        }
        $finals = array_values($plan['finals']);
        $last = count($finals) - 1;
        foreach (self::byHeat($cur) as $heat) {
            if (array_filter($heat, fn($h) => !self::isDone($h))) continue;
            $f = self::finishers($heat);
            $ptr = 0; $sure = true;
            foreach ($finals as $i => $fx) {
                $letter = '>' . self::finalLetter($i + 1);
                if (!$fx['Q'] && !$fx['q']) {
                    if (!$sure) break;
                    foreach (array_slice($f, $ptr) as $h) $h->mk = $letter;
                    foreach ($heat as $h) if ($h->status !== '' && $h->status !== 'DNS' && $h->status !== 'DSQ') $h->mk = $letter;
                    break;
                }
                if ($sure) foreach (array_slice($f, $ptr, $fx['Q']) as $h) $h->mk = $letter;
                $ptr += $fx['Q'];
                if ($timed && $fx['q']) $sure = false;
                if ($i === $last) break;
            }
            if (!$sure) foreach ($f as $h) if ($h->mk === '') $h->mk = 'q?';
        }
    }

    // ---------- body (formát B) a časované jízdy (para) ----------

    /** Tabulka bodů: body = umístění (stav = počet v rozjížďce + 1, DSQ + 2), nejhorší kolo se škrtá; shoda → součet → poslední kolo. */
    public static function pointsTable(array $rows): array
    {
        $pts = array_values(array_filter($rows, fn($h) => $h->type === 'pts'));
        $rounds = $pts ? max(array_map(fn($h) => $h->round, $pts)) : 0;
        $size = [];
        foreach ($pts as $h) { $k = $h->round . '|' . $h->heat; $size[$k] = ($size[$k] ?? 0) + 1; }
        $by = [];
        foreach ($pts as $h) {
            $x = $by[$h->entry_id] ??= (object)['id' => $h->entry_id, 'per' => array_fill(0, $rounds, null), 'total' => 0, 'done' => 0, 'last' => $h];
            $p = null;
            if ($h->status === 'DSQ') $p = $size[$h->round . '|' . $h->heat] + 2;
            elseif ($h->status !== '') $p = $size[$h->round . '|' . $h->heat] + 1;
            elseif ($h->place !== null) $p = $h->place;
            $x->per[$h->round - 1] = $p;
            if ($p !== null) { $x->total += $p; $x->done++; }
            if ($h->round >= $x->last->round) $x->last = $h;
        }
        $keep = $rounds >= 2 ? $rounds - 1 : 1;
        foreach ($by as $x) {
            $sp = array_values(array_filter($x->per, fn($p) => $p !== null)); sort($sp);
            $x->score = array_sum(array_slice($sp, 0, min(count($sp), $keep)));
            $x->dropped = count($sp) > $keep ? array_slice($sp, $keep) : [];
            $x->lastPts = $x->per[$rounds - 1] ?? 99;
            $x->out = $x->done === 0;
        }
        $cmp = fn($a, $b) => [$a->out ? 1 : 0, $a->score, $a->total, $a->lastPts] <=> [$b->out ? 1 : 0, $b->score, $b->total, $b->lastPts];
        $list = array_values($by);
        usort($list, $cmp);
        return ['list' => $list, 'rounds' => $rounds, 'cmp' => $cmp, 'complete' => $pts && !array_filter($pts, fn($h) => !self::isDone($h))];
    }

    private static function ptsDetail(object $x, int $rounds): string
    {
        $per = [];
        for ($i = 0; $i < $rounds; $i++) $per[] = $x->per[$i] ?? '–';
        return I18n::t('heats.pts', ['p' => $x->score]) . ' (' . implode('+', $per) . ($x->dropped ? ', ' . I18n::t('heats.dropped') . ' ' . implode('+', $x->dropped) : '') . ')';
    }

    public static function fmt(?int $ms): string
    {
        if ($ms === null) return '';
        $t = (int)round(abs($ms) / 100);
        $h = intdiv($t, 36000); $m = intdiv($t % 36000, 600); $s = intdiv($t % 600, 10); $d = $t % 10;
        $ss = str_pad((string)$s, 2, '0', STR_PAD_LEFT) . '.' . $d;
        return $h ? $h . ':' . str_pad((string)$m, 2, '0', STR_PAD_LEFT) . ':' . $ss : $m . ':' . $ss;
    }

    private static function heatName(object $h): string
    {
        return match ($h->type) {
            'final' => I18n::t('heats.final', ['f' => self::finalLetter($h->heat)]),
            'pts' => I18n::t('heats.pts_round', ['r' => $h->round, 'h' => $h->heat]),
            'run' => I18n::t('heats.run_round', ['r' => $h->round, 'h' => $h->heat]),
            'semi' => I18n::t('heats.semi', ['h' => $h->heat]),
            default => I18n::t('heats.heat', ['h' => $h->heat]) . ($h->round > 1 ? ' (' . I18n::t('heats.round_n', ['r' => $h->round]) . ')' : ''),
        };
    }

    /**
     * Pořadí skupiny (0.21 standings): formát A – finále A, B…, pak vyřazení podle kola a umístění; formát B – finále, kdo nejel podle bodů;
     * para jízdy – součet časů. @return array{complete: bool, rows: list<array>}
     */
    public static function standings(array $rows, array $factor = []): array
    {
        if (!$rows) return ['complete' => false, 'rows' => []];
        if ($rows[0]->type === 'run') return self::runStandings($rows, $factor);
        $finals = array_values(array_filter($rows, fn($h) => $h->type === 'final'));
        $stRank = ['' => 0, 'DNF' => 1, 'DNS' => 2, 'DSQ' => 3];
        $res = fn($h) => ($h->status !== '' ? ' · ' . $h->status : ($h->place !== null ? ' · ' . $h->place . '.' : '')) . ($h->time !== null ? ' · ' . self::fmt($h->time) : '');
        if (array_filter($rows, fn($h) => $h->type === 'pts')) {
            $P = self::pointsTable($rows);
            $fin = [];
            foreach ($finals as $h) if (!isset($fin[$h->entry_id]) || $h->heat < $fin[$h->entry_id]->heat) $fin[$h->entry_id] = $h;
            $single = !array_filter($rows, fn($h) => $h->type === 'pts' && $h->heat > 1);
            $complete = $finals ? !array_filter($finals, fn($h) => !self::isDone($h)) : ($single && $P['complete']);
            $list = [];
            foreach ($P['list'] as $x) {
                $f = $fin[$x->id] ?? null;
                $h = $f ?? $x->last;
                $list[] = (object)['h' => $h, 'x' => $x,
                    'k' => $f ? [0, $f->heat, $f->status === 'DSQ' ? 1 : 0, $stRank[$f->status] ?? 0, $f->place ?? 999, $f->time ?? 1e12] : [1, 0, $x->out ? 1 : 0, 0, 0, 0],
                    'unranked' => $f ? ($f->status !== '' || $f->place === null) : $x->out, 'fin' => $f ? self::finalLetter($f->heat) : '', 'pts' => $x->score,
                    'detail' => ($f ? self::heatName($f) . $res($f) . ' · ' : '') . self::ptsDetail($x, $P['rounds'])];
            }
            usort($list, fn($a, $b) => ($a->k <=> $b->k) ?: ($P['cmp'])($a->x, $b->x));
            foreach ($list as $i => $it) $it->tie = $i > 0 && $it->k === $list[$i - 1]->k && ($it->k[0] === 0 || ($P['cmp'])($it->x, $list[$i - 1]->x) === 0);
        } else {
            $best = [];
            foreach ($rows as $h) {
                $b = $best[$h->entry_id] ?? null;
                if (!$b || $h->round > $b->round || ($h->round === $b->round && $h->type === 'final' && $h->heat < $b->heat)) $best[$h->entry_id] = $h;
            }
            $complete = $finals && !array_filter($finals, fn($h) => !self::isDone($h));
            $list = [];
            foreach ($best as $h) {
                $fi = $h->type === 'final' ? $h->heat : 0;
                $list[] = (object)['h' => $h, 'unranked' => $h->status !== '' || $h->place === null, 'fin' => $fi ? self::finalLetter($fi) : '', 'pts' => null,
                    'k' => [$h->status === 'DSQ' ? 1 : 0, -$h->round, $fi, $stRank[$h->status] ?? 0, $h->place ?? 999, $h->time ?? 1e12],
                    'detail' => self::heatName($h) . $res($h)];
            }
            usort($list, fn($a, $b) => $a->k <=> $b->k);
            foreach ($list as $i => $it) $it->tie = $i > 0 && $it->k === $list[$i - 1]->k;
        }
        $rank = 0; $out = [];
        foreach ($list as $i => $it) {
            if (!$it->tie) $rank = $i + 1;
            $out[] = ['rank' => ($it->unranked || !$complete) ? null : $rank, 'pos' => $it->unranked ? null : $rank, 'entry_id' => $it->h->entry_id,
                'detail' => $it->detail, 'status' => $it->h->status, 'll' => $it->h->ll, 'fin' => $it->fin, 'pts' => $it->pts, 'val' => null];
        }
        return ['complete' => $complete, 'rows' => $out];
    }

    /** Časované jízdy para (0.21 runStandings): součet časů bez nejhorší jízdy × faktor třídy PD. */
    public static function runStandings(array $rows, array $factor): array
    {
        $R = max(array_map(fn($h) => $h->round, $rows));
        $keep = $R >= 2 ? $R - 1 : $R;
        $by = [];
        foreach ($rows as $h) $by[$h->entry_id][$h->round] = $h;
        $complete = !array_filter($rows, fn($h) => !self::isDone($h));
        $list = [];
        foreach ($by as $id => $per) {
            $f = (float)($factor[$id] ?? 1.0);
            $valid = []; $bad = []; $pending = 0;
            for ($r = 1; $r <= $R; $r++) {
                $h = $per[$r] ?? null;
                if ($h && $h->status !== '') $bad[] = $h->status;
                elseif ($h && $h->time !== null) $valid[] = $h->time;
                else $pending++;
            }
            sort($valid);
            $raw = null; $val = null; $st = '';
            if (count($valid) >= $keep && !$pending) {
                $raw = (int)round(array_sum(array_slice($valid, 0, $keep)) / 100) * 100;
                $val = (int)round($raw * $f / 100) * 100;
            } elseif (!$pending) {
                $st = in_array('DSQ', $bad, true) ? 'DSQ' : (count($bad) === $R && !array_diff($bad, ['DNS']) ? 'DNS' : 'DNF');
            }
            $est = $val ?? ($valid ? (int)round(array_sum($valid) / count($valid) * $keep * $f / 100) * 100 : null);
            $parts = [];
            $dropT = count($valid) > $keep ? array_slice($valid, $keep) : [];
            for ($r = 1; $r <= $R; $r++) {
                $h = $per[$r] ?? null;
                $parts[] = !$h ? '–' : ($h->status !== '' ? $h->status : ($h->time !== null ? self::fmt($h->time) : '?'));
            }
            $detail = implode(' · ', $parts);
            if ($R >= 2 && ($dropT || $bad)) $detail .= ' (' . I18n::t('heats.dropped') . ' ' . ($dropT ? self::fmt(end($dropT)) : $bad[0]) . ')';
            if ($raw !== null) $detail .= ' = ' . self::fmt($raw) . ($f !== 1.0 ? ' × ' . rtrim(rtrim(number_format($f, 4, ',', ''), '0'), ',') . ' = ' . self::fmt($val) : '');
            elseif ($st !== '') $detail .= ' · ' . $st;
            $list[] = (object)['id' => $id, 'val' => $val, 'est' => $est, 'st' => $st, 'detail' => $detail,
                'k' => [$val !== null ? 0 : ($est !== null ? 1 : ($st === '' ? 2 : 3)), $val ?? $est ?? 1e15, ['' => 0, 'DNF' => 1, 'DNS' => 2, 'DSQ' => 3][$st] ?? 0]];
        }
        usort($list, fn($a, $b) => $a->k <=> $b->k ?: strcmp($a->id, $b->id));
        $out = []; $rank = 0; $prev = null;
        foreach ($list as $i => $x) {
            $ranked = $x->val !== null || ($x->est !== null && $x->st === '');
            if ($ranked && ($prev === null || abs(($x->val ?? $x->est) - $prev) > 0)) $rank = $i + 1;
            if ($ranked) $prev = $x->val ?? $x->est;
            $out[] = ['rank' => $complete && $x->val !== null ? $rank : null, 'pos' => $ranked ? $rank : null, 'entry_id' => $x->id, 'detail' => $x->detail,
                'status' => $x->st, 'll' => false, 'fin' => '', 'pts' => null, 'val' => $x->val];
        }
        return ['complete' => $complete, 'rows' => $out];
    }

    // ---------- stav z databáze a událostí ----------

    /** Fáze pro pořadí jízd: kolo (rozjížďky, semifinále), bodovaná kola podle čísla, finále na konec. */
    private static function phase(object|array $s): int
    {
        $type = is_array($s) ? $s['type'] : $s->type;
        $round = (int)(is_array($s) ? $s['round'] : $s->round);
        return $type === 'final' ? 100 : $round;
    }

    /**
     * Stav disciplíny: rozjížďky s řádky a výsledky (z událostí), postupové značky, lucky losers, pořadí skupin.
     * @return array{groups: list<array>, starts: list<array>, entrants: array, outcome: array<string, array>, rows: array<string, list<object>>, cfg: array<string, array>}
     */
    /** 2.9.19: odhad přesnosti hodin telefonu v události (data.ce, ms) – null = neznámá (starší časomíra, neověřené hodiny). */
    private static function ce(array $d): ?int
    {
        return isset($d['ce']) && is_numeric($d['ce']) && $d['ce'] >= 0 ? (int)$d['ce'] : null;
    }

    /**
     * 2.9.19: nejistota časů rozjížďky (ms) = přesnost hodin telefonu se startem + telefonu s dojezdy; null = časy nejsou z telefonů
     * (start nebo výsledek bez údaje o hodinách – nedá se posoudit), -1 = bez startu z časomíry.
     */
    private static function ceOf(array $x): ?int
    {
        if ($x['at'] === null || $x['ces'] === -1) return null;
        if ($x['ces'] === null || $x['cer'] === null) return null;
        if ($x['cer'] === -1) return $x['ces'];
        return $x['cer'] === 0 ? 0 : $x['ces'] + $x['cer'];   // jeden telefon: chyba hodin se odečte
    }

    public static function project(array $race, array $ev, ?array $settings = null): array
    {
        $settings ??= json_decode((string)$race['settings'], true) ?: [];
        $E = self::entrants($race, $ev, $settings);
        $starts = Db::all('SELECT * FROM starts WHERE race_id = ? AND event_id = ? ORDER BY round, heat', [$race['id'], $ev['id']]);
        $slots = [];
        foreach (Db::all('SELECT s.* FROM start_slots s JOIN starts t ON t.id = s.start_id WHERE t.event_id = ? ORDER BY s.pos', [$ev['id']]) as $s) $slots[$s['start_id']][] = $s;
        $byId = array_column($starts, null, 'id');
        // výsledky jednotlivých rozjížděk z událostí
        $st = [];
        foreach ($starts as $s) $st[$s['id']] = ['at' => null, 'order' => [], 'time' => [], 'status' => [], 'last' => null, 'ces' => -1, 'cer' => -1];
        $events = Db::all('SELECT id, type, at_ms, start_id, entrant_id, data, cursor, device_id FROM events WHERE race_id = ? AND event_id = ? ORDER BY at_ms, cursor', [$race['id'], $ev['id']]);
        // 2.8.17: veřejný pohled jen s potvrzenými výsledky (změny z časomíry po posledním potvrzení se vynechají)
        if ($skip = Confirm::skip($race, $ev, $settings)) $events = array_values(array_filter($events, fn($e) => !isset($skip[$e['id']])));
        $voided = [];
        foreach ($events as $e) if ($e['type'] === 'void') { $d = json_decode($e['data'], true) ?: []; if (!empty($d['ref'])) $voided[$d['ref']] = true; }
        $outcome = [];
        $label = function (?string $id) use ($E): string {
            $r = $E['rows'][$id] ?? null;
            return $r ? trim(($r['bib'] ? $r['bib'] . ' ' : '') . $r['last'] . ' ' . $r['first']) : '?';
        };
        foreach ($events as $e) {
            $id = $e['id'];
            if ($e['type'] === 'void') { $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('ld.voided')]; continue; }
            if (isset($voided[$id])) { $outcome[$id] = ['kind' => 'voided', 'msg' => I18n::t('ld.voided')]; continue; }
            if ($e['type'] === 'confirm') { $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('res.confirmed')]; continue; }
            $sid = (string)$e['start_id'];
            if (!isset($st[$sid])) { $outcome[$id] = ['kind' => 'ignored', 'msg' => I18n::t('heats.no_start')]; continue; }
            $x = &$st[$sid];
            $d = json_decode($e['data'], true) ?: [];
            $ent = $e['entrant_id'];
            $gk = (string)($byId[$sid]['grp'] ?? '');
            $timed = self::cfg($ev, $gk, (bool)($E['groups'][$gk]['para_run'] ?? false))['timed'];
            switch ($e['type']) {
                case 'hstart':
                    if ($x['at'] !== null) { $outcome[$id] = ['kind' => 'ignored', 'msg' => I18n::t('heats.start_dup'), 'check' => true]; break; }
                    $x['at'] = (int)$e['at_ms'];
                    $x['ces'] = self::ce($d);   // 2.9.19: přesnost hodin telefonu se startem (ms, null = neznámá)
                    $x['dev'] = (string)$e['device_id'];
                    $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('heats.started', ['t' => Ld::clock((int)$e['at_ms'])])];
                    break;
                case 'hcancel':
                    $x = ['at' => null, 'order' => [], 'time' => [], 'status' => [], 'last' => null, 'ces' => -1, 'cer' => -1];
                    $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('heats.start_cancelled')];
                    break;
                case 'tap':
                    if (in_array($ent, $x['order'], true)) { $outcome[$id] = ['kind' => 'ignored', 'msg' => I18n::t('heats.tap_dup', ['n' => $label($ent)]), 'check' => true]; break; }
                    unset($x['status'][$ent]);
                    $x['order'][] = $ent;
                    if ($x['cer'] !== null) { $c = ($x['dev'] ?? '') !== '' && $x['dev'] === (string)$e['device_id'] && self::ce($d) !== null ? 0 : self::ce($d); $x['cer'] = $c === null ? null : max($x['cer'], $c); }
                    if ($timed && $x['at'] !== null) $x['time'][$ent] = max(0, (int)$e['at_ms'] - $x['at']);
                    $outcome[$id] = ['kind' => 'tap', 'msg' => I18n::t('heats.tapped', ['p' => count($x['order']), 'n' => $label($ent)]), 'entrant' => $ent];
                    break;
                case 'hstatus':
                    $s2 = (string)($d['status'] ?? '');
                    if ($s2 === '') unset($x['status'][$ent]);
                    else { $x['status'][$ent] = $s2; $x['order'] = array_values(array_filter($x['order'], fn($o) => $o !== $ent)); unset($x['time'][$ent]); }
                    $outcome[$id] = ['kind' => 'ok', 'msg' => $label($ent) . ': ' . ($s2 ?: I18n::t('heats.status_clear'))];
                    break;
                case 'result':
                    $rr = (array)($d['rows'] ?? []);
                    usort($rr, fn($a, $b) => [$a['place'] ?? 999, $a['time'] ?? PHP_INT_MAX] <=> [$b['place'] ?? 999, $b['time'] ?? PHP_INT_MAX]);
                    $x['order'] = []; $x['time'] = []; $x['status'] = [];
                    // 2.9.19: přesnost hodin telefonu s dojezdy (výsledek z administrace = null); start i dojezdy z jednoho telefonu = jedny hodiny
                    $x['cer'] = ($x['dev'] ?? '') !== '' && $x['dev'] === (string)$e['device_id'] && self::ce($d) !== null ? 0 : self::ce($d);
                    foreach ($rr as $r) {
                        $eid = (string)($r['id'] ?? '');
                        if (($r['status'] ?? '') !== '') $x['status'][$eid] = $r['status'];
                        elseif (($r['place'] ?? null) !== null) $x['order'][] = $eid;
                        if (isset($r['time']) && $r['time'] !== null && ($r['status'] ?? '') === '') $x['time'][$eid] = (int)$r['time'];
                        // 2.9.19: telefon s dojezdy start neznal (start z jiného telefonu) – čas = klepnutí − start (oba serverovým časem)
                        elseif ($timed && $x['at'] !== null && isset($r['tap']) && is_numeric($r['tap']) && ($r['status'] ?? '') === '' && ($r['place'] ?? null) !== null)
                            $x['time'][$eid] = max(0, (int)$r['tap'] - $x['at']);
                    }
                    $outcome[$id] = ['kind' => 'ok', 'msg' => I18n::t('heats.result_saved')];
                    break;
                default:
                    $outcome[$id] = ['kind' => 'ignored', 'msg' => ''];
            }
            // 2.9.5: čas posledního zápisu výsledku (tabule „Právě dojeto“ – i rozjížďka zapsaná v administraci bez startu)
            if (in_array($e['type'], ['tap', 'hstatus', 'result'], true)) $x['last'] = max((int)$x['last'], (int)$e['at_ms']);
            unset($x);
        }
        // řádky podle skupin
        $rows = []; $cfgs = [];
        $groups = $E['groups'];
        foreach ($starts as $s) {
            $g = (string)$s['grp'];
            if (!isset($groups[$g])) $groups[$g] = ['key' => $g, 'name' => '?', 'sort' => 999, 'para_run' => false];
            foreach ($slots[$s['id']] ?? [] as $sl) {
                $h = self::row($g, (int)$s['round'], $s['type'], (int)$s['heat'], (int)$sl['pos'], $sl['entrant_id']);
                $h->start_id = $s['id'];
                $rows[$g][] = $h;
            }
        }
        $apply = function (object $h) use ($st) {
            $x = $st[$h->start_id];
            $h->place = null; $h->time = null; $h->status = $x['status'][$h->entry_id] ?? '';
            if ($h->status === '') {
                $i = array_search($h->entry_id, $x['order'], true);
                if ($i !== false) $h->place = $i + 1;
                $h->time = $x['time'][$h->entry_id] ?? null;
            }
        };
        foreach ($rows as $g => $gr) {
            $cfg = $cfgs[$g] = self::cfg($ev, $g, $groups[$g]['para_run']);
            self::$seedTb = null;
            if (!$cfg['timed']) {
                $m = [];
                foreach (self::bySeed(array_map(fn($r) => (object)$r, array_filter($E['rows'], fn($r) => $r['grp'] === $g)), $race['id'] . $ev['id']) as $i => $r) $m[$r->id] = $i;
                self::$seedTb = $m;
            }
            foreach ($gr as $h) $apply($h);
            // lucky losers: dojeté nižší finále → nejlepší do o stupeň vyššího (dokud vyšší nemá výsledek, přepočítává se)
            if ($cfg['ll'] > 0) {
                $fr = array_filter($gr, fn($h) => $h->type === 'final');
                $maxF = $fr ? max(array_map(fn($h) => $h->heat, $fr)) : 0;
                for ($f = $maxF; $f >= 2; $f--) {
                    $lower = array_values(array_filter($rows[$g], fn($h) => $h->type === 'final' && $h->heat === $f));
                    $upper = array_values(array_filter($rows[$g], fn($h) => $h->type === 'final' && $h->heat === $f - 1));
                    if (!$lower || !$upper || array_filter($lower, fn($h) => !self::isDone($h))) continue;
                    $adv = array_values(array_filter($lower, fn($h) => $h->status === '' && $h->place !== null));
                    usort($adv, [self::class, 'byPlaceTime']);
                    $adv = array_slice($adv, 0, $cfg['ll']);
                    $pos = max(array_map(fn($h) => $h->pos, $upper));
                    foreach ($adv as $a) {
                        $a->adv = 'Y';
                        $h = self::row($g, $a->round, 'final', $f - 1, ++$pos, $a->entry_id);
                        $h->start_id = $upper[0]->start_id; $h->ll = true; $h->adv = 'LL';
                        $apply($h);
                        $rows[$g][] = $h;
                    }
                }
            }
            if (!$cfg['points']) {
                $byR = [];
                foreach ($rows[$g] as $h) if ($h->type === 'heat' || $h->type === 'semi') $byR[$h->round][] = $h;
                foreach ($byR as $cur) self::mark($cur, $cfg);
                self::marks($rows[$g], $cfg);
            }
        }
        self::$seedTb = null;
        // výstup
        $outStarts = [];
        foreach ($starts as $s) {
            $g = (string)$s['grp'];
            $hs = array_values(array_filter($rows[$g] ?? [], fn($h) => $h->start_id === $s['id']));
            usort($hs, fn($a, $b) => $a->pos <=> $b->pos);
            $outStarts[] = ['id' => $s['id'], 'grp' => $g, 'grp_name' => $groups[$g]['name'], 'gsort' => $groups[$g]['sort'], 'type' => $s['type'], 'round' => (int)$s['round'], 'heat' => (int)$s['heat'],
                'name' => self::heatName((object)['type' => $s['type'], 'round' => (int)$s['round'], 'heat' => (int)$s['heat']]),
                'at' => $st[$s['id']]['at'], 'last' => $st[$s['id']]['last'], 'timed' => $cfgs[$g]['timed'] ?? true, 'ce' => self::ceOf($st[$s['id']]),
                'done' => $hs && !array_filter($hs, fn($h) => !self::isDone($h)), 'touched' => (bool)array_filter($hs, fn($h) => self::hasResult($h)) || $st[$s['id']]['at'] !== null,
                'rows' => array_map(fn($h) => ['id' => $h->entry_id, 'pos' => $h->pos, 'place' => $h->place, 'time' => $h->time, 'status' => $h->status,
                    'mk' => $h->mk ?? ($h->adv === 'Y' ? 'Y' : ''), 'll' => $h->ll], $hs)];
        }
        usort($outStarts, fn($a, $b) => [self::phase($a), $a['gsort'], $a['type'] === 'final' ? -$a['heat'] : $a['heat']] <=> [self::phase($b), $b['gsort'], $b['type'] === 'final' ? -$b['heat'] : $b['heat']]);
        foreach ($outStarts as $i => &$s) { $s['seq'] = $i + 1; unset($s['gsort']); }
        unset($s);
        $outGroups = [];
        foreach ($groups as $g => $gi) {
            $elig = array_filter($E['rows'], fn($r) => $r['grp'] === $g && $r['ok']);
            $cfg = $cfgs[$g] ?? self::cfg($ev, $g, $gi['para_run']);
            $gr = $rows[$g] ?? [];
            $seeded = [];
            foreach ($gr as $h) $seeded[$h->entry_id] = true;
            $maxR = $gr ? max(array_map(fn($h) => $h->round, $gr)) : 0;
            $cur = array_values(array_filter($gr, fn($h) => $h->round === $maxR));
            $hasFinal = (bool)array_filter($gr, fn($h) => $h->type === 'final');
            $factor = array_map(fn($r) => $r['factor'], $E['rows']);
            $stand = self::standings($gr, $factor);
            $plan = $cfg['plan'];
            $over = (array)((self::format($ev)['groups'] ?? [])[$g] ?? []);
            unset($over['plan']);
            $outGroups[] = ['key' => $g, 'name' => $gi['name'], 'over' => (object)$over, 'n' => count($elig), 'seeded' => count($seeded), 'para_run' => $gi['para_run'],
                'unseeded' => $gr ? array_values(array_diff(array_keys($elig), array_keys($seeded))) : [],
                'cfg' => array_diff_key($cfg, ['plan' => 1]), 'plan' => $plan, 'fits' => $cfg['points'] || !$gr || self::fits($gr, $plan),
                'rounds' => $maxR, 'final' => $hasFinal, 'round_done' => $cur && !array_filter($cur, fn($h) => !self::isDone($h)),
                'can_advance' => $gr && !$hasFinal && !($cur[0]->type === 'run') && !array_filter($cur, fn($h) => !self::isDone($h))
                    && (!$cfg['points'] || max(array_map(fn($h) => $h->heat, $gr)) > 1),
                'touched' => (bool)array_filter($gr, fn($h) => self::hasResult($h)) || (bool)array_filter($gr, fn($h) => $st[$h->start_id]['at'] !== null),
                'standings' => $stand];
        }
        $ents = [];
        foreach ($E['rows'] as $r) $ents[$r['id']] = ['id' => $r['id'], 'bib' => $r['bib'], 'first' => $r['first'], 'last' => $r['last'], 'club' => $r['club'], 'color' => $r['color'], 'cancelled' => $r['cancelled']];
        return ['groups' => $outGroups, 'starts' => $outStarts, 'entrants' => $ents, 'outcome' => $outcome, 'rows' => $rows, 'cfg' => $cfgs];
    }

    // ---------- operace pořadatele ----------

    private static function saveStarts(array $race, array $ev, string $grp, array $rows): int
    {
        $by = [];
        foreach ($rows as $h) $by[$h->round . '|' . $h->heat][] = $h;
        foreach ($by as $hs) {
            $sid = Ulid::new();
            Db::insert('starts', ['id' => $sid, 'race_id' => $race['id'], 'event_id' => $ev['id'], 'grp' => $grp, 'type' => $hs[0]->type,
                'round' => $hs[0]->round, 'heat' => $hs[0]->heat, 'created_at' => time()]);
            foreach ($hs as $h) Db::insert('start_slots', ['start_id' => $sid, 'entrant_id' => $h->entry_id, 'pos' => $h->pos]);
        }
        return count($by);
    }

    private static function deleteStarts(array $ev, string $grp, ?int $fromRound = null): void
    {
        $sql = 'DELETE FROM starts WHERE event_id = ? AND grp = ?'; $p = [$ev['id'], $grp];
        if ($fromRound !== null) { $sql .= ' AND round >= ?'; $p[] = $fromRound; }
        Db::exec($sql, $p);
    }

    private static function storePlan(array $ev, string $grp, ?array $plan): void
    {
        $f = self::format($ev);
        $f['groups'] = (array)($f['groups'] ?? []);
        $g = (array)($f['groups'][$grp] ?? []);
        if ($plan) $g['plan'] = $plan; else unset($g['plan']);
        if ($g) $f['groups'][$grp] = $g; else unset($f['groups'][$grp]);
        Db::update('race_events', ['format' => json_encode($f, JSON_UNESCAPED_UNICODE)], 'id = ?', [$ev['id']]);
    }

    /** Nasazení skupiny (nebo všech): přepíše dosavadní rozjížďky; se zapsanými výsledky jen s $force. @return array{people: int, heats: int} */
    public static function seed(array $race, array $ev, ?string $only, bool $force, bool $all = false): array
    {
        $P = self::project($race, $ev);
        $people = 0; $heats = 0;
        $miss = $all ? [] : Ready::map($race['id']);   // 2.9.89: jen připravení (číslo, zaplaceno, prezentace) – „Nasadit i tak“ = $all
        $skipped = 0;
        foreach ($P['groups'] as $g) {
            if ($only !== null && $g['key'] !== $only) continue;
            if ($g['touched'] && !$force) throw new ApiError('CONFLICT', I18n::t('heats.needs_force', ['g' => $g['name']]));
            self::deleteStarts($ev, $g['key']);
            $ev = Db::one('SELECT * FROM race_events WHERE id = ?', [$ev['id']]);
            self::storePlan($ev, $g['key'], null);
            $ev = Db::one('SELECT * FROM race_events WHERE id = ?', [$ev['id']]);
            $E = self::entrants($race, $ev);
            $okRows = array_filter($E['rows'], fn($r) => $r['grp'] === $g['key'] && $r['ok']);
            $list = array_map(fn($r) => (object)$r, array_values(array_filter($okRows, fn($r) => !isset($miss[$r['id']]))));
            $skipped += count($okRows) - count($list);
            if (!$list) continue;
            $list = self::bySeed($list, $race['id'] . $ev['id']);
            $cfg = self::cfg($ev, $g['key'], $g['para_run']);
            $rows = [];
            if ($cfg['points']) {
                $n = max(1, (int)ceil(count($list) / $cfg['size']));
                foreach (self::pointsRounds($list, $n, $cfg['rounds'], $race['id'] . $g['key']) as $ri => $round)
                    foreach ($round as $hi => $heat) foreach ($heat as $pi => $r) $rows[] = self::row($g['key'], $ri + 1, $cfg['run'] ? 'run' : 'pts', $hi + 1, $pi + 1, $r->id);
            } else {
                $plan = self::choose(count($list), $cfg);
                if (!$plan) continue;
                self::storePlan($ev, $g['key'], $plan);
                $ev = Db::one('SELECT * FROM race_events WHERE id = ?', [$ev['id']]);
                if (!$plan['rounds']) foreach ($list as $pi => $r) $rows[] = self::row($g['key'], 1, 'final', 1, $pi + 1, $r->id);
                else {
                    $r0 = $plan['rounds'][0];
                    foreach (self::snake($list, count($r0['heats'])) as $hi => $heat) foreach ($heat as $pi => $r) $rows[] = self::row($g['key'], 1, $r0['type'], $hi + 1, $pi + 1, $r->id);
                }
            }
            $heats += self::saveStarts($race, $ev, $g['key'], $rows);
            $people += count($list);
        }
        return ['people' => $people, 'heats' => $heats, 'skipped' => $skipped];
    }

    /** 2.9.89: nepřipravení závodníci disciplíny (před nasazením): id, číslo, jméno, skupina, co chybí. */
    public static function notReady(array $race, array $ev, ?string $only): array
    {
        $miss = Ready::map($race['id']);
        if (!$miss) return [];
        $E = self::entrants($race, $ev);
        $out = [];
        foreach ($E['rows'] as $r) if ($r['ok'] && isset($miss[$r['id']]) && ($only === null || $r['grp'] === $only))
            $out[] = ['id' => $r['id'], 'bib' => $r['bib'], 'name' => trim($r['last'] . ' ' . $r['first']), 'grp' => $E['groups'][$r['grp']]['name'] ?? '', 'miss' => $miss[$r['id']]];
        return $out;
    }

    /** Další kolo skupiny podle plánu (formát A) nebo finále podle bodů (formát B). @return string zpráva */
    public static function advance(array $race, array $ev, string $grp): string
    {
        $P = self::project($race, $ev);
        $g = null;
        foreach ($P['groups'] as $x) if ($x['key'] === $grp) $g = $x;
        if (!$g || !$g['rounds']) throw ApiError::of('VALIDATION', 'heats.not_seeded');
        if ($g['final']) throw ApiError::of('VALIDATION', 'heats.final_exists');
        $rows = $P['rows'][$grp];
        $cfg = $P['cfg'][$grp];
        if ($rows[0]->type === 'run') throw ApiError::of('VALIDATION', 'heats.run_no_advance');
        $round = max(array_map(fn($h) => $h->round, $rows));
        $cur = array_values(array_filter($rows, fn($h) => $h->round === $round));
        if ($cfg['points']) $cur = array_values(array_filter($rows, fn($h) => $h->type === 'pts'));
        $missing = array_filter($cur, fn($h) => !self::isDone($h));
        if ($missing) throw new ApiError('VALIDATION', I18n::t('heats.missing', ['n' => count($missing)]));
        $new = [];
        if ($cfg['points']) {
            if (max(array_map(fn($h) => $h->heat, $rows)) === 1) throw ApiError::of('VALIDATION', 'heats.single');
            $table = self::pointsTable($rows);
            $order = array_map(fn($x) => $x->last, array_filter($table['list'], fn($x) => !$x->out));
            $finals = self::splitFinals($order, $cfg['fsize'], $cfg['finals'], $cfg['ll']);
            foreach ($finals as $fi => $list) foreach (array_values($list) as $pi => $h) $new[] = self::row($grp, $round + 1, 'final', $fi + 1, $pi + 1, $h->entry_id);
            self::saveStarts($race, $ev, $grp, $new);
            return I18n::t('heats.adv_finals', ['g' => $g['name'], 'f' => count($finals)]);
        }
        $plan = $cfg['plan'];
        if (!$plan || !self::fits($rows, $plan)) throw ApiError::of('VALIDATION', 'heats.refit');
        $R = count($plan['rounds']);
        $timed = $cfg['timed'];
        $heatOf = [];
        foreach ($cur as $h) $heatOf[$h->entry_id] = $h->heat;
        if ($round < $R) {
            $st = $plan['rounds'][$round - 1];
            $nx = $plan['rounds'][$round];
            $adv = self::qualifiers($cur, $st['Q'], $st['q'], $timed);
            if (!$adv) throw ApiError::of('VALIDATION', 'heats.nobody');
            $h = count($nx['heats']);
            while ($h > 1 && count($adv) / $h < 2) $h--;
            $type = $h === 1 ? 'final' : $nx['type'];
            foreach (self::seedAvoid($adv, $h, $heatOf) as $hi => $heat) foreach ($heat as $pi => $x) $new[] = self::row($grp, $round + 1, $type, $hi + 1, $pi + 1, $x->entry_id);
            self::saveStarts($race, $ev, $grp, $new);
            return I18n::t($type === 'final' ? 'heats.adv_final1' : 'heats.adv_round', ['g' => $g['name'], 'n' => count($adv), 'h' => $h]);
        }
        $finals = self::finals($cur, $plan, $timed);
        if (!$finals) throw ApiError::of('VALIDATION', 'heats.nobody');
        foreach ($finals as $fi => $list) foreach (array_values($list) as $pi => $x) $new[] = self::row($grp, $round + 1, 'final', $fi + 1, $pi + 1, $x->entry_id);
        self::saveStarts($race, $ev, $grp, $new);
        return I18n::t('heats.adv_finals', ['g' => $g['name'], 'f' => count($finals)]);
    }

    /** Smaže poslední nasazené kolo skupiny (ne 1. kolo; bez výsledků, jinak s $force). */
    public static function undoRound(array $race, array $ev, string $grp, bool $force): string
    {
        $P = self::project($race, $ev);
        $rows = $P['rows'][$grp] ?? [];
        if (!$rows) throw ApiError::of('VALIDATION', 'heats.not_seeded');
        $round = max(array_map(fn($h) => $h->round, $rows));
        if ($round === 1 || ($rows[0]->type === 'pts' && !array_filter($rows, fn($h) => $h->type === 'final')) || $rows[0]->type === 'run') throw ApiError::of('VALIDATION', 'heats.undo_first');
        $last = array_filter($rows, fn($h) => $h->round === $round);
        if (array_filter($last, fn($h) => self::hasResult($h)) && !$force) throw new ApiError('CONFLICT', I18n::t('heats.undo_results'));
        self::deleteStarts($ev, $grp, $round);
        return I18n::t('heats.undone', ['r' => $round]);
    }

    /** Přesun závodníka do jiné rozjížďky téhož kola skupiny (obě bez výsledků a bez startu). Ve zdrojové se dráhy přečíslují. */
    public static function move(array $race, array $ev, string $entryId, string $toStart): string
    {
        $P = self::project($race, $ev);
        $by = array_column($P['starts'], null, 'id');
        $to = $by[$toStart] ?? throw ApiError::of('VALIDATION', 'heats.bad_start');
        $from = null;
        foreach ($P['starts'] as $s) if ($s['grp'] === $to['grp'] && $s['round'] === $to['round'] && in_array($entryId, array_column($s['rows'], 'id'), true)) $from = $s;
        if (!$from) throw ApiError::of('VALIDATION', 'heats.move_none');
        if ($from['id'] === $to['id']) throw ApiError::of('VALIDATION', 'heats.move_same');
        if ($from['touched'] || $to['touched']) throw ApiError::of('VALIDATION', 'heats.move_results');
        $pos = (int)Db::val('SELECT COALESCE(MAX(pos), 0) + 1 FROM start_slots WHERE start_id = ?', [$to['id']]);
        Db::exec('UPDATE start_slots SET start_id = ?, pos = ? WHERE start_id = ? AND entrant_id = ?', [$to['id'], $pos, $from['id'], $entryId]);
        $i = 0;
        foreach (Db::all('SELECT entrant_id FROM start_slots WHERE start_id = ? ORDER BY pos', [$from['id']]) as $r)
            Db::exec('UPDATE start_slots SET pos = ? WHERE start_id = ? AND entrant_id = ?', [++$i, $from['id'], $r['entrant_id']]);
        return I18n::t('heats.moved', ['a' => $from['name'], 'b' => $to['name']]);
    }

    /**
     * Možnosti dodatečného zařazení nenasazeného závodníka: formát A – rozjížďka 1. kola (dokud skupina nemá další kolo),
     * bodovaná kola a para jízdy – rozjížďka v každém kole (dokud žádné kolo nemá výsledky). @return array{grp: string, rounds: list<array>, blocked: string}
     */
    public static function addOptions(array $race, array $ev, string $entryId): array
    {
        $P = self::project($race, $ev);
        $g = null;
        foreach ($P['groups'] as $x) if (in_array($entryId, $x['unseeded'], true)) $g = $x;
        if (!$g) throw ApiError::of('VALIDATION', 'heats.add_none');
        $starts = array_values(array_filter($P['starts'], fn($s) => $s['grp'] === $g['key']));
        $out = ['grp' => $g['key'], 'rounds' => [], 'blocked' => ''];
        $byR = [];
        foreach ($starts as $s) $byR[$s['round']][] = $s;
        ksort($byR);
        if ($g['cfg']['points']) {
            if (array_filter($starts, fn($s) => $s['touched'] && $s['type'] !== 'final')) { $out['blocked'] = I18n::t('heats.add_blocked_pts'); return $out; }
            $met = [];
            foreach ($byR as $r => $list) {
                $list = array_values(array_filter($list, fn($s) => $s['type'] !== 'final'));
                if (!$list) continue;
                usort($list, fn($a, $b) => [count($a['rows']), count(array_intersect(array_column($a['rows'], 'id'), array_keys($met)))] <=> [count($b['rows']), count(array_intersect(array_column($b['rows'], 'id'), array_keys($met)))]);
                foreach ($list[0]['rows'] as $x) $met[$x['id']] = true;
                $out['rounds'][] = ['round' => $r, 'suggest' => $list[0]['id'], 'heats' => array_map(fn($s) => ['id' => $s['id'], 'name' => $s['name'], 'n' => count($s['rows']), 'touched' => $s['touched']], $byR[$r])];
            }
            return $out;
        }
        if (count($byR) > 1) { $out['blocked'] = I18n::t('heats.add_blocked_round'); return $out; }
        $list = $byR[array_key_first($byR)] ?? [];
        $free = array_values(array_filter($list, fn($s) => !$s['touched']));
        if (!$free) { $out['blocked'] = I18n::t('heats.add_blocked_done'); return $out; }
        usort($free, fn($a, $b) => count($a['rows']) <=> count($b['rows']));
        $out['rounds'][] = ['round' => (int)array_key_first($byR), 'suggest' => $free[0]['id'],
            'heats' => array_map(fn($s) => ['id' => $s['id'], 'name' => $s['name'], 'n' => count($s['rows']), 'touched' => $s['touched']], $list)];
        return $out;
    }

    /** Dodatečné zařazení: jedna rozjížďka za každé kolo z addOptions, na konec (další dráha). */
    public static function add(array $race, array $ev, string $entryId, array $startIds): string
    {
        $o = self::addOptions($race, $ev, $entryId);
        if ($o['blocked']) throw new ApiError('VALIDATION', $o['blocked']);
        $names = [];
        foreach ($o['rounds'] as $r) {
            $pick = null;
            foreach ($r['heats'] as $h) if (in_array($h['id'], $startIds, true)) $pick = $h;
            if (!$pick) throw ApiError::of('VALIDATION', 'heats.add_pick');
            if ($pick['touched']) throw ApiError::of('VALIDATION', 'heats.move_results');
            $pos = (int)Db::val('SELECT COALESCE(MAX(pos), 0) + 1 FROM start_slots WHERE start_id = ?', [$pick['id']]);
            Db::insert('start_slots', ['start_id' => $pick['id'], 'entrant_id' => $entryId, 'pos' => $pos]);
            $names[] = $pick['name'];
        }
        return I18n::t('heats.added', ['h' => implode(', ', $names)]);
    }
}
