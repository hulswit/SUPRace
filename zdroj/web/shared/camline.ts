/**
 * Cílová čára kamery v cíli (2.9.16): stejná kresba v telefonu (pohled 📹 Kamera) i v přehrávači administrace.
 * Souřadnice A, B jsou poměrné (0–1) k obrazu, w = šířka pásma čáry v bodech obrazu analýzy (160 × 120), dir = směr průjezdu
 * (both | l = ve směru normály A→B | r = opačně).
 */
export type CamLine = { ax: number; ay: number; bx: number; by: number; w: number; dir: string };

export function drawCamLine(ctx: CanvasRenderingContext2D, w: number, h: number, L: CamLine, o: { handles?: boolean; flash?: boolean; aw?: number } = {}) {
  const ax = L.ax * w, ay = L.ay * h, bx = L.bx * w, by = L.by * h, aw = o.aw ?? 160;
  ctx.save();
  ctx.lineCap = 'round';
  ctx.beginPath(); ctx.moveTo(ax, ay); ctx.lineTo(bx, by);
  ctx.lineWidth = Math.max(8, L.w * (w / aw)); ctx.strokeStyle = o.flash ? 'rgba(239,68,68,.3)' : 'rgba(6,182,212,.18)'; ctx.stroke();
  ctx.beginPath(); ctx.moveTo(ax, ay); ctx.lineTo(bx, by);
  ctx.lineWidth = o.flash ? 5 : 3; ctx.strokeStyle = o.flash ? '#ef4444' : '#06b6d4'; ctx.stroke();
  // šipka = počítaný směr průjezdu (oba směry = dvě šipky)
  const len = Math.hypot(bx - ax, by - ay) || 1, nx = -(by - ay) / len, ny = (bx - ax) / len, mx = (ax + bx) / 2, my = (ay + by) / 2, al = Math.max(28, Math.min(w, h) * 0.09);
  const arrow = (sx: number) => {
    const tx = mx + nx * al * sx, ty = my + ny * al * sx, an = Math.atan2(ty - my, tx - mx), hl = al * 0.4;
    ctx.beginPath(); ctx.moveTo(mx - nx * al * sx * 0.6, my - ny * al * sx * 0.6); ctx.lineTo(tx, ty); ctx.lineWidth = 4; ctx.strokeStyle = '#22c55e'; ctx.stroke();
    ctx.beginPath(); ctx.moveTo(tx, ty); ctx.lineTo(tx - hl * Math.cos(an - 0.5), ty - hl * Math.sin(an - 0.5)); ctx.lineTo(tx - hl * Math.cos(an + 0.5), ty - hl * Math.sin(an + 0.5)); ctx.closePath(); ctx.fillStyle = '#22c55e'; ctx.fill();
  };
  if (L.dir === 'l' || L.dir === 'both') arrow(1);
  if (L.dir === 'r' || L.dir === 'both') arrow(-1);
  if (o.handles) for (const [x, y, t] of [[ax, ay, 'A'], [bx, by, 'B']] as [number, number, string][]) {
    ctx.beginPath(); ctx.arc(x, y, Math.max(14, w / 40), 0, 7); ctx.fillStyle = '#0f172a'; ctx.fill(); ctx.lineWidth = 3; ctx.strokeStyle = '#22d3ee'; ctx.stroke();
    ctx.fillStyle = '#fff'; ctx.font = `bold ${Math.max(14, w / 50)}px sans-serif`; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText(t, x, y);
  }
  ctx.restore();
}

const pad = (n: number, l = 2) => String(n).padStart(l, '0');
/** Čas dne s setinami (ms → „10:15:03.27“). */
export const clockCs = (ms: number) => { const d = new Date(ms); return `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}.${pad(Math.floor((ms % 1000) / 10))}`; };

/**
 * Serverový čas (ms) snímku v čase videa t (s): podle pozic snímků ve videu (vt) a jejich časů (frames, s od začátku klipu).
 * Bez vt se bere poměrně (frames rovnoměrně přes délku videa).
 */
type TC = { started_at: number; frames: number[]; vt: number[]; ext?: { slow?: number } | null };
/** 2.9.24: zpomalení videa z externí kamery (zpomalený záznam uložený pomaleji) – 1 = skutečná rychlost. */
export const slowOf = (c: { ext?: { slow?: number } | null }) => Math.max(1, c.ext?.slow ?? 1);
export function clipTimeAt(c: TC, t: number, dur?: number): number {
  const f = c.frames, vt = c.vt.length === f.length && f.length ? c.vt : null;
  if (!f.length) return c.started_at + t * 1000 / slowOf(c);
  let i: number;
  if (vt) { i = 0; while (i + 1 < vt.length && vt[i + 1] <= t + 0.0005) i++; }
  else i = Math.max(0, Math.min(f.length - 1, Math.round(t / Math.max(0.001, dur ?? f[f.length - 1]) * (f.length - 1))));
  return c.started_at + Math.round(f[i] * 1000);
}

