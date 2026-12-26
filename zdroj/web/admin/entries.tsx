import { homeNat, natOf } from '../shared/home';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'preact/hooks';
import { call, type Args, type Ret } from '../shared/api';
import { Flag } from '../shared/flag';
import { addTexts, lang, t } from '../shared/i18n';
import { Badge, Bib, Button, Check, Field, fieldErrors, Select, Sheet, TextArea, toast, toastErr } from '../shared/ui';
import { inkOn } from '../shared/color';
import { eurOn, evName, raceYear, type Race } from './races';
import { PageHead, Stat } from './shell';
import { MessageSheet } from './message';
import { Icon } from './icons';
import { EntryStatus, openEntry } from './kit';
import { BulkSheet, ByNumbersSheet, EditSheet, RankingSheet, undoBulkEdit } from './entrytools';
import { PaySheet, printPayments, printReceipts } from './payments';
import { status } from './store';
import { StartListSheet } from './startlist';
import { missText } from './desk';
import { GdprSheet } from './gdpr';

/**
 * Registrace (2.7.0): dlaždice (přihlášení, ke kontrole, nezaplaceno, bez čísla, bez souhlasu) jako rychlé filtry, filtry a řazení,
 * seskupení do kategorií, hromadné akce. Platby jsou druhý pohled Registrace (#race/<id>/entries/pay).
 */
addTexts({ 'pk.label': 'Najít v databázi závodníků', 'pk.ph': 'jméno, ročník, klub nebo členské číslo', 'pk.hint': 'Od 2 znaků. Šipky a Enter vyberou, Esc zavře. Kdo v databázi není, zadejte níže jako nového.',
  'pk.none': 'Nikoho takového v databázi nemáme.', 'pk.new': '＋ Zadat nového závodníka', 'pk.new2': '＋ Nikdo z nich – zadat nového závodníka', 'pk.in': 'už přihlášen(a) #{n}', 'pk.in_t': 'Otevřít jeho přihlášku',
  'pk.member': 'člen', 'pk.last': 'naposledy {r}', 'pk.picked': 'z databáze závodníků – údaje předvyplněny. Jméno, ročník a pohlaví opravuje správce v Závodníci.', 'pk.undo': 'Zrušit výběr' },
  { 'pk.label': 'Find in the competitor database', 'pk.ph': 'name, year, club or member number', 'pk.hint': 'From 2 characters. Arrows and Enter pick, Esc closes. Anyone not in the database, enter below as new.',
  'pk.none': 'Nobody like that in the database.', 'pk.new': '＋ Enter a new competitor', 'pk.new2': '＋ None of them – enter a new competitor', 'pk.in': 'already entered #{n}', 'pk.in_t': 'Open their entry',
  'pk.member': 'member', 'pk.last': 'last {r}', 'pk.picked': 'from the competitor database – details filled in. Name, year and gender are corrected by an administrator in Competitors.', 'pk.undo': 'Cancel selection' });
addTexts({ 'chk.ok': 'Údaje jsou správně', 'chk.ok_done': 'Údaje ověřeny – přihláška je v pořádku.' }, { 'chk.ok': 'Details are correct', 'chk.ok_done': 'Details verified – the entry is OK.' });
addTexts({ 'rg.nopres': 'neprezentováno', 'rg.notready': 'nepřipraveno ke startu', 'rg.pres_n': 'Prezentováno: {n}.', 'rg.unpres_n': 'Prezentace zrušena: {n}.', 'rg.gdpr': 'Podpisový arch GDPR' },
  { 'rg.nopres': 'not checked in', 'rg.notready': 'not ready to start', 'rg.pres_n': 'Checked in: {n}.', 'rg.unpres_n': 'Check-in cancelled: {n}.', 'rg.gdpr': 'GDPR signature sheet' });
addTexts({ 'en.bibs_perm': 'Přidělit stálá čísla', 'en.bibs_perm_hint': 'Majitelům stálých čísel jejich stálé číslo; ostatní zůstanou bez čísla (čísla se přidělí v registraci).', 'en.bibs_all': 'Přidělit čísla všem' },
  { 'en.bibs_perm': 'Assign permanent numbers', 'en.bibs_perm_hint': 'Owners of permanent numbers get theirs; others stay without a number (assigned at registration).', 'en.bibs_all': 'Assign numbers to all' });
addTexts({ 'bq.saved': 'Číslo {n}: {a}.', 'bq.cleared': '{a} bez čísla.', 'bq.swapped': 'Prohozeno: {a} má {n}, {b} má {m}.', 'bq.perm_off': 'Jiné než stálé {p} – jen pro tento závod.',
  'bq.undo': 'Vrátit', 'bq.undone': 'Vráceno.', 'bq.bad': 'Číslo 1 až 9999 (prázdné = bez čísla).', 'bq.label': 'Startovní číslo – {a}', 'bq.perm': 'stálé č. {p}', 'bq.click': 'Změnit číslo',
  'bq.dup': 'Číslo {n} má {b}.', 'bq.dup_gets': 'Prohodit: {b} dostane {m}.', 'bq.swap': 'Prohodit' },
  { 'bq.saved': 'Bib {n}: {a}.', 'bq.cleared': '{a} without a bib.', 'bq.swapped': 'Swapped: {a} has {n}, {b} has {m}.', 'bq.perm_off': 'Other than permanent {p} – this race only.',
  'bq.undo': 'Undo', 'bq.undone': 'Undone.', 'bq.bad': 'Number 1 to 9999 (empty = no bib).', 'bq.label': 'Start number – {a}', 'bq.perm': 'perm. {p}', 'bq.click': 'Change the number',
  'bq.dup': 'Number {n} belongs to {b}.', 'bq.dup_gets': 'Swap: {b} gets {m}.', 'bq.swap': 'Swap' });
addTexts({ 'f.currency': 'Měna startovného', 'f.currency_hint': 'Ceník v měně; platba v € má SEPA QR.', 'cur.czk': 'Kč', 'cur.eur': '€ (eura)' },
  { 'f.currency': 'Entry fee currency', 'f.currency_hint': 'Price list in that currency; € payments have a SEPA QR.', 'cur.czk': 'CZK', 'cur.eur': '€ (euro)' });
addTexts({
  'rg.title': 'Registrace', 'rg.v_list': 'Přihlášky', 'rg.v_pay': 'Platby', 'rg.entered': 'přihlášených', 'rg.check': 'ke kontrole', 'rg.unpaid': 'nezaplaceno', 'rg.nobib': 'bez čísla',
  'rg.nocons': 'bez souhlasu se zveřejněním', 'rg.cancelled': 'odhlášených', 'rg.club_all': 'Všechny kluby', 'rg.sort': 'Řadit', 'rg.s_bib': 'Řadit: číslo', 'rg.s_name': 'Řadit: jméno',
  'rg.s_club': 'Řadit: klub', 'rg.s_new': 'Řadit: nejnovější', 'rg.group': 'Seskupit do kategorií', 'rg.g_all': 'Muži i ženy', 'rg.g_M': 'Muži', 'rg.g_F': 'Ženy', 'rg.sub': 'Podkat.',
  'rg.nat': 'Stát', 'rg.nat_def': 'výchozí', 'rg.startlist': 'Startovní listina', 'rg.export': 'Export', 'rg.add': '+ Nový závodník', 'rg.no_cat': 'Bez kategorie', 'rg.free': 'zdarma', 'rg.badbib': 'neplatné číslo', 'en.perm': 'Stálé číslo {n} z evidence závodníků.', 'pk.perm': 'st. č. {n}', 'en.perm_off': 'Jiné číslo pro tento závod (stálé zůstane volné)', 'rg.keys': 'klepnutí detail vpravo · dvojklik nebo Enter karta · ↑ ↓ pohyb · mezerník vybrat · / hledat · Esc zavřít · číslo: klepnutí na číslo, F2 nebo rovnou číslice (Enter uloží a jde na další) · P prezentace',
  'f.chip': 'Čip', 'ed.title': 'Detail závodníka', 'ed.close': 'Zavřít detail (Esc)', 'ed.noclub': 'bez klubu', 'ed.price': 'cena?', 'ed.member': 'člen', 'ed.age': '{n} let', 'ed.perm': 'Stálé číslo', 'ed.perm_off': 'jiné číslo pro tento závod',
  'ed.consents': 'Souhlasy', 'ed.c_pub': 'zveřejnění jména', 'ed.c_gdpr': 'zpracování údajů', 'ed.c_photo': 'fotka', 'ed.entered': 'Přihlášen', 'ed.edit': 'Upravit', 'ed.unpay': 'Zrušit platbu', 'ed.rcpt': 'Potvrzení',
  'ed.hint': 'Dvojklik na řádek nebo Enter otevře kartu přímo, šipky přepínají závodníky, Esc zavře panel.',
  'pay.due': 'Předepsáno', 'pay.n': '{n} závodníků', 'pay.paid': 'Zaplaceno', 'pay.how': 'převodem {o} · hotově {c}{k}', 'pay.unpaid': 'Nezaplaceno', 'pay.unpaid_n': '{n} závodníků',
  'pay.free': 'Osvobozeno', 'pay.free_s': 'startovné 0', 'pay.search': 'Hledat jméno, VS…', 'pay.st_all': 'Vše', 'pay.st_yes': 'Zaplacené', 'pay.st_no': 'Nezaplacené',
  'pay.m_all': 'Každý způsob', 'pay.m_online': 'převodem', 'pay.m_cash': 'hotově', 'pay.m_none': 'neuvedeno', 'pay.h_transfer': 'převodem', 'pay.h_cash': 'hotově', 'pay.h_card': 'kartou', 'pay.paid_how': 'Uhrazeno', 'pay.planned': 'Zvolený způsob', 'pay.how_all': 'Každá úhrada', 'pay.b_transfer': 'Převodem', 'pay.b_cash': 'Hotově', 'pay.who': 'Závodník', 'pay.fee': 'Startovné', 'pay.method': 'Způsob',
  'pay.vs': 'VS', 'pay.how_def': 'podle zvoleného způsobu', 'pay.at': 'Datum platby', 'pay.b_qr': 'QR platba', 'pay.b_rcpt': 'Potvrzení o zaplacení', 'pay.b_shared': 'Společná platba', 'pay.b_shared_t': 'Vybraní dostanou společný variabilní symbol', 'pay.b_noshared': 'Zrušit společnou', 'pay.shared_set': 'Společná platba – VS {v}.', 'pay.shared_off': 'Společná platba zrušena.', 'pay.spol': 'spol.', 'pay.shared_t': 'společná platba', 'pay.st_missing': 'Cena neurčena', 'pay.qr_entry': 'QR platba', 'pay.after': 'Přihlášeno – startovné {a}', 'pay.after_s': 'Jak závodník zaplatí?', 'pay.after_cash': '✓ Zaplaceno hotově', 'pay.after_later': 'Později', 'pay.state': 'Zaplaceno', 'pay.mark': 'Zaplaceno', 'pay.undo': 'zrušit', 'pay.print': 'Tisk přehledu plateb', 'pay.done': 'Označeno jako zaplacené.', 'pay.undone': 'Platba zrušena.',
}, {
  'rg.title': 'Registration', 'rg.v_list': 'Entries', 'rg.v_pay': 'Payments', 'rg.entered': 'entered', 'rg.check': 'to check', 'rg.unpaid': 'unpaid', 'rg.nobib': 'no bib',
  'rg.nocons': 'no consent to publish', 'rg.cancelled': 'cancelled', 'rg.club_all': 'All clubs', 'rg.sort': 'Sort', 'rg.s_bib': 'Sort: bib', 'rg.s_name': 'Sort: name',
  'rg.s_club': 'Sort: club', 'rg.s_new': 'Sort: newest', 'rg.group': 'Group by category', 'rg.g_all': 'Men and women', 'rg.g_M': 'Men', 'rg.g_F': 'Women', 'rg.sub': 'Subcat.',
  'rg.nat': 'Country', 'rg.nat_def': 'default', 'rg.startlist': 'Start list', 'rg.export': 'Export', 'rg.add': '+ New competitor', 'rg.no_cat': 'No category', 'rg.free': 'free', 'rg.badbib': 'invalid number', 'en.perm': 'Permanent number {n} from the athlete register.', 'pk.perm': 'perm. {n}', 'en.perm_off': 'Different number for this race (the permanent one stays free)', 'rg.keys': 'click details on the right · double-click or Enter card · ↑ ↓ move · Space select · / search · Esc close · bib: click the number, F2 or just type digits (Enter saves and moves on) · P check-in',
  'f.chip': 'Chip', 'ed.title': 'Athlete details', 'ed.close': 'Close details (Esc)', 'ed.noclub': 'no club', 'ed.price': 'price?', 'ed.member': 'member', 'ed.age': '{n} years', 'ed.perm': 'Permanent number', 'ed.perm_off': 'different number for this race',
  'ed.consents': 'Consents', 'ed.c_pub': 'publishing name', 'ed.c_gdpr': 'data processing', 'ed.c_photo': 'photo', 'ed.entered': 'Entered', 'ed.edit': 'Edit', 'ed.unpay': 'Cancel payment', 'ed.rcpt': 'Receipt',
  'ed.hint': 'Double-click a row or press Enter to open the card, arrows switch athletes, Esc closes the panel.',
  'pay.due': 'Due', 'pay.n': '{n} competitors', 'pay.paid': 'Paid', 'pay.how': 'transfer {o} · cash {c}{k}', 'pay.unpaid': 'Unpaid', 'pay.unpaid_n': '{n} competitors',
  'pay.free': 'Exempt', 'pay.free_s': 'fee 0', 'pay.search': 'Search name, ref…', 'pay.st_all': 'All', 'pay.st_yes': 'Paid', 'pay.st_no': 'Unpaid',
  'pay.m_all': 'Any method', 'pay.m_online': 'transfer', 'pay.m_cash': 'cash', 'pay.m_none': 'not set', 'pay.h_transfer': 'by transfer', 'pay.h_cash': 'in cash', 'pay.h_card': 'by card', 'pay.paid_how': 'Paid', 'pay.planned': 'Chosen method', 'pay.how_all': 'Any payment', 'pay.b_transfer': 'Transfer', 'pay.b_cash': 'Cash', 'pay.who': 'Competitor', 'pay.fee': 'Fee', 'pay.method': 'Method',
  'pay.vs': 'Ref.', 'pay.how_def': 'by chosen method', 'pay.at': 'Payment date', 'pay.b_qr': 'QR payment', 'pay.b_rcpt': 'Receipt', 'pay.b_shared': 'Joint payment', 'pay.b_shared_t': 'The selected get a common payment reference', 'pay.b_noshared': 'Cancel joint', 'pay.shared_set': 'Joint payment – ref. {v}.', 'pay.shared_off': 'Joint payment cancelled.', 'pay.spol': 'joint', 'pay.shared_t': 'joint payment', 'pay.st_missing': 'Price not set', 'pay.qr_entry': 'QR payment', 'pay.after': 'Entered – fee {a}', 'pay.after_s': 'How will the competitor pay?', 'pay.after_cash': '✓ Paid in cash', 'pay.after_later': 'Later', 'pay.state': 'Paid', 'pay.mark': 'Paid', 'pay.undo': 'undo', 'pay.print': 'Print payments', 'pay.done': 'Marked as paid.', 'pay.undone': 'Payment cancelled.',
});

