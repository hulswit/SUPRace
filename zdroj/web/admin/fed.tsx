import type { ComponentChildren } from 'preact';
import { useEffect, useMemo, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { Flag } from '../shared/flag';
import { addTexts, lang, t } from '../shared/i18n';
import { Badge, Button, Check, Field, fieldErrors, Select, Sheet, TextArea, toast, toastErr, ask } from '../shared/ui';
import { download } from './results';
import { fmtDate, fmtRange, go } from './races';
import { PageHead, Stat, statusBadge } from './shell';
import { Seg } from './kit';
import { RankReqAdmin } from './rankreq';

/**
 * Federace (2.6.0): rozcestník s úkoly, kalendář, seriály, ranking, bodovací systémy; závody mimo aplikaci (údaje, import výsledků).
 * Pravidla výpočtu jsou převzatá z 0.21 beze změny.
 */
addTexts({
  'nav.fed': 'Federace', 'fd.home': 'Přehled', 'fd.cal': 'Kalendář', 'fd.series': 'Seriály', 'fd.ranking': 'Ranking', 'fd.points': 'Bodovací systémy',
  'fd.season': 'Sezóna {y}', 'fd.races': 'závodů', 'fd.past': 'proběhlo {n}', 'fd.entries': 'přihlášek', 'fd.persons': 'osob v evidenci', 'fd.members': 'členů', 'fd.nseries': 'seriálů',
  'fd.now': 'Probíhá', 'fd.next': 'Nejbližší závod', 'fd.tasks': 'Ke schválení', 'fd.no_tasks': 'Nic nečeká.', 'fd.open': 'otevřít →', 'fd.cup_top': '{n} – průběžné pořadí ({t})',
  'fd.done_of': 'proběhlo {d} z {n} závodů', 'fd.year': 'Rok', 'fd.collisions': 'Kolize termínů', 'fd.no_coll': 'Žádné kolize.', 'fd.org': 'Pořadatelé', 'fd.count': 'Přihl.',
  'fd.print': 'Tisk', 'fd.public': 'Veřejně ↗', 'fd.no_org': 'bez pořadatele', 'fd.ext': 'mimo aplikaci', 'fd.hidden': 'skrytý', 'fd.results': 'výsledky',
  'fd.new_series': '+ Nový seriál', 'fd.s_name': 'Název', 'fd.s_year': 'Rok seriálu (věk pro podkategorie)', 'fd.s_status': 'Stav', 'fd.s_short': 'Zkratka (štítky, např. ČP)',
  'fd.s_main': 'Hlavní seriál roku', 'fd.s_ps': 'Bodovací systém', 'fd.s_disc': 'V disciplíně nejlepších', 'fd.s_all': 'Celkově nejlepších', 'fd.s_min': 'Boduje se od startujících',
  'fd.s_para': 'Para seriál (boduje jen ParaSup z para závodů)', 'fd.s_open': 'Výchozí body vítěze Open + Děti', 'fd.s_sport': 'Výchozí body vítěze Sport',
  'fd.st.active': 'aktivní', 'fd.st.archive': 'archiv', 'fd.st.hidden': 'skrytý', 'fd.fq': 'Body podle kvality startovního pole', 'fd.fq_top': 'Počet nejlepších závodníků',
  'fd.fq_exp': 'Strmost p', 'fd.fq_exp_hint': '1 = lineárně; vyšší = slabší pole dostane méně bodů (např. 1,5 nebo 2).', 'fd.fq_curve': 'Náhled křivky',
  'fd.fq_hint1': ', nejvýš strop.', 'fd.fq_hint2': 'ΣR = rankingové body {n} nejlepších přihlášených v rankingu zmrazeném k datu závodu, R_ref = součet Top {n} téže kategorie rankingu. Použije se u závodů, kde zvolíte „Podle kvality pole“.',
  'fd.fq_warn': 'Změna parametrů přepočítá i závody, které už proběhly.', 'fd.fq_base': 'základ', 'fd.fq_bonus': 'bonus', 'fd.fq_cap': 'strop', 'fd.fq.open': 'Open, Prone', 'fd.fq.kids': 'Děti', 'fd.fq.sport': 'Sport',
  'fd.edit': 'Upravit', 'fd.recalc': '⟳ Přepočítat', 'fd.export': 'Export', 'fd.delete': 'Smazat', 'fd.del_series': 'Smazat seriál', 'fd.confirm_name': 'Pro smazání opište název',
  'fd.s_races': 'Závody seriálu', 'fd.add_race': 'Zařadit závod', 'fd.pick': '— vyberte —', 'fd.add': 'Zařadit', 'fd.pts': 'Body', 'fd.final': 'finále', 'fd.remove': 'Vyřadit',
  'fd.open_pts': 'Open + Děti', 'fd.sport_pts': 'Sport', 'fd.mode': 'Body vítěze', 'fd.mode.fixed': 'pevně', 'fd.mode.field': 'podle kvality pole', 'fd.is_final': 'Finále seriálu (rozhoduje při shodě)',
  'fd.st': 'Stav', 'fd.n_res': 'bodovaných výsledků', 'fd.also': 'také v', 'fd.para_conflict': 'není para závod – nezapočítá se', 'fd.order': 'Pořadí', 'fd.all': 'Celkově', 'fd.best': '{n} nejlepších', 'fd.no_rows': 'Zatím nikdo.',
  'fd.dupes': 'Možná stejní závodníci', 'fd.link': 'Spojit', 'fd.linked': 'Spojeno.', 'fd.merged': 'Osoby sloučeny.', 'fd.rank': 'Poř.', 'fd.name': 'Jméno', 'fd.club': 'Klub', 'fd.sum': 'Body',
  'fd.detail': 'Výsledky', 'fd.recalc_at': 'přepočteno {t}', 'fd.est': 'odhad', 'fd.upto': 'až {v}', 'fd.no_tables': 'Seriál zatím nemá bodované výsledky.',
  'fd.r_date': 'K datu', 'fd.r_today': 'Dnes', 'fd.r_nat': 'Stát', 'fd.r_all': 'všechny', 'fd.r_settings': '⚙ Nastavení', 'fd.r_weeks': 'Období (týdny)', 'fd.r_best': 'Nejlepších výsledků (0 = všechny)',
  'fd.r_period': 'Období {f} – {t} · {w} týdnů · {b} nejlepších', 'fd.r_races': 'Závody v rankingu ({n})', 'fd.r_only_in': 'jen v období', 'fd.r_only_on': 'jen zařazené',
  'fd.r_on': 'V rankingu', 'fd.r_value': 'Hodnota', 'fd.r_from_series': 'Hodnota podle seriálu', 'fd.r_own': 'vlastní', 'fd.r_add_series': 'Zařadit celý seriál', 'fd.r_rm_series': 'Vyřadit seriál',
  'fd.r_requests': 'Žádosti závodníků (převzaté z 0.21; formulář přijde s účty závodníků)', 'fd.r_base': 'počáteční ranking {n}', 'fd.r_struck': 'nezapočteno',
  'fd.r_fq': 'Body vítěze podle kvality startovního pole (závody rankingu bez seriálu)', 'fd.saved': 'Uloženo.', 'fd.save': 'Uložit', 'fd.cancel': 'Zrušit',
  'fd.p_new': '+ Nový systém', 'fd.p_tpl': 'Šablona .xlsx', 'fd.p_default': '★ výchozí', 'fd.p_make_default': 'Nastavit jako výchozí', 'fd.p_dup': 'Duplikovat', 'fd.p_locked': 'zamčený', 'fd.p_used': 'Používá: {s}',
  'fd.p_unused': 'Nepoužívá ho žádný seriál.', 'fd.p_row': 'Řada bodů (body nebo procenta; vložte čísla nebo buňky Místo / Body z Excelu)', 'fd.p_file': 'nebo nahrajte .xlsx / .csv',
  'fd.p_tail': 'Za koncem řady', 'fd.p_tail.zero': '0 bodů', 'fd.p_tail.last': 'body posledního místa', 'fd.p_check': 'Zkontrolovat', 'fd.p_sample': 'Náhled: vítěz {v} →', 'fd.p_descr': 'Popis',
  'fd.p_builtin': 'Vestavěná tabulka ČFSAS (jiná hodnota závodu poměrem z řádku {r}).', 'fd.p_places': '{n} míst',
  'fd.x_new': '+ Závod mimo aplikaci', 'fd.x_title': 'Závod mimo aplikaci', 'fd.x_name': 'Název závodu', 'fd.x_from': 'Datum od', 'fd.x_to': 'Datum do', 'fd.x_place': 'Místo', 'fd.x_country': 'Země (kód, např. AUT)',
  'fd.x_web': 'Web závodu', 'fd.x_desc': 'Popis do kalendáře', 'fd.x_discs': 'Disciplíny', 'fd.x_hidden': 'Skrytý (počítá se, ale není v kalendáři)', 'fd.x_series': 'Seriály',
  'fd.x_add_series': '+ Přidat seriál', 'fd.x_import': 'Import výsledků', 'fd.x_tpl': '⬇ Vzor (.xlsx)', 'fd.x_paste': 'Nebo vložte tabulku z Excelu', 'fd.x_disc_all': 'Disciplína pro celý soubor (když chybí sloupec)',
  'fd.x_preview': 'Náhled', 'fd.x_save': 'Uložit výsledky', 'fd.x_replace': 'Uložení nahradí {n} dosavadních výsledků v disciplínách souboru.', 'fd.x_sum': '{ok} řádků · {err} chyb · {reg} v evidenci · {sim} podobné jméno · {nw} nových',
  'fd.x_f_all': 'Vše', 'fd.x_f_sim': 'Podobné jméno', 'fd.x_f_err': 'Chyby', 'fd.x_f_new': 'Nové osoby', 'fd.x_line': 'Ř.', 'fd.x_group': 'Skupina', 'fd.x_who': 'Napojení',
  'fd.x_st.reg': '✓ v evidenci', 'fd.x_st.known': '✓ osoba', 'fd.x_st.new': 'nová osoba', 'fd.x_st.similar': '⚠ podobné jméno', 'fd.x_new_person': 'nová osoba', 'fd.x_saved': 'Uloženo {n} výsledků ({s} přeskočeno, {p} nových osob).',
  'fd.x_rows': 'Uložené výsledky', 'fd.x_del_disc': 'Smazat {d}', 'fd.x_log': 'Historie importů', 'fd.x_del': 'Smazat závod', 'fd.x_del_hint': 'Smažou se importované výsledky a závod se vyřadí ze seriálů; osoby zůstanou.',
  'fd.x_no_rows': 'Zatím žádné výsledky.', 'fd.x_time': 'Čas', 'fd.x_back': '← Závody', 'fd.x_pub': 'Veřejné výsledky ↗',
  'fd.fqb_none': 'Zatím nikdo přihlášený – platí základ.', 'fd.fqb_cat': 'Kategorie', 'fd.fqb_n': 'Přihl.', 'fd.fqb_sum': 'ΣR top {n}', 'fd.fqb_v': 'Body vítěze',
  'fd.fqb_est': 'Odhad podle aktuálních přihlášek a rankingu k {d}; konečná hodnota se určí v den závodu (ranking zmrazený k datu závodu).', 'fd.fqb_final': 'Ranking zmrazený k {d}.',
  'fd.fqb_click': 'Klepnutím na kategorii zobrazíte pětici, která hodnotu určila.', 'fd.fqb_nobody': 'nikdo z přihlášených nemá body v rankingu', 'fd.fqb_hidden': 'nezveřejněno',
  'fd.fqb_noref': '(bez rankingu)', 'fd.fqb_cap': '(strop)', 'fd.fqb_after': 'Hodnota se spočítá po uložení podle přihlášených a rankingu k datu závodu.',
}, {
  'nav.fed': 'Federation', 'fd.home': 'Overview', 'fd.cal': 'Calendar', 'fd.series': 'Series', 'fd.ranking': 'Ranking', 'fd.points': 'Points systems',
  'fd.season': 'Season {y}', 'fd.races': 'races', 'fd.past': '{n} done', 'fd.entries': 'entries', 'fd.persons': 'persons', 'fd.members': 'members', 'fd.nseries': 'series',
  'fd.now': 'Running', 'fd.next': 'Next race', 'fd.tasks': 'To do', 'fd.no_tasks': 'Nothing waiting.', 'fd.open': 'open →', 'fd.cup_top': '{n} – standings ({t})',
  'fd.done_of': '{d} of {n} races done', 'fd.year': 'Year', 'fd.collisions': 'Date clashes', 'fd.no_coll': 'No clashes.', 'fd.org': 'Organisers', 'fd.count': 'Entries',
  'fd.print': 'Print', 'fd.public': 'Public ↗', 'fd.no_org': 'no organiser', 'fd.ext': 'outside the app', 'fd.hidden': 'hidden', 'fd.results': 'results',
  'fd.new_series': '+ New series', 'fd.s_name': 'Name', 'fd.s_year': 'Series year (age for subcategories)', 'fd.s_status': 'Status', 'fd.s_short': 'Short name (labels)',
  'fd.s_main': 'Main series of the year', 'fd.s_ps': 'Points system', 'fd.s_disc': 'Best results per event', 'fd.s_all': 'Best results overall', 'fd.s_min': 'Scores from starters',
  'fd.s_para': 'Para series (only ParaSup from para races)', 'fd.s_open': 'Default winner points Open + Kids', 'fd.s_sport': 'Default winner points Sport',
  'fd.st.active': 'active', 'fd.st.archive': 'archive', 'fd.st.hidden': 'hidden', 'fd.fq': 'Points by field quality', 'fd.fq_top': 'Number of top competitors',
  'fd.fq_exp': 'Steepness p', 'fd.fq_exp_hint': '1 = linear; higher = a weaker field gets fewer points (e.g. 1.5 or 2).', 'fd.fq_curve': 'Curve preview',
  'fd.fq_hint1': ', capped.', 'fd.fq_hint2': 'ΣR = ranking points of the {n} best entrants in the ranking frozen at the race date, R_ref = sum of the Top {n} of the same ranking category. Used for races set to “By field quality”.',
  'fd.fq_warn': 'Changing the parameters also recalculates races already held.', 'fd.fq_base': 'base', 'fd.fq_bonus': 'bonus', 'fd.fq_cap': 'cap', 'fd.fq.open': 'Open, Prone', 'fd.fq.kids': 'Kids', 'fd.fq.sport': 'Sport',
  'fd.edit': 'Edit', 'fd.recalc': '⟳ Recalculate', 'fd.export': 'Export', 'fd.delete': 'Delete', 'fd.del_series': 'Delete series', 'fd.confirm_name': 'Type the name to delete',
  'fd.s_races': 'Races in the series', 'fd.add_race': 'Add race', 'fd.pick': '— choose —', 'fd.add': 'Add', 'fd.pts': 'Points', 'fd.final': 'final', 'fd.remove': 'Remove',
  'fd.open_pts': 'Open + Kids', 'fd.sport_pts': 'Sport', 'fd.mode': 'Winner points', 'fd.mode.fixed': 'fixed', 'fd.mode.field': 'by field quality', 'fd.is_final': 'Series final (tie-break)',
  'fd.st': 'State', 'fd.n_res': 'scores', 'fd.also': 'also in', 'fd.para_conflict': 'not a para race – does not count', 'fd.order': 'Standings', 'fd.all': 'Overall', 'fd.best': 'best {n}', 'fd.no_rows': 'Nobody yet.',
  'fd.dupes': 'Possibly the same competitors', 'fd.link': 'Link', 'fd.linked': 'Linked.', 'fd.merged': 'Persons merged.', 'fd.rank': 'Pos.', 'fd.name': 'Name', 'fd.club': 'Club', 'fd.sum': 'Points',
  'fd.detail': 'Results', 'fd.recalc_at': 'recalculated {t}', 'fd.est': 'estimate', 'fd.upto': 'up to {v}', 'fd.no_tables': 'No scored results yet.',
  'fd.r_date': 'As of', 'fd.r_today': 'Today', 'fd.r_nat': 'Country', 'fd.r_all': 'all', 'fd.r_settings': '⚙ Settings', 'fd.r_weeks': 'Period (weeks)', 'fd.r_best': 'Best results (0 = all)',
  'fd.r_period': 'Period {f} – {t} · {w} weeks · best {b}', 'fd.r_races': 'Ranking races ({n})', 'fd.r_only_in': 'in period only', 'fd.r_only_on': 'included only',
  'fd.r_on': 'In ranking', 'fd.r_value': 'Value', 'fd.r_from_series': 'Value from series', 'fd.r_own': 'own', 'fd.r_add_series': 'Include whole series', 'fd.r_rm_series': 'Exclude series',
  'fd.r_requests': 'Competitor requests (from 0.21; the form comes with competitor accounts)', 'fd.r_base': 'initial ranking {n}', 'fd.r_struck': 'not counted',
  'fd.r_fq': 'Winner points by field quality (ranking races without a series)', 'fd.saved': 'Saved.', 'fd.save': 'Save', 'fd.cancel': 'Cancel',
  'fd.p_new': '+ New system', 'fd.p_tpl': 'Template .xlsx', 'fd.p_default': '★ default', 'fd.p_make_default': 'Make default', 'fd.p_dup': 'Duplicate', 'fd.p_locked': 'locked', 'fd.p_used': 'Used by: {s}',
  'fd.p_unused': 'Not used by any series.', 'fd.p_row': 'Points row (points or percent; paste numbers or Place / Points cells from Excel)', 'fd.p_file': 'or upload .xlsx / .csv',
  'fd.p_tail': 'Beyond the row', 'fd.p_tail.zero': '0 points', 'fd.p_tail.last': 'points of the last place', 'fd.p_check': 'Check', 'fd.p_sample': 'Preview: winner {v} →', 'fd.p_descr': 'Description',
  'fd.p_builtin': 'Built-in ČFSAS table (other race values pro rata from row {r}).', 'fd.p_places': '{n} places',
  'fd.x_new': '+ Race outside the app', 'fd.x_title': 'Race outside the app', 'fd.x_name': 'Race name', 'fd.x_from': 'Date from', 'fd.x_to': 'Date to', 'fd.x_place': 'Place', 'fd.x_country': 'Country (code, e.g. AUT)',
  'fd.x_web': 'Race website', 'fd.x_desc': 'Calendar description', 'fd.x_discs': 'Events', 'fd.x_hidden': 'Hidden (counts, but not in the calendar)', 'fd.x_series': 'Series',
  'fd.x_add_series': '+ Add series', 'fd.x_import': 'Import results', 'fd.x_tpl': '⬇ Template (.xlsx)', 'fd.x_paste': 'Or paste a table from Excel', 'fd.x_disc_all': 'Event for the whole file (no event column)',
  'fd.x_preview': 'Preview', 'fd.x_save': 'Save results', 'fd.x_replace': 'Saving replaces {n} existing results in the file\'s events.', 'fd.x_sum': '{ok} rows · {err} errors · {reg} known · {sim} similar name · {nw} new',
  'fd.x_f_all': 'All', 'fd.x_f_sim': 'Similar name', 'fd.x_f_err': 'Errors', 'fd.x_f_new': 'New persons', 'fd.x_line': 'Row', 'fd.x_group': 'Group', 'fd.x_who': 'Match',
  'fd.x_st.reg': '✓ known', 'fd.x_st.known': '✓ person', 'fd.x_st.new': 'new person', 'fd.x_st.similar': '⚠ similar name', 'fd.x_new_person': 'new person', 'fd.x_saved': 'Saved {n} results ({s} skipped, {p} new persons).',
  'fd.x_rows': 'Saved results', 'fd.x_del_disc': 'Delete {d}', 'fd.x_log': 'Import history', 'fd.x_del': 'Delete race', 'fd.x_del_hint': 'Imported results are deleted and the race leaves its series; persons stay.',
  'fd.x_no_rows': 'No results yet.', 'fd.x_time': 'Time', 'fd.x_back': '← Races', 'fd.x_pub': 'Public results ↗',
  'fd.fqb_none': 'Nobody entered yet – the base applies.', 'fd.fqb_cat': 'Category', 'fd.fqb_n': 'Entered', 'fd.fqb_sum': 'ΣR top {n}', 'fd.fqb_v': 'Winner points',
  'fd.fqb_est': 'Estimate from current entries and the ranking as of {d}; the final value is set on race day (ranking frozen at the race date).', 'fd.fqb_final': 'Ranking frozen as of {d}.',
  'fd.fqb_click': 'Click a category to see the five competitors that set the value.', 'fd.fqb_nobody': 'none of the entrants has ranking points', 'fd.fqb_hidden': 'not published',
  'fd.fqb_noref': '(no ranking)', 'fd.fqb_cap': '(cap)', 'fd.fqb_after': 'The value is calculated after saving from the entrants and the ranking at the race date.',
});

const DISCS: Record<string, string> = { S: 'Sprint', T: 'Technical race', L: 'Long distance', PS: 'Prone Sprint', PT: 'Prone Technical', PL: 'Prone Long' };
const num = (v: string, d = 0) => { const n = parseInt(v, 10); return Number.isFinite(n) ? n : d; };
const fmtN = (n: number) => n.toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ');
const base = location.pathname.replace(/[^/]*$/, '');

/** Soubor → {name, data base64}. */
export function readFile(f: File): Promise<{ name: string; data: string }> {
  return new Promise((ok, bad) => {
    const r = new FileReader();
    r.onload = () => ok({ name: f.name, data: String(r.result).replace(/^data:[^,]*,/, '') });
    r.onerror = () => bad(r.error);
    r.readAsDataURL(f);
  });
}

export function FedView({ sub, id }: { sub: string; id?: string }) {
  const cur = ['home', 'calendar', 'series', 'ranking', 'points'].includes(sub) ? sub : 'home';
  const title = cur === 'home' ? t('sh.fed') : t('n.' + cur);
  return (
    <div class="stack">
      {!(cur === 'series' && id) && <PageHead title={title} />}
      {cur === 'home' ? <FedHome /> : cur === 'calendar' ? <FedCalendar /> : cur === 'series' ? (id ? <SeriesPage id={id} /> : <SeriesList />)
        : cur === 'ranking' ? <RankingView /> : <PointsView />}
    </div>
  );
}

/* ---------------- rozcestník ---------------- */
function FedHome() {
  const [d, setD] = useState<Ret<'fedHome'> | null>(null);
  const [year, setYear] = useState<number | undefined>(undefined);
  const [open, setOpen] = useState('');
  useEffect(() => { call('fedHome', year ? { year } : {}).then(setD).catch(toastErr); }, [year]);
  if (!d) return null;
  const s = d.stats;
  return (
    <div class="stack" id="fed-home">
      <div class="row"><Select label={t('fd.year')} name="year" value={String(d.year)} onInput={v => setYear(num(v))} options={d.years.map(y => [String(y), t('fd.season', { y })])} /></div>
      <div class="stats">
        <Stat n={s.races} label={t('fd.races')} sub={t('fd.past', { n: s.past })} kind="brand" onClick={() => go('fed/calendar')} />
        <Stat n={fmtN(s.entries)} label={t('fd.entries')} onClick={() => go('races')} />
        <Stat n={fmtN(s.persons)} label={t('fd.persons')} sub={`${fmtN(s.members)} ${t('fd.members')}`} onClick={() => go('persons')} />
        <Stat n={s.series} label={t('fd.nseries')} onClick={() => go('fed/series')} />
      </div>
      {(d.now.length > 0 || d.next) && <div class="card row">
        {d.now.map(r => <span><Badge kind="warn">{t('fd.now')}</Badge> <a href={'#race/' + r.id}>{r.name}</a> {r.place}</span>)}
        {d.next && <span><Badge kind="info">{t('fd.next')}</Badge> <a href={'#race/' + d.next.id}>{d.next.name}</a> {fmtDate(d.next.date_from)} {d.next.place}</span>}
      </div>}
      <div class="fedgrid">
        <section class="card stack">
          <h2>{t('fd.tasks')}</h2>
          {!d.tasks.length && <p class="muted">{t('fd.no_tasks')}</p>}
          {d.tasks.map(k => (
            <div class={'task ' + k.level}>
              <button type="button" class="tasktitle" aria-expanded={open === k.kind} onClick={() => setOpen(open === k.kind ? '' : k.kind)}><b>{k.items.length}</b> {k.title}</button>
              {open === k.kind && <ul class="small">{k.items.slice(0, 50).map(i => <li>{i.text} <a href={'#' + i.link}>{t('fd.open')}</a></li>)}</ul>}
            </div>))}
        </section>
        {d.cup && <section class="card stack">
          <h2><a href={'#fed/series/' + d.cup.id}>{t('fd.cup_top', { n: d.cup.name, t: d.cup.table })}</a></h2>
          <p class="muted small">{t('fd.done_of', { d: d.cup.done, n: d.cup.races })}</p>
          <table class="table"><tbody>{d.cup.rows.map(r => <tr><td>{r.rank}.</td><td>{r.name}<div class="muted small">{r.club}</div></td><td class="num">{fmtN(r.sum)}</td></tr>)}</tbody></table>
        </section>}
      </div>
    </div>
  );
}

/* ---------------- kalendář ---------------- */
function FedCalendar() {
  const [year, setYear] = useState(new Date().getFullYear());
  const [d, setD] = useState<Ret<'fedCalendar'> | null>(null);
  useEffect(() => { call('fedCalendar', { year }).then(setD).catch(toastErr); }, [year]);
  if (!d) return null;
  const months = new Map<string, typeof d.items>();
  d.items.forEach(i => { const m = i.date_from.slice(0, 7); months.set(m, [...(months.get(m) ?? []), i]); });
  return (
    <div class="stack" id="fed-cal">
      <div class="row">
        <Select label={t('fd.year')} name="year" value={String(year)} onInput={v => setYear(num(v))} options={[...new Set([...d.years, year, year + 1])].sort((a, b) => b - a).map(y => [String(y), String(y)])} />
        <span class="grow" /><Button onClick={() => window.print()}>{t('fd.print')}</Button><a class="btn" href={base + 'zavod.php'} target="_blank" rel="noopener">{t('fd.public')}</a>
      </div>
      {d.collisions.length > 0 && <div class="banner warn"><b>{t('fd.collisions')}:</b> {d.collisions.map(([a, b]) => `${a.name} × ${b.name} (${fmtDate(a.date_from)})`).join(' · ')}</div>}
      {[...months.entries()].map(([m, list]) => (
        <section class="card tablewrap">
          <h3 style={{ padding: '10px 12px 0' }}>{new Date(m + '-15').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { month: 'long', year: 'numeric' })}</h3>
          <table class="table"><tbody>{list.map(i => (
            <tr class={'click' + (i.external ? ' ext' : '')} onClick={() => go('race/' + i.id)}>
              <td class="nowrap small">{fmtRange(i.date_from, i.date_to)}</td>
              <td><b>{i.name}</b> <span class="muted small">{i.place}{i.country && <> <Flag code={i.country} /></>}</span>
                <div class="row small">{i.cups.map(c => <Badge kind={c.main ? 'info' : ''}>{c.short} {c.fq ? t('fd.upto', { v: c.pts }) : c.pts}{c.final ? ' ' + t('fd.final') : ''}</Badge>)}
                  {i.external && <Badge>{t('fd.ext')}</Badge>}{i.hidden && <Badge kind="warn">{t('fd.hidden')}</Badge>}</div></td>
              <td class="small">{i.discs.join(' ')}</td>
              <td class="small">{i.external ? '' : (i.organizers ?? []).join(', ') || <span class="warn-text">{t('fd.no_org')}</span>}</td>
              <td class="num small">{i.count || ''}</td>
              <td>{statusBadge(i.status)}</td>
            </tr>))}</tbody></table>
        </section>))}
    </div>
  );
}

