<?php
declare(strict_types=1);

namespace Sup\Domain;

/**
 * Plánovač vyřazovacího formátu – převzatý beze změny pravidel z 0.21 (Race\Planner, nový systém 0.19). Čistá funkce bez databáze: z počtu závodníků a omezení disciplíny sestaví
 * všechny rozumné plány kol, ohodnotí je a vrátí nejlepší (doporučený + alternativy).
 *
 * Pravidlo postupu Q + q (jako plavání / atletika): z každé rozjížďky postupuje prvních Q (podle umístění v rozjížďce), s časomírou navíc
 * q nejrychlejších z ostatních napříč rozjížďkami. Bez časomíry je q = 0 – rozjížďky se nikdy neporovnávají, takže postup i rozdělení do
 * finále A, B… jdou vždy po celých „místech z každé rozjížďky“ (počty jsou násobky počtu rozjížděk). Nasazení na hraně postupu tím mizí.
 *
 * Omezení (c): hmin / hmax = nejméně / nejvíc v rozjížďce, tol = povolené přeplnění rozjížďky i finále (0–2, s penalizací),
 * fsize = velikost finále, finals = počet finále (0 = tolik, aby jeli všichni), ll = lucky losers (místa ve vyšším finále), timed,
 * minRaces = kolik jízd má mít každý aspoň (1 = stačí finále), rounds = nejvýš kol včetně finále, elim = nejmenší podíl vyřazených
 * v kole mezi kvalifikacemi.
 */
final class Planner
{
    public const STYLES = ['fast', 'bal', 'more'];
    public const STYLE_NAMES = ['fast' => 'Rychlý', 'bal' => 'Vyvážený', 'more' => 'Víc jízd'];
    /** Styl: [cena kola, nejvyšší podíl vyřazených v kole bez velké penalizace]. */
    private const STYLE = ['fast' => [80, 1.0], 'bal' => [80, 0.65], 'more' => [45, 0.5]];
    public const KINDS = [0 => 'Jen finále', 1 => 'Rozjížďky → finále', 2 => 'Se semifinále', 3 => 'S další kvalifikací', 4 => 'Se 2 dalšími kvalifikacemi'];

    /** Váhy skóre (menší = lepší). */
    public static array $W = ['round' => 80, 'heat' => 6, 'tol' => 12, 'q' => 3, 'short' => 25, 'over' => 12, 'q1' => 40, 'tiny' => 40, 'ratio' => 120, 'brutal' => 1000, 'finals' => 40];

    /** Omezení plánovače z formátu disciplíny / kategorie (Heats::norm): velikost rozjížďky, nejméně v ní, přeplnění, finále, LL, časy, min. jízd (0.19.2). */
    public static function limits(array $cfg): array
    {
        $size = max(2, (int) ($cfg['size'] ?? 8));
        return self::norm(['hmax' => $size, 'hmin' => (int) ($cfg['hmin'] ?? 0) ?: (int) ceil($size * 0.6), 'tol' => (int) ($cfg['tol'] ?? 1), 'fsize' => (int) ($cfg['fsize'] ?? $size),
            'finals' => (int) ($cfg['finals'] ?? 0), 'll' => (int) ($cfg['ll'] ?? 0), 'timed' => (bool) ($cfg['timed'] ?? true), 'minRaces' => (int) ($cfg['min_races'] ?? 1),
            'style' => (string) ($cfg['style'] ?? 'bal'), 'qrounds' => (int) ($cfg['qrounds'] ?? 0), 'maxFinals' => (int) ($cfg['max_finals'] ?? 4)]);
    }