type Entry = Ret<'entriesList'>[number];
type Club = Ret<'clubsList'>[number];
const norm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
const catName = (c: Race['categories'][number]) => (lang.value === 'en' && c.name_en) || c.name;
export const money = (v: number, cur = 'CZK') => v.toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') + (cur === 'EUR' ? ' €' : ' Kč');
/** 2.9.53: součet startovného po měnách – „1 200 Kč + 40 €“ (koruny a eura se nesčítají) */
export const moneySum = (l: { fee: { amount: number | null; cur: string } }[], f: (e: { fee: { amount: number | null; cur: string } }) => number = e => e.fee.amount ?? 0) => {
  let czk = 0, eur = 0;
  for (const e of l) { if (e.fee.cur === 'EUR') eur += f(e); else czk += f(e); }
  return [czk || !eur ? money(czk) : '', eur ? money(eur, 'EUR') : ''].filter(Boolean).join(' + ');
};

/** Podkategorie podle věku v roce závodu (Domain\Fees::subcategory). */
export function subOf(code: string, by: number | null, year: number): string {
  if (!by) return code;
  const age = year - by;
  if (code === 'Děti') return age <= 9 ? 'Děti 9' : age <= 12 ? 'Děti 12' : 'Děti';
  if (code === 'Open') return age <= 18 ? 'Junior' : age >= 60 ? 'Veterán 60+' : age >= 50 ? 'Senior 50+' : age >= 40 ? 'Master 40+' : 'Open';
  return code;
}
const SUB_COLOR: Record<string, string> = { 'Děti 9': '#f8a5a5', 'Děti 12': '#f9c09e', 'Děti': '#fde68a', 'Junior': '#a5d8ff', 'Open': '#e2e8f0', 'Master 40+': '#c3cbff',
  'Senior 50+': '#dcc7ff', 'Veterán 60+': '#f9c4e1', 'Sport': '#b7f0c8', 'ParaSup': '#9ff0e0', 'Prone': '#fed7aa' };
const SUB_EN: Record<string, string> = { 'Děti 9': 'Kids 9', 'Děti 12': 'Kids 12', 'Děti': 'Kids', 'Senior 50+': 'Senior 50+', 'Veterán 60+': 'Veteran 60+' };
export function SubBadge({ sub }: { sub: string }) {
  const c = SUB_COLOR[sub] ?? '#e2e8f0';
  return <span class="subb" style={{ background: c, color: inkOn(c) }}>{lang.value === 'en' ? SUB_EN[sub] ?? sub : sub}</span>;
}
export const DiscChips = ({ codes }: { codes: string[] }) => <span class="dchips">{codes.map(c => <span class="dchip">{c === 'L' ? 'LD' : c}</span>)}</span>;

function RegHead({ race, view, onAdd }: { race: Race; view: 'list' | 'pay'; onAdd: () => void }) {
  const [msg, setMsg] = useState(false);
  if (race.fed_view) return <PageHead title={t('rg.title')} />;
  return (
    <PageHead title={t('rg.title')}>
      {status.value?.me.user && <Button onClick={() => setMsg(true)} id="ms-open"><Icon name="mail" size={16} /> {t('ms.btn')}</Button>}
      {msg && <MessageSheet race={race} onClose={() => setMsg(false)} />}
      <div class="seg" role="group" id="rg-views">
        <a href={`#race/${race.id}/entries`} class={view === 'list' ? 'on' : ''} aria-current={view === 'list' ? 'page' : undefined} id="rg-list">{t('rg.v_list')}</a>
        <a href={`#race/${race.id}/entries/pay`} class={view === 'pay' ? 'on' : ''} aria-current={view === 'pay' ? 'page' : undefined} id="rg-pay">{t('rg.v_pay')}</a>
      </div>
      <Button variant="primary" onClick={onAdd} id="en-add">{t('rg.add')}</Button>
    </PageHead>
  );
}

type Quick = '' | 'check' | 'unpaid' | 'nobib' | 'badbib' | 'nocons' | 'cancelled' | 'nopres' | 'notready';

// 2.9.94: záložka Registrace → Prezentace (stolek, 2.9.89) zrušena – prezentuje se v tabulce (P, hromadně); stolek zůstává jen pro PIN Prezentace

