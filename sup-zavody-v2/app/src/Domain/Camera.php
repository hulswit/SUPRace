<?php
declare(strict_types=1);

namespace Sup\Domain;

use Sup\Api\ApiError;
use Sup\Core\Db;

/**
 * Kamera v cíli (2.9.16, jako 0.21.30+): klipy videa z mobilní časomíry (pohled 📹 Kamera).
 *
 * Telefon nahraje klip s předzáznamem a dozáznamem při průjezdu cílovou čárou (nebo ručně) a odešle ho po částech:
 * begin (údaje klipu, opakovatelné podle uid z telefonu) → chunk × n (offset = kolik server už má; po výpadku se navazuje) → hotovo.
 * Soubory leží v DATA_DIR/video/<závod>/<id>.<webm|mp4> – mimo web, přehrává je video.php s kontrolou oprávnění.
 * Časy jsou serverové v ms (telefon zná posun svých hodin proti serveru), takže sedí s dojezdy zapsanými časomírou.
 */
final class Camera
{
    public const MAX_SIZE = 300 * 1024 * 1024;   // jeden klip nejvýš 300 MB
    public const MAX_CHUNK = 2 * 1024 * 1024;    // jedna část nejvýš 2 MB
    public const MAX_LEN = 600_000;              // klip nejvýš 10 minut (ms)
    public const PAIR_MS = 3000;                 // dojezd v čase videa ±3 s = video k dojezdu
    private const MIMES = ['video/webm' => 'webm', 'video/mp4' => 'mp4'];

    /** Pro testy: pevný „teď“ v ms. */
    public static ?int $now = null;

    public static function dir(string $raceId): string
    {
        return DATA_DIR . '/video/' . preg_replace('/[^A-Za-z0-9]/', '', $raceId);
    }

    /** Přípona podle typu („video/webm;codecs=vp9“ → webm), jinak null. */
    public static function ext(string $mime): ?string
    {
        return self::MIMES[strtolower(trim(explode(';', $mime)[0]))] ?? null;
    }

    private static function nums(mixed $v, int $max, int $dec): array
    {
        if (!is_array($v)) return [];
        $out = [];
        foreach (array_slice(array_values($v), 0, $max) as $x) if (is_int($x) || is_float($x)) { if (is_finite((float)$x)) $out[] = $dec ? round((float)$x, $dec) : (int)round((float)$x); }
        return $out;
    }

    /** Řádek klipu → údaje pro obrazovku (bez cesty k souboru); $full = i časy snímků a údaje pro přehrávač. */
    public static function view(array $r, bool $full = false): array
    {
        $meta = json_decode((string)($r['meta'] ?? ''), true);
        $meta = is_array($meta) ? $meta : [];
        $v = [
            'id' => (int)$r['id'], 'uid' => $r['uid'], 'device' => $r['device'], 'started_at' => (int)$r['started_at'], 'ended_at' => (int)$r['ended_at'],
            'trig_at' => $r['trig_at'] === null ? null : (int)$r['trig_at'], 'events' => json_decode((string)$r['events'], true) ?: [],
            'fps' => (float)$r['fps'], 'width' => (int)$r['width'], 'height' => (int)$r['height'], 'mime' => (string)$r['mime'], 'size' => (int)$r['size'],
            'received' => (int)$r['received'], 'reason' => (string)$r['reason'], 'status' => (string)$r['status'], 'created_at' => (int)$r['created_at'], 'created_by' => (string)$r['created_by'],
            'url' => $r['status'] === 'ok' ? 'video.php?race=' . rawurlencode((string)$r['race_id']) . '&id=' . (int)$r['id'] : null,
            'line' => is_array($meta['line'] ?? null) ? $meta['line'] : null,
        ];
        if ($full) $v += ['frames' => json_decode((string)$r['frames'], true) ?: [], 'vt' => is_array($meta['vt'] ?? null) ? $meta['vt'] : []];
        return $v;
    }

