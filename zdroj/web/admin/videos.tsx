import type { ComponentChildren } from 'preact';
import { useEffect, useRef, useState } from 'preact/hooks';
import qrcode from 'qrcode-generator';
import { call, type Ret } from '../shared/api';
import { alignTaps, clipPosOf, clipTimeAt, clockCs, drawCamLine, slowOf, stripCrossings, stripFromVideo, type CamLine, type Mark } from '../shared/camline';
import { addTexts, t } from '../shared/i18n';
import { Button, Sheet, toast, toastErr, ask } from '../shared/ui';
import { burn } from '../shared/videnc';
import type { Race } from './races';

/**
 * Videa z cílové kamery v administraci (2.9.16, jako 0.21.30–0.21.62): stránka 📹 Videa z cíle v menu závodu (jakmile má závod video),
 * přehrávač s krokováním po snímcích a serverovým časem snímku, čas a cílová čára přes čisté video, stažení (čisté / s časem a čarou),
 * mazání (pořadatel). V záložce Long distance 🎬 u dojezdů, ke kterým je video, a karta Průjezdy kamerou bez dojezdu.
 */
addTexts({
  'cv.loading': 'Načítám videa…', 'cv.none': 'Zatím žádné video. Videa nahrává mobilní časomíra v pohledu 📹 Kamera – telefon na stativu u cílové čáry.',
  'cv.count': '{n} {w} · {mb} MB', 'cv.w1': 'video', 'cv.w2': 'videa', 'cv.w5': 'videí', 'cv.part': ' · nahrává se {n}', 'cv.f_all': 'Vše', 'cv.f_paired': 'K dojezdu', 'cv.f_loose': 'Nepřiřazená', 'cv.f_empty': 'Ve zvoleném filtru nic není.',
  'cv.paired': 'k dojezdu', 'cv.loose_b': 'bez dojezdu', 'cv.r_cross': 'Průjezd', 'cv.r_manual': 'Ruční záznam',
  'cv.pick_all': 'Vybrat vše v seznamu', 'cv.picked': 'vybráno {n}', 'cv.del_sel': 'Smazat vybraná ({n})', 'cv.del_sel_q': 'Smazat {n} vybraných videí z cíle?', 'cv.pick': 'Vybrat video',
  'cv.del_loose': 'Smazat bez dojezdu ({n})', 'cv.del_all': 'Smazat vše ({n})', 'cv.del_loose_q': 'Smazat {n} videí bez dojezdu (v jejich čase není dojezd ani čas bez čísla)?',
  'cv.del_all_q': 'Smazat všech {n} videí z cíle tohoto závodu? Videa, která se teprve nahrávají z telefonů, zůstanou.', 'cv.deleted': 'Smazáno videí: {n}.',
  'cv.archived': 'Závod je archivovaný – videa z cíle už nejsou potřeba a zabírají místo na serveru. Doporučujeme je smazat (Smazat vše dole).',
  'cv.load': 'Načítám video… {p} %', 'cv.load_err': 'Video nejde načíst: {e}', 'cv.prep': 'Připravuji video k posouvání {p} %…', 'cv.frame_prev': '◀ snímek', 'cv.frame_next': 'snímek ▶',
  'cv.ov': 'čas a cílová čára', 'cv.tframe': 'čas snímku', 'cv.passes': 'Průjezdy:', 'cv.speed': 'Rychlost', 'cv.meta': '{r} · {fps} snímků/s · {w}×{h} · nahrál {by}',
  'cv.rot': 'Otočit', 'cv.rot_t': 'Otočit video o 90° po směru hodinových ručiček (video natočené na výšku se nahrálo naležato)',
  'cv.dl': '⬇ Stáhnout', 'cv.burn': '⬇ S časem a čarou', 'cv.burn_t': 'Video se v prohlížeči přepočítá s časem a cílovou čárou – trvá tak dlouho jako video.', 'cv.burning': 'Přepočítávám… {p} %',
  'cv.del': 'Smazat', 'cv.del_q': 'Smazat video {t}?', 'cv.seek': 'Posun ve videu', 'cv.loose_t': '🎬 Průjezdy kamerou bez dojezdu', 'cv.loose_h': 'Kamera zaznamenala průjezd cílovou čárou, ale do 2 s není zapsaný žádný dojezd ani čas bez čísla.',
  'cv.video': '🎬 Video', 'cv.add_free': '+ Čas bez čísla', 'cv.add_free_q': 'Zapsat čas bez čísla {t} z průjezdu kamerou?', 'cv.title': '🎬 Videa z cíle', 'cv.fin_at': 'dojezd {t} · snímek {d}',
  'cv.free_here': '+ Čas bez čísla z tohoto snímku', 'cv.close': 'Zavřít', 'cv.open_all': '🎬 Videa z cíle ({n})', 'cv.vid_t': 'Video z cíle k dojezdu',
  'cv.f_relay': 'Štafeta', 'cv.f_heat': 'Této rozjížďky', 'cv.heat_none': 'K rozjížďce se žádné video nenašlo (bez startu a klepnutí časoměřiče). Vyberte video s jejím dojezdem a spárujte ho.',
  'cv.pair': 'Spárovat s rozjížďkou…', 'cv.pick_heat': '– rozjížďka –', 'cv.pair_go': 'Spárovat', 'cv.unpair': 'Zrušit spárování', 'cv.no_heats': 'Závod nemá nasazené rozjížďky.',
  'cv.paired_ok': 'Video spárováno s rozjížďkou.', 'cv.unpaired_ok': 'Spárování zrušeno.', 'cv.paired_this': 'spárováno s touto rozjížďkou', 'cv.pair_this': 'Spárovat s touto rozjížďkou',
  'cv.pair_this_h': 'Pak se video otevře rovnou z rozjížďky.',
  'pf.title': 'Foto finiš', 'pf.none': 'Video nemá pás foto finiše ani uloženou cílovou čáru.', 'pf.none_line': 'Video nemá pás foto finiše – lze ho vytvořit z videa (trvá tak dlouho jako video).',
  'pf.make': 'Vytvořit foto finiš z videa', 'pf.making': 'Vytvářím {p} %', 'pf.img_err': 'Pás foto finiše se nepodařilo načíst.', 'pf.hint': 'Klepnutím do pásu se video posune na snímek. Vodorovně čas, svisle cílová čára.',
  'pf.full': 'Pás na celou výšku okna', 'pf.unfull': 'Zpět (Esc)', 'pf.full_hint': '← → po snímku (Shift po 10), Esc zpět',
  'pf.whole': 'Celý', 'pf.add': 'Značka na kurzoru', 'pf.auto': 'Značky z průjezdů', 'pf.auto_t': 'Průjezdy cílovou čárou podle pásu (a kamery), u rozjížďky spojené s pořadím klepnutým časoměřičem',
  'pf.finding': 'Hledám průjezdy…', 'pf.auto_q': 'Dosavadní značky se nahradí značkami z průjezdů. Pokračovat?', 'pf.auto_taps': 'Značky z průjezdů: {n} spojeno s klepnutím časoměřiče (zpoždění klepnutí {d} s)',
  'pf.auto_tap_only': ', {n} jen podle klepnutí', 'pf.auto_free': ', {n} průjezdů bez závodníka', 'pf.auto_n': 'Nalezeno průjezdů: {n}', 'pf.auto_ord': ' – závodníci podle zapsaného pořadí', 'pf.auto_none': 'Průjezdy cílovou čárou se nenašly.',
  'pf.hint_heat': 'Značku dejte na špičku prkna každého závodníka a vyberte, kdo to je.', 'pf.hint_marks': 'Značky ukážou rozdíl časů.', 'pf.clear': 'Smazat značky',
  'pf.from_start': 'čas od startu rozjížďky', 'pf.racer': '– závodník –', 'pf.close': 'těsně', 'pf.close_t': 'Do 0,2 s za předchozím – zkontrolujte', 'pf.close_tap': 'Časoměřič klepl do 1 s po sobě – pořadí ověřte v pásu',
  'pf.est': 'odhad', 'pf.est_t': 'Kamera tu průjezd nenašla – značka je podle klepnutí časoměřiče, posuňte ji na špičku prkna', 'pf.go': 'Na snímek značky', 'pf.move': 'Posunout značku na kurzor', 'pf.del': 'Smazat značku',
  'pf.named': '{n} z {m} závodníků označeno', 'pf.need_marks': 'Nejdřív dejte značky a vyberte závodníky.', 'pf.propose': 'Navrhnout pořadí', 'pf.propose_t': 'Navrhnout pořadí a časy', 'pf.back': '↩ Zpět k zápisu výsledků',
  'race.extcam': 'Video z kamery', 'race.extcam_t': 'Videa z cíle: nahrát video z telefonu nebo akční kamery a srovnat jeho čas podle dojezdu',
  'ex.slow': 'Zpomalení', 'ex.slow_1': '1× (reálná rychlost)', 'ex.slow_b': 'zpomaleno {s}×', 'ex.fps_is': 've videu {v} snímků/s · skutečně {r} snímků/s',
  'ex.slow_t': 'Video ze zpomaleného záznamu, které se přehrává pomalu (např. natočeno 240 snímků/s a uloženo jako 30): zvolte, kolikrát je zpomalené – časy se přepočítají. Video, které se přehrává ve skutečné rychlosti (i když má 120 nebo 240 snímků/s), nechte 1×.',
  'ex.line_draw': '✎ Zakreslit cílovou čáru', 'ex.line_edit': '✎ Upravit cílovou čáru', 'ex.line_save': 'Uložit čáru', 'ex.line_cancel': 'Zrušit',
  'ex.line_hint': 'Posuňte body A a B tažením na cílové bóje (celou čáru tažením za střed). Pak Uložit čáru a pod videem Vytvořit foto finiš z videa. Kamera se během videa nesmí hýbat.',
  'ex.line_pf_note': 'Nová čára smaže dosavadní pás foto finiše (vytvoříte ho znovu). Pokračovat?', 'pf.none_ext': 'Pro foto finiš zakreslete do videa cílovou čáru (✎ Zakreslit cílovou čáru výše).',
  'ex.ext': 'Externí kamera', 'ex.est_file': 'čas odhadnutý ze souboru – srovnejte', 'ex.est_guess': 'čas neznámý – srovnejte', 'ex.synced_no': 'srovnán podle dojezdu č. {n}',
  'ex.synced_clock': 'srovnán podle času {t}', 'ex.on_frame': 'Na zobrazeném snímku', 'ex.no': 'č.', 'ex.no_l': 'Startovní číslo dojíždějícího', 'ex.by_no': 'dojíždí ✓',
  'ex.by_no_t': 'Na zobrazeném snímku dojíždí závodník s tímto číslem – podle jeho dojezdu v long distance se srovná čas celého videa', 'ex.or_clock': 'nebo čas snímku', 'ex.clock_l': 'Čas zobrazeného snímku', 'ex.set': 'Nastavit',
  'cv.app': 'Foto finiš z aplikace', 'cv.app_meta': '{fps} snímků/s · {n} snímků · bez videa (zůstalo v telefonu)', 'cv.r_app': '📱 foto finiš z aplikace', 'cv.app_by': 'Nahrál {by} · {d}',
  'ap.btn': 'Aplikace pro Android', 'ap.title': 'Aplikace SUP Fotofiniš pro Android', 'ap.what': 'Krok 1 – test telefonu: aplikace zjistí, jestli telefon umí zpomalené snímání 120 / 240 snímků/s pro foto finiš přímo v telefonu (bez nošení videa k počítači), naměří skutečné snímky/s a ověří hodiny proti serveru. Nic neukládá ani neodesílá.', 'ap.scan': 'Naskenujte QR kód telefonem s Androidem, nebo otevřete v telefonu:', 'ap.next': 'Na stránce aplikaci stáhněte, nainstalujte, klepněte na Propojit, v aplikaci Vyzkoušet a výsledek pošlete pomocí Sdílet výsledek.',
  'ex.up_btn': 'Nahrát video z kamery', 'ex.up_t': 'Video z telefonu nebo akční kamery (GoPro, DJI Osmo…) – MP4 / MOV s kodekem H.264, nejvýš 10 minut a 300 MB',
  'ex.bad_type': 'Nahrajte video MP4, MOV nebo WebM.', 'ex.too_big': 'Video je větší než 300 MB – zkraťte ho v aplikaci kamery na úsek s dojezdy.', 'ex.too_long': 'Video je delší než 10 minut – zkraťte ho na úsek s dojezdy.',
  'ex.no_play': 'Prohlížeč video nepřehraje – nejspíš je v HEVC (H.265). Přepněte kameru na H.264 (iPhone: Nastavení → Fotoaparát → Formáty → Nejkompatibilnější; GoPro / DJI: kodek H.264) nebo video převeďte.',
  'ex.probe': 'Kontroluji video…', 'ex.up': 'Nahrávám {p} %', 'ex.done': 'Video nahráno. Čas je odhadnutý ze souboru – srovnejte ho podle dojezdu (číslo a dojíždí ✓) nebo času snímku.',
  'ex.done_guess': 'Video nahráno. Čas videa není známý – srovnejte ho podle dojezdu (číslo a dojíždí ✓) nebo času snímku.',
  'pf.prop_title': 'Návrh z foto finiše', 'pf.was': 'zapsáno: {n}.', 'pf.was_none': 'nezapsáno', 'pf.rest': 'Neoznačení závodníci zůstanou za označenými.', 'pf.apply': 'Použít návrh', 'pf.drop': 'Zahodit návrh', 'pf.btn': '📷 Foto finiš',
}, {
  'cv.loading': 'Loading videos…', 'cv.none': 'No video yet. Videos are recorded by the mobile timing in the 📹 Camera view – a phone on a tripod at the finish line.',
  'cv.count': '{n} {w} · {mb} MB', 'cv.w1': 'video', 'cv.w2': 'videos', 'cv.w5': 'videos', 'cv.part': ' · {n} uploading', 'cv.f_all': 'All', 'cv.f_paired': 'With finish', 'cv.f_loose': 'Unassigned', 'cv.f_empty': 'Nothing in this filter.',
  'cv.paired': 'with finish', 'cv.loose_b': 'no finish', 'cv.r_cross': 'Crossing', 'cv.r_manual': 'Manual recording',
  'cv.pick_all': 'Select all in the list', 'cv.picked': '{n} selected', 'cv.del_sel': 'Delete selected ({n})', 'cv.del_sel_q': 'Delete {n} selected finish videos?', 'cv.pick': 'Select video',
  'cv.del_loose': 'Delete without finish ({n})', 'cv.del_all': 'Delete all ({n})', 'cv.del_loose_q': 'Delete {n} videos without a finish (no finish or time without bib in their time)?',
  'cv.del_all_q': 'Delete all {n} finish videos of this race? Videos still uploading from phones stay.', 'cv.deleted': 'Videos deleted: {n}.',
  'cv.archived': 'The race is archived – finish videos are no longer needed and take space on the server. We recommend deleting them (Delete all below).',
  'cv.load': 'Loading video… {p} %', 'cv.load_err': 'The video cannot be loaded: {e}', 'cv.prep': 'Preparing the video for seeking {p} %…', 'cv.frame_prev': '◀ frame', 'cv.frame_next': 'frame ▶',
  'cv.ov': 'time and finish line', 'cv.tframe': 'frame time', 'cv.passes': 'Crossings:', 'cv.speed': 'Speed', 'cv.meta': '{r} · {fps} fps · {w}×{h} · uploaded by {by}',
  'cv.rot': 'Rotate', 'cv.rot_t': 'Rotate the video 90° clockwise (a portrait video was uploaded lying on its side)',
  'cv.dl': '⬇ Download', 'cv.burn': '⬇ With time and line', 'cv.burn_t': 'The browser re-encodes the video with the time and finish line – takes as long as the video.', 'cv.burning': 'Re-encoding… {p} %',
  'cv.del': 'Delete', 'cv.del_q': 'Delete video {t}?', 'cv.seek': 'Seek in video', 'cv.loose_t': '🎬 Camera crossings without a finish', 'cv.loose_h': 'The camera recorded a finish line crossing, but no finish or time without bib was recorded within 2 s.',
  'cv.video': '🎬 Video', 'cv.add_free': '+ Time without bib', 'cv.add_free_q': 'Record time without bib {t} from the camera crossing?', 'cv.title': '🎬 Finish videos', 'cv.fin_at': 'finish {t} · frame {d}',
  'cv.free_here': '+ Time without bib from this frame', 'cv.close': 'Close', 'cv.open_all': '🎬 Finish videos ({n})', 'cv.vid_t': 'Finish video',
  'cv.f_relay': 'Relay', 'cv.f_heat': 'This heat', 'cv.heat_none': 'No video found for the heat (no start or timer taps). Pick the video with its finish and pair it.',
  'cv.pair': 'Pair with heat…', 'cv.pick_heat': '– heat –', 'cv.pair_go': 'Pair', 'cv.unpair': 'Unpair', 'cv.no_heats': 'The race has no seeded heats.',
  'cv.paired_ok': 'Video paired with the heat.', 'cv.unpaired_ok': 'Pairing removed.', 'cv.paired_this': 'paired with this heat', 'cv.pair_this': 'Pair with this heat',
  'cv.pair_this_h': 'The video then opens directly from the heat.',
  'pf.title': 'Photo finish', 'pf.none': 'The video has no photo finish strip or saved finish line.', 'pf.none_line': 'The video has no photo finish strip – it can be made from the video (takes as long as the video).',
  'pf.make': 'Make photo finish from video', 'pf.making': 'Making {p} %', 'pf.img_err': 'The photo finish strip could not be loaded.', 'pf.hint': 'Tap the strip to move the video to that frame. Horizontal time, vertical finish line.',
  'pf.full': 'Full-height strip', 'pf.unfull': 'Back (Esc)', 'pf.full_hint': '← → frame by frame (Shift by 10), Esc back',
  'pf.whole': 'All', 'pf.add': 'Mark at cursor', 'pf.auto': 'Marks from crossings', 'pf.auto_t': 'Finish line crossings from the strip (and camera), for a heat matched with the timer taps',
  'pf.finding': 'Finding crossings…', 'pf.auto_q': 'Existing marks will be replaced by marks from crossings. Continue?', 'pf.auto_taps': 'Marks from crossings: {n} matched with timer taps (tap delay {d} s)',
  'pf.auto_tap_only': ', {n} from taps only', 'pf.auto_free': ', {n} crossings without competitor', 'pf.auto_n': 'Crossings found: {n}', 'pf.auto_ord': ' – competitors by the entered order', 'pf.auto_none': 'No finish line crossings found.',
  'pf.hint_heat': 'Put a mark on the board tip of each competitor and choose who it is.', 'pf.hint_marks': 'Marks show time gaps.', 'pf.clear': 'Clear marks',
  'pf.from_start': 'time from heat start', 'pf.racer': '– competitor –', 'pf.close': 'close', 'pf.close_t': 'Within 0.2 s of the previous – check', 'pf.close_tap': 'Timer tapped within 1 s – check the order in the strip',
  'pf.est': 'estimate', 'pf.est_t': 'The camera found no crossing here – the mark is from the timer tap, move it to the board tip', 'pf.go': 'Go to mark frame', 'pf.move': 'Move mark to cursor', 'pf.del': 'Delete mark',
  'pf.named': '{n} of {m} competitors marked', 'pf.need_marks': 'Put marks and choose competitors first.', 'pf.propose': 'Propose order', 'pf.propose_t': 'Propose order and times', 'pf.back': '↩ Back to result entry',
  'race.extcam': 'Camera video', 'race.extcam_t': 'Finish videos: upload a video from a phone or action camera and align its time by a finish',
  'ex.slow': 'Slow motion', 'ex.slow_1': '1× (real speed)', 'ex.slow_b': 'slowed {s}×', 'ex.fps_is': '{v} fps in the video · really {r} fps',
  'ex.slow_t': 'A slow-motion video that plays slowly (e.g. shot at 240 fps and saved as 30): choose how many times it is slowed – times are recomputed. Leave 1× for a video that plays at real speed (even with 120 or 240 fps).',
  'ex.line_draw': '✎ Draw finish line', 'ex.line_edit': '✎ Edit finish line', 'ex.line_save': 'Save line', 'ex.line_cancel': 'Cancel',
  'ex.line_hint': 'Drag points A and B onto the finish buoys (drag the middle to move the whole line). Then Save line and below the video Make photo finish from video. The camera must not move during the video.',
  'ex.line_pf_note': 'A new line deletes the existing photo finish strip (make it again). Continue?', 'pf.none_ext': 'For a photo finish draw the finish line into the video (✎ Draw finish line above).',
  'ex.ext': 'External camera', 'ex.est_file': 'time estimated from the file – align it', 'ex.est_guess': 'time unknown – align it', 'ex.synced_no': 'aligned by finish of bib {n}',
  'ex.synced_clock': 'aligned by time {t}', 'ex.on_frame': 'On the shown frame', 'ex.no': 'bib', 'ex.no_l': 'Bib of the finisher', 'ex.by_no': 'finishes ✓',
  'ex.by_no_t': 'The competitor with this bib finishes on the shown frame – the whole video is aligned to their long distance finish', 'ex.or_clock': 'or frame time', 'ex.clock_l': 'Time of the shown frame', 'ex.set': 'Set',
  'cv.app': 'Photo finish from the app', 'cv.app_meta': '{fps} fps · {n} frames · no video (kept in the phone)', 'cv.r_app': '📱 photo finish from the app', 'cv.app_by': 'Uploaded by {by} · {d}',
  'ap.btn': 'Android app', 'ap.title': 'SUP Photo finish app for Android', 'ap.what': 'Step 1 – phone check: the app finds out whether the phone can capture slow motion 120 / 240 fps for a photo finish right in the phone (no carrying video to a computer), measures real frames per second and checks the clock against the server. It stores and sends nothing.', 'ap.scan': 'Scan the QR code with an Android phone or open on the phone:', 'ap.next': 'Download and install the app on that page, tap Connect, then Try in the app and send the result with Share result.',
  'ex.up_btn': 'Upload camera video', 'ex.up_t': 'Video from a phone or action camera (GoPro, DJI Osmo…) – MP4 / MOV with H.264, at most 10 minutes and 300 MB',
  'ex.bad_type': 'Upload an MP4, MOV or WebM video.', 'ex.too_big': 'The video is larger than 300 MB – trim it to the finishes in the camera app.', 'ex.too_long': 'The video is longer than 10 minutes – trim it to the finishes.',
  'ex.no_play': 'The browser cannot play the video – probably HEVC (H.265). Switch the camera to H.264 (iPhone: Settings → Camera → Formats → Most Compatible; GoPro / DJI: H.264 codec) or convert the video.',
  'ex.probe': 'Checking video…', 'ex.up': 'Uploading {p} %', 'ex.done': 'Video uploaded. The time is estimated from the file – align it by a finish (bib and finishes ✓) or frame time.',
  'ex.done_guess': 'Video uploaded. The video time is unknown – align it by a finish (bib and finishes ✓) or frame time.',
  'pf.prop_title': 'Photo finish proposal', 'pf.was': 'entered: {n}.', 'pf.was_none': 'not entered', 'pf.rest': 'Unmarked competitors stay behind the marked ones.', 'pf.apply': 'Use proposal', 'pf.drop': 'Discard proposal', 'pf.btn': '📷 Photo finish',
});

