import { homeNat } from '../shared/home';
// Veřejný kalendář federace: závody (malý kalendář, filtry), seriály s pořadím, ranking, výsledky závodu mimo aplikaci.
import { FqLine } from '../shared/fq';
import { useEffect, useMemo, useState, useLayoutEffect } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { dateRange, params, raceName } from './common';
import { matches } from '../shared/search';
import { Flag } from '../shared/flag';
import { PubTop } from './top';
import { People, profUrl } from './profile';

addTexts({
  'f.races': 'Závody', 'f.series': 'Seriály', 'f.ranking': 'Ranking', 'f.up': 'Nadcházející', 'f.past': 'Proběhlé', 'f.all': 'Vše', 'f.season': 'Sezóna', 'f.any': 'vše',
  'f.search': 'Hledat závod nebo místo', 'f.n': '{n} závodů', 'f.none': 'Žádný závod neodpovídá.', 'f.reg': 'Přihláška', 'f.res': 'Výsledky', 'f.web': 'Web ↗', 'f.ics': '📅 Odebírat kalendář',
  'f.ext': 'mimo aplikaci', 'f.reg_until': 'přihlášky do {d}', 'f.live': 'probíhá', 'f.soon': 'brzy', 'f.final': 'finále', 'f.upto': 'až {v}', 'f.est': '≈',
  'f.overall': 'Celkově', 'f.best': '{n} nejlepších', 'f.nobody': 'Zatím nikdo.', 'f.rank': 'Poř.', 'f.name': 'Jméno', 'f.pts': 'Body', 'f.hidden_name': 'Jméno nezveřejněno', 'f.races_of': 'Závody seriálu',
  'f.date': 'K datu', 'f.today': 'Dnes', 'f.nat': 'Stát', 'f.period': 'Období {f} – {t} · sčítá se {b} nejlepších', 'f.base': 'počáteční ranking', 'f.not_counted': 'nezapočteno',
  'f.time': 'Čas', 'f.admin': 'Administrace', 'f.no_series': 'Zatím žádný seriál.', 'f.serie': 'Seriál', 'f.discs': 'Disciplíny',
  'f.country': 'Země', 'f.all_d': 'Všechny disciplíny', 'f.no_up': 'Žádné nadcházející závody.', 'f.show_past': 'Zobrazit proběhlé ({n})', 'f.reset': 'Zrušit filtry',
  'f.close': 'Zavřít', 'f.detail': 'Detail', 'f.gcal': 'Přidat do Google kalendáře', 'f.ics1': 'Stáhnout .ics',
  'f.sub_t': 'Odběr kalendáře', 'f.sub_p': 'Přidejte si kalendář závodů do telefonu nebo počítače – nové závody a změny termínů se objeví samy.',
  'f.sub_g': 'Další kalendáře (+) → Přidat z adresy URL → vložte adresu.', 'f.sub_a': 'Kalendář → Soubor → Nový odběr kalendáře (na iPhonu stačí klepnout na Otevřít v kalendáři).',
  'f.sub_o': 'Přidat kalendář → Odebírat z webu.', 'f.copy': 'Kopírovat adresu', 'f.copied': 'Zkopírováno', 'f.open_cal': 'Otevřít v kalendáři',
  'f.live_now': 'Živě', 'f.starts': 'startuje v {t}', 'f.on_course': '{n} na trati', 'f.follow': 'Sledovat výsledky', 'f.just': 'Právě dojeto', 'f.all_res': 'Všechny výsledky',
}, {
  'f.races': 'Races', 'f.series': 'Series', 'f.ranking': 'Ranking', 'f.up': 'Upcoming', 'f.past': 'Past', 'f.all': 'All', 'f.season': 'Season', 'f.any': 'all',
  'f.search': 'Search race or place', 'f.n': '{n} races', 'f.none': 'No race matches.', 'f.reg': 'Enter', 'f.res': 'Results', 'f.web': 'Website ↗', 'f.ics': '📅 Subscribe to calendar',
  'f.ext': 'outside the app', 'f.reg_until': 'entries until {d}', 'f.live': 'running', 'f.soon': 'soon', 'f.final': 'final', 'f.upto': 'up to {v}', 'f.est': '≈',
  'f.overall': 'Overall', 'f.best': 'best {n}', 'f.nobody': 'Nobody yet.', 'f.rank': 'Pos.', 'f.name': 'Name', 'f.pts': 'Points', 'f.hidden_name': 'Name not published', 'f.races_of': 'Races of the series',
  'f.date': 'As of', 'f.today': 'Today', 'f.nat': 'Country', 'f.period': 'Period {f} – {t} · best {b} count', 'f.base': 'initial ranking', 'f.not_counted': 'not counted',
  'f.time': 'Time', 'f.admin': 'Administration', 'f.no_series': 'No series yet.', 'f.serie': 'Series', 'f.discs': 'Events',
  'f.country': 'Country', 'f.all_d': 'All events', 'f.no_up': 'No upcoming races.', 'f.show_past': 'Show past races ({n})', 'f.reset': 'Clear filters',
  'f.close': 'Close', 'f.detail': 'Details', 'f.gcal': 'Add to Google Calendar', 'f.ics1': 'Download .ics',
  'f.sub_t': 'Subscribe to the calendar', 'f.sub_p': 'Add the race calendar to your phone or computer – new races and date changes appear automatically.',
  'f.sub_g': 'Other calendars (+) → From URL → paste the address.', 'f.sub_a': 'Calendar → File → New Calendar Subscription (on iPhone just tap Open in calendar).',
  'f.sub_o': 'Add calendar → Subscribe from web.', 'f.copy': 'Copy address', 'f.copied': 'Copied', 'f.open_cal': 'Open in calendar',
  'f.live_now': 'Live', 'f.starts': 'starts at {t}', 'f.on_course': '{n} on course', 'f.follow': 'Follow results', 'f.just': 'Just finished', 'f.all_res': 'All results',
});

