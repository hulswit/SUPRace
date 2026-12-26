<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Ulid;
use Sup\Domain\Bibs;
use Sup\Domain\Clubs;
use Sup\Domain\Fees;
use Sup\Domain\Notify;
use Sup\Domain\Persons;
use Sup\Domain\Rows;
use Sup\Domain\Template;
use Sup\Privacy\Privacy;

/** Přihlášky závodu (pořadatel závodu a správce): seznam, uložení s osobou, odhlášení, hledání osob v registru. */
final class EntriesApi
{
    public static function personArgs(): array
    {
        return [
            'first_name' => ['type' => 'string', 'min' => 1, 'max' => 80],
            'last_name' => ['type' => 'string', 'min' => 1, 'max' => 80],
            'gender' => ['type' => 'enum', 'values' => ['M', 'F', 'X']],
            'birth_year' => ['type' => 'int', 'min' => 1900, 'max' => 2100, 'opt' => true, 'null' => true],
            'nation' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => ''],
            'club' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''],
            'member_no' => ['type' => 'string', 'max' => 30, 'opt' => true, 'def' => ''],
            'email' => ['type' => 'email', 'opt' => true, 'def' => ''],
            'phone' => ['type' => 'string', 'max' => 30, 'opt' => true, 'def' => ''],
            'para_class' => ['type' => 'enum', 'values' => ['', ...Template::PD], 'opt' => true, 'def' => ''],
            'consent_gdpr' => ['type' => 'bool', 'opt' => true],
        ];
    }

    public static function fns(): array
    {
        return [
            'entriesList' => [
                'auth' => 'race', 'fed' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => Types::ENTRY . '[]',
                'run' => fn(array $a) => Auth::fedViewer($a['race_id']) ? array_map([self::class, 'fedView'], Rows::entries($a['race_id'])) : Bibs::annotate($a['race_id'], Rows::entries($a['race_id'])),
            ],
            'entrySave' => [
                'auth' => 'race', 'write' => true,
                'args' => [
                    'race_id' => 'ulid',
                    'id' => ['type' => 'ulid', 'opt' => true],
                    'person_id' => ['type' => 'ulid', 'opt' => true],
                    'person' => ['type' => 'object', 'props' => self::personArgs()],
                    'category_id' => 'ulid',
                    'bib' => ['type' => 'int', 'min' => 1, 'max' => 9999, 'opt' => true, 'null' => true],
                    'events' => ['type' => 'array', 'of' => ['type' => 'string', 'max' => 3], 'max' => 7],
                    'status' => ['type' => 'enum', 'values' => ['ok', 'check', 'cancelled'], 'opt' => true, 'def' => 'ok'],
                    'paid' => ['type' => 'bool', 'opt' => true, 'def' => false],
                    'pay_method' => ['type' => 'enum', 'values' => ['', 'online', 'cash'], 'opt' => true, 'def' => ''],
                    'paid_how' => ['type' => 'enum', 'values' => ['', 'transfer', 'cash', 'card'], 'opt' => true, 'def' => ''],
                    'vs' => ['type' => 'string', 'max' => 20, 'opt' => true, 'def' => ''],
                    'note' => ['type' => 'string', 'max' => 2000, 'opt' => true, 'def' => ''],
                    'team_name' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''],
                    'discount' => ['type' => 'string', 'max' => 20, 'opt' => true, 'def' => ''],
                    'currency' => ['type' => 'enum', 'values' => ['', 'CZK', 'EUR'], 'opt' => true, 'def' => ''],
                    'seed' => ['type' => 'int', 'min' => 1, 'max' => 99999, 'opt' => true, 'null' => true],
                    'consent_publish' => ['type' => 'bool', 'opt' => true, 'def' => false],
                    'consent_photo' => ['type' => 'bool', 'opt' => true, 'def' => false],
                    'perm_off' => ['type' => 'bool', 'opt' => true, 'def' => false],   // 2.9.65: jiné číslo než stálé pro tento závod
                    'chip' => ['type' => 'string', 'max' => 40, 'opt' => true, 'null' => true],   // 2.9.80: číslo čipu (bez klíče = beze změny)
                ],
                'ret' => Types::ENTRY,
                'run' => fn(array $a) => self::save($a),
            ],
            // 2.9.86: rychlá změna startovního čísla přímo v tabulce Registrace (jen číslo; prohození s držitelem; hlídání souběžné změny)
            'entryBib' => [
                'auth' => 'race', 'write' => true, 'desk' => true,
                'args' => ['race_id' => 'ulid', 'id' => 'ulid', 'bib' => ['type' => 'int', 'min' => 1, 'max' => 9999, 'null' => true],
                    'expect' => ['type' => 'int', 'min' => 1, 'max' => 9999, 'opt' => true, 'null' => true],   // číslo, které uživatel viděl (null = bez čísla)
                    'swap' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => '{ rows: ' . Types::ENTRY . '[]; perm_off: boolean; swapped: string | null }',
                'run' => fn(array $a) => self::setBib($a),
            ],
            // 2.9.89: prezentace – závodník se dostavil (jednou za závod); i PIN prezentace
            'entryPresent' => [
                'auth' => 'race', 'write' => true, 'desk' => true,
                'args' => ['race_id' => 'ulid', 'ids' => ['type' => 'array', 'of' => 'ulid', 'max' => 2000], 'on' => 'bool'],
                'ret' => self::DESK . '[]',
                'run' => function (array $a) {
                    $ids = array_values(array_unique($a['ids']));
                    $n = 0;
                    foreach ($ids as $id) {
                        $w = 'id = ? AND race_id = ? AND ' . ($a['on'] ? "present_at IS NULL AND status <> 'cancelled'" : 'present_at IS NOT NULL');
                        $c = Db::update('entries', $a['on'] ? ['present_at' => time(), 'present_by' => Auth::actor(), 'updated_at' => time()] : ['present_at' => null, 'present_by' => null, 'updated_at' => time()], $w, [$id, $a['race_id']]);
                        $n += $c;
                        if ($c && count($ids) <= 20) Audit::log($a['on'] ? 'entry.present' : 'entry.unpresent', $id, [], $a['race_id']);
                    }
                    if ($n && count($ids) > 20) Audit::log($a['on'] ? 'entry.present' : 'entry.unpresent', null, ['count' => $n], $a['race_id']);
                    return self::deskRows($a['race_id'], $ids);
                },
            ],
            // 2.9.89: stolek u registrace – seznam bez kontaktů a zaplacení hotově (i PIN prezentace)
            'deskList' => [
                'auth' => 'race', 'desk' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ race: { id: string; slug: string; name: string; status: string }; ready: { bib: boolean; paid: boolean; present: boolean }; bib_mode: "fed" | "own"; rows: ' . self::DESK . '[] }',
                'run' => function (array $a) {
                    $r = Db::one('SELECT id, slug, name, status, settings FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $s = json_decode((string)$r['settings'], true) ?: [];
                    return ['race' => ['id' => $r['id'], 'slug' => $r['slug'], 'name' => $r['name'], 'status' => $r['status']], 'ready' => \Sup\Domain\Ready::cfg($s),
                        'bib_mode' => Bibs::cfg($s)['mode'], 'rows' => self::deskRows($a['race_id'])];
                },
            ],
            'deskPay' => [
                'auth' => 'race', 'write' => true, 'desk' => true,
                'args' => ['race_id' => 'ulid', 'id' => 'ulid', 'paid' => ['type' => 'bool', 'opt' => true, 'def' => true]],
                'ret' => self::DESK . '[]',
                'run' => function (array $a) {
                    $set = $a['paid'] ? ['paid' => 1, 'paid_at' => date('Y-m-d'), 'paid_how' => 'cash'] : ['paid' => 0, 'paid_at' => '', 'paid_how' => ''];
                    $n = Db::update('entries', $set + ['updated_at' => time()], 'id = ? AND race_id = ? AND paid = ?', [$a['id'], $a['race_id'], $a['paid'] ? 0 : 1]);
                    if ($n) {
                        Audit::log('entry.bulk', $a['id'], ['action' => $a['paid'] ? 'paid' : 'unpaid', 'count' => 1] + ($a['paid'] ? ['how' => 'cash'] : []), $a['race_id']);
                        if ($a['paid']) { $race = Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]); Notify::paid($race, $a['id']); Notify::clubPaid($race, [$a['id']]); }
                    }
                    return self::deskRows($a['race_id'], [$a['id']]);
                },
            ],
            // 2.9.89: podmínky připravenosti ke startu (nasazení jen připravených)
            'raceReadySave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'bib' => 'bool', 'paid' => 'bool', 'present' => 'bool'],
                'ret' => '{ bib: boolean; paid: boolean; present: boolean }',
                'run' => function (array $a) {
                    $row = Db::one('SELECT settings FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $s = json_decode((string)$row['settings'], true) ?: [];
                    $old = \Sup\Domain\Ready::cfg($s);
                    $s['ready'] = ['bib' => $a['bib'], 'paid' => $a['paid'], 'present' => $a['present']];
                    Db::update('races', ['settings' => json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => time()], 'id = ?', [$a['race_id']]);
                    $ch = [];
                    foreach (\Sup\Domain\Ready::KEYS as $k) if ($old[$k] !== $a[$k]) $ch['ready_' . $k] = [(int)$old[$k], (int)$a[$k]];
                    if ($ch) Audit::log('race.ready', $a['race_id'], ['changes' => $ch], $a['race_id']);
                    return \Sup\Domain\Ready::cfg($s);
                },
            ],
            'entryCancel' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => 'ulid', 'cancel' => 'bool'],
                'ret' => Types::ENTRY,
                'run' => function (array $a) {
                    $n = Db::update('entries', ['status' => $a['cancel'] ? 'cancelled' : 'ok', 'updated_at' => time()], 'id = ? AND race_id = ?', [$a['id'], $a['race_id']]);
                    if (!$n) throw new ApiError('NOT_FOUND');
                    Audit::log($a['cancel'] ? 'entry.cancel' : 'entry.restore', $a['id'], [], $a['race_id']);
                    return Rows::entries($a['race_id'], $a['id'])[0];
                },
            ],
            'entriesBulk' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'ids' => ['type' => 'array', 'of' => 'ulid', 'max' => 2000],
                    'action' => ['type' => 'enum', 'values' => ['paid', 'unpaid', 'cancel', 'restore', 'check', 'ok']],
                    'how' => ['type' => 'enum', 'values' => ['', 'transfer', 'cash', 'card'], 'opt' => true, 'def' => ''],
                    'at' => ['type' => 'string', 'max' => 10, 'opt' => true, 'def' => '']],
                'ret' => '{ count: number; message: string }',
                'run' => function (array $a) {
                    $set = match ($a['action']) {
                        'paid' => ['paid' => 1, 'paid_at' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $a['at']) ? $a['at'] : date('Y-m-d')], 'unpaid' => ['paid' => 0, 'paid_at' => '', 'paid_how' => ''],
                        'cancel' => ['status' => 'cancelled'], 'restore' => ['status' => 'ok'], 'ok' => ['status' => 'ok', 'check_why' => null], 'check' => ['status' => 'check'],   // 2.9.96: V pořádku = údaje ověřeny
                    };
                    $n = 0; $paidIds = [];
                    $race = Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]);
                    foreach (array_unique($a['ids']) as $id) {
                        $prev = (string)Db::val('SELECT status FROM entries WHERE id = ? AND race_id = ?', [$id, $a['race_id']]);
                        $w = 'id = ? AND race_id = ?';
                        if ($a['action'] === 'paid') $w .= ' AND paid = 0';
                        if ($a['action'] === 'restore') $w .= " AND status = 'cancelled'";
                        $extra = [];
                        if ($a['action'] === 'paid') $extra['paid_how'] = $a['how'] !== '' ? $a['how'] : self::howOf((string)Db::val('SELECT pay_method FROM entries WHERE id = ?', [$id]), $a['race_id']);
                        $ch = Db::update('entries', $set + $extra + ['updated_at' => time()], $w, [$id, $a['race_id']]);
                        $n += $ch;
                        // 2.9.6: upozornění závodníkovi
                        if ($ch && $a['action'] === 'paid') { Notify::paid($race, $id); $paidIds[] = $id; }
                        elseif ($ch && $a['action'] === 'cancel' && $prev !== 'cancelled') Notify::entry($race, $id, 'off', 'org');
                        elseif ($ch && $a['action'] === 'restore') Notify::entry($race, $id, 'back', 'org');
                    }
                    if (!empty($paidIds)) Notify::clubPaid($race, $paidIds);   // 2.9.7: klub celý zaplacen → trenérům
                    Audit::log('entry.bulk', null, ['action' => $a['action'], 'count' => $n] + ($a['how'] !== '' ? ['how' => $a['how']] : []), $a['race_id']);
                    return ['count' => $n, 'message' => I18n::t('bulk.done', ['n' => $n])];
                },
            ],
            'bibsAssign' => [
                'auth' => 'race', 'write' => true,
                // 2.9.87: what = perm – jen stálá čísla majitelům, ostatní zůstanou bez čísla
                'args' => ['race_id' => 'ulid', 'what' => ['type' => 'enum', 'values' => ['all', 'perm'], 'opt' => true, 'def' => 'all']],
                'ret' => '{ count: number; message: string }',
                'run' => function (array $a) {
                    // 2.9.65: podle režimu čísel závodu – stálá čísla majitelům / rozsahy sad (Domain\Bibs)
                    $r = Bibs::assign($a['race_id'], $a['what'] === 'perm');
                    Audit::log('entry.bibs', null, ['count' => $r['count']] + ($a['what'] === 'perm' ? ['what' => 'perm'] : []), $a['race_id']);
                    $msg = I18n::t($a['what'] === 'perm' ? 'bibs.done_perm' : 'bibs.done', ['n' => $r['count']]);
                    foreach ($r['full'] as $g) $msg .= ' ' . I18n::t('bibs.full', ['s' => $g]);
                    return ['count' => $r['count'], 'message' => $msg];
                },
            ],
            'raceBibs' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ mode: "fed" | "own"; ranges: Record<string, { from: number | null; to: number | null }>; sets: { group_id: string; entries: number; max: number | null; reserved: number; bad: number }[] }',
                'run' => function (array $a) {
                    $c = Bibs::cfgOf($a['race_id']);
                    return ['mode' => $c['mode'], 'ranges' => (object)$c['ranges'], 'sets' => Bibs::overview($a['race_id'])];
                },
            ],
            'raceBibsSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'mode' => ['type' => 'enum', 'values' => ['fed', 'own']],
                    'ranges' => ['type' => 'array', 'max' => 50, 'opt' => true, 'def' => [], 'of' => ['type' => 'object', 'props' => [
                        'group_id' => 'ulid', 'from' => ['type' => 'int', 'min' => 1, 'max' => 99999, 'opt' => true, 'null' => true], 'to' => ['type' => 'int', 'min' => 1, 'max' => 99999, 'opt' => true, 'null' => true]]]]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $groups = array_column(Db::all('SELECT id, name FROM start_groups WHERE race_id = ?', [$a['race_id']]), 'name', 'id');
                    $ranges = [];
                    foreach ($a['ranges'] as $r) {
                        if (!isset($groups[$r['group_id']])) throw new ApiError('VALIDATION');
                        $from = $r['from'] ?? null; $to = $r['to'] ?? null;
                        if ($from !== null && $to !== null && $to < $from) { $m = I18n::t('bibs.bad_range', ['s' => $groups[$r['group_id']]]); throw new ApiError('VALIDATION', $m, ['r_' . $r['group_id'] => $m]); }
                        if ($from !== null || $to !== null) $ranges[$r['group_id']] = ['from' => $from, 'to' => $to];
                    }
                    $row = Db::one('SELECT settings FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $s = json_decode((string)$row['settings'], true) ?: [];
                    $old = Bibs::cfg($s);
                    $s['bibs'] = ['mode' => $a['mode'], 'ranges' => (object)$ranges];
                    Db::update('races', ['settings' => json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => time()], 'id = ?', [$a['race_id']]);
                    $txt = fn(array $c) => $c['mode'] === 'fed' ? 'fed' : 'own ' . implode(', ', array_map(fn($g, $r) => ($groups[$g] ?? '?') . ' ' . ($r['from'] ?? 1) . '–' . ($r['to'] ?? ''), array_keys($c['ranges']), $c['ranges']));
                    Audit::log('race.bibs', $a['race_id'], ['changes' => ['bibs' => [$txt($old), $txt(Bibs::cfg($s))]]], $a['race_id']);
                    return null;
                },
            ],
            'personSearch' => [
                'auth' => 'roles:admin,organizer,judge',
                // 2.9.63 (jako 0.21): s race_id i stav v závodě (už přihlášen), členství a poslední závod pro výběr v kartě nového závodníka
                'args' => ['q' => ['type' => 'string', 'min' => 2, 'max' => 80], 'race_id' => ['type' => 'ulid', 'opt' => true]],
                'ret' => '{ id: string; first_name: string; last_name: string; gender: "M" | "F" | "X"; birth_year: number | null; nation: string; club: string | null; member_no: string | null; '
                    . 'perm_kids: number | null; perm_open: number | null; perm_sport: number | null; member: boolean; in_race: { id: string; seq: number; off: boolean } | null; last: { race: string; date: string; code: string } | null }[]',
                'run' => function (array $a) {
                    // bez kontaktů (pohled export) – pořadatel jen vybírá osobu do přihlášky
                    $rid = isset($a['race_id']) && Auth::canRace($a['race_id']) ? $a['race_id'] : null;
                    $out = [];
                    foreach (Persons::search($a['q'], 15) as $p) {
                        $v = Privacy::view('person', array_intersect_key($p, array_flip(['id', 'first_name', 'last_name', 'gender', 'birth_year', 'nation', 'club', 'member_no', 'perm_kids', 'perm_open', 'perm_sport'])), 'export');
                        $in = $rid ? Db::one('SELECT id, seq, status FROM entries WHERE race_id = ? AND person_id = ?', [$rid, $p['id']]) : null;
                        $last = Db::one("SELECT r.name, r.date_from, c.code FROM entries e JOIN races r ON r.id = e.race_id LEFT JOIN categories c ON c.id = e.category_id
                            WHERE e.person_id = ? AND e.status <> 'cancelled' AND r.id IS NOT ? ORDER BY r.date_from DESC LIMIT 1", [$p['id'], $rid]);
                        $out[] = $v + ['member_no' => null] + ['member' => (bool)$p['member'],
                            'in_race' => $in ? ['id' => $in['id'], 'seq' => (int)$in['seq'], 'off' => $in['status'] === 'cancelled'] : null,
                            'last' => $last ? ['race' => (string)$last['name'], 'date' => (string)$last['date_from'], 'code' => (string)$last['code']] : null];
                    }
                    return $out;
                },
            ],
        ];
    }

    /**
     * 2.9.86: číslo jedné přihlášky. Stálé číslo federace: jiné číslo = „jiné číslo pro tento závod“ (perm_off) samo, stálé číslo zpět = perm_off pryč.
     * Číslo v sadě obsazené: chyba s držitelem (extra dup) – se swap = true si čísla vymění. expect hlídá, že číslo mezitím nikdo nezměnil.
     */
    private static function setBib(array $a): array
    {
        $rid = $a['race_id'];
        $e = Db::one('SELECT e.*, c.code AS cat_code FROM entries e LEFT JOIN categories c ON c.id = e.category_id WHERE e.id = ? AND e.race_id = ?', [$a['id'], $rid]) ?? throw new ApiError('NOT_FOUND');
        $old = $e['bib'] === null ? null : (int)$e['bib'];
        if (array_key_exists('expect', $a) && $a['expect'] !== $old) {
            $m = I18n::t('bib.changed', ['n' => $old ?? '–']);
            throw new ApiError('CONFLICT', $m, ['bib' => $m], ['current' => $old]);
        }
        $bib = $a['bib'];
        if ($bib === $old) return ['rows' => Bibs::annotate($rid, Rows::entries($rid, $e['id'])), 'perm_off' => (bool)$e['perm_off'], 'swapped' => null];
        $cfg = Bibs::cfgOf($rid);
        $permOf = function (array $x) use ($cfg): ?int {
            if ($cfg['mode'] !== 'fed' || !$x['cat_code']) return null;
            $p = Db::one('SELECT perm_kids, perm_open, perm_sport FROM persons WHERE id = ?', [$x['person_id']]);
            return $p ? Bibs::permFor($p, (string)$x['cat_code']) : null;
        };
        $offFor = fn(?int $perm, ?int $n) => $perm !== null && $n !== null && $n !== $perm;
        $perm = $permOf($e);
        $off = $offFor($perm, $bib);
        $m = Bibs::saveError($rid, $e['person_id'], $e['group_id'], $bib, $off);
        if ($m !== '') throw new ApiError('VALIDATION', $m, ['bib' => $m]);
        $other = $bib === null ? null : Db::one("SELECT e.*, c.code AS cat_code, p.first_name, p.last_name FROM entries e JOIN persons p ON p.id = e.person_id LEFT JOIN categories c ON c.id = e.category_id
            WHERE e.race_id = ? AND e.bib = ? AND e.group_id IS ? AND e.status <> 'cancelled' AND e.id <> ?", [$rid, $bib, $e['group_id'], $e['id']]);
        $now = time();
        $log = function (array $x, ?int $from, ?int $to, bool $offFrom, bool $offTo) use ($rid) {
            $ch = ['bib' => [$from, $to]] + ($offFrom !== $offTo ? ['perm_off' => [(int)$offFrom, (int)$offTo]] : []);
            Audit::log('entry.save', $x['id'], ['changes' => $ch], $rid);
        };
        if ($other) {
            $who = trim($other['last_name'] . ' ' . $other['first_name']);
            if (!$a['swap']) {
                $m = I18n::t('entry.bib_dup', ['n' => $bib, 'who' => $who]);
                throw new ApiError('VALIDATION', $m, ['bib' => $m], ['dup' => ['id' => $other['id'], 'name' => $who, 'bib' => $bib, 'gets' => $old]]);
            }
            // prohození: držitel dostane dosavadní číslo (i žádné); jeho stálé číslo stejně jako výše
            $oPerm = $permOf($other);
            $oOff = $offFor($oPerm, $old);
            $m2 = Bibs::saveError($rid, $other['person_id'], $other['group_id'], $old, $oOff);
            if ($m2 !== '') { $m2 = $who . ': ' . $m2; throw new ApiError('VALIDATION', $m2, ['bib' => $m2]); }
            Db::update('entries', ['bib' => $old, 'perm_off' => (int)$oOff, 'updated_at' => $now], 'id = ?', [$other['id']]);
            $log($other, $bib, $old, (bool)$other['perm_off'], $oOff);
        }
        Db::update('entries', ['bib' => $bib, 'perm_off' => (int)$off, 'updated_at' => $now], 'id = ?', [$e['id']]);
        $log($e, $old, $bib, (bool)$e['perm_off'], $off);
        $ids = array_values(array_filter([$e['id'], $other['id'] ?? null]));
        $rows = [];
        foreach ($ids as $id) $rows = [...$rows, ...Rows::entries($rid, $id)];
        $rows = Bibs::annotate($rid, $rows);
        return ['rows' => $rows, 'perm_off' => $off, 'swapped' => $other['id'] ?? null];
    }

    public const DESK = '{ id: string; bib: number | null; first: string; last: string; birth_year: number | null; club: string | null; cat: string; color: string; '
        . 'status: "ok" | "check" | "cancelled"; fee: { amount: number | null; cur: "CZK" | "EUR"; missing: boolean }; paid: boolean; present_at: number | null; '
        . 'miss: ("bib" | "paid" | "present")[]; perm_no: number | null }';

    /** 2.9.89: řádky prezentace (stolek u registrace) – bez kontaktů, poznámek, VS a údajů plateb kromě zaplaceno / startovné. */
    public static function deskRows(string $raceId, ?array $ids = null): array
    {
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$raceId]);
        $cfg = \Sup\Domain\Ready::cfg(json_decode((string)$race['settings'], true) ?: []);
        $cats = array_column(Db::all('SELECT id, name FROM categories WHERE race_id = ?', [$raceId]), 'name', 'id');
        $colors = array_column(Db::all('SELECT id, color FROM start_groups WHERE race_id = ?', [$raceId]), 'color', 'id');
        $rows = [];
        foreach ($ids === null ? Rows::entries($raceId) : array_merge(...array_map(fn($id) => Rows::entries($raceId, $id), $ids ?: [])) as $e) $rows[] = $e;
        $out = [];
        foreach (Bibs::annotate($raceId, $rows) as $e) $out[] = ['id' => $e['id'], 'bib' => $e['bib'], 'first' => $e['person']['first_name'], 'last' => $e['person']['last_name'],
            'birth_year' => $e['person']['birth_year'] ?? null, 'club' => $e['person']['club'] ?? null, 'cat' => (string)($cats[$e['category_id'] ?? ''] ?? ''),
            'color' => (string)($colors[$e['group_id'] ?? ''] ?? '#dddddd'), 'status' => $e['status'],
            'fee' => ['amount' => $e['fee']['amount'], 'cur' => $e['fee']['cur'], 'missing' => $e['fee']['missing']], 'paid' => (bool)$e['paid'],
            'present_at' => $e['present_at'] ?? null, 'miss' => \Sup\Domain\Ready::missing($cfg, $e), 'perm_no' => $e['perm_no'] ?? null];
        return $out;
    }

    /** Skutečný způsob úhrady podle zvoleného způsobu platby (prázdný = výchozí závodu): převodem / hotově. */
    private static function howOf(string $payMethod, string $raceId): string
    {
        if ($payMethod === '') {
            $race = Db::one('SELECT * FROM races WHERE id = ?', [$raceId]);
            $settings = json_decode((string)($race['settings'] ?? ''), true) ?: [];
            $payMethod = Fees::cfg($race, $settings, array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$raceId]), 'code'))['default_pay'] ?? 'cash';
        }
        return $payMethod === 'online' ? 'transfer' : 'cash';
    }

    private static function save(array $a): array
    {
        $rid = $a['race_id'];
        $cat = Db::one('SELECT * FROM categories WHERE id = ? AND race_id = ?', [$a['category_id'], $rid])
            ?? throw new ApiError('VALIDATION', I18n::t('entry.category'), ['category_id' => I18n::t('entry.category')]);
        $events = Db::all('SELECT id, code FROM race_events WHERE race_id = ?', [$rid]);
        $evIds = [];
        foreach ($events as $e) if (in_array($e['code'], $a['events'], true)) $evIds[] = $e['id'];
        if (!$evIds) throw new ApiError('VALIDATION', I18n::t('entry.events'), ['events' => I18n::t('entry.events')]);

        $old = isset($a['id']) ? (Db::one('SELECT * FROM entries WHERE id = ? AND race_id = ?', [$a['id'], $rid]) ?? throw new ApiError('NOT_FOUND')) : null;
        $oldEv = $old ? array_column(Db::all('SELECT r.code FROM entry_events x JOIN race_events r ON r.id = x.event_id WHERE x.entry_id = ? ORDER BY r.sort', [$old['id']]), 'code') : [];
        $pid = $old['person_id'] ?? ($a['person_id'] ?? null);
        if ($pid && !Db::val('SELECT 1 FROM persons WHERE id = ?', [$pid])) throw new ApiError('NOT_FOUND');
        // 2.9.8: stav před úpravou pro čitelný záznam změn
        $snap = fn(?string $p) => $p ? (Db::one('SELECT p.first_name, p.last_name, p.gender, p.birth_year, p.nation, p.email, p.phone, p.member_no, p.para_class, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id WHERE p.id = ?', [$p]) ?? []) : [];
        $before = $old ? $snap($old['person_id']) + ['category' => (string)Db::val('SELECT name FROM categories WHERE id = ?', [$old['category_id']]), 'events' => $oldEv]
            + array_intersect_key($old, array_flip(['bib', 'status', 'paid', 'pay_method', 'paid_how', 'vs', 'note', 'team_name', 'discount', 'currency', 'seed', 'consent_publish', 'consent_photo', 'perm_off', 'chip'])) : [];
        // 2.9.96: nový závodník zadaný ručně (ne vybraný z databáze) – kontrola proti databázi závodníků
        $chk = !$old && !isset($a['person_id']) ? \Sup\Domain\EntryCheck::issues(Persons::match($a['person']['first_name'], $a['person']['last_name'], $a['person']['birth_year'] ?? null), $a['person']) : [];
        $pid = Persons::save($pid, $a['person'], 'admin', $rid);

        if (Db::val('SELECT 1 FROM entries WHERE race_id = ? AND person_id = ? AND id IS NOT ?', [$rid, $pid, $old['id'] ?? null]))
            throw new ApiError('VALIDATION', I18n::t('entry.dup'));
        $bib = $a['bib'] ?? null;
        // 2.9.65: nová přihláška bez čísla dostane stálé číslo (režim čísel federace); cizí stálé číslo nejde
        if ($bib === null && !$old) $bib = Bibs::autoPerm($rid, $pid, $cat['id'], (bool)$a['perm_off']);
        if (!$old || ($old['bib'] === null ? null : (int)$old['bib']) !== $bib || $old['group_id'] !== $cat['group_id'] || (int)$old['perm_off'] !== (int)$a['perm_off']) {
            $m = Bibs::saveError($rid, $pid, $cat['group_id'], $bib, (bool)$a['perm_off']);
            if ($m !== '') throw new ApiError('VALIDATION', $m, ['bib' => $m]);
        }
        if ($bib !== null) {
            $who = Db::one("SELECT p.first_name, p.last_name FROM entries e JOIN persons p ON p.id = e.person_id
                WHERE e.race_id = ? AND e.bib = ? AND e.group_id IS ? AND e.status <> 'cancelled' AND e.id IS NOT ?", [$rid, $bib, $cat['group_id'], $old['id'] ?? null]);
            if ($who) { $m = I18n::t('entry.bib_dup', ['n' => $bib, 'who' => $who['first_name'] . ' ' . $who['last_name']]); throw new ApiError('VALIDATION', $m, ['bib' => $m]); }
        }
        $now = time();
        $chipSet = array_key_exists('chip', $a);
        $chip = $chipSet ? \Sup\Domain\Chips::norm($a['chip']) : null;
        if ($chipSet) \Sup\Domain\Chips::checkFree($rid, $chip, $old['id'] ?? null);
        $row = ['person_id' => $pid, 'category_id' => $cat['id'], 'group_id' => $cat['group_id'], 'bib' => $bib, 'status' => $a['status'],
            'paid' => (int)$a['paid'], 'pay_method' => $a['pay_method'], 'vs' => $a['vs'] ?: null, 'note' => $a['note'] ?: null, 'team_name' => $a['team_name'], 'discount' => Fees::normDiscount($a['discount']), 'seed' => $a['seed'] ?? null,
            'consent_publish' => (int)$a['consent_publish'], 'consent_photo' => (int)$a['consent_photo'], 'perm_off' => (int)$a['perm_off'], 'updated_at' => $now];
        if ($chipSet) $row['chip'] = $chip;
        if ($a['status'] !== 'check') $row['check_why'] = null;   // 2.9.96: ověřeno pořadatelem
        if ($a['currency'] !== '') {   // 2.9.53: měna startovného (€ jen při zapnuté druhé měně; stávající € zůstane)
            $fs = Fees::settings(json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$rid]), true) ?: []);
            if ($a['currency'] === 'EUR' && !Fees::eurOn($fs) && ($old['currency'] ?? '') !== 'EUR') { $m = I18n::t('fee.no_eur'); throw new ApiError('VALIDATION', $m, ['currency' => $m]); }
            $row['currency'] = $a['currency'];
        }
        if ($a['paid'] && !($old['paid'] ?? 0)) $row['paid_at'] = date('Y-m-d');
        $row['paid_how'] = $a['paid'] ? ($a['paid_how'] !== '' ? $a['paid_how'] : (($old['paid_how'] ?? '') ?: self::howOf($a['pay_method'], $rid))) : '';
        if (!$a['paid']) $row['paid_at'] = '';
        // nasazení: ruční zadání má přednost před rankingem, ruční vymazání ranking už nedoplní
        $oldSeed = isset($old['seed']) ? (int)$old['seed'] : null;
        if (!$old) $row['seed_src'] = $row['seed'] !== null ? 'manual' : '';
        elseif ($row['seed'] !== $oldSeed) $row['seed_src'] = $row['seed'] !== null ? 'manual' : ($oldSeed !== null ? 'cleared' : $old['seed_src']);
        if ($old) {
            Db::update('entries', $row, 'id = ?', [$old['id']]);
            $id = $old['id'];
            foreach (['publish' => 'public', 'photo' => 'photo'] as $k => $kind)
                if ((int)$old['consent_' . $k] !== (int)$a['consent_' . $k]) Persons::consent($pid, $kind, (bool)$a['consent_' . $k], 'admin', $rid, $id);
        } else {
            $id = Ulid::new();
            $seq = (int)Db::val('SELECT COALESCE(MAX(seq), 0) + 1 FROM entries WHERE race_id = ?', [$rid]);
            Db::insert('entries', $row + ['id' => $id, 'race_id' => $rid, 'seq' => $seq, 'source' => 'admin', 'fee' => 0, 'currency' => 'CZK', 'created_at' => $now]);
            Persons::consent($pid, 'public', (bool)$a['consent_publish'], 'admin', $rid, $id);
            if ($a['consent_photo']) Persons::consent($pid, 'photo', true, 'admin', $rid, $id);
            // souhlas s veřejným zobrazením platí i pro osobu (poslední stav)
        }
        Db::update('persons', ['consent_publish' => (int)$a['consent_publish'], 'consent_photo' => (int)$a['consent_photo']], 'id = ?', [$pid]);
        Db::exec('DELETE FROM entry_events WHERE entry_id = ?', [$id]);
        foreach ($evIds as $ev) Db::insert('entry_events', ['entry_id' => $id, 'event_id' => $ev]);
        \Sup\Fed\Seeding::refresh(Db::one('SELECT * FROM races WHERE id = ?', [$rid]));
        // 2.9.6: upozornění závodníkovi (pořadatel přihlásil, změnil, odhlásil; platba přijata)
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$rid]);
        if ($chk) \Sup\Domain\EntryCheck::apply($id, $chk);
        if (!$old) Notify::entry($race, $id, 'new', 'org');
        elseif ($old['status'] !== 'cancelled' && $a['status'] === 'cancelled') Notify::entry($race, $id, 'off', 'org');
        elseif ($old['status'] === 'cancelled' && $a['status'] !== 'cancelled') Notify::entry($race, $id, 'back', 'org');
        elseif ($old['category_id'] !== $cat['id'] || array_diff($oldEv, $a['events']) || array_diff($a['events'], $oldEv)) Notify::entry($race, $id, 'change', 'org');
        if ($a['paid'] && !($old['paid'] ?? 0)) { Notify::paid($race, $id); Notify::clubPaid($race, [$id]); }
        if ($old) {
            $e2 = Db::one('SELECT * FROM entries WHERE id = ?', [$id]);
            $after = $snap($pid) + ['category' => $cat['name'], 'events' => $a['events']] + array_intersect_key($e2, $before);
            $ch = \Sup\Core\AuditText::diff($before, $after, array_keys($before));
            foreach (['email', 'phone', 'note', 'para_class'] as $k) if (isset($ch[$k])) $ch[$k] = ['…', '…'];   // kontakty, poznámky a para třída (zdravotní údaj) do záznamu ne – jen že se změnily
            Audit::log('entry.save', $id, $ch ? ['changes' => $ch] : [], $rid);
        } else Audit::log('entry.new', $id, ['bib' => $bib, 'category' => $cat['name'], 'events' => $a['events'], 'paid' => $a['paid'], 'status' => $a['status']], $rid);
        return Bibs::annotate($rid, Rows::entries($rid, $id))[0];
    }

    /** Přihláška pro správce federace bez přiřazení k závodu (0.21.31): bez kontaktů, poznámek, startovného a plateb. */
    public static function fedView(array $e): array
    {
        $e['fee'] = ['amount' => null, 'cur' => $e['fee']['cur'] ?? 'CZK', 'text' => '', 'missing' => false];
        $e['paid'] = false; $e['note'] = null; $e['vs'] = null;
        foreach (['vs_eff', 'pay_method', 'paid_how', 'paid_at', 'discount'] as $k) $e[$k] = '';
        foreach (['email', 'phone', 'note', 'member_no'] as $k) $e['person'][$k] = null;
        return $e;
    }
}
