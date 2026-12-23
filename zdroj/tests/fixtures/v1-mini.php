<?php
declare(strict_types=1);

/** Malá databáze ve tvaru 0.21 (jen sloupce, které převod čte). */
function pv_make(string $path): void
{
    @unlink($path);
    $db = new PDO('sqlite:' . $path);
    $db->exec(<<<'SQL'
CREATE TABLE schema_version (version INTEGER);
INSERT INTO schema_version VALUES (45);
CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT);
INSERT INTO settings VALUES ('org_name', 'Česká Federace Surf & SUP'), ('color_brand', '#000000'), ('smtp_pass', 'tajne');
CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, name TEXT, role TEXT, password_hash TEXT, active INTEGER, last_login_at INTEGER, created_at INTEGER, updated_at INTEGER);
INSERT INTO users VALUES (1, 'Admin@example.cz', 'Admin', 'admin', '$2y$11$abcdefghijklmnopqrstuuJ4cG2v0y6Hcd3q2vZ8i5aYz5Q7qG4W', 1, NULL, 1700000000, 1700000000),
  (2, 'org@example.cz', 'Olga', 'organizer', '$2y$11$abcdefghijklmnopqrstuuJ4cG2v0y6Hcd3q2vZ8i5aYz5Q7qG4W', 1, NULL, 1700000000, 1700000000),
  (3, 'bez@example.cz', 'Bez hesla', 'organizer', NULL, 1, NULL, 1700000000, 1700000000);
CREATE TABLE clubs (id INTEGER PRIMARY KEY, name TEXT, name_norm TEXT, created_at INTEGER);
INSERT INTO clubs VALUES (1, 'JBC SUP Club', 'jbc sup club', 1700000000);
CREATE TABLE club_aliases (alias_norm TEXT PRIMARY KEY, alias TEXT, club_id INTEGER, created_by TEXT, created_at INTEGER);
INSERT INTO club_aliases VALUES ('jbc', 'JBC', 1, '', 1700000000);
CREATE TABLE persons (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, birth_year INTEGER, gender TEXT, nat TEXT, club TEXT, club_id INTEGER,
  email TEXT, phone TEXT, photo TEXT, consent_public INTEGER, consent_gdpr INTEGER, consent_photo INTEGER, member INTEGER, member_no TEXT,
  merged_into INTEGER, source TEXT, note TEXT, created_at INTEGER, updated_at INTEGER, para_class TEXT);
INSERT INTO persons VALUES
  (1, 'Adam', 'Adámek', 1990, 'M', 'CZE', 'JBC SUP Club', 1, '', '', '', 1, 1, 1, 1, '123', NULL, 'registry', NULL, 1700000000, 1700000000, ''),
  (2, 'Eva', 'Erbenová', 1992, 'F', 'CZE', 'Kotva', NULL, 'eva@example.cz', '777', '', NULL, NULL, NULL, 0, '', NULL, 'entry', 'poznámka', 1700000001, 1700000001, ''),
  (3, 'Adam', 'Adamek', 1990, 'M', 'CZE', '', NULL, '', '', '', 1, 1, 0, 0, '', 1, 'ext', NULL, 1700000002, 1700000002, ''),
  (4, 'Petr', 'Para', 1985, 'M', 'POL', 'Bez oddílu', NULL, '', '', '', 0, 1, 0, 0, '', NULL, 'entry', NULL, 1700000003, 1700000003, '');
CREATE TABLE memberships (id INTEGER PRIMARY KEY, person_id INTEGER, year INTEGER, member_no TEXT, club TEXT, fee INTEGER, paid INTEGER, paid_at INTEGER, note TEXT, created_at INTEGER, updated_at INTEGER);
INSERT INTO memberships VALUES (1, 1, 2026, '123', 'JBC SUP Club', 500, 1, 1700000000, NULL, 1700000000, 1700000000);
CREATE TABLE races (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, date_from TEXT, date_to TEXT, place TEXT, status TEXT, note TEXT, created_at INTEGER, updated_at INTEGER,
  settings TEXT, external INTEGER, country TEXT);
INSERT INTO races VALUES
  (10, 'jbc-2027', 'JBC SUP Race 2027', '2030-06-19', '2030-06-20', 'Mšeno', 'active', NULL, 1700000000, 1700000000,
   '{"discs":["S","T","L","PT"],"reg_online":true,"reg_until":"2030-06-18T20:00","relay":{"on":true},"fmt":{"S":{"size":8}},"description":"Popis"}', 0, ''),
  (11, 'stary', 'Starý externí', '2024-05-01', NULL, '', 'archive', NULL, 1700000000, 1700000000, '{"discs":["S"]}', 1, 'POL');
CREATE TABLE race_users (race_id INTEGER, user_id INTEGER);
INSERT INTO race_users VALUES (10, 2);
CREATE TABLE entries (id INTEGER PRIMARY KEY, race_id INTEGER, seq INTEGER, category TEXT, gender TEXT, start_no INTEGER, email TEXT, phone TEXT,
  consent_public INTEGER, consent_photo INTEGER, source TEXT, registered_at INTEGER, status TEXT, removed TEXT, note TEXT, pay_method TEXT, discount TEXT,
  paid INTEGER, paid_at TEXT, paid_vs TEXT, vs TEXT, updated_at INTEGER, person_id INTEGER, para_class TEXT, via TEXT, currency TEXT, cteam TEXT);
