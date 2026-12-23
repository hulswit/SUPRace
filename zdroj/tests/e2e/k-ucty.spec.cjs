// 2.9.1: účty závodníků – nastavení e-mailů, nový účet, potvrzení odkazem, přehled, přihláška z účtu, souhlasy, správa účtů.
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };
const MAIL = path.join(__dirname, '../../.e2e-data/mail.log');
const lastLink = () => { const l = JSON.parse(fs.readFileSync(MAIL, 'utf8').trim().split('\n').pop()); return (l.text.match(/#\/(\w+\/[a-f0-9]{48})/) || [])[1]; };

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

test('e-maily v Nastavení, nový účet, přihláška z účtu, správa účtů', async ({ page, browser }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.goto('./administrace#org');
  await expect(page.locator('#mail-state')).toContainText('nejsou nastavené');
  await page.selectOption('#mail-form [name=transport]', 'log');
  await page.fill('#mail-form [name=from]', 'zavody@example.cz');
  await page.click('#mail-save');
  await expect(page.locator('#mail-state')).toContainText('jsou nastavené');

  // veřejný web: odkaz v hlavičce, nový účet
  const ctx = await browser.newContext();
  const q = await ctx.newPage();
  const errs2 = watchErrors(q);
  await q.goto('./zavod.php');
  await expect(q.locator('#acct-link')).toContainText('Přihlásit');
  await q.click('#acct-link');
  await expect(q.locator('#ac-login')).toBeVisible();
  await q.click('#ac-new');
  await q.fill('[name=first_name]', 'Uršula'); await q.fill('[name=last_name]', 'Účtová'); await q.fill('[name=birth_year]', '1988');
  await q.selectOption('[name=gender]', 'F'); await q.fill('[name=email]', 'ursula@example.cz');
  await q.fill('[name=password]', 'Ursula-heslo-1'); await q.fill('[name=password2]', 'Ursula-heslo-1');
  await q.click('#ac-create');
  await expect(q.locator('[name=consent_gdpr]').locator('xpath=../..')).toContainText('nutný souhlas');
  await q.check('[name=consent_gdpr]');
  await q.click('#ac-create');
  await expect(q.locator('#ac-signup-sent')).toContainText('ur••••@example.cz');
  await q.goto('./ucet.php#/' + lastLink());
  await expect(q.locator('#ac-name')).toContainText('Uršula Účtová');
  // 2.9.54: záložky jako 0.21 – souhlasy a fotka jsou v Moje údaje
  await expect(q.locator('#ac-tab-home')).toHaveClass(/on/);
  await expect(q.locator('#ac-mine')).toContainText('Přihlášky na závody');
  await q.click('#ac-tab-data');
  await expect(q.locator('#ac-person')).toContainText('Osobní údaje');
  // souhlas se zveřejněním
  await q.check('#ac-consents [name=c_publish]');
  await expect(q.locator('#ac-consents [name=c_publish]')).toBeChecked();
  // 2.9.47: fotka s výřezem a přiblížením (jako 0.21)
  await q.setInputFiles('#ac-file', require('path').join(__dirname, 'fixtures', 'foto.png'));
  await expect(q.locator('#pc-cv')).toBeVisible();
  await q.locator('#pc-zoom').fill('2');
  const cb = await q.locator('#pc-cv').boundingBox();
  await q.mouse.move(cb.x + cb.width / 2, cb.y + cb.height / 2); await q.mouse.down();
  await q.mouse.move(cb.x + cb.width / 2 + 40, cb.y + cb.height / 2 + 20, { steps: 4 }); await q.mouse.up();
  await q.click('#pc-save');
  await expect(q.locator('#pc')).toHaveCount(0);
  await expect(q.locator('#ac-img')).toBeVisible();
  // přihláška z účtu na otevřený závod (pokud nějaký je), jinak jen hlavička s jménem
  await q.goto('./zavod.php');
  await expect(q.locator('#acct-link')).toContainText('Uršula Účtová');
  // odhlášení a přihlášení heslem
  await q.goto('./ucet.php#/zabezpeceni');
  await expect(q.locator('#ac-hero .ac-photo img')).toBeVisible();
  await q.click('#ac-logout');
  await expect(q.locator('#ac-login')).toBeVisible();
  await q.fill('#ac-login [name=email]', 'ursula@example.cz'); await q.fill('#ac-login [name=password]', 'Ursula-heslo-1');
  await q.click('#ac-go');
  await expect(q.locator('#ac-name')).toContainText('Uršula Účtová');
  expect(errs2).toEqual([]);

  // správa: účet je v přehledu
  await page.goto('./administrace#accounts');
  await expect(page.locator('#ra-list [data-acc="ursula@example.cz"]')).toContainText('Účtová Uršula');
  expect(errs).toEqual([]);
  await ctx.close();
});

test('odkaz pro klub: vytvoření v nastavení závodu a stránka klubu (2.9.2)', async ({ page, browser }) => {
  const errs = watchErrors(page);
  await login(page);
  const st = async (fn, args) => page.evaluate(async ([fn, args]) => {
    const s = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': s.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error); return r.res;
  }, [fn, args]);
  const races = (await st('racesList', {})).filter(r => !r.external);
  const club = (await st('clubsList', {})).find(c => c.persons > 0);
  await page.goto(`./administrace#race/${races[0].id}/settings/links`);
  await expect(page.locator('#club-links')).toBeVisible();
  await page.fill('#cl-club', club.name);
  await page.click('#cl-create');
  const url = await page.locator('#cl-url').innerText();
  expect(url).toMatch(/klub\.php\?k=[a-f0-9]{48}$/);
  await expect(page.locator(`#club-links [data-link="${club.name}"]`)).toContainText('zatím nepoužit');
  const ctx = await browser.newContext();
  const q = await ctx.newPage();
  const errs2 = watchErrors(q);
  await q.goto('./' + url.slice(url.indexOf('klub.php')));
  await expect(q.locator('#club-link h1')).toContainText(club.name);
  await expect(q.locator('.club-race')).toHaveCount(1);
  expect(errs2).toEqual([]);
  await ctx.close();
  expect(errs).toEqual([]);
});

// 2.9.6: upozornění – přihláška z účtu → zvoneček pořadatele, záložka Upozornění v účtu, zpráva účastníkům
async function api(page, fn, args) {
  return page.evaluate(async ([fn, args]) => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': st.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error);
    return r.res;
  }, [fn, args]);
}
test('upozornění: zvoneček pořadatele, záložka v účtu závodníka, zpráva účastníkům (2.9.6)', async ({ page, browser }) => {
  const errs = watchErrors(page);
  await login(page);
  const race = await api(page, 'raceCreate', { name: 'Upozorňovací závod', date_from: '2031-06-01', status: 'reg', events: ['S'] });
  await api(page, 'raceRegSave', { race_id: race.id, reg_online: true, reg_until: '', consent_required: false, privacy_text: '', gdpr: [], disc_days: [],
    fees: { table: { Open: { 1: [300] } }, tiers: [], subs: [], per: [], member: 0, onsite: 0, default_pay: 'cash', account: '', iban_intl: '', swift: '', recipient: '', msg: '', vs_prefix: '', due: '' } });
  const me = await page.evaluate(async () => (await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json()).res.me.user.id);
  await api(page, 'raceAccess', { race_id: race.id, user_ids: [me] });
  await api(page, 'notifRemove', { what: 'all' });   // dřívější upozornění z jiných testů pryč

  const ctx = await browser.newContext();
  const q = await ctx.newPage();
  const errs2 = watchErrors(q);
  await q.goto('./ucet.php#/prihlaseni');
  await q.fill('#ac-login [name=email]', 'ursula@example.cz'); await q.fill('#ac-login [name=password]', 'Ursula-heslo-1');
  await q.click('#ac-go');
  await expect(q.locator('#ac-name')).toContainText('Uršula Účtová');
  const r = await q.evaluate(async (slug) => {
    const m = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'racerMe', args: {} }) })).json();
    const x = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': m.res.csrf }, body: JSON.stringify({ fn: 'racerEnter', args: { slug, entry: { category: 'Open', events: ['S'], pay_method: 'cash', consent_gdpr: true, consent_publish: true } } }) })).json();
    return x.ok ? 'ok' : x.error;
  }, race.slug);
  expect(r).toBe('ok');

  // pořadatel: zvoneček s počtem, v seznamu změna v registraci
  await page.reload();
  await expect(page.locator('#bell-n')).toHaveText('1');
  await page.click('#bell');
  await expect(page.locator('.belldrop #nt-list')).toContainText('Nová přihláška: Účtová Uršula');
  await expect(page.locator('.belldrop #nt-list')).toContainText('z účtu závodníka');
  await page.click('.belldrop .nt-item');
  await expect(page).toHaveURL(new RegExp(`#race/${race.id}/entries`));
  await expect(page.locator('#bell-n')).toHaveCount(0);

  // zpráva účastníkům
  await page.click('#ms-open');
  await expect(page.locator('#ms-count')).toContainText('Příjemců: 1');
  await page.fill('#ms [name=title]', 'Změna startu');
  await page.fill('#ms [name=text]', 'Start se posouvá na 10:30.');
  await page.click('#ms-send');
  await expect(page.locator('#ms-hist')).toContainText('Změna startu');

  // závodník: záložka Upozornění s počtem, přihláška i zpráva; smazat vše (potvrzení druhým klepnutím)
  await q.reload();
  await expect(q.locator('#ac-unread')).toHaveText('2');
  await q.click('#ac-tab-notif');
  await expect(q.locator('#nt-list')).toContainText('Přihláška přijata: Upozorňovací závod');
  await expect(q.locator('#nt-list')).toContainText('Upozorňovací závod: Změna startu');
  await expect(q.locator('#nt-prefs [data-pref=entry]')).toBeChecked();
  await q.uncheck('#nt-prefs [data-pref=new_race]');
  await q.click('#nt-dall');
  await expect(q.locator('#nt-dall')).toContainText('Opravdu');
  await q.click('#nt-dall');
  await expect(q.locator('#nt-list')).toHaveCount(0);
  await expect(q.locator('#ac-unread')).toHaveCount(0);
  expect(errs).toEqual([]);
  expect(errs2).toEqual([]);
  await ctx.close();
});

