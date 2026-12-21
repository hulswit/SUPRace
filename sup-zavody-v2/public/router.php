<?php
/**
 * Směrování pro vestavěný server PHP (notebook, testy): php -S 0.0.0.0:8090 -t public public/router.php
 * Na hostingu totéž dělá public/.htaccess (/administrace → administrace.php).
 */
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if (preg_match('~^/administrace/?$~', $path)) {
    $_SERVER['SCRIPT_NAME'] = '/administrace.php';
    require __DIR__ . '/administrace.php';
    return true;
}
return false;
