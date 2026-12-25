import { hasParts, ldPart, partData } from '../shared/ldpart';
import '../shared/tokens.css';
import './timing.css';
import './texts';
import { render } from 'preact';
import { useEffect, useMemo, useRef, useState } from 'preact/hooks';
import { matches } from '../shared/search';
import { signal } from '@preact/signals';
import { ApiError, call, setCsrf, type Ret } from '../shared/api';
import { inkOn } from '../shared/color';
import { lang, setLang, t, type Lang } from '../shared/i18n';
import { Button, Sheet, ThemeSwitch, Toaster, toast, toastErr, ask } from '../shared/ui';
import { authLost, lockedRace, clock, emit, flush, fmt, init, maint, now, online, pendingCount, queue, raceId, refresh, serverNow, state, type Ev, type HEv, type Row } from './sync';
import { Countdown, report, SOUND } from './common';
import { canConfirm, HeatsTiming, isWaiting, openStart, WaitBar, type WaitItem } from './heats';
import { camInit, camPending, CamView } from './camera';

type Me = Ret<'status'>['me'];
const me = signal<Me | null>(null);
const tab = signal<'start' | 'fin' | 'res' | ''>((localStorage.getItem('sup2-tm-tab') as 'fin') || '');
const setTab = (k: 'start' | 'fin' | 'res') => { tab.value = k; try { localStorage.setItem('sup2-tm-tab', k); } catch { /* bez úložiště */ } };

/* ---------------- přihlášení a výběr závodu ---------------- */

function Login() {
  const [races, setRaces] = useState<Ret<'pinRaces'>>([]);
  // 2.9.69: přihlášení PINem nebo účtem pořadatele / rozhodčího (dřív jen odkaz do administrace)
  const [mode, setMode] = useState<'pin' | 'acct'>(() => { try { return localStorage.getItem('sup2-tm-login') === 'acct' ? 'acct' : 'pin'; } catch { return 'pin'; } });
  const [slug, setSlug] = useState('');
  const [pin, setPin] = useState('');
  const [email, setEmail] = useState('');
  const [pass, setPass] = useState('');
  const [err, setErr] = useState('');
  useEffect(() => { call('pinRaces', {}).then(r => { setRaces(r); if (r.length === 1) setSlug(r[0].slug); }).catch(e => setErr(e.message)); }, []);
  const setM = (m: 'pin' | 'acct') => { setMode(m); setErr(''); try { localStorage.setItem('sup2-tm-login', m); } catch { /* */ } };
  const go = async (e: Event) => {
    e.preventDefault(); setErr('');
    try {
      const m = mode === 'pin' ? await call('loginPin', { slug, pin }) : await call('login', { email, password: pass });
      setCsrf(m.csrf); me.value = m;
    } catch (er) { setErr(er instanceof Error ? er.message : String(er)); }
  };
  return (
    <main class="tm-center">
      <form class="card stack" onSubmit={go} id="tm-login">
        <div class="row"><h1 class="grow">{t('tm.title')}</h1><LangSw /></div>
        <div class="seg" role="tablist" id="tm-login-mode">{(['pin', 'acct'] as const).map(k => <button type="button" role="tab" aria-selected={mode === k} class={mode === k ? 'on' : ''} data-lm={k} onClick={() => setM(k)}>{t('tm.lm_' + k)}</button>)}</div>
        {mode === 'pin' ? <>
          <label class="field" key="race"><span>{t('tm.race')}</span>
            <select name="race" value={slug} onInput={e => setSlug((e.target as HTMLSelectElement).value)}>
              <option value="">{t('tm.pick')}</option>{races.map(r => <option value={r.slug}>{r.name}</option>)}</select></label>
          <label class="field" key="pin"><span>{t('tm.pin')}</span><input name="pin" inputMode="numeric" autoComplete="one-time-code" maxLength={12} value={pin} onInput={e => setPin((e.target as HTMLInputElement).value)} /></label>
        </> : <>
          <label class="field" key="email"><span>{t('tm.email')}</span><input name="email" type="email" autoComplete="username" value={email} onInput={e => setEmail((e.target as HTMLInputElement).value)} /></label>
          <label class="field" key="pass"><span>{t('tm.password')}</span><input name="password" type="password" autoComplete="current-password" value={pass} onInput={e => setPass((e.target as HTMLInputElement).value)} /></label>
        </>}
        {err && <div class="banner bad" role="alert">{err}</div>}
        <Button type="submit" variant="primary" size="big" disabled={mode === 'pin' ? !slug || pin.length < 4 : !email || !pass}>{t('tm.login')}</Button>
      </form>
    </main>
  );
}

/** 2.9.69: odhlášení z časomíry (neodeslané zápisy zůstanou v telefonu a odešlou se po dalším přihlášení k závodu). */
async function logout() {
  const q = pendingCount.value;
  if (q && !await ask(t('tm.logout_q', { n: q }))) return;
  try { await call('logout', {}); } catch { /* bez spojení – relace vyprší sama */ }
  try { localStorage.removeItem('sup2-tm-race'); } catch { /* */ }
  location.href = 'casomira.php';
}
function whoAmI(m: Me | null) {
  if (!m) return '';
  if (m.user) return t('tm.as_user', { n: m.user.name });
  if (m.pin) return t(m.pin.kind === 'manage' ? 'tm.as_manage' : 'tm.as_pin', { n: m.pin.label });
  return t('tm.as_pin', { n: '' });
}

