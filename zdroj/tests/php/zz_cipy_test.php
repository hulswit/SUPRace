<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Domain\Chips;

/** Long distance: Adam (Open muži 1), Bohuš (Open muži 2), Filip (Sport 1 – stejné číslo v jiné sadě). */
function cp_setup(): array
{
    $r = Kernel::call('raceCreate', ['name' => 'Čipy test', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['L']]);
    $cat = array_column($r['categories'], 'id', 'name');
    $ev = array_column($r['events'], 'id', 'code');
    $e = [];
    foreach ([['Adam', 'M', 'Open – Muži', 1], ['Bohuš', 'M', 'Open – Muži', 2], ['Filip', 'M', 'Sport – Muži', 1]] as [$n, $g, $c, $bib])
        $e[$n] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => $n, 'last_name' => 'Čip', 'gender' => $g], 'category_id' => $cat[$c], 'events' => ['L'], 'bib' => $bib])['id'];
    return [$r, $ev['L'], $e];
}
function cp_rr(int $no, string $chip, int $ms, int $loop = 1): string
{
    return sprintf('%d;%s;0000-00-00;%s;1;5;-60;[7A];1;1;%d;0;12', $no, $chip, date('H:i:s', intdiv($ms, 1000)) . sprintf('.%03d', $ms % 1000), $loop);
}

