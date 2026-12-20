<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
// veřejná přihláška na závod: prihlaska.php?z=<slug>[&lang=en]
$slug = preg_replace('/[^a-z0-9-]/', '', (string)($_GET['z'] ?? ''));
$org = \Sup\Core\Config::installed() ? \Sup\Domain\Org::public() : null;
\Sup\Core\Page::render('reg', 'Přihláška', ['slug' => $slug, 'org' => $org ? ['color' => $org['color']] : null]);