/** Čas ve videu (s) pro serverový čas ms (nejbližší snímek). */
export function clipPosOf(c: TC, ms: number): number {
  const f = c.frames, vt = c.vt.length === f.length && f.length ? c.vt : null;
  const rel = (ms - c.started_at) / 1000;
  if (!f.length) return Math.max(0, rel * slowOf(c));
  let best = 0;
  for (let i = 0; i < f.length; i++) if (Math.abs(f[i] - rel) < Math.abs(f[best] - rel)) best = i;
  return vt ? vt[best] : f[best];
}

/** Sloupce → obrázek (šířka = počet snímků, výška = délka čáry; nahoře bod A). */
export async function stripBlob(cols: Uint8ClampedArray[], n: number): Promise<Blob | null> {
  if (cols.length < 2) return null;
  const W = cols.length, cv = document.createElement('canvas'); cv.width = W; cv.height = n;
  const x = cv.getContext('2d')!, img = x.createImageData(W, n), d = img.data;
  for (let j = 0; j < W; j++) { const col = cols[j]; for (let i = 0; i < n; i++) { const o = (i * W + j) * 4, q = i * 4; d[o] = col[q]; d[o + 1] = col[q + 1]; d[o + 2] = col[q + 2]; d[o + 3] = 255; } }
  x.putImageData(img, 0, 0);
  const enc = (tp: string, q = 0.9) => new Promise<Blob | null>(ok => cv.toBlob(b => ok(b), tp, q));
  let b = await enc('image/webp');
  if (!b || b.type !== 'image/webp') b = await enc('image/jpeg');
  if (b && b.size > 2800 * 1024) b = await enc('image/jpeg', 0.6);   // server přijme nejvýš ~2,8 MB
  return b && b.size <= 2800 * 1024 ? b : null;
}


/**
 * Pás foto finiše z videa (videa bez pásu): video se přehraje bez zvuku a z každého zobrazeného snímku se vezme řada bodů na cílové čáře.
 * idxOf(mediaTime) = index snímku (sloupce); W = počet sloupců. Chybějící sloupce (přeskočené snímky) se doplní sousedním.
 */
export async function stripFromVideo(url: string, L: CamLine, W: number, idxOf: (t: number) => number, onp?: (p: number) => void, vfps = 30): Promise<Blob> {
  const v = document.createElement('video'); v.muted = true; v.playsInline = true; v.preload = 'auto'; v.src = url;
  // 2.9.24: snímky se čtou při přehrávání (requestVideoFrameCallback ~ obnovovací frekvence displeje) – video s víc než ~50 snímky/s
  // se přehrává zpomaleně, aby se nevynechal žádný snímek (120 snímků/s → 0,4×, 240 → 0,2×)
  const rate = Math.min(1, 50 / Math.max(1, vfps));
  try {
    await new Promise((ok, ko) => { v.onloadeddata = ok; v.onerror = () => ko(new Error('Video nejde načíst.')); });
    const w = v.videoWidth, h = v.videoHeight, ax = L.ax * w, ay = L.ay * h, bx = L.bx * w, by = L.by * h, len = Math.hypot(bx - ax, by - ay);
    if (len < 16) throw new Error('Cílová čára je příliš krátká.');
    const n = Math.max(32, Math.min(720, Math.round(len)));
    const cv = document.createElement('canvas'); cv.width = n; cv.height = 1;
    const x = cv.getContext('2d', { willReadFrequently: true })!, sc = n / len, co = (bx - ax) / len, si = (by - ay) / len;
    const m: [number, number, number, number, number, number] = [sc * co, -sc * si, sc * si, sc * co, -sc * (co * ax + si * ay), sc * (si * ax - co * ay) + 0.5];
    const cols: (Uint8ClampedArray | null)[] = new Array(W).fill(null);
    const grab = (mt: number) => {
      const i = idxOf(mt); if (i < 0 || i >= W) return;
      x.setTransform(1, 0, 0, 1, 0, 0); x.clearRect(0, 0, n, 1); x.setTransform(...m); x.drawImage(v, 0, 0);
      cols[i] = x.getImageData(0, 0, n, 1).data;
    };
    const dur = isFinite(v.duration) && v.duration > 0 ? v.duration : 1;
    const vv = v as HTMLVideoElement & { requestVideoFrameCallback?: (cb: (n: number, md: { mediaTime: number }) => void) => number };
    await new Promise<void>((ok, ko) => {
      let iv = 0;
      if (vv.requestVideoFrameCallback) { const cb = (_n: number, md: { mediaTime: number }) => { grab(md.mediaTime); onp?.(Math.min(99, Math.round(md.mediaTime / dur * 100))); if (!v.ended) vv.requestVideoFrameCallback!(cb); }; vv.requestVideoFrameCallback(cb); }
      else iv = window.setInterval(() => { grab(v.currentTime); onp?.(Math.min(99, Math.round(v.currentTime / dur * 100))); }, 15);
      v.onended = () => { if (iv) clearInterval(iv); setTimeout(ok, 50); };
      v.playbackRate = rate;
      v.play().catch(ko);
    });
    let last = cols.find(Boolean);
    if (!last) throw new Error('Z videa se nepodařilo přečíst snímky.');
    for (let i = 0; i < W; i++) { if (cols[i]) last = cols[i]; else cols[i] = last!; }
    const b = await stripBlob(cols as Uint8ClampedArray[], n);
    if (!b) throw new Error('Pás foto finiše se nepodařilo vytvořit.');
    return b;
  } finally { v.removeAttribute('src'); }
}

