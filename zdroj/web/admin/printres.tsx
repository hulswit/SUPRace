import { homeNat } from '../shared/home';
import { render, type ComponentChildren } from 'preact';
import { useState } from 'preact/hooks';
import type { Ret } from '../shared/api';
import { Flag } from '../shared/flag';
import { addTexts, lang, t } from '../shared/i18n';
import { Badge, Button, Check, toast } from '../shared/ui';
import { Icon } from './icons';
import { SubBadge } from './entries';
import { nm, Racer, Seg } from './kit';
import { printJsx } from './printheats';
import { fmtRange, type Race } from './races';

/**
 * Tisk výsledků jako 0.21 (2.9.3):
 * - Výsledková listina (0.21.6) – A4 na výšku, záhlaví (závod, místo, datum, organizace), KONEČNÉ / PRŮBĚŽNÉ VÝSLEDKY a jak se pořadí počítá,
 *   tabulka za každou skupinu (mezi stránky se nedělí). Bez souhlasu se zveřejněním jen číslo; ročník, kontakty ani poznámky se netisknou.
 *   Para závod: každá para disciplína a para celkově na vlastní straně (0.21.9).
 * - Medailisté (0.14.25–0.21.5) – výběr disciplíny, podkategorie, jen konečné, seskupení podle kategorie a pohlaví nebo podle disciplín;
 *   tisk se snaží vejít na jednu A4 (písmo 12 → 8 pt, pak bez klubu), jinak pokračuje na další straně.
 */
addTexts({
  'pr.sheet': 'Výsledková listina', 'pr.sheet_t': 'Výsledková listina – {d}', 'pr.final': 'KONEČNÉ VÝSLEDKY', 'pr.prov': 'PRŮBĚŽNÉ VÝSLEDKY', 'pr.none': 'Zatím bez výsledků.',
  'pr.reduced': '{n} (redukované pořadí)', 'pr.overall': 'Celkové pořadí', 'pr.rank': 'Poř.', 'pr.bib': 'Č.', 'pr.name': 'Příjmení a jméno', 'pr.club': 'Klub', 'pr.nat': 'Stát',
  'pr.sub': 'Podkat.', 'pr.res': 'Výsledek', 'pr.time': 'Čas', 'pr.gap': 'Ztráta', 'pr.pts': 'Body', 'pr.anon': 'bez souhlasu se zveřejněním', 'pr.team': 'Tým', 'pr.members': 'Členové',
  'pr.n1': '{n} startující', 'pr.n2': '{n} startující', 'pr.n5': '{n} startujících', 'pr.nov': '{n} v celkovém pořadí',
  'pr.r_heats': 'pořadí podle finále (A, B, C…), pak podle vyřazení v dřívějších kolech', 'pr.r_ld': 'pořadí podle výsledného času (čas na trati + penalizace)',
  'pr.r_relay': 'pořadí týmů podle času v cíli (+ penalizace)', 'pr.r_ov': 'součet bodů za umístění v disciplínách {d}; nejnižší součet vyhrává',
  'pr.r_pld': '(čas na trati + penalizace) × faktor třídy PD', 'pr.r_pheats': 'časované jízdy – součet bez nejhorší × faktor třídy PD', 'pr.r_pov': 'součet přepočtených časů z disciplín para závodu',
  'pr.para': 'Para {d}', 'pr.para_ov': 'Para celkově', 'pr.empty': 'Disciplína zatím nemá výsledky.', 'pr.para_empty': 'Para závod zatím nemá výsledky.',
  'md.disc': 'Disciplína', 'md.all': 'Všechny', 'md.by': 'Seskupit', 'md.by_grp': 'kategorie a pohlaví', 'md.by_disc': 'disciplíny', 'md.sub': 'podkategorie', 'md.final': 'jen konečné',
  'md.print': 'Tisknout {d}', 'md.print_all': 'Tisknout vše', 'md.none': 'Zatím nikdo nemá umístění na stupních vítězů.', 'md.none_sel': 'Pro tento výběr zatím nejsou medailisté.',
  'md.none_final': 'Pro tento výběr zatím nejsou medailisté s konečnými výsledky – průběžné ukáže vypnutí „jen konečné“.', 'md.prov': 'PRŮBĚŽNÉ', 'md.title': 'Medailisté',
  'md.ov': 'celkově {n}.', 'md.overflow': 'Medailisté se nevešli na jednu stránku – tisk pokračuje na další.',
}, {
  'pr.sheet': 'Results sheet', 'pr.sheet_t': 'Results – {d}', 'pr.final': 'FINAL RESULTS', 'pr.prov': 'PROVISIONAL RESULTS', 'pr.none': 'No results yet.',
  'pr.reduced': '{n} (reduced ranking)', 'pr.overall': 'Overall ranking', 'pr.rank': 'Pos.', 'pr.bib': 'No.', 'pr.name': 'Name', 'pr.club': 'Club', 'pr.nat': 'Nat.',
  'pr.sub': 'Subcat.', 'pr.res': 'Result', 'pr.time': 'Time', 'pr.gap': 'Gap', 'pr.pts': 'Points', 'pr.anon': 'no consent to publish', 'pr.team': 'Team', 'pr.members': 'Members',
  'pr.n1': '{n} starter', 'pr.n2': '{n} starters', 'pr.n5': '{n} starters', 'pr.nov': '{n} in the overall ranking',
  'pr.r_heats': 'ranked by final (A, B, C…), then by elimination in earlier rounds', 'pr.r_ld': 'ranked by result time (course time + penalties)',
  'pr.r_relay': 'teams ranked by finish time (+ penalties)', 'pr.r_ov': 'sum of placing points in {d}; lowest sum wins',
  'pr.r_pld': '(course time + penalties) × PD class factor', 'pr.r_pheats': 'timed runs – sum without the worst × PD class factor', 'pr.r_pov': 'sum of adjusted times from the para events',
  'pr.para': 'Para {d}', 'pr.para_ov': 'Para overall', 'pr.empty': 'The event has no results yet.', 'pr.para_empty': 'The para race has no results yet.',
  'md.disc': 'Event', 'md.all': 'All', 'md.by': 'Group by', 'md.by_grp': 'category and gender', 'md.by_disc': 'events', 'md.sub': 'subcategories', 'md.final': 'final only',
  'md.print': 'Print {d}', 'md.print_all': 'Print all', 'md.none': 'Nobody has a podium place yet.', 'md.none_sel': 'No medallists for this selection yet.',
  'md.none_final': 'No medallists with final results for this selection yet – untick “final only” to see provisional ones.', 'md.prov': 'PROVISIONAL', 'md.title': 'Medallists',
  'md.ov': 'overall {n}.', 'md.overflow': 'The medallists did not fit on one page – printing continues on the next one.',
});

