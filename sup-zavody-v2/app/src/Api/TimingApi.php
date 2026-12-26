<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Ulid;
use Sup\Domain\Heats;
use Sup\Domain\Ld;

/**
 * Měření: PINy časomíry, přihlášení PINem, stav pro časomíru, příjem událostí ze zařízení (i dávka po výpadku signálu), vlny.
 * Události nesou ID (ULID ze zařízení) – opakované odeslání je bezpečné. Čas = čas zařízení opravený o jeho posun proti serveru.
 */
final class TimingApi
{
    public const TYPES = ['start', 'start_edit', 'start_cancel', 'finish', 'assign', 'free_delete', 'time', 'status', 'penalty', 'swap', 'close', 'reopen', 'void', 'hstart', 'hcancel', 'tap', 'hstatus', 'result', 'confirm'];
    private const NEED_ENTRANT = ['assign', 'time', 'status', 'penalty', 'tap', 'hstatus'];
    private const HEAT_TYPES = ['hstart', 'hcancel', 'tap', 'hstatus', 'result'];
    private const ROW = '{ id: string; bib: number | null; first: string; last: string; club: string | null; cat: string; cat_name: string; set: string | null; color: string; wave: number; part: "main" | "para"; cancelled: boolean; factor: number; start: number | null; fin: number | null; status: "" | "DNF" | "DNS" | "DSQ"; auto: boolean; pen: number; reason: string; state: "wait" | "course" | "done"; net: number | null; result: number | null; rank: number | null; gap: number | null; gpos: number; conf: "" | "ok" | "wait"; miss?: ("bib" | "paid" | "present")[] }';
    public const EV = '{ id: string; code: string; name: string; name_en: string | null; kind: "wave" | "relay"; closed: boolean; parts: { main: boolean; para: boolean }; waves: { wave: number; part: "main" | "para"; start: number | null; cats: string[]; count: number; course: number }[]; rows: ' . self::ROW . '[]; free: { id: string; at: number; hint: number | null; choose: string[]; part: "" | "main" | "para" }[]; para_wave: "" | "own" | "sport"; cat_waves: Record<string, number> }';

