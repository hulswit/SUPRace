<?php
/**
 * 2.8.0 – skutečný způsob úhrady (entries.paid_how: transfer | cash | card; '' = nezaplaceno nebo neuvedeno), zvlášť od zvoleného
 * způsobu platby (pay_method). Dosavadní zaplacené přihlášky: z převodu 0.21 (paid_how), jinak odhad podle zvoleného způsobu.
 */
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec("ALTER TABLE entries ADD COLUMN paid_how TEXT NOT NULL DEFAULT ''");
    $file = DATA_DIR . '/' . \Sup\Domain\ImportV1::FILE;
    if (is_file($file)) {
        try {
            $v1 = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $map = ['prevod' => 'transfer', 'hotove' => 'cash', 'karta' => 'card'];
            $up = $db->prepare('UPDATE entries SET paid_how = ? WHERE paid = 1 AND id = (SELECT new_id FROM v1_map WHERE kind = ? AND old_id = ?)');
            foreach ($v1->query("SELECT id, paid_how FROM entries WHERE paid = 1 AND paid_how <> ''") as $r)
                if (isset($map[$r['paid_how']])) $up->execute([$map[$r['paid_how']], 'entry', (string)$r['id']]);
        } catch (\Throwable) { /* soubor převodu není databáze 0.21 – zůstane odhad */ }
    }
    $db->exec("UPDATE entries SET paid_how = CASE WHEN pay_method = 'online' THEN 'transfer' ELSE 'cash' END WHERE paid = 1 AND paid_how = ''");
};
