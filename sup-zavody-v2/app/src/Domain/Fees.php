<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Core\Config;
use Sup\Core\I18n;

/**
 * Startovné a platby – stejná pravidla jako 0.21 (Race\Fees):
 * cena = ceník[cenová skupina][počet různých dnů] → sloupec podle termínu přihlášení; na místě = základní + příplatek;
 * minus sleva pro členy (s členským číslem) a ruční sleva (částka / % / osvobozen).
 * Skupina s per = 'disc' platí za disciplínu: cena z řádku „1“ × počet přihlášených disciplín.
 * Cenová skupina = podkategorie podle věku, je-li v seznamu subs (např. Junior), jinak kategorie (Děti, Open, Sport, ParaSup).
 */
final class Fees
{
    public const EXEMPT = 'osvobozen';
    public const GROUPS = ['Děti', 'Open', 'Sport', 'ParaSup'];
    public const SUBS = ['Děti 9', 'Děti 12', 'Junior', 'Master 40+', 'Senior 50+', 'Veterán 60+'];

    public const DEFAULTS = [
        'table' => [], 'tiers' => [], 'subs' => [], 'per' => [], 'member' => 0, 'onsite' => 0, 'default_pay' => 'cash',
        'account' => '', 'iban_intl' => '', 'swift' => '', 'recipient' => '', 'msg' => '', 'vs_prefix' => '', 'due' => '',
        'eur' => ['on' => false, 'table' => [], 'member' => 0, 'onsite' => 0, 'account' => '', 'swift' => ''],
    ];

    /** Nastavení startovného závodu s výchozími hodnotami. */
    public static function settings(array $raceSettings): array
    {
        $f = (array)($raceSettings['fees'] ?? []) + self::DEFAULTS;
        $f['per'] = is_array($f['per']) && !array_is_list($f['per']) ? $f['per'] : [];
        $f['eur'] = (array)$f['eur'] + self::DEFAULTS['eur'];
        return $f;
    }

    /** Podkategorie podle věku v roce závodu (jako 0.21 Domain::subcategory). */
    public static function subcategory(string $code, ?int $age): string
    {
        if ($age === null) return $code;
        if ($code === 'Děti') return $age <= 9 ? 'Děti 9' : ($age <= 12 ? 'Děti 12' : 'Děti');
        if ($code === 'Open') {
            if ($age <= 18) return 'Junior';
            if ($age >= 60) return 'Veterán 60+';
            if ($age >= 50) return 'Senior 50+';
            if ($age >= 40) return 'Master 40+';
        }
        return $code;
    }

    /** Konfigurace výpočtu pro závod (dny disciplín, začátek závodu). */
    public static function cfg(array $race, array $settings, array $codes): array
    {
        $f = self::settings($settings);
        $dayOf = [];
        foreach ($codes as $d) $dayOf[$d] = max(1, (int)($settings['disc_days'][$d] ?? 1));
        $start = !empty($race['date_from']) ? (new \DateTimeImmutable($race['date_from'] . ' 00:00:00'))->getTimestamp() : null;
        $year = (int)substr((string)($race['date_from'] ?? date('Y')), 0, 4);
        return $f + ['dayOf' => $dayOf, 'nDays' => $dayOf ? max($dayOf) : 1, 'eventStart' => $start, 'year' => $year];
    }

    public static function tierEnd(string $iso): int { return (new \DateTimeImmutable($iso . ' 23:59:59'))->getTimestamp(); }

    /** Ruční sleva: číslo, „20 %“, „osvobozen“ → normalizovaný text. */
    public static function normDiscount(mixed $v): string
    {
        $t = trim((string)($v ?? ''));
        if ($t === '') return '';
        if (preg_match('/osvob|zdarma|free|exempt|^100\s*%$/iu', $t)) return self::EXEMPT;
        if (preg_match('/^(\d+(?:[.,]\d+)?)\s*%$/', $t, $m)) return str_replace(',', '.', $m[1]) . ' %';
        $n = str_replace([' ', ','], ['', '.'], (string)preg_replace('/kč|kc|€|eur/iu', '', $t));
        if (is_numeric($n) && (float)$n >= 0) return (string)((float)$n + 0);
        throw new ApiError('VALIDATION', I18n::t('fee.discount_bad'), ['discount' => I18n::t('fee.discount_bad')]);
    }

