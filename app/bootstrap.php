<?php
/**
 * SUP závody v2 – společný start (api.php, stránky, install, testy, nástroje).
 * Kořen webu má být složka public/ (vlastní subdoména). Složka app/ a data nesmí být dostupné z webu.
 */
declare(strict_types=1);

const APP_VERSION = '2.0.0';
const APP_DIR = __DIR__;
define('ROOT_DIR', dirname(__DIR__));

/**
 * Složka s daty: proměnná prostředí SUP_DATA_DIR → soubor data-path.php v kořeni (vrací cestu) → ROOT/data.
 * Při kořeni webu = public/ je ROOT/data mimo web.
 */
(static function (): void {
    $dir = getenv('SUP_DATA_DIR') ?: '';
    if ($dir === '' && is_file(ROOT_DIR . '/data-path.php')) $dir = (string)(require ROOT_DIR . '/data-path.php');
    if ($dir === '') $dir = ROOT_DIR . '/data';
    define('DATA_DIR', rtrim($dir, '/\\'));
})();

date_default_timezone_set('Europe/Prague');
mb_internal_encoding('UTF-8');

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'Sup\\', 4) !== 0) return;
    $file = APP_DIR . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) require $file;
});
