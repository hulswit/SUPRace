import { signal } from '@preact/signals';
import { useEffect, useRef, useState } from 'preact/hooks';
import { ApiError, call } from '../shared/api';
import { clockCs, drawCamLine, stripBlob, type CamLine } from '../shared/camline';
import { addTexts, t } from '../shared/i18n';
import { playSound, preloadSound } from '../shared/sound';
import { Button, Sheet, toast, ask } from '../shared/ui';
import * as VE from '../shared/videnc';
import { raceId, serverNow, state } from './sync';

/**
 * Kamera v cíli (2.9.16, jako 0.21.30–0.21.45): pohled 📹 Kamera v mobilní časomíře. Telefon na stativu snímá cílovou čáru.
 * Snímky se drží ve frontě (předzáznam); průjezd cílovou čárou (nebo ● Nahrát) spustí záznam, který po dozáznamu skončí.
 * Každý snímek nese serverový čas (časomíra zná posun hodin telefonu proti serveru). Video je čisté – čas a čáru kreslí přehrávač.
 * Hotový klip se uloží v telefonu (IndexedDB) a odešle po částech (camBegin / camChunk); bez signálu počká a naváže.
 * Kamera běží dál i při přepnutí na jiný pohled časomíry (stav je v modulu, ne v komponentě).
 */

addTexts({
  'cm.view': 'Kamera', 'cm.off': 'Kamera je vypnutá.', 'cm.off_hint': 'Telefon dejte na stativ s výhledem na cílovou čáru.', 'cm.on': '▶ Zapnout', 'cm.stop': '■ Vypnout', 'cm.rec': '● Nahrát', 'cm.rec_stop': '■ Stop',
  'cm.st_idle': 'Kamera vypnutá', 'cm.st_watch': 'Hlídá cílovou čáru', 'cm.st_watch_man': 'Připraveno (jen ruční záznam)', 'cm.st_rec': 'Nahrávám…', 'cm.st_man': 'Ruční záznam', 'cm.st_drain': 'Ukládám…',
  'cm.time': 'čas', 'cm.thr': 'práh', 'cm.passes': 'průjezdy', 'cm.queue': 'fronta', 'cm.drag': 'Body A a B cílové čáry posuňte tažením přímo v obraze, celou čáru tažením za střed.',
  'cm.clips': 'Videa z tohoto telefonu', 'cm.none': 'Zatím žádné video. Záznam se spustí sám při průjezdu cílovou čárou, nebo tlačítkem ● Nahrát.', 'cm.on_server': '✓ na serveru', 'cm.err': '✕ chyba',
  'cm.wait': 'čeká {n}', 'cm.all_sent': 'vše odesláno', 'cm.r_cross': 'Průjezd', 'cm.r_manual': 'Ruční záznam', 'cm.del_local': 'Odebrat ze seznamu v telefonu', 'cm.del_bad': 'Video se na server nedostalo. Opravdu ho smazat i z telefonu?',
  'cm.unsupported': 'Tento prohlížeč neumí nahrávat video z kamery. Použijte aktuální Chrome (Android) nebo Safari (iPhone, iOS 15 a novější).',
  'cm.readonly': 'Tímto přihlášením nelze nahrávat (jen čtení).', 'cm.cam_err': 'Kameru se nepodařilo spustit ({e}). Povolte prohlížeči přístup ke kameře.',
  'cm.rec_err': 'Video nejde nahrávat: {e}', 'cm.save_err': 'Video se nepodařilo uložit: {e}', 'cm.store_err': 'Video se nevešlo do telefonu: {e}', 'cm.man_end': 'Ruční záznam ukončen – nejdelší klip je {t}.',
  'cm.s_fin': 'Nahrávat podle dojezdů z časomíry (předzáznam před prvním klepnutým dojezdem, konec po posledním)', 'cm.s_fin_max': 'Nejdéle od 1. dojezdu', 'cm.s_fin_tail': 'Po posledním dojezdu',
  'cm.s_fin_hint': 'Časoměřič klepe dojezdy v pohledu Rozjížďky na jiném telefonu. Signál dorazí asi za 1–2 s – předzáznam nastavte aspoň 4 s.', 'cm.st_fin': 'Nahrává podle dojezdů',
  'cm.settings': '⚙ Kamera', 'cm.s_detect': 'Nahrávat automaticky při průjezdu cílovou čárou', 'cm.s_sound': '🔊 Zvuk při průjezdu cílovou čárou', 'cm.s_test': 'Vyzkoušet',
  'cm.s_line': 'Zobrazit cílovou čáru i při jen ručním záznamu', 'cm.s_pre': 'Předzáznam', 'cm.s_post': 'Dozáznam', 'cm.s_fps': 'Snímků za sekundu', 'cm.s_res': 'Rozlišení',
  'cm.s_fmt': 'Formát videa', 'cm.s_fmt_auto': 'automaticky (MP4, když ho prohlížeč umí)', 'cm.s_br': 'Kvalita videa', 'cm.s_br_auto': 'automaticky', 'cm.s_br_std': 'standardní', 'cm.s_br_high': 'vysoká', 'cm.s_br_max': 'nejvyšší',
  'cm.s_zoom': 'Přiblížení', 'cm.s_zoom_off': 'po zapnutí kamery přímo v obraze', 'cm.s_zoom_in_view': 'Nastavuje se přímo v obraze kamery: tlačítka dole (⇕ = posuvník), nebo dvěma prsty.', 'cm.s_zoom_none': 'tento telefon (prohlížeč) přiblížení kamery nenabízí',
  'cm.s_zoom_hint': 'Pod 1× přepne telefon na širokoúhlý objektiv, nad 2–3× na teleobjektiv (podle telefonu). Pro cíl je nejlepší 1× (hlavní kamera, nejvíc světla); širokoúhlý ohýbá okraje obrazu – čáru mějte uprostřed.',
  'cm.s_cam': 'Kamera', 'cm.s_back': 'zadní', 'cm.s_front': 'přední', 'cm.s_dir': 'Směr průjezdu', 'cm.s_both': 'oba směry', 'cm.s_one': 'jen ve směru zelené šipky',
  'cm.s_diff': 'Citlivost (změna jasu)', 'cm.s_area': 'Práh – zakrytí čáry (%)', 'cm.s_w': 'Šířka pásma čáry', 'cm.s_max': 'Nejdelší klip (i ruční záznam)',
  'cm.s_v': '│ Čára svisle', 'cm.s_h': '─ Čára vodorovně', 'cm.s_flip': '⇄ Otočit šipku', 'cm.s_arrow': 'Zelená šipka v obraze ukazuje směr, ve kterém se průjezd počítá. Průjezd opačným směrem video nespustí.',
  'cm.s_water': 'Na vodě reagují na pohyb i vlny a odlesky – když se video spouští zbytečně, snižte citlivost nebo zvyšte práh. Delší předzáznam a 1080p potřebují víc paměti telefonu.',
  'cm.s_fmt_got': 'Nahrává se {f}.', 'cm.s_fmt_no': 'Tento prohlížeč {w} nahrávat neumí – nahraje se {f}.', 'cm.s_br_hint': '{b} Mb/s – asi {m} MB na 10 s videa', 'cm.s_br_lim': ' · klip nejvýš {t} (limit 300 MB)', 'cm.done': 'Hotovo',
}, {
  'cm.view': 'Camera', 'cm.off': 'The camera is off.', 'cm.off_hint': 'Put the phone on a tripod facing the finish line.', 'cm.on': '▶ Turn on', 'cm.stop': '■ Turn off', 'cm.rec': '● Record', 'cm.rec_stop': '■ Stop',
  'cm.st_idle': 'Camera off', 'cm.st_watch': 'Watching the finish line', 'cm.st_watch_man': 'Ready (manual recording only)', 'cm.st_rec': 'Recording…', 'cm.st_man': 'Manual recording', 'cm.st_drain': 'Saving…',
  'cm.time': 'time', 'cm.thr': 'threshold', 'cm.passes': 'crossings', 'cm.queue': 'buffer', 'cm.drag': 'Drag points A and B of the finish line in the picture, drag the middle to move the whole line.',
  'cm.clips': 'Videos from this phone', 'cm.none': 'No video yet. Recording starts by itself when someone crosses the finish line, or with ● Record.', 'cm.on_server': '✓ uploaded', 'cm.err': '✕ error',
  'cm.wait': '{n} waiting', 'cm.all_sent': 'all uploaded', 'cm.r_cross': 'Crossing', 'cm.r_manual': 'Manual recording', 'cm.del_local': 'Remove from the list in this phone', 'cm.del_bad': 'The video did not reach the server. Delete it from the phone anyway?',
  'cm.unsupported': 'This browser cannot record video from the camera. Use a current Chrome (Android) or Safari (iPhone, iOS 15 or newer).',
  'cm.readonly': 'This sign-in cannot record (read only).', 'cm.cam_err': 'The camera could not be started ({e}). Allow the browser to use the camera.',
  'cm.rec_err': 'Video cannot be recorded: {e}', 'cm.save_err': 'The video could not be saved: {e}', 'cm.store_err': 'The video did not fit in the phone: {e}', 'cm.man_end': 'Manual recording stopped – the longest clip is {t}.',
  'cm.s_fin': 'Record by finishes from timing (pre-record before the first tapped finish, stop after the last)', 'cm.s_fin_max': 'Longest from 1st finish', 'cm.s_fin_tail': 'After the last finish',
  'cm.s_fin_hint': 'The timer taps finishes in the Heats view on another phone. The signal arrives in about 1–2 s – set the pre-record to at least 4 s.', 'cm.st_fin': 'Recording by finishes',
  'cm.settings': '⚙ Camera', 'cm.s_detect': 'Record automatically when someone crosses the finish line', 'cm.s_sound': '🔊 Sound when someone crosses the finish line', 'cm.s_test': 'Test',
  'cm.s_line': 'Show the finish line even with manual recording only', 'cm.s_pre': 'Pre-record', 'cm.s_post': 'Post-record', 'cm.s_fps': 'Frames per second', 'cm.s_res': 'Resolution',
  'cm.s_fmt': 'Video format', 'cm.s_fmt_auto': 'automatic (MP4 if the browser can)', 'cm.s_br': 'Video quality', 'cm.s_br_auto': 'automatic', 'cm.s_br_std': 'standard', 'cm.s_br_high': 'high', 'cm.s_br_max': 'highest',
  'cm.s_zoom': 'Zoom', 'cm.s_zoom_off': 'in the camera picture once it is on', 'cm.s_zoom_in_view': 'Set it right in the camera picture: buttons at the bottom (⇕ = slider), or with two fingers.', 'cm.s_zoom_none': 'this phone (browser) does not offer camera zoom',
  'cm.s_zoom_hint': 'Below 1× the phone switches to the ultra-wide lens, above 2–3× to the telephoto lens (depends on the phone). 1× is best for the finish (main camera, most light); ultra-wide bends the image edges – keep the line in the middle.',
  'cm.s_cam': 'Camera', 'cm.s_back': 'back', 'cm.s_front': 'front', 'cm.s_dir': 'Crossing direction', 'cm.s_both': 'both directions', 'cm.s_one': 'only in the direction of the green arrow',
  'cm.s_diff': 'Sensitivity (brightness change)', 'cm.s_area': 'Threshold – line covered (%)', 'cm.s_w': 'Line band width', 'cm.s_max': 'Longest clip (manual too)',
  'cm.s_v': '│ Vertical line', 'cm.s_h': '─ Horizontal line', 'cm.s_flip': '⇄ Flip arrow', 'cm.s_arrow': 'The green arrow shows the direction in which a crossing counts. Crossing the other way does not start a video.',
  'cm.s_water': 'On water, waves and glare also trigger motion – if videos start for nothing, lower the sensitivity or raise the threshold. A longer pre-record and 1080p need more phone memory.',
  'cm.s_fmt_got': 'Recording {f}.', 'cm.s_fmt_no': 'This browser cannot record {w} – it will record {f}.', 'cm.s_br_hint': '{b} Mb/s – about {m} MB per 10 s of video', 'cm.s_br_lim': ' · clip at most {t} (300 MB limit)', 'cm.done': 'Done',
});

