<?php
/**
 * 2.2.0 – měření: události patří k disciplíně závodu (race_events), PIN má štítek použití, zařízení jméno.
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
ALTER TABLE events ADD COLUMN event_id TEXT;            -- disciplína závodu (race_events.id)
CREATE INDEX events_event ON events (event_id, cursor);
ALTER TABLE pins ADD COLUMN last_used_at INTEGER;
ALTER TABLE devices ADD COLUMN user_label TEXT;         -- kdo měří (uživatel nebo PIN)
SQL);
};