export type RView = Ret<'resultsView'>;
type Grp = RView['events'][number]['groups'][number];
type Row = Grp['rows'][number];
type Medal = RView['medals'][number];

const fmtPen = (s: number) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
const raceName = (race: Race) => (lang.value === 'en' && race.name_en) || race.name;
const starters = (n: number) => t(lang.value === 'en' ? (n === 1 ? 'pr.n1' : 'pr.n2') : n === 1 ? 'pr.n1' : n < 5 ? 'pr.n2' : 'pr.n5', { n });

type SheetPart = { title: string; rule: string; groups: Grp[]; kind: 'heats' | 'wave' | 'relay' | 'overall'; discs?: string[] };

/** Jedna výsledková listina (oddíl s vlastním záhlavím). */
function Sheet({ race, v, part }: { race: Race; v: RView; part: SheetPart }) {
  const P = v.people;
  const ov = part.kind === 'overall', ld = part.kind === 'wave', relay = part.kind === 'relay';
  const final = part.groups.length > 0 && part.groups.every(g => g.complete);
  const title = part.title + (v.nat ? ' – ' + t('pr.reduced', { n: v.nat }) : '');
  const odiscs = part.discs ?? [];
  const table = (g: Grp) => {
    const sub: Record<string, string> = {};
    (g.subs ?? []).forEach(sb => sb.rows.forEach(r => { if (r.rank) sub[r.id] = `${sb.sub} ${r.rank}.`; }));
    const n = g.rows.length;
    return (
      <div class="rs-grp">
        <h3>{g.name} <span>{ov ? t('pr.nov', { n }) : starters(n)}</span></h3>
        <table>
          <colgroup><col class="c-rk" /><col class="c-no" /><col /><col class="c-cl" />
            {ov ? <>{odiscs.map(() => <col class="c-pl" />)}<col class="c-pts" /></> : <>{!relay && <><col class="c-nat" /><col class="c-sub" /></>}<col class="c-res" />{(ld || relay) && <col class="c-gap" />}</>}</colgroup>
          <thead><tr><th class="n">{t('pr.rank')}</th><th class="n">{t('pr.bib')}</th><th>{relay ? t('pr.team') : t('pr.name')}</th><th>{relay ? t('pr.members') : t('pr.club')}</th>
            {ov ? <>{odiscs.map(d => <th class="r">{d}</th>)}<th class="r">{t('pr.pts')}</th></>
              : <>{!relay && <><th class="c">{t('pr.nat')}</th><th>{t('pr.sub')}</th></>}<th class="r">{ld || relay ? t('pr.time') : t('pr.res')}</th>{(ld || relay) && <th class="r">{t('pr.gap')}</th>}</>}</tr></thead>
          <tbody>{g.rows.map((r: Row) => {
            const p = P[r.id];
            const anon = !!p && !p.team && !p.pub;
            const st = r.status && !['RUN', 'WAIT'].includes(r.status) && r.rank === null ? r.status : '';
            return (
              <tr class={r.rank !== null ? '' : 'dim'}>
                <td class="n"><b>{r.rank !== null ? r.rank + '.' : ''}</b></td><td class="n">{p?.bib ?? ''}</td>
                <td>{anon ? <span class="rs-anon">{t('pr.anon')}</span> : <b>{nm(p?.first, p?.last)}</b>}</td><td>{anon ? '' : p?.club ?? ''}</td>
                {ov ? <>{odiscs.map(d => { const q = r.parts?.[d]; return <td class="r">{q ? (q.place ? q.place + '.' : q.status && !['RUN', 'WAIT'].includes(q.status) ? q.status : '?') : '?'}</td>; })}
                  <td class="r"><b>{r.sum ?? '–'}</b></td></>
                  : <>{!relay && <><td class="c">{anon ? '' : p?.nat ?? ''}</td><td class="rs-sub">{sub[r.id] ?? ''}</td></>}
                    <td class="r">{st || r.res}{r.pen ? <> <span class="rs-pen">+{fmtPen(r.pen)}</span></> : ''}</td>{(ld || relay) && <td class="r rs-gap">{r.gap ?? ''}</td>}</>}
              </tr>);
          })}</tbody>
        </table>
      </div>);
  };
  return (
    <section class="rs">
      <header class="rs-h"><div><b>{raceName(race)}</b><br />{[race.place, fmtRange(race.date_from, race.date_to)].filter(Boolean).join(' · ')}<br /><span>{v.org}</span></div></header>
      <h1>{t('pr.sheet_t', { d: title })}</h1>
      <p class="rs-st"><b>{final ? t('pr.final') : t('pr.prov')}</b> · {part.rule}</p>
      {part.groups.length ? part.groups.map(table) : <p>{t('pr.none')}</p>}
    </section>);
}

