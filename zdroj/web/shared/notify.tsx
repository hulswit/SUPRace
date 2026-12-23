import { useEffect, useRef, useState } from 'preact/hooks';
import { call, type Ret } from './api';
import { addTexts, lang, t } from './i18n';
import { Badge, Button, toast, toastErr } from './ui';
import './notify.css';

/**
 * Upozornění (2.9.6, jako 0.21 push.js): Web Push v prohlížeči (service worker sw.js – sdílený s časomírou), přihlášení / odhlášení zařízení,
 * „je toto zařízení přihlášené“ (otisk adresy SHA-256 = devices[].ep ze serveru), seznam upozornění (zvoneček) a karta nastavení.
 * Stejné pro administraci (notif*) i účet závodníka (racerNotif*).
 */
addTexts({
  'nt.title': 'Upozornění', 'nt.lead': 'Upozornění přijdou do telefonu nebo počítače i se zavřenou stránkou. Všechny najdete také v seznamu.',
  'nt.on': 'Zapnuto na tomto zařízení', 'nt.off': 'Na tomto zařízení vypnuto', 'nt.turn_on': 'Zapnout na tomto zařízení', 'nt.turn_off': 'Vypnout', 'nt.test': 'Poslat zkušební',
  'nt.ios': 'Na iPhonu a iPadu fungují upozornění jen ze stránky přidané na plochu: v Safari klepněte na Sdílet → Přidat na plochu a otevřete ji z ikony.',
  'nt.denied': 'Upozornění jsou pro tento web v prohlížeči zakázaná – povolte je v nastavení webu (ikona zámku v adresním řádku).',
  'nt.no_vapid': 'Server upozornění zatím nepodporuje (chybí OpenSSL).', 'nt.what': 'Co mi posílat', 'nt.devices': 'Zařízení s upozorněními', 'nt.this': 'toto zařízení',
  'nt.since': 'od {d}', 'nt.last_ok': 'naposledy doručeno {a}', 'nt.remove': 'Odebrat', 'nt.saved': 'Uloženo.', 'nt.turned_on': 'Upozornění na tomto zařízení zapnuta.',
  'nt.turned_off': 'Upozornění na tomto zařízení vypnuta.', 'nt.test_ok': 'Zkušební upozornění odesláno – mělo by se objevit za pár sekund.', 'nt.test_fail': 'Odeslání se nepodařilo: {e}',
  'nt.unsupported': 'Tento prohlížeč upozornění neumí.', 'nt.ios_first': 'Na iPhonu / iPadu nejdřív přidejte stránku na plochu (Sdílet → Přidat na plochu) a otevřete ji odtamtud.',
  'nt.blocked': 'Upozornění jsou pro tento web v nastavení prohlížeče zakázaná – povolte je u zámku v adresním řádku.', 'nt.server': 'Server upozornění nepodporuje.',
  'nt.empty': 'Zatím žádná upozornění.', 'nt.read_all': 'Označit vše jako přečtené', 'nt.del_read': 'Smazat přečtené', 'nt.del_all': 'Smazat vše', 'nt.del_sure': 'Opravdu smazat vše?',
  'nt.del': 'Smazat', 'nt.now': 'právě teď', 'nt.min': '{n} min', 'nt.hour': '{n} h', 'nt.settings': 'Nastavení upozornění', 'nt.bell': 'Upozornění ({n} nepřečtených)',
}, {
  'nt.title': 'Notifications', 'nt.lead': 'Notifications reach your phone or computer even with the page closed. You will also find them all in the list.',
  'nt.on': 'On for this device', 'nt.off': 'Off for this device', 'nt.turn_on': 'Turn on for this device', 'nt.turn_off': 'Turn off', 'nt.test': 'Send a test',
  'nt.ios': 'On iPhone and iPad, notifications only work from a page added to the Home Screen: in Safari tap Share → Add to Home Screen and open it from the icon.',
  'nt.denied': 'Notifications are blocked for this site – allow them in the site settings (lock icon in the address bar).',
  'nt.no_vapid': 'The server does not support notifications yet.', 'nt.what': 'What to send me', 'nt.devices': 'Devices with notifications', 'nt.this': 'this device',
  'nt.since': 'since {d}', 'nt.last_ok': 'last delivered {a}', 'nt.remove': 'Remove', 'nt.saved': 'Saved.', 'nt.turned_on': 'Notifications turned on for this device.',
  'nt.turned_off': 'Notifications turned off for this device.', 'nt.test_ok': 'Test notification sent – it should appear in a few seconds.', 'nt.test_fail': 'Sending failed: {e}',
  'nt.unsupported': 'This browser does not support notifications.', 'nt.ios_first': 'On iPhone / iPad, first add this page to the Home Screen (Share → Add to Home Screen) and open it from there.',
  'nt.blocked': 'Notifications are blocked in the browser settings for this site.', 'nt.server': 'The server does not support notifications.',
  'nt.empty': 'No notifications yet.', 'nt.read_all': 'Mark all as read', 'nt.del_read': 'Delete read', 'nt.del_all': 'Delete all', 'nt.del_sure': 'Really delete all?',
  'nt.del': 'Delete', 'nt.now': 'just now', 'nt.min': '{n} min ago', 'nt.hour': '{n} h ago', 'nt.settings': 'Notification settings', 'nt.bell': 'Notifications ({n} unread)',
});