    /**
     * Startovné jedné přihlášky.
     * @param array{code: string, birth_year: ?int, events: list<string>, member_no: ?string, discount: string, pay_method: string, currency: string, source: string, created_at: int} $e
     */
    public static function of(array $e, array $c): array
    {
        $days = []; $nDisc = 0;
        foreach ($e['events'] as $d) if (isset($c['dayOf'][$d])) { $days[$c['dayOf'][$d]] = true; $nDisc++; }
        $nDays = count($days);
        $age = $e['birth_year'] ? $c['year'] - (int)$e['birth_year'] : null;
        $sub = self::subcategory($e['code'], $age);
        $group = in_array($sub, $c['subs'], true) ? $sub : $e['code'];
        $per = ($c['per'][$group] ?? '') === 'disc';
        $cur = ($e['currency'] ?? '') === 'EUR' && !empty($c['eur']['on']) ? 'EUR' : 'CZK';
        if ($cur === 'EUR') { $c['table'] = $c['eur']['table'] ?? []; $c['member'] = $c['eur']['member'] ?? 0; $c['onsite'] = $c['eur']['onsite'] ?? 0; }
        $out = ['amount' => null, 'base' => null, 'tier' => 0, 'until' => null, 'onsite' => false, 'group' => $group, 'days' => $nDays,
            'method' => ($e['pay_method'] ?? '') ?: $c['default_pay'], 'surcharge' => 0, 'member' => 0, 'manual' => 0, 'exempt' => false,
            'missing' => false, 'cur' => $cur, 'per' => $per ? 'disc' : 'days', 'n' => $nDisc, 'unit' => null];
        if (!$nDays) return $out;
        $row = $c['table'][$group][$per ? '1' : (string)$nDays] ?? null;
        $mult = $per ? $nDisc : 1;
        $base = is_array($row) ? ($row[0] ?? null) : null;
        if ($base === null) { $out['missing'] = true; return $out; }
        $out['base'] = self::num($base * $mult);
        $tiers = $c['tiers'];
        $out['onsite'] = $c['eventStart'] !== null && ($e['source'] ?? '') === 'admin' && (int)$e['created_at'] >= $c['eventStart'];
        if ($out['onsite']) {
            $out['surcharge'] = $c['onsite'];
        } elseif ($tiers) {
            $k = 0;
            foreach ($tiers as $i => $t) if ((int)$e['created_at'] <= self::tierEnd($t)) { $k = $i + 1; break; }
            if ($k > 0) {
                for ($j = $k; $j <= count($tiers); $j++) if (($row[$j] ?? null) !== null) { $out['base'] = self::num($row[$j] * $mult); break; }   // prázdné = cena dalšího termínu
                $out['tier'] = $k;
                $out['until'] = self::tierEnd($tiers[$k - 1]);
            }
        }
        if ($per) $out['unit'] = self::num($out['base'] / max(1, $nDisc));
        $disc = (string)($e['discount'] ?? '');
        if ($disc === self::EXEMPT) { $out['exempt'] = true; $out['amount'] = 0; return $out; }
        if ($c['member'] && trim((string)($e['member_no'] ?? '')) !== '') $out['member'] = $c['member'];
        $a = max(0, $out['base'] + $out['surcharge'] - $out['member']);
        if (str_ends_with($disc, ' %')) $out['manual'] = round($a * (float)$disc / 100);
        elseif ($disc !== '') $out['manual'] = (float)$disc;
        $out['manual'] = self::num($out['manual']);
        $out['amount'] = self::num(max(0, $a - $out['manual']));
        return $out;
    }

