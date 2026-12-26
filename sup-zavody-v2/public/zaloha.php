<?php
/** Stažení zálohy databáze (jen přihlášený správce): zaloha.php?f=NAZEV */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Ops\Backup;

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (!Config::installed()) { http_response_code(503); exit; }
$s = Auth::session();
if (!$s || $s['kind'] !== 'user' || !Auth::isAdmin()) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); exit("Zálohy smí stahovat jen správce.\n"); }
$name = (string)($_GET['f'] ?? '');
try { $path = str_starts_with($name, 'prenos-') ? \Sup\Ops\Transfer::path($name) : Backup::path($name); }   // 2.9.96: i soubor přenosu závodníků
catch (Throwable) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit("Záloha nebyla nalezena.\n"); }
Audit::log('backup.download', $name);
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . filesize($path));
readfile($path);
