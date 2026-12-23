// Trenéři a kluby (2.9.2, jako 0.21 klub.js / club.js): Můj klub v účtu závodníka (žádost o roli, závody klubu, přihlášení členů
// i nového závodníka, úpravy přihlášek podaných klubem, společná platba s QR, soupiska soutěže klubů, výsledky klubu) a odkaz pro klub
// od pořadatele (klub.php?k=…, bez účtu, jen jeden závod).
import { useEffect, useMemo, useState } from 'preact/hooks';
import qrcode from 'qrcode-generator';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Check, Field, Select, TextArea, Toaster, toast, toastErr, ask } from '../shared/ui';
import { dateRange, fmtDate } from './common';
import { PubTop } from './top';

addTexts({
  'cl.tab': 'Můj klub', 'cl.home': 'Přehled', 'cl.lead': 'Trenér nebo správce klubu přihlašuje závodníky svého klubu na závody, upravuje jejich přihlášky a vidí výsledky klubu. Roli schvaluje správce federace.',
  'cl.req_h': 'Požádat o roli správce klubu', 'cl.req_more': 'Požádat o další klub', 'cl.club': 'Klub', 'cl.note': 'Poznámka pro správce (kdo jste v klubu)', 'cl.send': 'Odeslat žádost',
  'cl.reqs': 'Moje žádosti', 'cl.st_open': 'čeká na schválení', 'cl.st_active': 'schváleno', 'cl.st_rejected': 'zamítnuto', 'cl.st_revoked': 'odebráno', 'cl.sent': 'Žádost odeslána.',
  'cl.races': 'Závody', 'cl.results': 'Výsledky klubu', 'cl.no_races': 'Teď není otevřený žádný závod a klub nemá žádné přihlášky.', 'cl.open': 'přihlášky otevřené', 'cl.closed': 'přihlášky uzavřené',
  'cl.until': 'do {d}', 'cl.entries': 'Přihlášky klubu ({n})', 'cl.none': 'Klub zatím nemá přihlášky.', 'cl.by_club': 'klub', 'cl.by_self': 'sám', 'cl.by_org': 'pořadatel',
  'cl.paid': 'zaplaceno', 'cl.unpaid': 'nezaplaceno', 'cl.off': 'odhlášen', 'cl.edit': 'Upravit', 'cl.save': 'Uložit', 'cl.cancel': 'Zrušit', 'cl.withdraw': 'Odhlásit', 'cl.back_in': 'Znovu přihlásit',
  'cl.withdraw_q': 'Odhlásit {n} ze závodu?', 'cl.saved': 'Uloženo.', 'cl.pays': 'Společná platba klubu', 'cl.vs': 'VS', 'cl.count': '{n} závodníků', 'cl.due': 'zbývá zaplatit',
  'cl.account': 'Účet', 'cl.amount': 'Částka', 'cl.msg': 'Zpráva', 'cl.qr': 'Naskenujte v bankovní aplikaci.', 'cl.add': '+ Přihlásit závodníky', 'cl.pick_h': 'Přihlásit závodníky klubu',
  'cl.pick_lead': 'Zaškrtněte, kdo startuje. Kategorie je navržená podle věku a poslední přihlášky, disciplíny podle výběru nahoře – u každého jde změnit.',
  'cl.def_events': 'Disciplíny pro všechny', 'cl.in_race': 'přihlášen #{n}', 'cl.new': '+ Nový závodník (není v registru)', 'cl.first': 'Jméno', 'cl.last': 'Příjmení', 'cl.gender': 'Pohlaví',
  'cl.F': 'žena', 'cl.M': 'muž', 'cl.year': 'Rok narození', 'cl.remove': 'Odebrat', 'cl.pay': 'Platba', 'cl.pay_online': 'převodem – jeden společný VS za klub', 'cl.pay_cash': 'hotově na místě',
  'cl.cur': 'Měna startovného', 'cl.cur_czk': 'Kč', 'cl.cur_eur': '€ (eura)', 'cl.consent': 'Potvrzuji, že závodníci (u dětí zákonní zástupci) souhlasí se zpracováním údajů a se zveřejněním jména ve výsledcích.', 'cl.consent_req': '(závod to vyžaduje)',
  'cl.submit': 'Přihlásit vybrané ({n})', 'cl.done': 'Přihlášeno: {n}.', 'cl.done_vs': 'Přihlášeno: {n}. Společný VS klubu: {vs}.', 'cl.cup': 'Soutěž klubů – soupiska',
  'cl.cup_lead': 'Nejvýš {n} závodníků; disciplíny {d}.', 'cl.cup_save': 'Uložit soupisku', 'cl.from': 'Od', 'cl.to': 'Do', 'cl.show': 'Zobrazit', 'cl.csv': 'Stáhnout CSV',
  'cl.r_races': 'závodů', 'cl.r_starts': 'startů', 'cl.r_ath': 'závodníků', 'cl.r_wins': 'vítězství', 'cl.r_pod': 'na pódiu', 'cl.r_none': 'V tomto období klub nemá výsledky.',
  'cl.date': 'Datum', 'cl.race': 'Závod', 'cl.disc': 'Disc.', 'cl.cat': 'Kategorie', 'cl.name': 'Závodník', 'cl.place': 'Poř.', 'cl.res': 'Výsledek', 'cl.prov': 'průběžné',
  'cf.btn': '📄 Ze souboru', 'cf.h': 'Hromadná přihláška ze souboru', 'cf.lead': 'Šablona hromadné přihlášky ČFSAS (.xlsx), CSV nebo tabulka vložená z Excelu se záhlavím (Příjmení, Jméno, Pohlaví, Rok narození, Kategorie, Disciplíny). Opravený seznam stačí nahrát znovu.',
  'cf.tpl': '⬇ Šablona (.xlsx)', 'cf.file': 'Soubor', 'cf.paste': 'Nebo vložte tabulku z Excelu', 'cf.preview': 'Náhled', 'cf.st_new': 'přihlásit', 'cf.st_update': 'změnit', 'cf.st_same': 'beze změny',
  'cf.st_locked': 'přihlášen jinak', 'cf.st_check': 'zkontrolovat', 'cf.st_error': 'chyba', 'cf.missing': 'Přihlášky od klubu, které v novém seznamu chybí – odhlásit:', 'cf.save': 'Uložit vybrané ({n})',
  'cf.done': 'Přihlášeno {c}, změněno {u}, odhlášeno {o}.', 'cf.row': 'Ř.',
  'cl.link_h': 'Přihláška klubu {c}', 'cl.link_lead': 'Odkaz od pořadatele pro klub {c}. Platí do {d}. Nikomu dalšímu ho neposílejte.', 'cl.no_mail': '',
}, {
  'cl.tab': 'My club', 'cl.home': 'Overview', 'cl.lead': 'A coach or club manager enters the club’s athletes in races, edits their entries and sees the club’s results. The role is approved by the federation administrator.',
  'cl.req_h': 'Request the club manager role', 'cl.req_more': 'Request another club', 'cl.club': 'Club', 'cl.note': 'Note for the administrator (your role in the club)', 'cl.send': 'Send request',
  'cl.reqs': 'My requests', 'cl.st_open': 'waiting for approval', 'cl.st_active': 'approved', 'cl.st_rejected': 'rejected', 'cl.st_revoked': 'revoked', 'cl.sent': 'Request sent.',
  'cl.races': 'Races', 'cl.results': 'Club results', 'cl.no_races': 'No race is open now and the club has no entries.', 'cl.open': 'entries open', 'cl.closed': 'entries closed',
  'cl.until': 'until {d}', 'cl.entries': 'Club entries ({n})', 'cl.none': 'The club has no entries yet.', 'cl.by_club': 'club', 'cl.by_self': 'self', 'cl.by_org': 'organiser',
  'cl.paid': 'paid', 'cl.unpaid': 'not paid', 'cl.off': 'withdrawn', 'cl.edit': 'Edit', 'cl.save': 'Save', 'cl.cancel': 'Cancel', 'cl.withdraw': 'Withdraw', 'cl.back_in': 'Enter again',
  'cl.withdraw_q': 'Withdraw {n} from the race?', 'cl.saved': 'Saved.', 'cl.pays': 'Club payment', 'cl.vs': 'Reference', 'cl.count': '{n} athletes', 'cl.due': 'to pay',
  'cl.account': 'Account', 'cl.amount': 'Amount', 'cl.msg': 'Message', 'cl.qr': 'Scan in your banking app.', 'cl.add': '+ Enter athletes', 'cl.pick_h': 'Enter club athletes',
  'cl.pick_lead': 'Tick who is racing. The category is suggested by age and the last entry, the events by the selection above – both can be changed for each athlete.',
  'cl.def_events': 'Events for everyone', 'cl.in_race': 'entered #{n}', 'cl.new': '+ New athlete (not in the register)', 'cl.first': 'First name', 'cl.last': 'Last name', 'cl.gender': 'Gender',
  'cl.F': 'female', 'cl.M': 'male', 'cl.year': 'Year of birth', 'cl.remove': 'Remove', 'cl.pay': 'Payment', 'cl.pay_online': 'bank transfer – one shared reference for the club', 'cl.pay_cash': 'cash on site',
  'cl.cur': 'Entry fee currency', 'cl.cur_czk': 'CZK', 'cl.cur_eur': '€ (euro)', 'cl.consent': 'I confirm that the athletes (for children their guardians) agree to the processing of their data and to publishing their names in results.', 'cl.consent_req': '(required by the race)',
  'cl.submit': 'Enter selected ({n})', 'cl.done': 'Entered: {n}.', 'cl.done_vs': 'Entered: {n}. Club payment reference: {vs}.', 'cl.cup': 'Club cup – roster',
  'cl.cup_lead': 'At most {n} athletes; events {d}.', 'cl.cup_save': 'Save roster', 'cl.from': 'From', 'cl.to': 'To', 'cl.show': 'Show', 'cl.csv': 'Download CSV',
  'cl.r_races': 'races', 'cl.r_starts': 'starts', 'cl.r_ath': 'athletes', 'cl.r_wins': 'wins', 'cl.r_pod': 'podiums', 'cl.r_none': 'The club has no results in this period.',
  'cl.date': 'Date', 'cl.race': 'Race', 'cl.disc': 'Ev.', 'cl.cat': 'Category', 'cl.name': 'Athlete', 'cl.place': 'Pos.', 'cl.res': 'Result', 'cl.prov': 'provisional',
  'cf.btn': '📄 From a file', 'cf.h': 'Bulk entry from a file', 'cf.lead': 'ČFSAS bulk entry template (.xlsx), CSV or a table pasted from Excel with a header (Surname, First name, Gender, Year of birth, Category, Events). Just upload a corrected list again.',
  'cf.tpl': '⬇ Template (.xlsx)', 'cf.file': 'File', 'cf.paste': 'Or paste a table from Excel', 'cf.preview': 'Preview', 'cf.st_new': 'enter', 'cf.st_update': 'change', 'cf.st_same': 'no change',
  'cf.st_locked': 'entered otherwise', 'cf.st_check': 'check', 'cf.st_error': 'error', 'cf.missing': 'Entries from the club missing in the new list – withdraw:', 'cf.save': 'Save selected ({n})',
  'cf.done': 'Entered {c}, changed {u}, withdrawn {o}.', 'cf.row': 'Row',
  'cl.link_h': 'Club entry – {c}', 'cl.link_lead': 'Link from the organiser for {c}. Valid until {d}. Do not share it with anyone else.', 'cl.no_mail': '',
});

