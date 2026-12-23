import { homeNat, setHomeNat } from '../shared/home';
// Formulář přihlášky na závod – samostatná stránka prihlaska.php i záložka Přihlásit se na webu závodu (2.9.45).
import './reg.css';
import { useEffect, useMemo, useRef, useState } from 'preact/hooks';
import qrcode from 'qrcode-generator';
import { ApiError, call, setCsrf, type Ret } from '../shared/api';
import { addTexts, lang, setLang, t, type Lang } from '../shared/i18n';
import { ThemeSwitch, Button, Check, Field, Select, TextArea, toastErr } from '../shared/ui';

addTexts({
  'r.title': 'Přihláška', 'r.closed_off': 'Online přihlašování na tento závod není zapnuté.', 'r.closed_status': 'Přihlašování na tento závod teď neprobíhá.',
  'r.closed_closed': 'Online přihláška je uzavřená.', 'r.closed_offline': 'Závod se právě zpracovává offline – přihlaste se prosím na místě.', 'r.not_found': 'Závod nebyl nalezen.',
  'r.until': 'Přihlášky do {d}', 'r.web': 'Web závodu', 'r.you': 'Závodník', 'r.first': 'Jméno', 'r.last': 'Příjmení', 'r.gender': 'Pohlaví', 'r.F': 'žena', 'r.M': 'muž',
  'r.cur': 'Měna startovného', 'r.cur_czk': 'Kč (české koruny)', 'r.cur_eur': '€ (eura)', 'r.cur_hint': 'Platba v eurech má SEPA QR kód pro banky v EU.', 'r.year': 'Rok narození', 'r.nation': 'Národnost (např. CZE)', 'r.club': 'Klub / oddíl', 'r.member': 'Členské číslo (má-li)', 'r.email': 'E-mail', 'r.phone': 'Telefon',
  'r.race': 'Závod', 'r.cat': 'Kategorie', 'r.cat_pick': '— vyberte —', 'r.kids': 'Děti do {n} let (v roce {y})', 'r.events': 'Disciplíny', 'r.day': '{n}. den',
  'r.para': 'Třída para', 'r.note': 'Poznámka pro pořadatele', 'r.pay': 'Platba startovného', 'r.pay_online': 'převodem předem (QR platba)', 'r.pay_cash': 'hotově na místě',
  'r.fee': 'Startovné', 'r.fee_missing': 'Cenu potvrdí pořadatel.', 'r.consents': 'Souhlasy', 'r.c_gdpr': 'Souhlasím se zpracováním osobních údajů pro účely závodu.',
  'r.c_publish': 'Souhlasím se zveřejněním jména, ročníku… ve startovní listině a výsledcích.', 'r.c_publish2': 'Souhlasím se zveřejněním jména ve startovní listině a výsledcích.', 'r.c_photo': 'Souhlasím s pořizováním a zveřejněním fotografií ze závodu.',
  'r.required': '(povinné)', 'r.privacy': 'Zásady zpracování osobních údajů', 'r.controller': 'Správce údajů: {o}', 'r.submit': 'Odeslat přihlášku',
  'r.done': 'Přihláška přijata', 'r.updated': 'Přihláška aktualizována', 'r.done_lead': '{name}, děkujeme. Pořadové číslo přihlášky: {seq}.', 'r.done_cat': 'Kategorie: {c} · disciplíny: {e}',
  'r.pay_head': 'Platební údaje', 'r.account': 'Účet', 'r.amount': 'Částka', 'r.vs': 'Variabilní symbol', 'r.msg': 'Zpráva', 'r.due': 'Splatnost', 'r.recipient': 'Příjemce', 'r.qr': 'Naskenujte v bankovní aplikaci.',
  'r.cash': 'Startovné {a} zaplatíte na místě.', 'r.another': 'Přihlásit dalšího závodníka',
  'r.acct_as': 'Přihlašujete se z účtu závodníka jako {n} ({e}).', 'r.acct_out': 'Odhlásit', 'r.acct_have': 'Máte účet závodníka?', 'r.acct_in': 'Přihlaste se',
  'r.acct_fill': 'a formulář se vyplní sám.', 'r.acct_edit': 'Na tento závod už jste přihlášeni – můžete přihlášku upravit.', 'r.acct_save': 'Uložit přihlášku',
  'r.acct_mine': 'Moje přihlášky', 'r.offer_h': 'Účet závodníka', 'r.offer_t': 'S účtem se příště přihlásíte na pár kliknutí, uvidíte své přihlášky a platby a sami si změníte kontakty, fotku a souhlasy.',
  'r.offer_btn': 'Vytvořit účet', 'r.offer_sent': 'Na {e} jsme poslali odkaz pro nastavení hesla.',
}, {
  'r.title': 'Entry', 'r.closed_off': 'Online registration for this race is not enabled.', 'r.closed_status': 'Registration for this race is not open now.',
  'r.closed_closed': 'Online registration is closed.', 'r.closed_offline': 'The race is being processed offline – please register on site.', 'r.not_found': 'Race not found.',
  'r.until': 'Entries until {d}', 'r.web': 'Race website', 'r.you': 'Competitor', 'r.first': 'First name', 'r.last': 'Last name', 'r.gender': 'Gender', 'r.F': 'female', 'r.M': 'male',
  'r.cur': 'Entry fee currency', 'r.cur_czk': 'CZK (Czech crowns)', 'r.cur_eur': 'EUR (euro)', 'r.cur_hint': 'Payments in euro have a SEPA QR code for EU banks.', 'r.year': 'Year of birth', 'r.nation': 'Nationality (e.g. GBR)', 'r.club': 'Club', 'r.member': 'Member no. (if any)', 'r.email': 'E-mail', 'r.phone': 'Phone',
  'r.race': 'Race', 'r.cat': 'Category', 'r.cat_pick': '— choose —', 'r.kids': 'Kids up to {n} years (in {y})', 'r.events': 'Events', 'r.day': 'day {n}',
  'r.para': 'Para class', 'r.note': 'Note for the organiser', 'r.pay': 'Fee payment', 'r.pay_online': 'bank transfer in advance (QR payment)', 'r.pay_cash': 'cash on site',
  'r.fee': 'Entry fee', 'r.fee_missing': 'The organiser will confirm the price.', 'r.consents': 'Consents', 'r.c_gdpr': 'I agree to the processing of personal data for the purposes of the race.',
  'r.c_publish': 'I agree to publishing my name in the start list and results.', 'r.c_publish2': 'I agree to publishing my name in the start list and results.', 'r.c_photo': 'I agree to photos from the race being taken and published.',
  'r.required': '(required)', 'r.privacy': 'Privacy policy', 'r.controller': 'Data controller: {o}', 'r.submit': 'Send entry',
  'r.done': 'Entry received', 'r.updated': 'Entry updated', 'r.done_lead': '{name}, thank you. Entry number: {seq}.', 'r.done_cat': 'Category: {c} · events: {e}',
  'r.pay_head': 'Payment details', 'r.account': 'Account', 'r.amount': 'Amount', 'r.vs': 'Payment reference (VS)', 'r.msg': 'Message', 'r.due': 'Due date', 'r.recipient': 'Recipient', 'r.qr': 'Scan in your banking app.',
  'r.cash': 'You will pay the fee of {a} on site.', 'r.another': 'Enter another competitor',
  'r.acct_as': 'You are entering from your athlete account as {n} ({e}).', 'r.acct_out': 'Sign out', 'r.acct_have': 'Do you have an athlete account?', 'r.acct_in': 'Sign in',
  'r.acct_fill': 'and the form fills itself in.', 'r.acct_edit': 'You are already entered for this race – you can update your entry.', 'r.acct_save': 'Save entry',
  'r.acct_mine': 'My entries', 'r.offer_h': 'Athlete account', 'r.offer_t': 'With an account you can enter in a few clicks next time, see your entries and payments and manage your contacts, photo and consents.',
  'r.offer_btn': 'Create account', 'r.offer_sent': 'We have sent a link to set your password to {e}.',
});

