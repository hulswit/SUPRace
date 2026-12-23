import '../shared/tokens.css';
import './board.css';
import { render } from 'preact';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'preact/hooks';
import qrcode from 'qrcode-generator';
import { addTexts, lang, setLang, t, type Lang } from '../shared/i18n';
import { applyOrg, Bib } from '../shared/ui';
import { Flag } from '../shared/flag';
import { boot, fmt, params, raceName, status, useNow, useRace, who, type Group, type LdEv, type Pub, type Start } from '../web/common';

/**
 * Tabule pro televizi / projektor jako 0.21 (2.9.11), zobrazení z dálky, celá obrazovka F11:
 *  - rozjížďky: vlevo Připravuje se a Na řadě, uprostřed Na startu, vpravo Právě dojeto (postup Q / q / → A / Vypadl) a Předtím dojeto (stupně);
 *    po poslední rozjížďce střídání výsledků;
 *  - long distance: Právě v cíli (nejnovější nahoře), vlny (čas, ukazatel, vede / vítěz), Ještě na trati, Nedokončili, střídání výsledků;
 *  - jen výsledky (&pohled=vysledky): rozložení A (jedna kategorie ve dvou sloupcích) / B (tři kategorie, prvních 8), střídání &s= (5–60 s),
 *    skok na kategorii s novými výsledky.
 * Ovládání se ukáže při pohybu myši: disciplína, Jen výsledky / Celá tabule, A / B, střídání, jazyk, celá obrazovka, zavřít (Esc).
 */
addTexts({
  'bd.prep': 'Připravuje se', 'bd.then': 'Na řadě', 'bd.start': 'Na startu', 'bd.start_at': 'start {t}', 'bd.just': 'Právě dojeto', 'bd.prev': 'Předtím dojeto', 'bd.lane': 'dráha',
  'bd.q': 'Postup', 'bd.out': 'Vypadl', 'bd.all_done': 'Všechny rozjížďky jsou dojeté', 'bd.no_heats': 'Rozjížďky zatím nejsou nasazené.', 'bd.planned': 'bude nasazeno',
  'bd.res': 'Výsledky', 'bd.no_res': 'Zatím nejsou žádné výsledky.', 'bd.last': 'Právě v cíli', 'bd.newest': 'nejnovější nahoře', 'bd.in_cat': '{n}. v kategorii',
  'bd.waves': 'Vlny', 'bd.course': 'Na trati', 'bd.wave': 'Vlna {n}', 'bd.done': 'dojeto', 'bd.in_fin': 'v cíli', 'bd.leads': 'vede', 'bd.won': 'vítěz', 'bd.no': 'č.',
  'bd.still': 'Ještě na trati', 'bd.all_in': 'Všichni jsou v cíli', 'bd.dnf': 'Nedokončili', 'bd.closed': 'Závod ukončen – výsledky jsou konečné',
  'bd.mob': 'Výsledky v mobilu', 'bd.find': 'vyhledejte své číslo', 'bd.only': 'Jen výsledky', 'bd.full': 'Celá tabule', 'bd.rot': 'Střídání {s} s', 'bd.new': 'Nové výsledky',
  'bd.lay_a': 'Jedna kategorie přes celou šířku', 'bd.lay_b': 'Tři kategorie najednou', 'bd.fs': 'Celá obrazovka', 'bd.close': 'Zavřít', 'bd.pts': 'b.', 'bd.overall': 'Celkově',
  'bd.heats': 'Rozjížďky', 'bd.qual': '{n}. kvalifikace', 'bd.round': '{n}. kolo', 'bd.final': 'Finále', 'bd.semi': 'Semifinále',
}, {
  'bd.prep': 'Getting ready', 'bd.then': 'Up next', 'bd.start': 'On the start', 'bd.start_at': 'start {t}', 'bd.just': 'Just finished', 'bd.prev': 'Earlier', 'bd.lane': 'lane',
  'bd.q': 'Qualified', 'bd.out': 'Out', 'bd.all_done': 'All heats are finished', 'bd.no_heats': 'Heats have not been seeded yet.', 'bd.planned': 'to be seeded',
  'bd.res': 'Results', 'bd.no_res': 'No results yet.', 'bd.last': 'Just finished', 'bd.newest': 'newest first', 'bd.in_cat': '{n}. in category',
  'bd.waves': 'Waves', 'bd.course': 'On course', 'bd.wave': 'Wave {n}', 'bd.done': 'done', 'bd.in_fin': 'finished', 'bd.leads': 'leads', 'bd.won': 'winner', 'bd.no': 'No.',
  'bd.still': 'Still on course', 'bd.all_in': 'Everyone is in', 'bd.dnf': 'Did not finish', 'bd.closed': 'Race finished – results are final',
  'bd.mob': 'Results on your phone', 'bd.find': 'find your number', 'bd.only': 'Results only', 'bd.full': 'Full board', 'bd.rot': 'Rotate {s} s', 'bd.new': 'New results',
  'bd.lay_a': 'One category across the screen', 'bd.lay_b': 'Three categories at once', 'bd.fs': 'Full screen', 'bd.close': 'Close', 'bd.pts': 'pts', 'bd.overall': 'Overall',
  'bd.heats': 'Heats', 'bd.qual': 'Qualifier {n}', 'bd.round': 'Round {n}', 'bd.final': 'Final', 'bd.semi': 'Semi-final',
});

