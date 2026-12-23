<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
// 2.8.4: administrace (instalace, přihlášení, správa) na adrese /administrace; hlavní adresa je veřejný web.
// Adresa s lomítkem na konci by rozbila relativní odkazy (api.php, assets/) – přesměrovat bez něj.
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if (str_ends_with($path, '/administrace/')) {
    $q = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
    header('Location: ' . rtrim($path, '/') . ($q !== '' ? '?' . $q : ''), true, 301);
    exit;
}
// 2.8.8: instalovatelná aplikace (PWA) s vlastní ikonou – vedle časomíry jako samostatná aplikace
\Sup\Core\Page::render('admin', 'Administrace', [],
    '<link rel="manifest" href="administrace.webmanifest?v=' . APP_VERSION . '"><link rel="icon" type="image/png" sizes="32x32" href="assets/icons/admin-32.png?v=' . APP_VERSION . '">'
    . '<link rel="icon" type="image/png" sizes="192x192" href="assets/icons/admin-192.png?v=' . APP_VERSION . '">'
    . '<link rel="apple-touch-icon" href="assets/icons/admin-apple-180.png?v=' . APP_VERSION . '"><meta name="apple-mobile-web-app-title" content="SUP závody">'
    . '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">');
