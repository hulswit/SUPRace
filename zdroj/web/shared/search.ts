/** Hledání bez ohledu na velikost písmen, háčky a čárky (administrace i veřejný web). */
export const norm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ł/g, 'l').replace(/ø/g, 'o').replace(/ß/g, 'ss');

/** Slova dotazu (normalizovaná). */
export const words = (q: string) => norm(q).split(/\s+/).filter(Boolean);

/**
 * Odpovídá záznam dotazu? Každé slovo musí být v některém z polí; číslo (startovní) se u pole `bib` porovnává přesně.
 * Prázdný dotaz = ano.
 */
export function matches(q: string | string[], fields: { bib?: number | string | null; text: (string | null | undefined)[] }): boolean {
  const ws = Array.isArray(q) ? q : words(q);
  if (!ws.length) return true;
  const hay = norm(fields.text.filter(Boolean).join(' '));
  const bib = fields.bib === null || fields.bib === undefined ? '' : String(fields.bib);
  return ws.every(w => (/^\d+$/.test(w) && bib === w) || hay.includes(w));
}
