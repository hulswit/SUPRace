<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;
use Sup\Core\Ulid;

/** Závod: adresa (slug), struktura podle šablony (disciplíny, kategorie, sady čísel), stav. */
final class Races
{
    public const STATUSES = ['prep', 'reg', 'live', 'done', 'archive'];

    /**
     * Rok závodu pro věk (2.9.62, jako 0.21 „Rok závodu (pro věk)“): settings.year, jinak rok začátku závodu.
     * Věk = rok závodu − rok narození (kategorie Děti, podkategorie, startovné, štafeta).
     */
    public static function year(array $race): int
    {
        $s = array_key_exists('settings', $race) ? $race['settings'] : (isset($race['id']) ? Db::val('SELECT settings FROM races WHERE id = ?', [$race['id']]) : null);
        if (is_string($s)) $s = json_decode($s, true) ?: [];
        $y = (int)(((array)$s)['year'] ?? 0);
        return $y >= 2000 && $y <= 2100 ? $y : (int)substr((string)($race['date_from'] ?? date('Y')), 0, 4);
    }

    public static function slug(string $name, string $date, ?string $exceptId = null): string
    {
        $base = trim(str_replace(' ', '-', Clubs::norm($name)), '-') ?: 'zavod';
        $year = substr($date, 0, 4);
        if ($year !== '' && !str_ends_with($base, $year)) $base .= '-' . $year;
        $base = substr($base, 0, 70);
        $slug = $base; $i = 2;
        while (Db::val('SELECT 1 FROM races WHERE slug = ? AND id IS NOT ?', [$slug, $exceptId])) $slug = $base . '-' . $i++;
        return $slug;
    }

    /**
     * 2.9.88: výchozí nastavení nově založené disciplíny (nový závod / přidaná disciplína v administraci; převod z 0.21 ne):
     * sprint formát B bez měření času, technical formát A bez měření času; long distance vlny viz LD_WAVES.
     */
    /** 2.9.92: výchozí údaje správce osobních údajů nového závodu (Přihlášky a startovné → GDPR). */
    public const GDPR_DEFAULTS = ['term' => '5 let', 'policy' => 'na vývěsce u registrace a na webu pořadatele'];

    public const NEW_FORMATS = ['S' => ['format' => 'B', 'timed' => false], 'T' => ['format' => 'A', 'timed' => false]];
    /** Testy starších funkcí zakládají závody se starými výchozími hodnotami (měřené rozjížďky, long v jedné vlně): SUP_OLD_DEFAULTS=1. */
    public static function newDefaults(): bool { return getenv('SUP_OLD_DEFAULTS') !== '1'; }

    /** 2.9.88: výchozí vlny long distance – Open muži 1, Open ženy 2, všichni ostatní 3. */
    public static function ldWaves(string $raceId): array
    {
        $w = [];
        foreach (Db::all('SELECT id, code, gender FROM categories WHERE race_id = ?', [$raceId]) as $c)
            $w[$c['id']] = $c['code'] === 'Open' && $c['gender'] === 'M' ? 1 : ($c['code'] === 'Open' && $c['gender'] === 'F' ? 2 : 3);
        return $w;
    }

    /**
     * Doplní disciplíny podle kódů (chybějící založí, nadbytečné bez přihlášek a startů smaže) a při prvním volání
     * kategorie a sady čísel podle šablony. @param list<string> $codes
     * $defaults (2.9.88) = nově založené disciplíny dostanou výchozí nastavení (NEW_FORMATS, vlny long distance).
     */
    public static function setup(string $raceId, array $codes, array $formats = [], bool $defaults = false): void
    {
        $have = array_column(Db::all('SELECT id, code FROM race_events WHERE race_id = ?', [$raceId]), 'id', 'code');
        $newL = null;
        foreach ($codes as $code) {
            if (isset($have[$code]) || !isset(Template::EVENTS[$code])) continue;
            [$kind, $name, $en, $sort] = Template::EVENTS[$code];
            $defaults = $defaults && self::newDefaults();
            $f = $formats[$code] ?? ($defaults ? (self::NEW_FORMATS[$code] ?? null) : null);
            $id = Ulid::new();
            Db::insert('race_events', ['id' => $id, 'race_id' => $raceId, 'code' => $code, 'kind' => $kind, 'name' => $name, 'name_en' => $en,
                'sort' => $sort, 'format' => json_encode($f ?? new \stdClass(), JSON_UNESCAPED_UNICODE)]);
            if ($code === 'L' && $defaults && !isset($formats['L'])) $newL = $id;
        }
        foreach ($have as $code => $id) {
            if (in_array($code, $codes, true)) continue;
            $used = Db::val('SELECT 1 FROM entry_events WHERE event_id = ? UNION SELECT 1 FROM starts WHERE event_id = ? UNION SELECT 1 FROM teams WHERE event_id = ?', [$id, $id, $id]);
            if (!$used) Db::exec('DELETE FROM race_events WHERE id = ?', [$id]);
        }
        if (!Db::val('SELECT 1 FROM categories WHERE race_id = ?', [$raceId])) self::templateCategories($raceId);
        if ($newL) Db::update('race_events', ['format' => json_encode(['waves' => self::ldWaves($raceId)], JSON_UNESCAPED_UNICODE)], 'id = ?', [$newL]);
    }

    private static function templateCategories(string $raceId): void
    {
        $sets = [];
        foreach (Template::NUMBER_SETS as $name => [$en, $color, $sort]) {
            $sets[$name] = Ulid::new();
            Db::insert('start_groups', ['id' => $sets[$name], 'race_id' => $raceId, 'name' => $name, 'name_en' => $en, 'color' => $color, 'sort' => $sort]);
        }
        foreach (Template::CATEGORIES as $i => [$code, $g, $name, $en, $amin, $amax, $para, $prone, $set]) {
            Db::insert('categories', ['id' => Ulid::new(), 'race_id' => $raceId, 'code' => $code, 'name' => $name, 'name_en' => $en, 'gender' => $g,
                'age_min' => $amin, 'age_max' => $amax, 'para' => $para, 'prone' => $prone, 'group_id' => $set ? $sets[$set] : null, 'sort' => $i + 1]);
        }
    }

    /** Kategorie závodu podle kódu a pohlaví (např. Open + M). */
    public static function category(string $raceId, string $code, string $gender): ?array
    {
        return Db::one('SELECT * FROM categories WHERE race_id = ? AND code = ? AND gender = ? AND prone = 0', [$raceId, $code, $gender]);
    }
}
