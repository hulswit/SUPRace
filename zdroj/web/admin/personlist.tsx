import { useEffect, useRef, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { Flag } from '../shared/flag';
import { addTexts, lang, t } from '../shared/i18n';
import { Badge, Button, toastErr } from '../shared/ui';

/**
 * 2.9.96: Závodníci – seznam s rozšířenými filtry jako 0.21.8: členství, panel „Další filtry“ (Profil, Aktivita, Údaje a souhlasy),
 * štítky zapnutých filtrů, řazení klepnutím na záhlaví; filtry jsou v adrese (#persons/f/<filtry>) – odkaz jde poslat.
 */
type Row = Ret<'personsList'>['rows'][number];
type Opt = Ret<'personsFilterOptions'>;
type F = Record<string, string>;
const KEYS = ['gender', 'cat', 'pd', 'nat', 'club', 'y_from', 'y_to', 'year', 'act', 'rank', 'perm', 'miss', 'cons', 'acc', 'photo'] as const;
const SORTS = ['name', 'year', 'entries', 'last'] as const;

addTexts({
  'pf.all': 'Všichni', 'pf.members': 'Členové', 'pf.others': 'Nečlenové', 'pf.more': 'Další filtry', 'pf.clear': 'Zrušit filtry', 'pf.shown': 'Zobrazeno {n} z {t} (celkem v databázi {a}).',
  'pf.g_profile': 'Profil', 'pf.g_act': 'Aktivita', 'pf.g_data': 'Údaje a souhlasy', 'pf.any': '— vše —',
  'pf.gender': 'Pohlaví', 'pf.cat': 'Kategorie (věk letos)', 'pf.cat_any': 'má kategorii', 'pf.cat_none': 'bez kategorie (chybí ročník)', 'pf.pd': 'Para třída', 'pf.pd_any': 'jakákoli', 'pf.pd_none': 'bez třídy',
  'pf.nat': 'Státní příslušnost', 'pf.nat_none': 'neuvedena', 'pf.club': 'Klub', 'pf.club_none': 'bez klubu', 'pf.y_from': 'Ročník od', 'pf.y_to': 'Ročník do',
  'pf.year': 'Závodil v roce', 'pf.act': 'Závody', 'pf.act_entries': 'má přihlášky', 'pf.act_ext': 'jen výsledky mimo aplikaci', 'pf.act_none': 'žádné závody',
  'pf.rank': 'Ranking', 'pf.rank_in': 'v rankingu', 'pf.rank_out': 'mimo ranking', 'pf.perm': 'Stálé číslo', 'pf.yes': 'má', 'pf.no': 'nemá',
  'pf.miss': 'Chybí údaj', 'pf.miss_birth_year': 'ročník', 'pf.miss_gender': 'pohlaví', 'pf.miss_club': 'klub', 'pf.miss_email': 'e-mail', 'pf.miss_pd': 'para třída u ParaSup',
  'pf.cons': 'Bez souhlasu', 'pf.cons_public': 'se zveřejněním jména', 'pf.cons_gdpr': 'se zpracováním údajů', 'pf.cons_photo': 's fotkou', 'pf.acc': 'Účet závodníka', 'pf.photo': 'Fotka',
  'pf.c_name': 'Jméno', 'pf.c_year': 'Ročník', 'pf.c_entries': 'Závody', 'pf.c_last': 'Poslední závod', 'pf.c_para': 'Para', 'pf.ext': '+{n} mimo aplikaci',
}, {
  'pf.all': 'All', 'pf.members': 'Members', 'pf.others': 'Non-members', 'pf.more': 'More filters', 'pf.clear': 'Clear filters', 'pf.shown': 'Showing {n} of {t} ({a} in the database).',
  'pf.g_profile': 'Profile', 'pf.g_act': 'Activity', 'pf.g_data': 'Data and consents', 'pf.any': '— all —',
  'pf.gender': 'Gender', 'pf.cat': 'Category (age this year)', 'pf.cat_any': 'has a category', 'pf.cat_none': 'no category (no birth year)', 'pf.pd': 'Para class', 'pf.pd_any': 'any', 'pf.pd_none': 'no class',
  'pf.nat': 'Nationality', 'pf.nat_none': 'not set', 'pf.club': 'Club', 'pf.club_none': 'no club', 'pf.y_from': 'Born from', 'pf.y_to': 'Born to',
  'pf.year': 'Raced in year', 'pf.act': 'Races', 'pf.act_entries': 'has entries', 'pf.act_ext': 'only results outside the app', 'pf.act_none': 'no races',
  'pf.rank': 'Ranking', 'pf.rank_in': 'in the ranking', 'pf.rank_out': 'outside the ranking', 'pf.perm': 'Permanent number', 'pf.yes': 'has', 'pf.no': 'has not',
  'pf.miss': 'Missing', 'pf.miss_birth_year': 'birth year', 'pf.miss_gender': 'gender', 'pf.miss_club': 'club', 'pf.miss_email': 'e-mail', 'pf.miss_pd': 'para class for ParaSup',
  'pf.cons': 'Without consent', 'pf.cons_public': 'to publish the name', 'pf.cons_gdpr': 'to data processing', 'pf.cons_photo': 'to photos', 'pf.acc': 'Athlete account', 'pf.photo': 'Photo',
  'pf.c_name': 'Name', 'pf.c_year': 'Born', 'pf.c_entries': 'Races', 'pf.c_last': 'Last race', 'pf.c_para': 'Para', 'pf.ext': '+{n} outside the app',
});

const parse = (s?: string) => { const p = new URLSearchParams(decodeURIComponent(s ?? '')); const f: F = {}; for (const k of KEYS) { const v = p.get(k); if (v) f[k] = v; } return { f, q: p.get('q') ?? '', m: p.get('m') ?? '', sort: p.get('sort') ?? 'name' }; };

export function PersonList({ fq, onOpen, rev }: { fq?: string; onOpen: (id: string) => void; rev: number }) {
  const init = parse(fq);
  const [f, setF] = useState<F>(init.f);
  const [q, setQ] = useState(init.q);
  const [m, setM] = useState(init.m);
  const [sort, setSort] = useState(init.sort);
  const [open, setOpen] = useState(false);
  const [opt, setOpt] = useState<Opt | null>(null);
  const [data, setData] = useState<Ret<'personsList'> | null>(null);
  const timer = useRef<number | undefined>(undefined);
  useEffect(() => { call('personsFilterOptions').then(setOpt).catch(() => {}); }, []);
  useEffect(() => {
    clearTimeout(timer.current);
    timer.current = window.setTimeout(() => {
      call('personsList', { q, member: m as '', f, sort: sort as 'name', limit: 500 }).then(setData).catch(toastErr);
      const p = new URLSearchParams();
      if (q) p.set('q', q); if (m) p.set('m', m); if (sort !== 'name') p.set('sort', sort);
      for (const k of KEYS) if (f[k]) p.set(k, f[k]);
      const h = p.toString() ? '#persons/f/' + encodeURIComponent(p.toString()) : '#persons';
      if (location.hash !== h) history.replaceState(null, '', h);
    }, q ? 250 : 0);
  }, [q, m, sort, JSON.stringify(f), rev]);
  const set = (k: string) => (v: string) => { const x = { ...f }; if (v) x[k] = v; else delete x[k]; setF(x); };
  const n = Object.keys(f).length;
  const labelOf = (k: string, v: string) => {
    const tv = ['cat', 'pd', 'nat', 'club'].includes(k) && (v === 'any' || v === 'none' || v === '-') ? t('pf.' + k + '_' + (v === '-' ? 'none' : v))
      : ['act', 'rank', 'miss', 'cons'].includes(k) ? t('pf.' + k + '_' + v) : ['perm', 'acc', 'photo'].includes(k) ? t('pf.' + v) : k === 'gender' ? t('g.' + v) : v;
    return `${t('pf.' + k)}: ${tv}`;
  };
  const sel = (k: string, options: [string, string][]) => (
    <label class="field"><span>{t('pf.' + k)}</span>
      <select name={'pf_' + k} value={f[k] ?? ''} onInput={e => set(k)((e.target as HTMLSelectElement).value)}>
        <option value="">{t('pf.any')}</option>{options.map(([v, l]) => <option value={v}>{l}</option>)}</select></label>);
  const yn: [string, string][] = [['yes', t('pf.yes')], ['no', t('pf.no')]];
  const th = (k: typeof SORTS[number], cls = '') => {
    const on = sort.replace('-', '') === k;
    return <th class={cls}><button type="button" class="thsort" data-sort={k} aria-sort={on ? (sort.startsWith('-') ? 'descending' : 'ascending') : undefined}
      onClick={() => setSort(on && !sort.startsWith('-') ? '-' + k : k)}>{t('pf.c_' + k)}{on ? (sort.startsWith('-') ? ' ▼' : ' ▲') : ''}</button></th>;
  };
  return (
    <div class="stack" id="pf">
      <div class="toolbar">
        <label class="field grow"><span class="sr-only">{t('persons.search')}</span>
          <input type="search" placeholder={t('persons.search')} value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} id="p-q" /></label>
        <div class="seg" role="group" id="pf-member">{([['', 'pf.all'], ['members', 'pf.members'], ['others', 'pf.others']] as const).map(([v, l]) =>
          <button type="button" class={m === v ? 'on' : ''} aria-pressed={m === v} onClick={() => setM(v)} data-m={v || 'all'}>{t(l)}</button>)}</div>
        <Button onClick={() => setOpen(!open)} id="pf-more" aria-expanded={open}>{t('pf.more')}{n ? ` (${n})` : ''} {open ? '▴' : '▾'}</Button>
      </div>
      {open && opt && <div class="card stack" id="pf-panel">
        <b class="small">{t('pf.g_profile')}</b>
        <div class="grid4">
          {sel('gender', [['M', t('g.M')], ['F', t('g.F')]])}
          {sel('cat', [['any', t('pf.cat_any')], ['none', t('pf.cat_none')], ...opt.cats.map(c => [c, c] as [string, string])])}
          {sel('pd', [['any', t('pf.pd_any')], ['none', t('pf.pd_none')], ...opt.pd.map(c => [c, c] as [string, string])])}
          {sel('nat', [['-', t('pf.nat_none')], ...opt.nats.map(x => [x.nat, `${x.nat} (${x.n})`] as [string, string])])}
          {sel('club', [['-', t('pf.club_none')], ...opt.clubs.map(c => [c, c] as [string, string])])}
          <label class="field"><span>{t('pf.y_from')}</span><input name="pf_y_from" inputMode="numeric" maxLength={4} value={f.y_from ?? ''} onInput={e => set('y_from')((e.target as HTMLInputElement).value.replace(/\D/g, ''))} /></label>
          <label class="field"><span>{t('pf.y_to')}</span><input name="pf_y_to" inputMode="numeric" maxLength={4} value={f.y_to ?? ''} onInput={e => set('y_to')((e.target as HTMLInputElement).value.replace(/\D/g, ''))} /></label>
        </div>
        <b class="small">{t('pf.g_act')}</b>
        <div class="grid4">
          {sel('year', opt.years.map(y => [String(y), String(y)] as [string, string]))}
          {sel('act', [['entries', t('pf.act_entries')], ['ext', t('pf.act_ext')], ['none', t('pf.act_none')]])}
          {sel('rank', [['in', t('pf.rank_in')], ['out', t('pf.rank_out')]])}
          {sel('perm', yn)}
        </div>
        <b class="small">{t('pf.g_data')}</b>
        <div class="grid4">
          {sel('miss', (['birth_year', 'gender', 'club', 'email', 'pd'] as const).map(v => [v, t('pf.miss_' + v)] as [string, string]))}
          {sel('cons', (['public', 'gdpr', 'photo'] as const).map(v => [v, t('pf.cons_' + v)] as [string, string]))}
          {sel('acc', yn)}
          {sel('photo', yn)}
        </div>
      </div>}
      {n > 0 && <div class="row" id="pf-chips">{Object.entries(f).map(([k, v]) => <span class="chip on" data-chip={k}>{labelOf(k, v)}
        <button type="button" class="chip-x" aria-label="✕" onClick={() => set(k)('')}>✕</button></span>)}
        <Button size="small" variant="link" onClick={() => setF({})} id="pf-clear">{t('pf.clear')}</Button></div>}
      {data && <p class="muted small" id="pf-count">{t('pf.shown', { n: data.rows.length, t: data.total, a: data.all })}</p>}
      {data && data.rows.length > 0 && (
        <div class="card tablewrap"><table class="table" id="persons">
          <thead><tr>{th('name')}{th('year')}<th>{t('f.nation')}</th><th>{t('en.club')}</th><th>{t('f.member_no')}</th><th class="hide-s">{t('pf.c_para')}</th>
            <th class="hide-s">{t('pe.perm_col')}</th>{th('entries', 'num')}{th('last', 'hide-s')}</tr></thead>
          <tbody>{data.rows.map((p: Row) => (
            <tr key={p.id} class="click" onClick={() => onOpen(p.id)}>
              <td><b>{p.last_name}</b> {p.first_name}{p.member && <> <Badge kind="info">{t('f.member')}</Badge></>}</td>
              <td class="small">{p.birth_year}</td><td class="small nowrap">{p.nation && <><Flag code={p.nation} /> {p.nation}</>}</td><td class="small">{p.club}</td>
              <td class="small">{p.member_no}</td><td class="small hide-s">{p.para_class}</td><td class="small hide-s nowrap">{p.perm}</td>
              <td class="num" title={p.ext ? t('pf.ext', { n: p.ext }) : undefined}>{p.entries || ''}{p.ext ? <small class="muted"> +{p.ext}</small> : null}</td>
              <td class="small hide-s nowrap">{p.last_race ? new Date(p.last_race + 'T12:00').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') : ''}</td>
            </tr>))}</tbody>
        </table></div>
      )}
    </div>
  );
}
