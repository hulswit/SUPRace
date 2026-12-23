import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, toast, toastErr } from '../shared/ui';
import { RaceForm, type Race } from './races';
import { FormatForm } from './heats';
import { WavesEditor } from './ld';
import { RegSettings, regLink } from './regsettings';

/**
 * Průvodce nastavením závodu (2.8.15, jako 0.21.15): Závod a disciplíny → Rozjížďky → Long distance → Startovné → Přihlášky → Hotovo.
 * Každý krok je stávající editor (ukládá přes své API); po uložení průvodce přejde na další krok. Otevře se sám po založení závodu,
 * kdykoli znovu z Nastavení → Průvodce. Den závodu (harmonogram, PINy) průvodce neřeší – odkazy jsou v kroku Hotovo.
 */
addTexts({
  'wz.title': 'Průvodce nastavením', 'wz.back': '← Zpět', 'wz.next': 'Pokračovat →', 'wz.skip': 'Přeskočit →', 'wz.save_next': 'Uložit a pokračovat →', 'wz.step': 'Krok {i} z {n}',
  'wz.s_race': 'Závod', 'wz.s_heats': 'Rozjížďky', 'wz.s_ld': 'Long distance', 'wz.s_fees': 'Startovné', 'wz.s_reg': 'Přihlášky', 'wz.s_done': 'Hotovo',
  'wz.i_race': 'Základní údaje, které uvidí závodníci v kalendáři a na webu závodu, disciplíny, které se pojedou, a u vícedenního závodu, který den se jede která disciplína (podle toho se počítá startovné).',
  'wz.i_heats': 'Jak se pojedou rozjížďky sprintu a technicalu. Stačí základ – podrobnosti po kategoriích a náhled kol najdete v záložce disciplíny → Formát.',
  'wz.i_ld': 'Startovní vlny long distance – kdo startuje spolu. Vlny jdou nastavit už teď, před přihláškami; para kategorie se řídí druhem závodu.',
  'wz.i_fees': 'Cena startovného a způsob platby. Tabulka umí zvýhodněné termíny, podkategorie, cenu za disciplínu a druhý ceník v eurech (dole Startovné i v eurech).',
  'wz.i_reg': 'Online přihlášky na webu závodu a údaje správce osobních údajů pro zásady GDPR.',
  'wz.i_done': 'Shrnutí – co je hotové a co ještě zbývá.',
  'wz.no_heats': 'Rozjížďky se teď nenačetly – zkuste to znovu.', 'wz.miss': 'Zbývá doplnit', 'wz.all_ok': '✓ Vše potřebné je vyplněné.',
  'wz.m_events': 'Disciplíny závodu', 'wz.m_fees': 'Startovné (ceník je prázdný)', 'wz.m_gdpr': 'Správce osobních údajů (název a e-mail) pro zásady GDPR', 'wz.m_account': 'Číslo účtu pro platby převodem',
  'wz.k_status': 'Stav závodu', 'wz.k_reg': 'Online přihlášky', 'wz.k_web': 'Web závodu', 'wz.k_form': 'Přihláška',
  'wz.reg_open': 'otevřené', 'wz.reg_off': 'vypnuté', 'wz.reg_status': 'zavřené – závod není ve stavu Přihlášky', 'wz.reg_closed': 'po uzávěrce',
  'wz.open_reg': 'Otevřít přihlášky', 'wz.opened': 'Přihlášky jsou otevřené.', 'wz.copy': 'Kopírovat', 'wz.copied': 'Zkopírováno.',
  'wz.later': 'Den závodu – později', 'wz.l_sched': 'Harmonogram – pořadí a časy rozjížděk', 'wz.l_pins': 'Long distance → PINy časomíry pro lidi na startu a v cíli',
  'wz.l_access': 'Nastavení → Pořadatelé – kdo dál závod spravuje', 'wz.l_overview': 'Přehled závodu', 'wz.finish': 'Hotovo – na přehled závodu',
}, {
  'wz.title': 'Setup wizard', 'wz.back': '← Back', 'wz.next': 'Continue →', 'wz.skip': 'Skip →', 'wz.save_next': 'Save and continue →', 'wz.step': 'Step {i} of {n}',
  'wz.s_race': 'Race', 'wz.s_heats': 'Heats', 'wz.s_ld': 'Long distance', 'wz.s_fees': 'Fees', 'wz.s_reg': 'Registration', 'wz.s_done': 'Done',
  'wz.i_race': 'Basic details competitors see in the calendar and on the race website, the events of the race and, for a multi-day race, which day each event is held (the entry fee depends on it).',
  'wz.i_heats': 'How sprint and technical heats are run. The basics are enough – per-category details and the round preview are in the event tab → Format.',
  'wz.i_ld': 'Long distance start waves – who starts together. Waves can be set now, before entries; para categories follow the race type.',
  'wz.i_fees': 'Entry fee and payment. The table handles early-bird dates, subcategories, price per event and a second price list in euro (Entry fees also in euro below).',
  'wz.i_reg': 'Online registration on the race website and the data controller details for the privacy policy.',
  'wz.i_done': 'Summary – what is done and what is left.',
  'wz.no_heats': 'Heats did not load – try again.', 'wz.miss': 'Still to fill in', 'wz.all_ok': '✓ Everything needed is filled in.',
  'wz.m_events': 'Race events', 'wz.m_fees': 'Entry fee (the price list is empty)', 'wz.m_gdpr': 'Data controller (name and e-mail) for the privacy policy', 'wz.m_account': 'Bank account for transfers',
  'wz.k_status': 'Race status', 'wz.k_reg': 'Online registration', 'wz.k_web': 'Race website', 'wz.k_form': 'Entry form',
  'wz.reg_open': 'open', 'wz.reg_off': 'off', 'wz.reg_status': 'closed – the race is not in the Registration status', 'wz.reg_closed': 'deadline passed',
  'wz.open_reg': 'Open registration', 'wz.opened': 'Registration is open.', 'wz.copy': 'Copy', 'wz.copied': 'Copied.',
  'wz.later': 'Race day – later', 'wz.l_sched': 'Schedule – order and times of heats', 'wz.l_pins': 'Long distance → timing PINs for people at the start and finish',
  'wz.l_access': 'Settings → Organisers – who else manages the race', 'wz.l_overview': 'Race overview', 'wz.finish': 'Done – to the race overview',
});

