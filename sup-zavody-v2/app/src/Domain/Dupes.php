<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;

/**
 * 2.9.91: možné duplicity závodníků a návrhy na sloučení klubů – pravidla převzatá z 0.21 (Race\Persons::dupes, Race\Clubs::suggest).
 *  - osoby: stejné jméno a ročník / ročník ±1 / chybí ročník, prohozené jméno a příjmení, podobné křestní jméno (i domácká podoba)
 *    nebo příjmení při stejném ročníku; dvojice dvou osob s různým členským číslem a dvojice „nejde o duplicitu“ se vynechají,
 *  - kluby: stejný klíč názvu (bez diakritiky, bez „z.s.“, „TJ“, „SK“, „SUP“…, slova v libovolném pořadí) nebo překlep v klíči;
 *    skupiny „nejde o stejný klub“ se vynechají.
 */
final class Dupes
{
    public const WHY = ['same' => 0, 'year1' => 1, 'noyear' => 2, 'swap' => 3, 'first' => 4, 'last' => 5];
    private const STOP = ['z', 's', 'o', 'p', 'r', 'zs', 'os', 'ops', 'sro', 'spolek', 'tj', 'sk', 'ks', 'klub', 'club', 'oddil', 'team', 'sup', 'cz'];
    private const NICKNAMES = [['jan', 'honza', 'jenda'], ['jiri', 'jirka'], ['josef', 'pepa', 'pepik'], ['frantisek', 'franta'],
        ['vaclav', 'vasek'], ['tomas', 'tom'], ['jakub', 'kuba'], ['jaroslav', 'jarda'], ['miroslav', 'mirek'], ['vladimir', 'vlada'],
        ['stanislav', 'standa'], ['ladislav', 'lada'], ['zdenek', 'zdenda'], ['antonin', 'tonda'], ['bohumil', 'bohous'],
        ['vojtech', 'vojta'], ['ondrej', 'ondra'], ['katerina', 'katka'], ['alzbeta', 'betka'], ['magdalena', 'magda'],
        ['veronika', 'verca'], ['barbora', 'bara'], ['marie', 'majka'], ['michaela', 'misa'], ['michal', 'misa'], ['tereza', 'terka'],
        ['kristyna', 'kristy'], ['dominik', 'doma'], ['petr', 'pet'], ['lukas', 'luky'], ['martin', 'marty'], ['pavel', 'pavlik']];

    private static function nick(string $n): int
    {
        foreach (self::NICKNAMES as $i => $g) if (in_array($n, $g, true)) return $i;
        return -1;
    }

    public static function firstSimilar(string $a, string $b): bool
    {
        if ($a === '' || $b === '') return false;
        if ($a === $b) return true;
        $g = self::nick($a);
        if ($g >= 0 && $g === self::nick($b)) return true;
        $min = min(strlen($a), strlen($b));
        $d = levenshtein($a, $b);
        return ($min >= 4 && $d <= 1) || ($min >= 6 && $d <= 2) || ($min >= 3 && (str_starts_with($a, $b) || str_starts_with($b, $a)));
    }

    public static function lastSimilar(string $a, string $b): bool
    {
        if ($a === '' || $b === '') return false;
        if ($a === $b) return true;
        $min = min(strlen($a), strlen($b));
        $d = levenshtein($a, $b);
        return ($min >= 4 && $d <= 1) || ($min >= 8 && $d <= 2);
    }

    private static function memberKey(?string $v): string
    {
        $k = (string)preg_replace('/[\s.\-\/]+/', '', strtoupper((string)$v));
        return preg_match('/^0*$/', $k) ? '' : $k;
    }

    /** Uspořádaná dvojice (a < b). */
    public static function pair(string $a, string $b): array { return strcmp($a, $b) < 0 ? [$a, $b] : [$b, $a]; }

