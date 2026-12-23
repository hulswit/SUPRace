import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, t } from '../shared/i18n';
import { Button, Check, Field, fieldErrors, Select, Sheet, toast, toastErr } from '../shared/ui';
import type { Race } from './races';
import { PageHead } from './shell';
import { Icon } from './icons';
import { nm, openEntry, ResFlag } from './kit';

/** Soutěž klubů (2.7.0, pravidla 0.21): soupisky klubů, pořadí s rozpisem, nastavení. */
addTexts({
  'cu.title': 'Soutěž klubů', 'cu.n_clubs': '{n} klubů', 'cu.add': '+ Přidat klub', 'cu.off': 'V tomto závodě není soutěž klubů zapnutá.', 'cu.to_settings': 'Zapnout v Nastavení →',
  'cu.club': 'Klub', 'cu.roster': 'Soupiska', 'cu.members': 'Závodníci', 'cu.edit': 'Upravit soupisku', 'cu.remove': 'Odebrat', 'cu.removed': 'Soupiska odebrána.', 'cu.saved': 'Soupiska uložena.',
  'cu.others': 'Kluby závodu bez soupisky', 'cu.pick': 'Vyberte klub', 'cu.roster_of': 'Soupiska – {c}', 'cu.sel': 'Vybráno {n} z {m}', 'cu.no_cand': 'Klub nemá v závodě žádné přihlášené.',
  'cu.rules': 'Pravidla', 'cu.r_closed': 'uzavřená soutěž – jen závodníci {n}, body z redukovaného pořadí', 'cu.r_open': 'otevřená soutěž – všichni závodníci, úplné pořadí',
  'cu.r_text': 'Disciplíny {d}; kategorie {g}. Body = umístění v kategorii (1. místo = {f}); DNF / DSQ = počet startujících; DNS = nejvyšší počet přihlášených kategorie. Z každé disciplíny se počítá {c} nejlepších výsledků; z méně než {k} kategorií nebo méně výsledků = {x} bodů za každý chybějící. Soupiska nejvýš {m}, do pořadí klub s aspoň {min} startujícími. Nejnižší součet vyhrává, při shodě víc lepších výsledků.',
  'cu.standings': 'Pořadí', 'cu.total': 'Celkem', 'cu.prov': 'průběžné', 'cu.started': '{r} na soupisce · {s} startujících', 'cu.out': 'mimo', 'cu.few': 'méně než {n} startující',
  'cu.detail': 'Kliknutím na klub zobrazíte rozpis; přeškrtnuté výsledky se nezapočítaly.', 'cu.fill_cat': 'náhrada – chybí kategorie', 'cu.fill_res': 'náhrada – chybí výsledek', 'cu.pending': 'čeká na výsledek',
  'cu.s_on': 'Vypsat soutěž klubů', 'cu.s_mode': 'Druh soutěže', 'cu.s_closed': 'Uzavřená (jen jeden stát)', 'cu.s_open': 'Otevřená (všichni)', 'cu.s_nat': 'Stát uzavřené soutěže',
  'cu.s_nat_hint': 'Prázdné = výchozí stát ({n}).', 'cu.s_discs': 'Disciplíny', 'cu.s_groups': 'Kategorie', 'cu.s_max': 'Max. členů na soupisce', 'cu.s_min': 'Min. startujících pro pořadí',
  'cu.s_count': 'Započítat výsledků z disciplíny', 'cu.s_cats': 'Z různých kategorií (aspoň)', 'cu.s_fill': 'Náhradní body', 'cu.s_first': 'Body za 1. místo', 'cu.s_saved': 'Nastavení uloženo.',
}, {
  'cu.title': 'Club cup', 'cu.n_clubs': '{n} clubs', 'cu.add': '+ Add club', 'cu.off': 'The club cup is not enabled for this race.', 'cu.to_settings': 'Enable in Settings →',
  'cu.club': 'Club', 'cu.roster': 'Roster', 'cu.members': 'Competitors', 'cu.edit': 'Edit roster', 'cu.remove': 'Remove', 'cu.removed': 'Roster removed.', 'cu.saved': 'Roster saved.',
  'cu.others': 'Race clubs without a roster', 'cu.pick': 'Choose a club', 'cu.roster_of': 'Roster – {c}', 'cu.sel': '{n} of {m} selected', 'cu.no_cand': 'The club has no entries in this race.',
  'cu.rules': 'Rules', 'cu.r_closed': 'closed cup – only {n} competitors, points from the reduced ranking', 'cu.r_open': 'open cup – all competitors, full ranking',
  'cu.r_text': 'Events {d}; categories {g}. Points = place in category (1st = {f}); DNF / DSQ = number of starters; DNS = the highest entry count of the category. The best {c} results per event count; results from fewer than {k} categories or fewer results = {x} points for each missing one. Roster at most {m}, a club needs at least {min} starters. The lowest total wins, ties go to more better results.',
  'cu.standings': 'Standings', 'cu.total': 'Total', 'cu.prov': 'provisional', 'cu.started': '{r} on roster · {s} starters', 'cu.out': 'out', 'cu.few': 'fewer than {n} starters',
  'cu.detail': 'Click a club for the breakdown; struck results did not count.', 'cu.fill_cat': 'substitute – missing category', 'cu.fill_res': 'substitute – missing result', 'cu.pending': 'waiting for result',
  'cu.s_on': 'Hold a club cup', 'cu.s_mode': 'Type', 'cu.s_closed': 'Closed (one country)', 'cu.s_open': 'Open (everyone)', 'cu.s_nat': 'Country of the closed cup',
  'cu.s_nat_hint': 'Empty = default country ({n}).', 'cu.s_discs': 'Events', 'cu.s_groups': 'Categories', 'cu.s_max': 'Max. roster size', 'cu.s_min': 'Min. starters to rank',
  'cu.s_count': 'Results counted per event', 'cu.s_cats': 'From different categories (at least)', 'cu.s_fill': 'Substitute points', 'cu.s_first': 'Points for 1st place', 'cu.s_saved': 'Settings saved.',
});

