import { homeNat, setHomeNat } from '../shared/home';
import { ProfilePage, profUrl } from './profile';
import { AccountPage } from './account';
import { ClubLinkPage } from './club';
import { ClipPage } from './clip';
import '../shared/tokens.css';
import { FqCards } from '../shared/fq';
import './web.css';
import { render } from 'preact';
import { useEffect, useMemo, useState } from 'preact/hooks';
import { addTexts, lang, setLang, t, type Lang as L } from '../shared/i18n';
import { applyOrg, Bib, Toaster } from '../shared/ui';
import { RegForm } from '../reg/form';
import { PubTop } from './top';
import { Flag } from '../shared/flag';
import { ExtResults, FedHome } from './fed';
import { matches } from '../shared/search';
import { boot, clock, dateRange, fmt, hasRank, hasRes, heatQueue, medals, params, raceName, status, useNow, useRace, who, type Group, type LdEv, type Pub, type Start } from './common';

if (params.get('lang') === 'en' || params.get('lang') === 'cs') setLang(params.get('lang') as L);
addTexts({
  'ph.mkQ': 'postup umístěním', 'ph.mkq': 'postup časem', 'ph.mkw': 'možný postup časem – čeká na ostatní rozjížďky', 'ph.mkF': 'do finále {f}', 'ph.done': 'dojeto', 'ph.planned': 'bude nasazeno',
  'ph.by_group': 'Po kategoriích', 'ph.by_sched': 'Podle harmonogramu', 'ph.follow': 'Sledovat aktuální', 'ph.board_res': 'Výsledky',
  'pl.closed': 'Závod ukončen – výsledky jsou konečné.', 'pl.finished': 'v cíli {n}/{of}', 'pl.all_cats': 'Všechny kategorie', 'pl.all': 'Vše', 'pl.done': 'V cíli', 'pl.dnf': 'Nedokončili', 'pl.course': 'Na trati',
  'pl.live': 'Živě', 'pl.starts': 'startuje v {t}', 'pl.follow': 'Sledovat výsledky', 'pl.full': 'Plná verze', 'pl.mobile': 'Mobilní verze',
  'pr.orig': 'umístění ve výsledcích všech', 'pr.sub_rank': 'pořadí podkategorie', 'pr.overall_n': 'celkově {n}.', 'pr.total': 'Celkem', 'pr.cup_out': 'mimo soutěž', 'pr.place': 'umístění',
  'pr.nat': 'Státní příslušnost', 'pr.nat_all': 'Všechny státy',
  'pr.red_note': 'Redukované pořadí {n}: jen závodníci se státní příslušností {n}, umístění přečíslovaná (v závorce původní).', 'pr.red_note_o': 'Celkové pořadí podle stávajících pravidel z redukovaných pořadí disciplín.',
  'pr.rules': 'Celkové pořadí: disciplíny {discs}; jen kdo jel všechny. Body = {pts}; DNF/DSQ = body za poslední místo, DNS = nefiguruje. Nejnižší součet vyhrává, při shodě rozhoduje součet bodů × váha ({w}), pak lepší umístění v disciplíně s nejvyšší vahou.',
  'pr.cup_rules': 'Body = umístění ve skupině, nejnižší součet vyhrává. Z každé disciplíny se klubu počítá {n} nejlepších výsledků z aspoň {k} kategorií, chybějící = {f} bodů. V soutěži jsou kluby s aspoň {m} startujícími.',
}, {
  'ph.mkQ': 'qualified by place', 'ph.mkq': 'qualified on time', 'ph.mkw': 'may qualify on time – waiting for other heats', 'ph.mkF': 'to final {f}', 'ph.done': 'finished', 'ph.planned': 'to be seeded',
  'ph.by_group': 'By category', 'ph.by_sched': 'By schedule', 'ph.follow': 'Follow current', 'ph.board_res': 'Results',
  'pl.closed': 'Race finished – results are final.', 'pl.finished': 'finished {n}/{of}', 'pl.all_cats': 'All categories', 'pl.all': 'All', 'pl.done': 'Finished', 'pl.dnf': 'Did not finish', 'pl.course': 'On course',
  'pl.live': 'Live', 'pl.starts': 'starts at {t}', 'pl.follow': 'Follow results', 'pl.full': 'Full version', 'pl.mobile': 'Mobile version',
  'pr.orig': 'place in the full results', 'pr.sub_rank': 'subcategory ranking', 'pr.overall_n': 'overall {n}.', 'pr.total': 'Total', 'pr.cup_out': 'not ranked', 'pr.place': 'position',
  'pr.nat': 'Nationality', 'pr.nat_all': 'All countries',
  'pr.red_note': 'Reduced ranking {n}: only paddlers with {n} nationality, places renumbered (original in brackets).', 'pr.red_note_o': 'Overall ranking by the usual rules from the reduced discipline rankings.',
  'pr.rules': 'Overall ranking: disciplines {discs}; only paddlers who raced all of them. Points = {pts}; DNF/DSQ = points for last place, DNS = not ranked. Lowest total wins; ties are broken by points × weight ({w}), then by the better position in the discipline with the highest weight.',
  'pr.cup_rules': 'Points = place in the category, lowest total wins. The best {n} results from at least {k} categories count for each club in every discipline, missing ones = {f} points. Clubs with at least {m} starters are ranked.',
});
const embed = params.get('embed') === '1';
const printMode = params.get('print') || '';
if (embed) document.body.classList.add('embed');

/* ---------- sledovaní závodníci (v tomto prohlížeči) ---------- */
const FKEY = 'sup2-follow-' + (boot.slug || '');
const loadFollow = (): string[] => { try { return JSON.parse(localStorage.getItem(FKEY) || '[]'); } catch { return []; } };

