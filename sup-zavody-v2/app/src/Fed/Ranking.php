<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Api\ApiError;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Domain\Clubs;

/**
 * Ranking (převzato z 0.21.x beze změny pravidel) – počítá se z výsledků závodů zařazených do rankingu (races.rank_on) za posledních N týdnů
 * (výchozí 52). Body za umístění ve skupině podle bodovacího systému seriálu, ze kterého se bere hodnota závodu (jinak výchozí systém), z hodnoty
 * závodu = body vítěze: rank_open pro Open, Děti a Prone, rank_sport pro Sport a ParaSup. Sčítá se N nejlepších bodových zisků (výchozí 6,
 * 0 = všechny); jen konečné skupiny, DNF / DSQ / DNS = 0.
 *
 * Tabulky: Muži, Ženy (Open), Chlapci, Dívky (Děti), Sport – muži / ženy (Sport + ParaSup), Prone – muži / ženy (prone bez ohledu na kategorii).
 * Kdo nemá body a má počáteční ranking (persons.rank_open / rank_kids), zařadí se za závodníky s body (pozice = počet s body + počáteční ranking).
 * Pro nasazení závodu se ranking „zmrazí“ k datu závodu: počítá se jen ze závodů, které začaly před ním.
 */
final class Ranking
{
    public const TABLES = ['Muži', 'Ženy', 'Chlapci', 'Dívky', 'Sport – muži', 'Sport – ženy', 'Prone – muži', 'Prone – ženy'];
    public const SUP = ['L', 'T', 'S'];
    public const PRONE = ['PL', 'PT', 'PS'];
    public const DEF_OPEN = 1000;
    public const DEF_SPORT = 250;

    private static array $mem = [];

    public static function reset(): void { self::$mem = []; }

    private static function cfg(): array { return (array)Config::get('fed', []); }

    /** Počet nejlepších bodových zisků, které se sčítají (výchozí 6; 0 = všechny). */
    public static function best(): int
    {
        $v = self::cfg()['rank_best'] ?? null;
        return $v === null || !is_numeric($v) ? 6 : max(0, min(999, (int)$v));
    }

    public static function weeks(): int
    {
        $w = (int)(self::cfg()['rank_weeks'] ?? 52);
        return $w >= 1 && $w <= 520 ? $w : 52;
    }

    /** Tabulka rankingu pro výsledek / přihlášku. '' = nepočítá se. */
    public static function table(string $cat, string $gender, bool $prone): string
    {
        if (!in_array($gender, ['M', 'F'], true) || (!in_array($cat, Source::CATEGORIES, true) && !($prone && $cat === 'Prone'))) return '';
        $m = $gender === 'M';
        if ($prone) return $m ? 'Prone – muži' : 'Prone – ženy';
        if ($cat === 'Děti') return $m ? 'Chlapci' : 'Dívky';
        if ($cat === 'Sport' || $cat === 'ParaSup') return $m ? 'Sport – muži' : 'Sport – ženy';
        return $m ? 'Muži' : 'Ženy';
    }

