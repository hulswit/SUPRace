import { useEffect, useRef, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, t } from '../shared/i18n';
import { ldPart, partData, type LdPart } from '../shared/ldpart';
import { ulid } from '../shared/ulid';
import { Button, Sheet, toast, toastErr, ask } from '../shared/ui';
import { adminDevice } from './heats';
import { Racer, ResStatus } from './kit';
import { clipFor, LooseCard, useClips, VideosSheet } from './videos';
import type { Race } from './races';

/**
 * Obsluha long distance v administraci (2.8.20, jako 0.21 ld.js) – závod jde odjet i bez telefonu: vlny se startem (▶ Start, běžící stopky,
 * oprava času startu, zrušení startu), cíl číslem (🏁 Cíl, Jen čas), poslední dojezd (↶ ⇄ ⚠), časy bez čísla (Přiřadit, Smazat), výsledky
 * s 🏁 u závodníků na trati a Upravit (čas, stav, penalizace, prohození), Ukončit / Znovu otevřít. Zápisy jdou stejnými událostmi jako
 * z časomíry (zařízení „admin“ – výsledek je potvrzený), takže telefon a administrace mohou měřit souběžně.
 */
addTexts({
  'lc.waves': 'Startovní vlny', 'lc.wave': 'Vlna {w}', 'lc.n': '{n} závodníků', 'lc.on': 'na trati {c} · v cíli {d}', 'lc.start_at': 'Start {t}',
  'lc.start': '▶ Start', 'lc.start_q': 'Odstartovat vlnu {w} teď?', 'lc.started': 'Vlna {w} odstartovala.', 'lc.sedit': '✎ Čas startu', 'lc.scancel': '✕ Zrušit start',
  'lc.scancel_q': 'Zrušit start vlny {w}? Smažou se i dojezdy, stavy a penalizace závodníků této vlny.', 'lc.sedit_t': 'Čas startu – vlna {w}', 'lc.sedit_l': 'Čas startu (hh:mm:ss)',
  'lc.sedit_h': 'Dojezdy zůstanou, časy na trati se přepočítají.', 'lc.bad_time': 'Neplatný čas.', 'lc.future': 'Čas je v budoucnosti.',
  'lc.no': 'Číslo', 'lc.fin': '🏁 Cíl', 'lc.blank': 'Jen čas', 'lc.blank_t': 'Zapíše čas, číslo doplníte později', 'lc.last': 'Poslední v cíli',
  'lc.undo': 'Zrušit dojezd', 'lc.undo_q': 'Zrušit dojezd {n}? Vrátí se na trať.', 'lc.swap': 'Prohodit čas', 'lc.pen': 'Penalizace',
  'lc.free': 'Časy bez čísla:', 'lc.assign': 'Přiřadit', 'lc.del': 'Smazat', 'lc.del_q': 'Smazat čas bez čísla {t}?', 'lc.assign_t': 'Přiřadit čas {t}',
  'lc.assign_h': 'nebo klepněte na závodníka na trati:', 'lc.nobody': 'Nikdo není na trati.', 'lc.choose': 'Kdo dojel?', 'lc.choose_h': 'Toto číslo má na trati víc závodníků (různé sady). Čas je zatím uložený bez čísla.',
  'lc.later': 'Později', 'lc.close': 'Ukončit závod', 'lc.close_q': 'Ukončit závod? Na trati je {c}, neodstartovalo {w}. Dostanou DNF / DNS (lze vrátit tlačítkem Znovu otevřít).',
  'lc.close_ok': 'Ukončit závod? Všichni jsou v cíli, výsledky budou konečné.', 'lc.reopen': 'Znovu otevřít', 'lc.reopen_q': 'Otevřít závod znovu? Automaticky přidělené DNF a DNS se zruší.',
  'lc.closed': 'Závod ukončen – výsledky jsou konečné', 'lc.all_done': 'Všichni jsou v cíli nebo mají stav – můžete závod ukončit.',
  'lc.f_all': 'Všichni', 'lc.f_course': 'Jen na trati', 'lc.f_done': 'Jen dojeto', 'lc.q': 'Hledat číslo, jméno…', 'lc.none': 'Nic neodpovídá filtru.',
  'lc.rank': 'Poř.', 'lc.who': 'Závodník', 'lc.wstart': 'Start', 'lc.net': 'Na trati', 'lc.result': 'Výsledný', 'lc.gap': 'Ztráta', 'lc.st': 'Stav', 'lc.edit': 'Upravit',
  'lc.fin_row': 'Zapsat dojezd', 'lc.row_t': 'Čas na trati', 'lc.row_h': 'Prázdné = zrušit dojezd.', 'lc.status': 'Stav', 'lc.none_st': 'bez', 'lc.pen_cur': 'Penalizace: {p}',
  'lc.pen_none': 'žádná', 'lc.pen_set': 'Nastavit', 'lc.pen_ph': 'vlastní: 30, 0:30, 2 min', 'lc.why': 'důvod', 'lc.save': 'Uložit čas a stav', 'lc.swap_t': '⇄ Prohodit čas – {n}',
  'lc.swap_h': 'Čas dojezdu se vymění. S někým na trati se čas přesune a závodník se vrátí na trať. Penalizace zůstávají.', 'lc.swap_q': 'Hledat číslo nebo jméno…',
  'lc.course': 'na trati', 'lc.fin_at': 'cíl {t}', 'lc.bad_pen': 'Neplatná penalizace.', 'lc.wait': 'čeká',
}, {
  'lc.waves': 'Start waves', 'lc.wave': 'Wave {w}', 'lc.n': '{n} competitors', 'lc.on': 'on course {c} · finished {d}', 'lc.start_at': 'Start {t}',
  'lc.start': '▶ Start', 'lc.start_q': 'Start wave {w} now?', 'lc.started': 'Wave {w} started.', 'lc.sedit': '✎ Start time', 'lc.scancel': '✕ Cancel start',
  'lc.scancel_q': 'Cancel the start of wave {w}? Finishes, statuses and penalties of this wave are deleted too.', 'lc.sedit_t': 'Start time – wave {w}', 'lc.sedit_l': 'Start time (hh:mm:ss)',
  'lc.sedit_h': 'Finishes stay, course times are recalculated.', 'lc.bad_time': 'Invalid time.', 'lc.future': 'The time is in the future.',
  'lc.no': 'Bib', 'lc.fin': '🏁 Finish', 'lc.blank': 'Time only', 'lc.blank_t': 'Records the time, add the bib later', 'lc.last': 'Last finisher',
  'lc.undo': 'Undo finish', 'lc.undo_q': 'Undo the finish of {n}? Back on course.', 'lc.swap': 'Swap time', 'lc.pen': 'Penalty',
  'lc.free': 'Times without bib:', 'lc.assign': 'Assign', 'lc.del': 'Delete', 'lc.del_q': 'Delete the time without bib {t}?', 'lc.assign_t': 'Assign time {t}',
  'lc.assign_h': 'or tap a competitor on course:', 'lc.nobody': 'Nobody on course.', 'lc.choose': 'Who finished?', 'lc.choose_h': 'This bib is on course more than once (different sets). The time is saved without bib for now.',
  'lc.later': 'Later', 'lc.close': 'Close race', 'lc.close_q': 'Close the race? {c} on course, {w} not started. They get DNF / DNS (reopen to undo).',
  'lc.close_ok': 'Close the race? Everyone finished, results will be final.', 'lc.reopen': 'Reopen', 'lc.reopen_q': 'Reopen the race? Automatic DNF and DNS are removed.',
  'lc.closed': 'Race closed – results are final', 'lc.all_done': 'Everyone finished or has a status – you can close the race.',
  'lc.f_all': 'All', 'lc.f_course': 'On course', 'lc.f_done': 'Finished', 'lc.q': 'Search bib, name…', 'lc.none': 'Nothing matches the filter.',
  'lc.rank': 'Pos.', 'lc.who': 'Competitor', 'lc.wstart': 'Start', 'lc.net': 'Course', 'lc.result': 'Result', 'lc.gap': 'Gap', 'lc.st': 'Status', 'lc.edit': 'Edit',
  'lc.fin_row': 'Record finish', 'lc.row_t': 'Course time', 'lc.row_h': 'Empty = undo finish.', 'lc.status': 'Status', 'lc.none_st': 'none', 'lc.pen_cur': 'Penalty: {p}',
  'lc.pen_none': 'none', 'lc.pen_set': 'Set', 'lc.pen_ph': 'custom: 30, 0:30, 2 min', 'lc.why': 'reason', 'lc.save': 'Save time and status', 'lc.swap_t': '⇄ Swap time – {n}',
  'lc.swap_h': 'The finish time is swapped. With someone on course the time moves and the competitor goes back on course. Penalties stay.', 'lc.swap_q': 'Search bib or name…',
  'lc.course': 'on course', 'lc.fin_at': 'finish {t}', 'lc.bad_pen': 'Invalid penalty.', 'lc.wait': 'waiting',
});

