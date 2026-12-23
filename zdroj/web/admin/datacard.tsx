import { useEffect, useState } from 'preact/hooks';
import { addTexts, t } from '../shared/i18n';
import { call, type Ret } from '../shared/api';
import { Badge, Button, Field, fieldErrors, toast, toastErr } from '../shared/ui';

addTexts({
  'dd.title': 'Umístění dat', 'dd.folder': 'Složka s daty', 'dd.web': 'Z webu',
  'dd.web_yes': 'dostupná – přesuňte data mimo web', 'dd.web_no': 'nedostupná', 'dd.web_null': 'nelze ověřit',
  'dd.loc.inside': 'uvnitř aplikace (data/)', 'dd.loc.sibling': 'vedle aplikace (sup-data-v2)', 'dd.loc.path': 'vlastní cesta (data-path.php)', 'dd.loc.env': 'proměnná prostředí SUP_DATA_DIR',
  'dd.lead': 'Data (databáze, konfigurace s tajným klíčem, nahrané soubory) mají být mimo web. Přesun je jen jedním směrem: zkopírují se, ověří a aplikace se přepne do nové složky. Když cokoli selže, nic se nezmění. Nepřesouvejte během závodu.',
  'dd.target_label': 'Cílová složka (celá cesta)', 'dd.verify': 'Ověřit', 'dd.move': 'Přesunout mimo web', 'dd.confirm_label': 'Pro potvrzení napište PŘESUNOUT',
  'dd.old': 'Staré složky po přesunu', 'dd.old_hint': 'Obsahují kopii databáze. Po ověření, že vše funguje, je smažte.', 'dd.delete': 'Smazat', 'dd.deleted': 'Smazáno.',
  'dd.ok_outside': 'Data jsou mimo složku aplikace.',
}, {
  'dd.title': 'Data location', 'dd.folder': 'Data folder', 'dd.web': 'From the web',
  'dd.web_yes': 'reachable – move the data outside the web', 'dd.web_no': 'not reachable', 'dd.web_null': 'cannot be verified',
  'dd.loc.inside': 'inside the app (data/)', 'dd.loc.sibling': 'next to the app (sup-data-v2)', 'dd.loc.path': 'custom path (data-path.php)', 'dd.loc.env': 'environment variable SUP_DATA_DIR',
  'dd.lead': 'Data (database, configuration with the secret key, uploaded files) should be outside the web. The move goes one way only: data are copied, verified and the app switches to the new folder. If anything fails, nothing changes. Do not move during a race.',
  'dd.target_label': 'Target folder (full path)', 'dd.verify': 'Verify', 'dd.move': 'Move outside the web', 'dd.confirm_label': 'Type PŘESUNOUT to confirm',
  'dd.old': 'Old folders after the move', 'dd.old_hint': 'They contain a copy of the database. Delete them once everything works.', 'dd.delete': 'Delete', 'dd.deleted': 'Deleted.',
  'dd.ok_outside': 'Data are outside the app folder.',
});

const mb = (b: number) => b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' kB';
type Check = Ret<'dataCheck'>;

/** Přehled → Umístění dat (správce): kde jsou data, kontrola cíle, přesun mimo web, smazání staré složky. */
export function DataCard() {
  const [info, setInfo] = useState<Ret<'dataInfo'> | null>(null);
  const [target, setTarget] = useState('');
  const [check, setCheck] = useState<Check>([]);
  const [confirm, setConfirm] = useState('');
  const [busy, setBusy] = useState(false);
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [done, setDone] = useState<Ret<'dataMove'> | null>(null);
  const load = () => call('dataInfo').then(i => { setInfo(i); setTarget(i.target); setCheck(i.check); }).catch(toastErr);
  useEffect(() => { load(); }, []);
  if (!info) return null;
  const verify = async () => { try { setCheck(await call('dataCheck', { target })); } catch (e) { toastErr(e); } };
  const move = async () => {
    setBusy(true); setErrs({});
    try { const r = await call('dataMove', { target, confirm }); setDone(r); toast(r.message); setTimeout(load, 300); }
    catch (e) { setErrs(fieldErrors(e)); toastErr(e); verify(); } finally { setBusy(false); }
  };
  const del = async (name: string) => { try { await call('dataOldDelete', { name }); toast(t('dd.deleted')); load(); } catch (e) { toastErr(e); } };
  const ok = check.length > 0 && check.every(c => c.ok);
  return (
    <section class="card stack" id="datadir">
      <h2>{t('dd.title')}</h2>
      <div class="kv">
        <span>{t('dd.folder')}</span><span><code id="dd-path">{info.path}</code> <span class="muted small">· {t('dd.loc.' + info.loc)}</span></span>
        <span>{t('dd.web')}</span><span>{info.web === true ? <Badge kind="bad">{t('dd.web_yes')}</Badge> : info.web === false ? <Badge kind="good">{t('dd.web_no')}</Badge> : <Badge>{t('dd.web_null')}</Badge>}</span>
      </div>
      {done && <div class="banner good" role="status" id="dd-done">{done.message}<ul class="small">{done.steps.map(s => <li>{s}</li>)}</ul></div>}
      {info.can_move ? (
        <div class="stack">
          <p class="small muted">{t('dd.lead')}</p>
          <div class="row" style={{ alignItems: 'flex-end' }}>
            <div class="grow"><Field label={t('dd.target_label')} name="dd_target" value={target} onInput={v => { setTarget(v); setCheck([]); }} /></div>
            <Button onClick={verify} id="dd-verify">{t('dd.verify')}</Button>
          </div>
          {check.length > 0 && (
            <table class="table small" id="dd-check"><tbody>{check.map(c => (
              <tr><td>{c.ok ? (c.warn ? '⚠️' : '✅') : '❌'}</td><td><b>{c.label}</b></td><td>{c.msg}</td></tr>
            ))}</tbody></table>
          )}
          {ok && (
            <div class="row" style={{ alignItems: 'flex-end' }}>
              <div class="grow"><Field label={t('dd.confirm_label')} name="dd_confirm" value={confirm} onInput={setConfirm} error={errs.confirm} autoComplete="off" /></div>
              <Button variant="primary" busy={busy} disabled={confirm.trim().toUpperCase() !== 'PŘESUNOUT'} onClick={move} id="dd-move">{t('dd.move')}</Button>
            </div>
          )}
        </div>
      ) : <p class="small">{t('dd.ok_outside')}</p>}
      {info.old.length > 0 && (
        <div class="stack">
          <h3>{t('dd.old')}</h3>
          <p class="small muted">{t('dd.old_hint')}</p>
          {info.old.map(o => <div class="row"><code class="grow">{o.name}</code><span class="small muted">{mb(o.size)}</span><Button size="small" variant="danger" onClick={() => del(o.name)}>{t('dd.delete')}</Button></div>)}
        </div>
      )}
    </section>
  );
}
