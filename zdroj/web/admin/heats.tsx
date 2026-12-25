import { useEffect, useRef, useState } from 'preact/hooks';
import { ApiError, call, type Ret } from '../shared/api';
import { inkOn } from '../shared/color';
import { addTexts, lang, t } from '../shared/i18n';
import { ulid } from '../shared/ulid';
import { PhotoFinishSheet, ProposalBox, type Proposal } from './videos';
import { Button, Field, Select, Sheet, toast, toastErr, ask } from '../shared/ui';
import type { Race } from './races';
import { PageHead } from './shell';
import { Racer, ResFlag } from './kit';
import { Icon } from './icons';
import { seedChoice } from './desk';
import { PrintHeatsSheet, printHeats } from './printheats';
import { sortDrag } from './sortdrag';
import { FormatBoard } from './format';
import { flashStarts, LiveBadge, markFinished, useLive, type Live } from './live';
export { FormatForm } from './format';

/** Záložka Rozjížďky: formát disciplíny, plány skupin, nasazení, výsledky rozjížděk, další kolo, pořadí. */
type HEv = Ret<'heatsState'>['heats'][number];
type Grp = HEv['groups'][number];
type Start = HEv['starts'][number];
type Plan = NonNullable<Grp['plan']>;
type Sched = Ret<'heatsState'>['schedule'][number];

export const fmtMs = (ms: number | null) => {
  if (ms === null || ms === undefined) return '';
  const t10 = Math.round(ms / 100);
  const h = Math.floor(t10 / 36000), m = Math.floor((t10 % 36000) / 600), s = Math.floor((t10 % 600) / 10), d = t10 % 10;
  return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0') + '.' + d;
};
/** „1:02.3“, „62.3“, „1:02:03“ → ms; prázdné → null; neplatné → NaN. */
export const parseMs = (v: string): number | null => {
  const s = v.trim().replace(',', '.');
  if (!s) return null;
  const parts = s.split(':');
  if (parts.length > 3 || parts.some(p => !/^\d+(\.\d+)?$/.test(p))) return NaN;
  let sec = 0;
  for (const [i, p] of parts.entries()) { if (i > 0 && Number(p) >= 60) return NaN; sec = sec * 60 + Number(p); }
  return Math.round(sec * 10) * 100;
};

/** Popis plánu ze struktury (česky i anglicky). */
export function planText(p: Plan | null): string {
  if (!p) return '';
  const parts = p.rounds.map((r, i) => `${r.type === 'semi' ? t('hz.semi') : p.rounds.length >= 3 ? t('hz.qual_n', { n: i + 1 }) : t('hz.heats')} ${r.heats.length}× (${[...new Set(r.heats)].join(', ')})`);
  parts.push(t('hz.finals') + ' ' + p.finals.map((f, i) => String.fromCharCode(65 + i) + ' ' + f.n).join(' + '));
  return parts.join(' → ');
}

export type ResRow = { id: string; place: number | null; time: number | null; status: string };
/** Zápis výsledků rozjížděk z administrace (událost result – nahradí dosavadní výsledky rozjížďky). Vrací chybu první odmítnuté. */
export async function pushResults(raceId: string, eventId: string, items: { startId: string; rows: ResRow[] }[]): Promise<string> {
  const res = await call('timingPush', { race_id: raceId, device: { id: dev(), name: 'admin' },
    events: items.map((x, i) => ({ id: ulid(), event_id: eventId, type: 'result' as const, start_id: x.startId, at_raw: Date.now(), offset: 0, seq: i, entrant_id: null, data: { rows: x.rows } })) });
  const bad = res.results.find(r => !r.ok);
  if (bad) throw new Error(bad.msg);
  return res.results[res.results.length - 1]?.msg ?? '';
}
/** 2.9.68: potvrzení výsledku rozjížďky z administrace (výsledek uložený v telefonu „K potvrzení“). */
export async function confirmStart(raceId: string, eventId: string, startId: string) {
  const res = await call('timingPush', { race_id: raceId, device: { id: dev(), name: 'admin' },
    events: [{ id: ulid(), event_id: eventId, type: 'confirm' as const, start_id: startId, at_raw: Date.now(), offset: 0, seq: 0, entrant_id: null, data: {} }] });
  const bad = res.results.find(r => !r.ok);
  if (bad) throw new Error(bad.msg);
}
/** Časovaná jízda: pořadí podle času (bez stavu). */
export const placeByTime = (rows: ResRow[]) => { rows.filter(x => x.time !== null && !x.status).sort((a, b) => a.time! - b.time!).forEach((x, i) => { x.place = i + 1; }); rows.filter(x => x.time === null || x.status).forEach(x => { x.place = null; }); return rows; };

let device = '';
export function adminDevice() { return dev(); }
function dev() {
  if (device) return device;
  try { device = localStorage.getItem('sup2-admin-device') || ''; } catch { /* bez úložiště */ }
  if (!device) { device = ulid(); try { localStorage.setItem('sup2-admin-device', device); } catch { /* bez úložiště */ } }
  return device;
}

/**
 * Sprint / Technical (2.7.1, rozvržení jako 0.21): přepínač Rozjížďky | Formát. Rozjížďky po kategoriích (sloupce kol, plánovaná kola
 * podle harmonogramu) nebo podle harmonogramu (všechny jízdy disciplíny i prone v pořadí); Formát = pravidla pro všechny a karty kategorií.
 */
export function HeatsTab({ race, base, sub }: { race: Race; base: 'S' | 'T'; sub?: string }) {
  const [hs, setHs] = useState<HEv[] | null>(null);
  const [sc, setSc] = useState<Sched | null>(null);
  const [code, setCode] = useState('');
  const [mode, setMode] = useState<'' | 'heats' | 'format'>('');
  const [fresh, setFresh] = useState<HEv[] | null>(null);   // novější stav, který čeká na zavření okna (kontrola souběžného zápisu)
  const hsRef = useRef<HEv[] | null>(null);
  const mine = (r: Ret<'heatsState'>) => r.heats.filter(h => h.code === base || h.code === 'P' + base);
  const load = () => call('heatsState', { race_id: race.id }).then(r => {
    const n = mine(r);
    markFinished(hsRef.current ? hsRef.current.flatMap(h => h.starts) : null, n.flatMap(h => h.starts));
    hsRef.current = n; setHs(n); setFresh(null); setSc(r.schedule.find(x => x.base === base) ?? null);
  }).catch(toastErr);
  useEffect(() => { hsRef.current = null; load(); }, [race.id, base]);
  // 2.9.67: živá aktualizace – zápisy z telefonů se objeví do pár sekund
  const live = useLive(race.id, load, { onPending: () => { call('heatsState', { race_id: race.id }).then(r => setFresh(mine(r))).catch(() => {}); } });
  const title = base === 'S' ? t('rt.sprint') : t('rt.technical');
  if (!hs) return <PageHead title={title} />;
  if (!hs.length) return <><PageHead title={title} /><div class="banner warn">{t('hz.none')}</div></>;
  const ev = hs.find(h => h.code === code) ?? hs[0];
  const m = mode || 'heats';   // 2.9.94: výchozí vždy Rozjížďky (dřív Formát, dokud nic nebylo nasazené)
  return (
    <div class="stack" id="heats">
      <PageHead title={title}>
        <LiveBadge live={live} />
        <div class="seg" role="tablist" id="hz-mode">{(['heats', 'format'] as const).map(k => <button type="button" role="tab" class={m === k ? 'on' : ''} aria-selected={m === k} data-m={k} onClick={() => setMode(k)}>{t('hz.m_' + k)}</button>)}</div>
      </PageHead>
      {hs.length > 1 && <div class="seg" role="group" id="hz-evs">{hs.map(h => <button type="button" class={h.id === ev.id ? 'on' : ''} aria-pressed={h.id === ev.id} onClick={() => setCode(h.code)} data-ev={h.code}>{(lang.value === 'en' && h.name_en) || h.name}</button>)}</div>}
      {m === 'heats' ? <HeatsBoard race={race} hs={hs} ev={ev} sc={sc} reload={load} toFormat={() => setMode('format')} sub={sub} fresh={fresh} live={live} /> : <FormatBoard race={race} ev={ev} reload={load} />}
    </div>
  );
}

type Item = Sched['items'][number];
const kindOf = (type: string) => type === 'final' ? 'final' : type === 'semi' ? 'semi' : 'heat';

/** 2.9.67: zapamatovaný pohled rozjížděk (v tomto prohlížeči, zvlášť Sprint a Technical) a sledování aktuální rozjížďky. */
const VKEY = (b: string) => 'sup2-hz-view-' + b;
const FKEY = 'sup2-hz-follow';
const lsGet = (k: string) => { try { return localStorage.getItem(k) ?? ''; } catch { return ''; } };
const lsSet = (k: string, v: string) => { try { localStorage.setItem(k, v); } catch { /* bez úložiště */ } };
const SUBV: Record<string, 'cat' | 'sch'> = { kategorie: 'cat', harmonogram: 'sch' };