/* ---------------- seriály ---------------- */
type SList = Ret<'seriesList'>;
type SItem = SList['series'][number];

function SeriesList() {
  const [d, setD] = useState<SList | null>(null);
  const [edit, setEdit] = useState<SItem | 'new' | null>(null);
  const load = () => call('seriesList').then(setD).catch(toastErr);
  useEffect(() => { load(); }, []);
  if (!d) return null;
  return (
    <div class="stack" id="fed-series">
      <div class="row"><span class="grow" /><Button variant="primary" onClick={() => setEdit('new')} id="series-add">{t('fd.new_series')}</Button></div>
      <div class="card tablewrap"><table class="table"><tbody>{d.series.map(s => (
        <tr class={'click' + (s.status === 'archive' ? ' off' : '')} onClick={() => go('fed/series/' + s.id)}>
          <td><b>{s.name} {s.year}</b> {s.main && <Badge kind="info">{s.short}</Badge>} {s.rules.para && <Badge>para</Badge>}</td>
          <td class="small">{s.races} {t('fd.races')}</td><td><Badge>{t('fd.st.' + s.status)}</Badge></td>
          <td class="small muted">{d.point_systems.find(p => p.id === s.point_system_id)?.name}</td>
        </tr>))}</tbody></table></div>
      {edit && <SeriesSheet list={d} item={edit === 'new' ? null : edit} onClose={() => setEdit(null)} onSaved={id => { setEdit(null); go('fed/series/' + id); }} />}
    </div>
  );
}