if (params.get('lang') === 'en' || params.get('lang') === 'cs') setLang(params.get('lang') as Lang);
const store = { get: (k: string) => { try { return localStorage.getItem(k); } catch { return null; } }, set: (k: string, v: string) => { try { localStorage.setItem(k, v); } catch { /* */ } } };
const secOf = (v: unknown) => Math.max(5, Math.min(60, parseInt(String(v), 10) || 10));
const DISC_MAP: Record<string, string> = { s: 'S', sprint: 'S', t: 'T', technical: 'T', tr: 'T', ld: 'L', l: 'L', long: 'L', ps: 'PS', pt: 'PT', pl: 'PL', r: 'R' };
const norm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

type Row = Group['rows'][number];
type View = { key: string; name: string; complete: boolean; rows: (Row | { id: string; rank: number | null; pos?: number | null; status: string; res: string; gap?: string; pts?: number | null; fin?: string })[]; overall?: boolean };

function Qr({ url }: { url: string }) {
  const svg = useMemo(() => { const q = qrcode(0, 'M'); q.addData(url); q.make(); return q.createSvgTag({ cellSize: 4, margin: 1, scalable: true }); }, [url]);
  return <span class="bqr" dangerouslySetInnerHTML={{ __html: svg }} />;
}

/** Řádek tabule: pořadí / dráha, číslo, jméno s vlajkou, pod ním klub nebo poznámka, vpravo výsledek. */
function BRow({ d, id, pl, cls = '', sub, right }: { d: Pub; id: string; pl?: string | number; cls?: string; sub?: string; right?: preact.ComponentChildren }) {
  const p = d.people[id];
  return <div class="bd-row"><span class={'bd-pl ' + cls}>{pl ?? ''}</span><Bib n={p?.bib ?? null} color={p?.color} />
    <span class="bd-n"><b>{p?.nat && <Flag code={p.nat} />}<span>{who(p)}</span></b>{sub && <small>{sub}</small>}</span>{right !== undefined && <span class="bd-r">{right}</span>}</div>;
}
/** Umístění na tabuli: konečné, jinak průběžné (2.9.45). */
const plOf = (r: { rank: number | null; pos?: number | null }) => { const n = r.rank ?? r.pos ?? null; return n !== null ? n + '.' : ''; };
const medal = (rank: number | null | undefined, on: boolean) => on && rank && rank <= 3 ? 'm' + rank : '';
const StBadge = ({ s }: { s: string }) => <span class={'badge ' + (s === 'DSQ' ? 'bad' : 'off')}>{status(s)}</span>;
const Prog = ({ sec, at }: { sec: number; at: number }) => <div class="bd-prog"><i key={at} style={{ animationDuration: sec + 's', animationDelay: '-' + Math.min(sec, (Date.now() - at) / 1000).toFixed(1) + 's' }} /></div>;

