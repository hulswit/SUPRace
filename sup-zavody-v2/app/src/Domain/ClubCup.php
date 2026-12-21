<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Core\Audit;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\I18n;

/**
 * Soutěž klubů v závodě (pravidla 0.21 Race\ClubCup beze změny). Klub nominuje soupisku (nejvýš `max` svých přihlášených závodníků;
 * nominace = entries.cup_club_id, platí jen dokud je osoba v tom klubu). Body v disciplíně = umístění v kategorii (1. místo = `first`),
 * DNF / DSQ = počet startujících v kategorii, DNS = nejvyšší počet přihlášených té kategorie mezi disciplínami soutěže.
 * Uzavřená soutěž = jen závodníci státu `nat` a redukované pořadí, otevřená = všichni a úplné pořadí. Klubu se v disciplíně započítá
 * `count` nejnižších bodů; má-li výsledky v méně než `cats` kategoriích, za každou chybějící kategorii dostane `fill` bodů místo
 * nejhoršího započteného výsledku, stejně za každý chybějící výsledek do `count`. Pořadí: nejnižší součet, při shodě víc lepších
 * hodnot (seřazené započtené body od nejnižší), jinak dělené místo. Do pořadí se zařadí klub s aspoň `min` startujícími.
 */
final class ClubCup
{
    public const GROUPS = ['Open – Muži', 'Open – Ženy', 'Děti – Chlapci', 'Děti – Dívky'];
    public const DISCS = ['L', 'S', 'T'];

    public static function defaults(): array
    {
        return ['on' => false, 'discs' => self::DISCS, 'groups' => self::GROUPS, 'max' => 8, 'min' => 2, 'count' => 4, 'cats' => 3, 'fill' => 50, 'first' => 0,
            'mode' => 'closed', 'nat' => ''];
    }

    private static function settings(array $race): array
    {
        return is_array($race['settings'] ?? null) ? $race['settings'] : (json_decode((string)($race['settings'] ?? '{}'), true) ?: []);
    }

    /** Uložené nastavení (race.settings.cup, jinak převzaté z 0.21, jinak výchozí). */
    public static function stored(array $race): array
    {
        $s = self::settings($race);
        $c = array_merge(self::defaults(), (array)($s['cup'] ?? $s['v1']['ccup'] ?? []));
        foreach (['max', 'min', 'count', 'cats', 'fill', 'first'] as $k) $c[$k] = (int)$c[$k];
        $c['on'] = (bool)$c['on'];
        $c['discs'] = array_values(array_intersect(self::DISCS, (array)$c['discs']));
        $c['groups'] = array_values((array)$c['groups']);
        $c['mode'] = $c['mode'] === 'open' ? 'open' : 'closed';
        $c['nat'] = (string)$c['nat'];
        return $c;
    }

    public static function on(array $race): bool { return self::stored($race)['on']; }

    /** Kategorie závodu použitelné v soutěži (bez prone a para). */
    public static function catNames(string $raceId): array
    {
        return array_column(Db::all('SELECT name FROM categories WHERE race_id = ? AND prone = 0 AND para = 0 ORDER BY sort', [$raceId]), 'name');
    }