test('žádost o započítání do rankingu: formulář v účtu, schválení v administraci (2.9.14)', async ({ page, browser }) => {
  const errs = watchErrors(page);
  const ctx = await browser.newContext();
  const q = await ctx.newPage();
  const errs2 = watchErrors(q);
  await q.goto('./ucet.php#/prihlaseni');
  await q.fill('#ac-login [name=email]', 'ursula@example.cz'); await q.fill('#ac-login [name=password]', 'Ursula-heslo-1');
  await q.click('#ac-go');
  await expect(q.locator('#ac-name')).toContainText('Uršula Účtová');
  await q.click('#ac-tab-rank');
  await expect(q.locator('#rq')).toContainText('Žádosti o započítání do rankingu');
  await q.click('#rq-new');
  await q.fill('[name=rq_race]', 'Lago Maggiore SUP Race');
  const d = new Date(Date.now() - 7 * 86400000).toISOString().slice(0, 10);
  await q.fill('[name=rq_date]', d);
  await q.fill('[name=rq_place]', 'Locarno');
  await q.selectOption('[name=rq_disc]', 'L');
  await q.selectOption('[name=rq_cat]', 'Open');
  await q.fill('[name=rq_place_no]', '2');
  await q.fill('[name=rq_starters]', '14');
  await q.setInputFiles('#f-rq_file', { name: 'vysledky.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%vysledky\n') });
  await q.click('#rq-send');
  await expect(q.locator('#rq-list')).toContainText('Lago Maggiore SUP Race');
  await expect(q.locator('#rq-list')).toContainText('čeká na schválení');

  await login(page);
  await page.goto('./administrace#fed/ranking');
  await expect(page.locator('#rank-reqs')).toContainText('Účtová Uršula');
  await expect(page.locator('#rank-reqs')).toContainText('Lago Maggiore SUP Race');
  const dl = page.waitForEvent('download');
  await page.click('#rank-reqs [data-rr-file]');
  expect((await dl).suggestedFilename()).toBe('vysledky.pdf');
  await page.click('#rank-reqs [data-rr-ok]');
  await page.fill('[name=rr_country]', 'ITA');
  await page.fill('[name=rr_open]', '700');
  await page.click('#rr-approve');
  await expect(page.locator('#rank-reqs')).toContainText('Žádná otevřená žádost');

  await q.reload();
  await expect(q.locator('#rq-list')).toContainText('schváleno');
  await expect(q.locator('#rq-list')).toContainText('hodnota závodu 700');
  expect(errs).toEqual([]);
  expect(errs2).toEqual([]);
  await ctx.close();
});

