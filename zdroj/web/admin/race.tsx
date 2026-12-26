import { useEffect, useMemo, useState } from 'preact/hooks';
import { FqCards } from '../shared/fq';
import { call, type Ret } from '../shared/api';
import { Flag } from '../shared/flag';
import { addTexts, lang, t } from '../shared/i18n';
import { ask, Badge, Button, Check, Field, fieldErrors, Sheet, toast, toastErr } from '../shared/ui';
import { Icon } from './icons';
import { evName, fmtDate, fmtRange, RaceForm, type Race } from './races';
import { EntriesTab, EntrySheet, PaymentsTab, moneySum } from './entries';
import { ReadyCard } from './desk';
import { openEntry } from './kit';
import { PinsCard } from './pins';
import { RegSettings } from './regsettings';
import { LdTab } from './ld';
import { HeatsTab, ScheduleTab } from './heats';
import { RelayTab } from './relay';
import { DevicesTab } from './offline';
import { download, ResultsCfg, ResultsTab } from './results';
import { CupResults, CupSettings, CupTab } from './cup';
import { ParaSettings, ParaTab } from './para';
import { BibsSettings } from './bibs';
import { ChipSettings } from './chips';
import { WizardPage } from './wizard';
import { ClubLinksCard } from './accounts';
import { RaceAuditSheet } from './audit';
import { VideosPage } from './videos';
import { EntryBoard } from './resentry';
import { ExtPage } from './fed';
import { PageHead, raceHead, Stat, type RailItem } from './shell';
import { status } from './store';

/**
 * Správa závodu (2.7.0): lišta jako v 0.21 – Přehled, Registrace (s Platbami), Sprint, Technical, Long distance, Para, Harmonogram,
 * Štafeta, Soutěž klubů, Výsledky, Nastavení (vnitřní menu: Závod, Přihlášky a startovné, Výsledky, Soutěž klubů, Zařízení, Pořadatelé).
 */
