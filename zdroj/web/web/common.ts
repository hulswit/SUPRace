// Společné pro veřejný web a tabuli: typy dat závodu, formát časů, texty, načítání s obnovou podle revize.
import { useEffect, useRef, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';

export type Pub = Ret<'publicRace'>;
export type Person = Pub['people'][string];
export type Group = Pub['results']['events'][number]['groups'][number];
export type Start = Pub['heats'][number]['starts'][number];
export type LdEv = Pub['ld'][number];

addTexts({
  'p.entries': 'Přihlášení', 'p.heats': 'Rozjížďky', 'p.results': 'Výsledky', 'p.ld': 'Long distance živě', 'p.reg': 'Přihlásit se', 'p.search': 'Hledat jméno, číslo, klub',
  'p.overall': 'Celkově', 'p.cup': 'Soutěž klubů', 'p.cup_closed': 'Uzavřená soutěž – body z pořadí závodníků {n}. Nejnižší součet vyhrává.', 'p.cup_open': 'Body z úplného pořadí. Nejnižší součet vyhrává.', 'p.final': 'KONEČNÉ', 'p.prov': 'PRŮBĚŽNÉ', 'p.nobody': 'Zatím nikdo.', 'p.none': 'Zatím nic k zobrazení.', 'p.not_found': 'Závod nebyl nalezen.',
  'p.next': 'Na řadě', 'p.water': 'Na vodě', 'p.wait': 'Čeká na potvrzení', 'p.wait_t': 'Neoficiální dojezd – výsledek ještě musí potvrdit pořadatel.', 'p.hold_close': 'těsný dojezd', 'p.hold_protest': 'protest', 'p.hold_other': 'kontrola',
  'p.lane_n': 'D{n}', 'p.lane_t': 'Startovní dráha {n}', 'p.prov_t': 'Neoficiální pořadí – čeká na potvrzení', 'p.cap_lanes': 'Startovní dráhy', 'p.cap_prov': 'Neoficiální dojezd', 'p.cap_done': 'Pořadí v cíli', 'p.done': 'Dojeto', 'p.planned': 'Další kola (podle výsledků)', 'p.rank': 'Poř.', 'p.bib': 'Č.', 'p.name': 'Jméno', 'p.club': 'Klub',
  'p.result': 'Výsledek', 'p.gap': 'Ztráta', 'p.cat': 'Kategorie', 'p.events': 'Disciplíny', 'p.count': '{n} závodníků', 'p.wave': '{n}. vlna', 'p.wave_wait': 'čeká na start',
  'p.on_course': 'na trati {n}', 'p.state_wait': 'na startu', 'p.state_course': 'na trati', 'p.state_done': 'v cíli', 'p.pen': '+{s} s penalizace', 'p.follow': 'Sledovat',
  'p.unfollow': 'Přestat sledovat', 'p.following': 'Sledujete', 'p.updated': 'Aktualizováno {t}', 'p.offline': 'Bez spojení – zobrazují se poslední data.', 'p.races': 'Závody',
  'p.upcoming': 'Nadcházející', 'p.past': 'Proběhlé', 'p.ics': 'Přidat do kalendáře', 'p.th_auto': 'Motiv: podle systému', 'p.th_light': 'Motiv: světlý', 'p.th_dark': 'Motiv: tmavý', 'p.ics_all': 'Kalendář závodů (odběr)', 'p.ext': 'Web závodu', 'p.print': 'Tisk',
  'p.print_res': 'Výsledky', 'p.print_start': 'Startovní listiny', 'p.print_medals': 'Medailisté', 'p.medals': 'Medailisté', 'p.heat_place': 'Místo', 'p.lane': 'Poz.',
  'p.time': 'Čas', 'p.board': 'Tabule', 'p.printed': 'Vytištěno {t}', 'p.sub': 'Podkategorie', 'p.nat': 'Stát', 'p.discs': 'Disciplíny', 'p.team': 'Tým', 'p.st_RUN': 'na trati', 'p.st_WAIT': 'čeká',
  'p.ll': 'LL', 'p.video': 'Video z cíle', 'p.latest': 'Právě dojeto', 'p.last_fin': 'Poslední v cíli', 'p.start_at': 'start {t}', 'p.prone': 'vleže',
}, {
  'p.entries': 'Entries', 'p.heats': 'Heats', 'p.results': 'Results', 'p.ld': 'Long distance live', 'p.reg': 'Enter', 'p.search': 'Search name, bib, club',
  'p.overall': 'Overall', 'p.cup': 'Club cup', 'p.cup_closed': 'Closed cup – points from the ranking of {n} competitors. Lowest total wins.', 'p.cup_open': 'Points from the full ranking. Lowest total wins.', 'p.final': 'FINAL', 'p.prov': 'PROVISIONAL', 'p.nobody': 'Nobody yet.', 'p.none': 'Nothing to show yet.', 'p.not_found': 'Race not found.',
  'p.next': 'Up next', 'p.water': 'On the water', 'p.wait': 'Awaiting confirmation', 'p.wait_t': 'Unofficial finish – the organiser still has to confirm the result.', 'p.hold_close': 'close finish', 'p.hold_protest': 'protest', 'p.hold_other': 'check',
  'p.lane_n': 'L{n}', 'p.lane_t': 'Start lane {n}', 'p.prov_t': 'Unofficial order – awaiting confirmation', 'p.cap_lanes': 'Start lanes', 'p.cap_prov': 'Unofficial finish', 'p.cap_done': 'Finishing order', 'p.done': 'Finished', 'p.planned': 'Next rounds (by results)', 'p.rank': 'Pos.', 'p.bib': 'No.', 'p.name': 'Name', 'p.club': 'Club',
  'p.result': 'Result', 'p.gap': 'Gap', 'p.cat': 'Category', 'p.events': 'Events', 'p.count': '{n} competitors', 'p.wave': 'wave {n}', 'p.wave_wait': 'waiting for start',
  'p.on_course': '{n} on course', 'p.state_wait': 'at start', 'p.state_course': 'on course', 'p.state_done': 'finished', 'p.pen': '+{s} s penalty', 'p.follow': 'Follow',
  'p.unfollow': 'Unfollow', 'p.following': 'Following', 'p.updated': 'Updated {t}', 'p.offline': 'No connection – showing the latest data.', 'p.races': 'Races',
  'p.upcoming': 'Upcoming', 'p.past': 'Past', 'p.ics': 'Add to calendar', 'p.th_auto': 'Theme: system', 'p.th_light': 'Theme: light', 'p.th_dark': 'Theme: dark', 'p.ics_all': 'Race calendar (subscribe)', 'p.ext': 'Race website', 'p.print': 'Print',
  'p.print_res': 'Results', 'p.print_start': 'Start lists', 'p.print_medals': 'Medallists', 'p.medals': 'Medallists', 'p.heat_place': 'Place', 'p.lane': 'Pos.',
  'p.time': 'Time', 'p.board': 'Board', 'p.printed': 'Printed {t}', 'p.sub': 'Subcategory', 'p.nat': 'Country', 'p.discs': 'Events', 'p.team': 'Team', 'p.st_RUN': 'on course', 'p.st_WAIT': 'waiting',
  'p.ll': 'LL', 'p.video': 'Finish video', 'p.latest': 'Just finished', 'p.last_fin': 'Latest finishers', 'p.start_at': 'start {t}', 'p.prone': 'prone',
});

export const params = new URLSearchParams(location.search);
export const boot = JSON.parse(document.getElementById('boot')?.textContent || '{}') as { slug?: string; ext?: boolean; p?: string; acct?: boolean; clubk?: string; clip?: import('./clip').ClipBoot };

/** Čas v ms → h:mm:ss / m:ss (stejně jako Ld::fmt). */
export function fmt(ms: number | null, tenths = false): string {
  if (ms === null) return '';
  const neg = ms < 0; ms = Math.abs(ms);
  const s = Math.floor(ms / 1000), h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
  const tail = tenths ? '.' + Math.floor((ms % 1000) / 100) : '';
  return (neg ? '-' : '') + (h ? `${h}:${String(m).padStart(2, '0')}` : String(m)) + ':' + String(sec).padStart(2, '0') + tail;
}
export const clock = (ms: number | null) => ms === null ? '' : new Date(ms).toLocaleTimeString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { hour: '2-digit', minute: '2-digit' });
export const fmtDate = (d: string | null) => d ? new Date(d + 'T12:00').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { day: 'numeric', month: 'numeric', year: 'numeric' }) : '';
export const dateRange = (a: string, b: string | null) => b && b !== a ? `${fmtDate(a)} – ${fmtDate(b)}` : fmtDate(a);
export const raceName = (r: { name: string; name_en: string | null }) => (lang.value === 'en' && r.name_en) || r.name;
/** Jméno pro zobrazení: bez souhlasu se zveřejněním jen startovní číslo. */
export const who = (p: Person | undefined) => p ? (p.name ?? (p.bib !== null ? `#${p.bib}` : '—')) : '—';
export const status = (s: string) => s === 'RUN' || s === 'WAIT' ? t('p.st_' + s) : s;

