import { signal } from '@preact/signals';
import type { ComponentChildren } from 'preact';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, setLang, t, type Lang } from '../shared/i18n';
import { Badge, ThemeSwitch, toastErr } from '../shared/ui';
import { Icon } from './icons';
import { loadState, NotifList, useUnread, type NState } from '../shared/notify';
import { reload, status } from './store';

/**
 * Kostra administrace (2.7.0): tmavá hlavička (organizace, kontext, hledání Ctrl+K, uživatel), vlevo lišta ikon podle kontextu
 * (Správa federace / Správa závodu), na mobilu lišta dole. Lištu závodu a hlavičku závodu nastavuje stránka závodu přes raceHead.
 */
addTexts({
  'sh.fed': 'Správa federace', 'sh.org': 'Správa závodů', 'sh.races_back': 'Závody', 'sh.search': 'Hledat…', 'sh.search_ph': 'Závod, stránka…', 'sh.nothing': 'Nic nenalezeno.',
  'sh.pages': 'Stránky', 'sh.races': 'Závody', 'sh.go': 'otevřít', 'sh.menu': 'Menu uživatele', 'sh.lang': 'Jazyk', 'sh.nav_fed': 'Federace', 'sh.nav_race': 'Závod',
  'n.home': 'Přehled', 'n.races': 'Závody', 'n.calendar': 'Kalendář', 'n.series': 'Seriály', 'n.ranking': 'Ranking', 'n.points': 'Bodování', 'n.persons': 'Závodníci',
  'n.clubs': 'Kluby', 'n.users': 'Uživatelé', 'n.org': 'Nastavení', 'n.ops': 'Provoz', 'n.audit': 'Záznam změn', 'n.me': 'Můj účet',
  'ops.title': 'Provoz', 'ops.import': 'Převod dat z verze 0.21', 'ops.import_hint': 'Jednorázový import databáze původní aplikace.', 'ops.open': 'Otevřít převod',
}, {
  'sh.fed': 'Federation admin', 'sh.org': 'Race admin', 'sh.races_back': 'Races', 'sh.search': 'Search…', 'sh.search_ph': 'Race, page…', 'sh.nothing': 'Nothing found.',
  'sh.pages': 'Pages', 'sh.races': 'Races', 'sh.go': 'open', 'sh.menu': 'User menu', 'sh.lang': 'Language', 'sh.nav_fed': 'Federation', 'sh.nav_race': 'Race',
  'n.home': 'Overview', 'n.races': 'Races', 'n.calendar': 'Calendar', 'n.series': 'Series', 'n.ranking': 'Ranking', 'n.points': 'Points', 'n.persons': 'Competitors',
  'n.clubs': 'Clubs', 'n.users': 'Users', 'n.org': 'Settings', 'n.ops': 'Operations', 'n.audit': 'Change log', 'n.me': 'My account',
  'ops.title': 'Operations', 'ops.import': 'Data transfer from 0.21', 'ops.import_hint': 'One-off import of the original app database.', 'ops.open': 'Open transfer',
});

export type RailItem = { key: string; href: string; icon: string; label: string; count?: number | null; warn?: boolean };
/** Hlavička závodu (nastavuje stránka závodu): název, termín, stav, položky lišty. */
export const raceHead = signal<{ id: string; name: string; meta: string; status: string; items: RailItem[]; cur: string } | null>(null);

const STATUS_KIND: Record<string, string> = { prep: '', reg: 'info', live: 'warn', done: 'good', archive: '' };
export const statusBadge = (s: string) => <Badge kind={STATUS_KIND[s] ?? ''}>{t('st.' + s)}</Badge>;