/** Náhled křivky Open (jako 0.21 od 0.17.5): body vítěze podle síly pole x = ΣR / R_ref, čárkovaně lineární průběh pro srovnání. */
function FqCurve({ base, bonus, cap, p }: { base: number; bonus: number; cap: number; p: number }) {
  const W = 220, H = 110, L = 34, B = 18, top = Math.max(cap, base + 1);
  const sx = (x: number) => L + x * (W - L - 6), sy = (v: number) => H - B - (v / top) * (H - B - 8);
  const val = (x: number, q: number) => Math.min(cap, base + bonus * Math.pow(x, q));
  const pts = (q: number) => Array.from({ length: 21 }, (_, i) => { const x = i / 20; return `${sx(x).toFixed(1)},${sy(val(x, q)).toFixed(1)}`; }).join(' ');
  const at = (x: number) => fmtN(Math.round(val(x, p)));
  return <div class="fqprev" id="fq-prev">
    <svg viewBox={`0 0 ${W} ${H}`} width={W} height={H} role="img" aria-label={t('fd.fq_curve')}>
      <line x1={L} y1={H - B} x2={W - 6} y2={H - B} class="ax" /><line x1={L} y1={8} x2={L} y2={H - B} class="ax" />
      <text x={L - 4} y={sy(cap) + 3} text-anchor="end">{fmtN(cap)}</text>{cap !== base && <text x={L - 4} y={sy(base) + 3} text-anchor="end">{fmtN(base)}</text>}
      <text x={L} y={H - 4}>0</text><text x={sx(0.5)} y={H - 4} text-anchor="middle">{lang.value === 'en' ? '0.5' : '0,5'}</text><text x={W - 6} y={H - 4} text-anchor="end">x = 1</text>
      {p !== 1 && <polyline points={pts(1)} class="lin" />}<polyline points={pts(p)} class="cur" />
    </svg>
    <div class="small muted">Open: x {lang.value === 'en' ? '0.25' : '0,25'} → {at(0.25)} · {lang.value === 'en' ? '0.5' : '0,5'} → {at(0.5)} · {lang.value === 'en' ? '0.75' : '0,75'} → {at(0.75)}</div>
  </div>;
}

