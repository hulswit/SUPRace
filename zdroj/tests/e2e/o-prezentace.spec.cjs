// 2.9.89: prezentace – Registrace → Prezentace (stolek), značky v tabulce, klávesa P, podpisový arch GDPR, nastavení podmínek.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };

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
  expect(errs).toEqual([]);
});