/** Data závodu: první načtení, pak každých `every` s dotaz na revizi a při změně nové načtení. */
export function useRace(slug: string, every = 20) {
  const [d, setD] = useState<Pub | null>(null);
  const [err, setErr] = useState('');
  const [offline, setOffline] = useState(false);
  const [at, setAt] = useState(0);
  const rev = useRef(-1);
  useEffect(() => {
    let stop = false;
    const load = async () => {
      try {
        const x = await call('publicRace', { slug });
        if (stop) return;
        rev.current = x.rev; setD(x); setErr(''); setOffline(false); setAt(Date.now());
      } catch (e) {
        if (stop) return;
        const code = (e as { code?: string }).code;
        if (code === 'NOT_FOUND') setErr(t('p.not_found')); else setOffline(true);
      }
    };
    void load();
    const id = setInterval(async () => {
      if (document.hidden) return;
      try {
        const p = await call('publicPoll', { slug, rev: rev.current });
        setOffline(false);
        if (p.changed) await load(); else setAt(Date.now());
      } catch { setOffline(true); }
    }, every * 1000);
    const vis = () => { if (!document.hidden) void load(); };
    document.addEventListener('visibilitychange', vis);
    return () => { stop = true; clearInterval(id); document.removeEventListener('visibilitychange', vis); };
  }, [slug, lang.value]);
  return { d, err, offline, at };
}

