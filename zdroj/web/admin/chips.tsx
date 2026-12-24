// Čipová časomíra (2.9.80, etapa 1): čísla čipů závodníků (párování i čtečkou), načtení souboru průjezdů a vyhodnocení do long distance,
// formát průjezdů nastavitelný pro různé systémy (výchozí RACE RESULT).
// 2.9.81 (etapa 2): průjezdy živě – most na notebooku u dekodéru (stahnout/most-cipy.py, PIN čipové časomíry), stav mostu a hodiny dekodéru.
import { useEffect, useMemo, useRef, useState } from 'preact/hooks';
import { call, type Args, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { norm } from '../shared/search';
import { Badge, Button, Sheet, ask, toast, toastErr } from '../shared/ui';
import { Racer } from './kit';
import { type Race } from './races';

addTexts({
  'cp.title': 'Čipová časomíra', 'cp.intro': 'Čipy závodníků a průjezdy z čipové časomíry (RACE RESULT nebo jiné – formát se nastavuje dole). Průjezdy ze souboru se vyhodnotí do long distance jako dojezdy; ostatní zápisy časomíry zůstávají.',
  'cp.chips': 'Čipy závodníků', 'cp.with': 'S čipem {n} z {m}', 'cp.only_no': 'jen bez čipu', 'cp.search': 'Hledat číslo, jméno nebo čip', 'cp.chip': 'Čip', 'cp.cat': 'Kategorie',
  'cp.scan': 'Čtečkou: klepněte do pole čipu u závodníka a načtěte čip – po Enter se uloží a kurzor skočí na dalšího závodníka bez čipu.',
  'cp.saved': 'Čip {c} uložen u čísla {n}.', 'cp.removed': 'Čip u čísla {n} odebrán.', 'cp.bulk': 'Hromadně vložit…', 'cp.clear_chips': 'Smazat všechny čipy', 'cp.clear_chips_q': 'Smazat čísla čipů u všech {n} závodníků?',
  'cp.bulk_t': 'Hromadné párování čipů', 'cp.bulk_h': 'Řádky „číslo;čip“ (z Excelu, CSV, se středníkem, čárkou nebo tabulátorem). Číslo, které je ve víc sadách (Open i Sport), doplňte sadou nebo kategorií: „1;A100;Sport“.',
  'cp.preview': 'Náhled', 'cp.pairs_n': '{n} dvojic, změní se {c}.', 'cp.save_pairs': 'Uložit čipy', 'cp.pairs_ok': 'Uloženo čipů: {n}.',
  'cp.reads': 'Průjezdy ze souboru', 'cp.reads_h': 'Soubor průjezdů z dekodéru (RACE RESULT: soubor z USB nebo export průjezdů) nebo z jiné časomíry. Opakovaně nahraný soubor nevadí – uložené průjezdy se přeskočí.',
  'cp.file': 'Soubor…', 'cp.paste': 'nebo vložte text průjezdů', 'cp.import': 'Uložit a vyhodnotit', 'cp.reapply': 'Znovu vyhodnotit', 'cp.reapply_t': 'Po doplnění čipů nebo startu vlny se nezpracované průjezdy vyhodnotí znovu.',
  'cp.clear_reads': 'Smazat průjezdy', 'cp.clear_reads_q': 'Smazat všechny načtené průjezdy čipů? Dojezdy zapsané do long distance zůstanou (opravují se tam).',
  'cp.n': 'Řádků {lines} · průjezdů {reads} · jiné místo {loc} · nečitelné {bad} · známé čipy {known} · neznámé {unknown} · už uložené {dup} · nové {new}',
  'cp.applied': 'Dojezdy: {finish} · opakované čtení {dup} · po cíli {done} · před startem {early} · neznámý čip {unknown} · mimo long distance {other}',
  'cp.time': 'Čas', 'cp.loc': 'Místo', 'cp.racer': 'Závodník', 'cp.state': 'Stav', 'cp.unknown': 'neznámý čip', 'cp.dup': 'uloženo',
  'cp.st_': 'čeká', 'cp.st_used': 'dojezd ✓', 'cp.st_dup': 'opakované čtení', 'cp.st_done': 'po cíli', 'cp.st_early': 'před startem', 'cp.st_unknown': 'neznámý čip', 'cp.st_other': 'mimo long distance',
  'cp.last': 'Poslední průjezdy', 'cp.none': 'Zatím žádné průjezdy.',
  'cp.cfg': 'Formát a pravidla', 'cp.preset': 'Systém', 'cp.p_raceresult': 'RACE RESULT – dekodér (soubor průjezdů)', 'cp.p_csv': 'CSV – čip, čas', 'cp.p_custom': 'Vlastní',
  'cp.bib': 'Čip nese startovní číslo (čipy s číslem – bez párování)', 'cp.delim': 'Oddělovač', 'cp.d_auto': 'automaticky', 'cp.d_tab': 'tabulátor', 'cp.header': 'První řádek je záhlaví',
  'cp.cols': 'Sloupec (od 1; 0 = není)', 'cp.c_chip': 'čip / číslo', 'cp.c_date': 'datum', 'cp.c_time': 'čas', 'cp.c_loc': 'místo / smyčka',
  'cp.tfmt': 'Formát času', 'cp.t_hms': 'hh:mm:ss.kkk (den závodu, když chybí datum)', 'cp.t_sec': 'sekundy od půlnoci', 'cp.t_ms': 'ms od 1970', 'cp.t_iso': 'ISO 8601 (datum a čas)',
  'cp.offset': 'Posun hodin časomíry (ms)', 'cp.offset_h': 'Přičte se ke každému průjezdu – když hodiny dekodéru jdou jinak než server (např. −1500 = dekodér jde o 1,5 s napřed).',
  'cp.locs': 'Jen místa / smyčky', 'cp.locs_h': 'Např. „1“ nebo „1,2“ – ostatní průjezdy se přeskočí. Prázdné = všechny.',
  'cp.dedup': 'Opakované čtení do (s)', 'cp.min': 'Nejkratší čas na trati (s)', 'cp.min_h': 'Průjezdy dřív po startu vlny se nepočítají (start pod anténou, rozjíždění).',
  'cp.save_cfg': 'Uložit nastavení', 'cp.cfg_ok': 'Nastavení uloženo.',
  'cl.title': 'Živě z dekodéru', 'cl.on': 'připojeno', 'cl.lost': 'spojení přerušeno', 'cl.off': 'most neběží',
  'cl.intro': 'Most na notebooku v cíli čte průjezdy z dekodéru a hned je posílá sem – dojezdy se zapisují do long distance během závodu. Při výpadku signálu průjezdy čekají v notebooku a odešlou se samy.',
  'cl.src': 'Zdroj', 'cl.dec_n': 'Průjezdů v dekodéru', 'cl.total': 'Přijato', 'cl.last': 'poslední průjezd', 'cl.queue': 'Čeká v notebooku', 'cl.contact': 'Poslední spojení', 'cl.ago': 'před {s}',
  'cl.clock': 'Hodiny dekodéru', 'cl.ahead': 'o {s} s napřed', 'cl.behind': 'o {s} s pozadu', 'cl.exact': 'souhlasí se serverem', 'cl.fixed': 'srovnáno posunem',
  'cl.fix': 'Srovnat posunem {ms} ms', 'cl.fix_t': 'Nastaví posun hodin časomíry tak, aby časy průjezdů odpovídaly serveru (a tím časomíře v telefonech). Platí pro průjezdy, které ještě nejsou dojezdem.', 'cl.fix_ok': 'Posun hodin nastaven.',
  'cl.how': 'Jak spustit most', 'cl.s1': 'PIN čipové časomíry – smí jen posílat průjezdy do tohoto závodu.', 'cl.pin': 'Vytvořit PIN', 'cl.pins': 'PINy závodu →',
  'cl.s2': 'Na notebooku Python 3.8 nebo novější (python.org – při instalaci na Windows zaškrtněte „Add python.exe to PATH“) a stáhněte most:', 'cl.dl': 'Stáhnout most-cipy.py',
  'cl.s3': 'Spusťte v příkazovém řádku ve složce se staženým souborem (zeptá se na PIN):', 'cl.kind': 'Zdroj průjezdů', 'cl.k_dec': 'Dekodér RACE RESULT', 'cl.k_tcp': 'Jiná časomíra po síti (IP:port)', 'cl.k_file': 'Soubor průjezdů',
  'cl.addr': 'Adresa', 'cl.copy': 'Kopírovat', 'cl.copied': 'Zkopírováno.', 'cl.mac': 'Na Macu a v Linuxu místo „py“ napište „python3“. Dvojklik na soubor se na všechno zeptá.',
  'cl.s4': 'Vyzkoušení bez dekodéru: emulátor dekodéru s okny – klepnete na startovní číslo a pošle se průjezd (jednou nainstalujte „py -m pip install PySide6“). V druhém okně pak most s adresou dekodéru 127.0.0.1:', 'cl.emu': 'Stáhnout emulátor dekodéru',
  'cl.s4b': 'Bez instalace PySide6 jde i zkušební dekodér v příkazovém řádku (napíšete čip + Enter):',
  'cl.rr': 'Dekodér musí být v provozním režimu (Operation mode) – v testovacím režimu průjezdy neukládá. Notebook musí být ve stejné síti jako dekodér.',
  'cl.pin_t': 'PIN čipové časomíry', 'cl.pin_label': 'Most čipů', 'cl.pin_use': 'Zadejte ho mostu při spuštění. Najdete ho i v PINech závodu (👁).',
}, {
  'cp.title': 'Chip timing', 'cp.intro': 'Athletes’ chips and passings from chip timing (RACE RESULT or other – set the format below). Passings from a file are evaluated into long distance as finishes; other timing records stay.',
  'cp.chips': 'Athletes’ chips', 'cp.with': 'With chip {n} of {m}', 'cp.only_no': 'without chip only', 'cp.search': 'Search number, name or chip', 'cp.chip': 'Chip', 'cp.cat': 'Category',
  'cp.scan': 'With a reader: tap the chip field of an athlete and read the chip – Enter saves it and the cursor jumps to the next athlete without a chip.',
  'cp.saved': 'Chip {c} saved for number {n}.', 'cp.removed': 'Chip removed from number {n}.', 'cp.bulk': 'Paste in bulk…', 'cp.clear_chips': 'Delete all chips', 'cp.clear_chips_q': 'Delete the chip numbers of all {n} athletes?',
  'cp.bulk_t': 'Pair chips in bulk', 'cp.bulk_h': 'Rows “number;chip” (from Excel, CSV, separated by semicolon, comma or tab). For a number in several sets (Open and Sport) add the set or category: “1;A100;Sport”.',
  'cp.preview': 'Preview', 'cp.pairs_n': '{n} pairs, {c} will change.', 'cp.save_pairs': 'Save chips', 'cp.pairs_ok': 'Chips saved: {n}.',
  'cp.reads': 'Passings from a file', 'cp.reads_h': 'Passings file from the decoder (RACE RESULT: file from USB or passings export) or from another timing system. Uploading the same file again is fine – stored passings are skipped.',
  'cp.file': 'File…', 'cp.paste': 'or paste the passings text', 'cp.import': 'Save and evaluate', 'cp.reapply': 'Evaluate again', 'cp.reapply_t': 'After adding chips or starting a wave, unprocessed passings are evaluated again.',
  'cp.clear_reads': 'Delete passings', 'cp.clear_reads_q': 'Delete all loaded chip passings? Finishes recorded in long distance stay (correct them there).',
  'cp.n': 'Rows {lines} · passings {reads} · other location {loc} · unreadable {bad} · known chips {known} · unknown {unknown} · already stored {dup} · new {new}',
  'cp.applied': 'Finishes: {finish} · repeated read {dup} · after finish {done} · before start {early} · unknown chip {unknown} · outside long distance {other}',
  'cp.time': 'Time', 'cp.loc': 'Location', 'cp.racer': 'Athlete', 'cp.state': 'State', 'cp.unknown': 'unknown chip', 'cp.dup': 'stored',
  'cp.st_': 'waiting', 'cp.st_used': 'finish ✓', 'cp.st_dup': 'repeated read', 'cp.st_done': 'after finish', 'cp.st_early': 'before start', 'cp.st_unknown': 'unknown chip', 'cp.st_other': 'outside long distance',
  'cp.last': 'Latest passings', 'cp.none': 'No passings yet.',
  'cp.cfg': 'Format and rules', 'cp.preset': 'System', 'cp.p_raceresult': 'RACE RESULT – decoder (passings file)', 'cp.p_csv': 'CSV – chip, time', 'cp.p_custom': 'Custom',
  'cp.bib': 'The chip carries the start number (bib-coded chips – no pairing)', 'cp.delim': 'Separator', 'cp.d_auto': 'automatic', 'cp.d_tab': 'tab', 'cp.header': 'First row is a header',
  'cp.cols': 'Column (from 1; 0 = none)', 'cp.c_chip': 'chip / number', 'cp.c_date': 'date', 'cp.c_time': 'time', 'cp.c_loc': 'location / loop',
  'cp.tfmt': 'Time format', 'cp.t_hms': 'hh:mm:ss.kkk (race day if the date is missing)', 'cp.t_sec': 'seconds since midnight', 'cp.t_ms': 'ms since 1970', 'cp.t_iso': 'ISO 8601 (date and time)',
  'cp.offset': 'Timing clock offset (ms)', 'cp.offset_h': 'Added to every passing – when the decoder clock differs from the server (e.g. −1500 = the decoder is 1.5 s ahead).',
  'cp.locs': 'Only locations / loops', 'cp.locs_h': 'E.g. “1” or “1,2” – other passings are skipped. Empty = all.',
  'cp.dedup': 'Repeated read within (s)', 'cp.min': 'Shortest time on course (s)', 'cp.min_h': 'Passings earlier after the wave start do not count (start under the antenna, warm-up).',
  'cp.save_cfg': 'Save settings', 'cp.cfg_ok': 'Settings saved.',
  'cl.title': 'Live from the decoder', 'cl.on': 'connected', 'cl.lost': 'connection lost', 'cl.off': 'bridge not running',
  'cl.intro': 'A bridge on the laptop at the finish reads passings from the decoder and sends them here at once – finishes are recorded into long distance during the race. Without signal, passings wait on the laptop and are sent automatically.',
  'cl.src': 'Source', 'cl.dec_n': 'Passings in the decoder', 'cl.total': 'Received', 'cl.last': 'last passing', 'cl.queue': 'Waiting on the laptop', 'cl.contact': 'Last contact', 'cl.ago': '{s} ago',
  'cl.clock': 'Decoder clock', 'cl.ahead': '{s} s ahead', 'cl.behind': '{s} s behind', 'cl.exact': 'matches the server', 'cl.fixed': 'corrected by the offset',
  'cl.fix': 'Correct with offset {ms} ms', 'cl.fix_t': 'Sets the timing clock offset so passing times match the server (and so the timing on phones). Applies to passings that are not finishes yet.', 'cl.fix_ok': 'Clock offset set.',
  'cl.how': 'How to run the bridge', 'cl.s1': 'Chip timing PIN – it may only send passings to this race.', 'cl.pin': 'Create PIN', 'cl.pins': 'Race PINs →',
  'cl.s2': 'Python 3.8 or newer on the laptop (python.org – on Windows tick “Add python.exe to PATH” when installing) and download the bridge:', 'cl.dl': 'Download most-cipy.py',
  'cl.s3': 'Run it in a command prompt in the folder with the downloaded file (it asks for the PIN):', 'cl.kind': 'Passings source', 'cl.k_dec': 'RACE RESULT decoder', 'cl.k_tcp': 'Other timing over the network (IP:port)', 'cl.k_file': 'Passings file',
  'cl.addr': 'Address', 'cl.copy': 'Copy', 'cl.copied': 'Copied.', 'cl.mac': 'On a Mac and Linux type “python3” instead of “py”. Double-clicking the file asks for everything.',
  'cl.s4': 'Trying it without a decoder: the decoder emulator with a window – click a start number and a passing is sent (install once with “py -m pip install PySide6”). Then run the bridge in another window with decoder address 127.0.0.1:', 'cl.emu': 'Download decoder emulator',
  'cl.s4b': 'Without PySide6 there is also a command-line test decoder (type a chip + Enter):',
  'cl.rr': 'The decoder must be in operation mode – in test mode it does not store passings. The laptop must be on the same network as the decoder.',
  'cl.pin_t': 'Chip timing PIN', 'cl.pin_label': 'Chip bridge', 'cl.pin_use': 'Enter it into the bridge when starting it. It is also in the race PINs (👁).',
});

type St = Ret<'chipState'>;
type Cfg = St['cfg'];
type Ent = Ret<'entriesList'>[number];
type Imp = Ret<'chipImport'>;
const clk = (ms: number) => { const d = new Date(ms); return d.toLocaleTimeString('cs-CZ', { hour12: false }) + '.' + String(d.getMilliseconds()).padStart(3, '0'); };
const fill = (s: string, o: Record<string, number>) => Object.entries(o).reduce((a, [k, v]) => a.replace('{' + k + '}', String(v)), s);

export function ChipSettings({ race }: { race: Race }) {
  const [st, setSt] = useState<St | null>(null);
  const [ents, setEnts] = useState<Ent[]>([]);
  const load = () => Promise.all([call('chipState', { race_id: race.id }), call('entriesList', { race_id: race.id })]).then(([s, e]) => { setSt(s); setEnts(e.filter(x => x.status !== 'cancelled')); }).catch(toastErr);
  useEffect(() => { void load(); }, [race.id]);
  // 2.9.81: když most běží, průjezdy a stav mostu se obnovují každé 3 s
  const liveOn = !!st?.live && st.live.ago < 120_000;
  useEffect(() => {
    if (!liveOn) return;
    const tm = setInterval(() => { if (!document.hidden) call('chipState', { race_id: race.id }).then(setSt).catch(() => {}); }, 3000);
    return () => clearInterval(tm);
  }, [liveOn, race.id]);
  if (!st) return null;
  return <div class="stack" id="cp-page">
    <div class="card"><h3>{t('cp.title')}</h3><p class="small muted" style={{ margin: 0 }}>{t('cp.intro')}</p></div>
    <LiveCard race={race} st={st} onChanged={load} />
    <ChipList race={race} ents={ents} setEnts={setEnts} onChanged={load} />
    <ReadsCard race={race} st={st} ents={ents} onChanged={load} />
    <CfgCard race={race} cfg={st.cfg} presets={st.presets} onSaved={c => setSt({ ...st, cfg: c })} />
  </div>;
}

function ChipList({ race, ents, setEnts, onChanged }: { race: Race; ents: Ent[]; setEnts: (e: Ent[]) => void; onChanged: () => void }) {
  const [q, setQ] = useState('');
  const [onlyNo, setOnlyNo] = useState(false);
  const [edit, setEdit] = useState<Record<string, string>>({});
  const [bulk, setBulk] = useState(false);
  const box = useRef<HTMLDivElement>(null);
  const grp = useMemo(() => Object.fromEntries(race.groups.map(g => [g.id, g])), [race.groups]);
  const cat = useMemo(() => Object.fromEntries(race.categories.map(c => [c.id, (lang.value === 'en' && c.name_en) || c.name])), [race.categories]);
  const list = useMemo(() => {
    const nq = norm(q.trim());
    return [...ents].sort((a, b) => (a.bib ?? 1e9) - (b.bib ?? 1e9) || (grp[a.group_id ?? '']?.sort ?? 0) - (grp[b.group_id ?? '']?.sort ?? 0))
      .filter(e => (!onlyNo || !e.chip) && (!nq || norm(`${e.bib ?? ''} ${e.person.last_name} ${e.person.first_name} ${e.chip ?? ''}`).includes(nq)));
  }, [ents, q, onlyNo]);
  const n = ents.filter(e => e.chip).length;
  const save = async (e: Ent, next: boolean) => {
    const v = (edit[e.id] ?? e.chip ?? '').trim();
    if (v === (e.chip ?? '')) { if (next) jump(e.id); return; }
    try {
      const r = await call('chipSet', { race_id: race.id, entry_id: e.id, chip: v || null });
      setEnts(ents.map(x => x.id === e.id ? { ...x, chip: r.chip } : x));
      const ed = { ...edit }; delete ed[e.id]; setEdit(ed);
      toast(r.chip ? t('cp.saved', { c: r.chip, n: e.bib ?? '–' }) : t('cp.removed', { n: e.bib ?? '–' }));
      if (next) jump(e.id);
    } catch (err) { toastErr(err); }
  };
  // po uložení čtečkou: další závodník bez čipu v seznamu
  const jump = (id: string) => {
    const i = list.findIndex(x => x.id === id);
    const nx = list.slice(i + 1).find(x => !x.chip) ?? list[i + 1];
    if (nx) setTimeout(() => (box.current?.querySelector(`[data-chip="${nx.id}"]`) as HTMLInputElement | null)?.focus(), 30);
  };
  return <div class="card stack" id="cp-chips">
    <div class="row wrap"><h3 class="grow">{t('cp.chips')}</h3><span class="small muted" id="cp-count">{t('cp.with', { n, m: ents.length })}</span></div>
    <p class="small muted" style={{ margin: 0 }}>{t('cp.scan')}</p>
    <div class="row wrap">
      <input type="search" class="grow" placeholder={t('cp.search')} aria-label={t('cp.search')} value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} id="cp-q" />
      <label class="check small"><input type="checkbox" checked={onlyNo} onInput={e => setOnlyNo((e.target as HTMLInputElement).checked)} id="cp-onlyno" /> {t('cp.only_no')}</label>
      <Button size="small" onClick={() => setBulk(true)} id="cp-bulk">{t('cp.bulk')}</Button>
      {n > 0 && <Button size="small" variant="danger" id="cp-clear" onClick={async () => { if (!await ask(t('cp.clear_chips_q', { n }), { danger: true })) return; try { await call('chipClear', { race_id: race.id, what: 'chips' }); onChanged(); } catch (e) { toastErr(e); } }}>{t('cp.clear_chips')}</Button>}
    </div>
    <div class="cp-list" ref={box}><table class="table"><thead><tr><th>{t('cp.racer')}</th><th>{t('cp.cat')}</th><th>{t('cp.chip')}</th></tr></thead><tbody>
      {list.slice(0, 600).map(e => <tr data-cpe={e.bib ?? ''}>
        <td><Racer bib={e.bib} color={grp[e.group_id ?? '']?.color} first={e.person.first_name} last={e.person.last_name} /></td>
        <td class="small">{cat[e.category_id ?? ''] ?? ''}</td>
        <td><input type="text" class="cp-in mono" data-chip={e.id} aria-label={t('cp.chip')} autocomplete="off" spellcheck={false} value={edit[e.id] ?? e.chip ?? ''}
          onInput={ev => setEdit({ ...edit, [e.id]: (ev.target as HTMLInputElement).value })}
          onKeyDown={ev => { if (ev.key === 'Enter') { ev.preventDefault(); void save(e, true); } }} onBlur={() => { if (edit[e.id] !== undefined) void save(e, false); }} /></td>
      </tr>)}</tbody></table></div>
    {bulk && <BulkPairs race={race} onClose={() => setBulk(false)} onDone={() => { setBulk(false); onChanged(); }} />}
  </div>;
}

