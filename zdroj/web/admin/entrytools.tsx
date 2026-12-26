// Nástroje Registrace (2.8.0, jako 0.21): ⇅ Ranking, hromadná přihláška (z databáze klubu / ze souboru), hromadná úprava, výběr podle čísel.
import { useEffect, useMemo, useRef, useState } from 'preact/hooks';
import { call, type Args, type Ret } from '../shared/api';
import { addTexts, t } from '../shared/i18n';
import { Badge, Button, Check, Field, Select, Sheet, TextArea, toast, toastErr, ask } from '../shared/ui';
import { matches } from '../shared/search';
import { eurOn, evName, type Race } from './races';
import { readFile } from './fed';
import { download } from './results';

type Entry = Ret<'entriesList'>[number];
const CODES = ['Open', 'Sport', 'Děti', 'ParaSup'];

addTexts({
  'et.bulk': 'Hromadná přihláška', 'et.ranking': '⇅ Ranking', 'et.edit': 'Hromadná úprava…', 'et.by_no': 'Vybrat podle čísel',
  'et.how': 'Jak chcete závodníky přihlásit?', 'et.m_club': '👥 Vybrat závodníky klubu z databáze', 'et.m_club_h': 'Napíšete klub, zaškrtnete, kdo startuje, nastavíte disciplíny – např. přihláška na místě.',
  'et.m_file': '📄 Načíst soubor (.xlsx / .csv)', 'et.m_file_h': 'Vyplněná šablona hromadné přihlášky klubu nebo řádky vložené z Excelu.', 'et.back': '← Jiný způsob', 'et.prev': '← Zpět',
  'et.club': 'Klub', 'et.ev_all': 'Disciplíny pro všechny', 'et.find': 'Hledat v seznamu…', 'et.sel_all': 'Vybrat všechny', 'et.in_db': '{n} v databázi · vybráno {s}',
  'et.enter_club': 'Zadejte klub.', 'et.no_persons': 'V databázi není žádný závodník tohoto klubu.', 'et.member': 'člen', 'et.last': 'naposledy', 'et.no_cons': 'bez souhlasu',
  'et.already': 'už přihlášen #{n}', 'et.was_off': 'odhlášen – znovu přihlásit', 'et.next': 'Pokračovat ({n})', 'et.fix': 'Opravte: {x}', 'et.no_g': 'chybí pohlaví', 'et.kids': 'Děti jen do {n} let', 'et.no_ev': 'bez disciplíny',
  'et.sum': '{n} závodníků · {s} startů', 'et.pay': 'Platba', 'et.pay_on': 'Převodem – společná platba klubu (jeden variabilní symbol)', 'et.pay_cash': 'Hotově na místě',
  'et.cons_none': '{n} z vybraných nemá v databázi souhlasy (na webu budou jen pod startovním číslem).', 'et.cons_all': 'Všichni mají souhlasy uložené v databázi.',
  'et.cons': 'Klub potvrzuje souhlasy závodníků (u dětí zákonných zástupců) se zpracováním osobních údajů a se zveřejněním jména', 'et.enter_n': 'Přihlásit {n}',
  'et.done': 'Přihlášeno: {n}{vs}', 'et.file_h': 'Načtěte vyplněnou šablonu (.xlsx), CSV nebo vložte řádky z Excelu (včetně řádku se záhlavím). Rozhodují názvy sloupců. Před uložením uvidíte náhled.',
  'et.tpl': 'Stáhnout šablonu .xlsx', 'et.club_nf': 'Klub (když není v souboru)', 'et.file': 'Soubor', 'et.paste': 'nebo vložte řádky z Excelu', 'et.preview': 'Načíst a zobrazit náhled',
  'et.st_new': 'Nový', 'et.st_update': 'Aktualizace', 'et.st_same': 'Beze změny', 'et.st_check': 'Ke kontrole', 'et.st_error': 'Chyba', 'et.row': 'Ř.', 'et.racer': 'Závodník', 'et.group': 'Kategorie',
  'et.ev': 'Disc.', 'et.state': 'Stav', 'et.note': 'Poznámka', 'et.missing': 'Opravený seznam: tito závodníci klubu v novém seznamu chybí – zaškrtnutí se odhlásí:',
  'et.cons_found': 'Potvrzeno v šabloně.', 'et.cons_nf': 'V šabloně není potvrzeno – noví závodníci budou bez souhlasu se zveřejněním.', 'et.cons_na': 'Šablona pole pro potvrzení nemá – souhlas se zveřejněním podle sloupce Souhlas.',
  'et.club_pay': 'Společná platba klubu (všichni uložení dostanou společný variabilní symbol)', 'et.save_n': 'Uložit vybrané ({n})', 'et.nothing': 'Nic není vybráno.',
  'et.saved': 'Uloženo: {c} nových, {u} aktualizací{o}{vs}', 'et.rk_h': '1 = nejlepší. Kdo nemá ranking, nasadí se na konec losem. „1, 2, 3…“ přečísluje bez mezer a doplní ranking i těm, kdo ho nemají (na konec, abecedně). „Přidělit z rankingu“ dá všem ve skupině pořadí podle rankingu federace (do dne závodu dnešního, pak zmrazeného k datu závodu). Ruční zadání má přednost.',
  'et.shift': 'posunout ostatní při obsazeném čísle', 'et.rk': 'Ranking', 'et.src': 'Původ', 'et.src_rank': 'z rankingu', 'et.src_manual': 'ručně', 'et.src_cleared': 'vymazán',
  'et.sort': 'Seřadit', 'et.renum': '1, 2, 3…', 'et.from_rank': 'Přidělit z rankingu', 'et.clear': 'Vymazat', 'et.clear_q': 'Vymazat ranking celé kategorie? Ranking ho pak sám nedoplní.', 'et.close': 'Hotovo',
  'et.e_h': 'Zaškrtněte, co se má změnit. Ostatní údaje zůstanou, jak jsou. Před uložením uvidíte náhled.', 'et.e_sel': 'Hromadná úprava – vybráno {n}', 'et.e_club': 'Klub', 'et.e_club_ph': 'prázdné = bez klubu',
  'et.e_cat': 'Kategorie', 'et.e_nat': 'Stát', 'et.e_nat_ph': 'CZE, SVK…', 'et.e_ev': 'Disciplíny', 'et.e_add': 'přidat', 'et.e_remove': 'odebrat', 'et.e_set': 'nastavit přesně',
  'et.e_pub': 'Souhlas se zveřejněním jména', 'et.e_photo': 'Souhlas se zveřejněním fotky', 'et.yes': 'udělen', 'et.no': 'neudělen', 'et.e_pay': 'Způsob platby', 'et.p_def': 'výchozí', 'et.p_on': 'online (převodem)', 'et.p_cash': 'hotově na místě',
  'et.e_disc': 'Sleva', 'et.e_disc_ph': '100 · 20 % · osvobozen; prázdné = bez slevy', 'et.e_status': 'Stav přihlášky', 'et.e_note': 'Připojit poznámku', 'et.e_note_ph': 'text se připojí k poznámce s datem',
  'et.e_pv': 'Zobrazit náhled', 'et.e_save': 'Uložit změny ({n})', 'et.st_change': 'Změna', 'et.st_cant': 'Nelze', 'et.e_what': 'Co se změní', 'et.e_done': 'Upraveno: {n}', 'et.undo': 'Vrátit', 'et.undo_bar': 'Poslední hromadnou úpravu ({n} přihlášek, {t}) můžete vrátit do {u}.', 'et.undo_btn': '↶ Vrátit hromadnou úpravu',
  'et.no_h': 'Čísla (oddělte čárkou nebo mezerou, rozsah pomlčkou)', 'et.no_ph': '12, 15, 30–38', 'et.no_hint': 'Hledá se v právě zobrazeném seznamu. Stejné číslo může mít víc sad – zúžíte to filtrem kategorie.',
  'et.no_bad': 'Nerozumím: {x}', 'et.no_empty': 'Zadejte čísla.', 'et.no_found': 'Vybráno: {n}{m}', 'et.no_miss': ' · nenalezena čísla: {x}', 'et.pick': 'Vybrat', 'et.no_racers': 'Zatím nejsou žádní závodníci.',
}, {
  'et.bulk': 'Bulk entry', 'et.ranking': '⇅ Ranking', 'et.edit': 'Bulk edit…', 'et.by_no': 'Select by numbers',
  'et.how': 'How do you want to enter the competitors?', 'et.m_club': '👥 Pick club members from the database', 'et.m_club_h': 'Type the club, tick who races and set the events – e.g. on-site entry.',
  'et.m_file': '📄 Load a file (.xlsx / .csv)', 'et.m_file_h': 'Filled-in club bulk entry template or rows pasted from Excel.', 'et.back': '← Another way', 'et.prev': '← Back',
  'et.club': 'Club', 'et.ev_all': 'Events for everyone', 'et.find': 'Search the list…', 'et.sel_all': 'Select all', 'et.in_db': '{n} in database · selected {s}',
  'et.enter_club': 'Enter a club.', 'et.no_persons': 'No competitor of this club in the database.', 'et.member': 'member', 'et.last': 'last', 'et.no_cons': 'no consent',
  'et.already': 'already entered #{n}', 'et.was_off': 'withdrawn – re-enter', 'et.next': 'Continue ({n})', 'et.fix': 'Fix: {x}', 'et.no_g': 'gender missing', 'et.kids': 'Kids only up to {n}', 'et.no_ev': 'no event',
  'et.sum': '{n} competitors · {s} starts', 'et.pay': 'Payment', 'et.pay_on': 'Bank transfer – one club payment (one reference)', 'et.pay_cash': 'Cash on site',
  'et.cons_none': '{n} of the selected have no consents in the database (shown by bib only).', 'et.cons_all': 'Everyone has consents stored.',
  'et.cons': 'The club confirms the competitors’ (or guardians’) consent to data processing and publishing names', 'et.enter_n': 'Enter {n}',
  'et.done': 'Entered: {n}{vs}', 'et.file_h': 'Load the filled template (.xlsx), a CSV or paste rows from Excel (with the header row). Column names matter. You will see a preview first.',
  'et.tpl': 'Download .xlsx template', 'et.club_nf': 'Club (if not in the file)', 'et.file': 'File', 'et.paste': 'or paste rows from Excel', 'et.preview': 'Load and preview',
  'et.st_new': 'New', 'et.st_update': 'Update', 'et.st_same': 'No change', 'et.st_check': 'Check', 'et.st_error': 'Error', 'et.row': 'Row', 'et.racer': 'Competitor', 'et.group': 'Category',
  'et.ev': 'Ev.', 'et.state': 'State', 'et.note': 'Note', 'et.missing': 'Corrected list: these club members are missing from the new list – ticked ones will be withdrawn:',
  'et.cons_found': 'Confirmed in the template.', 'et.cons_nf': 'Not confirmed in the template – new competitors will have no publishing consent.', 'et.cons_na': 'The template has no confirmation field – publishing consent by the Consent column.',
  'et.club_pay': 'Common club payment (one reference for everyone saved)', 'et.save_n': 'Save selected ({n})', 'et.nothing': 'Nothing selected.',
  'et.saved': 'Saved: {c} new, {u} updated{o}{vs}', 'et.rk_h': '1 = best. Without ranking, seeded last by lot. “1, 2, 3…” renumbers without gaps and adds those without ranking (alphabetically). “Assign from ranking” uses the federation ranking. Manual values take precedence.',
  'et.shift': 'shift others if the number is taken', 'et.rk': 'Ranking', 'et.src': 'Source', 'et.src_rank': 'from ranking', 'et.src_manual': 'manual', 'et.src_cleared': 'cleared',
  'et.sort': 'Sort', 'et.renum': '1, 2, 3…', 'et.from_rank': 'Assign from ranking', 'et.clear': 'Clear', 'et.clear_q': 'Clear the ranking of the whole category? It will not be filled automatically.', 'et.close': 'Done',
  'et.e_h': 'Tick what should change. Everything else stays. You will see a preview first.', 'et.e_sel': 'Bulk edit – {n} selected', 'et.e_club': 'Club', 'et.e_club_ph': 'empty = no club',
  'et.e_cat': 'Category', 'et.e_nat': 'Country', 'et.e_nat_ph': 'CZE, SVK…', 'et.e_ev': 'Events', 'et.e_add': 'add', 'et.e_remove': 'remove', 'et.e_set': 'set exactly',
  'et.e_pub': 'Consent to publish name', 'et.e_photo': 'Consent to publish photos', 'et.yes': 'given', 'et.no': 'not given', 'et.e_pay': 'Payment method', 'et.p_def': 'default', 'et.p_on': 'online (transfer)', 'et.p_cash': 'cash on site',
  'et.e_disc': 'Discount', 'et.e_disc_ph': '100 · 20 % · exempt; empty = none', 'et.e_status': 'Entry state', 'et.e_note': 'Append note', 'et.e_note_ph': 'text is appended with the date',
  'et.e_pv': 'Preview', 'et.e_save': 'Save changes ({n})', 'et.st_change': 'Change', 'et.st_cant': 'Not possible', 'et.e_what': 'What changes', 'et.e_done': 'Updated: {n}', 'et.undo': 'Undo', 'et.undo_bar': 'The last bulk edit ({n} entries, {t}) can be undone until {u}.', 'et.undo_btn': '↶ Undo bulk edit',
  'et.no_h': 'Numbers (comma or space separated, ranges with a dash)', 'et.no_ph': '12, 15, 30–38', 'et.no_hint': 'Searches the list shown. The same number may exist in several sets – narrow by category.',
  'et.no_bad': 'Not understood: {x}', 'et.no_empty': 'Enter numbers.', 'et.no_found': 'Selected: {n}{m}', 'et.no_miss': ' · not found: {x}', 'et.pick': 'Select', 'et.no_racers': 'No competitors yet.',
});