type Race = Ret<'racerClub'>['races'][number];
type Roster = Ret<'racerClubRoster'>;
type Item = { person_id?: string; new?: { first_name: string; last_name: string; gender: '' | 'M' | 'F'; birth_year: number }; code: 'Open' | 'Sport' | 'Děti' | 'ParaSup'; events: string[] };
/** Operace nad klubem – trenér (účet) nebo odkaz pro klub. Zápisové funkce vrací nový seznam závodů. */
export type ClubOps = {
  roster: (raceId: string) => Promise<Roster>;
  enter: (raceId: string, items: Item[], pay: 'online' | 'cash', consent: boolean, currency: 'CZK' | 'EUR') => Promise<{ done: { count: number; vs: string }; races: Race[] }>;
  entry: (id: string, set: { events?: string[]; code?: string; off?: boolean }) => Promise<Race[]>;
  team: (raceId: string, ids: string[]) => Promise<Race[]>;
  // 2.9.15: hromadná přihláška ze souboru
  tpl: () => Promise<{ name: string; data: string }>;
  fprev: (raceId: string, src: FSrc, consent: boolean) => Promise<FPrev>;
  fsave: (raceId: string, src: FSrc, pick: number[], off: string[], pay: 'online' | 'cash', consent: boolean) => Promise<{ done: { created: number; updated: number; off: number; vs: string }; races: Race[] }>;
};
type FSrc = { file?: { name: string; data: string }; text?: string };
type FPrev = Ret<'racerClubFilePreview'>;

