// Účet závodníka (2.9.1, jako 0.21 ucet.php): přihlášení heslem nebo odkazem, nový účet, odkazy z e-mailů, přehled
// (přihlášky s platbou, změna disciplín, odhlášení, otevřené závody), vlastní údaje, žádost o opravu, fotka, souhlasy, zabezpečení.
import { loadState, NotifList, NotifSettings, useUnread, type NState } from '../shared/notify';
import { useEffect, useMemo, useRef, useState } from 'preact/hooks';
import qrcode from 'qrcode-generator';
import { ApiError, call, setCsrf, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Check, Field, Select, Sheet, Toaster, toast, toastErr, ask } from '../shared/ui';
import { Flag } from '../shared/flag';
import { dateRange, fmtDate } from './common';
import { PubTop } from './top';
import { CoachPanel } from './club';
import { RankReqs } from './rankreq';
import { PhotoCropSheet, readPhoto } from '../shared/photocrop';

addTexts({
  'ac.title': 'Účet závodníka', 'ac.email': 'E-mail', 'ac.password': 'Heslo', 'ac.password2': 'Heslo znovu', 'ac.login': 'Přihlásit', 'ac.by_pw': 'Heslem', 'ac.by_link': 'Odkazem e-mailem',
  'ac.send_link': 'Poslat odkaz', 'ac.link_sent': 'Pokud k e-mailu existuje účet, poslali jsme na něj odkaz. Zkontrolujte poštu (i spam).', 'ac.forgot': 'Zapomenuté heslo',
  'ac.forgot_lead': 'Pošleme vám odkaz pro nastavení nového hesla.', 'ac.send_reset': 'Poslat odkaz', 'ac.new': 'Nový účet', 'ac.have': 'Už účet mám',
  'ac.lead': 'S účtem se přihlásíte na závod na pár kliknutí, uvidíte své přihlášky a platby a sami si změníte kontakty, fotku a souhlasy.',
  'ac.first': 'Jméno', 'ac.last': 'Příjmení', 'ac.year': 'Rok narození', 'ac.gender': 'Pohlaví', 'ac.F': 'žena', 'ac.M': 'muž', 'ac.gdpr': 'Souhlasím se zpracováním osobních údajů pro vedení účtu a přihlášky na závody. (povinné)',
  'ac.create': 'Vytvořit účet', 'ac.pw_hint': 'Aspoň 10 znaků.', 'ac.signup_sent': 'Na {e} jsme poslali odkaz pro potvrzení účtu. Platí 2 dny.', 'ac.resend': 'Poslat potvrzení znovu',
  'ac.no_mail': 'Odesílání e-mailů zatím není nastavené – účet si zatím nelze založit ani obnovit heslo.',
  'ac.set_pw': 'Nastavení hesla', 'ac.set_pw_new': 'Dokončení účtu', 'ac.save_pw': 'Uložit heslo', 'ac.wait': 'Ověřuji odkaz…', 'ac.email_ok': 'E-mail změněn na {e}.', 'ac.to_acct': 'Do účtu',
  'ac.claim': 'Účet čeká na propojení se záznamem závodníka – v registru je závodník se stejným jménem, ale jiným e-mailem. Propojení schválí správce, ozveme se e-mailem.',
  'ac.no_person': 'Účet zatím není propojený se záznamem závodníka.', 'ac.logout': 'Odhlásit se', 'ac.mine': 'Moje závody', 'ac.past': 'Proběhlé závody', 'ac.none': 'Zatím žádné přihlášky.',
  'ac.open': 'Přihlásit se na závod', 'ac.open_none': 'Teď není otevřená žádná online přihláška.', 'ac.enter': 'Přihlásit se', 'ac.until': 'přihlášky do {d}',
  'ac.cat': 'Kategorie', 'ac.events': 'Disciplíny', 'ac.bib': 'Startovní číslo', 'ac.fee': 'Startovné', 'ac.paid': 'zaplaceno', 'ac.unpaid': 'nezaplaceno', 'ac.fee_missing': 'cenu potvrdí pořadatel',
  'ac.pay': 'Platební údaje', 'ac.account': 'Účet', 'ac.vs': 'VS', 'ac.amount': 'Částka', 'ac.msg': 'Zpráva', 'ac.qr': 'Naskenujte v bankovní aplikaci.',
  'ac.save_ev': 'Uložit disciplíny', 'ac.off': 'Odhlásit se', 'ac.off_q': 'Odhlásit se ze závodu {r}?', 'ac.cancelled': 'Odhlášen', 'ac.back_in': 'Znovu přihlásit',
  'ac.closed': 'Přihlášky jsou uzavřené – změny už udělá jen pořadatel.', 'ac.results': 'Výsledky',
  'ac.me': 'Moje údaje', 'ac.club': 'Klub', 'ac.club_member': 'Klub člena vede registr federace.', 'ac.nation': 'Stát (kód)', 'ac.phone': 'Telefon', 'ac.save': 'Uložit',
  'ac.saved': 'Uloženo.', 'ac.email_sent': 'Na nový e-mail jsme poslali odkaz pro potvrzení změny.', 'ac.pending': 'Čeká na potvrzení: {e}', 'ac.member_no': 'Členské číslo',
  'ac.fix': 'Požádat o opravu', 'ac.fix_lead': 'Jméno, příjmení, ročník a pohlaví jsou podkladem výsledků – opraví je správce na vaši žádost.', 'ac.field': 'Údaj', 'ac.value': 'Správná hodnota',
  'ac.note': 'Poznámka', 'ac.send': 'Odeslat žádost', 'ac.req': 'Žádosti o opravu', 'ac.st_open': 'čeká', 'ac.st_done': 'opraveno', 'ac.st_rejected': 'zamítnuto', 'ac.st_dropped': 'nahrazeno',
  'ac.photo': 'Fotka do profilu', 'ac.photo_lead': 'Fotka se zobrazí ve vašem veřejném profilu jen se souhlasem se zveřejněním fotky.', 'ac.photo_up': 'Nahrát fotku', 'ac.photo_rm': 'Odebrat',
  'ac.consents': 'Souhlasy', 'ac.c_publish': 'Zveřejnění jména, klubu a státu ve startovních listinách, výsledcích a na profilu', 'ac.c_photo': 'Zveřejnění fotky na profilu závodníka',
  'ac.c_note': 'Změna platí pro všechny vaše přihlášky, i minulé. Bez souhlasu se ve výsledcích zobrazí jen startovní číslo.', 'ac.history': 'Historie souhlasů',
  'ac.profile': 'Veřejný profil', 'ac.profile_none': 'Veřejný profil se zobrazí se souhlasem se zveřejněním jména, jakmile budete mít výsledek nebo přihlášku.',
  'ac.security': 'Zabezpečení', 'ac.pw_old': 'Současné heslo', 'ac.pw_new': 'Nové heslo', 'ac.pw_change': 'Změnit heslo', 'ac.pw_changed': 'Heslo změněno.',
  'ac.sessions': 'Přihlášená zařízení: {n}', 'ac.logout_all': 'Odhlásit ostatní zařízení', 'ac.closed_n': 'Odhlášeno zařízení: {n}.', 'ac.export': 'Stáhnout údaje (JSON)',
  'ac.delete': 'Zrušit účet', 'ac.delete_lead': 'Smaže účet, vaše kontakty a fotku a odvolá souhlasy se zveřejněním. Výsledky zůstanou (bez jména, jen pod startovním číslem).',
  'ac.delete_go': 'Zrušit účet natrvalo', 'ac.deleted': 'Účet byl zrušen.', 'ac.since': 'účet od {d}',
  'ac.k_gdpr': 'zpracování údajů', 'ac.k_public': 'zveřejnění jména', 'ac.k_photo': 'fotky', 'ac.yes': 'ano', 'ac.no': 'ne',
  // 2.9.54: rozvržení jako 0.21
  'ac.member': 'Člen federace', 'ac.no_n': 'č. {n}', 'ac.pub': 'Veřejný profil ↗', 'ac.signed_out': 'Jste odhlášeni.', 'ac.entries': 'Přihlášky na závody',
  'ac.none_up': 'Na žádný nadcházející závod nejste přihlášeni.', 'ac.bib_n': 'startovní číslo {n}', 'ac.free': 'bez startovného', 'ac.paid_c': 'Zaplaceno', 'ac.unpaid_c': 'Nezaplaceno',
  'ac.due': 'splatnost {d}', 'ac.cash': 'hotově na místě', 'ac.changes_until': 'Změny do {d}', 'ac.pay_qr': 'Zaplatit – QR', 'ac.edit_ev': 'Upravit disciplíny',
  'ac.entries_note': 'Odhlásit se a měnit disciplíny jde do uzávěrky přihlášek. Po uzávěrce kontaktujte pořadatele.',
  'ac.off_note': 'Do uzávěrky se můžete znovu přihlásit. Zaplacené startovné vrací podle svých pravidel pořadatel.', 'ac.off_done': 'Odhlášeno.',
  'ac.open_h': 'Otevřené přihlášky', 'ac.deadline': 'uzávěrka {d}', 'ac.results_l': 'výsledky', 'ac.history_all': 'Celá historie ve veřejném profilu ↗',
  'ac.payment': 'Platba', 'ac.close': 'Zavřít', 'ac.qr_sepa': 'QR SEPA (€)', 'ac.qr_cz': 'QR Platba', 'ac.account_no': 'Číslo účtu', 'ac.vs_l': 'Variabilní symbol',
  'ac.recipient': 'Příjemce', 'ac.due_l': 'Splatnost', 'ac.pay_note': 'Naskenujte v bankovní aplikaci. Zaplacení označí pořadatel po připsání platby.',
  'ac.back': 'Zpět', 'ac.ev_note': 'Startovné se přepočítá podle počtu disciplín.', 'ac.contacts': 'Kontakty a klub', 'ac.email_login': 'E-mail (přihlašovací)',
  'ac.email_hint': 'Nový e-mail začne platit po potvrzení odkazem.', 'ac.phone_hint': 'Jen pro pořadatele, nezveřejňuje se.', 'ac.save_note': 'Změny se propíšou i do přihlášek na nadcházející závody.',
  'ac.personal': 'Osobní údaje', 'ac.name': 'Jméno', 'ac.not_pub': '(nezveřejňuje se)', 'ac.waiting': 'Čeká na schválení', 'ac.fix_what': 'Opravit', 'ac.optional': 'nepovinné',
  'ac.fix_sent': 'Žádost odeslána správci.', 'ac.resolved': 'Vyřízené žádosti', 'ac.c_saved': 'Souhlas uložen.', 'ac.given': 'udělen', 'ac.withdrawn': 'odvolán',
  'ac.pw_new2': 'Nové heslo znovu', 'ac.devices': 'Zařízení', 'ac.dev_1': 'Přihlášeno na {n} zařízení', 'ac.dev_n': 'Přihlášeno na {n} zařízeních', 'ac.created': 'účet založen {d}',
  'ac.mydata': 'Moje data', 'ac.mydata_lead': 'Stáhněte si všechny údaje, které o vás evidujeme (přihlášky, souhlasy, žádosti).', 'ac.export_file': 'moje-udaje.json',
  'ac.pw_confirm': 'Heslo pro potvrzení', 'ac.delete_q': 'Opravdu zrušit účet? Tuto akci nelze vrátit.',
}, {
  'ac.title': 'Athlete account', 'ac.email': 'E-mail', 'ac.password': 'Password', 'ac.password2': 'Password again', 'ac.login': 'Sign in', 'ac.by_pw': 'Password', 'ac.by_link': 'Link by e-mail',
  'ac.send_link': 'Send link', 'ac.link_sent': 'If an account exists for this e-mail, we have sent a link to it. Please check your mailbox (and spam).', 'ac.forgot': 'Forgot password',
  'ac.forgot_lead': 'We will send you a link to set a new password.', 'ac.send_reset': 'Send link', 'ac.new': 'New account', 'ac.have': 'I already have an account',
  'ac.lead': 'With an account you can enter races in a few clicks, see your entries and payments and manage your contacts, photo and consents.',
  'ac.first': 'First name', 'ac.last': 'Last name', 'ac.year': 'Year of birth', 'ac.gender': 'Gender', 'ac.F': 'female', 'ac.M': 'male', 'ac.gdpr': 'I agree to the processing of personal data for the account and race entries. (required)',
  'ac.create': 'Create account', 'ac.pw_hint': 'At least 10 characters.', 'ac.signup_sent': 'We have sent a confirmation link to {e}. It is valid for 2 days.', 'ac.resend': 'Send confirmation again',
  'ac.no_mail': 'Sending e-mails is not set up yet – accounts cannot be created and passwords cannot be reset.',
  'ac.set_pw': 'Set password', 'ac.set_pw_new': 'Finish your account', 'ac.save_pw': 'Save password', 'ac.wait': 'Checking the link…', 'ac.email_ok': 'E-mail changed to {e}.', 'ac.to_acct': 'To my account',
  'ac.claim': 'The account is waiting to be linked to your athlete record – there is an athlete with the same name but a different e-mail. The administrator will approve the link and let you know.',
  'ac.no_person': 'The account is not linked to an athlete record yet.', 'ac.logout': 'Sign out', 'ac.mine': 'My races', 'ac.past': 'Past races', 'ac.none': 'No entries yet.',
  'ac.open': 'Enter a race', 'ac.open_none': 'No online registration is open now.', 'ac.enter': 'Enter', 'ac.until': 'entries until {d}',
  'ac.cat': 'Category', 'ac.events': 'Events', 'ac.bib': 'Bib', 'ac.fee': 'Entry fee', 'ac.paid': 'paid', 'ac.unpaid': 'not paid', 'ac.fee_missing': 'the organiser will confirm the price',
  'ac.pay': 'Payment details', 'ac.account': 'Account', 'ac.vs': 'Reference', 'ac.amount': 'Amount', 'ac.msg': 'Message', 'ac.qr': 'Scan in your banking app.',
  'ac.save_ev': 'Save events', 'ac.off': 'Withdraw', 'ac.off_q': 'Really withdraw from {r}?', 'ac.cancelled': 'Withdrawn', 'ac.back_in': 'Enter again',
  'ac.closed': 'Entries are closed – only the organiser can make changes now.', 'ac.results': 'Results',
  'ac.me': 'My details', 'ac.club': 'Club', 'ac.club_member': 'The club of a member is managed by the federation register.', 'ac.nation': 'Country (code)', 'ac.phone': 'Phone', 'ac.save': 'Save',
  'ac.saved': 'Saved.', 'ac.email_sent': 'We have sent a link to the new e-mail to confirm the change.', 'ac.pending': 'Waiting for confirmation: {e}', 'ac.member_no': 'Member no.',
  'ac.fix': 'Request a correction', 'ac.fix_lead': 'Name, year of birth and gender are the basis of results – the administrator corrects them on request.', 'ac.field': 'Field', 'ac.value': 'Correct value',
  'ac.note': 'Note', 'ac.send': 'Send request', 'ac.req': 'Correction requests', 'ac.st_open': 'waiting', 'ac.st_done': 'corrected', 'ac.st_rejected': 'rejected', 'ac.st_dropped': 'replaced',
  'ac.photo': 'Profile photo', 'ac.photo_lead': 'The photo is shown in your public profile only with the consent to publish photos.', 'ac.photo_up': 'Upload photo', 'ac.photo_rm': 'Remove',
  'ac.consents': 'Consents', 'ac.c_publish': 'Publishing my name in start lists, results and the profile', 'ac.c_photo': 'Taking and publishing race photos and the profile photo',
  'ac.c_note': 'The change applies to all your entries, past ones included. Without consent only the bib is shown in results.', 'ac.history': 'Consent history',
  'ac.profile': 'Public profile', 'ac.profile_none': 'The public profile appears with the consent to publish your name once you have a result or an entry.',
  'ac.security': 'Security', 'ac.pw_old': 'Current password', 'ac.pw_new': 'New password', 'ac.pw_change': 'Change password', 'ac.pw_changed': 'Password changed.',
  'ac.sessions': 'Signed-in devices: {n}', 'ac.logout_all': 'Sign out other devices', 'ac.closed_n': 'Devices signed out: {n}.', 'ac.export': 'Download my data (JSON)',
  'ac.delete': 'Delete account', 'ac.delete_lead': 'Deletes the account, your contacts and photo and withdraws the consents to publish. Results stay (without the name, only under the bib).',
  'ac.delete_go': 'Delete account permanently', 'ac.deleted': 'The account has been deleted.', 'ac.since': 'account since {d}',
  'ac.k_gdpr': 'data processing', 'ac.k_public': 'publishing name', 'ac.k_photo': 'photos', 'ac.yes': 'yes', 'ac.no': 'no',
  'ac.member': 'Federation member', 'ac.no_n': 'no. {n}', 'ac.pub': 'Public profile ↗', 'ac.signed_out': 'You are signed out.', 'ac.entries': 'Race entries',
  'ac.none_up': 'You are not entered in any upcoming race.', 'ac.bib_n': 'start number {n}', 'ac.free': 'no entry fee', 'ac.paid_c': 'Paid', 'ac.unpaid_c': 'Unpaid',
  'ac.due': 'due {d}', 'ac.cash': 'cash on site', 'ac.changes_until': 'Changes until {d}', 'ac.pay_qr': 'Pay – QR', 'ac.edit_ev': 'Edit events',
  'ac.entries_note': 'You can withdraw and change events until the entry deadline. After that, contact the organiser.',
  'ac.off_note': 'You can enter again until the deadline. Paid entry fees are refunded by the organiser according to their rules.', 'ac.off_done': 'Withdrawn.',
  'ac.open_h': 'Open entries', 'ac.deadline': 'deadline {d}', 'ac.results_l': 'results', 'ac.history_all': 'Full history in your public profile ↗',
  'ac.payment': 'Payment', 'ac.close': 'Close', 'ac.qr_sepa': 'SEPA QR (EUR)', 'ac.qr_cz': 'QR payment', 'ac.account_no': 'Account number', 'ac.vs_l': 'Variable symbol',
  'ac.recipient': 'Recipient', 'ac.due_l': 'Due date', 'ac.pay_note': 'Scan it in your banking app, or pay by IBAN with the variable symbol in the message. The organiser marks the entry as paid once the payment arrives.',
  'ac.back': 'Back', 'ac.ev_note': 'The entry fee is recalculated by the number of events.', 'ac.contacts': 'Contacts and club', 'ac.email_login': 'E-mail (username)',
  'ac.email_hint': 'A new e-mail takes effect after you confirm it via the link.', 'ac.phone_hint': 'For organisers only, not published.', 'ac.save_note': 'Changes are also applied to your entries for upcoming races.',
  'ac.personal': 'Personal details', 'ac.name': 'Name', 'ac.not_pub': '(not published)', 'ac.waiting': 'Waiting for approval', 'ac.fix_what': 'Correct', 'ac.optional': 'optional',
  'ac.fix_sent': 'Request sent to the administrator.', 'ac.resolved': 'Resolved requests', 'ac.c_saved': 'Consent saved.', 'ac.given': 'given', 'ac.withdrawn': 'withdrawn',
  'ac.pw_new2': 'Repeat new password', 'ac.devices': 'Devices', 'ac.dev_1': 'Signed in on {n} device', 'ac.dev_n': 'Signed in on {n} devices', 'ac.created': 'account created {d}',
  'ac.mydata': 'My data', 'ac.mydata_lead': 'Download all data we keep about you (entries, consents, requests).', 'ac.export_file': 'my-data.json',
  'ac.pw_confirm': 'Password to confirm', 'ac.delete_q': 'Really delete your account? This cannot be undone.',
});

