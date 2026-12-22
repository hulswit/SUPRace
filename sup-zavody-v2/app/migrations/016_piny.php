<?php
/**
 * 2.9.46 – PINy jako ve staré verzi: druh (timing = časomíra, manage = správa jednoho závodu) a zašifrovaný PIN, aby ho pořadatel
 * mohl znovu zobrazit (sodium secretbox klíčem z tajemství instalace; přihlášení dál ověřuje otisk pin_hash).
 * Dřívější PINy jsou časomíra a zobrazit je nejde (čitelný PIN se neukládal).
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec("ALTER TABLE pins ADD COLUMN kind TEXT NOT NULL DEFAULT 'timing'");
    $db->exec("ALTER TABLE pins ADD COLUMN pin_enc TEXT NOT NULL DEFAULT ''");
};
