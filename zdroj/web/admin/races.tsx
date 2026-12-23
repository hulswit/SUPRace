import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Check, Field, fieldErrors, Select, Sheet, TextArea, toast, toastErr } from '../shared/ui';
import { status } from './store';
import { ExtNewSheet } from './fed';
import { PageHead, statusBadge } from './shell';

export type Race = Ret<'raceGet'>;
type RaceRow = Ret<'racesList'>[number];
export const CODES = ['S', 'T', 'L', 'PS', 'PT', 'PL', 'R'] as const;
const STATUSES = ['prep', 'reg', 'live', 'done', 'archive'] as const;

export const fmtDate = (d: string | null) => d ? new Date(d + 'T12:00:00').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') : '';
export const fmtRange = (a: string, b: string | null) => b && b !== a ? `${fmtDate(a)} – ${fmtDate(b)}` : fmtDate(a);
export const evName = (e: { code: string; name: string; name_en: string | null }) => (lang.value === 'en' && e.name_en) || e.name;
export const go = (h: string) => { location.hash = h; };
/** 2.9.53: je zapnutý ceník v eurech? */
export const eurOn = (race: { settings: unknown }) => !!(race.settings as { fees?: { eur?: { on?: boolean } } }).fees?.eur?.on;

export function RacesView() {
  const [rows, setRows] = useState<RaceRow[] | null>(null);
  const [ext, setExt] = useState(false);
  const [when, setWhen] = useState<'next' | 'past' | 'all'>('next');
  const [creating, setCreating] = useState(false);
  const [extNew, setExtNew] = useState(false);
  const isAdmin = status.value?.me.user?.role === 'admin';
  const canCreate = isAdmin;   // 2.9.58: jako 0.21 – závod zakládá jen správce
  const load = () => call('racesList', { external: ext }).then(setRows).catch(toastErr);
  useEffect(() => { load(); }, [ext]);
  const today = new Date().toISOString().slice(0, 10);
  const list = (rows ?? []).filter(r => when === 'all' || (when === 'next' ? (r.date_to || r.date_from) >= today : (r.date_to || r.date_from) < today));
  if (when === 'next') list.sort((a, b) => a.date_from.localeCompare(b.date_from));
  const month = (d: string) => new Date(d + 'T12:00:00').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { month: 'long', year: 'numeric' });
  let last = '';
  return (
    <div class="stack">
      <PageHead title={t('nav.races')} sub={!isAdmin ? t('races.mine') : undefined}>
        {isAdmin && <Button onClick={() => setExtNew(true)} id="ext-add">{t('fd.x_new')}</Button>}
        {canCreate && <Button variant="primary" onClick={() => setCreating(true)} id="race-add">{t('races.new')}</Button>}
      </PageHead>
      <div class="row">
        <div class="seg" role="group">{(['next', 'past', 'all'] as const).map(w => <button type="button" aria-pressed={when === w} class={when === w ? 'on' : ''} onClick={() => setWhen(w)} data-when={w}>{t('races.w_' + w)}</button>)}</div>
        <span class="grow" />
        {isAdmin && <Check label={t('races.ext')} checked={ext} onChange={setExt} />}
      </div>
      {rows && !list.length && <p class="muted">{t('races.empty')}</p>}
      {list.length > 0 && (
        <div class="card tablewrap">
          <table class="table" id="races">
            <thead><tr><th>{t('f.date_from')}</th><th>{t('f.race_name')}</th><th>{t('f.place')}</th><th>{t('f.events')}</th><th class="num">{t('race.entries')}</th><th>{t('f.status')}</th></tr></thead>
            <tbody>{list.map(r => {
              const m = month(r.date_from);
              const head = m !== last ? <tr class="grp"><td colSpan={6}>{m}</td></tr> : null;
              last = m;
              return <>{head}<tr key={r.id} class="click" onClick={() => go('race/' + r.id)}>
                <td class="nowrap small mono">{fmtRange(r.date_from, r.date_to)}</td>
                <td><b>{(lang.value === 'en' && r.name_en) || r.name}</b>{r.external && <span class="muted small"> · {t('ext')}</span>}</td>
                <td class="small">{r.place}</td>
                <td>{r.events.map(e => <span class="dchip">{e}</span>)}</td>
                <td class="num mono">{r.external ? '' : r.entries}</td>
                <td>{statusBadge(r.status)}</td>
              </tr></>;
            })}</tbody>
          </table>
        </div>
      )}
      {extNew && <ExtNewSheet onClose={() => setExtNew(false)} />}
      {creating && (
        <Sheet title={t('races.new')} onClose={() => setCreating(false)} wide>
          {/* 2.9.51: správce bez přiřazení vidí závod jako federace; 2.9.53: průvodce otevře stránka závodu sama při prvním vstupu pořadatele */}
          <RaceForm onSaved={r => { setCreating(false); go('race/' + r.id + (r.users.some(u => u.id === status.value?.me.user?.id) ? '' : '/settings/access')); }} onCancel={() => setCreating(false)} />
        </Sheet>
      )}
    </div>
  );
}