type Info = Ret<'regInfo'>;
type Done = Ret<'regSubmit'>;
const money = (v: number | null, cur = 'CZK') => v === null ? '' : v.toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') + (cur === 'EUR' ? ' €' : ' Kč');
const fmtDate = (d: string | null) => d ? new Date(d.length === 10 ? d + 'T12:00' : d).toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') : '';
const nm = (o: { name: string; name_en: string | null }) => (lang.value === 'en' && o.name_en) || o.name;
const EMPTY = { first_name: '', last_name: '', gender: '' as '' | 'M' | 'F', birth_year: '', nation: homeNat.value, club: '', member_no: '', email: '', phone: '',
  category: '', events: [] as string[], para_class: '', note: '', pay_method: '', currency: 'CZK', consent_gdpr: false, consent_publish: false, consent_photo: false };

function Qr({ text }: { text: string }) {
  const svg = useMemo(() => { const q = qrcode(0, 'M'); q.addData(text); q.make(); return q.createSvgTag({ cellSize: 4, margin: 2, scalable: true }); }, [text]);
  return <div class="qr" role="img" aria-label="QR" dangerouslySetInnerHTML={{ __html: svg }} />;
}

/**
 * Přihláška na závod (formulář, potvrzení s platbou, nabídka účtu). 2.9.45: i jako záložka webu závodu (embedded – bez vlastní hlavičky,
 * přepínače jazyka a popisu závodu, které má web závodu).
 */
