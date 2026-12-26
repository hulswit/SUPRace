<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Throttle;
use Sup\Core\Ulid;
use Sup\Domain\Clubs;
use Sup\Domain\Fees;
use Sup\Domain\Persons;
use Sup\Domain\PrivacyPolicy;
use Sup\Domain\Races;
use Sup\Domain\Template;

/**
 * Přihlašování: nastavení v administraci (raceRegSave) a veřejný formulář (regInfo, regQuote, regSubmit – bez přihlášení).
 * Veřejná přihláška nikdy nepřepíše údaje existující osoby: jen doplní prázdné, rozdíly zapíše do poznámky přihlášky pro pořadatele.
 */
final class RegApi
{
    public const KIDS_MAX_AGE = 15;
    private const PUB_ENTRY = [
        'first_name' => ['type' => 'string', 'min' => 1, 'max' => 80],
        'last_name' => ['type' => 'string', 'min' => 1, 'max' => 80],
        'gender' => ['type' => 'enum', 'values' => ['M', 'F']],
        'birth_year' => ['type' => 'int', 'min' => 1900, 'max' => 2100],
        'nation' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => ''],
        'club' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''],
        'member_no' => ['type' => 'string', 'max' => 30, 'opt' => true, 'def' => ''],
        'email' => ['type' => 'email', 'min' => 3],
        'phone' => ['type' => 'string', 'max' => 30, 'opt' => true, 'def' => ''],
        'category' => ['type' => 'string', 'max' => 20],
        'events' => ['type' => 'array', 'of' => ['type' => 'string', 'max' => 3], 'max' => 7],
        'para_class' => ['type' => 'enum', 'values' => ['', 'PD1', 'PD2', 'PD3', 'PD4'], 'opt' => true, 'def' => ''],
        'note' => ['type' => 'string', 'max' => 1000, 'opt' => true, 'def' => ''],
        'pay_method' => ['type' => 'enum', 'values' => ['', 'online', 'cash'], 'opt' => true, 'def' => ''],
        'currency' => ['type' => 'enum', 'values' => ['CZK', 'EUR'], 'opt' => true, 'def' => 'CZK'],
        'consent_gdpr' => ['type' => 'bool', 'opt' => true, 'def' => false],
        'consent_publish' => ['type' => 'bool', 'opt' => true, 'def' => false],
        'consent_photo' => ['type' => 'bool', 'opt' => true, 'def' => false],
    ];
    public const DONE = '{ updated: boolean; name: string; seq: number; category: string; events: string[]; fee: ' . self::FEE . '; pay_method: "cash" | "online"; pay: ' . self::PAY . ' | null; offer: string }';
    public const ENTRY_ARGS = self::PUB_ENTRY;
    public const FEE = '{ amount: number | null; cur: "CZK" | "EUR"; text: string; missing: boolean }';
    public const PAY = '{ cur: "CZK" | "EUR"; kind: "spd" | "epc"; account: string; iban: string; swift: string; recipient: string; amount: number; vs: string; msg: string; due: string; qr: string }';

    public static function fns(): array
    {
        return [
            // 2.9.56: výchozí zásady zpracování osobních údajů (jako 0.21) – šablona s doplněnými údaji správce, nebo doplnění údajů do textu
            'racePrivacyFill' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid', 'text' => ['type' => 'string', 'max' => 20000, 'opt' => true, 'def' => ''],
                    'gdpr' => ['type' => 'object', 'props' => ['org' => 'string?', 'email' => 'string?', 'term' => 'string?', 'ico' => 'string?', 'addr' => 'string?', 'phone' => 'string?', 'reg' => 'string?']]],
                'ret' => '{ text: string; missing: string[] }',
                'run' => function (array $a) {
                    $r = Db::one('SELECT name FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $txt = PrivacyPolicy::fill($a['text'], (string)$r['name'], $a['gdpr']);
                    return ['text' => $txt, 'missing' => PrivacyPolicy::placeholders($txt)];
                },
            ],
            'raceRegSave' => [
                'auth' => 'race', 'write' => true,
                'args' => [
                    'race_id' => 'ulid',
                    'reg_online' => 'bool',
                    'reg_until' => ['type' => 'string', 'max' => 16, 'opt' => true, 'def' => ''],
                    'consent_required' => 'bool',
                    'privacy_text' => ['type' => 'string', 'max' => 20000, 'opt' => true, 'def' => ''],
                    'gdpr' => ['type' => 'object', 'props' => ['org' => 'string?', 'email' => 'string?', 'term' => 'string?', 'policy' => 'string?', 'ico' => 'string?', 'addr' => 'string?', 'phone' => 'string?', 'reg' => 'string?']],
                    'disc_days' => ['type' => 'array', 'of' => ['type' => 'object', 'props' => ['code' => ['type' => 'string', 'max' => 3], 'day' => ['type' => 'int', 'min' => 1, 'max' => 7]]], 'max' => 7, 'opt' => true],
                    'fees' => ['type' => 'object', 'props' => [
                        'table' => 'any', 'tiers' => ['type' => 'array', 'of' => 'string', 'max' => 6], 'subs' => ['type' => 'array', 'of' => 'string', 'max' => 10],
                        'per' => ['type' => 'array', 'of' => 'string', 'max' => 10], 'member' => ['type' => 'int', 'min' => 0, 'max' => 100000], 'onsite' => ['type' => 'int', 'min' => 0, 'max' => 100000],
                        'default_pay' => ['type' => 'enum', 'values' => ['cash', 'online']], 'account' => ['type' => 'string', 'max' => 50], 'iban_intl' => ['type' => 'string', 'max' => 40],
                        'swift' => ['type' => 'string', 'max' => 11], 'recipient' => ['type' => 'string', 'max' => 140], 'msg' => ['type' => 'string', 'max' => 60],
                        'vs_prefix' => ['type' => 'string', 'max' => 5], 'due' => ['type' => 'string', 'max' => 10],
                        'eur' => ['type' => 'object', 'opt' => true, 'props' => ['on' => 'bool', 'table' => 'any', 'member' => ['type' => 'int', 'min' => 0, 'max' => 100000],
                            'onsite' => ['type' => 'int', 'min' => 0, 'max' => 100000], 'account' => ['type' => 'string', 'max' => 40], 'swift' => ['type' => 'string', 'max' => 11]]],
                    ]],
                ],
                'ret' => 'Record<string, unknown>',
                'run' => function (array $a) {
                    $r = Db::one('SELECT settings FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
                    $s = json_decode((string)$r['settings'], true) ?: [];
                    $codes = array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$a['race_id']]), 'code');
                    if ($a['reg_until'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', $a['reg_until'])) throw new ApiError('VALIDATION', I18n::t('fee.tier_bad'), ['reg_until' => I18n::t('fee.tier_bad')]);
                    $s['reg_online'] = $a['reg_online'];
                    $s['reg_until'] = $a['reg_until'];
                    $s['consent_required'] = $a['consent_required'];
                    $s['privacy_text'] = $a['privacy_text'];
                    $s['gdpr'] = array_map(fn($v) => trim((string)$v), $a['gdpr']) + (array)($s['gdpr'] ?? []);
                    // 2.9.56 (jako 0.18.14): s nevyplněnými místy [***…***] v zásadách nejde přihlašovat online
                    if (PrivacyPolicy::placeholders($s['privacy_text'])) $s['privacy_text'] = PrivacyPolicy::fill($s['privacy_text'], (string)Db::val('SELECT name FROM races WHERE id = ?', [$a['race_id']]), $s['gdpr']);
                    if ($a['reg_online'] && ($ph = PrivacyPolicy::placeholders($s['privacy_text']))) {
                        $m = I18n::t('privacy.placeholders', ['p' => implode(', ', array_slice($ph, 0, 3)) . (count($ph) > 3 ? '…' : '')]);
                        throw new ApiError('VALIDATION', $m, ['privacy_text' => $m]);
                    }
                    if (isset($a['disc_days'])) {   // 2.9.53: dny disciplín se nastavují ve formuláři závodu; zde jen pro starší klienty
                        $days = [];
                        foreach ($a['disc_days'] as $d) if (in_array($d['code'], $codes, true)) $days[$d['code']] = $d['day'];
                        $s['disc_days'] = $days;
                    }
                    $s['fees'] = Fees::validate((array)($s['fees'] ?? []), $a['fees'] + ['table' => []], $codes);
                    if (!is_array($a['fees']['table'] ?? null)) $s['fees']['table'] = [];
                    Db::update('races', ['settings' => json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => time()], 'id = ?', [$a['race_id']]);
                    Audit::log('race.reg', $a['race_id'], ['reg_online' => $a['reg_online'], 'reg_until' => $a['reg_until'], 'fees' => $s['fees']['table']], $a['race_id']);
                    return $s;
                },
            ],
            'regInfo' => [
                'auth' => 'public',
                'args' => ['slug' => ['type' => 'string', 'max' => 80]],
                'ret' => '{ race: { name: string; name_en: string | null; date_from: string; date_to: string | null; place: string | null; description: string; public_url: string; slug: string }; open: boolean; why: "" | "off" | "closed" | "status" | "offline"; until: string; consent_required: boolean; privacy_text: string; gdpr: Record<string, string>; events: { code: string; name: string; name_en: string | null; day: number }[]; categories: { code: string; gender: "M" | "F"; name: string; name_en: string | null; para: boolean }[]; kids_max_age: number; year: number; para_race: boolean; online_pay: boolean; eur: boolean; online_pay_eur: boolean; default_pay: "cash" | "online"; org: string; nat: string }',
                'run' => function (array $a) {
                    [$race, $s] = self::race($a['slug']);
                    $f = Fees::settings($s);
                    return [
                        'race' => ['name' => $race['name'], 'name_en' => $race['name_en'], 'date_from' => $race['date_from'], 'date_to' => $race['date_to'], 'place' => $race['place'],
                            'description' => (string)($s['description'] ?? ''), 'public_url' => (string)($s['public_url'] ?? ''), 'slug' => $race['slug']],
                        ...self::state($race, $s),
                        'until' => (string)($s['reg_until'] ?? ''), 'consent_required' => (bool)($s['consent_required'] ?? false),
                        'privacy_text' => (string)($s['privacy_text'] ?? ''), 'gdpr' => array_map('strval', (array)($s['gdpr'] ?? [])),
                        'events' => array_map(fn($e) => $e + ['day' => (int)($s['disc_days'][$e['code']] ?? 1)],
                            Db::all("SELECT code, name, name_en FROM race_events WHERE race_id = ? AND kind <> 'relay' ORDER BY sort", [$race['id']])),
                        'categories' => array_map(fn($c) => ['para' => (bool)$c['para']] + $c,
                            Db::all("SELECT code, gender, name, name_en, para FROM categories WHERE race_id = ? AND prone = 0 AND gender IN ('M','F') ORDER BY sort", [$race['id']])),
                        'kids_max_age' => self::KIDS_MAX_AGE, 'year' => Races::year($race), 'para_race' => self::paraRace($s),
                        'online_pay' => Fees::iban($f['account']) !== '', 'eur' => Fees::eurOn($f), 'online_pay_eur' => Fees::eurOn($f) && Fees::canPay($f, 'EUR'), 'default_pay' => $f['default_pay'], 'org' => (string)(Config::get('org', [])['name'] ?? ''), 'nat' => \Sup\Fed\People::nat(),
                    ];
                },
            ],
            'regQuote' => [
                'auth' => 'public', 'rate' => [300, 600],
                'args' => ['slug' => ['type' => 'string', 'max' => 80], 'category' => ['type' => 'string', 'max' => 20], 'birth_year' => ['type' => 'int', 'min' => 1900, 'max' => 2100, 'opt' => true, 'null' => true],
                    'events' => ['type' => 'array', 'of' => ['type' => 'string', 'max' => 3], 'max' => 7], 'member_no' => ['type' => 'string', 'max' => 30, 'opt' => true, 'def' => ''],
                    'pay_method' => ['type' => 'enum', 'values' => ['', 'online', 'cash'], 'opt' => true, 'def' => ''],
                    'currency' => ['type' => 'enum', 'values' => ['CZK', 'EUR'], 'opt' => true, 'def' => 'CZK']],
                'ret' => self::FEE,
                'run' => function (array $a) {
                    [$race, $s] = self::race($a['slug']);
                    $cfg = Fees::cfg($race, $s, array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$race['id']]), 'code'));
                    $f = Fees::of(['code' => $a['category'], 'birth_year' => $a['birth_year'] ?? null, 'events' => $a['events'], 'member_no' => $a['member_no'], 'discount' => '',
                        'pay_method' => $a['pay_method'], 'currency' => Fees::curOf($a['currency'], $cfg), 'source' => 'web', 'created_at' => time()], $cfg);
                    return ['amount' => $f['amount'], 'cur' => $f['cur'], 'text' => Fees::explain($f), 'missing' => $f['missing']];
                },
            ],
            'regSubmit' => [
                'auth' => 'public', 'write' => true, 'rate' => [10, 3600],
                'args' => ['slug' => ['type' => 'string', 'max' => 80], 'entry' => ['type' => 'object', 'props' => self::PUB_ENTRY], 'website' => ['type' => 'string', 'max' => 200, 'opt' => true, 'def' => '']],
                'ret' => self::DONE,
                'run' => fn(array $a) => self::submit($a),
            ],
        ];
    }

    /** @return array{0: array, 1: array} závod (v aplikaci) a jeho nastavení */
    private static function race(string $slug): array
    {
        $race = Db::one('SELECT * FROM races WHERE slug = ? AND external = 0', [$slug]) ?? throw new ApiError('NOT_FOUND');
        return [$race, json_decode((string)$race['settings'], true) ?: []];
    }

    private static function paraRace(array $s): bool { return \Sup\Domain\Para::race($s); }

    /** Je online přihláška otevřená? why: off = vypnutá, status = závod není ve fázi přihlášek, closed = po uzávěrce, offline = měří se na notebooku. */
    public static function state(array $race, array $s): array
    {
        if (empty($s['reg_online'])) return ['open' => false, 'why' => 'off'];
        if ($race['status'] !== 'reg') return ['open' => false, 'why' => 'status'];
        if (!empty($race['lock_device'])) return ['open' => false, 'why' => 'offline'];
        $u = (string)($s['reg_until'] ?? '');
        if ($u !== '') {
            $end = strtotime(strlen($u) === 10 ? "$u 23:59:59" : str_replace('T', ' ', $u) . ':59');
            if ($end !== false && time() > $end) return ['open' => false, 'why' => 'closed'];
        }
        return ['open' => true, 'why' => ''];
    }

    /**
     * Uložení veřejné přihlášky. $own = id osoby přihlášeného účtu závodníka (2.9.1): osoba se nehledá podle jména,
     * kontakty a klub (nečlen) se rovnou přepíšou, offer lístek se nevrací.
     */
    public static function submit(array $a, ?string $own = null): array
    {
        [$race, $s] = self::race($a['slug']);
        $st = self::state($race, $s);
        if (!$st['open']) throw new ApiError('VALIDATION', I18n::t('reg.closed_' . $st['why']));
        $in = $a['entry'];
        $bad = fn(string $f, string $k, array $p = []) => new ApiError('VALIDATION', I18n::t($k, $p), [$f => I18n::t($k, $p)]);
        // past na roboty: skryté pole, které člověk nevyplní – tváří se jako úspěch, nic neuloží
        if (trim($a['website'] ?? '') !== '') return ['updated' => false, 'name' => '', 'seq' => 0, 'category' => '', 'events' => [], 'fee' => ['amount' => null, 'cur' => 'CZK', 'text' => '', 'missing' => true], 'pay_method' => 'cash', 'pay' => null, 'offer' => ''];
        if (!$in['consent_gdpr']) throw $bad('consent_gdpr', 'reg.need_gdpr');
        if (!empty($s['consent_required']) && !$in['consent_publish']) throw $bad('consent_publish', 'reg.need_publish');
        $cat = Races::category($race['id'], $in['category'], $in['gender']) ?? throw $bad('category', 'entry.category');
        $year = Races::year($race);
        $age = $year - $in['birth_year'];
        if ($age < 3 || $age > 100) throw $bad('birth_year', 'reg.birth_year');
        if ($cat['code'] === 'Děti' && $age > self::KIDS_MAX_AGE) throw $bad('category', 'reg.kids_age', ['n' => self::KIDS_MAX_AGE]);
        if ($cat['para'] && self::paraRace($s) && $in['para_class'] === '') throw $bad('para_class', 'reg.para_class');
        $events = Db::all("SELECT id, code FROM race_events WHERE race_id = ? AND kind <> 'relay' ORDER BY sort", [$race['id']]);
        $evIds = []; $codes = [];
        foreach ($events as $e) if (in_array($e['code'], $in['events'], true)) { $evIds[] = $e['id']; $codes[] = $e['code']; }
        if (!$evIds) throw $bad('events', 'entry.events');
        $f = Fees::settings($s);
        $cur = Fees::curOf($in['currency'], $f);   // 2.9.53: měna startovného (€ jen při zapnuté druhé měně)
        $online = Fees::canPay($f, $cur);
        $pay = $in['pay_method'] === 'online' && $online ? 'online' : ($in['pay_method'] === 'cash' ? 'cash' : ($online ? $f['default_pay'] : 'cash'));

        $now = time();
        $pid = $own ?? Persons::match($in['first_name'], $in['last_name'], $in['birth_year']);
        // 2.9.96: kontrola proti databázi závodníků (jméno, ročník, členské číslo) – ne u přihlášky z vlastního účtu
        $chk = $own ? [] : \Sup\Domain\EntryCheck::issues($pid, $in);
        $noteAdd = [];
        if ($own) {
            // vlastní účet: telefon, stát, třída para a klub (jen nečlen – klub člena vede registr) se přepíšou
            $p = Db::one('SELECT * FROM persons WHERE id = ?', [$own]) ?? throw new ApiError('NOT_FOUND');
            $set = ['updated_at' => $now];
            if ($in['phone'] !== '') $set['phone'] = $in['phone'];
            if ($in['nation'] !== '') $set['nation'] = strtoupper($in['nation']);
            if ($in['para_class'] !== '') $set['para_class'] = $in['para_class'];
            if (!(int)$p['member'] && $in['club'] !== '') $set['club_id'] = Clubs::isNone($in['club']) ? null : Clubs::ensure($in['club'], strtoupper($in['nation']) ?: \Sup\Fed\People::nat());
            if ($p['birth_year'] === null) $set['birth_year'] = $in['birth_year'];
            Db::update('persons', $set, 'id = ?', [$own]);
        } elseif ($pid) {
            // existující osoba: jen doplnit prázdné údaje; rozdíly do poznámky přihlášky (veřejný formulář nesmí měnit cizí údaje)
            $p = Db::one('SELECT p.*, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id WHERE p.id = ?', [$pid]);
            $fill = [];
            foreach (['email' => mb_strtolower($in['email']), 'phone' => $in['phone'], 'member_no' => $in['member_no'], 'nation' => strtoupper($in['nation']), 'para_class' => $in['para_class']] as $k => $v) {
                if ($v === '' || $v === null) continue;
                if (($p[$k] ?? '') === '' || $p[$k] === null) $fill[$k] = $v;
                elseif (Clubs::norm((string)$p[$k]) !== Clubs::norm((string)$v)) $noteAdd[] = I18n::t('reg.diff_' . $k) . ': ' . $v;
            }
            if ($in['club'] !== '' && !Clubs::isNone($in['club'])) {
                if (!$p['club_id']) $fill['club_id'] = Clubs::ensure($in['club'], strtoupper($in['nation']) ?: \Sup\Fed\People::nat());
                elseif (Clubs::find($in['club']) !== $p['club_id']) $noteAdd[] = I18n::t('reg.diff_club') . ': ' . $in['club'];
            }
            if ($fill) Db::update('persons', $fill + ['updated_at' => $now], 'id = ?', [$pid]);
        } else {
            $pid = Persons::save(null, ['first_name' => $in['first_name'], 'last_name' => $in['last_name'], 'gender' => $in['gender'], 'birth_year' => $in['birth_year'],
                'nation' => $in['nation'], 'club' => $in['club'], 'member_no' => $in['member_no'], 'email' => $in['email'], 'phone' => $in['phone'], 'para_class' => $in['para_class']], 'web', $race['id']);
        }
        Db::update('persons', ['consent_gdpr' => 1, 'consent_publish' => (int)$in['consent_publish'], 'consent_photo' => (int)$in['consent_photo']], 'id = ?', [$pid]);

        $note = trim(implode("\n", array_filter([$in['note'], $noteAdd ? I18n::t('reg.diff_head') . ' ' . implode('; ', $noteAdd) : ''])));
        $old = Db::one('SELECT * FROM entries WHERE race_id = ? AND person_id = ?', [$race['id'], $pid]);
        $before = $old ? array_column(Db::all('SELECT r.code FROM entry_events x JOIN race_events r ON r.id = x.event_id WHERE x.entry_id = ? ORDER BY r.sort', [$old['id']]), 'code') : [];
        $row = ['category_id' => $cat['id'], 'group_id' => $cat['group_id'], 'status' => 'ok', 'pay_method' => $pay, 'currency' => $cur,
            'consent_publish' => (int)$in['consent_publish'], 'consent_photo' => (int)$in['consent_photo'], 'updated_at' => $now];
        if ($old) {
            $row['note'] = trim(implode("\n", array_filter([$old['note'], $note, I18n::t('reg.updated_web')])));
            if ($old['category_id'] !== $cat['id']) $row['bib'] = $old['group_id'] === $cat['group_id'] ? $old['bib'] : null;
            Db::update('entries', $row, 'id = ?', [$old['id']]);
            $id = $old['id']; $seq = (int)$old['seq'];
        } else {
            $id = Ulid::new();
            $seq = (int)Db::val('SELECT COALESCE(MAX(seq), 0) + 1 FROM entries WHERE race_id = ?', [$race['id']]);
            Db::insert('entries', $row + ['id' => $id, 'race_id' => $race['id'], 'person_id' => $pid, 'seq' => $seq, 'source' => 'web', 'fee' => 0, 'paid' => 0,
                'note' => $note ?: null, 'created_at' => $now]);
        }
        Db::exec('DELETE FROM entry_events WHERE entry_id = ?', [$id]);
        foreach ($evIds as $ev) Db::insert('entry_events', ['entry_id' => $id, 'event_id' => $ev]);
        if ($chk) \Sup\Domain\EntryCheck::apply($id, $chk);
        elseif (($old['status'] ?? '') === 'check') Db::update('entries', ['status' => 'check'], 'id = ?', [$id]);   // kontrolu pořadatele web nezruší
        \Sup\Domain\Bibs::fillPerm($race['id'], $id);   // 2.9.87: majitel stálého čísla ho dostane hned
        $policy = 'race:' . $race['slug'] . ':' . substr(hash('sha256', (string)($s['privacy_text'] ?? '')), 0, 12);
        foreach (['gdpr' => true, 'public' => $in['consent_publish'], 'photo' => $in['consent_photo']] as $kind => $v)
            Db::insert('consents', ['id' => Ulid::new(), 'person_id' => $pid, 'kind' => $kind, 'value' => (int)$v, 'source' => 'web', 'race_id' => $race['id'], 'entry_id' => $id,
                'actor' => 'web', 'policy' => $policy, 'created_at' => $now]);
        Db::exec('UPDATE races SET rev = rev + 1 WHERE id = ?', [$race['id']]);
        try { \Sup\Fed\Seeding::refresh($race); } catch (\Throwable $e) { error_log('[sup2] seeding: ' . $e->getMessage()); }
        // 2.9.6: upozornění závodníkovi (účet) a pořadatelům (změna v registraci z veřejného webu)
        $what = !$old ? 'new' : ($old['status'] === 'cancelled' ? 'back' : 'change');
        \Sup\Domain\Notify::entry($race, $id, $what === 'change' ? 'change' : $what);
        \Sup\Domain\Notify::regChange($race, $id, $what, $own ? 'account' : 'web', $before);
        Audit::log($old ? 'entry.web_update' : 'entry.web', $id, ($own ? ['account' => true] : []) + ['who' => '#' . $seq . ' ' . $in['first_name'] . ' ' . $in['last_name'], 'events' => $codes], $race['id']);

        $cfg = Fees::cfg($race, $s, array_column($events, 'code'));
        $p = Db::one('SELECT member_no FROM persons WHERE id = ?', [$pid]);
        $e = Db::one('SELECT * FROM entries WHERE id = ?', [$id]);
        $fee = Fees::of(['code' => $cat['code'], 'birth_year' => $in['birth_year'], 'events' => $codes, 'member_no' => $p['member_no'], 'discount' => $e['discount'],
            'pay_method' => $pay, 'currency' => $e['currency'], 'source' => 'web', 'created_at' => (int)$e['created_at']], $cfg);
        $vs = Fees::vs($cfg, $e['vs'], $seq);
        $payInfo = $pay === 'online' && $fee['amount'] && !$e['paid'] ? Fees::payInfo($cfg, (float)$fee['amount'], $vs, $in['last_name'] . ' ' . $in['first_name'], $fee['cur']) : null;
        return [
            'updated' => (bool)$old, 'name' => $in['first_name'] . ' ' . $in['last_name'], 'seq' => $seq,
            'category' => I18n::lang() === 'en' && $cat['name_en'] ? $cat['name_en'] : $cat['name'], 'events' => $codes,
            'fee' => ['amount' => $fee['amount'], 'cur' => $fee['cur'], 'text' => Fees::explain($fee), 'missing' => $fee['missing']],
            'pay_method' => $pay, 'pay' => $payInfo,
            'offer' => !$own && \Sup\Core\Mailer::ready() ? \Sup\Domain\Racers::offerTicket($id) : '',
        ];
    }

    /** Kódy podkategorií pro nastavení ceníku. */
    public static function feeGroups(): array { return [...Fees::GROUPS, ...Fees::SUBS]; }
}