/* ---------- pomocné části ---------- */
type Ctx = { d: Pub; q: string; follow: string[]; toggle: (id: string) => void };
const match = (c: Ctx, id: string) => {
  if (!c.q) return true;
  const p = c.d.people[id]; if (!p) return false;
  return matches(c.q, { bib: p.bib, text: [p.name, p.club, p.nat] });
};
function Who({ c, id, club = true }: { c: Ctx; id: string; club?: boolean }) {
  const p = c.d.people[id];
  const f = c.follow.includes(id);
  return <span class="who">
    <Bib n={p?.bib ?? null} color={p?.color} />
    <span class="grow"><span class="nm">{p?.prof && !printMode ? <a href={profUrl(p.prof)} class="plink">{who(p)}</a> : who(p)}</span>{club && p?.club && <span class="muted small"> · {p.club}</span>}{p?.nat && p.nat !== homeNat.value && <> <Flag code={p.nat} /></>}</span>
    {!printMode && p?.name && <button type="button" class={'star' + (f ? ' on' : '')} aria-pressed={f} title={f ? t('p.unfollow') : t('p.follow')} onClick={() => c.toggle(id)}>{f ? '★' : '☆'}</button>}
  </span>;
}
/** Závodník do úzkých karet (rozjížďky): číslo, jméno, pod ním klub, vlajka, hvězdička. */
function WhoStack({ c, id }: { c: Ctx; id: string }) {
  const p = c.d.people[id];
  const f = c.follow.includes(id);
  return <span class="who wst">
    <Bib n={p?.bib ?? null} color={p?.color} />
    <span class="grow"><span class="nm">{p?.prof ? <a href={profUrl(p.prof)} class="plink">{who(p)}</a> : who(p)}</span>{p?.nat && p.nat !== homeNat.value && <> <Flag code={p.nat} /></>}
      {p?.club && <div class="muted small">{p.club}</div>}</span>
    {f && <span class="star on" title={t('p.following')}>★</span>}
  </span>;
}
const State = ({ g }: { g: { complete: boolean } }) => <span class={'rflag ' + (g.complete ? 'fin' : 'prov')}>{g.complete ? t('p.final') : t('p.prov')}</span>;


/** Skupina výsledků jako 0.21: pořadí (v redukovaném i původní), číslo, jméno s klubem, podkategorie, stát, výsledek s penalizací, ztráta; podkategorie pod tím. */
function GroupTable({ c, g, gap = true, disc }: { c: Ctx; g: Group; gap?: boolean; disc?: string }) {
  const rows = g.rows.filter(r => match(c, r.id));
  if (!rows.length) return null;
  const hasGap = gap && rows.some(r => r.gap);
  return (
    <section class="grp">
      <h3 class="row"><span class="grow">{g.name}</span><State g={g} /></h3>
      <div class="tblwrap"><table class="table res">
        <thead><tr><th class="num">{t('p.rank')}</th><th>{t('p.name')}</th><th class="hide-s">{t('p.sub')}</th><th class="num">{t('p.result')}</th>{hasGap && <th class="num hide-s">{t('p.gap')}</th>}</tr></thead>
        <tbody>{rows.map(r => <tr class={(c.follow.includes(r.id) ? 'followed ' : '') + (r.rank === null ? 'dim' : '')}>
          <td class="num"><b>{r.rank !== null ? r.rank + '.' : ''}</b>{r.orig != null && r.orig !== r.rank && <div class="small muted" title={t('pr.orig')}>({r.orig}.)</div>}</td>
          <td><Who c={c} id={r.id} /></td>
          <td class="hide-s">{c.d.people[r.id]?.sub && <span class="subtag">{c.d.people[r.id]?.sub}</span>}</td>
          <td class="num nowrap">{r.rank === null && r.status ? <span class={'badge ' + (r.status === 'DSQ' ? 'bad' : '')}>{status(r.status)}</span> : r.res}
            {(r.pen ?? 0) > 0 && <span class="badge bad pen" title={t('p.pen', { s: r.pen ?? 0 })}>+{r.pen} s</span>}{r.ll && <span class="badge">{t('p.ll')}</span>}
            {disc && !printMode && c.d.videos?.[r.id]?.[disc] && <a class="vidlink" href={c.d.videos[r.id][disc]} title={t('p.video')} data-vid={r.id}>🎬</a>}</td>
          {hasGap && <td class="num hide-s muted">{r.gap}</td>}</tr>)}</tbody>
      </table></div>
      {(g.subs ?? []).map(sb => {
        const sr = sb.rows.filter(r => match(c, r.id));
        return sr.length ? <details class="sub" open={!!printMode || !!c.q}>
          <summary><span class="subtag">{sb.sub}</span> <span class="muted small">{t('pr.sub_rank')} ({sb.rows.length})</span></summary>
          <table class="table res"><tbody>{sr.map(r => <tr class={c.follow.includes(r.id) ? 'followed' : ''}>
            <td class="num"><b>{r.rank !== null ? r.rank + '.' : ''}</b></td><td><Who c={c} id={r.id} /></td>
            <td class="num">{r.rank === null && r.status ? status(r.status) : r.res}</td><td class="num hide-s muted small">{r.overall !== null ? t('pr.overall_n', { n: r.overall }) : ''}</td></tr>)}</tbody></table>
        </details> : null;
      })}
    </section>
  );
}

