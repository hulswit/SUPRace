import type { ComponentChildren } from 'preact';
import { useEffect, useRef, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Check, Sheet, toast, toastErr, ask } from '../shared/ui';
import { Icon } from './icons';
import { printJsx } from './printheats';
import type { Race } from './races';

/**
 * Formát rozjížděk sprintu a technicalu (2.8.25, jako 0.21 format.js + schéma kol z heats.js):
 *  - lišta Pravidla pro všechny (Start, Časy, Finále, Průběh / Vícekolová kvalifikace) – okno s volbami, ukládá hned,
 *  - Další nastavení formátu po sekcích (Základ, Průběh, Finále) s náhledem karet kategorií z neuložených hodnot,
 *  - karty kategorií: obrázkové schéma kol, rychlé volby (počet kol ★, finále, lucky losers), ↺ jako ostatní, Schéma kol,
 *  - kategorie, které už jely, jsou zamčené (změna pro všechny je nemění); odemknutí jen po napsání SMAZAT – změna formátu ji pak nasadí znovu,
 *  - Schéma kol: sloupce kol s rozjížďkami, postupy a vypadlými, plány plánovače (doporučený ★ a alternativy), vlastní hodnoty kategorie,
 *    vlastní počet závodníků, tisk na A4 na šířku.
 */
type HEv = Ret<'heatsState'>['heats'][number];
type Grp = HEv['groups'][number];
type Over = Grp['over'];
type Base = HEv['base'];
type Sch = Ret<'heatsScheme'>;
type SPlan = Sch['plans'][number];

const letters = (n: number) => Array.from({ length: n }, (_, i) => String.fromCharCode(65 + i)).join(' + ');
const finTxt = (n: number) => n === 0 ? t('fm.all') : n === 1 ? t('fm.only_a') : letters(n);
const STYLES = ['fast', 'bal', 'more'] as const;
const isDone = (s: HEv['starts'][number]) => s.done;

/** Uložení formátu: základ + vlastní hodnoty kategorií. Zamčeným (odjetým) kategoriím se měněné hodnoty připnou, aby se jich změna netýkala. */
async function saveFormat(race: Race, ev: HEv, patch: Partial<Base>, groups?: { key: string; over: Over }[]) {
  const b = { ...ev.base, ...patch };
  const gs = (groups ?? ev.groups.map(g => ({ key: g.key, over: g.over }))).map(x => {
    const g = ev.groups.find(y => y.key === x.key);
    if (!g?.touched || groups) return x;
    const over: Record<string, unknown> = { ...x.over };
    for (const [k, v] of Object.entries(patch)) if (['format', 'size', 'fsize', 'finals', 'll', 'style', 'qrounds', 'max_finals', 'rounds'].includes(k) && over[k] === undefined
      && v !== (ev.base as Record<string, unknown>)[k]) over[k] = (g.cfg as Record<string, unknown>)[k];
    return { key: x.key, over: over as Over };
  });
  await call('heatsFormatSave', { race_id: race.id, event_id: ev.id,
    base: { format: b.format, size: b.size, hmin: b.hmin, tol: b.tol, fsize: b.fsize, finals: b.finals, ll: b.ll, timed: b.timed, style: b.style as 'bal', rounds: b.rounds,
      para_runs: b.para_runs, min_races: b.min_races, qrounds: b.qrounds, max_finals: b.max_finals },
    groups: gs.filter(g => Object.keys(g.over).length).map(g => ({ key: g.key, ...g.over })) });
}

export function FormatBoard({ race, ev, reload }: { race: Race; ev: HEv; reload: () => void }) {
  const [unlock, setUnlock] = useState<Record<string, boolean>>({});
  const [ask, setAsk] = useState<{ g: Grp; then?: () => void } | null>(null);
  const [pv, setPv] = useState<Partial<Base> | null>(null);
  const [sch, setSch] = useState<string | null>(null);
  const [rule, setRule] = useState<'' | 'size' | 'timed' | 'finals' | 'style' | 'rounds'>('');
  const b = ev.base;
  const B = b.format === 'B';
  const base = ev.code.endsWith('T') ? 'T' : 'S';
  const started = ev.groups.filter(g => g.touched);
  const saveAll = async (patch: Partial<Base>) => {
    try { await saveFormat(race, ev, patch); toast(t('saved')); setPv(null); reload(); } catch (e) { toastErr(e); }
  };
  /** Vlastní hodnoty kategorie; odemčená odjetá kategorie se po uložení nasadí znovu (smažou se její rozjížďky a výsledky). */
  const setOver = async (g: Grp, over: Over) => {
    try {
      await saveFormat(race, ev, {}, ev.groups.map(x => ({ key: x.key, over: x.key === g.key ? over : x.over })));
      if (g.touched && unlock[g.key]) {
        const r = await call('heatsSeed', { race_id: race.id, event_id: ev.id, grp: g.key, force: true });
        toast(t('fm.reseeded', { m: r.message })); setUnlock({ ...unlock, [g.key]: false });
      } else toast(t('saved'));
      reload();
    } catch (e) { toastErr(e); }
  };
  const groups = ev.groups.filter(g => g.n).sort((a, c) => c.n - a.n);
  const evName = (lang.value === 'en' && ev.name_en) || ev.name;
  const pill = (k: typeof rule, lab: string, val: string) =>
    <button type="button" class="fpill" data-rule={k} id={'pill-' + k} onClick={() => setRule(k)}>{lab}: <b>{val}</b> <span aria-hidden="true">▾</span></button>;
  return (
    <div class="stack" id="hz-formatboard">
      {started.length > 0 && <div class="banner warn row" id="fm-lock"><span aria-hidden="true">🔒</span>
        <span class="grow"><b>{t('fm.running', { d: evName })}</b> {t('fm.running_t')}</span></div>}
      <div class="rulesbar" id="fm-bar">
        <b class="rb-t">{t('hz.rules_all')}</b>
        {pill('size', t('fm.p_start'), t('fm.max', { n: b.size }))}
        {pill('timed', t('fm.p_times'), b.timed ? t('fm.measured') : t('fm.order_only'))}
        {pill('finals', t('fm.p_finals'), finTxt(b.finals) + (b.ll ? ' · LL ' + b.ll : ''))}
        {B ? pill('rounds', t('fm.p_rounds'), t('fm.n_rounds', { n: b.rounds }))
          : pill('style', t('fm.p_style'), t('hz.s_' + b.style).toLowerCase() + (b.qrounds ? ', ' + t('fm.n_rounds', { n: b.qrounds + 1 }) : ''))}
        <span class="grow" />
        <small class="rb-n">{t('fm.also', { d: base === 'T' ? 'Prone Technical' : 'Prone Sprint' })}</small>
      </div>
      <details class="card" open={!ev.starts.length}><summary><b>⚙ {t('hz.more')}</b></summary>
        <FormatForm key={JSON.stringify(b)} race={race} ev={ev} onSaved={() => { setPv(null); reload(); }} onPreview={setPv} /></details>
      {B && <p class="small muted" style={{ margin: 0 }}>{t('hz.hint_b')}</p>}
      {pv && <p class="small muted" id="fm-pvn" style={{ margin: 0 }}>{t('fm.preview')}</p>}
      {!groups.length && <div class="card muted">{t('fm.nobody')}</div>}
      {groups.map(g => <FormatCard race={race} ev={ev} g={g} pv={pv} locked={g.touched && !unlock[g.key]}
        onUnlock={() => setAsk({ g })} setOver={o => setOver(g, o)} onScheme={() => setSch(g.key)} />)}
      {groups.length > 0 && <div class="row small muted hz-legend"><span><i class="lg heat" /> {t('hz.lg_heat')}</span><span><i class="lg semi" /> {t('hz.lg_semi')}</span><span><i class="lg final" /> {t('hz.lg_final')}</span><span>★ {t('fm.lg_rec')}</span>
        <a href={`#race/${race.id}/schedule`}>{t('hz.to_sched')}</a></div>}
      {rule && <RuleSheet k={rule} b={b} started={started.length > 0} onClose={() => setRule('')} onSave={async p => { setRule(''); await saveAll(p); }} />}
      {ask && <UnlockSheet g={ask.g} ev={ev} onClose={() => setAsk(null)} onOk={() => { setUnlock({ ...unlock, [ask.g.key]: true }); setAsk(null); toast(t('fm.unlocked')); }} />}
      {sch !== null && <SchemeSheet race={race} ev={ev} grp={sch} unlock={unlock} onUnlock={g => setAsk({ g })} onClose={() => setSch(null)}
        onSave={async (g, o) => { await setOver(g, o); }} />}
    </div>
  );
}

