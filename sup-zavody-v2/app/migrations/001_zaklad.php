<?php
/**
 * 2.0.0 – čisté schéma jádra. ID = ULID (TEXT), časy = unix sekundy (INTEGER), u měření ms (REAL / INTEGER).
 * Měření: starts + start_slots (kdo jede) + events (jen přidávání) → results (počítané).
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT NOT NULL);

CREATE TABLE users (
  id TEXT PRIMARY KEY,
  email TEXT NOT NULL UNIQUE COLLATE NOCASE,
  name TEXT NOT NULL,
  pw_hash TEXT NOT NULL,
  role TEXT NOT NULL CHECK (role IN ('admin','organizer','judge','coach')),
  lang TEXT NOT NULL DEFAULT 'cs',
  active INTEGER NOT NULL DEFAULT 1,
  created_at INTEGER NOT NULL,
  last_login INTEGER
);

CREATE TABLE sessions (
  id TEXT PRIMARY KEY,                 -- sha256 tokenu z cookie
  kind TEXT NOT NULL CHECK (kind IN ('user','pin')),
  user_id TEXT REFERENCES users(id) ON DELETE CASCADE,
  pin_id TEXT,
  race_id TEXT,
  csrf TEXT NOT NULL,
  created_at INTEGER NOT NULL,
  seen_at INTEGER NOT NULL,
  expires_at INTEGER NOT NULL,
  ip TEXT, ua TEXT
);
CREATE INDEX sessions_exp ON sessions (expires_at);

CREATE TABLE throttle (k TEXT PRIMARY KEY, n INTEGER NOT NULL, reset_at INTEGER NOT NULL);

CREATE TABLE audit (
  id TEXT PRIMARY KEY,
  at INTEGER NOT NULL,
  actor TEXT NOT NULL,                 -- u:<id>, p:<id>, sys
  race_id TEXT,
  action TEXT NOT NULL,
  target TEXT,
  data TEXT
);
CREATE INDEX audit_race ON audit (race_id, at);

CREATE TABLE clubs (
  id TEXT PRIMARY KEY,
  name TEXT NOT NULL,
  short TEXT,
  country TEXT NOT NULL DEFAULT 'CZ',
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL
);
CREATE TABLE club_aliases (alias TEXT PRIMARY KEY COLLATE NOCASE, club_id TEXT NOT NULL REFERENCES clubs(id) ON DELETE CASCADE);

CREATE TABLE persons (
  id TEXT PRIMARY KEY,
  first_name TEXT NOT NULL,
  last_name TEXT NOT NULL,
  gender TEXT NOT NULL CHECK (gender IN ('M','F','X')),
  birth_year INTEGER,
  nation TEXT NOT NULL DEFAULT 'CZE',
  club_id TEXT REFERENCES clubs(id) ON DELETE SET NULL,
  member_no TEXT,
  email TEXT,
  phone TEXT,
  note TEXT,
  para_class TEXT,                     -- zdravotní údaj (PD)
  consent_publish INTEGER NOT NULL DEFAULT 0,
  consent_gdpr INTEGER NOT NULL DEFAULT 0,
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL
);
CREATE INDEX persons_name ON persons (last_name, first_name);

CREATE TABLE races (
  id TEXT PRIMARY KEY,
  slug TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  name_en TEXT,
  place TEXT,
  country TEXT NOT NULL DEFAULT 'CZ',
  date_from TEXT NOT NULL,
  date_to TEXT,
  status TEXT NOT NULL DEFAULT 'prep' CHECK (status IN ('prep','reg','live','done','archive')),
  settings TEXT NOT NULL DEFAULT '{}',
  settings_v INTEGER NOT NULL DEFAULT 1,
  rev INTEGER NOT NULL DEFAULT 0,
  lock_device TEXT,                    -- závod měřený offline na notebooku (zámek)
  lock_at INTEGER,
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL
);
CREATE TABLE user_races (user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE, race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE, PRIMARY KEY (user_id, race_id));

CREATE TABLE race_events (
  id TEXT PRIMARY KEY,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  code TEXT NOT NULL,                  -- S, T, L, PS, PT, PL, R …
  kind TEXT NOT NULL CHECK (kind IN ('heats','wave','relay')),
  name TEXT NOT NULL,
  name_en TEXT,
  sort INTEGER NOT NULL DEFAULT 0,
  format TEXT NOT NULL DEFAULT '{}',
  closed_at INTEGER,
  UNIQUE (race_id, code)
);

CREATE TABLE categories (
  id TEXT PRIMARY KEY,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  name_en TEXT,
  gender TEXT CHECK (gender IN ('M','F','X')),
  age_min INTEGER, age_max INTEGER,
  board TEXT,
  para INTEGER NOT NULL DEFAULT 0,
  sort INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE start_groups (
  id TEXT PRIMARY KEY,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  color TEXT NOT NULL DEFAULT '#dddddd',
  sort INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE entries (
  id TEXT PRIMARY KEY,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  person_id TEXT NOT NULL REFERENCES persons(id),
  category_id TEXT REFERENCES categories(id) ON DELETE SET NULL,
  group_id TEXT REFERENCES start_groups(id) ON DELETE SET NULL,
  bib INTEGER,
  status TEXT NOT NULL DEFAULT 'ok' CHECK (status IN ('ok','check','cancelled')),
  fee INTEGER NOT NULL DEFAULT 0,      -- v haléřích / centech
  paid INTEGER NOT NULL DEFAULT 0,
  vs TEXT,
  source TEXT NOT NULL DEFAULT 'admin',
  note TEXT,
  consent_publish INTEGER NOT NULL DEFAULT 0,
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL,
  UNIQUE (race_id, person_id)
);
CREATE INDEX entries_bib ON entries (race_id, bib);
CREATE TABLE entry_events (entry_id TEXT NOT NULL REFERENCES entries(id) ON DELETE CASCADE, event_id TEXT NOT NULL REFERENCES race_events(id) ON DELETE CASCADE, PRIMARY KEY (entry_id, event_id));

CREATE TABLE teams (
  id TEXT PRIMARY KEY,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  event_id TEXT NOT NULL REFERENCES race_events(id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  bib INTEGER,
  category_id TEXT REFERENCES categories(id) ON DELETE SET NULL,
  group_id TEXT REFERENCES start_groups(id) ON DELETE SET NULL
);
CREATE TABLE team_members (team_id TEXT NOT NULL REFERENCES teams(id) ON DELETE CASCADE, entry_id TEXT NOT NULL REFERENCES entries(id) ON DELETE CASCADE, leg INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (team_id, entry_id));

CREATE TABLE pins (
  id TEXT PRIMARY KEY,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  label TEXT NOT NULL,
  pin_hash TEXT NOT NULL,
  valid_from INTEGER NOT NULL,
  valid_to INTEGER NOT NULL,
  created_by TEXT,
  created_at INTEGER NOT NULL
);

CREATE TABLE devices (
  id TEXT PRIMARY KEY,                 -- ULID vytvořené v zařízení
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  last_sync INTEGER,
  clock_offset_ms INTEGER,
  created_at INTEGER NOT NULL
);

CREATE TABLE starts (
  id TEXT PRIMARY KEY,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  event_id TEXT NOT NULL REFERENCES race_events(id) ON DELETE CASCADE,
  category_id TEXT REFERENCES categories(id) ON DELETE SET NULL,
  type TEXT NOT NULL CHECK (type IN ('wave','heat','semi','final','pts','run')),
  round INTEGER NOT NULL DEFAULT 1,
  heat INTEGER NOT NULL DEFAULT 1,
  label TEXT,
  seq INTEGER,                         -- pořadí v harmonogramu
  planned_at INTEGER,
  created_at INTEGER NOT NULL
);
CREATE INDEX starts_event ON starts (event_id, round, heat);
CREATE TABLE start_slots (
  start_id TEXT NOT NULL REFERENCES starts(id) ON DELETE CASCADE,
  entrant_id TEXT NOT NULL,            -- entries.id nebo teams.id
  pos INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (start_id, entrant_id)
);

-- záznam měření: jen přidávání (nic se nepřepisuje ani nemaže; zrušení = událost void)
CREATE TABLE events (
  id TEXT PRIMARY KEY,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  device_id TEXT,
  seq INTEGER NOT NULL DEFAULT 0,
  at_ms INTEGER NOT NULL,              -- čas události (opravený o posun hodin zařízení)
  at_raw_ms INTEGER NOT NULL,          -- čas podle zařízení
  server_at INTEGER NOT NULL,
  cursor INTEGER NOT NULL,             -- pořadí příjmu na serveru (synchronizace)
  actor TEXT NOT NULL,
  type TEXT NOT NULL,
  start_id TEXT,
  entrant_id TEXT,
  data TEXT NOT NULL DEFAULT '{}'
);
CREATE INDEX events_race ON events (race_id, cursor);
CREATE INDEX events_start ON events (start_id);

CREATE TABLE results (
  race_id TEXT NOT NULL,
  event_id TEXT NOT NULL,
  start_id TEXT NOT NULL,
  entrant_id TEXT NOT NULL,
  place INTEGER,
  time_ms INTEGER,
  status TEXT NOT NULL DEFAULT '',
  pen_ms INTEGER NOT NULL DEFAULT 0,
  mark TEXT NOT NULL DEFAULT '',
  points REAL,
  data TEXT NOT NULL DEFAULT '{}',
  PRIMARY KEY (start_id, entrant_id)
);
CREATE INDEX results_event ON results (event_id);
SQL);
};
