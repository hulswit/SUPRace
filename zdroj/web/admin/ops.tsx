import { useEffect, useState } from 'preact/hooks';
import { ApiError, call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Badge, Button, Check, Field, Select, Sheet, toast, toastErr, ask } from '../shared/ui';
import { DataCard } from './datacard';
import { download } from './results';
import { PageHead, Stat } from './shell';
import { reload } from './store';
import { TransferCard } from './transfer';

/**
 * Provoz (2.8.2, jako 0.21): dlaždice, aktualizace verze (údržba se zálohou, kontrolou a automatickým koncem), umístění dat, stav serveru,
 * plánované úlohy (cron hostingu, náhradní spouštění, nastavení, běhy), zálohy databáze, převod z 0.21, exporty, chybový log.
 */
addTexts({
  'op.t_version': 'Verze', 'op.t_db': 'Databáze', 'op.t_cron': 'Poslední úlohy', 'op.t_backups': 'Zálohy', 'op.never': 'zatím neběžely', 'op.none': 'žádná', 'op.last': 'poslední {t}',
  'op.ago_m': 'před {n} min', 'op.ago_h': 'před {n} h', 'op.ago_d': 'před {n} dny', 'op.now': 'právě teď', 'op.schema': 'databáze {s}',
  'op.src.cli': 'cron hostingu (příkaz)', 'op.src.web': 'cron hostingu (adresa)', 'op.src.lazy': 'náhradně (po akci uživatele)', 'op.src.manual': 'ručně v Provozu',
  'op.mt': 'Aktualizace verze', 'op.mt_running': 'údržba běží', 'op.mt_lead': 'Před nahráním nové verze přes FTP zapněte údržbu: zápisy se zastaví (přihlášky, úpravy, časomíra), čtení a veřejný web fungují dál. Časomíra v telefonu mezitím zápisy drží a odešle je po skončení.',
  'op.mt_expired': 'Poslední údržba skončila automaticky (vypršel čas). Pokud aktualizace nedoběhla, zapněte ji znovu.',
  'op.mt_s1': 'Zapnout údržbu', 'op.mt_s2': 'Nahrát soubory přes FTP', 'op.mt_s2_hint': 'Až po zapnutí údržby.', 'op.mt_s3': 'Zkontrolovat a ukončit',
  'op.mt_s3_hint': 'Migrace databáze, kontrola verze, souborů a chyb; když je vše v pořádku, údržba se sama vypne.',
  'op.mt_eta': 'Předpokládaná doba', 'op.mt_auto': 'Automatický konec', 'op.mt_auto_v': 'po 2 hodinách', 'op.mt_auto_hint': 'Pojistka, kdyby se na vypnutí zapomnělo; lze prodloužit.',
  'op.mt_on': '🛠 Zapnout údržbu', 'op.mt_on_hint': 'Nejdřív se udělá záloha databáze.', 'op.mt_warn_q': 'Pozor:\n{w}\n\nZapnout údržbu i tak?', 'op.mt_started': 'Údržba zapnuta – teď nahrajte soubory.',
  'op.mt_since': 'Zapnuto', 'op.mt_eta_end': 'Předpokládaný konec', 'op.mt_eta_over': 'uplynul', 'op.mt_until': 'Automaticky skončí', 'op.mt_left': 'v {t} (za {n} min)', 'op.mt_ver': 'Běžící verze',
  'op.mt_pending': 'čeká migrace', 'op.mt_backup': 'Záloha', 'op.mt_done': '✓ Hotovo.',
  'op.mt_upload': 'Nahrajte obsah složky sup-zavody-v2/ ze zipu přes stávající soubory (složku s daty zip neobsahuje). Po nahrání', 'op.mt_reload': '↻ Načíst stav znovu',
  'op.mt_finish': '✓ Zkontrolovat a ukončit', 'op.mt_force': 'Ukončit i tak', 'op.mt_extend': '+ Prodloužit o 30 min', 'op.mt_off': 'Vypnout bez kontroly', 'op.mt_off_q': 'Vypnout údržbu bez kontroly?',
  'op.mt_ok': 'Hotovo – verze {v}, údržba vypnuta.', 'op.mt_forced': 'Údržba vypnuta i přes chyby.', 'op.mt_fail': 'Kontrola neprošla – údržba dál běží.', 'op.mt_ext': 'Prodlouženo o 30 minut.', 'op.mt_offed': 'Údržba vypnuta.',
  'op.mt_sos': 'Nouzové vypnutí: smažte přes FTP soubor maintenance.json ve složce dat, nebo spusťte php app/cli.php maintenance off.',
  'op.st': 'Stav', 'op.st_php': 'PHP', 'op.st_tz': 'časové pásmo {z}', 'op.st_speed': 'Rychlost', 'op.st_oc_on': '✓ OPcache zapnutá', 'op.st_oc_off': '⚠ OPcache vypnutá – každý požadavek znovu překládá kód aplikace; zapněte ji v nastavení PHP hostingu',
  'op.st_wal': '✓ databáze v režimu WAL', 'op.st_nowal': '⚠ databáze bez režimu WAL – čtení čeká na zápisy', 'op.st_ext': 'Rozšíření', 'op.st_data': 'Složka s daty', 'op.st_w': 'zápis ✓', 'op.st_nw': 'nelze zapisovat',
  'op.st_free': 'volné místo {s}', 'op.st_content': 'Obsah',
  'op.st_counts': '{r} závodů ({x} mimo aplikaci) · {e} přihlášek · {p} závodníků · {c} klubů · {s} seriálů · {u} uživatelů · {l} přihlášení · {m} zápisů měření · {a} záznamů změn',
  'ops.e_sqlite': 'databáze', 'ops.e_mb': 'texty', 'ops.e_zip': 'soubory .xlsx', 'ops.e_zlib': 'komprimované zálohy', 'ops.e_ssl': 'šifrování (e-maily později)',
  'op.cr': 'Plánované úlohy', 'op.cr_run': '▶ Spustit teď', 'op.cr_daily': '▶ Včetně denních', 'op.cr_done': 'Úlohy doběhly.', 'op.cr_err': 'Některá úloha selhala – viz Poslední běhy.',
  'op.cr_lead': 'Každý běh: úklid přihlášení a dočasných dat. 1× denně navíc: záloha databáze, přepočet seriálů, nasazení z rankingu, archivace proběhlých závodů (je-li zapnutá), zkrácení logu, optimalizace databáze.',
  'op.cr_never': 'Úlohy zatím neběžely – nastavte cron hostingu (níže), jinak se denní záloha nedělá.', 'op.cr_old': 'Denní úlohy neběžely přes den – zkontrolujte cron hostingu.',
  'op.cr_lazy_off': 'Hosting neumí dokončit úlohy po odeslání odpovědi – náhradní spouštění nefunguje, nastavte cron hostingu.',
  'op.cr_how': 'Cron hostingu – doporučeno 1× za hodinu, jedna z možností:', 'op.cr_url_hint': 'Adresu použijte, když hosting umí jen „otevřít URL“ (např. Wedos – Cron úlohy, typ wget/URL). Adresu nikomu nedávejte, obsahuje klíč.',
  'op.copy': 'Kopírovat', 'op.copied': 'Zkopírováno.',
  'op.cr_backup': 'denní automatická záloha', 'op.cr_lazy': 'náhradní spouštění bez cronu (po akci přihlášeného uživatele, nejvýš 1× za hodinu)',
  'op.cr_keep': 'Ponechat automatických záloh', 'op.cr_archive': 'Archivovat proběhlé závody po dnech', 'op.cr_archive_hint': '0 = nearchivovat automaticky.', 'op.cr_hour': 'Hodina denních souhrnů upozornění', 'op.cr_hour_hint': '0–23 – souhrn přihlášek pořadatelům, uzávěrky, kontrola před závodem, chyby v logu.', 'op.save': 'Uložit', 'op.saved': 'Uloženo.',
  'op.cr_runs': 'Poslední běhy', 'op.cr_when': 'Kdy', 'op.cr_src': 'Spuštění', 'op.cr_took': 'Trvání', 'op.cr_tasks': 'Úlohy', 'op.cr_dailyb': 'denní', 'op.cr_broken': 'běží / přerušeno',
  'op.task.cleanup': 'úklid', 'op.task.notify': 'upozornění', 'op.task.series': 'seriály', 'op.task.seeding': 'nasazení', 'op.task.archive': 'archivace', 'op.task.backup': 'záloha', 'op.task.logs': 'log', 'op.task.optimize': 'optimalizace',
  'op.bk': 'Zálohy databáze', 'op.bk_new': '+ Vytvořit zálohu', 'op.bk_made': 'Záloha vytvořena.', 'op.bk_hint': 'Zálohy jsou ve složce dat v backups/. Pro obnovu na jiném serveru je potřeba i config.json (tajný klíč). Před aktualizací databáze, před údržbou a před obnovou se záloha udělá sama.',
  'op.bk_none': 'Zatím žádná záloha.', 'op.bk_at': 'Vytvořeno', 'op.bk_kind': 'Druh', 'op.bk_size': 'Velikost', 'op.bk_dl': 'Stáhnout', 'op.bk_restore': 'Obnovit', 'op.bk_del_q': 'Smazat zálohu {n}?', 'op.bk_deleted': 'Záloha smazána.',
  'op.bk.auto': 'automatická', 'op.bk.rucni': 'ruční', 'op.bk.pred-migraci': 'před aktualizací', 'op.bk.pred-obnovou': 'před obnovou', 'op.bk.pred-udrzbou': 'před údržbou',
  'op.rs': 'Obnovit databázi ze zálohy', 'op.rs_lead': 'Všechna data (závody, přihlášky, měření, osoby, uživatelé, nastavení) se vrátí do stavu ze zálohy {t}. Změny od té doby se ztratí. Současný stav se předtím uloží jako záloha „před obnovou“. Přihlášení zůstanou.',
  'op.rs_confirm': 'Pro potvrzení napište OBNOVIT', 'op.rs_go': 'Obnovit', 'op.rs_done': 'Obnoveno ze zálohy {n}.', 'op.rs_relogin': 'Váš účet v záloze není – přihlaste se znovu.',
  'op.ex': 'Exporty', 'op.ex_audit': 'Záznam změn', 'op.ex_from': 'Od', 'op.ex_to': 'Do', 'op.ex_race': 'Závod', 'op.ex_all': 'všechny', 'op.ex_csv': 'CSV', 'op.ex_xlsx': 'Excel',
  'op.ex_racefull': 'Kompletní export závodu (přihlášky, výsledky, celkové pořadí, soutěž klubů)', 'op.ex_dl': '⬇ Stáhnout .xlsx', 'op.ex_hint': 'Další exporty jsou u závodu (výsledky, přihlášky), u seriálů a v rankingu.',
  'op.log': 'Chybový log', 'op.log_clear': 'Vymazat', 'op.log_none': '✓ Žádné chyby.', 'op.log_hint': 'Při hlášení chyby pošlete poslední řádky – soubor error.log ve složce dat.', 'op.log_cleared': 'Log vymazán.',
}, {
  'op.t_version': 'Version', 'op.t_db': 'Database', 'op.t_cron': 'Last tasks', 'op.t_backups': 'Backups', 'op.never': 'not run yet', 'op.none': 'none', 'op.last': 'last {t}',
  'op.ago_m': '{n} min ago', 'op.ago_h': '{n} h ago', 'op.ago_d': '{n} days ago', 'op.now': 'just now', 'op.schema': 'database {s}',
  'op.src.cli': 'hosting cron (command)', 'op.src.web': 'hosting cron (URL)', 'op.src.lazy': 'fallback (after a user action)', 'op.src.manual': 'manually in Operations',
  'op.mt': 'Version update', 'op.mt_running': 'maintenance on', 'op.mt_lead': 'Before uploading a new version via FTP, start maintenance: writes stop (entries, edits, timing), reading and the public web keep working. Timing phones keep their records and send them afterwards.',
  'op.mt_expired': 'The last maintenance ended automatically (time ran out). If the update did not finish, start it again.',
  'op.mt_s1': 'Start maintenance', 'op.mt_s2': 'Upload files via FTP', 'op.mt_s2_hint': 'Only after maintenance is on.', 'op.mt_s3': 'Check and finish',
  'op.mt_s3_hint': 'Database migration, version, files and errors check; if all is fine, maintenance turns off.',
  'op.mt_eta': 'Expected duration', 'op.mt_auto': 'Automatic end', 'op.mt_auto_v': 'after 2 hours', 'op.mt_auto_hint': 'A safety net in case someone forgets; can be extended.',
  'op.mt_on': '🛠 Start maintenance', 'op.mt_on_hint': 'A database backup is made first.', 'op.mt_warn_q': 'Warning:\n{w}\n\nStart maintenance anyway?', 'op.mt_started': 'Maintenance on – now upload the files.',
  'op.mt_since': 'Started', 'op.mt_eta_end': 'Expected end', 'op.mt_eta_over': 'passed', 'op.mt_until': 'Ends automatically', 'op.mt_left': 'at {t} (in {n} min)', 'op.mt_ver': 'Running version',
  'op.mt_pending': 'migration pending', 'op.mt_backup': 'Backup', 'op.mt_done': '✓ Done.',
  'op.mt_upload': 'Upload the contents of sup-zavody-v2/ from the zip over the existing files (the zip has no data folder). After uploading', 'op.mt_reload': '↻ Reload status',
  'op.mt_finish': '✓ Check and finish', 'op.mt_force': 'Finish anyway', 'op.mt_extend': '+ Extend by 30 min', 'op.mt_off': 'Turn off without check', 'op.mt_off_q': 'Turn maintenance off without check?',
  'op.mt_ok': 'Done – version {v}, maintenance off.', 'op.mt_forced': 'Maintenance off despite errors.', 'op.mt_fail': 'Check failed – maintenance still on.', 'op.mt_ext': 'Extended by 30 minutes.', 'op.mt_offed': 'Maintenance off.',
  'op.mt_sos': 'Emergency: delete maintenance.json in the data folder via FTP, or run php app/cli.php maintenance off.',
  'op.st': 'Status', 'op.st_php': 'PHP', 'op.st_tz': 'time zone {z}', 'op.st_speed': 'Speed', 'op.st_oc_on': '✓ OPcache on', 'op.st_oc_off': '⚠ OPcache off – every request recompiles the code; enable it in the hosting PHP settings',
  'op.st_wal': '✓ database in WAL mode', 'op.st_nowal': '⚠ database without WAL – reads wait for writes', 'op.st_ext': 'Extensions', 'op.st_data': 'Data folder', 'op.st_w': 'writable ✓', 'op.st_nw': 'not writable',
  'op.st_free': 'free space {s}', 'op.st_content': 'Content',
  'op.st_counts': '{r} races ({x} outside the app) · {e} entries · {p} competitors · {c} clubs · {s} series · {u} users · {l} sessions · {m} timing records · {a} change log records',
  'ops.e_sqlite': 'database', 'ops.e_mb': 'texts', 'ops.e_zip': '.xlsx files', 'ops.e_zlib': 'compressed backups', 'ops.e_ssl': 'encryption (e-mails later)',
  'op.cr': 'Scheduled tasks', 'op.cr_run': '▶ Run now', 'op.cr_daily': '▶ Including daily', 'op.cr_done': 'Tasks finished.', 'op.cr_err': 'A task failed – see Last runs.',
  'op.cr_lead': 'Every run: cleanup of sessions and temporary data. Once a day also: database backup, series recalculation, ranking seeding, archiving past races (if enabled), log trimming, database optimisation.',
  'op.cr_never': 'Tasks have not run yet – set up the hosting cron (below), otherwise no daily backup is made.', 'op.cr_old': 'Daily tasks have not run for over a day – check the hosting cron.',
  'op.cr_lazy_off': 'The hosting cannot finish tasks after sending the response – the fallback does not work, set up the hosting cron.',
  'op.cr_how': 'Hosting cron – recommended once an hour, one of:', 'op.cr_url_hint': 'Use the URL when the hosting can only “open a URL”. Do not share it, it contains a key.',
  'op.copy': 'Copy', 'op.copied': 'Copied.',
  'op.cr_backup': 'daily automatic backup', 'op.cr_lazy': 'fallback without cron (after a signed-in user action, at most once an hour)',
  'op.cr_keep': 'Keep automatic backups', 'op.cr_archive': 'Archive past races after days', 'op.cr_archive_hint': '0 = do not archive automatically.', 'op.cr_hour': 'Hour of daily notification summaries', 'op.cr_hour_hint': '0–23 – entries summary for organizers, deadlines, pre-race check, log errors.', 'op.save': 'Save', 'op.saved': 'Saved.',
  'op.cr_runs': 'Last runs', 'op.cr_when': 'When', 'op.cr_src': 'Started by', 'op.cr_took': 'Took', 'op.cr_tasks': 'Tasks', 'op.cr_dailyb': 'daily', 'op.cr_broken': 'running / interrupted',
  'op.task.cleanup': 'cleanup', 'op.task.notify': 'notifications', 'op.task.series': 'series', 'op.task.seeding': 'seeding', 'op.task.archive': 'archive', 'op.task.backup': 'backup', 'op.task.logs': 'log', 'op.task.optimize': 'optimise',
  'op.bk': 'Database backups', 'op.bk_new': '+ Create backup', 'op.bk_made': 'Backup created.', 'op.bk_hint': 'Backups are in backups/ in the data folder. To restore on another server you also need config.json (secret key). A backup is made automatically before a database update, before maintenance and before a restore.',
  'op.bk_none': 'No backup yet.', 'op.bk_at': 'Created', 'op.bk_kind': 'Kind', 'op.bk_size': 'Size', 'op.bk_dl': 'Download', 'op.bk_restore': 'Restore', 'op.bk_del_q': 'Delete backup {n}?', 'op.bk_deleted': 'Backup deleted.',
  'op.bk.auto': 'automatic', 'op.bk.rucni': 'manual', 'op.bk.pred-migraci': 'before update', 'op.bk.pred-obnovou': 'before restore', 'op.bk.pred-udrzbou': 'before maintenance',
  'op.rs': 'Restore database from backup', 'op.rs_lead': 'All data (races, entries, timing, persons, users, settings) return to the state of the backup from {t}. Changes since then are lost. The current state is saved as a “before restore” backup first. Sessions stay.',
  'op.rs_confirm': 'Type OBNOVIT to confirm', 'op.rs_go': 'Restore', 'op.rs_done': 'Restored from backup {n}.', 'op.rs_relogin': 'Your account is not in the backup – sign in again.',
  'op.ex': 'Exports', 'op.ex_audit': 'Change log', 'op.ex_from': 'From', 'op.ex_to': 'To', 'op.ex_race': 'Race', 'op.ex_all': 'all', 'op.ex_csv': 'CSV', 'op.ex_xlsx': 'Excel',
  'op.ex_racefull': 'Full race export (entries, results, overall, club cup)', 'op.ex_dl': '⬇ Download .xlsx', 'op.ex_hint': 'More exports are at the race (results, entries), series and ranking.',
  'op.log': 'Error log', 'op.log_clear': 'Clear', 'op.log_none': '✓ No errors.', 'op.log_hint': 'When reporting an error, send the last lines – error.log in the data folder.', 'op.log_cleared': 'Log cleared.',
});