    public static function norm(array $c): array
    {
        $hmax = max(2, min(30, (int) ($c['hmax'] ?? 8)));
        $fsize = max(2, min(30, (int) ($c['fsize'] ?? 0) ?: $hmax));
        return ['hmax' => $hmax, 'hmin' => max(2, min($hmax, (int) ($c['hmin'] ?? 0) ?: (int) ceil($hmax * 0.6))), 'tol' => max(0, min(2, (int) ($c['tol'] ?? 1))),
            'fsize' => $fsize, 'finals' => max(0, min(10, (int) ($c['finals'] ?? 0))), 'll' => max(0, min($fsize - 2, (int) ($c['ll'] ?? 0))),
            'timed' => (bool) ($c['timed'] ?? true), 'minRaces' => max(1, min(2, (int) ($c['minRaces'] ?? 1))),
            'rounds' => max(1, min(5, (int) ($c['rounds'] ?? 4))), 'elim' => max(0.1, min(0.5, (float) ($c['elim'] ?? 0.2))),
            // 0.19.4: styl (fast = co nejméně kol, bal = kolo vyřadí nejvýš ~65 %, more = nejvýš ~50 % a víc jízd), pevný počet kol před finále (0 = auto),
            // nejvíc finále, když jedou všichni (finals = 0)
            'style' => in_array($c['style'] ?? 'bal', self::STYLES, true) ? $c['style'] ?? 'bal' : 'bal', 'qrounds' => max(0, min(3, (int) ($c['qrounds'] ?? 0))),
            'maxFinals' => max(1, min(10, (int) ($c['maxFinals'] ?? 4)))];
    }

    /**
     * Nejlepší plány pro n závodníků: [{score, rounds[{type heat|semi, label, n, heats[], Q, q, adv}], finals[{name, n, Q, q, from, ll}], races, heats, text}].
     * První je doporučený. Prázdné pole = nikdo.
     */
    public static function plans(int $n, array $c, int $k = 3): array
    {
        if ($n < 1) return [];
        $c = self::norm($c);
        $memo = [];
        $all = self::tails($n, $c['rounds'], true, $c, $memo);
        usort($all, fn($a, $b) => $a['score'] <=> $b['score'] ?: count($a['rounds']) <=> count($b['rounds']));
        if (!$all) return [];
        // 0.19.4: doporučený = nejlepší (s pevným počtem kol jen s ním); alternativy = nejlepší pro jiný počet kol (strukturně různé)
        $rec = null;
        if ($c['qrounds']) foreach ($all as $p) if (count($p['rounds']) === $c['qrounds']) { $rec = $p; break; }
        $unmet = $c['qrounds'] && !$rec;
        $rec ??= $all[0];
        $pick = [$rec]; $seen = [self::sig($rec) => true]; $byR = [count($rec['rounds']) => true];
        foreach ($all as $p) {   // nejdřív jiný počet kol
            if (count($pick) >= $k) break;
            $R = count($p['rounds']);
            if (isset($byR[$R])) continue;
            $byR[$R] = true; $seen[self::sig($p)] = true; $pick[] = $p;
        }
        foreach ($all as $p) {   // doplnit, kdyby různých počtů kol nebylo dost
            if (count($pick) >= $k) break;
            if (isset($seen[self::sig($p)])) continue;
            $seen[self::sig($p)] = true; $pick[] = $p;
        }
        $rest = array_slice($pick, 1);
        usort($rest, fn($a, $b) => count($a['rounds']) <=> count($b['rounds']) ?: $a['score'] <=> $b['score']);
        $out = [];
        foreach (array_merge([$rec], $rest) as $i => $p) $out[] = self::finish($p, $n) + ['rec' => $i === 0, 'unmet' => $i === 0 && $unmet];
        return $out;
    }

    /** Doporučený plán (nebo null). */
    public static function best(int $n, array $c): ?array { return self::plans($n, $c, 1)[0] ?? null; }

    private static function sig(array $p): string
    {
        return json_encode([array_map(fn($r) => [$r['heats'], $r['Q'], $r['q']], $p['rounds']), array_column($p['finals'], 'n')]);
    }

    /** Velikosti h rozjížděk pro n závodníků (co nejrovnoměrněji). */
    public static function sizes(int $n, int $h): array
    {
        $out = [];
        for ($i = 0; $i < $h; $i++) $out[] = intdiv($n, $h) + ($i < $n % $h ? 1 : 0);
        return $out;
    }