/** Parametry vzorce kvality startovního pole (jako 0.21): sbalitelný blok, tabulka kategorií, počet nejlepších, strmost a náhled křivky. */
function FqFields({ fq, set, id, title, warn }: { fq: SList['defaults']['fq']; set: (f: SList['defaults']['fq']) => void; id: string; title: string; warn?: boolean }) {
  const [exp, setExp] = useState(String(fq.exp).replace('.', ','));
  const p = Math.min(3, Math.max(1, fq.exp || 1));
  return (
    <details class="fqset" id={id}><summary>{title}</summary>
      <p class="muted small fqhint">B = {t('fd.fq_base')} + {t('fd.fq_bonus')} × min(1; ΣR / R<sub>ref</sub>)<sup>p</sup>{t('fd.fq_hint1')} {t('fd.fq_hint2', { n: fq.top }).split('R_ref').map((x, i) => <>{i > 0 && <>R<sub>ref</sub></>}{x}</>)}</p>
      <div class="tablewrap"><table class="table fqtbl fqedit"><thead><tr><th>{t('fd.fqb_cat')}</th><th>{t('fd.fq_base')}</th><th>{t('fd.fq_bonus')}</th><th>{t('fd.fq_cap')}</th></tr></thead>
        <tbody>{(['open', 'kids', 'sport'] as const).map(k => <tr><td>{t('fd.fq.' + k)}</td>
          {[0, 1, 2].map(i => <td><input type="number" min={0} max={10000} name={`fq.${k}.${i}`} aria-label={`${t('fd.fq.' + k)} – ${t(['fd.fq_base', 'fd.fq_bonus', 'fd.fq_cap'][i])}`} value={fq[k][i]}
            onInput={e => { const a = [...fq[k]]; a[i] = num((e.target as HTMLInputElement).value); set({ ...fq, [k]: a }); }} /></td>)}</tr>)}</tbody></table></div>
      <div class="fqrow">
        <label class="field"><span>{t('fd.fq_top')}</span><input type="number" name="fq_top" min={1} max={20} value={fq.top} onInput={e => set({ ...fq, top: num((e.target as HTMLInputElement).value, 5) })} /></label>
        <label class="field"><span>{t('fd.fq_exp')}</span><input name="fq_exp" inputMode="decimal" value={exp}
          onInput={e => { const v = (e.target as HTMLInputElement).value; setExp(v); const x = parseFloat(v.replace(',', '.')); if (isFinite(x)) set({ ...fq, exp: Math.min(3, Math.max(1, x)) }); }} />
          <small class="muted">{t('fd.fq_exp_hint')}</small></label>
        <FqCurve base={fq.open[0]} bonus={fq.open[1]} cap={fq.open[2]} p={p} />
      </div>
      {warn && <p class="small fqwarn">{t('fd.fq_warn')}</p>}
    </details>
  );
}

function SeriesSheet({ list, item, onClose, onSaved }: { list: SList; item: SItem | null; onClose: () => void; onSaved: (id: string) => void }) {
  const r0 = item?.rules ?? { ...list.defaults, para: false };
  const [f, setF] = useState({ name: item?.name ?? 'Český pohár', year: String(item?.year ?? new Date().getFullYear()), status: item?.status ?? 'active', short: item?.short ?? '',
    main: item?.main ?? !list.series.length, ps: item?.point_system_id ?? list.point_default, disc: String(r0.disc), all: String(r0.all), min: String(r0.min), para: r0.para,
    open: String(r0.open), sport: String(r0.sport), fq: r0.fq });
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const save = async () => {
    setBusy(true); setErrs({});
    try {
      const r = await call('seriesSave', { ...(item ? { id: item.id } : {}), name: f.name, year: num(f.year), status: f.status as 'active', short: f.short, main: f.main, point_system_id: f.ps,
        rules: { disc: num(f.disc, 4), all: num(f.all, 8), min: num(f.min, 3), para: f.para, open: num(f.open, 2000), sport: num(f.sport, 500), fq: f.fq } });
      toast(t('fd.saved')); onSaved(r.id);
    } catch (e) { setErrs(fieldErrors(e)); toastErr(e); } finally { setBusy(false); }
  };
  return (
    <Sheet title={item ? `${item.name} ${item.year}` : t('fd.new_series')} onClose={onClose} wide
      actions={<><Button onClick={onClose}>{t('fd.cancel')}</Button><Button variant="primary" busy={busy} onClick={save}>{t('fd.save')}</Button></>}>
      <div class="stack" id="series-form">
        <div class="grid2"><Field label={t('fd.s_name')} name="name" value={f.name} error={errs.name} onInput={v => setF({ ...f, name: v })} />
          <Field label={t('fd.s_year')} name="year" type="number" value={f.year} error={errs.year} onInput={v => setF({ ...f, year: v })} /></div>
        <div class="grid3"><Select label={t('fd.s_status')} name="status" value={f.status} onInput={v => setF({ ...f, status: v })} options={['active', 'archive', 'hidden'].map(x => [x, t('fd.st.' + x)])} />
          <Field label={t('fd.s_short')} name="short" value={f.short} onInput={v => setF({ ...f, short: v })} />
          <Select label={t('fd.s_ps')} name="ps" value={f.ps} onInput={v => setF({ ...f, ps: v })} options={list.point_systems.map(p => [p.id, p.name + (p.default ? ' ★' : '')])} /></div>
        <Check label={t('fd.s_main')} checked={f.main} onChange={v => setF({ ...f, main: v })} />
        <div class="grid3"><Field label={t('fd.s_disc')} name="disc" type="number" value={f.disc} onInput={v => setF({ ...f, disc: v })} />
          <Field label={t('fd.s_all')} name="all" type="number" value={f.all} onInput={v => setF({ ...f, all: v })} />
          <Field label={t('fd.s_min')} name="min" type="number" value={f.min} onInput={v => setF({ ...f, min: v })} /></div>
        <div class="grid2"><Field label={t('fd.s_open')} name="open" type="number" value={f.open} onInput={v => setF({ ...f, open: v })} />
          <Field label={t('fd.s_sport')} name="sport" type="number" value={f.sport} onInput={v => setF({ ...f, sport: v })} /></div>
        <Check label={t('fd.s_para')} checked={f.para} onChange={v => setF({ ...f, para: v })} />
        <FqFields fq={f.fq} set={fq => setF({ ...f, fq })} id="sr-fq" title={t('fd.fq')} warn={!!item} />
      </div>
    </Sheet>
  );
}

type SData = Ret<'seriesGet'>;
type STable = SData['tables'][number];

function ResList({ rows, names }: { rows: { r: string; d: string; v: number; pl: number; c: number }[]; names: Record<string, string> }) {
  return <span class="reslist">{rows.map(x => <span class={x.c ? 'c' : 'x'} title={`${names[x.r] ?? ''} · ${x.d} · ${x.pl}.`}>{x.v}</span>)}</span>;
}

/** 2.9.39: pořadí seriálu – jedna tabulka, kategorie (i podkategorie) jako přepínač jako v rankingu; volba skupiny a disciplíny zůstává. */
export function SeriesTables({ tables, races, subs }: { tables: STable[]; races: { id: string; name: string }[]; subs: string[] }) {
  const pools = [...new Set(tables.map(x => x.pool))];
  const [pool, setPool] = useState(pools[0] ?? 'SUP');
  const [disc, setDisc] = useState('');
  const [cls, setCls] = useState('');
  const [openP, setOpenP] = useState('');
  const names = useMemo(() => Object.fromEntries(races.map(r => [r.id, r.name])), [races]);
  if (!tables.length) return <p class="muted">{t('fd.no_tables')}</p>;
  const discs = [...new Set(tables.filter(x => x.pool === pool && x.disc !== '').map(x => x.disc))];
  const list = tables.filter(x => x.pool === pool && x.disc === disc);
  const tb = list.find(x => x.cls === cls) ?? list.find(x => x.rows.length) ?? list[0];
  return (
    <div class="stack">
      <div class="row">{pools.length > 1 && <Seg items={pools.map(p => [p, p] as [string, string])} value={pool} onChange={p => { setPool(p); setDisc(''); setOpenP(''); }} />}
        <Seg wrap items={[['', t('fd.all')] as [string, string], ...discs.map(d => [d, DISCS[d] ?? d] as [string, string])]} value={disc} onChange={d => { setDisc(d); setOpenP(''); }} /></div>
      {list.length > 1 && <div id="ser-cls"><Seg wrap items={list.map(x => [x.cls, <span class={subs.includes(x.cls) ? 'segsub' : ''}>{x.cls} <small class="muted">{x.rows.length}</small></span>] as [string, ComponentChildren])}
        value={tb?.cls ?? ''} onChange={c => { setCls(c); setOpenP(''); }} /></div>}
      {tb && (
        <section class={'card tablewrap' + (subs.includes(tb.cls) ? ' subtable' : '')} id="ser-table">
          <h3 style={{ padding: '10px 12px 0' }}>{tb.cls} <span class="muted small">{t('fd.best', { n: tb.n })}</span></h3>
          {!tb.rows.length ? <p class="muted" style={{ padding: '0 12px 12px' }}>{t('fd.no_rows')}</p> :
          <table class="table"><thead><tr><th>{t('fd.rank')}</th><th>{t('fd.name')}</th><th class="num">{t('fd.sum')}</th><th class="hide-s">{t('fd.detail')}</th></tr></thead>
            <tbody>{tb.rows.map(r => { const k = tb.cls + '|' + (r.p ?? r.name) + r.rank; return (<>
              <tr class="click" onClick={() => setOpenP(openP === k ? '' : k)}><td>{r.rank}.</td>
                <td><b>{r.name ?? '—'}</b> {r.nat && <Flag code={r.nat} />}<div class="muted small">{r.club}{r.year ? ' · ' + r.year : ''}</div></td>
                <td class="num"><b>{fmtN(r.sum)}</b></td><td class="hide-s"><ResList rows={r.res} names={names} /></td></tr>
              {openP === k && <tr><td /><td colSpan={3}><ul class="plain small">{r.res.map(x => <li class={x.c ? '' : 'struck'}>{names[x.r] ?? '?'} · {DISCS[x.d] ?? x.d} · {x.pl}. → <b>{x.v}</b></li>)}</ul></td></tr>}
            </>); })}</tbody></table>}
        </section>)}
    </div>
  );
}

type FqV = NonNullable<SData['races'][number]['fq']>;