/** Okno pravidla pro všechny (jako 0.21 ruleDialog). */
function RuleSheet({ k, b, started, onClose, onSave }: { k: string; b: Base; started: boolean; onClose: () => void; onSave: (p: Partial<Base>) => void }) {
  const [f, setF] = useState<Base>({ ...b });
  const num = (key: keyof Base, lab: string, mn: number, mx: number, hint?: string) => (
    <label class="field"><span>{lab}</span><input type="number" name={key} min={mn} max={mx} value={String(f[key] ?? '')}
      onInput={e => setF({ ...f, [key]: Math.max(mn, Math.min(mx, parseInt((e.target as HTMLInputElement).value) || 0)) })} />{hint && <small class="muted">{hint}</small>}</label>);
  const chips = <T extends string | number | boolean>(key: keyof Base, opts: [T, string][]) => (
    <div class="chips" data-chips={key}>{opts.map(([v, l]) => <button type="button" class={'chip' + (f[key] === v ? ' on' : '')} data-v={String(v)} onClick={() => setF({ ...f, [key]: v })}>{l}</button>)}</div>);
  const title = { size: t('fm.r_size'), timed: t('fm.r_timed'), finals: t('fm.r_finals'), style: t('fm.r_style'), rounds: t('fm.r_rounds') }[k] ?? '';
  return (
    <Sheet title={title} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" id="fr-save" onClick={() => onSave(f)}>{t('save')}</Button></>}>
      <div class="stack" id="fr-form">
        {k === 'size' && <>{num('size', t('fm.size'), 2, 30, t('fm.size_h'))}{num('hmin', t('fm.hmin'), 0, 30, t('fm.hmin_h'))}
          <label class="field"><span>{t('fm.tol')}</span>{chips('tol', [[0, t('fm.tol0')], [1, t('fm.tol1')], [2, t('fm.tol2')]])}<small class="muted">{t('fm.tol_h')}</small></label></>}
        {k === 'timed' && <>{chips('timed', [[true, t('fm.yes_measure')], [false, t('fm.order_only')]])}<small class="muted">{t('fm.timed_h')}</small></>}
        {k === 'finals' && <>{chips('finals', [[1, t('fm.fin') + ' ' + finTxt(1)], [2, t('fm.fin') + ' ' + finTxt(2)], [3, t('fm.fin') + ' ' + finTxt(3)], [0, t('fm.all_final')]])}
          <small class="muted">{t('fm.finals_h')}</small>
          {num('fsize', t('fm.fsize'), 0, 30, t('fm.fsize_h'))}{num('ll', t('hz.f_ll'), 0, 10, t('fm.ll_h'))}{num('max_finals', t('fm.max_finals'), 1, 10, t('fm.max_finals_h'))}</>}
        {k === 'style' && <>
          <div class="fstyles" id="fr-s">{STYLES.map(v => <button type="button" class={'fstyle' + (f.style === v ? ' on' : '')} data-v={v} onClick={() => setF({ ...f, style: v })}>
            <b>{t('hz.s_' + v)}{v === 'bal' ? ' · ' + t('fm.recommended') : ''}</b><small class="muted">{t('fm.st_' + v)}</small></button>)}</div>
          <label class="field"><span>{t('fm.qrounds')}</span><select name="qrounds" value={String(f.qrounds)} onChange={e => setF({ ...f, qrounds: +(e.target as HTMLSelectElement).value })}>
            {[0, 1, 2, 3].map(v => <option value={v}>{t('fm.q' + v)}</option>)}</select><small class="muted">{t('fm.qrounds_h')}</small></label>
          <label class="field"><span>{t('fm.min_races')}</span><select name="min_races" value={String(f.min_races)} onChange={e => setF({ ...f, min_races: +(e.target as HTMLSelectElement).value })}>
            <option value="1">{t('fm.mr1')}</option><option value="2">{t('fm.mr2')}</option></select><small class="muted">{t('fm.mr_h')}</small></label></>}
        {k === 'rounds' && num('rounds', t('fm.rounds'), 1, 6, t('fm.rounds_h'))}
        {started && <p class="small muted" style={{ margin: 0 }}>{t('fm.only_new')}</p>}
      </div>
    </Sheet>
  );
}

