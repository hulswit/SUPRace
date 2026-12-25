import { useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { inkOn } from '../shared/color';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Check, Sheet, toast, toastErr } from '../shared/ui';
import { printJsx } from './printheats';
import { missText } from './desk';
import { evName, raceYear, type Race } from './races';
import { subOf } from './entries';

/**
 * Tisk startovní listiny (2.8.19, jako 0.21.18.32): A – pro kluby (výdej čísel, každý klub na samostatné stránce, abecedně, s platbou),
 * B – po disciplínách a kategoriích (pro startéry a rozhodčí, podle čísla, long distance po vlnách se sloupci Start / Cíl, každá disciplína
 * na nové stránce). Jen přihlášení (bez odhlášených); kontakty ani poznámky se netisknou. Jména všech – listina je pro pořadatele a kluby.
 */
addTexts({
  'sl.title': '🖨 Startovní listina', 'sl.club': 'Pro kluby', 'sl.club_s': 'Výdej čísel – každý klub na samostatné stránce, abecedně, s platbou.',
  'sl.disc': 'Po disciplínách a kategoriích', 'sl.disc_s': 'Pro startéry a rozhodčí – podle čísla, long distance po vlnách. Každá disciplína na nové stránce.',
  'sl.clubs': 'Kluby', 'sl.clubs_all': 'Všechny kluby ({n})', 'sl.clubs_filter': 'Jen podle filtru Registrace ({n})', 'sl.no_club': 'Jednotlivci (bez klubu)',
  'sl.discs': 'Disciplína', 'sl.discs_all': 'Všechny disciplíny', 'sl.pay': 'Startovné a platba (zaplaceno / k doplacení, VS)', 'sl.check': 'I přihlášky ke kontrole',
  'sl.hint': 'Jen přihlášení závodníci (bez odhlášených). Kontakty ani poznámky se netisknou; jména jsou i bez souhlasu se zveřejněním – listina je pro pořadatele a kluby.',
  'sl.print': 'Tisknout', 'sl.nobody': 'Nikdo k tisku.', 'sl.h_club': '{c} – startovní čísla', 'sl.h_disc': '{d} – startovní listina', 'sl.n': '{n} závodníků',
  'sl.no': 'Č.', 'sl.who': 'Závodník', 'sl.year': 'Ročník', 'sl.cat': 'Kategorie', 'sl.events': 'Disciplíny', 'sl.payc': 'Platba', 'sl.clubc': 'Klub', 'sl.sub': 'Podkategorie',
  'sl.start': 'Start', 'sl.fin': 'Cíl', 'sl.check_c': '✓', 'sl.wave': 'Vlna {w}', 'sl.paid': '✓ zaplaceno', 'sl.free': 'osvobozen', 'sl.missing': 'cena?',
  'sl.due': 'K doplacení: {a}', 'sl.vs': 'VS {v}', 'sl.all_paid': 'Vše zaplaceno.', 'sl.nm': 'Cena neurčena: {n}× (doplňte v Registraci)', 'sl.no_group': 'Bez skupiny',
}, {
  'sl.title': '🖨 Start list', 'sl.club': 'For clubs', 'sl.club_s': 'Bib hand-out – each club on its own page, alphabetically, with payment.',
  'sl.disc': 'By event and category', 'sl.disc_s': 'For starters and judges – by bib, long distance by waves. Each event on a new page.',
  'sl.clubs': 'Clubs', 'sl.clubs_all': 'All clubs ({n})', 'sl.clubs_filter': 'Only the Registration filter ({n})', 'sl.no_club': 'Individuals (no club)',
  'sl.discs': 'Event', 'sl.discs_all': 'All events', 'sl.pay': 'Entry fee and payment (paid / to pay, reference)', 'sl.check': 'Include entries to check',
  'sl.hint': 'Only entered competitors (no cancelled). No contacts or notes; names are printed even without consent to publish – the list is for organisers and clubs.',
  'sl.print': 'Print', 'sl.nobody': 'Nobody to print.', 'sl.h_club': '{c} – bibs', 'sl.h_disc': '{d} – start list', 'sl.n': '{n} competitors',
  'sl.no': 'No.', 'sl.who': 'Competitor', 'sl.year': 'Year', 'sl.cat': 'Category', 'sl.events': 'Events', 'sl.payc': 'Payment', 'sl.clubc': 'Club', 'sl.sub': 'Subcategory',
  'sl.start': 'Start', 'sl.fin': 'Finish', 'sl.check_c': '✓', 'sl.wave': 'Wave {w}', 'sl.paid': '✓ paid', 'sl.free': 'exempt', 'sl.missing': 'price?',
  'sl.due': 'To pay: {a}', 'sl.vs': 'ref. {v}', 'sl.all_paid': 'All paid.', 'sl.nm': 'Price not set: {n}× (fix in Registration)', 'sl.no_group': 'No group',
});