INSERT INTO entries VALUES
  (100, 10, 1, 'Open', 'M', 5, '', '', 1, 1, 'web', 1700000100, 'OK', '', 'pozdě', 'online', '', 1, '2027-01-01', '', '3270001', 1700000100, 3, '', '', 'CZK', 'Tým A'),
  (101, 10, 2, 'Open', 'F', 5, 'eva2@example.cz', '', 0, 0, 'bulk', 1700000200, 'OK', '', NULL, '', 'osvobozen', 0, '', '', '', 1700000200, 2, '', 'trenér X', 'CZK', ''),
  (102, 10, 3, 'ParaSup', 'M', 1, 'petr@example.cz', '', 0, 0, 'manual', 1700000300, 'CHECK', 'DEL', NULL, '', '', 0, '', '', '', 1700000300, 4, 'PD3', '', 'CZK', '');
CREATE TABLE entry_discs (entry_id INTEGER, disc TEXT);
INSERT INTO entry_discs VALUES (100, 'S'), (100, 'L'), (100, 'PT'), (101, 'T'), (102, 'S');
CREATE TABLE relay_teams (id INTEGER PRIMARY KEY, race_id INTEGER, name TEXT, members TEXT, created_at INTEGER);
INSERT INTO relay_teams VALUES (1, 10, 'Jahody', '[100,101]', 1700000400);
CREATE TABLE consents (id INTEGER PRIMARY KEY, person_id INTEGER, kind TEXT, value INTEGER, source TEXT, race_id INTEGER, entry_id INTEGER, actor TEXT, policy TEXT, created_at INTEGER);
INSERT INTO consents VALUES (1, 3, 'public', 1, 'web', 10, 100, 'web', 'v1', 1700000100), (2, 1, 'gdpr', 1, 'registry', NULL, NULL, 'admin', '', 1699999999);
SQL);
    // 2.9.1: účty závodníků (účet 1 → sloučená osoba 3 = Adámek, účet 2 nepotvrzený, účet 3 vypnutý)
    $db->exec("CREATE TABLE racer_accounts (id INTEGER PRIMARY KEY, email TEXT, password_hash TEXT, active INTEGER, verified_at INTEGER, pending_email TEXT, lang TEXT, last_login_at INTEGER, created_at INTEGER, updated_at INTEGER)");
    $db->exec("CREATE TABLE person_accounts (id INTEGER PRIMARY KEY, user_id INTEGER, person_id INTEGER, relation TEXT, verified_at INTEGER, created_at INTEGER)");
    $db->exec("CREATE TABLE person_changes (id INTEGER PRIMARY KEY, person_id INTEGER, field TEXT, old_value TEXT, new_value TEXT, status TEXT, requested_by TEXT, user_id INTEGER, note TEXT, created_at INTEGER, resolved_at INTEGER, resolved_by TEXT)");
    $st = $db->prepare('INSERT INTO racer_accounts VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $st->execute([1, 'Adam@Example.cz', password_hash('Zavodnik-heslo-1', PASSWORD_BCRYPT), 1, 1700000500, '', 'en', 1700000600, 1700000500, 1700000500]);
    $st->execute([2, 'novy@example.cz', password_hash('Zavodnik-heslo-2', PASSWORD_BCRYPT), 1, null, '', 'cs', null, 1700000700, 1700000700]);
    $st->execute([3, 'pryc@example.cz', null, 0, 1700000500, '', 'cs', null, 1700000500, 1700000500]);
    $db->exec("INSERT INTO person_accounts VALUES (1, 1, 3, 'self', 1700000500, 1700000500)");
    $db->exec("INSERT INTO person_changes VALUES (1, 1, 'birth_year', '1990', '1991', 'open', 'závodník', 1, 'překlep', 1700000800, NULL, ''), (2, 2, 'first_name', 'Eva', 'Evička', 'done', '', NULL, '', 1700000800, 1700000900, 'admin')");
    // 2.9.2: trenér (účet 1 spravuje JBC) a odkaz pro klub na závod 10 (token 'ab' × 24)
    $db->exec("CREATE TABLE club_coaches (id INTEGER PRIMARY KEY, account_id INTEGER, club TEXT, club_key TEXT, status TEXT, note TEXT, answer TEXT, created_at INTEGER, resolved_at INTEGER, resolved_by TEXT)");
    $db->exec("CREATE TABLE club_links (id INTEGER PRIMARY KEY, race_id INTEGER, club TEXT, token_hash TEXT, created_by TEXT, created_at INTEGER, expires_at INTEGER, revoked_at INTEGER, used_at INTEGER)");
    $db->exec("INSERT INTO club_coaches VALUES (1, 1, 'JBC SUP Club', 'jbc sup club', 'active', '', '', 1700000900, 1700000950, 'admin'), (2, 3, 'Kotva', 'kotva', 'open', '', '', 1700000900, NULL, '')");
    $db->exec("INSERT INTO club_links VALUES (1, 10, 'JBC SUP Club', '" . hash('sha256', str_repeat('ab', 24)) . "', 'admin', 1700000900, " . (time() + 86400 * 30) . ", NULL, NULL)");
}

// php tests/fixtures/v1-mini.php <soubor> – vytvoří malou databázi 0.21 (pro e2e test převodu)
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) pv_make($argv[1] ?? 'v1-mini.sqlite');


