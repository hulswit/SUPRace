<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Throttle;
use Sup\Domain\ClubEntries;
use Sup\Domain\Coaches;
use Sup\Domain\Racers;

/**
 * Trenéři a kluby na veřejném webu (2.9.2, jako 0.21): záložka Můj klub v účtu závodníka (racerClub*), odkaz pro klub od pořadatele
 * (clubLink*, veřejné s tokenem k), schvalování rolí správcem federace (coach*) a odkazy v administraci závodu (clubLinks*).
 */
final class ClubApi
{
    private const EVENTS = ['type' => 'array', 'of' => ['type' => 'string', 'max' => 3], 'max' => 7];
    private const ITEMS = ['type' => 'array', 'max' => ClubEntries::MAX, 'of' => ['type' => 'object', 'props' => [
        'person_id' => ['type' => 'ulid', 'opt' => true],
        'new' => ['type' => 'object', 'opt' => true, 'props' => ['first_name' => ['type' => 'string', 'max' => 80], 'last_name' => ['type' => 'string', 'max' => 80],
            'gender' => ['type' => 'enum', 'values' => ['', 'M', 'F']], 'birth_year' => ['type' => 'int', 'min' => 0, 'max' => 2100]]],
        'code' => ['type' => 'enum', 'values' => ['Open', 'Sport', 'Děti', 'ParaSup']], 'events' => self::EVENTS]]];
    private const SET = ['type' => 'object', 'props' => ['events' => self::EVENTS + ['opt' => true], 'code' => ['type' => 'string', 'max' => 20, 'opt' => true], 'off' => ['type' => 'bool', 'opt' => true]]];
    private const PAYG = '{ vs: string; count: number; amount: number; due: number; paid: number; cur: "CZK" | "EUR"; pay: ' . RegApi::PAY . ' | null }';
    private const RACE = '{ id: string; slug: string; name: string; name_en: string | null; date_from: string; date_to: string | null; place: string | null; open: boolean; until: string; year: number; '
        . 'events: { code: string; name: string; name_en: string | null }[]; codes: string[]; online: boolean; eur: boolean; online_eur: boolean; consent_required: boolean; '
        . 'cup: { max: number; discs: string[]; groups: string[]; nat: string; can_edit: boolean; ids: string[]; cand: { id: string; name: string; cat: string; bib: number | null; discs: string[]; on: boolean; why: string }[] } | null; '
        . 'entries: { id: string; seq: number; name: string; birth_year: number | null; gender: string; code: string; category: string; events: string[]; off: boolean; bib: number | null; own: boolean; can_edit: boolean; by: "club" | "self" | "org"; fee: number | null; cur: string; paid: boolean; pay_method: string; vs: string }[]; '
        . 'pays: ' . self::PAYG . '[] }';
    private const ROSTER = '{ club: string; year: number; kids_max: number; persons: { id: string; first_name: string; last_name: string; birth_year: number | null; gender: "M" | "F" | "X"; consent: boolean; code: string; in_race: { id: string; seq: number; off: boolean } | null }[] }';
    private const DONE = '{ count: number; vs: string; names: string[] }';
    private const FILE = ['type' => 'object', 'opt' => true, 'props' => ['name' => ['type' => 'string', 'max' => 200], 'data' => ['type' => 'string', 'max' => 8_000_000]]];
    private const FPREV = '{ club: string; consent: boolean | null; consent_found: boolean | null; counts: Record<string, number>; '
        . 'rows: { row: number; name: string; birth_year: number | null; group: string; events: string[]; status: "new" | "update" | "same" | "locked" | "check" | "error"; msg: string[]; changes: string[] }[]; '
        . 'missing: { id: string; seq: number; name: string }[] }';
    private const FDONE = '{ created: number; updated: number; off: number; vs: string }';

    /** Šablona hromadné přihlášky (stejná jako pro pořadatele). */
    private static function template(): array
    {
        $bin = @file_get_contents(APP_DIR . '/templates/hromadna-prihlaska.xlsx');
        if (!$bin) throw new ApiError('SERVER', 'Šablona hromadné přihlášky chybí.');
        return ['name' => 'hromadna-prihlaska.xlsx', 'data' => base64_encode($bin)];
    }

