<?php
/**
 * 2.9.16 – kamera v cíli (jako 0.21.30+): klipy videa z mobilní časomíry (pohled 📹 Kamera). Soubory leží v DATA_DIR/video/<závod>/ (mimo web),
 * přehrává je video.php s kontrolou oprávnění. Časy jsou serverové v ms (sedí s dojezdy z ostatních telefonů).
 * frames = posuny snímků od začátku klipu (s), events = časy průjezdů cílovou čárou (ms), meta = JSON (vt – pozice snímků ve videu, line – cílová čára).
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE cam_clips (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  uid TEXT NOT NULL,
  device TEXT NOT NULL DEFAULT '',
  started_at INTEGER NOT NULL,
  ended_at INTEGER NOT NULL,
  trig_at INTEGER,
  events TEXT NOT NULL DEFAULT '[]',
  frames TEXT NOT NULL DEFAULT '[]',
  fps REAL NOT NULL DEFAULT 0,
  width INTEGER NOT NULL DEFAULT 0,
  height INTEGER NOT NULL DEFAULT 0,
  mime TEXT NOT NULL,
  size INTEGER NOT NULL,
  received INTEGER NOT NULL DEFAULT 0,
  file TEXT NOT NULL DEFAULT '',
  reason TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'part',
  meta TEXT,
  created_at INTEGER NOT NULL,
  created_by TEXT NOT NULL DEFAULT ''
);
CREATE UNIQUE INDEX cam_clips_uid ON cam_clips (race_id, uid);
CREATE INDEX cam_clips_time ON cam_clips (race_id, started_at);
SQL);
};
