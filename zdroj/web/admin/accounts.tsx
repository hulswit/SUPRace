// Účty závodníků ve správě federace (2.9.1, jako 0.21): žádosti o propojení a o opravu údajů, neověřené účty (ruční potvrzení,
// nové potvrzení), propojení / odpojení osoby, zrušení účtu. Nastavení e-mailů (SMTP) je v Nastavení.
import { useEffect, useRef, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { matches } from '../shared/search';
import { Badge, Button, Field, Select, Sheet, toast, toastErr, ask } from '../shared/ui';
import { PageHead } from './shell';

addTexts({
  'n.accounts': 'Účty závodníků',
  'ra.lead': 'Účty závodníků na veřejném webu (ucet.php). Závodník si sám mění kontakty, fotku, souhlasy a přihlášky; jméno, ročník a pohlaví opraví správce na žádost.',
  'ra.no_mail': 'Odesílání e-mailů není nastavené – závodníci si nemohou založit účet ani obnovit heslo.', 'ra.set_mail': 'Nastavit e-maily',
  'ra.req': 'Žádosti', 'ra.req_none': 'Žádné otevřené žádosti.', 'ra.claim': 'propojit účet {e}', 'ra.ok': 'Schválit', 'ra.no': 'Zamítnout', 'ra.done': 'Vyřízeno.',
  'ra.accounts': 'Účty', 'ra.search': 'Hledat e-mail nebo jméno…', 'ra.email': 'E-mail', 'ra.person': 'Závodník', 'ra.last': 'Poslední přihlášení', 'ra.created': 'Založen',
  'ra.unverified': 'nepotvrzený', 'ra.k_signup': 'nový účet', 'ra.k_offer': 'z přihlášky', 'ra.unlinked': 'bez propojení', 'ra.verify': 'Potvrdit', 'ra.resend': 'Poslat znovu',
  'ra.link': 'Propojit', 'ra.unlink': 'Odpojit', 'ra.delete': 'Zrušit účet', 'ra.delete_q': 'Zrušit účet {e}? Smažou se kontakty a fotka závodníka a odvolají souhlasy se zveřejněním.',
  'ra.unlink_q': 'Odpojit účet {e} od závodníka?', 'ra.verified': 'Účet potvrzen.', 'ra.claimed': 'Účet potvrzen – čeká na propojení (jiný e-mail než u závodníka).', 'ra.sent': 'Odesláno.',
  'ra.pick': 'Propojit účet {e}', 'ra.pick_q': 'Hledat závodníka (aspoň 2 znaky)', 'ra.none': 'Zatím žádné účty.', 'ra.count': '{n} účtů',
  'ra.f_first_name': 'jméno', 'ra.f_last_name': 'příjmení', 'ra.f_birth_year': 'ročník', 'ra.f_gender': 'pohlaví', 'ra.f_claim': 'propojení',
  'ra.coaches': 'Trenéři – správci klubů', 'ra.c_lead': 'Závodník s účtem požádá o roli správce klubu; po schválení v účtu přihlašuje závodníky klubu na závody (Můj klub).',
  'ra.c_open': 'Čekající žádosti', 'ra.c_active': 'Schválení trenéři', 'ra.c_none': 'Žádní trenéři.', 'ra.c_answer': 'Odpověď / důvod zamítnutí', 'ra.c_revoke': 'Odebrat roli',
  'ra.c_revoke_q': 'Odebrat roli správce klubu {c} účtu {e}?', 'ra.c_done': 'Vyřízené', 'ra.st_rejected': 'zamítnuto', 'ra.st_revoked': 'odebráno',
  'ra.links': 'Odkazy pro kluby', 'ra.l_lead': 'Odkaz pro klub bez účtu: klub přes něj přihlásí své závodníky na tento závod (i když online přihláška není zapnutá) a upraví přihlášky, které podal. Platí do uzávěrky přihlášek (jinak do dne závodu). Pošlete ho jen trenérovi klubu.',
  'ra.l_club': 'Klub', 'ra.l_create': 'Vytvořit odkaz', 'ra.l_new': 'Nový odkaz – zkopírujte ho teď, později už se nezobrazí:', 'ra.l_copy': 'Kopírovat', 'ra.l_copied': 'Zkopírováno.',
  'ra.l_none': 'Zatím žádné odkazy.', 'ra.l_valid': 'platí do {d}', 'ra.l_revoked': 'zrušen', 'ra.l_expired': 'vypršel', 'ra.l_used': 'použit {d}', 'ra.l_unused': 'zatím nepoužit',
  'ra.l_revoke': 'Zrušit', 'ra.l_revoke_q': 'Zrušit odkaz pro klub {c}?',
  'ml.title': 'E-maily', 'ml.lead': 'Odesílání e-mailů pro účty závodníků (potvrzení účtu, přihlášení odkazem, nové heslo). Heslo SMTP se ukládá zašifrované a už se nezobrazí.',
  'ml.transport': 'Způsob odesílání', 'ml.t_off': 'vypnuto', 'ml.t_smtp': 'SMTP server', 'ml.t_mail': 'funkce mail() hostingu', 'ml.t_log': 'jen zápis do mail.log (zkoušení)',
  'ml.host': 'SMTP server', 'ml.port': 'Port', 'ml.secure': 'Zabezpečení', 'ml.s_tls': 'STARTTLS (port 587)', 'ml.s_ssl': 'SSL/TLS (port 465)', 'ml.s_none': 'bez šifrování',
  'ml.user': 'Přihlašovací jméno', 'ml.pass': 'Heslo', 'ml.pass_keep': 'Uložené – vyplňte jen pro změnu', 'ml.pass_clear': 'Smazat heslo', 'ml.from': 'Odesílatel (e-mail)',
  'ml.from_hint': 'Prázdné = přihlašovací jméno.', 'ml.from_name': 'Jméno odesílatele', 'ml.from_name_hint': 'Prázdné = název organizace.', 'ml.ready': 'E-maily jsou nastavené.',
  'ml.not_ready': 'E-maily nejsou nastavené.', 'ml.test': 'Poslat zkušební e-mail', 'ml.test_to': 'Komu', 'ml.test_ok': 'Zkušební e-mail odeslán na {e}.',
}, {
  'n.accounts': 'Athlete accounts',
  'ra.lead': 'Athlete accounts on the public website (ucet.php). Athletes manage their contacts, photo, consents and entries; name, year of birth and gender are corrected by the administrator on request.',
  'ra.no_mail': 'Sending e-mails is not set up – athletes cannot create accounts or reset passwords.', 'ra.set_mail': 'Set up e-mails',
  'ra.req': 'Requests', 'ra.req_none': 'No open requests.', 'ra.claim': 'link account {e}', 'ra.ok': 'Approve', 'ra.no': 'Reject', 'ra.done': 'Done.',
  'ra.accounts': 'Accounts', 'ra.search': 'Search e-mail or name…', 'ra.email': 'E-mail', 'ra.person': 'Athlete', 'ra.last': 'Last sign-in', 'ra.created': 'Created',
  'ra.unverified': 'unconfirmed', 'ra.k_signup': 'new account', 'ra.k_offer': 'from entry', 'ra.unlinked': 'not linked', 'ra.verify': 'Confirm', 'ra.resend': 'Resend',
  'ra.link': 'Link', 'ra.unlink': 'Unlink', 'ra.delete': 'Delete account', 'ra.delete_q': 'Delete the account {e}? The athlete’s contacts and photo are deleted and the consents to publish withdrawn.',
  'ra.unlink_q': 'Unlink the account {e} from the athlete?', 'ra.verified': 'Account confirmed.', 'ra.claimed': 'Account confirmed – waiting to be linked (different e-mail than the athlete).', 'ra.sent': 'Sent.',
  'ra.pick': 'Link account {e}', 'ra.pick_q': 'Search athlete (at least 2 characters)', 'ra.none': 'No accounts yet.', 'ra.count': '{n} accounts',
  'ra.f_first_name': 'first name', 'ra.f_last_name': 'last name', 'ra.f_birth_year': 'year of birth', 'ra.f_gender': 'gender', 'ra.f_claim': 'link',
  'ra.coaches': 'Coaches – club managers', 'ra.c_lead': 'An athlete with an account requests the club manager role; once approved they enter club athletes in races from their account (My club).',
  'ra.c_open': 'Pending requests', 'ra.c_active': 'Approved coaches', 'ra.c_none': 'No coaches.', 'ra.c_answer': 'Reply / reason for rejection', 'ra.c_revoke': 'Revoke role',
  'ra.c_revoke_q': 'Revoke the club manager role for {c} from {e}?', 'ra.c_done': 'Resolved', 'ra.st_rejected': 'rejected', 'ra.st_revoked': 'revoked',
  'ra.links': 'Club links', 'ra.l_lead': 'A link for a club without an account: the club enters its athletes in this race through it (even when online entries are off) and edits the entries it made. Valid until the entry deadline (otherwise until the race day). Send it only to the club’s coach.',
  'ra.l_club': 'Club', 'ra.l_create': 'Create link', 'ra.l_new': 'New link – copy it now, it will not be shown again:', 'ra.l_copy': 'Copy', 'ra.l_copied': 'Copied.',
  'ra.l_none': 'No links yet.', 'ra.l_valid': 'valid until {d}', 'ra.l_revoked': 'revoked', 'ra.l_expired': 'expired', 'ra.l_used': 'used {d}', 'ra.l_unused': 'not used yet',
  'ra.l_revoke': 'Revoke', 'ra.l_revoke_q': 'Revoke the link for {c}?',
  'ml.title': 'E-mails', 'ml.lead': 'Sending e-mails for athlete accounts (account confirmation, sign-in links, new password). The SMTP password is stored encrypted and is never shown again.',
  'ml.transport': 'Sending method', 'ml.t_off': 'off', 'ml.t_smtp': 'SMTP server', 'ml.t_mail': 'hosting mail() function', 'ml.t_log': 'write to mail.log only (testing)',
  'ml.host': 'SMTP server', 'ml.port': 'Port', 'ml.secure': 'Security', 'ml.s_tls': 'STARTTLS (port 587)', 'ml.s_ssl': 'SSL/TLS (port 465)', 'ml.s_none': 'no encryption',
  'ml.user': 'User name', 'ml.pass': 'Password', 'ml.pass_keep': 'Stored – fill in only to change it', 'ml.pass_clear': 'Delete password', 'ml.from': 'Sender (e-mail)',
  'ml.from_hint': 'Empty = user name.', 'ml.from_name': 'Sender name', 'ml.from_name_hint': 'Empty = organisation name.', 'ml.ready': 'E-mails are set up.',
  'ml.not_ready': 'E-mails are not set up.', 'ml.test': 'Send a test e-mail', 'ml.test_to': 'To', 'ml.test_ok': 'Test e-mail sent to {e}.',
});

type L = Ret<'racerAccounts'>;
type Acc = L['accounts'][number];
const when = (s: number | null) => s ? new Date(s * 1000).toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') : '—';

export function AccountsView() {
  const [d, setD] = useState<L | null>(null);
  const [q, setQ] = useState('');
  const [pick, setPick] = useState<Acc | null>(null);
  const load = () => call('racerAccounts').then(setD).catch(toastErr);
  useEffect(() => { load(); }, []);
  const act = async (f: () => Promise<unknown>, msg = t('ra.done')) => { try { await f(); toast(msg); await load(); } catch (e) { toastErr(e); } };
  if (!d) return <p class="muted">…</p>;
  const rows = d.accounts.filter(a => matches(q, { text: [a.email, a.person, a.pending, a.club] }));
  return (
    <div class="stack" id="accounts">
      <PageHead title={t('n.accounts')} sub={t('ra.count', { n: d.accounts.length })} />
      <p class="muted small">{t('ra.lead')}</p>
      {!d.mail && <div class="banner warn" id="ra-nomail">{t('ra.no_mail')} <a href="#org">{t('ra.set_mail')}</a></div>}
      <section class="card stack" id="ra-req"><h2>{t('ra.req')}</h2>
        {!d.changes.length ? <p class="muted small">{t('ra.req_none')}</p> : <table class="table"><tbody>{d.changes.map(c => <tr data-change={c.id}>
          <td><b>{c.person}</b>{c.birth_year ? <span class="muted small"> ({c.birth_year})</span> : null}{c.club && <div class="small muted">{c.club}</div>}</td>
          <td>{c.field === 'claim' ? t('ra.claim', { e: c.account }) : <>{t('ra.f_' + c.field)}: {c.old || '—'} → <b>{c.new}</b>{c.account && <div class="small muted">{c.account}</div>}</>}
            {c.note && <div class="small muted">„{c.note}“</div>}</td>
          <td class="small muted nowrap">{when(c.created_at)}</td>
          <td class="nowrap"><Button size="small" variant="primary" data-ok onClick={() => act(() => call('personChangeResolve', { id: c.id, accept: true }))}>{t('ra.ok')}</Button>{' '}
            <Button size="small" data-no onClick={() => act(() => call('personChangeResolve', { id: c.id, accept: false }))}>{t('ra.no')}</Button></td></tr>)}</tbody></table>}
      </section>
      <section class="card stack" id="ra-list">
        <div class="row"><h2 class="grow">{t('ra.accounts')}</h2><input type="search" class="inp" placeholder={t('ra.search')} aria-label={t('ra.search')} value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} /></div>
        {!d.accounts.length ? <p class="muted small">{t('ra.none')}</p> : <div class="tblwrap"><table class="table">
          <thead><tr><th>{t('ra.email')}</th><th>{t('ra.person')}</th><th class="hide-s">{t('ra.last')}</th><th class="hide-s">{t('ra.created')}</th><th /></tr></thead>
          <tbody>{rows.map(a => <tr data-acc={a.email}>
            <td>{a.email}{!a.verified && <> <Badge kind="warn">{t('ra.unverified')}</Badge> <span class="small muted">{t('ra.k_' + a.kind)}</span></>}</td>
            <td>{a.person_id ? <><b>{a.person}</b>{a.birth_year ? <span class="muted small"> ({a.birth_year})</span> : null}{a.club && <div class="small muted">{a.club}</div>}</>
              : <span class="muted">{a.pending || t('ra.unlinked')}</span>}</td>
            <td class="hide-s small muted">{when(a.last_login)}</td><td class="hide-s small muted">{when(a.created_at)}</td>
            <td class="nowrap">
              {!a.verified && <><Button size="small" variant="primary" data-verify onClick={async () => { try { const r = await call('racerAdminVerify', { id: a.id }); toast(r.claim ? t('ra.claimed') : t('ra.verified')); load(); } catch (e) { toastErr(e); } }}>{t('ra.verify')}</Button>{' '}
                {d.mail && <Button size="small" onClick={() => act(() => call('racerAdminResend', { id: a.id }), t('ra.sent'))}>{t('ra.resend')}</Button>}{' '}</>}
              {a.verified && (a.person_id ? <Button size="small" data-unlink onClick={async () => await ask(t('ra.unlink_q', { e: a.email }), { danger: true }) && act(() => call('racerAdminLink', { id: a.id, person_id: null }))}>{t('ra.unlink')}</Button>
                : <Button size="small" data-link onClick={() => setPick(a)}>{t('ra.link')}</Button>)}{' '}
              <Button size="small" variant="danger" data-del onClick={async () => await ask(t('ra.delete_q', { e: a.email }), { danger: true }) && act(() => call('racerAdminDelete', { id: a.id }))}>{t('ra.delete')}</Button>
            </td></tr>)}</tbody></table></div>}
      </section>
      <Coaches />
      {pick && <PickPerson acc={pick} onClose={() => setPick(null)} onPick={pid => act(() => call('racerAdminLink', { id: pick.id, person_id: pid })).then(() => setPick(null))} />}
    </div>
  );
}