type Entry = Ret<'entriesList'>[number];
const DSHORT: Record<string, string> = { S: 'S', T: 'T', L: 'LD', PS: 'PS', PT: 'PT', PL: 'PL', R: 'R' };
const norm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
const money = (v: number, cur = 'CZK') => v.toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') + (cur === 'EUR' ? ' €' : ' Kč');
const fmtD = (d: string | null) => d ? new Date(d + 'T12:00:00').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') : '';

export function StartListSheet({ race, rows, filtered, noPay, onClose }: { race: Race; rows: Entry[]; filtered: Entry[]; noPay?: boolean; onClose: () => void }) {
  const act = rows.filter(e => e.status !== 'cancelled');
  const clubs = [...new Set(act.map(e => e.person.club || ''))].sort((a, b) => Number(a === '') - Number(b === '') || norm(a).localeCompare(norm(b)));
  const discs = race.events.map(e => e.code);
  const [kind, setKind] = useState<'club' | 'disc'>('club');
  const [club, setClub] = useState('*');
  const [disc, setDisc] = useState('*');
  const [pay, setPay] = useState(!noPay);
  const [check, setCheck] = useState(true);
  const [busy, setBusy] = useState(false);
  const go = async () => {
    let list = act.filter(e => check || e.status !== 'check');
    if (kind === 'club') {
      if (club === '#') { const ids = new Set(filtered.map(e => e.id)); list = list.filter(e => ids.has(e.id)); }
      else if (club !== '*') list = list.filter(e => (e.person.club || '') === club);
      if (!list.length) { toast(t('sl.nobody'), { err: true }); return; }
      onClose(); printJsx(<ClubPages race={race} list={list} pay={pay} />);
      return;
    }
    const ds = discs.filter(d => d !== 'R' && (disc === '*' || disc === d) && list.some(e => e.events.includes(d)));
    if (!ds.length) { toast(t('sl.nobody'), { err: true }); return; }
    // vlny long distance (skutečné, včetně para podle druhu závodu) z časomíry
    const waves: Record<string, Record<string, number>> = {};
    if (ds.some(d => d === 'L' || d === 'PL')) {
      setBusy(true);
      try {
        const st = await call('timingState', { race_id: race.id });
        for (const ev of st.events) if (ev.kind === 'wave') waves[ev.code] = Object.fromEntries(ev.rows.map(r => [r.id, r.wave]));
      } catch (e) { toastErr(e); } finally { setBusy(false); }
    }
    onClose(); printJsx(<DiscPages race={race} list={list} discs={ds} waves={waves} />);
  };
  return (
    <Sheet title={t('sl.title')} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" busy={busy} onClick={go} id="sl-go">{t('sl.print')}</Button></>}>
      <div class="stack" id="sl-sheet">
        <label class="sl-opt"><input type="radio" name="sl-k" value="club" checked={kind === 'club'} onChange={() => setKind('club')} />
          <span><b>{t('sl.club')}</b><br /><small class="muted">{t('sl.club_s')}</small></span></label>
        <label class="sl-opt"><input type="radio" name="sl-k" value="disc" checked={kind === 'disc'} onChange={() => setKind('disc')} />
          <span><b>{t('sl.disc')}</b><br /><small class="muted">{t('sl.disc_s')}</small></span></label>
        {kind === 'club' ? <label class="field" for="sl-club"><span>{t('sl.clubs')}</span>
          <select id="sl-club" value={club} onInput={e => setClub((e.target as HTMLSelectElement).value)}>
            <option value="*">{t('sl.clubs_all', { n: clubs.length })}</option><option value="#">{t('sl.clubs_filter', { n: filtered.filter(e => e.status !== 'cancelled').length })}</option>
            {clubs.map(c => <option value={c}>{c || t('sl.no_club')}</option>)}</select></label>
          : <label class="field" for="sl-disc"><span>{t('sl.discs')}</span>
            <select id="sl-disc" value={disc} onInput={e => setDisc((e.target as HTMLSelectElement).value)}>
              <option value="*">{t('sl.discs_all')}</option>{race.events.filter(e => e.code !== 'R').map(e => <option value={e.code}>{evName(e)}</option>)}</select></label>}
        {kind === 'club' && !noPay && <Check label={t('sl.pay')} checked={pay} onChange={setPay} name="sl-pay" />}
        <Check label={t('sl.check')} checked={check} onChange={setCheck} name="sl-check" />
        <p class="small muted" style={{ margin: 0 }}>{t('sl.hint')}</p>
      </div>
    </Sheet>
  );
}