type List = Ret<'camList'>;
type ClipL = List['clips'][number];
type Full = Ret<'camGet'>;
const PAIR = 3000;

/** Videa závodu pro 🎬 u dojezdů (obnoví se po 30 s, chyby se tiše přejdou – závod bez videí, správce federace). */
export function useClips(raceId: string, tick?: unknown): List | null {
  const [l, setL] = useState<List | null>(null);
  useEffect(() => {
    let off = false;
    const go = () => call('camList', { race_id: raceId }).then(r => { if (!off) setL(r); }).catch(() => {});
    go();
    const iv = setInterval(go, 30000);
    return () => { off = true; clearInterval(iv); };
  }, [raceId, tick]);
  return l;
}

/** Klip, ve kterém je čas ms (±3 s; přednost má ten, kde je čas nejblíž středu). */
export function clipFor(l: List | null, ms: number | null): ClipL | null {
  if (!l || ms === null) return null;
  let best: ClipL | null = null, bd = 1e15;
  for (const c of l.clips) {
    if (ms < c.started_at - PAIR || ms > c.ended_at + PAIR) continue;
    const d = Math.abs(ms - (c.started_at + c.ended_at) / 2) + (ms < c.started_at || ms > c.ended_at ? 1e9 : 0);
    if (d < bd) { bd = d; best = c; }
  }
  return best;
}

