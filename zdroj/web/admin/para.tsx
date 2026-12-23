import { useEffect, useMemo, useRef, useState } from 'preact/hooks';
import { ApiError, call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { ulid } from '../shared/ulid';
import { Badge, Button, Check, Field, Select, toast, toastErr, ask } from '../shared/ui';
import { hasParts } from '../shared/ldpart';
import { LdControl } from './ldcontrol';
import type { Race } from './races';
import type { Entry } from './race';
import { DiscChips } from './entries';
import { PageHead } from './shell';
import { Racer, ResFlag, ResStatus, Seg } from './kit';
import { adminDevice, fmtMs, parseMs, placeByTime, pushResults, type ResRow } from './heats';
import { ResGroup } from './results';
import { FINISH_SOUND, playSound, preloadSound } from '../shared/sound';

/**
 * Para (2.8.6, jako 0.21.9+): para závod jako samostatná část závodu. Přepínač Sprint / Technical / Long distance / Výsledky.
 * Časované jízdy sprintu a technicalu (muži a ženy jedou společně, vyhlašují se zvlášť) se zápisem časů a stavů přímo v tabulce,
 * měření v administraci (▶ Start rozjížďky, Cíl klepnutím nebo startovním číslem), průběžné pořadí (součet bez nejhorší jízdy × faktor PD).
 * Long distance para (2.8.21): v para závodě samostatná část – start, cíl i ukončení přímo tady (LdControl part para). Výsledky disciplín po kategoriích a celkové pořadí.
 * Mimo para závod (ParaSup v běžných jízdách) zůstává přehled závodníků a výsledků.
 */
addTexts({
  'pa.mode_race': 'Para závod – vlastní jízdy a vyhlášení', 'pa.mode_cat': 'Kategorie ParaSup v běžných jízdách', 'pa.who': 'Závodníci', 'pa.class': 'Třída', 'pa.none': 'Žádní para závodníci.',
  'pa.missing': '{n} bez třídy PD – doplňte v přihlášce.', 'pa.results': 'Výsledky para', 'pa.no_res': 'Zatím žádné výsledky.', 'pa.hint': 'Jízdy para závodníků se nasazují a měří v záložkách disciplín.',
  'pa.title': '♿ Para závod', 'pa.d_R': 'Výsledky', 'pa.d_W': 'Závodníci', 'pa.intro': 'Muži a ženy jedou společně, vyhlašují se zvlášť.',
  'pa.intro_runs': 'Časované jízdy: {r}{w}, součet × faktor třídy PD.', 'pa.intro_worst': ' (při 2 a více se nejhorší škrtá)', 'pa.intro_ld': 'Long distance: čas × faktor třídy PD.',
  'pa.intro_all': 'Celkové pořadí: součet přepočtených časů ze všech disciplín para závodu.', 'pa.factors': 'Faktory', 'pa.settings': '⚙ Nastavení para', 'pa.sched': 'Harmonogram →',
  'pa.no_discs': 'Para závod se nekoná v žádné disciplíně – vyberte je v Nastavení → Para.', 'pa.not_here': 'Disciplína se nekoná.',
  'pa.elig': '{n} přihlášených', 'pa.max': 'max. {n} v rozjížďce', 'pa.seed': 'Nasadit jízdy', 'pa.reseed': 'Nasadit znovu', 'pa.print': '🖨 Startovky',
  'pa.seed_q': 'Nasadit para {d} – všichni dohromady, {r}× jízda?', 'pa.reseed_q': ' Dosavadní jízdy se nahradí.',
  'pa.not_seeded': 'Jízdy ještě nejsou nasazené. Nasadí se všichni para závodníci dohromady – v každé jízdě s jinými soupeři.', 'pa.nobody': 'Do para {d} zatím nikdo není přihlášený.',
  'pa.uns': 'Nezařazení (přihlášeni po nasazení): {n}', 'pa.add': 'Zařadit', 'pa.run': '{r}. jízda', 'pa.heat': 'Rozjížďka {h}', 'pa.done': 'dojeto', 'pa.wait': 'čeká', 'pa.part': 'zapsáno {d} z {n}',
  'pa.th_pos': 'Dr.', 'pa.th_bib': 'Č.', 'pa.th_who': 'Závodník', 'pa.th_time': 'Čas', 'pa.th_st': 'Stav', 'pa.th_pl': 'Poř.',
  'pa.start': '▶ Start', 'pa.start_at': 'start {t}', 'pa.cancel': 'Zrušit start', 'pa.cancel_q': 'Zrušit start rozjížďky? Smažou se časy, pořadí, stavy i časy bez čísla této rozjížďky.',
  'pa.fin': 'Cíl', 'pa.fin_no': 'Cíl – startovní číslo', 'pa.fin_ph': 'číslo + Enter', 'pa.course': 'Na trati – klepnutím cíl', 'pa.course_none': 'Nikdo není na trati.',
  'pa.meas_hint': 'Čas = okamžik cíle − start rozjížďky. Ručně zapsaný čas v tabulce má přednost.', 'pa.no_bib': 'Číslo {n} není na trati.', 'pa.bad_time': 'Neplatný čas „{t}“ (m:ss.d).',
  'pa.stand': 'Průběžné pořadí', 'pa.stand_hint': 'Součet jízd bez nejhorší × faktor třídy PD; pořadí zvlášť ženy a muži ve Výsledcích.',
  'pa.ld_hint': 'Long distance para se měří v záložce Long distance (start vlny, cíl) nebo v mobilní časomíře v pohledu Para.', 'pa.ld_open': 'Otevřít Long distance →', 'pa.ld_title': 'Long distance – para', 'pa.ld_apart': 'Para long jede samostatně: vlastní start, cíl i ukončení, nezávisle na hlavním longu. Výsledný čas = čas × faktor třídy PD. Měřit lze i v mobilní časomíře (pohled Para).',
  'pa.overall': 'Celkové pořadí para závodu', 'pa.overall_none': 'Celkové pořadí vzniká při aspoň dvou disciplínách para závodu.', 'pa.g_F': 'žena', 'pa.g_M': 'muž',
  'pa.ro': 'Jen ke čtení – závod je převzatý do notebooku.',
  'pa.fr_btn': 'Dojezd', 'pa.fin_count': 'nepřiřazeno {n}', 'pa.fin_big': 'Velké', 'pa.fin_small': 'Malé', 'pa.fin_last': 'poslední: {t}', 'pa.fr_pick': 'Čas {t} – klepněte na Cíl u závodníka (v tabulce, na dlaždici nebo číslem), komu patří.', 'pa.fr_unsel': 'Zrušit výběr',
  'pa.fr_del': 'Smazat čas', 'pa.fr_before': 'Čas bez čísla je před startem této rozjížďky.', 'pa.fr_left': 'Všichni mají výsledek – nepřiřazené časy bez čísla: {n}.',
  'pa.fr_drop': 'Zahodit nepřiřazené časy bez čísla ({n})?', 'pa.fr_dropbtn': 'Zahodit',
  'pa.bk_btn': 'Přiřadit časy ({n})', 'pa.bk_on': 'Přiřazuji časy', 'pa.bk_next': 'další: {t} (zbývá {n}). Stiskněte Cíl u závodníků v pořadí, jak dojeli (tabulka, dlaždice nebo číslo).',
  'pa.bk_none': 'všechny časy přiřazené.', 'pa.bk_undo': 'Vrátit poslední', 'pa.bk_off': 'Hotovo', 'pa.bk_done': 'Všechny časy přiřazené.',
  'ps.title': 'Para', 'ps.mode': 'Hodnocení', 'ps.mode_cat': 'Běžný závod – ParaSup je podkategorie Sportu', 'ps.mode_race': 'Para závod – ParaSup hlavní kategorie, čas × faktor',
  'ps.discs': 'Para jede (vlastní záložka Para)', 'ps.runs_S': 'Jízdy – Sprint', 'ps.runs_T': 'Jízdy – Technical', 'ps.runs_hint': 'nejhorší se škrtá', 'ps.factor': 'Faktor {k}',
  'ps.hint': 'Para závod: muži a ženy jedou společně a vyhlašují se zvlášť, třída PD1–PD4 je u závodníka povinná. Sprint a technical jedou para závodníci jako časované jízdy pro všechny – při 2 a více jízdách se nejhorší škrtá, součet se násobí faktorem třídy. Long distance: čas × faktor. Celkové pořadí = součet přepočtených časů.',
  'ps.default': 'výchozí {v}', 'ps.saved': 'Nastavení para uloženo.',
}, {
  'pa.mode_race': 'Para race – own heats and awards', 'pa.mode_cat': 'ParaSup category in regular heats', 'pa.who': 'Competitors', 'pa.class': 'Class', 'pa.none': 'No para competitors.',
  'pa.missing': '{n} without a PD class – fill it in the entry.', 'pa.results': 'Para results', 'pa.no_res': 'No results yet.', 'pa.hint': 'Para heats are seeded and timed in the event tabs.',
  'pa.title': '♿ Para race', 'pa.d_R': 'Results', 'pa.d_W': 'Competitors', 'pa.intro': 'Men and women race together and are ranked separately.',
  'pa.intro_runs': 'Timed runs: {r}{w}, sum × PD class factor.', 'pa.intro_worst': ' (with 2 or more the worst is dropped)', 'pa.intro_ld': 'Long distance: time × PD class factor.',
  'pa.intro_all': 'Overall: sum of the adjusted times of all para events.', 'pa.factors': 'Factors', 'pa.settings': '⚙ Para settings', 'pa.sched': 'Schedule →',
  'pa.no_discs': 'The para race has no events – choose them in Settings → Para.', 'pa.not_here': 'Event not held.',
  'pa.elig': '{n} entered', 'pa.max': 'max. {n} per heat', 'pa.seed': 'Seed runs', 'pa.reseed': 'Seed again', 'pa.print': '🖨 Start lists',
  'pa.seed_q': 'Seed para {d} – everyone together, {r} runs?', 'pa.reseed_q': ' Existing runs will be replaced.',
  'pa.not_seeded': 'Runs are not seeded yet. All para competitors are seeded together – with different opponents in each run.', 'pa.nobody': 'Nobody is entered in para {d} yet.',
  'pa.uns': 'Not placed (entered after seeding): {n}', 'pa.add': 'Add', 'pa.run': 'Run {r}', 'pa.heat': 'Heat {h}', 'pa.done': 'done', 'pa.wait': 'waiting', 'pa.part': '{d} of {n} recorded',
  'pa.th_pos': 'Pos.', 'pa.th_bib': 'No.', 'pa.th_who': 'Competitor', 'pa.th_time': 'Time', 'pa.th_st': 'Status', 'pa.th_pl': 'Pl.',
  'pa.start': '▶ Start', 'pa.start_at': 'start {t}', 'pa.cancel': 'Cancel start', 'pa.cancel_q': 'Cancel the heat start? Times, places, statuses and times without number of this heat are deleted.',
  'pa.fin': 'Finish', 'pa.fin_no': 'Finish – bib number', 'pa.fin_ph': 'number + Enter', 'pa.course': 'On course – tap to finish', 'pa.course_none': 'Nobody on course.',
  'pa.meas_hint': 'Time = finish moment − heat start. A time typed in the table takes precedence.', 'pa.no_bib': 'Number {n} is not on course.', 'pa.bad_time': 'Invalid time “{t}” (m:ss.d).',
  'pa.stand': 'Standings', 'pa.stand_hint': 'Sum of runs without the worst × PD class factor; women and men ranked separately in Results.',
  'pa.ld_hint': 'Para long distance is timed in the Long distance tab (wave start, finish) or in the mobile timing app, Para view.', 'pa.ld_open': 'Open Long distance →', 'pa.ld_title': 'Long distance – para', 'pa.ld_apart': 'Para long runs separately: own start, finish and closing, independent of the main long. Result = time × PD class factor. Can also be timed in the mobile timing app (Para view).',
  'pa.overall': 'Para race overall', 'pa.overall_none': 'The overall ranking needs at least two para events.', 'pa.g_F': 'woman', 'pa.g_M': 'man',
  'pa.ro': 'Read only – the race is taken over to a laptop.',
  'pa.fr_btn': 'Finish', 'pa.fin_count': '{n} unassigned', 'pa.fin_big': 'Big', 'pa.fin_small': 'Small', 'pa.fin_last': 'last: {t}', 'pa.fr_pick': 'Time {t} – press Finish for the competitor it belongs to (table, tile or number).', 'pa.fr_unsel': 'Deselect',
  'pa.fr_del': 'Delete time', 'pa.fr_before': 'The time without number is before this heat\'s start.', 'pa.fr_left': 'Everyone has a result – unassigned times without number: {n}.',
  'pa.fr_drop': 'Drop the unassigned times without number ({n})?', 'pa.fr_dropbtn': 'Drop',
  'pa.bk_btn': 'Assign times ({n})', 'pa.bk_on': 'Assigning times', 'pa.bk_next': 'next: {t} ({n} left). Press Finish for competitors in the order they finished (table, tile or number).',
  'pa.bk_none': 'all times assigned.', 'pa.bk_undo': 'Undo last', 'pa.bk_off': 'Done', 'pa.bk_done': 'All times assigned.',
  'ps.title': 'Para', 'ps.mode': 'Scoring', 'ps.mode_cat': 'Regular race – ParaSup is a Sport subcategory', 'ps.mode_race': 'Para race – ParaSup main category, time × factor',
  'ps.discs': 'Para races in (own Para tab)', 'ps.runs_S': 'Runs – Sprint', 'ps.runs_T': 'Runs – Technical', 'ps.runs_hint': 'the worst is dropped', 'ps.factor': 'Factor {k}',
  'ps.hint': 'Para race: men and women race together and are ranked separately, the PD1–PD4 class is required. In sprint and technical para competitors do timed runs – with 2 or more runs the worst is dropped, the sum is multiplied by the class factor. Long distance: time × factor. Overall = sum of the adjusted times.',
  'ps.default': 'default {v}', 'ps.saved': 'Para settings saved.',
});

type HEv = Ret<'heatsState'>['heats'][number];
type Start = HEv['starts'][number];
type Cfg = Ret<'paraCfg'>;
type View = Ret<'resultsView'>;
const DNAME: Record<string, string> = { S: 'Sprint', T: 'Technical', L: 'Long distance' };
const ST = ['', 'DNS', 'DNF', 'DSQ'] as const;
const dec = (v: number) => lang.value === 'en' ? String(v) : String(v).replace('.', ',');
const clock = (ms: number) => new Date(ms).toLocaleTimeString('cs-CZ', { hour: '2-digit', minute: '2-digit', second: '2-digit' }) + '.' + Math.floor((ms % 1000) / 100);
const isDone = (r: Start['rows'][number]) => r.status !== '' || r.time !== null;

/** Disciplíny para závodu mezi konanými (jako Domain\Para::discs). */
export function paraDiscs(c: Cfg): string[] {
  if (c.mode !== 'race') return [];
  return ['S', 'T', 'L'].filter(d => c.codes.includes(d) && (c.discs === null || c.discs.includes(d as 'S')));
}

export function ParaTab({ race, rows, sub }: { race: Race; rows: Entry[] | null; sub?: string }) {
  const [cfg, setCfg] = useState<Cfg | null>(null);
  useEffect(() => { call('paraCfg', { race_id: race.id }).then(setCfg).catch(toastErr); }, [race.id]);
  if (!cfg) return null;
  return cfg.mode === 'race' ? <ParaRace race={race} rows={rows} cfg={cfg} sub={sub} /> : <ParaCat race={race} rows={rows} />;
}

/* ---------------- para závod ---------------- */

function ParaRace({ race, rows, cfg, sub }: { race: Race; rows: Entry[] | null; cfg: Cfg; sub?: string }) {
  const discs = paraDiscs(cfg);
  const tabs = [...discs, 'R', 'W'];
  const d = tabs.includes(sub ?? '') ? sub! : tabs[0];
  const [hs, setHs] = useState<HEv[] | null>(null);
  const [res, setRes] = useState<View | null>(null);
  const [off, setOff] = useState(0);
  const [canWrite, setCanWrite] = useState(!race.locked);
  const load = () => {
    call('heatsState', { race_id: race.id }).then(r => setHs(r.heats)).catch(toastErr);
    call('resultsView', { race_id: race.id }).then(setRes).catch(() => {});
  };
  useEffect(() => {
    load();
    const t0 = Date.now();
    call('timingState', { race_id: race.id }).then(s => { setOff(s.now - Math.round((t0 + Date.now()) / 2)); setCanWrite(s.can_write && !race.locked); }).catch(() => {});
  }, [race.id]);
  // průběžné obnovování (měří i telefony)
  useEffect(() => { const iv = window.setInterval(() => { if (document.visibilityState === 'visible') load(); }, 8000); return () => window.clearInterval(iv); }, [race.id]);
  const people = useMemo(() => {
    const m: Record<string, { gender: string; pd: string }> = {};
    for (const e of rows ?? []) m[e.id] = { gender: race.categories.find(c => c.id === e.category_id)?.gender ?? '', pd: e.person.para_class ?? '' };
    return m;
  }, [rows, race]);
  const paraIds = new Set(race.categories.filter(c => c.para).map(c => c.id));
  const list = (rows ?? []).filter(e => e.status !== 'cancelled' && e.category_id && paraIds.has(e.category_id));
  const missing = list.filter(e => !e.person.para_class).length;
  const runs = discs.filter(x => x !== 'L');
  const go = (x: string) => { location.hash = `#race/${race.id}/para/${x}`; };
  return (
    <div class="stack" id="para">
      <PageHead title={t('rt.para')} sub={t('pa.mode_race')} />
      <section class="card stack" id="pa-head">
        <div class="row"><h2 class="grow" style={{ margin: 0 }}>{t('pa.title')}</h2>
          {discs.length > 0 && <Seg items={tabs.map(x => [x, DNAME[x] ?? t('pa.d_' + x)] as [string, string])} value={d} onChange={go} />}</div>
        <p class="small muted" style={{ margin: 0 }}>{t('pa.intro')}{' '}
          {runs.length > 0 && t('pa.intro_runs', { r: runs.map(x => `${DNAME[x]} ${cfg.runs[x as 'S']}×`).join(', '), w: runs.some(x => cfg.runs[x as 'S'] > 1) ? t('pa.intro_worst') : '' }) + ' '}
          {discs.includes('L') && t('pa.intro_ld') + ' '}{discs.length > 1 && t('pa.intro_all') + ' '}
          {t('pa.factors')}: {Object.entries(cfg.factors).map(([k, v]) => `${k} ${dec(v)}`).join(' · ')}.{' '}
          <a href={`#race/${race.id}/settings/para`}>{t('pa.settings')}</a>
          {runs.length > 0 && <> · <a href={`#race/${race.id}/schedule`}>{t('pa.sched')}</a></>}</p>
        {missing > 0 && <div class="banner warn">{t('pa.missing', { n: missing })}</div>}
        {!canWrite && <div class="banner small">{t('pa.ro')}</div>}
      </section>
      {!discs.length ? <div class="card muted">{t('pa.no_discs')}</div>
        : d === 'R' ? <ParaResults res={res} discs={discs} paraIds={paraIds} />
        : d === 'W' ? <ParaWho race={race} list={list} />
        : d === 'L' ? <ParaLd race={race} res={res} paraIds={paraIds} />
        : !hs ? null
        : <Runs race={race} code={d} ev={hs.find(h => h.code === d)} people={people} off={off} canWrite={canWrite} runs={cfg.runs[d as 'S']} reload={load} />}
    </div>
  );
}

function PdBadge({ pd }: { pd: string }) {
  return pd ? <span class="pdb">{pd}</span> : <Badge kind="bad">PD?</Badge>;
}
function GIcon({ g }: { g: string }) {
  return g === 'F' || g === 'M' ? <span class="pa-g" title={t('pa.g_' + g)}>{lang.value === 'en' ? (g === 'F' ? 'W' : 'M') : (g === 'F' ? 'Ž' : 'M')}</span> : null;
}

/** Událost časomíry z administrace (start rozjížďky, cíl, zrušení startu). */
async function pushEv(raceId: string, eventId: string, type: 'hstart' | 'hcancel' | 'tap' | 'void', startId: string, entrant: string | null, off: number, atRaw = Date.now(),
  id = ulid(), data: Record<string, unknown> = {}): Promise<string> {
  const r = await call('timingPush', { race_id: raceId, device: { id: adminDevice(), name: 'admin' },
    events: [{ id, event_id: eventId, type, start_id: startId, at_raw: atRaw, offset: off, seq: 0, entrant_id: entrant, data }] });
  const x = r.results[0];
  if (x && !x.ok) throw new Error(x.msg);
  return x?.msg ?? '';
}

function Runs({ race, code, ev, people, off, canWrite, runs, reload }: { race: Race; code: string; ev?: HEv; people: Record<string, { gender: string; pd: string }>;
  off: number; canWrite: boolean; runs: number; reload: () => void }) {
  const [, tick] = useState(0);
  const [no, setNo] = useState('');
  const [busy, setBusy] = useState(false);
  const noRef = useRef<HTMLInputElement>(null);
  // časy bez čísla (2.8.10): okamžik cíle (hodiny počítače) bez závodníka; číslo se přiřadí později – pak se odešle cíl s tímto okamžikem
  const frKey = `sup2-pa-fr-${race.id}-${code}`;
  const [fr, setFrRaw] = useState<{ id: string; at: number }[]>(() => { try { return JSON.parse(localStorage.getItem(frKey) || '[]'); } catch { return []; } });
  const setFr = (x: { id: string; at: number }[]) => { setFrRaw(x); try { if (x.length) localStorage.setItem(frKey, JSON.stringify(x)); else localStorage.removeItem(frKey); } catch { /* */ } };
  const [sel, setSel] = useState('');
  // velikost tlačítka Dojezd (2.8.13), pamatuje se v prohlížeči
  const [bigFin, setBigFin] = useState(() => { try { return localStorage.getItem('sup2-pa-bigfin') === '1'; } catch { return false; } });
  const setBig = (v: boolean) => { setBigFin(v); try { localStorage.setItem('sup2-pa-bigfin', v ? '1' : '0'); } catch { /* */ } };
  const finPtr = useRef(0);
  const addFr = () => { playSound(FINISH_SOUND); setFr([...fr, { id: ulid(), at: Date.now() }]); };
  useEffect(() => { preloadSound(FINISH_SOUND); }, []);
  // režim „Přiřadit časy“ (2.8.11): Cíl u závodníka vezme nejstarší nepřiřazený čas; Vrátit poslední zruší uložený cíl (void) a čas vrátí
  const [bulk, setBulk] = useState(false);
  const [hist, setHist] = useState<{ ev: string; sid: string; fr: { id: string; at: number } }[]>([]);
  // para závod nasazený před 0.21.9 má časované jízdy po kategoriích (ženy / muži zvlášť) – víc skupin
  const gs = ev?.groups.filter(x => x.para_run) ?? [];
  const g = gs[0];
  const keys = new Set(gs.map(x => x.key));
  const legacy = gs.length > 1 || (!!g && g.key !== 'para');
  const n = gs.reduce((a, x) => a + x.n, 0);
  const unseeded = gs.flatMap(x => x.unseeded);
  const starts = ev && g ? ev.starts.filter(s => keys.has(s.grp)).sort((a, b) => a.round - b.round || a.heat - b.heat || a.grp_name.localeCompare(b.grp_name)) : [];
  const running = starts.filter(s => s.at !== null && !s.rows.every(isDone));
  useEffect(() => { if (!running.length) return; const iv = window.setInterval(() => tick(x => x + 1), 200); return () => window.clearInterval(iv); }, [running.length]);
  if (!ev || !g) return <div class="card muted">{ev ? t('pa.nobody', { d: DNAME[code] }) : t('pa.not_here')}</div>;
  const E = ev.entrants;
  const now = Date.now() + off;
  const act = async (fn: () => Promise<string | undefined | void>) => {
    if (busy) return; setBusy(true);
    try { const m = await fn(); if (m) toast(m); } catch (e) { toastErr(e); } finally { setBusy(false); reload(); }
  };
  const seed = (force = false): Promise<void> => act(async () => {
    try { let m = ''; for (const x of gs) m = (await call('heatsSeed', { race_id: race.id, event_id: ev.id, grp: x.key, force })).message; return m; }
    catch (e) { if (e instanceof ApiError && e.code === 'CONFLICT' && await ask(e.message)) { await seed(true); return; } throw e; }
  });
  const askSeed = async () => { if (await ask(t('pa.seed_q', { d: DNAME[code], r: runs }) + (starts.length ? t('pa.reseed_q') : ''))) seed(starts.length > 0); };
  const addOne = (id: string) => act(async () => {
    const o = await call('heatsAddOptions', { race_id: race.id, event_id: ev.id, entry_id: id });
    if (o.blocked) throw new Error(o.blocked);
    return (await call('heatsAdd', { race_id: race.id, event_id: ev.id, entry_id: id, start_ids: o.rounds.map(r => r.suggest) })).message;
  });
  // uložení jedné rozjížďky (čas nebo stav změněný v tabulce) – událost result nahradí dosavadní výsledky rozjížďky
  const saveHeat = (s: Start, id: string, patch: { time?: string; status?: string }) => {
    const out: ResRow[] = [];
    for (const r of s.rows) {
      let st: string = r.status, tm = r.time;
      if (r.id === id) {
        if (patch.status !== undefined) { st = patch.status; if (st) tm = null; }
        if (patch.time !== undefined) {
          const v = parseMs(patch.time);
          if (v !== null && Number.isNaN(v)) { toast(t('pa.bad_time', { t: patch.time }), { err: true }); return; }
          tm = v;
        }
      }
      out.push({ id: r.id, place: null, time: st ? null : tm, status: st });
    }
    placeByTime(out);
    act(() => pushResults(race.id, ev.id, [{ startId: s.id, rows: out }]));
  };
  const selFr = fr.find(x => x.id === sel);
  const nextFr = bulk ? [...fr].sort((a, b) => a.at - b.at)[0] : undefined;
  const finish = (s: Start, id: string) => {
    const f = selFr ?? nextFr;
    if (f) {
      if (s.at === null || f.at + off < s.at) { toast(t('pa.fr_before'), { err: true }); return Promise.resolve(); }
      const rest = fr.filter(x => x.id !== f.id);
      setFr(rest); setSel('');
      const evId = ulid();
      setHist([...hist, { ev: evId, sid: s.id, fr: f }]);
      if (bulk && !rest.length) { setBulk(false); toast(t('pa.bk_done')); }
      return act(() => pushEv(race.id, ev.id, 'tap', s.id, id, off, f.at, evId));
    }
    return act(() => pushEv(race.id, ev.id, 'tap', s.id, id, off));
  };
  const undoAssign = () => {
    const h = hist[hist.length - 1];
    if (!h) return;
    setHist(hist.slice(0, -1));
    setFr([...fr, h.fr].sort((a, b) => a.at - b.at));
    if (!bulk) setBulk(true);
    act(() => pushEv(race.id, ev.id, 'void', h.sid, null, off, Date.now(), ulid(), { ref: h.ev }));
  };
  const runStart = running.length ? Math.min(...running.map(x => x.at!)) : null;
  const frLabel = (x: { at: number }) => runStart !== null && x.at + off >= runStart ? fmtMs(x.at + off - runStart) : clock(x.at + off);
  const course = running.flatMap(s => s.rows.filter(r => !isDone(r)).map(r => ({ s, r })));
  const finNo = (e: Event) => {
    e.preventDefault();
    const n = no.trim(); if (!n) return;
    const hit = course.find(x => String(E[x.r.id]?.bib ?? '') === n);
    setNo('');
    if (!hit) { toast(t('pa.no_bib', { n }), { err: true }); return; }
    finish(hit.s, hit.r.id).then(() => noRef.current?.focus());
  };
  const rounds = [...new Set(starts.map(s => s.round))];
  const label = (id: string) => E[id];
  return (
    <div class="pa-lay" data-disc={code}>
      <div class="stack">
        <section class="card stack">
          <div class="row"><span class="grow"><b>{DNAME[code]}</b> · {t('pa.elig', { n })} · {t('pa.max', { n: g.cfg.size })}</span>
            {canWrite && <Button size="small" variant={starts.length ? undefined : 'primary'} id="pa-seed" onClick={askSeed}>{starts.length ? t('pa.reseed') : t('pa.seed')}</Button>}
            {starts.length > 0 && <Button size="small" onClick={() => window.print()}>{t('pa.print')}</Button>}</div>
          {unseeded.length > 0 && <div class="banner warn small" id="pa-uns"><b>{t('pa.uns', { n: unseeded.length })}</b>
            <div class="row" style={{ marginTop: '4px' }}>{unseeded.map(id => <span class="chip">{label(id)?.bib ?? ''} {label(id)?.last} {label(id)?.first}
              {canWrite && <Button size="small" onClick={() => addOne(id)}>{t('pa.add')}</Button>}</span>)}</div></div>}
        </section>
        {canWrite && (starts.some(s => s.at !== null) || fr.length > 0) && <section class="card stack pa-meas" id="pa-meas">
          <form class="row" onSubmit={finNo} autoComplete="off">
            <label class="field grow"><span>{t('pa.fin_no')}</span><input ref={noRef} id="pa-no" inputMode="numeric" maxLength={4} placeholder={t('pa.fin_ph')} value={no}
              onInput={e => setNo((e.target as HTMLInputElement).value.replace(/\D/g, ''))} /></label>
            <Button type="submit" variant="primary">{t('pa.fin')}</Button></form>
          {bigFin && <div class="pa-finfs" id="pa-finfs" role="dialog" aria-label={t('pa.fr_btn')}>
            <button type="button" class="pa-frbig" id="pa-free" onPointerDown={e => { e.preventDefault(); finPtr.current = Date.now(); addFr(); }}
              onClick={() => { if (Date.now() - finPtr.current > 1500) addFr(); }}><b>{t('pa.fr_btn').toUpperCase()}</b>
              {fr.length > 0 && <span class="mono">{t('pa.fin_last', { t: frLabel(fr[fr.length - 1]) })} · {t('pa.fin_count', { n: fr.length })}</span>}</button>
            <button type="button" class="pa-finsmall" id="pa-fsmall" onClick={() => setBig(false)}>⇲ {t('pa.fin_small')}</button></div>}
          <div class="row">{!bigFin && <button type="button" class="btn pa-frbtn" id="pa-free" onPointerDown={e => { e.preventDefault(); finPtr.current = Date.now(); addFr(); }}
              onClick={() => { if (Date.now() - finPtr.current > 1500) addFr(); }}>⚑ {t('pa.fr_btn')}</button>}
            <button type="button" class="btn small" id="pa-fsize" aria-pressed={bigFin} onClick={() => setBig(!bigFin)}>{bigFin ? '⇲ ' + t('pa.fin_small') : '⇱ ' + t('pa.fin_big')}</button>
            {fr.length > 0 && <span class="row pa-frs" id="pa-frs">{fr.map(x => <button type="button" class={'pa-frchip' + (sel === x.id ? ' sel' : '')} onClick={() => setSel(sel === x.id ? '' : x.id)}>? {frLabel(x)}</button>)}</span>}</div>
            {fr.length > 0 && !bulk && <Button id="pa-bulk" onClick={() => { setSel(''); setBulk(true); }}>≡ {t('pa.bk_btn', { n: fr.length })}</Button>}
          {bulk && <div class="banner warn small row pa-bkban" id="pa-bkban"><span class="grow"><b>{t('pa.bk_on')}</b> · {nextFr ? t('pa.bk_next', { t: frLabel(nextFr), n: fr.length }) : t('pa.bk_none')}</span>
            <Button size="small" id="pa-bkundo" disabled={!hist.length} onClick={undoAssign}>↶ {t('pa.bk_undo')}</Button>
            <Button size="small" variant="primary" id="pa-bkoff" onClick={() => setBulk(false)}>{t('pa.bk_off')}</Button></div>}
          {selFr && <div class="banner warn small row" id="pa-frban"><span class="grow">{t('pa.fr_pick', { t: frLabel(selFr) })}</span>
            <Button size="small" onClick={() => setSel('')}>{t('pa.fr_unsel')}</Button>
            <Button size="small" variant="danger" id="pa-frdel" onClick={() => { const rest = fr.filter(x => x.id !== sel); setFr(rest); setSel(''); if (!rest.length) setBulk(false); }}>✕ {t('pa.fr_del')}</Button></div>}
          {fr.length > 0 && !course.length && <div class="banner warn small row" id="pa-frleft"><span class="grow">{t('pa.fr_left', { n: fr.length })}</span>
            <Button size="small" onClick={async () => { if (await ask(t('pa.fr_drop', { n: fr.length }))) { setFr([]); setSel(''); } }}>{t('pa.fr_dropbtn')}</Button></div>}
          {course.length ? <><div class="small muted">{t('pa.course')}</div>
            <div class="pa-tiles">{course.map(({ s, r }) => <button type="button" class="pa-tile" data-fin={E[r.id]?.bib ?? ''} onClick={() => finish(s, r.id)}>
              <b>{E[r.id]?.bib ?? '–'}</b><small>{E[r.id]?.last} · {t('pa.run', { r: s.round })}</small></button>)}</div></>
            : <p class="small muted" style={{ margin: 0 }}>{t('pa.course_none')}</p>}
          <p class="small muted" style={{ margin: 0 }}>{t('pa.meas_hint')}</p>
        </section>}
        {!starts.length && <div class="card muted">{n ? t('pa.not_seeded') : t('pa.nobody', { d: DNAME[code] })}</div>}
        {rounds.map(rd => {
          const ss = starts.filter(s => s.round === rd);
          const all = ss.flatMap(s => s.rows), nd = all.filter(isDone).length;
          return (
            <section class="card stack pa-run" data-round={rd}>
              <div class="row"><h3 class="grow" style={{ margin: 0 }}>{t('pa.run', { r: rd })}</h3>
                <Badge kind={nd === all.length ? 'good' : nd ? 'info' : ''}>{nd === all.length ? t('pa.done') : nd ? t('pa.part', { d: nd, n: all.length }) : t('pa.wait')}</Badge></div>
              {ss.map(s => {
                const done = s.rows.every(isDone);
                const fins = s.rows.filter(r => r.time !== null).map(r => r.time!);
                return (
                  <div class="pa-heat" data-heat={s.name}>
                    <div class="row small pa-hh"><span class="grow"><b>{t('pa.heat', { h: s.heat })}</b>{legacy ? ' · ' + s.grp_name : ''}{s.seq ? ` · č. ${s.seq}` : ''}{s.time ? ' · ' + s.time : ''}</span>
                      {s.at !== null && <span class={'pa-clock mono' + (done ? ' stopped' : '')}>{done ? (fins.length ? fmtMs(Math.max(...fins)) : '–') : fmtMs(Math.max(0, now - s.at))}</span>}
                      {canWrite && (s.at === null
                        ? !done && <Button size="small" variant="primary" data-hstart={s.name} onClick={() => act(() => pushEv(race.id, ev.id, 'hstart', s.id, null, off))}>{t('pa.start')}</Button>
                        : <><span class="muted">{t('pa.start_at', { t: clock(s.at) })}</span>
                          <Button size="small" variant="danger" onClick={async () => {
                            if (!await ask(t('pa.cancel_q'), { danger: true })) return;
                            // 2.8.12: časy bez čísla po zrušeném startu zmizí, pokud nemohou patřit jiné běžící rozjížďce (odstartovala před nimi)
                            const others = running.filter(x => x.id !== s.id).map(x => x.at!);
                            const rest = fr.filter(x => x.at + off < s.at! || others.some(o => o <= x.at + off));
                            if (rest.length !== fr.length) { setFr(rest); setSel(''); if (!rest.length) setBulk(false); }
                            act(() => pushEv(race.id, ev.id, 'hcancel', s.id, null, off)); }}>{t('pa.cancel')}</Button></>)}
                    </div>
                    <div class="tablewrap"><table class="table pa-t">
                      <thead><tr><th class="num">{t('pa.th_pos')}</th><th>{t('pa.th_who')}</th><th>{t('pa.class')}</th><th class="num">{t('pa.th_time')}</th><th>{t('pa.th_st')}</th><th class="num">{t('pa.th_pl')}</th></tr></thead>
                      <tbody>{[...s.rows].sort((a, b) => a.pos - b.pos).map(r => {
                        const p = E[r.id], pp = people[r.id] ?? { gender: '', pd: '' };
                        return (
                          <tr data-id={p?.bib ?? ''} class={p?.cancelled ? 'off' : ''}>
                            <td class="num small muted">{r.pos}</td>
                            <td><span class="row nowrap" style={{ gap: '6px' }}><GIcon g={pp.gender} /><Racer id={r.id} bib={p?.bib ?? null} color={p?.color} first={p?.first} last={p?.last} club={p?.club} /></span></td>
                            <td><PdBadge pd={pp.pd} /></td>
                            <td class="num nowrap">
                              {canWrite && s.at !== null && !isDone(r) && <Button size="small" variant="primary" class="pa-cil" onClick={() => finish(s, r.id)}>{t('pa.fin')}</Button>}{' '}
                              <TimeIn key={s.id + r.id + (r.time ?? '')} value={fmtMs(r.time)} disabled={!canWrite || !!r.status} label={`${t('pa.th_time')} ${p?.last ?? ''}`}
                                onSave={v => saveHeat(s, r.id, { time: v })} /></td>
                            <td><select class="pa-st" value={r.status} disabled={!canWrite} aria-label={`${t('pa.th_st')} ${p?.last ?? ''}`}
                              onChange={e => saveHeat(s, r.id, { status: (e.target as HTMLSelectElement).value })}>{ST.map(x => <option value={x}>{x || '—'}</option>)}</select></td>
                            <td class="num"><b>{r.place ?? ''}</b></td>
                          </tr>);
                      })}</tbody></table></div>
                  </div>);
              })}
            </section>);
        })}
      </div>
      <aside class="stack">
        {gs.map(gx => <section class="card stack pa-stand" id={'pa-stand-' + gx.key}><h3 style={{ margin: 0 }}>{t('pa.stand')}{legacy ? ' · ' + gx.name : ''} <ResFlag complete={gx.standings.complete} /></h3>
          <table class="table small"><tbody>{gx.standings.rows.map(x => { const p = E[x.entry_id], pp = people[x.entry_id] ?? { gender: '', pd: '' }; return (
            <tr><td class="num"><b>{x.rank !== null ? x.rank + '.' : ''}</b></td>
              <td><Racer id={x.entry_id} bib={p?.bib ?? null} color={p?.color} first={p?.first} last={p?.last} extra={<><GIcon g={pp.gender} /> {pp.pd}</>} />
                <div class="mono small muted pa-det"><ResStatus s={x.status} /> {x.detail}</div></td></tr>); })}</tbody></table>
          <p class="small muted" style={{ margin: 0 }}>{t('pa.stand_hint')}</p></section>)}
      </aside>
    </div>
  );
}

/** Pole času: uloží se po Enter nebo opuštění pole, jen když se změnil. */
function TimeIn({ value, disabled, label, onSave }: { value: string; disabled: boolean; label: string; onSave: (v: string) => void }) {
  const [v, setV] = useState(value);
  const commit = () => { if (v.trim() !== value) onSave(v.trim()); };
  return <input class="hz-in w pa-time mono" value={v} disabled={disabled} placeholder="m:ss.d" inputMode="decimal" aria-label={label}
    onInput={e => setV((e.target as HTMLInputElement).value)} onBlur={commit} onKeyDown={e => { if (e.key === 'Enter') (e.target as HTMLInputElement).blur(); }} />;
}

/** Long distance para (2.8.21): v para závodě samostatná část – vlastní start, cíl, časy bez čísla a ukončení přímo tady (LdControl part 'para'). */
type TEv = Ret<'timingState'>['events'][number];

function ParaLd({ race, res, paraIds }: { race: Race; res: View | null; paraIds: Set<string> }) {
  const [tev, setTev] = useState<TEv | null | undefined>(undefined);
  const loadT = () => call('timingState', { race_id: race.id }).then(s => setTev(s.events.find(e => e.code === 'L' && e.kind === 'wave' && hasParts(e)) ?? null)).catch(() => setTev(null));
  useEffect(() => {
    loadT();
    const iv = window.setInterval(() => { if (document.visibilityState === 'visible') loadT(); }, 5000);
    return () => window.clearInterval(iv);
  }, [race.id]);
  const ev = res?.events.find(e => e.code === 'L');
  const groups = (ev?.groups ?? []).filter(g => paraIds.has(g.key));
  if (tev === undefined) return null;
  if (tev) return (
    <div class="stack" id="pa-ld">
      <div class="card stack" data-ld="para"><h2 class="display-s" style={{ margin: 0 }}>{t('pa.ld_title')}</h2>
        <p class="small muted" style={{ margin: 0 }}>{t('pa.ld_apart')}</p>
        <LdControl race={race} ev={tev} part="para" onChanged={loadT} /></div>
    </div>
  );
  return (
    <div class="stack" id="pa-ld">
      <div class="card row"><span class="grow small">{t('pa.ld_hint')}</span><Button onClick={() => { location.hash = `#race/${race.id}/ld`; }}>{t('pa.ld_open')}</Button></div>
      <div class="card stack">{groups.length && res ? groups.map(g => <ResGroup g={g} P={res.people} hit={() => true} />) : <p class="muted">{t('pa.no_res')}</p>}</div>
    </div>
  );
}

function ParaResults({ res, discs, paraIds }: { res: View | null; discs: string[]; paraIds: Set<string> }) {
  if (!res) return null;
  const isPara = (code: string, key: string) => code === 'L' ? paraIds.has(key) : key.startsWith('para:') || paraIds.has(key.split(':')[0]);
  return (
    <div class="stack" id="pa-res">
      {discs.map(d => {
        const ev = res.events.find(e => e.code === d);
        const gs = (ev?.groups ?? []).filter(g => isPara(d, g.key));
        return <section class="card stack"><h2 class="display-s" style={{ margin: 0 }}>{DNAME[d]}</h2>
          {gs.length ? gs.map(g => <ResGroup g={g} P={res.people} hit={() => true} />) : <p class="muted">{t('pa.no_res')}</p>}</section>;
      })}
      <section class="card stack" id="pa-overall"><h2 class="display-s" style={{ margin: 0 }}>{t('pa.overall')}</h2>
        {res.para?.groups.length ? res.para.groups.map(g => <ResGroup g={g as Parameters<typeof ResGroup>[0]['g']} P={res.people} hit={() => true} />)
          : <p class="muted">{discs.length > 1 ? t('pa.no_res') : t('pa.overall_none')}</p>}</section>
    </div>
  );
}

function ParaWho({ race, list }: { race: Race; list: Entry[] }) {
  const groups = race.groups.reduce<Record<string, string>>((a, g) => { a[g.id] = g.color; return a; }, {});
  const sorted = [...list].sort((a, b) => (a.bib ?? 1e9) - (b.bib ?? 1e9));
  return (
    <div class="card tablewrap" id="pa-who">
      <h2 class="display-s pad">{t('pa.who')} <small class="muted">{list.length}</small></h2>
      {!list.length ? <p class="muted pad">{t('pa.none')}</p> : <table class="table">
        <thead><tr><th colSpan={2}>{t('en.name')}</th><th>{t('pa.class')}</th><th>{t('en.cat')}</th><th>{t('en.events')}</th></tr></thead>
        <tbody>{sorted.map(e => { const c = race.categories.find(x => x.id === e.category_id); return (
          <tr><td colSpan={2}><Racer id={e.id} bib={e.bib} color={e.group_id ? groups[e.group_id] : null} first={e.person.first_name} last={e.person.last_name} club={e.person.club} /></td>
            <td><PdBadge pd={e.person.para_class ?? ''} /></td>
            <td class="small">{c ? (lang.value === 'en' && c.name_en) || c.name : ''}</td>
            <td><DiscChips codes={e.events} /></td></tr>); })}</tbody>
      </table>}
    </div>
  );
}

/* ---------------- ParaSup v běžných jízdách ---------------- */

function ParaCat({ race, rows }: { race: Race; rows: Entry[] | null }) {
  const [res, setRes] = useState<View | null>(null);
  useEffect(() => { call('resultsView', { race_id: race.id }).then(setRes).catch(() => {}); }, [race.id]);
  const paraCats = race.categories.filter(c => c.para);
  const ids = new Set(paraCats.map(c => c.id));
  const list = (rows ?? []).filter(e => e.status !== 'cancelled' && e.category_id && ids.has(e.category_id));
  const missing = list.filter(e => !e.person.para_class).length;
  const catNames = new Set(paraCats.flatMap(c => [c.name, c.name_en ?? '']));
  const P = res?.people ?? {};
  const pg = (res?.events ?? []).map(ev => ({ ev, groups: ev.groups.filter(g => g.key === 'para' || catNames.has(g.name) || g.rows.some(r => list.some(e => e.id === r.id))) })).filter(x => x.groups.length);
  return (
    <div class="stack" id="para">
      <PageHead title={t('rt.para')} sub={t('pa.mode_cat')} />
      <p class="note small">{t('pa.hint')} <a href={`#race/${race.id}/settings/para`}>{t('pa.settings')}</a></p>
      {missing > 0 && <div class="banner warn">{t('pa.missing', { n: missing })}</div>}
      <ParaWho race={race} list={list} />
      <div class="card stack">
        <h2 class="display-s">{t('pa.results')}</h2>
        {!pg.length && <p class="muted">{t('pa.no_res')}</p>}
        {pg.map(x => x.groups.map(g => <div class="resgrp"><h3 class="grphead">{x.ev.name} · {g.name} <ResFlag complete={g.complete} /></h3>
          <table class="table restable"><tbody>{g.rows.map(r => <tr><td class="num mono"><b>{r.rank !== null ? r.rank + '.' : ''}</b></td><td><Racer id={r.id} bib={P[r.id]?.bib ?? null} color={P[r.id]?.color} first={P[r.id]?.first} last={P[r.id]?.last} club={P[r.id]?.club} /></td><td class="mono small"><ResStatus s={r.status} /> {r.res}</td></tr>)}</tbody></table></div>))}
      </div>
    </div>
  );
}

/* ---------------- Nastavení → Para ---------------- */

export function ParaSettings({ race, onSaved }: { race: Race; onSaved: () => void }) {
  const [c, setC] = useState<Cfg | null>(null);
  const [f, setF] = useState<{ mode: 'race' | 'cat'; discs: string[]; S: string; T: string; factors: Record<string, string> } | null>(null);
  const [busy, setBusy] = useState(false);
  const [errs, setErrs] = useState<Record<string, string>>({});
  const init = (x: Cfg) => {
    setC(x);
    setF({ mode: x.mode, discs: x.discs ?? ['S', 'T', 'L'].filter(d => x.codes.includes(d)), S: String(x.runs.S), T: String(x.runs.T),
      factors: Object.fromEntries(Object.entries(x.factors).map(([k, v]) => [k, dec(v)])) });
  };
  useEffect(() => { call('paraCfg', { race_id: race.id }).then(init).catch(toastErr); }, [race.id]);
  if (!c || !f) return null;
  const race_ = f.mode === 'race';
  const codes = ['S', 'T', 'L'].filter(d => c.codes.includes(d));
  const save = async () => {
    setBusy(true); setErrs({});
    try {
      const r = await call('paraCfgSave', { race_id: race.id, mode: f.mode, discs: race_ ? f.discs.filter(d => codes.includes(d)) as ('S' | 'T' | 'L')[] : null,
        runs: { S: Math.max(1, Math.min(6, parseInt(f.S) || 3)), T: Math.max(1, Math.min(6, parseInt(f.T) || 3)) }, factors: f.factors as { PD1: string; PD2: string; PD3: string; PD4: string } });
      init(r); toast(t('ps.saved')); onSaved();
    } catch (e) { if (e instanceof ApiError && e.fields) setErrs(e.fields); toastErr(e); } finally { setBusy(false); }
  };
  return (
    <section class="card stack" id="para-settings">
      <h2 style={{ margin: 0 }}>♿ {t('ps.title')}</h2>
      <Select label={t('ps.mode')} name="para_mode" value={f.mode} onInput={v => setF({ ...f, mode: v as 'race' })} options={[['cat', t('ps.mode_cat')], ['race', t('ps.mode_race')]]} />
      <fieldset class={'field' + (race_ ? '' : ' na')} disabled={!race_}><span>{t('ps.discs')}</span>
        <div class="row">{codes.map(d => <Check label={DNAME[d]} checked={f.discs.includes(d)} onChange={v => setF({ ...f, discs: v ? [...f.discs, d] : f.discs.filter(x => x !== d) })} />)}</div></fieldset>
      <div class="grid2">
        {(['S', 'T'] as const).filter(d => codes.includes(d)).map(d => <Field label={t('ps.runs_' + d)} name={'runs_' + d} type="number" value={f[d]} hint={t('ps.runs_hint')} disabled={!race_}
          onInput={v => setF({ ...f, [d]: v })} />)}
      </div>
      <div class="grid2 pa-fgrid">{Object.keys(f.factors).map(k => <Field label={t('ps.factor', { k })} name={'f_' + k} value={f.factors[k]} error={errs['f_' + k]} inputMode="decimal" disabled={!race_}
        hint={t('ps.default', { v: dec(c.defaults[k] ?? 1) })} onInput={v => setF({ ...f, factors: { ...f.factors, [k]: v } })} />)}</div>
      <p class="small muted" style={{ margin: 0 }}>{t('ps.hint')}</p>
      <div class="actions"><Button variant="primary" busy={busy} onClick={save} id="para-save">{t('save')}</Button></div>
    </section>
  );
}