const HORN = 'assets/sounds/finish.wav';
const LSK = 'sup2-cam-cfg';
const LINE0: CamLine = { ax: 0.5, ay: 0.12, bx: 0.5, by: 0.88, w: 16, dir: 'both' };
type Cfg = { pre: number; post: number; fps: number; res: string; facing: string; zoom: number; diff: number; area: number; detect: boolean; maxLen: number; sound: boolean; showLine: boolean;
  fin: boolean; finMax: number; finTail: number;
  fmt: VE.Want; br: 'auto' | 'std' | 'high' | 'max'; lines: { p: CamLine; l: CamLine } };
const DEF: Cfg = { pre: 2, post: 3, fps: 30, res: '1280x720', facing: 'environment', zoom: 0, diff: 28, area: 1.5, detect: true, maxLen: 60, sound: false, showLine: true, fin: false, finMax: 30, finTail: 3, fmt: 'auto', br: 'auto',
  lines: { p: { ...LINE0 }, l: { ...LINE0 } } };
type Mode = 'idle' | 'watch' | 'rec' | 'drain';
type Frame = { bmp: ImageBitmap; t: number };
type Pf = { n: number; x: CanvasRenderingContext2D; m: [number, number, number, number, number, number]; cols: Uint8ClampedArray[] };
type Clip = { uid: string; reason: 'cross' | 'manual'; frames: number[]; vt: number[]; events: number[]; t0: number | null; t1: number; p0: number; w: number; h: number; line: CamLine | null; pf: Pf | null };
type Meta = { uid: string; started_at: number; ended_at: number; trig_at: number | null; events: number[]; frames: number[]; vt: number[]; line: CamLine | null; fps: number; width: number; height: number; mime: string; size: number; reason: 'cross' | 'manual'; device: string };
export type Local = { uid: string; race: string; meta: Meta; blob: Blob | null; state: 'wait' | 'ok' | 'bad'; sent: number; id: number | null; err: string; strip?: Blob | null; stripOk?: boolean };

function loadCfg(): Cfg {
  try {
    const s = JSON.parse(localStorage.getItem(LSK) || 'null');
    if (s) return { ...DEF, ...s, lines: { p: { ...LINE0, ...(s.lines?.p ?? {}) }, l: { ...LINE0, ...(s.lines?.l ?? {}) } } };
  } catch { /* */ }
  return JSON.parse(JSON.stringify(DEF));
}

/* ---------------- stav (modul – přežije přepnutí pohledu) ---------------- */
const C = {
  cfg: loadCfg(), running: false, stream: null as MediaStream | null, video: null as HTMLVideoElement | null, canvas: null as HTMLCanvasElement | null, ctx: null as CanvasRenderingContext2D | null,
  mode: 'idle' as Mode, queue: [] as Frame[], prev: null as Uint8Array | null, lastCap: 0, lastMotion: 0, recStart: 0, clip: null as Clip | null, rec: null as VE.Rec | { state: 'pending' } | null,
  recCanvas: null as HTMLCanvasElement | null, recCtx: null as CanvasRenderingContext2D | null, drainT: 0 as number, hold: false, recBr: 3e6,
  tw: { hist: [] as { t: number; s: string }[], zoneOn: false, zoneOff: 0, passOk: false, lastTrig: 0, lastCross: null as number | null, count: 0 },
  drag: null as null | { t: string; p: { x: number; y: number }; o: CamLine }, pct: 0, trig: false,
  clips: [] as Local[], uploading: false, err: '', supported: null as boolean | null, orient: (innerHeight > innerWidth ? 'p' : 'l') as 'p' | 'l',
  srcW: 0, srcH: 0, vrot: 0, vrotWant: 0, vrotSince: 0, restarting: false, inited: false,
  zoomCap: null as null | { min: number; max: number; step: number }, zoomNow: 0,
};
/** Překreslení komponenty (stav, seznam videí) – ne pro každý snímek. */
const tick = signal(0);
const bump = () => { tick.value++; };
const LN = () => C.cfg.lines[C.orient];
const lineOn = () => C.cfg.detect || C.cfg.showLine;
let AW = 160, AH = 120;
const saveCfg = () => { try { localStorage.setItem(LSK, JSON.stringify(C.cfg)); } catch { /* */ } };
const wait = (ms: number) => new Promise(r => setTimeout(r, ms));
const isMobile = () => { const u = (navigator as Navigator & { userAgentData?: { mobile?: boolean } }).userAgentData; return typeof u?.mobile === 'boolean' ? u.mobile : /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent); };
const BR = { auto: 0, std: 1, high: 2, max: 3 };
function bitrate(w: number, h: number) {
  const big = w * h >= 1920 * 1080, k = BR[C.cfg.br] ?? 0;
  if (!k) return big ? 6e6 : 3e6;
  return [0, big ? 6e6 : 3e6, big ? 12e6 : 6e6, big ? 20e6 : 10e6][k];
}
const maxLenNow = () => Math.min(C.cfg.maxLen, Math.floor(280e6 * 8 / (C.recBr || 3e6)));
export const fmtLen = (sec: number) => sec >= 60 ? Math.floor(sec / 60) + ':' + String(Math.round(sec % 60)).padStart(2, '0') + ' min' : Math.round(sec) + ' s';

