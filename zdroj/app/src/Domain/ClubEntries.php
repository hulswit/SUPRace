<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Api\EntryToolsApi;
use Sup\Api\RegApi;
use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Mailer;
use Sup\Fed\Seeding;
use Sup\Fed\Source;

/**
 * Přihlášky klubu z veřejného webu (2.9.2, jako 0.21 Race\ClubEntries) – společné pro trenéra (účet závodníka se schválenou rolí)
 * a pro odkaz pro klub od pořadatele. Kontext $k: club_id, club, race_id (odkaz = jen jeden závod), link, via (do entries.via), by.
 * Pravidla: závodníci klubu z registru bez kontaktů; upravovat jde jen přihlášky, které podal klub (source = 'club'), ostatní jen číst;
 * změny jen do uzávěrky. Závodník s e-mailem dostane zprávu o přihlášce od klubu.
 */
final class ClubEntries
{
    public const MAX = 100;

    private static function race(string $id): array
    {
        return Db::one("SELECT * FROM races WHERE id = ? AND external = 0 AND hidden = 0", [$id]) ?? throw new ApiError('NOT_FOUND');
    }

    private static function check(array $k, array $race): void
    {
        if ($k['race_id'] && $k['race_id'] !== $race['id']) throw new ApiError('FORBIDDEN', I18n::t('coach.one_race'));
    }

    private static function open(array $k, array $race): void
    {
        $st = Coaches::state($race, $k['link']);
        if (!$st['open']) throw new ApiError('VALIDATION', I18n::t($st['why'] === 'closed' ? 'racer.reg_closed' : 'coach.cant_enter'));
    }

    /** Závody pro klub: nadcházející s otevřenými přihláškami nebo s přihláškami klubu (odkaz = jen jeho závod). */
    public static function races(array $k): array
    {
        $today = date('Y-m-d');
        $rows = $k['race_id'] ? [self::race($k['race_id'])]
            : Db::all("SELECT * FROM races WHERE status IN ('reg', 'live') AND external = 0 AND hidden = 0 AND COALESCE(date_to, date_from) >= ? ORDER BY date_from, name", [$today]);
        $out = [];
        foreach ($rows as $race) {
            $s = json_decode((string)$race['settings'], true) ?: [];
            $st = Coaches::state($race, $k['link']);
            $mine = self::entriesOf($k, $race, $s, $st['open']);
            if (!$st['open'] && !$mine['entries'] && !$k['race_id']) continue;
            $f = Fees::settings($s);
            $out[] = ['id' => $race['id'], 'slug' => $race['slug'], 'name' => $race['name'], 'name_en' => $race['name_en'], 'date_from' => $race['date_from'], 'date_to' => $race['date_to'],
                'place' => $race['place'], 'open' => $st['open'], 'until' => $st['until'], 'year' => Races::year($race),
                'events' => array_map(fn($e) => ['code' => $e['code'], 'name' => $e['name'], 'name_en' => $e['name_en']],
                    Db::all("SELECT code, name, name_en FROM race_events WHERE race_id = ? AND kind <> 'relay' ORDER BY sort", [$race['id']])),
                'codes' => array_values(array_unique(array_column(Db::all("SELECT code FROM categories WHERE race_id = ? AND prone = 0 AND code <> '' ORDER BY sort", [$race['id']]), 'code'))),
                'online' => Fees::iban($f['account']) !== '', 'eur' => Fees::eurOn($f), 'online_eur' => Fees::eurOn($f) && Fees::canPay($f, 'EUR'), 'consent_required' => !empty($s['consent_required']), 'cup' => self::cupOf($k, $race, $st['open'])] + $mine;
        }
        return $out;
    }

    /** Soutěž klubů: parametry a soupiska klubu (měnit jde do uzávěrky). */
    private static function cupOf(array $k, array $race, bool $open): ?array
    {
        if (!ClubCup::on($race)) return null;
        $c = ClubCup::cfg($race);
        $cand = ClubCup::candidates($race, $k['club_id']);
        return ['max' => $c['max'], 'discs' => $c['discs'], 'groups' => $c['groups'], 'nat' => $c['nat_eff'], 'can_edit' => $open,
            'ids' => array_values(array_column(array_filter($cand, fn($x) => $x['on']), 'id')),
            'cand' => array_map(fn($x) => ['id' => $x['id'], 'name' => $x['last'] . ' ' . $x['first'], 'cat' => $x['cat'], 'bib' => $x['bib'], 'discs' => $x['discs'], 'on' => $x['on'], 'why' => $x['why']], $cand)];
    }

