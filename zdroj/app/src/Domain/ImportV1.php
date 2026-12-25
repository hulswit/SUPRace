<?php
declare(strict_types=1);

namespace Sup\Domain;

use PDO;
use Sup\Core\Audit;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\Ulid;

/**
 * Převod dat z dosavadní aplikace (0.21.x, SQLite) do v2.
 *
 * Převádí: uživatele (s hesly), kluby a aliasy, osoby (sloučené osoby → cílová osoba), členství, historii souhlasů,
 * závody (i mimo aplikaci), disciplíny, kategorie a sady čísel podle šablony, přihlášky (čísla, platby, poznámky, kontakty),
 * týmy štafet, přístupy pořadatelů k závodům, název a barvu organizace.
 * Výsledky (rozjížďky, long distance, mimo aplikaci) a seriály převedou další etapy ze stejného souboru (data/import-v1.sqlite)
 * přes mapu ID v tabulce v1_map.
 */
final class ImportV1
{
    public const FILE = 'import-v1.sqlite';
    private PDO $src;
    private array $map = [];
    private array $stats = [];
    private int $now;

    public function __construct(string $path)
    {
        $this->src = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $this->now = time();
    }

    public static function path(): string { return DATA_DIR . '/' . self::FILE; }

    /** Je soubor databáze dosavadní aplikace? Vrátí chybu nebo null. */
    public static function check(string $path): ?string
    {
        if (!is_file($path) || filesize($path) < 1024) return 'empty';
        if (file_get_contents($path, false, null, 0, 16) !== "SQLite format 3\0") return 'not_sqlite';
        try {
            $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $t = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
            foreach (['persons', 'entries', 'races', 'users', 'clubs', 'entry_discs'] as $need) if (!in_array($need, $t, true)) return 'not_v1';
        } catch (\Throwable) { return 'not_sqlite'; }
        return null;
    }

    /** Počty v souboru (náhled před převodem). */
    public function preview(): array
    {
        $c = fn(string $sql) => (int)$this->src->query($sql)->fetchColumn();
        return [
            'users' => $c('SELECT COUNT(*) FROM users'),
            'clubs' => $c('SELECT COUNT(*) FROM clubs'),
            'persons' => $c('SELECT COUNT(*) FROM persons WHERE merged_into IS NULL'),
            'persons_merged' => $c('SELECT COUNT(*) FROM persons WHERE merged_into IS NOT NULL'),
            'races' => $c('SELECT COUNT(*) FROM races WHERE external = 0'),
            'races_ext' => $c('SELECT COUNT(*) FROM races WHERE external = 1'),
            'entries' => $c('SELECT COUNT(*) FROM entries'),
            'teams' => $this->has('relay_teams') ? $c('SELECT COUNT(*) FROM relay_teams') : 0,
            'consents' => $this->has('consents') ? $c('SELECT COUNT(*) FROM consents') : 0,
            'memberships' => $this->has('memberships') ? $c('SELECT COUNT(*) FROM memberships') : 0,
            'accounts' => $this->has('racer_accounts') ? $c('SELECT COUNT(*) FROM racer_accounts WHERE active = 1') : 0,
            'version' => $this->has('schema_version') ? $c('SELECT MAX(version) FROM schema_version') : 0,
        ];
    }

    /** Jsou ve v2 už nějaká data závodů a osob? */
    public static function targetEmpty(): bool
    {
        return !Db::val('SELECT 1 FROM races LIMIT 1') && !Db::val('SELECT 1 FROM persons LIMIT 1') && !Db::val('SELECT 1 FROM clubs LIMIT 1');
    }

    /** Smaže závody, osoby, kluby a mapu (uživatelé zůstanou) – pro opakovaný převod. */
    public static function wipeTarget(): void
    {
        foreach (['person_not_dup', 'club_not_same', 'club_links', 'club_coaches', 'racer_accounts', 'person_changes', 'v1_map', 'consents', 'memberships', 'series', 'point_systems', 'fed_links', 'rank_requests', 'races', 'persons', 'club_aliases', 'clubs'] as $t) Db::exec("DELETE FROM $t");
    }

    public function run(): array
    {
        return Db::tx(function () {
            $this->org();
            $this->users();
            $this->clubs();
            $this->persons();
            Clubs::fixCountries();
            $this->memberships();
            $this->races();
            $this->entries();
            $this->teams();
            $this->ld();
            $this->heats();
            $this->consents();
            $this->fed();
            $this->accounts();
            $this->notDup();
            $this->stat('cup_nominations', ClubCup::adoptLegacy(Db::pdo()));
            $this->saveMap();
            Audit::log('import.v1', null, $this->stats);
            return $this->stats;
        });
    }

    // ---------------------------------------------------------------------------------------------

    private function has(string $table): bool
    {
        return (bool)$this->src->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = " . $this->src->quote($table))->fetchColumn();
    }

    private function hasCol(string $table, string $col): bool
    {
        foreach ($this->src->query('PRAGMA table_info(' . $table . ')')->fetchAll() as $c) if ($c['name'] === $col) return true;
        return false;
    }

    private function rows(string $sql): array { return $this->src->query($sql)->fetchAll(); }

    private function setting(string $k): ?string
    {
        $v = $this->src->query('SELECT v FROM settings WHERE k = ' . $this->src->quote($k))->fetchColumn();
        return $v === false ? null : (string)$v;
    }

    private function id(int $ts): string { return Ulid::new(max(0, $ts) * 1000); }

    private function stat(string $k, int $n = 1): void { $this->stats[$k] = ($this->stats[$k] ?? 0) + $n; }

    private function org(): void
    {
        $name = $this->setting('org_name');
        $color = $this->setting('color_brand');
        if (!$name) return;
        $o = Config::get('org', []);
        $o['name'] = $name;
        if ($color && preg_match('/^#[0-9a-f]{6}$/i', $color)) $o['color'] = strtolower($color);
        $accent = $this->setting('color_accent');
        if ($accent && preg_match('/^#[0-9a-f]{6}$/i', $accent)) $o['accent'] = strtolower($accent);
        $o['langs'] ??= ['cs', 'en'];
        Config::set('org', $o);
    }

    private function users(): void
    {
        foreach ($this->rows('SELECT * FROM users') as $u) {
            $email = mb_strtolower(trim($u['email']));
            $have = Db::val('SELECT id FROM users WHERE email = ?', [$email]);
            if ($have) { $this->map['user'][$u['id']] = $have; $this->stat('users_existing'); continue; }
            $id = $this->id((int)$u['created_at']);
            $hash = (string)($u['password_hash'] ?? '');
            Db::insert('users', [
                'id' => $id, 'email' => $email, 'name' => $u['name'] ?: $email,
                'pw_hash' => str_starts_with($hash, '$2y$') || str_starts_with($hash, '$argon') ? $hash : '!',   // ! = heslo nastaví správce
                'role' => in_array($u['role'], ['admin', 'organizer'], true) ? $u['role'] : 'organizer',
                'lang' => 'cs', 'active' => (int)$u['active'], 'created_at' => (int)$u['created_at'], 'last_login' => $u['last_login_at'] ? (int)$u['last_login_at'] : null,
            ]);
            $this->map['user'][$u['id']] = $id;
            $this->stat('users');
        }
    }