    public static function fns(): array
    {
        return [
            'pinRaces' => [
                'auth' => 'public',
                'args' => ['manage' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => '{ slug: string; name: string }[]',
                // 2.9.46: manage = jen závody s platným PINem správy (přihlášení do administrace)
                'run' => fn(array $a) => Db::all('SELECT DISTINCT r.slug, r.name FROM races r JOIN pins p ON p.race_id = r.id WHERE p.valid_from <= ? AND p.valid_to >= ?'
                    . ($a['manage'] ? " AND p.kind IN ('manage', 'desk')" : " AND p.kind IN ('timing', 'manage')") . ' ORDER BY r.date_from, r.name', [time(), time()]),
            ],
            'loginPin' => [
                'auth' => 'public', 'write' => true, 'maint' => true, 'rate' => [10, 600, 'ip+slug'],
                'args' => ['slug' => ['type' => 'string', 'max' => 80], 'pin' => ['type' => 'string', 'min' => 4, 'max' => 12], 'manage' => ['type' => 'bool', 'opt' => true, 'def' => false],
                    'chip' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => SystemApi::ME,
                'run' => function (array $a) {
                    $race = Db::one('SELECT id FROM races WHERE slug = ?', [$a['slug']]);
                    $now = time();
                    $pin = null;
                    // 2.9.46: do administrace jen PIN správy; v časomíře platí oba druhy
                    // 2.9.81: PIN čipové časomíry jen pro most z dekodéru (chip), do časomíry ani administrace ne
                    // 2.9.89: do administrace i PIN prezentace (jen stránka Prezentace); v časomíře PIN čipů ani prezentace ne
                    $kw = $a['chip'] ? " AND kind = 'chip'" : ($a['manage'] ? " AND kind IN ('manage', 'desk')" : " AND kind IN ('timing', 'manage')");
                    foreach ($race ? Db::all('SELECT * FROM pins WHERE race_id = ? AND valid_from <= ? AND valid_to >= ?' . $kw, [$race['id'], $now, $now]) : [] as $p)
                        if (password_verify(trim($a['pin']), $p['pin_hash'])) { $pin = $p; break; }
                    if (!$pin) throw ApiError::of('VALIDATION', 'pin.bad');
                    Auth::logout();
                    Auth::loginPin($pin);
                    Db::exec('UPDATE pins SET last_used_at = ? WHERE id = ?', [$now, $pin['id']]);
                    Audit::log('login.pin', $pin['id'], ['label' => $pin['label'], 'kind' => $pin['kind']], $pin['race_id']);
                    return SystemApi::me();
                },
            ],
            'pinsList' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ id: string; kind: "timing" | "manage" | "chip" | "desk"; label: string; valid_from: number; valid_to: number; last_used_at: number | null; can_show: boolean; mine: boolean }[]',
                'run' => function (array $a) {
                    $s = Auth::session();
                    $pinS = ($s['kind'] ?? '') === 'pin';
                    return array_map(fn($p) => ['id' => $p['id'], 'kind' => in_array($p['kind'], ['manage', 'chip', 'desk'], true) ? $p['kind'] : 'timing', 'label' => $p['label'], 'valid_from' => (int)$p['valid_from'],
                        'valid_to' => (int)$p['valid_to'], 'last_used_at' => $p['last_used_at'] === null ? null : (int)$p['last_used_at'],
                        // PIN zobrazí pořadatel; PIN správy jen PINy časomíry
                        'can_show' => $p['pin_enc'] !== '' && (!$pinS || $p['kind'] === 'timing'), 'mine' => $pinS && $s['pin_id'] === $p['id']],
                        Db::all('SELECT * FROM pins WHERE race_id = ? ORDER BY created_at', [$a['race_id']]));
                },
            ],
            'pinCreate' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'label' => ['type' => 'string', 'min' => 1, 'max' => 80], 'valid_from' => ['type' => 'int', 'min' => 0], 'valid_to' => ['type' => 'int', 'min' => 0],
                    'kind' => ['type' => 'enum', 'values' => ['timing', 'manage', 'chip', 'desk'], 'opt' => true, 'def' => 'timing'], 'pin' => ['type' => 'string', 'max' => 12, 'opt' => true, 'def' => '']],
                'ret' => '{ id: string; pin: string }',
                'run' => function (array $a) {
                    $s = Auth::session();
                    if (($s['kind'] ?? '') === 'pin') {
                        if ($a['kind'] !== 'timing') throw ApiError::of('FORBIDDEN', 'pin.only_timing');   // jako 0.21: PIN správy vytvoří jen PIN časomíry
                        $own = (int)Db::val('SELECT valid_to FROM pins WHERE id = ?', [$s['pin_id']]);
                        if ($a['valid_to'] > $own) $a['valid_to'] = $own;   // a nesmí platit déle než PIN, kterým byl vytvořen
                    }
                    if ($a['valid_to'] <= $a['valid_from']) throw ApiError::of('VALIDATION', 'pin.range');
                    if (Db::val('SELECT status FROM races WHERE id = ?', [$a['race_id']]) === 'archive') throw ApiError::of('VALIDATION', 'pin.archived');
                    $taken = fn(string $p) => (bool)array_filter(array_column(Db::all('SELECT pin_hash FROM pins WHERE race_id = ?', [$a['race_id']]), 'pin_hash'), fn($h) => password_verify($p, $h));
                    $pin = preg_replace('/\s+/', '', $a['pin']);
                    if ($pin !== '') {
                        // 2.9.46 (jako 0.18.15): vlastní PIN 4–6 číslic, bez kontroly složitosti; u závodu musí být jedinečný
                        if (!preg_match('/^\d{4,6}$/', $pin)) { $m = I18n::t('pin.format'); throw new ApiError('VALIDATION', $m, ['pin' => $m]); }
                        if ($taken($pin)) { $m = I18n::t('pin.taken'); throw new ApiError('VALIDATION', $m, ['pin' => $m]); }
                    } else {
                        do { $pin = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT); } while ($taken($pin));
                    }
                    $id = Ulid::new();
                    Db::insert('pins', ['id' => $id, 'race_id' => $a['race_id'], 'kind' => $a['kind'], 'label' => $a['label'], 'pin_hash' => password_hash($pin, PASSWORD_DEFAULT),
                        'pin_enc' => Auth::sealPin($pin), 'valid_from' => $a['valid_from'], 'valid_to' => $a['valid_to'], 'created_by' => Auth::user()['id'] ?? null, 'created_at' => time()]);
                    Audit::log('pin.new', $id, ['label' => $a['label'], 'kind' => $a['kind']], $a['race_id']);
                    return ['id' => $id, 'pin' => $pin];
                },
            ],
            'pinShow' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid', 'id' => 'ulid'],
                'ret' => '{ pin: string }',
                'run' => function (array $a) {
                    $p = Db::one('SELECT * FROM pins WHERE id = ? AND race_id = ?', [$a['id'], $a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    if ((Auth::session()['kind'] ?? '') === 'pin' && $p['kind'] !== 'timing') throw new ApiError('FORBIDDEN');
                    $pin = Auth::openPin((string)$p['pin_enc']);
                    if ($pin === '') throw ApiError::of('VALIDATION', 'pin.no_show');
                    Audit::log('pin.show', $p['id'], ['label' => $p['label']], $a['race_id']);   // kdo si PIN zobrazil
                    return ['pin' => $pin];
                },
            ],
            'pinDelete' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => 'ulid'],
                'ret' => 'null',
                'run' => function (array $a) {
                    $s = Auth::session();
                    $p = Db::one('SELECT kind FROM pins WHERE id = ? AND race_id = ?', [$a['id'], $a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    if (($s['kind'] ?? '') === 'pin' && ($p['kind'] !== 'timing' || $s['pin_id'] === $a['id'])) throw ApiError::of('FORBIDDEN', 'pin.only_timing');
                    Db::exec('DELETE FROM pins WHERE id = ? AND race_id = ?', [$a['id'], $a['race_id']]);
                    Db::exec("DELETE FROM sessions WHERE kind = 'pin' AND pin_id = ?", [$a['id']]);
                    Audit::log('pin.delete', $a['id'], [], $a['race_id']);
                    return null;
                },
            ],
            // 2.9.96: změna označení a platnosti PINu (PIN správy jen u PINů časomíry a ne déle, než platí sám)
            'pinUpdate' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => 'ulid', 'label' => ['type' => 'string', 'min' => 1, 'max' => 80], 'valid_from' => ['type' => 'int', 'min' => 0], 'valid_to' => ['type' => 'int', 'min' => 0]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $s = Auth::session();
                    $p = Db::one('SELECT * FROM pins WHERE id = ? AND race_id = ?', [$a['id'], $a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    if (($s['kind'] ?? '') === 'pin') {
                        if ($p['kind'] !== 'timing' || $s['pin_id'] === $a['id']) throw ApiError::of('FORBIDDEN', 'pin.only_timing');
                        $own = (int)Db::val('SELECT valid_to FROM pins WHERE id = ?', [$s['pin_id']]);
                        if ($a['valid_to'] > $own) $a['valid_to'] = $own;
                    }
                    if ($a['valid_to'] <= $a['valid_from']) throw ApiError::of('VALIDATION', 'pin.range');
                    $label = trim($a['label']);
                    Db::update('pins', ['label' => $label, 'valid_from' => $a['valid_from'], 'valid_to' => $a['valid_to']], 'id = ?', [$a['id']]);
                    // přihlášená zařízení: relace platí do nového konce platnosti
                    Db::exec("UPDATE sessions SET expires_at = ? WHERE kind = 'pin' AND pin_id = ?", [$a['valid_to'], $a['id']]);
                    $ch = [];
                    if ($label !== (string)$p['label']) $ch['label'] = [$p['label'], $label];
                    if ((int)$p['valid_from'] !== $a['valid_from']) $ch['valid_from'] = [date('j. n. Y H:i', (int)$p['valid_from']), date('j. n. Y H:i', $a['valid_from'])];
                    if ((int)$p['valid_to'] !== $a['valid_to']) $ch['valid_to'] = [date('j. n. Y H:i', (int)$p['valid_to']), date('j. n. Y H:i', $a['valid_to'])];
                    if ($ch) Audit::log('pin.save', $a['id'], ['changes' => $ch], $a['race_id']);
                    return null;
                },
            ],
            'ldWavesSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'event_id' => 'ulid', 'waves' => ['type' => 'array', 'of' => ['type' => 'object', 'props' => ['category_id' => 'ulid', 'wave' => ['type' => 'int', 'min' => 1, 'max' => 99]]], 'max' => 40]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $ev = Db::one("SELECT * FROM race_events WHERE id = ? AND race_id = ? AND kind = 'wave'", [$a['event_id'], $a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $f = json_decode((string)$ev['format'], true) ?: [];
                    $f['waves'] = [];
                    foreach ($a['waves'] as $w) $f['waves'][$w['category_id']] = $w['wave'];
                    Db::update('race_events', ['format' => json_encode($f, JSON_UNESCAPED_UNICODE)], 'id = ?', [$ev['id']]);
                    Audit::log('ld.waves', $ev['id'], ['waves' => $a['waves']], $a['race_id']);
                    return null;
                },
            ],
            'timingState' => [
                'auth' => 'race', 'pin' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ race: { id: string; slug: string; name: string; date_from: string; status: string }; now: number; rev: number; can_write: boolean; sets: { id: string; name: string; name_en: string | null; color: string }[]; events: ' . self::EV . '[]; heats: ' . HeatsApi::HEV . '[]; para: { on: boolean; cats: string[] } }',
                'run' => fn(array $a) => self::state($a['race_id']),
            ],
            'timingPoll' => [
                'auth' => 'race', 'pin' => true,
                'args' => ['race_id' => 'ulid', 'rev' => ['type' => 'int', 'min' => -1]],
                'ret' => '{ rev: number; changed: boolean; now: number }',
                'run' => function (array $a) {
                    $rev = (int)Db::val('SELECT rev FROM races WHERE id = ?', [$a['race_id']]);
                    return ['rev' => $rev, 'changed' => $rev !== $a['rev'], 'now' => (int)floor(microtime(true) * 1000)];
                },
            ],
            'timingDevices' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ id: string; name: string; user: string | null; last_sync: number | null; events: number; last_at: number | null }[]',
                'run' => fn(array $a) => array_map(fn($d) => ['id' => $d['id'], 'name' => $d['name'], 'user' => $d['user_label'], 'last_sync' => $d['last_sync'] !== null ? (int)$d['last_sync'] : null,
                    'events' => (int)$d['n'], 'last_at' => $d['last_at'] !== null ? (int)$d['last_at'] : null],
                    Db::all('SELECT d.*, (SELECT COUNT(*) FROM events e WHERE e.device_id = d.id AND e.race_id = d.race_id) AS n,
                        (SELECT MAX(at_ms) FROM events e WHERE e.device_id = d.id AND e.race_id = d.race_id) AS last_at FROM devices d WHERE d.race_id = ? ORDER BY d.last_sync DESC', [$a['race_id']])),
            ],
            'timingChecks' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ id: string; event_id: string; event: string; type: string; at: number; device: string; msg: string }[]',
                'run' => function (array $a) {
                    // zápisy, které se srazily s jiným (dvě zařízení, dvojí start, dvojí dojezd) – výsledek se nezměnil, rozhodčí je zkontroluje
                    $race = Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $out = [];
                    foreach (Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind IN ('wave', 'heats', 'relay') ORDER BY sort", [$race['id']]) as $ev) {
                        $oc = $ev['kind'] === 'heats' ? Heats::project($race, $ev)['outcome'] : Ld::project($race, $ev)['outcome'];
                        $ids = array_keys(array_filter($oc, fn($o) => !empty($o['check'])));
                        if (!$ids) continue;
                        foreach (Db::all('SELECT e.id, e.type, e.at_ms, COALESCE(d.name || COALESCE(\' · \' || d.user_label, \'\'), e.actor) AS dev FROM events e LEFT JOIN devices d ON d.id = e.device_id WHERE e.id IN ('
                            . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY e.at_ms', $ids) as $e)
                            $out[] = ['id' => $e['id'], 'event_id' => $ev['id'], 'event' => I18n::lang() === 'en' && $ev['name_en'] ? $ev['name_en'] : $ev['name'], 'type' => $e['type'],
                                'at' => (int)$e['at_ms'], 'device' => (string)$e['dev'], 'msg' => (string)$oc[$e['id']]['msg']];
                    }
                    return $out;
                },
            ],
            'timingPush' => [
                'auth' => 'race', 'pin' => true, 'write' => true,
                'args' => [
                    'race_id' => 'ulid',
                    'device' => ['type' => 'object', 'props' => ['id' => 'ulid', 'name' => ['type' => 'string', 'max' => 80]]],
                    'events' => ['type' => 'array', 'max' => 500, 'of' => ['type' => 'object', 'props' => [
                        'id' => 'ulid', 'event_id' => 'ulid', 'type' => ['type' => 'enum', 'values' => self::TYPES],
                        'at_raw' => ['type' => 'int', 'min' => 0], 'offset' => ['type' => 'int', 'opt' => true, 'def' => 0],
                        'seq' => ['type' => 'int', 'min' => 0, 'opt' => true, 'def' => 0],
                        'entrant_id' => ['type' => 'ulid', 'opt' => true, 'null' => true], 'data' => ['type' => 'any', 'opt' => true, 'def' => []],
                        'start_id' => ['type' => 'ulid', 'opt' => true, 'null' => true],
                    ]]],
                ],
                'ret' => '{ results: { id: string; ok: boolean; kind: string; msg: string; choose?: string[]; free?: string; entrant?: string }[]; rev: number; now: number }',
                'run' => fn(array $a) => self::push($a),
            ],
        ];
    }

    public static function state(string $raceId): array
    {
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$raceId]) ?? throw new ApiError('NOT_FOUND');
        $settings = json_decode((string)$race['settings'], true) ?: [];
        $evs = [];
        foreach (Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind IN ('wave', 'relay') ORDER BY sort", [$raceId]) as $ev) {
            if ($ev['kind'] === 'relay' && !Db::val('SELECT 1 FROM teams WHERE event_id = ?', [$ev['id']])) continue;
            $p = Ld::project($race, $ev, $settings);
            // 2.8.17: potvrzení výsledků z časomíry (jen long distance, ne štafeta)
            $cf = $ev['kind'] === 'wave' && \Sup\Domain\Confirm::on($race, $settings) ? \Sup\Domain\Confirm::ld($ev, $p['outcome'], \Sup\Domain\Confirm::strict($settings))['state'] : [];
            $miss ??= \Sup\Domain\Ready::map($raceId);   // 2.9.89: nepřipravení ke startu – časomíra je jen označí
            foreach ($p['rows'] as &$r) { $r['conf'] = $cf[$r['id']] ?? ''; $r['miss'] = $miss[$r['id']] ?? []; }
            unset($r, $p['outcome']);
            $evs[] = ['id' => $ev['id'], 'code' => $ev['code'], 'name' => $ev['name'], 'name_en' => $ev['name_en'], 'kind' => $ev['kind']] + $p;
        }
        return [
            'race' => ['id' => $race['id'], 'slug' => $race['slug'], 'name' => $race['name'], 'date_from' => $race['date_from'], 'status' => $race['status']],
            'now' => (int)floor(microtime(true) * 1000), 'rev' => (int)$race['rev'], 'can_write' => $race['status'] !== 'archive',
            'sets' => Db::all('SELECT id, name, name_en, color FROM start_groups WHERE race_id = ? ORDER BY sort', [$raceId]),
            'events' => $evs,
            'heats' => HeatsApi::states($race, $settings),
            // para závod (0.21.9): vlastní pohled Para – časované jízdy (skupiny para) a long distance para kategorií
            'para' => ['on' => \Sup\Domain\Para::race($settings), 'cats' => array_column(Db::all('SELECT id FROM categories WHERE race_id = ? AND para = 1', [$raceId]), 'id')],
        ];
    }

    private static function push(array $a): array
    {
        $rid = $a['race_id'];
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$rid]);
        if ($race['status'] === 'archive') throw ApiError::of('VALIDATION', 'timing.archived');
        $now = (int)floor(microtime(true) * 1000);
        $dev = $a['device'];
        $label = Auth::user()['name'] ?? ('PIN ' . (Db::val('SELECT label FROM pins WHERE id = ?', [Auth::session()['pin_id'] ?? '']) ?? ''));
        Db::exec('INSERT INTO devices (id, race_id, name, last_sync, created_at, user_label) VALUES (?, ?, ?, ?, ?, ?)
            ON CONFLICT(id) DO UPDATE SET last_sync = excluded.last_sync, name = excluded.name, user_label = excluded.user_label', [$dev['id'], $rid, $dev['name'], time(), time(), $label]);
        $events = array_column(Db::all("SELECT id, kind FROM race_events WHERE race_id = ? AND kind IN ('wave', 'heats', 'relay')", [$rid]), 'kind', 'id');
        $results = []; $touched = [];
        foreach ($a['events'] as $e) {
            if (Db::val('SELECT 1 FROM events WHERE id = ?', [$e['id']])) { $results[$e['id']] = ['id' => $e['id'], 'ok' => true, 'kind' => 'dup', 'msg' => '']; $touched[$e['event_id']] = true; continue; }
            $err = $e['type'] === 'confirm' && (Auth::session()['kind'] ?? '') !== 'user' && !Auth::managePin() ? I18n::t('res.confirm_pin') : self::check($e, $events);
            if ($err) { $results[$e['id']] = ['id' => $e['id'], 'ok' => false, 'kind' => 'error', 'msg' => $err]; continue; }
            // čas zařízení opravený o jeho posun; mimo posledních 12 h (nebo z budoucnosti) = čas serveru
            $at = $e['at_raw'] + $e['offset'];
            if ($at < $now - 12 * 3600 * 1000 || $at > $now + 5000) $at = $now;
            $data = is_array($e['data']) ? $e['data'] : [];
            $cursor = (int)Db::val('SELECT COALESCE(MAX(cursor), 0) + 1 FROM events WHERE race_id = ?', [$rid]);
            Db::insert('events', ['id' => $e['id'], 'race_id' => $rid, 'event_id' => $e['event_id'], 'device_id' => $dev['id'], 'seq' => $e['seq'],
                'at_ms' => $at, 'at_raw_ms' => $e['at_raw'], 'server_at' => time(), 'cursor' => $cursor, 'actor' => Auth::actor(), 'type' => $e['type'],
                'start_id' => $e['start_id'] ?? null, 'entrant_id' => $e['entrant_id'] ?? null, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE)]);
            $results[$e['id']] = ['id' => $e['id'], 'ok' => true, 'kind' => 'pending', 'msg' => ''];
            $touched[$e['event_id']] = true;
        }
        // odezva: výsledek zpracování každé události podle výpočtu disciplíny
        foreach (array_keys($touched) as $evId) {
            $ev = Db::one('SELECT * FROM race_events WHERE id = ?', [$evId]);
            $out = $ev['kind'] === 'heats' ? Heats::project($race, $ev)['outcome'] : Ld::project($race, $ev)['outcome'];
            foreach ($results as $id => $r) if (isset($out[$id]) && $r['ok']) $results[$id] = ['id' => $id, 'ok' => true] + $out[$id];
        }
        Db::exec('UPDATE races SET rev = rev + 1 WHERE id = ?', [$rid]);
        return ['results' => array_values($results), 'rev' => (int)Db::val('SELECT rev FROM races WHERE id = ?', [$rid]), 'now' => $now];
    }

    /** Kontrola události před uložením; vrací text chyby nebo null. */
    private static function check(array $e, array $events): ?string
    {
        if (!isset($events[$e['event_id']])) return I18n::t('timing.bad_event');
        if ($e['type'] === 'confirm') {   // 2.8.17: potvrzení – rozjížďka (start_id) nebo závodníci long distance (data.ids)
            if ($events[$e['event_id']] === 'heats') return Db::val('SELECT 1 FROM starts WHERE id = ? AND event_id = ?', [$e['start_id'] ?? '', $e['event_id']]) ? null : I18n::t('heats.bad_start');
            $ids = $e['data']['ids'] ?? null;
            return $events[$e['event_id']] === 'wave' && is_array($ids) && $ids && count($ids) <= 500 && !array_filter($ids, fn($x) => !Ulid::valid($x)) ? null : I18n::t('timing.bad_data');
        }
        if (in_array($e['type'], self::HEAT_TYPES, true) !== ($events[$e['event_id']] === 'heats') && $e['type'] !== 'void') return I18n::t('timing.bad_data');
        if (in_array($e['type'], self::HEAT_TYPES, true) && !Db::val('SELECT 1 FROM starts WHERE id = ? AND event_id = ?', [$e['start_id'] ?? '', $e['event_id']])) return I18n::t('heats.bad_start');
        $d = is_array($e['data']) ? $e['data'] : [];
        $ent = $e['entrant_id'] ?? null;
        if (in_array($e['type'], self::NEED_ENTRANT, true) && !$ent) return I18n::t('timing.bad_data');
        if ($ent && $events[$e['event_id']] === 'relay' ? !Db::val('SELECT 1 FROM teams WHERE id = ? AND event_id = ?', [$ent, $e['event_id']])
            : $ent && !Db::val('SELECT 1 FROM entry_events WHERE entry_id = ? AND event_id = ?', [$ent, $e['event_id']])) return I18n::t('timing.bad_entrant');
        $ok = match ($e['type']) {
            'start', 'start_cancel' => is_int($d['wave'] ?? null) && $d['wave'] >= 1 && $d['wave'] <= 999,
            'start_edit' => is_int($d['wave'] ?? null) && is_int($d['at'] ?? null),
            'finish' => (!isset($d['no']) || preg_match('/^\d{0,4}$/', (string)$d['no'])) && is_array($d['sets'] ?? []),
            'assign', 'free_delete' => Ulid::valid($d['free'] ?? null),
            'time' => array_key_exists('ms', $d) && ($d['ms'] === null || (is_int($d['ms']) && $d['ms'] > 0 && $d['ms'] < 86400000)),
            'status' => in_array($d['status'] ?? null, ['', ...Ld::STATUSES], true),
            'penalty' => is_int($d['sec'] ?? null) && $d['sec'] >= 0 && $d['sec'] <= 86400 && mb_strlen((string)($d['reason'] ?? '')) <= 200,
            'swap' => Ulid::valid($d['a'] ?? null) && Ulid::valid($d['b'] ?? null),
            'void' => Ulid::valid($d['ref'] ?? null) && (bool)Db::val("SELECT 1 FROM events WHERE id = ? AND event_id = ? AND type <> 'void'", [$d['ref'], $e['event_id']]),
            'close', 'reopen' => true,
            'hstart', 'hcancel', 'tap' => true,
            'hstatus' => in_array($d['status'] ?? null, ['', ...Heats::STATUSES], true),
            'result' => is_array($d['rows'] ?? null) && count($d['rows']) <= 60 && !array_filter($d['rows'], fn($r) => !is_array($r) || !Ulid::valid($r['id'] ?? null)
                || !(($r['place'] ?? null) === null || (is_int($r['place']) && $r['place'] >= 1 && $r['place'] <= 60))
                || !(($r['time'] ?? null) === null || (is_int($r['time']) && $r['time'] >= 0 && $r['time'] < 86400000))
                || !in_array($r['status'] ?? '', ['', ...Heats::STATUSES], true))
                && (($d['hold'] ?? '') === '' || in_array($d['hold'], \Sup\Domain\Confirm::HOLD, true)) && mb_strlen((string)($d['note'] ?? '')) <= 200,
            default => false,
        };
        return $ok ? null : I18n::t('timing.bad_data');
    }
}
