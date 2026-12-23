import { useEffect, useMemo, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { inkOn } from '../shared/color';
import { addTexts, t } from '../shared/i18n';
import { Button, Check, Field, Sheet, toast, toastErr, ask } from '../shared/ui';
import { fmtMs } from './heats';
import type { Race } from './races';
import { LdControl } from './ldcontrol';

/** Záložka Štafeta: nastavení (velikost týmu, muži / ženy, startovné), týmy se členy po úsecích, zaplaceno, výsledky. Měří se v časomíře. */
type St = Ret<'relayState'>;
type Team = St['teams'][number];
type Entry = Ret<'entriesList'>[number];
const norm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

function Bib({ n, color }: { n: number | null; color: string }) {
  return <span class="bib" style={{ background: color, color: inkOn(color) }}>{n ?? '–'}</span>;
}

export function RelayTab({ race }: { race: Race }) {
  const [st, setSt] = useState<St | null>(null);
  const [entries, setEntries] = useState<Entry[]>([]);
  const [edit, setEdit] = useState<Team | 'new' | null>(null);
  const load = () => call('relayState', { race_id: race.id }).then(setSt).catch(toastErr);
  useEffect(() => { load(); call('entriesList', { race_id: race.id }).then(setEntries).catch(() => {}); }, [race.id]);
  if (!st) return null;
  const res = Object.fromEntries(st.results.map(r => [r.id, r]));
  const teams = [...st.teams].sort((a, b) => (res[a.id]?.rank ?? 999) - (res[b.id]?.rank ?? 999));
  const paid = async (tm: Team, v: boolean) => { try { await call('teamPaid', { race_id: race.id, id: tm.id, paid: v }); load(); } catch (e) { toastErr(e); } };
  const del = async (tm: Team) => {
    if (!await ask(t('rl.del_q', { n: tm.name }), { danger: true })) return;
    try { await call('teamDelete', { race_id: race.id, id: tm.id }); toast(t('rl.deleted')); load(); } catch (e) { toastErr(e); }
  };
  const fee = st.cfg.fee;
  return (
    <div class="stack" id="relay">
      <CfgCard race={race} st={st} onSaved={load} />
      <div class="card stack">
        <div class="row"><h2 class="grow" style={{ margin: 0 }}>{t('rl.teams')} ({st.teams.length})</h2>
          {fee > 0 && <span class="small muted">{t('rl.fees', { s: fee * st.teams.length, u: fee * st.teams.filter(x => !x.paid).length })}</span>}
          <Button variant="primary" onClick={() => setEdit('new')} id="rl-add">+ {t('rl.add')}</Button></div>
        {!st.teams.length && <p class="muted">{t('rl.none')}</p>}
        {teams.length > 0 && <div class="tablewrap"><table class="table" id="rl-teams">
          <thead><tr><th class="num">#</th><th>{t('hz.bib')}</th><th>{t('rl.team')}</th><th>{t('rl.members')}</th><th class="num">{t('hz.time')}</th><th>{t('rl.paid')}</th><th /></tr></thead>
          <tbody>{teams.map(tm => { const r = res[tm.id]; return (
            <tr data-team={tm.name}>
              <td class="num">{r?.rank ?? (r?.status || '')}</td>
              <td><Bib n={tm.bib} color={tm.color} /></td>
              <td><b>{tm.name}</b></td>
              <td class="small">{tm.members.map(m => `${m.leg}. ${m.last} ${m.first}${m.kid ? ' (' + t('rl.kid') + ')' : ''}`).join(' · ')}</td>
              <td class="num">{r?.result != null ? fmtMs(r.result) : r?.state === 'course' ? t('tm.on_course') : ''}{r && r.pen > 0 ? <small class="muted"> (+{r.pen} s)</small> : ''}</td>
              <td><Check label="" checked={tm.paid} onChange={v => paid(tm, v)} name={'paid_' + tm.id} /></td>
              <td class="nowrap"><Button size="small" onClick={() => setEdit(tm)}>{t('rl.edit')}</Button> <Button size="small" variant="danger" onClick={() => del(tm)}>✕</Button></td>
            </tr>); })}</tbody></table></div>}
        <p class="small muted" style={{ margin: 0 }}>{t('rl.timing_hint')}</p>
      </div>
      {st.teams.length > 0 && <RelayTiming race={race} onChanged={load} />}
      {edit && <TeamSheet race={race} st={st} team={edit === 'new' ? null : edit} entries={entries} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); load(); }} />}
    </div>
  );
}

