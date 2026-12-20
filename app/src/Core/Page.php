<?php
declare(strict_types=1);

namespace Sup\Core;

use Sup\Domain\Org;

/** HTML obal jednostránkové aplikace (admin, časomíra, veřejný web…): sestavené assets/<entry>.js a .css z Vite. */
final class Page
{
    public static function render(string $entry, string $title, array $boot = []): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; style-src 'self'; script-src 'self'; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
        $org = Config::installed() ? Org::public() : ['name' => 'SUP', 'color' => '#0e7490', 'ink' => '#ffffff', 'langs' => ['cs', 'en']];
        $boot += ['version' => APP_VERSION, 'entry' => $entry];
        $v = rawurlencode(APP_VERSION);
        $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $json = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        echo '<!doctype html><html lang="cs"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
            . '<meta name="theme-color" content="' . $e($org['color']) . '">'
            . '<title>' . $e($title . ' · ' . $org['name']) . '</title>'
            . '<link rel="stylesheet" href="assets/' . $e($entry) . '.css?v=' . $v . '">'
            . '</head><body>'
            . '<div id="app"></div>'
            . '<script type="application/json" id="boot">' . $json . '</script>'
            . '<script type="module" src="assets/' . $e($entry) . '.js?v=' . $v . '"></script>'
            . '</body></html>';
    }
}
