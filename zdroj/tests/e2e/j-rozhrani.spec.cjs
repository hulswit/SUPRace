// 2.7.0: nové rozhraní – lišta federace a závodu, hledání Ctrl+K, přehled závodu, Platby v Registraci, soutěž klubů (nastavení, soupiska, pořadí), mobil.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };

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

test('Ctrl+K, přehled závodu, platby', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await expect(page.locator('nav.rail [data-nav=fed\\/series]')).toBeVisible();
  await page.keyboard.press('Control+k');
  await expect(page.locator('#pal-q')).toBeFocused();
  await page.keyboard.type('jbc 2027');
  await expect(page.locator('.pal-list button.on')).toContainText('JBC SUP Race 2027');
  await page.keyboard.press('Enter');
  await expect(page.locator('header.topbar .ctx-name')).toContainText('JBC SUP Race 2027');
  await expect(page.locator('#race-overview')).toContainText('Připravenost');
  await expect(page.locator('#ov-counts')).toContainText('Open – Ženy');
  // Platby: označit zaplaceno a zrušit
  await page.click('[data-nav=entries]');
  await page.click('#rg-pay');
  await expect(page.locator('#payments')).toContainText('Předepsáno');
  const unpaid = page.locator('#pay-table [data-mark]').first();
  const who = await unpaid.getAttribute('data-mark');
  await unpaid.click();
  await expect(page.getByTestId('toast')).toContainText('zaplacené');
  const row = page.locator(`#pay-table tr[data-pay="${who}"]`);
  await expect(row).toContainText('✓');
  await row.getByRole('button', { name: 'zrušit' }).click();
  await expect(page.getByTestId('toast')).toContainText('Platba zrušena');
  // rychlý filtr v Registraci
  await page.click('#rg-views >> text=Přihlášky');
  await page.click('#q-unpaid');
  await expect(page.locator('#q-unpaid')).toHaveAttribute('aria-pressed', 'true');
  expect(errs).toEqual([]);
});

test('soutěž klubů: zapnutí, soupiska, pořadí', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.goto('./administrace#races');
  await page.locator('#races tr', { hasText: 'JBC SUP Race 2027' }).click();
  await page.click('[data-nav=settings]');
  await page.click('[data-set=cup]');
  await page.check('#cup-cfg [name=cup_on]');
  await page.fill('#cup-cfg [name=cup_count]', '1');
  await page.fill('#cup-cfg [name=cup_cats]', '5');
  await page.click('#cup-cfg-save');
  await expect(page.locator('#cup-cfg .err')).toContainText('kategorií');
  await page.fill('#cup-cfg [name=cup_cats]', '1');
  await page.fill('#cup-cfg [name=cup_min]', '1');
  await page.click('#cup-cfg-save');
  await expect(page.getByTestId('toast')).toContainText('Nastavení uloženo');
  await expect(page.locator('[data-nav=cup]')).toBeVisible();
  await page.click('[data-nav=cup]');
  await expect(page.locator('#cup-rules')).toContainText('uzavřená');
  await page.click('#cup-add');
  await page.locator('.suggest button', { hasText: 'JBC SUP Club' }).click();
  const boxes = page.locator('#cup-roster input[type=checkbox]:not([disabled])');
  await expect(boxes.first()).toBeVisible();
  await boxes.first().check();
  await page.click('#cup-roster-save');
  await expect(page.getByTestId('toast')).toContainText('Soupiska uložena');
  await expect(page.locator('#cup-teams')).toContainText('JBC SUP Club');
  await expect(page.locator('#cup-standings')).toContainText('JBC SUP Club');
  await page.click('[data-nav=results]');
  await expect(page.locator('#cup-standings')).toContainText('JBC SUP Club');
  // veřejně jen kluby a body
  await page.goto('./zavod.php?z=jbc-2027');
  await page.getByRole('tab', { name: 'Výsledky' }).click();
  await page.click('#pr-views [data-rv="CUP"]');
  await expect(page.locator('#p-cup-table')).toContainText('JBC SUP Club');
  expect(errs).toEqual([]);
});

test('mobil: lišta dole, menu uživatele', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 390, height: 800 } });
  const page = await ctx.newPage();
  const errs = watchErrors(page);
  await login(page);
  const box = await page.locator('nav.rail').boundingBox();
  expect(box.y + box.height).toBeGreaterThan(780);
  await page.click('#umenu');
  await expect(page.locator('.udrop')).toContainText('Odhlásit');
  await page.keyboard.press('Escape');
  await expect(page.locator('.udrop')).toHaveCount(0);
  await ctx.close();
  expect(errs).toEqual([]);
});

