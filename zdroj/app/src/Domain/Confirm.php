<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;

/**
 * Potvrzení výsledků z časomíry (2.8.17). Výsledky zapsané v administraci (zařízení „admin“, přihlášený uživatel) jsou potvrzené samy;
 * výsledky z mobilní časomíry čekají, až je zapisovatel potvrdí (událost confirm – rozjížďka: start_id, long distance: data.ids závodníků).
 * Veřejný web (PublicApi) počítá výsledky jen z potvrzených změn – změny po posledním potvrzení se vynechají, takže je vidět poslední
 * potvrzený stav. Platí, když je zapnuté nastavení results.confirm (výchozí ano) a závod je v přípravě, přihláškách nebo probíhá;
 * proběhlé a archivované závody se zveřejňují celé (dřívější závody bez potvrzení se tak nemění). Štafeta se nepotvrzuje.
 */
final class Confirm
{
    /** Počítá se veřejný pohled (nastaví PublicApi::data). */
    public static bool $public = false;
    public const HEAT_CHG = ['tap', 'hstatus', 'result', 'hcancel'];
    public const LD_CHG = ['finish', 'assign', 'time', 'status', 'penalty', 'swap'];

    public static function on(array $race, array $settings): bool
    {
        return ($settings['results']['confirm'] ?? true) !== false && in_array($race['status'], ['prep', 'reg', 'live'], true);
    }

    private static function events(array $ev): array
    {
        return Db::all("SELECT e.id, e.type, e.start_id, e.entrant_id, e.data, e.cursor, e.actor, d.name AS dname, pn.kind AS pkind FROM events e LEFT JOIN devices d ON d.id = e.device_id
            LEFT JOIN pins pn ON e.actor = 'p:' || pn.id
            WHERE e.event_id = ? ORDER BY e.cursor", [$ev['id']]);
    }

    /** Zápis v administraci = potvrzený (zařízení administrace a přihlášený uživatel nebo PIN správy závodu – 2.9.46; ne PIN časomíry). */
    private static function admin(array $e): bool
    {
        return $e['dname'] === 'admin' && (str_starts_with((string)$e['actor'], 'u:') || ($e['pkind'] ?? '') === 'manage');
    }

    /**
     * Stav potvrzení podle cíle změn. $targets(e) vrací cíle změnové události (start nebo závodníci), $confirms(e) cíle potvrzení.
     * @return array{state: array<string, string>, skip: array<string, true>} state: 'ok' | 'wait'; skip = ID změn po posledním potvrzení
     */
    private static function scan(array $events, array $chg, callable $targets, callable $confirms): array
    {
        $tg = []; $last = []; $conf = []; $list = [];
        foreach ($events as $e) {
            $c = (int)$e['cursor'];
            if ($e['type'] === 'confirm') { foreach ($confirms($e) as $t) $conf[$t] = $c; continue; }
            $t = [];
            if (in_array($e['type'], $chg, true)) $t = $targets($e);
            elseif ($e['type'] === 'void') { $ref = (string)((json_decode((string)$e['data'], true) ?: [])['ref'] ?? ''); $t = $tg[$ref] ?? []; }
            if (!$t) continue;
            $tg[$e['id']] = $t;
            $list[] = [$e['id'], $c, $t];
            foreach ($t as $x) { $last[$x] = $c; if (self::admin($e)) $conf[$x] = $c; }
        }
        $state = [];
        foreach ($last as $x => $c) $state[$x] = $c <= ($conf[$x] ?? 0) ? 'ok' : 'wait';
        $skip = [];
        foreach ($list as [$id, $c, $t]) foreach ($t as $x) if ($c > ($conf[$x] ?? 0)) { $skip[$id] = true; break; }
        return ['state' => $state, 'skip' => $skip];
    }

    /** Rozjížďky disciplíny: start_id => 'ok' | 'wait' (bez zápisu chybí). */
    public static function heats(array $ev): array
    {
        return self::scan(self::events($ev), self::HEAT_CHG, fn($e) => $e['start_id'] ? [(string)$e['start_id']] : [], fn($e) => $e['start_id'] ? [(string)$e['start_id']] : []);
    }

    /** Long distance: entrant_id => 'ok' | 'wait'; $outcome = výsledek zpracování (dojezd podle čísla → závodník). */
    public static function ld(array $ev, array $outcome): array
    {
        return self::scan(self::events($ev), self::LD_CHG, function ($e) use ($outcome) {
            if ($e['type'] === 'swap') { $d = json_decode((string)$e['data'], true) ?: []; return array_values(array_filter([(string)($d['a'] ?? ''), (string)($d['b'] ?? '')])); }
            if ($e['type'] === 'finish') { $x = $outcome[$e['id']]['entrant'] ?? $e['entrant_id']; return $x ? [(string)$x] : []; }
            return $e['entrant_id'] ? [(string)$e['entrant_id']] : [];
        }, fn($e) => array_map('strval', (array)((json_decode((string)$e['data'], true) ?: [])['ids'] ?? [])));
    }

    /** ID událostí, které veřejný pohled vynechá (jen když se počítá veřejný pohled a potvrzování platí). */
    public static function skip(array $race, array $ev, array $settings): array
    {
        if (!self::$public || !self::on($race, $settings) || ($ev['kind'] ?? '') === 'relay') return [];
        self::$public = false;
        try {
            return ($ev['kind'] ?? '') === 'heats' ? self::heats($ev)['skip'] : self::ld($ev, Ld::project($race, $ev, $settings)['outcome'])['skip'];
        } finally { self::$public = true; }
    }
}