addTexts({
  'rt.overview': 'Přehled', 'rt.entries': 'Registrace', 'rt.sprint': 'Sprint', 'rt.technical': 'Technical', 'rt.ld': 'Long distance', 'rt.para': 'Para', 'rt.schedule': 'Harmonogram', 'rt.videos': 'Videa',
  'rt.relay': 'Štafeta', 'rt.cup': 'Soutěž klubů', 'rt.results': 'Výsledky', 'rt.settings': 'Nastavení',
  'ro.entered': 'Přihlášeno', 'ro.from_web': '{n} z webu', 'ro.check': 'Ke kontrole', 'ro.check_s': 'možné duplicity, chyby', 'ro.nobib': 'Bez čísla', 'ro.nobib_s': 'přidělte v Registraci',
  'ro.paid': 'Zaplaceno', 'ro.of': 'z {s}', 'ro.race': 'Závod', 'ro.date': 'Datum', 'ro.place': 'Místo', 'ro.events': 'Disciplíny', 'ro.reg': 'Online přihlášky',
  'ro.reg_open': 'otevřené', 'ro.reg_until': 'do {d}', 'ro.reg.off': 'vypnuté', 'ro.reg.status': 'zavřené (stav závodu)', 'ro.reg.closed': 'po uzávěrce', 'ro.reg.offline': 'měří se na notebooku',
  'ro.export': 'Kompletní export', 'ro.web': 'Veřejný web', 'ro.tm': 'Mobilní časomíra', 'ro.tm_hint': 'Otevřete v telefonu (účet nebo PIN). Funguje i bez signálu – zápisy se odešlou, až bude spojení.', 'ro.tm_open': 'Otevřít časomíru', 'ro.tm_pins': 'PINy', 'ro.series': 'Body vítěze v seriálech', 'ro.series_none': 'Závod není v žádném seriálu.', 'ro.series_pts': 'Open + Děti {o} · Sport {s}',
  'ro.est': 'odhad', 'ro.counts': 'Počty podle kategorií', 'ro.cat': 'Kategorie', 'ro.total': 'Celkem', 'ro.recent': 'Poslední změny', 'ro.all_changes': 'Celý záznam změn →', 'ro.no_recent': 'Zatím žádné změny.',
  'ro.todo': 'Připravenost', 'ro.t_bibs': 'Startovní čísla', 'ro.t_bibs_ok': 'všichni mají číslo', 'ro.t_bibs_no': '{n} bez čísla', 'ro.t_bibs_bad': '{n} s neplatným číslem', 'ro.t_pay': 'Platby', 'ro.t_pay_ok': 'vše zaplaceno',
  'ro.t_pay_no': '{n} nezaplaceno', 'ro.t_cons': 'Souhlas se zveřejněním', 'ro.t_cons_ok': 'všichni', 'ro.t_cons_no': '{n} bez souhlasu (jen číslo)', 'ro.t_check': 'Kontrola přihlášek',
  'ro.t_check_ok': 'nic nečeká', 'ro.t_check_no': '{n} ke kontrole', 'ro.t_cup': 'Soupisky soutěže klubů', 'ro.t_relay': 'Týmy štafety', 'ro.t_relay_n': '{n} týmů',
  'rs.m_race': 'Závod', 'rs.m_reg': 'Přihlášky a startovné', 'rs.m_bibs': 'Startovní čísla', 'rs.m_results': 'Výsledky', 'rs.m_cup': 'Soutěž klubů', 'rs.m_devices': 'Zařízení a offline', 'rs.m_access': 'Pořadatelé',
  'rs.access_hint': 'Pořadatelé vidí a spravují celý závod včetně kontaktů a plateb.',
  'fv.note': 'Závod vidíte jako správce federace – registraci a výsledky jen ke čtení, bez kontaktů a startovného. Pořadatele přiřadíte v Nastavení, seriály ve Federaci.',
  'rd.title': 'Smazat závod', 'rd.open': 'Smazat závod…', 'rd.back': 'Zpět', 'rd.go': 'Smazat natrvalo', 'rd.lead': 'Smaže se závod {n} včetně přihlášek, rozjížděk, výsledků, PINů, videí a přiřazení pořadatelů. Tuto akci nelze vrátit. Místo smazání můžete závod archivovat.',
  'rd.hint': 'Před smazáním se automaticky vytvoří záloha (Provoz → Zálohy). Záznam změn zůstává.',
  'rd.type': 'Pro potvrzení opište název „{n}“', 'rd.btn': 'Smazat závod', 'rd.mismatch': 'Název nesouhlasí – opište „{n}“.', 'rd.q': 'Opravdu smazat závod {n}? Vrátit to jde jen obnovením zálohy.', 'rd.done': 'Závod {n} byl smazán.',
  'fv.self': 'Stát se pořadatelem', 'fv.self_q': 'Přiřadit vás jako pořadatele závodu {n}? Uvidíte celý závod včetně kontaktů a plateb a budete ho moci upravovat.',
  'fv.self_done': 'Jste pořadatelem závodu.', 'fv.access_hint': 'Závod upravují jen přiřazení pořadatelé (a PIN časomíry). Pořadatelem může být i správce federace – pak uvidí celý závod.',
}, {
  'rt.overview': 'Overview', 'rt.entries': 'Registration', 'rt.sprint': 'Sprint', 'rt.technical': 'Technical', 'rt.ld': 'Long distance', 'rt.para': 'Para', 'rt.schedule': 'Schedule', 'rt.videos': 'Videos',
  'rt.relay': 'Relay', 'rt.cup': 'Club cup', 'rt.results': 'Results', 'rt.settings': 'Settings',
  'ro.entered': 'Entered', 'ro.from_web': '{n} from the web', 'ro.check': 'To check', 'ro.check_s': 'possible duplicates, errors', 'ro.nobib': 'No bib', 'ro.nobib_s': 'assign in Registration',
  'ro.paid': 'Paid', 'ro.of': 'of {s}', 'ro.race': 'Race', 'ro.date': 'Date', 'ro.place': 'Place', 'ro.events': 'Events', 'ro.reg': 'Online entries',
  'ro.reg_open': 'open', 'ro.reg_until': 'until {d}', 'ro.reg.off': 'off', 'ro.reg.status': 'closed (race status)', 'ro.reg.closed': 'deadline passed', 'ro.reg.offline': 'timed on a notebook',
  'ro.export': 'Full export', 'ro.web': 'Public website', 'ro.tm': 'Mobile timing', 'ro.tm_hint': 'Open on a phone (account or PIN). Works offline – records are sent when online.', 'ro.tm_open': 'Open timing', 'ro.tm_pins': 'PINs', 'ro.series': 'Winner points in series', 'ro.series_none': 'The race is in no series.', 'ro.series_pts': 'Open + Kids {o} · Sport {s}',
  'ro.est': 'estimate', 'ro.counts': 'Counts by category', 'ro.cat': 'Category', 'ro.total': 'Total', 'ro.recent': 'Recent changes', 'ro.all_changes': 'Full change log →', 'ro.no_recent': 'No changes yet.',
  'ro.todo': 'Readiness', 'ro.t_bibs': 'Bibs', 'ro.t_bibs_ok': 'everyone has a bib', 'ro.t_bibs_no': '{n} without a bib', 'ro.t_bibs_bad': '{n} with an invalid number', 'ro.t_pay': 'Payments', 'ro.t_pay_ok': 'all paid',
  'ro.t_pay_no': '{n} unpaid', 'ro.t_cons': 'Consent to publish', 'ro.t_cons_ok': 'everyone', 'ro.t_cons_no': '{n} without consent (bib only)', 'ro.t_check': 'Entry check',
  'ro.t_check_ok': 'nothing waiting', 'ro.t_check_no': '{n} to check', 'ro.t_cup': 'Club cup rosters', 'ro.t_relay': 'Relay teams', 'ro.t_relay_n': '{n} teams',
  'rs.m_race': 'Race', 'rs.m_reg': 'Entries and fees', 'rs.m_bibs': 'Start numbers', 'rs.m_results': 'Results', 'rs.m_cup': 'Club cup', 'rs.m_devices': 'Devices and offline', 'rs.m_access': 'Organisers',
  'rs.access_hint': 'Organisers see and manage the whole race including contacts and payments.',
  'fv.note': 'You see this race as the federation administrator – registration and results read-only, without contacts and fees. Assign organisers in Settings, series in Federation.',
  'rd.title': 'Delete race', 'rd.open': 'Delete race…', 'rd.back': 'Back', 'rd.go': 'Delete permanently', 'rd.lead': 'The race {n} will be deleted including entries, heats, results, PINs, videos and organiser assignments. This cannot be undone. Instead of deleting you can archive the race.',
  'rd.hint': 'A backup is created automatically first (Operations → Backups). The change log stays.',
  'rd.type': 'To confirm, type the name “{n}”', 'rd.btn': 'Delete race', 'rd.mismatch': 'The name does not match – type “{n}”.', 'rd.q': 'Really delete the race {n}? It can only be undone by restoring a backup.', 'rd.done': 'Race {n} was deleted.',
  'fv.self': 'Become an organiser', 'fv.self_q': 'Assign yourself as an organiser of {n}? You will see the whole race including contacts and payments and will be able to edit it.',
  'fv.self_done': 'You are an organiser of the race.', 'fv.access_hint': 'Only assigned organisers (and the timing PIN) edit the race. A federation administrator can be an organiser too – then they see the whole race.',
});

