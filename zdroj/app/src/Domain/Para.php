<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;
use Sup\Core\I18n;

/**
 * Para (pravidla 0.21 Race\Para). Druh: „race“ = para závod s vlastním vyhodnocením, jinak kategorie ParaSup v běžných jízdách.
 *
 * Para závod: ParaSup jede jen v disciplínách para závodu (settings.para.discs ⊂ S, T, L; null = všechny konané). Sprint a technical =
 * časované jízdy (počet jízd = format.para_runs disciplíny), muži a ženy jedou společně (skupina rozjížděk „para“), pořadí zvlášť ženy a muži;
 * výsledný čas = součet jízd bez nejhorší × faktor třídy PD. Long distance = čas × faktor. Celkové pořadí para závodu = součet přepočtených
 * časů ze všech disciplín para závodu (aspoň 2), DNS = nefiguruje, chybí čas = bez umístění.
 *
 * Nastavení: settings.para (2.8.0) má přednost před převedeným settings.v1.para.
 */
final class Para
{
    public const DISCS = ['S', 'T', 'L'];
    public const CLASSES = ['PD1', 'PD2', 'PD3', 'PD4'];

    /** @return array{mode: string, discs: ?list<string>, factors: array<string, float>} */
    public static function cfg(array $settings): array
    {
        $p = (array)($settings['para'] ?? []);
        $v = (array)($settings['v1']['para'] ?? []);
        $mode = (string)($p['mode'] ?? $v['mode'] ?? '');
        $discs = array_key_exists('discs', $p) ? $p['discs'] : ($v['discs'] ?? null);
        $f = Ld::PD_FACTORS;
        foreach ([(array)($v['factors'] ?? []), (array)($p['factors'] ?? [])] as $src) foreach ($src as $k => $x) if (isset($f[$k]) && is_numeric($x) && $x > 0 && $x <= 1) $f[$k] = round((float)$x, 4);
        return ['mode' => $mode === 'race' ? 'race' : 'cat', 'discs' => is_array($discs) ? array_values(array_intersect(self::DISCS, $discs)) : null, 'factors' => $f];
    }

    public static function race(array $settings): bool { return self::cfg($settings)['mode'] === 'race'; }

    /** Disciplíny para závodu mezi konanými (kódy S, T, L). */
    public static function discs(array $settings, array $codes): array
    {
        if (!self::race($settings)) return [];
        $sel = self::cfg($settings)['discs'];
        return array_values(array_filter(self::DISCS, fn($d) => in_array($d, $codes, true) && ($sel === null || in_array($d, $sel, true))));
    }

    public static function codes(string $raceId): array
    {
        return array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$raceId]), 'code');
    }

    /** Faktor třídy PD (para závod), jinak 1. */
    public static function factor(array $settings, ?string $class): float
    {
        return self::race($settings) ? (self::cfg($settings)['factors'][$class ?? ''] ?? 1.0) : 1.0;
    }

    /**
     * Celkové pořadí para závodu po para kategoriích (ženy, muži). $events = Results::forRace()['events'] (para skupiny rozdělené podle kategorie,
     * řádky s 'val' = přepočtený čas v ms). null = para závod se nekoná nebo má méně než 2 disciplíny.
     */
    public static function overall(array $race, array $settings, array $events, array $people): ?array
    {
        $discs = self::discs($settings, array_column($events, 'code'));
        if (count($discs) < 2) return null;
        $cats = Db::all('SELECT id, name, name_en FROM categories WHERE race_id = ? AND para = 1 AND prone = 0 ORDER BY sort', [$race['id']]);
        $enrolled = [];
        foreach (Db::all('SELECT ee.entry_id, re.code FROM entry_events ee JOIN race_events re ON re.id = ee.event_id WHERE re.race_id = ?', [$race['id']]) as $x) $enrolled[$x['entry_id']][] = $x['code'];
        $by = []; $complete = [];
        foreach ($events as $ev) {
            if (!in_array($ev['code'], $discs, true)) continue;
            foreach ($ev['groups'] as $g) foreach ($g['rows'] as $r) {
                $by[$ev['code']][$r['id']] = $r;
                $complete[$ev['code']][$people[$r['id']]['cat_id'] ?? ''] = $g['complete'];
            }
        }
        $en = I18n::lang() === 'en';
        $groups = [];
        foreach ($cats as $cat) {
            $list = [];
            foreach ($people as $p) {
                if ($p['cat_id'] !== $cat['id'] || $p['cancelled'] || array_diff($discs, $enrolled[$p['id']] ?? [])) continue;
                $sum = 0; $missing = false; $dns = false; $parts = [];
                foreach ($discs as $d) {
                    $r = $by[$d][$p['id']] ?? null;
                    if ($r && $r['status'] === 'DNS') { $dns = true; break; }
                    $v = $r !== null && $r['rank'] !== null && !in_array($r['status'], ['DNF', 'DSQ'], true) ? ($r['val'] ?? null) : null;
                    if ($v === null) $missing = true; else $sum += $v;
                    $parts[] = $d . ' ' . ($r && in_array($r['status'], ['DNF', 'DSQ'], true) ? $r['status'] : ($v !== null ? Heats::fmt((int)$v) : '?'));
                }
                if ($dns) continue;
                $list[] = ['id' => $p['id'], 'sum' => $missing ? null : $sum, 'res' => implode(' · ', $parts) . ($missing ? '' : ' = ' . Heats::fmt($sum)), 'bib' => $p['bib'] ?? 9999];
            }
            if (!$list) continue;
            usort($list, fn($a, $b) => [$a['sum'] === null ? 1 : 0, $a['sum'] ?? 0, $a['bib']] <=> [$b['sum'] === null ? 1 : 0, $b['sum'] ?? 0, $b['bib']]);
            $rows = []; $rank = 0; $prev = null;
            foreach ($list as $i => $x) {
                if ($x['sum'] !== null && ($prev === null || $x['sum'] !== $prev)) $rank = $i + 1;
                if ($x['sum'] !== null) $prev = $x['sum'];
                $rows[] = ['id' => $x['id'], 'rank' => $x['sum'] !== null ? $rank : null, 'pos' => $x['sum'] !== null ? $rank : null, 'status' => '', 'res' => $x['res'],
                    'gap' => '', 'fin' => '', 'pts' => null, 'll' => false, 'val' => $x['sum']];
            }
            $groups[] = ['key' => $cat['id'], 'name' => $en && $cat['name_en'] ? $cat['name_en'] : $cat['name'],
                'complete' => !array_filter($discs, fn($d) => !($complete[$d][$cat['id']] ?? false)), 'rows' => $rows];
        }
        return ['discs' => $discs, 'groups' => $groups];
    }
}
