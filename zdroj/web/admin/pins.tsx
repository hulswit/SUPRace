import { useEffect, useState } from 'preact/hooks';
import { call, type Ret } from '../shared/api';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Field, Select, Sheet, toast, toastErr, ask } from '../shared/ui';
import type { Race } from './races';
import { status } from './store';

/**
 * PINy závodu (2.9.46, jako 0.21): časomíra (telefony na startu a v cíli) a správa závodu (pořadatel bez účtu – administrace jen tohoto závodu).
 * Vlastní PIN 4–6 číslic bez kontroly složitosti, jinak náhodný; pořadatel si PIN kdykoli znovu zobrazí (záznam změn), PIN správy jen PINy časomíry.
 */
type Pin = Ret<'pinsList'>[number];
const dt = (sec: number) => new Date(sec * 1000).toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ', { day: 'numeric', month: 'numeric', hour: '2-digit', minute: '2-digit' });
const viaPin = () => status.value?.me.kind === 'pin';

export function PinsCard({ race }: { race: Race }) {
  const [pins, setPins] = useState<Pin[]>([]);
  const [add, setAdd] = useState(false);
  const [edit, setEdit] = useState<Pin | null>(null);
  const [shown, setShown] = useState<{ label: string; pin: string; kind: string } | null>(null);
  const [open, setOpen] = useState<Record<string, string>>({});
  const load = () => call('pinsList', { race_id: race.id }).then(setPins).catch(toastErr);
  useEffect(() => { load(); }, [race.id]);
  const now = Date.now() / 1000;
  const del = async (p: Pin) => {
    if (!await ask(t('pin.del_q', { l: p.label }), { danger: true })) return;
    try { await call('pinDelete', { race_id: race.id, id: p.id }); toast(t('pin.deleted')); load(); } catch (e) { toastErr(e); }
  };
  const show = async (p: Pin) => {
    if (open[p.id]) { const o = { ...open }; delete o[p.id]; setOpen(o); return; }
    try { const r = await call('pinShow', { race_id: race.id, id: p.id }); setOpen({ ...open, [p.id]: r.pin }); } catch (e) { toastErr(e); }
  };
  const loginUrl = new URL('administrace#pin/' + encodeURIComponent(race.slug), location.href.split('#')[0].replace(/[^/]*$/, '')).href;
  return (
    <div class="card stack" id="pins">
      <div class="row"><h2 class="grow" style={{ margin: 0 }}>{t('pin.title')}</h2><Button onClick={() => setAdd(true)} id="pin-add">+ {t('pin.add')}</Button></div>
      <p class="small muted" style={{ margin: 0 }}>{t('pin.hint2')}</p>
      {pins.length > 0 && <div class="tablewrap"><table class="table" id="pin-list">
        <thead><tr><th>{t('pin.label')}</th><th>{t('pin.kind')}</th><th>PIN</th><th>{t('pin.valid')}</th><th>{t('pin.used')}</th><th /></tr></thead>
        <tbody>{pins.map(p => <tr data-pin={p.label}>
          <td>{p.label}{p.valid_to < now ? <small class="muted"> · {t('pin.expired')}</small> : ''}{p.mine ? <small class="muted"> · {t('pin.mine')}</small> : ''}</td>
          <td><span class={'badge' + (p.kind === 'manage' ? ' warn' : p.kind === 'chip' || p.kind === 'desk' ? ' good' : '')}>{t('pin.k_' + p.kind)}</span></td>
          <td class="nowrap">{open[p.id] ? <b class="mono pin-val" data-pinval>{open[p.id]}</b> : <span class="muted">••••</span>}
            {p.can_show && <> <button type="button" class="btn small" data-show={p.label} title={t(open[p.id] ? 'pin.hide' : 'pin.show')} onClick={() => show(p)}>{open[p.id] ? '🙈' : '👁'}</button></>}</td>
          <td class="small">{dt(p.valid_from)} – {dt(p.valid_to)}</td><td class="small">{p.last_used_at ? dt(p.last_used_at) : '—'}</td>
          <td class="nowrap">{!p.mine && !(viaPin() && p.kind !== 'timing') && <><Button size="small" onClick={() => setEdit(p)} data-pin-edit={p.label}>{t('pin.edit')}</Button> <Button size="small" variant="danger" onClick={() => del(p)}>{t('pin.delete')}</Button></>}</td></tr>)}</tbody></table></div>}
      {pins.some(p => p.kind === 'manage' || p.kind === 'desk') && <p class="small muted" style={{ margin: 0 }} id="pin-manage-url">{t('pin.manage_url')} <a href={loginUrl} target="_blank" rel="noopener">{loginUrl}</a></p>}
      {edit && <PinSheet race={race} pin={edit} onClose={() => setEdit(null)} onDone={() => { setEdit(null); load(); }} />}
      {add && <PinSheet race={race} onClose={() => setAdd(false)} onDone={(label, pin, kind) => { setAdd(false); setShown({ label, pin, kind }); load(); }} />}
      {shown && (
        <Sheet title={t('pin.created')} onClose={() => setShown(null)} actions={<Button variant="primary" onClick={() => setShown(null)}>{t('pin.noted')}</Button>}>
          <p>{shown.label} · {t('pin.k_' + shown.kind)}</p>
          <p class="pin-big" id="pin-value">{shown.pin}</p>
          <div class="banner small">{shown.kind === 'manage' || shown.kind === 'desk' ? <>{t('pin.manage_url')} <b>{loginUrl}</b></> : shown.kind === 'chip' ? t('pin.chip_use') : t('pin.timing_use')}</div>
        </Sheet>
      )}
    </div>
  );
}

