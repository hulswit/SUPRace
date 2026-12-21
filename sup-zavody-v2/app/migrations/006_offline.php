<?php
/**
 * 2.4.0 – závod bez internetu: kdo závod převzal do notebooku.
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
ALTER TABLE races ADD COLUMN lock_by TEXT;
SQL);
};
