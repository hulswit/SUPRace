<?php
declare(strict_types=1);

// 2.8.4: hlavní adresa = veřejný web (kalendář federace, ?z=<slug> web závodu); administrace je na /administrace.
// Před instalací vede hlavní adresa rovnou do administrace (instalace).
require_once dirname(__DIR__) . '/app/bootstrap.php';
if (!\Sup\Core\Config::installed()) {
    header('Location: administrace', true, 302);
    exit;
}
require __DIR__ . '/zavod.php';