function PinSheet({ race, pin: edit, onClose, onDone }: { race: Race; pin?: Pin; onClose: () => void; onDone: (label: string, pin: string, kind: string) => void }) {
  // výchozí platnost: od teď do konce posledního dne závodu (+1 den rezerva)
  const end = new Date((race.date_to || race.date_from) + 'T23:59:00'); end.setDate(end.getDate() + 1);
  const toLocal = (d: Date) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
  const [kind, setKind] = useState<'timing' | 'manage' | 'chip' | 'desk'>((edit?.kind as 'timing') ?? 'timing');
  const [label, setLabel] = useState(edit?.label ?? t('pin.default_label'));
  const [pin, setPin] = useState('');
  const [from, setFrom] = useState(toLocal(edit ? new Date(edit.valid_from * 1000) : new Date()));
  const [to, setTo] = useState(toLocal(edit ? new Date(edit.valid_to * 1000) : end));
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const save = async () => {
    const vf = Math.floor(new Date(from).getTime() / 1000), vt = Math.floor(new Date(to).getTime() / 1000);
    if (!(vt > vf)) { toast(t('pin.bad_range'), { err: true }); return; }
    if (edit) {   // 2.9.96: úprava označení a platnosti
      setBusy(true);
      try { await call('pinUpdate', { race_id: race.id, id: edit.id, label: label.trim(), valid_from: vf, valid_to: vt }); toast(t('saved')); onDone('', '', ''); }
      catch (e) { toastErr(e); } finally { setBusy(false); }
      return;
    }
    const p = pin.replace(/\s+/g, '');
    if (p && !/^\d{4,6}$/.test(p)) { setErr(t('pin.bad_format')); return; }
    setBusy(true); setErr('');
    try { const r = await call('pinCreate', { race_id: race.id, label: label.trim(), valid_from: vf, valid_to: vt, kind, pin: p }); onDone(label.trim(), r.pin, kind); }
    catch (e) { const f = (e as { fields?: Record<string, string> }).fields; if (f?.pin) setErr(f.pin); else toastErr(e); } finally { setBusy(false); }
  };
  return (
    <Sheet title={edit ? t('pin.edit_t', { l: edit.label }) : t('pin.add')} onClose={onClose} actions={<><Button onClick={onClose}>{t('cancel')}</Button><Button variant="primary" busy={busy} onClick={save} id="pin-save">{edit ? t('save') : t('pin.create')}</Button></>}>
      <div class="stack">
        {!viaPin() && !edit && <Select label={t('pin.kind')} name="kind" value={kind} onInput={v => { setKind(v as 'timing'); if ([t('pin.default_label'), t('pin.default_manage'), t('pin.default_chip'), t('pin.default_desk')].includes(label)) setLabel(t(v === 'manage' ? 'pin.default_manage' : v === 'chip' ? 'pin.default_chip' : v === 'desk' ? 'pin.default_desk' : 'pin.default_label')); }}
          options={[['timing', t('pin.k_timing')], ['manage', t('pin.k_manage')], ['desk', t('pin.k_desk')], ['chip', t('pin.k_chip')]]} />}
        <small class="muted">{t(kind === 'manage' ? 'pin.manage_hint' : kind === 'chip' ? 'pin.chip_hint' : kind === 'desk' ? 'pin.desk_hint' : 'pin.timing_hint')}</small>
        <Field label={t('pin.label')} name="label" value={label} onInput={setLabel} />
 {!edit && <Field label={t('pin.own')} name="pin" value={pin} onInput={v => { setPin(v.replace(/[^\d]/g, '').slice(0, 6)); setErr(''); }} inputMode="numeric" placeholder={t('pin.own_ph')} error={err} hint={t('pin.own_hint')} />}
        <Field label={t('pin.from')} name="from" type="datetime-local" value={from} onInput={setFrom} />
        <Field label={t('pin.to')} name="to" type="datetime-local" value={to} onInput={setTo} />
      </div>
    </Sheet>
  );
}

