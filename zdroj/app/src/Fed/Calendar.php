<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Api\RegApi;
use Sup\Core\Db;

/**
 * Kalendář federace (převzato z 0.21): údaje závodů pro veřejný kalendář a přehled správce, kolize termínů a úkoly rozcestníku.
 * Skryté závody (races.hidden) se veřejně nezobrazují; závod ve fázi Příprava je v kalendáři bez odkazu na web závodu.
 */
final class Calendar
{
    /** @return list<array> závody kalendáře seřazené podle data */
    public static function items(bool $admin, ?int $year = null): array
    {
        $where = $admin ? '1 = 1' : 'hidden = 0';
        $params = [];
        if ($year) { $where .= ' AND (date_from LIKE ? OR date_to LIKE ?)'; $params = [$year . '-%', $year . '-%']; }
        $counts = []; $ext = []; $res = []; $discs = [];
        foreach (Db::all("SELECT race_id, COUNT(*) AS n FROM entries WHERE status <> 'cancelled' GROUP BY race_id") as $c) $counts[$c['race_id']] = (int)$c['n'];
        foreach (Db::all('SELECT race_id, COUNT(*) AS n FROM ext_results GROUP BY race_id') as $c) $ext[$c['race_id']] = (int)$c['n'];
        foreach (Db::all("SELECT DISTINCT race_id FROM events WHERE type IN ('finish', 'tap', 'result', 'hstatus', 'status')") as $c) $res[$c['race_id']] = true;
        foreach (Db::all('SELECT race_id, code FROM race_events ORDER BY sort') as $c) $discs[$c['race_id']][] = $c['code'];
        $extD = [];
        foreach (Db::all('SELECT DISTINCT race_id, disc FROM ext_results') as $c) $extD[$c['race_id']][] = $c['disc'];
        $series = Series::byRace(!$admin);
        $out = [];
        foreach (Db::all("SELECT * FROM races WHERE $where ORDER BY date_from, name", $params) as $r) {
            $s = json_decode((string)$r['settings'], true) ?: [];
            $isExt = (int)$r['external'] === 1;
            $it = ['id' => $r['id'], 'slug' => $r['slug'], 'name' => $r['name'], 'name_en' => $r['name_en'], 'date_from' => $r['date_from'], 'date_to' => $r['date_to'] ?: $r['date_from'],
                'place' => (string)$r['place'], 'country' => (string)$r['country'] ?: People::nat(), 'status' => $r['status'], 'external' => $isExt, 'hidden' => (int)$r['hidden'] === 1,
                'desc' => (string)($s['description'] ?? ''), 'web' => (string)($s['public_url'] ?? ''), 'reg' => null, 'count' => 0, 'results' => false];
            if ($isExt) {
                $have = array_merge((array)($s['ext_discs'] ?? []), $extD[$r['id']] ?? []);
                $it['discs'] = array_values(array_intersect(array_keys(Source::DISCS), $have));
                $it['count'] = $ext[$r['id']] ?? 0;
                $it['results'] = $it['count'] > 0;
            } else {
                $it['discs'] = array_values(array_unique($discs[$r['id']] ?? []));
                $reg = RegApi::state($r, $s);
                $it['reg'] = ['open' => $reg['open'], 'until' => (string)($s['reg_until'] ?? '')];
                $it['count'] = $counts[$r['id']] ?? 0;
                $it['results'] = isset($res[$r['id']]) && $r['status'] !== 'prep';
            }
            $cups = $series[$r['id']] ?? [];
            if (!$admin) $cups = array_values(array_filter($cups, fn($m) => !$m['hidden']));
            $it['cups'] = array_map(fn($m) => array_intersect_key($m, array_flip(['id', 'slug', 'name', 'year', 'short', 'main', 'final', 'pts', 'sport', 'fq', 'est', 'fqt'])), $cups);
            $out[] = $it;
        }
        return $out;
    }