const OVK = 'sup2-cv-ov';
const ovDefault = () => { try { return localStorage.getItem(OVK) !== '0'; } catch { return true; } };

/* ---------------- načtení celého videa do prohlížeče (posun ve videu z telefonu funguje spolehlivě) ---------------- */
const cache = new Map<number, string>();   // id klipu → blob URL (poslední 3)
async function fetchVideo(url: string, id: number, size: number, onp: (p: number) => void): Promise<string> {
  const hit = cache.get(id);
  if (hit) return hit;
  if (size > 400 * 1048576) return url;   // velké video po částech ze serveru (Range)
  const r = await fetch(url, { credentials: 'same-origin' });
  if (!r.ok || !r.body) throw new Error('HTTP ' + r.status);
  const rd = r.body.getReader(), parts: BlobPart[] = [];
  let got = 0;
  for (;;) { const { done, value } = await rd.read(); if (done) break; parts.push(value); got += value.length; onp(Math.min(99, Math.round(got / Math.max(1, size) * 100))); }
  const u = URL.createObjectURL(new Blob(parts, { type: r.headers.get('Content-Type') || 'video/mp4' }));
  cache.set(id, u);
  while (cache.size > 3) { const [k, v] = cache.entries().next().value as [number, string]; URL.revokeObjectURL(v); cache.delete(k); }
  return u;
}

/** Overlay jednoho snímku: tenká cílová čára (blikne do 0,15 s od průjezdu) a čas. */
function overlay(x: CanvasRenderingContext2D, w: number, h: number, c: Full, ms: number) {
  const L = c.line as CamLine | null;
  if (L) {
    const flash = c.events.some(e => Math.abs(e - ms) < 150), sc = Math.max(w, h) / 640;
    x.save(); x.lineCap = 'round'; x.beginPath(); x.moveTo(L.ax * w, L.ay * h); x.lineTo(L.bx * w, L.by * h);
    x.lineWidth = Math.max(1.5, sc * (flash ? 3 : 2)); x.strokeStyle = flash ? '#ef4444' : '#06b6d4'; x.stroke(); x.restore();
  }
  const fs = Math.max(13, Math.round(Math.min(w, h) / 22)), txt = clockCs(ms);
  x.save(); x.font = `bold ${fs}px monospace`; x.textBaseline = 'middle'; x.textAlign = 'left';
  x.fillStyle = 'rgba(15,23,42,.72)'; x.fillRect(0, 0, x.measureText(txt).width + fs, fs * 1.8);
  x.fillStyle = '#fff'; x.fillText(txt, fs / 2, fs * 0.9); x.restore();
}

type Use = { at?: number | null; free?: (ms: number) => Promise<void> };
/** Foto finiš rozjížďky: závodníci k výběru u značek, start (časy od startu), klepnutí časoměřiče, videa v okně rozjížďky, návrh pořadí. */
export type HeatCtx = { racers: { id: string; bib: number | null; name: string }[]; start: number | null; taps: { id: string; t: number }[]; clips: number[];
  order: string[]; onPropose: (p: Proposal) => void };
export type Proposal = { order: string[]; times: Record<string, number> | null; close: [string, string][] };
type PfProps = { marks: Mark[]; setMarks: (m: Mark[]) => void; heat?: HeatCtx; onSelect?: (clip: number, t: number) => void };

