<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Domain\Fees;
use Sup\Domain\PrivacyPolicy;

function pr_race(array $fees = [], array $reg = []): array
{
    $r = Kernel::call('raceCreate', ['name' => 'Letní závod', 'date_from' => '2030-07-10', 'date_to' => '2030-07-11', 'status' => 'reg', 'events' => ['S', 'T', 'L', 'PT']]);
    Kernel::call('raceRegSave', $reg + [
        'race_id' => $r['id'], 'reg_online' => true, 'reg_until' => '', 'consent_required' => true, 'privacy_text' => 'Zásady', 'gdpr' => ['org' => 'Klub'],
        'disc_days' => [['code' => 'S', 'day' => 1], ['code' => 'T', 'day' => 1], ['code' => 'L', 'day' => 2], ['code' => 'PT', 'day' => 2]],
        'fees' => $fees + ['table' => ['Open' => ['1' => [400], '2' => [600]], 'Děti' => ['1' => [200], '2' => [300]], 'Junior' => ['1' => [300], '2' => [500]]],
            'tiers' => [], 'subs' => ['Junior'], 'per' => [], 'member' => 100, 'onsite' => 100, 'default_pay' => 'online',
            'account' => '19-2000145399/0800', 'iban_intl' => '', 'swift' => '', 'recipient' => 'SUP klub', 'msg' => 'Startovne', 'vs_prefix' => '327', 'due' => ''],
    ]);
    return $r;
}
function pr_entry(array $over = []): array
{
    return array_replace(['first_name' => 'Jana', 'last_name' => 'Nová', 'gender' => 'F', 'birth_year' => 1990, 'email' => 'jana@example.cz', 'category' => 'Open',
        'events' => ['S', 'L'], 'consent_gdpr' => true, 'consent_publish' => true], $over);
}
function pr_cfg(array $f, array $over = []): array
{
    return array_replace(Fees::settings(['fees' => $f]) + ['dayOf' => ['S' => 1, 'T' => 1, 'L' => 2], 'nDays' => 2, 'eventStart' => strtotime('2027-06-19'), 'year' => 2027], $over);
}
function pr_e(array $over = []): array
{
    return $over + ['code' => 'Open', 'birth_year' => 1990, 'events' => ['S', 'L'], 'member_no' => '', 'discount' => '', 'pay_method' => '', 'currency' => 'CZK', 'source' => 'web', 'created_at' => strtotime('2027-03-01')];
}