/** Výsledky disciplíny pro tabuli: skupiny a podkategorie (jen s umístěním nebo stavem), v para závodě bez para skupin. */
function views(d: Pub, code: string, withOverall: boolean): View[] {
  const ev = d.results.events.find(e => e.code === code);
  const paraOn = !!d.results.para;
  const out: View[] = [];
  // 2.9.45: i průběžné výsledky (průběžné umístění pos, dokud skupina není dojetá)
  const show = (r: { rank: number | null; pos?: number | null; status: string }) => r.rank !== null || (r.pos ?? null) !== null || (r.status !== '' && r.status !== 'RUN' && r.status !== 'WAIT');
  (ev?.groups ?? []).filter(g => !paraOn || !g.para).forEach(g => {
    const rows = g.rows.filter(show);
    if (rows.length) out.push({ key: 'd|' + g.key, name: g.name, complete: g.complete, rows });
    const gx = g.name.split(' – ')[1] ?? '';
    (g.subs ?? []).forEach(sb => { const rs = sb.rows.filter(show); if (rs.length) out.push({ key: 's|' + g.key + sb.sub, name: sb.sub + (gx ? ` (${gx})` : ''), complete: g.complete, rows: rs }); });
  });
  const o = d.results.overall;
  if (withOverall && o && o.discs.includes(code)) o.groups.forEach(g => {
    const rows = g.rows.filter(show);
    if (rows.length) out.push({ key: 'o|' + g.key, name: `${t('bd.overall')} · ${g.name}`, complete: g.complete, rows, overall: true });
  });
  return out;
}
/** Pravá strana výsledku rozjížděk: finále (F-A) a čas, body, nebo text výsledku. */
function ResRight({ r, ld }: { r: View['rows'][number]; ld: boolean }) {
  if (r.rank === null && r.status) return <StBadge s={r.status} />;
  if (ld) return <><b>{r.res}</b>{r.gap && <small>{r.gap}</small>}</>;
  const res = String(r.res || '');
  const fl = (r as Row).fin || (/(?:Finále|Final) ([A-Z])\b/.exec(res) ?? [])[1] || '';
  const tm = (/(\d+:\d{2}(?:\.\d)?)\s*$/.exec(res) ?? [])[1];
  const pts = (r as Row).pts;
  if (fl && (pts === null || pts === undefined)) return <>{tm && <small>{tm}</small>}<span class={'bd-fin f' + fl}>F-{fl}</span></>;
  if (pts !== null && pts !== undefined) return <b class="bd-pts">{pts}<small>{t('bd.pts')}</small></b>;
  return <small>{res}</small>;
}

/** Střídání výsledků (celá tabule): stránky po `per` řádcích. */
function Rotation({ d, code, ld, sec, tick }: { d: Pub; code: string; ld: boolean; sec: number; tick: number }) {
  const vs = views(d, code, false);
  const per = ld ? 10 : 16;
  const pages = vs.flatMap((v, vi) => { const n = Math.max(1, Math.ceil(v.rows.length / per)); return Array.from({ length: n }, (_, i) => ({ vi, rows: v.rows.slice(i * per, i * per + per) })); });
  if (!pages.length) return <><h4>{t('bd.res')}</h4><p class="bd-empty">{t('bd.no_res')}</p></>;
  const pg = pages[tick % pages.length], v = vs[pg.vi];
  return <>
    <h4>{t('bd.res')} · {v.name} <span class={'bd-st ' + (v.complete ? 'ok' : 'prov')}>{v.complete ? t('p.final') : t('p.prov')}</span></h4>
    <div class="bd-list">{pg.rows.map(r => <BRow d={d} id={r.id} pl={plOf(r)} cls={medal(r.rank, v.complete)} right={<ResRight r={r} ld={ld} />} />)}</div>
    <div class="bd-foot"><div class="bd-chips">{vs.map((x, i) => <span class={i === pg.vi ? 'on' : ''}>{x.name}</span>)}</div><Prog sec={sec} at={tick} /></div>
  </>;
}

