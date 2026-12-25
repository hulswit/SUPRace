import { render } from 'preact';
import { useEffect, useMemo, useRef, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Badge, Button, Check, toast, toastErr } from '../shared/ui';
import { inkOn } from '../shared/color';
import { money } from './entries';
import type { Race } from './races';

/**
 * 2.9.89: prezentace a připravenost ke startu – prezentační stolek (vyhledat → číslo, zaplatit hotově, prezentovat), podmínky závodu
 * (číslo, zaplaceno, prezentace), dialog před nasazením rozjížděk (nepřipravení). Stolek funguje i pro PIN prezentace (bez kontaktů).
 */
addTexts({
  'pz.title': 'Prezentace', 'pz.search': 'Jméno, číslo nebo klub…', 'pz.present': 'Prezentovat', 'pz.unpresent': 'Zrušit prezentaci', 'pz.pay': 'Zaplaceno hotově {a}',
  'pz.pay_present': 'Zaplatit hotově a prezentovat', 'pz.unpay': 'Zrušit platbu', 'pz.bib': 'Startovní číslo', 'pz.bib_save': 'Uložit číslo', 'pz.perm': 'stálé č. {p}',
  'pz.c_bib': 'Číslo', 'pz.c_paid': 'Zaplaceno', 'pz.c_present': 'Prezentace', 'pz.free': 'zdarma', 'pz.price': 'cena neurčena',
  'pz.m_bib': 'bez čísla', 'pz.m_paid': 'nezaplaceno', 'pz.m_present': 'neprezentován', 'pz.ready': 'připraven ke startu', 'pz.notready': 'nepřipraven: {m}',
  'pz.stat': 'Prezentováno {p} z {n} · připraveno {r}', 'pz.f_all': 'Všichni', 'pz.f_nop': 'Neprezentovaní', 'pz.f_nr': 'Nepřipravení', 'pz.f_ok': 'Prezentovaní',
  'pz.none': 'Nikdo neodpovídá.', 'pz.pick': 'Vyhledejte závodníka (jméno, číslo, klub) – Enter vybere prvního, šipky přepínají.',
  'pz.done': '{a}: prezentován.', 'pz.undone': '{a}: prezentace zrušena.', 'pz.paid': '{a}: zaplaceno hotově.', 'pz.keys': 'Enter vybere · šipky · P prezentovat · Esc zpět k hledání',
  'pz.dup': 'Číslo {n} má {b}.', 'pz.swap': 'Prohodit', 'pz.cancelled': 'odhlášen', 'pz.check': 'ke kontrole', 'pz.logout': 'Odhlásit', 'pz.pin_note': 'Prezentace PINem – bez kontaktů a nastavení.',
  'pz.cfg': 'Připravenost ke startu', 'pz.cfg_h': 'Do rozjížděk se nasadí jen připravení závodníci (pořadatel může nasadit i tak). Long distance a časomíra nepřipravené jen označí ⚠.',
  'pz.cfg_bib': 'má startovní číslo', 'pz.cfg_paid': 'má zaplaceno (startovné 0 = zaplaceno)', 'pz.cfg_present': 'je prezentován', 'pz.cfg_ok': 'Uloženo.',
  'pz.nr_title': 'Nepřipravení závodníci', 'pz.nr_lead': 'Nenasadí se {n} nepřipravených:', 'pz.nr_ready': 'Nasadit jen připravené', 'pz.nr_all': 'Nasadit i tak', 'pz.nr_more': '… a další {n}',
}, {
  'pz.title': 'Check-in', 'pz.search': 'Name, number or club…', 'pz.present': 'Check in', 'pz.unpresent': 'Cancel check-in', 'pz.pay': 'Paid in cash {a}',
  'pz.pay_present': 'Pay in cash and check in', 'pz.unpay': 'Cancel payment', 'pz.bib': 'Start number', 'pz.bib_save': 'Save number', 'pz.perm': 'perm. {p}',
  'pz.c_bib': 'Number', 'pz.c_paid': 'Paid', 'pz.c_present': 'Check-in', 'pz.free': 'free', 'pz.price': 'price not set',
  'pz.m_bib': 'no bib', 'pz.m_paid': 'unpaid', 'pz.m_present': 'not checked in', 'pz.ready': 'ready to start', 'pz.notready': 'not ready: {m}',
  'pz.stat': 'Checked in {p} of {n} · ready {r}', 'pz.f_all': 'All', 'pz.f_nop': 'Not checked in', 'pz.f_nr': 'Not ready', 'pz.f_ok': 'Checked in',
  'pz.none': 'Nobody matches.', 'pz.pick': 'Find an athlete (name, number, club) – Enter picks the first, arrows switch.',
  'pz.done': '{a}: checked in.', 'pz.undone': '{a}: check-in cancelled.', 'pz.paid': '{a}: paid in cash.', 'pz.keys': 'Enter picks · arrows · P check in · Esc back to search',
  'pz.dup': 'Number {n} belongs to {b}.', 'pz.swap': 'Swap', 'pz.cancelled': 'cancelled', 'pz.check': 'to check', 'pz.logout': 'Sign out', 'pz.pin_note': 'Check-in with a PIN – no contacts or settings.',
  'pz.cfg': 'Readiness to start', 'pz.cfg_h': 'Only ready athletes are seeded into heats (the organiser can seed anyway). Long distance and timing only mark the not ready ⚠.',
  'pz.cfg_bib': 'has a start number', 'pz.cfg_paid': 'has paid (fee 0 = paid)', 'pz.cfg_present': 'is checked in', 'pz.cfg_ok': 'Saved.',
  'pz.nr_title': 'Athletes not ready', 'pz.nr_lead': '{n} not ready will not be seeded:', 'pz.nr_ready': 'Seed only the ready', 'pz.nr_all': 'Seed anyway', 'pz.nr_more': '… and {n} more',
});

