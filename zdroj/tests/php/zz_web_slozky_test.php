<?php
declare(strict_types=1);

return [
    'Složky webu (2.9.26): žádná složka ani soubor v public/ nesmí mít jméno, které kořenový .htaccess zakazuje (kořen webu na celé aplikaci → 403)' => function () {
        $ht = (string)file_get_contents(ROOT_DIR . '/.htaccess');
        T::ok((bool)preg_match('~RewriteRule \^\(([^)]+)\)\(/\|\$\) - \[F~', $ht, $m), 'pravidlo zákazu v kořenovém .htaccess');
        $re = '~^(' . $m[1] . ')$~';
        foreach (scandir(ROOT_DIR . '/public') as $f) {
            if ($f === '.' || $f === '..') continue;
            T::ok(!preg_match($re, $f), "public/$f by z webu vracelo 403");
        }
        T::ok(is_file(ROOT_DIR . '/public/stahnout/sup-fotofinis.apk'), 'aplikace pro Android je v public/stahnout/');
    },
    'Ikona (2.9.43): všechny veřejné stránky mají stejnou ikonu, administrace a časomíra svou' => function () {
        foreach (['web', 'reg', 'board'] as $entry) {
            ob_start();
            \Sup\Core\Page::render($entry, 'Test');
            $h = (string)ob_get_clean();
            T::ok(str_contains($h, 'assets/icons/admin-32.png') && str_contains($h, 'apple-touch-icon'), "ikona na stránce $entry");
            T::eq(2, substr_count($h, 'rel="icon"'), "jedna sada ikon ($entry)");
        }
        ob_start();
        \Sup\Core\Page::render('timing', 'T', [], '<link rel="icon" href="assets/icons/timing-32.png">');
        $h = (string)ob_get_clean();
        T::ok(!str_contains($h, 'admin-32.png'), 'vlastní ikona stránky se nepřepíše');
        T::ok(str_contains((string)file_get_contents(ROOT_DIR . '/public/aplikace.php'), 'assets/icons/admin-32.png'), 'stránka aplikace pro Android');
        T::ok(is_file(ROOT_DIR . '/public/favicon.ico'), 'favicon.ico');
    },
];