const money = (v: number | null, cur = 'CZK') => v === null ? '' : v.toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') + (cur === 'EUR' ? ' €' : ' Kč');
const rname = (r: { name: string; name_en: string | null }) => (lang.value === 'en' && r.name_en) || r.name;
const CODES = ['Open', 'Sport', 'Děti', 'ParaSup'] as const;

function Qr({ text }: { text: string }) {
  const svg = useMemo(() => { const q = qrcode(0, 'M'); q.addData(text); q.make(); return q.createSvgTag({ cellSize: 4, margin: 2, scalable: true }); }, [text]);
  return <div class="qr" role="img" aria-label="QR" dangerouslySetInnerHTML={{ __html: svg }} />;
}

function Chips({ all, on, set, disabled }: { all: { code: string; name: string; name_en: string | null }[]; on: string[]; set: (v: string[]) => void; disabled?: boolean }) {
  return <div class="chips">{all.map(x => { const a = on.includes(x.code); return <button type="button" class={'chip' + (a ? ' on' : '')} aria-pressed={a} disabled={disabled} data-code={x.code}
    onClick={() => set(a ? on.filter(c => c !== x.code) : [...on, x.code])}>{lang.value === 'en' && x.name_en ? x.name_en : x.name}</button>; })}</div>;
}

/** Závody klubu: přihlášky, společná platba, přihlášení závodníků, soupiska soutěže klubů. */
export function ClubRaces({ races, ops, onChange }: { races: Race[]; ops: ClubOps; onChange: (r: Race[]) => void }) {
  if (!races.length) return <p class="muted">{t('cl.no_races')}</p>;
  return <>{races.map(r => <RaceCard key={r.id} r={r} ops={ops} onChange={onChange} />)}</>;
}

