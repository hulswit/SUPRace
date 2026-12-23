import { signal } from '@preact/signals';

export type Lang = 'cs' | 'en';

const stored = (() => { try { return localStorage.getItem('sup2-lang'); } catch { return null; } })();
export const lang = signal<Lang>(stored === 'en' ? 'en' : 'cs');

export function setLang(l: Lang) {
  lang.value = l;
  document.documentElement.lang = l;
  try { localStorage.setItem('sup2-lang', l); } catch { /* soukromý režim */ }
}

type Dict = Record<string, string>;
const dicts: Record<Lang, Dict> = { cs: {}, en: {} };

/** Přidá texty (každá část aplikace má svůj slovník). */
export function addTexts(cs: Dict, en: Dict) { Object.assign(dicts.cs, cs); Object.assign(dicts.en, en); }

/** Text podle klíče; {x} se nahradí parametry. Chybí-li anglicky, použije se česky. */
export function t(key: string, p: Record<string, string | number> = {}): string {
  let s = dicts[lang.value][key] ?? dicts.cs[key] ?? key;
  for (const k in p) s = s.split(`{${k}}`).join(String(p[k]));
  return s;
}
