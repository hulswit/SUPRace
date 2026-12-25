import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, t } from '../shared/i18n';
import { ask, Badge, Button, toast, toastErr } from '../shared/ui';

/**
 * 2.9.91 (jako 0.21): Závodníci → Možné duplicity (dvojice osob – sloučit jednu do druhé / nejde o duplicitu)
 * a Kluby → Návrhy ke sloučení (skupiny zápisů téhož klubu – výsledný název, sloučit / nejde o stejný klub).
 */
addTexts({
  'du.tab_all': 'Všichni závodníci', 'du.tab': 'Možné duplicity', 'du.lead': 'Dvojice, které jsou nejspíš stejný člověk: stejné jméno a ročník (nebo ±1, nebo chybí), prohozené jméno a příjmení, podobné křestní jméno (i domácká podoba) nebo příjmení. Dvojice dvou členů s různým členským číslem se nenabízejí.',
  'du.none': 'Žádné možné duplicity.', 'du.more': 'Zobrazeno {n} z {t}.', 'du.race': 'Jen dvojice se závodníky závodu {r}.', 'du.race_all': 'Zobrazit všechny',
  'du.why.same': 'stejné jméno a ročník', 'du.why.year1': 'stejné jméno, ročník ±1', 'du.why.noyear': 'stejné jméno, chybí ročník', 'du.why.swap': 'prohozené jméno a příjmení',
  'du.why.first': 'podobné křestní jméno', 'du.why.last': 'podobné příjmení',
  'du.keep': 'Ponechat tento', 'du.keep_t': 'Druhý záznam se sloučí do tohoto (přihlášky, výsledky a souhlasy se přesunou, chybějící údaje se doplní) a smaže se.',
  'du.not': 'Nejde o duplicitu', 'du.not_done': 'Označeno – dvojice se už nebude nabízet.', 'du.open': 'Otevřít',
  'du.q': 'Sloučit {b} do {a}? Záznam {b} se smaže.', 'du.n': '{n}× v závodech', 'du.acc': 'účet', 'du.member': 'člen', 'du.noyear': 'bez ročníku',
  'cs.title': 'Návrhy ke sloučení', 'cs.lead': 'Kluby, které jsou nejspíš stejný klub (jiná diakritika, „z.s.“, „TJ“, „SK“, „SUP“, pořadí slov, překlep). Vyberte klub, který zůstane, případně upravte jeho název, a sloučte – ostatní se do něj převedou (osoby, trenéři, odkazy pro kluby) a jejich názvy se uloží jako další zápisy, takže se na něj převedou i nové přihlášky a importy.',
  'cs.none': 'Žádné návrhy.', 'cs.target': 'Výsledný název', 'cs.merge': 'Sloučit', 'cs.not': 'Nejde o stejný klub', 'cs.persons': '{p} osob · {e} přihlášek',
  'cs.done': 'Kluby sloučeny – {n} osob v klubu.', 'cs.not_done': 'Označeno – zápisy se už nebudou nabízet ke sloučení.', 'cs.q': 'Sloučit {n} klubů do „{t}“?', 'cs.sel': 'Sloučit vybrané ({n})', 'cs.sel_q': 'Vyberte klub, který zůstane – ostatní se do něj sloučí:',
}, {
  'du.tab_all': 'All athletes', 'du.tab': 'Possible duplicates', 'du.lead': 'Pairs that are probably the same person: same name and year (or ±1, or missing), swapped first and last name, similar first name (incl. nickname) or last name. Two members with different member numbers are not offered.',
  'du.none': 'No possible duplicates.', 'du.more': 'Showing {n} of {t}.', 'du.race': 'Only pairs with athletes of {r}.', 'du.race_all': 'Show all',
  'du.why.same': 'same name and year', 'du.why.year1': 'same name, year ±1', 'du.why.noyear': 'same name, year missing', 'du.why.swap': 'swapped first and last name',
  'du.why.first': 'similar first name', 'du.why.last': 'similar last name',
  'du.keep': 'Keep this one', 'du.keep_t': 'The other record is merged into this one (entries, results and consents move, missing details are filled in) and deleted.',
  'du.not': 'Not a duplicate', 'du.not_done': 'Marked – the pair will not be offered again.', 'du.open': 'Open',
  'du.q': 'Merge {b} into {a}? The record {b} will be deleted.', 'du.n': '{n}× in races', 'du.acc': 'account', 'du.member': 'member', 'du.noyear': 'no year',
  'cs.title': 'Merge suggestions', 'cs.lead': 'Clubs that are probably the same club (accents, “z.s.”, “TJ”, “SK”, “SUP”, word order, typo). Choose the club that stays, edit its name if needed and merge – the others move into it (persons, coaches, club links) and their names are kept as alternative spellings, so new entries and imports map to it too.',
  'cs.none': 'No suggestions.', 'cs.target': 'Resulting name', 'cs.merge': 'Merge', 'cs.not': 'Not the same club', 'cs.persons': '{p} persons · {e} entries',
  'cs.done': 'Clubs merged – {n} persons in the club.', 'cs.not_done': 'Marked – the names will not be suggested again.', 'cs.q': 'Merge {n} clubs into “{t}”?', 'cs.sel': 'Merge selected ({n})', 'cs.sel_q': 'Choose the club that stays – the others are merged into it:',
});

type DP = Ret<'personDupes'>;
type Pn = DP['pairs'][number]['a'];

