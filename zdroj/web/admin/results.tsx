import { homeNat } from '../shared/home';
import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { Flag } from '../shared/flag';
import { addTexts, t } from '../shared/i18n';
import { Button, Check, Field, fieldErrors, Select, toast, toastErr } from '../shared/ui';
import { Icon } from './icons';
import { SubBadge } from './entries';
import { Racer, ResFlag, ResStatus, Seg } from './kit';
import { matches } from '../shared/search';
import type { Race } from './races';
import { MedalsView, printSheet, sheetParts } from './printres';

/** Záložka Výsledky: nastavení podkategorií a celkového pořadí, odkazy na veřejný web a tabuli, tisk, export Excel / CSV. */
addTexts({
  'race.results': 'Výsledky', 'rx.title': 'Výsledky a výstupy', 'rx.web': 'Veřejný web závodu', 'rx.web_hint': 'Přihlášení, rozjížďky podle harmonogramu, výsledky, long distance živě. Závod ve fázi Příprava není veřejný.',
  'rx.open': 'Otevřít', 'rx.embed': 'Pro vložení do jiného webu (iframe)', 'rx.board': 'Tabule (televize / projektor)', 'rx.board_hint': 'Celá obrazovka (F11). Střídání výsledků po 10 s, parametr &s= mění interval.',
  'rx.print': 'Tisk', 'rx.p_res': 'Výsledky', 'rx.p_start': 'Startovní listiny', 'rx.p_medals': 'Medailisté', 'rx.all': 'vše', 'rx.export': 'Export (s ročníkem, bez kontaktů)',
  'rx.xlsx': 'Excel (.xlsx)', 'rx.csv': 'CSV', 'rx.cfg': 'Podkategorie a celkové pořadí', 'rx.sub_min': 'Podkategorie (Master, Senior, Veterán, děti) – nejméně závodníků',
  'rx.sub_min_hint': '0 = podkategorie se nevyhlašují.', 'rx.confirm': 'Všechny výsledky z časomíry vždy potvrzovat', 'rx.confirm_hint': 'Vypnuto (výchozí): výsledek uložený v telefonu platí hned; potvrzovat se musí jen rozjížďka, kterou časoměřič uloží „K potvrzení“ (těsný dojezd, protest). Zapnuto: každý výsledek z mobilní časomíry (i dojezdy long distance) se na veřejném webu ukáže, až ho pořadatel potvrdí ve Výsledky → Zápis. Zápis v administraci je potvrzený sám. Po přepnutí závodu do stavu Proběhl se zveřejní vše.', 'rx.nested': 'Vnořené (Veterán 60+ se počítá i do Seniorů 50+ a Masterů 40+)', 'rx.ov_on': 'Celkové pořadí (součet bodů za umístění)',
  'rx.discs': 'Disciplíny v celkovém pořadí', 'rx.points': 'Body za místa (prázdné = podle pořadí)', 'rx.points_hint': 'Např. 0, 2, 3, 4 – za další místa vždy +1.',
  'rx.weights': 'Při shodě rozhoduje lepší umístění v disciplíně s vyšší váhou', 'rx.saved': 'Uloženo.', 'rx.save': 'Uložit', 'rx.ics': 'Kalendář (ICS)', 'rx.overall': 'Celkově', 'rx.medals': 'Medailisté', 'rx.outputs': 'Web, tabule, tisk', 'rx.refresh': 'Načíst znovu', 'rx.none': 'Zatím žádné výsledky.', 'rx.prov': 'průběžné', 'rx.rank': 'Poř.', 'rx.result': 'Výsledek', 'rx.gap': 'Ztráta', 'rx.run': 'na trati', 'rx.med_hint': 'Nejlepší tři ve všech kategoriích a vyhlašovaných podkategoriích (i průběžně).', 'rx.prep': 'Závod je ve fázi Příprava – veřejný web a tabule ho zatím neukážou.', 'rx.para': 'Para celkově', 'rx.nat_all': 'Všechny státy', 'rx.reduced': 'Redukované', 'rx.reduced_hint': 'Redukované pořadí {n}: jen závodníci státu {n}, přečíslovaní (export obsahuje i listy redukovaného pořadí).', 'rx.sheet_hint': 'Výsledková listina na A4: konečné / průběžné, skupiny celé na stránce, bez ročníku a kontaktů; bez souhlasu se zveřejněním jen číslo. S vybraným státem se tiskne redukované pořadí.', 'rx.p_medals_go': 'Výběr a tisk →',
}, {
  'race.results': 'Results', 'rx.title': 'Results and outputs', 'rx.web': 'Public race website', 'rx.web_hint': 'Entries, heats by schedule, results, long distance live. A race in Preparation is not public.',
  'rx.open': 'Open', 'rx.embed': 'For embedding in another website (iframe)', 'rx.board': 'Board (TV / projector)', 'rx.board_hint': 'Full screen (F11). Results rotate every 10 s, &s= changes the interval.',
  'rx.print': 'Print', 'rx.p_res': 'Results', 'rx.p_start': 'Start lists', 'rx.p_medals': 'Medallists', 'rx.all': 'all', 'rx.export': 'Export (with year of birth, no contacts)',
  'rx.xlsx': 'Excel (.xlsx)', 'rx.csv': 'CSV', 'rx.cfg': 'Subcategories and overall ranking', 'rx.sub_min': 'Subcategories (Master, Senior, Veteran, kids) – minimum competitors',
  'rx.sub_min_hint': '0 = no subcategories.', 'rx.confirm': 'Always confirm all timing results', 'rx.confirm_hint': 'Off (default): a result saved on the phone is valid at once; only a heat the timekeeper saves “For confirmation” (close finish, protest) needs confirming. On: every result from mobile timing (long distance finishes too) appears on the public website once the organiser confirms it in Results → Entry. Entries made in the administration are confirmed automatically. When the race is set to Finished, everything is published.', 'rx.nested': 'Nested (Veteran 60+ also counts in Senior 50+ and Master 40+)', 'rx.ov_on': 'Overall ranking (sum of placing points)',
  'rx.discs': 'Events in the overall ranking', 'rx.points': 'Points per place (empty = by place)', 'rx.points_hint': 'E.g. 0, 2, 3, 4 – then +1 per place.',
  'rx.weights': 'Ties are broken by the better place in the event with the higher weight', 'rx.saved': 'Saved.', 'rx.save': 'Save', 'rx.ics': 'Calendar (ICS)', 'rx.overall': 'Overall', 'rx.medals': 'Medallists', 'rx.outputs': 'Web, board, print', 'rx.refresh': 'Reload', 'rx.none': 'No results yet.', 'rx.prov': 'provisional', 'rx.rank': 'Pos.', 'rx.result': 'Result', 'rx.gap': 'Gap', 'rx.run': 'on course', 'rx.med_hint': 'Top three in all categories and announced subcategories (also provisional).', 'rx.prep': 'The race is in Preparation – the public website and board do not show it yet.', 'rx.para': 'Para overall', 'rx.nat_all': 'All countries', 'rx.reduced': 'Reduced', 'rx.reduced_hint': 'Reduced ranking {n}: only {n} competitors, renumbered (the export also contains reduced sheets).', 'rx.sheet_hint': 'A4 results sheet: final / provisional, groups kept on one page, no year of birth or contacts; without consent to publish only the bib. With a country selected the reduced ranking is printed.', 'rx.p_medals_go': 'Select and print →',
});

