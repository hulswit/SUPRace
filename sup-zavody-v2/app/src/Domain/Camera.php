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
    public const MIMES = ['video/webm' => 'webm', 'video/mp4' => 'mp4', 'video/quicktime' => 'mov'];   // mov = video z externí kamery (2.9.18)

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
            // 2.9.31: foto finiš z aplikace pro Android je jen pás (bez videa) → url null
            'url' => $r['status'] === 'ok' && (string)$r['file'] !== '' ? 'video.php?race=' . rawurlencode((string)$r['race_id']) . '&id=' . (int)$r['id'] : null,
            // 2.9.75: čára v poloze, v jaké se video přehrává (soubor může být otočený – hlavička tkhd)
            'line' => self::shownLine($r, $meta),
            // 2.9.18: video z externí kamery (soubor) – čas odhadnutý ze souboru, srovná se podle dojezdu nebo času snímku
            // 2.9.24: slow = zpomalení videa (zpomalený záznam uložený pomaleji, např. 240 → 30 snímků/s = 8); fps klipu = skutečné snímky/s
            'ext' => is_array($meta['ext'] ?? null) ? ['src' => (string)($meta['ext']['src'] ?? ''), 'est' => (string)($meta['ext']['est'] ?? 'guess'), 'synced' => $meta['ext']['synced'] ?? null,
                'slow' => max(1, (int)($meta['ext']['slow'] ?? 1))] : null,
            // 2.9.17: pás foto finiše (obraz čas × cílová čára), w = počet sloupců (snímků), h = délka čáry v bodech
            'pf' => is_array($meta['pf'] ?? null) ? ['url' => 'video.php?race=' . rawurlencode((string)$r['race_id']) . '&id=' . (int)$r['id'] . '&pf=1&v=' . (int)($meta['pf']['v'] ?? 0),
                'w' => (int)$meta['pf']['w'], 'h' => (int)$meta['pf']['h']] : null,
        ];
        if ($full) $v += ['frames' => json_decode((string)$r['frames'], true) ?: [], 'vt' => is_array($meta['vt'] ?? null) ? $meta['vt'] : []];
        return $v;
    }

    /** Cílová čára (souřadnice 0–1, šířka pásma, směr) nebo null. */
    public static function normLine(mixed $ln): ?array
    {
        if (!is_array($ln)) return null;
        $u = fn($k) => max(0.0, min(1.0, round((float)($ln[$k] ?? 0), 4)));
        return ['ax' => $u('ax'), 'ay' => $u('ay'), 'bx' => $u('bx'), 'by' => $u('by'), 'w' => max(2, min(60, (int)($ln['w'] ?? 16))),
            'dir' => in_array($ln['dir'] ?? '', ['both', 'l', 'r'], true) ? $ln['dir'] : 'both'];
    }

    /** Začátek nahrávání klipu. Stejné uid ve stejném závodě = pokračování (vrátí, kolik už server má). */
    public static function begin(string $raceId, array $in, string $by): array
    {
        $uid = (string)($in['uid'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{8,40}$/', $uid)) throw new ApiError('VALIDATION', 'Neplatné označení klipu.');
        $cur = Db::one('SELECT * FROM cam_clips WHERE race_id = ? AND uid = ?', [$raceId, $uid]);
        if ($cur) return self::view($cur) + ['new' => false];
        $mime = mb_substr(trim((string)($in['mime'] ?? '')), 0, 60);
        $ext = is_array($in['ext'] ?? null) ? $in['ext'] : null;   // 2.9.18: video z externí kamery
        if (self::ext($mime) === null || (self::ext($mime) === 'mov' && !$ext)) throw new ApiError('VALIDATION', 'Nepodporovaný formát videa (jen MP4, MOV nebo WebM).');
        $size = (int)($in['size'] ?? 0);
        if ($size < 100 || $size > self::MAX_SIZE) throw new ApiError('VALIDATION', 'Klip je prázdný nebo příliš velký (nejvýš ' . (self::MAX_SIZE >> 20) . ' MB).');
        $st = (int)($in['started_at'] ?? 0); $en = (int)($in['ended_at'] ?? 0);
        $now = self::$now ?? (int)floor(microtime(true) * 1000);
        if ($st < $now - ($ext ? 400 : 7) * 86_400_000 || $st > $now + ($ext ? 86_400_000 : 60_000) || $en < $st || $en - $st > self::MAX_LEN)
            throw new ApiError('VALIDATION', $ext ? 'Video je delší než ' . intdiv(self::MAX_LEN, 60000) . ' minut nebo má neplatný čas.' : 'Neplatný čas klipu.');
        $events = array_values(array_filter(self::nums($in['events'] ?? [], 200, 0), fn($t) => $t >= $st - 1000 && $t <= $en + 1000));
        $frames = array_values(array_filter(self::nums($in['frames'] ?? [], 40000, 3), fn($t) => $t >= 0 && $t <= ($en - $st) / 1000 + 1));
        $trig = isset($in['trig_at']) && is_numeric($in['trig_at']) ? (int)$in['trig_at'] : ($events[0] ?? null);
        if ($trig !== null && ($trig < $st - 1000 || $trig > $en + 1000)) $trig = null;
        $line = self::normLine($in['line'] ?? null);
        $vt = array_values(array_filter(self::nums($in['vt'] ?? [], 40000, 3), fn($x) => $x >= 0 && $x <= self::MAX_LEN / 1000 + 60));
        Db::insert('cam_clips', [
            'race_id' => $raceId, 'uid' => $uid, 'device' => mb_substr(trim((string)($in['device'] ?? '')), 0, 60),
            'started_at' => $st, 'ended_at' => $en, 'trig_at' => $trig, 'events' => json_encode($events), 'frames' => json_encode($frames),
            'fps' => max(0, min(240, round((float)($in['fps'] ?? 0), 2))), 'width' => max(0, min(8000, (int)($in['width'] ?? 0))), 'height' => max(0, min(8000, (int)($in['height'] ?? 0))),
            'mime' => $mime, 'size' => $size, 'received' => 0, 'file' => '', 'reason' => $ext ? 'ext' : (in_array($in['reason'] ?? '', ['cross', 'manual'], true) ? $in['reason'] : 'manual'),
            'status' => 'part', 'meta' => json_encode(['vt' => $vt, 'line' => $line] + ($ext ? ['ext' => ['src' => mb_substr(trim((string)($ext['src'] ?? '')), 0, 80),
                'est' => ($ext['est'] ?? '') === 'file' ? 'file' : 'guess', 'synced' => null, 'slow' => 1,
                'vfps' => max(0, min(1000, round((float)($in['fps'] ?? 0), 2))), 'vlen' => $en - $st]] : []), JSON_UNESCAPED_UNICODE), 'created_at' => time(), 'created_by' => mb_substr($by, 0, 120),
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
        // 2.9.73: video k pásu z aplikace se nahrává k hotovému záznamu (status ok, soubor zatím prázdný)
        $appUp = $r['reason'] === 'app' && (string)$r['file'] === '' && (int)$r['size'] > 0;
        if (($r['status'] === 'ok' && !$appUp) || $offset !== (int)$r['received']) return self::view($r);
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
            $okHead = $ext === 'webm' ? str_starts_with($head, "\x1A\x45\xDF\xA3") : in_array(substr($head, 4, 4), ['ftyp', 'wide', 'free', 'mdat', 'moov', 'skip'], true);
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
        foreach (self::taps($raceId) as $list) foreach ($list as $x) $f[] = $x['t'];
        sort($f);
        return $f;
    }

    /**
     * 2.9.17: klepnutí časoměřiče v rozjížďkách (z posledního uloženého výsledku z mobilní časomíry: rows[].tap = serverový čas klepnutí v ms).
     * @return array<string, list<array{id: string, t: int}>> start_id => klepnutí v pořadí
     */
    public static function taps(string $raceId): array
    {
        $last = [];
        foreach (Db::all("SELECT start_id, data FROM events WHERE race_id = ? AND type IN ('result', 'hcancel') AND start_id IS NOT NULL ORDER BY at_ms, cursor", [$raceId]) as $e) {
            $d = json_decode((string)$e['data'], true) ?: [];
            if (!isset($d['rows'])) { unset($last[$e['start_id']]); continue; }   // hcancel
            $out = [];
            foreach ((array)$d['rows'] as $r) if (is_array($r) && isset($r['tap']) && is_numeric($r['tap']) && ($r['status'] ?? '') === '') $out[] = ['id' => (string)($r['id'] ?? ''), 't' => (int)$r['tap']];
            usort($out, fn($a, $b) => $a['t'] <=> $b['t']);
            if ($out) $last[$e['start_id']] = $out; else unset($last[$e['start_id']]);
        }
        return $last;
    }

    /**
     * 2.9.17 (jako 0.21.58): zařazení videí do programu závodu podle času. Rozjížďky podle startu (do dalšího startu disciplíny, nejvýš 15 min)
     * a klepnutí časoměřiče, ruční spárování má přednost; long distance a štafeta podle dojezdů v čase videa (±3 s).
     * @return array{tags: array<int, list<array{f: string, label: string, start_id?: string, man?: bool}>>, starts: array<string, array{clips: list<int>, at: int|null, taps: list<array>, label: string}>}
     *   f = filtr S | T | L | R (prone patří k S / T)
     */
    public static function program(array $race): array
    {
        $rid = (string)$race['id'];
        $clips = Db::all("SELECT id, started_at, ended_at FROM cam_clips WHERE race_id = ? AND status = 'ok' ORDER BY started_at", [$rid]);
        $tags = []; $starts = [];
        $add = function (int $id, array $tag) use (&$tags) { foreach ($tags[$id] ?? [] as $x) if ($x['label'] === $tag['label']) return; $tags[$id][] = $tag; };
        $hit = fn(int $a, int $b) => array_values(array_filter($clips, fn($k) => (int)$k['ended_at'] >= $a && (int)$k['started_at'] <= $b));
        $man = [];
        foreach (Db::all('SELECT start_id, clip_id FROM heat_videos WHERE race_id = ? ORDER BY paired_at', [$rid]) as $r) $man[$r['start_id']][] = (int)$r['clip_id'];
        $okIds = array_flip(array_map(fn($k) => (int)$k['id'], $clips));
        $taps = self::taps($rid);
        foreach (\Sup\Api\HeatsApi::states($race) as $H) {
            $f = in_array($H['code'], ['T', 'PT'], true) ? 'T' : 'S';
            $ats = array_values(array_filter(array_map(fn($s) => $s['at'], $H['starts']), fn($x) => $x !== null));
            sort($ats);
            foreach ($H['starts'] as $s) {
                $label = $H['name'] . ' · ' . $s['grp_name'] . ' · ' . $s['name'];
                $ids = [];
                foreach ($man[$s['id']] ?? [] as $id) if (isset($okIds[$id])) { $ids[] = $id; $add($id, ['f' => $f, 'label' => $label, 'start_id' => $s['id'], 'man' => true]); }
                if (!$ids) {
                    $wins = [];
                    if ($s['at'] !== null) { $at = (int)$s['at']; $nx = array_values(array_filter($ats, fn($x) => $x > $at + 1000)); $wins[] = [$at, min($at + 900_000, $nx ? $nx[0] : $at + 900_000)]; }
                    if (!empty($taps[$s['id']])) { $tv = array_column($taps[$s['id']], 't'); $wins[] = [min($tv) - 20_000, max($tv) + 5_000]; }
                    foreach ($wins as [$a, $b]) foreach ($hit($a, $b) as $k) if (!in_array((int)$k['id'], $ids, true)) { $ids[] = (int)$k['id']; $add((int)$k['id'], ['f' => $f, 'label' => $label, 'start_id' => $s['id']]); }
                }
                $starts[$s['id']] = ['clips' => $ids, 'at' => $s['at'], 'taps' => $taps[$s['id']] ?? [], 'label' => $label, 'man' => !empty($man[$s['id']])];
            }
        }
        if ($clips) {
            $evs = array_column(Db::all('SELECT id, kind, name FROM race_events WHERE race_id = ?', [$rid]), null, 'id');
            $rows = Db::all("SELECT id, type, event_id, entrant_id, at_ms, data FROM events WHERE race_id = ? AND type IN ('finish', 'void')", [$rid]);
            $voided = [];
            foreach ($rows as $e) if ($e['type'] === 'void') { $d = json_decode((string)$e['data'], true) ?: []; if (!empty($d['ref'])) $voided[$d['ref']] = true; }
            foreach ($rows as $e) {
                if ($e['type'] !== 'finish' || isset($voided[$e['id']])) continue;
                $ev = $evs[$e['event_id']] ?? null;
                if (!$ev) continue;
                $t = (int)$e['at_ms'];
                foreach ($hit($t - self::PAIR_MS, $t + self::PAIR_MS) as $k) $add((int)$k['id'], ['f' => $ev['kind'] === 'relay' ? 'R' : 'L', 'label' => $ev['name']]);
            }
        }
        return ['tags' => $tags, 'starts' => $starts];
    }

    /** 2.9.17: spárovat video s rozjížďkou (nebo spárování zrušit). Vrací popis. */
    public static function pairHeat(array $race, int $clipId, string $startId, bool $on): string
    {
        $rid = (string)$race['id'];
        $clip = Db::one("SELECT * FROM cam_clips WHERE id = ? AND race_id = ? AND status = 'ok'", [$clipId, $rid]) ?? throw new ApiError('NOT_FOUND');
        if (!Db::val('SELECT 1 FROM starts WHERE id = ? AND race_id = ?', [$startId, $rid])) throw new ApiError('VALIDATION', 'Rozjížďka neexistuje (mezitím se nasadilo znovu?).');
        Db::exec('DELETE FROM heat_videos WHERE start_id = ? AND clip_id = ?', [$startId, $clipId]);
        if ($on) Db::insert('heat_videos', ['race_id' => $rid, 'start_id' => $startId, 'clip_id' => $clipId, 'paired_at' => (int)floor(microtime(true) * 1000)]);
        return self::label($clip);
    }

    private const PF_MIMES = ['image/webp' => 'webp', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    public const PF_MAX = 2900 * 1024;

    /**
     * 2.9.17 (jako 0.21.55): pás foto finiše ke klipu (WebP / JPEG / PNG, šířka = počet snímků, výška = délka cílové čáry).
     * Telefon ho pošle hned po založení klipu; prohlížeč rozhodčího ho může vytvořit i z videa. Nahrazuje dosavadní pás.
     */
    public static function strip(string $raceId, int $id, string $mime, string $b64): array
    {
        $r = Db::one('SELECT * FROM cam_clips WHERE id = ? AND race_id = ?', [$id, $raceId]) ?? throw new ApiError('NOT_FOUND');
        $ext = self::PF_MIMES[strtolower(trim(explode(';', $mime)[0]))] ?? throw new ApiError('VALIDATION', 'Pás foto finiše musí být obrázek WebP, JPEG nebo PNG.');
        $data = base64_decode($b64, true);
        if ($data === false || strlen($data) < 32) throw new ApiError('VALIDATION', 'Poškozený obrázek.');
        if (strlen($data) > self::PF_MAX) throw new ApiError('VALIDATION', 'Pás foto finiše je příliš velký.');
        $info = @getimagesizefromstring($data);
        if (!$info || ($info['mime'] ?? '') !== array_search($ext, self::PF_MIMES, true) || $info[0] < 2 || $info[1] < 8 || $info[0] > 20000 || $info[1] > 4000)
            throw new ApiError('VALIDATION', 'Soubor není obrázek pásu foto finiše.');
        $dir = self::dir($raceId);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new \RuntimeException('Nelze vytvořit složku pro videa.');
        if (!is_file(DATA_DIR . '/video/.htaccess')) @file_put_contents(DATA_DIR . '/video/.htaccess', "Require all denied\nDeny from all\n");
        foreach (self::PF_MIMES as $e) @unlink($dir . '/' . $id . '-pf.' . $e);
        if (@file_put_contents($dir . '/' . $id . '-pf.' . $ext, $data, LOCK_EX) === false) throw new \RuntimeException('Nelze uložit pás foto finiše.');
        $meta = json_decode((string)($r['meta'] ?? ''), true);
        $meta = is_array($meta) ? $meta : [];
        $meta['pf'] = ['ext' => $ext, 'w' => (int)$info[0], 'h' => (int)$info[1], 'v' => ((int)($meta['pf']['v'] ?? 0)) + 1];
        Db::update('cam_clips', ['meta' => json_encode($meta)], 'id = ?', [$id]);
        return self::view(Db::one('SELECT * FROM cam_clips WHERE id = ?', [$id]));
    }

    public const APP_MAX_FPS = 1000;

    /**
     * 2.9.31: foto finiš z aplikace SUP Fotofiniš pro Android – jen pás (sloupec = snímek 120–480 snímků/s) a časy sloupců, bez videa.
     * Telefon pás složí sám z natočeného zpomaleného videa (video zůstane v telefonu). Stejné uid = nový pás ke stejnému záznamu.
     * $in: uid, device, started_at, ended_at (serverový čas ms), frames (s od začátku, jeden na sloupec), fps, width, height, line,
     * events (2.9.34: průjezdy čárou nalezené v telefonu, ms).
     */
    public static function appStrip(string $raceId, array $in, string $mime, string $b64, string $by): array
    {
        $uid = (string)($in['uid'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{8,40}$/', $uid)) throw new ApiError('VALIDATION', 'Neplatné označení záznamu.');
        $st = (int)($in['started_at'] ?? 0); $en = (int)($in['ended_at'] ?? 0);
        $now = self::$now ?? (int)floor(microtime(true) * 1000);
        if ($st < $now - 7 * 86_400_000 || $st > $now + 60_000 || $en < $st || $en - $st > 120_000) throw new ApiError('VALIDATION', 'Neplatný čas záznamu (nejvýš 2 minuty).');
        $frames = array_values(array_filter(self::nums($in['frames'] ?? [], 60000, 3), fn($t) => $t >= 0 && $t <= ($en - $st) / 1000 + 1));
        if (count($frames) < 2) throw new ApiError('VALIDATION', 'Záznam nemá časy snímků.');
        $cur = Db::one('SELECT * FROM cam_clips WHERE race_id = ? AND uid = ?', [$raceId, $uid]);
        if ($cur && (string)$cur['reason'] !== 'app') throw new ApiError('VALIDATION', 'Označení záznamu už patří videu.');
        // 2.9.34: průjezdy čárou nalezené v telefonu (ms) – značky foto finiše
        $events = array_values(array_filter(self::nums($in['events'] ?? [], 200, 0), fn($t) => $t >= $st - 1000 && $t <= $en + 1000));
        sort($events);
        $row = [
            'started_at' => $st, 'ended_at' => $en, 'frames' => json_encode($frames), 'events' => json_encode($events), 'trig_at' => $events[0] ?? null,
            'fps' => max(0, min(self::APP_MAX_FPS, round((float)($in['fps'] ?? 0), 2))), 'width' => max(0, min(8000, (int)($in['width'] ?? 0))), 'height' => max(0, min(8000, (int)($in['height'] ?? 0))),
        ];
        if ($cur) Db::update('cam_clips', $row, 'id = ?', [(int)$cur['id']]);
        else Db::insert('cam_clips', $row + [
            'race_id' => $raceId, 'uid' => $uid, 'device' => mb_substr(trim((string)($in['device'] ?? '')), 0, 60),
            'mime' => '', 'size' => 0, 'received' => 0, 'file' => '', 'reason' => 'app', 'status' => 'ok',
            'meta' => json_encode(['vt' => [], 'line' => self::normLine($in['line'] ?? null), 'app' => true]
                + (($in['lrot'] ?? null) !== null && in_array((int)$in['lrot'], [0, 90, 180, 270], true) ? ['lrot' => (int)$in['lrot'], 'lv' => 2] : []), JSON_UNESCAPED_UNICODE), 'created_at' => time(), 'created_by' => mb_substr($by, 0, 120),
        ]);
        $id = (int)Db::val('SELECT id FROM cam_clips WHERE race_id = ? AND uid = ?', [$raceId, $uid]);
        $v = self::strip($raceId, $id, $mime, $b64);
        if ($v['pf'] && $v['pf']['w'] !== count($frames)) {   // sloupce musí sedět s časy
            self::delete($raceId, $id);
            throw new ApiError('VALIDATION', 'Pás foto finiše nesedí s časy snímků (' . $v['pf']['w'] . ' sloupců, ' . count($frames) . ' časů).');
        }
        return $v + ['new' => !$cur];
    }

    /**
     * 2.9.73: video k foto finiši z aplikace (na vyžádání z telefonu). Záznam s pásem už existuje (uid), video se pak posílá po částech
     * (camChunk) a do té doby záznam zůstává jako pás bez videa. vt = čas každého snímku ve videu (s) – snímky videa odpovídají sloupcům pásu.
     */
    public static function appVideo(string $raceId, string $uid, int $size, string $mime, mixed $vtIn): array
    {
        $r = Db::one('SELECT * FROM cam_clips WHERE race_id = ? AND uid = ?', [$raceId, $uid]) ?? throw new ApiError('NOT_FOUND', 'Záznam na serveru není – nejdřív se musí odeslat pás foto finiše.');
        if ((string)$r['reason'] !== 'app') throw new ApiError('VALIDATION', 'Označení záznamu patří jinému videu.');
        if ((string)$r['file'] !== '') return self::view($r);   // video už je na serveru
        if (self::ext($mime) !== 'mp4') throw new ApiError('VALIDATION', 'Video z aplikace musí být MP4.');
        if ($size < 100 || $size > self::MAX_SIZE) throw new ApiError('VALIDATION', 'Video je prázdné nebo příliš velké (nejvýš ' . (self::MAX_SIZE >> 20) . ' MB).');
        if ((int)$r['size'] === $size && (string)$r['mime'] === $mime) return self::view($r);   // navázat na rozpracované nahrávání
        $frames = json_decode((string)$r['frames'], true) ?: [];
        $vt = self::nums($vtIn ?? [], 60000, 4);
        if (count($vt) !== count($frames)) $vt = [];
        $meta = json_decode((string)($r['meta'] ?? ''), true) ?: [];
        $meta['vt'] = array_values($vt);
        @unlink(self::dir($raceId) . '/' . (int)$r['id'] . '.mp4.part');
        Db::update('cam_clips', ['mime' => $mime, 'size' => $size, 'received' => 0, 'meta' => json_encode($meta, JSON_UNESCAPED_UNICODE)], 'id = ?', [(int)$r['id']]);
        return self::view(Db::one('SELECT * FROM cam_clips WHERE id = ?', [(int)$r['id']]));
    }

    /**
     * 2.9.74: otočení videa pro přehrávání (o +90° po směru hodinových ručiček) – zapíše matici otočení do hlavičky MP4 / MOV (tkhd
     * stopy videa), obraz se nepřekódovává. Spolu s videem se otočí cílová čára (čára přes video, foto finiš z videa). Pás foto finiše
     * se nemění. Vrací nové otočení (0, 90, 180, 270).
     */
    public static function rotate(string $raceId, int $id): int
    {
        $f = self::file($raceId, $id) ?? throw new ApiError('NOT_FOUND');
        [$r, $path] = $f;
        if (!in_array(self::ext((string)$r['mime']), ['mp4', 'mov'], true)) throw new ApiError('VALIDATION', 'Otočit jde jen video MP4 nebo MOV.');
        $fh = @fopen($path, 'r+b') ?: throw new \RuntimeException('Video nejde otevřít.');
        try {
            $at = self::tkhdMatrix($fh, 0, (int)filesize($path), 0) ?? throw new ApiError('VALIDATION', 'Ve videu se nenašla hlavička stopy (tkhd).');
            fseek($fh, $at);
            $m = unpack('N9', (string)fread($fh, 36));
            $s = fn($v) => $v >= 0x80000000 ? $v - 0x100000000 : $v;
            [$a, $b] = [$s($m[1]), $s($m[2])];
            $cur = $a > 0 ? 0 : ($b > 0 ? 90 : ($a < 0 ? 180 : 270));
            $deg = ($cur + 90) % 360;
            $one = 0x10000; $neg = 0xFFFF0000;
            $mat = match ($deg) { 0 => [$one, 0, 0, 0, $one, 0, 0, 0, 0x40000000], 90 => [0, $one, 0, $neg, 0, 0, 0, 0, 0x40000000],
                180 => [$neg, 0, 0, 0, $neg, 0, 0, 0, 0x40000000], default => [0, $neg, 0, $one, 0, 0, 0, 0, 0x40000000] };
            fseek($fh, $at);
            fwrite($fh, pack('N9', ...$mat));
        } finally { fclose($fh); }
        // 2.9.75: čára zůstává ve své poloze (lrot), zobrazí se otočená o rot − lrot
        $meta = self::lineMeta($r, json_decode((string)($r['meta'] ?? ''), true) ?: [], $cur);
        $meta['rot'] = $deg;
        Db::update('cam_clips', ['meta' => json_encode($meta, JSON_UNESCAPED_UNICODE), 'width' => (int)$r['height'], 'height' => (int)$r['width']], 'id = ?', [$id]);
        return $deg;
    }

    /**
     * 2.9.75: poloha cílové čáry. meta.line je v souřadnicích obrazu otočeného o lrot (po směru hodin) proti snímkům v souboru,
     * video se přehrává otočené o rot (hlavička tkhd) → zobrazená čára = čára otočená o rot − lrot.
     * Starší záznamy (bez lv): aplikace pro Android do 0.14 kreslila čáru v obrazu telefonu na výšku (snímač otočený o 90°) a video
     * ukládala neotočené → lrot 90; aplikace 0.15 video otočila jako náhled a čáru také → lrot = otočení souboru; ostatní videa → lrot = rot.
     * Záznam otočený ve 2.9.74 měl čáru už otočenou o rot – vrátí se zpět.
     */
    public static function lineMeta(array $r, array $meta, ?int $fileDeg = null): array
    {
        $old = ($meta['lv'] ?? 0) < 2;
        $rotated = $old && array_key_exists('rot', $meta);   // otočeno ve 2.9.74 – čára se otáčela se souborem
        if (!isset($meta['rot'])) $meta['rot'] = $fileDeg ?? self::fileDeg($r);
        if (!$old) return $meta;
        $app = (string)$r['reason'] === 'app';
        $rot = (int)$meta['rot'];
        if ($rotated) {
            if (is_array($meta['line'] ?? null)) $meta['line'] = self::rotLine($meta['line'], -$rot);
            $meta['lrot'] = $app ? 90 : 0;
        } else $meta['lrot'] = $app ? ($rot ?: 90) : $rot;
        $meta['lv'] = 2;
        return $meta;
    }

    private static function shownLine(array $r, array $meta): ?array
    {
        if (!is_array($meta['line'] ?? null)) return null;
        if ((string)$r['file'] === '' || $r['status'] !== 'ok') return $meta['line'];   // jen pás bez videa
        $m = self::lineMeta($r, $meta);
        $d = (((int)$m['rot'] - (int)$m['lrot']) % 360 + 360) % 360;
        return $d ? self::rotLine($m['line'], $d) : $m['line'];
    }

    /** Čára otočená o deg (po směru hodin, násobek 90): 90 → (1 − y, x). */
    public static function rotLine(array $l, int $deg): array
    {
        $p = function (float $x, float $y) use ($deg): array {
            return match ((($deg % 360) + 360) % 360) { 90 => [1 - $y, $x], 180 => [1 - $x, 1 - $y], 270 => [$y, 1 - $x], default => [$x, $y] };
        };
        [$ax, $ay] = $p((float)$l['ax'], (float)$l['ay']); [$bx, $by] = $p((float)$l['bx'], (float)$l['by']);
        return ['ax' => round($ax, 4), 'ay' => round($ay, 4), 'bx' => round($bx, 4), 'by' => round($by, 4)] + $l;
    }

    /** Otočení videa podle hlavičky tkhd (0 / 90 / 180 / 270), u souboru bez ní 0. */
    private static function fileDeg(array $r): int
    {
        if ($r['status'] !== 'ok' || !preg_match('/^\d+\.(mp4|mov)$/', (string)$r['file'])) return 0;
        $p = self::dir((string)$r['race_id']) . '/' . $r['file'];
        $fh = is_file($p) ? @fopen($p, 'rb') : false;
        if (!$fh) return 0;
        try {
            $at = self::tkhdMatrix($fh, 0, (int)filesize($p), 0);
            if ($at === null) return 0;
            fseek($fh, $at);
            $m = unpack('N2', (string)fread($fh, 8));
            $s = fn($v) => $v >= 0x80000000 ? $v - 0x100000000 : $v;
            [$a, $b] = [$s($m[1]), $s($m[2])];
            return $a > 0 ? 0 : ($b > 0 ? 90 : ($a < 0 ? 180 : 270));
        } finally { fclose($fh); }
    }

    /** Pozice matice v tkhd stopy videa (moov → trak → tkhd se šířkou > 0), nebo null. */
    private static function tkhdMatrix($fh, int $from, int $to, int $depth): ?int
    {
        $pos = $from;
        while ($pos + 8 <= $to) {
            fseek($fh, $pos);
            $h = (string)fread($fh, 16);
            if (strlen($h) < 8) return null;
            $size = unpack('N', substr($h, 0, 4))[1]; $type = substr($h, 4, 4); $hl = 8;
            if ($size === 1) { $size = (int)unpack('J', substr($h, 8, 8))[1]; $hl = 16; }
            elseif ($size === 0) $size = $to - $pos;
            if ($size < $hl || $pos + $size > $to) return null;
            if (($type === 'moov' || $type === 'trak') && $depth < 2) {
                $hit = self::tkhdMatrix($fh, $pos + $hl, $pos + $size, $depth + 1);
                if ($hit !== null) return $hit;
            } elseif ($type === 'tkhd' && $depth === 2) {
                fseek($fh, $pos + $hl);
                $ver = ord((string)fread($fh, 1));
                $mat = $pos + $hl + ($ver === 1 ? 52 : 40);
                fseek($fh, $mat + 36);
                $w = unpack('N', (string)fread($fh, 4))[1];
                if ($w > 0 && $mat + 44 <= $pos + $size) return $mat;
            }
            $pos += $size;
        }
        return null;
    }

    // ---------------- 2.9.78: dojezdy klepnuté v časomíře → natáčení podle dojezdů ----------------

    private static function pingFile(string $raceId): string { return DATA_DIR . '/cache/finping-' . preg_replace('/[^A-Z0-9]/', '', $raceId) . '.json'; }

    /** Klepnutí dojezdu v časomíře (n = počet dojezdů v rozjížďce, of = počet závodníků): čas prvního a posledního podle hodin serveru. */
    public static function finPing(string $raceId, string $startId, int $n, int $of): void
    {
        $now = self::$now ?? (int)floor(microtime(true) * 1000);
        $f = self::pingFile($raceId);
        if (!is_dir(dirname($f))) @mkdir(dirname($f), 0775, true);
        $fh = @fopen($f, 'c+');
        if (!$fh) return;
        try {
            flock($fh, LOCK_EX);
            $d = json_decode((string)stream_get_contents($fh), true) ?: [];
            foreach ($d as $k => $v) if (!is_array($v) || $now - (int)($v[1] ?? 0) > 3 * 3600_000) unset($d[$k]);   // starší než 3 h pryč
            $v = $d[$startId] ?? null;
            if ($n === 0) unset($d[$startId]);   // vymazané dojezdy (Vymazat, zrušený start)
            else $d[$startId] = [$v ? (int)$v[0] : $now, $v && (int)$v[2] >= $n ? (int)$v[1] : $now, $n, $of];
            ftruncate($fh, 0); rewind($fh);
            fwrite($fh, json_encode($d));
        } finally { flock($fh, LOCK_UN); fclose($fh); }
    }

    /** Stav dojezdů rozjížďky (nebo poslední rozjížďky s dojezdy), now = čas serveru. */
    public static function pingState(string $raceId, ?string $startId): array
    {
        $now = self::$now ?? (int)floor(microtime(true) * 1000);
        $d = is_file($f = self::pingFile($raceId)) ? (json_decode((string)@file_get_contents($f), true) ?: []) : [];
        if ($startId === null) {
            $best = null;
            foreach ($d as $k => $v) if ($now - (int)$v[1] < 900_000 && ($best === null || (int)$v[0] > (int)$d[$best][0])) $best = $k;
            $startId = $best;
        }
        $v = $startId !== null ? ($d[$startId] ?? null) : null;
        return ['now' => $now, 'sid' => $startId, 'first' => $v ? (int)$v[0] : null, 'last' => $v ? (int)$v[1] : null, 'n' => $v ? (int)$v[2] : 0, 'of' => $v ? (int)$v[3] : 0];
    }

    /** 2.9.74: stav záznamů z aplikace podle uid (jen záznamy z aplikace tohoto závodu); heat = spárovaná rozjížďka. */
    public static function appStatus(string $raceId, array $uids): array
    {
        $uids = array_values(array_unique(array_filter($uids, fn($u) => is_string($u) && preg_match('/^[A-Za-z0-9_-]{8,40}$/', $u))));
        if (!$uids) return [];
        $rows = Db::all("SELECT * FROM cam_clips WHERE race_id = ? AND reason = 'app' AND uid IN (" . implode(',', array_fill(0, count($uids), '?')) . ')', [$raceId, ...$uids]);
        $heat = [];
        if ($rows) {
            $ids = array_map(fn($r) => (int)$r['id'], $rows);
            foreach (Db::all('SELECT h.clip_id, s.event_id, s.grp, s.round, s.heat FROM heat_videos h JOIN starts s ON s.id = h.start_id WHERE h.race_id = ? AND h.clip_id IN ('
                . implode(',', array_fill(0, count($ids), '?')) . ')', [$raceId, ...$ids]) as $h) $heat[(int)$h['clip_id']] = '✓';
        }
        return array_map(function ($r) use ($heat) {
            $meta = json_decode((string)($r['meta'] ?? ''), true) ?: [];
            return ['uid' => (string)$r['uid'], 'id' => (int)$r['id'], 'strip' => is_array($meta['pf'] ?? null), 'video' => (string)$r['file'] !== '',
                'received' => (int)$r['received'], 'size' => (int)$r['size'], 'heat' => $heat[(int)$r['id']] ?? ''];
        }, $rows);
    }

    /** Soubor pásu foto finiše: [cesta, mime] nebo null. */
    public static function stripFile(string $raceId, int $id): ?array
    {
        $r = Db::one('SELECT meta FROM cam_clips WHERE id = ? AND race_id = ?', [$id, $raceId]);
        $meta = $r ? json_decode((string)($r['meta'] ?? ''), true) : null;
        $ext = is_array($meta['pf'] ?? null) ? (string)($meta['pf']['ext'] ?? '') : '';
        $mime = array_search($ext, self::PF_MIMES, true);
        if ($mime === false) return null;
        $p = self::dir($raceId) . '/' . $id . '-pf.' . $ext;
        return is_file($p) ? [$p, $mime] : null;
    }

    /** Id hotových klipů, v jejichž čase (±3 s) je nějaký dojezd. @return array<int, true> */
    public static function pairedIds(string $raceId): array
    {
        $fins = self::finTimes($raceId);
        $out = [];
        foreach (Db::all('SELECT DISTINCT clip_id FROM heat_videos WHERE race_id = ?', [$raceId]) as $r) $out[(int)$r['clip_id']] = true;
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
        foreach (['webp', 'jpg', 'png'] as $e) @unlink(self::dir($raceId) . '/' . (int)$r['id'] . '-pf.' . $e);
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
        if (($r['reason'] ?? '') === 'app') return 'Foto finiš z aplikace ' . date('H:i:s', intdiv((int)($r['trig_at'] ?? $r['started_at']), 1000))
            . ((string)($r['file'] ?? '') !== '' ? ' s videem (' . number_format((int)$r['size'] / 1048576, 1, ',', '') . ' MB)' : '');
        return 'Video ' . date('H:i:s', intdiv((int)($r['trig_at'] ?? $r['started_at']), 1000)) . ' (' . number_format((int)$r['size'] / 1048576, 1, ',', '') . ' MB)';
    }

    /**
     * Hromadné smazání: $what = all (všechna hotová videa závodu) | loose (bez dojezdu v jejich čase).
     * Videa, která se teprve nahrávají z telefonů, zůstanou. Vrací počet smazaných.
     */
    public static function deleteMany(string $raceId, string $what, array $keep = [], array $ids = []): int
    {
        $paired = $what === 'loose' ? self::pairedIds($raceId) + $keep : [];
        $only = array_flip(array_map('intval', $ids));
        $n = 0;
        foreach (Db::all("SELECT * FROM cam_clips WHERE race_id = ? AND status = 'ok'", [$raceId]) as $r) {
            if (isset($paired[(int)$r['id']])) continue;
            if ($what === 'ids' && !isset($only[(int)$r['id']])) continue;
            self::unlinkFiles($raceId, $r);
            Db::exec('DELETE FROM cam_clips WHERE id = ?', [(int)$r['id']]);
            $n++;
        }
        return $n;
    }

    /**
     * 2.9.18 (jako 0.21.66): srovnání času videa z externí kamery – snímek na pozici $posMs je dojezd závodníka s číslem $no (long distance),
     * nebo má čas $clock (hh:mm:ss[.d], den podle dosavadního odhadu). Posune začátek a konec videa; vrací popis.
     */
    public static function sync(array $race, int $id, int $posMs, string $no, string $clock): string
    {
        $rid = (string)$race['id'];
        $r = Db::one("SELECT * FROM cam_clips WHERE id = ? AND race_id = ? AND status = 'ok'", [$id, $rid]) ?? throw new ApiError('NOT_FOUND');
        $meta = json_decode((string)($r['meta'] ?? ''), true) ?: [];
        if (!is_array($meta['ext'] ?? null)) throw new ApiError('VALIDATION', 'Čas jde srovnat jen u videa z externí kamery – video z mobilní časomíry má přesný čas.');
        $len = (int)$r['ended_at'] - (int)$r['started_at'];
        $slow = max(1, (int)($meta['ext']['slow'] ?? 1));
        if ($posMs < 0 || $posMs > $len * $slow + 1000) throw new ApiError('VALIDATION', 'Pozice ve videu je mimo video.');
        $posMs = (int)round($posMs / $slow);   // 2.9.24: zpomalené video – skutečný čas od začátku
        $est = (int)$r['started_at'] + $posMs;
        if (trim($no) !== '') {
            if (!preg_match('/^\d{1,4}$/', trim($no))) throw new ApiError('VALIDATION', 'Zadejte startovní číslo.', ['no' => 'Zadejte startovní číslo.']);
            $hits = [];
            $settings = json_decode((string)$race['settings'], true) ?: [];
            foreach (Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind = 'wave'", [$rid]) as $ev)
                foreach (Ld::project($race, $ev, $settings)['rows'] as $x) if ((string)$x['bib'] === trim($no) && $x['fin'] !== null) $hits[] = $x;
            if (!$hits) throw new ApiError('VALIDATION', 'Číslo ' . trim($no) . ' nemá v long distance zapsaný dojezd.', ['no' => 'Bez dojezdu.']);
            usort($hits, fn($a, $b) => abs((int)$a['fin'] - $est) <=> abs((int)$b['fin'] - $est));
            $at = (int)$hits[0]['fin'];
            $how = ['by' => 'no', 'no' => (int)$no, 'name' => trim($hits[0]['last'] . ' ' . $hits[0]['first'])];
        } else {
            if (!preg_match('/^(\d{1,2}):(\d{2}):(\d{2})(?:[.,](\d{1,3}))?$/', trim($clock), $m)) throw new ApiError('VALIDATION', 'Zadejte čas snímku jako hh:mm:ss nebo hh:mm:ss.d.', ['clock' => 'hh:mm:ss.d']);
            $day = (int)strtotime(date('Y-m-d', intdiv($est, 1000)) . ' 00:00:00') * 1000;
            $at = $day + ((int)$m[1] * 3600 + (int)$m[2] * 60 + (int)$m[3]) * 1000 + (isset($m[4]) ? (int)round((float)('0.' . $m[4]) * 1000) : 0);
            if ($at - $est > 43_200_000) $at -= 86_400_000; elseif ($est - $at > 43_200_000) $at += 86_400_000;   // přes půlnoc
            $how = ['by' => 'clock', 'clock' => trim($clock)];
        }
        $st = $at - $posMs;
        $meta['ext']['synced'] = $how + ['at' => time()];
        Db::update('cam_clips', ['started_at' => $st, 'ended_at' => $st + $len, 'trig_at' => $at, 'meta' => json_encode($meta, JSON_UNESCAPED_UNICODE)], 'id = ?', [$id]);
        $d = ($st - (int)$r['started_at']) / 1000;
        return 'Čas videa srovnán' . ($how['by'] === 'no' ? ' podle dojezdu č. ' . $how['no'] . ' (' . $how['name'] . ')' : ' podle času snímku ' . $how['clock'])
            . ' – posun ' . ($d >= 0 ? '+' : '−') . number_format(abs($d), 1, ',', '') . ' s.';
    }

    /**
     * 2.9.24: video z externí kamery – zpomalení ($slow: zpomalený záznam uložený pomaleji, 1 = skutečná rychlost) a cílová čára
     * zakreslená v přehrávači (pro foto finiš). Změna zpomalení zruší srovnání času (začátek zůstane), nová čára smaže dosavadní pás.
     */
    public static function extSet(string $raceId, int $id, ?int $slow, mixed $line): string
    {
        $r = Db::one("SELECT * FROM cam_clips WHERE id = ? AND race_id = ? AND status = 'ok'", [$id, $raceId]) ?? throw new ApiError('NOT_FOUND');
        $meta = json_decode((string)($r['meta'] ?? ''), true) ?: [];
        if (!is_array($meta['ext'] ?? null)) throw new ApiError('VALIDATION', 'Jen u videa z externí kamery – video z mobilní časomíry má čáru i čas z telefonu.');
        $upd = []; $msg = [];
        if ($slow !== null && $slow !== max(1, (int)($meta['ext']['slow'] ?? 1))) {
            if (!in_array($slow, [1, 2, 4, 8, 16], true)) throw new ApiError('VALIDATION', 'Zpomalení 1×, 2×, 4×, 8× nebo 16×.');
            $vlen = (int)($meta['ext']['vlen'] ?? ((int)$r['ended_at'] - (int)$r['started_at']) * max(1, (int)($meta['ext']['slow'] ?? 1)));
            $vfps = (float)($meta['ext']['vfps'] ?? 0) ?: (float)$r['fps'] / max(1, (int)($meta['ext']['slow'] ?? 1));
            $meta['ext']['slow'] = $slow; $meta['ext']['vlen'] = $vlen; $meta['ext']['vfps'] = $vfps;
            $hadSync = !empty($meta['ext']['synced']);
            $meta['ext']['synced'] = null;
            $upd += ['ended_at' => (int)$r['started_at'] + (int)round($vlen / $slow), 'fps' => round($vfps * $slow, 2), 'trig_at' => null];
            $msg[] = $slow === 1 ? 'Video v reálné rychlosti.' : "Zpomalení {$slow}× – skutečně " . round($vfps * $slow) . ' snímků/s.' . ($hadSync ? ' Čas videa srovnejte znovu.' : '');
        }
        if ($line !== null) {
            $meta = self::lineMeta($r, $meta);
            $meta['line'] = self::normLine($line);
            $meta['lrot'] = (int)$meta['rot'];   // zakreslená v poloze, ve které se video přehrává
            if (is_array($meta['pf'] ?? null)) { foreach (self::PF_MIMES as $e) @unlink(self::dir($raceId) . '/' . $id . '-pf.' . $e); unset($meta['pf']); }
            $msg[] = 'Cílová čára uložena.';
        }
        if (!$msg) return 'Beze změny.';
        Db::update('cam_clips', $upd + ['meta' => json_encode($meta, JSON_UNESCAPED_UNICODE)], 'id = ?', [$id]);
        return implode(' ', $msg);
    }

    // ---------------- 2.9.18: videa pro závodníky (jako 0.21.43) ----------------

    private static array $rc = [];

    /**
     * Videa k dojezdům long distance: přihláška => [kód disciplíny => {clip, fin, start}] – hotový klip, v jehož čase (±3 s) je dojezd
     * (vždy z potvrzených výsledků – stejně jako veřejný web). Ve víc klipech vyhraje ten, kde je dojezd nejblíž středu.
     */
    public static function racerClips(array $race): array
    {
        $rid = (string)$race['id'];
        $clips = Db::all("SELECT id, started_at, ended_at FROM cam_clips WHERE race_id = ? AND status = 'ok' AND file <> '' ORDER BY started_at", [$rid]);
        $key = $rid . '|' . (int)Db::val('SELECT rev FROM races WHERE id = ?', [$rid]) . '|' . md5(json_encode($clips));
        if (isset(self::$rc[$key])) return self::$rc[$key];
        $out = [];
        if ($clips) {
            $was = Confirm::$public; Confirm::$public = true;
            try {
                $settings = json_decode((string)($race['settings'] ?? ''), true) ?: [];
                foreach (Db::all("SELECT * FROM race_events WHERE race_id = ? AND kind = 'wave' ORDER BY sort", [$rid]) as $ev) {
                    foreach (Ld::project($race, $ev, $settings)['rows'] as $r) {
                        if ($r['fin'] === null || $r['start'] === null) continue;
                        $fin = (int)$r['fin']; $best = null; $bd = PHP_INT_MAX;
                        foreach ($clips as $c) {
                            $cs = (int)$c['started_at']; $ce = (int)$c['ended_at'];
                            if ($fin < $cs - self::PAIR_MS || $fin > $ce + self::PAIR_MS) continue;
                            $d = abs($fin - intdiv($cs + $ce, 2)) + ($fin < $cs || $fin > $ce ? 100_000_000 : 0);
                            if ($d < $bd) { $bd = $d; $best = (int)$c['id']; }
                        }
                        if ($best) $out[$r['id']][$ev['code']] = ['clip' => $best, 'fin' => $fin, 'start' => (int)$r['start']];
                    }
                }
            } finally { Confirm::$public = $was; }
        }
        return self::$rc[$key] = $out;
    }

    /** Podpis odkazu: kind a = z účtu závodníka, p = z veřejných výsledků (ověří se souhlas se zveřejněním). */
    public static function racerToken(string $kind, int $clip, string $entry, string $disc): string
    {
        return substr(\Sup\Core\Config::sign("camv|$kind|$clip|$entry|$disc"), 0, 24);
    }

    public static function racerUrl(string $kind, int $clip, string $entry, string $disc): string
    {
        return 'zaznam.php?' . http_build_query(['v' => $clip, 'e' => $entry, 'd' => $disc, 't' => $kind, 'k' => self::racerToken($kind, $clip, $entry, $disc)]);
    }

    /** Odkazy pro účet závodníka: [{disc, url}]. */
    public static function racerVideos(array $race, string $entryId): array
    {
        $out = [];
        foreach (self::racerClips($race)[$entryId] ?? [] as $code => $x) $out[] = ['disc' => (string)$code, 'url' => self::racerUrl('a', $x['clip'], $entryId, (string)$code)];
        return $out;
    }

    /**
     * Ověření odkazu na video závodníka (zaznam.php, video.php): podpis, přihláška v závodě, závod zveřejněný, u veřejného odkazu souhlas
     * se zveřejněním, a video pořád patří k dojezdu. Vrací [klip, přihláška, závod, {fin, start}] nebo null.
     */
    public static function racerCheck(array $q): ?array
    {
        $clip = (int)($q['v'] ?? 0); $entry = (string)($q['e'] ?? ''); $disc = (string)($q['d'] ?? ''); $kind = (string)($q['t'] ?? '');
        if (!in_array($kind, ['a', 'p'], true) || !preg_match('/^[A-Z]{1,3}$/', $disc) || $clip < 1 || !\Sup\Core\Ulid::valid($entry)) return null;
        if (!hash_equals(self::racerToken($kind, $clip, $entry, $disc), (string)($q['k'] ?? ''))) return null;
        $c = Db::one("SELECT * FROM cam_clips WHERE id = ? AND status = 'ok'", [$clip]);
        $e = Db::one('SELECT * FROM entries WHERE id = ?', [$entry]);
        if (!$c || !$e || $c['race_id'] !== $e['race_id'] || $e['status'] === 'cancelled') return null;
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$c['race_id']]);
        if (!$race || $race['status'] === 'prep') return null;
        if ($kind === 'p' && !(int)$e['consent_publish']) return null;
        $link = self::racerClips($race)[$entry][$disc] ?? null;
        if (!$link || $link['clip'] !== $clip) return null;
        return [$c, $e, $race, $link];
    }

    /** Hotový klip pro přehrání: [řádek, cesta] nebo null. */
    public static function file(string $raceId, int $id): ?array
    {
        $r = Db::one("SELECT * FROM cam_clips WHERE id = ? AND race_id = ? AND status = 'ok'", [$id, $raceId]);
        if (!$r || !preg_match('/^\d+\.(webm|mp4|mov)$/', (string)$r['file'])) return null;
        $p = self::dir($raceId) . '/' . $r['file'];
        return is_file($p) ? [$r, $p] : null;
    }
}
