<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;
use Sup\Core\Ulid;

/** Kluby: hledání podle názvu i aliasů (bez diakritiky a velikosti písmen), založení nového. */
final class Clubs
{
    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        static $t = false;
        if ($t === false) $t = class_exists(\Transliterator::class) ? \Transliterator::create('Any-Latin; Latin-ASCII') : null;
        $s = $t ? (string)$t->transliterate($s) : (string)iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
        return trim((string)preg_replace('/\s+/', ' ', (string)$s));
    }

    /** Hodnoty, které znamenají „bez klubu“. */
    public static function isNone(string $name): bool
    {
        return in_array(self::norm($name), ['', 'bez oddilu', 'bez klubu', 'n a', 'na', 'o', 'x', 'nic', 'zadny', 'neni', 'none', 'no club', 'individual'], true);
    }

    /** Země klubu podle nejčastější národnosti členů. */
    public static function fixCountries(): void
    {
        $done = [];
        foreach (Db::all("SELECT club_id, nation, COUNT(*) n FROM persons WHERE club_id IS NOT NULL AND nation <> '' GROUP BY club_id, nation ORDER BY club_id, n DESC") as $r) {
            if (isset($done[$r['club_id']])) continue;
            $done[$r['club_id']] = true;
            Db::exec('UPDATE clubs SET country = ? WHERE id = ?', [$r['nation'], $r['club_id']]);
        }
    }

    public static function find(string $name): ?string
    {
        $n = self::norm($name);
        if ($n === '') return null;
        return Db::val('SELECT id FROM clubs WHERE name_norm = ?', [$n])
            ?? Db::val('SELECT club_id FROM club_aliases WHERE alias = ?', [$n]);
    }

    /** Najde klub podle názvu nebo aliasu, jinak založí nový. Prázdný název = null. */
    public static function ensure(string $name, string $country = '', ?int $at = null): ?string
    {
        $name = trim($name);
        if (self::isNone($name)) return null;
        $id = self::find($name);
        if ($id) return $id;
        $at ??= time();
        $id = Ulid::new($at * 1000);
        Db::insert('clubs', ['id' => $id, 'name' => $name, 'name_norm' => self::norm($name), 'short' => null, 'country' => $country ?: \Sup\Fed\People::nat(), 'created_at' => $at, 'updated_at' => $at]);
        return $id;
    }
}