/** Přehrávač jednoho videa. at = serverový čas (ms), na který se nastaví; free = tlačítko „Čas bez čísla z tohoto snímku“. */
export function Player({ race, id, canDel, canRot, at, use, onDeleted, pfx, extra, onList }: { race: Race; id: number; canDel: boolean; canRot?: boolean; at?: number | null; use?: Use; onDeleted?: (l: List) => void;
  pfx?: PfProps; extra?: ComponentChildren; onList?: (l: List) => void }) {
  const [syncNo, setSyncNo] = useState('');
  // 2.9.24: zakreslení cílové čáry do videa z externí kamery (pro foto finiš)
  const [edit, setEdit] = useState<CamLine | null>(null);
  const editR = useRef<CamLine | null>(null); editR.current = edit;
  const dragR = useRef<{ k: string; p: { x: number; y: number }; o: CamLine } | null>(null);
  const [syncClock, setSyncClock] = useState('');
  const [c, setC] = useState<Full | null>(null);
  const [ci, setCi] = useState(-1);
  const [ownMarks, setOwnMarks] = useState<Mark[]>([]);
  const [src, setSrc] = useState('');
  const [load, setLoad] = useState<string>(t('cv.load', { p: 0 }));
  const [ms, setMs] = useState<number | null>(null);
  const [playing, setPlaying] = useState(false);
  const [ov, setOv] = useState(ovDefault());
  const [rate, setRate] = useState(1);
  const [burnP, setBurnP] = useState<number | null>(null);
  const [ver, setVer] = useState(0);   // 2.9.74: po otočení videa načíst znovu
  const v = useRef<HTMLVideoElement>(null), cv = useRef<HTMLCanvasElement>(null), seek = useRef<HTMLInputElement>(null);
  const st = useRef({ mt: null as number | null, prepped: false, preparing: false, dragging: false });

  useEffect(() => {
    let off = false;
    setC(null); setSrc(''); setLoad(t('cv.load', { p: 0 })); st.current = { mt: null, prepped: false, preparing: false, dragging: false };
    call('camGet', { race_id: race.id, id }).then(async r => {
      if (off) return;
      setC(r);
      if (!r.url) { setLoad(''); return; }   // 2.9.31: foto finiš z aplikace – jen pás, bez videa
      try { const u = await fetchVideo(r.url! + (ver ? '&r=' + ver : ''), r.id, r.size, p => { if (!off) setLoad(t('cv.load', { p })); }); if (!off) { setSrc(u); setLoad(''); } }
      catch (e) { if (!off) setLoad(t('cv.load_err', { e: e instanceof Error ? e.message : String(e) })); }
    }).catch(e => { if (!off) { toastErr(e); setLoad(''); } });
    return () => { off = true; };
  }, [race.id, id, ver]);

  // délka podle snímků uložených s klipem (prohlížeč u videa z telefonu často zná jen délku přečtené části)
  const fps = c?.fps || 30;
  // 2.9.24: zpomalené video z externí kamery – fps = skutečné snímky/s, ve videu jich je za sekundu vfps
  const slow = c ? slowOf(c) : 1, vfps = fps / slow;
  const expLen = !c ? 0 : c.vt.length ? c.vt[c.vt.length - 1] + 1 / fps : c.frames.length ? c.frames.length / fps : Math.max(0, (c.ended_at - c.started_at) / 1000 * slow);
  const D = () => { const el = v.current; return Math.max(el && isFinite(el.duration) && el.duration > 0 ? el.duration : 0, expLen); };
  const cur = () => { const el = v.current!; return st.current.mt ?? el.currentTime; };
  const tAt = (sec: number) => clipTimeAt(c!, sec, expLen);
  /** Index zobrazeného snímku (= sloupec pásu foto finiše). */
  const idxAt = (sec: number) => {
    if (!c) return -1;
    if (!c.frames.length) return c.pf ? Math.max(0, Math.round(sec * vfps)) : -1;   // video z externí kamery: sloupec = snímek videa
    if (c.vt.length === c.frames.length) { let lo = 0, hi = c.vt.length - 1; while (lo < hi) { const mid = (lo + hi + 1) >> 1; if (c.vt[mid] <= sec + 0.002) lo = mid; else hi = mid - 1; } return lo; }
    return Math.max(0, Math.min(c.frames.length - 1, Math.round(sec * fps)));
  };
  const posOfIdx = (i: number) => {
    if (!c) return 0;
    if (c.vt.length === c.frames.length && c.vt.length) { const nx = c.vt[i + 1] ?? c.vt[i] + 1 / fps; return c.vt[i] + Math.min(0.01, (nx - c.vt[i]) * 0.3); }
    return (i + 0.1) / vfps;
  };

  const paint = () => {
    const el = v.current, o = cv.current;
    if (!el || !c) return;
    const m = tAt(cur()); setMs(m); setCi(idxAt(cur()));
    if (seek.current && !st.current.dragging && D() > 0) { seek.current.max = String(D()); seek.current.value = String(el.currentTime); }
    if (!o) return;
    const r = el.getBoundingClientRect(), vw = el.videoWidth, vh = el.videoHeight;
    if (!vw || !r.width) return;
    const sc = Math.min(r.width / vw, r.height / vh), dw = vw * sc, dh = vh * sc, dpr = window.devicePixelRatio || 1;
    o.style.left = (el.offsetLeft + (r.width - dw) / 2) + 'px'; o.style.top = (el.offsetTop + (r.height - dh) / 2) + 'px';
    o.style.width = dw + 'px'; o.style.height = dh + 'px';
    if (o.width !== Math.round(dw * dpr)) { o.width = Math.round(dw * dpr); o.height = Math.round(dh * dpr); }
    const x = o.getContext('2d')!; x.clearRect(0, 0, o.width, o.height);
    if (o.dataset.on === '1' && !editR.current) overlay(x, o.width, o.height, c, m);
    if (editR.current) drawCamLine(x, o.width, o.height, editR.current, { handles: true, aw: 160 });
  };

  /** Video po úsecích (MP4 / WebM z telefonu) prohlížeč někdy neumí posunout dál, než přečetl – jednou ho přehraje 16× rychleji bez zvuku. */
  const prep = () => new Promise<void>(done => {
    const el = v.current!, s = st.current;
    if (s.prepped) return done();
    s.prepped = true; s.preparing = true;
    const r0 = el.playbackRate;
    let over = false;
    const tick = () => { setLoad(t('cv.prep', { p: Math.min(99, Math.round(el.currentTime / Math.max(0.1, D()) * 100)) })); if (el.ended || el.currentTime >= D() - 0.25) fin(); };
    const fin = () => { if (over) return; over = true; el.removeEventListener('timeupdate', tick); el.removeEventListener('ended', fin); el.pause(); el.playbackRate = r0; s.preparing = false; setLoad(''); done(); };
    el.addEventListener('timeupdate', tick); el.addEventListener('ended', fin);
    setTimeout(fin, (expLen / 8 + 8) * 1000);
    el.muted = true;
    try { el.playbackRate = 16; } catch { try { el.playbackRate = 4; } catch { /* */ } }
    el.play().catch(fin);
  });
  const want = (sec: number) => {
    const el = v.current!;
    sec = Math.max(0, Math.min(D(), sec));
    el.currentTime = sec;
    if (st.current.prepped || sec < 0.5) return;
    el.addEventListener('seeked', () => { if (Math.abs(el.currentTime - sec) > 0.5 && !st.current.preparing) void prep().then(() => { el.currentTime = sec; paint(); }); }, { once: true });
  };
  /** Délka snímku podle pozic snímků (medián), jinak podle snímků/s. */
  const step = (n: number) => {
    const el = v.current!; el.pause();
    if (c && c.vt.length > 1) {
      // 2.9.25: nejbližší snímek (ne poslední před) – čas zobrazeného snímku bývá o zlomek ms před uloženou pozicí a krok vpřed pak stál
      const vt = c.vt, now = cur();
      let i = 0; for (let k = 1; k < vt.length; k++) if (Math.abs(vt[k] - now) < Math.abs(vt[i] - now)) i = k;
      const j = Math.max(0, Math.min(vt.length - 1, i + n));
      const nx = vt[j + 1] ?? vt[j] + 1 / fps;
      const to = vt[j] + Math.min(0.01, (nx - vt[j]) * 0.3);
      want(to); st.current.mt = to;
    } else {
      // na střed snímku – skok přesně na hranici snímků prohlížeč zobrazí jako předchozí snímek
      const k = Math.max(0, Math.round(cur() * vfps) + n), to = Math.min(D(), (k + 0.5) / vfps);
      want(to); st.current.mt = to;
    }
  };

  useEffect(() => {
    const el = v.current;
    if (!el || !src || !c) return;
    const vv = el as HTMLVideoElement & { requestVideoFrameCallback?: (cb: (n: number, m: { mediaTime: number }) => void) => number };
    let alive = true;
    if (vv.requestVideoFrameCallback) { const cb = (_n: number, m: { mediaTime: number }) => { st.current.mt = m.mediaTime; paint(); if (alive) vv.requestVideoFrameCallback!(cb); }; vv.requestVideoFrameCallback(cb); }
    const onT = () => paint();
    const onSeeked = () => { if (!vv.requestVideoFrameCallback) st.current.mt = el.currentTime; paint(); };
    const onPlay = () => setPlaying(true), onPause = () => { setPlaying(false); paint(); };
    el.addEventListener('timeupdate', onT); el.addEventListener('seeked', onSeeked); el.addEventListener('play', onPlay); el.addEventListener('pause', onPause);
    window.addEventListener('resize', paint);
    const ready = () => { const a = at ?? c.trig_at; want(a ? Math.max(0, clipPosOf(c, a)) : 0); paint(); };
    const known = () => isFinite(el.duration) && el.duration > 0;
    const onMeta = () => {
      if (known() && el.duration >= expLen * 0.9 - 0.3) return ready();
      // WebM z prohlížeče nemá v hlavičce délku – prohlížeč ji zjistí po skoku na konec; nejdéle 3 s, pak dál s délkou z klipu
      let fin = false;
      const go = () => { if (fin) return; fin = true; el.removeEventListener('timeupdate', h); el.removeEventListener('durationchange', h); el.currentTime = 0; ready(); };
      const h = () => { if (known() && el.duration >= expLen * 0.9 - 0.3) go(); };
      el.addEventListener('timeupdate', h); el.addEventListener('durationchange', h); setTimeout(go, 3000);
      el.currentTime = 1e101;
    };
    if (el.readyState >= 1) onMeta(); else el.addEventListener('loadedmetadata', onMeta, { once: true });
    return () => { alive = false; el.removeEventListener('timeupdate', onT); el.removeEventListener('seeked', onSeeked); el.removeEventListener('play', onPlay); el.removeEventListener('pause', onPause); window.removeEventListener('resize', paint); };
  }, [src, c]);
  useEffect(() => { if (cv.current) { cv.current.dataset.on = ov ? '1' : '0'; paint(); } }, [ov, c]);
  useEffect(() => { if (v.current) v.current.playbackRate = rate; }, [rate, src]);

  useEffect(() => {   // 2.9.31: pás bez videa – kurzor na zadaný čas (dojezd) nebo začátek
    if (!c || c.url || !c.pf) return;
    const i = Math.max(0, Math.min(c.pf.w - 1, idxOfT(c, at ?? c.started_at))); setCi(i); setMs(tOfIdx(c, i));
  }, [c?.id, at]);
  if (!c) return <div class="cv-player"><div class="cv-vwrap"><div class="cv-load">{load || t('cv.loading')}</div></div></div>;
  const del = async () => {
    if (!await ask(t('cv.del_q', { t: clockCs(c.trig_at ?? c.started_at).slice(0, 8) }), { danger: true })) return;
    try { const l = await call('camDelete', { race_id: race.id, id: c.id }); onDeleted?.(l); } catch (e) { toastErr(e); }
  };
  const doBurn = async () => {
    if (!src) return;
    setBurnP(0);
    try {
      const b = await burn({ url: src, fps: vfps, dur: expLen, draw: (x, w, h, mt) => overlay(x, w, h, c, tAt(mt)), progress: p => setBurnP(p) });
      const a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = `video-${clockCs(c.trig_at ?? c.started_at).slice(0, 8).replace(/:/g, '')}-cas.${b.type.includes('webm') ? 'webm' : 'mp4'}`;
      document.body.appendChild(a); a.click(); setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 5000);
    } catch (e) { toastErr(e); }
    setBurnP(null);
  };
  const dLen = D();
  useEffect(() => { paint(); }, [edit]);
  const reloadC = async () => { fullCache.delete(c.id); try { setC(await call('camGet', { race_id: race.id, id: c.id })); } catch (e) { toastErr(e); } };
  const extSet = async (args: { slow?: number; line?: CamLine }) => {
    try { const r = await call('camExt', { race_id: race.id, id: c.id, ...args }); toast(r.message); onList?.(r); await reloadC(); return true; }
    catch (e) { toastErr(e); return false; }
  };
  const evP = (e: PointerEvent) => { const r = cv.current!.getBoundingClientRect(); return { x: Math.max(0.01, Math.min(0.99, (e.clientX - r.left) / r.width)), y: Math.max(0.01, Math.min(0.99, (e.clientY - r.top) / r.height)) }; };
  const segD = (p: { x: number; y: number }, l: CamLine) => { const dx = l.bx - l.ax, dy = l.by - l.ay, q = Math.max(0, Math.min(1, ((p.x - l.ax) * dx + (p.y - l.ay) * dy) / (dx * dx + dy * dy || 1))); return Math.hypot(p.x - (l.ax + q * dx), p.y - (l.ay + q * dy)); };
  const lineDown = (e: PointerEvent) => {
    const l = editR.current; if (!l) return;
    const p = evP(e);
    const k = Math.hypot(p.x - l.ax, p.y - l.ay) < 0.07 ? 'A' : Math.hypot(p.x - l.bx, p.y - l.by) < 0.07 ? 'B' : segD(p, l) < 0.04 ? 'L' : '';
    if (!k) return;
    e.preventDefault(); (e.currentTarget as HTMLElement).setPointerCapture?.(e.pointerId);
    dragR.current = { k, p, o: { ...l } };
  };
  const lineMove = (e: PointerEvent) => {
    const d = dragR.current; if (!d || !editR.current) return;
    const p = evP(e), l = { ...editR.current };
    if (d.k === 'A') { l.ax = p.x; l.ay = p.y; } else if (d.k === 'B') { l.bx = p.x; l.by = p.y; }
    else { const dx = p.x - d.p.x, dy = p.y - d.p.y; l.ax = d.o.ax + dx; l.ay = d.o.ay + dy; l.bx = d.o.bx + dx; l.by = d.o.by + dy; }
    setEdit(l);
  };
  if (!c.url) {   // 2.9.31: foto finiš z aplikace pro Android – jen pás (video zůstalo v telefonu)
    const W = c.pf?.w ?? 0;
    const go = (i: number) => { const j = Math.max(0, Math.min(W - 1, i)); setCi(j); setMs(tOfIdx(c, j)); };
    return (
      <div class="cv-player" id="cv-player" data-clip={c.id}>
        <div class="cv-ctl" id="cv-app-h"><span>📱 <b>{t('cv.app')}</b></span><span class="small muted">{t('cv.app_meta', { fps: Math.round(fps), n: W })}</span>
          <span class="grow" />
          <Button size="small" onClick={() => go((ci < 0 ? 0 : ci) - 1)} id="cv-prev">{t('cv.frame_prev')}</Button>
          <Button size="small" onClick={() => go((ci < 0 ? 0 : ci) + 1)} id="cv-next">{t('cv.frame_next')}</Button>
          <span class="small muted">{t('cv.tframe')}</span> <b class="mono" id="cv-t">{ms !== null ? clockCs(ms) : '–'}</b></div>
        {extra}
        <Strip race={race} c={c} src="" ci={ci} seekIdx={go} onPf={pf => setC({ ...c, pf })}
          {...(pfx ?? { marks: ownMarks.filter(m => m.clip === c.id), setMarks: setOwnMarks })} />
        {use && (use.at || use.free) && <div class="cv-ctl cv-use">
          {use.at && ms !== null && <span class="small">{t('cv.fin_at', { t: clockCs(use.at), d: ((ms - use.at) >= 0 ? '+' : '−') + (Math.abs(ms - use.at) / 1000).toFixed(2) + ' s' })}</span>}
          <span class="grow" />
          {use.free && <Button size="small" id="cv-free" onClick={() => { if (ms !== null) void use.free!(ms); }}>{t('cv.free_here')}</Button>}
        </div>}
        <div class="cv-ctl small muted"><span class="grow">{t('cv.app_by', { by: c.created_by, d: c.device })}</span>
          {canDel && <Button size="small" variant="danger" onClick={del} id="cv-del">{t('cv.del')}</Button>}</div>
      </div>
    );
  }
  const sync = async (no: string, clock: string) => {
    v.current?.pause();
    try { const r = await call('camSync', { race_id: race.id, id: c.id, pos_ms: Math.round(cur() * 1000), no, clock }); toast(r.message); fullCache.delete(c.id); onList?.(r); }
    catch (e) { toastErr(e); }
  };
  return (
    <div class="cv-player" id="cv-player" data-clip={c.id}>
      <div class="cv-vwrap">
        {src && <video ref={v} id="cv-v" src={src} preload="auto" playsInline muted />}
        <canvas ref={cv} class={'cv-ov' + (edit ? ' edit' : '')} id="cv-ov" onPointerDown={lineDown} onPointerMove={lineMove} onPointerUp={() => { dragR.current = null; }} onPointerCancel={() => { dragR.current = null; }} />
        {load && <div class="cv-load" id="cv-load">{load}</div>}
      </div>
      <div class="cv-seekbox"><div class="cv-ticks">{dLen > 0 && c.events.map(e => { const x = clipPosOf(c, e) / dLen * 100; return x >= 0 && x <= 100 ? <i style={{ left: x.toFixed(2) + '%' }} title={clockCs(e)} /> : null; })}</div>
        <input type="range" ref={seek} id="cv-seek" min="0" max="1" step="0.001" value="0" aria-label={t('cv.seek')}
          onInput={e => { if (!D() || st.current.preparing) return; st.current.dragging = true; v.current?.pause(); want(+(e.target as HTMLInputElement).value); }}
          onChange={() => { st.current.dragging = false; paint(); }} /></div>
      <div class="cv-ctl">
        <Button size="small" onClick={() => { v.current!.pause(); want(cur() - 1); }}>−1 s</Button>
        <Button size="small" onClick={() => step(-1)} id="cv-prev">{t('cv.frame_prev')}</Button>
        <Button size="small" variant="primary" id="cv-play" onClick={() => { const el = v.current; if (!el || st.current.preparing) return; if (el.paused) void el.play(); else el.pause(); }}>{playing ? '⏸' : '▶'}</Button>
        <Button size="small" onClick={() => step(1)} id="cv-next">{t('cv.frame_next')}</Button>
        <Button size="small" onClick={() => { v.current!.pause(); want(cur() + 1); }}>+1 s</Button>
        <select aria-label={t('cv.speed')} value={String(rate)} onInput={e => setRate(+(e.target as HTMLSelectElement).value)} class="cv-rate">{[0.1, 0.25, 0.5, 1].map(r => <option value={String(r)}>{r}×</option>)}</select>
        <label class="check small"><input type="checkbox" id="cv-ovt" checked={ov} onInput={e => { const on = (e.target as HTMLInputElement).checked; setOv(on); try { localStorage.setItem(OVK, on ? '1' : '0'); } catch { /* */ } }} /> {t('cv.ov')}</label>
        <span class="grow" /><span class="small muted">{t('cv.tframe')}</span> <b class="mono" id="cv-t">{ms !== null ? clockCs(ms) : '–'}</b>
      </div>
      {c.events.length > 0 && <div class="cv-ctl small"><span class="muted">{t('cv.passes')}</span>{c.events.map(e => <Button size="small" onClick={() => { v.current?.pause(); want(clipPosOf(c, e)); }}>{clockCs(e)}</Button>)}</div>}
      {c.ext && <div class="cv-ctl cv-ext small" id="cv-ext">
        <label class="row" title={t('ex.slow_t')}>{t('ex.slow')} <select id="cv-slow" value={String(slow)} onInput={e => { void extSet({ slow: +(e.target as HTMLSelectElement).value }); }}>
          {[1, 2, 4, 8, 16].map(x => <option value={String(x)}>{x === 1 ? t('ex.slow_1') : x + '×'}</option>)}</select></label>
        <span class="muted">{t('ex.fps_is', { v: Math.round(vfps), r: Math.round(fps) })}</span>
        <span class="grow" />
        {!edit ? <Button size="small" id="cv-line" disabled={!src} onClick={() => { v.current?.pause(); setOv(true); setEdit(c.line ? { ...(c.line as CamLine) } : { ax: 0.5, ay: 0.12, bx: 0.5, by: 0.88, w: 16, dir: 'both' }); }}>{c.line ? t('ex.line_edit') : t('ex.line_draw')}</Button>
          : <><Button size="small" onClick={() => setEdit({ ...edit, ax: 0.5, ay: 0.12, bx: 0.5, by: 0.88 })}>│</Button><Button size="small" onClick={() => setEdit({ ...edit, ax: 0.12, ay: 0.5, bx: 0.88, by: 0.5 })}>─</Button>
            <Button size="small" variant="primary" id="cv-line-save" onClick={async () => { if (c.pf && !await ask(t('ex.line_pf_note'))) return; if (await extSet({ line: edit })) setEdit(null); }}>{t('ex.line_save')}</Button>
            <Button size="small" onClick={() => setEdit(null)}>{t('ex.line_cancel')}</Button></>}
      </div>}
      {edit && <div class="banner small" id="cv-line-hint">{t('ex.line_hint')}</div>}
      {c.ext && <div class="cv-ctl cv-sync small" id="cv-sync">
        <span>📷 <b>{t('ex.ext')}</b>{c.ext.src ? ' (' + c.ext.src + ')' : ''} · {c.ext.synced
          ? <span class="badge good">✓ {c.ext.synced.by === 'no' ? t('ex.synced_no', { n: c.ext.synced.no ?? '' }) : t('ex.synced_clock', { t: c.ext.synced.clock ?? '' })}</span>
          : <span class="badge warn">{c.ext.est === 'file' ? t('ex.est_file') : t('ex.est_guess')}</span>}</span>
        <span class="grow" /><span class="muted">{t('ex.on_frame')}</span>
        <input type="text" inputMode="numeric" maxLength={4} placeholder={t('ex.no')} value={syncNo} onInput={e => setSyncNo((e.target as HTMLInputElement).value)} style={{ width: '64px' }} id="cv-syno" aria-label={t('ex.no_l')} />
        <Button size="small" id="cv-sybn" title={t('ex.by_no_t')} disabled={!syncNo.trim()} onClick={() => sync(syncNo, '')}>{t('ex.by_no')}</Button>
        <span class="muted">{t('ex.or_clock')}</span>
        <input type="text" placeholder="hh:mm:ss.d" value={syncClock} onInput={e => setSyncClock((e.target as HTMLInputElement).value)} style={{ width: '100px' }} id="cv-syc" aria-label={t('ex.clock_l')} />
        <Button size="small" id="cv-sybc" disabled={!syncClock.trim()} onClick={() => sync('', syncClock)}>{t('ex.set')}</Button></div>}
      {extra}
      <Strip race={race} c={c} src={src} ci={ci} seekIdx={i => { v.current?.pause(); want(posOfIdx(i)); setCi(i); }} onPf={pf => setC({ ...c, pf })}
        {...(pfx ?? { marks: ownMarks.filter(m => m.clip === c.id), setMarks: setOwnMarks })} />
      {use && (use.at || use.free) && <div class="cv-ctl cv-use">
        {use.at && ms !== null && <span class="small">{t('cv.fin_at', { t: clockCs(use.at), d: ((ms - use.at) >= 0 ? '+' : '−') + (Math.abs(ms - use.at) / 1000).toFixed(2) + ' s' })}</span>}
        <span class="grow" />
        {use.free && <Button size="small" id="cv-free" onClick={() => { if (ms !== null) void use.free!(ms); }}>{t('cv.free_here')}</Button>}
      </div>}
      <div class="cv-ctl small muted">
        <span class="grow">{t('cv.meta', { r: t(c.reason === 'cross' ? 'cv.r_cross' : c.reason === 'ext' ? 'ex.ext' : 'cv.r_manual'), fps: Math.round(fps) + (slow > 1 ? ' (' + t('ex.slow_b', { s: slow }) + ')' : ''), w: c.width, h: c.height, by: c.created_by })}</span>
        {canRot && /mp4|quicktime/.test(c.mime) && <Button size="small" id="cv-rot" title={t('cv.rot_t')} onClick={async () => {
          try { await call('camRotate', { race_id: race.id, id: c.id }); const u = cache.get(c.id); if (u) { URL.revokeObjectURL(u); cache.delete(c.id); } fullCache.delete(c.id); setVer(Date.now()); }
          catch (e) { toastErr(e); } }}>↻ {t('cv.rot')}</Button>}
        <a class="btn small" href={c.url! + '&dl=1'} download id="cv-dl">{t('cv.dl')}</a>
        <Button size="small" onClick={doBurn} disabled={!src || burnP !== null} title={t('cv.burn_t')} id="cv-burn">{burnP !== null ? t('cv.burning', { p: burnP }) : t('cv.burn')}</Button>
        {canDel && <Button size="small" variant="danger" onClick={del} id="cv-del">{t('cv.del')}</Button>}
      </div>
    </div>
  );
}