    /** Začátek nahrávání klipu. Stejné uid ve stejném závodě = pokračování (vrátí, kolik už server má). */
    public static function begin(string $raceId, array $in, string $by): array
    {
        $uid = (string)($in['uid'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{8,40}$/', $uid)) throw new ApiError('VALIDATION', 'Neplatné označení klipu.');
        $cur = Db::one('SELECT * FROM cam_clips WHERE race_id = ? AND uid = ?', [$raceId, $uid]);
        if ($cur) return self::view($cur) + ['new' => false];
        $mime = mb_substr(trim((string)($in['mime'] ?? '')), 0, 60);
        if (self::ext($mime) === null) throw new ApiError('VALIDATION', 'Nepodporovaný formát videa (jen WebM nebo MP4).');
        $size = (int)($in['size'] ?? 0);
        if ($size < 100 || $size > self::MAX_SIZE) throw new ApiError('VALIDATION', 'Klip je prázdný nebo příliš velký (nejvýš ' . (self::MAX_SIZE >> 20) . ' MB).');
        $st = (int)($in['started_at'] ?? 0); $en = (int)($in['ended_at'] ?? 0);
        $now = self::$now ?? (int)floor(microtime(true) * 1000);
        if ($st < $now - 7 * 86_400_000 || $st > $now + 60_000 || $en < $st || $en - $st > self::MAX_LEN) throw new ApiError('VALIDATION', 'Neplatný čas klipu.');
        $events = array_values(array_filter(self::nums($in['events'] ?? [], 200, 0), fn($t) => $t >= $st - 1000 && $t <= $en + 1000));
        $frames = array_values(array_filter(self::nums($in['frames'] ?? [], 40000, 3), fn($t) => $t >= 0 && $t <= ($en - $st) / 1000 + 1));
        $trig = isset($in['trig_at']) && is_numeric($in['trig_at']) ? (int)$in['trig_at'] : ($events[0] ?? null);
        if ($trig !== null && ($trig < $st - 1000 || $trig > $en + 1000)) $trig = null;
        $ln = is_array($in['line'] ?? null) ? $in['line'] : null;
        $line = null;
        if ($ln) {
            $u = fn($k) => max(0.0, min(1.0, round((float)($ln[$k] ?? 0), 4)));
            $line = ['ax' => $u('ax'), 'ay' => $u('ay'), 'bx' => $u('bx'), 'by' => $u('by'), 'w' => max(2, min(60, (int)($ln['w'] ?? 16))),
                'dir' => in_array($ln['dir'] ?? '', ['both', 'l', 'r'], true) ? $ln['dir'] : 'both'];
        }
        $vt = array_values(array_filter(self::nums($in['vt'] ?? [], 40000, 3), fn($x) => $x >= 0 && $x <= self::MAX_LEN / 1000 + 60));
        Db::insert('cam_clips', [
            'race_id' => $raceId, 'uid' => $uid, 'device' => mb_substr(trim((string)($in['device'] ?? '')), 0, 60),
            'started_at' => $st, 'ended_at' => $en, 'trig_at' => $trig, 'events' => json_encode($events), 'frames' => json_encode($frames),
            'fps' => max(0, min(240, round((float)($in['fps'] ?? 0), 2))), 'width' => max(0, min(8000, (int)($in['width'] ?? 0))), 'height' => max(0, min(8000, (int)($in['height'] ?? 0))),
            'mime' => $mime, 'size' => $size, 'received' => 0, 'file' => '', 'reason' => in_array($in['reason'] ?? '', ['cross', 'manual'], true) ? $in['reason'] : 'manual',
            'status' => 'part', 'meta' => json_encode(['vt' => $vt, 'line' => $line]), 'created_at' => time(), 'created_by' => mb_substr($by, 0, 120),
        ]);
        return self::view(Db::one('SELECT * FROM cam_clips WHERE race_id = ? AND uid = ?', [$raceId, $uid])) + ['new' => true];
    }

    /**
     * Další část souboru (base64). Offset musí být přesně tolik, kolik server už má – jinak se vrátí stav a telefon naváže.
     * Po poslední části se ověří začátek souboru (WebM / MP4) a klip je hotový.
     */
    public static function chunk(string $raceId, int $id, int $offset, string $b64): array
    {
        $r = Db::one('SELECT * FROM cam_clips WHERE id = ? AND race_id = ?', [$id, $raceId]) ?? throw new ApiError('NOT_FOUND');
        if ($r['status'] === 'ok' || $offset !== (int)$r['received']) return self::view($r);
        $data = base64_decode($b64, true);
        if ($data === false || $data === '') throw new ApiError('VALIDATION', 'Poškozená část videa.');
        if (strlen($data) > self::MAX_CHUNK) throw new ApiError('VALIDATION', 'Část videa je příliš velká.');
        $total = $offset + strlen($data);
        if ($total > (int)$r['size']) throw new ApiError('VALIDATION', 'Video je větší, než bylo ohlášeno.');
        $dir = self::dir($raceId);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new \RuntimeException('Nelze vytvořit složku pro videa.');
        if (!is_file(DATA_DIR . '/video/.htaccess')) @file_put_contents(DATA_DIR . '/video/.htaccess', "Require all denied\nDeny from all\n");
        $ext = self::ext((string)$r['mime']) ?? 'bin';
        $part = $dir . '/' . $id . '.' . $ext . '.part';
        if ($offset === 0) @unlink($part);
        elseif (!is_file($part) || filesize($part) !== $offset) {   // soubor nesedí s evidencí – začít znovu
            @unlink($part);
            Db::update('cam_clips', ['received' => 0], 'id = ?', [$id]);
            return self::view(Db::one('SELECT * FROM cam_clips WHERE id = ?', [$id]));
        }
        if (@file_put_contents($part, $data, FILE_APPEND | LOCK_EX) === false) throw new \RuntimeException('Nelze zapsat video – zkontrolujte místo na disku.');
        clearstatcache(true, $part);
        $upd = ['received' => $total];
        if ($total === (int)$r['size']) {
            $fh = fopen($part, 'rb');
            $head = $fh ? (string)fread($fh, 12) : '';
            if ($fh) fclose($fh);
            $okHead = $ext === 'webm' ? str_starts_with($head, "\x1A\x45\xDF\xA3") : substr($head, 4, 4) === 'ftyp';
            if (!$okHead) {
                @unlink($part);
                Db::update('cam_clips', ['received' => 0], 'id = ?', [$id]);
                throw new ApiError('VALIDATION', 'Soubor není video ' . strtoupper($ext) . '.');
            }
            $file = $id . '.' . $ext;
            if (!@rename($part, $dir . '/' . $file)) throw new \RuntimeException('Nelze uložit video.');
            $upd += ['status' => 'ok', 'file' => $file];
        }
        Db::update('cam_clips', $upd, 'id = ?', [$id]);
        return self::view(Db::one('SELECT * FROM cam_clips WHERE id = ?', [$id]));
    }

    /** Klipy závodu (nejnovější první). $all = i rozpracované (nedokončené nahrávání). */
    public static function list(string $raceId, bool $all = false): array
    {
        $rows = Db::all('SELECT * FROM cam_clips WHERE race_id = ?' . ($all ? '' : " AND status = 'ok'") . ' ORDER BY started_at DESC', [$raceId]);
        return array_map(fn($r) => self::view($r), $rows);
    }

    /** Časy dojezdů závodu (ms, seřazené): dojezdy a časy bez čísla z časomíry (long, štafeta, para) a klepnutí časoměřiče u rozjížděk. */
    public static function finTimes(string $raceId): array
    {
        $rows = Db::all("SELECT id, type, at_ms, data FROM events WHERE race_id = ? AND type IN ('finish', 'tap', 'void')", [$raceId]);
        $voided = [];
        foreach ($rows as $e) if ($e['type'] === 'void') { $d = json_decode((string)$e['data'], true) ?: []; if (!empty($d['ref'])) $voided[$d['ref']] = true; }
        $f = [];
        foreach ($rows as $e) if ($e['type'] !== 'void' && !isset($voided[$e['id']])) $f[] = (int)$e['at_ms'];
        sort($f);
        return $f;
    }

    /** Id hotových klipů, v jejichž čase (±3 s) je nějaký dojezd. @return array<int, true> */
    public static function pairedIds(string $raceId): array
    {
        $fins = self::finTimes($raceId);
        $out = [];
        foreach (Db::all("SELECT id, started_at, ended_at FROM cam_clips WHERE race_id = ? AND status = 'ok'", [$raceId]) as $r) {
            $s = (int)$r['started_at'] - self::PAIR_MS; $e = (int)$r['ended_at'] + self::PAIR_MS;
            foreach ($fins as $f) { if ($f > $e) break; if ($f >= $s) { $out[(int)$r['id']] = true; break; } }
        }
        return $out;
    }

    /**
     * Průjezdy kamerou bez dojezdu: průjezd, u kterého není do 2 s žádný dojezd ani čas bez čísla.
     * @return list<array{t:int, clip:int}>
     */
    public static function loose(string $raceId): array
    {
        $events = [];
        foreach (Db::all("SELECT id, events FROM cam_clips WHERE race_id = ? AND status = 'ok'", [$raceId]) as $r)
            foreach (json_decode((string)$r['events'], true) ?: [] as $t) $events[] = ['t' => (int)$t, 'clip' => (int)$r['id']];
        if (!$events) return [];
        usort($events, fn($a, $b) => $a['t'] <=> $b['t']);
        $fins = self::finTimes($raceId);
        $out = []; $last = null;
        foreach ($events as $ev) {
            if ($last !== null && $ev['t'] - $last < 1000) continue;   // stejný průjezd ve dvou klipech
            $last = $ev['t'];
            $hit = false;
            foreach ($fins as $f) { if (abs($f - $ev['t']) <= 2000) { $hit = true; break; } if ($f > $ev['t'] + 2000) break; }
            if (!$hit) $out[] = $ev;
        }
        return $out;
    }

    /** Souhrn videí závodu: počet, velikost (MB), poslední nahrání, rozpracovaná nahrávání. */
    public static function summary(string $raceId): array
    {
        $r = Db::one("SELECT COUNT(*) n, COALESCE(SUM(size), 0) b, MAX(created_at) last FROM cam_clips WHERE race_id = ? AND status = 'ok'", [$raceId]) ?? [];
        $p = (int)Db::val("SELECT COUNT(*) FROM cam_clips WHERE race_id = ? AND status <> 'ok'", [$raceId]);
        return ['n' => (int)($r['n'] ?? 0), 'mb' => round((int)($r['b'] ?? 0) / 1048576, 1), 'last' => ($r['last'] ?? null) !== null ? (int)$r['last'] : null, 'part' => $p];
    }

    /** Jeden klip i s časy snímků. */
    public static function get(string $raceId, int $id): array
    {
        $r = Db::one('SELECT * FROM cam_clips WHERE id = ? AND race_id = ?', [$id, $raceId]) ?? throw new ApiError('NOT_FOUND');
        return self::view($r, true);
    }

    private static function unlinkFiles(string $raceId, array $r): void
    {
        $ext = self::ext((string)$r['mime']) ?? 'bin';
        $base = self::dir($raceId) . '/' . (int)$r['id'] . '.' . $ext;
        @unlink($base);
        @unlink($base . '.part');
    }

    /** Smaže klip (i rozpracovaný). Vrací popis pro záznam změn. */
    public static function delete(string $raceId, int $id): string
    {
        $r = Db::one('SELECT * FROM cam_clips WHERE id = ? AND race_id = ?', [$id, $raceId]) ?? throw new ApiError('NOT_FOUND');
        self::unlinkFiles($raceId, $r);
        Db::exec('DELETE FROM cam_clips WHERE id = ?', [$id]);
        return self::label($r);
    }

    /** „Video 10:15:03 (12,3 MB)“ */
    public static function label(array $r): string
    {
        return 'Video ' . date('H:i:s', intdiv((int)($r['trig_at'] ?? $r['started_at']), 1000)) . ' (' . number_format((int)$r['size'] / 1048576, 1, ',', '') . ' MB)';
    }

    /**
     * Hromadné smazání: $what = all (všechna hotová videa závodu) | loose (bez dojezdu v jejich čase).
     * Videa, která se teprve nahrávají z telefonů, zůstanou. Vrací počet smazaných.
     */
    public static function deleteMany(string $raceId, string $what): int
    {
        $paired = $what === 'loose' ? self::pairedIds($raceId) : [];
        $n = 0;
        foreach (Db::all("SELECT * FROM cam_clips WHERE race_id = ? AND status = 'ok'", [$raceId]) as $r) {
            if (isset($paired[(int)$r['id']])) continue;
            self::unlinkFiles($raceId, $r);
            Db::exec('DELETE FROM cam_clips WHERE id = ?', [(int)$r['id']]);
            $n++;
        }
        return $n;
    }

    /** Hotový klip pro přehrání: [řádek, cesta] nebo null. */
    public static function file(string $raceId, int $id): ?array
    {
        $r = Db::one("SELECT * FROM cam_clips WHERE id = ? AND race_id = ? AND status = 'ok'", [$id, $raceId]);
        if (!$r || !preg_match('/^\d+\.(webm|mp4)$/', (string)$r['file'])) return null;
        $p = self::dir($raceId) . '/' . $r['file'];
        return is_file($p) ? [$r, $p] : null;
    }
}
