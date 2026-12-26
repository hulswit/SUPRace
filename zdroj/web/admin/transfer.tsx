import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { ask, Button, Field, Sheet, toast, toastErr } from '../shared/ui';

/**
 * 2.9.96: Provoz → Přenos závodníků do jiné instalace (jako 0.21): vytvořit soubor, stáhnout, v nové instalaci nahrát,
 * náhled a import (potvrzení slovem PŘENÉST). Import jen do instalace bez závodníků, přihlášek a závodů.
 */
type St = Ret<'transferState'>;
type Pv = Ret<'transferPreview'>;
const CHUNK = 1_500_000;
const K = ['persons', 'clubs', 'memberships', 'consents', 'photos', 'point_systems', 'races', 'results'] as const;

addTexts({
  'tr.title': 'Přenos závodníků do jiné instalace', 'tr.hint': 'Přenese závodníky (s kontakty, souhlasy a fotkami), členství, kluby, bodovací systémy, vzhled, nastavení rankingu a výsledky pro ranking (závody mimo aplikaci a závody v rankingu jako skryté závody mimo aplikaci). Přihlášky, rozjížďky, seriály, uživatelé, PINy a účty závodníků se nepřenášejí. Nejdřív vyčistěte duplicity (Závodníci → Možné duplicity, Kluby).',
  'tr.make': '⬇ Vytvořit soubor přenosu', 'tr.made': 'Soubor přenosu vytvořen: {n}.', 'tr.up': 'Nahrát soubor', 'tr.uploading': 'Nahrávám… {p} %', 'tr.uploaded': 'Soubor nahrán.',
  'tr.none': 'Zatím žádný soubor přenosu.', 'tr.dl': 'Stáhnout', 'tr.pv': 'Náhled a import…', 'tr.del_q': 'Smazat soubor přenosu {n}? Obsahuje kontakty a fotky – po přenosu ho smažte v obou instalacích.',
  'tr.blocked': 'Do této instalace import nejde (už má závodníky, přihlášky nebo závody) – soubor tu jen vytvoříte.', 'tr.up_hint': 'Velký soubor můžete nahrát i přes FTP do složky dat backups/ (objeví se v seznamu).',
  'tr.pv_title': 'Import přenosu', 'tr.from': 'Vytvořeno {d} ve verzi {v}.', 'tr.confirm': 'Pro potvrzení napište PŘENÉST', 'tr.go': 'Importovat',
  'tr.done': 'Přeneseno: {n} závodníků.', 'tr.rank_ok': 'Ranking je shodný se zdrojovou instalací.', 'tr.rank_diff': 'Ranking se od zdrojové instalace liší (u převedených závodů s kvalitou pole se hodnota převzala jako pevná) – zkontrolujte ho.',
  'tr.uploaded_tag': 'nahraný',
  'tr.k_persons': 'Závodníci', 'tr.k_clubs': 'Kluby', 'tr.k_memberships': 'Členství', 'tr.k_consents': 'Souhlasy (historie)', 'tr.k_photos': 'Fotky', 'tr.k_point_systems': 'Bodovací systémy',
  'tr.k_races': 'Závody pro ranking', 'tr.k_results': 'Výsledky', 'tr.k_converted': 'z toho převedené ze závodů v aplikaci',
}, {
  'tr.title': 'Transfer athletes to another installation', 'tr.hint': 'Transfers athletes (with contacts, consents and photos), memberships, clubs, point systems, look, ranking settings and results for the ranking (races outside the app and ranked races as hidden races outside the app). Entries, heats, series, users, PINs and athlete accounts are not transferred. Clean up duplicates first (Athletes → Possible duplicates, Clubs).',
  'tr.make': '⬇ Create transfer file', 'tr.made': 'Transfer file created: {n}.', 'tr.up': 'Upload file', 'tr.uploading': 'Uploading… {p} %', 'tr.uploaded': 'File uploaded.',
  'tr.none': 'No transfer file yet.', 'tr.dl': 'Download', 'tr.pv': 'Preview and import…', 'tr.del_q': 'Delete transfer file {n}? It contains contacts and photos – delete it in both installations after the transfer.',
  'tr.blocked': 'Import is not possible into this installation (it already has athletes, entries or races) – you can only create the file here.', 'tr.up_hint': 'A large file can also be uploaded by FTP into the data folder backups/ (it appears in the list).',
  'tr.pv_title': 'Import transfer', 'tr.from': 'Created {d} in version {v}.', 'tr.confirm': 'To confirm, type PŘENÉST', 'tr.go': 'Import',
  'tr.done': 'Transferred: {n} athletes.', 'tr.rank_ok': 'The ranking matches the source installation.', 'tr.rank_diff': 'The ranking differs from the source installation (converted races with field quality got a fixed value) – please check it.',
  'tr.uploaded_tag': 'uploaded',
  'tr.k_persons': 'Athletes', 'tr.k_clubs': 'Clubs', 'tr.k_memberships': 'Memberships', 'tr.k_consents': 'Consents (history)', 'tr.k_photos': 'Photos', 'tr.k_point_systems': 'Point systems',
  'tr.k_races': 'Races for the ranking', 'tr.k_results': 'Results', 'tr.k_converted': 'of which converted from races in the app',
});

