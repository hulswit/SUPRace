<?php
declare(strict_types=1);

namespace Sup\Ops;

use Sup\Api\ApiError;
use Sup\Core\Audit;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\Ulid;
use Sup\Fed\Ranking;
use Sup\Fed\Source;

/**
 * 2.9.96: přenos závodníků do jiné instalace (jako 0.21.17.9 Ops\Transfer) – např. ze zkušební instalace do ostrého provozu.
 *
 * Soubor DATA_DIR/backups/prenos-RRRR-MM-DD-HHMMSS.json.gz (formát sup2-prenos-1): závodníci (údaje, kontakty, souhlasy s historií bez vazby
 * na závody, fotky, stálá čísla, počáteční ranking), členství, kluby s aliasy, „nejde o duplicitu / o stejný klub“, spojení v seriálech,
 * bodovací systémy, vzhled (barvy, logo), nastavení federace (výchozí stát, ranking). Kvůli rankingu i výsledky: závody mimo aplikaci
 * a závody v aplikaci zařazené do rankingu s konečnými výsledky převedené na skryté závody mimo aplikaci s pevnou hodnotou (body vítěze).
 * Nepřenáší se: přihlášky, rozjížďky, seriály, uživatelé, PINy, účty závodníků, trenéři, záznam změn, ostatní nastavení.
 * Import jen do instalace bez závodníků, přihlášek a závodů (čerstvě nainstalované), v jedné transakci, předtím záloha.
 */
final class Transfer
{
    public const FORMAT = 'sup2-prenos-1';
    private const RE = '/^prenos-(\d{4})-(\d{2})-(\d{2})-(\d{6})(-nahrany)?\.json\.gz$/';
    private const TABLES = ['clubs', 'club_aliases', 'persons', 'memberships', 'consents', 'person_not_dup', 'club_not_same', 'fed_links', 'point_systems'];
    private const RACE_COLS = ['id', 'slug', 'name', 'name_en', 'place', 'country', 'date_from', 'date_to', 'status', 'settings', 'external', 'hidden',
        'rank_on', 'rank_open', 'rank_sport', 'rank_mode', 'created_at', 'updated_at'];

    public static function dir(): string { return Backup::dir(); }

    public static function path(string $name): string
    {
        if (!preg_match(self::RE, $name) || !is_file(self::dir() . '/' . $name)) throw new ApiError('NOT_FOUND');
        return self::dir() . '/' . $name;
    }

    /** Soubory přenosu ve složce záloh (i nahrané přes FTP). */
    public static function files(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/prenos-*.json.gz') ?: [] as $f) if (preg_match(self::RE, basename($f)))
            $out[] = ['name' => basename($f), 'size' => (int)filesize($f), 'at' => (int)filemtime($f), 'uploaded' => str_contains(basename($f), '-nahrany')];
        usort($out, fn($a, $b) => $b['at'] <=> $a['at']);
        return $out;
    }