function RacePick() {
  const [races, setRaces] = useState<Ret<'racesList'>>([]);
  useEffect(() => { call('racesList', { external: false }).then(r => setRaces(r.filter(x => x.events.some(c => ['L', 'PL', 'S', 'T', 'PS', 'PT', 'R'].includes(c)) && x.status !== 'archive'))).catch(toastErr); }, []);
  return (
    <main class="tm-center"><div class="card stack" id="tm-races">
      <h1>{t('tm.pick_race')}</h1>
      {races.map(r => <Button size="big" onClick={() => { localStorage.setItem('sup2-tm-race', r.id); start(r.id); }}>{r.name} <span class="small muted">{r.date_from}</span></Button>)}
      {!races.length && <p class="muted">{t('tm.no_races')}</p>}
    </div></main>
  );
}

function LangSw() {
  return <select class="langsw" aria-label="Language" value={lang.value} onInput={e => setLang((e.target as HTMLSelectElement).value as Lang)}><option value="cs">CZ</option><option value="en">EN</option></select>;
}

const started = signal(false);
function start(rid: string) { started.value = true; localStorage.setItem('sup2-tm-race', rid); void init(rid); camInit(); }

/* ---------------- časomíra ---------------- */

const label = (r: Row) => `${r.bib ?? '–'} ${r.last} ${r.first}`;
// 2.9.89: nepřipravený ke startu (bez čísla, nezaplaceno, neprezentován) – jen značka ⚠
function Bib({ r }: { r: Row }) { return <><span class="tm-bib" style={{ background: r.color, color: inkOn(r.color) }}>{r.bib ?? '–'}</span>{r.miss?.length ? <span class="tm-nr" title={r.miss.map(m => t('tm.m_' + m)).join(', ')} aria-label={r.miss.map(m => t('tm.m_' + m)).join(', ')} data-nr>⚠</span> : null}</>; }

type View = 'ld' | 'relay' | 'heats' | 'para' | 'cam';
const viewSel = signal<View | ''>((localStorage.getItem('sup2-tm-view') as View) || '');
const discSel = signal<Record<string, string>>({});
const menuOpen = signal(false);
const VIEW_ICON: Record<View, string> = { ld: '⏱', relay: '🔁', heats: '🏁', para: '♿', cam: '📹' };

/**
 * Časomíra (2.8.0 – rozvržení jako 0.21): v titulku ikona a název pohledu (Long, Štafeta, Rozjížďky, Para) – klepnutím nabídka pohledů,
 * jazyka, obnovení a změny závodu. Long a štafeta: Start – Cíl – Výsledky. Rozjížďky a para jízdy: jedna obrazovka bez záložek.
 */
