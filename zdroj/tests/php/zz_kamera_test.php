<?php
declare(strict_types=1);

use Sup\Api\Kernel;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Domain\Camera;

/** Klip pro camBegin: $len ms dlouhý, končí $end (ms). */
function km_clip(string $uid, int $end, int $size, array $over = []): array
{
    $st = $end - 4000;
    return $over + ['uid' => $uid, 'device' => 'Android', 'started_at' => $st, 'ended_at' => $end, 'trig_at' => $st + 2000, 'events' => [$st + 2000],
        'frames' => [0, 0.033, 0.066], 'vt' => [0, 0.033, 0.066], 'line' => ['ax' => 0.5, 'ay' => 0.1, 'bx' => 0.5, 'by' => 0.9, 'w' => 16, 'dir' => 'both'],
        'fps' => 30, 'width' => 1280, 'height' => 720, 'mime' => 'video/mp4', 'size' => $size, 'reason' => 'cross'];
}
function km_mp4(int $n): string { return "\0\0\0\x18ftypisom" . str_repeat('x', $n - 12); }
/** Nahraje celý klip po částech (jako telefon). */
function km_upload(string $rid, array $clip, string $data, int $part = 1000): array
{
    $c = Kernel::call('camBegin', ['race_id' => $rid, 'clip' => $clip]);
    while ($c['status'] !== 'ok') $c = Kernel::call('camChunk', ['race_id' => $rid, 'id' => $c['id'], 'offset' => $c['received'], 'b64' => base64_encode(substr($data, $c['received'], $part))]);
    return $c;
}