    /**
     * Možné duplicity osob. S $raceId jen dvojice, kde aspoň jedna osoba je přihlášená v závodě.
     * @return array{pairs: list<array{a: array, b: array, why: string}>, total: int}
     */
    public static function persons(int $limit = 200, ?string $raceId = null): array
    {
        $only = null;
        if ($raceId !== null) $only = array_flip(array_column(Db::all('SELECT DISTINCT person_id FROM entries WHERE race_id = ?', [$raceId]), 'person_id'));
        $P = [];
        foreach (Db::all("SELECT p.id, p.first_name, p.last_name, p.birth_year, p.gender, p.member_no, p.member, c.name AS club,
                (SELECT COUNT(*) FROM entries e WHERE e.person_id = p.id) + (SELECT COUNT(*) FROM ext_results x WHERE x.person_id = p.id) AS n,
                (SELECT 1 FROM racer_accounts r WHERE r.person_id = p.id) AS acc
            FROM persons p LEFT JOIN clubs c ON c.id = p.club_id") as $r) {
            $r['f'] = Clubs::norm((string)$r['first_name']); $r['l'] = Clubs::norm((string)$r['last_name']);
            $r['mk'] = self::memberKey($r['member_no']);
            $r['birth_year'] = $r['birth_year'] === null ? null : (int)$r['birth_year'];
            $P[$r['id']] = $r;
        }
        $not = [];
        foreach (Db::all('SELECT a, b FROM person_not_dup') as $x) $not[$x['a'] . ':' . $x['b']] = true;
        $buckets = [];
        foreach ($P as $p) {
            if ($p['l'] !== '') $buckets['l:' . $p['l']][] = $p['id'];
            if ($p['f'] !== '') $buckets['f:' . $p['f']][] = $p['id'];
            $pp = [$p['f'], $p['l']]; sort($pp);
            $buckets['s:' . implode('|', $pp)][] = $p['id'];
        }
        $seen = []; $out = [];
        foreach ($buckets as $ids) {
            $n = count($ids);
            if ($n < 2 || $n > 400) continue;
            for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) {
                $a = $P[$ids[$i]]; $b = $P[$ids[$j]];
                [$lo, $hi] = self::pair($a['id'], $b['id']);
                if (isset($seen["$lo:$hi"]) || isset($not["$lo:$hi"])) continue;
                $seen["$lo:$hi"] = true;
                if ($only !== null && !isset($only[$a['id']]) && !isset($only[$b['id']])) continue;
                if ($a['mk'] !== '' && $b['mk'] !== '' && $a['mk'] !== $b['mk']) continue;
                $ya = $a['birth_year']; $yb = $b['birth_year'];
                $yEq = $ya && $yb && $ya === $yb; $yNear = $ya && $yb && abs($ya - $yb) === 1; $yUnk = !$ya || !$yb;
                $same = $a['f'] === $b['f'] && $a['l'] === $b['l'];
                $why = '';
                if ($same && $yEq) $why = 'same';
                elseif ($same && $yNear) $why = 'year1';
                elseif ($same && $yUnk) $why = 'noyear';
                elseif ($a['f'] === $b['l'] && $a['l'] === $b['f'] && ($yEq || $yUnk || $yNear)) $why = 'swap';
                elseif ($a['l'] === $b['l'] && $a['f'] !== $b['f'] && self::firstSimilar($a['f'], $b['f']) && ($yEq || $yUnk)) $why = 'first';
                elseif ($a['f'] === $b['f'] && $a['l'] !== $b['l'] && self::lastSimilar($a['l'], $b['l']) && ($yEq || $yUnk)) $why = 'last';
                if ($why === '') continue;
                $v = fn($p) => ['id' => $p['id'], 'first_name' => $p['first_name'], 'last_name' => $p['last_name'], 'birth_year' => $p['birth_year'], 'gender' => $p['gender'],
                    'club' => $p['club'], 'member' => (bool)$p['member'], 'member_no' => $p['member_no'], 'n' => (int)$p['n'], 'account' => (bool)$p['acc']];
                $out[] = ['a' => $v($a), 'b' => $v($b), 'why' => $why];
            }
        }
        usort($out, fn($x, $y) => [self::WHY[$x['why']], Clubs::norm($x['a']['last_name']), Clubs::norm($x['a']['first_name'])]
            <=> [self::WHY[$y['why']], Clubs::norm($y['a']['last_name']), Clubs::norm($y['a']['first_name'])]);
        return ['pairs' => array_slice($out, 0, $limit), 'total' => count($out)];
    }

