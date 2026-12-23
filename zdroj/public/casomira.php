<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
// mobilní časomíra (PWA): přihlášení PINem závodu nebo účtem pořadatele/rozhodčího; casomira.php[?race=<id>]
\Sup\Core\Page::render('timing', 'Časomíra', [],
    '<link rel="manifest" href="manifest.webmanifest?v=' . APP_VERSION . '"><link rel="icon" type="image/png" sizes="32x32" href="assets/icons/timing-32.png?v=' . APP_VERSION . '">'
    . '<link rel="icon" type="image/png" sizes="192x192" href="assets/icons/timing-192.png?v=' . APP_VERSION . '">'
    . '<link rel="apple-touch-icon" href="assets/icons/timing-apple-180.png?v=' . APP_VERSION . '"><meta name="apple-mobile-web-app-title" content="Časomíra">'
    . '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">');