function HeatsBoard({ race, hs, ev, sc, reload, toFormat, sub, fresh, live }: { race: Race; hs: HEv[]; ev: HEv; sc: Sched | null; reload: () => void; toFormat: () => void; sub?: string; fresh: HEv[] | null; live: Live }) {
  const base = ev.code.replace(/^P/, '');
  const view: 'cat' | 'sch' = SUBV[sub ?? ''] ?? (lsGet(VKEY(base)) === 'sch' ? 'sch' : 'cat');
  const setView = (v: 'cat' | 'sch') => {
    lsSet(VKEY(base), v);
    location.hash = `#race/${race.id}/${base === 'S' ? 'sprint' : 'technical'}/${v === 'sch' ? 'harmonogram' : 'kategorie'}`;
  };
  const [follow, setFollow] = useState(lsGet(FKEY) === '1');
  const [edit, setEdit] = useState<{ ev: HEv; s: Start } | null>(null);
  const [pr, setPr] = useState(false);
  const seedAll = async () => {
    const ch = await seedChoice(race, ev.id);   // 2.9.89: nepřipravení (číslo, zaplaceno, prezentace)
    if (!ch) return;
    const all = ch === 'all';
    try { const r = await call('heatsSeed', { race_id: race.id, event_id: ev.id, all }); toast(r.message); reload(); }
    catch (e) {
      if (e instanceof ApiError && e.code === 'CONFLICT' && await ask(e.message)) { try { const r = await call('heatsSeed', { race_id: race.id, event_id: ev.id, force: true, all }); toast(r.message); reload(); } catch (e2) { toastErr(e2); } }
      else toastErr(e);
    }
  };
  // 2.9.48: para jízdy para závodu sem nepatří – jsou samostatně v záložce Para s vlastním číslováním
  const all = hs.flatMap(h => h.starts.filter(s => !s.para).map(s => ({ ev: h, s }))).sort((a, b) => a.s.seq - b.s.seq);
  const next = all.find(x => !x.s.done);
  const waiting = all.filter(x => x.s.conf === 'wait');   // 2.9.68: výsledky čekající na potvrzení (výrazně)
  // 2.8.19: aktuální rozjížďka = spuštěná a nedojetá, jinak první nedojetá podle harmonogramu (orámovaná)
  const curId = (all.find(x => x.s.at !== null && !x.s.done) ?? next)?.s.id ?? '';
  // souběžný zápis: rozjížďka otevřená k zápisu se mezitím změnila (telefon, jiný uživatel)
  const freshS = edit && fresh ? fresh.flatMap(h => h.starts).find(x => x.id === edit.s.id) : undefined;
  const sig = (x: Start) => JSON.stringify([x.done, x.at, x.rows.map(r => [r.id, r.place, r.status, r.time])]);
  const stale = !!(edit && freshS && sig(freshS) !== sig(edit.s));
  // 📍 sledovat aktuální: po každé obnově posunout na rozjížďku na řadě
  useEffect(() => {
    if (!follow || view !== 'sch' || !curId) return;
    document.querySelector<HTMLElement>(`#hz-bysched [data-sid="${curId}"]`)?.scrollIntoView({ block: 'center', behavior: 'smooth' });
  }, [follow, view, curId, live.at]);
  const codes = hs.map(h => h.code);
  const planned = (sc?.items ?? []).filter(x => x.planned && codes.includes(x.code));
  const b = ev.base;
  const fmt = b.format === 'B' ? t('hz.f_b') : t('hz.f_a');
  const custom = ev.groups.filter(g => Object.keys(g.over).length).map(g => g.name);
  return (
    <div class="stack">
      <div class="card stack" id="hz-groups">
        <div class="row">
          <div class="seg" role="group">{(['cat', 'sch'] as const).map(k => <button type="button" class={view === k ? 'on' : ''} aria-pressed={view === k} onClick={() => setView(k)} data-view={k}>{t('hz.v_' + k)}</button>)}</div>
          {view === 'sch' && <label class="check small" title={t('hz.follow_t')}><input type="checkbox" id="hz-follow" checked={follow} onChange={e => { const v = (e.target as HTMLInputElement).checked; setFollow(v); lsSet(FKEY, v ? '1' : ''); }} /> {t('hz.follow')}</label>}
          <span class="grow" />
          <Button onClick={seedAll} id="hz-seed-all" disabled={!ev.groups.some(x => x.n)}>{ev.starts.length ? t('hz.reseed_all') : t('hz.seed_all')}</Button>
          <a class="btn" href={`#race/${race.id}/schedule`}>{t('hz.to_sched')}</a>
          <Button onClick={() => setPr(true)} id="hz-print" disabled={!all.length}><Icon name="print" size={16} /> {t('hz.print')}</Button>
        </div>
        <p class="small muted" style={{ margin: 0 }}>{t('hz.fmt_line', { f: fmt, n: b.size })}{b.finals ? ' · ' + t('hz.fmt_finals', { n: b.finals }) : ''}{b.ll ? ' · ' + t('hz.fmt_ll', { n: b.ll }) : ''}{sc?.end ? ' · ' + t('sch.end_est', { e: sc.end }) : ''} · <a href="#" onClick={e => { e.preventDefault(); toFormat(); }}>{t('hz.change')}</a>
          {custom.length > 0 && <><br />{t('hz.custom', { l: custom.join(', ') })}</>}</p>
        {waiting.length > 0 && <div class="banner warn hz-waitbar" id="hz-waitbar"><b>⚠ {t('hz.wait_n', { n: waiting.length })}</b>
          <span class="grow">{waiting.map(x => <a href="#" class="hz-waitlink" onClick={e => { e.preventDefault(); document.querySelector<HTMLElement>(`[data-sid="${x.s.id}"]`)?.scrollIntoView({ block: 'center', behavior: 'smooth' }); }}>{t('hz.no', { n: x.s.seq })} · {x.s.grp_name} · {x.s.name}{x.s.hold ? ' (' + t('hz.hold_' + x.s.hold) + ')' : ''}</a>)}</span>
          <a class="btn small" href={`#race/${race.id}/results/zapis`}>{t('hz.to_entry')}</a></div>}
        {next && <div class="nextbar" id="hz-next"><b>▶ {t('hz.next')}:</b> <span class="grow">{t('hz.no', { n: next.s.seq })} · {next.s.grp_name} · {next.s.name}{next.s.time ? ' · ' + next.s.time : ''}</span>
          <Button variant="primary" onClick={() => setEdit(next)}>{t('hz.write')}</Button></div>}
        {ev.groups.some(g => g.para_run && (g.n || g.rounds)) && <p class="small muted" id="hz-para" style={{ margin: 0 }}>♿ {t('hz.para_apart')} <a href={`#race/${race.id}/para/${ev.code}`}>{t('hz.para_go')}</a></p>}
      </div>
      {view === 'cat'
        ? ev.groups.filter(g => (g.n || g.rounds) && !g.para_run).map(g => <GroupView race={race} ev={ev} g={g} curId={curId} planned={planned.filter(x => x.grp === g.key && x.code === ev.code)} reload={reload} onEdit={s => setEdit({ ev, s })} />)
        : <div class="hz-grid" id="hz-bysched">
            {[...all.map(x => ({ seq: x.s.seq, el: <HeatCard race={race} ev={x.ev} s={x.s} grp cur={x.s.id === curId} onEdit={() => setEdit(x)} reload={reload} /> })),
              ...planned.map(x => ({ seq: x.seq, el: <PlanCard x={x} grp /> }))].sort((a, c) => a.seq - c.seq).map(x => x.el)}
          </div>}
      {edit && <ResultSheet race={race} ev={edit.ev} s={edit.s} stale={stale} onClose={() => { setEdit(null); reload(); }} onSaved={() => { setEdit(null); reload(); }} />}
      {pr && <PrintHeatsSheet race={race} title={hs.map(h => (lang.value === 'en' && h.name_en) || h.name).join(' + ')} items={all} onClose={() => setPr(false)} />}
    </div>
  );
}

async function advance(race: Race, ev: HEv, g: Grp, reload: () => void) {
  try { const r = await call('heatsAdvance', { race_id: race.id, event_id: ev.id, grp: g.key }); toast(r.message); reload(); } catch (e) { toastErr(e); }
}

function PlanCard({ x, grp }: { x: Item; grp?: boolean }) {
  return <div class="hz-heat plan"><div class="row"><b class="grow">{t('hz.no', { n: x.seq })} · {x.name}</b><small class="mono">{x.time}</small></div>
    {grp && <small class="muted">{x.grp_name}</small>}<small class="muted">{t('hz.planned_hint')}</small></div>;
}