/** Rozpis výpočtu podle kvality pole po kategoriích (jako 0.21 od 0.17.3). */
export function FqBreakdown({ fq }: { fq: FqV | null | undefined }) {
  const [open, setOpen] = useState('');
  if (!fq) return <p class="hint small" style={{ margin: 0 }}>{t('fd.fqb_after')}</p>;
  if (!fq.tables.length) return <p class="hint small" style={{ margin: 0 }}>{t('fd.fqb_none')}</p>;
  const n = (v: number | undefined) => v === undefined ? '–' : fmtN(v);
  return <div class="stack" id="fq-breakdown" style={{ gap: '6px' }}>
    <div class="tablewrap"><table class="table fqtbl"><thead><tr><th>{t('fd.fqb_cat')}</th><th class="num">{t('fd.fqb_n')}</th><th class="num">{t('fd.fqb_sum', { n: fq.top })}</th><th class="num">R<sub>ref</sub></th><th class="num">{t('fd.fqb_v')}</th></tr></thead>
      <tbody>{fq.tables.map(x => <>
        <tr class="click" onClick={() => setOpen(open === x.table ? '' : x.table)}><td>{x.table}</td><td class="num">{x.n}</td><td class="num">{n(x.sum)}</td><td class="num">{n(x.ref)}</td><td class="num"><b>{fq.est ? '≈ ' : ''}{fmtN(x.v)}</b></td></tr>
        {open === x.table && <tr><td colSpan={5} class="small muted">
          {(x.top ?? []).map((p, i) => `${i + 1}. ${p.name ?? (p.no ? '#' + p.no : t('fd.fqb_hidden'))} – ${fmtN(p.pts)}`).join(' · ') || t('fd.fqb_nobody')}<br />
          {fmtN(x.base ?? 0)} + {fmtN(x.bonus ?? 0)} × {fq.exp === 1 ? <>{n(x.sum)} / {n(x.ref ?? 0)}</> : <>min(1; {n(x.sum)} / {n(x.ref ?? 0)})<sup>{String(fq.exp).replace('.', ',')}</sup></>}
          {' '}{x.ref ? `(x = ${String(x.x ?? 0).replace('.', ',')}) ` : t('fd.fqb_noref') + ' '}→ <b>{fmtN(x.v)}</b>{x.ref && x.cap !== undefined && x.v >= x.cap ? ' ' + t('fd.fqb_cap') : ''}
        </td></tr>}
      </>)}</tbody></table></div>
    <p class="hint small" style={{ margin: 0 }}>{fq.est ? t('fd.fqb_est', { d: fmtDate(fq.date ?? '') }) : t('fd.fqb_final', { d: fmtDate(fq.date ?? '') })} {t('fd.fqb_click')}</p>
  </div>;
}

