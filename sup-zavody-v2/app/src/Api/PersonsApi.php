<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Ulid;
use Sup\Domain\Clubs;
use Sup\Domain\Dupes;
use Sup\Domain\Persons;
use Sup\Domain\Rows;

/** Registr osob a kluby (správce; seznam klubů i pro ostatní přihlášené). */
final class PersonsApi
{
    /** 2.9.91: osoba v možné duplicitě (bez kontaktů). */
    private const DUP = '{ id: string; first_name: string; last_name: string; birth_year: number | null; gender: string; club: string | null; member: boolean; member_no: string | null; n: number; account: boolean }';

    /** Sloučí klub $from do $into: osoby, aliasy, trenéři a odkazy pro kluby přejdou, název $from se stane aliasem. */
    private static function mergeClub(string $fromId, string $intoId): void
    {
        if ($fromId === $intoId) throw new ApiError('VALIDATION', I18n::t('club.merge_self'));
        $from = Db::one('SELECT * FROM clubs WHERE id = ?', [$fromId]) ?? throw new ApiError('NOT_FOUND');
        Db::one('SELECT id FROM clubs WHERE id = ?', [$intoId]) ?? throw new ApiError('NOT_FOUND');
        Db::exec('UPDATE persons SET club_id = ? WHERE club_id = ?', [$intoId, $fromId]);
        Db::exec('UPDATE club_aliases SET club_id = ? WHERE club_id = ?', [$intoId, $fromId]);
        foreach (['club_coaches', 'club_links'] as $t) Db::exec("UPDATE $t SET club_id = ? WHERE club_id = ?", [$intoId, $fromId]);   // 2.9.2
        Db::exec('DELETE FROM clubs WHERE id = ?', [$fromId]);
        Db::exec('INSERT OR IGNORE INTO club_aliases (alias, club_id) VALUES (?, ?)', [$from['name_norm'] ?: Clubs::norm($from['name']), $intoId]);
        Db::exec("UPDATE v1_map SET new_id = ? WHERE kind = 'club' AND new_id = ?", [$intoId, $fromId]);
        Audit::log('club.merge', $intoId, ['from' => $from['name']]);
    }