export function supported(): boolean {
  if (C.supported !== null) return C.supported;
  const cv = document.createElement('canvas') as unknown as { captureStream?: unknown };
  const mr = VE.mrFind(['video/mp4;codecs=avc1', 'video/mp4', 'video/webm;codecs=vp8', 'video/webm']);
  C.supported = !!(typeof navigator.mediaDevices?.getUserMedia === 'function' && typeof cv.captureStream === 'function' && (mr || typeof VideoEncoder !== 'undefined') && window.indexedDB && window.createImageBitmap);
  return C.supported;
}

/* ---------------- IndexedDB: klipy čekající na odeslání ---------------- */
let dbP: Promise<IDBDatabase> | null = null;
function idb() {
  dbP ??= new Promise((ok, ko) => {
    const r = indexedDB.open('sup2-cam', 1);
    r.onupgradeneeded = () => r.result.createObjectStore('clips', { keyPath: 'uid' });
    r.onsuccess = () => ok(r.result); r.onerror = () => ko(r.error);
  });
  return dbP;
}
async function store<T>(mode: IDBTransactionMode, fn: (s: IDBObjectStore) => IDBRequest | void): Promise<T | undefined> {
  const db = await idb();
  return new Promise((ok, ko) => { const tx = db.transaction('clips', mode); const r = fn(tx.objectStore('clips')); tx.oncomplete = () => ok(r ? r.result as T : undefined); tx.onerror = () => ko(tx.error); });
}
const putClip = (c: Local) => store('readwrite', s => s.put(c));
const allClips = () => store<Local[]>('readonly', s => s.getAll());
const delClip = (uid: string) => store('readwrite', s => s.delete(uid));

async function reloadClips() {
  try { C.clips = ((await allClips()) ?? []).filter(c => c.race === raceId.value).sort((a, b) => b.meta.started_at - a.meta.started_at); } catch { C.clips = []; }
  bump();
}

/* ---------------- odesílání po částech ---------------- */
const CHUNK = 768 * 1024;
const b64 = (blob: Blob) => new Promise<string>((ok, ko) => { const r = new FileReader(); r.onload = () => ok(String(r.result).split(',')[1] || ''); r.onerror = () => ko(r.error); r.readAsDataURL(blob); });
const netish = (e: unknown) => e instanceof ApiError && ['NET', 'MAINTENANCE', 'BUSY', 'AUTH', 'CSRF', 'SERVER', 'RATE'].includes(e.code);
async function upload() {
  if (C.uploading) return;
  C.uploading = true;
  try {
    for (;;) {
      const c = C.clips.find(x => x.state === 'wait' && x.blob);
      if (!c) break;
      let st;
      try { st = await call('camBegin', { race_id: c.race, clip: c.meta }); }
      catch (e) { c.err = e instanceof Error ? e.message : String(e); if (netish(e)) { bump(); await wait(10000); continue; } c.state = 'bad'; await putClip(c); bump(); continue; }
      c.id = st.id; c.sent = st.received;
      // 2.9.17: pás foto finiše (malý obrázek) jde na server hned po založení klipu, ještě před videem
      if (c.strip && !c.stripOk && !st.pf) {
        try { await call('camStrip', { race_id: c.race, id: c.id, mime: c.strip.type, b64: await b64(c.strip) }); c.stripOk = true; }
        catch (e) { if (netish(e)) { c.err = e instanceof Error ? e.message : String(e); bump(); await wait(10000); continue; } c.stripOk = true; }
      }
      if (st.pf) c.stripOk = true;
      while (st.status !== 'ok') {
        const part = c.blob!.slice(st.received, st.received + CHUNK);
        try { st = await call('camChunk', { race_id: c.race, id: c.id!, offset: st.received, b64: await b64(part) }); c.sent = st.received; c.err = ''; }
        catch (e) { c.err = e instanceof Error ? e.message : String(e); if (netish(e)) { bump(); await wait(10000); continue; } c.state = 'bad'; break; }
        bump();
      }
      if (st.status === 'ok') { c.state = 'ok'; c.err = ''; c.blob = null; c.strip = null; }   // na serveru je – v telefonu stačí údaje
      await putClip(c);
      bump();
    }
  } finally { C.uploading = false; }
}

/* ---------------- cílová čára: tažení ---------------- */
function segDist(px: number, py: number, ax: number, ay: number, bx: number, by: number) {
  const dx = bx - ax, dy = by - ay, l = dx * dx + dy * dy;
  if (!l) return Math.hypot(px - ax, py - ay);
  const q = Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / l));
  return Math.hypot(px - (ax + q * dx), py - (ay + q * dy));
}
function ptr(e: MouseEvent | TouchEvent) {
  const r = C.canvas!.getBoundingClientRect(), p = 'touches' in e ? e.touches[0] : e;
  const sx = (p.clientX - r.left) / r.width, sy = (p.clientY - r.top) / r.height;
  // pohled otočený o 90° (telefon na šířku se zamčenou obrazovkou) – souřadnice obrazovky → souřadnice obrazu
  const x = C.vrot === 90 ? sy : C.vrot === -90 ? 1 - sy : sx, y = C.vrot === 90 ? 1 - sx : C.vrot === -90 ? sx : sy;
  return { x: Math.max(0.02, Math.min(0.98, x)), y: Math.max(0.02, Math.min(0.98, y)) };
}
function bindDrag(cv: HTMLCanvasElement) {
  // 2.9.22: dvěma prsty přiblížení (jako aplikace Fotoaparát) – tažení čáry se zruší
  let pinch: { d0: number; z0: number; last: number } | null = null;
  const dist2 = (e: TouchEvent) => Math.hypot(e.touches[0].clientX - e.touches[1].clientX, e.touches[0].clientY - e.touches[1].clientY);
  cv.addEventListener('touchstart', e => {
    if (e.touches.length !== 2 || !C.running || !C.zoomCap) return;
    e.preventDefault(); C.drag = null;
    pinch = { d0: dist2(e) || 1, z0: C.zoomNow || 1, last: 0 };
  }, { passive: false });
  cv.addEventListener('touchmove', e => {
    if (!pinch || e.touches.length !== 2) return;
    e.preventDefault();
    const z = pinch.z0 * dist2(e) / pinch.d0, nowP = performance.now();
    if (nowP - pinch.last < 90) return;   // telefon zvládne jen pár změn za sekundu
    pinch.last = nowP; void setZoom(z, false);
  }, { passive: false });
  cv.addEventListener('touchend', e => { if (pinch && e.touches.length < 2) { pinch = null; void setZoom(C.zoomNow, true); } });
  const down = (e: MouseEvent | TouchEvent) => {
    if (!C.running || !lineOn() || ('touches' in e && e.touches.length > 1)) return;
    const p = ptr(e), l = LN();
    const k = Math.hypot(p.x - l.ax, p.y - l.ay) < 0.09 ? 'A' : Math.hypot(p.x - l.bx, p.y - l.by) < 0.09 ? 'B' : segDist(p.x, p.y, l.ax, l.ay, l.bx, l.by) < 0.05 ? 'L' : '';
    if (!k) return;
    e.preventDefault();
    C.drag = { t: k, p, o: { ...l } };
  };
  const move = (e: MouseEvent | TouchEvent) => {
    if (!C.drag) return;
    e.preventDefault();
    const p = ptr(e), l = LN(), d = C.drag;
    if (d.t === 'A') { l.ax = p.x; l.ay = p.y; } else if (d.t === 'B') { l.bx = p.x; l.by = p.y; }
    else { const dx = p.x - d.p.x, dy = p.y - d.p.y; l.ax = d.o.ax + dx; l.ay = d.o.ay + dy; l.bx = d.o.bx + dx; l.by = d.o.by + dy; }
  };
  const up = () => { if (!C.drag) return; C.drag = null; C.tw.hist = []; saveCfg(); };
  cv.addEventListener('mousedown', down); window.addEventListener('mousemove', move); window.addEventListener('mouseup', up);
  cv.addEventListener('touchstart', down, { passive: false }); window.addEventListener('touchmove', move, { passive: false }); window.addEventListener('touchend', up);
}

