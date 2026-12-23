import { useEffect, useState } from 'preact/hooks';
import qrcode from 'qrcode-generator';
import { call, type Ret } from '../shared/api';
import { addTexts, t } from '../shared/i18n';
import { ulid } from '../shared/ulid';
import { Button, Field, fieldErrors, Sheet, toast, toastErr } from '../shared/ui';
import { LangSwitch, reload, status } from './store';
import type { Race } from './races';

/**
 * Závod bez internetu a víc zařízení: místní instalace notebooku z balíčku, záložka Zařízení (telefony, adresy notebooku s QR,
 * kontrola zápisů, převzetí do notebooku a vrácení výsledků).
 */
const b64 = (buf: ArrayBuffer) => { let s = ''; const a = new Uint8Array(buf); for (let i = 0; i < a.length; i += 0x8000) s += String.fromCharCode(...a.subarray(i, i + 0x8000)); return btoa(s); };
const CHUNK = 1_500_000;
export async function uploadChunks<R>(file: File, send: (i: number, total: number, data: string) => Promise<R>, progress?: (p: number) => void): Promise<R> {
  const total = Math.max(1, Math.ceil(file.size / CHUNK));
  let r: R | undefined;
  for (let i = 0; i < total; i++) { r = await send(i, total, b64(await file.slice(i * CHUNK, (i + 1) * CHUNK).arrayBuffer())); progress?.(Math.round((i + 1) / total * 100)); }
  return r!;
}
function download(name: string, data: string) {
  const bin = atob(data); const a = new Uint8Array(bin.length);
  for (let i = 0; i < bin.length; i++) a[i] = bin.charCodeAt(i);
  const url = URL.createObjectURL(new Blob([a], { type: 'application/gzip' }));
  const el = document.createElement('a'); el.href = url; el.download = name; document.body.appendChild(el); el.click(); el.remove();
  setTimeout(() => URL.revokeObjectURL(url), 5000);
}
const dt = (sec: number | null) => sec ? new Date(sec * 1000).toLocaleString('cs-CZ', { day: 'numeric', month: 'numeric', hour: '2-digit', minute: '2-digit' }) : '';

/** Instalace notebooku z balíčku převzetí (na stránce instalace). */
export function LocalInstall({ onBack }: { onBack: () => void }) {
  const [pkg, setPkg] = useState<Ret<'localUpload'> | null>(null);
  const [pct, setPct] = useState<number | null>(null);
  const [f, setF] = useState({ name: '', email: '', password: '' });
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const up = async (file: File) => {
    try { setPct(0); const r = await uploadChunks(file, (index, total, data) => call('localUpload', { index, total, data }), setPct); setPkg(r); }
    catch (e) { toastErr(e); } finally { setPct(null); }
  };
  const submit = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErrs({});
    try { await call('localInstall', f); await reload(); } catch (er) { setErrs(fieldErrors(er)); toastErr(er); } finally { setBusy(false); }
  };
  return (
    <form class="card stack authcard" onSubmit={submit} id="local-install">
      <div class="row"><h1 class="grow">{t('loc.title')}</h1><LangSwitch /></div>
      <p class="muted">{t('loc.lead')}</p>
      <label class="field"><span>{t('loc.file')}</span><input type="file" name="pkg" accept=".sup2zavod" onChange={e => { const x = (e.target as HTMLInputElement).files?.[0]; if (x) up(x); }} /></label>
      {pct !== null && <p class="small muted">{t('imp.uploading', { p: pct })}</p>}
      {pkg && <div class="banner good" id="loc-pkg">{t('loc.pkg', { r: pkg.race, p: pkg.persons, e: pkg.entries })}{!pkg.same_version && <div class="warn-text">{t('loc.version', { v: pkg.version })}</div>}</div>}
      {pkg && <>
        <Field label={t('f.name')} name="name" value={f.name} onInput={v => setF({ ...f, name: v })} error={errs.name} required />
        <Field label={t('f.email')} name="email" type="email" value={f.email} onInput={v => setF({ ...f, email: v })} error={errs.email} required />
        <Field label={t('f.password')} name="password" type="password" value={f.password} onInput={v => setF({ ...f, password: v })} error={errs.password} required autoComplete="new-password" />
        <Button type="submit" variant="primary" busy={busy}>{t('loc.go')}</Button>
      </>}
      <Button variant="link" onClick={onBack}>← {t('loc.back')}</Button>
    </form>
  );
}

