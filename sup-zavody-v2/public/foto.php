<?php
declare(strict_types=1);

/**
 * Fotka závodníka (2.9.1): foto.php?id=<id>[&s=1] (s = náhled). Jen se souhlasem se zveřejněním fotky,
 * jinak jen majiteli účtu závodníka a přihlášenému správci.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Domain\Photos;
use Sup\Domain\Racers;

$id = (string)($_GET['id'] ?? '');
if (!Config::installed() || !Photos::valid($id)) { http_response_code(404); exit; }
Db::migrate();
$p = Db::one('SELECT id, consent_photo FROM persons WHERE photo = ?', [$id]);
$ok = $p && (int)$p['consent_photo'] === 1;
$priv = false;
if ($p && !$ok) {
    $r = Racers::load();
    $ok = ($r && $r['account']['person_id'] === $p['id']) || Auth::isAdmin();
    $priv = true;
}
$file = $ok ? Photos::path($id, ($_GET['s'] ?? '') === '1') : null;
if (!$file) { http_response_code(404); exit; }
header('Content-Type: image/jpeg');
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($file));
// id fotky je náhodné a při změně fotky se mění – veřejnou fotku lze dlouho cachovat
header($priv ? 'Cache-Control: private, no-store' : 'Cache-Control: public, max-age=86400');
readfile($file);
