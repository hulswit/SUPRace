import { computed, signal } from '@preact/signals';
import { ApiError, call, type Ret } from '../shared/api';
import { ulid } from '../shared/ulid';
import { kvGet, kvSet, qAll, qDel, qPut } from './idb';

/**
 * Stav časomíry a synchronizace: události se vytvoří v telefonu (ULID, čas zařízení + posun proti serveru), uloží do fronty v IndexedDB
 * a odešlou, jakmile je spojení. Server je zpracuje v pořadí příjmu a vrátí výsledek (cíl, čas bez čísla s výběrem…).
 */
export type State = Ret<'timingState'>;
export type Ev = State['events'][number];
export type HEv = State['heats'][number];
export type Row = Ev['rows'][number];
export type Pending = { id: string; event_id: string; type: string; at_raw: number; offset: number; seq: number; entrant_id?: string | null; start_id?: string | null; data: Record<string, unknown>; label?: string };
export type Outcome = Ret<'timingPush'>['results'][number];

export const state = signal<State | null>(null);
export const queue = signal<Pending[]>([]);
export const online = signal(navigator.onLine);
export const maint = signal(false);
export const authLost = signal(false);
export const lockedRace = signal(false);   // závod převzatý do notebooku – zápisy čekají v telefonu
export const offset = signal(0);         // ms: čas serveru − čas telefonu
/** 2.9.19: odhad přesnosti hodin (ms, ± polovina nejkratší odezvy) – null = hodiny nejsou přesně ověřené. */
export const clockErr = signal<number | null>(null);
let clockAt = 0;   // kdy proběhla přesná synchronizace (Date.now)
export const now = signal(Date.now());   // tik pro hodiny
export const raceId = signal('');
export const outcomes = signal<Outcome[]>([]);  // výsledky odeslaných událostí z tohoto telefonu (pro upozornění)
let deviceId = '';
let seq = 0;
let flushing = false;
const waiters = new Map<string, (o: Outcome) => void>();
/** Výsledek zpracování události na serveru (až odejde – i po výpadku signálu). */
export const outcomeOf = (id: string) => new Promise<Outcome>(ok => waiters.set(id, ok));

export const serverNow = () => Date.now() + offset.value;
export const pendingCount = computed(() => queue.value.length);

export async function init(rid: string) {
  raceId.value = rid;
  deviceId = (await kvGet<string>('device')) || ulid();
  await kvSet('device', deviceId);
  seq = (await kvGet<number>('seq')) ?? 0;
  offset.value = (await kvGet<number>('offset')) ?? 0;
  const ck = await kvGet<{ err: number; at: number }>('clock');
  if (ck && Date.now() - ck.at < CLOCK_TTL) { clockErr.value = ck.err; clockAt = ck.at; }
  const cached = await kvGet<State>('state:' + rid);
  if (cached) state.value = cached;
  queue.value = (await qAll<Pending & { race: string }>()).filter(x => x.race === rid).sort((a, b) => a.at_raw - b.at_raw);
  window.addEventListener('online', () => { online.value = true; flush(); void syncClock(); });
  window.addEventListener('offline', () => { online.value = false; });
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') { poll(); if (Date.now() - clockAt > 60_000) void syncClock(); } });
  // hodiny telefonu se ověřují každou minutu (telefon si čas občas sám posune) – i jako kontrola, že synchronizace drží
  setInterval(() => { if (document.visibilityState === 'visible' && Date.now() - clockAt > 60_000) void syncClock(); }, 15_000);
  setInterval(() => { if (clockAt && Date.now() - clockAt > CLOCK_TTL) clockErr.value = null; }, 30_000);
  setInterval(poll, 10000);
  setInterval(() => { now.value = Date.now(); }, 200);
  await refresh();
  flush();
  void syncClock();
}

/* ---------------- 2.9.19: přesné hodiny (jako NTP) ----------------
   Série malých dotazů na cas.php: posun = čas serveru − střed dotazu. Chyba posunu je nejvýš polovina odezvy (nesymetrická cesta),
   proto se berou jen nejrychlejší dotazy (medián jejich posunů). Přesnost se ukazuje v časomíře a jde s každým zápisem rozjížďky na server. */
const CLOCK_TTL = 10 * 60_000;
let syncing: Promise<void> | null = null;
export function syncClock(n = 12): Promise<void> {
  if (syncing) return syncing;
  syncing = (async () => {
    const s: { o: number; r: number }[] = [];
    for (let i = 0; i < n; i++) {
      try {
        const p0 = performance.now(), d0 = Date.now();
        const res = await fetch('cas.php?_=' + Math.random().toString(36).slice(2), { cache: 'no-store', credentials: 'omit' });
        const j = await res.json() as { t?: unknown };
        const r = performance.now() - p0;
        if (typeof j.t === 'number' && r < 5000) s.push({ o: j.t - (d0 + r / 2), r });
      } catch { break; }
    }
    if (s.length < 3) return;
    s.sort((a, b) => a.r - b.r);
    const best = s.slice(0, Math.max(3, Math.ceil(s.length / 3)));
    const os = best.map(x => x.o).sort((a, b) => a - b);
    offset.value = Math.round(os[os.length >> 1]);
    clockErr.value = Math.max(1, Math.round(best[0].r / 2));
    clockAt = Date.now();
    kvSet('offset', offset.value);
    kvSet('clock', { err: clockErr.value, at: clockAt });
  })().finally(() => { syncing = null; });
  return syncing;
}
/** Hranice přesnosti hodin pro časy rozjížděk (ms) – nad ní časomíra a administrace upozorní. */
export const CLOCK_OK = 50;

