<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Domain\Org;

return [
    'Logo (2.9.12): nahrání PNG/SVG, odmítnutí nebezpečného SVG, adresa ve veřejných datech, odebrání a záznam změn' => function () {
        uc_setup();
        $png = 'data:image/png;base64,' . base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        Kernel::call('orgLogo', ['data' => $png]);
        $u = Org::logoUrl();
        T::ok(str_starts_with($u, 'logo.php?v='), $u);
        T::ok(is_file(Org::logoPath()) && str_ends_with(Org::logoPath(), '.png'), Org::logoPath());
        T::eq($u, Org::public()['logo']);
        Kernel::call('orgSave', ['name' => 'Klub s logem', 'color' => '#003366', 'accent' => '#ffcc00', 'langs' => ['cs']]);
        T::eq($u, Org::logoUrl(), 'uložení organizace logo zachová');
        foreach (['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', '<svg onload="x()"/>', '<svg><a href="javascript:x()"/></svg>',
            '<!DOCTYPE s [<!ENTITY x "y">]><svg/>', '<svg><foreignObject/></svg>', '<svg><image href="https://evil.example/x.png"/></svg>'] as $bad) {
            T::eq('org.logo_svg', Org::saveLogo('data:image/svg+xml;base64,' . base64_encode($bad)), $bad);
        }
        T::eq('org.logo_type', Org::saveLogo('data:text/html;base64,' . base64_encode('<b>x</b>')));
        T::eq('org.logo_bad', Org::saveLogo('nesmysl'));
        T::eq('', Org::saveLogo('data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="#036"/></svg>')));
        T::ok(str_ends_with(Org::logoPath(), '.svg') && !is_file(dirname(Org::logoPath()) . '/logo.png'), 'staré logo smazáno');
        Kernel::call('orgLogoDelete', []);
        T::eq('', Org::logoUrl());
        $acts = array_column(Kernel::call('auditList', ['limit' => 50])['items'], 'label', 'action');
        T::ok(isset($acts['org.logo']), json_encode($acts, JSON_UNESCAPED_UNICODE));
    },
];
