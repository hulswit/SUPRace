import { useEffect, useMemo, useState } from 'preact/hooks';
import qrcode from 'qrcode-generator';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Sheet, toast, toastErr } from '../shared/ui';
import { printJsx } from './printheats';
import type { Race } from './races';

/**
 * Platby jako 0.21 (2.8.18): QR platba (okno s QR kódem a platebními údaji, sdílení – kopírovat obrázek, stáhnout PNG, kopírovat údaje,
 * sdílet z telefonu), QR pro víc vybraných (jedním převodem = společná platba, nebo každý zvlášť), společný variabilní symbol,
 * potvrzení o zaplacení (A4, jedno na platbu) a tiskový přehled plateb. Od 2.9.15 platební údaje i e-mailem (QR v příloze).
 */
addTexts({
  'pq.title': 'Platba startovného', 'pq.amount': 'Částka', 'pq.account': 'Číslo účtu', 'pq.iban': 'IBAN', 'pq.vs': 'Variabilní symbol', 'pq.vs_eur': '(ve zprávě pro příjemce)',
  'pq.msg': 'Zpráva', 'pq.recipient': 'Příjemce', 'pq.due': 'Splatnost', 'pq.swift': 'SWIFT/BIC', 'pq.qr_czk': 'QR Platba', 'pq.qr_eur': 'QR SEPA (€)',
  'pq.shared_n': 'Společná platba ({n}):', 'pq.paid_btn': '✓ Zaplaceno převodem', 'pq.paid_done': 'Zaplaceno převodem: {n}.', 'pq.print': 'Tisk', 'pq.close': 'Zavřít',
  'pq.no_account': 'Doplňte číslo účtu v Nastavení → Přihlášky a startovné.', 'pq.nothing': 'Vybraní nemají co platit.', 'pq.skipped': 'Vynecháno: {l}',
  'pq.mail': '✉ Poslat e-mailem', 'pq.mail_all': '✉ Poslat všem e-mailem ({n})', 'pq.mail_to': 'Jiná adresa (prázdné = e-mail z přihlášky)', 'pq.mail_ok': 'Odesláno e-mailů: {n}.',
  'pq.mail_none': 'Nic se neodeslalo.', 'pq.mail_skip': 'Vynecháno: {l}', 'pq.mail_sending': 'Odesílám…',
  'pq.img': 'Kopírovat obrázek', 'pq.png': 'Stáhnout PNG', 'pq.text': 'Kopírovat údaje', 'pq.share': 'Sdílet…', 'pq.img_ok': 'QR kód zkopírován – vložte ho do zprávy (Ctrl+V).',
  'pq.text_ok': 'Platební údaje zkopírovány.', 'pq.img_no': 'Prohlížeč neumí kopírovat obrázek – použijte Stáhnout PNG.',
  'pq.many': 'Platba startovného – {n} plateb', 'pq.many_head': 'účet {a}', 'pq.choose': 'QR platba pro {n} závodníků', 'pq.choose_due': 'Nezaplaceno celkem {a}. Jak mají vybraní zaplatit?',
  'pq.one': 'Jedním převodem (společná platba)', 'pq.one_s': 'Vybraní dostanou společný variabilní symbol a jeden QR kód na celou částku – např. platba za klub.',
  'pq.each': 'Každý zvlášť', 'pq.each_s': 'QR kód pro každého závodníka s jeho variabilním symbolem – k vytištění nebo rozeslání.',
  'pq.mixed': 'Vybraní platí v Kč i v € – jedním převodem to nejde, zvolte Každý zvlášť (nebo vyberte jen jednu měnu).',
  'pq.t_line': 'Platba startovného – {r}', 'pq.t_amount': 'Částka: {a}', 'pq.t_acc': 'Číslo účtu: {a}', 'pq.t_iban': 'IBAN: {a}', 'pq.t_vs': 'Variabilní symbol: {v}', 'pq.t_msg': 'Zpráva pro příjemce: {m}',
  'pq.t_rec': 'Příjemce: {r}', 'pq.t_due': 'Splatnost: {d}',
  'rc.title': 'Potvrzení o zaplacení startovného', 'rc.race': 'Závod', 'rc.recipient': 'Příjemce', 'rc.payer': 'Plátce', 'rc.how': 'Způsob úhrady', 'rc.date': 'Datum úhrady',
  'rc.who': 'Závodník', 'rc.cat': 'Kategorie', 'rc.discs': 'Disciplíny', 'rc.amount': 'Částka', 'rc.total': 'Celkem zaplaceno', 'rc.text': 'Potvrzujeme, že jsme přijali výše uvedenou platbu startovného.',
  'rc.text_n': 'Potvrzujeme, že jsme přijali výše uvedenou platbu startovného za uvedené závodníky.', 'rc.place': 'Místo: {p}', 'rc.issued': 'Datum vystavení: {d}', 'rc.sign': 'Podpis a razítko příjemce',
  'rc.shared': 'společná platba', 'rc.n': '{n} závodníků', 'rc.none': 'Nikdo z vybraných nemá zaplaceno – potvrzení se tiskne jen u zaplacených.', 'rc.skip': 'Vynecháno {n} nezaplacených.',
  'po.title': 'Přehled plateb startovného', 'po.printed': 'Vytištěno {d}', 'po.due': 'Předepsáno ({n} závodníků)', 'po.transfer': 'Zaplaceno převodem', 'po.cash': 'Zaplaceno hotově',
  'po.card': 'Zaplaceno kartou', 'po.paid': 'Zaplaceno celkem', 'po.unpaid': 'Nezaplaceno ({n})', 'po.free': 'Osvobozeno', 'po.h_transfer': 'Převody (podle VS)', 'po.h_cash': 'Hotově',
  'po.h_card': 'Kartou', 'po.h_unpaid': 'Nezaplaceno', 'po.vs': 'VS', 'po.who': 'Závodníci', 'po.date': 'Datum', 'po.amount': 'Částka', 'po.club': 'Klub', 'po.method': 'Způsob', 'po.total': 'Celkem',
}, {
  'pq.title': 'Entry fee payment', 'pq.amount': 'Amount', 'pq.account': 'Account number', 'pq.iban': 'IBAN', 'pq.vs': 'Payment reference (VS)', 'pq.vs_eur': '(in the message for the recipient)',
  'pq.msg': 'Message', 'pq.recipient': 'Recipient', 'pq.due': 'Due date', 'pq.swift': 'SWIFT/BIC', 'pq.qr_czk': 'QR payment', 'pq.qr_eur': 'SEPA QR (€)',
  'pq.shared_n': 'Joint payment ({n}):', 'pq.paid_btn': '✓ Paid by transfer', 'pq.paid_done': 'Paid by transfer: {n}.', 'pq.print': 'Print', 'pq.close': 'Close',
  'pq.no_account': 'Fill in the account number in Settings → Entries and fees.', 'pq.nothing': 'The selected have nothing to pay.', 'pq.skipped': 'Skipped: {l}',
  'pq.mail': '✉ Send by e-mail', 'pq.mail_all': '✉ E-mail all ({n})', 'pq.mail_to': 'Other address (empty = e-mail from the entry)', 'pq.mail_ok': 'E-mails sent: {n}.',
  'pq.mail_none': 'Nothing was sent.', 'pq.mail_skip': 'Skipped: {l}', 'pq.mail_sending': 'Sending…',
  'pq.img': 'Copy image', 'pq.png': 'Download PNG', 'pq.text': 'Copy details', 'pq.share': 'Share…', 'pq.img_ok': 'QR code copied – paste it into a message (Ctrl+V).',
  'pq.text_ok': 'Payment details copied.', 'pq.img_no': 'The browser cannot copy images – use Download PNG.',
  'pq.many': 'Entry fee payment – {n} payments', 'pq.many_head': 'account {a}', 'pq.choose': 'QR payment for {n} competitors', 'pq.choose_due': 'Unpaid in total {a}. How should they pay?',
  'pq.one': 'One transfer (joint payment)', 'pq.one_s': 'The selected get a common payment reference and one QR code for the whole amount – e.g. a club payment.',
  'pq.each': 'Each separately', 'pq.each_s': 'A QR code for each competitor with their own reference – to print or send.',
  'pq.mixed': 'The selected pay in CZK and EUR – one transfer is not possible, choose Each separately (or select one currency).',
  'pq.t_line': 'Entry fee – {r}', 'pq.t_amount': 'Amount: {a}', 'pq.t_acc': 'Account: {a}', 'pq.t_iban': 'IBAN: {a}', 'pq.t_vs': 'Reference (VS): {v}', 'pq.t_msg': 'Message: {m}',
  'pq.t_rec': 'Recipient: {r}', 'pq.t_due': 'Due: {d}',
  'rc.title': 'Entry fee receipt', 'rc.race': 'Race', 'rc.recipient': 'Recipient', 'rc.payer': 'Payer', 'rc.how': 'Payment method', 'rc.date': 'Payment date',
  'rc.who': 'Competitor', 'rc.cat': 'Category', 'rc.discs': 'Events', 'rc.amount': 'Amount', 'rc.total': 'Total paid', 'rc.text': 'We confirm receipt of the entry fee above.',
  'rc.text_n': 'We confirm receipt of the entry fee above for the listed competitors.', 'rc.place': 'Place: {p}', 'rc.issued': 'Issued: {d}', 'rc.sign': 'Signature and stamp of the recipient',
  'rc.shared': 'joint payment', 'rc.n': '{n} competitors', 'rc.none': 'Nobody selected has paid – receipts are printed only for paid entries.', 'rc.skip': 'Skipped {n} unpaid.',
  'po.title': 'Entry fee payments', 'po.printed': 'Printed {d}', 'po.due': 'Due ({n} competitors)', 'po.transfer': 'Paid by transfer', 'po.cash': 'Paid in cash',
  'po.card': 'Paid by card', 'po.paid': 'Paid in total', 'po.unpaid': 'Unpaid ({n})', 'po.free': 'Exempt', 'po.h_transfer': 'Transfers (by reference)', 'po.h_cash': 'Cash',
  'po.h_card': 'Card', 'po.h_unpaid': 'Unpaid', 'po.vs': 'Ref.', 'po.who': 'Competitors', 'po.date': 'Date', 'po.amount': 'Amount', 'po.club': 'Club', 'po.method': 'Method', 'po.total': 'Total',
});

