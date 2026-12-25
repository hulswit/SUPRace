<?php
/**
 * 2.9.91 – možné duplicity závodníků a návrhy na sloučení klubů (jako 0.21): dvojice osob označené „nejde o duplicitu“
 * a dvojice zápisů klubů (normalizovaný název) označené „nejde o stejný klub“ se už nenabízejí.
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('CREATE TABLE IF NOT EXISTS person_not_dup (a TEXT NOT NULL, b TEXT NOT NULL, created_by TEXT NOT NULL DEFAULT \'\', created_at INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (a, b))');
    $db->exec('CREATE TABLE IF NOT EXISTS club_not_same (a TEXT NOT NULL, b TEXT NOT NULL, created_by TEXT NOT NULL DEFAULT \'\', created_at INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (a, b))');
};