    /** Výpočet slovy: „Open, 2 dny, 1. termín (do 31. 3.): 450 Kč − 50 Kč člen → 400 Kč“. */
    public static function explain(array $f): string
    {
        if (!$f['days']) return I18n::t('fee.no_events');
        $cur = $f['cur'];
        $per = $f['per'] === 'disc';
        $what = $per ? I18n::t($f['n'] === 1 ? 'fee.disc1' : ($f['n'] < 5 ? 'fee.disc2' : 'fee.disc5'), ['n' => $f['n']])
            : I18n::t($f['days'] === 1 ? 'fee.day1' : ($f['days'] < 5 ? 'fee.day2' : 'fee.day5'), ['n' => $f['days']]);
        if ($f['missing']) return $f['group'] . ', ' . $what . ': ' . I18n::t('fee.missing');
        $p = [$f['group'] . ', ' . $what];
        if ($f['onsite']) $p[] = I18n::t('fee.onsite');
        elseif ($f['tier']) $p[] = I18n::t('fee.tier', ['k' => $f['tier'], 'd' => date('j. n.', (int)$f['until'])]);
        $t = implode(', ', $p) . ': ' . ($per && $f['n'] > 1 ? $f['n'] . ' × ' . self::money($f['unit'], $cur) . ' = ' : '') . self::money($f['base'], $cur);
        if ($f['surcharge']) $t .= ' + ' . self::money($f['surcharge'], $cur) . ' ' . I18n::t('fee.onsite');
        if ($f['exempt']) return $t . ' → ' . I18n::t('fee.exempt');
        if ($f['member']) $t .= ' − ' . self::money($f['member'], $cur) . ' ' . I18n::t('fee.member');
        if ($f['manual']) $t .= ' − ' . self::money($f['manual'], $cur) . ' ' . I18n::t('fee.manual');
        return $t . ($f['member'] || $f['manual'] || $f['surcharge'] ? ' → ' . self::money($f['amount'], $cur) : '');
    }

    public static function num(float|int|null $v): float|int|null
    {
        if ($v === null) return null;
        $v = round((float)$v, 2);
        return fmod($v, 1.0) == 0.0 ? (int)$v : $v;
    }

    public static function money(mixed $v, string $cur = 'CZK'): string
    {
        return number_format((float)$v, fmod((float)$v, 1.0) ? 2 : 0, ',', ' ') . ($cur === 'EUR' ? ' €' : ' Kč');
    }

    /** Číslo účtu (předčíslí-číslo/banka) nebo IBAN → IBAN; neplatné → ''. */
    public static function iban(mixed $acc): string
    {
        $t = strtoupper((string)preg_replace('/\s/', '', (string)($acc ?? '')));
        if ($t === '') return '';
        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{8,30}$/', $t)) return $t;
        if (!preg_match('/^(?:(\d{1,6})-)?(\d{2,10})\/(\d{4})$/', $t, $m)) return '';
        $bban = $m[3] . str_pad($m[1], 6, '0', STR_PAD_LEFT) . str_pad($m[2], 10, '0', STR_PAD_LEFT);
        $num = $bban . '123500';
        $rem = 0;
        for ($i = 0, $n = strlen($num); $i < $n; $i++) $rem = ($rem * 10 + (int)$num[$i]) % 97;
        return 'CZ' . str_pad((string)(98 - $rem), 2, '0', STR_PAD_LEFT) . $bban;
    }

    public static function ascii(string $t): string
    {
        $tr = class_exists(\Transliterator::class) ? \Transliterator::create('Any-Latin; Latin-ASCII') : null;
        $t = $tr ? (string)$tr->transliterate($t) : (string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t);
        return trim((string)preg_replace('/[^\x20-\x7E]|\*/', ' ', $t));
    }

    /** Variabilní symbol: VS přihlášky, jinak předčíslí + pořadí přihlášky (4 místa). */
    public static function vs(array $f, ?string $own, int $seq): string
    {
        return $own !== null && $own !== '' ? $own : $f['vs_prefix'] . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
    }