type Home = Ret<'racerHome'>;
type Ent = Home['entries'][number];
const money = (v: number | null, cur = 'CZK') => v === null ? '' : v.toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') + (cur === 'EUR' ? ' €' : ' Kč');
const nm = (o: { race: string; race_en: string | null }) => (lang.value === 'en' && o.race_en) || o.race;
const evName = (e: { name: string; name_en: string | null }) => (lang.value === 'en' && e.name_en) || e.name;
const go = (r: string) => { location.hash = '#/' + r; };
const errs = (e: unknown) => e instanceof ApiError ? e.fields : {};

function useRoute() {
  const [h, setH] = useState(location.hash.replace(/^#\/?/, ''));
  useEffect(() => { const f = () => { setH(location.hash.replace(/^#\/?/, '')); window.scrollTo(0, 0); }; addEventListener('hashchange', f); return () => removeEventListener('hashchange', f); }, []);
  return h;
}

function Qr({ text }: { text: string }) {
  const svg = useMemo(() => { const q = qrcode(0, 'M'); q.addData(text); q.make(); return q.createSvgTag({ cellSize: 4, margin: 2, scalable: true }); }, [text]);
  return <div class="qr" role="img" aria-label="QR" dangerouslySetInnerHTML={{ __html: svg }} />;
}

export function AccountPage() {
  const route = useRoute();
  const [me, setMe] = useState<Ret<'racerMe'> | null>(null);
  const reload = () => call('racerMe', {}).then(m => { setMe(m); if (m.csrf) setCsrf(m.csrf); return m; });
  useEffect(() => { reload().catch(toastErr); }, []);
  useEffect(() => { document.title = t('ac.title'); }, [lang.value]);
  const [r0, arg] = [route.split('/')[0], route.split('/')[1] ?? ''];
  let body;
  if (!me) body = <p class="muted">…</p>;
  else if (r0 === 'odkaz' || r0 === 'overit' || r0 === 'email') body = <TokenUse kind={r0} token={arg} done={reload} />;
  else if (r0 === 'heslo') body = <SetPassword token={arg} done={reload} />;
  else if (me.logged) return <><PubTop /><HomeView me={me} tab={TAB_OF[r0] ?? 'home'} onOut={() => reload()} /><Toaster /></>;
  else if (r0 === 'novy') body = <Signup mail={me.mail} />;
  else if (r0 === 'zapomenute') body = <Forgot mail={me.mail} />;
  else body = <Login mail={me.mail} done={reload} />;
  return <><PubTop /><main class="wrap stack acct" id="acct">{body}</main><Toaster /></>;
}

/* ---------- nepřihlášený ---------- */

function Login({ mail, done }: { mail: boolean; done: () => Promise<unknown> }) {
  const [mode, setMode] = useState<'pw' | 'link'>('pw');
  const [f, setF] = useState({ email: '', password: '' });
  const [e, setE] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState(false);
  const submit = async (ev: Event) => {
    ev.preventDefault(); setBusy(true); setE({});
    try {
      if (mode === 'pw') { await call('racerLogin', f); await done(); go(''); }
      else { await call('racerLinkRequest', { email: f.email, purpose: 'login' }); setSent(true); }
    } catch (x) { setE(errs(x)); toastErr(x); } finally { setBusy(false); }
  };
  return (
    <section class="card stack acc-narrow" id="ac-login">
      <h1>{t('ac.title')}</h1>
      <p class="muted small">{t('ac.lead')}</p>
      <div class="chips" role="tablist">{(['pw', 'link'] as const).map(m => <button type="button" role="tab" class={'chip' + (mode === m ? ' on' : '')} aria-selected={mode === m} data-mode={m} onClick={() => { setMode(m); setSent(false); }}>{t(m === 'pw' ? 'ac.by_pw' : 'ac.by_link')}</button>)}</div>
      {sent ? <p class="banner good" id="ac-sent">{t('ac.link_sent')}</p> : <form class="stack" onSubmit={submit}>
        <Field label={t('ac.email')} name="email" type="email" value={f.email} onInput={v => setF({ ...f, email: v })} error={e.email} autoComplete="username" required />
        {mode === 'pw' && <Field label={t('ac.password')} name="password" type="password" value={f.password} onInput={v => setF({ ...f, password: v })} error={e.password} autoComplete="current-password" required />}
        {mode === 'link' && !mail && <p class="banner warn small">{t('ac.no_mail')}</p>}
        <div class="row"><Button type="submit" variant="primary" busy={busy} id="ac-go">{t(mode === 'pw' ? 'ac.login' : 'ac.send_link')}</Button></div>
      </form>}
      <div class="row small"><a href="#/zapomenute">{t('ac.forgot')}</a><span class="grow" /><a href="#/novy" id="ac-new">{t('ac.new')}</a></div>
    </section>
  );
}

function Forgot({ mail }: { mail: boolean }) {
  const [email, setEmail] = useState('');
  const [sent, setSent] = useState(false);
  const [busy, setBusy] = useState(false);
  const submit = async (ev: Event) => { ev.preventDefault(); setBusy(true); try { await call('racerLinkRequest', { email, purpose: 'reset' }); setSent(true); } catch (x) { toastErr(x); } finally { setBusy(false); } };
  return (
    <section class="card stack acc-narrow" id="ac-forgot">
      <h1>{t('ac.forgot')}</h1>
      {!mail && <p class="banner warn small">{t('ac.no_mail')}</p>}
      {sent ? <p class="banner good">{t('ac.link_sent')}</p> : <form class="stack" onSubmit={submit}><p class="muted small">{t('ac.forgot_lead')}</p>
        <Field label={t('ac.email')} name="email" type="email" value={email} onInput={setEmail} autoComplete="username" required />
        <div><Button type="submit" variant="primary" busy={busy}>{t('ac.send_reset')}</Button></div></form>}
      <a href="#/prihlaseni" class="small">← {t('ac.login')}</a>
    </section>
  );
}

function Signup({ mail }: { mail: boolean }) {
  const [f, setF] = useState({ first_name: '', last_name: '', birth_year: '', gender: '', email: '', password: '', password2: '', consent_gdpr: false });
  const [e, setE] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState('');
  const hp = useRef<HTMLInputElement>(null);
  const set = (k: keyof typeof f) => (v: string) => setF({ ...f, [k]: v });
  const submit = async (ev: Event) => {
    ev.preventDefault(); setBusy(true); setE({});
    try {
      const r = await call('racerSignup', { ...f, birth_year: Number(f.birth_year) || 0, gender: (f.gender || 'F') as 'M' | 'F', website: hp.current?.value ?? '' });
      setSent(r.email || f.email);
    } catch (x) { setE(errs(x)); toastErr(x); } finally { setBusy(false); }
  };
  const resend = () => call('racerLinkRequest', { email: f.email, purpose: 'verify' }).then(() => toast(t('ac.link_sent'))).catch(toastErr);
  if (sent) return <section class="card stack acc-narrow" id="ac-signup-sent"><h1>{t('ac.new')}</h1><p class="banner good">{t('ac.signup_sent', { e: sent })}</p>
    <div class="row"><Button onClick={resend}>{t('ac.resend')}</Button><a href="#/prihlaseni">{t('ac.have')}</a></div></section>;
  return (
    <section class="card stack acc-narrow" id="ac-signup">
      <h1>{t('ac.new')}</h1>
      <p class="muted small">{t('ac.lead')}</p>
      {!mail && <p class="banner warn small">{t('ac.no_mail')}</p>}
      <form class="stack" onSubmit={submit} noValidate>
        <div class="grid2">
          <Field label={t('ac.first')} name="first_name" value={f.first_name} onInput={set('first_name')} error={e.first_name} autoComplete="given-name" required />
          <Field label={t('ac.last')} name="last_name" value={f.last_name} onInput={set('last_name')} error={e.last_name} autoComplete="family-name" required />
          <Field label={t('ac.year')} name="birth_year" type="number" inputMode="numeric" value={f.birth_year} onInput={set('birth_year')} error={e.birth_year} required />
          <Select label={t('ac.gender')} name="gender" value={f.gender} onInput={set('gender')} error={e.gender} options={[['', '—'], ['F', t('ac.F')], ['M', t('ac.M')]]} />
        </div>
        <Field label={t('ac.email')} name="email" type="email" value={f.email} onInput={set('email')} error={e.email} autoComplete="email" required />
        <div class="grid2">
          <Field label={t('ac.password')} name="password" type="password" value={f.password} onInput={set('password')} error={e.password} hint={t('ac.pw_hint')} autoComplete="new-password" required />
          <Field label={t('ac.password2')} name="password2" type="password" value={f.password2} onInput={set('password2')} error={e.password2} autoComplete="new-password" required />
        </div>
        <Check name="consent_gdpr" label={t('ac.gdpr')} checked={f.consent_gdpr} onChange={v => setF({ ...f, consent_gdpr: v })} />
        {e.consent_gdpr && <small class="err">{e.consent_gdpr}</small>}
        <div class="hp" aria-hidden="true"><label>Web<input ref={hp} name="website" tabIndex={-1} autoComplete="off" /></label></div>
        <div class="row"><Button type="submit" variant="primary" busy={busy} id="ac-create">{t('ac.create')}</Button><span class="grow" /><a href="#/prihlaseni" class="small">{t('ac.have')}</a></div>
      </form>
    </section>
  );
}

/** Odkaz z e-mailu: přihlášení (odkaz), potvrzení účtu (overit), potvrzení nového e-mailu (email). */
function TokenUse({ kind, token, done }: { kind: string; token: string; done: () => Promise<unknown> }) {
  const [err, setErr] = useState('');
  const [msg, setMsg] = useState('');
  const ran = useRef(false);
  useEffect(() => {
    if (ran.current) return; ran.current = true;
    (async () => {
      try {
        if (kind === 'odkaz') { await call('racerLinkUse', { token }); await done(); history.replaceState(null, '', location.pathname + location.search); go(''); }
        else if (kind === 'overit') { const r = await call('racerVerify', { token }); await done(); if (r.claim) toast(t('ac.claim')); history.replaceState(null, '', location.pathname + location.search); go(''); }
        else { const r = await call('racerEmailConfirm', { token }); setMsg(t('ac.email_ok', { e: r.email })); await done(); }
      } catch (x) { setErr(x instanceof Error ? x.message : String(x)); }
    })();
  }, [token]);
  return <section class="card stack acc-narrow" id="ac-token">{err ? <><p class="banner bad">{err}</p><a href="#/prihlaseni">{t('ac.login')}</a></>
    : msg ? <><p class="banner good">{msg}</p><a href="#/">{t('ac.to_acct')}</a></> : <p class="muted">{t('ac.wait')}</p>}</section>;
}

function SetPassword({ token, done }: { token: string; done: () => Promise<unknown> }) {
  const [info, setInfo] = useState<Ret<'racerTokenCheck'> | null>(null);
  const [err, setErr] = useState('');
  const [f, setF] = useState({ password: '', password2: '' });
  const [e, setE] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  useEffect(() => { call('racerTokenCheck', { token }).then(setInfo).catch(x => setErr(x.message)); }, [token]);
  const submit = async (ev: Event) => {
    ev.preventDefault(); setBusy(true); setE({});
    try { await call('racerSetPassword', { token, ...f }); await done(); history.replaceState(null, '', location.pathname + location.search); go(''); }
    catch (x) { setE(errs(x)); toastErr(x); } finally { setBusy(false); }
  };
  if (err) return <section class="card stack acc-narrow"><p class="banner bad">{err}</p><a href="#/zapomenute">{t('ac.forgot')}</a></section>;
  if (!info) return <p class="muted">{t('ac.wait')}</p>;
  return (
    <section class="card stack acc-narrow" id="ac-setpw">
      <h1>{t(info.purpose === 'setup' ? 'ac.set_pw_new' : 'ac.set_pw')}</h1>
      <p class="muted">{info.email}</p>
      <form class="stack" onSubmit={submit}>
        <input type="email" name="username" value={info.email} autoComplete="username" hidden readOnly />
        <Field label={t('ac.pw_new')} name="password" type="password" value={f.password} onInput={v => setF({ ...f, password: v })} error={e.password} hint={t('ac.pw_hint')} autoComplete="new-password" required />
        <Field label={t('ac.password2')} name="password2" type="password" value={f.password2} onInput={v => setF({ ...f, password2: v })} error={e.password2} autoComplete="new-password" required />
        <div><Button type="submit" variant="primary" busy={busy} id="ac-savepw">{t('ac.save_pw')}</Button></div>
      </form>
    </section>
  );
}

/* ---------- přihlášený ---------- */

type Tab = 'home' | 'rank' | 'club' | 'data' | 'notif' | 'sec';
const TAB_OF: Record<string, Tab> = { ranking: 'rank', klub: 'club', udaje: 'data', upozorneni: 'notif', notifikace: 'notif', zabezpeceni: 'sec' };
const MON = () => lang.value === 'en' ? ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] : ['led', 'úno', 'bře', 'dub', 'kvě', 'čer', 'čvc', 'srp', 'zář', 'říj', 'lis', 'pro'];
const ini = (s: string) => s.split(/[\s@.]+/).filter(Boolean).slice(0, 2).map(x => x[0].toUpperCase()).join('');
const fmtTs = (n: number) => new Date(n * 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { dateStyle: 'medium', timeStyle: 'short' });
const profUrl = (h: string) => `zavod.php?p=${encodeURIComponent(h)}`;

/**
 * Přihlášený závodník (2.9.54, rozvržení jako 0.21 ucet.js): pruh s fotkou, jménem, klubem, státem, členstvím a odkazem na veřejný profil,
 * pod ním záložky Moje závody · Ranking · Můj klub · Moje údaje · Upozornění · Zabezpečení.
 */
function HomeView({ me, tab, onOut }: { me: Ret<'racerMe'>; tab: Tab; onOut: () => void }) {
  const [unread, setUnread] = useUnread('racer');
  const [h, setH] = useState<Home | null>(null);
  const load = () => call('racerHome').then(setH).catch(toastErr);
  useEffect(() => { load(); }, []);
  const logout = async () => { await call('racerLogout').catch(() => {}); toast(t('ac.signed_out')); onOut(); go('prihlaseni'); };
  if (!h) return <main class="wrap acct"><p class="muted">…</p></main>;
  const p = h.person;
  const name = p ? `${p.first_name} ${p.last_name}` : me.email;
  const meta = p ? [p.club, p.nation, p.member ? t('ac.member') + (p.member_no ? ' · ' + t('ac.no_n', { n: p.member_no }) : '') : ''].filter(Boolean) : [];
  const tabs: [Tab, string, string][] = [['home', '', t('ac.mine')], ['rank', 'ranking', 'Ranking'], ['club', 'klub', t('cl.tab')], ['data', 'udaje', t('ac.me')],
    ['notif', 'upozorneni', t('nt.title')], ['sec', 'zabezpeceni', t('ac.security')]];
  const needP = (x: preact.ComponentChildren) => p ? x : <p class="banner warn" id="ac-claim">{h.claim ? t('ac.claim') : t('ac.no_person')}</p>;
  return (
    <>
      <section class="pf-hero ac-hero" id="ac-hero"><div class="ac-in">
        <div class="pf-photo ac-photo" aria-hidden="true">{p?.photo ? <img src={p.photo} alt="" /> : <span class="ini">{ini(name)}</span>}</div>
        <div class="pf-main"><h1 id="ac-name">{name}</h1>
          {meta.length > 0 && <div class="pf-meta">{meta.map((x, i) => <span>{i === 1 && p?.nation === x ? <><Flag code={x} /> {x}</> : x}</span>)}</div>}
          {h.profile && <div><a class="ac-pub" href={profUrl(h.profile)} id="ac-pub">{t('ac.pub')}</a></div>}</div>
        <nav class="ac-tabs" id="ac-tabs">{tabs.map(([k, href, l]) => <a href={'#/' + href} class={k === tab ? 'on' : ''} aria-current={k === tab ? 'page' : undefined} id={'ac-tab-' + k}>
          {l}{k === 'notif' && unread > 0 && <b class="ac-n" id="ac-unread">{unread}</b>}</a>)}</nav>
      </div></section>
      <main class="wrap stack acct ac-wide" id="acct">
        {tab === 'home' ? needP(<Races h={h} onChange={setH} />)
          : tab === 'rank' ? <RankReqs />
          : tab === 'club' ? <CoachPanel />
          : tab === 'data' ? needP(<><MyData h={h} onChange={setH} /><Photo h={h} onChange={setH} /><Consents h={h} onChange={setH} /><Personal h={h} onChange={setH} /></>)
          : tab === 'notif' ? <RacerNotif onUnread={setUnread} />
          : <Security h={h} onChange={load} onLogout={logout} onDeleted={() => { onOut(); go('prihlaseni'); }} />}
      </main>
    </>
  );
}

/** Moje závody: přihlášky na nadcházející závody, otevřené přihlášky, proběhlé závody (jako 0.21). */
function Races({ h, onChange }: { h: Home; onChange: (h: Home) => void }) {
  const [pay, setPay] = useState<Ent | null>(null);
  const [ed, setEd] = useState<Ent | null>(null);
  const up = h.entries.filter(e => e.upcoming), past = h.entries.filter(e => !e.upcoming);
  const dbox = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d); return <div class="ac-date">{m ? <><b>{+m[3]}</b><span>{MON()[+m[2] - 1]}</span></> : <b>?</b>}</div>; };
  const vids = (e: Ent) => e.videos.map(x => <a class="btn small" href={x.url} data-video={x.disc}>🎬 {t('p.video')}{e.videos.length > 1 ? ' – ' + x.disc : ''}</a>);
  const payTxt = (e: Ent) => e.status === 'cancelled' ? <span class="badge bad">{t('ac.cancelled')}</span>
    : e.fee.missing ? <span class="muted">{t('ac.fee_missing')}</span>
    : !e.fee.amount ? <span class="muted">{t('ac.free')}</span>
    : e.paid ? <><b class="ac-ok">{t('ac.paid_c')}</b> · {money(e.fee.amount, e.fee.cur)}</>
    : <><b class="ac-due">{t('ac.unpaid_c')}</b> · {money(e.fee.amount, e.fee.cur)}{e.pay?.due ? ' · ' + t('ac.due', { d: fmtDate(e.pay.due) }) : ''}{!e.pay ? ' · ' + t('ac.cash') : ''}</>;
  const off = async (e: Ent) => {
    if (!await ask(t('ac.off_q', { r: nm(e) }) + '\n\n' + t('ac.off_note'), { danger: true, ok: t('ac.off') })) return;
    try { onChange(await call('racerEntryOff', { id: e.id })); toast(t('ac.off_done')); } catch (x) { toastErr(x); }
  };
  return (
    <>
      <section class="card stack" id="ac-mine"><h2>{t('ac.entries')}</h2>
        {!up.length && <p class="muted">{t('ac.none_up')}</p>}
        {up.map(e => { const o = e.status === 'cancelled';
          return <div class={'ac-entry' + (o ? ' off' : '')} data-entry={e.id}>{dbox(e.date_from)}
            <div class="ac-body"><a class="ac-race" href={`zavod.php?z=${encodeURIComponent(e.slug)}`}>{nm(e)}</a>
              <div class="muted">{[e.place, e.category, e.race_events.filter(x => e.events.includes(x.code)).map(evName).join(', ') || '–'].filter(Boolean).join(' · ')}
                {e.bib !== null && !o ? ' · ' + t('ac.bib_n', { n: e.bib }) : ''}</div>
              <div>{payTxt(e)}</div>
              {e.can_edit ? (e.until && <div class="small muted">{t('ac.changes_until', { d: e.until.length > 10 ? e.until.replace('T', ' ') : fmtDate(e.until) })}</div>)
                : <div class="small muted">{t('ac.closed')}</div>}</div>
            <div class="ac-acts">{vids(e)}
              {e.pay && !o && <Button size="small" variant="primary" onClick={() => setPay(e)} data-pay>{t('ac.pay_qr')}</Button>}
              {e.can_edit && <Button size="small" onClick={() => setEd(e)} data-edit>{t(o ? 'ac.back_in' : 'ac.edit_ev')}</Button>}
              {e.can_edit && !o && <Button size="small" variant="danger" onClick={() => off(e)} data-off>{t('ac.off')}</Button>}</div>
          </div>; })}
        <p class="small muted" style={{ margin: 0 }}>{t('ac.entries_note')}</p>
      </section>
      {h.open.length > 0 && <section class="card stack" id="ac-open"><h2>{t('ac.open_h')}</h2>
        <div>{h.open.map(o => <div class="ac-open"><span class="grow"><b>{nm(o)}</b>
          <span class="muted small" style={{ display: 'block' }}>{[dateRange(o.date_from, o.date_to), o.place, o.until ? t('ac.deadline', { d: fmtDate(o.until.slice(0, 10)) }) : ''].filter(Boolean).join(' · ')}</span></span>
          <a class="btn small" href={`zavod.php?z=${encodeURIComponent(o.slug)}&tab=reg`} data-enter={o.slug}>{t('ac.enter')}</a></div>)}</div></section>}
      {past.length > 0 && <section class="card stack" id="ac-past"><h2>{t('ac.past')}</h2>
        <div>{past.map(e => <div class="ac-open small"><span class="grow">{fmtDate(e.date_from)} · {nm(e)}{e.status === 'cancelled' && <> <span class="badge bad">{t('ac.cancelled')}</span></>}</span>
          <a href={`zavod.php?z=${encodeURIComponent(e.slug)}&tab=res`}>{t('ac.results_l')}</a>{vids(e)}</div>)}</div>
        {h.profile && <p style={{ margin: 0 }}><a href={profUrl(h.profile)}><b>{t('ac.history_all')}</b></a></p>}</section>}
      {pay?.pay && <Sheet title={t('ac.payment') + ' – ' + nm(pay)} onClose={() => setPay(null)} actions={<Button onClick={() => setPay(null)}>{t('ac.close')}</Button>}>
        <div class="payrow" id="ac-paysheet">{pay.pay.qr && <div class="ac-qr"><Qr text={pay.pay.qr} /><small class="muted">{pay.pay.cur === 'EUR' ? t('ac.qr_sepa') : t('ac.qr_cz')}</small></div>}
          <dl class="kv"><dt>{t('ac.amount')}</dt><dd><b>{money(pay.pay.amount, pay.pay.cur)}</b></dd>
            <dt>{pay.pay.cur === 'EUR' ? 'IBAN' : t('ac.account_no')}</dt><dd class="mono">{pay.pay.account}</dd>
            <dt>{t('ac.vs_l')}</dt><dd class="mono"><b>{pay.pay.vs}</b></dd><dt>{t('ac.msg')}</dt><dd>{pay.pay.msg}</dd>
            {pay.pay.recipient && <><dt>{t('ac.recipient')}</dt><dd>{pay.pay.recipient}</dd></>}
            {pay.pay.due && <><dt>{t('ac.due_l')}</dt><dd>{fmtDate(pay.pay.due)}</dd></>}
            {pay.pay.cur === 'EUR' ? (pay.pay.swift && <><dt>BIC</dt><dd class="mono">{pay.pay.swift}</dd></>) : <><dt>IBAN</dt><dd class="mono small">{pay.pay.iban}</dd></>}</dl></div>
        <p class="small muted">{t('ac.pay_note')}</p>
      </Sheet>}
      {ed && <EventsSheet e={ed} onClose={() => setEd(null)} onSaved={x => { setEd(null); onChange(x); }} />}
    </>
  );
}

function EventsSheet({ e, onClose, onSaved }: { e: Ent; onClose: () => void; onSaved: (h: Home) => void }) {
  const o = e.status === 'cancelled';
  const [ev, setEv] = useState(o ? [] : e.events);
  const [busy, setBusy] = useState(false);
  const save = async () => { setBusy(true); try { onSaved(await call('racerEntryEvents', { id: e.id, events: ev })); toast(t('ac.saved')); } catch (x) { toastErr(x); } finally { setBusy(false); } };
  return <Sheet title={t(o ? 'ac.back_in' : 'ac.events') + ' – ' + nm(e)} onClose={onClose}
    actions={<><Button onClick={onClose}>{t('ac.back')}</Button><Button variant="primary" busy={busy} disabled={!ev.length} onClick={save} data-save>{t('ac.save')}</Button></>}>
    <div class="stack" id="ac-evsheet">{e.race_events.map(x => <Check name={'ev_' + x.code} label={evName(x)} checked={ev.includes(x.code)}
      onChange={v => setEv(v ? [...ev, x.code] : ev.filter(c => c !== x.code))} />)}
      <p class="small muted">{t('ac.ev_note')}</p></div>
  </Sheet>;
}

/** Upozornění účtu závodníka (2.9.6): seznam a nastavení. */
function RacerNotif({ onUnread }: { onUnread: (n: number) => void }) {
  const [st, setSt] = useState<NState | null>(null);
  const upd = (x: NState) => { setSt(x); onUnread(x.unread); };
  useEffect(() => { loadState('racer').then(upd).catch(toastErr); }, []);
  if (!st) return <p class="muted">…</p>;
  return <><section class="card stack" id="ac-notifs"><h2>{t('nt.title')}</h2><NotifList owner="racer" st={st} onState={upd} /></section>
    <NotifSettings owner="racer" st={st} onState={upd} /></>;
}

const FIELDS: [string, string][] = [['first_name', 'ac.first'], ['last_name', 'ac.last'], ['birth_year', 'ac.year'], ['gender', 'ac.gender']];

/** Moje údaje → Kontakty a klub. */
function MyData({ h, onChange }: { h: Home; onChange: (h: Home) => void }) {
  const p = h.person!;
  const [f, setF] = useState({ phone: p.phone, nation: p.nation, club: p.club, email: h.account.email });
  const [e, setE] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const save = async (ev: Event) => {
    ev.preventDefault(); setBusy(true); setE({});
    try {
      const r = await call('racerSave', { phone: f.phone, nation: f.nation, email: f.email, ...(p.member ? {} : { club: f.club }) });
      onChange(r); toast(r.email_sent ? t('ac.email_sent') : t('ac.saved'));
    } catch (x) { setE(errs(x)); toastErr(x); } finally { setBusy(false); }
  };
  return (
    <section class="card stack" id="ac-me"><h2>{t('ac.contacts')}</h2>
      <form class="stack" onSubmit={save}>
        <div class="grid2">
          <Field label={t('ac.email_login')} name="email" type="email" value={f.email} onInput={v => setF({ ...f, email: v })} error={e.email} autoComplete="email"
            hint={h.account.pending_email ? t('ac.pending', { e: h.account.pending_email }) : t('ac.email_hint')} />
          <Field label={t('ac.phone')} name="phone" type="tel" value={f.phone} onInput={v => setF({ ...f, phone: v })} autoComplete="tel" hint={t('ac.phone_hint')} />
          <Field label={t('ac.club')} name="club" value={f.club} onInput={v => setF({ ...f, club: v })} disabled={p.member} hint={p.member ? t('ac.club_member') : undefined} />
          <Field label={t('ac.nation')} name="nation" value={f.nation} onInput={v => setF({ ...f, nation: v.toUpperCase() })} maxLength={3} error={e.nation} placeholder="CZE" />
        </div>
        <div class="row"><Button type="submit" variant="primary" busy={busy} id="ac-save">{t('ac.save')}</Button><span class="small muted">{t('ac.save_note')}</span></div>
      </form>
    </section>
  );
}

/** Moje údaje → Osobní údaje: jméno, ročník, pohlaví jen žádostí o opravu (schvaluje správce). */
function Personal({ h, onChange }: { h: Home; onChange: (h: Home) => void }) {
  const p = h.person!;
  const [fix, setFix] = useState({ field: 'first_name', value: '', note: '' });
  const send = async (ev: Event) => {
    ev.preventDefault();
    try { onChange(await call('racerChange', { field: fix.field as 'first_name', value: fix.value, note: fix.note })); setFix({ field: fix.field, value: '', note: '' }); toast(t('ac.fix_sent')); } catch (x) { toastErr(x); }
  };
  const g = (v: string) => t(v === 'M' ? 'ac.M' : v === 'F' ? 'ac.F' : 'ac.gender');
  const fl = (k: string) => t(FIELDS.find(x => x[0] === k)?.[1] ?? k);
  const open = h.changes.filter(c => c.status === 'open'), done = h.changes.filter(c => c.status !== 'open');
  return (
    <section class="card stack" id="ac-person"><h2>{t('ac.personal')}</h2>
      <dl class="kv"><dt>{t('ac.name')}</dt><dd>{p.first_name} {p.last_name}</dd>
        <dt>{t('ac.year')}</dt><dd>{p.birth_year ?? '–'} <span class="muted small">{t('ac.not_pub')}</span></dd>
        <dt>{t('ac.gender')}</dt><dd>{g(p.gender)}</dd>
        {p.member && <><dt>{t('ac.member_no')}</dt><dd>{p.member_no || '–'}</dd></>}</dl>
      <p class="small muted" style={{ margin: 0 }}>{t('ac.fix_lead')}</p>
      {open.length > 0 && <div class="banner small">{t('ac.waiting')}: {open.map((c, i) => <>{i ? ', ' : ''}{fl(c.field)} → <b>{c.field === 'gender' ? g(c.new) : c.new}</b></>)}</div>}
      <form class="row ac-fix" id="ac-fix" onSubmit={send}>
        <Select label={t('ac.fix_what')} name="fix_field" value={fix.field} onInput={v => setFix({ ...fix, field: v, value: '' })} options={FIELDS.map(([k, l]) => [k, t(l)] as [string, string])} />
        {fix.field === 'gender' ? <Select label={t('ac.value')} name="fix_value" value={fix.value} onInput={v => setFix({ ...fix, value: v })} options={[['', '—'], ['F', t('ac.F')], ['M', t('ac.M')]]} />
          : <Field label={t('ac.value')} name="fix_value" value={fix.value} onInput={v => setFix({ ...fix, value: v })} maxLength={80} />}
        <div class="grow"><Field label={t('ac.note')} name="fix_note" value={fix.note} onInput={v => setFix({ ...fix, note: v })} placeholder={t('ac.optional')} maxLength={500} /></div>
        <Button type="submit" disabled={!fix.value}>{t('ac.fix')}</Button>
      </form>
      {done.length > 0 && <details class="small"><summary>{t('ac.resolved')}</summary><ul>{done.map(c => <li>{fl(c.field)}: {c.old} → {c.field === 'gender' ? g(c.new) : c.new}: <b>{t('ac.st_' + c.status)}</b></li>)}</ul></details>}
    </section>
  );
}

function Photo({ h, onChange }: { h: Home; onChange: (h: Home) => void }) {
  const [busy, setBusy] = useState(false);
  const [crop, setCrop] = useState('');
  const inp = useRef<HTMLInputElement>(null);
  const p = h.person!;
  // 2.9.47 (jako 0.21): po výběru souboru výřez a přiblížení, teprve pak uložení
  const pick = async (file?: File) => {
    if (inp.current) inp.current.value = '';
    if (!file) return;
    try { setCrop(await readPhoto(file)); } catch (x) { toastErr(x); }
  };
  const up = async (data: string) => {
    setBusy(true);
    try { onChange(await call('racerPhoto', { photo: data })); setCrop(''); toast(t('ac.saved')); } catch (x) { toastErr(x); } finally { setBusy(false); }
  };
  return (
    <section class="card stack" id="ac-photo"><h2>{t('ac.photo')}</h2>
      <div class="row">
        <div class="acc-av big" aria-hidden="true">{p.photo ? <img src={p.photo} alt="" id="ac-img" /> : <span>{(p.first_name[0] + p.last_name[0]).toUpperCase()}</span>}</div>
        <div class="stack grow">
          <p class="small muted">{t('ac.photo_lead')}</p>
          <div class="row"><label class="btn small"><input ref={inp} type="file" accept="image/jpeg,image/png,image/webp" id="ac-file" hidden onChange={e => pick((e.target as HTMLInputElement).files?.[0])} />{t('ac.photo_up')}</label>
            {p.photo && <Button size="small" busy={busy} onClick={async () => { try { onChange(await call('racerPhoto', { photo: '' })); } catch (x) { toastErr(x); } }}>{t('ac.photo_rm')}</Button>}</div>
        </div>
      </div>
      {crop && <PhotoCropSheet src={crop} busy={busy} onSave={up} onClose={() => setCrop('')} />}
    </section>
  );
}

function Consents({ h, onChange }: { h: Home; onChange: (h: Home) => void }) {
  const p = h.person!;
  const set = async (kind: 'publish' | 'photo', value: boolean) => { try { onChange(await call('racerConsent', { kind, value })); toast(t('ac.c_saved')); } catch (x) { toastErr(x); } };
  return (
    <section class="card stack" id="ac-consents"><h2>{t('ac.consents')}</h2>
      <Check name="c_publish" label={t('ac.c_publish')} checked={p.consent_publish} onChange={v => set('publish', v)} />
      <Check name="c_photo" label={t('ac.c_photo')} checked={p.consent_photo} onChange={v => set('photo', v)} />
      <p class="small muted" style={{ margin: 0 }}>{t('ac.c_note')}</p>
      {!h.profile && <p class="small muted" style={{ margin: 0 }}>{t('ac.profile_none')}</p>}
      {h.consents.length > 0 && <details class="small"><summary>{t('ac.history')}</summary><ul>{h.consents.map(c => <li>{fmtTs(c.at)} – {t('ac.k_' + c.kind)}: <b>{t(c.value ? 'ac.given' : 'ac.withdrawn')}</b></li>)}</ul></details>}
    </section>
  );
}

function Security({ h, onChange, onLogout, onDeleted }: { h: Home; onChange: () => void; onLogout: () => void; onDeleted: () => void }) {
  const [pw, setPw] = useState({ old: '', password: '', password2: '' });
  const [e, setE] = useState<Record<string, string>>({});
  const [del, setDel] = useState('');
  const change = async (ev: Event) => {
    ev.preventDefault(); setE({});
    try { await call('racerPassword', pw); setPw({ old: '', password: '', password2: '' }); toast(t('ac.pw_changed')); onChange(); } catch (x) { setE(errs(x)); toastErr(x); }
  };
  const exp = async () => {
    try {
      const d = await call('racerExport');
      const a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob([JSON.stringify(d, null, 2)], { type: 'application/json' }));
      a.download = t('ac.export_file'); document.body.appendChild(a); a.click(); a.remove();
    } catch (x) { toastErr(x); }
  };
  const remove = async (ev: Event) => {
    ev.preventDefault();
    if (!await ask(t('ac.delete_q'), { danger: true, ok: t('ac.delete') })) return;
    try { await call('racerDelete', { password: del }); toast(t('ac.deleted')); onDeleted(); } catch (x) { toastErr(x); }
  };
  const n = h.account.sessions;
  return (
    <>
      <section class="card stack" id="ac-sec"><h2>{t('ac.pw_change')}</h2>
        <form class="stack" onSubmit={change}>
          <input type="email" name="username" value={h.account.email} autoComplete="username" hidden readOnly />
          <Field label={t('ac.pw_old')} name="old" type="password" value={pw.old} onInput={v => setPw({ ...pw, old: v })} error={e.old} autoComplete="current-password" />
          <div class="grid2">
            <Field label={t('ac.pw_new')} name="password" type="password" value={pw.password} onInput={v => setPw({ ...pw, password: v })} error={e.password} hint={t('ac.pw_hint')} autoComplete="new-password" />
            <Field label={t('ac.pw_new2')} name="password2" type="password" value={pw.password2} onInput={v => setPw({ ...pw, password2: v })} error={e.password2} autoComplete="new-password" />
          </div>
          <div><Button type="submit" variant="primary" disabled={!pw.old || !pw.password}>{t('ac.pw_change')}</Button></div>
        </form>
      </section>
      <section class="card stack" id="ac-devices"><h2>{t('ac.devices')}</h2>
        <p style={{ margin: 0 }}>{t(n === 1 ? 'ac.dev_1' : 'ac.dev_n', { n })} · {t('ac.created', { d: fmtTs(h.account.created_at) })}</p>
        <div class="row"><Button onClick={async () => { try { toast(t('ac.closed_n', { n: (await call('racerLogoutAll')).closed })); onChange(); } catch (x) { toastErr(x); } }} id="ac-logout-all">{t('ac.logout_all')}</Button>
          <Button onClick={onLogout} id="ac-logout">{t('ac.logout')}</Button></div>
      </section>
      <section class="card stack" id="ac-data"><h2>{t('ac.mydata')}</h2>
        <p style={{ margin: 0 }}>{t('ac.mydata_lead')}</p>
        <div><Button onClick={exp} id="ac-export">{t('ac.export')}</Button></div>
      </section>
      <section class="card stack" id="ac-del"><h2>{t('ac.delete')}</h2>
        <p style={{ margin: 0 }}>{t('ac.delete_lead')}</p>
        <form class="row ac-fix" onSubmit={remove}><Field label={t('ac.pw_confirm')} name="del_pw" type="password" value={del} onInput={setDel} autoComplete="current-password" />
          <Button type="submit" variant="danger" disabled={!del} id="ac-del-go">{t('ac.delete')}</Button></form>
      </section>
    </>
  );
}