    /**
     * Všechna pokračování pro n závodníků se zbývajícími $depth koly (včetně finále). $first = první kolo (min. počet jízd).
     * Pokračování: {rounds[], finals[], score}.
     */
    private static function tails(int $n, int $depth, bool $first, array $c, array &$memo): array
    {
        $key = "$n|$depth|" . ($first ? 1 : 0);
        if (isset($memo[$key])) return $memo[$key];
        $W = self::$W;
        [$W['round'], $cap] = self::STYLE[$c['style']];
        $styled = fn(float $ratio) => max(0, $ratio - $cap) * 3000;   // 0.19.4: kolo vyřadí víc, než styl dovolí
        $out = [];
        $fmax = $c['fsize'] + $c['tol'];
        // rovnou finále (všichni v jednom)
        if ($n <= $fmax && (!$first || $c['minRaces'] < 2 || $n < 2 * max(2, $c['hmin']))) {
            $out[] = ['rounds' => [], 'finals' => [['n' => $n, 'Q' => 0, 'q' => 0, 'll' => 0, 'a' => 1, 'b' => $n]],
                'score' => $W['round'] + max(0, $n - $c['fsize']) * $W['over'] + ($n < 2 ? $W['tiny'] : 0)];
        }
        if ($depth >= 2) {
            $hLo = max(2, (int) ceil($n / ($c['hmax'] + $c['tol'])));
            $hHi = intdiv($n, $c['hmin']);
            for ($h = $hLo; $h <= $hHi; $h++) {
                $sz = self::sizes($n, $h);
                if (min($sz) < $c['hmin']) continue;
                $over = array_sum(array_map(fn($s) => max(0, $s - $c['hmax']), $sz));
                $base = $W['round'] + $h * $W['heat'] + $over * $W['tol'];
                $round = ['n' => $n, 'heats' => $sz];
                // a) z tohoto kola rovnou do finále
                $fin = self::finalsFrom($n, $h, $c);
                if ($fin) {
                    $in = array_sum(array_column($fin['finals'], 'n'));
                    $useful = $in < $n || $c['finals'] === 0 || $c['minRaces'] >= 2 || count($fin['finals']) > 1;
                    if ($useful) {
                        $r = $round + ['Q' => $fin['finals'][0]['Q'], 'q' => $fin['finals'][0]['q'], 'adv' => $in];
                        // kolo, které vyřadí víc než ~55 % (např. 100 → finále 10 po jednom z rozjížďky), raději se semifinále
                        $ratio = 1 - $in / $n;
                        $pen = max(0, $ratio - 0.5) ** 2 * $W['brutal'] + ($r['Q'] === 1 && $h >= 3 ? $W['q1'] : 0) + ($r['Q'] === 0 ? 3 * $W['q1'] : 0) + $styled($ratio);
                        $out[] = ['rounds' => [$r], 'finals' => $fin['finals'], 'score' => $base + $fin['score'] + $pen];
                    }
                }
                // b) další kvalifikační kolo s m postupujícími
                if ($depth >= 3) {
                    $mHi = (int) floor($n * (1 - $c['elim']));
                    $cand = [];
                    if ($c['timed']) { for ($m = max($fmax + 1, 2 * $c['hmin']); $m <= $mHi; $m++) $cand[] = $m; }
                    else { for ($Q = 1; $Q < min($sz); $Q++) { $m = $h * $Q; if ($m > $fmax && $m <= $mHi && $m >= 2 * $c['hmin']) $cand[] = $m; } }
                    foreach ($cand as $m) {
                        $Q = intdiv($m, $h); $q = $c['timed'] ? $m - $h * $Q : 0;
                        if ($Q >= min($sz)) continue;   // z každé rozjížďky aspoň jeden vypadne
                        foreach (self::tails($m, $depth - 1, false, $c, $memo) as $t) {
                            if (!$t['rounds']) continue;   // m > velikost finále → musí následovat kolo
                            $ratio = 1 - $m / $n;
                            $pen = $q * $W['q'] + ($Q === 1 ? $W['q1'] : 0) + abs($ratio - 0.4) * $W['ratio'] * 0.5 + max(0, $ratio - 0.5) ** 2 * $W['brutal'] + $styled($ratio);
                            $out[] = ['rounds' => array_merge([$round + ['Q' => $Q, 'q' => $q, 'adv' => $m]], $t['rounds']), 'finals' => $t['finals'], 'score' => $base + $pen + $t['score']];
                        }
                    }
                }
            }
        }
        // jen nejlepší pokračování (pro rychlost) – pro každý počet kol zvlášť, aby zůstaly i delší plány (alternativy podle počtu kol, 0.19.4)
        usort($out, fn($a, $b) => $a['score'] <=> $b['score']);
        $keep = []; $cnt = [];
        foreach ($out as $p) { $R = count($p['rounds']); if (($cnt[$R] = ($cnt[$R] ?? 0) + 1) <= ($first ? 80 : 6)) $keep[] = $p; }
        $memo[$key] = $keep;
        return $memo[$key];
    }

