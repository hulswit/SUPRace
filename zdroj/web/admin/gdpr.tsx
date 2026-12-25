import { useState } from 'preact/hooks';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Check, Select, Sheet, toast } from '../shared/ui';
import { printJsx } from './printheats';
import type { Race } from './races';
import type { Entry } from './race';

/**
 * 2.9.89: podpisový arch GDPR (jako 0.21): listy A – souhlas se zpracováním osobních údajů, B – souhlas se zveřejněním jména;
 * řazení po kategoriích / klubech / abecedně / podle čísla, prázdné řádky navíc, nová stránka pro kategorii či klub, jen bez souhlasu.
 * Na rozdíl od 0.21 bez e-mailů – tištěné listiny jsou bez kontaktů (sloupec klub).
 */
addTexts({
  'gd.title': 'Podpisový arch GDPR', 'gd.consents': 'Souhlasy', 'gd.a': 'A – zpracování osobních údajů', 'gd.b': 'B – zveřejnění jména', 'gd.sep': 'Každý souhlas na samostatných listech.',
  'gd.sort': 'Řazení', 'gd.s_group': 'po kategoriích', 'gd.s_club': 'po klubech', 'gd.s_name': 'abecedně', 'gd.s_no': 'podle čísla', 'gd.blank': 'Prázdné řádky navíc',
  'gd.page': 'každá kategorie / klub na novou stránku', 'gd.only': 'jen závodníci bez souhlasu z přihlášky', 'gd.print': 'Tisk', 'gd.none': 'Vyberte aspoň jeden souhlas.',
  'gd.ta': 'A – Souhlas se zpracováním osobních údajů', 'gd.tb': 'B – Souhlas se zveřejněním jména',
  'gd.xa': 'Svým podpisem souhlasím se zpracováním osobních údajů (jméno, příjmení, ročník, klub, kontakt) pro účely organizace závodu a zveřejnění výsledků.',
  'gd.xb': 'Svým podpisem souhlasím se zveřejněním jména, klubu a státní příslušnosti ve startovních listinách a výsledcích (web, vývěska).',
  'gd.ctrl': 'Správce: {o}. Doba uchování: {t}.', 'gd.ctrl_mail': 'Odvolání souhlasu: {e}.', 'gd.ctrl_pol': 'Zásady: {p}.',
  'gd.no': 'Číslo', 'gd.who': 'Jméno', 'gd.club': 'Klub', 'gd.sign': 'Podpis (u dětí zákonný zástupce)', 'gd.date': 'Datum', 'gd.guard': '(zákonný zástupce)', 'gd.noclub': 'Bez klubu',
}, {
  'gd.title': 'GDPR signature sheet', 'gd.consents': 'Consents', 'gd.a': 'A – processing of personal data', 'gd.b': 'B – publishing the name', 'gd.sep': 'Each consent on separate sheets.',
  'gd.sort': 'Order', 'gd.s_group': 'by category', 'gd.s_club': 'by club', 'gd.s_name': 'alphabetically', 'gd.s_no': 'by number', 'gd.blank': 'Extra blank rows',
  'gd.page': 'each category / club on a new page', 'gd.only': 'only athletes without consent from the entry', 'gd.print': 'Print', 'gd.none': 'Choose at least one consent.',
  'gd.ta': 'A – Consent to the processing of personal data', 'gd.tb': 'B – Consent to publishing the name',
  'gd.xa': 'By signing I consent to the processing of personal data (name, surname, year of birth, club, contact) for organising the race and publishing the results.',
  'gd.xb': 'By signing I consent to publishing my name, club and nationality in start lists and results (web, notice board).',
  'gd.ctrl': 'Controller: {o}. Retention: {t}.', 'gd.ctrl_mail': 'Withdrawing consent: {e}.', 'gd.ctrl_pol': 'Policy: {p}.',
  'gd.no': 'No.', 'gd.who': 'Name', 'gd.club': 'Club', 'gd.sign': 'Signature (guardian for children)', 'gd.date': 'Date', 'gd.guard': '(guardian)', 'gd.noclub': 'No club',
});

const norm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
type Sort = 'group' | 'club' | 'name' | 'no';