    private function clubs(): void
    {
        foreach ($this->rows('SELECT * FROM clubs ORDER BY id') as $c) {
            $id = Clubs::find($c['name']);
            if (!$id) {
                $id = $this->id((int)$c['created_at']);
                Db::insert('clubs', ['id' => $id, 'name' => $c['name'], 'name_norm' => Clubs::norm($c['name']), 'short' => null, 'country' => 'CZE',
                    'created_at' => (int)$c['created_at'], 'updated_at' => (int)$c['created_at']]);
                $this->stat('clubs');
            }
            $this->map['club'][$c['id']] = $id;
        }
        if ($this->has('club_aliases')) foreach ($this->rows('SELECT * FROM club_aliases') as $a) {
            $club = $this->map['club'][$a['club_id']] ?? null;
            $norm = Clubs::norm($a['alias'] ?: $a['alias_norm']);
            if (!$club || $norm === '' || Db::val('SELECT 1 FROM club_aliases WHERE alias = ?', [$norm]) || Db::val('SELECT 1 FROM clubs WHERE name_norm = ?', [$norm])) continue;
            Db::insert('club_aliases', ['alias' => $norm, 'club_id' => $club]);
            $this->stat('club_aliases');
        }
    }

    private function persons(): void
    {
        $all = $this->rows('SELECT * FROM persons ORDER BY id');
        $byId = array_column($all, null, 'id');
        $src = ['registry' => 'registry', 'entry' => 'entry', 'ext' => 'ext', 'self' => 'web'];
        foreach ($all as $p) {
            if ($p['merged_into'] !== null) continue;
            $nat = strtoupper(trim((string)$p['nat']));
            $club = (int)($p['club_id'] ?? 0) && isset($this->map['club'][$p['club_id']]) ? $this->map['club'][$p['club_id']]
                : Clubs::ensure((string)$p['club'], $nat, (int)$p['created_at']);
            $id = $this->id((int)$p['created_at']);
            Db::insert('persons', [
                'id' => $id, 'first_name' => trim($p['first_name']), 'last_name' => trim($p['last_name']),
                'gender' => in_array($p['gender'], ['M', 'F'], true) ? $p['gender'] : 'X',
                'birth_year' => $p['birth_year'] ? (int)$p['birth_year'] : null, 'nation' => $nat,
                'club_id' => $club, 'member_no' => $p['member_no'] !== '' ? $p['member_no'] : null,
                'email' => $p['email'] !== '' ? mb_strtolower($p['email']) : null, 'phone' => $p['phone'] !== '' ? $p['phone'] : null,
                'note' => ($p['note'] ?? '') !== '' ? $p['note'] : null,
                'para_class' => ($p['para_class'] ?? '') !== '' ? $p['para_class'] : null,
                'consent_publish' => (int)($p['consent_public'] ?? 0), 'consent_gdpr' => (int)($p['consent_gdpr'] ?? 0), 'consent_photo' => (int)($p['consent_photo'] ?? 0),
                'member' => (int)$p['member'], 'source' => $src[$p['source']] ?? 'import',
                // 2.9.65: stálá startovní čísla
                'perm_kids' => isset($p['perm_kids']) && $p['perm_kids'] !== null && $p['perm_kids'] !== '' ? (int)$p['perm_kids'] : null,
                'perm_open' => isset($p['perm_open']) && $p['perm_open'] !== null && $p['perm_open'] !== '' ? (int)$p['perm_open'] : null,
                'perm_sport' => isset($p['perm_sport']) && $p['perm_sport'] !== null && $p['perm_sport'] !== '' ? (int)$p['perm_sport'] : null,
                'created_at' => (int)$p['created_at'], 'updated_at' => (int)$p['updated_at'],
            ]);
            $this->map['person'][$p['id']] = $id;
            $this->stat('persons');
        }
        // sloučené osoby → cílová osoba (řetěz sloučení)
        foreach ($all as $p) {
            if ($p['merged_into'] === null) continue;
            $t = $p; $guard = 0;
            while ($t && $t['merged_into'] !== null && $guard++ < 20) $t = $byId[$t['merged_into']] ?? null;
            if ($t && isset($this->map['person'][$t['id']])) { $this->map['person'][$p['id']] = $this->map['person'][$t['id']]; $this->stat('persons_merged'); }
        }
    }

    private function memberships(): void
    {
        if (!$this->has('memberships')) return;
        foreach ($this->rows('SELECT * FROM memberships ORDER BY id') as $m) {
            $pid = $this->map['person'][$m['person_id']] ?? null;
            if (!$pid || Db::val('SELECT 1 FROM memberships WHERE person_id = ? AND year = ?', [$pid, $m['year']])) continue;
            Db::insert('memberships', ['id' => $this->id((int)$m['created_at']), 'person_id' => $pid, 'year' => (int)$m['year'], 'member_no' => $m['member_no'],
                'club' => $m['club'], 'fee' => $m['fee'] !== null ? (int)$m['fee'] : null, 'paid' => (int)$m['paid'], 'paid_at' => $m['paid_at'] ? (int)$m['paid_at'] : null,
                'note' => $m['note'], 'created_at' => (int)$m['created_at'], 'updated_at' => (int)$m['updated_at']]);
            $this->stat('memberships');
        }
    }