return [
    'Čipy: formát RACE RESULT a vlastní, čas, normalizace' => function () {
        $c = Chips::cfg([]);
        T::eq(['raceresult', 2, 4, 11], [$c['preset'], $c['c_chip'], $c['c_time'], $c['c_loc']]);
        $day = '2027-06-12';
        $p = Chips::parse($c, '17;NXK1234;0000-00-00;10:15:30.250;1;9;-55;[7A];1;0;2;0;3', $day);
        T::eq(['NXK1234', strtotime('2027-06-12 10:15:30') * 1000 + 250, '2'], [$p['chip'], $p['raw'], $p['loc']]);
        T::eq('NXK1234', Chips::parse($c, '#P;17;NXK1234;2027-06-13;10:15:30.250;1', $day)['chip'], 'značka na začátku');
        T::eq(strtotime('2027-06-13 10:15:30') * 1000 + 250, Chips::parse($c, '#P;17;NXK1234;2027-06-13;10:15:30.250;1', $day)['raw'], 'datum z dekodéru');
        T::eq(null, Chips::parse($c, 'PassingNo;Bib;Date;Time', $day), 'záhlaví');
        $csv = Chips::cfg(['chip' => ['preset' => 'custom', 'delim' => ',', 'c_chip' => 1, 'c_date' => 0, 'c_time' => 2, 'c_loc' => 0, 'tfmt' => 'sec']]);
        T::eq(strtotime('2027-06-12') * 1000 + 3723500, Chips::parse($csv, '55,3723.5', $day)['raw']);
        T::eq('AB-12', Chips::norm(' ab-12 '));
        T::err('VALIDATION', fn() => Chips::norm('čip!'));
    },
    'Čipy: párování, jedinečnost, import a vyhodnocení do long distance' => function () {
        T::fresh();
        [$r, $L, $e] = cp_setup();
        $rid = $r['id'];
        Kernel::call('chipSet', ['race_id' => $rid, 'entry_id' => $e['Adam'], 'chip' => 'a100']);
        T::eq('A100', Db::val('SELECT chip FROM entries WHERE id = ?', [$e['Adam']]));
        T::err('VALIDATION', fn() => Kernel::call('chipSet', ['race_id' => $rid, 'entry_id' => $e['Bohuš'], 'chip' => 'A100']));
        // hromadně: číslo 1 je dvakrát (Open, Sport) → chyba bez sady, se sadou projde
        $p = Kernel::call('chipPairs', ['race_id' => $rid, 'text' => "číslo;čip\n2;B200\n1;F300", 'save' => false]);
        T::eq(1, count($p['errors']), 'číslo 1 nejednoznačné');
        $p = Kernel::call('chipPairs', ['race_id' => $rid, 'text' => "2;B200\n1;F300;Sport – Muži", 'save' => true]);
        T::eq([[], 2], [$p['errors'], $p['changed']]);
        T::eq('F300', Db::val('SELECT chip FROM entries WHERE id = ?', [$e['Filip']]));
        // čip v kartě přihlášky (entrySave) – bez klíče se nemění
        $x = Kernel::call('entriesList', ['race_id' => $rid]);
        T::eq('B200', array_column($x['entries'] ?? $x, 'chip', 'id')[$e['Bohuš']] ?? null);

        $now = (int)floor(microtime(true) * 1000);
        $start = $now - 3600_000;
        cp_ld_start($rid, $L, $start);
        $txt = implode("\n", [
            cp_rr(1, 'A100', $start + 10_000),          // 10 s po startu – brzy (min 30 s)
            cp_rr(2, 'A100', $start + 1800_000),        // cíl Adam
            cp_rr(3, 'A100', $start + 1802_000),        // opakované čtení
            cp_rr(4, 'B200', $start + 1900_000),        // cíl Bohuš
            cp_rr(5, 'ZZZ', $start + 1950_000),         // neznámý čip
            cp_rr(6, 'F300', $start + 2000_000, 9),     // jiná smyčka – odfiltruje se
            cp_rr(7, 'A100', $start + 2400_000),        // po cíli
        ]);
        Kernel::call('chipCfgSave', ['race_id' => $rid, 'cfg' => array_merge(Chips::cfg([]), ['locs' => '1'])]);
        $pv = Kernel::call('chipImport', ['race_id' => $rid, 'text' => $txt, 'src' => 'test.txt', 'save' => false]);
        T::eq([7, 6, 1, 5, 1, 0], [$pv['n']['lines'], $pv['n']['reads'], $pv['n']['loc'], $pv['n']['known'], $pv['n']['unknown'], (int)Db::val('SELECT COUNT(*) FROM chip_reads')], 'náhled nic neuloží');
        $im = Kernel::call('chipImport', ['race_id' => $rid, 'text' => $txt, 'src' => 'test.txt', 'save' => true]);
        T::eq(['finish' => 2, 'dup' => 1, 'done' => 1, 'early' => 1, 'unknown' => 1, 'other' => 0], $im['applied']);
        $s = cp_ld_state($rid, $L);
        T::eq([1800_000, 1900_000], [$s[$e['Adam']]['net'], $s[$e['Bohuš']]['net']]);
        // znovu stejný soubor: všechno už je uložené
        $again = Kernel::call('chipImport', ['race_id' => $rid, 'text' => $txt, 'src' => 'test.txt', 'save' => true]);
        T::eq([6, 0], [$again['n']['dup'], $again['applied']['finish']]);
        // neznámý čip dostane závodník → znovu vyhodnotit
        Kernel::call('chipSet', ['race_id' => $rid, 'entry_id' => $e['Filip'], 'chip' => 'ZZZ']);
        T::eq(1, Kernel::call('chipApply', ['race_id' => $rid])['finish']);
        T::eq(1950_000, cp_ld_state($rid, $L)[$e['Filip']]['net']);
        // přehled; smazání průjezdů nechá výsledky
        $st = Kernel::call('chipState', ['race_id' => $rid]);
        T::eq([3, 3], [$st['chips'], $st['reads']['used']]);
        Kernel::call('chipClear', ['race_id' => $rid, 'what' => 'reads']);
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM chip_reads WHERE race_id = ?', [$rid]));
        T::eq(1800_000, cp_ld_state($rid, $L)[$e['Adam']]['net']);
        // čip není veřejný
        T::ok(!str_contains(json_encode(Kernel::call('publicRace', ['slug' => $r['slug']])), 'A100'), 'veřejně bez čipu');
    },
    'Čipy: čip = startovní číslo' => function () {
        T::fresh();
        [$r, $L, $e] = cp_setup();
        $rid = $r['id'];
        Kernel::call('chipCfgSave', ['race_id' => $rid, 'cfg' => array_merge(Chips::cfg([]), ['bib' => true])]);
        $start = (int)floor(microtime(true) * 1000) - 3600_000;
        cp_ld_start($rid, $L, $start);
        $im = Kernel::call('chipImport', ['race_id' => $rid, 'text' => cp_rr(1, '2', $start + 1000_000) . "\n" . cp_rr(2, '1', $start + 1100_000), 'save' => true]);
        T::eq(1, $im['applied']['finish'], 'číslo 2 jednoznačné');
        T::eq(1, $im['applied']['other'], 'číslo 1 mají dva na trati');
        T::eq(1000_000, cp_ld_state($rid, $L)[$e['Bohuš']]['net']);
    },
];

function cp_ld_start(string $rid, string $L, int $at): void
{
    Kernel::call('timingPush', ['race_id' => $rid, 'device' => ['id' => '01JDEVCE000000000000000000', 'name' => 'Test'],
        'events' => [['id' => \Sup\Core\Ulid::new(), 'event_id' => $L, 'type' => 'start', 'at_raw' => $at, 'offset' => 0, 'data' => ['wave' => 1]]]]);
}
function cp_ld_state(string $rid, string $L): array
{
    foreach (Kernel::call('timingState', ['race_id' => $rid])['events'] as $e) if ($e['id'] === $L) return array_column($e['rows'], null, 'id');
    throw new RuntimeException('ev');
}
