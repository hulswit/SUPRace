<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Api\ApiError;
use Sup\Core\Config;
use Sup\Core\Db;

/**
 * Body vítěze podle kvality startovního pole (převzato z 0.21.x). U závodu v seriálu (series_races.value_mode = 'field') se hodnota spočítá zvlášť
 * pro každou tabulku rankingu (Muži, Ženy, Chlapci, Dívky, Sport – muži / ženy, Prone – muži / ženy):
 *
 *   B = základ + bonus × min(1; ΣR_i / R_ref)^p, zaokrouhleno na celé body (0.17.5; dříve min(strop; základ + bonus × x))
 *
 * p = strmost (rules.fq.exp, 1–3, výchozí 1 = lineárně): čím vyšší, tím rychleji body klesají se slabším polem; nejsilnější pole dál dává
 * základ + bonus (omezeno stropem), nejslabší základ.
 *
 * R_i = body N nejlepších (výchozí 5) přihlášených závodníků dané tabulky v rankingu zmrazeném k datu závodu (jen závody, které začaly před ním);
 * přihlášení = všechny nesmazané přihlášky (u závodu mimo aplikaci všechny řádky importovaných výsledků). R_ref = součet Top N téže tabulky
 * ve stejném zmrazeném rankingu. Bez rankingu (R_ref = 0) nebo bez přihlášených = základ.
 *
 * Parametry jsou v pravidlech seriálu (rules.fq): top N a pro každý druh tabulky [základ, bonus, strop] – open (Muži, Ženy, Prone),
 * kids (Chlapci, Dívky), sport (Sport – muži / ženy, i ParaSup).
 *
 * I hodnota závodu v rankingu bez seriálu (races.rank_mode = 'field', sid = '' – parametry z nastavení rankingu fed.rank_fq).
 *
 * Hodnota závodu vstupuje do rankingu (je-li seriál zdrojem hodnoty závodu) a ranking do hodnoty pozdějších závodů – výpočet je proto rekurzivní
 * jen do minulosti (zmrazený ranking obsahuje jen dřívější závody) a v jednom výpočtu se mezivýsledky pamatují (scope).
 */
final class FieldQuality
{
    public const MODES = ['fixed', 'field'];
    public const DEF = ['top' => 5, 'exp' => 1.0, 'open' => [1000, 2000, 3000], 'kids' => [1000, 2000, 3000], 'sport' => [250, 500, 750]];
    public const KINDS = ['open' => 'Open, Prone', 'kids' => 'Děti', 'sport' => 'Sport'];

    private static int $depth = 0;
    private static array $memo = [];
    private static array $busy = [];

    /** Začátek / konec výpočtu, ve kterém se mezivýsledky pamatují (vnořené volání sdílí paměť nejvnějšího). */
    public static function enter(): void
    {
        if (self::$depth++ === 0) { self::$memo = []; self::$busy = []; }
    }

    public static function leave(): void
    {
        self::$depth = max(0, self::$depth - 1);
    }

    /** Parametry vzorce z pravidel seriálu (s výchozími hodnotami). */
    public static function params(array $rules): array
    {
        $f = is_array($rules['fq'] ?? null) ? $rules['fq'] : [];
        $out = ['top' => max(1, min(20, (int)($f['top'] ?? 0) ?: self::DEF['top']))];
        $out['exp'] = is_numeric($f['exp'] ?? null) ? round(max(1.0, min(3.0, (float)$f['exp'])), 1) : self::DEF['exp'];
        foreach (array_keys(self::KINDS) as $k) {
            $v = is_array($f[$k] ?? null) ? array_values($f[$k]) : [];
            $d = self::DEF[$k];
            $base = isset($v[0]) ? max(0, (int)$v[0]) : $d[0];
            $bonus = isset($v[1]) ? max(0, (int)$v[1]) : $d[1];
            $cap = isset($v[2]) ? max(1, (int)$v[2]) : $d[2];
            $out[$k] = [$base, $bonus, max($cap, min($base, 10000))];
        }
        return $out;
    }

