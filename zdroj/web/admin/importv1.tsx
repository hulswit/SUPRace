import { PageHead } from './shell';
import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';

addTexts({ 'imp.k.accounts': 'účty závodníků', 'imp.k.accounts_existing': 'účty už existují', 'imp.k.accounts_linked': 'účty propojené se závodníkem', 'imp.k.person_changes': 'žádosti o opravu', 'imp.k.coaches': 'trenérů (správců klubu)', 'imp.k.coaches_skipped': 'trenérů přeskočeno', 'imp.k.club_links': 'odkazů pro kluby', 'imp.k.club_links_skipped': 'odkazů přeskočeno',
  'imp.acc_h': 'Účty závodníků a trenérů (2.9.1, 2.9.2)', 'imp.acc_lead': 'Doplní z nahraného souboru 0.21 do už převedených dat účty závodníků (e-mail, heslo – přihlášení funguje beze změny, napojení na závodníka, otevřené žádosti), role trenérů a odkazy pro kluby. Co už existuje, se přeskočí – tlačítko jde použít opakovaně.',
  'imp.acc_run': 'Doplnit účty a trenéry' }, { 'imp.k.accounts': 'athlete accounts', 'imp.k.accounts_existing': 'accounts already exist', 'imp.k.accounts_linked': 'accounts linked to an athlete', 'imp.k.person_changes': 'correction requests', 'imp.k.coaches': 'coaches (club managers)', 'imp.k.coaches_skipped': 'coaches skipped', 'imp.k.club_links': 'club links', 'imp.k.club_links_skipped': 'links skipped',
  'imp.acc_h': 'Athlete and coach accounts (2.9.1, 2.9.2)', 'imp.acc_lead': 'Adds from the uploaded 0.21 file to the already transferred data: athlete accounts (e-mail, password – sign-in works unchanged, link to the athlete, open requests), coach roles and club links. Existing items are skipped – the button can be used repeatedly.',
  'imp.acc_run': 'Add accounts and coaches' });
import { Button, Check, toast, toastErr } from '../shared/ui';

const CHUNK = 1_500_000;
const fmtSize = (b: number) => b > 1e6 ? (b / 1e6).toFixed(1) + ' MB' : Math.round(b / 1e3) + ' kB';

/** Převod dat z 0.21: nahrání souboru po částech, náhled počtů, spuštění. */
export function ImportView() {
  const [st, setSt] = useState<Ret<'importStatus'> | null>(null);
  const [prog, setProg] = useState<number | null>(null);
  const [replace, setReplace] = useState(false);
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState<Record<string, number> | null>(null);
  const load = () => call('importStatus').then(setSt).catch(toastErr);
  useEffect(() => { load(); }, []);

  const upload = async (file: File) => {
    const total = Math.max(1, Math.ceil(file.size / CHUNK));
    setProg(0); setDone(null);
    try {
      for (let i = 0; i < total; i++) {
        const buf = new Uint8Array(await file.slice(i * CHUNK, (i + 1) * CHUNK).arrayBuffer());
        let bin = '';
        for (let j = 0; j < buf.length; j += 0x8000) bin += String.fromCharCode(...buf.subarray(j, j + 0x8000));
        const r = await call('importUpload', { index: i, total, data: btoa(bin) });
        setProg(Math.round(((i + 1) / total) * 100));
        if (r.done && r.error) throw new Error(r.error);
      }
      await load();
    } catch (e) { toastErr(e); } finally { setProg(null); }
  };
  const run = async () => {
    setBusy(true);
    try { const r = await call('importRun', { replace }); setDone(r); toast(t('imp.done')); await load(); } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  const kv = (o: Record<string, number>) => (
    <div class="kv" id="imp-counts">{Object.entries(o).filter(([k]) => k !== 'version').map(([k, v]) => <><b>{v}</b><span>{t('imp.k.' + k)}</span></>)}</div>
  );
  return (
    <div class="stack narrow">
      <PageHead title={t('nav.import')} />
      <p>{t('imp.lead')}</p>
      <p class="muted small">{t('imp.lead2')}</p>
      <section class="card stack">
        <label class="field"><span>{t('imp.file')}</span>
          <input type="file" accept=".sqlite,.db,.sqlite3,application/octet-stream" id="imp-file" disabled={prog !== null}
            onChange={e => { const f = (e.target as HTMLInputElement).files?.[0]; if (f) upload(f); }} /></label>
        {prog !== null && <div><div class="progress"><i style={{ width: prog + '%' }} /></div><small>{t('imp.uploading', { p: prog })}</small></div>}
        {st && (st.file
          ? <p class="small" id="imp-have">{t('imp.have', { size: fmtSize(st.size), at: new Date((st.uploaded_at ?? 0) * 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') })}</p>
          : <p class="muted small">{t('imp.none')}</p>)}
      </section>
      {st?.preview && (
        <section class="card stack">
          <h2>{t('imp.preview')}</h2>
          {kv(st.preview)}
          {!st.target_empty && <div class="banner warn">{t('imp.target')} <Check label={t('imp.replace')} checked={replace} onChange={setReplace} name="replace" /></div>}
          <div><Button variant="primary" busy={busy} disabled={!st.target_empty && !replace} onClick={run} id="imp-run">{t('imp.run')}</Button></div>
        </section>
      )}
      {st?.preview && !st.target_empty && st.preview.accounts > 0 && <section class="card stack" id="imp-acc">
        <h2>{t('imp.acc_h')}</h2><p class="small muted">{t('imp.acc_lead')}</p>
        <div><Button busy={busy} id="imp-acc-run" onClick={async () => { setBusy(true); try { setDone(await call('importAccounts')); toast(t('imp.done')); } catch (e) { toastErr(e); } finally { setBusy(false); } }}>{t('imp.acc_run')}</Button></div>
      </section>}
      {done && <section class="card stack banner good" id="imp-done"><h2>{t('imp.done')}</h2>{kv(done)}</section>}
    </div>
  );
}
