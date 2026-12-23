import { render, type ComponentChildren } from 'preact';
import { useState } from 'preact/hooks';
import type { Ret } from '../shared/api';
import { inkOn } from '../shared/color';
import { addTexts, lang, t } from '../shared/i18n';
import { Button, Sheet, toast } from '../shared/ui';
import { nm } from './kit';
import type { Race } from './races';

/**
 * Tisk rozjížděk (2.8.16, jako 0.21): každá rozjížďka na jeden list A4 na šířku, v pořadí harmonogramu – pozice na startu, číslo v barvě
 * sady, jméno, klub a prázdný sloupec „Pořadí v cíli“ (u rozjížďky s měřením i „Čas“) pro ruční zápis. Výběr: všechny nasazené,
 * jen nedojeté, nebo jedna konkrétní rozjížďka. Bez kontaktů a poznámek.
 */
addTexts({
  'ph.title': 'Tisk rozjížděk – {d}', 'ph.lead': 'Každá rozjížďka na jeden list A4 na šířku, v pořadí harmonogramu.', 'ph.all': 'Všechny nasazené ({n})',
  'ph.open': 'Jen nedojeté ({n})', 'ph.one': 'Jedna rozjížďka', 'ph.print_one': 'Tisknout vybranou', 'ph.none': 'Není co tisknout.', 'ph.done': '✓ dojeto',
  'ph.pos': 'Pozice', 'ph.bib': 'Číslo', 'ph.name': 'Jméno', 'ph.club': 'Klub', 'ph.place': 'Pořadí v cíli', 'ph.time': 'Čas', 'ph.start': 'start {t}', 'ph.no': 'č. {n}',
}, {
  'ph.title': 'Print heats – {d}', 'ph.lead': 'Each heat on one A4 landscape page, in schedule order.', 'ph.all': 'All seeded ({n})',
  'ph.open': 'Only unfinished ({n})', 'ph.one': 'One heat', 'ph.print_one': 'Print selected', 'ph.none': 'Nothing to print.', 'ph.done': '✓ finished',
  'ph.pos': 'Pos.', 'ph.bib': 'Bib', 'ph.name': 'Name', 'ph.club': 'Club', 'ph.place': 'Finish place', 'ph.time': 'Time', 'ph.start': 'start {t}', 'ph.no': 'No. {n}',
});

type HEv = Ret<'heatsState'>['heats'][number];
type Start = HEv['starts'][number];
export type PrintItem = { ev: HEv; s: Start };

const evLabel = (ev: HEv) => (lang.value === 'en' && ev.name_en) || ev.name;

/** Vytiskne obsah ve vlastní tiskové oblasti (zbytek stránky se při tisku skryje). */
export function printJsx(content: ComponentChildren) {
  let pa = document.getElementById('printarea');
  if (!pa) { pa = document.createElement('div'); pa.id = 'printarea'; document.body.appendChild(pa); }
  render(<>{content}</>, pa);
  document.body.classList.add('printing');
  const done = () => { document.body.classList.remove('printing'); window.removeEventListener('afterprint', done); };
  window.addEventListener('afterprint', done);
  setTimeout(() => { window.print(); setTimeout(done, 500); }, 50);
}

/** Vytiskne vybrané rozjížďky. */
export function printHeats(race: Race, items: PrintItem[]) {
  const raceName = (lang.value === 'en' && race.name_en) || race.name;
  printJsx(<>{items.map(({ ev, s }) => {
    const E = ev.entrants;
    const rows = [...s.rows].sort((a, b) => a.pos - b.pos);
    const fs = rows.length <= 6 ? 20 : rows.length <= 8 ? 17 : rows.length <= 10 ? 15 : 12;
    return (
      <section class="ph-page" data-print={s.name}>
        <div class="ph-race">{raceName}</div>
        <h2>{s.seq ? t('ph.no', { n: s.seq }) + ' · ' : ''}{evLabel(ev)} · {s.grp_name} · {s.name}{s.time ? ' · ' + t('ph.start', { t: s.time }) : ''}</h2>
        <table class="ph-t" style={{ fontSize: fs + 'pt' }}>
          <thead><tr><th style={{ width: '8%' }}>{t('ph.pos')}</th><th style={{ width: '10%' }}>{t('ph.bib')}</th><th>{t('ph.name')}</th><th style={{ width: '24%' }}>{t('ph.club')}</th>
            <th style={{ width: s.timed ? '13%' : '18%' }}>{t('ph.place')}</th>{s.timed && <th style={{ width: '13%' }}>{t('ph.time')}</th>}</tr></thead>
          <tbody>{rows.map(r => { const x = E[r.id]; const c = x?.color || '#dddddd';
            return <tr><td class="num">{r.pos}</td><td class="num"><span class="ph-bib" style={{ background: c, color: inkOn(c) }}>{x?.bib ?? ''}</span></td>
              <td><b>{nm(x?.first, x?.last)}</b>{r.ll ? ' (LL)' : ''}</td><td>{x?.club ?? ''}</td><td />{s.timed && <td />}</tr>; })}</tbody>
        </table>
      </section>);
  })}</>);
}

/** Okno výběru: všechny nasazené / jen nedojeté / jedna rozjížďka (seznam v pořadí harmonogramu). */
export function PrintHeatsSheet({ race, title, items, onClose }: { race: Race; title: string; items: PrintItem[]; onClose: () => void }) {
  const all = [...items].sort((a, b) => (a.s.seq || 999) - (b.s.seq || 999));
  const open = all.filter(x => !x.s.done);
  const [one, setOne] = useState(open[0]?.s.id ?? all[0]?.s.id ?? '');
  const go = (list: PrintItem[]) => { if (!list.length) { toast(t('ph.none'), { err: true }); return; } onClose(); printHeats(race, list); };
  return (
    <Sheet title={t('ph.title', { d: title })} onClose={onClose}>
      <div class="stack" id="ph-sheet">
        <p class="small muted" style={{ margin: 0 }}>{t('ph.lead')}</p>
        <div class="row">
          <Button variant="primary" onClick={() => go(all)} id="ph-all" disabled={!all.length}>{t('ph.all', { n: all.length })}</Button>
          <Button onClick={() => go(open)} id="ph-open" disabled={!open.length}>{t('ph.open', { n: open.length })}</Button>
        </div>
        <label class="field" for="ph-one"><span>{t('ph.one')}</span>
          <select id="ph-one" value={one} onInput={e => setOne((e.target as HTMLSelectElement).value)}>
            {all.map(x => <option value={x.s.id}>{x.s.seq ? t('ph.no', { n: x.s.seq }) + ' · ' : ''}{x.s.grp_name} · {x.s.name}{x.s.time ? ' · ' + x.s.time : ''}{x.s.done ? ' · ' + t('ph.done') : ''}</option>)}
          </select></label>
        <div><Button onClick={() => go(all.filter(x => x.s.id === one))} id="ph-one-go" disabled={!one}>{t('ph.print_one')}</Button></div>
      </div>
    </Sheet>
  );
}