function Timing() {
  const s = state.value;
  if (!s) return <main class="tm-center"><p class="muted">{t('tm.loading')}</p></main>;
  const paraOn = !!s.para?.on;
  const paraCats = new Set(s.para?.cats ?? []);
  const paraKeys = (h: HEv) => new Set(h.groups.filter(g => g.para_run).map(g => g.key));
  // 2.8.21: v para závodě (para_wave 'own') je para long samostatná část – ldPart; jinak jako dosud podle para kategorií
  const withoutPara = (e: Ev): Ev => hasParts(e) ? ldPart(e, 'main') : paraOn ? { ...e, rows: e.rows.filter(r => !paraCats.has(r.cat)), waves: e.waves.filter(w => e.rows.some(r => r.wave === w.wave && !paraCats.has(r.cat))) } : e;
  const onlyPara = (e: Ev): Ev => hasParts(e) ? ldPart(e, 'para') : ({ ...e, rows: e.rows.filter(r => paraCats.has(r.cat)), waves: e.waves.filter(w => e.rows.some(r => r.wave === w.wave && paraCats.has(r.cat))) });
  const ld = s.events.filter(e => e.kind === 'wave').map(withoutPara).filter(e => e.rows.length);
  const relay = s.events.filter(e => e.kind === 'relay');
  const heats = (s.heats ?? []).map(h => paraOn ? { ...h, starts: h.starts.filter(x => !paraKeys(h).has(x.grp)) } : h).filter(h => h.starts.length || !paraOn);
  const paraH = paraOn ? (s.heats ?? []).map(h => ({ ...h, starts: h.starts.filter(x => paraKeys(h).has(x.grp)) })).filter(h => h.starts.length) : [];
  const paraL = paraOn ? s.events.filter(e => e.kind === 'wave').map(onlyPara).filter(e => e.rows.length) : [];
  const lists: Record<View, (Ev | HEv)[]> = { ld, relay, heats, para: [...paraH, ...paraL], cam: [] };
  // 2.9.16: 📹 Kamera v cíli – samostatný telefon u cílové čáry (jako 0.21.30)
  const views = [...(['ld', 'relay', 'heats', 'para'] as View[]).filter(v => lists[v].length), 'cam' as View];
  const view: View | undefined = views.includes(viewSel.value as View) ? viewSel.value as View : views[0];
  const q = pendingCount.value;
  const badge = maint.value ? '🛠' : q ? `⏳ ${q}` : online.value ? '●' : t('tm.offline');
  const list = view && view !== 'cam' ? lists[view] : [];
  const camQ = camPending();
  const sel = list.find(e => e.id === discSel.value[view ?? '']) ?? list[0];
  const ev = sel && 'waves' in sel ? sel as Ev : undefined;
  const hev = sel && 'starts' in sel ? sel as HEv : undefined;
  // 2.9.69: rozjížďky čekající na potvrzení – upozornění na všech telefonech (mimo kameru), skok na rozjížďku
  const waiting: (WaitItem & { view: View })[] = (['heats', 'para'] as View[]).flatMap(v => (lists[v] as (Ev | HEv)[]).filter((e): e is HEv => 'starts' in e)
    .flatMap(h => h.starts.filter(x => x.done && isWaiting(x)).map(x => ({ key: v + x.id, ev: h, s: x, view: v }))));
  const goWait = (x: WaitItem) => { const w = waiting.find(y => y.key === x.key); if (!w) return; viewSel.value = w.view; discSel.value = { ...discSel.value, [w.view]: w.ev.id }; openStart(w.s.id); };
  const curTab = tab.value || (ev && !ev.closed && (s.can_write ?? true) && ev.waves.some(w => w.count && w.start === null) ? 'start' : 'fin');
  const discName = (e: Ev | HEv) => view === 'para' ? ({ S: 'Sprint', T: 'Technical', L: 'Long', PS: 'Prone Sprint', PT: 'Prone Technical', PL: 'Prone Long' }[e.code] ?? e.code) : (lang.value === 'en' && e.name_en) || e.name;
  return (
    <div class="tm">
      <header class="tm-top">
        <button class="tm-title grow" id="tm-title" aria-haspopup="dialog" onClick={() => { menuOpen.value = true; }}>
          {view && <span class="tm-tv" aria-hidden="true">{VIEW_ICON[view]}</span>}
          <span class="tm-tt"><b>{view ? t('tm.v_' + view) + ' · ' : ''}{s.race.name}</b></span><span class="tm-caret">▾</span></button>
        <button class={'tm-net ' + (q || maint.value ? 'wait' : online.value ? 'on' : 'off')} id="tm-net" onClick={() => { flush(); refresh(); }} title={t('tm.sync')}>{badge}</button>
      </header>
      {authLost.value && <div class="banner bad">{t('tm.auth_lost')} <a href="casomira.php">{t('tm.login')}</a></div>}
      {maint.value && <div class="banner warn small">{t('tm.maint')}</div>}
      {lockedRace.value && <div class="banner warn small" id="tm-locked">{t('tm.locked')}</div>}
      {view !== 'cam' && <WaitBar items={waiting} go={goWait} />}
      {view === 'cam' && <CamView />}
      {list.length > 1 && <div class="chips tm-evs">{list.map(e => <button class={'chip' + (e.id === sel?.id ? ' on' : '')} onClick={() => { discSel.value = { ...discSel.value, [view!]: e.id }; }} data-ev={e.code}>{discName(e)}</button>)}</div>}
      {hev && <HeatsTiming ev={hev} />}
      {ev && <><div class="tm-tabs" role="tablist">
        {(['start', 'fin', 'res'] as const).map(k => <button role="tab" aria-selected={curTab === k} class={curTab === k ? 'on' : ''} data-tab={k} onClick={() => setTab(k)}>
          {t('tm.tab_' + k)}{k === 'fin' ? <small> {ev.rows.filter(r => r.state === 'course').length}</small> : k === 'res' ? <small> {ev.rows.filter(r => r.state === 'done').length}</small> : ''}</button>)}
      </div>
      {ev.closed && <div class="banner good small">{t('tm.closed')}</div>}
      <main class="tm-main">
        {curTab === 'start' ? <StartTab ev={ev} /> : curTab === 'fin' ? <FinishTab ev={ev} /> : <ResultsTab ev={ev} />}
      </main></>}
      {menuOpen.value && (
        <Sheet title={s.race.name} onClose={() => { menuOpen.value = false; }}>
          <div class="tm-menu" id="tm-views" role="menu">{views.map(v => <button class={'tm-mi' + (v === view ? ' on' : '')} role="menuitem" data-view={v}
            onClick={() => { viewSel.value = v; try { localStorage.setItem('sup2-tm-view', v); } catch { /* */ } menuOpen.value = false; }}>
            <span class="tm-mic" aria-hidden="true">{VIEW_ICON[v]}</span><span class="grow">{t('tm.v_' + v)}</span>{v === 'cam' && camQ > 0 && <span class="badge warn small">⬆ {camQ}</span>}{v === view && <span class="muted small">✓</span>}</button>)}</div>
          <div class="tm-menu tm-menu2">
            <button class="tm-mi" onClick={() => { flush(); refresh(); menuOpen.value = false; }}><span class="tm-mic" aria-hidden="true">⟳</span><span class="grow">{t('tm.refresh')}</span><span class="small muted">{badge}</span></button>
            {me.value?.user && <button class="tm-mi" onClick={() => { localStorage.removeItem('sup2-tm-race'); location.href = 'casomira.php'; }}><span class="tm-mic" aria-hidden="true">⇄</span><span class="grow">{t('tm.change_race')}</span></button>}
            <div class="tm-mi"><span class="tm-mic" aria-hidden="true">🌐</span><span class="grow">{t('tm.language')}</span><LangSw /></div>
            <div class="tm-mi"><span class="tm-mic" aria-hidden="true">◐</span><span class="grow">{t('tm.theme')}</span><ThemeSwitch lang={lang.value} /></div>
          </div>
          <div class="tm-menu tm-menu2">
            <div class="tm-mi tm-who" id="tm-who"><span class="tm-mic" aria-hidden="true">👤</span><span class="grow">{whoAmI(me.value)}</span></div>
            <button class="tm-mi" id="tm-logout" onClick={() => { menuOpen.value = false; void logout(); }}><span class="tm-mic" aria-hidden="true">⎋</span><span class="grow">{t('tm.logout')}</span></button>
          </div>
        </Sheet>
      )}
    </div>
  );
}

