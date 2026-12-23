<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Domain\Photos;

use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Domain\Confirm;
use Sup\Domain\Results;

/**
 * Veřejné profily závodníků (2.9.0, jako 0.21 Race\Profiles): konečné výsledky ze všech veřejných závodů (v aplikaci i mimo ni)
 * spojené do osob z evidence (persons, ruční spojení fed_links jako v seriálech).
 *
 * Do profilu jdou jen výsledky se souhlasem se zveřejněním (u přihlášky / u výsledku mimo aplikaci), jen konečné skupiny a jen potvrzené
 * výsledky (jako veřejný web); DNS se nezobrazuje. Profil má i závodník bez výsledků, který je se souhlasem přihlášený na nadcházející závod.
 * Profil nikdy neobsahuje rok narození, členské číslo, e-mail, telefon, poznámku ani para třídu. Adresa nese jen otisk (HMAC) osoby –
 * z adresy nejde zjistit nic dalšího. Index se staví celý a ukládá do DATA_DIR/cache/profiles-<jazyk>.json; přestaví se po změně závodů,
 * výsledků mimo aplikaci, osob, spojení nebo bodů seriálů.
 */
final class Profiles
{
    public const ORDER = ['S' => 0, 'T' => 1, 'L' => 2, 'PS' => 3, 'PT' => 4, 'PL' => 5];

    /** Veřejný otisk osoby (12 znaků). */
    public static function hid(string $personId): string { return substr(Config::sign('profile:' . $personId), 0, 12); }