function MemberSheet({ sid, race, onClose, onSaved }: { sid: string; race: { id: string; name: string; open: number; sport: number; final: boolean; mode: string; fq?: FqV | null }; onClose: () => void; onSaved: () => void }) {
  const [f, setF] = useState({ open: String(race.open), sport: String(race.sport), final: race.final, mode: race.mode });
  const [busy, setBusy] = useState(false);
  const save = async () => {
    setBusy(true);
    try {
      const r = await call('seriesRace', { series_id: sid, race_id: race.id, open: num(f.open), sport: num(f.sport), final: f.final, value_mode: f.mode as 'fixed' });
      if (r.warning) toast(r.warning, { err: true }); else toast(t('fd.saved'));
      onSaved();
    } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  return (
    <Sheet title={race.name} onClose={onClose} actions={<><Button onClick={onClose}>{t('fd.cancel')}</Button><Button variant="primary" busy={busy} onClick={save}>{t('fd.save')}</Button></>}>
      <div class="stack">
        <Select label={t('fd.mode')} name="mode" value={f.mode} onInput={v => setF({ ...f, mode: v })} options={[['fixed', t('fd.mode.fixed')], ['field', t('fd.mode.field')]]} />
        {f.mode === 'fixed' && <div class="grid2"><Field label={t('fd.open_pts')} name="open" type="number" value={f.open} onInput={v => setF({ ...f, open: v })} />
          <Field label={t('fd.sport_pts')} name="sport" type="number" value={f.sport} onInput={v => setF({ ...f, sport: v })} /></div>}
        {f.mode === 'field' && <FqBreakdown fq={race.mode === 'field' ? race.fq : null} />}
        <Check label={t('fd.is_final')} checked={f.final} onChange={v => setF({ ...f, final: v })} />
      </div>
    </Sheet>
  );
}

function FqBadge({ fq, pts }: { fq: SData['races'][number]['fq']; pts: number }) {
  if (!fq) return <>{fmtN(pts)}</>;
  return <span title={fq.tables.map(x => `${x.table}: ${x.v} (${x.n})`).join('\n')}>{t('fd.upto', { v: fmtN(fq.open) })} <Badge kind="info">{fq.est ? t('fd.est') : 'vzorec'}</Badge></span>;
}

function SeriesPage({ id }: { id: string }) {
  const [d, setD] = useState<SData | null>(null);
  const [list, setList] = useState<SList | null>(null);
  const [edit, setEdit] = useState(false);
  const [mem, setMem] = useState<SData['races'][number] | null>(null);
  const [pick, setPick] = useState('');
  const [del, setDel] = useState(false);
  const [confirm, setConfirm] = useState('');
  const load = () => call('seriesGet', { id }).then(setD).catch(toastErr);
  useEffect(() => { load(); call('seriesList').then(setList).catch(() => {}); }, [id]);
  if (!d || !list) return null;
  const s = d.series;
  const item = list.series.find(x => x.id === id);
  const act = async (fn: () => Promise<unknown>, msg = t('fd.saved')) => { try { await fn(); toast(msg); load(); } catch (e) { toastErr(e); } };
  const exp = async (format: 'xlsx' | 'csv') => { try { const x = await call('seriesExport', { id, format }); download(x.name, x.data, format === 'csv' ? 'text/csv' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); } catch (e) { toastErr(e); } };
  const stLabel = (st: Record<string, string>) => Object.entries(st).filter(([k]) => !k.startsWith('_')).map(([k, v]) => `${k} ${v === 'ok' ? '✓' : v}`).join(' · ') || (st._note ?? '') || (st._err ? '⚠ ' + st._err : '');
  return (
    <div class="stack" id="series-page">
      <div class="row"><a href="#fed/series" class="small">← {t('fd.series')}</a></div>
      <div class="row"><h2 class="grow" style={{ margin: 0 }}>{s.name} {s.year} {s.main && <Badge kind="info">{s.short}</Badge>} <Badge>{t('fd.st.' + s.status)}</Badge></h2>
        <Button onClick={() => setEdit(true)}>{t('fd.edit')}</Button>
        <Button onClick={() => act(() => call('seriesRecalc', { id }))}>{t('fd.recalc')}</Button>
        <Button onClick={() => exp('xlsx')}>{t('fd.export')} XLSX</Button><Button onClick={() => exp('csv')}>CSV</Button>
        <a class="btn" target="_blank" rel="noopener" href={`${base}zavod.php?serial=${encodeURIComponent(s.slug)}`}>{t('fd.public')}</a></div>
      <p class="muted small" style={{ margin: 0 }}>{s.points?.name} · {t('fd.s_disc')} {s.rules.disc} · {t('fd.s_all')} {s.rules.all} · {t('fd.s_min')} {s.rules.min}{s.recalc_at ? ' · ' + t('fd.recalc_at', { t: new Date(s.recalc_at * 1000).toLocaleString() }) : ''}</p>
      <section class="card tablewrap"><h3 style={{ padding: '10px 12px 0' }}>{t('fd.s_races')}</h3>
        <table class="table" id="series-races"><tbody>{d.races.map(r => (
          <tr><td class="nowrap small">{fmtRange(r.date_from, r.date_to)}</td>
            <td><a href={'#race/' + r.id}><b>{r.name}</b></a> {r.final && <Badge kind="info">{t('fd.final')}</Badge>} {r.external && <Badge>{t('fd.ext')}</Badge>}
              {r.para_conflict && <div class="warn-text small">⚠ {t('fd.para_conflict')}</div>}
              {r.also.length > 0 && <div class="muted small">{t('fd.also')}: {r.also.map(a => a.short + ' ' + a.pts).join(', ')}</div>}</td>
            <td class="small"><FqBadge fq={r.fq} pts={r.open} />{!r.fq && <> / {fmtN(r.sport)}</>}</td>
            <td class="small">{stLabel(r.st as Record<string, string>)}<div class="muted">{r.results} {t('fd.n_res')}</div></td>
            <td class="nowrap"><Button size="small" onClick={() => setMem(r)}>{t('fd.pts')}</Button> <Button size="small" variant="link" onClick={() => act(() => call('seriesRace', { series_id: id, race_id: r.id, remove: true }))}>{t('fd.remove')}</Button></td></tr>))}
        </tbody></table>
        <div class="row" style={{ padding: '8px 12px' }}>
          <Select label={t('fd.add_race')} name="add" value={pick} onInput={setPick} options={[['', t('fd.pick')], ...d.candidates.filter(c => !c.in).map(c => [c.id, `${fmtDate(c.date_from)} ${c.name}${c.external ? ' (' + t('fd.ext') + ')' : ''}${c.other.length ? ' · ' + c.other.join(', ') : ''}${c.not_para ? ' ⚠' : ''}`] as [string, string])]} />
          <Button disabled={!pick} onClick={() => act(async () => { const r = await call('seriesRace', { series_id: id, race_id: pick }); setPick(''); if (r.warning) toast(r.warning, { err: true }); })}>{t('fd.add')}</Button>
        </div></section>
      {d.dupes.length > 0 && <section class="card stack"><h3>{t('fd.dupes')}</h3>
        {d.dupes.map(([a, b]) => <div class="row small">{a.name} ({a.year || '?'}, {a.club || '—'}{a.member ? ', ' + a.member : ''}) × {b.name} ({b.year || '?'}, {b.club || '—'}{b.member ? ', ' + b.member : ''})
          <Button size="small" onClick={() => act(async () => { const r = await call('seriesLink', { a: a.p, b: b.p }); toast(r.merged ? t('fd.merged') : t('fd.linked')); })}>{t('fd.link')}</Button></div>)}</section>}
      <h3>{t('fd.order')}</h3>
      <SeriesTables tables={d.tables} races={d.races} subs={d.subs} />
      <section class="card stack"><div><Button variant="danger" onClick={() => setDel(!del)}>{t('fd.del_series')}</Button></div>
        {del && <div class="row"><Field label={t('fd.confirm_name') + ` („${s.name}“)`} name="confirm" value={confirm} onInput={setConfirm} />
          <Button variant="danger" onClick={() => act(async () => { await call('seriesDelete', { id, confirm }); go('fed/series'); })}>{t('fd.delete')}</Button></div>}</section>
      {edit && item && <SeriesSheet list={list} item={item} onClose={() => setEdit(false)} onSaved={() => { setEdit(false); load(); call('seriesList').then(setList); }} />}
      {mem && <MemberSheet sid={id} race={mem} onClose={() => setMem(null)} onSaved={() => { setMem(null); load(); }} />}
    </div>
  );
}

/* ---------------- ranking ---------------- */
type RS = Ret<'rankingState'>;

export function RankTables({ tables, races, nat }: { tables: { name: string; rows: RS['tables'][number]['rows'] }[]; races: { id: string; name: string }[]; nat: string }) {
  const [tb, setTb] = useState(tables.find(x => x.rows.length)?.name ?? tables[0]?.name ?? '');
  const [openP, setOpenP] = useState(-1);
  const names = useMemo(() => Object.fromEntries(races.map(r => [r.id, r.name])), [races]);
  const cur = tables.find(x => x.name === tb) ?? tables[0];
  if (!cur) return null;
  const discs = cur.name.startsWith('Prone') ? ['PL', 'PT', 'PS'] : ['L', 'T', 'S'];
  return (
    <div class="stack">
      <Seg wrap items={tables.map(x => [x.name, <>{x.name} <small class="muted">{x.rows.length}</small></>] as [string, ComponentChildren])} value={cur.name} onChange={v => { setTb(v); setOpenP(-1); }} />
      <div class="card tablewrap"><table class="table"><thead><tr>{nat && <th>{nat}</th>}<th>{t('fd.rank')}</th><th>{t('fd.name')}</th><th class="num">{t('fd.sum')}</th>{discs.map(d => <th class="num hide-s">{d}</th>)}<th class="hide-s">{t('fd.detail')}</th></tr></thead>
        <tbody>{cur.rows.map((r, i) => (<>
          <tr class="click" onClick={() => setOpenP(openP === i ? -1 : i)}>{nat && <td>{r.nrank}.</td>}<td>{r.rank}.</td>
            <td><b>{r.name ?? '—'}</b> {r.nat && <Flag code={r.nat} />}<div class="muted small">{r.club}{r.year ? ' · ' + r.year : ''}{r.member ? ' · ' + r.member : ''}</div></td>
            <td class="num"><b>{r.pts ? fmtN(r.pts) : ''}</b>{!r.pts && r.base !== null && r.base !== false && <span class="muted small">{typeof r.base === 'number' ? t('fd.r_base', { n: r.base }) : '—'}</span>}</td>
            {discs.map(d => <td class="num hide-s small">{r.d[d] ?? ''}</td>)}
            <td class="hide-s"><span class="reslist">{r.res.map(x => <span class={x.c ? 'c' : 'x'}>{x.v}</span>)}</span></td></tr>
          {openP === i && <tr><td colSpan={9}><ul class="plain small">{r.res.map(x => <li class={x.c ? '' : 'struck'}>{names[x.r] ?? '?'} · {DISCS[x.d] ?? x.d} · {x.pl}. → <b>{x.v}</b>{!x.c && ' (' + t('fd.r_struck') + ')'}</li>)}</ul></td></tr>}
        </>))}</tbody></table></div>
    </div>
  );
}

function RankingView() {
  const [date, setDate] = useState('');
  const [nat, setNat] = useState('');
  const [d, setD] = useState<RS | null>(null);
  const [showRaces, setShowRaces] = useState(false);
  const [onlyIn, setOnlyIn] = useState(true);
  // 2.9.90: jen závody zařazené do rankingu (pamatuje se v prohlížeči)
  const [onlyOn, setOnlyOnS] = useState(() => { try { return localStorage.getItem('sup2-rank-on') === '1'; } catch { return false; } });
  const setOnlyOn = (v: boolean) => { setOnlyOnS(v); try { localStorage.setItem('sup2-rank-on', v ? '1' : ''); } catch { /* bez úložiště */ } };
  const [settings, setSettings] = useState(false);
  const [ser, setSer] = useState('');
  const load = () => call('rankingState', { date, nat }).then(setD).catch(toastErr);
  useEffect(() => { load(); }, [date, nat]);
  if (!d) return null;
  const setRace = async (it: { id: string; on: boolean; open?: number | null; sport?: number | null; mode?: 'fixed' | 'field'; series?: string | null }) => {
    try { await call('rankingRaces', { items: [it] }); toast(t('fd.saved')); load(); } catch (e) { toastErr(e); }
  };
  const races = d.races.filter(r => (!onlyIn || r.in || !r.on && r.date_from >= d.from) && (!onlyOn || r.on));
  const exp = async () => { try { const x = await call('rankingExport', { date, nat }); download(x.name, x.data, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); } catch (e) { toastErr(e); } };
  return (
    <div class="stack" id="fed-ranking">
      <div class="toolbar">
        <Field label={t('fd.r_date')} name="date" type="date" value={date} onInput={setDate} />
        {date && <Button onClick={() => setDate('')}>{t('fd.r_today')}</Button>}
        <Select label={t('fd.r_nat')} name="nat" value={nat} onInput={setNat} options={[['', t('fd.r_all')], ...d.nats.map(n => [n.nat, `${n.nat} (${n.n})`] as [string, string])]} />
        <span class="grow" />
        <Button onClick={() => setSettings(true)}>{t('fd.r_settings')}</Button><Button onClick={exp}>{t('fd.export')} XLSX</Button>
        <a class="btn" target="_blank" rel="noopener" href={base + 'zavod.php?ranking=1'}>{t('fd.public')}</a>
      </div>
      <p class="muted small" style={{ margin: 0 }}>{t('fd.r_period', { f: fmtDate(d.from), t: fmtDate(d.ref), w: d.weeks, b: d.best || '∞' })}</p>
      <RankReqAdmin onChange={load} />
      <section class="card stack">
        <button type="button" class="tasktitle" aria-expanded={showRaces} onClick={() => setShowRaces(!showRaces)}><b>{t('fd.r_races', { n: d.races.filter(r => r.on).length })}</b></button>
        {showRaces && <>
          <div class="row">
            <Check label={t('fd.r_only_in')} checked={onlyIn} onChange={setOnlyIn} />
            <Check label={t('fd.r_only_on')} checked={onlyOn} onChange={setOnlyOn} name="rank_only_on" />
            <span class="grow" />
            <Select label={t('fd.series')} name="ser" value={ser} onInput={setSer} options={[['', t('fd.pick')], ...d.series.map(s => [s.id, `${s.name} ${s.year} (${s.ranked}/${s.races})`] as [string, string])]} />
            <Button disabled={!ser} onClick={async () => { try { await call('rankingSeries', { series_id: ser, on: true }); load(); } catch (e) { toastErr(e); } }}>{t('fd.r_add_series')}</Button>
            <Button disabled={!ser} onClick={async () => { try { await call('rankingSeries', { series_id: ser, on: false }); load(); } catch (e) { toastErr(e); } }}>{t('fd.r_rm_series')}</Button>
          </div>
          <div class="tablewrap"><table class="table" id="rank-races"><thead><tr><th>{t('fd.r_on')}</th><th /><th>{t('fd.r_value')}</th><th /></tr></thead><tbody>{races.map(r => (
            <tr class={r.on ? '' : 'off'}>
              <td><input type="checkbox" checked={r.on} aria-label={t('fd.r_on')} onChange={e => setRace({ id: r.id, on: (e.target as HTMLInputElement).checked })} /></td>
              <td><span class="small nowrap">{fmtRange(r.date_from, r.date_to)}</span> <b>{r.name}</b> {r.external && <Badge>{t('fd.ext')}</Badge>}
                <div class="row small">{r.cups.map(c => <Badge kind={c.main ? 'info' : ''}>{c.short} {c.pts}</Badge>)}</div></td>
              <td class="small">
                <Select label="" name={'mode-' + r.id} value={r.mode} onInput={v => setRace({ id: r.id, on: r.on, mode: v as 'fixed' })} options={[['fixed', t('fd.mode.fixed')], ['field', t('fd.mode.field')]]} />
                {r.mode === 'fixed' && <div class="row">
                  <input class="hz-in w" type="number" aria-label={t('fd.open_pts')} placeholder={String(r.open)} value={r.own_open || ''} onChange={e => setRace({ id: r.id, on: r.on, open: num((e.target as HTMLInputElement).value) })} />
                  <input class="hz-in w" type="number" aria-label={t('fd.sport_pts')} placeholder={String(r.sport)} value={r.own_sport || ''} onChange={e => setRace({ id: r.id, on: r.on, sport: num((e.target as HTMLInputElement).value) })} />
                </div>}
                {r.fq && <FqBadge fq={r.fq} pts={r.open} />}
                {!r.fq && !r.own_open && <div class="muted">{fmtN(r.open)} / {fmtN(r.sport)}</div>}
              </td>
              <td>{r.cups.length > 1 && <Select label={t('fd.r_from_series')} name={'ser-' + r.id} value={r.rank_series ?? ''} onInput={v => setRace({ id: r.id, on: r.on, series: v })} options={r.cups.map(c => [c.id, c.short + ' ' + c.name])} />}</td>
            </tr>))}</tbody></table></div>
        </>}
      </section>
      <RankTables tables={d.tables} races={d.in_races} nat={d.nat} />
      {settings && <RankSettings d={d} onClose={() => setSettings(false)} onSaved={() => { setSettings(false); load(); }} />}
    </div>
  );
}

function RankSettings({ d, onClose, onSaved }: { d: RS; onClose: () => void; onSaved: () => void }) {
  const [f, setF] = useState({ weeks: String(d.weeks), best: String(d.best), fq: d.fq });
  const [busy, setBusy] = useState(false);
  const save = async () => {
    setBusy(true);
    try { await call('rankingSettings', { weeks: num(f.weeks, 52), best: num(f.best, 6), fq: f.fq }); toast(t('fd.saved')); onSaved(); } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  return (
    <Sheet title={t('fd.r_settings')} onClose={onClose} wide actions={<><Button onClick={onClose}>{t('fd.cancel')}</Button><Button variant="primary" busy={busy} onClick={save}>{t('fd.save')}</Button></>}>
      <div class="stack">
        <div class="grid2"><Field label={t('fd.r_weeks')} name="weeks" type="number" value={f.weeks} onInput={v => setF({ ...f, weeks: v })} />
          <Field label={t('fd.r_best')} name="best" type="number" value={f.best} onInput={v => setF({ ...f, best: v })} /></div>
        <FqFields fq={f.fq} set={fq => setF({ ...f, fq })} id="rk-fq" title={t('fd.r_fq')} warn />
      </div>
    </Sheet>
  );
}

/* ---------------- bodovací systémy ---------------- */
type PS = Ret<'pointSystems'>['systems'][number];

/** 2.9.96: bodovací systém do Excelu (Místo, Body) / šablona nového systému. */
async function dlPoints(id?: string) {
  try { const x = id ? await call('pointSystemExport', { id }) : await call('pointSystemTemplate'); download(x.name, x.data, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); }
  catch (e) { toastErr(e); }
}

function PointsView() {
  const [d, setD] = useState<Ret<'pointSystems'> | null>(null);
  const [edit, setEdit] = useState<PS | 'new' | null>(null);
  const load = () => call('pointSystems').then(setD).catch(toastErr);
  useEffect(() => { load(); }, []);
  if (!d) return null;
  const act = async (fn: () => Promise<unknown>) => { try { await fn(); toast(t('fd.saved')); load(); } catch (e) { toastErr(e); } };
  return (
    <div class="stack" id="fed-points">
      <div class="row"><span class="grow" /><Button onClick={() => dlPoints()} id="ps-tpl">⬇ {t('fd.p_tpl')}</Button><Button variant="primary" onClick={() => setEdit('new')}>{t('fd.p_new')}</Button></div>
      {d.systems.map(s => (
        <section class="card stack">
          <div class="row"><h3 class="grow" style={{ margin: 0 }}>{s.name} {s.default && <Badge kind="info">{t('fd.p_default')}</Badge>} {s.locked && <Badge>{t('fd.p_locked')}</Badge>}</h3>
            {!s.default && <Button size="small" onClick={() => act(() => call('pointSystemDefault', { id: s.id }))}>{t('fd.p_make_default')}</Button>}
            <Button size="small" onClick={() => setEdit(s)}>{t('fd.edit')}</Button>
            <Button size="small" onClick={() => dlPoints(s.id)} data-ps-xlsx={s.name}>⬇ Excel</Button>
            <Button size="small" onClick={() => act(() => call('pointSystemDuplicate', { id: s.id }))}>{t('fd.p_dup')}</Button>
            {!s.default && !s.series.length && <Button size="small" variant="danger" onClick={() => act(() => call('pointSystemDelete', { id: s.id }))}>{t('fd.delete')}</Button>}</div>
          {s.descr && <p class="small" style={{ margin: 0 }}>{s.descr}</p>}
          <p class="small muted" style={{ margin: 0 }}>{s.builtin ? t('fd.p_builtin', { r: s.ref ?? 1000 }) + ' ' : ''}{t('fd.p_places', { n: s.places })} · {s.row.slice(0, 12).join(', ')}{s.row.length > 12 ? ' …' : ''}</p>
          {s.sample.map(x => <p class="small" style={{ margin: 0 }}>{t('fd.p_sample', { v: x.value })} {x.pts.join(' · ')}</p>)}
          <p class="small muted" style={{ margin: 0 }}>{s.series.length ? t('fd.p_used', { s: s.series.map(x => `${x.name} ${x.year}`).join(', ') }) : t('fd.p_unused')}</p>
        </section>))}
      {edit && <PointSheet item={edit === 'new' ? null : edit} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); load(); }} />}
    </div>
  );
}

