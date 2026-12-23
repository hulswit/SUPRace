<?php
declare(strict_types=1);

namespace Sup\Fed;

use Sup\Domain\Clubs;

/**
 * Rozpoznání údajů z tabulek výsledků (převzato z 0.21): disciplína, kategorie, pohlaví, státní příslušnost (třípísmenný kód ve stylu
 * olympijských zkratek – CZE, SVK, GER, NED, SUI…), rok narození z data, prohozené jméno a příjmení.
 */
final class Parse
{
    public const NAT_IOC = ['CZ' => 'CZE', 'SK' => 'SVK', 'DE' => 'GER', 'AT' => 'AUT', 'PL' => 'POL', 'HU' => 'HUN', 'GB' => 'GBR', 'US' => 'USA', 'FR' => 'FRA', 'IT' => 'ITA', 'ES' => 'ESP', 'NL' => 'NED', 'BE' => 'BEL', 'CH' => 'SUI', 'UA' => 'UKR', 'SI' => 'SLO', 'HR' => 'CRO', 'DK' => 'DEN', 'SE' => 'SWE', 'NO' => 'NOR', 'FI' => 'FIN', 'PT' => 'POR', 'IE' => 'IRL', 'LT' => 'LTU', 'LV' => 'LAT', 'EE' => 'EST', 'RO' => 'ROU', 'BG' => 'BUL', 'RS' => 'SRB', 'GR' => 'GRE', 'TR' => 'TUR', 'RU' => 'RUS', 'BY' => 'BLR', 'CA' => 'CAN', 'AU' => 'AUS', 'NZ' => 'NZL', 'ZA' => 'RSA', 'BR' => 'BRA', 'AR' => 'ARG', 'MX' => 'MEX', 'JP' => 'JPN', 'CN' => 'CHN', 'KR' => 'KOR', 'IL' => 'ISR', 'LU' => 'LUX', 'MT' => 'MLT', 'CY' => 'CYP', 'IS' => 'ISL', 'MC' => 'MON', 'LI' => 'LIE', 'BA' => 'BIH', 'ME' => 'MNE', 'MK' => 'MKD', 'AL' => 'ALB', 'MD' => 'MDA', 'GE' => 'GEO', 'AM' => 'ARM', 'AZ' => 'AZE', 'KZ' => 'KAZ', 'IN' => 'IND', 'TH' => 'THA', 'ID' => 'INA', 'PH' => 'PHI', 'MY' => 'MAS', 'SG' => 'SGP', 'VN' => 'VIE', 'EG' => 'EGY', 'MA' => 'MAR', 'TN' => 'TUN', 'CL' => 'CHI', 'CO' => 'COL', 'PE' => 'PER', 'VE' => 'VEN', 'UY' => 'URU', 'CR' => 'CRC', 'PR' => 'PUR', 'AD' => 'AND', 'SM' => 'SMR', 'XK' => 'KOS', 'HK' => 'HKG', 'TW' => 'TPE', 'AE' => 'UAE', 'QA' => 'QAT', 'SA' => 'KSA', 'IR' => 'IRI', 'DO' => 'DOM', 'CU' => 'CUB', 'JM' => 'JAM', 'PA' => 'PAN', 'EC' => 'ECU', 'BO' => 'BOL', 'PY' => 'PAR', 'UZ' => 'UZB', 'MN' => 'MGL', 'KE' => 'KEN', 'NG' => 'NGR', 'SN' => 'SEN', 'MU' => 'MRI', 'FJ' => 'FIJ', 'PF' => 'TAH', 'NC' => 'NCL', 'GU' => 'GUM', 'TT' => 'TTO', 'BB' => 'BAR', 'BS' => 'BAH', 'AW' => 'ARU', 'KY' => 'CAY', 'VG' => 'IVB', 'BM' => 'BER', 'DZ' => 'ALG', 'LB' => 'LBN', 'JO' => 'JOR', 'KW' => 'KUW'];
    public const NAT_ALPHA3 = ['DEU' => 'GER', 'NLD' => 'NED', 'CHE' => 'SUI', 'SVN' => 'SLO', 'HRV' => 'CRO', 'DNK' => 'DEN', 'PRT' => 'POR', 'LVA' => 'LAT', 'BGR' => 'BUL', 'GRC' => 'GRE', 'ZAF' => 'RSA', 'MCO' => 'MON', 'IDN' => 'INA', 'PHL' => 'PHI', 'MYS' => 'MAS', 'VNM' => 'VIE', 'CHL' => 'CHI', 'URY' => 'URU', 'CRI' => 'CRC', 'PRI' => 'PUR', 'TWN' => 'TPE', 'ARE' => 'UAE', 'SAU' => 'KSA', 'IRN' => 'IRI', 'PRY' => 'PAR', 'MNG' => 'MGL', 'NGA' => 'NGR', 'MUS' => 'MRI', 'FJI' => 'FIJ', 'PYF' => 'TAH', 'BRB' => 'BAR', 'BHS' => 'BAH', 'ABW' => 'ARU', 'CYM' => 'CAY', 'VGB' => 'IVB', 'BMU' => 'BER', 'DZA' => 'ALG', 'KWT' => 'KUW'];
    private const NAT_NAMES = [['/^(cesk|cr$|czech)/', 'CZ'], ['/^(slovens|slovak)/', 'SK'], ['/^(nemec|german)/', 'DE'], ['/^(rakous|austri)/', 'AT'],
        ['/^(pols|poland|polish)/', 'PL'], ['/^(madar|hungar)/', 'HU'], ['/^(velka britan|britsk|uk$|united kingdom|angli|england|brit)/', 'GB'],
        ['/^(usa|spojene staty|americk|united states)/', 'US'], ['/^(franci|francouz|france|french)/', 'FR'], ['/^(itali|ital)/', 'IT'],
        ['/^(spanel|spain|spanish)/', 'ES'], ['/^(nizozem|holand|netherland|dutch)/', 'NL'], ['/^(belgi)/', 'BE'], ['/^(svycar|switzerland|swiss)/', 'CH'],
        ['/^(ukrajin|ukrain)/', 'UA'], ['/^(slovin|sloveni)/', 'SI'], ['/^(chorvat|croati)/', 'HR'], ['/^(dans|denmark|danish)/', 'DK'],
        ['/^(svedsk|sweden|swedish)/', 'SE'], ['/^(nors|norway|norwegian)/', 'NO'], ['/^(fins|finland|finnish)/', 'FI'], ['/^(portugal)/', 'PT'],
        ['/^(irs|ireland|irish)/', 'IE'], ['/^(litev|lithuan)/', 'LT'], ['/^(lotys|latvi)/', 'LV'], ['/^(estons|estoni)/', 'EE'], ['/^(rumun|romani)/', 'RO'],
        ['/^(bulhar|bulgari)/', 'BG'], ['/^(srbs|serbi)/', 'RS'], ['/^(reck|greece|greek)/', 'GR'], ['/^(turec|turk)/', 'TR'], ['/^(rus|russia)/', 'RU'],
        ['/^(belorus|belarus)/', 'BY'], ['/^(kanad|canad)/', 'CA'], ['/^(austral)/', 'AU']];