type St = Ret<'cupState'>;
type Cand = Ret<'cupCandidates'>[number];

export function CupTab({ race }: { race: Race }) {
  const [st, setSt] = useState<St | null>(null);
  const [edit, setEdit] = useState<{ id: string; name: string } | null>(null);
  const [adding, setAdding] = useState(false);
  const load = () => call('cupState', { race_id: race.id }).then(setSt).catch(toastErr);
  useEffect(() => { load(); }, [race.id]);
  if (!st) return <PageHead title={t('cu.title')} />;
  const remove = async (id: string) => { try { await call('cupTeamSave', { race_id: race.id, club_id: id, ids: [] }); toast(t('cu.removed')); load(); } catch (e) { toastErr(e); } };
  const P = st.people;
  return (
    <div class="stack" id="cup">
      <PageHead title={t('cu.title')} sub={t('cu.n_clubs', { n: st.teams.length })}>
        {st.cfg.on && <Button variant="primary" onClick={() => setAdding(true)} id="cup-add" disabled={!st.other_clubs.length}>{t('cu.add')}</Button>}
      </PageHead>
      {!st.cfg.on && <div class="banner warn">{t('cu.off')} <a href={`#race/${race.id}/settings/cup`}>{t('cu.to_settings')}</a></div>}
      {st.cfg.on && <>
        <Rules st={st} />
        <div class="card tablewrap">
          <table class="table" id="cup-teams">
            <thead><tr><th>{t('cu.club')}</th><th class="num">{t('cu.roster')}</th><th>{t('cu.members')}</th><th /></tr></thead>
            <tbody>{st.teams.map(tm => (
              <tr data-club={tm.club}>
                <td><b>{tm.club}</b></td>
                <td class="num mono">{tm.ids.length}/{st.cfg.max}</td>
                <td class="small">{tm.ids.map((id, i) => <>{i > 0 && ' · '}<span class="nowrap"><b class="mono">{P[id]?.bib ?? ''}</b> <button type="button" class="racer-n" onClick={() => { openEntry.value = id; }}>{nm(P[id]?.first, P[id]?.last)}</button> <span class="muted">{shortCat(P[id]?.cat ?? '')}</span></span></>)}</td>
                <td class="nowrap"><Button size="small" onClick={() => setEdit({ id: tm.club_id, name: tm.club })}>{t('cu.edit')}</Button> <Button size="small" class="danger-o" onClick={() => remove(tm.club_id)}>{t('cu.remove')}</Button></td>
              </tr>))}</tbody>
          </table>
          {st.other_clubs.length > 0 && <p class="small muted pad">{t('cu.others')}: {st.other_clubs.map(c => c.club).join(', ')}</p>}
        </div>
        {st.result && <CupStandings st={st} />}
      </>}
      {adding && <Sheet title={t('cu.pick')} onClose={() => setAdding(false)}>
        <div class="suggest">{st.other_clubs.map(c => <button onClick={() => { setAdding(false); setEdit({ id: c.club_id, name: c.club }); }}>{c.club} <small class="muted">({c.n})</small></button>)}</div>
      </Sheet>}
      {edit && <RosterSheet race={race} club={edit} max={st.cfg.max} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); load(); }} />}
    </div>
  );
}

