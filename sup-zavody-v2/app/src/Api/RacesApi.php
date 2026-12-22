<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Ulid;
use Sup\Domain\Races;
use Sup\Domain\Rows;
use Sup\Domain\Template;

/** Závody: seznam (správce vše, ostatní přiřazené), detail se strukturou, založení a úprava. */
final class RacesApi
{
    private const CODES = ['S', 'T', 'L', 'PS', 'PT', 'PL', 'R'];

    private static function editArgs(): array
    {
        return [
            'name' => ['type' => 'string', 'min' => 2, 'max' => 190],
            'name_en' => ['type' => 'string', 'max' => 190, 'opt' => true],
            'place' => ['type' => 'string', 'max' => 190, 'opt' => true],
            'country' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => 'CZE'],
            'date_from' => 'date',
            'date_to' => ['type' => 'date', 'opt' => true],
            'status' => ['type' => 'enum', 'values' => Races::STATUSES],
            'events' => ['type' => 'array', 'of' => ['type' => 'enum', 'values' => self::CODES], 'max' => 7],
            'description' => ['type' => 'string', 'max' => 4000, 'opt' => true],
            'public_url' => ['type' => 'string', 'max' => 300, 'opt' => true],
        ];
    }

    public static function fns(): array
    {
        return [
            'racesList' => [
                'auth' => 'user',
                'args' => ['external' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => Types::RACE_ROW . '[]',
                'run' => function (array $a) {
                    $u = Auth::user();
                    $w = $a['external'] ? '1 = 1' : 'r.external = 0'; $p = [];
                    if ($u['role'] !== 'admin') { $w .= ' AND r.id IN (SELECT race_id FROM user_races WHERE user_id = ?)'; $p[] = $u['id']; }
                    $rows = Db::all("SELECT r.id, r.slug, r.name, r.name_en, r.place, r.country, r.date_from, r.date_to, r.status, r.external,
                        (SELECT COUNT(*) FROM entries e WHERE e.race_id = r.id AND e.status <> 'cancelled') AS entries,
                        (SELECT GROUP_CONCAT(code, ',') FROM (SELECT code FROM race_events WHERE race_id = r.id ORDER BY sort)) AS events
                        FROM races r WHERE $w ORDER BY r.date_from DESC, r.name", $p);
                    foreach ($rows as &$r) { $r = Rows::bools($r); $r['events'] = $r['events'] ? explode(',', $r['events']) : []; }
                    return $rows;
                },
            ],
            'raceOverview' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ reg: { open: boolean; why: string; until: string }; series: { id: string; name: string; short: string; pts: number; sport: number; main: boolean; est: boolean; fq: boolean; fqt: { table: string; n: number; v: number }[] }[]; '
                    . 'cup: boolean; relay_teams: number; para: boolean; cam: { n: number; mb: number; last: number | null; part: number }; recent: { at: number; who: string; action: string; label: string; subject: string; text: string }[] }',
                'run' => function (array $a) {
                    $race = Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $s = json_decode((string)$race['settings'], true) ?: [];
                    $reg = RegApi::state($race, $s);
                    $para = \Sup\Fed\Source::isParaRace($race) || (bool)Db::val('SELECT 1 FROM entries e JOIN categories c ON c.id = e.category_id WHERE e.race_id = ? AND c.para = 1 AND e.status <> \'cancelled\' LIMIT 1', [$race['id']]);
                    return ['reg' => $reg + ['until' => (string)($s['reg_until'] ?? '')],
                        'series' => array_map(fn($x) => ['id' => $x['id'], 'name' => $x['name'], 'short' => $x['short'], 'pts' => $x['pts'], 'sport' => $x['sport'], 'main' => $x['main'], 'est' => $x['est'], 'fq' => $x['fq'], 'fqt' => $x['fqt']], \Sup\Fed\Series::ofRace($race['id'])),
                        'cup' => \Sup\Domain\ClubCup::on($race),
                        'relay_teams' => (int)Db::val('SELECT COUNT(*) FROM teams WHERE race_id = ?', [$race['id']]),
                        'para' => $para,
                        'cam' => \Sup\Domain\Camera::summary($race['id']),   // 2.9.16: videa z cílové kamery
                        'recent' => array_map(fn($r) => ['at' => $r['at'], 'who' => $r['actor_name'], 'action' => $r['action'], 'label' => $r['label'], 'subject' => $r['subject'], 'text' => $r['text']],
                            \Sup\Core\AuditText::rows(['a.race_id = ?'], [$race['id']], 8))];
                },
            ],
            'raceGet' => [
                'auth' => 'race', 'fed' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => Types::RACE,
                'run' => fn(array $a) => self::get($a['race_id']),
            ],
            'raceCreate' => [
                'auth' => 'roles:admin,organizer', 'write' => true,
                'args' => self::editArgs(),
                'ret' => Types::RACE,
                'run' => function (array $a) {
                    $id = Ulid::new(); $now = time();
                    Db::insert('races', ['id' => $id, 'slug' => Races::slug($a['name'], $a['date_from']), 'name' => $a['name'], 'name_en' => ($a['name_en'] ?? '') ?: null,
                        'place' => ($a['place'] ?? '') ?: null, 'country' => strtoupper($a['country']) ?: 'CZE', 'date_from' => $a['date_from'], 'date_to' => ($a['date_to'] ?? '') ?: null,
                        'status' => $a['status'], 'settings' => json_encode(self::settingsFrom($a, []), JSON_UNESCAPED_UNICODE), 'created_at' => $now, 'updated_at' => $now]);
                    Races::setup($id, $a['events']);
                    Db::insert('user_races', ['user_id' => Auth::user()['id'], 'race_id' => $id]);   // zakladatel je pořadatelem (správce se může v Nastavení → Pořadatelé odebrat)
                    Audit::log('race.new', $id, ['name' => $a['name']], $id);
                    return self::get($id);
                },
            ],
            'raceUpdate' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid'] + self::editArgs(),
                'ret' => Types::RACE,
                'run' => function (array $a) {
                    $old = Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $settings = json_decode($old['settings'], true) ?: [];
                    $oldEv = array_column(Db::all('SELECT code FROM race_events WHERE race_id = ? ORDER BY sort', [$a['race_id']]), 'code');
                    Db::update('races', ['name' => $a['name'], 'name_en' => ($a['name_en'] ?? '') ?: null, 'place' => ($a['place'] ?? '') ?: null,
                        'country' => strtoupper($a['country']) ?: 'CZE', 'date_from' => $a['date_from'], 'date_to' => ($a['date_to'] ?? '') ?: null, 'status' => $a['status'],
                        'settings' => json_encode(self::settingsFrom($a, $settings), JSON_UNESCAPED_UNICODE), 'updated_at' => time()], 'id = ?', [$a['race_id']]);
                    Races::setup($a['race_id'], $a['events']);
                    $kept = array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$a['race_id']]), 'code');
                    $new = Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]);
                    $ch = \Sup\Core\AuditText::diff($old + ['events' => $oldEv], $new + ['events' => $kept], ['name', 'name_en', 'place', 'country', 'date_from', 'date_to', 'status', 'events']);
                    foreach (['description', 'public_url'] as $k) if (array_key_exists($k, $a) && (string)($settings[$k] ?? '') !== (string)$a[$k])
                        $ch[$k] = $k === 'description' ? ['…', '…'] : [$settings[$k] ?? '', $a[$k]];
                    Audit::log('race.save', $a['race_id'], $ch ? ['changes' => $ch] : [], $a['race_id']);
                    $r = self::get($a['race_id']);
                    $stuck = array_values(array_diff($kept, $a['events']));
                    if ($stuck) $r['warning'] = I18n::t('race.events_kept', ['e' => implode(', ', $stuck)]);
                    return $r;
                },
            ],
            'raceAccess' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['race_id' => 'ulid', 'user_ids' => ['type' => 'array', 'of' => 'ulid', 'max' => 50]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $before = array_column(Db::all('SELECT user_id FROM user_races WHERE race_id = ?', [$a['race_id']]), 'user_id');
                    Db::exec('DELETE FROM user_races WHERE race_id = ?', [$a['race_id']]);
                    foreach (array_unique($a['user_ids']) as $u) if (Db::val('SELECT 1 FROM users WHERE id = ?', [$u])) Db::insert('user_races', ['user_id' => $u, 'race_id' => $a['race_id']]);
                    Audit::log('race.access', $a['race_id'], ['users' => $a['user_ids']], $a['race_id']);
                    // 2.9.6: upozornění přidaným / odebraným pořadatelům a ostatním pořadatelům závodu (kdo změnu udělal, nedostane nic)
                    $after = array_column(Db::all('SELECT user_id FROM user_races WHERE race_id = ?', [$a['race_id']]), 'user_id');
                    $me = \Sup\Core\Auth::user();
                    \Sup\Domain\Notify::organizers(Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]), $before, $after, (string)($me['id'] ?? ''), (string)($me['name'] ?? ''));
                    return null;
                },
            ],
        ];
    }

    private static function settingsFrom(array $a, array $s): array
    {
        foreach (['description', 'public_url'] as $k) if (array_key_exists($k, $a)) { if ($a[$k] === '') unset($s[$k]); else $s[$k] = $a[$k]; }
        return $s;
    }

    public static function get(string $id): array
    {
        $r = Db::one('SELECT id, slug, name, name_en, place, country, date_from, date_to, status, external, settings, lock_device FROM races WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
        $r['locked'] = $r['lock_device'] !== null && $r['lock_device'] !== '';
        unset($r['lock_device']);
        $r = Rows::bools($r);
        $r['settings'] = (object)(json_decode($r['settings'], true) ?: []);
        $r['events'] = Db::all("SELECT re.id, re.code, re.kind, re.name, re.name_en, re.sort,
            (SELECT COUNT(*) FROM entry_events ee JOIN entries e ON e.id = ee.entry_id WHERE ee.event_id = re.id AND e.status <> 'cancelled') AS entries
            FROM race_events re WHERE re.race_id = ? ORDER BY re.sort", [$id]);
        $r['categories'] = array_map([Rows::class, 'bools'], Db::all('SELECT id, code, name, name_en, gender, age_min, age_max, para, prone, group_id, sort FROM categories WHERE race_id = ? ORDER BY sort', [$id]));
        $r['groups'] = Db::all('SELECT id, name, name_en, color, sort FROM start_groups WHERE race_id = ? ORDER BY sort', [$id]);
        $r['users'] = Db::all('SELECT u.id, u.name FROM user_races ur JOIN users u ON u.id = ur.user_id WHERE ur.race_id = ? ORDER BY u.name', [$id]);
        $r['fed_view'] = Auth::fedViewer($id);
        if ($r['fed_view']) {   // bez startovného, platebních údajů a textů GDPR (jako 0.21.31)
            $st = (array)$r['settings'];
            unset($st['fees'], $st['gdpr'], $st['privacy_text']);
            $r['settings'] = (object)$st;
        }
        return $r;
    }

    /** Kódy disciplín s názvy (pro formuláře). */
    public static function eventNames(): array
    {
        $o = [];
        foreach (Template::EVENTS as $c => $e) $o[$c] = I18n::lang() === 'en' ? $e[2] : $e[1];
        return $o;
    }
}
