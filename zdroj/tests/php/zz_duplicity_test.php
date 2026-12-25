<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Core\Ulid;

/** 2.9.91 – možné duplicity závodníků a návrhy na sloučení klubů (jako 0.21). */
function zd_person(string $f, string $l, ?int $y, array $x = []): string
{
    $id = Ulid::new();
    Db::insert('persons', ['id' => $id, 'first_name' => $f, 'last_name' => $l, 'gender' => 'M', 'birth_year' => $y, 'nation' => 'CZE', 'created_at' => time(), 'updated_at' => time()] + $x);
    return $id;
}
function zd_club(string $name): string
{
    $id = Ulid::new();
    Db::insert('clubs', ['id' => $id, 'name' => $name, 'name_norm' => \Sup\Domain\Clubs::norm($name), 'country' => 'CZE', 'created_at' => time(), 'updated_at' => time()]);
    return $id;
}
require_once dirname(__DIR__) . '/fixtures/v1-mini.php';

return [
    'Možné duplicity: pravidla, Nejde o duplicitu, sloučení, filtr závodu, jen správce' => function () {
        T::fresh();
        $a1 = zd_person('Jan', 'Novák', 1990); $a2 = zd_person('Jan', 'Novak', 1990);          // stejné jméno a ročník
        $b1 = zd_person('Petr', 'Dvořák', 1980); $b2 = zd_person('Petr', 'Dvořák', 1981);      // ročník ±1
        $c1 = zd_person('Eva', 'Malá', null); $c2 = zd_person('Eva', 'Malá', 1995);            // chybí ročník
        $d1 = zd_person('Horák', 'Karel', 1970); $d2 = zd_person('Karel', 'Horák', 1970);      // prohozené
        $e1 = zd_person('Honza', 'Svoboda', 1988); $e2 = zd_person('Jan', 'Svoboda', 1988);    // domácká podoba
        $f1 = zd_person('Tomáš', 'Procházka', 1985); $f2 = zd_person('Tomáš', 'Procházková', 1985);   // podobné příjmení
        zd_person('Adam', 'Člen', 2000, ['member_no' => '111']); zd_person('Adam', 'Člen', 2000, ['member_no' => '222']);   // různá čísla – ne
        zd_person('Jan', 'Novák', 1960);   // jiný ročník – ne
        $d = Kernel::call('personDupes', []);
        $why = [];
        foreach ($d['pairs'] as $p) $why[$p['a']['last_name'] . '/' . $p['b']['last_name']] = $p['why'];
        T::eq(6, $d['total'], json_encode($why, JSON_UNESCAPED_UNICODE));
        T::eq(['same', 'year1', 'noyear', 'swap', 'first', 'last'], array_column($d['pairs'], 'why'), 'řazení podle důvodu');
        // nejde o duplicitu
        Kernel::call('personNotDup', ['a' => $b2, 'b' => $b1]);
        T::eq(5, Kernel::call('personDupes', [])['total']);
        // sloučení (osoba se smaže, dvojice zmizí)
        Kernel::call('personMerge', ['from' => $a2, 'into' => $a1]);
        T::eq(4, Kernel::call('personDupes', [])['total']);
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM persons WHERE id = ?', [$a2]));
        // jen dvojice se závodníky závodu
        $r = zt_race();
        Kernel::call('entrySave', ['race_id' => $r['id'], 'person_id' => $e2, 'person' => ['first_name' => 'Jan', 'last_name' => 'Svoboda', 'gender' => 'M', 'birth_year' => 1988],
            'category_id' => zt_cat($r, 'Open – Muži'), 'events' => ['S']]);
        $rd = Kernel::call('personDupes', ['race_id' => $r['id']]);
        T::eq(['first'], array_column($rd['pairs'], 'why'));
        T::eq('Jarní sprint', $rd['race']);
        // pořadatel nesmí
        Kernel::call('userSave', ['email' => 'org@example.cz', 'name' => 'Org', 'role' => 'organizer', 'password' => 'Organizer-heslo-1']);
        T::as('org@example.cz', 'Organizer-heslo-1');
        T::err('FORBIDDEN', fn() => Kernel::call('personDupes', []));
        T::err('FORBIDDEN', fn() => Kernel::call('clubSuggest', []));
        unset($c1, $c2, $d1, $d2, $e1, $f1, $f2);
    },
    'Návrhy na sloučení klubů: skupiny, Nejde o stejný klub, sloučení s přejmenováním, aliasy' => function () {
        T::fresh();
        $k1 = zd_club('SK Kotva Praha z.s.'); $k2 = zd_club('Kotva Praha'); $k3 = zd_club('Praha Kotva TJ');   // stejný klíč
        $m1 = zd_club('Paddle Brno'); $m2 = zd_club('Padle Brno');   // překlep
        zd_club('Úplně jiný klub');
        $p = zd_person('Ivan', 'Kotvář', 1990, ['club_id' => $k2]); zd_person('Iva', 'Kotvářová', 1991, ['club_id' => $k2]); zd_person('Olga', 'Trojka', 1992, ['club_id' => $k3]);
        $g = Kernel::call('clubSuggest', []);
        T::eq(2, count($g));
        $kot = array_values(array_filter($g, fn($x) => count($x['items']) === 3))[0];
        T::eq($k2, $kot['items'][0]['id'], 'první = nejvíc osob');
        // nejde o stejný klub
        Kernel::call('clubNotSame', ['ids' => [$m1, $m2]]);
        T::eq(1, count(Kernel::call('clubSuggest', [])));
        // sloučení s novým názvem
        $res = Kernel::call('clubMergeGroup', ['into' => $k2, 'ids' => [$k1, $k2, $k3], 'name' => 'Kotva Praha, z.s.']);
        T::eq(3, $res['persons']);
        T::eq(0, count(Kernel::call('clubSuggest', [])));
        T::eq('Kotva Praha, z.s.', Db::val('SELECT name FROM clubs WHERE id = ?', [$k2]));
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM clubs WHERE id IN (?, ?)', [$k1, $k3]));
        T::eq($k2, \Sup\Domain\Clubs::find('Praha Kotva TJ'), 'starý název se převádí (alias)');
        T::eq($k2, \Sup\Domain\Clubs::find('Kotva Praha'), 'i původní název cílového klubu');
        T::eq($k2, Db::val('SELECT club_id FROM persons WHERE id = ?', [$p]));
        // přejmenování na název jiného (nevybraného) klubu nejde
        $x = zd_club('Jiný'); $y = zd_club('Jinej');
        T::err('VALIDATION', fn() => Kernel::call('clubMergeGroup', ['into' => $x, 'ids' => [$x], 'name' => 'Paddle Brno']));
        unset($y);
    },
    'Převod z 0.21: dvojice „nejde o duplicitu“ a „nejde o stejný klub“ (i doplnění do převedených dat)' => function () {
        T::fresh();
        $path = \Sup\Domain\ImportV1::path();
        pv_make($path);
        $db = new PDO('sqlite:' . $path);
        $db->exec("CREATE TABLE person_not_dup (a INTEGER, b INTEGER, created_by TEXT, created_at INTEGER); INSERT INTO person_not_dup VALUES (1, 2, 'Admin', 1700000000), (1, 3, 'Admin', 1700000000);");
        $db->exec("CREATE TABLE club_not_same (a TEXT, b TEXT, created_by TEXT, created_at INTEGER); INSERT INTO club_not_same VALUES ('kotva', 'kotva brno', 'Admin', 1700000000);");
        $db = null;
        $st = Kernel::call('importRun', []);
        T::eq(1, $st['not_dup'] ?? 0, 'osoba 3 je sloučená do 1 – dvojice se přeskočí');
        T::eq(1, $st['club_not_same'] ?? 0);
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM person_not_dup'));
        T::eq(['kotva', 'kotva brno'], array_values(Db::one('SELECT a, b FROM club_not_same')));
        Db::exec('DELETE FROM person_not_dup');
        Kernel::call('importAccounts', []);
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM person_not_dup'));
    },
];