type PI = Ret<'payInfo'>;
type Group = PI['list'][number];
type Pay = NonNullable<Group['pay']>;
type Entry = Ret<'entriesList'>[number];

const money = (v: number, cur = 'CZK') => v.toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') + (cur === 'EUR' ? ' €' : ' Kč');
const fmtD = (d: string) => d ? new Date(d.slice(0, 10) + 'T12:00:00').toLocaleDateString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') : '';
const today = () => new Date().toISOString().slice(0, 10);

export function QrSvg({ text, size = 200 }: { text: string; size?: number }) {
  const svg = useMemo(() => { const q = qrcode(0, 'M'); q.addData(text); q.make(); return q.createSvgTag({ cellSize: 4, margin: 2, scalable: true }); }, [text]);
  return <div class="pq-qr" style={{ width: size + 'px', height: size + 'px' }} dangerouslySetInnerHTML={{ __html: svg }} />;
}

/** QR platba jako PNG: QR kód a pod ním název, částka, VS a účet (pro vložení do zprávy). */
function qrPng(title: string, race: string, p: Pay): Promise<Blob> {
  return new Promise((res, rej) => {
    const q = qrcode(0, 'M'); q.addData(p.qr); q.make();
    const n = q.getModuleCount(), cell = Math.max(4, Math.floor(440 / (n + 4))), qs = cell * (n + 4), W = Math.max(qs, 480) + 40;
    const lines: [string, string][] = ([[title, 'bold 22px'], [t('pq.t_amount', { a: money(p.amount, p.cur) }), 'bold 26px'],
      ['VS: ' + p.vs + '   ·   ' + (p.cur === 'EUR' ? 'IBAN ' : '') + p.account, '18px'], [race, '16px']] as [string, string][]).filter(l => l[0]);
    const H = 20 + qs + 16 + lines.length * 32 + 12;
    const cv = document.createElement('canvas'); cv.width = W; cv.height = H;
    const g = cv.getContext('2d')!;
    g.fillStyle = '#fff'; g.fillRect(0, 0, W, H); g.fillStyle = '#000';
    const ox = Math.round((W - qs) / 2) + cell * 2, oy = 20 + cell * 2;
    for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (q.isDark(r, c)) g.fillRect(ox + c * cell, oy + r * cell, cell, cell);
    g.textAlign = 'center';
    lines.forEach((l, i) => { g.font = `${l[1]} Inter, Arial, sans-serif`; g.fillText(l[0], W / 2, 20 + qs + 16 + 24 + i * 32, W - 20); });
    cv.toBlob(b => b ? res(b) : rej(new Error('PNG')), 'image/png');
  });
}

