// Ranking → Žádosti závodníků (2.9.14, jako 0.21): otevřené žádosti s dokladem, schválení (výsledek do závodu mimo aplikaci, hodnota závodu),
// zamítnutí s důvodem, vyřízené.
import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { Flag } from '../shared/flag';
import { addTexts, t } from '../shared/i18n';
import { Badge, Button, Check, Field, fieldErrors, Select, Sheet, TextArea, toast, toastErr } from '../shared/ui';
import { download } from './results';
import { fmtDate } from './races';

addTexts({
  'rr.title': 'Žádosti závodníků o započítání do rankingu', 'rr.none': 'Žádná otevřená žádost.', 'rr.done': 'Vyřízené ({n})', 'rr.file': 'Stáhnout doklad', 'rr.link': 'Odkaz na výsledky',
  'rr.approve': 'Schválit…', 'rr.reject': 'Zamítnout…', 'rr.of': 'z {n}', 'rr.member': 'člen', 'rr.note': 'Poznámka',
  'rr.a_title': 'Schválit žádost', 'rr.race': 'Závod mimo aplikaci', 'rr.new_race': '+ Nový závod mimo aplikaci', 'rr.r_name': 'Název', 'rr.r_date': 'Datum', 'rr.r_place': 'Místo', 'rr.r_country': 'Země (kód)',
  'rr.r_hidden': 'Skrytý závod (není ve veřejném kalendáři)', 'rr.open': 'Hodnota Open, Děti a Prone (body vítěze)', 'rr.sport': 'Hodnota Sport a ParaSup (body vítěze)',
  'rr.place_no': 'Umístění', 'rr.cat': 'Kategorie', 'rr.answer': 'Poznámka pro závodníka', 'rr.reason': 'Důvod zamítnutí (pošle se závodníkovi)', 'rr.do_approve': 'Schválit a zapsat výsledek',
  'rr.do_reject': 'Zamítnout', 'rr.r_title': 'Zamítnout žádost', 'rr.approved': 'Žádost je schválená – výsledek je v rankingu.', 'rr.rejected': 'Žádost je zamítnutá.',
  'rr.st_approved': 'schváleno', 'rr.st_rejected': 'zamítnuto', 'rr.in_rank': 'v rankingu', 'rr.hint': 'Výsledek se zapíše do závodu mimo aplikaci (jeho hodnota v rankingu se nastaví na zadané body vítěze) a závodník dostane upozornění i e-mail.',
}, {
  'rr.title': 'Competitor requests to count a race towards the ranking', 'rr.none': 'No open request.', 'rr.done': 'Resolved ({n})', 'rr.file': 'Download document', 'rr.link': 'Link to results',
  'rr.approve': 'Approve…', 'rr.reject': 'Reject…', 'rr.of': 'of {n}', 'rr.member': 'member', 'rr.note': 'Note',
  'rr.a_title': 'Approve request', 'rr.race': 'External race', 'rr.new_race': '+ New external race', 'rr.r_name': 'Name', 'rr.r_date': 'Date', 'rr.r_place': 'Place', 'rr.r_country': 'Country (code)',
  'rr.r_hidden': 'Hidden race (not in the public calendar)', 'rr.open': 'Value Open, Kids and Prone (winner’s points)', 'rr.sport': 'Value Sport and ParaSup (winner’s points)',
  'rr.place_no': 'Place', 'rr.cat': 'Category', 'rr.answer': 'Note for the competitor', 'rr.reason': 'Reason for rejection (sent to the competitor)', 'rr.do_approve': 'Approve and record the result',
  'rr.do_reject': 'Reject', 'rr.r_title': 'Reject request', 'rr.approved': 'The request is approved – the result is in the ranking.', 'rr.rejected': 'The request is rejected.',
  'rr.st_approved': 'approved', 'rr.st_rejected': 'rejected', 'rr.in_rank': 'in ranking', 'rr.hint': 'The result is recorded in the external race (its ranking value is set to the given winner’s points) and the competitor gets a notification and an e-mail.',
});

