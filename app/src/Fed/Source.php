<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Core\Db;
use Sup\Domain\Results;

/**
 * Výsledky závodu pro seriály a ranking: závod v aplikaci (konečné skupiny z výpočtu výsledků) i závod mimo aplikaci (importované výsledky).
 * Skupiny se jmenují jako v 0.21 („Open – Muži“, „Děti – Dívky“, „Prone – Ženy“, „ParaSup – Muži“); osoba = person_id.
 */
final class Source
{
    public const DISCS = ['S' => 'Sprint', 'T' => 'Technical race', 'L' => 'Long distance', 'PS' => 'Prone Sprint', 'PT' => 'Prone Technical', 'PL' => 'Prone Long'];
    public const DISC_EN = ['S' => 'Sprint', 'T' => 'Technical race', 'L' => 'Long distance', 'PS' => 'Prone Sprint', 'PT' => 'Prone Technical', 'PL' => 'Prone Long'];
    public const PRONE = ['PS', 'PT', 'PL'];
    public const CATEGORIES = ['Děti', 'Open', 'Sport', 'ParaSup'];

    public static function isProne(string $d): bool { return in_array($d, self::PRONE, true); }

    /** Skupina z kategorie a pohlaví (0.21 Domain::group). */
    public static function group(string $cat, string $gender): string
    {
        if ($cat === 'Prone' && in_array($gender, ['M', 'F'], true)) return 'Prone – ' . ($gender === 'M' ? 'Muži' : 'Ženy');
        if (!in_array($cat, self::CATEGORIES, true) || !in_array($gender, ['M', 'F'], true)) return '';
        if ($cat === 'Děti') return $cat . ' – ' . ($gender === 'M' ? 'Chlapci' : 'Dívky');
        return $cat . ' – ' . ($gender === 'M' ? 'Muži' : 'Ženy');
    }

    /** Všechny skupiny v pořadí výpisu (ženy před muži, prone na konci). */
    public static function groups(): array
    {
        $out = [];
        foreach (self::CATEGORIES as $c) foreach (['F', 'M'] as $g) $out[] = self::group($c, $g);
        return array_merge($out, ['Prone – Ženy', 'Prone – Muži']);
    }

    public static function isParaRace(array $race): bool
    {
        $s = is_array($race['settings'] ?? null) ? $race['settings'] : (json_decode((string)($race['settings'] ?? '{}'), true) ?: []);
        return (($s['v1']['para']['mode'] ?? ($s['para']['mode'] ?? '')) === 'race');
    }

    private static array $mem = [];
    public static function reset(): void { self::$mem = []; }

    /**
     * Výsledky závodu: [disc => [skupina => [{place, status, pid, pub}]]] a stav disciplín (průběžné skupiny se vynechají).
     * place 0 = bez umístění (DNF / DSQ / DNS).
     * @return array{0: array, 1: array<string,string>}
     */
    public static function results(array $race): array
    {
        $rid = $race['id'];
        $k = $rid . '|' . ($race['rev'] ?? '') . '|' . ($race['updated_at'] ?? '');
        if (isset(self::$mem[$k])) return self::$mem[$k];
        $out = []; $st = [];
        if ((int)($race['external'] ?? 0)) {
            foreach (Db::all('SELECT * FROM ext_results WHERE race_id = ? ORDER BY seq, id', [$rid]) as $x) {
                $g = self::group($x['cat'], $x['gender']);
                if ($g === '' || !$x['person_id']) continue;
                $out[$x['disc']][$g][] = ['place' => (int)$x['place'], 'status' => (string)$x['status'], 'pid' => $x['person_id'], 'pub' => (int)$x['pub'] === 1];
            }
            return self::$mem[$k] = [$out, $st];
        }
        $full = Db::one('SELECT * FROM races WHERE id = ?', [$rid]) ?? $race;
        $people = Results::people($full, 'organizer');
        $pid = [];
        foreach (Db::all('SELECT id, person_id, consent_publish FROM entries WHERE race_id = ?', [$rid]) as $e) $pid[$e['id']] = [$e['person_id'], (int)$e['consent_publish'] === 1];
        $res = Results::forRace($full, $people);
        foreach ($res['events'] as $ev) {
            $d = $ev['code'];
            if (!isset(self::DISCS[$d])) continue;
            foreach ($ev['groups'] as $g) {
                if (!$g['complete']) { if (($st[$d] ?? '') !== 'ok') $st[$d] = 'průběžné'; continue; }
                foreach ($g['rows'] as $r) {
                    $p = $pid[$r['id']] ?? null;
                    if (!$p) continue;
                    $bad = in_array($r['status'], ['DNF', 'DSQ', 'DNS'], true);
                    $out[$d][$g['name']][] = ['place' => !$bad && $r['rank'] !== null ? (int)$r['rank'] : 0, 'status' => (string)$r['status'], 'pid' => $p[0], 'pub' => $p[1]];
                }
            }
        }
        return self::$mem[$k] = [$out, $st];
    }

    /** Otisk dat závodu, na kterých závisí body (verze závodu, výsledky mimo aplikaci). */
    public static function rev(array $race): string
    {
        if ((int)($race['external'] ?? 0)) return (string)Db::val('SELECT COUNT(*) || \'-\' || COALESCE(MAX(id), \'\') FROM ext_results WHERE race_id = ?', [$race['id']]);
        return (string)Db::val('SELECT rev FROM races WHERE id = ?', [$race['id']]);
    }
}