function PointSheet({ item, onClose, onSaved }: { item: PS | null; onClose: () => void; onSaved: () => void }) {
  const [f, setF] = useState({ name: item?.name ?? '', descr: item?.descr ?? '', tail: item?.tail ?? 'zero', text: item && !item.builtin ? item.row.join(', ') : '' });
  const [parsed, setParsed] = useState<Ret<'pointSystemParse'> | null>(null);
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const locked = item?.locked ?? false;
  const parse = async (file?: File) => {
    try { const r = await call('pointSystemParse', file ? { file: await readFile(file) } : { text: f.text }); setParsed(r); if (file && r.row.length) setF({ ...f, text: r.row.join(', ') }); } catch (e) { toastErr(e); }
  };
  const save = async () => {
    setBusy(true); setErrs({});
    try {
      let row: number[] | undefined;
      if (!locked) { const r = await call('pointSystemParse', { text: f.text }); setParsed(r); if (r.errors.length) throw new Error(r.errors.join(' ')); row = r.row; }
      await call('pointSystemSave', { ...(item ? { id: item.id } : {}), name: f.name, descr: f.descr, tail: f.tail as 'zero', ...(row ? { row } : {}) });
      toast(t('fd.saved')); onSaved();
    } catch (e) { setErrs(fieldErrors(e)); toastErr(e); } finally { setBusy(false); }
  };
  return (
    <Sheet title={item ? item.name : t('fd.p_new')} onClose={onClose} wide actions={<><Button onClick={onClose}>{t('fd.cancel')}</Button><Button variant="primary" busy={busy} onClick={save}>{t('fd.save')}</Button></>}>
      <div class="stack">
        <Field label={t('fd.s_name')} name="name" value={f.name} error={errs.name} onInput={v => setF({ ...f, name: v })} />
        <TextArea label={t('fd.p_descr')} name="descr" value={f.descr} onInput={v => setF({ ...f, descr: v })} rows={2} />
        {!locked && <>
          <TextArea label={t('fd.p_row')} name="row" value={f.text} onInput={v => setF({ ...f, text: v })} rows={5} />
          <div class="row"><label class="small">{t('fd.p_file')} <input type="file" accept=".xlsx,.csv,.txt" onChange={e => { const fl = (e.target as HTMLInputElement).files?.[0]; if (fl) parse(fl); }} /></label>
            <Button size="small" variant="link" onClick={() => dlPoints()}>{t('fd.p_tpl')}</Button>
            <Button size="small" onClick={() => parse()}>{t('fd.p_check')}</Button></div>
          <Select label={t('fd.p_tail')} name="tail" value={f.tail} onInput={v => setF({ ...f, tail: v })} options={[['zero', t('fd.p_tail.zero')], ['last', t('fd.p_tail.last')]]} />
        </>}
        {parsed && <div class="small">{parsed.errors.map(x => <div class="warn-text">{x}</div>)}{parsed.info.map(x => <div class="muted">{x}</div>)}
          {!parsed.errors.length && parsed.sample.map(x => <div>{t('fd.p_sample', { v: x.value })} {x.pts.join(' · ')}</div>)}</div>}
      </div>
    </Sheet>
  );
}

/* ---------------- závod mimo aplikaci ---------------- */
type XS = Ret<'extState'>;

export function ExtForm({ st, onSaved, onCancel }: { st: XS | null; onSaved: (id: string) => void; onCancel?: () => void }) {
  const r = st?.race;
  const [series, setSeries] = useState<{ id: string; name: string; year: number; open: number; sport: number }[]>(st?.series ?? []);
  useEffect(() => { if (!st) call('seriesList').then(l => setSeries(l.series.map(s => ({ id: s.id, name: s.name, year: s.year, open: s.rules.open, sport: s.rules.sport })))).catch(() => {}); }, []);
  const [f, setF] = useState({ name: r?.name ?? '', date_from: r?.date_from ?? '', date_to: r && r.date_to !== r.date_from ? r.date_to : '', place: r?.place ?? '', country: r?.country ?? '',
    status: r?.status ?? 'prep', hidden: r?.hidden ?? false, web: r?.web ?? '', desc: r?.desc ?? '', discs: r?.ext_discs ?? [] as string[],
    cups: (r?.cups ?? []).map(c => ({ series_id: c.id, open: String(c.open), sport: String(c.sport), final: c.final, mode: c.fq ? 'field' : 'fixed' })) });
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const save = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErrs({});
    try {
      const x = await call('extSave', { ...(r ? { race_id: r.id } : {}), name: f.name, date_from: f.date_from, ...(f.date_to ? { date_to: f.date_to } : {}), place: f.place, country: f.country,
        status: f.status as 'prep', hidden: f.hidden, web: f.web, desc: f.desc, discs: f.discs as 'S'[],
        series: f.cups.filter(c => c.series_id).map(c => ({ series_id: c.series_id, open: num(c.open), sport: num(c.sport), final: c.final, value_mode: c.mode as 'fixed' })) });
      toast(t('fd.saved')); onSaved(x.id);
    } catch (er) { setErrs(fieldErrors(er)); toastErr(er); } finally { setBusy(false); }
  };
  const setCup = (i: number, p: Partial<typeof f.cups[number]>) => setF({ ...f, cups: f.cups.map((c, j) => j === i ? { ...c, ...p } : c) });
  return (
    <form class="stack" onSubmit={save} id="ext-form">
      <Field label={t('fd.x_name')} name="name" value={f.name} error={errs.name} onInput={v => setF({ ...f, name: v })} required />
      <div class="grid3"><Field label={t('fd.x_from')} name="date_from" type="date" value={f.date_from} error={errs.date_from} onInput={v => setF({ ...f, date_from: v })} required />
        <Field label={t('fd.x_to')} name="date_to" type="date" value={f.date_to} error={errs.date_to} onInput={v => setF({ ...f, date_to: v })} />
        <Select label={t('f.status')} name="status" value={f.status} onInput={v => setF({ ...f, status: v })} options={['prep', 'done', 'archive'].map(x => [x, t('st.' + x)])} /></div>
      <div class="grid2"><Field label={t('fd.x_place')} name="place" value={f.place} onInput={v => setF({ ...f, place: v })} />
        <Field label={t('fd.x_country')} name="country" value={f.country} error={errs.country} onInput={v => setF({ ...f, country: v.toUpperCase() })} /></div>
      <Field label={t('fd.x_web')} name="web" type="url" value={f.web} error={errs.web} onInput={v => setF({ ...f, web: v })} />
      <TextArea label={t('fd.x_desc')} name="desc" value={f.desc} onInput={v => setF({ ...f, desc: v })} rows={2} />
      <fieldset class="field"><span>{t('fd.x_discs')}</span><div class="chips">{Object.keys(DISCS).map(d =>
        <button type="button" class={'chip' + (f.discs.includes(d) ? ' on' : '')} aria-pressed={f.discs.includes(d)} onClick={() => setF({ ...f, discs: f.discs.includes(d) ? f.discs.filter(x => x !== d) : [...f.discs, d] })}>{d}</button>)}</div></fieldset>
      <Check label={t('fd.x_hidden')} checked={f.hidden} onChange={v => setF({ ...f, hidden: v })} />
      <fieldset class="field stack"><span>{t('fd.x_series')}</span>
        {f.cups.map((c, i) => <div class="row">
          <Select label="" name={'cup' + i} value={c.series_id} onInput={v => { const s = series.find(x => x.id === v); setCup(i, { series_id: v, open: String(s?.open ?? c.open), sport: String(s?.sport ?? c.sport) }); }}
            options={[['', t('fd.pick')], ...series.map(s => [s.id, `${s.name} ${s.year}`] as [string, string])]} />
          <Select label="" name={'mode' + i} value={c.mode} onInput={v => setCup(i, { mode: v })} options={[['fixed', t('fd.mode.fixed')], ['field', t('fd.mode.field')]]} />
          <input class="hz-in w" type="number" aria-label={t('fd.open_pts')} value={c.open} disabled={c.mode === 'field'} onInput={e => setCup(i, { open: (e.target as HTMLInputElement).value })} />
          <input class="hz-in w" type="number" aria-label={t('fd.sport_pts')} value={c.sport} disabled={c.mode === 'field'} onInput={e => setCup(i, { sport: (e.target as HTMLInputElement).value })} />
          <Check label={t('fd.final')} checked={c.final} onChange={v => setCup(i, { final: v })} />
          <Button size="small" variant="link" onClick={() => setF({ ...f, cups: f.cups.filter((_, j) => j !== i) })}>✕</Button></div>)}
        <div><Button size="small" onClick={() => setF({ ...f, cups: [...f.cups, { series_id: '', open: '2000', sport: '500', final: false, mode: 'fixed' }] })}>{t('fd.x_add_series')}</Button></div>
      </fieldset>
      <div class="actions">{onCancel && <Button onClick={onCancel}>{t('fd.cancel')}</Button>}<Button type="submit" variant="primary" busy={busy}>{t('fd.save')}</Button></div>
    </form>
  );
}

