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
\Sup\Core\Page::render('admin', 'Administrace');
