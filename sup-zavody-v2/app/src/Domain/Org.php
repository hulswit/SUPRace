<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Core\Config;

/** Organizace: název, barva hlavičky a barva zvýraznění (2.8.0, jako 0.21) (z ní se dopočítá barva textu podle kontrastu), jazyky veřejného webu. */
final class Org
{
    /** Výchozí barvy jako 0.21: černá hlavička, světle modré zvýraznění. */
    public const COLOR = '#000000';
    public const ACCENT = '#8ad8ff';

    public static function public(): array
    {
        $o = Config::get('org', []) + ['name' => 'SUP', 'color' => self::COLOR, 'accent' => self::ACCENT, 'langs' => ['cs', 'en']];
        return ['name' => $o['name'], 'color' => $o['color'], 'ink' => self::inkOn($o['color']), 'accent' => $o['accent'], 'langs' => $o['langs']];
    }

    /** Černá nebo bílá – podle toho, co má s barvou pozadí větší kontrast (WCAG). Stejný výpočet je v web/shared/color.ts. */
    public static function inkOn(string $hex): string
    {
        if (!preg_match('/^#?([0-9a-f]{6})$/i', $hex, $m)) return '#000000';
        $l = self::lum($m[1]);
        return (1.05 / ($l + 0.05)) >= (($l + 0.05) / 0.05) ? '#ffffff' : '#111111';
    }

    public static function lum(string $hex6): float
    {
        $c = array_map(function ($i) use ($hex6) {
            $v = hexdec(substr($hex6, $i, 2)) / 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, [0, 2, 4]);
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }
}