/** Měření štafety v administraci (2.8.23, jako long distance 2.8.20): start, cíl číslem týmu, časy bez čísla, úpravy, ukončení – i bez telefonu. */
type TEv = Ret<'timingState'>['events'][number];
function RelayTiming({ race, onChanged }: { race: Race; onChanged: () => void }) {
  const [ev, setEv] = useState<TEv | null>(null);
  const loadT = () => call('timingState', { race_id: race.id }).then(s => setEv(s.events.find(e => e.kind === 'relay') ?? null)).catch(() => {});
  useEffect(() => {
    loadT();
    const iv = window.setInterval(() => { if (document.visibilityState === 'visible') loadT(); }, 5000);
    return () => window.clearInterval(iv);
  }, [race.id]);
  if (!ev) return null;
  return (
    <div class="card stack" id="rl-timing">
      <h2 style={{ margin: 0 }}>⏱ {t('rl.timing')}</h2>
      <p class="small muted" style={{ margin: 0 }}>{t('rl.timing_admin')}</p>
      <LdControl race={race} ev={ev} onChanged={() => { loadT(); onChanged(); }} />
    </div>
  );
}

function CfgCard({ race, st, onSaved }: { race: Race; st: St; onSaved: () => void }) {
  const [f, setF] = useState({ size: String(st.cfg.size), max_m: String(st.cfg.max_m), max_f: String(st.cfg.max_f), fee: String(st.cfg.fee || ''), info: st.cfg.info });
  const [open, setOpen] = useState(!st.teams.length);
  const set = (k: keyof typeof f) => (v: string) => setF({ ...f, [k]: v });
  const save = async () => {
    try {
      await call('relayCfgSave', { race_id: race.id, size: parseInt(f.size) || 4, max_m: parseInt(f.max_m) || 0, max_f: parseInt(f.max_f) || 0, fee: parseInt(f.fee) || 0, info: f.info });
      toast(t('saved')); onSaved();
    } catch (e) { toastErr(e); }
  };
  return (
    <div class="card stack">
      <div class="row"><b class="grow">{t('rl.rules', { n: st.cfg.size, m: st.cfg.max_m, f: st.cfg.max_f })}</b><Button onClick={() => setOpen(!open)} id="rl-cfg-toggle">⚙ {t('sch.settings')}</Button></div>
      {open && <div class="stack" id="rl-cfg">
        <div class="grid3">
          <Field label={t('rl.size')} name="size" value={f.size} onInput={set('size')} inputMode="numeric" />
          <Field label={t('rl.max_m')} name="max_m" value={f.max_m} onInput={set('max_m')} inputMode="numeric" />
          <Field label={t('rl.max_f')} name="max_f" value={f.max_f} onInput={set('max_f')} inputMode="numeric" />
          <Field label={t('rl.fee')} name="fee" value={f.fee} onInput={set('fee')} inputMode="numeric" />
        </div>
        <Field label={t('rl.info')} name="info" value={f.info} onInput={set('info')} />
        <p class="small muted" style={{ margin: 0 }}>{t('rl.kid_hint')}</p>
        <div class="actions"><Button variant="primary" onClick={save} id="rl-cfg-save">{t('save')}</Button></div>
      </div>}
    </div>
  );
}

function TeamSheet({ race, st, team, entries, onClose, onSaved }: { race: Race; st: St; team: Team | null; entries: Entry[]; onClose: () => void; onSaved: () => void }) {
  const [name, setName] = useState(team?.name ?? '');
  const [members, setMembers] = useState<string[]>(team?.members.map(m => m.id) ?? []);
  const [q, setQ] = useState('');
  const [busy, setBusy] = useState(false);
  const by = useMemo(() => Object.fromEntries(entries.map(e => [e.id, e])), [entries]);
  const inOther = useMemo(() => { const s = new Map<string, string>(); for (const tm of st.teams) if (tm.id !== team?.id) for (const m of tm.members) s.set(m.id, tm.name); return s; }, [st, team]);
  const found = q.trim().length < 1 ? [] : entries.filter(e => e.status !== 'cancelled' && !members.includes(e.id)
    && norm(`${e.bib ?? ''} ${e.person.last_name} ${e.person.first_name} ${e.person.club ?? ''}`).includes(norm(q.trim()))).slice(0, 8);
  const mv = (i: number, d: number) => { const m = [...members]; const j = i + d; if (j < 0 || j >= m.length) return; [m[i], m[j]] = [m[j], m[i]]; setMembers(m); };
  const save = async () => {
    setBusy(true);
    try { await call('teamSave', { race_id: race.id, id: team?.id ?? null, name, members }); toast(t('saved')); onSaved(); } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  const label = (id: string) => { const e = by[id]; return e ? `${e.bib ?? '–'} · ${e.person.last_name} ${e.person.first_name}` : id; };
  return (
    <Sheet title={team ? t('rl.edit_title', { n: team.name }) : t('rl.add')} onClose={onClose} wide
      actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" busy={busy} onClick={save} id="rl-save">{t('save')}</Button></>}>
      <div class="stack" id="rl-team">
        <Field label={t('rl.team_name')} name="team_name" value={name} onInput={setName} />
        <b class="small">{t('rl.legs', { n: members.length, s: st.cfg.size })}</b>
        <div class="stack" id="rl-legs">{members.map((id, i) => (
          <div class="row" data-leg={i + 1}><span class="grow">{i + 1}. {label(id)}{i === members.length - 1 ? ' · ' + t('rl.finisher') : ''}</span>
            <Button size="small" onClick={() => mv(i, -1)} disabled={i === 0}>↑</Button><Button size="small" onClick={() => mv(i, 1)} disabled={i === members.length - 1}>↓</Button>
            <Button size="small" variant="danger" onClick={() => setMembers(members.filter(x => x !== id))}>✕</Button></div>))}</div>
        {members.length < st.cfg.size && <>
          <label class="field"><span>{t('rl.find')}</span><input type="search" name="find" value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} placeholder={t('rl.find_ph')} /></label>
          <div class="suggest" id="rl-found">{found.map(e => (
            <button type="button" onClick={() => { setMembers([...members, e.id]); setQ(''); }} data-pick={e.bib ?? ''}>
              {e.bib ?? '–'} · {e.person.last_name} {e.person.first_name} <span class="muted small">{e.person.gender} · {e.person.birth_year ?? '—'} · {e.person.club ?? ''}{inOther.has(e.id) ? ' · ' + t('rl.in_team', { t: inOther.get(e.id)! }) : ''}</span></button>))}</div>
        </>}
      </div>
    </Sheet>
  );
}

