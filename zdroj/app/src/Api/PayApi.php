<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Config;
use Sup\Core\Mailer;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Domain\Fees;
use Sup\Domain\Rows;

/**
 * Platby jako 0.21 (2.8.18): QR platba (jednotlivec, společná platba, každý zvlášť), společný variabilní symbol pro vybrané (např. platba
 * za klub). Společná platba = víc aktivních přihlášek se stejným VS (vs_eff) – QR je na nezaplacenou částku všech, kdo ji sdílejí.
 * Bez kontaktů: jen jméno, klub, částka.
 */
final class PayApi
{
    private const ITEM = '{ id: string; name: string; club: string; amount: number; cur: "CZK" | "EUR"; paid: boolean }';

    private static function race(string $id): array
    {
        return Db::one('SELECT * FROM races WHERE id = ?', [$id]) ?? throw new ApiError('NOT_FOUND');
    }

    private static function cfg(array $race): array
    {
        return Fees::cfg($race, json_decode((string)$race['settings'], true) ?: [], array_column(Db::all('SELECT code FROM race_events WHERE race_id = ?', [$race['id']]), 'code'));
    }

    /** Platební skupiny pro vybrané přihlášky: sdílený VS = jedna skupina (i s nevybranými, kteří ho sdílejí). */
    public static function groups(array $race, array $ids): array
    {
        $all = array_values(array_filter(Rows::entries($race['id']), fn($e) => $e['status'] !== 'cancelled'));
        $byVs = [];
        foreach ($all as $e) $byVs[$e['vs_eff']][] = $e;
        $cfg = self::cfg($race);
        $want = array_flip($ids);
        $list = []; $skipped = []; $seen = [];
        foreach ($all as $e) {
            if (!isset($want[$e['id']]) || isset($seen[$e['vs_eff']])) continue;
            $seen[$e['vs_eff']] = true;
            $es = $byVs[$e['vs_eff']];
            $shared = count($es) > 1;
            $nm = fn($x) => trim($x['person']['last_name'] . ' ' . $x['person']['first_name']);
            $items = array_map(fn($x) => ['id' => $x['id'], 'name' => $nm($x), 'club' => (string)$x['person']['club'], 'amount' => (float)($x['fee']['amount'] ?? 0),
                'cur' => $x['fee']['cur'], 'paid' => (bool)$x['paid']], $es);
            $todo = array_filter($items, fn($i) => !$i['paid'] && $i['amount'] > 0);
            $clubs = array_values(array_unique(array_filter(array_map(fn($x) => (string)$x['person']['club'], $es))));
            $name = $shared ? (count($clubs) === 1 ? $clubs[0] : I18n::t('pay.shared')) . ' (' . count($es) . ')' : $nm($e);
            if (!$todo) { $skipped[] = ['name' => $name, 'why' => I18n::t(array_filter($items, fn($i) => $i['paid']) ? 'pay.why_paid' : 'pay.why_free')]; continue; }
            $curs = array_values(array_unique(array_column($todo, 'cur')));
            if (count($curs) > 1) { $skipped[] = ['name' => $name, 'why' => I18n::t('pay.why_mixed')]; continue; }
            $amount = array_sum(array_column($todo, 'amount'));
            $who = $shared ? (count($clubs) === 1 ? $clubs[0] : '') : $nm($e);
            $list[] = ['vs' => $e['vs_eff'], 'name' => $name, 'club' => $shared ? '' : (string)$e['person']['club'], 'shared' => $shared, 'items' => array_values($items),
                'pay' => Fees::payInfo($cfg, $amount, $e['vs_eff'], $who, $curs[0])];
        }
        return ['list' => $list, 'skipped' => $skipped];
    }