    /** Seriál, ze kterého se bere hodnota závodu: vybraný (races.rank_series), jinak hlavní. SQL pro JOIN na alias r. */
    public const SERIES_JOIN = 'LEFT JOIN series_races rs ON rs.race_id = r.id AND rs.series_id = COALESCE((SELECT sr1.series_id FROM series_races sr1 WHERE sr1.race_id = r.id AND sr1.series_id = r.rank_series),
        (SELECT sr2.series_id FROM series_races sr2 JOIN series s2 ON s2.id = sr2.series_id WHERE sr2.race_id = r.id ORDER BY s2.main DESC, s2.year DESC, s2.name, s2.id LIMIT 1))';
    public const SERIES_COLS = 'rs.series_id AS s_id, rs.open AS s_open, rs.sport AS s_sport, rs.value_mode AS s_mode';

    /**
     * Hodnoty závodu pro ranking: {open, sport, fq: výpočet|null, oo: vlastní hodnota Open, os: vlastní Sport}.
     * Vlastní hodnota má přednost; pak seriál hodnoty (pevně nebo podle kvality pole); pak výchozí 1000 / 250.
     */
    public static function raceValues(array $race): array
    {
        $def = [self::DEF_OPEN, self::DEF_SPORT];
        $oo = (int)($race['rank_open'] ?? 0); $os = (int)($race['rank_sport'] ?? 0);
        $fq = null;
        if (($race['rank_mode'] ?? '') === 'field') {
            $oo = $os = 0;
            $fq = FieldQuality::calc($race, '');
        } elseif (($race['s_mode'] ?? '') === 'field' && !empty($race['s_id']) && (!$oo || !$os)) $fq = FieldQuality::calc($race, (string)$race['s_id']);
        $o = $fq ? $fq['open'] : (int)($race['s_open'] ?? 0);
        $sp = $fq ? $fq['sport'] : (int)($race['s_sport'] ?? 0);
        return ['open' => $oo ?: $o ?: $def[0], 'sport' => $os ?: $sp ?: $def[1], 'fq' => $fq, 'oo' => $oo, 'os' => $os];
    }

    /** Body vítěze závodu pro tabulku rankingu (vzorec po tabulkách, jinak hodnota Open / Sport). */
    public static function tableValue(array $vals, string $table): int
    {
        $sport = str_starts_with($table, 'Sport');
        if ($vals['fq'] && !($sport ? $vals['os'] : $vals['oo'])) return FieldQuality::value($vals['fq'], $table);
        return $sport ? $vals['sport'] : $vals['open'];
    }

    /** Začátek období (první den, který se ještě počítá) pro referenční datum. */
    public static function from(string $ref): string
    {
        return date('Y-m-d', strtotime($ref . ' -' . (self::weeks() * 7 - 1) . ' days'));
    }

    private static function races(string $ref, bool $freeze): array
    {
        return Db::all('SELECT r.*, ' . self::SERIES_COLS . ' FROM races r ' . self::SERIES_JOIN . '
            WHERE r.rank_on = 1 AND r.date_from ' . ($freeze ? '<' : '<=') . ' ? AND COALESCE(r.date_to, r.date_from) >= ? ORDER BY r.date_from, r.id', [$ref, self::from($ref)]);
    }

    private static function sig(string $ref, bool $freeze, array $races): string
    {
        $base = Db::one('SELECT COUNT(*) n, COALESCE(SUM(COALESCE(rank_open, 0) * 3 + COALESCE(rank_kids, 0) * 7), 0) s FROM persons WHERE rank_open IS NOT NULL OR rank_kids IS NOT NULL');
        $r = array_map(fn($x) => [$x['id'], $x['date_from'], $x['date_to'], $x['status'], $x['rank_open'], $x['rank_sport'], $x['s_id'], $x['s_open'], $x['s_sport'], Source::rev($x), $x['updated_at'], $x['rank_mode'],
            ($x['s_mode'] ?? '') === 'field' || $x['rank_mode'] === 'field' ? (self::raceValues($x)['fq']['vals'] ?? []) : null], $races);
        return md5(json_encode([$ref, $freeze, self::weeks(), self::best(), $r, $base, People::sig(), PointSystems::sig(), self::cfg()['rank_fq'] ?? null,
            Db::all('SELECT id, point_system_id FROM series ORDER BY id'), APP_VERSION]));
    }

    /**
     * Ranking k datu. $ref = null → dnes (včetně závodů, které dnes začaly); jinak zmrazený k datu závodu (jen závody, které začaly před ním).
     * $freeze = false s datem = ranking „k datu“, jako by byl ten den dnes.
     */
    public static function compute(?string $ref = null, ?bool $freeze = null): array
    {
        $freeze ??= $ref !== null;
        $ref ??= date('Y-m-d');
        FieldQuality::enter();
        try {
            $races = self::races($ref, $freeze);
            $sig = self::sig($ref, $freeze, $races);
            $k = ($freeze ? 'z' : 'd') . $ref;
            if (isset(self::$mem[$k]) && self::$mem[$k]['sig'] === $sig) return self::$mem[$k];
            $file = DATA_DIR . '/cache/ranking-' . $k . '.json';
            if (is_file($file)) {
                $c = json_decode((string)@file_get_contents($file), true);
                if (is_array($c) && ($c['sig'] ?? '') === $sig) return self::$mem[$k] = $c;
            }
            $data = ['sig' => $sig] + self::build($ref, $races);
            if (!is_dir(dirname($file))) @mkdir(dirname($file), 0770, true);
            @file_put_contents($file . '.tmp', json_encode($data, JSON_UNESCAPED_UNICODE));
            @rename($file . '.tmp', $file);
            return self::$mem[$k] = $data;
        } finally { FieldQuality::leave(); }
    }

    private static function build(string $ref, array $races): array
    {
        $items = []; $pubs = []; $rlist = [];
        foreach ($races as $race) {
            $vals = self::raceValues($race);
            $psys = $race['s_id'] !== null ? PointSystems::ofSeries((string)$race['s_id']) : null;
            $rlist[] = ['id' => $race['id'], 'name' => $race['name'], 'slug' => $race['slug'], 'date' => $race['date_from'], 'ext' => (int)$race['external'] === 1,
                'open' => $vals['open'], 'sport' => $vals['sport'], 'fq' => $vals['fq'] !== null];
            try { [$res] = Source::results($race); } catch (\Throwable) { continue; }
            foreach ($res as $disc => $groups) {
                $prone = in_array($disc, self::PRONE, true);
                if (!$prone && !in_array($disc, self::SUP, true)) continue;
                foreach ($groups as $grp => $list) {
                    [$cat, $cls] = array_pad(explode(' – ', $grp), 2, '');
                    $gender = in_array($cls, ['Muži', 'Chlapci'], true) ? 'M' : (in_array($cls, ['Ženy', 'Dívky'], true) ? 'F' : '');
                    $table = self::table($cat, $gender, $prone);
                    if ($table === '') continue;
                    $value = self::tableValue($vals, $table);
                    foreach ($list as $x) {
                        if ($x['pub']) $pubs[$x['pid']] = true;
                        $pts = $x['place'] > 0 ? PointSystems::pts($psys, (int)$x['place'], $value) : 0;
                        if ($pts <= 0) continue;
                        $items[] = ['key' => $x['pid'], 't' => $table, 'r' => $race['id'], 'd' => $disc, 'pl' => (int)$x['place'], 'v' => $pts];
                    }
                }
            }
        }
        // počáteční ranking (dřívější registr)
        $base = [];
        foreach (Db::all('SELECT id, gender, consent_publish, rank_open, rank_kids FROM persons WHERE rank_open IS NOT NULL OR rank_kids IS NOT NULL') as $p) {
            if ((int)$p['consent_publish']) $pubs[$p['id']] = true;
            foreach (['rank_open' => 'Open', 'rank_kids' => 'Děti'] as $f => $cat) {
                if ($p[$f] === null || (int)$p[$f] < 1) continue;
                $t = self::table($cat, (string)$p['gender'], false);
                if ($t !== '') $base[] = ['key' => $p['id'], 't' => $t, 'b' => (int)$p[$f]];
            }
        }
        $canon = People::canon();
        $map = []; $who = [];
        foreach (array_unique(array_merge(array_column($items, 'key'), array_column($base, 'key'))) as $key) {
            $c = $canon($key);
            if ($c !== $key) $map[$key] = $c;
            $d = People::get($c) ?? People::get($key) ?? ['name' => '?', 'club' => '', 'nat' => '', 'year' => null, 'member' => ''];
            $who[$c] ??= ['name' => $d['name'], 'club' => $d['club'], 'nat' => $d['nat'], 'year' => $d['year'], 'member' => $d['member'], 'pub' => false];
            if (isset($pubs[$key])) $who[$c]['pub'] = true;
        }

        $T = array_fill_keys(self::TABLES, []);
        foreach ($items as $i) {
            $c = $canon($i['key']);
            $row = &$T[$i['t']][$c];
            $row ??= ['p' => $c, 'pts' => 0, 'best' => 0, 'n' => 0, 'd' => [], 'res' => [], 'base' => null];
            $row['pts'] += $i['v']; $row['n']++; $row['best'] = max($row['best'], $i['v']);
            $row['res'][] = ['r' => $i['r'], 'd' => $i['d'], 'pl' => $i['pl'], 'v' => $i['v']];
            unset($row);
        }
        $N = self::best();
        $rord = array_flip(array_column($rlist, 'id'));
        foreach ($T as &$rows) foreach ($rows as &$row) {
            usort($row['res'], fn($a, $b) => $b['v'] <=> $a['v'] ?: ($rord[$a['r']] ?? 0) <=> ($rord[$b['r']] ?? 0));
            $row['all'] = $row['pts']; $row['pts'] = 0; $row['d'] = [];
            foreach ($row['res'] as $k => &$x) {
                $x['c'] = $N === 0 || $k < $N ? 1 : 0;
                if ($x['c']) { $row['pts'] += $x['v']; $row['d'][$x['d']] = ($row['d'][$x['d']] ?? 0) + $x['v']; }
            }
            unset($x);
        }
        unset($rows, $row);
        foreach ($base as $b) {
            $c = $canon($b['key']);
            if (isset($T[$b['t']][$c])) { $T[$b['t']][$c]['base'] ??= $b['b']; continue; }
            $T[$b['t']][$c] = ['p' => $c, 'pts' => 0, 'best' => 0, 'n' => 0, 'd' => [], 'res' => [], 'base' => $b['b']];
        }
        $tables = [];
        foreach ($T as $name => $rows) {
            $withPts = array_values(array_filter($rows, fn($r) => $r['pts'] > 0));
            $baseOnly = array_values(array_filter($rows, fn($r) => $r['pts'] <= 0));
            $nm = fn($r) => Clubs::norm($who[$r['p']]['name'] ?? '');
            usort($withPts, fn($a, $b) => [$b['pts'], $b['best'], $b['n'], $nm($a)] <=> [$a['pts'], $a['best'], $a['n'], $nm($b)]);
            usort($baseOnly, fn($a, $b) => [$a['base'], $nm($a)] <=> [$b['base'], $nm($b)]);
            $out = []; $rank = 0; $n = count($withPts);
            foreach ($withPts as $i => $r) {
                if ($i === 0 || $r['pts'] !== $withPts[$i - 1]['pts'] || $r['best'] !== $withPts[$i - 1]['best']) $rank = $i + 1;
                $out[] = self::row($r, $who, $rank, $i + 1);
            }
            foreach ($baseOnly as $r) $out[] = self::row($r, $who, $n + $r['base'], $n + $r['base']);
            $tables[$name] = $out;
        }
        return ['ref' => $ref, 'from' => self::from($ref), 'weeks' => self::weeks(), 'best' => $N, 'races' => $rlist, 'tables' => $tables, 'map' => (object)$map];
    }

    private static function row(array $r, array $who, int $rank, int $pos): array
    {
        $o = $who[$r['p']] ?? ['name' => '?', 'club' => '', 'nat' => '', 'year' => null, 'member' => '', 'pub' => false];
        return ['rank' => $rank, 'pos' => $pos, 'p' => $r['p'], 'name' => People::label($r['p'], $o['name']), 'club' => $o['club'], 'nat' => $o['nat'] !== '' ? $o['nat'] : People::nat(),
            'year' => $o['year'] === null ? null : (int)$o['year'], 'member' => $o['member'], 'pub' => (bool)$o['pub'],
            'pts' => $r['pts'], 'all' => $r['all'] ?? $r['pts'], 'n' => $r['n'], 'd' => (object)$r['d'], 'base' => $r['base'], 'res' => $r['res']];
    }

    /**
     * Pozice osoby v rankingu (SUP nebo Prone tabulka) pro přihlášku. null = bez rankingu.
     * Do dne závodu dnešní ranking, v den závodu a potom zmrazený k datu závodu.
     */
    public static function position(string $personId, string $cat, string $gender, array $race, bool $prone): ?int
    {
        $t = self::table($cat, $gender, $prone);
        if ($t === '') return null;
        $R = (string)$race['date_from'] > date('Y-m-d') ? self::compute() : self::compute((string)$race['date_from']);
        $idx = self::$mem['pos:' . $R['sig']] ??= self::index($R);
        $map = (array)$R['map'];
        return $idx[$t][$map[$personId] ?? $personId] ?? null;
    }

    private static function index(array $R): array
    {
        $out = [];
        foreach ($R['tables'] as $t => $rows) foreach ($rows as $r) $out[$t][$r['p']] = (int)$r['pos'];
        return $out;
    }

    /** Datum zobrazení rankingu (RRRR-MM-DD, nejvýš dnes); prázdné nebo dnešní = null. */
    public static function dateArg(string $d): ?string
    {
        $d = trim($d);
        if ($d === '') return null;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !strtotime($d)) throw new ApiError('VALIDATION', 'Neplatné datum rankingu.', ['date' => 'Neplatné datum.']);
        if ($d >= date('Y-m-d')) return null;
        if ($d < '2000-01-01') throw new ApiError('VALIDATION', 'Ranking jde zobrazit nejdříve k 1. 1. 2000.', ['date' => 'Nejdříve 1. 1. 2000.']);
        return $d;
    }

    /** Ranking k datu (null = dnes) – jako by byl ten den dnes. */
    public static function at(?string $date): array
    {
        return $date === null ? self::compute() : self::compute($date, false);
    }

    /**
     * Filtr podle státní příslušnosti: tabulky jen se závodníky daného státu, `nrank` = pořadí ve státě.
     * @return array{0: array<string, list<array>>, 1: list<array{nat: string, n: int}>}
     */
    public static function filterNat(array $tables, string $nat, ?callable $visible = null): array
    {
        $visible ??= fn($r) => (string)$r['nat'];
        $cnt = [];
        foreach ($tables as $rows) foreach ($rows as $r) { $n = $visible($r); if ($n !== '') $cnt[$n] = ($cnt[$n] ?? 0) + 1; }
        arsort($cnt);
        $nats = array_map(fn($k, $v) => ['nat' => (string)$k, 'n' => $v], array_keys($cnt), $cnt);
        if ($nat !== '' && !isset($cnt[$nat])) $nats[] = ['nat' => $nat, 'n' => 0];
        if ($nat === '') return [$tables, $nats];
        $out = [];
        foreach ($tables as $t => $rows) {
            $f = []; $prev = null; $nr = 0;
            foreach ($rows as $r) {
                if ($visible($r) !== $nat) continue;
                $i = count($f) + 1;
                if ($prev === null || $r['rank'] !== $prev) $nr = $i;
                $prev = $r['rank'];
                $f[] = $r + ['nrank' => $nr];
            }
            $out[$t] = $f;
        }
        return [$out, $nats];
    }

    /** Veřejná podoba: bez ročníků, členských čísel a klíčů osob; bez souhlasu se zveřejněním jen „jméno nezveřejněno“ (name null). */
    public static function publicView(array $R): array
    {
        $tables = [];
        foreach ($R['tables'] as $t => $rows) {
            $tables[] = ['name' => $t, 'rows' => array_map(fn($r) => ['rank' => $r['rank'], 'name' => $r['pub'] ? $r['name'] : null, 'prof' => $r['pub'] ? Profiles::linkOf((string)$r['p']) : '', 'club' => $r['pub'] ? $r['club'] : '',
                'nat' => $r['pub'] ? $r['nat'] : '', 'pts' => $r['pts'], 'd' => $r['d'], 'base' => $r['base'] !== null && !$r['pts'], 'res' => $r['res']], $rows)];
        }
        return ['ref' => $R['ref'], 'from' => $R['from'], 'weeks' => $R['weeks'], 'best' => $R['best'] ?? 6, 'races' => $R['races'], 'tables' => $tables];
    }
}