type Step = 'race' | 'heats' | 'ld' | 'fees' | 'reg' | 'done';
const ICON: Record<Step, string> = { race: '🏁', heats: '🏆', ld: '🌊', fees: '💳', reg: '✍', done: '✅' };
const HEAT = ['S', 'T', 'PS', 'PT'], LONG = ['L', 'PL'];

export function WizardPage({ race, setRace, onSaved }: { race: Race; setRace: (r: Race) => void; onSaved: () => void }) {
  const codes = race.events.map(e => e.code);
  const steps: Step[] = ['race', ...(codes.some(c => HEAT.includes(c)) ? ['heats' as const] : []), ...(codes.some(c => LONG.includes(c)) ? ['ld' as const] : []), 'fees', 'reg', 'done'];
  const [k, setK] = useState<Step>(() => (sessionStorage.getItem('sup2-wz-' + race.id) as Step) || 'race');
  const cur: Step = steps.includes(k) ? k : 'race';
  const i = steps.indexOf(cur);
  const go = (s: Step) => { setK(s); try { sessionStorage.setItem('sup2-wz-' + race.id, s); } catch { /* */ } window.scrollTo(0, 0); };
  const next = () => { if (i < steps.length - 1) go(steps[i + 1]); };
  const back = () => { if (i > 0) go(steps[i - 1]); };
  // po uložení: načíst závod znovu (nastavení, disciplíny) a pokračovat
  const reload = () => call('raceGet', { race_id: race.id }).then(r => { setRace(r); onSaved(); }).catch(toastErr);
  const savedNext = () => { reload(); next(); };
  return (
    <div class="stack" id="wizard">
      <ol class="wz-steps" aria-label={t('wz.title')}>{steps.map((s, n) => (
        <li class={(s === cur ? 'on' : '') + (n < i ? ' done' : '')}><button type="button" data-wz={s} aria-current={s === cur ? 'step' : undefined} onClick={() => go(s)}>
          <span class="wz-ic" aria-hidden="true">{n < i ? '✓' : ICON[s]}</span><span>{t('wz.s_' + s)}</span></button></li>))}</ol>
      <section class="card stack wz-card" data-step={cur}>
        <div class="row"><h2 class="grow" style={{ margin: 0 }}>{ICON[cur]} {t('wz.s_' + cur)}</h2><span class="small muted">{t('wz.step', { i: i + 1, n: steps.length })}</span></div>
        <p class="muted" style={{ margin: 0 }}>{t('wz.i_' + cur)}</p>
      </section>
      {cur === 'race' ? <div class="card"><RaceForm race={race} wizard saveLabel={t('wz.save_next')} onSaved={r => { setRace(r); onSaved(); next(); }} /></div>
        : cur === 'heats' ? <HeatsStep race={race} />
        : cur === 'ld' ? <LdStep race={race} />
        : cur === 'fees' ? <RegSettings key="fees" race={race} part="fees" saveLabel={t('wz.save_next')} onSaved={savedNext} />
        : cur === 'reg' ? <RegSettings key="reg" race={race} part="reg" saveLabel={t('wz.save_next')} onSaved={savedNext} />
        : <DoneStep race={race} setRace={setRace} onSaved={onSaved} goStep={go} />}
      <div class="row wz-nav">
        {i > 0 && <Button onClick={back} id="wz-back">{t('wz.back')}</Button>}
        <span class="grow" />
        {cur === 'done' ? <a class="btn primary" href={`#race/${race.id}/overview`} id="wz-finish" onClick={() => { try { sessionStorage.removeItem('sup2-wz-' + race.id); } catch { /* */ } }}>{t('wz.finish')}</a>
          : <Button onClick={next} id="wz-next">{cur === 'heats' || cur === 'ld' ? t('wz.next') : t('wz.skip')}</Button>}
      </div>
    </div>
  );
}

