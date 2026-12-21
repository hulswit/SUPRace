<?php
declare(strict_types=1);

namespace Sup\Ops;

use PDO;
use Sup\Api\ApiError;
use Sup\Core\Audit;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Maintenance;
use Sup\Core\Ulid;

/**
 * Umístění dat (jako v 0.21): kde je složka s daty, jestli je dostupná z webu, a přesun z data/ uvnitř aplikace do složky mimo web.
 * Výchozí cíl je sup-data-v2 vedle aplikace (bootstrap ji najde sám); jiné místo se zapíše do data-path.php. Jen jedním směrem.
 *
 * Přesun: kontrola cíle → údržba → kopie souborů do dočasné složky → pod zámkem zápisu kopie databáze a ověření (integrita, počty)
 * → přejmenování na cíl a ověření, že ho aplikace najde → stará složka se přejmenuje na data-stara-RRRRMMDD (z webu zakázaná).
 * Když cokoli selže, nic se nezmění.
 */
final class DataDir
{
    public const OLD_RE = '/^data-stara-\d{8}(-\d+)?$/';
    public const SIBLING = 'sup-data-v2';
    private const SKIP = ['sup.sqlite', 'sup.sqlite-wal', 'sup.sqlite-shm', 'sup.sqlite-journal'];
    private const COUNT = ['races', 'entries', 'persons', 'users', 'audit', 'consents'];

    /** Normalizovaná absolutní cesta (i neexistující – podle nejbližší existující nadřazené složky). */
    public static function norm(string $p): string
    {
        $p = rtrim(str_replace('\\', '/', $p), '/');
        if ($p === '') return '';
        if (($r = @realpath($p)) !== false) return rtrim(str_replace('\\', '/', $r), '/');
        $tail = [];
        while ($p !== '' && $p !== '.' && @realpath($p) === false) {
            $tail[] = basename($p);
            $up = dirname($p);
            if ($up === $p) break;
            $p = $up;
        }
        $base = @realpath($p);
        $base = $base === false ? $p : rtrim(str_replace('\\', '/', $base), '/');
        return $base . ($tail ? '/' . implode('/', array_reverse($tail)) : '');
    }

    private static function under(string $path, string $dir): bool
    {
        $path = self::norm($path); $dir = self::norm($dir);
        return $dir !== '' && ($path === $dir || str_starts_with($path . '/', $dir . '/'));
    }

    /** Kořen webu podle serveru (v příkazové řádce neznámý = null). */
    public static function docRoot(): ?string
    {
        $d = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
        return $d !== '' && @is_dir($d) ? self::norm($d) : null;
    }

    /** Leží cesta v kořeni webu? null = nelze zjistit. */
    public static function inWeb(string $path): ?bool
    {
        $d = self::docRoot();
        return $d === null ? null : self::under($path, $d);
    }

    public static function basedirOk(string $path): bool
    {
        $b = trim((string)ini_get('open_basedir'));
        if ($b === '') return true;
        foreach (explode(PATH_SEPARATOR, $b) as $dir) if (trim($dir) !== '' && self::under($path, trim($dir))) return true;
        return false;
    }

    /** Výchozí cíl: sup-data-v2 vedle aplikace; leží-li ještě v kořeni webu (aplikace v podsložce webu), o úroveň výš. */
    public static function suggest(string $root = ROOT_DIR): string
    {
        $sib = dirname($root) . '/' . self::SIBLING;
        if (self::inWeb($sib) === true) {
            $up = dirname($root, 2) . '/' . self::SIBLING;
            if (self::inWeb($up) === false) return self::norm($up);
        }
        return self::norm($sib);
    }

    public static function isDefault(string $target, string $root = ROOT_DIR): bool
    {
        return self::norm($target) === self::norm(dirname($root) . '/' . self::SIBLING);
    }

    /** @return array{0: int, 1: int} velikost a počet souborů */
    private static function measure(string $dir, bool $skip = true): array
    {
        $size = 0; $n = 0;
        foreach (self::files($dir, $skip) as $rel) { $n++; $size += (int)@filesize("$dir/$rel"); }
        return [$size, $n];
    }

