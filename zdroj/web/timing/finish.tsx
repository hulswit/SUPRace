import { useEffect, useRef, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, t } from '../shared/i18n';
import { Button, Sheet } from '../shared/ui';
import { raceId } from './sync';

/**
 * 2.9.69: cílová videa v telefonu – pro rozhodnutí dojezdu rozjížďky (hlavně „K potvrzení“). Nejdřív jen pás foto finiše (malý obrázek,
 * desítky kB): kurzor klepnutím / tažením, přiblížení, průjezdy kamery (červeně) a klepnutí časoměřiče (s číslem). Video se stáhne až
 * na vyžádání (bývá 5–50 MB) a kurzor s ním jde synchronně. Jen prohlížení – značky a návrh pořadí zůstávají v administraci.
 */
type Full = Ret<'camGet'>;
type St = Ret<'camStart'>;
const ZOOMS = [0, 2, 4, 8];
const PFH = 150;

const cs = (ms: number) => { const d = new Date(ms); return [d.getHours(), d.getMinutes(), d.getSeconds()].map(x => String(x).padStart(2, '0')).join(':') + '.' + String(Math.floor(d.getMilliseconds() / 10)).padStart(2, '0'); };
const dur = (ms: number) => { const s = Math.max(0, ms) / 1000, m = Math.floor(s / 60); return m + ':' + (s - m * 60).toFixed(2).padStart(5, '0'); };
const count = (c: Full) => c.pf?.w || c.frames.length || Math.max(1, Math.round((c.ended_at - c.started_at) / 1000 * (c.fps || 30)));
const tOf = (c: Full, i: number) => c.frames.length ? c.started_at + Math.round(c.frames[Math.max(0, Math.min(c.frames.length - 1, i))] * 1000) : c.started_at + Math.round(i / (c.fps || 30) * 1000);
const iOf = (c: Full, ms: number) => {
  if (!c.frames.length) return Math.round((ms - c.started_at) / 1000 * (c.fps || 30));
  let lo = 0, hi = c.frames.length - 1;
  while (lo < hi) { const m = (lo + hi) >> 1; if (c.started_at + c.frames[m] * 1000 < ms) lo = m + 1; else hi = m; }
  return lo;
};
/** Čas ve videu pro snímek i (vt = časy snímků ve videu, jinak podle snímků/s). */
const vtOf = (c: Full, i: number) => c.vt.length === c.frames.length && c.vt.length ? c.vt[Math.max(0, Math.min(c.vt.length - 1, i))] : c.frames.length ? c.frames[Math.max(0, Math.min(c.frames.length - 1, i))] - c.frames[0] : i / (c.fps || 30);
const iOfVt = (c: Full, v: number) => {
  if (c.vt.length === c.frames.length && c.vt.length) { let b = 0; for (let i = 0; i < c.vt.length; i++) if (Math.abs(c.vt[i] - v) < Math.abs(c.vt[b] - v)) b = i; return b; }
  if (c.frames.length) { const x = c.frames[0] + v; let b = 0; for (let i = 0; i < c.frames.length; i++) if (Math.abs(c.frames[i] - x) < Math.abs(c.frames[b] - x)) b = i; return b; }
  return Math.round(v * (c.fps || 30));
};