/* ---------------- 📷 foto finiš (jako 0.21.55–0.21.56) ---------------- */
const ZOOMS = [0, 1, 2, 4, 8];
const PFH = 170;
const fullCache = new Map<number, Promise<Full>>();
const fullClip = (raceId: string, id: number) => { let p = fullCache.get(id); if (!p) { p = call('camGet', { race_id: raceId, id }); fullCache.set(id, p); p.catch(() => fullCache.delete(id)); } return p; };
const loadImg = (url: string) => new Promise<HTMLImageElement>((ok, ko) => { const im = new Image(); im.onload = () => ok(im); im.onerror = () => ko(new Error(t('pf.img_err'))); im.src = url; });
const b64 = (blob: Blob) => new Promise<string>((ok, ko) => { const r = new FileReader(); r.onload = () => ok(String(r.result).split(',')[1] || ''); r.onerror = () => ko(r.error); r.readAsDataURL(blob); });
const tOfIdx = (c: Full, i: number) => c.frames.length ? c.started_at + Math.round(c.frames[Math.max(0, Math.min(c.frames.length - 1, i))] * 1000) : c.started_at + Math.round(i / (c.fps || 30) * 1000);
const idxOfT = (c: Full, ms: number) => { if (!c.frames.length) return Math.round((ms - c.started_at) / 1000 * (c.fps || 30)); let b = 0; c.frames.forEach((x, i) => { if (Math.abs(c.started_at + x * 1000 - ms) < Math.abs(c.started_at + c.frames[b] * 1000 - ms)) b = i; }); return b; };
const gapTxt = (ms: number) => '+' + (ms / 1000).toFixed(2) + ' s';
const durTxt = (ms: number) => { const s = Math.max(0, ms) / 1000, m = Math.floor(s / 60); return m + ':' + (s - m * 60).toFixed(2).padStart(5, '0'); };

