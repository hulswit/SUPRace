import { describe, expect, it } from 'vitest';
import { matches, norm } from '../../web/shared/search';

describe('hledání bez diakritiky', () => {
  it('norm', () => { expect(norm('Žluťoučký KŮŇ Łukasz')).toBe('zlutoucky kun lukasz'); });
  it('jméno, klub, číslo', () => {
    const f = { bib: 12, text: ['Barbora Hašková', 'JBC SUP Club'] };
    expect(matches('haskova', f)).toBe(true);
    expect(matches('HAŠK barb', f)).toBe(true);
    expect(matches('12', f)).toBe(true);
    expect(matches('1', f)).toBe(false);
    expect(matches('jbc 12', f)).toBe(true);
    expect(matches('novak', f)).toBe(false);
    expect(matches('', f)).toBe(true);
  });
});
