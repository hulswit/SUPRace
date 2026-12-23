<?php
/**
 * 2.3.0 – rozjížďky: skupina rozjížďky (kategorie), nasazení přihlášky (ranking, 1 = nejlepší).
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
ALTER TABLE starts ADD COLUMN grp TEXT;                 -- skupina: id kategorie, 'para' (ParaSup společně mimo para závod)
CREATE INDEX starts_grp ON starts (event_id, grp, round);
ALTER TABLE entries ADD COLUMN seed INTEGER;            -- nasazení do rozjížděk (ranking); prázdné = los
SQL);
};