    /** Označí dvojici osob „nejde o duplicitu“. */
    public static function notDup(string $a, string $b, string $by): void
    {
        [$a, $b] = self::pair($a, $b);
        Db::exec('INSERT OR IGNORE INTO person_not_dup (a, b, created_by, created_at) VALUES (?, ?, ?, ?)', [$a, $b, $by, time()]);
    }

    /** Klíč názvu klubu: bez diakritiky a obecných slov, slova seřazená. */
    public static function clubKey(string $name): string
    {
        $n = Clubs::norm($name);
        $t = array_values(array_filter(explode(' ', $n), fn($w) => $w !== '' && !in_array($w, self::STOP, true)));
        if (!$t) return $n;
        sort($t);
        return implode(' ', $t);
    }

    /**
     * Skupiny klubů, které jsou nejspíš stejný klub. V každé skupině je první navržený cíl (víc osob a přihlášek).
     * @return list<array{items: list<array{id: string, name: string, persons: int, entries: int, aliases: list<string>}>}>
     */
    public static function clubs(): array
    {
        $al = [];
        foreach (Db::all('SELECT alias, club_id FROM club_aliases ORDER BY alias') as $r) $al[$r['club_id']][] = $r['alias'];
        $rows = Db::all('SELECT c.id, c.name, c.name_norm, (SELECT COUNT(*) FROM persons p WHERE p.club_id = c.id) AS persons,
            (SELECT COUNT(*) FROM entries e JOIN persons p ON p.id = e.person_id WHERE p.club_id = c.id) AS entries FROM clubs c');
        $not = [];
        foreach (Db::all('SELECT a, b FROM club_not_same') as $x) $not[$x['a'] . '|' . $x['b']] = true;
        $n = count($rows);
        foreach ($rows as &$r) { $r['key'] = self::clubKey((string)$r['name']); $r['nn'] = Clubs::norm((string)$r['name']); }
        unset($r);
        $parent = range(0, max(0, $n - 1));
        $find = function (int $i) use (&$parent, &$find): int { return $parent[$i] === $i ? $i : ($parent[$i] = $find($parent[$i])); };
        for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) {
            $ka = $rows[$i]['key']; $kb = $rows[$j]['key'];
            if ($ka === '' || $kb === '') continue;
            $len = min(strlen($ka), strlen($kb));
            $near = $ka === $kb || ($len >= 5 && levenshtein($ka, $kb) <= 1) || ($len >= 9 && levenshtein($ka, $kb) <= 2);
            if (!$near) continue;
            [$x, $y] = strcmp($rows[$i]['nn'], $rows[$j]['nn']) < 0 ? [$rows[$i]['nn'], $rows[$j]['nn']] : [$rows[$j]['nn'], $rows[$i]['nn']];
            if (isset($not["$x|$y"])) continue;
            $parent[$find($i)] = $find($j);
        }
        $g = [];
        for ($i = 0; $i < $n; $i++) $g[$find($i)][] = $i;
        $out = [];
        foreach ($g as $idx) {
            if (count($idx) < 2) continue;
            $items = array_map(fn($i) => ['id' => $rows[$i]['id'], 'name' => $rows[$i]['name'], 'persons' => (int)$rows[$i]['persons'], 'entries' => (int)$rows[$i]['entries'],
                'aliases' => $al[$rows[$i]['id']] ?? []], $idx);
            usort($items, fn($a, $b) => ($b['persons'] + $b['entries']) <=> ($a['persons'] + $a['entries']) ?: strcmp($a['name'], $b['name']));
            $out[] = ['items' => $items];
        }
        usort($out, fn($a, $b) => strcmp(Clubs::norm($a['items'][0]['name']), Clubs::norm($b['items'][0]['name'])));
        return $out;
    }

    /** Skupinu klubů označí „nejde o stejný klub“ (všechny dvojice normalizovaných názvů). */
    public static function clubsNotSame(array $names, string $by): void
    {
        $ns = array_values(array_unique(array_filter(array_map(fn($v) => Clubs::norm((string)$v), $names))));
        sort($ns);
        $now = time();
        for ($i = 0; $i < count($ns); $i++) for ($j = $i + 1; $j < count($ns); $j++)
            Db::exec('INSERT OR IGNORE INTO club_not_same (a, b, created_by, created_at) VALUES (?, ?, ?, ?)', [$ns[$i], $ns[$j], $by, $now]);
    }
}