/** Odemknutí kategorie, která už jela: řekne, co se smaže, a chce napsat SMAZAT (jako 0.21). */
function UnlockSheet({ g, ev, onClose, onOk }: { g: Grp; ev: HEv; onClose: () => void; onOk: () => void }) {
  const [v, setV] = useState('');
  const ss = ev.starts.filter(s => s.grp === g.key);
  const ok = v.trim().toUpperCase() === 'SMAZAT' || v.trim().toUpperCase() === 'DELETE';
  return (
    <Sheet title={t('fm.unl_t', { g: g.name })} onClose={onClose}
      actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="danger" disabled={!ok} id="ul-ok" onClick={onOk}>{t('fm.unl_go')}</Button></>}>
      <p>{t('fm.unl_text', { d: ss.filter(isDone).length, n: ss.length })}</p>
      <label class="field"><span>{t('fm.unl_type')}</span><input type="text" id="ul-in" autoComplete="off" spellcheck={false} value={v}
        onInput={e => setV((e.target as HTMLInputElement).value)} onKeyDown={e => { if (e.key === 'Enter' && ok) onOk(); }} /></label>
    </Sheet>
  );
}

/** Obrázkové schéma kol (krabičky rozjížděk → semifinále → finále). */
function PlanViz({ p }: { p: SPlan }) {
  const cols = p.scheme.cols;
  return (
    <div class="planviz">
      {cols.map((c, i) => {
        const fin = c.type === 'final', cls = fin ? 'final' : c.type === 'semi' || i > 0 ? 'semi' : 'heat', n = c.heats.length, show = Math.min(n, 12);
        const lab = fin ? (cols.length === 1 ? t('fm.direct_final') : t('hz.lg_final')) : c.type === 'semi' ? t('hz.pv_semi', { n }) : i === 0 ? t('hz.pv_heats', { n }) : t('fm.pv_round', { n, r: i + 1 });
        return <>{i > 0 && <span class="pv-arr" aria-hidden="true">→</span>}
          <div class="pv-step" title={`${lab}: ${c.people}`}><div class="pv-boxes">{c.heats.slice(0, show).map((_, j) => <i class={'pv ' + cls}>{fin ? String.fromCharCode(65 + j) : ''}</i>)}{n > show && <small>+{n - show}</small>}</div>
            <small>{lab}</small></div></>;
      })}
    </div>
  );
}

function useScheme(race: Race, ev: HEv, grp: string, pv: Partial<Base> | null, over: Over | null, n: number, deps: unknown[]) {
  const [d, setD] = useState<Sch | null>(null);
  useEffect(() => {
    let live = true;
    const tm = window.setTimeout(() => {
      call('heatsScheme', { race_id: race.id, event_id: ev.id, grp, n, base: pv ?? undefined, over: over ?? undefined }).then(r => { if (live) setD(r); }).catch(() => {});
    }, 200);
    return () => { live = false; window.clearTimeout(tm); };
  }, deps);
  return d;
}

function FormatCard({ race, ev, g, pv, locked, onUnlock, setOver, onScheme }: { race: Race; ev: HEv; g: Grp; pv: Partial<Base> | null; locked: boolean;
  onUnlock: () => void; setOver: (o: Over) => void; onScheme: () => void }) {
  const d = useScheme(race, ev, g.key, pv, null, 0, [g.key, ev.id, g.n, JSON.stringify(g.over), JSON.stringify(ev.base), JSON.stringify(pv)]);
  const o = g.over;
  const own = Object.keys(o).length > 0;
  const c = d?.cfg ?? g.cfg;
  const points = d ? d.points : g.cfg.points;
  const plans = d?.plans ?? [];
  const cur = plans[d?.cur ?? 0];
  const ss = ev.starts.filter(s => s.grp === g.key);
  const nd = ss.filter(isDone).length;
  const set = (patch: Partial<Over>) => { const x: Record<string, unknown> = { ...o, ...patch }; for (const k of Object.keys(x)) if (x[k] === undefined) delete x[k]; setOver(x as Over); };
  const base = ev.base;
  return (
    <section class={'card stack fmtcard' + (locked ? ' locked' : '') + (own ? ' own' : '')} data-fgroup={g.name}>
      <div class="row">{locked && <span title={t('fm.locked')} aria-label={t('fm.locked')}>🔒</span>}<b class="big">{g.name}</b><span class="muted small">{t('hz.n_in', { n: g.n })}</span>
        {g.touched ? <span class="badge warn">{t('fm.raced', { d: nd, n: ss.length })}</span> : g.rounds ? <span class="badge info">{t('hz.seeded')}</span> : <span class="badge good">{t('fm.not_yet')}</span>}
        {own && <span class="badge warn">{t('hz.own')}</span>}{!g.fits && <span class="badge warn">{t('hz.refit')}</span>}
        <span class="grow" />{locked && <Button size="small" variant="danger" data-unlock={g.name} onClick={onUnlock}>{t('fm.unlock')}</Button>}</div>
      <div class="row">{points ? <span class="small muted">{t('fm.pts_text', { n: c.rounds, f: finTxt(c.finals), l: c.ll ? ', LL ' + c.ll : '' })}</span>
        : cur ? <PlanViz p={cur} /> : <span class="small muted">–</span>}
        <span class="grow" />{!points && cur && <small class="muted">{t('hz.races_a', { n: cur.races })}{cur.out ? ' · ' + t('hz.out', { n: cur.out }) : ''}</small>}</div>
      <fieldset class="row wrap fmtctl" disabled={locked}>
        {points && <><small>{t('fm.rounds_l')}</small>{[2, 3, 4, 5].map(n => <button type="button" class={'opt' + (c.rounds === n ? ' on' : '')} data-rounds={n} onClick={() => set({ rounds: n === base.rounds ? undefined : n })}>{n}</button>)}</>}
        {!points && plans.length > 1 && <span class="row" id={'hz-plans-' + g.key}><small>{t('hz.rounds_l')}</small>{plans.map((p, i) =>
          <button type="button" class={'opt' + (p === cur ? ' on' : '')} title={p.text + ' · ' + t('hz.races_a', { n: p.races })} data-plan={i}
            onClick={() => { if (p !== cur) set({ pick: i === 0 ? undefined : p.text, qrounds: i === 0 ? undefined : 0 }); }}>{p.rounds.length + 1}{p.rec || i === 0 ? ' ★' : ''}</button>)}</span>}
        <small>{t('fm.p_finals')}:</small>{[1, 2, 3, 0].map(n => <button type="button" class={'opt' + (c.finals === n ? ' on' : '')} data-fin={n}
          onClick={() => set({ finals: n === base.finals ? undefined : n, pick: undefined })}>{finTxt(n)}</button>)}
        {c.finals !== 1 && <><small title={t('hz.f_ll_hint')}>{t('fm.ll')}:</small>{[0, 1, 2].concat(c.ll > 2 ? [c.ll] : []).map(n => <button type="button" class={'opt' + (c.ll === n ? ' on' : '')} data-ll={n}
          onClick={() => set({ ll: n === base.ll ? undefined : n, pick: undefined })}>{n || t('no')}</button>)}</>}
        <span class="grow" />
        {own && <Button size="small" onClick={() => setOver({} as Over)} data-reset={g.name} title={t('fm.reset_t')}>↺ {t('hz.like_all')}</Button>}
      </fieldset>
      <div class="row"><span class="grow" /><Button size="small" onClick={onScheme} data-scheme={g.name} title={t('fm.scheme_t')}>{t('hz.scheme')}</Button></div>
    </section>
  );
}