/* ---------------- detekce průjezdu (pohyb v koridoru cílové čáry) ----------------
   Koridor = pásmo čáry (šířka w) + přibližovací pásma po obou stranách. Směr: u každého snímku se zjistí, na které straně čáry je víc pohybu;
   při vjezdu do pásma čáry rozhodne strana, odkud pohyb přišel (naposledy převažující strana za 2 s). Rozhodnutí platí pro celý průjezd. */
let acv: HTMLCanvasElement | null = null, actx: CanvasRenderingContext2D | null = null;
function setAnalysis() {
  const port = C.canvas!.height > C.canvas!.width;
  AW = port ? 120 : 160; AH = port ? 160 : 120;
  acv = document.createElement('canvas'); acv.width = AW; acv.height = AH;
  actx = acv.getContext('2d', { willReadFrequently: true });
  C.prev = null; C.tw.hist = []; C.tw.zoneOn = false;
}
function fromSide(nowP: number) {
  const h = C.tw.hist;
  for (let i = h.length - 1; i >= 0; i--) if (nowP - h[i].t <= 2000) return h[i].s; else break;
  return '';
}
function detect(nowP: number) {
  if (!actx) setAnalysis();
  actx!.drawImage(C.canvas!, 0, 0, AW, AH);
  const d = actx!.getImageData(0, 0, AW, AH).data, n = AW * AH, g = new Uint8Array(n);
  for (let i = 0, p = 0; p < n; i += 4, p++) g[p] = (d[i] * 77 + d[i + 1] * 150 + d[i + 2] * 29) >> 8;
  const prev = C.prev; C.prev = g;
  if (!prev || prev.length !== n || !C.cfg.detect) return { pct: 0, trig: false, cross: false };
  const L = LN(), ax = L.ax * AW, ay = L.ay * AH, bx = L.bx * AW, by = L.by * AH;
  const len = Math.hypot(bx - ax, by - ay) || 1, nx = -(by - ay) / len, ny = (bx - ax) / len;
  const half = L.w / 2, appr = Math.max(half + 10, half * 2.2), thr = C.cfg.diff;
  const x0 = Math.max(0, Math.floor(Math.min(ax, bx) - appr)), x1 = Math.min(AW - 1, Math.ceil(Math.max(ax, bx) + appr));
  const y0 = Math.max(0, Math.floor(Math.min(ay, by) - appr)), y1 = Math.min(AH - 1, Math.ceil(Math.max(ay, by) + appr));
  let zt = 0, zc = 0, lt = 0, lc = 0, rt = 0, rc = 0;
  for (let y = y0; y <= y1; y++) for (let x = x0; x <= x1; x++) {
    const dist = segDist(x, y, ax, ay, bx, by);
    if (dist > appr) continue;
    const p = y * AW + x, ch = Math.abs(g[p] - prev[p]) > thr;
    if (dist <= half) { zt++; if (ch) zc++; }
    else if ((x - ax) * nx + (y - ay) * ny >= 0) { lt++; if (ch) lc++; }
    else { rt++; if (ch) rc++; }
  }
  const pct = zt ? zc / zt * 100 : 0, fl = lt ? lc / lt * 100 : 0, fr = rt ? rc / rt * 100 : 0, tw = C.tw, area = C.cfg.area;
  const side = Math.max(fl, fr) >= area * 0.5 ? (fl > fr * 1.5 ? 'l' : fr > fl * 1.5 ? 'r' : '') : '';
  const active = pct >= area;
  if (side && !(active && tw.zoneOn)) { tw.hist.push({ t: nowP, s: side }); if (tw.hist.length > 120) tw.hist.splice(0, 60); }
  let trig = false, cross = false;
  if (active) {
    if (!tw.zoneOn && nowP - tw.zoneOff > 300) {   // začátek průjezdu – rozhodne směr
      const from = fromSide(nowP);
      tw.passOk = L.dir === 'both' || (L.dir === 'l' && from === 'r') || (L.dir === 'r' && from === 'l');
    }
    tw.zoneOn = true;
    trig = tw.passOk;
    if (trig && nowP - tw.lastTrig > 800) { cross = true; tw.lastCross = serverNow(); tw.count++; }
    if (trig) tw.lastTrig = nowP;
  } else if (tw.zoneOn) { tw.zoneOn = false; tw.zoneOff = nowP; }
  return { pct, trig, cross };
}