const DISC: Record<string, string> = { S: 'Sprint', T: 'Technical race', L: 'Long distance', PS: 'Prone Sprint', PT: 'Prone Technical', PL: 'Prone Long' };
const fmtN = (n: number) => n.toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ');
const setQ = (k: string, v: string) => { const u = new URL(location.href); if (v) u.searchParams.set(k, v); else u.searchParams.delete(k); history.replaceState(null, '', u); };
type Cal = Ret<'publicCalendar'>;

type CRace = Cal['races'][number];
const MONTHS: Record<string, string[]> = {
  cs: ['leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'],
  en: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
};
const pad2 = (n: number) => String(n).padStart(2, '0');
const isoAdd = (iso: string, days: number) => { const d = new Date(iso + 'T12:00'); d.setDate(d.getDate() + days); return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`; };
const absUrl = (rel: string) => new URL(rel, location.href).href;

/** Malý měsíční kalendář vedle seznamu (0.21): tečky ve dnech se závody (podle filtrů kromě času), klepnutí na den → závod v seznamu. */
function MiniCal({ races, today, onDay }: { races: CRace[]; today: string; onDay: (iso: string) => void }) {
  const [m, setM] = useState(today.slice(0, 7));
  const [y, mo] = m.split('-').map(Number);
  const first = new Date(y, mo - 1, 1), days = new Date(y, mo, 0).getDate(), lead = (first.getDay() + 6) % 7;
  const shift = (k: number) => { const d = new Date(y, mo - 1 + k, 1); setM(`${d.getFullYear()}-${pad2(d.getMonth() + 1)}`); };
  const wd = lang.value === 'en' ? ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'] : ['Po', 'Út', 'St', 'Čt', 'Pá', 'So', 'Ne'];
  const cells: preact.JSX.Element[] = [];
  for (let i = 0; i < lead; i++) cells.push(<span class="d out" />);
  for (let d = 1; d <= days; d++) {
    const iso = `${y}-${pad2(mo)}-${pad2(d)}`, rs = races.filter(r => r.date_from <= iso && iso <= r.date_to);
    const cls = 'd' + (iso === today ? ' today' : '') + (iso < today ? ' past' : '');
    cells.push(rs.length ? <button type="button" class={cls + ' has' + (rs.some(r => r.cups.length) ? ' cup' : '') + (rs.length > 1 ? ' multi' : '')} data-day={iso} title={rs.map(r => raceName(r)).join(', ')} onClick={() => onDay(iso)}>{d}</button> : <span class={cls}>{d}</span>);
  }
  return <aside class="pcard calmini" id="calmini">
    <div class="row mhead"><button type="button" class="btn small" onClick={() => shift(-1)} aria-label="‹">‹</button><b class="grow">{MONTHS[lang.value][mo - 1]} {y}</b><button type="button" class="btn small" onClick={() => shift(1)} aria-label="›">›</button></div>
    <div class="mg">{wd.map(w => <span class="wd">{w}</span>)}{cells}</div>
  </aside>;
}

/** Okno přes stránku (odběr kalendáře, detail závodu). */
function Modal({ title, onClose, children }: { title: string; onClose: () => void; children: preact.ComponentChildren }) {
  // 2.9.64: useLayoutEffect – Esc platí hned po otevření (useEffect se připojil až po vykreslení a rychlé Esc se ztratilo)
  useLayoutEffect(() => { const k = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); }; addEventListener('keydown', k); return () => removeEventListener('keydown', k); }, []);
  return <div class="pmodal" role="dialog" aria-modal="true" aria-label={title} onClick={e => { if (e.target === e.currentTarget) onClose(); }}>
    <div class="pcard pmodal-in"><div class="row"><h3 class="grow" style={{ margin: 0 }}>{title}</h3><button type="button" class="btn small" onClick={onClose} aria-label={t('f.close')}>✕</button></div>{children}</div></div>;
}

/** Odběr kalendáře (ICS) jako 0.21: adresa ke zkopírování, otevření v kalendáři (webcal), návod pro Google, Apple a Outlook. */
function Subscribe({ onClose }: { onClose: () => void }) {
  const ics = absUrl('ics.php');
  const [ok, setOk] = useState(false);
  const copy = async () => { try { await navigator.clipboard.writeText(ics); setOk(true); } catch { (document.getElementById('icsurl') as HTMLInputElement | null)?.select(); } };
  return <Modal title={t('f.sub_t')} onClose={onClose}>
    <p>{t('f.sub_p')}</p>
    <div class="row"><input type="text" readOnly value={ics} id="icsurl" class="mono grow" onFocus={e => (e.target as HTMLInputElement).select()} />
      <button type="button" class="btn small" id="icscopy" onClick={copy}>{ok ? '✓ ' + t('f.copied') : t('f.copy')}</button>
      <a class="btn small primary" href={ics.replace(/^https?:/, 'webcal:')}>{t('f.open_cal')}</a></div>
    <ul class="small"><li><b>Google:</b> {t('f.sub_g')}</li><li><b>Apple:</b> {t('f.sub_a')}</li><li><b>Outlook:</b> {t('f.sub_o')}</li></ul>
  </Modal>;
}

/** Detail závodu: termín, místo, disciplíny, seriály, odkazy, přidání do Google kalendáře a stažení .ics. */
function RaceDetail({ r, href, onClose }: { r: CRace; href: string; onClose: () => void }) {
  const where = [r.place, r.country].filter(Boolean).join(', ');
  const g = 'https://calendar.google.com/calendar/render?action=TEMPLATE&text=' + encodeURIComponent(raceName(r)) + '&dates=' + r.date_from.replace(/-/g, '') + '/' + isoAdd(r.date_to, 1).replace(/-/g, '')
    + '&location=' + encodeURIComponent(where) + '&details=' + encodeURIComponent([r.desc, href ? absUrl(href) : ''].filter(Boolean).join('\n'));
  return <Modal title={raceName(r)} onClose={onClose}>
    <p class="muted" style={{ margin: 0 }}>{dateRange(r.date_from, r.date_to)}{where ? ' · ' + where : ''}</p>
    {r.desc && <p>{r.desc}</p>}
    {r.discs.length > 0 && <p class="small">{r.discs.map(x => DISC[x] ?? x).join(', ')}</p>}
    {r.cups.length > 0 && <p class="row small">{r.cups.map(c => <span class={'tag cup' + (c.main ? ' main' : '')}>🏆 {c.name} {c.year}</span>)}</p>}
    <div class="row">{href && <a class="btn small" href={href}>{r.external ? t('f.res') : t('f.detail')}</a>}
      {r.reg?.open && <a class="btn small primary" href={`zavod.php?z=${encodeURIComponent(r.slug)}&tab=reg`}>{t('f.reg')}</a>}
      <a class="btn small" href={g} target="_blank" rel="noopener" id="rd-gcal">{t('f.gcal')}</a>
      <a class="btn small" href={`ics.php?z=${encodeURIComponent(r.slug)}`} id="rd-ics">{t('f.ics1')}</a></div>
  </Modal>;
}

/** Pruh Živě v kalendáři (0.21): závod, který dnes probíhá – co je na řadě, kolik je na trati, poslední dojetá rozjížďka. */
function CalLive({ races, today }: { races: CRace[]; today: string }) {
  const r = races.find(x => !x.external && x.date_from <= today && today <= x.date_to && x.status !== 'prep');
  const [d, setD] = useState<Ret<'publicRace'> | null>(null);
  useEffect(() => { if (r) call('publicRace', { slug: r.slug }).then(setD).catch(() => {}); }, [r?.slug]);
  if (!r || !d) return null;
  const all = d.heats.flatMap(h => h.starts.map(s2 => ({ ...s2, code: h.code }))).sort((a, b) => a.seq - b.seq);
  const next = all.find(s2 => !s2.done && !s2.wait && !s2.para);
  const just = all.filter(s2 => s2.done).sort((a, b) => (b.last ?? b.at ?? 0) - (a.last ?? a.at ?? 0))[0];
  const course = d.ld.filter(e => e.kind === 'wave' && !e.closed).reduce((n, e) => n + e.rows.filter(x => x.state === 'course').length, 0);
  const web = `zavod.php?z=${encodeURIComponent(r.slug)}${lang.value === 'en' ? '&lang=en' : ''}`;
  const P = (id: string) => d.people[id];
  return <>
    <div class="livestrip" id="cal-live"><span class="live-dot">{t('f.live_now')}</span><span class="grow"><span><b>{raceName(r)}</b></span>
      {next && <span>{next.code} · {next.grp_name} · {next.name}{next.time ? ' · ' + t('f.starts', { t: next.time }) : ''}</span>}
      {course > 0 && <span>Long distance · {t('f.on_course', { n: course })}</span>}</span>
      <a class="btn small" href={`${web}&tab=${next || !d.ld.length ? 'heats' : 'ld'}`}>{t('f.follow')} →</a></div>
    {just && <div class="pcard livejust" id="cal-just"><h3 class="row" style={{ margin: '0 0 4px' }}><span class="grow">{t('f.just')}</span>{just.time && <span class="muted small">{just.time}</span>}</h3>
      <div class="small muted">{just.code} · {just.grp_name} · {just.name}</div>
      <table class="table res"><tbody>{[...just.rows].sort((a, b) => (a.status ? 1 : 0) - (b.status ? 1 : 0) || (a.place ?? 99) - (b.place ?? 99)).slice(0, 5).map(x => <tr>
        <td class="num"><b>{x.status || x.place + '.'}</b></td><td class="num">{P(x.id)?.bib ?? ''}</td><td><b>{P(x.id)?.name ?? t('f.hidden_name')}</b>{P(x.id)?.name && P(x.id)?.club && <div class="small muted">{P(x.id)?.club}</div>}</td></tr>)}</tbody></table>
      <a class="small" href={`${web}&tab=res`}>{t('f.all_res')} →</a></div>}
  </>;
}

function Races({ d }: { d: Cal }) {
  const today = new Date().toISOString().slice(0, 10);
  const [when, setWhen] = useState(params.get('when') || 'up');
  const [year, setYear] = useState(params.get('season') || '');
  const [ser, setSer] = useState(params.get('s') || '');
  const [cn, setCn] = useState(params.get('cn') || '');
  const [disc, setDisc] = useState<string[]>([]);
  const [q, setQ2] = useState('');
  const [sub, setSub] = useState(false);
  const [det, setDet] = useState<CRace | null>(null);
  const [flash, setFlash] = useState<string[]>([]);
  const years = [...new Set(d.races.map(r => r.date_from.slice(0, 4)))].sort().reverse();
  const cns = [...new Set(d.races.map(r => r.country).filter(Boolean))].sort();
  // filtry kromě času (pro malý kalendář)
  const base = d.races.filter(r => {
    if (year && !r.date_from.startsWith(year) && !r.date_to.startsWith(year)) return false;
    if (ser && !r.cups.some(c => c.slug === ser)) return false;
    if (cn && r.country !== cn) return false;
    if (disc.length && !disc.some(x => r.discs.includes(x))) return false;
    if (q && !matches(q, { text: [r.name, r.name_en, r.place, r.country, r.desc] })) return false;
    return true;
  });
  const list = base.filter(r => when === 'up' ? r.date_to >= today : when === 'past' ? r.date_to < today : true);
  list.sort((a, b) => b.date_from.localeCompare(a.date_from) || b.date_to.localeCompare(a.date_to));   // 2.9.61: od nejnovějších k nejstarším (i nadcházející)
  const href = (r: CRace) => r.external ? (r.results ? `zavod.php?z=${encodeURIComponent(r.slug)}` : r.web || '') : r.status === 'prep' ? (r.web || '') : `zavod.php?z=${encodeURIComponent(r.slug)}`;
  const onDay = (iso: string) => {
    const rs = base.filter(r => r.date_from <= iso && iso <= r.date_to); if (!rs.length) return;
    const shown = when === 'up' ? rs[0].date_to >= today : when === 'past' ? rs[0].date_to < today : true;
    if (!shown) setWhen('all');
    setFlash(rs.map(r => r.slug));
    setTimeout(() => document.getElementById('rc-' + rs[0].slug)?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 60);
    setTimeout(() => setFlash([]), 2500);
  };
  const anyF = year || ser || cn || q || disc.length;
  const pastN = when === 'up' ? base.filter(r => r.date_to < today).length : 0;
  let last = '';
  return (
    <div class="stack">
      <CalLive races={d.races} today={today} />
      <div class="calwrap"><div class="calcol stack">
      <div class="fbar pcard">
        <div class="chips">{[['up', 'f.up'], ['past', 'f.past'], ['all', 'f.all']].map(([k, l]) => <button type="button" class={'chip' + (when === k ? ' on' : '')} data-when={k} onClick={() => { setWhen(k); setQ('when', k === 'up' ? '' : k); }}>{t(l)}</button>)}</div>
        <select class="langsw" aria-label={t('f.season')} value={year} onInput={e => { const v = (e.target as HTMLSelectElement).value; setYear(v); setQ('season', v); }}><option value="">{t('f.season')}: {t('f.any')}</option>{years.map(y => <option value={y}>{y}</option>)}</select>
        {d.series.length > 0 && <select class="langsw" aria-label={t('f.serie')} value={ser} onInput={e => { const v = (e.target as HTMLSelectElement).value; setSer(v); setQ('s', v); }}><option value="">{t('f.serie')}: {t('f.any')}</option>{d.series.map(s2 => <option value={s2.slug}>{s2.name} {s2.year}</option>)}</select>}
        {cns.length > 1 && <select class="langsw" id="cal-cn" aria-label={t('f.country')} value={cn} onInput={e => { const v = (e.target as HTMLSelectElement).value; setCn(v); setQ('cn', v); }}><option value="">{t('f.country')}: {t('f.any')}</option>{cns.map(c => <option value={c}>{c}</option>)}</select>}
        <input type="search" class="search" placeholder={t('f.search')} value={q} onInput={e => setQ2((e.target as HTMLInputElement).value)} />
        <div class="row grow">
          <div class="chips" id="cal-disc"><button type="button" class={'chip' + (disc.length ? '' : ' on')} onClick={() => setDisc([])}>{t('f.all_d')}</button>
            {Object.keys(DISC).map(x => <button type="button" class={'chip' + (disc.includes(x) ? ' on' : '')} title={DISC[x]} data-d={x} onClick={() => setDisc(disc.includes(x) ? disc.filter(y => y !== x) : [...disc, x])}>{x}</button>)}</div>
          <span class="grow" /><span class="muted small">{t('f.n', { n: list.length })}</span>
          <button type="button" class="btn small" id="cal-sub" onClick={() => setSub(true)}>{t('f.ics')}</button></div>
      </div>
      {!list.length && <p class="muted pcard">{when === 'up' ? t('f.no_up') : t('f.none')}
        {pastN > 0 && <> <a href="#" onClick={e => { e.preventDefault(); setWhen('past'); }}>{t('f.show_past', { n: pastN })}</a></>}
        {anyF && <> <a href="#" id="cal-reset" onClick={e => { e.preventDefault(); setYear(''); setSer(''); setCn(''); setQ2(''); setDisc([]); }}>{t('f.reset')}</a></>}</p>}
      <ul class="races">{list.map(r => {
        const live = r.date_from <= today && r.date_to >= today && !r.external;
        const h = href(r);
        const k = when === 'past' ? r.date_from.slice(0, 4) : r.date_from.slice(0, 7);
        const head = k !== last ? (last = k, <li class="calmh"><h3>{when === 'past' ? `${t('f.season')} ${k}` : `${MONTHS[lang.value][+k.slice(5, 7) - 1]} ${k.slice(0, 4)}`}</h3></li>) : null;
        return (<>{head}
          <li class={'raceitem' + (live ? ' live' : '') + (flash.includes(r.slug) ? ' flash' : '')} id={'rc-' + r.slug} data-date={r.date_from}>
            <div class="rdate"><b>{new Date(r.date_from + 'T12:00').getDate()}.</b><span>{new Date(r.date_from + 'T12:00').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { month: 'short', year: 'numeric' })}</span></div>
            <div class="grow">
              <div>{h ? <a href={h} target={h.startsWith('http') ? '_blank' : undefined} rel="noopener"><b>{raceName(r)}</b></a> : <b>{raceName(r)}</b>}
                <span class="muted small"> · {r.place}{r.country !== d.nat && <> <Flag code={r.country} /></>}{r.desc ? ' · ' + r.desc : ''}</span></div>
              <div class="row small">
                <span class="muted">{dateRange(r.date_from, r.date_to)}</span>
                {r.discs.map(x => <span class="tag">{x}</span>)}
                {r.cups.map(c => <span class={'tag cup' + (c.main ? ' main' : '')}>🏆 {c.short} {c.fq ? (c.est ? t('f.est') + ' ' : t('f.upto', { v: '' })) : ''}{fmtN(c.pts)}{c.final ? ' ' + t('f.final') : ''}</span>)}
                {r.external && <span class="tag">{t('f.ext')}</span>}
                {live && <span class="rflag live">{t('f.live')}</span>}
                {r.reg?.open && <span class="rflag">{r.reg.until ? t('f.reg_until', { d: dateRange(r.reg.until.slice(0, 10), null) }) : t('f.reg')}</span>}
              </div>
              {(() => { const fc = r.cups.find(c => c.fq && c.fqt.length); return fc ? <FqLine c={fc} /> : null; })()}
            </div>
            <div class="row small">
              {r.reg?.open && <a class="btn primary" href={`zavod.php?z=${encodeURIComponent(r.slug)}&tab=reg`}>{t('f.reg')}</a>}
              {r.results && <a class="btn" href={`zavod.php?z=${encodeURIComponent(r.slug)}${r.external ? '' : '&tab=res'}`}>{t('f.res')}</a>}
              {r.web && <a href={r.web} target="_blank" rel="noopener">{t('f.web')}</a>}
              <button type="button" class="btn small" title={t('f.detail')} data-det={r.slug} onClick={() => setDet(r)}>📅</button>
            </div>
          </li></>);
      })}</ul>
      </div><MiniCal races={base} today={today} onDay={onDay} /></div>
      {sub && <Subscribe onClose={() => setSub(false)} />}
      {det && <RaceDetail r={det} href={href(det)} onClose={() => setDet(null)} />}
    </div>
  );
}

type SeriesD = Ret<'publicSeries'>;
type Tb = NonNullable<SeriesD['cup']>['tables'][number];

/** 2.9.41: pořadí seriálu – jedna tabulka, kategorie (i podkategorie) přepínačem jako v rankingu; skupina a Celkově / disciplína zůstávají. */
function Tables({ tables, races, subs }: { tables: Tb[]; races: { id: string; name: string }[]; subs: string[] }) {
  const pools = [...new Set(tables.map(x => x.pool))];
  const [pool, setPool] = useState(pools[0] ?? 'SUP');
  const [disc, setDisc] = useState('');
  const [cls, setCls] = useState('');
  const [open, setOpen] = useState('');
  const names = useMemo(() => Object.fromEntries(races.map(r => [r.id, r.name])), [races]);
  const discs = [...new Set(tables.filter(x => x.pool === pool && x.disc !== '').map(x => x.disc))];
  const list = tables.filter(x => x.pool === pool && x.disc === disc);
  const tb = list.find(x => x.cls === cls) ?? list.find(x => x.rows.length) ?? list[0];
  return (
    <div class="stack">
      <div class="chips">{pools.length > 1 && pools.map(p => <button type="button" class={'chip' + (p === pool ? ' on' : '')} onClick={() => { setPool(p); setDisc(''); setOpen(''); }}>{p}</button>)}
        <button type="button" class={'chip' + (disc === '' ? ' on' : '')} onClick={() => { setDisc(''); setOpen(''); }}>{t('f.overall')}</button>
        {discs.map(d => <button type="button" class={'chip' + (d === disc ? ' on' : '')} onClick={() => { setDisc(d); setOpen(''); }}>{DISC[d] ?? d}</button>)}</div>
      {list.length > 1 && <div class="chips" id="ser-cls">{list.map(x => <button type="button" class={'chip' + (tb && x.cls === tb.cls ? ' on' : '') + (subs.includes(x.cls) ? ' segsub' : '')}
        onClick={() => { setCls(x.cls); setOpen(''); }}>{x.cls} <small class="muted">{x.rows.length}</small></button>)}</div>}
      {tb && (
        <section class="grp" id="ser-table">
          <h3 class="row"><span class="grow">{tb.cls}</span><span class="muted small">{t('f.best', { n: tb.n })}</span></h3>
          {!tb.rows.length ? <p class="muted small">{t('f.nobody')}</p> :
          <table class="table res"><tbody>{tb.rows.map((r, i) => { const k = tb.cls + i; return (<>
            <tr onClick={() => setOpen(open === k ? '' : k)} class="click"><td class="num">{r.rank}.</td>
              <td><b>{r.prof ? <a href={profUrl(r.prof)} class="plink" onClick={e => e.stopPropagation()}>{r.name}</a> : r.name ?? t('f.hidden_name')}</b>{r.club && <span class="muted small"> · {r.club}</span>}{r.nat && r.nat !== homeNat.value && <> <Flag code={r.nat} /></>}</td>
              <td class="num"><b>{fmtN(r.sum)}</b></td>
              <td class="hide-s"><span class="reslist">{r.res.map(x => <span class={x.c ? 'c' : 'x'}>{x.v}</span>)}</span></td></tr>
            {open === k && <tr><td /><td colSpan={3}><ul class="plain small">{r.res.map(x => <li class={x.c ? '' : 'struck'}>{names[x.r] ?? '?'} · {DISC[x.d] ?? x.d} · {x.pl}. → <b>{x.v}</b></li>)}</ul></td></tr>}
          </>); })}</tbody></table>}
        </section>)}
    </div>
  );
}

function Series() {
  const [slug, setSlug] = useState(params.get('serial') || '');
  const [d, setD] = useState<SeriesD | null>(null);
  useEffect(() => { call('publicSeries', { slug }).then(setD).catch(() => setD({ list: [], cup: null })); }, [slug]);
  if (!d) return <p class="muted">…</p>;
  if (!d.cup) return <p class="muted">{t('f.no_series')}</p>;
  const c = d.cup;
  return (
    <div class="stack">
      <select class="langsw" aria-label={t('f.serie')} value={c.series.slug} onInput={e => { const v = (e.target as HTMLSelectElement).value; setSlug(v); setQ('serial', v); }}>
        {d.list.map(s => <option value={s.slug}>{s.name} {s.year}</option>)}</select>
      <h2 style={{ margin: 0 }}>{c.series.name} {c.series.year}</h2>
      <details class="grp"><summary><b>{t('f.races_of')}</b> ({c.races.length})</summary>
        <ul class="plain">{c.races.map(r => <li class="line"><span class="small muted nowrap">{dateRange(r.date_from, r.date_to)}</span>
          <span class="grow">{r.external ? (r.imported ? <a href={`zavod.php?z=${encodeURIComponent(r.slug)}`}>{r.name}</a> : r.name) : <a href={`zavod.php?z=${encodeURIComponent(r.slug)}`}>{r.name}</a>}
            {r.final && <span class="tag">{t('f.final')}</span>}</span>
          <span class="small">{r.fq ? (r.fq.est ? t('f.est') + ' ' : '') + fmtN(r.fq.open) : fmtN(r.open)}</span></li>)}</ul></details>
      <Tables tables={c.tables} races={c.races} subs={c.subs} />
    </div>
  );
}

function Ranking() {
  const [date, setDate] = useState(params.get('date') || '');
  const [nat, setNat] = useState(params.get('nat') || '');
  const [d, setD] = useState<Ret<'publicRanking'> | null>(null);
  const [tb, setTb] = useState('');
  const [open, setOpen] = useState(-1);
  useEffect(() => { call('publicRanking', { date, nat }).then(setD).catch(() => {}); }, [date, nat]);
  if (!d) return <p class="muted">…</p>;
  const cur = d.tables.find(x => x.name === tb) ?? d.tables.find(x => x.rows.length) ?? d.tables[0];
  const names = Object.fromEntries(d.races.map(r => [r.id, r.name]));
  const discs = cur?.name.startsWith('Prone') ? ['PL', 'PT', 'PS'] : ['L', 'T', 'S'];
  return (
    <div class="stack">
      <div class="fbar">
        <label class="small">{t('f.date')} <input type="date" class="langsw" value={date} max={d.today} onInput={e => { const v = (e.target as HTMLInputElement).value; setDate(v); setQ('date', v); }} /></label>
        {date && <button type="button" class="chip" onClick={() => { setDate(''); setQ('date', ''); }}>{t('f.today')}</button>}
        <select class="langsw" aria-label={t('f.nat')} value={nat} onInput={e => { const v = (e.target as HTMLSelectElement).value; setNat(v); setQ('nat', v); }}>
          <option value="">{t('f.nat')}: {t('f.any')}</option>{d.nats.map(n => <option value={n.nat}>{n.nat} ({n.n})</option>)}</select>
      </div>
      <p class="muted small" style={{ margin: 0 }}>{t('f.period', { f: dateRange(d.from, null), t: dateRange(d.ref, null), b: d.best || '∞' })}</p>
      <div class="chips">{d.tables.map(x => <button type="button" class={'chip' + (cur && x.name === cur.name ? ' on' : '')} onClick={() => { setTb(x.name); setOpen(-1); }}>{x.name}</button>)}</div>
      {cur && <section class="grp"><table class="table res"><tbody>{cur.rows.map((r, i) => (<>
        <tr class="click" onClick={() => setOpen(open === i ? -1 : i)}>{d.nat && <td class="num">{r.nrank}.</td>}<td class="num">{r.rank}.</td>
          <td><b>{r.prof ? <a href={profUrl(r.prof)} class="plink" onClick={e => e.stopPropagation()}>{r.name}</a> : r.name ?? t('f.hidden_name')}</b>{r.club && <span class="muted small"> · {r.club}</span>}{r.nat && <> <Flag code={r.nat} /></>}</td>
          <td class="num"><b>{r.pts ? fmtN(r.pts) : ''}</b>{r.base === true && <span class="muted small">{t('f.base')}</span>}</td>
          {discs.map(x => <td class="num hide-s small muted">{r.d[x] ?? ''}</td>)}</tr>
        {open === i && <tr><td /><td colSpan={5}><ul class="plain small">{r.res.map(x => <li class={x.c ? '' : 'struck'}>{names[x.r] ?? '?'} · {DISC[x.d] ?? x.d} · {x.pl}. → <b>{x.v}</b>{!x.c && ' (' + t('f.not_counted') + ')'}</li>)}</ul></td></tr>}
      </>))}</tbody></table></section>}
    </div>
  );
}

export function FedHome() {
  const [d, setD] = useState<Cal | null>(null);
  const [tab, setTab] = useState(params.get('serial') ? 'series' : params.get('ranking') ? 'ranking' : params.get('zavodnici') ? 'people' : 'races');
  useEffect(() => { call('publicCalendar').then(setD).catch(() => {}); }, []);
  if (!d) return <div class="wrap"><p class="muted">…</p></div>;
  const tabs: [string, string][] = [['races', t('f.races')], ...(d.series.length ? [['series', t('f.series')] as [string, string]] : []), ...(d.ranking ? [['ranking', t('f.ranking')] as [string, string]] : []), ['people', t('pf.all')]];
  return (
    <>
    <PubTop org={d.org || t('f.races')}>
      <nav class="ptabs" role="tablist">{tabs.map(([k, l]) => <button type="button" role="tab" aria-selected={k === tab} class={k === tab ? 'on' : ''} onClick={() => { setTab(k); setQ('serial', ''); setQ('ranking', k === 'ranking' ? '1' : ''); setQ('zavodnici', k === 'people' ? '1' : ''); }} data-tab={k}>{l}</button>)}</nav>
    </PubTop>
    <div class="wrap">
      <main style={{ marginTop: '12px' }}>{tab === 'races' ? <Races d={d} /> : tab === 'series' ? <Series /> : tab === 'people' ? <People /> : <Ranking />}</main>
      <footer class="muted small pfoot"><a href="administrace" id="p-admin">{t('f.admin')}</a></footer>
    </div>
    </>
  );
}

export function ExtResults({ slug }: { slug: string }) {
  const [d, setD] = useState<Ret<'publicExt'> | null>(null);
  const [err, setErr] = useState(false);
  const [disc, setDisc] = useState(params.get('d') || '');
  useEffect(() => { call('publicExt', { slug }).then(setD).catch(() => setErr(true)); }, [slug]);
  if (err) return <div class="wrap"><p>Not found.</p><a href="./">{t('f.races')}</a></div>;
  if (!d) return <div class="wrap"><p class="muted">…</p></div>;
  const cur = d.discs.find(x => x.disc === disc) ?? d.discs[0];
  return (
    <>
    <PubTop />
    <div class="wrap">
      <header class="phead"><div class="grow"><h1>{d.race.name}</h1>
        <div class="muted small">{dateRange(d.race.date_from, d.race.date_to)} · {d.race.place} <Flag code={d.race.country} /> {d.race.web && <a href={d.race.web} target="_blank" rel="noopener">{t('f.web')}</a>}</div>
        <div class="row small">{d.race.cups.map(c => <span class={'tag cup' + (c.main ? ' main' : '')}>🏆 {c.name} {fmtN(c.pts)}{c.final ? ' ' + t('f.final') : ''}</span>)}</div></div>
        </header>
      <div class="chips">{d.discs.map(x => <button type="button" class={'chip' + (cur && x.disc === cur.disc ? ' on' : '')} onClick={() => { setDisc(x.disc); setQ('d', x.disc); }}>{DISC[x.disc] ?? x.disc}</button>)}</div>
      {cur?.groups.map(g => <section class="grp"><h3>{g.group}</h3>
        <table class="table res"><tbody>{g.rows.map(r => <tr><td class="num">{r.place !== null ? r.place + '.' : r.status}</td>
          <td><b>{r.name ?? t('f.hidden_name')}</b>{r.club && <span class="muted small"> · {r.club}</span>}{r.nat && r.nat !== homeNat.value && <> <Flag code={r.nat} /></>}</td>
          <td class="num small">{r.time}</td>{d.race.cups.map((c, i) => <td class="num small" title={c.name}>{r.pts[i] ? r.pts[i] : ''}</td>)}</tr>)}</tbody></table></section>)}
      <p class="small"><a href="./">← {t('f.races')}</a></p>
    </div>
    </>
  );
}
