// Účet závodníka → Ranking (2.9.14, jako 0.21 ucet.php#/ranking): žádost o započítání závodu mimo federaci do rankingu s výsledkovou listinou,
// přehled žádostí (čeká / schváleno s body / zamítnuto s důvodem), zrušení otevřené žádosti.
import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Field, fieldErrors, Select, TextArea, toast, toastErr } from '../shared/ui';
import { fmtDate } from './common';

addTexts({
  'rq.title': 'Žádosti o započítání do rankingu', 'rq.lead': 'Závod mimo federaci (např. v zahraničí) se do rankingu započítá po schválení správcem. Doložte výsledkovou listinu nebo odkaz na výsledky. Započítávají se závody od {d} (období {w} týdnů).',
  'rq.new': '+ Nová žádost', 'rq.race': 'Název závodu', 'rq.date': 'Datum závodu', 'rq.place': 'Místo', 'rq.disc': 'Disciplína', 'rq.cat': 'Kategorie', 'rq.place_no': 'Umístění v kategorii',
  'rq.starters': 'Startujících v kategorii', 'rq.file': 'Výsledková listina (PDF, JPG nebo PNG, nejvýš 2,5 MB)', 'rq.url': 'Odkaz na výsledky', 'rq.url_hint': 'Stačí soubor, nebo odkaz.', 'rq.note': 'Poznámka pro správce',
  'rq.send': 'Odeslat žádost', 'rq.sent': 'Žádost je odeslaná – správce ji posoudí.', 'rq.none': 'Zatím žádná žádost.', 'rq.cancel': 'Zrušit žádost', 'rq.cancelled_ok': 'Žádost je zrušená.',
  'rq.st_open': 'čeká na schválení', 'rq.st_approved': 'schváleno', 'rq.st_rejected': 'zamítnuto', 'rq.st_cancelled': 'zrušeno', 'rq.pts': 'hodnota závodu {v} · {p} bodů',
  'rq.answer': 'Odpověď správce', 'rq.big': 'Soubor je příliš velký – nejvýš 2,5 MB.', 'rq.no_person': 'Účet zatím není propojený se závodníkem v evidenci – žádost půjde podat po propojení.',
  'rq.back': 'Zpět', 'rq.choose': '– vyberte –', 'rq.of': 'z {n}', 'rq.doc': 'doklad', 'rq.link': 'odkaz',
}, {
  'rq.title': 'Requests to count a race towards the ranking', 'rq.lead': 'A race outside the federation (e.g. abroad) counts towards the ranking once approved by the administrator. Attach the results sheet or a link to the results. Races from {d} count (period of {w} weeks).',
  'rq.new': '+ New request', 'rq.race': 'Race name', 'rq.date': 'Race date', 'rq.place': 'Place', 'rq.disc': 'Event', 'rq.cat': 'Category', 'rq.place_no': 'Place in category',
  'rq.starters': 'Starters in category', 'rq.file': 'Results sheet (PDF, JPG or PNG, up to 2.5 MB)', 'rq.url': 'Link to results', 'rq.url_hint': 'A file or a link is enough.', 'rq.note': 'Note for the administrator',
  'rq.send': 'Send request', 'rq.sent': 'The request has been sent – the administrator will review it.', 'rq.none': 'No requests yet.', 'rq.cancel': 'Cancel request', 'rq.cancelled_ok': 'The request has been cancelled.',
  'rq.st_open': 'awaiting approval', 'rq.st_approved': 'approved', 'rq.st_rejected': 'rejected', 'rq.st_cancelled': 'cancelled', 'rq.pts': 'race value {v} · {p} points',
  'rq.answer': 'Administrator’s answer', 'rq.big': 'The file is too large – up to 2.5 MB.', 'rq.no_person': 'Your account is not linked to a competitor yet – you can send a request once it is linked.',
  'rq.back': 'Back', 'rq.choose': '– choose –', 'rq.of': 'of {n}', 'rq.doc': 'document', 'rq.link': 'link',
});

export const DISCS: [string, string][] = [['S', 'Sprint'], ['T', 'Technical race'], ['L', 'Long distance'], ['PS', 'Prone Sprint'], ['PT', 'Prone Technical'], ['PL', 'Prone Long']];
export const RQ_CATS = ['Open', 'Sport', 'Děti', 'ParaSup'];
const catName = (c: string) => lang.value === 'en' ? ({ 'Děti': 'Kids' } as Record<string, string>)[c] ?? c : c;
export const discName = (d: string) => DISCS.find(x => x[0] === d)?.[1] ?? d;
type Mine = Ret<'racerRankReqs'>;
type Req = Mine['list'][number];
const KIND: Record<string, string> = { open: 'warn', approved: 'good', rejected: 'bad', cancelled: '' };

export function RankReqs() {
  const [d, setD] = useState<Mine | null>(null);
  const [open, setOpen] = useState(false);
  useEffect(() => { call('racerRankReqs').then(setD).catch(toastErr); }, []);
  if (!d) return <p class="muted">…</p>;
  return <section class="card stack" id="rq">
    <h2>{t('rq.title')}</h2>
    <p class="small muted" style={{ margin: 0 }}>{t('rq.lead', { d: fmtDate(d.from), w: d.weeks })}</p>
    {!d.can ? <p class="banner warn">{t('rq.no_person')}</p> : open ? <ReqForm d={d} onDone={x => { setD(x); setOpen(false); }} onCancel={() => setOpen(false)} />
      : <div><Button variant="primary" onClick={() => setOpen(true)} id="rq-new">{t('rq.new')}</Button></div>}
    {!d.list.length ? <p class="muted small">{t('rq.none')}</p> : <ul class="acc-list" id="rq-list">{d.list.map(q => <ReqItem q={q} onChange={setD} />)}</ul>}
  </section>;
}

