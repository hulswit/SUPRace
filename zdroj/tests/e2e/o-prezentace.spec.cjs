// 2.9.89: prezentace – Registrace → Prezentace (stolek), značky v tabulce, klávesa P, podpisový arch GDPR, nastavení podmínek.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };
async function api(page, fn, args) {
  return page.evaluate(async ([fn, args]) => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': st.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error);
    return r.res;
  }, [fn, args]);
}

test('prezentace: stolek, tabulka, GDPR arch', async ({ page }) => {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  await page.setViewportSize({ width: 1200, height: 900 });
  await page.goto('./administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await page.click('nav.rail >> text=Závody');
  await page.locator('#races tr', { hasText: 'JBC SUP Race 2027' }).click();
  await expect(page.locator('[data-race-tab]')).toBeVisible();
  const rid = page.url().match(/#race\/([0-9A-Z]+)/)[1];
  // podmínky připravenosti (starý závod je nemá) – zapnout jen prezentaci
  await page.goto('./administrace#race/' + rid + '/settings/reg');
  await expect(page.locator('#ready-cfg')).toBeVisible();
  const boxes = page.locator('#ready-cfg input[type=checkbox]');
  for (let i = 0; i < 3; i++) { if (await boxes.nth(i).isChecked()) await boxes.nth(i).uncheck(); }
  await boxes.nth(2).check();
  await page.click('#ready-save');
  await expect(page.locator('.toast').last()).toBeVisible();
  // 2.9.94: záložka Prezentace (stolek) v Registraci není – prezentace v tabulce klávesou P
  await page.goto('./administrace#race/' + rid + '/entries');
  await expect(page.locator('#rg-list')).toBeVisible();
  await expect(page.locator('#rg-desk')).toHaveCount(0);
  await page.uncheck('[name=grouped]');
  await expect(page.locator('#q-nopres')).toBeVisible();
  await expect(page.locator('#q-notready')).toBeVisible();
  const row = page.locator('#entries tr[data-k]').first();
  await row.locator('td').nth(2).click();
  await page.keyboard.press('Escape');
  await row.click();
  await page.keyboard.press('p');
  await expect(row.locator('[data-pres]')).toBeVisible();
  await expect(page.locator('.toast').last()).toContainText('rezentován');
  await page.keyboard.press('p');
  await expect(row.locator('[data-notready]')).toBeVisible();
  await expect(row.locator('[data-pres]')).toHaveCount(0);
  // podpisový arch GDPR
  await page.click('#en-gdpr');
  await expect(page.locator('#gd-sheet')).toBeVisible();
  await page.evaluate(() => { window.print = () => { window.__printed = document.querySelector('#printarea')?.innerHTML ?? ''; }; });
  await page.click('#gd-go');
  await expect.poll(() => page.evaluate(() => window.__printed ?? '')).toContain('Souhlas se zpracováním osobních údajů');
  const html = await page.evaluate(() => window.__printed);
  expect(html).toContain('Souhlas se zveřejněním jména');
  expect(html).not.toContain('@');   // bez e-mailů
  // vypnout podmínky zpět (další testy počítají se starým chováním)
  await page.goto('./administrace#race/' + rid + '/settings/reg');
  await page.locator('#ready-cfg input[type=checkbox]').nth(2).uncheck();
  await page.click('#ready-save');
  await expect(page.locator('.toast').last()).toBeVisible();
  // 2.9.95: PIN Registrace
  await api(page, 'pinCreate', { race_id: rid, label: 'Registrace', pin: '6262', kind: 'desk', valid_from: Math.floor(Date.now() / 1000) - 60, valid_to: Math.floor(Date.now() / 1000) + 7200 });
  expect(errs).toEqual([]);
});

test('PIN Registrace: celá záložka Registrace, nic jiného (2.9.95)', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 1200, height: 900 } });
  const page = await ctx.newPage();
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  await page.goto('./administrace#pin/jbc-2027');
  await page.fill('#login-pin [name=pin]', '6262');
  await page.click('#login-pin [type=submit]');
  await expect(page).toHaveURL(/#race\/[0-9A-Z]+\/entries/);
  await expect(page.locator('#entries tbody tr').first()).toBeVisible();
  await expect(page.locator('[data-nav]')).toHaveCount(1);
  await expect(page.locator('[data-nav=entries]')).toBeVisible();
  await page.click('#rg-pay');
  await expect(page.locator('#pay-table')).toBeVisible();
  // jinam se nedostane
  await page.goto('./administrace#races');
  await expect(page).toHaveURL(/\/entries/);
  const rid = page.url().match(/#race\/([0-9A-Z]+)/)[1];
  await page.goto('./administrace#race/' + rid + '/settings');
  await expect(page).toHaveURL(/\/entries/);
  await page.click('#umenu');
  await page.click('#logout');
  await expect(page.locator('#login')).toBeVisible();
  expect(errs).toEqual([]);
  await ctx.close();
});