    public static function norm(mixed $v): string { return Clubs::norm((string)($v ?? '')); }

    public static function gender(mixed $v): string
    {
        $s = self::norm($v);
        if (preg_match('/^(m|muz|male|man|men|chlapec|chlapci|muzi|boy|boys)$/', $s)) return 'M';
        if (preg_match('/^(z|f|zena|female|woman|women|divka|divky|zeny|girl|girls)$/', $s)) return 'F';
        return '';
    }

    public static function category(mixed $v): string
    {
        $s = self::norm($v);
        if (preg_match('/^para\s*sup$|^para$/', $s)) return 'ParaSup';
        if (preg_match('/^(deti|kids|children)$/', $s)) return 'Děti';
        if ($s === 'open') return 'Open';
        if ($s === 'sport') return 'Sport';
        return '';
    }

    public static function nat(mixed $v): string
    {
        $raw = trim((string)($v ?? ''));
        if ($raw === '' || $raw === '-') return $raw;
        $up = strtoupper($raw);
        if ($up === 'UK') return 'GBR';
        if (preg_match('/^[A-Z]{2}$/', $up)) return self::NAT_IOC[$up] ?? '';
        if (preg_match('/^[A-Z]{3}$/', $up)) return self::NAT_ALPHA3[$up] ?? (in_array($up, self::NAT_IOC, true) ? $up : '');
        $n = self::norm($raw);
        foreach (self::NAT_NAMES as [$re, $code]) if (preg_match($re, $n)) return self::NAT_IOC[$code] ?? '';
        return '';
    }