export type Miss = 'bib' | 'paid' | 'present';
export const missText = (m: readonly string[] | undefined) => (m ?? []).map(x => t('pz.m_' + x)).join(', ');
type DRow = Ret<'deskList'>['rows'][number];
const norm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

/** Prezentační stolek: vyhledat závodníka, doplnit číslo, zaplatit hotově, prezentovat. */
export function DeskPage({ raceId, onChanged }: { raceId: string; onChanged?: () => void }) {
  const [d, setD] = useState<Ret<'deskList'> | null>(null);
  const [q, setQ] = useState('');
  const [f, setF] = useState<'' | 'nop' | 'nr' | 'ok'>('');
  const [cur, setCur] = useState(0);
  const [sel, setSel] = useState<string | null>(null);
  const [bib, setBib] = useState('');
  const [dup, setDup] = useState<{ n: number; b: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const qRef = useRef<HTMLInputElement>(null);
  const load = () => call('deskList', { race_id: raceId }).then(setD).catch(toastErr);
  useEffect(() => { void load(); const tm = setInterval(() => { if (!document.hidden && !busy) void load(); }, 20000); return () => clearInterval(tm); }, [raceId]);
  const patch = (rs: DRow[]) => { setD(x => x && { ...x, rows: x.rows.map(r => rs.find(y => y.id === r.id) ?? r) }); onChanged?.(); };
  const rows = d?.rows.filter(r => r.status !== 'cancelled') ?? [];
  const list = useMemo(() => {
    const w = norm(q).split(/\s+/).filter(Boolean);
    return rows.filter(r => (f === '' || (f === 'nop' ? !r.present_at : f === 'ok' ? !!r.present_at : r.miss.length > 0))
      && (!w.length || w.every(x => norm(`${r.last} ${r.first} ${r.club ?? ''} ${r.bib ?? ''} ${r.birth_year ?? ''}`).includes(x))))
      .sort((a, b) => w.length && String(a.bib) === q.trim() ? -1 : w.length && String(b.bib) === q.trim() ? 1 : norm(a.last + a.first).localeCompare(norm(b.last + b.first)));
  }, [d, q, f]);
  const r = sel ? d?.rows.find(x => x.id === sel) ?? null : null;
  useEffect(() => { setBib(r?.bib == null ? '' : String(r.bib)); setDup(null); }, [sel, r?.bib]);
  const nm = (x: DRow) => `${x.last} ${x.first}`;
  const pick = (x: DRow | undefined) => { if (!x) return; setSel(x.id); setTimeout(() => document.getElementById('dk-act')?.focus(), 0); };
  const back = () => { setSel(null); setQ(''); setTimeout(() => qRef.current?.focus(), 0); };
  const run = async (fn: () => Promise<DRow[] | void>, msg?: string, next = false) => {
    setBusy(true);
    try { const rs = await fn(); if (rs) patch(rs); if (msg) toast(msg); if (next) back(); } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  const present = (x: DRow, on = true) => run(() => call('entryPresent', { race_id: raceId, ids: [x.id], on }), t(on ? 'pz.done' : 'pz.undone', { a: nm(x) }), on);
  const pay = (x: DRow, paid = true) => run(() => call('deskPay', { race_id: raceId, id: x.id, paid }), paid ? t('pz.paid', { a: nm(x) }) : undefined);
  const payPresent = (x: DRow) => run(async () => { await call('deskPay', { race_id: raceId, id: x.id }); return call('entryPresent', { race_id: raceId, ids: [x.id], on: true }); }, t('pz.done', { a: nm(x) }), true);
  const saveBib = async (x: DRow, swap = false) => {
    const v = bib.trim();
    const n = v === '' ? null : Number(v);
    if (n === x.bib) return;
    setBusy(true);
    try {
      await call('entryBib', { race_id: raceId, id: x.id, bib: n, expect: x.bib, swap });
      setDup(null); await load(); onChanged?.();
    } catch (e) {
      const er = e as { code?: string; extra?: { dup?: { name: string; bib: number } } };
      if (er.code === 'VALIDATION' && er.extra?.dup) setDup({ n: er.extra.dup.bib, b: er.extra.dup.name }); else { toastErr(e); if (er.code === 'CONFLICT') void load(); }
    } finally { setBusy(false); }
  };
  const searchKey = (e: KeyboardEvent) => {
    if (e.key === 'ArrowDown') { e.preventDefault(); setCur(Math.min(list.length - 1, cur + 1)); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); setCur(Math.max(0, cur - 1)); }
    else if (e.key === 'Enter') { e.preventDefault(); pick(list[cur] ?? list[0]); }
  };
  const cardKey = (e: KeyboardEvent) => {
    const tag = (e.target as HTMLElement).tagName;
    if (e.key === 'Escape') { e.preventDefault(); back(); }
    else if ((e.key === 'p' || e.key === 'P') && tag !== 'INPUT' && r && !r.present_at) { e.preventDefault(); void present(r); }
  };
  useEffect(() => { setCur(0); }, [q, f]);
  if (!d) return null;
  const nP = rows.filter(x => x.present_at).length, nR = rows.filter(x => !x.miss.length).length;
  const fee = (x: DRow) => x.fee.missing ? t('pz.price') : !(x.fee.amount ?? 0) ? t('pz.free') : money(x.fee.amount ?? 0, x.fee.cur);
  const owes = (x: DRow) => !x.paid && ((x.fee.amount ?? 0) > 0 || x.fee.missing);
  const st = (ok: boolean, label: string, val: string) => <div class={'dk-st ' + (ok ? 'ok' : 'no')}><span>{ok ? '✓' : '✕'}</span><div><small>{label}</small><b>{val}</b></div></div>;
  return (
    <div class="stack" id="desk">
      <div class="card stack">
        <div class="row wrap"><b class="grow" id="dk-stat">{t('pz.stat', { p: nP, n: rows.length, r: nR })}</b>
          <div class="seg" role="group">{([['', 'pz.f_all'], ['nop', 'pz.f_nop'], ['nr', 'pz.f_nr'], ['ok', 'pz.f_ok']] as const).map(([k, l]) =>
            <button type="button" class={f === k ? 'on' : ''} aria-pressed={f === k} onClick={() => setF(k)} data-dkf={k}>{t(l)}</button>)}</div></div>
        <input type="search" ref={qRef} autoFocus class="dk-q" id="dk-q" placeholder={t('pz.search')} value={q} onInput={e => { setQ((e.target as HTMLInputElement).value); setSel(null); }} onKeyDown={searchKey} />
        <small class="muted">{t('pz.keys')}</small>
      </div>
      <div class="dk-lay">
        <div class="card dk-list" id="dk-list">
          {!list.length && <p class="muted">{t('pz.none')}</p>}
          {list.slice(0, 200).map((x, i) => <button type="button" class={'dk-row' + (i === cur ? ' cur' : '') + (x.id === sel ? ' on' : '')} onClick={() => pick(x)} data-dk={x.last}>
            <span class="dk-bib" style={{ background: x.color, color: inkOn(x.color) }}>{x.bib ?? '–'}</span>
            <span class="grow"><b>{x.last}</b> {x.first} <small class="muted">{x.birth_year ?? ''}{x.club ? ' · ' + x.club : ''} · {x.cat}</small></span>
            {x.present_at ? <span class="dk-ok" title={t('pz.c_present')}>✓</span> : null}
            {x.miss.length ? <span class="dk-warn" title={t('pz.notready', { m: missText(x.miss) })}>⚠</span> : null}
          </button>)}
        </div>
        <div class="card stack dk-card" id="dk-card" onKeyDown={cardKey}>
          {!r ? <p class="muted">{t('pz.pick')}</p> : <>
            <div class="row"><span class="dk-bib big" style={{ background: r.color, color: inkOn(r.color) }}>{r.bib ?? '–'}</span>
              <div class="grow"><h3 style={{ margin: 0 }} id="dk-name">{r.last} {r.first}</h3><div class="muted small">{r.birth_year ?? ''}{r.club ? ' · ' + r.club : ''} · {r.cat}</div></div>
              {r.status === 'check' && <Badge kind="warn">{t('pz.check')}</Badge>}</div>
            <div class="dk-sts">
              {st(r.bib !== null, t('pz.c_bib'), r.bib === null ? '–' : String(r.bib))}
              {st(!owes(r), t('pz.c_paid'), r.paid ? t('pz.c_paid') + ' · ' + fee(r) : fee(r))}
              {st(!!r.present_at, t('pz.c_present'), r.present_at ? new Date(r.present_at * 1000).toLocaleTimeString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { hour: '2-digit', minute: '2-digit' }) : '–')}
            </div>
            <div class={r.miss.length ? 'banner warn small' : 'banner good small'} id="dk-ready">{r.miss.length ? t('pz.notready', { m: missText(r.miss) }) : t('pz.ready')}</div>
            <form class="row" onSubmit={e => { e.preventDefault(); void saveBib(r); }}>
              <label class="field grow"><span>{t('pz.bib')}{r.perm_no != null ? ' · ' + t('pz.perm', { p: r.perm_no }) : ''}</span>
                <input inputMode="numeric" maxLength={4} value={bib} onInput={e => { setBib((e.target as HTMLInputElement).value.replace(/\D/g, '')); setDup(null); }} id="dk-bib" placeholder={r.perm_no != null ? String(r.perm_no) : ''} /></label>
              <Button type="submit" busy={busy} disabled={bib === (r.bib == null ? '' : String(r.bib))} id="dk-bibsave">{t('pz.bib_save')}</Button>
            </form>
            {dup && <div class="banner warn row small" id="dk-dup"><span class="grow">{t('pz.dup', { n: dup.n, b: dup.b })}</span><Button size="small" onClick={() => void saveBib(r, true)} id="dk-swap">{t('pz.swap')}</Button></div>}
            <div class="row wrap">
              {owes(r) && !r.fee.missing && !r.present_at && <Button variant="primary" busy={busy} onClick={() => void payPresent(r)} id="dk-paypresent">{t('pz.pay_present')}</Button>}
              {owes(r) && !r.fee.missing && <Button busy={busy} onClick={() => void pay(r)} id="dk-pay">{t('pz.pay', { a: '(' + fee(r) + ')' })}</Button>}
              {!r.present_at ? <Button variant={owes(r) && !r.fee.missing ? undefined : 'primary'} busy={busy} onClick={() => void present(r)} id="dk-act">{t('pz.present')}</Button>
                : <Button busy={busy} onClick={() => void present(r, false)} id="dk-act">{t('pz.unpresent')}</Button>}
              {r.paid && <Button size="small" variant="link" onClick={() => void pay(r, false)} id="dk-unpay">{t('pz.unpay')}</Button>}
            </div>
          </>}
        </div>
      </div>
    </div>
  );
}