/* ---------- záložky ---------- */
/** Přihlášení jako 0.21: jedna tabulka (Č., Jméno, Klub, Podkategorie, Stát, Disciplíny) se skupinami podle kategorie. */
function Entries({ c }: { c: Ctx }) {
  const by = new Map<string, { id: string; events: string[] }[]>();
  c.d.entries.forEach(e => { if (!match(c, e.id)) return; const k = c.d.people[e.id]?.cat ?? ''; by.set(k, [...(by.get(k) ?? []), e]); });
  if (!by.size) return <p class="muted">{c.q ? t('p.nobody') : t('p.none')}</p>;
  return <div class="pcard">
    <p class="muted small pcount">{t('p.count', { n: c.d.entries.length })}</p>
    <div class="tblwrap"><table class="table ptbl" id="p-entries">
      <thead><tr><th class="num">{t('p.bib')}</th><th>{t('p.name')}</th><th class="hide-s">{t('p.club')}</th><th class="hide-s">{t('p.sub')}</th><th>{t('p.nat')}</th><th>{t('p.discs')}</th><th /></tr></thead>
      {[...by.entries()].sort((a, b) => a[0].localeCompare(b[0], 'cs')).map(([cat, list]) => <tbody>
        <tr class="grp"><td colSpan={7}>{cat} <small>{list.length}</small></td></tr>
        {list.sort((a, b) => (c.d.people[a.id]?.bib ?? 9999) - (c.d.people[b.id]?.bib ?? 9999)).map(e => { const p = c.d.people[e.id]; const f = c.follow.includes(e.id);
          return <tr class={f ? 'followed' : ''}>
            <td class="num"><Bib n={p?.bib ?? null} color={p?.color} /></td>
            <td><b class="nm">{p?.prof ? <a href={profUrl(p.prof)} class="plink">{who(p)}</a> : who(p)}</b><div class="muted small show-s">{p?.club}</div></td>
            <td class="hide-s">{p?.club}</td>
            <td class="hide-s">{p?.sub && <span class="subtag">{p.sub}</span>}</td>
            <td class="nowrap">{p?.nat && <><Flag code={p.nat} /> <span class="small">{p.nat}</span></>}</td>
            <td class="nowrap">{e.events.map(x => <span class="dchip">{x === 'L' ? 'LD' : x}</span>)}</td>
            <td>{p?.name && <button type="button" class={'star' + (f ? ' on' : '')} aria-pressed={f} title={f ? t('p.unfollow') : t('p.follow')} onClick={() => c.toggle(e.id)}>{f ? '★' : '☆'}</button>}</td></tr>; })}
      </tbody>)}
    </table></div></div>;
}

/** 2.9.68: číslo v řádku rozjížďky – před dojezdem startovní dráha (čárkovaný rámeček „D1“), neoficiální dojezd čekající na potvrzení
 * („1?“ v oranžovém rámečku), oficiální pořadí (1.–3. barevně). Dráha a pořadí tak vypadají jinak. */
function Plc({ s, r }: { s: Start; r: { pos: number; place: number | null; status: string } }) {
  if (s.done) return r.status ? <span class="plc st">{status(r.status)}</span> : <span class={'plc fin' + (r.place && r.place <= 3 ? ' p' + r.place : '')}>{r.place}.</span>;
  if (s.wait && s.prov?.length) return r.status ? <span class="plc st prov">{status(r.status)}</span> : <span class="plc prov" title={t('p.prov_t')}>{r.place ?? ''}?</span>;
  return <span class="plc lane" title={t('p.lane_t', { n: r.pos })}>{t('p.lane_n', { n: r.pos })}</span>;
}
/** Řádky karty: oficiální výsledek, neoficiální dojezd (čeká na potvrzení), jinak dráhy. */
function heatRows(s: Start) {
  if (s.done) return [...s.rows].sort((a, b) => (a.status ? 1 : 0) - (b.status ? 1 : 0) || (a.place ?? 99) - (b.place ?? 99));
  if (s.wait && s.prov?.length) return [...s.prov].map(p => ({ ...p, mk: null as string | null, ll: false })).sort((a, b) => (a.status ? 1 : 0) - (b.status ? 1 : 0) || (a.place ?? 99) - (b.place ?? 99));
  return s.rows;
}
const waitText = (s: Start) => t('p.wait') + (s.hold ? ' · ' + t('p.hold_' + s.hold) : '');

function StartCard({ c, s, cls = '' }: { c: Ctx; s: Start & { ev?: string }; cls?: string }) {
  const rows = heatRows(s);
  return (
    <div class={'start ' + cls + (!s.done && s.wait ? ' waiting' : '')}>
      <div class="row shead">{s.time && <strong>{s.time}</strong>}<span class="grow">{s.grp_name} · {s.name}</span>
        {s.done ? <span class="rflag fin">{t('p.done')}</span> : s.wait ? <span class="rflag prov" title={t('p.wait_t')}>{waitText(s)}</span> : s.at !== null ? <span class="rflag live">{t('p.water')}</span> : null}</div>
      <ol class="plain">{rows.map(r => <li class={'line' + (c.follow.includes(r.id) ? ' followed' : '') + (match(c, r.id) ? '' : ' dim')}>
        <Plc s={s} r={r} /><Who c={c} id={r.id} club={false} />
        {(s.done || s.wait) && <span class="muted small">{r.time !== null ? fmt(r.time, true) : ''}{r.mk && ' ' + r.mk}{r.ll && ' LL'}</span>}</li>)}</ol>
    </div>
  );
}

