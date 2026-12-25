<?php
/**
 * PHP testy v2 (bez Composeru): php tests/php/run.php [filtr]. Každý soubor tests/php/*_test.php vrací pole 'název' => fn().
 * Každý test běží nad čistou databází v dočasné složce dat.
 */
declare(strict_types=1);

$tmp = sys_get_temp_dir() . '/sup2-test-' . getmypid();
putenv('SUP_DATA_DIR=' . $tmp);
putenv('SUP_OLD_DEFAULTS=1');   // 2.9.88: starší testy se starými výchozími hodnotami nového závodu (zz_vychozi_test je zapne)
require dirname(__DIR__, 2) . '/app/bootstrap.php';

final class T
{
    public static int $asserts = 0;
    public static function eq(mixed $exp, mixed $got, string $msg = ''): void
    {
        self::$asserts++;
        if ($exp !== $got) throw new RuntimeException(($msg ? "$msg: " : '') . 'čekáno ' . var_export($exp, true) . ', je ' . var_export($got, true));
    }
    public static function ok(bool $c, string $msg = ''): void { self::$asserts++; if (!$c) throw new RuntimeException($msg ?: 'podmínka neplatí'); }
    /** Očekává ApiError s kódem; vrátí ji. */
    public static function err(string $code, callable $fn): \Sup\Api\ApiError
    {
        self::$asserts++;
        try { $fn(); } catch (\Sup\Api\ApiError $e) { if ($e->errCode !== $code) throw new RuntimeException("čekána chyba $code, je {$e->errCode}: {$e->getMessage()}"); return $e; }
        throw new RuntimeException("čekána chyba $code, žádná nebyla");
    }
    /** Čistá instalace + přihlášený správce. */
    public static function fresh(bool $install = true): void
    {
        self::wipe();
        if (!$install) return;
        $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
        $me = \Sup\Api\Kernel::call('install', ['org_name' => 'Test', 'name' => 'Admin', 'email' => 'admin@example.cz', 'password' => 'Admin-heslo-1']);
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $me['csrf'];
    }
    public static function wipe(): void
    {
        global $tmp;
        if (is_dir($tmp)) { foreach (glob("$tmp/*") ?: [] as $f) self::rm($f); } else mkdir($tmp, 0770, true);
        \Sup\Core\Db::use("$tmp/sup.sqlite");
        \Sup\Core\Config::reset(); \Sup\Core\Auth::reset(); \Sup\Fed\PointSystems::reset(); \Sup\Fed\People::reset(); \Sup\Fed\Source::reset(); \Sup\Fed\Ranking::reset(); \Sup\Domain\Racers::reset(); \Sup\Core\I18n::set('cs');
        $_COOKIE = []; $_SERVER['REMOTE_ADDR'] = '127.0.0.' . random_int(1, 250); unset($_SERVER['HTTP_X_DEVICE']);
    }
    /** Smaže soubor nebo složku i s obsahem (2.9.16: videa v podsložkách). */
    public static function rm(string $f): void
    {
        if (is_dir($f) && !is_link($f)) { foreach (glob("$f/{,.}[!.]*", GLOB_BRACE) ?: [] as $x) self::rm($x); rmdir($f); } else @unlink($f);
    }
    /** Přihlásí jiného uživatele (nová relace). */
    public static function as(string $email, string $pw): void
    {
        $_COOKIE = []; \Sup\Core\Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
        $me = \Sup\Api\Kernel::call('login', ['email' => $email, 'password' => $pw]);
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $me['csrf'];
    }
}

$filter = $argv[1] ?? '';
$pass = 0; $fail = 0;
foreach (glob(__DIR__ . '/*_test.php') as $file) {
    $tests = require $file;
    foreach ($tests as $name => $fn) {
        $full = basename($file, '_test.php') . ' › ' . $name;
        if ($filter !== '' && !str_contains($full, $filter)) continue;
        T::wipe();
        try { $fn(); $pass++; echo "  ✓ $full\n"; }
        catch (\Throwable $e) {
            $fail++;
            $extra = $e instanceof \Sup\Api\ApiError && $e->fields ? ' ' . json_encode($e->fields, JSON_UNESCAPED_UNICODE) : '';
            $at = '';
            foreach ($e->getTrace() as $tr) if (str_contains($tr['file'] ?? '', '_test.php')) { $at = basename($tr['file']) . ':' . $tr['line']; break; }
            echo "  ✗ $full\n      " . $e->getMessage() . $extra . "\n      " . basename($e->getFile()) . ':' . $e->getLine() . ($at ? " ← $at" : '') . "\n";
        }
    }
}
if (is_dir($tmp)) T::rm($tmp);
echo "\nProšlo $pass, selhalo $fail (" . T::$asserts . " kontrol)\n";
exit($fail ? 1 : 0);