type HS = Start & { planned?: boolean };
function HeatsBoard({ d, code, sec, tick }: { d: Pub; code: string; sec: number; tick: number }) {
  const h = d.heats.find(x => x.code === code);
  const all: HS[] = h ? [...h.starts, ...h.planned.map(p => ({ id: 'p' + p.seq, seq: p.seq, time: p.time, grp_name: p.grp_name, name: p.name, type: '', round: 0, heat: 0, done: false, wait: false, hold: '', prov: [], para: false, at: null, last: null, rows: [], planned: true }))].sort((a, b) => a.seq - b.seq) : [];
  // 2.9.48: para jízdy para závodu jsou samostatně (záložka Para), na tabuli rozjížděk ne
  const list = all.filter(s => !s.planned && !s.para);
  const done = list.filter(s => s.done).sort((a, b) => (a.last ?? a.at ?? 0) - (b.last ?? b.at ?? 0) || a.seq - b.seq);
  const next = list.find(s => !s.done && !s.wait);   // 2.9.42: dojetá rozjížďka čekající na potvrzení není „na vodě“
  const after = all.filter(s => !s.done && !s.wait && !s.para && s !== next), prep = after[0], then = after.slice(1, 5);
  const just = done[done.length - 1], prev = done.slice(-4, -1).reverse();
  const title = (s: HS) => <><span class="bd-hn">{t('bd.no')} {s.seq}</span> {s.grp_name} · {s.name}</>;
  const sameGrp = (s: HS) => list.filter(x => x.grp_name === s.grp_name);
  const multi = (s: HS) => new Set(sameGrp(s).filter(x => x.type === 'heat').map(x => x.round)).size > 1;
  const rTitle = (x: HS, m: boolean) => x.type === 'final' ? t('bd.final') : x.type === 'semi' ? t('bd.semi') : x.type === 'pts' || x.type === 'run' ? t('bd.round', { n: x.round }) : m ? t('bd.qual', { n: x.round }) : t('bd.heats');
  const prevOf = (id: string, s: HS) => {
    for (const x of sameGrp(s).filter(y => y.round < s.round && y.done).sort((a, b) => b.round - a.round)) {
      const r = x.rows.find(y => y.id === id);
      if (r) return `${rTitle(x, multi(s))} · ${r.status || r.place + '.'}${r.time !== null ? ' · ' + fmt(r.time, true) : ''}`;
    }
    return '';
  };
  const later = just && list.some(x => x.grp_name === just.grp_name && x.round > just.round);
  const adv = (r: HS['rows'][number]) => <>{r.status && <StBadge s={r.status} />}
    {r.mk === 'Q' ? <span class="bd-q y">Q</span> : r.mk === 'q' ? <span class="bd-q q">q</span> : r.mk === 'q?' ? <span class="bd-q w">q?</span>
      : r.mk && r.mk[0] === '>' ? <span class="bd-q y">→ {r.mk.slice(1)}</span> : r.ll ? <span class="bd-q y">LL</span>
      : !r.status && !r.mk && later && (just!.type === 'heat' || just!.type === 'semi') ? <span class="bd-q n">{t('bd.out')}</span> : null}</>;
  const club = (id: string) => d.people[id]?.club ?? '';
  const startRows = (s: HS) => s.rows.map(r => <BRow d={d} id={r.id} pl={r.pos} cls="lane" sub={[club(r.id), prevOf(r.id, s)].filter(Boolean).join(' · ')} right={<small>{t('bd.lane')} {r.pos}</small>} />);
  const pod = (s: HS) => s.rows.filter(r => r.place && r.place <= 3 && !r.status).sort((a, b) => (a.place ?? 0) - (b.place ?? 0))
    .map((r, i) => <>{i > 0 && ' · '}<span class={'bd-m m' + r.place}>{r.place}.</span> {d.people[r.id]?.bib ?? ''} {who(d.people[r.id])}</>);
  const justRows = just ? [...just.rows].sort((a, b) => (a.status ? 1 : 0) - (b.status ? 1 : 0) || (a.place ?? 99) - (b.place ?? 99)) : [];
  return <div class="bd-grid bd-grid-h">
    <div class="bd-col">
      <section class="bd-box bd-grow" id="bd-prep"><h4>{t('bd.prep')}{prep?.time ? ' · ' + prep.time : ''}</h4>
        {prep ? <><div class="bd-ht">{title(prep)}</div>{prep.rows.length ? <div class="bd-list">{startRows(prep)}</div> : <p class="bd-empty">{t('bd.planned')}</p>}</> : <p class="bd-empty">–</p>}</section>
      {then.length > 0 && <section class="bd-box" id="bd-then"><h4>{t('bd.then')}</h4>{then.map(s => <div class="bd-then"><span class="bd-tm">{s.time || '–'}</span><span>{title(s)}</span></div>)}</section>}
    </div>
    {next ? <div class="bd-col"><section class="bd-box bd-next bd-grow" id="bd-start"><h4>{next.at !== null ? <span class="bd-live">{t('p.water')}</span> : t('bd.start')}{next.time ? ' · ' + t('bd.start_at', { t: next.time }) : ''}</h4>
        <div class="bd-ht">{title(next)}</div><div class="bd-list">{startRows(next)}</div></section></div>
      : list.length ? <section class="bd-box bd-res bd-next brot" id="bd-start"><p class="bd-empty">{t('bd.all_done')} 🏁</p><Rotation d={d} code={code} ld={false} sec={sec} tick={tick} /></section>
      : <div class="bd-col"><section class="bd-box bd-next bd-grow" id="bd-start"><h4>{t('bd.start')}</h4><p class="bd-empty big">{t('bd.no_heats')}</p></section></div>}
    <div class="bd-col">
      <section class="bd-box bd-grow" id="bd-just"><h4>{t('bd.just')}{just?.time ? ' · ' + just.time : ''}</h4>
        {just ? <><div class="bd-ht">{title(just)}</div><div class="bd-list">{justRows.map(r => <BRow d={d} id={r.id} pl={r.status ? '' : r.place + '.'} cls={r.status ? '' : medal(r.place, true)} sub={club(r.id)}
          right={<>{r.time !== null && !r.status && <small>{fmt(r.time, true)}</small>}{adv(r)}</>} />)}</div></> : <p class="bd-empty">–</p>}</section>
      {prev.length > 0 && <section class="bd-box" id="bd-prev"><h4>{t('bd.prev')}</h4>{prev.map(s => <div class="bd-prev"><span>{title(s)}</span><div>{pod(s).length ? pod(s) : '–'}</div></div>)}</section>}
    </div>
  </div>;
}