test('platby jako 0.21: QR platba, společná platba, potvrzení, přehled (2.8.18)', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  const api = (fn, args) => page.evaluate(async ([fn, args]) => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': st.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error);
    return r.res;
  }, [fn, args]);
  const race = await api('raceCreate', { name: 'Platby e2e', date_from: '2030-07-10', status: 'reg', events: ['S'] });
  await api('raceRegSave', { race_id: race.id, reg_online: false, reg_until: '', consent_required: false, privacy_text: '', gdpr: { org: 'Klub Platby' }, disc_days: [{ code: 'S', day: 1 }],
    fees: { table: { Open: { 1: [400] } }, tiers: [], subs: [], per: [], member: 0, onsite: 0, default_pay: 'online', account: '19-2000145399/0800', iban_intl: '', swift: '', recipient: 'Klub Platby', msg: 'Startovne', vs_prefix: '55', due: '' } });
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  for (const n of ['Adam', 'Bedřich', 'Cyril'])
    await api('entrySave', { race_id: race.id, person: { first_name: n, last_name: 'Platič', gender: 'M', birth_year: 1990, club: n === 'Cyril' ? 'Vlna' : 'Kotva' }, category_id: cat['Open – Muži'], events: ['S'] });
  await page.goto(`./administrace#race/${race.id}/entries/pay`);
  await expect(page.locator('#pay-table tbody tr')).toHaveCount(3);
  // QR jednotlivce
  await page.locator('#pay-table [data-qr]').first().click();
  await expect(page.locator('#pq-one-sheet .pq-qr svg')).toBeVisible();
  await expect(page.locator('#pq-one-sheet')).toContainText('400 Kč');
  await expect(page.locator('#pq-mail-send')).toContainText('Poslat e-mailem');   // 2.9.15
  await page.click('text=Zavřít');
  // dva vybraní → jedním převodem (společná platba)
  const boxes = page.locator('#pay-table tbody input[type=checkbox]');
  await boxes.nth(0).check(); await boxes.nth(1).check();
  await page.click('#pay-bqr');
  await page.click('#pq-one');
  await expect(page.locator('#pq-items')).toContainText('Společná platba (2)');
  await expect(page.locator('#pq-one-sheet')).toContainText('800 Kč');
  await page.click('#pq-markpaid');
  await expect(page.getByTestId('toast')).toContainText('Zaplaceno převodem: 2');
  await expect(page.locator('#pay-table .badge', { hasText: 'spol.' })).toHaveCount(2);
  // potvrzení o zaplacení (společná platba = jedna stránka) a přehled plateb
  await page.evaluate(() => { window.print = () => {}; });
  await page.locator('#pay-table [data-rcpt]').first().click();
  await expect(page.locator('#printarea .rc-page')).toHaveCount(1);
  await expect(page.locator('#printarea .rc-page')).toContainText(/\(2 závodníků\)/);
  await expect(page.locator('#printarea .rc-page')).toContainText('800 Kč');
  await page.click('#pay-print');
  await expect(page.locator('#printarea .po-page')).toContainText('Přehled plateb startovného');
  await expect(page.locator('#printarea .po-page')).toContainText(/: Platič Adam, Platič Bedřich|Platič Adam, Platič Bedřich/);
  // nový závodník se startovným → volba zaplacení
  await page.click('#en-add');
  await page.fill('#entry-form [name=first_name]', 'Dan');
  await page.fill('#entry-form [name=last_name]', 'Nový');
  await page.selectOption('#entry-form [name=category_id]', { label: 'Open – Muži' });
  await page.click('#entry-form [type=submit]');
  await expect(page.locator('#after-cash')).toBeVisible();
  await page.click('#after-cash');
  await expect(page.locator(`#pay-table tr[data-pay="Nový"]`)).toContainText('✓');
  // 2.8.19: startovní listina jako 0.21 – pro kluby (každý klub na stránce, s platbou) a po disciplínách
  await page.click('#rg-views >> text=Přihlášky');
  await page.click('#en-startlist');
  await page.click('#sl-go');
  await expect(page.locator('#printarea .sl-page')).toHaveCount(3);
  await expect(page.locator('#printarea .sl-page', { hasText: 'Vlna' })).toContainText('K doplacení: 400 Kč');
  await page.click('#en-startlist');
  await page.click('#sl-sheet input[value=disc]');
  await page.click('#sl-go');
  await expect(page.locator('#printarea .sl-page')).toHaveCount(1);
  await expect(page.locator('#printarea .sl-page')).toContainText('Sprint – startovní listina');
  expect(errs).toEqual([]);
});

test('pořadatel: v liště federace jen Závody, bez Přehledu a bez zakládání závodu (2.9.58, 2.9.60)', async ({ page, browser }) => {
  await login(page);
  const api = (fn, args) => page.evaluate(async ([fn, args]) => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': st.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error);
    return r.res;
  }, [fn, args]);
  await api('userSave', { email: 'porad-e2e@example.cz', name: 'Pořadatel E2E', role: 'organizer', password: 'Poradatel-heslo-1' });
  const ctx = await browser.newContext();
  const q = await ctx.newPage();
  const errs = watchErrors(q);
  await q.goto('./administrace');
  await q.fill('[name=email]', 'porad-e2e@example.cz');
  await q.fill('[name=password]', 'Poradatel-heslo-1');
  await q.click('#login [type=submit]');
  await expect(q.locator('header.topbar')).toBeVisible();
  await expect(q.locator('nav.rail [data-nav=home]')).toHaveCount(0);
  await expect(q.locator('nav.rail [data-nav=races]')).toHaveAttribute('aria-current', 'page');
  await expect(q.locator('#race-add')).toHaveCount(0);
  expect(errs).toEqual([]);
  await ctx.close();
});
