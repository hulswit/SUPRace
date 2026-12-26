import { useEffect, useState } from 'preact/hooks';
import { call } from '../shared/api';
import { lang, t } from '../shared/i18n';
import { Button, Field, fieldErrors, Select, toastErr } from '../shared/ui';
import { LangSwitch, reload } from './store';
import { LocalInstall } from './offline';
import { addTexts } from '../shared/i18n';

addTexts({ 'inv.title': 'Nastavení hesla', 'inv.lead': 'Dobrý den, {n}, nastavte si heslo do administrace (aspoň 10 znaků).', 'inv.again': 'Heslo znovu', 'inv.go': 'Nastavit heslo a přihlásit',
  'inv.mismatch': 'Hesla se neshodují.', 'inv.to_login': 'Na přihlášení' },
  { 'inv.title': 'Set your password', 'inv.lead': 'Hello {n}, set your administration password (at least 10 characters).', 'inv.again': 'Password again', 'inv.go': 'Set password and sign in',
  'inv.mismatch': 'The passwords do not match.', 'inv.to_login': 'To sign in' });

export function InstallView() {
  const [f, setF] = useState({ org_name: '', name: '', email: '', password: '' });
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [local, setLocal] = useState(false);
  const set = (k: keyof typeof f) => (v: string) => setF({ ...f, [k]: v });
  const submit = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErrs({});
    try { await call('install', { ...f, lang: lang.value }); await reload(); }
    catch (er) { setErrs(fieldErrors(er)); toastErr(er); }
    finally { setBusy(false); }
  };
  if (local) return <div class="center"><LocalInstall onBack={() => setLocal(false)} /></div>;
  return (
    <div class="center">
      <form class="card stack authcard" onSubmit={submit} id="install">
        <div class="row"><h1 class="grow">{t('install.title')}</h1><LangSwitch /></div>
        <p class="muted">{t('install.lead')}</p>
        <Field label={t('f.org_name')} name="org_name" value={f.org_name} onInput={set('org_name')} error={errs.org_name} required autoFocus />
        <Field label={t('f.name')} name="name" value={f.name} onInput={set('name')} error={errs.name} required autoComplete="name" />
        <Field label={t('f.email')} name="email" type="email" value={f.email} onInput={set('email')} error={errs.email} required autoComplete="email" />
        <Field label={t('f.password')} name="password" type="password" value={f.password} onInput={set('password')} error={errs.password} required autoComplete="new-password" />
        <Button type="submit" variant="primary" busy={busy}>{t('install.go')}</Button>
        <Button variant="link" onClick={() => setLocal(true)} id="install-local">💻 {t('loc.install_link')}</Button>
      </form>
    </div>
  );
}

export function LoginView() {
  const [mode, setMode] = useState<'acct' | 'pin'>(() => location.hash.startsWith('#pin') ? 'pin' : 'acct');
  const [f, setF] = useState({ email: '', password: '' });
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const submit = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErr('');
    try { await call('login', f); await reload(); }
    catch (er) { setErr(er instanceof Error ? er.message : String(er)); }
    finally { setBusy(false); }
  };
  const seg = <div class="seg" role="tablist" id="login-mode">{(['acct', 'pin'] as const).map(m => <button type="button" role="tab" class={mode === m ? 'on' : ''} aria-selected={mode === m} data-lm={m}
    onClick={() => { setMode(m); setErr(''); }}>{t(m === 'acct' ? 'login.acct' : 'login.pin')}</button>)}</div>;
  if (mode === 'pin') return <PinLogin seg={seg} />;
  return (
    <div class="center">
      <form class="card stack authcard" onSubmit={submit} id="login">
        <div class="row"><h1 class="grow">{t('login.title')}</h1><LangSwitch /></div>
        {seg}
        <Field label={t('f.email')} name="email" type="email" value={f.email} onInput={v => setF({ ...f, email: v })} required autoComplete="username" autoFocus />
        <Field label={t('f.password')} name="password" type="password" value={f.password} onInput={v => setF({ ...f, password: v })} required autoComplete="current-password" />
        {err && <div class="banner bad" role="alert">{err}</div>}
        <Button type="submit" variant="primary" busy={busy}>{t('login.go')}</Button>
      </form>
    </div>
  );
}

