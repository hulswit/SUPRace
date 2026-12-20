<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
// veřejný web: zavod.php = seznam závodů, zavod.php?z=<slug>[&tab=entries|heats|res|ld][&d=S][&lang=en][&embed=1][&print=results|start|medals]
$slug = preg_replace('/[^a-z0-9-]/', '', (string)($_GET['z'] ?? ''));
\Sup\Core\Page::render('web', $slug !== '' ? 'Závod' : 'Závody', ['slug' => $slug]);
