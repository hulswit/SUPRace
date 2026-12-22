<?php
/**
 * Čas serveru pro přesnou synchronizaci hodin časomíry (2.9.19): {"t": ms}. Bez databáze a přihlášení, co nejrychlejší odpověď –
 * telefon si pošle sérii dotazů a vezme ty s nejkratší odezvou (chyba ≤ polovina odezvy). Neobsahuje žádné údaje.
 */
header('Content-Type: application/json');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
echo '{"t":' . (int)floor(microtime(true) * 1000) . '}';
