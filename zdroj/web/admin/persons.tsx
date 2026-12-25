import { homeNat } from '../shared/home';
import { PageHead } from './shell';
import { useEffect, useRef, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { Flag } from '../shared/flag';
import { addTexts, lang, t } from '../shared/i18n';

addTexts({ 'pe.perm': 'Stálá startovní čísla', 'pe.perm_kids': 'Děti', 'pe.perm_open': 'Open', 'pe.perm_sport': 'Sport (i ParaSup)', 'pe.perm_col': 'Stálé č.',
  'pe.perm_hint': 'Číslo dostane v závodech s čísly federace automaticky; ostatním se nepřidělí. Děti a Open platí v sadě podle pohlaví.' },
  { 'pe.perm': 'Permanent start numbers', 'pe.perm_kids': 'Kids', 'pe.perm_open': 'Open', 'pe.perm_sport': 'Sport (also ParaSup)', 'pe.perm_col': 'Perm. no.',
  'pe.perm_hint': 'Assigned automatically in races using federation numbers; never given to anyone else. Kids and Open apply in the set of the athlete’s gender.' });
import { Badge, Button, Check, Field, fieldErrors, Select, Sheet, TextArea, toast, toastErr } from '../shared/ui';
import { fmtDate, go } from './races';
import { ClubSuggest, DupesPanel } from './dupes';

type PersonRow = Ret<'personsList'>['rows'][number];
type PersonFull = Ret<'personGet'>;
const fmtTs = (s: number) => new Date(s * 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ');

export function PersonsView({ sub, race }: { sub?: string; race?: string } = {}) {
  const tab = sub === 'dupes' ? 'dupes' : 'list';
  const [dn, setDn] = useState<number | null>(null);
  const [rev, setRev] = useState(0);   // 2.9.91: počet možných duplicit u záložky
  useEffect(() => { call('personDupes', { limit: 1 }).then(r => setDn(r.total)).catch(() => {}); }, []);
  const [q, setQ] = useState('');
  const [data, setData] = useState<Ret<'personsList'> | null>(null);
  const [open, setOpen] = useState<string | null>(null);
  const timer = useRef<number | undefined>(undefined);
  const load = (qq = q) => call('personsList', { q: qq, limit: 300 }).then(setData).catch(toastErr);
  useEffect(() => { load(''); }, []);
  const onQ = (v: string) => { setQ(v); clearTimeout(timer.current); timer.current = window.setTimeout(() => load(v), 250); };
  return (
    <div class="stack">
      <PageHead title={t('n.persons')} />
      <div class="seg" role="tablist" id="pz-tabs">
        <a role="tab" href="#persons" class={tab === 'list' ? 'on' : ''} aria-selected={tab === 'list'}>{t('du.tab_all')}</a>
        <a role="tab" href="#persons/dupes" class={tab === 'dupes' ? 'on' : ''} aria-selected={tab === 'dupes'} id="pz-dupes">{t('du.tab')}{dn ? <> <span class="badge warn">{dn}</span></> : null}</a></div>
      {tab === 'dupes' ? <DupesPanel key={rev} race={race} onOpen={setOpen} onCount={setDn} /> : <>
      <div class="toolbar"><label class="field grow"><span class="sr-only">{t('persons.search')}</span>
        <input type="search" placeholder={t('persons.search')} value={q} onInput={e => onQ((e.target as HTMLInputElement).value)} id="p-q" /></label></div>
      {data && <p class="muted small">{t('persons.total', { n: data.rows.length, t: data.total })}</p>}
      {data && data.rows.length > 0 && (
        <div class="card tablewrap"><table class="table" id="persons">
          <thead><tr><th>{t('en.name')}</th><th>{t('en.year')}</th><th>{t('f.nation')}</th><th>{t('en.club')}</th><th>{t('f.member_no')}</th><th class="hide-s">{t('pe.perm_col')}</th><th>{t('person.history')}</th></tr></thead>
          <tbody>{data.rows.map((p: PersonRow) => (
            <tr key={p.id} class="click" onClick={() => setOpen(p.id)}>
              <td><b>{p.last_name}</b> {p.first_name}{p.member && <> <Badge kind="info">{t('f.member')}</Badge></>}</td>
              <td class="small">{p.birth_year}</td><td class="small nowrap">{p.nation && <><Flag code={p.nation} /> {p.nation}</>}</td><td class="small">{p.club}</td><td class="small">{p.member_no}</td><td class="small hide-s nowrap">{p.perm}</td><td>{p.entries || ''}</td>
            </tr>))}</tbody>
        </table></div>
      )}
      </>}
      {open && <PersonSheet id={open} onClose={() => setOpen(null)} onChanged={() => { setOpen(null); load(); setRev(rev + 1); }} />}
    </div>
  );
}

function PersonSheet({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const [d, setD] = useState<PersonFull | null>(null);
  const [f, setF] = useState<Record<string, string | boolean>>({});
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [merge, setMerge] = useState(false);
  useEffect(() => {
    call('personGet', { id }).then(r => {
      setD(r);
      const p = r.person;
      setF({ first_name: p.first_name, last_name: p.last_name, gender: p.gender, birth_year: p.birth_year ? String(p.birth_year) : '', nation: p.nation, club: p.club ?? '',
        member_no: p.member_no ?? '', email: p.email ?? '', phone: p.phone ?? '', para_class: p.para_class ?? '', note: p.note ?? '',
        consent_gdpr: p.consent_gdpr, consent_publish: p.consent_publish, consent_photo: p.consent_photo, member: p.member,
        perm_kids: p.perm_kids != null ? String(p.perm_kids) : '', perm_open: p.perm_open != null ? String(p.perm_open) : '', perm_sport: p.perm_sport != null ? String(p.perm_sport) : '' });
    }).catch(toastErr);
  }, [id]);
  if (!d) return null;
  const s = (k: string) => (v: string) => setF({ ...f, [k]: v });
  const b = (k: string) => (v: boolean) => setF({ ...f, [k]: v });
  const str = (k: string) => String(f[k] ?? '');
  const save = async (e: Event) => {
    e.preventDefault(); setErrs({});
    try {
      await call('personSave', { id, first_name: str('first_name'), last_name: str('last_name'), gender: str('gender') as 'M' | 'F' | 'X',
        birth_year: str('birth_year') ? Number(str('birth_year')) : null, nation: str('nation'), club: str('club'), member_no: str('member_no'), email: str('email'),
        phone: str('phone'), para_class: str('para_class') as '', note: str('note'), consent_gdpr: !!f.consent_gdpr, consent_publish: !!f.consent_publish,
        consent_photo: !!f.consent_photo, member: !!f.member,
        perm_kids: str('perm_kids') ? Number(str('perm_kids')) : null, perm_open: str('perm_open') ? Number(str('perm_open')) : null, perm_sport: str('perm_sport') ? Number(str('perm_sport')) : null });
      toast(t('saved')); onChanged();
    } catch (er) { setErrs(fieldErrors(er)); toastErr(er); }
  };
  return (
    <Sheet title={`${t('person.edit')} · ${d.person.last_name} ${d.person.first_name}`} onClose={onClose} wide>
      <form class="stack" onSubmit={save} id="person-form">
        <div class="grid3">
          <Field label={t('f.first_name')} name="first_name" value={str('first_name')} onInput={s('first_name')} error={errs.first_name} required />
          <Field label={t('f.last_name')} name="last_name" value={str('last_name')} onInput={s('last_name')} error={errs.last_name} required />
          <Select label={t('f.gender')} name="gender" value={str('gender')} onInput={s('gender')} options={[['M', t('g.M')], ['F', t('g.F')], ['X', t('g.X')]]} />
        </div>
        <div class="grid3">
          <Field label={t('f.birth_year')} name="birth_year" type="number" value={str('birth_year')} onInput={s('birth_year')} error={errs.birth_year} />
          <Field label={t('f.nation')} name="nation" value={str('nation')} onInput={v => s('nation')(v.toUpperCase())} maxLength={3} />
          <Field label={t('f.member_no')} name="member_no" value={str('member_no')} onInput={s('member_no')} />
        </div>
        <div class="grid3">
          <Field label={t('f.club')} name="club" value={str('club')} onInput={s('club')} />
          <Field label={t('f.email')} name="email" type="email" value={str('email')} onInput={s('email')} error={errs.email} />
          <Field label={t('f.phone')} name="phone" type="tel" value={str('phone')} onInput={s('phone')} />
        </div>
        <div class="grid3">
          <Select label={t('f.para_class')} name="para_class" value={str('para_class')} onInput={s('para_class')} options={[['', '—'], ['PD1', 'PD1'], ['PD2', 'PD2'], ['PD3', 'PD3'], ['PD4', 'PD4']]} />
          <label class="field"><span>{t('f.member')}</span><Check label={t('yes')} checked={!!f.member} onChange={b('member')} /></label>
        </div>
        <fieldset class="field" id="perm-fld"><span>{t('pe.perm')}</span>
          <div class="grid3">{(['perm_kids', 'perm_open', 'perm_sport'] as const).map(k => <Field label={t('pe.' + k)} name={k} type="number" inputMode="numeric" value={str(k)} onInput={s(k)} error={errs[k]} />)}</div>
          <small class="hint">{t('pe.perm_hint')}</small></fieldset>
        <TextArea label={t('f.note')} name="note" value={str('note')} onInput={s('note')} rows={2} />
        <div class="stack" style={{ gap: '4px' }}>
          <Check label={t('f.consent_gdpr')} checked={!!f.consent_gdpr} onChange={b('consent_gdpr')} />
          <Check label={t('f.consent_publish')} checked={!!f.consent_publish} onChange={b('consent_publish')} />
          <Check label={t('f.consent_photo')} checked={!!f.consent_photo} onChange={b('consent_photo')} />
        </div>
        <div class="actions"><Button onClick={() => setMerge(true)} id="p-merge">{t('person.merge')}</Button><span class="grow" /><Button onClick={onClose}>{t('cancel')}</Button><Button type="submit" variant="primary">{t('save')}</Button></div>
      </form>
      {d.entries.length > 0 && <section class="stack"><h3>{t('person.history')}</h3>
        <table class="table small" id="p-entries"><tbody>{d.entries.map(e => (
          <tr class="click" onClick={() => go('race/' + e.race_id)}><td class="nowrap">{fmtDate(e.date_from)}</td><td>{e.race}</td><td>{e.category}</td><td>{e.events}</td><td>{e.status === 'cancelled' ? <Badge>{t('es.cancelled')}</Badge> : ''}</td></tr>
        ))}</tbody></table></section>}
      {d.memberships.length > 0 && <section class="stack"><h3>{t('person.memberships')}</h3>
        <table class="table small"><tbody>{d.memberships.map(m => <tr><td>{m.year}</td><td>{m.member_no}</td><td>{m.club}</td><td>{m.paid ? <Badge kind="good">✓</Badge> : ''}</td></tr>)}</tbody></table></section>}
      {d.consents.length > 0 && <section class="stack"><h3>{t('person.consents')}</h3>
        <table class="table small" id="p-consents"><tbody>{d.consents.map(c => (
          <tr><td class="nowrap">{fmtTs(c.created_at)}</td><td>{t('c.' + c.kind)}</td><td>{c.value ? t('yes') : t('no')}</td><td>{c.source}</td><td>{c.race ?? ''}</td><td>{c.actor}</td></tr>
        ))}</tbody></table></section>}
      {merge && <MergeSheet from={d.person} onClose={() => setMerge(false)} onDone={() => { setMerge(false); toast(t('person.merged')); onChanged(); }} />}
    </Sheet>
  );
}

function MergeSheet({ from, onClose, onDone }: { from: PersonFull['person']; onClose: () => void; onDone: () => void }) {
  const [q, setQ] = useState(from.last_name);
  const [rows, setRows] = useState<PersonRow[]>([]);
  const [into, setInto] = useState<PersonRow | null>(null);
  useEffect(() => { const h = setTimeout(() => { if (q.length >= 2) call('personsList', { q, limit: 20 }).then(r => setRows(r.rows.filter(x => x.id !== from.id))).catch(toastErr); }, 200); return () => clearTimeout(h); }, [q]);
  const go2 = async () => { try { await call('personMerge', { from: from.id, into: into!.id }); onDone(); } catch (e) { toastErr(e); } };
  return (
    <Sheet title={t('person.merge')} onClose={onClose}>
      <p class="small">{t('person.merge_into')}</p>
      <Field label={t('persons.search')} name="mq" value={q} onInput={setQ} />
      <div class="suggest">{rows.map(r => <button type="button" class={into?.id === r.id ? 'on' : ''} aria-pressed={into?.id === r.id} onClick={() => setInto(r)}>
        {r.last_name} {r.first_name} <span class="muted small">· {r.birth_year ?? '—'} · {r.club ?? ''} · {r.entries}</span>{into?.id === r.id ? ' ✓' : ''}</button>)}</div>
      <div class="actions"><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" disabled={!into} onClick={go2} id="p-merge-go">{t('person.merge_go')}</Button></div>
    </Sheet>
  );
}

type Club = Ret<'clubsList'>[number];

export function ClubsView() {
  const [rows, setRows] = useState<Club[]>([]);
  const [q, setQ] = useState('');
  const [edit, setEdit] = useState<Club | 'new' | null>(null);
  const [sel, setSel] = useState<Set<string>>(new Set());   // 2.9.91: hromadné sloučení vybraných klubů
  const [mg, setMg] = useState(false);
  const load = () => call('clubsList').then(r => { setRows(r); setSel(new Set()); }).catch(toastErr);
  useEffect(() => { load(); }, []);
  const n = (s: string) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const list = rows.filter(c => !q || n(c.name + ' ' + c.aliases.join(' ')).includes(n(q)));
  return (
    <div class="stack">
      <PageHead title={t('n.clubs')}><Button variant="primary" onClick={() => setEdit('new')} id="club-add">{t('clubs.new')}</Button></PageHead>
      <ClubSuggest onChanged={load} />
      <div class="toolbar"><label class="field grow"><input type="search" placeholder={t('persons.search')} value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} id="c-q" /></label>
        <Button disabled={sel.size < 2} onClick={() => setMg(true)} id="club-msel">{t('cs.sel', { n: sel.size })}</Button></div>
      <div class="card tablewrap"><table class="table" id="clubs">
        <thead><tr><th /><th>{t('f.club')}</th><th>{t('f.country')}</th><th>{t('club.persons')}</th><th>{t('f.aliases')}</th></tr></thead>
        <tbody>{list.map(c => (
          <tr key={c.id} class="click" onClick={() => setEdit(c)}><td onClick={e => e.stopPropagation()}><input type="checkbox" aria-label={c.name} checked={sel.has(c.id)}
            onChange={() => { const x = new Set(sel); if (x.has(c.id)) x.delete(c.id); else x.add(c.id); setSel(x); }} /></td><td><b>{c.name}</b>{c.short && <span class="muted small"> · {c.short}</span>}</td><td class="small nowrap">{c.country && <><Flag code={c.country} /> {c.country}</>}</td><td>{c.persons}</td><td class="small muted">{c.aliases.join(', ')}</td></tr>
        ))}</tbody>
      </table></div>
      {mg && <MergeClubsSheet clubs={rows.filter(c => sel.has(c.id))} onClose={() => setMg(false)} onDone={() => { setMg(false); load(); }} />}
      {edit && <ClubSheet club={edit === 'new' ? null : edit} all={rows} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); load(); }} />}
    </div>
  );
}

