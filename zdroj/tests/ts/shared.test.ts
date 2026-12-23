import { describe, expect, it } from 'vitest';
import { contrast, inkOn } from '../../web/shared/color';
import { ulid, ulidTime } from '../../web/shared/ulid';

describe('barvy', () => {
  it('text na barvě organizace má dost kontrastu', () => {
    for (const c of ['#111111', '#0e7490', '#ffe14d', '#ffffff', '#c62828', '#14532d', '#7dd3fc']) {
      expect(contrast(c, inkOn(c))).toBeGreaterThanOrEqual(4.5);
    }
  });
  it('stejně jako server (Org::inkOn)', () => {
    expect(inkOn('#111111')).toBe('#ffffff');
    expect(inkOn('#ffe14d')).toBe('#111111');
    expect(inkOn('#0e7490')).toBe('#ffffff');
  });
  it('upozornění je kontrastní proti tmavé i světlé hlavičce', () => {
    expect(contrast('#ffe14d', '#111111')).toBeGreaterThan(10);
    expect(contrast('#14232a', '#ffffff')).toBeGreaterThan(10); // okraj upozornění na bílém
  });
});

describe('ULID v zařízení', () => {
  it('formát a čas', () => {
    const id = ulid(1700000000000);
    expect(id).toMatch(/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/);
    expect(ulidTime(id)).toBe(1700000000000);
  });
  it('monotónní v rámci ms a jedinečné', () => {
    const ids = Array.from({ length: 2000 }, () => ulid(1700000000001));
    expect([...ids].sort()).toEqual(ids);
    expect(new Set(ids).size).toBe(ids.length);
  });
});