test('hromadná přihláška klubu ze souboru přes odkaz pro klub (2.9.15)', async ({ page, browser }) => {
  const errs = watchErrors(page);
  await login(page);
  const race = await api(page, 'raceCreate', { name: 'Souborový závod', date_from: '2031-07-01', status: 'reg', events: ['S', 'L'] });
  await api(page, 'clubSave', { name: 'Souborový klub' });
  const link = await api(page, 'clubLinkCreate', { race_id: race.id, club: 'Souborový klub' });
  const ctx = await browser.newContext();
  const q = await ctx.newPage();
  const errs2 = watchErrors(q);
  await q.goto('./' + link.url.slice(link.url.indexOf('klub.php')));
  await q.click('.club-race [data-file]');
  await expect(q.locator('#club-file')).toBeVisible();
  await q.fill('[name=cf_text]', 'Příjmení\tJméno\tPohlaví\tRok narození\tKategorie\tDisciplíny\nSouborová\tAlena\tŽ\t1994\tOpen\tS, L\nSouborový\tBoris\tM\t\tOpen\tS\n');
  await q.click('#cf-preview');
  await expect(q.locator('#cf-rows tr')).toHaveCount(2);
  await expect(q.locator('#cf-rows tr').nth(0)).toContainText('přihlásit');
  await expect(q.locator('#cf-rows tr').nth(1)).toContainText('chyba');
  await q.check('[name=cf_consent]');
  await q.click('#cf-save');
  await expect(q.locator('.club-race [data-entry="Souborová Alena"]')).toBeVisible();
  // 2.9.55: po načtení je seznam přihlášených sbalený
  await q.reload();
  await expect(q.locator('.club-race .club-list summary')).toBeVisible();
  await expect(q.locator('.club-race [data-entry="Souborová Alena"]')).toHaveCount(0);
  await q.click('.club-race .club-list summary');
  await expect(q.locator('.club-race [data-entry="Souborová Alena"]')).toBeVisible();
  expect(errs).toEqual([]);
  expect(errs2).toEqual([]);
  await ctx.close();
});