type Ev = Ret<'timingState'>['events'][number];
type Row = Ev['rows'][number];

const fmt = (ms: number | null, tenths = false) => {
  if (ms === null) return '';
  const t10 = Math.floor(Math.max(0, ms) / 100), s = Math.floor(t10 / 10), h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60;
  return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(x).padStart(2, '0') + (tenths ? '.' + (t10 % 10) : '');
};
const clock = (ms: number | null) => ms === null ? '' : new Date(ms).toLocaleTimeString('cs-CZ');
/** „1:02:03(.4)“ / „62:03“ → ms; null = neplatné. */
const parseT = (v: string): number | null => {
  const m = /^(?:(\d+):)?(\d{1,3}):(\d{2})(?:[.,](\d))?$/.exec(v.trim());
  if (!m || +m[3] > 59 || (m[1] && +m[2] > 59)) return null;
  return ((+(m[1] ?? 0) * 3600) + +m[2] * 60 + +m[3]) * 1000 + +(m[4] ?? 0) * 100;
};
/** Penalizace „30“, „0:30“, „2 min“ → sekundy. */
const parsePen = (v: string): number | null => {
  const s = v.trim().toLowerCase();
  if (/^\d+$/.test(s)) return +s;
  let m = /^(\d+):(\d{1,2})$/.exec(s); if (m) return +m[1] * 60 + +m[2];
  m = /^(\d+)\s*min$/.exec(s); if (m) return +m[1] * 60;
  m = /^(\d+)\s*s$/.exec(s); if (m) return +m[1];
  return null;
};
const nm = (r: Row) => `${r.bib ?? '–'} ${r.last} ${r.first}`;
const ST = ['', 'DNF', 'DNS', 'DSQ'] as const;

