<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
// tabule pro televizi / projektor: tabule.php?z=<slug>&d=S|T|PS|PT|L|PL|R[&view=results][&s=10][&lang=en]
$slug = preg_replace('/[^a-z0-9-]/', '', (string)($_GET['z'] ?? ''));
\Sup\Core\Page::render('board', 'Tabule', ['slug' => $slug]);