/* ---------- Start ---------- */

function StartTab({ ev }: { ev: Ev }) {
  const [cd, setCd] = useState<number | null>(null);
  const [edit, setEdit] = useState<number | null>(null);
  const [conf, setConf] = useState<'cancel' | 'close' | 'reopen' | null>(null);
  const [cw, setCw] = useState(0);
  const sn = now.value + (serverNow() - Date.now());
  const first = ev.waves.filter(w => w.start !== null).map(w => w.start!);
  // 2.9.53: po ukončení závodu (nebo když nikdo z vlny není na trati) čas stojí – ukazuje poslední dojezd
  const runs = (w: Ev['waves'][number]) => w.start !== null && !ev.closed && ev.rows.some(r => r.wave === w.wave && r.state === 'course');
  const lastFin = (w?: Ev['waves'][number]) => { const f = ev.rows.filter(r => r.fin !== null && (!w || r.wave === w.wave)).map(r => r.fin!); return f.length ? Math.max(...f) : null; };
  const anyRun = ev.waves.some(runs);
  const bigEnd = anyRun ? sn : lastFin();
  return (
    <div class="stack">
      <div class="tm-clock"><span class={'tm-big' + (first.length && !anyRun ? ' stopped' : '')} id="tm-big">{first.length && bigEnd !== null ? fmt(bigEnd - Math.min(...first)) : first.length ? '–' : '0:00'}</span>
        <small class="muted">{t('tm.tod')} {clock(sn)}</small></div>
      {ev.waves.map(w => (
        <div class={'card tm-wave' + (w.start !== null ? ' on' : '')} data-wave={w.wave}>
          <div class="row"><b class="grow">{t('tm.wave', { n: w.wave })}</b><span class="small muted">{w.count} · {t('tm.on_course')} {w.course}</span></div>
          <div class="small muted">{w.cats.join(', ')}</div>
          {w.start !== null ? (
            <div class="row">{runs(w) ? <span class="tm-run">{fmt(sn - w.start)}</span> : <span class="tm-run stopped">{lastFin(w) !== null ? fmt(lastFin(w)! - w.start) : '–'}</span>}<span class="small muted grow">{t('tm.started_at')} {clock(w.start)}</span>
              {!ev.closed && <><Button size="small" onClick={() => setEdit(w.wave)}>{t('tm.edit')}</Button><Button size="small" variant="danger" onClick={() => { setCw(w.wave); setConf('cancel'); }}>{t('tm.cancel_start')}</Button></>}</div>
          ) : !ev.closed && <Button class="th-big" onClick={() => { SOUND.load(); setCd(w.wave); }} data-start={w.wave}>▶ {t('tm.start_wave', { n: w.wave })}</Button>}
        </div>
      ))}
      <div class="row">{ev.closed
        ? <Button onClick={() => setConf('reopen')} id="tm-reopen">↺ {t('tm.reopen')}</Button>
        : first.length > 0 && <Button variant="danger" onClick={() => setConf('close')} id="tm-close">■ {t('tm.close')}</Button>}</div>
      {cd !== null && <Countdown title={t('tm.wave', { n: cd })} onCancel={() => { setCd(null); toast(t('tm.start_cancelled')); }}
        onFire={async () => { const w = cd; setCd(null); const p = await emit(ev.id, 'start', { wave: w }); report(p, ev); if (!ev.waves.some(x => x.count && x.start === null && x.wave !== w)) setTab('fin'); }} />}
      {edit !== null && <StartEdit ev={ev} wave={edit} onClose={() => setEdit(null)} />}
      {conf && (
        <Sheet title={t('tm.conf_' + conf, { n: cw })} onClose={() => setConf(null)}
          actions={<><Button onClick={() => setConf(null)}>{t('cancel')}</Button><Button variant={conf === 'reopen' ? 'primary' : 'danger'} id="tm-conf-go" onClick={async () => {
            const c = conf; setConf(null);
            const p = await emit(ev.id, c === 'cancel' ? 'start_cancel' : c, c === 'cancel' ? { wave: cw } : partData(ev));
            report(p, ev);
          }}>{t('tm.confirm')}</Button></>}>
          <p>{t('tm.conf_' + conf + '_text', { c: ev.rows.filter(r => r.state === 'course').length, w: ev.rows.filter(r => r.state === 'wait').length })}</p>
        </Sheet>
      )}
    </div>
  );
}