type Push = { type: string; entrant_id?: string | null; data?: unknown; at_raw?: number };
async function push(race: Race, ev: Ev, list: Push[]) {
  const pd = partData(ev);
  const r = await call('timingPush', { race_id: race.id, device: { id: adminDevice(), name: 'admin' },
    events: list.map((x, i) => ({ id: ulid(), event_id: ev.id, type: x.type as 'finish', at_raw: x.at_raw ?? Date.now(), offset: 0, seq: i, entrant_id: x.entrant_id ?? null, start_id: null, data: { ...((x.data ?? {}) as object), ...pd } })) });
  const bad = r.results.find(x => !x.ok);
  if (bad) throw new Error(bad.msg);
  return r.results;
}

/** part (2.8.21): v para závodě obsluhuje jen hlavní long ('main') nebo jen para long ('para') – vlastní vlny, cíl, časy bez čísla i ukončení. */
export function LdControl({ race, ev: ev0, part, onChanged }: { race: Race; ev: Ev; part?: LdPart; onChanged: () => void }) {
  const ev = part ? ldPart(ev0, part) : ev0;
  const [now, setNow] = useState(Date.now());
  const [filt, setFilt] = useState<'all' | 'course' | 'done'>('all');
  const [q, setQ] = useState('');
  const [lastId, setLastId] = useState('');
  const [dlg, setDlg] = useState<null | { k: 'row' | 'swap' | 'assign' | 'choose' | 'sedit'; id?: string; free?: string; choose?: string[]; wave?: number; pen?: boolean }>(null);
  const noRef = useRef<HTMLInputElement>(null);
  useEffect(() => { const iv = setInterval(() => setNow(Date.now()), 500); return () => clearInterval(iv); }, []);
  // 2.9.16: videa z cílové kamery – 🎬 u dojezdů, ke kterým je video, a průjezdy kamerou bez dojezdu
  const [vid, setVid] = useState<null | { at: number | null; free?: boolean }>(null);
  const clips = useClips(race.id, ev.rows.filter(r => r.fin !== null).length + ev.free.length);
  const vbtn = (ms: number | null) => clipFor(clips, ms) && <button type="button" class="btn small" title={t('cv.vid_t')} aria-label={t('cv.vid_t')} data-vid={ms} onClick={() => setVid({ at: ms })}>🎬</button>;
  const freeAt = async (ms: number) => { const res = await run([{ type: 'finish', at_raw: ms, data: { no: '' } }]); if (res) setVid(null); };
  const byId = Object.fromEntries(ev.rows.map(r => [r.id, r]));
  const started = ev.waves.some(w => w.start !== null);
  const can = !ev.closed;
  const allDone = started && ev.rows.every(r => r.state === 'done' || r.cancelled);
  const run = async (list: Push[], msg?: string) => {
    try { const res = await push(race, ev, list); if (msg) toast(msg); else if (res[0]?.msg) toast(res[0].msg); onChanged(); return res; } catch (e) { toastErr(e); return null; }
  };
  const finish = async (no: string) => {
    const res = await run([{ type: 'finish', data: { no, sets: [] } }]);
    if (!res) return;
    const o = res[0];
    if (o.kind === 'finish' && o.entrant) setLastId(o.entrant);
    if (o.kind === 'free' && o.choose && o.choose.length > 1 && o.free) setDlg({ k: 'choose', free: o.free, choose: o.choose });
    if (noRef.current) { noRef.current.value = ''; noRef.current.focus(); }
  };
  const last = lastId ? byId[lastId] : [...ev.rows].filter(r => r.fin !== null && !r.status).sort((a, b) => b.fin! - a.fin!)[0];
  const waveClock = (w: Ev['waves'][number]) => {
    const rs = ev.rows.filter(r => r.wave === w.wave);
    if (w.start === null) return null;
    if (!ev.closed && rs.some(r => r.state === 'course')) return <span class="lc-clock">{fmt(now - w.start)}</span>;
    const fins = rs.map(r => r.fin).filter((x): x is number => x !== null);
    return <span class="lc-clock stopped">{fins.length ? fmt(Math.max(...fins) - w.start) : '–'}</span>;
  };
  const words = q.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').split(/\s+/).filter(Boolean);
  const list = ev.rows.filter(r => (filt === 'all' || r.state === filt) && (!words.length || words.every(w =>
    `${r.bib ?? ''} ${r.first} ${r.last} ${r.club ?? ''}`.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').includes(w))));
  const cats = [...new Map(ev.rows.map(r => [r.cat, r.cat_name])).entries()];
  const closeRace = async () => {
    const c = ev.rows.filter(r => r.state === 'course').length, w = ev.rows.filter(r => r.state === 'wait' && !r.cancelled).length;
    if (await ask(c || w ? t('lc.close_q', { c, w }) : t('lc.close_ok'))) run([{ type: 'close' }]);
  };
  return (
    <div class="stack" id={'lc-' + ev.code}>
      <div class="row"><h3 class="display-xs grow" style={{ margin: 0 }}>{t('lc.waves')}</h3>
        {ev.closed ? <><span class="badge good">{t('lc.closed')}</span><Button size="small" onClick={async () => { if (await ask(t('lc.reopen_q'))) run([{ type: 'reopen' }]); }} id="lc-reopen">{t('lc.reopen')}</Button></>
          : started && <Button size="small" variant={allDone ? 'primary' : undefined} onClick={closeRace} id="lc-close">{t('lc.close')}</Button>}</div>
      {allDone && !ev.closed && <div class="banner good small">{t('lc.all_done')}</div>}
      {clips && clips.clips.length > 0 && <div class="row"><Button size="small" onClick={() => setVid({ at: null })} id="lc-videos">{t('cv.open_all', { n: clips.clips.length })}</Button></div>}
      {can && started && <LooseCard list={clips} onVideo={ms => setVid({ at: ms, free: true })} onFree={freeAt} />}
      <div class="lc-waves">{ev.waves.map(w => (
        <div class={'lc-wave' + (w.start !== null ? ' on' : '')} data-wave={w.wave}>
          <div class="row"><b>{t('lc.wave', { w: w.wave })}</b><span class="grow" />{waveClock(w)}</div>
          <div class="small muted">{w.cats.join(', ')}</div>
          <div class="small">{t('lc.n', { n: w.count })}{w.start !== null ? ' · ' + t('lc.on', { c: w.course, d: ev.rows.filter(r => r.wave === w.wave && r.state === 'done').length }) : ''}</div>
          {w.start !== null && <div class="small muted">{t('lc.start_at', { t: clock(w.start) })}</div>}
          {can && <div class="row" style={{ marginTop: '6px' }}>{w.start === null
            ? <Button variant="primary" onClick={async () => { if (await ask(t('lc.start_q', { w: w.wave }))) run([{ type: 'start', data: { wave: w.wave } }], t('lc.started', { w: w.wave })); }} data-start={w.wave}>{t('lc.start')}</Button>
            : <><Button size="small" onClick={() => setDlg({ k: 'sedit', wave: w.wave })} data-sedit={w.wave}>{t('lc.sedit')}</Button>
              <Button size="small" variant="danger" onClick={async () => { if (await ask(t('lc.scancel_q', { w: w.wave }), { danger: true })) run([{ type: 'start_cancel', data: { wave: w.wave } }]); }} data-scancel={w.wave}>{t('lc.scancel')}</Button></>}</div>}
        </div>))}</div>
      {can && started && <div class="card lc-fin">
        <form class="row" autocomplete="off" onSubmit={e => { e.preventDefault(); finish(noRef.current?.value.trim() ?? ''); }} id="lc-finform">
          <input ref={noRef} type="text" inputMode="numeric" pattern="[0-9]*" maxLength={4} placeholder={t('lc.no')} id="lc-no" class="lc-no" aria-label={t('lc.no')} />
          <Button type="submit" variant="primary" id="lc-finbtn">{t('lc.fin')}</Button>
          <Button onClick={() => finish('')} title={t('lc.blank_t')} id="lc-blank">{t('lc.blank')}</Button>
          <span class="grow" />
          {last && last.fin !== null && <div class="lc-last" id="lc-last"><span class="muted small">{t('lc.last')}</span>
            <div><Racer bib={last.bib} color={last.color} first={last.first} last={last.last} /> · <b class="mono">{fmt(last.net)}</b>{last.pen ? <small> +{last.pen} s</small> : ''}</div>
            <div class="row"><button type="button" class="btn small" title={t('lc.undo')} aria-label={t('lc.undo')} id="lc-undo"
              onClick={async () => { if (await ask(t('lc.undo_q', { n: nm(last) }))) run([{ type: 'time', entrant_id: last.id, data: { ms: null } }]); }}>↶</button>
              <button type="button" class="btn small" title={t('lc.swap')} aria-label={t('lc.swap')} onClick={() => setDlg({ k: 'swap', id: last.id })}>⇄</button>
              <button type="button" class="btn small" title={t('lc.pen')} aria-label={t('lc.pen')} onClick={() => setDlg({ k: 'row', id: last.id, pen: true })}>⚠</button></div></div>}
        </form>
        {ev.free.length > 0 && <div class="lc-free" id="lc-free"><b class="small">{t('lc.free')}</b> {ev.free.map(f => <span class="lc-chip" data-free={clock(f.at)}>{clock(f.at)}{f.hint ? <span class="muted"> (č. {f.hint}?)</span> : ''}{vbtn(f.at)}
          <Button size="small" onClick={() => setDlg({ k: 'assign', free: f.id })}>{t('lc.assign')}</Button>
          <button type="button" class="btn small danger" title={t('lc.del')} aria-label={t('lc.del')} onClick={async () => { if (await ask(t('lc.del_q', { t: clock(f.at) }), { danger: true })) run([{ type: 'free_delete', data: { free: f.id } }]); }}>✕</button></span>)}</div>}
      </div>}
      <div class="row">
        <div class="seg" role="group">{(['all', 'course', 'done'] as const).map(f => <button type="button" class={filt === f ? 'on' : ''} aria-pressed={filt === f} onClick={() => setFilt(f)} data-lcf={f}>{t('lc.f_' + f)}</button>)}</div>
        <input type="search" placeholder={t('lc.q')} value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} style={{ maxWidth: '220px' }} aria-label={t('lc.q')} />
      </div>
      {!list.length ? <p class="muted small">{t('lc.none')}</p> : cats.map(([cid, cname]) => {
        const rs = list.filter(r => r.cat === cid).sort((a, b) => a.gpos - b.gpos);
        if (!rs.length) return null;
        return <div class="resgrp"><h3 class="grphead">{cname}</h3>
          <div class="tablewrap"><table class="table lc-t">
            <thead><tr><th class="num">{t('lc.rank')}</th><th>{t('lc.who')}</th><th class="hide-s">{t('lc.wstart')}</th><th class="num">{t('lc.net')}</th><th class="num">{t('lc.result')}</th><th class="num hide-s">{t('lc.gap')}</th><th>{t('lc.st')}</th><th /></tr></thead>
            <tbody>{rs.map(r => <tr class={r.state === 'done' ? '' : 'lc-dim'} data-lc={r.bib ?? ''}>
              <td class="num mono"><b>{r.rank ? r.rank + '.' : ''}</b></td>
              <td><Racer id={ev.kind === 'relay' ? null : r.id} bib={r.bib} color={r.color} first={r.first} last={r.last} club={r.club} /></td>
              <td class="small hide-s">v{r.wave}{r.start !== null ? ' · ' + clock(r.start) : ''}</td>
              <td class="num mono nowrap">{r.net !== null ? fmt(r.net) : r.state === 'course' && r.start !== null ? <span class="muted">{fmt(now - r.start)}</span> : ''}</td>
              <td class="num mono nowrap"><b>{r.result !== null && !r.status ? fmt(r.result) : ''}</b>{r.pen ? <small> +{r.pen} s</small> : ''}</td>
              <td class="num mono small hide-s">{r.gap ? '+' + fmt(r.gap) : ''}</td>
              <td>{r.status ? <ResStatus s={r.status} /> : r.state === 'course' ? <span class="small muted">{t('lc.course')}</span> : r.state === 'wait' ? <span class="small muted">{t('lc.wait')}</span> : ''}</td>
              <td class="num nowrap">{can && r.state === 'course' && <button type="button" class="btn small" title={t('lc.fin_row')} aria-label={t('lc.fin_row')} data-fk={r.bib ?? ''}
                onClick={async () => { const res = await run([{ type: 'finish', entrant_id: r.id, data: {} }]); if (res) setLastId(r.id); }}>🏁</button>}
                {vbtn(r.fin)}
                <Button size="small" onClick={() => setDlg({ k: 'row', id: r.id })} data-row={r.bib ?? ''}>{t('lc.edit')}</Button></td>
            </tr>)}</tbody></table></div></div>;
      })}
      {dlg?.k === 'row' && byId[dlg.id!] && <RowSheet race={race} ev={ev} r={byId[dlg.id!]} penFocus={dlg.pen} onSwap={() => setDlg({ k: 'swap', id: dlg.id })} onClose={() => setDlg(null)} onDone={() => { setDlg(null); onChanged(); }} />}
      {dlg?.k === 'swap' && byId[dlg.id!] && <SwapSheet race={race} ev={ev} a={byId[dlg.id!]} onClose={() => setDlg(null)} onDone={() => { setDlg(null); onChanged(); }} />}
      {dlg?.k === 'assign' && <AssignSheet race={race} ev={ev} free={dlg.free!} onClose={() => setDlg(null)} onDone={() => { setDlg(null); onChanged(); }}
        onChoose={(free, choose) => setDlg({ k: 'choose', free, choose })} />}
      {dlg?.k === 'choose' && <Sheet title={t('lc.choose')} onClose={() => setDlg(null)} actions={<Button onClick={() => setDlg(null)}>{t('lc.later')}</Button>}>
        <p class="small muted">{t('lc.choose_h')}</p>
        <div class="stack" id="lc-choose">{dlg.choose!.map(id => byId[id] && <button type="button" class="btn lc-pick" onClick={async () => { setDlg(null); await run([{ type: 'assign', entrant_id: id, data: { free: dlg.free } }]); setLastId(id); }}>
          <Racer bib={byId[id].bib} color={byId[id].color} first={byId[id].first} last={byId[id].last} club={byId[id].cat_name} /></button>)}</div></Sheet>}
      {vid && <VideosSheet race={race} at={vid.at} filter={vid.at == null ? (ev.kind === 'relay' ? 'R' : 'L') : undefined} use={{ at: vid.at, free: can && started && vid.free ? freeAt : undefined }} onClose={() => setVid(null)} />}
      {dlg?.k === 'sedit' && <StartEditSheet race={race} ev={ev} wave={dlg.wave!} onClose={() => setDlg(null)} onDone={() => { setDlg(null); onChanged(); }} />}
    </div>
  );
}

function StartEditSheet({ race, ev, wave, onClose, onDone }: { race: Race; ev: Ev; wave: number; onClose: () => void; onDone: () => void }) {
  const w = ev.waves.find(x => x.wave === wave)!;
  const [v, setV] = useState(clock(w.start));
  const [err, setErr] = useState('');
  const save = async () => {
    const m = /^(\d{1,2}):(\d{2})(?::(\d{2}))?$/.exec(v.trim());
    if (!m) { setErr(t('lc.bad_time')); return; }
    const d = new Date(w.start!); d.setHours(+m[1], +m[2], +(m[3] ?? 0), 0);
    if (d.getTime() > Date.now() + 5000) { setErr(t('lc.future')); return; }
    try { await push(race, ev, [{ type: 'start_edit', data: { wave, at: d.getTime() } }]); onDone(); } catch (e) { setErr((e as Error).message); }
  };
  return <Sheet title={t('lc.sedit_t', { w: wave })} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" onClick={save} id="lc-sedit-ok">{t('save')}</Button></>}>
    <label class="field" for="lc-sedit"><span>{t('lc.sedit_l')}</span><input id="lc-sedit" value={v} onInput={e => setV((e.target as HTMLInputElement).value)} maxLength={8} /></label>
    <p class="small muted">{t('lc.sedit_h')}</p>{err && <p class="err small">{err}</p>}</Sheet>;
}

function RowSheet({ race, ev, r, penFocus, onSwap, onClose, onDone }: { race: Race; ev: Ev; r: Row; penFocus?: boolean; onSwap: () => void; onClose: () => void; onDone: () => void }) {
  const [tv, setTv] = useState(fmt(r.net, true));
  const [st, setSt] = useState<string>(r.status);
  const [pen, setPen] = useState('');
  const [why, setWhy] = useState(r.reason);
  const [err, setErr] = useState('');
  const penRef = useRef<HTMLInputElement>(null);
  useEffect(() => { if (penFocus) penRef.current?.focus(); }, []);
  const go = async (list: Push[]) => { try { await push(race, ev, list); onDone(); } catch (e) { setErr((e as Error).message); } };
  const save = () => {
    const list: Push[] = [];
    if (r.start !== null && tv.trim() !== fmt(r.net, true)) {
      const ms = tv.trim() === '' ? null : parseT(tv);
      if (tv.trim() !== '' && ms === null) { setErr(t('lc.bad_time')); return; }
      list.push({ type: 'time', entrant_id: r.id, data: { ms } });
    }
    if (st !== r.status) list.push({ type: 'status', entrant_id: r.id, data: { status: st } });
    if (!list.length) { onClose(); return; }
    go(list);
  };
  const peers = ev.rows.filter(x => x.cat === r.cat && x.result !== null && !x.status && x.id !== r.id);
  const p = parsePen(pen);
  const preview = p !== null && r.net !== null ? `${fmt(r.net + p * 1000)} → ${1 + peers.filter(x => x.result! < (r.net! + p * 1000) * r.factor - 1).length}.` : '';
  return <Sheet title={nm(r)} onClose={onClose} wide actions={<>{r.fin !== null && !r.status && <Button size="small" onClick={onSwap}>⇄ {t('lc.swap')}</Button>}<span class="grow" />
    <Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" onClick={save} id="lc-row-save">{t('lc.save')}</Button></>}>
    <div class="stack" id="lc-row">
      <p class="small muted" style={{ margin: 0 }}>{r.cat_name} · {t('lc.wave', { w: r.wave })}{r.start !== null ? ' · ' + t('lc.start_at', { t: clock(r.start) }) : ''}{r.fin !== null ? ' · ' + t('lc.fin_at', { t: clock(r.fin) }) : ''}{r.rank ? ' · ' + r.rank + '.' : ''}</p>
      <div class="grid2">
        <label class="field" for="lc-rt"><span>{t('lc.row_t')}</span><input id="lc-rt" value={tv} placeholder="h:mm:ss" disabled={r.start === null} onInput={e => setTv((e.target as HTMLInputElement).value)} /><small class="muted">{t('lc.row_h')}</small></label>
        <div class="field"><span>{t('lc.status')}</span><div class="seg" id="lc-st">{ST.map(x => <button type="button" class={st === x ? 'on' : ''} aria-pressed={st === x} onClick={() => setSt(x)} data-v={x}>{x || t('lc.none_st')}</button>)}</div></div>
      </div>
      <div class="field"><span>{t('lc.pen_cur', { p: r.pen ? '+' + r.pen + ' s' + (r.reason ? ' – ' + r.reason : '') : t('lc.pen_none') })}</span>
        <div class="row wrap">{[10, 30, 60, 120].map(s => <Button size="small" onClick={() => go([{ type: 'penalty', entrant_id: r.id, data: { sec: s, add: true, reason: why } }])} data-padd={s}>+{s >= 60 ? s / 60 + ' min' : s + ' s'}</Button>)}
          <input ref={penRef} value={pen} onInput={e => setPen((e.target as HTMLInputElement).value)} placeholder={t('lc.pen_ph')} style={{ maxWidth: '170px' }} aria-label={t('lc.pen')} id="lc-pen" />
          <input value={why} onInput={e => setWhy((e.target as HTMLInputElement).value)} placeholder={t('lc.why')} style={{ maxWidth: '200px' }} aria-label={t('lc.why')} />
          <Button size="small" onClick={() => { if (p === null) { setErr(t('lc.bad_pen')); return; } go([{ type: 'penalty', entrant_id: r.id, data: { sec: p, reason: why } }]); }} id="lc-pset">{t('lc.pen_set')}</Button>
          {r.pen > 0 && <Button size="small" onClick={() => go([{ type: 'penalty', entrant_id: r.id, data: { sec: 0, reason: '' } }])}>{t('lc.none_st')}</Button>}</div>
        {preview && <small class="muted">{preview}</small>}</div>
      {err && <p class="err small">{err}</p>}
    </div></Sheet>;
}

function SwapSheet({ race, ev, a, onClose, onDone }: { race: Race; ev: Ev; a: Row; onClose: () => void; onDone: () => void }) {
  const [q, setQ] = useState('');
  const others = ev.rows.filter(r => r.id !== a.id && !r.status && (r.fin !== null || r.state === 'course'));
  const near = others.filter(r => r.fin !== null).sort((x, y) => Math.abs(x.fin! - a.fin!) - Math.abs(y.fin! - a.fin!)).slice(0, 6);
  const n = (s: string) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const list = q.trim() ? others.filter(r => n(`${r.bib ?? ''} ${r.first} ${r.last}`).includes(n(q.trim()))).slice(0, 12) : near;
  const go = async (b: Row) => { try { await push(race, ev, [{ type: 'swap', data: { a: a.id, b: b.id } }]); onDone(); } catch (e) { toastErr(e); } };
  return <Sheet title={t('lc.swap_t', { n: nm(a) })} onClose={onClose} actions={<Button onClick={onClose}>{t('cancel')}</Button>}>
    <p class="small muted">{t('lc.swap_h')}</p>
    <input type="search" value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} placeholder={t('lc.swap_q')} aria-label={t('lc.swap_q')} />
    <div class="stack" id="lc-swap" style={{ marginTop: '8px' }}>{list.map(r => <button type="button" class="btn lc-pick" onClick={() => go(r)}>
      <Racer bib={r.bib} color={r.color} first={r.first} last={r.last} club={r.fin !== null ? t('lc.fin_at', { t: clock(r.fin) }) + ' · ' + fmt(r.net) : t('lc.course')} /></button>)}</div>
  </Sheet>;
}

function AssignSheet({ race, ev, free, onClose, onDone, onChoose }: { race: Race; ev: Ev; free: string; onClose: () => void; onDone: () => void; onChoose: (free: string, ids: string[]) => void }) {
  const f = ev.free.find(x => x.id === free);
  const [no, setNo] = useState(f?.hint ? String(f.hint) : '');
  const [err, setErr] = useState('');
  if (!f) return null;
  const course = ev.rows.filter(r => r.state === 'course' && r.start !== null && r.start <= f.at).sort((a, b) => (a.bib ?? 9999) - (b.bib ?? 9999));
  const go = async (id: string) => { try { await push(race, ev, [{ type: 'assign', entrant_id: id, data: { free } }]); onDone(); } catch (e) { setErr((e as Error).message); } };
  const byNo = () => {
    const hit = course.filter(r => String(r.bib) === no.trim());
    if (!hit.length) { setErr(t('ze.bad_bib', { n: no })); return; }
    if (hit.length > 1) { onChoose(free, hit.map(r => r.id)); return; }
    go(hit[0].id);
  };
  return <Sheet title={t('lc.assign_t', { t: clock(f.at) })} onClose={onClose} wide actions={<Button onClick={onClose}>{t('cancel')}</Button>}>
    <form class="row" onSubmit={e => { e.preventDefault(); byNo(); }} id="lc-asform"><input value={no} onInput={e => setNo((e.target as HTMLInputElement).value)} inputMode="numeric" placeholder={t('lc.no')} style={{ maxWidth: '120px' }} id="lc-asno" aria-label={t('lc.no')} />
      <Button type="submit" variant="primary">{t('lc.assign')}</Button></form>
    <p class="small muted">{t('lc.assign_h')}</p>
    <div class="lc-tiles">{course.length ? course.map(r => <button type="button" class="lc-tile" style={{ borderLeftColor: r.color }} onClick={() => go(r.id)}><b>{r.bib ?? '–'}</b> {r.last}<small class="muted">{r.first}</small></button>)
      : <span class="muted">{t('lc.nobody')}</span>}</div>
    {err && <p class="err small">{err}</p>}
  </Sheet>;
}