/** Části listiny pro vybraný pohled: kód disciplíny, ALL (celkově) nebo PARA (para disciplíny + para celkově). */
export function sheetParts(v: RView, view: string): SheetPart[] {
  if (view === 'ALL') return v.overall?.groups.length ? [{ title: t('pr.overall'), kind: 'overall', groups: v.overall.groups, discs: v.overall.discs,
    rule: t('pr.r_ov', { d: v.overall.discs.map(d => v.events.find(e => e.code === d)?.name ?? d).join(', ') }) }] : [];
  if (view === 'PARA') {
    const P = v.para;
    if (!P) return [];
    const parts: SheetPart[] = P.discs.map(code => v.events.find(e => e.code === code)).filter(e => !!e).map(e => ({
      title: t('pr.para', { d: e!.name }), kind: e!.kind as SheetPart['kind'], groups: e!.groups.filter(g => g.para && g.rows.length),
      rule: e!.kind === 'wave' ? t('pr.r_pld') : t('pr.r_pheats') })).filter(x => x.groups.length);
    if (P.groups.length) parts.push({ title: t('pr.para_ov'), kind: 'wave', groups: P.groups, rule: t('pr.r_pov') });
    return parts;
  }
  const ev = v.events.find(e => e.code === view);
  if (!ev) return [];
  // v para závodu jsou para skupiny na samostatné listině (pohled Para celkově), v disciplíně jen ostatní
  const groups = v.para?.groups.length ? ev.groups.filter(g => !g.para) : ev.groups;
  return groups.length ? [{ title: ev.name, kind: ev.kind as SheetPart['kind'], groups,
    rule: ev.kind === 'wave' ? t('pr.r_ld') : ev.kind === 'relay' ? t('pr.r_relay') : t('pr.r_heats') }] : [];
}

/** Vytiskne výsledkovou listinu (každá část na vlastní straně A4 na výšku). */
export function printSheet(race: Race, v: RView, view: string) {
  const parts = sheetParts(v, view);
  if (!parts.length) { toast(view === 'PARA' ? t('pr.para_empty') : t('pr.empty'), { err: true }); return; }
  printJsx(<>{parts.map(p => <div class="rs-page"><Sheet race={race} v={v} part={p} /></div>)}</>);
}

