<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
// 2.9.2: odkaz pro klub od pořadatele (bez účtu) – klub.php?k=<token> (stejná adresa jako v 0.21)
$k = preg_replace('/[^a-f0-9]/', '', strtolower((string)($_GET['k'] ?? '')));
\Sup\Core\Page::render('web', 'Klub', ['acct' => true, 'clubk' => $k]);
