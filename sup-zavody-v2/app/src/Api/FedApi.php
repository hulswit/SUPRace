<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Ulid;
use Sup\Domain\Races;
use Sup\Domain\Clubs;
use Sup\Fed\Calendar;
use Sup\Fed\ExtImport;
use Sup\Fed\FieldQuality;
use Sup\Fed\Parse;
use Sup\Fed\People;
use Sup\Fed\PointSystems;
use Sup\Fed\Ranking;
use Sup\Fed\Seeding;
use Sup\Fed\Series;
use Sup\Fed\Source;
use Sup\Ops\Sheet;
use Sup\Ops\Xlsx;

/**
 * Federace (správce): rozcestník s úkoly, kalendář, seriály (zařazení závodů, body vítěze, přepočet, spojení osob, export),
 * bodovací systémy, ranking (zařazení a hodnota závodů, nastavení, export) a závody mimo aplikaci (údaje, import výsledků s náhledem).
 * Veřejně: kalendář, seriál, ranking, výsledky závodu mimo aplikaci – bez ročníků a kontaktů, bez souhlasu jen „Jméno nezveřejněno“.
 */
final class FedApi
{
    private const FQ = '{ top: number; exp: number; open: number[]; kids: number[]; sport: number[] }';
    private const RULES = '{ disc: number; all: number; min: number; para: boolean; open: number; sport: number; fq: ' . self::FQ . ' }';
    private const LABEL = '{ id: string; slug: string; name: string; year: number; short: string; main: boolean; final: boolean; pts: number; sport: number; fq: boolean; est: boolean }';
    private const RES = '{ r: string; d: string; v: number; pl: number; c: number }';
    private const TROW = '{ rank: number; p?: string; prof?: string; name: string | null; club: string; year?: number | null; nat: string; member?: string; pub?: boolean; sport?: boolean; sum: number; res: ' . self::RES . '[] }';
    private const TABLE = '{ pool: string; disc: string; cls: string; base: string; n: number; rows: ' . self::TROW . '[] }';
    private const FQV = '{ date: string | null; est: boolean; top: number; exp: number; open: number; sport: number; tables: { table: string; n: number; v: number; sum?: number; ref?: number; x?: number; base?: number; bonus?: number; cap?: number; top?: { name: string; pub: boolean; no: number | null; pts: number }[] }[] }';
    private const SRACE = '{ id: string; slug: string; name: string; date_from: string; date_to: string; place: string; status: string; final: boolean; open: number; sport: number; external: boolean; mode: string; fq: ' . self::FQV . ' | null; para_conflict: boolean; st: Record<string, string>; results: number; imported: number; also: { slug: string; name: string; short: string; main: boolean; final: boolean; pts: number }[] }';
    private const SDATA = '{ series: { id: string; slug: string; name: string; year: number; status: string; rules: ' . self::RULES . '; short: string; main: boolean; points: { id: string; name: string; kind: string } | null; recalc_at: number | null }; races: ' . self::SRACE . '[]; tables: ' . self::TABLE . '[]; subs: string[] }';
    private const PSV = '{ id: string; name: string; descr: string; kind: string; default: boolean; tail: string; row: number[]; ref: number | null; values: number[]; places: number; sample: { value: number; pts: number[] }[]; series: { id: string; name: string; year: number; status: string }[]; locked: boolean; builtin: boolean }';
    private const RROW = '{ rank: number; pos?: number; p?: string; prof?: string; name: string | null; club: string; nat: string; year?: number | null; member?: string; pub?: boolean; pts: number; all?: number; n?: number; d: Record<string, number>; base: number | null | boolean; res: { r: string; d: string; pl: number; v: number; c: number }[]; nrank?: number }';
    private const CAL = '{ id: string; slug: string; name: string; name_en: string | null; date_from: string; date_to: string; place: string; country: string; status: string; external: boolean; hidden: boolean; desc: string; web: string; discs: string[]; reg: { open: boolean; until: string } | null; count: number; results: boolean; cups: { id: string; slug: string; name: string; year: number; short: string; main: boolean; final: boolean; pts: number; sport: number; fq: boolean; est: boolean; fqt: { table: string; n: number; v: number }[] }[]; organizers?: string[] }';
    private const EXTROW = '{ id: string; disc: string; group: string; place: number | null; status: string; name: string; year: number | null; club: string; member: string; nat: string; time: string; person_id: string | null }';
    private const PREV = '{ line: number; err: string; disc: string; group: string; place: number | null; status: string; time: string; name: string; year: string; club: string; mem: string; nat: string; reg: { st: string; pid?: string; name?: string; year?: number | null; club?: string; m?: string; picked?: boolean; cands?: { pid: string; name: string; year: number | null; club: string; m: string; why: string }[] } | null; pts: { s: string; v: number; note: string }[] }';

    private static function actor(): string
    {
        $u = Auth::user();
        return $u ? trim(($u['name'] ?? '') . ' <' . ($u['email'] ?? '') . '>') : 'sys';
    }

    private static function cfg(): array { return (array)Config::get('fed', []); }

    private static function slug(string $table, string $text): string
    {
        $base = trim((string)preg_replace('/[^a-z0-9]+/', '-', Parse::norm($text)), '-') ?: 'serial';
        $base = substr($base, 0, 60);
        $s = $base;
        for ($i = 2; Db::val("SELECT 1 FROM $table WHERE slug = ?", [$s]); $i++) $s = $base . '-' . $i;
        return $s;
    }

    private static function race(string $id): array { return Db::one('SELECT * FROM races WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND'); }

    private static function extRace(string $id): array
    {
        $r = self::race($id);
        if ((int)$r['external'] !== 1) throw new ApiError('VALIDATION', 'Závod se koná v aplikaci – výsledky se berou z jeho měření.');
        return $r;
    }

    private static function bad(string $field, string $msg): ApiError { return new ApiError('VALIDATION', $msg, [$field => $msg]); }

    private static function file(array $a): array
    {
        if (!empty($a['file']['data'])) {
            $bin = base64_decode((string)$a['file']['data'], true);
            if ($bin === false) throw new ApiError('VALIDATION', 'Soubor se nepodařilo přečíst.');
            return [Sheet::read($bin, (string)($a['file']['name'] ?? '')), (string)($a['file']['name'] ?? '')];
        }
        if (trim((string)($a['text'] ?? '')) !== '') return [Sheet::text((string)$a['text']), ''];
        throw new ApiError('VALIDATION', 'Nahrajte soubor nebo vložte tabulku.');
    }

    // ---------- seriály ----------

    private static function seriesList(): array
    {
        $out = [];
        $def = PointSystems::defaultId();
        foreach (Db::all('SELECT s.*, (SELECT COUNT(*) FROM series_races x WHERE x.series_id = s.id) AS races FROM series s ORDER BY s.year DESC, s.name') as $s)
            $out[] = ['id' => $s['id'], 'slug' => $s['slug'], 'name' => $s['name'], 'year' => (int)$s['year'], 'status' => $s['status'], 'races' => (int)$s['races'],
                'short' => (string)$s['short'] ?: Series::shortOf($s['name']), 'main' => (int)$s['main'] === 1, 'rules' => Series::rules($s),
                'recalc_at' => $s['recalc_at'] === null ? null : (int)$s['recalc_at'], 'point_system_id' => $s['point_system_id'] ?? $def];
        $ps = array_values(array_map(fn($x) => ['id' => $x['id'], 'name' => $x['name'], 'default' => $x['default'], 'kind' => $x['kind']], PointSystems::all()));
        return ['series' => $out, 'defaults' => Series::RULES + ['fq' => FieldQuality::params([])], 'point_systems' => $ps, 'point_default' => $def];
    }

    private static function seriesGet(string $id): array
    {
        $data = Series::data($id, true);
        $mem = Series::byRace();
        $para = $data['series']['rules']['para'];
        $data['candidates'] = array_map(fn($r) => ['id' => $r['id'], 'name' => $r['name'], 'date_from' => $r['date_from'], 'external' => (int)$r['external'] === 1,
            'not_para' => $para && !(int)$r['external'] && !Source::isParaRace($r),
            'in' => (bool)array_filter($mem[$r['id']] ?? [], fn($m) => $m['id'] === $id),
            'other' => array_values(array_map(fn($m) => $m['short'], array_filter($mem[$r['id']] ?? [], fn($m) => $m['id'] !== $id)))],
            Db::all('SELECT id, name, date_from, external, settings FROM races WHERE date_from >= ? ORDER BY date_from DESC, name', [($data['series']['year'] - 1) . '-01-01']));
        $data['dupes'] = Series::dupes(Series::results($id));
        return $data;
    }

