import { signal } from '@preact/signals';
import type { ButtonHTMLAttributes, ComponentChildren, HTMLAttributes, InputHTMLAttributes } from 'preact';
import { render } from 'preact';
import { useEffect, useLayoutEffect, useRef } from 'preact/hooks';
import { addTexts, t } from '../i18n';
import { ApiError } from '../api';
import { inkOn } from '../color';

/* ---------- Button ---------- */
type BtnProps = Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'type' | 'size'> & {
  variant?: 'primary' | 'danger' | 'link' | 'default'; size?: 'small' | 'big'; busy?: boolean; type?: 'button' | 'submit'; disabled?: boolean;
};
export function Button({ variant = 'default', size, busy, class: cls, type = 'button', disabled, children, ...rest }: BtnProps) {
  const c = ['btn', variant !== 'default' && variant, size, cls].filter(Boolean).join(' ');
  return <button type={type} class={c} disabled={disabled || busy} aria-busy={busy || undefined} {...rest}>{children}</button>;
}

/* ---------- Field ---------- */
type FieldProps = {
  label: string; name: string; value: string; onInput: (v: string) => void; error?: string; hint?: string;
  type?: 'text' | 'email' | 'password' | 'number' | 'tel' | 'search' | 'date' | 'datetime-local' | 'url'; required?: boolean; autoComplete?: string; inputMode?: HTMLAttributes['inputMode']; maxLength?: number; autoFocus?: boolean; list?: string; placeholder?: string; disabled?: boolean; readOnly?: boolean;
};
export function Field({ label, name, value, onInput, error, hint, type = 'text', ...rest }: FieldProps) {
  const id = 'f-' + name;
  return (
    <label class={'field' + (error ? ' bad' : '')} for={id}>
      <span>{label}</span>
      {/* typy <input> v Preactu 11 rozlišují podle type – atributy se skládají jako objekt */}
      <input {...({ id, name, type, value, 'aria-invalid': error ? true : undefined, 'aria-describedby': error ? id + '-e' : undefined,
        onInput: (e: Event) => onInput((e.target as HTMLInputElement).value), ...rest } as unknown as InputHTMLAttributes<HTMLInputElement>)} />
      {hint && !error && <small class="hint">{hint}</small>}
      {error && <small class="err" id={id + '-e'}>{error}</small>}
    </label>
  );
}

type SelectProps = { label: string; name: string; value: string; onInput: (v: string) => void; options: [string, string][]; error?: string; disabled?: boolean };
export function Select({ label, name, value, onInput, options, error, disabled }: SelectProps) {
  return (
    <label class={'field' + (error ? ' bad' : '')} for={'f-' + name}>
      <span>{label}</span>
      <select id={'f-' + name} name={name} value={value} disabled={disabled} onInput={e => onInput((e.target as HTMLSelectElement).value)}>
        {options.map(([v, l]) => <option value={v}>{l}</option>)}
      </select>
      {error && <small class="err">{error}</small>}
    </label>
  );
}

/* ---------- Check, TextArea, Tabs, Badge ---------- */
export function Check({ label, checked, onChange, name }: { label: string; checked: boolean; onChange: (v: boolean) => void; name?: string }) {
  return <label class="check"><input type="checkbox" name={name} checked={checked} onChange={e => onChange((e.target as HTMLInputElement).checked)} /> {label}</label>;
}

export function TextArea({ label, name, value, onInput, rows = 3, hint }: { label: string; name: string; value: string; onInput: (v: string) => void; rows?: number; hint?: string }) {
  return (
    <label class="field" for={'f-' + name}>
      <span>{label}</span>
      <textarea id={'f-' + name} name={name} rows={rows} value={value} onInput={e => onInput((e.target as HTMLTextAreaElement).value)} />
      {hint && <small class="hint">{hint}</small>}
    </label>
  );
}

export function Tabs({ tabs, value, onChange }: { tabs: [string, string][]; value: string; onChange: (v: string) => void }) {
  return (
    <div class="tabs" role="tablist">
      {tabs.map(([k, l]) => <button type="button" role="tab" aria-selected={k === value} class={k === value ? 'on' : ''} onClick={() => onChange(k)} data-tab={k}>{l}</button>)}
    </div>
  );
}

export function Badge({ kind = '', children }: { kind?: string; children: ComponentChildren }) {
  return <span class={'badge ' + kind}>{children}</span>;
}