function BulkPairs({ race, onClose, onDone }: { race: Race; onClose: () => void; onDone: () => void }) {
  const [text, setText] = useState('');
  const [pv, setPv] = useState<Ret<'chipPairs'> | null>(null);
  const run = async (save: boolean) => {
    try {
      const r = await call('chipPairs', { race_id: race.id, text, save });
      setPv(r);
      if (save && !r.errors.length) { toast(t('cp.pairs_ok', { n: r.changed })); onDone(); }
    } catch (e) { toastErr(e); }
  };
  return <Sheet title={t('cp.bulk_t')} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button onClick={() => run(false)} id="cp-pv">{t('cp.preview')}</Button>
    <Button variant="primary" disabled={!pv || pv.errors.length > 0} onClick={() => run(true)} id="cp-psave">{t('cp.save_pairs')}</Button></>}>
    <p class="small muted">{t('cp.bulk_h')}</p>
    <textarea rows={10} class="mono" style={{ width: '100%' }} value={text} onInput={e => { setText((e.target as HTMLTextAreaElement).value); setPv(null); }} id="cp-ptext" placeholder={'12;A100\n13;A101'} />
    {pv && <div class="stack small" id="cp-pres">
      <span>{t('cp.pairs_n', { n: pv.count, c: pv.changed })}</span>
      {pv.errors.map(x => <div class="banner bad small">{x}</div>)}
    </div>}
  </Sheet>;
}