export type NState = Ret<'notifState'>;
type Owner = 'user' | 'racer';
/** Názvy funkcí API podle vlastníka. */
const FN = {
  user: { state: 'notifState', read: 'notifRead', remove: 'notifRemove', prefs: 'notifPrefs', sub: 'notifSubscribe', unsub: 'notifUnsubscribe', test: 'notifTest', unread: 'notifUnread' },
  racer: { state: 'racerNotifState', read: 'racerNotifRead', remove: 'racerNotifRemove', prefs: 'racerNotifPrefs', sub: 'racerNotifSubscribe', unsub: 'racerNotifUnsubscribe', test: 'racerNotifTest', unread: 'racerNotifUnread' },
} as const;
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const api = (o: Owner, k: keyof typeof FN.user, args?: unknown) => (call as any)(FN[o][k], args ?? {}) as Promise<any>;

/* ---------- Web Push v prohlížeči ---------- */
export const pushSupported = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && window.isSecureContext !== false;
export const isIos = () => /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
export const standalone = () => window.matchMedia?.('(display-mode: standalone)').matches || (navigator as unknown as { standalone?: boolean }).standalone === true;
const key = (b64: string) => { const s = atob((b64 + '='.repeat((4 - b64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(s, c => c.charCodeAt(0)); };
const b64u = (buf: ArrayBuffer) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
async function reg() { const r = await navigator.serviceWorker.register('sw.js'); await navigator.serviceWorker.ready; return r; }
async function current() { if (!pushSupported()) return null; const r = await navigator.serviceWorker.getRegistration(); return r ? r.pushManager.getSubscription() : null; }
async function sha(s: string) { const b = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(s)); return [...new Uint8Array(b)].map(x => x.toString(16).padStart(2, '0')).join(''); }
/** Otisk tohoto zařízení, když je u účtu přihlášené (jinak null). */
async function here(devices: NState['devices']): Promise<string | null> {
  try { const s = await current(); if (!s || Notification.permission !== 'granted') return null; const h = await sha(s.endpoint); return devices.some(d => d.ep === h) ? h : null; } catch { return null; }
}
async function enable(o: Owner, vapid: string | null): Promise<NState> {
  if (!pushSupported()) throw new Error(isIos() && !standalone() ? t('nt.ios_first') : t('nt.unsupported'));
  if (!vapid) throw new Error(t('nt.server'));
  if (await Notification.requestPermission() !== 'granted') throw new Error(t('nt.blocked'));
  const r = await reg();
  let s = await r.pushManager.getSubscription();
  if (s) { const k = s.options?.applicationServerKey; if (k && b64u(k) !== vapid) { await s.unsubscribe(); s = null; } }
  s ??= await r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key(vapid) });
  return api(o, 'sub', { sub: s.toJSON() });
}
async function disable(o: Owner): Promise<NState | null> {
  const s = await current();
  if (!s) return null;
  const st = await api(o, 'unsub', { endpoint: s.endpoint });
  try { await s.unsubscribe(); } catch { /* */ }
  return st;
}
/** Po načtení: zařízení s povolením a odběrem, které server nezná (např. po přihlášení jiným účtem), znovu přihlásí. */
async function sync(o: Owner, st: NState): Promise<NState | null> {
  try {
    if (!pushSupported() || Notification.permission !== 'granted' || !st.vapid) return null;
    const s = await current(); if (!s) return null;
    const h = await sha(s.endpoint);
    if (st.devices.some(d => d.ep === h)) return null;
    return await api(o, 'sub', { sub: s.toJSON() });
  } catch { return null; }
}

const ago = (ts: number) => {
  const d = Math.max(0, Math.floor(Date.now() / 1000) - ts);
  if (d < 60) return t('nt.now');
  if (d < 3600) return t('nt.min', { n: Math.floor(d / 60) });
  if (d < 86400) return t('nt.hour', { n: Math.floor(d / 3600) });
  return new Date(ts * 1000).toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { day: 'numeric', month: 'numeric', year: 'numeric' });
};
const uaShort = (ua: string) => {
  const b = /Edg\//.test(ua) ? 'Edge' : /OPR\//.test(ua) ? 'Opera' : /Firefox\//.test(ua) ? 'Firefox' : /Chrome\//.test(ua) ? 'Chrome' : /Safari\//.test(ua) ? 'Safari' : '?';
  const os = /Android/.test(ua) ? 'Android' : /iPhone|iPad/.test(ua) ? 'iOS' : /Windows/.test(ua) ? 'Windows' : /Mac OS X/.test(ua) ? 'macOS' : /Linux/.test(ua) ? 'Linux' : '';
  return b + (os ? ' · ' + os : '');
};

