<?php
declare(strict_types=1);

use Sup\Privacy\Fields;
use Sup\Privacy\Privacy;

$person = ['id' => '01PERSON', 'first_name' => 'Eva', 'last_name' => 'Erbenová', 'gender' => 'F', 'birth_year' => 1990, 'nation' => 'CZE',
    'club_id' => 'C1', 'club' => 'SUP Praha', 'member_no' => '123', 'email' => 'eva@example.cz', 'phone' => '+420777', 'note' => 'alergie',
    'para_class' => 'PD2', 'consent_publish' => 1, 'consent_gdpr' => 1, 'created_at' => 1, 'updated_at' => 1];
$entry = ['id' => '01ENTRY', 'race_id' => '01RACE', 'person_id' => '01PERSON', 'bib' => 7, 'category_id' => 'K', 'group_id' => 'G', 'status' => 'ok',
    'fee' => 50000, 'paid' => 1, 'vs' => '2027007', 'source' => 'web', 'note' => 'pozdě', 'consent_publish' => 1, 'created_at' => 1, 'updated_at' => 1];
$contacts = ['email', 'phone', 'note'];

return [
    'Veřejně: bez ročníku, členského čísla, kontaktů, poznámky a zdravotních údajů' => function () use ($person) {
        $v = Privacy::view('person', $person, 'public', ['consent' => true]);
        T::eq(['first_name', 'last_name', 'gender', 'nation', 'club_id', 'club'], array_keys($v));
    },
    'Veřejně bez souhlasu: z přihlášky jen startovní číslo' => function () use ($person, $entry) {
        T::eq([], Privacy::view('person', $person, 'public', ['consent' => false]));
        T::eq(['id' => '01ENTRY', 'race_id' => '01RACE', 'bib' => 7], Privacy::view('entry', $entry, 'public', ['consent' => false]));
    },
    'Kontakty: časomíra, trenér, tisk ani export je nedostanou' => function () use ($person, $entry, $contacts) {
        foreach (['timing', 'coach', 'print', 'export'] as $view) {
            $p = Privacy::view('person', $person, $view, ['consent' => true, 'entered' => true]);
            foreach ($contacts as $c) T::ok(!array_key_exists($c, $p), "$view: $c");
            T::ok(!array_key_exists('note', Privacy::view('entry', $entry, $view === 'coach' ? 'coach' : $view)), "$view: poznámka přihlášky");
        }
    },
    'Offline balíček: kontakty jen u přihlášených do závodu' => function () use ($person, $contacts) {
        $in = Privacy::view('person', $person, 'offline', ['entered' => true]);
        $out = Privacy::view('person', $person, 'offline', ['entered' => false]);
        foreach ($contacts as $c) { T::ok(array_key_exists($c, $in), "přihlášený: $c"); T::ok(!array_key_exists($c, $out), "nepřihlášený: $c"); }
    },
    'Zdravotní údaj (para klasifikace) jen pořadatel a offline' => function () {
        foreach (Fields::VIEWS as $v) {
            $allowed = (Fields::DEF['person']['para_class'][$v] ?? false) !== false;
            T::eq(in_array($v, ['organizer', 'offline'], true), $allowed, $v);
        }
    },
    'Pole mimo registr = chyba programu (nic neuteče omylem)' => function () use ($person) {
        $bad = $person + ['password_hint' => 'x'];
        try { Privacy::view('person', $bad, 'organizer'); T::ok(false, 'mělo selhat'); }
        catch (LogicException $e) { T::ok(str_contains($e->getMessage(), 'password_hint')); }
    },
    'Registr pokrývá všechny sloupce tabulek persons a entries' => function () {
        T::fresh();
        foreach (['persons' => 'person', 'entries' => 'entry'] as $table => $ent) {
            $cols = array_column(\Sup\Core\Db::all("PRAGMA table_info($table)"), 'name');
            foreach ($cols as $c) T::ok(isset(Fields::DEF[$ent][$c]), "$table.$c chybí v registru");
        }
    },
];
