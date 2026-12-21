<?php
/**
 * 2.9.2 – trenéři / správci klubu (jako 0.21): club_coaches = role „správce klubu“ u účtu závodníka (žádost → schválení správcem
 * federace, open | active | rejected | revoked); club_links = odkaz pro klub bez účtu na jeden závod (vytvoří pořadatel, v databázi jen
 * sha256 tokenu – odkazy převedené z 0.21 fungují dál na stejné adrese klub.php?k=…).
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE club_coaches (
  id TEXT PRIMARY KEY,
  account_id TEXT NOT NULL REFERENCES racer_accounts(id) ON DELETE CASCADE,
  club_id TEXT REFERENCES clubs(id) ON DELETE CASCADE,
  club TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open','active','rejected','revoked')),
  note TEXT NOT NULL DEFAULT '',
  answer TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  resolved_at INTEGER,
  resolved_by TEXT NOT NULL DEFAULT ''
);
CREATE INDEX club_coaches_acc ON club_coaches (account_id, status);

CREATE TABLE club_links (
  id TEXT PRIMARY KEY,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  club_id TEXT REFERENCES clubs(id) ON DELETE CASCADE,
  club TEXT NOT NULL,
  token_hash TEXT NOT NULL UNIQUE,
  created_by TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  expires_at INTEGER NOT NULL,
  revoked_at INTEGER,
  used_at INTEGER
);
CREATE INDEX club_links_race ON club_links (race_id);
SQL);
};
