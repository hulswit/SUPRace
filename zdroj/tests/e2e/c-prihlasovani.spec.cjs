// 2.1.2: nastavení přihlašování a ceníku, veřejná přihláška (cs/en, startovné, QR platba), hromadné úpravy, přidělení čísel.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };
let regUrl = '';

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
async function openRace(page) {
  await page.click('nav.rail >> text=Závody');
  await page.locator('#races tr', { hasText: 'JBC SUP Race 2027' }).click();
}

test('nastavení přihlašování a ceníku', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await openRace(page);
  await page.click('[data-nav=settings]');
  // 2.9.53: den konání disciplín je ve formuláři závodu (pod disciplínami), ne v Přihláškách
  await page.click('[data-set=race]');
  await page.selectOption('#race-form [name=day_L]', '2');   // long distance druhý den → ceník pro 1 a 2 dny
  await page.click('#race-save');
  await expect(page.getByTestId('toast')).toContainText('Uloženo');
  await page.click('[data-set=reg]');
  await expect(page.locator('#reg-form [name=day_L]')).toHaveCount(0);
  // 2.9.56: výchozí zásady jako v 0.21 (závod má přihlášky zapnuté, proto se nepředvyplnily) – vložit tlačítkem, údaje správce doplnit
  await expect(page.locator('#reg-form [name=privacy_text]')).toHaveValue('');
  await page.click('#priv-def');
  await expect(page.locator('#reg-form [name=privacy_text]')).toHaveValue(/Správcem vašich osobních údajů je \[\*\*\*NÁZEV POŘADATELE/);
  await page.fill('#reg-form [name=gdpr_org]', 'JBC SUP & SURF z.s.');
  await page.fill('#reg-form [name=gdpr_addr]', 'Lipno 1');
  await page.click('#priv-fill');
  await expect(page.locator('#reg-form [name=privacy_text]')).toHaveValue(/Správcem vašich osobních údajů je JBC SUP & SURF z\.s\., se sídlem Lipno 1/);
  await expect(page.locator('#priv-missing')).toContainText('e-mail@organizatora.cz');
  await page.check('#reg-form [name=reg_online]');
  await page.check('#reg-form [name=consent_required]');
  await page.fill('#reg-form [name=gdpr_org]', 'JBC SUP & SURF z.s.');
  await page.fill('#reg-form [name=privacy_text]', 'Údaje zpracováváme pro účely závodu.');
  await page.fill('#fee-table [data-cell="Open|1|0"]', '400');
  await page.fill('#fee-table [data-cell="Open|2|0"]', '600');
  // 2.9.53: startovné i v eurech – předvyplnění z Kč (kurz 25) a vlastní IBAN
  await page.check('#reg-form [name=eur_on]');
  await page.click('#eur-fill');
  await expect(page.locator('#fee-table-eur [data-cell="Open|1|0"]')).toHaveValue('16');
  await page.fill('#fee-table-eur [data-cell="Open|2|0"]', '25');
  await page.fill('#reg-form [name=eur_account]', 'CZ65 0800 0000 1920 0014 5399');
  await page.fill('#reg-form [name=account]', '12345');
  await page.click('#reg-form [type=submit]');
  await expect(page.locator('#reg-form .err')).toContainText('Číslo účtu');
  await page.fill('#reg-form [name=account]', '2603425795/2010');
  await page.fill('#reg-form [name=vs_prefix]', '327');
  await page.fill('#reg-form [name=recipient]', 'JBC SUP & SURF');
  await page.fill('#reg-form [name=msg]', 'Startovne JSR');
  await page.selectOption('#reg-form [name=default_pay]', 'online');
  await page.click('#reg-form [type=submit]');
  await expect(page.getByTestId('toast')).toContainText('Uloženo');
  regUrl = await page.locator('#reg-link').getAttribute('href');
  expect(regUrl).toContain('zavod.php?z=jbc-2027&tab=reg');
  expect(errs).toEqual([]);
});