    /** QR Platba (SPD 1.0). */
    public static function spd(string $iban, float $amount, string $vs, string $msg, string $recipient = '', string $due = ''): string
    {
        $p = ['SPD*1.0', 'ACC:' . $iban, 'AM:' . number_format($amount, 2, '.', ''), 'CC:CZK', 'X-VS:' . $vs, 'MSG:' . substr(self::ascii($msg), 0, 60)];
        if ($recipient !== '') $p[] = 'RN:' . substr(self::ascii($recipient), 0, 35);
        if ($due !== '') $p[] = 'DT:' . str_replace('-', '', $due);
        return implode('*', $p);
    }

    /** SEPA QR (EPC069-12) pro platbu v eurech; VS je ve zprávě. */
    public static function epc(string $iban, float $amount, string $bic, string $name, string $text): string
    {
        $name = mb_substr(trim($name) !== '' ? trim($name) : 'Startovne', 0, 70);
        return implode("\n", ['BCD', '002', '1', 'SCT', $bic, $name, $iban, 'EUR' . number_format($amount, 2, '.', ''), '', '', mb_substr(self::ascii($text), 0, 140), '']);
    }

    /** Platební údaje s QR; null = účet není vyplněný. */
    public static function payInfo(array $f, float $amount, string $vs, string $who = '', string $cur = 'CZK'): ?array
    {
        if ($cur === 'EUR' && !empty($f['eur']['on'])) {
            $iban = ($f['eur']['account'] ?? '') ?: ($f['iban_intl'] ?: self::iban($f['account']));
            if ($iban === '') return null;
            $msg = trim('VS ' . $vs . ' ' . $f['msg'] . ($who !== '' ? ' ' . $who : ''));
            $name = $f['recipient'] ?: (string)(Config::get('org', [])['name'] ?? '');
            $bic = ($f['eur']['swift'] ?? '') ?: $f['swift'];
            return ['cur' => 'EUR', 'kind' => 'epc', 'account' => trim(chunk_split($iban, 4, ' ')), 'iban' => $iban, 'swift' => $bic, 'recipient' => $name,
                'amount' => self::num($amount), 'vs' => $vs, 'msg' => $msg, 'due' => $f['due'], 'qr' => $amount > 0 ? self::epc($iban, $amount, $bic, $name, $msg) : ''];
        }
        $iban = self::iban($f['account']);
        if ($iban === '') return null;
        $msg = trim($f['msg'] . ($who !== '' ? ' ' . $who : ''));
        return ['cur' => 'CZK', 'kind' => 'spd', 'account' => $f['account'], 'iban' => $f['iban_intl'] ?: $iban, 'swift' => $f['swift'], 'recipient' => $f['recipient'],
            'amount' => self::num($amount), 'vs' => $vs, 'msg' => $msg, 'due' => $f['due'], 'qr' => $amount > 0 ? self::spd($iban, $amount, $vs, $msg, $f['recipient'], $f['due']) : ''];
    }