    public static function export(): array
    {
        $d = ['format' => self::FORMAT, 'version' => APP_VERSION, 'created_at' => time()];
        foreach (self::TABLES as $t) $d[$t] = Db::all("SELECT * FROM $t");
        foreach ($d['consents'] as &$c) { $c['race_id'] = null; $c['entry_id'] = null; }   // závody se nepřenášejí
        unset($c);
        $o = (array)Config::get('org', []);
        $d['org'] = array_intersect_key($o, ['color' => 1, 'accent' => 1, 'langs' => 1]);
        $logo = \Sup\Domain\Org::logoPath();
        $d['logo'] = $logo !== '' ? ['name' => basename($logo), 'data' => base64_encode((string)file_get_contents($logo))] : null;
        $d['fed'] = (array)Config::get('fed', []);
        $d['photos'] = [];
        foreach ($d['persons'] as $p) if (($p['photo'] ?? '') !== '')
            foreach ([$p['photo'], preg_replace('/\.jpg$/', '_s.jpg', (string)$p['photo'])] as $f) {
                $f = basename((string)$f); $full = DATA_DIR . '/photos/' . $f;
                if ($f !== '' && is_file($full)) $d['photos'][$f] = base64_encode((string)file_get_contents($full));
            }
        // výsledky pro ranking
        $d['races'] = []; $d['ext_results'] = [];
        foreach (Db::all('SELECT * FROM races WHERE external = 1') as $r) $d['races'][] = array_intersect_key($r, array_flip(self::RACE_COLS));
        foreach (Db::all('SELECT x.* FROM ext_results x JOIN races r ON r.id = x.race_id WHERE r.external = 1') as $x) $d['ext_results'][] = $x;
        $back = [];
        foreach (Source::groups() as $g) foreach (Source::CATEGORIES as $c) foreach (['M', 'F'] as $gen) if (Source::group($c, $gen) === $g) $back[$g] = [$c, $gen];
        $back['Prone – Muži'] = ['Prone', 'M']; $back['Prone – Ženy'] = ['Prone', 'F'];
        $P = []; foreach ($d['persons'] as $p) $P[$p['id']] = $p;
        $clubs = array_column($d['clubs'], 'name', 'id');
        $conv = 0;
        foreach (Db::all('SELECT r.*, ' . Ranking::SERIES_COLS . " FROM races r " . Ranking::SERIES_JOIN . " WHERE r.external = 0 AND r.rank_on = 1 AND r.status IN ('done', 'archive')") as $r) {
            [$res] = Source::results($r);
            if (!$res) continue;
            $v = Ranking::raceValues($r);
            $s = ['ext_discs' => array_keys($res), 'transfer' => 'z aplikace', 'description' => 'Převedeno přenosem z jiné instalace (výsledky závodu v aplikaci).'];
            $d['races'][] = ['id' => $r['id'], 'slug' => $r['slug'], 'name' => $r['name'], 'name_en' => $r['name_en'], 'place' => $r['place'], 'country' => $r['country'],
                'date_from' => $r['date_from'], 'date_to' => $r['date_to'], 'status' => 'done', 'settings' => json_encode($s, JSON_UNESCAPED_UNICODE), 'external' => 1, 'hidden' => 1,
                'rank_on' => 1, 'rank_open' => (int)$v['open'], 'rank_sport' => (int)$v['sport'], 'rank_mode' => 'fixed', 'created_at' => (int)$r['created_at'], 'updated_at' => time()];
            $seq = 0;
            foreach ($res as $disc => $groups) foreach ($groups as $g => $rows) foreach ($rows as $x) {
                $p = $P[$x['pid']] ?? null;
                if (!$p || !isset($back[$g])) continue;
                $d['ext_results'][] = ['id' => Ulid::new(), 'race_id' => $r['id'], 'disc' => $disc, 'cat' => $back[$g][0], 'gender' => $back[$g][1],
                    'place' => $x['place'] ?: null, 'status' => $x['status'], 'first_name' => $p['first_name'], 'last_name' => $p['last_name'], 'birth_year' => $p['birth_year'],
                    'club' => (string)($clubs[$p['club_id'] ?? ''] ?? ''), 'member_no' => (string)($p['member_no'] ?? ''), 'nat' => (string)$p['nation'], 'time' => '',
                    'person_id' => $p['id'], 'pub' => $x['pub'] ? 1 : 0, 'seq' => ++$seq];
            }
            $conv++;
        }
        $d['ranking'] = self::rankSig();
        if (!is_dir(self::dir())) mkdir(self::dir(), 0770, true);
        $name = 'prenos-' . date('Y-m-d-His') . '.json.gz';
        file_put_contents(self::dir() . '/' . $name, gzencode(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 6));
        @chmod(self::dir() . '/' . $name, 0660);
        $counts = self::counts($d) + ['converted' => $conv];
        Audit::log('transfer.export', $name, $counts);
        return ['name' => $name, 'counts' => $counts];
    }

    /** Uloží nahraný soubor (po částech) jako prenos-…-nahrany.json.gz. */
    public static function saveUpload(string $part): string
    {
        $d = self::read($part);
        $name = 'prenos-' . date('Y-m-d-His', (int)$d['created_at']) . '-nahrany.json.gz';
        rename($part, self::dir() . '/' . $name);
        @chmod(self::dir() . '/' . $name, 0660);
        return $name;
    }

    public static function preview(string $name): array
    {
        $d = self::read(self::path($name));
        return ['counts' => self::counts($d), 'version' => (string)$d['version'], 'created_at' => (int)$d['created_at'], 'blocked' => self::blocked()];
    }

