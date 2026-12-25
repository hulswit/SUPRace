// 2.9.16: kamera v cíli – pohled 📹 Kamera v mobilní časomíře (falešná kamera Chrome), ruční záznam, odeslání po částech,
// stránka Videa z cíle v administraci (přehrávač s časem snímku, krokování), 🎬 v Long distance.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
test.use({ launchOptions: { ...(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {}), args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] } });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };

function watchErrors(page) {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  page.on('console', m => { if (m.type() === 'error' && !/status of [45]\d\d|Failed to fetch|ERR_INTERNET_DISCONNECTED/.test(m.text())) errs.push(m.text()); });
  return errs;
}
let raceId = '';
/** Volání API z přihlášené stránky (příprava dat). */
async function api(page, fn, args) {
  return page.evaluate(async ([fn, args]) => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': st.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error);
    return r.res;
  }, [fn, args]);
}

test('kamera v cíli: ruční záznam z časomíry, odeslání, přehrávač v administraci', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 1100, height: 900 } });
  await ctx.grantPermissions(['camera']);
  const page = await ctx.newPage();
  const errs = watchErrors(page);
  await page.goto('./administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await expect(page.locator('header.topbar')).toBeVisible();
  await page.click('nav.rail >> text=Závody');
  await page.locator('#races tr', { hasText: 'JBC SUP Race 2027' }).click();
  await page.click('[data-nav=ld]');
  raceId = (await page.evaluate(() => location.hash)).split('/')[1];
  expect(raceId).toMatch(/^[0-9A-Z]{26}$/);
  await expect(page.locator('[data-nav=videos]')).toBeVisible();   // 2.9.93: položka Videa je v menu vždy

  // časomíra: 📹 Kamera
  await page.goto('casomira.php?race=' + raceId);
  await page.click('#tm-title');
  await page.click('[data-view=cam]');
  await expect(page.locator('#cm-root')).toBeVisible();
  await expect(page.locator('#cm-state')).toHaveText('Kamera vypnutá');
  // falešná kamera Chrome se hýbe přes celý obraz – automatický záznam vypnout (jinak by nahrávala pořád)
  await page.click('#cm-set');
  await expect(page.locator('#cm-settings')).toBeVisible();
  await expect(page.locator('#cm-settings')).toContainText('Přiblížení');   // 2.9.22: zoom až po zapnutí kamery
  await page.uncheck('#cs-detect');
  await page.selectOption('#cs-dir', 'one');
  await page.click('.sheet >> text=Hotovo');
  await page.click('#cm-go');
  await expect(page.locator('#cm-canvas')).toBeVisible();
  await expect(page.locator('#cm-state')).toHaveText('Připraveno (jen ruční záznam)');
  await expect(page.locator('#cm-clock')).toHaveText(/\d\d:\d\d:\d\d\.\d/);
  // 2.9.22: přiblížení – falešná kamera Chrome zoom nenabízí → hláška; skutečný telefon ukáže posuvník
  await page.click('#cm-set');
  await expect(page.locator('#cs-zoom, #cs-zoom-none')).toHaveCount(1);
  await page.click('.sheet >> text=Hotovo');
  // telefon s přiblížením (podstrčené schopnosti kamery): volby v obraze, uložení
  await page.evaluate(() => {
    let zv = 1; const P = MediaStreamTrack.prototype;
    const gc = P.getCapabilities, gs = P.getSettings, ac = P.applyConstraints;
    P.getCapabilities = function () { return { ...(gc ? gc.call(this) : {}), zoom: { min: 0.5, max: 8, step: 0.1 } }; };
    P.getSettings = function () { return { ...gs.call(this), zoom: zv }; };
    P.applyConstraints = function (c) { const z = c && c.advanced && c.advanced[0] && c.advanced[0].zoom; if (z != null) { zv = z; return Promise.resolve(); } return ac.call(this, c); };
  });
  await page.click('#cm-go');
  await page.click('#cm-go');
  await expect(page.locator('#cm-zoom')).toBeVisible();
  await expect(page.locator('#cm-zoom [data-zoom="0.5"]')).toBeVisible();
  await page.click('#cm-zoom [data-zoom="2"]');
  await expect(page.locator('#cm-zoom button.on')).toHaveText('2×');
  await page.click('#cm-zoom-more');
  await expect(page.locator('#cm-zoom-r')).toBeVisible();
  expect(await page.evaluate(() => JSON.parse(localStorage.getItem('sup2-cam-cfg')).zoom)).toBe(2);
  await page.click('#cm-zoom [data-zoom="1"]');
  // ruční záznam ~2,5 s
  await page.locator('#cm-rec:not([disabled])').click();
  await expect(page.locator('#cm-rec')).toHaveText('■ Stop');
  await page.waitForTimeout(2500);
  await page.click('#cm-rec');
  await expect(page.locator('#cm-clips .badge.good').first()).toBeVisible({ timeout: 30000 });
  await expect(page.locator('#cm-sum')).toContainText('vše odesláno');
  await page.click('#cm-go');
  await expect(page.locator('#cm-state')).toHaveText('Kamera vypnutá');
  await expect(page.locator('#cm-canvas')).toHaveCount(0);   // 2.9.22: po vypnutí žádný poslední snímek
  await expect(page.locator('.cm-off')).toBeVisible();

  // administrace: Videa z cíle
  await page.goto('./administrace#race/' + raceId + '/videos');
  await expect(page.locator('[data-nav=videos]')).toBeVisible();
  await expect(page.locator('#cv-list .cv-row')).toHaveCount(1);
  await expect(page.locator('#cv-v')).toBeVisible({ timeout: 20000 });
  await expect(page.locator('#cv-t')).toHaveText(/\d\d:\d\d:\d\d\.\d\d/, { timeout: 20000 });
  { // 2.9.25: krok vpřed se posune pokaždé (video s pozicemi snímků)
    const vtm = () => page.locator('#cv-v').evaluate(v => v.currentTime);
    let last = await vtm();
    for (let k = 0; k < 3; k++) { await page.click('#cv-next'); await expect.poll(vtm).toBeGreaterThan(last + 0.005); last = await vtm(); }
    await page.click('#cv-prev'); await expect.poll(vtm).toBeLessThan(last - 0.005);
  }
  await page.click('#cv-play');
  await page.waitForTimeout(500);
  await expect(page.locator('#cv-dl')).toHaveAttribute('href', /video\.php\?race=.*&dl=1/);
  // video.php: jen přihlášený pořadatel, Range
  const href = await page.locator('#cv-dl').getAttribute('href');
  const r = await page.request.get(href.replace('&dl=1', ''), { headers: { Range: 'bytes=0-99' } });
  expect(r.status()).toBe(206);
  expect((await r.body()).length).toBe(100);
  const anon = await browser.newContext();
  const r2 = await anon.request.get(new URL(href, page.url()).toString());
  expect(r2.status()).toBe(403);
  await anon.close();
  // Long distance: tlačítko Videa z cíle
  await page.click('[data-nav=ld]');
  await expect(page.locator('#lc-videos').first()).toBeVisible();
  await page.locator('#lc-videos').first().click();
  await expect(page.locator('.sheet #cv-browser')).toBeVisible();
  await page.click('.sheet >> text=Zavřít');
  // 2.9.17: foto finiš – pás z telefonu, značka na kurzoru
  await page.goto('./administrace#race/' + raceId + '/videos');
  await expect(page.locator('#pf-img')).toBeVisible({ timeout: 20000 });
  await expect(page.locator('#cv-list .cv-row')).toContainText('📷');
  await page.click('#pf-add');
  await expect(page.locator('#pf-list tr')).toHaveCount(1);
  await page.locator('#pf-in').click({ position: { x: 20, y: 60 } });
  await expect(page.locator('#cv-t')).toHaveText(/\d\d:\d\d:\d\d\.\d\d/);
  // 2.9.73: pás na celou výšku okna, šipky po snímku, Esc zpět
  await page.click('#pf-full');
  await expect(page.locator('#pf.pf-full')).toBeVisible();
  await expect.poll(async () => (await page.locator('#pf-img').boundingBox()).height).toBeGreaterThan(400);
  const tf = await page.locator('#cv-t').textContent();
  await page.keyboard.press('ArrowRight');
  await expect(page.locator('#cv-t')).not.toHaveText(tf);
  await page.keyboard.press('Escape');
  await expect(page.locator('#pf.pf-full')).toHaveCount(0);
  // foto finiš rozjížďky v zápisu výsledků: spárovat video, značka se závodníkem → návrh pořadí → použít
  const race = await api(page, 'raceGet', { race_id: raceId });
  const S = race.events.find(e => e.code === 'S').id, cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  for (let i = 1; i <= 2; i++) await api(page, 'entrySave', { race_id: raceId, person: { first_name: 'Kamera' + i, last_name: 'Sprinter', gender: 'M' }, category_id: cat['Open – Muži'], events: ['S'], bib: 90 + i, seed: i });
  await api(page, 'heatsSeed', { race_id: raceId, event_id: S, force: true });
  await page.goto('./administrace#race/' + raceId + '/results/zapis');
  await page.locator('[data-ze^="h"]').first().click();
  await page.click('#ze-pf');
  await expect(page.locator('.sheet #cv-browser')).toBeVisible();
  await expect(page.locator('#cv-pair-this, #cv-unpair').first()).toBeVisible({ timeout: 20000 });   // přehrávač se načítá – nerozhodovat dřív
  if (await page.locator('#cv-pair-this').count()) await page.click('#cv-pair-this');
  await expect(page.locator('#cv-unpair')).toBeVisible();
  await expect(page.locator('.sheet #pf-img')).toBeVisible({ timeout: 20000 });
  await page.click('.sheet #pf-add');
  await page.locator('.sheet select[name=pf_racer]').first().selectOption({ index: 1 });
  await expect(page.locator('#pf-hint')).toContainText('1 z');
  await page.click('#pf-prop');
  await expect(page.locator('#pf-proposal')).toBeVisible();
  await page.click('#pf-apply');
  await expect(page.locator('#pf-proposal')).toHaveCount(0);
  await expect(page.locator('#ze-rows tr.on')).toHaveCount(1);
  // smazání videa
  await page.goto('./administrace#race/' + raceId + '/videos');
  await page.click('#cv-del');
  await expect(page.locator('#ask-ok')).toHaveClass(/danger/);
  await page.click('#ask-ok');   // 2.9.51: potvrzení v designu aplikace
  await expect(page.locator('#cv-browser')).toContainText('Zatím žádné video');
  expect(errs).toEqual([]);
  await ctx.close();
});