function LdBoard({ d, e, sec, tick }: { d: Pub; e: LdEv; sec: number; tick: number }) {
  const now = useNow(500);
  const skew = d.now - Date.now();
  const rows = e.rows;
  const lastFin = rows.filter(r => r.fin !== null && !r.status).sort((a, b) => (b.fin ?? 0) - (a.fin ?? 0)).slice(0, 8);
  const course = rows.filter(r => r.state === 'course');
  const dnf = rows.filter(r => r.status === 'DNF' || r.status === 'DSQ');
  const started = rows.some(r => r.start !== null);
  const waves = e.waves.filter(w => w.start !== null);
  return <>
    {e.closed && <div class="bd-banner">{t('bd.closed')}</div>}
    <div class="bd-grid">
      <section class="bd-box" id="bd-last"><h4>{t('bd.last')} <span class="bd-h4s">· {t('bd.newest')}</span></h4><div class="bd-list">{lastFin.map((r, i) => <BRow d={d} id={r.id} pl={r.rank !== null ? r.rank + '.' : ''}
        cls={medal(r.rank, true) + (i === 0 ? ' newest' : '')} sub={r.cat_name + (r.rank !== null ? ' · ' + t('bd.in_cat', { n: r.rank }) : '')}
        right={<><b>{fmt(r.result)}</b>{r.pen > 0 && <small>+{r.pen} s</small>}</>} />)}{!lastFin.length && <p class="bd-empty">–</p>}</div></section>
      <div class="bd-col">
        <section class="bd-box bd-grow" id="bd-waves"><h4>{e.waves.length > 1 ? t('bd.waves') : t('bd.course')}</h4>
          {waves.map(w => {
            const rs = rows.filter(r => r.wave === w.wave);
            const fin = rs.filter(r => r.fin !== null || r.status).length, run = !e.closed && rs.some(r => r.state === 'course');
            const best = rs.filter(r => r.result !== null && !r.status).sort((a, b) => (a.result ?? 0) - (b.result ?? 0))[0];
            const fins = rs.filter(r => r.fin !== null).map(r => r.fin as number);
            return <div class={'bd-cat bd-wave' + (run ? '' : ' done')}><div class="bd-ch"><b>{t('bd.wave', { n: w.wave })} · {w.cats.join(', ')}</b>
              {run ? <span class="bd-run">{fmt(now + skew - (w.start as number))}</span> : <span class="bd-ok">{t('bd.done')}{fins.length ? ' · ' + fmt(Math.max(...fins) - (w.start as number)) : ''}</span>}</div>
              <div class="bd-bar"><i style={{ width: Math.round(fin / Math.max(1, rs.length) * 100) + '%' }} /></div>
              <div class="bd-cf"><span>{t('bd.start_at', { t: new Date(w.start as number).toLocaleTimeString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { hour: '2-digit', minute: '2-digit' }) })} · {t('bd.in_fin')} <b>{fin} / {rs.length}</b></span>
                {best && <span>{run ? t('bd.leads') : t('bd.won')} {t('bd.no')} {d.people[best.id]?.bib ?? ''} · <b>{fmt(best.result)}</b></span>}</div></div>;
          })}{!waves.length && <p class="bd-empty">–</p>}</section>
        <section class="bd-box" id="bd-still"><h4>{t('bd.still')} · {course.length}</h4>
          {course.length ? <div class="bd-nums">{course.map(r => <Bib n={d.people[r.id]?.bib ?? null} color={d.people[r.id]?.color} />)}</div> : started ? <p class="bd-empty">{t('bd.all_in')} 🏁</p> : null}
          {dnf.length > 0 && <><h4 style={{ marginTop: '.6em' }}>{t('bd.dnf')}</h4><div class="bd-nums">{dnf.map(r => <Bib n={d.people[r.id]?.bib ?? null} color={d.people[r.id]?.color} />)}</div></>}</section>
      </div>
      <section class="bd-box bd-res brot"><Rotation d={d} code={e.code} ld sec={sec} tick={tick} /></section>
    </div>
  </>;
}

