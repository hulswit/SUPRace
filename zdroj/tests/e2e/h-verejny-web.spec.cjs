// 2.5.0: veřejný web závodu (přihlášení, výsledky, long distance živě, sledování, tisk), tabule, kalendář ICS, záložka Výsledky s exportem.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };
let raceId = '';
let slug = '';

function watchErrors(page) {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  page.on('console', m => { if (m.type() === 'error' && !/status of [45]\d\d|Failed to fetch/.test(m.text())) errs.push(m.text()); });
  return errs;
}
async function login(page) {
  await page.goto('./administrace');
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
const ulid = () => '01J' + Array.from({ length: 23 }, () => '0123456789ABCDEFGHJKMNPQRSTVWXYZ'[Math.floor(Math.random() * 32)]).join('');

test('příprava: závod s long distance, měření, výsledky v administraci a export', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  const today = new Date().toISOString().slice(0, 10);
  const race = await api(page, 'raceCreate', { name: 'Web e2e', date_from: today, status: 'live', events: ['L'] });
  raceId = race.id; slug = race.slug;
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  const ev = race.events.find(e => e.code === 'L').id;
  const people = [['Alena', 'F', 'Open – Ženy', 1, true], ['Běla', 'F', 'Open – Ženy', 2, false], ['Cyril', 'M', 'Open – Muži', 3, true]];
  for (const [n, g, c, bib, pub] of people)
    await api(page, 'entrySave', { race_id: raceId, person: { first_name: n, last_name: 'Webová', gender: g, birth_year: 1980, email: `w${bib}@example.cz` }, category_id: cat[c], events: ['L'], bib, consent_publish: pub });
  // 2.9.68: výchozí je výsledek z časomíry platný hned – tady pořadatel chce potvrzovat vše
  await api(page, 'resultsCfgSave', { race_id: raceId, sub_min: 3, sub_nested: true, confirm_all: true, overall: { on: false, discs: [], points: '', weights: { S: 1, T: 2, L: 3 } } });
  const t0 = Date.now() - 3600000;
  const push = list => api(page, 'timingPush', { race_id: raceId, device: { id: '01JDEVWEB00000000000000000', name: 'E2E' },
    events: list.map(x => ({ id: ulid(), event_id: ev, offset: 0, data: {}, ...x })) });
  await push([{ type: 'start', data: { wave: 1 }, at_raw: t0 }]);
  await push([{ type: 'finish', data: { no: '2' }, at_raw: t0 + 1500000 }, { type: 'finish', data: { no: '1' }, at_raw: t0 + 1600000 }]);
  // záložka Výsledky v administraci
  await page.goto(`./administrace#race/${raceId}/results`);
  await expect(page.locator('[data-nav=results]')).toHaveAttribute('aria-current', 'page');
  // ženy: Běla 1., Alena 2. (v administraci jména všech)
  await expect(page.locator('#results .resgrp', { hasText: 'Open – Ženy' }).locator('tbody tr').first()).toContainText('Běla');
  await page.click('[data-seg=MED]');
  await expect(page.locator('#rx-medals')).toContainText('Alena');
  await page.click('[data-seg=OUT]');
  await expect(page.getByText('Veřejný web závodu')).toBeVisible();
  const dl = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Excel' }).click();
  expect((await dl).suggestedFilename()).toBe(`${slug}-vysledky.xlsx`);
  // 2.8.17: výsledky z časomíry se zveřejní až po potvrzení ve Výsledky → Zápis
  const pub0 = await (await page.request.post('api.php', { headers: { 'X-Sup': '2' }, data: { fn: 'publicRace', args: { slug } } })).json();
  expect(pub0.res.ld[0].rows.filter(r => r.state === 'done')).toHaveLength(0);
  await page.click('#rx-mode [data-m=zapis]');
  await expect(page.locator('#ze-waitn')).toContainText('1');
  await page.click('[data-ze=ld1]');
  await expect(page.locator('#ze-rows [data-confirm]')).toHaveCount(2);
  await page.click('#ze-confirm-all');
  await expect(page.locator('#ze-rows [data-confirm]')).toHaveCount(0);
  await expect(page.locator('#ze-waitn')).toHaveCount(0);
  expect(errs).toEqual([]);
});