    /** Parametry pro seriál, nebo pro ranking (sid = 0; nastavení rank_fq, 0.17.7). */
    public static function paramsFor(string $sid): array
    {
        if ($sid !== '') return self::params(Series::rules(Series::find($sid)));
        return self::params(['fq' => (array)(Config::get('fed', [])['rank_fq'] ?? [])]);
    }

    /** Ověří a znormalizuje parametry z formuláře seriálu. */
    public static function validate(mixed $in): array
    {
        $in = is_array($in) ? $in : [];
        $top = trim((string)($in['top'] ?? self::DEF['top']));
        if (!preg_match('/^\d{1,2}$/', $top) || (int)$top < 1 || (int)$top > 20) throw new ApiError('VALIDATION', 'Počet nejlepších závodníků ve vzorci musí být 1–20.', ['fq.top' => 'Počet nejlepších závodníků ve vzorci musí být 1–20.']);
        $out = ['top' => (int)$top];
        $exp = str_replace(',', '.', trim((string)($in['exp'] ?? self::DEF['exp'])));
        if (!preg_match('/^\d(\.\d+)?$/', $exp) || (float)$exp < 1 || (float)$exp > 3) throw new ApiError('VALIDATION', 'Strmost vzorce musí být číslo 1–3 (např. 1,5).', ['fq.exp' => 'Strmost vzorce musí být číslo 1–3 (např. 1,5).']);
        $out['exp'] = round((float)$exp, 1);
        foreach (self::KINDS as $k => $label) {
            $v = is_array($in[$k] ?? null) ? array_values($in[$k]) : self::DEF[$k];
            $n = [];
            foreach (['základ', 'bonus', 'strop'] as $i => $what) {
                $x = trim((string)($v[$i] ?? self::DEF[$k][$i]));
                if (!preg_match('/^\d{1,5}$/', $x) || (int)$x > 10000) throw new ApiError('VALIDATION', "Vzorec ($label): $what musí být celé číslo 0–10 000.", ['fq.' . $k => "Vzorec ($label): $what musí být celé číslo 0–10 000."]);
                $n[] = (int)$x;
            }
            if ($n[2] < 1) throw new ApiError('VALIDATION', "Vzorec ($label): strop musí být aspoň 1.", ['fq.' . $k => "Vzorec ($label): strop musí být aspoň 1."]);
            if ($n[2] < $n[0]) throw new ApiError('VALIDATION', "Vzorec ($label): strop nesmí být nižší než základ.", ['fq.' . $k => "Vzorec ($label): strop nesmí být nižší než základ."]);
            $out[$k] = $n;
        }
        return $out;
    }

    /** Druh tabulky rankingu pro parametry vzorce. */
    public static function kind(string $table): string
    {
        if ($table === 'Chlapci' || $table === 'Dívky') return 'kids';
        if (str_starts_with($table, 'Sport')) return 'sport';
        return 'open';
    }

    /** Vzorec: min(strop; základ + bonus × min(1; sum / ref)^exp), celé body. Při exp = 1 a sum ≤ ref totéž co dřív. */
    public static function formula(int $sum, int $ref, array $p, float $exp = 1.0): int
    {
        [$base, $bonus, $cap] = $p;
        if ($ref <= 0) return (int)round(min($cap, $base));
        $x = $sum / $ref;
        if ($exp != 1.0) $x = min(1.0, $x) ** $exp;   // strmost: slabší pole ztrácí rychleji; silnější než reference = plný bonus
        return (int)round(min($cap, $base + $bonus * $x));
    }

