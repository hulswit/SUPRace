<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Core\Db;

/**
 * Nasazení přihlášek z rankingu (jako 0.21 Entries::finalize): u přihlášek bez ručně zadaného nebo ručně vymazaného nasazení
 * se doplní pořadí ve skupině závodu (1, 2, 3 …) podle pozice v rankingu – do dne závodu dnešní ranking, potom zmrazený k datu závodu.
 * Čísla zadaná ručně se přeskočí. Skupina = kategorie přihlášky.
 */
final class Seeding
{
    /** @return int počet změněných přihlášek */
    public static function refresh(array $race): int
    {
        if ((int)($race['external'] ?? 0)) return 0;
        $rows = Db::all("SELECT e.id, e.person_id, e.category_id, e.seed, e.seed_src, e.seq, c.code AS cat, p.gender FROM entries e JOIN persons p ON p.id = e.person_id
            LEFT JOIN categories c ON c.id = e.category_id WHERE e.race_id = ? AND e.status <> 'cancelled'", [$race['id']]);
        if (!$rows) return 0;
        $gpos = []; $taken = [];
        foreach ($rows as $e) {
            $g = (string)$e['category_id'];
            if (in_array($e['seed_src'], ['manual', 'cleared'], true)) { if ($e['seed'] !== null) $taken[$g][(int)$e['seed']] = true; continue; }
            $p = Ranking::position($e['person_id'], (string)$e['cat'], (string)$e['gender'], $race, false);
            if ($p !== null) $gpos[$g][$e['id']] = [$p, (int)$e['seq']];
        }
        $rel = [];
        foreach ($gpos as $g => $list) {
            uasort($list, fn($a, $b) => $a <=> $b);
            $n = 0;
            foreach (array_keys($list) as $id) { do { $n++; } while (isset($taken[$g][$n])); $rel[$id] = $n; }
        }
        $chg = 0;
        foreach ($rows as $e) {
            if (in_array($e['seed_src'], ['manual', 'cleared'], true)) continue;
            $pos = $rel[$e['id']] ?? null;
            $src = $pos === null ? '' : 'rank';
            if (($e['seed'] === null ? null : (int)$e['seed']) === $pos && $e['seed_src'] === $src) continue;
            Db::update('entries', ['seed' => $pos, 'seed_src' => $src], 'id = ?', [$e['id']]);
            $chg++;
        }
        return $chg;
    }

    /** Přepočet nasazení nadcházejících závodů v aplikaci (po změně rankingu). */
    public static function upcoming(): void
    {
        foreach (Db::all("SELECT * FROM races WHERE external = 0 AND status NOT IN ('done', 'archive') AND date_from >= ?", [date('Y-m-d')]) as $race) self::refresh($race);
    }
}
