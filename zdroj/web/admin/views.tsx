import { setHomeNat } from '../shared/home';
import { loadState, NotifList, NotifSettings, type NState } from '../shared/notify';
import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { inkOn } from '../shared/color';
import { addTexts, lang, setLang, t, type Lang } from '../shared/i18n';
import { applyOrg, Button, Field, fieldErrors, Select, Sheet, toast, toastErr , ThemeSwitch } from '../shared/ui';
import { reload, status } from './store';
import { PageHead } from './shell';
import { MailCard } from './accounts';

const fmtTime = (s: number | null) => s ? new Date(s * 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') : t('users.never');

type User = Ret<'usersList'>[number];
const ROLES = ['admin', 'organizer', 'judge', 'coach'] as const;

export function UsersView() {
  const [list, setList] = useState<User[]>([]);
  const [edit, setEdit] = useState<Partial<User> | null>(null);
  const load = () => call('usersList').then(setList).catch(toastErr);
  useEffect(() => { load(); }, []);
  return (
    <div class="stack">
      <PageHead title={t('n.users')}><Button variant="primary" onClick={() => setEdit({ role: 'organizer', lang: 'cs', active: true })} id="user-add">{t('users.add')}</Button></PageHead>
      <div class="card tablewrap">
        <table class="table" id="users">
          <thead><tr><th>{t('f.name')}</th><th>{t('f.email')}</th><th>{t('f.role')}</th><th>{t('users.last')}</th></tr></thead>
          <tbody>{list.map(u => (
            <tr key={u.id}>
              <td><button class="btn link" onClick={() => setEdit(u)}>{u.name}</button>{!u.active && <span class="muted small"> · {t('users.off')}</span>}</td>
              <td>{u.email}</td><td>{t('role.' + u.role)}</td><td class="small muted">{fmtTime(u.last_login)}</td>
            </tr>))}
          </tbody>
        </table>
      </div>
      {edit && <UserSheet user={edit} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); load(); }} />}
    </div>
  );
}

function UserSheet({ user, onClose, onSaved }: { user: Partial<User>; onClose: () => void; onSaved: () => void }) {
  const [f, setF] = useState({ email: user.email ?? '', name: user.name ?? '', role: user.role ?? 'organizer', lang: user.lang ?? 'cs', active: user.active ?? true, password: '' });
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [inv, setInv] = useState<{ link: string; sent: boolean } | null>(null);   // 2.9.96: pozvánka e-mailem
  const invite = async () => {
    setBusy(true); setErrs({});
    try {
      const r = await call('userInvite', user.id ? { id: user.id } : { email: f.email, name: f.name, role: f.role, lang: f.lang });
      setInv({ link: r.link, sent: r.sent }); if (r.sent) toast(t('ui.sent', { e: r.user.email }));
    } catch (er) { setErrs(fieldErrors(er)); toastErr(er); } finally { setBusy(false); }
  };
  if (inv) return (
    <Sheet title={t('ui.title')} onClose={onSaved} actions={<Button variant="primary" onClick={onSaved}>{t('ui.done')}</Button>}>
      <div class="stack" id="user-invited">
        <p>{inv.sent ? t('ui.sent', { e: f.email || user.email || '' }) : t('ui.not_sent')}</p>
        <p class="small muted">{t('ui.link_hint')}</p>
        <div class="row"><input class="grow mono small" readOnly value={inv.link} id="invite-link" onFocus={e => (e.target as HTMLInputElement).select()} />
          <Button size="small" onClick={() => { navigator.clipboard?.writeText(inv.link).then(() => toast(t('rs.copied'))).catch(() => {}); }}>{t('rs.copy')}</Button></div>
      </div>
    </Sheet>);
  const save = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErrs({});
    try {
      await call('userSave', { ...(user.id ? { id: user.id } : {}), ...f, ...(f.password ? {} : { password: undefined }) } as never);
      toast(t('saved')); onSaved();
    } catch (er) { setErrs(fieldErrors(er)); toastErr(er); } finally { setBusy(false); }
  };
  return (
    <Sheet title={user.id ? t('users.edit') : t('users.add')} onClose={onClose}>
      <form class="stack" onSubmit={save} id="user-form">
        <Field label={t('f.name')} name="name" value={f.name} onInput={v => setF({ ...f, name: v })} error={errs.name} required />
        <Field label={t('f.email')} name="email" type="email" value={f.email} onInput={v => setF({ ...f, email: v })} error={errs.email} required />
        <Select label={t('f.role')} name="role" value={f.role} onInput={v => setF({ ...f, role: v as User['role'] })} options={ROLES.map(r => [r, t('role.' + r)])} />
        <Select label={t('f.lang')} name="lang" value={f.lang} onInput={v => setF({ ...f, lang: v as Lang })} options={[['cs', t('lang.cs')], ['en', t('lang.en')]]} />
        <Field label={user.id ? t('f.password_new') : t('f.password')} name="password" type="password" value={f.password} onInput={v => setF({ ...f, password: v })}
          error={errs.password} hint={user.id ? t('f.password_keep') : undefined} autoComplete="new-password" />
        <label class="check"><input type="checkbox" checked={f.active} onChange={e => setF({ ...f, active: (e.target as HTMLInputElement).checked })} /> {t('f.active')}</label>
        <p class="small muted" style={{ margin: 0 }}>{t('ui.hint')}</p>
        <div class="actions"><Button onClick={invite} busy={busy} id="user-invite">✉ {t('ui.btn')}</Button><span class="grow" /><Button onClick={onClose}>{t('cancel')}</Button><Button type="submit" variant="primary" busy={busy}>{t('save')}</Button></div>
      </form>
    </Sheet>
  );
}