/** Startovní číslo v barvě sady čísel (text dopočtený podle kontrastu). */
export function Bib({ n, color }: { n: number | null; color?: string | null }) {
  const bg = color || '#dddddd';
  return <span class="bib" style={{ background: bg, color: inkOn(bg) }}>{n ?? '–'}</span>;
}

/* ---------- Toast: dole, malé, 3 s (chyba 5 s), klepnutím zmizí, volitelně tlačítko (VRÁTIT) ---------- */
type ToastItem = { id: number; msg: string; err: boolean; action?: { label: string; run: () => void } };
const toasts = signal<ToastItem[]>([]);
let toastSeq = 0;
export function toast(msg: string, opts: { err?: boolean; action?: { label: string; run: () => void } } = {}) {
  const id = ++toastSeq;
  // nové upozornění nahradí předchozí (časomíra: poslední dojezd je důležitější)
  toasts.value = [{ id, msg, err: !!opts.err, action: opts.action }];
  setTimeout(() => { toasts.value = toasts.value.filter(x => x.id !== id); }, opts.err ? 5000 : 3000);
}
export const toastErr = (e: unknown) => toast(e instanceof Error ? e.message : String(e), { err: true });
export function Toaster() {
  const close = (id: number) => { toasts.value = toasts.value.filter(x => x.id !== id); };
  return (
    <div class="toasts" role="status" aria-live="polite">
      {toasts.value.map(x => (
        <div key={x.id} class={'toast' + (x.err ? ' err' : '')} onClick={() => close(x.id)} data-testid="toast">
          <span>{x.msg}</span>
          {x.action && <button class="btn" onClick={e => { e.stopPropagation(); close(x.id); x.action!.run(); }}>{x.action.label}</button>}
        </div>
      ))}
    </div>
  );
}

/* ---------- Sheet (dialog) ---------- */
export function Sheet({ title, onClose, children, actions, wide }: { title: string; onClose: () => void; children: ComponentChildren; actions?: ComponentChildren; wide?: boolean }) {
  const ref = useRef<HTMLDivElement>(null);
  // 2.9.64: Esc se připojí hned po vykreslení (useLayoutEffect) – Esc stisknutý hned po otevření se neztratí; vždy aktuální onClose
  const closeRef = useRef(onClose); closeRef.current = onClose;
  useLayoutEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') closeRef.current(); };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, []);
  useEffect(() => {
    const prev = document.activeElement as HTMLElement | null;
    const first = ref.current?.querySelector<HTMLElement>('input, select, textarea, button');
    first?.focus();
    return () => { prev?.focus(); };
  }, []);
  return (
    <div class="overlay" onClick={e => { if (e.target === e.currentTarget) onClose(); }}>
      <div class={'sheet' + (wide ? ' wide' : '')} role="dialog" aria-modal="true" aria-label={title} ref={ref}>
        <h2>{title}</h2>
        {children}
        {actions && <div class="actions">{actions}</div>}
      </div>
    </div>
  );
}

/* ---------- 2.9.51: potvrzení a upozornění v designu aplikace (místo systémového confirm / alert) ---------- */
addTexts({ 'ask.ok': 'Potvrdit', 'ask.cancel': 'Zrušit', 'ask.close': 'OK', 'ask.title': 'Potvrzení', 'ask.note': 'Upozornění' },
  { 'ask.ok': 'Confirm', 'ask.cancel': 'Cancel', 'ask.close': 'OK', 'ask.title': 'Confirm', 'ask.note': 'Notice' });