/** Podmínky připravenosti ke startu (Nastavení → Přihlášky a startovné). */
export function ReadyCard({ race, onSaved }: { race: Race; onSaved: () => void }) {
  const r0 = ((race.settings as { ready?: Partial<Record<Miss, boolean>> }).ready) ?? {};
  const [v, setV] = useState({ bib: !!r0.bib, paid: !!r0.paid, present: !!r0.present });
  const save = async () => { try { await call('raceReadySave', { race_id: race.id, ...v }); toast(t('pz.cfg_ok')); onSaved(); } catch (e) { toastErr(e); } };
  return <section class="card stack" id="ready-cfg">
    <h2 style={{ margin: 0 }}>{t('pz.cfg')}</h2>
    <p class="small muted" style={{ margin: 0 }}>{t('pz.cfg_h')}</p>
    {(['bib', 'paid', 'present'] as const).map(k => <Check name={'ready_' + k} label={t('pz.cfg_' + k)} checked={v[k]} onChange={c => setV({ ...v, [k]: c })} />)}
    <div><Button variant="primary" onClick={save} id="ready-save">{t('save')}</Button></div>
  </section>;
}

/** Před nasazením: nepřipravení → 'ready' (jen připravení), 'all' (i tak), null (zrušit). Bez nepřipravených rovnou 'ready'. */
export async function seedChoice(race: Race, eventId: string, grp?: string | null): Promise<'ready' | 'all' | null> {
  let list: Ret<'heatsNotReady'> = [];
  try { list = await call('heatsNotReady', { race_id: race.id, event_id: eventId, grp: grp ?? null }); } catch (e) { toastErr(e); return null; }
  if (!list.length) return 'ready';
  return new Promise(res => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const done = (v: 'ready' | 'all' | null) => { render(null, host); host.remove(); res(v); };
    render(<NotReadyDlg list={list} done={done} />, host);
  });
}