/** Značka postupu jako 0.21: Q (umístěním), q (časem), q? (čeká na ostatní rozjížďky), → A (do finále), LL. */
function Mk({ mk, ll }: { mk: string | null; ll?: boolean }) {
  const b = !mk ? null : mk === 'Q' ? <span class="badge good" title={t('ph.mkQ')}>Q</span> : mk === 'q' ? <span class="badge mkq" title={t('ph.mkq')}>q</span>
    : mk === 'q?' ? <span class="badge mkw" title={t('ph.mkw')}>q?</span> : mk[0] === '>' ? <span class="badge good" title={t('ph.mkF', { f: mk.slice(1) })}>→ {mk.slice(1)}</span> : null;
  return <>{b}{ll && <span class="badge">LL</span>}</>;
}
type HStart = Start & { planned?: boolean };
/** Karta rozjížďky (0.21): #pořadí · název, skupina, čas, Na řadě / dojeto / bude nasazeno; v mobilní verzi sbalená (rozbalená jen ta na řadě a s hledaným). */
function HeatCard({ c, s, next, mobile }: { c: Ctx; s: HStart; next: boolean; mobile: boolean }) {
  const mine = !!c.q && s.rows.some(r => match(c, r.id));
  const [open, setOpen] = useState<boolean | null>(null);
  const isOpen = !mobile || (open ?? (next || mine));
  const rows = heatRows(s);
  const lanes = !s.done && !(s.wait && s.prov?.length) && !s.planned && rows.length > 0;
  return <div class={'hc' + (s.done ? ' done' : '') + (!s.done && s.wait ? ' waiting' : '') + (next ? ' next' : '') + (s.planned ? ' planned' : '') + (isOpen ? ' open' : '')} data-seq={s.seq}>
    <button type="button" class="hc-h" onClick={() => mobile && setOpen(!isOpen)} aria-expanded={isOpen}>
      <b>{s.seq ? (s.para ? '#P' : '#') + s.seq + ' · ' : ''}{s.name}</b><span class="muted small">{s.grp_name}</span><span class="grow" />
      {s.time && <span class="small">{s.time}</span>}{next && <span class="badge good">{t('p.next')}</span>}
      {!s.done && s.wait && <span class="rflag prov hc-wait" title={t('p.wait_t')}>{waitText(s)}</span>}{!s.done && !s.wait && s.at !== null && <span class="rflag live">{t('p.water')}</span>}{s.done && <span class="badge off">{t('ph.done')}</span>}{s.planned && <span class="badge off">{t('ph.planned')}</span>}
    </button>
    {isOpen && rows.length > 0 && <div class={'hc-cap small muted' + (s.done ? '' : s.wait ? ' prov' : '')}>{s.done ? t('p.cap_done') : s.wait ? t('p.cap_prov') : t('p.cap_lanes')}</div>}
    {isOpen && rows.length > 0 && <table class={'hc-t' + (lanes ? ' lanes' : '') + (!s.done && s.wait ? ' prov' : '')}><tbody>{rows.map(r => <tr class={(c.follow.includes(r.id) ? 'followed ' : '') + (mine && match(c, r.id) ? 'hit' : '')}>
      <td class="num"><Plc s={s} r={r} /></td><td><WhoStack c={c} id={r.id} /></td>
      <td class="small nowrap num">{r.status && s.done ? '' : r.time !== null && (s.done || s.wait) ? fmt(r.time, true) : ''}<Mk mk={r.mk} ll={r.ll} /></td></tr>)}</tbody></table>}
  </div>;
}

function Heats({ c, code, setCode, mobile }: { c: Ctx; code: string; setCode: (v: string) => void; mobile: boolean }) {
  const list = c.d.heats.filter(h => h.starts.length || h.planned.length);
  const [mode, setMode] = useState(() => { try { return localStorage.getItem('sup2-hmode') || 'group'; } catch { return 'group'; } });
  const [follow, setFollowCur] = useState(() => { try { return localStorage.getItem('sup2-follow-cur') === '1'; } catch { return false; } });
  const h = list.find(x => x.code === code) ?? list[0];
  const all: HStart[] = h ? [...h.starts, ...h.planned.map(p => ({ id: 'p' + p.seq, seq: p.seq, time: p.time, grp_name: p.grp_name, name: p.name, type: '', round: 0, heat: 0, done: false, wait: false, hold: '', prov: [], para: false, at: null, last: null, rows: [], planned: true }))].sort((a, b) => Number(a.para) - Number(b.para) || a.seq - b.seq) : [];
  const next = all.find(s => !s.done && !s.wait && !s.para && !s.planned && s.at === null) ?? all.find(s => !s.done && !s.wait && !s.para && !s.planned);
  // 📍 Sledovat aktuální: posune stránku na rozjížďku na řadě (po zapnutí, při změně dat a disciplíny)
  useEffect(() => { if (follow) setTimeout(() => document.querySelector('.hc.next')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 50); }, [follow, next?.id, h?.code, mode]);
  if (!h) return <p class="muted">{t('p.none')}</p>;
  const vis = all.filter(s => !c.q || s.rows.some(r => match(c, r.id)));
  const card = (s: HStart) => <HeatCard key={s.id} c={c} s={s} next={s.id === next?.id} mobile={mobile} />;
  const groups = [...new Set(vis.map(s => s.grp_name))];
  const setM = (m: string) => { setMode(m); try { localStorage.setItem('sup2-hmode', m); } catch { /* */ } };
  const setF = (v: boolean) => { setFollowCur(v); try { localStorage.setItem('sup2-follow-cur', v ? '1' : '0'); } catch { /* */ } };
  const qs = (x: string) => `tabule.php?z=${encodeURIComponent(c.d.race.slug)}&d=${x}${lang.value === 'en' ? '&lang=en' : ''}`;
  return <div class="pcard" id="p-heats">
    <div class="row restools">
      {list.length > 1 ? <div class="chips">{list.map(x => <button type="button" class={'chip' + (x.code === h.code ? ' on' : '')} data-hd={x.code} onClick={() => setCode(x.code)}>{x.code} · {x.name}</button>)}</div> : <b>{h.code} · {h.name}</b>}
      <div class="seg" role="tablist" id="ph-mode">{[['group', t('ph.by_group')], ['sched', t('ph.by_sched')]].map(([k, l]) => <button type="button" role="tab" aria-selected={mode === k} class={mode === k ? 'on' : ''} data-hm={k} onClick={() => setM(k)}>{l}</button>)}</div>
      <label class="small row"><input type="checkbox" id="ph-follow" checked={follow} onChange={e => setF((e.target as HTMLInputElement).checked)} /> 📍 {t('ph.follow')}</label>
      <a class="btn small" href={qs(h.code)} target="_blank" rel="noopener" id="ph-board">📺 {t('p.board')}</a>
      <a class="btn small" href={qs(h.code) + '&pohled=vysledky'} target="_blank" rel="noopener" id="ph-board-res">📺 {t('ph.board_res')}</a>
    </div>
    {next && <p class="nextup small"><b>{t('p.next')}:</b> {next.name} · {next.grp_name}{next.time ? ' · ' + next.time : ''}</p>}
    {mode === 'sched' ? <><div class="heatgrid">{vis.filter(s => !s.para).map(card)}</div>
        {vis.some(s => s.para) && <><h4 class="ldgrp" id="ph-para">♿ Para</h4><div class="heatgrid">{vis.filter(s => s.para).map(card)}</div></>}</>
      : groups.map(g => <><h4 class="ldgrp">{g}</h4><div class="heatgrid">{vis.filter(s => s.grp_name === g).map(card)}</div></>)}
    {!vis.length && <p class="muted">{t('p.nobody')}</p>}
  </div>;
}