    /**
     * Platební údaje e-mailem (2.9.15, jako 0.21.x payMail): targets = [{vs, png?, to?}] – každá platba (závodník nebo společná platba) jeden e-mail.
     * Příjemci: zadaná adresa (to), jinak e-maily nezaplacených přihlášek té platby. Částku, VS a údaje počítá server; png = QR z prohlížeče (příloha).
     */
    public static function mail(array $race, array $targets): array
    {
        if (!Mailer::ready()) throw new ApiError('VALIDATION', I18n::t('mail.off'));
        @set_time_limit(300);
        $all = array_values(array_filter(Rows::entries($race['id']), fn($e) => $e['status'] !== 'cancelled'));
        $byVs = [];
        foreach ($all as $e) $byVs[$e['vs_eff']][] = $e;
        $sent = []; $skipped = []; $done = [];
        foreach ($targets as $t) {
            $vs = (string)$t['vs'];
            if (isset($done[$vs]) || !isset($byVs[$vs])) continue;
            $done[$vs] = true;
            $g = self::groups($race, array_column($byVs[$vs], 'id'));
            if (!$g['list']) { foreach ($g['skipped'] as $x) $skipped[] = $x; continue; }
            $one = $g['list'][0];
            if (!$one['pay']) { $skipped[] = ['name' => $one['name'], 'why' => I18n::t('pq.why_account')]; continue; }
            $to = trim((string)($t['to'] ?? ''));
            if ($to !== '') {
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new ApiError('VALIDATION', I18n::t('mail.bad_to'), ['to' => I18n::t('mail.bad_to')]);
                $rcpt = [mb_strtolower($to)];
            } else {
                $rcpt = [];
                foreach ($byVs[$vs] as $e) {
                    $em = mb_strtolower(trim((string)($e['person']['email'] ?? '')));
                    if (!$e['paid'] && ($e['fee']['amount'] ?? 0) > 0 && filter_var($em, FILTER_VALIDATE_EMAIL)) $rcpt[$em] = $em;
                }
                $rcpt = array_values($rcpt);
            }
            if (!$rcpt) { $skipped[] = ['name' => $one['name'], 'why' => I18n::t('pq.why_email')]; continue; }
            $files = [];
            $png = (string)($t['png'] ?? '');
            if ($png !== '' && preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $png, $m)) {
                $bin = base64_decode($m[1], true);
                if ($bin !== false && strlen($bin) <= 400000 && str_starts_with($bin, "\x89PNG") && @getimagesizefromstring($bin))
                    $files[] = ['name' => 'qr-platba-' . preg_replace('/\D/', '', $vs) . '.png', 'mime' => 'image/png', 'data' => $bin];
            }
            $en = (bool)array_filter($byVs[$vs], fn($e) => !$e['paid'] && !in_array((string)($e['person']['nation'] ?: \Sup\Fed\People::nat()), ['CZE', 'SVK'], true));
            $text = self::mailText($race, $one, $en, (bool)$files);
            foreach ($rcpt as $em) Mailer::send($em, 'Platba startovného – ' . $race['name'] . ($en ? ' / Entry fee payment' : ''), $text, $files);
            $sent[] = ['name' => $one['name'], 'to' => implode(', ', $rcpt), 'vs' => $vs];
            Audit::log('pay.mail', null, ['who' => $one['name'], 'vs' => $vs, 'n' => count($rcpt), 'amount' => $one['pay']['amount']], $race['id']);
        }
        return ['sent' => $sent, 'skipped' => $skipped];
    }

    private static function mailText(array $race, array $one, bool $en, bool $qr): string
    {
        $p = $one['pay'];
        $amt = Fees::money((float)$p['amount'], $p['cur']);
        $eur = $p['cur'] === 'EUR';
        $d = $race['date_from'] ? date('j. n. Y', (int)strtotime($race['date_from'])) : '';
        $unpaid = array_values(array_filter($one['items'], fn($i) => !$i['paid'] && $i['amount'] > 0));
        $L = ['Dobrý den,', '', 'posíláme platební údaje ke startovnému na závod ' . $race['name'] . ($d ? " ($d)" : '') . '.', ''];
        if ($one['shared']) { $L[] = 'Společná platba za:'; foreach ($unpaid as $i) $L[] = '  – ' . $i['name'] . ' (' . Fees::money($i['amount'], $i['cur']) . ')'; $L[] = ''; }
        $L[] = 'Částka:              ' . $amt;
        $L[] = ($eur ? 'IBAN:                ' : 'Číslo účtu:          ') . $p['account'];
        if ($eur && $p['swift'] !== '') $L[] = 'BIC:                 ' . $p['swift'];
        $L[] = 'Variabilní symbol:   ' . $p['vs'] . ($eur ? ' (uveďte ve zprávě pro příjemce)' : '');
        if ($p['msg'] !== '') $L[] = 'Zpráva pro příjemce: ' . $p['msg'];
        if ($p['recipient'] !== '') $L[] = 'Příjemce:            ' . $p['recipient'];
        if ($p['due'] !== '') $L[] = 'Splatnost:           ' . date('j. n. Y', (int)strtotime($p['due']));
        if (!$eur && $p['iban'] !== '') $L[] = 'IBAN:                ' . $p['iban'] . ($p['swift'] !== '' ? ' (SWIFT ' . $p['swift'] . ')' : '');
        $L[] = '';
        if ($qr) { $L[] = $eur ? 'V příloze je QR kód pro platbu v eurech (SEPA) – naskenujte ho v bankovní aplikaci.' : 'V příloze je QR kód – naskenujte ho v bankovní aplikaci (QR Platba).'; $L[] = ''; }
        $L[] = 'Děkujeme a těšíme se na závodě.';
        if ($en) {
            $L[] = ''; $L[] = '— English —'; $L[] = '';
            $L[] = 'Hello,'; $L[] = ''; $L[] = 'here are the payment details for the entry fee for ' . ($race['name_en'] ?: $race['name']) . ($race['date_from'] ? ' (' . $race['date_from'] . ')' : '') . ':'; $L[] = '';
            if ($one['shared']) { foreach ($unpaid as $i) $L[] = '  – ' . $i['name']; $L[] = ''; }
            $L[] = 'Amount:      ' . $amt;
            $L[] = 'IBAN:        ' . ($eur ? $p['account'] : ($p['iban'] ?: $p['account']));
            if ($p['swift'] !== '') $L[] = 'BIC/SWIFT:   ' . $p['swift'];
            $L[] = 'Reference:   ' . ($eur ? $p['msg'] : 'VS ' . $p['vs'] . ($p['msg'] !== '' ? ' ' . $p['msg'] : ''));
            if ($p['recipient'] !== '') $L[] = 'Beneficiary: ' . $p['recipient'];
            if ($p['due'] !== '') $L[] = 'Due date:    ' . $p['due'];
            if ($qr) { $L[] = ''; $L[] = 'The attached QR code can be scanned in a banking app' . ($eur ? ' (SEPA).' : ' (Czech QR Platba).'); }
            $L[] = ''; $L[] = 'Thank you and see you at the race.';
        }
        $L[] = '';
        $L[] = (string)(((array)Config::get('org', []))['name'] ?? '');
        return implode("\n", $L);
    }

    public static function fns(): array
    {
        return [
            'payMail' => [
                'auth' => 'race', 'write' => true, 'tx' => false,
                'args' => ['race_id' => 'ulid', 'targets' => ['type' => 'array', 'min' => 1, 'max' => 300, 'of' => ['type' => 'object', 'props' => [
                    'vs' => ['type' => 'string', 'max' => 20], 'png' => ['type' => 'string', 'max' => 600000, 'opt' => true, 'def' => ''], 'to' => ['type' => 'string', 'max' => 200, 'opt' => true, 'def' => '']]]]],
                'ret' => '{ sent: { name: string; to: string; vs: string }[]; skipped: { name: string; why: string }[] }',
                'run' => fn(array $a) => self::mail(self::race($a['race_id']), $a['targets']),
            ],
            'payInfo' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid', 'ids' => ['type' => 'array', 'of' => 'ulid', 'min' => 1, 'max' => 2000]],
                'ret' => '{ race: string; account: boolean; list: { vs: string; name: string; club: string; shared: boolean; items: ' . self::ITEM . '[]; pay: ' . RegApi::PAY . ' | null }[]; skipped: { name: string; why: string }[] }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $g = self::groups($race, $a['ids']);
                    return ['race' => $race['name'], 'account' => !$g['list'] || (bool)array_filter($g['list'], fn($x) => $x['pay'] !== null)] + $g;
                },
            ],
            'paySharedSet' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'ids' => ['type' => 'array', 'of' => 'ulid', 'min' => 1, 'max' => 2000], 'on' => 'bool'],
                'ret' => '{ vs: string; count: number }',
                'run' => function (array $a) {
                    $race = self::race($a['race_id']);
                    $rows = array_values(array_filter(Rows::entries($race['id']), fn($e) => in_array($e['id'], $a['ids'], true) && $e['status'] !== 'cancelled'));
                    if (!$rows) throw new ApiError('NOT_FOUND');
                    if ($a['on']) {
                        if (count(array_unique(array_map(fn($e) => $e['fee']['cur'], array_filter($rows, fn($e) => !$e['paid'] && ($e['fee']['amount'] ?? 0) > 0)))) > 1)
                            throw new ApiError('VALIDATION', I18n::t('pay.why_mixed'));
                        $vs = EntryToolsApi::clubVs($race);
                        foreach ($rows as $e) Db::update('entries', ['vs' => $vs, 'updated_at' => time()], 'id = ?', [$e['id']]);
                        Audit::log('pay.shared', null, ['vs' => $vs, 'count' => count($rows)], $race['id']);
                        return ['vs' => $vs, 'count' => count($rows)];
                    }
                    // zrušit společnou: vlastní VS pryč jen u přihlášek, jejichž VS sdílí víc přihlášek
                    $cnt = [];
                    foreach (Rows::entries($race['id']) as $e) if ($e['status'] !== 'cancelled') $cnt[$e['vs_eff']] = ($cnt[$e['vs_eff']] ?? 0) + 1;
                    $n = 0;
                    foreach ($rows as $e) if (($cnt[$e['vs_eff']] ?? 0) > 1) $n += Db::update('entries', ['vs' => null, 'updated_at' => time()], 'id = ?', [$e['id']]);
                    Audit::log('pay.shared_off', null, ['count' => $n], $race['id']);
                    return ['vs' => '', 'count' => $n];
                },
            ],
        ];
    }
}
