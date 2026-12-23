import { signal } from '@preact/signals';

/**
 * 2.9.71: výchozí státní příslušnost (Nastavení → Organizace; prázdné = CZE). Platí pro závodníky bez zadaného státu,
 * u nich i u závodů a klubů se vlajka domácího státu nezobrazuje. Hodnota přichází v boot datech stránky a v datech závodu.
 */
const boot = (() => { try { return JSON.parse(document.getElementById('boot')?.textContent || '{}') as { org?: { nat?: string } }; } catch { return {}; } })();
export const homeNat = signal<string>(boot.org?.nat || 'CZE');
export const setHomeNat = (n: string | undefined | null) => { if (n) homeNat.value = n; };
/** Stát pro zobrazení: prázdný = výchozí. */
export const natOf = (n: string | null | undefined) => (n || '').toUpperCase() || homeNat.value;
