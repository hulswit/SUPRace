<?php
/** Logo organizace (2.9.12, jako 0.21): soubor ze složky dat uploads/, nahraný v Nastavení. SVG bez skriptů (kontrola při nahrání + CSP). */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use Sup\Core\Config;
use Sup\Domain\Org;

$path = Config::installed() ? Org::logoPath() : '';
if ($path === '') { http_response_code(404); exit; }
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
header('Content-Type: ' . (Org::LOGO_TYPES[$ext] ?? 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:");
header('Cache-Control: public, max-age=31536000, immutable');
header('Content-Length: ' . filesize($path));
readfile($path);
