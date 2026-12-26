<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Db;
use Sup\Core\I18n;

/**
 * 2.9.96: kontrola přihlášky proti databázi závodníků (místo registru členů z 0.21) – podle jména, roku narození a členského čísla.
 * Nesoulad = přihláška ke kontrole (status check) s důvodem v entries.check_why; pořadatel ho po ověření zruší „✓ Údaje jsou správně“.
 *  - členské číslo patří v databázi někomu jinému,
 *  - napojená osoba má v databázi jiné členské číslo nebo jiné pohlaví,
 *  - nová osoba: v databázi je stejné jméno s ročníkem ±1 nebo bez ročníku, nebo prohozené jméno a příjmení.
 * Podobná jména (překlep, domácká podoba) sem nepatří – ta ukazuje Závodníci → Možné duplicity (kontrola by vyřadila přihlášku z nasazení).
 */
final class EntryCheck
{
    private static ?array $all = null;

    /** @param array{first_name:string,last_name:string,birth_year?:?int,gender?:string,member_no?:string} $in  $pid = osoba, ke které se přihláška napojí (null = nová) */
    public static function issues(?string $pid, array $in): array
    {
        $out = [];
        $mk = Dupes::memberKey($in['member_no'] ?? '');
        $f = Clubs::norm((string)$in['first_name']); $l = Clubs::norm((string)$in['last_name']);
        $y = isset($in['birth_year']) && $in['birth_year'] ? (int)$in['birth_year'] : null;
        $P = self::persons();
        $who = fn(array $p) => trim($p['last_name'] . ' ' . $p['first_name']) . ($p['birth_year'] ? ' (' . $p['birth_year'] . ')' : '');
        if ($mk !== '') foreach ($P as $p) if ($p['id'] !== $pid && $p['mk'] === $mk) { $out[] = I18n::t('chk.member_other', ['m' => $in['member_no'], 'p' => $who($p)]); break; }
        if ($pid !== null && isset($P[$pid])) {
            $p = $P[$pid];
            if ($mk !== '' && $p['mk'] !== '' && $p['mk'] !== $mk) $out[] = I18n::t('chk.member_diff', ['m' => $p['member_no']]);
            $g = (string)($in['gender'] ?? '');
            if ($g !== '' && $g !== 'X' && $p['gender'] !== 'X' && $p['gender'] !== $g) $out[] = I18n::t('chk.gender', ['g' => I18n::t('chk.g_' . $p['gender'])]);
            return $out;
        }
        if ($f === '' || $l === '') return $out;
        $sim = [];
        foreach ($P as $p) {
            if ($mk !== '' && $p['mk'] !== '' && $p['mk'] !== $mk) continue;   // jiné členské číslo = jiný člověk
            $py = $p['birth_year'];
            $yEq = $y && $py && $y === $py; $yNear = $y && $py && abs($y - $py) === 1; $yUnk = !$y || !$py;
            $same = $p['f'] === $f && $p['l'] === $l;
            $why = '';
            if ($same && ($yNear || $yUnk) && !$yEq) $why = 'year';
            elseif ($p['f'] === $l && $p['l'] === $f && ($yEq || $yUnk || $yNear)) $why = 'swap';
            if ($why !== '') $sim[$why][] = $who($p);
        }
        foreach (['swap', 'year'] as $k) if (!empty($sim[$k])) $out[] = I18n::t('chk.' . $k, ['p' => implode(', ', array_slice($sim[$k], 0, 3))]);
        return $out;
    }

    /** Uloží výsledek ke přihlášce: s nesouladem status check a důvod; bez nesouladu důvod smaže (stav nechá). */
    public static function apply(string $entryId, array $issues): void
    {
        if ($issues) Db::update('entries', ['status' => 'check', 'check_why' => mb_substr(implode('; ', $issues), 0, 1000)], "id = ? AND status <> 'cancelled'", [$entryId]);
        else Db::update('entries', ['check_why' => null], 'id = ?', [$entryId]);
    }

    /** Nová osoba v databázi během požadavku (hromadné přihlášky) – seznam načíst znovu. */
    public static function reset(): void { self::$all = null; }

    private static function persons(): array
    {
        if (self::$all !== null) return self::$all;
        $P = [];
        foreach (Db::all('SELECT id, first_name, last_name, birth_year, gender, member_no FROM persons') as $r) {
            $r['f'] = Clubs::norm((string)$r['first_name']); $r['l'] = Clubs::norm((string)$r['last_name']);
            $r['mk'] = Dupes::memberKey($r['member_no']);
            $r['birth_year'] = $r['birth_year'] === null ? null : (int)$r['birth_year'];
            $P[$r['id']] = $r;
        }
        return self::$all = $P;
    }
}