function HeatsStep({ race }: { race: Race }) {
  const [hs, setHs] = useState<Ret<'heatsState'>['heats'] | null>(null);
  const load = () => call('heatsState', { race_id: race.id }).then(r => setHs(r.heats)).catch(toastErr);
  useEffect(() => { load(); }, [race.id]);
  if (!hs) return null;
  if (!hs.length) return <div class="card muted">{t('wz.no_heats')}</div>;
  return <>{hs.map(ev => <section class="card stack" data-wz-ev={ev.code}><h3 style={{ margin: 0 }}>{(lang.value === 'en' && ev.name_en) || ev.name}</h3>
    <FormatForm key={ev.id + JSON.stringify(ev.base)} race={race} ev={ev} onSaved={load} /></section>)}</>;
}

function LdStep({ race }: { race: Race }) {
  const [st, setSt] = useState<Ret<'timingState'> | null>(null);
  const load = () => call('timingState', { race_id: race.id }).then(setSt).catch(toastErr);
  useEffect(() => { load(); }, [race.id]);
  if (!st) return null;
  return <>{st.events.filter(e => e.kind === 'wave').map(ev => <section class="card stack" data-wz-ev={ev.code}><h3 style={{ margin: 0 }}>{(lang.value === 'en' && ev.name_en) || ev.name}</h3>
    <WavesEditor key={ev.id + JSON.stringify(ev.cat_waves)} race={race} ev={ev} onSaved={load} /></section>)}</>;
}

type Settings = { reg_online?: boolean; reg_until?: string; gdpr?: { org?: string; email?: string }; fees?: { table?: Record<string, Record<string, (number | null)[]>>; account?: string; default_pay?: string } };