function ReadsCard({ race, st, ents, onChanged }: { race: Race; st: St; ents: Ent[]; onChanged: () => void }) {
  const [text, setText] = useState('');
  const [src, setSrc] = useState('');
  const [pv, setPv] = useState<Imp | null>(null);
  const [busy, setBusy] = useState(false);
  const byId = useMemo(() => Object.fromEntries(ents.map(e => [e.id, e])), [ents]);
  const byChip = useMemo(() => Object.fromEntries(ents.filter(e => e.chip).map(e => [e.chip!, e])), [ents]);
  const grp = useMemo(() => Object.fromEntries(race.groups.map(g => [g.id, g])), [race.groups]);
  const who = (e: Ent | undefined, bib: number | null) => e ? <Racer bib={e.bib} color={grp[e.group_id ?? '']?.color} first={e.person.first_name} last={e.person.last_name} strong={false} />
    : bib !== null ? <b>{bib}</b> : <span class="muted">{t('cp.unknown')}</span>;
  const run = async (save: boolean) => {
    if (!text.trim()) return;
    setBusy(true);
    try {
      const r = await call('chipImport', { race_id: race.id, text, src, save });
      setPv(r);
      if (save) { toast(fill(t('cp.applied'), r.applied!)); setText(''); setSrc(''); onChanged(); }
    } catch (e) { toastErr(e); }
    setBusy(false);
  };
  const sum = Object.entries(st.reads).map(([k, v]) => `${t('cp.st_' + k)} ${v}`).join(' · ');
  return <div class="card stack" id="cp-reads">
    <h3>{t('cp.reads')}</h3>
    <p class="small muted" style={{ margin: 0 }}>{t('cp.reads_h')}</p>
    <div class="row wrap">
      <label class="btn small">{t('cp.file')}<input type="file" hidden accept=".txt,.csv,.tsv,.log,text/plain,text/csv" id="cp-file" onChange={async e => {
        const el = e.target as HTMLInputElement; const f = el.files?.[0]; el.value = '';
        if (!f) return;
        setSrc(f.name.slice(0, 120)); setText(await f.text()); setPv(null);
      }} /></label>
      <span class="small muted grow">{src || t('cp.paste')}</span>
    </div>
    <textarea rows={6} class="mono small" style={{ width: '100%' }} value={text.length > 200000 ? text.slice(0, 200000) + '\n…' : text} readOnly={text.length > 200000}
      onInput={e => { setText((e.target as HTMLTextAreaElement).value); setPv(null); }} id="cp-text" />
    <div class="row wrap">
      <Button onClick={() => run(false)} disabled={busy || !text.trim()} id="cp-preview">{t('cp.preview')}</Button>
      <Button variant="primary" onClick={() => run(true)} disabled={busy || !text.trim()} id="cp-import">{t('cp.import')}</Button>
      <span class="grow" />
      <Button size="small" title={t('cp.reapply_t')} id="cp-reapply" onClick={async () => { try { toast(fill(t('cp.applied'), await call('chipApply', { race_id: race.id }))); onChanged(); } catch (e) { toastErr(e); } }}>{t('cp.reapply')}</Button>
      {st.last.length > 0 && <Button size="small" variant="danger" id="cp-clearreads" onClick={async () => { if (!await ask(t('cp.clear_reads_q'), { danger: true })) return; try { await call('chipClear', { race_id: race.id, what: 'reads' }); onChanged(); } catch (e) { toastErr(e); } }}>{t('cp.clear_reads')}</Button>}
    </div>
    {pv && <div class="stack small" id="cp-pvres">
      <span>{fill(t('cp.n'), pv.n)}</span>
      {pv.applied && <b>{fill(t('cp.applied'), pv.applied)}</b>}
      {!pv.applied && <table class="table"><thead><tr><th>{t('cp.time')}</th><th>{t('cp.chip')}</th><th>{t('cp.racer')}</th><th>{t('cp.loc')}</th></tr></thead><tbody>
        {pv.rows.map(r => <tr class={r.dup ? 'muted' : ''}><td class="mono">{clk(r.at)}</td><td class="mono">{r.chip}</td><td>{who(r.entry_id ? byId[r.entry_id] : undefined, r.bib)}</td><td>{r.loc}{r.dup ? ' · ' + t('cp.dup') : ''}</td></tr>)}</tbody></table>}
    </div>}
    <div class="row"><h4 class="grow" style={{ margin: 0 }}>{t('cp.last')}</h4><span class="small muted" id="cp-sum">{sum}</span></div>
    {!st.last.length ? <p class="small muted">{t('cp.none')}</p> : <div class="cp-list"><table class="table" id="cp-last"><thead><tr><th>{t('cp.time')}</th><th>{t('cp.chip')}</th><th>{t('cp.racer')}</th><th>{t('cp.loc')}</th><th>{t('cp.state')}</th></tr></thead><tbody>
      {st.last.map(r => <tr data-cpr={r.status}><td class="mono">{clk(r.at)}</td><td class="mono">{r.chip}</td><td>{who(byChip[r.chip], st.cfg.bib && /^\d+$/.test(r.chip) ? +r.chip : null)}</td><td>{r.loc}</td>
        <td><span class={'badge' + (r.status === 'used' ? ' good' : r.status === 'unknown' ? ' warn' : '')}>{t('cp.st_' + r.status)}</span></td></tr>)}</tbody></table></div>}
  </div>;
}