export type Entry = Ret<'entriesList'>[number];
type Ov = Ret<'raceOverview'>;

/** 2.9.95: přihlášení PINem Registrace (jen záložka Registrace). */
const deskPin = () => status.value?.me.pin?.kind === 'desk' && !status.value.me.user;

/** Staré odkazy (2.6) → nové záložky. */
const ALIAS: Record<string, [string, string?]> = { heats: ['sprint'], reg: ['settings', 'reg'], devices: ['settings', 'devices'], pay: ['entries', 'pay'] };

function railItems(race: Race, rows: Entry[] | null, ov: Ov | null): RailItem[] {
  const codes = race.events.map(e => e.code);
  const has = (...c: string[]) => c.some(x => codes.includes(x));
  const n = rows ? rows.filter(e => e.status !== 'cancelled').length : race.events.reduce((a, e) => Math.max(a, e.entries), 0);
  const check = rows ? rows.filter(e => e.status === 'check').length : 0;
  const base = '#race/' + race.id + '/';
  if (status.value?.me.pin?.kind === 'desk' && !status.value.me.user) return [{ key: 'entries', href: base + 'entries', icon: 'entries', label: t('rt.entries'), count: n }];   // 2.9.95: PIN Registrace
  if (race.fed_view) return (['entries', 'results', 'settings'] as const).map(k => ({ key: k, href: base + k, icon: k, label: t('rt.' + k), count: k === 'entries' ? n : null }));
  const items: [string, string, boolean, number?, boolean?][] = [
    ['overview', 'overview', true], ['entries', 'entries', true, n, check > 0], ['sprint', 'sprint', has('S', 'PS')], ['technical', 'technical', has('T', 'PT')],
    ['ld', 'ld', has('L', 'PL')], ['para', 'para', !!ov?.para || race.categories.some(c => c.para) && !!rows?.some(e => e.status !== 'cancelled' && race.categories.find(c => c.id === e.category_id)?.para)],
    ['schedule', 'schedule', has('S', 'T', 'PS', 'PT')], ['relay', 'relay', has('R')], ['cup', 'cup', !!ov?.cup], ['videos', 'videos', true, ov?.cam.n || undefined],   // 2.9.93: Videa vždy (i před prvním videem – nahrání z kamery)
    ['results', 'results', true, ov?.wait || undefined, !!ov?.wait], ['settings', 'settings', true],
  ];
  return items.filter(x => x[2]).map(([k, icon, , count, warn]) => ({ key: k, href: base + k, icon, label: t('rt.' + k), count: count ?? null, warn }));
}

