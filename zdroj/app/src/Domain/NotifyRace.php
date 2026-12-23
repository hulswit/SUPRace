<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\PublicApi;
use Sup\Core\Db;
use Sup\Core\I18n;

/**
 * Upozornění v den závodu (2.9.13, jako 0.21 Notify::raceDay): závodníkům s účtem a pořadatelům.
 *  - závodník (druh raceday): nasazení do rozjížďky (číslo jízdy, čas, dráha), blížící se start (≤ 2 jízdy před ním nebo ≤ 15 min
 *    podle harmonogramu), výsledek jízdy s postupem (Q / q / → finále / LL; q? se čeká), dojezd v long distance (čas, průběžné pořadí);
 *  - pořadatel (druh race_ops): výsledky z časomíry čekají na potvrzení, kolize zápisů z telefonů.
 * Počítá se z veřejného (potvrzeného) stavu – závodník se nedozví nic, co ještě není na veřejném webu. Každé upozornění jen jednou (dedupe).
 * Spouští se po každém zápisu závodu v den závodu (po odeslání odpovědi) a každým během cronu (blížící se start podle času).
 */
final class NotifyRace
{
    /** Závody změněné tímto požadavkem (Kernel::exec). */
    private static array $touched = [];
    /** Pro testy: pevný „teď“ (unix s). */
    public static ?int $now = null;

    public static function touch(string $raceId): void { self::$touched[$raceId] = true; }

    private static function now(): int { return self::$now ?? time(); }

    /** Závod je „v den závodu“: od předchozího dne do posledního dne, ne závod mimo aplikaci ani příprava. */
    public static function active(array $race): bool
    {
        if ((int)$race['external'] || !in_array($race['status'], ['reg', 'live', 'done'], true)) return false;
        $d = date('Y-m-d', self::now());
        $from = date('Y-m-d', (int)strtotime($race['date_from'] . ' -1 day'));
        return $d >= $from && $d <= ($race['date_to'] ?: $race['date_from']);
    }

    /** Po odpovědi (Kernel): projde závody změněné požadavkem. */
    public static function afterResponse(): void
    {
        if (!self::$touched) return;
        $ids = array_keys(self::$touched);
        self::$touched = [];
        try {
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
            foreach ($ids as $id) if (($r = Db::one('SELECT * FROM races WHERE id = ?', [$id])) && self::active($r)) self::scan($r);
        } catch (\Throwable $e) { Notify::log('raceday', $e); }
    }

    /** Cron: všechny závody v den závodu. */
    public static function cron(): int
    {
        $n = 0;
        $d = date('Y-m-d', self::now());
        foreach (Db::all("SELECT * FROM races WHERE external = 0 AND status IN ('reg', 'live', 'done') AND date_from <= ? AND COALESCE(NULLIF(date_to, ''), date_from) >= ?",
            [date('Y-m-d', strtotime($d . ' +1 day')), $d]) as $r) {
            if (!self::active($r)) continue;
            try { $n += self::scan($r); } catch (\Throwable $e) { Notify::log('raceday', $e); }
        }
        return $n;
    }

    /** Projde závod a zapíše nová upozornění. @return int počet nových */
    public static function scan(array $race): int
    {
        return self::racers($race) + self::organizers($race);
    }

    // ---------------------------------------------------------------- závodníci

    /** Veřejná data závodu v jazyce příjemce (názvy disciplín a jízd). */
    private static function data(array $race, string $lang, array &$cache): array
    {
        if (!isset($cache[$lang])) {
            $was = I18n::lang();
            I18n::set($lang);
            try { $cache[$lang] = PublicApi::data($race); } finally { I18n::set($was); }
        }
        return $cache[$lang];
    }