/** Otevře odkaz upozornění: v rámci téže stránky jen přepne #, jinak přejde. */
function openUrl(url: string) {
  if (!url) return;
  try {
    const u = new URL(url, location.href);
    if (u.origin === location.origin && u.pathname === location.pathname && u.hash) { location.hash = u.hash; return; }
    location.href = u.href;
  } catch { location.href = url; }
}

/**
 * Seznam upozornění (0.18.3): klepnutí otevře a označí přečtené, ✕ nebo přejetí doleva (telefon) smaže; nahoře Označit vše,
 * Smazat přečtené, Smazat vše (potvrzení druhým klepnutím).
 */
export function NotifList({ owner, st, onState, compact }: { owner: Owner; st: NState; onState: (s: NState) => void; compact?: boolean }) {
  const [sure, setSure] = useState(false);
  const del = async (args: { what: 'ids' | 'read' | 'all'; ids?: number[] }) => { try { onState(await api(owner, 'remove', args)); } catch (e) { toastErr(e); } };
  const open = async (n: NState['list'][number]) => { try { if (!n.read) onState(await api(owner, 'read', { ids: [n.id] })); } catch { /* */ } openUrl(n.url); };
  const sw = useRef<{ x: number; y: number; el: HTMLElement | null; dx: number }>({ x: 0, y: 0, el: null, dx: 0 });
  useEffect(() => { if (!sure) return; const id = setTimeout(() => setSure(false), 4000); return () => clearTimeout(id); }, [sure]);
  return (
    <div class="stack nt-wrap">
      {st.list.length > 0 && <div class="row nt-tools">
        {st.unread > 0 && <Button size="small" onClick={async () => { try { onState(await api(owner, 'read', { ids: [] })); } catch (e) { toastErr(e); } }} id="nt-all">{t('nt.read_all')}</Button>}
        {st.list.some(n => n.read) && <Button size="small" onClick={() => del({ what: 'read' })} id="nt-dread">{t('nt.del_read')}</Button>}
        <Button size="small" variant={sure ? 'danger' : 'default'} onClick={() => { if (sure) { setSure(false); del({ what: 'all' }); } else setSure(true); }} id="nt-dall">{sure ? t('nt.del_sure') : t('nt.del_all')}</Button>
      </div>}
      {!st.list.length ? <p class="muted small">{t('nt.empty')}</p> : <div class={'nt-list' + (compact ? ' compact' : '')} id="nt-list">{st.list.map(n => (
        <div class="nt-row" key={n.id}>
          <a class={'nt-item' + (n.read ? '' : ' unread')} href={n.url || '#'} data-nid={n.id}
            onClick={e => { e.preventDefault(); const el = e.currentTarget as HTMLElement; if (el.dataset.swiped) { delete el.dataset.swiped; return; } open(n); }}
            onTouchStart={e => { sw.current = { x: e.touches[0].clientX, y: e.touches[0].clientY, el: e.currentTarget as HTMLElement, dx: 0 }; }}
            onTouchMove={e => { const s = sw.current; if (!s.el) return; s.dx = e.touches[0].clientX - s.x; if (Math.abs(e.touches[0].clientY - s.y) > Math.abs(s.dx)) { s.el.style.transform = ''; s.el = null; return; } if (s.dx < 0) s.el.style.transform = `translateX(${s.dx}px)`; }}
            onTouchEnd={() => { const s = sw.current; if (!s.el) return; if (s.dx < -90) { s.el.dataset.swiped = '1'; s.el.style.transform = 'translateX(-100%)'; del({ what: 'ids', ids: [n.id] }); } else { s.el.style.transform = ''; if (s.dx < -10) s.el.dataset.swiped = '1'; } s.el = null; }}>
            <b>{n.title}</b>{n.body && <span>{n.body}</span>}<small>{ago(n.at)}</small></a>
          <button type="button" class="nt-x" data-del={n.id} title={t('nt.del')} aria-label={t('nt.del')} onClick={() => del({ what: 'ids', ids: [n.id] })}>✕</button>
        </div>))}</div>}
    </div>
  );
}