    /** Kontrola a uložení nastavení startovného (z administrace). */
    public static function validate(array $cur, array $in, array $codes): array
    {
        $f = self::settings(['fees' => $cur]);
        $err = fn(string $field, string $key, array $p = []) => new ApiError('VALIDATION', I18n::t($key, $p), [$field => I18n::t($key, $p)]);
        $tiers = array_values(array_filter(array_map('trim', $in['tiers']), 'strlen'));
        foreach ($tiers as $i => $x) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $x)) throw $err('tiers', 'fee.tier_bad');
            if ($i > 0 && $x <= $tiers[$i - 1]) throw $err('tiers', 'fee.tier_order');
        }
        $f['tiers'] = $tiers;
        $f['subs'] = array_values(array_intersect(self::SUBS, $in['subs']));
        $groups = array_merge(self::GROUPS, $f['subs']);
        $f['per'] = [];
        foreach ($in['per'] as $g) if (in_array($g, $groups, true)) $f['per'][$g] = 'disc';
        $table = self::table((array)$in['table'], $groups, $f['per'], count($tiers), $err);
        $f['table'] = $table;
        foreach (['member', 'onsite'] as $k) $f[$k] = self::num(max(0, (float)$in[$k]));
        $f['default_pay'] = $in['default_pay'] === 'online' ? 'online' : 'cash';
        foreach (['recipient', 'msg', 'account', 'due'] as $k) $f[$k] = trim($in[$k]);
        if ($f['account'] !== '' && self::iban($f['account']) === '') throw $err('account', 'fee.account_bad');
        if ($f['due'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['due'])) throw $err('due', 'fee.tier_bad');
        $vp = trim($in['vs_prefix']);
        if ($vp !== '' && !preg_match('/^\d{1,5}$/', $vp)) throw $err('vs_prefix', 'fee.vs_bad');
        $f['vs_prefix'] = $vp;
        $sw = strtoupper((string)preg_replace('/\s/', '', $in['swift']));
        if ($sw !== '' && !preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $sw)) throw $err('swift', 'fee.swift_bad');
        $f['swift'] = $sw;
        $ib = strtoupper((string)preg_replace('/\s/', '', $in['iban_intl']));
        if ($ib !== '' && !preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{8,30}$/', $ib)) throw $err('iban_intl', 'fee.iban_bad');
        $f['iban_intl'] = $ib !== '' ? $ib : self::iban($f['account']);
        // 2.9.53: startovné i v eurech (jako 0.21.17.8) – vlastní ceník, sleva a příplatek v €, IBAN a BIC pro platby v eurech
        if (isset($in['eur']) && is_array($in['eur'])) {
            $e = $in['eur'];
            $eur = ['on' => !empty($e['on']), 'table' => self::table((array)($e['table'] ?? []), $groups, $f['per'], count($tiers), $err, 'eur_table'),
                'member' => self::num(max(0, (float)($e['member'] ?? 0))), 'onsite' => self::num(max(0, (float)($e['onsite'] ?? 0)))];
            $ei = strtoupper((string)preg_replace('/\s/', '', (string)($e['account'] ?? '')));
            if ($ei !== '' && !preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{8,30}$/', $ei)) throw $err('eur_account', 'fee.iban_bad');
            $es = strtoupper((string)preg_replace('/\s/', '', (string)($e['swift'] ?? '')));
            if ($es !== '' && !preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $es)) throw $err('eur_swift', 'fee.swift_bad');
            $f['eur'] = $eur + ['account' => $ei, 'swift' => $es];
        }
        return $f;
    }

    /** Ceník z formuláře: skupina → počet dnů → ceny po termínech (prázdné = null). */
    private static function table(array $in, array $groups, array $per, int $nTiers, \Closure $err, string $field = 'table'): array
    {
        $table = [];
        foreach ($in as $g => $byDays) {
            if (!in_array($g, $groups, true) || !is_array($byDays)) continue;
            foreach ($byDays as $days => $vals) {
                $days = (int)$days;
                if ($days < 1 || $days > 7 || ($days > 1 && isset($per[$g])) || !is_array($vals)) continue;
                $row = [];
                foreach (array_slice(array_values($vals), 0, 1 + $nTiers) as $v) {
                    $v = trim(str_replace([' ', ','], ['', '.'], (string)$v));
                    if ($v === '') { $row[] = null; continue; }
                    if (!is_numeric($v) || (float)$v < 0) throw $err($field, 'fee.amount_bad', ['g' => $g]);
                    $row[] = self::num((float)$v);
                }
                if (array_filter($row, fn($x) => $x !== null)) $table[$g][(string)$days] = $row;
            }
        }
        return $table;
    }

    /** Je zapnutá druhá měna (€)? */
    public static function eurOn(array $f): bool { return !empty($f['eur']['on']); }

    /** Měna přihlášky: EUR jen při zapnuté druhé měně. */
    public static function curOf(?string $cur, array $f): string { return $cur === 'EUR' && self::eurOn($f) ? 'EUR' : 'CZK'; }

    /** Jde zaplatit převodem v dané měně? */
    public static function canPay(array $f, string $cur = 'CZK'): bool
    {
        if ($cur === 'EUR' && self::eurOn($f)) return ($f['eur']['account'] ?? '') !== '' || $f['iban_intl'] !== '' || self::iban($f['account']) !== '';
        return self::iban($f['account']) !== '';
    }
}