/* ---------------- fronta snímků (předzáznam) a záznam ---------------- */
function drawFit(ctx: CanvasRenderingContext2D, src: CanvasImageSource & { videoWidth?: number; width?: number | SVGAnimatedLength }, w: number, h: number) {
  const sw = (src as HTMLVideoElement).videoWidth || (src as ImageBitmap).width, sh = (src as HTMLVideoElement).videoHeight || (src as ImageBitmap).height;
  if (!sw || !sh) return;
  const s = Math.min(w / sw, h / sh), dw = sw * s, dh = sh * s;
  if (dw < w || dh < h) { ctx.fillStyle = '#020617'; ctx.fillRect(0, 0, w, h); }
  ctx.drawImage(src, 0, 0, sw, sh, (w - dw) / 2, (h - dh) / 2, dw, dh);
}
function trimQueue() {
  const max = Math.round(C.cfg.pre * C.cfg.fps);
  while (C.mode === 'watch' && C.queue.length > max) C.queue.shift()!.bmp.close();
}
/* ---------------- foto finiš (jako 0.21.55): z každého snímku řada bodů přesně na cílové čáře, sloupce vedle sebe podle času ---------------- */
const PF_MAX = 6000;   // nejvýš 6000 sloupců (200 s při 30 snímcích/s)
function pfInit(k: Clip, w: number, h: number) {
  const L = LN(), ax = L.ax * w, ay = L.ay * h, bx = L.bx * w, by = L.by * h, len = Math.hypot(bx - ax, by - ay);
  if (len < 16) return;
  const n = Math.max(32, Math.min(720, Math.round(len)));
  const cv = document.createElement('canvas'); cv.width = n; cv.height = 1;
  const x = cv.getContext('2d', { willReadFrequently: true });
  if (!x) return;
  const sc = n / len, co = (bx - ax) / len, si = (by - ay) / len;
  // A → (0; 0,5), B → (n; 0,5): otočení o −úhel čáry, zmenšení na n bodů
  k.pf = { n, x, m: [sc * co, -sc * si, sc * si, sc * co, -sc * (co * ax + si * ay), sc * (si * ax - co * ay) + 0.5], cols: [] };
}
function pfAdd(k: Clip, src: HTMLCanvasElement) {
  const p = k.pf; if (!p || p.cols.length >= PF_MAX) return;
  try {
    p.x.setTransform(1, 0, 0, 1, 0, 0); p.x.clearRect(0, 0, p.n, 1);
    p.x.setTransform(...p.m); p.x.drawImage(src, 0, 0);
    p.cols.push(p.x.getImageData(0, 0, p.n, 1).data);
  } catch { k.pf = null; }
}
function startRec(reason: 'cross' | 'manual') {
  if (C.mode !== 'watch') return;
  const w = C.canvas!.width, h = C.canvas!.height;
  C.recCanvas ??= document.createElement('canvas');
  C.recCanvas.width = w; C.recCanvas.height = h;
  C.recCtx = C.recCanvas.getContext('2d', { alpha: false });
  const L0 = LN();
  C.clip = { uid: 'c' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8), reason, frames: [], vt: [], events: [], t0: null, t1: 0, p0: 0, w, h,
    line: lineOn() ? { ax: +L0.ax.toFixed(4), ay: +L0.ay.toFixed(4), bx: +L0.bx.toFixed(4), by: +L0.by.toFixed(4), w: L0.w, dir: L0.dir } : null, pf: null };
  pfInit(C.clip, w, h);
  if (C.tw.lastCross && reason === 'cross') C.clip.events.push(C.tw.lastCross);
  const pend = { state: 'pending' as const };
  C.rec = pend;
  C.recStart = performance.now();
  C.lastMotion = performance.now();
  setMode('rec');
  VE.create({ canvas: C.recCanvas, fps: C.cfg.fps, bitrate: (C.recBr = bitrate(w, h)), want: C.cfg.fmt, mobile: isMobile() }).then(rec => {
    if (C.rec !== pend) { rec.start(); rec.stop().catch(() => {}); return; }   // mezitím zastaveno
    C.rec = rec;
    rec.start();
    drain();
    C.drainT = window.setInterval(drain, 1000 / C.cfg.fps);
  }).catch(e => {
    if (C.rec !== pend) return;
    C.rec = null; C.clip = null; C.hold = false; setMode(C.running ? 'watch' : 'idle');
    toast(t('cm.rec_err', { e: e instanceof Error ? e.message : String(e) }), { err: true });
  });
}
function drain() {
  const rec = C.rec;
  if (!rec || !('frame' in rec) || rec.state !== 'recording') return;
  const f = C.queue.shift();
  if (!f) { if (C.mode === 'drain') stopRec(); return; }
  drawFit(C.recCtx!, f.bmp, C.recCanvas!.width, C.recCanvas!.height);
  const pn = performance.now();
  const k = C.clip!;
  pfAdd(k, C.recCanvas!);
  if (k.t0 === null) { k.t0 = f.t; k.p0 = pn; }
  rec.frame((pn - k.p0) / 1000);   // WebCodecs: snímek s časem ve videu; MediaRecorder: popostrčí stopu
  f.bmp.close();
  k.t1 = f.t;
  k.frames.push(Math.round(f.t - k.t0) / 1000);
  k.vt.push(Math.round(pn - k.p0) / 1000);   // pozice snímku ve videu (s) – přesné párování snímek ↔ čas
}
function stopRec() {
  if (C.drainT) { clearInterval(C.drainT); C.drainT = 0; }
  C.hold = false;
  const k = C.clip, rec = C.rec;
  C.clip = null; C.rec = null;
  if (rec && 'stop' in rec && rec.state !== 'inactive') rec.stop().then(b => finish(b, k)).catch(e => toast(t('cm.save_err', { e: e instanceof Error ? e.message : String(e) }), { err: true }));
  setMode(C.running ? 'watch' : 'idle');
}
const deviceName = () => (navigator as Navigator & { userAgentData?: { platform?: string } }).userAgentData?.platform || (/iPhone|iPad/.test(navigator.userAgent) ? 'iPhone' : /Android/.test(navigator.userAgent) ? 'Android' : 'telefon');
async function finish(blob: Blob, k: Clip | null) {
  if (!k || !blob.size || k.t0 === null) return;
  const meta: Meta = { uid: k.uid, started_at: Math.round(k.t0), ended_at: Math.round(k.t1), trig_at: k.events[0] ? Math.round(k.events[0]) : null, events: k.events.map(Math.round), frames: k.frames, vt: k.vt,
    line: k.line, fps: C.cfg.fps, width: k.w, height: k.h, mime: blob.type || 'video/webm', size: blob.size, reason: k.reason, device: deviceName() };
  let strip: Blob | null = null;
  try { strip = k.pf ? await stripBlob(k.pf.cols, k.pf.n) : null; } catch { strip = null; }
  k.pf = null;
  const c: Local = { uid: k.uid, race: raceId.value, meta, blob, state: 'wait', sent: 0, id: null, err: '', strip, stripOk: !strip };
  try { await putClip(c); } catch (e) { toast(t('cm.store_err', { e: e instanceof Error ? e.message : String(e) }), { err: true }); }
  C.clips.unshift(c);
  bump();
  void upload();
}

/* ---------------- hlavní smyčka ---------------- */
async function loop(nowP: number) {
  if (!C.running) return;
  requestAnimationFrame(loop);
  if (nowP - C.lastCap < 1000 / C.cfg.fps - 2) return;
  C.lastCap = nowP;
  const v = C.video!;
  if (v.readyState < 2) return;
  const tm = serverNow();
  if (C.mode === 'watch' && C.vrotWant !== C.vrot && performance.now() - C.vrotSince > 1500) applyVrot();
  if ((v.videoWidth !== C.srcW || v.videoHeight !== C.srcH) && C.mode === 'watch') sizeCanvas();   // otočení telefonu
  drawSrc(C.ctx!);
  const r = detect(nowP);
  C.pct = r.pct; C.trig = r.trig;
  const flash = C.cfg.detect && nowP - C.tw.lastTrig < 650;
  const wantBmp = C.mode === 'watch' || C.mode === 'rec';
  const bmpP = wantBmp ? createImageBitmap(C.canvas!).catch(() => null) : null;   // snímek bez čáry a úchytů
  if (lineOn()) drawCamLine(C.ctx!, C.canvas!.width, C.canvas!.height, LN(), { handles: true, flash, aw: AW });
  if (r.cross) {
    if (C.cfg.sound) playSound(HORN);
    if (C.mode === 'watch') startRec('cross');
    else if (C.clip && C.tw.lastCross) C.clip.events.push(C.tw.lastCross);
    if ((C.mode as Mode) === 'drain') setMode('rec');
  }
  if (r.trig) C.lastMotion = nowP;
  if (C.mode === 'rec') {
    const tooLong = nowP - C.recStart > maxLenNow() * 1000;
    if (C.hold) {   // ruční záznam běží do ■ Stop, nejdéle do limitu
      if (tooLong) { C.hold = false; setMode('drain'); toast(t('cm.man_end', { t: fmtLen(maxLenNow()) })); }
    } else if (tooLong || nowP - C.lastMotion > C.cfg.post * 1000) setMode('drain');
  }
  if (bmpP) {
    const bmp = await bmpP;
    if (bmp) { if (C.running && (C.mode === 'watch' || C.mode === 'rec')) { C.queue.push({ bmp, t: tm }); trimQueue(); } else bmp.close(); }
  }
  hud(tm);
}

/* ---------------- 2.9.22: přiblížení (zoom) ----------------
   Chrome na Androidu umí u kamery nastavit přiblížení; na telefonech s více zadními objektivy (logická kamera) se pod 1× sám přepne
   na širokoúhlý a nad 2–3× na teleobjektiv – jako aplikace Fotoaparát. Volba se pamatuje (0 = výchozí, nenastavovat). */
type ZoomCaps = MediaTrackCapabilities & { zoom?: { min: number; max: number; step?: number } };
async function initZoom() {
  C.zoomCap = null; C.zoomNow = 0;
  const tr = C.stream?.getVideoTracks()[0];
  const caps = (tr?.getCapabilities?.() ?? {}) as ZoomCaps;
  if (!tr || !caps.zoom || !(caps.zoom.max > caps.zoom.min)) return;
  C.zoomCap = { min: caps.zoom.min, max: caps.zoom.max, step: caps.zoom.step || 0.1 };
  C.zoomNow = Number((tr.getSettings() as MediaTrackSettings & { zoom?: number }).zoom ?? 1);
  if (C.cfg.zoom > 0) await setZoom(C.cfg.zoom, false);
}
async function setZoom(z: number, save = true) {
  const tr = C.stream?.getVideoTracks()[0], cap = C.zoomCap;
  if (!tr || !cap) return;
  z = Math.max(cap.min, Math.min(cap.max, Math.round(z / cap.step) * cap.step));
  try {
    await tr.applyConstraints({ advanced: [{ zoom: z } as MediaTrackConstraintSet] });
    C.zoomNow = Number((tr.getSettings() as MediaTrackSettings & { zoom?: number }).zoom ?? z);
  } catch { /* telefon hodnotu odmítl – zůstane předchozí */ }
  if (save) { C.cfg.zoom = C.zoomNow; saveCfg(); }
  // jiný objektiv může dát jiný rozměr obrazu – plátno se přizpůsobí (mimo nahrávání)
  setTimeout(() => { if (C.running && C.mode === 'watch' && C.video && (C.video.videoWidth !== C.srcW || C.video.videoHeight !== C.srcH)) sizeCanvas(); }, 400);
  bump();
}