    /** Náhled bez interních údajů řádku. */
    private static function fprev(array $p): array
    {
        foreach ($p['rows'] as &$r) unset($r['in']);
        return $p;
    }
    private const CLUB = '{ requests: { id: string; club_id: string | null; club: string; status: "open" | "active" | "rejected" | "revoked"; note: string; answer: string; at: number }[]; clubs: { id: string; name: string }[]; club: { id: string; name: string } | null; races: ' . self::RACE . '[]; club_names: string[] }';
    private const COACH = '{ id: string; club: string; status: string; note: string; answer: string; at: number; resolved_at: number | null; email: string; person: string; person_club: string }';
    private const LINK = '{ id: string; club: string; created_at: number; created_by: string; expires_at: number; revoked: boolean; used_at: number | null; valid: boolean }';

    /** Záznam změn jménem odkazu pro klub ('l:<id odkazu>'). */
    private static function asLink(array $c, callable $fn): mixed
    {
        $prev = \Sup\Core\Auth::$as;
        \Sup\Core\Auth::$as = 'l:' . $c['link_id'];
        try { return $fn(); } finally { \Sup\Core\Auth::$as = $prev; }
    }

    private static function coach(array $a): array { return Coaches::coachCtx(Racers::require(), $a['club_id']); }

    private static function club(?string $clubId): array
    {
        $r = Racers::require();
        $clubs = Coaches::clubsOf($r['account']['id']);
        $out = ['requests' => Coaches::ofAccount($r['account']['id']), 'clubs' => $clubs, 'club' => null, 'races' => [],
            'club_names' => array_column(Db::all('SELECT name FROM clubs c WHERE EXISTS (SELECT 1 FROM persons p WHERE p.club_id = c.id) ORDER BY name'), 'name')];
        if (!$clubs) return $out;
        $pick = $clubId && in_array($clubId, array_column($clubs, 'id'), true) ? $clubId : $clubs[0]['id'];
        $k = Coaches::coachCtx($r, $pick);
        $out['club'] = ['id' => $k['club_id'], 'name' => $k['club']];
        $out['races'] = ClubEntries::races($k);
        return $out;
    }

    private static function linkInfo(array $k): array
    {
        return ['club' => $k['club'], 'expires_at' => $k['expires_at'], 'races' => ClubEntries::races($k), 'org' => (string)(\Sup\Core\Config::get('org', [])['name'] ?? '')];
    }