function HeatCard({ race, ev, s, grp, cur, onEdit, reload }: { race: Race; ev: HEv; s: Start; grp?: boolean; cur?: boolean; onEdit: () => void; reload: () => void }) {
  const [mv, setMv] = useState<string | null>(null);
  const E = ev.entrants;
  const rows = s.done ? [...s.rows].sort((a, b) => (a.place ?? 99) - (b.place ?? 99) || a.pos - b.pos) : [...s.rows].sort((a, b) => a.pos - b.pos);
  return (
    <div class={'hz-heat ' + kindOf(s.type) + (s.done ? ' done' : cur ? ' cur' : s.at ? ' live' : '') + (s.conf === 'wait' ? ' waitc' : '') + (flashStarts.value.has(s.id) ? ' flash' : '')} data-start={s.name} data-sid={s.id} onDblClick={onEdit}>
      {s.conf === 'wait' && <div class="hz-waittag" data-wait={s.name}>⚠ {t('hz.wait_big')}{s.hold ? ' · ' + t('hz.hold_' + s.hold) : ''}{s.hold_note ? ' – ' + s.hold_note : ''}
        <span class="grow" /><Button size="small" variant="primary" data-confirm={s.name} onClick={async e => { e.stopPropagation(); try { await confirmStart(race.id, ev.id, s.id); toast(t('hz.confirmed')); reload(); } catch (er) { toastErr(er); } }}>✓ {t('hz.confirm')}</Button></div>}
      {cur && !s.done && <div class="hz-curtag">▶ {s.at !== null ? t('hz.running') : t('hz.next')}</div>}
      <div class="row hz-hh"><b class="grow">{t('hz.no', { n: s.seq })} · {s.name}</b>{grp && <small class="muted">{s.grp_name}</small>}<small class="mono">{s.time}</small>{s.done && (s.conf === 'wait' ? <span class="badge warn hz-wait" title={t('hz.wait_t')}>⚠ {t('hz.wait')}</span> : <span class="badge good">✓</span>)}</div>
      <table class="hz-lanes"><tbody>{rows.map(x => (
        <tr data-row={E[x.id]?.bib ?? ''}>
          <td class="num muted">{s.done ? (x.status || (x.place ? x.place + '.' : '')) : x.pos}</td>
          <td class="hz-nm"><Racer id={x.id} bib={E[x.id]?.bib ?? null} color={E[x.id]?.color} first={E[x.id]?.first} last={E[x.id]?.last} club={E[x.id]?.club} extra={x.ll ? 'LL' : undefined} /></td>
          <td class="num small">{x.status && s.done ? '' : fmtMs(x.time)}{x.mk && <span class={'mk mk-' + x.mk.replace(/[^a-zA-Z]/g, '')}>{x.mk === 'Y' ? '✓' : x.mk}</span>}</td>
          {!s.touched && <td>{!x.ll && <button type="button" class="mvbtn" title={t('hz.move_hint')} aria-label={t('hz.move_hint')} onClick={() => setMv(x.id)}>⇄</button>}</td>}
        </tr>))}</tbody></table>
      <div class="row hz-foot"><small class="muted grow">{t('hz.card_hint')}</small>
        <button type="button" class="btn small" title={t('hz.print_one')} aria-label={t('hz.print_one')} data-print-one={s.name} onClick={() => printHeats(race, [{ ev, s }])}><Icon name="print" size={14} /></button>
        <Button size="small" onClick={onEdit} data-edit={s.name}>{t('hz.results')}</Button></div>
      {mv && <MoveSheet race={race} ev={ev} s={s} id={mv} onClose={() => setMv(null)} onDone={() => { setMv(null); reload(); }} />}
    </div>
  );
}

function GroupView({ race, ev, g, curId, planned, reload, onEdit }: { race: Race; ev: HEv; g: Grp; curId: string; planned: Item[]; reload: () => void; onEdit: (s: Start) => void }) {
  const [add, setAdd] = useState<string | null>(null);
  const [st, setSt] = useState(false);
  const starts = ev.starts.filter(s => s.grp === g.key);
  const E = ev.entrants;
  type Col = { key: string; round: number; final: boolean; starts: Start[]; plan: Item[] };
  const cols: Col[] = [];
  const col = (round: number, final: boolean) => {
    const key = final ? 'F' : 'R' + round;
    let c = cols.find(x => x.key === key);
    if (!c) { c = { key, round, final, starts: [], plan: [] }; cols.push(c); }
    return c;
  };
  starts.forEach(s => col(s.round, s.type === 'final').starts.push(s));
  planned.forEach(x => col(x.round, x.type === 'final').plan.push(x));
  cols.sort((a, b) => (a.final ? 1 : 0) - (b.final ? 1 : 0) || a.round - b.round);
  const seed = async (force = false, all?: boolean) => {
    if (all === undefined) { const ch = await seedChoice(race, ev.id, g.key); if (!ch) return; all = ch === 'all'; }   // 2.9.89
    try { const r = await call('heatsSeed', { race_id: race.id, event_id: ev.id, grp: g.key, force, all }); toast(r.message); reload(); }
    catch (e) { if (e instanceof ApiError && e.code === 'CONFLICT' && await ask(e.message)) seed(true, all); else toastErr(e); }
  };
  const undo = async (force = false) => {
    if (!force && !await ask(t('hz.undo_q'))) return;
    try { const r = await call('heatsUndo', { race_id: race.id, event_id: ev.id, grp: g.key, force }); toast(r.message); reload(); }
    catch (e) { if (e instanceof ApiError && e.code === 'CONFLICT' && await ask(e.message)) undo(true); else toastErr(e); }
  };
  const name = (id: string) => { const x = E[id]; return x ? `${x.last} ${x.first}` : '?'; };
  return (
    <section class="card stack hz-group" data-group={g.name}>
      <div class="row"><h2 class="grow display-s">{g.name} <small class="muted">{g.rounds ? t('hz.n_in', { n: g.n }) : t('hz.to_seed', { n: g.n })}</small></h2>
        {g.rounds > 0 && <Button size="small" onClick={() => setSt(!st)} data-standings={g.name}>{g.standings.complete ? t('hz.res_final') : t('hz.res_prov')}</Button>}
        <Button size="small" onClick={() => seed()} data-seed={g.name}>{g.rounds ? t('hz.reseed') : t('hz.seed')}</Button>
        {g.rounds > 1 && <Button size="small" onClick={() => undo()} data-undo={g.name}>↶ {t('hz.undo')}</Button>}
        {g.can_advance && <Button size="small" variant="primary" onClick={() => advance(race, ev, g, reload)} data-advance={g.name}>{t('hz.advance')}</Button>}</div>
      {g.unseeded.length > 0 && <div class="banner warn small hz-unseeded">{t('hz.unseeded2', { n: g.unseeded.length })} {g.unseeded.map(id => <button class="btn small" onClick={() => setAdd(id)} data-add={E[id]?.bib ?? ''}>+ {name(id)}</button>)}</div>}
      {!cols.length && <p class="muted small" style={{ margin: 0 }}>{g.cfg.run ? t('hz.runs', { n: g.cfg.rounds }) : g.cfg.points ? t('hz.points', { n: g.cfg.rounds }) : planText(g.plan) || t('hz.plan_auto')} · {t('hz.not_seeded')}</p>}
      {cols.length > 0 && <div class="hz-cols" style={{ gridTemplateColumns: `repeat(${cols.length}, minmax(250px, 1fr))` }}>{cols.map(c => {
        const n = c.starts.reduce((a, s) => a + s.rows.length, 0);
        const cnt = c.starts.length + c.plan.length;
        return (
          <div class="hz-col">
            <div class="hz-colh"><b class="display-xs">{c.final ? t('hz.finals_h') : t('hz.round_h', { r: c.round })}</b> <span class={'badge ' + (c.starts.length ? 'info' : '')}>{c.starts.length ? t('hz.seeded') : t('hz.plan_b')}</span>
              <div class="small muted">{n ? t('hz.n_in', { n }) + ' · ' : ''}{t('hz.n_heats', { n: cnt })}</div></div>
            {c.starts.sort((a, b) => a.seq - b.seq).map(s => <HeatCard race={race} ev={ev} s={s} cur={s.id === curId} onEdit={() => onEdit(s)} reload={reload} />)}
            {c.plan.sort((a, b) => a.seq - b.seq).map(x => <PlanCard x={x} />)}
          </div>);
      })}</div>}
      {st && g.rounds > 0 && <Standings g={g} E={E} />}
      {add && <AddSheet race={race} ev={ev} id={add} onClose={() => setAdd(null)} onDone={() => { setAdd(null); reload(); }} />}
    </section>
  );
}

/** Harmonogram dne (Sprint, Technical): pořadí jízd, časy, posun, nastavení dne. */
export function ScheduleTab({ race }: { race: Race }) {
  const [sch, setSch] = useState<Sched[] | null>(null);
  const [base, setBase] = useState('');
  const load = () => call('heatsState', { race_id: race.id }).then(r => setSch(r.schedule)).catch(toastErr);
  useEffect(() => { load(); }, [race.id]);
  const live = useLive(race.id, load);   // 2.9.67
  const sc = sch?.find(x => x.base === base) ?? sch?.[0];
  return (
    <div class="stack">
      <PageHead title={t('rt.schedule')}>
        <LiveBadge live={live} />
        {sch && sch.length > 1 && <div class="seg" role="group">{sch.map(x => <button type="button" class={x === sc ? 'on' : ''} aria-pressed={x === sc} onClick={() => setBase(x.base)} data-sch={x.base}>{t('sch.title_' + x.base)}</button>)}</div>}
      </PageHead>
      {sch && !sc && <div class="banner warn">{t('hz.none')}</div>}
      {/* 2.8.23: key – při přepnutí Sprint / Technical se formulář nastavení načte znovu (dřív zůstaly hodnoty předchozí disciplíny) */}
      {sc && <ScheduleView key={sc.base} race={race} sc={sc} reload={load} />}
    </div>
  );
}

function MoveSheet({ race, ev, s, id, onClose, onDone }: { race: Race; ev: HEv; s: Start; id: string; onClose: () => void; onDone: () => void }) {
  const E = ev.entrants;
  const others = ev.starts.filter(x => x.grp === s.grp && x.round === s.round && x.id !== s.id);
  const go = async (to: string) => {
    try { const r = await call('heatsMove', { race_id: race.id, event_id: ev.id, entry_id: id, start_id: to }); toast(r.message); onDone(); } catch (e) { toastErr(e); }
  };
  return (
    <Sheet title={t('hz.move_title', { n: `${E[id]?.bib ?? ''} ${E[id]?.last ?? ''}` })} onClose={onClose} actions={<Button onClick={onClose}>{t('cancel')}</Button>}>
      <p class="small muted">{t('hz.move_text', { h: s.name })}</p>
      <div class="stack" id="hz-move">{others.map(x => <Button disabled={x.touched} onClick={() => go(x.id)} data-to={x.name}>{x.name} · {t('hz.n_in', { n: x.rows.length })}{x.touched ? ' · ' + t('hz.raced') : ''}</Button>)}</div>
    </Sheet>
  );
}

