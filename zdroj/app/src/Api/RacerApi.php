<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Mailer;
use Sup\Core\Throttle;
use Sup\Core\Ulid;
use Sup\Domain\Clubs;
use Sup\Domain\Fees;
use Sup\Domain\Persons;
use Sup\Domain\Photos;
use Sup\Domain\Racers;
use Sup\Fed\Profiles;

/**
 * Účet závodníka na veřejném webu (2.9.1, jako 0.21): přihlášení heslem nebo odkazem, založení účtu, vlastní údaje, souhlasy,
 * fotka, přihlášky na závody (přihlásit, změnit disciplíny, odhlásit do uzávěrky), export údajů a zrušení účtu.
 * Jméno, ročník a pohlaví mění správce na žádost (person_changes) – jsou podkladem výsledků, seriálů a rankingu.
 * Správce: přehled účtů, neověřené účty, žádosti o propojení a opravu údajů.
 */
final class RacerApi
{
    private const PERSON = '{ first_name: string; last_name: string; gender: "M" | "F" | "X"; birth_year: number | null; nation: string; club: string; member: boolean; member_no: string; phone: string; para_class: string; consent_publish: boolean; consent_photo: boolean; consent_gdpr: boolean; photo: string }';
    private const ENTRY = '{ id: string; race: string; race_en: string | null; slug: string; date_from: string; date_to: string | null; place: string | null; upcoming: boolean; status: "ok" | "check" | "cancelled"; category: string; events: string[]; race_events: { code: string; name: string; name_en: string | null }[]; bib: number | null; fee: ' . RegApi::FEE . '; paid: boolean; pay: ' . RegApi::PAY . ' | null; can_edit: boolean; until: string; videos: { disc: string; url: string }[] }';
    private const HOME = '{ account: { email: string; pending_email: string; created_at: number; sessions: number }; person: ' . self::PERSON . ' | null; claim: boolean; profile: string; '
        . 'entries: ' . self::ENTRY . '[]; open: { race: string; race_en: string | null; slug: string; date_from: string; date_to: string | null; place: string | null; until: string }[]; '
        . 'changes: { field: string; old: string; new: string; status: string; at: number }[]; consents: { kind: string; value: boolean; source: string; at: number }[] }';
    private const ACC = '{ id: string; email: string; verified: boolean; active: boolean; person_id: string | null; person: string; birth_year: number | null; club: string; last_login: number | null; created_at: number; pending: string; kind: "signup" | "offer" | "" }';
    private const CHANGE = '{ id: string; person_id: string; person: string; birth_year: number | null; club: string; field: string; old: string; new: string; account: string; note: string; created_at: number }';
    private const PW = ['type' => 'string', 'min' => 1, 'max' => 200];