    private function races(): void
    {
        $today = date('Y-m-d');
        foreach ($this->rows('SELECT * FROM races ORDER BY id') as $r) {
            $s = json_decode((string)($r['settings'] ?? ''), true) ?: [];
            $ext = (int)($r['external'] ?? 0);
            $dateTo = $r['date_to'] ?: $r['date_from'];
            if ($r['status'] === 'archive') $status = 'archive';
            elseif ($dateTo && $dateTo < $today) $status = 'done';
            elseif (!$ext && !empty($s['reg_online']) && (empty($s['reg_until']) || $s['reg_until'] > date('Y-m-d\TH:i'))) $status = 'reg';
            else $status = 'prep';
            $legacyKeys = ['fmt', 'fmt_grp', 'plans', 'schedule', 'waves', 'ld_plan', 'overall', 'ccup', 'relay', 'para', 'prone', 'perm_mode',
                'sub_min', 'sub_nested', 'reduced_nat', 'engine', 'ext_discs', 'wizard'];
            $settings = array_diff_key($s, array_flip($legacyKeys));
            unset($settings['discs']);
            $legacy = array_intersect_key($s, array_flip($legacyKeys));
            if ($legacy) $settings['v1'] = $legacy;
            if (($r['note'] ?? '') !== '') $settings['note'] = $r['note'];
            if (($s['perm_mode'] ?? 'reserve') === 'off') $settings['bibs'] = ['mode' => 'own', 'ranges' => new \stdClass()];   // 2.9.65: stálá čísla nepoužívat = vlastní čísla od 1
            $id = $this->id((int)$r['created_at']);
            Db::insert('races', [
                'id' => $id, 'slug' => $this->freeSlug($r['slug']),
                'name' => $r['name'], 'name_en' => null, 'place' => $r['place'] ?: null, 'country' => $r['country'] ?: 'CZE',
                'date_from' => $r['date_from'] ?: date('Y-m-d', (int)$r['created_at']), 'date_to' => $r['date_to'] ?: null,
                'status' => $status, 'settings' => json_encode($settings ?: new \stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'settings_v' => 1, 'rev' => 0, 'external' => $ext, 'created_at' => (int)$r['created_at'], 'updated_at' => (int)$r['updated_at'],
            ]);
            $this->map['race'][$r['id']] = $id;
            $this->stat($ext ? 'races_ext' : 'races');
            if ($ext) continue;
            $codes = array_values(array_filter((array)($s['discs'] ?? []), fn($c) => isset(Template::EVENTS[$c])));
            if (!empty($s['relay']['on'])) $codes[] = 'R';
            $formats = [];
            foreach ($codes as $c) {
                $f = array_filter(['fmt' => $s['fmt'][$c] ?? null, 'groups' => $s['fmt_grp'][$c] ?? null, 'plans' => $s['plans'][$c] ?? null, 'schedule' => $s['schedule'][$c] ?? null]);
                if ($f) $formats[$c] = ['v1' => $f];
            }
            Races::setup($id, $codes, $formats);
        }
        if ($this->has('race_users')) foreach ($this->rows('SELECT * FROM race_users') as $ru) {
            $u = $this->map['user'][$ru['user_id']] ?? null; $r = $this->map['race'][$ru['race_id']] ?? null;
            if ($u && $r) { Db::exec('INSERT OR IGNORE INTO user_races (user_id, race_id) VALUES (?, ?)', [$u, $r]); $this->stat('race_access'); }
        }
    }

    private function freeSlug(string $slug): string
    {
        $s = $slug; $i = 2;
        while (Db::val('SELECT 1 FROM races WHERE slug = ?', [$s])) $s = $slug . '-' . $i++;
        return $s;
    }

    private function entries(): void
    {
        $discs = [];
        foreach ($this->rows('SELECT entry_id, disc FROM entry_discs') as $d) $discs[$d['entry_id']][] = $d['disc'];
        $events = [];
        foreach (Db::all('SELECT id, race_id, code FROM race_events') as $e) $events[$e['race_id']][$e['code']] = $e['id'];
        foreach ($this->rows('SELECT * FROM entries ORDER BY race_id, seq, id') as $e) {
            $rid = $this->map['race'][$e['race_id']] ?? null;
            $pid = $this->map['person'][$e['person_id']] ?? null;
            if (!$rid || !$pid) { $this->stat('entries_skipped'); continue; }
            $code = $e['category'] === 'ParaSup' || $e['category'] === 'Sport' || $e['category'] === 'Děti' ? $e['category'] : 'Open';
            $cat = Races::category($rid, $code, $e['gender']) ?? Races::category($rid, $code, 'M');
            $status = $e['removed'] !== '' ? 'cancelled' : ($e['status'] === 'CHECK' ? 'check' : 'ok');
            $id = $this->id((int)$e['registered_at']);
            Db::insert('entries', [
                'id' => $id, 'race_id' => $rid, 'person_id' => $pid, 'category_id' => $cat['id'] ?? null, 'group_id' => $cat['group_id'] ?? null,
                'bib' => $e['start_no'] !== null ? (int)$e['start_no'] : null, 'status' => $status,
                'fee' => 0, 'paid' => (int)$e['paid'], 'vs' => ($e['paid_vs'] ?: $e['vs']) ?: null, 'source' => $e['source'] === 'manual' ? 'admin' : $e['source'],
                'note' => ($e['note'] ?? '') !== '' ? $e['note'] : null, 'consent_publish' => (int)$e['consent_public'], 'consent_photo' => (int)($e['consent_photo'] ?? 0),
                'seq' => (int)$e['seq'], 'pay_method' => $e['pay_method'], 'paid_at' => $e['paid_at'], 'paid_how' => (int)$e['paid'] ? (['prevod' => 'transfer', 'hotove' => 'cash', 'karta' => 'card'][$e['paid_how'] ?? ''] ?? ($e['pay_method'] === 'online' ? 'transfer' : 'cash')) : '', 'discount' => $e['discount'], 'currency' => $e['currency'] ?: 'CZK',
                'team_name' => $e['cteam'] ?? '', 'via' => $e['via'] ?? '', 'seed' => isset($e['ranking']) && $e['ranking'] !== null && (int)$e['ranking'] > 0 ? (int)$e['ranking'] : null,
                'seed_src' => in_array($e['ranking_src'] ?? '', ['manual', 'cleared', 'rank'], true) ? $e['ranking_src'] : '',
                'perm_off' => (int)($e['perm_off'] ?? 0),
                'created_at' => (int)$e['registered_at'], 'updated_at' => (int)$e['updated_at'],
            ]);
            $this->map['entry'][$e['id']] = $id;
            $this->stat('entries');
            foreach ($discs[$e['id']] ?? [] as $d) {
                if (!isset($events[$rid][$d])) { Races::setup($rid, [...array_keys($events[$rid] ?? []), $d]); $events[$rid][$d] = Db::val('SELECT id FROM race_events WHERE race_id = ? AND code = ?', [$rid, $d]); }
                if ($events[$rid][$d]) Db::exec('INSERT OR IGNORE INTO entry_events (entry_id, event_id) VALUES (?, ?)', [$id, $events[$rid][$d]]);
            }
            // kontakty a para třída z přihlášky doplní osobu, když je osoba nemá
            $fill = [];
            if (($e['email'] ?? '') !== '' && !Db::val('SELECT email FROM persons WHERE id = ?', [$pid])) $fill['email'] = mb_strtolower($e['email']);
            if (($e['phone'] ?? '') !== '' && !Db::val('SELECT phone FROM persons WHERE id = ?', [$pid])) $fill['phone'] = $e['phone'];
            if (($e['para_class'] ?? '') !== '' && !Db::val('SELECT para_class FROM persons WHERE id = ?', [$pid])) $fill['para_class'] = $e['para_class'];
            if ($fill) { Db::update('persons', $fill, 'id = ?', [$pid]); $this->stat('person_contacts_from_entry'); }
        }
    }

    private function teams(): void
    {
        if (!$this->has('relay_teams')) return;
        foreach ($this->rows('SELECT id, settings FROM races WHERE external = 0') as $race) {
            $rid = $this->map['race'][$race['id']] ?? null;
            $rc = (json_decode((string)$race['settings'], true) ?: [])['relay'] ?? null;
            if (!$rid || !is_array($rc) || empty($rc['on'])) continue;
            $ev = Db::val("SELECT id FROM race_events WHERE race_id = ? AND code = 'R'", [$rid]);
            if (!$ev) { Races::setup($rid, [...array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$rid]), 'code'), 'R']); $ev = Db::val("SELECT id FROM race_events WHERE race_id = ? AND code = 'R'", [$rid]); }
            $f = [];
            foreach (['size', 'max_m', 'max_f', 'fee', 'info'] as $k) if (isset($rc[$k])) $f[$k] = $k === 'info' ? (string)$rc[$k] : (int)$rc[$k];
            Db::update('race_events', ['format' => json_encode($f, JSON_UNESCAPED_UNICODE)], 'id = ?', [$ev]);
        }
        foreach ($this->rows('SELECT * FROM relay_teams ORDER BY id') as $t) {
            $rid = $this->map['race'][$t['race_id']] ?? null;
            if (!$rid) continue;
            $ev = Db::val("SELECT id FROM race_events WHERE race_id = ? AND code = 'R'", [$rid]);
            if (!$ev) { Races::setup($rid, [...array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$rid]), 'code'), 'R']); $ev = Db::val("SELECT id FROM race_events WHERE race_id = ? AND code = 'R'", [$rid]); }
            $id = $this->id((int)$t['created_at']);
            Db::insert('teams', ['id' => $id, 'race_id' => $rid, 'event_id' => $ev, 'name' => $t['name'] ?: '—', 'bib' => null, 'category_id' => null, 'group_id' => null,
                'paid' => (int)($t['paid'] ?? 0), 'created_at' => (int)$t['created_at']]);
            // měření týmu → události (jako long distance: start vlny 1, cíl, penalizace, stav)
            $cur = (int)Db::val('SELECT COALESCE(MAX(cursor), 0) FROM events WHERE race_id = ?', [$rid]);
            $ev1 = function (string $type, int $at, ?string $ent, array $data) use (&$cur, $rid, $ev) {
                Db::insert('events', ['id' => Ulid::new(max(0, $at)), 'race_id' => $rid, 'event_id' => $ev, 'device_id' => null, 'seq' => 0, 'at_ms' => $at, 'at_raw_ms' => $at,
                    'server_at' => intdiv(max(0, $at), 1000), 'cursor' => ++$cur, 'actor' => 'import', 'type' => $type, 'start_id' => null, 'entrant_id' => $ent,
                    'data' => json_encode($data ?: new \stdClass(), JSON_UNESCAPED_UNICODE)]);
                $this->stat('relay_events');
            };
            if (($t['start'] ?? null) !== null && !Db::val("SELECT 1 FROM events WHERE event_id = ? AND type = 'start'", [$ev])) $ev1('start', (int)round($t['start'] * 1000), null, ['wave' => 1]);
            $last = (int)round((float)($t['fin'] ?? $t['start'] ?? 0) * 1000) + 1000;
            if (($t['fin'] ?? null) !== null) $ev1('finish', (int)round($t['fin'] * 1000), $id, []);
            if ((float)($t['pen'] ?? 0) > 0) $ev1('penalty', $last, $id, ['sec' => (int)round((float)$t['pen']), 'add' => false, 'reason' => (string)($t['reason'] ?? '')]);
            if (($t['status'] ?? '') !== '' && !(int)($t['st_auto'] ?? 0)) $ev1('status', $last, $id, ['status' => $t['status']]);
            foreach (json_decode((string)$t['members'], true) ?: [] as $i => $old) {
                $eid = $this->map['entry'][$old] ?? null;
                if ($eid) Db::exec('INSERT OR IGNORE INTO team_members (team_id, entry_id, leg) VALUES (?, ?, ?)', [$id, $eid, $i + 1]);
            }
            $this->map['team'][$t['id']] = $id;
            $this->stat('teams');
        }
    }

    /** Long distance z 0.21: vlny podle kategorií, starty, dojezdy, stavy, penalizace, časy bez čísla a ukončení → události. */
    private function ld(): void
    {
        if (!$this->has('ld_starts') || !$this->has('ld_rows')) return;
        $closed = [];
        if ($this->has('race_rev')) foreach ($this->rows('SELECT race_id, ld_closed FROM race_rev') as $r) $closed[$r['race_id']] = (int)$r['ld_closed'];
        $cursor = [];
        $add = function (string $rid, string $evId, string $type, int $atMs, ?string $entrant, array $data) use (&$cursor) {
            $cursor[$rid] = ($cursor[$rid] ?? (int)Db::val('SELECT COALESCE(MAX(cursor), 0) FROM events WHERE race_id = ?', [$rid])) + 1;
            Db::insert('events', ['id' => Ulid::new(max(0, $atMs)), 'race_id' => $rid, 'event_id' => $evId, 'device_id' => null, 'seq' => 0, 'at_ms' => $atMs, 'at_raw_ms' => $atMs,
                'server_at' => intdiv(max(0, $atMs), 1000), 'cursor' => $cursor[$rid], 'actor' => 'import', 'type' => $type, 'start_id' => null, 'entrant_id' => $entrant,
                'data' => json_encode($data ?: new \stdClass(), JSON_UNESCAPED_UNICODE)]);
            $this->stat('ld_events');
        };
        foreach ($this->rows('SELECT id, settings FROM races WHERE external = 0') as $race) {
            $rid = $this->map['race'][$race['id']] ?? null;
            if (!$rid) continue;
            $starts = $this->rows('SELECT wave, started_at FROM ld_starts WHERE race_id = ' . (int)$race['id'] . ' ORDER BY started_at');
            $rows = $this->rows('SELECT * FROM ld_rows WHERE race_id = ' . (int)$race['id']);
            $free = $this->has('ld_free') ? $this->rows("SELECT * FROM ld_free WHERE kind = '' AND race_id = " . (int)$race['id'] . ' ORDER BY at') : [];
            $s = json_decode((string)$race['settings'], true) ?: [];
            $evs = array_column(Db::all("SELECT id, code, format FROM race_events WHERE race_id = ? AND kind = 'wave'", [$rid]), null, 'code');
            // vlny: 'L|Open – Muži' => 2 → format.waves[category_id]
            $cats = array_column(Db::all('SELECT id, name FROM categories WHERE race_id = ?', [$rid]), 'id', 'name');
            foreach ($evs as $code => $ev) {
                $w = [];
                foreach ((array)($s['waves'] ?? []) as $k => $n) { [$d, $g] = array_pad(explode('|', (string)$k, 2), 2, ''); if ($d === $code && isset($cats[$g]) && (int)$n > 1) $w[$cats[$g]] = (int)$n; }
                if ($w) { $f = json_decode((string)$ev['format'], true) ?: []; $f['waves'] = $w; Db::update('race_events', ['format' => json_encode($f, JSON_UNESCAPED_UNICODE)], 'id = ?', [$ev['id']]); }
            }
            if (!$starts && !$rows && !$free) continue;
            $main = $evs['L'] ?? reset($evs);
            if (!$main) continue;
            foreach ($starts as $st) foreach ($evs as $ev) $add($rid, $ev['id'], 'start', (int)round($st['started_at'] * 1000), null, ['wave' => (int)$st['wave']]);
            usort($rows, fn($a, $b) => ($a['finish_at'] ?? INF) <=> ($b['finish_at'] ?? INF));
            foreach ($rows as $r) {
                $ent = $this->map['entry'][$r['entry_id']] ?? null; $ev = $evs[$r['disc']] ?? null;
                if (!$ent || !$ev) continue;
                if ($r['finish_at'] !== null) $add($rid, $ev['id'], 'finish', (int)round($r['finish_at'] * 1000), $ent, []);
            }
            foreach ($free as $f) $add($rid, $main['id'], 'finish', (int)round($f['at'] * 1000), null, $f['hint_no'] !== null ? ['hint' => (int)$f['hint_no']] : []);
            $last = (int)round(max(array_merge([0], array_map(fn($r) => (float)($r['finish_at'] ?? 0), $rows), array_map(fn($x) => (float)$x['started_at'], $starts))) * 1000) + 1000;
            foreach ($rows as $r) {
                $ent = $this->map['entry'][$r['entry_id']] ?? null; $ev = $evs[$r['disc']] ?? null;
                if (!$ent || !$ev) continue;
                if ($r['status'] !== '' && !((int)$r['st_auto'] && !empty($closed[$race['id']]))) $add($rid, $ev['id'], 'status', $last, $ent, ['status' => $r['status']]);
                if ((int)$r['pen_s'] > 0) $add($rid, $ev['id'], 'penalty', $last, $ent, ['sec' => (int)$r['pen_s'], 'add' => false, 'reason' => $r['pen_reason']]);
            }
            if (!empty($closed[$race['id']])) foreach ($evs as $ev) $add($rid, $ev['id'], 'close', $last + 1000, null, []);
        }
    }

    /**
     * Rozjížďky z 0.21: formát disciplíny a skupin (fmt, fmt_grp), uložené plány nového systému, složení rozjížděk (heat_rows → starts),
     * starty rozjížděk a výsledky (→ události hstart a result). Lucky losers se ve v2 dopočítají sami, proto se jejich řádky nepřevádějí.
     */
    private function heats(): void
    {
        if (!$this->has('heat_rows')) return;
        $hasStarts = $this->has('heat_starts');
        foreach ($this->rows('SELECT id, settings FROM races WHERE external = 0') as $race) {
            $rid = $this->map['race'][$race['id']] ?? null;
            if (!$rid) continue;
            $s = json_decode((string)$race['settings'], true) ?: [];
            $evs = array_column(Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind = 'heats'", [$rid]), null, 'code');
            $keyOf = array_column(Db::all('SELECT id, name FROM categories WHERE race_id = ?', [$rid]), 'id', 'name');
            $paraRace = Heats::paraRace($s);
            // ParaSup společně (mimo para závod i společné časované jízdy para závodu, 0.21.9 HEAT_GRP); para závod nasazený dřív po kategoriích si je nechá
            $keyOf['ParaSup'] = 'para';
            if (!$paraRace) { $keyOf['ParaSup – Muži'] = 'para'; $keyOf['ParaSup – Ženy'] = 'para'; }
            // harmonogram (0.20+): názvy skupin → klíče v2 (kategorie, 'para'), ruční pořadí 'disc|skupina|kolo|rozjížďka'
            $sch = [];
            foreach (['S', 'T'] as $b) {
                $c = (array)(((array)($s['schedule'] ?? []))[$b] ?? []);
                $fm = (array)(($s['fmt'] ?? [])[$b] ?? []);
                if (!$c && !isset($fm['rest']) && !isset($fm['end'])) continue;
                $o = array_intersect_key($c, array_flip(['start', 'step', 'change', 'pause_from', 'pause_to', 'delay', 'mode', 'roundStart']));
                if (!empty($fm['rest'])) $o['rest'] = (int)$fm['rest'];
                if (!empty($fm['end'])) $o['end'] = (string)$fm['end'];
                $o['order'] = array_values(array_unique(array_filter(array_map(fn($g) => $keyOf[$g] ?? null, (array)($c['order'] ?? [])))));
                $o['laps'] = [];
                foreach ((array)($c['laps'] ?? []) as $g => $row) if ($g === '*' || isset($keyOf[$g])) $o['laps'][$g === '*' ? '*' : $keyOf[$g]] = $row;
                $o['manual'] = [];
                foreach ((array)($c['manual'] ?? []) as $u) { $p2 = explode('|', (string)$u); if (count($p2) === 4 && isset($keyOf[$p2[1]])) $o['manual'][] = $p2[0] . '|' . $keyOf[$p2[1]] . '|' . $p2[2] . '|' . $p2[3]; }
                $sch[$b] = $o;
            }
            if ($sch) {
                $st2 = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$rid]), true) ?: [];
                $st2['schedule'] = $sch;
                Db::update('races', ['settings' => json_encode($st2, JSON_UNESCAPED_UNICODE)], 'id = ?', [$rid]);
            }
            foreach ($evs as $code => $ev) {
                $base = ['PS' => 'S', 'PT' => 'T'][$code] ?? $code;
                $fm = (array)(($s['fmt'] ?? [])[$base] ?? []);
                $f = json_decode((string)$ev['format'], true) ?: [];
                foreach (['format', 'size', 'fsize', 'finals', 'll', 'rounds', 'style', 'qrounds', 'max_finals', 'hmin', 'tol', 'min_races'] as $k) if (isset($fm[$k])) $f[$k] = $fm[$k];
                if (isset($fm['timed'])) $f['timed'] = (int)$fm['timed'] === 1;
                $runs = $s['para']['runs_' . $code] ?? $s['para']['runs'] ?? null;
                if ($runs) $f['para_runs'] = (int)$runs;
                $groups = [];
                foreach ((array)(($s['fmt_grp'] ?? [])[$base] ?? []) as $g => $o) if (isset($keyOf[$g]))
                    foreach (['format', 'size', 'fsize', 'finals', 'll', 'pick', 'style', 'qrounds', 'max_finals', 'rounds'] as $k) if (array_key_exists($k, (array)$o)) $groups[$keyOf[$g]][$k] = $o[$k];
                foreach ((array)(($s['plans'] ?? [])[$code] ?? []) as $g => $plan) if (isset($keyOf[$g]) && is_array($plan) && $plan) $groups[$keyOf[$g]]['plan'] = $plan;
                if ($groups) $f['groups'] = $groups;
                Db::update('race_events', ['format' => json_encode($f, JSON_UNESCAPED_UNICODE)], 'id = ?', [$ev['id']]);
                $heat = [];
                foreach ($this->rows('SELECT * FROM heat_rows WHERE race_id = ' . (int)$race['id'] . " AND disc = " . $this->src->quote($code) . " AND adv <> 'LL' ORDER BY round, heat, pos") as $r) {
                    $g = $keyOf[$r['grp']] ?? null; $ent = $this->map['entry'][$r['entry_id']] ?? null;
                    if (!$g || !$ent) { $this->stat('heat_rows_skipped'); continue; }
                    $heat[$r['grp'] . '|' . $r['round'] . '|' . $r['heat']][] = $r + ['g' => $g, 'ent' => $ent];
                }
                $sts = [];
                if ($hasStarts) foreach ($this->rows('SELECT * FROM heat_starts WHERE race_id = ' . (int)$race['id'] . ' AND disc = ' . $this->src->quote($code)) as $x) $sts[$x['grp'] . '|' . $x['round'] . '|' . $x['heat']] = (float)$x['started_at'];
                $cursor = (int)Db::val('SELECT COALESCE(MAX(cursor), 0) FROM events WHERE race_id = ?', [$rid]);
                $add = function (string $type, int $atMs, string $sid, array $data) use (&$cursor, $rid, $ev) {
                    Db::insert('events', ['id' => Ulid::new(max(0, $atMs)), 'race_id' => $rid, 'event_id' => $ev['id'], 'device_id' => null, 'seq' => 0, 'at_ms' => $atMs, 'at_raw_ms' => $atMs,
                        'server_at' => intdiv(max(0, $atMs), 1000), 'cursor' => ++$cursor, 'actor' => 'import', 'type' => $type, 'start_id' => $sid, 'entrant_id' => null,
                        'data' => json_encode($data ?: new \stdClass(), JSON_UNESCAPED_UNICODE)]);
                    $this->stat('heat_events');
                };
                foreach ($heat as $k => $rows) {
                    $sid = Ulid::new();
                    Db::insert('starts', ['id' => $sid, 'race_id' => $rid, 'event_id' => $ev['id'], 'grp' => $rows[0]['g'], 'type' => $rows[0]['type'],
                        'round' => (int)$rows[0]['round'], 'heat' => (int)$rows[0]['heat'], 'created_at' => time()]);
                    foreach ($rows as $i => $r) Db::exec('INSERT OR IGNORE INTO start_slots (start_id, entrant_id, pos) VALUES (?, ?, ?)', [$sid, $r['ent'], (int)$r['pos'] ?: $i + 1]);
                    $this->stat('heats');
                    $at = isset($sts[$k]) ? (int)round($sts[$k] * 1000) : 0;
                    if (isset($sts[$k])) $add('hstart', $at, $sid, []);
                    $res = array_values(array_filter($rows, fn($r) => $r['place'] !== null || $r['status'] !== '' || $r['time_s'] !== null));
                    if ($res) $add('result', $at ?: (int)(time() * 1000), $sid, ['rows' => array_map(fn($r) => ['id' => $r['ent'], 'place' => $r['place'] !== null ? (int)$r['place'] : null,
                        'time' => $r['time_s'] !== null ? (int)round($r['time_s'] * 1000) : null, 'status' => (string)$r['status']], $res)]);
                }
            }
        }
    }

    private function consents(): void
    {
        if (!$this->has('consents')) return;
        foreach ($this->rows('SELECT * FROM consents ORDER BY id') as $c) {
            $pid = $this->map['person'][$c['person_id']] ?? null;
            if (!$pid || !in_array($c['kind'], ['gdpr', 'public', 'photo'], true)) continue;
            Db::insert('consents', ['id' => $this->id((int)$c['created_at']), 'person_id' => $pid, 'kind' => $c['kind'], 'value' => (int)$c['value'],
                'source' => $c['source'], 'race_id' => $c['race_id'] ? ($this->map['race'][$c['race_id']] ?? null) : null,
                'entry_id' => $c['entry_id'] ? ($this->map['entry'][$c['entry_id']] ?? null) : null,
                'actor' => $c['actor'], 'policy' => $c['policy'], 'created_at' => (int)$c['created_at']]);
            $this->stat('consents');
        }
    }

    /**
     * Federace (2.6.0): bodovací systémy, seriály se zařazením závodů, nastavení a zařazení závodů do rankingu, počáteční ranking osob,
     * výsledky závodů mimo aplikaci s evidencí importů, ruční spojení osob, žádosti závodníků (jen údaje, soubory zůstávají v 0.21).
     */
    private function fed(): void
    {
        $now = $this->now;
        $fed = Config::get('fed', []);
        foreach (['rank_weeks' => 'int', 'rank_best' => 'int', 'rank_fq' => 'json', 'nat_default' => 'str'] as $k => $t) {
            $v = $this->setting($k);
            if ($v === null || $v === '') continue;
            $key = $k === 'nat_default' ? 'nat' : $k;
            $fed[$key] = $t === 'int' ? (int)$v : ($t === 'json' ? (json_decode($v, true) ?: []) : strtoupper($v));
        }
        if ($fed) Config::set('fed', $fed);
        // počáteční ranking osob
        if ($this->hasCol('persons', 'rank_open')) foreach ($this->rows('SELECT id, rank_open, rank_kids FROM persons WHERE rank_open IS NOT NULL OR rank_kids IS NOT NULL') as $p) {
            $pid = $this->map['person'][$p['id']] ?? null;
            if (!$pid) continue;
            Db::exec('UPDATE persons SET rank_open = COALESCE(rank_open, ?), rank_kids = COALESCE(rank_kids, ?) WHERE id = ?',
                [$p['rank_open'] !== null ? (int)$p['rank_open'] : null, $p['rank_kids'] !== null ? (int)$p['rank_kids'] : null, $pid]);
            $this->stat('persons_rank');
        }
        if (!$this->has('series')) return;
        // bodovací systémy
        if ($this->has('point_systems')) foreach ($this->rows('SELECT * FROM point_systems ORDER BY id') as $ps) {
            $id = $this->id((int)$ps['created_at']);
            Db::insert('point_systems', ['id' => $id, 'name' => $ps['name'], 'descr' => (string)$ps['descr'], 'kind' => $ps['kind'] === 'table' ? 'table' : 'ratio',
                'data' => $ps['data'] ?: '{}', 'is_default' => (int)$ps['is_default'], 'created_by' => (string)$ps['created_by'],
                'created_at' => (int)$ps['created_at'], 'updated_at' => (int)$ps['updated_at']]);
            $this->map['point_system'][$ps['id']] = $id;
            $this->stat('point_systems');
        }
        // seriály
        foreach ($this->rows('SELECT * FROM series ORDER BY id') as $sr) {
            $id = $this->id((int)$sr['created_at']);
            $slug = $sr['slug']; $i = 2;
            while (Db::val('SELECT 1 FROM series WHERE slug = ?', [$slug])) $slug = $sr['slug'] . '-' . $i++;
            Db::insert('series', ['id' => $id, 'slug' => $slug, 'name' => $sr['name'], 'year' => (int)$sr['year'],
                'status' => in_array($sr['status'], ['active', 'archive', 'hidden'], true) ? $sr['status'] : 'active', 'rules' => $sr['rules'] ?: '{}',
                'short' => (string)($sr['short'] ?? ''), 'main' => (int)($sr['main'] ?? 0),
                'point_system_id' => isset($sr['point_system']) && $sr['point_system'] !== null ? ($this->map['point_system'][$sr['point_system']] ?? null) : null,
                'created_at' => (int)$sr['created_at'], 'updated_at' => (int)$sr['updated_at']]);
            $this->map['series'][$sr['id']] = $id;
            $this->stat('series');
        }
        foreach ($this->rows('SELECT * FROM series_races ORDER BY series_id, race_id') as $x) {
            $sid = $this->map['series'][$x['series_id']] ?? null; $rid = $this->map['race'][$x['race_id']] ?? null;
            if (!$sid || !$rid) continue;
            Db::insert('series_races', ['series_id' => $sid, 'race_id' => $rid, 'open' => (int)$x['cup_open'], 'sport' => (int)$x['cup_sport'], 'final' => (int)($x['final'] ?? 0),
                'value_mode' => ($x['value_mode'] ?? '') === 'field' ? 'field' : 'fixed', 'created_at' => (int)$x['created_at']]);
            $this->stat('series_races');
        }
        // ranking a skryté závody
        if ($this->hasCol('races', 'rank_on')) foreach ($this->rows('SELECT * FROM races') as $r) {
            $rid = $this->map['race'][$r['id']] ?? null;
            if (!$rid) continue;
            Db::update('races', ['rank_on' => (int)($r['rank_on'] ?? 0), 'rank_open' => (int)($r['rank_open'] ?? 0), 'rank_sport' => (int)($r['rank_sport'] ?? 0),
                'rank_series' => !empty($r['rank_series']) ? ($this->map['series'][$r['rank_series']] ?? null) : null,
                'rank_mode' => ($r['rank_mode'] ?? '') === 'field' ? 'field' : 'fixed', 'hidden' => $r['status'] === 'hidden' ? 1 : 0], 'id = ?', [$rid]);
        }
        // výsledky závodů mimo aplikaci
        if ($this->has('ext_results')) {
            $seq = 0;
            foreach ($this->rows('SELECT * FROM ext_results ORDER BY id') as $x) {
                $rid = $this->map['race'][$x['race_id']] ?? null;
                if (!$rid) continue;
                $pid = $x['person_id'] !== null ? ($this->map['person'][$x['person_id']] ?? null) : null;
                Db::insert('ext_results', ['id' => Ulid::new(), 'race_id' => $rid, 'disc' => $x['disc'], 'cat' => $x['cat'], 'gender' => $x['gender'],
                    'place' => $x['place'] !== null ? (int)$x['place'] : null, 'status' => (string)$x['status'], 'first_name' => $x['first_name'], 'last_name' => $x['last_name'],
                    'birth_year' => $x['birth_year'] !== null ? (int)$x['birth_year'] : null, 'club' => (string)$x['club'], 'member_no' => (string)$x['member_no'],
                    'nat' => (string)$x['nat'], 'time' => (string)$x['time'], 'person_id' => $pid, 'pub' => (int)($x['pub'] ?? 1), 'seq' => ++$seq]);
                $this->stat('ext_results');
            }
        }
        if ($this->has('imports')) foreach ($this->rows('SELECT * FROM imports ORDER BY id') as $l) {
            $rid = $this->map['race'][$l['race_id']] ?? null;
            if (!$rid) continue;
            Db::insert('ext_imports', ['id' => $this->id((int)$l['created_at']), 'race_id' => $rid, 'created_at' => (int)$l['created_at'], 'actor' => (string)$l['actor'],
                'action' => (string)$l['action'], 'file' => (string)$l['file'], 'discs' => (string)$l['discs'], 'rows_n' => (int)$l['rows_n'], 'skipped' => (int)$l['skipped']]);
        }
        // ruční spojení osob (klíče 0.21 → osoby přes person_keys)
        if ($this->has('series_links')) {
            $keys = [];
            if ($this->has('person_keys')) foreach ($this->rows('SELECT pkey, person_id FROM person_keys') as $k) $keys[$k['pkey']] = $this->map['person'][$k['person_id']] ?? null;
            foreach ($this->rows('SELECT * FROM series_links ORDER BY id') as $l) {
                $a = $keys[$l['link_to']] ?? null; $b = $keys[$l['person']] ?? null;
                if (!$a || !$b || $a === $b) continue;
                Db::exec('INSERT OR IGNORE INTO fed_links (person_id, link_to, created_by, created_at) VALUES (?, ?, ?, ?)', [$b, $a, (string)$l['created_by'], (int)$l['created_at']]);
                $this->stat('fed_links');
            }
        }
        // žádosti závodníků (údaje; výsledková listina zůstává v datech 0.21)
        if ($this->has('rank_requests')) foreach ($this->rows('SELECT * FROM rank_requests ORDER BY id') as $q) {
            $data = array_intersect_key($q, array_flip(['race_name', 'date_from', 'place', 'disc', 'category', 'gender', 'place_no', 'starters', 'result_url', 'file_name', 'note',
                'value_open', 'value_sport', 'answer', 'resolved_by']));
            Db::insert('rank_requests', ['id' => $this->id((int)$q['created_at']), 'person_id' => $this->map['person'][$q['person_id']] ?? null, 'status' => (string)$q['status'],
                'race_id' => $q['race_id'] ? ($this->map['race'][$q['race_id']] ?? null) : null, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'created_at' => (int)$q['created_at'], 'resolved_at' => $q['resolved_at'] ? (int)$q['resolved_at'] : null]);
            $this->stat('rank_requests');
        }
    }

    /** Převod jen účtů závodníků (2.9.1) a trenérů s odkazy pro kluby (2.9.2) do už převedených dat – osoby a závody podle mapy v1_map. */
    public function runAccounts(): array
    {
        return Db::tx(function () {
            foreach (Db::all("SELECT kind, old_id, new_id FROM v1_map WHERE kind IN ('person', 'race')") as $m) $this->map[$m['kind']][$m['old_id']] = $m['new_id'];
            $this->accounts();
            $this->perms();
            $this->notDup();
            $this->saveMap();
            Audit::log('import.v1_accounts', null, $this->stats);
            return $this->stats + ['accounts' => 0];
        });
    }

    /** 2.9.91: dvojice „nejde o duplicitu“ (osoby podle mapy) a „nejde o stejný klub“ (normalizované názvy) z 0.21. */
    private function notDup(): void
    {
        if ($this->has('person_not_dup')) foreach ($this->rows('SELECT a, b, created_by, created_at FROM person_not_dup') as $r) {
            $a = $this->map['person'][$r['a']] ?? null; $b = $this->map['person'][$r['b']] ?? null;
            if (!$a || !$b || $a === $b) continue;
            [$x, $y] = Dupes::pair($a, $b);
            Db::exec('INSERT OR IGNORE INTO person_not_dup (a, b, created_by, created_at) VALUES (?, ?, ?, ?)', [$x, $y, 'v1 ' . (string)$r['created_by'], (int)$r['created_at']]);
            $this->stat('not_dup');
        }
        if ($this->has('club_not_same')) foreach ($this->rows('SELECT a, b, created_by, created_at FROM club_not_same') as $r) {
            [$x, $y] = Dupes::pair(Clubs::norm((string)$r['a']), Clubs::norm((string)$r['b']));
            if ($x === '' || $x === $y) continue;
            Db::exec('INSERT OR IGNORE INTO club_not_same (a, b, created_by, created_at) VALUES (?, ?, ?, ?)', [$x, $y, 'v1 ' . (string)$r['created_by'], (int)$r['created_at']]);
            $this->stat('club_not_same');
        }
    }

    /** 2.9.65: stálá startovní čísla osob a volba „jiné číslo pro tento závod“ do už převedených dat (doplní jen prázdné). */
    private function perms(): void
    {
        if ($this->hasCol('persons', 'perm_kids')) foreach ($this->rows('SELECT id, perm_kids, perm_open, perm_sport FROM persons WHERE perm_kids IS NOT NULL OR perm_open IS NOT NULL OR perm_sport IS NOT NULL') as $p) {
            $pid = $this->map['person'][$p['id']] ?? null;
            if (!$pid) continue;
            $v = fn($x) => $x === null || $x === '' ? null : (int)$x;
            Db::exec('UPDATE persons SET perm_kids = COALESCE(perm_kids, ?), perm_open = COALESCE(perm_open, ?), perm_sport = COALESCE(perm_sport, ?) WHERE id = ?',
                [$v($p['perm_kids']), $v($p['perm_open']), $v($p['perm_sport']), $pid]);
            $this->stat('persons_perm');
        }
        if ($this->hasCol('entries', 'perm_off')) foreach ($this->rows('SELECT e.race_id, e.seq FROM entries e WHERE e.perm_off = 1') as $e) {
            $rid = $this->map['race'][$e['race_id']] ?? null;
            if ($rid) Db::exec('UPDATE entries SET perm_off = 1 WHERE race_id = ? AND seq = ?', [$rid, (int)$e['seq']]);
        }
        foreach ($this->rows('SELECT id, settings FROM races') as $r) {
            $rid = $this->map['race'][$r['id']] ?? null;
            $s1 = json_decode((string)$r['settings'], true) ?: [];
            if (!$rid || ($s1['perm_mode'] ?? 'reserve') !== 'off') continue;
            $s2 = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$rid]), true) ?: [];
            if (isset($s2['bibs'])) continue;
            $s2['bibs'] = ['mode' => 'own', 'ranges' => new \stdClass()];
            Db::update('races', ['settings' => json_encode($s2, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)], 'id = ?', [$rid]);
        }
    }

    /**
     * Účty závodníků z 0.21 (2.9.1): e-mail, hash hesla (bcrypt – přihlášení funguje beze změny), ověření, jazyk a napojení na osobu.
     * Relace ani jednorázové odkazy se nepřevádějí (závodník se přihlásí znovu). Otevřené žádosti o opravu údajů a o propojení se převedou.
     */
    private function accounts(): void
    {
        if (!$this->has('racer_accounts')) return;
        $links = [];
        if ($this->has('person_accounts')) foreach ($this->rows("SELECT user_id, person_id FROM person_accounts WHERE relation = 'self' ORDER BY id") as $l) $links[$l['user_id']] ??= $l['person_id'];
        foreach ($this->rows('SELECT * FROM racer_accounts ORDER BY id') as $a) {
            $email = mb_strtolower(trim((string)$a['email']));
            if ($email === '' || !(int)$a['active']) continue;
            $have = Db::val('SELECT id FROM racer_accounts WHERE email = ?', [$email]);
            if ($have) { $this->map['racer'][$a['id']] = $have; $this->stat('accounts_existing'); continue; }
            $pid = isset($links[$a['id']]) ? ($this->map['person'][$links[$a['id']]] ?? null) : null;
            if ($pid && Db::val('SELECT 1 FROM racer_accounts WHERE person_id = ?', [$pid])) $pid = null;
            $hash = (string)($a['password_hash'] ?? '');
            $id = $this->id((int)$a['created_at']);
            Db::insert('racer_accounts', ['id' => $id, 'email' => $email,
                'pw_hash' => str_starts_with($hash, '$2y$') || str_starts_with($hash, '$argon') ? $hash : null,
                'active' => 1, 'verified_at' => $a['verified_at'] !== null ? (int)$a['verified_at'] : null, 'pending_email' => '',
                'lang' => ($a['lang'] ?? 'cs') === 'en' ? 'en' : 'cs', 'person_id' => $pid, 'last_login' => isset($a['last_login_at']) && $a['last_login_at'] ? (int)$a['last_login_at'] : null,
                'created_at' => (int)$a['created_at'], 'updated_at' => (int)($a['updated_at'] ?? $a['created_at'])]);
            $this->map['racer'][$a['id']] = $id;
            $this->stat('accounts');
            if ($pid) $this->stat('accounts_linked');
        }
        $this->coaches();
        if (!$this->has('person_changes')) return;
        foreach ($this->rows("SELECT * FROM person_changes WHERE status = 'open' ORDER BY id") as $c) {
            $pid = $this->map['person'][$c['person_id']] ?? null;
            if (!$pid || !in_array($c['field'], ['first_name', 'last_name', 'birth_year', 'gender', 'claim'], true)) continue;
            $acc = $c['user_id'] !== null ? ($this->map['racer'][$c['user_id']] ?? null) : null;
            if ($c['field'] === 'claim' && !$acc) continue;
            if (Db::val("SELECT 1 FROM person_changes WHERE person_id = ? AND field = ? AND status = 'open' AND new_value = ?", [$pid, $c['field'], (string)$c['new_value']])) continue;
            Db::insert('person_changes', ['id' => $this->id((int)$c['created_at']), 'person_id' => $pid, 'account_id' => $acc, 'field' => $c['field'],
                'old_value' => (string)$c['old_value'], 'new_value' => (string)$c['new_value'], 'status' => 'open', 'note' => (string)($c['note'] ?? ''), 'created_at' => (int)$c['created_at']]);
            $this->stat('person_changes');
        }
    }

    /** Trenéři (role správce klubu u účtu) a odkazy pro kluby z 0.21 (2.9.2) – odkazy fungují dál (stejný otisk tokenu i adresa klub.php?k=…). */
    private function coaches(): void
    {
        if ($this->has('club_coaches')) foreach ($this->rows('SELECT * FROM club_coaches ORDER BY id') as $c) {
            $acc = $this->map['racer'][$c['account_id']] ?? null;
            $cid = Clubs::find((string)$c['club']);
            if (!$acc || !$cid || !in_array($c['status'], ['open', 'active', 'rejected', 'revoked'], true)) { $this->stat('coaches_skipped'); continue; }
            if (Db::val('SELECT 1 FROM club_coaches WHERE account_id = ? AND club_id = ? AND status = ?', [$acc, $cid, $c['status']])) continue;
            Db::insert('club_coaches', ['id' => $this->id((int)$c['created_at']), 'account_id' => $acc, 'club_id' => $cid, 'club' => (string)Db::val('SELECT name FROM clubs WHERE id = ?', [$cid]),
                'status' => $c['status'], 'note' => (string)($c['note'] ?? ''), 'answer' => (string)($c['answer'] ?? ''), 'created_at' => (int)$c['created_at'],
                'resolved_at' => $c['resolved_at'] !== null ? (int)$c['resolved_at'] : null, 'resolved_by' => (string)($c['resolved_by'] ?? '')]);
            $this->stat('coaches');
        }
        if ($this->has('club_links')) foreach ($this->rows('SELECT * FROM club_links ORDER BY id') as $l) {
            $rid = $this->map['race'][$l['race_id']] ?? null;
            $cid = Clubs::find((string)$l['club']);
            if (!$rid || !$cid || !preg_match('/^[a-f0-9]{64}$/', (string)$l['token_hash']) || Db::val('SELECT 1 FROM club_links WHERE token_hash = ?', [$l['token_hash']])) { $this->stat('club_links_skipped'); continue; }
            Db::insert('club_links', ['id' => $this->id((int)$l['created_at']), 'race_id' => $rid, 'club_id' => $cid, 'club' => (string)Db::val('SELECT name FROM clubs WHERE id = ?', [$cid]),
                'token_hash' => $l['token_hash'], 'created_by' => (string)$l['created_by'], 'created_at' => (int)$l['created_at'], 'expires_at' => (int)$l['expires_at'],
                'revoked_at' => $l['revoked_at'] !== null ? (int)$l['revoked_at'] : null, 'used_at' => $l['used_at'] !== null ? (int)$l['used_at'] : null]);
            $this->stat('club_links');
        }
    }

    private function saveMap(): void
    {
        foreach ($this->map as $kind => $m) foreach ($m as $old => $new)
            Db::exec('INSERT OR REPLACE INTO v1_map (kind, old_id, new_id) VALUES (?, ?, ?)', [$kind, (string)$old, $new]);
    }
}