function RaceCard({ r, ops, onChange }: { r: Race; ops: ClubOps; onChange: (r: Race[]) => void }) {
  const [pick, setPick] = useState(false);
  const [fromFile, setFromFile] = useState(false);
  const [edit, setEdit] = useState<string | null>(null);
  // 2.9.55: seznam přihlášených je sbalený (rozbalí se klepnutím, po přidání ze seznamu / ze souboru sám)
  const [show, setShow] = useState(false);
  const added = (x: Race[] | null | undefined) => { if (x) { setShow(true); onChange(x); } };
  const live = r.entries.filter(e => !e.off);
  return (
    <section class="card stack club-race" data-race={r.slug}>
      <div class="row"><div class="grow"><h2 style={{ margin: 0 }}>{rname(r)}</h2>
        <div class="small muted">{dateRange(r.date_from, r.date_to)}{r.place ? ' · ' + r.place : ''}</div></div>
        <span class={'badge ' + (r.open ? 'good' : '')}>{t(r.open ? 'cl.open' : 'cl.closed')}{r.open && r.until ? ' ' + t('cl.until', { d: fmtDate(r.until.slice(0, 10)) }) : ''}</span></div>
      {!r.entries.length ? <><h3 style={{ margin: 0 }}>{t('cl.entries', { n: live.length })}</h3><p class="muted small">{t('cl.none')}</p></>
        : <details class="club-list" open={show} onToggle={e => setShow((e.currentTarget as HTMLDetailsElement).open)}>
          <summary><b>{t('cl.entries', { n: live.length })}</b></summary>{show && <div class="tblwrap"><table class="table club-tbl"><tbody>{r.entries.map(e => edit === e.id
        ? <tr><td colSpan={5}><EntryEdit e={e} r={r} ops={ops} onDone={x => { setEdit(null); if (x) onChange(x); }} /></td></tr>
        : <tr class={e.off ? 'off' : ''} data-entry={e.name}>
          <td>{e.bib !== null && !e.off ? <b>#{e.bib} </b> : null}{e.name}{e.birth_year ? <span class="muted small"> ({e.birth_year})</span> : null}
            <div class="small muted">{e.category} · {e.events.join(', ')}{e.off ? ' · ' + t('cl.off') : ''}</div></td>
          <td class="small hide-s">{e.fee ? !e.off && <>{money(e.fee, e.cur)} <span class={e.paid ? 'good' : 'muted'}>{t(e.paid ? 'cl.paid' : 'cl.unpaid')}</span></> : null}</td>
          <td class="small muted hide-s">{t('cl.by_' + e.by)}</td>
          <td class="nowrap">{e.can_edit && <Button size="small" onClick={() => setEdit(e.id)} data-edit>{t('cl.edit')}</Button>}</td></tr>)}</tbody></table></div>}</details>}
      {r.pays.map(p => <details class="acc-pay" data-vs={p.vs}><summary>{t('cl.pays')} · {t('cl.vs')} {p.vs} · {t('cl.count', { n: p.count })} · {money(p.amount, p.cur)}
        {p.due > 0 ? <> · <b>{t('cl.due')} {money(p.due, p.cur)}</b></> : <> · <span class="good">{t('cl.paid')}</span></>}</summary>
        {p.pay && <div class="row" style={{ alignItems: 'flex-start' }}>{p.pay.qr && <div><Qr text={p.pay.qr} /><small class="muted">{t('cl.qr')}</small></div>}
          <div class="kv small"><span>{t('cl.account')}</span><b>{p.pay.account}</b><span>IBAN</span><span>{p.pay.iban}</span><span>{t('cl.amount')}</span><b>{money(p.pay.amount, p.pay.cur)}</b>
            <span>{t('cl.vs')}</span><b>{p.pay.vs}</b><span>{t('cl.msg')}</span><span>{p.pay.msg}</span></div></div>}</details>)}
      {r.open && (pick ? <Picker r={r} ops={ops} onDone={x => { setPick(false); added(x); }} /> : fromFile ? <FileEntry r={r} ops={ops} onDone={x => { setFromFile(false); added(x); }} />
        : <div class="row"><Button variant="primary" onClick={() => setPick(true)} data-add>{t('cl.add')}</Button><Button onClick={() => setFromFile(true)} data-file>{t('cf.btn')}</Button></div>)}
      {r.cup && <Cup r={r} ops={ops} onChange={onChange} />}
    </section>
  );
}

function EntryEdit({ e, r, ops, onDone }: { e: Race['entries'][number]; r: Race; ops: ClubOps; onDone: (x: Race[] | null) => void }) {
  const [ev, setEv] = useState(e.events);
  const [code, setCode] = useState(e.code);
  const [busy, setBusy] = useState(false);
  const run = async (set: { events?: string[]; code?: string; off?: boolean }) => { setBusy(true); try { const x = await ops.entry(e.id, set); toast(t('cl.saved')); onDone(x); } catch (er) { toastErr(er); setBusy(false); } };
  return (
    <div class="stack" data-editing={e.name}>
      <b>{e.name}</b>
      <div class="row"><Select label={t('cl.cat')} name="code" value={code} onInput={setCode} options={r.codes.map(c => [c, c] as [string, string])} /></div>
      <Chips all={r.events} on={ev} set={setEv} />
      <div class="row">
        <Button size="small" variant="primary" busy={busy} onClick={() => run({ events: ev, code })} data-save>{t(e.off ? 'cl.back_in' : 'cl.save')}</Button>
        {!e.off && <Button size="small" variant="danger" busy={busy} onClick={async () => await ask(t('cl.withdraw_q', { n: e.name }), { danger: true }) && run({ off: true })} data-off>{t('cl.withdraw')}</Button>}
        <Button size="small" onClick={() => onDone(null)}>{t('cl.cancel')}</Button>
      </div>
    </div>
  );
}

type Row = { on: boolean; code: Item['code']; events: string[] };
type NewP = { first_name: string; last_name: string; gender: '' | 'M' | 'F'; birth_year: string; code: Item['code']; events: string[] };

function Picker({ r, ops, onDone }: { r: Race; ops: ClubOps; onDone: (x: Race[] | null) => void }) {
  const [ro, setRo] = useState<Roster | null>(null);
  const [def, setDef] = useState<string[]>(r.events.length === 1 ? [r.events[0].code] : []);
  const [rows, setRows] = useState<Record<string, Row>>({});
  const [news, setNews] = useState<NewP[]>([]);
  const [pay, setPay] = useState<'online' | 'cash'>(r.online ? 'online' : 'cash');
  const [cur, setCur] = useState<'CZK' | 'EUR'>('CZK');   // 2.9.53: měna startovného celé přihlášky klubu
  const [consent, setConsent] = useState(false);
  const [busy, setBusy] = useState(false);
  useEffect(() => { ops.roster(r.id).then(x => { setRo(x); setRows(Object.fromEntries(x.persons.map(p => [p.id, { on: false, code: p.code as Item['code'], events: [] }]))); }).catch(toastErr); }, [r.id]);
  if (!ro) return <p class="muted">…</p>;
  const sel = ro.persons.filter(p => rows[p.id]?.on);
  const n = sel.length + news.length;
  const submit = async () => {
    const items: Item[] = [...sel.map(p => ({ person_id: p.id, code: rows[p.id].code, events: rows[p.id].events.length ? rows[p.id].events : def })),
      ...news.map(x => ({ new: { first_name: x.first_name, last_name: x.last_name, gender: x.gender, birth_year: Number(x.birth_year) || 0 }, code: x.code, events: x.events.length ? x.events : def }))];
    setBusy(true);
    try { const res = await ops.enter(r.id, items, pay, consent, cur); toast(res.done.vs ? t('cl.done_vs', { n: res.done.count, vs: res.done.vs }) : t('cl.done', { n: res.done.count })); onDone(res.races); }
    catch (er) { toastErr(er); setBusy(false); }
  };
  const setRow = (id: string, x: Partial<Row>) => setRows({ ...rows, [id]: { ...rows[id], ...x } });
  return (
    <div class="stack club-pick" id="club-pick">
      <h3 style={{ margin: 0 }}>{t('cl.pick_h')}</h3>
      <p class="small muted">{t('cl.pick_lead')}</p>
      <div><b class="small">{t('cl.def_events')}</b><Chips all={r.events} on={def} set={setDef} /></div>
      <ul class="acc-list">{ro.persons.map(p => {
        const busyIn = p.in_race && !p.in_race.off;
        const row = rows[p.id];
        return <li class="stack" data-person={p.last_name + ' ' + p.first_name} style={{ gap: '4px' }}>
          <label class="check"><input type="checkbox" disabled={!!busyIn} checked={!!row?.on} onChange={e => setRow(p.id, { on: (e.target as HTMLInputElement).checked })} />
            <b>{p.last_name} {p.first_name}</b> <span class="muted small">{p.birth_year ?? ''}</span>{busyIn && <span class="badge">{t('cl.in_race', { n: p.in_race!.seq })}</span>}</label>
          {row?.on && <div class="row club-row"><select class="inp" aria-label={t('cl.cat')} value={row.code} onInput={e => setRow(p.id, { code: (e.target as HTMLSelectElement).value as Item['code'] })}>
            {CODES.filter(c => r.codes.includes(c)).map(c => <option value={c}>{c}</option>)}</select>
            <Chips all={r.events} on={row.events.length ? row.events : def} set={v => setRow(p.id, { events: v })} /></div>}
        </li>;
      })}</ul>
      {news.map((x, i) => <div class="card stack" data-new={i}>
        <div class="grid2">
          <Field label={t('cl.first')} name={'nf' + i} value={x.first_name} onInput={v => setNews(news.map((y, j) => j === i ? { ...y, first_name: v } : y))} />
          <Field label={t('cl.last')} name={'nl' + i} value={x.last_name} onInput={v => setNews(news.map((y, j) => j === i ? { ...y, last_name: v } : y))} />
          <Select label={t('cl.gender')} name={'ng' + i} value={x.gender} onInput={v => setNews(news.map((y, j) => j === i ? { ...y, gender: v as NewP['gender'] } : y))} options={[['', '—'], ['F', t('cl.F')], ['M', t('cl.M')]]} />
          <Field label={t('cl.year')} name={'ny' + i} type="number" inputMode="numeric" value={x.birth_year} onInput={v => setNews(news.map((y, j) => j === i ? { ...y, birth_year: v } : y))} />
        </div>
        <div class="row"><select class="inp" aria-label={t('cl.cat')} value={x.code} onInput={e => setNews(news.map((y, j) => j === i ? { ...y, code: (e.target as HTMLSelectElement).value as Item['code'] } : y))}>
          {CODES.filter(c => r.codes.includes(c)).map(c => <option value={c}>{c}</option>)}</select>
          <Chips all={r.events} on={x.events.length ? x.events : def} set={v => setNews(news.map((y, j) => j === i ? { ...y, events: v } : y))} />
          <span class="grow" /><Button size="small" onClick={() => setNews(news.filter((_, j) => j !== i))}>{t('cl.remove')}</Button></div>
      </div>)}
      <div><Button size="small" onClick={() => setNews([...news, { first_name: '', last_name: '', gender: '', birth_year: '', code: 'Open', events: [] }])} id="club-new">{t('cl.new')}</Button></div>
      {r.eur && <Select label={t('cl.cur')} name="currency" value={cur} onInput={v => setCur(v as 'CZK' | 'EUR')} options={[['CZK', t('cl.cur_czk')], ['EUR', t('cl.cur_eur')]]} />}
      {(cur === 'EUR' ? r.online_eur : r.online) && <Select label={t('cl.pay')} name="pay" value={pay} onInput={v => setPay(v as 'online' | 'cash')} options={[['online', t('cl.pay_online')], ['cash', t('cl.pay_cash')]]} />}
      <Check name="consent" label={t('cl.consent') + (r.consent_required ? ' ' + t('cl.consent_req') : '')} checked={consent} onChange={setConsent} />
      <div class="row"><Button variant="primary" busy={busy} disabled={!n} onClick={submit} id="club-submit">{t('cl.submit', { n })}</Button><Button onClick={() => onDone(null)}>{t('cl.cancel')}</Button></div>
    </div>
  );
}

const fileB64 = (f: File) => new Promise<{ name: string; data: string }>((ok, bad) => { const rd = new FileReader(); rd.onload = () => ok({ name: f.name, data: String(rd.result).replace(/^data:[^,]*,/, '') }); rd.onerror = () => bad(rd.error); rd.readAsDataURL(f); });
const ST_KIND: Record<string, string> = { new: 'good', update: 'warn', same: '', locked: 'off', check: 'warn', error: 'bad' };

/** Hromadná přihláška klubu ze souboru (2.9.15): šablona ČFSAS / CSV / tabulka z Excelu → náhled → uložení vybraných; chybějící vlastní přihlášky lze odhlásit. */
function FileEntry({ r, ops, onDone }: { r: Race; ops: ClubOps; onDone: (x: Race[] | null) => void }) {
  const [file, setFile] = useState<{ name: string; data: string } | null>(null);
  const [text, setText] = useState('');
  const [prev, setPrev] = useState<FPrev | null>(null);
  const [pick, setPick] = useState<number[]>([]);
  const [off, setOff] = useState<string[]>([]);
  const [pay, setPay] = useState<'online' | 'cash'>(r.online ? 'online' : 'cash');
  const [consent, setConsent] = useState(false);
  const [busy, setBusy] = useState(false);
  const src = (): FSrc => file ? { file } : { text };
  const preview = async () => {
    setBusy(true);
    try {
      const p = await ops.fprev(r.id, src(), consent);
      setPrev(p); setPick(p.rows.filter(x => x.status === 'new' || x.status === 'update' || x.status === 'check').map(x => x.row)); setOff([]);
      if (p.consent === true) setConsent(true);
    } catch (e) { toastErr(e); setPrev(null); } finally { setBusy(false); }
  };
  const save = async () => {
    setBusy(true);
    try { const x = await ops.fsave(r.id, src(), pick, off, pay, consent); toast(t('cf.done', { c: x.done.created, u: x.done.updated, o: x.done.off }) + (x.done.vs ? ' ' + t('cl.vs') + ' ' + x.done.vs : '')); onDone(x.races); }
    catch (e) { toastErr(e); setBusy(false); }
  };
  const tpl = async () => {
    try {
      const x = await ops.tpl(); const bin = atob(x.data); const u8 = new Uint8Array(bin.length); for (let i = 0; i < bin.length; i++) u8[i] = bin.charCodeAt(i);
      const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([u8], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })); a.download = x.name; document.body.appendChild(a); a.click(); a.remove();
    } catch (e) { toastErr(e); }
  };
  const can = (s: string) => s === 'new' || s === 'update' || s === 'check';
  const n = pick.length + off.length;
  return (
    <div class="stack club-file" id="club-file">
      <h3 style={{ margin: 0 }}>{t('cf.h')}</h3>
      <p class="small muted" style={{ margin: 0 }}>{t('cf.lead')}</p>
      <div class="row"><label class="field grow" for="cf-file"><span>{t('cf.file')}</span>
        <input id="cf-file" type="file" accept=".xlsx,.csv,.txt" onChange={async e => { const f = (e.target as HTMLInputElement).files?.[0]; setFile(f ? await fileB64(f) : null); setPrev(null); }} /></label>
        <Button size="small" onClick={tpl} id="cf-tpl">{t('cf.tpl')}</Button></div>
      {!file && <TextArea label={t('cf.paste')} name="cf_text" value={text} onInput={v => { setText(v); setPrev(null); }} rows={4} />}
      <div class="row"><Button busy={busy} disabled={!file && !text.trim()} onClick={preview} id="cf-preview">{t('cf.preview')}</Button><Button onClick={() => onDone(null)}>{t('cl.cancel')}</Button></div>
      {prev && <>
        <p class="small" style={{ margin: 0 }}>{Object.entries(prev.counts).map(([k, v]) => `${t('cf.st_' + k)}: ${v}`).join(' · ')}</p>
        <div class="tblwrap"><table class="table club-tbl small" id="cf-rows"><tbody>{prev.rows.map(x => <tr class={can(x.status) ? '' : 'off'} data-row={x.row}>
          <td><input type="checkbox" disabled={!can(x.status)} checked={pick.includes(x.row)} aria-label={x.name}
            onChange={e => setPick((e.target as HTMLInputElement).checked ? [...pick, x.row] : pick.filter(y => y !== x.row))} /></td>
          <td><b>{x.name}</b>{x.birth_year ? <span class="muted"> ({x.birth_year})</span> : null}<div class="muted">{x.group}{x.events.length ? ' · ' + x.events.join(', ') : ''}</div>
            {x.changes.length > 0 && <div>{x.changes.join(' · ')}</div>}{x.msg.length > 0 && <div class={x.status === 'error' ? 'bad' : 'muted'}>{x.msg.join(' ')}</div>}</td>
          <td class="nowrap"><span class={'badge ' + (ST_KIND[x.status] ?? '')}>{t('cf.st_' + x.status)}</span></td></tr>)}</tbody></table></div>
        {prev.missing.length > 0 && <div class="stack" id="cf-missing" style={{ gap: '4px' }}><b class="small">{t('cf.missing')}</b>
          {prev.missing.map(m => <Check label={`#${m.seq} ${m.name}`} checked={off.includes(m.id)} onChange={v => setOff(v ? [...off, m.id] : off.filter(y => y !== m.id))} />)}</div>}
        {r.online && <Select label={t('cl.pay')} name="cf_pay" value={pay} onInput={v => setPay(v as 'online' | 'cash')} options={[['online', t('cl.pay_online')], ['cash', t('cl.pay_cash')]]} />}
        <Check name="cf_consent" label={t('cl.consent') + (r.consent_required ? ' ' + t('cl.consent_req') : '')} checked={consent} onChange={setConsent} />
        <div class="row"><Button variant="primary" busy={busy} disabled={!n} onClick={save} id="cf-save">{t('cf.save', { n })}</Button></div>
      </>}
    </div>
  );
}

