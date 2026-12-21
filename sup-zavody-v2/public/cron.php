<?php
/**
 * Plánované úlohy přes adresu (pro hosting, který umí cron jen jako „otevřít URL“): cron.php?key=KLÍČ
 * Klíč je v administraci (Provoz → Plánované úlohy). Doporučeno 1× za hodinu; denní úlohy (záloha, seriály) se spustí 1× denně.
 * &daily=1 vynutí i denní úlohy.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Ops\Cron;

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('X-Content-Type-Options: nosniff');
if (!Config::installed()) { http_response_code(503); exit("Aplikace není nainstalovaná.\n"); }
if (!hash_equals(Cron::key(), (string)($_GET['key'] ?? ''))) { http_response_code(403); exit("Neplatný klíč.\n"); }
try {
    Db::migrate();
    $r = Cron::run('web', ($_GET['daily'] ?? '') === '1' ? true : null);
} catch (Throwable $e) {
    @file_put_contents(DATA_DIR . '/error.log', date('c') . ' cron.php: ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
    http_response_code(500);
    exit("Chyba – podrobnosti v Provoz → Chybový log.\n");
}
if ($r['skipped'] === 'running') exit("Úlohy už běží.\n");
if ($r['skipped'] === 'maintenance') { http_response_code(503); exit("Probíhá údržba – úlohy se nespouštějí.\n"); }
echo ($r['ok'] ? 'OK' : 'CHYBA') . ($r['daily'] ? ' (včetně denních úloh)' : '') . "\n";
foreach ($r['report'] as $k => $x) echo ($x['ok'] ? '  ✓ ' : '  ✗ ') . $k . ': ' . $x['msg'] . "\n";