/** Jen výsledky (0.21.24): A = jedna kategorie po 20 ve dvou sloupcích, B = tři kategorie po 8; skok na kategorii s novými výsledky. */
function ResOnly({ d, code, lay, sec, page, setPage }: { d: Pub; code: string; lay: string; sec: number; page: { n: number; at: number }; setPage: (p: { n: number; at: number }) => void }) {
  const vs = views(d, code, true);
  const pages = useMemo(() => lay === 'b' ? Array.from({ length: Math.ceil(vs.length / 3) }, (_, i) => ({ vis: [i * 3, i * 3 + 1, i * 3 + 2].filter(j => j < vs.length), from: 0 }))
    : vs.flatMap((v, vi) => Array.from({ length: Math.max(1, Math.ceil(v.rows.length / 20)) }, (_, i) => ({ vis: [vi], from: i * 20 }))), [vs.length, lay, d.rev]);
  // podpisy skupin – změna = nové výsledky → přepnout na ni a krátce zvýraznit (první načtení nic)
  const sig = useRef<Record<string, string> | null>(null);
  const [flash, setFlash] = useState<{ key: string; until: number } | null>(null);
  useEffect(() => {
    const now: Record<string, string> = {};
    vs.forEach(v => { now[v.key] = v.complete + ':' + v.rows.map(r => r.id + '.' + (r.rank ?? '') + '.' + (r.pos ?? '') + r.status + r.res).join(','); });
    const prev = sig.current; sig.current = now;
    if (!prev) return;
    const ch = vs.find(v => prev[v.key] !== now[v.key] && !v.overall) ?? vs.find(v => prev[v.key] !== now[v.key]);
    if (!ch) return;
    const pi = pages.findIndex(p => p.vis.includes(vs.indexOf(ch)));
    if (pi >= 0) { setPage({ n: pi, at: Date.now() }); setFlash({ key: ch.key, until: Date.now() + sec * 1000 }); }
  }, [d.rev, code, lay]);
  if (!vs.length) return <section class="bd-box bd-ro bd-grow brot" id="bd-ro"><p class="bd-empty big">{t('bd.no_res')}</p></section>;
  const pg = pages[page.n % pages.length];
  const isFlash = (k: string) => flash?.key === k && Date.now() < flash.until;
  const head = (v: View) => <>{v.name} <span class={'bd-st ' + (v.complete ? 'ok' : 'prov')}>{v.complete ? t('p.final') : t('p.prov')}</span>{isFlash(v.key) && <span class="bd-newb">{t('bd.new')}</span>}</>;
  const rows = (v: View, rs: View['rows']) => rs.map(r => <BRow d={d} id={r.id} pl={plOf(r)} cls={medal(r.rank, v.complete)} sub={d.people[r.id]?.club ?? ''} right={<ResRight r={r} ld={false} />} />);
  const foot = <div class="bd-foot"><div class="bd-chips">{vs.map((x, i) => <span class={pg.vis.includes(i) ? 'on' : ''}>{x.name}</span>)}</div><Prog sec={sec} at={page.at} /></div>;
  if (lay === 'b') return <><div class="bd-ro3 brot" id="bd-ro" data-lay="b">{pg.vis.map(i => { const v = vs[i]; return <section class={'bd-box bd-ro-c' + (isFlash(v.key) ? ' bd-new' : '')}><h4>{head(v)}</h4>
    <div class="bd-list">{rows(v, v.rows.slice(0, 8))}</div>{v.rows.length > 8 && <p class="bd-more">+ {v.rows.length - 8}</p>}</section>; })}</div>{foot}</>;
  const v = vs[pg.vis[0]];
  const part = v.rows.slice(pg.from, pg.from + 20);
  const c1 = part.length > 10 ? part.slice(0, Math.max(10, Math.ceil(part.length / 2))) : part, c2 = part.slice(c1.length);
  const parts = Math.ceil(v.rows.length / 20);
  return <section class={'bd-box bd-ro bd-grow brot' + (isFlash(v.key) ? ' bd-new' : '')} id="bd-ro" data-lay="a"><h4 class="bd-ro-t">{head(v)}{parts > 1 && <span class="bd-h4s">{pg.from / 20 + 1} / {parts}</span>}</h4>
    <div class="bd-ro2"><div class="bd-list">{rows(v, c1)}</div><div class="bd-list">{rows(v, c2)}</div></div>{foot}</section>;
}

