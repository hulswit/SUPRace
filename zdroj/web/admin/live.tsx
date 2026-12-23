// 2.9.67: živá aktualizace stránek závodu v administraci (rozjížďky, harmonogram, zápis výsledků).
// Každé 2,5 s levný dotaz timingPoll (jen revize závodu); při změně se zavolá onChange. Karta na pozadí se neptá, po návratu hned.
// Rozepsaná práce se nepřepíše: dokud je otevřené okno (.overlay) – případně fokus v poli –, změna čeká a provede se po zavření.
import { signal } from '@preact/signals';
import { useEffect, useRef, useState } from 'preact/hooks';
import { call } from '../shared/api';
import { addTexts, t } from '../shared/i18n';

addTexts({ 'lv.on': 'živě', 'lv.ago': 'aktualizováno před {n} s', 'lv.now': 'aktualizováno právě teď', 'lv.wait': 'změny čekají na zavření okna', 'lv.off': 'bez spojení' },
  { 'lv.on': 'live', 'lv.ago': 'updated {n} s ago', 'lv.now': 'updated just now', 'lv.wait': 'changes wait until the window closes', 'lv.off': 'offline' });

const POLL = 2500;

/** Rozjížďky, které právě dojely (krátké zvýraznění karty). */
export const flashStarts = signal<Set<string>>(new Set());

export type Live = { at: number; pending: boolean; ok: boolean };

/**
 * @param onChange načte data znovu (vrací Promise) – volá se jen při změně revize a když nic nebrání
 * @param opts.focus true = čekat i při fokusu v textovém poli (zápis výsledků)
 */
export function useLive(raceId: string, onChange: () => Promise<unknown> | void, opts: { focus?: boolean; onPending?: () => void } = {}): Live {
  const rev = useRef<number | null>(null);
  const pending = useRef(false);
  const cb = useRef(onChange); cb.current = onChange;
  const pend = useRef(opts.onPending); pend.current = opts.onPending;
  const [st, setSt] = useState<Live>({ at: Date.now(), pending: false, ok: true });
  useEffect(() => {
    let stop = false, busy = false;
    const blocked = () => {
      if (document.querySelector('.overlay')) return true;
      if (!opts.focus) return false;
      const el = document.activeElement as HTMLElement | null;
      return !!el && (el.tagName === 'TEXTAREA' || el.tagName === 'SELECT' || (el.tagName === 'INPUT' && !['checkbox', 'radio', 'button', 'search'].includes((el as HTMLInputElement).type)));
    };
    const apply = async () => { pending.current = false; await cb.current(); if (!stop) setSt({ at: Date.now(), pending: false, ok: true }); };
    const tick = async () => {
      if (stop || busy || document.visibilityState !== 'visible') return;
      busy = true;
      try {
        if (pending.current) { if (!blocked()) await apply(); return; }
        const r = await call('timingPoll', { race_id: raceId, rev: rev.current ?? -1 });
        const first = rev.current === null;
        rev.current = r.rev;
        if (first || !r.changed) { if (!stop) setSt(s => s.ok && !s.pending ? s : { ...s, ok: true, pending: false }); return; }
        if (blocked()) { pending.current = true; pend.current?.(); if (!stop) setSt(s => ({ ...s, pending: true, ok: true })); }
        else await apply();
      } catch { if (!stop) setSt(s => ({ ...s, ok: false })); } finally { busy = false; }
    };
    tick();
    const iv = window.setInterval(tick, POLL);
    const vis = () => { if (document.visibilityState === 'visible') tick(); };
    document.addEventListener('visibilitychange', vis);
    return () => { stop = true; window.clearInterval(iv); document.removeEventListener('visibilitychange', vis); };
  }, [raceId]);
  return st;
}

/** Ukazatel „● živě · aktualizováno před 2 s“. */
export function LiveBadge({ live }: { live: Live }) {
  const [, tick] = useState(0);
  useEffect(() => { const iv = window.setInterval(() => tick(x => x + 1), 1000); return () => window.clearInterval(iv); }, []);
  const s = Math.max(0, Math.round((Date.now() - live.at) / 1000));
  return <span class={'livebadge' + (live.ok ? '' : ' off')} id="live" title={live.pending ? t('lv.wait') : undefined}>
    <span class="dot" aria-hidden="true" />{live.ok ? t('lv.on') : t('lv.off')} · {live.pending ? t('lv.wait') : s < 2 ? t('lv.now') : t('lv.ago', { n: s })}</span>;
}

/** Porovná starty před a po obnově: nově dojeté rozjížďky na 4 s zvýrazní. */
export function markFinished(before: { id: string; done: boolean }[] | null, after: { id: string; done: boolean }[]) {
  if (!before) return;
  const was = new Set(before.filter(s => s.done).map(s => s.id));
  const nu = after.filter(s => s.done && !was.has(s.id)).map(s => s.id);
  if (!nu.length) return;
  flashStarts.value = new Set([...flashStarts.value, ...nu]);
  window.setTimeout(() => { const n = new Set(flashStarts.value); nu.forEach(id => n.delete(id)); flashStarts.value = n; }, 4000);
}
