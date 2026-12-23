<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;

return [
    'Platební údaje e-mailem (2.9.15): jednotlivě s QR v příloze, společná platba jedním e-mailem všem, jiná adresa, vynechání bez e-mailu a zaplacených' => function () {
        T::fresh();
        $r = pr_race();
        $cat = array_column($r['categories'], 'id', 'name');
        T::err('VALIDATION', fn() => Kernel::call('payMail', ['race_id' => $r['id'], 'targets' => [['vs' => '1']]]), 'bez nastavených e-mailů');
        Kernel::call('mailSave', ['transport' => 'log', 'host' => '', 'port' => 587, 'secure' => 'tls', 'user' => '', 'from' => 'zavody@example.cz', 'from_name' => 'Závody']);
        $mk = fn(string $n, string $email, string $nat = 'CZE') => Kernel::call('entrySave', ['race_id' => $r['id'], 'person' => ['first_name' => $n, 'last_name' => 'Platící', 'gender' => 'M', 'birth_year' => 1990,
            'club' => 'Kotva', 'email' => $email, 'nation' => $nat], 'category_id' => $cat['Open – Muži'], 'events' => ['S']]);
        $a = $mk('Adam', 'adam@example.cz'); $b = $mk('Bedřich', 'bedrich@example.cz', 'AUT'); $c = $mk('Cyril', ''); $d = $mk('Dan', 'dan@example.cz');
        Kernel::call('entriesBulk', ['race_id' => $r['id'], 'ids' => [$d['id']], 'action' => 'paid']);
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';
        $log = fn() => array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", (string)@file_get_contents(DATA_DIR . '/mail.log'))));
        @unlink(DATA_DIR . '/mail.log');
        $res = Kernel::call('payMail', ['race_id' => $r['id'], 'targets' => [['vs' => $a['vs_eff'], 'png' => $png], ['vs' => $c['vs_eff']], ['vs' => $d['vs_eff']]]]);
        T::eq(1, count($res['sent']));
        T::eq('adam@example.cz', $res['sent'][0]['to']);
        T::eq(2, count($res['skipped']), json_encode($res['skipped'], JSON_UNESCAPED_UNICODE));
        $m = $log()[0];
        T::eq('adam@example.cz', $m['to']);
        T::ok(str_starts_with($m['subject'], 'Platba startovného – Letní závod'));
        T::ok(str_contains($m['text'], 'Variabilní symbol:   ' . $a['vs_eff']) && str_contains($m['text'], '19-2000145399/0800') && str_contains($m['text'], 'V příloze je QR kód'), $m['text']);
        T::ok(!str_contains($m['text'], 'English'), 'česky pro CZE');
        T::eq('image/png', $m['files'][0]['mime']);
        // společná platba: jeden e-mail na každou adresu nezaplacených, anglicky i pro cizince
        Kernel::call('paySharedSet', ['race_id' => $r['id'], 'ids' => [$a['id'], $b['id']], 'on' => true]);
        $vs = (string)Db::val('SELECT vs FROM entries WHERE id = ?', [$a['id']]);
        @unlink(DATA_DIR . '/mail.log');
        $res = Kernel::call('payMail', ['race_id' => $r['id'], 'targets' => [['vs' => $vs], ['vs' => $vs]]]);
        T::eq(1, count($res['sent']));
        $l = $log();
        T::eq(['adam@example.cz', 'bedrich@example.cz'], array_column($l, 'to'));
        T::ok(str_contains($l[0]['text'], 'Společná platba za:') && str_contains($l[0]['text'], '800') && str_contains($l[0]['text'], '— English —'), $l[0]['text']);
        // jiná adresa
        @unlink(DATA_DIR . '/mail.log');
        T::err('VALIDATION', fn() => Kernel::call('payMail', ['race_id' => $r['id'], 'targets' => [['vs' => $c['vs_eff'], 'to' => 'nesmysl']]]));
        Kernel::call('payMail', ['race_id' => $r['id'], 'targets' => [['vs' => $c['vs_eff'], 'to' => 'Trener@Example.cz']]]);
        T::eq('trener@example.cz', $log()[0]['to']);
        $acts = array_column(Kernel::call('auditList', ['race_id' => $r['id'], 'limit' => 20])['items'], 'label');
        T::ok(in_array('Platební údaje e-mailem', $acts, true));
    },
];