export function EntriesTab({ race, rows, reload, patch }: { race: Race; rows: Entry[] | null; reload: () => void; patch?: (rows: Entry[]) => void }) {
  const [clubs, setClubs] = useState<Club[]>([]);
  const [q, setQ] = useState('');
  const [cat, setCat] = useState('');
  const [ev, setEv] = useState('');
  const [gender, setGender] = useState('');
  const [club, setClub] = useState('');
  const [sort, setSort] = useState('bib');
  const [grouped, setGrouped] = useState(true);
  const [quick, setQuick] = useState<Quick>('');
  const [edit, setEdit] = useState<Entry | 'new' | null>(null);
  const [sel, setSel] = useState<Set<string>>(new Set());
  const [tool, setTool] = useState<'' | 'bulk' | 'rank' | 'edit' | 'nums'>('');
  const [sl, setSl] = useState(false);
  const [gd, setGd] = useState(false);   // 2.9.89: podpisový arch GDPR (jako 0.21)
  const [undo, setUndo] = useState<Ret<'entriesEditUndoState'>>(null);   // 2.9.96: vrátit hromadnou úpravu (do hodiny)
  useEffect(() => { if (!race.fed_view) call('entriesEditUndoState', { race_id: race.id }).then(setUndo).catch(() => {}); }, [race.id, rows]);
  useEffect(() => { call('clubsList').then(setClubs).catch(() => {}); }, []);
  const year = raceYear(race);
  const cats = useMemo(() => Object.fromEntries(race.categories.map(c => [c.id, c])), [race]);
  const groups = useMemo(() => Object.fromEntries(race.groups.map(g => [g.id, g])), [race]);
  const all = rows ?? [];
  const act = all.filter(e => e.status !== 'cancelled');
  const counts = {
    check: act.filter(e => e.status === 'check').length, unpaid: act.filter(e => !e.paid && (e.fee.amount ?? 0) > 0).length, nobib: act.filter(e => e.bib === null).length,
    badbib: act.filter(e => !!e.bib_warn).length,   // 2.9.65
    nocons: act.filter(e => !e.consent_publish).length, cancelled: all.length - act.length,
    nopres: act.filter(e => !e.present_at).length, notready: act.filter(e => (e.ready_miss ?? []).length > 0).length,   // 2.9.89
  };
  const rcfg = ((race.settings as { ready?: { bib?: boolean; paid?: boolean; present?: boolean } }).ready) ?? {};
  const readyOn = !!(rcfg.bib || rcfg.paid || rcfg.present);
  const clubNames = useMemo(() => [...new Set(all.map(e => e.person.club).filter(Boolean) as string[])].sort((a, b) => a.localeCompare(b, 'cs')), [rows]);
  const list = useMemo(() => {
    const words = norm(q).split(/\s+/).filter(Boolean);
    const out = all.filter(e => {
      if (quick === 'cancelled' ? e.status !== 'cancelled' : e.status === 'cancelled') return false;
      if (quick === 'check' && e.status !== 'check') return false;
      if (quick === 'unpaid' && (e.paid || !(e.fee.amount ?? 0))) return false;
      if (quick === 'nobib' && e.bib !== null) return false;
      if (quick === 'badbib' && !e.bib_warn) return false;
      if (quick === 'nocons' && e.consent_publish) return false;
      if (quick === 'nopres' && e.present_at) return false;
      if (quick === 'notready' && !(e.ready_miss ?? []).length) return false;
      if (cat && e.category_id !== cat) return false;
      if (ev && !e.events.includes(ev)) return false;
      if (gender && e.person.gender !== gender) return false;
      if (club && e.person.club !== club) return false;
      if (words.length) {
        const hay = norm(`${e.person.first_name} ${e.person.last_name} ${e.person.club ?? ''} ${e.bib ?? ''} ${e.person.birth_year ?? ''}`);
        if (!words.every(w => hay.includes(w))) return false;
      }
      return true;
    });
    const nm = (e: Entry) => norm(e.person.last_name + ' ' + e.person.first_name);
    out.sort((a, b) => sort === 'name' ? nm(a).localeCompare(nm(b)) : sort === 'club' ? norm(a.person.club ?? '~').localeCompare(norm(b.person.club ?? '~')) || nm(a).localeCompare(nm(b))
      : sort === 'new' ? b.created_at - a.created_at : (a.bib ?? 1e9) - (b.bib ?? 1e9) || nm(a).localeCompare(nm(b)));
    return out;
  }, [rows, q, cat, ev, gender, club, sort, quick]);
  const sections = useMemo(() => {
    if (!grouped) return [{ key: '', name: '', color: '', rows: list }];
    const by: Record<string, Entry[]> = {};
    for (const e of list) (by[e.category_id ?? ''] ??= []).push(e);
    return [...race.categories.map(c => ({ key: c.id, name: catName(c), color: groups[c.group_id ?? '']?.color ?? '', rows: by[c.id] ?? [] })),
      { key: '', name: t('rg.no_cat'), color: '', rows: by[''] ?? [] }].filter(x => x.rows.length);
  }, [list, grouped, race]);
  const bulk = async (action: Args<'entriesBulk'>['action']) => {
    try { const r = await call('entriesBulk', { race_id: race.id, ids: [...sel], action }); toast(r.message); setSel(new Set()); reload(); } catch (e) { toastErr(e); }
  };
  const bibs = async (what: 'all' | 'perm' = 'all') => { try { const r = await call('bibsAssign', { race_id: race.id, what }); toast(r.message); reload(); } catch (e) { toastErr(e); } };
  const fedBibs = ((race.settings as { bibs?: { mode?: string } }).bibs?.mode) !== 'own';   // 2.9.87: stálá čísla jen v režimu čísel federace
  const allSel = list.length > 0 && list.every(e => sel.has(e.id));
  // 2.9.64: ovládání tabulky klávesnicí – šipky posouvají zvýrazněný řádek, Enter otevře přihlášku, mezerník zaškrtne, / hledání, Esc zruší
  const flat = useMemo(() => sections.flatMap(x => x.rows), [sections]);
  const [cur, setCur] = useState(-1);
  const [det, setDet] = useState(false);   // 2.9.66: panel s detailem závodníka vpravo (jako 0.21)
  const curRef = useRef(-1); curRef.current = cur;
  useEffect(() => { if (cur >= flat.length) setCur(flat.length ? flat.length - 1 : -1); }, [flat.length]);
  useEffect(() => {
    if (cur < 0) return;
    document.querySelector<HTMLElement>(`#entries tr[data-k="${cur}"]`)?.scrollIntoView({ block: 'nearest' });
  }, [cur]);
  const keyRef = useRef<(ev: KeyboardEvent) => void>(() => {});
  // jeden posluchač, vždy s aktuálním stavem (posluchač z useEffect by se po změně připojil až po vykreslení a rychlý druhý stisk by šel do starého)
  useLayoutEffect(() => { const k = (ev: KeyboardEvent) => keyRef.current(ev); document.addEventListener('keydown', k); return () => document.removeEventListener('keydown', k); }, []);
  {
    keyRef.current = (ev: KeyboardEvent) => {
      if (ev.defaultPrevented || ev.ctrlKey || ev.metaKey || ev.altKey) return;
      if (document.querySelector('.overlay')) return;   // otevřená karta nebo dialog
      const el = document.activeElement as HTMLElement | null;
      const inSearch = el?.id === 'en-q';
      const typing = !!el && !inSearch && (el.tagName === 'INPUT' && (el as HTMLInputElement).type !== 'checkbox' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA' || el.isContentEditable);
      if (typing) return;
      const ctl = !!el && (el.tagName === 'BUTTON' || el.tagName === 'A' || (el.tagName === 'INPUT' && !inSearch));
      if (ctl && (ev.key === 'Enter' || ev.key === ' ')) return;   // tlačítko nebo zaškrtávátko má vlastní Enter / mezerník
      const n = flat.length, c = curRef.current;
      const go = (i: number) => { ev.preventDefault(); if (n) { const v = Math.max(0, Math.min(n - 1, i)); curRef.current = v; setCur(v); } if (inSearch) el!.blur(); };
      if (inSearch) { if (ev.key === 'ArrowDown') go(c < 0 ? 0 : c); else if (ev.key === 'Enter' && n) go(c < 0 ? 0 : c); return; }
      switch (ev.key) {
        case 'ArrowDown': go(c + 1); break;
        case 'ArrowUp': go(c < 0 ? 0 : c - 1); break;
        case 'PageDown': go(c + 10); break;
        case 'PageUp': go(c - 10); break;
        case 'Home': go(0); break;
        case 'End': go(n - 1); break;
        case 'Enter': if (c >= 0 && flat[c] && !ro) { ev.preventDefault(); setEdit(flat[c]); } break;
        case ' ': if (c >= 0 && flat[c] && !ro) { ev.preventDefault(); toggleOne(flat[c].id); } break;
        case '/': ev.preventDefault(); document.getElementById('en-q')?.focus(); break;
        case 'Escape': if (c >= 0 || det) { ev.preventDefault(); curRef.current = -1; setCur(-1); setDet(false); } break;
        case 'F2': if (c >= 0 && flat[c]) { ev.preventDefault(); startBib(flat[c]); } break;
        case 'p': case 'P': if (c >= 0 && flat[c] && !ro) { ev.preventDefault(); void presentIds([flat[c].id], !flat[c].present_at); } break;   // 2.9.89
        default: if (/^[0-9]$/.test(ev.key) && c >= 0 && flat[c]) { ev.preventDefault(); startBib(flat[c], ev.key); }   // 2.9.86: číslice = nové číslo
      }
    };
  }
  // 2.9.86: rychlá změna čísla přímo v tabulce – F2 nebo číslice na řádku, Enter uloží a jde na další; obsazené číslo → Prohodit; Vrátit
  const [bibEd, setBibEdS] = useState<{ id: string; val: string } | null>(null);
  const bibRef = useRef<{ id: string; val: string } | null>(null);
  const setBibEd = (v: { id: string; val: string } | null) => { bibRef.current = v; setBibEdS(v); };
  const [dup, setDup] = useState<{ id: string; name: string; bib: number; gets: number | null } | null>(null);
  const busyRef = useRef(false);
  useEffect(() => {
    if (!bibEd) return;
    const i = flat.findIndex(x => x.id === bibEd.id);
    if (i < 0) setBibEd(null); else if (i !== curRef.current) { curRef.current = i; setCur(i); }
  }, [bibEd?.id, flat]);
  const startBib = (e: Entry, val?: string) => { if (ro) return; setDup(null); setBibEd({ id: e.id, val: val ?? (e.bib === null ? '' : String(e.bib)) }); };
  const applyRows = (rs: Entry[]) => { if (patch) patch(rs); else reload(); };
  const who = (e: Entry) => `${e.person.last_name} ${e.person.first_name}`;
  const saveBib = async (e: Entry, dir: number, swap = false) => {
    const ed = bibRef.current;
    if (!ed || ed.id !== e.id || busyRef.current) return;
    const v = ed.val.trim();
    if (v !== '' && !/^\d{1,4}$/.test(v) || v === '0') { toast(t('bq.bad'), { err: true }); return; }
    const bib = v === '' ? null : Number(v);
    const k = flat.findIndex(x => x.id === e.id);
    const next = dir ? flat[k + dir] ?? null : null;
    const go = () => { setDup(null); setBibEd(next ? { id: next.id, val: next.bib === null ? '' : String(next.bib) } : null); };
    if (bib === e.bib) { go(); return; }
    busyRef.current = true;
    try {
      const r = await call('entryBib', { race_id: race.id, id: e.id, bib, expect: e.bib, swap });
      applyRows(r.rows);
      const other = r.swapped ? r.rows.find(x => x.id === r.swapped) : null;
      const old = e.bib;
      const undo = async () => {
        try {
          // prohození bez původního čísla vrací držitel (dostane zpět své číslo), jinak tato přihláška
          const u = other && old === null
            ? await call('entryBib', { race_id: race.id, id: other.id, bib, expect: null, swap: true })
            : await call('entryBib', { race_id: race.id, id: e.id, bib: old, expect: bib, swap: !!other });
          applyRows(u.rows); toast(t('bq.undone'));
        } catch (er) { toastErr(er); reload(); }
      };
      const msg = other ? t('bq.swapped', { a: who(e), n: bib ?? '–', b: who(other), m: old ?? '–' })
        : bib === null ? t('bq.cleared', { a: who(e) }) : t('bq.saved', { a: who(e), n: bib }) + (r.perm_off && e.perm_no != null ? ' ' + t('bq.perm_off', { p: e.perm_no }) : '');
      toast(msg, { action: { label: t('bq.undo'), run: undo } });
      go();
    } catch (er) {
      const x = er as { code?: string; extra?: { dup?: { id: string; name: string; bib: number; gets: number | null } } };
      if (x.code === 'VALIDATION' && x.extra?.dup) setDup(x.extra.dup);
      else { toastErr(er); if (x.code === 'CONFLICT') { setBibEd(null); reload(); } }
    } finally { busyRef.current = false; }
  };
  const bibKey = (ev: KeyboardEvent, e: Entry) => {
    const dirs: Record<string, number> = { Enter: 1, Tab: ev.shiftKey ? -1 : 1, ArrowDown: 1, ArrowUp: -1 };
    if (ev.key in dirs) { ev.preventDefault(); ev.stopPropagation(); void saveBib(e, dirs[ev.key]); }
    else if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); setDup(null); setBibEd(null); }
  };
  // 2.9.89: prezentace z tabulky (klávesa P, hromadně, detail)
  const presentIds = async (ids: string[], on: boolean) => {
    try {
      const rs = await call('entryPresent', { race_id: race.id, ids, on });
      if (patch) patch(all.filter(e => ids.includes(e.id)).map(e => { const d = rs.find(x => x.id === e.id); return d ? { ...e, present_at: d.present_at, ready_miss: d.miss } : e; }));
      else reload();
      const one = ids.length === 1 ? all.find(e => e.id === ids[0]) : null;
      toast(one ? t(on ? 'pz.done' : 'pz.undone', { a: who(one) }) : t(on ? 'rg.pres_n' : 'rg.unpres_n', { n: ids.length }),
        { action: { label: t('bq.undo'), run: async () => { try { await call('entryPresent', { race_id: race.id, ids, on: !on }); reload(); } catch (er) { toastErr(er); } } } });
    } catch (er) { toastErr(er); }
  };
  const toggleAll = () => setSel(allSel ? new Set() : new Set(list.map(e => e.id)));
  const toggleOne = (id: string) => setSel(prev => { const s = new Set(prev); if (s.has(id)) s.delete(id); else s.add(id); return s; });
  const sum = moneySum(list.filter(e => e.status !== 'cancelled'));
  const unpaid = moneySum(list.filter(e => e.status !== 'cancelled' && !e.paid));
  const tog = (k: Quick) => setQuick(quick === k ? '' : k);
  const ro = race.fed_view;   // správce federace bez přiřazení: jen ke čtení, bez startovného a plateb
  return (
    <div class="stack" id="registrace">
      <RegHead race={race} view="list" onAdd={() => setEdit('new')} />
      <div class="stats stats5">
        <Stat n={act.length} label={t('rg.entered')} on={quick === ''} onClick={() => setQuick('')} kind="brand" id="q-all" />
        <Stat n={counts.check} label={t('rg.check')} on={quick === 'check'} onClick={() => tog('check')} kind={counts.check ? 'warn' : ''} id="q-check" />
        {!ro && <Stat n={counts.unpaid} label={t('rg.unpaid')} on={quick === 'unpaid'} onClick={() => tog('unpaid')} kind={counts.unpaid ? 'bad' : ''} id="q-unpaid" />}
        <Stat n={counts.nobib} label={t('rg.nobib')} on={quick === 'nobib'} onClick={() => tog('nobib')} kind={counts.nobib ? 'warn' : ''} id="q-nobib" />
        {counts.badbib > 0 && <Stat n={counts.badbib} label={t('rg.badbib')} on={quick === 'badbib'} onClick={() => tog('badbib')} kind="bad" id="q-badbib" />}
        <Stat n={counts.nocons} label={t('rg.nocons')} on={quick === 'nocons'} onClick={() => tog('nocons')} id="q-nocons" />
        {!ro && <Stat n={counts.nopres} label={t('rg.nopres')} on={quick === 'nopres'} onClick={() => tog('nopres')} id="q-nopres" />}
        {!ro && readyOn && <Stat n={counts.notready} label={t('rg.notready')} on={quick === 'notready'} onClick={() => tog('notready')} kind={counts.notready ? 'warn' : ''} id="q-notready" />}
        {counts.cancelled > 0 && <Stat n={counts.cancelled} label={t('rg.cancelled')} on={quick === 'cancelled'} onClick={() => tog('cancelled')} id="q-cancelled" />}
      </div>
      <div class={'reglay' + (det && cur >= 0 && flat[cur] ? ' open' : '')} id="en-lay">
      <div class="card stack">
        <div class="toolbar">
          <label class="field grow"><span class="sr-only">{t('en.search')}</span>
            <input type="search" placeholder={t('en.search')} value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} id="en-q" /></label>
          <Select label="" name="fcat" value={cat} onInput={setCat} options={[['', t('en.cat_all')], ...race.categories.map(c => [c.id, catName(c)] as [string, string])]} />
          <Select label="" name="fgender" value={gender} onInput={setGender} options={[['', t('rg.g_all')], ['M', t('rg.g_M')], ['F', t('rg.g_F')]]} />
          <Select label="" name="fev" value={ev} onInput={setEv} options={[['', t('en.ev_all')], ...race.events.map(e => [e.code, evName(e)] as [string, string])]} />
          <Select label="" name="fclub" value={club} onInput={setClub} options={[['', t('rg.club_all')], ...clubNames.map(c => [c, c] as [string, string])]} />
          <Select label="" name="fsort" value={sort} onInput={setSort} options={[['bib', t('rg.s_bib')], ['name', t('rg.s_name')], ['club', t('rg.s_club')], ['new', t('rg.s_new')]]} />
        </div>
        <div class="row">
          <Check label={t('rg.group')} checked={grouped} onChange={setGrouped} name="grouped" />
          <span class="grow" />
          {!ro && <>
            <Button size="small" onClick={() => setTool('bulk')} id="en-bulkadd">{t('et.bulk')}</Button>
            <Button size="small" onClick={() => setTool('rank')} id="en-rank">{t('et.ranking')}</Button>
            <Button size="small" onClick={() => setTool('nums')} id="en-nums">{t('et.by_no')}</Button>
            {fedBibs && <Button size="small" onClick={() => bibs('perm')} id="en-bibs-perm" title={t('en.bibs_perm_hint')}>{t('en.bibs_perm')}</Button>}
            <Button size="small" onClick={() => bibs('all')} id="en-bibs" title={t('en.bibs_hint')}>{fedBibs ? t('en.bibs_all') : t('en.bibs')}</Button>
          </>}
          <Button size="small" onClick={() => setSl(true)} id="en-startlist"><Icon name="print" size={16} /> {t('rg.startlist')}</Button>
          {!ro && <Button size="small" onClick={() => setGd(true)} id="en-gdpr"><Icon name="print" size={16} /> {t('rg.gdpr')}</Button>}
        </div>
        {!ro && sel.size > 0 && (
          <div class="banner row bulkbar" id="en-bulk"><b>{t('en.selected', { n: sel.size })}</b>
            <Button size="small" variant="primary" onClick={() => setTool('edit')} id="en-edit">{t('et.edit')}</Button>
            <Button size="small" onClick={() => bulk('paid')}>{t('en.b_paid')}</Button>
            <Button size="small" onClick={() => bulk('unpaid')}>{t('en.b_unpaid')}</Button>
            <Button size="small" onClick={() => bulk('check')}>{t('es.check')}</Button>
            <Button size="small" onClick={() => bulk('ok')}>{t('es.ok')}</Button>
            <Button size="small" onClick={() => bulk('cancel')}>{t('en.cancel')}</Button>
            <Button size="small" onClick={() => bulk('restore')}>{t('en.restore')}</Button>
            <Button size="small" onClick={() => { void presentIds([...sel], true); setSel(new Set()); }} id="en-bpres">{t('pz.present')}</Button>
            <Button size="small" onClick={() => { void presentIds([...sel], false); setSel(new Set()); }}>{t('pz.unpresent')}</Button>
            <span class="grow" /><Button size="small" variant="link" onClick={() => setSel(new Set())}>{t('cancel')}</Button>
          </div>
        )}
        {undo && !ro && undo.until * 1000 > Date.now() && <div class="banner row" id="en-undo"><span class="grow small">{t('et.undo_bar', { n: undo.count, t: hhmm(undo.at), u: hhmm(undo.until) })}</span>
          <Button size="small" onClick={() => undoBulkEdit(race.id, reload)} id="en-undo-go">{t('et.undo_btn')}</Button></div>}
        {rows && list.length > 0 && <p class="muted small kbdhint" id="en-keys">{t('rg.keys')}</p>}
        {rows && <p class="muted small" id="en-count">{t('en.count', { n: list.length })}{!ro && <> · {t('en.sum', { s: sum, u: unpaid })}</>}</p>}
        {rows && !list.length && <p class="muted">{t('en.none')}</p>}
        {list.length > 0 && (
          <div class="tablewrap">
            <table class="table reg" id="entries" onDblClick={ev => { if (ro || (ev.target as HTMLElement).closest('input')) return; const x = flat[curRef.current]; if (x) setEdit(x); }}>
              <thead><tr>{!ro && <th><input type="checkbox" aria-label={t('en.sel_all')} checked={allSel} onChange={toggleAll} id="en-all" /></th>}<th class="num">{t('en.bib')}</th><th>{t('en.name')}</th>
                <th class="hide-det">{t('rg.sub')}</th><th class="num hide-s hide-det">{t('en.year')}</th><th>{t('en.events')}</th><th class="hide-s hide-det">{t('rg.nat')}</th><th>{t('en.status')}</th>{!ro && <th class="num hide-det">{t('en.fee')}</th>}</tr></thead>
              {sections.map(sec => (
                <tbody>
                  {sec.name && <tr class="grp"><td colSpan={ro ? 7 : 9}><span class="swatch-s" style={{ background: sec.color || 'transparent' }} /> {sec.name} <small>{sec.rows.length}</small></td></tr>}
                  {sec.rows.map(e => {
                    const c = e.category_id ? cats[e.category_id] : null;
                    const k = flat.indexOf(e);
                    return (
                      <tr key={e.id} data-k={k} aria-selected={k === cur || undefined} class={(ro ? '' : 'click') + (e.status === 'cancelled' ? ' off' : '') + (k === cur ? ' kcur' : '')} onClick={ev => { if (ev.detail > 1) return; curRef.current = k; setCur(k); if (wide()) setDet(true); else if (!ro) setEdit(e); }}
>
                        {!ro && <td onClick={ev => ev.stopPropagation()}><input type="checkbox" aria-label={e.person.last_name} checked={sel.has(e.id)} onChange={() => toggleOne(e.id)} /></td>}
                        {bibEd?.id === e.id ? <td class="num nowrap bibcell" onClick={ev => ev.stopPropagation()} onDblClick={ev => ev.stopPropagation()}>
                          <input class="bibin" inputMode="numeric" maxLength={4} value={bibEd.val} aria-label={t('bq.label', { a: who(e) })} data-bibin
                            title={e.perm_no != null ? t('bq.perm', { p: e.perm_no }) : undefined}
                            ref={el => { if (el && document.activeElement !== el && !dup) { el.focus(); el.select(); } }}
                            onInput={ev => setBibEd({ id: e.id, val: (ev.target as HTMLInputElement).value.replace(/\D/g, '') })}
                            onKeyDown={ev => bibKey(ev, e)} onBlur={() => { if (!busyRef.current && !dup && bibRef.current?.id === e.id) void saveBib(e, 0); }} />
                          {e.perm_no != null && <div class="bibperm">{t('bq.perm', { p: e.perm_no })}</div>}
                          {dup && <div class="bibdup" role="alertdialog" id="bq-dup" onKeyDown={ev => { if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); setDup(null); } }}>
                            <div>{t('bq.dup', { n: dup.bib, b: dup.name })}</div>
                            <div class="small muted">{t('bq.dup_gets', { b: dup.name, m: dup.gets ?? '–' })}</div>
                            <div class="row"><button type="button" class="btn small primary" id="bq-swap" ref={el => el?.focus()} onClick={() => void saveBib(e, 1, true)}>{t('bq.swap')}</button>
                              <button type="button" class="btn small" onClick={() => setDup(null)}>{t('cancel')}</button></div>
                          </div>}
                        </td>
                        : <td class="num nowrap" data-bibcell onClick={ev => { if (ro) return; ev.stopPropagation(); curRef.current = k; setCur(k); startBib(e); }} title={ro ? undefined : t('bq.click')}>
                          <Bib n={e.bib} color={e.group_id ? groups[e.group_id]?.color : null} />{e.bib_warn && <span class="bibwarn" title={e.bib_warn} aria-label={e.bib_warn} data-bibwarn>⚠</span>}</td>}
                        <td><b>{e.person.last_name} {e.person.first_name}</b><div class="small muted">{e.person.club || '—'}{!grouped && c ? ' · ' + catName(c) : ''}</div></td>
                        <td class="hide-det">{c && <SubBadge sub={subOf(c.code, e.person.birth_year, year)} />}</td>
                        <td class="num mono hide-s hide-det">{e.person.birth_year}</td>
                        <td><DiscChips codes={e.events} /></td>
                        <td class="small hide-s hide-det nowrap"><><Flag code={natOf(e.person.nation)} /> <span class={e.person.nation ? '' : 'muted'}>{natOf(e.person.nation)}</span></></td>
                        <td class="nowrap" title={e.status === 'check' && e.check_why ? e.check_why : undefined}><EntryStatus status={e.status} />
                          {!e.consent_publish && <span class="muted small" title={t('rg.nocons')}> ⊘</span>}
                          {e.present_at ? <span class="presok" title={t('pz.c_present')} data-pres> ✓P</span> : null}
                          {(e.ready_miss ?? []).length ? <span class="notready" title={t('pz.notready', { m: missText(e.ready_miss) })} data-notready> ⚠</span> : null}</td>
                        {!ro && <td class="num nowrap mono hide-det" title={e.fee.text}>{e.fee.missing ? <Badge kind="warn">?</Badge> : (e.fee.amount ?? 0) === 0 ? <span class="muted">{t('rg.free')}</span>
                          : <>{money(e.fee.amount ?? 0, e.fee.cur)} {e.paid ? <span class="paidok" aria-label={t('pay.paid')}>✓</span> : <span class="paidno" aria-hidden="true">•</span>}</>}</td>}
                      </tr>);
                  })}
                </tbody>
              ))}
            </table>
          </div>
        )}
      </div>
      {det && cur >= 0 && flat[cur] && <EntryDetail race={race} e={flat[cur]} rows={all} ro={ro} onEdit={() => setEdit(flat[cur])} onClose={() => { setDet(false); setCur(-1); }} reload={reload} />}
      </div>
      {!ro && edit && <EntrySheet race={race} entry={edit === 'new' ? null : edit} clubs={clubs} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); reload(); }} />}
      {gd && rows && <GdprSheet race={race} rows={rows} onClose={() => setGd(false)} />}
      {sl && rows && <StartListSheet race={race} rows={rows} filtered={list} noPay={ro} onClose={() => setSl(false)} />}
      {tool === 'bulk' && <BulkSheet race={race} onClose={() => setTool('')} reload={reload} />}
      {tool === 'rank' && rows && <RankingSheet race={race} rows={rows} cat0={cat} onClose={() => setTool('')} reload={reload} />}
      {tool === 'edit' && <EditSheet race={race} ids={[...sel]} clubs={clubNames} onClose={() => setTool('')} reload={() => { setSel(new Set()); reload(); }} />}
      {tool === 'nums' && <ByNumbersSheet list={list} onClose={() => setTool('')} onPick={ids => { setSel(new Set(ids)); setTool(''); }} />}
    </div>
  );
}

