<?php
/**
 * 2.9.96 – důvod kontroly přihlášky (nesoulad s databází závodníků – jméno, ročník, členské číslo)
 * a pozvánky uživatelů e-mailem (jednorázový odkaz pro nastavení hesla; v databázi jen otisk).
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $cols = array_column($db->query('PRAGMA table_info(entries)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('check_why', $cols, true)) $db->exec('ALTER TABLE entries ADD COLUMN check_why TEXT');
    $db->exec('CREATE TABLE IF NOT EXISTS user_tokens (
        id TEXT PRIMARY KEY,                       -- sha256 tokenu
        user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        kind TEXT NOT NULL DEFAULT \'invite\',
        created_at INTEGER NOT NULL,
        expires_at INTEGER NOT NULL
    )');
};