type ResSet = Pub['results'];
/** Výsledky jako 0.21: disciplíny, Celkově (s pravidly), Para (para závod), Štafeta, Soutěž klubů; redukované pořadí podle státu. */
function Results({ c, code, setCode, nat, setNat }: { c: Ctx; code: string; setCode: (v: string) => void; nat: string; setNat: (v: string) => void }) {
  const d = c.d;
  const redNat = nat && d.reduced[nat] ? nat : '';
  const R: ResSet = redNat ? d.reduced[redNat] : d.results;
  const paraOn = !!d.results.para;
  const nonPara = (gs: Group[]) => paraOn ? gs.filter(g => !g.para) : gs;
  const evs = R.events.filter(e => e.kind !== 'relay' && nonPara(e.groups).some(hasRes));
  const relays = redNat ? [] : d.results.events.filter(e => e.kind === 'relay' && e.groups.some(hasRes));
  const ov = R.overall && R.overall.groups.length ? R.overall : null;
  const paraEvs = paraOn && !redNat ? d.results.events.filter(e => e.kind !== 'relay' && e.groups.some(g => g.para && hasRes(g))) : [];
  const cup = redNat ? null : d.cup;
  const views: [string, string][] = [...evs.map(e => [e.code, `${e.code} · ${e.name}`] as [string, string])];
  if (ov) views.push(['ALL', `🏆 ${t('p.overall')} (${ov.discs.join('+')})`]);
  if (paraEvs.length) views.push(['PARA', '♿ Para']);
  relays.forEach(e => views.push(['R:' + e.code, '🔁 ' + e.name]));
  if (cup) views.push(['CUP', '🏅 ' + t('p.cup')]);
  if (!views.length) return <p class="muted">{t('p.none')}</p>;
  const cur = views.some(v => v[0] === code) ? code : views[0][0];
  const nl = [...d.nats]; const hi = nl.findIndex(x => x.nat === d.nat_hint); if (hi > 0) nl.unshift(nl.splice(hi, 1)[0]);
  const showNat = nl.length > 1 && cur !== 'CUP' && !cur.startsWith('R:');
  const isLd = (code: string) => R.events.find(e => e.code === code)?.kind === 'wave';
  let body;
  if (cur === 'ALL' && ov) {
    const w = Object.entries(ov.weights).map(([k, v]) => `${k} ${v}`).join(', ');
    body = <><p class="note small" id="pr-rules">{t('pr.rules', { discs: ov.discs.join(', '), pts: ov.series.length ? ov.series.join(', ') + ' (+1)' : t('pr.place'), w })}</p>
      {ov.groups.filter(hasRes).map(g => <GroupTable c={c} g={g} gap={false} />)}</>;
  } else if (cur === 'PARA') {
    const P = d.results.para!;
    body = <>{paraEvs.map(e => <><h2 class="pr-h">Para · {e.name}</h2>{e.groups.filter(g => g.para && hasRes(g)).map(g => <GroupTable c={c} g={g} gap={e.kind === 'wave'} />)}</>)}
      {P.discs.length >= 2 && P.groups.some(hasRes) && <><h2 class="pr-h">Para · {t('p.overall')}</h2>{P.groups.filter(hasRes).map(g => <GroupTable c={c} g={g} gap={false} />)}</>}</>;
  } else if (cur.startsWith('R:')) {
    const e = relays.find(x => 'R:' + x.code === cur)!;
    body = e.groups.filter(hasRes).map(g => <RelayTable c={c} g={g} />);
  } else if (cur === 'CUP' && cup) {
    body = <section class="grp" id="p-cup-table"><h3 class="row"><span class="grow">{t('p.cup')}</span><State g={{ complete: cup.complete }} /></h3>
      <p class="note small">{t('pr.cup_rules', { n: cup.count, k: cup.cats, f: cup.fill, m: cup.min })}{cup.nat ? ' ' + t('p.cup_closed', { n: cup.nat }) : ''}</p>
      <div class="tblwrap"><table class="table res"><thead><tr><th class="num">{t('p.rank')}</th><th>{t('p.club')}</th>{cup.discs.map(x => <th class="num hide-s">{x}</th>)}<th class="num">{t('pr.total')}</th></tr></thead>
        <tbody>{cup.clubs.map(x => <tr class={x.eligible ? '' : 'dim'}><td class="num"><b>{x.rank !== null ? x.rank + '.' : ''}</b></td><td><b>{x.club}</b></td>{cup.discs.map(k => <td class="num hide-s">{x.sums[k]}</td>)}
          <td class="num"><b>{x.eligible ? x.total : ''}</b>{!x.eligible && <div class="small muted">{t('pr.cup_out')}</div>}</td></tr>)}</tbody></table></div></section>;
  } else {
    const e = evs.find(x => x.code === cur)!;
    body = nonPara(e.groups).filter(hasRes).map(g => <GroupTable c={c} g={g} gap={isLd(cur)} disc={isLd(cur) ? cur : undefined} />);
  }
  return <>
    <div class="row restools">
      <div class="chips" id="pr-views">{views.map(([k, l]) => <button type="button" class={'chip' + (k === cur ? ' on' : '')} data-rv={k} onClick={() => setCode(k)}>{l}</button>)}</div>
      {showNat && <label class="natf small">{t('pr.nat')} <select id="pr-nat" value={redNat} onChange={e => setNat((e.target as HTMLSelectElement).value)}>
        <option value="">{t('pr.nat_all')}</option>{nl.map(x => <option value={x.nat}>{x.nat} ({x.n})</option>)}</select></label>}
    </div>
    {redNat && showNat && <p class="note small" id="pr-red"><Flag code={redNat} /> {t('pr.red_note', { n: redNat })}{ov ? ' ' + t('pr.red_note_o') : ''}</p>}
    {body}
  </>;
}

