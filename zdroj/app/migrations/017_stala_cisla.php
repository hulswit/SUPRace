<?php
/**
 * 2.9.65 – stálá startovní čísla jako v 0.21: u osoby zvlášť pro Děti, Open a Sport (Sport platí i pro ParaSup);
 * u přihlášky volba „jiné číslo pro tento závod“ (stálé číslo zůstane rezervované, závodník dostane jiné).
 * Režim čísel závodu (čísla federace / vlastní s rozsahy sad) je v nastavení závodu (settings.bibs) – bez změny tabulek.
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $have = array_column($db->query('PRAGMA table_info(persons)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    foreach (['perm_kids', 'perm_open', 'perm_sport'] as $c) if (!in_array($c, $have, true)) $db->exec("ALTER TABLE persons ADD COLUMN $c INTEGER");
    $have = array_column($db->query('PRAGMA table_info(entries)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('perm_off', $have, true)) $db->exec('ALTER TABLE entries ADD COLUMN perm_off INTEGER NOT NULL DEFAULT 0');
};
