<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Ulid;

/**
 * 2.9.80 – čipová časomíra, etapa 1: čísla čipů u přihlášek (párování), formát průjezdů nastavitelný pro různé systémy
 * (výchozí RACE RESULT – záznam průjezdu z dekodéru „PassingNo;Bib/TranspCode;Date;Time;EventID;Hits;MaxRSSI;InternalData;IsActive;Channel;LoopID;…“),
 * načtení průjezdů ze souboru a jejich vyhodnocení do long distance (cíl = první průjezd po startu vlny + nejkratší čas, opakovaná čtení se slijí).
 * 2.9.81 – etapa 2: průjezdy živě z mostu u dekodéru (tools „most-cipy.py“, PIN čipové časomíry) – push(): stejné čtení řádků (parse)
 * a vyhodnocení (apply), stav mostu (poslední spojení, odchylka hodin dekodéru) v DATA_DIR/cache/chiplive-<závod>.json.
 */
final class Chips
{
    public const PRESETS = [
        // RACE RESULT dekodér (TCP 3601 / soubor průjezdů): 1 číslo průjezdu, 2 číslo nebo kód čipu, 3 datum, 4 čas, … 11 smyčka (LoopID)
        'raceresult' => ['delim' => ';', 'header' => false, 'c_chip' => 2, 'c_date' => 3, 'c_time' => 4, 'c_loc' => 11, 'tfmt' => 'hms'],
        // obecný CSV export: čip, čas
        'csv' => ['delim' => 'auto', 'header' => true, 'c_chip' => 1, 'c_date' => 0, 'c_time' => 2, 'c_loc' => 0, 'tfmt' => 'hms'],
    ];
    public const TFMT = ['hms', 'sec', 'ms', 'iso'];
    public const DELIM = ['auto', ';', ',', 'tab', '|'];

    public static function cfg(array $settings): array
    {
        $c = (array)($settings['chip'] ?? []);
        $p = self::PRESETS[$c['preset'] ?? 'raceresult'] ?? self::PRESETS['raceresult'];
        $int = fn($k, $min, $max, $def) => max($min, min($max, (int)($c[$k] ?? $def)));
        return [
            'preset' => isset(self::PRESETS[$c['preset'] ?? '']) || ($c['preset'] ?? '') === 'custom' ? $c['preset'] : 'raceresult',
            'bib' => (bool)($c['bib'] ?? false),
            'delim' => in_array($c['delim'] ?? null, self::DELIM, true) ? $c['delim'] : $p['delim'],
            'header' => (bool)($c['header'] ?? $p['header']),
            'c_chip' => $int('c_chip', 1, 50, $p['c_chip']),
            'c_date' => $int('c_date', 0, 50, $p['c_date']),
            'c_time' => $int('c_time', 1, 50, $p['c_time']),
            'c_loc' => $int('c_loc', 0, 50, $p['c_loc']),
            'tfmt' => in_array($c['tfmt'] ?? null, self::TFMT, true) ? $c['tfmt'] : $p['tfmt'],
            'offset' => $int('offset', -86_400_000, 86_400_000, 0),
            'locs' => trim((string)($c['locs'] ?? '')),
            'dedup' => $int('dedup', 0, 600, 5),
            'min' => $int('min', 0, 7200, 30),
            // 2.9.83: čip = startovní číslo – kód sady: čip = předpona + (číslo + posun), např. Sport „S12“ nebo „1012“ (čísla se v sadách opakují)
            'sets' => self::setRules($c['sets'] ?? []),
        ];
    }