function StartEdit({ ev, wave, onClose }: { ev: Ev; wave: number; onClose: () => void }) {
  const w = ev.waves.find(x => x.wave === wave)!;
  const d = new Date(w.start!);
  const [v, setV] = useState(`${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}:${String(d.getSeconds()).padStart(2, '0')}.${Math.floor(d.getMilliseconds() / 100)}`);
  const save = async () => {
    const m = /^(\d{1,2}):(\d{2}):(\d{2})(?:[.,](\d))?$/.exec(v.trim());
    if (!m) { toast(t('tm.bad_time'), { err: true }); return; }
    const nd = new Date(w.start!); nd.setHours(+m[1], +m[2], +m[3], (+(m[4] ?? 0)) * 100);
    onClose(); const p = await emit(ev.id, 'start_edit', { wave, at: nd.getTime() }); report(p, ev);
  };
  return (
    <Sheet title={t('tm.edit_start', { n: wave })} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" onClick={save}>{t('save')}</Button></>}>
      <label class="field"><span>hh:mm:ss.d</span><input value={v} onInput={e => setV((e.target as HTMLInputElement).value)} inputMode="decimal" /></label>
    </Sheet>
  );
}

/* ---------- Cíl ---------- */

type Mode = 'fin' | 'DNF' | 'DNS' | 'DSQ' | 'pen';

