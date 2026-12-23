import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Field, Select, Sheet, TextArea, toast, toastErr } from '../shared/ui';
import type { Race } from './races';

/**
 * Zpráva účastníkům (2.9.6, jako 0.21 od 0.18.1 / 0.18.4): komu (všem přihlášeným, nezaplaceným, jedné disciplíně), kudy (upozorněním
 * i e-mailem, jen upozorněním – závodníci s účtem, jen e-mailem), předmět a text (nejvýš 1000 znaků). Počty příjemců předem, historie.
 * Nejvýš 10 zpráv za den na závod; odhlášení ne.
 */
addTexts({
  'ms.btn': 'Zpráva účastníkům', 'ms.close': 'Zavřít', 'ms.title': 'Zpráva účastníkům', 'ms.to': 'Komu', 'ms.all': 'Všem přihlášeným', 'ms.unpaid': 'Nezaplaceným', 'ms.disc': 'Disciplína: {d}',
  'ms.via': 'Jak poslat', 'ms.both': 'Upozorněním i e-mailem', 'ms.push': 'Jen upozorněním (závodníci s účtem)', 'ms.mail': 'Jen e-mailem',
  'ms.subj': 'Předmět', 'ms.text': 'Text zprávy', 'ms.left': '{n} / 1000 znaků', 'ms.send': 'Odeslat', 'ms.count': 'Příjemců: {n} – upozornění (účet závodníka): {a}, e-mail: {m}.',
  'ms.none': 'Bez účtu i e-mailu (nedostanou nic): {n}.', 'ms.limit': 'Dnes ještě {n} zpráv.', 'ms.nomail': 'E-maily nejsou nastavené (Nastavení → E-maily) – zpráva půjde jen upozorněním.',
  'ms.sent': 'Zpráva odeslána {n} příjemcům.', 'ms.hist': 'Odeslané zprávy', 'ms.hist_n': '{n} příjemců', 'ms.hint': 'Přijde do zvonečku a telefonu závodníkům s účtem a e-mailem každému, kdo má e-mail (i bez účtu). Odhlášeným ne.',
}, {
  'ms.btn': 'Message participants', 'ms.close': 'Close', 'ms.title': 'Message participants', 'ms.to': 'To', 'ms.all': 'All entered', 'ms.unpaid': 'Unpaid', 'ms.disc': 'Event: {d}',
  'ms.via': 'Send by', 'ms.both': 'Notification and e-mail', 'ms.push': 'Notification only (racers with an account)', 'ms.mail': 'E-mail only',
  'ms.subj': 'Subject', 'ms.text': 'Message', 'ms.left': '{n} / 1000 characters', 'ms.send': 'Send', 'ms.count': 'Recipients: {n} – notification (racer account): {a}, e-mail: {m}.',
  'ms.none': 'Without account and e-mail (get nothing): {n}.', 'ms.limit': '{n} messages left today.', 'ms.nomail': 'E-mails are not set up (Settings → E-mails) – the message goes as a notification only.',
  'ms.sent': 'Message sent to {n} recipients.', 'ms.hist': 'Sent messages', 'ms.hist_n': '{n} recipients', 'ms.hint': 'Racers with an account get it in the bell and on their phone, everybody with an e-mail by e-mail (also without an account). Not withdrawn entries.',
});

type Info = Ret<'raceMessageInfo'>;

export function MessageSheet({ race, onClose }: { race: Race; onClose: () => void }) {
  const [f, setF] = useState({ to: 'all', via: 'both' as 'both' | 'push' | 'mail', title: '', text: '' });
  const [info, setInfo] = useState<Info | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => { call('raceMessageInfo', { race_id: race.id, to: f.to, via: f.via }).then(setInfo).catch(toastErr); }, [f.to, f.via]);
  const send = async () => {
    setBusy(true);
    try {
      const r = await call('raceMessageSend', { race_id: race.id, ...f });
      setInfo(r); toast(t('ms.sent', { n: r.sent })); setF({ ...f, title: '', text: '' });
    } catch (e) { toastErr(e); } finally { setBusy(false); }
  };
  const fmt = (at: number) => new Date(at * 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { day: 'numeric', month: 'numeric', hour: '2-digit', minute: '2-digit' });
  const toLabel = (to: string) => to === 'all' ? t('ms.all') : to === 'unpaid' ? t('ms.unpaid') : t('ms.disc', { d: info?.discs.find(d => d.key === to)?.label ?? to });
  return (
    <Sheet title={t('ms.title')} onClose={onClose} wide actions={<><Button onClick={onClose}>{t('ms.close')}</Button>
      <Button variant="primary" busy={busy} disabled={!info?.n || !info.left || !f.title.trim() || !f.text.trim()} onClick={send} id="ms-send">{t('ms.send')}</Button></>}>
      <div class="stack" id="ms">
        <p class="small muted" style={{ margin: 0 }}>{t('ms.hint')}</p>
        <div class="grid2">
          <Select label={t('ms.to')} name="to" value={f.to} onInput={v => setF({ ...f, to: v })} options={[['all', t('ms.all')], ['unpaid', t('ms.unpaid')], ...(info?.discs ?? []).map(d => [d.key, t('ms.disc', { d: d.label })] as [string, string])]} />
          <Select label={t('ms.via')} name="via" value={f.via} onInput={v => setF({ ...f, via: v as 'both' })} options={[['both', t('ms.both')], ['push', t('ms.push')], ['mail', t('ms.mail')]]} />
        </div>
        {info && <p class="small" id="ms-count">{t('ms.count', { n: info.n, a: info.acc, m: info.mail })} {info.none > 0 && t('ms.none', { n: info.none })} <b>{t('ms.limit', { n: info.left })}</b></p>}
        {info && !info.mail_ready && <p class="banner warn small">{t('ms.nomail')}</p>}
        <Field label={t('ms.subj')} name="title" value={f.title} maxLength={120} onInput={v => setF({ ...f, title: v })} />
        <TextArea label={t('ms.text')} name="text" rows={5} value={f.text} onInput={v => setF({ ...f, text: v.slice(0, 1000) })} hint={t('ms.left', { n: f.text.length })} />
        {info && info.history.length > 0 && <section class="stack" id="ms-hist"><h3>{t('ms.hist')}</h3>
          {info.history.map(h => <div class="ms-h"><div class="small muted">{fmt(h.at)} · {h.by} · {toLabel(h.to)} · {t('ms.' + h.via)} · {t('ms.hist_n', { n: h.n })}</div><b>{h.title}</b><div class="small">{h.text}</div></div>)}</section>}
      </div>
    </Sheet>
  );
}