addTexts({
  'race.relay': 'Štafeta', 'rl.teams': 'Týmy', 'rl.add': 'Nový tým', 'rl.none': 'Zatím žádný tým.', 'rl.team': 'Tým', 'rl.members': 'Členové (úseky)', 'rl.paid': 'Zaplaceno',
  'rl.edit': 'Upravit', 'rl.del_q': 'Smazat tým {n}?', 'rl.deleted': 'Tým smazán.', 'rl.fees': 'startovné {s} Kč, nezaplaceno {u} Kč', 'rl.kid': 'dítě',
  'rl.timing': 'Měření', 'rl.timing_admin': 'Start, cíl a výsledky přímo tady (i bez telefonu) – číslo týmu + Enter zapíše dojezd; souběžně lze měřit i v mobilní časomíře.',
  'rl.timing_hint': 'Štafeta se měří tady (Měření) nebo v časomíře jako long distance: hromadný start, cíl podle čísla člena na posledním úseku nebo klepnutím na tým.',
  'rl.rules': 'Tým: {n} členů, nejvýš {m} dospělí muži a {f} dospělé ženy', 'rl.size': 'Členů týmu', 'rl.max_m': 'Nejvýš dospělých mužů', 'rl.max_f': 'Nejvýš dospělých žen',
  'rl.fee': 'Startovné za tým (Kč)', 'rl.info': 'Popis trati', 'rl.kid_hint': 'Dítě (do 15 let v roce závodu) může nahradit kohokoli. Člen musí být přihlášený na závod; každý jen v jednom týmu.',
  'rl.edit_title': 'Tým {n}', 'rl.team_name': 'Název týmu', 'rl.legs': 'Úseky ({n} z {s})', 'rl.finisher': 'číslo týmu', 'rl.find': 'Přidat člena',
  'rl.find_ph': 'jméno, číslo nebo klub', 'rl.in_team': 'už v týmu {t}',
}, {
  'race.relay': 'Relay', 'rl.teams': 'Teams', 'rl.add': 'New team', 'rl.none': 'No team yet.', 'rl.team': 'Team', 'rl.members': 'Members (legs)', 'rl.paid': 'Paid',
  'rl.edit': 'Edit', 'rl.del_q': 'Delete team {n}?', 'rl.deleted': 'Team deleted.', 'rl.fees': 'fees {s} CZK, unpaid {u} CZK', 'rl.kid': 'child',
  'rl.timing': 'Timing', 'rl.timing_admin': 'Start, finish and results right here (no phone needed) – team number + Enter records a finish; the mobile timing app can time at the same time.',
  'rl.timing_hint': 'The relay is timed here (Timing) or in the timing app like long distance: mass start, finish by the number of the last-leg member or by tapping the team.',
  'rl.rules': 'Team: {n} members, at most {m} adult men and {f} adult women', 'rl.size': 'Team members', 'rl.max_m': 'Max adult men', 'rl.max_f': 'Max adult women',
  'rl.fee': 'Fee per team (CZK)', 'rl.info': 'Course description', 'rl.kid_hint': 'A child (15 or younger in the race year) can replace anyone. Members must be entered in the race, each in one team only.',
  'rl.edit_title': 'Team {n}', 'rl.team_name': 'Team name', 'rl.legs': 'Legs ({n} of {s})', 'rl.finisher': 'team number', 'rl.find': 'Add member',
  'rl.find_ph': 'name, number or club', 'rl.in_team': 'already in team {t}',
});