function payText(title: string, race: string, p: Pay) {
  return [t('pq.t_line', { r: race }), title, t('pq.t_amount', { a: money(p.amount, p.cur) }), p.cur === 'EUR' ? t('pq.t_iban', { a: p.account }) : t('pq.t_acc', { a: p.account }),
    t('pq.t_vs', { v: p.vs }) + (p.cur === 'EUR' ? ' ' + t('pq.vs_eur') : ''), p.msg ? t('pq.t_msg', { m: p.msg }) : '', p.recipient ? t('pq.t_rec', { r: p.recipient }) : '',
    p.due ? t('pq.t_due', { d: fmtD(p.due) }) : '', p.cur !== 'EUR' && p.iban ? t('pq.t_iban', { a: p.iban }) + (p.swift ? ' (SWIFT ' + p.swift + ')' : '') : p.swift ? 'BIC: ' + p.swift : '']
    .filter(Boolean).join('\n');
}

const canShare = () => { try { return matchMedia('(pointer: coarse), (max-width: 760px)').matches && !!navigator.canShare && navigator.canShare({ files: [new File([new Blob(['x'])], 'x.png', { type: 'image/png' })] }); } catch { return false; } };

function ShareBar({ title, race, p }: { title: string; race: string; p: Pay }) {
  const act = async (a: string) => {
    try {
      if (a === 'text') { await navigator.clipboard.writeText(payText(title, race, p)); toast(t('pq.text_ok')); return; }
      const blob = await qrPng(title, race, p);
      const file = `qr-platba-${p.vs}.png`;
      if (a === 'png') { const u = URL.createObjectURL(blob), l = document.createElement('a'); l.href = u; l.download = file; document.body.appendChild(l); l.click(); l.remove(); setTimeout(() => URL.revokeObjectURL(u), 2000); return; }
      if (a === 'img') {
        if (!window.ClipboardItem || !navigator.clipboard?.write) throw new Error(t('pq.img_no'));
        await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]); toast(t('pq.img_ok')); return;
      }
      if (a === 'share') await navigator.share({ files: [new File([blob], file, { type: 'image/png' })], title: t('pq.title'), text: payText(title, race, p) });
    } catch (e) { if ((e as Error)?.name !== 'AbortError') toastErr(e); }
  };
  return <div class="row wrap pq-share noprint">
    <Button size="small" onClick={() => act('img')} data-pa="img">{t('pq.img')}</Button><Button size="small" onClick={() => act('png')} data-pa="png">{t('pq.png')}</Button>
    <Button size="small" onClick={() => act('text')} data-pa="text">{t('pq.text')}</Button>{canShare() && <Button size="small" onClick={() => act('share')}>{t('pq.share')}</Button>}</div>;
}