export function FinishSheet({ startId, title, names, onClose }: { startId: string; title: string; names: Record<string, string>; onClose: () => void }) {
  const [st, setSt] = useState<St | null>(null);
  const [clips, setClips] = useState<Full[] | null>(null);
  const [err, setErr] = useState('');
  const [sel, setSel] = useState(0);
  useEffect(() => {
    let off = false;
    (async () => {
      let s: St;
      try { s = await call('camStart', { race_id: raceId.value, start_id: startId }); }
      catch (e) { if (!off) { if ((e as { code?: string }).code === 'NOT_FOUND') { setSt({ clips: [], at: null, taps: [], label: '', man: false }); setClips([]); } else setErr(e instanceof Error ? e.message : String(e)); } return; }
      if (off) return;
      setSt(s);
      const out: Full[] = [];
      for (const id of s.clips) { try { out.push(await call('camGet', { race_id: raceId.value, id })); } catch { /* smazané video */ } }
      // pás foto finiše dopředu (nejpřesnější), pak podle času
      out.sort((a, b) => Number(!!b.pf) - Number(!!a.pf) || a.started_at - b.started_at);
      if (!off) setClips(out);
    })();
    return () => { off = true; };
  }, [startId]);
  const c = clips?.[sel];
  return (
    <Sheet title={'🎬 ' + title} onClose={onClose} wide actions={<Button onClick={onClose} id="ff-close">{t('ff.close')}</Button>}>
      <div class="stack ff" id="ff">
        {err && <div class="banner bad small">{err}</div>}
        {!err && !clips && <p class="muted">{t('ff.loading')}</p>}
        {clips && !clips.length && <p class="muted" id="ff-none">{t('ff.none')}</p>}
        {clips && clips.length > 1 && <div class="chips" id="ff-clips">{clips.map((x, i) => <button type="button" class={'chip' + (i === sel ? ' on' : '')} onClick={() => setSel(i)} data-ffc={i}>
          {x.pf ? '📷' : '🎬'} {cs(x.started_at).slice(0, 8)}</button>)}</div>}
        {c && st && <ClipView key={c.id} c={c} st={st} names={names} />}
      </div>
    </Sheet>
  );
}

