<?php
declare(strict_types=1);

/**
 * Video z cílové kamery (2.9.16): video.php?race=<id>&id=<klip>[&dl=1]. Jen pořadatel / rozhodčí závodu a PIN časomíry toho závodu.
 * Podporuje HTTP Range (posun ve videu a přehrávání po částech). Soubory leží mimo web (DATA_DIR/video/<závod>/).
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Domain\Camera;

if (!Config::installed()) { http_response_code(404); exit; }
Db::migrate();
if (isset($_GET['k'])) {
    // 2.9.18: video závodníka přes podepsaný odkaz (zaznam.php) – bez přihlášení, jen pás foto finiše ne
    $rc = Camera::racerCheck($_GET);
    if (!$rc || isset($_GET['pf'])) { http_response_code(404); exit; }
    $rid = (string)$rc[2]['id']; $id = (int)$rc[0]['id'];
} else {
    $rid = (string)($_GET['race'] ?? '');
    $id = (int)($_GET['id'] ?? 0);
    if (!\Sup\Core\Ulid::valid($rid) || $id < 1) { http_response_code(404); exit; }
    $s = Auth::session();
    $ok = $s && ($s['kind'] === 'pin' ? ($s['race_id'] ?? '') === $rid : Auth::canRace($rid));
    if (!$ok) { http_response_code(403); exit; }
}
if (($_GET['pf'] ?? '') === '1') {   // 2.9.17: pás foto finiše
    $pf = Camera::stripFile($rid, $id);
    if (!$pf) { http_response_code(404); exit; }
    header('Content-Type: ' . $pf[1]);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=86400');
    header('Content-Length: ' . filesize($pf[0]));
    readfile($pf[0]);
    exit;
}
$f = Camera::file($rid, $id);
if (!$f) { http_response_code(404); exit; }
[$row, $path] = $f;
$size = filesize($path);
$fx = Camera::ext((string)$row['mime']) ?? 'mp4';
$mime = (string)array_search($fx, Camera::MIMES, true);
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=3600');
if (($_GET['dl'] ?? '') === '1') header('Content-Disposition: attachment; filename="video-' . date('His', intdiv((int)($row['trig_at'] ?? $row['started_at']), 1000)) . '-' . $id . '.' . $fx . '"');
$start = 0; $end = $size - 1;
if (preg_match('/^bytes=(\d*)-(\d*)$/', (string)($_SERVER['HTTP_RANGE'] ?? ''), $m)) {
    if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int)$m[2]); }
    else { $start = (int)$m[1]; if ($m[2] !== '') $end = min($end, (int)$m[2]); }
    if ($start > $end || $start >= $size) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
header('Content-Length: ' . ($end - $start + 1));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;
$fh = fopen($path, 'rb');
fseek($fh, $start);
$left = $end - $start + 1;
while ($left > 0 && !feof($fh)) {
    $buf = fread($fh, (int)min(1 << 20, $left));
    if ($buf === false || $buf === '') break;
    echo $buf;
    $left -= strlen($buf);
    @flush();
}
fclose($fh);