    /**
     * Finále z kola s h rozjížďkami a n závodníky. Bez časů po celých místech z každé rozjížďky (násobky h), s časy přesně na velikost (Q + q).
     * Vyšší finále mají místa pro lucky losers (fsize − ll z kola), nejnižší celých fsize; finals = 0 → jedou všichni.
     */
    private static function finalsFrom(int $n, int $h, array $c): ?array
    {
        $W = self::$W;
        $fs = $c['fsize']; $tol = $c['tol']; $limit = $c['finals'];
        $finals = []; $r = $n; $a = 1; $score = 0;
        for ($i = 0; $r > 0 && ($limit === 0 || $i < $limit); $i++) {
            $lastAllowed = $limit === 0 ? true : $i === $limit - 1;
            $cap = ($limit === 0 ? $r > $fs + $tol : $i < $limit - 1) ? $fs - $c['ll'] : $fs;   // místa z kola (vyšší finále s místy pro LL)
            if ($lastAllowed && $limit === 0 && $r <= $fs + $tol) { $take = $r; }   // zbytek do posledního finále (nejnižší – bez hrany postupu)
            elseif ($r <= $cap) { $take = $r; }
            elseif ($c['timed']) { $take = $cap; }
            else {
                $take = $h * intdiv($cap + $tol, $h);
                if ($take > $cap + $tol) $take -= $h;
                if ($take < 2) return null;
            }
            if ($take < 2 && $i > 0) {   // jediný zbylý závodník: přidat do předchozího finále (je-li místo), jinak s omezením finále vypadne
                $pv = &$finals[$i - 1];
                if ($pv['n'] + $take <= $fs + $tol) { $score += $W['over'] * max(0, $pv['n'] + $take - $fs); $pv['n'] += $take; $pv['b'] += $take; $pv['Q'] = 0; $pv['q'] = 0; unset($pv); $r = 0; break; }
                unset($pv);
                if ($limit > 0) break;
                return null;   // finále s jediným závodníkem nejede – plán se zahodí
            }
            $Q = $c['timed'] ? intdiv($take, $h) : (int) ($take / $h);
            $q = $c['timed'] ? $take - $Q * $h : 0;
            if (!$c['timed'] && $take !== $r && $take % $h) return null;
            $rest = $take === $r && $i > 0;   // nejnižší finále se zbytkem – bez hrany postupu
            $finals[] = ['n' => $take, 'Q' => $rest ? 0 : $Q, 'q' => $rest ? 0 : $q, 'll' => 0, 'a' => $a, 'b' => $a + $take - 1];
            $target = $i === 0 ? min($n, $cap) : $take;
            if ($i === 0 && $take < $target) $score += ($target - $take) * $W['short'];
            $score += max(0, $take - $cap) * $W['over'] + $q * $W['q'] + ($take < 3 ? $W['tiny'] : 0);
            $a += $take; $r -= $take;
        }
        // 0.19.4 / 0.19.5: „finále pro všechny“ – víc než maxFinals finále je dovolené, ale penalizované (plán z jednoho kola zůstane jako alternativa)
        if ($limit === 0 && count($finals) > $c['maxFinals']) $score += (count($finals) - $c['maxFinals']) * $W['finals'];
        if ($c['ll']) foreach ($finals as $i => &$f) if ($i < count($finals) - 1) $f['ll'] = $c['ll'];
        unset($f);
        return ['finals' => $finals, 'score' => $score];
    }