function DoneStep({ race, setRace, onSaved, goStep }: { race: Race; setRace: (r: Race) => void; onSaved: () => void; goStep: (s: Step) => void }) {
  const [ov, setOv] = useState<Ret<'raceOverview'> | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => { call('raceOverview', { race_id: race.id }).then(setOv).catch(() => {}); }, [race.id, race.status]);
  const s = race.settings as Settings;
  const hasFee = Object.values(s.fees?.table ?? {}).some(d => Object.values(d).some(v => v.some(x => x !== null && String(x) !== '')));
  const miss: [string, Step][] = [];
  if (!race.events.length) miss.push([t('wz.m_events'), 'race']);
  if (!hasFee) miss.push([t('wz.m_fees'), 'fees']);
  if (hasFee && !s.fees?.account && s.fees?.default_pay === 'online') miss.push([t('wz.m_account'), 'fees']);
  if (s.reg_online && (!s.gdpr?.org || !s.gdpr?.email)) miss.push([t('wz.m_gdpr'), 'reg']);
  const web = new URL('zavod.php?z=' + encodeURIComponent(race.slug), new URL('./', location.href)).href;
  const form = regLink(race.slug);
  const copy = (x: string) => navigator.clipboard?.writeText(x).then(() => toast(t('wz.copied'))).catch(() => {});
  // Otevřít přihlášky: stav závodu Přihlášky + zapnuté online přihlášky
  const openReg = async () => {
    setBusy(true);
    try {
      let r = race;
      if (race.status !== 'reg') {
        const d = race.settings as { description?: string; public_url?: string };
        r = await call('raceUpdate', { race_id: race.id, name: race.name, name_en: race.name_en ?? '', place: race.place ?? '', country: race.country, date_from: race.date_from,
          date_to: race.date_to ?? '', status: 'reg', events: race.events.map(e => e.code) as ('S' | 'T' | 'L')[], description: d.description ?? '', public_url: d.public_url ?? '' });
        setRace(r);
      }
      if (!s.reg_online) { toast(t('wz.reg_off'), { err: true }); goStep('reg'); return; }
      toast(t('wz.opened')); onSaved();
    } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  const reg = ov?.reg;
  return (
    <section class="card stack" id="wz-done">
      {miss.length ? <div class="banner warn" id="wz-miss"><b>{t('wz.miss')}:</b><ul style={{ margin: '6px 0 0 18px' }}>{miss.map(([l, st]) => <li><a href="#" onClick={e => { e.preventDefault(); goStep(st); }}>{l}</a></li>)}</ul></div>
        : <div class="banner good" id="wz-ok">{t('wz.all_ok')}</div>}
      <dl class="kv">
        <dt>{t('wz.k_status')}</dt><dd><span class="badge">{t('st.' + race.status)}</span></dd>
        <dt>{t('wz.k_reg')}</dt><dd id="wz-reg">{reg?.open ? <span class="badge good">{t('wz.reg_open')}</span>
          : <><span class="badge">{t(reg?.why === 'status' ? 'wz.reg_status' : reg?.why === 'closed' ? 'wz.reg_closed' : 'wz.reg_off')}</span>{' '}
            {reg?.why !== 'closed' && <Button size="small" variant="primary" busy={busy} id="wz-open" onClick={openReg}>{t('wz.open_reg')}</Button>}</>}</dd>
        <dt>{t('wz.k_web')}</dt><dd><a href={web} target="_blank" rel="noopener">{web}</a> <Button size="small" onClick={() => copy(web)}>{t('wz.copy')}</Button></dd>
        <dt>{t('wz.k_form')}</dt><dd><a href={form} target="_blank" rel="noopener">{form}</a> <Button size="small" onClick={() => copy(form)}>{t('wz.copy')}</Button></dd>
      </dl>
      <h3 style={{ margin: '6px 0 0' }}>{t('wz.later')}</h3>
      <ul class="small" style={{ margin: '0 0 0 18px' }}>
        {race.events.some(e => HEAT.includes(e.code)) && <li><a href={`#race/${race.id}/schedule`}>{t('wz.l_sched')}</a></li>}
        {race.events.some(e => LONG.includes(e.code)) && <li><a href={`#race/${race.id}/ld`}>{t('wz.l_pins')}</a></li>}
        <li><a href={`#race/${race.id}/settings/access`}>{t('wz.l_access')}</a></li>
      </ul>
    </section>
  );
}
