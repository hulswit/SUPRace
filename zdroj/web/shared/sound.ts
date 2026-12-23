/**
 * Krátké zvuky časomíry (2.8.14): Web Audio – zvuk se načte jednou a každé klepnutí přehraje vlastní kopii, takže rychle po sobě
 * jdoucí dojezdy zazní všechny a bez zpoždění. Bez Web Audio náhradně přes <audio>. Zvuk smí začít až po prvním dotyku (prohlížeč).
 */
type Ctx = AudioContext;
let ctx: Ctx | null = null;
const buffers = new Map<string, Promise<AudioBuffer | null>>();

function audio(): Ctx | null {
  if (ctx) return ctx;
  const C = (window as unknown as { AudioContext?: typeof AudioContext; webkitAudioContext?: typeof AudioContext }).AudioContext
    ?? (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
  if (!C) return null;
  try { ctx = new C(); } catch { ctx = null; }
  return ctx;
}

function load(url: string): Promise<AudioBuffer | null> {
  let p = buffers.get(url);
  if (!p) {
    const c = audio();
    p = !c ? Promise.resolve(null) : fetch(url).then(r => r.arrayBuffer()).then(b => new Promise<AudioBuffer | null>(ok => c.decodeAudioData(b, ok, () => ok(null)))).catch(() => null);
    buffers.set(url, p);
  }
  return p;
}

/** Připraví zvuk dopředu (volat při zobrazení tlačítka). */
export function preloadSound(url: string) { void load(url); }

/** Přehraje zvuk hned (volat v obsluze dotyku). */
export function playSound(url: string) {
  const c = audio();
  if (!c) { try { void new Audio(url).play().catch(() => {}); } catch { /* bez zvuku */ } return; }
  if (c.state === 'suspended') void c.resume().catch(() => {});
  void load(url).then(b => {
    if (!b) { try { void new Audio(url).play().catch(() => {}); } catch { /* */ } return; }
    const s = c.createBufferSource(); s.buffer = b; s.connect(c.destination); s.start();
  });
}

export const FINISH_SOUND = 'assets/sounds/finish.wav';
