<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Throttle;
use Sup\Core\WebPush;
use Sup\Domain\Notify;
use Sup\Domain\Racers;
use Sup\Domain\Rows;

/**
 * Upozornění (2.9.6, jako 0.21 NotifyApi a RaceMessageApi): zvoneček, volby a zařízení pro Web Push – účet administrace (notif*)
 * i účet závodníka (racerNotif*); zpráva účastníkům závodu (raceMessage*) – posílá jen přihlášený pořadatel, ne PIN.
 */
final class NotifyApi
{
    public const MSG_PER_DAY = 10;
    private const STATE = '{ list: { id: number; kind: string; title: string; body: string; url: string; at: number; read: boolean }[]; unread: number; prefs: Record<string, boolean>; '
        . 'kinds: { key: string; label: string }[]; devices: { id: number; ua: string; created_at: number; last_ok: number | null; ep: string }[]; vapid: string | null }';
    private const MSG = '{ n: number; acc: number; mail: number; none: number; left: number; mail_ready: boolean; discs: { key: string; label: string }[]; '
        . 'history: { at: number; by: string; title: string; text: string; to: string; via: string; n: number; acc: number; mail: number }[] }';

    /** @return array{0: string, 1: string, 2: string} vlastník, id, jazyk */
    private static function who(bool $racer): array
    {
        if ($racer) {
            $r = Racers::require();
            return ['racer', (string)$r['account']['id'], (string)($r['account']['lang'] ?? 'cs')];
        }
        $u = Auth::user() ?? throw new ApiError('FORBIDDEN');
        return ['user', (string)$u['id'], (string)($u['lang'] ?? 'cs')];
    }

    private static function state(bool $racer): array
    {
        [$o, $id, $l] = self::who($racer);
        return Notify::state($o, $id, $l);
    }

    /** Funkce pro účet administrace (user) i účet závodníka (racer) – stejné, jen jiný vlastník. */
    private static function pair(string $name, array $def, \Closure $run): array
    {
        $out = [];
        foreach (['user' => 'notif' . $name, 'racer' => 'racerNotif' . $name] as $auth => $fn)
            $out[$fn] = $def + ['auth' => $auth, 'ret' => self::STATE, 'run' => fn(array $a) => $run($a, $auth === 'racer')];
        return $out;
    }

