<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Core\Ulid;

/** Osoby: hledání, založení / úprava (s klubem podle názvu), zápis souhlasů do historie. */
final class Persons
{
    /** Hledání podle jména, příjmení, klubu, členského čísla (bez diakritiky). @return list<array> */
    public static function search(string $q, int $limit = 50): array
    {
        $words = array_filter(explode(' ', Clubs::norm($q)));
        if (!$words) return [];
        // malá data (stovky až tisíce osob) – filtr v PHP je jednodušší a umí diakritiku
        $rows = Db::all('SELECT p.*, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id ORDER BY p.last_name, p.first_name');
        $out = [];
        foreach ($rows as $r) {
            $hay = Clubs::norm($r['first_name'] . ' ' . $r['last_name'] . ' ' . ($r['club'] ?? '') . ' ' . ($r['member_no'] ?? '') . ' ' . ($r['birth_year'] ?? '')
                . ' ' . ($r['perm_kids'] ?? '') . ' ' . ($r['perm_open'] ?? '') . ' ' . ($r['perm_sport'] ?? ''));   // 2.9.65: i stálé číslo
            foreach ($words as $w) if (!str_contains($hay, $w)) continue 2;
            $out[] = $r;
            if (count($out) >= $limit) break;
        }
        return $out;
    }

    /**
     * Uloží osobu: $id = úprava, jinak najde stejnou osobu (jméno, příjmení, ročník) nebo založí novou. Vrátí id.
     * @param array{first_name:string,last_name:string,gender:string,birth_year?:?int,nation?:string,club?:string,member_no?:string,email?:string,phone?:string,para_class?:string,consent_gdpr?:bool} $p
     */
    public static function save(?string $id, array $p, string $source, ?string $raceId = null): string
    {
        $now = time();
        $row = [
            'first_name' => trim($p['first_name']), 'last_name' => trim($p['last_name']), 'gender' => $p['gender'],
            'birth_year' => $p['birth_year'] ?? null, 'nation' => strtoupper($p['nation'] ?? ''),
            'club_id' => Clubs::ensure($p['club'] ?? '', strtoupper($p['nation'] ?? '') ?: \Sup\Fed\People::nat()),
            'member_no' => ($p['member_no'] ?? '') ?: null, 'email' => ($p['email'] ?? '') ?: null, 'phone' => ($p['phone'] ?? '') ?: null,
            'para_class' => ($p['para_class'] ?? '') ?: null, 'updated_at' => $now,
        ];
        if (!$id) $id = self::match($row['first_name'], $row['last_name'], $row['birth_year']);
        if ($id) {
            $old = Db::one('SELECT consent_gdpr FROM persons WHERE id = ?', [$id]);
            Db::update('persons', $row, 'id = ?', [$id]);
            EntryCheck::reset();
        } else {
            $id = Ulid::new();
            Db::insert('persons', $row + ['id' => $id, 'source' => $source, 'created_at' => $now, 'consent_gdpr' => 0, 'consent_publish' => 0]);
            EntryCheck::reset();   // 2.9.96: seznam osob pro kontrolu přihlášek
            $old = ['consent_gdpr' => 0];
        }
        if (array_key_exists('consent_gdpr', $p) && $p['consent_gdpr'] !== null && (int)$old['consent_gdpr'] !== (int)$p['consent_gdpr']) {
            Db::exec('UPDATE persons SET consent_gdpr = ? WHERE id = ?', [(int)$p['consent_gdpr'], $id]);
            self::consent($id, 'gdpr', (bool)$p['consent_gdpr'], $source, $raceId);
        }
        return $id;
    }

    /** Stejná osoba: jméno a příjmení bez diakritiky a velikosti písmen, stejný ročník (oba prázdné = shoda). */
    public static function match(string $first, string $last, ?int $year): ?string
    {
        $f = Clubs::norm($first); $l = Clubs::norm($last);
        foreach (Db::all('SELECT id, first_name, last_name FROM persons WHERE birth_year IS ?', [$year]) as $p)
            if (Clubs::norm($p['first_name']) === $f && Clubs::norm($p['last_name']) === $l) return $p['id'];
        return null;
    }

    public static function consent(string $personId, string $kind, bool $value, string $source, ?string $raceId = null, ?string $entryId = null): void
    {
        Db::insert('consents', ['id' => Ulid::new(), 'person_id' => $personId, 'kind' => $kind, 'value' => (int)$value, 'source' => $source,
            'race_id' => $raceId, 'entry_id' => $entryId, 'actor' => Auth::actor(), 'policy' => '', 'created_at' => time()]);
    }
}
