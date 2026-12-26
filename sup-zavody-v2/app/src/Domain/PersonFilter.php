<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;

/**
 * 2.9.96: seznam závodníků federace s rozšířenými filtry jako 0.21.8 (Race\Persons::filtered).
 * f: gender (M|F), cat (any|none|AGE_CATS), pd (any|none|PD1–PD4), nat (kód|-), club (název|-), y_from, y_to, year (závodil v roce – přihlášky
 * i výsledky mimo aplikaci), act (entries|ext|none), rank (in|out), perm (yes|no), miss (birth_year|gender|club|email|pd),
 * cons (public|gdpr|photo = bez souhlasu), acc (yes|no), photo (yes|no). Řazení name | year | entries | last (s „-“ sestupně).
 */
final class PersonFilter
{
    public const KEYS = ['gender', 'cat', 'pd', 'nat', 'club', 'y_from', 'y_to', 'year', 'act', 'rank', 'perm', 'miss', 'cons', 'acc', 'photo'];
    public const AGE_CATS = ['Děti 9', 'Děti 12', 'Děti 13–15', 'Junior', 'Open', 'Master 40+', 'Senior 50+', 'Veterán 60+'];

    /** Věková kategorie podle ročníku (věk v roce $year); '' = neznámý ročník. */
    public static function ageCat(?int $by, int $year): string
    {
        if ($by === null || $by < 1900) return '';
        $age = $year - $by;
        return match (true) {
            $age <= 9 => 'Děti 9', $age <= 12 => 'Děti 12', $age <= 15 => 'Děti 13–15', $age <= 18 => 'Junior',
            $age >= 60 => 'Veterán 60+', $age >= 50 => 'Senior 50+', $age >= 40 => 'Master 40+', default => 'Open',
        };
    }

