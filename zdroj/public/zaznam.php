<?php
declare(strict_types=1);

/**
 * Video z cíle pro závodníka (2.9.18, jako 0.21.43): zaznam.php?v=<klip>&e=<přihláška>&d=<disciplína>&t=a|p&k=<podpis>.
 * Odkaz dává účet závodníka (Moje závody, t=a) a veřejné výsledky (jen se souhlasem se zveřejněním jména, t=p).
 * Video je čisté; přehrávač přes něj kreslí štítek závodníka (číslo, jméno, klub, stát) a čas na trati od startu vlny.
 * Ročník, kontakty ani poznámky se sem nedostanou.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\Page;
use Sup\Domain\Camera;

header('X-Robots-Tag: noindex');
header('Cache-Control: private, no-cache');
if (!Config::installed()) { http_response_code(503); exit; }
Db::migrate();
$ok = Camera::racerCheck($_GET);
if (!$ok) { Page::render('web', 'Video z cíle', ['clip' => null]); exit; }
[$c, $e, $race, $link] = $ok;
$p = Db::one('SELECT p.first_name, p.last_name, p.nation, cl.name AS club, c.name AS cat, re.name AS disc FROM entries e JOIN persons p ON p.id = e.person_id
    LEFT JOIN clubs cl ON cl.id = p.club_id LEFT JOIN categories c ON c.id = e.category_id LEFT JOIN race_events re ON re.race_id = e.race_id AND re.code = ?
    WHERE e.id = ?', [$_GET['d'], $e['id']]) ?? [];
$full = Camera::get((string)$race['id'], (int)$c['id']);
$q = array_intersect_key($_GET, array_flip(['v', 'e', 'd', 't', 'k']));
Page::render('web', 'Video z cíle – ' . trim(($p['last_name'] ?? '') . ' ' . ($p['first_name'] ?? '')), ['clip' => [
    'src' => 'video.php?' . http_build_query($q), 'dl' => 'video.php?' . http_build_query($q + ['dl' => 1]),
    'clip' => ['started_at' => $full['started_at'], 'ended_at' => $full['ended_at'], 'fps' => $full['fps'], 'frames' => $full['frames'], 'vt' => $full['vt'], 'trig_at' => $full['trig_at'], 'ext' => $full['ext'] ? ['slow' => $full['ext']['slow']] : null],
    'racer' => ['bib' => $e['bib'] === null ? null : (int)$e['bib'], 'name' => trim(($p['last_name'] ?? '') . ' ' . ($p['first_name'] ?? '')), 'club' => (string)($p['club'] ?? ''),
        'nat' => strtoupper((string)($p['nation'] ?? '')), 'cat' => (string)($p['cat'] ?? ''), 'disc' => (string)($p['disc'] ?? $_GET['d'])],
    'start' => $link['start'], 'fin' => $link['fin'],
    'race' => ['name' => $race['name'], 'slug' => $race['slug'], 'date' => $race['date_from']],
]]);
