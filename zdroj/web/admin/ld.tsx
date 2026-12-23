import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, toast, toastErr } from '../shared/ui';
import type { Race } from './races';
import { hasParts, ldPart } from '../shared/ldpart';
import { LdControl } from './ldcontrol';

/** Záložka Long distance: vlny podle kategorií, PINy časomíry, odkaz do časomíry a průběžné výsledky. */
type St = Ret<'timingState'>;


export function LdTab({ race }: { race: Race }) {
  const [st, setSt] = useState<St | null>(null);
  const load = () => call('timingState', { race_id: race.id }).then(setSt).catch(toastErr);
  useEffect(() => { load(); const iv = setInterval(load, 5000); return () => clearInterval(iv); }, [race.id]);
  if (!st) return null;
  const lds = st.events.filter(e => e.kind === 'wave');
  if (!lds.length) return <div class="banner warn">{t('ld.none')}</div>;
  // 2.9.50: odkaz na mobilní časomíru je v Přehledu závodu, PINy v Nastavení → PINy
  return (
    <div class="stack">
      {lds.map(ev => <EventCard race={race} ev={ev} onSaved={load} />)}
    </div>
  );
}

/**
 * Vlny disciplíny (2.8.15: samostatně – i v průvodci): všechny kategorie disciplíny včetně těch bez přihlášených; para kategorie
 * se nevolí (2.8.12 – v para závodě vlastní start, v běžném se Sportem).
 */