function Who({ p, onKeep, onOpen }: { p: Pn; onKeep: () => void; onOpen: () => void }) {
  return <div class="du-p">
    <div><b>{p.last_name}</b> {p.first_name} <span class="muted">{p.birth_year ?? t('du.noyear')}</span>
      {p.member && <> <Badge kind="info">{t('du.member')}{p.member_no ? ' ' + p.member_no : ''}</Badge></>}{p.account && <> <Badge kind="good">{t('du.acc')}</Badge></>}</div>
    <div class="small muted">{p.club || '—'} · {t('du.n', { n: p.n })}</div>
    <div class="row"><Button size="small" onClick={onKeep} title={t('du.keep_t')} data-keep={p.last_name + p.first_name}>{t('du.keep')}</Button>
      <Button size="small" variant="link" onClick={onOpen}>{t('du.open')}</Button></div>
  </div>;
}

export function DupesPanel({ race, onOpen, onCount }: { race?: string; onOpen: (id: string) => void; onCount?: (n: number) => void }) {
  const [d, setD] = useState<DP | null>(null);
  const load = () => call('personDupes', race ? { race_id: race } : {}).then(r => { setD(r); if (!race) onCount?.(r.total); }).catch(toastErr);
  useEffect(() => { load(); }, [race]);
  if (!d) return null;
  const keep = async (a: Pn, b: Pn) => {
    if (!await ask(t('du.q', { a: `${a.last_name} ${a.first_name}`, b: `${b.last_name} ${b.first_name}` }))) return;
    try { await call('personMerge', { from: b.id, into: a.id }); toast(t('person.merged')); load(); } catch (e) { toastErr(e); }
  };
  const not = async (a: Pn, b: Pn) => { try { await call('personNotDup', { a: a.id, b: b.id }); toast(t('du.not_done')); load(); } catch (e) { toastErr(e); } };
  return (
    <div class="stack" id="dupes">
      <p class="small muted" style={{ margin: 0 }}>{t('du.lead')}</p>
      {race && <div class="banner small">{t('du.race', { r: d.race })} <a href="#persons/dupes">{t('du.race_all')}</a></div>}
      {!d.pairs.length && <p class="muted">{t('du.none')}</p>}
      {d.total > d.pairs.length && <p class="small muted">{t('du.more', { n: d.pairs.length, t: d.total })}</p>}
      {d.pairs.map(x => <div class="card du-row" data-dup={x.a.last_name}>
        <div class="du-why"><Badge kind={x.why === 'same' ? 'warn' : ''}>{t('du.why.' + x.why)}</Badge></div>
        <div class="du-pair"><Who p={x.a} onKeep={() => keep(x.a, x.b)} onOpen={() => onOpen(x.a.id)} /><span class="du-x" aria-hidden="true">×</span>
          <Who p={x.b} onKeep={() => keep(x.b, x.a)} onOpen={() => onOpen(x.b.id)} /></div>
        <div><Button size="small" onClick={() => not(x.a, x.b)} data-notdup>{t('du.not')}</Button></div>
      </div>)}
    </div>
  );
}

type CS = Ret<'clubSuggest'>;

export function ClubSuggest({ onChanged }: { onChanged: () => void }) {
  const [g, setG] = useState<CS | null>(null);
  const [pick, setPick] = useState<Record<number, string>>({});
  const [name, setName] = useState<Record<number, string>>({});
  const load = () => call('clubSuggest').then(r => { setG(r); setPick({}); setName({}); }).catch(toastErr);
  useEffect(() => { load(); }, []);
  if (!g) return null;
  const merge = async (i: number) => {
    const grp = g[i];
    const into = pick[i] ?? grp.items[0].id;
    const nm = (name[i] ?? grp.items.find(x => x.id === into)!.name).trim();
    if (!await ask(t('cs.q', { n: grp.items.length, t: nm }))) return;
    try { const r = await call('clubMergeGroup', { into, ids: grp.items.map(x => x.id), name: nm }); toast(t('cs.done', { n: r.persons })); load(); onChanged(); } catch (e) { toastErr(e); }
  };
  const not = async (i: number) => { try { await call('clubNotSame', { ids: g[i].items.map(x => x.id) }); toast(t('cs.not_done')); load(); } catch (e) { toastErr(e); } };
  return (
    <section class="card stack" id="club-suggest">
      <h2 style={{ margin: 0 }}>{t('cs.title')} {g.length > 0 && <Badge kind="warn">{g.length}</Badge>}</h2>
      <p class="small muted" style={{ margin: 0 }}>{t('cs.lead')}</p>
      {!g.length && <p class="muted" style={{ margin: 0 }}>{t('cs.none')}</p>}
      {g.map((grp, i) => { const into = pick[i] ?? grp.items[0].id; return (
        <div class="cs-grp stack" data-grp={grp.items[0].name}>
          {grp.items.map(c => <label class="check"><input type="radio" name={'cs' + i} checked={into === c.id} onChange={() => { setPick({ ...pick, [i]: c.id }); setName({ ...name, [i]: c.name }); }} />
            <b>{c.name}</b> <span class="small muted">{t('cs.persons', { p: c.persons, e: c.entries })}{c.aliases.length ? ' · ' + c.aliases.join(', ') : ''}</span></label>)}
          <div class="row"><label class="field"><span class="sr-only">{t('cs.target')}</span>
            <input type="text" maxLength={120} aria-label={t('cs.target')} value={name[i] ?? grp.items.find(x => x.id === into)!.name} onInput={e => setName({ ...name, [i]: (e.target as HTMLInputElement).value })} data-cs-name /></label>
            <Button size="small" variant="primary" onClick={() => merge(i)} data-cs-merge>{t('cs.merge')}</Button>
            <Button size="small" onClick={() => not(i)} data-cs-not>{t('cs.not')}</Button></div>
        </div>); })}
    </section>
  );
}
