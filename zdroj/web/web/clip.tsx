import { useEffect, useRef, useState } from 'preact/hooks';
import { clipTimeAt } from '../shared/camline';
import { addTexts, t } from '../shared/i18n';
import { Button, toastErr } from '../shared/ui';
import { burn } from '../shared/videnc';
import { PubTop } from './top';

/**
 * Video z cíle pro závodníka (2.9.18, jako 0.21.43–0.21.44): zaznam.php. Přes čisté video je dole vždy štítek s číslem, jménem, klubem
 * a státem a vpravo čas na trati (od startu vlny, bez penalizace – oficiální je výsledková listina). ▶ / ⏸, posuvník, stažení čistého
 * videa nebo videa se štítkem (přepočet v prohlížeči).
 */
addTexts({
  'zz.title': 'Video z cíle', 'zz.none': 'Video není k dispozici – odkaz je neplatný, video bylo smazáno, nebo už k dojezdu nepatří.', 'zz.back': '← Výsledky závodu',
  'zz.note': 'Čas na trati je od startu vlny, bez penalizací – oficiální je výsledková listina.', 'zz.dl': '⬇ Stáhnout', 'zz.dl_label': '⬇ Se jménem a časem',
  'zz.burning': 'Připravuji… {p} %', 'zz.fin': 'čas na trati', 'zz.load': 'Načítám video…',
}, {
  'zz.title': 'Finish video', 'zz.none': 'The video is not available – the link is invalid, the video was deleted or no longer belongs to the finish.', 'zz.back': '← Race results',
  'zz.note': 'Course time is from the wave start, without penalties – the official result is the result list.', 'zz.dl': '⬇ Download', 'zz.dl_label': '⬇ With name and time',
  'zz.burning': 'Preparing… {p} %', 'zz.fin': 'course time', 'zz.load': 'Loading video…',
});

export type ClipBoot = { src: string; dl: string; clip: { started_at: number; ended_at: number; fps: number; frames: number[]; vt: number[]; trig_at: number | null; ext?: { slow: number } | null };
  racer: { bib: number | null; name: string; club: string; nat: string; cat: string; disc: string }; start: number; fin: number; race: { name: string; slug: string; date: string } } | null;

const course = (ms: number) => { const s = Math.max(0, ms) / 1000, h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60;
  return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + x.toFixed(2).padStart(5, '0'); };

/** Štítek závodníka a čas na trati přes snímek videa (w × h). */
function label(x: CanvasRenderingContext2D, w: number, h: number, b: NonNullable<ClipBoot>, ms: number) {
  const fs = Math.max(14, Math.round(Math.min(w, h) / 24)), pad = fs * 0.6, hh = fs * 2.2, y = h - hh - pad;
  const left = [b.racer.bib !== null ? String(b.racer.bib) : '', b.racer.name].filter(Boolean).join('  '), sub = [b.racer.club, b.racer.nat].filter(Boolean).join(' · ');
  const tm = course(ms - b.start);
  x.save();
  x.fillStyle = 'rgba(15,23,42,.78)'; x.fillRect(pad, y, w - pad * 2, hh);
  x.textBaseline = 'middle'; x.fillStyle = '#fff';
  x.font = `bold ${fs}px sans-serif`; x.textAlign = 'left'; x.fillText(left, pad * 2, y + hh * 0.36, w * 0.62);
  x.font = `${Math.round(fs * 0.7)}px sans-serif`; x.fillStyle = '#cbd5e1'; x.fillText(sub, pad * 2, y + hh * 0.76, w * 0.62);
  x.font = `bold ${Math.round(fs * 1.1)}px monospace`; x.fillStyle = '#facc15'; x.textAlign = 'right'; x.fillText(tm, w - pad * 2, y + hh / 2);
  x.restore();
}

