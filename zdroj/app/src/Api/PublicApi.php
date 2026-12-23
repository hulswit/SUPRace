<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Domain\Ld;
use Sup\Domain\Org;
use Sup\Domain\Relay;
use Sup\Domain\Results;
use Sup\Domain\Schedule;

/**
 * Veřejný web závodu a tabule: přihlášení, rozjížďky (podle harmonogramu), výsledky, long distance živě, štafeta; kalendář závodů.
 * Jen veřejný pohled: jméno, klub a stát jen se souhlasem se zveřejněním (jinak jen startovní číslo); nikdy ročník, kontakty, poznámky.
 * Závod ve fázi Příprava není veřejný.
 */
final class PublicApi
{
    private const PERSON = '{ bib: number | null; name: string | null; club: string | null; nat: string | null; cat: string; sub: string | null; color: string; team?: boolean; prof?: string }';
    public const ROW = '{ id: string; rank: number | null; pos: number | null; status: string; res: string; gap: string; fin: string; pts: number | null; ll: boolean; pen?: number; orig?: number | null }';
    private const GROUP = '{ key: string; name: string; complete: boolean; para?: boolean; rows: ' . self::ROW . '[]; subs?: { sub: string; rows: { id: string; rank: number | null; overall: number | null; status: string; res: string }[] }[] }';
    public const RACE = '{ race: { slug: string; name: string; name_en: string | null; place: string | null; date_from: string; date_to: string | null; status: string; description: string; public_url: string; external: boolean; country: string }; '
        . 'org: { name: string; color: string; ink: string; accent: string; logo: string; nat: string }; rev: number; now: number; reg_open: boolean; cups_fq: { name: string; short: string; main: boolean; est: boolean; tables: { table: string; n: number; v: number }[] }[]; '
        . 'people: Record<string, ' . self::PERSON . '>; entries: { id: string; events: string[] }[]; '
        . 'results: { events: { code: string; kind: string; name: string; groups: ' . self::GROUP . '[] }[]; overall: { discs: string[]; series: number[]; weights: Record<string, number>; groups: ' . self::GROUP . '[] } | null; para: { discs: string[]; groups: ' . self::GROUP . '[] } | null }; '
        . 'reduced: Record<string, { events: { code: string; kind: string; name: string; groups: ' . self::GROUP . '[] }[]; overall: { discs: string[]; series: number[]; weights: Record<string, number>; groups: ' . self::GROUP . '[] } | null; para: { discs: string[]; groups: ' . self::GROUP . '[] } | null }>; nats: { nat: string; n: number }[]; nat_hint: string; videos: Record<string, Record<string, string>>; '
        . 'heats: { code: string; name: string; base: string; starts: { id: string; seq: number; time: string; grp_name: string; name: string; type: string; round: number; heat: number; done: boolean; wait: boolean; hold: string; prov: { id: string; pos: number; place: number | null; time: number | null; status: string }[]; para: boolean; at: number | null; last: number | null; '
        . 'rows: { id: string; pos: number; place: number | null; time: number | null; status: string; mk: string; ll: boolean }[] }[]; planned: { seq: number; time: string; grp_name: string; name: string }[] }[]; '
        . 'ld: { code: string; name: string; kind: string; closed: boolean; waves: { wave: number; start: number | null; count: number; course: number; cats: string[] }[]; '
        . 'rows: { id: string; cat: string; cat_name: string; wave: number; state: string; start: number | null; fin: number | null; net: number | null; result: number | null; rank: number | null; status: string; pen: number }[] }[] ; cup: { complete: boolean; discs: string[]; nat: string; min: number; count: number; cats: number; fill: number; clubs: { club: string; rank: number | null; eligible: boolean; total: number; started: number; sums: Record<string, number> }[] } | null }';

    private static function race(string $slug): array
    {
        $r = Db::one('SELECT * FROM races WHERE slug = ?', [$slug]);
        if (!$r || $r['status'] === 'prep') throw new ApiError('NOT_FOUND');
        return $r;
    }

    /** Veřejná data závodu – 2.8.17: výsledky z časomíry jen potvrzené (Domain\Confirm). */
    public static function data(array $race): array
    {
        $was = \Sup\Domain\Confirm::$public;
        \Sup\Domain\Confirm::$public = true;
        try { return self::build($race); } finally { \Sup\Domain\Confirm::$public = $was; }
    }

