import { useEffect, useRef, useState } from 'preact/hooks';
import { t } from '../shared/i18n';
import { Button, toast } from '../shared/ui';
import { clock, dropPending, emit, online, outcomeOf, queue, type Pending } from './sync';

/** Společné části časomíry (long distance i rozjížďky): siréna, potvrzení startu, upozornění s VRÁTIT. */
export const SOUND = new Audio('assets/sounds/start.wav');
SOUND.preload = 'auto';

/** Výsledek odeslané události → upozornění (cíl s VRÁTIT, čas bez čísla s výběrem). */
export async function report(p: Pending, _ev?: unknown, onChoose?: (free: string, ids: string[]) => void) {
  if (!online.value) toast(t('tm.saved_offline', { t: clock(p.at_raw + p.offset) }), { action: { label: t('tm.undo'), run: () => undo(p) } });
  const o = await outcomeOf(p.id);
  if (!o.ok) { toast(o.msg, { err: true }); return; }
  if (o.kind === 'finish' || o.kind === 'tap') toast(o.msg, { action: { label: t('tm.undo'), run: () => undo(p) } });
  else if (o.kind === 'free' && o.choose?.length && onChoose) { toast(o.msg); onChoose(o.free!, o.choose); }
  else if (o.msg) toast(o.msg, o.kind === 'free' || o.kind === 'ignored' ? { err: o.kind === 'ignored' } : {});
}
export async function undo(p: Pending) {
  if (queue.value.some(x => x.id === p.id)) { await dropPending(p.id); toast(t('tm.undone')); return; }
  const v = await emit(p.event_id, 'void', { ref: p.id });
  const o = await outcomeOf(v.id); toast(o.ok ? t('tm.undone') : o.msg, { err: !o.ok });
}

/** Potvrzení startu: 10 s na klepnutí na velké START – v tu chvíli zazní siréna a zapíše se čas (při dotyku, ne až po puštění). */
/**
 * Štít proti „prokliknutí“ (jako 0.21.54): start se odpálí už při dotyku prstu (pointerdown) a odpočet zmizí – zvednutí prstu by pak
 * kliklo na tlačítko, které se mezitím objevilo pod ním (Zrušit start, Upravit, dlaždice…). Neviditelná vrstva přes celou obrazovku
 * spolkne následující click a zmizí po zvednutí prstu (+ rezerva na opožděný click), nejpozději za 3 s.
 */
export function clickShield() {
  const el = document.createElement('div');
  el.className = 'tm-shield'; el.setAttribute('aria-hidden', 'true'); el.id = 'tm-shield';
  let done = false;
  const rm = () => { if (!done) { done = true; el.remove(); } };
  const eat = (e: Event) => { e.preventDefault(); e.stopPropagation(); };
  el.addEventListener('click', e => { eat(e); rm(); }, true);
  ['pointerup', 'pointercancel', 'touchend'].forEach(ty => el.addEventListener(ty, e => { eat(e); setTimeout(rm, 450); }, true));
  ['pointerdown', 'mousedown', 'mouseup', 'touchstart'].forEach(ty => el.addEventListener(ty, eat, true));
  document.body.appendChild(el);
  setTimeout(rm, 3000);
}

export function Countdown({ title, onFire, onCancel }: { title: string; onFire: () => void; onCancel: () => void }) {
  const [left, setLeft] = useState(10);
  useEffect(() => {
    const end = Date.now() + 10000;
    const iv = setInterval(() => { const l = Math.ceil((end - Date.now()) / 1000); if (l <= 0) { clearInterval(iv); onCancel(); } else setLeft(l); }, 100);
    return () => clearInterval(iv);
  }, []);
  const fired = useRef(false);
  const fire = (e: Event) => {
    e.preventDefault();
    if (fired.current) return;
    fired.current = true;
    try { SOUND.currentTime = 0; SOUND.play().catch(() => {}); } catch { /* bez zvuku */ }
    // dotykem (i myší): štít do zvednutí prstu; z klávesnice přišel rovnou click – není co chytat
    if (e.type === 'pointerdown') clickShield();
    onFire();
  };
  return (
    <div class="tm-cd" id="tm-cd">
      <button type="button" class="tm-cd-go" id="tm-cd-go" onPointerDown={fire} onClick={fire}><span>{title}</span><b>▶ START</b><small>{t('tm.cd_tap')}</small></button>
      <div class={'tm-cd-left' + (left <= 3 ? ' hot' : '')}>{t('tm.cd_left', { n: left })}</div>
      <Button size="big" onClick={onCancel}>✕ {t('cancel')}</Button>
    </div>
  );
}

