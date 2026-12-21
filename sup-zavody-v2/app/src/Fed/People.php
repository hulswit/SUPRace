<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Core\Config;
use Sup\Core\Db;

/**
 * Osoby pro seriály a ranking: údaje z karty osoby (jméno, klub, stát, ročník, členské číslo) a kanonická osoba
 * (ruční spojení dvou záznamů téhož závodníka – fed_links).
 */
final class People
{
    private static ?array $all = null;
    private static ?array $links = null;

    public static function reset(): void { self::$all = null; self::$links = null; }

    /** Výchozí stát federace. */
    public static function nat(): string { return (string)(Config::get('fed', [])['nat'] ?? 'CZE') ?: 'CZE'; }

    /** @return array<string, array{name: string, first: string, last: string, club: string, nat: string, year: ?int, member: string, gender: string, pub: bool}> */
    public static function all(): array
    {
        if (self::$all !== null) return self::$all;
        self::$all = [];
        foreach (Db::all('SELECT p.id, p.first_name, p.last_name, p.birth_year, p.nation, p.member_no, p.gender, p.consent_publish, c.name AS club
            FROM persons p LEFT JOIN clubs c ON c.id = p.club_id') as $p)
            self::$all[$p['id']] = ['name' => trim($p['first_name'] . ' ' . $p['last_name']), 'first' => $p['first_name'], 'last' => $p['last_name'], 'club' => (string)$p['club'],
                'nat' => (string)$p['nation'], 'year' => $p['birth_year'] !== null ? (int)$p['birth_year'] : null, 'member' => (string)$p['member_no'],
                'gender' => $p['gender'], 'pub' => (int)$p['consent_publish'] === 1];
        return self::$all;
    }

    public static function get(string $id): ?array { return self::all()[$id] ?? null; }

    /** Jméno pro zobrazení „Příjmení Jméno“ (2.7.2 – všude stejně); bez osoby náhradní text. */
    public static function label(?string $id, ?string $fallback): ?string
    {
        if ($fallback === null) return null;
        $p = $id !== null ? self::get($id) : null;
        return $p ? trim($p['last'] . ' ' . $p['first']) : $fallback;
    }

    /** Kanonická osoba (union-find přes ruční spojení). */
    public static function canon(): \Closure
    {
        if (self::$links === null) {
            $parent = [];
            $find = function (string $k) use (&$parent): string { while (isset($parent[$k]) && $parent[$k] !== $k) $k = $parent[$k]; return $k; };
            foreach (Db::all('SELECT person_id, link_to FROM fed_links ORDER BY created_at, person_id') as $l) {
                $a = $find($l['link_to']); $b = $find($l['person_id']);
                if ($a !== $b) $parent[$b] = $a;
            }
            self::$links = $parent;
        }
        $parent = self::$links;
        return function (string $k) use ($parent): string { while (isset($parent[$k]) && $parent[$k] !== $k) $k = $parent[$k]; return $k; };
    }

    public static function sig(): string
    {
        return md5(json_encode([Db::one('SELECT COUNT(*) n, COALESCE(MAX(updated_at), 0) u FROM persons'), Db::one('SELECT COUNT(*) n, COALESCE(MAX(created_at), 0) m FROM fed_links')]));
    }
}
