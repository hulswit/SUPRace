<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;

/**
 * Startovní čísla (2.9.65, jako 0.21 „stálá startovní čísla“ + vlastní rozsahy).
 *
 * Režim závodu (settings.bibs.mode):
 *  - fed (výchozí) – čísla federace: každá sada čísel se čísluje od 1 (čísla se v různých sadách opakují). Závodník se stálým číslem
 *    (persons.perm_kids / perm_open / perm_sport podle kategorie) ho dostane, stálá čísla ostatních se nikomu jinému nepřidělí.
 *    Volba přihlášky „jiné číslo pro tento závod“ (entries.perm_off) – dostane jiné, jeho stálé zůstane volné (rezervované).
 *  - own – vlastní čísla: stálá čísla se nepoužívají, každá sada má rozsah od–do (prázdné od = 1, prázdné do = bez omezení);
 *    sady bez rozsahu se číslují od 1 jako dosud.
 * Kontrola: číslo mimo rozsah sady, stálé číslo jiného závodníka, majitel stálého čísla s jiným číslem – jen upozornění (bib_warn),
 * cizí stálé číslo při uložení přihlášky je chyba.
 */
final class Bibs
{
    /** Kód kategorie → druh stálého čísla (Sport i ParaSup jako v 0.21). */
    public const PERM = ['Děti' => 'perm_kids', 'Open' => 'perm_open', 'Sport' => 'perm_sport', 'ParaSup' => 'perm_sport'];

    /** @return array{mode: 'fed'|'own', ranges: array<string, array{from: ?int, to: ?int}>} */
    public static function cfg(array $settings): array
    {
        $b = is_array($settings['bibs'] ?? null) ? $settings['bibs'] : [];
        $ranges = [];
        foreach ((array)($b['ranges'] ?? []) as $gid => $r) {
            $from = isset($r['from']) && $r['from'] !== null && $r['from'] !== '' ? (int)$r['from'] : null;
            $to = isset($r['to']) && $r['to'] !== null && $r['to'] !== '' ? (int)$r['to'] : null;
            if ($from !== null || $to !== null) $ranges[(string)$gid] = ['from' => $from, 'to' => $to];
        }
        return ['mode' => ($b['mode'] ?? 'fed') === 'own' ? 'own' : 'fed', 'ranges' => $ranges];
    }

