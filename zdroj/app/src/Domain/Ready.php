<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;

/**
 * 2.9.89: připravenost ke startu – podmínky závodu (settings.ready: bib, paid, present; nový závod vše zapnuto, dosavadní závody vypnuto).
 * Připravený = má číslo, zaplaceno (startovné 0 se počítá jako zaplacené) a je prezentován. Nasazení rozjížděk bere jen připravené
 * (pořadatel může „Nasadit i tak“); long distance a časomíra nepřipravené jen označí.
 */
final class Ready
{
    public const KEYS = ['bib', 'paid', 'present'];

    /** @return array{bib: bool, paid: bool, present: bool} */
    public static function cfg(array $settings): array
    {
        $r = is_array($settings['ready'] ?? null) ? $settings['ready'] : [];
        return ['bib' => !empty($r['bib']), 'paid' => !empty($r['paid']), 'present' => !empty($r['present'])];
    }

    public static function on(array $cfg): bool { return $cfg['bib'] || $cfg['paid'] || $cfg['present']; }

    /** Co chybí přihlášce (řádek z Rows::entries v pohledu pořadatele): list z 'bib' | 'paid' | 'present'. */
    public static function missing(array $cfg, array $e): array
    {
        if (($e['status'] ?? '') === 'cancelled') return [];
        $m = [];
        if ($cfg['bib'] && ($e['bib'] ?? null) === null) $m[] = 'bib';
        if ($cfg['paid'] && empty($e['paid']) && (($e['fee']['amount'] ?? 0) > 0 || !empty($e['fee']['missing']))) $m[] = 'paid';
        if ($cfg['present'] && empty($e['present_at'])) $m[] = 'present';
        return $m;
    }

    /** Nepřipravení v závodě: entry id => co chybí (jen když jsou podmínky zapnuté). */
    public static function map(string $raceId): array
    {
        $cfg = self::cfg(json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$raceId]), true) ?: []);
        if (!self::on($cfg)) return [];
        $out = [];
        foreach (Rows::entries($raceId) as $e) if ($m = self::missing($cfg, $e)) $out[$e['id']] = $m;
        return $out;
    }
}
