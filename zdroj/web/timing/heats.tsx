import { useEffect, useRef, useState } from 'preact/hooks';
import { signal } from '@preact/signals';
import { inkOn } from '../shared/color';
import { addTexts, t } from '../shared/i18n';
import { Button, Sheet, toast, ask } from '../shared/ui';
import { Countdown, report, SOUND } from './common';
import { FINISH_SOUND, playSound, preloadSound } from '../shared/sound';
preloadSound(FINISH_SOUND);
import { CLOCK_OK, clock, clockErr, emit, finPing, fmt, now, online, outcomeOf, poll, queue, serverNow, state, syncClock, type HEv } from './sync';
import { FinishSheet } from './finish';

/**
 * Časomíra rozjížděk (2.8.0 – jako 0.21): výběr jízdy (č. podle harmonogramu, „▶ Na řadě“), start rozjížďky se sirénou, seznam závodníků
 * rozjížďky – klepnutí v pořadí dojezdu (opětovné klepnutí pořadí zruší, čas od startu se vezme z okamžiku klepnutí), tlačítko stavu
 * přepíná DNS → DNF → DSQ, Zpět / Vymazat, „Uložit výsledky“ (celá rozjížďka najednou). Para časované jízdy: čas každého závodníka.
 * Bez signálu se uložení řadí ve frontě telefonu.
 */
type Start = HEv['starts'][number];
/** Rozpracovaná rozjížďka v telefonu. fr = časy bez čísla (id → okamžik cíle podle hodin serveru); u rozjížďky drží místo v order. */
type Draft = { order: string[]; status: Record<string, string>; time: Record<string, string>; tapAt: Record<string, number>; fr?: Record<string, number> };
const isFree = (id: string) => id.startsWith('fr:');
/** Velikost tlačítka Dojezd (2.8.13): malé / velké jako START; volba se pamatuje v telefonu. */
const bigFin = signal((() => { try { return localStorage.getItem('sup2-th-bigfin') === '1'; } catch { return false; } })());
const setBigFin = (v: boolean) => { bigFin.value = v; try { localStorage.setItem('sup2-th-bigfin', v ? '1' : '0'); } catch { /* */ } };
/** 2.9.21: role telefonu u rozjížděk – start i cíl / jen start (startér) / jen cíl (start měří jiný telefon); pamatuje se v telefonu. */
type Role = 'both' | 'start' | 'fin';
const role = signal<Role>((() => { try { const v = localStorage.getItem('sup2-th-role'); return v === 'start' || v === 'fin' ? v : 'both'; } catch { return 'both'; } })());
const setRole = (v: Role) => { role.value = v; try { localStorage.setItem('sup2-th-role', v); } catch { /* */ } };
let frSeq = 0;
const curStart = signal('');
/** 2.9.69: smí tento telefon potvrzovat výsledky? (účet pořadatele nebo PIN správy závodu – PIN časomíry ne; nastaví main.tsx) */
export const canConfirm = signal(false);
export const openStart = (id: string) => { curStart.value = id; };
/** Rozjížďka čeká na potvrzení (a potvrzení z tohoto telefonu ještě neodešlo). */
export const isWaiting = (s: Start) => s.conf === 'wait' && !queue.value.some(p => p.type === 'confirm' && p.start_id === s.id);
const holdText = (s: Start) => (s.hold ? t('th.hold_' + s.hold) : t('th.cf_check')) + (s.hold_note ? ' – ' + s.hold_note : '');
export async function confirmHeat(ev: HEv, s: Start) {
  const p = await emit(ev.id, 'confirm', {}, null, `${s.grp_name} · ${s.name}`, s.id);
  toast(online.value ? t('th.cf_done', { h: s.name }) : t('th.cf_queued'));
  const o = await outcomeOf(p.id);
  if (!o.ok) toast(o.msg, { err: true }); else void poll();
}
export type WaitItem = { key: string; ev: HEv; s: Start };
/** Výrazné upozornění na všech telefonech: rozjížďky čekající na potvrzení; potvrdit hned smí jen pořadatel / PIN správy. */
export function WaitBar({ items, go }: { items: WaitItem[]; go: (x: WaitItem) => void }) {
  const [open, setOpen] = useState(false);
  if (!items.length) return null;
  return <>
    <button type="button" class="tm-waitbar" id="th-waitbar" onClick={() => setOpen(true)}><b>⚠ {t('th.cf_n', { n: items.length })}</b><span>{t('th.cf_open')} →</span></button>
    {open && <Sheet title={t('th.cf_title')} onClose={() => setOpen(false)} actions={<Button onClick={() => setOpen(false)}>{t('ff.close')}</Button>}>
      <p class="small muted" style={{ margin: 0 }}>{canConfirm.value ? t('th.cf_hint') : t('th.cf_hint_pin')}</p>
      <div class="stack" id="th-cflist">{items.map(x => <div class="th-cfi row" data-cf={x.s.name}>
        <span class="grow"><b>č. {x.s.para ? 'P' : ''}{x.s.seq} · {x.s.grp_name} · {x.s.name}</b><small>{holdText(x.s)}</small></span>
        <Button size="small" onClick={() => { setOpen(false); go(x); }} data-cfshow>{t('th.cf_show')}</Button>
        {canConfirm.value && <Button size="small" variant="primary" data-cfgo onClick={() => { void confirmHeat(x.ev, x.s); }}>✓</Button>}
      </div>)}</div>
    </Sheet>}
  </>;
}
const drafts = signal<Record<string, Draft>>({});
const ST_NEXT: Record<string, string> = { '': 'DNS', DNS: 'DNF', DNF: 'DSQ', DSQ: '' };
const CLOSE_TAP = 1000;