/* ---------------- Medailisté ---------------- */

const D_ORD = ['S', 'T', 'L', 'PS', 'PT', 'PL', 'R', 'overall', 'para'];
const dOrd = (d: string) => { const i = D_ORD.indexOf(d); return i < 0 ? 99 : i; };
type MCfg = { disc: string; sub: boolean; fin: boolean; by: 'grp' | 'disc' };
const MKEY = 'sup.medals';
const loadM = (): MCfg => { try { return { disc: '', sub: true, fin: true, by: 'grp', ...JSON.parse(localStorage.getItem(MKEY) || '{}') }; } catch { return { disc: '', sub: true, fin: true, by: 'grp' }; } };

/** Seskupení podle kategorie a pohlaví (pořadí skupin podle prvního výskytu, uvnitř Sprint → Technical → Long → prone → celkově, podkategorie za disciplínou). */
function byGroup(ms: Medal[]): [string, Medal[]][] {
  const order: string[] = []; const map: Record<string, Medal[]> = {};
  ms.forEach(m => { if (!map[m.group]) { map[m.group] = []; order.push(m.group); } map[m.group].push(m); });
  return order.map(g => [g, map[g].slice().sort((a, b) => (dOrd(a.code) - dOrd(b.code)) || ((a.sub ? 1 : 0) - (b.sub ? 1 : 0)))]);
}

export function MedalsView({ race, v }: { race: Race; v: RView }) {
  const [c, setC0] = useState<MCfg>(loadM);
  const setC = (x: Partial<MCfg>) => { const n = { ...c, ...x }; setC0(n); try { localStorage.setItem(MKEY, JSON.stringify(n)); } catch { /* */ } };
  const P = v.people;
  const discs: [string, string][] = [];
  v.medals.forEach(m => { if (!discs.some(d => d[0] === m.code)) discs.push([m.code, m.event]); });
  discs.sort((a, b) => dOrd(a[0]) - dOrd(b[0]));
  const disc = discs.some(d => d[0] === c.disc) ? c.disc : '';
  const label = (code: string) => discs.find(d => d[0] === code)?.[1] ?? code;
  const ms = v.medals.filter(m => (!disc || m.code === disc) && (c.sub || !m.sub) && (!c.fin || m.complete));
  if (!v.medals.length) return <div class="card"><p class="muted">{t('md.none')}</p></div>;
  const card = (m: Medal, title: string) => (
    <div class="medbox">
      <div class="medh"><b>{title}</b>{m.sub && <> <SubBadge sub={m.sub} /></>}{!m.complete && <> <Badge kind="warn">{t('md.prov')}</Badge></>}</div>
      {m.rows.map(r => { const p = P[r.id]; return <div class={'medr m' + r.rank}><span class="medal">{r.rank}</span>
        <span class="grow"><Racer id={p?.team ? null : r.id} bib={p?.bib ?? null} color={p?.color} first={p?.first} last={p?.last} club={p?.club} extra={p?.nat && p.nat !== homeNat.value ? <Flag code={p.nat} /> : undefined} /></span>
        <small class="muted mono">{r.res}</small></div>; })}
    </div>);
  return (
    <div class="card stack" id="rx-medals">
      <div class="row medbar" id="m-bar">
        <span class="small muted">{t('md.disc')}</span>
        <div class="chips" id="m-disc"><button type="button" class={'chip' + (disc ? '' : ' on')} data-md="" onClick={() => setC({ disc: '' })}>{t('md.all')}</button>
          {discs.map(([k, l]) => <button type="button" class={'chip' + (disc === k ? ' on' : '')} data-md={k} onClick={() => setC({ disc: k })}>{l}</button>)}</div>
        <span class="grow" />
        <span class="small muted">{t('md.by')}</span>
        <Seg id="m-by" items={[['grp', t('md.by_grp')], ['disc', t('md.by_disc')]]} value={c.by} onChange={by => setC({ by })} />
        <Check label={t('md.sub')} name="m-sub" checked={c.sub} onChange={sub => setC({ sub })} />
        <Check label={t('md.final')} name="m-final" checked={c.fin} onChange={fin => setC({ fin })} />
        <Button variant="primary" size="small" id="m-print" onClick={() => printMedals(race, v, ms, c.by, disc ? label(disc) : '')}>
          <Icon name="print" size={16} /> {disc ? t('md.print', { d: label(disc) }) : t('md.print_all')}</Button>
      </div>
      {!ms.length ? <p class="muted">{c.fin ? t('md.none_final') : t('md.none_sel')}</p>
        : c.by === 'grp' ? byGroup(ms).map(([g, list]) => <section class="stack"><h3 class="grphead">{g}</h3><div class="medgrid">{list.map(m => card(m, m.event))}</div></section>)
          : [...new Set(ms.map(m => m.code))].map(code => <section class="stack"><h3 class="grphead">{label(code)}</h3><div class="medgrid">{ms.filter(m => m.code === code).map(m => card(m, m.group))}</div></section>)}
    </div>);
}

