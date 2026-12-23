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
        return ['name' => $o['name'], 'color' => $o['color'], 'ink' => self::inkOn($o['color']), 'accent' => $o['accent'], 'langs' => $o['langs'], 'logo' => self::logoUrl($o), 'nat' => \Sup\Fed\People::nat()];   // 2.9.71: výchozí státní příslušnost
    }

    /** 2.9.12: logo organizace (jako 0.21) – soubor ve složce dat uploads/logo.<přípona>, adresa logo.php?v=<změna>. */
    public const LOGO_TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif', 'svg' => 'image/svg+xml'];

    public static function logoPath(?array $o = null): string
    {
        $o ??= Config::get('org', []);
        $f = basename((string)($o['logo'] ?? ''));
        return $f !== '' && is_file(DATA_DIR . '/uploads/' . $f) ? DATA_DIR . '/uploads/' . $f : '';
    }

    public static function logoUrl(?array $o = null): string
    {
        $p = self::logoPath($o);
        return $p === '' ? '' : 'logo.php?v=' . substr(md5((string)filemtime($p) . filesize($p)), 0, 8);
    }

    /** Uloží logo z data URL (PNG, JPG, WEBP, GIF, SVG bez skriptů; nejvýš 1 MB). @return string chybový klíč nebo '' */
    public static function saveLogo(string $dataUrl): string
    {
        if (!preg_match('~^data:([\w/+.-]+);base64,(.+)$~s', $dataUrl, $m)) return 'org.logo_bad';
        $bin = base64_decode($m[2], true);
        if ($bin === false || $bin === '') return 'org.logo_bad';
        if (strlen($bin) > 1024 * 1024) return 'org.logo_big';
        $head = ltrim(substr($bin, 0, 400));
        if (str_starts_with($head, '<') && stripos(substr($bin, 0, 4096), '<svg') !== false) {
            if (preg_match('/<script|<foreignObject|\son\w+\s*=|javascript:|<!ENTITY|xlink:href\s*=\s*["\'](?!#)|href\s*=\s*["\'](?!#)/i', $bin)) return 'org.logo_svg';
            $ext = 'svg';
        } else {
            $info = @getimagesizefromstring($bin);
            $ext = match ($info[2] ?? null) { IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif', default => null };
            if (!$ext) return 'org.logo_type';
        }
        $dir = DATA_DIR . '/uploads';
        if (!is_dir($dir) && !@mkdir($dir, 0770, true)) return 'org.logo_save';
        $o = Config::get('org', []);
        $name = 'logo.' . $ext;
        if (file_put_contents("$dir/$name.tmp", $bin) === false || !rename("$dir/$name.tmp", "$dir/$name")) return 'org.logo_save';
        $old = basename((string)($o['logo'] ?? ''));
        if ($old !== '' && $old !== $name) @unlink("$dir/$old");
        Config::set('org', ['logo' => $name] + $o);
        return '';
    }

    public static function deleteLogo(): void
    {
        $o = Config::get('org', []);
        $old = basename((string)($o['logo'] ?? ''));
        if ($old !== '') @unlink(DATA_DIR . '/uploads/' . $old);
        unset($o['logo']);
        Config::set('org', $o);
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