const hhmm = (s: number) => new Date(s * 1000).toLocaleTimeString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { hour: '2-digit', minute: '2-digit' });

/** 2.9.66: široké okno – klepnutí na řádek otevře detail vpravo (jako 0.21), jinak rovnou kartu přihlášky. */
const wide = () => window.matchMedia('(min-width: 1100px)').matches;
const SRC: Record<string, [string, string]> = { admin: ['pořadatel', 'organiser'], web: ['web', 'web'], bulk: ['hromadně', 'bulk'], club: ['klub', 'club'], racer: ['účet závodníka', 'athlete account'],
  link: ['odkaz klubu', 'club link'], import: ['převod', 'import'], offline: ['notebook', 'laptop'], file: ['soubor', 'file'] };

/** Detail závodníka v Registraci (panel vpravo, jako 0.21): údaje, kontakty, startovné, souhlasy, rychlé akce. */
function EntryDetail({ race, e, rows, ro, onEdit, onClose, reload }: { race: Race; e: Entry; rows: Entry[]; ro: boolean; onEdit: () => void; onClose: () => void; reload: () => void }) {
  const [qr, setQr] = useState(false);
  const [busy, setBusy] = useState(false);
  const p = e.person;
  const c = race.categories.find(x => x.id === e.category_id);
  const g = race.groups.find(x => x.id === e.group_id);
  const year = raceYear(race);
  const sub = c ? subOf(c.code, p.birth_year, year) : '';
  const fee = e.fee.amount ?? 0;
  const off = e.status === 'cancelled';
  const rs = race.settings as { fees?: { recipient?: string }; gdpr?: { org?: string } };
  const recipient = rs.fees?.recipient || rs.gdpr?.org || status.value?.org?.name || '';
  const fmtD = (d: string) => d ? new Date(d + 'T12:00:00').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') : '';
  const fmtTs = (x: number) => new Date(x * 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { day: 'numeric', month: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' });
  const run = async (f: () => Promise<unknown>, msg: string) => { setBusy(true); try { await f(); toast(msg); reload(); } catch (er) { toastErr(er); } finally { setBusy(false); } };
  const row = (k: string, v: preact.ComponentChildren) => v === '' || v === null || v === undefined || v === false ? null : <div class="dl"><span>{k}</span><span>{v}</span></div>;
  const yes = (on: boolean, txt: string) => <span class={on ? 'good-text' : 'muted'}>{on ? '✓' : '✕'} {txt}</span>;
  const src = SRC[e.source];
  return (
    <aside class="detpanel" id="en-det" aria-label={t('ed.title')}>
      <div class="det-h"><Bib n={e.bib} color={g?.color} />
        <div class="grow"><h3 id="ed-name">{p.last_name} {p.first_name}</h3>
          <div class="muted small">{p.club || t('ed.noclub')} · {c ? catName(c) : t('rg.no_cat')}{sub && c && sub !== c.code ? ' · ' + sub : ''}</div></div>
        <button type="button" class="btn small" id="ed-close" aria-label={t('ed.close')} title={t('ed.close')} onClick={onClose}>✕</button></div>
      <div class="row det-b"><EntryStatus status={e.status} />
        {!ro && (e.fee.missing ? <Badge kind="warn">{t('ed.price')}</Badge> : e.paid ? <Badge kind="good">{t('pay.paid')}</Badge> : fee ? <Badge kind="warn">{t('pay.unpaid')}</Badge> : <Badge>{t('rg.free')}</Badge>)}
        <Badge>{src ? src[lang.value === 'en' ? 1 : 0] : e.source}</Badge>
        {p.member && <Badge kind="good">{t('ed.member')}{p.member_no ? ' ' + p.member_no : ''}</Badge>}</div>
      {e.bib_warn && <div class="banner warn small">⚠ {e.bib_warn}</div>}
      {e.status === 'check' && e.check_why && <div class="banner warn small stack" id="ed-chk" style={{ gap: '6px' }}><span>⚠ {e.check_why}</span>
        {!ro && <div><Button size="small" busy={busy} id="ed-chk-ok" onClick={() => run(() => call('entriesBulk', { race_id: race.id, ids: [e.id], action: 'ok' }), t('chk.ok_done'))}>✓ {t('chk.ok')}</Button></div>}</div>}
      <div class="det-kv">
        {row(t('en.year'), p.birth_year ? <>{p.birth_year} <span class="muted">({t('ed.age', { n: year - p.birth_year })})</span></> : '')}
        {row(t('en.events'), <DiscChips codes={e.events} />)}
        {row(t('rg.nat'), <><Flag code={natOf(p.nation)} /> {natOf(p.nation)}{!p.nation && <small class="muted"> ({t('rg.nat_def')})</small>}</>)}
        {e.chip && row(t('f.chip'), <span class="mono">{e.chip}</span>)}
        {e.perm_no != null && row(t('ed.perm'), <>{e.perm_no}{e.perm_off ? <span class="muted"> · {t('ed.perm_off')}</span> : ''}</>)}
        {!ro && row(t('en.fee'), e.fee.missing ? <Badge kind="warn">?</Badge> : <><b>{money(fee, e.fee.cur)}</b>{e.vs_eff ? <> · VS <span class="mono">{e.vs_eff}</span></> : ''}{e.paid ? ` · ${e.paid_how ? t('pay.h_' + e.paid_how) : ''} ${fmtD(e.paid_at)}` : ''}</>)}
        {row(t('f.email'), p.email ? <a href={'mailto:' + p.email}>{p.email}</a> : '')}
        {row(t('f.phone'), p.phone ? <a href={'tel:' + p.phone} class="mono">{p.phone}</a> : '')}
        {row(t('ed.consents'), <span class="det-c">{yes(e.consent_publish, t('ed.c_pub'))}{yes(p.consent_gdpr, t('ed.c_gdpr'))}{yes(e.consent_photo, t('ed.c_photo'))}</span>)}
        {row(t('ed.entered'), <>{fmtTs(e.created_at)} <span class="muted">#{e.seq}</span></>)}
        {row(t('pz.c_present'), e.present_at ? fmtTs(e.present_at) : <span class="muted">–</span>)}
        {(e.ready_miss ?? []).length ? row('⚠', <span class="warn-text">{t('pz.notready', { m: missText(e.ready_miss) })}</span>) : null}
        {e.team_name && row(t('f.team_name'), e.team_name)}
        {row(t('f.note'), e.note ?? '')}
      </div>
      {!ro && <div class="det-act">
        <Button variant="primary" onClick={onEdit} id="ed-edit">{t('ed.edit')}</Button>
        {!off && fee > 0 && <Button busy={busy} id="ed-paid" onClick={() => run(() => call('entriesBulk', { race_id: race.id, ids: [e.id], action: e.paid ? 'unpaid' : 'paid' }), e.paid ? t('pay.undone') : t('pay.done'))}>{e.paid ? t('ed.unpay') : '✓ ' + t('pay.mark')}</Button>}
        {!off && fee > 0 && !e.paid && <Button onClick={() => setQr(true)} id="ed-qr">{t('pay.qr_entry')}</Button>}
        {e.paid && fee > 0 && <Button onClick={() => printReceipts(race, [e.id], rows, recipient)} id="ed-rcpt">🖨 {t('ed.rcpt')}</Button>}
        {!off && <Button busy={busy} id="ed-pres" onClick={() => run(() => call('entryPresent', { race_id: race.id, ids: [e.id], on: !e.present_at }), t(e.present_at ? 'pz.undone' : 'pz.done', { a: `${p.last_name} ${p.first_name}` }))}>{e.present_at ? t('pz.unpresent') : '✓ ' + t('pz.present')}</Button>}
        <Button busy={busy} id="ed-rm" onClick={() => run(() => call('entryCancel', { race_id: race.id, id: e.id, cancel: !off }), t(off ? 'en.restored' : 'en.cancelled'))}>{off ? t('en.restore') : t('en.cancel')}</Button>
      </div>}
      <p class="muted small" style={{ margin: 0 }}>{t('ed.hint')}</p>
      {qr && <PaySheet race={race} ids={[e.id]} rows={[e]} onClose={() => setQr(false)} onChanged={reload} />}
    </aside>
  );
}

/* ---------------- Platby ---------------- */
export function PaymentsTab({ race, rows, reload }: { race: Race; rows: Entry[] | null; reload: () => void }) {
  const [clubs, setClubs] = useState<Club[]>([]);
  const [q, setQ] = useState('');
  const [club, setClub] = useState('');
  const [st, setSt] = useState('');
  const [how, setHow] = useState('');
  const [sel, setSel] = useState<Set<string>>(new Set());
  const [edit, setEdit] = useState<Entry | 'new' | null>(null);
  const [qr, setQr] = useState<string[] | null>(null);
  const [bHow, setBHow] = useState<'' | 'transfer' | 'cash' | 'card'>('');
  const [bAt, setBAt] = useState(new Date().toISOString().slice(0, 10));
  useEffect(() => { call('clubsList').then(setClubs).catch(() => {}); }, []);
  const act = (rows ?? []).filter(e => e.status !== 'cancelled');
  // 2.8.18: společná platba = víc přihlášek se stejným VS
  const vsN: Record<string, number> = {};
  for (const e of act) vsN[e.vs_eff] = (vsN[e.vs_eff] ?? 0) + 1;
  const rs = race.settings as { fees?: { recipient?: string }; gdpr?: { org?: string } };
  const recipient = rs.fees?.recipient || rs.gdpr?.org || status.value?.org?.name || '';
  const shared = async (on: boolean) => {
    try { const r = await call('paySharedSet', { race_id: race.id, ids: [...sel], on }); toast(on ? t('pay.shared_set', { v: r.vs }) : t('pay.shared_off')); reload(); } catch (e) { toastErr(e); }
  };
  const amt = (e: Entry) => e.fee.amount ?? 0;
  const paidL = act.filter(e => e.paid);
  const byHow = (h: string) => paidL.filter(e => e.paid_how === h).reduce((a, e) => a + amt(e), 0);
  const byCard = byHow('card');
  const unpaidL = act.filter(e => !e.paid && amt(e) > 0);
  const free = act.filter(e => amt(e) === 0 && !e.fee.missing).length;
  const clubNames = [...new Set(act.map(e => e.person.club).filter(Boolean) as string[])].sort((a, b) => a.localeCompare(b, 'cs'));
  const words = norm(q).split(/\s+/).filter(Boolean);
  const list = act.filter(e => {
    if (club && e.person.club !== club) return false;
    if (st === 'yes' && !e.paid) return false;
    if (st === 'no' && (e.paid || amt(e) === 0)) return false;
    if (st === 'free' && (amt(e) !== 0 || e.fee.missing)) return false;
    if (st === 'missing' && !e.fee.missing) return false;
    if (how && (how === 'unpaid' ? e.paid : e.paid_how !== how)) return false;
    if (words.length && !words.every(w => norm(`${e.person.first_name} ${e.person.last_name} ${e.vs_eff} ${e.bib ?? ''}`).includes(w))) return false;
    return true;
  }).sort((a, b) => Number(a.paid) - Number(b.paid) || norm(a.person.club ?? '~').localeCompare(norm(b.person.club ?? '~')) || norm(a.person.last_name).localeCompare(norm(b.person.last_name)));
  const mark = async (ids: string[], on: boolean, how: '' | 'transfer' | 'cash' | 'card' = '', at = '') => {
    try { await call('entriesBulk', { race_id: race.id, ids, action: on ? 'paid' : 'unpaid', how, at }); toast(on ? t('pay.done') : t('pay.undone')); setSel(new Set()); reload(); } catch (e) { toastErr(e); }
  };
  const fmtD = (d: string) => d ? new Date(d + 'T12:00:00').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') : '';
  const allSel = list.length > 0 && list.every(e => sel.has(e.id));
  return (
    <div class="stack" id="payments">
      <RegHead race={race} view="pay" onAdd={() => setEdit('new')} />
      <div class="stats">
        <Stat n={moneySum(act)} label={t('pay.due')} sub={t('pay.n', { n: act.length })} kind="brand" />
        <Stat n={moneySum(paidL)} label={t('pay.paid')} sub={t('pay.how', { o: moneySum(paidL.filter(e => e.paid_how !== 'cash' && e.paid_how !== 'card')), c: moneySum(paidL.filter(e => e.paid_how === 'cash')), k: byCard ? ' · ' + t('pay.h_card') + ' ' + moneySum(paidL.filter(e => e.paid_how === 'card')) : '' })} kind="good" on={st === 'yes'} onClick={() => setSt(st === 'yes' ? '' : 'yes')} id="pq-paid" />
        <Stat n={moneySum(unpaidL)} label={t('pay.unpaid')} sub={t('pay.unpaid_n', { n: unpaidL.length })} kind={unpaidL.length ? 'bad' : ''} on={st === 'no'} onClick={() => setSt(st === 'no' ? '' : 'no')} id="pq-unpaid" />
        <Stat n={free} label={t('pay.free')} sub={t('pay.free_s')} />
      </div>
      <div class="card stack">
        <div class="toolbar">
          <label class="field grow"><span class="sr-only">{t('pay.search')}</span><input type="search" placeholder={t('pay.search')} value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} id="pay-q" /></label>
          <Select label="" name="pclub" value={club} onInput={setClub} options={[['', t('rg.club_all')], ...clubNames.map(c => [c, c] as [string, string])]} />
          <Select label="" name="pst" value={st} onInput={setSt} options={[['', t('pay.st_all')], ['yes', t('pay.st_yes')], ['no', t('pay.st_no')], ['free', t('pay.free')], ['missing', t('pay.st_missing')]]} />
          <Select label="" name="phow" value={how} onInput={setHow} options={[['', t('pay.how_all')], ['transfer', t('pay.h_transfer')], ['cash', t('pay.h_cash')], ['card', t('pay.h_card')]]} />
          <Button onClick={() => printPayments(race, act)} id="pay-print"><Icon name="print" size={16} /> {t('pay.print')}</Button>
        </div>
        {sel.size > 0 && <div class="banner row bulkbar" id="pay-bulk"><b>{t('en.selected', { n: sel.size })}</b>
          <select aria-label={t('pay.paid_how')} value={bHow} onInput={x => setBHow((x.target as HTMLSelectElement).value as '')} id="pay-bhow">
            <option value="">{t('pay.how_def')}</option><option value="transfer">{t('pay.h_transfer')}</option><option value="cash">{t('pay.h_cash')}</option><option value="card">{t('pay.h_card')}</option></select>
          <input type="date" aria-label={t('pay.at')} value={bAt} onInput={x => setBAt((x.target as HTMLInputElement).value)} id="pay-bat" />
          <Button size="small" variant="primary" onClick={() => mark([...sel], true, bHow, bAt)} id="pay-bpaid">✓ {t('en.b_paid')}</Button><Button size="small" onClick={() => mark([...sel], false)}>{t('en.b_unpaid')}</Button>
          <Button size="small" onClick={() => setQr([...sel])} id="pay-bqr">{t('pay.b_qr')}</Button>
          <Button size="small" onClick={() => printReceipts(race, [...sel], act, recipient)} id="pay-brcpt">🖨 {t('pay.b_rcpt')}</Button>
          <Button size="small" onClick={() => shared(true)} id="pay-bshared" title={t('pay.b_shared_t')}>{t('pay.b_shared')}</Button><Button size="small" onClick={() => shared(false)} id="pay-bnoshared">{t('pay.b_noshared')}</Button>
          <span class="grow" /><Button size="small" variant="link" onClick={() => setSel(new Set())}>{t('cancel')}</Button></div>}
        <div class="tablewrap">
          <table class="table" id="pay-table">
            <thead><tr><th><input type="checkbox" aria-label={t('en.sel_all')} checked={allSel} onChange={() => setSel(allSel ? new Set() : new Set(list.map(e => e.id)))} /></th>
              <th>{t('pay.who')}</th><th class="hide-s">{t('en.club')}</th><th class="num">{t('pay.fee')}</th><th class="hide-s">{t('pay.planned')}</th><th>{t('pay.vs')}</th><th>{t('pay.state')}</th></tr></thead>
            <tbody>{list.map(e => (
              <tr class={'click' + (e.paid ? ' paidrow' : '')} onClick={() => setEdit(e)} data-pay={e.person.last_name}>
                <td onClick={x => x.stopPropagation()}><input type="checkbox" aria-label={e.person.last_name} checked={sel.has(e.id)} onChange={() => { const s = new Set(sel); if (s.has(e.id)) s.delete(e.id); else s.add(e.id); setSel(s); }} /></td>
                <td><b>{e.person.last_name} {e.person.first_name}</b> <small class="muted mono">#{e.bib ?? '–'}</small></td>
                <td class="small hide-s">{e.person.club}</td>
                <td class="num mono nowrap">{e.fee.missing ? <Badge kind="warn">?</Badge> : money(amt(e), e.fee.cur)}</td>
                <td class="small hide-s">{e.pay_method ? t('pay.m_' + e.pay_method) : ''}</td>
                <td class="mono small">{e.vs_eff}{vsN[e.vs_eff] > 1 && <> <span class="badge" title={t('pay.shared_t')}>{t('pay.spol')}</span></>}</td>
                <td class="nowrap" onClick={x => x.stopPropagation()}>{e.paid
                  ? <span class="good-text small">✓ {e.paid_how ? t('pay.h_' + e.paid_how) + ' ' : ''}{fmtD(e.paid_at)} <button class="btn link small" onClick={() => mark([e.id], false)}>{t('pay.undo')}</button></span>
                  : amt(e) > 0 ? <span class="row nowrap"><Button size="small" onClick={() => mark([e.id], true, 'transfer')} data-mark={e.person.last_name}>{t('pay.b_transfer')}</Button>
                    <Button size="small" onClick={() => mark([e.id], true, 'cash')} data-mark-cash={e.person.last_name}>{t('pay.b_cash')}</Button>
                    <Button size="small" onClick={() => setQr([e.id])} data-qr={e.person.last_name}>QR</Button></span> : <span class="muted small">{t('rg.free')}</span>}
                  {e.paid && amt(e) > 0 && <button type="button" class="btn small" title={t('pay.b_rcpt')} aria-label={t('pay.b_rcpt')} data-rcpt={e.person.last_name} onClick={() => printReceipts(race, [e.id], act, recipient)}>🖨</button>}</td>
              </tr>))}</tbody>
          </table>
        </div>
      </div>
      {edit && <EntrySheet race={race} entry={edit === 'new' ? null : edit} clubs={clubs} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); reload(); }} />}
      {qr && <PaySheet race={race} ids={qr} rows={act} onClose={() => setQr(null)} onChanged={reload} />}
    </div>
  );
}