/** Štafeta: číslo týmu, název a členové (jen jména se souhlasem – jinak číslo), výsledek, ztráta. */
function RelayTable({ c, g }: { c: Ctx; g: Group }) {
  const rows = g.rows.filter(r => match(c, r.id) || (c.q && (c.d.people[r.id]?.club ?? '').toLowerCase().includes(c.q.toLowerCase())));
  if (!rows.length) return null;
  return <section class="grp" id="p-relay"><h3 class="row"><span class="grow">{g.name}</span><State g={g} /></h3>
    <div class="tblwrap"><table class="table res"><thead><tr><th class="num">{t('p.rank')}</th><th class="num">{t('p.bib')}</th><th>{t('p.team')}</th><th class="num">{t('p.result')}</th><th class="num hide-s">{t('p.gap')}</th></tr></thead>
      <tbody>{rows.map(r => { const p = c.d.people[r.id]; return <tr class={r.rank === null ? 'dim' : ''}><td class="num"><b>{r.rank !== null ? r.rank + '.' : ''}</b></td>
        <td class="num"><Bib n={p?.bib ?? null} color={p?.color} /></td><td><b>{p?.name ?? '—'}</b>{p?.club && <div class="small muted">{p.club}</div>}</td>
        <td class="num nowrap">{r.rank === null && r.status ? <span class="badge">{status(r.status)}</span> : r.res}{(r.pen ?? 0) > 0 && <span class="badge bad pen">+{r.pen} s</span>}</td>
        <td class="num hide-s muted">{r.gap}</td></tr>; })}</tbody></table></div></section>;
}

/** Long distance živě (0.21): vlny s časem (běží, dokud je někdo na trati), filtr kategorie a stavu, tabulky kategorií se ztrátou. */
function LdLive({ c, e }: { c: Ctx; e: LdEv }) {
  const now = useNow();
  const skew = c.d.now - Date.now();   // posun hodin serveru
  const [cat, setCat] = useState('');
  const [st, setSt] = useState('');
  const cats = [...new Set(e.rows.map(r => r.cat_name))];
  const flt = (r: LdEv['rows'][number]) => (!cat || r.cat_name === cat) && match(c, r.id)
    && (!st || (st === 'done' ? r.state === 'done' && !r.status : st === 'course' ? r.state === 'course' : r.status === 'DNF' || r.status === 'DSQ'));
  const clockOf = (w: LdEv['waves'][number]) => {
    if (w.start === null) return null;
    const rs = e.rows.filter(r => r.wave === w.wave);
    if (!e.closed && rs.some(r => r.state === 'course')) return <span class="runclock">{fmt(now + skew - w.start)}</span>;
    const fins = rs.filter(r => r.fin !== null).map(r => r.fin as number);
    return <span class="runclock stopped">{fins.length ? fmt(Math.max(...fins) - w.start) : '–'}</span>;
  };
  return (
    <section class="pcard grp" data-ld={e.code}>
      <h3 class="row"><span class="grow">{e.code} · {e.name}</span><State g={{ complete: e.closed }} /></h3>
      {e.closed && <p class="note small">{t('pl.closed')}</p>}
      <div class="wavegrid">{e.waves.map(w => { const rs = e.rows.filter(r => r.wave === w.wave); const done = rs.filter(r => r.state === 'done').length;
        return <div class={'wave' + (w.start !== null ? ' on' : '')}><b>{t('p.wave', { n: w.wave })}</b> {clockOf(w) ?? <span class="muted small">{t('p.wave_wait')}</span>}
          <div class="small muted">{w.cats.join(', ')}</div>
          {w.start !== null && <div class="small muted">{t('p.start_at', { t: clock(w.start) })} · {t('pl.finished', { n: done, of: rs.length })}</div>}</div>; })}</div>
      <div class="row restools">
        {cats.length > 1 && <select id="pl-cat" value={cat} onChange={ev => setCat((ev.target as HTMLSelectElement).value)}><option value="">{t('pl.all_cats')}</option>{cats.map(x => <option value={x}>{x}</option>)}</select>}
        <div class="chips" id="pl-st">{[['', t('pl.all')], ['done', t('pl.done')], ['course', t('pl.course')], ['dnf', t('pl.dnf')]].map(([k, l]) => <button type="button" class={'chip' + (st === k ? ' on' : '')} data-ls={k} onClick={() => setSt(k)}>{l}</button>)}</div>
        <a class="btn small" href={`tabule.php?z=${encodeURIComponent(c.d.race.slug)}&d=${e.code}${lang.value === 'en' ? '&lang=en' : ''}`} target="_blank" rel="noopener">📺 {t('p.board')}</a>
      </div>
      {cats.filter(x => !cat || x === cat).map(cn => {
        const rs = e.rows.filter(r => r.cat_name === cn && flt(r)).sort((a, b) => (a.rank !== null ? 0 : a.status ? 2 : 1) - (b.rank !== null ? 0 : b.status ? 2 : 1) || (a.result ?? 1e15) - (b.result ?? 1e15) || (c.d.people[a.id]?.bib ?? 999) - (c.d.people[b.id]?.bib ?? 999));
        if (!rs.length) return null;
        const best = rs.find(r => r.rank === 1)?.result ?? null;
        return <div class="grp"><h4 class="ldgrp">{cn}</h4><div class="tblwrap"><table class="table res"><tbody>{rs.map(r => <tr class={(r.state === 'done' ? '' : 'dim ') + (c.follow.includes(r.id) ? 'followed' : '')}>
          <td class="num"><b>{r.rank !== null ? r.rank + '.' : ''}</b></td><td><Who c={c} id={r.id} /></td>
          <td class="num nowrap">{r.status ? <span class="badge">{status(r.status)}</span> : r.result !== null ? <b>{fmt(r.result)}</b> : r.state === 'course' && r.start !== null ? <span class="muted">{fmt(now + skew - r.start)}</span> : <span class="muted small">{t('p.state_' + r.state)}</span>}
            {r.pen > 0 && <span class="badge bad pen">+{r.pen} s</span>}</td>
          <td class="num small muted hide-s">{best !== null && r.result !== null && r.rank !== null && r.rank > 1 ? '+' + fmt(r.result - best) : ''}</td></tr>)}</tbody></table></div></div>;
      })}
    </section>
  );
}

