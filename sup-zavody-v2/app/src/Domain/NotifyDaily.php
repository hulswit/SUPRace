<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\RegApi;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Ops\Cron;

/**
 * Denní upozornění (2.9.7, jako 0.21 NotifyDaily) – spouští je Notify::cron jednou denně od hodiny notif_daily_hour (Provoz, výchozí 18:00):
 *  - pořadatel: souhrn přihlášek a odhlášek za poslední den, uzávěrka zítra, kontrolní seznam den před závodem;
 *  - trenér: uzávěrka přihlášek do 3 dnů (s počtem přihlášených z jeho klubu);
 *  - správce: nové chyby v logu, v pondělí týdenní souhrn úkolů.
 * Okamžité události (žádosti, selhaná plánovaná úloha, uzávěrka proběhla) volají přímo Notify.
 */
final class NotifyDaily
{
    public static function hour(): int
    {
        return max(0, min(23, (int)Cron::settings()['notif_daily_hour']));
    }

    public static function due(?int $now = null): bool
    {
        $now ??= time();
        return (int)date('G', $now) >= self::hour() && Config::get('notif_daily_day') !== date('Y-m-d', $now);
    }

    /** @return string krátký popis pro záznam běhu */
    public static function run(?int $now = null): string
    {
        $now ??= time();
        $since = (int)Config::get('notif_digest_last', 0) ?: $now - 86400;
        Config::set('notif_daily_day', date('Y-m-d', $now));
        Config::set('notif_digest_last', $now);
        $n = ['digest' => 0, 'deadline' => 0, 'check' => 0, 'coach' => 0, 'ops' => 0, 'week' => 0];
        foreach (Db::all("SELECT * FROM races WHERE external = 0 AND status IN ('prep', 'reg', 'live') AND date_from >= ?", [date('Y-m-d', $now)]) as $race) {
            try {
                $orgs = Notify::orgs($race['id']);
                if ($orgs) {
                    $n['digest'] += self::digest($race, $orgs, $since, $now);
                    $n['deadline'] += self::deadline($race, $orgs, $now);
                    $n['check'] += self::checklist($race, $orgs, $now);
                }
                $n['coach'] += self::coachDeadline($race, $now);
            } catch (\Throwable $ex) { Notify::log('daily:' . $race['id'], $ex); }
        }
        try { $n['ops'] = self::errors($now); } catch (\Throwable $ex) { Notify::log('daily:errors', $ex); }
        try { $n['week'] = self::weekly($now); } catch (\Throwable $ex) { Notify::log('daily:week', $ex); }
        return implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($n), $n));
    }

    /** Stav přihlášek závodu: n (aktivní), web (z webu / účtu / klubu), check, unpaid, nobib, rows (aktivní přihlášky). */
    public static function counts(array $race): array
    {
        $c = ['n' => 0, 'web' => 0, 'check' => 0, 'unpaid' => 0, 'nobib' => 0, 'rows' => []];
        foreach (Rows::entries($race['id']) as $e) {
            if ($e['status'] === 'cancelled') continue;
            $c['n']++;
            $c['rows'][] = $e;
            if ($e['source'] !== 'admin') $c['web']++;
            if ($e['status'] === 'check') $c['check']++;
            if (($e['fee']['amount'] ?? 0) > 0 && !$e['paid']) $c['unpaid']++;
            if ($e['bib'] === null) $c['nobib']++;
        }
        return $c;
    }

    private static function toOrgs(array $orgs, string $kind, array $cs, array $en, string $url, string $dedupe): int
    {
        $n = 0;
        foreach ($orgs as $uid => $l) {
            [$t, $b] = ($l ?: 'cs') === 'en' ? $en : $cs;
            if (Notify::add('user', (string)$uid, $kind, $t, $b, $url, $dedupe)) $n++;
        }
        return $n;
    }

    private static function name(array $race): array { return [$race['name'], $race['name_en'] ?: $race['name']]; }

    /** Souhrn přihlášek a odhlášek od posledního souhrnu – jen když se něco stalo. */
    public static function digest(array $race, array $orgs, int $since, int $now): int
    {
        $c = self::counts($race);
        $new = array_values(array_filter($c['rows'], fn($e) => $e['created_at'] > $since));
        $off = (int)Db::val("SELECT COUNT(*) FROM entries WHERE race_id = ? AND status = 'cancelled' AND updated_at > ?", [$race['id'], $since]);
        if (!$new && !$off) return 0;
        $names = array_map(fn($e) => $e['person']['last_name'] . ' ' . $e['person']['first_name'], array_slice($new, 0, 6));
        $list = $names ? ' (' . implode(', ', $names) . (count($new) > 6 ? ', …' : '') . ')' : '';
        [$cs, $en] = self::name($race);
        $bc = 'Nové přihlášky: ' . count($new) . $list . " · odhlášky: $off · celkem {$c['n']}" . ($c['check'] ? " · ke kontrole: {$c['check']}" : '') . ($c['unpaid'] ? " · nezaplaceno: {$c['unpaid']}" : '');
        $be = 'New entries: ' . count($new) . $list . " · withdrawals: $off · total {$c['n']}" . ($c['check'] ? " · to check: {$c['check']}" : '') . ($c['unpaid'] ? " · unpaid: {$c['unpaid']}" : '');
        return self::toOrgs($orgs, 'digest', ["Přihlášky za den: $cs", $bc], ["Entries today: $en", $be], Notify::adminUrl('race/' . $race['id'] . '/entries'), 'dig:' . $race['id'] . ':' . date('Y-m-d', $now));
    }

    /** Uzávěrka online přihlášek do 30 hodin. */
    public static function deadline(array $race, array $orgs, int $now): int
    {
        $s = json_decode((string)$race['settings'], true) ?: [];
        if (empty($s['reg_online']) || (string)($s['reg_until'] ?? '') === '') return 0;
        $dl = Notify::deadline($race);
        if ($dl <= $now || $dl - $now > 30 * 3600) return 0;
        $c = self::counts($race);
        [$cs, $en] = self::name($race);
        $when = date('j. n. Y H:i', $dl);
        return self::toOrgs($orgs, 'deadline', ["Uzávěrka zítra: $cs", "Online přihlášky se uzavřou $when. Přihlášeno: {$c['n']}" . ($c['unpaid'] ? ", nezaplaceno: {$c['unpaid']}" : '') . '.'],
            ["Entry deadline tomorrow: $en", "Online entries close $when. Entries: {$c['n']}" . ($c['unpaid'] ? ", unpaid: {$c['unpaid']}" : '') . '.'],
            Notify::adminUrl('race/' . $race['id'] . '/entries'), 'dl:' . $race['id'] . ':' . $dl);
    }

    /** Co v závodě chybí: [cs, en][] (nastavení, čísla, kontrola, platby, PIN časomíry platný v den závodu). */
    public static function missing(array $race, ?array $c = null): array
    {
        $s = json_decode((string)$race['settings'], true) ?: [];
        $f = Fees::settings($s);
        $c ??= self::counts($race);
        $m = [];
        if (!Db::val('SELECT 1 FROM race_events WHERE race_id = ?', [$race['id']])) $m[] = ['disciplíny závodu', 'race events'];
        $hasFee = false;
        foreach ($f['table'] as $d) foreach ((array)$d as $v) foreach ((array)$v as $x) if ($x !== null && (string)$x !== '') $hasFee = true;
        if (!$hasFee) $m[] = ['ceník startovného', 'entry fees'];
        elseif ($f['default_pay'] === 'online' && $f['account'] === '') $m[] = ['číslo účtu pro platby', 'bank account for payments'];
        if (!empty($s['reg_online']) && (empty($s['gdpr']['org']) || empty($s['gdpr']['email']))) $m[] = ['správce osobních údajů', 'personal data controller'];
        if ($c['nobib']) $m[] = ["bez startovního čísla: {$c['nobib']}", "without bib: {$c['nobib']}"];
        if ($c['check']) $m[] = ["ke kontrole: {$c['check']}", "to check: {$c['check']}"];
        if ($c['unpaid']) $m[] = ["nezaplaceno: {$c['unpaid']}", "unpaid: {$c['unpaid']}"];
        $d0 = (int)strtotime($race['date_from'] . ' 00:00:00'); $d1 = (int)strtotime(($race['date_to'] ?: $race['date_from']) . ' 23:59:59');
        if (!Db::val('SELECT 1 FROM pins WHERE race_id = ? AND valid_from <= ? AND valid_to >= ?', [$race['id'], $d1, $d0])) $m[] = ['PIN časomíry platný v den závodu', 'timing PIN valid on race day'];
        return $m;
    }

    /** Den před závodem: co ještě chybí. */
    public static function checklist(array $race, array $orgs, int $now): int
    {
        if ((string)$race['date_from'] !== date('Y-m-d', $now + 86400)) return 0;
        $c = self::counts($race);
        $m = self::missing($race, $c);
        [$cs, $en] = self::name($race);
        $bc = ($m ? 'Zbývá: ' . implode(' · ', array_column($m, 0)) : 'Vše připraveno ✓') . " · přihlášeno {$c['n']}.";
        $be = ($m ? 'Still to do: ' . implode(' · ', array_column($m, 1)) : 'All set ✓') . " · entries {$c['n']}.";
        return self::toOrgs($orgs, 'checklist', ["Zítra závod: $cs", $bc], ["Race tomorrow: $en", $be], Notify::adminUrl('race/' . $race['id']), 'chk:' . $race['id'] . ':' . $race['date_from']);
    }

    /** Trenérům: uzávěrka do 3 dnů, s počtem přihlášených z jejich klubů. */
    public static function coachDeadline(array $race, int $now): int
    {
        $s = json_decode((string)$race['settings'], true) ?: [];
        if (empty($s['reg_online']) || (string)($s['reg_until'] ?? '') === '' || !RegApi::state($race, $s)['open']) return 0;
        $dl = Notify::deadline($race);
        if ($dl <= $now || $dl - $now > 3 * 86400) return 0;
        $coaches = Notify::coaches();
        if (!$coaches) return 0;
        $per = array_column(Db::all("SELECT p.club_id, COUNT(*) AS n FROM entries e JOIN persons p ON p.id = e.person_id WHERE e.race_id = ? AND e.status <> 'cancelled' AND p.club_id IS NOT NULL GROUP BY p.club_id", [$race['id']]), 'n', 'club_id');
        $n = 0;
        $when = date('j. n. H:i', $dl);
        [$rc, $re] = self::name($race);
        foreach ($coaches as $id => $lang) {
            $clubs = Db::all("SELECT club_id, club FROM club_coaches WHERE account_id = ? AND status = 'active'", [$id]);
            $txt = implode(', ', array_map(fn($c) => $c['club'] . ': ' . (int)($per[$c['club_id']] ?? 0), $clubs));
            [$t, $b] = ($lang ?: 'cs') === 'en' ? ["Entry deadline $when: $re", "Entered so far – $txt."] : ["Uzávěrka $when: $rc", "Zatím přihlášeno – $txt. Klub přihlásíte v účtu → Můj klub."];
            if (Notify::add('racer', (string)$id, 'club', $t, $b, Notify::base() . 'ucet.php#/klub', 'cdl:' . $race['id'] . ':' . $dl)) $n++;
        }
        return $n;
    }

    /** Správcům: nové řádky v error.log od minula (ukazatel na konec souboru v nastavení). */
    public static function errors(int $now): int
    {
        $f = DATA_DIR . '/error.log';
        $size = is_file($f) ? (int)filesize($f) : 0;
        $off = (int)Config::get('notif_err_off', 0);
        if ($size < $off) $off = 0;   // log se mezitím vymazal / zkrátil
        Config::set('notif_err_off', $size);
        if ($size === $off) return 0;
        $h = @fopen($f, 'rb');
        if (!$h) return 0;
        fseek($h, max($off, $size - 200000));
        $lines = array_values(array_filter(explode("\n", (string)stream_get_contents($h)), fn($l) => trim($l) !== ''));
        fclose($h);
        if (!$lines) return 0;
        $last = mb_substr(preg_replace('/^\S+\s+/', '', end($lines)) ?? '', 0, 200);
        return Notify::admins('admin_ops', ['Nové chyby v logu: ' . count($lines), "Poslední: $last"], ['New errors in the log: ' . count($lines), "Last: $last"],
            Notify::adminUrl('ops'), 'err:' . date('Y-m-d', $now));
    }

    /** Pondělí: týdenní souhrn úkolů správce (rozcestník federace). */
    public static function weekly(int $now): int
    {
        if (date('N', $now) !== '1') return 0;
        $tasks = \Sup\Fed\Calendar::tasks();
        if (!$tasks) return 0;
        $b = implode(' · ', array_map(fn($t) => $t['title'] . ': ' . count($t['items']), $tasks));
        return Notify::admins('admin_week', ['Týdenní souhrn úkolů', $b], ['Weekly task summary', $b], Notify::adminUrl('fed'), 'week:' . date('o-W', $now));
    }
}
