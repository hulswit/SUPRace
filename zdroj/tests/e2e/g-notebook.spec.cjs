// 2.4.0: závod bez internetu – převzetí online, notebook (druhý server s vlastními daty) z balíčku, měření na notebooku, vrácení výsledků online.
const { test, expect } = require('@playwright/test');
const { spawn } = require('child_process');
const fs = require('fs');
const path = require('path');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };
const NB = 'http://127.0.0.1:8122/';
const NBDIR = path.join(__dirname, '..', '..', '.e2e-nb');
let nb = null, raceId = '', pkgFile = '', retFile = '';

function watchErrors(page) {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  page.on('console', m => { if (m.type() === 'error' && !/status of [45]\d\d|Failed to fetch/.test(m.text())) errs.push(m.text()); });
  return errs;
}
async function login(page, base = '') {
  await page.goto((base || './') + 'administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await expect(page.locator('header.topbar')).toBeVisible();
}
async function api(page, fn, args) {
  return page.evaluate(async ([fn, args]) => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': st.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error);
    return r.res;
  }, [fn, args]);
}

test.beforeAll(async () => {
  fs.rmSync(NBDIR, { recursive: true, force: true });
  fs.mkdirSync(NBDIR);
  nb = spawn('php', ['-S', '127.0.0.1:8122', '-t', 'public', 'public/router.php'], { cwd: path.join(__dirname, '..', '..'), env: { ...process.env, SUP_DATA_DIR: NBDIR }, stdio: 'ignore' });
  for (let i = 0; i < 50; i++) { try { await fetch(NB + 'api.php'); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
});
test.afterAll(() => { nb?.kill(); fs.rmSync(NBDIR, { recursive: true, force: true }); });

test('online: převzetí do notebooku zamkne závod', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  const race = await api(page, 'raceCreate', { name: 'Notebook e2e', date_from: '2030-08-01', status: 'live', events: ['L'] });
  raceId = race.id;
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  for (let i = 1; i <= 3; i++) await api(page, 'entrySave', { race_id: raceId, person: { first_name: 'Jezdec' + i, last_name: 'Offline', gender: 'M', birth_year: 1990 }, category_id: cat['Open – Muži'], events: ['L'], bib: i });
  await page.goto('./administrace#race/' + raceId + '/devices');
  await expect(page.locator('#dev-urls a')).toContainText('casomira.php');
  await page.click('#off-checkout');
  const dl = page.waitForEvent('download');
  await page.click('#off-checkout-go');
  const d = await dl;
  pkgFile = path.join(NBDIR, '..', '.e2e-pkg.sup2zavod');
  await d.saveAs(pkgFile);
  expect(d.suggestedFilename()).toMatch(/\.sup2zavod$/);
  await expect(page.locator('#dev-offline .banner')).toContainText('převzatý do notebooku');
  await page.goto('./administrace#race/' + raceId + '/entries');
  await expect(page.locator('#race-locked')).toBeVisible();
  expect(errs).toEqual([]);
});

test('notebook: instalace z balíčku, nová přihláška, měření, vrácení', async ({ page }) => {
  const errs = watchErrors(page);
  await page.goto(NB + 'administrace');
  await page.click('#install-local');
  await page.setInputFiles('#local-install [name=pkg]', pkgFile);
  await expect(page.locator('#loc-pkg')).toContainText('Notebook e2e');
  await page.fill('#local-install [name=name]', 'Notebook');
  await page.fill('#local-install [name=email]', 'nb@example.cz');
  await page.fill('#local-install [name=password]', 'Notebook-heslo-1');
  await page.click('#local-install [type=submit]');
  await expect(page.locator('#localbar')).toContainText('Notebook e2e');
  const race = await api(page, 'raceGet', { race_id: raceId });
  const c = Object.fromEntries(race.categories.map(x => [x.name, x.id]));
  await api(page, 'entrySave', { race_id: raceId, person: { first_name: 'Místní', last_name: 'Nový', gender: 'M', birth_year: 2001 }, category_id: c['Open – Muži'], events: ['L'], bib: 9 });
  // časomíra na notebooku (účtem): start a dojezd
  await page.goto(NB + 'casomira.php?race=' + raceId);
  await page.click('[data-tab=start]');
  await page.click('[data-start="1"]');
  await page.locator('#tm-cd-go').dispatchEvent('pointerdown');
  await page.click('[data-tab=fin]');
  await page.click('#tm-tiles [data-tile="9"]');
  await expect(page.getByTestId('toast')).toContainText('Nový');
  await expect(page.locator('#tm-net')).toHaveText('●');
  await page.goto(NB + 'administrace#race/' + raceId + '/devices');
  await expect(page.locator('#dev-list')).toBeVisible();
  const dl = page.waitForEvent('download');
  await page.click('#off-return');
  const d = await dl;
  retFile = path.join(NBDIR, '..', '.e2e-ret.sup2zavod');
  await d.saveAs(retFile);
  expect(d.suggestedFilename()).toContain('-vysledky-');
  expect(errs).toEqual([]);
});

test('online: nahrání výsledků z notebooku odemkne závod', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.goto('./administrace#race/' + raceId + '/devices');
  await page.setInputFiles('#dev-offline [name=ret]', retFile);
  await expect(page.locator('#off-preview')).toContainText('nových 1');
  await page.click('#off-import');
  await page.fill('.sheet [name=confirm]', 'nahrát');
  await page.click('#off-go');
  await expect(page.getByTestId('toast')).toContainText('odemčený');
  await expect(page.locator('#off-checkout')).toBeVisible();
  await page.goto('./administrace#race/' + raceId + '/ld');
  await expect(page.locator('[data-ld=L] tr[data-lc="9"]')).toBeVisible();
  fs.rmSync(pkgFile, { force: true }); fs.rmSync(retFile, { force: true });
  expect(errs).toEqual([]);
});