function PickPerson({ acc, onClose, onPick }: { acc: Acc; onClose: () => void; onPick: (id: string) => void }) {
  const [q, setQ] = useState(acc.pending);
  const [found, setFound] = useState<Ret<'personSearch'>>([]);
  const tm = useRef(0);
  useEffect(() => {
    clearTimeout(tm.current);
    tm.current = window.setTimeout(() => { if (q.trim().length >= 2) call('personSearch', { q: q.trim() }).then(setFound).catch(() => setFound([])); else setFound([]); }, 250);
  }, [q]);
  return (
    <Sheet title={t('ra.pick', { e: acc.email })} onClose={onClose}>
      <div class="stack">
        <Field label={t('ra.pick_q')} name="pick_q" value={q} onInput={setQ} autoFocus />
        <ul class="plain" id="ra-found">{found.map(p => <li><button type="button" class="linkrow" onClick={() => onPick(p.id)}>
          <b>{p.last_name} {p.first_name}</b> <span class="muted small">{p.birth_year ?? ''} {p.club ?? ''}</span></button></li>)}</ul>
      </div>
    </Sheet>
  );
}

function Coaches() {
  const [d, setD] = useState<Ret<'coachesList'> | null>(null);
  const [ans, setAns] = useState<Record<string, string>>({});
  const load = () => call('coachesList').then(setD).catch(toastErr);
  useEffect(() => { load(); }, []);
  if (!d) return null;
  const act = async (f: () => Promise<unknown>) => { try { await f(); toast(t('ra.done')); load(); } catch (e) { toastErr(e); } };
  const who = (c: L2) => <><b>{c.person || c.email}</b> <span class="small muted">{c.email}{c.person_club ? ' · ' + c.person_club : ''}</span></>;
  return (
    <section class="card stack" id="ra-coaches"><h2>{t('ra.coaches')}</h2>
      <p class="small muted">{t('ra.c_lead')}</p>
      {d.open.length > 0 && <><h3>{t('ra.c_open')}</h3>{d.open.map(c => <div class="stack" data-coach={c.email} style={{ borderBottom: '1px solid var(--line)', paddingBottom: '8px' }}>
        <div>{who(c)} → <b>{c.club}</b> <span class="small muted">{when(c.at)}</span></div>{c.note && <div class="small">„{c.note}“</div>}
        <div class="row wrap"><input class="inp grow" placeholder={t('ra.c_answer')} aria-label={t('ra.c_answer')} value={ans[c.id] ?? ''} onInput={e => setAns({ ...ans, [c.id]: (e.target as HTMLInputElement).value })} />
          <Button size="small" variant="primary" data-ok onClick={() => act(() => call('coachResolve', { id: c.id, ok: true, answer: ans[c.id] ?? '' }))}>{t('ra.ok')}</Button>
          <Button size="small" data-no onClick={() => act(() => call('coachResolve', { id: c.id, ok: false, answer: ans[c.id] ?? '' }))}>{t('ra.no')}</Button></div></div>)}</>}
      <h3>{t('ra.c_active')}</h3>
      {!d.active.length ? <p class="small muted">{t('ra.c_none')}</p> : <table class="table"><tbody>{d.active.map(c => <tr data-active={c.email}><td><b>{c.club}</b></td><td>{who(c)}</td>
        <td class="small muted">{when(c.resolved_at)}</td><td><Button size="small" variant="danger" onClick={async () => await ask(t('ra.c_revoke_q', { c: c.club, e: c.email }), { danger: true }) && act(() => call('coachRevoke', { id: c.id }))}>{t('ra.c_revoke')}</Button></td></tr>)}</tbody></table>}
      {d.done.length > 0 && <details class="small"><summary>{t('ra.c_done')} ({d.done.length})</summary><ul class="plain">{d.done.map(c => <li>{c.club} · {c.email} · {t('ra.st_' + c.status)}{c.answer ? ' – ' + c.answer : ''} <span class="muted">{when(c.resolved_at)}</span></li>)}</ul></details>}
    </section>
  );
}
type L2 = Ret<'coachesList'>['open'][number];

