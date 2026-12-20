<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
// mobilní časomíra (PWA): přihlášení PINem závodu nebo účtem pořadatele/rozhodčího; casomira.php[?race=<id>]
\Sup\Core\Page::render('timing', 'Časomíra', [],
    '<link rel="manifest" href="manifest.webmanifest"><link rel="icon" href="assets/icons/icon-192.png">'
    . '<link rel="apple-touch-icon" href="assets/icons/icon-192.png"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">');