export function GdprSheet({ race, rows, onClose }: { race: Race; rows: Entry[]; onClose: () => void }) {
  const [a, setA] = useState(true);
  const [b, setB] = useState(true);
  const [sort, setSort] = useState<Sort>('group');
  const [blank, setBlank] = useState('5');
  const [page, setPage] = useState(true);
  const [only, setOnly] = useState(false);
  const go = () => {
    if (!a && !b) { toast(t('gd.none'), { err: true }); return; }
    onClose();
    printJsx(<GdprPages race={race} rows={rows.filter(e => e.status !== 'cancelled')} o={{ a, b, sort, blank: Math.max(0, Math.min(60, parseInt(blank, 10) || 0)), page, only }} />);
  };
  return <Sheet title={t('gd.title')} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" onClick={go} id="gd-go">{t('gd.print')}</Button></>}>
    <div class="stack" id="gd-sheet">
      <div class="stack" style={{ gap: '4px' }}><b>{t('gd.consents')}</b>
        <Check name="gd_a" label={t('gd.a')} checked={a} onChange={setA} /><Check name="gd_b" label={t('gd.b')} checked={b} onChange={setB} />
        <small class="muted">{t('gd.sep')}</small></div>
      <div class="grid2">
        <Select label={t('gd.sort')} name="gd_sort" value={sort} onInput={v => setSort(v as Sort)} options={[['group', t('gd.s_group')], ['club', t('gd.s_club')], ['name', t('gd.s_name')], ['no', t('gd.s_no')]]} />
        <label class="field"><span>{t('gd.blank')}</span><input type="number" min={0} max={60} value={blank} onInput={e => setBlank((e.target as HTMLInputElement).value)} name="gd_blank" /></label>
      </div>
      <Check name="gd_page" label={t('gd.page')} checked={page} onChange={setPage} />
      <Check name="gd_only" label={t('gd.only')} checked={only} onChange={setOnly} />
    </div>
  </Sheet>;
}

function GdprPages({ race, rows, o }: { race: Race; rows: Entry[]; o: { a: boolean; b: boolean; sort: Sort; blank: number; page: boolean; only: boolean } }) {
  const g = ((race.settings as { gdpr?: Record<string, string> }).gdpr) ?? {};
  const ctrl = [t('gd.ctrl', { o: g.org || '–', t: g.term || '–' }), g.email ? t('gd.ctrl_mail', { e: g.email }) : '', t('gd.ctrl_pol', { p: g.policy || '–' })].filter(Boolean).join(' ');
  const cat = (e: Entry) => race.categories.find(c => c.id === e.category_id);
  const catName = (e: Entry) => { const c = cat(e); return c ? (lang.value === 'en' && c.name_en) || c.name : ''; };
  const name = (e: Entry) => norm(e.person.last_name + ' ' + e.person.first_name);
  const cmp: Record<Sort, (x: Entry, y: Entry) => number> = {
    group: (x, y) => (cat(x)?.sort ?? 999) - (cat(y)?.sort ?? 999) || (x.bib ?? 9999) - (y.bib ?? 9999) || name(x).localeCompare(name(y)),
    club: (x, y) => norm(x.person.club ?? '~').localeCompare(norm(y.person.club ?? '~')) || name(x).localeCompare(name(y)),
    name: (x, y) => name(x).localeCompare(name(y)),
    no: (x, y) => (x.bib ?? 9999) - (y.bib ?? 9999) || name(x).localeCompare(name(y)),
  };
  const keyOf = (e: Entry) => o.sort === 'club' ? (e.person.club || t('gd.noclub')) : o.sort === 'group' ? catName(e) : '';
  const range = (d: string) => new Date(d + 'T12:00:00').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ');
  const head = (title: string, text: string) => <><div class="ph-race">{(lang.value === 'en' && race.name_en) || race.name} · {range(race.date_from)}{race.date_to && race.date_to !== race.date_from ? ' – ' + range(race.date_to) : ''}{race.place ? ' · ' + race.place : ''}</div>
    <h2>{title}</h2><p class="small">{text} {ctrl}</p></>;
  const sheets: [string, string, (e: Entry) => boolean][] = [];
  if (o.a) sheets.push([t('gd.ta'), t('gd.xa'), e => e.person.consent_gdpr]);
  if (o.b) sheets.push([t('gd.tb'), t('gd.xb'), e => e.consent_publish]);
  const out: preact.ComponentChildren[] = [];
  for (const [title, text, has] of sheets) {
    const L = rows.filter(e => !o.only || !has(e)).sort(cmp[o.sort]);
    const groups: [string, Entry[]][] = [];
    for (const e of L) { const k = keyOf(e); const last = groups[groups.length - 1]; if (last && last[0] === k) last[1].push(e); else groups.push([k, [e]]); }
    if (!groups.length) groups.push(['', []]);
    groups.forEach(([k, es], gi) => {
      const first = gi === 0 || o.page;
      out.push(<section class={first ? 'sl-page gd-page' : 'gd-page'}>
        {first && head(title, text)}
        {k && <h3>{k}</h3>}
        <table class="ph-t sl-t gd-t"><thead><tr><th style={{ width: '9%' }}>{t('gd.no')}</th><th style={{ width: '32%' }}>{t('gd.who')}</th><th style={{ width: '20%' }}>{t('gd.club')}</th><th>{t('gd.sign')}</th><th style={{ width: '12%' }}>{t('gd.date')}</th></tr></thead>
          <tbody>{es.map(e => <tr><td>{e.bib ?? ''}</td><td><b>{e.person.last_name}</b> {e.person.first_name}{cat(e)?.code === 'Děti' ? <small> {t('gd.guard')}</small> : null}</td><td>{e.person.club ?? ''}</td><td /><td /></tr>)}
            {Array.from({ length: o.blank }, () => <tr><td>&nbsp;</td><td /><td /><td /><td /></tr>)}</tbody></table>
      </section>);
    });
  }
  return <>{out}</>;
}