/** Schéma kol: sloupce kol (rozjížďky, postupy, vypadlí), plány plánovače, vlastní hodnoty kategorie, vlastní počet, tisk. */
function SchemeSheet({ race, ev, grp, unlock, onUnlock, onClose, onSave }: { race: Race; ev: HEv; grp: string; unlock: Record<string, boolean>; onUnlock: (g: Grp) => void;
  onClose: () => void; onSave: (g: Grp, o: Over) => Promise<void> }) {
  const list = ev.groups.filter(g => g.n);
  const [key, setKey] = useState(grp || list[0]?.key || '');
  const g = ev.groups.find(x => x.key === key);
  const [n, setN] = useState('');
  const [over, setOver] = useState<Record<string, unknown>>(() => ({ ...(g?.over ?? {}) }));
  const [dirty, setDirty] = useState(false);
  const [np, setNp] = useState(-1);
  const nn = Math.max(0, Math.min(500, parseInt(n) || 0));
  const d = useScheme(race, ev, key, null, over as Over, nn, [key, nn, JSON.stringify(over), JSON.stringify(ev.base), JSON.stringify(g?.over)]);
  useEffect(() => { setNp(-1); }, [key, nn, JSON.stringify(over)]);
  if (!g) return null;
  const locked = g.touched && !unlock[g.key];
  const can = !locked && !nn;
  const b = ev.base;
  const setV = (k: string, v: unknown) => { const x = { ...over }; if (v === '' || v === undefined || v === null) delete x[k]; else x[k] = v; setOver(x); setDirty(true); };
  const pick = async (k: string) => { if (dirty && !await ask(t('fm.discard'))) return; setKey(k); setN(''); setOver({ ...(ev.groups.find(x => x.key === k)?.over ?? {}) }); setDirty(false); };
  const sel = d && d.plans.length ? d.plans[np < 0 ? d.cur : np] : null;
  const pts = !!d?.points;
  const curIdx = d?.cur ?? 0;
  const numF = (k: string, lab: string, mn: number, mx: number, ph: number | string) => (
    <label class="small"><span>{lab}</span><input type="number" data-ek={k} min={mn} max={mx} value={String(over[k] ?? '')} placeholder={String(ph)} disabled={!can}
      onInput={e => { const v = (e.target as HTMLInputElement).value; setV(k, v === '' ? '' : +v); }} /></label>);
  const selF = (k: string, lab: string, opts: [string, string][], def: string) => (
    <label class="small"><span>{lab}</span><select data-ek={k} disabled={!can} value={over[k] === undefined ? '' : String(over[k])}
      onChange={e => { const v = (e.target as HTMLSelectElement).value; setV(k, v === '' ? '' : k === 'qrounds' ? +v : v); }}>
      <option value="">({opts.find(o => o[0] === def)?.[1] ?? def})</option>{opts.map(o => <option value={o[0]}>{o[1]}</option>)}</select></label>);
  // stav kol podle skutečného průběhu (jen nasazená skupina bez vlastního počtu)
  const ss = ev.starts.filter(s => s.grp === key);
  const colState = (i: number, type: string) => {
    if (nn || !ss.length) return '';
    const r = type === 'final' ? ss.filter(s => s.type === 'final') : ss.filter(s => s.type !== 'final' && s.round === i + 1);
    if (!r.length) return 'plan';
    return r.every(isDone) ? 'done' : r.some(s => s.done || s.at !== null) ? 'run' : 'seeded';
  };
  const printS = d?.points ? d.bscheme : sel?.scheme;
  const print = () => {
    if (!printS) return;
    printJsx(<section class="ph-page sch-print"><div class="ph-race">{(lang.value === 'en' && race.name_en) || race.name}</div>
      <h2>{t('fm.scheme_h', { d: (lang.value === 'en' && ev.name_en) || ev.name, g: nn ? t('fm.n_people', { n: nn }) : `${g.name} (${d?.n ?? g.n})` })}</h2><SchemeCols s={printS} st={() => ''} /></section>);
  };
  const save = async () => { await onSave(g, over as Over); setDirty(false); };
  return (
    <Sheet title={t('fm.scheme_title', { d: (lang.value === 'en' && ev.name_en) || ev.name })} onClose={onClose} wide
      actions={<><Button onClick={print} disabled={!printS} id="sc-pr"><Icon name="print" size={16} /> {t('hz.print')}</Button><span class="grow" /><Button onClick={onClose}>{t('fm.close')}</Button></>}>
      <div class="stack" id="sc">
        <div class="row small"><span class="muted">{t('hz.group')}</span>
          <select id="sc-g" value={key} onChange={e => pick((e.target as HTMLSelectElement).value)}>{list.map(x => <option value={x.key}>{x.name} ({x.n})</option>)}</select>
          <span class="muted">{t('fm.or_n')}</span><input type="number" id="sc-n" min={1} max={500} style={{ width: '80px' }} value={n} placeholder={String(g.n)} onInput={e => setN((e.target as HTMLInputElement).value)} />
          <span class="muted small" id="sc-live">{d?.points ? t('fm.live_b') : d?.stored ? t('fm.live_stored') : t('fm.live_rec')}</span></div>
        {/* 2.8.26: editor kategorie i u formátu B (dřív chyběl – okno se zmenšilo jen na text a kategorii nešlo nastavit) */}
        <div class="scedit" id="sc-e">
          <div class="small"><b>{g.name}</b> – {t('fm.own_vals')} <span class="muted">({t('fm.own_hint')})</span>
            {locked ? <> · <span class="warn-text">{t('fm.ro')}</span> <Button size="small" variant="danger" onClick={() => onUnlock(g)}>{t('fm.unlock')}</Button></>
              : g.touched ? <> · <span class="err">{t('fm.unl_warn')}</span></> : g.rounds ? <> · <span class="muted">{t('fm.seeded_warn')}</span></> : ''}</div>
          <div class="scfields">
            {selF('format', t('fm.e_format'), [['A', 'A'], ['B', 'B']], b.format)}
            {pts ? numF('rounds', t('fm.e_rounds'), 1, 6, b.rounds) : <>
              {selF('style', t('fm.e_style'), STYLES.map(s => [s, t('hz.s_' + s)] as [string, string]), b.style)}
              {selF('qrounds', t('fm.e_qrounds'), [['0', 'auto'], ['1', '1'], ['2', '2'], ['3', '3']], String(b.qrounds))}</>}
            {numF('size', t('fm.e_size'), 2, 30, b.size)}{numF('finals', t('fm.e_finals'), 0, 10, b.finals)}{numF('fsize', t('fm.e_fsize'), 2, 30, b.fsize || b.size)}{numF('ll', 'LL', 0, 10, b.ll)}
            <Button size="small" disabled={!can} id="sc-reset" title={t('fm.reset_t')} onClick={() => { setOver({}); setDirty(true); }}>↺</Button>
            {!locked && <Button size="small" variant={g.touched ? 'danger' : 'primary'} id="sc-save" disabled={!dirty || !!nn} onClick={save}>{g.touched ? t('fm.save_reseed') : t('fm.save_grp')}</Button>}
          </div></div>
        {!d ? <p class="muted">{t('fm.loading')}</p>
          : d.points ? <><p class="small" id="sc-pts">{t('fm.pts_text', { n: d.cfg.rounds, f: finTxt(d.cfg.finals), l: d.cfg.ll ? ', LL ' + d.cfg.ll : '' })}</p>
            {d.bscheme && <SchemeCols s={d.bscheme} st={colState} />}</>
          : !d.plans.length ? <p class="muted">{t('fm.nobody_n')}</p>
          : <>
            {d.plans[0].unmet && <div class="banner warn small">{t('fm.unmet')}</div>}
            <div class="seg" role="tablist" id="sc-np">{d.plans.map((p, i) => <button type="button" role="tab" class={p === sel ? 'on' : ''} data-np={i} title={p.text} onClick={() => setNp(i)}>
              {i === 0 ? t('fm.rec_plan') : t('fm.alt', { n: i })}{i === 0 ? ' ★' : ''}{i === curIdx ? ' ✓' : ''}</button>)}</div>
            {sel && <div class="row small"><span class="grow">{sel.text} <span class="muted">· {t('hz.races_a', { n: sel.races })} · {t('fm.n_heats', { n: sel.heats })}</span>
              {sel === d.plans[curIdx] && <span class="badge good">{d.stored && sel.text === d.stored ? t('fm.stored') : t('fm.used')}</span>}</span>
              {can && sel !== d.plans[curIdx] && <Button size="small" id="sc-pick" onClick={() => { setV('pick', sel === d.plans[0] ? '' : sel.text); if (sel !== d.plans[0]) setV('qrounds', 0); }}>{t('fm.use_plan')}</Button>}</div>}
            {sel && <SchemeCols s={sel.scheme} st={colState} />}
          </>}
      </div>
    </Sheet>
  );
}