/** Pruh nahoře v místní instalaci a u převzatého závodu. */
export function LocalBar() {
  const l = status.value?.local;
  if (!l) return null;
  return <div class="banner info localbar" id="localbar">💻 {t('loc.bar', { n: l.name })} <a href={'#race/' + l.race_id + '/devices'}>{t('loc.bar_link')}</a></div>;
}

function Qr({ text }: { text: string }) {
  const q = qrcode(0, 'M'); q.addData(text); q.make();
  return <span class="qr" dangerouslySetInnerHTML={{ __html: q.createSvgTag({ cellSize: 3, margin: 2, scalable: true }) }} />;
}

let device = '';
function dev() {
  try { device ||= localStorage.getItem('sup2-admin-device') || ''; } catch { /* bez úložiště */ }
  if (!device) { device = ulid(); try { localStorage.setItem('sup2-admin-device', device); } catch { /* bez úložiště */ } }
  return device;
}

/** Záložka Zařízení: telefony a adresy, kontrola zápisů, závod bez internetu. */
export function DevicesTab({ race, onChanged }: { race: Race; onChanged: () => void }) {
  const [devs, setDevs] = useState<Ret<'timingDevices'>>([]);
  const [checks, setChecks] = useState<Ret<'timingChecks'>>([]);
  const [info, setInfo] = useState<Ret<'offlineInfo'> | null>(null);
  const [net, setNet] = useState<Ret<'localInfo'> | null>(null);
  const [conf, setConf] = useState<'checkout' | 'cancel' | 'import' | null>(null);
  const [word, setWord] = useState('');
  const [pct, setPct] = useState<number | null>(null);
  const load = () => {
    call('timingDevices', { race_id: race.id }).then(setDevs).catch(toastErr);
    call('timingChecks', { race_id: race.id }).then(setChecks).catch(toastErr);
    call('offlineInfo', { race_id: race.id }).then(setInfo).catch(toastErr);
    call('localInfo').then(setNet).catch(() => {});
  };
  useEffect(() => { load(); }, [race.id]);
  const isLocal = !!info?.local;
  const base = (h: string) => new URL('casomira.php', h).href;
  const urls = isLocal && net ? net.ips.map(ip => base(`http://${ip}:${net.port}/`)) : [base(location.href)];
  const voidIt = async (c: Ret<'timingChecks'>[number]) => {
    try {
      const r = await call('timingPush', { race_id: race.id, device: { id: dev(), name: 'admin' }, events: [{ id: ulid(), event_id: c.event_id, type: 'void', at_raw: Date.now(), offset: 0, seq: 0, entrant_id: null, start_id: null, data: { ref: c.id } }] });
      toast(r.results[0].msg || t('tm.undone')); load();
    } catch (e) { toastErr(e); }
  };
  const checkout = async () => {
    try { const r = await call('offlineCheckout', { race_id: race.id }); download(r.name, r.data); toast(t('off.done_checkout')); setConf(null); load(); onChanged(); } catch (e) { toastErr(e); }
  };
  const back = async () => { try { const r = await call('offlineReturn', { race_id: race.id }); download(r.name, r.data); toast(t('off.done_return')); } catch (e) { toastErr(e); } };
  const up = async (file: File) => {
    try { setPct(0); await uploadChunks(file, (index, total, data) => call('offlineUpload', { race_id: race.id, index, total, data }), setPct); load(); } catch (e) { toastErr(e); } finally { setPct(null); }
  };
  const go = async () => {
    try {
      if (conf === 'cancel') { await call('offlineCancel', { race_id: race.id, confirm: word }); toast(t('off.cancelled')); }
      else if (conf === 'import') { const r = await call('offlineImport', { race_id: race.id, confirm: word }); toast(t('off.imported', { e: r.entries_new ?? 0, v: r.events_new ?? 0 })); }
      setConf(null); setWord(''); load(); onChanged();
    } catch (e) { toastErr(e); }
  };
  return (
    <div class="stack" id="devices">
      <div class="card stack">
        <h2 style={{ margin: 0 }}>{t('dev.phones')}</h2>
        <p class="small muted" style={{ margin: 0 }}>{isLocal ? t('dev.local_hint') : t('dev.online_hint')}</p>
        <div class="row wrap" id="dev-urls">{urls.map(u => <div class="dev-url"><Qr text={u} /><a href={u} target="_blank" rel="noopener">{u}</a></div>)}
          {isLocal && net && !net.ips.length && <div class="banner warn small">{t('dev.no_ip')}</div>}</div>
        {devs.length > 0 && <div class="tablewrap"><table class="table" id="dev-list">
          <thead><tr><th>{t('dev.device')}</th><th>{t('dev.who')}</th><th class="num">{t('dev.records')}</th><th>{t('dev.last')}</th></tr></thead>
          <tbody>{devs.map(d => <tr><td>{d.name}</td><td class="small">{d.user ?? ''}</td><td class="num">{d.events}</td><td class="small">{dt(d.last_sync)}</td></tr>)}</tbody></table></div>}
      </div>
      <div class="card stack" id="dev-checks">
        <h2 style={{ margin: 0 }}>{t('dev.checks')} {checks.length > 0 && <span class="badge warn">{checks.length}</span>}</h2>
        <p class="small muted" style={{ margin: 0 }}>{t('dev.checks_hint')}</p>
        {!checks.length ? <p class="muted small">{t('dev.no_checks')}</p> : <div class="tablewrap"><table class="table">
          <thead><tr><th>{t('dev.time')}</th><th>{t('dev.event')}</th><th>{t('dev.device')}</th><th>{t('dev.what')}</th><th /></tr></thead>
          <tbody>{checks.map(c => <tr data-check={c.id}><td class="nowrap small">{new Date(c.at).toLocaleTimeString('cs-CZ')}</td><td class="small">{c.event}</td><td class="small">{c.device}</td>
            <td>{c.msg}</td><td><Button size="small" onClick={() => voidIt(c)}>{t('dev.void')}</Button></td></tr>)}</tbody></table></div>}
      </div>
      <div class="card stack" id="dev-offline">
        <h2 style={{ margin: 0 }}>{t('off.title')}</h2>
        {isLocal ? <>
          <p class="small">{t('off.local_text', { s: info!.local!.src || '—', d: dt(info!.local!.at) })}</p>
          <div class="row"><Button variant="primary" onClick={back} id="off-return">⬇ {t('off.return')}</Button></div>
          <p class="small muted" style={{ margin: 0 }}>{t('off.return_hint')}</p>
        </> : info && !info.locked ? <>
          <p class="small">{t('off.lead')}</p>
          <div class="row"><Button variant="primary" onClick={() => setConf('checkout')} id="off-checkout">💻 {t('off.checkout')}</Button></div>
        </> : info && <>
          <div class="banner warn">{t('off.locked', { b: info.lock_by ?? '', d: dt(info.lock_at) })}</div>
          <div class="row"><Button onClick={checkout} id="off-again">⬇ {t('off.again')}</Button><span class="grow" />
            <Button variant="danger" onClick={() => { setWord(''); setConf('cancel'); }} id="off-cancel">{t('off.cancel')}</Button></div>
          <label class="field"><span>{t('off.upload')}</span><input type="file" name="ret" accept=".sup2zavod" onChange={e => { const x = (e.target as HTMLInputElement).files?.[0]; if (x) up(x); }} /></label>
          {pct !== null && <p class="small muted">{t('imp.uploading', { p: pct })}</p>}
          {info.file_error && <div class="banner bad small">{info.file_error}</div>}
          {info.file && <div class="stack" id="off-preview">
            <div class="banner info small">{t('off.preview', { d: dt(info.file.created_at), e: info.file.entries, en: info.file.entries_new, p: info.file.persons_new, v: info.file.events, vn: info.file.events_new, s: info.file.starts, tm: info.file.teams })}
              {!info.file.same_version && <div class="warn-text">{t('loc.version', { v: info.file.version })}</div>}</div>
            <div class="row"><Button variant="primary" onClick={() => { setWord(''); setConf('import'); }} id="off-import">{t('off.import')}</Button></div>
          </div>}
        </>}
      </div>
      {conf === 'checkout' && <Sheet title={t('off.checkout')} onClose={() => setConf(null)} actions={<><Button onClick={() => setConf(null)}>{t('cancel')}</Button><Button variant="primary" onClick={checkout} id="off-checkout-go">{t('off.checkout_go')}</Button></>}>
        <p>{t('off.checkout_text')}</p></Sheet>}
      {(conf === 'cancel' || conf === 'import') && <Sheet title={t(conf === 'cancel' ? 'off.cancel' : 'off.import')} onClose={() => setConf(null)}
        actions={<><Button onClick={() => setConf(null)}>{t('cancel')}</Button><Button variant={conf === 'cancel' ? 'danger' : 'primary'} onClick={go} id="off-go">{t('tm.confirm')}</Button></>}>
        <p>{t(conf === 'cancel' ? 'off.cancel_text' : 'off.import_text')}</p>
        <Field label={t('off.type', { w: conf === 'cancel' ? 'ZRUŠIT' : 'NAHRÁT' })} name="confirm" value={word} onInput={setWord} />
      </Sheet>}
    </div>
  );
}

