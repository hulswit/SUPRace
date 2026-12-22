<?php
/**
 * 2.9.46 – PINy jako ve staré verzi: druh (timing = časomíra, manage = správa jednoho závodu) a zašifrovaný PIN, aby ho pořadatel
 * mohl znovu zobrazit (sodium secretbox klíčem z tajemství instalace; přihlášení dál ověřuje otisk pin_hash).
 * Dřívější PINy jsou časomíra a zobrazit je nejde (čitelný PIN se neukládal).
 */
declare(strict_types=1);

return static function (PDO $db): void {
    // 2.9.49: sloupec, který už existuje (souběžné spuštění), se přeskočí
    $have = array_column($db->query('PRAGMA table_info(pins)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('kind', $have, true)) $db->exec("ALTER TABLE pins ADD COLUMN kind TEXT NOT NULL DEFAULT 'timing'");
    if (!in_array('pin_enc', $have, true)) $db->exec("ALTER TABLE pins ADD COLUMN pin_enc TEXT NOT NULL DEFAULT ''");
};
