<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;

/**
 * Potvrzení výsledků z časomíry (2.8.17). Výsledky zapsané v administraci (zařízení „admin“, přihlášený uživatel) jsou potvrzené samy;
 * výsledky z mobilní časomíry čekají, až je zapisovatel potvrdí (událost confirm – rozjížďka: start_id, long distance: data.ids závodníků).
 * Veřejný web (PublicApi) počítá výsledky jen z potvrzených změn – změny po posledním potvrzení se vynechají, takže je vidět poslední
 * potvrzený stav. Platí, když je závod v přípravě, přihláškách nebo probíhá (od 2.9.68 v mírném režimu jen pro výsledky „K potvrzení“, viz strict);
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
        return in_array($race['status'], ['prep', 'reg', 'live'], true);
    }

    /**
     * 2.9.68: přísný režim (Nastavení → Výsledky → Všechny výsledky z časomíry vždy potvrzovat, results.confirm_all) = jako 2.8.17, každý zápis
     * z telefonu čeká na potvrzení. Jinak platí výsledek z telefonu hned (uložení rozjížďky, long distance) a čeká jen ten, který časoměřič uloží
     * „K potvrzení“ (událost result s data.hold – těsný dojezd, protest, jiné).
     */
    public static function strict(array $settings): bool
    {
        return !empty($settings['results']['confirm_all']);
    }

    public const HOLD = ['close', 'protest', 'other'];

    /** Rozjížďky čekající na potvrzení na žádost časoměřiče: start_id => [důvod, poznámka]. */
    public static function holds(array $ev): array
    {
        $out = [];
        foreach (self::events($ev) as $e) {
            if (!$e['start_id']) continue;
            $sid = (string)$e['start_id'];
            if ($e['type'] === 'result') {
                $d = json_decode((string)$e['data'], true) ?: [];
                if (!empty($d['hold']) && !self::admin($e)) $out[$sid] = [(string)$d['hold'], (string)($d['note'] ?? '')]; else unset($out[$sid]);
            } elseif ($e['type'] === 'confirm' || $e['type'] === 'hcancel') unset($out[$sid]);
        }
        return $out;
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
    private static function scan(array $events, array $chg, callable $targets, callable $confirms, ?callable $self = null): array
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
            $ok = self::admin($e) || ($self !== null && $self($e));
            foreach ($t as $x) { $last[$x] = $c; if ($ok) $conf[$x] = $c; }
        }
        $state = [];
        foreach ($last as $x => $c) $state[$x] = $c <= ($conf[$x] ?? 0) ? 'ok' : 'wait';
        $skip = [];
        foreach ($list as [$id, $c, $t]) foreach ($t as $x) if ($c > ($conf[$x] ?? 0)) { $skip[$id] = true; break; }
        return ['state' => $state, 'skip' => $skip];
    }

    /** Rozjížďky disciplíny: start_id => 'ok' | 'wait' (bez zápisu chybí). */
    public static function heats(array $ev, bool $strict = true): array
    {
        // mírný režim: uložení výsledku z telefonu (bez „K potvrzení“) a zrušení startu platí hned; klepání během jízdy počká na uložení
        $self = $strict ? null : function ($e) {
            if ($e['type'] === 'hcancel') return true;
            if ($e['type'] !== 'result') return false;
            return empty((json_decode((string)$e['data'], true) ?: [])['hold']);
        };
        return self::scan(self::events($ev), self::HEAT_CHG, fn($e) => $e['start_id'] ? [(string)$e['start_id']] : [], fn($e) => $e['start_id'] ? [(string)$e['start_id']] : [], $self);
    }

    /** Long distance: entrant_id => 'ok' | 'wait'; $outcome = výsledek zpracování (dojezd podle čísla → závodník). */
    public static function ld(array $ev, array $outcome, bool $strict = true): array
    {
        if (!$strict) return ['state' => [], 'skip' => []];   // mírný režim: dojezdy long distance z telefonu platí hned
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
            $st = self::strict($settings);
            return ($ev['kind'] ?? '') === 'heats' ? self::heats($ev, $st)['skip'] : ($st ? self::ld($ev, Ld::project($race, $ev, $settings)['outcome'])['skip'] : []);
        } finally { self::$public = true; }
    }
}
