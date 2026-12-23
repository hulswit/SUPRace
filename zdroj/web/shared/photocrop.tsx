import { useEffect, useRef, useState } from 'preact/hooks';
import { addTexts, t } from './i18n';
import { Button, Sheet } from './ui';

/**
 * Výřez a přiblížení profilové fotky (2.9.47, jako 0.21 SupPhoto): čtvercový výřez se posouvá tažením (myš i prst),
 * přibližuje posuvníkem nebo kolečkem myši. Ven jde JPEG nejvýše 800 × 800 px – server ho stejně znovu vykreslí a zahodí metadata.
 */
addTexts({
  'pc.title': 'Výřez fotky', 'pc.zoom': 'Přiblížení', 'pc.hint': 'Výřez posunete tažením, přiblížíte posuvníkem (nebo kolečkem myši). Uloží se čtverec bez metadat (GPS).',
  'pc.save': 'Uložit fotku', 'pc.cancel': 'Zrušit', 'pc.bad': 'Tento obrázek nejde načíst – použijte JPG, PNG nebo WebP.', 'pc.small': 'Fotka je příliš malá (nejméně 120 × 120 px).', 'pc.big': 'Soubor je příliš velký (nejvýše 25 MB).',
}, {
  'pc.title': 'Photo crop', 'pc.zoom': 'Zoom', 'pc.hint': 'Drag to move the crop, zoom with the slider (or mouse wheel). A square without metadata (GPS) is saved.',
  'pc.save': 'Save photo', 'pc.cancel': 'Cancel', 'pc.bad': 'This image cannot be read – please use JPG, PNG or WebP.', 'pc.small': 'The photo is too small (min 120 × 120 px).', 'pc.big': 'The file is too large (max 25 MB).',
});

const OUT = 800, VIEW = 480, MAXFILE = 25 * 1024 * 1024;

/** Načte soubor jako data URL (CSP povoluje img-src data:); chyba = text pro uživatele. */
export function readPhoto(f: File): Promise<string> {
  return new Promise((ok, bad) => {
    if (f.size > MAXFILE) { bad(new Error(t('pc.big'))); return; }
    const rd = new FileReader();
    rd.onload = () => ok(String(rd.result));
    rd.onerror = () => bad(new Error(t('pc.bad')));
    rd.readAsDataURL(f);
  });
}

export function PhotoCropSheet({ src, busy, onSave, onClose }: { src: string; busy?: boolean; onSave: (dataUrl: string) => void; onClose: () => void }) {
  const cv = useRef<HTMLCanvasElement>(null);
  const [img, setImg] = useState<HTMLImageElement | null>(null);
  const [err, setErr] = useState('');
  const [z, setZ] = useState(1);
  const pos = useRef({ cx: 0, cy: 0 });
  const drag = useRef<{ x: number; y: number; cx: number; cy: number } | null>(null);
  const [, redraw] = useState(0);
  useEffect(() => {
    const im = new Image();
    im.onload = () => {
      if (Math.min(im.naturalWidth, im.naturalHeight) < 120) { setErr(t('pc.small')); return; }
      pos.current = { cx: im.naturalWidth / 2, cy: im.naturalHeight / 2 }; setImg(im);
    };
    im.onerror = () => setErr(t('pc.bad'));
    im.src = src;
  }, [src]);
  const base = (im: HTMLImageElement) => Math.max(VIEW / im.naturalWidth, VIEW / im.naturalHeight);
  const clamp = (im: HTMLImageElement, zz: number) => {
    const s = base(im) * zz, h = VIEW / 2 / s, p = pos.current;
    p.cx = Math.min(Math.max(p.cx, h), im.naturalWidth - h); p.cy = Math.min(Math.max(p.cy, h), im.naturalHeight - h);
  };
  useEffect(() => {
    const c = cv.current; if (!c) return;
    const ctx = c.getContext('2d')!;
    ctx.fillStyle = '#e2f5ff'; ctx.fillRect(0, 0, VIEW, VIEW);
    if (!img) return;
    clamp(img, z);
    const s = base(img) * z, p = pos.current;
    ctx.drawImage(img, VIEW / 2 - p.cx * s, VIEW / 2 - p.cy * s, img.naturalWidth * s, img.naturalHeight * s);
  });
  const setZoom = (v: number) => setZ(Math.min(4, Math.max(1, v)));
  const down = (e: PointerEvent) => { if (!img) return; drag.current = { x: e.clientX, y: e.clientY, ...pos.current }; (e.currentTarget as HTMLElement).setPointerCapture(e.pointerId); };
  const move = (e: PointerEvent) => {
    const d = drag.current; if (!d || !img) return;
    const k = VIEW / (e.currentTarget as HTMLElement).getBoundingClientRect().width / (base(img) * z);
    pos.current = { cx: d.cx - (e.clientX - d.x) * k, cy: d.cy - (e.clientY - d.y) * k }; redraw(n => n + 1);
  };
  const save = () => {
    if (!img) return;
    const s = base(img) * z, p = pos.current, side = Math.min(VIEW / s, img.naturalWidth, img.naturalHeight), n = Math.round(Math.min(OUT, side));
    const out = document.createElement('canvas'); out.width = out.height = n;
    const o = out.getContext('2d')!; o.fillStyle = '#fff'; o.fillRect(0, 0, n, n);
    o.drawImage(img, p.cx - side / 2, p.cy - side / 2, side, side, 0, 0, n, n);
    onSave(out.toDataURL('image/jpeg', 0.88));
  };
  return (
    <Sheet title={t('pc.title')} onClose={onClose} actions={<><Button onClick={onClose}>{t('pc.cancel')}</Button><Button variant="primary" busy={busy} disabled={!img} onClick={save} id="pc-save">{t('pc.save')}</Button></>}>
      <div class="stack pc" id="pc">
        {err ? <p class="banner bad" role="alert">{err}</p> : <>
          <canvas ref={cv} width={VIEW} height={VIEW} class="pc-cv" id="pc-cv" onPointerDown={down} onPointerMove={move} onPointerUp={() => { drag.current = null; }} onPointerCancel={() => { drag.current = null; }}
            onWheel={e => { e.preventDefault(); setZoom(z * (e.deltaY < 0 ? 1.1 : 1 / 1.1)); }} />
          <label class="field"><span>{t('pc.zoom')}</span><input type="range" min="1" max="4" step="0.01" value={z} id="pc-zoom" onInput={e => setZoom(+(e.target as HTMLInputElement).value)} /></label>
          <small class="muted">{t('pc.hint')}</small></>}
      </div>
    </Sheet>
  );
}
