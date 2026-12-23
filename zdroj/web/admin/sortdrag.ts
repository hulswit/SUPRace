/**
 * Přetažení řádků za úchyt [data-grip] (2.8.22, jako 0.21 schedule.js sortDrag) – pointer events: myš, prst i pero.
 * Cíl = mezera mezi řádky (čára), neplatné místo se ukáže červeně s důvodem; u okraje okna se stránka posouvá.
 *  - label(i): text u kurzoru, check(i, p): důvod, proč tam ne ('' = smí; p = pozice bez taženého řádku),
 *  - drop(i, gap): vložit před řádek gap (gap = počet řádků = na konec), bad(msg): neplatné puštění.
 */
export type SortOpts = { label: (i: number) => string; check: (i: number, p: number) => string; drop: (i: number, gap: number) => void; bad: (msg: string) => void };

export function sortDrag(cont: HTMLElement, rowSel: string, box: HTMLElement, opts: () => SortOpts): () => void {
  const down = (e: PointerEvent) => {
    const g = (e.target as Element).closest('[data-grip]') as HTMLElement | null;
    if (!g || e.button > 0 || !cont.contains(g)) return;
    e.preventDefault();
    const o = opts();
    const rows = [...cont.querySelectorAll<HTMLElement>(rowSel)], row = g.closest(rowSel) as HTMLElement | null, i = row ? rows.indexOf(row) : -1;
    if (i < 0 || !row) return;
    const line = document.createElement('div'); line.className = 'sdrop'; document.body.appendChild(line);
    const tip = document.createElement('div'); tip.className = 'sdrag-tip'; tip.textContent = o.label(i); document.body.appendChild(tip);
    row.classList.add('dragging'); document.body.classList.add('sdragging');
    try { g.setPointerCapture(e.pointerId); } catch { /* starší prohlížeč */ }
    let gap = i, why = '', lastY = e.clientY, raf = 0;
    const place = (y: number) => {
      gap = rows.length;
      for (let k = 0; k < rows.length; k++) { const r = rows[k].getBoundingClientRect(); if (y < r.top + r.height / 2) { gap = k; break; } }
      const same = gap === i || gap === i + 1;
      why = same ? '' : o.check(i, gap > i ? gap - 1 : gap);
      const ref = (gap < rows.length ? rows[gap] : rows[rows.length - 1]).getBoundingClientRect(), bx = box.getBoundingClientRect();
      const top = (gap < rows.length ? ref.top : ref.bottom) + window.scrollY;
      line.style.cssText = `top:${top - 2}px;left:${bx.left + window.scrollX}px;width:${bx.width}px;display:${same ? 'none' : 'block'}`;
      line.classList.toggle('bad', !!why); tip.classList.toggle('bad', !!why);
      tip.textContent = why || o.label(i);
    };
    const moveTip = (x: number, y: number) => { tip.style.left = (x + 14) + 'px'; tip.style.top = (y + 14 + window.scrollY) + 'px'; };
    const scroll = () => {
      const h = window.innerHeight, m = 60;
      const d = lastY < m ? -Math.ceil((m - lastY) / 4) : lastY > h - m ? Math.ceil((lastY - h + m) / 4) : 0;
      if (d) { window.scrollBy(0, d); place(lastY); }
      raf = requestAnimationFrame(scroll);
    };
    raf = requestAnimationFrame(scroll);
    const mv = (ev: PointerEvent) => { lastY = ev.clientY; moveTip(ev.clientX, ev.clientY); place(ev.clientY); };
    const end = (ev: PointerEvent) => {
      cancelAnimationFrame(raf);
      g.removeEventListener('pointermove', mv); g.removeEventListener('pointerup', end); g.removeEventListener('pointercancel', end);
      line.remove(); tip.remove(); row.classList.remove('dragging'); document.body.classList.remove('sdragging');
      if (ev.type === 'pointercancel' || gap === i || gap === i + 1) return;
      if (why) { o.bad(why); return; }
      o.drop(i, gap);
    };
    g.addEventListener('pointermove', mv); g.addEventListener('pointerup', end); g.addEventListener('pointercancel', end);
    moveTip(e.clientX, e.clientY); place(e.clientY);
  };
  cont.addEventListener('pointerdown', down);
  return () => cont.removeEventListener('pointerdown', down);
}