/**
 * Průjezdy v pásu foto finiše (jako 0.21.56): pozadí = medián barvy každého řádku přes celý pás (voda, břeh), popředí = body, které se
 * od něj výrazně liší. Souvislé oblasti popředí → průjezd; čas = první sloupec oblasti (špička, která čáru protla první).
 * Dvě prkna vedle sebe (různé řádky) jsou dva průjezdy. Vrací sloupce průjezdů vzestupně.
 */
export function stripCrossings(img: HTMLImageElement, fps: number): number[] {
  const W = img.naturalWidth || img.width, Hn = img.naturalHeight || img.height, f = Math.max(1, Math.ceil(Hn / 180)), Hr = Math.max(1, Math.floor(Hn / f));
  const cv = document.createElement('canvas'); cv.width = W; cv.height = Hr;
  const x = cv.getContext('2d', { willReadFrequently: true })!; x.drawImage(img, 0, 0, W, Hr);
  const d = x.getImageData(0, 0, W, Hr).data;
  const med = new Float32Array(Hr * 3), tmp = new Float32Array(W);
  for (let y = 0; y < Hr; y++) for (let ch = 0; ch < 3; ch++) {
    for (let i = 0; i < W; i++) tmp[i] = d[(y * W + i) * 4 + ch];
    const so = tmp.slice().sort(); med[y * 3 + ch] = so[W >> 1];
  }
  const fg = new Uint8Array(W * Hr);
  for (let y = 0; y < Hr; y++) for (let i = 0; i < W; i++) {
    const o = (y * W + i) * 4, dd = Math.abs(d[o] - med[y * 3]) + Math.abs(d[o + 1] - med[y * 3 + 1]) + Math.abs(d[o + 2] - med[y * 3 + 2]);
    if (dd > 80) fg[y * W + i] = 1;
  }
  type Cmp = { x0: number; x1: number; y0: number; y1: number; n: number };
  const lab = new Int32Array(W * Hr), comps: Cmp[] = [], st: number[] = [];
  for (let p0 = 0; p0 < fg.length; p0++) {
    if (!fg[p0] || lab[p0]) continue;
    const cmp: Cmp = { x0: W, x1: 0, y0: Hr, y1: 0, n: 0 }; const id = comps.length + 1; lab[p0] = id; st.push(p0);
    while (st.length) {
      const p = st.pop()!, i = p % W, y = (p - i) / W; cmp.n++;
      if (i < cmp.x0) cmp.x0 = i; if (i > cmp.x1) cmp.x1 = i; if (y < cmp.y0) cmp.y0 = y; if (y > cmp.y1) cmp.y1 = y;
      if (i > 0 && fg[p - 1] && !lab[p - 1]) { lab[p - 1] = id; st.push(p - 1); }
      if (i < W - 1 && fg[p + 1] && !lab[p + 1]) { lab[p + 1] = id; st.push(p + 1); }
      if (y > 0 && fg[p - W] && !lab[p - W]) { lab[p - W] = id; st.push(p - W); }
      if (y < Hr - 1 && fg[p + W] && !lab[p + W]) { lab[p + W] = id; st.push(p + W); }
    }
    comps.push(cmp);
  }
  const minW = Math.max(2, Math.round(fps * 0.1)), minN = Math.max(6, Math.round(minW * Hr * 0.02));
  const cs = comps.filter(k => k.n >= minN && k.x1 - k.x0 + 1 >= minW && k.x1 - k.x0 < W * 0.6);   // drobné odlesky a celý pás (pohnutá kamera) pryč
  cs.sort((a, b) => a.x0 - b.x0);
  const out: Cmp[] = [];
  for (const k of cs) {   // části jednoho závodníka (prkno, tělo, pádlo) → jedna oblast
    const m = out.find(o => k.x0 <= o.x1 && k.x1 >= o.x0 && k.y0 <= o.y1 + 6 && k.y1 >= o.y0 - 6);
    if (m) { m.x0 = Math.min(m.x0, k.x0); m.x1 = Math.max(m.x1, k.x1); m.y0 = Math.min(m.y0, k.y0); m.y1 = Math.max(m.y1, k.y1); }
    else out.push({ ...k });
  }
  return out.map(o => o.x0).sort((a, b) => a - b);
}

