<?php
declare(strict_types=1);

/**
 * Kalendář závodů pro odběr (iCalendar): ics.php = všechny zveřejněné závody, ics.php?z=slug = jeden závod.
 * Odběr: Google Kalendář → Další kalendáře → Přidat z adresy URL; Apple Kalendář → Soubor → Nový odběr kalendáře.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use Sup\Core\Config;
use Sup\Core\Db;

if (!Config::installed()) { http_response_code(503); exit; }
Db::migrate();
$slug = preg_replace('/[^a-z0-9-]/', '', (string)($_GET['z'] ?? ''));
$rows = $slug !== '' ? Db::all("SELECT * FROM races WHERE slug = ? AND status <> 'prep'", [$slug]) : Db::all("SELECT * FROM races WHERE status <> 'prep' ORDER BY date_from");
$org = (string)(Config::get('org', [])['name'] ?? 'SUP');
$host = preg_replace('/[^a-z0-9.:-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
$https = ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off';
$base = ($https ? 'https' : 'http') . '://' . $host . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/';
$esc = fn(string $s) => str_replace(["\\", ';', ',', "\r", "\n"], ['\\\\', '\\;', '\\,', '', '\\n'], $s);
$fold = function (string $line): string {
    $out = ''; $cur = '';
    foreach (mb_str_split($line) as $ch) { if (strlen($cur . $ch) > 74) { $out .= $cur . "\r\n "; $cur = ''; } $cur .= $ch; }
    return $out . $cur . "\r\n";
};
$ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//SUP zavody v2//CS\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n" . $fold('X-WR-CALNAME:' . $esc($org . ' – závody'));
foreach ($rows as $r) {
    $s = json_decode((string)$r['settings'], true) ?: [];
    $end = (new DateTimeImmutable($r['date_to'] ?: $r['date_from']))->modify('+1 day')->format('Ymd');
    $url = $r['external'] ? (string)($s['public_url'] ?? '') : $base . 'zavod.php?z=' . $r['slug'];
    $ics .= "BEGIN:VEVENT\r\n" . $fold('UID:' . $r['id'] . '@' . $host) . 'DTSTAMP:' . gmdate('Ymd\THis\Z', (int)$r['updated_at']) . "\r\n"
        . 'DTSTART;VALUE=DATE:' . str_replace('-', '', $r['date_from']) . "\r\nDTEND;VALUE=DATE:" . $end . "\r\n"
        . $fold('SUMMARY:' . $esc($r['name'])) . ($r['place'] ? $fold('LOCATION:' . $esc($r['place'])) : '') . ($url ? $fold('URL:' . $url) : '')
        . (($s['description'] ?? '') !== '' ? $fold('DESCRIPTION:' . $esc((string)$s['description'])) : '') . "END:VEVENT\r\n";
}
$ics .= "END:VCALENDAR\r\n";
header('Content-Type: text/calendar; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');
header('Content-Disposition: ' . ($slug !== '' ? 'attachment' : 'inline') . '; filename="' . ($slug !== '' ? $slug : 'zavody') . '.ics"');
echo $ics;
