<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Domain\Chips;

/** 2.9.81 – čipová časomíra živě: PIN čipové časomíry, průjezdy z mostu (chipPush), stav mostu a odchylka hodin dekodéru. */
function cz_pin(string $slug, string $pin, array $extra = []): array
{
    $_COOKIE = []; Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
    $me = Kernel::call('loginPin', ['slug' => $slug, 'pin' => $pin] + $extra);
    $_SERVER['HTTP_X_CSRF_TOKEN'] = $me['csrf'];
    return $me;
}

return [
    'Čipy živě: PIN čipové časomíry smí jen posílat průjezdy' => function () {
        T::fresh();
        [$r, $L, $e] = cp_setup();
        $rid = $r['id'];
        $t = ['race_id' => $rid, 'valid_from' => time() - 60, 'valid_to' => time() + 3600];
        Kernel::call('pinCreate', $t + ['label' => 'Most', 'pin' => '4444', 'kind' => 'chip']);
        Kernel::call('pinCreate', $t + ['label' => 'Ředitel', 'pin' => '5555', 'kind' => 'manage']);
        Kernel::call('pinCreate', $t + ['label' => 'Cíl', 'pin' => '6666']);
        $list = array_column(Kernel::call('pinsList', ['race_id' => $rid]), 'kind', 'label');
        T::eq('chip', $list['Most']);
        // do časomíry ani administrace PIN čipů nepřihlásí, most nepřihlásí jiný PIN
        T::err('VALIDATION', fn() => cz_pin($r['slug'], '4444'));
        T::err('VALIDATION', fn() => cz_pin($r['slug'], '4444', ['manage' => true]));
        T::err('VALIDATION', fn() => cz_pin($r['slug'], '6666', ['chip' => true]));
        T::err('VALIDATION', fn() => cz_pin($r['slug'], '5555', ['chip' => true]));
        $me = cz_pin($r['slug'], '4444', ['chip' => true]);
        T::eq(['chip', $rid], [$me['pin']['kind'], $me['race']['id']]);
        $x = Kernel::call('chipPush', ['race_id' => $rid, 'lines' => [], 'src' => 'most']);
        T::eq(0, $x['n']['lines']);
        foreach (['chipState', 'entriesList', 'timingState', 'pinsList'] as $fn) T::err('FORBIDDEN', fn() => Kernel::call($fn, ['race_id' => $rid]), $fn);
        T::err('FORBIDDEN', fn() => Kernel::call('chipSet', ['race_id' => $rid, 'entry_id' => $e['Adam'], 'chip' => 'X1']));
        // PIN časomíry průjezdy neposílá; PIN správy ano, ale PIN čipů nevytvoří, nezobrazí ani nesmaže
        cz_pin($r['slug'], '6666');
        T::err('FORBIDDEN', fn() => Kernel::call('chipPush', ['race_id' => $rid, 'lines' => []]));
        cz_pin($r['slug'], '5555', ['manage' => true]);
        Kernel::call('chipPush', ['race_id' => $rid, 'lines' => []]);
        T::err('FORBIDDEN', fn() => Kernel::call('pinCreate', $t + ['label' => 'Most 2', 'kind' => 'chip']));
        $most = array_values(array_filter(Kernel::call('pinsList', ['race_id' => $rid]), fn($p) => $p['kind'] === 'chip'))[0];
        T::eq(false, $most['can_show']);
        T::err('FORBIDDEN', fn() => Kernel::call('pinShow', ['race_id' => $rid, 'id' => $most['id']]));
        T::err('FORBIDDEN', fn() => Kernel::call('pinDelete', ['race_id' => $rid, 'id' => $most['id']]));
    },
    'Čipy živě: průjezdy z mostu, opakované odeslání, stav mostu, hodiny dekodéru' => function () {
        T::fresh();
        [$r, $L, $e] = cp_setup();
        $rid = $r['id'];
        Kernel::call('chipSet', ['race_id' => $rid, 'entry_id' => $e['Adam'], 'chip' => 'A100']);
        Kernel::call('chipSet', ['race_id' => $rid, 'entry_id' => $e['Bohuš'], 'chip' => 'B200']);
        Kernel::call('pinCreate', ['race_id' => $rid, 'valid_from' => time() - 60, 'valid_to' => time() + 3600, 'label' => 'Most', 'pin' => '4444', 'kind' => 'chip']);
        $now = intdiv((int)floor(microtime(true) * 1000), 1000) * 1000;
        $start = $now - 3600_000;
        cp_ld_start($rid, $L, $start);
        cz_pin($r['slug'], '4444', ['chip' => true]);
        Chips::$now = $now;
        $rev = (int)Db::val('SELECT rev FROM races WHERE id = ?', [$rid]);
        $lines = ['#P;' . cp_rr(1, 'A100', $start + 1800_000), cp_rr(2, 'A100', $start + 1801_000), 'PASSINGS;2', cp_rr(3, 'C999', $start + 1900_000)];
        $x = Kernel::call('chipPush', ['race_id' => $rid, 'lines' => $lines, 'src' => 'most-cipy',
            'info' => ['host' => '192.168.1.10:3601', 'mode' => 'raceresult', 'ver' => '1.0', 'dec_n' => 3, 'dec' => '0000-00-00;' . date('H:i:s', intdiv($now, 1000) + 2) . '.500', 'age' => 0]]);
        T::eq(['lines' => 4, 'saved' => 3, 'dup' => 0, 'bad' => 1, 'loc' => 0], $x['n']);
        T::eq([1, 1, 1], [$x['applied']['finish'], $x['applied']['dup'], $x['applied']['unknown']]);
        T::ok((int)Db::val('SELECT rev FROM races WHERE id = ?', [$rid]) > $rev, 'nový dojezd ohlásí změnu závodu');
        // stejné řádky znovu (most po výpadku spojení) – nic nového
        $x = Kernel::call('chipPush', ['race_id' => $rid, 'lines' => $lines, 'src' => 'most-cipy']);
        T::eq([0, 3], [$x['n']['saved'], $x['n']['dup']]);
        T::eq(null, $x['applied'], 'bez nových průjezdů hned znovu nevyhodnocuje');
        $rev = (int)Db::val('SELECT rev FROM races WHERE id = ?', [$rid]);
        Chips::$now = $now + 2000;
        Kernel::call('chipPush', ['race_id' => $rid, 'lines' => [], 'info' => ['queue' => 4, 'err' => '']]);
        T::eq($rev, (int)Db::val('SELECT rev FROM races WHERE id = ?', [$rid]), 'průběžné hlášení závod nemění');
        // pořadatel vidí stav mostu
        $_COOKIE = []; Auth::reset(); T::as('admin@example.cz', 'Admin-heslo-1');
        Chips::$now = $now + 5000;
        $live = Kernel::call('chipState', ['race_id' => $rid])['live'];
        T::eq([3000, '192.168.1.10:3601', 3, 2500, 4, 3], [$live['ago'], $live['host'], $live['dec_n'], $live['clock'], $live['queue'], $live['total']]);
        T::eq(1800_000, cp_ld_state($rid, $L)[$e['Adam']]['net']);
        // posun hodin: přepočítá průjezdy, které ještě nejsou dojezdem; srovnaný dekodér pak dá dojezd
        Kernel::call('chipCfgSave', ['race_id' => $rid, 'cfg' => array_merge(Chips::cfg([]), ['offset' => -2500])]);
        T::eq($start + 1900_000 - 2500, (int)Db::val("SELECT at_ms FROM chip_reads WHERE race_id = ? AND chip = 'C999'", [$rid]));
        T::eq($start + 1800_000, (int)Db::val("SELECT at_ms FROM chip_reads WHERE race_id = ? AND status = 'used'", [$rid]), 'dojezd se nemění');
        Chips::$now = $now + 10000;
        $x = Kernel::call('chipPush', ['race_id' => $rid, 'lines' => [cp_rr(4, 'B200', $start + 2000_000)]]);
        T::eq(1, $x['applied']['finish']);
        T::eq(2000_000 - 2500, cp_ld_state($rid, $L)[$e['Bohuš']]['net']);
        T::ok((bool)Db::val("SELECT 1 FROM events WHERE race_id = ? AND device_id = ? AND type = 'finish' AND actor = 'chip'", [$rid, 'chip:' . $rid]), 'dojezd od čipové časomíry');
        Chips::$now = null;
    },
    'Čipy živě: archivovaný závod průjezdy nepřijme' => function () {
        T::fresh();
        [$r] = cp_setup();
        Db::exec("UPDATE races SET status = 'archive' WHERE id = ?", [$r['id']]);
        T::err('VALIDATION', fn() => Kernel::call('chipPush', ['race_id' => $r['id'], 'lines' => []]));
    },
];