addTexts({ 'races.w_next': 'Nadcházející', 'races.w_past': 'Proběhlé', 'races.w_all': 'Vše',
  'races.orgs': 'Pořadatelé', 'races.orgs_none': 'Bez pořadatele – závod uvidíte jako správce federace; pořadatele přiřadíte později v Nastavení → Pořadatelé.',
  'races.orgs_n': 'Vybraní pořadatelé: {n}. Uvidí a spravují celý závod včetně kontaktů a plateb.', 'races.orgs_me': 'Pořadatelem závodu budete vy; další přiřadí správce.',
  'races.days': 'Který den se jede která disciplína', 'races.days_hint': 'Podle počtu dnů, kdy závodník jede, se počítá startovné.', 'races.day': '{n}. den' },
{ 'races.w_next': 'Upcoming', 'races.w_past': 'Past', 'races.w_all': 'All',
  'races.orgs': 'Organisers', 'races.orgs_none': 'No organiser – you see the race as the federation administrator; assign organisers later in Settings → Organisers.',
  'races.orgs_n': 'Selected organisers: {n}. They see and manage the whole race including contacts and payments.', 'races.orgs_me': 'You will be the organiser; an administrator can add others.',
  'races.days': 'Which day each event is held', 'races.days_hint': 'The entry fee is calculated from the number of days a competitor races.', 'races.day': 'day {n}' });

