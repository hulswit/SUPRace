<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Db;

/** 2.9.96 – vrácení hromadné úpravy v Registraci (poslední, do hodiny). */
return [
    'Hromadná úprava: Vrátit (klub, disciplíny, stav), změněné mezitím zůstanou, po hodině ne' => function () {
        T::fresh();
        $r = zt_race();
        $a = zt_entry($r, ['first_name' => 'Ada', 'last_name' => 'Prvá', 'birth_year' => 1990, 'club' => 'Klub A']);
        $b = zt_entry($r, ['first_name' => 'Bob', 'last_name' => 'Druhý', 'birth_year' => 1991, 'club' => 'Klub A']);
        T::eq(null, Kernel::call('entriesEditUndoState', ['race_id' => $r['id']]));
        Kernel::call('entriesEdit', ['race_id' => $r['id'], 'ids' => [$a['id'], $b['id']], 'preview' => false, 'set' => ['club' => 'Klub B', 'status' => 'check'],
            'events' => ['mode' => 'add', 'list' => ['L']], 'note' => 'test']);
        T::eq('Klub B', Db::val('SELECT c.name FROM persons p JOIN clubs c ON c.id = p.club_id WHERE p.id = ?', [$a['person_id']]));
        T::eq(2, Kernel::call('entriesEditUndoState', ['race_id' => $r['id']])['count']);
        // Bob se mezitím změnil jinak – zůstane
        Db::exec('UPDATE entries SET updated_at = updated_at + 5 WHERE id = ?', [$b['id']]);
        $x = Kernel::call('entriesEditUndo', ['race_id' => $r['id']]);
        T::eq([1, 1], [$x['count'], $x['skipped']]);
        T::eq('Klub A', Db::val('SELECT c.name FROM persons p JOIN clubs c ON c.id = p.club_id WHERE p.id = ?', [$a['person_id']]));
        T::eq(['ok', 1, null], [Db::val('SELECT status FROM entries WHERE id = ?', [$a['id']]), (int)Db::val('SELECT COUNT(*) FROM entry_events WHERE entry_id = ?', [$a['id']]), Db::val('SELECT note FROM entries WHERE id = ?', [$a['id']])]);
        T::eq('check', Db::val('SELECT status FROM entries WHERE id = ?', [$b['id']]));
        T::err('CONFLICT', fn() => Kernel::call('entriesEditUndo', ['race_id' => $r['id']]), 'podruhé ne');
        // po hodině nejde
        Kernel::call('entriesEdit', ['race_id' => $r['id'], 'ids' => [$a['id']], 'preview' => false, 'set' => ['status' => 'check']]);
        $u = \Sup\Core\Config::get('bulk_undo:' . $r['id']); $u['at'] -= 3700; \Sup\Core\Config::set('bulk_undo:' . $r['id'], $u);
        T::eq(null, Kernel::call('entriesEditUndoState', ['race_id' => $r['id']]));
        T::err('CONFLICT', fn() => Kernel::call('entriesEditUndo', ['race_id' => $r['id']]));
    },
];