type Found = Ret<'personSearch'>[number];
const KIDS_MAX = 15;   // jako RegApi::KIDS_MAX_AGE

export function EntrySheet({ race, entry, clubs, onClose, onSaved }: { race: Race; entry: Entry | null; clubs: Club[]; onClose: () => void; onSaved: (e: Entry) => void }) {
  const p = entry?.person;
  const [personId, setPersonId] = useState<string | null>(entry?.person_id ?? null);
  const [f, setF] = useState({
    first_name: p?.first_name ?? '', last_name: p?.last_name ?? '', gender: p?.gender ?? 'M', birth_year: p?.birth_year ? String(p.birth_year) : '',
    nation: p ? p.nation : homeNat.value, club: p?.club ?? '', member_no: p?.member_no ?? '', email: p?.email ?? '', phone: p?.phone ?? '', para_class: p?.para_class ?? '',
    consent_gdpr: p?.consent_gdpr ?? false,
  });
  const [e, setE] = useState({
    category_id: entry?.category_id ?? '', bib: entry?.bib ? String(entry.bib) : '', events: entry?.events ?? race.events.filter(x => x.code !== 'R').slice(0, 1).map(x => x.code),
    status: entry?.status === 'check' ? 'check' : 'ok', paid: entry?.paid ?? false, pay_method: entry?.pay_method ?? '', paid_how: entry?.paid_how ?? '', vs: entry?.vs ?? '',
    note: entry?.note ?? '', team_name: entry?.team_name ?? '', discount: entry?.discount ?? '', currency: entry?.currency || 'CZK', seed: entry?.seed ? String(entry.seed) : '', consent_publish: entry?.consent_publish ?? false, consent_photo: entry?.consent_photo ?? false,
    perm_off: entry?.perm_off ?? false, chip: entry?.chip ?? '',
  });
  // 2.9.65: stálá čísla osoby (z přihlášky nebo z vybrané osoby z databáze)
  const [pp, setPp] = useState<{ perm_kids?: number | null; perm_open?: number | null; perm_sport?: number | null }>(p ?? {});
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [found, setFound] = useState<Found[]>([]);
  const [qr, setQr] = useState(false);
  const [created, setCreated] = useState<Entry | null>(null);
  const timer = useRef<number | undefined>(undefined);
  // kategorie podle pohlaví (prone kategorie jen pro disciplíny prone, ne jako hlavní)
  const cats = race.categories.filter(c => !c.prone && (!c.gender || c.gender === f.gender || f.gender === 'X'));
  // 2.9.62 (jako 0.21): nový závodník – kategorie se přidělí sama podle pohlaví a věku (do 15 let v roce závodu Děti, jinak Open),
  // dokud ji pořadatel nezmění ručně; u úpravy přihlášky se nemění
  const catTouched = useRef(!!entry);
  const autoCat = (g: string, by: string) => {
    const age = by ? raceYear(race) - Number(by) : null;
    const code = age !== null && age >= 0 && age <= KIDS_MAX ? 'Děti' : 'Open';
    const ok = race.categories.filter(c => !c.prone && !c.para && (!c.gender || c.gender === g));
    return (ok.find(c => c.code === code) ?? ok.find(c => c.code === 'Open'))?.id ?? '';
  };
  useEffect(() => {
    if (!catTouched.current) { const id = autoCat(f.gender, f.birth_year); if (id !== e.category_id) setE(x => ({ ...x, category_id: id })); }
    else if (e.category_id && !cats.some(c => c.id === e.category_id)) setE({ ...e, category_id: '' });
  }, [f.gender, f.birth_year]);
  const isPara = race.categories.find(c => c.id === e.category_id)?.para;
  // 2.9.65: stálé číslo pro zvolenou kategorii – jen v režimu čísel federace
  const PERM_F: Record<string, 'perm_kids' | 'perm_open' | 'perm_sport'> = { 'Děti': 'perm_kids', 'Open': 'perm_open', 'Sport': 'perm_sport', 'ParaSup': 'perm_sport' };
  const catCode = race.categories.find(c => c.id === e.category_id)?.code ?? '';
  const bibMode = ((race.settings as { bibs?: { mode?: string } }).bibs?.mode) === 'own' ? 'own' : 'fed';
  const perm: number | null = bibMode === 'fed' && PERM_F[catCode] ? (pp[PERM_F[catCode]] ?? null) : null;

  const setP = (k: keyof typeof f) => (v: string) => setF({ ...f, [k]: v });
  // 2.9.63 (jako 0.21): hledání v databázi závodníků ve zvláštním poli; po výběru jméno, ročník a pohlaví jen ke čtení, výběr jde zrušit
  const [pq, setPq] = useState('');
  const [act, setAct] = useState(-1);
  const [open, setOpen] = useState(false);
  const linked = !entry && !!personId;
  const search = (v: string) => {
    setPq(v); clearTimeout(timer.current);
    if (norm(v).replace(/\s/g, '').length < 2) { setFound([]); setOpen(false); return; }
    timer.current = window.setTimeout(() => call('personSearch', { q: v.trim(), race_id: race.id }).then(r => { setFound(r); setAct(r.findIndex(x => !x.in_race)); setOpen(true); }).catch(() => {}), 180);
  };
  const pick = (x: Found) => {
    setPersonId(x.id); setFound([]); setOpen(false); setPq(''); setPp(x);
    setF({ ...f, first_name: x.first_name, last_name: x.last_name, gender: x.gender, birth_year: x.birth_year ? String(x.birth_year) : '', nation: x.nation, club: x.club ?? '', member_no: x.member_no ?? '' });
    // kategorie z poslední přihlášky (když sedí věk), jinak automaticky podle věku
    const age = x.birth_year ? raceYear(race) - x.birth_year : null;
    const lc = x.last?.code && !(x.last.code === 'Děti' && age !== null && age > KIDS_MAX)
      ? race.categories.find(c => !c.prone && c.code === x.last!.code && (!c.gender || c.gender === x.gender)) : undefined;
    catTouched.current = !!lc;
    if (lc) setE(y => ({ ...y, category_id: lc.id }));
  };
  const unpick = () => {
    setPersonId(null); catTouched.current = false; setPp({});
    setF({ ...f, first_name: '', last_name: '', birth_year: '', gender: 'M', club: '', member_no: '', nation: homeNat.value });
    setTimeout(() => document.getElementById('pk-q')?.focus(), 0);
  };
  const choose = (i: number) => {
    if (i >= found.length) { setOpen(false); document.querySelector<HTMLInputElement>('#entry-form [name=first_name]')?.focus(); return; }
    const x = found[i];
    if (x.in_race) { onClose(); openEntry.value = x.in_race.id; return; }
    pick(x);
  };
  const pkKey = (ev: KeyboardEvent) => {
    if (!open) return;
    if (ev.key === 'ArrowDown') { ev.preventDefault(); setAct(Math.min(found.length, act + 1)); }
    else if (ev.key === 'ArrowUp') { ev.preventDefault(); setAct(Math.max(0, act - 1)); }
    else if (ev.key === 'Enter') { ev.preventDefault(); choose(act < 0 ? found.length : act); }
    else if (ev.key === 'Escape') { ev.stopPropagation(); setOpen(false); }
  };
  const toggleEv = (c: string) => setE({ ...e, events: e.events.includes(c) ? e.events.filter(x => x !== c) : [...e.events, c] });

  const save = async (ev: Event) => {
    ev.preventDefault(); setBusy(true); setErrs({});
    const args: Args<'entrySave'> = {
      race_id: race.id, ...(entry ? { id: entry.id } : {}), ...(!entry && personId ? { person_id: personId } : {}),
      person: { ...f, gender: f.gender as 'M' | 'F' | 'X', birth_year: f.birth_year ? Number(f.birth_year) : null, para_class: (isPara ? f.para_class : '') as '' },
      category_id: e.category_id, bib: e.bib ? Number(e.bib) : null, events: e.events, status: e.status as 'ok' | 'check',
      paid: e.paid, pay_method: e.pay_method as '' | 'online' | 'cash', paid_how: (e.paid ? e.paid_how : '') as '' | 'transfer' | 'cash' | 'card', vs: e.vs, note: e.note, team_name: e.team_name, discount: e.discount, currency: e.currency as 'CZK' | 'EUR', seed: e.seed ? Number(e.seed) : null,
      consent_publish: e.consent_publish, consent_photo: e.consent_photo, perm_off: e.perm_off,
      ...(e.chip.trim() !== (entry?.chip ?? '') ? { chip: e.chip.trim() || null } : {}),   // 2.9.80: čip jen při změně
    };
    // 2.8.18 (jako 0.21.18.16): nový závodník se startovným → volba Zaplaceno hotově / QR platba / Později
    try { const r = await call('entrySave', args); toast(t('saved')); if (!entry && !r.paid && (r.fee.amount ?? 0) > 0) setCreated(r); else onSaved(r); }
    catch (er) { setErrs(fieldErrors(er)); toastErr(er); } finally { setBusy(false); }
  };
  const cancel = async (c: boolean) => {
    try { const r = await call('entryCancel', { race_id: race.id, id: entry!.id, cancel: c }); toast(t(c ? 'en.cancelled' : 'en.restored')); onSaved(r); } catch (er) { toastErr(er); }
  };
  return (
    <>{qr && entry && <PaySheet race={race} ids={[entry.id]} rows={[entry]} onClose={() => setQr(false)} onChanged={() => onSaved(entry)} />}
    {created && (qr ? <PaySheet race={race} ids={[created.id]} rows={[created]} onClose={() => onSaved(created)} onChanged={() => {}} />
      : <Sheet title={t('pay.after', { a: money(created.fee.amount ?? 0, created.fee.cur) })} onClose={() => onSaved(created)}
        actions={<><Button onClick={() => onSaved(created)} id="after-later">{t('pay.after_later')}</Button>
          <Button onClick={() => setQr(true)} id="after-qr">{t('pay.qr_entry')}</Button>
          <Button variant="primary" id="after-cash" onClick={async () => { try { await call('entriesBulk', { race_id: race.id, ids: [created.id], action: 'paid', how: 'cash' }); toast(t('pay.done')); } catch (er) { toastErr(er); } onSaved(created); }}>{t('pay.after_cash')}</Button></>}>
        <p>{created.person.last_name} {created.person.first_name} · VS <span class="mono">{created.vs_eff}</span></p><p class="muted small">{t('pay.after_s')}</p></Sheet>)}
    {!created && <Sheet title={entry ? `${t('en.edit')} · ${entry.person.last_name} ${entry.person.first_name}` : t('en.add')} onClose={onClose} wide>
      <form class="stack" onSubmit={save} id="entry-form">
        {!entry && !linked && <div class="pksearch stack" id="pk-box">
          <label class="field" for="pk-q"><span>{t('pk.label')}</span>
            <input type="search" id="pk-q" autoComplete="off" maxLength={80} placeholder={t('pk.ph')} value={pq} aria-expanded={open} aria-controls="pk-list"
              onInput={ev => search((ev.target as HTMLInputElement).value)} onKeyDown={pkKey} onFocus={() => { if (found.length && pq.trim()) setOpen(true); }} /></label>
          {open && <div class="suggest pk-list" id="pk-list" role="listbox">
            {found.map((x, i) => <button type="button" role="option" aria-selected={i === act} class={'pk-row' + (x.in_race ? ' dis' : '') + (i === act ? ' on' : '')} title={x.in_race ? t('pk.in_t') : undefined}
              onMouseEnter={() => setAct(i)} onClick={() => choose(i)} data-pk={x.last_name}>
              <span class="row"><b class="grow">{x.last_name} {x.first_name} {x.birth_year && <span class="muted">{x.birth_year}</span>}</b>
                {x.in_race ? <Badge kind="warn">{t('pk.in', { n: x.in_race.seq })}</Badge> : x.member ? <Badge kind="good">{t('pk.member')}{x.member_no ? ' ' + x.member_no : ''}</Badge> : null}</span>
              <span class="small muted">{x.nation && <><Flag code={x.nation} /> {x.nation}</>}{x.club ? ' · ' + x.club : ''}{[x.perm_kids && 'D ' + x.perm_kids, x.perm_open && 'O ' + x.perm_open, x.perm_sport && 'S ' + x.perm_sport].filter(Boolean).map(v => ' · ' + t('pk.perm', { n: String(v) }))}{x.last ? ' · ' + t('pk.last', { r: x.last.race + ' ' + x.last.date.slice(0, 4) }) : ''}</span>
            </button>)}
            {!found.length && <div class="pk-row muted small">{t('pk.none')}</div>}
            <button type="button" role="option" class={'pk-row pk-new' + (act === found.length ? ' on' : '')} onMouseEnter={() => setAct(found.length)} onClick={() => choose(found.length)} id="pk-new">{t(found.length ? 'pk.new2' : 'pk.new')}</button>
          </div>}
          <small class="muted">{t('pk.hint')}</small>
        </div>}
        {entry?.status === 'check' && entry.check_why && <div class="banner warn row" id="en-chk"><span class="grow">⚠ {entry.check_why}</span>
          {e.status === 'check' && <Button size="small" onClick={() => setE({ ...e, status: 'ok' })} id="en-chk-ok">✓ {t('chk.ok')}</Button>}</div>}
        {linked && <div class="banner good row" id="pk-picked"><span class="grow">✓ <b>{f.first_name} {f.last_name}</b>{f.birth_year ? ` (${f.birth_year})` : ''} {t('pk.picked')}</span>
          <Button size="small" onClick={unpick} id="pk-undo">{t('pk.undo')}</Button></div>}
        <div class="grid3">
          <Field label={t('f.first_name')} name="first_name" value={f.first_name} onInput={setP('first_name')} error={errs['person']} required autoComplete="off" readOnly={linked} />
          <Field label={t('f.last_name')} name="last_name" value={f.last_name} onInput={setP('last_name')} required autoComplete="off" readOnly={linked} />
          <Select label={t('f.gender')} name="gender" value={f.gender} onInput={setP('gender')} options={[['M', t('g.M')], ['F', t('g.F')], ['X', t('g.X')]]} disabled={linked} />
        </div>
        <div class="grid3">
          <Field label={t('f.birth_year')} name="birth_year" type="number" inputMode="numeric" value={f.birth_year} onInput={setP('birth_year')} readOnly={linked} />
          <Field label={t('f.nation')} name="nation" value={f.nation} onInput={v => setP('nation')(v.toUpperCase())} maxLength={3} />
          <Field label={t('f.member_no')} name="member_no" value={f.member_no} onInput={setP('member_no')} />
        </div>
        <Field label={t('f.club')} name="club" value={f.club} onInput={setP('club')} list="clubs-dl" autoComplete="off" />
        <datalist id="clubs-dl">{clubs.map(c => <option value={c.name} />)}</datalist>
        <div class="grid2">
          <Field label={t('f.email')} name="email" type="email" value={f.email} onInput={setP('email')} error={errs['person']?.includes('email') ? errs['person'] : undefined} />
          <Field label={t('f.phone')} name="phone" type="tel" value={f.phone} onInput={setP('phone')} />
        </div>
        <div class="grid3">
          <Select label={t('f.category')} name="category_id" value={e.category_id} onInput={v => { catTouched.current = true; setE({ ...e, category_id: v }); }} error={errs.category_id}
            options={[['', '—'], ...cats.map(c => [c.id, catName(c)] as [string, string])]} />
          <div class="stack" style={{ gap: '4px' }}>
            <Field label={t('f.bib')} name="bib" type="number" inputMode="numeric" value={e.bib} onInput={v => setE({ ...e, bib: v })} error={errs.bib}
              placeholder={perm !== null && !e.perm_off && !entry ? String(perm) : undefined} hint={!errs.bib && entry?.bib_warn ? '⚠ ' + entry.bib_warn : undefined} />
            {perm !== null && <div class="small" id="perm-info"><span class="muted">{t('en.perm', { n: perm })}</span>
              <Check name="perm_off" label={t('en.perm_off')} checked={e.perm_off} onChange={v => setE({ ...e, perm_off: v, bib: v && e.bib === String(perm) ? '' : !v && !e.bib && !entry ? '' : e.bib })} /></div>}
          </div>
          {isPara ? <Select label={t('f.para_class')} name="para_class" value={f.para_class} onInput={setP('para_class')} options={[['', '—'], ['PD1', 'PD1'], ['PD2', 'PD2'], ['PD3', 'PD3'], ['PD4', 'PD4']]} />
            : <Field label={t('f.chip')} name="chip" value={e.chip} onInput={v => setE({ ...e, chip: v })} error={errs.chip} />}
        </div>
        {isPara && <div class="grid3"><Field label={t('f.chip')} name="chip" value={e.chip} onInput={v => setE({ ...e, chip: v })} error={errs.chip} /></div>}
        <fieldset class="field"><span>{t('f.events')}</span>
          <div class="chips" id="entry-events">{race.events.filter(x => x.code !== 'R').map(x => (
            <button type="button" class={'chip' + (e.events.includes(x.code) ? ' on' : '')} aria-pressed={e.events.includes(x.code)} onClick={() => toggleEv(x.code)} data-code={x.code}>{evName(x)}</button>
          ))}</div>
          {errs.events && <small class="err">{errs.events}</small>}
        </fieldset>
        <div class="grid3">
          <label class="field"><span>{t('f.paid')}</span><span class="row"><Check label={t('yes')} checked={e.paid} onChange={v => setE({ ...e, paid: v })} name="paid" />
            {e.paid && <Select label="" name="paid_how" value={e.paid_how} onInput={v => setE({ ...e, paid_how: v })} options={[['', '—'], ['transfer', t('pay.h_transfer')], ['cash', t('pay.h_cash')], ['card', t('pay.h_card')]]} />}</span></label>
          <Select label={t('f.pay_method')} name="pay_method" value={e.pay_method} onInput={v => setE({ ...e, pay_method: v })} options={[['', t('pm.')], ['online', t('pm.online')], ['cash', t('pm.cash')]]} />
          <Field label={t('f.vs')} name="vs" value={e.vs} onInput={v => setE({ ...e, vs: v })} placeholder={entry?.vs_eff} />
        </div>
        <div class="grid2">
          <Field label={t('f.discount')} name="discount" value={e.discount} onInput={v => setE({ ...e, discount: v })} error={errs.discount} placeholder={t('f.discount_ph')} />
          <Field label={t('f.seed')} name="seed" value={e.seed} onInput={v => setE({ ...e, seed: v.replace(/\D/g, '') })} inputMode="numeric" hint={t('f.seed_hint')} />
          {/* 2.9.53: měna startovného – jen při zapnutém ceníku v eurech (nebo u přihlášky v €) */}
          {(eurOn(race) || e.currency === 'EUR') && <Select label={t('f.currency')} name="currency" value={e.currency} onInput={v => setE({ ...e, currency: v })}
            options={[["CZK", t("cur.czk")], ["EUR", t("cur.eur")]]} error={errs.currency} />}
        </div>
        <div class="grid2">
          {entry ? <label class="field"><span>{t('en.fee')}</span><span class="small row" id="entry-fee">{entry.fee.text}
            {!entry.paid && (entry.fee.amount ?? 0) > 0 && <Button size="small" onClick={() => setQr(true)} id="entry-qr">{t('pay.qr_entry')}</Button>}</span></label> : <span />}
        </div>
        <div class="grid2">
          <Field label={t('f.team_name')} name="team_name" value={e.team_name} onInput={v => setE({ ...e, team_name: v })} />
          <Select label={t('f.entry_status')} name="status" value={e.status} onInput={v => setE({ ...e, status: v as 'ok' | 'check' })} options={[['ok', t('es.ok')], ['check', t('es.check')]]} />
        </div>
        <TextArea label={t('f.note')} name="note" value={e.note} onInput={v => setE({ ...e, note: v })} rows={2} />
        <div class="stack" style={{ gap: '4px' }}>
          <Check name="consent_gdpr" label={t('f.consent_gdpr')} checked={f.consent_gdpr} onChange={v => setF({ ...f, consent_gdpr: v })} />
          <Check name="consent_publish" label={t('f.consent_publish')} checked={e.consent_publish} onChange={v => setE({ ...e, consent_publish: v })} />
          <Check name="consent_photo" label={t('f.consent_photo')} checked={e.consent_photo} onChange={v => setE({ ...e, consent_photo: v })} />
        </div>
        <div class="actions">
          {entry && (entry.status === 'cancelled'
            ? <Button onClick={() => cancel(false)} id="en-restore">{t('en.restore')}</Button>
            : <Button variant="danger" onClick={() => cancel(true)} id="en-cancel">{t('en.cancel')}</Button>)}
          <span class="grow" />
          <Button onClick={onClose}>{t('cancel')}</Button>
          <Button type="submit" variant="primary" busy={busy}>{t('save')}</Button>
        </div>
      </form>
    </Sheet>}</>
  );
}
