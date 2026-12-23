// Startovní čísla závodu (2.9.65): čísla federace se stálými čísly, nebo vlastní čísla s rozsahem pro každou sadu (kategorie / pohlaví).
import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, fieldErrors, toast, toastErr } from '../shared/ui';
import { type Race } from './races';

addTexts({
  'bb.title': 'Startovní čísla', 'bb.mode': 'Čísla',
  'bb.fed': 'Čísla federace se stálými čísly', 'bb.fed_t': 'Každá sada čísel se čísluje od 1 (čísla se v různých sadách opakují). Závodník se stálým číslem (Závodníci → karta závodníka) ho dostane sám; stálá čísla ostatních se nikomu jinému nepřidělí.',
  'bb.own': 'Vlastní čísla', 'bb.own_t': 'Stálá čísla se nepoužijí. Pro každou sadu (kategorie a pohlaví) zadejte, od kterého čísla začíná, případně do kterého smí jít – podle toho se čísla přidělují (Registrace → Přidělit čísla) a kontroluje se, jestli má závodník platné číslo. Sada bez rozsahu se čísluje od 1 jako dosud.',
  'bb.set': 'Sada čísel', 'bb.cats': 'Kategorie', 'bb.n': 'Přihlášeno', 'bb.max': 'Nejvyšší číslo', 'bb.res': 'Stálá čísla', 'bb.from': 'Od', 'bb.to': 'Do', 'bb.bad': 'Neplatná',
  'bb.save': 'Uložit', 'bb.saved': 'Uloženo.', 'bb.overlap': 'Rozsahy sad {a} a {b} se překrývají – stejné číslo může dostat závodník v obou.',
  'bb.hint_assign': 'Čísla se přidělují v Registraci tlačítkem Přidělit čísla (jen přihláškám bez čísla, dosavadní čísla se nemění). Neplatná čísla jsou v Registraci označená ⚠.',
}, {
  'bb.title': 'Start numbers', 'bb.mode': 'Numbers',
  'bb.fed': 'Federation numbers with permanent numbers', 'bb.fed_t': 'Each number set starts at 1 (numbers repeat across sets). An athlete with a permanent number (Athletes → athlete card) gets it automatically; other athletes’ permanent numbers are never given to anyone else.',
  'bb.own': 'Own numbers', 'bb.own_t': 'Permanent numbers are not used. For each set (category and gender) enter the first number and optionally the last one – numbers are assigned accordingly (Registration → Assign numbers) and checked for validity. A set without a range starts at 1 as before.',
  'bb.set': 'Number set', 'bb.cats': 'Categories', 'bb.n': 'Entered', 'bb.max': 'Highest number', 'bb.res': 'Permanent numbers', 'bb.from': 'From', 'bb.to': 'To', 'bb.bad': 'Invalid',
  'bb.save': 'Save', 'bb.saved': 'Saved.', 'bb.overlap': 'Ranges of sets {a} and {b} overlap – the same number may be given in both.',
  'bb.hint_assign': 'Numbers are assigned in Registration with Assign numbers (only entries without a number; existing numbers stay). Invalid numbers are marked ⚠ in Registration.',
});

type D = Ret<'raceBibs'>;