/** Karta nastavení: zapnutí na tomto zařízení, zkušební, co posílat, seznam zařízení. */
export function NotifSettings({ owner, st, onState }: { owner: Owner; st: NState; onState: (s: NState) => void }) {
  const [h, setH] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => { here(st.devices).then(setH); }, [st.devices.map(d => d.ep).join()]);
  useEffect(() => { sync(owner, st).then(r => { if (r) onState(r); }); }, []);
  const perm = 'Notification' in window ? Notification.permission : 'unsupported';
  const run = async (f: () => Promise<NState | null>, ok?: string) => { setBusy(true); try { const r = await f(); if (r) onState(r); if (ok) toast(ok); } catch (e) { toastErr(e); } finally { setBusy(false); } };
  return (
    <section class="card stack" id="nt-settings">
      <h2>{t('nt.settings')}</h2>
      <p class="muted small" style={{ margin: 0 }}>{t('nt.lead')}</p>
      <div class="row">
        {h ? <><Badge kind="good">✓ {t('nt.on')}</Badge><Button size="small" busy={busy} id="nt-off" onClick={() => run(async () => (await disable(owner)) ?? await api(owner, 'state'), t('nt.turned_off'))}>{t('nt.turn_off')}</Button></>
          : <><Badge>{t('nt.off')}</Badge><Button size="small" variant="primary" busy={busy} disabled={!st.vapid} id="nt-on" onClick={() => run(() => enable(owner, st.vapid), t('nt.turned_on'))}>{t('nt.turn_on')}</Button></>}
        {st.devices.length > 0 && <Button size="small" busy={busy} id="nt-test" onClick={() => run(async () => {
          const r = await api(owner, 'test');
          if (r.test.sent) toast(t('nt.test_ok')); else toast(t('nt.test_fail', { e: r.test.error || '?' }), { err: true });
          return r;
        })}>{t('nt.test')}</Button>}
      </div>
      {isIos() && !standalone() && <p class="banner small">{t('nt.ios')}</p>}
      {perm === 'denied' && <p class="banner warn small">{t('nt.denied')}</p>}
      {!st.vapid && <p class="banner warn small">{t('nt.no_vapid')}</p>}
      <h3>{t('nt.what')}</h3>
      <div class="stack nt-prefs" id="nt-prefs">{st.kinds.map(k => <label class="check"><input type="checkbox" data-pref={k.key} checked={st.prefs[k.key]}
        onChange={async e => { try { onState(await api(owner, 'prefs', { prefs: { [k.key]: (e.target as HTMLInputElement).checked } })); toast(t('nt.saved')); } catch (x) { toastErr(x); } }} /> {k.label}</label>)}</div>
      {st.devices.length > 0 && <><h3>{t('nt.devices')}</h3>
        <div class="tablewrap"><table class="table"><tbody>{st.devices.map(d => <tr>
          <td>{uaShort(d.ua)}{d.ep === h && <> <Badge>{t('nt.this')}</Badge></>}</td>
          <td class="small muted">{t('nt.since', { d: new Date(d.created_at * 1000).toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') })}{d.last_ok ? ' · ' + t('nt.last_ok', { a: ago(d.last_ok) }) : ''}</td>
          <td class="num"><Button size="small" title={t('nt.remove')} data-rmdev={d.ep} onClick={() => run(() => api(owner, 'unsub', { ep: d.ep }))}>✕</Button></td></tr>)}</tbody></table></div></>}
    </section>
  );
}

/** Počet nepřečtených (každou minutu, jen když je stránka vidět) – pro zvoneček a záložku. */
export function useUnread(owner: Owner): [number, (n: number) => void] {
  const [n, setN] = useState(0);
  useEffect(() => {
    let stop = false;
    const tick = () => { if (!document.hidden) api(owner, 'unread').then((x: number) => { if (!stop) setN(x); }).catch(() => {}); };
    tick();
    const id = setInterval(tick, 60000);
    const vis = () => { if (!document.hidden) tick(); };
    document.addEventListener('visibilitychange', vis);
    return () => { stop = true; clearInterval(id); document.removeEventListener('visibilitychange', vis); };
  }, []);
  return [n, setN];
}

export function loadState(owner: Owner): Promise<NState> { return api(owner, 'state'); }