function ClipView({ c, st, names }: { c: Full; st: St; names: Record<string, string> }) {
  const N = count(c);
  const first = c.events.length ? iOf(c, c.events[0]) : st.taps.length ? iOf(c, Math.min(...st.taps.map(x => x.t))) : 0;
  const [idx, setIdx] = useState(Math.max(0, Math.min(N - 1, first)));
  const [zoom, setZoom] = useState(0);
  const [colW, setColW] = useState(1);
  const [vid, setVid] = useState(false);
  const [playing, setPlaying] = useState(false);
  // 2.9.73: pás na celou výšku obrazovky (⛶), volitelně otočený na šířku (↻) – i při zamčeném otáčení telefonu
  const [full, setFull] = useState(false);
  const [rot, setRot] = useState(false);
  const [H, setH] = useState(PFH);
  const sc = useRef<HTMLDivElement>(null);
  const v = useRef<HTMLVideoElement>(null);
  const fromVideo = useRef(false);
  const W = c.pf?.w ?? 0;
  useEffect(() => {
    const lay = () => { const avail = Math.max(200, (sc.current?.clientWidth ?? 340) - 2); setColW(zoom || Math.min(8, avail / Math.max(1, W))); };
    lay(); window.addEventListener('resize', lay); return () => window.removeEventListener('resize', lay);
  }, [zoom, W, full, rot]);
  useEffect(() => {   // výška pásu = výška místa pro pás
    if (!full) { setH(PFH); return; }
    const el = sc.current; if (!el) return;
    const fit = () => setH(Math.max(PFH, el.clientHeight - 2));
    fit(); const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(fit) : null; ro?.observe(el);
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); setFull(false); } };
    window.addEventListener('keydown', esc, true);
    return () => { ro?.disconnect(); window.removeEventListener('keydown', esc, true); };
  }, [full, rot]);
  useEffect(() => {   // kurzor ve viditelné části pásu
    const el = sc.current; if (!el) return;
    const x = idx * colW;
    if (x < el.scrollLeft || x > el.scrollLeft + el.clientWidth - 10) el.scrollLeft = Math.max(0, x - el.clientWidth / 2);
  }, [idx, colW]);
  useEffect(() => {   // kurzor → video (ne když ho posouvá samo video)
    if (fromVideo.current) { fromVideo.current = false; return; }
    const el = v.current; if (!el || playing) return;
    const tt = vtOf(c, idx); if (Number.isFinite(tt) && Math.abs(el.currentTime - tt) > 0.001) el.currentTime = Math.max(0, tt);
  }, [idx, vid]);
  const go = (i: number) => setIdx(Math.max(0, Math.min(N - 1, i)));
  const drag = useRef(false);
  // otočený pohled (rotate 90°): osa pásu míří na obrazovce dolů
  const at = (e: PointerEvent, el: HTMLElement) => { const r = el.getBoundingClientRect(); return Math.floor((full && rot ? e.clientY - r.top : e.clientX - r.left) / colW); };
  const zooms = <span class="seg">{ZOOMS.map(z => <button type="button" class={z === zoom ? 'on' : ''} onClick={() => setZoom(z)} data-ffz={z}>{z ? z + '×' : t('ff.whole')}</button>)}</span>;
  const ms = tOf(c, idx);
  const bib = (id: string) => (names[id] ?? '?').split(' ')[0];
  const taps = st.taps.filter(x => x.t >= c.started_at - 500 && x.t <= c.ended_at + 500);
  const mb = c.size ? Math.max(0.1, c.size / 1048576).toFixed(1) : '';
  const toggle = () => { const el = v.current; if (!el) return; if (el.paused) { el.playbackRate = 0.25; void el.play(); setPlaying(true); } else { el.pause(); setPlaying(false); } };
  return (
    <div class="stack">
      <div class={'stack ff-box' + (full ? ' ff-full' : '') + (full && rot ? ' ff-rot' : '')} id="ff-box">
      <div class="row ff-info"><b class="mono" id="ff-time">{cs(ms)}</b>{st.at !== null && <span class="mono muted" id="ff-dur" title={t('ff.from_start')}>⏱ {dur(ms - st.at)}</span>}
        <span class="grow" /><small class="muted">{c.fps ? t('ff.fps', { n: c.fps }) : ''}</small>
        {full && c.pf && <>{zooms}<button type="button" class={'btn small' + (rot ? ' on' : '')} id="ff-rot" aria-pressed={rot} title={t('ff.rot')} onClick={() => setRot(!rot)}>↻</button>
          <button type="button" class="btn small" id="ff-unfull" aria-label={t('ff.unfull')} onClick={() => setFull(false)}>✕</button></>}</div>
      {c.pf ? <>
        {!full && <div class="row ff-bar"><b class="small">📷 {t('ff.strip')}</b><span class="grow" />{zooms}
          <button type="button" class="btn small" id="ff-full" title={t('ff.full')} aria-label={t('ff.full')} onClick={() => setFull(true)}>⛶</button></div>}
        <div class="ff-sc" ref={sc}>
          <div class="ff-in" id="ff-in" style={{ width: Math.max(1, W * colW) + 'px' }}
            onPointerDown={e => { drag.current = true; (e.currentTarget as HTMLElement).setPointerCapture?.(e.pointerId); go(at(e, e.currentTarget as HTMLElement)); }}
            onPointerMove={e => { if (drag.current) go(at(e, e.currentTarget as HTMLElement)); }} onPointerUp={() => { drag.current = false; }} onPointerCancel={() => { drag.current = false; }}>
            <img src={c.pf.url} alt={t('ff.strip')} draggable={false} class={colW >= 2 ? 'px' : ''} style={{ width: W * colW + 'px', height: H + 'px' }} id="ff-img" />
            {c.events.map((x, k) => <i class="ff-ev" style={{ left: (iOf(c, x) * colW).toFixed(1) + 'px' }} title={cs(x)}><span>{k + 1}</span></i>)}
            {taps.map(x => <i class="ff-tap" style={{ left: (iOf(c, x.t) * colW).toFixed(1) + 'px' }} title={names[x.id] ?? ''}><span>{bib(x.id)}</span></i>)}
            <i class="ff-cur" style={{ left: (idx * colW + colW / 2).toFixed(1) + 'px' }} />
          </div>
        </div>
        {!full && <p class="small muted" style={{ margin: 0 }}>{t('ff.legend')}</p>}
      </> : <p class="small muted" style={{ margin: 0 }} id="ff-nostrip">{t('ff.no_strip')}</p>}
      <input type="range" class="ff-range" min={0} max={N - 1} value={idx} aria-label={t('ff.frame')} onInput={e => go(+(e.target as HTMLInputElement).value)} />
      <div class="row ff-nav">
        <Button size="small" onClick={() => go(idx - 10)} aria-label="-10">⏪</Button>
        <Button size="small" onClick={() => go(idx - 1)} id="ff-prev" aria-label={t('ff.prev')}>◀</Button>
        <span class="grow small muted mono">{idx + 1} / {N}</span>
        <Button size="small" onClick={() => go(idx + 1)} id="ff-next" aria-label={t('ff.next')}>▶</Button>
        <Button size="small" onClick={() => go(idx + 10)} aria-label="+10">⏩</Button>
      </div>
      </div>
      {c.url ? (vid
        ? <div class="ff-vid"><video ref={v} src={c.url} playsInline muted preload="auto" id="ff-video"
            onLoadedMetadata={() => { const el = v.current; if (el) el.currentTime = Math.max(0, vtOf(c, idx)); }}
            onTimeUpdate={() => { const el = v.current; if (el && !el.paused) { fromVideo.current = true; setIdx(Math.max(0, Math.min(N - 1, iOfVt(c, el.currentTime)))); } }}
            onEnded={() => setPlaying(false)} />
            <div class="row"><Button size="small" onClick={toggle} id="ff-play">{playing ? '⏸' : '▶ 0,25×'}</Button><span class="small muted grow">{t('ff.vid_hint')}</span></div></div>
        : <Button onClick={() => setVid(true)} id="ff-loadvid">🎬 {t('ff.load', { mb })}</Button>)
        : <p class="small muted" style={{ margin: 0 }}>{t('ff.no_video')}</p>}
    </div>
  );
}