    public static function rows(string $q, string $member, array $f, string $sort): array
    {
        $g = fn(string $k): string => trim((string)($f[$k] ?? ''));
        $words = array_values(array_filter(explode(' ', Clubs::norm($q))));
        $cnt = $ext = $last = $years = $para = $acc = [];
        foreach (Db::all("SELECT e.person_id, COUNT(*) AS n, MAX(r.date_from) AS d FROM entries e JOIN races r ON r.id = e.race_id WHERE e.status <> 'cancelled' GROUP BY e.person_id") as $x) {
            $cnt[$x['person_id']] = (int)$x['n']; $last[$x['person_id']] = (string)$x['d'];
        }
        foreach (Db::all('SELECT x.person_id, COUNT(*) AS n, MAX(r.date_from) AS d FROM ext_results x JOIN races r ON r.id = x.race_id WHERE x.person_id IS NOT NULL GROUP BY x.person_id') as $x) {
            $ext[$x['person_id']] = (int)$x['n'];
            if ((string)$x['d'] > ($last[$x['person_id']] ?? '')) $last[$x['person_id']] = (string)$x['d'];
        }
        $yr = (int)$g('year');
        if ($yr) {
            foreach (Db::all("SELECT DISTINCT e.person_id FROM entries e JOIN races r ON r.id = e.race_id WHERE e.status <> 'cancelled' AND substr(r.date_from, 1, 4) = ?", [(string)$yr]) as $x) $years[$x['person_id']] = 1;
            foreach (Db::all('SELECT DISTINCT x.person_id FROM ext_results x JOIN races r ON r.id = x.race_id WHERE x.person_id IS NOT NULL AND substr(r.date_from, 1, 4) = ?', [(string)$yr]) as $x) $years[$x['person_id']] = 1;
        }
        if ($g('miss') === 'pd') foreach (Db::all("SELECT DISTINCT e.person_id FROM entries e JOIN categories c ON c.id = e.category_id WHERE c.para = 1 AND e.status <> 'cancelled'") as $x) $para[$x['person_id']] = 1;
        if ($g('acc') !== '') foreach (Db::all('SELECT DISTINCT person_id FROM racer_accounts WHERE person_id IS NOT NULL') as $x) $acc[$x['person_id']] = 1;
        $inRank = null; $map = [];
        if ($g('rank') !== '') {
            $inRank = [];
            $R = \Sup\Fed\Ranking::compute();
            $map = (array)($R['map'] ?? []);
            foreach ($R['tables'] as $rows) foreach ($rows as $r) $inRank[(string)$r['p']] = 1;
        }
        $now = (int)date('Y');
        $clubF = $g('club') === '' || $g('club') === '-' ? $g('club') : (Clubs::find($g('club')) ?? '?');
        $out = [];
        foreach (Db::all('SELECT p.*, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id') as $r) {
            $id = $r['id'];
            $by = $r['birth_year'] === null ? null : (int)$r['birth_year'];
            if ($member === 'members' && !(int)$r['member']) continue;
            if ($member === 'others' && (int)$r['member']) continue;
            if ($words) {
                $hay = Clubs::norm($r['first_name'] . ' ' . $r['last_name'] . ' ' . $r['club'] . ' ' . $r['member_no'] . ' ' . $r['email'] . ' ' . $r['birth_year']
                    . ' ' . $r['perm_kids'] . ' ' . $r['perm_open'] . ' ' . $r['perm_sport']);
                foreach ($words as $w) if (!str_contains($hay, $w)) continue 2;
            }
            if ($g('gender') !== '' && $r['gender'] !== $g('gender')) continue;
            if ($g('cat') !== '') {
                $c = self::ageCat($by, $now);
                if ($g('cat') === 'any' ? $c === '' : ($g('cat') === 'none' ? $c !== '' : $c !== $g('cat'))) continue;
            }
            $pd = (string)($r['para_class'] ?? '');
            if ($g('pd') !== '' && ($g('pd') === 'any' ? $pd === '' : ($g('pd') === 'none' ? $pd !== '' : $pd !== $g('pd')))) continue;
            if ($g('nat') !== '' && ($g('nat') === '-' ? (string)$r['nation'] !== '' : (string)$r['nation'] !== $g('nat'))) continue;
            if ($clubF !== '' && ($clubF === '-' ? $r['club_id'] !== null : $r['club_id'] !== $clubF)) continue;
            if ($g('y_from') !== '' && ($by === null || $by < (int)$g('y_from'))) continue;
            if ($g('y_to') !== '' && ($by === null || $by > (int)$g('y_to'))) continue;
            if ($yr && !isset($years[$id])) continue;
            $n = $cnt[$id] ?? 0; $nx = $ext[$id] ?? 0;
            $act = $g('act');
            if ($act === 'entries' && !$n) continue;
            if ($act === 'ext' && ($n || !$nx)) continue;
            if ($act === 'none' && ($n || $nx)) continue;
            if ($inRank !== null && ($g('rank') === 'in') !== isset($inRank[$map[$id] ?? $id])) continue;
            $perm = trim($r['perm_kids'] . $r['perm_open'] . $r['perm_sport']) !== '';
            if ($g('perm') !== '' && ($g('perm') === 'yes') !== $perm) continue;
            $miss = $g('miss');
            if ($miss === 'birth_year' && $by !== null) continue;
            if ($miss === 'gender' && in_array($r['gender'], ['M', 'F'], true)) continue;
            if ($miss === 'club' && $r['club_id'] !== null) continue;
            if ($miss === 'email' && trim((string)$r['email']) !== '') continue;
            if ($miss === 'pd' && (!isset($para[$id]) || $pd !== '')) continue;
            if (in_array($g('cons'), ['public', 'gdpr', 'photo'], true) && (int)$r['consent_' . ($g('cons') === 'public' ? 'publish' : $g('cons'))] === 1) continue;
            if ($g('acc') !== '' && ($g('acc') === 'yes') !== isset($acc[$id])) continue;
            if ($g('photo') !== '' && ($g('photo') === 'yes') !== (trim((string)$r['photo']) !== '')) continue;
            $p = Rows::person($r);
            $out[] = ['id' => $id, 'first_name' => $p['first_name'], 'last_name' => $p['last_name'], 'gender' => $p['gender'], 'birth_year' => $p['birth_year'],
                'nation' => $p['nation'], 'club' => $p['club'], 'member_no' => $p['member_no'], 'member' => $p['member'], 'entries' => $n, 'ext' => $nx,
                'last_race' => $last[$id] ?? null, 'para_class' => $pd,
                'perm' => implode(' · ', array_filter([$r['perm_kids'] ? 'D ' . $r['perm_kids'] : '', $r['perm_open'] ? 'O ' . $r['perm_open'] : '', $r['perm_sport'] ? 'S ' . $r['perm_sport'] : ''])),
                '_s' => Clubs::norm($r['last_name'] . ' ' . $r['first_name'])];
        }
        $desc = str_starts_with($sort, '-');
        $k = ltrim($sort, '-');
        usort($out, function ($a, $b) use ($k, $desc) {
            $v = match ($k) {
                'year' => ($a['birth_year'] ?? 0) <=> ($b['birth_year'] ?? 0),
                'entries' => ($a['entries'] + $a['ext']) <=> ($b['entries'] + $b['ext']),
                'last' => (string)$a['last_race'] <=> (string)$b['last_race'],
                default => 0,
            };
            if ($desc) $v = -$v;
            return $v ?: ([$a['_s'], $a['id']] <=> [$b['_s'], $b['id']]) * ($desc && $k === 'name' ? -1 : 1);
        });
        foreach ($out as &$r) unset($r['_s']);
        return $out;
    }

    /** Nabídky filtrů: státy s počty, kluby, roky závodů, věkové kategorie, para třídy. */
    public static function options(): array
    {
        $nats = array_map(fn($r) => ['nat' => (string)$r['nation'], 'n' => (int)$r['n']], Db::all("SELECT nation, COUNT(*) AS n FROM persons WHERE nation <> '' GROUP BY nation ORDER BY n DESC, nation"));
        $years = [];
        foreach (Db::all("SELECT DISTINCT substr(r.date_from, 1, 4) AS y FROM races r WHERE r.date_from <> '' AND (EXISTS (SELECT 1 FROM entries e WHERE e.race_id = r.id) OR EXISTS (SELECT 1 FROM ext_results x WHERE x.race_id = r.id))") as $x) if ((int)$x['y']) $years[] = (int)$x['y'];
        rsort($years);
        return ['nats' => $nats, 'clubs' => array_column(Db::all('SELECT name FROM clubs ORDER BY name'), 'name'), 'years' => $years, 'cats' => self::AGE_CATS, 'pd' => Template::PD];
    }
}