export function WavesEditor({ race, ev, onSaved }: { race: Race; ev: St['events'][number]; onSaved: () => void }) {
  const prone = ev.code === 'PL';
  const cats: [string, { name: string; wave: number; n: number }][] = race.categories.filter(c => c.prone === prone)
    .map(c => [c.id, { name: (lang.value === 'en' && c.name_en) || c.name, wave: ev.cat_waves[c.id] ?? 1, n: ev.rows.filter(r => r.cat === c.id).length }]);
  // 2.8.12: para kategorie – v para závodě vlastní start (vlna za ostatními), v běžném závodě se Sportem; vlna se pro ně nevolí
  const paraFixed = (id: string) => !!ev.para_wave && !!race.categories.find(c => c.id === id)?.para;
  const [waves, setWaves] = useState<Record<string, number>>(() => Object.fromEntries(cats.map(([id, c]) => [id, c.wave])));
  const [busy, setBusy] = useState(false);
  const started = ev.waves.some(w => w.start !== null);
  const dirty = cats.some(([id, c]) => waves[id] !== c.wave);
  const save = async () => {
    setBusy(true);
    try { await call('ldWavesSave', { race_id: race.id, event_id: ev.id, waves: Object.entries(waves).filter(([id]) => !paraFixed(id)).map(([category_id, wave]) => ({ category_id, wave })) }); toast(t('saved')); onSaved(); }
    catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  return (
    <div class="stack">
      <h3 class="display-xs" style={{ margin: 0 }}>{t('ld.waves')}</h3>
      {started && <div class="banner warn small">{t('ld.waves_started')}</div>}
      <div class="tablewrap"><table class="table" id={'ld-waves-' + ev.code}>
        <thead><tr><th>{t('ld.cat')}</th><th class="num">{t('ld.n')}</th><th>{t('ld.wave')}</th></tr></thead>
        <tbody>{cats.map(([id, c]) => <tr><td>{c.name}</td><td class="num">{c.n}</td>
          <td>{paraFixed(id) ? <span class="small" data-cat={c.name}><b>{c.wave}</b> · <span class="muted">{t(ev.para_wave === 'own' ? 'ld.para_own' : 'ld.para_sport')}</span></span>
            : <select data-cat={c.name} value={waves[id]} onInput={e => setWaves({ ...waves, [id]: +(e.target as HTMLSelectElement).value })}>
            {[1, 2, 3, 4, 5, 6, 7, 8, 9].map(n => <option value={n}>{n}</option>)}</select>}</td></tr>)}</tbody></table></div>
      <div class="row small muted">{ev.waves.map(w => <span>{t('ld.wave_n', { n: w.wave })}: {w.start !== null ? t('ld.started', { t: new Date(w.start).toLocaleTimeString('cs-CZ') }) : t('ld.not_started')}</span>)}</div>
      <div class="actions"><Button variant="primary" busy={busy} disabled={!dirty} onClick={save} id={'ld-waves-save-' + ev.code}>{t('save')}</Button></div>
    </div>
  );
}


function EventCard({ race, ev: ev0, onSaved }: { race: Race; ev: St['events'][number]; onSaved: () => void }) {
  // 2.8.21: para závod – para long se obsluhuje samostatně v záložce Para (vlastní start i ukončení), tady jen hlavní long
  const split = hasParts(ev0);
  const ev = ldPart(ev0, 'main');
  const done = ev.rows.filter(r => r.state === 'done');
  const started = ev.waves.some(w => w.start !== null);
  return (
    <div class="card stack" data-ld={ev.code}>
      <div class="row"><h2 class="grow display-s">{(lang.value === 'en' && ev.name_en) || ev.name}</h2>
        <span class="small muted">{t('ld.counts', { a: ev.rows.length, c: ev.rows.filter(r => r.state === 'course').length, d: done.length })}</span>
        {ev.closed && <span class="badge good">{t('ld.closed')}</span>}</div>
      {/* 2.8.20: start, cíl, časy bez čísla a výsledky přímo v administraci (jako 0.21); vlny sbalené, když už se jede */}
      <details class="ld-wavecfg" open={!started}><summary><b>⚙ {t('ld.waves')}</b></summary>
        <WavesEditor key={JSON.stringify(ev.cat_waves)} race={race} ev={ev} onSaved={onSaved} /></details>
      {split && <div class="banner small row" id="ld-para-note"><span class="grow">{t('ld.para_apart')}</span>
        <Button size="small" onClick={() => { location.hash = `#race/${race.id}/para/L`; }}>{t('ld.para_open')}</Button></div>}
      <LdControl race={race} ev={ev0} part={split ? 'main' : undefined} onChanged={onSaved} />
    </div>
  );
}

addTexts({
  'race.ld': 'Long distance', 'ld.none': 'Závod nemá disciplínu long distance.', 'ld.app': 'Mobilní časomíra', 'ld.app_hint': 'Otevřete v telefonu (účtem nebo PINem). Funguje i bez signálu – zápisy se odešlou, až bude spojení.',
  'ld.open': 'Otevřít časomíru', 'ld.counts': '{a} závodníků · na trati {c} · v cíli {d}', 'ld.closed': 'ukončeno', 'ld.waves': 'Vlny', 'ld.para_own': 'para závod – vlastní start', 'ld.para_apart': 'Para long distance jede samostatně – start, cíl i ukončení najdete v záložce Para.', 'ld.para_open': 'Otevřít Para →', 'ld.para_sport': 'se Sportem', 'ld.waves_started': 'Některá vlna už odstartovala – změna vlny přesune závodníka i s jeho startem.',
  'ld.cat': 'Kategorie', 'ld.n': 'Počet', 'ld.wave': 'Vlna', 'ld.wave_n': 'Vlna {n}', 'ld.started': 'start {t}', 'ld.not_started': 'neodstartovala',
  'ld.results': 'Výsledky', 'ld.no_results': 'Zatím nikdo v cíli.', 'ld.bib': 'Číslo', 'ld.name': 'Jméno', 'ld.club': 'Klub', 'ld.time': 'Čas', 'ld.pen': 'Penalizace', 'ld.result': 'Výsledek',
}, {
  'race.ld': 'Long distance', 'ld.none': 'The race has no long distance event.', 'ld.app': 'Mobile timing', 'ld.app_hint': 'Open on a phone (account or PIN). Works offline – records are sent when online.',
  'ld.open': 'Open timing', 'ld.counts': '{a} competitors · on course {c} · finished {d}', 'ld.closed': 'closed', 'ld.waves': 'Waves', 'ld.para_own': 'para race – own start', 'ld.para_apart': 'Para long distance runs separately – start, finish and closing are in the Para tab.', 'ld.para_open': 'Open Para →', 'ld.para_sport': 'with Sport', 'ld.waves_started': 'A wave has already started – changing the wave moves the competitor with its start.',
  'ld.cat': 'Category', 'ld.n': 'Count', 'ld.wave': 'Wave', 'ld.wave_n': 'Wave {n}', 'ld.started': 'start {t}', 'ld.not_started': 'not started',
  'ld.results': 'Results', 'ld.no_results': 'Nobody finished yet.', 'ld.bib': 'Bib', 'ld.name': 'Name', 'ld.club': 'Club', 'ld.time': 'Time', 'ld.pen': 'Penalty', 'ld.result': 'Result',
});
