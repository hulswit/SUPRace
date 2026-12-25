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
            // 2.9.62: rok závodu pro věk (jako 0.21; prázdné = rok začátku závodu)
            'year' => ['type' => 'int', 'min' => 2000, 'max' => 2100, 'opt' => true, 'null' => true],
            // 2.9.53: den konání disciplín (dřív v Přihláškách) – ve formuláři závodu pod disciplínami
            'disc_days' => ['type' => 'array', 'of' => ['type' => 'object', 'props' => ['code' => ['type' => 'string', 'max' => 3], 'day' => ['type' => 'int', 'min' => 1, 'max' => 7]]], 'max' => 7, 'opt' => true],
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
                    . 'cup: boolean; relay_teams: number; para: boolean; cam: { n: number; mb: number; last: number | null; part: number }; wait: number; recent: { at: number; who: string; action: string; label: string; subject: string; text: string }[] }',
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
                        'wait' => self::waiting($race, $s),   // 2.9.68: rozjížďky čekající na potvrzení (počet u Výsledků)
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
                'auth' => 'admin', 'write' => true,   // 2.9.58: jako 0.21 – nový závod zakládá jen správce federace (a přiřadí pořadatele)
                // 2.9.51: users = pořadatelé vybraní při založení (výchozí v administraci žádný); bez users zakladatel (API, starší klienti)
                'args' => self::editArgs() + ['users' => ['type' => 'array', 'of' => 'ulid', 'max' => 50, 'opt' => true],
                    // 2.9.53: z formuláře v administraci – průvodce nastavením se otevře sám při prvním vstupu pořadatele (import, API bez průvodce)
                    'wizard' => ['type' => 'bool', 'opt' => true, 'def' => false]],
                'ret' => Types::RACE,
                'run' => function (array $a) {
                    $id = Ulid::new(); $now = time();
                    Db::insert('races', ['id' => $id, 'slug' => Races::slug($a['name'], $a['date_from']), 'name' => $a['name'], 'name_en' => ($a['name_en'] ?? '') ?: null,
                        'place' => ($a['place'] ?? '') ?: null, 'country' => strtoupper($a['country']) ?: 'CZE', 'date_from' => $a['date_from'], 'date_to' => ($a['date_to'] ?? '') ?: null,
                        'status' => $a['status'], 'settings' => json_encode(self::settingsFrom($a, ($a['wizard'] ? ['wizard' => ['seen' => false]] : [])
                            + (Races::newDefaults() ? ['ready' => ['bib' => true, 'paid' => true, 'present' => true], 'gdpr' => Races::GDPR_DEFAULTS] : [])), JSON_UNESCAPED_UNICODE), 'created_at' => $now, 'updated_at' => $now]);
                    Races::setup($id, $a['events'], [], true);   // 2.9.88: výchozí nastavení disciplín
                    $me = Auth::user();
                    $users = isset($a['users']) ? array_values(array_unique($a['users'])) : [$me['id']];
                    $users = array_values(array_filter($users, fn($u) => (bool)Db::val("SELECT 1 FROM users WHERE id = ? AND active = 1 AND role <> 'coach'", [$u])));
                    foreach ($users as $u) Db::insert('user_races', ['user_id' => $u, 'race_id' => $id]);
                    Audit::log('race.new', $id, ['name' => $a['name'], 'users' => $users], $id);
                    if ($users) \Sup\Domain\Notify::organizers(Db::one('SELECT * FROM races WHERE id = ?', [$id]), [], $users, (string)$me['id'], (string)($me['name'] ?? ''));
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
                    Races::setup($a['race_id'], $a['events'], [], true);
                    $kept = array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$a['race_id']]), 'code');
                    $new = Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]);
                    $ch = \Sup\Core\AuditText::diff($old + ['events' => $oldEv], $new + ['events' => $kept], ['name', 'name_en', 'place', 'country', 'date_from', 'date_to', 'status', 'events']);
                    foreach (['description', 'public_url'] as $k) if (array_key_exists($k, $a) && (string)($settings[$k] ?? '') !== (string)$a[$k])
                        $ch[$k] = $k === 'description' ? ['…', '…'] : [$settings[$k] ?? '', $a[$k]];
                    $y0 = Races::year($old); $y1 = Races::year($new);
                    if ($y0 !== $y1) $ch['year'] = [$y0, $y1];
                    Audit::log('race.save', $a['race_id'], $ch ? ['changes' => $ch] : [], $a['race_id']);
                    $r = self::get($a['race_id']);
                    $stuck = array_values(array_diff($kept, $a['events']));
                    if ($stuck) $r['warning'] = I18n::t('race.events_kept', ['e' => implode(', ', $stuck)]);
                    return $r;
                },
            ],
            // 2.9.53: průvodce nastavením se otevře sám při prvním vstupu do nového závodu (jako 0.21.15) – po otevření se označí jako viděný
            'raceWizardSeen' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid'],
                'ret' => 'null',
                'run' => function (array $a) {
                    $r = Db::one('SELECT settings FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $s = json_decode((string)$r['settings'], true) ?: [];
                    if (($s['wizard']['seen'] ?? true) !== false) return null;
                    $s['wizard']['seen'] = true;
                    Db::update('races', ['settings' => json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)], 'id = ?', [$a['race_id']]);
                    return null;
                },
            ],
            // 2.9.51: smazání závodu (jako 0.21) – opsaný název, před smazáním záloha; od 2.9.58 jen správce
            'raceDelete' => [
                'auth' => 'admin', 'write' => true,   // 2.9.58: jako 0.21 – mazat smí jen správce federace (pořadatel závod archivuje)
                'args' => ['race_id' => 'ulid', 'confirm' => ['type' => 'string', 'max' => 200]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $race = Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    if ((int)$race['external']) throw new ApiError('VALIDATION', 'Závod mimo aplikaci se maže ve Federaci.');
                    if (trim($a['confirm']) !== trim((string)$race['name'])) {
                        $m = I18n::t('race.del_confirm', ['n' => $race['name']]);
                        throw new ApiError('VALIDATION', $m, ['confirm' => $m]);
                    }
                    try { \Sup\Ops\Backup::create('pred-smazanim'); }
                    catch (\Throwable $e) { @file_put_contents(DATA_DIR . '/error.log', date('c') . ' záloha před smazáním závodu: ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX); }
                    $sids = array_column(Db::all('SELECT series_id FROM series_races WHERE race_id = ?', [$race['id']]), 'series_id');
                    $n = (int)Db::val("SELECT COUNT(*) FROM entries WHERE race_id = ?", [$race['id']]);
                    Db::tx(function () use ($race) {
                        // tabulky bez cizího klíče na závod; ostatní (přihlášky, disciplíny, rozjížďky, události, PINy, videa…) smaže ON DELETE CASCADE
                        foreach (['results', 'sessions', 'series_results'] as $tb) Db::exec("DELETE FROM $tb WHERE race_id = ?", [$race['id']]);
                        Db::exec('UPDATE rank_requests SET race_id = NULL WHERE race_id = ?', [$race['id']]);
                        Db::exec('DELETE FROM races WHERE id = ?', [$race['id']]);
                    });
                    $dir = \Sup\Domain\Camera::dir($race['id']);
                    if (is_dir($dir)) {
                        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f)
                            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
                        @rmdir($dir);
                    }
                    \Sup\Fed\Source::reset();
                    foreach ($sids as $sid) \Sup\Fed\Series::recalc($sid);
                    Audit::log('race.delete', $race['id'], ['name' => $race['name'], 'date' => $race['date_from'], 'entries' => $n]);
                    return null;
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
        if (array_key_exists('year', $a)) { if (!$a['year'] || $a['year'] === (int)substr($a['date_from'], 0, 4)) unset($s['year']); else $s['year'] = $a['year']; }
        if (isset($a['disc_days'])) {
            // den jen v rozsahu termínu závodu, jen konané disciplíny (bez štafety)
            $n = !empty($a['date_to']) ? max(1, min(7, (int)round((strtotime($a['date_to'] . ' 12:00') - strtotime($a['date_from'] . ' 12:00')) / 86400) + 1)) : 1;
            $days = [];
            foreach ($a['disc_days'] as $d) if (in_array($d['code'], $a['events'], true) && $d['code'] !== 'R') $days[$d['code']] = min($n, $d['day']);
            $s['disc_days'] = $days;
        }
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

    /** 2.9.68: kolik rozjížděk čeká na potvrzení výsledku (uloženo v telefonu „K potvrzení“, příp. vše při confirm_all). */
    private static function waiting(array $race, array $s): int
    {
        if (!\Sup\Domain\Confirm::on($race, $s)) return 0;
        try { $n = 0; foreach (HeatsApi::states($race, $s) as $e) foreach ($e['starts'] ?? [] as $st) if (($st['conf'] ?? '') === 'wait') $n++; return $n; }
        catch (\Throwable) { return 0; }
    }
}
