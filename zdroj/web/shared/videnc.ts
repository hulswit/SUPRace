/**
 * Záznam videa z plátna (2.9.16, jako 0.21.45): MediaRecorder, nebo WebCodecs (H.264) + mp4-muxer (MIT, načte se až při potřebě).
 * Proč: MP4 se dá v přehrávači posouvat, WebM z MediaRecorderu ne (chybí délka a rejstřík). Prohlížeče, které MP4 MediaRecorderem
 * nahrát neumí, ho nahrají přes WebCodecs. Na počítači má WebCodecs přednost (časy snímků zadává aplikace sama).
 */
const MP4 = ['video/mp4;codecs=avc1.42E01E', 'video/mp4;codecs=avc1', 'video/mp4'];
const WEBM = ['video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm'];
// Baseline (bez B-snímků), až pak Main / High
const AVC = ['avc1.42002a', 'avc1.420028', 'avc1.42001f', 'avc1.4d0028', 'avc1.640028'];

export type Cap = { mrMp4: string; mrWebm: string; wc: boolean };
export type Plan = { kind: 'mr' | 'wc'; mime: string };
export type Want = 'auto' | 'mp4' | 'webm';
export interface Rec { kind: 'mr' | 'wc'; mime: string; readonly state: string; start(): void; frame(sec: number): void; stop(): Promise<Blob> }

export function mrFind(list: string[]): string {
  if (typeof MediaRecorder === 'undefined') return '';
  for (const t of list) { try { if (MediaRecorder.isTypeSupported(t)) return t; } catch { /* */ } }
  return '';
}

async function avcFor(w: number, h: number, br: number, fps: number): Promise<string> {
  if (typeof VideoEncoder === 'undefined' || typeof VideoFrame === 'undefined') return '';
  for (const codec of AVC) {
    try { const r = await VideoEncoder.isConfigSupported({ codec, width: w, height: h, bitrate: br, framerate: fps, avc: { format: 'avc' } }); if (r?.supported) return codec; } catch { /* */ }
  }
  return '';
}

let P: Promise<Cap> | null = null;
/** Co prohlížeč umí (stačí jednou – 1280 × 720 jako zkouška). */
export function probe(): Promise<Cap> {
  P ??= (async () => ({ mrMp4: mrFind(MP4), mrWebm: mrFind(WEBM), wc: !!(await avcFor(1280, 720, 3e6, 30)) }))();
  return P;
}

/** Volba způsobu: automaticky MP4 (telefon MediaRecorder, počítač WebCodecs), jinak WebM. */
export function plan(cap: Cap, want: Want, mobile: boolean): Plan | null {
  const wc: Plan | null = cap.wc ? { kind: 'wc', mime: 'video/mp4' } : null;
  const mm: Plan | null = cap.mrMp4 ? { kind: 'mr', mime: cap.mrMp4 } : null;
  const wm: Plan | null = cap.mrWebm ? { kind: 'mr', mime: cap.mrWebm } : null;
  const mp4 = mobile ? [mm, wc] : [wc, mm];
  const order = want === 'webm' ? [wm, ...mp4] : [...mp4, wm];
  return order.find(Boolean) ?? null;
}

export const fmtName = (m: string) => /mp4/.test(m || '') ? 'MP4' : /webm/.test(m || '') ? 'WebM' : '–';

/** Rekordér MediaRecorder: snímky bere z plátna sám (captureStream), frame() jen popostrčí stopu. */
function mrRec(canvas: HTMLCanvasElement, fps: number, bitrate: number, mime: string): Rec {
  const cs = canvas.captureStream(fps), track = cs.getVideoTracks()[0] as MediaStreamTrack & { requestFrame?: () => void };
  const rec = new MediaRecorder(cs, { mimeType: mime, videoBitsPerSecond: bitrate }), chunks: Blob[] = [];
  rec.ondataavailable = e => { if (e.data?.size) chunks.push(e.data); };
  const done = new Promise<Blob>(ok => { rec.onstop = () => ok(new Blob(chunks, { type: mime.split(';')[0] })); });
  return {
    kind: 'mr', mime: mime.split(';')[0],
    get state() { return rec.state; },
    start() { rec.start(1000); },
    frame() { track?.requestFrame?.(); },
    stop() { if (rec.state !== 'inactive') rec.stop(); return done; },
  };
}