const evLabel = (c: string) => c === 'L' ? 'LD' : c;
const ST_KIND: Record<string, 'good' | 'warn' | 'bad' | 'off'> = { new: 'good', update: 'good', same: 'off', check: 'warn', error: 'bad', change: 'good' };

/* ---------- ⇅ Ranking ---------- */
export function RankingSheet({ race, rows, cat0, onClose, reload }: { race: Race; rows: Entry[]; cat0: string; onClose: () => void; reload: () => Promise<void> | void }) {
  const cats = race.categories.filter(c => rows.some(e => e.status !== 'cancelled' && e.category_id === c.id));
  const [cat, setCat] = useState(cats.some(c => c.id === cat0) ? cat0 : cats[0]?.id ?? '');
  const [shift, setShift] = useState(true);
  const [order, setOrder] = useState(0);
  const list = useMemo(() => rows.filter(e => e.status !== 'cancelled' && e.category_id === cat)
    .sort((a, b) => (a.seed ?? 1e9) - (b.seed ?? 1e9) || a.person.last_name.localeCompare(b.person.last_name, 'cs')), [cat, order, rows]);
  if (!cats.length) return <Sheet title={t('et.ranking')} onClose={onClose}><p class="muted">{t('et.no_racers')}</p></Sheet>;
  const set = async (e: Entry, v: string) => {
    const n = v.trim() === '' ? null : Number(v);
    if (n !== null && (!Number.isInteger(n) || n < 1)) { toastErr(new Error('1, 2, 3…')); return; }
    try { await call('rankingSet', { race_id: race.id, id: e.id, seed: n, shift }); await reload(); setOrder(order + 1); } catch (er) { toastErr(er); }
  };
  const op = async (o: 'renumber' | 'clear' | 'rank') => {
    if (o === 'clear' && !await ask(t('et.clear_q'), { danger: true })) return;
    try { await call('rankingOp', { race_id: race.id, category_id: cat, op: o }); await reload(); setOrder(order + 1); toast(t('saved')); } catch (er) { toastErr(er); }
  };
  const src: Record<string, string> = { rank: t('et.src_rank'), manual: t('et.src_manual'), cleared: t('et.src_cleared') };
  return (
    <Sheet title={t('et.ranking')} onClose={onClose} wide actions={<>
      <Button size="small" onClick={() => setOrder(order + 1)}>{t('et.sort')}</Button><Button size="small" onClick={() => op('renumber')} id="rk-renum">{t('et.renum')}</Button>
      <Button size="small" onClick={() => op('rank')} id="rk-rank">{t('et.from_rank')}</Button><Button size="small" variant="danger" onClick={() => op('clear')}>{t('et.clear')}</Button>
      <span class="grow" /><Button onClick={onClose}>{t('et.close')}</Button></>}>
      <div class="stack" id="rk-sheet">
        <div class="row"><Select label="" name="rk-cat" value={cat} onInput={setCat} options={cats.map(c => [c.id, c.name] as [string, string])} /><Check label={t('et.shift')} checked={shift} onChange={setShift} /></div>
        <p class="small muted">{t('et.rk_h')}</p>
        <div class="scroll"><table class="table" id="rk-tbl"><thead><tr><th class="num">{t('et.rk')}</th><th>{t('et.racer')}</th><th class="hide-s">{t('et.club')}</th><th>{t('et.src')}</th></tr></thead>
          <tbody>{list.map(e => <tr key={e.id + ':' + (e.seed ?? '')}>
            <td class="num"><input class="rk-in" inputMode="numeric" defaultValue={e.seed !== null ? String(e.seed) : ''} data-rk={e.person.last_name}
              onChange={ev => set(e, (ev.target as HTMLInputElement).value)} /></td>
            <td><b>{e.person.last_name} {e.person.first_name}</b> {e.bib !== null && <span class="muted small">#{e.bib}</span>}</td>
            <td class="hide-s small">{e.person.club}</td><td class="small muted">{src[e.seed_src] ?? ''}</td></tr>)}</tbody></table></div>
      </div>
    </Sheet>
  );
}

/* ---------- hromadná přihláška: volba způsobu ---------- */
export function BulkSheet({ race, onClose, reload }: { race: Race; onClose: () => void; reload: () => void }) {
  const [mode, setMode] = useState<'' | 'club' | 'file'>('');
  if (mode === 'club') return <ClubSheet race={race} onBack={() => setMode('')} onClose={onClose} reload={reload} />;
  if (mode === 'file') return <FileSheet race={race} onBack={() => setMode('')} onClose={onClose} reload={reload} />;
  return (
    <Sheet title={t('et.bulk')} onClose={onClose} actions={<Button onClick={onClose}>{t('cancel')}</Button>}>
      <p class="muted small">{t('et.how')}</p>
      <div class="choose">
        <button type="button" class="btn chooseb" data-bm="club" onClick={() => setMode('club')}><span><b>{t('et.m_club')}</b><small>{t('et.m_club_h')}</small></span></button>
        <button type="button" class="btn chooseb" data-bm="file" onClick={() => setMode('file')}><span><b>{t('et.m_file')}</b><small>{t('et.m_file_h')}</small></span></button>
      </div>
    </Sheet>
  );
}

type Roster = Ret<'clubRoster'>;
function ClubSheet({ race, onBack, onClose, reload }: { race: Race; onBack: () => void; onClose: () => void; reload: () => void }) {
  const evCodes = race.events.map(e => e.code).filter(c => c !== 'R');
  const [club, setClub] = useState('');
  const [r, setR] = useState<Roster | null>(null);
  const [sel, setSel] = useState<Set<string>>(new Set());
  const [code, setCode] = useState<Record<string, string>>({});
  const [ev, setEv] = useState<Record<string, string[]>>({});
  const [all, setAll] = useState<string[]>(evCodes.filter(c => !c.startsWith('P')));
  const [q, setQ] = useState('');
  const [step, setStep] = useState<'pick' | 'confirm'>('pick');
  const [pay, setPay] = useState<'online' | 'cash'>('cash');
  const [cur, setCur] = useState<'CZK' | 'EUR'>('CZK');   // 2.9.53: měna startovného celé přihlášky klubu
  const [cons, setCons] = useState(false);
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const tm = useRef(0);
  useEffect(() => {
    window.clearTimeout(tm.current);
    tm.current = window.setTimeout(() => call('clubRoster', { race_id: race.id, club }).then(x => {
      setR(p => { if (!p || p.club !== x.club) { setSel(new Set()); setCode({}); setEv({}); } return x; });
    }).catch(toastErr), 300);
  }, [club]);
  const persons = r?.persons ?? [];
  const evOf = (id: string) => ev[id] ?? all;
  const codeOf = (p: Roster['persons'][number]) => code[p.id] ?? p.code;
  const problem = (p: Roster['persons'][number]) => {
    if (p.gender !== 'M' && p.gender !== 'F') return t('et.no_g');
    if (codeOf(p) === 'Děti' && (p.birth_year === null || r!.year - p.birth_year > r!.kids_max)) return t('et.kids', { n: r!.kids_max });
    if (!evOf(p.id).length) return t('et.no_ev');
    return '';
  };
  const free = (p: Roster['persons'][number]) => !(p.in_race && !p.in_race.off);
  const shown = persons.filter(p => matches(q, { text: [p.last_name, p.first_name, String(p.birth_year ?? '')] }));
  const pick = (id: string, on?: boolean) => { const s = new Set(sel); if (on ?? !s.has(id)) s.add(id); else s.delete(id); setSel(s); };
  const picked = persons.filter(p => sel.has(p.id));
  const next = () => {
    const bad = picked.filter(problem);
    if (bad.length) { setErr(t('et.fix', { x: bad.map(p => `${p.last_name} ${p.first_name} (${problem(p)})`).join(', ') })); return; }
    setErr(''); setStep('confirm');
  };
  const save = async () => {
    setBusy(true); setErr('');
    try {
      const x = await call('clubCreate', { race_id: race.id, club: r?.club || club, pay, consent: cons, currency: cur, items: picked.map(p => ({ person_id: p.id, code: codeOf(p) as Args<'clubCreate'>['items'][number]['code'], events: evOf(p.id) })) });
      toast(t('et.done', { n: x.count, vs: x.vs ? ' · VS ' + x.vs : '' })); reload(); onClose();
    } catch (er) { setErr(er instanceof Error ? er.message : String(er)); } finally { setBusy(false); }
  };
  if (step === 'confirm') {
    const noCons = picked.filter(p => !p.consent).length;
    return (
      <Sheet title={`👥 ${r?.club || t('et.bulk')} – ${picked.length}`} onClose={onClose} actions={<><Button onClick={() => setStep('pick')}>{t('et.prev')}</Button><Button variant="primary" busy={busy} onClick={save} id="co-save">{t('et.enter_n', { n: picked.length })}</Button></>}>
        <div class="stack">
          <p class="small">{t('et.sum', { n: picked.length, s: picked.reduce((a, p) => a + evOf(p.id).length, 0) })}: {picked.map(p => p.last_name + ' ' + p.first_name).join(', ')}</p>
          <fieldset class="field"><span>{t('et.pay')}</span>
            <label class="check"><input type="radio" name="co-pay" checked={pay === 'online'} onChange={() => setPay('online')} /> {t('et.pay_on')}</label>
            <label class="check"><input type="radio" name="co-pay" checked={pay === 'cash'} onChange={() => setPay('cash')} /> {t('et.pay_cash')}</label></fieldset>
          {eurOn(race) && <fieldset class="field" id="co-cur"><span>{t('f.currency')}</span>
            <label class="check"><input type="radio" name="co-cur" checked={cur === 'CZK'} onChange={() => setCur('CZK')} /> {t('cur.czk')}</label>
            <label class="check"><input type="radio" name="co-cur" checked={cur === 'EUR'} onChange={() => setCur('EUR')} /> {t('cur.eur')}</label></fieldset>}
          <div class={'banner ' + (noCons ? 'warn' : 'good') + ' small'}>{noCons ? t('et.cons_none', { n: noCons }) : t('et.cons_all')}
            <div style={{ marginTop: '6px' }}><Check label={t('et.cons')} checked={cons} onChange={setCons} name="co-cons" /></div></div>
          {err && <p class="err" style={{ whiteSpace: 'pre-line' }}>{err}</p>}
        </div>
      </Sheet>
    );
  }
  return (
    <Sheet title={'👥 ' + t('et.m_club').replace(/^👥\s*/, '')} onClose={onClose} wide actions={<><Button onClick={onBack}>{t('et.back')}</Button><span class="grow" /><Button onClick={onClose}>{t('cancel')}</Button>
      <Button variant="primary" disabled={!sel.size} onClick={next} id="co-next">{t('et.next', { n: sel.size })}</Button></>}>
      <div class="stack" id="co-sheet">
        <label class="field"><span>{t('et.club')}</span><input list="co-clubs" value={club} onInput={e => setClub((e.target as HTMLInputElement).value)} autoComplete="off" id="co-club" />
          <datalist id="co-clubs">{(r?.clubs ?? []).map(c => <option value={c} />)}</datalist></label>
        <fieldset class="field"><span>{t('et.ev_all')}</span><div class="row">{evCodes.map(c => <label class="check"><input type="checkbox" checked={all.includes(c)}
          onChange={e => setAll((e.target as HTMLInputElement).checked ? evCodes.filter(x => x === c || all.includes(x)) : all.filter(x => x !== c))} /> {evName(race.events.find(x => x.code === c)!)}</label>)}</div></fieldset>
        <div class="row"><input class="inp" type="search" placeholder={t('et.find')} value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} style={{ maxWidth: '240px' }} />
          <span class="muted small grow">{persons.length ? t('et.in_db', { n: persons.length, s: sel.size }) : ''}</span>
          {persons.length > 0 && <Button size="small" onClick={() => { const f = persons.filter(free); const on = !f.every(p => sel.has(p.id)); setSel(on ? new Set(f.map(p => p.id)) : new Set()); }}>{t('et.sel_all')}</Button>}</div>
        <div class="scroll"><table class="table" id="co-tbl"><tbody>
          {!persons.length && <tr><td class="muted">{r?.club ? t('et.no_persons') : t('et.enter_club')}</td></tr>}
          {shown.map(p => { const inr = !free(p); const on = sel.has(p.id); const pr = on ? problem(p) : ''; const d = evOf(p.id);
            return <tr class={(inr ? 'dim ' : '') + (on ? 'sel' : '')}>
              <td><input type="checkbox" checked={on} disabled={inr} onChange={() => pick(p.id)} data-pick={p.last_name} /></td>
              <td><b>{p.last_name} {p.first_name}</b> <span class="muted small">{p.birth_year ?? '–'} · {p.gender === 'F' ? 'Ž' : p.gender === 'M' ? 'M' : '?'}</span>
                <div class="small muted">{[p.member ? t('et.member') : '', p.last ? `${t('et.last')} ${p.last.race} ${p.last.date.slice(0, 4)}` : ''].filter(Boolean).join(' · ')}
                  {!p.consent && <span class="warn-text"> · {t('et.no_cons')}</span>}</div></td>
              <td>{!inr && <select class="inp" value={codeOf(p)} onInput={e => { setCode({ ...code, [p.id]: (e.target as HTMLSelectElement).value }); pick(p.id, true); }}>{CODES.map(c => <option value={c}>{c}</option>)}</select>}</td>
              <td class="nowrap">{!inr && evCodes.map(c => <button type="button" class={'dsc' + (d.includes(c) ? '' : ' off')} title={c}
                onClick={() => { const s = new Set(d); if (s.has(c)) s.delete(c); else s.add(c); setEv({ ...ev, [p.id]: evCodes.filter(x => s.has(x)) }); pick(p.id, true); }}>{evLabel(c)}</button>)}</td>
              <td class="small hide-s">{inr ? t('et.already', { n: p.in_race!.seq }) : p.in_race?.off ? <span class="muted">{t('et.was_off')}</span> : pr ? <span class="err">⚠ {pr}</span> : ''}</td></tr>; })}
        </tbody></table></div>
        {err && <p class="err">{err}</p>}
      </div>
    </Sheet>
  );
}

