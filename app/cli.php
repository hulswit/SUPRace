<?php
/**
 * Příkazová řádka (cron hostingu, nouzové zásahy):
 *   php app/cli.php cron [daily]     plánované úlohy (doporučeno 1× za hodinu; „daily“ vynutí denní úlohy)
 *   php app/cli.php backup           ruční záloha databáze
 *   php app/cli.php maintenance off  vypnout údržbu
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/bootstrap.php';

use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\Maintenance;
use Sup\Ops\Backup;
use Sup\Ops\Cron;

$cmd = $argv[1] ?? '';
if (!Config::installed()) { fwrite(STDERR, "Aplikace není nainstalovaná.\n"); exit(1); }
switch ($cmd) {
    case 'cron':
        Db::migrate();
        $r = Cron::run('cli', ($argv[2] ?? '') === 'daily' ? true : null);
        if ($r['skipped'] !== '') { echo "Vynecháno: {$r['skipped']}\n"; exit(0); }
        echo ($r['ok'] ? 'OK' : 'CHYBA') . ($r['daily'] ? ' (včetně denních úloh)' : '') . "\n";
        foreach ($r['report'] as $k => $x) echo ($x['ok'] ? '  ✓ ' : '  ✗ ') . $k . ': ' . $x['msg'] . "\n";
        exit($r['ok'] ? 0 : 1);
    case 'backup':
        $b = Backup::create('rucni');
        echo $b['name'] . ' (' . round($b['size'] / 1024) . " kB)\n";
        exit(0);
    case 'maintenance':
        if (($argv[2] ?? '') !== 'off') break;
        Maintenance::set(false);
        echo "Údržba vypnuta.\n";
        exit(0);
}
fwrite(STDERR, "Použití: php app/cli.php cron [daily] | backup | maintenance off\n");
exit(2);
