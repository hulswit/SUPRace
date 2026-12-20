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

    /** @param string $head další značky do <head> (manifest PWA…), už escapované */
    public static function render(string $entry, string $title, array $boot = [], string $head = ''): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        // veřejný web závodu jde vložit do jiného webu (iframe, &embed=1); ostatní stránky jen do vlastního
        $frame = $entry === 'web' ? '*' : "'self'";
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; style-src 'self'; script-src 'self'; connect-src 'self'; frame-ancestors $frame; base-uri 'self'; form-action 'self'");
        $org = Config::installed() ? Org::public() : ['name' => 'SUP', 'color' => '#0e7490', 'ink' => '#ffffff', 'langs' => ['cs', 'en']];
        $boot += ['version' => APP_VERSION, 'entry' => $entry];
        $v = rawurlencode(APP_VERSION);
        $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $json = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        [$js, $css, $pre] = self::assets($entry);
        echo '<!doctype html><html lang="cs"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
            . '<meta name="theme-color" content="' . $e($org['color']) . '">'
            . '<title>' . $e($title . ' · ' . $org['name']) . '</title>'
            . implode('', array_map(fn($c) => '<link rel="stylesheet" href="assets/' . $e($c) . '?v=' . $v . '">', $css))
            . implode('', array_map(fn($c) => '<link rel="modulepreload" href="assets/' . $e($c) . '">', $pre))
            . $head
            . '</head><body>'
            . '<div id="app"></div>'
            . '<script type="application/json" id="boot">' . $json . '</script>'
            . '<script type="module" src="assets/' . $e($js) . '?v=' . $v . '"></script>'
            . '</body></html>';
    }
}