    public static function cupTeam(array $k, string $raceId, array $ids): void
    {
        $race = self::race($raceId);
        self::check($k, $race);
        self::open($k, $race);
        ClubCup::setTeam($race, $k['club_id'], $ids);
    }

    /** Přihlášky klubu v závodě (bez kontaktů) + společné platby podle VS. */
    private static function entriesOf(array $k, array $race, array $s, bool $open): array
    {
        $codes = array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$race['id']]), 'code');
        $cfg = Fees::cfg($race, $s, $codes);
        $ev = [];
        foreach (Db::all("SELECT ee.entry_id, re.code FROM entry_events ee JOIN race_events re ON re.id = ee.event_id WHERE re.race_id = ? AND re.kind <> 'relay' ORDER BY re.sort", [$race['id']]) as $x) $ev[$x['entry_id']][] = $x['code'];
        $list = []; $groups = [];
        foreach (Db::all('SELECT e.*, p.first_name, p.last_name, p.birth_year, p.gender, p.member_no, c.code AS cat_code, c.name AS cat_name, c.name_en AS cat_en
            FROM entries e JOIN persons p ON p.id = e.person_id LEFT JOIN categories c ON c.id = e.category_id WHERE e.race_id = ? AND p.club_id = ?', [$race['id'], $k['club_id']]) as $e) {
            $evs = $ev[$e['id']] ?? [];
            $fee = Fees::of(['code' => (string)$e['cat_code'], 'birth_year' => $e['birth_year'] === null ? null : (int)$e['birth_year'], 'events' => $evs, 'member_no' => $e['member_no'],
                'discount' => $e['discount'], 'pay_method' => $e['pay_method'], 'currency' => $e['currency'], 'source' => $e['source'], 'created_at' => (int)$e['created_at']], $cfg);
            $own = $e['source'] === 'club';
            $off = $e['status'] === 'cancelled';
            $vs = Fees::vs($cfg, $e['vs'], (int)$e['seq']);
            $list[] = ['id' => $e['id'], 'seq' => (int)$e['seq'], 'name' => $e['last_name'] . ' ' . $e['first_name'], 'birth_year' => $e['birth_year'] === null ? null : (int)$e['birth_year'],
                'gender' => $e['gender'], 'code' => (string)$e['cat_code'], 'category' => (string)((I18n::lang() === 'en' && $e['cat_en']) ? $e['cat_en'] : $e['cat_name']), 'events' => $evs,
                'off' => $off, 'bib' => $e['bib'] === null ? null : (int)$e['bib'], 'own' => $own, 'can_edit' => $own && $open, 'by' => $own ? 'club' : ($e['source'] === 'web' ? 'self' : 'org'),
                'fee' => $fee['amount'], 'cur' => $fee['cur'], 'paid' => (bool)$e['paid'], 'pay_method' => $e['pay_method'], 'vs' => (string)($e['vs'] ?? '')];
            if (!$off && $e['pay_method'] === 'online' && $fee['amount']) {
                $g = &$groups[$vs];
                $g ??= ['vs' => $vs, 'count' => 0, 'amount' => 0.0, 'due' => 0.0, 'paid' => 0, 'cur' => $fee['cur'], 'shared' => (string)($e['vs'] ?? '') !== ''];
                $g['count']++;
                $g['amount'] += (float)$fee['amount'];
                if ($e['paid']) $g['paid']++; else $g['due'] += (float)$fee['amount'];
                unset($g);
            }
        }
        usort($list, fn($a, $b) => strcmp(Clubs::norm($a['name']), Clubs::norm($b['name'])));
        $pays = [];
        foreach ($groups as $g) {
            if ($g['count'] < 2 && !$g['shared']) continue;   // společné platby klubu (stejný VS); jednotlivci mají QR u sebe v účtu / e-mailu
            $g['amount'] = round($g['amount'], 2); $g['due'] = round($g['due'], 2);
            $g['pay'] = $g['due'] > 0 ? Fees::payInfo($cfg, $g['due'], $g['vs'], $k['club'], $g['cur']) : null;
            unset($g['shared']);
            $pays[] = $g;
        }
        return ['entries' => $list, 'pays' => $pays];
    }

    /** Závodníci klubu z registru pro výběr na závod (bez kontaktů). */
    public static function roster(array $k, string $raceId): array
    {
        $race = self::race($raceId);
        self::check($k, $race);
        $r = EntryToolsApi::roster($race['id'], $k['club']);
        return ['club' => $k['club'], 'year' => $r['year'], 'kids_max' => $r['kids_max'],
            'persons' => array_map(fn($p) => array_intersect_key($p, array_flip(['id', 'first_name', 'last_name', 'birth_year', 'gender', 'consent', 'code', 'in_race'])), $r['persons'])];
    }

    /**
     * Přihlášení závodníků klubu: items[{person_id | new{first_name, last_name, gender, birth_year}, code, events[]}], pay online (společný VS klubu) | cash,
     * consent = klub potvrzuje souhlasy závodníků se zveřejněním. Nový závodník se stejným jménem a ročníkem jako osoba v registru = ta osoba
     * (jen když je z tohoto klubu nebo bez klubu).
     */
    public static function enter(array $k, string $raceId, array $items, string $pay, bool $consent, string $currency = 'CZK'): array
    {
        $race = self::race($raceId);
        self::check($k, $race);
        self::open($k, $race);
        $s = json_decode((string)$race['settings'], true) ?: [];
        if (!$items) throw new ApiError('VALIDATION', I18n::t('coach.pick'));
        if (count($items) > self::MAX) throw new ApiError('VALIDATION', I18n::t('coach.max', ['n' => self::MAX]));
        if (!empty($s['consent_required']) && !$consent) throw new ApiError('VALIDATION', I18n::t('coach.need_consent'), ['consent' => I18n::t('coach.need_consent')]);
        $year = Races::year($race);
        $evs = array_column(Db::all("SELECT id, code FROM race_events WHERE race_id = ? AND kind <> 'relay'", [$race['id']]), 'id', 'code');
        $existing = [];
        foreach (Db::all('SELECT * FROM entries WHERE race_id = ?', [$race['id']]) as $e) $existing[$e['person_id']] = $e;
        $plan = []; $errs = []; $seen = [];
        foreach (array_values($items) as $it) {
            if (!empty($it['new'])) {
                $n = $it['new'];
                $first = trim(preg_replace('/\s+/u', ' ', (string)$n['first_name'])); $last = trim(preg_replace('/\s+/u', ' ', (string)$n['last_name']));
                $label = $last . ' ' . $first;
                if ($first === '' || $last === '' || !in_array($n['gender'], ['M', 'F'], true) || !$n['birth_year']) { $errs[] = $label . ': ' . I18n::t('coach.new_fill'); continue; }
                $by = (int)$n['birth_year'];
                if ($year - $by < 3 || $year - $by > 100) { $errs[] = $label . ': ' . I18n::t('reg.birth_year'); continue; }
                $pid = Persons::match($first, $last, $by);
                if ($pid) {
                    $pc = Db::val('SELECT club_id FROM persons WHERE id = ?', [$pid]);
                    if ($pc && $pc !== $k['club_id']) { $errs[] = $label . ': ' . I18n::t('coach.other_club'); continue; }
                    $p = ['id' => $pid, 'new' => false];
                } else $p = ['id' => null, 'new' => ['first_name' => $first, 'last_name' => $last, 'gender' => $n['gender'], 'birth_year' => $by]];
                $gender = $n['gender'];
            } else {
                $row = Db::one('SELECT * FROM persons WHERE id = ? AND club_id = ?', [(string)($it['person_id'] ?? ''), $k['club_id']]);
                if (!$row) { $errs[] = I18n::t('coach.not_member'); continue; }
                $label = $row['last_name'] . ' ' . $row['first_name'];
                $by = $row['birth_year'] !== null ? (int)$row['birth_year'] : null;
                $gender = $row['gender'];
                $p = ['id' => $row['id'], 'new' => false];
                if (!in_array($gender, ['M', 'F'], true)) { $errs[] = $label . ': ' . I18n::t('coach.no_gender'); continue; }
            }
            if ($p['id'] && isset($seen[$p['id']])) continue;
            if ($p['id']) $seen[$p['id']] = true;
            $cur = $p['id'] ? ($existing[$p['id']] ?? null) : null;
            if ($cur && $cur['status'] !== 'cancelled') { $errs[] = $label . ': ' . I18n::t('coach.already', ['n' => $cur['seq']]); continue; }
            $ids = [];
            foreach ((array)$it['events'] as $c) if (isset($evs[$c])) $ids[] = $evs[$c];
            if (!$ids) { $errs[] = $label . ': ' . I18n::t('entry.events'); continue; }
            if ($it['code'] === 'Děti' && (!$by || $year - $by > RegApi::KIDS_MAX_AGE)) { $errs[] = $label . ': ' . I18n::t('reg.kids_age', ['n' => RegApi::KIDS_MAX_AGE]); continue; }
            $cat = Races::category($race['id'], $it['code'], $gender);
            if (!$cat) { $errs[] = $label . ': ' . I18n::t('entry.category'); continue; }
            $plan[] = [$p, $cat, $ids, $cur, $label];
        }
        if ($errs) throw new ApiError('VALIDATION', implode("\n", $errs));
        $f = Fees::settings($s);
        $currency = Fees::curOf($currency, $f);   // 2.9.53: měna celé přihlášky klubu
        $pay = $pay === 'online' && Fees::canPay($f, $currency) ? 'online' : 'cash';
        // nezaplacený společný VS klubu v tomto závodě se použije znovu, jinak nový
        $vs = '';
        if ($pay === 'online') {
            $vs = (string)Db::val("SELECT e.vs FROM entries e JOIN persons p ON p.id = e.person_id WHERE e.race_id = ? AND p.club_id = ? AND e.source = 'club' AND e.vs IS NOT NULL AND e.vs <> ''
                AND e.status <> 'cancelled' GROUP BY e.vs HAVING SUM(e.paid) = 0 ORDER BY MAX(e.created_at) DESC LIMIT 1", [$race['id'], $k['club_id']]) ?: EntryToolsApi::clubVs($race);
        }
        $done = [];
        foreach ($plan as [$p, $cat, $evIds, $cur, $label]) {
            $chk = !$p['id'] ? EntryCheck::issues(null, $p['new']) : [];   // 2.9.96: nový závodník – kontrola proti databázi závodníků
            $pid = $p['id'] ?? Persons::save(null, $p['new'] + ['nation' => \Sup\Fed\People::nat(), 'club' => $k['club']], 'club', $race['id']);
            if (!$p['id']) Db::exec('UPDATE persons SET club_id = ? WHERE id = ?', [$k['club_id'], $pid]);
            $id = EntryToolsApi::enter($race, $pid, $cat, $evIds, ['pay_method' => $pay, 'vs' => $vs ?: null, 'via' => $k['via'], 'currency' => $currency], $cur, $consent, 'club');
            if ($cur) Db::exec("UPDATE entries SET source = 'club' WHERE id = ?", [$id]);
            if ($chk) { EntryCheck::apply($id, $chk); EntryCheck::reset(); }
            $done[] = ['id' => $id, 'name' => $label];
            // 2.9.6: závodník s účtem dostane upozornění (zvoneček, push), bez účtu e-mail jako dosud
            if (Notify::accountOf($pid)) Notify::entry($race, $id, $cur ? 'back' : 'new', 'club:' . $k['club']);
            else self::notify($k, $race, $pid, $evIds, 'entered');
        }
        Db::exec('UPDATE races SET rev = rev + 1 WHERE id = ?', [$race['id']]);
        try { Seeding::refresh($race); } catch (\Throwable $e) { error_log('[sup2] seeding: ' . $e->getMessage()); }
        Notify::regBulk($race, $k['club'], array_column($done, 'name'), self::src($k));
        Audit::log('entry.club', null, ['club' => $k['club'], 'count' => count($done), 'pay' => $pay, 'by' => $k['link'] ? 'odkaz' : 'trenér'] + ($vs ? ['vs' => $vs] : [])
            + ($consent ? ['consent' => 'potvrzuje klub'] : []), $race['id']);
        return ['count' => count($done), 'vs' => $vs, 'names' => array_column($done, 'name')];
    }

    /**
     * Hromadná přihláška klubu ze souboru (2.9.15): šablona ČFSAS (.xlsx), CSV nebo tabulka z Excelu – stejný rozbor jako v Registraci pořadatele
     * (EntryToolsApi::bulkParse), klub je vždy klub trenéra / odkazu. Stav řádku: new (přihlásit), update (změnit přihlášku podanou klubem),
     * same (beze změny), locked (už přihlášen jinak – změní jen pořadatel nebo závodník), error. missing = přihlášky podané klubem, které
     * v novém seznamu chybí (nabídnout odhlášení).
     */
    public static function filePreview(array $k, string $raceId, array $src, bool $consent): array
    {
        $race = self::race($raceId);
        self::check($k, $race);
        self::open($k, $race);
        $p = EntryToolsApi::bulkParse(['race_id' => $race['id'], 'file' => $src['file'] ?? null, 'text' => (string)($src['text'] ?? ''), 'club' => $k['club'], 'consent' => $consent ? true : null]);
        $rows = [];
        foreach ($p['rows'] as $r) {
            $in = $r['in'];
            if ($in && $r['status'] !== 'error') {
                if (isset($in['entry'])) {
                    $e = Db::one('SELECT e.source, e.status, p.club_id FROM entries e JOIN persons p ON p.id = e.person_id WHERE e.id = ?', [$in['entry']]);
                    if (!$e || $e['club_id'] !== $k['club_id'] || $e['source'] !== 'club') {
                        $r['status'] = 'locked'; $r['changes'] = [];
                        $r['msg'][] = I18n::t('coach.file_locked');
                    }
                } else {
                    if ($in['birth_year'] === null) { $r['status'] = 'error'; $r['msg'][] = I18n::t('coach.file_year'); }
                    elseif (($pid = Persons::match($in['first_name'], $in['last_name'], $in['birth_year'])) && ($pc = Db::val('SELECT club_id FROM persons WHERE id = ?', [$pid])) && $pc !== $k['club_id']) {
                        $r['status'] = 'error'; $r['msg'][] = I18n::t('coach.other_club');
                    } else $r['status'] = 'new';
                }
            }
            $rows[] = $r;
        }
        $own = $p['missing'] ? array_column(Db::all("SELECT id FROM entries WHERE race_id = ? AND source = 'club'", [$race['id']]), 'id') : [];
        $missing = array_values(array_filter($p['missing'], fn($m) => in_array($m['id'], $own, true)));
        return ['club' => $k['club'], 'consent' => $p['consent'], 'consent_found' => $p['consent_found'], 'rows' => $rows, 'missing' => $missing,
            'counts' => (object)array_count_values(array_column($rows, 'status'))];
    }

    /** Uložení vybraných řádků: nové přihlásí (ClubEntries::enter – společný VS klubu, upozornění), u vlastních změní kategorii a disciplíny, chybějící odhlásí. */
    public static function fileSave(array $k, string $raceId, array $src, array $pick, array $off, string $pay, bool $consent): array
    {
        $p = self::filePreview($k, $raceId, $src, $consent);
        $pick = array_flip($pick);
        $items = []; $upd = [];
        foreach ($p['rows'] as $r) {
            if (!isset($pick[$r['row']])) continue;
            $in = $r['in'];
            if ($r['status'] === 'new') $items[] = ['new' => ['first_name' => $in['first_name'], 'last_name' => $in['last_name'], 'gender' => $in['gender'], 'birth_year' => $in['birth_year']],
                'code' => (string)$in['cat']['code'], 'events' => $in['codes']];
            elseif ($r['status'] === 'update') $upd[] = [$in['entry'], ['code' => (string)$in['cat']['code'], 'events' => $in['codes']]];
        }
        $okOff = array_column($p['missing'], 'id');
        $off = array_values(array_filter($off, fn($id) => in_array($id, $okOff, true)));
        if (!$items && !$upd && !$off) throw new ApiError('VALIDATION', I18n::t('coach.pick'));
        $done = $items ? self::enter($k, $raceId, $items, $pay, $consent || $p['consent'] === true) : ['count' => 0, 'vs' => '', 'names' => []];
        foreach ($upd as [$id, $set]) self::edit($k, $id, $set);
        foreach ($off as $id) self::edit($k, $id, ['off' => true]);
        return ['created' => $done['count'], 'updated' => count($upd), 'off' => count($off), 'vs' => $done['vs']];
    }

    /** Úprava přihlášky podané klubem: disciplíny, kategorie, odhlášení / znovu přihlášení. */
    public static function edit(array $k, string $id, array $set): void
    {
        $e = Db::one('SELECT e.*, p.gender, p.birth_year, p.club_id FROM entries e JOIN persons p ON p.id = e.person_id WHERE e.id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
        if ($e['club_id'] !== $k['club_id']) throw new ApiError('NOT_FOUND');
        if ($e['source'] !== 'club') throw new ApiError('FORBIDDEN', I18n::t('coach.not_own'));
        $race = self::race($e['race_id']);
        self::check($k, $race);
        self::open($k, $race);
        $row = ['updated_at' => time()];
        $log = [];
        $before = array_column(Db::all('SELECT r.code FROM entry_events x JOIN race_events r ON r.id = x.event_id WHERE x.entry_id = ? ORDER BY r.sort', [$id]), 'code');
        if (isset($set['code']) && $set['code'] !== '') {
            $year = Races::year($race);
            if ($set['code'] === 'Děti' && (!$e['birth_year'] || $year - (int)$e['birth_year'] > RegApi::KIDS_MAX_AGE)) throw new ApiError('VALIDATION', I18n::t('reg.kids_age', ['n' => RegApi::KIDS_MAX_AGE]));
            $cat = Races::category($race['id'], $set['code'], $e['gender']) ?? throw new ApiError('VALIDATION', I18n::t('entry.category'));
            if ($cat['id'] !== $e['category_id']) {
                $row['category_id'] = $cat['id']; $row['group_id'] = $cat['group_id'];
                if ($cat['group_id'] !== $e['group_id']) $row['bib'] = null;
                $log['code'] = $set['code'];
            }
        }
        if (isset($set['events'])) {
            $ids = array_column(Db::all("SELECT id, code FROM race_events WHERE race_id = ? AND kind <> 'relay'", [$race['id']]), 'id', 'code');
            $sel = array_values(array_filter(array_map(fn($c) => $ids[$c] ?? null, (array)$set['events'])));
            if (!$sel) throw new ApiError('VALIDATION', I18n::t('racer.events_none'));
            Db::exec("DELETE FROM entry_events WHERE entry_id = ? AND event_id IN (SELECT id FROM race_events WHERE race_id = ? AND kind <> 'relay')", [$id, $race['id']]);
            foreach ($sel as $ev) Db::insert('entry_events', ['entry_id' => $id, 'event_id' => $ev]);
            $log['events'] = implode(', ', (array)$set['events']);
        }
        if (isset($set['off'])) {
            $row['status'] = $set['off'] ? 'cancelled' : 'ok';
            if ($set['off'] && $e['cup_club_id']) $row['cup_club_id'] = null;
            $log['off'] = $set['off'];
        } elseif (isset($set['events']) && $e['status'] === 'cancelled') { $row['status'] = 'ok'; $log['restored'] = true; }
        Db::update('entries', $row, 'id = ?', [$id]);
        Db::exec('UPDATE races SET rev = rev + 1 WHERE id = ?', [$race['id']]);
        Audit::log('entry.club_edit', $id, ['club' => $k['club']] + $log, $race['id']);
        // 2.9.6: upozornění závodníkovi (s účtem; bez účtu e-mail při odhlášení jako dosud) a pořadatelům (změna v registraci)
        $what = !empty($set['off']) ? 'off' : (($row['status'] ?? '') === 'ok' && $e['status'] === 'cancelled' ? 'back' : 'change');
        if (Notify::accountOf($e['person_id'])) Notify::entry($race, $id, $what, 'club:' . $k['club']);
        elseif ($what === 'off') self::notify($k, $race, $e['person_id'], [], 'off');
        Notify::regChange($race, $id, $what, self::src($k), $before);
    }

    /** Odkud přišla změna (pro upozornění pořadatelům): trenér (jméno a klub) nebo odkaz pro klub. */
    private static function src(array $k): string
    {
        return $k['link'] ? 'link:' . $k['club'] : 'coach:' . preg_replace('/^trenér /u', '', (string)$k['via']);
    }

    /** Zpráva závodníkovi o přihlášce od klubu (jen s e-mailem a nastavenými e-maily). */
    private static function notify(array $k, array $race, string $pid, array $evIds, string $kind): void
    {
        if (!Mailer::ready()) return;
        $p = Db::one('SELECT email FROM persons WHERE id = ?', [$pid]);
        if (!$p || !$p['email']) return;
        $l = (string)(Db::val('SELECT lang FROM racer_accounts WHERE person_id = ?', [$pid]) ?: 'cs');
        $discs = $evIds ? implode(', ', array_column(Db::all('SELECT name FROM race_events WHERE id IN (' . implode(',', array_fill(0, count($evIds), '?')) . ') ORDER BY sort', $evIds), 'name')) : '';
        $prev = I18n::lang();
        I18n::set($l);
        try {
            $org = (string)(\Sup\Core\Config::get('org', [])['name'] ?? 'SUP');
            $vars = ['club' => $k['by'], 'race' => $race['name'], 'date' => date('j. n. Y', (int)strtotime($race['date_from'])), 'discs' => $discs, 'org' => $org,
                'url' => \Sup\Api\OpsApi::baseUrl() . 'zavod.php?z=' . $race['slug']];
            Mailer::send($p['email'], I18n::t("cm.$kind.subj", $vars), I18n::t("cm.$kind.text", $vars));
        } catch (\Throwable $e) { error_log('[sup2] club mail: ' . $e->getMessage()); }
        finally { I18n::set($prev); }
    }

    /**
     * Výsledky klubu za období (trenér): všechny výsledky závodníků klubu (i bez souhlasu se zveřejněním – trenér je zná),
     * konečné i průběžné skupiny, závody v aplikaci i mimo ni.
     */
    public static function results(array $k, string $from, string $to): array
    {
        $out = [];
        $was = Confirm::$public;
        Confirm::$public = true;
        try {
            foreach (Db::all("SELECT * FROM races WHERE hidden = 0 AND status <> 'prep' AND date_from >= ? AND date_from <= ? ORDER BY date_from, name", [$from, $to]) as $race) {
                $base = ['date' => $race['date_from'], 'race' => (I18n::lang() === 'en' && $race['name_en']) ? $race['name_en'] : $race['name'], 'slug' => $race['slug']];
                if ((int)$race['external']) {
                    foreach (Db::all('SELECT x.*, p.first_name AS pf, p.last_name AS pl FROM ext_results x JOIN persons p ON p.id = x.person_id WHERE x.race_id = ? AND p.club_id = ? ORDER BY x.disc, x.seq', [$race['id'], $k['club_id']]) as $x) {
                        if ($x['status'] === 'DNS') continue;
                        $out[] = $base + ['disc' => $x['disc'], 'grp' => Source::group($x['cat'], $x['gender']), 'name' => $x['pl'] . ' ' . $x['pf'], 'place' => $x['place'] === null ? null : (int)$x['place'],
                            'st' => (string)$x['status'], 'res' => (string)$x['time'], 'final' => true];
                    }
                    continue;
                }
                $mine = array_column(Db::all('SELECT e.id, p.first_name, p.last_name FROM entries e JOIN persons p ON p.id = e.person_id WHERE e.race_id = ? AND p.club_id = ?', [$race['id'], $k['club_id']]), null, 'id');
                if (!$mine) continue;
                $res = Results::forRace($race, Results::people($race, 'organizer'));
                foreach ($res['events'] as $ev) {
                    if ($ev['kind'] === 'relay') continue;
                    foreach ($ev['groups'] as $g) foreach ($g['rows'] as $r) {
                        $e = $mine[$r['id']] ?? null;
                        if (!$e || in_array($r['status'], ['DNS', 'WAIT'], true)) continue;
                        $out[] = $base + ['disc' => $ev['code'], 'grp' => $g['name'], 'name' => $e['last_name'] . ' ' . $e['first_name'], 'place' => $r['rank'] === null ? null : (int)$r['rank'],
                            'st' => (string)$r['status'], 'res' => (string)$r['res'], 'final' => (bool)$g['complete']];
                    }
                }
            }
        } finally { Confirm::$public = $was; }
        $places = array_filter(array_column($out, 'place'));
        return ['from' => $from, 'to' => $to, 'rows' => $out, 'stats' => ['races' => count(array_unique(array_column($out, 'slug'))), 'starts' => count($out),
            'athletes' => count(array_unique(array_column($out, 'name'))), 'wins' => count(array_filter($places, fn($x) => $x === 1)), 'podiums' => count(array_filter($places, fn($x) => $x <= 3))]];
    }
}
