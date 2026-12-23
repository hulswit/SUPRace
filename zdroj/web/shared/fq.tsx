import { addTexts, lang, t } from './i18n';

/** Body vítěze podle kvality startovního pole (jako 0.21 od 0.17.4): tabulka kategorií, do dne závodu odhad. */
addTexts({
  'fq.t': 'Body vítěze podle kvality startovního pole', 'fq.est': 'Body vítěze (odhad)', 'fq.cat': 'Kategorie', 'fq.n': 'Přihlášeno', 'fq.v': 'Body vítěze',
  'fq.note': 'Odhad podle aktuálních přihlášek a rankingu k dnešnímu dni. Konečná hodnota se určí v den závodu.',
}, {
  'fq.t': 'Winner points by field quality', 'fq.est': 'Winner points (estimate)', 'fq.cat': 'Category', 'fq.n': 'Entered', 'fq.v': 'Winner points',
  'fq.note': 'Estimate based on current entries and today’s ranking. The final value is set on race day.',
});

const EN: Record<string, string> = { 'Muži': 'Men', 'Ženy': 'Women', 'Chlapci': 'Boys', 'Dívky': 'Girls', 'Sport – muži': 'Sport – men', 'Sport – ženy': 'Sport – women', 'Prone – muži': 'Prone – men', 'Prone – ženy': 'Prone – women' };
export const fqName = (n: string) => lang.value === 'en' ? EN[n] ?? n : n;
const nf = (n: number) => n.toLocaleString(lang.value === 'en' ? 'en-GB' : 'cs-CZ');
export type FqCup = { name: string; short: string; main: boolean; est: boolean; tables: { table: string; n: number; v: number }[] };

/** Karta s tabulkou (veřejný web závodu, přehled závodu v administraci). */
export function FqCards({ cups, cls = 'card' }: { cups: FqCup[]; cls?: string }) {
  const list = cups.filter(c => c.tables.length);
  return <>{list.map(c => (
    <section class={cls + ' fqcard'} id="fq-card">
      <h3>{c.est ? t('fq.est') : t('fq.t')}{list.length > 1 || !c.main ? ' · ' + (c.short || c.name) : ''}</h3>
      <div class="tablewrap"><table class="table fqtbl"><thead><tr><th>{t('fq.cat')}</th><th class="num">{t('fq.n')}</th><th class="num">{t('fq.v')}</th></tr></thead>
        <tbody>{c.tables.map(x => <tr><td>{fqName(x.table)}</td><td class="num">{x.n}</td><td class="num"><b>{c.est ? '≈ ' : ''}{nf(x.v)}</b></td></tr>)}</tbody></table></div>
      {c.est && <p class="small muted" style={{ margin: '6px 0 0' }}>{t('fq.note')}</p>}
    </section>))}</>;
}

/** Jeden řádek (kalendář): „Body vítěze podle kvality startovního pole: Muži 1 850 · Ženy 1 400“. */
export function FqLine({ c }: { c: { est: boolean; fqt: { table: string; v: number }[] } }) {
  if (!c.fqt.length) return null;
  return <div class="small muted fqline" title={c.est ? t('fq.note') : t('fq.t')}>{c.est ? t('fq.est') : t('fq.t')}: {c.fqt.map(x => fqName(x.table) + ' ' + (c.est ? '≈ ' : '') + nf(x.v)).join(' · ')}</div>;
}
