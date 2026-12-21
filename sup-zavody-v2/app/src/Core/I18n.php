<?php
declare(strict_types=1);

namespace Sup\Core;

/** Texty serveru (chyby, e-maily) v app/lang/<jazyk>.php; frontend má své v web/shared/i18n. */
final class I18n
{
    public const LANGS = ['cs', 'en'];
    private static string $lang = 'cs';
    private static array $dict = [];

    public static function set(string $lang): void { self::$lang = in_array($lang, self::LANGS, true) ? $lang : 'cs'; }
    public static function lang(): string { return self::$lang; }

    public static function t(string $key, array $p = []): string
    {
        $l = self::$lang;
        self::$dict[$l] ??= require APP_DIR . "/lang/$l.php";
        $s = self::$dict[$l][$key] ?? (self::$lang !== 'cs' ? self::tCs($key) : $key);
        foreach ($p as $k => $v) $s = str_replace('{' . $k . '}', (string)$v, $s);
        return $s;
    }

    private static function tCs(string $key): string
    {
        self::$dict['cs'] ??= require APP_DIR . '/lang/cs.php';
        return self::$dict['cs'][$key] ?? $key;
    }
}
