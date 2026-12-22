<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Domain\Racers;
use Sup\Fed\RankRequests;
use Sup\Fed\Ranking;

/**
 * Žádosti o započítání závodu mimo federaci do rankingu (2.9.14, jako 0.21): závodník v účtu (racerRank*) a správce (rankReq*).
 * Doklad (výsledková listina) vidí jen správce.
 */
final class RankReqApi
{
    private const VIEW = '{ id: string; race: string; date: string; place: string; disc: string; category: string; place_no: number; starters: number | null; url: string; has_file: boolean; '
        . 'file_name: string; note: string; status: string; answer: string; value: number | null; pts: number | null; created_at: number; resolved_at: number | null }';
    private const ADMIN = '(' . self::VIEW . ' & { person: { id: string; name: string; year: number | null; club: string; member: boolean; member_no: string; nat: string }; email: string; gender: string; '
        . 'race_id: string | null; resolved_by: string; value_open: number; value_sport: number; suggest: string | null })';
    private const MINE = '{ list: ' . self::VIEW . '[]; from: string; weeks: number; can: boolean; gender: string }';

    private static function mine(): array
    {
        $r = Racers::require();
        $pid = $r['account']['person_id'];
        $g = $pid ? (string)Db::val('SELECT gender FROM persons WHERE id = ?', [$pid]) : '';
        return ['list' => RankRequests::ofPerson($pid), 'from' => Ranking::from(date('Y-m-d')), 'weeks' => Ranking::weeks(), 'can' => (bool)$pid, 'gender' => $g];
    }

    private static function actor(): string
    {
        $u = Auth::user();
        return $u ? ((string)$u['name'] ?: (string)$u['email']) : 'správce';
    }

    public static function fns(): array
    {
        return [
            'racerRankReqs' => ['auth' => 'racer', 'ret' => self::MINE, 'run' => fn() => self::mine()],
            'racerRankReqCreate' => [
                'auth' => 'racer', 'write' => true, 'rate' => [20, 3600],
                'args' => ['race_name' => ['type' => 'string', 'max' => 190], 'date_from' => ['type' => 'string', 'max' => 10], 'place' => ['type' => 'string', 'max' => 190, 'opt' => true, 'def' => ''],
                    'disc' => ['type' => 'string', 'max' => 2], 'category' => ['type' => 'string', 'max' => 20], 'place_no' => ['type' => 'int', 'min' => 0, 'max' => 999],
                    'starters' => ['type' => 'int', 'min' => 0, 'max' => 9999, 'opt' => true, 'null' => true, 'def' => null],
                    'result_url' => ['type' => 'string', 'max' => 300, 'opt' => true, 'def' => ''], 'note' => ['type' => 'string', 'max' => 1000, 'opt' => true, 'def' => ''],
                    'file' => ['type' => 'string', 'max' => 3_600_000, 'opt' => true, 'def' => ''], 'file_name' => ['type' => 'string', 'max' => 190, 'opt' => true, 'def' => '']],
                'ret' => self::MINE,
                'run' => function (array $a) {
                    $r = Racers::require();
                    $p = $r['account']['person_id'] ? Db::one('SELECT * FROM persons WHERE id = ?', [$r['account']['person_id']]) : null;
                    if (!$p) throw new ApiError('VALIDATION', 'Účet zatím není propojený se závodníkem v evidenci.');
                    RankRequests::create($p, $r['account'], $a);
                    return self::mine();
                },
            ],
            'racerRankReqCancel' => [
                'auth' => 'racer', 'write' => true,
                'args' => ['id' => 'ulid'],
                'ret' => self::MINE,
                'run' => function (array $a) {
                    $r = Racers::require();
                    RankRequests::cancel($a['id'], (string)$r['account']['person_id']);
                    return self::mine();
                },
            ],
            'rankReqs' => [
                'auth' => 'admin',
                'ret' => '{ open: ' . self::ADMIN . '[]; done: ' . self::ADMIN . '[]; ext: { id: string; name: string; date_from: string; place: string; hidden: boolean; on: boolean; open: number; sport: number }[] }',
                'run' => fn() => RankRequests::admin(),
            ],
            'rankReqFile' => [
                'auth' => 'admin',
                'args' => ['id' => 'ulid'],
                'ret' => '{ name: string; mime: string; data: string }',
                'run' => fn(array $a) => RankRequests::file($a['id']),
            ],
            'rankReqApprove' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => 'ulid', 'race_id' => ['type' => 'ulid', 'opt' => true],
                    'race' => ['type' => 'object', 'opt' => true, 'props' => ['name' => ['type' => 'string', 'max' => 190, 'opt' => true, 'def' => ''], 'date_from' => ['type' => 'string', 'max' => 10, 'opt' => true, 'def' => ''],
                        'place' => ['type' => 'string', 'max' => 190, 'opt' => true, 'def' => ''], 'country' => ['type' => 'string', 'max' => 40, 'opt' => true, 'def' => ''], 'hidden' => ['type' => 'bool', 'opt' => true, 'def' => true]]],
                    'open' => ['type' => 'int', 'min' => 0, 'max' => 100000], 'sport' => ['type' => 'int', 'min' => 0, 'max' => 100000],
                    'place_no' => ['type' => 'int', 'min' => 0, 'max' => 999, 'opt' => true, 'def' => 0], 'category' => ['type' => 'string', 'max' => 20, 'opt' => true, 'def' => ''],
                    'answer' => ['type' => 'string', 'max' => 1000, 'opt' => true, 'def' => '']],
                'ret' => '{ race_id: string }',
                'run' => fn(array $a) => RankRequests::approve($a, self::actor()),
            ],
            'rankReqReject' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => 'ulid', 'answer' => ['type' => 'string', 'max' => 1000]],
                'ret' => 'null',
                'run' => function (array $a) { RankRequests::reject($a['id'], $a['answer'], self::actor()); return null; },
            ],
        ];
    }
}
