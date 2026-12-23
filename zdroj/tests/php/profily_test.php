<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Fed\Profiles;

/** Závod s long distance (dnes, probíhá): tři závodníci, Bára bez souhlasu se zveřejněním. */
function pf_setup(): array
{
    $r = Kernel::call('raceCreate', ['name' => 'Profilový závod', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['L']]);
    $cat = array_column($r['categories'], 'id', 'name');
    $e = [];
    foreach ([['Adam', 'M', 'Open – Muži', 1, 1980, true], ['Cyril', 'M', 'Open – Muži', 2, 1990, true], ['Bára', 'F', 'Open – Ženy', 3, 1995, false]] as [$n, $g, $c, $bib, $y, $pub])
        $e[$n] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => $n, 'last_name' => 'Profilová', 'gender' => $g, 'birth_year' => $y, 'member_no' => 'CZ-' . $bib, 'email' => 'z' . $bib . '@example.cz'],
            'category_id' => $cat[$c], 'events' => ['L'], 'bib' => $bib, 'consent_publish' => $pub])['id'];
    return [$r, array_column($r['events'], 'id', 'code')['L'], $e];
}

return [
    'Profily (2.9.0): konečné výsledky se souhlasem, bez ročníku a kontaktů, přihlášky, hledání, odkazy' => function () {
        T::fresh();
        [$r, $L, $e] = pf_setup();
        $pid = fn(string $n) => (string)Db::val('SELECT person_id FROM entries WHERE id = ?', [$e[$n]]);
        // před výsledky: profil se nadcházející přihláškou (závod dnes)
        Profiles::reset();
        $slug = Profiles::linkOf($pid('Adam'));
        T::ok(str_starts_with($slug, 'profilova-adam-'), 'adresa z jména a otisku');
        $p = Kernel::call('publicProfile', ['p' => $slug]);
        T::eq([0, 1], [count($p['rows']), count($p['upcoming'])]);
        T::err('NOT_FOUND', fn() => Kernel::call('publicProfile', ['p' => Profiles::linkOf($pid('Bára'))]), 'bez souhlasu profil není');
        // výsledky: Adam 1., Cyril DNS, Bára 1. (bez souhlasu); závod ukončen
        Kernel::call('timingPush', ['race_id' => $r['id'], 'device' => ['id' => '01JDEVPF000000000000000000', 'name' => 'admin'], 'events' => [
            ['id' => \Sup\Core\Ulid::new(), 'event_id' => $L, 'type' => 'start', 'at_raw' => (int)floor(microtime(true) * 1000) - 600000, 'offset' => 0, 'data' => ['wave' => 1]],
            ['id' => \Sup\Core\Ulid::new(), 'event_id' => $L, 'type' => 'finish', 'entrant_id' => $e['Adam'], 'at_raw' => (int)floor(microtime(true) * 1000), 'offset' => 0, 'data' => []],
            ['id' => \Sup\Core\Ulid::new(), 'event_id' => $L, 'type' => 'finish', 'entrant_id' => $e['Bára'], 'at_raw' => (int)floor(microtime(true) * 1000), 'offset' => 0, 'data' => []],
            ['id' => \Sup\Core\Ulid::new(), 'event_id' => $L, 'type' => 'status', 'entrant_id' => $e['Cyril'], 'at_raw' => (int)floor(microtime(true) * 1000), 'offset' => 0, 'data' => ['status' => 'DNS']],
            ['id' => \Sup\Core\Ulid::new(), 'event_id' => $L, 'type' => 'close', 'at_raw' => (int)floor(microtime(true) * 1000), 'offset' => 0, 'data' => []]]]);
        Profiles::reset();
        $p = Kernel::call('publicProfile', ['p' => $slug]);
        T::eq(1, count($p['rows']));
        T::eq([1, 'L', 'Open – Muži'], [$p['rows'][0]['place'], $p['rows'][0]['disc'], $p['rows'][0]['grp']]);
        T::eq(0, count($p['upcoming']), 'závod s výsledkem už není mezi přihláškami');
        T::eq(['races' => 1, 'starts' => 1, 'wins' => 1, 'podiums' => 1, 'seasons' => 1], $p['stats']);
        $json = json_encode($p);
        T::ok(!str_contains($json, '1980') && !str_contains($json, 'CZ-1') && !str_contains($json, '@'), 'bez ročníku, členského čísla a e-mailu');
        T::eq([], Kernel::call('publicProfile', ['p' => Profiles::linkOf($pid('Cyril'))])['rows'], 'DNS se nezobrazuje');
        // hledání bez diakritiky
        $names = array_column(Kernel::call('publicPeople', ['q' => 'profilova'])['rows'], 'name');
        T::ok(in_array('Profilová Adam', $names, true) && !in_array('Profilová Bára', $names, true));
        T::eq([], Kernel::call('publicPeople', ['q' => 'x'])['rows'], 'aspoň 2 znaky');
        // 2.9.47: náhled fotky v hledání jen se souhlasem se zveřejněním fotky
        Db::exec("UPDATE persons SET photo = ?, consent_photo = 1 WHERE id = ?", [str_repeat('ab', 12), $pid('Adam')]);
        Db::exec("UPDATE persons SET photo = ?, consent_photo = 0 WHERE id = ?", [str_repeat('cd', 12), $pid('Cyril')]);
        $rows = array_column(Kernel::call('publicPeople', ['q' => 'profilova'])['rows'], 'photo', 'name');
        T::eq('foto.php?id=' . str_repeat('ab', 12) . '&s=1', $rows['Profilová Adam'] ?? null, 'fotka v seznamu');
        T::eq('', $rows['Profilová Cyril'] ?? null, 'bez souhlasu bez fotky');
        T::ok(!str_contains(json_encode(Kernel::call('publicPeople', ['q' => 'profilova'])), 'hid'), 'bez interního id');
        // odkazy z veřejného webu závodu jen u zveřejněných jmen
        $pub = json_decode(json_encode(Kernel::call('publicRace', ['slug' => $r['slug']])), true);
        T::eq($slug, $pub['people'][$e['Adam']]['prof'] ?? '');
        T::ok(!isset($pub['people'][$e['Bára']]['prof']), 'bez souhlasu bez odkazu');
        T::err('NOT_FOUND', fn() => Kernel::call('publicProfile', ['p' => 'nekdo-000000000000']));
    },
];