export function ExtNewSheet({ onClose }: { onClose: () => void }) {
  return <Sheet title={t('fd.x_title')} onClose={onClose} wide><ExtForm st={null} onSaved={id => { onClose(); go('race/' + id); }} onCancel={onClose} /></Sheet>;
}

type Prev = Ret<'extPreview'>;

export function ExtPage({ id }: { id: string }) {
  const [st, setSt] = useState<XS | null>(null);
  const [file, setFile] = useState<{ name: string; data: string } | null>(null);
  const [text, setText] = useState('');
  const [disc, setDisc] = useState('');
  const [prev, setPrev] = useState<Prev | null>(null);
  const [picks, setPicks] = useState<Record<string, string>>({});
  const [filt, setFilt] = useState('all');
  const [busy, setBusy] = useState(false);
  const [del, setDel] = useState(false);
  const [confirmText, setConfirmText] = useState('');
  const load = () => call('extState', { race_id: id }).then(setSt).catch(toastErr);
  useEffect(() => { load(); }, [id]);
  if (!st) return null;
  const args = () => ({ race_id: id, ...(file ? { file } : { text }), disc, picks });
  const preview = async (p = picks) => { setBusy(true); try { setPrev(await call('extPreview', { ...args(), picks: p })); } catch (e) { toastErr(e); setPrev(null); } finally { setBusy(false); } };
  const doImport = async () => {
    setBusy(true);
    try { const r = await call('extImport', args()); toast(t('fd.x_saved', { n: r.count, s: r.skipped, p: r.persons })); setPrev(null); setFile(null); setText(''); setPicks({}); load(); }
    catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  const pick = (line: number, v: string) => { const p = { ...picks, [line]: v }; setPicks(p); preview(p); };
  const exp = async (format: 'xlsx' | 'csv') => { try { const x = await call('extExport', { race_id: id, format }); download(x.name, x.data, format === 'csv' ? 'text/csv' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); } catch (e) { toastErr(e); } };
  const tpl = async () => { try { const x = await call('extTemplate'); download(x.name, x.data, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); } catch (e) { toastErr(e); } };
  const rows = prev ? prev.rows.filter(r => filt === 'all' || (filt === 'err' ? r.err : filt === 'sim' ? r.reg?.st === 'similar' || r.reg?.picked : r.reg?.st === 'new')) : [];
  const byDisc = new Map<string, XS['rows']>();
  st.rows.forEach(r => byDisc.set(r.disc, [...(byDisc.get(r.disc) ?? []), r]));
  return (
    <div class="stack" id="ext-page">
      <PageHead title={st.race.name} sub={<>{t('fd.ext')} · {fmtRange(st.race.date_from, st.race.date_to)} · {st.race.place} {st.race.country}{st.race.cups.length ? ' · ' + st.race.cups.map(c => `${c.short} ${c.open}${c.final ? ' ' + t('fd.final') : ''}`).join(', ') : ''}</>}>
        <a class="btn" target="_blank" rel="noopener" href={`${base}zavod.php?z=${encodeURIComponent(st.race.slug)}`}>{t('fd.x_pub')}</a></PageHead>
      <details class="card"><summary><b>{t('fd.edit')}</b></summary><ExtForm st={st} onSaved={() => load()} /></details>
      <section class="card stack" id="ext-import">
        <h2>{t('fd.x_import')}</h2>
        <div class="row"><input type="file" accept=".xlsx,.csv,.txt" onChange={async e => { const fl = (e.target as HTMLInputElement).files?.[0]; setFile(fl ? await readFile(fl) : null); setPrev(null); }} />
          <Button size="small" onClick={tpl}>{t('fd.x_tpl')}</Button></div>
        {!file && <TextArea label={t('fd.x_paste')} name="paste" value={text} onInput={v => { setText(v); setPrev(null); }} rows={4} />}
        <Select label={t('fd.x_disc_all')} name="disc" value={disc} onInput={v => { setDisc(v); setPrev(null); }} options={[['', '—'], ...Object.entries(DISCS)]} />
        <div class="row"><Button busy={busy} disabled={!file && !text.trim()} onClick={() => preview()}>{t('fd.x_preview')}</Button>
          {prev && <Button variant="primary" busy={busy} disabled={!prev.sum.ok} onClick={doImport} id="ext-save">{t('fd.x_save')}</Button>}</div>
        {prev && <>
          {prev.info.map(x => <p class="small muted" style={{ margin: 0 }}>{x}</p>)}
          <p class="small" style={{ margin: 0 }}><b>{t('fd.x_sum', { ok: prev.sum.ok, err: prev.sum.err, reg: prev.sum.reg, sim: prev.sum.similar, nw: prev.sum.new })}</b>{prev.replace > 0 && <> · <span class="warn-text">{t('fd.x_replace', { n: prev.replace })}</span></>}</p>
          <Seg items={[['all', t('fd.x_f_all')], ['sim', t('fd.x_f_sim')], ['err', t('fd.x_f_err')], ['new', t('fd.x_f_new')]]} value={filt} onChange={setFilt} />
          <div class="tablewrap"><table class="table small" id="ext-preview"><thead><tr><th>{t('fd.x_line')}</th><th>{t('fd.x_group')}</th><th>{t('fd.rank')}</th><th>{t('fd.name')}</th><th>{t('fd.x_who')}</th><th>{t('fd.pts')}</th></tr></thead>
            <tbody>{rows.map(r => <tr class={r.err ? 'off' : ''}>
              <td>{r.line}</td><td>{r.disc} {r.group}</td><td>{r.status || r.place}{r.time && <div class="muted">{r.time}</div>}</td>
              <td><b>{r.name}</b> {r.year}<div class="muted">{r.club}{r.mem ? ' · ' + r.mem : ''}{r.nat && <> <Flag code={r.nat} /></>}</div>{r.err && <div class="warn-text">{r.err}</div>}</td>
              <td>{r.reg && (r.reg.st === 'similar' || r.reg.picked ? <select value={picks[r.line] ?? ''} onChange={e => pick(r.line, (e.target as HTMLSelectElement).value)}>
                  <option value="">{t('fd.x_st.similar')}</option><option value="new">{t('fd.x_new_person')}</option>
                  {(r.reg.cands ?? (r.reg.pid ? [{ pid: r.reg.pid, name: r.reg.name ?? '', year: r.reg.year ?? null, club: r.reg.club ?? '', m: r.reg.m ?? '', why: '' }] : [])).map(c =>
                    <option value={c.pid}>{c.name} {c.year ?? ''} {c.club} {c.m}{c.why ? ' (' + c.why + ')' : ''}</option>)}</select>
                : <span>{t('fd.x_st.' + r.reg.st)}{r.reg.name && r.reg.name !== r.name ? ' – ' + r.reg.name : ''}</span>)}</td>
              <td>{r.pts.map(p => <div title={p.note}>{p.s} {p.v || (p.note ? '–' : 0)}</div>)}</td></tr>)}</tbody></table></div>
        </>}
      </section>
      <section class="card stack">
        <div class="row"><h2 class="grow" style={{ margin: 0 }}>{t('fd.x_rows')}</h2><Button size="small" onClick={() => exp('xlsx')}>XLSX</Button><Button size="small" onClick={() => exp('csv')}>CSV</Button></div>
        {!st.rows.length && <p class="muted">{t('fd.x_no_rows')}</p>}
        {[...byDisc.entries()].map(([d, list]) => <details>
          <summary><b>{DISCS[d] ?? d}</b> ({list.length}) <Button size="small" variant="link" onClick={async () => { if (!await ask(t('fd.x_del_disc', { d }) + '?')) return; try { await call('extDelete', { race_id: id, disc: d as 'S' }); load(); } catch (e) { toastErr(e); } }}>{t('fd.x_del_disc', { d })}</Button></summary>
          <table class="table small"><tbody>{list.map(r => <tr><td>{r.group}</td><td>{r.status || r.place}</td><td>{r.name} {r.year}</td><td>{r.club}</td><td>{r.nat}</td><td>{r.time}</td></tr>)}</tbody></table>
        </details>)}
      </section>
      {st.log.length > 0 && <section class="card stack"><h3>{t('fd.x_log')}</h3>{st.log.map(l => <div class="small">{new Date(l.at * 1000).toLocaleString()} · {l.actor} · {l.action} {l.file} · {l.discs} · {l.rows}{l.skipped ? ` (−${l.skipped})` : ''}</div>)}</section>}
      <section class="card stack"><div><Button variant="danger" onClick={() => setDel(!del)}>{t('fd.x_del')}</Button></div>
        {del && <><p class="small muted">{t('fd.x_del_hint')}</p><div class="row"><Field label={t('fd.confirm_name') + ` („${st.race.name}“)`} name="confirm" value={confirmText} onInput={setConfirmText} />
          <Button variant="danger" onClick={async () => { try { await call('extRaceDelete', { race_id: id, confirm: confirmText }); go('races'); } catch (e) { toastErr(e); } }}>{t('fd.delete')}</Button></div></>}</section>
    </div>
  );
}