function Cup({ r, ops, onChange }: { r: Race; ops: ClubOps; onChange: (r: Race[]) => void }) {
  const c = r.cup!;
  const [ids, setIds] = useState(c.ids);
  const [busy, setBusy] = useState(false);
  return (
    <details class="stack" id="club-cup"><summary><b>{t('cl.cup')}</b> ({c.ids.length}/{c.max})</summary>
      <p class="small muted">{t('cl.cup_lead', { n: c.max, d: c.discs.join(', ') })}</p>
      {c.cand.map(x => <label class="check"><input type="checkbox" disabled={!c.can_edit || x.why !== ''} checked={ids.includes(x.id)}
        onChange={e => setIds((e.target as HTMLInputElement).checked ? [...ids, x.id] : ids.filter(i => i !== x.id))} /> {x.name} <span class="muted small">{x.cat}{x.why ? ' · ' + x.why : ''}</span></label>)}
      {c.can_edit && <div><Button size="small" busy={busy} onClick={async () => { setBusy(true); try { onChange(await ops.team(r.id, ids)); toast(t('cl.saved')); } catch (e) { toastErr(e); } finally { setBusy(false); } }}>{t('cl.cup_save')}</Button></div>}
    </details>
  );
}

/* ---------- Můj klub v účtu závodníka ---------- */

