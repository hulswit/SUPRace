// 2.1.0: převod dat z 0.21, závody, přihlášky (hledání, filtry, nová, duplicitní číslo, odhlášení), osoby a souhlasy, kluby.
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const os = require('os');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };

function watchErrors(page) {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  page.on('console', m => { if (m.type() === 'error' && !/status of [45]\d\d/.test(m.text())) errs.push(m.text()); });
  return errs;
}
async function login(page) {
  await page.goto('./administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await expect(page.locator('header.topbar')).toBeVisible();
}

test('převod dat z 0.21 v administraci', async ({ page }) => {
  const errs = watchErrors(page);
  const file = path.join(os.tmpdir(), 'sup-v1-mini-e2e.sqlite');
  execFileSync('php', [path.join(__dirname, '../fixtures/v1-mini.php'), file]);
  await login(page);
  await page.goto('./administrace#import');
  await expect(page.locator('main')).toContainText('Soubor zatím není nahraný');
  await page.setInputFiles('#imp-file', file);
  await expect(page.locator('#imp-have')).toBeVisible();
  await expect(page.locator('#imp-counts')).toContainText('osob');
  await page.click('#imp-run');
  await expect(page.locator('#imp-done')).toContainText('přihlášek');
  // podruhé jen se smazáním
  await expect(page.locator('#imp-run')).toBeDisabled();
  expect(errs).toEqual([]);
});

test('závod: přihlášky – hledání, filtr, nová, číslo, odhlášení, nastavení', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  // organizace převzala název a barvu
  await expect(page.locator('header.topbar')).toContainText('Česká Federace Surf & SUP');
  await page.click('nav.rail >> text=Závody');
  await page.locator('#races tr', { hasText: 'JBC SUP Race 2027' }).click();
  // správce bez přiřazení (jako 0.21.31): jen Registrace, Výsledky a Nastavení (pořadatelé), jen ke čtení, bez startovného
  await expect(page.locator('#ro-note')).toBeVisible();
  await expect(page.locator('nav.rail [data-nav]')).toHaveCount(3);
  await expect(page.locator('#entries')).toContainText('Adámek');
  await expect(page.locator('#entries')).not.toContainText('Kč');
  await expect(page.locator('#en-add')).toHaveCount(0);
  await expect(page.locator('#rg-pay')).toHaveCount(0);
  await page.click('#ro-self');
  await page.click('#ask-ok');   // 2.9.51: potvrzení v designu aplikace
  await expect(page.locator('#ro-note')).toHaveCount(0);
  await page.click('[data-nav=overview]');
  await expect(page.locator('#race-overview')).toContainText('Přihlášeno');
  await page.click('[data-nav=entries]');
  await expect(page.locator('#entries tbody tr:not(.grp)')).toHaveCount(2);   // odhlášená je skrytá
  await page.click('#q-cancelled');
  await expect(page.locator('#entries tbody tr:not(.grp)')).toHaveCount(1);
  await page.click('#q-all');
  await page.fill('#en-q', 'erben');
  await expect(page.locator('#entries tbody tr:not(.grp)')).toHaveCount(1);
  await page.fill('#en-q', '');
  await page.selectOption('[name=fev]', 'PT');
  await expect(page.locator('#entries tbody tr:not(.grp)')).toHaveCount(1);
  await expect(page.locator('#entries')).toContainText('Adámek');
  await page.selectOption('[name=fev]', '');
  // 2.9.64: tabulka klávesnicí – / hledání, ↓ do tabulky, ↓ další řádek, mezerník vybere, Enter otevře přihlášku, Esc zruší výběr řádku
  await page.locator('body').click({ position: { x: 5, y: 5 } });
  await page.keyboard.press('/');
  await expect(page.locator('#en-q')).toBeFocused();
  await page.keyboard.press('ArrowDown');
  await expect(page.locator('#entries tr.kcur')).toHaveAttribute('data-k', '0');
  await page.keyboard.press('ArrowDown');
  await expect(page.locator('#entries tr.kcur')).toHaveAttribute('data-k', '1');
  await page.keyboard.press(' ');
  await expect(page.locator('#en-bulk')).toContainText('1');
  await page.keyboard.press(' ');
  await expect(page.locator('#en-bulk')).toHaveCount(0);
  const nm = (await page.locator('#entries tr.kcur td:nth-child(3) b').textContent()).split(' ')[0];
  await page.keyboard.press('Enter');
  await expect(page.locator('#entry-form [name=last_name]')).toHaveValue(nm);
  await page.keyboard.press('Escape');
  await expect(page.locator('#entry-form')).toHaveCount(0);
  await expect(page.locator('#entries tr.kcur')).toHaveAttribute('data-k', '1');
  await page.keyboard.press('Escape');
  await expect(page.locator('#entries tr.kcur')).toHaveCount(0);
  // 2.9.66: klepnutí na řádek = detail vpravo (jako 0.21), šipky přepínají, Upravit otevře kartu, Esc zavře
  await page.locator('#entries tr', { hasText: 'Adámek' }).click();
  await expect(page.locator('#en-det #ed-name')).toHaveText(/Adámek/);
  await expect(page.locator('#en-det')).toContainText('1990');
  await expect(page.locator('#en-lay')).toHaveClass(/open/);
  const first = await page.locator('#en-det #ed-name').textContent();
  await page.keyboard.press('ArrowUp');
  await expect(page.locator('#en-det #ed-name')).not.toHaveText(first);
  await page.click('#ed-edit');
  await expect(page.locator('#entry-form')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.locator('#entry-form')).toHaveCount(0);
  await page.keyboard.press('Escape');
  await expect(page.locator('#en-det')).toHaveCount(0);

  // nová přihláška (2.9.63 jako 0.21): zvláštní pole hledání v databázi; přihlášená osoba je označená a otevře svou přihlášku
  await page.click('#en-add');
  await page.fill('#pk-q', 'Erbe');
  await expect(page.locator('#pk-list [data-pk="Erbenová"]')).toContainText('už přihlášen');
  await page.click('#pk-list [data-pk="Erbenová"]');
  await expect(page.locator('#entry-form [name=last_name]')).toHaveValue('Erbenová');   // otevřená její přihláška
  await expect(page.locator('#pk-q')).toHaveCount(0);
  await page.locator('.sheet').getByRole('button', { name: 'Zrušit' }).click();
  await page.click('#en-add');
  await page.fill('#pk-q', 'Erbe');
  await page.click('#pk-new');                                                            // nikdo z nich – nový závodník
  await page.fill('#entry-form [name=first_name]', 'Zuzana');
  await page.fill('#entry-form [name=last_name]', 'Zelená');
  await page.selectOption('#entry-form [name=gender]', 'F');
  // 2.9.62 (jako 0.21): kategorie se přidělí sama podle pohlaví a věku, jde změnit ručně
  const catLabel = () => page.locator('#entry-form [name=category_id] option:checked').textContent();
  await page.fill('#entry-form [name=birth_year]', '2018');
  await expect.poll(catLabel).toBe('Děti – Dívky');
  await page.fill('#entry-form [name=birth_year]', '2001');
  await expect.poll(catLabel).toBe('Open – Ženy');
  await page.selectOption('#entry-form [name=category_id]', { label: 'Sport – Ženy' });
  await page.fill('#entry-form [name=birth_year]', '2000');
  await expect.poll(catLabel).toBe('Sport – Ženy');   // ruční volba zůstává
  await page.fill('#entry-form [name=birth_year]', '2001');
  await page.fill('#entry-form [name=club]', 'jbc');
  await page.selectOption('#entry-form [name=category_id]', { label: 'Open – Ženy' });
  await page.fill('#entry-form [name=bib]', '5');   // 5 už má Erbenová (Open – Ženy)
  await page.click('#entry-form [data-code=L]');
  await page.click('#entry-form [type=submit]');
  await expect(page.locator('#entry-form .err')).toContainText('Erbenová');
  await page.fill('#entry-form [name=bib]', '6');
  await page.check('#entry-form [name=consent_publish]');
  await page.click('#entry-form [type=submit]');
  await expect(page.locator('#entries tbody tr:not(.grp)')).toHaveCount(3);
  const row = page.locator('#entries tr', { hasText: 'Zelená' });
  await expect(row).toContainText('JBC SUP Club');   // klub přes alias „jbc“
  await expect(row.locator('.bib')).toHaveText('6');
  if (process.env.SHOT) await page.screenshot({ path: '/home/claude/out/v2-entries.png', fullPage: true });

  // odhlášení a obnovení
  await row.dblclick();
  await page.click('#en-cancel');
  await expect(page.locator('#entries tbody tr:not(.grp)')).toHaveCount(2);
  await page.click('#q-cancelled');
  await page.locator('#entries tr', { hasText: 'Zelená' }).dblclick();
  await page.click('#en-restore');
  await page.click('#q-all');
  await expect(page.locator('#entries tbody tr:not(.grp)')).toHaveCount(3);

  // nastavení závodu
  await page.click('[data-nav=settings]');
  await page.fill('#race-form [name=name_en]', 'JBC SUP Race 2027 EN');
  await page.click('#race-form [type=submit]');
  await expect(page.getByTestId('toast')).toContainText('Uloženo');
  await page.click('[data-set=access]');
  await expect(page.locator('#race-access')).toContainText('Olga');
  expect(errs).toEqual([]);
});