export function RacePage({ id, tab, sub }: { id: string; tab: string; sub?: string }) {
  const [race, setRace] = useState<Race | null>(null);
  const [rows, setRows] = useState<Entry[] | null>(null);
  const [ov, setOv] = useState<Ov | null>(null);
  const load = () => call('raceGet', { race_id: id }).then(r => { setRace(r); return r; }).catch(e => { toastErr(e); return null; });
  const loadRows = () => call('entriesList', { race_id: id }).then(setRows).catch(toastErr);
  const loadOv = () => call('raceOverview', { race_id: id }).then(setOv).catch(() => {});
  useEffect(() => {
    setRace(null); setRows(null); setOv(null);
    load().then(r => { if (r && !r.external) { loadRows(); if (!r.fed_view && !deskPin()) loadOv(); } });
  }, [id]);
  if (ALIAS[tab]) { const [a, b] = ALIAS[tab]; location.replace('#race/' + id + '/' + a + (b ? '/' + b : '')); }
  // 2.9.53: průvodce nastavením se otevře sám při prvním vstupu pořadatele do nového závodu (jako 0.21.15)
  useEffect(() => {
    if (!race || race.fed_view || race.external || deskPin() || (race.settings as { wizard?: { seen?: boolean } }).wizard?.seen !== false) return;
    call('raceWizardSeen', { race_id: race.id }).catch(() => {});
    (race.settings as { wizard?: { seen?: boolean } }).wizard!.seen = true;
    if (!(tab === 'settings' && sub === 'wizard')) location.replace('#race/' + race.id + '/settings/wizard');
  }, [race?.id, race?.fed_view]);   // 2.9.55: i hned po „Stát se pořadatelem“ (dřív se průvodce otevřel až někdy později)
  const items = useMemo(() => race && !race.external ? railItems(race, rows, ov) : [], [race, rows, ov, lang.value]);
  const cur = items.some(i => i.key === tab) ? tab : items[0]?.key ?? 'overview';
  useEffect(() => {
    if (!race) return;
    raceHead.value = { id: race.id, name: (lang.value === 'en' && race.name_en) || race.name, meta: [fmtRange(race.date_from, race.date_to), race.place].filter(Boolean).join(' · '),
      status: race.status, items, cur };
  }, [race, items, cur, lang.value]);
  useEffect(() => () => { raceHead.value = null; openEntry.value = null; }, []);
  if (!race) return null;
  if (race.external) return <ExtPage id={race.id} />;
  const changed = () => { loadRows(); load().then(r => { if (r && !r.fed_view && !deskPin()) loadOv(); }); };
  const fv = race.fed_view;
  return (
    <div class="stack" data-race-tab={cur}>
      {fv && <FedViewNote race={race} onDone={changed} />}
      {race.locked && <div class="banner warn" id="race-locked">💻 {t('off.locked_short')} <a href={'#race/' + race.id + '/settings/devices'}>{t('race.devices')}</a></div>}
      {cur === 'overview' ? <Overview race={race} rows={rows} ov={ov} />
        : cur === 'entries' ? (sub === 'pay' && !fv ? <PaymentsTab race={race} rows={rows} reload={changed} /> : <EntriesTab race={race} rows={rows} reload={changed} patch={rs => setRows(prev => prev && prev.map(x => rs.find(y => y.id === x.id) ?? x))} />)
        : cur === 'sprint' ? <HeatsTab race={race} base="S" sub={sub} />
        : cur === 'technical' ? <HeatsTab race={race} base="T" sub={sub} />
        : cur === 'ld' ? <><PageHead title={t('rt.ld')}>{!ov?.cam.n && !ov?.cam.part && race.status !== 'archive' && <a class="btn small" id="ld-extcam" href={'#race/' + race.id + '/videos'} title={t('race.extcam_t')}>📷 {t('race.extcam')}</a>}</PageHead><LdTab race={race} /></>
        : cur === 'para' ? <ParaTab race={race} rows={rows} sub={sub} />
        : cur === 'schedule' ? <ScheduleTab race={race} />
        : cur === 'relay' ? <><PageHead title={t('rt.relay')} /><RelayTab race={race} /></>
        : cur === 'cup' ? <CupTab race={race} />
        : cur === 'videos' ? <><PageHead title={t('rt.videos')} /><VideosPage race={race} onChange={loadOv} /></>
        : cur === 'results' ? <><PageHead title={t('rt.results')}>{!fv && <div class="seg" role="tablist" id="rx-mode">
            <a role="tab" class={sub !== 'zapis' ? 'on' : ''} aria-selected={sub !== 'zapis'} href={`#race/${race.id}/results`}>{t('rt.results')}</a>
            <a role="tab" class={sub === 'zapis' ? 'on' : ''} aria-selected={sub === 'zapis'} href={`#race/${race.id}/results/zapis`} data-m="zapis">{t('ze.title')}</a></div>}</PageHead>
          {sub === 'zapis' && !fv ? <EntryBoard race={race} /> : <><ResultsTab race={race} />{ov?.cup && <CupResults race={race} />}</>}</>
        : fv ? <><PageHead title={t('rt.settings')} /><AccessCard race={race} onSaved={changed} hint={t('fv.access_hint')} />{status.value?.me.user?.role === 'admin' && <RaceDeleteCard race={race} />}</>
        : <RaceSettingsPage race={race} sub={sub || 'race'} onSaved={changed} setRace={setRace} />}
      {!fv && openEntry.value && <EntryHost race={race} rows={rows} onSaved={changed} />}
    </div>
  );
}

