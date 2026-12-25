// 2.6.0: federace – seriál, závod mimo aplikaci s importem vložené tabulky (náhled, uložení), pořadí seriálu, ranking, veřejný kalendář, seriál a ranking.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };
const Y = new Date().getFullYear();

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

test('seriál, závod mimo aplikaci s importem, pořadí, ranking', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.click('nav.rail >> text=Seriály');
  await page.click('#series-add');
  await page.fill('#series-form [name=name]', 'E2E pohár');
  await page.fill('#series-form [name=year]', String(Y));
  await page.fill('#series-form [name=min]', '1');
  await page.getByRole('button', { name: 'Uložit' }).click();
  await expect(page.locator('#series-page h2')).toContainText('E2E pohár');
  // závod mimo aplikaci
  await page.goto('./administrace#races');
  await page.click('#ext-add');
  await page.fill('#ext-form [name=name]', 'Cizí závod E2E');
  await page.fill('#ext-form [name=date_from]', `${Y}-01-02`);
  await page.getByRole('button', { name: '+ Přidat seriál' }).click();
  await page.locator('#ext-form select[name=cup0]').selectOption({ label: `E2E pohár ${Y}` });
  await page.locator('#ext-form [type=submit]').click();
  await expect(page.locator('#ext-page h1')).toContainText('Cizí závod E2E');
  await page.fill('#ext-import textarea[name=paste]', 'Disciplína\tKategorie\tPohlaví\tPořadí\tJméno\tPříjmení\tRok narození\nLD\tOpen\tMuž\t1\tPetr\tVítěz\t1980\nLD\tOpen\tMuž\t2\tJan\tDruhý\t1990\nLD\tOpen\tMuž\t\tChybí\t\t');
  await page.getByRole('button', { name: 'Náhled' }).click();
  await expect(page.locator('#ext-preview tbody tr')).toHaveCount(3);
  await expect(page.locator('#ext-import')).toContainText('2 řádků · 1 chyb');
  await page.click('#ext-save');
  await expect(page.locator('#ext-page')).toContainText('Long distance (2)');
  // pořadí seriálu
  await page.goto('./administrace#fed/series');
  await page.getByText(`E2E pohár ${Y}`).click();
  await expect(page.locator('#series-races')).toContainText('Cizí závod E2E');
  await expect(page.locator('#series-page')).toContainText('Vítěz Petr');
  await expect(page.locator('#series-page')).toContainText('2 000');
  await expect(page.locator('#series-page #ser-table')).toHaveCount(1);   // 2.9.39: jedna tabulka, kategorie přepínačem
  // 2.9.41: veřejný web – stejně jedna tabulka
  await page.goto('./zavod.php');
  await page.click('[data-tab=series]');
  await expect(page.locator('#ser-table')).toHaveCount(1);
  await expect(page.locator('#ser-table')).toContainText('Vítěz Petr');
  // ranking: zařadit celý seriál
  await page.goto('./administrace#fed/ranking');
  await page.locator('#fed-ranking .tasktitle').click();
  await page.locator('#fed-ranking select[name=ser]').selectOption({ label: `E2E pohár ${Y} (0/1)` });
  await page.getByRole('button', { name: 'Zařadit celý seriál' }).click();
  await expect(page.locator('#fed-ranking')).toContainText('Vítěz Petr');
  // 2.9.90: filtr „jen zařazené“ – v tabulce zůstanou jen závody v rankingu
  await page.locator('#fed-ranking [name=rank_only_on]').check();
  const rr = page.locator('#rank-races tbody tr');
  await expect(rr.first()).toBeVisible();
  const n = await rr.count();
  for (let i = 0; i < n; i++) await expect(rr.nth(i).locator('input[type=checkbox]').first()).toBeChecked();
  await page.locator('#fed-ranking [name=rank_only_on]').uncheck();
  // rozcestník
  await page.goto('./administrace#fed/home');
  await expect(page.locator('#fed-home')).toContainText('E2E pohár');
  expect(errs).toEqual([]);
});

test('veřejný kalendář, seriál, ranking a výsledky závodu mimo aplikaci', async ({ browser }) => {
  const ctx = await browser.newContext();
  const p = await ctx.newPage();
  const errs = watchErrors(p);
  await p.goto('./zavod.php');
  await p.locator('[data-when="all"]').click();
  // 2.9.61: seznam od nejnovějších k nejstarším
  const dates = await p.locator('li.raceitem').evaluateAll(ls => ls.map(l => l.getAttribute('data-date')));
  expect(dates.length).toBeGreaterThan(1);
  expect(dates).toEqual([...dates].sort().reverse());
  await expect(p.locator('#calmini')).toBeVisible();
  await p.locator('#cal-sub').click();
  await expect(p.locator('#icsurl')).toHaveValue(/ics\.php$/);
  await p.keyboard.press('Escape');
  await expect(p.getByText('Cizí závod E2E')).toBeVisible();
  await expect(p.locator('.tag.cup').first()).toBeVisible();
  await p.getByText('Cizí závod E2E').click();
  await expect(p.locator('h1')).toHaveText('Cizí závod E2E');
  await expect(p.getByText('Vítěz Petr')).toBeVisible();
  expect(await p.content()).not.toContain('1980');
  await p.goto('./zavod.php');
  await p.getByRole('tab', { name: 'Seriály' }).click();
  await expect(p.getByText('Vítěz Petr').first()).toBeVisible();
  await p.getByRole('tab', { name: 'Ranking' }).click();
  await expect(p.getByText('Vítěz Petr').first()).toBeVisible();
  expect(errs).toEqual([]);
  await ctx.close();
});