function Bib({ ev, id }: { ev: HEv; id: string }) {
  const x = ev.entrants[id];
  return <span class="tm-bib" style={{ background: x?.color ?? '#ddd', color: inkOn(x?.color ?? '#dddddd') }}>{x?.bib ?? '–'}</span>;
}

const heatLabel = (s: Start) => `č. ${s.para ? "P" : ""}${s.seq} · ${s.grp_name} · ${s.name}${s.time ? ' · ' + s.time : ''}${s.done ? (isWaiting(s) ? ' ⚠' : ' ✓') : ''}`;

export function HeatsTiming({ ev }: { ev: HEv }) {
  if (!ev.starts.length) return <main class="tm-main"><div class="banner warn">{t('th.no_heats')}</div></main>;
  const next = ev.starts.find(s => !s.done);
  const s = ev.starts.find(x => x.id === curStart.value) ?? next ?? ev.starts[ev.starts.length - 1];
  return (
    <main class="tm-main">
      <div class="row th-sel">
        <select class="grow" id="th-sel" value={s.id} onInput={e => { curStart.value = (e.target as HTMLSelectElement).value; }} aria-label={t('th.pick')}>
          {ev.starts.map(x => <option value={x.id}>{heatLabel(x)}</option>)}</select>
        {next && next.id !== s.id && <Button size="small" onClick={() => { curStart.value = next.id; }} id="th-next">▶ {t('th.up')}</Button>}
      </div>
      {(state.value?.can_write ?? true) && <div class="seg th-role" role="tablist" id="th-role" aria-label={t('th.role')}>
        {(['both', 'start', 'fin'] as Role[]).map(r => <button type="button" role="tab" aria-selected={role.value === r} class={role.value === r ? 'on' : ''} data-role={r} onClick={() => setRole(r)}>{t('th.role_' + r)}</button>)}</div>}
      <HeatPanel key={s.id} ev={ev} s={s} />
    </main>
  );
}

function fromServer(s: Start): Draft {
  const order = s.rows.filter(r => r.place !== null && !r.status).sort((a, b) => a.place! - b.place!).map(r => r.id);
  const status: Record<string, string> = {}; const time: Record<string, string> = {};
  s.rows.forEach(r => { status[r.id] = r.status; time[r.id] = r.time !== null ? fmt(r.time, true) : ''; });
  return { order, status, time, tapAt: {}, fr: {} };
}

/** „1:02.3“, „62.3“ → ms; prázdné → null; neplatné → NaN. */
const parseMs = (v: string): number | null => {
  const x = v.trim().replace(',', '.');
  if (!x) return null;
  const p = x.split(':');
  if (p.length > 3 || p.some(y => !/^\d+(\.\d+)?$/.test(y))) return NaN;
  let sec = 0;
  for (const y of p) sec = sec * 60 + Number(y);
  return Math.round(sec * 10) * 100;
};