export function RaceForm({ race, onSaved, onCancel, saveLabel }: { race?: Race; onSaved: (r: Race) => void; onCancel?: () => void; saveLabel?: string }) {
  const s = (race?.settings ?? {}) as { description?: string; public_url?: string; disc_days?: Record<string, number> };
  const [f, setF] = useState({
    name: race?.name ?? '', name_en: race?.name_en ?? '', place: race?.place ?? '', country: race?.country ?? 'CZE',
    date_from: race?.date_from ?? '', date_to: race?.date_to ?? '', status: race?.status ?? 'prep',
    events: race ? race.events.map(e => e.code) : ['S', 'T', 'L'], description: s.description ?? '', public_url: s.public_url ?? '',
  });
  // 2.9.53: den konání disciplín (dřív v Přihláškách) – před startovným, které se podle dnů počítá
  const [dd, setDd] = useState<Record<string, number>>(s.disc_days ?? {});
  const nDays = f.date_from && f.date_to && f.date_to > f.date_from
    ? Math.min(7, Math.round((new Date(f.date_to + 'T12:00').getTime() - new Date(f.date_from + 'T12:00').getTime()) / 864e5) + 1) : 1;
  const dayEvs = f.events.filter(c => c !== 'R');
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  // 2.9.51: pořadatelé při založení – výchozí žádný (správce); pořadatel zakládající závod jím zůstává
  const me = status.value?.me.user;
  const isAdmin = me?.role === 'admin';
  const [users, setUsers] = useState<Ret<'usersList'>>([]);
  const [orgs, setOrgs] = useState<string[]>([]);
  useEffect(() => { if (!race && isAdmin) call('usersList').then(setUsers).catch(() => {}); }, []);
  const set = (k: keyof typeof f) => (v: string) => setF({ ...f, [k]: v });
  const toggle = (c: string) => setF({ ...f, events: f.events.includes(c) ? f.events.filter(x => x !== c) : CODES.filter(x => x === c || f.events.includes(x)) });
  const save = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErrs({});
    const args = { ...f, events: f.events as typeof CODES[number][], status: f.status as Race['status'],
      disc_days: dayEvs.map(c => ({ code: c, day: Math.min(nDays, dd[c] ?? 1) })) };
    try {
      const r = race ? await call('raceUpdate', { race_id: race.id, ...args }) : await call('raceCreate', { ...args, users: orgs, wizard: true });
      toast(r.warning || t('saved')); onSaved(r);
    } catch (er) { setErrs(fieldErrors(er)); toastErr(er); } finally { setBusy(false); }
  };
  return (
    <form class="stack" onSubmit={save} id="race-form">
      <div class="grid2">
        <Field label={t('f.race_name')} name="name" value={f.name} onInput={set('name')} error={errs.name} required />
        <Field label={t('f.race_name_en')} name="name_en" value={f.name_en} onInput={set('name_en')} />
      </div>
      <div class="grid3">
        <Field label={t('f.date_from')} name="date_from" type="date" value={f.date_from} onInput={set('date_from')} error={errs.date_from} required />
        <Field label={t('f.date_to')} name="date_to" type="date" value={f.date_to} onInput={set('date_to')} error={errs.date_to} />
        <Select label={t('f.status')} name="status" value={f.status} onInput={set('status')} options={STATUSES.map(x => [x, t('st.' + x)])} />
      </div>
      <div class="grid2">
        <Field label={t('f.place')} name="place" value={f.place} onInput={set('place')} />
        <Field label={t('f.country')} name="country" value={f.country} onInput={v => set('country')(v.toUpperCase())} maxLength={3} />
      </div>
      <fieldset class="field"><span>{t('f.events')}</span>
        <div class="chips" id="race-events">{CODES.map(c => (
          <button type="button" class={'chip' + (f.events.includes(c) ? ' on' : '')} aria-pressed={f.events.includes(c)} onClick={() => toggle(c)} data-code={c}>{c} · {t('ev.' + c)}</button>
        ))}</div>
        {errs.events && <small class="err">{errs.events}</small>}
      </fieldset>
      {nDays > 1 && dayEvs.length > 0 && <fieldset class="field" id="race-days"><span>{t('races.days')}</span>
        <div class="row wrap">{dayEvs.map(c => (
          <label class="row small">{c} · {t('ev.' + c)}
            <select name={'day_' + c} value={String(Math.min(nDays, dd[c] ?? 1))} onInput={e => setDd({ ...dd, [c]: Number((e.target as HTMLSelectElement).value) })}>
              {Array.from({ length: nDays }, (_, i) => <option value={String(i + 1)}>{t('races.day', { n: i + 1 })}</option>)}
            </select></label>))}</div>
        <small class="muted">{t('races.days_hint')}</small>
      </fieldset>}
      <Field label={t('f.public_url')} name="public_url" type="url" value={f.public_url} onInput={set('public_url')} />
      <TextArea label={t('f.description')} name="description" value={f.description} onInput={set('description')} />
      {!race && <fieldset class="field" id="race-orgs"><span>{t('races.orgs')}</span>
        {isAdmin ? <>{users.filter(u => u.active && u.role !== 'coach').map(u => <Check label={`${u.name} · ${t('role.' + u.role)}`} name={'org_' + u.id} checked={orgs.includes(u.id)}
            onChange={v => setOrgs(v ? [...orgs, u.id] : orgs.filter(x => x !== u.id))} />)}
          <small class="muted">{orgs.length ? t('races.orgs_n', { n: orgs.length }) : t('races.orgs_none')}</small></>
          : <small class="muted">{t('races.orgs_me')}</small>}</fieldset>}
      <div class="actions">{onCancel && <Button onClick={onCancel}>{t('cancel')}</Button>}<Button type="submit" variant="primary" busy={busy} id="race-save">{saveLabel ?? t('save')}</Button></div>
    </form>
  );
}