/** 2.9.91: sloučení vybraných klubů do jednoho (výsledný klub a název). */
function MergeClubsSheet({ clubs, onClose, onDone }: { clubs: Club[]; onClose: () => void; onDone: () => void }) {
  const top = [...clubs].sort((a, b) => b.persons - a.persons)[0];
  const [into, setInto] = useState(top.id);
  const [name, setName] = useState(top.name);
  const go2 = async () => {
    try { const r = await call('clubMergeGroup', { into, ids: clubs.map(c => c.id), name }); toast(t('cs.done', { n: r.persons })); onDone(); } catch (e) { toastErr(e); }
  };
  return (
    <Sheet title={t('cs.sel', { n: clubs.length })} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" onClick={go2} id="club-msel-go">{t('cs.merge')}</Button></>}>
      <div class="stack"><p class="small muted" style={{ margin: 0 }}>{t('cs.sel_q')}</p>
        {clubs.map(c => <label class="check"><input type="radio" name="msel" checked={into === c.id} onChange={() => { setInto(c.id); setName(c.name); }} /> <b>{c.name}</b> <span class="small muted">{c.persons}</span></label>)}
        <Field label={t('cs.target')} name="target" value={name} onInput={setName} /></div>
    </Sheet>
  );
}

function ClubSheet({ club, all, onClose, onSaved }: { club: Club | null; all: Club[]; onClose: () => void; onSaved: () => void }) {
  const [f, setF] = useState({ name: club?.name ?? '', short: club?.short ?? '', country: club?.country ?? homeNat.value, aliases: (club?.aliases ?? []).join('\n') });
  const [into, setInto] = useState('');
  const [errs, setErrs] = useState<Record<string, string>>({});
  const save = async (e: Event) => {
    e.preventDefault(); setErrs({});
    try {
      await call('clubSave', { ...(club ? { id: club.id } : {}), name: f.name, short: f.short, country: f.country, aliases: f.aliases.split('\n').map(x => x.trim()).filter(Boolean) });
      toast(t('saved')); onSaved();
    } catch (er) { setErrs(fieldErrors(er)); toastErr(er); }
  };
  const merge = async () => { try { await call('clubMerge', { from: club!.id, into }); toast(t('club.merged')); onSaved(); } catch (e) { toastErr(e); } };
  return (
    <Sheet title={club ? `${t('club.edit')} · ${club.name}` : t('clubs.new')} onClose={onClose}>
      <form class="stack" onSubmit={save} id="club-form">
        <Field label={t('f.club')} name="name" value={f.name} onInput={v => setF({ ...f, name: v })} error={errs.name} required />
        <div class="grid2">
          <Field label={t('f.short')} name="short" value={f.short} onInput={v => setF({ ...f, short: v })} />
          <Field label={t('f.country')} name="country" value={f.country} onInput={v => setF({ ...f, country: v.toUpperCase() })} maxLength={3} />
        </div>
        <TextArea label={t('f.aliases')} name="aliases" value={f.aliases} onInput={v => setF({ ...f, aliases: v })} hint={t('f.aliases_hint')} rows={3} />
        <div class="actions"><Button onClick={onClose}>{t('cancel')}</Button><Button type="submit" variant="primary">{t('save')}</Button></div>
      </form>
      {club && (
        <section class="stack" style={{ marginTop: '14px' }}>
          <h3>{t('club.merge')}</h3>
          <div class="row">
            <Select label="" name="into" value={into} onInput={setInto} options={[['', t('club.merge_pick')], ...all.filter(c => c.id !== club.id).map(c => [c.id, c.name] as [string, string])]} />
            <Button disabled={!into} onClick={merge} id="club-merge-go">{t('person.merge_go')}</Button>
          </div>
        </section>
      )}
    </Sheet>
  );
}