    /** @return list<string> relativní cesty souborů (bez databáze, je-li $skip) */
    private static function files(string $dir, bool $skip = true, string $rel = ''): array
    {
        $out = [];
        foreach (@scandir($dir . ($rel === '' ? '' : "/$rel")) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            $r = $rel === '' ? $f : "$rel/$f";
            $full = "$dir/$r";
            if (is_link($full)) continue;
            if (is_dir($full)) { $out = array_merge($out, self::files($dir, $skip, $r)); continue; }
            if ($skip && ($rel === '' && in_array($f, self::SKIP, true) || str_ends_with($f, '.tmp') || str_ends_with($f, '.part'))) continue;
            $out[] = $r;
        }
        return $out;
    }

    private static function mb(int $b): string
    {
        return $b >= 1048576 ? number_format($b / 1048576, 1, ',', ' ') . ' MB' : max(1, (int)round($b / 1024)) . ' kB';
    }

    /** Kontrola cíle: list<{ok, label, msg, warn}>. */
    public static function check(string $target, string $root = ROOT_DIR, string $from = DATA_DIR): array
    {
        $t = self::norm($target);
        $c = [];
        $item = fn(bool $ok, string $label, string $msg, bool $warn = false) => ['ok' => $ok, 'label' => I18n::t('dd.' . $label), 'msg' => $msg, 'warn' => $warn];
        $abs = $t !== '' && ($t[0] === '/' || preg_match('~^[A-Za-z]:/~', $t));
        $c[] = $item((bool)$abs, 'path', $abs ? $t : I18n::t('dd.path_abs'));
        if (!$abs) return $c;
        $inApp = self::under($t, $root);
        $c[] = $item(!$inApp, 'outside_app', $inApp ? I18n::t('dd.in_app') : I18n::t('yes'));
        $web = self::inWeb($t);
        $c[] = $item($web !== true, 'outside_web', $web === null ? I18n::t('dd.web_unknown') : ($web ? I18n::t('dd.in_web', ['d' => self::docRoot()]) : I18n::t('dd.not_web')), $web === null);
        $bd = self::basedirOk($t);
        $c[] = $item($bd, 'basedir', $bd ? I18n::t('yes') : I18n::t('dd.basedir_no', ['b' => ini_get('open_basedir')]));
        if (!$bd) return $c;
        $exists = @file_exists($t);
        $empty = $exists && is_dir($t) && count(array_diff(scandir($t) ?: [], ['.', '..'])) === 0;
        $c[] = $item(!$exists || $empty, 'target', !$exists ? I18n::t('dd.new') : ($empty ? I18n::t('dd.empty') : I18n::t('dd.not_empty')));
        $parent = dirname($t);
        $pw = @is_dir($parent) && @is_writable($parent);
        $c[] = $item($pw || ($exists && @is_writable($t)), 'write', $pw ? I18n::t('dd.write_ok', ['p' => $parent]) : I18n::t('dd.write_no', ['p' => $parent]));
        if ($pw || ($exists && @is_writable($t))) {
            [$size] = self::measure($from, false);
            $free = @disk_free_space($exists ? $t : $parent);
            $ok = $free === false || $free > $size * 1.2 + 5e6;
            $c[] = $item($ok, 'space', I18n::t('dd.space_msg', ['s' => self::mb($size)]) . ($free === false ? '' : ', ' . I18n::t('dd.free', ['f' => self::mb((int)$free)])));
        }
        return $c;
    }

    public static function checkOk(array $c): bool { return !array_filter($c, fn($x) => !$x['ok']); }

    /** Staré složky po přesunu (data-stara-…) v kořeni aplikace. */
    public static function olds(string $root = ROOT_DIR): array
    {
        $out = [];
        foreach (@scandir($root) ?: [] as $f) if (preg_match(self::OLD_RE, $f) && is_dir("$root/$f")) {
            [$size, $n] = self::measure("$root/$f", false);
            $out[] = ['name' => $f, 'size' => $size, 'files' => $n];
        }
        return $out;
    }

    public static function info(): array
    {
        $web = DATA_LOC === 'inside' && self::docRoot() === null ? null : self::inWeb(DATA_DIR);
        $target = self::suggest();
        return [
            'path' => self::norm(DATA_DIR), 'loc' => DATA_LOC, 'web' => $web, 'doc_root' => self::docRoot(),
            'can_move' => DATA_LOC === 'inside', 'target' => $target, 'default' => self::norm(dirname(ROOT_DIR) . '/' . self::SIBLING),
            'check' => DATA_LOC === 'inside' ? self::check($target) : [], 'old' => self::olds(), 'basedir' => (string)ini_get('open_basedir'),
        ];
    }

