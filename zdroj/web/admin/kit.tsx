import { signal } from '@preact/signals';
import type { ComponentChildren } from 'preact';
import { addTexts, t } from '../shared/i18n';
import { Badge, Bib } from '../shared/ui';

/**
 * Společné prvky administrace (2.7.2 – sjednocení): přepínač pohledů, závodník (číslo v barvě sady, „Příjmení Jméno“, klub),
 * stavy přihlášky a výsledku. Klepnutí na závodníka kdekoli v závodě otevře kartu přihlášky (openEntry → RacePage).
 */
addTexts({ 'k.prov': 'průběžné', 'k.final': 'konečné', 'k.ok': 'OK', 'k.check': 'ke kontrole', 'k.cancelled': 'odhlášená', 'k.open': 'Otevřít přihlášku' },
  { 'k.prov': 'provisional', 'k.final': 'final', 'k.ok': 'OK', 'k.check': 'to check', 'k.cancelled': 'cancelled', 'k.open': 'Open entry' });

/** Jméno vždy „Příjmení Jméno“. */
export const nm = (first: string | null | undefined, last: string | null | undefined) => [last, first].filter(Boolean).join(' ');

/** Přihláška k otevření (id přihlášky v aktuálním závodě). */
export const openEntry = signal<string | null>(null);

/** Přepínač pohledů (jeden styl pro celou aplikaci). Čipy (.chip) jsou jen pro vícenásobný výběr ve formulářích. */
export function Seg<K extends string>({ items, value, onChange, id, wrap }: { items: [K, ComponentChildren][]; value: K; onChange: (k: K) => void; id?: string; wrap?: boolean }) {
  return (
    <div class={'seg' + (wrap ? ' wrap' : '')} role="group" id={id}>
      {items.map(([k, l]) => <button type="button" class={k === value ? 'on' : ''} aria-pressed={k === value} onClick={() => onChange(k)} data-seg={k}>{l}</button>)}
    </div>
  );
}

/** Závodník: číslo v barvě sady, „Příjmení Jméno“, pod tím klub (a doplněk). Klepnutí na jméno otevře přihlášku. */
export function Racer({ id, bib, color, first, last, club, extra, strong = true }: { id?: string | null; bib?: number | null; color?: string | null; first?: string | null; last?: string | null;
  club?: string | null; extra?: ComponentChildren; strong?: boolean }) {
  const name = nm(first, last) || '—';
  const open = id ? (e: Event) => { e.stopPropagation(); openEntry.value = id; } : undefined;
  return (
    <span class="racer">
      {bib !== undefined && <Bib n={bib ?? null} color={color} />}
      <span class="racer-t">
        {open ? <button type="button" class={'racer-n' + (strong ? ' b' : '')} onClick={open} title={t('k.open')}>{name}</button> : <span class={'racer-n' + (strong ? ' b' : '')}>{name}</span>}
        {(club || extra) && <small class="muted">{club}{club && extra ? ' · ' : ''}{extra}</small>}
      </span>
    </span>
  );
}

/** Průběžné / konečné. */
export const ResFlag = ({ complete }: { complete: boolean }) => <Badge kind={complete ? 'good' : 'warn'}>{complete ? t('k.final') : t('k.prov')}</Badge>;

/** Stav přihlášky. */
export const EntryStatus = ({ status }: { status: string }) => status === 'check' ? <Badge kind="warn">{t('k.check')}</Badge>
  : status === 'cancelled' ? <Badge>{t('k.cancelled')}</Badge> : <Badge kind="good">{t('k.ok')}</Badge>;

/** Stav výsledku (DNS / DNF / DSQ / na trati). */
export const ResStatus = ({ s }: { s: string }) => !s ? null : s === 'RUN' ? <Badge kind="info">{t('rx.run')}</Badge> : s === 'WAIT' ? null : <Badge kind="bad">{s}</Badge>;
