<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
// veřejný web: zavod.php = kalendář federace (závody, ?serial=<slug> seriál, ?ranking=1 ranking),
// zavod.php?z=<slug>[&tab=entries|heats|res|ld][&d=S][&lang=en][&embed=1][&print=results|start|medals] = web závodu (závod mimo aplikaci = výsledky)
$slug = preg_replace('/[^a-z0-9-]/', '', (string)($_GET['z'] ?? ''));
$ext = false;
if ($slug !== '' && \Sup\Core\Config::installed()) {
    \Sup\Core\Db::migrate();
    $ext = (bool)\Sup\Core\Db::val('SELECT external FROM races WHERE slug = ?', [$slug]);
}
// 2.9.0: zavod.php?p=<profil> = veřejný profil závodníka, zavod.php?zavodnici=1 = hledání závodníků
$prof = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['p'] ?? '')));
\Sup\Core\Page::render('web', $prof !== '' ? 'Závodník' : ($slug !== '' ? 'Závod' : 'Závody'), ['slug' => $slug, 'ext' => $ext, 'p' => $prof]);