test('veřejná přihláška: startovné, souhlasy, potvrzení s QR platbou; anglicky', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 420, height: 900 } });
  const page = await ctx.newPage();
  const errs = watchErrors(page);
  await page.goto(regUrl);
  await expect(page.locator('h1')).toContainText('JBC SUP Race 2027');
  await page.fill('#reg [name=first_name]', 'Lucie');
  await page.fill('#reg [name=last_name]', 'Veselá');
  await page.selectOption('#reg [name=gender]', 'F');
  await page.fill('#reg [name=birth_year]', '1995');
  await page.fill('#reg [name=email]', 'lucie@example.cz');
  await page.fill('#reg [name=club]', 'jbc');
  await page.selectOption('#reg [name=category]', 'Open');
  await page.click('#reg-events [data-code=S]');
  await page.click('#reg-events [data-code=L]');
  await expect(page.locator('#reg-fee')).toContainText('600');
  // 2.9.53: měna – cizinec dostane eura, česká národnost koruny; ruční volba platí
  await page.fill('#reg [name=nation]', 'SVK');
  await expect(page.locator('#reg-cur [value=EUR]')).toBeChecked();
  await expect(page.locator('#reg-fee')).toContainText('25 €');
  await page.fill('#reg [name=nation]', 'CZE');
  await expect(page.locator('#reg-cur [value=CZK]')).toBeChecked();
  await expect(page.locator('#reg-fee')).toContainText('600');
  // bez souhlasu nejde
  await page.click('#reg [type=submit]');
  await expect(page.locator('#reg .err').first()).toContainText('souhlas');
  await page.check('#reg [name=consent_gdpr]');
  await page.check('#reg [name=consent_publish]');
  await page.click('#reg [type=submit]');
  await expect(page.locator('#reg-done')).toContainText('Přihláška přijata');
  await expect(page.locator('#reg-vs')).toHaveText(/^327\d{4}$/);
  await expect(page.locator('#reg-pay .qr svg')).toBeVisible();
  if (process.env.SHOT) await page.screenshot({ path: '/home/claude/out/v2-reg-done.png', fullPage: true });
  // anglicky
  await page.goto(regUrl + '&lang=en');
  await expect(page.locator('#reg')).toContainText('Year of birth');
  await expect(page.locator('#reg [name=gender] option[value=F]')).toHaveText('female');
  // 2.9.45: přihláška je záložka webu závodu; dřívější samostatná adresa dál funguje
  await expect(page.locator('[data-tab=reg][aria-selected=true]')).toBeVisible();
  await page.goto('./prihlaska.php?z=jbc-2027');
  await expect(page.locator('.reghead h1')).toContainText('JBC SUP Race 2027');
  await expect(page.locator('#reg [name=first_name]')).toBeVisible();
  if (process.env.SHOT) await page.screenshot({ path: '/home/claude/out/v2-reg-form.png', fullPage: true });
  expect(errs).toEqual([]);
  await ctx.close();
});

test('pořadatel: nová přihláška z webu se startovným, hromadně zaplaceno, přidělení čísel', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await openRace(page);
  await page.click('[data-nav=entries]');
  const row = page.locator('#entries tr', { hasText: 'Veselá' });
  await expect(row).toContainText('600');
  await expect(row).toContainText('JBC SUP Club');
  await expect(row.locator('.bib')).toHaveText('–');
  await row.locator('input[type=checkbox]').check();
  await page.locator('#entries tr', { hasText: 'Erbenová' }).locator('input[type=checkbox]').check();
  await expect(page.locator('#en-bulk')).toContainText('Vybráno: 2');
  await page.click('#en-bulk >> text=Zaplaceno');
  await expect(page.getByTestId('toast')).toContainText('Upraveno přihlášek: 2');
  await page.click('#en-bibs');
  await expect(page.getByTestId('toast')).toContainText('Přiděleno čísel');
  await expect(page.locator('#entries tr', { hasText: 'Veselá' }).locator('.bib')).not.toHaveText('–');
  await page.locator('#entries tr', { hasText: 'Veselá' }).dblclick();
  await expect(page.locator('#entry-fee')).toContainText('Open, 2 dny');
  await expect(page.locator('#entry-form [name=vs]')).toHaveAttribute('placeholder', /^327\d{4}$/);
  expect(errs).toEqual([]);
});