test('osoby: historie souhlasů a přihlášek; kluby: sloučení', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.click('nav.rail >> text=Závodníci');
  await page.fill('#p-q', 'adam');
  await expect(page.locator('#persons tbody tr')).toHaveCount(1);   // sloučená osoba z 0.21 je jedna
  await page.locator('#persons tbody tr').click();
  await expect(page.locator('#p-entries')).toContainText('JBC SUP Race 2027');
  await expect(page.locator('#p-consents')).toContainText('zveřejnění');
  await page.keyboard.press('Escape');

  await page.click('nav.rail >> text=Kluby');
  await page.locator('#clubs tr', { hasText: 'Kotva' }).click();
  await page.selectOption('[name=into]', { label: 'JBC SUP Club' });
  await page.click('#club-merge-go');
  await expect(page.locator('#clubs')).not.toContainText('Kotva');
  await expect(page.locator('#clubs tr', { hasText: 'JBC SUP Club' })).toContainText('kotva');
  expect(errs).toEqual([]);
});

test('stálá a vlastní startovní čísla (2.9.65)', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  // stálé číslo u závodníka
  await page.click('nav.rail >> text=Závodníci');
  await page.fill('#p-q', 'adámek');
  await expect(page.locator('#persons tbody tr')).toHaveCount(1);
  await page.locator('#persons tbody tr').first().click();
  await expect(page.locator('#person-form [name=last_name]')).toHaveValue('Adámek');
  await page.fill('#person-form [name=perm_open]', '12');
  await page.click('#person-form [type=submit]');
  await expect(page.locator('#persons tbody tr').first()).toContainText('O 12');
  // registrace: Adámek má číslo 5, ale stálé 12 → ⚠ a dlaždice
  await page.click('nav.rail >> text=Závody');
  await page.locator('#races tr', { hasText: 'JBC SUP Race 2027' }).click();
  await page.click('[data-nav=entries]');
  const adam = page.locator('#entries tr', { hasText: 'Adámek' });
  await expect(adam.locator('[data-bibwarn]')).toHaveAttribute('title', /12/);
  await expect(page.locator('#q-badbib')).toContainText('1');
  await adam.dblclick();
  await expect(page.locator('#perm-info')).toContainText('12');
  await page.fill('#entry-form [name=bib]', '12');
  await page.click('#entry-form [type=submit]');
  await expect(adam.locator('.bib')).toHaveText('12');
  await expect(page.locator('#entries [data-bibwarn]')).toHaveCount(0);
  await expect(page.locator('#q-badbib')).toHaveCount(0);
  // nastavení: čísla federace – rezervovaná stálá čísla; vlastní čísla s rozsahem Open – Ženy 100–199
  await page.click('[data-nav=settings]');
  await page.click('[data-set=bibs]');
  await expect(page.locator('#bibs-sets tr[data-set="Open – Muži"]')).toContainText('12');
  await page.check('[data-mode=own]');
  await page.fill('[name="from_Open – Ženy"]', '100');
  await page.fill('[name="to_Open – Ženy"]', '199');
  await page.click('#bibs-save');
  await expect(page.getByTestId('toast')).toContainText('Uloženo');
  await expect(page.locator('#bibs-sets tr[data-set="Open – Ženy"] td').last()).toContainText('2');   // Erbenová 5 a Zelená 6 mimo rozsah
  await page.click('[data-nav=entries]');
  await expect(page.locator('#entries tr', { hasText: 'Erbenová' }).locator('[data-bibwarn]')).toHaveAttribute('title', /100–199/);
  // zpět na čísla federace a Adámek jako dřív
  await page.click('[data-nav=settings]');
  await page.click('[data-set=bibs]');
  await page.check('[data-mode=fed]');
  await page.click('#bibs-save');
  await expect(page.getByTestId('toast')).toContainText('Uloženo');
  await page.click('[data-nav=entries]');
  await page.locator('#entries tr', { hasText: 'Adámek' }).dblclick();
  await page.check('#entry-form [name=perm_off]');
  await page.fill('#entry-form [name=bib]', '5');
  await page.click('#entry-form [type=submit]');
  await expect(page.locator('#entries tr', { hasText: 'Adámek' }).locator('.bib')).toHaveText('5');
  await expect(page.locator('#entries [data-bibwarn]')).toHaveCount(0);
  await page.click('#race-back');
  await page.click('nav.rail >> text=Závodníci');
  await page.fill('#p-q', 'adámek');
  await expect(page.locator('#persons tbody tr')).toHaveCount(1);
  await page.locator('#persons tbody tr').first().click();
  await expect(page.locator('#person-form [name=last_name]')).toHaveValue('Adámek');
  await page.fill('#person-form [name=perm_open]', '');
  await page.click('#person-form [type=submit]');
  await expect(page.locator('#persons tbody tr').first()).not.toContainText('O 12');
  expect(errs).toEqual([]);
});

