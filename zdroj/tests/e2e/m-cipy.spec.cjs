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
  await expect(page.locator('[data-race-tab]')).toBeVisible();
  const rid = page.url().match(/#race\/([0-9A-Z]+)/)[1];
  await page.goto('./administrace#race/' + rid + '/settings/chips');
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

// 2.9.81: živě z dekodéru – PIN čipové časomíry, příkaz pro most, stav mostu po hlášení z mostu
test('čipy živě: PIN, příkaz pro most, stav mostu', async ({ page, playwright, baseURL }) => {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  await page.goto('./administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await page.click('nav.rail >> text=Závody');
  await page.locator('#races tr', { hasText: 'JBC SUP Race 2027' }).click();
  await expect(page.locator('[data-race-tab]')).toBeVisible();
  const rid = page.url().match(/#race\/([0-9A-Z]+)/)[1];
  await page.goto('./administrace#race/' + rid + '/settings/chips');
  await expect(page.locator('#cp-live')).toHaveAttribute('data-live', 'off');
  await page.fill('#cl-addr', '10.0.0.7');
  await expect(page.locator('#cl-cmd')).toContainText('--dekoder 10.0.0.7');
  await expect(page.locator('#cl-cmd')).toContainText('--zavod ');
  await page.click('#cl-pin');
  const pin = (await page.locator('#cl-pinval').textContent()).trim();
  expect(pin).toMatch(/^\d{6}$/);
  await page.keyboard.press('Escape');
  // most se přihlásí PINem čipové časomíry (jiná relace) a ohlásí se
  const slug = (await page.locator('#cl-cmd').textContent()).match(/--zavod (\S+)/)[1];
  const api = await playwright.request.newContext({ baseURL });
  const post = async (fn, args, csrf = '') => (await (await api.post('api.php', { data: { fn, args }, headers: { 'X-SUP': '2', 'X-CSRF-Token': csrf } })).json());
  const me = await post('loginPin', { slug, pin, chip: true });
  expect(me.ok).toBe(true);
  const r = await post('chipPush', { race_id: me.res.race.id, lines: ['1;NEZNAMY2;0000-00-00;10:00:00.000;1;9;-55;[7A];1;0;1;0;3'], src: 'most',
    info: { host: '10.0.0.7:3601', mode: 'raceresult', ver: '1.0', dec_n: 1, dec: '0000-00-00;' + new Date(Date.now() + 3000).toLocaleTimeString('en-GB', { timeZone: 'Europe/Prague', hour12: false }) + '.000', age: 0 } }, me.res.csrf);
  expect(r.ok).toBe(true);
  expect(r.res.n.saved).toBe(1);
  expect((await post('chipState', { race_id: me.res.race.id }, me.res.csrf)).code).toBe('FORBIDDEN');
  await api.dispose();
  await page.click('[data-set=race]');
  await page.click('[data-set=chips]');
  await expect(page.locator('#cp-live')).toHaveAttribute('data-live', 'on');
  await expect(page.locator('#cl-state')).toContainText('10.0.0.7:3601');
  await expect(page.locator('#cl-clock')).toContainText('napřed');
  await page.click('#cl-fix');
  await expect(page.locator('.toast').last()).toContainText('Posun hodin nastaven');
  await expect(page.locator('#cl-clock')).toContainText('srovnáno posunem');
  await expect(page.locator('#cp-last')).toContainText('NEZNAMY2');
  // úklid: průjezdy smazat, posun vrátit
  page.once('dialog', d => d.accept());
  await page.click('#cp-clearreads');
  await page.click('#ask-ok');
  await page.fill('[data-cfg=offset]', '0');
  await page.click('#cp-savecfg');
  expect(errs).toEqual([]);
});

// 2.9.83: kódy sad pro čipy s číslem, stažení párování, sloupce párování
test('čipy: kódy sad, stažení párování, sloupce', async ({ page }) => {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  await page.goto('./administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await page.click('nav.rail >> text=Závody');
  await page.locator('#races tr', { hasText: 'JBC SUP Race 2027' }).click();
  await expect(page.locator('[data-race-tab]')).toBeVisible();
  const rid = page.url().match(/#race\/([0-9A-Z]+)/)[1];
  await page.goto('./administrace#race/' + rid + '/settings/chips');
  await page.check('#cp-bibmode');
  const pre = page.locator('[data-pre]').nth(1);
  await pre.fill('s');
  await expect(pre).toHaveValue('S');
  await page.locator('[data-add]').nth(1).fill('1000');
  await expect(page.locator('#cp-sets tr').nth(2)).toContainText('čip S1012');
  await page.click('#cp-savecfg');
  await expect(page.locator('.toast').last()).toContainText('Nastavení uloženo');
  await page.reload();
  await expect(page.locator('[data-pre]').nth(1)).toHaveValue('S');
  const [dl] = await Promise.all([page.waitForEvent('download'), page.click('#cp-export')]);
  expect(dl.suggestedFilename()).toMatch(/^parovani-cipu-.*\.txt$/);
  const txt = require('fs').readFileSync(await dl.path(), 'utf8');
  expect(txt.split('\n')[0].trim()).toBe('cislo;cip;sada');
  expect(txt.trim().split('\n').length).toBeGreaterThan(1);
  // párování se sloupci v jiném pořadí: jen náhled
  await page.click('#cp-bulk');
  await page.locator('[data-col=bib]').fill('2');
  await page.locator('[data-col=chip]').fill('1');
  await page.locator('[data-col=set]').fill('0');
  await page.fill('#cp-ptext', 'Cip;Cislo\nQ-1;99999');
  await page.click('#cp-pv');
  await expect(page.locator('#cp-pres')).toContainText('99999');
  await page.keyboard.press('Escape');
  // úklid: zpět bez režimu čip = číslo a bez kódů
  await page.locator('[data-pre]').nth(1).fill('');
  await page.locator('[data-add]').nth(1).fill('0');
  await page.uncheck('#cp-bibmode');
  await page.click('#cp-savecfg');
  await expect(page.locator('.toast').last()).toContainText('Nastavení uloženo');
  expect(errs).toEqual([]);
});