type Cfg = Ret<'resultsCfg'>;

export function download(name: string, b64: string, type: string) {
  const bin = atob(b64); const u = new Uint8Array(bin.length);
  for (let i = 0; i < bin.length; i++) u[i] = bin.charCodeAt(i);
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([u], { type })); a.download = name; a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 2000);
}

type View = Ret<'resultsView'>;
type Grp = View['events'][number]['groups'][number];

/** Výsledky: přepínač disciplín (+ celkově, medailisté), tabulky po kategoriích s podkategoriemi; výstupy (web, tabule, tisk, export). */
export function ResultsTab({ race }: { race: Race }) {
  const [v, setV] = useState<View | null>(null);
  const [d, setD] = useState('');
  const [nat, setNat] = useState('');
  const [q, setQ] = useState('');
  const [cat, setCat] = useState('');
  const [busy, setBusy] = useState('');
  const load = () => call('resultsView', { race_id: race.id, nat }).then(setV).catch(toastErr);
  useEffect(() => { load(); }, [race.id, nat]);
  const base = location.pathname.replace(/[^/]*$/, '');
  const web = `${base}zavod.php?z=${encodeURIComponent(race.slug)}`;
  const codes = race.events.map(e => e.code);
  const exp = async (format: 'xlsx' | 'csv') => {
    setBusy(format);
    try { const x = await call('resultsExport', { race_id: race.id, format, nat }); download(x.name, x.data, format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv'); }
    catch (e) { toastErr(e); } finally { setBusy(''); }
  };
  const tabs: [string, string][] = v ? [...v.events.filter(e => e.groups.length).map(e => [e.code, e.name] as [string, string]), ...(v.overall ? [['ALL', t('rx.overall')] as [string, string]] : []), ...(v.para?.groups.length ? [['PARA', t('rx.para')] as [string, string]] : []),
    ['MED', t('rx.medals')], ['OUT', t('rx.outputs')]] : [];
  const cur = tabs.some(x => x[0] === d) ? d : tabs[0]?.[0] ?? 'OUT';
  const P = v?.people ?? {};
  const hit = (id: string) => { const p = P[id]; return matches(q, { bib: p?.bib, text: [p?.first, p?.last, p?.club, p?.nat] }); };
  const allGroups: Grp[] = cur === 'ALL' ? (v?.overall?.groups as Grp[] ?? []) : cur === 'PARA' ? (v?.para?.groups as Grp[] ?? []) : v?.events.find(e => e.code === cur)?.groups ?? [];
  const groups = allGroups.filter(g => !cat || g.name === cat);
  return (
    <div class="stack" id="results">
      {race.status === 'prep' && <p class="note">{t('rx.prep')}</p>}
      {v?.nat && <p class="note small" id="rx-reduced">{t('rx.reduced_hint', { n: v.nat })}</p>}
      <div class="row">
        <Seg id="rx-tabs" wrap items={tabs} value={cur} onChange={setD} />
        <span class="grow" />
        {v && v.nats.length > 0 && <Select label="" name="rnat" value={nat} onInput={setNat} options={[['', t('rx.nat_all')], ...v.nats.map(x => [x.nat, `${t('rx.reduced')} ${x.nat} (${x.n})`] as [string, string])]} />}
        <Button size="small" onClick={load} title={t('rx.refresh')}>⟳</Button>
        <Button size="small" busy={busy === 'xlsx'} onClick={() => exp('xlsx')}><Icon name="download" size={16} /> Excel</Button>
        <Button size="small" busy={busy === 'csv'} onClick={() => exp('csv')}>CSV</Button>
      </div>
      {cur !== 'OUT' && cur !== 'MED' && <div class="card stack">
        <div class="toolbar"><label class="field grow"><span class="sr-only">{t('en.search')}</span><input type="search" placeholder={t('en.search')} value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} /></label>
          <Select label="" name="rcat" value={cat} onInput={setCat} options={[['', t('en.cat_all')], ...[...new Set(allGroups.map(g => g.name))].map(n => [n, n] as [string, string])]} />
          {v && sheetParts(v, cur).length > 0 && <Button size="small" id="r-print" title={t('rx.sheet_hint')} onClick={() => printSheet(race, v, cur)}><Icon name="print" size={16} /> {t('pr.sheet')}</Button>}</div>
        {!groups.length && <p class="muted">{t('rx.none')}</p>}
        {groups.map(g => <ResGroup g={g} P={P} hit={hit} />)}
      </div>}
      {cur === 'MED' && v && <MedalsView race={race} v={v} />}
      {cur === 'OUT' && <Outputs race={race} web={web} base={base} codes={codes} v={v} go={setD} />}
    </div>
  );
}

export function ResGroup({ g, P, hit }: { g: Grp; P: View['people']; hit: (id: string) => boolean }) {
  const rows = g.rows.filter(r => hit(r.id));
  if (!rows.length) return null;
  return (
    <div class="resgrp">
      <h3 class="grphead">{g.name} <ResFlag complete={g.complete} /></h3>
      <div class="tablewrap"><table class="table restable">
        <thead><tr><th class="num">{t('rx.rank')}</th><th colSpan={2}>{t('en.name')}</th><th>{t('rg.sub')}</th><th>{t('rx.result')}</th><th class="hide-s">{t('rx.gap')}</th></tr></thead>
        <tbody>{rows.map(r => { const p = P[r.id]; return (
          <tr class={r.rank !== null && r.rank <= 3 && !r.status ? 'pod p' + r.rank : ''}>
            <td class="num mono"><b>{r.rank !== null ? r.rank + '.' : ''}</b></td>
            <td colSpan={2}><Racer id={p?.team ? null : r.id} bib={p?.bib ?? null} color={p?.color} first={p?.first} last={p?.last} club={p?.club} extra={p?.nat && p.nat !== homeNat.value ? <Flag code={p.nat} /> : undefined} /></td>
            <td>{p?.sub && <SubBadge sub={p.sub} />}</td>
            <td class="mono small"><ResStatus s={r.status} /> {r.res}</td>
            <td class="mono small hide-s">{r.gap}</td>
          </tr>); })}</tbody>
      </table></div>
      {(g.subs ?? []).some(sb => sb.rows.some(r => r.rank !== null)) && <div class="subgrid">{g.subs!.filter(sb => sb.rows.some(r => r.rank !== null)).map(sb => <div class="subbox"><SubBadge sub={sb.sub} />
        {sb.rows.filter(r => r.rank !== null).slice(0, 6).map(r => <div class="row small"><b class="mono">{r.rank}.</b><span class="grow"><Racer id={P[r.id]?.team ? null : r.id} bib={P[r.id]?.bib ?? null} color={P[r.id]?.color} first={P[r.id]?.first} last={P[r.id]?.last} /></span></div>)}</div>)}</div>}
    </div>
  );
}

function Outputs({ race, web, base, codes, v, go }: { race: Race; web: string; base: string; codes: string[]; v: View | null; go: (d: string) => void }) {
  const P = (mode: string, d = '') => <a class="btn small" target="_blank" rel="noopener" href={`${web}&print=${mode}${d ? '&d=' + d : ''}`}>{d || t('rx.all')}</a>;
  const sheets: [string, string][] = v ? [...v.events.map(e => [e.code, e.code] as [string, string]), ['ALL', t('rx.overall')], ['PARA', t('rx.para')]].filter(([k]) => sheetParts(v, k).length > 0) as [string, string][] : [];
  return (
    <div class="grid2 ops">
      <div class="card stack">
        <h3>{t('rx.web')}</h3>
        <p class="muted small">{t('rx.web_hint')}</p>
        <div class="row"><a class="btn primary" href={web} target="_blank" rel="noopener">{t('rx.open')}</a><code class="small">{location.origin + web}</code></div>
        <p class="small muted">{t('rx.embed')}: <code>{`${location.origin + web}&embed=1`}</code> · <a href={`${base}ics.php?z=${encodeURIComponent(race.slug)}`}>{t('rx.ics')}</a></p>
        <h3>{t('rx.board')}</h3>
        <p class="muted small">{t('rx.board_hint')}</p>
        <div class="row">{codes.map(c => <a class="btn small" target="_blank" rel="noopener" href={`${base}tabule.php?z=${encodeURIComponent(race.slug)}&d=${c}`}>{c}</a>)}</div>
      </div>
      <div class="card stack">
        <h3>{t('rx.print')}</h3>
        <div class="row" id="rx-sheets"><strong class="grow0">{t('pr.sheet')}:</strong>{sheets.length ? sheets.map(([k, l]) => <button type="button" class="btn small" data-sheet={k} onClick={() => printSheet(race, v!, k)}>{l}</button>) : <span class="muted small">{t('rx.none')}</span>}</div>
        <div class="row"><strong>{t('rx.p_start')}:</strong>{P('start')}{codes.map(c => P('start', c))}</div>
        <div class="row"><strong>{t('rx.p_medals')}:</strong><button type="button" class="btn small" onClick={() => go('MED')}>{t('rx.p_medals_go')}</button></div>
        <p class="small muted">{t('rx.sheet_hint')}</p>
        <p class="small muted"><a href={`#race/${race.id}/settings/results`}>{t('rx.cfg')} →</a></p>
      </div>
    </div>
  );
}

/** Nastavení výsledků (Nastavení → Výsledky): podkategorie, celkové pořadí. */
export function ResultsCfg({ race }: { race: Race }) {
  const [cfg, setCfg] = useState<Cfg | null>(null);
  const [busy, setBusy] = useState(false);
  const [errs, setErrs] = useState<Record<string, string>>({});
  useEffect(() => { call('resultsCfg', { race_id: race.id }).then(setCfg).catch(toastErr); }, [race.id]);
  const codes = race.events.map(e => e.code);
  const save = async () => {
    if (!cfg) return;
    setBusy(true); setErrs({});
    try { await call('resultsCfgSave', { race_id: race.id, ...cfg }); toast(t('rx.saved')); }
    catch (e) { setErrs(fieldErrors(e)); toastErr(e); } finally { setBusy(false); }
  };
  const discs: ('S' | 'T' | 'L')[] = (['S', 'T', 'L'] as const).filter(d => codes.includes(d));
  if (!cfg) return null;
  return (
    <div class="card stack" id="rx-cfg">
        <h3>{t('rx.cfg')}</h3>
        <Field label={t('rx.sub_min')} name="sub_min" type="number" value={String(cfg.sub_min)} hint={t('rx.sub_min_hint')} onInput={v => setCfg({ ...cfg, sub_min: Math.max(0, Math.min(50, parseInt(v) || 0)) })} />
        <Check label={t('rx.nested')} checked={cfg.sub_nested} onChange={v => setCfg({ ...cfg, sub_nested: v })} />
        <Check label={t('rx.confirm')} name="confirm_all" checked={cfg.confirm_all} onChange={v => setCfg({ ...cfg, confirm_all: v })} />
        <small class="muted" style={{ marginTop: '-6px' }}>{t('rx.confirm_hint')}</small>
        <Check label={t('rx.ov_on')} checked={cfg.overall.on} onChange={v => setCfg({ ...cfg, overall: { ...cfg.overall, on: v } })} />
        {cfg.overall.on && <>
          <div><span class="small">{t('rx.discs')}</span><div class="chips">{discs.map(d => <button type="button" class={'chip' + (cfg.overall.discs.includes(d) ? ' on' : '')}
            onClick={() => setCfg({ ...cfg, overall: { ...cfg.overall, discs: cfg.overall.discs.includes(d) ? cfg.overall.discs.filter(x => x !== d) : [...cfg.overall.discs, d] } })}>{d}</button>)}</div></div>
          <Field label={t('rx.points')} name="points" value={cfg.overall.points} hint={t('rx.points_hint')} error={errs.points} onInput={v => setCfg({ ...cfg, overall: { ...cfg.overall, points: v } })} />
          <div><span class="small">{t('rx.weights')}</span><div class="row">{(['S', 'T', 'L'] as const).map(d => <label class="row small">{d}
            <input type="number" min={1} max={9} value={cfg.overall.weights[d]} style={{ width: '4em' }} onInput={e => setCfg({ ...cfg, overall: { ...cfg.overall, weights: { ...cfg.overall.weights, [d]: Math.max(1, Math.min(9, parseInt((e.target as HTMLInputElement).value) || 1)) } } })} /></label>)}</div></div>
        </>}
        <div><Button variant="primary" busy={busy} onClick={save}>{t('rx.save')}</Button></div>
    </div>
  );
}