    /** Kolize termínů: dvojice závodů (mimo archiv), jejichž termíny se překrývají. */
    public static function collisions(array $items): array
    {
        $list = array_values(array_filter($items, fn($x) => $x['status'] !== 'archive'));
        $out = [];
        $n = count($list);
        for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) {
            $a = $list[$i]; $b = $list[$j];
            if ($b['date_from'] > $a['date_to']) break;
            if ($a['date_from'] <= $b['date_to'] && $b['date_from'] <= $a['date_to'])
                $out[] = array_map(fn($x) => array_intersect_key($x, array_flip(['id', 'name', 'date_from', 'date_to', 'status', 'external'])), [$a, $b]);
        }
        return $out;
    }

    /**
     * Úkoly rozcestníku: [{kind, level (warn|info|bad), title, items: [{id?, text, link}]}]. Prázdné úkoly se vynechají.
     */
    public static function tasks(): array
    {
        $today = date('Y-m-d');
        $T = [];
        $add = function (string $kind, string $level, string $title, array $items) use (&$T) { if ($items) $T[] = ['kind' => $kind, 'level' => $level, 'title' => $title, 'items' => $items]; };
        // 2.9.14: žádosti závodníků o započítání závodu do rankingu
        $add('rank_requests', 'warn', 'Žádosti o započítání do rankingu', array_map(function ($q) {
            $o = json_decode((string)$q['data'], true) ?: [];
            return ['id' => $q['id'], 'text' => trim(($q['last_name'] ?? '') . ' ' . ($q['first_name'] ?? '')) . ' – ' . ($o['race_name'] ?? '') . ' (' . ($o['date_from'] ?? '') . ', ' . ($o['disc'] ?? '') . ')', 'link' => 'fed/ranking'];
        }, Db::all("SELECT q.id, q.data, p.first_name, p.last_name FROM rank_requests q LEFT JOIN persons p ON p.id = q.person_id WHERE q.status IN ('open', 'new') ORDER BY q.created_at")));
        // závody mimo aplikaci po termínu bez výsledků
        $add('ext_results', 'warn', 'Závody mimo aplikaci čekají na výsledky', array_map(fn($r) => ['id' => $r['id'], 'text' => $r['name'] . ' (' . $r['date_from'] . ')', 'link' => 'race/' . $r['id']],
            Db::all("SELECT r.id, r.name, r.date_from FROM races r WHERE r.external = 1 AND r.status <> 'archive' AND COALESCE(r.date_to, r.date_from) < ?
                AND NOT EXISTS (SELECT 1 FROM ext_results x WHERE x.race_id = r.id) AND (r.rank_on = 1 OR EXISTS (SELECT 1 FROM series_races sr WHERE sr.race_id = r.id)) ORDER BY r.date_from", [$today])));
        // proběhlé závody v seriálu s průběžnými výsledky
        $prov = [];
        foreach (Db::all("SELECT s.id, s.name, s.year, s.race_state FROM series s WHERE s.status = 'active'") as $s) {
            foreach (json_decode((string)$s['race_state'], true) ?: [] as $rid => $st) {
                if (!is_array($st) || !in_array('průběžné', $st, true)) continue;
                $r = Db::one('SELECT id, name, date_from, date_to FROM races WHERE id = ?', [$rid]);
                if ($r && ($r['date_to'] ?: $r['date_from']) < $today) $prov[$rid] = ['id' => $rid, 'text' => $r['name'] . ' – ' . $s['name'] . ' ' . $s['year'], 'link' => 'race/' . $rid . '/results'];
            }
        }
        $add('provisional', 'warn', 'Proběhlé závody v seriálu nemají konečné výsledky', array_values($prov));
        // závody bez pořadatele
        $add('no_org', 'info', 'Závody bez pořadatele', array_map(fn($r) => ['id' => $r['id'], 'text' => $r['name'] . ' (' . $r['date_from'] . ')', 'link' => 'race/' . $r['id'] . '/settings'],
            Db::all("SELECT r.id, r.name, r.date_from FROM races r WHERE r.external = 0 AND r.status NOT IN ('done', 'archive') AND COALESCE(r.date_to, r.date_from) >= ?
                AND NOT EXISTS (SELECT 1 FROM user_races u WHERE u.race_id = r.id) ORDER BY r.date_from", [$today])));
        // kolize termínů (nadcházející)
        $up = array_values(array_filter(self::items(true), fn($x) => $x['date_to'] >= $today));
        $add('collisions', 'info', 'Kolize termínů', array_map(fn($p) => ['text' => $p[0]['name'] . ' × ' . $p[1]['name'] . ' (' . $p[0]['date_from'] . ')', 'link' => 'fed/calendar'], self::collisions($up)));
        // proběhlé závody k archivaci (déle než 60 dní po termínu)
        $add('archive', 'info', 'Proběhlé závody k archivaci', array_map(fn($r) => ['id' => $r['id'], 'text' => $r['name'] . ' (' . $r['date_from'] . ')', 'link' => 'race/' . $r['id'] . '/settings'],
            Db::all("SELECT id, name, date_from FROM races WHERE status <> 'archive' AND COALESCE(date_to, date_from) < ? ORDER BY date_from", [date('Y-m-d', strtotime('-60 days'))])));
        // možní stejní závodníci v aktivních seriálech
        $dup = [];
        foreach (Db::all("SELECT id, name, year FROM series WHERE status = 'active'") as $s)
            foreach (Series::dupes(Series::results($s['id'])) as [$a, $b]) $dup[$a['p'] . $b['p']] = ['text' => $a['name'] . ' (' . ($a['year'] ?: '?') . ') × ' . $b['name'] . ' (' . ($b['year'] ?: '?') . ')', 'link' => 'fed/series/' . $s['id']];
        $add('dupes', 'warn', 'Možná stejní závodníci v seriálech', array_values($dup));
        // uživatelé bez vlastního hesla
        $add('no_password', 'info', 'Uživatelé bez vlastního hesla', array_map(fn($u) => ['id' => $u['id'], 'text' => $u['name'] . ' <' . $u['email'] . '>', 'link' => 'users'],
            Db::all("SELECT id, name, email FROM users WHERE active = 1 AND pw_hash = '!' ORDER BY name")));
        return $T;
    }
}