type St = Ret<'opsState'>;
type Maint = St['maint'];
type Check = Ret<'maintFinish'>['checks'][number];
const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
const loc = () => lang.value === 'en' ? 'en-GB' : 'cs-CZ';
const size = (b: number) => b >= 1073741824 ? (b / 1073741824).toFixed(1) + ' GB' : b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' kB';
const hm = (s: number | null) => s ? new Date(s * 1000).toLocaleTimeString(loc(), { hour: '2-digit', minute: '2-digit' }) : '–';
const fmtTs = (s: number) => new Date(s * 1000).toLocaleString(loc(), { day: 'numeric', month: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' });
function ago(s: number) {
  const m = Math.round((Date.now() / 1000 - s) / 60);
  return m < 1 ? t('op.now') : m < 120 ? t('op.ago_m', { n: m }) : m < 48 * 60 ? t('op.ago_h', { n: Math.round(m / 60) }) : t('op.ago_d', { n: Math.round(m / 1440) });
}
const copy = (s: string) => navigator.clipboard?.writeText(s).then(() => toast(t('op.copied'))).catch(() => {});

export function OpsView() {
  const [d, setD] = useState<St | null>(null);
  const load = () => call('opsState').then(setD).catch(toastErr);
  useEffect(() => { load(); }, []);
  if (!d) return null;
  const a = d.app, c = d.cron;
  return (
    <div class="stack" id="ops">
      <PageHead title={t('ops.title')} />
      <div class="stats">
        <Stat n={a.version} label={t('op.t_version')} sub={t('op.schema', { s: a.schema.slice(0, 3) + ' / ' + a.schema_latest.slice(0, 3) })} kind="brand" />
        <Stat n={size(a.db_size)} label={t('op.t_db')} sub={`SQLite ${a.sqlite} · ${a.journal}${a.wal_size ? ' · WAL ' + size(a.wal_size) : ''}`} />
        <Stat n={c.last ? ago(c.last) : '–'} label={t('op.t_cron')} sub={c.last ? t('op.src.' + c.last_source) : t('op.never')} kind={!c.last_daily || Date.now() / 1000 - c.last_daily > 30 * 3600 ? 'warn' : ''} />
        <Stat n={d.backups.length} label={t('op.t_backups')} sub={d.backups[0] ? t('op.last', { t: ago(d.backups[0].at) }) : t('op.none')} kind={d.backups.length ? '' : 'warn'} />
      </div>
      <MaintCard m={d.maint} onChange={m => { setD({ ...d, maint: m }); reload(); }} reload={load} />
      <DataCard />
      <StatusCard d={d} />
      <CronCard d={d} reload={load} />
      <BackupsCard d={d} reload={load} />
      <section class="card stack">
        <h2>{t('ops.import')}</h2>
        <p class="muted">{t('ops.import_hint')}</p>
        <div><a class="btn" href="#import">{t('ops.open')}</a></div>
      </section>
      <TransferCard />
      <ExportCard />
      <LogCard d={d} reload={load} />
    </div>
  );
}

function MaintCard({ m, onChange, reload: reloadAll }: { m: Maint; onChange: (m: Maint) => void; reload: () => void }) {
  const [eta, setEta] = useState('30');
  const [checks, setChecks] = useState<Check[] | null>(null);
  const [busy, setBusy] = useState('');
  const run = async (k: string, fn: () => Promise<void>) => { setBusy(k); try { await fn(); } catch (e) { toastErr(e); } finally { setBusy(''); } };
  const start = () => run('on', async () => {
    try { onChange(await call('maintStart', { eta: Number(eta) })); toast(t('op.mt_started')); }
    catch (e) {
      const w = e instanceof ApiError && e.code === 'CONFLICT' ? e.extra.warnings : null;
      if (!Array.isArray(w)) throw e;
      if (!await ask(t('op.mt_warn_q', { w: w.join('\n') }))) return;
      onChange(await call('maintStart', { eta: Number(eta), force: true })); toast(t('op.mt_started'));
    }
    setChecks(null);
  });
  const finish = (force: boolean) => run(force ? 'force' : 'fin', async () => {
    const r = await call('maintFinish', { force });
    setChecks(r.off ? null : r.checks);
    onChange(r.state);
    if (r.off) toast(r.ok ? t('op.mt_ok', { v: r.state.version }) : t('op.mt_forced'), r.ok ? undefined : { err: true });
    else toast(t('op.mt_fail'), { err: true });
    if (r.off) reloadAll();
  });
  const steps = (cur: number) => [t('op.mt_s1'), t('op.mt_s2'), t('op.mt_s3')].map((h, i) => ({ h, cls: i < cur ? 'done' : i === cur ? 'cur' : '' }));
  if (!m.active) return (
    <section class="card stack" id="maint">
      <h2>{t('op.mt')}</h2>
      {m.expired && <div class="banner warn">{t('op.mt_expired')}</div>}
      <p class="small" style={{ margin: 0 }}>{t('op.mt_lead')}</p>
      <ol class="mt-steps">
        <li class="cur"><h4>{t('op.mt_s1')}</h4>
          {m.warnings.length > 0 && <div class="banner warn small" id="mt-warn">{m.warnings.map(w => <div>{w}</div>)}</div>}
          <div class="row">
            <Select label={t('op.mt_eta')} name="eta" value={eta} onInput={setEta} options={[['15', '15 min'], ['30', '30 min'], ['60', '1 h'], ['90', '1,5 h']]} />
            <div class="field"><span>{t('op.mt_auto')}</span><b>{t('op.mt_auto_v')}</b><small class="hint">{t('op.mt_auto_hint')}</small></div>
          </div>
          <div class="row"><Button variant="primary" busy={busy === 'on'} onClick={start} id="mt-on">{t('op.mt_on')}</Button><small class="muted">{t('op.mt_on_hint')}</small></div>
        </li>
        <li><h4>{t('op.mt_s2')}</h4><small class="muted">{t('op.mt_s2_hint')}</small></li>
        <li><h4>{t('op.mt_s3')}</h4><small class="muted">{t('op.mt_s3_hint')}</small></li>
      </ol>
      <p class="hint small" style={{ margin: 0 }}>{t('op.mt_sos')}</p>
    </section>
  );
  const left = m.until ? Math.max(0, Math.round((m.until - Date.now() / 1000) / 60)) : 0;
  const st = steps(1);
  return (
    <section class="card stack" id="maint">
      <h2>{t('op.mt')} <Badge kind="bad">{t('op.mt_running')}</Badge></h2>
      <dl class="kv">
        <dt>{t('op.mt_since')}</dt><dd>{hm(m.since)}{m.by ? ' · ' + m.by : ''}</dd>
        <dt>{t('op.mt_eta_end')}</dt><dd>{hm(m.eta)}{m.eta && m.eta < m.now ? <> <Badge kind="warn">{t('op.mt_eta_over')}</Badge></> : ''}</dd>
        <dt>{t('op.mt_until')}</dt><dd id="mt-left"><b>{t('op.mt_left', { t: hm(m.until), n: left })}</b></dd>
        <dt>{t('op.mt_ver')}</dt><dd id="mt-ver">{m.version} · {t('op.schema', { s: m.schema.slice(0, 3) + ' / ' + m.schema_latest.slice(0, 3) })}{m.schema < m.schema_latest && <> <Badge kind="warn">{t('op.mt_pending')}</Badge></>}</dd>
        {m.backup && <><dt>{t('op.mt_backup')}</dt><dd class="small mono">{m.backup}</dd></>}
      </dl>
      <ol class="mt-steps">
        <li class={st[0].cls}><h4>{st[0].h}</h4><small>{t('op.mt_done')}</small></li>
        <li class={checks ? 'done' : 'cur'}><h4>{st[1].h}</h4><small>{t('op.mt_upload')} <Button size="small" busy={busy === 'rl'} onClick={() => run('rl', async () => { reloadAll(); })}>{t('op.mt_reload')}</Button></small></li>
        <li class="cur"><h4>{st[2].h}</h4>
          {checks && <ul class="plain small" id="mt-checks">{checks.map(x => <li class={x.ok ? 'good-text' : 'warn-text'}>{x.ok ? '✓' : '✗'} <b>{x.label}:</b> <span class="pre">{x.msg}</span></li>)}</ul>}
          <div class="row">
            <Button variant="primary" busy={busy === 'fin'} onClick={() => finish(false)} id="mt-finish">{t('op.mt_finish')}</Button>
            {checks && <Button variant="danger" busy={busy === 'force'} onClick={() => finish(true)} id="mt-force">{t('op.mt_force')}</Button>}
            <Button size="small" busy={busy === 'ext'} onClick={() => run('ext', async () => { onChange(await call('maintExtend', { min: 30 })); toast(t('op.mt_ext')); })} id="mt-extend">{t('op.mt_extend')}</Button>
            <span class="grow" />
            <Button size="small" onClick={async () => { if (await ask(t('op.mt_off_q'), { danger: true })) run('off', async () => { await call('maintenance', { on: false }); setChecks(null); toast(t('op.mt_offed')); reloadAll(); onChange({ ...m, active: false }); }); }} id="mt-off">{t('op.mt_off')}</Button>
          </div>
        </li>
      </ol>
      <p class="hint small" style={{ margin: 0 }}>{t('op.mt_sos')}</p>
    </section>
  );
}

function StatusCard({ d }: { d: St }) {
  const a = d.app, n = d.counts;
  return (
    <section class="card stack" id="ops-status">
      <h2>{t('op.st')}</h2>
      <dl class="kv">
        <dt>{t('op.st_php')}</dt><dd>{a.php} ({a.sapi}) · {t('op.st_tz', { z: a.timezone })}</dd>
        <dt>{t('op.st_speed')}</dt><dd><span class={a.opcache ? 'good-text' : 'warn-text'}>{a.opcache ? t('op.st_oc_on') : t('op.st_oc_off')}</span> · <span class={a.journal === 'wal' ? 'good-text' : 'warn-text'}>{a.journal === 'wal' ? t('op.st_wal') : t('op.st_nowal')}</span></dd>
        <dt>{t('op.st_ext')}</dt><dd class="row">{a.ext.map(e => <span title={t(e.why)}><Badge kind={e.ok ? 'good' : 'warn'}>{e.name} {e.ok ? '✓' : '✗'}</Badge></span>)}</dd>
        <dt>{t('op.st_data')}</dt><dd>{a.data_writable ? t('op.st_w') : <b class="warn-text">{t('op.st_nw')}</b>}{a.disk_free !== null ? ' · ' + t('op.st_free', { s: size(a.disk_free) }) : ''}</dd>
        <dt>{t('op.st_content')}</dt><dd>{t('op.st_counts', { r: n.races, x: n.ext, e: n.entries, p: n.persons, c: n.clubs, s: n.series, u: n.users, l: n.sessions, m: n.events, a: n.audit })}</dd>
      </dl>
    </section>
  );
}

function CronCard({ d, reload: load }: { d: St; reload: () => void }) {
  const c = d.cron;
  const [f, setF] = useState({ ...c.settings, backup_keep: String(c.settings.backup_keep), auto_archive_days: String(c.settings.auto_archive_days), notif_daily_hour: String(c.settings.notif_daily_hour) });
  const [busy, setBusy] = useState('');
  const [errs, setErrs] = useState<Record<string, string>>({});
  const run = (daily: boolean) => async () => {
    setBusy(daily ? 'd' : 'r');
    try { const r = await call('cronRun', { daily }); toast(r.ok ? t('op.cr_done') : t('op.cr_err'), r.ok ? undefined : { err: true }); load(); } catch (e) { toastErr(e); } finally { setBusy(''); }
  };
  const save = async () => {
    setBusy('s'); setErrs({});
    try { await call('opsSave', { backup_auto: f.backup_auto, cron_lazy: f.cron_lazy, backup_keep: Number(f.backup_keep), auto_archive_days: Number(f.auto_archive_days || 0), notif_daily_hour: Number(f.notif_daily_hour || 0) }); toast(t('op.saved')); load(); }
    catch (e) { if (e instanceof ApiError) setErrs(e.fields); toastErr(e); } finally { setBusy(''); }
  };
  const now = Date.now() / 1000;
  const warn = !c.last ? t('op.cr_never') : !c.last_daily || now - c.last_daily > 30 * 3600 ? t('op.cr_old') : '';
  return (
    <section class="card stack" id="ops-cron">
      <div class="row"><h2 class="grow" style={{ margin: 0 }}>{t('op.cr')}</h2>
        <Button size="small" busy={busy === 'r'} onClick={run(false)} id="cr-run">{t('op.cr_run')}</Button>
        <Button size="small" busy={busy === 'd'} onClick={run(true)} id="cr-daily">{t('op.cr_daily')}</Button></div>
      {warn && <div class="banner warn small" id="cr-warn">{warn}</div>}
      {f.cron_lazy && !d.app.finish && <div class="banner warn small">{t('op.cr_lazy_off')}</div>}
      <p class="small" style={{ margin: 0 }}>{t('op.cr_lead')}</p>
      <div class="stack" style={{ gap: '6px' }}>
        <span class="small">{t('op.cr_how')}</span>
        <div class="row"><code class="mono small grow" id="cr-cli">{c.cli}</code><Button size="small" onClick={() => copy(c.cli)}>{t('op.copy')}</Button></div>
        <div class="row"><code class="mono small grow" id="cr-url" style={{ wordBreak: 'break-all' }}>{c.url}</code><Button size="small" onClick={() => copy(c.url)}>{t('op.copy')}</Button></div>
        <small class="hint">{t('op.cr_url_hint')}</small>
      </div>
      <div class="stack" style={{ gap: '4px' }}>
        <Check label={t('op.cr_backup')} checked={f.backup_auto} onChange={v => setF({ ...f, backup_auto: v })} name="backup_auto" />
        <Check label={t('op.cr_lazy')} checked={f.cron_lazy} onChange={v => setF({ ...f, cron_lazy: v })} name="cron_lazy" />
      </div>
      <div class="grid2">
        <Field label={t('op.cr_keep')} name="backup_keep" type="number" value={f.backup_keep} error={errs.backup_keep} onInput={v => setF({ ...f, backup_keep: v })} />
        <Field label={t('op.cr_archive')} name="auto_archive_days" type="number" value={f.auto_archive_days} error={errs.auto_archive_days} hint={t('op.cr_archive_hint')} onInput={v => setF({ ...f, auto_archive_days: v })} />
        <Field label={t('op.cr_hour')} name="notif_daily_hour" type="number" value={f.notif_daily_hour} error={errs.notif_daily_hour} hint={t('op.cr_hour_hint')} onInput={v => setF({ ...f, notif_daily_hour: v })} />
      </div>
      <div><Button variant="primary" size="small" busy={busy === 's'} onClick={save} id="ops-save">{t('op.save')}</Button></div>
      {c.runs.length > 0 && <>
        <h3>{t('op.cr_runs')}</h3>
        <div class="tablewrap"><table class="table" id="cr-runs"><thead><tr><th>{t('op.cr_when')}</th><th>{t('op.cr_src')}</th><th class="num">{t('op.cr_took')}</th><th>{t('op.cr_tasks')}</th></tr></thead>
          <tbody>{c.runs.map(r => <tr><td class="nowrap small">{fmtTs(r.at)}</td><td class="small">{t('op.src.' + r.source)}{r.daily && <> · <b>{t('op.cr_dailyb')}</b></>}</td>
            <td class="num small">{r.done ? r.took + ' s' : <Badge kind="warn">{t('op.cr_broken')}</Badge>}</td>
            <td class="small row">{Object.entries(r.report).map(([k, x]) => <span title={x.msg}><Badge kind={x.ok ? 'good' : 'bad'}>{t('op.task.' + k)}</Badge></span>)}</td></tr>)}</tbody></table></div>
      </>}
    </section>
  );
}

function BackupsCard({ d, reload: load }: { d: St; reload: () => void }) {
  const [busy, setBusy] = useState(false);
  const [restore, setRestore] = useState<St['backups'][number] | null>(null);
  const base = location.pathname.replace(/[^/]*$/, '');
  const create = async () => { setBusy(true); try { await call('backupCreate'); toast(t('op.bk_made')); load(); } catch (e) { toastErr(e); } finally { setBusy(false); } };
  const del = async (n: string) => { if (!await ask(t('op.bk_del_q', { n }), { danger: true })) return; try { await call('backupDelete', { name: n }); toast(t('op.bk_deleted')); load(); } catch (e) { toastErr(e); } };
  return (
    <section class="card stack" id="ops-backups">
      <div class="row"><h2 class="grow" style={{ margin: 0 }}>{t('op.bk')}</h2><Button variant="primary" size="small" busy={busy} onClick={create} id="bk-new">{t('op.bk_new')}</Button></div>
      <p class="hint small" style={{ margin: 0 }}>{t('op.bk_hint')}</p>
      {!d.backups.length ? <p class="muted">{t('op.bk_none')}</p> : (
        <div class="tablewrap"><table class="table" id="bk-tbl"><thead><tr><th>{t('op.bk_at')}</th><th>{t('op.bk_kind')}</th><th class="num">{t('op.bk_size')}</th><th /></tr></thead>
          <tbody>{d.backups.map(b => <tr data-name={b.name}><td class="nowrap">{fmtTs(b.at)}</td><td>{t('op.bk.' + b.kind)}</td><td class="num mono">{size(b.size)}</td>
            <td class="num nowrap"><a class="btn small" href={`${base}zaloha.php?f=${encodeURIComponent(b.name)}`} download>{t('op.bk_dl')}</a>{' '}
              <Button size="small" onClick={() => setRestore(b)} data-restore="1">{t('op.bk_restore')}</Button>{' '}
              <Button size="small" variant="danger" onClick={() => del(b.name)} title="✕">✕</Button></td></tr>)}</tbody></table></div>
      )}
      {restore && <RestoreSheet b={restore} onClose={() => setRestore(null)} onDone={() => { setRestore(null); load(); reload(); }} />}
    </section>
  );
}

function RestoreSheet({ b, onClose, onDone }: { b: St['backups'][number]; onClose: () => void; onDone: () => void }) {
  const [confirmText, setConfirm] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const go = async () => {
    setBusy(true); setErr('');
    try {
      const r = await call('backupRestore', { name: b.name, confirm: confirmText });
      toast(t('op.rs_done', { n: r.restored }));
      if (r.relogin) { toast(t('op.rs_relogin'), { err: true }); setTimeout(() => location.reload(), 1500); }
      onDone();
    } catch (e) { if (e instanceof ApiError) setErr(e.fields.confirm ?? ''); toastErr(e); } finally { setBusy(false); }
  };
  return (
    <Sheet title={t('op.rs')} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="danger" busy={busy} disabled={confirmText.trim() !== 'OBNOVIT'} onClick={go} id="rs-go">{t('op.rs_go')}</Button></>}>
      <div class="stack" id="rs-form">
        <p>{t('op.rs_lead', { t: fmtTs(b.at) })}</p>
        <p class="small mono">{b.name}</p>
        <Field label={t('op.rs_confirm')} name="confirm" value={confirmText} error={err} onInput={setConfirm} autoComplete="off" />
      </div>
    </Sheet>
  );
}

function ExportCard() {
  const [races, setRaces] = useState<Ret<'racesList'>>([]);
  const [f, setF] = useState({ from: '', to: '', race: '', full: '' });
  const [busy, setBusy] = useState('');
  useEffect(() => { call('racesList', { external: false }).then(r => { setRaces(r); if (r[0]) setF(x => ({ ...x, full: r[0].id })); }).catch(() => {}); }, []);
  const audit = (format: 'csv' | 'xlsx') => async () => {
    setBusy(format);
    try { const x = await call('auditExport', { from: f.from, to: f.to, race_id: f.race, format }); download(x.name, x.data, format === 'csv' ? 'text/csv' : XLSX); } catch (e) { toastErr(e); } finally { setBusy(''); }
  };
  const full = async () => {
    if (!f.full) return;
    setBusy('full');
    try { const x = await call('resultsExport', { race_id: f.full, format: 'xlsx' }); download(x.name, x.data, XLSX); } catch (e) { toastErr(e); } finally { setBusy(''); }
  };
  const opts = races.map(r => [r.id, `${r.name} · ${new Date(r.date_from + 'T12:00').toLocaleDateString(loc())}`] as [string, string]);
  return (
    <section class="card stack" id="ops-export">
      <h2>{t('op.ex')}</h2>
      <h3>{t('op.ex_audit')}</h3>
      <div class="row">
        <Field label={t('op.ex_from')} name="ax_from" type="date" value={f.from} onInput={v => setF({ ...f, from: v })} />
        <Field label={t('op.ex_to')} name="ax_to" type="date" value={f.to} onInput={v => setF({ ...f, to: v })} />
        <Select label={t('op.ex_race')} name="ax_race" value={f.race} onInput={v => setF({ ...f, race: v })} options={[['', t('op.ex_all')], ...opts]} />
        <Button size="small" busy={busy === 'csv'} onClick={audit('csv')} id="ax-csv">{t('op.ex_csv')}</Button>
        <Button size="small" busy={busy === 'xlsx'} onClick={audit('xlsx')} id="ax-xlsx">{t('op.ex_xlsx')}</Button>
      </div>
      <h3>{t('op.ex_racefull')}</h3>
      <div class="row">
        <Select label="" name="rx_race" value={f.full} onInput={v => setF({ ...f, full: v })} options={opts.length ? opts : [['', '—']]} />
        <Button size="small" busy={busy === 'full'} disabled={!f.full} onClick={full} id="rx-go">{t('op.ex_dl')}</Button>
      </div>
      <p class="hint small" style={{ margin: 0 }}>{t('op.ex_hint')}</p>
    </section>
  );
}

function LogCard({ d, reload: load }: { d: St; reload: () => void }) {
  const clear = async () => { try { await call('logClear'); toast(t('op.log_cleared')); load(); } catch (e) { toastErr(e); } };
  return (
    <section class="card stack" id="ops-log">
      <div class="row"><h2 class="grow" style={{ margin: 0 }}>{t('op.log')} <span class="muted small">{d.errors.size ? size(d.errors.size) : ''}</span></h2>
        {d.errors.size > 0 && <Button size="small" onClick={clear} id="log-clear">{t('op.log_clear')}</Button>}</div>
      {d.errors.tail.length ? <pre class="logbox" id="log-tail">{d.errors.tail.join('\n')}</pre> : <p class="muted">{t('op.log_none')}</p>}
      <p class="hint small" style={{ margin: 0 }}>{t('op.log_hint')}</p>
    </section>
  );
}