    public static function disc(string $t): string
    {
        $n = self::norm($t);
        if ($n === '') return '';
        if (isset(Source::DISCS[strtoupper($n)])) return strtoupper($n);
        $prone = (bool)preg_match('/^prone\b|^p(s|t|l)$/', $n);
        $rest = (string)preg_replace('/^p(?=(s|t|l)$)/', '', (string)preg_replace('/^prone\s*/', '', $n));
        $base = '';
        if (preg_match('/^(sprint|s)$/', $rest)) $base = 'S';
        elseif (preg_match('/^(technical race|technical|tech|t|tr)$/', $rest)) $base = 'T';
        elseif (preg_match('/^(long distance|long|ld|l|dlouha trat)$/', $rest)) $base = 'L';
        if ($base === '') return '';
        return $prone ? 'P' . $base : $base;
    }

    /** Rok narození z buňky (rok, datum, excelové číslo dne). */
    public static function year(string $v): string
    {
        $v = trim($v);
        if ($v === '') return '';
        if (preg_match('/^\d{4}$/', $v)) return $v;
        if (preg_match('/(\d{4})\s*$/', $v, $m) && preg_match('/^\d{1,2}\.\s*\d{1,2}\.\s*\d{4}$/', $v)) return $m[1];
        if (preg_match('/^(\d{4})-\d{1,2}-\d{1,2}/', $v, $m)) return $m[1];
        if (preg_match('/^\d{4,5}(\.\d+)?$/', $v) && (float)$v > 3000) return (new \DateTimeImmutable('1899-12-30'))->modify('+' . (int)$v . ' days')->format('Y');
        return $v;
    }

    private static ?array $stats = null;

    /** Četnost křestních jmen a příjmení v evidenci osob. */
    private static function stats(): array
    {
        if (self::$stats !== null) return self::$stats;
        $F = []; $L = [];
        foreach (\Sup\Core\Db::all('SELECT first_name, last_name FROM persons') as $p) {
            $f = explode(' ', self::norm($p['first_name']))[0] ?? '';
            $lp = explode(' ', self::norm($p['last_name'])); $l = (string)end($lp);
            if ($f !== '') $F[$f] = ($F[$f] ?? 0) + 1;
            if ($l !== '') $L[$l] = ($L[$l] ?? 0) + 1;
        }
        return self::$stats = [$F, $L];
    }

    /** Vypadá jméno jako prohozené (příjmení v poli Jméno)? Podle jmen v evidenci a koncovek příjmení. */
    public static function looksSwapped(string $first, string $last): bool
    {
        [$F, $L] = self::stats();
        $f = explode(' ', self::norm($first))[0] ?? '';
        $lp = explode(' ', self::norm($last));
        $l = (string)end($lp);
        if ($f === '' || $l === '' || $f === $l) return false;
        $fs = fn(string $t): int => min($F[$t] ?? 0, 3) - min($L[$t] ?? 0, 3);
        $ls = fn(string $t): int => (preg_match('/(ova|ska|cka|sky|cky|[^aeiouy]y)$/', $t) && strlen($t) >= 4 ? 2 : 0) + min($L[$t] ?? 0, 3) - min($F[$t] ?? 0, 3);
        return ($fs($l) + $ls($f)) - ($fs($f) + $ls($l)) >= 3;
    }
}
