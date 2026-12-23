// Hlavička veřejných stránek (2.8.0, jako 0.21): pruh v barvě organizace, jazyk a motiv, záložky.
import type { ComponentChildren } from 'preact';
import { useEffect, useState } from 'preact/hooks';
import { call } from '../shared/api';
import { addTexts, lang, setLang, t, type Lang as L } from '../shared/i18n';
import { setTheme, theme, type Theme } from '../shared/ui';

export function Lang() { return <span class="row nowrap"><LangSel /><ThemeBtn /></span>; }
function LangSel() {
  return <select class="langsw" value={lang.value} aria-label="Jazyk / Language" onInput={e => setLang((e.target as HTMLSelectElement).value as L)}>
    <option value="cs">CZ</option><option value="en">EN</option></select>;
}
/** Motiv jako 0.21: klepnutí přepíná Auto → Světlý → Tmavý. */
function ThemeBtn() {
  const nx: Record<Theme, Theme> = { auto: 'light', light: 'dark', dark: 'auto' };
  const ic: Record<Theme, string> = { auto: 'M12 3a9 9 0 1 0 0 18zM12 3a9 9 0 0 1 0 18', light: 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4', dark: 'M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z' };
  const tl = { auto: t('p.th_auto'), light: t('p.th_light'), dark: t('p.th_dark') }[theme.value];
  return <button type="button" class="thbtn" id="theme-btn" title={tl} aria-label={tl} onClick={() => setTheme(nx[theme.value])}><svg width="16" height="16" viewBox="0 0 24 24" fill={theme.value === 'auto' ? 'currentColor' : 'none'} stroke="currentColor" stroke-width="2" aria-hidden="true"><path d={ic[theme.value]} /></svg></button>;
}

/** Hlavička veřejných stránek jako 0.21: černý pruh s názvem organizace, jazykem a motivem, pod ním záložky. */
const bootO = (JSON.parse(document.getElementById('boot')?.textContent || '{}') as { org?: { name: string; logo?: string } }).org;
const bootOrg = bootO?.name ?? '';
const bootLogo = bootO?.logo ?? '';
export function PubTop({ org, children }: { org?: string; children?: ComponentChildren }) {
  org = org || bootOrg;
  return <header class="ptop"><div class="pbar"><a class="porg" href="./">{bootLogo && <img class="plogo" src={bootLogo} alt="" />}{org} <i>))</i></a><span class="grow" /><AcctLink /><Lang /></div>{children}</header>;
}

addTexts({ 'ac.link': 'Účet závodníka', 'ac.signin': 'Přihlásit' }, { 'ac.link': 'Athlete account', 'ac.signin': 'Sign in' });

/** 2.9.1: odkaz na účet závodníka v hlavičce (jméno přihlášeného, jinak „Přihlásit“) – jako 0.21. */
let mePromise: ReturnType<typeof loadMe> | null = null;
function loadMe() { return call('racerMe', {}).catch(() => null); }
export function AcctLink() {
  const [me, setMe] = useState<{ logged: boolean; name: string; email: string } | null>(null);
  const isAcct = location.pathname.endsWith('ucet.php');
  useEffect(() => { if (isAcct) return; (mePromise ??= loadMe()).then(setMe); }, []);
  if (isAcct) return null;
  return <a class="pacct" id="acct-link" href="ucet.php" title={t('ac.link')}>
    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4.4 3.6-8 8-8s8 3.6 8 8" /></svg>
    <span class="hide-s">{me?.logged ? (me.name || me.email) : t('ac.signin')}</span></a>;
}

