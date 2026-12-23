import { signal } from '@preact/signals';
import { call, setCsrf, type Ret } from '../shared/api';
import { lang, setLang, t, type Lang } from '../shared/i18n';
import { applyOrg } from '../shared/ui';

export const status = signal<Ret<'status'> | null>(null);

/** Načte stav aplikace (instalace, přihlášení, organizace, údržba). */
export async function reload() {
  const s = await call('status');
  setCsrf(s.me.csrf);
  let stored: string | null = null;
  try { stored = localStorage.getItem('sup2-lang'); } catch { /* */ }
  if (s.me.user && s.me.user.lang !== lang.value && !stored) setLang(s.me.user.lang);
  if (s.org) applyOrg(s.org.color, s.org.accent);
  status.value = s;
}

export function LangSwitch() {
  return (
    <select class="langsw" aria-label={t('f.lang')} value={lang.value} onInput={e => setLang((e.target as HTMLSelectElement).value as Lang)}>
      <option value="cs">CZ</option><option value="en">EN</option>
    </select>
  );
}