function Head({ race, title, sub }: { race: Race; title: string; sub?: string }) {
  const name = (lang.value === 'en' && race.name_en) || race.name;
  const range = fmtD(race.date_from) + (race.date_to && race.date_to !== race.date_from ? ' – ' + fmtD(race.date_to) : '');
  return <><div class="ph-race">{name} · {range}{race.place ? ' · ' + race.place : ''}</div><h2>{title}</h2>{sub && <p class="small">{sub}</p>}</>;
}

function No({ race, e }: { race: Race; e: Entry }) {
  if (e.bib === null) return <>–</>;
  const c = race.groups.find(g => g.id === e.group_id)?.color || '#ffffff';
  return <span class="ph-bib sl-no" style={{ background: c, color: inkOn(c) }}>{e.bib}</span>;
}
const Name = ({ e }: { e: Entry }) => <><b>{e.person.last_name}</b> {e.person.first_name}</>;
const bySurname = (a: Entry, b: Entry) => norm(a.person.last_name + ' ' + a.person.first_name).localeCompare(norm(b.person.last_name + ' ' + b.person.first_name));

function ClubPages({ race, list, pay }: { race: Race; list: Entry[]; pay: boolean }) {
  const year = raceYear(race);
  const by = new Map<string, Entry[]>();
  for (const e of list) { const k = e.person.club || ''; if (!by.has(k)) by.set(k, []); by.get(k)!.push(e); }
  const keys = [...by.keys()].sort((a, b) => Number(a === '') - Number(b === '') || norm(a).localeCompare(norm(b)));
  const catOf = (e: Entry) => race.categories.find(c => c.id === e.category_id);
  return <>{keys.map(k => {
    const es = by.get(k)!.sort(bySurname);
    const due: Record<string, number> = {}; const vs = new Set<string>();
    const nm = es.filter(e => e.fee.missing).length;
    for (const e of es) if (!e.paid && (e.fee.amount ?? 0) > 0) { due[e.fee.cur] = (due[e.fee.cur] ?? 0) + (e.fee.amount ?? 0); if (e.vs_eff) vs.add(e.vs_eff); }
    const payCell = (e: Entry) => e.fee.missing ? t('sl.missing') : !(e.fee.amount ?? 0) ? t('sl.free') : e.paid ? t('sl.paid') : money(e.fee.amount ?? 0, e.fee.cur);
    return (
      <section class="sl-page">
        <Head race={race} title={t('sl.h_club', { c: k || t('sl.no_club') })} sub={t('sl.n', { n: es.length })} />
        <table class="ph-t sl-t"><thead><tr><th>{t('sl.no')}</th><th>{t('sl.who')}</th><th>{t('sl.year')}</th><th>{t('sl.cat')}</th><th>{t('sl.events')}</th>{pay && <th class="num">{t('sl.payc')}</th>}</tr></thead>
          <tbody>{es.map(e => { const c = catOf(e); const sub = c ? subOf(c.code, e.person.birth_year, year) : '';
            return <tr><td><No race={race} e={e} /></td><td><Name e={e} /></td><td>{e.person.birth_year ?? ''}</td>
              <td>{c ? (lang.value === 'en' && c.name_en) || c.name : ''}{sub && c && sub !== c.code ? ' · ' + sub : ''}</td><td>{e.events.map(d => DSHORT[d] ?? d).join(' ')}</td>
              {pay && <td class="num">{payCell(e)}</td>}</tr>; })}</tbody></table>
        {pay && <p class="sl-tot">{Object.keys(due).length ? <b>{t('sl.due', { a: Object.entries(due).map(([c, v]) => money(v, c)).join(' + ') })}{vs.size ? ' · ' + t('sl.vs', { v: [...vs].join(', ') }) : ''}</b>
          : nm ? '' : <b>{t('sl.all_paid')}</b>}{nm ? <> <b>{t('sl.nm', { n: nm })}</b></> : ''}</p>}
      </section>);
  })}</>;
}

