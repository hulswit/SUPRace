import { useEffect, useRef, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { ulid } from '../shared/ulid';
import { PhotoFinishSheet, ProposalBox, type Proposal } from './videos';
import { Button, toast, toastErr, ask } from '../shared/ui';
import { LiveBadge, useLive } from './live';
import { adminDevice, fmtMs, parseMs, placeByTime, pushResults, type ResRow } from './heats';
import { Racer } from './kit';
import type { Race } from './races';

/**
 * Jednotný zápis výsledků (2.8.17): Výsledky → Zápis. Vlevo fronta všech jízd dne (rozjížďky všech disciplín a para jízdy v pořadí
 * harmonogramu, pak vlny long distance), vpravo zápis vybrané jízdy – stejně pro všechno: čísla (a časy) z vytištěného listu do pole
 * Dojezd, nebo klepání na jména; stav DNS / DNF / DSQ; „Uložit a další jízda“. Výsledky z mobilní časomíry čekají na potvrzení
 * (⚠ potvrdit) – na veřejném webu jsou až po něm (Domain\Confirm). Zápis v administraci je potvrzený sám. Stávající okna zápisu zůstávají.
 */
addTexts({
  'ze.title': 'Zápis', 'ze.queue': 'Jízdy dne', 'ze.reload': 'Načíst znovu', 'ze.wait_n': 'k potvrzení: {n}', 'ze.empty': 'Závod zatím nemá nasazené rozjížďky ani long distance.',
  'ze.s_ok': '✓ zapsáno', 'ze.s_wait': '⚠ potvrdit', 'ze.s_part': 'rozepsáno', 'ze.s_next': 'na řadě', 'ze.ld_n': '{d} z {n} v cíli', 'ze.wave': 'vlna {w}',
  'ze.input': 'Dojezd', 'ze.ph_heat': 'čísla z listu v pořadí dojezdu, např. 31 14 55 (čas za číslo: 31 1:02.3) – Enter',
  'ze.ph_run': 'číslo a čas, např. 31 1:02.3 14 1:05.0 – Enter', 'ze.ph_ld': 'číslo a čas na trati, např. 31 1:02:15 14 1:03:40 – Enter',
  'ze.hint_heat': 'Nebo klepejte na jména v pořadí dojezdu (opětovné klepnutí pořadí zruší).', 'ze.hint_run': 'Para jízda: jen časy, pořadí se dopočte.',
  'ze.hint_ld': 'Čas se zapíše hned. Čas, penalizaci (s) a stav jde opravit i v řádku.', 'ze.bad_bib': 'Číslo {n} v této jízdě není.', 'ze.dup_bib': 'Číslo {n} je ve vlně víckrát – opravte v řádku.',
  'ze.no_bib': 'Čas „{t}“ nemá před sebou číslo.', 'ze.need_time': 'U čísla {n} chybí čas.', 'ze.bad_time': 'Neplatný čas „{t}“.', 'ze.added': 'Zapsáno: {l}',
  'ze.back': 'Zpět', 'ze.clear': 'Vymazat', 'ze.save_next': 'Uložit a další jízda', 'ze.confirm_next': 'Potvrdit a další jízda', 'ze.from_timing': 'Výsledky přišly z časomíry – zkontrolujte je a potvrďte.', 'ze.hold': 'Časoměřič žádá o potvrzení: {r}', 'ze.ce': 'Časy rozjížďky mohou být nepřesné až o ±{ms} ms – hodiny telefonů se startem a s dojezdy byly ověřené jen s touto přesností (slabý signál). Postup časem s menším rozdílem ověřte (foto finiš).',
  'ze.confirmed': 'Potvrzeno.', 'ze.missing': '{n} závodníků nemá pořadí ani stav. Přesto uložit?', 'ze.missing_time': '{n} závodníků nemá čas ani stav. Přesto uložit?',
  'ze.start': 'start {t}', 'ze.timed': 'měří se čas', 'ze.run': 'para jízda – jen časy', 'ze.not_started': 'Vlna zatím neodstartovala – zadejte čas startu z papíru:',
  'ze.start_at': 'Start vlny (hh:mm:ss)', 'ze.start_set': 'Zapsat start', 'ze.start_future': 'Čas startu je v budoucnosti.', 'ze.confirm_all': 'Potvrdit vše z časomíry ({n})',
  'ze.confirm_one': 'Potvrdit', 'ze.free': 'Časy bez čísla v long distance: {n} – přiřaďte je v časomíře nebo v kontrole zápisů.', 'ze.pen': 'Pen. (s)', 'ze.time': 'Čas', 'ze.ld_time': 'Čas na trati',
  'ze.next_wave': 'Další jízda →', 'ze.saved_time': '{n}: {t}',
}, {
  'ze.title': 'Entry', 'ze.queue': 'Races of the day', 'ze.reload': 'Reload', 'ze.wait_n': 'to confirm: {n}', 'ze.empty': 'The race has no seeded heats or long distance yet.',
  'ze.s_ok': '✓ entered', 'ze.s_wait': '⚠ confirm', 'ze.s_part': 'in progress', 'ze.s_next': 'up next', 'ze.ld_n': '{d} of {n} finished', 'ze.wave': 'wave {w}',
  'ze.input': 'Finish', 'ze.ph_heat': 'bibs from the sheet in finishing order, e.g. 31 14 55 (time after a bib: 31 1:02.3) – Enter',
  'ze.ph_run': 'bib and time, e.g. 31 1:02.3 14 1:05.0 – Enter', 'ze.ph_ld': 'bib and course time, e.g. 31 1:02:15 14 1:03:40 – Enter',
  'ze.hint_heat': 'Or tap the names in finishing order (tap again to remove).', 'ze.hint_run': 'Para run: times only, places follow.',
  'ze.hint_ld': 'The time is saved at once. Time, penalty (s) and status can be corrected in the row too.', 'ze.bad_bib': 'Bib {n} is not in this race.', 'ze.dup_bib': 'Bib {n} is in the wave more than once – correct it in the row.',
  'ze.no_bib': 'Time “{t}” has no bib before it.', 'ze.need_time': 'Bib {n} has no time.', 'ze.bad_time': 'Invalid time “{t}”.', 'ze.added': 'Entered: {l}',
  'ze.back': 'Back', 'ze.clear': 'Clear', 'ze.save_next': 'Save and next race', 'ze.confirm_next': 'Confirm and next race', 'ze.from_timing': 'Results came from timing – check and confirm them.', 'ze.hold': 'The timekeeper asks for confirmation: {r}', 'ze.ce': 'Heat times may be off by up to ±{ms} ms – the clocks of the start and finish phones were only verified to this accuracy (weak signal). Check qualification on time with smaller gaps (photo finish).',
  'ze.confirmed': 'Confirmed.', 'ze.missing': '{n} competitors have no place or status. Save anyway?', 'ze.missing_time': '{n} competitors have no time or status. Save anyway?',
  'ze.start': 'start {t}', 'ze.timed': 'timed', 'ze.run': 'para run – times only', 'ze.not_started': 'The wave has not started – enter the start time from paper:',
  'ze.start_at': 'Wave start (hh:mm:ss)', 'ze.start_set': 'Set start', 'ze.start_future': 'The start time is in the future.', 'ze.confirm_all': 'Confirm all from timing ({n})',
  'ze.confirm_one': 'Confirm', 'ze.free': 'Times without a bib in long distance: {n} – assign them in timing or in the entry check.', 'ze.pen': 'Pen. (s)', 'ze.time': 'Time', 'ze.ld_time': 'Course time',
  'ze.next_wave': 'Next race →', 'ze.saved_time': '{n}: {t}',
});

type HEv = Ret<'heatsState'>['heats'][number];
type Start = HEv['starts'][number];
type LEv = Ret<'timingState'>['events'][number];
type Item = { key: string; kind: 'heat'; ev: HEv; s: Start; sort: string } | { key: string; kind: 'ld'; ev: LEv; wave: number; sort: string };

const evName = (e: { name: string; name_en: string | null }) => (lang.value === 'en' && e.name_en) || e.name;
const fmtLd = (ms: number | null) => {
  if (ms === null) return '';
  const s = Math.floor(ms / 1000), h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60;
  return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(x).padStart(2, '0');
};
const isTime = (tok: string) => /[:.,]/.test(tok);

async function push(race: Race, evs: { event_id: string; type: string; entrant_id?: string | null; start_id?: string | null; data?: unknown; at_raw?: number }[]) {
  const r = await call('timingPush', { race_id: race.id, device: { id: adminDevice(), name: 'admin' },
    events: evs.map((e, i) => ({ id: ulid(), event_id: e.event_id, type: e.type as 'confirm', at_raw: e.at_raw ?? Date.now(), offset: 0, seq: i, entrant_id: e.entrant_id ?? null, start_id: e.start_id ?? null, data: e.data ?? {} })) });
  const bad = r.results.find(x => !x.ok);
  if (bad) throw new Error(bad.msg);
  return r;
}

const needs = (x: Item) => x.kind === 'heat' ? !x.s.done || x.s.conf === 'wait'
  : x.ev.rows.some(r => r.wave === x.wave && (r.conf === 'wait' || (!r.cancelled && r.state !== 'done')));

export function EntryBoard({ race }: { race: Race }) {
  const [hs, setHs] = useState<HEv[] | null>(null);
  const [ld, setLd] = useState<Ret<'timingState'> | null>(null);
  const [sel, setSel] = useState('');
  const [ver, setVer] = useState(0);
  const load = () => Promise.all([call('heatsState', { race_id: race.id }).then(r => setHs(r.heats)), call('timingState', { race_id: race.id }).then(setLd)]).catch(toastErr);
  useEffect(() => { load(); }, [race.id]);
  // 2.9.67: živá aktualizace (dřív každých 20 s) – při psaní do pole nebo s otevřeným oknem změna počká
  const live = useLive(race.id, load, { focus: true });
  if (!hs || !ld) return null;
  const items: Item[] = [
    ...hs.flatMap(ev => ev.starts.map(s => ({ key: s.id, kind: 'heat' as const, ev, s, sort: ev.code.replace(/^P/, '') + '|' + (s.para ? 1 : 0) + '|' + String(s.seq).padStart(4, '0') + '|' + ev.code }))).sort((a, b) => a.sort.localeCompare(b.sort)),
    ...ld.events.filter(e => e.kind === 'wave').flatMap(ev => ev.waves.map(w => ({ key: ev.id + ':' + w.wave, kind: 'ld' as const, ev, wave: w.wave, sort: ev.code + '|' + w.wave }))),
  ];
  if (!items.length) return <div class="card muted" id="ze">{t('ze.empty')}</div>;
  const cur = items.find(x => x.key === sel) ?? items.find(needs) ?? items[0];
  const next = () => { const i = items.indexOf(cur); const n = items.slice(i + 1).find(needs) ?? items.find(x => x !== cur && needs(x)); if (n) setSel(n.key); };
  const saved = (goNext: boolean) => { load().then(() => { setVer(v => v + 1); if (goNext) next(); }); };
  const waitN = items.filter(x => x.kind === 'heat' ? x.s.conf === 'wait' : x.ev.rows.some(r => r.wave === x.wave && r.conf === 'wait')).length;
  const firstOpen = items.find(x => x.kind === 'heat' && !x.s.done);
  return (
    <div class="ze" id="ze">
      <nav class="card ze-q" aria-label={t('ze.queue')}>
        <div class="row ze-qh"><b class="grow">{t('ze.queue')}</b><LiveBadge live={live} />{waitN > 0 && <span class="badge warn" id="ze-waitn">{t('ze.wait_n', { n: waitN })}</span>}
          <button type="button" class="btn small" title={t('ze.reload')} aria-label={t('ze.reload')} onClick={() => saved(false)}>↻</button></div>
        {items.map((x, i) => {
          const prev = items[i - 1];
          const sep = x.kind === 'ld' && prev?.kind !== 'ld';
          return <>{sep && <hr class="ze-sep" />}<button type="button" class={'ze-qi' + (x === cur ? ' on' : '') + (x.kind === 'heat' && x.s.done && x.s.conf !== 'wait' ? ' done' : '') + (x === firstOpen ? ' next' : '')} data-ze={x.kind === 'heat' ? 'h' + x.s.seq + '-' + x.ev.code : 'ld' + x.wave} aria-current={x === cur ? 'true' : undefined} onClick={() => setSel(x.key)}>
            {x.kind === 'heat' ? <><span class="ze-n">{x.ev.code}<br />{x.s.seq < 1000 ? (x.s.para ? '#P' : '#') + x.s.seq : ''}</span><span class="grow">{x.s.grp_name} · {x.s.name}
              <small>{x.s.conf === 'wait' ? <span class="warn-text">{t('ze.s_wait')}</span> : x.s.done ? <span class="good-text">{t('ze.s_ok')}</span> : x === firstOpen ? t('ze.s_next') : x.s.touched ? t('ze.s_part') : ''}
                {x.s.time ? ' · ' + x.s.time : ''}</small></span></>
              : <><span class="ze-n">{x.ev.code}</span><span class="grow">{evName(x.ev)} · {t('ze.wave', { w: x.wave })}
              <small>{(() => { const rs = x.ev.rows.filter(r => r.wave === x.wave); const w = rs.filter(r => r.conf === 'wait').length;
                return <>{w ? <span class="warn-text">{t('ze.s_wait')} {w} · </span> : ''}{t('ze.ld_n', { d: rs.filter(r => r.state === 'done').length, n: rs.length })}</>; })()}</small></span></>}
          </button></>;
        })}
      </nav>
      <div class="ze-p">
        {cur.kind === 'heat' ? <HeatPanel key={cur.key + ':' + ver} race={race} ev={cur.ev} s={cur.s} onSaved={saved} />
          : <LdPanel key={cur.key} race={race} ev={cur.ev} wave={cur.wave} onSaved={saved} onNext={next} />}
      </div>
    </div>
  );
}

const ST_NEXT: Record<string, string> = { '': 'DNS', DNS: 'DNF', DNF: 'DSQ', DSQ: '' };

function HeatPanel({ race, ev, s, onSaved }: { race: Race; ev: HEv; s: Start; onSaved: (next: boolean) => void }) {
  const E = ev.entrants;
  const run = s.type === 'run';
  const timed = run || s.timed;
  const [order, setOrder] = useState<string[]>(() => s.rows.filter(r => r.place !== null && !r.status).sort((a, b) => a.place! - b.place!).map(r => r.id));
  const [status, setStatus] = useState<Record<string, string>>(() => Object.fromEntries(s.rows.map(r => [r.id, r.status as string])));
  const [time, setTime] = useState<Record<string, string>>(() => Object.fromEntries(s.rows.map(r => [r.id, fmtMs(r.time)])));
  const [dirty, setDirty] = useState(false);
  const [msg, setMsg] = useState<[string, string]>(['', '']);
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
    setDirty(true); setProp(null);
  };
  const [busy, setBusy] = useState(false);
  const inp = useRef<HTMLInputElement>(null);
  useEffect(() => { inp.current?.focus(); }, []);
  const byBib = (n: number) => s.rows.find(r => E[r.id]?.bib === n)?.id;
  const enter = (v: string) => {
    const toks = v.trim().split(/[\s;]+/).filter(Boolean);
    let o = [...order]; const st = { ...status }; const tm = { ...time }; let lastId = ''; const done: string[] = [];
    for (const tok of toks) {
      if (isTime(tok)) {
        if (!lastId) { setMsg(['err', t('ze.no_bib', { t: tok })]); return false; }
        const ms = parseMs(tok);
        if (ms === null || Number.isNaN(ms)) { setMsg(['err', t('ze.bad_time', { t: tok })]); return false; }
        tm[lastId] = fmtMs(ms); lastId = ''; continue;
      }
      const n = parseInt(tok, 10); const id = Number.isFinite(n) ? byBib(n) : undefined;
      if (!id) { setMsg(['err', t('ze.bad_bib', { n: tok })]); return false; }
      if (lastId && run) { setMsg(['err', t('ze.need_time', { n: E[lastId]?.bib ?? '' })]); return false; }
      lastId = id; delete st[id]; done.push(tok);
      if (!run) o = [...o.filter(x => x !== id), id];
    }
    if (lastId && run) { setMsg(['err', t('ze.need_time', { n: E[lastId]?.bib ?? '' })]); return false; }
    setOrder(o); setStatus(st); setTime(tm); setDirty(true);
    setMsg(['ok', t('ze.added', { l: run ? done.join(', ') : o.map(id => E[id]?.bib ?? '?').join(' → ') })]);
    return true;
  };
  const tap = (id: string) => { if (run || status[id]) return; setOrder(order.includes(id) ? order.filter(x => x !== id) : [...order, id]); setDirty(true); };
  const cycle = (id: string) => { const n = ST_NEXT[status[id] || '']; setStatus({ ...status, [id]: n }); if (n) setOrder(order.filter(x => x !== id)); setDirty(true); };
  const save = async () => {
    if (!dirty && s.conf === 'wait') {   // výsledky z časomíry beze změny → jen potvrdit
      setBusy(true);
      try { await push(race, [{ event_id: ev.id, type: 'confirm', start_id: s.id }]); toast(t('ze.confirmed')); onSaved(true); } catch (e) { toastErr(e); } finally { setBusy(false); }
      return;
    }
    if (!dirty && s.done) { onSaved(true); return; }
    const out: ResRow[] = [];
    for (const r of s.rows) {
      const st = status[r.id] || '';
      const tm = st ? null : parseMs(time[r.id] ?? '');
      if (tm !== null && Number.isNaN(tm)) { setMsg(['err', t('ze.bad_time', { t: time[r.id] })]); return; }
      const i = order.indexOf(r.id);
      out.push({ id: r.id, place: st || run || i < 0 ? null : i + 1, time: timed ? tm : null, status: st });
    }
    if (run) placeByTime(out);
    const missing = out.filter(x => (run ? x.time === null : x.place === null) && !x.status).length;
    if (missing && !await ask(t(run ? 'ze.missing_time' : 'ze.missing', { n: missing }))) return;
    setBusy(true);
    try { toast((await pushResults(race.id, ev.id, [{ startId: s.id, rows: out }])) || t('saved')); onSaved(true); }
    catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  const rows = [...s.rows].sort((a, b) => {
    const k = (id: string) => order.includes(id) ? order.indexOf(id) : status[id] ? 500 : 900;
    return run ? (parseMs(time[a.id] ?? '') ?? 1e12) - (parseMs(time[b.id] ?? '') ?? 1e12) || a.pos - b.pos : k(a.id) - k(b.id) || a.pos - b.pos;
  });
  return (
    <section class="card stack" id="ze-heat" data-start={s.name}>
      <div class="row wrap"><b class="big grow">{s.seq < 1000 ? (s.para ? '#P' : '#') + s.seq + ' · ' : ''}{evName(ev)} · {s.grp_name} · {s.name}</b>
        {s.time && <span class="badge">{t('ze.start', { t: s.time })}</span>}{run ? <span class="badge">{t('ze.run')}</span> : s.timed && <span class="badge">{t('ze.timed')}</span>}</div>
      {s.conf === 'wait' && <div class="banner warn small" id="ze-fromtiming">⚠ {t('ze.from_timing')}{s.hold && <> <b>{t('ze.hold', { r: t('hz.hold_' + s.hold) })}</b>{s.hold_note ? ' – ' + s.hold_note : ''}</>}</div>}
      {s.timed && s.ce !== null && s.ce > 50 && <div class="banner warn small" id="ze-ce">⏱ {t('ze.ce', { ms: s.ce })}</div>}
      {!run && <div class="row"><Button size="small" onClick={() => setPfOpen(true)} id="ze-pf">{t('pf.btn')}</Button></div>}
      {prop && <ProposalBox p={prop} names={names} current={order} onApply={applyProp} onDrop={() => setProp(null)} />}
      {pfOpen && <PhotoFinishSheet race={race} startId={s.id} title={`${s.grp_name} · ${s.name}`} order={order}
        racers={s.rows.map(r => ({ id: r.id, bib: E[r.id]?.bib ?? null, name: `${E[r.id]?.last ?? ''} ${E[r.id]?.first ?? ''}` }))} onPropose={setProp} onClose={() => setPfOpen(false)} />}
      <label class="ze-in" for="ze-input"><span>{t('ze.input')}</span>
        <input id="ze-input" ref={inp} autocomplete="off" placeholder={t(run ? 'ze.ph_run' : 'ze.ph_heat')}
          onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); const el = e.target as HTMLInputElement; if (enter(el.value)) el.value = ''; } }}
          onInput={() => setMsg(['', ''])} /></label>
      <div class={'small ' + (msg[0] === 'err' ? 'err' : msg[0] === 'ok' ? 'good-text' : 'muted')} id="ze-msg" aria-live="polite" aria-atomic="true">{msg[1] || t(run ? 'ze.hint_run' : 'ze.hint_heat')}</div>
      <table class="table ze-t" id="ze-rows"><tbody>{rows.map(r => {
        const i = order.indexOf(r.id); const st = status[r.id] || '';
        return <tr class={'click' + (i >= 0 || st ? ' on' : '')} data-bib={E[r.id]?.bib ?? ''} onClick={() => tap(r.id)}>
          <td class="num ze-pl">{st || run ? '' : i >= 0 ? (i + 1) + '.' : ''}</td>
          <td><Racer bib={E[r.id]?.bib ?? null} color={E[r.id]?.color} first={E[r.id]?.first} last={E[r.id]?.last} club={E[r.id]?.club} extra={r.ll ? 'LL' : undefined} /></td>
          {timed && <td class="ze-tm"><input class="hz-in w" name="time" aria-label={t('ze.time')} value={time[r.id] ?? ''} disabled={!!st} placeholder="m:ss.d" onClick={e => e.stopPropagation()}
            onInput={e => { setTime({ ...time, [r.id]: (e.target as HTMLInputElement).value }); setDirty(true); }} /></td>}
          <td class="ze-st"><button type="button" class={'btn small' + (st ? ' danger' : '')} name="status" onClick={e => { e.stopPropagation(); cycle(r.id); }}>{st || '—'}</button></td>
        </tr>;
      })}</tbody></table>
      <div class="row">
        {!run && <Button onClick={() => { setOrder(order.slice(0, -1)); setDirty(true); }} disabled={!order.length} id="ze-back">↶ {t('ze.back')}</Button>}
        <Button onClick={() => { setOrder([]); setStatus({}); setTime({}); setDirty(true); }} id="ze-clear">{t('ze.clear')}</Button>
        <span class="grow" />
        <Button variant="primary" busy={busy} onClick={save} id="ze-save">{!dirty && s.conf === 'wait' ? t('ze.confirm_next') : t('ze.save_next')} →</Button>
      </div>
    </section>
  );
}