// 2.9.18: video z externí kamery (nahrání, srovnání času podle dojezdu) a video z cíle pro závodníka ve veřejných výsledcích
test('externí kamera: nahrání videa, srovnání podle dojezdu, 🎬 ve veřejných výsledcích a stránka videa se jménem a časem', async ({ browser }) => {
  const path = require('path');
  const ctx = await browser.newContext({ viewport: { width: 1100, height: 900 } });
  const page = await ctx.newPage();
  const errs = watchErrors(page);
  await page.goto('./administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await expect(page.locator('header.topbar')).toBeVisible();
  const ulid = () => '01J' + Array.from({ length: 23 }, () => '0123456789ABCDEFGHJKMNPQRSTVWXYZ'[Math.floor(Math.random() * 32)]).join('');
  const race = await api(page, 'raceCreate', { name: 'Kamera web', date_from: new Date().toISOString().slice(0, 10), status: 'live', events: ['L'] });
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  const ev = race.events.find(e => e.code === 'L').id;
  for (const [n, bib, pub] of [['Alena', 1, true], ['Cyril', 3, false]])
    await api(page, 'entrySave', { race_id: race.id, person: { first_name: n, last_name: 'Kamerová', gender: 'F' }, category_id: cat['Open – Ženy'], events: ['L'], bib, consent_publish: pub });
  await api(page, 'resultsCfgSave', { race_id: race.id, sub_min: 3, sub_nested: true, confirm_all: false, overall: { on: false, discs: [], points: '', weights: { S: 1, T: 2, L: 3 } } });
  const now = Date.now();
  const push = list => api(page, 'timingPush', { race_id: race.id, device: { id: '01JDEVKAM00000000000000000', name: 'E2E' }, events: list.map(x => ({ id: ulid(), event_id: ev, offset: 0, data: {}, ...x })) });
  await push([{ type: 'start', data: { wave: 1 }, at_raw: now - 1800000 }]);
  await push([{ type: 'finish', data: { no: '1' }, at_raw: now - 20000 }, { type: 'finish', data: { no: '3' }, at_raw: now - 18000 }]);
  // Long distance → 📷 Video z kamery → nahrát soubor
  await page.goto('./administrace#race/' + race.id + '/ld');
  await page.click('#ld-extcam');
  await expect(page.locator('#cv-browser')).toContainText('Zatím žádné video');
  // 2.9.25: aplikace pro Android – QR a stránka ke stažení
  await page.click('#cv-app');
  await expect(page.locator('#ap-sheet svg')).toBeVisible();
  const apUrl = await page.locator('#ap-url').getAttribute('href');
  expect(apUrl).toMatch(/\/aplikace\.php$/);
  const ap = await page.request.get(apUrl);
  expect(ap.status()).toBe(200);
  expect(await ap.text()).toContain('supfotofinis');
  const apk = await page.request.get(apUrl + '?apk=1');
  expect(apk.status()).toBe(200);
  expect((await apk.body()).subarray(0, 2).toString()).toBe('PK');
  expect(apk.headers()['content-type']).toBe('application/vnd.android.package-archive');
  expect((await page.request.get(apUrl.replace('aplikace.php', 'stahnout/sup-fotofinis.apk'))).status()).toBe(200);
  await page.keyboard.press('Escape');
  await expect(page.locator('#ap-sheet')).toHaveCount(0);
  await page.setInputFiles('#cv-upf', path.join(__dirname, 'fixtures', 'gopro.mp4'));
  await expect(page.locator('#cv-sync')).toBeVisible({ timeout: 30000 });
  await expect(page.locator('#cv-sync .badge.warn')).toContainText('odhadnutý');
  await expect(page.locator('#cv-list .cv-row')).toHaveCount(1);
  // na prvním snímku dojíždí č. 1
  await expect(page.locator('#cv-t')).toHaveText(/\d\d:\d\d:\d\d\.\d\d/, { timeout: 20000 });
  await page.fill('#cv-syno', '1');
  await page.click('#cv-sybn');
  await expect(page.locator('#cv-sync .badge.good')).toContainText('č. 1');
  const want = new Date(now - 20000);
  const hh = n => String(n).padStart(2, '0');
  await expect(page.locator('#cv-t')).toHaveText(new RegExp('^' + hh(want.getHours()) + ':' + hh(want.getMinutes()) + ':' + hh(want.getSeconds())));
  // 2.9.25: krokování vpřed i vzad po snímcích (video bez pozic snímků)
  const vtm = () => page.locator('#cv-v').evaluate(v => v.currentTime);
  const t0 = await vtm();
  for (const want of [1, 2, 3]) { await page.click('#cv-next'); await expect.poll(vtm).toBeGreaterThan(t0 + (want - 0.6) / 30); }
  const t3 = await vtm();
  expect(t3).toBeLessThan(t0 + 3.6 / 30);
  await page.click('#cv-prev');
  await expect.poll(vtm).toBeLessThan(t3 - 0.4 / 30);
  // 2.9.24: cílová čára zakreslená do videa → foto finiš z videa
  await expect(page.locator('#pf')).toContainText('zakreslete');
  await page.click('#cv-line');
  await expect(page.locator('#cv-line-hint')).toBeVisible();
  const ob = await page.locator('#cv-ov').boundingBox();
  await page.mouse.move(ob.x + ob.width * 0.5, ob.y + ob.height * 0.12); await page.mouse.down();
  await page.mouse.move(ob.x + ob.width * 0.6, ob.y + ob.height * 0.1, { steps: 4 }); await page.mouse.up();
  await page.click('#cv-line-save');
  await expect(page.locator('#cv-line-hint')).toHaveCount(0);
  await expect(page.locator('#cv-line')).toContainText('Upravit');
  await page.click('#pf-make');
  await expect(page.locator('#pf-img')).toBeVisible({ timeout: 30000 });
  // veřejné výsledky: 🎬 jen u závodnice se souhlasem
  const anon = await browser.newContext({ viewport: { width: 1100, height: 900 } });
  const pub = await anon.newPage();
  const perrs = watchErrors(pub);
  await pub.goto('./zavod.php?z=' + race.slug);
  await pub.getByRole('tab', { name: 'Výsledky' }).click();
  await expect(pub.getByText('Kamerová Alena')).toBeVisible();
  await expect(pub.locator('a.vidlink')).toHaveCount(1);
  await pub.locator('a.vidlink').click();
  await expect(pub.locator('#zz')).toBeVisible();
  await expect(pub.locator('#zz h2')).toContainText('Kamerová Alena');
  await expect(pub.locator('#zz-v')).toBeVisible();
  await expect(pub.locator('#zz-time')).toHaveText('29:40.00');
  await expect(pub.locator('#zz-dl')).toHaveAttribute('href', /video\.php\?.*k=/);
  const r = await pub.request.get(await pub.locator('#zz-dl').getAttribute('href'));
  expect(r.status()).toBe(200);
  // pozměněný odkaz neplatí
  const bad = await pub.request.get(new URL((await pub.locator('#zz-dl').getAttribute('href')).replace(/k=[^&]+/, 'k=xxxxxxxxxxxxxxxxxxxxxxxx'), pub.url()).toString());
  expect(bad.status()).toBe(404);
  expect(perrs).toEqual([]);
  await anon.close();
  // 2.9.24: zpomalené video (uloženo pomaleji) – skutečné snímky/s, srovnání času se zruší
  await page.selectOption('#cv-slow', '8');
  await expect(page.locator('#cv-ext')).toContainText('skutečně 240');
  await expect(page.locator('#cv-sync .badge.warn')).toBeVisible();
  // video 240 snímků/s (zpomalený záznam v reálné rychlosti): rozpozná snímky/s, foto finiš má sloupec na každý snímek (~4 ms)
  await page.setInputFiles('#cv-upf', path.join(__dirname, 'fixtures', 'slowmo240.mp4'));
  await expect(page.locator('#cv-ext')).toContainText(/ve videu (2[23]\d|240) snímků/, { timeout: 40000 });
  await page.click('#cv-line');
  await page.click('#cv-line-save');
  await page.click('#pf-make');
  await expect(page.locator('#pf-img')).toBeVisible({ timeout: 40000 });
  const pw = await page.locator('#pf-img').evaluate(el => el.naturalWidth);
  expect(pw).toBeGreaterThan(420);
  // 2.9.31: foto finiš z aplikace pro Android – jen pás bez videa
  const W = 300;
  const b64 = await page.evaluate(w => { const c = document.createElement('canvas'); c.width = w; c.height = 120; const x = c.getContext('2d'); x.fillStyle = '#0369a1'; x.fillRect(0, 0, w, 120); x.fillStyle = '#ef4444'; x.fillRect(150, 30, 20, 60); return c.toDataURL('image/jpeg', 0.8).split(',')[1]; }, W);
  const st0 = Date.now() - 4000;
  const ac = await api(page, 'camAppStrip', { race_id: race.id, mime: 'image/jpeg', b64, clip: { uid: 'app-E2ETEST000000001', device: '📱 E2E', started_at: st0, ended_at: st0 + Math.round((W - 1) / 480 * 1000),
    frames: Array.from({ length: W }, (_, i) => Math.round(i / 480 * 1000) / 1000), fps: 480, width: 1280, height: 720, events: [st0 + 312] } });
  expect(ac.url).toBeNull();
  await page.reload();
  await expect(page.locator('#cv-list .cv-row')).toHaveCount(3, { timeout: 20000 });
  await page.locator('#cv-list .cv-row', { hasText: 'foto finiš z aplikace' }).click();
  await expect(page.locator('#cv-app-h')).toContainText('480 snímků/s');
  await expect(page.locator('#cv-v')).toHaveCount(0);
  await expect(page.locator('#pf-img')).toBeVisible();
  const t1 = await page.locator('#cv-t').textContent();
  for (let k = 0; k < 8; k++) await page.click('#cv-next');   // 8 × 2,08 ms
  await expect(page.locator('#cv-t')).not.toHaveText(t1);
  await expect(page.locator('#pf-list tr')).toHaveCount(1);   // 2.9.34: průjezd z telefonu = značka hned
  await page.click('#pf-add');
  await expect(page.locator('#pf-list tr')).toHaveCount(2);
  expect(errs).toEqual([]);
  await ctx.close();
});