/** Sloupce schématu: kolo, počet lidí a rozjížděk, krabičky rozjížděk (+LL), vypadne X; mezi sloupci pravidlo postupu. */
function SchemeCols({ s, st }: { s: SPlan['scheme']; st: (i: number, type: string) => string }) {
  const badge: Record<string, ComponentChildren> = { done: <span class="badge good">{t('fm.st_done')}</span>, run: <span class="badge warn">{t('fm.st_run')}</span>, plan: <span class="badge">{t('fm.st_plan')}</span> };
  return (
    <div class="stack">
      <div class="sch" id="sc-cols">{s.cols.map((c, i) => {
        const nx = s.cols[i + 1], state = st(i, c.type), fin = c.type === 'final';
        return <>
          <div class={'sch-col' + (state ? ' ' + state : '')} data-col={c.label}>
            <h5>{c.label} {badge[state]}</h5>
            <div class="sch-n">{c.people} {fin ? (c.heats.length > 1 ? t('fm.in_finals', { n: c.heats.length }) : '') : t('fm.in_heats', { n: c.heats.length })}</div>
            {c.heats.map(h => <div class={'sch-h' + (fin ? ' fin' : '')}><b>{h.name}</b><span>{h.n}{h.ll ? <small> +{h.ll} LL</small> : ''}</span></div>)}
            {c.out ? <div class="sch-out">{t('fm.out', { n: c.out })}</div> : null}
          </div>
          {nx && <div class="sch-ar"><span>{c.rule.split(/, (?=\d)/).map((x, j) => <>{j > 0 && <br />}{x}</>)}</span><i>→</i><span>{nx.type === 'final' && c.type !== 'heat' ? '' : nx.people}</span></div>}
        </>;
      })}</div>
      <div class="sch-foot small muted">{s.foot}{s.ll && s.cols.some(c => c.heats.some(h => h.ll)) ? ' · ' + t('fm.ll_foot', { n: s.ll }) : ''}</div>
    </div>
  );
}

