/** ULID v zařízení (stejný formát jako Sup\Core\Ulid): 10 znaků čas v ms + 16 znaků náhoda, monotónní v rámci ms. */
const ENC = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
let lastMs = -1;
let lastRand: number[] = [];

export function ulid(ms: number = Date.now()): string {
  let r: number[];
  if (ms === lastMs) {
    r = lastRand.slice();
    for (let i = 15; i >= 0; i--) { if (++r[i] < 32) break; r[i] = 0; }
  } else {
    const b = new Uint8Array(16);
    crypto.getRandomValues(b);
    r = Array.from(b, x => x & 31);
  }
  lastMs = ms; lastRand = r;
  let t = '', m = ms;
  for (let i = 0; i < 10; i++) { t = ENC[m % 32] + t; m = Math.floor(m / 32); }
  return t + r.map(v => ENC[v]).join('');
}

export const ulidTime = (id: string): number => [...id.slice(0, 10)].reduce((a, ch) => a * 32 + ENC.indexOf(ch), 0);