addTexts({ 'ui.btn': 'Poslat pozvánku e-mailem', 'ui.hint': 'Pozvánka: uživatel dostane e-mailem odkaz a heslo si nastaví sám (heslo tu pak nevyplňujte). Odkaz platí 7 dní.',
  'ui.title': 'Pozvánka', 'ui.sent': 'Pozvánka odeslána na {e}.', 'ui.not_sent': 'E-maily nejsou nastavené (Nastavení → E-maily) – pozvánka se neodeslala. Pošlete uživateli odkaz sami.',
  'ui.link_hint': 'Odkaz pro nastavení hesla (platí 7 dní, jen jednou). Je to heslo k účtu – posílejte ho jen tomu, koho zvete.', 'ui.done': 'Hotovo' },
  { 'ui.btn': 'Send invitation by e-mail', 'ui.hint': 'Invitation: the user gets a link by e-mail and sets the password themselves (leave the password empty). The link is valid for 7 days.',
  'ui.title': 'Invitation', 'ui.sent': 'Invitation sent to {e}.', 'ui.not_sent': 'E-mail is not set up (Settings → E-mails) – the invitation was not sent. Send the link to the user yourself.',
  'ui.link_hint': 'Link to set the password (valid for 7 days, works once). It is a key to the account – send it only to the invited person.', 'ui.done': 'Done' });
addTexts({ 'f.home_nat': 'Výchozí státní příslušnost', 'f.home_nat_hint': 'Třípísmenný kód (CZE, SVK…). Platí pro závodníky bez zadaného státu (výsledky, redukované pořadí, soutěž klubů, startovné v €, nové osoby a kluby); u domácího státu se vlajka nezobrazuje. Prázdné = CZE.' },
  { 'f.home_nat': 'Default nationality', 'f.home_nat_hint': 'Three-letter code (CZE, SVK…). Used for competitors without a country (results, reduced ranking, club cup, fees in €, new persons and clubs); no flag is shown for the home country. Empty = CZE.' });
addTexts({ 'lg.title': 'Logo', 'lg.none': 'bez loga', 'lg.up': 'Nahrát logo', 'lg.del': 'Odebrat', 'lg.saved': 'Logo je nahrané.', 'lg.deleted': 'Logo je odebrané.',
  'lg.hint': 'PNG, JPG, WEBP, GIF nebo SVG do 1 MB; nejlépe průhledné pozadí. Zobrazí se v hlavičce administrace, na veřejných stránkách a na tabuli.' },
{ 'lg.title': 'Logo', 'lg.none': 'no logo', 'lg.up': 'Upload logo', 'lg.del': 'Remove', 'lg.saved': 'The logo has been uploaded.', 'lg.deleted': 'The logo has been removed.',
  'lg.hint': 'PNG, JPG, WEBP, GIF or SVG up to 1 MB; a transparent background works best. Shown in the admin header, on public pages and on the board.' });
export function OrgView() {
  const o = status.value!.org!;
  const [f, setF] = useState({ name: o.name, color: o.color, accent: o.accent, en: o.langs.includes('en'), nat: o.nat === 'CZE' ? '' : o.nat });
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (/^#[0-9a-f]{6}$/i.test(f.color)) applyOrg(f.color, f.accent); }, [f.color, f.accent]);
  useEffect(() => () => applyOrg(status.value!.org!.color, status.value!.org!.accent), []);
  const save = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErrs({});
    try { const r = await call('orgSave', { name: f.name, color: f.color, accent: f.accent, langs: f.en ? ['cs', 'en'] : ['cs'], nat: f.nat.trim().toUpperCase() }); setHomeNat(r.nat); await reload(); toast(t('saved')); }
    catch (er) { setErrs(fieldErrors(er)); toastErr(er); } finally { setBusy(false); }
  };
  return (
    <div class="stack narrow">
    <form class="stack" onSubmit={save} id="org-form">
      <PageHead title={t('nav.org')} />
      <Field label={t('f.org_name')} name="name" value={f.name} onInput={v => setF({ ...f, name: v })} error={errs.name} required />
      <label class="field"><span>{t('f.color')}</span>
        <span class="row"><input type="color" value={f.color} onInput={e => setF({ ...f, color: (e.target as HTMLInputElement).value })} aria-label={t('f.color')} />
          <span class="swatch" style={{ background: f.color, color: inkOn(f.color) }}>{f.name}</span></span>
        <small class="hint">{t('contrast', { ink: inkOn(f.color) === '#ffffff' ? t('ink.white') : t('ink.black') })}</small>
      </label>
      <label class="field"><span>{t('f.accent')}</span>
        <span class="row"><input type="color" name="accent" value={f.accent} onInput={e => setF({ ...f, accent: (e.target as HTMLInputElement).value })} aria-label={t('f.accent')} />
          <span class="swatch" style={{ background: f.accent, color: inkOn(f.accent) }}>{t('f.accent_demo')}</span></span>
        <small class="hint">{t('f.accent_hint')}</small>
      </label>
      <label class="check"><input type="checkbox" checked={f.en} onChange={e => setF({ ...f, en: (e.target as HTMLInputElement).checked })} /> {t('f.langs_en')}</label>
      <Field label={t('f.home_nat')} name="nat" value={f.nat} placeholder="CZE" maxLength={3} onInput={v => setF({ ...f, nat: v.toUpperCase() })} error={errs.nat} hint={t('f.home_nat_hint')} />
      <div><Button type="submit" variant="primary" busy={busy}>{t('save')}</Button></div>
    </form>
    <LogoCard />
    <MailCard />
    </div>
  );
}