/* tisk medailistů: velikost písma (pt) a s klubem / bez – první, při které se oddíl vejde na A4 */
const FITS: [number, boolean][] = [[12, true], [11, true], [10, true], [9, true], [8, true], [8, false]];

function MedalBlock({ m, title, P, club }: { m: Medal; title: string; P: RView['people']; club: boolean }) {
  return <div class={'mdp-b' + (m.sub ? ' sub' : '')}><b>{title}{m.sub ? ' · ' + m.sub : ''}</b>
    {m.rows.map(r => { const p = P[r.id]; return <div class="mdp-r"><i>{r.rank}.</i><span>{nm(p?.first, p?.last) || (p?.bib ? '#' + p.bib : '?')}{club && p?.club ? <small>{p.club}</small> : ''}</span></div>; })}</div>;
}

function MedalPage({ race, title, ms, P, by, fs, club }: { race: Race; title: string; ms: Medal[]; P: RView['people']; by: 'grp' | 'disc'; fs: number; club: boolean }) {
  return (
    <section class="mdp" style={{ fontSize: fs + 'pt' }}>
      <div class="ph-race">{[raceName(race), race.place, fmtRange(race.date_from, race.date_to)].filter(Boolean).join(' · ')}</div>
      <h2>{t('md.title')}{title ? ' – ' + title : ''}</h2>
      <div class="mdp-cols">{by === 'grp'
        ? byGroup(ms).map(([g, list]) => <div class="mdp-g"><h3>{g}</h3>{list.map(m => <MedalBlock m={m} title={m.event} P={P} club={club} />)}</div>)
        : ms.map(m => <MedalBlock m={m} title={m.group} P={P} club={club} />)}</div>
    </section>);
}

/** Najde první velikost písma, při které se oddíl vejde na A4 (186 × 271 mm). */
function fit(make: (fs: number, club: boolean) => ComponentChildren): { node: ComponentChildren; ok: boolean } {
  const box = document.createElement('div');
  box.id = 'printmeasure';
  box.style.cssText = 'position:absolute;left:-10000px;top:0;width:186mm;visibility:hidden';
  document.body.appendChild(box);
  const lim = document.createElement('div'); lim.style.height = '271mm'; box.appendChild(lim);
  const limit = lim.offsetHeight; box.removeChild(lim);
  try {
    for (const [fs, club] of FITS) {
      const node = make(fs, club);
      render(<>{node}</>, box);
      const h = (box.firstElementChild as HTMLElement | null)?.offsetHeight ?? 0;
      if (h <= limit) return { node, ok: true };
    }
    return { node: make(10, true), ok: false };   // víc stran – čitelné písmo s klubem
  } finally { render(null, box); box.remove(); }
}

export function printMedals(race: Race, v: RView, ms: Medal[], by: 'grp' | 'disc', discTitle: string) {
  if (!ms.length) { toast(t('md.none_sel'), { err: true }); return; }
  const red = v.nat ? t('pr.reduced', { n: v.nat }) : '';
  const pages: { node: ComponentChildren; ok: boolean }[] = [];
  if (by === 'grp') {
    const title = [discTitle, red].filter(Boolean).join(' – ');
    pages.push(fit((fs, club) => <MedalPage race={race} title={title} ms={ms} P={v.people} by="grp" fs={fs} club={club} />));
  } else {
    for (const code of [...new Set(ms.map(m => m.code))]) {
      const list = ms.filter(m => m.code === code);
      const title = [list[0].event, red].filter(Boolean).join(' – ');
      pages.push(fit((fs, club) => <MedalPage race={race} title={title} ms={list} P={v.people} by="disc" fs={fs} club={club} />));
    }
  }
  printJsx(<>{pages.map(p => <div class="rs-page">{p.node}</div>)}</>);
  if (pages.some(p => !p.ok)) toast(t('md.overflow'));
}