const DISC: Record<string, string> = { S: 'Sprint', T: 'Technical race', L: 'Long distance', PS: 'Prone Sprint', PT: 'Prone Technical', PL: 'Prone Long' };
const CATS = ['Open', 'Sport', 'Děti', 'ParaSup'];
type St = Ret<'rankReqs'>;
type Q = St['open'][number];

export function RankReqAdmin({ onChange }: { onChange: () => void }) {
  const [d, setD] = useState<St | null>(null);
  const [act, setAct] = useState<{ q: Q; kind: 'ok' | 'no' } | null>(null);
  const [showDone, setShowDone] = useState(false);
  const load = () => call('rankReqs').then(setD).catch(toastErr);
  useEffect(() => { load(); }, []);
  if (!d || (!d.open.length && !d.done.length)) return null;
  const file = async (q: Q) => { try { const f = await call('rankReqFile', { id: q.id }); download(f.name, f.data, f.mime); } catch (e) { toastErr(e); } };
  const row = (q: Q, open: boolean) => <div class="rr-item stack" data-rr={q.id}>
    <div class="row"><b class="grow">{q.person.name}{q.person.year ? ` (${q.person.year})` : ''}</b>{q.person.nat && <Flag code={q.person.nat} />}
      {!open && <Badge kind={q.status === 'approved' ? 'good' : 'bad'}>{t('rr.st_' + q.status)}</Badge>}</div>
    <div class="small muted">{[q.person.club, q.person.member ? t('rr.member') + (q.person.member_no ? ' ' + q.person.member_no : '') : '', q.email].filter(Boolean).join(' · ')}</div>
    <div><b>{q.race}</b> <span class="small">· {fmtDate(q.date)}{q.place ? ' · ' + q.place : ''} · {DISC[q.disc] ?? q.disc} · {q.category} · <b>{q.place_no}.</b>{q.starters ? ' ' + t('rr.of', { n: q.starters }) : ''}</span></div>
    {q.note && <div class="small">{t('rr.note')}: {q.note}</div>}
    {!open && <div class="small muted">{q.answer}{q.value !== null ? ` · ${q.value} → ${q.pts}` : ''}{q.resolved_by ? ' · ' + q.resolved_by : ''}</div>}
    <div class="row small">
      {q.has_file && <Button size="small" onClick={() => file(q)} data-rr-file={q.id}>📎 {t('rr.file')}</Button>}
      {q.url && <a href={q.url} target="_blank" rel="noopener noreferrer">{t('rr.link')} ↗</a>}
      {open && <><span class="grow" /><Button size="small" variant="primary" onClick={() => setAct({ q, kind: 'ok' })} data-rr-ok={q.id}>{t('rr.approve')}</Button>
        <Button size="small" onClick={() => setAct({ q, kind: 'no' })} data-rr-no={q.id}>{t('rr.reject')}</Button></>}
    </div>
  </div>;
  const done = () => { setAct(null); load(); onChange(); };
  return <section class="card stack" id="rank-reqs">
    <h3 style={{ margin: 0 }}>{t('rr.title')} {d.open.length > 0 && <Badge kind="warn">{d.open.length}</Badge>}</h3>
    {!d.open.length ? <p class="muted small">{t('rr.none')}</p> : d.open.map(q => row(q, true))}
    {d.done.length > 0 && <><button type="button" class="tasktitle" aria-expanded={showDone} onClick={() => setShowDone(!showDone)}><b>{t('rr.done', { n: d.done.length })}</b></button>
      {showDone && d.done.map(q => row(q, false))}</>}
    {act?.kind === 'ok' && <Approve q={act.q} ext={d.ext} onClose={() => setAct(null)} onDone={done} />}
    {act?.kind === 'no' && <Reject q={act.q} onClose={() => setAct(null)} onDone={done} />}
  </section>;
}