test('nový závod se šablonou kategorií', async ({ page }) => {
  await login(page);
  await page.click('nav.rail >> text=Závody');
  await page.click('#race-add');
  await page.fill('#race-form [name=name]', 'Podzimní pohár');
  await page.fill('#race-form [name=date_from]', '2027-10-02');
  await page.click('#race-form [data-code=T]');   // vypnout Technical
  // 2.9.51: pořadatelé při založení – výchozí žádný; správce se přiřadí
  await expect(page.locator('#race-orgs')).toContainText('Bez pořadatele');
  await page.locator('#race-orgs label', { hasText: 'Petr Správce' }).locator('input').check();
  await page.click('#race-form [type=submit]');
  await expect(page.locator('header.topbar .ctx-name')).toContainText('Podzimní pohár');
  // 2.8.15: po založení se otevře průvodce nastavením
  await expect(page.locator('#wizard .wz-steps li')).toHaveText([/Závod/, /Rozjížďky/, /Long distance/, /Startovné/, /Přihlášky/, /Hotovo/]);
  await page.click('[data-nav=overview]');
  await expect(page.locator('#race-overview')).toContainText('Sprint 0Long distance 0');
  await expect(page.locator('[data-nav=technical]')).toHaveCount(0);
  await page.click('[data-nav=entries]');
  await page.click('#en-add');
  await page.selectOption('#entry-form [name=gender]', 'F');
  const opts = await page.locator('#entry-form [name=category_id] option').allTextContents();
  expect(opts).toEqual(['—', 'Děti – Dívky', 'Open – Ženy', 'Sport – Ženy', 'ParaSup – Ženy']);
});

