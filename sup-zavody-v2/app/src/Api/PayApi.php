<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Domain\Fees;
use Sup\Domain\Rows;

/**
 * Platby jako 0.21 (2.8.18): QR platba (jednotlivec, společná platba, každý zvlášť), společný variabilní symbol pro vybrané (např. platba
 * za klub). Společná platba = víc aktivních přihlášek se stejným VS (vs_eff) – QR je na nezaplacenou částku všech, kdo ji sdílejí.
 * Bez kontaktů: jen jméno, klub, částka.
 */
final class PayApi
{
    private const ITEM = '{ id: string; name: string; club: string; amount: number; cur: "CZK" | "EUR"; paid: boolean }';

    private static function race(string $id): array
    {
        return Db::one('SELECT * FROM races WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
    }

    private static function cfg(array $race): array
    {
        return Fees::cfg($race, json_decode((string)$race['settings'], true) ?: [], array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$race['id']]), 'code'));
    }

    /** Platební skupiny pro vybrané přihlášky: sdílený VS = jedna skupina (i s nevybranými, kteří ho sdílejí). */
    public static function groups(array $race, array $ids): array
    {
        $all = array_values(array_filter(Rows::entries($race['id']), fn($e) => $e['status'] !== 'cancelled'));
        $byVs = [];
        foreach ($all as $e) $byVs[$e['vs_eff']][] = $e;
        $cfg = self::cfg($race);
        $want = array_flip($ids);
        $list = []; $skipped = []; $seen = [];
        foreach ($all as $e) {
            if (!isset($want[$e['id']]) || isset($seen[$e['vs_eff']])) continue;
            $seen[$e['vs_eff']] = true;
            $es = $byVs[$e['vs_eff']];
            $shared = count($es) > 1;
            $nm = fn($x) => trim($x['person']['last_name'] . ' ' . $x['person']['first_name']);
            $items = array_map(fn($x) => ['id' => $x['id'], 'name' => $nm($x), 'club' => (string)$x['person']['club'], 'amount' => (float)($x['fee']['amount'] ?? 0),
                'cur' => $x['fee']['cur'], 'paid' => (bool)$x['paid']], $es);
            $todo = array_filter($items, fn($i) => !$i['paid'] && $i['amount'] > 0);
            $clubs = array_values(array_unique(array_filter(array_map(fn($x) => (string)$x['person']['club'], $es))));
            $name = $shared ? (count($clubs) === 1 ? $clubs[0] : I18n::t('pay.shared')) . ' (' . count($es) . ')' : $nm($e);
            if (!$todo) { $skipped[] = ['name' => $name, 'why' => I18n::t(array_filter($items, fn($i) => $i['paid']) ? 'pay.why_paid' : 'pay.why_free')]; continue; }
            $curs = array_values(array_unique(array_column($todo, 'cur')));
            if (count($curs) > 1) { $skipped[] = ['name' => $name, 'why' => I18n::t('pay.why_mixed')]; continue; }
            $amount = array_sum(array_column($todo, 'amount'));
            $who = $shared ? (count($clubs) === 1 ? $clubs[0] : '') : $nm($e);
            $list[] = ['vs' => $e['vs_eff'], 'name' => $name, 'club' => $shared ? '' : (string)$e['person']['club'], 'shared' => $shared, 'items' => array_values($items),
                'pay' => Fees::payInfo($cfg, $amount, $e['vs_eff'], $who, $curs[0])];
        }
        return ['list' => $list, 'skipped' => $skipped];
    }

    public static function fns(): array
    {
        return [
            'payInfo' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid', 'ids' => ['type' => 'array', 'of' => 'ulid', 'min' => 1, 'max' => 2000]],
                'ret' => '{ race: string; account: boolean; list: { vs: string; name: string; club: string; shared: boolean; items: ' . self::ITEM . '[]; pay: ' . RegApi::PAY . ' | null }[]; skipped: { name: string; why: string }[] }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $g = self::groups($race, $a['ids']);
                    return ['race' => $race['name'], 'account' => !$g['list'] || (bool)array_filter($g['list'], fn($x) => $x['pay'] !== null)] + $g;
                },
            ],
            'paySharedSet' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'ids' => ['type' => 'array', 'of' => 'ulid', 'min' => 1, 'max' => 2000], 'on' => 'bool'],
                'ret' => '{ vs: string; count: number }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $rows = array_values(array_filter(Rows::entries($race['id']), fn($e) => in_array($e['id'], $a['ids'], true) && $e['status'] !== 'cancelled'));
                    if (!$rows) throw new ApiError('NOT_FOUND');
                    if ($a['on']) {
                        if (count(array_unique(array_map(fn($e) => $e['fee']['cur'], array_filter($rows, fn($e) => !$e['paid'] && ($e['fee']['amount'] ?? 0) > 0)))) > 1)
                            throw new ApiError('VALIDATION', I18n::t('pay.why_mixed'));
                        $vs = EntryToolsApi::clubVs($race);
                        foreach ($rows as $e) Db::update('entries', ['vs' => $vs, 'updated_at' => time()], 'id = ?', [$e['id']]);
                        Audit::log('pay.shared', null, ['vs' => $vs, 'count' => count($rows)], $race['id']);
                        return ['vs' => $vs, 'count' => count($rows)];
                    }
                    // zrušit společnou: vlastní VS pryč jen u přihlášek, jejichž VS sdílí víc přihlášek
                    $cnt = [];
                    foreach (Rows::entries($race['id']) as $e) if ($e['status'] !== 'cancelled') $cnt[$e['vs_eff']] = ($cnt[$e['vs_eff']] ?? 0) + 1;
                    $n = 0;
                    foreach ($rows as $e) if (($cnt[$e['vs_eff']] ?? 0) > 1) $n += Db::update('entries', ['vs' => null, 'updated_at' => time()], 'id = ?', [$e['id']]);
                    Audit::log('pay.shared_off', null, ['count' => $n], $race['id']);
                    return ['vs' => '', 'count' => $n];
                },
            ],
        ];
    }
}
