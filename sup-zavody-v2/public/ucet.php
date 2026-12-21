<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
// 2.9.1: účet závodníka – ucet.php#/ (přehled), #/prihlaseni, #/novy, #/odkaz/<t>, #/heslo/<t>, #/overit/<t>, #/email/<t>
\Sup\Core\Page::render('web', 'Účet závodníka', ['acct' => true]);