/** Položky lišty federace podle role. */
export function fedItems(): RailItem[] {
  const u = status.value?.me.user;
  if (!u) return [];
  const admin = u.role === 'admin';
  const all: [string, string, boolean][] = [
    // 2.9.60: Přehled federace jen správce (pořadateli a rozhodčímu by ukázal totéž co Závody); trenér má v Přehledu svůj účet
    ['home', 'overview', admin || u.role === 'coach'], ['races', 'races', u.role !== 'coach'], ['fed/calendar', 'calendar', admin], ['fed/series', 'series', admin], ['fed/ranking', 'ranking', admin],
    ['fed/points', 'points', admin], ['persons', 'persons', admin], ['accounts', 'accounts', admin], ['clubs', 'clubs', admin], ['users', 'users', admin], ['org', 'settings', admin], ['ops', 'ops', admin], ['audit', 'audit', admin],
  ];
  return all.filter(x => x[2]).map(([k, icon]) => ({ key: k, href: '#' + k, icon, label: t('n.' + k.replace('fed/', '')) }));
}

export function Rail({ items, cur, label }: { items: RailItem[]; cur: string; label: string }) {
  return (
    <nav class="rail" aria-label={label}>
      {items.map(i => (
        <a href={i.href} class="rail-i" aria-current={i.key === cur ? 'page' : undefined} data-nav={i.key} title={i.label}>
          <Icon name={i.icon} />
          <span class="rail-l">{i.label}</span>
          {i.count ? <span class="rail-n">{i.count}</span> : null}
          {i.warn ? <span class="rail-w" aria-label="!" /> : null}
        </a>
      ))}
    </nav>
  );
}

/** Zvoneček upozornění (2.9.6, jako 0.21): počet nepřečtených, po klepnutí seznam; nastavení v Můj účet. */
function Bell() {
  const [n, setN] = useUnread('user');
  const [open, setOpen] = useState(false);
  const [st, setSt] = useState<NState | null>(null);
  const ref = useRef<HTMLDivElement>(null);
  useLayoutEffect(() => {
    if (!open) return;
    loadState('user').then(x => { setSt(x); setN(x.unread); }).catch(toastErr);
    const h = (e: MouseEvent) => { if (!ref.current?.contains(e.target as Node)) setOpen(false); };
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false); };
    document.addEventListener('mousedown', h); document.addEventListener('keydown', k);
    return () => { document.removeEventListener('mousedown', h); document.removeEventListener('keydown', k); };
  }, [open]);
  const upd = (x: NState) => { setSt(x); setN(x.unread); };
  return (
    <div class="umenu" ref={ref}>
      <button class="ubtn bellbtn" aria-haspopup="dialog" aria-expanded={open} aria-label={t('nt.bell', { n })} title={t('nt.title')} onClick={() => setOpen(!open)} id="bell">
        <Icon name="bell" size={20} />{n > 0 && <span class="bellcount" id="bell-n">{n > 99 ? '99+' : n}</span>}
      </button>
      {open && <div class="udrop belldrop" role="dialog" aria-label={t('nt.title')}>
        <div class="udrop-h row"><b class="grow">{t('nt.title')}</b><a href="#me" onClick={() => setOpen(false)} class="small" id="bell-set">{t('nt.settings')}</a></div>
        {st ? <div onClick={e => { if ((e.target as HTMLElement).closest('.nt-item')) setOpen(false); }}><NotifList owner="user" st={st} onState={upd} compact /></div> : <p class="muted small">…</p>}
      </div>}
    </div>
  );
}

function initials(name: string) {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase();
}