function DiscPages({ race, list, discs, waves }: { race: Race; list: Entry[]; discs: string[]; waves: Record<string, Record<string, number>> }) {
  const year = raceYear(race);
  const cat = (id: string | null) => race.categories.find(c => c.id === id);
  // skupina v disciplíně: prone disciplíny = prone kategorie podle pohlaví, jinak kategorie přihlášky
  const group = (e: Entry, d: string) => {
    if (['PS', 'PT', 'PL'].includes(d)) { const p = race.categories.find(c => c.prone && c.gender === e.person.gender); if (p) return p; }
    return cat(e.category_id);
  };
  const byNo = (a: Entry, b: Entry) => (a.bib ?? 9999) - (b.bib ?? 9999) || bySurname(a, b);
  const Table = ({ es, ld }: { es: Entry[]; ld: boolean }) => <table class="ph-t sl-t"><thead><tr><th>{t('sl.no')}</th><th>{t('sl.who')}</th><th>{t('sl.clubc')}</th><th>{t('sl.sub')}</th>
    {ld ? <><th>{t('sl.start')}</th><th>{t('sl.fin')}</th></> : <th>{t('sl.check_c')}</th>}</tr></thead>
    <tbody>{[...es].sort(byNo).map(e => { const c = cat(e.category_id); const sub = c ? subOf(c.code, e.person.birth_year, year) : '';
      return <tr><td><No race={race} e={e} /></td><td><Name e={e} />{ld && (e.ready_miss ?? []).length ? <small class="sl-nr"> ⚠ {missText(e.ready_miss)}</small> : null}</td><td>{e.person.club ?? ''}</td><td>{sub && c && sub !== c.code ? sub : ''}</td>
        {ld ? <><td class="sl-box" /><td class="sl-fin" /></> : <td class="sl-box" />}</tr>; })}</tbody></table>;
  const Groups = ({ es, ld, d }: { es: Entry[]; ld: boolean; d: string }) => {
    const gs = [...new Map(es.map(e => { const g = group(e, d); return [g?.id ?? '', g] as const; })).entries()]
      .sort((a, b) => (a[1]?.sort ?? 999) - (b[1]?.sort ?? 999));
    return <>{gs.map(([gid, g]) => { const ge = es.filter(e => (group(e, d)?.id ?? '') === gid);
      return <><h3>{g ? (lang.value === 'en' && g.name_en) || g.name : t('sl.no_group')} <span class="sl-cnt">{ge.length}</span></h3><Table es={ge} ld={ld} /></>; })}</>;
  };
  return <>{discs.map(d => {
    const es = list.filter(e => e.events.includes(d));
    if (!es.length) return null;
    const ld = d === 'L' || d === 'PL';
    const ev = race.events.find(x => x.code === d)!;
    const wv = (e: Entry) => waves[d]?.[e.id] ?? 1;
    const ws = ld ? [...new Set(es.map(wv))].sort((a, b) => a - b) : [];
    return (
      <section class="sl-page">
        <Head race={race} title={t('sl.h_disc', { d: evName(ev) })} sub={t('sl.n', { n: es.length })} />
        {ld && ws.length > 1 ? ws.map(w => <><h3 class="sl-wave">{t('sl.wave', { w })}</h3><Groups es={es.filter(e => wv(e) === w)} ld d={d} /></>) : <Groups es={es} ld={ld} d={d} />}
      </section>);
  })}</>;
}
