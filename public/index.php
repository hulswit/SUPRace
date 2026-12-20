<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
// 2.0: administrace (instalace, přihlášení, organizace, uživatelé). Veřejný web přibude v etapě 2.5.
\Sup\Core\Page::render('admin', 'Administrace');
