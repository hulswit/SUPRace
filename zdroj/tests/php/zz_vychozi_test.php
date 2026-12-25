<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;
use Sup\Domain\Heats;
use Sup\Domain\Ld;

/** 2.9.88 – výchozí nastavení nového závodu: sprint B bez času, technical A bez času, vlny longu Open muži 1, Open ženy 2, ostatní 3. */
return [
    'Výchozí nastavení nového závodu (2.9.88)' => function () {
        T::fresh();
        putenv('SUP_OLD_DEFAULTS=0');
        try {
            $r = Kernel::call('raceCreate', ['name' => 'Výchozí', 'date_from' => '2030-06-01', 'status' => 'prep', 'events' => ['S', 'T', 'L']]);
            $ev = fn(string $c) => Db::one('SELECT * FROM race_events WHERE race_id = ? AND code = ?', [$r['id'], $c]);
            $s = Heats::base($ev('S')); $t = Heats::base($ev('T'));
            T::eq(['B', false, 'A', false], [$s['format'], $s['timed'], $t['format'], $t['timed']]);
            $g = json_decode((string)Db::val('SELECT settings FROM races WHERE id = ?', [$r['id']]), true)['gdpr'] ?? [];
            T::eq(['5 let', 'na vývěsce u registrace a na webu pořadatele'], [$g['term'] ?? null, $g['policy'] ?? null], 'výchozí GDPR (2.9.92)');
            $cat = array_column(Db::all('SELECT id, name FROM categories WHERE race_id = ?', [$r['id']]), 'id', 'name');
            $w = Ld::waves($ev('L'));
            T::eq([1, 2, 3, 3, 3, 3], [$w[$cat['Open – Muži']], $w[$cat['Open – Ženy']], $w[$cat['Děti – Dívky']], $w[$cat['Sport – Muži']], $w[$cat['ParaSup – Ženy']], $w[$cat['Prone – Muži']]]);
            // disciplína přidaná později dostane výchozí nastavení taky, stávající se nemění
            Kernel::call('raceUpdate', ['race_id' => $r['id'], 'name' => 'Výchozí', 'date_from' => '2030-06-01', 'status' => 'prep', 'events' => ['S', 'T', 'L', 'PT']]);
            T::eq('B', Heats::base($ev('S'))['format']);
            T::eq(true, Heats::base($ev('PT'))['timed'], 'para technical beze změny (časovaná jízda)');
        } finally { putenv('SUP_OLD_DEFAULTS=1'); }
    },
];