    public static function fns(): array
    {
        $tok = ['token' => ['type' => 'string', 'max' => 64]];
        $mail = ['email' => ['type' => 'string', 'min' => 1, 'max' => 190]];
        return [
            // ---------- veřejné ----------
            'racerMe' => [
                'auth' => 'public',
                'args' => ['slug' => ['type' => 'string', 'max' => 80, 'opt' => true, 'def' => '']],
                'ret' => '{ logged: boolean; mail: boolean; csrf: string; email: string; name: string; person: ' . self::PERSON . ' | null; entry: { id: string; status: string; category: string; events: string[]; pay_method: string; currency: string; consent_publish: boolean; consent_photo: boolean } | null }',
                'run' => fn(array $a) => self::me($a['slug']),
            ],
            'racerLogin' => [
                'auth' => 'public', 'write' => true, 'rate' => [30, 900],
                'args' => $mail + ['password' => self::PW],
                'ret' => '{ csrf: string; email: string }',
                'run' => fn(array $a) => Racers::login($a['email'], $a['password']),
            ],
            'racerLinkRequest' => [
                'auth' => 'public', 'write' => true, 'rate' => [20, 3600],
                'args' => $mail + ['purpose' => ['type' => 'enum', 'values' => ['login', 'reset', 'verify']]],
                'ret' => '{ sent: boolean }',
                'run' => function (array $a) { Racers::requestMail($a['email'], $a['purpose']); return ['sent' => true]; },
            ],
            'racerLinkUse' => [
                'auth' => 'public', 'write' => true, 'rate' => [30, 900],
                'args' => $tok, 'ret' => '{ csrf: string; email: string }',
                'run' => fn(array $a) => Racers::useLoginLink($a['token']),
            ],
            'racerTokenCheck' => [
                'auth' => 'public', 'rate' => [60, 900],
                'args' => $tok, 'ret' => '{ purpose: string; email: string; has_password: boolean }',
                'run' => fn(array $a) => Racers::checkToken($a['token']),
            ],
            'racerSetPassword' => [
                'auth' => 'public', 'write' => true, 'rate' => [30, 900],
                'args' => $tok + ['password' => self::PW, 'password2' => self::PW],
                'ret' => '{ csrf: string; email: string }',
                'run' => fn(array $a) => Racers::setPassword($a['token'], $a['password'], $a['password2']),
            ],
            'racerSignup' => [
                'auth' => 'public', 'write' => true, 'rate' => [10, 3600],
                'args' => ['first_name' => ['type' => 'string', 'min' => 1, 'max' => 80], 'last_name' => ['type' => 'string', 'min' => 1, 'max' => 80],
                    'birth_year' => ['type' => 'int', 'min' => 1900, 'max' => 2100], 'gender' => ['type' => 'enum', 'values' => ['M', 'F']],
                    'email' => ['type' => 'string', 'min' => 1, 'max' => 190], 'password' => self::PW, 'password2' => self::PW,
                    'consent_gdpr' => 'bool', 'website' => ['type' => 'string', 'max' => 200, 'opt' => true, 'def' => '']],
                'ret' => '{ sent: boolean; email: string }',
                'run' => function (array $a) {
                    if (trim($a['website']) !== '') return ['sent' => true, 'email' => ''];   // past na roboty
                    return ['sent' => true, 'email' => Racers::signup($a)];
                },
            ],
            'racerVerify' => [
                'auth' => 'public', 'write' => true, 'rate' => [30, 900],
                'args' => $tok, 'ret' => '{ csrf: string; email: string; claim: boolean }',
                'run' => fn(array $a) => Racers::verify($a['token']),
            ],
            'racerEmailConfirm' => [
                'auth' => 'public', 'write' => true, 'rate' => [30, 900],
                'args' => $tok, 'ret' => '{ email: string; logged: boolean }',
                'run' => fn(array $a) => Racers::confirmEmail($a['token']),
            ],
            'racerOffer' => [
                'auth' => 'public', 'write' => true, 'rate' => [10, 3600],
                'args' => ['ticket' => ['type' => 'string', 'max' => 100]],
                'ret' => '{ sent: boolean; email: string }',
                'run' => fn(array $a) => ['sent' => true, 'email' => Racers::offer($a['ticket'])],
            ],
            'racerLogout' => [
                'auth' => 'public', 'write' => true,
                'ret' => '{ logged: boolean }',
                'run' => function () { Racers::logout(); return ['logged' => false]; },
            ],

            // ---------- přihlášený závodník ----------
            'racerHome' => ['auth' => 'racer', 'ret' => self::HOME, 'run' => fn() => self::home()],
            'racerSave' => [
                'auth' => 'racer', 'write' => true,
                'args' => ['phone' => ['type' => 'string', 'max' => 30], 'nation' => ['type' => 'string', 'max' => 3], 'club' => ['type' => 'string', 'max' => 120, 'opt' => true],
                    'email' => ['type' => 'string', 'max' => 190]],
                'ret' => self::HOME . ' & { email_sent: boolean }',
                'run' => function (array $a) {
                    $r = Racers::require();
                    $p = self::needPerson($r);
                    $set = [];
                    $nat = strtoupper(trim($a['nation']));
                    if ($nat !== '' && !preg_match('/^[A-Z]{3}$/', $nat)) throw new ApiError('VALIDATION', I18n::t('racer.nation'), ['nation' => I18n::t('racer.nation')]);
                    if ($nat !== '' && $nat !== $p['nation']) $set['nation'] = $nat;
                    $ph = trim($a['phone']);
                    if ($ph !== (string)$p['phone']) $set['phone'] = $ph === '' ? null : $ph;
                    if (!(int)$p['member'] && isset($a['club'])) {
                        $club = Clubs::isNone(trim($a['club'])) ? null : Clubs::ensure(trim($a['club']), $nat ?: \Sup\Fed\People::nat());
                        if ($club !== $p['club_id']) $set['club_id'] = $club;
                    }
                    $sent = false;
                    if (trim($a['email']) !== '' && mb_strtolower(trim($a['email'])) !== mb_strtolower($r['account']['email'])) { Racers::requestEmailChange($r['account'], $a['email']); $sent = true; }
                    if ($set) {
                        Db::update('persons', $set + ['updated_at' => time()], 'id = ?', [$p['id']]);
                        self::bump($p['id']);
                        Audit::log('racer.save', $p['id'], ['fields' => array_keys($set)]);
                    }
                    return self::home() + ['email_sent' => $sent];
                },
            ],
            'racerConsent' => [
                'auth' => 'racer', 'write' => true,
                'args' => ['kind' => ['type' => 'enum', 'values' => ['publish', 'photo']], 'value' => 'bool'],
                'ret' => self::HOME,
                'run' => function (array $a) {
                    $p = self::needPerson(Racers::require());
                    $col = 'consent_' . $a['kind'];
                    // souhlas platí pro osobu i všechny její přihlášky (i minulé) – odvolání platí hned
                    Db::exec("UPDATE persons SET $col = ?, updated_at = ? WHERE id = ?", [(int)$a['value'], time(), $p['id']]);
                    Db::exec("UPDATE entries SET $col = ?, updated_at = ? WHERE person_id = ?", [(int)$a['value'], time(), $p['id']]);
                    if ((int)$p[$col] !== (int)$a['value']) {
                        Persons::consent($p['id'], $a['kind'] === 'publish' ? 'public' : 'photo', $a['value'], 'account');
                        Audit::log('racer.consent', $p['id'], ['kind' => $a['kind'], 'value' => $a['value']]);
                    }
                    self::bump($p['id']);
                    return self::home();
                },
            ],
            'racerPhoto' => [
                'auth' => 'racer', 'write' => true,
                'args' => ['photo' => ['type' => 'string', 'max' => 11_000_000]],
                'ret' => self::HOME,
                'run' => function (array $a) {
                    $r = Racers::require();
                    $p = self::needPerson($r);
                    Throttle::hit('rphoto|' . $r['account']['id'], 20, 3600);
                    $id = $a['photo'] === '' ? null : Photos::store($a['photo']);
                    Photos::delete($p['photo']);
                    Db::exec('UPDATE persons SET photo = ?, updated_at = ? WHERE id = ?', [$id, time(), $p['id']]);
                    Audit::log('racer.photo', $p['id'], ['photo' => $id ? 'nahrána' : 'odebrána']);
                    return self::home();
                },
            ],
            'racerChange' => [
                'auth' => 'racer', 'write' => true,
                'args' => ['field' => ['type' => 'enum', 'values' => ['first_name', 'last_name', 'birth_year', 'gender']], 'value' => ['type' => 'string', 'max' => 80],
                    'note' => ['type' => 'string', 'max' => 500, 'opt' => true, 'def' => '']],
                'ret' => self::HOME,
                'run' => function (array $a) {
                    $r = Racers::require();
                    $p = self::needPerson($r);
                    $v = trim(preg_replace('/\s+/u', ' ', $a['value']));
                    $bad = fn(string $k) => new ApiError('VALIDATION', I18n::t($k), ['value' => I18n::t($k)]);
                    if ($a['field'] === 'birth_year' && (!preg_match('/^\d{4}$/', $v) || (int)$v < 1900 || (int)$v > (int)date('Y'))) throw $bad('reg.birth_year');
                    if ($a['field'] === 'gender' && !in_array($v, ['M', 'F'], true)) throw $bad('racer.gender');
                    if ($v === '') throw $bad('err.VALIDATION');
                    if ($v === (string)$p[$a['field']]) throw $bad('racer.same');
                    Db::exec("UPDATE person_changes SET status = 'dropped', resolved_at = ? WHERE person_id = ? AND field = ? AND status = 'open'", [time(), $p['id'], $a['field']]);
                    Db::insert('person_changes', ['id' => Ulid::new(), 'person_id' => $p['id'], 'account_id' => $r['account']['id'], 'field' => $a['field'],
                        'old_value' => (string)$p[$a['field']], 'new_value' => $v, 'status' => 'open', 'note' => trim($a['note']), 'created_at' => time()]);
                    Audit::log('racer.change_request', $p['id'], ['field' => $a['field'], 'value' => [(string)$p[$a['field']], $v]]);
                    $who = trim($p['first_name'] . ' ' . $p['last_name']);
                    $lab = ['first_name' => ['jméno', 'first name'], 'last_name' => ['příjmení', 'last name'], 'birth_year' => ['ročník', 'year of birth'], 'gender' => ['pohlaví', 'gender']][$a['field']] ?? [$a['field'], $a['field']];
                    \Sup\Domain\Notify::admins('admin_req', ['Žádost o opravu údajů: ' . $who, $lab[0] . ': ' . $p[$a['field']] . ' → ' . $v],
                        ['Correction request: ' . $who, $lab[1] . ': ' . $p[$a['field']] . ' → ' . $v], \Sup\Domain\Notify::adminUrl('accounts'));   // 2.9.7
                    return self::home();
                },
            ],
            'racerPassword' => [
                'auth' => 'racer', 'write' => true,
                'args' => ['old' => self::PW, 'password' => self::PW, 'password2' => self::PW],
                'ret' => '{ closed: number }',
                'run' => function (array $a) {
                    $r = Racers::require();
                    if (!password_verify($a['old'], (string)$r['account']['pw_hash'])) throw new ApiError('VALIDATION', I18n::t('racer.pw_old'), ['old' => I18n::t('racer.pw_old')]);
                    if ($a['password'] !== $a['password2']) throw new ApiError('VALIDATION', I18n::t('racer.pw_mismatch'), ['password2' => I18n::t('racer.pw_mismatch')]);
                    SystemApi::checkPassword($a['password'], 'password');
                    Db::exec('UPDATE racer_accounts SET pw_hash = ?, updated_at = ? WHERE id = ?', [Auth::hashPassword($a['password']), time(), $r['account']['id']]);
                    $n = Racers::logoutOthers($r['account']['id'], $r['session']['id']);
                    Audit::log('racer.password', $r['account']['id'], ['sessions' => $n]);
                    return ['closed' => $n];
                },
            ],
            'racerLogoutAll' => [
                'auth' => 'racer', 'write' => true, 'ret' => '{ closed: number }',
                'run' => function () {
                    $r = Racers::require();
                    $n = Racers::logoutOthers($r['account']['id'], $r['session']['id']);
                    Audit::log('racer.logout_all', $r['account']['id'], ['sessions' => $n]);
                    return ['closed' => $n];
                },
            ],
            'racerExport' => [
                'auth' => 'racer', 'ret' => 'Record<string, unknown>',
                'run' => function () {
                    $r = Racers::require();
                    $acc = $r['account'];
                    $out = ['exported_at' => date('c'), 'account' => ['email' => $acc['email'], 'created_at' => date('c', (int)$acc['created_at']),
                        'verified_at' => $acc['verified_at'] ? date('c', (int)$acc['verified_at']) : null, 'last_login' => $acc['last_login'] ? date('c', (int)$acc['last_login']) : null]];
                    if ($acc['person_id']) {
                        $pid = $acc['person_id'];
                        $out['person'] = Db::one('SELECT p.first_name, p.last_name, p.birth_year, p.gender, p.nation, c.name AS club, p.member, p.member_no, p.email, p.phone, p.para_class,
                            p.consent_gdpr, p.consent_publish, p.consent_photo, p.created_at FROM persons p LEFT JOIN clubs c ON c.id = p.club_id WHERE p.id = ?', [$pid]);
                        $out['entries'] = Db::all('SELECT r.name AS race, r.date_from, c.name AS category, e.bib, e.status, e.fee, e.paid, e.pay_method, e.note, e.consent_publish, e.consent_photo, e.created_at
                            FROM entries e JOIN races r ON r.id = e.race_id LEFT JOIN categories c ON c.id = e.category_id WHERE e.person_id = ? ORDER BY r.date_from', [$pid]);
                        $out['consents'] = Db::all('SELECT kind, value, source, created_at FROM consents WHERE person_id = ? ORDER BY created_at', [$pid]);
                        $out['changes'] = Db::all('SELECT field, old_value, new_value, status, created_at FROM person_changes WHERE person_id = ? ORDER BY created_at', [$pid]);
                    }
                    Audit::log('racer.export', $acc['id']);
                    return $out;
                },
            ],
            'racerDelete' => [
                'auth' => 'racer', 'write' => true,
                'args' => ['password' => self::PW],
                'ret' => '{ deleted: boolean }',
                'run' => function (array $a) {
                    $r = Racers::require();
                    if (!password_verify($a['password'], (string)$r['account']['pw_hash'])) throw new ApiError('VALIDATION', I18n::t('racer.pw_old'), ['password' => I18n::t('racer.pw_old')]);
                    Racers::logout();
                    Racers::delete($r['account'], 'závodník');
                    return ['deleted' => true];
                },
            ],
            'racerEnter' => [
                'auth' => 'racer', 'write' => true, 'rate' => [20, 3600],
                'args' => ['slug' => ['type' => 'string', 'max' => 80], 'entry' => ['type' => 'object', 'props' => [
                    'gender' => ['type' => 'enum', 'values' => ['', 'M', 'F'], 'opt' => true, 'def' => ''],
                    'birth_year' => ['type' => 'int', 'min' => 0, 'max' => 2100, 'opt' => true, 'def' => 0],
                    'nation' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => ''],
                    'club' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''],
                    'phone' => ['type' => 'string', 'max' => 30, 'opt' => true, 'def' => ''],
                ] + array_intersect_key(RegApi::ENTRY_ARGS, array_flip(['category', 'events', 'para_class', 'note', 'pay_method', 'currency', 'consent_gdpr', 'consent_publish', 'consent_photo']))]],
                'ret' => RegApi::DONE,
                'run' => function (array $a) {
                    $r = Racers::require();
                    $p = self::needPerson($r);
                    $f = $a['entry'];
                    $in = ['first_name' => $p['first_name'], 'last_name' => $p['last_name'],
                        'gender' => in_array($p['gender'], ['M', 'F'], true) ? $p['gender'] : ($f['gender'] ?: 'F'),
                        'birth_year' => $p['birth_year'] !== null ? (int)$p['birth_year'] : (int)$f['birth_year'],
                        'nation' => $f['nation'] !== '' ? $f['nation'] : $p['nation'], 'club' => (int)$p['member'] ? '' : $f['club'],
                        'member_no' => (string)$p['member_no'], 'email' => $r['account']['email'], 'phone' => $f['phone']] + $f;
                    return RegApi::submit(['slug' => $a['slug'], 'entry' => $in], $p['id']);
                },
            ],
            'racerEntryEvents' => [
                'auth' => 'racer', 'write' => true,
                'args' => ['id' => 'ulid', 'events' => ['type' => 'array', 'of' => ['type' => 'string', 'max' => 3], 'max' => 7]],
                'ret' => self::HOME,
                'run' => function (array $a) {
                    [$e, $race] = self::ownEntry(Racers::require(), $a['id']);
                    $ids = [];
                    foreach (Db::all("SELECT id, code FROM race_events WHERE race_id = ? AND kind <> 'relay' ORDER BY sort", [$race['id']]) as $ev)
                        if (in_array($ev['code'], $a['events'], true)) $ids[$ev['id']] = $ev['code'];
                    if (!$ids) throw new ApiError('VALIDATION', I18n::t('racer.events_none'), ['events' => I18n::t('racer.events_none')]);
                    $before = array_column(Db::all('SELECT r.code FROM entry_events x JOIN race_events r ON r.id = x.event_id WHERE x.entry_id = ? ORDER BY r.sort', [$e['id']]), 'code');
                    // štafeta zůstává (sestavuje ji pořadatel), mění se jen individuální disciplíny
                    Db::exec("DELETE FROM entry_events WHERE entry_id = ? AND event_id IN (SELECT id FROM race_events WHERE race_id = ? AND kind <> 'relay')", [$e['id'], $race['id']]);
                    foreach (array_keys($ids) as $ev) Db::insert('entry_events', ['entry_id' => $e['id'], 'event_id' => $ev]);
                    $back = $e['status'] === 'cancelled';
                    Db::exec("UPDATE entries SET status = CASE WHEN status = 'cancelled' THEN 'ok' ELSE status END, updated_at = ? WHERE id = ?", [time(), $e['id']]);
                    Db::exec('UPDATE races SET rev = rev + 1 WHERE id = ?', [$race['id']]);
                    try { \Sup\Fed\Seeding::refresh($race); } catch (\Throwable $x) { error_log('[sup2] seeding: ' . $x->getMessage()); }
                    Audit::log('entry.racer_events', $e['id'], ['events' => [implode(', ', $before), implode(', ', array_values($ids))]] + ($back ? ['restored' => true] : []), $race['id']);
                    \Sup\Domain\Notify::entry($race, $e['id'], $back ? 'back' : 'change');
                    \Sup\Domain\Notify::regChange($race, $e['id'], $back ? 'back' : 'change', 'account', $before);
                    return self::home();
                },
            ],
            'racerEntryOff' => [
                'auth' => 'racer', 'write' => true,
                'args' => ['id' => 'ulid'],
                'ret' => self::HOME,
                'run' => function (array $a) {
                    [$e, $race] = self::ownEntry(Racers::require(), $a['id']);
                    if ($e['status'] !== 'cancelled') {
                        $note = trim(((string)$e['note']) . "\n" . I18n::t('racer.off_note'));
                        Db::exec("UPDATE entries SET status = 'cancelled', note = ?, updated_at = ? WHERE id = ?", [$note, time(), $e['id']]);
                        Db::exec('UPDATE races SET rev = rev + 1 WHERE id = ?', [$race['id']]);
                        Audit::log('entry.off', $e['id'], ['by' => 'závodník'], $race['id']);
                        \Sup\Domain\Notify::entry($race, $e['id'], 'off');
                        \Sup\Domain\Notify::regChange($race, $e['id'], 'off', 'account');
                    }
                    return self::home();
                },
            ],

            // ---------- správce ----------
            'racerAccounts' => [
                'auth' => 'admin',
                'ret' => '{ accounts: ' . self::ACC . '[]; changes: ' . self::CHANGE . '[]; mail: boolean }',
                'run' => fn() => self::adminList(),
            ],
            'racerAdminVerify' => [
                'auth' => 'admin', 'write' => true, 'args' => ['id' => 'ulid'],
                'ret' => '{ claim: boolean }',
                'run' => fn(array $a) => ['claim' => Racers::adminVerify($a['id'])],
            ],
            'racerAdminResend' => [
                'auth' => 'admin', 'write' => true, 'args' => ['id' => 'ulid'], 'ret' => 'null',
                'run' => function (array $a) { Racers::adminResend($a['id']); Audit::log('racer.resend_admin', $a['id']); return null; },
            ],
            'racerAdminLink' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => 'ulid', 'person_id' => ['type' => 'ulid', 'opt' => true, 'null' => true]],
                'ret' => 'null',
                'run' => function (array $a) {
                    $acc = Db::one('SELECT * FROM racer_accounts WHERE id = ?', [$a['id']]) ?? throw new ApiError('NOT_FOUND');
                    $pid = $a['person_id'] ?? null;
                    if ($pid !== null) {
                        Db::one('SELECT id FROM persons WHERE id = ?', [$pid]) ?? throw new ApiError('NOT_FOUND');
                        $other = Db::val('SELECT email FROM racer_accounts WHERE person_id = ? AND id <> ?', [$pid, $acc['id']]);
                        if ($other) throw new ApiError('VALIDATION', I18n::t('racer.person_taken', ['e' => $other]));
                    }
                    Db::exec('UPDATE racer_accounts SET person_id = ?, updated_at = ? WHERE id = ?', [$pid, time(), $acc['id']]);
                    if ($pid) Db::exec("UPDATE persons SET email = ?, updated_at = ? WHERE id = ? AND (email IS NULL OR email = '')", [$acc['email'], time(), $pid]);
                    Db::exec("UPDATE person_changes SET status = ?, resolved_at = ?, resolved_by = ? WHERE account_id = ? AND field = 'claim' AND status = 'open'",
                        [$pid ? 'done' : 'dropped', time(), Auth::actor(), $acc['id']]);
                    Audit::log('racer.link_admin', $acc['id'], ['email' => $acc['email'], 'person' => [$acc['person_id'], $pid]]);
                    return null;
                },
            ],
            'racerAdminDelete' => [
                'auth' => 'admin', 'write' => true, 'args' => ['id' => 'ulid'], 'ret' => 'null',
                'run' => function (array $a) {
                    $acc = Db::one('SELECT * FROM racer_accounts WHERE id = ?', [$a['id']]) ?? throw new ApiError('NOT_FOUND');
                    Racers::delete($acc, 'správce');
                    return null;
                },
            ],
            'personChangeResolve' => [
                'auth' => 'admin', 'write' => true,
                'args' => ['id' => 'ulid', 'accept' => 'bool'],
                'ret' => 'null',
                'run' => function (array $a) {
                    $c = Db::one("SELECT * FROM person_changes WHERE id = ? AND status = 'open'", [$a['id']]) ?? throw new ApiError('NOT_FOUND');
                    if ($a['accept']) {
                        if ($c['field'] === 'claim') {
                            if (!$c['account_id'] || !Db::val('SELECT 1 FROM racer_accounts WHERE id = ?', [$c['account_id']])) throw new ApiError('NOT_FOUND');
                            $other = Db::val('SELECT email FROM racer_accounts WHERE person_id = ? AND id <> ?', [$c['person_id'], $c['account_id']]);
                            if ($other) throw new ApiError('VALIDATION', I18n::t('racer.person_taken', ['e' => $other]));
                            Db::exec('UPDATE racer_accounts SET person_id = ?, updated_at = ? WHERE id = ?', [$c['person_id'], time(), $c['account_id']]);
                        } else {
                            $v = $c['field'] === 'birth_year' ? (int)$c['new_value'] : $c['new_value'];
                            Db::exec("UPDATE persons SET {$c['field']} = ?, updated_at = ? WHERE id = ?", [$v, time(), $c['person_id']]);
                            self::bump($c['person_id']);
                        }
                    }
                    Db::exec('UPDATE person_changes SET status = ?, resolved_at = ?, resolved_by = ? WHERE id = ?', [$a['accept'] ? 'done' : 'rejected', time(), Auth::actor(), $c['id']]);
                    // 2.9.6: vyřízení žádosti na účet závodníka
                    if ($c['account_id']) \Sup\Domain\Notify::account((string)$c['account_id'],
                        [$a['accept'] ? 'Žádost schválena' : 'Žádost zamítnuta', $c['field'] === 'claim' ? ($a['accept'] ? 'Účet je propojený s vaším záznamem v registru.' : 'Propojení účtu se záznamem v registru bylo zamítnuto.') : ($a['accept'] ? 'Oprava údajů byla schválena.' : 'Oprava údajů byla zamítnuta.')],
                        [$a['accept'] ? 'Request approved' : 'Request rejected', $c['field'] === 'claim' ? ($a['accept'] ? 'Your account is linked to your record.' : 'Linking your account was rejected.') : ($a['accept'] ? 'Your correction was approved.' : 'Your correction was rejected.')]);
                    Audit::log($a['accept'] ? 'person.change_ok' : 'person.change_no', $c['person_id'], ['field' => $c['field'], 'value' => [$c['old_value'], $c['new_value']]]);
                    return null;
                },
            ],
        ];
    }

    // ---------------------------------------------------------------------------------------------

    private static function person(?string $pid): ?array
    {
        return $pid ? Db::one('SELECT p.*, c.name AS club FROM persons p LEFT JOIN clubs c ON c.id = p.club_id WHERE p.id = ?', [$pid]) : null;
    }

    private static function needPerson(array $r): array
    {
        return self::person($r['account']['person_id']) ?? throw new ApiError('VALIDATION', I18n::t('racer.no_person'));
    }

    /** Údaje osoby pro účet (vlastní kontakty, bez poznámek pořadatele). */
    private static function personOut(array $p): array
    {
        return ['first_name' => $p['first_name'], 'last_name' => $p['last_name'], 'gender' => $p['gender'], 'birth_year' => $p['birth_year'] === null ? null : (int)$p['birth_year'],
            'nation' => (string)$p['nation'], 'club' => (string)($p['club'] ?? ''), 'member' => (bool)$p['member'], 'member_no' => (string)($p['member_no'] ?? ''),
            'phone' => (string)($p['phone'] ?? ''), 'para_class' => (string)($p['para_class'] ?? ''), 'consent_publish' => (bool)$p['consent_publish'],
            'consent_photo' => (bool)$p['consent_photo'], 'consent_gdpr' => (bool)$p['consent_gdpr'],
            'photo' => Photos::valid($p['photo'] ?? null) ? 'foto.php?id=' . $p['photo'] . '&s=1' : ''];
    }

    /** Změna údajů osoby: veřejná data závodů s jejími přihláškami se obnoví. */
    private static function bump(string $pid): void
    {
        Db::exec('UPDATE races SET rev = rev + 1 WHERE id IN (SELECT race_id FROM entries WHERE person_id = ?)', [$pid]);
        Profiles::reset();
    }

    private static function me(string $slug): array
    {
        $out = ['logged' => false, 'mail' => Mailer::ready(), 'csrf' => '', 'email' => '', 'name' => '', 'person' => null, 'entry' => null];
        $r = Racers::load();
        if (!$r) return $out;
        if (isset($_SERVER['HTTP_X_LANG']) && I18n::lang() !== $r['account']['lang']) Db::exec('UPDATE racer_accounts SET lang = ? WHERE id = ?', [I18n::lang(), $r['account']['id']]);
        $out = ['logged' => true, 'csrf' => $r['session']['csrf'], 'email' => $r['account']['email']] + $out;
        $p = self::person($r['account']['person_id']);
        if (!$p) return $out;
        $out['name'] = trim($p['first_name'] . ' ' . $p['last_name']);
        $out['person'] = self::personOut($p);
        if ($slug !== '') {
            $e = Db::one('SELECT e.id, e.status, e.pay_method, e.currency, e.consent_publish, e.consent_photo, c.code AS category FROM entries e JOIN races r ON r.id = e.race_id LEFT JOIN categories c ON c.id = e.category_id
                WHERE r.slug = ? AND e.person_id = ?', [$slug, $p['id']]);
            if ($e) $out['entry'] = ['id' => $e['id'], 'status' => $e['status'], 'category' => (string)$e['category'], 'pay_method' => $e['pay_method'], 'currency' => (string)$e['currency'],
                'consent_publish' => (bool)$e['consent_publish'], 'consent_photo' => (bool)$e['consent_photo'],
                'events' => array_column(Db::all("SELECT r.code FROM entry_events x JOIN race_events r ON r.id = x.event_id WHERE x.entry_id = ? AND r.kind <> 'relay' ORDER BY r.sort", [$e['id']]), 'code')];
        }
        return $out;
    }

    /** Přihláška patří přihlášenému závodníkovi a online přihláška závodu je otevřená. @return array{0: array, 1: array} */
    private static function ownEntry(array $r, string $id): array
    {
        $p = self::needPerson($r);
        $e = Db::one('SELECT * FROM entries WHERE id = ? AND person_id = ?', [$id, $p['id']]) ?? throw new ApiError('NOT_FOUND');
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$e['race_id']]) ?? throw new ApiError('NOT_FOUND');
        if (!RegApi::state($race, json_decode((string)$race['settings'], true) ?: [])['open']) throw new ApiError('VALIDATION', I18n::t('racer.reg_closed'));
        return [$e, $race];
    }

    private static function home(): array
    {
        $r = Racers::require();
        $acc = $r['account'];
        $out = ['account' => ['email' => $acc['email'], 'pending_email' => $acc['pending_email'], 'created_at' => (int)$acc['created_at'],
            'sessions' => (int)Db::val('SELECT COUNT(*) FROM racer_sessions WHERE account_id = ? AND expires_at > ?', [$acc['id'], time()])],
            'person' => null, 'claim' => (bool)Db::val("SELECT 1 FROM person_changes WHERE account_id = ? AND field = 'claim' AND status = 'open'", [$acc['id']]),
            'profile' => '', 'entries' => [], 'open' => [], 'changes' => [], 'consents' => []];
        $p = self::person($acc['person_id']);
        if (!$p) return $out;
        $pid = $p['id'];
        $out['person'] = self::personOut($p);
        if ($p['consent_publish']) $out['profile'] = Profiles::linkOf($pid);
        $today = date('Y-m-d');
        $mine = [];
        foreach (Db::all("SELECT e.*, r.name AS race_name, r.name_en AS race_en, r.slug, r.date_from, r.date_to, r.place, r.status AS race_status, r.settings, r.lock_device, c.name AS cat, c.name_en AS cat_en, c.code AS cat_code
            FROM entries e JOIN races r ON r.id = e.race_id LEFT JOIN categories c ON c.id = e.category_id
            WHERE e.person_id = ? AND r.external = 0 AND r.status <> 'prep' ORDER BY r.date_from DESC, r.id DESC", [$pid]) as $e) {
            $race = ['id' => $e['race_id'], 'status' => $e['race_status'], 'lock_device' => $e['lock_device'], 'date_from' => $e['date_from'], 'settings' => $e['settings']];
            $s = json_decode((string)$e['settings'], true) ?: [];
            $st = RegApi::state($race, $s);
            $evs = Db::all("SELECT code, name, name_en, id FROM race_events WHERE race_id = ? AND kind <> 'relay' ORDER BY sort", [$e['race_id']]);
            $codes = array_column(Db::all('SELECT r.code FROM entry_events x JOIN race_events r ON r.id = x.event_id WHERE x.entry_id = ? ORDER BY r.sort', [$e['id']]), 'code');
            $cfg = Fees::cfg($race, $s, array_column($evs, 'code'));
            $fee = Fees::of(['code' => (string)$e['cat_code'], 'birth_year' => $p['birth_year'] === null ? null : (int)$p['birth_year'], 'events' => $codes, 'member_no' => $p['member_no'],
                'discount' => $e['discount'], 'pay_method' => $e['pay_method'], 'currency' => $e['currency'], 'source' => $e['source'], 'created_at' => (int)$e['created_at']], $cfg);
            $pay = null;
            if ($e['status'] !== 'cancelled' && $e['pay_method'] === 'online' && $fee['amount'] && !$e['paid'])
                $pay = Fees::payInfo($cfg, (float)$fee['amount'], Fees::vs($cfg, $e['vs'], (int)$e['seq']), $p['last_name'] . ' ' . $p['first_name'], $fee['cur']);
            $mine[$e['race_id']] = true;
            $out['entries'][] = ['id' => $e['id'], 'race' => $e['race_name'], 'race_en' => $e['race_en'], 'slug' => $e['slug'], 'date_from' => $e['date_from'], 'date_to' => $e['date_to'],
                'place' => $e['place'], 'upcoming' => ($e['date_to'] ?: $e['date_from']) >= $today && in_array($e['race_status'], ['reg', 'live'], true),
                'status' => $e['status'], 'category' => (string)((I18n::lang() === 'en' && $e['cat_en']) ? $e['cat_en'] : $e['cat']), 'events' => $codes,
                'race_events' => array_map(fn($x) => ['code' => $x['code'], 'name' => $x['name'], 'name_en' => $x['name_en']], $evs),
                'bib' => $e['bib'] === null ? null : (int)$e['bib'], 'fee' => ['amount' => $fee['amount'], 'cur' => $fee['cur'], 'text' => Fees::explain($fee), 'missing' => $fee['missing']],
                'paid' => (bool)$e['paid'], 'pay' => $pay, 'can_edit' => $st['open'], 'until' => (string)($s['reg_until'] ?? ''),
                // 2.9.18: 🎬 video z cíle k dojezdu long distance (podepsaný odkaz)
                'videos' => $e['status'] !== 'cancelled' && Db::val("SELECT 1 FROM cam_clips WHERE race_id = ? AND status = 'ok' LIMIT 1", [$e['race_id']])
                    ? \Sup\Domain\Camera::racerVideos(Db::one('SELECT * FROM races WHERE id = ?', [$e['race_id']]), $e['id']) : []];
        }
        foreach (Db::all("SELECT * FROM races WHERE status = 'reg' AND external = 0 AND hidden = 0 AND COALESCE(date_to, date_from) >= ? ORDER BY date_from, name", [$today]) as $race) {
            if (isset($mine[$race['id']])) continue;
            $s = json_decode((string)$race['settings'], true) ?: [];
            if (!RegApi::state($race, $s)['open']) continue;
            $out['open'][] = ['race' => $race['name'], 'race_en' => $race['name_en'], 'slug' => $race['slug'], 'date_from' => $race['date_from'], 'date_to' => $race['date_to'],
                'place' => $race['place'], 'until' => (string)($s['reg_until'] ?? '')];
        }
        $out['changes'] = array_map(fn($x) => ['field' => $x['field'], 'old' => $x['old_value'], 'new' => $x['new_value'], 'status' => $x['status'], 'at' => (int)$x['created_at']],
            Db::all("SELECT * FROM person_changes WHERE person_id = ? AND field <> 'claim' ORDER BY created_at DESC LIMIT 10", [$pid]));
        $out['consents'] = array_map(fn($x) => ['kind' => $x['kind'], 'value' => (bool)$x['value'], 'source' => $x['source'], 'at' => (int)$x['created_at']],
            Db::all('SELECT kind, value, source, created_at FROM consents WHERE person_id = ? ORDER BY created_at DESC LIMIT 20', [$pid]));
        return $out;
    }

    private static function adminList(): array
    {
        $acc = [];
        foreach (Db::all('SELECT a.*, p.first_name, p.last_name, p.birth_year, c.name AS club FROM racer_accounts a LEFT JOIN persons p ON p.id = a.person_id LEFT JOIN clubs c ON c.id = p.club_id
            ORDER BY a.verified_at IS NOT NULL, a.created_at DESC') as $a) {
            $acc[] = ['id' => $a['id'], 'email' => $a['email'], 'verified' => $a['verified_at'] !== null, 'active' => (bool)$a['active'], 'person_id' => $a['person_id'],
                'person' => $a['person_id'] ? trim($a['last_name'] . ' ' . $a['first_name']) : '', 'birth_year' => $a['birth_year'] === null ? null : (int)$a['birth_year'],
                'club' => (string)($a['club'] ?? ''), 'last_login' => $a['last_login'] === null ? null : (int)$a['last_login'], 'created_at' => (int)$a['created_at'],
                'pending' => $a['verified_at'] === null || !$a['person_id'] ? Racers::pendingName($a['id']) : '',
                'kind' => $a['verified_at'] !== null ? '' : ($a['pw_hash'] !== null ? 'signup' : 'offer')];
        }
        $ch = array_map(fn($c) => ['id' => $c['id'], 'person_id' => $c['person_id'], 'person' => trim($c['last_name'] . ' ' . $c['first_name']),
            'birth_year' => $c['birth_year'] === null ? null : (int)$c['birth_year'], 'club' => (string)($c['club'] ?? ''), 'field' => $c['field'], 'old' => $c['old_value'],
            'new' => $c['new_value'], 'account' => (string)($c['email'] ?? ''), 'note' => $c['note'], 'created_at' => (int)$c['created_at']],
            Db::all("SELECT x.*, p.first_name, p.last_name, p.birth_year, c.name AS club, a.email FROM person_changes x JOIN persons p ON p.id = x.person_id
                LEFT JOIN clubs c ON c.id = p.club_id LEFT JOIN racer_accounts a ON a.id = x.account_id WHERE x.status = 'open' ORDER BY x.created_at"));
        return ['accounts' => $acc, 'changes' => $ch, 'mail' => Mailer::ready()];
    }
}