    /** Upozornění pro Přehled (null = v pořádku). */
    public static function warning(): ?string
    {
        if (DATA_LOC !== 'inside') return self::inWeb(DATA_DIR) === true ? I18n::t('dd.warn_web') : null;
        return I18n::t('dd.warn_inside');
    }

    private static function protect(string $dir): void
    {
        if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "# Složka s databází – z webu nesmí být dostupná\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        if (!is_file("$dir/index.html")) @file_put_contents("$dir/index.html", '');
    }

    /** Značka složky s daty (podle ní ji bootstrap pozná i bez config.json) + ochrana pro web. */
    public static function mark(string $dir): void
    {
        @file_put_contents("$dir/.sup-data", "Složka s daty aplikace SUP závody v2 (databáze, konfigurace, nahrané soubory). Nemazat.\n");
        self::protect($dir);
    }

    private static function rrmdir(string $dir): void
    {
        foreach (@scandir($dir) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            $p = "$dir/$f";
            if (is_dir($p) && !is_link($p)) self::rrmdir($p); else @unlink($p);
        }
        @rmdir($dir);
    }

    /**
     * Přesun dat z data/ uvnitř aplikace do $target. Vrací {target, old, pointer, steps}.
     * $root, $from a $loc jsou parametry kvůli testům (jinak ROOT_DIR, DATA_DIR, DATA_LOC).
     */
    public static function move(string $target, string $by, string $root = ROOT_DIR, string $from = DATA_DIR, string $loc = DATA_LOC): array
    {
        if ($loc !== 'inside') throw new ApiError('VALIDATION', I18n::t('dd.already', ['p' => self::norm($from)]));
        $t = self::norm($target !== '' ? $target : self::suggest($root));
        $chk = self::check($t, $root, $from);
        if (!self::checkOk($chk)) throw new ApiError('VALIDATION', I18n::t('dd.bad_target') . ' ' . implode('; ', array_map(fn($x) => $x['label'] . ' – ' . $x['msg'], array_filter($chk, fn($x) => !$x['ok']))));
        $steps = [];
        $maintFile = "$from/maintenance.json";
        $wasMaint = is_file($maintFile);
        if (!$wasMaint) { @file_put_contents($maintFile, json_encode(['since' => time(), 'by' => $by, 'reason' => 'data-move'])); $steps[] = I18n::t('dd.s_maint'); }
        Audit::log('ops.data_move', null, ['from' => self::norm($from), 'to' => $t]);
        $tmp = $t . '.tmp-' . bin2hex(random_bytes(3));
        $pdo = Db::pdo();
        $locked = false;
        try {
            if (!@mkdir($tmp, 0770, true) && !is_dir($tmp)) throw new \RuntimeException(I18n::t('dd.e_mkdir', ['p' => $tmp]));
            $copied = 0;
            foreach (self::files($from) as $rel) {
                if (!$wasMaint && $rel === 'maintenance.json') continue;
                $dst = "$tmp/$rel";
                if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0770, true) && !is_dir(dirname($dst))) throw new \RuntimeException(I18n::t('dd.e_mkdir', ['p' => dirname($dst)]));
                if (!@copy("$from/$rel", $dst)) throw new \RuntimeException(I18n::t('dd.e_copy', ['f' => $rel]));
                $copied++;
            }
            $steps[] = I18n::t('dd.s_files', ['n' => $copied]);
            self::mark($tmp);
            // databáze pod zámkem zápisu – od teď do přepnutí nikdo nezapisuje
            $live = "$from/sup.sqlite";
            $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
            $pdo->exec('BEGIN IMMEDIATE');
            $locked = true;
            if (!@copy($live, "$tmp/sup.sqlite")) throw new \RuntimeException(I18n::t('dd.e_db'));
            if (is_file("$live-wal") && filesize("$live-wal") > 0 && !@copy("$live-wal", "$tmp/sup.sqlite-wal")) throw new \RuntimeException(I18n::t('dd.e_db'));
            $c = new PDO('sqlite:' . $tmp . '/sup.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $c->exec('PRAGMA wal_checkpoint(TRUNCATE)');
            $ok = (string)$c->query('PRAGMA quick_check')->fetchColumn();
            if ($ok !== 'ok') throw new \RuntimeException(I18n::t('dd.e_corrupt', ['e' => $ok]));
            foreach (self::COUNT as $tb) {
                $a = (int)$pdo->query("SELECT COUNT(*) FROM $tb")->fetchColumn();
                $b = (int)$c->query("SELECT COUNT(*) FROM $tb")->fetchColumn();
                if ($a !== $b) throw new \RuntimeException(I18n::t('dd.e_count', ['t' => $tb, 'a' => $a, 'b' => $b]));
            }
            $c = null;
            @unlink("$tmp/sup.sqlite-wal"); @unlink("$tmp/sup.sqlite-shm");
            $missing = array_filter(self::files($from), fn($rel) => ($wasMaint || $rel !== 'maintenance.json') && !is_file("$tmp/$rel"));
            if ($missing) throw new \RuntimeException(I18n::t('dd.e_files', ['f' => implode(', ', array_slice($missing, 0, 5))]));
            $steps[] = I18n::t('dd.s_db');
            // přepnutí: přejmenovat na cíl (+ data-path.php pro jiné než výchozí místo) a ověřit, že ho aplikace najde
            if (is_dir($t) && !@rmdir($t)) throw new \RuntimeException(I18n::t('dd.e_replace'));
            if (!@rename($tmp, $t)) throw new \RuntimeException(I18n::t('dd.e_rename', ['p' => $t]));
            $pointer = false;
            if (!self::isDefault($t, $root)) {
                $php = "<?php\n// Složka s daty aplikace (Přehled → Umístění dat). Smazáním se aplikace vrátí ke složce " . self::SIBLING . " vedle aplikace nebo data/.\nreturn " . var_export($t, true) . ";\n";
                if (@file_put_contents("$root/data-path.php", $php) === false) { @rename($t, $tmp); throw new \RuntimeException(I18n::t('dd.e_pointer')); }
                if (function_exists('opcache_invalidate')) @opcache_invalidate("$root/data-path.php", true);
                $pointer = true;
            }
            [$found] = sup_data_dir($root, null);
            if (self::norm($found) !== $t) {
                if ($pointer) @unlink("$root/data-path.php");
                @rename($t, $tmp);
                throw new \RuntimeException(I18n::t('dd.e_found', ['p' => $found]));
            }
            $pdo->exec('COMMIT');
            $locked = false;
            $steps[] = I18n::t('dd.s_switched', ['p' => $t]);
        } catch (\Throwable $e) {
            if ($locked) { try { $pdo->exec('ROLLBACK'); } catch (\Throwable) { } }
            if (is_dir($tmp)) self::rrmdir($tmp);
            if (!$wasMaint) @unlink($maintFile);
            Audit::log('ops.data_move_fail', null, ['to' => $t, 'error' => $e->getMessage()]);
            throw $e instanceof ApiError ? $e : new ApiError('SERVER', I18n::t('dd.failed', ['e' => $e->getMessage()]));
        }
        // stará složka: údržba v ní zůstane (staré požadavky nezapíšou), přejmenuje se a zakáže pro web
        $old = 'data-stara-' . date('Ymd');
        for ($i = 2; file_exists("$root/$old"); $i++) $old = 'data-stara-' . date('Ymd') . "-$i";
        $renamed = @rename($from, "$root/$old");
        if ($renamed) self::protect("$root/$old");
        // záznam do nové databáze
        try {
            $n = new PDO('sqlite:' . $t . '/sup.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $n->prepare('INSERT INTO audit (id, at, actor, race_id, action, target, data) VALUES (?, ?, ?, NULL, ?, NULL, ?)')
                ->execute([Ulid::new(), time(), $by, 'ops.data_moved', json_encode(['to' => $t, 'old' => $renamed ? $old : self::norm($from)], JSON_UNESCAPED_UNICODE)]);
        } catch (\Throwable) { }
        return ['target' => $t, 'old' => $renamed ? $old : '', 'pointer' => $pointer, 'steps' => $steps,
            'message' => I18n::t('dd.moved', ['p' => $t]) . ' ' . ($renamed ? I18n::t('dd.old_renamed', ['o' => $old]) : I18n::t('dd.old_left'))];
    }

    /** Smazání staré složky po přesunu. */
    public static function deleteOld(string $name, string $root = ROOT_DIR): void
    {
        if (!preg_match(self::OLD_RE, $name) || !is_dir("$root/$name")) throw new ApiError('NOT_FOUND');
        if (self::under(DATA_DIR, "$root/$name")) throw new ApiError('VALIDATION', I18n::t('dd.in_use'));
        self::rrmdir("$root/$name");
        if (is_dir("$root/$name")) throw new ApiError('VALIDATION', I18n::t('dd.e_delete'));
        Audit::log('ops.data_old_delete', null, ['name' => $name]);
    }
}