function Strip({ race, c, src, ci, seekIdx, onPf, marks, setMarks, heat, onSelect }: { race: Race; c: Full; src: string; ci: number; seekIdx: (i: number) => void; onPf: (pf: Full['pf']) => void } & PfProps) {
  const [zoom, setZoom] = useState(0);
  const [colW, setColW] = useState(4);
  const [busy, setBusy] = useState('');
  // 2.9.73: pás na celou výšku okna (⛶)
  const [full, setFull] = useState(false);
  const [H, setH] = useState(PFH);
  const sc = useRef<HTMLDivElement>(null);
  const W = c.pf?.w ?? 0;
  useEffect(() => {
    if (!full) { setH(PFH); return; }
    const el = sc.current; if (!el) return;
    const fit = () => setH(Math.max(PFH, el.clientHeight - 22));
    fit(); const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(fit) : null; ro?.observe(el);
    const key = (e: KeyboardEvent) => {
      if ((e.target as HTMLElement)?.closest?.('input, select, textarea')) return;
      if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); setFull(false); }
      else if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { e.stopPropagation(); e.preventDefault(); seekIdx(Math.max(0, Math.min(W - 1, (ci < 0 ? 0 : ci) + (e.key === 'ArrowLeft' ? -1 : 1) * (e.shiftKey ? 10 : 1)))); }
    };
    window.addEventListener('keydown', key, true);
    return () => { ro?.disconnect(); window.removeEventListener('keydown', key, true); };
  }, [full, ci, W]);
  useEffect(() => {
    const lay = () => { const avail = Math.max(200, (sc.current?.clientWidth ?? 600) - 2); setColW(zoom ? zoom : Math.min(8, avail / Math.max(1, W))); };
    lay(); window.addEventListener('resize', lay); return () => window.removeEventListener('resize', lay);
  }, [zoom, W, !!c.pf, full]);
  useEffect(() => {   // kurzor ve viditelné části pásu
    const el = sc.current; if (!el || ci < 0) return;
    const x = ci * colW;
    if (x < el.scrollLeft || x > el.scrollLeft + el.clientWidth) el.scrollLeft = Math.max(0, x - el.clientWidth / 3);
  }, [ci, colW]);
  const make = async () => {
    if (!c.line || !src) return;
    setBusy(t('pf.making', { p: 0 }));
    try {
      const W2 = c.frames.length || Math.round((c.ended_at - c.started_at) / 1000 * (c.fps || 30)) + 1;
      const vf = (c.fps || 30) / slowOf(c);
      const idx = (mt: number) => { if (c.vt.length === c.frames.length && c.vt.length) { let lo = 0, hi = c.vt.length - 1; while (lo < hi) { const mid = (lo + hi + 1) >> 1; if (c.vt[mid] <= mt + 0.002) lo = mid; else hi = mid - 1; } return lo; } return Math.round(mt * vf); };
      const blob = await stripFromVideo(src, c.line as CamLine, W2, idx, p => setBusy(t('pf.making', { p })), vf);
      let pf: Full['pf'];
      try { pf = (await call('camStrip', { race_id: race.id, id: c.id, mime: blob.type, b64: await b64(blob) })).pf; }
      catch { pf = { url: URL.createObjectURL(blob), w: W2, h: 0 }; }
      fullCache.delete(c.id);
      onPf(pf);
    } catch (e) { toastErr(e); }
    setBusy('');
  };
  const at = (e: PointerEvent, el: HTMLElement) => { const r = el.getBoundingClientRect(); return Math.max(0, Math.min(W - 1, Math.floor((e.clientX - r.left) / colW))); };
  const drag = useRef(false);
  const add = () => { const i = ci >= 0 ? ci : 0; setMarks([...marks, { t: tOfIdx(c, i), id: '', clip: c.id, src: 'ff' as const }].sort((a, b) => a.t - b.t)); };
  const auto = async () => {
    if (marks.length && !await ask(t('pf.auto_q'))) return;
    setBusy(t('pf.finding'));
    try {
      const ids = heat ? (heat.clips.length ? heat.clips : [c.id]) : [c.id];
      let cands: { t: number; clip: number }[] = [];
      for (const id of ids) {
        const k = id === c.id ? c : await fullClip(race.id, id);
        let list: number[] | null = null;
        if (k.reason === 'app' && k.events.length) list = k.events.slice();   // 2.9.34: průjezdy nalezené v telefonu
        else if (k.pf) { try { list = stripCrossings(await loadImg(k.pf.url), k.fps || 30).map(i => tOfIdx(k, i)); } catch { list = null; } }
        if (!list) list = k.events.slice();
        cands = cands.concat(list.map(x => ({ t: x, clip: k.id })));
      }
      cands.sort((a, b) => a.t - b.t);
      cands = cands.filter((x, i) => !i || x.t - cands[i - 1].t > 20);   // překryv videí
      const clipOf = (ms: number) => cands.find(x => Math.abs(x.t - ms) < 1)?.clip ?? c.id;
      let out: Mark[];
      const taps = heat ? heat.taps.slice().sort((a, b) => a.t - b.t) : [];
      if (taps.length) {
        const r = alignTaps(taps, cands.map(x => x.t));
        out = r.marks.map(m => ({ ...m, clip: clipOf(m.t) }));
        const nTap = out.filter(x => x.src === 'tap').length, nFree = out.filter(x => !x.id).length;
        toast(t('pf.auto_taps', { n: out.filter(x => x.id && x.src === 'cam').length, d: (r.delay / 1000).toFixed(2) }) + (nTap ? t('pf.auto_tap_only', { n: nTap }) : '') + (nFree ? t('pf.auto_free', { n: nFree }) : ''));
      } else {
        out = cands.map(x => ({ t: x.t, id: '', clip: x.clip, src: 'cam' as const }));
        const ord = heat?.order ?? [];
        const byOrd = ord.length > 0 && ord.length === out.length;
        if (byOrd) out.forEach((m, i) => { m.id = ord[i]; });
        toast(out.length ? t('pf.auto_n', { n: out.length }) + (byOrd ? t('pf.auto_ord') : '') : t('pf.auto_none'));
      }
      setMarks(out);
    } catch (e) { toastErr(e); }
    setBusy('');
  };
  // 2.9.34: foto finiš z aplikace s průjezdy z telefonu – značky se doplní samy (jen když ještě žádné nejsou)
  const pre = useRef(0);
  useEffect(() => {
    if (pre.current === c.id || marks.length || c.reason !== 'app' || !c.events.length || !c.pf) return;
    pre.current = c.id;
    void auto();
  }, [c.id, c.events.length, !!c.pf]);
  const mine = marks.filter(m => m.clip === c.id);
  const t0 = marks[0]?.t ?? 0;
  const used = new Set(marks.map(m => m.id).filter(Boolean));
  const upd = (k: number, m: Partial<Mark>) => setMarks(marks.map((x, i) => i === k ? { ...x, ...m } : x).sort((a, b) => a.t - b.t));
  if (!c.pf) return (
    <div class="pf pf-none row" id="pf"><b>📷 {t('pf.title')}</b><span class="small muted grow">{c.line ? t('pf.none_line') : c.ext ? t('pf.none_ext') : t('pf.none')}</span>
      {c.line && <Button size="small" onClick={make} disabled={!src || !!busy} id="pf-make">{busy || t('pf.make')}</Button>}</div>);
  // svislé značky sekund pod pásem
  const ticks: preact.JSX.Element[] = [];
  let prevS: number | null = null;
  for (let i = 0; i < W; i++) { const sec = Math.floor(tOfIdx(c, i) / 1000); if (prevS !== null && sec !== prevS) ticks.push(<b style={{ left: (i * colW).toFixed(1) + 'px' }}>{clockCs(sec * 1000).slice(3, 8)}</b>); prevS = sec; }
  const nNamed = marks.filter(m => m.id).length;
  return (
    <div class={'pf' + (full ? ' pf-full' : '')} id="pf">
      <div class="pf-bar row"><b>📷 {t('pf.title')}</b>{full && ci >= 0 && <b class="mono">{clockCs(tOfIdx(c, ci))}</b>}
        {full && heat?.start != null && ci >= 0 && <span class="mono muted" title={t('pf.from_start')}>⏱ {durTxt(tOfIdx(c, ci) - heat.start)}</span>}
        <span class="small muted grow">{full ? t('pf.full_hint') : t('pf.hint')}</span>
        <span class="seg pf-zoom">{ZOOMS.map(z => <button type="button" class={z === zoom ? 'on' : ''} onClick={() => setZoom(z)} data-pfz={z}>{z ? z + '×' : t('pf.whole')}</button>)}</span>
        {full && <><button type="button" class="btn small" onClick={() => seekIdx(Math.max(0, ci - 1))} aria-label="◀">◀</button><button type="button" class="btn small" onClick={() => seekIdx(Math.min(W - 1, ci + 1))} aria-label="▶">▶</button></>}
        <button type="button" class="btn small" id="pf-full" aria-pressed={full} title={full ? t('pf.unfull') : t('pf.full')} onClick={() => setFull(!full)}>{full ? '✕' : '⛶'}</button></div>
      <div class="pf-sc" ref={sc}>
        <div class="pf-in" id="pf-in" style={{ width: Math.max(1, W * colW) + 'px' }}
          onPointerDown={e => { if ((e.target as HTMLElement).closest('[data-pfm]')) return; drag.current = true; (e.currentTarget as HTMLElement).setPointerCapture?.(e.pointerId); seekIdx(at(e, e.currentTarget as HTMLElement)); }}
          onPointerMove={e => { if (drag.current) seekIdx(at(e, e.currentTarget as HTMLElement)); }} onPointerUp={() => { drag.current = false; }} onPointerCancel={() => { drag.current = false; }}>
          <img src={c.pf.url} alt={t('pf.title')} draggable={false} class={colW >= 2 ? 'px' : ''} style={{ width: W * colW + 'px', height: H + 'px' }} id="pf-img" />
          {mine.map(m => <div class="pf-m" data-pfm={marks.indexOf(m)} style={{ left: (idxOfT(c, m.t) * colW + colW / 2).toFixed(1) + 'px' }} title={clockCs(m.t)} onClick={() => seekIdx(idxOfT(c, m.t))}><span>{marks.indexOf(m) + 1}</span></div>)}
          {ci >= 0 && <div class="pf-cur" style={{ left: (ci * colW + colW / 2).toFixed(1) + 'px' }}><span>{clockCs(tOfIdx(c, ci)).slice(3)}</span></div>}
          <div class="pf-tk">{ticks}</div>
        </div>
      </div>
      <div class="row wrap pf-tools">
        <Button size="small" variant="primary" onClick={add} id="pf-add">＋ {t('pf.add')}</Button>
        <Button size="small" onClick={auto} disabled={!!busy} id="pf-auto" title={t('pf.auto_t')}>{busy || '⚡ ' + t('pf.auto')}</Button>
        <span class="small muted grow">{heat ? t('pf.hint_heat') : t('pf.hint_marks')}</span>
        {marks.length > 0 && <Button size="small" onClick={() => setMarks([])} id="pf-clr">{t('pf.clear')}</Button>}
      </div>
      {marks.length > 0 && !full && <table class="table pf-tab" id="pf-list"><tbody>{marks.map((m, k) => {
        const close = (k > 0 && m.t - marks[k - 1].t < 200) || m.close;
        return <tr class={close ? 'close' : ''} data-mark={k}>
          <td><b>{k + 1}.</b></td><td class="mono">{clockCs(m.t)}</td><td class="mono small">{k ? gapTxt(m.t - t0) : ''}</td>
          {heat?.start != null && <td class="mono small" title={t('pf.from_start')}>{durTxt(m.t - heat.start)}</td>}
          {heat && <td><select name="pf_racer" value={m.id} onInput={e => upd(k, { id: (e.target as HTMLSelectElement).value })}>
            <option value="">{t('pf.racer')}</option>{heat.racers.map(r => <option value={r.id} disabled={used.has(r.id) && r.id !== m.id}>{r.bib ?? '–'} {r.name}</option>)}</select></td>}
          <td>{close && <span class="badge warn" title={m.close ? t('pf.close_tap') : t('pf.close_t')}>{t('pf.close')}</span>}{m.src === 'tap' && <span class="badge" title={t('pf.est_t')}>{t('pf.est')}</span>}</td>
          <td class="nowrap"><button type="button" class="btn small" title={t('pf.go')} onClick={() => m.clip !== c.id ? onSelect?.(m.clip, m.t) : seekIdx(idxOfT(c, m.t))}>◎</button>
            <button type="button" class="btn small" title={t('pf.move')} onClick={() => upd(k, { t: tOfIdx(c, ci >= 0 ? ci : 0), clip: c.id, src: 'ff' })}>⇥</button>
            <button type="button" class="btn small danger" title={t('pf.del')} onClick={() => setMarks(marks.filter((_, i) => i !== k))}>✕</button></td></tr>;
      })}</tbody></table>}
      {heat && <div class="row"><span class="small muted grow" id="pf-hint">{t('pf.named', { n: nNamed, m: heat.racers.length })}</span>
        <Button variant="primary" id="pf-prop" onClick={() => {
          const done = marks.filter(m => m.id);
          if (!done.length) { toast(t('pf.need_marks'), { err: true }); return; }
          const times: Record<string, number> = {}; const close: [string, string][] = [];
          done.forEach((m, k) => { if (heat.start != null) times[m.id] = Math.max(100, Math.round(m.t - heat.start)); if (k && m.t - done[k - 1].t < 200) close.push([done[k - 1].id, m.id]); });
          heat.onPropose({ order: done.map(m => m.id), times: heat.start != null ? times : null, close });
        }}>{heat.start != null ? t('pf.propose_t') : t('pf.propose')}</Button></div>}
    </div>
  );
}