/** Další nastavení formátu (jako 0.21): Základ, Průběh, Finále; náhled karet kategorií z neuložených hodnot. */
export function FormatForm({ race, ev, onSaved, saveLabel, onPreview }: { race: Race; ev: HEv; onSaved: () => void; saveLabel?: string; onPreview?: (b: Partial<Base> | null) => void }) {
  const b = ev.base;
  const init = () => ({ format: b.format, size: String(b.size), hmin: String(b.hmin || ''), tol: String(b.tol), fsize: String(b.fsize || ''), finals: String(b.finals), ll: String(b.ll),
    timed: b.timed, style: b.style, qrounds: String(b.qrounds), min_races: String(b.min_races), max_finals: String(b.max_finals), rounds: String(b.rounds), para_runs: String(b.para_runs) });
  const [f, setF] = useState(init);
  const [busy, setBusy] = useState(false);
  const first = useRef(true);
  const num = (v: string, d: number) => { const n = parseInt(v); return Number.isFinite(n) ? n : d; };
  const vals = (): Partial<Base> => ({ format: f.format, size: num(f.size, 8), hmin: num(f.hmin, 0), tol: num(f.tol, 1), fsize: num(f.fsize, 0), finals: num(f.finals, 0), ll: num(f.ll, 0),
    timed: f.timed, style: f.style, qrounds: num(f.qrounds, 0), min_races: num(f.min_races, 1), max_finals: num(f.max_finals, 4), rounds: num(f.rounds, 3), para_runs: num(f.para_runs, 3) });
  useEffect(() => { if (first.current) { first.current = false; return; } onPreview?.(vals()); }, [JSON.stringify(f)]);
  const save = async () => {
    setBusy(true);
    try { await saveFormat(race, ev, vals()); toast(t('saved')); onSaved(); } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  const A = f.format !== 'B';
  const nf = (k: keyof typeof f, lab: string, hint?: string) => <label class="field"><span>{lab}</span><input name={k} inputMode="numeric" value={String(f[k])}
    onInput={e => setF({ ...f, [k]: (e.target as HTMLInputElement).value })} />{hint && <small class="muted">{hint}</small>}</label>;
  const sf = (k: keyof typeof f, lab: string, opts: [string, string][], hint?: string) => <label class="field"><span>{lab}</span><select name={k} value={String(f[k])}
    onChange={e => setF({ ...f, [k]: (e.target as HTMLSelectElement).value })}>{opts.map(([v, l]) => <option value={v}>{l}</option>)}</select>{hint && <small class="muted">{hint}</small>}</label>;
  return (
    <div class="stack" id="hz-format">
      <h4 class="fsub">{t('fm.s_base')}</h4>
      <div class="grid3">
        {sf('format', t('hz.f_format'), [['A', t('hz.f_a')], ['B', t('hz.f_b')]])}
        <label class="field"><span>{t('hz.f_timed')}</span><Check label={t('hz.f_timed_l')} checked={f.timed} onChange={v => setF({ ...f, timed: v })} name="timed" /><small class="muted">{f.timed ? t('hz.timed_hint') : t('hz.untimed_hint')}</small></label>
        {nf('size', t('hz.f_size'), t('fm.size_h'))}
        {A && nf('hmin', t('fm.hmin'), t('fm.hmin_h'))}
        {A && sf('tol', t('fm.tol'), [['0', t('fm.tol0')], ['1', t('fm.tol1')], ['2', t('fm.tol2')]], t('fm.tol_h'))}
      </div>
      <h4 class="fsub">{t('fm.s_run')}</h4>
      <div class="grid3">
        {A ? <>{sf('style', t('hz.f_style'), STYLES.map(s => [s, t('hz.s_' + s)] as [string, string]))}
          {sf('qrounds', t('fm.qrounds'), [0, 1, 2, 3].map(v => [String(v), t('fm.q' + v)] as [string, string]))}
          {sf('min_races', t('fm.min_races'), [['1', t('fm.mr1')], ['2', t('fm.mr2')]])}</>
          : nf('rounds', t('hz.f_rounds'), t('fm.rounds_h'))}
        {nf('para_runs', t('hz.f_para_runs'), t('hz.f_para_hint'))}
      </div>
      <h4 class="fsub">{t('fm.s_finals')}</h4>
      <div class="grid3">
        {nf('finals', t('hz.f_finals'), t('hz.f_finals_hint'))}
        {A && nf('max_finals', t('fm.max_finals'), t('fm.max_finals_h'))}
        {nf('fsize', t('hz.f_fsize'), t('hz.f_fsize_hint'))}
        {nf('ll', t('hz.f_ll'), t('hz.f_ll_hint'))}
      </div>
      <div class="actions">{onPreview && <Button id="fm-reset" onClick={() => { setF(init()); first.current = true; onPreview(null); }}>{t('fm.reset_changes')}</Button>}
        <Button variant="primary" busy={busy} onClick={save} id="hz-format-save">{saveLabel ?? t('fm.save_all')}</Button></div>
    </div>
  );
}

addTexts({
  'fm.all': 'všichni', 'fm.only_a': 'jen A', 'fm.p_start': 'Start', 'fm.max': 'max. {n}', 'fm.p_times': 'Časy', 'fm.measured': 'měříme', 'fm.order_only': 'jen pořadí',
  'fm.p_finals': 'Finále', 'fm.p_rounds': 'Vícekolová kvalifikace', 'fm.n_rounds': '{n} kol', 'fm.p_style': 'Průběh', 'fm.also': 'platí i pro {d}',
  'fm.running': '{d} už běží.', 'fm.running_t': 'Kategorie, které jely, jsou zamčené – změna pro všechny je nemění. Ostatní lze měnit volně.',
  'fm.preview': 'Karty kategorií ukazují náhled s neuloženými hodnotami.', 'fm.nobody': 'Do disciplíny zatím nikdo není přihlášený (se stavem OK). Kategorie se tu ukážou po registraci.',
  'fm.lg_rec': 'doporučený počet kol', 'fm.reseeded': 'Formát uložen, kategorie nasazena znovu: {m}', 'fm.unlocked': 'Kategorie odemčená – změna formátu ji nasadí znovu (smaže rozjížďky a výsledky).',
  'fm.r_size': 'Kolik se vejde na start', 'fm.r_timed': 'Časy v rozjížďkách', 'fm.r_finals': 'Finále', 'fm.r_style': 'Průběh závodu', 'fm.r_rounds': 'Vícekolová kvalifikace',
  'fm.size': 'Max. v rozjížďce', 'fm.size_h': 'podle šířky startu', 'fm.hmin': 'Nejméně v rozjížďce', 'fm.hmin_h': '0 = 60 % z max.', 'fm.tol': 'Přeplnění',
  'fm.tol0': 'nepovolit', 'fm.tol1': 'o 1 místo', 'fm.tol2': 'o 2 místa', 'fm.tol_h': 'jen když ušetří celé kolo', 'fm.yes_measure': 'Ano, měříme',
  'fm.timed_h': 'Bez časů postupuje z každé rozjížďky stejný počet závodníků.', 'fm.fin': 'Finále', 'fm.all_final': 'Všichni jedou finále', 'fm.finals_h': 'Kdo se do finále nevejde, vypadne v předchozím kole.',
  'fm.fsize': 'Ve finále nejvýš', 'fm.fsize_h': '0 = jako rozjížďka', 'fm.ll_h': '0 = žádní', 'fm.max_finals': 'Nejvíc finále', 'fm.max_finals_h': 'když jedou všichni (počet finále 0)',
  'fm.recommended': 'doporučeno', 'fm.st_fast': 'co nejméně kol – obvykle rozjížďky a finále', 'fm.st_bal': 'velká pole dostanou semifinále, kolo vyřadí nejvýš asi dvě třetiny',
  'fm.st_more': 'každý si víc zajede, kolo vyřadí nejvýš polovinu – delší program', 'fm.qrounds': 'Kol před finále', 'fm.q0': 'auto (podle průběhu)', 'fm.q1': '1 – rozjížďky',
  'fm.q2': '2 – se semifinále', 'fm.q3': '3 – s další kvalifikací', 'fm.qrounds_h': 'u kategorie jde změnit', 'fm.min_races': 'Min. jízd', 'fm.mr1': 'stačí finále', 'fm.mr2': 'vždy aspoň 2',
  'fm.mr_h': 'malé kategorie: rozjížďky + finále', 'fm.rounds': 'Počet kol', 'fm.rounds_h': 'pak finále podle bodů', 'fm.only_new': 'Platí jen pro kategorie, které ještě nejely.',
  'fm.unl_t': 'Změnit formát kategorie {g}?', 'fm.unl_text': 'Kategorie už jela: odjeto {d} z {n} rozjížděk. Změnou formátu se smaže její rozdělení do rozjížděk i všechny výsledky a kategorie se nasadí znovu. Změna se zapíše do historie změn.',
  'fm.unl_type': 'Pro potvrzení napište SMAZAT', 'fm.unl_go': 'Odemknout', 'fm.unlock': 'Odemknout a změnit…', 'fm.locked': 'Zamčeno', 'fm.raced': 'odjeto {d} z {n} rozjížděk',
  'fm.not_yet': 'ještě nejela', 'fm.pts_text': 'vícekolová kvalifikace ({n} kol) → finále podle bodů ({f}{l})', 'fm.rounds_l': 'Kol:', 'fm.ll': 'Lucky losers',
  'fm.reset_t': 'Vrátit hodnoty pro všechny', 'fm.scheme_t': 'Otevře schéma kol s úpravami kategorie', 'fm.direct_final': 'rovnou finále', 'fm.pv_round': '{n}× {r}. kolo',
  'fm.scheme_title': 'Schéma kol – {d}', 'fm.scheme_h': 'Schéma kol – {d} · {g}', 'fm.n_people': '{n} závodníků', 'fm.close': 'Zavřít', 'fm.or_n': 'nebo vlastní počet',
  'fm.live_b': 'formát B – vícekolová kvalifikace', 'fm.live_stored': 'uložený plán (nasazeno)', 'fm.live_rec': 'doporučený plán', 'fm.own_vals': 'vlastní hodnoty kategorie', 'fm.own_hint': 'prázdné = disciplína, šedě',
  'fm.ro': 'skupina má výsledky – jen ke čtení', 'fm.unl_warn': 'odemčeno – uložení smaže rozjížďky a výsledky kategorie a nasadí ji znovu', 'fm.seeded_warn': 'skupina je nasazená – po uložení ji nasaďte znovu',
  'fm.e_format': 'Formát', 'fm.e_style': 'Styl', 'fm.e_qrounds': 'Kol před fin.', 'fm.e_size': 'Rozj. max', 'fm.e_finals': 'Finále', 'fm.e_fsize': 'Fin. max', 'fm.e_rounds': 'Kol',
  'fm.save_reseed': 'Uložit a nasadit znovu', 'fm.save_grp': 'Uložit pro kategorii', 'fm.loading': 'Načítám…', 'fm.nobody_n': 'Ve skupině zatím nikdo není – zadejte vlastní počet závodníků.',
  'fm.unmet': 'Požadovaný počet kol před finále pro tento počet nejde – použije se doporučený plán.', 'fm.rec_plan': 'Doporučený', 'fm.alt': 'Alternativa {n}', 'fm.n_heats': '{n} rozjížděk',
  'fm.stored': 'uložený plán', 'fm.used': 'použije se', 'fm.use_plan': 'Použít tento plán pro kategorii', 'fm.discard': 'Neuložené změny kategorie se zahodí. Pokračovat?',
  'fm.st_done': 'dojeto', 'fm.st_run': 'probíhá', 'fm.st_plan': 'plán', 'fm.in_finals': 'v {n} finále', 'fm.in_heats': 'v {n} rozj.', 'fm.out': 'vypadne {n}',
  'fm.ll_foot': 'lucky losers: {n} nejlepší z nižšího finále jedou ve vyšším (finále se jedou od nejnižšího)', 'fm.s_base': 'Základ', 'fm.s_run': 'Průběh', 'fm.s_finals': 'Finále',
  'fm.reset_changes': 'Zrušit změny', 'fm.save_all': 'Uložit pro všechny',
}, {
  'fm.all': 'all', 'fm.only_a': 'A only', 'fm.p_start': 'Start', 'fm.max': 'max. {n}', 'fm.p_times': 'Times', 'fm.measured': 'measured', 'fm.order_only': 'order only',
  'fm.p_finals': 'Finals', 'fm.p_rounds': 'Multi-round qualification', 'fm.n_rounds': '{n} rounds', 'fm.p_style': 'Progress', 'fm.also': 'also for {d}',
  'fm.running': '{d} is under way.', 'fm.running_t': 'Categories that have raced are locked – changes for all do not affect them. Others can be changed freely.',
  'fm.preview': 'Category cards show a preview with unsaved values.', 'fm.nobody': 'Nobody is entered in this event yet (status OK). Categories appear here after registration.',
  'fm.lg_rec': 'recommended number of rounds', 'fm.reseeded': 'Format saved, category re-seeded: {m}', 'fm.unlocked': 'Category unlocked – a format change re-seeds it (heats and results are deleted).',
  'fm.r_size': 'How many fit on the start', 'fm.r_timed': 'Times in heats', 'fm.r_finals': 'Finals', 'fm.r_style': 'Race progress', 'fm.r_rounds': 'Multi-round qualification',
  'fm.size': 'Max. per heat', 'fm.size_h': 'by start width', 'fm.hmin': 'Min. per heat', 'fm.hmin_h': '0 = 60 % of max.', 'fm.tol': 'Overfill',
  'fm.tol0': 'not allowed', 'fm.tol1': 'by 1 place', 'fm.tol2': 'by 2 places', 'fm.tol_h': 'only when it saves a whole round', 'fm.yes_measure': 'Yes, measured',
  'fm.timed_h': 'Without times the same number advances from each heat.', 'fm.fin': 'Final', 'fm.all_final': 'Everybody races a final', 'fm.finals_h': 'Who does not fit in the finals is out in the previous round.',
  'fm.fsize': 'Max. in a final', 'fm.fsize_h': '0 = like a heat', 'fm.ll_h': '0 = none', 'fm.max_finals': 'Max. finals', 'fm.max_finals_h': 'when everybody races (finals 0)',
  'fm.recommended': 'recommended', 'fm.st_fast': 'fewest rounds – usually heats and finals', 'fm.st_bal': 'big fields get semifinals, a round knocks out at most about two thirds',
  'fm.st_more': 'more racing for everybody, a round knocks out at most half – longer programme', 'fm.qrounds': 'Rounds before finals', 'fm.q0': 'auto (by progress)', 'fm.q1': '1 – heats',
  'fm.q2': '2 – with semifinals', 'fm.q3': '3 – with another qualification', 'fm.qrounds_h': 'can be changed per category', 'fm.min_races': 'Min. races', 'fm.mr1': 'final is enough', 'fm.mr2': 'always at least 2',
  'fm.mr_h': 'small categories: heats + final', 'fm.rounds': 'Rounds', 'fm.rounds_h': 'then finals by points', 'fm.only_new': 'Applies only to categories that have not raced yet.',
  'fm.unl_t': 'Change the format of {g}?', 'fm.unl_text': 'The category has raced: {d} of {n} heats done. A format change deletes its heats and all results and re-seeds the category. The change is logged.',
  'fm.unl_type': 'Type DELETE to confirm', 'fm.unl_go': 'Unlock', 'fm.unlock': 'Unlock and change…', 'fm.locked': 'Locked', 'fm.raced': '{d} of {n} heats done',
  'fm.not_yet': 'not raced yet', 'fm.pts_text': 'multi-round qualification ({n} rounds) → finals by points ({f}{l})', 'fm.rounds_l': 'Rounds:', 'fm.ll': 'Lucky losers',
  'fm.reset_t': 'Back to the values for all', 'fm.scheme_t': 'Opens the round scheme with category settings', 'fm.direct_final': 'final only', 'fm.pv_round': '{n}× round {r}',
  'fm.scheme_title': 'Round scheme – {d}', 'fm.scheme_h': 'Round scheme – {d} · {g}', 'fm.n_people': '{n} competitors', 'fm.close': 'Close', 'fm.or_n': 'or own number',
  'fm.live_b': 'format B – multi-round qualification', 'fm.live_stored': 'stored plan (seeded)', 'fm.live_rec': 'recommended plan', 'fm.own_vals': 'category values', 'fm.own_hint': 'empty = event value, grey',
  'fm.ro': 'the group has results – read only', 'fm.unl_warn': 'unlocked – saving deletes the category heats and results and re-seeds it', 'fm.seeded_warn': 'the group is seeded – re-seed it after saving',
  'fm.e_format': 'Format', 'fm.e_style': 'Style', 'fm.e_qrounds': 'Rounds before F', 'fm.e_size': 'Heat max', 'fm.e_finals': 'Finals', 'fm.e_fsize': 'Final max', 'fm.e_rounds': 'Rounds',
  'fm.save_reseed': 'Save and re-seed', 'fm.save_grp': 'Save for category', 'fm.loading': 'Loading…', 'fm.nobody_n': 'Nobody in the group yet – enter your own number of competitors.',
  'fm.unmet': 'The requested rounds before finals are not possible for this number – the recommended plan is used.', 'fm.rec_plan': 'Recommended', 'fm.alt': 'Alternative {n}', 'fm.n_heats': '{n} heats',
  'fm.stored': 'stored plan', 'fm.used': 'will be used', 'fm.use_plan': 'Use this plan for the category', 'fm.discard': 'Unsaved category changes will be lost. Continue?',
  'fm.st_done': 'done', 'fm.st_run': 'running', 'fm.st_plan': 'plan', 'fm.in_finals': 'in {n} finals', 'fm.in_heats': 'in {n} heats', 'fm.out': '{n} out',
  'fm.ll_foot': 'lucky losers: {n} best of a lower final race the higher one (finals run from the lowest)', 'fm.s_base': 'Basics', 'fm.s_run': 'Progress', 'fm.s_finals': 'Finals',
  'fm.reset_changes': 'Discard changes', 'fm.save_all': 'Save for all',
});