function CfgCard({ race, cfg, presets, onSaved }: { race: Race; cfg: Cfg; presets: St['presets']; onSaved: (c: Cfg) => void }) {
  const [c, setC] = useState<Cfg>(cfg);
  useEffect(() => setC(cfg), [cfg]);
  const set = (p: Partial<Cfg>) => setC({ ...c, ...p, ...(p.preset === undefined && Object.keys(p).some(k => ['delim', 'header', 'c_chip', 'c_date', 'c_time', 'c_loc', 'tfmt'].includes(k)) ? { preset: 'custom' } : {}) });
  const num = (k: keyof Cfg, label: string, min: number, max: number, hint?: string) => <label class="field"><span>{label}</span>
    <input type="number" min={min} max={max} value={String(c[k])} data-cfg={k} onInput={e => set({ [k]: Math.max(min, Math.min(max, parseInt((e.target as HTMLInputElement).value, 10) || 0)) } as Partial<Cfg>)} />
    {hint && <small class="muted">{hint}</small>}</label>;
  const save = async () => { try { onSaved(await call('chipCfgSave', { race_id: race.id, cfg: c as Args<'chipCfgSave'>['cfg'] })); toast(t('cp.cfg_ok')); } catch (e) { toastErr(e); } };
  return <div class="card stack" id="cp-cfg">
    <h3>{t('cp.cfg')}</h3>
    <label class="field"><span>{t('cp.preset')}</span><select id="cp-preset" value={c.preset} onInput={e => {
      const p = (e.target as HTMLSelectElement).value;
      setC({ ...c, preset: p, ...(presets[p] ?? {}) });
    }}>{['raceresult', 'csv', 'custom'].map(p => <option value={p}>{t('cp.p_' + p)}</option>)}</select></label>
    <label class="check"><input type="checkbox" checked={c.bib} onInput={e => set({ bib: (e.target as HTMLInputElement).checked })} id="cp-bibmode" /> {t('cp.bib')}</label>
    <div class="cm-grid">
      <label class="field"><span>{t('cp.delim')}</span><select value={c.delim} onInput={e => set({ delim: (e.target as HTMLSelectElement).value })} id="cp-delim">
        {[['auto', t('cp.d_auto')], [';', ';'], [',', ','], ['tab', t('cp.d_tab')], ['|', '|']].map(([v, l]) => <option value={v}>{l}</option>)}</select></label>
      <label class="field"><span>{t('cp.tfmt')}</span><select value={c.tfmt} onInput={e => set({ tfmt: (e.target as HTMLSelectElement).value })} id="cp-tfmt">
        {['hms', 'sec', 'ms', 'iso'].map(v => <option value={v}>{t('cp.t_' + v)}</option>)}</select></label>
    </div>
    <label class="check"><input type="checkbox" checked={c.header} onInput={e => set({ header: (e.target as HTMLInputElement).checked })} /> {t('cp.header')}</label>
    <b class="small">{t('cp.cols')}</b>
    <div class="cm-grid">
      {num('c_chip', t('cp.c_chip'), 1, 50)}{num('c_time', t('cp.c_time'), 1, 50)}{num('c_date', t('cp.c_date'), 0, 50)}{num('c_loc', t('cp.c_loc'), 0, 50)}
    </div>
    <div class="cm-grid">
      {num('offset', t('cp.offset'), -86400000, 86400000, t('cp.offset_h'))}
      <label class="field"><span>{t('cp.locs')}</span><input value={c.locs} maxLength={100} onInput={e => set({ locs: (e.target as HTMLInputElement).value })} id="cp-locs" /><small class="muted">{t('cp.locs_h')}</small></label>
      {num('dedup', t('cp.dedup'), 0, 600)}{num('min', t('cp.min'), 0, 7200, t('cp.min_h'))}
    </div>
    <div class="row"><Button variant="primary" onClick={save} id="cp-savecfg">{t('cp.save_cfg')}</Button></div>
  </div>;
}

