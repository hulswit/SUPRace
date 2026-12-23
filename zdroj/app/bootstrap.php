<?php
/**
 * SUP závody v2 – společný start (api.php, stránky, install, testy, nástroje).
 * Kořen webu má být složka public/ (vlastní subdoména). Složka app/ a data nesmí být dostupné z webu.
 */
declare(strict_types=1);

const APP_VERSION = '2.9.68';
const APP_DIR = __DIR__;
define('ROOT_DIR', dirname(__DIR__));

/**
 * Složka s daty (databáze, config.json s tajným klíčem, nahrané soubory) – pořadí jako v 0.21:
 *   1. proměnná prostředí SUP_DATA_DIR (testy, vlastní nastavení serveru),
 *   2. soubor data-path.php v kořeni aplikace (vrací cestu; v zipu není, aktualizace ho nepřepíše),
 *   3. složka sup-data-v2 vedle složky aplikace (mimo web – najde se sama podle config.json nebo značky .sup-data),
 *   4. složka data/ uvnitř aplikace (výchozí po instalaci; Přehled → Umístění dat ji přesune mimo web).
 * DATA_LOC = env | path | sibling | inside.
 */
if (!function_exists('sup_data_dir')) {
    /** @return array{0: string, 1: string} [cesta bez koncového lomítka, odkud] */
    function sup_data_dir(string $root, mixed $env = null): array
    {
        $trim = fn(string $p) => rtrim($p, '/\\');
        if (is_string($env) && trim($env) !== '') return [$trim(trim($env)), 'env'];
        $ptr = $root . '/data-path.php';
        if (is_file($ptr)) {
            $p = (static function (string $f) { return include $f; })($ptr);
            if (is_string($p) && trim($p) !== '') return [$trim(trim($p)), 'path'];
        }
        $sib = dirname($root) . '/sup-data-v2';
        if (@is_file($sib . '/config.json') || @is_file($sib . '/.sup-data')) return [$sib, 'sibling'];   // @: open_basedir může přístup mimo web zakázat
        return [$root . '/data', 'inside'];
    }
}
[$supDataDir, $supDataLoc] = sup_data_dir(ROOT_DIR, getenv('SUP_DATA_DIR'));
define('DATA_DIR', $supDataDir);
define('DATA_LOC', $supDataLoc);
unset($supDataDir, $supDataLoc);

date_default_timezone_set('Europe/Prague');
mb_internal_encoding('UTF-8');

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'Sup\\', 4) !== 0) return;
    $file = APP_DIR . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) require $file;
});
