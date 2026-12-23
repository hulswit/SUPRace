<?php
declare(strict_types=1);

namespace Sup\Ops;

use Sup\Api\ApiError;
use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Ulid;
use Sup\Domain\Clubs;

/**
 * Závod bez internetu – celý závod na notebooku (jako 0.21.65, ale bez přečíslování: všechna ID jsou ULID).
 *
 * 1. Online „Převzít do notebooku“ (checkout): balíček .sup2zavod (JSON + gzip) se závodem – disciplíny, kategorie, sady, přihlášky,
 *    týmy, rozjížďky, záznam měření, PINy, evidence osob (kontakty a para třída jen u přihlášených do závodu), kluby, členství.
 *    Online se závod zamkne (races.lock_device = klíč převzetí): zápisy k závodu vrací OFFLINE, online přihláška je zavřená.
 * 2. Notebook: čistá instalace z balíčku (installLocal) – správce s heslem, config.json local = {race_id, key, src, at}.
 *    Telefony se připojí na notebook přes Wi-Fi (php -S na 0.0.0.0) – časomíra funguje stejně jako online.
 * 3. Notebook „Vrátit závod online“ → balíček return se stejným klíčem → online nahrát (import): události se sloučí (jen přidání),
 *    složení závodu (přihlášky, týmy, rozjížďky, nastavení) se nahradí stavem z notebooku, nové osoby a kluby se napojí na evidenci
 *    (shoda jména a ročníku / názvu klubu), záznam změn se připojí, zámek se zruší. Nic se nepřečíslovává.
 */
final class Offline
{
    public const FORMAT = 'sup2-race-1';
    public const FILE = 'offline-return.sup2zavod';
    private const MAX = 60 * 1024 * 1024;
    /** tabulky závodu s race_id */
    private const RACE_TABLES = ['race_events', 'categories', 'start_groups', 'entries', 'teams', 'starts', 'events', 'pins', 'devices'];
    private const CONTACT = ['email', 'phone', 'note', 'para_class'];

    public static function local(): ?array
    {
        $l = Config::file()['local'] ?? null;
        return is_array($l) && !empty($l['race_id']) ? $l : null;
    }

    private static function rows(string $sql, array $p = []): array { return Db::all($sql, $p); }

    /** Data závodu pro balíček. $kind = checkout (online → notebook) | return (notebook → online). */
    public static function build(array $race, string $kind, string $key): array
    {
        $rid = $race['id'];
        $t = ['races' => [$race]];
        foreach (self::RACE_TABLES as $tb) $t[$tb] = self::rows("SELECT * FROM $tb WHERE race_id = ?", [$rid]);
        $t['entry_events'] = self::rows('SELECT ee.* FROM entry_events ee JOIN entries e ON e.id = ee.entry_id WHERE e.race_id = ?', [$rid]);
        $t['team_members'] = self::rows('SELECT tm.* FROM team_members tm JOIN teams t ON t.id = tm.team_id WHERE t.race_id = ?', [$rid]);
        $t['start_slots'] = self::rows('SELECT s.* FROM start_slots s JOIN starts t ON t.id = s.start_id WHERE t.race_id = ?', [$rid]);
        $entered = array_flip(array_column($t['entries'], 'person_id'));
        if ($kind === 'checkout') {
            // evidence pro přihlášku na místě: všechny osoby, kontakty a para třída jen u přihlášených
            $t['persons'] = array_map(function ($p) use ($entered) {
                if (!isset($entered[$p['id']])) foreach (self::CONTACT as $k) $p[$k] = null;
                return $p;
            }, self::rows('SELECT * FROM persons'));
            $t['clubs'] = self::rows('SELECT * FROM clubs');
            $t['club_aliases'] = self::rows('SELECT * FROM club_aliases');
            $t['memberships'] = self::rows('SELECT * FROM memberships');
        } else {
            $t['persons'] = $entered ? self::rows('SELECT * FROM persons WHERE id IN (' . implode(',', array_fill(0, count($entered), '?')) . ')', array_keys($entered)) : [];
            $clubs = array_values(array_unique(array_filter(array_column($t['persons'], 'club_id'))));
            $t['clubs'] = $clubs ? self::rows('SELECT * FROM clubs WHERE id IN (' . implode(',', array_fill(0, count($clubs), '?')) . ')', $clubs) : [];
            $t['club_aliases'] = $clubs ? self::rows('SELECT * FROM club_aliases WHERE club_id IN (' . implode(',', array_fill(0, count($clubs), '?')) . ')', $clubs) : [];
            $t['audit'] = self::rows('SELECT * FROM audit WHERE race_id = ?', [$rid]);
        }
        $t['consents'] = $entered ? self::rows('SELECT * FROM consents WHERE person_id IN (' . implode(',', array_fill(0, count($entered), '?')) . ')', array_keys($entered)) : [];
        foreach ($t['persons'] as &$p) unset($p['photo']);
        unset($p);
        return ['format' => self::FORMAT, 'kind' => $kind, 'version' => APP_VERSION, 'key' => $key, 'race_id' => $rid, 'race_name' => $race['name'], 'slug' => $race['slug'],
            'created_at' => time(), 'src' => (string)(Config::file()['local']['src'] ?? self::selfUrl()), 'org' => Config::get('org'), 'tables' => $t];
    }