const ago = (ms: number) => ms < 60_000 ? Math.round(ms / 1000) + ' s' : ms < 7_200_000 ? Math.round(ms / 60_000) + ' min' : Math.round(ms / 3_600_000) + ' h';
const secs = (ms: number) => (Math.abs(ms) / 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { maximumFractionDigits: 1, minimumFractionDigits: 1 });

/** 2.9.81: stav mostu u dekodéru a návod ke spuštění. */
function LiveCard({ race, st, onChanged }: { race: Race; st: St; onChanged: () => void }) {
  const l = st.live;
  const state = !l ? 'off' : l.ago < 30_000 ? 'on' : l.ago < 7_200_000 ? 'lost' : 'off';
  const [kind, setKind] = useState<'dec' | 'tcp' | 'file'>('dec');
  const [addr, setAddr] = useState('192.168.1.10');
  const [pin, setPin] = useState<string | null>(null);
  const base = location.href.split('#')[0].replace(/[^/]*$/, '');
  const server = base.replace(/\/$/, '');
  const q = (v: string) => /[\s"]/.test(v) ? '"' + v.replace(/"/g, '') + '"' : v;
  const cmd = `py most-cipy.py --server ${server} --zavod ${race.slug} ${kind === 'dec' ? '--dekoder' : kind === 'tcp' ? '--tcp' : '--soubor'} ${q(addr.trim() || '…')}`;
  const copy = (v: string) => navigator.clipboard?.writeText(v).then(() => toast(t('cl.copied'))).catch(() => {});
  // potřebný posun = −odchylka hodin dekodéru; tlačítko, když se liší o víc než 0,2 s
  const need = l?.clock != null ? -Math.round(l.clock / 10) * 10 : null;
  const off = need !== null && Math.abs(need - st.cfg.offset) > 200;
  const fix = async () => {
    try { await call('chipCfgSave', { race_id: race.id, cfg: { ...st.cfg, offset: need! } as Args<'chipCfgSave'>['cfg'] }); toast(t('cl.fix_ok')); onChanged(); } catch (e) { toastErr(e); }
  };
  const mkPin = async () => {
    const end = new Date((race.date_to || race.date_from) + 'T23:59:00'); end.setDate(end.getDate() + 1);
    try {
      const r = await call('pinCreate', { race_id: race.id, label: t('cl.pin_label'), kind: 'chip', valid_from: Math.floor(Date.now() / 1000) - 60, valid_to: Math.floor(end.getTime() / 1000) });
      setPin(r.pin);
    } catch (e) { toastErr(e); }
  };
  const row = (k: string, v: preact.ComponentChildren) => <div class="dl"><span>{k}</span><span>{v}</span></div>;
  return <div class="card stack" id="cp-live" data-live={state}>
    <div class="row"><h3 class="grow">{t('cl.title')}</h3><Badge kind={state === 'on' ? 'good' : state === 'lost' ? 'warn' : undefined}>{t('cl.' + state)}</Badge></div>
    <p class="small muted" style={{ margin: 0 }}>{t('cl.intro')}</p>
    {l && state !== 'off' && <div class="det-kv" id="cl-state">
      {row(t('cl.src'), <>{l.host || l.src}{l.mode ? <span class="muted"> · {l.mode}</span> : ''}{l.ver ? <span class="muted"> · most {l.ver}</span> : ''}</>)}
      {row(t('cl.contact'), t('cl.ago', { s: ago(l.ago) }))}
      {l.dec_n !== null && row(t('cl.dec_n'), <b>{l.dec_n}</b>)}
      {row(t('cl.total'), <>{l.total}{l.last_ago !== null ? <span class="muted"> · {t('cl.last')} {t('cl.ago', { s: ago(l.last_ago) })}</span> : ''}</>)}
      {l.queue > 0 && row(t('cl.queue'), <Badge kind="warn">{l.queue}</Badge>)}
      {l.clock !== null && row(t('cl.clock'), <span class="row wrap" style={{ gap: '8px' }}>
        <span id="cl-clock">{Math.abs(l.clock) < 50 ? t('cl.exact') : t(l.clock > 0 ? 'cl.ahead' : 'cl.behind', { s: secs(l.clock) })}{!off && Math.abs(l.clock) >= 50 ? ' · ' + t('cl.fixed') : ''}</span>
        {off && <Button size="small" onClick={fix} title={t('cl.fix_t')} id="cl-fix">{t('cl.fix', { ms: need! })}</Button>}</span>)}
    </div>}
    {l?.err && state !== 'off' && <div class="banner warn small" id="cl-err">⚠ {l.err}</div>}
    <details open={state === 'off'} id="cl-how">
      <summary><b>{t('cl.how')}</b></summary>
      <ol class="stack small" style={{ paddingLeft: '1.2em' }}>
        <li>{t('cl.s1')} <span class="row wrap" style={{ display: 'inline-flex', gap: '8px' }}><Button size="small" onClick={mkPin} id="cl-pin">{t('cl.pin')}</Button>
          <a class="small" href={`#race/${race.id}/settings/pins`}>{t('cl.pins')}</a></span></li>
        <li>{t('cl.s2')} <a class="btn small" href={base + 'stahnout/most-cipy.py'} download="most-cipy.py" id="cl-dl">⬇ {t('cl.dl')}</a></li>
        <li><div class="stack">{t('cl.s3')}
          <div class="cm-grid">
            <label class="field"><span>{t('cl.kind')}</span><select value={kind} id="cl-kind" onInput={e => { const k = (e.target as HTMLSelectElement).value as 'dec'; setKind(k); setAddr(k === 'dec' ? '192.168.1.10' : k === 'tcp' ? '192.168.1.10:4000' : 'pruchody.txt'); }}>
              <option value="dec">{t('cl.k_dec')}</option><option value="tcp">{t('cl.k_tcp')}</option><option value="file">{t('cl.k_file')}</option></select></label>
            <label class="field"><span>{t('cl.addr')}</span><input value={addr} onInput={e => setAddr((e.target as HTMLInputElement).value)} id="cl-addr" spellcheck={false} /></label>
          </div>
          <div class="row"><code class="grow cl-cmd" id="cl-cmd">{cmd}</code><Button size="small" onClick={() => copy(cmd)}>{t('cl.copy')}</Button></div>
          <span class="muted">{t('cl.mac')}</span>
          {kind === 'dec' && <span class="muted">{t('cl.rr')}</span>}
        </div></li>
        <li><div class="stack">{t('cl.s4')}
          <div><a class="btn small" href={base + 'stahnout/emulator-dekoderu.py'} download="emulator-dekoderu.py" id="cl-emu">⬇ {t('cl.emu')}</a></div>
          <code class="cl-cmd">py emulator-dekoderu.py</code>
          <code class="cl-cmd">{`py most-cipy.py --server ${server} --zavod ${race.slug} --dekoder 127.0.0.1`}</code>
          <span class="muted">{t('cl.s4b')} <code>py most-cipy.py --zkusebni-dekoder</code></span></div></li>
      </ol>
    </details>
    {pin && <Sheet title={t('cl.pin_t')} onClose={() => setPin(null)} actions={<Button variant="primary" onClick={() => setPin(null)}>{t('pin.noted')}</Button>}>
      <p class="pin-big" id="cl-pinval">{pin}</p><p class="small muted">{t('cl.pin_use')}</p>
    </Sheet>}
  </div>;
}