function UserMenu() {
  const me = status.value!.me;
  // 2.9.46: PIN správy závodu – místo účtu označení PINu, bez Můj účet
  const u = me.user ?? { name: me.pin?.label || 'PIN', email: me.race?.name ?? '', role: '' };
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);
  useLayoutEffect(() => {
    if (!open) return;
    const h = (e: MouseEvent) => { if (!ref.current?.contains(e.target as Node)) setOpen(false); };
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false); };
    document.addEventListener('mousedown', h); document.addEventListener('keydown', k);
    return () => { document.removeEventListener('mousedown', h); document.removeEventListener('keydown', k); };
  }, [open]);
  const logout = async () => { try { await call('logout'); } catch (e) { toastErr(e); } await reload(); };
  return (
    <div class="umenu" ref={ref}>
      <button class="ubtn" aria-haspopup="menu" aria-expanded={open} aria-label={t('sh.menu')} onClick={() => setOpen(!open)} id="umenu">
        <span class="avatar">{initials(u.name)}</span><span class="uname">{u.name}</span>
      </button>
      {open && (
        <div class="udrop" role="menu">
          <div class="udrop-h"><b>{u.name}</b><small>{u.email} · {me.user ? t('role.' + u.role) : t('pin.as')}</small></div>
          {me.user && <a role="menuitem" href="#me" onClick={() => setOpen(false)}><Icon name="me" size={18} /> {t('n.me')}</a>}
          <label class="udrop-lang"><Icon name="ext" size={18} /> {t('sh.lang')}
            <select value={lang.value} onInput={e => setLang((e.target as HTMLSelectElement).value as Lang)} aria-label={t('sh.lang')}>
              <option value="cs">Čeština</option><option value="en">English</option>
            </select></label>
          <div class="udrop-lang"><Icon name="theme" size={18} /> {t('me.theme')} <span class="grow" /><ThemeSwitch lang={lang.value} /></div>
          <button role="menuitem" onClick={logout} id="logout"><Icon name="logout" size={18} /> {t('nav.logout')}</button>
        </div>
      )}
    </div>
  );
}

/* ---------- hledání Ctrl+K ---------- */
const paletteOpen = signal(false);
let racesCache: Ret<'racesList'> | null = null;

function Palette() {
  const [q, setQ] = useState('');
  const [races, setRaces] = useState<Ret<'racesList'>>(racesCache ?? []);
  const [i, setI] = useState(0);
  const inp = useRef<HTMLInputElement>(null);
  useEffect(() => {
    inp.current?.focus();
    if (status.value?.me.user && status.value.me.user.role !== 'coach') call('racesList', { external: status.value?.me.user?.role === 'admin' }).then(r => { racesCache = r; setRaces(r); }).catch(() => {});
  }, []);
  const norm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const items = useMemo(() => {
    const w = norm(q).split(/\s+/).filter(Boolean);
    const hit = (s: string) => w.every(x => norm(s).includes(x));
    const pages = [...(raceHead.value?.items ?? []).map(x => ({ ...x, label: x.label, sub: raceHead.value!.name })), ...fedItems().map(x => ({ ...x, sub: t('sh.nav_fed') })),
      { key: 'me', href: '#me', icon: 'me', label: t('n.me'), sub: '' }];
    const p = pages.filter(x => hit(x.label + ' ' + x.sub)).slice(0, q ? 8 : 6).map(x => ({ href: x.href, icon: x.icon, label: x.label, sub: x.sub, grp: t('sh.pages') }));
    const r = races.filter(x => hit(`${x.name} ${x.place ?? ''} ${x.date_from.slice(0, 4)}`)).slice(0, q ? 10 : 5)
      .map(x => ({ href: '#race/' + x.id, icon: 'races', label: (lang.value === 'en' && x.name_en) || x.name, sub: `${new Date(x.date_from + 'T12:00:00').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ')} · ${x.place ?? ''}`, grp: t('sh.races') }));
    return [...p, ...r];
  }, [q, races]);
  const close = () => { paletteOpen.value = false; };
  const go = (href: string) => { close(); location.hash = href.slice(1); };
  const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowDown') { e.preventDefault(); setI(Math.min(items.length - 1, i + 1)); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); setI(Math.max(0, i - 1)); }
    else if (e.key === 'Enter' && items[i]) go(items[i].href);
  };
  let lastGrp = '';
  return (
    <div class="overlay pal-ov" onClick={e => { if (e.target === e.currentTarget) close(); }}>
      <div class="palette" role="dialog" aria-modal="true" aria-label={t('sh.search')}>
        <div class="pal-in"><Icon name="search" /><input ref={inp} value={q} placeholder={t('sh.search_ph')} onInput={e => { setQ((e.target as HTMLInputElement).value); setI(0); }} onKeyDown={onKey} id="pal-q" /><kbd>Esc</kbd></div>
        <div class="pal-list" role="listbox">
          {!items.length && <p class="muted small" style={{ padding: '10px 14px' }}>{t('sh.nothing')}</p>}
          {items.map((x, k) => {
            const head = x.grp !== lastGrp ? <div class="pal-g">{x.grp}</div> : null;
            lastGrp = x.grp;
            return <>{head}<button role="option" aria-selected={k === i} class={k === i ? 'on' : ''} onMouseEnter={() => setI(k)} onClick={() => go(x.href)}>
              <Icon name={x.icon} size={18} /><span class="grow">{x.label}</span><small class="muted">{x.sub}</small></button></>;
          })}
        </div>
      </div>
    </div>
  );
}

