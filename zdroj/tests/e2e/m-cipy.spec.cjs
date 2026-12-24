// 2.9.80: čipová časomíra – čip u závodníka (čtečkou = Enter), náhled souboru průjezdů RACE RESULT, nastavení formátu.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };

test('čipy: párování, náhled průjezdů, nastavení', async ({ page }) => {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  await page.goto('./administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await page.click('nav.rail >> text=Závody');
  await page.locator('#races tr', { hasText: 'JBC SUP Race 2027' }).click();
  await page.click('[data-nav=settings]');
  await page.click('[data-set=chips]');
  await expect(page.locator('#cp-page')).toBeVisible();
  const first = page.locator('.cp-in').first();
  await first.fill('e2e-001');
  await first.press('Enter');
  await expect(page.locator('#cp-count')).toContainText(/S čipem [1-9]/);
  await expect(first).toHaveValue('E2E-001');
  // stejný čip u druhého závodníka nejde
  const second = page.locator('.cp-in').nth(1);
  await second.fill('E2E-001');
  await second.press('Enter');
  await expect(page.locator('.toast').last()).toContainText('už má závodník');
  await second.fill('');
  // soubor průjezdů ve formátu dekodéru RACE RESULT – náhled
  await page.fill('#cp-text', '1;E2E-001;0000-00-00;10:15:30.250;1;9;-55;[7A];1;0;1;0;3\n2;NEZNAMY;0000-00-00;10:16:00.000;1;9;-55;[7A];1;0;1;0;3');
  await page.click('#cp-preview');
  await expect(page.locator('#cp-pvres')).toContainText('známé čipy 1');
  await expect(page.locator('#cp-pvres')).toContainText('neznámé 1');
  // nastavení formátu
  await page.selectOption('#cp-preset', 'csv');
  await expect(page.locator('[data-cfg=c_time]')).toHaveValue('2');
  await page.selectOption('#cp-preset', 'raceresult');
  await page.click('#cp-savecfg');
  await expect(page.locator('.toast').last()).toContainText('Nastavení uloženo');
  // smazat čipy (nic dalšího v testech na ně nespoléhá)
  page.once('dialog', d => d.accept());
  await page.click('#cp-clear');
  await page.click('#ask-ok');
  await expect(page.locator('#cp-count')).toContainText('S čipem 0');
  expect(errs).toEqual([]);
});