return [
    'Kamera v cíli (2.9.16): nahrávání po částech (navázání, kontrola souboru), párování s dojezdy, PIN smí nahrát a přehrát, mazat jen pořadatel' => function () {
        T::fresh();
        [$r, $L] = cm_setup();
        $rid = $r['id'];
        $adminCookie = $_COOKIE[Auth::COOKIE]; $adminCsrf = $_SERVER['HTTP_X_CSRF_TOKEN'];
        $now = (int)floor(microtime(true) * 1000);
        $data = km_mp4(2500);
        // začátek, opakovaný začátek (stejné uid = pokračování), části s navázáním
        $c = Kernel::call('camBegin', ['race_id' => $rid, 'clip' => km_clip('clipAAAA01', $now, 2500)]);
        T::eq(['part', 0, null], [$c['status'], $c['received'], $c['url']]);
        $c2 = Kernel::call('camBegin', ['race_id' => $rid, 'clip' => km_clip('clipAAAA01', $now, 2500)]);
        T::eq($c['id'], $c2['id'], 'stejné uid = stejný klip');
        $c = Kernel::call('camChunk', ['race_id' => $rid, 'id' => $c['id'], 'offset' => 0, 'b64' => base64_encode(substr($data, 0, 1000))]);
        T::eq(1000, $c['received']);
        $c = Kernel::call('camChunk', ['race_id' => $rid, 'id' => $c['id'], 'offset' => 0, 'b64' => base64_encode(substr($data, 0, 1000))]);
        T::eq(1000, $c['received'], 'nesedící offset = jen stav (telefon naváže)');
        $rev = (int)Db::val('SELECT rev FROM races WHERE id = ?', [$rid]);
        $c = Kernel::call('camChunk', ['race_id' => $rid, 'id' => $c['id'], 'offset' => 1000, 'b64' => base64_encode(substr($data, 1000))]);
        T::eq('ok', $c['status']);
        T::eq($rev, (int)Db::val('SELECT rev FROM races WHERE id = ?', [$rid]), 'nahrávání nezvyšuje rev závodu');
        T::ok(str_starts_with((string)$c['url'], 'video.php?race=' . $rid . '&id='), (string)$c['url']);
        $file = Camera::dir($rid) . '/' . $c['id'] . '.mp4';
        T::eq($data, (string)file_get_contents($file), 'soubor celý');
        T::ok(is_file(DATA_DIR . '/video/.htaccess'), 'složka videí zakázaná pro web');
        T::ok(Camera::file($rid, $c['id']) !== null && Camera::file('01JXXXXXXXXXXXXXXXXXXXXXXX', $c['id']) === null, 'soubor jen v rámci závodu');
        T::eq(1, (int)Db::val("SELECT COUNT(*) FROM audit WHERE action = 'cam.upload' AND race_id = ?", [$rid]), 'nahrání v záznamu změn jednou');
        // soubor, který není video ohlášeného typu
        $bad = Kernel::call('camBegin', ['race_id' => $rid, 'clip' => km_clip('clipBAD001', $now, 200, ['mime' => 'video/webm'])]);
        T::err('VALIDATION', fn() => Kernel::call('camChunk', ['race_id' => $rid, 'id' => $bad['id'], 'offset' => 0, 'b64' => base64_encode(km_mp4(200))]));
        T::eq(0, (int)Db::val('SELECT received FROM cam_clips WHERE id = ?', [$bad['id']]));
        T::err('VALIDATION', fn() => Kernel::call('camBegin', ['race_id' => $rid, 'clip' => km_clip('clipOLD001', $now - 10 * 86_400_000, 500)]), 'starý čas');
        T::err('VALIDATION', fn() => Kernel::call('camBegin', ['race_id' => $rid, 'clip' => km_clip('x', $now, 500)]), 'neplatné uid');
        T::err('VALIDATION', fn() => Kernel::call('camBegin', ['race_id' => $rid, 'clip' => km_clip('clipMOV001', $now, 500, ['mime' => 'video/quicktime'])]), 'jen MP4 / WebM');
        // druhé video bez dojezdu – průjezd kamerou bez dojezdu; dojezd v čase prvního videa → k dojezdu
        $c3 = km_upload($rid, km_clip('clipBBBB02', $now - 60000, 1500), km_mp4(1500));
        cm_push($rid, $L, [['type' => 'start', 'data' => ['wave' => 1]]]);
        cm_push($rid, $L, [['type' => 'finish', 'at_raw' => $now - 2000, 'data' => ['no' => '1']]]);
        $l = Kernel::call('camList', ['race_id' => $rid]);
        $by = array_column($l['clips'], null, 'id');
        T::eq([true, false], [$by[$c['id']]['paired'], $by[$c3['id']]['paired']]);
        T::eq([$now - 62000], array_column($l['loose'], 't'), 'průjezd bez dojezdu jen u druhého videa');
        T::eq(2, $l['summary']['n']); T::eq(1, $l['summary']['part'], 'rozpracované (vadné) nahrávání');
        T::eq(true, $l['can_delete']);
        T::eq(2, Kernel::call('raceOverview', ['race_id' => $rid])['cam']['n']);
        $g = Kernel::call('camGet', ['race_id' => $rid, 'id' => $c['id']]);
        T::eq([[0, 0.033, 0.066], [0, 0.033, 0.066], 0.5], [$g['frames'], $g['vt'], $g['line']['ax']]);
        // PIN časomíry: nahrát a přehrát ano, mazat ne
        $p = Kernel::call('pinCreate', ['race_id' => $rid, 'label' => 'Kamera', 'valid_from' => time() - 60, 'valid_to' => time() + 3600]);
        $other = Kernel::call('raceCreate', ['name' => 'Jiný', 'date_from' => date('Y-m-d'), 'status' => 'live', 'events' => ['L']]);
        $_COOKIE = []; Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
        $_SERVER['HTTP_X_CSRF_TOKEN'] = Kernel::call('loginPin', ['slug' => $r['slug'], 'pin' => $p['pin']])['csrf'];
        $c4 = km_upload($rid, km_clip('clipPIN001', $now - 30000, 1200), km_mp4(1200));
        T::eq('PIN Kamera', $c4['created_by']);
        $l = Kernel::call('camList', ['race_id' => $rid]);
        T::eq([3, false], [count($l['clips']), $l['can_delete']]);
        T::err('FORBIDDEN', fn() => Kernel::call('camDelete', ['race_id' => $rid, 'id' => $c4['id']]));
        T::err('FORBIDDEN', fn() => Kernel::call('camDeleteMany', ['race_id' => $rid, 'what' => 'all']));
        T::err('FORBIDDEN', fn() => Kernel::call('camList', ['race_id' => $other['id']]));
        T::err('FORBIDDEN', fn() => Kernel::call('camBegin', ['race_id' => $other['id'], 'clip' => km_clip('clipPIN002', $now, 500)]));
        // pořadatel: smazat jedno, pak bez dojezdu; po archivaci nahrát nejde, mazat ano
        $_COOKIE = [Auth::COOKIE => $adminCookie]; Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = $adminCsrf;
        $l = Kernel::call('camDelete', ['race_id' => $rid, 'id' => $c4['id']]);
        T::eq(2, count($l['clips']));
        T::ok(!is_file(Camera::dir($rid) . '/' . $c4['id'] . '.mp4'), 'soubor smazán');
        $l = Kernel::call('camDeleteMany', ['race_id' => $rid, 'what' => 'loose']);
        T::eq([1, [$c['id']]], [$l['deleted'], array_column($l['clips'], 'id')], 'zůstane video k dojezdu');
        Db::exec("UPDATE races SET status = 'archive' WHERE id = ?", [$rid]);
        T::err('VALIDATION', fn() => Kernel::call('camBegin', ['race_id' => $rid, 'clip' => km_clip('clipARC001', $now, 500)]));
        $l = Kernel::call('camDeleteMany', ['race_id' => $rid, 'what' => 'all']);
        T::eq([1, [], true], [$l['deleted'], $l['clips'], $l['archived']]);
        T::eq(['cam.delete', 'cam.delete_many', 'cam.delete_many'], array_column(Db::all("SELECT action FROM audit WHERE action LIKE 'cam.delete%' ORDER BY rowid"), 'action'));
        T::ok(str_contains(\Sup\Core\AuditText::rows(['a.race_id = ?'], [$rid], 50)[0]['label'] ?? '', 'vide'), 'záznam změn lidsky');
    },
    'Kamera v cíli (2.9.17): pás foto finiše, zařazení do rozjížďky podle startu a klepnutí, ruční spárování, údaje rozjížďky pro foto finiš' => function () {
        T::fresh();
        [$r, $S, $e] = hz_setup(14);
        $rid = $r['id'];
        Kernel::call('heatsSeed', ['race_id' => $rid, 'event_id' => $S]);
        $starts = hz_state($rid, $S)['starts'];
        T::ok(count($starts) >= 2, 'aspoň dvě rozjížďky');
        [$a, $b] = [$starts[0], $starts[1]];
        $now = (int)floor(microtime(true) * 1000);
        // rozjížďka A odstartovala před minutou, video 50 s po startu → video rozjížďky A
        hz_push($rid, $S, [['type' => 'hstart', 'start_id' => $a['id'], 'at_raw' => $now - 60000]]);
        $c1 = km_upload($rid, km_clip('clipHEAT01', $now - 6000, 800), km_mp4(800));
        // rozjížďka B bez startu: výsledek z časomíry s klepnutími (tap) → video v okně klepnutí
        $ids = array_column($b['rows'], 'id');
        $rows = array_map(fn($id, $i) => ['id' => $id, 'place' => $i + 1, 'time' => null, 'status' => '', 'tap' => $now - 200000 + $i * 700], $ids, array_keys($ids));
        hz_push($rid, $S, [['type' => 'result', 'start_id' => $b['id'], 'data' => ['rows' => $rows]]]);
        $c2 = km_upload($rid, km_clip('clipHEAT02', $now - 198000, 800), km_mp4(800));
        $c3 = km_upload($rid, km_clip('clipLOOSE1', $now - 400000, 800), km_mp4(800));
        $l = Kernel::call('camList', ['race_id' => $rid]);
        $by = array_column($l['clips'], null, 'id');
        T::eq([$a['id']], array_column($by[$c1['id']]['tags'], 'start_id'), 'video A podle startu');
        T::eq('S', $by[$c1['id']]['tags'][0]['f']);
        T::eq([$b['id']], array_column($by[$c2['id']]['tags'], 'start_id'), 'video B podle klepnutí');
        T::eq([true, true, false], [$by[$c1['id']]['paired'], $by[$c2['id']]['paired'], $by[$c3['id']]['paired']]);
        $sb = Kernel::call('camStart', ['race_id' => $rid, 'start_id' => $b['id']]);
        T::eq([[$c2['id']], null, count($ids)], [$sb['clips'], $sb['at'], count($sb['taps'])]);
        T::eq($ids[0], $sb['taps'][0]['id'], 'klepnutí v pořadí');
        T::eq($now - 60000, Kernel::call('camStart', ['race_id' => $rid, 'start_id' => $a['id']])['at']);
        // ruční spárování má přednost
        $l = Kernel::call('camPair', ['race_id' => $rid, 'id' => $c3['id'], 'start_id' => $b['id'], 'on' => true]);
        $sb = Kernel::call('camStart', ['race_id' => $rid, 'start_id' => $b['id']]);
        T::eq([[$c3['id']], true], [$sb['clips'], $sb['man']]);
        $by = array_column($l['clips'], null, 'id');
        T::eq([true, true], [$by[$c3['id']]['tags'][0]['man'], $by[$c3['id']]['paired']]);
        T::ok(count(Kernel::call('camHeats', ['race_id' => $rid])) === count($starts));
        T::err('VALIDATION', fn() => Kernel::call('camPair', ['race_id' => $rid, 'id' => $c3['id'], 'start_id' => \Sup\Core\Ulid::new(), 'on' => true]));
        // nepřiřazená: žádné – všechna videa jsou v programu
        T::eq(0, Kernel::call('camDeleteMany', ['race_id' => $rid, 'what' => 'loose'])['deleted']);
        Kernel::call('camPair', ['race_id' => $rid, 'id' => $c3['id'], 'start_id' => $b['id'], 'on' => false]);
        T::eq(1, Kernel::call('camDeleteMany', ['race_id' => $rid, 'what' => 'loose'])['deleted'], 'po zrušení spárování je video nepřiřazené');
        // pás foto finiše: PNG uloží, jiný soubor odmítne
        $im = imagecreatetruecolor(40, 60); ob_start(); imagepng($im); $png = (string)ob_get_clean();
        $cl = Kernel::call('camStrip', ['race_id' => $rid, 'id' => $c1['id'], 'mime' => 'image/png', 'b64' => base64_encode($png)]);
        T::eq([40, 60], [$cl['pf']['w'], $cl['pf']['h']]);
        T::ok(str_contains($cl['pf']['url'], '&pf=1'), $cl['pf']['url']);
        T::ok(Camera::stripFile($rid, $c1['id']) !== null, 'pás uložen');
        T::err('VALIDATION', fn() => Kernel::call('camStrip', ['race_id' => $rid, 'id' => $c1['id'], 'mime' => 'image/png', 'b64' => base64_encode(km_mp4(200))]));
        T::err('VALIDATION', fn() => Kernel::call('camStrip', ['race_id' => $rid, 'id' => $c1['id'], 'mime' => 'image/gif', 'b64' => base64_encode($png)]));
        Kernel::call('camDelete', ['race_id' => $rid, 'id' => $c1['id']]);
        T::ok(Camera::stripFile($rid, $c1['id']) === null && !glob(Camera::dir($rid) . '/' . $c1['id'] . '-pf.*'), 'pás smazán s videem');
        // přenasazení smaže spárování (rozjížďky pryč)
        Kernel::call('camPair', ['race_id' => $rid, 'id' => $c2['id'], 'start_id' => $a['id'], 'on' => true]);
        Kernel::call('heatsSeed', ['race_id' => $rid, 'event_id' => $S, 'force' => true]);
        T::eq(0, (int)Db::val('SELECT COUNT(*) FROM heat_videos WHERE race_id = ?', [$rid]));
    },
    'Kamera v cíli (2.9.18): video z externí kamery (MOV) se srovnáním času podle dojezdu i času snímku, video pro závodníka v účtu a ve výsledcích (podpis, souhlas)' => function () {
        T::fresh();
        [$r, $L, $e] = cm_setup();
        $rid = $r['id'];
        Db::exec("UPDATE races SET settings = json_patch(settings, '{\"results\":{\"confirm_all\":true}}') WHERE id = ?", [$rid]);   // 2.9.68: přísný režim
        $now = (int)floor(microtime(true) * 1000);
        // MOV jen z externí kamery; externí smí být i několik dní staré
        $mov = "\0\0\0\x14ftypqt  " . str_repeat('m', 1188);
        $ext = ['ext' => ['src' => 'GX010042.MOV', 'est' => 'file'], 'frames' => [], 'vt' => [], 'events' => [], 'trig_at' => null, 'line' => null, 'mime' => 'video/quicktime'];
        $old = km_clip('xGOPRO0001', $now - 3 * 86_400_000, 1200, $ext);
        $c = km_upload($rid, $old, $mov);
        T::eq(['ok', 'ext'], [$c['status'], $c['reason']]);
        T::eq(['GX010042.MOV', 'file', null], [$c['ext']['src'], $c['ext']['est'], $c['ext']['synced']]);
        T::ok(str_ends_with(Camera::file($rid, $c['id'])[1], '.mov'), 'uloženo jako .mov');
        // start a dojezd č. 2 (Bohuš) teď; video začíná o 3 dny dřív – srovnat podle dojezdu: na 2,5 s videa dojíždí č. 1
        cm_push($rid, $L, [['type' => 'start', 'at_raw' => $now - 600000, 'data' => ['wave' => 1]]]);
        cm_push($rid, $L, [['type' => 'finish', 'at_raw' => $now - 1000, 'data' => ['no' => '2']]]);
        $fin = (int)cm_state($rid, $L)['by'][$e['Bohuš']]['fin'];
        T::err('VALIDATION', fn() => Kernel::call('camSync', ['race_id' => $rid, 'id' => $c['id'], 'pos_ms' => 2500, 'no' => '99', 'clock' => '']), 'číslo bez dojezdu');
        $l = Kernel::call('camSync', ['race_id' => $rid, 'id' => $c['id'], 'pos_ms' => 2500, 'no' => '2', 'clock' => '']);
        T::ok(str_contains($l['message'], 'č. 2'), $l['message']);
        $cl = array_column($l['clips'], null, 'id')[$c['id']];
        T::eq([$fin - 2500, $fin + 1500, 'no'], [$cl['started_at'], $cl['ended_at'], $cl['ext']['synced']['by']]);
        T::eq(true, $cl['paired'], 'po srovnání patří k dojezdu');
        T::eq(1, (int)Db::val("SELECT COUNT(*) FROM audit WHERE action = 'cam.sync' AND race_id = ?", [$rid]));
        // srovnání podle času snímku (hh:mm:ss.d, místní čas)
        $want = $fin - 60_000;
        $clock = date('H:i:s', intdiv($want, 1000)) . '.' . intdiv($want % 1000, 100);
        $l = Kernel::call('camSync', ['race_id' => $rid, 'id' => $c['id'], 'pos_ms' => 1000, 'no' => '', 'clock' => $clock]);
        $cl = array_column($l['clips'], null, 'id')[$c['id']];
        T::eq($want - $want % 100 - 1000, $cl['started_at'], 'čas snímku ' . $clock);
        T::err('VALIDATION', fn() => Kernel::call('camSync', ['race_id' => $rid, 'id' => $c['id'], 'pos_ms' => 1000, 'no' => '', 'clock' => '25 h']));
        T::err('VALIDATION', fn() => Kernel::call('camSync', ['race_id' => $rid, 'id' => $c['id'], 'pos_ms' => 99000, 'no' => '2', 'clock' => '']), 'pozice mimo video');
        // video z mobilní časomíry srovnat nejde
        $m = km_upload($rid, km_clip('clipMOBI01', $now + 2000, 900), km_mp4(900));
        T::err('VALIDATION', fn() => Kernel::call('camSync', ['race_id' => $rid, 'id' => $m['id'], 'pos_ms' => 100, 'no' => '2', 'clock' => '']));
        // zpět k dojezdu č. 2 → video pro závodníka; jen z veřejných (potvrzených) dat
        T::eq([], Camera::racerClips(Db::one('SELECT * FROM races WHERE id = ?', [$rid])), 'nepotvrzený dojezd = bez videa');
        Kernel::call('resultsCfgSave', ['race_id' => $rid, 'sub_min' => 3, 'sub_nested' => true, 'confirm_all' => false, 'overall' => ['on' => false, 'discs' => [], 'points' => '', 'weights' => ['S' => 1, 'T' => 2, 'L' => 3]]]);
        Kernel::call('camSync', ['race_id' => $rid, 'id' => $c['id'], 'pos_ms' => 2500, 'no' => '2', 'clock' => '']);
        $rc = Camera::racerClips(Db::one('SELECT * FROM races WHERE id = ?', [$rid]));
        T::eq([$c['id']], array_column($rc[$e['Bohuš']] ?? [], 'clip'), 'Bohuš má video');
        T::ok(!isset($rc[$e['Hana']]), 'bez dojezdu bez videa');
        $race = Db::one('SELECT * FROM races WHERE id = ?', [$rid]);
        [$v] = Camera::racerVideos($race, $e['Bohuš']);
        T::eq('L', $v['disc']);
        parse_str((string)parse_url($v['url'], PHP_URL_QUERY), $q);
        T::eq('a', $q['t']);
        T::ok(Camera::racerCheck($q) !== null, 'odkaz z účtu platí');
        T::ok(Camera::racerCheck(['k' => 'x' . substr($q['k'], 1)] + $q) === null, 'zfalšovaný podpis');
        T::ok(Camera::racerCheck(['e' => $e['Hana']] + $q) === null, 'jiná přihláška');
        T::ok(Camera::racerCheck(['t' => 'p'] + $q) === null, 'podpis je i na druh odkazu');
        // veřejné výsledky: jen se souhlasem se zveřejněním
        Db::exec('UPDATE entries SET consent_publish = 1 WHERE id = ?', [$e['Bohuš']]);
        $pub = Kernel::call('publicRace', ['slug' => $r['slug']]);
        $pv = json_decode(json_encode($pub['videos']), true);
        T::eq(['L'], array_keys($pv[$e['Bohuš']] ?? []));
        parse_str((string)parse_url($pv[$e['Bohuš']]['L'], PHP_URL_QUERY), $pq);
        T::eq('p', $pq['t']);
        T::ok(Camera::racerCheck($pq) !== null, 'veřejný odkaz platí');
        Db::exec('UPDATE entries SET consent_publish = 0 WHERE id = ?', [$e['Bohuš']]);
        $pv = json_decode(json_encode(Kernel::call('publicRace', ['slug' => $r['slug']])['videos']), true);
        T::ok(!isset($pv[$e['Bohuš']]), 'bez souhlasu ve výsledcích video není');
        T::ok(Camera::racerCheck($pq) === null, 'veřejný odkaz po odvolání souhlasu neplatí');
        T::ok(Camera::racerCheck($q) !== null, 'odkaz z účtu platí dál');
        // zrušená přihláška, závod v přípravě
        Db::exec("UPDATE races SET status = 'prep' WHERE id = ?", [$rid]);
        T::ok(Camera::racerCheck($q) === null, 'závod v přípravě');
        Db::exec("UPDATE races SET status = 'live' WHERE id = ?", [$rid]);
        Db::exec("UPDATE entries SET status = 'cancelled' WHERE id = ?", [$e['Bohuš']]);
        T::ok(Camera::racerCheck($q) === null, 'zrušená přihláška');
    },
    'Kamera v cíli (2.9.24): zpomalené video z externí kamery (přepočet času, srovnání), cílová čára pro foto finiš' => function () {
        T::fresh();
        [$r, $L, $e] = cm_setup();
        $rid = $r['id'];
        $now = (int)floor(microtime(true) * 1000);
        $ext = ['ext' => ['src' => 'slowmo.mp4', 'est' => 'file'], 'frames' => [], 'vt' => [], 'events' => [], 'trig_at' => null, 'line' => null, 'fps' => 30];
        $c = km_upload($rid, km_clip('xSLOWMO001', $now - 1000, 900, $ext), km_mp4(900));   // 4 s videa
        T::eq([1, 30.0], [$c['ext']['slow'], (float)$c['fps']]);
        $st = $c['started_at'];
        $l = Kernel::call('camExt', ['race_id' => $rid, 'id' => $c['id'], 'slow' => 8]);
        $cl = array_column($l['clips'], null, 'id')[$c['id']];
        T::eq([8, 240.0, $st, $st + 500], [$cl['ext']['slow'], (float)$cl['fps'], $cl['started_at'], $cl['ended_at']], '4 s videa = 0,5 s skutečnosti');
        T::ok(str_contains($l['message'], '240'), $l['message']);
        // srovnání podle dojezdu: pozice ve videu 2 s = 0,25 s skutečnosti
        cm_push($rid, $L, [['type' => 'start', 'at_raw' => $now - 600000, 'data' => ['wave' => 1]]]);
        cm_push($rid, $L, [['type' => 'finish', 'at_raw' => $now - 3000, 'data' => ['no' => '2']]]);
        $fin = (int)cm_state($rid, $L)['by'][$e['Bohuš']]['fin'];
        $l = Kernel::call('camSync', ['race_id' => $rid, 'id' => $c['id'], 'pos_ms' => 2000, 'no' => '2', 'clock' => '']);
        $cl = array_column($l['clips'], null, 'id')[$c['id']];
        T::eq([$fin - 250, $fin + 250], [$cl['started_at'], $cl['ended_at']]);
        T::err('VALIDATION', fn() => Kernel::call('camSync', ['race_id' => $rid, 'id' => $c['id'], 'pos_ms' => 6000, 'no' => '2', 'clock' => '']), 'mimo video');
        // změna zpomalení zruší srovnání
        $l = Kernel::call('camExt', ['race_id' => $rid, 'id' => $c['id'], 'slow' => 4]);
        $cl = array_column($l['clips'], null, 'id')[$c['id']];
        T::eq([null, 120.0, $fin - 250 + 1000], [$cl['ext']['synced'], (float)$cl['fps'], $cl['ended_at']]);
        T::err('VALIDATION', fn() => Kernel::call('camExt', ['race_id' => $rid, 'id' => $c['id'], 'slow' => 3]));
        // cílová čára; nová čára smaže pás
        $l = Kernel::call('camExt', ['race_id' => $rid, 'id' => $c['id'], 'line' => ['ax' => 0.4, 'ay' => 0.1, 'bx' => 0.45, 'by' => 1.7, 'w' => 99]]);
        $cl = array_column($l['clips'], null, 'id')[$c['id']];
        T::eq(['ax' => 0.4, 'ay' => 0.1, 'bx' => 0.45, 'by' => 1, 'w' => 60, 'dir' => 'both'], $cl['line']);
        $im = imagecreatetruecolor(40, 60); ob_start(); imagepng($im); $png = (string)ob_get_clean();
        Kernel::call('camStrip', ['race_id' => $rid, 'id' => $c['id'], 'mime' => 'image/png', 'b64' => base64_encode($png)]);
        T::ok(Camera::stripFile($rid, $c['id']) !== null);
        Kernel::call('camExt', ['race_id' => $rid, 'id' => $c['id'], 'line' => ['ax' => 0.5, 'ay' => 0.1, 'bx' => 0.5, 'by' => 0.9]]);
        T::ok(Camera::stripFile($rid, $c['id']) === null, 'pás smazán');
        // video z časomíry: jen externí
        $m = km_upload($rid, km_clip('clipMOBI02', $now, 900), km_mp4(900));
        T::err('VALIDATION', fn() => Kernel::call('camExt', ['race_id' => $rid, 'id' => $m['id'], 'slow' => 2]));
    },
    'Kamera v cíli (2.9.31): foto finiš z aplikace pro Android – jen pás a časy sloupců, PIN, spárování s rozjížďkou, bez videa' => function () {
        T::fresh();
        [$r, $S] = hz_setup(14);
        $rid = $r['id'];
        Kernel::call('heatsSeed', ['race_id' => $rid, 'event_id' => $S]);
        $a = hz_state($rid, $S)['starts'][0];
        $p = Kernel::call('pinCreate', ['race_id' => $rid, 'label' => 'Foto finiš', 'valid_from' => time() - 60, 'valid_to' => time() + 3600]);
        $_COOKIE = []; \Sup\Core\Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
        $me = Kernel::call('loginPin', ['slug' => $r['slug'], 'pin' => $p['pin']]);
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $me['csrf'];
        $now = (int)floor(microtime(true) * 1000);
        $w = 960;   // 2 s při 480 snímcích/s
        $frames = array_map(fn($i) => round($i / 480, 3), range(0, $w - 1));
        $im = imagecreatetruecolor($w, 300); ob_start(); imagejpeg($im, null, 80); $jpg = (string)ob_get_clean();
        $clip = ['uid' => 'app-01JTEST0001', 'device' => '📱 Xiaomi', 'started_at' => $now - 5000, 'ended_at' => $now - 5000 + 1998, 'frames' => $frames, 'fps' => 480,
            'width' => 1280, 'height' => 720, 'line' => ['ax' => 0.5, 'ay' => 0.1, 'bx' => 0.5, 'by' => 0.9]];
        $c = Kernel::call('camAppStrip', ['race_id' => $rid, 'clip' => $clip, 'start_id' => $a['id'], 'mime' => 'image/jpeg', 'b64' => base64_encode($jpg)]);
        T::eq(['app', null, 480.0, $w, 300], [$c['reason'], $c['url'], (float)$c['fps'], $c['pf']['w'], $c['pf']['h']], 'jen pás, bez videa');
        T::ok($c['heat'] !== '' && str_contains($c['heat'], $a['name']), $c['heat']);
        $g = Kernel::call('camGet', ['race_id' => $rid, 'id' => $c['id']]);
        T::eq([$w, 0.002, 1.998], [count($g['frames']), $g['frames'][1], $g['frames'][$w - 1]]);
        T::eq([[], null], [$g['events'], $g['trig_at']]);
        // 2.9.34: průjezdy z telefonu (mimo záznam se zahodí), start rozjížďky v camHeats
        $c3 = Kernel::call('camAppStrip', ['race_id' => $rid, 'clip' => ['events' => [$now - 4000, $now - 4500, $now + 9000]] + $clip, 'mime' => 'image/jpeg', 'b64' => base64_encode($jpg)]);
        T::eq([[$now - 4500, $now - 4000], $now - 4500], [$c3['events'], $c3['trig_at']]);
        T::eq(null, array_column(Kernel::call('camHeats', ['race_id' => $rid]), null, 'id')[$a['id']]['at']);
        T::eq([$c['id']], Kernel::call('camStart', ['race_id' => $rid, 'start_id' => $a['id']])['clips'], 'spárováno s rozjížďkou');
        T::ok(Camera::file($rid, $c['id']) === null && Camera::stripFile($rid, $c['id']) !== null);
        T::eq('cam.app', (string)Db::val("SELECT action FROM audit WHERE action = 'cam.app'"));
        // stejné uid = nový pás ke stejnému záznamu
        $c2 = Kernel::call('camAppStrip', ['race_id' => $rid, 'clip' => $clip, 'mime' => 'image/jpeg', 'b64' => base64_encode($jpg)]);
        T::eq([$c['id'], 1], [$c2['id'], (int)Db::val('SELECT COUNT(*) FROM cam_clips WHERE race_id = ?', [$rid])]);
        // sloupce musí sedět s časy; neplatná rozjížďka; videa závodníkům ne
        T::err('VALIDATION', fn() => Kernel::call('camAppStrip', ['race_id' => $rid, 'clip' => ['uid' => 'app-01JTEST0002', 'frames' => array_slice($frames, 0, 100)] + $clip, 'mime' => 'image/jpeg', 'b64' => base64_encode($jpg)]));
        T::eq(1, (int)Db::val('SELECT COUNT(*) FROM cam_clips WHERE race_id = ?', [$rid]), 'nesedící pás se neuloží');
        T::err('VALIDATION', fn() => Kernel::call('camAppStrip', ['race_id' => $rid, 'clip' => ['uid' => 'app-01JTEST0003'] + $clip, 'start_id' => \Sup\Core\Ulid::new(), 'mime' => 'image/jpeg', 'b64' => base64_encode($jpg)]));
        T::err('VALIDATION', fn() => Kernel::call('camAppStrip', ['race_id' => $rid, 'clip' => ['uid' => 'app-01JTEST0004', 'started_at' => $now - 300000, 'ended_at' => $now] + $clip, 'mime' => 'image/jpeg', 'b64' => base64_encode($jpg)]), 'nejvýš 2 minuty');
        T::eq([], Camera::racerClips(Db::one('SELECT * FROM races WHERE id = ?', [$rid])), 'pás z aplikace není video pro závodníky');
        $l = Kernel::call('camList', ['race_id' => $rid]);
        T::eq([null, 'app'], [$l['clips'][0]['url'], $l['clips'][0]['reason']]);
        T::ok(str_starts_with(Camera::label(Db::one('SELECT * FROM cam_clips WHERE id = ?', [$c['id']])), 'Foto finiš z aplikace'));
    },
    'Kamera v cíli (2.9.73): video k foto finiši z aplikace – na vyžádání po částech, navázání, vt ke sloupcům pásu' => function () {
        T::fresh();
        [$r, $S] = hz_setup(14);
        $rid = $r['id'];
        Kernel::call('heatsSeed', ['race_id' => $rid, 'event_id' => $S]);
        $a = hz_state($rid, $S)['starts'][0];
        $p = Kernel::call('pinCreate', ['race_id' => $rid, 'label' => 'Foto finiš', 'valid_from' => time() - 60, 'valid_to' => time() + 3600]);
        $_COOKIE = []; \Sup\Core\Auth::reset(); $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
        $me = Kernel::call('loginPin', ['slug' => $r['slug'], 'pin' => $p['pin']]);
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $me['csrf'];
        $now = (int)floor(microtime(true) * 1000);
        $w = 240;
        $frames = array_map(fn($i) => round($i / 240, 3), range(0, $w - 1));
        $im = imagecreatetruecolor($w, 100); ob_start(); imagejpeg($im, null, 80); $jpg = (string)ob_get_clean();
        $clip = ['uid' => 'app-01JVIDEO001', 'started_at' => $now - 5000, 'ended_at' => $now - 5000 + 996, 'frames' => $frames, 'fps' => 240];
        T::err('NOT_FOUND', fn() => Kernel::call('camAppVideo', ['race_id' => $rid, 'uid' => 'app-01JVIDEO001', 'size' => 5000, 'mime' => 'video/mp4']), 'bez pásu nejde');
        $c = Kernel::call('camAppStrip', ['race_id' => $rid, 'clip' => $clip, 'start_id' => $a['id'], 'mime' => 'image/jpeg', 'b64' => base64_encode($jpg)]);
        T::err('VALIDATION', fn() => Kernel::call('camAppVideo', ['race_id' => $rid, 'uid' => 'app-01JVIDEO001', 'size' => 5000, 'mime' => 'video/webm']), 'jen MP4');
        $vt = array_map(fn($i) => round($i / 240 + 0.0001, 4), range(0, $w - 1));
        $data = km_mp4(5000);
        $v = Kernel::call('camAppVideo', ['race_id' => $rid, 'uid' => 'app-01JVIDEO001', 'size' => 5000, 'mime' => 'video/mp4', 'vt' => $vt]);
        T::eq([$c['id'], 'ok', null, 0, 5000], [$v['id'], $v['status'], $v['url'], $v['received'], $v['size']], 'pás zůstává, video čeká');
        $v = Kernel::call('camChunk', ['race_id' => $rid, 'id' => $v['id'], 'offset' => 0, 'b64' => base64_encode(substr($data, 0, 2000))]);
        T::eq([2000, null], [$v['received'], $v['url']]);
        // přerušené nahrávání: stejné ohlášení naváže
        $v = Kernel::call('camAppVideo', ['race_id' => $rid, 'uid' => 'app-01JVIDEO001', 'size' => 5000, 'mime' => 'video/mp4', 'vt' => $vt]);
        T::eq(2000, $v['received'], 'navázání');
        while ($v['url'] === null) $v = Kernel::call('camChunk', ['race_id' => $rid, 'id' => $v['id'], 'offset' => $v['received'], 'b64' => base64_encode(substr($data, $v['received'], 2000))]);
        T::ok(str_contains($v['url'], 'video.php') && $v['pf'] !== null, 'video i pás');
        T::ok(Camera::file($rid, $v['id']) !== null);
        $g = Kernel::call('camGet', ['race_id' => $rid, 'id' => $v['id']]);
        T::eq([$w, 0.0001, $w], [count($g['vt']), $g['vt'][0], count($g['frames'])]);
        // znovu ohlášené hotové video nic nezmění; nový pás ke stejnému uid video nechá
        T::eq($v['url'], Kernel::call('camAppVideo', ['race_id' => $rid, 'uid' => 'app-01JVIDEO001', 'size' => 9000, 'mime' => 'video/mp4'])['url']);
        $c2 = Kernel::call('camAppStrip', ['race_id' => $rid, 'clip' => $clip, 'mime' => 'image/jpeg', 'b64' => base64_encode($jpg)]);
        T::ok($c2['url'] !== null, 'video zůstává');
        T::ok(str_contains(Camera::label(Db::one('SELECT * FROM cam_clips WHERE id = ?', [$v['id']])), 's videem'));
        T::eq(1, (int)Db::val("SELECT COUNT(*) FROM audit WHERE action = 'cam.app_video'"));
        // nesedící počet časů ve videu = bez vt (video jde podle snímků/s)
        $c3 = Kernel::call('camAppStrip', ['race_id' => $rid, 'clip' => ['uid' => 'app-01JVIDEO002'] + $clip, 'mime' => 'image/jpeg', 'b64' => base64_encode($jpg)]);
        Kernel::call('camAppVideo', ['race_id' => $rid, 'uid' => 'app-01JVIDEO002', 'size' => 5000, 'mime' => 'video/mp4', 'vt' => [0, 0.1]]);
        T::eq([], Kernel::call('camGet', ['race_id' => $rid, 'id' => $c3['id']])['vt']);
        // 2.9.74: stav záznamů pro seznam v aplikaci
        $st = Kernel::call('camAppStatus', ['race_id' => $rid, 'uids' => ['app-01JVIDEO001', 'app-01JVIDEO002', 'app-NEZNAMY0001', 'x']]);
        usort($st, fn($a, $b) => strcmp($a['uid'], $b['uid']));
        T::eq([['app-01JVIDEO001', true, true], ['app-01JVIDEO002', true, false]], array_map(fn($x) => [$x['uid'], $x['strip'], $x['video']], $st));
        T::eq([5000, 0], [$st[0]['received'], $st[1]['received']]);
        T::eq('✓', $st[0]['heat'], 'spárováno s rozjížďkou');
        // 2.9.74: otočení videa – matice v tkhd, čára s videem
        $mat = fn($d) => pack('N9', ...$d);
        $tkhd = "\0\0\0\0" . str_repeat("\0", 36) . $mat([0x10000, 0, 0, 0, 0x10000, 0, 0, 0, 0x40000000]) . pack('NN', 1280 << 16, 720 << 16);
        $box = fn($t, $b) => pack('N', strlen($b) + 8) . $t . $b;
        $mp4 = $box('ftyp', 'isom') . $box('moov', $box('mvhd', str_repeat("\0", 100)) . $box('trak', $box('tkhd', $tkhd) . $box('mdia', 'x'))) . $box('mdat', str_repeat('v', 300));
        $c4 = Kernel::call('camAppStrip', ['race_id' => $rid, 'clip' => ['uid' => 'app-01JVIDEO004', 'line' => ['ax' => 0.2, 'ay' => 0.1, 'bx' => 0.3, 'by' => 0.9]] + $clip, 'mime' => 'image/jpeg', 'b64' => base64_encode($jpg)]);
        $v4 = Kernel::call('camAppVideo', ['race_id' => $rid, 'uid' => 'app-01JVIDEO004', 'size' => strlen($mp4), 'mime' => 'video/mp4']);
        Kernel::call('camChunk', ['race_id' => $rid, 'id' => $v4['id'], 'offset' => 0, 'b64' => base64_encode($mp4)]);
        T::err('FORBIDDEN', fn() => Kernel::call('camRotate', ['race_id' => $rid, 'id' => $v4['id']]), 'PIN časomíry neotáčí');
        T::as('admin@example.cz', 'Admin-heslo-1');
        $xy = fn($l) => array_intersect_key($l, array_flip(['ax', 'ay', 'bx', 'by']));
        // 2.9.75: aplikace do 0.14 – čára v obrazu na výšku (snímač 90°), video neotočené → přes neotočené video čára otočená o −90°
        T::eq(['ax' => 0.1, 'ay' => 0.8, 'bx' => 0.9, 'by' => 0.7], $xy(Kernel::call('camGet', ['race_id' => $rid, 'id' => $v4['id']])['line']), 'čára přes neotočené video');
        T::eq(90, Kernel::call('camRotate', ['race_id' => $rid, 'id' => $v4['id']])['rot']);
        $raw = file_get_contents(Camera::file($rid, $v4['id'])[1]);
        T::eq([0, 0x10000, 0, 0xFFFF0000, 0], array_slice(array_values(unpack('N9', substr($raw, strpos($raw, 'tkhd') + 4 + 40, 36))), 0, 5), 'matice 90°');
        $g = Kernel::call('camGet', ['race_id' => $rid, 'id' => $v4['id']]);
        T::eq(['ax' => 0.2, 'ay' => 0.1, 'bx' => 0.3, 'by' => 0.9], $xy($g['line']), 'po otočení na výšku čára jak ji telefon nakreslil');
        T::eq([180, 270, 0], array_map(fn() => Kernel::call('camRotate', ['race_id' => $rid, 'id' => $v4['id']])['rot'], [1, 2, 3]), 'dokola');
        T::eq(['ax' => 0.1, 'ay' => 0.8, 'bx' => 0.9, 'by' => 0.7], $xy(Kernel::call('camGet', ['race_id' => $rid, 'id' => $v4['id']])['line']), 'dokola zpět');
        // záznam otočený ve 2.9.74 (čára se otáčela se souborem) se opraví
        Kernel::call('camRotate', ['race_id' => $rid, 'id' => $v4['id']]);
        Db::update('cam_clips', ['meta' => json_encode(['vt' => [], 'app' => true, 'rot' => 90, 'line' => ['ax' => 0.1, 'ay' => 0.2, 'bx' => 0.1, 'by' => 0.3]])], 'id = ?', [$v4['id']]);
        T::eq(['ax' => 0.2, 'ay' => 0.9, 'bx' => 0.3, 'by' => 0.9], $xy(Kernel::call('camGet', ['race_id' => $rid, 'id' => $v4['id']])['line']), 'oprava čáry z 2.9.74');
        // aplikace 0.16 posílá lrot = otočení videa – čára sedí bez otáčení
        Db::update('cam_clips', ['meta' => json_encode(['vt' => [], 'app' => true, 'lrot' => 90, 'lv' => 2, 'line' => ['ax' => 0.2, 'ay' => 0.1, 'bx' => 0.3, 'by' => 0.9]])], 'id = ?', [$v4['id']]);
        T::eq(['ax' => 0.2, 'ay' => 0.1, 'bx' => 0.3, 'by' => 0.9], $xy(Kernel::call('camGet', ['race_id' => $rid, 'id' => $v4['id']])['line']), 'lrot z aplikace');
        // 2.9.78: dojezdy klepnuté v časomíře → natáčení podle dojezdů
        $S1 = '01JPNG00000000000000000001'; $S2 = '01JPNG00000000000000000002';
        Camera::$now = 1_000_000;
        T::eq(null, Kernel::call('camPing', ['race_id' => $rid])['sid'], 'zatím nic');
        Kernel::call('camFinPing', ['race_id' => $rid, 'start_id' => $S1, 'n' => 1, 'of' => 4]);
        Camera::$now = 1_003_000;
        Kernel::call('camFinPing', ['race_id' => $rid, 'start_id' => $S1, 'n' => 3, 'of' => 4]);
        $p = Kernel::call('camPing', ['race_id' => $rid, 'start_id' => $S1]);
        T::eq([1_000_000, 1_003_000, 3, 4], [$p['first'], $p['last'], $p['n'], $p['of']]);
        Camera::$now = 1_004_000;
        Kernel::call('camFinPing', ['race_id' => $rid, 'start_id' => $S1, 'n' => 3, 'of' => 4]);
        T::eq(1_003_000, Kernel::call('camPing', ['race_id' => $rid, 'start_id' => $S1])['last'], 'stejný počet = poslední dojezd se nemění');
        Camera::$now = 1_010_000;
        Kernel::call('camFinPing', ['race_id' => $rid, 'start_id' => $S2, 'n' => 1, 'of' => 6]);
        T::eq($S2, Kernel::call('camPing', ['race_id' => $rid])['sid'], 'nejnovější rozjížďka');
        Kernel::call('camFinPing', ['race_id' => $rid, 'start_id' => $S2, 'n' => 0, 'of' => 6]);
        T::eq($S1, Kernel::call('camPing', ['race_id' => $rid])['sid'], 'vymazané dojezdy');
        Camera::$now = null;
        // 2.9.78: hromadné mazání vybraných videí
        $before = count(Kernel::call('camList', ['race_id' => $rid])['clips']);
        $r = Kernel::call('camDeleteMany', ['race_id' => $rid, 'what' => 'ids', 'ids' => [$v4['id'], 999999]]);
        T::eq([1, $before - 1], [$r['deleted'], count($r['clips'])], 'smazáno jen vybrané');
    },
];