function netErr(e: unknown) {
  if (e instanceof ApiError) {
    if (e.code === 'NET') online.value = false;
    else if (e.code === 'MAINTENANCE') maint.value = true;
    else if (e.code === 'AUTH') authLost.value = true;
    else if (e.code === 'OFFLINE') lockedRace.value = true;
  }
}

export async function refresh() {
  try {
    const t0 = Date.now();
    const s = await call('timingState', { race_id: raceId.value });
    const t1 = Date.now();
    // hrubý posun z načtení stavu jen do první přesné synchronizace (velká odpověď = nesymetrická odezva, chyba až stovky ms)
    if (!clockAt || Date.now() - clockAt > CLOCK_TTL) { offset.value = s.now - Math.round((t0 + t1) / 2); kvSet('offset', offset.value); }
    state.value = s; online.value = true; maint.value = false;
    kvSet('state:' + raceId.value, s);
  } catch (e) { netErr(e); }
}

export async function poll() {
  if (queue.value.length) await flush();
  try {
    const p = await call('timingPoll', { race_id: raceId.value, rev: state.value?.rev ?? -1 });
    online.value = true; maint.value = false;
    if (p.changed) await refresh();
  } catch (e) { netErr(e); }
}

/** Nová událost: do fronty v telefonu a hned odeslat. */
const CE_TYPES = ['hstart', 'tap', 'result'];
export async function emit(eventId: string, type: string, data: Record<string, unknown> = {}, entrant: string | null = null, label = '', startId: string | null = null): Promise<Pending> {
  // 2.9.19: zápisy rozjížďky nesou přesnost hodin telefonu (server z ní spočte nejistotu časů rozjížďky)
  if (CE_TYPES.includes(type) && clockErr.value !== null) data = { ...data, ce: clockErr.value };
  const p: Pending & { race: string } = { id: ulid(), race: raceId.value, event_id: eventId, type, at_raw: Date.now(), offset: offset.value, seq: ++seq, entrant_id: entrant, start_id: startId, data, label };
  kvSet('seq', seq);
  await qPut(p);
  queue.value = [...queue.value, p];
  flush();
  return p;
}

/** Zruší událost, která ještě neodešla (VRÁTIT bez signálu). */
export async function dropPending(id: string) {
  await qDel([id]);
  queue.value = queue.value.filter(x => x.id !== id);
}

export async function flush() {
  if (flushing || !queue.value.length) return;
  flushing = true;
  try {
    while (queue.value.length) {
      const batch = queue.value.slice(0, 100);
      let res: Ret<'timingPush'>;
      try {
        res = await call('timingPush', { race_id: raceId.value, device: { id: deviceId, name: navigator.userAgent.slice(0, 80) },
          events: batch.map(({ id, event_id, type, at_raw, offset: off, seq: sq, entrant_id, start_id, data }) => ({ id, event_id, type: type as never, at_raw, offset: off, seq: sq, entrant_id: entrant_id ?? null, start_id: start_id ?? null, data })) });
      } catch (e) { netErr(e); break; }
      online.value = true; maint.value = false;
      const done = batch.map(b => b.id);
      await qDel(done);
      queue.value = queue.value.filter(x => !done.includes(x.id));
      outcomes.value = [...outcomes.value.slice(-50), ...res.results];
      await refresh();
      for (const r of res.results) { const w = waiters.get(r.id); if (w) { waiters.delete(r.id); w(r); } }
    }
  } finally { flushing = false; }
}

export const fmt = (ms: number | null, tenths = false) => {
  if (ms === null || ms === undefined) return '';
  const neg = ms < 0; const a = Math.abs(ms);
  const t = tenths ? Math.round(a / 100) : Math.floor(a / 1000) * 10;
  const h = Math.floor(t / 36000), m = Math.floor((t % 36000) / 600), s = Math.floor((t % 600) / 10), d = t % 10;
  return (neg ? '−' : '') + (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0') + (tenths ? '.' + d : '');
};
export const clock = (ms: number | null) => ms === null ? '' : new Date(ms).toLocaleTimeString('cs-CZ', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

/** 2.9.78: klepnutý dojezd v rozjížďce → signál pro kamery (natáčení podle dojezdů). Jen online, bez fronty; nejvýš 2× za s, poslední stav vždy. */
const pings: Record<string, { n: number; of: number; t: number; tm: number }> = {};
export function finPing(startId: string, n: number, of: number) {
  const p = pings[startId] ??= { n: -1, of, t: 0, tm: 0 };
  if (p.n === n) return;
  p.n = n; p.of = of;
  const send = () => { p.t = Date.now(); p.tm = 0; if (!navigator.onLine || !raceId.value) return; call('camFinPing', { race_id: raceId.value, start_id: startId, n: p.n, of: p.of }).catch(() => {}); };
  if (Date.now() - p.t >= 500) send(); else if (!p.tm) p.tm = window.setTimeout(send, 500);
}
