<?php
declare(strict_types=1);

namespace Sup\Domain;

/**
 * Výchozí šablona závodu podle pravidel ČFSAS: disciplíny, kategorie (kategorie × pohlaví) a sady startovních čísel.
 * Nový závod i převod z 0.21 z ní zakládají řádky race_events, categories a start_groups; pořadatel je pak může upravit.
 */
final class Template
{
    /** kód => [kind, název, anglicky, pořadí] */
    public const EVENTS = [
        'S' => ['heats', 'Sprint', 'Sprint', 1],
        'T' => ['heats', 'Technical race', 'Technical race', 2],
        'L' => ['wave', 'Long distance', 'Long distance', 3],
        'PS' => ['heats', 'Prone Sprint', 'Prone Sprint', 4],
        'PT' => ['heats', 'Prone Technical', 'Prone Technical', 5],
        'PL' => ['wave', 'Prone Long', 'Prone Long', 6],
        'R' => ['relay', 'Štafeta', 'Relay', 7],
    ];
    public const PRONE = ['PS', 'PT', 'PL'];
    /** Dítě: nejvýš tolik let v roce závodu (Děti, náhrada kohokoli ve štafetě). */
    public const KIDS_MAX_AGE = 15;

    /** Sady čísel: název => [anglicky, barva, pořadí]. Děti a Open zvlášť podle pohlaví, Sport a ParaSup společně. */
    public const NUMBER_SETS = [
        'Děti – Dívky' => ['Kids – Girls', '#ffe5a0', 1],
        'Děti – Chlapci' => ['Kids – Boys', '#248a84', 2],
        'Open – Ženy' => ['Open – Women', '#8f4b88', 3],
        'Open – Muži' => ['Open – Men', '#bfe1f6', 4],
        'Sport' => ['Sport', '#578f78', 5],
        'ParaSup' => ['ParaSup', '#578f78', 6],
    ];

    /** Kategorie: [kód, pohlaví, název, anglicky, věk od, věk do, para, prone, sada čísel] (ženy před muži). */
    public const CATEGORIES = [
        ['Děti', 'F', 'Děti – Dívky', 'Kids – Girls', null, 15, 0, 0, 'Děti – Dívky'],
        ['Děti', 'M', 'Děti – Chlapci', 'Kids – Boys', null, 15, 0, 0, 'Děti – Chlapci'],
        ['Open', 'F', 'Open – Ženy', 'Open – Women', null, null, 0, 0, 'Open – Ženy'],
        ['Open', 'M', 'Open – Muži', 'Open – Men', null, null, 0, 0, 'Open – Muži'],
        ['Sport', 'F', 'Sport – Ženy', 'Sport – Women', null, null, 0, 0, 'Sport'],
        ['Sport', 'M', 'Sport – Muži', 'Sport – Men', null, null, 0, 0, 'Sport'],
        ['ParaSup', 'F', 'ParaSup – Ženy', 'ParaSup – Women', null, null, 1, 0, 'ParaSup'],
        ['ParaSup', 'M', 'ParaSup – Muži', 'ParaSup – Men', null, null, 1, 0, 'ParaSup'],
        ['Prone', 'F', 'Prone – Ženy', 'Prone – Women', null, null, 0, 1, null],
        ['Prone', 'M', 'Prone – Muži', 'Prone – Men', null, null, 0, 1, null],
    ];

    public const PD = ['PD1', 'PD2', 'PD3', 'PD4'];

    /** Název kategorie podle kódu a pohlaví (jako v 0.21: „Open – Muži“, „Děti – Dívky“). */
    public static function categoryName(string $code, string $gender): string
    {
        foreach (self::CATEGORIES as $c) if ($c[0] === $code && $c[1] === $gender) return $c[2];
        return '';
    }
}
