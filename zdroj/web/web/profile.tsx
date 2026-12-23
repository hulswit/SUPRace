// Veřejný profil závodníka (2.9.0, jako 0.21 zavodnik.php): hlavička se souhrnem, přihlášky na nadcházející závody, historie výsledků
// se sezónami a disciplínami (body ze seriálů), sdílení, CSV. Bez profilu (?zavodnici=1) hledání závodníků podle jména nebo klubu.
import { useEffect, useState } from 'preact/hooks';
import { notice } from '../shared/ui';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Flag } from '../shared/flag';
import { dateRange, fmtDate, params } from './common';
import { PubTop } from './top';

addTexts({
  'pf.all': 'Závodníci', 'pf.races': 'závodů', 'pf.starts': 'startů', 'pf.wins': 'vítězství', 'pf.podiums': 'na pódiu', 'pf.since': 'závodí od sezóny {y}', 'pf.last': 'poslední start {d}',
  'pf.hist': 'Historie výsledků', 'pf.all_y': 'Vše', 'pf.disc': 'Disciplína', 'pf.all_d': 'Všechny', 'pf.date': 'Datum', 'pf.race': 'Závod', 'pf.cat': 'Kategorie', 'pf.place': 'Pořadí',
  'pf.res': 'Výsledek', 'pf.pts': 'Body', 'pf.foot': 'Konečné výsledky ze všech závodů v systému včetně závodů mimo aplikaci. Zveřejněno se souhlasem závodníka.',
  'pf.report': 'Nahlásit chybu', 'pf.report_t': 'Chybu ve výsledcích nebo ve spojení profilů nahlaste pořadateli závodu.', 'pf.nf': 'Profil nebyl nalezen.',
  'pf.search': 'Hledat jméno nebo klub…', 'pf.hint': 'Zadejte aspoň 2 znaky jména nebo klubu.', 'pf.none': 'Nikdo nenalezen.', 'pf.share': 'Sdílet profil', 'pf.copied': 'Odkaz zkopírován.',
  'pf.csv': 'Stáhnout CSV', 'pf.no_rows': 'Pro tento výběr nejsou výsledky.', 'pf.up': 'Přihlášky na závody', 'pf.no_res': 'Zatím žádné výsledky – první závod teprve čeká.',
  'pf.newbie': 'nový závodník', 'pf.regd': 'přihlášen', 'pf.no': 'Č.', 'pf.back': '← Závodníci',
}, {
  'pf.all': 'Athletes', 'pf.races': 'races', 'pf.starts': 'starts', 'pf.wins': 'wins', 'pf.podiums': 'podiums', 'pf.since': 'racing since {y}', 'pf.last': 'last start {d}',
  'pf.hist': 'Results history', 'pf.all_y': 'All', 'pf.disc': 'Event', 'pf.all_d': 'All', 'pf.date': 'Date', 'pf.race': 'Race', 'pf.cat': 'Category', 'pf.place': 'Place',
  'pf.res': 'Result', 'pf.pts': 'Points', 'pf.foot': 'Final results of all races in the system, races outside the app included. Published with the athlete’s consent.',
  'pf.report': 'Report an error', 'pf.report_t': 'Please report errors in results or merged profiles to the race organiser.', 'pf.nf': 'Profile not found.',
  'pf.search': 'Search name or club…', 'pf.hint': 'Type at least 2 characters of a name or club.', 'pf.none': 'Nobody found.', 'pf.share': 'Share profile', 'pf.copied': 'Link copied.',
  'pf.csv': 'Download CSV', 'pf.no_rows': 'No results for this selection.', 'pf.up': 'Upcoming races', 'pf.no_res': 'No results yet – the first race is still to come.',
  'pf.newbie': 'new athlete', 'pf.regd': 'entered', 'pf.no': 'No.', 'pf.back': '← Athletes',
});

type P = Ret<'publicProfile'>;
const DISC: Record<string, string> = { S: 'Sprint', T: 'Technical race', L: 'Long distance', PS: 'Prone Sprint', PT: 'Prone Technical', PL: 'Prone Long' };
const GRP_EN: Record<string, string> = { 'Muži': 'Men', 'Ženy': 'Women', 'Chlapci': 'Boys', 'Dívky': 'Girls', 'Děti': 'Kids' };
const grpName = (g: string) => lang.value === 'en' ? g.replace(/Muži|Ženy|Chlapci|Dívky|Děti/g, m => GRP_EN[m]) : g;
const ini = (n: string) => n.split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase();
const raceUrl = (slug: string) => `zavod.php?z=${encodeURIComponent(slug)}`;
/** Odkaz na profil (z výsledků, seriálů a rankingu). */
export const profUrl = (slug: string) => `zavod.php?p=${encodeURIComponent(slug)}`;