    /** Body vítěze a finále závodu v seriálu (chybějící údaj = dosavadní hodnota, u nového zařazení výchozí body seriálu). */
    private static function cupValues(array $a, string $sid, ?string $raceId): array
    {
        $cur = $raceId ? Db::one('SELECT open, sport, final, value_mode FROM series_races WHERE series_id = ? AND race_id = ?', [$sid, $raceId]) : null;
        $rules = Series::rules(Series::find($sid));
        $open = $a['open'] ?? ($cur ? (int)$cur['open'] : $rules['open']);
        $sport = $a['sport'] ?? ($cur ? (int)$cur['sport'] : $rules['sport']);
        if ($open < 1 || $open > 10000) throw self::bad('open', 'Body vítěze (Open + Děti) musí být celé číslo 1–10 000.');
        if ($sport < 0 || $sport > 10000) throw self::bad('sport', 'Body vítěze Sport musí být celé číslo 0–10 000.');
        $final = array_key_exists('final', $a) && $a['final'] !== null ? (int)$a['final'] : ($cur ? (int)$cur['final'] : 0);
        $mode = $a['value_mode'] ?? ($cur['value_mode'] ?? 'fixed');
        return [(int)$open, (int)$sport, $final, $mode];
    }

    /** Zařadí / upraví / vyřadí závod v jednom seriálu ($vals null = vyřadit) a přepočítá body seriálu. */
    private static function membership(string $raceId, string $sid, ?array $vals): void
    {
        $cur = Db::one('SELECT * FROM series_races WHERE series_id = ? AND race_id = ?', [$sid, $raceId]);
        $sname = (string)Db::val("SELECT name || ' ' || year FROM series WHERE id = ?", [$sid]);
        if ($vals === null) {
            if (!$cur) return;
            Db::exec('DELETE FROM series_races WHERE series_id = ? AND race_id = ?', [$sid, $raceId]);
            Db::exec('UPDATE races SET rank_series = NULL WHERE id = ? AND rank_series = ?', [$raceId, $sid]);
            Audit::log('race.series', $raceId, ['series' => $sname, 'removed' => true], $raceId);
        } else {
            [$open, $sport, $final, $mode] = $vals;
            $row = ['open' => $open, 'sport' => $sport, 'final' => $final, 'value_mode' => $mode];
            if ($cur && (int)$cur['open'] === $open && (int)$cur['sport'] === $sport && (int)$cur['final'] === $final && $cur['value_mode'] === $mode) return;
            if ($cur) Db::update('series_races', $row, 'series_id = ? AND race_id = ?', [$sid, $raceId]);
            else Db::insert('series_races', $row + ['series_id' => $sid, 'race_id' => $raceId, 'created_at' => time()]);
            Db::exec('UPDATE races SET rank_series = ? WHERE id = ? AND rank_series IS NULL', [$sid, $raceId]);
            Audit::log('race.series', $raceId, ['series' => $sname] + $row, $raceId);
        }
        Db::exec('UPDATE races SET updated_at = ? WHERE id = ?', [time(), $raceId]);
        Series::recalc($sid);
    }

    // ---------- ranking ----------