addTexts({
  'ff.close': 'Zavřít', 'ff.loading': 'Načítám videa z cíle…', 'ff.none': 'K této rozjížďce zatím není video z cíle ani foto finiš (kamera v cíli, aplikace SUP Fotofiniš, nebo spárování v administraci).',
  'ff.strip': 'Foto finiš', 'ff.whole': 'Celý', 'ff.fps': '{n} sn./s', 'ff.from_start': 'čas od startu rozjížďky',
  'ff.legend': 'Klepnutím nebo tažením v pásu posunete kurzor (žlutě). Červeně průjezdy kamery, modře klepnutí časoměřiče s číslem.',
  'ff.no_strip': 'Video nemá pás foto finiše (vytvoří se v administraci) – posouvejte posuvníkem.', 'ff.frame': 'Snímek', 'ff.prev': 'Předchozí snímek', 'ff.next': 'Další snímek',
  'ff.full': 'Pás na celou výšku', 'ff.unfull': 'Zpět', 'ff.rot': 'Otočit na šířku',
  'ff.load': 'Načíst video ({mb} MB)', 'ff.vid_hint': 'Video jde s kurzorem; přehrávání zpomaleně.', 'ff.no_video': 'Video zůstalo v telefonu s aplikací – je jen pás foto finiše (v aplikaci ho jde nahrát: ⬆ Nahrát video).',
}, {
  'ff.close': 'Close', 'ff.loading': 'Loading finish videos…', 'ff.none': 'There is no finish video or photo finish for this heat yet (finish camera, SUP Photo finish app, or pairing in the administration).',
  'ff.strip': 'Photo finish', 'ff.whole': 'Whole', 'ff.fps': '{n} fps', 'ff.from_start': 'time from the heat start',
  'ff.legend': 'Tap or drag in the strip to move the cursor (yellow). Red = camera crossings, blue = timekeeper taps with bib.',
  'ff.no_strip': 'The video has no photo finish strip (it is made in the administration) – use the slider.', 'ff.frame': 'Frame', 'ff.prev': 'Previous frame', 'ff.next': 'Next frame',
  'ff.full': 'Full-height strip', 'ff.unfull': 'Back', 'ff.rot': 'Rotate to landscape',
  'ff.load': 'Load video ({mb} MB)', 'ff.vid_hint': 'The video follows the cursor; plays in slow motion.', 'ff.no_video': 'The video stayed in the app phone – only the photo finish strip is here (the app can upload it: ⬆ Upload video).',
});
