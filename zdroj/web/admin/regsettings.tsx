import { useEffect, useState } from 'preact/hooks';
import { call } from '../shared/api';
import { addTexts, t } from '../shared/i18n';
import { ask, Button, Check, Field, fieldErrors, Select, toast, toastErr } from '../shared/ui';
import { type Race } from './races';

addTexts({
  'rs.title': 'Přihlašování', 'rs.online': 'Online přihláška na webu', 'rs.online_hint': 'Formulář je otevřený, když je stav závodu „Přihlášky“ a nevypršela uzávěrka.',
  'rs.until': 'Uzávěrka online přihlášek', 'rs.consent_req': 'Souhlas se zveřejněním jména je povinný', 'rs.privacy': 'Zásady zpracování osobních údajů (zobrazí se ve formuláři)',
  'rs.gdpr_ico': 'IČO správce', 'rs.gdpr_addr': 'Sídlo správce', 'rs.gdpr_phone': 'Telefon správce', 'rs.gdpr_reg': 'Zápis v rejstříku', 'rs.gdpr_reg_ph': 've spolkovém rejstříku u … pod sp. zn. …',
  'rs.priv_def': 'Vložit výchozí zásady', 'rs.priv_fill': 'Doplnit údaje správce do textu', 'rs.priv_def_q': 'Nahradit současný text zásad výchozí šablonou? Vaše úpravy se ztratí (do uložení je vrátí opuštění stránky bez uložení).',
  'rs.priv_prefilled': 'Předvyplněné výchozí zásady – upravte je pro svůj závod a uložte.', 'rs.priv_hint': 'Údaje v [*** ***] nahraďte skutečnými (doplní se samy z údajů správce výše) a odstraňte, co se vašeho závodu netýká (např. velikost trička, čip, krizový kontakt). Dokud text obsahuje [*** ***], nejde zapnout online přihlašování. Řádky začínající # se na webu zobrazí jako nadpis.',
  'rs.priv_missing': 'Zbývá doplnit: {p}',
  'rs.gdpr_org': 'Správce údajů (organizace)', 'rs.gdpr_email': 'Kontakt správce (e-mail)', 'rs.gdpr_term': 'Doba uchování', 'rs.gdpr_policy': 'Kde jsou zásady k dispozici',
  'rs.link': 'Odkaz na přihlášku', 'rs.copy': 'Kopírovat', 'rs.copied': 'Odkaz zkopírován.',
  'rs.days': 'Den konání disciplín', 'rs.day': '{n}. den', 'rs.fees': 'Startovné a platba',
  'rs.fees_lead': 'Cena podle kategorie (nebo věkové podkategorie) a počtu dnů závodu, nebo za každou disciplínu. Termíny = zvýhodněné ceny při přihlášení do data (prázdné pole = cena dalšího termínu).',
  'rs.tiers': 'Termíny zvýhodněného startovného', 'rs.tier_add': '+ termín', 'rs.subs': 'Vlastní cena pro podkategorie', 'rs.per': 'Cena za každou disciplínu',
  'rs.group': 'Skupina', 'rs.days_n': '{n} d.', 'rs.per_disc': 'za disciplínu', 'rs.base': 'Základní', 'rs.tier_n': 'do {d}',
  'rs.member': 'Sleva pro členy (s členským číslem)', 'rs.onsite': 'Příplatek na místě', 'rs.default_pay': 'Výchozí způsob platby', 'pay.online': 'převodem', 'pay.cash': 'hotově na místě',
  'rs.account': 'Číslo účtu (nebo IBAN)', 'rs.recipient': 'Příjemce', 'rs.msg': 'Zpráva pro příjemce', 'rs.vs_prefix': 'Předčíslí VS (VS = předčíslí + pořadí přihlášky)', 'rs.due': 'Splatnost',
  'rs.iban_intl': 'IBAN pro zahraničí (prázdné = z čísla účtu)', 'rs.swift': 'SWIFT/BIC',
  'rs.eur': 'Startovné i v eurech (€)', 'rs.eur_hint': 'Závodník si ve formuláři vybere měnu (cizincům se nabídnou eura). Vlastní ceník, sleva a příplatek v €; platba v € má SEPA QR kód.',
  'rs.eur_table': 'Ceník v eurech', 'rs.eur_member': 'Sleva pro členy (€)', 'rs.eur_onsite': 'Příplatek na místě (€)', 'rs.eur_account': 'IBAN pro platby v € (prázdné = IBAN účtu)', 'rs.eur_swift': 'BIC pro platby v €',
  'rs.eur_copy': 'Předvyplnit z Kč (kurz {k})', 'rs.days_where': 'Den konání disciplín se nastavuje v Nastavení → Závod pod disciplínami.',
}, {
  'rs.title': 'Registration', 'rs.online': 'Online entry form on the web', 'rs.online_hint': 'The form is open while the race status is “Registration” and the deadline has not passed.',
  'rs.until': 'Online registration deadline', 'rs.consent_req': 'Consent to publishing the name is required', 'rs.privacy': 'Privacy policy (shown in the form)',
  'rs.gdpr_ico': 'Controller company ID', 'rs.gdpr_addr': 'Controller address', 'rs.gdpr_phone': 'Controller phone', 'rs.gdpr_reg': 'Registry entry', 'rs.gdpr_reg_ph': 'in the register of associations at … file no. …',
  'rs.priv_def': 'Insert default policy', 'rs.priv_fill': 'Fill controller details into the text', 'rs.priv_def_q': 'Replace the current policy text with the default template? Your edits will be lost (until you save, leaving the page without saving keeps them).',
  'rs.priv_prefilled': 'Default policy prefilled – adjust it for your race and save.', 'rs.priv_hint': 'Replace the details in [*** ***] with real ones (they are filled from the controller details above) and remove what does not apply to your race. While the text contains [*** ***], online registration cannot be turned on. Lines starting with # are shown as headings on the web.',
  'rs.priv_missing': 'Still to fill in: {p}',
  'rs.gdpr_org': 'Data controller (organisation)', 'rs.gdpr_email': 'Controller contact (e-mail)', 'rs.gdpr_term': 'Retention period', 'rs.gdpr_policy': 'Where the policy is available',
  'rs.link': 'Entry form link', 'rs.copy': 'Copy', 'rs.copied': 'Link copied.',
  'rs.days': 'Event day', 'rs.day': 'day {n}', 'rs.fees': 'Fees and payment',
  'rs.fees_lead': 'Price by category (or age sub-category) and number of race days, or per event. Periods = early prices when entering before the date (empty field = price of the next period).',
  'rs.tiers': 'Early fee periods', 'rs.tier_add': '+ period', 'rs.subs': 'Own price for sub-categories', 'rs.per': 'Price per event',
  'rs.group': 'Group', 'rs.days_n': '{n} d.', 'rs.per_disc': 'per event', 'rs.base': 'Standard', 'rs.tier_n': 'until {d}',
  'rs.member': 'Member discount (with member no.)', 'rs.onsite': 'On-site surcharge', 'rs.default_pay': 'Default payment method', 'pay.online': 'bank transfer', 'pay.cash': 'cash on site',
  'rs.account': 'Account number (or IBAN)', 'rs.recipient': 'Recipient', 'rs.msg': 'Message for recipient', 'rs.vs_prefix': 'Reference prefix (reference = prefix + entry order)', 'rs.due': 'Due date',
  'rs.iban_intl': 'IBAN for abroad (empty = from account)', 'rs.swift': 'SWIFT/BIC',
  'rs.eur': 'Entry fees also in euro (€)', 'rs.eur_hint': 'Competitors choose the currency in the form (foreigners are offered euro). Own price list, discount and surcharge in €; payments in € have a SEPA QR code.',
  'rs.eur_table': 'Price list in euro', 'rs.eur_member': 'Member discount (€)', 'rs.eur_onsite': 'On-site surcharge (€)', 'rs.eur_account': 'IBAN for € payments (empty = account IBAN)', 'rs.eur_swift': 'BIC for € payments',
  'rs.eur_copy': 'Prefill from CZK (rate {k})', 'rs.days_where': 'The day of each event is set in Settings → Race below the events.',
});