/** 2.9.12: logo organizace (jako 0.21) – v hlavičce administrace, na tabuli a na veřejných stránkách. */
function LogoCard() {
  const o = status.value!.org!;
  const [busy, setBusy] = useState(false);
  const up = (file?: File) => {
    if (!file) return;
    const r = new FileReader();
    r.onload = async () => { setBusy(true); try { await call('orgLogo', { data: String(r.result) }); await reload(); toast(t('lg.saved')); } catch (e) { toastErr(e); } finally { setBusy(false); } };
    r.readAsDataURL(file);
  };
  const del = async () => { setBusy(true); try { await call('orgLogoDelete'); await reload(); toast(t('lg.deleted')); } catch (e) { toastErr(e); } finally { setBusy(false); } };
  return <section class="card stack" id="org-logo">
    <h2>{t('lg.title')}</h2>
    <div class="row"><span class="logo-box" style={{ background: o.color, color: inkOn(o.color) }}>{o.logo ? <img src={o.logo} alt="logo" id="lg-img" /> : <span class="small">{t('lg.none')}</span>}</span>
      <label class="btn small">{t('lg.up')}<input type="file" id="lg-file" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml" hidden onChange={e => up((e.target as HTMLInputElement).files?.[0])} /></label>
      {o.logo && <Button size="small" busy={busy} onClick={del} id="lg-del">{t('lg.del')}</Button>}</div>
    <small class="hint">{t('lg.hint')}</small>
  </section>;
}

/** Můj účet → Upozornění (2.9.6): nastavení a seznam (jako zvoneček). */
function MeNotif() {
  const [st, setSt] = useState<NState | null>(null);
  useEffect(() => { loadState('user').then(setSt).catch(toastErr); }, []);
  if (!st) return null;
  return <><NotifSettings owner="user" st={st} onState={setSt} /><section class="card stack" id="me-notifs"><NotifList owner="user" st={st} onState={setSt} /></section></>;
}

export function MeView() {
  const u = status.value!.me.user!;
  const [f, setF] = useState({ name: u.name, lang: u.lang as Lang });
  const [pw, setPw] = useState({ old: '', new: '' });
  const [errs, setErrs] = useState<Record<string, string>>({});
  const save = async (e: Event) => {
    e.preventDefault();
    try { await call('meSave', f); setLang(f.lang); await reload(); toast(t('saved')); } catch (er) { toastErr(er); }
  };
  const savePw = async (e: Event) => {
    e.preventDefault(); setErrs({});
    try { await call('passwordChange', pw); setPw({ old: '', new: '' }); toast(t('me.pw_done')); }
    catch (er) { setErrs(fieldErrors(er)); toastErr(er); }
  };
  return (
    <div class="stack narrow">
      <PageHead title={t('nav.me')} />
      <MeNotif />
      <div class="card stack" id="me-theme"><b>{t('me.theme')}</b><div><ThemeSwitch lang={lang.value} /></div><small class="muted">{t('me.theme_hint')}</small></div>
      <form class="card stack" onSubmit={save} id="me-form">
        <p class="muted small">{u.email} · {t('role.' + u.role)}</p>
        <Field label={t('f.name')} name="name" value={f.name} onInput={v => setF({ ...f, name: v })} required />
        <Select label={t('f.lang')} name="lang" value={f.lang} onInput={v => setF({ ...f, lang: v as Lang })} options={[['cs', t('lang.cs')], ['en', t('lang.en')]]} />
        <div><Button type="submit" variant="primary">{t('save')}</Button></div>
      </form>
      <form class="card stack" onSubmit={savePw} id="pw-form">
        <h2>{t('me.pw')}</h2>
        <Field label={t('f.password_old')} name="old" type="password" value={pw.old} onInput={v => setPw({ ...pw, old: v })} error={errs.old} autoComplete="current-password" />
        <Field label={t('f.password_new')} name="new" type="password" value={pw.new} onInput={v => setPw({ ...pw, new: v })} error={errs.new} autoComplete="new-password" />
        <div><Button type="submit">{t('save')}</Button></div>
      </form>
    </div>
  );
}