export function CoachPanel() {
  const [d, setD] = useState<Ret<'racerClub'> | null>(null);
  const [tab, setTab] = useState<'races' | 'results'>('races');
  const load = (club_id?: string) => call('racerClub', club_id ? { club_id } : {}).then(setD).catch(toastErr);
  useEffect(() => { load(); }, []);
  if (!d) return <p class="muted">…</p>;
  const cid = d.club?.id ?? '';
  const ops: ClubOps = {
    roster: race_id => call('racerClubRoster', { club_id: cid, race_id }),
    enter: async (race_id, items, pay, consent, currency) => { const x = await call('racerClubEnter', { club_id: cid, race_id, items, pay, consent, currency }); setD(x.club); return { done: x.done, races: x.club.races }; },
    entry: async (id, set) => { const x = await call('racerClubEntry', { club_id: cid, id, set }); setD(x); return x.races; },
    team: async (race_id, ids) => { const x = await call('racerClubTeam', { club_id: cid, race_id, ids }); setD(x); return x.races; },
    tpl: () => call('racerClubFileTemplate', { club_id: cid }),
    fprev: (race_id, src, consent) => call('racerClubFilePreview', { club_id: cid, race_id, ...src, consent }),
    fsave: async (race_id, src, pick, off, pay, consent) => { const x = await call('racerClubFileSave', { club_id: cid, race_id, ...src, pick, off, pay, consent }); setD(x.club); return { done: x.done, races: x.club.races }; },
  };
  return (
    <div class="stack" id="coach">
      {d.club ? <>
        <div class="row"><h2 class="grow" style={{ margin: 0 }} id="coach-club">{d.club.name}</h2>
          {d.clubs.length > 1 && <select class="inp" aria-label={t('cl.club')} value={cid} onInput={e => load((e.target as HTMLSelectElement).value)}>{d.clubs.map(c => <option value={c.id}>{c.name}</option>)}</select>}</div>
        <div class="chips" role="tablist">{(['races', 'results'] as const).map(k => <button type="button" role="tab" class={'chip' + (tab === k ? ' on' : '')} aria-selected={tab === k} data-tab={k} onClick={() => setTab(k)}>{t('cl.' + k)}</button>)}</div>
        {tab === 'races' ? <ClubRaces races={d.races} ops={ops} onChange={races => setD({ ...d, races })} /> : <Results clubId={cid} club={d.club.name} />}
      </> : <p class="muted">{t('cl.lead')}</p>}
      <Request d={d} onChange={setD} />
    </div>
  );
}