test('nový závod bez pořadatele a smazání závodu (2.9.51)', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.click('nav.rail >> text=Závody');
  await page.click('#race-add');
  await page.fill('#race-form [name=name]', 'Ke smazání 2027');
  await page.fill('#race-form [name=date_from]', '2027-08-01');
  await page.click('#race-form [type=submit]');
  // bez pořadatele: správce vidí závod jako federace
  await expect(page.locator('#ro-note')).toBeVisible();
  await page.click('#ro-self');
  await page.click('#ask-ok');
  await expect(page.locator('#ro-note')).toHaveCount(0);
  // nový pořadatel → při prvním vstupu se otevře průvodce (2.9.53); počkat na něj, ať přesměrování nepřebije další klepnutí
  await expect(page).toHaveURL(/settings\/wizard$/);
  // 2.9.63: výběr osoby z databáze – jméno, ročník a pohlaví jen ke čtení, výběr jde zrušit
  await page.click('nav.rail [data-nav=entries]');
  await page.click('#en-add');
  await page.fill('#pk-q', 'Erbe');
  await page.click('#pk-list [data-pk="Erbenová"]');
  await expect(page.locator('#pk-picked')).toContainText('Erbenová');
  await expect(page.locator('#entry-form [name=last_name]')).toHaveAttribute('readonly', '');
  await expect(page.locator('#entry-form [name=gender]')).toBeDisabled();
  await expect(page.locator('#pk-q')).toHaveCount(0);
  await page.click('#pk-undo');
  await expect(page.locator('#entry-form [name=last_name]')).toHaveValue('');
  await expect(page.locator('#entry-form [name=last_name]')).not.toHaveAttribute('readonly', '');
  await expect(page.locator('#pk-q')).toBeVisible();
  await page.keyboard.press('Escape');
  await page.click('nav.rail [data-nav=settings]');
  await page.click('[data-set=race]');
  // 2.9.57 (jako 0.21): tlačítko → dialog s opsáním názvu, Smazat natrvalo jde až po správném názvu
  await page.click('#race-del');
  await page.fill('#race-delete [name=confirm_name]', 'Špatně');
  await expect(page.locator('#race-del-go')).toBeDisabled();
  await page.fill('#race-delete [name=confirm_name]', 'Ke smazání 2027');
  await expect(page.locator('#race-del-go')).toHaveClass(/danger/);
  await page.click('#race-del-go');
  await expect(page.locator('#races')).toBeVisible();
  await expect(page.locator('#races')).not.toContainText('Ke smazání 2027');
  expect(errs).toEqual([]);
});