type Prev = Ret<'bulkPreview'>;
function FileSheet({ race, onBack, onClose, reload }: { race: Race; onBack: () => void; onClose: () => void; reload: () => void }) {
  const [file, setFile] = useState<{ name: string; data: string } | null>(null);
  const [text, setText] = useState('');
  const [club, setClub] = useState('');
  const [p, setP] = useState<Prev | null>(null);
  const [pick, setPick] = useState<Set<number>>(new Set());
  const [off, setOff] = useState<Set<string>>(new Set());
  const [cons, setCons] = useState(false);
  const [clubPay, setClubPay] = useState(false);
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const src = () => (file ? { file } : { text });
  const preview = async () => {
    setBusy(true); setErr('');
    try {
      const x = await call('bulkPreview', { race_id: race.id, ...src(), club });
      setP(x); setCons(x.consent === true);
      setPick(new Set(x.rows.filter(r => r.status === 'new' || r.status === 'update').map(r => r.row))); setOff(new Set());
    } catch (er) { setErr(er instanceof Error ? er.message : String(er)); } finally { setBusy(false); }
  };
  const save = async () => {
    if (!pick.size && !off.size) { setErr(t('et.nothing')); return; }
    setBusy(true); setErr('');
    try {
      const consent = cons ? true : p!.consent_found === null ? null : false;
      const x = await call('bulkSave', { race_id: race.id, ...src(), club, pick: [...pick], off: [...off], club_pay: clubPay, consent });
      toast(t('et.saved', { c: x.created, u: x.updated, o: x.off ? ' · −' + x.off : '', vs: x.vs ? ' · VS ' + x.vs : '' })); reload(); onClose();
    } catch (er) { setErr(er instanceof Error ? er.message : String(er)); } finally { setBusy(false); }
  };
  const tpl = async () => { try { const x = await call('bulkTemplate', { race_id: race.id }); download(x.name, x.data, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); } catch (er) { toastErr(er); } };
  if (p) {
    const c = p.counts;
    return (
      <Sheet title={t('et.bulk') + (p.club ? ' – ' + p.club : '')} onClose={onClose} wide actions={<><Button onClick={() => setP(null)}>{t('et.prev')}</Button>
        <Button variant="primary" busy={busy} onClick={save} id="bk-save">{t('et.save_n', { n: pick.size })}</Button></>}>
        <div class="stack" id="bk-prev">
          <p class="row">{(['new', 'update', 'same', 'check', 'error'] as const).filter(k => c[k]).map(k => <Badge kind={ST_KIND[k] === 'off' ? undefined : ST_KIND[k]}>{t('et.st_' + k)}: {c[k]}</Badge>)}</p>
          <div class="scroll"><table class="table small" id="bk-tbl"><thead><tr><th /><th class="num">{t('et.row')}</th><th>{t('et.racer')}</th><th class="hide-s">{t('et.group')}</th><th>{t('et.ev')}</th><th>{t('et.state')}</th><th>{t('et.note')}</th></tr></thead>
            <tbody>{p.rows.map(r => { const dis = r.status === 'error' || r.status === 'same';
              return <tr class={dis ? 'dim' : ''}><td><input type="checkbox" disabled={dis} checked={pick.has(r.row)} onChange={() => { const s = new Set(pick); if (s.has(r.row)) s.delete(r.row); else s.add(r.row); setPick(s); }} /></td>
                <td class="num">{r.row}</td><td><b>{r.name}</b> {r.birth_year && <span class="muted">{r.birth_year}</span>}</td><td class="hide-s">{r.group}</td>
                <td class="nowrap">{r.events.map(e => <span class="dchip">{evLabel(e)}</span>)}</td><td><Badge kind={ST_KIND[r.status] === 'off' ? undefined : ST_KIND[r.status]}>{t('et.st_' + r.status)}</Badge></td>
                <td>{[...r.msg, ...r.changes].map(x => <div>{x}</div>)}</td></tr>; })}</tbody></table></div>
          {p.missing.length > 0 && <div class="banner warn small"><b>{t('et.missing')}</b>
            <div class="row">{p.missing.map(m => <label class="check"><input type="checkbox" checked={off.has(m.id)} onChange={() => { const s = new Set(off); if (s.has(m.id)) s.delete(m.id); else s.add(m.id); setOff(s); }} /> #{m.seq} {m.name}</label>)}</div></div>}
          <div class={'banner small ' + (p.consent === true ? 'good' : p.consent === false ? 'warn' : '')}>
            <Check label={t('et.cons')} checked={cons} onChange={setCons} name="bk-consent" />
            <div>{p.consent_found === true ? t('et.cons_found') : p.consent_found === false ? t('et.cons_nf') : t('et.cons_na')}</div></div>
          <Check label={t('et.club_pay')} checked={clubPay} onChange={setClubPay} name="bk-pay" />
          {err && <p class="err">{err}</p>}
        </div>
      </Sheet>
    );
  }
  return (
    <Sheet title={t('et.m_file')} onClose={onClose} wide actions={<><Button onClick={onBack}>{t('et.back')}</Button><span class="grow" /><Button onClick={onClose}>{t('cancel')}</Button>
      <Button variant="primary" busy={busy} disabled={!file && !text.trim()} onClick={preview} id="bk-go">{t('et.preview')}</Button></>}>
      <div class="stack" id="bk-sheet">
        <p class="small muted">{t('et.file_h')} <a href="#" onClick={e => { e.preventDefault(); tpl(); }} id="bk-tpl">{t('et.tpl')}</a></p>
        <Field label={t('et.club_nf')} name="bk-club" value={club} onInput={setClub} />
        <label class="field"><span>{t('et.file')}</span><input type="file" accept=".xlsx,.csv,.txt" id="bk-file" onChange={async e => { const f = (e.target as HTMLInputElement).files?.[0]; setFile(f ? await readFile(f) : null); }} /></label>
        <TextArea label={t('et.paste')} name="bk-text" value={text} onInput={setText} rows={6} />
        {err && <p class="err">{err}</p>}
      </div>
    </Sheet>
  );
}

/* ---------- hromadná úprava ---------- */
type EditRes = Ret<'entriesEdit'>;
/** 2.9.96: vrácení poslední hromadné úpravy (do hodiny). */
export async function undoBulkEdit(raceId: string, reload: () => void) {
  try { const r = await call('entriesEditUndo', { race_id: raceId }); toast(r.message); } catch (e) { toastErr(e); }
  reload();
}

export function EditSheet({ race, ids, clubs, onClose, reload }: { race: Race; ids: string[]; clubs: string[]; onClose: () => void; reload: () => void }) {
  const [on, setOn] = useState<Record<string, boolean>>({});
  const [v, setV] = useState({ club: '', code: 'Open', nation: '', ev_mode: 'add', ev_list: [] as string[], pub: '1', photo: '1', pay_method: '', discount: '', currency: 'CZK', status: 'ok', note: '' });
  const [res, setRes] = useState<EditRes | null>(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const S = (k: keyof typeof v) => (x: string) => { setV({ ...v, [k]: x }); setRes(null); };
  const tog = (k: string) => { setOn({ ...on, [k]: !on[k] }); setRes(null); };
  const args = (preview: boolean): Args<'entriesEdit'> => {
    const set: Args<'entriesEdit'>['set'] = {};
    if (on.club) set.club = v.club;
    if (on.code) set.code = v.code as typeof set.code;
    if (on.nation) set.nation = v.nation;
    if (on.pay) set.pay_method = v.pay_method as typeof set.pay_method;
    if (on.discount) set.discount = v.discount;
    if (on.currency) set.currency = v.currency as 'CZK' | 'EUR';
    if (on.pub) set.consent_publish = v.pub === '1';
    if (on.photo) set.consent_photo = v.photo === '1';
    if (on.status) set.status = v.status as typeof set.status;
    return { race_id: race.id, ids, preview, set, ...(on.ev ? { events: { mode: v.ev_mode as 'add', list: v.ev_list } } : {}), note: on.note ? v.note : '' };
  };
  const run = async (preview: boolean) => {
    setBusy(true); setErr('');
    try {
      const r = await call('entriesEdit', args(preview));
      if (preview) setRes(r); else { toast(t('et.e_done', { n: r.counts.change ?? 0 }), { action: { label: t('et.undo'), run: () => undoBulkEdit(race.id, reload) } }); reload(); onClose(); }
    } catch (er) { setErr(er instanceof Error ? er.message : String(er)); } finally { setBusy(false); }
  };
  const row = (k: string, label: string, ctl: preact.ComponentChildren) =>
    <div class={'be-row' + (on[k] ? ' on' : '')}><label class="check"><input type="checkbox" checked={!!on[k]} onChange={() => tog(k)} data-on={k} /> {label}</label><div class="be-ctl">{ctl}</div></div>;
  const sel = (k: keyof typeof v, opts: [string, string][]) => <select class="inp" disabled={!on[k === 'pay_method' ? 'pay' : k === 'pub' || k === 'photo' ? k : k]} value={v[k] as string} onInput={e => S(k)((e.target as HTMLSelectElement).value)}>{opts.map(([a, b]) => <option value={a}>{b}</option>)}</select>;
  const evs = race.events.map(e => e.code);
  return (
    <Sheet title={t('et.e_sel', { n: ids.length })} onClose={onClose} wide actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button busy={busy} onClick={() => run(true)} id="be-pv">{t('et.e_pv')}</Button>
      {res && (res.counts.change ?? 0) > 0 && <Button variant="primary" busy={busy} onClick={() => run(false)} id="be-save">{t('et.e_save', { n: res.counts.change })}</Button>}</>}>
      <div class="stack" id="be-sheet">
        <p class="small muted">{t('et.e_h')}</p>
        <div>
          {row('club', t('et.e_club'), <><input class="inp" list="be-clubs" disabled={!on.club} value={v.club} placeholder={t('et.e_club_ph')} onInput={e => S('club')((e.target as HTMLInputElement).value)} /><datalist id="be-clubs">{clubs.map(c => <option value={c} />)}</datalist></>)}
          {row('code', t('et.e_cat'), sel('code', CODES.map(c => [c, c])))}
          {row('nation', t('et.e_nat'), <input class="inp" disabled={!on.nation} value={v.nation} placeholder={t('et.e_nat_ph')} maxLength={40} onInput={e => S('nation')((e.target as HTMLInputElement).value)} />)}
          {row('ev', t('et.e_ev'), <div class="row"><select class="inp" disabled={!on.ev} value={v.ev_mode} onInput={e => S('ev_mode')((e.target as HTMLSelectElement).value)}>
            <option value="add">{t('et.e_add')}</option><option value="remove">{t('et.e_remove')}</option><option value="set">{t('et.e_set')}</option></select>
            {evs.map(c => <label class="check"><input type="checkbox" disabled={!on.ev} checked={v.ev_list.includes(c)} onChange={e => { setV({ ...v, ev_list: (e.target as HTMLInputElement).checked ? evs.filter(x => x === c || v.ev_list.includes(x)) : v.ev_list.filter(x => x !== c) }); setRes(null); }} /> {evLabel(c)}</label>)}</div>)}
          {row('pub', t('et.e_pub'), sel('pub', [['1', t('et.yes')], ['0', t('et.no')]]))}
          {row('photo', t('et.e_photo'), sel('photo', [['1', t('et.yes')], ['0', t('et.no')]]))}
          {row('pay', t('et.e_pay'), sel('pay_method', [['', t('et.p_def')], ['online', t('et.p_on')], ['cash', t('et.p_cash')]]))}
          {row('discount', t('et.e_disc'), <input class="inp" disabled={!on.discount} value={v.discount} placeholder={t('et.e_disc_ph')} maxLength={20} onInput={e => S('discount')((e.target as HTMLInputElement).value)} />)}
          {eurOn(race) && row('currency', t('f.currency'), sel('currency', [['CZK', t('cur.czk')], ['EUR', t('cur.eur')]]))}
          {row('status', t('et.e_status'), sel('status', [['ok', t('es.ok')], ['check', t('es.check')]]))}
          {row('note', t('et.e_note'), <input class="inp" disabled={!on.note} value={v.note} placeholder={t('et.e_note_ph')} maxLength={500} onInput={e => S('note')((e.target as HTMLInputElement).value)} />)}
        </div>
        {res && <>
          <p class="row">{(['change', 'same', 'error'] as const).filter(k => res.counts[k]).map(k => <Badge kind={k === 'change' ? 'good' : k === 'error' ? 'bad' : undefined}>{t(k === 'error' ? 'et.st_cant' : 'et.st_' + k)}: {res.counts[k]}</Badge>)}</p>
          <div class="scroll"><table class="table small" id="be-tbl"><thead><tr><th class="num">#</th><th>{t('et.racer')}</th><th>{t('et.state')}</th><th>{t('et.e_what')}</th></tr></thead>
            <tbody>{res.items.map(i => <tr class={i.status === 'change' ? '' : 'dim'}><td class="num">{i.bib ?? ''}</td><td><b>{i.name}</b></td>
              <td><Badge kind={i.status === 'change' ? 'good' : i.status === 'error' ? 'bad' : undefined}>{t(i.status === 'error' ? 'et.st_cant' : 'et.st_' + i.status)}</Badge></td>
              <td>{i.status === 'error' ? <span class="err">{i.msg}</span> : i.changes.map(x => <div>{x}</div>)}{!i.changes.length && i.status !== 'error' ? '–' : ''}</td></tr>)}</tbody></table></div>
        </>}
        {err && <p class="err">{err}</p>}
      </div>
    </Sheet>
  );
}

/* ---------- výběr podle startovních čísel ---------- */
export function ByNumbersSheet({ list, onClose, onPick }: { list: Entry[]; onClose: () => void; onPick: (ids: string[]) => void }) {
  const [txt, setTxt] = useState('');
  const [err, setErr] = useState('');
  const go = () => {
    const want = new Set<number>(); const bad: string[] = [];
    for (const part of txt.split(/[\s,;]+/).filter(Boolean)) {
      const m = part.match(/^(\d+)(?:[-–](\d+))?$/);
      if (!m) { bad.push(part); continue; }
      const a = +m[1], b = m[2] ? +m[2] : a;
      if (b < a || b - a > 2000) { bad.push(part); continue; }
      for (let i = a; i <= b; i++) want.add(i);
    }
    if (bad.length) { setErr(t('et.no_bad', { x: bad.join(', ') })); return; }
    if (!want.size) { setErr(t('et.no_empty')); return; }
    const found = list.filter(e => e.bib !== null && want.has(e.bib));
    const miss = [...want].filter(n => !found.some(e => e.bib === n));
    onPick(found.map(e => e.id));
    toast(t('et.no_found', { n: found.length, m: miss.length ? t('et.no_miss', { x: miss.slice(0, 15).join(', ') + (miss.length > 15 ? '…' : '') }) : '' }));
  };
  return (
    <Sheet title={t('et.by_no')} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" onClick={go} id="bn-go">{t('et.pick')}</Button></>}>
      <div class="stack"><TextArea label={t('et.no_h')} name="bn-t" value={txt} onInput={setTxt} rows={3} hint={t('et.no_ph')} /><p class="small muted">{t('et.no_hint')}</p>{err && <p class="err">{err}</p>}</div>
    </Sheet>
  );
}
