<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Core\Ulid;
use Sup\Core\I18n;
use Sup\Domain\Clubs;
use Sup\Domain\Fees;
use Sup\Domain\Persons;
use Sup\Domain\Races;
use Sup\Fed\Parse;
use Sup\Fed\Seeding;
use Sup\Ops\Sheet;

/**
 * Nástroje Registrace (2.8.0, převzato z 0.21): okno Ranking (nasazení ve skupině), hromadná přihláška z databáze (závodníci klubu)
 * a ze souboru (.xlsx / CSV / vložené z Excelu, s náhledem), hromadná úprava vybraných přihlášek s náhledem.
 * Kontakty se nevracejí – pořadatel vybírá jen podle jména, ročníku a klubu.
 */
final class EntryToolsApi
{
    private const CODES = ['Open', 'Sport', 'Děti', 'ParaSup'];
    private const FILE = ['type' => 'object', 'props' => ['name' => ['type' => 'string', 'max' => 200], 'data' => ['type' => 'string', 'max' => 8_000_000]], 'opt' => true];
    private const PREVIEW = '{ club: string; counts: Record<string, number>; consent: boolean | null; consent_found: boolean | null; '
        . 'rows: { row: number; name: string; birth_year: number | null; group: string; events: string[]; status: "new" | "update" | "same" | "check" | "error"; msg: string[]; changes: string[] }[]; '
        . 'missing: { id: string; seq: number; name: string }[] }';
    private const EDIT = '{ counts: Record<string, number>; items: { id: string; bib: number | null; name: string; status: "change" | "same" | "error"; changes: string[]; msg: string }[] }';

