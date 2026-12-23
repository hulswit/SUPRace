import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Select, Sheet, toastErr } from '../shared/ui';
import { PageHead } from './shell';

/**
 * Čitelný záznam změn (2.9.8, jako 0.21): kdy, kdo, akce (s odkazem na závod), koho se týká a podrobnosti lidsky –
 * text skládá server (Core/AuditText). Filtr skupin akcí a závodu, načítání starších. Pořadatel vidí záznam svého závodu.
 */
addTexts({
  'au.all': 'Vše', 'au.race': 'Závod', 'au.races_all': 'Všechny závody', 'au.at': 'Kdy', 'au.who': 'Kdo', 'au.action': 'Akce', 'au.detail': 'Podrobnosti',
  'au.full': 'Celý záznam změn závodu', 'au.code': 'Kód akce: {c}',
}, {
  'au.all': 'All', 'au.race': 'Race', 'au.races_all': 'All races', 'au.at': 'When', 'au.who': 'Who', 'au.action': 'Action', 'au.detail': 'Details',
  'au.full': 'Full race change log', 'au.code': 'Action code: {c}',
});

type Res = Ret<'auditList'>;
type Item = Res['items'][number];
const fmtTs = (s: number) => new Date(s * 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { day: 'numeric', month: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' });

/** Tabulka záznamů s filtrem. raceId = jen jeden závod (bez výběru závodu a odkazů na závod). */
export function AuditTable({ raceId, compact = false }: { raceId?: string; compact?: boolean }) {
  const [items, setItems] = useState<Item[] | null>(null);
  const [more, setMore] = useState(false);
  const [groups, setGroups] = useState<Res['groups']>([]);
  const [group, setGroup] = useState('');
  const [race, setRace] = useState(raceId ?? '');
  const [races, setRaces] = useState<[string, string][]>([]);
  const [busy, setBusy] = useState(false);
  const load = async (before?: string) => {
    setBusy(true);
    try {
      const r = await call('auditList', { limit: 50, group, ...(race ? { race_id: race } : {}), ...(before ? { before } : {}) });
      setItems(before ? [...(items ?? []), ...r.items] : r.items); setMore(r.more); setGroups(r.groups);
    } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  useEffect(() => { load(); }, [group, race]);
  useEffect(() => {
    if (!raceId) call('racesList', {}).then(r => setRaces(r.map(x => [x.id, x.name] as [string, string]))).catch(() => {});
  }, []);
  return (
    <div class="stack" id="audit-box">
      <div class="row">
        <div class="chips" role="tablist" id="au-groups">
          {[{ key: '', label: t('au.all') }, ...groups].map(g => <button type="button" role="tab" class={'chip' + (group === g.key ? ' on' : '')} aria-selected={group === g.key} data-g={g.key} onClick={() => setGroup(g.key)}>{g.label}</button>)}
        </div>
        {!raceId && <><span class="grow" /><Select label="" name="au_race" value={race} onInput={setRace} options={[['', t('au.races_all')], ...races]} /></>}
      </div>
      {items && !items.length && <p class="muted">{t('audit.empty')}</p>}
      {items && items.length > 0 && <div class="tablewrap"><table class="table audit" id="audit">
        <thead><tr><th>{t('au.at')}</th><th>{t('au.who')}</th><th>{t('au.action')}</th><th>{t('au.detail')}</th></tr></thead>
        <tbody>{items.map(r => <tr key={r.id} data-action={r.action}>
          <td class="small muted nowrap">{fmtTs(r.at)}</td>
          <td class="small">{r.actor_name}</td>
          <td><b title={t('au.code', { c: r.action })}>{r.label}</b>{r.subject && <div class="small">{r.subject}</div>}
            {!raceId && !compact && r.race_id && r.race_name && <div class="small"><a href={`#race/${r.race_id}`}>{r.race_name}</a></div>}</td>
          <td class="small au-text">{r.text}</td>
        </tr>)}</tbody></table></div>}
      {more && <div><Button size="small" busy={busy} onClick={() => items && load(items[items.length - 1].id)} id="au-more">{t('audit.more')}</Button></div>}
    </div>
  );
}

export function AuditView() {
  return <div class="stack"><PageHead title={t('nav.audit')} /><section class="card"><AuditTable /></section></div>;
}

/** Celý záznam jednoho závodu v okně (přehled závodu – i pro pořadatele bez práv správce). */
export function RaceAuditSheet({ raceId, onClose }: { raceId: string; onClose: () => void }) {
  return <Sheet title={t('au.full')} onClose={onClose} wide><AuditTable raceId={raceId} compact /></Sheet>;
}