function Approve({ q, ext, onClose, onDone }: { q: Q; ext: St['ext']; onClose: () => void; onDone: () => void }) {
  const [rid, setRid] = useState(q.suggest ?? '');
  const cur = ext.find(x => x.id === rid);
  const [f, setF] = useState({ name: q.race, date_from: q.date, place: q.place, country: '', hidden: true,
    open: String(cur?.open || 1000), sport: String(cur?.sport || 250), place_no: String(q.place_no), category: q.category, answer: '' });
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const pickRace = (v: string) => { setRid(v); const x = ext.find(e => e.id === v); if (x) setF({ ...f, open: String(x.open || f.open), sport: String(x.sport || f.sport) }); };
  const save = async () => {
    setBusy(true); setErrs({});
    try {
      await call('rankReqApprove', { id: q.id, ...(rid ? { race_id: rid } : { race: { name: f.name, date_from: f.date_from, place: f.place, country: f.country, hidden: f.hidden } }),
        open: parseInt(f.open, 10) || 0, sport: parseInt(f.sport, 10) || 0, place_no: parseInt(f.place_no, 10) || 0, category: f.category, answer: f.answer });
      toast(t('rr.approved')); onDone();
    } catch (e) { setErrs(fieldErrors(e)); toastErr(e); } finally { setBusy(false); }
  };
  return <Sheet title={t('rr.a_title')} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" busy={busy} onClick={save} id="rr-approve">{t('rr.do_approve')}</Button></>}>
    <div class="stack" id="rr-form">
      <p class="small muted" style={{ margin: 0 }}><b>{q.person.name}</b> · {q.race} · {fmtDate(q.date)} · {DISC[q.disc] ?? q.disc}</p>
      <Select label={t('rr.race')} name="rr_race" value={rid} onInput={pickRace} error={errs.race_id}
        options={[['', t('rr.new_race')], ...ext.map(x => [x.id, `${fmtDate(x.date_from)} · ${x.name}${x.place ? ', ' + x.place : ''}${x.on ? ' · ' + t('rr.in_rank') : ''}`] as [string, string])]} />
      {!rid && <>
        <Field label={t('rr.r_name')} name="rr_name" value={f.name} onInput={v => setF({ ...f, name: v })} />
        <div class="grid3"><Field label={t('rr.r_date')} name="rr_date" type="date" value={f.date_from} onInput={v => setF({ ...f, date_from: v })} />
          <Field label={t('rr.r_place')} name="rr_place" value={f.place} onInput={v => setF({ ...f, place: v })} />
          <Field label={t('rr.r_country')} name="rr_country" value={f.country} onInput={v => setF({ ...f, country: v.toUpperCase() })} maxLength={3} placeholder="AUT" /></div>
        <Check label={t('rr.r_hidden')} checked={f.hidden} onChange={v => setF({ ...f, hidden: v })} />
      </>}
      <div class="grid2"><Field label={t('rr.open')} name="rr_open" type="number" value={f.open} error={errs.open} onInput={v => setF({ ...f, open: v })} />
        <Field label={t('rr.sport')} name="rr_sport" type="number" value={f.sport} error={errs.sport} onInput={v => setF({ ...f, sport: v })} /></div>
      <div class="grid2"><Field label={t('rr.place_no')} name="rr_place_no" type="number" value={f.place_no} error={errs.place_no} onInput={v => setF({ ...f, place_no: v })} />
        <Select label={t('rr.cat')} name="rr_cat" value={f.category} onInput={v => setF({ ...f, category: v })} options={CATS.map(c => [c, c])} /></div>
      <TextArea label={t('rr.answer')} name="rr_answer" value={f.answer} onInput={v => setF({ ...f, answer: v })} rows={2} />
      <small class="hint">{t('rr.hint')}</small>
    </div>
  </Sheet>;
}

function Reject({ q, onClose, onDone }: { q: Q; onClose: () => void; onDone: () => void }) {
  const [answer, setAnswer] = useState('');
  const [busy, setBusy] = useState(false);
  const save = async () => {
    setBusy(true);
    try { await call('rankReqReject', { id: q.id, answer }); toast(t('rr.rejected')); onDone(); } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  return <Sheet title={t('rr.r_title')} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="danger" busy={busy} disabled={!answer.trim()} onClick={save} id="rr-reject">{t('rr.do_reject')}</Button></>}>
    <p class="small muted"><b>{q.person.name}</b> · {q.race} · {fmtDate(q.date)} · {DISC[q.disc] ?? q.disc}</p>
    <TextArea label={t('rr.reason')} name="rr_reason" value={answer} onInput={setAnswer} rows={3} />
  </Sheet>;
}