    /** Adresní část profilu: prijmeni-jmeno-<otisk>. */
    public static function slug(string $name, string $hid): string
    {
        $n = strtolower(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', self::ascii($name)), '-'));
        return ($n !== '' ? substr($n, 0, 60) . '-' : '') . $hid;
    }

    private static function ascii(string $s): string { return \Sup\Domain\Fees::ascii($s); }

    /** Otisk z adresy (poslední část za pomlčkou). */
    public static function hidFrom(string $slug): string
    {
        $p = strtolower(trim($slug));
        $p = (string)substr($p, (int)strrpos('-' . $p, '-'));
        return preg_match('/^[a-f0-9]{12}$/', $p) ? $p : '';
    }

    /** Adresa profilu osoby (kanonická osoba) – bez stavění indexu (veřejné výsledky, seriály, ranking odkazují jen u zveřejněných jmen). */
    public static function linkOf(?string $personId): string
    {
        if (!$personId) return '';
        $c = People::canon()($personId);
        $p = People::get($c);
        return $p ? self::slug(trim($p['last'] . ' ' . $p['first']), self::hid($c)) : '';
    }

    private static ?string $sigMem = null;

    private static function sig(): string
    {
        return self::$sigMem ??= md5(json_encode([
            Db::all('SELECT id, rev, status, hidden, updated_at FROM races ORDER BY id'),
            Db::one('SELECT COUNT(*) n, COALESCE(MAX(id), \'\') m FROM ext_results'),
            Db::one('SELECT COUNT(*) n, COALESCE(MAX(updated_at), 0) u FROM entries'),
            Db::one('SELECT COUNT(*) n, COALESCE(SUM(pts), 0) s FROM series_results'),
            Db::all('SELECT id, short, main, status FROM series ORDER BY id'),
            People::sig(), APP_VERSION, date('Y-m-d'),
        ]));
    }

    private static array $mem = [];

    /** Index {persons: {hid: profil}, slugs: {hid: slug}} ze souboru, nebo nově postavený. */
    public static function index(): array
    {
        $lang = I18n::lang();
        $sig = self::sig();
        if (isset(self::$mem[$lang]) && self::$mem[$lang]['sig'] === $sig) return self::$mem[$lang];
        $file = DATA_DIR . '/cache/profiles-' . $lang . '.json';
        if (is_file($file)) {
            $c = json_decode((string)@file_get_contents($file), true);
            if (is_array($c) && ($c['sig'] ?? '') === $sig) return self::$mem[$lang] = $c;
        }
        $data = ['sig' => $sig] + self::build();
        if (!is_dir(dirname($file))) @mkdir(dirname($file), 0770, true);
        @file_put_contents($file . '.tmp', json_encode($data, JSON_UNESCAPED_UNICODE));
        @rename($file . '.tmp', $file);
        return self::$mem[$lang] = $data;
    }

    public static function reset(): void { self::$mem = []; self::$sigMem = null; }

    /** Výsledkové řádky všech veřejných závodů: {pid, race, disc, grp, sub, place, st, res}. */
    private static function rows(): array
    {
        $en = I18n::lang() === 'en';
        $out = [];
        $was = Confirm::$public;
        Confirm::$public = true;
        try {
            foreach (Db::all("SELECT * FROM races WHERE hidden = 0 AND status <> 'prep' ORDER BY date_from, id") as $race) {
                $base = ['race' => $race['id'], 'race_name' => $en && $race['name_en'] ? $race['name_en'] : $race['name'], 'race_slug' => $race['slug'], 'date' => (string)$race['date_from'],
                    'ext' => (int)$race['external'] === 1];
                if ((int)$race['external']) {
                    foreach (Db::all('SELECT * FROM ext_results WHERE race_id = ? AND person_id IS NOT NULL AND pub = 1 ORDER BY seq, id', [$race['id']]) as $x) {
                        $g = Source::group($x['cat'], $x['gender']);
                        if ($g === '' || $x['status'] === 'DNS') continue;
                        $bad = in_array($x['status'], ['DNF', 'DSQ'], true);
                        $out[] = $base + ['pid' => $x['person_id'], 'disc' => $x['disc'], 'grp' => $g, 'sub' => '', 'place' => $bad || !$x['place'] ? null : (int)$x['place'],
                            'st' => (string)$x['status'], 'res' => (string)$x['time'], 'club' => (string)$x['club']];
                    }
                    continue;
                }
                $people = Results::people($race, 'organizer');
                $ent = [];
                foreach (Db::all('SELECT id, person_id, consent_publish FROM entries WHERE race_id = ?', [$race['id']]) as $e) $ent[$e['id']] = $e;
                $res = Results::forRace($race, $people);
                foreach ($res['events'] as $ev) {
                    if (!isset(self::ORDER[$ev['code']])) continue;   // štafeta = týmy
                    foreach ($ev['groups'] as $g) {
                        if (!$g['complete']) continue;
                        foreach ($g['rows'] as $r) {
                            $e = $ent[$r['id']] ?? null;
                            if (!$e || !(int)$e['consent_publish'] || $r['status'] === 'DNS' || in_array($r['status'], ['RUN', 'WAIT'], true)) continue;
                            $bad = in_array($r['status'], ['DNF', 'DSQ'], true);
                            $out[] = $base + ['pid' => $e['person_id'], 'disc' => $ev['code'], 'grp' => $g['name'], 'sub' => (string)($people[$r['id']]['sub_real'] ?? ''),
                                'place' => !$bad && $r['rank'] !== null ? (int)$r['rank'] : null, 'st' => (string)$r['status'], 'res' => (string)$r['res'], 'club' => ''];
                        }
                    }
                }
            }
        } finally { Confirm::$public = $was; }
        return $out;
    }

    /** Přihlášky se souhlasem na nadcházející závody (neskrytý závod v aplikaci, ne odhlášené). */
    private static function upcoming(): array
    {
        $en = I18n::lang() === 'en';
        $today = date('Y-m-d');
        $discs = [];
        foreach (Db::all("SELECT ee.entry_id, re.code FROM entry_events ee JOIN race_events re ON re.id = ee.event_id JOIN races r ON r.id = re.race_id
            WHERE r.hidden = 0 AND r.external = 0 AND COALESCE(r.date_to, r.date_from) >= ?", [$today]) as $d) $discs[$d['entry_id']][] = $d['code'];
        $out = [];
        foreach (Db::all("SELECT e.id, e.person_id, e.bib, r.id AS race, r.name, r.name_en, r.slug, r.date_from, r.date_to, r.place, c.name AS cat, c.name_en AS cat_en
            FROM entries e JOIN races r ON r.id = e.race_id LEFT JOIN categories c ON c.id = e.category_id
            WHERE r.hidden = 0 AND r.external = 0 AND r.status IN ('reg', 'live') AND e.status <> 'cancelled' AND e.consent_publish = 1 AND COALESCE(r.date_to, r.date_from) >= ?
            ORDER BY r.date_from, r.id", [$today]) as $e) {
            $ds = $discs[$e['id']] ?? [];
            usort($ds, fn($a, $b) => (self::ORDER[$a] ?? 9) <=> (self::ORDER[$b] ?? 9));
            $out[] = ['pid' => $e['person_id'], 'race' => $e['race'], 'race_name' => $en && $e['name_en'] ? $e['name_en'] : $e['name'], 'slug' => $e['slug'], 'date' => $e['date_from'],
                'date_to' => $e['date_to'] ?: $e['date_from'], 'place' => (string)$e['place'], 'grp' => (string)($en && $e['cat_en'] ? $e['cat_en'] : $e['cat']), 'no' => $e['bib'] !== null ? (int)$e['bib'] : null, 'discs' => $ds];
        }
        return $out;
    }

    /** Body ze seriálů: [závod|disc|osoba] => [{s, v, m}], hlavní seriál první. */
    private static function points(callable $canon): array
    {
        $pts = [];
        foreach (Db::all("SELECT sr.race_id, sr.disc, sr.person_id, s.short, s.name, s.main, SUM(sr.pts) AS p FROM series_results sr JOIN series s ON s.id = sr.series_id
            WHERE s.status <> 'hidden' AND sr.pub = 1 GROUP BY sr.race_id, sr.disc, sr.person_id, s.id ORDER BY s.main DESC, s.year DESC, s.name, s.id") as $p)
            $pts[$p['race_id'] . '|' . $p['disc'] . '|' . $canon($p['person_id'])][] = ['s' => (string)$p['short'] ?: Series::shortOf((string)$p['name']), 'v' => (int)$p['p'], 'm' => (int)$p['main'] === 1];
        return $pts;
    }

    private static function build(): array
    {
        $canon = People::canon();
        $rows = self::rows();
        $up = self::upcoming();
        $pts = self::points($canon);
        $by = []; $ups = [];
        foreach ($rows as $r) $by[$canon($r['pid'])][] = $r;
        foreach ($up as $u) $ups[$canon($u['pid'])][] = $u;
        $persons = []; $slugs = []; $pids = [];
        foreach (array_unique(array_merge(array_keys($by), array_keys($ups))) as $pid) {
            $pid = (string)$pid;
            $p = People::get($pid);
            if (!$p) continue;
            $rs = $by[$pid] ?? [];
            usort($rs, fn($a, $b) => [$b['date'], $b['race'], self::ORDER[$a['disc']] ?? 9] <=> [$a['date'], $a['race'], self::ORDER[$b['disc']] ?? 9]);
            $withRes = array_flip(array_column($rs, 'race'));
            $u = array_values(array_filter($ups[$pid] ?? [], fn($x) => !isset($withRes[$x['race']])));
            if (!$rs && !$u) continue;
            $hid = self::hid($pid);
            $name = trim($p['last'] . ' ' . $p['first']);
            $years = array_unique(array_map(fn($r) => (int)substr($r['date'], 0, 4), $rs));
            $places = array_filter(array_column($rs, 'place'));
            $last = $rs[0] ?? null;
            $slug = self::slug($name, $hid);
            $slugs[$hid] = $slug;
            $pids[$hid] = $pid;
            $persons[$hid] = ['hid' => $hid, 'slug' => $slug, 'name' => $name, 'club' => $p['club'] ?: ($last['club'] ?? ''), 'nat' => $p['nat'] ?: People::nat(),
                'grp' => $last['grp'] ?? ($u[0]['grp'] ?? ''), 'sub' => $last['sub'] ?? '', 'since' => $years ? min($years) : null, 'last' => $last['date'] ?? null,
                'stats' => ['races' => count(array_unique(array_column($rs, 'race'))), 'starts' => count($rs), 'wins' => count(array_filter($places, fn($x) => $x === 1)),
                    'podiums' => count(array_filter($places, fn($x) => $x <= 3)), 'seasons' => count($years)],
                'upcoming' => array_map(fn($x) => ['date' => $x['date'], 'date_to' => $x['date_to'], 'race' => $x['race_name'], 'slug' => $x['slug'], 'place' => $x['place'], 'grp' => $x['grp'], 'no' => $x['no'], 'discs' => $x['discs']], $u),
                'rows' => array_map(fn($r) => ['date' => $r['date'], 'race' => $r['race_name'], 'slug' => $r['race_slug'], 'ext' => $r['ext'], 'disc' => $r['disc'], 'grp' => $r['grp'], 'sub' => $r['sub'],
                    'place' => $r['place'], 'st' => $r['st'], 'res' => $r['res'], 'pts' => $pts[$r['race'] . '|' . $r['disc'] . '|' . $pid] ?? []], $rs)];
        }
        return ['persons' => $persons, 'slugs' => $slugs, 'pids' => $pids];
    }

    /** Profil k zobrazení: s fotkou (2.9.1) jen se souhlasem se zveřejněním fotky; id osoby ven nejde. */
    public static function show(string $slug): ?array
    {
        $p = self::find($slug);
        if (!$p) return null;
        $pid = self::index()['pids'][$p['hid']] ?? null;
        $ph = $pid ? Db::val('SELECT photo FROM persons WHERE id = ? AND consent_photo = 1 AND consent_publish = 1', [$pid]) : null;
        return $p + ['photo' => Photos::valid($ph) ? 'foto.php?id=' . $ph : ''];
    }

    /** Profil podle adresy (null = neexistuje). */
    public static function find(string $slug): ?array
    {
        $hid = self::hidFrom($slug);
        return $hid !== '' ? (self::index()['persons'][$hid] ?? null) : null;
    }

    /** Hledání podle jména nebo klubu (všechna slova, bez ohledu na diakritiku). */
    public static function search(string $q, int $limit = 30): array
    {
        $words = array_values(array_filter(explode(' ', strtolower(self::ascii(trim($q))))));
        if (!$words) return [];
        $out = [];
        foreach (self::index()['persons'] as $p) {
            $hay = strtolower(self::ascii($p['name'] . ' ' . $p['club']));
            foreach ($words as $w) if (!str_contains($hay, $w)) continue 2;
            $out[] = ['slug' => $p['slug'], 'name' => $p['name'], 'club' => $p['club'], 'nat' => $p['nat'], 'starts' => $p['stats']['starts'], 'last' => $p['last'], 'next' => $p['upcoming'][0]['race'] ?? '', 'hid' => $p['hid']];
        }
        usort($out, fn($a, $b) => [$b['starts'], $a['name']] <=> [$a['starts'], $b['name']]);
        $out = array_slice($out, 0, $limit);
        // 2.9.47: náhled fotky (jen se souhlasem se zveřejněním fotky i jména, jako v profilu); id osoby ven nejde
        $pids = self::index()['pids'];
        $ids = array_values(array_filter(array_map(fn($x) => $pids[$x['hid']] ?? null, $out)));
        $ph = $ids ? array_column(Db::all('SELECT id, photo FROM persons WHERE consent_photo = 1 AND consent_publish = 1 AND photo IS NOT NULL AND id IN ('
            . implode(',', array_fill(0, count($ids), '?')) . ')', $ids), 'photo', 'id') : [];
        return array_map(function ($x) use ($pids, $ph) {
            $f = $ph[$pids[$x['hid']] ?? ''] ?? null;
            unset($x['hid']);
            return $x + ['photo' => Photos::valid($f) ? 'foto.php?id=' . $f . '&s=1' : ''];
        }, $out);
    }
}
