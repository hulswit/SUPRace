<?php
/**
 * 2.9.80 – čipová časomíra (etapa 1): číslo čipu u přihlášky (entries.chip, v závodě jedinečné) a surové průjezdy čipů (chip_reads).
 * Průjezd = čip, čas podle hodin serveru (at_ms) i dekodéru (raw_ms), místo (loc), zdroj; stav vyhodnocení a vytvořená událost časomíry.
 * Nastavení formátu a pravidel je v nastavení závodu (settings.chip) – bez tabulky.
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $have = array_column($db->query('PRAGMA table_info(entries)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('chip', $have, true)) $db->exec('ALTER TABLE entries ADD COLUMN chip TEXT');
    $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_entries_chip ON entries(race_id, chip) WHERE chip IS NOT NULL');
    $db->exec('CREATE TABLE IF NOT EXISTS chip_reads (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        race_id TEXT NOT NULL REFERENCES races(id) ON DELETE CASCADE,
        chip TEXT NOT NULL,
        at_ms INTEGER NOT NULL,
        raw_ms INTEGER NOT NULL,
        loc TEXT NOT NULL DEFAULT \'\',
        src TEXT NOT NULL DEFAULT \'\',
        status TEXT NOT NULL DEFAULT \'\',
        event_ref TEXT,
        created_at INTEGER NOT NULL
    )');
    $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_chip_reads_u ON chip_reads(race_id, chip, raw_ms, loc)');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_chip_reads_race ON chip_reads(race_id, at_ms)');
};