function HeatPanel({ ev, s }: { ev: HEv; s: Start }) {
  const [cd, setCd] = useState(false);
  const [sel, setSel] = useState('');   // vybraný čas bez čísla – další klepnutí na závodníka mu ho přiřadí
  // režim „Přiřadit časy“ (2.8.11): každé klepnutí na závodníka dostane nejstarší nepřiřazený čas; hist = pro Vrátit poslední
  const [bulk, setBulk] = useState(false);
  const [hist, setHist] = useState<{ free: string; id: string; at: number }[]>([]);
  const [conf, setConf] = useState(false);
  const [hold, setHold] = useState<{ hold: string; note: string } | null>(null);   // 2.9.68: uložit k potvrzení
  const [ff, setFf] = useState(false);   // 2.9.69: foto finiš / video z cíle
  const wait = isWaiting(s);
  const canWrite = state.value?.can_write ?? true;
  const run = s.type === 'run';
  const R = role.value;
  const canStart = canWrite && R !== 'fin', canFin = canWrite && R !== 'start';
  const nextHeat = ev.starts.find(x => x.seq > s.seq && x.at === null && !x.done) ?? null;
  const d = drafts.value[s.id] ?? fromServer(s);
  const set = (x: Draft) => { drafts.value = { ...drafts.value, [s.id]: x }; };
  // 2.9.21: čeká se na start z jiného telefonu (role Jen cíl nebo už klepnuté dojezdy) – stav se ověřuje každé 2 s místo 10 s
  const waitStart = s.at === null && !s.done && (R === 'fin' || (d.order.length > 0 && s.timed));
  useEffect(() => { if (!waitStart) return; const iv = setInterval(() => { void poll(); }, 2000); return () => clearInterval(iv); }, [waitStart]);
  // 2.9.78: počet klepnutých dojezdů → kamery (aplikace pro Android, kamera v časomíře) natáčejí podle dojezdů
  const nFin = d.order.length + (run ? Object.values(d.time).filter(Boolean).length : 0);
  const draft = !!drafts.value[s.id];
  useEffect(() => { if (!s.done && draft && canWrite) finPing(s.id, nFin, s.rows.length); }, [nFin, s.done, draft]);
  const pend = queue.value.filter(p => p.start_id === s.id);
  const pendStart = pend.find(p => p.type === 'hstart');
  const pendSave = pend.some(p => p.type === 'result');
  const started = s.at !== null || !!pendStart;
  const startAt = s.at ?? (pendStart ? pendStart.at_raw + pendStart.offset : null);
  const timed = s.timed && !run;
  const showClock = timed || run;
  const sn = now.value + (serverNow() - Date.now());
  const taps = d.order.filter(id => d.tapAt[id]).map(id => d.tapAt[id]);
  const close = taps.some((x, i) => i > 0 && x - taps[i - 1] < CLOSE_TAP);
  const fr = d.fr ?? {};
  const frIds = Object.keys(fr);
  // čas bez čísla (2.8.10): okamžik dojezdu bez závodníka; u rozjížďky drží místo v pořadí, u para jízdy jen čas
  // Dojezd se zapíše už při dotyku (přesnější čas); click po zvednutí prstu se pak ignoruje, klávesnice jde přes click
  const finPtr = useRef(0);
  const [flash, setFlash] = useState(0);
  const finDown = (e: PointerEvent) => { e.preventDefault(); finPtr.current = Date.now(); addFree(); };
  const finClick = () => { if (Date.now() - finPtr.current < 1500) return; addFree(); };
  const addFree = () => {
    if (startAt === null && run) { toast(t('th.start_first'), { err: true }); return; }
    if (startAt === null) void poll();   // 2.9.19: start z jiného telefonu ještě nedorazil – dojezd se zapíše časem klepnutí
    const id = 'fr:' + (++frSeq) + ':' + Date.now();
    const at = serverNow();
    set({ ...d, fr: { ...fr, [id]: at }, order: run ? d.order : [...d.order, id], tapAt: run ? d.tapAt : { ...d.tapAt, [id]: at } });
    playSound(FINISH_SOUND);
    try { navigator.vibrate?.(30); } catch { /* */ }
    setFlash(x => x + 1);
  };
  const dropFree = (id: string) => {
    const f2 = { ...fr }; delete f2[id];
    const tapAt = { ...d.tapAt }; delete tapAt[id];
    set({ ...d, fr: f2, order: d.order.filter(x => x !== id), tapAt });
    setSel('');
    if (!Object.keys(f2).length) setBulk(false);
  };
  const frLabel = (id: string) => '? ' + (startAt === null ? clock(fr[id]) + ':' + String(Math.floor(fr[id] / 1000) % 60).padStart(2, '0') : fmt(Math.max(0, fr[id] - startAt), true));
  const placeOf = (id: string) => d.order.indexOf(id) + 1;
  const assign = (free: string, id: string) => {
    if (d.status[id] || (run ? !!(d.time[id] ?? '').trim() : d.order.includes(id))) { toast(t('th.fr_taken'), { err: true }); return; }
    const at = fr[free];
    const f2 = { ...fr }; delete f2[free];
    if (run) set({ ...d, fr: f2, time: { ...d.time, [id]: fmt(Math.max(0, at - (startAt ?? at)), true) } });
    else {
      const tapAt = { ...d.tapAt, [id]: at }; delete tapAt[free];
      set({ ...d, fr: f2, order: d.order.map(x => x === free ? id : x), tapAt });
    }
    setSel('');
    setHist([...hist, { free, id, at }]);
    if (bulk && !Object.keys(f2).length) { setBulk(false); toast(t('th.bk_done')); }
  };
  // nejstarší nepřiřazený čas: u rozjížďky první v pořadí dojezdu, u para jízdy nejdřívější okamžik
  const nextFree = () => run ? [...frIds].sort((a, b) => fr[a] - fr[b])[0] : d.order.find(x => fr[x] !== undefined);
  const undoAssign = () => {
    const h = hist[hist.length - 1];
    if (!h) return;
    setHist(hist.slice(0, -1));
    if (run) { set({ ...d, fr: { ...fr, [h.free]: h.at }, time: { ...d.time, [h.id]: '' } }); }
    else {
      if (!d.order.includes(h.id)) return;
      const tapAt = { ...d.tapAt, [h.free]: h.at }; delete tapAt[h.id];
      set({ ...d, fr: { ...fr, [h.free]: h.at }, order: d.order.map(x => x === h.id ? h.free : x), tapAt });
    }
    if (!bulk) setBulk(true);
  };
  const FrChip = ({ id }: { id: string }) => <button type="button" class={'freechip' + (sel === id ? ' sel' : '')} data-free={frLabel(id)}
    onClick={e => { e.stopPropagation(); setSel(sel === id ? '' : id); }}>{frLabel(id)}</button>;
  const tap = (id: string) => {
    if (sel && fr[sel] !== undefined) { if (canFin) assign(sel, id); return; }
    if (bulk && canFin) { const nf = nextFree(); if (nf) assign(nf, id); else setBulk(false); return; }
    if (!canFin || d.status[id]) return;
    if (run) {
      // para časovaná jízda (0.21.10): klepnutí po startu zapíše čas jízdy = cíl − start, opětovné klepnutí ho smaže
      if (d.time[id]) { set({ ...d, time: { ...d.time, [id]: '' } }); return; }
      if (startAt === null) { toast(t('th.start_first'), { err: true }); return; }
      set({ ...d, time: { ...d.time, [id]: fmt(Math.max(0, serverNow() - startAt), true) } });
      return;
    }
    if (d.order.includes(id)) { const tapAt = { ...d.tapAt }; delete tapAt[id]; set({ ...d, order: d.order.filter(x => x !== id), tapAt }); }
    else { set({ ...d, order: [...d.order, id], tapAt: { ...d.tapAt, [id]: serverNow() } }); if (timed && startAt === null) void poll(); }
  };
  const cycle = (id: string) => {
    const st = ST_NEXT[d.status[id] || ''];
    set({ ...d, status: { ...d.status, [id]: st }, order: st ? d.order.filter(x => x !== id) : d.order });
  };
  const save = async (hold?: { hold: string; note: string }) => {
    if (frIds.length) {
      // nepřiřazené časy bez čísla: zahodit jde jen, když už má každý závodník výsledek (čas / místo nebo stav)
      const open = s.rows.filter(r => !d.status[r.id] && (run ? !(d.time[r.id] ?? '').trim() : !d.order.includes(r.id))).length;
      if (open) { toast(t('th.fr_assign', { n: frIds.length, m: open }), { err: true }); return; }
      if (!await ask(t('th.fr_drop', { n: frIds.length }))) return;
    }
    const ord = d.order.filter(x => !isFree(x));
    const rows = [];
    for (const r of s.rows) {
      const st = d.status[r.id] || '';
      const i = ord.indexOf(r.id);
      let time: number | null = null;
      if (!st && run) { time = parseMs(d.time[r.id] ?? ''); if (time !== null && Number.isNaN(time)) { toast(t('th.bad_time', { t: d.time[r.id] }), { err: true }); return; } }
      else if (!st && timed && d.tapAt[r.id] && startAt !== null) time = Math.max(0, Math.round(d.tapAt[r.id] - startAt));
      else if (!st && i >= 0 && r.time !== null) time = r.time;
      // 2.9.17: čas klepnutí (serverový) – foto finiš spojí průjezdy kamery se závodníky podle pořadí klepnutí
      rows.push({ id: r.id, place: st || run || i < 0 ? null : i + 1, time, status: st, ...(!st && d.tapAt[r.id] ? { tap: Math.round(d.tapAt[r.id]) } : {}) });
    }
    if (run) rows.filter(x => x.time !== null && !x.status).sort((a, b) => a.time! - b.time!).forEach((x, i) => { x.place = i + 1; });
    const missing = rows.filter(x => (run ? x.time === null : x.place === null) && !x.status).length;
    if (missing && !await ask(t(run ? 'th.missing_time' : 'th.missing', { n: missing }))) return;
    // 2.9.68: „K potvrzení“ – výsledek počká na potvrzení pořadatelem (těsný dojezd, protest); jinak platí hned
    const p = await emit(ev.id, 'result', hold ? { rows, hold: hold.hold, note: hold.note } : { rows }, null, `${s.grp_name} · ${s.name}`, s.id);
    report(p);
    const rest = { ...drafts.value }; delete rest[s.id]; drafts.value = rest; setSel(''); setBulk(false); setHist([]);
    const nx = ev.starts.find(x => !x.done && x.id !== s.id && x.seq > s.seq) ?? ev.starts.find(x => !x.done && x.id !== s.id);
    if (nx) curStart.value = nx.id;
  };
  return (
    <div class="card stack tm-heat" data-heat={s.seq}>
      <div class="row"><b class="grow">{s.grp_name} · {s.name}</b>{s.time && <small class="muted">{s.time}</small>}
        {s.done && (wait ? <span class="badge warn">⚠ {t('th.cf_badge')}</span> : <span class="badge good">{t('th.saved')}</span>)}{pendSave && <span class="badge warn">⏳</span>}
        {close && <span class="badge warn" title={t('th.close_hint')}>⚠ {t('th.close')}</span>}
        {(s.done || started) && <button type="button" class="btn small" id="th-ff" title={t('th.ff')} aria-label={t('th.ff')} onClick={() => setFf(true)}>🎬</button>}</div>
      {s.done && wait && <div class="banner warn th-cfban" id="th-cfban"><span class="grow"><b>⚠ {t('th.cf_wait')}</b> · {holdText(s)}<br /><small>{canConfirm.value ? t('th.cf_can') : t('th.cf_pin')}</small></span>
        <span class="row"><Button size="small" onClick={() => setFf(true)} id="th-cfff">🎬 {t('th.ff')}</Button>
          {canConfirm.value && <Button size="small" variant="primary" id="th-confirm" onClick={() => { void confirmHeat(ev, s); }}>✓ {t('th.cf_go')}</Button>}</span></div>}
      {ff && <FinishSheet startId={s.id} title={`${s.grp_name} · ${s.name}`} names={Object.fromEntries(s.rows.map(r => [r.id, `${ev.entrants[r.id]?.bib ?? '–'} ${ev.entrants[r.id]?.last ?? ''}`]))} onClose={() => setFf(false)} />}
      {showClock && (started
        ? <div class="row tm-hstart"><span class="tm-run mono" id="th-clock">{s.done ? t('th.start_at', { t: clock(startAt) }) : fmt(sn - (startAt ?? sn))}</span>
            <span class="grow small muted">{s.done ? '' : t('th.start_at', { t: clock(startAt) })}</span>
            {canStart && !s.done && <Button variant="danger" size="small" onClick={() => setConf(true)} id="th-cancel">✕ {t('th.cancel_start')}</Button>}</div>
        : canStart && !s.done ? <Button class="th-big" onClick={() => { SOUND.load(); void syncClock(6); setCd(true); }} id="th-start">▶ {t('th.start')}</Button>
        : canWrite && !s.done && <div class="banner small th-wait" id="th-wait">⏳ {t('th.wait_start')}</div>)}
      {timed && !s.done && <ClockBadge ce={s.ce} />}
      {R === 'both' && canWrite && !s.done && timed && !started && <p class="small muted th-elsewhere" id="th-elsewhere">{t('th.start_elsewhere')}</p>}
      {R === 'start' && canWrite && started && nextHeat && <Button class="th-nextheat" id="th-nextheat" onClick={() => { curStart.value = nextHeat.id; }}>{t('th.next_heat', { h: nextHeat.name, g: nextHeat.grp_name })} →</Button>}
      {canFin && !s.done && (started || timed) && showClock && (() => {
        const lastFr = frIds.length ? [...frIds].sort((a, b) => fr[b] - fr[a])[0] : '';
        // 2.8.14: velký Dojezd = přes celé okno (časoměřič sleduje vodu, ne displej); jen přepínač zpět na malé v rohu
        if (bigFin.value) return <div class="th-finfs" id="th-finfs" role="dialog" aria-label={t('th.fr_btn')}>
          <button type="button" key={'fin' + flash} class={'th-free-big' + (flash ? ' th-flash' : '')} id="th-free" onPointerDown={finDown} onClick={finClick}>
            <b>{t('th.fr_btn').toUpperCase()}</b>
            <span>{run ? t('th.fin_next_run') : t('th.fin_next', { p: d.order.length + 1 })}</span>
            {lastFr && <span class="mono">{t('th.fin_last', { t: frLabel(lastFr) })}</span>}
            <small class="mono th-finclk">{startAt !== null ? fmt(sn - startAt) : t('th.no_start_yet')} · {s.grp_name} · {s.name}</small></button>
          <button type="button" class="th-finsmall" id="th-fsmall" onClick={() => setBigFin(false)}>⇲ {t('th.fin_small')}</button>
        </div>;
        // 2.9.21: přepínač Velké / Malé u tlačítka Dojezd (i když start měří jiný telefon)
        return <div class="row th-finrow"><button type="button" key={'fin' + flash} class={'btn th-free grow' + (flash ? ' th-flash' : '')} id="th-free" onPointerDown={finDown} onClick={finClick}>⚑ {t('th.fr_btn')}</button>
          <button type="button" class="btn small th-fsize" id="th-fsize" aria-pressed={bigFin.value} onClick={() => setBigFin(true)}>⇱ {t('th.fin_big')}</button></div>;
      })()}
      <div class="tm-order" id="th-order">{run ? (frIds.length ? <span class="tm-free">{frIds.map(id => <FrChip id={id} />)}</span> : <span class="muted">{t('th.run_hint')}</span>)
        : d.order.length ? <span class="tm-free">{t('th.order')}: {d.order.map((id, k) => <>{k > 0 && ' → '}{isFree(id) ? <FrChip id={id} /> : ev.entrants[id]?.bib ?? '?'}</>)}</span>
        : <span class="muted">{t('th.tap_hint')}</span>}</div>
      {canFin && !s.done && frIds.length > 0 && !bulk && <Button class="th-bulk" id="th-bulk" onClick={() => { setSel(''); setBulk(true); }}>≡ {t('th.bk_btn', { n: frIds.length })}</Button>}
      {bulk && (() => { const nf = nextFree(); return <div class="banner warn small th-frban th-bkban" id="th-bkban">
        <span class="grow"><b>{t('th.bk_on')}</b> · {nf ? (run ? t('th.bk_next_run', { t: frLabel(nf).slice(2), n: frIds.length }) : t('th.bk_next', { p: placeOf(nf), t: frLabel(nf).slice(2), n: frIds.length })) : t('th.bk_none')}</span>
        <span class="row"><Button size="small" id="th-bkundo" disabled={!hist.length} onClick={undoAssign}>↶ {t('th.bk_undo')}</Button>
          <Button size="small" variant="primary" id="th-bkoff" onClick={() => setBulk(false)}>{t('th.bk_off')}</Button></span></div>; })()}
      {sel && fr[sel] !== undefined && <div class="banner warn small th-frban" id="th-frban">
        <span class="grow">{run ? t('th.fr_pick_run', { t: frLabel(sel).slice(2) }) : t('th.fr_pick', { p: placeOf(sel), t: frLabel(sel).slice(2) })}</span>
        <span class="row"><Button size="small" onClick={() => setSel('')}>{t('th.fr_unsel')}</Button><Button size="small" variant="danger" id="th-frdel" onClick={() => dropFree(sel)}>✕ {t('th.fr_del')}</Button></span></div>}
      <div class="tm-hrows" id="th-rows">{[...s.rows].sort((a, b) => a.pos - b.pos).map(r => {
        const i = d.order.indexOf(r.id); const st = d.status[r.id] || '';
        const x = ev.entrants[r.id];
        return (
          <div class={'tm-hrow' + (i >= 0 || st || (run && d.time[r.id]) ? ' on' : sel || bulk ? ' pick' : '')} data-hr={x?.bib ?? ''} onClick={() => tap(r.id)}>
            <span class="tm-pl">{st ? '' : run ? (r.place && !r.status ? r.place + '.' : '') : i >= 0 ? (i + 1) + '.' : ''}</span>
            <Bib ev={ev} id={r.id} />
            <span class="grow"><b>{x?.last}</b><span>{x?.first}{r.ll ? ' · LL' : ''}{r.mk && <span class="badge"> {r.mk}</span>}</span></span>
            {run && (canFin ? <input type="text" class="tm-time" inputMode="decimal" placeholder="m:ss.d" value={d.time[r.id] ?? ''} disabled={!!st} onClick={e => e.stopPropagation()}
              onInput={e => set({ ...d, time: { ...d.time, [r.id]: (e.target as HTMLInputElement).value } })} /> : <b>{d.time[r.id]}</b>)}
            {canFin && <button type="button" class={'btn small' + (st ? ' danger' : '')} data-hst={x?.bib ?? ''} onClick={e => { e.stopPropagation(); cycle(r.id); }}>{st || '—'}</button>}
          </div>);
      })}</div>
      {canFin && <div class="row">
        {!run && <Button onClick={() => { const last = d.order[d.order.length - 1]; const order = d.order.slice(0, -1); const tapAt = { ...d.tapAt }; delete tapAt[last];
          const f2 = { ...fr }; delete f2[last]; if (sel === last) setSel(''); set({ ...d, order, tapAt, fr: f2 }); }} id="th-undo" disabled={!d.order.length}>↶ {t('th.back')}</Button>}
        <Button onClick={() => { setSel(''); setBulk(false); setHist([]); set({ order: [], status: {}, time: {}, tapAt: {}, fr: {} }); }} id="th-clear">{t('th.clear')}</Button>
        <span class="grow" />
        </div>}
      {canFin && <div class="th-saves">
        <Button class="th-save" onClick={() => save()} id="th-save">{t('th.save')}</Button>
        <Button class="th-hold" onClick={() => setHold({ hold: close ? 'close' : '', note: '' })} id="th-hold">⚠ {t('th.hold')}</Button></div>}
      {canFin && <small class="muted th-save-hint">{t('th.save_hint')}</small>}
      {hold && <Sheet title={t('th.hold_t')} onClose={() => setHold(null)} actions={<><Button onClick={() => setHold(null)}>{t('cancel')}</Button>
        <Button variant="primary" id="th-hold-go" onClick={() => { if (!hold.hold) { toast(t('th.hold_pick'), { err: true }); return; } const h = hold; setHold(null); save(h); }}>{t('th.hold_go')}</Button></>}>
        <p class="small">{t('th.hold_text')}</p>
        <div class="stack" role="radiogroup" id="th-hold-why">{(['close', 'protest', 'other'] as const).map(k => <label class="check"><input type="radio" name="hold" value={k} checked={hold.hold === k} onChange={() => setHold({ ...hold, hold: k })} /> {t('th.hold_' + k)}</label>)}</div>
        <label class="field"><span>{t('th.hold_note')}</span><input name="hold_note" maxLength={200} value={hold.note} onInput={e => setHold({ ...hold, note: (e.target as HTMLInputElement).value })} /></label>
      </Sheet>}
      {cd && <Countdown title={`${s.grp_name} · ${s.name}`} onCancel={() => setCd(false)} onFire={async () => { setCd(false); const p = await emit(ev.id, 'hstart', {}, null, '', s.id); report(p); }} />}
      {conf && (
        <Sheet title={t('th.cancel_q')} onClose={() => setConf(false)} actions={<><Button onClick={() => setConf(false)}>{t('cancel')}</Button>
          <Button variant="danger" id="th-cancel-go" onClick={async () => {
            // 2.8.12: zrušený start smaže i rozpracované pořadí a časy bez čísla této rozjížďky
            setConf(false); setSel(''); setBulk(false); setHist([]);
            const rest = { ...drafts.value }; delete rest[s.id]; drafts.value = rest;
            const p = await emit(ev.id, 'hcancel', {}, null, '', s.id); report(p); }}>{t('tm.confirm')}</Button></>}>
          <p>{t('th.cancel_text', { t: clock(startAt) })}</p>
        </Sheet>
      )}
    </div>
  );
}