    /** Proč import nejde (instalace už má data), jinak ''. */
    public static function blocked(): string
    {
        $n = (int)Db::val('SELECT COUNT(*) FROM persons') + (int)Db::val('SELECT COUNT(*) FROM entries') + (int)Db::val('SELECT COUNT(*) FROM races');
        return $n ? 'Import jde jen do nové instalace bez závodníků, přihlášek a závodů.' : '';
    }

    public static function import(string $name): array
    {
        $d = self::read(self::path($name));
        if (($b = self::blocked()) !== '') throw new ApiError('CONFLICT', $b);
        try { Backup::create('pred-obnovou'); } catch (\Throwable) { /* záloha prázdné instalace není podmínkou */ }
        Db::tx(function () use ($d) {
            Db::exec('DELETE FROM point_systems');   // výchozí systém nové instalace nahradí přenesené
            foreach (self::TABLES as $t) foreach ($d[$t] ?? [] as $row) self::insert($t, $row);
            foreach ($d['races'] ?? [] as $r) self::insert('races', $r + ['rev' => 0]);
            foreach ($d['ext_results'] ?? [] as $x) self::insert('ext_results', $x);
            $o = (array)Config::get('org', []);
            $o = array_intersect_key((array)($d['org'] ?? []), ['color' => 1, 'accent' => 1, 'langs' => 1]) + $o;
            if (!empty($d['logo']['name']) && isset(\Sup\Domain\Org::LOGO_TYPES[pathinfo((string)$d['logo']['name'], PATHINFO_EXTENSION)])) {
                if (!is_dir(DATA_DIR . '/uploads')) mkdir(DATA_DIR . '/uploads', 0770, true);
                $f = basename((string)$d['logo']['name']);
                file_put_contents(DATA_DIR . '/uploads/' . $f, base64_decode((string)$d['logo']['data']));
                $o['logo'] = $f;
            }
            Config::set('org', $o);
            if (!empty($d['fed'])) Config::set('fed', (array)$d['fed'] + (array)Config::get('fed', []));
        });
        if (!is_dir(DATA_DIR . '/photos')) mkdir(DATA_DIR . '/photos', 0770, true);
        foreach ($d['photos'] ?? [] as $f => $b64) if (preg_match('/^[A-Za-z0-9_\-]+\.jpg$/', (string)$f)) file_put_contents(DATA_DIR . '/photos/' . $f, base64_decode((string)$b64));
        \Sup\Fed\PointSystems::reset(); \Sup\Fed\People::reset(); Source::reset(); Ranking::reset();
        $now = self::rankSig();
        $same = $now === ($d['ranking'] ?? null);
        $counts = self::counts($d);
        Audit::log('transfer.import', $name, $counts + ['ranking_same' => (int)$same]);
        return ['counts' => $counts, 'ranking_same' => $same];
    }

    public static function delete(string $name): void
    {
        @unlink(self::path($name));
        Audit::log('transfer.delete', $name);
    }

    private static function insert(string $table, array $row): void
    {
        static $cols = [];
        $cols[$table] ??= array_flip(array_column(Db::all("PRAGMA table_info($table)"), 'name'));
        $row = array_intersect_key($row, $cols[$table]);
        if ($row) Db::exec('INSERT OR IGNORE INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
    }

    private static function read(string $file): array
    {
        $raw = @gzdecode((string)file_get_contents($file));
        $d = $raw === false ? null : json_decode($raw, true);
        if (!is_array($d) || ($d['format'] ?? '') !== self::FORMAT) throw new ApiError('VALIDATION', 'Soubor není přenos závodníků z této aplikace (sup2-prenos-1).');
        return $d;
    }

    private static function counts(array $d): array
    {
        return ['persons' => count($d['persons'] ?? []), 'clubs' => count($d['clubs'] ?? []), 'memberships' => count($d['memberships'] ?? []), 'consents' => count($d['consents'] ?? []),
            'photos' => count($d['photos'] ?? []), 'point_systems' => count($d['point_systems'] ?? []), 'races' => count($d['races'] ?? []), 'results' => count($d['ext_results'] ?? [])];
    }

    /** Otisk rankingu k dnešku (pořadí, osoba, body ve všech tabulkách) – po importu se porovná se zdrojem. */
    private static function rankSig(): string
    {
        $R = Ranking::compute();
        $x = [];
        foreach ($R['tables'] as $t => $rows) foreach ($rows as $r) $x[] = $t . ':' . $r['p'] . ':' . $r['pts'];
        sort($x);
        return hash('sha256', implode('|', $x));
    }
}