function Request({ d, onChange }: { d: Ret<'racerClub'>; onChange: (x: Ret<'racerClub'>) => void }) {
  const [club, setClub] = useState('');
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const send = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErr('');
    try { onChange(await call('racerCoachRequest', { club, note })); setClub(''); setNote(''); toast(t('cl.sent')); }
    catch (x) { setErr((x as { fields?: Record<string, string> }).fields?.club ?? ''); toastErr(x); } finally { setBusy(false); }
  };
  const form = <form class="stack" onSubmit={send} id="coach-req">
    <Field label={t('cl.club')} name="club" value={club} onInput={setClub} list="club-names" error={err} autoComplete="off" />
    <datalist id="club-names">{d.club_names.map(n => <option value={n} />)}</datalist>
    <TextArea label={t('cl.note')} name="note" value={note} onInput={setNote} rows={2} />
    <div><Button type="submit" busy={busy} disabled={!club.trim()}>{t('cl.send')}</Button></div>
  </form>;
  return (
    <section class="card stack" id="coach-reqs">
      {d.clubs.length ? <details><summary>{t('cl.req_more')}</summary>{form}</details> : <><h2 style={{ margin: 0 }}>{t('cl.req_h')}</h2>{form}</>}
      {d.requests.length > 0 && <div class="small"><b>{t('cl.reqs')}</b><ul class="acc-list">{d.requests.map(r => <li>{r.club} · <span class={r.status === 'active' ? 'good' : 'muted'}>{t('cl.st_' + r.status)}</span>
        {r.answer && <div class="muted">{r.answer}</div>}</li>)}</ul></div>}
    </section>
  );
}