return [
    'Startovné: dny, termíny, na místě, člen, sleva, osvobozen, za disciplínu, Junior, chybějící cena' => function () {
        $c = pr_cfg(['table' => ['Open' => ['1' => [400, 300], '2' => [600, null]], 'Junior' => ['1' => [250]], 'Sport' => ['1' => [150]]],
            'tiers' => ['2027-03-31'], 'subs' => ['Junior'], 'per' => ['Sport' => 'disc'], 'member' => 50, 'onsite' => 100]);
        T::eq(600, Fees::of(pr_e(), $c)['amount'], '2 dny, 1. termín prázdný → cena dalšího termínu (základní)');
        T::eq(300, Fees::of(pr_e(['events' => ['S', 'T']]), $c)['amount'], '1 den, 1. termín');
        T::eq(400, Fees::of(pr_e(['events' => ['S'], 'created_at' => strtotime('2027-05-01')]), $c)['amount'], 'po termínu základní');
        T::eq(500, Fees::of(pr_e(['events' => ['S'], 'source' => 'admin', 'created_at' => strtotime('2027-06-19 08:00')]), $c)['amount'], 'na místě + 100');
        T::eq(250, Fees::of(pr_e(['events' => ['S'], 'member_no' => '123']), $c)['amount'], 'člen −50');
        T::eq(240, Fees::of(pr_e(['events' => ['S'], 'discount' => '20 %']), $c)['amount']);
        T::eq(0, Fees::of(pr_e(['discount' => Fees::EXEMPT]), $c)['amount']);
        T::eq(450, Fees::of(pr_e(['code' => 'Sport', 'events' => ['S', 'T', 'L']]), $c)['amount'], 'za disciplínu 3 × 150');
        $j = Fees::of(pr_e(['birth_year' => 2010, 'events' => ['S']]), $c);
        T::eq(['Junior', 250], [$j['group'], $j['amount']]);
        T::eq(true, Fees::of(pr_e(['code' => 'Děti']), $c)['missing']);
        T::eq('Open, 2 dny, 1. termín (do 31. 3.): 600 Kč', Fees::explain(Fees::of(pr_e(), $c)));
        T::eq('Open, 1 den: 400 Kč − 50 Kč člen → 350 Kč', Fees::explain(Fees::of(pr_e(['events' => ['S'], 'member_no' => '1', 'created_at' => strtotime('2027-05-01')]), $c)));
    },
    'IBAN, VS, QR Platba' => function () {
        T::eq('CZ6508000000192000145399', Fees::iban('19-2000145399/0800'));
        T::eq('', Fees::iban('123'));
        T::eq('3270042', Fees::vs(['vs_prefix' => '327'], null, 42));
        T::eq('999', Fees::vs(['vs_prefix' => '327'], '999', 42));
        T::eq('SPD*1.0*ACC:CZ6508000000192000145399*AM:450.00*CC:CZK*X-VS:3270001*MSG:Startovne Novak Jan*RN:SUP klub', Fees::spd('CZ6508000000192000145399', 450, '3270001', 'Startovné Novák Jan', 'SUP klub'));
        T::eq('osvobozen', Fees::normDiscount('zdarma'));
        T::eq('20 %', Fees::normDiscount('20%'));
        T::err('VALIDATION', fn() => Fees::normDiscount('hodně'));
    },
    'Nastavení: neplatný účet, termíny po sobě' => function () {
        T::fresh();
        $r = Kernel::call('raceCreate', ['name' => 'X závod', 'date_from' => '2099-07-10', 'status' => 'reg', 'events' => ['S']]);
        $base = ['race_id' => $r['id'], 'reg_online' => true, 'consent_required' => false, 'gdpr' => [], 'disc_days' => [],
            'fees' => ['table' => [], 'tiers' => [], 'subs' => [], 'per' => [], 'member' => 0, 'onsite' => 0, 'default_pay' => 'cash', 'account' => '', 'iban_intl' => '', 'swift' => '', 'recipient' => '', 'msg' => '', 'vs_prefix' => '', 'due' => '']];
        T::err('VALIDATION', fn() => Kernel::call('raceRegSave', array_replace_recursive($base, ['fees' => ['account' => '12345']])));
        T::err('VALIDATION', fn() => Kernel::call('raceRegSave', array_replace_recursive($base, ['fees' => ['tiers' => ['2099-05-01', '2099-04-01']]])));
        T::err('VALIDATION', fn() => Kernel::call('raceRegSave', array_replace_recursive($base, ['fees' => ['table' => ['Open' => ['1' => ['abc']]]]])));
        $s = Kernel::call('raceRegSave', array_replace_recursive($base, ['fees' => ['account' => '2603425795/2010', 'table' => ['Open' => ['1' => ['450'], '9' => ['1']], 'Neznámá' => ['1' => [5]]]]]));
        T::eq(['Open' => ['1' => [450]]], $s['fees']['table']);
        T::eq(Fees::iban('2603425795/2010'), $s['fees']['iban_intl']);
    },
    'Veřejná přihláška: nová osoba, startovné, QR, souhlasy' => function () {
        T::fresh();
        $r = pr_race();
        $info = Kernel::call('regInfo', ['slug' => $r['slug']]);
        T::eq(true, $info['open']);
        T::eq(['S', 'T', 'L', 'PT'], array_column($info['events'], 'code'));
        T::eq(8, count($info['categories']), 'bez prone kategorií');
        $_COOKIE = []; \Sup\Core\Auth::reset();   // anonymní návštěvník
        $q = Kernel::call('regQuote', ['slug' => $r['slug'], 'category' => 'Open', 'birth_year' => 1990, 'events' => ['S', 'L']]);
        T::eq(600, $q['amount']);
        $res = Kernel::call('regSubmit', ['slug' => $r['slug'], 'entry' => pr_entry(['club' => 'Kotva Braník'])]);
        T::eq(false, $res['updated']);
        T::eq(600, $res['fee']['amount']);
        T::eq('3270001', $res['pay']['vs']);
        T::ok(str_starts_with($res['pay']['qr'], 'SPD*1.0*ACC:CZ6508000000192000145399*AM:600.00'));
        T::eq(3, (int)Db::val("SELECT COUNT(*) FROM consents WHERE source = 'web'"));
        T::eq('web', Db::val('SELECT source FROM entries'));
        T::eq('Kotva Braník', Db::val('SELECT c.name FROM persons p JOIN clubs c ON c.id = p.club_id'));
    },
    'Veřejná přihláška: souhlasy, věk dětí, disciplíny, uzávěrka, past na roboty' => function () {
        T::fresh();
        $r = pr_race();
        $s = fn(array $e, string $web = '') => Kernel::call('regSubmit', ['slug' => $r['slug'], 'entry' => $e, 'website' => $web]);
        T::err('VALIDATION', fn() => $s(pr_entry(['consent_gdpr' => false])));
        T::err('VALIDATION', fn() => $s(pr_entry(['consent_publish' => false])));
        T::err('VALIDATION', fn() => $s(pr_entry(['category' => 'Děti', 'birth_year' => 2010])));   // 20 let v roce 2030
        T::err('VALIDATION', fn() => $s(pr_entry(['events' => ['R']])));
        T::eq('', $s(pr_entry(['last_name' => 'Robot']), 'http://spam')['name']);
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM entries'));
        Kernel::call('raceRegSave', ['race_id' => $r['id'], 'reg_online' => true, 'reg_until' => '2000-01-01', 'consent_required' => true, 'gdpr' => [], 'disc_days' => [],
            'fees' => ['table' => [], 'tiers' => [], 'subs' => [], 'per' => [], 'member' => 0, 'onsite' => 0, 'default_pay' => 'cash', 'account' => '', 'iban_intl' => '', 'swift' => '', 'recipient' => '', 'msg' => '', 'vs_prefix' => '', 'due' => '']]);
        T::eq('closed', Kernel::call('regInfo', ['slug' => $r['slug']])['why']);
        T::err('VALIDATION', fn() => $s(pr_entry()));
    },
    'Veřejná přihláška existující osoby nepřepíše registr, rozdíly jdou do poznámky; podruhé = aktualizace' => function () {
        T::fresh();
        $r = pr_race();
        Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => 'Jana', 'last_name' => 'Nová', 'gender' => 'F', 'birth_year' => 1990, 'email' => 'puvodni@example.cz', 'club' => 'JBC'],
            'category_id' => $r['categories'][2]['id'], 'events' => ['S']]);
        $res = Kernel::call('regSubmit', ['slug' => $r['slug'], 'entry' => pr_entry(['email' => 'utocnik@example.cz', 'club' => 'Jiný klub', 'phone' => '777'])]);
        T::eq(true, $res['updated']);
        T::eq('puvodni@example.cz', Db::val('SELECT email FROM persons'));
        T::eq('777', Db::val('SELECT phone FROM persons'), 'prázdný telefon se doplní');
        $note = (string)Db::val('SELECT note FROM entries');
        T::ok(str_contains($note, 'utocnik@example.cz') && str_contains($note, 'Jiný klub'), $note);
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM entries'));
        T::eq(['S', 'L'], $res['events']);
    },
    'Hromadné úpravy a přidělení čísel podle sad' => function () {
        T::fresh();
        $r = pr_race();
        $cat = array_column($r['categories'], 'id', 'name');
        $ids = [];
        foreach ([['Adam', 'M', 'Open – Muži', 1], ['Bohuš', 'M', 'Open – Muži', null], ['Cyril', 'M', 'Open – Muži', null], ['Eva', 'F', 'Open – Ženy', null], ['Filip', 'M', 'Sport – Muži', null], ['Gita', 'F', 'Sport – Ženy', null]] as [$n, $g, $c, $bib])
            $ids[$n] = Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => $n, 'last_name' => 'Test', 'gender' => $g], 'category_id' => $cat[$c], 'events' => ['S'], 'bib' => $bib])['id'];
        Kernel::call('entriesBulk', ['race_id' => $r['id'], 'ids' => [$ids['Cyril']], 'action' => 'cancel']);
        T::eq(4, Kernel::call('bibsAssign', ['race_id' => $r['id']])['count']);
        $bib = fn($n) => Db::val('SELECT bib FROM entries WHERE id = ?', [$ids[$n]]);
        T::eq([1, 2, null, 1, 1, 2], [$bib('Adam'), $bib('Bohuš'), $bib('Cyril'), $bib('Eva'), $bib('Filip'), $bib('Gita')], 'Sport muži a ženy = jedna sada');
        T::eq(2, Kernel::call('entriesBulk', ['race_id' => $r['id'], 'ids' => [$ids['Adam'], $ids['Eva']], 'action' => 'paid'])['count']);
        T::eq(0, Kernel::call('entriesBulk', ['race_id' => $r['id'], 'ids' => [$ids['Adam']], 'action' => 'paid'])['count'], 'už zaplaceno');
        T::eq(1, Kernel::call('entriesBulk', ['race_id' => $r['id'], 'ids' => [$ids['Cyril'], $ids['Adam']], 'action' => 'restore'])['count']);
        $list = Kernel::call('entriesList', ['race_id' => $r['id']]);
        T::eq(400, $list[0]['fee']['amount']);
        T::eq('3270001', $list[0]['vs_eff']);
    },
    'Platby (2.8.18): QR platba jednotlivě, společná platba (společný VS, jeden QR), zrušení, datum platby' => function () {
        T::fresh();
        $r = pr_race();
        $cat = array_column($r['categories'], 'id', 'name');
        $mk = fn(string $n, string $club) => Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => $n, 'last_name' => 'Platící', 'gender' => 'M', 'birth_year' => 1990, 'club' => $club],
            'category_id' => $cat['Open – Muži'], 'events' => ['S']])['id'];
        $a = $mk('Adam', 'Kotva'); $b = $mk('Bedřich', 'Kotva'); $c = $mk('Cyril', 'Vlna');
        $one = Kernel::call('payInfo', ['race_id' => $r['id'], 'ids' => [$a]]);
        T::ok($one['account']);
        T::eq(1, count($one['list']));
        T::eq(400, $one['list'][0]['pay']['amount']);
        T::ok(str_starts_with($one['list'][0]['pay']['qr'], 'SPD*1.0*'), 'QR Platba (SPD)');
        T::eq(false, $one['list'][0]['shared']);
        // společná platba pro Adama a Bedřicha
        $sh = Kernel::call('paySharedSet', ['race_id' => $r['id'], 'ids' => [$a, $b], 'on' => true]);
        T::eq('3279001', $sh['vs'], 'předčíslí + 9 + pořadí');
        $g = Kernel::call('payInfo', ['race_id' => $r['id'], 'ids' => [$a]]);
        T::eq(1, count($g['list']), 'společná platba = jedna skupina i při výběru jednoho');
        T::ok($g['list'][0]['shared']);
        T::eq(800, $g['list'][0]['pay']['amount']);
        T::eq('3279001', $g['list'][0]['pay']['vs']);
        T::eq('Kotva (2)', $g['list'][0]['name']);
        $all = Kernel::call('payInfo', ['race_id' => $r['id'], 'ids' => [$a, $b, $c]]);
        T::eq(2, count($all['list']), 'společná + Cyril zvlášť');
        // zaplacené se z QR vynechají, datum platby
        Kernel::call('entriesBulk', ['race_id' => $r['id'], 'ids' => [$c], 'action' => 'paid', 'how' => 'card', 'at' => '2030-06-01']);
        T::eq(['2030-06-01', 'card'], array_values(Db::one('SELECT paid_at, paid_how FROM entries WHERE id = ?', [$c])));
        $left = Kernel::call('payInfo', ['race_id' => $r['id'], 'ids' => [$c]]);
        T::eq(0, count($left['list']));
        T::eq('zaplaceno', $left['skipped'][0]['why']);
        // zrušení společné platby → vlastní VS
        Kernel::call('paySharedSet', ['race_id' => $r['id'], 'ids' => [$a, $b], 'on' => false]);
        T::eq(null, Db::val('SELECT vs FROM entries WHERE id = ?', [$a]));
        T::eq(2, count(Kernel::call('payInfo', ['race_id' => $r['id'], 'ids' => [$a, $b]])['list']));
    },
    'Startovné v eurech, den disciplín ve formuláři závodu, průvodce při prvním vstupu (2.9.53)' => function () {
        T::fresh();
        $eur = ['on' => true, 'table' => ['Open' => ['1' => ['16'], '2' => ['24']]], 'member' => 4, 'onsite' => 4, 'account' => 'SK31 1200 0000 1987 4263 7541', 'swift' => 'SUBASKBX'];
        $r = pr_race(['eur' => $eur]);
        $f = Fees::settings(json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r['id']]), true));
        T::eq(true, $f['eur']['on']);
        T::eq(['Open' => ['1' => [16], '2' => [24]]], $f['eur']['table']);
        T::eq('SK3112000000198742637541', $f['eur']['account']);
        // neplatný IBAN pro eura
        T::err('VALIDATION', fn() => pr_race(['eur' => ['account' => 'XX'] + $eur]));
        $info = Kernel::call('regInfo', ['slug' => $r['slug']]);
        T::eq(true, $info['eur']);
        T::eq(true, $info['online_pay_eur']);
        $_COOKIE = []; \Sup\Core\Auth::reset();
        $q = Kernel::call('regQuote', ['slug' => $r['slug'], 'category' => 'Open', 'birth_year' => 1990, 'events' => ['S', 'L'], 'currency' => 'EUR']);
        T::eq([24, 'EUR'], [$q['amount'], $q['cur']]);
        $res = Kernel::call('regSubmit', ['slug' => $r['slug'], 'entry' => pr_entry(['nation' => 'SVK', 'currency' => 'EUR'])]);
        T::eq([24, 'EUR'], [$res['fee']['amount'], $res['fee']['cur']]);
        T::eq('epc', $res['pay']['kind']);
        T::ok(str_contains($res['pay']['qr'], 'SK3112000000198742637541'));
        T::eq('EUR', Db::val('SELECT currency FROM entries'));
        // bez zapnutých eur se měna ignoruje
        T::fresh();
        $r2 = pr_race();
        $_COOKIE = []; \Sup\Core\Auth::reset();
        $res = Kernel::call('regSubmit', ['slug' => $r2['slug'], 'entry' => pr_entry(['currency' => 'EUR'])]);
        T::eq('CZK', $res['fee']['cur']);
        // den disciplín ve formuláři závodu; raceRegSave bez disc_days dny nemění
        T::fresh();
        $r3 = Kernel::call('raceCreate', ['name' => 'Dvoudenní', 'date_from' => '2030-07-10', 'date_to' => '2030-07-11', 'status' => 'prep', 'events' => ['S', 'L', 'R'], 'wizard' => true,
            'disc_days' => [['code' => 'S', 'day' => 1], ['code' => 'L', 'day' => 5], ['code' => 'R', 'day' => 2]]]);
        T::eq(['S' => 1, 'L' => 2], (array)$r3['settings']->disc_days, 'den nejvýš podle termínu, bez štafety');
        T::eq(false, $r3['settings']->wizard['seen'] ?? $r3['settings']->wizard->seen ?? null);
        Kernel::call('raceRegSave', ['race_id' => $r3['id'], 'reg_online' => false, 'consent_required' => false, 'gdpr' => [],
            'fees' => ['table' => [], 'tiers' => [], 'subs' => [], 'per' => [], 'member' => 0, 'onsite' => 0, 'default_pay' => 'cash', 'account' => '', 'iban_intl' => '', 'swift' => '', 'recipient' => '', 'msg' => '', 'vs_prefix' => '', 'due' => '']]);
        $s3 = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r3['id']]), true);
        T::eq(['S' => 1, 'L' => 2], $s3['disc_days']);
        Kernel::call('raceWizardSeen', ['race_id' => $r3['id']]);
        T::eq(true, json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r3['id']]), true)['wizard']['seen']);
        // závod přes API bez průvodce
        $r4 = Kernel::call('raceCreate', ['name' => 'Bez průvodce', 'date_from' => '2030-08-10', 'status' => 'prep', 'events' => ['S']]);
        T::eq(false, isset(((array)$r4['settings'])['wizard']));
    },
    'Výchozí zásady zpracování osobních údajů jako 0.21 (2.9.56)' => function () {
        T::fresh();
        $r = pr_race();
        // šablona s doplněným názvem závodu a údaji správce; nepovinné IČO a telefon se vypustí
        $x = Kernel::call('racePrivacyFill', ['race_id' => $r['id'], 'gdpr' => ['org' => 'JBC z.s.', 'email' => 'info@jbc.cz']]);
        T::ok(str_starts_with($x['text'], '# Zásady zpracování osobních údajů'));
        T::ok(str_contains($x['text'], 'Správcem vašich osobních údajů je JBC z.s., se sídlem [***ADRESA SÍDLA***]'));
        T::ok(str_contains($x['text'], 'na závod Letní závod'));
        T::ok(str_contains($x['text'], 'Kontaktní e-mail: info@jbc.cz.'));
        T::eq(['ADRESA SÍDLA'], $x['missing']);
        // s nevyplněnými místy nejde online přihlašování zapnout
        T::err('VALIDATION', fn() => pr_race([], ['privacy_text' => $x['text'], 'gdpr' => ['org' => 'JBC z.s.', 'email' => 'info@jbc.cz']]));
        // při uložení se místa doplní z údajů správce sama
        $g = ['org' => 'JBC z.s.', 'email' => 'info@jbc.cz', 'addr' => 'Lipno 1', 'ico' => '123', 'phone' => '+420 777 111 222', 'reg' => 've spolkovém rejstříku u KS Praha', 'term' => '2 roky'];
        $r2 = pr_race([], ['privacy_text' => PrivacyPolicy::template(), 'gdpr' => $g]);
        $txt = (string)json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r2['id']]), true)['privacy_text'];
        T::eq([], PrivacyPolicy::placeholders($txt));
        T::ok(str_contains($txt, 'JBC z.s., IČO: 123, se sídlem Lipno 1, zapsaný ve spolkovém rejstříku u KS Praha'));
        T::ok(str_contains($txt, 'nejdéle však 2 roky od konání'));
        T::eq('Lipno 1', json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r2['id']]), true)['gdpr']['addr']);
    },
];