export function ClipPage({ b }: { b: ClipBoot }) {
  const v = useRef<HTMLVideoElement>(null), cv = useRef<HTMLCanvasElement>(null);
  const [pos, setPos] = useState(0);
  const [dur, setDur] = useState(0);
  const [playing, setPlaying] = useState(false);
  const [busy, setBusy] = useState<number | null>(null);
  const expLen = b ? (b.clip.vt.length ? b.clip.vt[b.clip.vt.length - 1] + 1 / (b.clip.fps || 30) : (b.clip.ended_at - b.clip.started_at) / 1000 * Math.max(1, b.clip.ext?.slow ?? 1)) : 0;
  useEffect(() => {
    const el = v.current; if (!el || !b) return;
    const paint = () => {
      const o = cv.current; if (!o) return;
      const r = el.getBoundingClientRect(), vw = el.videoWidth, vh = el.videoHeight; if (!vw || !r.width) return;
      const sc = Math.min(r.width / vw, r.height / vh), dw = vw * sc, dh = vh * sc, dpr = window.devicePixelRatio || 1;
      o.style.left = (el.offsetLeft + (r.width - dw) / 2) + 'px'; o.style.top = (el.offsetTop + (r.height - dh) / 2) + 'px'; o.style.width = dw + 'px'; o.style.height = dh + 'px';
      o.width = Math.round(dw * dpr); o.height = Math.round(dh * dpr);
      const x = o.getContext('2d')!; x.clearRect(0, 0, o.width, o.height);
      label(x, o.width, o.height, b, clipTimeAt(b.clip, el.currentTime, expLen));
      setPos(el.currentTime);
    };
    const meta = () => { setDur(Math.max(isFinite(el.duration) ? el.duration : 0, expLen)); el.currentTime = Math.max(0, (b.fin - b.clip.started_at) / 1000 - 2); paint(); };
    el.addEventListener('timeupdate', paint); el.addEventListener('seeked', paint); el.addEventListener('loadedmetadata', meta);
    el.addEventListener('play', () => setPlaying(true)); el.addEventListener('pause', () => setPlaying(false));
    window.addEventListener('resize', paint);
    const vv = el as HTMLVideoElement & { requestVideoFrameCallback?: (cb: () => void) => number };
    let alive = true;
    if (vv.requestVideoFrameCallback) { const cb = () => { paint(); if (alive) vv.requestVideoFrameCallback!(cb); }; vv.requestVideoFrameCallback(cb); }
    if (el.readyState >= 1) meta();
    return () => { alive = false; window.removeEventListener('resize', paint); };
  }, []);
  if (!b) return <><PubTop /><main class="wrap stack acct"><div class="card"><h2>{t('zz.title')}</h2><p class="muted" id="zz-none">{t('zz.none')}</p></div></main></>;
  const dl = async () => {
    setBusy(0);
    try {
      const blob = await burn({ url: b.src, fps: (b.clip.fps || 30) / Math.max(1, b.clip.ext?.slow ?? 1), dur: expLen, draw: (x, w, h, mt) => label(x, w, h, b, clipTimeAt(b.clip, mt, expLen)), progress: setBusy });
      const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = `video-${b.racer.bib ?? ''}-${b.racer.name.replace(/\s+/g, '-')}.${blob.type.includes('webm') ? 'webm' : 'mp4'}`;
      document.body.appendChild(a); a.click(); setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 5000);
    } catch (e) { toastErr(e); }
    setBusy(null);
  };
  return (
    <>
      <PubTop />
      <main class="wrap stack acct" id="zz">
        <div class="card stack zz-card">
          <div class="row"><h2 class="grow" style={{ margin: 0 }}>🎬 {b.racer.name}</h2><a class="small" href={'zavod.php?z=' + encodeURIComponent(b.race.slug) + '&tab=res'}>{t('zz.back')}</a></div>
          <p class="muted" style={{ margin: 0 }}>{b.race.name} · {b.racer.disc} · {b.racer.cat} · {t('zz.fin')} <b id="zz-time">{course(b.fin - b.start)}</b></p>
          <div class="zz-vwrap"><video ref={v} src={b.src} preload="auto" playsInline muted id="zz-v" onClick={() => { const el = v.current!; if (el.paused) void el.play(); else el.pause(); }} />
            <canvas ref={cv} class="zz-ov" /></div>
          <div class="row zz-ctl">
            <Button size="small" variant="primary" id="zz-play" onClick={() => { const el = v.current!; if (el.paused) void el.play(); else el.pause(); }}>{playing ? '⏸' : '▶'}</Button>
            <input type="range" class="grow" min="0" max={String(dur || 1)} step="0.01" value={String(pos)} aria-label="Pozice" onInput={e => { const el = v.current!; el.pause(); el.currentTime = +(e.target as HTMLInputElement).value; }} />
          </div>
          <div class="row wrap"><span class="small muted grow">{t('zz.note')}</span>
            <a class="btn small" href={b.dl} download id="zz-dl">{t('zz.dl')}</a>
            <Button size="small" onClick={dl} disabled={busy !== null} id="zz-burn">{busy !== null ? t('zz.burning', { p: busy }) : t('zz.dl_label')}</Button></div>
        </div>
      </main>
    </>
  );
}