    /** Disciplíny soutěže, které se v závodě konají. */
    public static function raceDiscs(string $raceId): array
    {
        $codes = array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$raceId]), 'code');
        return array_values(array_intersect(self::DISCS, $codes));
    }

    /** Výchozí stát závodu (0.21 nat_default, jinak stát federace, jinak CZE). */
    public static function homeNat(array $race): string
    {
        $nd = (string)(self::settings($race)['v1']['nat_default'] ?? '');
        if ($nd !== '' && $nd !== '-') return $nd;
        return (string)((Config::get('fed') ?? [])['nat'] ?? '') ?: 'CZE';
    }

    /** Účinné nastavení: disciplíny jen konané, stát uzavřené soutěže. */
    public static function cfg(array $race): array
    {
        $c = self::stored($race);
        $c['discs'] = array_values(array_intersect($c['discs'], self::raceDiscs($race['id'])));
        $c['nat_eff'] = $c['mode'] === 'closed' ? ($c['nat'] !== '' ? $c['nat'] : self::homeNat($race)) : '';
        return $c;
    }

    /** Kontrola a uložení nastavení. */
    public static function save(array $race, array $in): array
    {
        $c = self::stored($race);
        $c['on'] = (bool)$in['on'];
        $c['discs'] = array_values(array_intersect(self::DISCS, $in['discs']));
        $cats = self::catNames($race['id']);
        $c['groups'] = array_values(array_filter(array_unique(array_merge($cats, self::GROUPS)), fn($g) => in_array($g, $in['groups'], true)));
        foreach (['max', 'min', 'count', 'cats', 'fill', 'first'] as $k) $c[$k] = (int)$in[$k];
        $c['mode'] = $in['mode'];
        $nat = strtoupper(trim($in['nat']));
        if ($nat !== '' && !preg_match('/^[A-Z]{3}$/', $nat)) throw self::bad('nat', 'cup.e_nat');
        $c['nat'] = $nat;
        if ($c['on']) {
            if (!$c['discs']) throw self::bad('discs', 'cup.e_discs');
            if (!$c['groups']) throw self::bad('groups', 'cup.e_groups');
            if ($c['cats'] > count($c['groups'])) throw self::bad('cats', 'cup.e_cats_groups');
            if ($c['cats'] > $c['count']) throw self::bad('cats', 'cup.e_cats_count');
            if ($c['min'] > $c['max']) throw self::bad('min', 'cup.e_min');
        }
        $s = self::settings($race);
        $s['cup'] = $c;
        Db::update('races', ['settings' => json_encode($s, JSON_UNESCAPED_UNICODE)], 'id = ?', [$race['id']]);
        Audit::log('cup.cfg', $race['id'], $c, $race['id']);
        return $c;
    }

    private static function bad(string $field, string $key): ApiError
    {
        $m = I18n::t($key);
        return new ApiError('VALIDATION', $m, [$field => $m]);
    }

    /**
     * Přihlášky závodu pro soutěž: id => {id, person_id, club_id, club, cup, cat, nat, discs, bib, first, last, cancelled}.
     * Stát bez vyplnění = výchozí stát závodu.
     */
    public static function entries(array $race): array
    {
        $home = self::homeNat($race);
        $ev = [];
        foreach (Db::all('SELECT ee.entry_id, re.code FROM entry_events ee JOIN race_events re ON re.id = ee.event_id WHERE re.race_id = ?', [$race['id']]) as $x) $ev[$x['entry_id']][] = $x['code'];
        $out = [];
        foreach (Db::all("SELECT e.id, e.person_id, e.bib, e.status, e.cup_club_id, c.name AS cat, p.first_name, p.last_name, p.nation, p.club_id, cl.name AS club
            FROM entries e JOIN persons p ON p.id = e.person_id LEFT JOIN categories c ON c.id = e.category_id LEFT JOIN clubs cl ON cl.id = p.club_id
            WHERE e.race_id = ?", [$race['id']]) as $e) {
            $out[$e['id']] = ['id' => $e['id'], 'person_id' => $e['person_id'], 'club_id' => $e['club_id'], 'club' => $e['club'], 'cup' => $e['cup_club_id'],
                'cat' => (string)$e['cat'], 'nat' => $e['nation'] ?: $home, 'discs' => $ev[$e['id']] ?? [], 'bib' => $e['bib'] !== null ? (int)$e['bib'] : null,
                'first' => $e['first_name'], 'last' => $e['last_name'], 'cancelled' => $e['status'] === 'cancelled'];
        }
        return $out;
    }

    /** Soupisky: club_id => {club, ids[]} – jen platné nominace (stejný klub, neodhlášení, u uzavřené soutěže jen stát). */
    public static function teams(array $race, ?array $ents = null): array
    {
        $c = self::cfg($race);
        $ents ??= self::entries($race);
        $out = [];
        foreach ($ents as $e) {
            if (!$e['cup'] || $e['cancelled'] || $e['cup'] !== $e['club_id']) continue;
            if ($c['nat_eff'] !== '' && $e['nat'] !== $c['nat_eff']) continue;
            $out[$e['cup']] ??= ['club' => (string)$e['club'], 'ids' => []];
            $out[$e['cup']]['ids'][] = $e['id'];
        }
        uasort($out, fn($a, $b) => strcmp(Clubs::norm($a['club']), Clubs::norm($b['club'])));
        return $out;
    }

    /** Kandidáti na soupisku klubu: přihlášení závodníci klubu s příznakem nominace a důvodem, proč nejde nominovat. */
    public static function candidates(array $race, string $clubId, ?array $ents = null): array
    {
        $c = self::cfg($race);
        $ents ??= self::entries($race);
        $out = [];
        foreach ($ents as $e) {
            if ($e['cancelled'] || $e['club_id'] !== $clubId) continue;
            $why = '';
            if ($c['nat_eff'] !== '' && $e['nat'] !== $c['nat_eff']) $why = I18n::t('cup.why_nat', ['n' => $c['nat_eff']]);
            elseif (!in_array($e['cat'], $c['groups'], true)) $why = I18n::t('cup.why_cat');
            elseif (!array_intersect($e['discs'], $c['discs'])) $why = I18n::t('cup.why_disc');
            $out[] = ['id' => $e['id'], 'first' => $e['first'], 'last' => $e['last'], 'bib' => $e['bib'], 'cat' => $e['cat'], 'nat' => $e['nat'],
                'discs' => array_values(array_intersect($c['discs'], $e['discs'])), 'on' => $e['cup'] === $clubId && $why === '', 'why' => $why];
        }
        usort($out, fn($a, $b) => strcmp(Clubs::norm($a['last'] . ' ' . $a['first']), Clubs::norm($b['last'] . ' ' . $b['first'])));
        return $out;
    }

    /** Uloží soupisku klubu (celý seznam). Vrací ids nominovaných. */
    public static function setTeam(array $race, string $clubId, array $ids): array
    {
        $c = self::cfg($race);
        if (!$c['on']) throw ApiError::of('VALIDATION', 'cup.off');
        if ($race['status'] === 'archive') throw ApiError::of('VALIDATION', 'cup.archived');
        $ids = array_values(array_unique($ids));
        if (count($ids) > $c['max']) throw self::bad('ids', 'cup.e_max');
        $cand = array_column(self::candidates($race, $clubId), null, 'id');
        foreach ($ids as $id) {
            if (!isset($cand[$id])) throw self::bad('ids', 'cup.e_not_club');
            if ($cand[$id]['why'] !== '') { $m = $cand[$id]['first'] . ' ' . $cand[$id]['last'] . ': ' . $cand[$id]['why']; throw new ApiError('VALIDATION', $m, ['ids' => $m]); }
        }
        $before = array_column(Db::all('SELECT id FROM entries WHERE race_id = ? AND cup_club_id = ?', [$race['id'], $clubId]), 'id');
        Db::exec('UPDATE entries SET cup_club_id = NULL WHERE race_id = ? AND cup_club_id = ?', [$race['id'], $clubId]);
        foreach ($ids as $id) Db::exec('UPDATE entries SET cup_club_id = ? WHERE id = ? AND race_id = ?', [$clubId, $id, $race['id']]);
        sort($before); $after = $ids; sort($after);
        if ($before !== $after) Audit::log('cup.team', $clubId, ['added' => count(array_diff($after, $before)), 'removed' => count(array_diff($before, $after))], $race['id']);
        return $ids;
    }

    /**
     * Výsledky disciplín soutěže po kategoriích (u uzavřené soutěže jen závodníci státu, redukované pořadí):
     * [disc => [cat => {rows: [id => {rank, status, orig}], complete, starters}]].
     */
    private static function results(array $race, array $c, array $ents): array
    {
        $res = Results::forRace($race, Results::people($race, 'organizer'));
        $out = [];
        foreach ($res['events'] as $ev) {
            if (!in_array($ev['code'], $c['discs'], true)) continue;
            foreach ($ev['groups'] as $g) {
                $byCat = [];
                foreach ($g['rows'] as $r) {
                    $e = $ents[$r['id']] ?? null;
                    if (!$e || !in_array($e['cat'], $c['groups'], true)) continue;
                    if ($c['nat_eff'] !== '' && $e['nat'] !== $c['nat_eff']) continue;
                    $byCat[$e['cat']][] = $r;
                }
                foreach ($byCat as $cat => $rows) {
                    $i = 0; $place = 0; $prev = null; $by = [];
                    foreach ($rows as $r) {
                        $rank = $r['rank'];
                        if ($rank !== null) { $i++; if ($prev === null || $rank !== $prev) $place = $i; $prev = $rank; $rank = $place; }
                        $by[$r['id']] = ['rank' => $rank, 'status' => (string)$r['status'], 'orig' => $r['rank']];
                    }
                    $out[$ev['code']][$cat] = ['rows' => $by, 'complete' => (bool)$g['complete'],
                        'starters' => count(array_filter($rows, fn($r) => !in_array($r['status'], ['DNS', 'WAIT'], true)))];
                }
            }
        }
        return $out;
    }

    /** Pořadí soutěže klubů; null = soutěž není vypsaná. */
    public static function compute(array $race): ?array
    {
        $c = self::cfg($race);
        if (!$c['on']) return null;
        $ents = self::entries($race);
        $nat = $c['nat_eff'];
        $grp = self::results($race, $c, $ents);
        $pool = array_filter($ents, fn($e) => !$e['cancelled'] && ($nat === '' || $e['nat'] === $nat));
        $dns = [];
        foreach ($c['groups'] as $g) {
            $mx = 0;
            foreach ($c['discs'] as $d) $mx = max($mx, count(array_filter($pool, fn($p) => $p['cat'] === $g && in_array($d, $p['discs'], true))));
            $dns[$g] = $mx;
        }
        $complete = true;
        foreach ($c['discs'] as $d) foreach ($c['groups'] as $g) {
            $has = array_filter($pool, fn($p) => $p['cat'] === $g && in_array($d, $p['discs'], true));
            if ($has && empty($grp[$d][$g]['complete'])) $complete = false;
        }
        $clubs = [];
        foreach (self::teams($race, $ents) as $k => $t) {
            $started = []; $discs = []; $total = 0; $vals = []; $pendingAny = false;
            foreach ($c['discs'] as $d) {
                $items = []; $pending = false;
                foreach ($t['ids'] as $id) {
                    $p = $ents[$id];
                    if (!in_array($p['cat'], $c['groups'], true) || !in_array($d, $p['discs'], true)) continue;
                    $G = $grp[$d][$p['cat']] ?? null;
                    $r = $G['rows'][$id] ?? null;
                    if (!$r) { $pending = true; continue; }
                    $st = $r['status'];
                    if ($st === 'DNS') $pt = $dns[$p['cat']];
                    elseif ($st === 'DNF' || $st === 'DSQ') { $pt = max(1, $G['starters']); $started[$id] = true; }
                    elseif ($r['rank'] !== null && $st === '') { $pt = $r['rank'] === 1 ? $c['first'] : $r['rank']; $started[$id] = true; }
                    else { $pending = true; if ($st === 'RUN') $started[$id] = true; continue; }
                    $items[] = ['id' => $id, 'cat' => $p['cat'], 'pts' => $pt, 'status' => $st, 'place' => $st === '' ? $r['rank'] : null, 'orig' => $r['orig'], 'prov' => empty($G['complete'])];
                }
                usort($items, fn($a, $b) => $a['pts'] <=> $b['pts'] ?: strcmp($a['cat'], $b['cat']));
                $cats = count(array_unique(array_column($items, 'cat')));
                $miss = max(0, $c['cats'] - $cats);
                $take = min(count($items), max(0, $c['count'] - $miss));
                foreach ($items as $i => &$it) $it['counted'] = $i < $take;
                unset($it);
                $fills = $c['count'] - $take;
                $sum = 0; $dv = [];
                foreach ($items as $it) if ($it['counted']) { $sum += $it['pts']; $dv[] = $it['pts']; }
                $sum += $fills * $c['fill'];
                for ($i = 0; $i < $fills; $i++) $dv[] = $c['fill'];
                $discs[$d] = ['sum' => $sum, 'items' => $items, 'fills' => $fills, 'miss_cats' => min($miss, $fills), 'cats' => $cats, 'pending' => $pending];
                $total += $sum; $vals = array_merge($vals, $dv);
                if ($pending) $pendingAny = true;
            }
            sort($vals);
            $n = count($started);
            $clubs[] = ['club_id' => $k, 'club' => $t['club'], 'members' => $t['ids'], 'started' => $n, 'eligible' => $n >= $c['min'], 'total' => $total, 'vals' => $vals,
                'discs' => $discs, 'pending' => $pendingAny, 'rank' => null, 'tie' => false];
        }
        usort($clubs, function ($a, $b) {
            if ($a['eligible'] !== $b['eligible']) return $a['eligible'] ? -1 : 1;
            return [$a['total'], $a['vals']] <=> [$b['total'], $b['vals']] ?: strcmp(Clubs::norm($a['club']), Clubs::norm($b['club']));
        });
        $prev = null;
        foreach ($clubs as $i => &$x) {
            if (!$x['eligible']) continue;
            $x['rank'] = $prev && $prev['total'] === $x['total'] && $prev['vals'] === $x['vals'] ? $prev['rank'] : $i + 1;
            $x['tie'] = $prev !== null && $prev['total'] === $x['total'];
            $prev = $x;
        }
        unset($x);
        $cfg = array_intersect_key($c, array_flip(['discs', 'groups', 'max', 'min', 'count', 'cats', 'fill', 'first', 'mode']));
        $cfg['nat'] = $nat;
        return ['cfg' => $cfg, 'complete' => $complete && !array_filter($clubs, fn($x) => $x['pending']), 'clubs' => $clubs, 'dns' => $dns];
    }

    /** List exportu „Soutěž klubů“ (jména podle pohledu exportu). */
    public static function sheet(array $cup, array $people): array
    {
        $c = $cup['cfg'];
        $t = fn(string $k, array $p = []) => I18n::t($k, $p);
        $rows = [[$t('cup.title') . ($cup['complete'] ? '' : ' (' . $t('cup.prov') . ')') . ' – ' . ($c['nat'] !== '' ? $t('cup.closed_n', ['n' => $c['nat']]) : $t('cup.open'))], []];
        $rows[] = array_merge([$t('x.rank'), $t('x.club')], $c['discs'], [$t('cup.total')]);
        foreach ($cup['clubs'] as $x) {
            $r = [$x['rank'] ?? '', $x['club']];
            foreach ($c['discs'] as $d) $r[] = $x['discs'][$d]['sum'];
            $r[] = $x['eligible'] ? $x['total'] : $t('cup.few', ['n' => $c['min']]);
            $rows[] = $r;
        }
        $rows[] = [];
        $rows[] = [$t('x.club'), $t('cup.disc'), $t('x.bib'), $t('x.last'), $t('x.first'), $t('x.group'), $t('x.rank'), $t('cup.pts'), $t('cup.counted')];
        foreach ($cup['clubs'] as $x) foreach ($c['discs'] as $d) {
            $D = $x['discs'][$d];
            foreach ($D['items'] as $it) {
                $p = $people[$it['id']] ?? ['bib' => null, 'last' => '', 'first' => ''];
                $rows[] = [$x['club'], $d, $p['bib'], $p['last'], $p['first'], $it['cat'], $it['status'] !== '' ? $it['status'] : $it['place'], $it['pts'], $it['counted'] ? $t('x.yes') : ''];
            }
            for ($i = 0; $i < $D['fills']; $i++) $rows[] = [$x['club'], $d, '', $i < $D['miss_cats'] ? $t('cup.fill_cat') : $t('cup.fill_res'), '', '', '', $c['fill'], $t('x.yes')];
        }
        return $rows;
    }

    /** Převod nominací z 0.21 (entries.team_name = klíč klubu) na cup_club_id – jen když klíč odpovídá klubu osoby. */
    public static function adoptLegacy(\PDO $db): int
    {
        $n = 0;
        $q = $db->query("SELECT e.id, e.team_name, cl.id AS club_id, cl.name FROM entries e JOIN persons p ON p.id = e.person_id JOIN clubs cl ON cl.id = p.club_id
            WHERE e.team_name <> '' AND e.cup_club_id IS NULL");
        $up = $db->prepare('UPDATE entries SET cup_club_id = ? WHERE id = ?');
        foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $a = str_replace(' ', '', Clubs::norm($r['team_name'])); $b = str_replace(' ', '', Clubs::norm($r['name']));
            $alias = $db->prepare('SELECT 1 FROM club_aliases WHERE club_id = ? AND REPLACE(alias, \' \', \'\') = ?');
            $alias->execute([$r['club_id'], $a]);
            if ($a !== '' && ($a === $b || $alias->fetchColumn())) { $up->execute([$r['club_id'], $r['id']]); $n++; }
        }
        return $n;
    }
}