/** 2.9.46 (jako 0.21): přihlášení PINem správy závodu – administrace jen jednoho závodu. */
function PinLogin({ seg }: { seg: preact.ComponentChildren }) {
  const [races, setRaces] = useState<{ slug: string; name: string }[] | null>(null);
  const [slug, setSlug] = useState('');
  const [pin, setPin] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  useEffect(() => {
    call('pinRaces', { manage: true }).then(r => {
      setRaces(r);
      const want = decodeURIComponent(location.hash.split('/')[1] ?? '');
      setSlug(r.some(x => x.slug === want) ? want : r.length === 1 ? r[0].slug : '');
    }).catch(toastErr);
  }, []);
  const submit = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErr('');
    try { await call('loginPin', { slug, pin: pin.trim(), manage: true }); location.hash = ''; await reload(); }
    catch (er) { setErr(er instanceof Error ? er.message : String(er)); }
    finally { setBusy(false); }
  };
  return (
    <div class="center">
      <form class="card stack authcard" onSubmit={submit} id="login-pin">
        <div class="row"><h1 class="grow">{t('login.title')}</h1><LangSwitch /></div>
        {seg}
        <p class="small muted" style={{ margin: 0 }}>{t('login.pin_lead')}</p>
        {races && !races.length ? <div class="banner warn">{t('login.pin_none')}</div> : <>
          <Select label={t('login.pin_race')} name="race" value={slug} onInput={setSlug} options={[['', '—'], ...(races ?? []).map(r => [r.slug, r.name] as [string, string])]} />
          <Field label="PIN" name="pin" type="password" inputMode="numeric" value={pin} onInput={setPin} required autoComplete="off" />
          {err && <div class="banner bad" role="alert">{err}</div>}
          <Button type="submit" variant="primary" busy={busy} disabled={!slug || pin.trim().length < 4}>{t('login.go')}</Button></>}
      </form>
    </div>
  );
}

/** 2.9.96: pozvánka e-mailem – nastavení hesla z odkazu (#pozvanka/<token>) a přihlášení. */
export function InviteView({ token }: { token: string }) {
  const [who, setWho] = useState<{ email: string; name: string } | null>(null);
  const [bad, setBad] = useState('');
  const [pw, setPw] = useState('');
  const [pw2, setPw2] = useState('');
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  useEffect(() => { call('inviteCheck', { token }).then(setWho).catch(e => setBad(e instanceof Error ? e.message : String(e))); }, [token]);
  const submit = async (e: Event) => {
    e.preventDefault(); setErrs({});
    if (pw !== pw2) { setErrs({ password2: t('inv.mismatch') }); return; }
    setBusy(true);
    try { await call('inviteAccept', { token, password: pw }); location.replace('#'); await reload(); }
    catch (er) { setErrs(fieldErrors(er)); toastErr(er); } finally { setBusy(false); }
  };
  return (
    <div class="center">
      <form class="card stack authcard" onSubmit={submit} id="invite">
        <div class="row"><h1 class="grow">{t('inv.title')}</h1><LangSwitch /></div>
        {bad ? <><div class="banner bad" role="alert">{bad}</div><Button onClick={() => { location.replace('#'); location.reload(); }}>{t('inv.to_login')}</Button></>
          : who && <>
            <p>{t('inv.lead', { n: who.name })}<br /><span class="muted small">{t('f.email')}: <b>{who.email}</b></span></p>
            <Field label={t('f.password')} name="password" type="password" value={pw} onInput={setPw} error={errs.password} required autoComplete="new-password" autoFocus />
            <Field label={t('inv.again')} name="password2" type="password" value={pw2} onInput={setPw2} error={errs.password2} required autoComplete="new-password" />
            <Button type="submit" variant="primary" busy={busy}>{t('inv.go')}</Button>
          </>}
      </form>
    </div>
  );
}