addTexts({
  'loc.title': 'Notebook – závod bez internetu', 'loc.lead': 'Nahrajte balíček převzetí závodu (soubor .sup2zavod z online aplikace: závod → Zařízení → Převzít do notebooku). Aplikace se nainstaluje jen s tímto závodem.',
  'loc.file': 'Balíček závodu', 'loc.pkg': 'Závod {r}: {e} přihlášek, evidence {p} osob.', 'loc.version': 'Balíček je z verze {v} – na notebooku a online mějte stejnou verzi.',
  'loc.go': 'Založit závod na notebooku', 'loc.back': 'Běžná instalace', 'loc.install_link': 'Notebook: založit z balíčku závodu…',
  'loc.bar': 'Místní závod na notebooku: {n}. Po závodě vraťte výsledky online.', 'loc.bar_link': 'Zařízení a vrácení',
  'race.devices': 'Zařízení', 'dev.phones': 'Telefony a časomíra', 'dev.online_hint': 'Časomíra v telefonu (přihlášení PINem nebo účtem):',
  'dev.local_hint': 'Telefony připojte na Wi-Fi notebooku (nebo stejnou síť) a otevřete adresu (nebo naskenujte QR). Při prvním spuštění povolte ve Windows přístup aplikace PHP k síti.',
  'dev.no_ip': 'Notebook nemá adresu v místní síti – připojte ho k Wi-Fi nebo zapněte hotspot.', 'dev.device': 'Zařízení', 'dev.who': 'Kdo', 'dev.records': 'Zápisů', 'dev.last': 'Naposledy',
  'dev.checks': 'Kontrola zápisů', 'dev.checks_hint': 'Zápisy, které se srazily s jiným (dva telefony zapsaly tentýž dojezd, dvojí start…). Platí dřívější zápis; ostatní jsou tu ke kontrole.',
  'dev.no_checks': 'Žádné kolize.', 'dev.time': 'Čas', 'dev.event': 'Disciplína', 'dev.what': 'Co se stalo', 'dev.void': 'Zrušit zápis',
  'off.locked_short': 'Závod je převzatý do notebooku – online jde jen číst. Výsledky nahrajete v záložce', 'off.title': 'Závod bez internetu (notebook)', 'off.lead': 'Celý závod jde vést na notebooku bez internetu (telefony se připojí přes Wi-Fi notebooku). Po převzetí se závod online zamkne jen pro čtení.',
  'off.checkout': 'Převzít do notebooku', 'off.checkout_go': 'Převzít a stáhnout', 'off.checkout_text': 'Stáhne se balíček závodu pro notebook. Online se závod zamkne jen pro čtení a online přihláška se zavře, dokud nenahrajete výsledky z notebooku nebo převzetí nezrušíte.',
  'off.done_checkout': 'Balíček stažen – závod je online zamčený.', 'off.locked': 'Závod je převzatý do notebooku ({b}, {d}) – online jen čtení.', 'off.again': 'Stáhnout balíček znovu',
  'off.cancel': 'Zrušit převzetí', 'off.cancel_text': 'Závod se odemkne bez dat z notebooku. Balíček s výsledky z notebooku pak už nepůjde nahrát.', 'off.cancelled': 'Převzetí zrušeno.',
  'off.upload': 'Nahrát výsledky z notebooku (…-vysledky-….sup2zavod)', 'off.import': 'Nahrát výsledky', 'off.type': 'Pro potvrzení napište {w}',
  'off.preview': 'Balíček z {d}: přihlášek {e} (nových {en}), nových osob {p}, zápisů měření {v} (nových {vn}), rozjížděk {s}, týmů {tm}.',
  'off.import_text': 'Složení závodu (přihlášky, rozjížďky, týmy, nastavení) se nahradí stavem z notebooku, zápisy měření a záznam změn se připojí, nové osoby se napojí na evidenci. Závod se odemkne.',
  'off.imported': 'Nahráno: nových přihlášek {e}, nových zápisů {v}. Závod je odemčený.',
  'off.local_text': 'Závod převzatý z {s} ({d}).', 'off.return': 'Vrátit závod online (stáhnout výsledky)', 'off.done_return': 'Soubor s výsledky stažen – nahrajte ho v online aplikaci.',
  'off.return_hint': 'Online: závod → Zařízení → Nahrát výsledky z notebooku. Na notebooku můžete pokračovat; nahrajte vždy poslední soubor.',
}, {
  'loc.title': 'Notebook – race without internet', 'loc.lead': 'Upload the race checkout package (.sup2zavod from the online app: race → Devices → Check out to notebook). The app is installed with this race only.',
  'loc.file': 'Race package', 'loc.pkg': 'Race {r}: {e} entries, registry of {p} persons.', 'loc.version': 'The package is from version {v} – use the same version on the notebook and online.',
  'loc.go': 'Set up the race on the notebook', 'loc.back': 'Regular installation', 'loc.install_link': 'Notebook: set up from a race package…',
  'loc.bar': 'Local race on the notebook: {n}. Return the results online after the race.', 'loc.bar_link': 'Devices and return',
  'race.devices': 'Devices', 'dev.phones': 'Phones and timing', 'dev.online_hint': 'Timing on a phone (sign in with a PIN or account):',
  'dev.local_hint': 'Connect phones to the notebook Wi-Fi (or the same network) and open the address (or scan the QR). On first start allow PHP network access in Windows.',
  'dev.no_ip': 'The notebook has no local network address – connect it to Wi-Fi or turn on a hotspot.', 'dev.device': 'Device', 'dev.who': 'Who', 'dev.records': 'Records', 'dev.last': 'Last',
  'dev.checks': 'Record check', 'dev.checks_hint': 'Records that collided with another (two phones recorded the same finish, double start…). The earlier one counts; the others are listed here to check.',
  'dev.no_checks': 'No collisions.', 'dev.time': 'Time', 'dev.event': 'Event', 'dev.what': 'What happened', 'dev.void': 'Cancel record',
  'off.locked_short': 'The race is checked out to a notebook – read-only online. Upload the results in the tab', 'off.title': 'Race without internet (notebook)', 'off.lead': 'The whole race can be run on a notebook without internet (phones connect over the notebook Wi-Fi). After checkout the race is read-only online.',
  'off.checkout': 'Check out to notebook', 'off.checkout_go': 'Check out and download', 'off.checkout_text': 'A race package for the notebook is downloaded. Online, the race becomes read-only and online registration closes until you upload the notebook results or cancel the checkout.',
  'off.done_checkout': 'Package downloaded – the race is locked online.', 'off.locked': 'The race is checked out to a notebook ({b}, {d}) – read-only online.', 'off.again': 'Download the package again',
  'off.cancel': 'Cancel checkout', 'off.cancel_text': 'The race is unlocked without notebook data. The notebook results package can no longer be uploaded.', 'off.cancelled': 'Checkout cancelled.',
  'off.upload': 'Upload results from the notebook (…-vysledky-….sup2zavod)', 'off.import': 'Upload results', 'off.type': 'Type {w} to confirm',
  'off.preview': 'Package from {d}: entries {e} (new {en}), new persons {p}, timing records {v} (new {vn}), heats {s}, teams {tm}.',
  'off.import_text': 'The race composition (entries, heats, teams, settings) is replaced by the notebook state, timing records and the change log are appended, new persons are linked to the registry. The race is unlocked.',
  'off.imported': 'Uploaded: new entries {e}, new records {v}. The race is unlocked.',
  'off.local_text': 'Race checked out from {s} ({d}).', 'off.return': 'Return the race online (download results)', 'off.done_return': 'Results file downloaded – upload it in the online app.',
  'off.return_hint': 'Online: race → Devices → Upload results from the notebook. You can keep working on the notebook; always upload the latest file.',
});
