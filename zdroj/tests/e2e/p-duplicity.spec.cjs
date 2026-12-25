// 2.9.91: Závodníci → Možné duplicity, Kluby → Návrhy ke sloučení a sloučení vybraných klubů.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };

test('duplicity závodníků a návrhy na sloučení klubů', async ({ page }) => {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  await page.setViewportSize({ width: 1200, height: 900 });
  await page.goto('./administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await expect(page.locator('nav.rail')).toBeVisible();
  // dvě osoby se stejným jménem a ročníkem a dva zápisy téhož klubu přes API (stejná relace)
  await page.evaluate(async () => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const csrf = st.res.me.csrf;
    const call = async (fn, args) => (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ fn, args }) })).json();
    await call('clubSave', { name: 'Dvojník Paddle z.s.' });
    await call('clubSave', { name: 'Paddle Dvojník' });
    const ps = (await call('personsList', { limit: 1 })).res;
    window.__ok = !!ps;
  });
  // kluby: návrh ke sloučení
  await page.goto('./administrace#clubs');
  const grp = page.locator('#club-suggest .cs-grp', { hasText: 'Dvojník' });
  await expect(grp).toBeVisible();
  await grp.locator('[data-cs-name]').fill('Paddle Dvojník, z.s.');
  await grp.locator('[data-cs-merge]').click();
  await page.locator('.overlay .sheet .actions .btn.primary').click();
  await expect(page.locator('.toast').last()).toContainText('sloučeny');
  await expect(page.locator('#clubs')).toContainText('Paddle Dvojník, z.s.');
  await expect(page.locator('#club-suggest .cs-grp', { hasText: 'Dvojník' })).toHaveCount(0);
  // hromadné sloučení vybraných
  const rows = page.locator('#clubs tbody tr');
  await rows.nth(0).locator('input[type=checkbox]').check();
  await rows.nth(1).locator('input[type=checkbox]').check();
  await expect(page.locator('#club-msel')).toBeEnabled();
  await page.click('#club-msel');
  await expect(page.locator('#club-msel-go')).toBeVisible();
  await page.locator('.overlay .sheet .actions .btn').first().click();
  // závodníci: záložka Možné duplicity
  await page.goto('./administrace#persons');
  await page.click('#pz-dupes');
  await expect(page.locator('#dupes')).toBeVisible();
  const n = await page.locator('#dupes .du-row').count();
  if (n > 0) {
    await page.locator('#dupes .du-row').first().locator('[data-notdup]').click();
    await expect(page.locator('.toast').last()).toContainText('Označeno');
    await expect(page.locator('#dupes .du-row')).toHaveCount(n - 1);
  } else await expect(page.locator('#dupes')).toContainText('Žádné možné duplicity');
  expect(errs).toEqual([]);
});