const shortCat = (c: string) => c.replace(/^.*– /, '');

function Rules({ st }: { st: St }) {
  const c = st.cfg;
  return (
    <p class="note small" id="cup-rules"><b>{t('cu.rules')}:</b> {c.mode === 'closed' ? t('cu.r_closed', { n: st.nat }) : t('cu.r_open')}. {t('cu.r_text', {
      d: c.discs.filter(d => st.discs.includes(d)).join(', '), g: c.groups.join(', '), f: c.first, c: c.count, k: c.cats, x: c.fill, m: c.max, min: c.min })}</p>
  );
}

function RosterSheet({ race, club, max, onClose, onSaved }: { race: Race; club: { id: string; name: string }; max: number; onClose: () => void; onSaved: () => void }) {
  const [cand, setCand] = useState<Cand[] | null>(null);
  const [sel, setSel] = useState<string[]>([]);
  const [busy, setBusy] = useState(false);
  useEffect(() => { call('cupCandidates', { race_id: race.id, club_id: club.id }).then(c => { setCand(c); setSel(c.filter(x => x.on).map(x => x.id)); }).catch(toastErr); }, []);
  const save = async () => {
    setBusy(true);
    try { await call('cupTeamSave', { race_id: race.id, club_id: club.id, ids: sel }); toast(t('cu.saved')); onSaved(); } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  return (
    <Sheet title={t('cu.roster_of', { c: club.name })} onClose={onClose} wide>
      <div class="stack" id="cup-roster">
        <p class={'small ' + (sel.length > max ? 'warn-text' : 'muted')}>{t('cu.sel', { n: sel.length, m: max })}</p>
        {cand && !cand.length && <p class="muted">{t('cu.no_cand')}</p>}
        {cand?.map(c => (
          <label class={'check rost' + (c.why ? ' off' : '')}>
            <input type="checkbox" disabled={!!c.why} checked={sel.includes(c.id)} onChange={e => setSel((e.target as HTMLInputElement).checked ? [...sel, c.id] : sel.filter(x => x !== c.id))} />
            <b class="mono">{c.bib ?? '–'}</b> <span class="grow">{c.last} {c.first} <small class="muted">{c.cat} · {c.discs.join(' ')}</small></span>{c.why && <small class="muted">{c.why}</small>}
          </label>
        ))}
        <div class="actions"><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" busy={busy} onClick={save} id="cup-roster-save">{t('save')}</Button></div>
      </div>
    </Sheet>
  );
}

function CupStandings({ st }: { st: St }) {
  const r = st.result!;
  const [open, setOpen] = useState('');
  const P = st.people;
  const discs = r.cfg.discs;
  return (
    <div class="card stack" id="cup-standings">
      <div class="row"><h2 class="display-s grow">{t('cu.standings')}</h2><ResFlag complete={r.complete} /></div>
      <div class="tablewrap"><table class="table">
        <thead><tr><th class="num">{t('rx.rank')}</th><th>{t('cu.club')}</th>{discs.map(d => <th class="num">{d === 'L' ? 'LD' : d}</th>)}<th class="num">{t('cu.total')}</th></tr></thead>
        <tbody>{r.clubs.map(c => <>
          <tr class={'click' + (c.rank !== null && c.rank <= 3 ? ' pod p' + c.rank : '') + (c.eligible ? '' : ' off')} onClick={() => setOpen(open === c.club_id ? '' : c.club_id)} data-cup={c.club}>
            <td class="num mono"><b>{c.rank !== null ? c.rank + '.' : t('cu.out')}</b></td>
            <td><b>{c.club}</b><div class="small muted">{t('cu.started', { r: c.members.length, s: c.started })}</div></td>
            {discs.map(d => <td class="num mono">{c.discs[d]?.sum}{c.discs[d]?.pending ? '*' : ''}</td>)}
            <td class="num mono"><b class="big">{c.eligible ? c.total : ''}</b>{!c.eligible && <small class="muted">{t('cu.few', { n: r.cfg.min })}</small>}</td>
          </tr>
          {open === c.club_id && <tr class="detail"><td /><td colSpan={discs.length + 2}>
            <div class="cupdet">{discs.map(d => { const D = c.discs[d]; return D && <div><b>{d === 'L' ? 'LD' : d}</b> <span class="mono">= {D.sum}</span>
              <ul class="plain small">{D.items.map(it => <li class={it.counted ? '' : 'struck'}><span class="mono">{it.pts}</span> · {nm(P[it.id]?.first, P[it.id]?.last)} <span class="muted">{shortCat(it.cat)} · {it.status || (it.place + '.')}{it.prov ? '*' : ''}</span></li>)}
                {Array.from({ length: D.fills }, (_, i) => <li><span class="mono">{r.cfg.fill}</span> · <i>{i < D.miss_cats ? t('cu.fill_cat') : t('cu.fill_res')}</i></li>)}
                {D.pending && <li class="muted">… {t('cu.pending')}</li>}</ul></div>; })}</div>
          </td></tr>}
        </>)}</tbody>
      </table></div>
      <p class="small muted">{t('cu.detail')}</p>
    </div>
  );
}

/** Soutěž klubů ve Výsledcích. */
export function CupResults({ race }: { race: Race }) {
  const [st, setSt] = useState<St | null>(null);
  useEffect(() => { call('cupState', { race_id: race.id }).then(setSt).catch(() => {}); }, [race.id]);
  if (!st?.result) return null;
  return <div class="stack"><h2 class="display-s"><Icon name="cup" size={20} /> {t('cu.title')}</h2><CupStandings st={st} /></div>;
}

/** Nastavení → Soutěž klubů. */
export function CupSettings({ race, onSaved }: { race: Race; onSaved: () => void }) {
  const [st, setSt] = useState<St | null>(null);
  const [f, setF] = useState<St['cfg'] | null>(null);
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  useEffect(() => { call('cupState', { race_id: race.id }).then(s => { setSt(s); setF(s.cfg); }).catch(toastErr); }, [race.id]);
  if (!st || !f) return null;
  const num = (k: 'max' | 'min' | 'count' | 'cats' | 'fill' | 'first') => <Field label={t('cu.s_' + k)} name={'cup_' + k} type="number" value={String(f[k])} error={errs[k]}
    onInput={v => setF({ ...f, [k]: Math.max(0, parseInt(v) || 0) })} />;
  const toggle = <T extends string>(list: T[], v: T) => list.includes(v) ? list.filter(x => x !== v) : [...list, v];
  const groups = [...new Set([...st.cats, ...f.groups])];
  const save = async () => {
    setBusy(true); setErrs({});
    try { const c = await call('cupCfgSave', { race_id: race.id, ...f }); setF(c); toast(t('cu.s_saved')); onSaved(); }
    catch (e) { setErrs(fieldErrors(e)); toastErr(e); } finally { setBusy(false); }
  };
  return (
    <div class="card stack" id="cup-cfg">
      <h3>{t('cu.title')}</h3>
      <Check label={t('cu.s_on')} checked={f.on} onChange={v => setF({ ...f, on: v })} name="cup_on" />
      {f.on && <>
        <div class="grid2">
          <Select label={t('cu.s_mode')} name="cup_mode" value={f.mode} onInput={v => setF({ ...f, mode: v as 'open' })} options={[['closed', t('cu.s_closed')], ['open', t('cu.s_open')]]} />
          {f.mode === 'closed' && <Field label={t('cu.s_nat')} name="cup_nat" value={f.nat} placeholder={st.home_nat} hint={t('cu.s_nat_hint', { n: st.home_nat })} error={errs.nat} onInput={v => setF({ ...f, nat: v.toUpperCase() })} maxLength={3} />}
        </div>
        <fieldset class="field"><span>{t('cu.s_discs')}</span><div class="chips">{(['S', 'T', 'L'] as const).map(d => <button type="button" class={'chip' + (f.discs.includes(d) ? ' on' : '')} aria-pressed={f.discs.includes(d)}
          disabled={!st.discs.includes(d)} onClick={() => setF({ ...f, discs: toggle(f.discs, d) })}>{d === 'L' ? 'Long distance' : d === 'S' ? 'Sprint' : 'Technical'}</button>)}</div>
          {errs.discs && <small class="err">{errs.discs}</small>}</fieldset>
        <fieldset class="field"><span>{t('cu.s_groups')}</span><div class="chips">{groups.map(g => <button type="button" class={'chip' + (f.groups.includes(g) ? ' on' : '')} aria-pressed={f.groups.includes(g)}
          onClick={() => setF({ ...f, groups: toggle(f.groups, g) })}>{g}</button>)}</div>{errs.groups && <small class="err">{errs.groups}</small>}</fieldset>
        <div class="grid3">{num('max')}{num('min')}{num('count')}{num('cats')}{num('fill')}{num('first')}</div>
      </>}
      <div><Button variant="primary" busy={busy} onClick={save} id="cup-cfg-save">{t('save')}</Button></div>
    </div>
  );
}