type AskOpts = { title?: string; ok?: string; cancel?: string; danger?: boolean; alert?: boolean };
function AskDlg({ msg, o, done }: { msg: string; o: AskOpts; done: (v: boolean) => void }) {
  const ok = useRef<HTMLButtonElement>(null);
  useEffect(() => {
    const prev = document.activeElement as HTMLElement | null;
    ok.current?.focus();
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(false); } };
    document.addEventListener('keydown', onKey, true);
    return () => { document.removeEventListener('keydown', onKey, true); prev?.focus(); };
  }, []);
  const title = o.title ?? (o.alert ? t('ask.note') : t('ask.title'));
  return (
    <div class="overlay askdlg" onClick={e => { if (e.target === e.currentTarget) done(false); }}>
      <div class="sheet" role={o.alert ? 'alertdialog' : 'dialog'} aria-modal="true" aria-label={title} id="ask">
        <h2>{title}</h2>
        <p class="askmsg">{msg}</p>
        <div class="actions">
          {!o.alert && <Button onClick={() => done(false)} id="ask-no">{o.cancel ?? t('ask.cancel')}</Button>}
          <button type="button" ref={ok} class={'btn ' + (o.danger ? 'danger' : 'primary')} id="ask-ok" onClick={() => done(true)}>{o.ok ?? (o.alert ? t('ask.close') : t('ask.ok'))}</button>
        </div>
      </div>
    </div>
  );
}
/** Potvrzení v designu aplikace: true = Potvrdit, false = Zrušit / Esc / klepnutí mimo. */
export function ask(msg: string, o: AskOpts = {}): Promise<boolean> {
  return new Promise(res => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    let closed = false;
    const done = (v: boolean) => { if (closed) return; closed = true; render(null, host); host.remove(); res(v); };
    render(<AskDlg msg={msg} o={o} done={done} />, host);
  });
}
/** Upozornění v designu aplikace (jedno tlačítko OK). */
export const notice = (msg: string, o: Omit<AskOpts, 'alert' | 'cancel'> = {}): Promise<void> => ask(msg, { ...o, alert: true }).then(() => undefined);

/* ---------- formuláře: chyby u polí z ApiError ---------- */
export function fieldErrors(e: unknown): Record<string, string> {
  return e instanceof ApiError ? e.fields : {};
}

/* ---------- barva organizace ---------- */
export function applyOrg(color: string, accent?: string) {
  const r = document.documentElement.style;
  r.setProperty('--brand', color);
  r.setProperty('--brand-ink', inkOn(color));
  if (accent && /^#[0-9a-f]{6}$/i.test(accent)) { r.setProperty('--hl', accent); r.setProperty('--hl-ink', inkOn(accent)); }
  document.querySelector('meta[name=theme-color]')?.setAttribute('content', color);
}

/* ---------- motiv (2.8.0, jako 0.21): podle systému, nebo ručně světlý / tmavý; volba se ukládá v zařízení ---------- */
export type Theme = 'auto' | 'light' | 'dark';
const THEME_KEY = 'sup2-theme';
function readTheme(): Theme { try { const v = localStorage.getItem(THEME_KEY); return v === 'light' || v === 'dark' ? v : 'auto'; } catch { return 'auto'; } }
export const theme = signal<Theme>(readTheme());
export function applyTheme(v: Theme = theme.value) {
  const c = document.documentElement.classList;
  c.toggle('theme-light', v === 'light'); c.toggle('theme-dark', v === 'dark');
}
export function setTheme(v: Theme) {
  theme.value = v;
  try { if (v === 'auto') localStorage.removeItem(THEME_KEY); else localStorage.setItem(THEME_KEY, v); } catch { /* soukromé okno */ }
  document.cookie = `${THEME_KEY}=${v === 'auto' ? '' : v}; path=/; max-age=${v === 'auto' ? 0 : 31536000}; SameSite=Lax`;
  applyTheme(v);
}
applyTheme();
const THEME_TXT: Record<string, [string, string, string]> = { cs: ['Auto', 'Světlý', 'Tmavý'], en: ['Auto', 'Light', 'Dark'] };
/** Přepínač motivu Auto / Světlý / Tmavý. */
export function ThemeSwitch({ lang = 'cs' }: { lang?: string }) {
  const tx = THEME_TXT[lang] ?? THEME_TXT.cs;
  return (
    <span class="themesw" role="group" aria-label={lang === 'en' ? 'Theme' : 'Motiv'} id="theme-sw">
      {(['auto', 'light', 'dark'] as Theme[]).map((v, i) => <button type="button" class={theme.value === v ? 'on' : ''} aria-pressed={theme.value === v} data-theme={v} onClick={() => setTheme(v)}>{tx[i]}</button>)}
    </span>
  );
}
/* barvy organizace z HTML stránky hned při načtení (bez čekání na data) */
try {
  const b = JSON.parse(document.getElementById('boot')?.textContent || '{}') as { org?: { color?: string; accent?: string } };
  if (b.org?.color) applyOrg(b.org.color, b.org.accent);
} catch { /* bez boot */ }