    public static function cfgOf(string $raceId): array
    {
        return self::cfg(json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$raceId]), true) ?: []);
    }

    /** Stálé číslo osoby pro kategorii (kód); null = nemá. */
    public static function permFor(array $person, string $code): ?int
    {
        $f = self::PERM[$code] ?? '';
        return $f !== '' && ($person[$f] ?? null) !== null && $person[$f] !== '' ? (int)$person[$f] : null;
    }

    /** Rozsah sady v režimu own: [od, do|null]. */
    public static function range(array $cfg, ?string $groupId): array
    {
        $r = $groupId !== null ? ($cfg['ranges'][$groupId] ?? null) : null;
        return [max(1, (int)($r['from'] ?? 1)), $r['to'] ?? null];
    }

    /**
     * Rezervovaná stálá čísla závodu (režim fed): sada => číslo => [person_id, jméno].
     * Sada podle kategorií závodu: Děti a Open podle pohlaví (osoba bez pohlaví do obou), Sport a ParaSup společně.
     * @return array<string, array<int, array{0: string, 1: string}>>
     */
    public static function reserved(string $raceId): array
    {
        $cats = Db::all('SELECT code, gender, group_id FROM categories WHERE race_id = ? AND group_id IS NOT NULL', [$raceId]);
        if (!$cats) return [];
        $out = [];
        foreach (Db::all('SELECT id, first_name, last_name, gender, perm_kids, perm_open, perm_sport FROM persons WHERE perm_kids IS NOT NULL OR perm_open IS NOT NULL OR perm_sport IS NOT NULL') as $p) {
            $who = trim($p['last_name'] . ' ' . $p['first_name']);
            foreach ($cats as $c) {
                $n = self::permFor($p, $c['code']);
                if ($n === null) continue;
                if ($c['gender'] && $p['gender'] !== 'X' && $c['gender'] !== $p['gender']) continue;
                $out[$c['group_id']][$n] ??= [$p['id'], $who];
            }
        }
        return $out;
    }

    /**
     * Doplní přihláškám perm_no (stálé číslo z evidence pro kategorii) a bib_warn (upozornění na neplatné číslo).
     * @param list<array> $rows řádky z Rows::entries (person s perm_*)
     */
    public static function annotate(string $raceId, array $rows): array
    {
        if (!$rows) return $rows;
        $cfg = self::cfgOf($raceId);
        $codes = array_column(Db::all('SELECT id, code FROM categories WHERE race_id = ?', [$raceId]), 'code', 'id');
        $res = $cfg['mode'] === 'fed' ? self::reserved($raceId) : [];
        foreach ($rows as &$e) {
            $code = $codes[$e['category_id'] ?? ''] ?? null;
            $perm = $cfg['mode'] === 'fed' ? ($code === null ? null : self::permFor($e['person'] ?? [], $code)) : null;
            $e['perm_no'] = $perm;
            $e['perm_off'] = (bool)($e['perm_off'] ?? false);
            $e['bib_warn'] = ($e['status'] ?? '') === 'cancelled' ? '' : self::warn($cfg, $res, $e, $perm);
        }
        return $rows;
    }

    /** Text upozornění na neplatné číslo přihlášky ('' = v pořádku). */
    public static function warn(array $cfg, array $res, array $e, ?int $perm): string
    {
        $bib = $e['bib'] ?? null;
        $gid = $e['group_id'] ?? null;
        if ($bib === null || $gid === null) return '';   // bez čísla hlídá dlaždice „bez čísla“
        $bib = (int)$bib;
        if ($cfg['mode'] === 'own') {
            [$from, $to] = self::range($cfg, $gid);
            if ($bib < $from || ($to !== null && $bib > $to)) return \Sup\Core\I18n::t('bib.w_range', ['n' => $bib, 'r' => $from . '–' . ($to ?? '…')]);
            return '';
        }
        $pid = $e['person_id'] ?? '';
        if ($perm !== null && !($e['perm_off'] ?? false) && $bib !== $perm) return \Sup\Core\I18n::t('bib.w_perm', ['n' => $perm]);
        $own = $res[$gid][$bib] ?? null;
        if ($own && $own[0] !== $pid) return \Sup\Core\I18n::t('bib.w_res', ['n' => $bib, 'who' => $own[1]]);
        if ($own && $own[0] === $pid && ($e['perm_off'] ?? false)) return \Sup\Core\I18n::t('bib.w_off', ['n' => $bib]);
        return '';
    }

    /**
     * Kontrola čísla při uložení přihlášky (režim fed): cizí stálé číslo je chyba. Vrací text chyby nebo ''.
     */
    public static function saveError(string $raceId, string $personId, ?string $groupId, ?int $bib, bool $permOff): string
    {
        if ($bib === null || $groupId === null) return '';
        $cfg = self::cfgOf($raceId);
        if ($cfg['mode'] !== 'fed') return '';
        $own = self::reserved($raceId)[$groupId][$bib] ?? null;
        if (!$own) return '';
        if ($own[0] !== $personId) return \Sup\Core\I18n::t('bib.e_res', ['n' => $bib, 'who' => $own[1]]);
        if ($permOff) return \Sup\Core\I18n::t('bib.e_off', ['n' => $bib]);
        return '';
    }

    /**
     * Číslo pro novou přihlášku bez čísla: v režimu fed stálé číslo majitele (když není obsazené). null = nechat bez čísla.
     */
    public static function autoPerm(string $raceId, string $personId, string $categoryId, bool $permOff = false): ?int
    {
        if ($permOff || self::cfgOf($raceId)['mode'] !== 'fed') return null;
        $c = Db::one('SELECT code, group_id FROM categories WHERE id = ? AND race_id = ?', [$categoryId, $raceId]);
        if (!$c || !$c['group_id']) return null;
        $p = Db::one('SELECT perm_kids, perm_open, perm_sport FROM persons WHERE id = ?', [$personId]);
        $n = $p ? self::permFor($p, $c['code']) : null;
        if ($n === null) return null;
        $taken = Db::val("SELECT 1 FROM entries WHERE race_id = ? AND group_id = ? AND bib = ? AND status <> 'cancelled' AND person_id <> ?", [$raceId, $c['group_id'], $n, $personId]);
        return $taken ? null : $n;
    }

    /**
     * 2.9.87: přihláška bez čísla (i z online přihlášky, klubu, hromadně) dostane stálé číslo majitele – režim fed, když není obsazené
     * a nejde o „jiné číslo pro tento závod“. Vrací přidělené číslo nebo null.
     */
    public static function fillPerm(string $raceId, string $entryId): ?int
    {
        $e = Db::one("SELECT person_id, category_id, bib, perm_off, status FROM entries WHERE id = ? AND race_id = ?", [$entryId, $raceId]);
        if (!$e || $e['bib'] !== null || (int)$e['perm_off'] || $e['status'] === 'cancelled' || !$e['category_id']) return null;
        $n = self::autoPerm($raceId, $e['person_id'], $e['category_id']);
        if ($n !== null) Db::update('entries', ['bib' => $n, 'updated_at' => time()], 'id = ?', [$entryId]);
        return $n;
    }

    /**
     * Přidělí čísla přihláškám bez čísla (v pořadí přihlášení): fed – majitelům stálé číslo, ostatním nejnižší volné od 1 mimo stálá čísla;
     * own – nejnižší volné v rozsahu sady. Dosavadní čísla se nemění. @return array{count: int, full: list<string>} full = sady bez volného čísla
     * 2.9.87: $permOnly = jen stálá čísla majitelům, ostatní zůstanou bez čísla (čísla se přidělují až v registraci).
     */
    public static function assign(string $raceId, bool $permOnly = false): array
    {
        $cfg = self::cfgOf($raceId);
        $res = $cfg['mode'] === 'fed' ? self::reserved($raceId) : [];
        $rows = Db::all("SELECT e.id, e.group_id, e.bib, e.person_id, e.perm_off, c.code, p.perm_kids, p.perm_open, p.perm_sport
            FROM entries e LEFT JOIN categories c ON c.id = e.category_id JOIN persons p ON p.id = e.person_id
            WHERE e.race_id = ? AND e.status <> 'cancelled' AND e.group_id IS NOT NULL ORDER BY e.seq, e.id", [$raceId]);
        $used = [];
        foreach ($rows as $r) if ($r['bib'] !== null) $used[$r['group_id']][(int)$r['bib']] = true;
        $set = [];
        // 1) stálá čísla majitelům
        if ($cfg['mode'] === 'fed') foreach ($rows as $r) {
            if ($r['bib'] !== null || (int)$r['perm_off']) continue;
            $n = self::permFor($r, (string)$r['code']);
            if ($n === null || isset($used[$r['group_id']][$n])) continue;
            $used[$r['group_id']][$n] = true;
            $set[$r['id']] = $n;
        }
        // 2) ostatní – nejnižší volné
        $full = [];
        foreach ($permOnly ? [] : $rows as $r) {
            if ($r['bib'] !== null || isset($set[$r['id']])) continue;
            $g = $r['group_id'];
            [$k, $to] = $cfg['mode'] === 'own' ? self::range($cfg, $g) : [1, null];
            while (isset($used[$g][$k]) || isset($res[$g][$k])) $k++;
            if ($to !== null && $k > $to) { $full[$g] = true; continue; }
            $used[$g][$k] = true;
            $set[$r['id']] = $k;
        }
        $now = time();
        foreach ($set as $id => $n) Db::update('entries', ['bib' => $n, 'updated_at' => $now], 'id = ?', [$id]);
        $names = $full ? array_column(Db::all('SELECT id, name FROM start_groups WHERE id IN (' . implode(',', array_fill(0, count($full), '?')) . ')', array_keys($full)), 'name') : [];
        return ['count' => count($set), 'full' => $names];
    }

    /**
     * Přehled sad čísel pro nastavení: přihlášeno, nejvyšší číslo, rezervovaná stálá čísla, neplatná čísla.
     * @return list<array{group_id: string, entries: int, max: ?int, reserved: int, bad: int}>
     */
    public static function overview(string $raceId): array
    {
        $cfg = self::cfgOf($raceId);
        $res = self::reserved($raceId);
        $rows = self::annotate($raceId, Rows::entries($raceId));
        $out = [];
        foreach (Db::all('SELECT id FROM start_groups WHERE race_id = ? ORDER BY sort', [$raceId]) as $g) {
            $l = array_filter($rows, fn($e) => $e['group_id'] === $g['id'] && $e['status'] !== 'cancelled');
            $bibs = array_filter(array_map(fn($e) => $e['bib'], $l), fn($b) => $b !== null);
            $out[] = ['group_id' => $g['id'], 'entries' => count($l), 'max' => $bibs ? (int)max($bibs) : null,
                'reserved' => count($res[$g['id']] ?? []), 'bad' => count(array_filter($l, fn($e) => $e['bib_warn'] !== ''))];
        }
        return $out;
    }
}