    private static function racers(array $race): int
    {
        $accs = Db::all("SELECT e.id AS entry_id, a.id AS acc, a.lang FROM entries e JOIN racer_accounts a ON a.person_id = e.person_id AND a.active = 1
            WHERE e.race_id = ? AND e.status <> 'cancelled'", [$race['id']]);
        if (!$accs) return 0;
        $byEntry = [];
        foreach ($accs as $a) $byEntry[$a['entry_id']][] = $a;
        $cache = [];
        $n = 0;
        $url = Notify::raceUrl($race, 'heats');
        foreach (array_unique(array_map(fn($a) => ($a['lang'] ?? 'cs') === 'en' ? 'en' : 'cs', $accs)) as $lang) {
            $d = self::data($race, $lang, $cache);
            $en = $lang === 'en';
            $mine = fn(string $id) => array_filter($byEntry[$id] ?? [], fn($a) => (($a['lang'] ?? 'cs') === 'en' ? 'en' : 'cs') === $lang);
            $send = function (string $entry, string $title, string $body, string $u, string $dedupe) use ($mine, &$n) {
                foreach ($mine($entry) as $a) if (Notify::add('racer', (string)$a['acc'], 'raceday', $title, $body, $u, $dedupe)) $n++;
            };
            // rozjížďky: fronta jízd podle harmonogramu (S + PS, T + PT dohromady)
            $bases = [];
            foreach ($d['heats'] as $h) foreach ($h['starts'] as $st) $bases[$h['base']][] = $st + ['disc' => $h['name']];
            foreach ($bases as $list) {
                usort($list, fn($a, $b) => $a['seq'] <=> $b['seq']);
                $underway = (bool)array_filter($list, fn($s) => $s['done'] || $s['at'] !== null);
                $wait = 0;   // nedojetých jízd před touto
                foreach ($list as $st) {
                    $what = $st['grp_name'] . ' · ' . $st['name'];
                    $head = (!empty($st['para']) ? ($en ? 'Para run no. ' : 'para jízda č. ') : ($en ? 'Heat no. ' : 'jízda č. ')) . $st['seq'] . ($st['time'] !== '' ? ($en ? ', planned ' : ', plán ') . $st['time'] : '');
                    foreach ($st['rows'] as $r) {
                        if (!isset($byEntry[$r['id']])) continue;
                        $lane = ($en ? 'lane ' : 'dráha ') . $r['pos'];
                        if (!$st['done'] && $st['at'] === null) {
                            $send($r['id'], ($en ? 'Your heat: ' : 'Vaše rozjížďka: ') . $st['disc'], "$what – $head, $lane.", $url, 'hs:' . $st['id']);
                            $soonByTime = false;
                            if ($st['time'] !== '' && preg_match('/^(\d{1,2}):(\d{2})$/', $st['time'], $m)) {
                                $t = (int)strtotime(date('Y-m-d', self::now()) . sprintf(' %02d:%02d:00', $m[1], $m[2]));
                                $soonByTime = date('Y-m-d', self::now()) >= $race['date_from'] && $t - self::now() <= 15 * 60 && $t - self::now() >= -30 * 60;
                            }
                            if (($underway && $wait <= 2) || $soonByTime) {
                                $left = $underway && $wait <= 2 ? $wait : null;
                                $title = $left === 0 ? ($en ? "You're up next: " : 'Jste na řadě: ') . $st['disc'] : ($en ? 'Starting soon: ' : 'Za chvíli startujete: ') . $st['disc'];
                                $body = "$what – $head, $lane." . ($left ? ' ' . ($en ? "$left heat(s) before yours." : "Před vámi ještě $left " . ($left === 1 ? 'jízda.' : 'jízdy.')) : '');
                                $send($r['id'], $title, $body, $url, 'hn:' . $st['id']);
                            }
                        } elseif ($st['done']) {
                            if ($r['mk'] === 'q?') continue;   // čeká se na ostatní rozjížďky
                            $res = self::heatRes($r, $en);
                            if ($res === '') continue;
                            $send($r['id'], $st['disc'] . ': ' . $res, "$what: $res" . ($r['time'] !== null && !$r['status'] ? ', ' . Heats::fmt((int)$r['time']) : '') . self::adv($r, $en) . '.',
                                Notify::raceUrl($race, 'heats'), 'hr:' . $st['id']);
                        }
                    }
                    if (!$st['done']) $wait++;
                }
            }
            // long distance: dojezd (potvrzený)
            foreach ($d['ld'] as $e) {
                if ($e['kind'] !== 'wave') continue;
                foreach ($e['rows'] as $r) {
                    if (!isset($byEntry[$r['id']]) || $r['fin'] === null || $r['status'] !== '' || $r['result'] === null) continue;
                    $body = ($en ? 'Time ' : 'Čas ') . Ld::fmt((int)$r['result']) . ($r['pen'] ? ' (' . ($en ? 'incl. penalty ' : 'vč. penalizace ') . $r['pen'] . ' s)' : '')
                        . ($r['rank'] !== null ? ' · ' . ($en ? 'provisionally ' . self::ord((int)$r['rank']) . ' in ' : 'průběžně ' . $r['rank'] . '. v kategorii ') . $r['cat_name'] : '') . '.';
                    $send($r['id'], $e['name'] . ($en ? ': finished' : ': v cíli'), $body, Notify::raceUrl($race, 'ld'), 'lf:' . $e['code'] . ':' . $r['id']);
                }
            }
        }
        return $n;
    }

    private static function ord(int $n): string
    {
        $s = ($n % 100 >= 11 && $n % 100 <= 13) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');
        return $n . $s;
    }

    private static function heatRes(array $r, bool $en): string
    {
        if ($r['status'] !== '') return (string)$r['status'];
        if ($r['place'] !== null) return $en ? self::ord((int)$r['place']) . ' place' : $r['place'] . '. místo';
        return '';
    }

    private static function adv(array $r, bool $en): string
    {
        $mk = (string)$r['mk'];
        if ($mk === 'Y') return $en ? ' – qualified' : ' – postup';
        if ($mk === 'Q') return $en ? ' – qualified (Q)' : ' – postup (Q)';
        if ($mk === 'q') return $en ? ' – qualified on time (q)' : ' – postup časem (q)';
        if ($mk !== '' && $mk[0] === '>') return ($en ? ' – into final ' : ' – postup do finále ') . substr($mk, 1);
        if (!empty($r['ll'])) return $en ? ' – lucky loser' : ' – postup jako lucky loser';
        return '';
    }

    // ---------------------------------------------------------------- pořadatelé

    private static function organizers(array $race): int
    {
        $orgs = Notify::orgs($race['id']);
        if (!$orgs) return 0;
        $settings = json_decode((string)$race['settings'], true) ?: [];
        $conf = Confirm::on($race, $settings);
        $msgs = [];   // [dedupe, cs, en]
        foreach (Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind IN ('heats', 'wave', 'relay') ORDER BY sort", [$race['id']]) as $ev) {
            if ($ev['kind'] === 'heats') {
                $p = Heats::project($race, $ev, $settings);
                if ($conf) {
                    $state = Confirm::heats($ev)['state'];
                    foreach ($p['starts'] as $st) if (($state[$st['id']] ?? '') === 'wait') {
                        $w = ($st['grp_name'] ?? '') . ' · ' . $st['name'];
                        $msgs[] = ['cw:' . $st['id'], ['Výsledek čeká na potvrzení: ' . $ev['name'], "$w – výsledek z časomíry potvrďte ve Výsledky → Zápis."],
                            ['Result awaiting confirmation: ' . ($ev['name_en'] ?: $ev['name']), "$w – confirm the timing result in Results → Entry."]];
                    }
                }
            } else {
                $p = Ld::project($race, $ev, $settings);
                if ($conf && $ev['kind'] === 'wave') {
                    $n = count(array_filter(Confirm::ld($ev, $p['outcome'])['state'], fn($s) => $s === 'wait'));
                    if ($n) $msgs[] = ['cwl:' . $ev['id'] . ':' . intdiv(self::now(), 900), ['Dojezdy čekají na potvrzení: ' . $ev['name'], "$n závodníků s dojezdem z časomíry – potvrďte ve Výsledky → Zápis."],
                        ['Finishes awaiting confirmation: ' . ($ev['name_en'] ?: $ev['name']), "$n competitors with a timing finish – confirm in Results → Entry."]];
                }
            }
            foreach ($p['outcome'] as $id => $o) if (!empty($o['check']))
                $msgs[] = ['ck:' . $id, ['Kontrola zápisů: ' . $ev['name'], (string)$o['msg'] . ' – zkontrolujte v Nastavení → Zařízení a offline.'],
                    ['Timing check: ' . ($ev['name_en'] ?: $ev['name']), (string)$o['msg'] . ' – review it in Settings → Devices and offline.']];
        }
        $n = 0;
        $url = Notify::base() . 'administrace#race/' . $race['id'];
        foreach ($msgs as [$dd, $cs, $en]) foreach ($orgs as $uid => $l) {
            [$t, $b] = $l === 'en' ? $en : $cs;
            if (Notify::add('user', (string)$uid, 'race_ops', $t, $race['name'] . ': ' . $b, $url . (str_starts_with($dd, 'ck:') ? '/devices' : '/results'), $dd)) $n++;
        }
        return $n;
    }
}
