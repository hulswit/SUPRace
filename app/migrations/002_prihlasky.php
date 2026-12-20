<?php
/**
 * 2.1.0 – přihlášky a převod dat z 0.21: souhlasy (historie), členství ve federaci, rozšíření osob, kategorií, sad čísel,
 * přihlášek a závodů, mapa ID z 0.21 (pro další etapy převodu).
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
ALTER TABLE persons ADD COLUMN consent_photo INTEGER NOT NULL DEFAULT 0;
ALTER TABLE persons ADD COLUMN member INTEGER NOT NULL DEFAULT 0;      -- člen federace (aktuální rok)
ALTER TABLE persons ADD COLUMN source TEXT NOT NULL DEFAULT 'admin';   -- admin | web | registry | entry | ext | import
CREATE INDEX persons_club ON persons (club_id);

ALTER TABLE clubs ADD COLUMN name_norm TEXT NOT NULL DEFAULT '';
CREATE INDEX clubs_norm ON clubs (name_norm);

-- historie souhlasů (doklad pro GDPR): kdo, kdy, jakým způsobem, podle jakých zásad
CREATE TABLE consents (
  id TEXT PRIMARY KEY,
  person_id TEXT NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  kind TEXT NOT NULL CHECK (kind IN ('gdpr','public','photo')),
  value INTEGER NOT NULL,
  source TEXT NOT NULL DEFAULT '',
  race_id TEXT,
  entry_id TEXT,
  actor TEXT NOT NULL DEFAULT '',
  policy TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL
);
CREATE INDEX consents_person ON consents (person_id, created_at);

-- členství ve federaci po letech
CREATE TABLE memberships (
  id TEXT PRIMARY KEY,
  person_id TEXT NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  year INTEGER NOT NULL,
  member_no TEXT NOT NULL DEFAULT '',
  club TEXT NOT NULL DEFAULT '',
  fee INTEGER,
  paid INTEGER NOT NULL DEFAULT 0,
  paid_at INTEGER,
  note TEXT,
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL,
  UNIQUE (person_id, year)
);

ALTER TABLE races ADD COLUMN external INTEGER NOT NULL DEFAULT 0;     -- závod mimo aplikaci (jen v kalendáři / výsledky z importu)

ALTER TABLE categories ADD COLUMN code TEXT NOT NULL DEFAULT '';       -- základ kategorie: Děti, Open, Sport, ParaSup, Prone …
ALTER TABLE categories ADD COLUMN group_id TEXT;                      -- výchozí sada čísel
ALTER TABLE categories ADD COLUMN prone INTEGER NOT NULL DEFAULT 0;   -- skupina prone disciplín
ALTER TABLE start_groups ADD COLUMN name_en TEXT;

ALTER TABLE entries ADD COLUMN seq INTEGER NOT NULL DEFAULT 0;         -- pořadí přihlášky v závodě
ALTER TABLE entries ADD COLUMN pay_method TEXT NOT NULL DEFAULT '';    -- online | cash | ''
ALTER TABLE entries ADD COLUMN paid_at TEXT NOT NULL DEFAULT '';
ALTER TABLE entries ADD COLUMN discount TEXT NOT NULL DEFAULT '';
ALTER TABLE entries ADD COLUMN currency TEXT NOT NULL DEFAULT 'CZK';
ALTER TABLE entries ADD COLUMN team_name TEXT NOT NULL DEFAULT '';     -- tým / oddíl pro soutěž klubů
ALTER TABLE entries ADD COLUMN via TEXT NOT NULL DEFAULT '';           -- přihlásil (trenér, klub)
ALTER TABLE entries ADD COLUMN consent_photo INTEGER NOT NULL DEFAULT 0;
CREATE INDEX entries_person ON entries (person_id);

-- mapa ID z 0.21 → v2 (kind: user, club, person, race, entry, team …)
CREATE TABLE v1_map (kind TEXT NOT NULL, old_id TEXT NOT NULL, new_id TEXT NOT NULL, PRIMARY KEY (kind, old_id));
SQL);
};