    /** Doplní názvy kol, popis postupu a souhrn. */
    private static function finish(array $p, int $n): array
    {
        $R = count($p['rounds']);
        foreach ($p['rounds'] as $i => &$r) {
            $r['type'] = $R >= 2 && $i === $R - 1 ? 'semi' : 'heat';
            $r['label'] = $r['type'] === 'semi' ? 'Semifinále' : ($R >= 3 ? ($i + 1) . '. kvalifikace' : 'Rozjížďky');
            $r['rule'] = $i < $R - 1 ? self::advText($r['Q'], $r['q'], $r['adv']) : '';
        }
        unset($r);
        $last = $R ? $p['rounds'][$R - 1] : null;
        $pl = 0; $anyq = false;   // místa z každé rozjížďky už rozdělená do vyšších finále; po q se dál řadí napříč
        foreach ($p['finals'] as $i => &$f) {
            $f['name'] = 'Finále ' . chr(65 + $i);
            $f['from'] = !$last ? 'všichni' : (!$f['Q'] && !$f['q'] ? 'ostatní' : ($anyq ? 'další ' . $f['n'] . ' v pořadí napříč (místo, čas)' : self::placeText($f, $pl)));
            $pl += $f['Q'];
            if ($f['q']) $anyq = true;
        }
        unset($f);
        $heats = array_sum(array_map(fn($r) => count($r['heats']), $p['rounds'])) + count($p['finals']);
        $parts = [];
        foreach ($p['rounds'] as $r) $parts[] = $r['label'] . ' ' . count($r['heats']) . '× (' . implode(', ', array_unique($r['heats'])) . ')';
        $parts[] = implode(' + ', array_map(fn($f) => substr($f['name'], -1) . ' ' . $f['n'], $p['finals'])) === '' ? '' : 'finále ' . implode(' + ', array_map(fn($f) => substr($f['name'], -1) . ' ' . $f['n'], $p['finals']));
        $in = array_sum(array_column($p['finals'], 'n'));
        return $p + ['kind' => self::KINDS[$R] ?? ($R . ' kol před finále'), 'races' => $R + 1, 'heats' => $heats, 'out' => $n - $in, 'text' => implode(' → ', array_filter($parts)), 'score' => round($p['score'], 1)];
    }

    private static function advText(int $Q, int $q, int $m): string
    {
        return "postupuje $m: " . ($Q ? "$Q z každé rozjížďky" : '') . ($q ? " + $q nejrychlejší z ostatních" : '');
    }

    private static function placeText(array $f, int $pl): string
    {
        // místa z každé rozjížďky (a q nejrychlejších z ostatních)
        $pp = $f['Q'] ? ($f['Q'] === 1 ? ($pl + 1) . '. místo' : 'místa ' . ($pl + 1) . '–' . ($pl + $f['Q'])) . ' z každé rozjížďky' : '';
        return $pp . ($f['q'] ? ($pp ? ' + ' : '') . $f['q'] . ' nejrychlejší z ostatních' : '');
    }

    /** Plán ve tvaru schématu kol (Heats::scheme) pro zobrazení: {n, cols[], heats, ll, warn[], timed, foot}. */
    public static function toScheme(array $p, int $n, array $c): array
    {
        $c = self::norm($c);
        $cols = [];
        foreach ($p['rounds'] as $i => $r) {
            $pre = $r['type'] === 'semi' ? 'SF' : 'R';
            $last = $i === count($p['rounds']) - 1;
            $rule = $last ? implode(', ', array_map(fn($f) => $f['from'] . ' → ' . substr($f['name'], -1), $p['finals'])) : $r['rule'];
            $cols[] = ['type' => $r['type'], 'label' => $r['label'], 'people' => $r['n'], 'heats' => array_map(fn($k, $j) => ['name' => $pre . ($j + 1), 'n' => $k, 'll' => 0], $r['heats'], array_keys($r['heats'])),
                'out' => $r['n'] - $r['adv'], 'rule' => $rule];
        }
        $cols[] = ['type' => 'final', 'label' => 'Finále', 'people' => array_sum(array_column($p['finals'], 'n')),
            'heats' => array_map(fn($f) => ['name' => $f['name'], 'n' => $f['n'], 'll' => $f['ll']], $p['finals']), 'out' => null, 'rule' => ''];
        return ['n' => $n, 'cols' => $cols, 'heats' => $p['heats'], 'll' => $c['ll'], 'warn' => [], 'timed' => $c['timed'], 'text' => $p['text'], 'score' => $p['score'],
            'foot' => ($c['timed'] ? 'S časy: z každé rozjížďky postupuje Q podle umístění, k nim q nejrychlejších z ostatních.' : 'Bez časů: postupuje vždy stejný počet z každé rozjížďky – rozjížďky se neporovnávají, nasazení na hraně nerozhoduje.')
                . ' Celkem ' . $p['heats'] . ' rozjížděk · DNS / DNF / DSQ: postoupí další v pořadí.'];
    }
}