/** Odkazy pro kluby (Nastavení závodu → Odkazy pro kluby). */
export function ClubLinksCard({ raceId }: { raceId: string }) {
  const [d, setD] = useState<Ret<'clubLinks'> | null>(null);
  const [club, setClub] = useState('');
  const [made, setMade] = useState<Ret<'clubLinkCreate'> | null>(null);
  const load = () => call('clubLinks', { race_id: raceId }).then(setD).catch(toastErr);
  useEffect(() => { load(); }, [raceId]);
  if (!d) return null;
  const now = Date.now() / 1000;
  return (
    <section class="card stack" id="club-links"><h2>{t('ra.links')}</h2>
      <p class="small muted">{t('ra.l_lead')}</p>
      <div class="row wrap"><input class="inp grow" list="cl-clubs" placeholder={t('ra.l_club')} aria-label={t('ra.l_club')} value={club} onInput={e => setClub((e.target as HTMLInputElement).value)} id="cl-club" />
        <datalist id="cl-clubs">{d.clubs.map(c => <option value={c} />)}</datalist>
        <Button variant="primary" disabled={!club.trim()} id="cl-create" onClick={async () => { try { setMade(await call('clubLinkCreate', { race_id: raceId, club })); setClub(''); load(); } catch (e) { toastErr(e); } }}>{t('ra.l_create')}</Button></div>
      {made && <div class="banner good stack" id="cl-made"><span>{t('ra.l_new')} <b>{made.club}</b></span><code style={{ wordBreak: 'break-all' }} id="cl-url">{made.url}</code>
        <div><Button size="small" onClick={() => navigator.clipboard?.writeText(made.url).then(() => toast(t('ra.l_copied')))}>{t('ra.l_copy')}</Button></div></div>}
      {!d.links.length ? <p class="small muted">{t('ra.l_none')}</p> : <table class="table"><tbody>{d.links.map(l => <tr data-link={l.club}>
        <td><b>{l.club}</b><div class="small muted">{l.created_by} · {when(l.created_at)}</div></td>
        <td class="small">{l.revoked ? <span class="badge">{t('ra.l_revoked')}</span> : l.expires_at < now ? <span class="badge">{t('ra.l_expired')}</span> : t('ra.l_valid', { d: when(l.expires_at) })}
          <div class="muted">{l.used_at ? t('ra.l_used', { d: when(l.used_at) }) : t('ra.l_unused')}</div></td>
        <td>{l.valid && <Button size="small" variant="danger" onClick={async () => await ask(t('ra.l_revoke_q', { c: l.club }), { danger: true }) && call('clubLinkRevoke', { race_id: raceId, id: l.id }).then(load).catch(toastErr)}>{t('ra.l_revoke')}</Button>}</td></tr>)}</tbody></table>}
    </section>
  );
}