    public static function fns(): array
    {
        $eventsArg = ['type' => 'array', 'of' => ['type' => 'string', 'max' => 3], 'max' => 7];
        return [
            // ---------- ranking ----------
            'rankingSet' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => 'ulid', 'seed' => ['type' => 'int', 'min' => 1, 'max' => 99999, 'opt' => true, 'null' => true], 'shift' => ['type' => 'bool', 'opt' => true, 'def' => true]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $e = Db::one('SELECT * FROM entries WHERE id = ? AND race_id = ?', [$a['id'], $a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $n = $a['seed'] ?? null;
                    if ($n !== null && $a['shift']) {
                        // obsazené číslo: dosavadní N → N+1 … až do první mezery
                        $occ = [];
                        foreach (Db::all("SELECT id, seed FROM entries WHERE race_id = ? AND category_id IS ? AND status <> 'cancelled' AND id <> ? AND seed IS NOT NULL", [$a['race_id'], $e['category_id'], $e['id']]) as $o) $occ[(int)$o['seed']][] = $o['id'];
                        $chain = [];
                        for ($k = $n; isset($occ[$k]); $k++) $chain[] = $k;
                        foreach (array_reverse($chain) as $k) foreach ($occ[$k] as $oid) Db::update('entries', ['seed' => $k + 1, 'seed_src' => 'manual', 'updated_at' => time()], 'id = ?', [$oid]);
                    }
                    Db::update('entries', ['seed' => $n, 'seed_src' => $n !== null ? 'manual' : 'cleared', 'updated_at' => time()], 'id = ?', [$e['id']]);
                    Seeding::refresh(self::race($a['race_id']));
                    Audit::log('entry.ranking', $e['id'], ['seed' => [$e['seed'] !== null ? (int)$e['seed'] : null, $n]], $a['race_id']);
                    return null;
                },
            ],
            'rankingOp' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'category_id' => 'ulid', 'op' => ['type' => 'enum', 'values' => ['renumber', 'clear', 'rank']]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $list = Db::all("SELECT e.id, e.seed, e.seq, p.first_name, p.last_name FROM entries e JOIN persons p ON p.id = e.person_id
                        WHERE e.race_id = ? AND e.category_id = ? AND e.status <> 'cancelled'", [$a['race_id'], $a['category_id']]);
                    $now = time();
                    if ($a['op'] === 'renumber') {
                        // nejdřív s nasazením (bez mezer), za ně ostatní abecedně
                        $ranked = array_values(array_filter($list, fn($e) => $e['seed'] !== null));
                        usort($ranked, fn($x, $y) => [(int)$x['seed'], (int)$x['seq']] <=> [(int)$y['seed'], (int)$y['seq']]);
                        $rest = array_values(array_filter($list, fn($e) => $e['seed'] === null));
                        usort($rest, fn($x, $y) => [Clubs::norm($x['last_name']), Clubs::norm($x['first_name'])] <=> [Clubs::norm($y['last_name']), Clubs::norm($y['first_name'])]);
                        foreach ([...$ranked, ...$rest] as $i => $e) Db::update('entries', ['seed' => $i + 1, 'seed_src' => 'manual', 'updated_at' => $now], 'id = ?', [$e['id']]);
                    } elseif ($a['op'] === 'clear') {
                        foreach ($list as $e) Db::update('entries', ['seed' => null, 'seed_src' => 'cleared', 'updated_at' => $now], 'id = ?', [$e['id']]);
                    } else {
                        foreach ($list as $e) Db::update('entries', ['seed' => null, 'seed_src' => '', 'updated_at' => $now], 'id = ?', [$e['id']]);
                    }
                    Seeding::refresh(self::race($a['race_id']));
                    Audit::log('entry.ranking_group', null, ['category' => $a['category_id'], 'op' => $a['op'], 'count' => count($list)], $a['race_id']);
                    return null;
                },
            ],
            // ---------- hromadná přihláška z databáze ----------
            'clubRoster' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid', 'club' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => '']],
                'ret' => '{ club: string; clubs: string[]; year: number; kids_max: number; persons: { id: string; first_name: string; last_name: string; birth_year: number | null; gender: "M" | "F" | "X"; nation: string; '
                    . 'member: boolean; consent: boolean; code: string; last: { race: string; date: string } | null; in_race: { id: string; seq: number; off: boolean } | null }[] }',
                'run' => fn(array $a) => self::roster($a['race_id'], $a['club']),
            ],
            'clubCreate' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'club' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''],
                    'items' => ['type' => 'array', 'max' => 300, 'of' => ['type' => 'object', 'props' => ['person_id' => 'ulid', 'code' => ['type' => 'enum', 'values' => self::CODES], 'events' => $eventsArg]]],
                    'pay' => ['type' => 'enum', 'values' => ['online', 'cash']], 'consent' => ['type' => 'bool', 'opt' => true, 'def' => false], 'currency' => ['type' => 'enum', 'values' => ['CZK', 'EUR'], 'opt' => true, 'def' => 'CZK']],
                'ret' => '{ ids: string[]; count: number; vs: string; club: string }',
                'run' => fn(array $a) => self::clubCreate($a),
            ],
            // ---------- hromadná přihláška ze souboru ----------
            'bulkTemplate' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ name: string; data: string }',
                'run' => function (array $a) {
                    $bin = @file_get_contents(APP_DIR . '/templates/hromadna-prihlaska.xlsx');
                    if (!$bin) throw new ApiError('SERVER', 'Šablona hromadné přihlášky chybí (app/templates/hromadna-prihlaska.xlsx).');
                    return ['name' => 'hromadna-prihlaska-' . self::race($a['race_id'])['slug'] . '.xlsx', 'data' => base64_encode($bin)];
                },
            ],
            'bulkPreview' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid', 'file' => self::FILE, 'text' => ['type' => 'string', 'max' => 2_000_000, 'opt' => true, 'def' => ''],
                    'club' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''], 'consent' => ['type' => 'bool', 'opt' => true, 'null' => true]],
                'ret' => self::PREVIEW,
                'run' => function (array $a) {
                    $p = self::bulkParse($a);
                    foreach ($p['rows'] as &$r) unset($r['in']);
                    return $p;
                },
            ],
            'bulkSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'file' => self::FILE, 'text' => ['type' => 'string', 'max' => 2_000_000, 'opt' => true, 'def' => ''],
                    'club' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''], 'consent' => ['type' => 'bool', 'opt' => true, 'null' => true],
                    'pick' => ['type' => 'array', 'of' => ['type' => 'int', 'min' => 1, 'max' => 100000], 'max' => 2000], 'off' => ['type' => 'array', 'of' => 'ulid', 'max' => 2000, 'opt' => true, 'def' => []],
                    'club_pay' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => '{ created: number; updated: number; off: number; vs: string; ids: string[] }',
                'run' => fn(array $a) => self::bulkSave($a),
            ],
            // ---------- hromadná úprava ----------
            'entriesEditUndoState' => [
                'auth' => 'race', 'desk' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ count: number; at: number; until: number } | null',
                'run' => fn(array $a) => self::undoState($a['race_id']),
            ],
            'entriesEditUndo' => [
                'auth' => 'race', 'write' => true, 'desk' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ count: number; skipped: number; message: string }',
                'run' => fn(array $a) => self::undo($a['race_id']),
            ],
            'entriesEdit' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'ids' => ['type' => 'array', 'of' => 'ulid', 'max' => 2000], 'preview' => ['type' => 'bool', 'opt' => true, 'def' => true],
                    'set' => ['type' => 'object', 'props' => [
                        'club' => ['type' => 'string', 'max' => 120, 'opt' => true], 'code' => ['type' => 'enum', 'values' => self::CODES, 'opt' => true],
                        'nation' => ['type' => 'string', 'max' => 40, 'opt' => true], 'pay_method' => ['type' => 'enum', 'values' => ['', 'online', 'cash'], 'opt' => true],
                        'discount' => ['type' => 'string', 'max' => 20, 'opt' => true], 'consent_publish' => ['type' => 'bool', 'opt' => true], 'consent_photo' => ['type' => 'bool', 'opt' => true],
                        'status' => ['type' => 'enum', 'values' => ['ok', 'check'], 'opt' => true], 'currency' => ['type' => 'enum', 'values' => ['CZK', 'EUR'], 'opt' => true]], 'opt' => true, 'def' => []],
                    'events' => ['type' => 'object', 'props' => ['mode' => ['type' => 'enum', 'values' => ['add', 'remove', 'set']], 'list' => $eventsArg], 'opt' => true],
                    'note' => ['type' => 'string', 'max' => 500, 'opt' => true, 'def' => '']],
                'ret' => self::EDIT,
                'run' => fn(array $a) => self::edit($a),
            ],
        ];
    }

    // ---------------------------------------------------------------------------------------------

    private static function race(string $id): array
    {
        return Db::one('SELECT * FROM races WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
    }

    private static function year(array $race): int { return Races::year($race); }

    /** Navržená kategorie: z poslední přihlášky (když sedí věk), jinak podle věku. */
    public static function suggest(?string $last, ?int $by, int $year): string
    {
        $age = $by ? $year - $by : null;
        if ($last && in_array($last, self::CODES, true) && !($last === 'Děti' && $age !== null && $age > RegApi::KIDS_MAX_AGE)) return $last;
        return $age !== null && $age <= RegApi::KIDS_MAX_AGE ? 'Děti' : 'Open';
    }

    /** Kódy disciplín závodu → id. */
    private static function events(string $rid): array
    {
        return array_column(Db::all('SELECT id, code FROM race_events WHERE race_id = ?', [$rid]), 'id', 'code');
    }

    public static function roster(string $rid, string $club): array
    {
        $race = self::race($rid);
        $year = self::year($race);
        $clubs = array_column(Db::all("SELECT c.name FROM clubs c WHERE EXISTS (SELECT 1 FROM persons p WHERE p.club_id = c.id) ORDER BY c.name"), 'name');
        $out = ['club' => '', 'clubs' => $clubs, 'year' => $year, 'kids_max' => RegApi::KIDS_MAX_AGE, 'persons' => []];
        $cid = trim($club) !== '' ? Clubs::find($club) : null;
        if (!$cid) return $out;
        $out['club'] = (string)Db::val('SELECT name FROM clubs WHERE id = ?', [$cid]);
        $rows = Db::all('SELECT id, first_name, last_name, birth_year, gender, nation, member, consent_publish, consent_gdpr FROM persons WHERE club_id = ?', [$cid]);
        if (!$rows) return $out;
        $in = [];
        foreach (Db::all('SELECT id, person_id, seq, status FROM entries WHERE race_id = ?', [$rid]) as $e) $in[$e['person_id']] = ['id' => $e['id'], 'seq' => (int)$e['seq'], 'off' => $e['status'] === 'cancelled'];
        $last = [];
        $ids = array_column($rows, 'id');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        foreach (Db::all("SELECT e.person_id, c.code, r.name, r.date_from FROM entries e JOIN races r ON r.id = e.race_id LEFT JOIN categories c ON c.id = e.category_id
            WHERE e.person_id IN ($ph) AND r.id <> ? AND e.status <> 'cancelled' ORDER BY r.date_from", [...$ids, $rid]) as $x)
            $last[$x['person_id']] = ['race' => $x['name'], 'date' => $x['date_from'], 'code' => (string)$x['code']];
        foreach ($rows as $p) {
            $by = $p['birth_year'] !== null ? (int)$p['birth_year'] : null;
            $l = $last[$p['id']] ?? null;
            $out['persons'][] = ['id' => $p['id'], 'first_name' => $p['first_name'], 'last_name' => $p['last_name'], 'birth_year' => $by, 'gender' => $p['gender'],
                'nation' => (string)$p['nation'], 'member' => (bool)$p['member'], 'consent' => (int)$p['consent_publish'] === 1 && (int)$p['consent_gdpr'] === 1,
                'code' => self::suggest($l['code'] ?? null, $by, $year), 'last' => $l ? ['race' => $l['race'], 'date' => $l['date']] : null, 'in_race' => $in[$p['id']] ?? null];
        }
        usort($out['persons'], fn($x, $y) => strcmp(Clubs::norm($x['last_name'] . ' ' . $x['first_name']), Clubs::norm($y['last_name'] . ' ' . $y['first_name'])));
        return $out;
    }

    /** Společný variabilní symbol klubu: předčíslí + 9 + pořadí (jako 0.21). */
    public static function clubVs(array $race): string
    {
        $s = json_decode((string)$race['settings'], true) ?: [];
        $n = (int)($s['bulk_vs_seq'] ?? 0) + 1;
        $s['bulk_vs_seq'] = $n;
        Db::update('races', ['settings' => json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)], 'id = ?', [$race['id']]);
        $prefix = (string)(Fees::settings($s)['vs_prefix'] ?? '');
        return $prefix . '9' . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
    }

    /** Založí nebo znovu přihlásí přihlášku osoby; vrátí id. */
    public static function enter(array $race, string $pid, array $cat, array $evIds, array $extra, ?array $old, bool $consent, string $source = 'bulk'): string
    {
        $now = time();
        $p = Db::one('SELECT consent_publish, consent_photo FROM persons WHERE id = ?', [$pid]);
        $pub = $consent ? 1 : (int)$p['consent_publish'];
        $row = ['category_id' => $cat['id'], 'group_id' => $cat['group_id'], 'status' => 'ok', 'consent_publish' => $pub, 'consent_photo' => (int)$p['consent_photo'], 'updated_at' => $now] + $extra;
        if ($old) {
            if ($old['category_id'] !== $cat['id'] && $old['group_id'] !== $cat['group_id']) $row['bib'] = null;
            Db::update('entries', $row, 'id = ?', [$old['id']]);
            $id = $old['id'];
        } else {
            $id = Ulid::new();
            $seq = (int)Db::val('SELECT COALESCE(MAX(seq), 0) + 1 FROM entries WHERE race_id = ?', [$race['id']]);
            Db::insert('entries', $row + ['id' => $id, 'race_id' => $race['id'], 'person_id' => $pid, 'seq' => $seq, 'source' => $source, 'fee' => 0, 'currency' => 'CZK',
                'paid' => 0, 'pay_method' => $extra['pay_method'] ?? '', 'created_at' => $now]);
        }
        if ($consent) {
            Db::update('persons', ['consent_publish' => 1, 'consent_gdpr' => 1], 'id = ?', [$pid]);
            Persons::consent($pid, 'public', true, 'club', $race['id'], $id);
            Persons::consent($pid, 'gdpr', true, 'club', $race['id'], $id);
        }
        \Sup\Domain\Bibs::fillPerm($race['id'], $id);   // 2.9.87: stálé číslo majiteli hned (i hromadně a z klubu)
        Db::exec('DELETE FROM entry_events WHERE entry_id = ?', [$id]);
        foreach ($evIds as $ev) Db::insert('entry_events', ['entry_id' => $id, 'event_id' => $ev]);
        return $id;
    }

    private static function clubCreate(array $a): array
    {
        $race = self::race($a['race_id']);
        if (!$a['items']) throw new ApiError('VALIDATION', 'Vyberte závodníky.');
        $year = self::year($race);
        $evs = self::events($race['id']);
        $existing = [];
        foreach (Db::all('SELECT * FROM entries WHERE race_id = ?', [$race['id']]) as $e) $existing[$e['person_id']] = $e;
        $plan = []; $errs = []; $seen = [];
        foreach ($a['items'] as $it) {
            if (isset($seen[$it['person_id']])) continue;
            $seen[$it['person_id']] = true;
            $p = Db::one('SELECT * FROM persons WHERE id = ?', [$it['person_id']]) ?? throw new ApiError('NOT_FOUND');
            $name = $p['last_name'] . ' ' . $p['first_name'];
            $cur = $existing[$p['id']] ?? null;
            if ($cur && $cur['status'] !== 'cancelled') { $errs[] = $name . ': už je přihlášen (#' . $cur['seq'] . ').'; continue; }
            $ids = []; $bad = [];
            foreach ($it['events'] as $c) { if (isset($evs[$c])) $ids[] = $evs[$c]; else $bad[] = $c; }
            if ($bad) { $errs[] = $name . ': disciplína ' . implode(', ', $bad) . ' se na závodě nekoná.'; continue; }
            if (!$ids) { $errs[] = $name . ': vyberte aspoň jednu disciplínu.'; continue; }
            if (!in_array($p['gender'], ['M', 'F'], true)) { $errs[] = $name . ': v databázi chybí pohlaví – přihlaste ho přes + Nový závodník.'; continue; }
            $by = $p['birth_year'] !== null ? (int)$p['birth_year'] : null;
            if ($it['code'] === 'Děti' && (!$by || $year - $by > RegApi::KIDS_MAX_AGE)) { $errs[] = $name . ': v kategorii Děti jen děti do ' . RegApi::KIDS_MAX_AGE . ' let.'; continue; }
            $cat = Races::category($race['id'], $it['code'], $p['gender']);
            if (!$cat) { $errs[] = $name . ': závod nemá kategorii ' . $it['code'] . '.'; continue; }
            $plan[] = [$p['id'], $cat, $ids, $cur];
        }
        if ($errs) throw new ApiError('VALIDATION', implode("\n", $errs));
        if (!$plan) throw new ApiError('VALIDATION', 'Vybraní závodníci už jsou přihlášeni.');
        $vs = $a['pay'] === 'online' ? self::clubVs($race) : '';
        $club = trim($a['club']) !== '' ? (string)(Db::val('SELECT name FROM clubs WHERE id = ?', [Clubs::find($a['club']) ?? '']) ?: $a['club']) : '';
        $ids = [];
        foreach ($plan as [$pid, $cat, $evIds, $cur])
            $ids[] = self::enter($race, $pid, $cat, $evIds, ['pay_method' => $a['pay'], 'currency' => Fees::curOf($a['currency'], Fees::settings(json_decode((string)$race['settings'], true) ?: [])), 'vs' => $vs ?: null, 'note' => 'Hromadná přihláška' . ($club !== '' ? ' (' . $club . ')' : '') . '.'], $cur, $a['consent']);
        Seeding::refresh($race);
        Audit::log('entry.club_create', null, ['count' => count($ids), 'club' => $club, 'pay' => $a['pay']] + ($vs ? ['vs' => $vs] : []) + ($a['consent'] ? ['consent' => 'potvrzuje klub'] : []), $race['id']);
        return ['ids' => $ids, 'count' => count($ids), 'vs' => $vs, 'club' => $club];
    }

    // ---------- soubor ----------

    private const ALIASES = [
        'first_name' => ['jmeno', 'krestni jmeno', 'first name', 'firstname'],
        'last_name' => ['prijmeni', 'last name', 'lastname', 'surname'],
        'full' => ['jmeno a prijmeni', 'cele jmeno', 'full name', 'name'],
        'gender' => ['pohlavi', 'gender', 'sex', 'm z'],
        'birth_year' => ['rok narozeni', 'rocnik', 'datum narozeni', 'narozen', 'year of birth', 'birth year'],
        'category' => ['kategorie', 'category'],
        'club' => ['klub', 'oddil', 'club', 'team'],
        'nat' => ['stat', 'statni prislusnost', 'narodnost', 'country', 'nationality', 'nat'],
        'member_no' => ['clenske cislo', 'clenske cislo cfsas', 'cislo clena', 'cislo clena cfsas', 'c clena', 'member no', 'member number'],
        'para_class' => ['trida', 'trida para', 'trida pd', 'para trida', 'pd', 'para class', 'class'],
        'email' => ['e mail', 'email', 'mail'],
        'phone' => ['telefon', 'tel', 'tel c', 'telefonni cislo', 'mobil', 'mobile', 'phone'],
        'discs' => ['discipliny', 'disciplina', 'disciplines', 'discipline'],
        'note' => ['poznamka', 'note', 'notes'],
        'consent' => ['souhlas', 'souhlas se zverejnenim', 'consent'],
        'no' => ['c', 'cislo', 'c r', 'poradi', 'poradove cislo', 'no', 'nr'],
        'd_S' => ['sprint', 's'], 'd_T' => ['technical', 'technical race', 't'], 'd_L' => ['long distance', 'long', 'ld', 'l'],
        'd_PS' => ['prone sprint', 'ps'], 'd_PT' => ['prone technical', 'prone technical race', 'pt'], 'd_PL' => ['prone long distance', 'prone long', 'pl'],
    ];
    private const NO = ['', 'ne', 'n', '0', 'no', '-', 'x0'];
    private const DISC_ORDER = ['S', 'T', 'L', 'PS', 'PT', 'PL', 'R'];

    private static function yes(string $v): bool
    {
        $v = trim($v);
        if ($v === '') return false;
        if (preg_match('/^[✓✔☑]/u', $v)) return true;
        $n = Clubs::norm($v);
        return in_array($n, ['ano', 'a', 'yes', 'y', 'true', 'pravda', '1', 'x', 'ok', 'souhlasim', 'souhlasime', 'potvrzuji', 'potvrzujeme'], true)
            || str_starts_with($n, 'ano ') || str_contains($n, 'potvrzujeme souhlas');
    }

    /** @return array{0:int,1:array<string,int>} řádek záhlaví a mapa sloupců */
    private static function header(array $rows): array
    {
        foreach (array_slice($rows, 0, 30, true) as $ri => $r) {
            $map = [];
            foreach ($r as $ci => $v) {
                $n = Clubs::norm((string)$v);
                if ($n === '') continue;
                foreach (self::ALIASES as $k => $names) if (!isset($map[$k]) && in_array($n, $names, true)) { $map[$k] = $ci; break; }
            }
            if ((isset($map['last_name']) || isset($map['full'])) && (isset($map['first_name']) || isset($map['full']))) return [$ri, $map];
        }
        throw new ApiError('VALIDATION', 'Nenašel jsem řádek se záhlavím (názvy sloupců). Potřebné sloupce: Příjmení, Jméno (nebo Jméno a příjmení).');
    }

    /** Klub a potvrzení souhlasů z hlavičky šablony (řádky nad záhlavím). */
    private static function headInfo(array $rows, int $hi): array
    {
        $club = ''; $consent = null;
        $head = array_slice($rows, 0, $hi);
        foreach ($head as $k => $r) foreach ($r as $ci => $cell) {
            $n = Clubs::norm((string)$cell);
            if ($club === '' && in_array($n, ['klub', 'oddil', 'club', 'nazev klubu'], true)) {
                foreach ($r as $cj => $v) if ($cj > $ci && trim((string)$v) !== '') { $club = str_ends_with(trim((string)$v), ':') ? '' : trim((string)$v); break; }
            }
            if ($consent === null && $n !== '' && (str_contains($n, 'potvrzuje') || str_starts_with($n, 'souhlas'))) {
                if (str_contains($n, 'potvrzujeme souhlas') || preg_match('/[:\s](ano|yes|[✓✔☑x])\s*$/iu', (string)$cell)) { $consent = true; continue; }
                $val = null;
                foreach ($r as $cj => $v) if ($cj > $ci && trim((string)$v) !== '') { $val = (string)$v; break; }
                if ($val === null) $val = trim((string)($head[$k + 1][$ci] ?? ''));
                $consent = $val !== '' && self::yes($val);
            }
        }
        return [$club, $consent];
    }

    public static function bulkParse(array $a): array
    {
        $race = self::race($a['race_id']);
        $year = self::year($race);
        $bytes = isset($a['file']['data']) ? (base64_decode((string)$a['file']['data'], true) ?: '') : '';
        $rows = $bytes !== '' ? Sheet::read($bytes, (string)($a['file']['name'] ?? '')) : Sheet::text((string)$a['text']);
        if (!$rows) throw new ApiError('VALIDATION', 'Soubor je prázdný.');
        [$hi, $map] = self::header($rows);
        [$headClub, $found] = self::headInfo($rows, $hi);
        $club = trim($a['club']) !== '' ? trim($a['club']) : $headClub;
        $cc = array_key_exists('consent', $a) && $a['consent'] !== null ? (bool)$a['consent'] : $found;
        $evs = self::events($race['id']);
        $entries = [];
        foreach (Db::all('SELECT e.id, e.seq, e.status, e.category_id, c.code, p.id AS pid, p.first_name, p.last_name, p.birth_year, p.gender, p.nation, cl.name AS club
            FROM entries e JOIN persons p ON p.id = e.person_id LEFT JOIN categories c ON c.id = e.category_id LEFT JOIN clubs cl ON cl.id = p.club_id WHERE e.race_id = ?', [$race['id']]) as $e) $entries[] = $e;
        $evOf = [];
        foreach (Db::all('SELECT ee.entry_id, re.code FROM entry_events ee JOIN race_events re ON re.id = ee.event_id WHERE re.race_id = ?', [$race['id']]) as $x) $evOf[$x['entry_id']][] = $x['code'];
        $get = fn(array $r, string $k) => isset($map[$k]) ? trim((string)($r[$map[$k]] ?? '')) : '';
        $out = []; $seen = [];
        foreach (array_slice($rows, $hi + 1, null, true) as $ri => $r) {
            $fn = $get($r, 'first_name'); $ln = $get($r, 'last_name');
            if ($fn === '' && $ln === '' && ($full = $get($r, 'full')) !== '') { $p = preg_split('/\s+/u', $full, 2); [$fn, $ln] = [$p[0], $p[1] ?? '']; }
            if ($fn === '' && $ln === '') continue;
            $first = Clubs::norm((string)($r[$map['no'] ?? 0] ?? ''));
            if (str_starts_with($first, 'priklad') || str_starts_with($first, 'example') || str_contains(Clubs::norm($get($r, 'note')), 'vzorovy radek')) continue;
            $codes = [];
            foreach (preg_split('/[\s,;+\/]+/u', $get($r, 'discs')) ?: [] as $t) { $d = Parse::disc($t); if ($d !== '') $codes[] = $d; }
            foreach (['S', 'T', 'L', 'PS', 'PT', 'PL'] as $d) if (isset($map['d_' . $d]) && !in_array(Clubs::norm((string)($r[$map['d_' . $d]] ?? '')), self::NO, true)) $codes[] = $d;
            $codes = array_values(array_filter(self::DISC_ORDER, fn($d) => in_array($d, $codes, true)));
            $by = Parse::year($get($r, 'birth_year'));
            $by = preg_match('/^\d{4}$/', $by) ? (int)$by : null;
            $g = Parse::gender($get($r, 'gender'));
            $code = Parse::category($get($r, 'category'));
            if ($code === '') $code = $by !== null && $year - $by <= RegApi::KIDS_MAX_AGE ? 'Děti' : 'Open';
            $nat = Parse::nat($get($r, 'nat'));
            $item = ['row' => $ri + 1, 'name' => trim($ln . ' ' . $fn), 'birth_year' => $by, 'group' => '', 'events' => $codes, 'status' => 'new', 'msg' => [], 'changes' => [], 'in' => null];
            try {
                if ($g === '') throw new ApiError('VALIDATION', 'Chybí pohlaví (M / Ž).');
                $cat = Races::category($race['id'], $code, $g) ?? throw new ApiError('VALIDATION', 'Závod nemá kategorii ' . $code . '.');
                $item['group'] = (string)$cat['name'];
                if (!$codes) throw new ApiError('VALIDATION', 'Chybí disciplína.');
                $skip = array_values(array_filter($codes, fn($d) => !isset($evs[$d])));
                if ($skip) {
                    $codes = $item['events'] = array_values(array_diff($codes, $skip));
                    if (!$codes) throw new ApiError('VALIDATION', 'Žádná z disciplín se na závodě nekoná (' . implode(', ', $skip) . ').');
                    $item['msg'][] = 'Nezapočteno – na závodě se nekoná: ' . implode(', ', $skip) . '.';
                }
                if ($code === 'Děti' && ($by === null || $year - $by > RegApi::KIDS_MAX_AGE)) throw new ApiError('VALIDATION', 'V kategorii Děti jen do ' . RegApi::KIDS_MAX_AGE . ' let.');
                $key = Clubs::norm($fn . ' ' . $ln) . '|' . $by;
                if (isset($seen[$key])) throw new ApiError('VALIDATION', 'V seznamu dvakrát (řádek ' . $seen[$key] . ').');
                $seen[$key] = $item['row'];
                $item['in'] = ['first_name' => $fn, 'last_name' => $ln, 'gender' => $g, 'birth_year' => $by, 'nation' => $nat, 'club' => $get($r, 'club') !== '' ? $get($r, 'club') : $club,
                    'member_no' => $get($r, 'member_no'), 'para_class' => in_array(strtoupper($get($r, 'para_class')), ['PD1', 'PD2', 'PD3', 'PD4'], true) ? strtoupper($get($r, 'para_class')) : '',
                    'note' => $get($r, 'note'), 'consent' => $cc === true || (isset($map['consent']) && self::yes($get($r, 'consent'))), 'cat' => $cat, 'codes' => $codes]
                    + (isset($map['email']) ? ['email' => filter_var($get($r, 'email'), FILTER_VALIDATE_EMAIL) ? mb_strtolower($get($r, 'email')) : ''] : [])
                    + (isset($map['phone']) ? ['phone' => mb_substr($get($r, 'phone'), 0, 30)] : []);
                $same = null;
                foreach ($entries as $e) if (Clubs::norm($e['first_name']) === Clubs::norm($fn) && Clubs::norm($e['last_name']) === Clubs::norm($ln) && ($e['birth_year'] === null || $by === null || (int)$e['birth_year'] === $by)) { $same = $e; break; }
                if ($same) {
                    $item['status'] = 'update'; $item['in']['entry'] = $same['id'];
                    if ($same['category_id'] !== $cat['id']) $item['changes'][] = 'kategorie → ' . $cat['name'];
                    $old = $evOf[$same['id']] ?? [];
                    $old = array_values(array_filter(self::DISC_ORDER, fn($d) => in_array($d, $old, true)));
                    if ($old !== $codes) $item['changes'][] = 'disciplíny: ' . (implode(', ', $old) ?: '–') . ' → ' . implode(', ', $codes);
                    if ($nat !== '' && $nat !== $same['nation']) $item['changes'][] = 'stát: ' . ($same['nation'] ?: '–') . ' → ' . $nat;
                    if ($same['status'] === 'cancelled') $item['changes'][] = 'znovu přihlásit (byl odhlášen)';
                    if (!$item['changes']) $item['status'] = 'same';
                } else {
                    foreach ($entries as $e) {
                        if ($e['status'] === 'cancelled') continue;
                        if (Clubs::norm($e['last_name']) === Clubs::norm($ln) && Clubs::norm(mb_substr($e['first_name'], 0, 3)) === Clubs::norm(mb_substr($fn, 0, 3))) {
                            $item['status'] = 'check'; $item['msg'][] = 'Možná duplicita s #' . $e['seq'] . ' ' . $e['last_name'] . ' ' . $e['first_name'] . ($e['birth_year'] ? ' (' . $e['birth_year'] . ')' : '') . '.';
                        }
                    }
                }
            } catch (ApiError $e) {
                $item['status'] = 'error';
                $item['msg'][] = $e->getMessage();
            }
            $out[] = $item;
        }
        if (!$out) throw new ApiError('VALIDATION', 'V datech nejsou žádní závodníci.');
        // opravený seznam: závodníci téhož klubu, kteří v novém seznamu chybí → nabídnout odhlášení
        $missing = [];
        $cid = $club !== '' ? Clubs::find($club) : null;
        if ($cid) {
            $inList = array_filter(array_map(fn($i) => $i['in']['entry'] ?? null, $out));
            foreach (Db::all("SELECT e.id, e.seq, p.first_name, p.last_name FROM entries e JOIN persons p ON p.id = e.person_id WHERE e.race_id = ? AND e.status <> 'cancelled' AND p.club_id = ?", [$race['id'], $cid]) as $e)
                if (!in_array($e['id'], $inList, true)) $missing[] = ['id' => $e['id'], 'seq' => (int)$e['seq'], 'name' => $e['last_name'] . ' ' . $e['first_name']];
        }
        return ['club' => $club, 'counts' => (object)array_count_values(array_column($out, 'status')), 'consent' => $cc, 'consent_found' => $found, 'rows' => $out, 'missing' => $missing];
    }

    private static function bulkSave(array $a): array
    {
        $race = self::race($a['race_id']);
        $p = self::bulkParse($a);
        $evs = self::events($race['id']);
        $pick = array_flip($a['pick']);
        $todo = array_values(array_filter($p['rows'], fn($r) => isset($pick[$r['row']]) && $r['in'] && in_array($r['status'], ['new', 'update', 'check'], true)));
        if (!$todo && !$a['off']) throw new ApiError('VALIDATION', 'Nic není vybráno.');
        $vs = $a['club_pay'] && $todo ? self::clubVs($race) : '';
        $created = 0; $updated = 0; $ids = [];
        foreach ($todo as $r) {
            $in = $r['in'];
            $old = isset($in['entry']) ? Db::one('SELECT * FROM entries WHERE id = ?', [$in['entry']]) : null;
            // 2.9.96: kontrola proti databázi závodníků (před uložením osoby – uložení údaje přepíše)
            $chk = \Sup\Domain\EntryCheck::issues($old['person_id'] ?? Persons::match($in['first_name'], $in['last_name'], $in['birth_year'] ?? null), $in);
            $pid = Persons::save($old['person_id'] ?? null, array_intersect_key($in, array_flip(['first_name', 'last_name', 'gender', 'birth_year', 'nation', 'club', 'member_no', 'email', 'phone', 'para_class']))
                + ['consent_gdpr' => $p['consent'] !== false ? true : null], 'bulk', $race['id']);
            if (!$old && ($dup = Db::one('SELECT * FROM entries WHERE race_id = ? AND person_id = ?', [$race['id'], $pid]))) $old = $dup;
            $extra = ['note' => trim((($old['note'] ?? '') ? $old['note'] . "\n" : '') . ($in['note'] !== '' ? $in['note'] . ' ' : '') . 'Hromadná přihláška ze souboru' . ($p['club'] !== '' ? ' (' . $p['club'] . ')' : '') . '.')];
            if ($vs) $extra['vs'] = $vs;
            $ids[] = $eid = self::enter($race, $pid, $in['cat'], array_map(fn($c) => $evs[$c], $in['codes']), $extra, $old, (bool)$in['consent']);
            if ($chk) \Sup\Domain\EntryCheck::apply($eid, $chk);
            \Sup\Domain\EntryCheck::reset();
            $old ? $updated++ : $created++;
        }
        $off = 0;
        foreach ($a['off'] as $id) $off += Db::update('entries', ['status' => 'cancelled', 'updated_at' => time()], "id = ? AND race_id = ? AND status <> 'cancelled'", [$id, $race['id']]);
        Seeding::refresh($race);
        Audit::log('entry.bulk_file', null, ['club' => $p['club'], 'created' => $created, 'updated' => $updated, 'off' => $off] + ($vs ? ['vs' => $vs] : []) + ($p['consent'] === true ? ['consent' => 'klub potvrdil'] : []), $race['id']);
        return ['created' => $created, 'updated' => $updated, 'off' => $off, 'vs' => $vs, 'ids' => $ids];
    }

    // ---------- hromadná úprava ----------

    private static function edit(array $a): array
    {
        $race = self::race($a['race_id']);
        $evs = self::events($race['id']);
        $codeOf = array_flip($evs);
        $set = $a['set'];
        if (isset($set['nation'])) { $n = trim($set['nation']); $set['nation'] = $n === '' ? '' : (Parse::nat($n) ?: throw new ApiError('VALIDATION', 'Neznámý stát: ' . $n . '.')); }
        if (isset($set['discount'])) $set['discount'] = Fees::normDiscount($set['discount']);
        if (isset($a['events']) && $a['events']['mode'] === 'set' && !$a['events']['list']) throw new ApiError('VALIDATION', 'Vyberte disciplíny.');
        $clubName = isset($set['club']) ? trim($set['club']) : null;
        $items = []; $cnt = ['change' => 0, 'same' => 0, 'error' => 0];
        $plans = [];
        foreach (array_unique($a['ids']) as $id) {
            $e = Db::one('SELECT e.*, p.first_name, p.last_name, p.gender, p.birth_year, p.nation, p.club_id, c.code, cl.name AS club FROM entries e JOIN persons p ON p.id = e.person_id
                LEFT JOIN categories c ON c.id = e.category_id LEFT JOIN clubs cl ON cl.id = p.club_id WHERE e.id = ? AND e.race_id = ?', [$id, $race['id']]);
            if (!$e) continue;
            $it = ['id' => $id, 'bib' => $e['bib'] !== null ? (int)$e['bib'] : null, 'name' => $e['last_name'] . ' ' . $e['first_name'], 'status' => 'same', 'changes' => [], 'msg' => ''];
            $ent = []; $per = []; $newEv = null; $cat = null;
            try {
                if ($clubName !== null && Clubs::norm($clubName) !== Clubs::norm((string)$e['club'])) { $per['club'] = $clubName; $it['changes'][] = 'klub: ' . ($e['club'] ?: '–') . ' → ' . ($clubName ?: '–'); }
                if (isset($set['nation']) && $set['nation'] !== $e['nation']) { $per['nation'] = $set['nation']; $it['changes'][] = 'stát: ' . ($e['nation'] ?: '–') . ' → ' . ($set['nation'] ?: '–'); }
                if (isset($set['code']) && $set['code'] !== $e['code']) {
                    $by = $e['birth_year'] !== null ? (int)$e['birth_year'] : null;
                    if ($set['code'] === 'Děti' && ($by === null || self::year($race) - $by > RegApi::KIDS_MAX_AGE)) throw new ApiError('VALIDATION', 'V kategorii Děti jen do ' . RegApi::KIDS_MAX_AGE . ' let.');
                    $cat = Races::category($race['id'], $set['code'], (string)$e['gender']) ?? throw new ApiError('VALIDATION', 'Závod nemá kategorii ' . $set['code'] . ' pro toto pohlaví.');
                    $ent['category_id'] = $cat['id']; $ent['group_id'] = $cat['group_id'];
                    if ($e['group_id'] !== $cat['group_id']) $ent['bib'] = null;
                    $it['changes'][] = 'kategorie → ' . $cat['name'];
                }
                if (isset($set['currency']) && $set['currency'] === 'EUR' && !Fees::eurOn(Fees::settings(json_decode((string)$race['settings'], true) ?: []))) throw new ApiError('VALIDATION', 'Závod nemá startovné v eurech.');
                foreach (['pay_method' => 'platba', 'discount' => 'sleva', 'status' => 'stav', 'currency' => 'měna'] as $k => $l)
                    if (isset($set[$k]) && (string)$set[$k] !== (string)$e[$k]) { $ent[$k] = $set[$k]; $it['changes'][] = $l . ': ' . ($e[$k] ?: '–') . ' → ' . ($set[$k] ?: '–'); }
                foreach (['consent_publish' => 'souhlas se zveřejněním', 'consent_photo' => 'souhlas s fotkou'] as $k => $l)
                    if (isset($set[$k]) && (int)$set[$k] !== (int)$e[$k]) { $ent[$k] = (int)$set[$k]; $it['changes'][] = $l . ': ' . ($set[$k] ? 'ano' : 'ne'); }
                if (isset($a['events'])) {
                    $cur = array_map(fn($x) => $codeOf[$x] ?? '', array_column(Db::all('SELECT event_id FROM entry_events WHERE entry_id = ?', [$id]), 'event_id'));
                    $list = array_values(array_filter($a['events']['list'], fn($c) => isset($evs[$c])));
                    $new = match ($a['events']['mode']) { 'add' => array_unique([...$cur, ...$list]), 'remove' => array_diff($cur, $list), 'set' => $list };
                    $new = array_values(array_filter(self::DISC_ORDER, fn($d) => in_array($d, $new, true)));
                    $curS = array_values(array_filter(self::DISC_ORDER, fn($d) => in_array($d, $cur, true)));
                    if ($new !== $curS) {
                        if (!$new) throw new ApiError('VALIDATION', 'Nezůstala by žádná disciplína.');
                        $newEv = $new; $it['changes'][] = 'disciplíny: ' . (implode(', ', $curS) ?: '–') . ' → ' . implode(', ', $new);
                    }
                }
                if (trim($a['note']) !== '') { $ent['note'] = trim(($e['note'] ? $e['note'] . "\n" : '') . date('j. n. Y') . ': ' . trim($a['note'])); $it['changes'][] = 'poznámka: + ' . trim($a['note']); }
                $it['status'] = $it['changes'] ? 'change' : 'same';
            } catch (ApiError $er) { $it['status'] = 'error'; $it['msg'] = $er->getMessage(); $it['changes'] = []; }
            $cnt[$it['status']]++;
            $items[] = $it;
            if ($it['status'] === 'change') $plans[] = [$e, $ent, $per, $newEv];
        }
        if (!$a['preview'] && $plans) {
            $now = time();
            // 2.9.96: snímek pro „Vrátit hromadnou úpravu“ (do hodiny, jen poslední úprava závodu)
            $snap = [];
            foreach ($plans as [$e]) {
                $p0 = Db::one('SELECT club_id, nation, consent_publish, consent_photo FROM persons WHERE id = ?', [$e['person_id']]);
                $snap[] = ['id' => $e['id'], 'person_id' => $e['person_id'], 'entry' => array_intersect_key($e, array_flip(self::UNDO_ENTRY)), 'person' => $p0,
                    'events' => array_column(Db::all('SELECT event_id FROM entry_events WHERE entry_id = ?', [$e['id']]), 'event_id')];
            }
            \Sup\Core\Config::set(self::undoKey($race['id']), ['at' => $now, 'by' => \Sup\Core\Auth::actor(), 'items' => $snap]);
            foreach ($plans as [$e, $ent, $per, $newEv]) {
                if ($ent) Db::update('entries', $ent + ['updated_at' => $now], 'id = ?', [$e['id']]);
                if (isset($ent['consent_publish'])) { Db::update('persons', ['consent_publish' => $ent['consent_publish']], 'id = ?', [$e['person_id']]); Persons::consent($e['person_id'], 'public', (bool)$ent['consent_publish'], 'admin', $race['id'], $e['id']); }
                if (isset($ent['consent_photo'])) { Db::update('persons', ['consent_photo' => $ent['consent_photo']], 'id = ?', [$e['person_id']]); Persons::consent($e['person_id'], 'photo', (bool)$ent['consent_photo'], 'admin', $race['id'], $e['id']); }
                if (isset($per['club'])) Db::update('persons', ['club_id' => Clubs::ensure($per['club'], $per['nation'] ?? ($e['nation'] ?: \Sup\Fed\People::nat())), 'updated_at' => $now], 'id = ?', [$e['person_id']]);
                if (isset($per['nation'])) Db::update('persons', ['nation' => $per['nation'], 'updated_at' => $now], 'id = ?', [$e['person_id']]);
                if ($newEv !== null) {
                    Db::exec('DELETE FROM entry_events WHERE entry_id = ?', [$e['id']]);
                    foreach ($newEv as $c) Db::insert('entry_events', ['entry_id' => $e['id'], 'event_id' => $evs[$c]]);
                }
            }
            Seeding::refresh($race);
            Audit::log('entry.bulk_edit', null, ['count' => count($plans), 'set' => array_keys($set), 'events' => $a['events']['mode'] ?? null], $race['id']);
        }
        return ['counts' => $cnt, 'items' => $items];
    }

    // ---------- 2.9.96: vrácení hromadné úpravy ----------

    private const UNDO_TTL = 3600;
    private const UNDO_ENTRY = ['category_id', 'group_id', 'bib', 'pay_method', 'discount', 'status', 'currency', 'consent_publish', 'consent_photo', 'note', 'check_why'];

    private static function undoKey(string $raceId): string { return 'bulk_undo:' . $raceId; }

    /** Lze vrátit poslední hromadnou úpravu? null = ne (žádná nebo starší než hodina). */
    public static function undoState(string $raceId): ?array
    {
        $u = \Sup\Core\Config::get(self::undoKey($raceId));
        if (!is_array($u) || time() - (int)$u['at'] > self::UNDO_TTL) return null;
        return ['count' => count($u['items']), 'at' => (int)$u['at'], 'until' => (int)$u['at'] + self::UNDO_TTL];
    }

    /** Vrátí přihlášky a osoby do stavu před úpravou; přihlášky, které se od té doby změnily jinak, přeskočí. */
    private static function undo(string $raceId): array
    {
        $u = \Sup\Core\Config::get(self::undoKey($raceId));
        if (!is_array($u) || time() - (int)$u['at'] > self::UNDO_TTL) throw new ApiError('CONFLICT', I18n::t('bulk.undo_none'));
        $done = 0; $skip = 0; $now = time();
        foreach ($u['items'] as $it) {
            $cur = Db::one('SELECT updated_at FROM entries WHERE id = ? AND race_id = ?', [$it['id'], $raceId]);
            if (!$cur || (int)$cur['updated_at'] > (int)$u['at']) { $skip++; continue; }   // mezitím změněno
            Db::update('entries', $it['entry'] + ['updated_at' => $now], 'id = ?', [$it['id']]);
            if ($it['person']) Db::update('persons', $it['person'] + ['updated_at' => $now], 'id = ?', [$it['person_id']]);
            Db::exec('DELETE FROM entry_events WHERE entry_id = ?', [$it['id']]);
            foreach ($it['events'] as $ev) Db::insert('entry_events', ['entry_id' => $it['id'], 'event_id' => $ev]);
            $done++;
        }
        \Sup\Core\Config::set(self::undoKey($raceId), null);
        Seeding::refresh(self::race($raceId));
        Audit::log('entry.bulk_undo', null, ['count' => $done] + ($skip ? ['skipped' => $skip] : []), $raceId);
        return ['count' => $done, 'skipped' => $skip, 'message' => I18n::t('bulk.undo_done', ['n' => $done]) . ($skip ? ' ' . I18n::t('bulk.undo_skip', ['n' => $skip]) : '')];
    }
}
