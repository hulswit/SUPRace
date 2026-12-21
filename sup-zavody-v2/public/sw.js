/* SUP v2 – service worker časomíry: stránka casomira.php a sestavené soubory (assets/) jdou otevřít i bez signálu.
   API se nikdy neukládá – zápisy čekají ve frontě v IndexedDB a odešlou se samy. */
const CACHE = 'sup2-tm-v3';   // 2.8.9: změna verze smaže dřív uložené soubory (staré ikony)
self.addEventListener('install', e => { self.skipWaiting(); e.waitUntil(caches.open(CACHE).then(c => c.addAll(['casomira.php', 'manifest.webmanifest']).catch(() => {}))); });
self.addEventListener('activate', e => { e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim())); });
self.addEventListener('fetch', e => {
  const r = e.request;
  if (r.method !== 'GET') return;
  const u = new URL(r.url);
  if (u.origin !== location.origin) return;
  const path = u.pathname.slice(new URL(self.registration.scope).pathname.length);
  if (path === 'casomira.php' || path === 'manifest.webmanifest') {
    // stránka: síť napřed (nová verze po aktualizaci), bez sítě poslední uložená
    // cache: 'no-cache' – vždy ověřit u serveru, ne heuristická kopie prohlížeče (manifest se staršími ikonami)
    e.respondWith(fetch(r, { cache: 'no-cache' }).then(res => { if (res.ok) { const c = res.clone(); caches.open(CACHE).then(x => x.put(path, c)); } return res; })
      .catch(() => caches.match(path).then(m => m || Response.error())));
  } else if (path.startsWith('assets/')) {
    // soubory mají v názvu otisk obsahu → z mezipaměti, jinak ze sítě a uložit
    e.respondWith(caches.match(r).then(m => m || fetch(r).then(res => { if (res.ok) { const c = res.clone(); caches.open(CACHE).then(x => x.put(r, c)); } return res; })));
  }
});
