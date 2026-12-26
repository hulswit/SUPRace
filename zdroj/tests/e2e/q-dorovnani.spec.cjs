// 2.9.96: dorovnání s 0.21 – rozšířené filtry závodníků, pozvánka uživatele, úprava PINu, bodovací systém do Excelu, přenos závodníků.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };

async function login(page) {
  await page.setViewportSize({ width: 1300, height: 900 });
  await page.goto('./administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await expect(page.locator('nav.rail')).toBeVisible();
}
async function api(page, fn, args) {
  return page.evaluate(async ([fn, args]) => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': st.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error);
    return r.res;
  }, [fn, args]);
}

test('dorovnání s 0.21: filtry, pozvánka, PIN, bodování, přenos', async ({ page, browser }) => {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  await login(page);
  // Závodníci – rozšířené filtry, štítky, adresa
  await page.goto('./administrace#persons');
  await expect(page.locator('#persons tbody tr').first()).toBeVisible();
  const all = await page.locator('#persons tbody tr').count();
  await page.click('#pf-more');
  await page.selectOption('[name=pf_gender]', 'F');
  await expect(page.locator('[data-chip=gender]')).toBeVisible();
  await expect(page).toHaveURL(/#persons\/f\/.*gender%3DF/);
  await expect.poll(async () => page.locator('#persons tbody tr').count()).toBeLessThan(all);
  await page.reload();
  await expect(page.locator('[data-chip=gender]')).toBeVisible();
  await page.click('[data-sort=year]');
  await expect(page.locator('[data-sort=year]')).toHaveAttribute('aria-sort', 'ascending');
  await page.click('#pf-clear');
  await expect(page.locator('[data-chip]')).toHaveCount(0);

  // Pozvánka uživatele e-mailem (bez SMTP – odkaz k předání)
  await page.goto('./administrace#users');
  await page.click('#user-add');
  await page.fill('#user-form [name=name]', 'Pozvaná Pořadatelka');
  await page.fill('#user-form [name=email]', 'pozvana@example.cz');
  await page.click('#user-invite');
  await expect(page.locator('#user-invited')).toBeVisible();
  const link = await page.locator('#invite-link').inputValue();
  expect(link).toContain('#pozvanka/');
  const ctx = await browser.newContext();
  const p2 = await ctx.newPage();
  await p2.goto(link);
  await expect(p2.locator('#invite')).toContainText('pozvana@example.cz');
  await p2.fill('#invite [name=password]', 'Pozvana-heslo-12');
  await p2.fill('#invite [name=password2]', 'Pozvana-heslo-12');
  await p2.click('#invite [type=submit]');
  await expect(p2.locator('nav.rail')).toBeVisible();
  await ctx.close();
  await page.keyboard.press('Escape');

  // PIN – úprava označení a platnosti
  const races = await api(page, 'racesList', {});
  const race = races.find(r => !r.external);
  const now = Math.floor(Date.now() / 1000);
  await api(page, 'raceAccess', { race_id: race.id, user_ids: [(await api(page, 'status', {})).me.user.id] });
  await api(page, 'pinCreate', { race_id: race.id, label: 'Upravit mě', valid_from: now - 60, valid_to: now + 3600, pin: '4242' });
  await page.goto('./administrace#race/' + race.id + '/settings/pins');
  await page.click('[data-pin-edit="Upravit mě"]');
  await page.fill('.overlay [name=label]', 'Upraveno');
  await page.click('#pin-save');
  await expect(page.locator('#pin-list [data-pin="Upraveno"]')).toBeVisible();

  // Bodovací systém do Excelu a šablona
  await page.goto('./administrace#fed/points');
  const [dl] = await Promise.all([page.waitForEvent('download'), page.locator('[data-ps-xlsx]').first().click()]);
  expect(dl.suggestedFilename()).toMatch(/^bodovani-.*\.xlsx$/);
  const [dl2] = await Promise.all([page.waitForEvent('download'), page.click('#ps-tpl')]);
  expect(dl2.suggestedFilename()).toBe('bodovaci-system-sablona.xlsx');

  // Přenos závodníků – soubor ve zdrojové instalaci (import sem nejde)
  await page.goto('./administrace#ops');
  await expect(page.locator('#ops-transfer')).toBeVisible();
  await expect(page.locator('#tr-blocked')).toBeVisible();
  await page.click('#tr-make');
  await expect(page.locator('#tr-tbl tr')).toHaveCount(1);
  page.once('dialog', d => d.accept());
  await page.locator('#tr-tbl tr button[title="✕"]').click();
  await page.locator('.overlay button.danger, .overlay .btn.danger').last().click();
  await expect(page.locator('#tr-tbl')).toHaveCount(0);
  expect(errs).toEqual([]);
});
