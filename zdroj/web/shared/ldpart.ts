/**
 * Části long distance (2.8.21): v para závodě je para long samostatná část – vlastní vlna, start, cíl, časy bez čísla i ukončení.
 * Server u řádků, vln a časů bez čísla vrací part ('main' | 'para'), ukončení po částech v parts. Zápisy z dané části nesou data.part.
 */
export type LdPart = 'main' | 'para';
type EvLike = {
  para_wave: string; closed: boolean; parts: { main: boolean; para: boolean };
  rows: { part: LdPart }[]; waves: { part: LdPart }[]; free: { part: '' | LdPart }[];
};

/** Má disciplína samostatnou para část? */
export const hasParts = (e: { para_wave: string }) => e.para_wave === 'own';

/** Pohled jen na jednu část (u disciplíny bez částí beze změny). */
export function ldPart<E extends EvLike>(e: E, part: LdPart): E & { part?: LdPart } {
  if (!hasParts(e)) return e;
  return { ...e, part, rows: e.rows.filter(r => r.part === part), waves: e.waves.filter(w => w.part === part),
    free: e.free.filter(f => !f.part || f.part === part), closed: e.parts[part] };
}

/** Doplňek dat události o část (u pohledu bez části prázdný). */
export const partData = (e: object): { part?: LdPart } => ('part' in e && (e.part === 'main' || e.part === 'para') ? { part: e.part } : {});