const GROUPS = ['Děti', 'Open', 'Sport', 'ParaSup'];
const SUBS = ['Děti 9', 'Děti 12', 'Junior', 'Master 40+', 'Senior 50+', 'Veterán 60+'];
type FeesS = { table?: Record<string, Record<string, (number | null)[]>>; tiers?: string[]; subs?: string[]; per?: Record<string, string> | unknown[]; member?: number; onsite?: number;
  default_pay?: string; account?: string; iban_intl?: string; swift?: string; recipient?: string; msg?: string; vs_prefix?: string; due?: string;
  eur?: { on?: boolean; table?: Record<string, Record<string, (number | null)[]>>; member?: number; onsite?: number; account?: string; swift?: string } };
type Tbl = Record<string, Record<string, string[]>>;
const toTbl = (t?: Record<string, Record<string, (number | null)[]>>): Tbl => {
  const o: Tbl = {};
  for (const [g, byDays] of Object.entries(t ?? {})) { o[g] = {}; for (const [d, vals] of Object.entries(byDays)) o[g][d] = vals.map(v => v === null ? '' : String(v)); }
  return o;
};
const EUR_RATE = 25;
type S = { reg_online?: boolean; reg_until?: string; consent_required?: boolean; privacy_text?: string; gdpr?: Record<string, string>; disc_days?: Record<string, number>; fees?: FeesS };