function ReqItem({ q, onChange }: { q: Req; onChange: (d: Mine) => void }) {
  const [busy, setBusy] = useState(false);
  const cancel = async () => { setBusy(true); try { onChange(await call('racerRankReqCancel', { id: q.id })); toast(t('rq.cancelled_ok')); } catch (e) { toastErr(e); } finally { setBusy(false); } };
  return <li class="stack" data-rq={q.id} style={{ gap: '4px' }}>
    <div class="row"><b class="grow">{q.race}</b><span class={'badge ' + (KIND[q.status] ?? '')}>{t('rq.st_' + q.status)}</span></div>
    <div class="small muted">{fmtDate(q.date)}{q.place ? ' · ' + q.place : ''} · {discName(q.disc)} · {catName(q.category)} · {q.place_no}.{q.starters ? ' ' + t('rq.of', { n: q.starters }) : ''}
      {q.has_file ? ' · 📎 ' + t('rq.doc') : ''}{q.url ? <> · <a href={q.url} target="_blank" rel="noopener noreferrer">{t('rq.link')}</a></> : null}</div>
    {q.status === 'approved' && q.value !== null && <div class="small"><b>{t('rq.pts', { v: q.value, p: q.pts ?? 0 })}</b></div>}
    {q.answer && <div class="small">{t('rq.answer')}: {q.answer}</div>}
    {q.status === 'open' && <div><Button size="small" busy={busy} onClick={cancel} data-rq-cancel={q.id}>{t('rq.cancel')}</Button></div>}
  </li>;
}

function ReqForm({ d, onDone, onCancel }: { d: Mine; onDone: (d: Mine) => void; onCancel: () => void }) {
  const today = new Date().toISOString().slice(0, 10);
  const [f, setF] = useState({ race_name: '', date_from: '', place: '', disc: '', category: '', place_no: '', starters: '', result_url: '', note: '' });
  const [file, setFile] = useState<{ data: string; name: string } | null>(null);
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof f) => (v: string) => setF({ ...f, [k]: v });
  const pick = (fl?: File) => {
    if (!fl) { setFile(null); return; }
    if (fl.size > 2_621_440) { setErrs({ ...errs, file: t('rq.big') }); setFile(null); return; }
    const r = new FileReader();
    r.onload = () => { setFile({ data: String(r.result), name: fl.name }); setErrs({ ...errs, file: '' }); };
    r.readAsDataURL(fl);
  };
  const send = async (e: Event) => {
    e.preventDefault(); setBusy(true); setErrs({});
    try {
      onDone(await call('racerRankReqCreate', { ...f, place_no: parseInt(f.place_no, 10) || 0, starters: f.starters ? parseInt(f.starters, 10) : null,
        file: file?.data ?? '', file_name: file?.name ?? '' }));
      toast(t('rq.sent'));
    } catch (er) { setErrs(fieldErrors(er)); toastErr(er); } finally { setBusy(false); }
  };
  return <form class="stack" onSubmit={send} id="rq-form">
    <Field label={t('rq.race')} name="rq_race" value={f.race_name} onInput={set('race_name')} error={errs.race_name} required maxLength={190} />
    <div class="grid2">
      <label class={'field' + (errs.date_from ? ' bad' : '')} for="f-rq_date"><span>{t('rq.date')}</span>
        <input id="f-rq_date" name="rq_date" type="date" min={d.from} max={today} value={f.date_from} required onInput={e => set('date_from')((e.target as HTMLInputElement).value)} />
        {errs.date_from && <small class="err">{errs.date_from}</small>}</label>
      <Field label={t('rq.place')} name="rq_place" value={f.place} onInput={set('place')} maxLength={190} />
    </div>
    <div class="grid2">
      <Select label={t('rq.disc')} name="rq_disc" value={f.disc} onInput={set('disc')} error={errs.disc} options={[['', t('rq.choose')], ...DISCS]} />
      <Select label={t('rq.cat')} name="rq_cat" value={f.category} onInput={set('category')} error={errs.category} options={[['', t('rq.choose')], ...RQ_CATS.map(c => [c, catName(c)] as [string, string])]} />
    </div>
    <div class="grid2">
      <Field label={t('rq.place_no')} name="rq_place_no" type="number" inputMode="numeric" value={f.place_no} onInput={set('place_no')} error={errs.place_no} required />
      <Field label={t('rq.starters')} name="rq_starters" type="number" inputMode="numeric" value={f.starters} onInput={set('starters')} error={errs.starters} />
    </div>
    <label class={'field' + (errs.file ? ' bad' : '')} for="f-rq_file"><span>{t('rq.file')}</span>
      <input id="f-rq_file" type="file" accept="application/pdf,image/jpeg,image/png" onChange={e => pick((e.target as HTMLInputElement).files?.[0])} />
      {errs.file && <small class="err">{errs.file}</small>}</label>
    <Field label={t('rq.url')} name="rq_url" type="url" value={f.result_url} onInput={set('result_url')} error={errs.result_url} hint={t('rq.url_hint')} placeholder="https://" />
    <TextArea label={t('rq.note')} name="rq_note" value={f.note} onInput={set('note')} rows={2} />
    <div class="row"><Button type="submit" variant="primary" busy={busy} id="rq-send">{t('rq.send')}</Button><Button onClick={onCancel}>{t('rq.back')}</Button></div>
  </form>;
}
