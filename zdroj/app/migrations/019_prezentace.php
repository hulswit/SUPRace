<?php
/**
 * 2.9.89 – prezentace závodníka (dostavil se na závod): kdy (present_at) a kdo (present_by – aktér u:/p:); jednou za závod.
 * Podmínky připravenosti ke startu (číslo, zaplaceno, prezentace) jsou v nastavení závodu (settings.ready) – bez tabulky.
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $have = array_column($db->query('PRAGMA table_info(entries)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('present_at', $have, true)) $db->exec('ALTER TABLE entries ADD COLUMN present_at INTEGER');
    if (!in_array('present_by', $have, true)) $db->exec('ALTER TABLE entries ADD COLUMN present_by TEXT');
};