const LD_ST: Record<string, string> = { '': 'DNF', DNF: 'DNS', DNS: 'DSQ', DSQ: '' };

function LdPanel({ race, ev, wave, onSaved, onNext }: { race: Race; ev: LEv; wave: number; onSaved: (next: boolean) => void; onNext: () => void }) {
  const [msg, setMsg] = useState<[string, string]>(['', '']);
  const [startAt, setStartAt] = useState('');
  const inp = useRef<HTMLInputElement>(null);
  useEffect(() => { inp.current?.focus(); }, []);
  const w = ev.waves.find(x => x.wave === wave);
  const rows = ev.rows.filter(r => r.wave === wave).sort((a, b) => {
    const k = (r: typeof a) => r.state === 'done' ? (r.status ? 2 : 0) : r.state === 'course' ? 3 : 4;
    return k(a) - k(b) || (a.result ?? a.net ?? 0) - (b.result ?? b.net ?? 0) || (a.bib ?? 9999) - (b.bib ?? 9999);
  });
  const wait = rows.filter(r => r.conf === 'wait');
  const run = async (evs: Parameters<typeof push>[1], okMsg: string) => {
    try { await push(race, evs); setMsg(['ok', okMsg]); onSaved(false); return true; } catch (e) { setMsg(['err', e instanceof Error ? e.message : String(e)]); toastErr(e); return false; }
  };
  const enter = async (v: string) => {
    const toks = v.trim().split(/[\s;]+/).filter(Boolean);
    const evs: Parameters<typeof push>[1] = []; const said: string[] = [];
    for (let i = 0; i < toks.length; i++) {
      const tok = toks[i];
      if (isTime(tok)) { setMsg(['err', t('ze.no_bib', { t: tok })]); return false; }
      const n = parseInt(tok, 10);
      const hit = rows.filter(r => r.bib === n);
      if (!hit.length) { setMsg(['err', t('ze.bad_bib', { n: tok })]); return false; }
      if (hit.length > 1) { setMsg(['err', t('ze.dup_bib', { n: tok })]); return false; }
      const tt = toks[i + 1];
      if (!tt || !isTime(tt)) { setMsg(['err', t('ze.need_time', { n: tok })]); return false; }
      const ms = parseMs(tt);
      if (ms === null || Number.isNaN(ms)) { setMsg(['err', t('ze.bad_time', { t: tt })]); return false; }
      evs.push({ event_id: ev.id, type: 'time', entrant_id: hit[0].id, data: { ms } }); said.push(t('ze.saved_time', { n: tok, t: fmtLd(ms) }));
      i++;
    }
    if (!evs.length) return false;
    return run(evs, t('ze.added', { l: said.join(', ') }));
  };
  const setStart = async () => {
    const m = /^(\d{1,2}):(\d{2})(?::(\d{2}))?$/.exec(startAt.trim());
    if (!m) { setMsg(['err', t('ze.bad_time', { t: startAt })]); return; }
    const d = new Date(); d.setHours(+m[1], +m[2], +(m[3] ?? 0), 0);
    if (d.getTime() > Date.now()) { setMsg(['err', t('ze.start_future')]); return; }
    run([{ event_id: ev.id, type: 'start', data: { wave }, at_raw: d.getTime() }], t('ze.start', { t: startAt }));
  };
  const commitTime = (r: typeof rows[number], v: string) => {
    const ms = v.trim() === '' ? null : parseMs(v);
    if (ms !== null && Number.isNaN(ms)) { setMsg(['err', t('ze.bad_time', { t: v })]); return; }
    if (ms === r.net) return;
    run([{ event_id: ev.id, type: 'time', entrant_id: r.id, data: { ms } }], t('ze.saved_time', { n: r.bib ?? '', t: fmtLd(ms) || '—' }));
  };
  const commitPen = (r: typeof rows[number], v: string) => {
    const sec = Math.max(0, parseInt(v || '0', 10) || 0);
    if (sec === r.pen) return;
    run([{ event_id: ev.id, type: 'penalty', entrant_id: r.id, data: { sec, reason: '' } }], t('saved'));
  };
  return (
    <section class="card stack" id="ze-ld">
      <div class="row wrap"><b class="big grow">{evName(ev)} · {t('ze.wave', { w: wave })}</b>
        {w?.start !== null && w?.start !== undefined && <span class="badge">{t('ze.start', { t: new Date(w.start).toLocaleTimeString('cs-CZ') })}</span>}
        {wait.length > 0 && <Button size="small" variant="primary" id="ze-confirm-all" onClick={() => run([{ event_id: ev.id, type: 'confirm', data: { ids: wait.map(r => r.id) } }], t('ze.confirmed'))}>{t('ze.confirm_all', { n: wait.length })}</Button>}</div>
      {(w?.start ?? null) === null && <div class="banner warn small row wrap" id="ze-nostart"><span>{t('ze.not_started')}</span>
        <input class="hz-in" aria-label={t('ze.start_at')} placeholder="10:00:00" value={startAt} onInput={e => setStartAt((e.target as HTMLInputElement).value)} style={{ width: '110px' }} />
        <Button size="small" onClick={setStart} id="ze-start">{t('ze.start_set')}</Button></div>}
      {ev.free.length > 0 && <p class="small muted" style={{ margin: 0 }}>{t('ze.free', { n: ev.free.length })}</p>}
      <label class="ze-in" for="ze-input"><span>{t('ze.input')}</span>
        <input id="ze-input" ref={inp} autocomplete="off" placeholder={t('ze.ph_ld')}
          onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); const el = e.target as HTMLInputElement; enter(el.value).then(ok => { if (ok) el.value = ''; }); } }}
          onInput={() => setMsg(['', ''])} /></label>
      <div class={'small ' + (msg[0] === 'err' ? 'err' : msg[0] === 'ok' ? 'good-text' : 'muted')} id="ze-msg" aria-live="polite" aria-atomic="true">{msg[1] || t('ze.hint_ld')}</div>
      <table class="table ze-t" id="ze-rows">
        <thead><tr><th class="num">#</th><th /><th>{t('ze.ld_time')}</th><th>{t('ze.pen')}</th><th /><th /></tr></thead>
        <tbody>{rows.map(r => <tr data-bib={r.bib ?? ''} class={r.state === 'done' ? 'on' : ''}>
          <td class="num ze-pl">{r.rank ? r.rank + '.' : ''}</td>
          <td><Racer bib={r.bib} color={r.color} first={r.first} last={r.last} club={r.club} extra={r.cat_name} /></td>
          <td class="ze-tm"><input key={'t' + r.id + r.net} class="hz-in w" name="time" aria-label={t('ze.ld_time')} defaultValue={fmtLd(r.net)} placeholder="h:mm:ss" disabled={!!r.status}
            onBlur={e => commitTime(r, (e.target as HTMLInputElement).value)} onKeyDown={e => { if (e.key === 'Enter') (e.target as HTMLInputElement).blur(); }} /></td>
          <td><input key={'p' + r.id + r.pen} class="hz-in" name="pen" aria-label={t('ze.pen')} defaultValue={r.pen ? String(r.pen) : ''} placeholder="0" style={{ width: '56px' }}
            onBlur={e => commitPen(r, (e.target as HTMLInputElement).value)} onKeyDown={e => { if (e.key === 'Enter') (e.target as HTMLInputElement).blur(); }} /></td>
          <td class="ze-st"><button type="button" class={'btn small' + (r.status ? ' danger' : '')} name="status"
            onClick={() => run([{ event_id: ev.id, type: 'status', entrant_id: r.id, data: { status: LD_ST[r.status] } }], (r.bib ?? '') + ': ' + (LD_ST[r.status] || '—'))}>{r.status || '—'}</button></td>
          <td>{r.conf === 'wait' && <button type="button" class="btn small" data-confirm={r.bib ?? ''} title={t('ze.from_timing')}
            onClick={() => run([{ event_id: ev.id, type: 'confirm', data: { ids: [r.id] } }], t('ze.confirmed'))}>⚠ {t('ze.confirm_one')}</button>}</td>
        </tr>)}</tbody>
      </table>
      <div class="row"><span class="grow" /><Button onClick={onNext} id="ze-next">{t('ze.next_wave')}</Button></div>
    </section>
  );
}