/** Nastavení e-mailů (Nastavení organizace). */
export function MailCard() {
  const [m, setM] = useState<Ret<'mailSettings'> | null>(null);
  const [f, setF] = useState({ transport: 'off', host: '', port: '587', secure: 'tls', user: '', from: '', from_name: '', pass: '' });
  const [clear, setClear] = useState(false);
  const [to, setTo] = useState('');
  const [busy, setBusy] = useState(false);
  const fill = (x: Ret<'mailSettings'>) => { setM(x); setF({ transport: x.transport, host: x.host, port: String(x.port), secure: x.secure, user: x.user, from: x.from, from_name: x.from_name, pass: '' }); setClear(false); };
  useEffect(() => { call('mailSettings').then(fill).catch(toastErr); }, []);
  if (!m) return null;
  const save = async (e: Event) => {
    e.preventDefault(); setBusy(true);
    try {
      fill(await call('mailSave', { transport: f.transport as 'off', host: f.host, port: Number(f.port) || 587, secure: f.secure as 'tls', user: f.user, from: f.from, from_name: f.from_name,
        ...(f.pass !== '' ? { pass: f.pass } : clear ? { pass: '' } : {}) }));
      toast(t('saved'));
    } catch (er) { toastErr(er); } finally { setBusy(false); }
  };
  const smtp = f.transport === 'smtp';
  return (
    <form class="card stack" onSubmit={save} id="mail-form">
      <h2>{t('ml.title')}</h2>
      <p class="muted small">{t('ml.lead')}</p>
      <p class={'banner ' + (m.ready ? 'good' : 'warn')} id="mail-state">{t(m.ready ? 'ml.ready' : 'ml.not_ready')}</p>
      <Select label={t('ml.transport')} name="transport" value={f.transport} onInput={v => setF({ ...f, transport: v })}
        options={(['off', 'smtp', 'mail', 'log'] as const).map(x => [x, t('ml.t_' + x)] as [string, string])} />
      {smtp && <>
        <Field label={t('ml.host')} name="host" value={f.host} onInput={v => setF({ ...f, host: v })} placeholder="smtp.seznam.cz" />
        <div class="grid2">
            <Select label={t('ml.secure')} name="secure" value={f.secure} onInput={v => setF({ ...f, secure: v, port: v === 'ssl' ? '465' : v === 'tls' ? '587' : f.port })}
              options={[['tls', t('ml.s_tls')], ['ssl', t('ml.s_ssl')], ['', t('ml.s_none')]]} />
            <Field label={t('ml.port')} name="port" type="number" value={f.port} onInput={v => setF({ ...f, port: v })} />
        </div>
        <div class="grid2">
          <Field label={t('ml.user')} name="user" value={f.user} onInput={v => setF({ ...f, user: v })} autoComplete="off" />
          <Field label={t('ml.pass')} name="pass" type="password" value={f.pass} onInput={v => setF({ ...f, pass: v })} autoComplete="new-password" hint={m.has_pass ? t('ml.pass_keep') : undefined} />
        </div>
        {m.has_pass && <label class="check small"><input type="checkbox" checked={clear} onChange={e => setClear((e.target as HTMLInputElement).checked)} /> {t('ml.pass_clear')}</label>}
      </>}
      {f.transport !== 'off' && <div class="grid2">
        <Field label={t('ml.from')} name="from" type="email" value={f.from} onInput={v => setF({ ...f, from: v })} hint={t('ml.from_hint')} />
        <Field label={t('ml.from_name')} name="from_name" value={f.from_name} onInput={v => setF({ ...f, from_name: v })} hint={t('ml.from_name_hint')} />
      </div>}
      <div><Button type="submit" variant="primary" busy={busy} id="mail-save">{t('save')}</Button></div>
      {m.ready && <div class="row wrap" id="mail-test"><input class="inp grow" type="email" placeholder={t('ml.test_to')} aria-label={t('ml.test_to')} value={to} onInput={e => setTo((e.target as HTMLInputElement).value)} />
        <Button disabled={!to} onClick={async () => { try { await call('mailTest', { to }); toast(t('ml.test_ok', { e: to })); } catch (er) { toastErr(er); } }}>{t('ml.test')}</Button></div>}
    </form>
  );
}
