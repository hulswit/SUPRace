<?php
/**
 * 2.9.1 – účty závodníků na veřejném webu (jako 0.21): vlastní tabulky oddělené od účtů administrace (users).
 * Účet se váže na osobu registru (person_id), relace a jednorázové odkazy mají v databázi jen hash.
 * person_changes = žádosti závodníků o opravu údajů (jméno, ročník, pohlaví) a o propojení účtu se záznamem (claim).
 * persons.photo = fotka závodníka (soubor v DATA_DIR/photos, zobrazuje se jen se souhlasem).
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE racer_accounts (
  id TEXT PRIMARY KEY,
  email TEXT NOT NULL UNIQUE COLLATE NOCASE,
  pw_hash TEXT,
  active INTEGER NOT NULL DEFAULT 1,
  verified_at INTEGER,
  pending_email TEXT NOT NULL DEFAULT '',
  lang TEXT NOT NULL DEFAULT 'cs',
  person_id TEXT REFERENCES persons(id) ON DELETE SET NULL,
  last_login INTEGER,
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL
);
CREATE UNIQUE INDEX racer_accounts_person ON racer_accounts (person_id) WHERE person_id IS NOT NULL;

CREATE TABLE racer_sessions (
  id TEXT PRIMARY KEY,                 -- sha256 tokenu z cookie
  account_id TEXT NOT NULL REFERENCES racer_accounts(id) ON DELETE CASCADE,
  csrf TEXT NOT NULL,
  ip TEXT NOT NULL DEFAULT '',
  ua TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  seen_at INTEGER NOT NULL,
  expires_at INTEGER NOT NULL
);
CREATE INDEX racer_sessions_acc ON racer_sessions (account_id);

-- jednorázové odkazy: setup (heslo z přihlášky), verify (nový účet), login, reset, email (změna e-mailu)
CREATE TABLE racer_tokens (
  id TEXT PRIMARY KEY,                 -- sha256 tokenu
  account_id TEXT NOT NULL REFERENCES racer_accounts(id) ON DELETE CASCADE,
  purpose TEXT NOT NULL,
  data TEXT,
  expires_at INTEGER NOT NULL,
  used_at INTEGER,
  created_at INTEGER NOT NULL
);
CREATE INDEX racer_tokens_acc ON racer_tokens (account_id, purpose);

CREATE TABLE person_changes (
  id TEXT PRIMARY KEY,
  person_id TEXT NOT NULL REFERENCES persons(id) ON DELETE CASCADE,
  account_id TEXT,
  field TEXT NOT NULL,                 -- first_name | last_name | birth_year | gender | claim
  old_value TEXT NOT NULL DEFAULT '',
  new_value TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open','done','rejected','dropped')),
  note TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  resolved_at INTEGER,
  resolved_by TEXT NOT NULL DEFAULT ''
);
CREATE INDEX person_changes_open ON person_changes (status, created_at);

ALTER TABLE persons ADD COLUMN photo TEXT;
SQL);
};
