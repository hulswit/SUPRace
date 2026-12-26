<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Auth;
use Sup\Core\Db;

/** 2.9.89 – prezentace, připravenost ke startu (číslo, zaplaceno, prezentace), nasazení jen připravených, PIN prezentace. */
function zp_race(): array
{
    putenv('SUP_OLD_DEFAULTS=0');
    try { return zt_race(); } finally { putenv('SUP_OLD_DEFAULTS=1'); }
}

return [
    'Prezentace: připravenost, nasazení jen připravených, Nasadit i tak, ⚠ v časomíře' => function () {
        T::fresh();
        $r = zp_race();
        $rid = $r['id'];
        T::eq(['bib' => true, 'paid' => true, 'present' => true], (array)$r['settings']->ready, 'nový závod: všechny podmínky zapnuté');
        $mk = fn(string $f, ?int $bib) => zt_entry($r, ['first_name' => $f, 'last_name' => 'Test'], ['bib' => $bib, 'events' => ['S', 'L']]);
        $a = $mk('Anna', 1); $b = $mk('Bara', null); $c = $mk('Cyril', 3); $d = $mk('David', 4);
        // Anna: zaplaceno + prezentace; Bára: bez čísla; Cyril: nezaplaceno; David: neprezentován
        foreach ([$a, $b, $d] as $x) Kernel::call('deskPay', ['race_id' => $rid, 'id' => $x['id']]);
        $p = Kernel::call('entryPresent', ['race_id' => $rid, 'ids' => [$a['id'], $b['id'], $c['id']], 'on' => true]);
        T::eq(3, count($p));
        T::ok((int)Db::val('SELECT present_at FROM entries WHERE id = ?', [$a['id']]) > 0);
        T::eq('u:', substr((string)Db::val('SELECT present_by FROM entries WHERE id = ?', [$a['id']]), 0, 2));
        $miss = array_column(Kernel::call('entriesList', ['race_id' => $rid]), 'ready_miss', 'id');
        T::eq([[], ['bib'], ['paid'], ['present']], [$miss[$a['id']], $miss[$b['id']], $miss[$c['id']], $miss[$d['id']]]);
        $S = Db::one("SELECT * FROM race_events WHERE race_id = ? AND code = 'S'", [$rid]);
        $nr = Kernel::call('heatsNotReady', ['race_id' => $rid, 'event_id' => $S['id']]);
        T::eq(3, count($nr));
        $x = Kernel::call('heatsSeed', ['race_id' => $rid, 'event_id' => $S['id']]);
        T::eq([1, 3], [$x['people'], $x['skipped']]);
        T::ok(str_contains($x['message'], 'Nenasazeno nepřipravených: 3'), $x['message']);
        $x = Kernel::call('heatsSeed', ['race_id' => $rid, 'event_id' => $S['id'], 'force' => true, 'all' => true]);
        T::eq([4, 0], [$x['people'], $x['skipped']]);
        // long distance: časomíra nepřipravené jen označí
        $st = Kernel::call('timingState', ['race_id' => $rid]);
        $rows = array_column(array_values(array_filter($st['events'], fn($e) => $e['code'] === 'L'))[0]['rows'], 'miss', 'id');
        T::eq([[], ['present']], [$rows[$a['id']], $rows[$d['id']]]);
        // zrušení prezentace a vypnutí podmínek
        Kernel::call('entryPresent', ['race_id' => $rid, 'ids' => [$a['id']], 'on' => false]);
        T::eq(null, Db::val('SELECT present_at FROM entries WHERE id = ?', [$a['id']]));
        T::ok((bool)Db::val("SELECT 1 FROM audit WHERE action = 'entry.unpresent' AND target = ?", [$a['id']]));
        Kernel::call('raceReadySave', ['race_id' => $rid, 'bib' => false, 'paid' => false, 'present' => false]);
        T::eq([], array_filter(array_column(Kernel::call('entriesList', ['race_id' => $rid]), 'ready_miss')), 'podmínky vypnuté – nikomu nic nechybí');
        $x = Kernel::call('heatsSeed', ['race_id' => $rid, 'event_id' => $S['id'], 'force' => true]);
        T::eq(4, $x['people']);
    },
    'Prezentace: dosavadní závod bez podmínek' => function () {
        T::fresh();
        $r = zt_race();   // jako dosavadní závody (bez settings.ready)
        $e = zt_entry($r, ['first_name' => 'Old', 'last_name' => 'Race']);
        T::eq([], Kernel::call('entriesList', ['race_id' => $r['id']])[0]['ready_miss']);
    },
    'PIN Registrace (dřív prezentace, 2.9.95): celá Registrace svého závodu, nic dalšího' => function () {
        T::fresh();
        $r = zp_race();
        $r2 = zp_race();
        $rid = $r['id'];
        $e = zt_entry($r, ['first_name' => 'Pavel', 'last_name' => 'Stolek', 'email' => 'pavel@example.cz', 'phone' => '777111222'], ['note' => 'tajná poznámka']);
        $t = ['race_id' => $rid, 'valid_from' => time() - 60, 'valid_to' => time() + 3600];
        Kernel::call('pinCreate', $t + ['label' => 'Stolek', 'pin' => '7777', 'kind' => 'desk']);
        Kernel::call('pinCreate', $t + ['label' => 'Správa', 'pin' => '5555', 'kind' => 'manage']);
        // do časomíry PIN prezentace nepřihlásí, do administrace (formulář PIN závodu) ano
        T::err('VALIDATION', fn() => cz_pin($r['slug'], '7777'));
        $me = cz_pin($r['slug'], '7777', ['manage' => true]);
        T::eq('desk', $me['pin']['kind']);
        $d = Kernel::call('deskList', ['race_id' => $rid]);
        $json = json_encode($d, JSON_UNESCAPED_UNICODE);
        T::ok(!str_contains($json, 'pavel@example.cz') && !str_contains($json, '777111222') && !str_contains($json, 'tajná'), 'bez kontaktů a poznámek');
        T::eq(['bib', 'paid', 'present'], $d['rows'][0]['miss']);
        $x = Kernel::call('entryBib', ['race_id' => $rid, 'id' => $e['id'], 'bib' => 12, 'expect' => null]);
        T::eq(12, $x['rows'][0]['bib']);
        Kernel::call('deskPay', ['race_id' => $rid, 'id' => $e['id']]);
        $p = Kernel::call('entryPresent', ['race_id' => $rid, 'ids' => [$e['id']], 'on' => true]);
        T::eq([], $p[0]['miss'], 'připraven ke startu');
        T::eq('cash', Db::val('SELECT paid_how FROM entries WHERE id = ?', [$e['id']]));
        // 2.9.95: celá Registrace – seznam přihlášek jako pořadatel (i kontakty), úprava přihlášky, hromadné akce, kluby, hledání osob
        $l = Kernel::call('entriesList', ['race_id' => $rid]);
        T::eq('pavel@example.cz', $l[0]['person']['email']);
        T::eq($rid, Kernel::call('raceGet', ['race_id' => $rid])['id']);
        Kernel::call('entriesBulk', ['race_id' => $rid, 'ids' => [$e['id']], 'action' => 'check']);
        T::ok(is_array(Kernel::call('clubsList', [])), 'kluby');
        T::ok(is_array(Kernel::call('personSearch', ['q' => 'Stolek', 'race_id' => $rid])), 'hledání osob');
        // jinam ne: PINy, nastavení, přehled, rozjížďky, výsledky, zpráva účastníkům
        foreach (['pinsList', 'raceOverview', 'heatsState', 'resultsView'] as $fn) T::err('FORBIDDEN', fn() => Kernel::call($fn, ['race_id' => $rid]), $fn);
        T::err('FORBIDDEN', fn() => Kernel::call('raceReadySave', ['race_id' => $rid, 'bib' => false, 'paid' => false, 'present' => false]));
        // cizí závod ne
        T::err('FORBIDDEN', fn() => Kernel::call('entriesList', ['race_id' => $r2['id']]));
        // PIN správy PIN prezentace nevytvoří (jen PINy časomíry)
        cz_pin($r['slug'], '5555', ['manage' => true]);
        T::err('FORBIDDEN', fn() => Kernel::call('pinCreate', $t + ['label' => 'Stolek 2', 'kind' => 'desk']));
        T::eq(1, count(Kernel::call('deskList', ['race_id' => $rid])['rows']), 'PIN správy stolek otevře');
    },
];