function NotReadyDlg({ list, done }: { list: Ret<'heatsNotReady'>; done: (v: 'ready' | 'all' | null) => void }) {
  const ok = useRef<HTMLButtonElement>(null);
  useEffect(() => {
    ok.current?.focus();
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(null); } };
    document.addEventListener('keydown', k, true);
    return () => document.removeEventListener('keydown', k, true);
  }, []);
  return <div class="overlay" onClick={e => { if (e.target === e.currentTarget) done(null); }}>
    <div class="sheet" role="dialog" aria-modal="true" aria-label={t('pz.nr_title')} id="nr-dlg">
      <h2>{t('pz.nr_title')}</h2>
      <div class="stack">
        <p style={{ margin: 0 }}>{t('pz.nr_lead', { n: list.length })}</p>
        <ul class="plain small nr-list">{list.slice(0, 30).map(x => <li><b>{x.bib ?? '–'}</b> {x.name} <span class="muted">· {x.grp} · {missText(x.miss)}</span></li>)}</ul>
        {list.length > 30 && <p class="small muted">{t('pz.nr_more', { n: list.length - 30 })}</p>}
      </div>
      <div class="actions"><Button onClick={() => done(null)}>{t('cancel')}</Button>
        <Button onClick={() => done('all')} id="nr-all">{t('pz.nr_all')}</Button>
        <button type="button" class="btn primary" ref={ok} onClick={() => done('ready')} id="nr-ready">{t('pz.nr_ready')}</button></div>
    </div>
  </div>;
}