/** Karta přihlášky otevřená klepnutím na závodníka kdekoli v závodě (kit.openEntry). */
function EntryHost({ race, rows, onSaved }: { race: Race; rows: Entry[] | null; onSaved: () => void }) {
  const [clubs, setClubs] = useState<Ret<'clubsList'>>([]);
  useEffect(() => { call('clubsList').then(setClubs).catch(() => {}); }, []);
  const e = rows?.find(x => x.id === openEntry.value);
  if (!e) return null;
  const close = () => { openEntry.value = null; };
  return <EntrySheet race={race} entry={e} clubs={clubs} onClose={close} onSaved={() => { close(); onSaved(); }} />;
}

/* ---------------- Přehled závodu ---------------- */
function Overview({ race, rows, ov }: { race: Race; rows: Entry[] | null; ov: Ov | null }) {
  const [busy, setBusy] = useState(false);
  const [audit, setAudit] = useState(false);
  const act = (rows ?? []).filter(e => e.status !== 'cancelled');
  const web = act.filter(e => e.source === 'web').length;
  const check = act.filter(e => e.status === 'check').length;
  const nobib = act.filter(e => e.bib === null).length;
  const badbib = act.filter(e => !!e.bib_warn).length;   // 2.9.65
  const due = act.reduce((a, e) => a + (e.fee.amount ?? 0), 0);
  const paid = act.filter(e => e.paid).reduce((a, e) => a + (e.fee.amount ?? 0), 0);
  const unpaid = act.filter(e => !e.paid && (e.fee.amount ?? 0) > 0).length;
  const nocons = act.filter(e => !e.consent_publish).length;
  const codes = race.events.map(e => e.code);
  const counts = race.categories.map(c => {
    const mine = act.filter(e => e.category_id === c.id);
    return { c, by: Object.fromEntries(codes.map(code => [code, mine.filter(e => e.events.includes(code)).length])), total: mine.length };
  }).filter(x => x.total > 0);
  const base = location.pathname.replace(/[^/]*$/, '');
  const exp = async () => {
    setBusy(true);
    try { const x = await call('resultsExport', { race_id: race.id, format: 'xlsx' }); download(x.name, x.data, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); }
    catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  const reg = ov?.reg;
  const todo: [string, boolean, string, string][] = rows ? [
    [t('ro.t_check'), !check, check ? t('ro.t_check_no', { n: check }) : t('ro.t_check_ok'), 'entries'],
    [t('ro.t_bibs'), !nobib && !badbib, [nobib ? t('ro.t_bibs_no', { n: nobib }) : t('ro.t_bibs_ok'), badbib ? t('ro.t_bibs_bad', { n: badbib }) : ''].filter(Boolean).join(' · '), 'entries'],
    [t('ro.t_pay'), !unpaid, unpaid ? t('ro.t_pay_no', { n: unpaid }) : t('ro.t_pay_ok'), 'entries/pay'],
    [t('ro.t_cons'), !nocons, nocons ? t('ro.t_cons_no', { n: nocons }) : t('ro.t_cons_ok'), 'entries'],
    ...(codes.includes('R') ? [[t('ro.t_relay'), (ov?.relay_teams ?? 0) > 0, t('ro.t_relay_n', { n: ov?.relay_teams ?? 0 }), 'relay'] as [string, boolean, string, string]] : []),
  ] : [];
  const fmtTs = (s: number) => new Date(s * 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { day: 'numeric', month: 'numeric', hour: '2-digit', minute: '2-digit' });
  return (
    <div class="stack" id="race-overview">
      <div class="stats">
        <Stat n={act.length} label={t('ro.entered')} sub={t('ro.from_web', { n: web })} kind="brand" />
        <Stat n={check} label={t('ro.check')} sub={t('ro.check_s')} kind={check ? 'warn' : ''} />
        <Stat n={nobib} label={t('ro.nobib')} sub={t('ro.nobib_s')} kind={nobib ? 'warn' : ''} />
        <Stat n={moneySum(act.filter(e => e.paid))} label={t('ro.paid')} sub={t('ro.of', { s: moneySum(act) })} kind={paid >= due ? 'good' : ''} />
      </div>
      <div class="ovgrid">
        <div class="stack">
          {/* 2.9.50: mobilní časomíra (dřív v záložce Long distance) */}
          <section class="card row" id="ov-timing">
            <div class="grow"><b>{t('ro.tm')}</b><div class="small muted">{t('ro.tm_hint')}</div></div>
            <a class="btn small" href={`#race/${race.id}/settings/pins`}>{t('ro.tm_pins')}</a>
            <a class="btn primary" href={`${base}casomira.php?race=${race.id}`} target="_blank" rel="noopener">{t('ro.tm_open')}</a>
          </section>
          <section class="card stack">
            <div class="row"><h2 class="grow display-s">{t('ro.race')}</h2>
              <a class="btn small" target="_blank" rel="noopener" href={`${base}zavod.php?z=${encodeURIComponent(race.slug)}`}><Icon name="ext" size={16} /> {t('ro.web')}</a>
              <Button size="small" busy={busy} onClick={exp} id="ov-export"><Icon name="download" size={16} /> {t('ro.export')}</Button></div>
            <dl class="kv">
              <dt>{t('ro.date')}</dt><dd>{fmtRange(race.date_from, race.date_to)}</dd>
              <dt>{t('ro.place')}</dt><dd>{race.place || '–'}{race.country && <> <Flag code={race.country} /></>}</dd>
              <dt>{t('ro.events')}</dt><dd>{race.events.map(e => <span class="evtag">{evName(e)} <small>{e.entries}</small></span>)}</dd>
              <dt>{t('ro.reg')}</dt><dd>{reg ? (reg.open ? <><Badge kind="good">{t('ro.reg_open')}</Badge>{reg.until && ' ' + t('ro.reg_until', { d: reg.until.length > 10 ? reg.until.replace('T', ' ') : fmtDate(reg.until) })}</>
                : <Badge>{t('ro.reg.' + reg.why)}</Badge>) : '…'} <a class="small" href={`#race/${race.id}/settings/reg`}>{t('rs.m_reg')} →</a></dd>
            </dl>
          </section>
          {counts.length > 0 && <section class="card tablewrap">
            <h2 class="display-s pad">{t('ro.counts')}</h2>
            <table class="table" id="ov-counts">
              <thead><tr><th>{t('ro.cat')}</th>{codes.map(c => <th class="num">{c}</th>)}<th class="num">{t('ro.total')}</th></tr></thead>
              <tbody>{counts.map(x => <tr><td><span class="swatch-s" style={{ background: race.groups.find(g => g.id === x.c.group_id)?.color ?? '#ddd' }} /> <b>{(lang.value === 'en' && x.c.name_en) || x.c.name}</b></td>
                {codes.map(c => <td class="num">{x.by[c] || <span class="muted">–</span>}</td>)}<td class="num"><b>{x.total}</b></td></tr>)}</tbody>
            </table>
          </section>}
        </div>
        <div class="stack">
          {rows && <section class="card stack" id="ov-todo">
            <h2 class="display-s">{t('ro.todo')}</h2>
            <ul class="todo">{todo.map(([l, ok, txt, href]) => <li class={ok ? 'ok' : 'no'}><Icon name={ok ? 'check' : 'warn'} size={18} /><span class="grow"><b>{l}</b><br /><small>{txt}</small></span>
              {!ok && <a class="small" href={`#race/${race.id}/${href}`}>→</a>}</li>)}</ul>
          </section>}
          <section class="card stack">
            <h2 class="display-s">{t('ro.series')}</h2>
            {ov && !ov.series.length && <p class="muted small">{t('ro.series_none')}</p>}
            {ov?.series.map(s => <div class="serrow"><span class="sertag">{s.short}</span><span class="grow"><b>{s.name}</b><br /><small class="muted">{t('ro.series_pts', { o: s.pts, s: s.sport })}{s.est ? ' · ' + t('ro.est') : ''}</small></span></div>)}
          </section>
          {ov && <FqCards cups={ov.series.filter(s => s.fq).map(s => ({ name: s.name, short: s.short, main: s.main, est: s.est, tables: s.fqt }))} cls="card stack" />}
          <section class="card stack">
            <h2 class="display-s">{t('ro.recent')}</h2>
            {ov && !ov.recent.length && <p class="muted small">{t('ro.no_recent')}</p>}
            <ul class="plain recent" id="ov-recent">{ov?.recent.map(r => <li><small class="muted mono">{fmtTs(r.at)}</small> <b>{r.label}</b>{r.subject && <> · {r.subject}</>}
              <small class="muted"> – {r.who}</small>{r.text && <div class="small">{r.text}</div>}</li>)}</ul>
            {ov && ov.recent.length > 0 && !race.fed_view && <div><Button size="small" variant="link" onClick={() => setAudit(true)} id="ov-audit">{t('ro.all_changes')}</Button></div>}
            {audit && <RaceAuditSheet raceId={race.id} onClose={() => setAudit(false)} />}
          </section>
        </div>
      </div>
    </div>
  );
}

/* ---------------- Nastavení závodu ---------------- */
function RaceSettingsPage({ race, sub, onSaved, setRace }: { race: Race; sub: string; onSaved: () => void; setRace: (r: Race) => void }) {
  const isAdmin = status.value?.me.user?.role === 'admin';
  const menu: [string, string, string][] = [['wizard', 'check', t('wz.title')], ['race', 'races', t('rs.m_race')], ['reg', 'pay', t('rs.m_reg')], ['bibs', 'entries', t('rs.m_bibs')], ...(race.events.some(x => ['L', 'PL'].includes(x.code)) ? [['chips', 'chip', t('cp.title')] as [string, string, string]] : []), ['results', 'results', t('rs.m_results')], ['cup', 'cup', t('rs.m_cup')], ['links', 'clubs', t('ra.links')],
    ...(race.categories.some(c => c.para) ? [['para', 'para', t('rt.para')] as [string, string, string]] : []), ['devices', 'devices', t('rs.m_devices')], ['pins', 'user', t('pin.title')], ...(isAdmin ? [['access', 'users', t('rs.m_access')] as [string, string, string]] : [])];
  const cur = menu.some(m => m[0] === sub) ? sub : 'race';
  return (
    <div class="stack">
      <PageHead title={t('rt.settings')} />
      <div class="setgrid">
        <nav class="submenu card" aria-label={t('rt.settings')}>{menu.map(([k, icon, l]) => <a href={`#race/${race.id}/settings/${k}`} aria-current={k === cur ? 'page' : undefined} data-set={k}><Icon name={icon} size={18} /> {l}</a>)}</nav>
        <div class="stack">
          {cur === 'wizard' ? <WizardPage race={race} setRace={setRace} onSaved={onSaved} />
            : cur === 'race' ? <><div class="card"><RaceForm race={race} onSaved={r => { setRace(r); onSaved(); }} /></div>{status.value?.me.user?.role === 'admin' && <RaceDeleteCard race={race} />}</>
            : cur === 'reg' ? <><RegSettings race={race} onSaved={onSaved} /><ReadyCard race={race} onSaved={onSaved} /></>
            : cur === 'bibs' ? <BibsSettings race={race} onSaved={onSaved} />
            : cur === 'chips' ? <ChipSettings race={race} />
            : cur === 'results' ? <ResultsCfg race={race} />
            : cur === 'cup' ? <CupSettings race={race} onSaved={onSaved} />
            : cur === 'para' ? <ParaSettings race={race} onSaved={onSaved} />
            : cur === 'devices' ? <DevicesTab race={race} onChanged={onSaved} />
            : cur === 'links' ? <ClubLinksCard raceId={race.id} />
            : cur === 'pins' ? <PinsCard race={race} />
            : <AccessCard race={race} onSaved={onSaved} />}
        </div>
      </div>
    </div>
  );
}

/** Smazání závodu (2.9.57 jako 0.21): tlačítko a dialog, ve kterém se opíše název závodu; před smazáním automatická záloha. */
function RaceDeleteCard({ race }: { race: Race }) {
  const [open, setOpen] = useState(false);
  const [name, setName] = useState('');
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const ok = name.trim() === race.name.trim();
  const close = () => { setOpen(false); setName(''); setErr(''); };
  const del = async () => {
    if (!ok) { setErr(t('rd.mismatch', { n: race.name })); return; }
    setBusy(true);
    try { await call('raceDelete', { race_id: race.id, confirm: name }); toast(t('rd.done', { n: race.name })); location.hash = '#races'; }
    catch (e) { setErr(fieldErrors(e).confirm ?? ''); toastErr(e); } finally { setBusy(false); }
  };
  return (
    <div class="row">
      <Button variant="danger" size="small" onClick={() => setOpen(true)} id="race-del">{t('rd.open')}</Button>
      {open && <Sheet title={t('rd.title')} onClose={close} actions={<>
        <Button onClick={close}>{t('rd.back')}</Button>
        <Button variant="danger" busy={busy} disabled={!ok} onClick={del} id="race-del-go">{t('rd.go')}</Button></>}>
        <div class="stack" id="race-delete">
          <p style={{ margin: 0 }}>{t('rd.lead', { n: race.name })}</p>
          <p class="small muted" style={{ margin: 0 }}>{t('rd.hint')}</p>
          <form onSubmit={e => { e.preventDefault(); del(); }}>
            <Field label={t('rd.type', { n: race.name })} name="confirm_name" value={name} onInput={v => { setName(v); setErr(''); }} error={err} autoComplete="off" />
          </form>
        </div>
      </Sheet>}
    </div>
  );
}

/** Pruh pro správce federace bez přiřazení (jako 0.21.31): jen ke čtení + tlačítko „Stát se pořadatelem“. */
function FedViewNote({ race, onDone }: { race: Race; onDone: () => void }) {
  const me = status.value?.me.user;
  const self = async () => {
    if (!me || !await ask(t('fv.self_q', { n: race.name }))) return;
    try { await call('raceAccess', { race_id: race.id, user_ids: [...new Set([...race.users.map(u => u.id), me.id])] }); toast(t('fv.self_done')); onDone(); } catch (e) { toastErr(e); }
  };
  return <div class="banner row" id="ro-note"><span class="grow">👁 {t('fv.note')}</span><Button size="small" onClick={self} id="ro-self">{t('fv.self')}</Button></div>;
}

function AccessCard({ race, onSaved, hint }: { race: Race; onSaved: () => void; hint?: string }) {
  const [users, setUsers] = useState<Ret<'usersList'>>([]);
  const [sel, setSel] = useState<string[]>(race.users.map(u => u.id));
  useEffect(() => { call('usersList').then(setUsers).catch(toastErr); }, []);
  const save = async () => {
    try { await call('raceAccess', { race_id: race.id, user_ids: sel }); toast(t('saved')); onSaved(); } catch (e) { toastErr(e); }
  };
  return (
    <section class="card stack" id="race-access">
      <h2>{t('f.access')}</h2>
      <p class="muted small">{hint ?? t('rs.access_hint')}</p>
      {users.filter(u => u.active && u.role !== 'coach').map(u => (
        <Check label={`${u.name} · ${t('role.' + u.role)}`} checked={sel.includes(u.id)} onChange={v => setSel(v ? [...sel, u.id] : sel.filter(x => x !== u.id))} />
      ))}
      <div><Button variant="primary" onClick={save}>{t('save')}</Button></div>
    </section>
  );
}

