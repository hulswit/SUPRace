<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Ulid;

/** Zápis z konkrétního telefonu (zařízení). */
function hd_push(string $rid, string $evId, string $dev, array $list): void
{
    $now = (int)floor(microtime(true) * 1000);
    $events = array_map(fn($x) => $x + ['id' => Ulid::new(), 'event_id' => $evId, 'at_raw' => $now, 'offset' => 0, 'data' => []], $list);
    Kernel::call('timingPush', ['race_id' => $rid, 'device' => ['id' => $dev, 'name' => 'Telefon ' . substr($dev, -1)], 'events' => $events]);
}
function hd_start(string $rid, string $evId, string $sid): array
{
    foreach (hz_state($rid, $evId)['starts'] as $s) if ($s['id'] === $sid) return $s;
    throw new RuntimeException('start');
}

return [
    'Přesné hodiny (2.9.19): start z jednoho telefonu, dojezdy z druhého – čas z klepnutí, nejistota časů rozjížďky, cas.php' => function () {
        T::fresh();
        [$r, $S] = hz_setup(20);
        $rid = $r['id'];
        Kernel::call('heatsSeed', ['race_id' => $rid, 'event_id' => $S]);
        [$a, $b, $c] = hz_state($rid, $S)['starts'];
        $A = Ulid::new(); $B = Ulid::new();
        $t0 = (int)floor(microtime(true) * 1000) - 60000;
        // rozjížďka A: start telefon A (±12 ms), dojezdy telefon B (±9 ms), který start neznal – jen klepnutí, bez času
        hd_push($rid, $S, $A, [['type' => 'hstart', 'start_id' => $a['id'], 'at_raw' => $t0, 'data' => ['ce' => 12]]]);
        $ids = array_column($a['rows'], 'id');
        $rows = array_map(fn($id, $i) => ['id' => $id, 'place' => $i + 1, 'time' => null, 'status' => '', 'tap' => $t0 + 15000 + $i * 340], $ids, array_keys($ids));
        hd_push($rid, $S, $B, [['type' => 'result', 'start_id' => $a['id'], 'at_raw' => $t0 + 20000, 'data' => ['rows' => $rows, 'ce' => 9]]]);
        $sa = hd_start($rid, $S, $a['id']);
        $by = array_column($sa['rows'], null, 'id');
        T::eq([15000, 15340], [$by[$ids[0]]['time'], $by[$ids[1]]['time']], 'čas = klepnutí − start');
        T::eq(21, $sa['ce'], 'nejistota = součet přesností obou telefonů');
        // rozjížďka B: start i dojezdy jeden telefon → jedny hodiny, chyba se odečte
        hd_push($rid, $S, $A, [['type' => 'hstart', 'start_id' => $b['id'], 'at_raw' => $t0, 'data' => ['ce' => 80]]]);
        $ids = array_column($b['rows'], 'id');
        $rows = array_map(fn($id, $i) => ['id' => $id, 'place' => $i + 1, 'time' => 14000 + $i * 100, 'status' => '', 'tap' => $t0 + 14000 + $i * 100], $ids, array_keys($ids));
        hd_push($rid, $S, $A, [['type' => 'result', 'start_id' => $b['id'], 'at_raw' => $t0 + 20000, 'data' => ['rows' => $rows, 'ce' => 80]]]);
        T::eq(0, hd_start($rid, $S, $b['id'])['ce'], 'jeden telefon');
        T::eq(14000, array_column(hd_start($rid, $S, $b['id'])['rows'], 'time', 'id')[$ids[0]], 'čas z telefonu má přednost');
        // rozjížďka C: telefon bez údaje o hodinách (starší časomíra) → nejistota neznámá
        hd_push($rid, $S, $A, [['type' => 'hstart', 'start_id' => $c['id'], 'at_raw' => $t0]]);
        T::eq(null, hd_start($rid, $S, $c['id'])['ce']);
        hd_push($rid, $S, $B, [['type' => 'hstart', 'start_id' => $c['id'], 'at_raw' => $t0 + 5, 'data' => ['ce' => 5]]]);
        T::eq(null, hd_start($rid, $S, $c['id'])['ce'], 'druhý start se ignoruje');
        // cas.php: jen čas serveru
        ob_start(); include ROOT_DIR . '/public/cas.php'; $out = (string)ob_get_clean();
        $j = json_decode($out, true);
        T::eq(['t'], array_keys($j));
        T::ok(abs($j['t'] - (int)floor(microtime(true) * 1000)) < 2000, $out);
    },
];
