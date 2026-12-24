// 2.9.86: rychlá změna startovního čísla v tabulce Registrace – psaní čísla, Enter na další, obsazené číslo → Prohodit, Vrátit.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };

test('registrace: rychlá změna čísla, prohození, vrácení', async ({ page }) => {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  await page.setViewportSize({ width: 1000, height: 900 });
  await page.goto('./administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await page.click('nav.rail >> text=Závody');
  await page.locator('#races tr', { hasText: 'JBC SUP Race 2027' }).click();
  await expect(page.locator('[data-race-tab]')).toBeVisible();
  const rid = page.url().match(/#race\/([0-9A-Z]+)/)[1];
  await page.goto('./administrace#race/' + rid + '/entries');
  await page.uncheck('[name=grouped]');   // jedna souvislá tabulka (bez seskupení do kategorií)
  const rows = page.locator('#entries tbody tr[data-k]');
  await expect(rows.first()).toBeVisible();
  const bibOf = async i => (await rows.nth(i).locator('td').nth(1).innerText()).replace(/\D/g, '');
  const name0 = (await rows.nth(0).locator('td').nth(2).locator('b').innerText()).trim();
  const orig0 = await bibOf(0);
  // klepnutí na číslo → pole; nové číslo + Enter → uloží a pole skočí na další řádek
  await rows.nth(0).locator('[data-bibcell]').click();
  const inp = page.locator('[data-bibin]');
  await expect(inp).toBeFocused();
  await inp.fill('8765');
  await inp.press('Enter');
  await expect(page.locator('.toast').last()).toContainText('Číslo 8765');
  await expect(page.locator('#entries tr', { hasText: name0 })).toContainText('8765');
  await expect(page.locator('[data-bibin]')).toBeFocused();
  await page.locator('[data-bibin]').press('Escape');
  await expect(page.locator('[data-bibin]')).toHaveCount(0);
  // řádek jiného závodníka: číslice na zvýrazněném řádku → pole; obsazené 8765 → Prohodit (pokud je ve stejné sadě)
  const other = page.locator('#entries tr[data-k]', { hasNotText: name0 }).first();
  const name1 = (await other.locator('td').nth(2).locator('b').innerText()).trim();
  await other.locator('td').nth(2).click();
  await page.keyboard.press('Escape');   // zavřít detail, řádek zůstane zvýrazněný? → znovu vybrat šipkou
  await other.locator('[data-bibcell]').click();
  await page.locator('[data-bibin]').fill('8765');
  await page.locator('[data-bibin]').press('Enter');
  const dupShown = await page.locator('#bq-dup').isVisible().catch(() => false);
  if (dupShown) {
    await expect(page.locator('#bq-dup')).toContainText(name0.split(' ')[0]);
    await page.click('#bq-swap');
    await expect(page.locator('.toast').last()).toContainText('Prohozeno');
    await expect(page.locator('#entries tr', { hasText: name1 })).toContainText('8765');
    // Vrátit
    await page.locator('.toast').last().locator('button').click();
    await expect(page.locator('.toast').last()).toContainText('Vráceno');
    await expect(page.locator('#entries tr', { hasText: name0 })).toContainText('8765');
  } else {
    // jiná sada – číslo projde; vrátit tlačítkem v hlášce
    await expect(page.locator('.toast').last()).toContainText('Číslo 8765');
    await page.locator('.toast').last().locator('button').click();
    await expect(page.locator('.toast').last()).toContainText('Vráceno');
  }
  if (await page.locator('[data-bibin]').count()) await page.locator('[data-bibin]').press('Escape');
  // F2 na zvýrazněném řádku: vrátit původní číslo prvního závodníka
  await page.locator('#entries tr', { hasText: name0 }).locator('[data-bibcell]').click();
  await page.locator('[data-bibin]').fill(orig0);
  await page.locator('[data-bibin]').press('Escape');   // Esc = beze změny
  await expect(page.locator('#entries tr', { hasText: name0 })).toContainText('8765');
  await page.keyboard.press('F2');
  await expect(page.locator('[data-bibin]')).toHaveValue('8765');
  await page.locator('[data-bibin]').fill(orig0);
  await page.locator('[data-bibin]').press('Escape');
  await page.locator('#entries tr', { hasText: name0 }).locator('[data-bibcell]').click();
  await page.locator('[data-bibin]').fill(orig0);
  await page.locator('[data-bibin]').press('Tab');
  await expect(page.locator('#entries tr', { hasText: name0 }).locator('td').nth(1)).toContainText(orig0 || '–');
  if (await page.locator('[data-bibin]').count()) await page.locator('[data-bibin]').press('Escape');
  await page.check('[name=grouped]');
  expect(errs).toEqual([]);
});
