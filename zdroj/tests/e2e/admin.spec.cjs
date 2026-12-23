// 2.0: instalace, přihlášení, uživatelé a role, organizace (barva s kontrastem), údržba, jazyk, upozornění dole.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };

function watchErrors(page) {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  page.on('console', m => { if (m.type() === 'error' && !/status of [45]\d\d/.test(m.text())) errs.push(m.text()); });
  return errs;
}

test('instalace a první přihlášení', async ({ page }) => {
  const errs = watchErrors(page);
  await page.goto('./administrace');
  await expect(page.locator('#install')).toBeVisible();
  await page.fill('[name=org_name]', 'SUP klub Test');
  await page.fill('[name=name]', 'Petr Správce');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', 'kratke');
  await page.click('#install [type=submit]');
  await expect(page.locator('#install .err')).toContainText('10 znaků');
  // upozornění je dole a viditelné
  const toast = page.getByTestId('toast');
  await expect(toast).toBeVisible();
  const tb = await toast.boundingBox(); const vh = page.viewportSize().height;
  expect(tb.y + tb.height).toBeGreaterThan(vh - 60);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#install [type=submit]');
  await expect(page.locator('header.topbar')).toContainText('SUP klub Test');
  // odhlášení a přihlášení
  await page.click('#umenu'); await page.click('#logout');
  await expect(page.locator('#login')).toBeVisible();
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', 'spatne-heslo-x');
  await page.click('#login [type=submit]');
  await expect(page.locator('#login [role=alert]')).toContainText('Špatný e-mail nebo heslo');
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await expect(page.locator('nav.rail')).toContainText('Uživatelé');
  expect(errs).toEqual([]);
});

async function login(page, who = ADMIN) {
  await page.goto('./administrace');
  await page.fill('[name=email]', who.email);
  await page.fill('[name=password]', who.password);
  await page.click('#login [type=submit]');
  await expect(page.locator('header.topbar')).toBeVisible();
}

test('uživatelé a role: pořadatel nevidí správu', async ({ page, browser }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.click('nav.rail >> text=Uživatelé');
  await page.click('#user-add');
  await page.fill('#user-form [name=name]', 'Olga Pořadatelka');
  await page.fill('#user-form [name=email]', 'olga@example.cz');
  await page.fill('#user-form [name=password]', 'Olga-heslo-123');
  await page.click('#user-form [type=submit]');
  await expect(page.locator('#users')).toContainText('Olga Pořadatelka');
  await expect(page.locator('#users')).toContainText('Pořadatel');
  // duplicitní e-mail
  await page.click('#user-add');
  await page.fill('#user-form [name=name]', 'Někdo');
  await page.fill('#user-form [name=email]', 'olga@example.cz');
  await page.fill('#user-form [name=password]', 'Jine-heslo-123');
  await page.click('#user-form [type=submit]');
  await expect(page.locator('#user-form .err')).toContainText('už existuje');
  await page.keyboard.press('Escape');

  const ctx = await browser.newContext();
  const p2 = await ctx.newPage();
  await login(p2, { email: 'olga@example.cz', password: 'Olga-heslo-123' });
  await expect(p2.locator('nav.rail')).not.toContainText('Uživatelé');
  const r = await p2.evaluate(async () => (await fetch('api.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Sup': '2' }, body: JSON.stringify({ fn: 'usersList' }) })).json());
  expect(r.code).toBe('FORBIDDEN');
  await ctx.close();
  expect(errs).toEqual([]);
});

test('organizace: tmavá barva → bílý text; údržba; angličtina', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.click('nav.rail >> text=Nastavení');
  await page.locator('#org-form input[type=color]').first().evaluate((el) => { el.value = '#111111'; el.dispatchEvent(new Event('input', { bubbles: true })); });
  await expect(page.locator('#org-form .hint').first()).toContainText('bílý');
  await page.click('#org-form [type=submit]');
  await expect(page.getByTestId('toast')).toContainText('Uloženo');
  const ink = await page.locator('#umenu .avatar').evaluate(el => getComputedStyle(el).color);
  expect(ink).toBe('rgb(255, 255, 255)');
  // upozornění se neztratí na tmavé hlavičce ani na světlém pozadí – má vlastní barvu a okraj
  const bg = await page.getByTestId('toast').evaluate(el => getComputedStyle(el).backgroundColor);
  expect(bg).toBe('rgb(255, 225, 77)');

  if (process.env.SHOT) await page.screenshot({ path: '/home/claude/out/v2-org.png' });
  await page.click('nav.rail >> text=Provoz');
  // 2.8.2: Provoz jako 0.21 – zálohy, plánované úlohy, údržba se zálohou a kontrolou
  await page.click('#bk-new');
  await expect(page.locator('#bk-tbl tbody tr')).toHaveCount(1);
  await expect(page.locator('#bk-tbl')).toContainText('ruční');
  const dl = page.waitForEvent('download');
  await page.locator('#bk-tbl a', { hasText: 'Stáhnout' }).click();
  expect((await dl).suggestedFilename()).toMatch(/^sup-.*-rucni\.sqlite/);
  await page.click('#cr-daily');
  await expect(page.locator('#cr-runs tbody tr')).toHaveCount(1);
  await expect(page.locator('#cr-runs')).toContainText('záloha');
  await expect(page.locator('#bk-tbl tbody tr')).toHaveCount(2);
  await expect(page.locator('#ops-status')).toContainText('pdo_sqlite');
  await page.click('#mt-on');
  await expect(page.locator('.maintbar')).toBeVisible();
  await expect(page.locator('#maint')).toContainText('pred-udrzbou');
  // zápis během údržby → MAINTENANCE
  await page.click('#umenu'); await page.click('.udrop >> text=Můj účet');
  await page.click('#me-form [type=submit]');
  await expect(page.getByTestId('toast')).toContainText('aktualizace');
  await page.click('nav.rail >> text=Provoz');
  await page.click('#mt-finish');
  await expect(page.locator('.maintbar')).toHaveCount(0);
  await expect(page.locator('#mt-on')).toBeVisible();

  await page.click('#umenu'); await page.selectOption('.udrop-lang select', 'en'); await page.click('#umenu');
  await expect(page.locator('nav.rail')).toContainText('Users');
  await page.click('nav.rail >> text=Change log');
  await expect(page.locator('#audit')).toContainText('Maintenance on');   // 2.9.8: čitelně (podle jazyka)
  await page.click('#au-groups [data-g="ops"]');
  await expect(page.locator('#audit tr[data-action="maint.off"]')).toContainText('Maintenance off');
  await expect(page.locator('#audit tr[data-action^="user."]')).toHaveCount(0);
  await page.click('#umenu'); await page.selectOption('.udrop-lang select', 'cs'); await page.click('#umenu');
  expect(errs).toEqual([]);
});