function AddSheet({ race, ev, id, onClose, onDone }: { race: Race; ev: HEv; id: string; onClose: () => void; onDone: () => void }) {
  const E = ev.entrants;
  const [o, setO] = useState<Ret<'heatsAddOptions'> | null>(null);
  const [pick, setPick] = useState<Record<number, string>>({});
  useEffect(() => { call('heatsAddOptions', { race_id: race.id, event_id: ev.id, entry_id: id }).then(r => { setO(r); setPick(Object.fromEntries(r.rounds.map(x => [x.round, x.suggest]))); }).catch(toastErr); }, [id]);
  const go = async () => {
    try { const r = await call('heatsAdd', { race_id: race.id, event_id: ev.id, entry_id: id, start_ids: Object.values(pick) }); toast(r.message); onDone(); } catch (e) { toastErr(e); }
  };
  return (
    <Sheet title={t('hz.add_title', { n: `${E[id]?.bib ?? ''} ${E[id]?.last ?? ''} ${E[id]?.first ?? ''}` })} onClose={onClose}
      actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" disabled={!o || !!o.blocked} onClick={go} id="hz-add-go">{t('hz.add_go')}</Button></>}>
      {o?.blocked && <div class="banner warn">{o.blocked}</div>}
      <div class="stack" id="hz-add">{o?.rounds.map(r => (
        <fieldset class="field"><span>{t('hz.round_h', { r: r.round })}</span>
          {r.heats.map(h => <label class="check"><input type="radio" name={'r' + r.round} disabled={h.touched} checked={pick[r.round] === h.id} onChange={() => setPick({ ...pick, [r.round]: h.id })} />
            {h.name} · {t('hz.n_in', { n: h.n })}{h.id === r.suggest ? ' · ' + t('hz.rec') : ''}{h.touched ? ' · ' + t('hz.raced') : ''}</label>)}
        </fieldset>))}</div>
    </Sheet>
  );
}

/** Harmonogram dne: nastavení časů a délek jízd, pořadí skupin, jízdy s časy a ručním pořadím, zpoždění. */
function ScheduleView({ race, sc, reload }: { race: Race; sc: Sched; reload: () => void }) {
  const c = sc.cfg;
  const L = c.laps['*'] ?? {};
  const [f, setF] = useState({ start: c.start, step: String(c.step || ''), change: String(c.change || ''), pause_from: c.pause_from, pause_to: c.pause_to, mode: c.mode,
    rest: String(c.rest || ''), end: c.end,
    R1: c.roundStart.R1 ?? '', R2: c.roundStart.R2 ?? '', SFt: c.roundStart.SF ?? '', F: c.roundStart.F ?? '' });
  // 2.9.4 (jako 0.21): kola okruhu pro každé konané finále (A, B, C…); nižší finále bez hodnoty jede jako B
  const maxF = Math.max(2, ...sc.items.filter(x => x.type === 'final').map(x => x.heat));
  const KINDS = ['R', 'SF', ...Array.from({ length: Math.min(10, maxF) }, (_, i) => String.fromCharCode(65 + i))];
  const lowF = (k: string) => k.length === 1 && k > 'B';
  const [all, setAll] = useState<Record<string, string>>(() => Object.fromEntries(['mpl', ...KINDS].map(k => {
    const v = (L as Record<string, number | undefined>)[k];
    return [k, k === 'mpl' ? (v ? String(v) : '') : lowF(k) ? (v !== undefined ? String(v) : '') : String(v ?? 1)];
  })));
  const [laps, setLaps] = useState<Record<string, Record<string, string>>>(() => Object.fromEntries(sc.groups.map(g => [g.key, Object.fromEntries(['mpl', ...KINDS].map(k => [k, String((c.laps[g.key] as Record<string, number> | undefined)?.[k] ?? '')]))])));
  const lapPh = (g: string, k: string) => { const own = laps[g] ?? {}; return k === 'mpl' ? (all.mpl || '–') : (all[k] || (lowF(k) ? (own.B || all.B || '1') : '1')); };
  const [open, setOpen] = useState(!c.start);
  const set = (k: keyof typeof f) => (v: string) => setF({ ...f, [k]: v });
  const n = (v: string) => (parseInt(v) || 0);
  const save = async (order?: string[]) => {
    try {
      const lp: Record<string, Record<string, string>> = { '*': all };
      for (const [k, row] of Object.entries(laps)) if (Object.values(row).some(v => v !== '')) lp[k] = row;
      await call('scheduleSave', { race_id: race.id, base: sc.base as 'S', cfg: { start: f.start, step: n(f.step), change: n(f.change), pause_from: f.pause_from, pause_to: f.pause_to,
        mode: f.mode, rest: n(f.rest), end: f.end, laps: lp, roundStart: { R1: f.R1, R2: f.R2, SF: f.SFt, F: f.F }, ...(order ? { order } : {}) } });
      toast(t('saved')); reload();
    } catch (e) { toastErr(e); }
  };
  const op = async (args: Omit<Parameters<typeof call<'scheduleOrder'>>[1], 'race_id' | 'base'>) => {
    try { const r = await call('scheduleOrder', { race_id: race.id, base: sc.base as 'S', ...args }); if (r.message) toast(r.message); reload(); } catch (e) { toastErr(e); }
  };
  const order = sc.groups.map(g => g.key);
  const moveGroup = (i: number, d: number) => { const o = [...order]; const j = i + d; if (j < 0 || j >= o.length) return; [o[i], o[j]] = [o[j], o[i]]; save(o); };
  // 2.8.22: přetažení jízd a kategorií za úchyt ⠿ (jako 0.21); z klávesnice šipky na úchytu
  const tblRef = useRef<HTMLTableElement>(null), grpRef = useRef<HTMLDivElement>(null);
  const items = sc.items;
  const dropWhy = (i: number, p: number) => {
    const x = items[i], rest = items.filter((_, k) => k !== i);
    let last = -1; rest.forEach((y, k) => { if (y.started) last = k; });
    if (p <= last) return t('sch.no_before');
    const r = schRank(x);
    for (let k = 0; k < rest.length; k++) {
      const y = rest[k];
      if (y.code !== x.code || y.grp !== x.grp) continue;
      if ((k < p && schRank(y) > r) || (k >= p && schRank(y) < r)) return t('sch.rounds_seq', { g: x.grp_name });
    }
    return '';
  };
  const groups = sc.groups;
  const dragOpts = useRef({ items, dropWhy, op, order, save, groups });
  dragOpts.current = { items, dropWhy, op, order, save, groups };
  useEffect(() => {
    const tb = tblRef.current; if (!tb?.tBodies[0]) return;
    return sortDrag(tb.tBodies[0], 'tr[data-uid]', tb, () => {
      const o = dragOpts.current;
      return { label: i => `${o.items[i].grp_name} · ${o.items[i].name}`, check: o.dropWhy, bad: m => toast(m, { err: true }),
        drop: (i, gap) => o.op({ op: 'place', uid: o.items[i].uid, before: gap < o.items.length ? o.items[gap].uid : '' }) };
    });
  }, []);
  useEffect(() => {
    const el = grpRef.current; if (!el) return;
    return sortDrag(el, '[data-g]', el, () => {
      const o = dragOpts.current;
      return { label: i => o.groups[i]?.name ?? '', check: () => '', bad: () => {},
        drop: (i, gap) => { const x = [...o.order]; const [g] = x.splice(i, 1); x.splice(gap > i ? gap - 1 : gap, 0, g); o.save(x); } };
    });
  }, [open]);
  const gripKey = (e: KeyboardEvent, fn: (d: number) => void) => { if (e.key === 'ArrowUp' || e.key === 'ArrowDown') { e.preventDefault(); fn(e.key === 'ArrowUp' ? -1 : 1); } };
  return (
    <div class="stack" id="sch">
      <div class="card stack">
        <div class="row"><h2 class="grow" style={{ margin: 0 }}>{t('sch.params')} · {t('sch.title_' + sc.base)}</h2>
          {sc.end && <span class="small muted">{t('sch.end_est', { e: sc.end })}</span>}
          <Button onClick={() => setOpen(!open)} id="sch-toggle">⚙ {t('sch.settings')}</Button></div>
        {open && <div class="stack" id="sch-form">
          <div class="grid3">
            <Field label={t('sch.start')} name="start" value={f.start} onInput={set('start')} placeholder="10:00" />
            <Field label={t('sch.step')} name="step" value={f.step} onInput={set('step')} inputMode="numeric" hint={t('sch.step_hint')} />
            <Field label={t('sch.change')} name="change" value={f.change} onInput={set('change')} inputMode="numeric" hint={t('sch.change_hint')} />
            <Field label={t('sch.pause_from')} name="pause_from" value={f.pause_from} onInput={set('pause_from')} placeholder="12:00" />
            <Field label={t('sch.pause_to')} name="pause_to" value={f.pause_to} onInput={set('pause_to')} placeholder="13:00" />
            <Select label={t('sch.mode')} name="mode" value={f.mode} onInput={v => setF({ ...f, mode: v as 'group' })} options={[['group', t('sch.mode_group')], ['alt', t('sch.mode_alt')]]} />
            <Field label={t('sch.rest')} name="rest" value={f.rest} onInput={set('rest')} inputMode="numeric" hint={t('sch.rest_hint')} />
            <Field label={t('sch.end')} name="end" value={f.end} onInput={set('end')} placeholder="17:00" hint={t('sch.end_hint')} />
          </div>
          <b class="small">{t('sch.laps')}</b>
          <p class="small muted" style={{ margin: 0 }}>{t('sch.laps_hint')}</p>
          <div class="tablewrap"><table class="table" id="sch-laps"><thead><tr><th>{t('hz.group')}</th><th>{t('sch.mpl')}</th>{KINDS.map(k => <th title={k.length === 1 ? t('sch.final_k', { f: k }) : undefined}>{k}</th>)}</tr></thead>
            <tbody>
              <tr><td><b>{t('sch.all')}</b></td>{['mpl', ...KINDS].map(k => <td><input class="hz-in" name={'laps_' + k} value={all[k] ?? ''} placeholder={k === 'mpl' ? '–' : lowF(k) ? (all.B || '1') : '1'}
                onInput={e => setAll({ ...all, [k]: (e.target as HTMLInputElement).value })} /></td>)}</tr>
              {sc.groups.map(g => <tr data-lg={g.key}><td>{g.name}</td>{['mpl', ...KINDS].map(k => <td><input class="hz-in" data-lk={k} value={laps[g.key]?.[k] ?? ''} placeholder={lapPh(g.key, k)}
                onInput={e => setLaps({ ...laps, [g.key]: { ...laps[g.key], [k]: (e.target as HTMLInputElement).value } })} /></td>)}</tr>)}
            </tbody></table></div>
          <b class="small">{t('sch.round_start')}</b>
          <div class="grid3">{(['R1', 'R2', 'SFt', 'F'] as const).map(k => <Field label={k === 'SFt' ? 'SF' : k} name={'rs_' + k} value={f[k]} onInput={set(k)} placeholder="hh:mm" />)}</div>
          <div class="actions"><Button variant="primary" onClick={() => save()} id="sch-save">{t('save')}</Button></div>
          <b class="small">{t('sch.order')}</b>
          <div class="stack sch-groups" id="sch-groups" ref={grpRef}>{sc.groups.map((g, i) => <div class="row" data-g={g.key}>
            <span class="sgrip" data-grip tabIndex={0} role="button" title={t('sch.grip')} aria-label={t('sch.grip_g', { g: g.name })} onKeyDown={e => gripKey(e, d => moveGroup(i, d))}><span aria-hidden="true">⠿</span></span>
            <span class="grow">{i + 1}. {g.name}</span></div>)}</div>
        </div>}
      </div>
      <Timeline race={race} sc={sc} />
      {sc.warn.length > 0 && <div class="banner warn small">{sc.warn.map(w => <div>{w}</div>)}</div>}
      <div class="row">
        <Button size="small" onClick={() => op({ op: 'delay', minutes: 5 })} id="sch-delay5">+5 min</Button>
        <Button size="small" onClick={() => op({ op: 'delay', minutes: 10 })}>+10 min</Button>
        {c.delay > 0 && <Button size="small" onClick={() => op({ op: 'delay', reset: true })}>{t('sch.delay_reset', { m: c.delay })}</Button>}
        <span class="grow" />
        {c.manual.length > 0 && <Button size="small" onClick={() => op({ op: 'auto' })} id="sch-auto">{t('sch.auto_btn')}</Button>}
      </div>
      <p class="small muted" style={{ margin: 0 }}>{t('sch.drag_hint')}</p>
      <div class="card tablewrap"><table class="table sch-tbl" id="sch-items" ref={tblRef}>
        <thead><tr><th class="sgc" /><th class="num">#</th><th>{t('sch.time')}</th><th>{t('hz.group')}</th><th>{t('sch.race')}</th><th class="num">{t('hz.n')}</th><th>{t('sch.check')}</th></tr></thead>
        <tbody>{sc.items.map(x => { const nt = schNote(x); return (
          <tr class={(x.live && !x.done ? 'sch-cur ' : '') + (x.done ? 'sch-done ' : '') + (x.bad ? 'sch-bad' : x.warn ? 'sch-warn' : '')} data-uid={x.uid}>
            <td class="sgc">{x.started ? <span class="sgrip off" aria-hidden="true">🔒</span>
              : <span class="sgrip" data-grip tabIndex={0} role="button" title={t('sch.grip')} aria-label={t('sch.grip_r', { r: `${x.grp_name} ${x.name}` })} data-drag={x.seq}
                onKeyDown={e => gripKey(e, d => op({ op: 'move', uid: x.uid, dir: d }))}><span aria-hidden="true">⠿</span></span>}</td>
            <td class="num">{x.seq}</td>
            <td class="nowrap">{x.pause && '☕ '}{x.time}{x.time && x.end ? <small class="muted">–{x.end}</small> : ''}</td>
            <td><span class="hdot" style={{ background: catColor(race, x.grp) }} aria-hidden="true" />{x.grp_name}{x.code.startsWith('P') ? <small class="muted"> · {x.code}</small> : ''}</td>
            <td>{x.name}{x.planned && <small class="muted"> · {t('sch.planned')}</small>}{x.laps ? <small class="muted"> · {t('sch.laps_n', { n: x.laps })}</small> : ''}</td>
            <td class="num">{x.n ?? ''}</td>
            <td class={'small sch-note ' + nt[0]} data-note={nt[0]}>{nt[0] === 'bad' || nt[0] === 'warn' ? '⚠ ' : ''}{nt[1]}</td>
          </tr>); })}</tbody>
      </table></div>
    </div>
  );
}

