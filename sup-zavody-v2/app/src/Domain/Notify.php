<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Api\OpsApi;
use Sup\Api\RegApi;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\Mailer;
use Sup\Core\WebPush;

/**
 * Upozornění (2.9.6, převzato z 0.21 Notify od 0.18.0): zvoneček v aplikaci (notifs), Web Push na přihlášená zařízení a e-mail (notif_queue).
 * Událost jen zapíše upozornění a frontu (rychle, v požadavku); odeslání proběhne hned po odpovědi uživateli (Kernel → afterResponse)
 * a plánovaná úloha dorovná frontu (opakování s rostoucím odstupem), připomenutí, nové závody a výsledky.
 *
 * Vlastník: user = účet administrace (správce, pořadatel), racer = účet závodníka, email = jen e-mail bez účtu (bez zvonečku).
 * Texty se ukládají v jazyce příjemce (účet závodníka i uživatel mají vlastní jazyk).
 */
final class Notify
{
    /** Druhy upozornění podle vlastníka: klíč => [popis cs, popis en, výchozí zapnuto]. Další druhy přijdou v 2.9.7 a 2.9.8 (jako 0.21). */
    public const KINDS = [
        'racer' => [
            'entry' => ['Přihláška – přijata, změněna nebo odhlášena (i klubem či pořadatelem)', 'Entry received, changed or withdrawn (also by the club or organizer)', true],
            'pay' => ['Platba startovného přijata', 'Entry fee payment received', true],
            'pay_due' => ['Připomenutí nezaplaceného startovného před uzávěrkou', 'Reminder of an unpaid entry fee before the deadline', true],
            'new_race' => ['Nový závod s otevřenými přihláškami', 'New race open for entries', false],
            'raceday' => ['Den závodu: nasazení do rozjížďky, blížící se start, výsledek jízdy a postup, dojezd v long distance', 'Race day: heat seeding, upcoming start, heat result and qualification, long distance finish', true],
            'results' => ['Konečné výsledky závodu, kterého jste se účastnili', 'Final results of a race you took part in', true],
            'account' => ['Vyřízení žádostí (oprava údajů, role trenéra)', 'Requests resolved (personal details, coach role)', true],
            'message' => ['Zpráva od pořadatele závodu (přijde i e-mailem)', 'Message from the race organizer (also sent by e-mail)', true],
            'club' => ['Trenér: nový závod, blížící se uzávěrka, zaplacená klubová platba a výsledky klubu', 'Coach: new race, upcoming deadline, club payment and club results', true],
        ],
        'user' => [
            'organizer' => ['Přidání nebo odebrání jako pořadatel závodu', 'Added or removed as race organizer', true],
            'org_team' => ['Jiný pořadatel přidán nebo odebrán u mého závodu', 'Another organizer added to or removed from my race', true],
            'reg' => ['Změna v registraci z veřejného webu (nová přihláška, hromadná přihláška klubu, odhlášení, změna disciplín)', 'Registration change from the public website (new entry, club entries, withdrawal, change of events)', true],
            'digest' => ['Denní souhrn přihlášek a odhlášek vašich závodů', 'Daily summary of entries and withdrawals of your races', true],
            'deadline' => ['Uzávěrka přihlášek zítra / uzávěrka proběhla', 'Entry deadline tomorrow / deadline passed', true],
            'race_ops' => ['Den závodu: výsledky z časomíry čekají na potvrzení, kolize zápisů z telefonů', 'Race day: timing results awaiting confirmation, conflicting phone records', true],
            'checklist' => ['Den před závodem: co ještě chybí', 'Day before the race: what is still missing', true],
            'admin_req' => ['Správce: nové žádosti (trenér, oprava údajů, propojení účtu)', 'Admin: new requests (coach, personal details, account link)', true],
            'admin_ops' => ['Správce: provoz – selhaná plánovaná úloha, nové chyby v logu', 'Admin: operations – failed scheduled task, new errors in the log', true],
            'admin_week' => ['Správce: týdenní souhrn úkolů (pondělí)', 'Admin: weekly task summary (Monday)', true],
        ],
    ];
    /** Druhy jen pro roli: správce (user) a trenér (racer s aktivní rolí správce klubu). */
    private const ROLE_KINDS = ['user' => ['admin_req', 'admin_ops', 'admin_week'], 'racer' => ['club']];
    private const MAX_ATTEMPTS = 6;
    private static bool $pending = false;

    // ---------------------------------------------------------------- pomocné

    /** Adresa aplikace pro odkazy v upozorněních a e-mailech; z požadavku se zapamatuje pro plánované úlohy (cron bez HTTP). */
    public static function base(): string
    {
        if (!empty($_SERVER['HTTP_HOST'])) {
            $b = OpsApi::baseUrl();
            if (Config::get('base_url') !== $b) { try { Config::set('base_url', $b); } catch (\Throwable) { /* jen zapamatování */ } }
            return $b;
        }
        return (string)Config::get('base_url', '');
    }

    public static function raceUrl(array $race, string $tab = ''): string
    {
        return self::base() . 'zavod.php?z=' . rawurlencode((string)$race['slug']) . ($tab !== '' ? '&tab=' . $tab : '');
    }

    private static function tr(string $lang, string $cs, string $en): string { return $lang === 'en' ? $en : $cs; }

    private static function discNames(array $codes, string $raceId, string $lang): string
    {
        if (!$codes) return '';
        $names = [];
        foreach (Db::all('SELECT code, name, name_en FROM race_events WHERE race_id = ? ORDER BY sort', [$raceId]) as $e)
            if (in_array($e['code'], $codes, true)) $names[] = $lang === 'en' && $e['name_en'] ? $e['name_en'] : $e['name'];
        return implode(', ', $names);
    }

    /** Účet závodníka podle osoby (aktivní). */
    public static function accountOf(?string $personId): ?array
    {
        if (!$personId) return null;
        return Db::one('SELECT id, lang, email FROM racer_accounts WHERE person_id = ? AND active = 1', [$personId]);
    }

    /** Aktivní pořadatelé závodu: [user_id => lang]. */
    public static function orgs(string $raceId): array
    {
        return array_column(Db::all('SELECT u.id, u.lang FROM user_races ur JOIN users u ON u.id = ur.user_id WHERE ur.race_id = ? AND u.active = 1', [$raceId]), 'lang', 'id');
    }