const reasonL = (c: ClipL) => t(c.reason === 'cross' ? 'cv.r_cross' : c.reason === 'ext' ? 'ex.ext' : c.reason === 'app' ? 'cv.r_app' : 'cv.r_manual');


/* ---------------- ⬆ video z externí kamery (jako 0.21.66) ---------------- */
const EXT_MAX = 300 * 1048576, EXT_LEN = 600;
const extMime = (f: File) => f.type && /^video\/(mp4|quicktime|webm)$/.test(f.type) ? f.type : /\.mov$/i.test(f.name) ? 'video/quicktime' : /\.webm$/i.test(f.name) ? 'video/webm' : /\.(mp4|m4v)$/i.test(f.name) ? 'video/mp4' : '';
/** Délka, rozměry a snímky/s souboru (prohlížeč video musí umět přehrát – HEVC většinou neumí). */
function probeFile(f: File): Promise<{ dur: number; w: number; h: number; fps: number }> {
  return new Promise((ok, no) => {
    const url = URL.createObjectURL(f), v = document.createElement('video');
    v.muted = true; v.playsInline = true; v.preload = 'auto';
    let done = false;
    const fin = (err: Error | null, val?: { dur: number; w: number; h: number; fps: number }) => { if (done) return; done = true; try { v.pause(); } catch { /* */ } v.removeAttribute('src'); v.load(); URL.revokeObjectURL(url); if (err) no(err); else ok(val!); };
    const tmo = setTimeout(() => fin(new Error(t('ex.no_play'))), 20000);
    v.onerror = () => { clearTimeout(tmo); fin(new Error(t('ex.no_play'))); };
    v.onloadeddata = () => {
      const base = { dur: v.duration, w: v.videoWidth, h: v.videoHeight, fps: 30 };
      if (!v.videoWidth || !isFinite(v.duration)) { clearTimeout(tmo); fin(new Error(t('ex.no_play'))); return; }
      const vv = v as HTMLVideoElement & { requestVideoFrameCallback?: (cb: (n: number, m: { mediaTime: number }) => void) => number };
      if (!vv.requestVideoFrameCallback) { clearTimeout(tmo); fin(null, base); return; }
      const ts: number[] = [];
      const end = () => { clearTimeout(tmo); const d = ts.slice(1).map((x, i) => x - ts[i]).filter(x => x > 0.001).sort((a, b) => a - b); const md = d.length ? d[d.length >> 1] : 0;
        fin(null, { ...base, fps: md ? Math.max(1, Math.min(240, Math.round(1 / md))) : 30 }); };
      const cb = (_n: number, m: { mediaTime: number }) => { ts.push(m.mediaTime); if (ts.length < 24 && !done) vv.requestVideoFrameCallback!(cb); else end(); };
      vv.requestVideoFrameCallback(cb);
      // 2.9.24: pomalé přehrání (0,2×) – i u 120 / 240 snímků/s se zobrazí každý snímek (jinak by displej 60 Hz snímky přeskakoval)
      v.playbackRate = 0.2;
      v.play().catch(() => end());
      setTimeout(end, 7000);
    };
    v.src = url;
  });
}
const b64part = (blob: Blob) => new Promise<string>((ok, ko) => { const r = new FileReader(); r.onload = () => ok(String(r.result).split(',')[1] || ''); r.onerror = () => ko(r.error); r.readAsDataURL(blob); });