    private static function selfUrl(): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($host === '') return '';
        $https = ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off';
        return ($https ? 'https' : 'http') . '://' . $host . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/';
    }

    public static function encode(array $pkg): string { return gzencode(json_encode($pkg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 6); }

    public static function decode(string $bin, string $kind): array
    {
        $json = @gzdecode($bin);
        $d = $json === false ? null : json_decode($json, true);
        if (!is_array($d) || ($d['format'] ?? '') !== self::FORMAT || !is_array($d['tables'] ?? null)) throw ApiError::of('VALIDATION', 'off.bad_file');
        if (($d['kind'] ?? '') !== $kind) throw ApiError::of('VALIDATION', $kind === 'return' ? 'off.not_return' : 'off.not_checkout');
        return $d;
    }

    public static function fileName(array $pkg): string
    {
        return $pkg['slug'] . ($pkg['kind'] === 'return' ? '-vysledky-' : '-') . date('Ymd-Hi') . '.sup2zavod';
    }

    // ---------------------------------------------------------------- online: převzetí

    /** Převzetí do notebooku: zamkne závod (klíč převzetí) a vrátí balíček. Opakované stažení = stejný klíč. */
    public static function checkout(array $race): array
    {
        if (self::local()) throw ApiError::of('VALIDATION', 'off.local_no_checkout');
        $key = $race['lock_device'] ?: Ulid::new();
        if (!$race['lock_device']) {
            $who = Auth::user()['name'] ?? '';
            Db::update('races', ['lock_device' => $key, 'lock_at' => time(), 'lock_by' => $who], 'id = ?', [$race['id']]);
            Audit::log('offline.checkout', $race['id'], ['key' => $key], $race['id']);
            $race = Db::one('SELECT * FROM races WHERE id = ?', [$race['id']]);
        }
        $race['lock_device'] = null; $race['lock_at'] = null; $race['lock_by'] = null;   // na notebooku odemčený
        return self::build($race, 'checkout', $key);
    }

    /** Zrušení převzetí bez dat z notebooku (balíček z notebooku pak už nejde nahrát). */
    public static function cancel(array $race): void
    {
        if (!$race['lock_device']) throw ApiError::of('VALIDATION', 'off.not_locked');
        Db::update('races', ['lock_device' => null, 'lock_at' => null, 'lock_by' => null], 'id = ?', [$race['id']]);
        Audit::log('offline.cancel', $race['id'], [], $race['id']);
    }

    // ---------------------------------------------------------------- notebook: místní instalace a vrácení

    /**
     * Vloží řádky do tabulky (jen sloupce, které tabulka má). $mode = INSERT | INSERT OR IGNORE | UPSERT (podle id; ne REPLACE –
     * ten by řádek smazal a s ním kaskádou i navázaná data).
     */
    private static function put(string $table, array $rows, string $mode = 'UPSERT'): int
    {
        static $cols = [];
        $cols[$table] ??= array_column(Db::all("PRAGMA table_info($table)"), 'name');
        $n = 0;
        foreach ($rows as $r) {
            $r = array_intersect_key($r, array_flip($cols[$table]));
            if (!$r) continue;
            $k = array_keys($r);
            $sql = ($mode === 'UPSERT' ? 'INSERT' : $mode) . " INTO $table (" . implode(', ', $k) . ') VALUES (' . implode(', ', array_fill(0, count($k), '?')) . ')';
            if ($mode === 'UPSERT') $sql .= ' ON CONFLICT(id) DO UPDATE SET ' . implode(', ', array_map(fn($c) => "$c = excluded.$c", array_diff($k, ['id'])));
            $n += Db::exec($sql, array_values($r));
        }
        return $n;
    }

    /** Čistá instalace notebooku z balíčku převzetí. */
    public static function installLocal(string $bin, string $name, string $email, string $pw): array
    {
        if (Config::installed()) throw new ApiError('INSTALLED');
        $d = self::decode($bin, 'checkout');
        if (!is_dir(DATA_DIR) && !@mkdir(DATA_DIR, 0770, true)) throw new \RuntimeException('Nelze založit složku dat ' . DATA_DIR);
        Config::writeFile(['secret' => bin2hex(random_bytes(32)), 'installed_at' => time(), 'version' => APP_VERSION,
            'local' => ['race_id' => $d['race_id'], 'key' => $d['key'], 'src' => $d['src'], 'at' => time(), 'name' => $d['race_name']]]);
        Config::reset();
        Db::migrate();
        try { Db::tx(function () use ($d, $name, $email, $pw) {
            $t = $d['tables'];
            foreach (['clubs', 'club_aliases', 'persons', 'memberships', 'consents', 'races', 'race_events', 'categories', 'start_groups', 'entries', 'entry_events',
                'teams', 'team_members', 'starts', 'start_slots', 'events', 'pins', 'devices'] as $tb) self::put($tb, (array)($t[$tb] ?? []), 'INSERT OR IGNORE');
            Db::update('races', ['lock_device' => null, 'lock_at' => null, 'lock_by' => null], 'id = ?', [$d['race_id']]);
            $uid = Ulid::new();
            Db::insert('users', ['id' => $uid, 'email' => mb_strtolower($email), 'name' => $name, 'pw_hash' => Auth::hashPassword($pw), 'role' => 'admin', 'lang' => 'cs', 'active' => 1, 'created_at' => time()]);
            Db::insert('user_races', ['user_id' => $uid, 'race_id' => $d['race_id']]);   // na notebooku je správce i pořadatelem závodu
            if (is_array($d['org'] ?? null)) Config::set('org', $d['org']);
            Auth::login($uid);
            Audit::log('offline.install', $d['race_id'], ['key' => $d['key'], 'src' => $d['src'], 'version' => $d['version']], $d['race_id']);
        }); } catch (\Throwable $e) { @unlink(DATA_DIR . '/config.json'); Config::reset(); throw $e; }
        return ['race_id' => $d['race_id'], 'version' => $d['version']];
    }

    /** Balíček s výsledky z notebooku. */
    public static function returnPack(): array
    {
        $l = self::local() ?? throw ApiError::of('VALIDATION', 'off.not_local');
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$l['race_id']]) ?? throw new ApiError('NOT_FOUND');
        Audit::log('offline.return_pack', $race['id'], [], $race['id']);
        return self::build($race, 'return', (string)$l['key']);
    }

    // ---------------------------------------------------------------- online: nahrání výsledků z notebooku

    public static function path(string $raceId): string { return DATA_DIR . '/offline-' . preg_replace('/[^A-Z0-9]/', '', $raceId) . '.sup2zavod'; }

    public static function upload(string $raceId, int $i, int $total, string $b64): bool
    {
        $part = self::path($raceId) . '.part';
        $bin = base64_decode($b64, true);
        if ($bin === false) throw new ApiError('VALIDATION');
        if ($i === 0) @unlink($part);
        elseif (!is_file($part)) throw ApiError::of('VALIDATION', 'import.chunk');
        file_put_contents($part, $bin, FILE_APPEND);
        if (filesize($part) > self::MAX) { @unlink($part); throw ApiError::of('VALIDATION', 'off.too_big'); }
        if ($i < $total - 1) return false;
        rename($part, self::path($raceId));
        return true;
    }

    private static function loadReturn(array $race): array
    {
        $p = self::path($race['id']);
        if (!is_file($p)) throw ApiError::of('VALIDATION', 'off.no_file');
        $d = self::decode((string)file_get_contents($p), 'return');
        if ($d['race_id'] !== $race['id']) throw ApiError::of('VALIDATION', 'off.other_race');
        if (!$race['lock_device'] || $d['key'] !== $race['lock_device']) throw ApiError::of('VALIDATION', 'off.bad_key');
        return $d;
    }

    /** Náhled nahrávaného balíčku: počty a co je nového. */
    public static function preview(array $race): array
    {
        $d = self::loadReturn($race);
        $t = $d['tables'];
        $known = fn(string $tb, array $rows) => count(array_filter($rows, fn($r) => !Db::val("SELECT 1 FROM $tb WHERE id = ?", [$r['id']])));
        return ['created_at' => (int)$d['created_at'], 'version' => (string)$d['version'], 'same_version' => $d['version'] === APP_VERSION,
            'entries' => count($t['entries'] ?? []), 'entries_new' => $known('entries', $t['entries'] ?? []),
            'persons_new' => $known('persons', $t['persons'] ?? []), 'events' => count($t['events'] ?? []), 'events_new' => $known('events', $t['events'] ?? []),
            'starts' => count($t['starts'] ?? []), 'teams' => count($t['teams'] ?? []), 'audit' => count($t['audit'] ?? [])];
    }

    /** Nahrání výsledků z notebooku – v jedné transakci; odemkne závod. */
    public static function import(array $race): array
    {
        $d = self::loadReturn($race);
        $t = $d['tables'];
        $rid = $race['id'];
        $stats = Db::tx(function () use ($t, $rid) {
            $s = [];
            // kluby: známé id zůstane, nový klub se napojí na stejnojmenný (bez diakritiky a velikosti písmen), jinak vznikne
            $clubMap = [];
            foreach ($t['clubs'] ?? [] as $c) {
                if (Db::val('SELECT 1 FROM clubs WHERE id = ?', [$c['id']])) continue;
                $same = Clubs::find((string)$c['name']);
                if ($same) { $clubMap[$c['id']] = $same; continue; }
                self::put('clubs', [$c], 'INSERT'); $s['clubs_new'] = ($s['clubs_new'] ?? 0) + 1;
            }
            self::put('club_aliases', array_map(fn($a) => ['club_id' => $clubMap[$a['club_id']] ?? $a['club_id']] + $a, $t['club_aliases'] ?? []), 'INSERT OR IGNORE');
            // osoby přihlášené v závodě: známé se aktualizují z notebooku, nové se napojí na shodnou osobu (jméno + ročník), jinak vzniknou
            $personMap = [];
            foreach ($t['persons'] ?? [] as $p) {
                $p['club_id'] = $p['club_id'] ? ($clubMap[$p['club_id']] ?? $p['club_id']) : null;
                $cur = Db::one('SELECT * FROM persons WHERE id = ?', [$p['id']]);
                if ($cur) {
                    // údaje z notebooku vyhrají, prázdné hodnoty ale online údaje nesmažou (osoba mohla do balíčku přijít bez kontaktů)
                    foreach ($p as $k => $v) if (($v === null || $v === '') && array_key_exists($k, $cur) && $cur[$k] !== null && $cur[$k] !== '') $p[$k] = $cur[$k];
                    self::put('persons', [$p]);
                    continue;
                }
                $same = \Sup\Domain\Persons::match((string)$p['first_name'], (string)$p['last_name'], $p['birth_year'] !== null ? (int)$p['birth_year'] : null);
                if ($same) {
                    $personMap[$p['id']] = $same;
                    $cur = Db::one('SELECT * FROM persons WHERE id = ?', [$same]);
                    $fill = [];
                    foreach (['email', 'phone', 'club_id', 'member_no', 'para_class', 'birth_year'] as $k) if (($cur[$k] ?? null) === null || $cur[$k] === '') if (($p[$k] ?? null) !== null && $p[$k] !== '') $fill[$k] = $p[$k];
                    if ($fill) Db::update('persons', $fill, 'id = ?', [$same]);
                    $s['persons_merged'] = ($s['persons_merged'] ?? 0) + 1;
                    continue;
                }
                self::put('persons', [$p], 'INSERT'); $s['persons_new'] = ($s['persons_new'] ?? 0) + 1;
            }
            $pm = fn(array $r) => ['person_id' => $personMap[$r['person_id']] ?? $r['person_id']] + $r;
            // složení závodu = stav z notebooku
            $race = $t['races'][0] ?? [];
            unset($race['lock_device'], $race['lock_at'], $race['lock_by']);
            self::put('races', [$race + ['lock_device' => null, 'lock_at' => null, 'lock_by' => null]]);
            Db::exec('DELETE FROM start_slots WHERE start_id IN (SELECT id FROM starts WHERE race_id = ?)', [$rid]);
            Db::exec('DELETE FROM starts WHERE race_id = ?', [$rid]);
            Db::exec('DELETE FROM team_members WHERE team_id IN (SELECT id FROM teams WHERE race_id = ?)', [$rid]);
            Db::exec('DELETE FROM teams WHERE race_id = ?', [$rid]);
            Db::exec('DELETE FROM entry_events WHERE entry_id IN (SELECT id FROM entries WHERE race_id = ?)', [$rid]);
            foreach (['race_events', 'categories', 'start_groups', 'pins', 'devices'] as $tb) self::put($tb, $t[$tb] ?? []);
            $before = (int)Db::val('SELECT COUNT(*) FROM entries WHERE race_id = ?', [$rid]);
            self::put('entries', array_map($pm, $t['entries'] ?? []));
            $s['entries_new'] = (int)Db::val('SELECT COUNT(*) FROM entries WHERE race_id = ?', [$rid]) - $before;
            foreach (['entry_events', 'teams', 'team_members', 'starts', 'start_slots'] as $tb) self::put($tb, $t[$tb] ?? [], 'INSERT');
            // záznam měření a změn: jen přidání (ID jsou ULID – nic se nepřečísluje)
            $s['events_new'] = self::put('events', $t['events'] ?? [], 'INSERT OR IGNORE');
            self::put('consents', array_map($pm, $t['consents'] ?? []), 'INSERT OR IGNORE');
            $s['audit_new'] = self::put('audit', $t['audit'] ?? [], 'INSERT OR IGNORE');
            return $s;
        });
        @unlink(self::path($rid));
        Audit::log('offline.import', $rid, $stats + ['key' => $d['key']], $rid);
        return $stats;
    }

    // ---------------------------------------------------------------- notebook: adresy pro telefony

    /** IPv4 adresy notebooku v místní síti (pro telefony na Wi-Fi). */
    public static function lanIps(): array
    {
        $ips = [];
        foreach (@gethostbynamel((string)gethostname()) ?: [] as $ip) $ips[] = $ip;
        if (function_exists('socket_create') && ($s = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP))) {
            if (@socket_connect($s, '10.255.255.255', 1) && @socket_getsockname($s, $ip)) $ips[] = $ip;
            @socket_close($s);
        }
        $srv = (string)($_SERVER['SERVER_ADDR'] ?? '');
        if ($srv !== '') $ips[] = $srv;
        return array_values(array_unique(array_filter($ips, fn($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !str_starts_with($ip, '127.') && $ip !== '0.0.0.0')));
    }
}