    public static function fns(): array
    {
        $personArgs = EntriesApi::personArgs() + [
            'note' => ['type' => 'string', 'max' => 2000, 'opt' => true, 'def' => ''],
            'consent_publish' => ['type' => 'bool', 'opt' => true],
            'consent_photo' => ['type' => 'bool', 'opt' => true],
            'member' => ['type' => 'bool', 'opt' => true],
            // 2.9.65: stálá startovní čísla (Děti, Open, Sport – Sport platí i pro ParaSup)
            'perm_kids' => ['type' => 'int', 'min' => 1, 'max' => 99999, 'opt' => true, 'null' => true],
            'perm_open' => ['type' => 'int', 'min' => 1, 'max' => 99999, 'opt' => true, 'null' => true],
            'perm_sport' => ['type' => 'int', 'min' => 1, 'max' => 99999, 'opt' => true, 'null' => true],
        ];
        return [
            'personsList' => [
                'auth' => 'admin',
                'args' => ['q' => ['type' => 'string', 'max' => 80, 'opt' => true, 'def' => ''], 'limit' => ['type' => 'int', 'min' => 1, 'max' => 2000, 'opt' => true, 'def' => 200]],
                'ret' => '{ total: number; rows: ' . Types::PERSON_ROW . '[] }',
                'run' => function (array $a) {
                    $rows = trim($a['q']) === '' ? Db::all('SELECT p.*, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id ORDER BY p.last_name, p.first_name LIMIT ' . (int)$a['limit'])
                        : Persons::search($a['q'], $a['limit']);
                    $cnt = [];
                    foreach (Db::all("SELECT person_id, COUNT(*) n FROM entries WHERE status <> 'cancelled' GROUP BY person_id") as $r) $cnt[$r['person_id']] = (int)$r['n'];
                    $out = [];
                    foreach ($rows as $r) {
                        $p = Rows::person($r);
                        $out[] = ['id' => $p['id'], 'first_name' => $p['first_name'], 'last_name' => $p['last_name'], 'gender' => $p['gender'], 'birth_year' => $p['birth_year'],
                            'nation' => $p['nation'], 'club' => $p['club'], 'member_no' => $p['member_no'], 'member' => $p['member'], 'entries' => $cnt[$p['id']] ?? 0,
                            'perm' => implode(' · ', array_filter([$r['perm_kids'] ? 'D ' . $r['perm_kids'] : '', $r['perm_open'] ? 'O ' . $r['perm_open'] : '', $r['perm_sport'] ? 'S ' . $r['perm_sport'] : '']))];
                    }
                    return ['total' => (int)Db::val('SELECT COUNT(*) FROM persons'), 'rows' => $out];
                },
            ],
            'personGet' => [
                'auth' => 'admin',
                'args' => ['id' => 'ulid'],
                'ret' => '{ person: ' . Types::PERSON . '; entries: { id: string; race_id: string; race: string; date_from: string; category: string | null; bib: number | null; status: string; events: string }[]; consents: { kind: string; value: boolean; source: string; race: string | null; actor: string; created_at: number }[]; memberships: { year: number; member_no: string; club: string; paid: boolean }[] }',
                'run' => function (array $a) {
                    $p = Db::one('SELECT p.*, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id WHERE p.id = ?', [$a['id']]) ?? throw new ApiError('NOT_FOUND');
                    return [
                        'person' => Rows::person($p),
                        'entries' => Db::all("SELECT e.id, e.race_id, r.name AS race, r.date_from, c.name AS category, e.bib, e.status,
                            COALESCE((SELECT GROUP_CONCAT(re.code, ' ') FROM entry_events ee JOIN race_events re ON re.id = ee.event_id WHERE ee.entry_id = e.id), '') AS events
                            FROM entries e JOIN races r ON r.id = e.race_id LEFT JOIN categories c ON c.id = e.category_id WHERE e.person_id = ? ORDER BY r.date_from DESC", [$a['id']]),
                        'consents' => array_map(fn($r) => ['value' => (bool)$r['value']] + $r, Db::all('SELECT co.kind, co.value, co.source, r.name AS race, COALESCE(u.name, co.actor) AS actor, co.created_at
                            FROM consents co LEFT JOIN races r ON r.id = co.race_id LEFT JOIN users u ON co.actor = \'u:\' || u.id WHERE co.person_id = ? ORDER BY co.created_at DESC, co.id DESC', [$a['id']])),
                        'memberships' => array_map(fn($r) => ['paid' => (bool)$r['paid']] + $r, Db::all('SELECT year, member_no, club, paid FROM memberships WHERE person_id = ? ORDER BY year DESC', [$a['id']])),
                    ];
                },
            ],
            'personSave' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => 'ulid'] + $personArgs,
                'ret' => Types::PERSON,
                'run' => function (array $a) {
                    $old = Db::one('SELECT * FROM persons WHERE id = ?', [$a['id']]) ?? throw new ApiError('NOT_FOUND');
                    Persons::save($a['id'], $a, 'admin');
                    $extra = ['note' => $a['note'] ?: null];
                    foreach (['publish' => 'public', 'photo' => 'photo'] as $k => $kind) {
                        if (!isset($a['consent_' . $k])) continue;
                        $extra['consent_' . $k] = (int)$a['consent_' . $k];
                        if ((int)$old['consent_' . $k] !== (int)$a['consent_' . $k]) Persons::consent($a['id'], $kind, (bool)$a['consent_' . $k], 'admin');
                    }
                    if (isset($a['member'])) $extra['member'] = (int)$a['member'];
                    // 2.9.65: stálá čísla – jedno číslo nesmí mít dva závodníci (Děti a Open v rámci pohlaví, Sport společně)
                    $lbl = ['perm_kids' => 'Děti', 'perm_open' => 'Open', 'perm_sport' => 'Sport'];
                    foreach ($lbl as $k => $l) {
                        if (!array_key_exists($k, $a)) continue;
                        $n = $a[$k];
                        if ($n !== null) {
                            $g = $k === 'perm_sport' || $a['gender'] === 'X' ? '' : " AND (gender = '" . $a['gender'] . "' OR gender = 'X')";
                            $who = Db::one("SELECT first_name, last_name FROM persons WHERE $k = ? AND id <> ?$g", [$n, $a['id']]);
                            if ($who) { $m = I18n::t('perm.dup', ['n' => $n, 'k' => $l, 'who' => $who['last_name'] . ' ' . $who['first_name']]); throw new ApiError('VALIDATION', $m, [$k => $m]); }
                        }
                        $extra[$k] = $n;
                    }
                    Db::update('persons', $extra, 'id = ?', [$a['id']]);
                    Audit::log('person.save', $a['id'], ['name' => $a['first_name'] . ' ' . $a['last_name']]);
                    return Rows::person(Db::one('SELECT p.*, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id WHERE p.id = ?', [$a['id']]));
                },
            ],
            'personMerge' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['from' => 'ulid', 'into' => 'ulid'],
                'ret' => 'null',
                'run' => function (array $a) {
                    if ($a['from'] === $a['into']) throw new ApiError('VALIDATION');
                    $from = Db::one('SELECT * FROM persons WHERE id = ?', [$a['from']]) ?? throw new ApiError('NOT_FOUND');
                    Db::one('SELECT id FROM persons WHERE id = ?', [$a['into']]) ?? throw new ApiError('NOT_FOUND');
                    $clash = Db::val('SELECT r.name FROM entries a JOIN entries b ON a.race_id = b.race_id JOIN races r ON r.id = a.race_id WHERE a.person_id = ? AND b.person_id = ?', [$a['from'], $a['into']]);
                    if ($clash) throw new ApiError('VALIDATION', I18n::t('person.merge_clash', ['r' => $clash]));
                    foreach (['entries', 'consents', 'person_changes', 'rank_requests', 'ext_results'] as $t) Db::exec("UPDATE $t SET person_id = ? WHERE person_id = ?", [$a['into'], $a['from']]);
                    // účet závodníka (2.9.1) přejde na cílovou osobu, pokud ta svůj účet nemá
                    if (!Db::val('SELECT 1 FROM racer_accounts WHERE person_id = ?', [$a['into']])) Db::exec('UPDATE racer_accounts SET person_id = ? WHERE person_id = ?', [$a['into'], $a['from']]);
                    Db::exec('UPDATE OR IGNORE memberships SET person_id = ? WHERE person_id = ?', [$a['into'], $a['from']]);
                    // chybějící údaje cílové osoby doplní ze slučované
                    foreach (['birth_year', 'email', 'phone', 'member_no', 'club_id', 'para_class', 'note', 'photo'] as $k)
                        if ($from[$k] !== null && $from[$k] !== '') Db::exec("UPDATE persons SET $k = ? WHERE id = ? AND ($k IS NULL OR $k = '')", [$from[$k], $a['into']]);
                    Db::exec("UPDATE v1_map SET new_id = ? WHERE kind = 'person' AND new_id = ?", [$a['into'], $a['from']]);
                    Db::exec('DELETE FROM persons WHERE id = ?', [$a['from']]);
                    Db::exec('DELETE FROM person_not_dup WHERE a = ? OR b = ?', [$a['from'], $a['from']]);   // 2.9.91
                    Audit::log('person.merge', $a['into'], ['from' => $a['from'], 'name' => $from['first_name'] . ' ' . $from['last_name']]);
                    return null;
                },
            ],
            'clubsList' => [
                'auth' => 'user',
                'ret' => Types::CLUB . '[]',
                'run' => function () {
                    $al = [];
                    foreach (Db::all('SELECT alias, club_id FROM club_aliases ORDER BY alias') as $r) $al[$r['club_id']][] = $r['alias'];
                    return array_map(fn($c) => $c + ['aliases' => $al[$c['id']] ?? []], Db::all('SELECT c.id, c.name, c.short, c.country,
                        (SELECT COUNT(*) FROM persons p WHERE p.club_id = c.id) AS persons FROM clubs c ORDER BY c.name COLLATE NOCASE'));
                },
            ],
            'clubSave' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => ['type' => 'ulid', 'opt' => true], 'name' => ['type' => 'string', 'min' => 2, 'max' => 120], 'short' => ['type' => 'string', 'max' => 30, 'opt' => true, 'def' => ''],
                    'country' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => 'CZE'], 'aliases' => ['type' => 'array', 'of' => ['type' => 'string', 'max' => 120], 'max' => 50, 'opt' => true, 'def' => []]],
                'ret' => 'string',
                'run' => function (array $a) {
                    $now = time();
                    $id = $a['id'] ?? Ulid::new();
                    $row = ['name' => $a['name'], 'name_norm' => Clubs::norm($a['name']), 'short' => $a['short'] ?: null, 'country' => strtoupper($a['country']) ?: 'CZE', 'updated_at' => $now];
                    if (isset($a['id'])) { if (!Db::update('clubs', $row, 'id = ?', [$id])) throw new ApiError('NOT_FOUND'); }
                    else Db::insert('clubs', $row + ['id' => $id, 'created_at' => $now]);
                    Db::exec('DELETE FROM club_aliases WHERE club_id = ?', [$id]);
                    foreach (array_unique(array_filter(array_map([Clubs::class, 'norm'], $a['aliases']))) as $al) {
                        if ($al === $row['name_norm']) continue;
                        $other = Db::val('SELECT club_id FROM club_aliases WHERE alias = ?', [$al]) ?? Db::val('SELECT id FROM clubs WHERE name_norm = ? AND id <> ?', [$al, $id]);
                        if ($other) throw new ApiError('VALIDATION', I18n::t('club.alias_taken', ['a' => $al]));
                        Db::insert('club_aliases', ['alias' => $al, 'club_id' => $id]);
                    }
                    Audit::log(isset($a['id']) ? 'club.save' : 'club.new', $id, ['name' => $a['name']]);
                    return $id;
                },
            ],
            'clubMerge' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['from' => 'ulid', 'into' => 'ulid'],
                'ret' => 'null',
                'run' => function (array $a) { self::mergeClub($a['from'], $a['into']); return null; },
            ],
            // 2.9.91: možné duplicity závodníků (jako 0.21 Závodníci → Možné duplicity)
            'personDupes' => [
                'auth' => 'admin',
                'args' => ['race_id' => ['type' => 'ulid', 'opt' => true], 'limit' => ['type' => 'int', 'min' => 1, 'max' => 500, 'opt' => true, 'def' => 200]],
                'ret' => '{ pairs: { a: ' . self::DUP . '; b: ' . self::DUP . '; why: "same" | "year1" | "noyear" | "swap" | "first" | "last" }[]; total: number; race: string }',
                'run' => fn(array $a) => Dupes::persons($a['limit'], $a['race_id'] ?? null) + ['race' => isset($a['race_id']) ? (string)Db::val('SELECT name FROM races WHERE id = ?', [$a['race_id']]) : ''],
            ],
            'personNotDup' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['a' => 'ulid', 'b' => 'ulid'],
                'ret' => 'null',
                'run' => function (array $a) {
                    if ($a['a'] === $a['b']) throw new ApiError('VALIDATION');
                    $n = Db::all('SELECT first_name, last_name FROM persons WHERE id IN (?, ?)', [$a['a'], $a['b']]);
                    if (count($n) !== 2) throw new ApiError('NOT_FOUND');
                    Dupes::notDup($a['a'], $a['b'], Auth::actor());
                    Audit::log('person.not_dup', $a['a'], ['who' => implode(' × ', array_map(fn($x) => $x['last_name'] . ' ' . $x['first_name'], $n))]);
                    return null;
                },
            ],
            // 2.9.91: návrhy na sloučení klubů (jako 0.21 Kluby → Návrhy ke sloučení)
            'clubSuggest' => [
                'auth' => 'admin',
                'ret' => '{ items: { id: string; name: string; persons: number; entries: number; aliases: string[] }[] }[]',
                'run' => fn() => Dupes::clubs(),
            ],
            'clubNotSame' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['ids' => ['type' => 'array', 'of' => 'ulid', 'min' => 2, 'max' => 50]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $names = array_column(Db::all('SELECT name FROM clubs WHERE id IN (' . implode(',', array_fill(0, count($a['ids']), '?')) . ')', $a['ids']), 'name');
                    if (count($names) < 2) throw new ApiError('NOT_FOUND');
                    Dupes::clubsNotSame($names, Auth::actor());
                    Audit::log('club.not_same', null, ['names' => $names]);
                    return null;
                },
            ],
            'clubMergeGroup' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['into' => 'ulid', 'ids' => ['type' => 'array', 'of' => 'ulid', 'max' => 50], 'name' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => '']],
                'ret' => '{ persons: number }',
                'run' => function (array $a) {
                    $into = Db::one('SELECT * FROM clubs WHERE id = ?', [$a['into']]) ?? throw new ApiError('NOT_FOUND');
                    $name = trim($a['name']);
                    if ($name !== '' && $name !== $into['name']) {
                        $nn = Clubs::norm($name);
                        if ($nn === '') throw new ApiError('VALIDATION', I18n::t('club.name_bad'), ['name' => I18n::t('club.name_bad')]);
                        $other = Db::val('SELECT id FROM clubs WHERE name_norm = ? AND id <> ?', [$nn, $a['into']]);
                        if ($other && !in_array($other, $a['ids'], true)) throw new ApiError('VALIDATION', I18n::t('club.alias_taken', ['a' => $name]), ['name' => I18n::t('club.alias_taken', ['a' => $name])]);
                    }
                    foreach (array_unique($a['ids']) as $id) if ($id !== $a['into']) self::mergeClub($id, $a['into']);
                    if ($name !== '' && $name !== $into['name']) {
                        $nn = Clubs::norm($name);
                        Db::exec('DELETE FROM club_aliases WHERE alias = ?', [$nn]);
                        Db::update('clubs', ['name' => $name, 'name_norm' => $nn, 'updated_at' => time()], 'id = ?', [$a['into']]);
                        $old = $into['name_norm'] ?: Clubs::norm($into['name']);
                        if ($old !== $nn) Db::exec('INSERT OR IGNORE INTO club_aliases (alias, club_id) VALUES (?, ?)', [$old, $a['into']]);
                        Audit::log('club.save', $a['into'], ['changes' => ['name' => [$into['name'], $name]]]);
                    }
                    return ['persons' => (int)Db::val('SELECT COUNT(*) FROM persons WHERE club_id = ?', [$a['into']])];
                },
            ],
        ];
    }
}