/** Rekordér WebCodecs: každý snímek plátna s časem, který zadá volající (s od začátku videa). */
async function wcRec(canvas: HTMLCanvasElement, fps: number, bitrate: number): Promise<Rec> {
  const M = await import('mp4-muxer');
  const w = canvas.width, h = canvas.height;
  if (w % 2 || h % 2) throw new Error('Rozměry videa musí být sudé.');
  const codec = await avcFor(w, h, bitrate, fps);
  if (!codec) throw new Error('Prohlížeč neumí kódovat H.264.');
  const target = new M.ArrayBufferTarget();
  const mux = new M.Muxer({ target, video: { codec: 'avc', width: w, height: h, frameRate: fps }, fastStart: 'in-memory', firstTimestampBehavior: 'offset' });
  let err: unknown = null, state = 'inactive', last = -1, lastKey = -1e9;
  // kodér může snímky přeskládat: části se drží a do MP4 se zapíší až na konci s dekódovacím časem dopočítaným z pořadí
  const out: { chunk: EncodedVideoChunk; meta?: EncodedVideoChunkMetadata }[] = [];
  const enc = new VideoEncoder({ output: (chunk, meta) => { out.push({ chunk, meta }); }, error: e => { err = e; } });
  enc.configure({ codec, width: w, height: h, bitrate, framerate: fps, latencyMode: 'quality', avc: { format: 'avc' } });
  return {
    kind: 'wc', mime: 'video/mp4',
    get state() { return state; },
    start() { state = 'recording'; },
    frame(sec: number) {
      if (state !== 'recording' || err || enc.state !== 'configured') return;
      const ts = Math.max(last + 1, Math.round(sec * 1e6));
      const key = ts - lastKey >= 2e6;   // klíčový snímek každé 2 s (posun ve videu)
      const vf = new VideoFrame(canvas, { timestamp: ts, duration: Math.round(1e6 / fps) });
      try { enc.encode(vf, { keyFrame: key }); last = ts; if (key) lastKey = ts; } catch (e) { err = e; } finally { vf.close(); }
    },
    async stop() {
      if (state === 'inactive') return new Blob([], { type: 'video/mp4' });
      state = 'inactive';
      try { await enc.flush(); } catch (e) { err ??= e; }
      try { enc.close(); } catch { /* */ }
      if (err) throw err;
      const pts = out.map(o => o.chunk.timestamp), sorted = pts.slice().sort((a, b) => a - b);
      let shift = 0; for (let i = 0; i < pts.length; i++) shift = Math.max(shift, sorted[i] - pts[i]);
      out.forEach((o, i) => { const dts = sorted[i] - shift, cto = o.chunk.timestamp - dts; mux.addVideoChunk(o.chunk, o.meta, undefined, cto || undefined); });
      out.length = 0;
      mux.finalize();
      return new Blob([target.buffer], { type: 'video/mp4' });
    },
  };
}

export async function create(o: { canvas: HTMLCanvasElement; fps: number; bitrate: number; want?: Want; mobile: boolean }): Promise<Rec> {
  const cap = await probe(), p = plan(cap, o.want ?? 'auto', o.mobile);
  if (!p) throw new Error('Prohlížeč neumí nahrávat video.');
  if (p.kind === 'wc') {
    try { return await wcRec(o.canvas, o.fps, o.bitrate); }
    catch (e) { const alt = cap.mrMp4 || cap.mrWebm; if (!alt) throw e; return mrRec(o.canvas, o.fps, o.bitrate, alt); }
  }
  return mrRec(o.canvas, o.fps, o.bitrate, p.mime);
}

/**
 * Přepočet videa s překreslením (stažení s časem a čarou): video se přehraje bez zvuku, každý zobrazený snímek se nakreslí
 * na plátno (draw(ctx, w, h, mediaTime)) a zapíše do nového videa. Vrací Blob (MP4, když to prohlížeč umí).
 */
export async function burn(o: { url: string; fps: number; dur: number; draw: (x: CanvasRenderingContext2D, w: number, h: number, t: number) => void; progress?: (p: number) => void }): Promise<Blob> {
  const src = document.createElement('video');
  src.muted = true; src.playsInline = true; src.preload = 'auto'; src.src = o.url;
  try {
    await new Promise((ok, ko) => { src.onloadedmetadata = ok; src.onerror = () => ko(new Error('Video nejde načíst.')); });
    const w = src.videoWidth & ~1, h = src.videoHeight & ~1, cv = document.createElement('canvas'); cv.width = w; cv.height = h;
    const x = cv.getContext('2d', { alpha: false })!, fps = o.fps || 30;
    const rec = await create({ canvas: cv, fps, bitrate: w * h >= 1920 * 1080 ? 10e6 : 5e6, want: 'mp4', mobile: false });
    const len = () => isFinite(src.duration) ? src.duration : Math.max(1, o.dur || 1);
    let lastM = -1;
    const frame = (m: number) => {
      if (m <= lastM) return; lastM = m;
      x.drawImage(src, 0, 0, w, h); o.draw(x, w, h, m); rec.frame(m);
      o.progress?.(Math.min(99, Math.round(m / len() * 100)));
    };
    rec.start();
    let iv: ReturnType<typeof setInterval> | null = null;
    const v = src as HTMLVideoElement & { requestVideoFrameCallback?: (cb: (n: number, md: { mediaTime: number }) => void) => number };
    if (v.requestVideoFrameCallback) { const cb = (_n: number, md: { mediaTime: number }) => { frame(md.mediaTime); if (!src.ended) v.requestVideoFrameCallback!(cb); }; v.requestVideoFrameCallback(cb); }
    else iv = setInterval(() => frame(src.currentTime), 1000 / fps);
    const ended = new Promise(ok => { src.onended = ok; });
    await src.play();
    await ended;
    if (iv) clearInterval(iv);
    return await rec.stop();
  } finally { src.removeAttribute('src'); }
}