/* ---------------- 2.9.78: natáčení podle dojezdů klepnutých v časomíře (camPing) ---------------- */
const FIN = { timer: 0, busy: false, sid: '', end: 0, done: new Set<string>() };
function finTick() {
  if (!C.cfg.fin || !C.running || FIN.busy || document.hidden || !navigator.onLine) return;
  const mine = C.mode === 'rec' && C.hold && FIN.sid !== '';
  if (!mine && C.mode !== 'watch') return;
  FIN.busy = true;
  call('camPing', { race_id: raceId.value, start_id: mine ? FIN.sid : null }).then(p => {
    if (mine) {
      if (!(C.mode === 'rec' && C.hold) || FIN.sid === '') return;
      if (p.first === null) FIN.end = 0;   // dojezdy vymazané
      else {
        FIN.end = p.first + C.cfg.finMax * 1000;
        if (p.of > 0 && p.n >= p.of && p.last !== null) FIN.end = Math.min(FIN.end, p.last + C.cfg.finTail * 1000);
      }
      if (p.now >= FIN.end) { FIN.sid = ''; C.hold = false; setMode('drain'); }
    } else if (C.mode === 'watch' && p.sid && p.first !== null && !FIN.done.has(p.sid) && p.now - p.first < 8000) {
      FIN.done.add(p.sid); FIN.sid = p.sid; FIN.end = p.first + C.cfg.finMax * 1000;
      C.hold = true;
      startRec('manual');
      if ((C.mode as Mode) !== 'rec') { C.hold = false; FIN.sid = ''; }
      bump();
    }
  }).catch(() => {}).finally(() => { FIN.busy = false; });
}
async function start() {
  if (!supported()) return;
  if (C.cfg.sound) preloadSound(HORN);
  C.err = '';
  const [w, h] = C.cfg.res.split('x').map(Number);
  try {
    // rozměry v orientaci snímače (na šířku) – telefon na výšku pak dává obraz na výšku z celého snímače
    C.stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: C.cfg.facing }, width: { ideal: w }, height: { ideal: h }, frameRate: { ideal: C.cfg.fps } } });
  } catch (e) { C.err = t('cm.cam_err', { e: (e as Error).name || String(e) }); bump(); return; }
  await initZoom();
  const v = C.video!;
  v.srcObject = C.stream;
  try { await v.play(); } catch { /* */ }
  for (let i = 0; i < 20 && !v.videoWidth; i++) await wait(50);
  sizeCanvas();
  C.running = true;
  setMode('watch');
  requestAnimationFrame(loop);
  if (!FIN.timer) FIN.timer = window.setInterval(finTick, 1000);
}
/** Plátno podle obrazu kamery – mění se jen mimo nahrávání; rozpracované video se dotočí v původní poloze. */
function sizeCanvas() {
  const v = C.video!, cv = C.canvas!;
  const vw = v.videoWidth || 1280, vh = v.videoHeight || 720;
  C.srcW = v.videoWidth; C.srcH = v.videoHeight;
  cv.width = (C.vrot ? vh : vw) & ~1; cv.height = (C.vrot ? vw : vh) & ~1;
  C.orient = cv.height > cv.width ? 'p' : 'l';
  while (C.queue.length) C.queue.shift()!.bmp.close();
  setAnalysis();
  bump();
}
function drawSrc(ctx: CanvasRenderingContext2D) {
  const cv = C.canvas!, v = C.video!, w = cv.width, h = cv.height, vw = v.videoWidth, vh = v.videoHeight;
  if (C.vrot && Math.abs(vw - h) < 2 && Math.abs(vh - w) < 2) {   // obraz kamery na výšku, telefon na šířku – narovnat
    ctx.save(); ctx.translate(w / 2, h / 2); ctx.rotate(-C.vrot * Math.PI / 180); ctx.drawImage(v, -vw / 2, -vh / 2, vw, vh); ctx.restore();
  } else if (!C.vrot && Math.abs(vw - w) < 2 && Math.abs(vh - h) < 2) ctx.drawImage(v, 0, 0, w, h);
  else drawFit(ctx, v, w, h);
}
function stop() {
  if (FIN.timer) { clearInterval(FIN.timer); FIN.timer = 0; }
  FIN.sid = '';
  C.vrotWant = 0; if (C.vrot) applyVrot();
  if (C.mode === 'rec' || C.mode === 'drain') stopRec();
  C.running = false;
  while (C.queue.length) C.queue.shift()!.bmp.close();
  C.stream?.getTracks().forEach(x => x.stop());
  C.stream = null;
  C.zoomCap = null;
  if (C.canvas) { C.ctx?.clearRect(0, 0, C.canvas.width, C.canvas.height); C.canvas.remove(); }
  if (C.video) C.video.srcObject = null;
  setMode('idle');
}
/** Poloha telefonu podle gravitace: zamčené otáčení obrazovky a telefon na šířku → pohled se otočí sám (CSS o ±90°). */
function onMotion(e: DeviceMotionEvent) {
  const g = e.accelerationIncludingGravity; if (!g || g.x == null || g.y == null) return;
  const ax = Math.abs(g.x), ay = Math.abs(g.y);
  let want: number;
  if (ax > 6.5 && ay < 4.5) want = g.x > 0 ? 90 : -90;
  else if (ay > 6.5 && ax < 4.5) want = 0;
  else return;
  if (innerWidth > innerHeight) want = 0;   // obrazovka se otočila sama
  if (want !== C.vrotWant) { C.vrotWant = want; C.vrotSince = performance.now(); }
}
function applyVrot() {
  C.vrot = C.vrotWant;
  if (C.vrot) document.body.dataset.cmvrot = String(C.vrot); else delete document.body.dataset.cmvrot;
  if (C.running) sizeCanvas(); else bump();
}
function setMode(m: Mode) { C.mode = m; bump(); }
function manual() {
  if (C.mode === 'rec' && C.hold) { C.hold = false; setMode('drain'); return; }   // ■ Stop
  if (C.mode !== 'watch') return;
  C.hold = true;
  startRec('manual');
  if ((C.mode as Mode) !== 'rec') C.hold = false;
  bump();
}
function hud(tm: number) {
  const q = (id: string) => document.getElementById(id);
  const ck = q('cm-clock'); if (ck) ck.textContent = clockCs(tm).slice(0, 10);
  const mt = q('cm-mtime');
  if (mt) mt.textContent = C.mode === 'rec' && C.hold ? ` ${fmtLen((performance.now() - C.recStart) / 1000)} / ${fmtLen(maxLenNow())}` : '';
  const m = q('cm-meter'); if (m) { m.style.width = Math.min(100, C.pct * 10) + '%'; m.classList.toggle('hot', C.trig); }
  const p = q('cm-pct'); if (p) p.textContent = C.pct.toFixed(1);
  const n = q('cm-count'); if (n) n.textContent = String(C.tw.count);
  const b = q('cm-buf'); if (b) b.textContent = (C.queue.length / C.cfg.fps).toFixed(1) + ' s';
}

/** Jednou při startu časomíry: prvky kamery, čekající videa z telefonu se odešlou i bez otevřeného pohledu Kamera. */
export function camInit() {
  if (C.inited) return;
  C.inited = true;
  C.video = document.createElement('video'); C.video.muted = true; C.video.playsInline = true; C.video.setAttribute('playsinline', ''); C.video.setAttribute('muted', '');
  C.video.className = 'cm-src';
  // video musí být v dokumentu (Safari jinak neposílá snímky) – malé a průhledné, obraz se kreslí do plátna
  document.body.appendChild(C.video);
  C.canvas = document.createElement('canvas'); C.canvas.className = 'cm-canvas'; C.canvas.id = 'cm-canvas';
  C.ctx = C.canvas.getContext('2d', { alpha: false });
  bindDrag(C.canvas);
  if (window.indexedDB) void reloadClips().then(upload);
  setInterval(() => { if (C.clips.some(c => c.state === 'wait') && !C.uploading) void upload(); }, 30000);
  window.addEventListener('online', () => { void upload(); });
  // po otočení telefonu má kamera dát obraz v nové poloze; některé telefony rozměry obrazu nezmění – pak se kamera spustí znovu
  const reorient = () => setTimeout(() => {
    if (!C.running || C.mode !== 'watch' || !C.video!.videoWidth || C.vrot) return;
    const screenP = innerHeight > innerWidth, videoP = C.video!.videoHeight > C.video!.videoWidth;
    if (screenP !== videoP && !C.restarting) { C.restarting = true; stop(); void start().finally(() => { C.restarting = false; }); }
  }, 900);
  window.addEventListener('orientationchange', reorient);
  window.addEventListener('devicemotion', onMotion);
  screen.orientation?.addEventListener?.('change', reorient);
}
/** Počet videí čekajících na odeslání (štítek v nabídce). */
export const camPending = () => { void tick.value; return C.clips.filter(c => c.state === 'wait').length; };
export const camRunning = () => { void tick.value; return C.running; };