export function RegForm({ slug, embedded = false }: { slug: string; embedded?: boolean }) {
  const [info, setInfo] = useState<Info | null>(null);
  const [err, setErr] = useState('');
  const [f, setF] = useState({ ...EMPTY });
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [quote, setQuote] = useState<Ret<'regQuote'> | null>(null);
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState<Done | null>(null);
  const [me, setMe] = useState<Ret<'racerMe'> | null>(null);
  const [offer, setOffer] = useState('');
  const curTouched = useRef(false);   // 2.9.53: měnu závodník změnil sám – už ji nepřepínat podle národnosti
  const hp = useRef<HTMLInputElement>(null);
  const acct = me?.logged && me.person ? me.person : null;
  void lang.value;
  useEffect(() => {
    if (!slug) { setErr(t('r.not_found')); return; }
    Promise.all([call('regInfo', { slug }), call('racerMe', { slug }).catch(() => null)]).then(([i, m]) => {
      setInfo(i); setHomeNat(i.nat); if (!embedded) document.title = i.race.name;
      setF(x => ({ ...x, pay_method: i.online_pay ? i.default_pay : 'cash' }));
      // 2.9.1: přihlášený závodník – údaje z účtu, případně stávající přihláška
      if (m?.csrf) setCsrf(m.csrf);
      setMe(m);
      const p = m?.logged ? m.person : null;
      if (p) setF(x => ({ ...x, first_name: p.first_name, last_name: p.last_name, gender: p.gender === 'X' ? '' : p.gender, birth_year: p.birth_year ? String(p.birth_year) : '',
        nation: p.nation || homeNat.value, club: p.club, member_no: p.member_no, email: m!.email, phone: p.phone, para_class: p.para_class, consent_gdpr: p.consent_gdpr,
        consent_publish: p.consent_publish, consent_photo: p.consent_photo,
        ...(m!.entry && m!.entry.status !== 'cancelled' ? { category: m!.entry.category, events: m!.entry.events, pay_method: m!.entry.pay_method || x.pay_method,
          consent_publish: m!.entry.consent_publish, consent_photo: m!.entry.consent_photo, ...(m!.entry.currency === 'EUR' && i.eur ? { currency: 'EUR' } : {}) } : {}) }));
      if (m?.entry && m.entry.status !== 'cancelled' && m.entry.currency) curTouched.current = true;
    }).catch(e => setErr(e instanceof ApiError && e.code === 'NOT_FOUND' ? t('r.not_found') : e.message));
  }, [slug]);
  // 2.9.53: výchozí měna – cizinci (národnost mimo CZE) a anglická verze bez národnosti platí v eurech
  useEffect(() => {
    if (!info?.eur || curTouched.current) return;
    const n = f.nation.trim().toUpperCase();
    const c = n && n !== homeNat.value ? 'EUR' : !n && lang.value === 'en' ? 'EUR' : 'CZK';
    if (c !== f.currency) setF(x => ({ ...x, currency: c }));
  }, [info, f.nation, lang.value]);
  const age = info && f.birth_year ? info.year - Number(f.birth_year) : null;
  const cats = info ? info.categories.filter(c => !f.gender || c.gender === f.gender).filter(c => c.code !== 'Děti' || age === null || age <= info.kids_max_age) : [];
  useEffect(() => { if (f.category && !cats.some(c => c.code === f.category)) setF(x => ({ ...x, category: '' })); }, [f.gender, f.birth_year]);
  useEffect(() => {
    if (!info || !f.category || !f.events.length) { setQuote(null); return; }
    const h = setTimeout(() => {
      call('regQuote', { slug: info.race.slug, category: f.category, birth_year: f.birth_year ? Number(f.birth_year) : null, events: f.events, member_no: f.member_no, pay_method: f.pay_method as '', currency: (info.eur ? f.currency : 'CZK') as 'CZK' })
        .then(setQuote).catch(() => setQuote(null));
    }, 300);
    return () => clearTimeout(h);
  }, [info, f.category, f.birth_year, f.events.join(), f.member_no, f.pay_method, f.currency]);

  // obal jako funkce (ne komponenta definovaná uvnitř – ta by při každém překreslení znovu vytvořila formulář a pole by ztrácela fokus)
  const wrap = (children: preact.ComponentChildren, id?: string, cls = '') => embedded
    ? <div class={'regwrap regemb ' + cls} id={id}>{children}</div> : <main class={'regwrap ' + cls} id={id}>{children}</main>;
  if (err) return wrap(<div class="banner bad">{err}</div>);
  if (!info) return null;
  const set = (k: keyof typeof f) => (v: string) => setF({ ...f, [k]: v });
  const cat = info.categories.find(c => c.code === f.category && c.gender === f.gender);
  const toggleEv = (c: string) => setF({ ...f, events: f.events.includes(c) ? f.events.filter(x => x !== c) : [...f.events, c] });
  const multiDay = info.events.some(e => e.day > 1);
  const submit = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErrs({});
    try {
      if (acct) {
        const r = await call('racerEnter', { slug: info.race.slug, entry: { gender: (f.gender || '') as '', birth_year: Number(f.birth_year) || 0, nation: f.nation, club: f.club, phone: f.phone,
          category: f.category, events: f.events, para_class: f.para_class as '', note: f.note, pay_method: f.pay_method as '', currency: (info.eur ? f.currency : 'CZK') as 'CZK', consent_gdpr: f.consent_gdpr,
          consent_publish: f.consent_publish, consent_photo: f.consent_photo } });
        setDone(r); window.scrollTo(0, 0); return;
      }
      const r = await call('regSubmit', { slug: info.race.slug, website: hp.current?.value ?? '', entry: {
        first_name: f.first_name, last_name: f.last_name, gender: (f.gender || 'F') as 'M' | 'F', birth_year: Number(f.birth_year) || 0, nation: f.nation, club: f.club,
        member_no: f.member_no, email: f.email, phone: f.phone, category: f.category, events: f.events, para_class: f.para_class as '', note: f.note,
        pay_method: f.pay_method as '', currency: (info.eur ? f.currency : 'CZK') as 'CZK', consent_gdpr: f.consent_gdpr, consent_publish: f.consent_publish, consent_photo: f.consent_photo } });
      setDone(r); window.scrollTo(0, 0);
    } catch (er) {
      const fe = er instanceof ApiError ? er.fields : {};
      const flat: Record<string, string> = {};
      for (const [k, v] of Object.entries(fe)) { if (k === 'entry') { const m = /^entry: (\w+): (.*)$/.exec(v); if (m) flat[m[1]] = m[2]; } else flat[k] = v; }
      setErrs(flat); toastErr(er);
    } finally { setBusy(false); }
  };
  const head = embedded ? null : (
    <header class="reghead">
      <div class="row"><h1 class="grow">{nm(info.race)}</h1>
        <select class="langsw" aria-label="Language" value={lang.value} onInput={e => setLang((e.target as HTMLSelectElement).value as Lang)}><option value="cs">CZ</option><option value="en">EN</option></select><ThemeSwitch lang={lang.value} /></div>
      <p class="muted">{fmtDate(info.race.date_from)}{info.race.date_to && info.race.date_to !== info.race.date_from ? ' – ' + fmtDate(info.race.date_to) : ''}{info.race.place ? ' · ' + info.race.place : ''}
        {info.race.public_url && <> · <a href={info.race.public_url} target="_blank" rel="noopener">{t('r.web')}</a></>}</p>
    </header>
  );
  if (done) {
    const p = done.pay;
    return (
      wrap(<>{head}
        <section class="card stack">
          <h2>{t(done.updated ? 'r.updated' : 'r.done')}</h2>
          <p>{t('r.done_lead', { name: done.name, seq: done.seq })}</p>
          <p class="small muted">{t('r.done_cat', { c: done.category, e: done.events.join(', ') })}</p>
          <p><b>{t('r.fee')}:</b> {done.fee.missing ? t('r.fee_missing') : money(done.fee.amount, done.fee.cur)} <span class="small muted">({done.fee.text})</span></p>
          {p ? (
            <div class="paybox" id="reg-pay">
              <h3>{t('r.pay_head')}</h3>
              <div class="row" style={{ alignItems: 'flex-start' }}>
                {p.qr && <div><Qr text={p.qr} /><small class="muted">{t('r.qr')}</small></div>}
                <div class="kv">
                  <span>{t('r.account')}</span><b>{p.account}</b>
                  <span>IBAN</span><span>{p.iban}</span>
                  {p.swift && <><span>SWIFT</span><span>{p.swift}</span></>}
                  <span>{t('r.amount')}</span><b>{money(p.amount, p.cur)}</b>
                  <span>{t('r.vs')}</span><b id="reg-vs">{p.vs}</b>
                  <span>{t('r.msg')}</span><span>{p.msg}</span>
                  {p.recipient && <><span>{t('r.recipient')}</span><span>{p.recipient}</span></>}
                  {p.due && <><span>{t('r.due')}</span><span>{fmtDate(p.due)}</span></>}
                </div>
              </div>
            </div>
          ) : done.fee.amount ? <p>{t('r.cash', { a: money(done.fee.amount, done.fee.cur) })}</p> : null}
          <div class="row">{acct ? <a class="btn" href="ucet.php" id="reg-acct">{t('r.acct_mine')}</a>
            : <Button onClick={() => { setDone(null); setF({ ...EMPTY, pay_method: f.pay_method, club: f.club, nation: f.nation, currency: f.currency }); }}>{t('r.another')}</Button>}</div>
        </section>
        {done.offer && !acct && <section class="card stack" id="reg-offer">
          <h3>{t('r.offer_h')}</h3><p class="small">{t('r.offer_t')}</p>
          {offer ? <p class="banner good">{t('r.offer_sent', { e: offer })}</p>
            : <div><Button variant="primary" onClick={() => call('racerOffer', { ticket: done.offer }).then(r => setOffer(r.email)).catch(toastErr)} id="reg-offer-btn">{t('r.offer_btn')}</Button></div>}
        </section>}
      </>, 'reg-done', 'stack')
    );
  }
  if (!info.open) return wrap(<>{head}<div class="banner warn" id="reg-closed">{t('r.closed_' + info.why)}</div></>);
  return (
    wrap(<>
      {head}
      {info.until && <p class="small">{t('r.until', { d: fmtDate(info.until) })}</p>}
      {!embedded && info.race.description && <p class="desc">{info.race.description}</p>}
      {acct ? <div class="banner" id="reg-as"><span>{t('r.acct_as', { n: me!.name, e: me!.email })}</span> <a href="ucet.php">{t('r.acct_mine')}</a> · <a href="#" onClick={e => { e.preventDefault(); call('racerLogout').finally(() => location.reload()); }}>{t('r.acct_out')}</a>
        {me!.entry && me!.entry.status !== 'cancelled' && <div class="small">{t('r.acct_edit')}</div>}</div>
        : me?.mail && <p class="small muted" id="reg-acct-hint">{t('r.acct_have')} <a href="ucet.php#/prihlaseni">{t('r.acct_in')}</a> {t('r.acct_fill')}</p>}
      <form class="stack" onSubmit={submit} id="reg" noValidate>
        {acct ? <section class="card stack" id="reg-me">
          <h2>{t('r.you')}</h2>
          <div class="kv"><span>{t('r.first')} / {t('r.last')}</span><b>{acct.first_name} {acct.last_name}</b><span>{t('r.email')}</span><span>{me!.email}</span>
            {acct.member_no && <><span>{t('r.member')}</span><span>{acct.member_no}</span></>}</div>
          <div class="grid3">
            {acct.gender === 'X' && <Select label={t('r.gender')} name="gender" value={f.gender} onInput={set('gender')} error={errs.gender} options={[['', '—'], ['F', t('r.F')], ['M', t('r.M')]]} />}
            {!acct.birth_year && <Field label={t('r.year')} name="birth_year" type="number" inputMode="numeric" value={f.birth_year} onInput={set('birth_year')} error={errs.birth_year} required />}
            <Field label={t('r.nation')} name="nation" value={f.nation} onInput={v => set('nation')(v.toUpperCase())} maxLength={3} />
          </div>
          <div class="grid2">
            {!acct.member && <Field label={t('r.club')} name="club" value={f.club} onInput={set('club')} />}
            <Field label={t('r.phone')} name="phone" type="tel" value={f.phone} onInput={set('phone')} autoComplete="tel" />
          </div>
        </section> : <section class="card stack">
          <h2>{t('r.you')}</h2>
          <div class="grid2">
            <Field label={t('r.first')} name="first_name" value={f.first_name} onInput={set('first_name')} error={errs.first_name} required autoComplete="given-name" />
            <Field label={t('r.last')} name="last_name" value={f.last_name} onInput={set('last_name')} error={errs.last_name} required autoComplete="family-name" />
          </div>
          <div class="grid3">
            <Select label={t('r.gender')} name="gender" value={f.gender} onInput={set('gender')} error={errs.gender} options={[['', '—'], ['F', t('r.F')], ['M', t('r.M')]]} />
            <Field label={t('r.year')} name="birth_year" type="number" inputMode="numeric" value={f.birth_year} onInput={set('birth_year')} error={errs.birth_year} required />
            <Field label={t('r.nation')} name="nation" value={f.nation} onInput={v => set('nation')(v.toUpperCase())} maxLength={3} />
          </div>
          <div class="grid2">
            <Field label={t('r.club')} name="club" value={f.club} onInput={set('club')} />
            <Field label={t('r.member')} name="member_no" value={f.member_no} onInput={set('member_no')} />
            <Field label={t('r.email')} name="email" type="email" value={f.email} onInput={set('email')} error={errs.email} required autoComplete="email" />
            <Field label={t('r.phone')} name="phone" type="tel" value={f.phone} onInput={set('phone')} autoComplete="tel" />
          </div>
        </section>}
        <section class="card stack">
          <h2>{t('r.race')}</h2>
          <Select label={t('r.cat')} name="category" value={f.category} onInput={set('category')} error={errs.category}
            options={[['', t('r.cat_pick')], ...[...new Map(cats.map(c => [c.code, c])).values()].map(c => [c.code, f.gender ? nm(c) : c.code] as [string, string])]} />
          {f.category === 'Děti' && <small class="muted">{t('r.kids', { n: info.kids_max_age, y: info.year })}</small>}
          {cat?.para && <Select label={t('r.para')} name="para_class" value={f.para_class} onInput={set('para_class')} error={errs.para_class} options={[['', '—'], ['PD1', 'PD1'], ['PD2', 'PD2'], ['PD3', 'PD3'], ['PD4', 'PD4']]} />}
          <fieldset class="field"><span>{t('r.events')}</span>
            <div class="chips" id="reg-events">{info.events.map(x => (
              <button type="button" class={'chip' + (f.events.includes(x.code) ? ' on' : '')} aria-pressed={f.events.includes(x.code)} onClick={() => toggleEv(x.code)} data-code={x.code}>
                {nm(x)}{multiDay ? ` · ${t('r.day', { n: x.day })}` : ''}</button>))}</div>
            {errs.events && <small class="err">{errs.events}</small>}
          </fieldset>
          {info.eur && <fieldset class="field" id="reg-cur"><span>{t('r.cur')}</span>
            <div class="row">{(['CZK', 'EUR'] as const).map(c => <label class="check"><input type="radio" name="currency" value={c} checked={f.currency === c}
              onChange={() => { curTouched.current = true; setF({ ...f, currency: c }); }} /> {t(c === 'EUR' ? 'r.cur_eur' : 'r.cur_czk')}</label>)}</div>
            <small class="muted">{t('r.cur_hint')}</small></fieldset>}
          {(f.currency === 'EUR' && info.eur ? info.online_pay_eur : info.online_pay) && <Select label={t('r.pay')} name="pay_method" value={f.pay_method} onInput={set('pay_method')} options={[['online', t('r.pay_online')], ['cash', t('r.pay_cash')]]} />}
          {quote && <p id="reg-fee"><b>{t('r.fee')}:</b> {quote.missing ? t('r.fee_missing') : money(quote.amount, quote.cur)} <span class="small muted">({quote.text})</span></p>}
          <TextArea label={t('r.note')} name="note" value={f.note} onInput={set('note')} rows={2} />
        </section>
        <section class="card stack">
          <h2>{t('r.consents')}</h2>
          <Check name="consent_gdpr" label={`${t('r.c_gdpr')} ${t('r.required')}`} checked={f.consent_gdpr} onChange={v => setF({ ...f, consent_gdpr: v })} />
          {errs.consent_gdpr && <small class="err">{errs.consent_gdpr}</small>}
          <Check name="consent_publish" label={t('r.c_publish2') + (info.consent_required ? ` ${t('r.required')}` : '')} checked={f.consent_publish} onChange={v => setF({ ...f, consent_publish: v })} />
          {errs.consent_publish && <small class="err">{errs.consent_publish}</small>}
          <Check name="consent_photo" label={t('r.c_photo')} checked={f.consent_photo} onChange={v => setF({ ...f, consent_photo: v })} />
          {info.gdpr.org && <p class="small muted">{t('r.controller', { o: [info.gdpr.org, info.gdpr.email].filter(Boolean).join(', ') })}</p>}
          {info.privacy_text && <details><summary>{t('r.privacy')}</summary><div class="privacy small">{privacyLines(info.privacy_text)}</div></details>}
        </section>
        <div class="hp" aria-hidden="true"><label>Web<input ref={hp} name="website" tabIndex={-1} autoComplete="off" /></label></div>
        <div><Button type="submit" variant="primary" size="big" busy={busy}>{t(acct && me!.entry && me!.entry.status !== 'cancelled' ? 'r.acct_save' : 'r.submit')}</Button></div>
      </form>
    </>)
  );
}

/** 2.9.56: text zásad – řádky začínající # jako nadpisy (výchozí šablona jako 0.21), ostatní beze změny. */
function privacyLines(txt: string) {
  return txt.split(/\r?\n/).map(l => /^#{1,6}\s/.test(l) ? <b class="ph">{l.replace(/^#{1,6}\s+/, '')}</b> : <>{l}{'\n'}</>);
}