test('2.9.3: výsledková listina (bez souhlasu jen číslo) a tisk medailistů jako 0.21', async ({ page }) => {
  const errs = watchErrors(page);
  await page.addInitScript(() => { window.print = () => {}; });
  await login(page);
  await page.goto(`./administrace#race/${raceId}/results`);
  await page.click('#rx-tabs [data-seg=L]');
  await page.click('#r-print');
  const pa = page.locator('#printarea');
  await expect(pa).toContainText('Výsledková listina – Long distance');
  await expect(pa).toContainText('PRŮBĚŽNÉ VÝSLEDKY');
  await expect(pa).toContainText('Webová Alena');
  await expect(pa).toContainText('bez souhlasu se zveřejněním');
  expect(await pa.innerText()).not.toContain('Běla');
  expect(await pa.innerText()).not.toContain('1980');
  await page.click('#rx-tabs [data-seg=MED]');
  await expect(page.locator('#m-bar')).toBeVisible();
  await page.click('#m-by [data-seg=disc]');
  await page.click('#m-print');
  await expect(pa).toContainText('Medailisté – Long distance');
  await expect(pa.locator('.mdp-r')).toHaveCount(2);
  await page.click('#rx-tabs [data-seg=OUT]');
  await page.click('#rx-sheets [data-sheet=L]');
  await expect(pa).toContainText('Výsledková listina – Long distance');
  expect(errs).toEqual([]);
});

test('veřejný web: bez souhlasu jen číslo, výsledky průběžné, hledání, sledování, živé LD', async ({ browser }) => {
  const ctx = await browser.newContext();
  const page = await ctx.newPage();
  const errs = watchErrors(page);
  await page.goto(`./zavod.php?z=${slug}`);
  await expect(page.locator('h1')).toHaveText('Web e2e');
  await expect(page.getByText('Webová Alena')).toBeVisible();
  await expect(page.getByText('Běla')).toHaveCount(0);
  await expect(page.getByText('#2')).toBeVisible();
  const html = await page.content();
  expect(html).not.toContain('example.cz');
  expect(html).not.toContain('1980');
  await page.getByRole('tab', { name: 'Výsledky' }).click();
  await expect(page.locator('.grp', { hasText: 'Open – Muži' }).locator('.rflag')).toHaveText('PRŮBĚŽNÉ');
  await expect(page.locator('.grp', { hasText: 'Open – Ženy' }).locator('.rflag')).toHaveText('KONEČNÉ');
  // Ženy: Běla (č. 2) první, Alena druhá
  const zeny = page.locator('.grp', { hasText: 'Open – Ženy' });
  await expect(zeny.locator('tbody tr').first()).toContainText('#2');
  await expect(zeny.locator('tbody tr').nth(1)).toContainText('Webová Alena');
  // hledání bez ohledu na háčky a čárky
  await page.fill('input[type=search]', 'cyril webova');
  await expect(page.locator('.grp', { hasText: 'Open – Ženy' })).toHaveCount(0);
  await expect(page.getByText('Webová Cyril')).toBeVisible();
  await page.locator('.star').first().click();
  await page.fill('input[type=search]', '');
  await expect(page.locator('.followbar')).toContainText('Webová Cyril');
  await page.getByRole('tab', { name: 'Long distance živě' }).click();
  await expect(page.locator('.wave .runclock')).toHaveText(/^1:0\d:\d\d$/);
  // 2.9.10: hledání ukáže 🔍 u záložek, filtr stavu
  await page.fill('input[type=search]', 'webova alena');
  await expect(page.locator('[data-tab=entries]')).toContainText('🔍');
  await page.fill('input[type=search]', '');
  await page.click('#pl-st [data-ls=done]');
  await expect(page.locator('[data-ld=L] .grp').first()).toBeVisible();
  // anglicky
  await page.selectOption('.langsw', 'en');
  await expect(page.getByRole('tab', { name: 'Results' })).toBeVisible();
  await page.selectOption('.langsw', 'cs');
  expect(errs).toEqual([]);
  await ctx.close();
});