const fmt = (s: number) => new Date(s * 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { day: 'numeric', month: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' });
const size = (b: number) => b > 1e6 ? (b / 1e6).toFixed(1) + ' MB' : Math.ceil(b / 1e3) + ' kB';

export function TransferCard() {
  const [st, setSt] = useState<St | null>(null);
  const [busy, setBusy] = useState(false);
  const [prog, setProg] = useState<number | null>(null);
  const [pv, setPv] = useState<string | null>(null);
  const base = location.pathname.replace(/[^/]*$/, '');
  const load = () => call('transferState').then(setSt).catch(toastErr);
  useEffect(() => { load(); }, []);
  const make = async () => { setBusy(true); try { const r = await call('transferExport'); toast(t('tr.made', { n: r.name })); load(); } catch (e) { toastErr(e); } finally { setBusy(false); } };
  const upload = async (file: File) => {
    const total = Math.max(1, Math.ceil(file.size / CHUNK));
    setProg(0);
    try {
      for (let i = 0; i < total; i++) {
        const buf = new Uint8Array(await file.slice(i * CHUNK, (i + 1) * CHUNK).arrayBuffer());
        let bin = '';
        for (let j = 0; j < buf.length; j += 0x8000) bin += String.fromCharCode(...buf.subarray(j, j + 0x8000));
        const r = await call('transferUpload', { index: i, total, data: btoa(bin) });
        setProg(Math.round((i + 1) / total * 100));
        if (r.done) { toast(t('tr.uploaded')); setPv(r.name); }
      }
    } catch (e) { toastErr(e); } finally { setProg(null); load(); }
  };
  const del = async (n: string) => { if (!await ask(t('tr.del_q', { n }), { danger: true })) return; try { await call('transferDelete', { name: n }); load(); } catch (e) { toastErr(e); } };
  if (!st) return null;
  return (
    <section class="card stack" id="ops-transfer">
      <div class="row"><h2 class="grow" style={{ margin: 0 }}>{t('tr.title')}</h2>
        <Button size="small" busy={busy} onClick={make} id="tr-make">{t('tr.make')}</Button>
        {!st.blocked && <label class="btn small">{t('tr.up')}<input type="file" accept=".gz" hidden id="tr-file" onChange={e => { const f = (e.target as HTMLInputElement).files?.[0]; if (f) upload(f); (e.target as HTMLInputElement).value = ''; }} /></label>}</div>
      <p class="hint small" style={{ margin: 0 }}>{t('tr.hint')}</p>
      {st.blocked ? <p class="small muted" style={{ margin: 0 }} id="tr-blocked">{t('tr.blocked')}</p> : <p class="small muted" style={{ margin: 0 }}>{t('tr.up_hint')}</p>}
      {prog !== null && <p class="small">{t('tr.uploading', { p: prog })}</p>}
      {!st.files.length ? <p class="muted small" style={{ margin: 0 }}>{t('tr.none')}</p> : (
        <div class="tablewrap"><table class="table" id="tr-tbl"><tbody>{st.files.map(f => <tr data-name={f.name}>
          <td class="mono small">{f.name}{f.uploaded && <span class="badge"> {t('tr.uploaded_tag')}</span>}</td><td class="small nowrap">{fmt(f.at)}</td><td class="num mono small">{size(f.size)}</td>
          <td class="num nowrap"><a class="btn small" href={`${base}zaloha.php?f=${encodeURIComponent(f.name)}`} download>{t('tr.dl')}</a>{' '}
            {!st.blocked && <><Button size="small" onClick={() => setPv(f.name)} data-tr-pv="1">{t('tr.pv')}</Button>{' '}</>}
            <Button size="small" variant="danger" onClick={() => del(f.name)} title="✕">✕</Button></td></tr>)}</tbody></table></div>)}
      {pv && <ImportSheet name={pv} onClose={() => { setPv(null); load(); }} />}
    </section>
  );
}

function ImportSheet({ name, onClose }: { name: string; onClose: () => void }) {
  const [p, setP] = useState<Pv | null>(null);
  const [word, setWord] = useState('');
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const [res, setRes] = useState<Ret<'transferImport'> | null>(null);
  useEffect(() => { call('transferPreview', { name }).then(setP).catch(e => { toastErr(e); onClose(); }); }, [name]);
  const go = async () => {
    setBusy(true); setErr('');
    try { const r = await call('transferImport', { name, confirm: word }); setRes(r); toast(t('tr.done', { n: r.counts.persons })); }
    catch (e) { const f = (e as { fields?: Record<string, string> }).fields; if (f?.confirm) setErr(f.confirm); else toastErr(e); } finally { setBusy(false); }
  };
  if (!p) return null;
  return (
    <Sheet title={t('tr.pv_title')} onClose={onClose} actions={res ? <Button variant="primary" onClick={() => location.reload()}>OK</Button> : <><Button onClick={onClose}>{t('cancel')}</Button>
      <Button variant="danger" busy={busy} disabled={!!p.blocked || word.trim().toUpperCase() !== 'PŘENÉST'} onClick={go} id="tr-go">{t('tr.go')}</Button></>}>
      <div class="stack" id="tr-preview">
        <p class="small muted" style={{ margin: 0 }}>{name} · {t('tr.from', { d: fmt(p.created_at), v: p.version })}</p>
        <dl class="kv">{K.map(k => <><dt>{t('tr.k_' + k)}</dt><dd data-k={k}>{(res ? res.counts : p.counts)[k] ?? 0}</dd></>)}</dl>
        {p.blocked && <div class="banner bad">{p.blocked}</div>}
        {res ? <div class={'banner ' + (res.ranking_same ? 'good' : 'warn')} id="tr-rank">{res.ranking_same ? t('tr.rank_ok') : t('tr.rank_diff')}</div>
          : !p.blocked && <Field label={t('tr.confirm')} name="tr_confirm" value={word} onInput={v => { setWord(v); setErr(''); }} error={err} autoComplete="off" />}
      </div>
    </Sheet>
  );
}