export function regLink(slug: string) {
  return new URL('zavod.php?z=' + encodeURIComponent(slug) + '&tab=reg', location.href.split('#')[0].replace(/[^/]*$/, '')).href;
}

/** Závod → Nastavení → Přihlašování, startovné a platba. */
/** Přihlášky a startovné; part (2.8.15, průvodce) = jen jedna část – uloží se celé nastavení, druhá část beze změny. */
export function RegSettings({ race, onSaved, part, saveLabel }: { race: Race; onSaved: () => void; part?: 'reg' | 'fees'; saveLabel?: string }) {
  const s = race.settings as S;
  const f0 = s.fees ?? {};
  const days = Math.max(1, Math.round((new Date((race.date_to || race.date_from) + 'T12:00').getTime() - new Date(race.date_from + 'T12:00').getTime()) / 864e5) + 1);
  const evs = race.events.filter(e => e.code !== 'R');
  const [reg, setReg] = useState({ online: !!s.reg_online, until: s.reg_until ?? '', consent: !!s.consent_required, privacy: s.privacy_text ?? '',
    org: s.gdpr?.org ?? '', email: s.gdpr?.email ?? '', term: s.gdpr?.term ?? '5 let', policy: s.gdpr?.policy ?? 'na vývěsce u registrace a na webu pořadatele',   // 2.9.92: výchozí hodnoty
    ico: s.gdpr?.ico ?? '', addr: s.gdpr?.addr ?? '', phone: s.gdpr?.phone ?? '', rej: s.gdpr?.reg ?? '' });
  // 2.9.56: výchozí zásady zpracování osobních údajů jako 0.21 – prázdný text se předvyplní šablonou (dokud nejsou online přihlášky zapnuté)
  const [prefilled, setPrefilled] = useState(false);
  const [missing, setMissing] = useState<string[]>([]);
  const gd = () => ({ org: reg.org, email: reg.email, term: reg.term, ico: reg.ico, addr: reg.addr, phone: reg.phone, reg: reg.rej });
  const privFill = (text: string) => call('racePrivacyFill', { race_id: race.id, text, gdpr: gd() });
  useEffect(() => {
    if (part === 'fees' || (s.privacy_text ?? '').trim() || s.reg_online) return;
    privFill('').then(x => { setReg(r => r.privacy.trim() ? r : { ...r, privacy: x.text }); setPrefilled(true); setMissing(x.missing); }).catch(() => {});
  }, [race.id]);
  const privDefault = async () => {
    if (reg.privacy.trim() && !await ask(t('rs.priv_def_q'), { danger: true, ok: t('rs.priv_def') })) return;
    try { const x = await privFill(''); setReg({ ...reg, privacy: x.text }); setMissing(x.missing); } catch (e) { toastErr(e); }
  };
  const privComplete = async () => { try { const x = await privFill(reg.privacy); setReg({ ...reg, privacy: x.text }); setMissing(x.missing); } catch (e) { toastErr(e); } };
  const dd: Record<string, number> = Object.fromEntries(evs.map(e => [e.code, s.disc_days?.[e.code] ?? 1]));   // 2.9.53: nastavuje se ve formuláři závodu
  const [tiers, setTiers] = useState<string[]>(f0.tiers ?? []);
  const [subs, setSubs] = useState<string[]>(f0.subs ?? []);
  const [per, setPer] = useState<string[]>(f0.per && !Array.isArray(f0.per) ? Object.keys(f0.per) : []);
  const [table, setTable] = useState<Tbl>(() => toTbl(f0.table));
  const e0 = f0.eur ?? {};
  const [eur, setEur] = useState({ on: !!e0.on, member: String(e0.member ?? 0), onsite: String(e0.onsite ?? 0), account: e0.account ?? '', swift: e0.swift ?? '' });
  const [etable, setEtable] = useState<Tbl>(() => toTbl(e0.table));
  const [pay, setPay] = useState({ member: String(f0.member ?? 0), onsite: String(f0.onsite ?? 0), default_pay: f0.default_pay ?? 'cash', account: f0.account ?? '',
    recipient: f0.recipient ?? '', msg: f0.msg ?? '', vs_prefix: f0.vs_prefix ?? '', due: f0.due ?? '', iban_intl: f0.iban_intl ?? '', swift: f0.swift ?? '' });
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const maxDay = Math.max(1, ...Object.values(dd));
  const groups = [...GROUPS, ...subs];
  const upd = (tb: Tbl, g: string, d: string, i: number, v: string): Tbl => {
    const row = [...(tb[g]?.[d] ?? [])]; while (row.length <= i) row.push(''); row[i] = v;
    return { ...tb, [g]: { ...(tb[g] ?? {}), [d]: row } };
  };
  // předvyplnění ceníku v € z Kč (zaokrouhleno na celá eura) – jen prázdné buňky
  const eurFill = () => {
    let o = etable;
    for (const [g, byDays] of Object.entries(table)) for (const [d, vals] of Object.entries(byDays)) vals.forEach((v, i) => {
      const n = parseFloat(v.replace(',', '.'));
      if (!isNaN(n) && !(o[g]?.[d]?.[i] ?? '')) o = upd(o, g, d, i, String(Math.round(n / EUR_RATE)));
    });
    setEtable(o);
    setEur({ ...eur, member: eur.member === '0' ? String(Math.round((Number(pay.member) || 0) / EUR_RATE)) : eur.member, onsite: eur.onsite === '0' ? String(Math.round((Number(pay.onsite) || 0) / EUR_RATE)) : eur.onsite });
  };
  const feeTable = (id: string, tb: Tbl, set: (t: Tbl) => void, unit: string) => (
    <div class="tablewrap">
      <table class="table feetable" id={id}>
        <thead><tr><th>{t('rs.group')}</th><th></th><th>{t('rs.base')}</th>{tiers.map(d => <th>{t('rs.tier_n', { d: fd(d) })}</th>)}</tr></thead>
        <tbody>{groups.flatMap(g => (per.includes(g) ? ['1'] : Array.from({ length: maxDay }, (_, i) => String(i + 1)))
          .map((d, k) => (
            <tr>
              <td>{k === 0 ? <b>{g}</b> : ''}</td>
              <td class="small muted">{per.includes(g) ? t('rs.per_disc') : t('rs.days_n', { n: d })}</td>
              {[0, ...tiers.map((_, i) => i + 1)].map(i => (
                <td><span class="money-w"><input class="money" inputMode="decimal" aria-label={`${g} ${d} ${i}`} data-cell={`${g}|${d}|${i}`} value={tb[g]?.[d]?.[i] ?? ''}
                  onInput={e => set(upd(tb, g, d, i, (e.target as HTMLInputElement).value))} /><small class="muted">{unit}</small></span></td>
              ))}
            </tr>)))}
        </tbody>
      </table>
    </div>
  );
  const toggle = (list: string[], set: (v: string[]) => void, v: string) => set(list.includes(v) ? list.filter(x => x !== v) : [...list, v]);
  const save = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErrs({});
    try {
      await call('raceRegSave', {
        race_id: race.id, reg_online: reg.online, reg_until: reg.until, consent_required: reg.consent, privacy_text: reg.privacy,
        gdpr: { ...gd(), policy: reg.policy },
        fees: { table, tiers: tiers.filter(Boolean), subs, per, member: Number(pay.member) || 0, onsite: Number(pay.onsite) || 0, default_pay: pay.default_pay as 'cash' | 'online',
          account: pay.account, iban_intl: pay.iban_intl, swift: pay.swift, recipient: pay.recipient, msg: pay.msg, vs_prefix: pay.vs_prefix, due: pay.due,
          eur: { on: eur.on, table: etable, member: Number(eur.member) || 0, onsite: Number(eur.onsite) || 0, account: eur.account, swift: eur.swift } },
      });
      toast(t('saved')); onSaved();
    } catch (er) { setErrs(fieldErrors(er)); toastErr(er); } finally { setBusy(false); }
  };
  const link = regLink(race.slug);
  const fd = (d: string) => d ? new Date(d + 'T12:00').toLocaleDateString() : '…';
  return (
    <form class="stack" onSubmit={save} id="reg-form">
      {part !== 'fees' && <section class="card stack">
        <h2>{t('rs.title')}</h2>
        <Check name="reg_online" label={t('rs.online')} checked={reg.online} onChange={v => setReg({ ...reg, online: v })} />
        <small class="muted">{t('rs.online_hint')}</small>
        <div class="row"><span class="small">{t('rs.link')}:</span> <a href={link} target="_blank" rel="noopener" id="reg-link" class="small">{link}</a>
          <Button size="small" onClick={() => { navigator.clipboard?.writeText(link).then(() => toast(t('rs.copied'))).catch(() => {}); }}>{t('rs.copy')}</Button></div>
        <div class="grid2">
          <label class="field"><span>{t('rs.until')}</span><input type="datetime-local" name="reg_until" value={reg.until.length === 10 ? reg.until + 'T23:59' : reg.until}
            onInput={e => setReg({ ...reg, until: (e.target as HTMLInputElement).value })} />{errs.reg_until && <small class="err">{errs.reg_until}</small>}</label>
          <label class="field"><span>&nbsp;</span><Check name="consent_required" label={t('rs.consent_req')} checked={reg.consent} onChange={v => setReg({ ...reg, consent: v })} /></label>
        </div>
        <div class="grid2">
          <Field label={t('rs.gdpr_org')} name="gdpr_org" value={reg.org} onInput={v => setReg({ ...reg, org: v })} />
          <Field label={t('rs.gdpr_email')} name="gdpr_email" value={reg.email} onInput={v => setReg({ ...reg, email: v })} />
          <Field label={t('rs.gdpr_term')} name="gdpr_term" value={reg.term} onInput={v => setReg({ ...reg, term: v })} />
          <Field label={t('rs.gdpr_policy')} name="gdpr_policy" value={reg.policy} onInput={v => setReg({ ...reg, policy: v })} />
        </div>
        <div class="grid2">
          <Field label={t('rs.gdpr_ico')} name="gdpr_ico" value={reg.ico} onInput={v => setReg({ ...reg, ico: v })} />
          <Field label={t('rs.gdpr_addr')} name="gdpr_addr" value={reg.addr} onInput={v => setReg({ ...reg, addr: v })} />
          <Field label={t('rs.gdpr_phone')} name="gdpr_phone" value={reg.phone} onInput={v => setReg({ ...reg, phone: v })} />
          <Field label={t('rs.gdpr_reg')} name="gdpr_reg" value={reg.rej} placeholder={t('rs.gdpr_reg_ph')} onInput={v => setReg({ ...reg, rej: v })} />
        </div>
        <div class="stack" id="rs-priv" style={{ gap: '6px' }}>
          <div class="row"><b class="small grow">{t('rs.privacy')}</b>
            {/\[\*{3}/.test(reg.privacy) && <Button size="small" onClick={privComplete} id="priv-fill">{t('rs.priv_fill')}</Button>}
            <Button size="small" onClick={privDefault} id="priv-def">{t('rs.priv_def')}</Button></div>
          <textarea name="privacy_text" aria-label={t('rs.privacy')} rows={14} maxLength={20000} value={reg.privacy} onInput={e => setReg({ ...reg, privacy: (e.target as HTMLTextAreaElement).value })} />
          {errs.privacy_text && <small class="err">{errs.privacy_text}</small>}
          {missing.length > 0 && /\[\*{3}/.test(reg.privacy) && <small class="warn-text" id="priv-missing">{t('rs.priv_missing', { p: missing.join(', ') })}</small>}
          <small class="muted" id="priv-hint">{prefilled && <b>{t('rs.priv_prefilled')} </b>}{t('rs.priv_hint')}</small>
        </div>
      </section>}

      {part !== 'reg' && <section class="card stack" id="fees">
        <h2>{t('rs.fees')}</h2>
        <p class="small muted">{t('rs.fees_lead')}</p>
        <fieldset class="field"><span>{t('rs.tiers')}</span>
          <div class="row">{tiers.map((d, i) => (
            <span class="row"><input type="date" value={d} aria-label={t('rs.tiers')} onInput={e => setTiers(tiers.map((x, j) => j === i ? (e.target as HTMLInputElement).value : x))} />
              <Button size="small" onClick={() => setTiers(tiers.filter((_, j) => j !== i))}>×</Button></span>))}
            {tiers.length < 4 && <Button size="small" onClick={() => setTiers([...tiers, ''])} id="tier-add">{t('rs.tier_add')}</Button>}</div>
          {errs.tiers && <small class="err">{errs.tiers}</small>}
        </fieldset>
        <fieldset class="field"><span>{t('rs.subs')}</span>
          <div class="chips">{SUBS.map(x => <button type="button" class={'chip' + (subs.includes(x) ? ' on' : '')} aria-pressed={subs.includes(x)} onClick={() => toggle(subs, setSubs, x)}>{x}</button>)}</div></fieldset>
        <fieldset class="field"><span>{t('rs.per')}</span>
          <div class="chips">{groups.map(x => <button type="button" class={'chip' + (per.includes(x) ? ' on' : '')} aria-pressed={per.includes(x)} onClick={() => toggle(per, setPer, x)}>{x}</button>)}</div></fieldset>
        {days > 1 && <p class="small muted" style={{ margin: 0 }}>{t('rs.days_where')}</p>}
        {feeTable('fee-table', table, setTable, 'Kč')}
        {errs.table && <small class="err">{errs.table}</small>}
        <div class="grid3">
          <Field label={t('rs.member')} name="member" type="number" value={pay.member} onInput={v => setPay({ ...pay, member: v })} />
          <Field label={t('rs.onsite')} name="onsite" type="number" value={pay.onsite} onInput={v => setPay({ ...pay, onsite: v })} />
          <Select label={t('rs.default_pay')} name="default_pay" value={pay.default_pay} onInput={v => setPay({ ...pay, default_pay: v })} options={[['online', t('pay.online')], ['cash', t('pay.cash')]]} />
        </div>
        <div class="grid3">
          <Field label={t('rs.account')} name="account" value={pay.account} onInput={v => setPay({ ...pay, account: v })} error={errs.account} />
          <Field label={t('rs.recipient')} name="recipient" value={pay.recipient} onInput={v => setPay({ ...pay, recipient: v })} />
          <Field label={t('rs.msg')} name="msg" value={pay.msg} onInput={v => setPay({ ...pay, msg: v })} />
          <Field label={t('rs.vs_prefix')} name="vs_prefix" inputMode="numeric" value={pay.vs_prefix} onInput={v => setPay({ ...pay, vs_prefix: v })} error={errs.vs_prefix} />
          <Field label={t('rs.due')} name="due" type="date" value={pay.due} onInput={v => setPay({ ...pay, due: v })} error={errs.due} />
          <span />
          <Field label={t('rs.iban_intl')} name="iban_intl" value={pay.iban_intl} onInput={v => setPay({ ...pay, iban_intl: v })} error={errs.iban_intl} />
          <Field label={t('rs.swift')} name="swift" value={pay.swift} onInput={v => setPay({ ...pay, swift: v })} error={errs.swift} />
        </div>
      </section>}
      {part !== 'reg' && <section class="card stack" id="fees-eur">
        <Check name="eur_on" label={t('rs.eur')} checked={eur.on} onChange={v => setEur({ ...eur, on: v })} />
        <small class="muted">{t('rs.eur_hint')}</small>
        {eur.on && <>
          <div class="row"><h3 class="grow" style={{ margin: 0 }}>{t('rs.eur_table')}</h3><Button size="small" onClick={eurFill} id="eur-fill">{t('rs.eur_copy', { k: EUR_RATE })}</Button></div>
          {feeTable('fee-table-eur', etable, setEtable, '€')}
          {errs.eur_table && <small class="err">{errs.eur_table}</small>}
          <div class="grid3">
            <Field label={t('rs.eur_member')} name="eur_member" type="number" value={eur.member} onInput={v => setEur({ ...eur, member: v })} />
            <Field label={t('rs.eur_onsite')} name="eur_onsite" type="number" value={eur.onsite} onInput={v => setEur({ ...eur, onsite: v })} />
            <span />
            <Field label={t('rs.eur_account')} name="eur_account" value={eur.account} onInput={v => setEur({ ...eur, account: v })} error={errs.eur_account} />
            <Field label={t('rs.eur_swift')} name="eur_swift" value={eur.swift} onInput={v => setEur({ ...eur, swift: v })} error={errs.eur_swift} />
          </div>
        </>}
      </section>}
      <div><Button type="submit" variant="primary" busy={busy} id="reg-save">{saveLabel ?? t('save')}</Button></div>
    </form>
  );
}