    private static function rankingState(string $date, string $nat): array
    {
        $d = Ranking::dateArg($date);
        $nat = preg_match('/^[A-Z]{3}$/', $nat) ? $nat : '';
        $R = Ranking::at($d);
        $since = date('Y-m-d', strtotime('-2 years'));
        $races = [];
        $cups = Series::byRace();
        FieldQuality::enter();
        try {
            foreach (Db::all('SELECT r.*, ' . Ranking::SERIES_COLS . ' FROM races r ' . Ranking::SERIES_JOIN . ' WHERE r.rank_on = 1 OR r.date_from >= ? ORDER BY r.date_from DESC, r.name', [$since]) as $r) {
                $v = Ranking::raceValues($r);
                $fqv = null;
                if ($v['fq']) $fqv = FieldQuality::view(FieldQuality::display($r, $r['rank_mode'] === 'field' ? '' : (string)$r['s_id']), true);
                $races[] = ['id' => $r['id'], 'name' => $r['name'], 'date_from' => $r['date_from'], 'date_to' => $r['date_to'] ?: $r['date_from'], 'place' => (string)$r['place'],
                    'status' => $r['status'], 'external' => (int)$r['external'] === 1, 'hidden' => (int)$r['hidden'] === 1,
                    'cups' => array_map(fn($x) => ['id' => $x['id'], 'short' => $x['short'], 'name' => $x['name'], 'main' => $x['main'], 'final' => $x['final'], 'pts' => $x['pts'], 'sport' => $x['sport']], $cups[$r['id']] ?? []),
                    'rank_series' => $r['s_id'], 'on' => (int)$r['rank_on'] === 1, 'open' => $v['open'], 'sport' => $v['sport'], 'mode' => $r['rank_mode'] === 'field' ? 'field' : 'fixed',
                    'own_open' => (int)$r['rank_open'], 'own_sport' => (int)$r['rank_sport'], 's_field' => ($r['s_mode'] ?? '') === 'field', 'fq' => $fqv, 'est' => $r['date_from'] > date('Y-m-d'),
                    'in' => (int)$r['rank_on'] === 1 && $r['date_from'] <= $R['ref'] && ($r['date_to'] ?: $r['date_from']) >= $R['from']];
            }
        } finally { FieldQuality::leave(); }
        $series = array_map(fn($s) => ['id' => $s['id'], 'name' => $s['name'], 'year' => (int)$s['year'], 'short' => (string)$s['short'] ?: Series::shortOf($s['name']), 'races' => (int)$s['n'], 'ranked' => (int)$s['k']],
            Db::all('SELECT s.id, s.name, s.year, s.short, s.main, COUNT(r.id) n, COALESCE(SUM(r.rank_on), 0) k FROM series s LEFT JOIN series_races sr ON sr.series_id = s.id LEFT JOIN races r ON r.id = sr.race_id
                GROUP BY s.id ORDER BY s.main DESC, s.year DESC, s.name'));
        [$T, $nats] = Ranking::filterNat($R['tables'], $nat);
        $requests = array_map(fn($q) => ['id' => $q['id'], 'status' => $q['status'], 'created_at' => (int)$q['created_at'], 'person' => $q['person_id'] ? (People::get($q['person_id'])['name'] ?? '?') : '?',
            'data' => json_decode((string)$q['data'], true) ?: []], Db::all('SELECT * FROM rank_requests ORDER BY created_at DESC'));
        return ['date' => $d ?? '', 'today' => date('Y-m-d'), 'nat' => $nat, 'nats' => $nats, 'ref' => $R['ref'], 'from' => $R['from'], 'weeks' => $R['weeks'], 'best' => $R['best'],
            'tables' => array_map(fn($k, $v) => ['name' => $k, 'rows' => $v], array_keys($T), $T), 'in_races' => $R['races'], 'races' => $races, 'series' => $series,
            'requests' => $requests, 'defaults' => ['open' => Ranking::DEF_OPEN, 'sport' => Ranking::DEF_SPORT], 'fq' => FieldQuality::paramsFor('')];
    }

    private static function rankingApply(array $items): int
    {
        $n = 0;
        foreach ($items as $it) {
            $r = self::race($it['id']);
            $row = ['rank_on' => $it['on'] ? 1 : 0];
            if (array_key_exists('open', $it) && $it['open'] !== null) $row['rank_open'] = $it['open'];
            if (array_key_exists('sport', $it) && $it['sport'] !== null) $row['rank_sport'] = $it['sport'];
            if (!empty($it['mode'])) $row['rank_mode'] = $it['mode'];
            if (array_key_exists('series', $it) && $it['series'] !== null) {
                $sid = $it['series'];
                if ($sid !== '' && !Db::val('SELECT 1 FROM series_races WHERE race_id = ? AND series_id = ?', [$r['id'], $sid])) throw self::bad('series', 'Závod v tomto seriálu není.');
                $row['rank_series'] = $sid ?: null;
            }
            $diff = array_filter($row, fn($v, $k) => (string)$r[$k] !== (string)$v, ARRAY_FILTER_USE_BOTH);
            if (!$diff) continue;
            Db::update('races', $row + ['updated_at' => time()], 'id = ?', [$r['id']]);
            Audit::log('race.ranking', $r['id'], $diff, $r['id']);
            $n++;
        }
        if ($n) { Ranking::reset(); Seeding::upcoming(); }
        return $n;
    }

    // ---------- závody mimo aplikaci ----------

    private static function extState(string $id): array
    {
        $race = self::extRace($id);
        $s = json_decode((string)$race['settings'], true) ?: [];
        $rows = Db::all('SELECT * FROM ext_results WHERE race_id = ? ORDER BY seq, id', [$id]);
        $dOrd = array_flip(array_keys(Source::DISCS)); $gOrd = array_flip(Source::groups());
        usort($rows, fn($a, $b) => [$dOrd[$a['disc']] ?? 9, $gOrd[Source::group($a['cat'], $a['gender'])] ?? 99, $a['place'] === null ? 1 : 0, (int)$a['place'], (int)$a['seq']]
            <=> [$dOrd[$b['disc']] ?? 9, $gOrd[Source::group($b['cat'], $b['gender'])] ?? 99, $b['place'] === null ? 1 : 0, (int)$b['place'], (int)$b['seq']]);
        $discs = [];
        foreach ($rows as $r) $discs[$r['disc']] = ($discs[$r['disc']] ?? 0) + 1;
        return [
            'race' => ['id' => $race['id'], 'slug' => $race['slug'], 'name' => $race['name'], 'date_from' => $race['date_from'], 'date_to' => $race['date_to'] ?: $race['date_from'], 'place' => (string)$race['place'],
                'country' => (string)$race['country'], 'status' => $race['status'], 'hidden' => (int)$race['hidden'] === 1, 'web' => (string)($s['public_url'] ?? ''), 'desc' => (string)($s['description'] ?? ''),
                'ext_discs' => array_values((array)($s['ext_discs'] ?? [])), 'rank_on' => (int)$race['rank_on'] === 1,
                'cups' => array_map(fn($m) => ['id' => $m['id'], 'name' => $m['name'], 'year' => $m['year'], 'short' => $m['short'], 'main' => $m['main'], 'final' => $m['final'], 'open' => $m['fixed_open'], 'sport' => $m['fixed_sport'], 'fq' => $m['fq']], Series::ofRace($id))],
            'rows' => array_map(fn($r) => ['id' => $r['id'], 'disc' => $r['disc'], 'group' => Source::group($r['cat'], $r['gender']), 'place' => $r['place'] === null ? null : (int)$r['place'], 'status' => $r['status'],
                'name' => trim($r['last_name'] . ' ' . $r['first_name']), 'year' => $r['birth_year'] === null ? null : (int)$r['birth_year'], 'club' => $r['club'], 'member' => $r['member_no'],
                'nat' => $r['nat'] !== '' ? $r['nat'] : People::nat(), 'time' => $r['time'], 'person_id' => $r['person_id']], $rows),
            'discs' => (object)$discs,
            'log' => array_map(fn($l) => ['at' => (int)$l['created_at'], 'actor' => $l['actor'], 'action' => $l['action'], 'file' => $l['file'], 'discs' => $l['discs'], 'rows' => (int)$l['rows_n'], 'skipped' => (int)$l['skipped']],
                Db::all('SELECT * FROM ext_imports WHERE race_id = ? ORDER BY created_at DESC LIMIT 30', [$id])),
            'series' => array_map(fn($x) => ['id' => $x['id'], 'name' => $x['name'], 'year' => (int)$x['year'], 'short' => (string)$x['short'] ?: Series::shortOf($x['name']), 'main' => (int)$x['main'] === 1,
                'open' => Series::rules($x)['open'], 'sport' => Series::rules($x)['sport']], Db::all('SELECT id, name, year, short, main, rules FROM series ORDER BY year DESC, name')),
        ];
    }

    private static function extParsed(array $a): array
    {
        [$table, $name] = self::file($a);
        $P = ExtImport::parse($table, (string)($a['disc'] ?? ''));
        ExtImport::match($P['rows'], (array)($a['picks'] ?? []), $a['race_id']);
        return [$P, $name];
    }

    // ---------- export ----------

    private static function out(string $name, string $format, array $sheets): array
    {
        if ($format === 'csv') {
            $rows = [];
            foreach ($sheets as $n => $list) { $rows[] = [$n]; foreach ($list as $r) $rows[] = $r; $rows[] = []; }
            return ['name' => $name . '.csv', 'data' => base64_encode(Xlsx::csv($rows))];
        }
        return ['name' => $name . '.xlsx', 'data' => base64_encode(Xlsx::build($sheets))];
    }

    // ---------- veřejné ----------

    public static function publicSeries(string $key): array
    {
        $list = array_map(fn($x) => ['slug' => $x['slug'], 'name' => $x['name'], 'year' => (int)$x['year'], 'short' => (string)$x['short'] ?: Series::shortOf($x['name']), 'main' => (int)$x['main'] === 1],
            Db::all("SELECT slug, name, year, short, main FROM series WHERE status <> 'hidden' ORDER BY year DESC, main DESC, name"));
        $s = $key !== '' ? Db::one("SELECT id FROM series WHERE status <> 'hidden' AND slug = ?", [$key])
            : Db::one("SELECT id FROM series WHERE status <> 'hidden' ORDER BY year DESC, main DESC, created_at DESC LIMIT 1");
        if (!$s) { if ($key !== '') throw new ApiError('NOT_FOUND'); return ['list' => $list, 'cup' => null]; }
        return ['list' => $list, 'cup' => Series::data($s['id'], false)];
    }

    public static function fns(): array
    {
        $fq = ['type' => 'object', 'props' => ['top' => ['type' => 'int', 'min' => 1, 'max' => 20], 'exp' => ['type' => 'any'],
            'open' => ['type' => 'array', 'of' => ['type' => 'int', 'min' => 0, 'max' => 10000], 'max' => 3], 'kids' => ['type' => 'array', 'of' => ['type' => 'int', 'min' => 0, 'max' => 10000], 'max' => 3],
            'sport' => ['type' => 'array', 'of' => ['type' => 'int', 'min' => 0, 'max' => 10000], 'max' => 3]], 'opt' => true];
        $file = ['type' => 'object', 'props' => ['name' => ['type' => 'string', 'max' => 200], 'data' => ['type' => 'string', 'max' => 8_000_000]], 'opt' => true];
        $export = ['format' => ['type' => 'enum', 'values' => ['xlsx', 'csv'], 'opt' => true, 'def' => 'xlsx']];
        $member = ['series_id' => 'ulid', 'open' => ['type' => 'int', 'min' => 0, 'max' => 10000, 'opt' => true, 'null' => true], 'sport' => ['type' => 'int', 'min' => 0, 'max' => 10000, 'opt' => true, 'null' => true],
            'final' => ['type' => 'bool', 'opt' => true, 'null' => true], 'value_mode' => ['type' => 'enum', 'values' => FieldQuality::MODES, 'opt' => true, 'null' => true]];
        return [
            // ---------- rozcestník a kalendář ----------
            'fedHome' => [
                'auth' => 'admin',
                'args' => ['year' => ['type' => 'int', 'min' => 2000, 'max' => 2100, 'opt' => true]],
                'ret' => '{ year: number; years: number[]; stats: { races: number; past: number; entries: number; persons: number; members: number; series: number }; '
                    . 'now: { id: string; name: string; date_from: string; place: string }[]; next: { id: string; name: string; date_from: string; place: string } | null; '
                    . 'tasks: { kind: string; level: string; title: string; items: { id?: string; text: string; link: string }[] }[]; '
                    . 'cup: { id: string; name: string; races: number; done: number; table: string; rows: { rank: number; name: string; club: string; sum: number }[] } | null }',
                'run' => function (array $a) {
                    $year = $a['year'] ?? (int)date('Y');
                    $today = date('Y-m-d');
                    $races = Db::all('SELECT id, external, date_from, date_to FROM races WHERE date_from LIKE ?', [$year . '-%']);
                    $inApp = array_column(array_filter($races, fn($r) => !(int)$r['external']), 'id');
                    $stats = ['races' => count($races), 'past' => count(array_filter($races, fn($r) => ($r['date_to'] ?: $r['date_from']) < $today)),
                        'entries' => $inApp ? (int)Db::val("SELECT COUNT(*) FROM entries WHERE status <> 'cancelled' AND race_id IN (" . implode(',', array_fill(0, count($inApp), '?')) . ')', $inApp) : 0,
                        'persons' => (int)Db::val('SELECT COUNT(*) FROM persons'), 'members' => (int)Db::val('SELECT COUNT(*) FROM persons WHERE member = 1'),
                        'series' => (int)Db::val('SELECT COUNT(*) FROM series WHERE year = ?', [$year])];
                    $cup = null;
                    $s = Db::one('SELECT id FROM series WHERE year = ? ORDER BY main DESC, created_at LIMIT 1', [$year]);
                    if ($s) {
                        $d = Series::data($s['id'], true);
                        $t = null;
                        foreach ($d['tables'] as $x) if ($x['rows'] && $x['disc'] === '') { $t = $x; break; }
                        $cup = ['id' => $s['id'], 'name' => $d['series']['name'] . ' ' . $d['series']['year'], 'races' => count($d['races']),
                            'done' => count(array_filter($d['races'], fn($r) => $r['date_to'] < $today)), 'table' => $t ? ($t['pool'] === 'SUP' ? '' : $t['pool'] . ' – ') . $t['cls'] : '',
                            'rows' => $t ? array_map(fn($r) => ['rank' => $r['rank'], 'name' => (string)$r['name'], 'club' => $r['club'], 'sum' => $r['sum']], array_slice($t['rows'], 0, 5)) : []];
                    }
                    $years = array_map('intval', array_column(Db::all("SELECT DISTINCT substr(date_from, 1, 4) AS y FROM races ORDER BY y DESC"), 'y'));
                    if (!in_array($year, $years, true)) { $years[] = $year; rsort($years); }
                    return ['year' => $year, 'years' => $years, 'stats' => $stats,
                        'now' => Db::all("SELECT id, name, date_from, COALESCE(place, '') AS place FROM races WHERE hidden = 0 AND status <> 'archive' AND date_from <= ? AND COALESCE(date_to, date_from) >= ? ORDER BY date_from", [$today, $today]),
                        'next' => Db::one("SELECT id, name, date_from, COALESCE(place, '') AS place FROM races WHERE hidden = 0 AND status <> 'archive' AND date_from > ? ORDER BY date_from LIMIT 1", [$today]),
                        'tasks' => Calendar::tasks(), 'cup' => $cup];
                },
            ],
            'fedCalendar' => [
                'auth' => 'admin',
                'args' => ['year' => ['type' => 'int', 'min' => 2000, 'max' => 2100]],
                'ret' => '{ year: number; years: number[]; items: ' . self::CAL . '[]; collisions: { id: string; name: string; date_from: string; date_to: string; status: string; external: boolean }[][] }',
                'run' => function (array $a) {
                    $items = Calendar::items(true, $a['year']);
                    $orgs = [];
                    foreach (Db::all("SELECT ur.race_id, u.name FROM user_races ur JOIN users u ON u.id = ur.user_id ORDER BY u.name") as $r) $orgs[$r['race_id']][] = $r['name'];
                    foreach ($items as &$it) $it['organizers'] = $orgs[$it['id']] ?? [];
                    unset($it);
                    $years = array_map('intval', array_column(Db::all("SELECT DISTINCT substr(date_from, 1, 4) AS y FROM races ORDER BY y DESC"), 'y'));
                    return ['year' => $a['year'], 'years' => $years ?: [$a['year']], 'items' => $items, 'collisions' => Calendar::collisions($items)];
                },
            ],
            'fedSettings' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['nat' => ['type' => 'string', 'min' => 3, 'max' => 3]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $c = self::cfg(); $c['nat'] = strtoupper($a['nat']);
                    Config::set('fed', $c);
                    Audit::log('fed.settings', null, ['nat' => $c['nat']]);
                    return null;
                },
            ],

            // ---------- bodovací systémy ----------
            'pointSystems' => [
                'auth' => 'admin',
                'ret' => '{ systems: ' . self::PSV . '[]; default: string }',
                'run' => function () {
                    $u = PointSystems::usage();
                    return ['systems' => array_values(array_map(fn($s) => PointSystems::view($s, $u), PointSystems::all())), 'default' => PointSystems::defaultId()];
                },
            ],
            'pointSystemParse' => [
                'auth' => 'admin',
                'args' => ['text' => ['type' => 'string', 'max' => 100000, 'opt' => true], 'file' => $file],
                'ret' => '{ row: number[]; errors: string[]; info: string[]; sample: { value: number; pts: number[] }[] }',
                'run' => function (array $a) {
                    [$table] = self::file($a);
                    $p = PointSystems::parse($table);
                    $row = $p['row'];
                    $pts = fn(int $place, int $value) => $row && $row[0] > 0 ? (int)round(($row[$place - 1] ?? 0) / $row[0] * $value) : 0;
                    return $p + ['sample' => array_map(fn($v) => ['value' => $v, 'pts' => array_map(fn($pl) => $pts($pl, $v), [1, 2, 3, 4, 5, 10, 20])], [2000, 500])];
                },
            ],
            // 2.9.96: bodovací systém do Excelu (Místo, Body) – jde rovnou nahrát zpět; šablona pro nový systém
            'pointSystemExport' => [
                'auth' => 'admin',
                'args' => ['id' => 'ulid', 'format' => ['type' => 'enum', 'values' => ['xlsx', 'csv'], 'opt' => true, 'def' => 'xlsx']],
                'ret' => '{ name: string; data: string }',
                'run' => function (array $a) {
                    $s = PointSystems::find($a['id']);
                    $v = PointSystems::view($s, PointSystems::usage());
                    $rows = [['Místo', 'Body']];
                    foreach ($v['row'] as $i => $pts) $rows[] = [$i + 1, $pts];
                    $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', Clubs::norm((string)$s['name'])), '-') ?: 'bodovani';
                    Audit::log('points.export', $a['id'], ['name' => $s['name']]);
                    return $a['format'] === 'csv' ? ['name' => "bodovani-$slug.csv", 'data' => base64_encode(Xlsx::csv($rows))]
                        : ['name' => "bodovani-$slug.xlsx", 'data' => base64_encode(Xlsx::build(['Body' => $rows, 'Popis' => [['Název', $s['name']], ['Popis', (string)($s['descr'] ?? '')],
                            ['Za posledním místem', ($s['tail'] ?? 'zero') === 'last' ? 'body posledního místa' : '0 bodů'], ['Míst', count($v['row'])]]]))];
                },
            ],
            'pointSystemTemplate' => [
                'auth' => 'admin',
                'ret' => '{ name: string; data: string }',
                'run' => fn() => ['name' => 'bodovaci-system-sablona.xlsx', 'data' => base64_encode(Xlsx::build([
                    'Body' => [['Místo', 'Body'], [1, 100], [2, 80], [3, 65], [4, 55], [5, 50], [6, 45], [7, 40], [8, 36], [9, 32], [10, 29]],
                    'Návod' => [['Jak vyplnit bodovací systém'], [],
                        ['Místo', 'Pořadí 1, 2, 3… bez mezer (nepovinné – bez sloupce se bere pořadí řádků).'],
                        ['Body', 'Body nebo procenta za místo (stačí poměr – přepočítají se na body vítěze závodu). Hodnoty od 1. místa nesmí stoupat.'],
                        ['Nahrání', 'Federace → Bodování → Nový bodovací systém (nebo Upravit) → Nahrát soubor .xlsx / .csv, nebo buňky Místo a Body vložte z Excelu.'],
                        ['Za posledním místem', 'V aplikaci zvolíte, zda místa za koncem řady dostanou 0 bodů, nebo body posledního místa.']],
                ]))],
            ],
            'pointSystemSave' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => ['type' => 'ulid', 'opt' => true], 'name' => ['type' => 'string', 'min' => 1, 'max' => 120], 'descr' => ['type' => 'string', 'max' => 1000, 'opt' => true, 'def' => ''],
                    'tail' => ['type' => 'enum', 'values' => ['zero', 'last']], 'row' => ['type' => 'array', 'of' => ['type' => 'any'], 'max' => PointSystems::MAX_PLACES, 'opt' => true]],
                'ret' => '{ id: string }',
                'run' => function (array $a) {
                    $cur = isset($a['id']) ? PointSystems::find($a['id']) : null;
                    $locked = $cur ? PointSystems::view($cur, PointSystems::usage())['locked'] : false;
                    $now = time();
                    if ($cur && ($locked || !isset($a['row']))) {
                        Db::update('point_systems', ['name' => $a['name'], 'descr' => $a['descr'], 'updated_at' => $cur['kind'] === 'table' ? $cur['updated_at'] : $now], 'id = ?', [$cur['id']]);
                        if (!$locked && $cur['kind'] === 'ratio') {
                            $d = json_decode((string)Db::val('SELECT data FROM point_systems WHERE id = ?', [$cur['id']]), true) ?: [];
                            $d['tail'] = $a['tail'];
                            Db::update('point_systems', ['data' => json_encode($d), 'updated_at' => $now], 'id = ?', [$cur['id']]);
                        }
                        PointSystems::reset();
                        Audit::log('points.update', $cur['id'], ['name' => $a['name']]);
                        return ['id' => $cur['id']];
                    }
                    $chk = PointSystems::check(array_map(fn($v) => is_numeric($v) ? $v + 0 : -1, (array)($a['row'] ?? [])));
                    if ($chk['errors']) throw self::bad('row', implode(' ', $chk['errors']));
                    $data = json_encode(['row' => $chk['row'], 'tail' => $a['tail']]);
                    if ($cur) {
                        Db::update('point_systems', ['name' => $a['name'], 'descr' => $a['descr'], 'data' => $data, 'updated_at' => $now], 'id = ?', [$cur['id']]);
                        $id = $cur['id'];
                        Audit::log('points.update', $id, ['name' => $a['name'], 'places' => count($chk['row'])]);
                    } else {
                        $id = Ulid::new();
                        Db::insert('point_systems', ['id' => $id, 'name' => $a['name'], 'descr' => $a['descr'], 'kind' => 'ratio', 'data' => $data, 'is_default' => 0, 'created_by' => self::actor(), 'created_at' => $now, 'updated_at' => $now]);
                        Audit::log('points.create', $id, ['name' => $a['name'], 'places' => count($chk['row'])]);
                    }
                    PointSystems::reset();
                    return ['id' => $id];
                },
            ],
            'pointSystemDefault' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => 'ulid'],
                'ret' => 'null',
                'run' => function (array $a) {
                    PointSystems::find($a['id']);
                    // seriály bez výslovně zvoleného systému si ponechají dosavadní výchozí
                    $old = PointSystems::defaultId();
                    Db::exec('UPDATE series SET point_system_id = ? WHERE point_system_id IS NULL', [$old]);
                    Db::exec('UPDATE point_systems SET is_default = CASE WHEN id = ? THEN 1 ELSE 0 END, updated_at = ?', [$a['id'], time()]);
                    PointSystems::reset();
                    Audit::log('points.default', $a['id'], []);
                    return null;
                },
            ],
            'pointSystemDuplicate' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => 'ulid'],
                'ret' => '{ id: string }',
                'run' => function (array $a) {
                    $s = PointSystems::find($a['id']);
                    $row = $s['kind'] === 'table' ? ($s['rows'][$s['ref']] ?? []) : $s['row'];
                    $id = Ulid::new(); $now = time();
                    Db::insert('point_systems', ['id' => $id, 'name' => mb_substr($s['name'] . ' (kopie)', 0, 120), 'descr' => $s['descr'], 'kind' => 'ratio',
                        'data' => json_encode(['row' => array_values($row), 'tail' => $s['tail']]), 'is_default' => 0, 'created_by' => self::actor(), 'created_at' => $now, 'updated_at' => $now]);
                    PointSystems::reset();
                    Audit::log('points.create', $id, ['from' => $s['name']]);
                    return ['id' => $id];
                },
            ],
            'pointSystemDelete' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => 'ulid'],
                'ret' => 'null',
                'run' => function (array $a) {
                    $s = PointSystems::find($a['id']);
                    if ($s['default'] || (PointSystems::usage()[$s['id']] ?? [])) throw new ApiError('VALIDATION', 'Smazat jde jen nepoužívaný systém, který není výchozí.');
                    Db::exec('DELETE FROM point_systems WHERE id = ?', [$s['id']]);
                    PointSystems::reset();
                    Audit::log('points.delete', $s['id'], ['name' => $s['name']]);
                    return null;
                },
            ],

            // ---------- seriály ----------
            'seriesList' => [
                'auth' => 'admin',
                'ret' => '{ series: { id: string; slug: string; name: string; year: number; status: string; races: number; short: string; main: boolean; rules: ' . self::RULES . '; recalc_at: number | null; point_system_id: string }[]; '
                    . 'defaults: { disc: number; all: number; min: number; open: number; sport: number; fq: ' . self::FQ . ' }; point_systems: { id: string; name: string; default: boolean; kind: string }[]; point_default: string }',
                'run' => fn() => self::seriesList(),
            ],
            'seriesGet' => [
                'auth' => 'admin',
                'args' => ['id' => 'ulid'],
                'ret' => self::SDATA . ' & { candidates: { id: string; name: string; date_from: string; external: boolean; not_para: boolean; in: boolean; other: string[] }[]; '
                    . 'dupes: { p: string; name: string; year: string; club: string; member: string; n: number }[][] }',
                'run' => fn(array $a) => self::seriesGet($a['id']),
            ],
            'seriesSave' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => ['type' => 'ulid', 'opt' => true], 'name' => ['type' => 'string', 'min' => 1, 'max' => 190], 'year' => ['type' => 'int', 'min' => 2000, 'max' => 2100],
                    'status' => ['type' => 'enum', 'values' => Series::STATUSES], 'short' => ['type' => 'string', 'max' => 12, 'opt' => true, 'def' => ''], 'main' => 'bool',
                    'point_system_id' => ['type' => 'ulid', 'opt' => true],
                    'rules' => ['type' => 'object', 'props' => ['disc' => ['type' => 'int', 'min' => 1, 'max' => 99], 'all' => ['type' => 'int', 'min' => 1, 'max' => 99], 'min' => ['type' => 'int', 'min' => 1, 'max' => 99],
                        'para' => 'bool', 'open' => ['type' => 'int', 'min' => 1, 'max' => 10000], 'sport' => ['type' => 'int', 'min' => 0, 'max' => 10000], 'fq' => $fq]]],
                'ret' => '{ id: string }',
                'run' => function (array $a) {
                    $prev = isset($a['id']) ? Series::find($a['id']) : null;
                    $r = $a['rules'];
                    $rules = ['disc' => $r['disc'], 'all' => $r['all'], 'min' => $r['min'], 'open' => $r['open'], 'sport' => $r['sport']];
                    if ($r['para']) $rules['para'] = true;
                    if (isset($r['fq'])) $rules['fq'] = FieldQuality::validate($r['fq']);
                    elseif ($prev && is_array($pf = (json_decode((string)$prev['rules'], true) ?: [])['fq'] ?? null)) $rules['fq'] = $pf;
                    $ps = $a['point_system_id'] ?? ($prev['point_system_id'] ?? null) ?: PointSystems::defaultId();
                    PointSystems::find($ps);
                    $row = ['name' => $a['name'], 'year' => $a['year'], 'status' => $a['status'], 'rules' => json_encode($rules), 'short' => $a['short'] ?: Series::shortOf($a['name']),
                        'main' => $a['main'] ? 1 : 0, 'point_system_id' => $ps, 'updated_at' => time()];
                    if ($a['main']) Db::exec('UPDATE series SET main = 0 WHERE year = ? AND id IS NOT ?', [$a['year'], $prev['id'] ?? null]);
                    if ($prev) {
                        Db::update('series', $row, 'id = ?', [$prev['id']]);
                        $id = $prev['id'];
                        Audit::log('series.update', $id, $row);
                    } else {
                        $id = Ulid::new();
                        Db::insert('series', $row + ['id' => $id, 'slug' => self::slug('series', $a['name'] . (str_contains($a['name'], (string)$a['year']) ? '' : ' ' . $a['year'])), 'created_at' => time()]);
                        Audit::log('series.create', $id, $row);
                    }
                    Series::recalc($id);
                    return ['id' => $id];
                },
            ],
            'seriesDelete' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => 'ulid', 'confirm' => ['type' => 'string', 'max' => 200]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $s = Series::find($a['id']);
                    if (trim($a['confirm']) !== $s['name']) throw self::bad('confirm', 'Pro smazání opište název seriálu („' . $s['name'] . '“).');
                    Db::exec('UPDATE races SET rank_series = NULL WHERE rank_series = ?', [$s['id']]);
                    Db::exec('DELETE FROM series WHERE id = ?', [$s['id']]);
                    Audit::log('series.delete', $s['id'], ['name' => $s['name'], 'year' => $s['year']]);
                    return null;
                },
            ],
            'seriesRace' => [
                'auth' => 'admin', 'write' => true,
                'args' => $member + ['race_id' => 'ulid', 'remove' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => '{ warning: string }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    Series::find($a['series_id']);
                    self::membership($race['id'], $a['series_id'], $a['remove'] ? null : self::cupValues($a, $a['series_id'], $race['id']));
                    return ['warning' => $a['remove'] ? '' : Series::paraConflict($race)];
                },
            ],
            'seriesRecalc' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => 'ulid'],
                'ret' => '{ results: number }',
                'run' => function (array $a) {
                    Series::find($a['id']);
                    People::reset(); Source::reset();
                    $r = Series::recalc($a['id']);
                    Audit::log('series.recalc', $a['id'], ['results' => $r['results']]);
                    return ['results' => $r['results']];
                },
            ],
            'seriesLink' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['a' => 'ulid', 'b' => 'ulid'],
                'ret' => '{ merged: boolean }',
                'run' => function (array $a) {
                    if ($a['a'] === $a['b']) throw new ApiError('VALIDATION', 'Vyberte dvě různé osoby.');
                    $pa = Db::one('SELECT * FROM persons WHERE id = ?', [$a['a']]) ?? throw new ApiError('NOT_FOUND');
                    $pb = Db::one('SELECT * FROM persons WHERE id = ?', [$a['b']]) ?? throw new ApiError('NOT_FOUND');
                    // stejný závodník: sloučit osoby (b do a); dva různí členové federace nebo přihlášky na stejný závod = jen spojení pro seriály a ranking
                    $clash = Db::val('SELECT 1 FROM entries x JOIN entries y ON x.race_id = y.race_id WHERE x.person_id = ? AND y.person_id = ?', [$pb['id'], $pa['id']]);
                    $twoMembers = ($pa['member_no'] ?? '') !== '' && ($pb['member_no'] ?? '') !== '' && $pa['member_no'] !== $pb['member_no'];
                    if ($clash || $twoMembers) {
                        Db::exec('INSERT OR IGNORE INTO fed_links (person_id, link_to, created_by, created_at) VALUES (?, ?, ?, ?)', [$pb['id'], $pa['id'], self::actor(), time()]);
                        Audit::log('fed.link', $pa['id'], ['b' => $pb['id'], 'name' => $pb['first_name'] . ' ' . $pb['last_name']]);
                        People::reset();
                        return ['merged' => false];
                    }
                    Kernel::call('personMerge', ['from' => $pb['id'], 'into' => $pa['id']]);
                    Db::exec('UPDATE ext_results SET person_id = ? WHERE person_id = ?', [$pa['id'], $pb['id']]);
                    Db::exec('UPDATE series_results SET person_id = ? WHERE person_id = ?', [$pa['id'], $pb['id']]);
                    Db::exec('UPDATE OR IGNORE fed_links SET person_id = ? WHERE person_id = ?', [$pa['id'], $pb['id']]);
                    Db::exec('UPDATE OR IGNORE fed_links SET link_to = ? WHERE link_to = ?', [$pa['id'], $pb['id']]);
                    foreach (['rank_open', 'rank_kids'] as $k) if ($pb[$k] !== null) Db::exec("UPDATE persons SET $k = COALESCE($k, ?) WHERE id = ?", [$pb[$k], $pa['id']]);
                    People::reset();
                    return ['merged' => true];
                },
            ],
            'seriesExport' => [
                'auth' => 'admin',
                'args' => ['id' => 'ulid'] + $export,
                'ret' => '{ name: string; data: string }',
                'run' => function (array $a) {
                    $d = Series::data($a['id'], true);
                    $short = array_column($d['races'], 'name', 'id');
                    $sheets = [];
                    foreach ($d['tables'] as $t) {
                        $title = ($t['pool'] === 'Prone' ? 'Prone ' : '') . ($t['disc'] === '' ? 'Celkově' : Source::DISCS[$t['disc']]);
                        $sheets[$title] ??= [['Poř.', 'Jméno', 'Klub', 'Rok', 'Členské č.', 'Stát', 'Body', 'Výsledky (započtené *)']];
                        $sheets[$title][] = [$t['cls'] . ' (' . $t['n'] . ' nejlepších)'];
                        foreach ($t['rows'] as $r) $sheets[$title][] = [$r['rank'], $r['name'], $r['club'], $r['year'] ?? null, $r['member'] ?? '', $r['nat'], $r['sum'],
                            implode('; ', array_map(fn($x) => ($short[$x['r']] ?? '?') . ' ' . $x['d'] . ' ' . $x['pl'] . '. = ' . $x['v'] . ($x['c'] ? '*' : ''), $r['res']))];
                        $sheets[$title][] = [];
                    }
                    if (!$sheets) throw new ApiError('VALIDATION', 'Seriál zatím nemá žádné bodované výsledky.');
                    Audit::log('series.export', $a['id'], ['format' => $a['format']]);
                    return self::out('serial-' . $d['series']['slug'], $a['format'], $sheets);
                },
            ],

            // ---------- ranking ----------
            'rankingState' => [
                'auth' => 'admin',
                'args' => ['date' => ['type' => 'string', 'max' => 10, 'opt' => true, 'def' => ''], 'nat' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => '']],
                'ret' => '{ date: string; today: string; nat: string; nats: { nat: string; n: number }[]; ref: string; from: string; weeks: number; best: number; tables: { name: string; rows: ' . self::RROW . '[] }[]; '
                    . 'in_races: { id: string; name: string; slug: string; date: string; ext: boolean; open: number; sport: number; fq: boolean }[]; '
                    . 'races: { id: string; name: string; date_from: string; date_to: string; place: string; status: string; external: boolean; hidden: boolean; cups: { id: string; short: string; name: string; main: boolean; final: boolean; pts: number; sport: number }[]; rank_series: string | null; on: boolean; open: number; sport: number; mode: string; own_open: number; own_sport: number; s_field: boolean; fq: ' . self::FQV . ' | null; est: boolean; in: boolean }[]; '
                    . 'series: { id: string; name: string; year: number; short: string; races: number; ranked: number }[]; '
                    . 'requests: { id: string; status: string; created_at: number; person: string; data: Record<string, string | number | null> }[]; defaults: { open: number; sport: number }; fq: ' . self::FQ . ' }',
                'run' => fn(array $a) => self::rankingState($a['date'], strtoupper($a['nat'])),
            ],
            'rankingRaces' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['items' => ['type' => 'array', 'max' => 500, 'of' => ['type' => 'object', 'props' => ['id' => 'ulid', 'on' => 'bool',
                    'open' => ['type' => 'int', 'min' => 0, 'max' => 10000, 'opt' => true, 'null' => true], 'sport' => ['type' => 'int', 'min' => 0, 'max' => 10000, 'opt' => true, 'null' => true],
                    'mode' => ['type' => 'enum', 'values' => FieldQuality::MODES, 'opt' => true], 'series' => ['type' => 'string', 'max' => 26, 'opt' => true, 'null' => true]]]]],
                'ret' => '{ changed: number }',
                'run' => fn(array $a) => ['changed' => self::rankingApply($a['items'])],
            ],
            'rankingSeries' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['series_id' => 'ulid', 'on' => 'bool'],
                'ret' => '{ changed: number }',
                'run' => function (array $a) {
                    $s = Series::find($a['series_id']);
                    $items = [];
                    foreach (Series::races($s['id']) as $r) $items[] = $a['on'] ? ['id' => $r['id'], 'on' => true, 'series' => $s['id'], 'mode' => 'fixed',
                        'open' => $r['value_mode'] === 'field' ? 0 : $r['open'], 'sport' => $r['value_mode'] === 'field' ? 0 : $r['sport']] : ['id' => $r['id'], 'on' => false];
                    if (!$items) throw new ApiError('VALIDATION', 'Seriál nemá žádné závody.');
                    Audit::log('series.ranking', $s['id'], ['on' => $a['on'], 'races' => count($items)]);
                    return ['changed' => self::rankingApply($items)];
                },
            ],
            'rankingSettings' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['weeks' => ['type' => 'int', 'min' => 1, 'max' => 520], 'best' => ['type' => 'int', 'min' => 0, 'max' => 999], 'fq' => $fq],
                'ret' => 'null',
                'run' => function (array $a) {
                    $c = self::cfg();
                    $old = array_intersect_key($c, array_flip(['rank_weeks', 'rank_best', 'rank_fq']));
                    $c['rank_weeks'] = $a['weeks']; $c['rank_best'] = $a['best'];
                    if (isset($a['fq'])) $c['rank_fq'] = FieldQuality::validate($a['fq']);
                    Config::set('fed', $c);
                    Audit::log('fed.ranking', null, ['before' => $old, 'weeks' => $a['weeks'], 'best' => $a['best']]);
                    Ranking::reset(); Seeding::upcoming();
                    return null;
                },
            ],
            'rankingExport' => [
                'auth' => 'admin',
                'args' => ['date' => ['type' => 'string', 'max' => 10, 'opt' => true, 'def' => ''], 'nat' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => '']],
                'ret' => '{ name: string; data: string }',
                'run' => function (array $a) {
                    $R = Ranking::at(Ranking::dateArg($a['date']));
                    $nat = preg_match('/^[A-Z]{3}$/', strtoupper($a['nat'])) ? strtoupper($a['nat']) : '';
                    [$T] = Ranking::filterNat($R['tables'], $nat);
                    $sheets = [];
                    foreach ($T as $t => $rows) {
                        if (!$rows) continue;
                        $discs = str_starts_with($t, 'Prone') ? Ranking::PRONE : Ranking::SUP;
                        $out = [array_merge($nat !== '' ? ['Poř. ' . $nat] : [], ['Poř.', 'Jméno', 'Ročník', 'Klub', 'Stát', 'Členské č.', 'Body'], array_map(fn($d) => Source::DISCS[$d], $discs), ['Výsledků', 'Body ze všech', 'Poznámka'])];
                        foreach ($rows as $r) {
                            $d = (array)$r['d'];
                            $out[] = array_merge($nat !== '' ? [$r['nrank']] : [], [$r['rank'], $r['name'], $r['year'], $r['club'], $r['nat'], $r['member'], $r['pts']], array_map(fn($x) => $d[$x] ?? null, $discs),
                                [$r['n'], $r['all'] ?? $r['pts'], !$r['pts'] && $r['base'] !== null ? 'počáteční ranking ' . $r['base'] : '']);
                        }
                        $sheets[$t] = $out;
                    }
                    if (!$sheets) throw new ApiError('VALIDATION', 'Ranking je zatím prázdný.');
                    Audit::log('ranking.export', null, ['ref' => $R['ref'], 'nat' => $nat]);
                    return ['name' => 'ranking-' . $R['ref'] . ($nat !== '' ? '-' . strtolower($nat) : '') . '.xlsx', 'data' => base64_encode(Xlsx::build($sheets))];
                },
            ],

            // ---------- závody mimo aplikaci ----------
            'extSave' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['race_id' => ['type' => 'ulid', 'opt' => true], 'name' => ['type' => 'string', 'min' => 1, 'max' => 190], 'date_from' => 'date', 'date_to' => ['type' => 'date', 'opt' => true],
                    'place' => ['type' => 'string', 'max' => 190, 'opt' => true, 'def' => ''], 'country' => ['type' => 'string', 'max' => 40, 'opt' => true, 'def' => ''],
                    'status' => ['type' => 'enum', 'values' => ['prep', 'reg', 'live', 'done', 'archive'], 'opt' => true, 'def' => 'prep'], 'hidden' => ['type' => 'bool', 'opt' => true, 'def' => false],
                    'web' => ['type' => 'string', 'max' => 300, 'opt' => true, 'def' => ''], 'desc' => ['type' => 'string', 'max' => 1000, 'opt' => true, 'def' => ''],
                    'discs' => ['type' => 'array', 'of' => ['type' => 'enum', 'values' => array_keys(Source::DISCS)], 'max' => 6, 'opt' => true, 'def' => []],
                    'series' => ['type' => 'array', 'max' => 10, 'opt' => true, 'of' => ['type' => 'object', 'props' => $member]]],
                'ret' => '{ id: string; warning: string }',
                'run' => function (array $a) {
                    $cur = isset($a['race_id']) ? self::extRace($a['race_id']) : null;
                    $to = ($a['date_to'] ?? '') ?: $a['date_from'];
                    if ($to < $a['date_from']) throw self::bad('date_to', 'Datum do nesmí být před datem od.');
                    if ($a['web'] !== '' && !preg_match('~^https?://~i', $a['web'])) throw self::bad('web', 'Adresa webu musí začínat http(s)://.');
                    $country = $a['country'] === '' ? People::nat() : Parse::nat($a['country']);
                    if ($country === '') throw self::bad('country', 'Neznámá země – zadejte třípísmenný kód (např. AUT).');
                    $s = $cur ? (json_decode((string)$cur['settings'], true) ?: []) : [];
                    $s['public_url'] = $a['web']; $s['description'] = $a['desc']; $s['ext_discs'] = $a['discs'];
                    $row = ['name' => $a['name'], 'date_from' => $a['date_from'], 'date_to' => $to === $a['date_from'] ? null : $to, 'place' => $a['place'] ?: null, 'country' => $country,
                        'status' => $a['status'], 'hidden' => $a['hidden'] ? 1 : 0, 'settings' => json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => time()];
                    if ($cur) {
                        Db::update('races', $row, 'id = ?', [$cur['id']]);
                        $id = $cur['id'];
                        Audit::log('race.update', $id, ['name' => $a['name'], 'external' => true], $id);
                    } else {
                        $id = Ulid::new();
                        Db::insert('races', $row + ['id' => $id, 'slug' => Races::slug($a['name'], $a['date_from']),
                            'external' => 1, 'created_at' => time()]);
                        Audit::log('race.create', $id, ['name' => $a['name'], 'external' => true], $id);
                    }
                    if (isset($a['series'])) {
                        $want = [];
                        foreach ($a['series'] as $m) { Series::find($m['series_id']); $want[$m['series_id']] = self::cupValues($m, $m['series_id'], $id); }
                        foreach (Series::ofRace($id) as $m) if (!isset($want[$m['id']])) self::membership($id, $m['id'], null);
                        foreach ($want as $sid => $vals) self::membership($id, $sid, $vals);
                    }
                    Series::recalcRace($id);
                    return ['id' => $id, 'warning' => ''];
                },
            ],
            'extState' => [
                'auth' => 'admin',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ race: { id: string; slug: string; name: string; date_from: string; date_to: string; place: string; country: string; status: string; hidden: boolean; web: string; desc: string; ext_discs: string[]; rank_on: boolean; '
                    . 'cups: { id: string; name: string; year: number; short: string; main: boolean; final: boolean; open: number; sport: number; fq: boolean }[] }; rows: ' . self::EXTROW . '[]; discs: Record<string, number>; '
                    . 'log: { at: number; actor: string; action: string; file: string; discs: string; rows: number; skipped: number }[]; series: { id: string; name: string; year: number; short: string; main: boolean; open: number; sport: number }[] }',
                'run' => fn(array $a) => self::extState($a['race_id']),
            ],
            'extPreview' => [
                'auth' => 'admin',
                'args' => ['race_id' => 'ulid', 'file' => $file, 'text' => ['type' => 'string', 'max' => 2_000_000, 'opt' => true], 'disc' => ['type' => 'string', 'max' => 2, 'opt' => true, 'def' => ''],
                    'picks' => ['type' => 'any', 'opt' => true, 'def' => []]],
                'ret' => '{ info: string[]; cols: string[]; rows: ' . self::PREV . '[]; discs: Record<string, number>; replace: number; sum: { ok: number; err: number; reg: number; similar: number; new: number } }',
                'run' => function (array $a) {
                    $race = self::extRace($a['race_id']);
                    [$P] = self::extParsed($a);
                    ExtImport::previewPts($P['rows'], $race);
                    $ok = array_values(array_filter($P['rows'], fn($r) => $r['err'] === ''));
                    $discs = [];
                    foreach ($ok as $r) $discs[$r['disc']] = ($discs[$r['disc']] ?? 0) + 1;
                    $replace = $discs ? (int)Db::val('SELECT COUNT(*) FROM ext_results WHERE race_id = ? AND disc IN (' . implode(',', array_fill(0, count($discs), '?')) . ')', array_merge([$race['id']], array_keys($discs))) : 0;
                    $st = fn(string $k) => count(array_filter($ok, fn($r) => ($r['reg']['st'] ?? '') === $k));
                    return ['info' => $P['info'], 'cols' => $P['cols'], 'rows' => array_map([ExtImport::class, 'view'], $P['rows']), 'discs' => (object)$discs, 'replace' => $replace,
                        'sum' => ['ok' => count($ok), 'err' => count($P['rows']) - count($ok), 'reg' => $st('reg') + $st('known'), 'similar' => $st('similar'), 'new' => $st('new')]];
                },
            ],
            'extImport' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['race_id' => 'ulid', 'file' => $file, 'text' => ['type' => 'string', 'max' => 2_000_000, 'opt' => true], 'disc' => ['type' => 'string', 'max' => 2, 'opt' => true, 'def' => ''],
                    'picks' => ['type' => 'any', 'opt' => true, 'def' => []]],
                'ret' => '{ count: number; skipped: number; persons: number; discs: Record<string, number>; skipped_lines: number[] }',
                'run' => function (array $a) {
                    $race = self::extRace($a['race_id']);
                    [$P, $name] = self::extParsed($a);
                    $r = ExtImport::save($race, $P['rows'], $name, self::actor());
                    Audit::log('ext.import', $race['id'], ['rows' => $r['count'], 'skipped' => $r['skipped'], 'persons' => $r['persons'], 'discs' => implode(', ', array_keys($r['discs']))], $race['id']);
                    return $r + ['discs' => (object)$r['discs']];
                },
            ],
            'extDelete' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['race_id' => 'ulid', 'disc' => ['type' => 'enum', 'values' => array_keys(Source::DISCS)]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $race = self::extRace($a['race_id']);
                    $n = (int)Db::val('SELECT COUNT(*) FROM ext_results WHERE race_id = ? AND disc = ?', [$race['id'], $a['disc']]);
                    if (!$n) throw new ApiError('VALIDATION', 'Disciplína nemá žádné výsledky.');
                    Db::exec('DELETE FROM ext_results WHERE race_id = ? AND disc = ?', [$race['id'], $a['disc']]);
                    Db::insert('ext_imports', ['id' => Ulid::new(), 'race_id' => $race['id'], 'created_at' => time(), 'actor' => self::actor(), 'action' => 'smazáno', 'file' => '', 'discs' => $a['disc'], 'rows_n' => $n, 'skipped' => 0]);
                    Source::reset();
                    Series::recalcRace($race['id']);
                    Audit::log('ext.delete', $race['id'], ['disc' => $a['disc'], 'rows' => $n], $race['id']);
                    return null;
                },
            ],
            'extRaceDelete' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['race_id' => 'ulid', 'confirm' => ['type' => 'string', 'max' => 200]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $race = self::extRace($a['race_id']);
                    if (trim($a['confirm']) !== $race['name']) throw self::bad('confirm', 'Pro smazání opište název závodu („' . $race['name'] . '“).');
                    $sids = array_column(Db::all('SELECT series_id FROM series_races WHERE race_id = ?', [$race['id']]), 'series_id');
                    Db::exec('DELETE FROM races WHERE id = ?', [$race['id']]);
                    Source::reset();
                    foreach ($sids as $sid) Series::recalc($sid);
                    Audit::log('race.delete', $race['id'], ['name' => $race['name'], 'external' => true]);
                    return null;
                },
            ],
            'extExport' => [
                'auth' => 'admin',
                'args' => ['race_id' => 'ulid'] + $export,
                'ret' => '{ name: string; data: string }',
                'run' => function (array $a) {
                    $st = self::extState($a['race_id']);
                    $rows = [ExtImport::TEMPLATE_HEAD];
                    foreach (Db::all('SELECT * FROM ext_results WHERE race_id = ? ORDER BY seq', [$a['race_id']]) as $r)
                        $rows[] = [Source::DISCS[$r['disc']] ?? $r['disc'], $r['cat'], $r['gender'] === 'F' ? 'Žena' : 'Muž', $r['status'] ?: ($r['place'] === null ? null : (int)$r['place']), $r['first_name'], $r['last_name'],
                            $r['birth_year'] === null ? null : (int)$r['birth_year'], $r['club'], $r['member_no'], $r['nat'], $r['time']];
                    return self::out('vysledky-' . $st['race']['slug'], $a['format'], ['Komplet' => $rows]);
                },
            ],
            'extTemplate' => [
                'auth' => 'admin',
                'ret' => '{ name: string; data: string }',
                'run' => fn() => ['name' => 'vysledky-serial.xlsx', 'data' => base64_encode(Xlsx::build([
                    'Výsledky' => [ExtImport::TEMPLATE_HEAD, ['Long distance', 'Open', 'Muž', 1, 'Petr', 'Novák', 1990, 'SUP Klub Praha', '1234', 'CZE', '1:02:15']],
                    'Návod' => [['Jak vyplnit výsledky závodu mimo aplikaci'], [],
                        ['Disciplína', 'Sprint, Technical race, Long distance, Prone Sprint, Prone Technical, Prone Long (nebo S, T, LD, PS, PT, PL). Bez sloupce zvolíte disciplínu pro celý soubor.'],
                        ['Kategorie', 'Děti, Open, Sport, ParaSup (bez sloupce = Open). Může být i „Open muži“, „Ž Sport“…'], ['Pohlaví', 'Muž / Žena (M, Ž, Men, Women…).'],
                        ['Pořadí', 'Pořadí v kategorii a pohlaví. Když chybí, dopočítá se z celkového pořadí nebo z času. DNF, DNS, DSQ místo pořadí.'],
                        ['Jméno, Příjmení', 'Nebo jeden sloupec „Jméno a příjmení“ / „Příjmení a jméno“, případně „Novák, Petr“.'],
                        ['Rok narození, Klub, Členské číslo, Stát', 'Nepovinné – podle členského čísla nebo jména a roku se výsledek spojí s osobou v evidenci.'],
                        ['Čas', 'Nepovinný (1:02:15, 62:15.4).'], [], ['Vzorový řádek 2 smažte nebo přepište.']],
                ]))],
            ],

            // ---------- veřejné ----------
            'publicCalendar' => [
                'auth' => 'public', 'rate' => [1200, 600],
                'ret' => '{ org: string; nat: string; races: ' . self::CAL . '[]; series: { slug: string; name: string; year: number; short: string; main: boolean }[]; ranking: boolean }',
                'run' => fn() => ['org' => (string)(Config::get('org', [])['name'] ?? ''), 'nat' => People::nat(),
                    'races' => array_values(array_map(fn($x) => array_diff_key($x, ['hidden' => 1]), Calendar::items(false))),
                    'series' => array_map(fn($x) => ['slug' => $x['slug'], 'name' => $x['name'], 'year' => (int)$x['year'], 'short' => (string)$x['short'] ?: Series::shortOf($x['name']), 'main' => (int)$x['main'] === 1],
                        Db::all("SELECT slug, name, year, short, main FROM series WHERE status <> 'hidden' ORDER BY year DESC, main DESC, name")),
                    'ranking' => (bool)Db::val('SELECT 1 FROM races WHERE rank_on = 1 LIMIT 1')],
            ],
            'publicSeries' => [
                'auth' => 'public', 'rate' => [1200, 600],
                'args' => ['slug' => ['type' => 'string', 'max' => 80, 'opt' => true, 'def' => '']],
                'ret' => '{ list: { slug: string; name: string; year: number; short: string; main: boolean }[]; cup: ' . self::SDATA . ' | null }',
                'run' => fn(array $a) => self::publicSeries($a['slug']),
            ],
            'publicRanking' => [
                'auth' => 'public', 'rate' => [1200, 600],
                'args' => ['date' => ['type' => 'string', 'max' => 10, 'opt' => true, 'def' => ''], 'nat' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => '']],
                'ret' => '{ ref: string; from: string; weeks: number; best: number; today: string; date: string; nat: string; nats: { nat: string; n: number }[]; '
                    . 'races: { id: string; name: string; slug: string; date: string; ext: boolean; open: number; sport: number; fq: boolean }[]; tables: { name: string; rows: ' . self::RROW . '[] }[] }',
                'run' => function (array $a) {
                    $d = Ranking::dateArg($a['date']);
                    $nat = preg_match('/^[A-Z]{3}$/', strtoupper($a['nat'])) ? strtoupper($a['nat']) : '';
                    $P = Ranking::publicView(Ranking::at($d));
                    $hidden = array_flip(array_column(Db::all('SELECT id FROM races WHERE hidden = 1'), 'id'));
                    $P['races'] = array_values(array_map(fn($r) => isset($hidden[$r['id']]) ? ['name' => '—', 'slug' => ''] + $r : $r, $P['races']));
                    $by = [];
                    foreach ($P['tables'] as $t) $by[$t['name']] = $t['rows'];
                    [$T, $nats] = Ranking::filterNat($by, $nat, fn($r) => (string)$r['nat']);
                    $P['tables'] = array_map(fn($k, $v) => ['name' => $k, 'rows' => $v], array_keys($T), $T);
                    return $P + ['today' => date('Y-m-d'), 'date' => $d ?? '', 'nat' => $nat, 'nats' => $nats];
                },
            ],
            // 2.9.0: veřejné profily závodníků (jako 0.21 zavodnik.php) – bez ročníku, členského čísla a kontaktů
            'publicProfile' => [
                'auth' => 'public', 'rate' => [1200, 600],
                'args' => ['p' => ['type' => 'string', 'max' => 120]],
                'ret' => '{ hid: string; slug: string; name: string; club: string; nat: string; grp: string; sub: string; since: number | null; last: string | null; photo: string; '
                    . 'stats: { races: number; starts: number; wins: number; podiums: number; seasons: number }; '
                    . 'upcoming: { date: string; date_to: string; race: string; slug: string; place: string; grp: string; no: number | null; discs: string[] }[]; '
                    . 'rows: { date: string; race: string; slug: string; ext: boolean; disc: string; grp: string; sub: string; place: number | null; st: string; res: string; pts: { s: string; v: number; m: boolean }[] }[] }',
                'run' => fn(array $a) => \Sup\Fed\Profiles::show($a['p']) ?? throw new ApiError('NOT_FOUND', I18n::t('prof.not_found')),
            ],
            'publicPeople' => [
                'auth' => 'public', 'rate' => [600, 600],
                'args' => ['q' => ['type' => 'string', 'max' => 80]],
                'ret' => '{ rows: { slug: string; name: string; club: string; nat: string; starts: number; last: string | null; next: string; photo: string }[] }',
                'run' => fn(array $a) => ['rows' => mb_strlen(trim($a['q'])) < 2 ? [] : \Sup\Fed\Profiles::search($a['q'])],
            ],
            'publicExt' => [
                'auth' => 'public', 'rate' => [1200, 600],
                'args' => ['slug' => ['type' => 'string', 'max' => 80]],
                'ret' => '{ race: { name: string; slug: string; date_from: string; date_to: string; place: string; country: string; web: string; cups: { short: string; name: string; main: boolean; final: boolean; pts: number }[] }; '
                    . 'discs: { disc: string; groups: { group: string; rows: { place: number | null; status: string; name: string | null; club: string; nat: string; time: string; pts: number[] }[] }[] }[] }',
                'run' => function (array $a) {
                    $race = Db::one('SELECT * FROM races WHERE slug = ? AND external = 1 AND hidden = 0', [$a['slug']]) ?? throw new ApiError('NOT_FOUND');
                    $cups = Series::ofRace($race['id'], true);
                    Series::freshRace($race['id']);
                    $pts = [];
                    foreach ($cups as $ci => $m) foreach (Db::all('SELECT disc, person_id, pts FROM series_results WHERE race_id = ? AND series_id = ?', [$race['id'], $m['id']]) as $x) $pts[$x['disc'] . '|' . $x['person_id']][$ci] = (int)$x['pts'];
                    $by = [];
                    foreach (Db::all('SELECT * FROM ext_results WHERE race_id = ? ORDER BY place IS NULL, place, seq', [$race['id']]) as $x) {
                        $p = $x['person_id'] ? People::get($x['person_id']) : null;
                        $pub = (int)$x['pub'] === 1;
                        $by[$x['disc']][Source::group($x['cat'], $x['gender'])][] = ['place' => $x['place'] === null ? null : (int)$x['place'], 'status' => $x['status'],
                            'name' => $pub ? ($p ? trim($p['last'] . ' ' . $p['first']) : trim($x['last_name'] . ' ' . $x['first_name'])) : null, 'club' => $pub ? ($p && $p['club'] !== '' ? $p['club'] : $x['club']) : '',
                            'nat' => $pub ? (($p['nat'] ?? '') ?: ($x['nat'] ?: People::nat())) : '', 'time' => $x['time'],
                            'pts' => array_map(fn($ci) => $pts[$x['disc'] . '|' . $x['person_id']][$ci] ?? 0, array_keys($cups))];
                    }
                    $discs = [];
                    foreach (array_keys(Source::DISCS) as $d) {
                        if (!isset($by[$d])) continue;
                        $groups = [];
                        foreach (Source::groups() as $g) if (isset($by[$d][$g])) $groups[] = ['group' => $g, 'rows' => $by[$d][$g]];
                        $discs[] = ['disc' => $d, 'groups' => $groups];
                    }
                    $s = json_decode((string)$race['settings'], true) ?: [];
                    return ['race' => ['name' => $race['name'], 'slug' => $race['slug'], 'date_from' => $race['date_from'], 'date_to' => $race['date_to'] ?: $race['date_from'], 'place' => (string)$race['place'],
                        'country' => (string)$race['country'], 'web' => (string)($s['public_url'] ?? ''),
                        'cups' => array_map(fn($m) => ['short' => $m['short'], 'name' => $m['name'] . ' ' . $m['year'], 'main' => $m['main'], 'final' => $m['final'], 'pts' => $m['pts']], $cups)], 'discs' => $discs];
                },
            ],
        ];
    }
}