test('průvodce nastavením nového závodu (2.8.15)', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.click('nav.rail >> text=Závody');
  await page.click('#race-add');
  await page.fill('#race-form [name=name]', 'Průvodce 2027');
  await page.fill('#race-form [name=date_from]', '2027-09-11');
  await page.locator('#race-orgs label', { hasText: 'Petr Správce' }).locator('input').check();
  await page.click('#race-form [type=submit]');
  const step = page.locator('.wz-card');
  await expect(step).toHaveAttribute('data-step', 'race');
  await page.fill('#race-form [name=place]', 'Lipno');
  // 2.9.59: para závod, štafeta a soutěž klubů jen zaškrtnutím
  await expect(page.locator('#race-events [data-code=R]')).toHaveCount(0);
  await page.check('#race-extras [name=x_para]');
  await page.check('#race-extras [name=x_relay]');
  await page.check('#race-extras [name=x_cup]');
  await page.click('#race-save');                                   // Uložit a pokračovat
  await expect(step).toHaveAttribute('data-step', 'heats');
  await expect(page.locator('nav a[href$="/relay"]')).toHaveCount(1);
  await expect(page.locator('nav a[href$="/cup"]')).toHaveCount(1);
  await expect(page.locator('nav a[href$="/para"]')).toHaveCount(1);
  await expect(page.locator('[data-wz-ev]')).toHaveCount(2);        // Sprint + Technical
  await page.click('#wz-next');
  await expect(step).toHaveAttribute('data-step', 'ld');
  const sel = page.locator('[data-wz-ev=L] select').nth(1);
  await sel.selectOption('3');
  await page.locator('[data-wz-ev=L] button[type=submit], [data-wz-ev=L] button:has-text("Uložit")').first().click();
  await expect(page.locator('[data-wz-ev=L] select').nth(1)).toHaveValue('3');
  await page.click('#wz-next');
  await expect(step).toHaveAttribute('data-step', 'fees');
  await page.click('#wz-next');
  await expect(step).toHaveAttribute('data-step', 'reg');
  await page.check('[name=reg_online]');
  await page.fill('[name=gdpr_org]', 'Klub Lipno');
  await page.fill('[name=gdpr_email]', 'info@lipno.cz');
  await page.fill('[name=gdpr_addr]', 'Lipno nad Vltavou 1');   // 2.9.56: výchozí zásady – sídlo správce (ostatní místa se doplní samy)
  await page.click('#reg-save');
  await expect(step).toHaveAttribute('data-step', 'done');
  await expect(page.locator('#wz-miss')).toContainText('Startovné');
  await expect(page.locator('#wz-miss')).not.toContainText('GDPR');
  await page.click('#wz-open');
  await expect(page.locator('#wz-reg')).toContainText('otevřené');
  await expect(page.locator('header.topbar')).toContainText('Přihlášky');
  await page.locator('#wz-miss a').click();                          // zpět na chybějící startovné
  await expect(step).toHaveAttribute('data-step', 'fees');
  await page.click('[data-wz=done]');
  await page.click('#wz-finish');
  await expect(page.locator('#race-overview')).toBeVisible();
  // kdykoli znovu z Nastavení
  await page.click('[data-nav=settings]');
  await page.click('.submenu >> text=Průvodce nastavením');
  await expect(page.locator('#wizard')).toBeVisible();
  expect(errs).toEqual([]);
});