export function BibsSettings({ race, onSaved }: { race: Race; onSaved: () => void }) {
  const [d, setD] = useState<D | null>(null);
  const [mode, setMode] = useState<'fed' | 'own'>('fed');
  const [rg, setRg] = useState<Record<string, { from: string; to: string }>>({});
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const load = () => call('raceBibs', { race_id: race.id }).then(x => {
    setD(x); setMode(x.mode);
    setRg(Object.fromEntries(race.groups.map(g => { const r = x.ranges[g.id]; return [g.id, { from: r?.from != null ? String(r.from) : '', to: r?.to != null ? String(r.to) : '' }]; })));
  }).catch(toastErr);
  useEffect(() => { load(); }, [race.id]);
  if (!d) return null;
  const gname = (g: Race['groups'][number]) => (lang.value === 'en' && g.name_en) || g.name;
  const cats = (gid: string) => race.categories.filter(c => c.group_id === gid).map(c => (lang.value === 'en' && c.name_en) || c.name).join(', ');
  const num = (s: string) => s.trim() === '' ? null : Math.max(1, parseInt(s, 10) || 1);
  // překryvy rozsahů (jen upozornění)
  const overlaps: string[] = [];
  if (mode === 'own') {
    const rs = race.groups.map(g => ({ g, a: num(rg[g.id]?.from ?? '') ?? 1, b: num(rg[g.id]?.to ?? '') ?? Infinity })).filter(x => rg[x.g.id]?.from || rg[x.g.id]?.to);
    for (let i = 0; i < rs.length; i++) for (let j = i + 1; j < rs.length; j++)
      if (rs[i].a <= rs[j].b && rs[j].a <= rs[i].b) overlaps.push(t('bb.overlap', { a: gname(rs[i].g), b: gname(rs[j].g) }));
  }
  const save = async () => {
    setBusy(true); setErrs({});
    try {
      await call('raceBibsSave', { race_id: race.id, mode, ranges: race.groups.map(g => ({ group_id: g.id, from: num(rg[g.id]?.from ?? ''), to: num(rg[g.id]?.to ?? '') })) });
      toast(t('bb.saved')); await load(); onSaved();
    } catch (e) { setErrs(fieldErrors(e)); toastErr(e); } finally { setBusy(false); }
  };
  const stat = Object.fromEntries(d.sets.map(s => [s.group_id, s]));
  return (
    <section class="card stack" id="bibs-settings">
      <h2 style={{ margin: 0 }}>{t('bb.title')}</h2>
      <div class="stack" role="radiogroup" aria-label={t('bb.mode')}>
        {(['fed', 'own'] as const).map(m => <label class={'optcard' + (mode === m ? ' on' : '')}>
          <input type="radio" name="bibs_mode" value={m} checked={mode === m} onChange={() => setMode(m)} data-mode={m} />
          <span><b>{t('bb.' + m)}</b><br /><small class="muted">{t('bb.' + m + '_t')}</small></span></label>)}
      </div>
      <div class="tablewrap">
        <table class="table" id="bibs-sets">
          <thead><tr><th>{t('bb.set')}</th><th class="hide-s">{t('bb.cats')}</th><th class="num">{t('bb.n')}</th><th class="num">{t('bb.max')}</th>
            {mode === 'fed' ? <th class="num">{t('bb.res')}</th> : <><th>{t('bb.from')}</th><th>{t('bb.to')}</th></>}<th class="num">{t('bb.bad')}</th></tr></thead>
          <tbody>{race.groups.map(g => {
            const s = stat[g.id];
            const r = rg[g.id] ?? { from: '', to: '' };
            return <tr data-set={g.name}>
              <td class="nowrap"><span class="swatch-s" style={{ background: g.color }} /> <b>{gname(g)}</b></td>
              <td class="hide-s small muted">{cats(g.id)}</td>
              <td class="num">{s?.entries ?? 0}</td><td class="num">{s?.max ?? '–'}</td>
              {mode === 'fed' ? <td class="num">{s?.reserved || <span class="muted">–</span>}</td>
                : <><td><input type="number" min={1} max={99999} inputMode="numeric" class="w-num" aria-label={`${gname(g)} – ${t('bb.from')}`} name={'from_' + g.name} placeholder="1"
                    value={r.from} onInput={e => setRg({ ...rg, [g.id]: { ...r, from: (e.target as HTMLInputElement).value } })} /></td>
                  <td><input type="number" min={1} max={99999} inputMode="numeric" class="w-num" aria-label={`${gname(g)} – ${t('bb.to')}`} name={'to_' + g.name} placeholder="…"
                    value={r.to} onInput={e => setRg({ ...rg, [g.id]: { ...r, to: (e.target as HTMLInputElement).value } })} />
                    {errs['r_' + g.id] && <small class="err">{errs['r_' + g.id]}</small>}</td></>}
              <td class="num">{s?.bad ? <b class="bad-text">⚠ {s.bad}</b> : <span class="muted">0</span>}</td>
            </tr>;
          })}</tbody>
        </table>
      </div>
      {overlaps.map(o => <p class="banner warn small" style={{ margin: 0 }}>{o}</p>)}
      <p class="muted small" style={{ margin: 0 }}>{t('bb.hint_assign')}</p>
      <div class="actions"><span class="grow" /><Button variant="primary" busy={busy} onClick={save} id="bibs-save">{t('bb.save')}</Button></div>
    </section>
  );
}
