<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Ulid;

/**
 * Štafety (pravidla 0.21): tým = `size` přihlášených závodníků závodu v pořadí úseků, nejvýš `max_m` dospělých mužů a `max_f` dospělých žen
 * (kohokoli může nahradit dítě do 15 let v roce závodu), každý závodník jen v jednom týmu, kluby se mohou lišit. Týmy zapisuje pořadatel.
 * Tým nemá vlastní číslo – platí číslo člena na posledním úseku. Měří se jen čas týmu (hromadný start, cíl, penalizace, stavy) stejným
 * výpočtem jako long distance (Ld::project, závodníci = týmy). Startovné za tým, zaplaceno ano / ne.
 */
final class Relay
{
    public const DEFAULTS = ['size' => 4, 'max_m' => 2, 'max_f' => 2, 'fee' => 0, 'info' => ''];

    public static function cfg(array $ev): array
    {
        $f = json_decode((string)($ev['format'] ?? '{}'), true) ?: [];
        $c = [];
        foreach (self::DEFAULTS as $k => $d) $c[$k] = $f[$k] ?? $d;
        return ['size' => (int)$c['size'], 'max_m' => (int)$c['max_m'], 'max_f' => (int)$c['max_f'], 'fee' => (float)$c['fee'], 'info' => (string)$c['info']];
    }

    /** Týmy se členy (jméno, pohlaví, dítě, číslo, barva sady). */
    public static function teams(array $race, array $ev): array
    {
        $year = (int)substr((string)$race['date_from'], 0, 4);
        $sets = array_column(Db::all('SELECT id, color FROM start_groups WHERE race_id = ?', [$race['id']]), 'color', 'id');
        $out = [];
        foreach (Db::all('SELECT * FROM teams WHERE event_id = ? ORDER BY created_at, id', [$ev['id']]) as $t) {
            $m = Db::all('SELECT tm.leg, e.id, e.bib, e.group_id, e.status, p.first_name, p.last_name, p.gender, p.birth_year, c.code AS cat, cl.name AS club
                FROM team_members tm JOIN entries e ON e.id = tm.entry_id JOIN persons p ON p.id = e.person_id
                LEFT JOIN categories c ON c.id = e.category_id LEFT JOIN clubs cl ON cl.id = p.club_id WHERE tm.team_id = ? ORDER BY tm.leg', [$t['id']]);
            $members = array_map(fn($x) => ['id' => $x['id'], 'leg' => (int)$x['leg'], 'bib' => $x['bib'] !== null ? (int)$x['bib'] : null, 'first' => $x['first_name'], 'last' => $x['last_name'],
                'gender' => $x['gender'], 'kid' => $x['cat'] === 'Děti' || ($x['birth_year'] && $year - (int)$x['birth_year'] <= Template::KIDS_MAX_AGE),
                'club' => $x['club'], 'color' => $sets[$x['group_id'] ?? ''] ?? '#dddddd', 'group_id' => $x['group_id']], $m);
            $last = $members ? end($members) : null;
            $out[] = ['id' => $t['id'], 'name' => $t['name'], 'paid' => (bool)$t['paid'], 'bib' => $last['bib'] ?? null, 'color' => $last['color'] ?? '#dddddd',
                'set' => $last['group_id'] ?? null, 'members' => $members];
        }
        return $out;
    }

    /** Závodníci pro výpočet měření (Ld::project): týmy. */
    public static function entrants(array $race, array $ev): array
    {
        $name = I18n::lang() === 'en' && $ev['name_en'] ? $ev['name_en'] : $ev['name'];
        $out = [];
        foreach (self::teams($race, $ev) as $t) {
            $out[$t['id']] = ['id' => $t['id'], 'bib' => $t['bib'], 'first' => implode(', ', array_map(fn($m) => $m['last'], $t['members'])), 'last' => $t['name'], 'club' => null,
                'cat' => $ev['id'], 'cat_name' => $name, 'set' => $t['set'], 'color' => $t['color'], 'wave' => 1, 'cancelled' => false, 'factor' => 1.0,
                'start' => null, 'fin' => null, 'status' => '', 'auto' => false, 'pen' => 0, 'reason' => '', 'touched' => false];
        }
        return $out;
    }

    /** Uložení týmu: kontrola složení (počet, muži / ženy, děti, jeden tým na závodníka). @return string id týmu */
    public static function save(array $race, array $ev, ?string $id, string $name, array $members): string
    {
        $c = self::cfg($ev);
        $name = trim($name);
        if ($name === '') throw new ApiError('VALIDATION', I18n::t('relay.name'), ['name' => I18n::t('relay.name')]);
        $members = array_values($members);
        if (count($members) !== $c['size']) throw new ApiError('VALIDATION', I18n::t('relay.size', ['n' => $c['size']]));
        if (count(array_unique($members)) !== count($members)) throw ApiError::of('VALIDATION', 'relay.twice');
        if ($id !== null && !Db::val('SELECT 1 FROM teams WHERE id = ? AND event_id = ?', [$id, $ev['id']])) throw new ApiError('NOT_FOUND');
        $year = (int)substr((string)$race['date_from'], 0, 4);
        $men = 0; $women = 0;
        foreach ($members as $eid) {
            $e = Db::one("SELECT e.status, p.first_name, p.last_name, p.gender, p.birth_year, c.code FROM entries e JOIN persons p ON p.id = e.person_id
                LEFT JOIN categories c ON c.id = e.category_id WHERE e.id = ? AND e.race_id = ?", [$eid, $race['id']]) ?? throw ApiError::of('VALIDATION', 'relay.no_entry');
            $who = $e['first_name'] . ' ' . $e['last_name'];
            if ($e['status'] === 'cancelled') throw new ApiError('VALIDATION', I18n::t('relay.cancelled', ['n' => $who]));
            $other = Db::val('SELECT t.name FROM team_members tm JOIN teams t ON t.id = tm.team_id WHERE tm.entry_id = ? AND t.event_id = ? AND t.id IS NOT ?', [$eid, $ev['id'], $id]);
            if ($other) throw new ApiError('VALIDATION', I18n::t('relay.other', ['n' => $who, 't' => $other]));
            $kid = $e['code'] === 'Děti' || ($e['birth_year'] && $year - (int)$e['birth_year'] <= Template::KIDS_MAX_AGE);
            if ($kid) continue;
            if ($e['gender'] === 'F') $women++; else $men++;
        }
        if ($men > $c['max_m']) throw new ApiError('VALIDATION', I18n::t('relay.max_m', ['n' => $c['max_m']]));
        if ($women > $c['max_f']) throw new ApiError('VALIDATION', I18n::t('relay.max_f', ['n' => $c['max_f']]));
        if ($id === null) {
            $id = Ulid::new();
            Db::insert('teams', ['id' => $id, 'race_id' => $race['id'], 'event_id' => $ev['id'], 'name' => $name, 'paid' => 0, 'created_at' => time()]);
        } else Db::update('teams', ['name' => $name], 'id = ?', [$id]);
        Db::exec('DELETE FROM team_members WHERE team_id = ?', [$id]);
        foreach ($members as $i => $eid) Db::insert('team_members', ['team_id' => $id, 'entry_id' => $eid, 'leg' => $i + 1]);
        return $id;
    }
}