    public static function fns(): array
    {
        return [
            ...self::pair('State', [], fn(array $a, bool $r) => self::state($r)),
            // počet nepřečtených (zvoneček v hlavičce se ptá jednou za minutu)
            'notifUnread' => ['auth' => 'user', 'ret' => 'number', 'run' => fn() => Notify::unread(...array_slice(self::who(false), 0, 2))],
            'racerNotifUnread' => ['auth' => 'racer', 'ret' => 'number', 'run' => fn() => Notify::unread(...array_slice(self::who(true), 0, 2))],
            ...self::pair('Read', ['write' => true, 'args' => ['ids' => ['type' => 'array', 'of' => ['type' => 'int', 'min' => 1], 'max' => 200, 'opt' => true, 'def' => []]]],
                function (array $a, bool $r) { [$o, $id] = self::who($r); Notify::markRead($o, $id, $a['ids']); return self::state($r); }),
            ...self::pair('Remove', ['write' => true, 'args' => ['what' => ['type' => 'enum', 'values' => ['ids', 'read', 'all']], 'ids' => ['type' => 'array', 'of' => ['type' => 'int', 'min' => 1], 'max' => 200, 'opt' => true, 'def' => []]]],
                function (array $a, bool $r) { [$o, $id] = self::who($r); Notify::remove($o, $id, $a['what'], $a['ids']); return self::state($r); }),
            ...self::pair('Prefs', ['write' => true, 'args' => ['prefs' => ['type' => 'any']]],
                function (array $a, bool $r) { [$o, $id] = self::who($r); Notify::savePrefs($o, $id, is_array($a['prefs']) ? $a['prefs'] : []); return self::state($r); }),
            ...self::pair('Subscribe', ['write' => true, 'rate' => [30, 3600], 'args' => ['sub' => ['type' => 'any']]],
                function (array $a, bool $r) {
                    if (!WebPush::supported()) throw ApiError::of('VALIDATION', 'nt.no_openssl');
                    [$o, $id] = self::who($r);
                    Notify::subscribe($o, $id, is_array($a['sub']) ? $a['sub'] : [], (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
                    return self::state($r);
                }),
            ...self::pair('Unsubscribe', ['write' => true, 'args' => ['endpoint' => ['type' => 'string', 'max' => 1000, 'opt' => true, 'def' => ''], 'ep' => ['type' => 'string', 'max' => 64, 'opt' => true, 'def' => '']]],
                function (array $a, bool $r) { [$o, $id] = self::who($r); Notify::unsubscribe($o, $id, $a['endpoint'], $a['ep']); return self::state($r); }),
            // zkušební upozornění na všechna zařízení účtu – hned odeslané, s výsledkem
            'notifTest' => ['auth' => 'user', 'write' => true, 'ret' => self::STATE . ' & { test: { sent: number; failed: number; error: string } }', 'run' => fn() => self::test(false)],
            'racerNotifTest' => ['auth' => 'racer', 'write' => true, 'ret' => self::STATE . ' & { test: { sent: number; failed: number; error: string } }', 'run' => fn() => self::test(true)],

            // ---------- zpráva účastníkům ----------
            'raceMessageInfo' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid', 'to' => ['type' => 'string', 'max' => 10, 'opt' => true, 'def' => 'all'], 'via' => ['type' => 'enum', 'values' => ['both', 'push', 'mail'], 'opt' => true, 'def' => 'both']],
                'ret' => self::MSG,
                'run' => fn(array $a) => self::msgInfo(self::msgRace($a), $a['to'], $a['via']),
            ],
            'raceMessageSend' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'to' => ['type' => 'string', 'max' => 10], 'via' => ['type' => 'enum', 'values' => ['both', 'push', 'mail']],
                    'title' => ['type' => 'string', 'min' => 1, 'max' => 120], 'text' => ['type' => 'string', 'min' => 1, 'max' => 1000]],
                'ret' => self::MSG . ' & { sent: number }',
                'run' => fn(array $a) => self::msgSend(self::msgRace($a), $a),
            ],
        ];
    }

    private static function test(bool $racer): array
    {
        [$o, $id, $l] = self::who($racer);
        Throttle::hit('pushtest:' . $o . $id, 5, 600);
        if (!Notify::devices($o, $id)) throw ApiError::of('VALIDATION', 'nt.no_device');
        $en = $l === 'en';
        $nid = Notify::add($o, $id, 'test', $en ? 'Test notification' : 'Zkušební upozornění', $en ? 'Notifications are working on this device.' : 'Upozornění na tomto zařízení fungují.',
            Notify::base() . ($racer ? 'ucet.php#/upozorneni' : 'administrace#me'));
        $r = Notify::flush(50);
        $err = (string)Db::val("SELECT error FROM notif_queue WHERE notif_id = ? AND error <> '' ORDER BY id DESC LIMIT 1", [$nid]);
        return self::state($racer) + ['test' => ['sent' => $r['sent'], 'failed' => $r['failed'], 'error' => $err]];
    }

    // ---------- zpráva účastníkům (0.18.1, kudy od 0.18.4) ----------

    private static function msgRace(array $a): array
    {
        if (!Auth::user()) throw ApiError::of('FORBIDDEN', 'nt.msg_user');   // ne PIN časomíry
        return Db::one('SELECT * FROM races WHERE id = ?', [$a['race_id']]) ?? throw new ApiError('NOT_FOUND');
    }

    /** Příjemci: komu (all | unpaid | kód disciplíny), kudy (both | push | mail). @return array{list: list<array{0: string, 1: string}>, acc: int, mail: int, none: int, n: int} */
    public static function recipients(array $race, string $to, string $via): array
    {
        $seen = []; $list = []; $acc = 0; $mail = 0; $none = 0;
        $mailOk = \Sup\Core\Mailer::ready();
        foreach (Rows::entries($race['id']) as $e) {
            if ($e['status'] === 'cancelled') continue;
            if ($to === 'unpaid' && ($e['paid'] || ($e['fee']['amount'] ?? 0) <= 0)) continue;
            if ($to !== 'all' && $to !== 'unpaid' && !in_array($to, $e['events'], true)) continue;
            $pid = (string)$e['person_id'];
            if (isset($seen[$pid])) continue;
            $seen[$pid] = true;
            $email = $mailOk ? mb_strtolower(trim((string)($e['person']['email'] ?? ''))) : '';
            $hasAcc = Notify::accountOf($pid) !== null;
            if ($via === 'push') $email = '';
            if ($via === 'mail') $hasAcc = false;
            if (!$hasAcc && $email === '') { $none++; continue; }
            if ($hasAcc) $acc++;
            if ($email !== '') $mail++;
            $list[] = [$pid, $email];
        }
        return ['list' => $list, 'acc' => $acc, 'mail' => $mail, 'none' => $none, 'n' => count($list)];
    }

    private static function msgTo(array $race, string $to): string
    {
        if ($to === 'all' || $to === 'unpaid') return $to;
        if (Db::val('SELECT 1 FROM race_events WHERE race_id = ? AND code = ?', [$race['id'], $to])) return $to;
        throw new ApiError('VALIDATION', I18n::t('nt.msg_to'), ['to' => I18n::t('nt.msg_to')]);
    }

    private static function msgInfo(array $race, string $to, string $via): array
    {
        $r = self::recipients($race, self::msgTo($race, $to), $via);
        $hist = array_map(function ($h) {
            $d = json_decode((string)$h['data'], true) ?: [];
            return ['at' => (int)$h['at'], 'by' => (string)($h['actor_name'] ?? $h['actor']), 'title' => (string)($d['title'] ?? ''), 'text' => (string)($d['text'] ?? ''),
                'to' => (string)($d['to'] ?? ''), 'via' => (string)($d['via'] ?? 'both'), 'n' => (int)($d['n'] ?? 0), 'mail' => (int)($d['mail'] ?? 0), 'acc' => (int)($d['acc'] ?? 0)];
        }, Db::all("SELECT a.at, a.actor, a.data, u.name AS actor_name FROM audit a LEFT JOIN users u ON 'u:' || u.id = a.actor WHERE a.race_id = ? AND a.action = 'race.message' ORDER BY a.at DESC LIMIT 30", [$race['id']]));
        $sent = (int)Db::val("SELECT COUNT(*) FROM audit WHERE race_id = ? AND action = 'race.message' AND at > ?", [$race['id'], time() - 86400]);
        $en = I18n::lang() === 'en';
        $discs = array_map(fn($e) => ['key' => $e['code'], 'label' => $en && $e['name_en'] ? $e['name_en'] : $e['name']], Db::all("SELECT code, name, name_en FROM race_events WHERE race_id = ? AND kind <> 'relay' ORDER BY sort", [$race['id']]));
        return ['n' => $r['n'], 'acc' => $r['acc'], 'mail' => $r['mail'], 'none' => $r['none'], 'left' => max(0, self::MSG_PER_DAY - $sent), 'mail_ready' => \Sup\Core\Mailer::ready(),
            'discs' => $discs, 'history' => $hist];
    }

    private static function msgSend(array $race, array $a): array
    {
        $to = self::msgTo($race, $a['to']);
        $title = trim($a['title']); $text = trim($a['text']);
        if ($title === '' || $text === '') throw ApiError::of('VALIDATION', 'nt.msg_empty');
        $sent = (int)Db::val("SELECT COUNT(*) FROM audit WHERE race_id = ? AND action = 'race.message' AND at > ?", [$race['id'], time() - 86400]);
        if ($sent >= self::MSG_PER_DAY) throw new ApiError('VALIDATION', I18n::t('nt.msg_limit', ['n' => self::MSG_PER_DAY]));
        $r = self::recipients($race, $to, $a['via']);
        if (!$r['n']) throw ApiError::of('VALIDATION', ['push' => 'nt.msg_none_push', 'mail' => 'nt.msg_none_mail'][$a['via']] ?? 'nt.msg_none');
        $mid = $race['id'] . ':' . time() . ':' . bin2hex(random_bytes(3));
        $t = $race['name'] . ': ' . $title;
        $url = Notify::raceUrl($race);
        foreach ($r['list'] as [$pid, $email]) {
            if ($a['via'] === 'mail') Notify::add('email', '', 'message', $t, $text, $url, 'msg:' . $mid . ':' . $email, $email);   // jen e-mail, bez zvonečku
            else Notify::person($pid, 'message', [$t, $text], [$t, $text], $url, 'msg:' . $mid, $email);
        }
        Audit::log('race.message', $race['id'], ['title' => $title, 'text' => $text, 'to' => $to, 'via' => $a['via'], 'n' => $r['n'], 'acc' => $r['acc'], 'mail' => $r['mail']], $race['id']);
        return ['sent' => $r['n']] + self::msgInfo($race, $to, $a['via']);
    }
}
