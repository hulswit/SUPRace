import { signal } from '@preact/signals';
import '../shared/tokens.css';
import './admin.css';
import './texts';
import './texts21';
import { render } from 'preact';
import { useEffect, useState } from 'preact/hooks';
import { reload, status } from './store';
import { lang } from '../shared/i18n';
import { Toaster } from '../shared/ui';
import { InstallView, LoginView } from './auth';
import { MeView, OrgView, UsersView } from './views';
import { AuditView } from './audit';
import { OpsView } from './ops';
import { RacesView } from './races';
import { RacePage } from './race';
import { LocalBar } from './offline';
import { ClubsView, PersonsView } from './persons';
import { ImportView } from './importv1';
import { FedView } from './fed';
import { AccountsView } from './accounts';
import { Frame } from './shell';
import { DeskPage } from './desk';
import { call } from '../shared/api';
import { t } from '../shared/i18n';

const route = signal(location.hash.slice(1) || 'home');
window.addEventListener('hashchange', () => { route.value = location.hash.slice(1) || 'home'; window.scrollTo(0, 0); });

/** 2.9.89: PIN prezentace – jen prezentační stolek svého závodu (bez kontaktů a nastavení). */
function DeskShell() {
  const s = status.value!;
  const race = s.me.race!;
  const out = async () => { try { await call('logout'); } catch { /* odhlášení i tak */ } await reload(); };
  return <div class="desk-shell">
    <header class="desk-top"><b class="grow">{race.name} · {t('pz.title')}</b><small class="muted">{s.me.pin?.label}</small>
      <button type="button" class="btn small" onClick={out} id="logout">{t('pz.logout')}</button></header>
    <main class="desk-main"><p class="small muted" style={{ margin: '0 0 8px' }}>{t('pz.pin_note')}</p><DeskPage raceId={race.id} /></main>
  </div>;
}

function Shell() {
  const s = status.value!;
  if (!s.me.user && s.me.pin?.kind === 'desk' && s.me.race) return <DeskShell />;
  const u = s.me.user;
  const admin = u?.role === 'admin';
  const parts = route.value.split('/');
  // 2.9.46: PIN správy závodu – jen stránka svého závodu
  const pinRace = !u && s.me.pin?.kind === 'manage' ? s.me.race : null;
  if (pinRace && (parts[0] !== 'race' || parts[1] !== pinRace.id)) { location.replace('#race/' + pinRace.id); return null; }
  const inRace = parts[0] === 'race' && !!parts[1];
  const cur = parts[0] === 'fed' ? 'fed/' + (parts[1] || 'home') : parts[0];
  const r = parts[0];
  const home = admin ? <FedView sub="home" /> : u?.role === 'coach' ? <MeView /> : <RacesView />;
  return (
    <Frame cur={cur === 'fed/home' ? 'home' : cur === 'home' && !admin && u?.role !== 'coach' ? 'races' : cur} inRace={inRace}>
      {s.warnings.map(w => <div class="banner bad" role="alert">{w}</div>)}
      <LocalBar />
      {inRace ? <RacePage id={parts[1]} tab={parts[2] || 'overview'} sub={parts[3]} />
        : r === 'races' && u?.role !== 'coach' ? <RacesView />
        : r === 'fed' && admin ? <FedView sub={parts[1] || 'home'} id={parts[2]} />
        : r === 'persons' && admin ? <PersonsView sub={parts[1]} race={parts[2]} />
        : r === 'accounts' && admin ? <AccountsView />
        : r === 'clubs' && admin ? <ClubsView />
        : r === 'import' && admin ? <ImportView />
        : r === 'users' && admin ? <UsersView />
        : r === 'org' && admin ? <OrgView />
        : r === 'ops' && admin ? <OpsView />
        : r === 'audit' && admin ? <AuditView />
        : r === 'me' ? <MeView />
        : home}
    </Frame>
  );
}

function App() {
  const [err, setErr] = useState('');
  useEffect(() => { reload().catch(e => setErr(e.message)); }, []);
  const s = status.value;
  void lang.value; // překreslit při změně jazyka
  return (
    <>
      {err ? <div class="center"><div class="banner bad">{err}</div></div>
        : !s ? null
        : !s.installed ? <InstallView />
        : !s.me.user && s.me.pin?.kind !== 'manage' && s.me.pin?.kind !== 'desk' ? <LoginView />
        : <Shell />}
      <Toaster />
    </>
  );
}

render(<App />, document.getElementById('app')!);
// 2.8.8: instalace administrace jako aplikace (PWA) – stejný service worker jako časomíra (ukládá jen časomíru, API nikdy)
if ('serviceWorker' in navigator && location.protocol !== 'file:') navigator.serviceWorker.register('sw.js').catch(() => {});