function Board() {
  const { d, err, offline } = useRace(boot.slug || '', 5);
  const [disc, setDisc] = useState('');
  const [res, setRes] = useState(['vysledky', 'res', 'results'].includes(norm(params.get('pohled') || '')));
  const [lay, setLay] = useState(['a', 'b'].includes(norm(params.get('rozlozeni') || '')) ? norm(params.get('rozlozeni') || '') : (store.get('sup2-bd-lay') === 'b' ? 'b' : 'a'));
  const [sec, setSec] = useState(secOf(params.get('s') || store.get('sup2-bd-sec')));
  const [page, setPage] = useState({ n: 0, at: Date.now() });
  const [tools, setTools] = useState(false);
  const now = useNow(1000);
  const box = useRef<HTMLDivElement>(null);
  useEffect(() => { if (d) { applyOrg(d.org.color, d.org.accent); document.title = raceName(d.race) + ' · ' + t('p.board'); } }, [d?.org.color, lang.value]);
  // střídání stránek
  useEffect(() => { const id = setInterval(() => setPage(p => Date.now() - p.at >= sec * 1000 ? { n: p.n + 1, at: Date.now() } : p), 250); return () => clearInterval(id); }, [sec]);
  // ovládání při pohybu myši, Esc = zpět na web závodu
  useEffect(() => {
    let tm = 0;
    const mv = () => { setTools(true); clearTimeout(tm); tm = window.setTimeout(() => setTools(false), 2500); };
    const key = (e: KeyboardEvent) => { if (e.key === 'Escape') location.href = webUrl(); };
    document.addEventListener('mousemove', mv); document.addEventListener('keydown', key);
    return () => { document.removeEventListener('mousemove', mv); document.removeEventListener('keydown', key); };
  }, []);
  // hustota řádků: když se seznam nevejde, zmenší se o stupeň (nejvýš 4×)
  useLayoutEffect(() => {
    box.current?.querySelectorAll<HTMLElement>('.bd-box > .bd-list, .bd-ro2 > .bd-list').forEach(l => {
      let k = 0; l.dataset.d = '0';
      while (k < 4 && l.scrollHeight > l.clientHeight + 1) l.dataset.d = String(++k);
    });
  });
  const discs = useMemo(() => !d ? [] : [...d.heats.filter(h => h.starts.length || h.planned.length).map(h => h.code), ...d.ld.map(e => e.code)], [d?.rev]);
  const cur = useMemo(() => {
    if (!d) return '';
    if (disc && discs.includes(disc)) return disc;
    const raw = params.get('d') || params.get('tabule') || '';
    const x = DISC_MAP[norm(raw)] ?? raw.toUpperCase();
    return discs.includes(x) ? x : discs[0] ?? 'L';
  }, [d?.rev, disc, discs.join()]);
  const isHeat = !!d?.heats.some(h => h.code === cur);
  const resMode = res && isHeat;
  // adresa podle voleb (lze uložit jako odkaz pro televizi)
  useEffect(() => {
    if (!cur) return;
    const u = new URLSearchParams(location.search);
    u.set('d', cur); u.delete('tabule');
    if (res) { u.set('pohled', 'vysledky'); u.set('rozlozeni', lay); u.set('s', String(sec)); } else ['pohled', 'rozlozeni', 's'].forEach(k => u.delete(k));
    history.replaceState(null, '', '?' + u.toString());
  }, [cur, res, lay, sec]);
  if (err || !boot.slug) return <div class="board"><h1>{err || t('p.not_found')}</h1></div>;
  if (!d) return <div class="board"><h1>…</h1></div>;
  const url = `${location.origin}${location.pathname.replace(/tabule\.php$/, '')}zavod.php?z=${encodeURIComponent(d.race.slug)}`;
  const discName = (c: string) => d.heats.find(h => h.code === c)?.name ?? d.ld.find(e => e.code === c)?.name ?? c;
  const ld = d.ld.find(e => e.code === cur);
  const reset = () => setPage({ n: 0, at: Date.now() });
  return <div class="board" ref={box}>
    <header class="bd-head bhead">
      {d.org.logo && <img class="bd-logo" src={d.org.logo} alt="" />}<h1>{raceName(d.race)}</h1><span class="bd-disc">{discName(cur)}</span>
      <div class="bd-qr"><Qr url={url} /><div><b>{t('bd.mob')}</b><span>{t('bd.find')}</span><span>{location.host}</span></div></div>
      <span class="bd-clock">{new Date(now).toLocaleTimeString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { hour: '2-digit', minute: '2-digit' })}</span>
    </header>
    {offline && <div class="bd-banner off">{t('p.offline')}</div>}
    {resMode ? <ResOnly d={d} code={cur} lay={lay} sec={sec} page={page} setPage={setPage} />
      : ld ? <LdBoard d={d} e={ld} sec={sec} tick={page.n} />
      : isHeat ? <HeatsBoard d={d} code={cur} sec={sec} tick={page.n} />
      : <p class="bd-empty big">{t('bd.no_res')}</p>}
    <div class={'bd-tools' + (tools ? ' on' : '')} id="bdt">
      {discs.length > 1 && discs.map(c => <button type="button" class={c === cur ? 'on' : ''} data-bd={c} onClick={() => { setDisc(c); reset(); }}>{discName(c)}</button>)}
      {isHeat && <button type="button" id="bd-mode" class={res ? 'on' : ''} onClick={() => { setRes(!res); reset(); }}>{res ? t('bd.full') : t('bd.only')}</button>}
      {resMode && <>{(['a', 'b'] as const).map(l => <button type="button" data-lay={l} class={lay === l ? 'on' : ''} title={t('bd.lay_' + l)} onClick={() => { setLay(l); store.set('sup2-bd-lay', l); reset(); }}>{l.toUpperCase()}</button>)}
        <select id="bd-sec" value={sec} onChange={e => { const v = secOf((e.target as HTMLSelectElement).value); setSec(v); store.set('sup2-bd-sec', String(v)); reset(); }}>
          {[...new Set([5, 8, 10, 15, 20, 30, 45, 60, sec])].sort((a, b) => a - b).map(v => <option value={v}>{t('bd.rot', { s: v })}</option>)}</select></>}
      <button type="button" id="bd-lang" onClick={() => setLang(lang.value === 'en' ? 'cs' : 'en')}>{lang.value === 'en' ? 'CZ' : 'EN'}</button>
      <button type="button" id="bd-fs" title={t('bd.fs')} onClick={() => { if (document.fullscreenElement) void document.exitFullscreen(); else void document.documentElement.requestFullscreen().catch(() => {}); }}>⛶</button>
      <a href={webUrl()} title={t('bd.close')}>✕</a>
    </div>
  </div>;
}
const webUrl = () => `zavod.php?z=${encodeURIComponent(boot.slug || '')}${lang.value === 'en' ? '&lang=en' : ''}`;

render(<Board />, document.getElementById('app')!);
