<?php
declare(strict_types=1);

namespace Sup\Privacy;

/**
 * Registr polí: ve kterých pohledech smí být které pole osoby a přihlášky. Jediné místo s pravidly ochrany údajů.
 *
 * Pohledy:
 *   public    veřejný web, výsledky, startovky – bez souhlasu se zveřejněním jen startovní číslo
 *   organizer pořadatel závodu / správce
 *   timing    časomíra (PIN) – bez kontaktů
 *   coach     trenér klubu (své závodníky) – bez kontaktů
 *   print     tištěné startovky – bez kontaktů a poznámek
 *   export    exporty (CSV/XLSX) – bez kontaktů
 *   offline   balíček pro notebook – kontakty jen u osob přihlášených do závodu, fotky nikdy
 *
 * Hodnota u pohledu: true = vždy, 'consent' = jen se souhlasem se zveřejněním, 'entered' = jen u přihlášených do závodu.
 * health = zdravotní údaj (para klasifikace) – smí jen do pohledů, kde je výslovně uveden.
 */
final class Fields
{
    public const VIEWS = ['public', 'organizer', 'timing', 'coach', 'print', 'export', 'offline'];

    private const ALL = ['organizer' => true, 'timing' => true, 'coach' => true, 'print' => true, 'export' => true, 'offline' => true];
    private const NAME = ['public' => 'consent'] + self::ALL;
    private const ORG_ONLY = ['organizer' => true, 'offline' => true];
    private const CONTACT = ['organizer' => true, 'offline' => 'entered'];

    public const DEF = [
        'person' => [
            'id' => self::ALL,
            'first_name' => self::NAME,
            'last_name' => self::NAME,
            'gender' => self::NAME,
            'birth_year' => ['organizer' => true, 'coach' => true, 'export' => true, 'offline' => true, 'timing' => true],
            'nation' => self::NAME,
            'club_id' => self::NAME,
            'club' => self::NAME,
            'member_no' => ['organizer' => true, 'coach' => true, 'export' => true, 'offline' => true],
            'email' => self::CONTACT,
            'phone' => self::CONTACT,
            'note' => self::CONTACT,
            'para_class' => ['organizer' => true, 'offline' => true, 'health' => true],
            'consent_publish' => self::ORG_ONLY,
            'consent_gdpr' => self::ORG_ONLY,
            'consent_photo' => self::ORG_ONLY,
            'member' => ['organizer' => true, 'coach' => true, 'export' => true, 'offline' => true],
            'rank_open' => ['organizer' => true, 'export' => true, 'offline' => true],   // počáteční ranking
            'rank_kids' => ['organizer' => true, 'export' => true, 'offline' => true],
            'perm_kids' => ['organizer' => true, 'coach' => true, 'export' => true, 'offline' => true],   // 2.9.65: stálá startovní čísla
            'perm_open' => ['organizer' => true, 'coach' => true, 'export' => true, 'offline' => true],
            'perm_sport' => ['organizer' => true, 'coach' => true, 'export' => true, 'offline' => true],
            'photo' => ['organizer' => true],   // 2.9.1: id fotky z účtu závodníka – nikdy do offline balíčku, exportů ani veřejně (fotka jde přes foto.php se souhlasem)
            'source' => self::ORG_ONLY,
            'created_at' => self::ORG_ONLY,
            'updated_at' => self::ORG_ONLY,
        ],
        'entry' => [
            'id' => ['public' => true] + self::ALL,
            'race_id' => ['public' => true] + self::ALL,
            'person_id' => self::ALL,
            'bib' => ['public' => true] + self::ALL,
            'category_id' => self::NAME,
            'group_id' => self::NAME,
            'status' => ['organizer' => true, 'timing' => true, 'coach' => true, 'export' => true, 'offline' => true],
            'fee' => ['organizer' => true, 'coach' => true, 'offline' => true],
            'paid' => ['organizer' => true, 'coach' => true, 'offline' => true],
            'vs' => ['organizer' => true, 'coach' => true, 'offline' => true],
            'source' => self::ORG_ONLY,
            'note' => ['organizer' => true, 'offline' => true],
            'consent_publish' => self::ORG_ONLY,
            'consent_photo' => self::ORG_ONLY,
            'seq' => ['organizer' => true, 'export' => true, 'offline' => true],
            'seed' => ['organizer' => true, 'timing' => true, 'export' => true, 'offline' => true],
            'seed_src' => ['organizer' => true, 'offline' => true],
            'pay_method' => ['organizer' => true, 'coach' => true, 'offline' => true],
            'paid_at' => ['organizer' => true, 'coach' => true, 'offline' => true],
            'paid_how' => ['organizer' => true, 'coach' => true, 'offline' => true],
            'discount' => ['organizer' => true, 'coach' => true, 'offline' => true],
            'currency' => ['organizer' => true, 'coach' => true, 'offline' => true],
            'team_name' => self::NAME,
            'via' => ['organizer' => true, 'coach' => true, 'offline' => true],
            'perm_off' => self::ORG_ONLY,
            'present_at' => self::ORG_ONLY,   // 2.9.89: prezentace (kdy)
            'present_by' => [],               // kdo prezentoval – jen v databázi a záznamu změn
            'check_why' => self::ORG_ONLY,   // 2.9.96: důvod kontroly – nesoulad s databází závodníků
            'chip' => self::ORG_ONLY,   // 2.9.80: číslo čipu (čipová časomíra) – jen pořadatel a notebook   // 2.9.65: jiné číslo než stálé pro tento závod
            'cup_club_id' => ['organizer' => true, 'coach' => true, 'export' => true, 'offline' => true],
            'created_at' => self::ORG_ONLY,
            'updated_at' => self::ORG_ONLY,
        ],
    ];
}
