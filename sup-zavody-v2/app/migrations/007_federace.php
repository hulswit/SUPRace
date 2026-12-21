<?php
/**
 * 2.6.0 – federace: bodovací systémy, seriály (zařazení závodů, spočítané body), ranking (zařazení a hodnota závodu, počáteční ranking osob),
 * závody mimo aplikaci (výsledky z importu, evidence importů), spojení osob pro seriály a ranking, žádosti závodníků (zatím jen převedené),
 * původ nasazení přihlášky (ruční / z rankingu).
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE point_systems (
  id TEXT PRIMARY KEY,
  name TEXT NOT NULL,
  descr TEXT NOT NULL DEFAULT '',
  kind TEXT NOT NULL CHECK (kind IN ('table','ratio')),
  data TEXT NOT NULL DEFAULT '{}',       -- table: {rows: {hodnota: [body…]}, ref, tail}; ratio: {row: [body…], tail}
  is_default INTEGER NOT NULL DEFAULT 0,
  created_by TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL
);

CREATE TABLE series (
  id TEXT PRIMARY KEY,
  slug TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  year INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','archive','hidden')),
  rules TEXT NOT NULL DEFAULT '{}',
  short TEXT NOT NULL DEFAULT '',
  main INTEGER NOT NULL DEFAULT 0,
  point_system_id TEXT REFERENCES point_systems(id) ON DELETE SET NULL,
  race_state TEXT NOT NULL DEFAULT '{}',  -- stav závodů po přepočtu {závod: {disciplína: ok | průběžné | málo závodníků}}
  sig TEXT NOT NULL DEFAULT '',
  recalc_at INTEGER,
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL
);

CREATE TABLE series_races (
  series_id TEXT NOT NULL REFERENCES series(id) ON DELETE CASCADE,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  open INTEGER NOT NULL DEFAULT 0,       -- body vítěze Open + Děti (+ Prone)
  sport INTEGER NOT NULL DEFAULT 0,      -- body vítěze Sport (+ ParaSup)
  final INTEGER NOT NULL DEFAULT 0,      -- finále seriálu (rozhoduje při shodě)
  value_mode TEXT NOT NULL DEFAULT 'fixed' CHECK (value_mode IN ('fixed','field')),
  created_at INTEGER NOT NULL,
  PRIMARY KEY (series_id, race_id)
);
CREATE INDEX series_races_race ON series_races (race_id);

CREATE TABLE series_results (
  series_id TEXT NOT NULL REFERENCES series(id) ON DELETE CASCADE,
  race_id TEXT NOT NULL,
  disc TEXT NOT NULL,
  cls TEXT NOT NULL,
  cat TEXT NOT NULL,
  place INTEGER NOT NULL,
  pts INTEGER NOT NULL,
  person_id TEXT NOT NULL,
  pub INTEGER NOT NULL DEFAULT 1
);
CREATE INDEX series_results_s ON series_results (series_id);
CREATE INDEX series_results_r ON series_results (race_id);

-- spojení dvou osob pro seriály a ranking (dva různé záznamy téhož závodníka, které nejde sloučit)
CREATE TABLE fed_links (
  person_id TEXT NOT NULL,
  link_to TEXT NOT NULL,
  created_by TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  PRIMARY KEY (person_id, link_to)
);

-- závod v rankingu a jeho hodnota (body vítěze)
ALTER TABLE races ADD COLUMN rank_on INTEGER NOT NULL DEFAULT 0;
ALTER TABLE races ADD COLUMN rank_open INTEGER NOT NULL DEFAULT 0;     -- vlastní hodnota Open + Děti + Prone (0 = podle seriálu)
ALTER TABLE races ADD COLUMN rank_sport INTEGER NOT NULL DEFAULT 0;
ALTER TABLE races ADD COLUMN rank_series TEXT;                         -- seriál, ze kterého se bere hodnota
ALTER TABLE races ADD COLUMN rank_mode TEXT NOT NULL DEFAULT 'fixed';   -- fixed | field (kvalita pole s parametry rankingu)
ALTER TABLE races ADD COLUMN hidden INTEGER NOT NULL DEFAULT 0;        -- skrytý závod (počítá se, ale není v kalendáři)

-- počáteční ranking (z dřívějšího registru)
ALTER TABLE persons ADD COLUMN rank_open INTEGER;
ALTER TABLE persons ADD COLUMN rank_kids INTEGER;

-- nasazení přihlášky: '' | manual (zadané ručně) | cleared (ručně vymazané) | rank (z rankingu)
ALTER TABLE entries ADD COLUMN seed_src TEXT NOT NULL DEFAULT '';

CREATE TABLE ext_results (
  id TEXT PRIMARY KEY,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  disc TEXT NOT NULL,
  cat TEXT NOT NULL,
  gender TEXT NOT NULL,
  place INTEGER,
  status TEXT NOT NULL DEFAULT '',
  first_name TEXT NOT NULL,
  last_name TEXT NOT NULL,
  birth_year INTEGER,
  club TEXT NOT NULL DEFAULT '',
  member_no TEXT NOT NULL DEFAULT '',
  nat TEXT NOT NULL DEFAULT '',
  time TEXT NOT NULL DEFAULT '',
  person_id TEXT,
  pub INTEGER NOT NULL DEFAULT 1,
  seq INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX ext_results_race ON ext_results (race_id, disc);
CREATE INDEX ext_results_person ON ext_results (person_id);

CREATE TABLE ext_imports (
  id TEXT PRIMARY KEY,
  race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
  created_at INTEGER NOT NULL,
  actor TEXT NOT NULL DEFAULT '',
  action TEXT NOT NULL DEFAULT 'import',
  file TEXT NOT NULL DEFAULT '',
  discs TEXT NOT NULL DEFAULT '',
  rows_n INTEGER NOT NULL DEFAULT 0,
  skipped INTEGER NOT NULL DEFAULT 0
);

-- žádosti závodníků o započítání závodu mimo federaci (formulář přijde s účty závodníků; zatím převedené z 0.21)
CREATE TABLE rank_requests (
  id TEXT PRIMARY KEY,
  person_id TEXT,
  status TEXT NOT NULL DEFAULT 'new',
  race_id TEXT,
  data TEXT NOT NULL DEFAULT '{}',
  created_at INTEGER NOT NULL,
  resolved_at INTEGER
);
SQL);
};
