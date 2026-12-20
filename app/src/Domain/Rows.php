<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;
use Sup\Privacy\Privacy;

/** Řádky pro výstup API: převod typů (0/1 → bool) a filtr osobních údajů podle pohledu (Privacy). */
final class Rows
{
    private const BOOL = ['consent_publish', 'consent_gdpr', 'consent_photo', 'member', 'paid', 'external', 'para', 'prone', 'active'];

    public static function bools(array $r): array
    {
        foreach (self::BOOL as $k) if (array_key_exists($k, $r)) $r[$k] = (bool)$r[$k];
        return $r;
    }

    /** Osoba s názvem klubu (pohled organizer = pořadatel / správce). */
    public static function person(array $p, string $view = 'organizer', array $ctx = []): array
    {
        return self::bools(Privacy::view('person', $p, $view, $ctx));
    }

    /** Přihlášky závodu s osobou a disciplínami (kódy). @return list<array> */
    public static function entries(string $raceId, ?string $entryId = null, string $view = 'organizer'): array
    {
        $w = 'e.race_id = ?'; $p = [$raceId];
        if ($entryId) { $w .= ' AND e.id = ?'; $p[] = $entryId; }
        $rows = Db::all("SELECT e.* FROM entries e WHERE $w ORDER BY e.seq, e.id", $p);
        if (!$rows) return [];
        $ids = array_column($rows, 'id');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $ev = [];
        foreach (Db::all("SELECT ee.entry_id, re.code FROM entry_events ee JOIN race_events re ON re.id = ee.event_id WHERE ee.entry_id IN ($in) ORDER BY re.sort", $ids) as $r) $ev[$r['entry_id']][] = $r['code'];
        $pids = array_values(array_unique(array_column($rows, 'person_id')));
        $in2 = implode(',', array_fill(0, count($pids), '?'));
        $persons = [];
        foreach (Db::all("SELECT p.*, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id WHERE p.id IN ($in2)", $pids) as $r) $persons[$r['id']] = $r;
        $out = [];
        foreach ($rows as $r) {
            $e = self::bools(Privacy::view('entry', $r, $view));
            $e['events'] = $ev[$r['id']] ?? [];
            $e['person'] = self::person($persons[$r['person_id']], $view, ['entered' => true, 'consent' => (bool)$r['consent_publish']]);
            $out[] = $e;
        }
        return $out;
    }
}