function FinishTab({ ev }: { ev: Ev }) {
  const s = state.value!;
  const [no, setNo] = useState('');
  const [set, setSet] = useState<string>(() => localStorage.getItem('sup2-tm-set') || '');
  const [free, setFree] = useState<string | null>(null);
  const [mode, setMode] = useState<Mode>('fin');
  const [pen, setPen] = useState(10);
  const [why, setWhy] = useState('');
  const [inp, setInp] = useState<'num' | 'txt'>(() => (localStorage.getItem('sup2-tm-inp') as 'txt') || 'num');
  const [sq, setSq] = useState('');
  const [act, setAct] = useState<Row | null>(null);
  const idle = useRef(0);
  // režim DNF / DNS / DSQ / penalizace se po 20 s nečinnosti vrátí na Cíl (0.21)
  useEffect(() => { if (mode === 'fin') return; window.clearTimeout(idle.current); idle.current = window.setTimeout(() => setMode('fin'), 20000); return () => window.clearTimeout(idle.current); }, [mode, pen, why]);
  const [choose, setChoose] = useState<{ free: string; ids: string[] } | null>(null);
  const pendingFin = new Set(queue.value.filter(x => x.event_id === ev.id && x.type === 'finish' && x.entrant_id).map(x => x.entrant_id!));
  const sets = useMemo(() => s.sets.filter(g => ev.rows.some(r => r.set === g.id)), [s, ev]);
  const course = ev.rows.filter(r => r.state === 'course' && !pendingFin.has(r.id) && (!set || r.set === set)).sort((a, b) => (a.bib ?? 9999) - (b.bib ?? 9999));
  const cand = no ? course.filter(r => r.bib !== null && String(r.bib).startsWith(no)).slice(0, 6) : [];
  const exact = cand.filter(r => String(r.bib) === no);
  const last = useMemo(() => ev.rows.filter(r => r.fin !== null).sort((a, b) => b.fin! - a.fin!)[0], [ev]);
  const onChoose = (f: string, ids: string[]) => setChoose({ free: f, ids });
  const finish = async (r: Row | null) => {
    if (free) {
      const target = r ?? (exact.length === 1 ? exact[0] : null);
      if (!target) { toast(t('tm.pick_who'), { err: true }); return; }
      const f = free; setFree(null); setNo('');
      const p = await emit(ev.id, 'assign', { free: f }, target.id); report(p, ev); return;
    }
    if (mode !== 'fin' && r) {
      const p = mode === 'pen' ? await emit(ev.id, 'penalty', pen > 0 ? { sec: pen, add: true, reason: why } : { sec: 0, add: false, reason: '' }, r.id) : await emit(ev.id, 'status', { status: mode }, r.id);
      setMode('fin');
      report(p, ev); return;
    }
    const data: Record<string, unknown> = { ...partData(ev) };
    let ent: string | null = null;
    if (r) ent = r.id;
    else if (exact.length === 1) ent = exact[0].id;
    else { data.no = no; if (set) data.sets = [set]; }
    setNo(''); setSq('');
    const p = await emit(ev.id, 'finish', data, ent);
    report(p, ev, onChoose);
  };
  const key = (k: string) => { if (k === '⌫') setNo(no.slice(0, -1)); else if (no.length < 4) setNo(no + k); };
  const disabled = ev.closed || !s.can_write;
  return (
    <div class="stack tm-fin">
      {ev.waves.some(w => w.start !== null) && <div class="tm-wavestrip" id="tm-wavestrip">{ev.waves.map(w => <span>{ev.waves.length > 1 && <b>{w.wave}</b>} {w.start !== null ? clock(w.start) : '–'}</span>)}</div>}
      {sets.length > 1 && <div class="chips" id="tm-sets"><button class={'chip' + (!set ? ' on' : '')} onClick={() => { setSet(''); localStorage.removeItem('sup2-tm-set'); }}>{t('tm.all')}</button>
        {sets.map(g => <button class={'chip' + (set === g.id ? ' on' : '')} style={{ borderLeft: `6px solid ${g.color}` }} data-set={g.name}
          onClick={() => { setSet(g.id); localStorage.setItem('sup2-tm-set', g.id); }}>{(lang.value === 'en' && g.name_en) || g.name}</button>)}</div>}
      {!disabled && <div class="tm-inp" role="group">{(['num', 'txt'] as const).map(k => <button class={inp === k ? 'on' : ''} data-inp={k}
        onClick={() => { setInp(k); try { localStorage.setItem('sup2-tm-inp', k); } catch { /* */ } }}>{k === 'num' ? '123' : 'Abc'}</button>)}</div>}
      {!disabled && inp === 'txt' && <div class="stack">
        <input type="search" id="tm-sq" placeholder={t('tm.sq')} value={sq} autoComplete="off" enterKeyHint="search" onInput={e => setSq((e.target as HTMLInputElement).value)} />
        {free && <div class="small">{t('tm.assign_free', { t: clock(ev.free.find(f => f.id === free)?.at ?? null) })}</div>}
        {!sq.trim() ? <div class="small muted">{t('tm.sq_hint')}</div> : (() => {
          const hits = ev.rows.filter(r => r.state === 'course' && !pendingFin.has(r.id) && matches(sq, { text: [r.last, r.first, r.club] })).sort((a, b) => a.last.localeCompare(b.last, 'cs'));
          return hits.length ? <div class="tm-cands" id="tm-sres">{hits.slice(0, 12).map(r => <button onClick={() => finish(r)} data-cand={r.bib}><Bib r={r} /> <b>{r.last}</b> {r.first} <small class="muted">{r.club ? r.club + ' · ' : ''}{r.cat_name}</small></button>)}</div>
            : <div class="small muted">{t('tm.sq_none')}</div>; })()}
      </div>}
      {!disabled && inp === 'num' && <>
        <div class="tm-disp" id="tm-disp"><b>{no || <span class="muted">{t('tm.number')}</span>}</b>
          <span class="small">{free ? t('tm.assign_free', { t: clock(ev.free.find(f => f.id === free)?.at ?? null) }) : exact.length === 1 ? label(exact[0]) : no && !cand.length ? t('tm.nobody') : ''}</span></div>
        <div class="tm-keys">{['1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '⌫'].map(k => <button onClick={() => key(k)} data-k={k}>{k}</button>)}
          <button class="tm-go" data-k="fin" disabled={!no && !free} onClick={() => finish(null)}>{free ? t('tm.assign') : t('tm.finish')}</button></div>
        <Button onClick={() => { setNo(''); emit(ev.id, 'finish', partData(ev)).then(p => report(p, ev)); }} id="tm-blank">{t('tm.blank')}</Button>
        {cand.length > 0 && <div class="tm-cands">{cand.map(r => <button class={String(r.bib) === no ? 'ex' : ''} onClick={() => finish(r)} data-cand={r.bib}><Bib r={r} /> <b>{r.last}</b> {r.first} <small class="muted">{r.cat_name}</small></button>)}</div>}
      </>}
      {(ev.free.length > 0 || queue.value.some(x => x.event_id === ev.id && x.type === 'finish')) && (
        <div class="tm-free" id="tm-free"><b class="small">{t('tm.free')}:</b>
          {ev.free.map(f => <span class={'freechip' + (free === f.id ? ' sel' : '')} onClick={() => setFree(free === f.id ? null : f.id)} data-free={f.id}>
            {clock(f.at)}{f.hint !== null && <small class="muted"> č.{f.hint}?</small>}
            <button aria-label={t('tm.delete')} onClick={async e => { e.stopPropagation(); if (await ask(t('tm.del_free'), { danger: true })) emit(ev.id, 'free_delete', { free: f.id }).then(p => report(p, ev)); }}>✕</button></span>)}
          {queue.value.filter(x => x.event_id === ev.id && x.type === 'finish').map(x => <span class="freechip pend">⏳ {String(x.data.no ?? '')} {clock(x.at_raw + x.offset)}</span>)}
        </div>
      )}
      {last && <div class="card tm-last" id="tm-last"><div class="row"><Bib r={last} /><b class="grow">{last.last} {last.first}</b>{last.pen > 0 && <small class="tm-pen">⚠ +{last.pen} s</small>}<b>{last.status || fmt(last.net)}</b></div>
        <div class="row small muted"><span class="grow">{last.cat_name} · {t('tm.fin_at')} {clock(last.fin)}</span>
          {!disabled && <><button class="btn small" onClick={() => setAct(last)} title={t('tm.swap')}>⇄</button><button class="btn small" onClick={() => setAct(last)} title={t('tm.pen_s')}>⚠</button>
            <button class="btn small" id="tm-last-undo" title={t('tm.unfinish')} onClick={() => emit(ev.id, 'time', { ms: null }, last.id).then(p => report(p, ev))}>↶</button></>}</div></div>}
      {!disabled && <div class="tm-modes">{(['fin', 'DNF', 'DNS', 'DSQ', 'pen'] as Mode[]).map(m => <button class={mode === m ? 'on' : ''} data-mode={m} onClick={() => setMode(m)}>{m === 'fin' ? '🏁 ' + t('tm.finish') : m === 'pen' ? '⚠ ' + t('tm.pen') : m}</button>)}</div>}
      {mode === 'pen' && <div class="row tm-penrow">{[10, 30, 60, 120].map(v => <button class={'chip' + (pen === v ? ' on' : '')} onClick={() => setPen(v)}>+{v} s</button>)}
        <button class={'chip danger' + (pen === 0 ? ' on' : '')} onClick={() => setPen(0)} title={t('tm.pen_clear_hint')}>✕ {t('tm.pen_clear')}</button>
        <input type="text" id="tm-why" placeholder={t('tm.why')} value={why} onInput={e => setWhy((e.target as HTMLInputElement).value)} /></div>}
      {mode !== 'fin' && <div class="banner warn small">{t('tm.mode_hint', { m: mode === 'pen' ? (pen ? '+' + pen + ' s' : t('tm.pen_clear')) : mode })} {t('tm.mode_back')}</div>}
      <div class="tm-tiles" id="tm-tiles">{(mode === 'fin' ? course : ev.rows.filter(r => r.state !== 'done' && (!set || r.set === set))).map(r => (
        <button class={'tm-tile' + (r.state === 'wait' ? ' wait' : '')} style={{ borderColor: r.color }} disabled={disabled} onClick={() => finish(r)} data-tile={r.bib ?? ''}>
          <Bib r={r} /><b>{r.last}</b><small>{r.first}</small>{r.pen > 0 && <small class="tm-pen">⚠ +{r.pen} s</small>}</button>))}
        {!course.length && mode === 'fin' && <p class="muted">{ev.waves.some(w => w.start === null) ? t('tm.none_started') : t('tm.none_course')}</p>}
      </div>
      {act && <ActionSheet ev={ev} r={act} onClose={() => setAct(null)} />}
      {choose && (
        <Sheet title={t('tm.who')} onClose={() => setChoose(null)}>
          <div class="stack">{choose.ids.map(id => { const r = ev.rows.find(x => x.id === id); return r && (
            <Button size="big" onClick={async () => { const c = choose; setChoose(null); const p = await emit(ev.id, 'assign', { free: c.free }, id); report(p, ev); }}><Bib r={r} /> {r.last} {r.first} <small>{r.cat_name}</small></Button>); })}</div>
        </Sheet>
      )}
    </div>
  );
}

/* ---------- Výsledky ---------- */

function ResultsTab({ ev }: { ev: Ev }) {
  const cats = [...new Map(ev.rows.map(r => [r.cat, r.cat_name])).entries()];
  const [cat, setCat] = useState('');
  const [act, setAct] = useState<Row | null>(null);
  const [q, setQ] = useState('');
  const list = ev.rows.filter(r => r.state === 'done' && (!cat || r.cat === cat) && matches(q, { bib: r.bib, text: [r.last, r.first, r.club] }))
    .sort((a, b) => (a.status ? 1 : 0) - (b.status ? 1 : 0) || (cat ? (a.rank ?? 1e9) - (b.rank ?? 1e9) : (a.result ?? 1e15) - (b.result ?? 1e15)));
  return (
    <div class="stack">
      <div class="chips"><button class={'chip' + (!cat ? ' on' : '')} onClick={() => setCat('')}>{t('tm.all')}</button>{cats.map(([id, n]) => <button class={'chip' + (cat === id ? ' on' : '')} onClick={() => setCat(id)}>{n}</button>)}</div>
      <input type="search" id="tm-q" placeholder={t('tm.q')} value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} />
      <div class="tm-res" id="tm-res">{list.map(r => (
        <button class="tm-rrow" onClick={() => setAct(r)} data-res={r.bib ?? ''}>
          <span class="tm-rk">{r.rank ? r.rank + '.' : ''}</span><Bib r={r} /><span class="grow">{r.last} {r.first}{!cat && <small class="muted"> · {r.cat_name}</small>}</span>
          {r.pen > 0 && <small class="tm-pen">+{r.pen} s</small>}<b>{r.status || fmt(r.result)}</b></button>))}
        {!list.length && <p class="muted">{t('tm.none_done')}</p>}</div>
      {act && <ActionSheet ev={ev} r={act} onClose={() => setAct(null)} />}
    </div>
  );
}

function ActionSheet({ ev, r, onClose }: { ev: Ev; r: Row; onClose: () => void }) {
  const [time, setTime] = useState(r.net !== null ? fmt(r.net, true) : '');
  const [pen, setPen] = useState(String(r.pen));
  const [swap, setSwap] = useState(false);
  const send = async (type: string, data: Record<string, unknown>) => { onClose(); const p = await emit(ev.id, type, data, ['swap'].includes(type) ? null : r.id); report(p, ev); };
  const ms = (v: string) => { const m = /^(?:(\d+):)?(\d{1,2}):(\d{2})(?:[.,](\d))?$/.exec(v.trim()); return m ? (((+(m[1] ?? 0)) * 3600 + +m[2] * 60 + +m[3]) * 1000 + (+(m[4] ?? 0)) * 100) : null; };
  return (
    <Sheet title={label(r)} onClose={onClose}>
      <div class="stack" id="tm-act">
        <p class="small muted">{r.cat_name} · {r.status || fmt(r.net, true)}{r.pen ? ` · +${r.pen} s ${r.reason}` : ''}</p>
        <div class="row">{['DNF', 'DNS', 'DSQ'].map(st => <Button onClick={() => send('status', { status: r.status === st ? '' : st })}>{r.status === st ? '✕ ' : ''}{st}</Button>)}</div>
        <div class="row"><label class="field grow"><span>{t('tm.pen_s')}</span><input inputMode="numeric" value={pen} onInput={e => setPen((e.target as HTMLInputElement).value)} name="pen" /></label>
          <Button onClick={() => send('penalty', { sec: Math.max(0, parseInt(pen) || 0), add: false, reason: '' })}>{t('save')}</Button></div>
        <div class="row"><label class="field grow"><span>{t('tm.time')}</span><input value={time} onInput={e => setTime((e.target as HTMLInputElement).value)} placeholder="h:mm:ss.d" name="time" /></label>
          <Button onClick={() => { const v = ms(time); if (v === null) toast(t('tm.bad_time'), { err: true }); else send('time', { ms: v }); }}>{t('save')}</Button></div>
        {r.fin !== null && <Button onClick={() => send('time', { ms: null })} id="tm-unfinish">↶ {t('tm.unfinish')}</Button>}
        {r.fin !== null && <Button onClick={() => setSwap(!swap)}>⇄ {t('tm.swap')}</Button>}
        {swap && <div class="stack">{ev.rows.filter(x => x.id !== r.id && x.status === '' && (x.fin !== null || x.state === 'course')).sort((a, b) => Math.abs((a.fin ?? 1e15) - r.fin!) - Math.abs((b.fin ?? 1e15) - r.fin!)).slice(0, 8)
          .map(x => <Button size="small" onClick={() => send('swap', { a: r.id, b: x.id })}>{label(x)} · {x.fin !== null ? clock(x.fin) : t('tm.on_course')}</Button>)}</div>}
      </div>
    </Sheet>
  );
}

/* ---------------- start aplikace ---------------- */

function App() {
  const [err, setErr] = useState('');
  useEffect(() => {
    call('status').then(s => {
      setCsrf(s.me.csrf); me.value = s.me;
      if (s.org) document.documentElement.style.setProperty('--brand', s.org.color), document.documentElement.style.setProperty('--brand-ink', inkOn(s.org.color));
    }).catch(e => {
      // bez spojení: otevřít poslední závod z paměti telefonu (stav i fronta jsou v IndexedDB)
      const last = localStorage.getItem('sup2-tm-race');
      if (e instanceof ApiError && e.code === 'NET' && last) { me.value = { kind: 'pin', csrf: '', user: null, race: null, pin: null }; start(last); } else setErr(e.message);
    });
  }, []);
  useEffect(() => { const m = me.value; canConfirm.value = !!m?.user || m?.pin?.kind === 'manage'; }, [me.value]);
  useEffect(() => {
    const m = me.value;
    if (!m || started.value) return;
    const q = new URLSearchParams(location.search).get('race');
    if (m.kind === 'pin' && m.race) start(m.race.id);
    else if (m.user) { const last = q || localStorage.getItem('sup2-tm-race'); if (last) start(last); }
  }, [me.value]);
  void lang.value; void raceId.value;
  if (err) return <main class="tm-center"><div class="banner bad">{err}</div></main>;
  const m = me.value;
  return <>{!m ? null : started.value ? <Timing /> : m.kind === 'pin' || m.user ? <RacePick /> : <Login />}<Toaster /></>;
}

if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(() => {});
render(<App />, document.getElementById('app')!);
