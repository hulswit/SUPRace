<?php
/**
 * 2.7.0 – soutěž klubů: nominace přihlášky na soupisku klubu (entries.cup_club_id = klub, za který je závodník nominován;
 * po změně klubu osoby se nominace přestane počítat). Převod z 0.21: entries.team_name = porovnávací klíč klubu (cteam) →
 * klub osoby, pokud klíč odpovídá jejímu klubu.
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('ALTER TABLE entries ADD COLUMN cup_club_id TEXT REFERENCES clubs(id) ON DELETE SET NULL');
    $db->exec('CREATE INDEX entries_cup ON entries (race_id, cup_club_id)');
    \Sup\Domain\ClubCup::adoptLegacy($db);
};
