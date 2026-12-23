<?php
declare(strict_types=1);

namespace Sup\Core;

use Sup\Domain\Org;

/** HTML obal jednostránkové aplikace (admin, časomíra, veřejný web…): sestavené assets/<entry>.js a .css z Vite. */
final class Page
{
    /** Soubory vstupu podle manifestu Vite: [js, css[], modulepreload[]] (bez manifestu výchozí názvy). */
    private static function assets(string $entry): array
    {
        $path = ROOT_DIR . '/public/assets/.vite/manifest.json';
        $m = is_file($path) ? (json_decode((string)file_get_contents($path), true) ?: []) : [];
        $key = "$entry/main.tsx";
        if (!isset($m[$key])) return ["$entry.js", ["$entry.css"], []];
        $css = []; $pre = []; $seen = [];
        $walk = function (string $k, bool $root) use (&$walk, &$css, &$pre, &$seen, $m) {
            if (isset($seen[$k]) || !isset($m[$k])) return;
            $seen[$k] = true;
            foreach ($m[$k]['imports'] ?? [] as $i) $walk($i, false);
            foreach ($m[$k]['css'] ?? [] as $c) $css[$c] = true;
            if (!$root) $pre[$m[$k]['file']] = true;
        };
        $walk($key, true);
        return [$m[$key]['file'], array_keys($css), array_keys($pre)];
    }

    /** Společná ikona veřejných stránek (jako administrace – pohár a pádlo). */
    public static function icons(): string
    {
        $v = rawurlencode(APP_VERSION);
        return '<link rel="icon" type="image/png" sizes="32x32" href="assets/icons/admin-32.png?v=' . $v . '">'
            . '<link rel="icon" type="image/png" sizes="192x192" href="assets/icons/admin-192.png?v=' . $v . '">'
            . '<link rel="apple-touch-icon" href="assets/icons/admin-apple-180.png?v=' . $v . '">';
    }

    /** @param string $head další značky do <head> (manifest PWA…), už escapované */
    public static function render(string $entry, string $title, array $boot = [], string $head = ''): void
    {
        $hd = fn(string $h) => headers_sent() ? null : header($h);
        $hd('Content-Type: text/html; charset=utf-8');
        $hd('X-Content-Type-Options: nosniff');
        $hd('Referrer-Policy: strict-origin-when-cross-origin');
        // veřejný web závodu jde vložit do jiného webu (iframe, &embed=1); ostatní stránky jen do vlastního
        $frame = $entry === 'web' && empty($boot['acct']) ? '*' : "'self'";   // účet závodníka (2.9.1) nejde vložit do cizího webu
        $hd("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; style-src 'self'; script-src 'self'; connect-src 'self'; frame-ancestors $frame; base-uri 'self'; form-action 'self'");
        $org = Config::installed() ? Org::public() : ['name' => 'SUP', 'color' => Org::COLOR, 'ink' => '#ffffff', 'accent' => Org::ACCENT, 'langs' => ['cs', 'en'], 'nat' => 'CZE'];
        // motiv zvolený v zařízení (cookie nastavuje přepínač motivu) – třída hned v HTML, aby stránka neproblikla
        $th = (string)($_COOKIE['sup2-theme'] ?? '');
        $cls = in_array($th, ['light', 'dark'], true) ? ' class="theme-' . $th . '"' : '';
        $boot += ['version' => APP_VERSION, 'entry' => $entry, 'org' => array_intersect_key($org, array_flip(['name', 'color', 'accent', 'logo', 'nat']))];
        $v = rawurlencode(APP_VERSION);
        $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $json = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        [$js, $css, $pre] = self::assets($entry);
        echo '<!doctype html><html lang="cs"' . $cls . '><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
            . '<meta name="theme-color" content="' . $e($org['color']) . '">'
            . '<title>' . $e($title . ' · ' . $org['name']) . '</title>'
            . implode('', array_map(fn($c) => '<link rel="stylesheet" href="assets/' . $e($c) . '?v=' . $v . '">', $css))
            . implode('', array_map(fn($c) => '<link rel="modulepreload" href="assets/' . $e($c) . '">', $pre))
            . $head
            // 2.9.43: stránky bez vlastní ikony (veřejný web, přihláška, tabule, účet, klub, video) mají jednu společnou ikonu SUP závodů
            . (str_contains($head, 'rel="icon"') ? '' : self::icons())
            . '</head><body>'
            . '<div id="app"></div>'
            . '<script type="application/json" id="boot">' . $json . '</script>'
            . '<script type="module" src="assets/' . $e($js) . '?v=' . $v . '"></script>'
            . '</body></html>';
    }
}
