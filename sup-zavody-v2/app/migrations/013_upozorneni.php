<?php
/**
 * 2.9.6 – upozornění (jako 0.21 od 0.18.0): notifs = zvoneček (účet administrace user, účet závodníka racer, jen e-mail bez účtu email),
 * notif_queue = fronta odeslání (push na zařízení, e-mail) s opakováním, notif_prefs = volby druhů, push_subs = zařízení s Web Push
 * (adresa push služby a veřejné klíče prohlížeče – nic tajného; ep_hash = sha256 adresy pro rozpoznání „tohoto zařízení“).
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE notifs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  owner TEXT NOT NULL CHECK (owner IN ('user','racer','email')),
  owner_id TEXT NOT NULL DEFAULT '',
  kind TEXT NOT NULL,
  title TEXT NOT NULL,
  body TEXT NOT NULL DEFAULT '',
  url TEXT NOT NULL DEFAULT '',
  dedupe TEXT,
  created_at INTEGER NOT NULL,
  read_at INTEGER,
  hidden_at INTEGER
);
CREATE INDEX notifs_owner ON notifs (owner, owner_id, id);
CREATE UNIQUE INDEX notifs_dedupe ON notifs (owner, owner_id, dedupe) WHERE dedupe IS NOT NULL;

CREATE TABLE notif_queue (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  notif_id INTEGER NOT NULL REFERENCES notifs(id) ON DELETE CASCADE,
  channel TEXT NOT NULL CHECK (channel IN ('push','mail')),
  sub_id INTEGER,
  mail_to TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  send_after INTEGER NOT NULL,
  attempts INTEGER NOT NULL DEFAULT 0,
  sent_at INTEGER,
  error TEXT NOT NULL DEFAULT ''
);
CREATE INDEX notif_queue_due ON notif_queue (sent_at, send_after);

CREATE TABLE notif_prefs (
  owner TEXT NOT NULL,
  owner_id TEXT NOT NULL,
  prefs TEXT NOT NULL DEFAULT '{}',
  PRIMARY KEY (owner, owner_id)
);

CREATE TABLE push_subs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  owner TEXT NOT NULL CHECK (owner IN ('user','racer')),
  owner_id TEXT NOT NULL,
  endpoint TEXT NOT NULL,
  ep_hash TEXT NOT NULL UNIQUE,
  p256dh TEXT NOT NULL,
  auth TEXT NOT NULL,
  ua TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  last_ok INTEGER,
  fails INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX push_subs_owner ON push_subs (owner, owner_id);
SQL);
};