/** Proužek Živě (0.21): v den závodu nad záložkami – co je na řadě, kolik je na trati, odkaz na sledování. */
function LiveStrip({ d, go }: { d: Pub; go: (tab: string) => void }) {
  const today = new Date(d.now).toISOString().slice(0, 10);
  const on = d.race.date_from <= today && today <= (d.race.date_to || d.race.date_from) || d.race.status === 'live';
  if (!on || embed) return null;
  const q = heatQueue(d);
  const nx = q.next[0] ?? null;
  const water = q.water[0] ?? null;
  const course = d.ld.filter(e => e.kind === 'wave' && !e.closed).reduce((a, e) => a + e.rows.filter(r => r.state === 'course').length, 0);
  if (!nx && !water && !course) return null;
  return <div class="livestrip" id="p-live"><span class="live-dot">{t('pl.live')}</span><span class="grow">
    {water && <span><b>{t('p.water')}:</b> {water.code} · {water.grp_name} · {water.name}</span>}
    {nx && <span><b>{t('p.next')}:</b> {nx.code} · {nx.grp_name} · {nx.name}{nx.time ? ' · ' + t('pl.starts', { t: nx.time }) : ''}</span>}
    {course > 0 && <span><b>Long distance:</b> {t('p.on_course', { n: course })}</span>}</span>
    <button type="button" class="btn small" id="p-live-follow" onClick={() => go(nx || water ? 'heats' : 'ld')}>{t('pl.follow')} →</button></div>;
}