/** Barva kategorie = barva její sady startovních čísel (jako 0.21). */
const catColor = (race: Race, grp: string) => { const c = race.categories.find(c => c.id === grp); return race.groups.find(g => g.id === c?.group_id)?.color ?? '#cbd5e1'; };
/** Sloupec Kontrola (jako 0.21): problém, upozornění, odjeto, jede se, na řadě, odpočinek od předchozího kola kategorie. */
function schNote(x: Sched['items'][number]): [string, string] {
  if (x.bad) return ['bad', x.warn];
  if (x.warn) return ['warn', x.warn];
  if (x.done) return ['muted', t('sch.n_done')];
  if (x.started) return ['', t('sch.n_started')];
  if (x.live) return ['live', t('sch.n_live')];
  if (x.rest !== null && x.rest !== undefined) return ['muted', t('sch.n_rest', { m: x.rest })];
  return ['muted', ''];
}
const schRank = (x: { type: string; round: number }) => x.type === 'final' ? 1000 : x.type === 'semi' ? 500 : x.round;
const mins = (hm: string) => { const m = /^(\d{1,2}):(\d{2})/.exec(hm); return m ? Number(m[1]) * 60 + Number(m[2]) : null; };
const shortName = (x: Sched['items'][number]) => x.type === 'final' ? 'F' + String.fromCharCode(64 + x.heat) : x.type === 'semi' ? 'SF' + x.heat : x.type === 'pts' || x.type === 'run' ? x.round + '/' + x.heat : 'R' + (x.round > 1 ? x.round + '.' : '') + x.heat;

/** Časová osa dne: barevné bloky jízd (barva sady čísel kategorie), šířka podle délky, aktuální jízda zvýrazněná. */
function Timeline({ race, sc }: { race: Race; sc: Sched }) {
  const items = sc.items.filter(x => !x.pause && mins(x.time) !== null);
  if (!items.length) return null;
  const color = (grp: string) => catColor(race, grp);
  const t0 = mins(items[0].time)!;
  const last = items[items.length - 1];
  const t1 = Math.max(t0 + 30, mins(last.end || last.time)! + (last.end ? 0 : 5));
  const pct = (m: number) => ((m - t0) / (t1 - t0)) * 100;
  const hours: number[] = [];
  for (let h = Math.ceil(t0 / 60) * 60; h <= t1; h += 60) hours.push(h);
  const bad = sc.items.filter(x => x.warn).length;
  return (
    <div class="card stack tlcard" id="sch-timeline">
      <div class="row"><b class="mono big">{sc.items.filter(x => !x.pause).length}</b><span class="muted">{t('sch.tl_races')}</span>
        {sc.end && <><span class="muted">· {t('sch.tl_end')}</span><b class="mono big">{sc.end}</b></>}<span class="grow" />
        {bad ? <span class="warn-text small">⚠ {t('sch.tl_warn', { n: bad })}</span> : <span class="good-text small">✓ {t('sch.tl_ok')}</span>}</div>
      <div class="tl" role="img" aria-label={t('rt.schedule')}>
        {items.map(x => { const a = mins(x.time)!; const b = mins(x.end || '') ?? a + 5; const c = color(x.grp);
          return <span class={'tl-b' + (x.live ? ' live' : '') + (x.done ? ' done' : '') + (x.bad ? ' bad' : x.warn ? ' warn' : '')} style={{ left: pct(a) + '%', width: Math.max(0.6, pct(b) - pct(a)) + '%', background: c, color: inkOn(c) }}
            title={`${x.time} ${x.grp_name} · ${x.name}`}>{shortName(x)}</span>; })}
      </div>
      <div class="tl-axis">{hours.map(h => <span style={{ left: pct(h) + '%' }}>{Math.floor(h / 60)}:00</span>)}</div>
    </div>
  );
}

function Standings({ g, E }: { g: Grp; E: HEv['entrants'] }) {
  return (
    <div class="card stack" id="hz-standings">
      <h3 class="grphead">{t('hz.standings')} · {g.name} <ResFlag complete={g.standings.complete} /></h3>
      <div class="tablewrap"><table class="table">
        <thead><tr><th class="num">#</th><th colSpan={2}>{t('hz.name')}</th><th>{t('hz.detail')}</th></tr></thead>
        <tbody>{g.standings.rows.map(x => <tr data-st={E[x.entry_id]?.bib ?? ''}>
          <td class="num">{x.rank ?? (x.pos ? <span class="muted">{x.pos}</span> : '')}</td>
          <td colSpan={2}><Racer id={x.entry_id} bib={E[x.entry_id]?.bib ?? null} color={E[x.entry_id]?.color} first={E[x.entry_id]?.first} last={E[x.entry_id]?.last} club={E[x.entry_id]?.club} /></td>
          <td class="small">{x.detail}{x.status ? ' · ' + x.status : ''}</td></tr>)}</tbody>
      </table></div>
    </div>
  );
}