test('uzavření → KONEČNÉ, tisk, tabule, kalendář, seznam závodů', async ({ page, browser }) => {
  await login(page);
  const race = await api(page, 'raceGet', { race_id: raceId });
  const ev = race.events.find(e => e.code === 'L').id;
  await api(page, 'timingPush', { race_id: raceId, device: { id: '01JDEVWEB00000000000000000', name: 'E2E' },
    events: [{ id: ulid(), event_id: ev, type: 'close', offset: 0, data: {}, at_raw: Date.now() }] });
  const ctx = await browser.newContext();
  const p = await ctx.newPage();
  const errs = watchErrors(p);
  await p.goto(`./zavod.php?z=${slug}&tab=res`);
  await expect(p.locator('.grp', { hasText: 'Open – Ženy' }).locator('.rflag')).toHaveText('KONEČNÉ');
  await expect(p.locator('.grp', { hasText: 'Open – Muži' }).locator('tbody tr').first()).toContainText('DNF');
  await p.evaluate(() => { window.print = () => { window.__printed = true; }; });
  await p.goto(`./zavod.php?z=${slug}&print=medals`);
  await p.evaluate(() => { window.print = () => { window.__printed = true; }; });
  await expect(p.locator('.prhead')).toContainText('Medailisté');
  await expect(p.locator('.print')).toContainText('Webová Alena');
  await p.goto(`./tabule.php?z=${slug}&d=L`);
  await expect(p.locator('.bhead h1')).toHaveText('Web e2e');
  await expect(p.locator('.brot')).toContainText('Open');
  await expect(p.locator('.bqr svg')).toBeVisible();
  const ics = await (await p.request.get(`./ics.php?z=${slug}`)).text();
  expect(ics).toContain('BEGIN:VCALENDAR');
  expect(ics).toContain('SUMMARY:Web e2e');
  await p.goto('./zavod.php');
  await expect(p.getByText('Web e2e')).toBeVisible();
  // 2.8.4: hlavní adresa = veřejný web, administrace na /administrace; staré odkazy s # vedou do administrace
  await p.goto('./');
  await expect(p.getByText('Web e2e')).toBeVisible();
  await p.click('#p-admin');
  await expect(p).toHaveURL(/\/administrace$/);
  await expect(p.locator('#login')).toBeVisible();
  await p.goto('./administrace/');
  await expect(p).toHaveURL(/\/administrace$/);
  await p.goto('./#races');
  await expect(p).toHaveURL(/\/administrace#races$/);
  expect(errs).toEqual([]);
  await ctx.close();
});

test('profil závodníka: odkaz z výsledků, historie, hledání (2.9.0)', async ({ browser }) => {
  const ctx = await browser.newContext();
  const p = await ctx.newPage();
  const errs = watchErrors(p);
  await p.goto(`./zavod.php?z=${slug}&tab=res`);
  await p.locator('.grp', { hasText: 'Open – Ženy' }).locator('a.plink', { hasText: 'Webová Alena' }).click();
  await expect(p.locator('.pf-hero h1')).toHaveText('Webová Alena');
  await expect(p.locator('#pf-hist tbody tr').first()).toContainText('Web e2e');
  await expect(p.locator('#pf-stats')).toContainText('1');
  const body = await p.locator('#pf').innerText();
  expect(body).not.toMatch(/19\d\d|@/);
  // 2.9.44: jméno v Přihlášených vede na profil
  await p.goto(`./zavod.php?z=${slug}&tab=entries`);
  await p.locator('#p-entries a.plink', { hasText: 'Webová Alena' }).click();
  await expect(p.locator('.pf-hero h1')).toHaveText('Webová Alena');
  await p.goto('./zavod.php?zavodnici=1');
  await p.fill('#pf-q', 'webova');
  await expect(p.locator('.pf-item', { hasText: 'Webová Alena' })).toBeVisible();
  await p.locator('.pf-item', { hasText: 'Webová Alena' }).click();
  await expect(p.locator('.pf-hero h1')).toHaveText('Webová Alena');
  expect(errs).toEqual([]);
  await ctx.close();
});

test('tabule Jen výsledky: i průběžné výsledky rozjížděk (2.9.45)', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  const today = new Date().toISOString().slice(0, 10);
  const race = await api(page, 'raceCreate', { name: 'Tabule průběžně', date_from: today, status: 'live', events: ['S'] });
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  const ev = race.events[0].id;
  for (let i = 1; i <= 10; i++)
    await api(page, 'entrySave', { race_id: race.id, person: { first_name: 'P' + i, last_name: 'Průběžný', gender: 'M', birth_year: 1980 }, category_id: cat['Open – Muži'], events: ['S'], bib: i, consent_publish: true });
  await api(page, 'heatsSeed', { race_id: race.id, event_id: ev });
  const st = await api(page, 'heatsState', { race_id: race.id });
  const s = st.heats[0].starts[0];
  expect(st.heats[0].starts.length).toBeGreaterThan(1);
  const rows = s.rows.map((r, i) => ({ id: r.id, place: i + 1, time: 60000 + i * 1000, status: '' }));
  await api(page, 'timingPush', { race_id: race.id, device: { id: '01JADMNDEV0000000000000000', name: 'admin' },
    events: [{ id: ulid(), event_id: ev, type: 'result', start_id: s.id, at_raw: Date.now(), offset: 0, data: { rows } }] });
  await page.goto(`./tabule.php?z=${race.slug}&d=S&pohled=vysledky`);
  await expect(page.locator('#bd-ro')).toBeVisible();
  await expect(page.locator('#bd-ro')).toContainText('PRŮBĚŽNÉ');
  await expect(page.locator('#bd-ro .bd-row').first().locator('.bd-pl')).toHaveText('1.');
  await expect(page.locator('#bd-ro')).toContainText('Průběžný');
  expect(errs).toEqual([]);
});
