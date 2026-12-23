<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;

/** Schválený trenér klubu JBC, přihlášený na veřejném webu; vrací [závod, id klubu]. */
function ts_coach(): array
{
    $r = tr_setup();
    \Sup\Domain\Persons::save(null, ['first_name' => 'Petr', 'last_name' => 'Cizí', 'gender' => 'M', 'birth_year' => 1988, 'club' => 'Kotva'], 'admin');
    tr_coach();
    Kernel::call('racerCoachRequest', ['club' => 'JBC']);
    uc_admin();
    Kernel::call('coachResolve', ['id' => Kernel::call('coachesList', [])['open'][0]['id'], 'ok' => true]);
    uc_public();
    uc_racer_csrf(Kernel::call('racerLogin', ['email' => 'trener@example.cz', 'password' => 'Trener-heslo-1']));
    return [$r, Kernel::call('racerClub', [])['club']['id']];
}

return [
    'Hromadná přihláška trenéra ze souboru (2.9.15): náhled (nový, člen, jiný klub, přihlášený sám, chyba), uložení se společným VS, oprava seznamu a odhlášení chybějících' => function () {
        [$r, $cid] = ts_coach();
        T::eq('hromadna-prihlaska.xlsx', Kernel::call('racerClubFileTemplate', ['club_id' => $cid])['name']);
        $head = "Příjmení\tJméno\tPohlaví\tRok narození\tKategorie\tDisciplíny\n";
        $text = $head . "Klubová\tAdam\tM\t1990\tOpen\tS, L\nNový\tCyril\tM\t2015\tDěti\tS\nCizí\tPetr\tM\t1988\tOpen\tS\nSama\tEva\tF\t1992\tOpen\tS L\nBez\tRoku\tM\t\tOpen\tS\nChybí\tPohlaví\t\t1990\tOpen\tS\n";
        $p = Kernel::call('racerClubFilePreview', ['club_id' => $cid, 'race_id' => $r['id'], 'text' => $text]);
        $st = array_column($p['rows'], 'status', 'name');
        T::eq(['Klubová Adam' => 'new', 'Nový Cyril' => 'new', 'Cizí Petr' => 'error', 'Sama Eva' => 'locked', 'Bez Roku' => 'error', 'Chybí Pohlaví' => 'error'], $st);
        T::eq('JBC', $p['club']);
        T::ok(!str_contains(json_encode($p), '"in"'), 'bez interních údajů');
        // uložení vybraných – chybný řádek se nepřihlásí
        $res = Kernel::call('racerClubFileSave', ['club_id' => $cid, 'race_id' => $r['id'], 'text' => $text, 'pick' => [2, 3, 4], 'pay' => 'online', 'consent' => true]);
        T::eq([2, 0, 0], [$res['done']['created'], $res['done']['updated'], $res['done']['off']]);
        T::ok($res['done']['vs'] !== '');
        T::eq(2, (int)Db::val("SELECT COUNT(*) FROM entries WHERE race_id = ? AND source = 'club' AND vs = ?", [$r['id'], $res['done']['vs']]));
        T::eq('JBC', (string)Db::val("SELECT c.name FROM persons p JOIN clubs c ON c.id = p.club_id WHERE p.first_name = 'Cyril'"));
        T::eq(1, (int)Db::val("SELECT COUNT(*) FROM persons WHERE first_name = 'Adam' AND last_name = 'Klubová'"), 'člen z registru, ne nová osoba');
        // opravený seznam: Adam jen S, Cyril chybí → nabídne odhlášení
        $text2 = $head . "Klubová\tAdam\tM\t1990\tOpen\tS\n";
        $p = Kernel::call('racerClubFilePreview', ['club_id' => $cid, 'race_id' => $r['id'], 'text' => $text2]);
        T::eq('update', $p['rows'][0]['status']);
        T::eq(['Nový Cyril'], array_column($p['missing'], 'name'));
        $res = Kernel::call('racerClubFileSave', ['club_id' => $cid, 'race_id' => $r['id'], 'text' => $text2, 'pick' => [2], 'off' => array_column($p['missing'], 'id'), 'pay' => 'online', 'consent' => true]);
        T::eq([0, 1, 1], [$res['done']['created'], $res['done']['updated'], $res['done']['off']]);
        $adam = Db::val("SELECT e.id FROM entries e JOIN persons p ON p.id = e.person_id WHERE e.race_id = ? AND p.first_name = 'Adam'", [$r['id']]);
        T::eq(['S'], array_column(Db::all('SELECT re.code FROM entry_events x JOIN race_events re ON re.id = x.event_id WHERE x.entry_id = ?', [$adam]), 'code'));
        T::eq('cancelled', Db::val("SELECT e.status FROM entries e JOIN persons p ON p.id = e.person_id WHERE e.race_id = ? AND p.first_name = 'Cyril'", [$r['id']]));
        // odhlásit jde jen přihlášky podané klubem – cizí id se ignoruje
        $eva = (string)Db::val("SELECT e.id FROM entries e JOIN persons p ON p.id = e.person_id WHERE p.first_name = 'Eva'");
        T::err('VALIDATION', fn() => Kernel::call('racerClubFileSave', ['club_id' => $cid, 'race_id' => $r['id'], 'text' => $text2, 'pick' => [], 'off' => [$eva], 'pay' => 'online']));
        T::eq('ok', Db::val('SELECT status FROM entries WHERE id = ?', [$eva]));
        // odkaz pro klub: stejný postup
        uc_admin();
        $link = Kernel::call('clubLinkCreate', ['race_id' => $r['id'], 'club' => 'JBC']);
        uc_public();
        $k = substr($link['url'], strpos($link['url'], 'k=') + 2);
        $p = Kernel::call('clubLinkFilePreview', ['k' => $k, 'text' => $head . "Nová\tDana\tF\t1999\tSport\tL\n"]);
        T::eq('new', $p['rows'][0]['status']);
        $res = Kernel::call('clubLinkFileSave', ['k' => $k, 'text' => $head . "Nová\tDana\tF\t1999\tSport\tL\n", 'pick' => [2], 'pay' => 'cash', 'consent' => true]);
        T::eq(1, $res['done']['created']);
        T::eq('l:', substr((string)Db::val("SELECT actor FROM audit WHERE action = 'entry.club' ORDER BY id DESC LIMIT 1"), 0, 2));
    },
];