/**
 * Zápis výsledků rozjížďky (jako 0.21): klepání na závodníky v pořadí dojezdu (opětovné klepnutí pořadí zruší), tlačítko stavu přepíná
 * DNS → DNF → DSQ, čas (m:ss.d) rozhoduje při shodě umístění napříč rozjížďkami; para časovaná jízda = jen časy. Zpět / Vymazat.
 */
const ST_NEXT: Record<string, string> = { '': 'DNS', DNS: 'DNF', DNF: 'DSQ', DSQ: '' };
function ResultSheet({ race, ev, s, stale, onClose, onSaved }: { race: Race; ev: HEv; s: Start; stale?: boolean; onClose: () => void; onSaved: () => void }) {
  const E = ev.entrants;
  const run = s.type === 'run';
  const list = [...s.rows].sort((a, b) => a.pos - b.pos);
  const [order, setOrder] = useState<string[]>(() => s.rows.filter(r => r.place !== null && !r.status).sort((a, b) => a.place! - b.place!).map(r => r.id));
  const [status, setStatus] = useState<Record<string, string>>(() => Object.fromEntries(s.rows.map(r => [r.id, r.status as string])));
  const [time, setTime] = useState<Record<string, string>>(() => Object.fromEntries(s.rows.map(r => [r.id, fmtMs(r.time)])));
  const [busy, setBusy] = useState(false);
  const tap = (id: string) => { if (run || status[id]) return; setOrder(order.includes(id) ? order.filter(x => x !== id) : [...order, id]); };
  // 2.9.17: 📷 foto finiš – návrh pořadí (a časů) z videa z cíle ke schválení
  const [pfOpen, setPfOpen] = useState(false);
  const [prop, setProp] = useState<Proposal | null>(null);
  const names = Object.fromEntries(s.rows.map(r => [r.id, `${E[r.id]?.bib ?? '–'} ${E[r.id]?.last ?? ''} ${E[r.id]?.first ?? ''}`]));
  const applyProp = () => {
    if (!prop) return;
    const st2 = { ...status }; for (const id of prop.order) delete st2[id];
    setStatus(st2);
    setOrder([...prop.order, ...order.filter(x => !prop.order.includes(x) && !st2[x])]);
    if (prop.times && (run || s.timed)) { const tm = { ...time }; for (const [id, ms] of Object.entries(prop.times)) tm[id] = fmtMs(ms); setTime(tm); }
    setProp(null);
  };
  const cycle = (id: string) => { const st = ST_NEXT[status[id] || '']; setStatus({ ...status, [id]: st }); if (st) setOrder(order.filter(x => x !== id)); };
  const save = async () => {
    const out: ResRow[] = [];
    for (const r of list) {
      const st = status[r.id] || '';
      const tm = st ? null : parseMs(time[r.id] ?? '');
      if (tm !== null && Number.isNaN(tm)) { toast(t('hz.bad_time', { t: time[r.id] }), { err: true }); return; }
      const i = order.indexOf(r.id);
      out.push({ id: r.id, place: st || run || i < 0 ? null : i + 1, time: tm, status: st });
    }
    if (run) placeByTime(out);
    const missing = out.filter(x => (run ? x.time === null : x.place === null) && !x.status).length;
    if (missing && !await ask(t(run ? 'hz.missing_time' : 'hz.missing', { n: missing }))) return;
    setBusy(true);
    try { toast((await pushResults(race.id, ev.id, [{ startId: s.id, rows: out }])) || t('saved')); onSaved(); }
    catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  return (
    <Sheet title={`${s.grp_name} · ${s.name}`} onClose={onClose} wide actions={<>
      {!run && <Button onClick={() => setOrder(order.slice(0, -1))} id="hz-res-undo" disabled={!order.length}>↶ {t('hz.back')}</Button>}
      <Button onClick={() => { setOrder([]); setStatus({}); setTime({}); }} id="hz-res-clear">{t('hz.clear')}</Button>
      <span class="grow" /><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" busy={busy} onClick={save} id="hz-res-save">{t('hz.save_res')}</Button></>}>
      {stale && <div class="banner warn" id="hz-stale">⚠ {t('hz.stale')}</div>}
      <p class="small muted">{run ? t('hz.res_run_hint') : s.timed ? t('hz.res_hint') : t('hz.res_hint_untimed')}</p>
      {s.at !== null && <p class="small muted">{t('hz.res_start', { t: new Date(s.at).toLocaleTimeString('cs-CZ') })}</p>}
      {!run && <div class="row"><Button size="small" onClick={() => setPfOpen(true)} id="hz-pf">{t('pf.btn')}</Button></div>}
      {prop && <ProposalBox p={prop} names={names} current={order} onApply={applyProp} onDrop={() => setProp(null)} />}
      {pfOpen && <PhotoFinishSheet race={race} startId={s.id} title={`${s.grp_name} · ${s.name}`} order={order}
        racers={list.map(r => ({ id: r.id, bib: E[r.id]?.bib ?? null, name: `${E[r.id]?.last ?? ''} ${E[r.id]?.first ?? ''}` }))} onPropose={setProp} onClose={() => setPfOpen(false)} />}
      {!run && <p class="small" id="hz-res-order">{order.length ? t('hz.order') + ': ' + order.map(id => E[id]?.bib ?? '?').join(' → ') : ''}</p>}
      <table class="table rd" id="hz-res"><tbody>{list.map(r => {
        const i = order.indexOf(r.id); const st = status[r.id] || '';
        return (
          <tr data-res={E[r.id]?.bib ?? ''} class={'click' + (i >= 0 || st ? ' on' : '')} onClick={() => tap(r.id)}>
            <td class="num rd-pl"><b>{st ? '' : run ? '' : i >= 0 ? (i + 1) + '.' : ''}</b></td>
            <td><Racer bib={E[r.id]?.bib ?? null} color={E[r.id]?.color} first={E[r.id]?.first} last={E[r.id]?.last} club={E[r.id]?.club} extra={r.ll ? 'LL' : undefined} /></td>
            <td><button type="button" class={'btn small' + (st ? ' danger' : '')} name="status" onClick={e => { e.stopPropagation(); cycle(r.id); }}>{st || '—'}</button></td>
            {(run || s.timed) && <td><input class="hz-in w" name="time" value={time[r.id] ?? ''} disabled={!!st} placeholder="m:ss.d" onClick={e => e.stopPropagation()}
              onInput={e => setTime({ ...time, [r.id]: (e.target as HTMLInputElement).value })} /></td>}
          </tr>);
      })}</tbody></table>
    </Sheet>
  );
}

addTexts({
  'race.heats': 'Rozjížďky', 'hz.none': 'Závod nemá disciplínu s rozjížďkami (sprint, technical race).', 'hz.groups': 'Skupiny', 'hz.format': 'Formát',
  'hz.seed_all': 'Nasadit vše', 'hz.reseed_all': 'Přenasadit vše', 'hz.group': 'Skupina', 'hz.n': 'Závodníků', 'hz.plan': 'Plán', 'hz.state': 'Stav',
  'hz.runs': 'Časované jízdy ({n}×)', 'hz.points': 'Bodovaná kola ({n}×) → finále', 'hz.plan_auto': 'doporučený podle počtu', 'hz.refit': 'nasazeno podle jiného plánu',
  'hz.not_seeded': 'nenasazeno', 'hz.st_done': 'dojeto', 'hz.st_final': 'finále', 'hz.st_round': '{r}. kolo', 'hz.advance': 'Další kolo →',
  'hz.semi': 'Semifinále', 'hz.qual_n': '{n}. kvalifikace', 'hz.heats': 'Rozjížďky', 'hz.finals': 'finále',
  'hz.f_format': 'Formát', 'hz.f_a': 'A – vyřazovací (rozjížďky → finále)', 'hz.f_b': 'B – bodovaná kola → finále', 'hz.f_size': 'Velikost rozjížďky',
  'hz.f_fsize': 'Velikost finále', 'hz.f_fsize_hint': 'prázdné = jako rozjížďka', 'hz.f_finals': 'Počet finále', 'hz.f_finals_hint': '0 = tolik, aby jeli všichni',
  'hz.f_ll': 'Lucky losers', 'hz.f_ll_hint': 'kolik nejlepších z nižšího finále jede vyšší', 'hz.f_style': 'Styl', 'hz.s_fast': 'Rychlý (co nejméně kol)',
  'hz.s_bal': 'Vyvážený', 'hz.s_more': 'Víc jízd', 'hz.f_rounds': 'Bodovaných kol', 'hz.f_para_runs': 'Para jízd', 'hz.f_para_hint': 'jen para závod',
  'hz.f_timed': 'Časomíra', 'hz.f_timed_l': 'měří se časy', 'hz.timed_hint': 'S časy: z každé rozjížďky postupuje Q podle umístění a k nim q nejrychlejších z ostatních.',
  'hz.untimed_hint': 'Bez časů: z každé rozjížďky postupuje stejný počet, rozjížďky se neporovnávají; shodu rozhoduje nasazení.',
  'hz.undo_q': 'Smazat poslední kolo skupiny?', 'hz.seed': 'Nasadit', 'hz.reseed': 'Přenasadit', 'hz.undo': 'Smazat poslední kolo',
  'hz.unseeded': 'Nenasazeno {n} (přihlášeni po nasazení): {l}. Přenasaďte skupinu, dokud nemá výsledky.',
  'hz.plans': 'Plán pro {n} závodníků (vyberte):', 'hz.races': '{n} jízd', 'hz.out': 'vypadne {n}', 'hz.rec': 'doporučený',
  'hz.finals_h': 'Finále', 'hz.round_h': '{r}. kolo', 'hz.results': 'Výsledky', 'hz.standings': 'Pořadí', 'hz.provisional': 'průběžné',
  'hz.bib': 'Číslo', 'hz.name': 'Jméno', 'hz.club': 'Klub', 'hz.detail': 'Výsledek', 'hz.place': 'Pořadí', 'hz.time': 'Čas', 'hz.status': 'Stav',
  'hz.bad_place': 'Pořadí „{p}“ je mimo rozsah nebo zadané dvakrát.', 'hz.bad_time': 'Neplatný čas „{t}“ (m:ss.d).',
  'hz.res_hint': 'Klepejte na závodníky v pořadí dojezdu (opětovné klepnutí pořadí zruší). Tlačítko stavu přepíná DNS → DNF → DSQ. Čas (m:ss.d) rozhoduje při shodě umístění napříč rozjížďkami.',
  'hz.res_hint_untimed': 'Klepejte na závodníky v pořadí dojezdu (opětovné klepnutí pořadí zruší). Tlačítko stavu přepíná DNS → DNF → DSQ. Časy se neměří – při shodě umístění rozhodne nasazení.',
  'hz.res_run_hint': 'Časovaná jízda: čas (m:ss.d) nebo stav; pořadí se dopočte z času.', 'hz.back': 'Zpět', 'hz.clear': 'Vymazat', 'hz.save_res': 'Uložit výsledky',
  'hz.order': 'Dojezd', 'hz.res_start': 'Start rozjížďky {t} (časomíra).', 'hz.missing': '{n} závodníků nemá pořadí ani stav. Přesto uložit?', 'hz.missing_time': '{n} závodníků nemá čas ani stav. Přesto uložit?',
  'hz.unseeded2': 'Nenasazeno {n} (přihlášeni po nasazení) – zařaďte je:', 'hz.move_hint': 'Přesunout do jiné rozjížďky', 'hz.move_title': 'Přesunout {n}',
  'hz.move_text': 'Z rozjížďky {h} do (jen rozjížďky téhož kola bez startu a výsledků):', 'hz.n_in': '{n} závodníků', 'hz.raced': 'už jela',
  'hz.add_title': 'Zařadit {n}', 'hz.add_go': 'Zařadit',
  'sch.title_S': 'Sprint', 'sch.title_T': 'Technical', 'sch.tl_races': 'jízd', 'sch.params': 'Parametry dne', 'sch.tl_end': 'konec ≈', 'sch.tl_ok': 'bez konfliktů', 'sch.tl_warn': 'upozornění: {n}', 'sch.end_est': 'odhad konce {e}', 'sch.settings': 'Nastavení',
  'sch.start': 'Začátek', 'sch.step': 'Délka jízdy (min)', 'sch.step_hint': 'když skupina nemá minuty na kolo okruhu', 'sch.change': 'Přechod mezi jízdami (min)',
  'sch.change_hint': 'přičte se k jízdě podle kol okruhu', 'sch.pause_from': 'Pauza od', 'sch.pause_to': 'Pauza do', 'sch.mode': 'Pořadí jízd',
  'sch.mode_group': 'po kategoriích', 'sch.mode_alt': 'střídavě', 'sch.rest': 'Pauza mezi koly (min)', 'sch.rest_hint': 'upozorní, když kategorie odpočívá méně',
  'sch.end': 'Konec dne', 'sch.end_hint': 'upozorní, když harmonogram skončí později', 'sch.laps': 'Kola okruhu',
  'sch.laps_hint': 'Minut na kolo okruhu a počet kol v rozjížďce (R), semifinále (SF) a v každém finále (A, B, C…). Délka jízdy = kola × minuty + přechod. Prázdné = jako „všichni“; nižší finále bez hodnoty jede jako B.', 'sch.final_k': 'Finále {f}',
  'sch.check': 'Kontrola', 'sch.n_done': 'odjeto', 'sch.n_started': 'jede se', 'sch.n_live': 'na řadě', 'sch.n_rest': 'odpočinek {m} min', 'sch.mpl': 'min/kolo', 'sch.lower': 'B a níž', 'sch.all': 'všichni', 'sch.round_start': 'Pevný začátek kola (nepovinné)', 'sch.order': 'Pořadí kategorií', 'sch.grip': 'Přetáhnout', 'sch.grip_g': 'Přesunout {g} – šipky nahoru a dolů', 'sch.grip_r': 'Přesunout {r} – šipky nahoru a dolů',
  'sch.drag_hint': 'Jízdu přetáhnete za úchyt ⠿ (myší i prstem; z klávesnice šipkami na úchytu). Odjeté jízdy 🔒 jsou zamčené, v kategorii platí rozjížďky → semifinále → finále.',
  'sch.no_before': 'Před odjeté jízdy nic přesunout nejde.', 'sch.rounds_seq': 'Kola kategorie {g} musí jít za sebou.',
  'sch.delay_reset': 'Zrušit zpoždění {m} min', 'sch.auto_btn': 'Automatické pořadí', 'sch.time': 'Čas', 'sch.race': 'Jízda', 'sch.planned': 'plánováno', 'sch.laps_n': '{n} kol',
}, {
  'race.heats': 'Heats', 'hz.none': 'The race has no event with heats (sprint, technical race).', 'hz.groups': 'Groups', 'hz.format': 'Format',
  'hz.seed_all': 'Seed all', 'hz.reseed_all': 'Re-seed all', 'hz.group': 'Group', 'hz.n': 'Competitors', 'hz.plan': 'Plan', 'hz.state': 'State',
  'hz.runs': 'Timed runs ({n}×)', 'hz.points': 'Points rounds ({n}×) → final', 'hz.plan_auto': 'recommended by count', 'hz.refit': 'seeded by another plan',
  'hz.not_seeded': 'not seeded', 'hz.st_done': 'finished', 'hz.st_final': 'final', 'hz.st_round': 'round {r}', 'hz.advance': 'Next round →',
  'hz.semi': 'Semifinals', 'hz.qual_n': 'Qualification {n}', 'hz.heats': 'Heats', 'hz.finals': 'finals',
  'hz.f_format': 'Format', 'hz.f_a': 'A – knockout (heats → finals)', 'hz.f_b': 'B – points rounds → finals', 'hz.f_size': 'Heat size',
  'hz.f_fsize': 'Final size', 'hz.f_fsize_hint': 'empty = like a heat', 'hz.f_finals': 'Number of finals', 'hz.f_finals_hint': '0 = enough for everybody',
  'hz.f_ll': 'Lucky losers', 'hz.f_ll_hint': 'best of a lower final ride the higher one', 'hz.f_style': 'Style', 'hz.s_fast': 'Fast (fewest rounds)',
  'hz.s_bal': 'Balanced', 'hz.s_more': 'More races', 'hz.f_rounds': 'Points rounds', 'hz.f_para_runs': 'Para runs', 'hz.f_para_hint': 'para race only',
  'hz.f_timed': 'Timing', 'hz.f_timed_l': 'times are measured', 'hz.timed_hint': 'With times: Q by place from each heat advance plus q fastest of the rest.',
  'hz.untimed_hint': 'Without times: the same number advances from each heat, heats are not compared; seeding breaks ties.',
  'hz.undo_q': 'Delete the last round of the group?', 'hz.seed': 'Seed', 'hz.reseed': 'Re-seed', 'hz.undo': 'Delete last round',
  'hz.unseeded': '{n} not seeded (entered after seeding): {l}. Re-seed the group while it has no results.',
  'hz.plans': 'Plan for {n} competitors (choose):', 'hz.races': '{n} races', 'hz.out': '{n} out', 'hz.rec': 'recommended',
  'hz.finals_h': 'Finals', 'hz.round_h': 'Round {r}', 'hz.results': 'Results', 'hz.standings': 'Standings', 'hz.provisional': 'provisional',
  'hz.bib': 'Bib', 'hz.name': 'Name', 'hz.club': 'Club', 'hz.detail': 'Result', 'hz.place': 'Place', 'hz.time': 'Time', 'hz.status': 'Status',
  'hz.bad_place': 'Place “{p}” is out of range or entered twice.', 'hz.bad_time': 'Invalid time “{t}” (m:ss.d).',
  'hz.res_hint': 'Tap competitors in finishing order (tap again to remove). The status button cycles DNS → DNF → DSQ. The time (m:ss.d) breaks ties across heats.',
  'hz.res_hint_untimed': 'Tap competitors in finishing order (tap again to remove). The status button cycles DNS → DNF → DSQ. No times – seeding breaks ties.',
  'hz.res_run_hint': 'Timed run: time (m:ss.d) or status; places follow from the times.', 'hz.back': 'Back', 'hz.clear': 'Clear', 'hz.save_res': 'Save results',
  'hz.order': 'Finish', 'hz.res_start': 'Heat start {t} (timing).', 'hz.missing': '{n} competitors have no place or status. Save anyway?', 'hz.missing_time': '{n} competitors have no time or status. Save anyway?',
  'hz.unseeded2': '{n} not seeded (entered after seeding) – add them:', 'hz.move_hint': 'Click to move to another heat', 'hz.move_title': 'Move {n}',
  'hz.move_text': 'From {h} to (only heats of the same round without start and results):', 'hz.n_in': '{n} competitors', 'hz.raced': 'raced',
  'hz.add_title': 'Add {n}', 'hz.add_go': 'Add',
  'sch.title_S': 'Sprint', 'sch.title_T': 'Technical', 'sch.tl_races': 'races', 'sch.params': 'Day settings', 'sch.tl_end': 'end ≈', 'sch.tl_ok': 'no conflicts', 'sch.tl_warn': 'warnings: {n}', 'sch.end_est': 'estimated end {e}', 'sch.settings': 'Settings',
  'sch.start': 'Start', 'sch.step': 'Race length (min)', 'sch.step_hint': 'when the group has no minutes per lap', 'sch.change': 'Changeover (min)',
  'sch.change_hint': 'added to a race timed by laps', 'sch.pause_from': 'Break from', 'sch.pause_to': 'Break to', 'sch.mode': 'Race order',
  'sch.mode_group': 'by category', 'sch.mode_alt': 'alternating', 'sch.rest': 'Rest between rounds (min)', 'sch.rest_hint': 'warns when a category rests less',
  'sch.end': 'End of day', 'sch.end_hint': 'warns when the schedule ends later', 'sch.laps': 'Course laps',
  'sch.laps_hint': 'Minutes per lap and number of laps in a heat (R), semifinal (SF) and each final (A, B, C…). Race length = laps × minutes + changeover. Empty = like “all”; a lower final without a value races like B.', 'sch.final_k': 'Final {f}',
  'sch.check': 'Check', 'sch.n_done': 'finished', 'sch.n_started': 'racing', 'sch.n_live': 'up next', 'sch.n_rest': 'rest {m} min', 'sch.mpl': 'min/lap', 'sch.lower': 'B and lower', 'sch.all': 'all', 'sch.round_start': 'Fixed round start (optional)', 'sch.order': 'Category order', 'sch.grip': 'Drag', 'sch.grip_g': 'Move {g} – up and down arrows', 'sch.grip_r': 'Move {r} – up and down arrows',
  'sch.drag_hint': 'Drag a race by the ⠿ handle (mouse or finger; arrow keys on the handle). Finished races 🔒 are locked, within a category heats → semifinals → finals.',
  'sch.no_before': 'Nothing can be moved before finished races.', 'sch.rounds_seq': 'Rounds of {g} must stay in order.',
  'sch.delay_reset': 'Cancel delay {m} min', 'sch.auto_btn': 'Automatic order', 'sch.time': 'Time', 'sch.race': 'Race', 'sch.planned': 'planned', 'sch.laps_n': '{n} laps',
});

addTexts({
  'hz.m_heats': 'Rozjížďky', 'hz.m_format': 'Formát', 'hz.v_cat': 'Po kategoriích', 'hz.v_sch': 'Podle harmonogramu', 'hz.wait_big': 'Čeká na potvrzení', 'hz.confirm': 'Potvrdit', 'hz.confirmed': 'Výsledek potvrzen.', 'hz.wait_n': 'Čeká na potvrzení: {n}', 'hz.to_entry': 'Zápis výsledků →', 'hz.hold_close': 'těsný dojezd', 'hz.hold_protest': 'protest', 'hz.hold_other': 'jiné',
  'hz.follow': '📍 Sledovat aktuální', 'hz.follow_t': 'Stránka se sama posune na rozjížďku, která je na řadě', 'hz.stale': 'Tuto rozjížďku mezitím zapsal jiný telefon nebo uživatel. Uložením jeho zápis přepíšete – zavřete okno a podívejte se na aktuální stav.', 'hz.to_sched': 'Harmonogram dne →', 'hz.print': 'Tisk', 'hz.print_one': 'Tisk rozjížďky',
  'hz.fmt_line': 'Formát: {f} · max. {n} v rozjížďce', 'hz.fmt_finals': 'finále: {n}', 'hz.fmt_ll': 'lucky losers: {n}', 'hz.change': 'změnit', 'hz.custom': 'Vlastní nastavení: {l}',
  'hz.next': 'Na řadě', 'hz.running': 'Jede', 'hz.wait': 'potvrdit', 'hz.wait_t': 'Výsledek z časomíry čeká na potvrzení (Zápis výsledků) – do té doby ho veřejný web neukazuje.', 'hz.no': 'č. {n}', 'hz.para_apart': 'Para jízdy para závodu jsou samostatně s vlastním číslováním.', 'hz.para_go': 'Para →', 'hz.write': 'Zapsat výsledky', 'hz.to_seed': '{n} k nasazení', 'hz.res_prov': 'Výsledky (průběžné)', 'hz.res_final': 'Výsledky (konečné)',
  'hz.seeded': 'Nasazeno', 'hz.plan_b': 'Plán', 'hz.n_heats': '{n} rozjížďky', 'hz.planned_hint': 'Plánováno – nasadí se po předchozím kole.', 'hz.card_hint': 'Jméno = přihláška, ⇄ přesun, dvojklik = zápis',
  'hz.rules_all': 'Pravidla pro všechny', 'hz.p_start': 'Start: max. {n}', 'hz.p_timed': 'Časy: měří se', 'hz.p_untimed': 'Časy: jen pořadí', 'hz.p_timed_l': 'měří se časy', 'hz.p_untimed_l': 'jen pořadí',
  'hz.p_finals': 'Finále: {f} · LL {l}', 'hz.all': 'všichni', 'hz.p_a': 'Vyřazovací: {s}', 'hz.p_b': 'Bodovaná kola: {n}', 'hz.more': 'Další nastavení formátu',
  'hz.hint_a': 'Formát A – rozjížďky (případně semifinále) a finále A, B… Plán kol navrhne plánovač podle počtu závodníků; u kategorie lze zvolit jinou variantu.',
  'hz.hint_b': 'Formát B – všichni jedou bodovaná kola, nejhorší kolo se škrtá, pak finále podle bodů. Vyřazovací formát A přepnete v pravidlech.',
  'hz.own': 'vlastní nastavení', 'hz.races_a': '{n} jízd pro finalisty A', 'hz.rounds_l': 'Kol:', 'hz.like_all': 'jako ostatní', 'hz.scheme': 'Schéma kol', 'hz.pv_heats': '{n} rozjížděk', 'hz.pv_semi': '{n} semifinále',
  'hz.lg_heat': 'rozjížďka', 'hz.lg_semi': 'semifinále / kvalifikace', 'hz.lg_final': 'finále', 'hz.lg_rec': 'doporučený plán',
}, {
  'hz.m_heats': 'Heats', 'hz.m_format': 'Format', 'hz.v_cat': 'By category', 'hz.v_sch': 'By schedule', 'hz.wait_big': 'Awaiting confirmation', 'hz.confirm': 'Confirm', 'hz.confirmed': 'Result confirmed.', 'hz.wait_n': 'Awaiting confirmation: {n}', 'hz.to_entry': 'Enter results →', 'hz.hold_close': 'close finish', 'hz.hold_protest': 'protest', 'hz.hold_other': 'other',
  'hz.follow': '📍 Follow current', 'hz.follow_t': 'The page scrolls to the heat that is next by itself', 'hz.stale': 'Another phone or user has recorded this heat in the meantime. Saving overwrites it – close the window and check the current state.', 'hz.to_sched': 'Day schedule →', 'hz.print': 'Print', 'hz.print_one': 'Print heat',
  'hz.fmt_line': 'Format: {f} · max. {n} per heat', 'hz.fmt_finals': 'finals: {n}', 'hz.fmt_ll': 'lucky losers: {n}', 'hz.change': 'change', 'hz.custom': 'Own settings: {l}',
  'hz.next': 'Up next', 'hz.running': 'Racing', 'hz.wait': 'confirm', 'hz.wait_t': 'The timing result awaits confirmation (Enter results) – the public site does not show it until then.', 'hz.no': 'No. {n}', 'hz.para_apart': 'Para race runs are separate, with their own numbering.', 'hz.para_go': 'Para →', 'hz.write': 'Enter results', 'hz.to_seed': '{n} to seed', 'hz.res_prov': 'Results (provisional)', 'hz.res_final': 'Results (final)',
  'hz.seeded': 'Seeded', 'hz.plan_b': 'Plan', 'hz.n_heats': '{n} heats', 'hz.planned_hint': 'Planned – seeded after the previous round.', 'hz.card_hint': 'Name = entry, ⇄ move, double-click = enter',
  'hz.rules_all': 'Rules for all', 'hz.p_start': 'Start: max. {n}', 'hz.p_timed': 'Times: measured', 'hz.p_untimed': 'Times: order only', 'hz.p_timed_l': 'times measured', 'hz.p_untimed_l': 'order only',
  'hz.p_finals': 'Finals: {f} · LL {l}', 'hz.all': 'all', 'hz.p_a': 'Knockout: {s}', 'hz.p_b': 'Points rounds: {n}', 'hz.more': 'More format settings',
  'hz.hint_a': 'Format A – heats (and semifinals) and finals A, B… The planner suggests rounds by the number of competitors; a category can choose another option.',
  'hz.hint_b': 'Format B – everybody races points rounds, the worst is dropped, then finals by points. Switch to knockout format A in the rules.',
  'hz.own': 'own settings', 'hz.races_a': '{n} races for A finalists', 'hz.rounds_l': 'Rounds:', 'hz.like_all': 'like the others', 'hz.scheme': 'Round scheme', 'hz.pv_heats': '{n} heats', 'hz.pv_semi': '{n} semifinals',
  'hz.lg_heat': 'heat', 'hz.lg_semi': 'semifinal / qualification', 'hz.lg_final': 'final', 'hz.lg_rec': 'recommended plan',
});