    /** Pravidla sad {group_id: {pre, add}} – jen neprázdná (předpona A–Z 0–9 do 8 znaků, posun 0–999999). */
    private static function setRules(mixed $in): array
    {
        $out = [];
        foreach (is_array($in) ? $in : [] as $g => $r) {
            if (!is_string($g) || !preg_match('/^[0-9A-Z]{26}$/', $g) || !is_array($r)) continue;
            $pre = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string)($r['pre'] ?? '')));
            $add = max(0, min(999_999, (int)($r['add'] ?? 0)));
            if ($pre !== '' || $add > 0) $out[$g] = ['pre' => substr($pre, 0, 8), 'add' => $add];
        }
        return $out;
    }

    /**
     * Čip → startovní číslo a sady (režim „čip nese startovní číslo“). Sady s pravidlem: čip = předpona + (číslo + posun);
     * vyhrává nejdelší sedící předpona, pak největší posun. Čip bez předpony a posunu = číslo v sadách bez pravidla (null = kterákoli).
     * @return array{bib:int, sets:?array}|null
     */
    public static function bibOf(array $cfg, string $chip, array $groups): ?array
    {
        $best = null; $key = null;
        $plain = array_values(array_diff($groups, array_keys($cfg['sets'])));
        foreach ([...array_map(fn($g) => [$g, $cfg['sets'][$g]], array_keys($cfg['sets'])), [null, ['pre' => '', 'add' => 0]]] as [$g, $r]) {
            if ($r['pre'] !== '' && !str_starts_with($chip, $r['pre'])) continue;
            $rest = substr($chip, strlen($r['pre']));
            if ($rest === '' || !ctype_digit($rest) || (int)$rest - $r['add'] <= 0) continue;
            $k = [strlen($r['pre']), $r['add']];
            if ($key !== null && $k < $key) continue;
            $sets = $g === null ? ($cfg['sets'] ? $plain : null) : [$g];
            if ($g === null && $cfg['sets'] && !$plain) continue;   // všechny sady mají pravidlo – holé číslo nepatří nikomu
            if ($key !== null && $k == $key) $best['sets'] = $best['sets'] === null || $sets === null ? null : array_values(array_unique([...$best['sets'], ...$sets]));
            else $best = ['bib' => (int)$rest - $r['add'], 'sets' => $sets];
            $key = $k;
        }
        return $best;
    }

    /** Čip, který pošle čip s číslem pro závodníka (pro export párování v režimu čip = číslo). */
    public static function chipOfBib(array $cfg, int $bib, ?string $group): string
    {
        $r = $group !== null ? ($cfg['sets'][$group] ?? null) : null;
        return ($r['pre'] ?? '') . ($bib + ($r['add'] ?? 0));
    }

    /** Číslo čipu: velká písmena, bez mezer; prázdné = null. */
    public static function norm(?string $chip): ?string
    {
        $c = strtoupper(preg_replace('/\s+/', '', (string)$chip));
        if ($c === '') return null;
        if (!preg_match('/^[A-Z0-9._:-]{1,32}$/', $c)) throw ApiError::of('VALIDATION', 'chip.bad', ['c' => mb_substr((string)$chip, 0, 40)]);
        return $c;
    }

    /** Čip v závodě jen u jedné přihlášky. */
    public static function checkFree(string $raceId, ?string $chip, ?string $entryId): void
    {
        if ($chip === null) return;
        $o = Db::one('SELECT e.id, e.bib FROM entries e WHERE e.race_id = ? AND e.chip = ? AND e.id <> ?', [$raceId, $chip, $entryId ?? '']);
        if ($o) { $m = I18n::t('chip.taken', ['c' => $chip, 'n' => $o['bib'] ?? '–']); throw new ApiError('VALIDATION', $m, ['chip' => $m]); }
    }

    /**
     * Jeden řádek souboru / dekodéru → průjezd {chip, raw (ms podle hodin dekodéru), loc} nebo null (záhlaví, prázdný, nečitelný).
     * $day = datum pro záznamy bez data (dekodér bez nastaveného data dává 0000-00-00) – den závodu.
     */
    public static function parse(array $cfg, string $line, string $day): ?array
    {
        $line = trim($line, "\r\n\t \u{feff}");
        if ($line === '') return null;
        $d = $cfg['delim'];
        if ($d === 'auto') $d = substr_count($line, ';') >= max(1, substr_count($line, ',')) ? ';' : (str_contains($line, "\t") ? "\t" : ',');
        elseif ($d === 'tab') $d = "\t";
        $f = array_map(fn($x) => trim($x, " \"'"), explode($d, $line));
        // RACE RESULT: odeslané průjezdy mohou mít na začátku značku (např. #P) – první pole bez číslice se vynechá
        if ($cfg['preset'] === 'raceresult' && isset($f[0]) && $f[0] !== '' && !preg_match('/\d/', $f[0])) array_shift($f);
        $col = fn(int $i) => $i > 0 ? ($f[$i - 1] ?? '') : '';
        $chip = strtoupper(preg_replace('/\s+/', '', $col($cfg['c_chip'])));
        if ($chip === '' || !preg_match('/^[A-Z0-9._:-]{1,32}$/', $chip)) return null;
        $raw = self::time($cfg['tfmt'], $col($cfg['c_time']), $col($cfg['c_date']), $day);
        if ($raw === null) return null;
        return ['chip' => $chip, 'raw' => $raw, 'loc' => mb_substr($col($cfg['c_loc']), 0, 20)];
    }

    /** Čas průjezdu → ms od 1970 (časové pásmo aplikace). */
    public static function time(string $fmt, string $t, string $date, string $day): ?int
    {
        $t = trim(str_replace(',', '.', $t));
        if ($t === '') return null;
        if ($fmt === 'ms') return ctype_digit($t) ? (int)$t : null;
        if ($fmt === 'iso') { $ts = strtotime($t); return $ts === false ? null : (int)round(((float)$ts + (preg_match('/\.(\d+)/', $t, $m) ? (float)('0.' . $m[1]) : 0)) * 1000); }
        $date = trim($date);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $dm) || $dm[1] === '0000') {
            if (preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})$/', $date, $dm)) $date = sprintf('%04d-%02d-%02d', $dm[3], $dm[2], $dm[1]);
            else $date = $day;
        }
        if ($fmt === 'sec') {
            if (!is_numeric($t)) return null;
            $ms = (int)round((float)$t * 1000);
        } else {
            if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T](.+)$/', $t, $m)) { $date = $m[1]; $t = $m[2]; }
            if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?(?:\.(\d{1,6}))?$/', $t, $m)) return null;
            $ms = (((int)$m[1] * 60 + (int)$m[2]) * 60 + (int)($m[3] ?? 0)) * 1000 + (isset($m[4]) ? (int)round((float)('0.' . $m[4]) * 1000) : 0);
        }
        $mid = strtotime($date . ' 00:00:00');
        return $mid === false ? null : $mid * 1000 + $ms;
    }

    /** Den závodu (datum pro průjezdy bez data). */
    private static function day(array $race): string { return (string)($race['date_from'] ?? '') ?: date('Y-m-d'); }

    /**
     * Načtení průjezdů z textu (soubor z dekodéru / časomíry). $save = uložit do chip_reads; jinak náhled.
     * Vrací počty a prvních 200 řádků s napojením na přihlášky.
     */
    public static function import(array $race, string $text, string $src, bool $save): array
    {
        $rid = (string)$race['id'];
        $cfg = self::cfg(json_decode((string)($race['settings'] ?? ''), true) ?: []);
        $locs = $cfg['locs'] === '' ? [] : array_map('trim', explode(',', $cfg['locs']));
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        if ($cfg['header'] && $lines) array_shift($lines);
        $byChip = self::chipMap($rid);
        $out = []; $n = ['lines' => 0, 'reads' => 0, 'bad' => 0, 'loc' => 0, 'known' => 0, 'unknown' => 0, 'dup' => 0, 'new' => 0];
        $now = time();
        foreach ($lines as $ln) {
            if (trim($ln) === '') continue;
            $n['lines']++;
            $p = self::parse($cfg, $ln, self::day($race));
            if (!$p) { $n['bad']++; continue; }
            if ($locs && !in_array($p['loc'], $locs, true)) { $n['loc']++; continue; }
            $n['reads']++;
            $e = self::resolve($cfg, $byChip, $p['chip'], $groups ??= self::groups((string)$race['id']));
            $e ? $n['known']++ : $n['unknown']++;
            $at = $p['raw'] + $cfg['offset'];
            $dup = (bool)Db::val('SELECT 1 FROM chip_reads WHERE race_id = ? AND chip = ? AND raw_ms = ? AND loc = ?', [$rid, $p['chip'], $p['raw'], $p['loc']]);
            if ($dup) $n['dup']++;
            elseif ($save) {
                Db::insert('chip_reads', ['race_id' => $rid, 'chip' => $p['chip'], 'at_ms' => $at, 'raw_ms' => $p['raw'], 'loc' => $p['loc'], 'src' => mb_substr($src, 0, 80), 'status' => '', 'event_ref' => null, 'created_at' => $now]);
                $n['new']++;
            } else $n['new']++;
            if (count($out) < 200) $out[] = ['chip' => $p['chip'], 'at' => $at, 'loc' => $p['loc'], 'bib' => $e['bib'] ?? null, 'entry_id' => $e['id'] ?? null, 'dup' => $dup];
        }
        return ['n' => $n, 'rows' => $out];
    }

    /** chip → {id, bib}; v režimu „čip = startovní číslo“ se přihláška hledá až při vyhodnocení (číslo se v sadách opakuje). */
    private static function chipMap(string $rid): array
    {
        $m = [];
        foreach (Db::all('SELECT id, bib, chip FROM entries WHERE race_id = ? AND chip IS NOT NULL', [$rid]) as $r) $m[$r['chip']] = ['id' => $r['id'], 'bib' => $r['bib'] === null ? null : (int)$r['bib']];
        return $m;
    }

    private static function resolve(array $cfg, array $byChip, string $chip, array $groups = []): ?array
    {
        if (isset($byChip[$chip])) return $byChip[$chip];
        if ($cfg['bib'] && ($b = self::bibOf($cfg, $chip, $groups))) return ['id' => null, 'bib' => $b['bib'], 'sets' => $b['sets']];
        return null;
    }

    private static function groups(string $rid): array { return array_column(Db::all('SELECT id FROM start_groups WHERE race_id = ?', [$rid]), 'id'); }

    /**
     * Vyhodnocení nezpracovaných průjezdů do long distance: první průjezd závodníka na trati nejdříve „min“ s po startu jeho vlny = cíl.
     * Průjezdy do „dedup“ s po cíli = opakované čtení; pozdější = po cíli (kolo, výjezd); před startem = brzy. Vrací počty.
     */
    public static function apply(array $race): array
    {
        $rid = (string)$race['id'];
        $cfg = self::cfg(json_decode((string)($race['settings'] ?? ''), true) ?: []);
        $reads = Db::all("SELECT * FROM chip_reads WHERE race_id = ? AND status IN ('', 'unknown', 'other', 'early') ORDER BY at_ms, id", [$rid]);
        $n = ['finish' => 0, 'dup' => 0, 'done' => 0, 'early' => 0, 'unknown' => 0, 'other' => 0];
        if (!$reads) return $n;
        $byChip = self::chipMap($rid);
        // stav long distance (hlavní i para / prone část – každá disciplína typu wave)
        $evs = Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind = 'wave'", [$rid]);
        $rows = [];   // entry_id → [event_id, start, fin, state, bib]
        foreach ($evs as $ev) foreach (Ld::project($race, $ev)['rows'] as $x)
            if (!($x['cancelled'] ?? false)) $rows[$x['id']] = ['ev' => $ev['id'], 'start' => $x['start'], 'fin' => $x['fin'], 'state' => $x['state'], 'bib' => $x['bib'], 'set' => $x['set']];
        $groups = self::groups($rid);
        $dev = 'chip:' . $rid;
        Db::exec('INSERT INTO devices (id, race_id, name, last_sync, created_at, user_label) VALUES (?, ?, ?, ?, ?, ?)
            ON CONFLICT(id) DO UPDATE SET last_sync = excluded.last_sync', [$dev, $rid, 'chip', time(), time(), I18n::t('chip.device')]);
        $cur = (int)Db::val('SELECT COALESCE(MAX(cursor), 0) FROM events WHERE race_id = ?', [$rid]);
        $mark = fn(array $r, string $st, ?string $ref = null) => Db::update('chip_reads', ['status' => $st, 'event_ref' => $ref], 'id = ?', [(int)$r['id']]);
        $touched = false;
        foreach ($reads as $r) {
            $at = (int)$r['at_ms'];
            $e = self::resolve($cfg, $byChip, (string)$r['chip'], $groups);
            if (!$e) { $mark($r, 'unknown'); $n['unknown']++; continue; }
            $id = $e['id'];
            if ($id === null) {   // čip = startovní číslo: závodník s tím číslem na trati (číslo se v sadách opakuje)
                $cand = array_keys(array_filter($rows, fn($x) => $x['bib'] === $e['bib'] && ($e['sets'] === null || in_array($x['set'], $e['sets'], true)) && $x['start'] !== null && $at >= $x['start']));
                $course = array_values(array_filter($cand, fn($k) => $rows[$k]['fin'] === null));
                $id = count($course) === 1 ? $course[0] : (count($cand) === 1 ? $cand[0] : null);
                if ($id === null) { $mark($r, $cand ? 'other' : 'unknown'); $n[$cand ? 'other' : 'unknown']++; continue; }
            }
            $x = $rows[$id] ?? null;
            if (!$x) { $mark($r, 'other'); $n['other']++; continue; }   // závodník bez long distance (např. jen rozjížďky)
            if ($x['start'] === null || $at < $x['start'] + $cfg['min'] * 1000) { $mark($r, 'early'); $n['early']++; continue; }
            if ($x['fin'] !== null) {
                $st = abs($at - (int)$x['fin']) <= $cfg['dedup'] * 1000 ? 'dup' : 'done';
                $mark($r, $st); $n[$st]++; continue;
            }
            $eid = Ulid::new(max(0, $at));
            Db::insert('events', ['id' => $eid, 'race_id' => $rid, 'event_id' => $x['ev'], 'device_id' => $dev, 'seq' => 0, 'at_ms' => $at, 'at_raw_ms' => (int)$r['raw_ms'],
                'server_at' => time(), 'cursor' => ++$cur, 'actor' => 'chip', 'type' => 'finish', 'start_id' => null, 'entrant_id' => $id,
                'data' => json_encode(['src' => 'chip', 'chip' => $r['chip']], JSON_UNESCAPED_UNICODE)]);
            $rows[$id]['fin'] = $at; $rows[$id]['state'] = 'done';
            $mark($r, 'used', $eid); $n['finish']++; $touched = true;
        }
        if ($touched) Db::exec('UPDATE races SET rev = rev + 1 WHERE id = ?', [$rid]);
        return $n;
    }

    /**
     * Hromadné párování „číslo;čip[;sada]“ (řádky z Excelu, CSV, soubor od poskytovatele časomíry). Vrací náhled / uložené počty a chyby.
     * 2.9.83: $cols = sloupce (od 1) čísla, čipu a sady (0 = bez sady) – soubory poskytovatelů mívají jiné pořadí.
     */
    public static function pairs(array $race, string $text, bool $save, array $cols = []): array
    {
        $cb = max(1, (int)($cols['bib'] ?? 1)) - 1; $cc = max(1, (int)($cols['chip'] ?? 2)) - 1; $cs = (int)($cols['set'] ?? 3) - 1;
        $rid = (string)$race['id'];
        $ents = Db::all("SELECT e.id, e.bib, e.chip, g.name AS gname, c.name AS cname FROM entries e LEFT JOIN start_groups g ON g.id = e.group_id LEFT JOIN categories c ON c.id = e.category_id WHERE e.race_id = ? AND e.status <> 'cancelled' AND e.bib IS NOT NULL", [$rid]);
        $rows = []; $errs = []; $seen = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $i => $ln) {
            if (trim($ln) === '') continue;
            $f = array_map(fn($x) => trim($x, " \t\"'"), preg_split('/[;,\t]/', $ln));
            $f = [$f[$cb] ?? '', $f[$cc] ?? '', $cs >= 0 ? ($f[$cs] ?? '') : ''];
            if (!ctype_digit($f[0])) { if ($i > 0 || !preg_match('/\p{L}/u', $ln)) $errs[] = I18n::t('chip.p_bad', ['r' => $i + 1]); continue; }   // záhlaví přeskočit
            try { $chip = self::norm($f[1]); } catch (ApiError $e) { $errs[] = I18n::t('chip.p_bad', ['r' => $i + 1]); continue; }
            if ($chip === null) { $errs[] = I18n::t('chip.p_bad', ['r' => $i + 1]); continue; }
            $set = mb_strtolower($f[2]);
            $m = array_values(array_filter($ents, fn($e) => (int)$e['bib'] === (int)$f[0] && ($set === '' || in_array($set, [mb_strtolower((string)$e['gname']), mb_strtolower((string)$e['cname'])], true))));
            if (count($m) !== 1) { $errs[] = I18n::t(count($m) ? 'chip.p_many' : 'chip.p_none', ['r' => $i + 1, 'n' => $f[0]]); continue; }
            if (isset($seen[$chip])) { $errs[] = I18n::t('chip.p_twice', ['r' => $i + 1, 'c' => $chip]); continue; }
            $seen[$chip] = true;
            $rows[] = ['id' => $m[0]['id'], 'bib' => (int)$m[0]['bib'], 'chip' => $chip, 'old' => $m[0]['chip']];
        }
        // čip, který má jiná přihláška a v souboru se jí nemění
        $mine = array_column($rows, 'id', 'chip');
        foreach ($ents as $e) if ($e['chip'] !== null && isset($mine[$e['chip']]) && $mine[$e['chip']] !== $e['id'] && !in_array($e['id'], array_column($rows, 'id'), true))
            $errs[] = I18n::t('chip.taken', ['c' => $e['chip'], 'n' => $e['bib']]);
        if ($save && !$errs) {
            $ids = array_column($rows, 'id');
            if ($ids) Db::exec('UPDATE entries SET chip = NULL WHERE race_id = ? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', [$rid, ...$ids]);
            foreach ($rows as $r) Db::update('entries', ['chip' => $r['chip'], 'updated_at' => time()], 'id = ?', [$r['id']]);
        }
        return ['rows' => array_slice($rows, 0, 500), 'count' => count($rows), 'changed' => count(array_filter($rows, fn($r) => $r['old'] !== $r['chip'])), 'errors' => array_slice($errs, 0, 50)];
    }

    /**
     * 2.9.83: párování pro emulátor dekodéru a poskytovatele časomíry – řádky „číslo;čip;sada“ (záhlaví), řazeno podle sady a čísla.
     * Přihlášky s čipem; v režimu „čip nese startovní číslo“ i ostatní s číslem (čip podle pravidel sad).
     */
    public static function export(array $race): array
    {
        $cfg = self::cfg(json_decode((string)($race['settings'] ?? ''), true) ?: []);
        $out = ['cislo;cip;sada'];
        $n = 0;
        foreach (Db::all("SELECT e.bib, e.chip, e.group_id, COALESCE(g.name, '') AS gname FROM entries e LEFT JOIN start_groups g ON g.id = e.group_id
            WHERE e.race_id = ? AND e.status <> 'cancelled' AND e.bib IS NOT NULL ORDER BY g.sort, e.bib", [(string)$race['id']]) as $e) {
            $chip = $e['chip'] ?? ($cfg['bib'] ? self::chipOfBib($cfg, (int)$e['bib'], $e['group_id']) : null);
            if ($chip === null) continue;
            $out[] = $e['bib'] . ';' . $chip . ';' . str_replace([';', "\n", "\r"], ' ', (string)$e['gname']);
            $n++;
        }
        return ['text' => implode("\r\n", $out) . "\r\n", 'count' => $n];
    }

    // ---------------- 2.9.81: živě z mostu ----------------

    /** Čas serveru v ms (testy ho nastaví). */
    public static ?int $now = null;
    private static function nowMs(): int { return self::$now ?? (int)floor(microtime(true) * 1000); }

    private static function liveFile(string $raceId): string { return DATA_DIR . '/cache/chiplive-' . preg_replace('/[^A-Z0-9]/', '', $raceId) . '.json'; }

    /** Poslední hlášení mostu (nebo null). */
    public static function live(string $raceId): ?array
    {
        $f = self::liveFile($raceId);
        $j = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
        return is_array($j) ? $j : null;
    }

    /**
     * Průjezdy z mostu: řádky tak, jak přišly z dekodéru / časomíry (čtou se podle nastavení formátu), uloží se (stejný průjezd podruhé se přeskočí)
     * a vyhodnotí; bez nových průjezdů se vyhodnocuje nejvýš jednou za 5 s (průjezdy čekající na start vlny).
     * $info: host, mode, ver, dec_n (počet průjezdů v dekodéru), dec (čas dekodéru „[yyyy-mm-dd;]hh:mm:ss.kkk“), age (ms od zjištění času), queue, err.
     */
    public static function push(array $race, array $lines, string $src, array $info): array
    {
        $rid = (string)$race['id'];
        $cfg = self::cfg(json_decode((string)($race['settings'] ?? ''), true) ?: []);
        $locs = $cfg['locs'] === '' ? [] : array_map('trim', explode(',', $cfg['locs']));
        $n = ['lines' => 0, 'saved' => 0, 'dup' => 0, 'bad' => 0, 'loc' => 0];
        $now = self::nowMs();
        foreach ($lines as $ln) {
            if (trim($ln) === '') continue;
            $n['lines']++;
            $p = self::parse($cfg, $ln, self::day($race));
            if (!$p) { $n['bad']++; continue; }
            if ($locs && !in_array($p['loc'], $locs, true)) { $n['loc']++; continue; }
            $ok = Db::exec('INSERT OR IGNORE INTO chip_reads (race_id, chip, at_ms, raw_ms, loc, src, status, event_ref, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?)',
                [$rid, $p['chip'], $p['raw'] + $cfg['offset'], $p['raw'], $p['loc'], mb_substr($src, 0, 80), '', intdiv($now, 1000)]);
            $ok ? $n['saved']++ : $n['dup']++;
        }
        $live = self::live($rid) ?? [];
        $applied = null;
        if ($n['saved'] || $now - (int)($live['applied'] ?? 0) >= 5000) { $applied = self::apply($race); $live['applied'] = $now; }
        $clock = null;
        if (preg_match('/(\d{1,2}):(\d{2}):(\d{2})(?:\.(\d{1,3}))?\s*$/', (string)($info['dec'] ?? ''), $m)) {
            // odchylka hodin dekodéru od serveru – jen čas dne (dekodér bez data hlásí 0000-00-00)
            $dec = (((int)$m[1] * 60 + (int)$m[2]) * 60 + (int)$m[3]) * 1000 + (int)str_pad($m[4] ?? '0', 3, '0');
            $at = $now - max(0, min(60000, (int)($info['age'] ?? 0)));
            $tod = $at - strtotime(date('Y-m-d', intdiv($at, 1000)) . ' 00:00:00') * 1000;
            $clock = ($dec - $tod) % 86_400_000;
            if ($clock > 43_200_000) $clock -= 86_400_000; elseif ($clock <= -43_200_000) $clock += 86_400_000;
        }
        $live = ['at' => $now, 'applied' => $live['applied'] ?? 0, 'since' => $now - (int)($live['at'] ?? 0) > 120000 ? $now : (int)($live['since'] ?? $now),
            'src' => mb_substr($src, 0, 80), 'host' => mb_substr((string)(($info['host'] ?? '') ?: ($live['host'] ?? '')), 0, 80), 'mode' => mb_substr((string)(($info['mode'] ?? '') ?: ($live['mode'] ?? '')), 0, 20),
            'ver' => mb_substr((string)(($info['ver'] ?? '') ?: ($live['ver'] ?? '')), 0, 20), 'dec_n' => isset($info['dec_n']) ? (int)$info['dec_n'] : ($live['dec_n'] ?? null), 'clock' => $clock ?? ($live['clock'] ?? null),
            'queue' => (int)($info['queue'] ?? 0), 'err' => mb_substr((string)($info['err'] ?? ''), 0, 200),
            'total' => (int)($live['total'] ?? 0) + $n['saved'], 'last' => $n['saved'] ? $now : (int)($live['last'] ?? 0)];
        $f = self::liveFile($rid);
        if (!is_dir(dirname($f))) @mkdir(dirname($f), 0775, true);
        @file_put_contents($f, json_encode($live), LOCK_EX);
        return ['n' => $n, 'applied' => $applied, 'now' => $now];
    }

    /** Po změně posunu hodin: přepočet časů průjezdů, které ještě nejsou dojezdem (zapsané dojezdy se opravují v long distance). */
    public static function reoffset(array $race, int $offset): int
    {
        return Db::exec("UPDATE chip_reads SET at_ms = raw_ms + ? WHERE race_id = ? AND status <> 'used'", [$offset, (string)$race['id']]);
    }

    /** Přehled: počty čipů a průjezdů podle stavu, posledních 300 průjezdů. */
    public static function state(array $race): array
    {
        $rid = (string)$race['id'];
        $st = array_column(Db::all('SELECT status, COUNT(*) AS n FROM chip_reads WHERE race_id = ? GROUP BY status', [$rid]), 'n', 'status');
        return [
            'cfg' => \Sup\Api\ChipApi::out(self::cfg(json_decode((string)($race['settings'] ?? ''), true) ?: [])),
            'presets' => self::PRESETS,
            'chips' => (int)Db::val('SELECT COUNT(*) FROM entries WHERE race_id = ? AND chip IS NOT NULL', [$rid]),
            'reads' => array_map('intval', $st),
            'live' => ($l = self::live($rid)) ? ['ago' => max(0, self::nowMs() - (int)$l['at']), 'since' => max(0, self::nowMs() - (int)($l['since'] ?? $l['at'])), 'src' => (string)$l['src'], 'host' => (string)$l['host'],
                'mode' => (string)$l['mode'], 'ver' => (string)$l['ver'], 'dec_n' => $l['dec_n'] ?? null, 'clock' => $l['clock'] ?? null, 'queue' => (int)$l['queue'], 'err' => (string)$l['err'],
                'total' => (int)$l['total'], 'last_ago' => $l['last'] ? max(0, self::nowMs() - (int)$l['last']) : null] : null,
            'last' => array_map(fn($r) => ['id' => (int)$r['id'], 'chip' => $r['chip'], 'at' => (int)$r['at_ms'], 'loc' => $r['loc'], 'status' => $r['status'], 'src' => $r['src']],
                Db::all('SELECT * FROM chip_reads WHERE race_id = ? ORDER BY at_ms DESC, id DESC LIMIT 300', [$rid])),
        ];
    }
}