/* ---------------- obrazovka ---------------- */

export function CamView() {
  void tick.value;
  const s = state.value;
  const view = useRef<HTMLDivElement>(null);
  const [set, setSet] = useState(false);
  // 2.9.22: vypnutá kamera = plátno pryč (dřív v náhledu zůstal poslední snímek a nápis „Kamera je vypnutá“ se tlačil vedle)
  useEffect(() => {
    if (!C.canvas) return;
    if (C.running && view.current && C.canvas.parentElement !== view.current) view.current.insertBefore(C.canvas, view.current.firstChild);
    else if (!C.running && C.canvas.parentElement) C.canvas.remove();
  });
  if (!supported()) return <main class="tm-main"><div class="banner warn" id="cm-unsup">{t('cm.unsupported')}</div></main>;
  const w = s?.can_write ?? false;
  const cf = C.cfg;
  const st: Record<Mode, [string, string]> = { idle: ['', t('cm.st_idle')], watch: ['on', cf.detect ? t('cm.st_watch') : t('cm.st_watch_man')], rec: ['rec', C.hold ? (FIN.sid ? t('cm.st_fin') : t('cm.st_man')) : t('cm.st_rec')], drain: ['wait', t('cm.st_drain')] };
  const waitN = C.clips.filter(c => c.state !== 'ok').length;
  const stopRecBtn = C.mode === 'rec' && C.hold;
  return (
    <main class={'tm-main cm-root' + (C.vrot ? ' cm-vrot' : '')} data-orient={C.orient} data-vrot={C.vrot || undefined} id="cm-root">
      <div class="card cm-card">
        <div class="row cm-top"><span class={'cm-state ' + st[C.mode][0]}><span id="cm-state">{st[C.mode][1]}</span><span id="cm-mtime" /></span><span class="grow" />
          <span class="mono small">{t('cm.time')} <b id="cm-clock">–</b></span>
          {C.clips.length > 0 && <span class="small muted cm-mini">🎬 {C.clips.length}{waitN ? ' · ⬆ ' + waitN : ' ✓'}</span>}</div>
        <div class="cm-view" ref={view}>{!C.running && <div class="cm-off">{t('cm.off')}<br /><span class="small">{t('cm.off_hint')}</span></div>}
          {C.running && C.zoomCap && <ZoomBar />}</div>
        {cf.detect && <div class="cm-meterbox"><div class="cm-meter"><i id="cm-meter" /><b style={{ left: Math.min(100, cf.area * 10) + '%' }} /></div>
          <span class="small mono"><span id="cm-pct">0.0</span> % · {t('cm.thr')} {cf.area} % · {t('cm.passes')} <b id="cm-count">0</b> · {t('cm.queue')} <span id="cm-buf">0.0 s</span></span></div>}
        {C.err && <div class="banner bad small">{C.err}</div>}
        {!w ? <div class="banner warn small">{t('cm.readonly')}</div> : <div class="row cm-btns">
          <Button variant={C.running ? 'danger' : 'primary'} size="big" class="grow" id="cm-go" onClick={() => { if (C.running) stop(); else void start(); }}>{C.running ? t('cm.stop') : t('cm.on')}</Button>
          <Button size="big" id="cm-rec" variant={stopRecBtn ? 'danger' : undefined} disabled={!(C.running && (C.mode === 'watch' || stopRecBtn))} onClick={manual}>{stopRecBtn ? t('cm.rec_stop') : t('cm.rec')}</Button>
          <Button size="big" id="cm-set" title={t('cm.settings')} onClick={() => setSet(true)}>⚙</Button></div>}
        {C.running && lineOn() && <p class="small muted cm-hint">{t('cm.drag')}</p>}
      </div>
      <div class="card cm-clipscard">
        <div class="row"><h3 class="grow">{t('cm.clips')}</h3><span class="small muted" id="cm-sum">{C.clips.length ? `${C.clips.length} · ${waitN ? t('cm.wait', { n: waitN }) : t('cm.all_sent')}` : ''}</span></div>
        <ClipList />
      </div>
      {set && <CamSettings onClose={() => setSet(false)} />}
    </main>
  );
}

function ClipList() {
  void tick.value;
  if (!C.clips.length) return <p class="muted small">{t('cm.none')}</p>;
  const mb = (n: number) => (n / 1048576).toFixed(1);
  return <div class="cm-list" id="cm-clips">{C.clips.slice(0, 40).map(c => {
    const m = c.meta, dur = Math.max(0, m.ended_at - m.started_at) / 1000, pc = c.state === 'ok' ? 100 : Math.floor((c.sent || 0) / m.size * 100);
    return <div class="cm-clip row" data-uid={c.uid}><b class="mono">{clockCs(m.trig_at || m.started_at).slice(0, 11)}</b>
      <span class="grow small muted">{t(m.reason === 'cross' ? 'cm.r_cross' : 'cm.r_manual')} · {dur.toFixed(1)} s · {mb(m.size)} MB · {VE.fmtName(m.mime)}{c.err && c.state !== 'ok' ? ' · ' + c.err : ''}</span>
      {c.state === 'ok' ? <span class="badge good">{t('cm.on_server')}</span> : c.state === 'bad' ? <span class="badge bad" title={c.err}>{t('cm.err')}</span> : <span class="badge warn">⬆ {pc} %</span>}
      {c.state !== 'wait' && <button class="btn small" title={t('cm.del_local')} onClick={async () => {
        if (c.state === 'bad' && !await ask(t('cm.del_bad'), { danger: true })) return;
        await delClip(c.uid); C.clips = C.clips.filter(x => x !== c); bump();
      }}>✕</button>}</div>;
  })}</div>;
}

const fmtZ = (x: number) => (Math.round(x * 10) / 10).toString().replace('.', ',') + '×';
/** 2.9.22: přiblížení přímo v obraze kamery – volby objektivu (0,5× / 1× / 2× …) a posuvník; v obraze i dvěma prsty. */
function ZoomBar() {
  void tick.value;
  const cap = C.zoomCap!, z = C.zoomNow || 1;
  const [open, setOpen] = useState(false);
  const quick = [0.5, 0.6, 1, 2, 3, 5].filter(x => x >= cap.min - 1e-6 && x <= cap.max + 1e-6).filter((x, _i, a) => !(x === 0.6 && a.includes(0.5)));
  return <div class="cm-zoom" id="cm-zoom" onClick={e => e.stopPropagation()}>
    {open && <input type="range" class="cm-zoomr" id="cm-zoom-r" aria-label={t('cm.s_zoom')} min={cap.min} max={Math.min(cap.max, 10)} step={cap.step} value={z}
      onInput={e => { void setZoom(+(e.target as HTMLInputElement).value, false); }} onChange={() => { void setZoom(C.zoomNow, true); }} />}
    <div class="cm-zoomq">
      {quick.map(x => <button type="button" class={Math.abs(z - x) < 0.05 ? 'on' : ''} data-zoom={x} onClick={() => { void setZoom(x); }}>{Math.abs(z - x) < 0.05 ? fmtZ(x) : fmtZ(x).replace('×', '')}</button>)}
      {!quick.some(x => Math.abs(z - x) < 0.05) && <b class="cm-zoomv" id="cm-zoom-v">{fmtZ(z)}</b>}
      <button type="button" class={'cm-zoomm' + (open ? ' on' : '')} id="cm-zoom-more" title={t('cm.s_zoom')} aria-pressed={open} onClick={() => setOpen(!open)}>⇕</button>
    </div>
  </div>;
}
/** V nastavení jen informace – přiblížení se ovládá v obraze. */
function ZoomField() {
  void tick.value;
  return <div class="field"><span>{t('cm.s_zoom')}{C.zoomCap ? ' ' + fmtZ(C.zoomNow || 1) : ''}</span>
    <span class="small muted" id={C.running && !C.zoomCap ? 'cs-zoom-none' : 'cs-zoom'}>{!C.running ? t('cm.s_zoom_off') : !C.zoomCap ? t('cm.s_zoom_none') : t('cm.s_zoom_in_view')}</span>
    {C.zoomCap && <span class="small muted">{t('cm.s_zoom_hint')}</span>}</div>;
}

