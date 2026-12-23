<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Api\ApiError;
use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Core\Ulid;
use Sup\Domain\Notify;
use Sup\Domain\Races;

/**
 * Žádosti závodníků o započítání závodu mimo federaci do rankingu (2.9.14, převzato z 0.21 RankRequests od 0.14.15).
 *
 * Závodník s účtem napojeným na osobu vyplní závod, datum, místo, disciplínu, kategorii, umístění a počet startujících a doloží výsledkovou
 * listinu – PDF / JPG / PNG do 2,5 MB (typ podle obsahu; uloží se do složky dat requests/, vidí ho jen správce) nebo odkaz. Správcům přijde
 * upozornění. Schválení zapíše výsledek do závodu mimo aplikaci (vybraného nebo nového), zařadí závod do rankingu s hodnotou určenou správcem
 * a pošle závodníkovi upozornění i e-mail; zamítnutí vyžaduje důvod. Údaje žádosti jsou v rank_requests.data (JSON) – databáze se nemění.
 */
final class RankRequests
{
    public const MAX_FILE = 2_621_440;   // 2,5 MB
    public const CATS = ['Open', 'Sport', 'Děti', 'ParaSup'];
    public const STATUSES = ['open', 'approved', 'rejected', 'cancelled', 'dropped'];
    private const MIME = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];

    private static function bad(string $field, string $msg): ApiError { return new ApiError('VALIDATION', $msg, [$field => $msg]); }

    public static function dir(): string
    {
        $d = DATA_DIR . '/requests';
        if (!is_dir($d)) {
            @mkdir($d, 0770, true);
            @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($d . '/index.html', '');
        }
        return $d;
    }

    /** Uloží doklad z data: URL, typ podle obsahu. @return array{0: string, 1: string} [soubor, mime] */
    public static function storeFile(string $dataUrl): array
    {
        if (!preg_match('~^data:[\w./+-]*;base64,~', $dataUrl)) throw self::bad('file', 'Výsledkovou listinu se nepodařilo načíst.');
        $bin = base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1), true);
        if ($bin === false || $bin === '') throw self::bad('file', 'Výsledkovou listinu se nepodařilo načíst.');
        if (strlen($bin) > self::MAX_FILE) throw self::bad('file', 'Soubor je příliš velký – nejvýš 2,5 MB. Zmenšete ho, nebo pošlete odkaz na výsledky.');
        $ext = str_starts_with($bin, '%PDF-') ? 'pdf' : (str_starts_with($bin, "\xFF\xD8\xFF") ? 'jpg' : (str_starts_with($bin, "\x89PNG\r\n\x1a\n") ? 'png' : ''));
        if ($ext === '') throw self::bad('file', 'Výsledková listina musí být PDF, JPG nebo PNG.');
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        if (@file_put_contents(self::dir() . '/' . $name, $bin) === false) throw new ApiError('SERVER', 'Soubor se nepodařilo uložit (práva složky dat).');
        return [$name, self::MIME[$ext]];
    }

    public static function dropFile(string $file): void
    {
        if ($file !== '' && preg_match('/^[a-f0-9]{32}\.(pdf|jpg|png)$/', $file)) @unlink(self::dir() . '/' . $file);
    }

    private static function d(string $iso): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m) ? (int)$m[3] . '. ' . (int)$m[2] . '. ' . $m[1] : $iso;
    }

    private static function data(array $r): array { return json_decode((string)$r['data'], true) ?: []; }

    private static function str(mixed $v, int $max): string { return mb_substr(trim((string)$v), 0, $max); }

    /** Nová žádost závodníka (účet napojený na osobu). */
    public static function create(array $person, array $account, array $in): string
    {
        $name = self::str($in['race_name'] ?? '', 190);
        if ($name === '') throw self::bad('race_name', 'Zadejte název závodu.');
        $date = (string)($in['date_from'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) throw self::bad('date_from', 'Zadejte datum závodu.');
        if ($date > date('Y-m-d')) throw self::bad('date_from', 'Závod ještě neproběhl.');
        if ($date < Ranking::from(date('Y-m-d'))) throw self::bad('date_from', 'Závod je starší než období rankingu (' . Ranking::weeks() . ' týdnů) – do rankingu by se už nezapočítal.');
        $disc = (string)($in['disc'] ?? '');
        if (!isset(Source::DISCS[$disc])) throw self::bad('disc', 'Vyberte disciplínu.');
        $cat = (string)($in['category'] ?? '');
        if (!in_array($cat, self::CATS, true)) throw self::bad('category', 'Vyberte kategorii.');
        if (!in_array($person['gender'], ['M', 'F'], true)) throw new ApiError('VALIDATION', 'V údajích závodníka chybí pohlaví – požádejte o opravu v Moje údaje.');
        $pl = (int)($in['place_no'] ?? 0);
        if ($pl < 1 || $pl > 999) throw self::bad('place_no', 'Zadejte umístění v kategorii (1, 2, 3…).');
        $st = $in['starters'] ?? null;
        if ($st !== null && ((int)$st < $pl || (int)$st > 9999)) throw self::bad('starters', 'Počet startujících v kategorii nesmí být menší než umístění.');
        $url = self::str($in['result_url'] ?? '', 300);
        if ($url !== '' && !preg_match('~^https?://\S+$~i', $url)) throw self::bad('result_url', 'Odkaz na výsledky musí začínat http:// nebo https://.');
        $file = (string)($in['file'] ?? '');
        if ($file === '' && $url === '') throw self::bad('file', 'Přiložte výsledkovou listinu (PDF, JPG, PNG) nebo zadejte odkaz na výsledky.');
        foreach (Db::all("SELECT data FROM rank_requests WHERE person_id = ? AND status IN ('open', 'approved')", [$person['id']]) as $x) {
            $o = json_decode((string)$x['data'], true) ?: [];
            if (($o['date_from'] ?? '') === $date && ($o['disc'] ?? '') === $disc) throw self::bad('disc', 'Žádost o tento závod a disciplínu už máte podanou.');
        }
        [$fn, $mime] = $file !== '' ? self::storeFile($file) : ['', ''];
        $data = ['race_name' => $name, 'date_from' => $date, 'place' => self::str($in['place'] ?? '', 190), 'disc' => $disc, 'category' => $cat, 'gender' => $person['gender'],
            'place_no' => $pl, 'starters' => $st === null ? null : (int)$st, 'result_url' => $url, 'file' => $fn, 'file_mime' => $mime,
            'file_name' => $fn !== '' ? (mb_substr((string)preg_replace('/[\\\\\/:*?"<>|\r\n]+/', '_', (string)($in['file_name'] ?? '')), 0, 190) ?: 'vysledky') : '',
            'note' => self::str($in['note'] ?? '', 1000), 'account_id' => (string)$account['id']];
        $id = Ulid::new();
        Db::insert('rank_requests', ['id' => $id, 'person_id' => $person['id'], 'status' => 'open', 'race_id' => null, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => time(), 'resolved_at' => null]);
        Audit::log('rank_request.create', $person['id'], ['race' => $name, 'date' => $date, 'disc' => $disc, 'place_no' => $pl]);
        $who = trim($person['first_name'] . ' ' . $person['last_name']);
        Notify::admins('admin_req', ["Žádost o ranking: $who", "$name, " . self::d($date) . ' · ' . Source::DISCS[$disc] . " · $cat · $pl. místo"],
            ["Ranking request: $who", "$name, $date · " . Source::DISCS[$disc] . " · $cat · place $pl"], Notify::adminUrl('fed/ranking'), 'rr:' . $id);
        return $id;
    }

    /** Hodnota závodu a body podle kategorie (jen u schválené). */
    private static function value(array $r, array $o): array
    {
        if ($r['status'] !== 'approved') return [null, null];
        $v = in_array($o['category'] ?? '', ['Sport', 'ParaSup'], true) ? (int)($o['value_sport'] ?? 0) : (int)($o['value_open'] ?? 0);
        if ($v <= 0) return [null, null];
        $psys = null;
        if ($r['race_id']) { $sid = Db::val('SELECT series_id FROM series_races WHERE race_id = ? LIMIT 1', [$r['race_id']]); if ($sid) $psys = PointSystems::ofSeries((string)$sid); }
        return [$v, PointSystems::pts($psys, (int)($o['place_no'] ?? 0), $v)];
    }

    /** Žádost pro závodníka (bez souboru a interních údajů). */
    public static function view(array $r): array
    {
        $o = self::data($r);
        [$value, $pts] = self::value($r, $o);
        return ['id' => $r['id'], 'race' => (string)($o['race_name'] ?? ''), 'date' => (string)($o['date_from'] ?? ''), 'place' => (string)($o['place'] ?? ''), 'disc' => (string)($o['disc'] ?? ''),
            'category' => (string)($o['category'] ?? ''), 'place_no' => (int)($o['place_no'] ?? 0), 'starters' => isset($o['starters']) && $o['starters'] !== null && $o['starters'] !== '' ? (int)$o['starters'] : null,
            'url' => (string)($o['result_url'] ?? ''), 'has_file' => (string)($o['file'] ?? '') !== '', 'file_name' => (string)($o['file_name'] ?? ''), 'note' => (string)($o['note'] ?? ''),
            'status' => $r['status'] === 'dropped' ? 'cancelled' : (string)$r['status'], 'answer' => (string)($o['answer'] ?? ''), 'value' => $value, 'pts' => $pts,
            'created_at' => (int)$r['created_at'], 'resolved_at' => $r['resolved_at'] === null ? null : (int)$r['resolved_at']];
    }

    public static function ofPerson(?string $pid): array
    {
        if (!$pid) return [];
        return array_map([self::class, 'view'], Db::all('SELECT * FROM rank_requests WHERE person_id = ? ORDER BY created_at DESC, id DESC LIMIT 50', [$pid]));
    }

    /** Pro správce: otevřené a posledních 30 vyřízených s údaji osoby a návrhem závodu mimo aplikaci; seznam závodů mimo aplikaci. */
    public static function admin(): array
    {
        $ext = Db::all('SELECT id, name, date_from, date_to, place, rank_on, rank_open, rank_sport, hidden FROM races WHERE external = 1 AND date_from >= ? ORDER BY date_from DESC, name',
            [date('Y-m-d', strtotime('-3 years'))]);
        $row = function (array $r) use ($ext): array {
            $o = self::data($r);
            $p = $r['person_id'] ? Db::one('SELECT p.id, p.first_name, p.last_name, p.birth_year, p.member, p.member_no, p.nation, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id WHERE p.id = ?', [$r['person_id']]) : null;
            $v = self::view($r);
            $v['person'] = ['id' => (string)($p['id'] ?? ''), 'name' => $p ? trim($p['last_name'] . ' ' . $p['first_name']) : '?', 'year' => isset($p['birth_year']) ? (int)$p['birth_year'] : null,
                'club' => (string)($p['club'] ?? ''), 'member' => (bool)($p['member'] ?? false), 'member_no' => (string)($p['member_no'] ?? ''), 'nat' => (string)($p['nation'] ?? '')];
            $v['email'] = !empty($o['account_id']) ? (string)Db::val('SELECT email FROM racer_accounts WHERE id = ?', [$o['account_id']]) : '';
            $v['gender'] = (string)($o['gender'] ?? '');
            $v['race_id'] = $r['race_id'];
            $v['resolved_by'] = (string)($o['resolved_by'] ?? '');
            $v['value_open'] = (int)($o['value_open'] ?? 0); $v['value_sport'] = (int)($o['value_sport'] ?? 0);
            // návrh: závod mimo aplikaci ve stejném termínu (± 1 den), s nejpodobnějším názvem
            $best = null; $score = -1.0; $date = (string)($o['date_from'] ?? '');
            foreach ($ext as $x) {
                $in = $x['date_from'] <= $date && ($x['date_to'] ?: $x['date_from']) >= $date;
                if (!$in && abs(strtotime($x['date_from']) - strtotime($date)) > 86400) continue;
                similar_text(Parse::norm($x['name']), Parse::norm($o['race_name'] ?? ''), $pc);
                if ($pc > $score) { $score = $pc; $best = $x['id']; }
            }
            $v['suggest'] = $best;
            return $v;
        };
        return ['open' => array_map($row, Db::all("SELECT * FROM rank_requests WHERE status IN ('open', 'new') ORDER BY created_at, id")),
            'done' => array_map($row, Db::all("SELECT * FROM rank_requests WHERE status IN ('approved', 'rejected') ORDER BY resolved_at DESC, id DESC LIMIT 30")),
            'ext' => array_map(fn($x) => ['id' => $x['id'], 'name' => $x['name'], 'date_from' => $x['date_from'], 'place' => (string)($x['place'] ?? ''), 'hidden' => (bool)$x['hidden'],
                'on' => (bool)$x['rank_on'], 'open' => (int)$x['rank_open'], 'sport' => (int)$x['rank_sport']], $ext)];
    }

    public static function find(string $id, bool $open = true): array
    {
        $r = Db::one('SELECT * FROM rank_requests WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
        if ($open && !in_array($r['status'], ['open', 'new'], true)) throw new ApiError('VALIDATION', 'Žádost už je vyřízená.');
        return $r;
    }

    /** Doklad pro správce. */
    public static function file(string $id): array
    {
        $o = self::data(self::find($id, false));
        $f = (string)($o['file'] ?? '');
        $path = self::dir() . '/' . $f;
        if ($f === '' || !preg_match('/^[a-f0-9]{32}\.(pdf|jpg|png)$/', $f) || !is_file($path)) throw new ApiError('NOT_FOUND');
        $ext = pathinfo($f, PATHINFO_EXTENSION);
        $name = (string)($o['file_name'] ?? '') ?: 'vysledky';
        if (!str_ends_with(strtolower($name), '.' . $ext)) $name .= '.' . $ext;
        return ['name' => $name, 'mime' => self::MIME[$ext], 'data' => base64_encode((string)file_get_contents($path))];
    }

    /** Schválení: výsledek do závodu mimo aplikaci (vybraného nebo nového), závod do rankingu s hodnotou, upozornění závodníkovi. */
    public static function approve(array $a, string $actor): array
    {
        $r = self::find($a['id']);
        $o = self::data($r);
        $pid = (string)$r['person_id'];
        $p = $pid ? Db::one('SELECT p.*, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id WHERE p.id = ?', [$pid]) : null;
        if (!$p) throw new ApiError('VALIDATION', 'Závodník žádosti už v evidenci není.');
        foreach (['open', 'sport'] as $k) if ($a[$k] < 1 || $a[$k] > 10000) throw self::bad($k, 'Hodnota závodu – body vítěze 1–10 000.');
        $place = (int)($a['place_no'] ?? 0) ?: (int)$o['place_no'];
        if ($place < 1) throw self::bad('place_no', 'Umístění musí být kladné číslo.');
        $cat = in_array($a['category'] ?? '', self::CATS, true) ? $a['category'] : (string)$o['category'];
        $disc = (string)$o['disc'];
        if (!empty($a['race_id'])) {
            $race = Db::one('SELECT * FROM races WHERE id = ? AND external = 1', [$a['race_id']]) ?? throw self::bad('race_id', 'Vyberte závod mimo aplikaci.');
        } else {
            $nr = (array)($a['race'] ?? []);
            $nm = self::str($nr['name'] ?? '', 190) ?: (string)$o['race_name'];
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($nr['date_from'] ?? '')) ? (string)$nr['date_from'] : (string)$o['date_from'];
            $url = (string)($o['result_url'] ?? '');
            $id = Ulid::new();
            Db::insert('races', ['id' => $id, 'slug' => Races::slug($nm, $date), 'name' => $nm, 'date_from' => $date, 'date_to' => null, 'place' => self::str($nr['place'] ?? ($o['place'] ?? ''), 190) ?: null,
                'country' => Parse::nat($nr['country'] ?? '') ?: People::nat(), 'status' => 'done', 'hidden' => !empty($nr['hidden']) ? 1 : 0, 'external' => 1,
                'settings' => json_encode(['public_url' => preg_match('~^https?://~i', $url) ? $url : '', 'description' => '', 'ext_discs' => [$disc]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => time(), 'updated_at' => time()]);
            Audit::log('race.create', $id, ['name' => $nm, 'external' => true], $id);
            $race = Db::one('SELECT * FROM races WHERE id = ?', [$id]);
        }
        $rid = $race['id'];
        if (Db::val('SELECT 1 FROM ext_results WHERE race_id = ? AND disc = ? AND person_id = ?', [$rid, $disc, $pid]))
            throw self::bad('race_id', 'Závodník už má v tomto závodě výsledek v disciplíně ' . Source::DISCS[$disc] . '.');
        $seq = (int)Db::val('SELECT COALESCE(MAX(seq), 0) FROM ext_results WHERE race_id = ?', [$rid]);
        Db::insert('ext_results', ['id' => Ulid::new(), 'race_id' => $rid, 'disc' => $disc, 'cat' => $cat, 'gender' => (string)$o['gender'], 'place' => $place, 'status' => '',
            'first_name' => $p['first_name'], 'last_name' => $p['last_name'], 'birth_year' => $p['birth_year'], 'club' => (string)($p['club'] ?? ''), 'member_no' => (string)($p['member_no'] ?? ''),
            'nat' => (string)($p['nation'] ?? ''), 'time' => '', 'person_id' => $pid, 'pub' => (int)$p['consent_publish'] ? 1 : 0, 'seq' => $seq + 1]);
        Db::insert('ext_imports', ['id' => Ulid::new(), 'race_id' => $rid, 'created_at' => time(), 'actor' => mb_substr($actor, 0, 255), 'action' => 'žádost závodníka',
            'file' => mb_substr(trim($p['first_name'] . ' ' . $p['last_name']), 0, 190), 'discs' => $disc . ' 1', 'rows_n' => 1, 'skipped' => 0]);
        $s = json_decode((string)$race['settings'], true) ?: [];
        if (!in_array($disc, (array)($s['ext_discs'] ?? []), true)) { $s['ext_discs'] = array_values(array_unique([...(array)($s['ext_discs'] ?? []), $disc]));
            Db::exec('UPDATE races SET settings = ? WHERE id = ?', [json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $rid]); }
        $rank = ['rank_on' => 1, 'rank_open' => $a['open'], 'rank_sport' => $a['sport'], 'rank_mode' => 'fixed'];
        $diff = array_filter($rank, fn($v, $k) => (string)$race[$k] !== (string)$v, ARRAY_FILTER_USE_BOTH);
        Db::update('races', $rank + ['updated_at' => time()], 'id = ?', [$rid]);
        if ($diff) Audit::log('race.ranking', $rid, $diff, $rid);
        People::reset(); Source::reset(); Ranking::reset();
        Series::recalcRace($rid);
        Seeding::upcoming();
        $answer = self::str($a['answer'] ?? '', 1000);
        $o = array_merge($o, ['value_open' => $a['open'], 'value_sport' => $a['sport'], 'place_no' => $place, 'category' => $cat, 'answer' => $answer, 'resolved_by' => mb_substr($actor, 0, 255)]);
        Db::update('rank_requests', ['status' => 'approved', 'race_id' => $rid, 'data' => json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'resolved_at' => time()], 'id = ?', [$r['id']]);
        Audit::log('rank_request.approve', $pid, ['race' => $race['name'], 'disc' => $disc, 'place_no' => $place, 'open' => $a['open'], 'sport' => $a['sport']], $rid);
        [$value, $pts] = self::value(['status' => 'approved', 'race_id' => $rid], $o);
        self::notify($r['id'], true, "Výsledek se započítává do rankingu: {$place}. místo, hodnota závodu $value (body vítěze) = $pts bodů." . ($answer !== '' ? " Poznámka správce: $answer" : ''),
            "The result counts towards the ranking: place {$place}, race value $value (winner’s points) = $pts points." . ($answer !== '' ? " Administrator’s note: $answer" : ''));
        return ['race_id' => $rid];
    }

    public static function reject(string $id, string $answer, string $actor): void
    {
        $r = self::find($id);
        $answer = self::str($answer, 1000);
        if ($answer === '') throw self::bad('answer', 'Napište důvod zamítnutí.');
        $o = array_merge(self::data($r), ['answer' => $answer, 'resolved_by' => mb_substr($actor, 0, 255)]);
        Db::update('rank_requests', ['status' => 'rejected', 'data' => json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'resolved_at' => time()], 'id = ?', [$id]);
        Audit::log('rank_request.reject', (string)$r['person_id'], ['race' => $o['race_name'] ?? '', 'answer' => $answer]);
        self::notify($id, false, "Důvod: $answer", "Reason: $answer");
    }

    /** Upozornění a e-mail závodníkovi (účet žádosti). */
    private static function notify(string $id, bool $ok, string $cs, string $en): void
    {
        $r = Db::one('SELECT * FROM rank_requests WHERE id = ?', [$id]);
        $o = self::data($r);
        $acc = !empty($o['account_id']) ? Db::one('SELECT id, email, lang FROM racer_accounts WHERE id = ?', [$o['account_id']]) : null;
        if (!$acc) return;
        $isEn = ($acc['lang'] ?? 'cs') === 'en';
        $what = $isEn ? ($ok ? 'approved' : 'rejected') : ($ok ? 'schválena' : 'zamítnuta');
        $race = ($o['race_name'] ?? '') . ' (' . ($isEn ? ($o['date_from'] ?? '') : self::d((string)($o['date_from'] ?? ''))) . ', ' . (Source::DISCS[$o['disc'] ?? ''] ?? '') . ')';
        Notify::add('racer', (string)$acc['id'], 'account', ($isEn ? 'Ranking request ' : 'Žádost o ranking ') . $what, "$race – " . ($isEn ? $en : $cs),
            Notify::base() . 'ucet.php#/ranking', 'rrd:' . $id, (string)$acc['email']);
    }

    /** Zrušení vlastní otevřené žádosti závodníkem. */
    public static function cancel(string $id, string $pid): void
    {
        $r = self::find($id);
        if ((string)$r['person_id'] !== $pid) throw new ApiError('NOT_FOUND');
        $o = self::data($r);
        self::dropFile((string)($o['file'] ?? ''));
        $o['file'] = '';
        Db::update('rank_requests', ['status' => 'cancelled', 'data' => json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'resolved_at' => time()], 'id = ?', [$id]);
        Audit::log('rank_request.cancel', $pid, ['race' => $o['race_name'] ?? '']);
    }

    /** Zrušení účtu: otevřené žádosti se zruší, doklady všech žádostí účtu se smažou. */
    public static function forgetAccount(string $accountId): void
    {
        foreach (Db::all('SELECT * FROM rank_requests') as $r) {
            $o = self::data($r);
            if ((string)($o['account_id'] ?? '') !== $accountId) continue;
            self::dropFile((string)($o['file'] ?? ''));
            $o['file'] = '';
            $st = in_array($r['status'], ['open', 'new'], true) ? 'dropped' : $r['status'];
            Db::update('rank_requests', ['status' => $st, 'data' => json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'resolved_at' => $st === 'dropped' ? time() : $r['resolved_at']], 'id = ?', [$r['id']]);
        }
    }
}
