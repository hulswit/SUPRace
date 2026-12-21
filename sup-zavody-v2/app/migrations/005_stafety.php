<?php
/**
 * 2.3.1 – štafety: startovné týmu zaplaceno, pořadí založení.
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
ALTER TABLE teams ADD COLUMN paid INTEGER NOT NULL DEFAULT 0;
ALTER TABLE teams ADD COLUMN created_at INTEGER NOT NULL DEFAULT 0;
SQL);
};
