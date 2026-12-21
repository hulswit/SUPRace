<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Db;
use Sup\Domain\ClubCup;
use Sup\Domain\Results;

/** Soutěž klubů (2.7.0, pravidla 0.21): nastavení, soupisky klubů, pořadí. */
final class CupApi
{
    public const CFG = '{ on: boolean; discs: ("L" | "S" | "T")[]; groups: string[]; max: number; min: number; count: number; cats: number; fill: number; first: number; mode: "open" | "closed"; nat: string }';
    public const RESULT = '{ cfg: { discs: string[]; groups: string[]; max: number; min: number; count: number; cats: number; fill: number; first: number; mode: string; nat: string }; complete: boolean; '
        . 'clubs: { club_id: string; club: string; members: string[]; started: number; eligible: boolean; total: number; rank: number | null; tie: boolean; pending: boolean; '
        . 'discs: Record<string, { sum: number; fills: number; miss_cats: number; cats: number; pending: boolean; items: { id: string; cat: string; pts: number; status: string; place: number | null; orig: number | null; prov: boolean; counted: boolean }[] }> }[]; dns: Record<string, number> }';

    private static function race(string $id): array
    {
        return Db::one('SELECT * FROM races WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
    }

    public static function fns(): array
    {
        return [
            'cupState' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => '{ cfg: ' . self::CFG . '; nat: string; home_nat: string; cats: string[]; discs: string[]; result: ' . self::RESULT . ' | null; '
                    . 'people: Record<string, { bib: number | null; first: string | null; last: string | null; cat: string }>; '
                    . 'teams: { club_id: string; club: string; ids: string[] }[]; other_clubs: { club_id: string; club: string; n: number }[] }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $cfg = ClubCup::cfg($race);
                    $ents = ClubCup::entries($race);
                    $teams = ClubCup::teams($race, $ents);
                    $people = [];
                    foreach ($ents as $e) $people[$e['id']] = ['bib' => $e['bib'], 'first' => $e['first'], 'last' => $e['last'], 'cat' => $e['cat']];
                    $other = [];
                    foreach ($ents as $e) {
                        if ($e['cancelled'] || !$e['club_id'] || isset($teams[$e['club_id']])) continue;
                        if ($cfg['nat_eff'] !== '' && $e['nat'] !== $cfg['nat_eff']) continue;
                        $other[$e['club_id']] ??= ['club_id' => $e['club_id'], 'club' => (string)$e['club'], 'n' => 0];
                        $other[$e['club_id']]['n']++;
                    }
                    usort($other, fn($x, $y) => strcmp(\Sup\Domain\Clubs::norm($x['club']), \Sup\Domain\Clubs::norm($y['club'])));
                    $st = ClubCup::stored($race);
                    return ['cfg' => $st, 'nat' => $cfg['nat_eff'], 'home_nat' => ClubCup::homeNat($race), 'cats' => ClubCup::catNames($race['id']), 'discs' => ClubCup::raceDiscs($race['id']),
                        'result' => $cfg['on'] ? ClubCup::compute($race) : null, 'people' => $people,
                        'teams' => array_map(fn($k, $t) => ['club_id' => $k, 'club' => $t['club'], 'ids' => $t['ids']], array_keys($teams), $teams), 'other_clubs' => array_values($other)];
                },
            ],
            'cupCfgSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'on' => 'bool', 'discs' => ['type' => 'array', 'of' => ['type' => 'enum', 'values' => ClubCup::DISCS], 'max' => 3],
                    'groups' => ['type' => 'array', 'of' => ['type' => 'string', 'max' => 80], 'max' => 30],
                    'max' => ['type' => 'int', 'min' => 1, 'max' => 50], 'min' => ['type' => 'int', 'min' => 1, 'max' => 50], 'count' => ['type' => 'int', 'min' => 1, 'max' => 20],
                    'cats' => ['type' => 'int', 'min' => 0, 'max' => 12], 'fill' => ['type' => 'int', 'min' => 0, 'max' => 999], 'first' => ['type' => 'int', 'min' => 0, 'max' => 99],
                    'mode' => ['type' => 'enum', 'values' => ['open', 'closed']], 'nat' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => '']],
                'ret' => self::CFG,
                'run' => fn(array $a) => ClubCup::save(self::race($a['race_id']), $a),
            ],
            'cupCandidates' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid', 'club_id' => 'ulid'],
                'ret' => '{ id: string; first: string; last: string; bib: number | null; cat: string; nat: string; discs: string[]; on: boolean; why: string }[]',
                'run' => fn(array $a) => ClubCup::candidates(self::race($a['race_id']), $a['club_id']),
            ],
            'cupTeamSave' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'club_id' => 'ulid', 'ids' => ['type' => 'array', 'of' => 'ulid', 'max' => 50]],
                'ret' => 'string[]',
                'run' => fn(array $a) => ClubCup::setTeam(self::race($a['race_id']), $a['club_id'], $a['ids']),
            ],
        ];
    }

    /** Pro export výsledků: list soutěže, je-li vypsaná a má kluby. */
    public static function sheet(array $race): ?array
    {
        $cup = ClubCup::compute($race);
        if (!$cup || !$cup['clubs']) return null;
        return ClubCup::sheet($cup, Results::people($race, 'export'));
    }
}