function Place({ r }: { r: P['rows'][number] }) {
  if (r.st === 'DNF' || r.st === 'DSQ') return <span class="plc bad">{r.st}</span>;
  if (!r.place) return <span class="plc">–</span>;
  return <span class={'plc' + (r.place <= 3 ? ' p' + r.place : '')}>{r.place}.</span>;
}

function Pts({ pts }: { pts: P['rows'][number]['pts'] }) {
  const list = pts.filter(x => x.v !== null);
  return <>{list.map((x, i) => x.m && list.length === 1 ? <b>{x.v}</b> : <div class={x.m ? '' : 'muted'} title={x.s}>{x.m ? <b>{x.v}</b> : x.v} <small>{x.s}</small>{i < list.length - 1 ? '' : ''}</div>)}</>;
}

export function ProfilePage({ slug }: { slug: string }) {
  const [d, setD] = useState<P | null>(null);
  const [err, setErr] = useState('');
  const [year, setYear] = useState(params.get('y') || '');
  const [disc, setDisc] = useState(params.get('d') || '');
  const [msg, setMsg] = useState('');
  useEffect(() => { call('publicProfile', { p: slug }).then(p => { setD(p); document.title = p.name; }).catch(e => setErr(e.code === 'NOT_FOUND' ? t('pf.nf') : e.message)); }, [slug]);
  if (err) return <><PubTop /><div class="wrap"><p class="banner bad">{err}</p><a href="zavod.php?zavodnici=1">{t('pf.back')}</a></div></>;
  if (!d) return <><PubTop /><div class="wrap"><p class="muted">…</p></div></>;
  const years = [...new Set(d.rows.map(r => r.date.slice(0, 4)))];
  const discs = [...new Set(d.rows.map(r => r.disc))];
  const rows = d.rows.filter(r => (!year || r.date.startsWith(year)) && (!disc || r.disc === disc));
  const hasPts = d.rows.some(r => r.pts.length);
  const st = d.stats;
  const share = async () => {
    const url = location.origin + location.pathname + '?p=' + encodeURIComponent(d.slug);
    try { if (navigator.share) await navigator.share({ title: d.name, url }); else { await navigator.clipboard.writeText(url); setMsg(t('pf.copied')); setTimeout(() => setMsg(''), 2500); } } catch { /* zrušeno */ }
  };
  const csv = () => {
    const q = (v: unknown) => '"' + String(v ?? '').replace(/"/g, '""') + '"';
    const lines = [[t('pf.date'), t('pf.race'), t('pf.disc'), t('pf.cat'), t('pf.place'), t('pf.res'), t('pf.pts')].map(q).join(';')]
      .concat(rows.map(r => [r.date, r.race, DISC[r.disc] ?? r.disc, grpName(r.grp) + (r.sub ? ' · ' + r.sub : ''), r.st && r.st !== '' ? r.st : (r.place ?? ''), r.res, r.pts.map(x => `${x.v} ${x.s}`).join(', ')].map(q).join(';')));
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv' }));
    a.download = d.slug + '.csv'; document.body.appendChild(a); a.click(); a.remove();
  };
  return (
    <>
    <PubTop><nav class="ptabs"><a href="zavod.php?zavodnici=1">{t('pf.back')}</a></nav></PubTop>
    {/* 2.9.63: hlavička jako 0.21 – pás přes celou šířku, velká fotka, jméno, klub, stát, kategorie, statistiky 2 × 2 */}
    <header class="pf-hero pf-big" id="pf-hero"><div class="pf-in">
      <div class="pf-photo" aria-hidden="true">{d.photo ? <img src={d.photo} alt="" id="pf-img" /> : <span class="ini">{ini(d.name)}</span>}</div>
      <div class="pf-main"><h1>{d.name}</h1>
        <div class="pf-meta">{d.club && <span>{d.club}</span>}{d.nat && <span><Flag code={d.nat} /> {d.nat}</span>}{d.grp && <span>{grpName(d.grp)}{d.sub ? ' · ' + d.sub : ''}</span>}</div>
        <div class="pf-meta small">{d.since ? <>{t('pf.since', { y: d.since })} · {t('pf.last', { d: fmtDate(d.last) })}</> : t('pf.newbie')}</div></div>
      {st.starts > 0 && <div class="pf-stats" id="pf-stats"><div><b>{st.races}</b><span>{t('pf.races')}</span></div><div><b>{st.starts}</b><span>{t('pf.starts')}</span></div>
        <div><b>{st.wins}</b><span>{t('pf.wins')}</span></div><div><b>{st.podiums}</b><span>{t('pf.podiums')}</span></div></div>}
    </div></header>
    <div class="wrap stack" id="pf">
      {d.upcoming.length > 0 && <section class="grp" id="pf-up"><h3>{t('pf.up')}</h3>
        <table class="table res"><thead><tr><th>{t('pf.date')}</th><th>{t('pf.race')}</th><th>{t('pf.disc')}</th><th class="hide-s">{t('pf.cat')}</th><th class="num">{t('pf.no')}</th></tr></thead>
          <tbody>{d.upcoming.map(r => <tr><td class="nowrap small muted">{dateRange(r.date, r.date_to)}</td><td><a href={raceUrl(r.slug)}><b>{r.race}</b></a>{r.place && <div class="small muted">{r.place}</div>}</td>
            <td class="small">{r.discs.map(x => DISC[x] ?? x).join(', ')}</td><td class="hide-s small">{grpName(r.grp)}</td><td class="num">{r.no !== null && <b>{r.no}</b>}</td></tr>)}</tbody></table></section>}
      <section class="grp" id="pf-hist">
        <div class="row"><h3 class="grow" style={{ margin: 0 }}>{t('pf.hist')}</h3>
          {years.length > 0 && <div class="chips">{[['', t('pf.all_y')], ...years.map(y => [y, y])].map(([v, l]) => <button type="button" class={'chip' + (year === v ? ' on' : '')} aria-pressed={year === v} data-y={v} onClick={() => setYear(v)}>{l}</button>)}</div>}
          {discs.length > 1 && <select class="langsw" id="pf-d" aria-label={t('pf.disc')} value={disc} onInput={e => setDisc((e.target as HTMLSelectElement).value)}>
            <option value="">{t('pf.disc')}: {t('pf.all_d')}</option>{discs.map(x => <option value={x}>{DISC[x] ?? x}</option>)}</select>}</div>
        {!d.rows.length ? <p class="muted" id="pf-nores">{t('pf.no_res')}</p> : <table class="table res pf-tbl"><thead><tr><th>{t('pf.date')}</th><th>{t('pf.race')}</th><th>{t('pf.disc')}</th>
          <th class="hide-s">{t('pf.cat')}</th><th>{t('pf.place')}</th><th class="hide-s">{t('pf.res')}</th>{hasPts && <th class="num hide-s">{t('pf.pts')}</th>}</tr></thead>
          <tbody>{rows.length ? rows.map(r => <tr><td class="nowrap small muted">{fmtDate(r.date)}</td><td><a href={raceUrl(r.slug)}><b>{r.race}</b></a></td><td class="small">{DISC[r.disc] ?? r.disc}</td>
            <td class="hide-s small">{grpName(r.grp)}{r.sub ? ' · ' + r.sub : ''}</td><td><Place r={r} /></td><td class="hide-s nowrap small">{r.st && r.st !== 'DNF' && r.st !== 'DSQ' ? r.st : r.res}</td>
            {hasPts && <td class="num hide-s small"><Pts pts={r.pts} /></td>}</tr>) : <tr><td colSpan={7} class="muted">{t('pf.no_rows')}</td></tr>}</tbody></table>}
        <div class="row small muted pf-foot"><span class="grow">{d.rows.length > 0 && t('pf.foot')}</span>
          <button type="button" class="chip" id="pf-share" onClick={share}>{t('pf.share')}</button>
          {d.rows.length > 0 && <button type="button" class="chip" id="pf-csv" onClick={csv}>{t('pf.csv')}</button>}
          <a href="#" onClick={e => { e.preventDefault(); notice(t('pf.report_t')); }}>{t('pf.report')}</a>{msg && <span role="status">{msg}</span>}</div>
      </section>
    </div>
    </>
  );
}

/** Hledání závodníků (kalendář → Závodníci). */
export function People() {
  const [q, setQ] = useState(params.get('q') || '');
  const [rows, setRows] = useState<Ret<'publicPeople'>['rows'] | null>(null);
  useEffect(() => {
    if (q.trim().length < 2) { setRows(null); return; }
    const tm = setTimeout(() => { call('publicPeople', { q }).then(r => setRows(r.rows)).catch(() => setRows([])); }, 250);
    return () => clearTimeout(tm);
  }, [q]);
  return (
    <div class="stack" id="pf-search">
      <div class="fbar"><input type="search" class="search" id="pf-q" placeholder={t('pf.search')} aria-label={t('pf.search')} maxLength={80} value={q} autoFocus onInput={e => setQ((e.target as HTMLInputElement).value)} /></div>
      {rows === null ? <p class="muted small">{t('pf.hint')}</p> : !rows.length ? <p class="muted">{t('pf.none')}</p>
        : <div class="pf-list">{rows.map(x => <a class="pf-item" href={profUrl(x.slug)}><span class="av" aria-hidden="true">{x.photo ? <img src={x.photo} alt="" loading="lazy" data-pfimg /> : ini(x.name)}</span>
          <span><b>{x.name}</b><span class="small muted" style={{ display: 'block' }}>{x.club}{x.club ? ' · ' : ''}{x.starts ? `${x.starts} ${t('pf.starts')}` : t('pf.regd') + (x.next ? ': ' + x.next : '')}</span></span></a>)}</div>}
    </div>
  );
}