    /**
     * Přihlášení závodníci po tabulkách rankingu: [tabulka => [klíč osoby => {name, pub, no}]].
     * Závod v aplikaci = nesmazané přihlášky (disciplíny SUP / Prone zvlášť), mimo aplikaci = řádky importovaných výsledků.
     */
    public static function entrants(array $race): array
    {
        $out = [];
        $rid = $race['id'];
        if ((int)($race['external'] ?? 0)) {
            foreach (Db::all('SELECT * FROM ext_results WHERE race_id = ?', [$rid]) as $x) {
                $t = Ranking::table((string)$x['cat'], (string)$x['gender'], Source::isProne((string)$x['disc']));
                if ($t === '' || !$x['person_id']) continue;
                $out[$t][$x['person_id']] ??= ['name' => trim($x['last_name'] . ' ' . $x['first_name']), 'pub' => (int)$x['pub'] === 1, 'no' => null];
            }
            return $out;
        }
        $discs = [];
        foreach (Db::all('SELECT ee.entry_id, re.code FROM entry_events ee JOIN race_events re ON re.id = ee.event_id WHERE re.race_id = ?', [$rid]) as $d) $discs[$d['entry_id']][] = $d['code'];
        foreach (Db::all("SELECT e.id, e.person_id, e.bib, e.consent_publish, c.code AS cat, p.gender, p.first_name, p.last_name FROM entries e JOIN persons p ON p.id = e.person_id
            LEFT JOIN categories c ON c.id = e.category_id WHERE e.race_id = ? AND e.status <> 'cancelled'", [$rid]) as $e) {
            $tables = [];
            foreach ($discs[$e['id']] ?? [] as $d) {
                if (!isset(Source::DISCS[$d])) continue;
                $tables[Ranking::table((string)$e['cat'], (string)$e['gender'], Source::isProne($d))] = true;
            }
            foreach (array_keys($tables) as $t) {
                if ($t === '') continue;
                $out[$t][$e['person_id']] ??= ['name' => trim($e['last_name'] . ' ' . $e['first_name']), 'pub' => (int)$e['consent_publish'] === 1, 'no' => $e['bib'] === null ? null : (int)$e['bib']];
            }
        }
        return $out;
    }

    /**
     * Hodnoty závodu v seriálu podle kvality pole. $race: id, date_from, external. $sid: seriál (pravidla s parametry).
     * @return array{date: ?string, top: int, vals: array<string,int>, tables: array<string, array>, open: int, sport: int}
     */
    public static function calc(array $race, string $sid, bool $estimate = false): array
    {
        $rid = $race['id'];
        $mk = $rid . '|' . $sid . ($estimate ? '|e' : '');
        self::enter();
        try {
            if (isset(self::$memo[$mk])) return self::$memo[$mk];
            $p = self::paramsFor($sid);
            $date = (string)($race['date_from'] ?? '') ?: null;
            if ($estimate) $date = date('Y-m-d');   // 0.17.4: odhad – dnešní ranking (jako by se jelo dnes)
            if (isset(self::$busy[$rid]) || $date === null) return self::$memo[$mk] = self::empty($p, $date) + ['est' => $estimate];   // pojistka proti zacyklení
            self::$busy[$rid] = true;
            try {
                $R = $estimate ? Ranking::compute() : Ranking::compute($date);
            } finally {
                unset(self::$busy[$rid]);
            }
            $N = $p['top'];
            $map = (array)($R['map'] ?? []);   // spojení osob: z výpočtu může přijít jako objekt (prázdná mapa pro JSON)
            $ent = self::entrants($race);
            $out = self::empty($p, $date) + ['est' => $estimate];
            foreach (Ranking::TABLES as $t) {
                $rows = $R['tables'][$t] ?? [];
                $pts = []; $info = [];
                foreach ($rows as $r) { $pts[$r['p']] = (int)$r['pts']; $info[$r['p']] = $r; }
                $refRows = array_slice(array_values(array_filter($rows, fn($r) => (int)$r['pts'] > 0)), 0, $N);
                $ref = array_sum(array_map(fn($r) => (int)$r['pts'], $refRows));
                $list = [];
                foreach ($ent[$t] ?? [] as $key => $e) {
                    $c = $map[$key] ?? $key;
                    if (isset($list[$c])) continue;
                    $list[$c] = ['name' => $e['name'], 'pub' => $e['pub'], 'no' => $e['no'], 'pts' => $pts[$c] ?? 0];
                }
                if (!$list) continue;
                $all = array_values($list);
                usort($all, fn($a, $b) => $b['pts'] <=> $a['pts'] ?: strcmp($a['name'], $b['name']));
                $top = array_slice(array_values(array_filter($all, fn($x) => $x['pts'] > 0)), 0, $N);
                $sum = array_sum(array_column($top, 'pts'));
                $kp = $p[self::kind($t)];
                $v = self::formula($sum, $ref, $kp, $p['exp']);
                $out['vals'][$t] = $v;
                $out['tables'][$t] = ['v' => $v, 'sum' => $sum, 'ref' => $ref, 'x' => $ref > 0 ? round($sum / $ref, 3) : 0, 'n' => count($all), 'base' => $kp[0], 'bonus' => $kp[1], 'cap' => $kp[2], 'top' => $top];
            }
            $mx = function (bool $sport) use ($out): int {
                $v = 0;
                foreach ($out['vals'] as $t => $x) if ((self::kind($t) === 'sport') === $sport) $v = max($v, $x);
                return $v;
            };
            $out['open'] = $mx(false) ?: $p['open'][0];
            $out['sport'] = $mx(true) ?: $p['sport'][0];
            return self::$memo[$mk] = $out;
        } finally {
            self::leave();
        }
    }

    /**
     * Hodnota k zobrazení (0.17.4): do dne závodu odhad podle aktuálních přihlášek a dnešního rankingu, od dne závodu konečná hodnota
     * (ranking zmrazený k datu závodu). Body seriálu a rankingu se počítají vždy z konečné hodnoty (calc bez odhadu).
     */
    public static function display(array $race, string $sid): array
    {
        $from = (string)($race['date_from'] ?? '');
        return self::calc($race, $sid, $from !== '' && $from > date('Y-m-d'));
    }

    private static function empty(array $p, ?string $date): array
    {
        return ['date' => $date, 'top' => $p['top'], 'exp' => $p['exp'], 'params' => $p, 'vals' => [], 'tables' => [], 'open' => $p['open'][0], 'sport' => $p['sport'][0]];
    }

    /** Hodnota pro tabulku rankingu (tabulka bez přihlášených = základ jejího druhu). */
    public static function value(array $calc, string $table): int
    {
        return $calc['vals'][$table] ?? $calc['params'][self::kind($table)][0];
    }

    /** Hodnota pro skupinu výsledků závodu (Open – Muži, Sport – Ženy …) a disciplínu. */
    public static function groupValue(array $calc, string $group, string $disc): int
    {
        [$cat, $cls] = array_pad(explode(' – ', $group), 2, '');
        $gender = in_array($cls, ['Muži', 'Chlapci'], true) ? 'M' : (in_array($cls, ['Ženy', 'Dívky'], true) ? 'F' : '');
        $t = Ranking::table($cat, $gender, in_array($disc, Ranking::PRONE, true));
        return $t === '' ? 0 : self::value($calc, $t);
    }

    /**
     * Podoba pro výstup: veřejně bez osobních údajů – jméno jen se souhlasem se zveřejněním, jinak startovní číslo (nebo nic).
     */
    public static function view(array $calc, bool $admin): array
    {
        $tables = [];
        foreach ($calc['tables'] as $t => $x) {
            // veřejně (0.17.4) jen kategorie, počet přihlášených a body vítěze – bez pětice a mezisoučtů
            $tables[] = $admin ? ['table' => $t] + $x : ['table' => $t, 'n' => $x['n'], 'v' => $x['v']];
        }
        return ['date' => $calc['date'], 'est' => !empty($calc['est']), 'top' => $calc['top'], 'exp' => $calc['exp'] ?? 1.0, 'open' => $calc['open'], 'sport' => $calc['sport'], 'tables' => $tables];
    }
}