/* ---------- tisk ---------- */
function PrintView({ d }: { d: Pub }) {
  const c: Ctx = { d, q: '', follow: [], toggle: () => {} };
  const code = params.get('d') || '';
  useEffect(() => { document.title = raceName(d.race); setTimeout(() => window.print(), 400); }, []);
  const head = (title: string) => <header class="prhead"><div><strong>{raceName(d.race)}</strong><br /><span class="small">{dateRange(d.race.date_from, d.race.date_to)}{d.race.place ? ' · ' + d.race.place : ''}</span></div>
    <div class="right"><strong>{title}</strong><br /><span class="small">{t('p.printed', { t: new Date().toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') })}</span></div></header>;
  if (printMode === 'medals') return <div class="print">{head(t('p.medals'))}{medals(d).filter(m => !code || m.ev.startsWith(code)).map(m => <section class="grp"><h3>{m.ev} · {m.group}</h3>
    <ol class="plain">{m.rows.map(r => <li class="line"><span class="num lane">{r.rank}.</span><Who c={c} id={r.id} /><span>{r.res}</span></li>)}</ol></section>)}</div>;
  if (printMode === 'start') {
    const h = d.heats.find(x => x.code === code);
    const ld = d.ld.find(x => x.code === code);
    return <div class="print">{head(t('p.print_start') + (code ? ' · ' + code : ''))}
      {(h ? [h] : code ? [] : d.heats).map(x => <section><h2>{x.code} · {x.name}</h2><div class="starts">{x.starts.map(s => <StartCard c={c} s={s} />)}</div></section>)}
      {(ld ? [ld] : code ? [] : d.ld).map(x => { const by = new Map<string, typeof x.rows>(); x.rows.forEach(r => by.set(r.cat_name, [...(by.get(r.cat_name) ?? []), r]));
        return <section><h2>{x.code} · {x.name}</h2>{[...by.entries()].map(([cat, rows]) => <div class="grp"><h3>{cat} · {t('p.wave', { n: rows[0].wave })}</h3>
          <ul class="plain cols">{rows.sort((a, b) => (d.people[a.id]?.bib ?? 999) - (d.people[b.id]?.bib ?? 999)).map(r => <li class="line"><Who c={c} id={r.id} /></li>)}</ul></div>)}</section>; })}
    </div>;
  }
  const evs = d.results.events.filter(e => (!code || e.code === code) && e.groups.length);
  const ov = (!code || code === 'ALL') && d.results.overall ? d.results.overall : null;
  return <div class="print">{head(t('p.print_res') + (code ? ' · ' + code : ''))}
    {evs.map(e => <section><h2>{e.code} · {e.name}</h2>{e.groups.map(g => <GroupTable c={c} g={g} />)}</section>)}
    {ov && <section><h2>{t('p.overall')} ({ov.discs.join('+')})</h2>{ov.groups.map(g => <GroupTable c={c} g={g} />)}</section>}
  </div>;
}

/* ---------- stránka závodu ---------- */
function RacePage({ slug }: { slug: string }) {
  const { d, err, offline, at } = useRace(slug);
  const [tab, setTab] = useState(params.get('tab') || '');
  const [code, setCode] = useState(params.get('d') || '');
  const [nat, setNat] = useState((params.get('nat') || '').toUpperCase());
  const [mobile, setMobile] = useState(() => { try { const v = localStorage.getItem('sup2-mobile'); return v ? v === '1' : matchMedia('(max-width: 640px)').matches; } catch { return false; } });
  const toggleMobile = () => setMobile(m => { try { localStorage.setItem('sup2-mobile', m ? '0' : '1'); } catch { /* */ } return !m; });
  const [q, setQ] = useState('');
  const [follow, setFollow] = useState<string[]>(loadFollow);
  useEffect(() => { if (d) { setHomeNat(d.org.nat); applyOrg(d.org.color, d.org.accent); document.title = raceName(d.race) + ' · ' + d.org.name; } }, [d?.org.color, d?.race.name, lang.value]);
  // 2.9.9: odkaz na aktuální pohled (záložka, disciplína, stát) jako 0.21 – jde poslat dál
  useEffect(() => {
    if (!d || printMode) return;
    const u = new URLSearchParams(location.search);
    const set = (k: string, v: string) => v ? u.set(k, v) : u.delete(k);
    set('tab', tab); set('d', code); set('nat', nat);
    history.replaceState(null, '', '?' + u.toString());
  }, [tab, code, nat, !!d]);
  const toggle = (id: string) => setFollow(f => { const n = f.includes(id) ? f.filter(x => x !== id) : [...f, id]; try { localStorage.setItem(FKEY, JSON.stringify(n)); } catch { /* */ } return n; });
  const tabs = useMemo(() => {
    if (!d) return [] as [string, string][];
    const x: [string, string][] = [['entries', t('p.entries')]];
    if (d.heats.some(h => h.starts.length || h.planned.length)) x.push(['heats', t('p.heats')]);
    if (d.ld.length) x.push(['ld', t('p.ld')]);
    if (d.results.events.some(e => e.groups.some(hasRank)) || d.cup || d.results.para?.groups.some(hasRank)) x.push(['res', t('p.results')]);
    // 2.9.45: přihláška jako záložka webu závodu (dřív samostatná stránka prihlaska.php)
    if (d.reg_open) x.push(['reg', '✍ ' + t('p.reg')]);
    return x;
  }, [d, lang.value]);
  if (err) return <div class="wrap"><p>{err}</p><a href="./">{t('p.races')}</a></div>;
  if (!d) return <div class="wrap"><p class="muted">…</p></div>;
  if (printMode) return <PrintView d={d} />;
  const cur = tabs.find(x => x[0] === tab)?.[0] ?? (d.race.status === 'done' && tabs.some(x => x[0] === 'res') ? 'res' : tabs.some(x => x[0] === 'heats') && d.race.status === 'live' ? 'heats' : 'entries');
  const c: Ctx = { d, q: q.trim(), follow, toggle };
  // 2.9.10: 🔍 u záložek, kde je hledaný závodník (jako 0.21)
  const hits: Record<string, boolean> = {};
  if (c.q) {
    const ids = new Set(Object.keys(d.people).filter(id => match(c, id)));
    hits.entries = d.entries.some(e => ids.has(e.id));
    hits.heats = d.heats.some(h => h.starts.some(s2 => s2.rows.some(r => ids.has(r.id))));
    hits.ld = d.ld.some(e => e.rows.some(r => ids.has(r.id)));
    hits.res = d.results.events.some(e => e.groups.some(g => g.rows.some(r => ids.has(r.id))));
  }
  const go = (k: string) => { setTab(k); setCode(''); };
  return (
    <>
    {!embed && <PubTop org={d.org.name}>
      <nav class="ptabs" role="tablist">{tabs.map(([k, l]) => <button type="button" role="tab" aria-selected={k === cur} class={k === cur ? 'on' : ''} data-tab={k} onClick={() => go(k)}>{l}{hits[k] ? ' 🔍' : ''}</button>)}
</nav>
    </PubTop>}
    <div class="wrap">
      {!embed && <header class="phead">
        <div class="grow"><h1>{raceName(d.race)}</h1><div class="muted pmeta">{dateRange(d.race.date_from, d.race.date_to)}{d.race.place ? ' · ' + d.race.place : ''} {d.race.country && <Flag code={d.race.country} />}</div></div>
        <div class="row"><a class="small" href={`ics.php?z=${encodeURIComponent(slug)}`}>{t('p.ics')}</a></div>
      </header>}
      {!embed && d.race.description && (cur === 'entries' || cur === 'reg') && <p class="desc">{d.race.description}</p>}
      {offline && <p class="note">{t('p.offline')}</p>}
      <LiveStrip d={d} go={go} />
      <div class="tabsbar">
        {embed && <div class="tabs" role="tablist">{tabs.map(([k, l]) => <button type="button" role="tab" aria-selected={k === cur} class={k === cur ? 'on' : ''} data-tab={k} onClick={() => go(k)}>{l}{hits[k] ? ' 🔍' : ''}</button>)}</div>}
        {cur !== 'reg' && <input type="search" class="search" placeholder={'🔍 ' + t('p.search')} aria-label={t('p.search')} value={q} onInput={e => setQ((e.target as HTMLInputElement).value)} />}
        {(cur === 'heats' || cur === 'ld') && <button type="button" class="btn small" id="p-mob" onClick={toggleMobile}>{mobile ? t('pl.full') : t('pl.mobile')}</button>}
      </div>
      {follow.length > 0 && !q && cur !== 'reg' && <div class="followbar small">{t('p.following')}: {follow.map(id => <button type="button" class="chip" onClick={() => setQ(String(d.people[id]?.bib ?? d.people[id]?.name ?? ''))}>{who(d.people[id])}</button>)}</div>}
      <main>
        {cur === 'entries' && <><FqCards cups={c.d.cups_fq} cls="pcard" /><Entries c={c} /></>}
        {cur === 'heats' && <Heats c={c} code={code} setCode={setCode} mobile={mobile} />}
        {cur === 'res' && <Results c={c} code={code} setCode={setCode} nat={nat} setNat={setNat} />}
        {cur === 'ld' && d.ld.map(e => <LdLive c={c} e={e} />)}
        {cur === 'reg' && <RegForm slug={slug} embedded />}
      </main>
      <footer class="muted small pfoot">{at ? t('p.updated', { t: new Date(at).toLocaleTimeString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') }) : ''}{!embed && <> · <a href="./">{t('p.races')}</a></>}</footer>
    </div>
    <Toaster />
    </>
  );
}

// 2.8.4: dřívější odkazy do administrace (hlavní adresa s #race/…, #fed/…) vedou na /administrace
if (!boot.slug && /^#(home|races?|fed|persons|clubs|users|org|ops|audit|me|import)\b/.test(location.hash)) location.replace('administrace' + location.hash);

function App() { lang.value; return boot.clip !== undefined ? <ClipPage b={boot.clip} /> : boot.clubk !== undefined ? <ClubLinkPage k={boot.clubk} /> : boot.acct ? <AccountPage /> : boot.p ? <ProfilePage slug={boot.p} /> : boot.slug ? (boot.ext ? <ExtResults slug={boot.slug} /> : <RacePage slug={boot.slug} />) : <FedHome />; }
render(<App />, document.getElementById('app')!);
