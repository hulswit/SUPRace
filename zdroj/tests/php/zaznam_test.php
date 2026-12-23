<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\AuditText;
use Sup\Core\Db;
use Sup\Core\I18n;

/** Poslední záznam změn (čitelně) podle kódu akce. */
function zz_last(string $action, ?string $raceId = null): array
{
    foreach (Kernel::call('auditList', ['limit' => 200] + ($raceId ? ['race_id' => $raceId] : []))['items'] as $r) if ($r['action'] === $action) return $r;
    return [];
}

return [
    'Záznam změn (2.9.8): čitelné akce, koho se týkají a změny „staré → nové“ – přihláška, závod, uživatel; kontakty a para třída jen „změněno“' => function () {
        uc_setup();
        $r = uc_race('Čitelný závod');
        $cat = array_column($r['categories'], 'id', 'name');
        $e = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Jana', 'last_name' => 'Zápisová', 'gender' => 'F', 'birth_year' => 1990, 'email' => 'jana@example.cz'],
            'category_id' => $cat['Open – Ženy'], 'events' => ['S']]);
        $x = zz_last('entry.new');
        T::eq(['Nový závodník', '#1 Zápisová Jana'], [$x['label'], $x['subject']]);
        T::ok(str_contains($x['text'], 'Kategorie: Open – Ženy') && str_contains($x['text'], 'Disciplíny: S') && str_contains($x['text'], 'Zaplaceno: ne'), $x['text']);
        Kernel::call('entrySave', ['race_id' => $r['id'], 'id' => $e['id'], 'person' => ['first_name' => 'Jana', 'last_name' => 'Zápisová', 'gender' => 'F', 'birth_year' => 1991, 'email' => 'nova@example.cz', 'para_class' => 'PD2'],
            'category_id' => $cat['Open – Ženy'], 'events' => ['S', 'L'], 'bib' => 12, 'paid' => true, 'pay_method' => 'cash']);
        $x = zz_last('entry.save');
        T::eq('Úprava přihlášky', $x['label']);
        foreach (['Ročník: 1990 → 1991', 'Disciplíny: S → S, L', 'Číslo: 12', 'Zaplaceno: ne → ano', 'Platba: hotově', 'E-mail: … → …', 'Para třída: … → …'] as $s) T::ok(str_contains($x['text'], $s), "$s – {$x['text']}");
        $raw = (string)Db::val("SELECT data FROM audit WHERE action = 'entry.save' ORDER BY id DESC LIMIT 1");
        T::ok(!str_contains($raw, 'nova@example.cz') && !str_contains($raw, 'jana@') && !str_contains($raw, 'PD2'), 'kontakty a para třída do záznamu ne');
        Kernel::call('entrySave', ['race_id' => $r['id'], 'id' => $e['id'], 'person' => ['first_name' => 'Jana', 'last_name' => 'Zápisová', 'gender' => 'F', 'birth_year' => 1991, 'email' => 'nova@example.cz', 'para_class' => 'PD2'],
            'category_id' => $cat['Open – Ženy'], 'events' => ['S', 'L'], 'bib' => 12, 'paid' => true, 'pay_method' => 'cash']);
        T::eq('', zz_last('entry.save')['text'], 'beze změny nic');
        // závod: jen změněná pole, stav česky
        $rr = Kernel::call('raceGet', ['race_id' => $r['id']]);
        Kernel::call('raceUpdate', ['race_id' => $r['id'], 'name' => 'Čitelný závod 2', 'date_from' => $rr['date_from'], 'status' => 'live', 'country' => 'CZE', 'events' => ['S', 'L'], 'place' => 'Brno']);
        $x = zz_last('race.save', $r['id']);
        T::eq('Úprava závodu', $x['label']);
        foreach (['Název: Čitelný závod → Čitelný závod 2', 'Stav: přihlášky → probíhá', 'Místo: Brno'] as $s) T::ok(str_contains($x['text'], $s), "$s – {$x['text']}");
        T::ok(!str_contains($x['text'], 'Od:'), 'nezměněné datum se nevypisuje');
        // pořadatelé jménem, uživatel – role česky, heslo jen „změněno“
        $u = Kernel::call('userSave', ['email' => 'org@example.cz', 'name' => 'Olga Pořadatelka', 'role' => 'organizer', 'password' => 'Org-heslo-123']);
        Kernel::call('raceAccess', ['race_id' => $r['id'], 'user_ids' => [$u['id'], (string)Db::val("SELECT id FROM users WHERE email = 'admin@example.cz'")]]);
        T::ok(str_contains(zz_last('race.access')['text'], 'Pořadatelé: Admin, Olga Pořadatelka') || str_contains(zz_last('race.access')['text'], 'Pořadatelé: Olga Pořadatelka, Admin'), zz_last('race.access')['text']);
        Kernel::call('userSave', ['id' => $u['id'], 'email' => 'org@example.cz', 'name' => 'Olga Pořadatelka', 'role' => 'judge', 'password' => 'Jine-heslo-123']);
        $x = zz_last('user.save');
        T::eq('Olga Pořadatelka', $x['subject']);
        T::ok(str_contains($x['text'], 'Role: pořadatel → rozhodčí') && str_contains($x['text'], 'Heslo změněno') && !str_contains(json_encode($x['data']), 'Jine-heslo'), $x['text']);
        // anglicky
        I18n::set('en');
        T::eq('Entry edited', AuditText::label('entry.save'));
        T::eq('Role: organizer → judge · Password changed', AuditText::detail('user.save', $x['data'], 'en'));
        I18n::set('cs');
        // filtr skupin, export čitelně
        $g = Kernel::call('auditList', ['limit' => 100, 'group' => 'entry'])['items'];
        T::ok($g && !array_filter($g, fn($r) => !str_starts_with($r['action'], 'entry.')), 'jen přihlášky');
        $csv = base64_decode(Kernel::call('auditExport', ['format' => 'csv'])['data']);
        T::ok(str_contains($csv, 'Týká se') && str_contains($csv, 'Úprava přihlášky') && str_contains($csv, 'Ročník: 1990 → 1991'), 'export čitelně');
        // starší záznamy (bez 'changes') a neznámé akce zůstanou čitelné aspoň kódem
        T::eq('Odhlášení z účtu závodníka', AuditText::label('entry.off'));
        T::eq('neco.jineho', AuditText::label('neco.jineho'));
        T::eq('Údaj: Ročník: 1990 → 1991', 'Údaj: ' . AuditText::detail('racer.change_request', ['field' => 'birth_year', 'value' => ['1990', '1991']]));
        T::eq('zveřejnění jména: ano', AuditText::detail('racer.consent', ['kind' => 'publish', 'value' => true]));
        T::eq('', AuditText::detail('heats.move', ['to' => '01M8XW4VW0BG5TCTTN9FTX4KB2']), 'interní ID se nezobrazují');
    },

    'Záznam změn (2.9.8): pořadatel vidí jen záznam svého závodu, aktér PIN a systém čitelně' => function () {
        uc_setup();
        $r = uc_race('Závod pořadatele');
        $r2 = uc_race('Cizí závod');
        $u = Kernel::call('userSave', ['email' => 'org@example.cz', 'name' => 'Olga', 'role' => 'organizer', 'password' => 'Org-heslo-123']);
        Kernel::call('raceAccess', ['race_id' => $r['id'], 'user_ids' => [$u['id']]]);
        Db::exec("INSERT INTO audit (id, at, actor, race_id, action, target, data) VALUES (?, ?, 'sys', ?, 'race.archive', ?, ?)", [\Sup\Core\Ulid::new(), time(), $r['id'], $r['id'], json_encode(['how' => 'auto', 'days' => 30])]);
        T::as('org@example.cz', 'Org-heslo-123');
        T::err('FORBIDDEN', fn() => Kernel::call('auditList', []), 'celý záznam jen správce');
        T::err('FORBIDDEN', fn() => Kernel::call('auditList', ['race_id' => $r2['id']]));
        $x = zz_last('race.archive', $r['id']);
        T::eq(['Archivace závodu', 'systém (plánovaná úloha)', 'Jak: automaticky · Po dnech: 30'], [$x['label'], $x['actor_name'], $x['text']]);
        $ov = Kernel::call('raceOverview', ['race_id' => $r['id']]);
        T::eq('Archivace závodu', $ov['recent'][0]['label']);
    },
];
