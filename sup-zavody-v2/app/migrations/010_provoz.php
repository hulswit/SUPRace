<?php
/** 2.8.2 – běhy plánovaných úloh (Provoz → Plánované úlohy, jako 0.21 cron_runs). */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('CREATE TABLE cron_runs (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      started_at INTEGER NOT NULL,
      finished_at INTEGER,
      source TEXT NOT NULL,
      daily INTEGER NOT NULL DEFAULT 0,
      ok INTEGER NOT NULL DEFAULT 0,
      report TEXT
    )');
};