    public static function log(string $where, \Throwable $e): void
    {
        if (defined('DATA_DIR') && is_dir(DATA_DIR)) @file_put_contents(DATA_DIR . '/error.log', date('c') . " notify/$where: " . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n", FILE_APPEND | LOCK_EX);
    }

    // ---------------------------------------------------------------- volby

    public static function prefs(string $owner, string $id): array
    {
        $raw = Db::val('SELECT prefs FROM notif_prefs WHERE owner = ? AND owner_id = ?', [$owner, $id]);
        $p = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        $out = [];
        foreach (self::KINDS[$owner] ?? [] as $k => [, , $def]) $out[$k] = array_key_exists($k, $p) ? (bool)$p[$k] : $def;
        return $out;
    }

    public static function savePrefs(string $owner, string $id, array $in): array
    {
        $p = self::prefs($owner, $id);
        foreach ($in as $k => $v) if (array_key_exists($k, $p)) $p[$k] = (bool)$v;
        Db::exec('INSERT INTO notif_prefs (owner, owner_id, prefs) VALUES (?, ?, ?) ON CONFLICT(owner, owner_id) DO UPDATE SET prefs = excluded.prefs', [$owner, $id, json_encode($p)]);
        return $p;
    }

    public static function kinds(string $owner, string $lang, string $id = ''): array
    {
        $special = $owner === 'user' ? self::isAdmin($id) : ($owner === 'racer' && self::isCoach($id));
        $out = [];
        foreach (self::KINDS[$owner] ?? [] as $k => [$cs, $en]) {
            if (!$special && in_array($k, self::ROLE_KINDS[$owner] ?? [], true)) continue;
            $out[] = ['key' => $k, 'label' => $lang === 'en' ? $en : $cs];
        }
        return $out;
    }

    public static function isAdmin(string $userId): bool
    {
        return $userId !== '' && (string)Db::val('SELECT role FROM users WHERE id = ? AND active = 1', [$userId]) === 'admin';
    }

    public static function isCoach(string $accId): bool
    {
        return $accId !== '' && (bool)Db::val("SELECT 1 FROM club_coaches WHERE account_id = ? AND status = 'active'", [$accId]);
    }

    /** Všem aktivním správcům federace (druhy admin_*); $cs / $en = [nadpis, text]. */
    public static function admins(string $kind, array $cs, array $en, string $url, ?string $dedupe = null): int
    {
        $n = 0;
        try {
            foreach (Db::all("SELECT id, lang FROM users WHERE role = 'admin' AND active = 1") as $u) {
                [$t, $b] = ($u['lang'] ?? 'cs') === 'en' ? $en : $cs;
                if (self::add('user', (string)$u['id'], $kind, $t, $b, $url, $dedupe)) $n++;
            }
        } catch (\Throwable $ex) { self::log('admins', $ex); }
        return $n;
    }

    /** Aktivní trenéři klubu (club_id; '' = všichni trenéři): [account_id => lang]. */
    public static function coaches(string $clubId = ''): array
    {
        $sql = "SELECT DISTINCT a.id, a.lang FROM club_coaches c JOIN racer_accounts a ON a.id = c.account_id WHERE c.status = 'active' AND a.active = 1";
        return array_column($clubId === '' ? Db::all($sql) : Db::all($sql . ' AND c.club_id = ?', [$clubId]), 'lang', 'id');
    }

    /** Upozornění trenérům klubu (druh club) v jazyce účtu; $cs / $en = [nadpis, text]. */
    public static function toCoaches(string $clubId, array $cs, array $en, string $url, string $dedupe): int
    {
        $n = 0;
        foreach (self::coaches($clubId) as $id => $lang) {
            [$t, $b] = ($lang ?: 'cs') === 'en' ? $en : $cs;
            if (self::add('racer', (string)$id, 'club', $t, $b, $url, $dedupe)) $n++;
        }
        return $n;
    }

    /** Adresa v administraci (#race/<id>/<tab>, #accounts…). */
    public static function adminUrl(string $hash = ''): string
    {
        return self::base() . 'administrace' . ($hash !== '' ? '#' . $hash : '');
    }

    // ---------------------------------------------------------------- zařízení

    public static function subscribe(string $owner, string $id, array $sub, string $ua): void
    {
        $ep = (string)($sub['endpoint'] ?? '');
        $k = (array)($sub['keys'] ?? []);
        $p256 = (string)($k['p256dh'] ?? ''); $auth = (string)($k['auth'] ?? '');
        if (!WebPush::endpointOk($ep) || strlen($ep) > 1000) throw ApiError::of('VALIDATION', 'nt.bad_service');
        if (strlen(WebPush::unb64u($p256)) !== 65 || strlen(WebPush::unb64u($auth)) !== 16) throw ApiError::of('VALIDATION', 'nt.bad_device');
        $h = hash('sha256', $ep);
        Db::exec('DELETE FROM push_subs WHERE ep_hash = ?', [$h]);   // zařízení může přejít na jiný účet (odhlášení / přihlášení)
        Db::insert('push_subs', ['owner' => $owner, 'owner_id' => $id, 'endpoint' => $ep, 'ep_hash' => $h, 'p256dh' => $p256, 'auth' => $auth,
            'ua' => mb_substr($ua, 0, 250), 'created_at' => time(), 'fails' => 0]);
        // nejvýš 10 zařízení na účet – nejstarší pryč
        $ids = array_column(Db::all('SELECT id FROM push_subs WHERE owner = ? AND owner_id = ? ORDER BY id DESC', [$owner, $id]), 'id');
        foreach (array_slice($ids, 10) as $old) Db::exec('DELETE FROM push_subs WHERE id = ?', [$old]);
    }

    public static function unsubscribe(string $owner, string $id, string $endpoint, string $epHash = ''): void
    {
        $h = $epHash !== '' ? $epHash : hash('sha256', $endpoint);
        Db::exec('DELETE FROM push_subs WHERE owner = ? AND owner_id = ? AND ep_hash = ?', [$owner, $id, $h]);
    }

    public static function devices(string $owner, string $id): array
    {
        return array_map(fn($r) => ['id' => (int)$r['id'], 'ua' => (string)$r['ua'], 'created_at' => (int)$r['created_at'], 'last_ok' => $r['last_ok'] === null ? null : (int)$r['last_ok'], 'ep' => (string)$r['ep_hash']],
            Db::all('SELECT id, ua, created_at, last_ok, ep_hash FROM push_subs WHERE owner = ? AND owner_id = ? ORDER BY id DESC', [$owner, $id]));
    }

    /** Smaže zařízení, volby a zvoneček účtu (zrušení účtu). */
    public static function forget(string $owner, string $id): void
    {
        Db::exec('DELETE FROM push_subs WHERE owner = ? AND owner_id = ?', [$owner, $id]);
        Db::exec('DELETE FROM notif_prefs WHERE owner = ? AND owner_id = ?', [$owner, $id]);
        Db::exec('DELETE FROM notifs WHERE owner = ? AND owner_id = ?', [$owner, $id]);
    }

    // ---------------------------------------------------------------- zvoneček

    public static function state(string $owner, string $id, string $lang): array
    {
        $list = array_map(fn($n) => ['id' => (int)$n['id'], 'kind' => (string)$n['kind'], 'title' => (string)$n['title'], 'body' => (string)$n['body'], 'url' => (string)$n['url'],
            'at' => (int)$n['created_at'], 'read' => $n['read_at'] !== null], Db::all('SELECT * FROM notifs WHERE owner = ? AND owner_id = ? AND hidden_at IS NULL ORDER BY id DESC LIMIT 40', [$owner, $id]));
        return ['list' => $list, 'unread' => self::unread($owner, $id), 'prefs' => (object)self::prefs($owner, $id), 'kinds' => self::kinds($owner, $lang, $id),
            'devices' => self::devices($owner, $id), 'vapid' => WebPush::supported() ? WebPush::vapid()['public'] : null];
    }

    public static function unread(string $owner, string $id): int
    {
        return (int)Db::val('SELECT COUNT(*) FROM notifs WHERE owner = ? AND owner_id = ? AND read_at IS NULL AND hidden_at IS NULL', [$owner, $id]);
    }

    public static function markRead(string $owner, string $id, array $ids = []): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids) Db::exec('UPDATE notifs SET read_at = ? WHERE owner = ? AND owner_id = ? AND read_at IS NULL AND id IN (' . implode(',', $ids) . ')', [time(), $owner, $id]);
        else Db::exec('UPDATE notifs SET read_at = ? WHERE owner = ? AND owner_id = ? AND read_at IS NULL', [time(), $owner, $id]);
    }

    /** Smazání ze seznamu (0.18.3): $what = ids (vybrané) | read (přečtené) | all (všechny). */
    public static function remove(string $owner, string $id, string $what, array $ids = []): int
    {
        $w = 'owner = ? AND owner_id = ? AND hidden_at IS NULL';
        if ($what === 'ids') {
            $ids = array_values(array_filter(array_map('intval', $ids)));
            if (!$ids) return 0;
            $w .= ' AND id IN (' . implode(',', $ids) . ')';
        } elseif ($what === 'read') $w .= ' AND read_at IS NOT NULL';
        return self::hide(array_map('intval', array_column(Db::all("SELECT id FROM notifs WHERE $w", [$owner, $id]), 'id')));
    }

    /**
     * Skryje / smaže upozornění; neodeslané push k nim zahodí (e-mail se pošle dál). S klíčem deduplikace se jen skryje
     * (značka, že už bylo posláno – stejná událost se znovu nepošle), ostatní se smažou.
     */
    private static function hide(array $ids): int
    {
        if (!$ids) return 0;
        $now = time();
        foreach (array_chunk($ids, 400) as $ch) {
            $in = implode(',', $ch);
            Db::exec("DELETE FROM notif_queue WHERE channel = 'push' AND sent_at IS NULL AND notif_id IN ($in)");
            Db::exec("DELETE FROM notifs WHERE id IN ($in) AND dedupe IS NULL AND id NOT IN (SELECT notif_id FROM notif_queue WHERE sent_at IS NULL)");
            Db::exec("UPDATE notifs SET hidden_at = ?, read_at = COALESCE(read_at, ?) WHERE id IN ($in)", [$now, $now]);
        }
        return count($ids);
    }

    /**
     * Úklid seznamu (0.18.3): přečtené zmizí po 7 dnech, nepřečtené po 90; zastaralé hned – připomenutí platby po zaplacení, odhlášení
     * nebo uzávěrce, „nový závod“ po uzávěrce přihlášek nebo začátku závodu.
     */
    public static function expire(?int $now = null): int
    {
        $now ??= time();
        $ids = array_map('intval', array_column(Db::all("SELECT id FROM notifs WHERE hidden_at IS NULL AND owner <> 'email' AND
            ((read_at IS NOT NULL AND read_at < ?) OR created_at < ?)", [$now - 7 * 86400, $now - 90 * 86400]), 'id'));
        $today = date('Y-m-d', $now);
        foreach (Db::all("SELECT id, dedupe FROM notifs WHERE hidden_at IS NULL AND owner <> 'email' AND (dedupe LIKE 'due:%' OR dedupe LIKE 'new:%')") as $n) {
            $k = explode(':', (string)$n['dedupe']);
            $old = false;
            if ($k[0] === 'due') {
                $e = Db::one('SELECT e.paid, e.status, r.* FROM entries e JOIN races r ON r.id = e.race_id WHERE e.id = ?', [$k[1] ?? '']);
                $old = !$e || (int)$e['paid'] === 1 || $e['status'] === 'cancelled' || self::deadline($e) <= $now;
            } elseif ($k[0] === 'new') {
                $r = Db::one('SELECT * FROM races WHERE id = ?', [$k[1] ?? '']);
                $old = !$r || (string)$r['date_from'] <= $today || !RegApi::state($r, json_decode((string)$r['settings'], true) ?: [])['open'];
            }
            if ($old) $ids[] = (int)$n['id'];
        }
        return self::hide(array_values(array_unique($ids)));
    }

    // ---------------------------------------------------------------- vytvoření

    /**
     * Upozornění pro vlastníka: zápis do zvonečku + fronta push (podle volby druhu) a případně e-mail. Stejné $dedupe se nezapíše dvakrát.
     * @return int id upozornění (0 = duplicitní, nebo vlastník druh vypnul a není ani e-mail)
     */
    public static function add(string $owner, string $id, string $kind, string $title, string $body, string $url = '', ?string $dedupe = null, string $mailTo = ''): int
    {
        if ($dedupe !== null && Db::val('SELECT 1 FROM notifs WHERE owner = ? AND owner_id = ? AND dedupe = ?', [$owner, $id, $dedupe])) return 0;
        $on = $owner === 'email' ? false : (self::prefs($owner, $id)[$kind] ?? true);
        $mail = $mailTo !== '' && filter_var($mailTo, FILTER_VALIDATE_EMAIL) && Mailer::ready();
        if (!$on && !$mail) return 0;
        $now = time();
        Db::insert('notifs', ['owner' => $owner, 'owner_id' => $id, 'kind' => $kind, 'title' => mb_substr($title, 0, 180), 'body' => mb_substr($body, 0, 1000),
            'url' => mb_substr($url, 0, 400), 'dedupe' => $dedupe, 'created_at' => $now, 'read_at' => $owner === 'email' ? $now : null, 'hidden_at' => $owner === 'email' ? $now : null]);
        $nid = (int)Db::val('SELECT last_insert_rowid()');
        if ($on) foreach (Db::all('SELECT id FROM push_subs WHERE owner = ? AND owner_id = ?', [$owner, $id]) as $s)
            Db::insert('notif_queue', ['notif_id' => $nid, 'channel' => 'push', 'sub_id' => (int)$s['id'], 'created_at' => $now, 'send_after' => $now]);
        if ($mail) Db::insert('notif_queue', ['notif_id' => $nid, 'channel' => 'mail', 'mail_to' => mb_strtolower($mailTo), 'created_at' => $now, 'send_after' => $now]);
        self::$pending = true;
        return $nid;
    }

    /**
     * Upozornění závodníkovi podle osoby: přes jeho účet (v jazyce účtu); bez účtu jen e-mail, je-li zadaný.
     * $cs / $en = [titulek, text].
     */
    public static function person(?string $personId, string $kind, array $cs, array $en, string $url, ?string $dedupe = null, string $mailTo = ''): int
    {
        $acc = self::accountOf($personId);
        if ($acc) {
            $isEn = ($acc['lang'] ?? 'cs') === 'en';
            [$t, $b] = $isEn ? $en : $cs;
            return self::add('racer', (string)$acc['id'], $kind, $t, $b, $url, $dedupe, $mailTo);
        }
        if ($mailTo === '') return 0;
        return self::add('email', '', $kind, $cs[0], $cs[1], $url, $dedupe === null ? null : $dedupe . ':' . mb_strtolower($mailTo), $mailTo);
    }

    // ---------------------------------------------------------------- události závodu

    /** Přihláška s osobou, disciplínami a startovným (pohled pořadatele). */
    private static function entry1(string $raceId, string $entryId): ?array
    {
        return Rows::entries($raceId, $entryId)[0] ?? null;
    }

    /**
     * Přihláška závodníkovi: $what = new (přijata) | change (disciplíny / kategorie) | off (odhlášena) | back (znovu přihlášena);
     * $by = '' sám závodník, 'org' pořadatel, 'club:Název' klub. Vrací id upozornění (0 = závodník nemá účet nebo má druh vypnutý).
     */
    public static function entry(array $race, string $entryId, string $what, string $by = ''): int
    {
        try {
            $e = self::entry1($race['id'], $entryId);
            if (!$e) return 0;
            $acc = self::accountOf($e['person_id']);
            if (!$acc) return 0;
            $l = (string)($acc['lang'] ?? 'cs');
            $d = self::discNames($e['events'], $race['id'], $l);
            $name = $l === 'en' && !empty($race['name_en']) ? $race['name_en'] : $race['name'];
            $club = str_starts_with($by, 'club:') ? substr($by, 5) : '';
            $byTxt = $by === 'org' ? self::tr($l, ' (pořadatel)', ' (organizer)') : ($club !== '' ? self::tr($l, " (klub $club)", " (club $club)") : '');
            $no = $e['bib'] !== null ? self::tr($l, ' · č. ', ' · no. ') . $e['bib'] : '';
            $fee = ($e['fee']['amount'] ?? 0) > 0 && !$e['paid'] ? self::tr($l, ' · startovné ', ' · entry fee ') . Fees::money($e['fee']['amount'], $e['fee']['cur']) : '';
            $cat = (string)Db::val('SELECT ' . ($l === 'en' ? "COALESCE(NULLIF(name_en, ''), name)" : 'name') . ' FROM categories WHERE id = ?', [$e['category_id']]);
            [$t, $b] = match ($what) {
                'new' => [self::tr($l, "Přihláška přijata: $name", "Entry received: $name"), "$d$no$fee$byTxt"],
                'back' => [self::tr($l, "Znovu přihlášen: $name", "Entered again: $name"), "$d$no$byTxt"],
                'change' => [self::tr($l, "Přihláška změněna: $name", "Entry changed: $name"), "$d · $cat$byTxt"],
                'off' => [self::tr($l, "Odhlášen ze závodu: $name", "Withdrawn: $name"), self::tr($l, "Přihláška byla odhlášena$byTxt.", "Your entry was withdrawn$byTxt.")],
                default => ['', ''],
            };
            if ($t === '') return 0;
            return self::add('racer', (string)$acc['id'], 'entry', $t, $b, self::base() . 'ucet.php#/');
        } catch (\Throwable $ex) { self::log('entry', $ex); return 0; }
    }

    /**
     * „Změna v registraci“ pořadatelům (0.18.2) – jen změny z veřejného webu (online přihláška, účet závodníka, trenér, odkaz pro klub).
     * $what = new | back | change | off; $before = disciplíny před změnou (u change); $src = odkud.
     */
    public static function regChange(array $race, string $entryId, string $what, string $src, array $before = []): void
    {
        try {
            $orgs = self::orgs($race['id']);
            if (!$orgs) return;
            $e = self::entry1($race['id'], $entryId);
            if (!$e) return;
            $who = trim($e['person']['last_name'] . ' ' . $e['person']['first_name']) . ' (#' . $e['seq'] . ')';
            $cat = (string)Db::val('SELECT name FROM categories WHERE id = ?', [$e['category_id']]);
            foreach ($orgs as $uid => $l) {
                $d = fn(array $c) => self::discNames($c, $race['id'], (string)$l) ?: '–';
                $b = match ($what) {
                    'new' => self::tr((string)$l, 'Nová přihláška: ', 'New entry: ') . "$who · $cat · " . $d($e['events']),
                    'back' => self::tr((string)$l, 'Znovu přihlášen: ', 'Entered again: ') . "$who · " . $d($e['events']),
                    'off' => self::tr((string)$l, 'Odhlášení: ', 'Withdrawn: ') . $who,
                    default => $before && $before != $e['events'] ? self::tr((string)$l, 'Změna disciplín: ', 'Events changed: ') . "$who · " . $d($before) . ' → ' . $d($e['events'])
                        : self::tr((string)$l, 'Přihláška aktualizována: ', 'Entry updated: ') . "$who · " . $d($e['events']),
                };
                self::toOrg((string)$uid, (string)$l, $race, $b . ' (' . self::src($src, (string)$l) . ')');
            }
        } catch (\Throwable $ex) { self::log('regChange', $ex); }
    }

    /** Hromadná přihláška klubu z veřejného webu (trenér / odkaz pro klub) – jedno upozornění za celou dávku. */
    public static function regBulk(array $race, string $club, array $names, string $src): void
    {
        try {
            if (!$names) return;
            $n = count($names);
            $list = implode(', ', array_slice($names, 0, 8)) . ($n > 8 ? ', …' : '');
            foreach (self::orgs($race['id']) as $uid => $l)
                self::toOrg((string)$uid, (string)$l, $race, self::tr((string)$l, "Hromadná přihláška klubu $club: $n " . ($n === 1 ? 'závodník' : ($n < 5 ? 'závodníci' : 'závodníků')),
                    "Club entries $club: $n " . ($n === 1 ? 'racer' : 'racers')) . " – $list (" . self::src($src, (string)$l) . ')');
        } catch (\Throwable $ex) { self::log('regBulk', $ex); }
    }

    /** Odkud změna přišla (text v jazyce pořadatele): web | account | coach:Jméno (klub) | link:klub. */
    private static function src(string $src, string $l): string
    {
        if ($src === 'web') return self::tr($l, 'online přihláška', 'online entry form');
        if ($src === 'account') return self::tr($l, 'z účtu závodníka', 'from the racer account');
        if (str_starts_with($src, 'coach:')) return self::tr($l, 'trenér ', 'coach ') . substr($src, 6);
        if (str_starts_with($src, 'link:')) return self::tr($l, 'klub ' . substr($src, 5) . ' (odkaz od pořadatele)', 'club ' . substr($src, 5) . ' (organizer link)');
        return $src;
    }

    private static function toOrg(string $uid, string $l, array $race, string $body): void
    {
        self::add('user', $uid, 'reg', self::tr($l, 'Změna v registraci: ', 'Registration change: ') . $race['name'], $body, self::base() . 'administrace#race/' . $race['id'] . '/entries');
    }

    /** Platba přijata (pořadatel označil zaplaceno): upozornění na účet a e-mail na adresu závodníka (i bez účtu). */
    public static function paid(array $race, string $entryId): void
    {
        try {
            $e = self::entry1($race['id'], $entryId);
            if (!$e || !$e['paid']) return;
            $m = ($e['fee']['amount'] ?? 0) > 0 ? Fees::money($e['fee']['amount'], $e['fee']['cur']) . ' ' : '';
            $how = ['transfer' => ['převodem', 'by transfer'], 'cash' => ['hotově', 'in cash'], 'card' => ['kartou', 'by card']][$e['paid_how']] ?? ['', ''];
            $who = trim($e['person']['first_name'] . ' ' . $e['person']['last_name']);
            $cs = ['Platba přijata: ' . $race['name'], trim("Startovné {$m}zaplaceno" . ($how[0] ? ' ' . $how[0] : '') . " – $who.")];
            $en = ['Payment received: ' . ($race['name_en'] ?: $race['name']), trim("Entry fee {$m}paid" . ($how[1] ? ' ' . $how[1] : '') . " – $who.")];
            self::person($e['person_id'], 'pay', $cs, $en, self::base() . 'ucet.php#/', 'pay:' . $entryId . ':' . $e['paid_at'], (string)($e['person']['email'] ?? ''));
        } catch (\Throwable $ex) { self::log('paid', $ex); }
    }

    /**
     * Pořadatel přidán / odebrán (správce federace): přidaným a odebraným (organizer), ostatním pořadatelům závodu (org_team).
     * Kdo změnu udělal ($me), nedostane nic.
     */
    public static function organizers(array $race, array $before, array $after, string $me = '', string $by = ''): void
    {
        try {
            $name = (string)$race['name'];
            $url = self::base() . 'administrace#race/' . $race['id'];
            $lang = array_column(Db::all('SELECT id, lang FROM users'), 'lang', 'id');
            $added = array_values(array_diff($after, $before));
            $removed = array_values(array_diff($before, $after));
            foreach (array_diff($added, [$me]) as $uid) { $l = (string)($lang[$uid] ?? 'cs');
                self::add('user', $uid, 'organizer', self::tr($l, "Jste pořadatelem závodu $name", "You are an organizer of $name"),
                    self::tr($l, 'Správce federace vás přidal jako pořadatele – závod můžete spravovat.', 'The federation administrator added you as an organizer – you can manage the race.'), $url); }
            foreach (array_diff($removed, [$me]) as $uid) { $l = (string)($lang[$uid] ?? 'cs');
                self::add('user', $uid, 'organizer', self::tr($l, "Už nejste pořadatelem závodu $name", "You are no longer an organizer of $name"),
                    self::tr($l, 'Správce federace vás odebral z pořadatelů závodu.', 'The federation administrator removed you from the organizers.'), self::base() . 'administrace'); }
            $stay = array_diff(array_intersect($before, $after), [$me]);
            if (!$stay || (!$added && !$removed)) return;
            $nm = [];
            foreach (Db::all('SELECT id, name, email FROM users WHERE id IN (' . implode(',', array_fill(0, count($added) + count($removed), '?')) . ')', [...$added, ...$removed]) as $u)
                $nm[$u['id']] = trim((string)$u['name']) ?: (string)$u['email'];
            $list = fn(array $x) => implode(', ', array_map(fn($id) => $nm[$id] ?? '?', $x));
            foreach ($stay as $uid) {
                $l = (string)($lang[$uid] ?? 'cs');
                $title = count($added) + count($removed) === 1
                    ? ($added ? self::tr($l, "Nový pořadatel závodu $name: ", "New organizer of $name: ") . $list($added)
                        : self::tr($l, "Závod $name: " . $list($removed) . ' už není pořadatelem', "$name: " . $list($removed) . ' is no longer an organizer'))
                    : self::tr($l, "Změna pořadatelů závodu $name", "Organizers of $name changed");
                $body = trim(($added ? self::tr($l, 'Nově pořadatelem: ', 'New organizers: ') . $list($added) . '. ' : '') . ($removed ? self::tr($l, 'Už není pořadatelem: ', 'No longer organizers: ') . $list($removed) . '. ' : '')
                    . ($by !== '' ? self::tr($l, "Změnu provedl(a) $by.", "Changed by $by.") : ''));
                self::add('user', $uid, 'org_team', $title, $body, $url);
            }
        } catch (\Throwable $ex) { self::log('organizers', $ex); }
    }

    /** Vyřízená žádost na účet závodníka (oprava údajů, role trenéra). */
    public static function account(string $accountId, array $cs, array $en, string $url = ''): void
    {
        try {
            $l = (string)(Db::val('SELECT lang FROM racer_accounts WHERE id = ?', [$accountId]) ?: 'cs');
            [$t, $b] = $l === 'en' ? $en : $cs;
            self::add('racer', $accountId, 'account', $t, $b, $url !== '' ? $url : self::base() . 'ucet.php#/');
        } catch (\Throwable $ex) { self::log('account', $ex); }
    }

    // ---------------------------------------------------------------- plánované (cron)

    /** Konec přihlášek (unix): uzávěrka online přihlášek, jinak začátek závodu. */
    public static function deadline(array $race): int
    {
        $s = json_decode((string)$race['settings'], true) ?: [];
        $u = (string)($s['reg_until'] ?? '');
        if ($u !== '') { $t = strtotime(strlen($u) === 10 ? "$u 23:59:59" : str_replace('T', ' ', $u) . ':59'); if ($t !== false) return $t; }
        return (int)strtotime($race['date_from'] . ' 00:00:00');
    }

    /** Plánovaná úloha (každý běh cronu): připomenutí, nové závody, výsledky, úklid seznamu a odeslání fronty. */
    public static function cron(): string
    {
        $n = ['due' => self::payDue(), 'new' => self::newRaces(), 'res' => self::results(), 'dl' => self::deadlinePassed(), 'day' => NotifyRace::cron()];
        $d = NotifyDaily::due() ? NotifyDaily::run() : null;   // 2.9.7: denní souhrny (jednou denně od nastavené hodiny)
        $x = self::expire();
        $f = self::flush(500);
        self::cleanup();
        return sprintf('připomenutí %d, nové závody %d, výsledky %d, odesláno %d (chyb %d)', $n['due'], $n['new'], $n['res'], $f['sent'], $f['failed'])
            . ($n['dl'] ? ", uzávěrka proběhla {$n['dl']}" : '') . ($n['day'] ? ", den závodu {$n['day']}" : '') . ($d !== null ? ', denní souhrn ' . $d : '') . ($x ? ", smazáno ze seznamu $x" : '');
    }

    /** Nezaplacené startovné (převodem) 3 dny před uzávěrkou (bez uzávěrky 3 dny před závodem) – jednou. */
    public static function payDue(): int
    {
        $n = 0;
        foreach (Db::all("SELECT * FROM races WHERE external = 0 AND status = 'reg' AND date_from >= ?", [date('Y-m-d')]) as $race) {
            $dl = self::deadline($race);
            if ($dl < time() || $dl - time() > 3 * 86400) continue;
            $when = date('j. n.', $dl);
            foreach (Rows::entries($race['id']) as $e) {
                if ($e['status'] === 'cancelled' || $e['paid'] || ($e['fee']['amount'] ?? 0) <= 0 || $e['pay_method'] !== 'online') continue;
                $m = Fees::money($e['fee']['amount'], $e['fee']['cur']);
                if (self::person($e['person_id'], 'pay_due', ["Nezaplacené startovné: {$race['name']}", "Startovné $m zaplaťte do $when – platební údaje a QR najdete v účtu."],
                    ['Unpaid entry fee: ' . ($race['name_en'] ?: $race['name']), "Please pay $m by $when – payment details and QR code are in your account."], self::base() . 'ucet.php#/', 'due:' . $e['id'])) $n++;
            }
        }
        return $n;
    }

    /** Závod s nově otevřenými online přihláškami → závodníkům se zapnutou volbou „nový závod“ (jednou za závod). */
    public static function newRaces(): int
    {
        $open = [];
        foreach (Db::all("SELECT * FROM races WHERE external = 0 AND status = 'reg' AND date_from >= ?", [date('Y-m-d')]) as $race)
            if (RegApi::state($race, json_decode((string)$race['settings'], true) ?: [])['open']) $open[] = $race;
        $seen = (array)Config::get('notif_new', []);
        if (!Config::get('notif_new_init')) {   // první běh: dosavadní otevřené závody už nejsou „nové“
            foreach ($open as $r) $seen[$r['id']] = 1;
            Config::set('notif_new', $seen);
            Config::set('notif_new_init', 1);
            return 0;
        }
        $n = 0; $accs = null; $changed = false;
        foreach ($open as $race) {
            if (isset($seen[$race['id']])) continue;
            $seen[$race['id']] = 1; $changed = true;
            $accs ??= Db::all("SELECT a.id, a.lang FROM racer_accounts a JOIN notif_prefs p ON p.owner = 'racer' AND p.owner_id = a.id WHERE a.active = 1 AND p.prefs LIKE '%\"new_race\":true%'");
            $when = date('j. n. Y', (int)strtotime((string)$race['date_from'])) . ($race['place'] ? ', ' . $race['place'] : '');
            foreach ($accs as $a) {
                $en = ($a['lang'] ?? 'cs') === 'en';
                if (self::add('racer', (string)$a['id'], 'new_race', $en ? 'New race: ' . ($race['name_en'] ?: $race['name']) : "Nový závod: {$race['name']}",
                    $en ? "$when – entries are open." : "$when – přihlášky jsou otevřené.", self::base() . 'zavod.php?z=' . rawurlencode((string)$race['slug']) . '&tab=reg', 'new:' . $race['id'])) $n++;
            }
            // trenérům (stejný klíč – kdo má zapnutý i „nový závod“, dostane jen jedno)
            $n += self::toCoaches('', ["Nový závod: {$race['name']}", "$when – přihlášky jsou otevřené. Klub přihlásíte v účtu → Můj klub."],
                ['New race: ' . ($race['name_en'] ?: $race['name']), "$when – entries are open. Enter your club in your account → My club."], self::base() . 'ucet.php#/klub', 'new:' . $race['id']);
        }
        if ($changed) {
            $ids = array_flip(array_column(Db::all('SELECT id FROM races WHERE date_from >= ?', [date('Y-m-d', strtotime('-30 days'))]), 'id'));
            Config::set('notif_new', array_intersect_key($seen, $ids));
        }
        return $n;
    }

    /** Konečné výsledky závodu (v aplikaci, posledních 7 dní): každému účastníkovi s účtem jeho umístění – jednou za závod. */
    public static function results(): int
    {
        $n = 0;
        $st = (array)Config::get('notif_res', []);
        $races = Db::all("SELECT * FROM races WHERE external = 0 AND status IN ('live', 'done', 'archive') AND date_from BETWEEN ? AND ?", [date('Y-m-d', strtotime('-7 days')), date('Y-m-d')]);
        $keep = [];
        foreach ($races as $race) {
            $keep[$race['id']] = true;
            if (($st[$race['id']] ?? '') === 'done') continue;
            if (($st[$race['id']] ?? '') === 'rev' . $race['rev']) continue;   // od posledního pokusu se nic nezměnilo
            $st[$race['id']] = 'rev' . $race['rev'];
            $was = Confirm::$public;
            Confirm::$public = true;   // jen potvrzené výsledky (jako veřejný web)
            try { $res = Results::forRace($race); } finally { Confirm::$public = $was; }
            $mine = []; $any = false; $complete = true;
            foreach ($res['events'] as $ev) {
                if ($ev['kind'] === 'relay') continue;
                foreach ($ev['groups'] as $g) {
                    if (!$g['rows']) continue;
                    $any = true;
                    if (!$g['complete']) { $complete = false; continue; }
                    foreach ($g['rows'] as $r) {
                        if ($r['status'] === 'DNS') continue;
                        $place = $r['rank'] !== null && !in_array($r['status'], ['DNF', 'DSQ'], true) ? $r['rank'] . '.' : (string)$r['status'];
                        if ($place === '') continue;
                        $mine[$r['id']][] = [$ev['name'], $place, $ev['kind'] === 'wave' ? (string)$r['res'] : ''];
                    }
                }
            }
            if (!$any || !$complete) continue;
            $st[$race['id']] = 'done';
            $pids = array_column(Db::all('SELECT id, person_id FROM entries WHERE race_id = ?', [$race['id']]), 'person_id', 'id');
            foreach ($mine as $eid => $lines) {
                $txt = implode(' · ', array_map(fn($l) => "{$l[0]}: {$l[1]}" . ($l[2] !== '' ? " ({$l[2]})" : ''), $lines));
                if (self::person($pids[$eid] ?? null, 'results', ["Výsledky: {$race['name']}", $txt], ['Results: ' . ($race['name_en'] ?: $race['name']), $txt], self::raceUrl($race, 'res'), 'res:' . $race['id'])) $n++;
            }
            $n += self::clubResults($race, $mine);
        }
        Config::set('notif_res', array_intersect_key($st, $keep));
        return $n;
    }

    /** Souhrn výsledků klubu jeho trenérům (počet závodníků, umístění na stupních) – po konečných výsledcích. */
    private static function clubResults(array $race, array $mine): int
    {
        if (!$mine || !self::coaches()) return 0;
        $by = [];
        $rows = array_column(Db::all('SELECT e.id, p.first_name, p.last_name, p.club_id, c.name AS club FROM entries e JOIN persons p ON p.id = e.person_id LEFT JOIN clubs c ON c.id = p.club_id WHERE e.race_id = ?', [$race['id']]), null, 'id');
        foreach ($mine as $eid => $lines) {
            $e = $rows[$eid] ?? null;
            if (!$e || !$e['club_id']) continue;
            $g = &$by[$e['club_id']];
            $g ??= ['club' => (string)$e['club'], 'n' => 0, 'pod' => []];
            $g['n']++;
            foreach ($lines as $l) if (in_array($l[1], ['1.', '2.', '3.'], true)) $g['pod'][] = $e['last_name'] . ' ' . $e['first_name'] . ' ' . $l[0] . ' ' . $l[1];
            unset($g);
        }
        $n = 0;
        foreach ($by as $cid => $g) {
            if (!self::coaches((string)$cid)) continue;
            $pod = $g['pod'] ? implode(', ', array_slice($g['pod'], 0, 8)) . (count($g['pod']) > 8 ? ' …' : '') : '';
            $n += self::toCoaches((string)$cid, ["Výsledky klubu {$g['club']}: {$race['name']}", "{$g['n']} závodníků" . ($pod ? " · na stupních: $pod" : '')],
                ["Club results {$g['club']}: " . ($race['name_en'] ?: $race['name']), "{$g['n']} racers" . ($pod ? " · podium: $pod" : '')], self::raceUrl($race, 'res'), 'cres:' . $race['id']);
        }
        return $n;
    }

    /** Klub má v závodě zaplacené všechny přihlášky se startovným → jeho trenérům (po zaplacení poslední). */
    public static function clubPaid(array $race, array $entryIds): void
    {
        try {
            if (!$entryIds || !self::coaches()) return;
            $in = implode(',', array_fill(0, count($entryIds), '?'));
            $clubs = array_unique(array_filter(array_column(Db::all("SELECT p.club_id FROM entries e JOIN persons p ON p.id = e.person_id WHERE e.id IN ($in)", array_values($entryIds)), 'club_id')));
            if (!$clubs) return;
            $all = Rows::entries($race['id']);
            $pc = array_column(Db::all('SELECT p.id, p.club_id, c.name FROM persons p LEFT JOIN clubs c ON c.id = p.club_id WHERE p.id IN (SELECT person_id FROM entries WHERE race_id = ?)', [$race['id']]), null, 'id');
            foreach ($clubs as $cid) {
                if (!self::coaches((string)$cid)) continue;
                $sum = 0.0; $cnt = 0; $cur = 'CZK'; $club = '';
                foreach ($all as $e) {
                    if ($e['status'] === 'cancelled' || ($pc[$e['person_id']]['club_id'] ?? null) !== $cid || ($e['fee']['amount'] ?? 0) <= 0) continue;
                    if (!$e['paid']) continue 2;   // ještě někdo nezaplatil
                    $sum += (float)$e['fee']['amount']; $cnt++; $cur = $e['fee']['cur']; $club = (string)$pc[$e['person_id']]['name'];
                }
                if (!$cnt) continue;
                $m = Fees::money($sum, $cur);
                self::toCoaches((string)$cid, ["Klub zaplacen: {$race['name']}", "Startovné klubu $club je celé zaplacené – přihlášek: $cnt, celkem $m."],
                    ['Club paid: ' . ($race['name_en'] ?: $race['name']), "All entry fees of $club are paid – $cnt entries, $m."], self::base() . 'ucet.php#/klub', 'cpay:' . $race['id'] . ':' . $cid . ':' . $cnt);
            }
        } catch (\Throwable $ex) { self::log('clubPaid', $ex); }
    }

    /** Uzávěrka online přihlášek proběhla (posledních 48 h) → pořadatelům jednou (stav přihlášek). */
    public static function deadlinePassed(): int
    {
        $n = 0;
        foreach (Db::all("SELECT * FROM races WHERE external = 0 AND status IN ('prep', 'reg', 'live') AND date_from >= ?", [date('Y-m-d')]) as $race) {
            $s = json_decode((string)$race['settings'], true) ?: [];
            if (empty($s['reg_online']) || (string)($s['reg_until'] ?? '') === '') continue;
            $dl = self::deadline($race);
            if ($dl > time() || time() - $dl > 2 * 86400) continue;
            $c = NotifyDaily::counts($race);
            foreach (self::orgs($race['id']) as $uid => $l) {
                $l = $l ?: 'cs';
                if (self::add('user', (string)$uid, 'deadline', self::tr($l, 'Přihlášky uzavřeny: ', 'Entries closed: ') . $race['name'],
                    self::tr($l, 'Uzávěrka ' . date('j. n. Y H:i', $dl) . " · přihlášeno {$c['n']} (online {$c['web']}) · nezaplaceno {$c['unpaid']}",
                        'Deadline ' . date('j. n. Y H:i', $dl) . " · entries {$c['n']} (online {$c['web']}) · unpaid {$c['unpaid']}"),
                    self::adminUrl('race/' . $race['id'] . '/entries'), 'dlp:' . $race['id'] . ':' . $dl)) $n++;
            }
        }
        return $n;
    }

    // ---------------------------------------------------------------- odeslání

    /** Volá Kernel po odeslání odpovědi: když požadavek něco zařadil do fronty, odešle první dávku (nejvýš 5 zpráv a 4 s). */
    public static function afterResponse(): void
    {
        if (!self::$pending) return;
        self::$pending = false;
        try {
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
            self::flush(5, 4.0);
        } catch (\Throwable $e) { self::log('after', $e); }
    }

    /** Odešle splatné položky fronty. $budget = nejdelší doba odesílání v s (0 = bez omezení). @return array{sent: int, failed: int} */
    public static function flush(int $limit = 100, float $budget = 0): array
    {
        $res = ['sent' => 0, 'failed' => 0];
        $t0 = microtime(true);
        if (!defined('DATA_DIR') || !is_dir(DATA_DIR)) return $res;
        $lock = @fopen(DATA_DIR . '/notify.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return $res;
        try {
            $now = time();
            $rows = Db::all('SELECT q.*, n.title, n.body, n.url, n.kind, n.owner, n.owner_id, s.endpoint, s.p256dh, s.auth FROM notif_queue q JOIN notifs n ON n.id = q.notif_id
                LEFT JOIN push_subs s ON s.id = q.sub_id WHERE q.sent_at IS NULL AND q.send_after <= ? AND q.attempts < ? ORDER BY q.id LIMIT ' . max(1, $limit), [$now, self::MAX_ATTEMPTS]);
            $push = []; $byQ = [];
            $org = (string)(((array)Config::get('org', []))['name'] ?? '');
            foreach ($rows as $q) {
                if ($budget > 0 && microtime(true) - $t0 > $budget) break;
                if ($q['channel'] === 'mail') {
                    try {
                        Mailer::send($q['mail_to'], $q['title'], $q['body'] . ($q['url'] !== '' ? "\n\n" . $q['url'] : '') . ($org !== '' ? "\n\n-- \n$org" : ''));
                        Db::update('notif_queue', ['sent_at' => $now, 'error' => ''], 'id = ?', [$q['id']]);
                        $res['sent']++;
                    } catch (\Throwable $e) { self::retry($q, $e->getMessage()); $res['failed']++; }
                    continue;
                }
                if ($q['endpoint'] === null) { Db::update('notif_queue', ['sent_at' => $now, 'error' => 'zařízení odebráno'], 'id = ?', [$q['id']]); continue; }
                $unread = self::unread((string)$q['owner'], (string)$q['owner_id']);
                $push[(int)$q['id']] = ['endpoint' => $q['endpoint'], 'p256dh' => $q['p256dh'], 'auth' => $q['auth'], 'ttl' => 86400, 'urgency' => 'normal', 'topic' => 'n' . $q['notif_id'],
                    'payload' => json_encode(['t' => $q['title'], 'b' => mb_substr((string)$q['body'], 0, 400), 'u' => $q['url'], 'tag' => $q['kind'] . '-' . $q['notif_id'], 'n' => $unread], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
                $byQ[(int)$q['id']] = $q;
            }
            if ($push) foreach (WebPush::send($push, Mailer::cfg()['from'] ?? '') as $qid => $r) {
                $q = $byQ[$qid];
                if ($r['status'] >= 200 && $r['status'] < 300) {
                    Db::update('notif_queue', ['sent_at' => $now, 'error' => ''], 'id = ?', [$qid]);
                    Db::exec('UPDATE push_subs SET last_ok = ?, fails = 0 WHERE id = ?', [$now, $q['sub_id']]);
                    $res['sent']++;
                } elseif (in_array($r['status'], [404, 410], true) || $r['error'] === 'nepovolená push služba') {   // zařízení už neexistuje
                    Db::exec('DELETE FROM push_subs WHERE id = ?', [$q['sub_id']]);
                    Db::update('notif_queue', ['sent_at' => $now, 'error' => 'zařízení už neexistuje'], 'id = ?', [$qid]);
                } else {
                    Db::exec('UPDATE push_subs SET fails = fails + 1 WHERE id = ?', [$q['sub_id']]);
                    self::retry($q, ($r['status'] ? 'HTTP ' . $r['status'] . ' ' : '') . $r['error']);
                    $res['failed']++;
                }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $res;
    }

    private static function retry(array $q, string $err): void
    {
        $a = (int)$q['attempts'] + 1;
        Db::update('notif_queue', ['attempts' => $a, 'send_after' => time() + 60 * (2 ** $a), 'error' => mb_substr($err, 0, 250)], 'id = ?', [$q['id']]);
    }

    public static function cleanup(): void
    {
        Db::exec('DELETE FROM notif_queue WHERE (sent_at IS NOT NULL AND sent_at < ?) OR (attempts >= ? AND created_at < ?)', [time() - 7 * 86400, self::MAX_ATTEMPTS, time() - 7 * 86400]);
        Db::exec('DELETE FROM notifs WHERE created_at < ? AND id NOT IN (SELECT notif_id FROM notif_queue)', [time() - 180 * 86400]);
        Db::exec("DELETE FROM notifs WHERE owner = 'email' AND created_at < ? AND id NOT IN (SELECT notif_id FROM notif_queue)", [time() - 30 * 86400]);
        Db::exec('DELETE FROM push_subs WHERE fails >= 20');
    }
}