addTexts({
  'pin.title': 'PINy závodu', 'pin.edit': 'Upravit', 'pin.edit_t': 'Upravit PIN „{l}“', 'pin.hint2': 'PIN časomíry dejte lidem na startu a v cíli – přihlásí se jím jen do časomíry tohoto závodu. PIN správy závodu otevře administraci jen tohoto závodu se vším jako pořadatel (bez účtu). PIN si můžete kdykoli znovu zobrazit 👁.',
  'pin.add': 'Nový PIN', 'pin.label': 'Označení', 'pin.kind': 'Druh', 'pin.k_timing': 'Časomíra', 'pin.k_manage': 'Správa závodu', 'pin.valid': 'Platnost', 'pin.used': 'Naposledy použit',
  'pin.delete': 'Smazat', 'pin.expired': 'neplatný', 'pin.mine': 'přihlášeni jím', 'pin.show': 'Zobrazit PIN', 'pin.hide': 'Skrýt PIN',
  'pin.del_q': 'Smazat PIN „{l}“? Přihlášená zařízení se odhlásí.', 'pin.deleted': 'PIN smazán.', 'pin.created': 'PIN vytvořen', 'pin.noted': 'Hotovo',
  'pin.timing_use': 'Přihlášení: Časomíra → závod → PIN.', 'pin.manage_url': 'Přihlášení PINem správy: administrace → „PIN závodu“:',
  'pin.default_label': 'Cíl', 'pin.default_manage': 'Správa závodu', 'pin.from': 'Platí od', 'pin.to': 'Platí do', 'pin.create': 'Vytvořit', 'pin.bad_range': 'Konec platnosti musí být po začátku.',
  'pin.own': 'Vlastní PIN (nepovinné)', 'pin.own_ph': 'prázdné = náhodný 6místný', 'pin.own_hint': '4 až 6 číslic.', 'pin.bad_format': 'PIN musí mít 4 až 6 číslic.',
  'pin.timing_hint': 'Jen časomíra tohoto závodu – starty, dojezdy, kamera; žádné kontakty ani nastavení.',
  'pin.manage_hint': 'Administrace jen tohoto závodu se vším jako pořadatel (registrace s kontakty, platby, rozjížďky, výsledky, nastavení, PINy časomíry). Dávejte jen pořadatelům.',
  'pin.k_chip': 'Čipová časomíra', 'pin.default_chip': 'Most čipů', 'pin.chip_hint': 'Jen pro most u dekodéru čipové časomíry – smí posílat průjezdy do tohoto závodu, nic jiného (ani do časomíry v telefonu).',
  'pin.chip_use': 'Zadejte ho mostu čipové časomíry při spuštění (Nastavení → Čipová časomíra).',
  'pin.k_desk': 'Registrace', 'pin.default_desk': 'Registrace', 'pin.desk_hint': 'Celá záložka Registrace tohoto závodu: přihlášky (i kontakty), platby, startovní čísla, prezentace, hromadné přihlášky, startovní listina. Žádné jiné záložky ani nastavení. Přihlášení jako PIN správy (administrace → „PIN závodu“).',
}, {
  'pin.title': 'Race PINs', 'pin.edit': 'Edit', 'pin.edit_t': 'Edit PIN “{l}”', 'pin.hint2': 'Give the timing PIN to people at the start and finish – it signs in only to the timing of this race. The race management PIN opens the administration of this race only, with everything an organiser has (no account). You can show a PIN again at any time 👁.',
  'pin.add': 'New PIN', 'pin.label': 'Label', 'pin.kind': 'Type', 'pin.k_timing': 'Timing', 'pin.k_manage': 'Race management', 'pin.valid': 'Valid', 'pin.used': 'Last used',
  'pin.delete': 'Delete', 'pin.expired': 'expired', 'pin.mine': 'signed in with it', 'pin.show': 'Show PIN', 'pin.hide': 'Hide PIN',
  'pin.del_q': 'Delete PIN “{l}”? Signed-in devices are signed out.', 'pin.deleted': 'PIN deleted.', 'pin.created': 'PIN created', 'pin.noted': 'Done',
  'pin.timing_use': 'Sign in: Timing → race → PIN.', 'pin.manage_url': 'Sign in with the management PIN: administration → “Race PIN”:',
  'pin.default_label': 'Finish', 'pin.default_manage': 'Race management', 'pin.from': 'Valid from', 'pin.to': 'Valid to', 'pin.create': 'Create', 'pin.bad_range': 'The end must be after the start.',
  'pin.own': 'Own PIN (optional)', 'pin.own_ph': 'empty = random 6 digits', 'pin.own_hint': '4 to 6 digits.', 'pin.bad_format': 'The PIN must have 4 to 6 digits.',
  'pin.timing_hint': 'Timing of this race only – starts, finishes, camera; no contacts or settings.',
  'pin.manage_hint': 'Administration of this race only with everything an organiser has (entries with contacts, payments, heats, results, settings, timing PINs). Give it to organisers only.',
  'pin.k_chip': 'Chip timing', 'pin.default_chip': 'Chip bridge', 'pin.chip_hint': 'Only for the bridge at the chip timing decoder – it may send passings to this race and nothing else (not even phone timing).',
  'pin.chip_use': 'Enter it into the chip timing bridge when starting it (Settings → Chip timing).',
  'pin.k_desk': 'Registration', 'pin.default_desk': 'Registration', 'pin.desk_hint': 'The whole Registration tab of this race: entries (incl. contacts), payments, start numbers, check-in, bulk entries, start list. No other tabs or settings. Sign in like the management PIN (administration → “Race PIN”).',
});