function CamSettings({ onClose }: { onClose: () => void }) {
  void tick.value;
  const cf = C.cfg, L = LN();
  const [hint, setHint] = useState('');
  const upd = (fn: () => void, restart = false) => { fn(); saveCfg(); bump(); if (restart && C.running) { stop(); void start(); } };
  useEffect(() => {
    VE.probe().then(cap => {
      const p = VE.plan(cap, cf.fmt, isMobile()), got = p ? VE.fmtName(p.mime) : '–', want = cf.fmt === 'mp4' ? 'MP4' : cf.fmt === 'webm' ? 'WebM' : '';
      setHint(want && got !== want ? t('cm.s_fmt_no', { w: want, f: got }) : t('cm.s_fmt_got', { f: got + (p?.kind === 'wc' ? ' (WebCodecs)' : '') }));
    }).catch(() => setHint(''));
  }, [cf.fmt]);
  const [rw, rh] = cf.res.split('x').map(Number), br = bitrate(rw, rh), lim = Math.floor(280e6 * 8 / br);
  const sel = <T extends string | number>(label: string, val: T, opts: [T, string][], on: (v: string) => void, id: string) =>
    <label class="field"><span>{label}</span><select id={id} value={String(val)} onInput={e => on((e.target as HTMLSelectElement).value)}>{opts.map(([v, x]) => <option value={String(v)}>{x}</option>)}</select></label>;
  const rng = (label: string, val: number, min: number, max: number, step: number, on: (v: number) => void, id: string) =>
    <label class="field"><span>{label} <b class="mono">{val}</b></span><input type="range" id={id} min={min} max={max} step={step} value={val} onInput={e => on(+(e.target as HTMLInputElement).value)} /></label>;
  return (
    <Sheet title={t('cm.settings')} onClose={onClose} actions={<Button variant="primary" onClick={onClose}>{t('cm.done')}</Button>}>
      <div class="stack" id="cm-settings">
        <label class="check"><input type="checkbox" id="cs-detect" checked={cf.detect} onInput={e => upd(() => { cf.detect = (e.target as HTMLInputElement).checked; })} /> {t('cm.s_detect')}</label>
        <div class="row"><label class="check grow"><input type="checkbox" id="cs-sound" checked={cf.sound} onInput={e => upd(() => { cf.sound = (e.target as HTMLInputElement).checked; if (cf.sound) preloadSound(HORN); })} /> {t('cm.s_sound')}</label>
          <Button size="small" disabled={!cf.sound} onClick={() => playSound(HORN)}>{t('cm.s_test')}</Button></div>
        <label class="check"><input type="checkbox" id="cs-fin" checked={cf.fin} onInput={e => upd(() => { cf.fin = (e.target as HTMLInputElement).checked; if (cf.fin && cf.pre < 4) cf.pre = 4; })} /> {t('cm.s_fin')}</label>
        {cf.fin && <div class="cm-grid">
          {sel(t('cm.s_fin_max'), cf.finMax, [15, 20, 30, 45, 60].map(v => [v, v + ' s']), v => upd(() => { cf.finMax = +v; }), 'cs-finmax')}
          {sel(t('cm.s_fin_tail'), cf.finTail, [1, 2, 3, 5, 8].map(v => [v, v + ' s']), v => upd(() => { cf.finTail = +v; }), 'cs-fintail')}
        </div>}
        {cf.fin && <p class="small muted" style={{ margin: 0 }}>{t('cm.s_fin_hint')}</p>}
        <label class="check"><input type="checkbox" id="cs-line" checked={cf.showLine} disabled={cf.detect} onInput={e => upd(() => { cf.showLine = (e.target as HTMLInputElement).checked; })} /> {t('cm.s_line')}</label>
        <div class="cm-grid">
          {sel(t('cm.s_pre'), cf.pre, [1, 2, 3, 4, 5].map(v => [v, v + ' s']), v => upd(() => { cf.pre = +v; }), 'cs-pre')}
          {sel(t('cm.s_post'), cf.post, [1, 2, 3, 5, 8, 10].map(v => [v, v + ' s']), v => upd(() => { cf.post = +v; }), 'cs-post')}
          {sel(t('cm.s_fps'), cf.fps, [15, 30, 60].map(v => [v, String(v)]), v => upd(() => { cf.fps = +v; }, true), 'cs-fps')}
          {sel(t('cm.s_res'), cf.res, [['1280x720', '720p'], ['1920x1080', '1080p']], v => upd(() => { cf.res = v; }, true), 'cs-res')}
          <div>{sel(t('cm.s_fmt'), cf.fmt, [['auto', t('cm.s_fmt_auto')], ['mp4', 'MP4'], ['webm', 'WebM']], v => upd(() => { cf.fmt = v as VE.Want; }), 'cs-fmt')}<span class="small muted">{hint}</span></div>
          <div>{sel(t('cm.s_br'), cf.br, [['auto', t('cm.s_br_auto')], ['std', t('cm.s_br_std')], ['high', t('cm.s_br_high')], ['max', t('cm.s_br_max')]], v => upd(() => { cf.br = v as Cfg['br']; }), 'cs-br')}
            <span class="small muted">{t('cm.s_br_hint', { b: (br / 1e6).toFixed(0), m: (br / 8 / 1e6 * 10).toFixed(0) })}{lim < cf.maxLen ? t('cm.s_br_lim', { t: fmtLen(lim) }) : ''}</span></div>
          {sel(t('cm.s_cam'), cf.facing, [['environment', t('cm.s_back')], ['user', t('cm.s_front')]], v => upd(() => { cf.facing = v; cf.zoom = 0; }, true), 'cs-facing')}
          <ZoomField />
          {sel(t('cm.s_dir'), L.dir === 'both' ? 'both' : 'one', [['both', t('cm.s_both')], ['one', t('cm.s_one')]], v => upd(() => { L.dir = v === 'both' ? 'both' : (L.dir === 'r' ? 'r' : 'l'); C.tw.hist = []; }), 'cs-dir')}
          {rng(t('cm.s_diff'), cf.diff, 10, 70, 2, v => upd(() => { cf.diff = v; }), 'cs-diff')}
          {rng(t('cm.s_area'), cf.area, 0.2, 10, 0.1, v => upd(() => { cf.area = v; }), 'cs-area')}
          {rng(t('cm.s_w'), L.w, 4, 40, 2, v => upd(() => { L.w = v; }), 'cs-w')}
          {sel(t('cm.s_max'), cf.maxLen, [30, 60, 120, 180, 300].map(v => [v, fmtLen(v)]), v => upd(() => { cf.maxLen = +v; }), 'cs-max')}
        </div>
        <div class="row">
          <Button size="small" onClick={() => upd(() => { Object.assign(L, { ax: 0.5, ay: 0.12, bx: 0.5, by: 0.88 }); })}>{t('cm.s_v')}</Button>
          <Button size="small" onClick={() => upd(() => { Object.assign(L, { ax: 0.12, ay: 0.5, bx: 0.88, by: 0.5 }); })}>{t('cm.s_h')}</Button>
          <Button size="small" disabled={L.dir === 'both'} onClick={() => upd(() => { L.dir = L.dir === 'l' ? 'r' : 'l'; C.tw.hist = []; })}>{t('cm.s_flip')}</Button>
        </div>
        <p class="small muted">{t('cm.s_arrow')}</p>
        <p class="small muted">{t('cm.s_water')}</p>
      </div>
    </Sheet>
  );
}

/** Pro testy (e2e): přístup ke stavu. */
(window as unknown as { __supCam?: unknown }).__supCam = { C, upload, finish };