addTexts({
  'th.cf_n': 'K potvrzení: {n}', 'th.cf_open': 'ukázat', 'th.cf_title': 'Rozjížďky k potvrzení', 'th.cf_hint': 'Rozjížďku si otevřete (pořadí, foto finiš, oprava) nebo ji potvrďte rovnou ✓.', 'th.cf_hint_pin': 'Potvrdit smí pořadatel (účet) nebo PIN pro správu závodu. Rozjížďku si můžete otevřít, prohlédnout foto finiš a opravit pořadí.', 'th.cf_show': 'Otevřít', 'th.cf_check': 'ke kontrole', 'th.cf_badge': 'k potvrzení', 'th.cf_wait': 'Čeká na potvrzení', 'th.cf_can': 'Zkontrolujte pořadí (🎬 foto finiš) a potvrďte, nebo pořadí opravte a uložte.', 'th.cf_pin': 'Potvrdí pořadatel nebo PIN pro správu. Pořadí můžete opravit a uložit znovu.', 'th.cf_go': 'Potvrdit', 'th.cf_done': 'Rozjížďka {h} potvrzena.', 'th.cf_queued': 'Potvrzení se odešle po připojení.', 'th.ff': 'Foto finiš a video',
  'th.no_heats': 'Rozjížďky ještě nejsou nasazené – nasadí je pořadatel v administraci.', 'th.pick': 'Jízda', 'th.up': 'Na řadě', 'th.saved': 'zapsáno',
  'th.start': 'START ROZJÍŽĎKY', 'th.start_at': 'start {t}', 'th.cancel_start': 'Zrušit start', 'th.order': 'Dojezd',
  'th.tap_hint': 'Klepejte na závodníky v pořadí dojezdu (opětovné klepnutí pořadí zruší). Tlačítko stavu přepíná DNS → DNF → DSQ.',
  'th.run_hint': 'Para – časovaná jízda: po startu klepněte na závodníka v cíli (zapíše se čas jízdy), nebo čas zapište ručně (m:ss.d). Pořadí se dopočte.', 'th.start_first': 'Nejdřív odstartujte jízdu.',
  'th.role': 'Úloha telefonu', 'th.role_both': 'Start i cíl', 'th.role_start': 'Jen start', 'th.role_fin': 'Jen cíl',
  'th.wait_start': 'Čeká se na start z telefonu startéra. Dojezdy klepejte i tak – čas jízdy se dopočte, až start dorazí.', 'th.no_start_yet': 'čeká na start',
  'th.next_heat': 'Další jízda: {g} · {h}',
  'th.start_elsewhere': 'Startuje jiný telefon? Klepejte dojezdy i bez startu – zapíše se čas klepnutí a čas jízdy se dopočte, až start dorazí.',
  'th.clk': 'hodiny ±{ms} ms', 'th.clk_none': 'hodiny neověřené', 'th.clk_busy': 'ověřuji hodiny…', 'th.ce': 'časy rozjížďky ±{ms} ms',
  'th.clk_t': 'Přesnost hodin telefonu proti serveru (čas = dojezd − start, start a cíl často měří jiný telefon). Do ±50 ms v pořádku. Klepnutím se hodiny ověří znovu.',
  'th.back': 'Zpět', 'th.clear': 'Vymazat', 'th.save': 'Uložit', 'th.hold': 'K potvrzení', 'th.save_hint': 'Uložit = výsledek platí hned. K potvrzení = těsný dojezd nebo protest – pořadatel výsledek potvrdí v administraci.',
  'th.hold_t': 'Uložit k potvrzení', 'th.hold_text': 'Výsledek se uloží, ale na webu a tabuli bude neoficiální, dokud ho pořadatel nepotvrdí. Důvod:', 'th.hold_close': 'Těsný dojezd', 'th.hold_protest': 'Protest', 'th.hold_other': 'Jiné',
  'th.hold_note': 'Poznámka pro pořadatele (nepovinné)', 'th.hold_go': 'Uložit k potvrzení', 'th.hold_pick': 'Vyberte důvod.', 'th.bad_time': 'Neplatný čas „{t}“ (m:ss.d).',
  'th.missing': '{n} závodníků nemá pořadí ani stav. Přesto uložit?', 'th.missing_time': '{n} závodníků nemá čas ani stav. Přesto uložit?',
  'th.close': 'těsný dojezd', 'th.close_hint': 'Klepnutí do 1 s po sobě – ověřte foto finišem.',
  'th.cancel_q': 'Zrušit start rozjížďky?', 'th.cancel_text': 'Start v {t} se zruší i se zapsaným pořadím a časy bez čísla této rozjížďky.',
  'th.fr_btn': 'Dojezd', 'th.fin_big': 'Velké', 'th.fin_small': 'Malé', 'th.fin_next': 'klepnutí = čas {p}. místa', 'th.fin_next_run': 'klepnutí = čas jízdy', 'th.fin_last': 'poslední: {t}', 'th.fr_pick': '{p}. místo · {t} – klepněte na závodníka, komu patří.', 'th.fr_pick_run': 'Čas {t} – klepněte na závodníka, komu patří.',
  'th.fr_unsel': 'Zrušit výběr', 'th.fr_del': 'Smazat čas', 'th.fr_taken': 'Závodník už má výsledek – nejdřív ho zrušte.',
  'th.fr_assign': 'Přiřaďte čísla k časům bez čísla ({n}) – výsledek ještě nemá {m} závodníků.', 'th.fr_drop': 'Nepřiřazené časy bez čísla ({n}) se zahodí. Uložit?',
  'th.bk_btn': 'Přiřadit časy ({n})', 'th.bk_on': 'Přiřazuji časy', 'th.bk_next': 'další: {p}. místo · {t} (zbývá {n}). Klepejte na závodníky v pořadí, jak dojeli.',
  'th.bk_next_run': 'další: {t} (zbývá {n}). Klepejte na závodníky v pořadí, jak dojeli.', 'th.bk_none': 'všechny časy přiřazené.',
  'th.bk_undo': 'Vrátit poslední', 'th.bk_off': 'Hotovo', 'th.bk_done': 'Všechny časy přiřazené.',
}, {
  'th.cf_n': 'To confirm: {n}', 'th.cf_open': 'show', 'th.cf_title': 'Heats to confirm', 'th.cf_hint': 'Open a heat (order, photo finish, correction) or confirm it right away ✓.', 'th.cf_hint_pin': 'Only an organiser (account) or the race management PIN may confirm. You can open the heat, view the photo finish and correct the order.', 'th.cf_show': 'Open', 'th.cf_check': 'to check', 'th.cf_badge': 'to confirm', 'th.cf_wait': 'Awaiting confirmation', 'th.cf_can': 'Check the order (🎬 photo finish) and confirm, or correct the order and save.', 'th.cf_pin': 'An organiser or the management PIN confirms. You can correct the order and save again.', 'th.cf_go': 'Confirm', 'th.cf_done': 'Heat {h} confirmed.', 'th.cf_queued': 'The confirmation will be sent when online.', 'th.ff': 'Photo finish and video',
  'th.no_heats': 'Heats are not seeded yet – the organiser seeds them in the administration.', 'th.pick': 'Race', 'th.up': 'Up next', 'th.saved': 'saved',
  'th.start': 'START HEAT', 'th.start_at': 'start {t}', 'th.cancel_start': 'Cancel start', 'th.order': 'Finish',
  'th.tap_hint': 'Tap competitors in finishing order (tap again to remove). The status button cycles DNS → DNF → DSQ.',
  'th.run_hint': 'Para – timed run: after the start tap a competitor at the finish (records the run time), or type the time (m:ss.d). Places follow.', 'th.start_first': 'Start the run first.',
  'th.role': 'Phone role', 'th.role_both': 'Start and finish', 'th.role_start': 'Start only', 'th.role_fin': 'Finish only',
  'th.wait_start': 'Waiting for the start from the starter phone. Tap the finishes anyway – the time is computed once the start arrives.', 'th.no_start_yet': 'waiting for start',
  'th.next_heat': 'Next race: {g} · {h}',
  'th.start_elsewhere': 'Another phone starts? Tap finishes even without the start – the tap time is recorded and the time is computed once the start arrives.',
  'th.clk': 'clock ±{ms} ms', 'th.clk_none': 'clock not verified', 'th.clk_busy': 'checking clock…', 'th.ce': 'heat times ±{ms} ms',
  'th.clk_t': 'Phone clock accuracy against the server (time = finish − start, often measured by different phones). Up to ±50 ms is fine. Tap to check again.',
  'th.back': 'Back', 'th.clear': 'Clear', 'th.save': 'Save', 'th.hold': 'For confirmation', 'th.save_hint': 'Save = the result is valid at once. For confirmation = close finish or protest – the organiser confirms the result in the administration.',
  'th.hold_t': 'Save for confirmation', 'th.hold_text': 'The result is saved but stays unofficial on the website and board until the organiser confirms it. Reason:', 'th.hold_close': 'Close finish', 'th.hold_protest': 'Protest', 'th.hold_other': 'Other',
  'th.hold_note': 'Note for the organiser (optional)', 'th.hold_go': 'Save for confirmation', 'th.hold_pick': 'Choose a reason.', 'th.bad_time': 'Invalid time “{t}” (m:ss.d).',
  'th.missing': '{n} competitors have no place or status. Save anyway?', 'th.missing_time': '{n} competitors have no time or status. Save anyway?',
  'th.close': 'close finish', 'th.close_hint': 'Taps within 1 s – check the photo finish.',
  'th.cancel_q': 'Cancel the heat start?', 'th.cancel_text': 'The start at {t} is cancelled with the recorded order and times without number of this heat.',
  'th.fr_btn': 'Finish', 'th.fin_big': 'Big', 'th.fin_small': 'Small', 'th.fin_next': 'tap = time of place {p}', 'th.fin_next_run': 'tap = run time', 'th.fin_last': 'last: {t}', 'th.fr_pick': 'Place {p} · {t} – tap the competitor it belongs to.', 'th.fr_pick_run': 'Time {t} – tap the competitor it belongs to.',
  'th.fr_unsel': 'Deselect', 'th.fr_del': 'Delete time', 'th.fr_taken': 'The competitor already has a result – clear it first.',
  'th.fr_assign': 'Assign numbers to the times without number ({n}) – {m} competitors still have no result.', 'th.fr_drop': 'Unassigned times without number ({n}) will be dropped. Save?',
  'th.bk_btn': 'Assign times ({n})', 'th.bk_on': 'Assigning times', 'th.bk_next': 'next: place {p} · {t} ({n} left). Tap competitors in the order they finished.',
  'th.bk_next_run': 'next: {t} ({n} left). Tap competitors in the order they finished.', 'th.bk_none': 'all times assigned.',
  'th.bk_undo': 'Undo last', 'th.bk_off': 'Done', 'th.bk_done': 'All times assigned.',
});

/** 2.9.19: přesnost hodin telefonu (časy rozjížďky = dojezd − start, často ze dvou telefonů); klepnutím nová synchronizace. */
function ClockBadge({ ce }: { ce: number | null }) {
  const e = clockErr.value;
  const [busy, setBusy] = useState(false);
  const cls = e === null ? 'bad' : e > CLOCK_OK ? 'warn' : 'good';
  return <div class="row small th-clockrow">
    <button type="button" class={'badge ' + cls} id="th-clockerr" title={t('th.clk_t')} disabled={busy}
      onClick={() => { setBusy(true); void syncClock().finally(() => setBusy(false)); }}>
      ⏱ {busy ? t('th.clk_busy') : e === null ? t('th.clk_none') : t('th.clk', { ms: e })}</button>
    {ce !== null && ce > CLOCK_OK && <span class="badge warn" id="th-ce">⚠ {t('th.ce', { ms: ce })}</span>}
  </div>;
}