/** Kostra: hlavička + lišta + obsah. `race` = jsme v závodě (lištu a hlavičku dodá raceHead). */
export function Frame({ cur, inRace, children }: { cur: string; inRace: boolean; children: ComponentChildren }) {
  const s = status.value!;
  useEffect(() => {
    const k = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); paletteOpen.value = !paletteOpen.value; }
    };
    document.addEventListener('keydown', k);
    return () => document.removeEventListener('keydown', k);
  }, []);
  useEffect(() => { if (!inRace) raceHead.value = null; }, [inRace]);
  const rh = inRace ? raceHead.value : null;
  const admin = s.me.user?.role === 'admin';
  return (
    <div class="app">
      <header class="topbar">
        <a class="logo" href="#home" aria-label={s.org?.name}>{s.org?.logo && <img class="orglogo" src={s.org.logo} alt="" />}<span class="logo-t">{s.org?.name}</span><span class="logo-m" aria-hidden="true">))</span></a>
        {inRace ? <>
          {s.me.user && <a class="ctx-back" href="#races" id="race-back"><Icon name="back" size={18} /><span>{t('sh.races_back')}</span></a>}
          {rh && <div class="ctx"><b class="ctx-name">{rh.name}</b><span class="ctx-meta">{rh.meta}</span>{statusBadge(rh.status)}</div>}
        </> : <div class="ctx"><b class="ctx-sec">{admin ? t('sh.fed') : t('sh.org')}</b></div>}
        <span class="grow" />
        <button class="sbtn" onClick={() => { paletteOpen.value = true; }} id="pal-open"><Icon name="search" size={18} /><span>{t('sh.search')}</span><kbd>Ctrl K</kbd></button>
        {s.me.user && <Bell />}
        <UserMenu />
      </header>
      {s.maintenance && <div class="banner warn maintbar">{t('maint.on')}</div>}
      <div class="body">
        {inRace ? (rh ? <Rail items={rh.items} cur={rh.cur} label={t('sh.nav_race')} /> : <nav class="rail" />) : <Rail items={fedItems()} cur={cur} label={t('sh.nav_fed')} />}
        <main class="main" id="main">{children}</main>
      </div>
      {paletteOpen.value && <Palette />}
    </div>
  );
}

/** Záhlaví stránky: velký nadpis verzálkami, vpravo akce. */
export function PageHead({ title, sub, children }: { title: string; sub?: ComponentChildren; children?: ComponentChildren }) {
  return (
    <div class="pagehead">
      <div class="grow"><h1 class="display">{title}</h1>{sub && <div class="muted small">{sub}</div>}</div>
      {children && <div class="row">{children}</div>}
    </div>
  );
}

/** Dlaždice s číslem (volitelně přepínač filtru). */
export function Stat({ n, label, sub, kind = '', on, onClick, id }: { n: ComponentChildren; label: string; sub?: ComponentChildren; kind?: string; on?: boolean; onClick?: () => void; id?: string }) {
  const body = <><b class="stat-n">{n}</b><span class="stat-l">{label}</span>{sub && <small class="stat-s">{sub}</small>}</>;
  return onClick
    ? <button type="button" class={'stat ' + kind + (on ? ' on' : '')} aria-pressed={!!on} onClick={onClick} id={id}>{body}</button>
    : <div class={'stat ' + kind} id={id}>{body}</div>;
}
