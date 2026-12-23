<?php
/**
 * 2.9.17 – ruční spárování videa z cílové kamery s rozjížďkou (jako 0.21.60): hlavně rozjížďky bez měření času (nemají start ani
 * klepnutí, podle kterých by se video našlo samo). Spárování má přednost před automatickým zařazením; rozjížďka může mít víc videí.
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE heat_videos (
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  start_id TEXT NOT NULL REFERENCES starts(id) ON DELETE CASCADE,
  clip_id INTEGER NOT NULL REFERENCES cam_clips(id) ON DELETE CASCADE,
  paired_at INTEGER NOT NULL,
  PRIMARY KEY (start_id, clip_id)
);
CREATE INDEX heat_videos_race ON heat_videos (race_id);
SQL);
};