/** Tikající hodiny (pro živé časy na trati). */
export function useNow(ms = 1000) {
  const [n, setN] = useState(Date.now());
  useEffect(() => { const id = setInterval(() => setN(Date.now()), ms); return () => clearInterval(id); }, [ms]);
  return n;
}

/** Rozjížďky ve vlnách: další (nezačaté) a probíhající podle harmonogramu přes všechny disciplíny jednoho základu. */
export function heatQueue(d: Pub, base?: string) {
  const all = d.heats.filter(h => !base || h.base === base).flatMap(h => h.starts.map(s => ({ ...s, code: h.code, ev: h.name })));
  all.sort((a, b) => a.seq - b.seq);
  return { water: all.filter(s => s.at !== null && !s.done && !s.wait && !s.para), next: all.filter(s => s.at === null && !s.done && !s.wait && !s.para), wait: all.filter(s => s.wait), done: all.filter(s => s.done).sort((a, b) => (b.last ?? b.at ?? 0) - (a.last ?? a.at ?? 0) || b.seq - a.seq) };
}

/** Medailisté: 1.–3. v konečných skupinách a podkategoriích. */
export function medals(d: Pub) {
  const out: { ev: string; group: string; rows: { id: string; rank: number | null; res: string }[] }[] = [];
  const add = (ev: string, groups: Group[]) => groups.forEach(g => {
    if (!g.complete) return;
    const top = g.rows.filter(r => r.rank !== null && r.rank <= 3);
    if (top.length) out.push({ ev, group: g.name, rows: top });
    (g.subs ?? []).forEach(s => { const x = s.rows.filter(r => r.rank !== null && r.rank <= 3); if (x.length) out.push({ ev, group: g.name + ' · ' + s.sub, rows: x }); });
  });
  d.results.events.forEach(e => add(e.name, e.groups));
  if (d.results.overall) add(t('p.overall'), d.results.overall.groups);
  return out;
}

/** Má skupina něco k zobrazení ve výsledcích (pořadí, průběžné umístění nebo výsledek)? */
export const hasRes = (g: Group) => g.rows.some(r => r.rank !== null || r.pos !== null || r.res !== '' || (r.status !== '' && r.status !== 'WAIT'));
/** Má skupina už nějaké pořadí? (záložka Výsledky se ukáže až potom) */
export const hasRank = (g: Group) => g.rows.some(r => r.rank !== null || r.pos !== null);