    public static function fns(): array
    {
        $cid = ['club_id' => 'ulid'];
        $k = ['k' => ['type' => 'string', 'max' => 64]];
        $enter = ['race_id' => 'ulid', 'items' => self::ITEMS, 'pay' => ['type' => 'enum', 'values' => ['online', 'cash']], 'consent' => ['type' => 'bool', 'opt' => true, 'def' => false], 'currency' => ['type' => 'enum', 'values' => ['CZK', 'EUR'], 'opt' => true, 'def' => 'CZK']];
        $linkRet = '{ club: string; expires_at: number; races: ' . self::RACE . '[]; org: string }';
        $file = ['race_id' => 'ulid', 'file' => self::FILE, 'text' => ['type' => 'string', 'max' => 2_000_000, 'opt' => true, 'def' => ''], 'consent' => ['type' => 'bool', 'opt' => true, 'def' => false]];
        $fsave = ['pick' => ['type' => 'array', 'of' => ['type' => 'int', 'min' => 1, 'max' => 100000], 'max' => 2000], 'off' => ['type' => 'array', 'of' => 'ulid', 'max' => 2000, 'opt' => true, 'def' => []],
            'pay' => ['type' => 'enum', 'values' => ['online', 'cash']]];
        return [
            // ---------- trenér (účet závodníka) ----------
            'racerClub' => ['auth' => 'racer', 'args' => ['club_id' => ['type' => 'ulid', 'opt' => true]], 'ret' => self::CLUB, 'run' => fn(array $a) => self::club($a['club_id'] ?? null)],
            'racerCoachRequest' => [
                'auth' => 'racer', 'write' => true, 'rate' => [10, 3600],
                'args' => ['club' => ['type' => 'string', 'max' => 120], 'note' => ['type' => 'string', 'max' => 1000, 'opt' => true, 'def' => '']],
                'ret' => self::CLUB,
                'run' => function (array $a) { Coaches::request(Racers::require()['account'], $a['club'], $a['note']); return self::club(null); },
            ],
            'racerClubRoster' => ['auth' => 'racer', 'args' => $cid + ['race_id' => 'ulid'], 'ret' => self::ROSTER, 'run' => fn(array $a) => ClubEntries::roster(self::coach($a), $a['race_id'])],
            // 2.9.15: hromadná přihláška klubu ze souboru (šablona ČFSAS, CSV, tabulka z Excelu)
            'racerClubFileTemplate' => ['auth' => 'racer', 'args' => $cid, 'ret' => '{ name: string; data: string }', 'run' => function (array $a) { self::coach($a); return self::template(); }],
            'racerClubFilePreview' => [
                'auth' => 'racer', 'rate' => [60, 3600],
                'args' => $cid + $file, 'ret' => self::FPREV,
                'run' => fn(array $a) => self::fprev(ClubEntries::filePreview(self::coach($a), $a['race_id'], $a, $a['consent'])),
            ],
            'racerClubFileSave' => [
                'auth' => 'racer', 'write' => true, 'rate' => [40, 3600],
                'args' => $cid + $file + $fsave, 'ret' => '{ done: ' . self::FDONE . '; club: ' . self::CLUB . ' }',
                'run' => function (array $a) {
                    $k = self::coach($a);
                    $done = ClubEntries::fileSave($k, $a['race_id'], $a, $a['pick'], $a['off'], $a['pay'], $a['consent']);
                    return ['done' => $done, 'club' => self::club($k['club_id'])];
                },
            ],
            'racerClubEnter' => [
                'auth' => 'racer', 'write' => true, 'rate' => [40, 3600],
                'args' => $cid + $enter, 'ret' => '{ done: ' . self::DONE . '; club: ' . self::CLUB . ' }',
                'run' => function (array $a) {
                    $k = self::coach($a);
                    $done = ClubEntries::enter($k, $a['race_id'], $a['items'], $a['pay'], $a['consent'], $a['currency']);
                    return ['done' => $done, 'club' => self::club($k['club_id'])];
                },
            ],
            'racerClubEntry' => [
                'auth' => 'racer', 'write' => true,
                'args' => $cid + ['id' => 'ulid', 'set' => self::SET], 'ret' => self::CLUB,
                'run' => function (array $a) { $k = self::coach($a); ClubEntries::edit($k, $a['id'], $a['set']); return self::club($k['club_id']); },
            ],
            'racerClubTeam' => [
                'auth' => 'racer', 'write' => true,
                'args' => $cid + ['race_id' => 'ulid', 'ids' => ['type' => 'array', 'of' => 'ulid', 'max' => 50]], 'ret' => self::CLUB,
                'run' => function (array $a) { $k = self::coach($a); ClubEntries::cupTeam($k, $a['race_id'], $a['ids']); return self::club($k['club_id']); },
            ],
            'racerClubResults' => [
                'auth' => 'racer', 'rate' => [120, 3600],
                'args' => $cid + ['from' => ['type' => 'date', 'opt' => true, 'def' => ''], 'to' => ['type' => 'date', 'opt' => true, 'def' => '']],
                'ret' => '{ from: string; to: string; rows: { date: string; race: string; slug: string; disc: string; grp: string; name: string; place: number | null; st: string; res: string; final: boolean }[]; stats: { races: number; starts: number; athletes: number; wins: number; podiums: number } }',
                'run' => function (array $a) {
                    $y = date('Y');
                    return ClubEntries::results(self::coach($a), $a['from'] ?: "$y-01-01", $a['to'] ?: "$y-12-31");
                },
            ],

            // ---------- odkaz pro klub (bez účtu) ----------
            'clubLinkGet' => ['auth' => 'public', 'rate' => [300, 600], 'args' => $k, 'ret' => $linkRet, 'run' => fn(array $a) => self::linkInfo(Coaches::linkCtx($a['k']))],
            'clubLinkRoster' => [
                'auth' => 'public', 'rate' => [300, 600], 'args' => $k, 'ret' => self::ROSTER,
                'run' => function (array $a) { $c = Coaches::linkCtx($a['k']); return ClubEntries::roster($c, $c['race_id']); },
            ],
            'clubLinkFileTemplate' => ['auth' => 'public', 'args' => $k, 'ret' => '{ name: string; data: string }', 'run' => function (array $a) { Coaches::linkCtx($a['k']); return self::template(); }],
            'clubLinkFilePreview' => [
                'auth' => 'public', 'rate' => [60, 3600],
                'args' => $k + array_diff_key($file, ['race_id' => 1]), 'ret' => self::FPREV,
                'run' => function (array $a) { $c = Coaches::linkCtx($a['k']); return self::fprev(ClubEntries::filePreview($c, $c['race_id'], $a, $a['consent'])); },
            ],
            'clubLinkFileSave' => [
                'auth' => 'public', 'write' => true, 'rate' => [40, 3600],
                'args' => $k + array_diff_key($file, ['race_id' => 1]) + $fsave, 'ret' => '{ done: ' . self::FDONE . '; link: ' . $linkRet . ' }',
                'run' => function (array $a) {
                    $c = Coaches::linkCtx($a['k']);
                    Throttle::hit('clubenter|' . $c['link_id'], 40, 3600);
                    $done = self::asLink($c, fn() => ClubEntries::fileSave($c, $c['race_id'], $a, $a['pick'], $a['off'], $a['pay'], $a['consent']));
                    return ['done' => $done, 'link' => self::linkInfo($c)];
                },
            ],
            'clubLinkEnter' => [
                'auth' => 'public', 'write' => true, 'rate' => [40, 3600],
                'args' => $k + array_diff_key($enter, ['race_id' => 1]), 'ret' => '{ done: ' . self::DONE . '; link: ' . $linkRet . ' }',
                'run' => function (array $a) {
                    $c = Coaches::linkCtx($a['k']);
                    Throttle::hit('clubenter|' . $c['link_id'], 40, 3600);
                    $done = self::asLink($c, fn() => ClubEntries::enter($c, $c['race_id'], $a['items'], $a['pay'], $a['consent'], $a['currency']));
                    return ['done' => $done, 'link' => self::linkInfo($c)];
                },
            ],
            'clubLinkEntry' => [
                'auth' => 'public', 'write' => true, 'rate' => [200, 3600],
                'args' => $k + ['id' => 'ulid', 'set' => self::SET], 'ret' => $linkRet,
                'run' => function (array $a) { $c = Coaches::linkCtx($a['k']); self::asLink($c, fn() => ClubEntries::edit($c, $a['id'], $a['set'])); return self::linkInfo($c); },
            ],
            'clubLinkTeam' => [
                'auth' => 'public', 'write' => true, 'rate' => [100, 3600],
                'args' => $k + ['ids' => ['type' => 'array', 'of' => 'ulid', 'max' => 50]], 'ret' => $linkRet,
                'run' => function (array $a) { $c = Coaches::linkCtx($a['k']); self::asLink($c, fn() => ClubEntries::cupTeam($c, $c['race_id'], $a['ids'])); return self::linkInfo($c); },
            ],

            // ---------- správce federace ----------
            'coachesList' => ['auth' => 'admin', 'ret' => '{ open: ' . self::COACH . '[]; active: ' . self::COACH . '[]; done: ' . self::COACH . '[] }', 'run' => fn() => Coaches::admin()],
            'coachResolve' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => 'ulid', 'ok' => 'bool', 'answer' => ['type' => 'string', 'max' => 1000, 'opt' => true, 'def' => '']], 'ret' => 'null',
                'run' => function (array $a) { Coaches::resolve($a['id'], $a['ok'], $a['answer']); return null; },
            ],
            'coachRevoke' => ['auth' => 'admin', 'write' => true, 'args' => ['id' => 'ulid'], 'ret' => 'null', 'run' => function (array $a) { Coaches::revoke($a['id']); return null; }],

            // ---------- odkazy v administraci závodu ----------
            'clubLinks' => [
                'auth' => 'race', 'args' => ['race_id' => 'ulid'],
                'ret' => '{ links: ' . self::LINK . '[]; clubs: string[] }',
                'run' => fn(array $a) => ['links' => Coaches::links($a['race_id']), 'clubs' => array_column(Db::all('SELECT name FROM clubs ORDER BY name'), 'name')],
            ],
            'clubLinkCreate' => [
                'auth' => 'race', 'write' => true, 'args' => ['race_id' => 'ulid', 'club' => ['type' => 'string', 'max' => 120]],
                'ret' => '{ id: string; club: string; url: string; expires_at: number }',
                'run' => fn(array $a) => Coaches::linkCreate(Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND'), $a['club']),
            ],
            'clubLinkRevoke' => [
                'auth' => 'race', 'write' => true, 'args' => ['race_id' => 'ulid', 'id' => 'ulid'], 'ret' => 'null',
                'run' => function (array $a) { Coaches::linkRevoke($a['race_id'], $a['id']); return null; },
            ],
        ];
    }
}