const blobUrl = (b: Blob) => new Promise<string>((ok, bad) => { const r = new FileReader(); r.onload = () => ok(String(r.result)); r.onerror = () => bad(r.error); r.readAsDataURL(b); });

/** Platební údaje e-mailem (2.9.15, jako 0.21): QR jako PNG v příloze; příjemci = e-maily nezaplacených přihlášek té platby, nebo zadaná adresa. */
function MailPay({ raceId, race, groups, single }: { raceId: string; race: string; groups: Group[]; single?: boolean }) {
  const [to, setTo] = useState('');
  const [busy, setBusy] = useState(false);
  const send = async () => {
    setBusy(true);
    try {
      const targets = await Promise.all(groups.filter(g => g.pay).map(async g => ({ vs: g.vs, png: await blobUrl(await qrPng(g.name, race, g.pay!)), ...(single && to.trim() ? { to: to.trim() } : {}) })));
      const r = await call('payMail', { race_id: raceId, targets });
      const skip = r.skipped.length ? ' ' + t('pq.mail_skip', { l: r.skipped.map(x => `${x.name} (${x.why})`).join(', ') }) : '';
      if (r.sent.length) toast(t('pq.mail_ok', { n: r.sent.length }) + (single ? ' → ' + r.sent[0].to : '') + skip);
      else toast(t('pq.mail_none') + skip, { err: true });
    } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  return <div class="row wrap pq-mail noprint" id="pq-mail">
    {single && <input type="email" class="grow" name="pq_to" placeholder={t('pq.mail_to')} aria-label={t('pq.mail_to')} value={to} onInput={e => setTo((e.target as HTMLInputElement).value)} />}
    <Button size="small" busy={busy} onClick={send} id="pq-mail-send">{busy ? t('pq.mail_sending') : single ? t('pq.mail') : t('pq.mail_all', { n: groups.length })}</Button>
  </div>;
}

function PayDetails({ p }: { p: Pay }) {
  return <dl class="kv pq-kv">
    <dt>{t('pq.amount')}</dt><dd><b>{money(p.amount, p.cur)}</b></dd>
    <dt>{p.cur === 'EUR' ? t('pq.iban') : t('pq.account')}</dt><dd class="mono">{p.account}</dd>
    <dt>{t('pq.vs')}</dt><dd class="mono"><b>{p.vs}</b>{p.cur === 'EUR' && <small class="muted"> {t('pq.vs_eur')}</small>}</dd>
    <dt>{t('pq.msg')}</dt><dd>{p.msg}</dd>
    {p.recipient && <><dt>{t('pq.recipient')}</dt><dd>{p.recipient}</dd></>}
    {p.due && <><dt>{t('pq.due')}</dt><dd>{fmtD(p.due)}</dd></>}
    {p.cur !== 'EUR' && p.iban && <><dt>{t('pq.iban')}</dt><dd class="mono small">{p.iban}</dd></>}
    {p.swift && <><dt>{t('pq.swift')}</dt><dd class="mono">{p.swift}</dd></>}
  </dl>;
}

/**
 * QR platba pro vybrané přihlášky (0.21 payBulk): jedna přihláška / jedna společná platba → okno s QR; víc → volba Jedním převodem
 * (společný VS a jeden QR) nebo Každý zvlášť (mřížka QR k tisku). onChanged = data se změnila (společný VS, zaplaceno).
 */
export function PaySheet({ race, ids, rows, onClose, onChanged }: { race: Race; ids: string[]; rows: Entry[]; onClose: () => void; onChanged: () => void }) {
  const [info, setInfo] = useState<PI | null>(null);
  const [mode, setMode] = useState<'' | 'choose' | 'many'>('');
  const [busy, setBusy] = useState(false);
  const load = (list: string[], m: '' | 'many' = '') => call('payInfo', { race_id: race.id, ids: list }).then(r => {
    if (!r.account) { toast(t('pq.no_account'), { err: true }); onClose(); return; }
    if (!r.list.length) { toast(t('pq.nothing') + (r.skipped.length ? ' ' + t('pq.skipped', { l: r.skipped.map(x => `${x.name} (${x.why})`).join(', ') }) : ''), { err: true }); onClose(); return; }
    setInfo(r); setMode(r.list.length > 1 && m !== 'many' ? 'choose' : r.list.length > 1 ? 'many' : '');
  }).catch(e => { toastErr(e); onClose(); });
  useEffect(() => { load(ids); }, []);
  if (!info) return null;
  if (mode === 'choose') {
    const sel = rows.filter(e => ids.includes(e.id) && !e.paid && (e.fee.amount ?? 0) > 0);
    const by: Record<string, number> = {};
    for (const e of sel) by[e.fee.cur] = (by[e.fee.cur] ?? 0) + (e.fee.amount ?? 0);
    const mixed = Object.keys(by).length > 1;
    const joint = async () => {
      setBusy(true);
      try { const r = await call('paySharedSet', { race_id: race.id, ids, on: true }); onChanged(); toast(t('pay.shared_set', { v: r.vs })); await load(ids); } catch (e) { toastErr(e); } finally { setBusy(false); }
    };
    return (
      <Sheet title={t('pq.choose', { n: ids.length })} onClose={onClose} actions={<Button onClick={onClose}>{t('cancel')}</Button>}>
        <div class="stack" id="pq-choose">
          <p>{t('pq.choose_due', { a: Object.entries(by).map(([c, v]) => money(v, c)).join(' + ') })}</p>
          {mixed && <div class="banner warn small">{t('pq.mixed')}</div>}
          <button type="button" class="btn pq-opt" disabled={mixed || busy} onClick={joint} id="pq-one"><b>{t('pq.one')}</b><small class="muted">{t('pq.one_s')}</small></button>
          <button type="button" class="btn pq-opt" onClick={() => setMode('many')} id="pq-each"><b>{t('pq.each')}</b><small class="muted">{t('pq.each_s')}</small></button>
        </div>
      </Sheet>
    );
  }
  const markPaid = async (g: Group[]) => {
    const list = g.flatMap(x => x.items.filter(i => !i.paid && i.amount > 0).map(i => i.id));
    setBusy(true);
    try { await call('entriesBulk', { race_id: race.id, ids: list, action: 'paid', how: 'transfer' }); toast(t('pq.paid_done', { n: list.length })); onChanged(); onClose(); } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  const actions = <><Button onClick={onClose}>{t('pq.close')}</Button>
    {info.list.length === 1 && <Button busy={busy} onClick={() => markPaid(info.list)} id="pq-markpaid">{t('pq.paid_btn')}</Button>}
    <Button variant="primary" onClick={() => printJsx(<PayPrint info={info} />)} id="pq-print">{t('pq.print')}</Button></>;
  if (mode === 'many' || info.list.length > 1) {
    const p0 = info.list[0].pay!;
    return (
      <Sheet title={t('pq.many', { n: info.list.length })} onClose={onClose} wide actions={actions}>
        <p class="small muted">{info.race} · {t('pq.many_head', { a: p0.account })}{p0.recipient ? ' · ' + p0.recipient : ''}{p0.due ? ' · ' + t('pq.t_due', { d: fmtD(p0.due) }) : ''}</p>
        {info.skipped.length > 0 && <p class="small">{t('pq.skipped', { l: info.skipped.map(x => `${x.name} (${x.why})`).join(', ') })}</p>}
        <MailPay raceId={race.id} race={info.race} groups={info.list} />
        <div class="pq-grid" id="pq-grid">{info.list.map(g => g.pay && <div class="pq-card" data-vs={g.vs}>
          <b>{g.name}</b>{g.shared ? <small class="muted">{g.items.map(i => i.name).join(', ')}</small> : g.club && <small class="muted">{g.club}</small>}
          <QrSvg text={g.pay.qr} size={150} />
          <dl class="kv"><dt>{t('pq.amount')}</dt><dd><b>{money(g.pay.amount, g.pay.cur)}</b></dd><dt>VS</dt><dd class="mono"><b>{g.pay.vs}</b></dd><dt>{t('pq.msg')}</dt><dd class="small">{g.pay.msg}</dd></dl>
          <ShareBar title={g.name} race={info.race} p={g.pay} /></div>)}</div>
      </Sheet>
    );
  }
  const g = info.list[0], p = g.pay!;
  return (
    <Sheet title={t('pq.title')} onClose={onClose} actions={actions}>
      <div class="stack" id="pq-one-sheet" data-vs={g.vs}>
        <p class="small muted" style={{ margin: 0 }}>{info.race} · <b>{g.name}</b></p>
        <div class="pq-row"><div><QrSvg text={p.qr} /><div class="small muted" style={{ textAlign: 'center' }}>{p.cur === 'EUR' ? t('pq.qr_eur') : t('pq.qr_czk')}</div></div><PayDetails p={p} /></div>
        {g.shared && <p class="small" id="pq-items"><b>{t('pq.shared_n', { n: g.items.length })}</b> {g.items.map(i => i.name + (i.paid ? ' ✓' : ' ' + money(i.amount, i.cur))).join(', ')}</p>}
        <ShareBar title={g.name} race={info.race} p={p} />
        <MailPay raceId={race.id} race={info.race} groups={[g]} single />
      </div>
    </Sheet>
  );
}

/** Tisk QR plateb (A4): jedna platba velká, víc v mřížce. */
function PayPrint({ info }: { info: PI }) {
  return <section class="pq-print">
    <div class="ph-race">{info.race}</div><h2>{t('pq.title')}</h2>
    <div class={info.list.length > 1 ? 'pq-pgrid' : ''}>{info.list.map(g => g.pay && <div class="pq-pcard">
      <b>{g.name}</b>{g.shared && <div class="small">{g.items.map(i => i.name).join(', ')}</div>}
      <QrSvg text={g.pay.qr} size={info.list.length > 1 ? 150 : 220} /><PayDetails p={g.pay} /></div>)}</div>
  </section>;
}

/** Potvrzení o zaplacení startovného (0.21.17.7): A4, jedno na platbu – jednotlivec nebo společná platba (všichni zaplacení se stejným VS). */
export function printReceipts(race: Race, ids: string[], rows: Entry[], recipient: string) {
  const act = rows.filter(e => e.status !== 'cancelled');
  const sel = act.filter(e => ids.includes(e.id));
  const paid = sel.filter(e => e.paid && (e.fee.amount ?? 0) > 0);
  if (!paid.length) { toast(t('rc.none'), { err: true }); return; }
  const cnt: Record<string, number> = {};
  for (const e of act) cnt[e.vs_eff] = (cnt[e.vs_eff] ?? 0) + 1;
  const groups = new Map<string, Entry[]>();
  for (const e of paid) {
    const shared = cnt[e.vs_eff] > 1;
    const key = shared ? 'vs:' + e.vs_eff : 'id:' + e.id;
    if (!groups.has(key)) groups.set(key, shared ? act.filter(x => x.vs_eff === e.vs_eff && x.paid && (x.fee.amount ?? 0) > 0) : [e]);
  }
  if (sel.length > paid.length) toast(t('rc.skip', { n: sel.length - paid.length }));
  const raceName = (lang.value === 'en' && race.name_en) || race.name;
  const range = fmtD(race.date_from) + (race.date_to && race.date_to !== race.date_from ? ' – ' + fmtD(race.date_to) : '');
  const nm = (e: Entry) => `${e.person.first_name} ${e.person.last_name}`;
  const catName = (e: Entry) => { const c = race.categories.find(x => x.id === e.category_id); return c ? (lang.value === 'en' && c.name_en) || c.name : ''; };
  printJsx([...groups.values()].map(es => {
    const one = es.length === 1, e0 = es[0], cur = e0.fee.cur;
    const total = es.reduce((a, e) => a + (e.fee.amount ?? 0), 0);
    const hows = [...new Set(es.map(e => e.paid_how ? t('pay.h_' + e.paid_how) : ''))].filter(Boolean).join(', ');
    const dates = [...new Set(es.map(e => e.paid_at).filter(Boolean))].sort();
    const clubs = [...new Set(es.map(e => e.person.club).filter(Boolean))] as string[];
    const payer = one ? nm(e0) + (e0.person.club ? ', ' + e0.person.club : '') : (clubs.length === 1 ? clubs[0] : t('rc.shared')) + ' (' + t('rc.n', { n: es.length }) + ')';
    return (
      <section class="rc-page">
        <div class="ph-race">{recipient}</div>
        <h2>{t('rc.title')}</h2>
        <table class="rc-kv"><tbody>
          <tr><th>{t('rc.race')}</th><td><b>{raceName}</b> · {range}{race.place ? ' · ' + race.place : ''}</td></tr>
          {recipient && <tr><th>{t('rc.recipient')}</th><td>{recipient}</td></tr>}
          <tr><th>{t('rc.payer')}</th><td>{payer}</td></tr>
          <tr><th>{t('rc.how')}</th><td>{hows || '–'}{e0.paid_how !== 'cash' ? <> · VS <span class="mono">{e0.vs_eff}</span></> : ''}</td></tr>
          <tr><th>{t('rc.date')}</th><td>{dates.length ? dates.map(fmtD).join(', ') : '–'}</td></tr>
        </tbody></table>
        <table class="ph-t rc-t"><thead><tr><th>{t('rc.who')}</th><th>{t('rc.cat')}</th><th>{t('rc.discs')}</th><th class="num">{t('rc.amount')}</th></tr></thead>
          <tbody>{es.map(e => <tr><td>{nm(e)}{!one && e.person.club && clubs.length > 1 ? <span class="muted"> ({e.person.club})</span> : ''}</td><td>{catName(e)}</td><td>{e.events.join(', ')}</td>
            <td class="num">{money(e.fee.amount ?? 0, e.fee.cur)}</td></tr>)}
            <tr class="rc-tot"><td colSpan={3}><b>{t('rc.total')}</b></td><td class="num"><b>{money(total, cur)}</b></td></tr></tbody></table>
        <p>{t(one ? 'rc.text' : 'rc.text_n')}</p>
        <div class="rc-sign"><div>{race.place && <>{t('rc.place', { p: race.place })}<br /></>}{t('rc.issued', { d: fmtD(today()) })}</div><div class="rc-sig">{t('rc.sign')}<br /><br /><br />…………………………………………</div></div>
      </section>);
  }));
}

/** Tiskový přehled plateb (0.21 paymentsHtml): souhrn, převody podle VS (společná platba = jeden řádek), hotově, kartou, nezaplaceno. */
export function printPayments(race: Race, rows: Entry[]) {
  const act = rows.filter(e => e.status !== 'cancelled');
  const amt = (e: Entry) => e.fee.amount ?? 0;
  const sum = (l: Entry[]) => { const by: Record<string, number> = {}; for (const e of l) by[e.fee.cur] = (by[e.fee.cur] ?? 0) + amt(e); return Object.entries(by).filter(x => x[1]).map(([c, v]) => money(v, c)).join(' + ') || money(0); };
  const paid = act.filter(e => e.paid), unpaid = act.filter(e => !e.paid && amt(e) > 0), free = act.filter(e => amt(e) === 0 && !e.fee.missing);
  const by = (h: string) => paid.filter(e => (e.paid_how || 'transfer') === h);
  const nm = (e: Entry) => `${e.person.last_name} ${e.person.first_name}`;
  const tr: Record<string, Entry[]> = {};
  for (const e of by('transfer')) (tr[e.vs_eff] ??= []).push(e);
  const raceName = (lang.value === 'en' && race.name_en) || race.name;
  const Tbl = ({ head, body, total }: { head: string[]; body: preact.ComponentChildren[]; total: string }) => <table class="ph-t po-t">
    <thead><tr>{head.map((h, i) => <th class={i === head.length - 1 ? 'num' : ''}>{h}</th>)}</tr></thead>
    <tbody>{body.length ? body : <tr><td colSpan={head.length} class="muted">–</td></tr>}</tbody>
    <tfoot><tr><td colSpan={head.length - 1}><b>{t('po.total')}</b></td><td class="num"><b>{total}</b></td></tr></tfoot></table>;
  const simple = (l: Entry[]) => l.map(e => <tr><td>{nm(e)}</td><td>{e.person.club ?? ''}</td><td>{fmtD(e.paid_at)}</td><td class="num">{money(amt(e), e.fee.cur)}</td></tr>);
  printJsx(<section class="po-page">
    <div class="ph-race">{raceName}</div><h2>{t('po.title')}</h2>
    <p class="small">{t('po.printed', { d: new Date().toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ') })}</p>
    <table class="ph-t po-sum"><tbody>
      <tr><td>{t('po.due', { n: act.length })}</td><td class="num">{sum(act)}</td></tr>
      <tr><td>{t('po.transfer')}</td><td class="num">{sum(by('transfer'))}</td></tr><tr><td>{t('po.cash')}</td><td class="num">{sum(by('cash'))}</td></tr>
      <tr><td>{t('po.card')}</td><td class="num">{sum(by('card'))}</td></tr><tr><td><b>{t('po.paid')}</b></td><td class="num"><b>{sum(paid)}</b></td></tr>
      <tr><td>{t('po.unpaid', { n: unpaid.length })}</td><td class="num">{sum(unpaid)}</td></tr><tr><td>{t('po.free')}</td><td class="num">{free.length}</td></tr>
    </tbody></table>
    <h3>{t('po.h_transfer')}</h3>
    <Tbl head={[t('po.vs'), t('po.who'), t('po.date'), t('po.amount')]} total={sum(by('transfer'))} body={Object.entries(tr).sort((a, b) => a[0].localeCompare(b[0])).map(([vs, es]) =>
      <tr><td class="mono">{vs}</td><td>{es.length > 1 && <b>{es[0].person.club || t('rc.shared')} ({es.length}): </b>}{es.map(nm).join(', ')}</td><td>{fmtD(es[0].paid_at)}</td><td class="num">{sum(es)}</td></tr>)} />
    <h3>{t('po.h_cash')}</h3><Tbl head={[t('rc.who'), t('po.club'), t('po.date'), t('po.amount')]} total={sum(by('cash'))} body={simple(by('cash'))} />
    <h3>{t('po.h_card')}</h3><Tbl head={[t('rc.who'), t('po.club'), t('po.date'), t('po.amount')]} total={sum(by('card'))} body={simple(by('card'))} />
    <h3>{t('po.h_unpaid')}</h3><Tbl head={[t('rc.who'), t('po.club'), t('po.vs'), t('po.method'), t('po.amount')]} total={sum(unpaid)}
      body={unpaid.map(e => <tr><td>{nm(e)}</td><td>{e.person.club ?? ''}</td><td class="mono">{e.vs_eff}</td><td>{e.pay_method ? t('pay.m_' + e.pay_method) : ''}</td><td class="num">{money(amt(e), e.fee.cur)}</td></tr>)} />
  </section>);
}