    private static function videos(array $race, array $people): array
    {
        $out = [];
        foreach (\Sup\Domain\Camera::racerClips($race) as $eid => $by)
            if (!empty($people[$eid]['consent'])) foreach ($by as $code => $x) $out[$eid][$code] = \Sup\Domain\Camera::racerUrl('p', $x['clip'], (string)$eid, (string)$code);
        return array_map(fn($x) => (object)$x, $out);
    }

    private static function build(array $race): array
    {
        $settings = json_decode((string)$race['settings'], true) ?: [];
        $en = I18n::lang() === 'en';
        $people = Results::people($race, 'public');
        $pub = [];
        $pid = array_column(Db::all('SELECT id, person_id FROM entries WHERE race_id = ?', [$race['id']]), 'person_id', 'id');
        foreach ($people as $id => $p) $pub[$id] = ['bib' => $p['bib'], 'name' => $p['first'] !== null ? trim($p['last'] . ' ' . $p['first']) : null, 'club' => $p['club'], 'nat' => $p['nat'],
            'cat' => (string)$p['cat'], 'sub' => $p['sub'] !== $p['code'] ? $p['sub'] : null, 'color' => $p['color']]
            + ($p['first'] !== null ? ['prof' => \Sup\Fed\Profiles::linkOf($pid[$id] ?? null)] : []);   // 2.9.0: odkaz na profil jen u zveřejněného jména
        // týmy štafety: název veřejně, členové jen se souhlasem
        foreach (Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind = 'relay'", [$race['id']]) as $rev)
            foreach (Relay::teams($race, $rev) as $t) $pub[$t['id']] = ['bib' => $t['bib'], 'name' => $t['name'], 'club' => implode(', ', array_map(fn($m) => ($people[$m['id']]['last'] ?? null) ?? ('#' . ($m['bib'] ?? '?')), $t['members'])),
                'nat' => null, 'cat' => $en && $rev['name_en'] ? $rev['name_en'] : $rev['name'], 'sub' => null, 'color' => $t['color'], 'team' => true];
        // výsledky a redukovaná pořadí po státech (0.21: jen když jsou ve výsledcích aspoň dva státy); počítá se ze všech závodníků,
        // řádky bez souhlasu se zveřejněním se v redukovaném pořadí nezobrazují (prozradily by státní příslušnost)
        $res = Results::forRace($race, $people);
        $nats = Results::nats($res, $people);
        $red = [];
        if (count($nats) > 1) foreach ($nats as $n) {
            $r = Results::reduced($race, $res, $people, $n['nat']);
            unset($r['nat']);
            $r = self::hideSubs($r, $people, true);   // 2.9.9: původní umístění (v závorce) jako 0.21
            $vis = function (array $groups) use ($people) { foreach ($groups as &$g) $g['rows'] = array_values(array_filter($g['rows'], fn($x) => $people[$x['id']]['consent'] ?? false)); return array_values(array_filter($groups, fn($g) => $g['rows'])); };
            foreach ($r['events'] as &$e) $e['groups'] = $vis($e['groups']);
            unset($e);
            if ($r['overall']) $r['overall']['groups'] = $vis($r['overall']['groups']);
            if ($r['para']) $r['para']['groups'] = $vis($r['para']['groups']);
            $red[$n['nat']] = $r;
        } else $nats = [];
        $entries = [];
        $ev = [];
        foreach (Db::all('SELECT ee.entry_id, re.code FROM entry_events ee JOIN race_events re ON re.id = ee.event_id WHERE re.race_id = ? ORDER BY re.sort', [$race['id']]) as $x) $ev[$x['entry_id']][] = $x['code'];
        foreach ($people as $id => $p) if (!$p['cancelled']) $entries[] = ['id' => $id, 'events' => $ev[$id] ?? []];
        // rozjížďky podle harmonogramu (bez seznamu závodníků z pohledu pořadatele – jména jsou v people)
        $heats = [];
        $states = HeatsApi::states($race, $settings, $sched);
        // 2.9.42: rozjížďka dojetá v časomíře, ale výsledek čeká na potvrzení → veřejně „čeká na potvrzení“ (ne „Na vodě“), bez výsledků
        $wait = [];
        foreach ($states as $h) foreach ($h['starts'] as $st) if (!$st['done'] && $st['conf'] === 'wait') $wait[$st['id']] = true;
        if ($wait) {
            $was = \Sup\Domain\Confirm::$public;
            \Sup\Domain\Confirm::$public = false;
            // 2.9.68: neoficiální dojezd čekající na potvrzení (pořadí s otazníkem, důvod časoměřiče – bez poznámky)
            try { foreach (HeatsApi::states($race, $settings) as $h) foreach ($h['starts'] as $st) if (isset($wait[$st['id']])) {
                if (!$st['done']) { unset($wait[$st['id']]); continue; }
                $wait[$st['id']] = ['hold' => $st['hold'], 'rows' => array_map(fn($r) => ['id' => $r['id'], 'pos' => $r['pos'], 'place' => $r['place'], 'time' => $r['time'], 'status' => $r['status']], $st['rows'])];
            } }
            finally { \Sup\Domain\Confirm::$public = $was; }
        }
        foreach ($states as $h) {
            $starts = array_map(fn($st) => ['id' => $st['id'], 'seq' => $st['seq'], 'time' => $st['time'], 'grp_name' => $st['grp_name'], 'name' => $st['name'], 'type' => $st['type'],
                'round' => $st['round'], 'heat' => $st['heat'], 'done' => $st['done'], 'wait' => isset($wait[$st['id']]), 'hold' => is_array($wait[$st['id']] ?? null) ? $wait[$st['id']]['hold'] : '',
                'prov' => is_array($wait[$st['id']] ?? null) ? $wait[$st['id']]['rows'] : [], 'para' => $st['para'], 'at' => $st['at'], 'last' => $st['last'] ?? null, 'rows' => array_map(fn($r) => ['id' => $r['id'], 'pos' => $r['pos'], 'place' => $r['place'],
                    'time' => $r['time'], 'status' => $r['status'], 'mk' => $r['mk'], 'll' => $r['ll']], $st['rows'])], $h['starts']);
            $planned = array_values(array_map(fn($it) => ['seq' => $it['seq'], 'time' => $it['time'], 'grp_name' => $it['grp_name'], 'name' => $it['name']],
                array_filter($sched[Schedule::baseOf($h['code'])]['items'] ?? [], fn($it) => $it['planned'] && $it['code'] === $h['code'])));
            $heats[] = ['code' => $h['code'], 'name' => $en && $h['name_en'] ? $h['name_en'] : $h['name'], 'base' => Schedule::baseOf($h['code']), 'starts' => $starts, 'planned' => $planned];
        }
        // long distance a štafeta živě
        $ld = [];
        foreach (Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind IN ('wave', 'relay') ORDER BY sort", [$race['id']]) as $e) {
            $p = Ld::project($race, $e, $settings);
            $ld[] = ['code' => $e['code'], 'name' => $en && $e['name_en'] ? $e['name_en'] : $e['name'], 'kind' => $e['kind'], 'closed' => $p['closed'], 'waves' => $p['waves'],
                'rows' => array_map(fn($r) => ['id' => $r['id'], 'cat' => $r['cat'], 'cat_name' => $r['cat_name'], 'wave' => $r['wave'], 'state' => $r['state'], 'start' => $r['start'], 'fin' => $r['fin'],
                    'net' => $r['net'], 'result' => $r['result'], 'rank' => $r['rank'], 'status' => $r['status'], 'pen' => $r['pen']], $p['rows'])];
        }
        return [
            'race' => ['slug' => $race['slug'], 'name' => $race['name'], 'name_en' => $race['name_en'], 'place' => $race['place'], 'date_from' => $race['date_from'], 'date_to' => $race['date_to'],
                'status' => $race['status'], 'description' => (string)($settings['description'] ?? ''), 'public_url' => (string)($settings['public_url'] ?? ''), 'external' => (bool)$race['external'], 'country' => (string)($race['country'] ?: '')],
            'org' => array_intersect_key(Org::public(), array_flip(['name', 'color', 'ink', 'accent', 'logo', 'nat'])), 'rev' => (int)$race['rev'], 'now' => (int)floor(microtime(true) * 1000),
            'reg_open' => RegApi::state($race, $settings)['open'],
            // body vítěze podle kvality startovního pole (jako 0.21 od 0.17.4): do dne závodu odhad podle přihlášených a dnešního rankingu
            'cups_fq' => self::cupsFq($race['id']),
            'people' => (object)$pub, 'entries' => $entries, 'results' => self::hideSubs($res, $people), 'heats' => $heats, 'ld' => $ld, 'cup' => self::cup($race),
            'reduced' => (object)$red, 'nats' => $nats, 'nat_hint' => Results::cfg($settings)['reduced_nat'],
            // 2.9.18: video z cíle k dojezdu long distance (jen se souhlasem se zveřejněním, podepsaný odkaz)
            'videos' => (object)self::videos($race, $people),
        ];
    }

    /** Soutěž klubů veřejně: jen kluby a body (bez jmen závodníků). */
    private static function cup(array $race): ?array
    {
        $c = \Sup\Domain\ClubCup::compute($race);
        if (!$c || !$c['clubs']) return null;
        return ['complete' => $c['complete'], 'discs' => $c['cfg']['discs'], 'nat' => (string)($c['cfg']['nat_eff'] ?? $c['cfg']['nat']), 'min' => $c['cfg']['min'],
            'count' => $c['cfg']['count'], 'cats' => $c['cfg']['cats'], 'fill' => $c['cfg']['fill'],
            'clubs' => array_map(fn($x) => ['club' => $x['club'], 'rank' => $x['rank'], 'eligible' => $x['eligible'], 'total' => $x['total'], 'started' => $x['started'],
                'sums' => (object)array_map(fn($d) => $d['sum'], $x['discs'])], $c['clubs'])];
    }

    /** Podkategorie prozrazují věk: závodník bez souhlasu se zveřejněním v nich není vidět (místa ostatních zůstávají, jak jsou). */
    private static function hideSubs(array $res, array $people, bool $orig = false): array
    {
        $f = function (array $groups) use ($people, $orig) {
            foreach ($groups as &$g) {
                foreach ($g['subs'] ?? [] as $k => $sub) $g['subs'][$k]['rows'] = array_values(array_filter($sub['rows'], fn($r) => $people[$r['id']]['consent'] ?? false));
                if (isset($g['subs'])) $g['subs'] = array_values(array_filter($g['subs'], fn($x) => $x['rows']));
                foreach ($g['rows'] as &$r) { unset($r['sum'], $r['val'], $r['parts']); if (!$orig) unset($r['orig']); }
                unset($r);
            }
            return $groups;
        };
        foreach ($res['events'] as &$e) $e['groups'] = $f($e['groups']);
        unset($e);
        if ($res['overall']) $res['overall'] = ['discs' => $res['overall']['discs'], 'series' => array_values($res['overall']['series'] ?? []), 'weights' => (object)($res['overall']['weights'] ?? []), 'groups' => $f($res['overall']['groups'])];
        if (!empty($res['para'])) $res['para'] = ['discs' => $res['para']['discs'], 'groups' => $f($res['para']['groups'])];
        else $res['para'] = null;
        return $res;
    }

    public static function fns(): array
    {
        return [
            'publicRaces' => [
                'auth' => 'public',
                'ret' => '{ slug: string; name: string; name_en: string | null; place: string | null; date_from: string; date_to: string | null; status: string; external: boolean; url: string; events: string[] }[]',
                'run' => function () {
                    $rows = Db::all("SELECT r.slug, r.name, r.name_en, r.place, r.date_from, r.date_to, r.status, r.external, r.settings,
                        (SELECT GROUP_CONCAT(code, ',') FROM (SELECT code FROM race_events WHERE race_id = r.id ORDER BY sort)) AS events
                        FROM races r WHERE r.status <> 'prep' ORDER BY r.date_from DESC, r.name");
                    return array_map(function ($r) {
                        $url = (string)((json_decode((string)$r['settings'], true) ?: [])['public_url'] ?? '');
                        unset($r['settings']);
                        return ['external' => (bool)$r['external'], 'url' => preg_match('~^https?://~i', $url) ? $url : '', 'events' => $r['events'] ? explode(',', $r['events']) : []] + $r;
                    }, $rows);
                },
            ],
            'publicRace' => [
                'auth' => 'public', 'rate' => [1200, 600],
                'args' => ['slug' => ['type' => 'string', 'max' => 80]],
                'ret' => self::RACE,
                'run' => fn(array $a) => self::data(self::race($a['slug'])),
            ],
            'publicPoll' => [
                'auth' => 'public', 'rate' => [2400, 600],
                'args' => ['slug' => ['type' => 'string', 'max' => 80], 'rev' => ['type' => 'int', 'min' => -1]],
                'ret' => '{ rev: number; changed: boolean }',
                'run' => function (array $a) {
                    $rev = (int)self::race($a['slug'])['rev'];
                    return ['rev' => $rev, 'changed' => $rev !== $a['rev']];
                },
            ],
        ];
    }

    /** Seriály závodu s body vítěze podle kvality startovního pole (veřejně jen neskryté). */
    public static function cupsFq(string $raceId, bool $public = true): array
    {
        $out = [];
        foreach (\Sup\Fed\Series::ofRace($raceId, $public) as $m) if ($m['fq'] && $m['fqt'])
            $out[] = ['name' => $m['name'] . ' ' . $m['year'], 'short' => $m['short'], 'main' => $m['main'], 'est' => $m['est'], 'tables' => $m['fqt']];
        return $out;
    }
}