export type Mark = { t: number; id: string; clip: number; src?: 'cam' | 'tap' | 'ff'; close?: boolean };

/**
 * Spojení klepnutí časoměřiče (kdo, v jakém pořadí; t v ms) s průjezdy kamery (kdy, ms): zpoždění klepnutí = medián rozdílu klepnutí − nejbližší
 * průjezd před ním, pak párování se zachováním pořadí (vynechaný průjezd = vlna, odlesk; vynechané klepnutí = kamera průjezd nenašla).
 */
export function alignTaps(taps: { id: string; t: number }[], cands: number[], closeGap = 1000): { marks: Omit<Mark, 'clip'>[]; delay: number } {
  const near = taps.map(tp => { const b = cands.filter(c => tp.t - c > -300 && tp.t - c < 2500).sort((a, b2) => Math.abs(tp.t - 400 - a) - Math.abs(tp.t - 400 - b2))[0]; return b === undefined ? null : tp.t - b; })
    .filter((x): x is number => x !== null).sort((a, b) => a - b);
  const dly = near.length ? near[near.length >> 1] : 400;
  const n = taps.length, m = cands.length, INF = 1e15;
  const dp = Array.from({ length: n + 1 }, () => new Float64Array(m + 1).fill(INF)), bk = Array.from({ length: n + 1 }, () => new Int8Array(m + 1));
  dp[0][0] = 0;
  for (let i = 0; i <= n; i++) for (let j = 0; j <= m; j++) {
    const v = dp[i][j]; if (v >= INF) continue;
    if (i < n && j < m) { const e = Math.abs(taps[i].t - dly - cands[j]) / 1000; if (e < 1.5 && v + e < dp[i + 1][j + 1]) { dp[i + 1][j + 1] = v + e; bk[i + 1][j + 1] = 1; } }
    if (i < n && v + 1.0 < dp[i + 1][j]) { dp[i + 1][j] = v + 1.0; bk[i + 1][j] = 2; }
    if (j < m && v + 0.35 < dp[i][j + 1]) { dp[i][j + 1] = v + 0.35; bk[i][j + 1] = 3; }
  }
  const marks: Omit<Mark, 'clip'>[] = []; let i = n, j = m;
  while (i > 0 || j > 0) {
    const b = bk[i][j];
    if (b === 1) { marks.push({ t: cands[j - 1], id: taps[i - 1].id, src: 'cam' }); i--; j--; }
    else if (b === 2) { marks.push({ t: taps[i - 1].t - dly, id: taps[i - 1].id, src: 'tap' }); i--; }
    else { const t = cands[j - 1]; if (n && t > taps[0].t - dly - 1500 && t < taps[n - 1].t + 1500) marks.push({ t, id: '', src: 'cam' }); j--; }
  }
  const closeIds = new Set<string>();   // těsný dojezd podle klepnutí – pořadí ověřit v pásu
  taps.forEach((tp, k) => { if (k && tp.t - taps[k - 1].t < closeGap) { closeIds.add(tp.id); closeIds.add(taps[k - 1].id); } });
  for (const mk of marks) if (mk.id && closeIds.has(mk.id)) mk.close = true;
  return { marks: marks.sort((a, b) => a.t - b.t), delay: dly };
}