/** 2.9.25: aplikace SUP Fotofiniš pro Android – krok 1 (test telefonu): QR na stránku ke stažení. */
function AppBtn() {
  const [open, setOpen] = useState(false);
  const url = location.href.replace(/[?#].*$/, '').replace(/\/(administrace(\.php)?)?\/?$/, '') + '/aplikace.php';
  if (!open) return <Button size="small" id="cv-app" onClick={() => setOpen(true)}>📱 {t('ap.btn')}</Button>;
  const q = qrcode(0, 'M'); q.addData(url); q.make();
  return <Sheet title={'📱 ' + t('ap.title')} onClose={() => setOpen(false)} actions={<Button onClick={() => setOpen(false)}>{t('cv.close')}</Button>}>
    <div class="stack" id="ap-sheet">
      <p>{t('ap.what')}</p>
      <div class="ap-qr" dangerouslySetInnerHTML={{ __html: q.createSvgTag({ cellSize: 4, margin: 2, scalable: true }) }} />
      <p class="small">{t('ap.scan')} <a href={url} target="_blank" rel="noopener" id="ap-url">{url}</a></p>
      <p class="small muted">{t('ap.next')}</p>
    </div>
  </Sheet>;
}

function ExtUpload({ race, heatId, onDone }: { race: Race; heatId?: string; onDone: (l: List, id: number) => void }) {
  const [prog, setProg] = useState('');
  const go = async (f: File) => {
    const mime = extMime(f);
    if (!mime) { toast(t('ex.bad_type'), { err: true }); return; }
    if (f.size > EXT_MAX) { toast(t('ex.too_big'), { err: true }); return; }
    setProg(t('ex.probe'));
    try {
      const p = await probeFile(f);
      if (p.dur > EXT_LEN) throw new Error(t('ex.too_long'));
      const len = Math.round(p.dur * 1000), now = Date.now();
      let est: 'file' | 'guess' = 'file', end = f.lastModified || now;
      if (end > now + 60_000 || end < now - 390 * 86_400_000) { end = now; est = 'guess'; }
      const st = end - len;
      const clip = { uid: 'x' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8), device: t('ex.ext'), started_at: st, ended_at: st + len, trig_at: null, events: [], frames: [], vt: [], line: null,
        fps: Math.round(p.fps), width: p.w, height: p.h, mime, size: f.size, ext: { src: f.name.slice(0, 80), est } };
      let c = await call('camBegin', { race_id: race.id, clip });
      const CH = 1536 * 1024;
      while (c.status !== 'ok') {
        setProg(t('ex.up', { p: Math.floor(c.received / f.size * 100) }));
        c = await call('camChunk', { race_id: race.id, id: c.id, offset: c.received, b64: await b64part(f.slice(c.received, c.received + CH)) });
      }
      let l: List = heatId ? await call('camPair', { race_id: race.id, id: c.id, start_id: heatId, on: true }) : await call('camList', { race_id: race.id });
      toast(t(est === 'file' ? 'ex.done' : 'ex.done_guess'));
      onDone(l, c.id);
    } catch (e) { toastErr(e); }
    setProg('');
  };
  return <label class={'btn small' + (prog ? ' disabled' : '')} id="cv-up" title={t('ex.up_t')}>{prog || '⬆ ' + t('ex.up_btn')}
    <input type="file" id="cv-upf" accept="video/mp4,video/quicktime,video/webm,.mp4,.mov,.webm,.m4v" hidden disabled={!!prog}
      onChange={e => { const el = e.target as HTMLInputElement; const f = el.files?.[0]; el.value = ''; if (f) void go(f); }} /></label>;
}

/** Seznam videí s přehrávačem (stránka i okno). */
const FILTERS: [string, string][] = [['S', 'Sprint'], ['T', 'Technical'], ['L', 'Long distance'], ['R', 'cv.f_relay'], ['-', 'cv.f_loose']];
const inFilter = (c: ClipL, f: string) => !f || (f === '-' ? !c.paired : c.tags.some(x => x.f === f));
type HeatOpt = Ret<'camHeats'>[number];

/** Spárování videa s rozjížďkou (jako 0.21.60): štítky 🔗 se zrušením, výběr rozjížďky. */
function PairRow({ race, clip, setList, heatId }: { race: Race; clip: ClipL; setList: (l: List) => void; heatId?: string }) {
  const [heats, setHeats] = useState<HeatOpt[] | null>(null);
  const [sel, setSel] = useState('');
  const go = async (sid: string, on: boolean) => {
    try { setList(await call('camPair', { race_id: race.id, id: clip.id, start_id: sid, on })); toast(t(on ? 'cv.paired_ok' : 'cv.unpaired_ok')); fullCache.delete(clip.id); } catch (e) { toastErr(e); }
  };
  const man = clip.tags.filter(x => x.man && x.start_id);
  if (heatId) return man.some(x => x.start_id === heatId)
    ? <div class="cv-ctl small"><span class="badge">🔗 {t('cv.paired_this')}</span><Button size="small" onClick={() => go(heatId, false)} id="cv-unpair">{t('cv.unpair')}</Button></div>
    : <div class="cv-ctl small"><Button size="small" onClick={() => go(heatId, true)} id="cv-pair-this">🔗 {t('cv.pair_this')}</Button><span class="muted">{t('cv.pair_this_h')}</span></div>;
  return (
    <div class="cv-ctl small" id="cv-pair">
      {man.map(x => <span class="badge">🔗 {x.label} <button type="button" class="btn link small" title={t('cv.unpair')} onClick={() => go(x.start_id!, false)}>✕</button></span>)}
      {heats === null ? <Button size="small" onClick={() => call('camHeats', { race_id: race.id }).then(setHeats).catch(toastErr)} id="cv-pair-open">🔗 {t('cv.pair')}</Button>
        : heats.length ? <><select value={sel} onInput={e => setSel((e.target as HTMLSelectElement).value)} id="cv-pair-sel" aria-label={t('cv.pair')}>
          <option value="">{t('cv.pick_heat')}</option>{heats.filter(h => !man.some(x => x.start_id === h.id)).map(h => <option value={h.id}>{h.done ? '✓ ' : ''}{h.label}</option>)}</select>
          <Button size="small" variant="primary" disabled={!sel} onClick={() => { void go(sel, true); setSel(''); }} id="cv-pair-go">{t('cv.pair_go')}</Button></>
        : <span class="muted">{t('cv.no_heats')}</span>}
    </div>
  );
}

/** Seznam videí s přehrávačem (stránka i okno). heat = foto finiš rozjížďky (značky se závodníky, návrh pořadí). */
function Browser({ race, list, setList, at, pick, use, page, heat, heatId, filter0 }: { race: Race; list: List; setList: (l: List) => void; at?: number | null; pick?: number | null; use?: Use; page?: boolean;
  heat?: HeatCtx; heatId?: string; filter0?: string }) {
  const [filt, setFilt] = useState(filter0 && list.clips.some(c => inFilter(c, filter0)) ? filter0 : '');
  const [onlyHeat, setOnlyHeat] = useState(!!heat && heat.clips.length > 0);
  const [marks, setMarks] = useState<Mark[]>([]);
  const [seekTo, setSeekTo] = useState<number | null>(at ?? null);
  const first = () => {
    if (pick && list.clips.some(c => c.id === pick)) return pick;
    if (heat?.clips.length) return heat.clips[0];
    if (at != null) { const c = clipFor(list, at); if (c) return c.id; }
    return list.clips[0]?.id ?? null;
  };
  const [sel, setSel] = useState<number | null>(first);
  useEffect(() => { if (sel === null || !list.clips.some(c => c.id === sel)) setSel(list.clips[0]?.id ?? null); }, [list]);
  const shown = list.clips.filter(c => (onlyHeat && heat ? heat.clips.includes(c.id) : inFilter(c, filt)));
  const loose = list.clips.filter(c => !c.paired).length;
  // 2.9.78: hromadné mazání vybraných videí
  const [picked, setPicked] = useState<Set<number>>(new Set());
  useEffect(() => { setPicked(p => new Set([...p].filter(id => list.clips.some(c => c.id === id)))); }, [list]);
  const canPick = list.can_delete && !heat;
  const toggle = (id: number) => setPicked(p => { const n = new Set(p); if (!n.delete(id)) n.add(id); return n; });
  const many = async (what: 'all' | 'loose' | 'ids', n: number) => {
    if (!await ask(t(what === 'all' ? 'cv.del_all_q' : what === 'ids' ? 'cv.del_sel_q' : 'cv.del_loose_q', { n }), { danger: true })) return;
    try { const r = await call('camDeleteMany', { race_id: race.id, what, ids: what === 'ids' ? [...picked] : [] }); toast(t('cv.deleted', { n: r.deleted })); setPicked(new Set()); setList(r); } catch (e) { toastErr(e); }
  };
  const sm = list.summary;
  const cur = list.clips.find(c => c.id === sel);
  const cnt = (f: string) => list.clips.filter(c => inFilter(c, f)).length;
  return (
    <div class="stack" id="cv-browser">
      <div class="row">{!list.archived && <ExtUpload race={race} heatId={heatId} onDone={(l, id) => { setList(l); setOnlyHeat(false); setFilt(''); setSeekTo(null); setSel(id); }} />}
        {page && <AppBtn />}
        <span class="small muted grow" id="cv-sum">{t('cv.count', { n: sm.n, w: t(sm.n === 1 ? 'cv.w1' : sm.n >= 2 && sm.n <= 4 ? 'cv.w2' : 'cv.w5'), mb: String(sm.mb).replace('.', ',') })}{sm.part ? t('cv.part', { n: sm.part }) : ''}</span></div>
      {page && list.archived && list.clips.length > 0 && list.can_delete && <div class="banner warn small" id="cv-archhint">{t('cv.archived')}</div>}
      {heat && !heat.clips.length && list.clips.length > 0 && <div class="banner small" id="cv-heat-none">{t('cv.heat_none')}</div>}
      {!list.clips.length ? <p class="muted">{t('cv.none')}</p> : <>
        <div class="chips" id="cv-filt">
          {heat && heat.clips.length > 0 && <button type="button" class={'chip' + (onlyHeat ? ' on' : '')} data-cvf="heat" onClick={() => setOnlyHeat(true)}>{t('cv.f_heat')} <small>{heat.clips.length}</small></button>}
          <button type="button" class={'chip' + (!onlyHeat && !filt ? ' on' : '')} data-cvf="" onClick={() => { setOnlyHeat(false); setFilt(''); }}>{t('cv.f_all')} <small>{list.clips.length}</small></button>
          {FILTERS.map(([k, l]) => { const n = cnt(k); return n ? <button type="button" class={'chip' + (!onlyHeat && filt === k ? ' on' : '')} data-cvf={k} onClick={() => { setOnlyHeat(false); setFilt(k); }}>{l.startsWith('cv.') ? t(l) : l} <small>{n}</small></button> : null; })}
        </div>
        {sel !== null && <Player key={sel + ':' + (cur?.started_at ?? 0)} race={race} id={sel} onList={setList} canDel={list.can_delete && !heat} canRot={list.can_delete} at={seekTo} use={use} onDeleted={l => { toast(t('cv.deleted', { n: 1 })); setList(l); }}
          pfx={heat ? { marks, setMarks, heat, onSelect: (clip, ms) => { setSeekTo(ms); setSel(clip); } } : undefined}
          extra={cur && <PairRow race={race} clip={cur} setList={setList} heatId={heatId} />} />}
        {canPick && shown.length > 0 && <div class="row small" id="cv-pickbar"><label class="check"><input type="checkbox" id="cv-pickall" checked={shown.every(c => picked.has(c.id))}
          onInput={e => { const on = (e.target as HTMLInputElement).checked; setPicked(p => { const n = new Set(p); shown.forEach(c => on ? n.add(c.id) : n.delete(c.id)); return n; }); }} /> {t('cv.pick_all')}</label>
          <span class="grow muted">{picked.size ? t('cv.picked', { n: picked.size }) : ''}</span>
          {picked.size > 0 && <Button variant="danger" size="small" id="cv-dsel" onClick={() => many('ids', picked.size)}>{t('cv.del_sel', { n: picked.size })}</Button>}</div>}
        <div class="cv-list" id="cv-list">{shown.length ? shown.map(c => <div class="cv-prow">{canPick && <input type="checkbox" class="cv-pick" data-pick={c.id} aria-label={t('cv.pick')} checked={picked.has(c.id)} onInput={() => toggle(c.id)} />}<button type="button" class={'cv-row' + (c.id === sel ? ' on' : '')} data-cv={c.id} onClick={() => { setSeekTo(null); setSel(c.id); }}>
          <b class="mono">{clockCs(c.trig_at ?? c.started_at).slice(0, 11)}</b>
          <span class="grow small">{reasonL(c)} · {((c.ended_at - c.started_at) / 1000).toFixed(1)} s{c.url ? ' · ' + (c.size / 1048576).toFixed(1) + ' MB' : ''}{c.pf ? ' · 📷' : ''}</span>
          <span class="small muted">{c.device}</span>
          <span class="cv-tags">{c.tags.length ? <>{c.tags.slice(0, 3).map(x => <span class="badge cv-tag">{x.man ? '🔗 ' : ''}{x.label}</span>)}{c.tags.length > 3 && <small class="muted">+{c.tags.length - 3}</small>}</>
            : c.paired ? <span class="badge good">{t('cv.paired')}</span> : <span class="badge">{t('cv.loose_b')}</span>}</span></button></div>) : <p class="muted small">{t('cv.f_empty')}</p>}</div>
        {list.can_delete && !heat && <div class="row"><Button variant="danger" size="small" disabled={!loose} onClick={() => many('loose', loose)} id="cv-dloose">{t('cv.del_loose', { n: loose })}</Button>
          <Button variant="danger" size="small" onClick={() => many('all', list.clips.length)} id="cv-dall">{t('cv.del_all', { n: list.clips.length })}</Button></div>}
      </>}
    </div>
  );
}

/** 📷 Foto finiš rozjížďky (jako 0.21.55): videa v okně rozjížďky, značky se závodníky → návrh pořadí (a časů) ke schválení v zápisu výsledků. */
export function PhotoFinishSheet({ race, startId, title, racers, order, onPropose, onClose }: { race: Race; startId: string; title: string;
  racers: HeatCtx['racers']; order: string[]; onPropose: (p: Proposal) => void; onClose: () => void }) {
  const [list, setList] = useState<List | null>(null);
  const [info, setInfo] = useState<Ret<'camStart'> | null>(null);
  const reload = () => Promise.all([call('camList', { race_id: race.id }), call('camStart', { race_id: race.id, start_id: startId })]).then(([l, i]) => { setList(l); setInfo(i); }).catch(toastErr);
  useEffect(() => { void reload(); }, [race.id, startId]);
  const heat: HeatCtx | undefined = info ? { racers, start: info.at, taps: info.taps, clips: info.clips, order, onPropose: p => { onPropose(p); onClose(); } } : undefined;
  return (
    <Sheet title={'📷 ' + t('pf.title') + ' · ' + title} onClose={onClose} wide actions={<Button onClick={onClose}>{t('pf.back')}</Button>}>
      {!list || !heat ? <p class="muted">{t('cv.loading')}</p>
        : <Browser race={race} list={list} setList={l => { setList(l); void call('camStart', { race_id: race.id, start_id: startId }).then(setInfo).catch(() => {}); }}
          heat={heat} heatId={startId} at={info?.at ?? null} />}
    </Sheet>
  );
}

/** Návrh pořadí z foto finiše v zápisu výsledků: porovnání se zapsaným, ✓ Použít / Zahodit. */
export function ProposalBox({ p, names, current, onApply, onDrop }: { p: Proposal; names: Record<string, string>; current: string[]; onApply: () => void; onDrop: () => void }) {
  const closeIds = new Set(p.close.flat());
  return (
    <div class="banner stack small" id="pf-proposal">
      <b>📷 {t('pf.prop_title')}</b>
      <ol class="pf-prop">{p.order.map((id, i) => { const was = current.indexOf(id); return <li>{names[id] ?? id}
        {p.times?.[id] != null && <span class="mono"> · {durTxt(p.times[id])}</span>}
        {was >= 0 && was !== i && <span class="muted"> · {t('pf.was', { n: was + 1 })}</span>}{was < 0 && current.length > 0 && <span class="muted"> · {t('pf.was_none')}</span>}
        {closeIds.has(id) && <span class="badge warn"> {t('pf.close')}</span>}</li>; })}</ol>
      {current.some(id => !p.order.includes(id)) && <span class="muted">{t('pf.rest')}</span>}
      <div class="row"><Button size="small" variant="primary" onClick={onApply} id="pf-apply">✓ {t('pf.apply')}</Button><Button size="small" onClick={onDrop} id="pf-drop">{t('pf.drop')}</Button></div>
    </div>
  );
}

/** Stránka 📹 Videa z cíle v menu závodu. */
export function VideosPage({ race, onChange, filter }: { race: Race; onChange?: () => void; filter?: string }) {
  const [list, setList] = useState<List | null>(null);
  useEffect(() => { call('camList', { race_id: race.id }).then(setList).catch(toastErr); }, [race.id]);
  if (!list) return <div class="card"><p class="muted">{t('cv.loading')}</p></div>;
  return <div class="card"><Browser race={race} list={list} setList={l => { setList(l); onChange?.(); }} page filter0={filter} /></div>;
}

/** Okno s videi (z Long distance): at = čas dojezdu (ms) – přehrávač se nastaví na nejbližší video. */
export function VideosSheet({ race, at, use, onClose, filter }: { race: Race; at?: number | null; use?: Use; onClose: () => void; filter?: string }) {
  const [list, setList] = useState<List | null>(null);
  useEffect(() => { call('camList', { race_id: race.id }).then(setList).catch(toastErr); }, [race.id]);
  return (
    <Sheet title={t('cv.title')} onClose={onClose} wide actions={<Button onClick={onClose}>{t('cv.close')}</Button>}>
      {!list ? <p class="muted">{t('cv.loading')}</p> : <Browser race={race} list={list} setList={setList} at={at} use={use} filter0={filter} />}
    </Sheet>
  );
}

/** Karta Průjezdy kamerou bez dojezdu (Long distance): 🎬 Video ukáže, kdo to byl; + Čas bez čísla zapíše dojezd v čase průjezdu. */
export function LooseCard({ list, onVideo, onFree }: { list: List | null; onVideo: (ms: number) => void; onFree?: (ms: number) => void }) {
  if (!list?.loose.length) return null;
  return (
    <div class="card cv-loose" id="cv-loose">
      <b>{t('cv.loose_t')}</b>
      <p class="small muted" style={{ margin: '2px 0 6px' }}>{t('cv.loose_h')}</p>
      {list.loose.slice(0, 30).map(x => <div class="row cv-lrow" data-loose={x.t}><b class="mono">{clockCs(x.t)}</b><span class="grow" />
        <Button size="small" onClick={() => onVideo(x.t)}>{t('cv.video')}</Button>
        {onFree && <Button size="small" onClick={async () => { if (await ask(t('cv.add_free_q', { t: clockCs(x.t) }))) onFree(x.t); }}>{t('cv.add_free')}</Button>}</div>)}
    </div>
  );
}