function Results({ clubId, club }: { clubId: string; club: string }) {
  const y = new Date().getFullYear();
  const [from, setFrom] = useState(`${y}-01-01`);
  const [to, setTo] = useState(`${y}-12-31`);
  const [d, setD] = useState<Ret<'racerClubResults'> | null>(null);
  const load = () => call('racerClubResults', { club_id: clubId, from, to }).then(setD).catch(toastErr);
  useEffect(() => { load(); }, [clubId]);
  const csv = () => {
    if (!d) return;
    const q = (v: unknown) => '"' + String(v ?? '').replace(/"/g, '""') + '"';
    const lines = [[t('cl.date'), t('cl.race'), t('cl.disc'), t('cl.cat'), t('cl.name'), t('cl.place'), t('cl.res')].map(q).join(';'),
      ...d.rows.map(r => [r.date, r.race, r.disc, r.grp, r.name, r.place ?? r.st, r.res].map(q).join(';'))];
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv' }));
    a.download = `vysledky-${club.toLowerCase().replace(/[^a-z0-9]+/g, '-')}-${from}-${to}.csv`; document.body.appendChild(a); a.click(); a.remove();
  };
  return (
    <section class="card stack" id="coach-results">
      <div class="row"><Field label={t('cl.from')} name="from" type="date" value={from} onInput={setFrom} /><Field label={t('cl.to')} name="to" type="date" value={to} onInput={setTo} />
        <Button onClick={load}>{t('cl.show')}</Button>{d && d.rows.length > 0 && <Button onClick={csv}>{t('cl.csv')}</Button>}</div>
      {d && <>
        <div class="pf-stats" style={{ justifyContent: 'flex-start' }}><div><b>{d.stats.races}</b><span>{t('cl.r_races')}</span></div><div><b>{d.stats.starts}</b><span>{t('cl.r_starts')}</span></div>
          <div><b>{d.stats.athletes}</b><span>{t('cl.r_ath')}</span></div><div><b>{d.stats.wins}</b><span>{t('cl.r_wins')}</span></div><div><b>{d.stats.podiums}</b><span>{t('cl.r_pod')}</span></div></div>
        {!d.rows.length ? <p class="muted">{t('cl.r_none')}</p> : <div class="tblwrap"><table class="table res"><thead><tr><th>{t('cl.date')}</th><th>{t('cl.race')}</th><th>{t('cl.disc')}</th>
          <th class="hide-s">{t('cl.cat')}</th><th>{t('cl.name')}</th><th class="num">{t('cl.place')}</th><th class="hide-s">{t('cl.res')}</th></tr></thead>
          <tbody>{d.rows.map(r => <tr><td class="nowrap small muted">{fmtDate(r.date)}</td><td><a href={`zavod.php?z=${encodeURIComponent(r.slug)}`}>{r.race}</a></td><td class="small">{r.disc}</td>
            <td class="hide-s small">{r.grp}</td><td>{r.name}</td><td class="num">{r.place !== null ? <b>{r.place}.</b> : r.st}{!r.final && <small class="muted"> *</small>}</td><td class="hide-s small">{r.res}</td></tr>)}</tbody></table></div>}
        {d.rows.some(r => !r.final) && <p class="small muted">* {t('cl.prov')}</p>}
      </>}
    </section>
  );
}

/* ---------- odkaz pro klub (klub.php?k=…) ---------- */

export function ClubLinkPage({ k }: { k: string }) {
  const [d, setD] = useState<Ret<'clubLinkGet'> | null>(null);
  const [err, setErr] = useState('');
  useEffect(() => { call('clubLinkGet', { k }).then(x => { setD(x); document.title = x.club; }).catch(e => setErr(e.message)); }, [k]);
  const ops: ClubOps = {
    roster: () => call('clubLinkRoster', { k }),
    enter: async (_r, items, pay, consent, currency) => { const x = await call('clubLinkEnter', { k, items, pay, consent, currency }); setD(x.link); return { done: x.done, races: x.link.races }; },
    entry: async (id, set) => { const x = await call('clubLinkEntry', { k, id, set }); setD(x); return x.races; },
    team: async (_r, ids) => { const x = await call('clubLinkTeam', { k, ids }); setD(x); return x.races; },
    tpl: () => call('clubLinkFileTemplate', { k }),
    fprev: (_r, src, consent) => call('clubLinkFilePreview', { k, ...src, consent }),
    fsave: async (_r, src, pick, off, pay, consent) => { const x = await call('clubLinkFileSave', { k, ...src, pick, off, pay, consent }); setD(x.link); return { done: x.done, races: x.link.races }; },
  };
  return <><PubTop /><main class="wrap stack acct" id="club-link">
    {err ? <p class="banner bad">{err}</p> : !d ? <p class="muted">…</p> : <>
      <h1 style={{ margin: 0 }}>{t('cl.link_h', { c: d.club })}</h1>
      <p class="small muted">{t('cl.link_lead', { c: d.club, d: new Date(d.expires_at * 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') })}</p>
      <ClubRaces races={d.races} ops={ops} onChange={races => setD({ ...d, races })} />
    </>}
  </main><Toaster /></>;
}
