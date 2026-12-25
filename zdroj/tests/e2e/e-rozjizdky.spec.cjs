// 2.3.0: rozjížďky – nasazení podle plánu, zápis výsledků v administraci, další kolo, časomíra rozjížďky v telefonu (start, pořadí klepnutím, VRÁTIT, stav).
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };
let raceId = '';
let slug = '';
let pin = '';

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
/** Volání API z přihlášené stránky (příprava dat). */
async function api(page, fn, args) {
  return page.evaluate(async ([fn, args]) => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': st.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error);
    return r.res;
  }, [fn, args]);
}

test('administrace: nasazení, výsledky rozjížděk, další kolo, pořadí', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  const today = new Date().toISOString().slice(0, 10);
  const race = await api(page, 'raceCreate', { name: 'Sprint e2e', date_from: today, status: 'live', events: ['S'] });
  raceId = race.id; slug = race.slug;
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  for (let i = 1; i <= 10; i++) await api(page, 'entrySave', { race_id: raceId, person: { first_name: 'Muž' + i, last_name: 'Sprinter', gender: 'M' }, category_id: cat['Open – Muži'], events: ['S'], bib: i, seed: i });
  for (let i = 1; i <= 4; i++) await api(page, 'entrySave', { race_id: raceId, person: { first_name: 'Žena' + i, last_name: 'Sprinterka', gender: 'F' }, category_id: cat['Open – Ženy'], events: ['S'], bib: 20 + i, seed: i });
  pin = (await api(page, 'pinCreate', { race_id: raceId, label: 'Cíl', valid_from: Math.floor(Date.now() / 1000) - 60, valid_to: Math.floor(Date.now() / 1000) + 7200 })).pin;

  await page.goto('./administrace#race/' + raceId + '/heats');
  await expect(page.locator('[data-m=heats].on')).toBeVisible();   // 2.9.94: výchozí záložka Rozjížďky
  await page.click('[data-m=format]');
  await expect(page.locator('#hz-format')).toBeVisible();
  await page.fill('#hz-format [name=size]', '6');
  await page.click('#hz-format-save');
  await expect(page.getByTestId('toast')).toContainText('Uloženo');
  await expect(page.locator('[data-fgroup="Open – Muži"]')).toContainText('10 závodníků');
  await page.click('[data-m=heats]');
  await page.click('#hz-seed-all');
  await expect(page.getByTestId('toast')).toContainText('Nasazeno 14 závodníků');
  const heats = page.locator('[data-group="Open – Muži"] .hz-heat:not(.plan)');
  await expect(heats).toHaveCount(2);
  // výsledky obou rozjížděk: pořadí podle drah
  for (let h = 0; h < 2; h++) {
    await heats.nth(h).locator('[data-edit]').click();
    const rows = page.locator('#hz-res tbody tr');
    const n = await rows.count();
    // klepání v pořadí dojezdu (jako 0.21), časy do políček
    for (let i = 0; i < n; i++) {
      await rows.nth(i).locator('td').first().click();
      await rows.nth(i).locator('[name=time]').fill(`1:${String(10 + i).padStart(2, '0')}.0`);
    }
    await expect(page.locator('#hz-res-order')).toContainText('→');
    await page.click('#hz-res-save');
    await expect(page.locator('#hz-res')).toHaveCount(0);
  }
  await expect(heats.first().locator('.mk').first()).toBeVisible();
  // 2.8.19: odjeté rozjížďky tmavší, aktuální orámovaná
  await expect(heats.first()).toHaveClass(/done/);
  await expect(page.locator('.hz-heat.cur')).toHaveCount(1);
  await page.click('[data-advance="Open – Muži"]');
  await expect(page.getByTestId('toast')).toContainText('finále');
  await expect(page.locator('[data-group="Open – Muži"] .hz-colh', { hasText: 'Finále' })).toBeVisible();
  await page.click('[data-standings="Open – Muži"]');
  await expect(page.locator('#hz-standings')).toContainText('průběžné');
  // pohled podle harmonogramu: všechny jízdy disciplíny v pořadí
  await page.click('[data-view=sch]');
  await expect(page.locator('#hz-bysched .hz-heat').first()).toContainText('č. 1');
  // 2.8.16: tisk rozjížděk jako 0.21 – všechny / nedojeté / jedna, každá na vlastní list
  await page.evaluate(() => { window.__printed = 0; window.print = () => { window.__printed++; }; });
  await page.click('#hz-print');
  const total = await page.locator('#ph-one option').count();
  await expect(page.locator('#ph-all')).toContainText(`(${total})`);
  await expect(page.locator('#ph-open')).toContainText(`(${total - 2})`);   // dvě rozjížďky Open – Muži dojeté
  await page.click('#ph-open');
  await expect(page.locator('#printarea .ph-page')).toHaveCount(total - 2);
  await expect.poll(() => page.evaluate(() => window.__printed)).toBe(1);
  await page.click('#hz-print');
  await page.selectOption('#ph-one', { index: 0 });
  await page.click('#ph-one-go');
  await expect(page.locator('#printarea .ph-page')).toHaveCount(1);
  await expect(page.locator('#printarea .ph-page h2')).toContainText('č. 1');
  await expect(page.locator('#printarea thead')).toContainText('Pořadí v cíli');
  await page.locator('[data-print-one]').first().click();
  await expect(page.locator('#printarea .ph-page')).toHaveCount(1);
  expect(errs).toEqual([]);
});

test('časomíra rozjížďky: start, pořadí klepnutím, VRÁTIT, stav, další jízda', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 400, height: 860 }, hasTouch: true });
  const page = await ctx.newPage();
  const errs = watchErrors(page);
  await page.goto('casomira.php');
  await page.selectOption('#tm-login [name=race]', slug);
  await page.fill('#tm-login [name=pin]', pin);
  await page.click('#tm-login [type=submit]');
  // seznam jako 0.21: výběr jízdy, start, klepání v pořadí dojezdu, stav, uložit
  await page.click('#tm-title');
  await page.click('[data-view=heats]');
  await expect(page.locator('#tm-title')).toContainText('Rozjížďky');
  const opt = await page.locator('#th-sel option', { hasText: 'Open – Ženy' }).first().getAttribute('value');
  await page.selectOption('#th-sel', opt);
  await expect(page.locator('#th-rows .tm-hrow')).toHaveCount(4);
  await expect(page.locator('[data-tab=start]')).toHaveCount(0);
  await page.click('#th-start');
  // skutečné klepnutí prstem: zvednutí prstu po startu nesmí „kliknout“ na závodníka, který se objevil pod ním (2.8.7, jako 0.21.54)
  await page.tap('#tm-cd-go');
  await expect(page.locator('#th-clock')).toBeVisible();
  await page.waitForTimeout(700);
  await expect(page.locator('#th-rows .tm-hrow.on')).toHaveCount(0);
  await expect(page.locator('#tm-shield')).toHaveCount(0);
  // 2.8.10: čas bez čísla drží místo v dojezdu, číslo se přiřadí později
  await page.click('#th-free');
  await page.click('#th-rows [data-hr="23"]');
  await expect(page.locator('#th-order .freechip')).toHaveCount(1);
  await page.click('#th-save');   // nepřiřazený čas a závodníci bez výsledku → uložit nejde
  await expect(page.getByTestId('toast')).toContainText('Přiřaďte');
  await page.click('#th-order .freechip');
  await expect(page.locator('#th-frban')).toContainText('1. místo');
  await page.click('#th-rows [data-hr="21"]');
  await expect(page.locator('#th-order')).toContainText('21 → 23');
  await expect(page.locator('#th-order .freechip')).toHaveCount(0);
  await page.click('#th-free');
  await page.click('#th-order .freechip');
  await page.click('#th-frdel');
  await expect(page.locator('#th-order .freechip')).toHaveCount(0);
  await page.click('#th-clear');
  // 2.8.13: tlačítko Dojezd – velká verze (pamatuje se), klepnutí prstem zapíše jeden čas
  await expect(page.locator('#th-free')).toHaveText(/Dojezd/);
  await page.click('#th-fsize');
  await expect(page.locator('#th-finfs #th-free.th-free-big')).toBeVisible();   // 2.8.14: přes celé okno
  const box = await page.locator('#th-finfs').boundingBox();
  expect(box.width).toBeGreaterThan(380); expect(box.height).toBeGreaterThan(800);
  await page.tap('#th-free');
  await expect(page.locator('#th-order .freechip')).toHaveCount(1);
  await expect(page.locator('#th-free')).toContainText('2. místa');
  await page.click('#th-fsmall');
  await expect(page.locator('#th-finfs')).toHaveCount(0);
  await page.click('#th-clear');
  // 2.8.11: režim Přiřadit časy – klepnutí na závodníky dostávají časy bez čísla od prvního
  for (let k = 0; k < 3; k++) await page.click('#th-free');
  await page.click('#th-bulk');
  await expect(page.locator('#th-bkban')).toContainText('1. místo');
  await page.click('#th-rows [data-hr="22"]');
  await page.click('#th-rows [data-hr="24"]');
  await expect(page.locator('#th-order')).toContainText('22 → 24 →');
  await page.click('#th-bkundo');
  await expect(page.locator('#th-order .freechip')).toHaveCount(2);
  await page.click('#th-rows [data-hr="21"]');
  await expect(page.locator('#th-order')).toContainText('22 → 21 →');
  await page.click('#th-order .freechip');   // mazání i v režimu přiřazování
  await page.click('#th-frdel');
  await expect(page.locator('#th-bkban')).toHaveCount(0);   // poslední čas smazán → režim skončí
  await page.click('#th-clear');
  // 2.8.12: zrušení startu smaže i časy bez čísla; pak nový start
  await page.click('#th-free');
  await page.click('#th-rows [data-hr="22"]');
  await page.click('#th-cancel');
  await page.click('#th-cancel-go');
  await expect(page.locator('#th-start')).toBeVisible();
  // 2.9.19: přesné hodiny (cas.php) a dojezdy i bez startu z tohoto telefonu
  await expect(page.locator('#th-clockerr')).toContainText(/hodiny ±\d+ ms/, { timeout: 15000 });
  await expect(page.locator('#th-elsewhere')).toBeVisible();
  // 2.9.21: úloha telefonu – jen cíl (bez startu, Dojezd s Velké / Malé), jen start (bez zápisu dojezdů)
  await page.click('#th-role [data-role=fin]');
  await expect(page.locator('#th-start')).toHaveCount(0);
  await expect(page.locator('#th-wait')).toBeVisible();
  await expect(page.locator('#th-free')).toBeVisible();
  await expect(page.locator('#th-fsize')).toBeVisible();
  await page.click('#th-role [data-role=start]');
  await expect(page.locator('#th-start')).toBeVisible();
  await expect(page.locator('#th-free')).toHaveCount(0);
  await expect(page.locator('#th-save')).toHaveCount(0);
  await page.click('#th-role [data-role=both]');
  await expect(page.locator('#th-order .freechip')).toHaveCount(0);
  await expect(page.locator('#th-rows .tm-hrow.on')).toHaveCount(0);
  await page.click('#th-start');
  await page.tap('#tm-cd-go');
  await expect(page.locator('#th-clock')).toBeVisible();
  await page.waitForTimeout(700);
  await page.click('#th-rows [data-hr="23"]');
  await page.click('#th-rows [data-hr="21"]');
  await expect(page.locator('#th-order')).toContainText('23 → 21');
  await page.click('#th-undo');
  await expect(page.locator('#th-order')).not.toContainText('21');
  await page.click('#th-rows [data-hr="22"]');
  await page.click('#th-rows [data-hr="21"]');
  await page.click('#th-rows [data-hr="21"]');   // opětovné klepnutí zruší
  await page.click('#th-rows [data-hr="21"]');
  await page.click('[data-hst="24"]');
  await expect(page.locator('[data-hst="24"]')).toHaveText('DNS');
  await expect(page.locator('#th-order')).toContainText('23 → 22 → 21');
  await page.click('#th-save');
  await expect(page.getByTestId('toast')).toContainText('uložen');
  await expect(page.locator('#tm-net')).toHaveText('●');
  expect(errs).toEqual([]);
  await ctx.close();
});

test('administrace: výsledek z časomíry je vidět v pořadí', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.goto('./administrace#race/' + raceId + '/heats');
  await page.click('[data-standings="Open – Ženy"]');
  await expect(page.locator('#hz-standings tbody tr').first()).toContainText('Žena3');
  await expect(page.locator('#hz-standings')).not.toContainText('průběžné');
  expect(errs).toEqual([]);
});

test('administrace: živá aktualizace rozjížděk a zapamatovaný pohled (2.9.67)', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.goto('./administrace#race/' + raceId + '/sprint');
  await expect(page.locator('#live')).toContainText('živě');
  // pohled podle harmonogramu se pamatuje (adresa i prohlížeč)
  await page.click('[data-view=sch]');
  await expect(page).toHaveURL(/\/sprint\/harmonogram$/);
  await expect(page.locator('#hz-bysched')).toBeVisible();
  await page.goto('./administrace#race/' + raceId + '/overview');
  await page.goto('./administrace#race/' + raceId + '/sprint');
  await page.reload();
  await expect(page.locator('#hz-bysched')).toBeVisible();
  await expect(page.locator('#hz-follow')).toBeVisible();
  // změna odjinud (jiný uživatel / telefon) se objeví bez obnovení stránky
  const list = await api(page, 'entriesList', { race_id: raceId });
  const e = list.find(x => x.person.first_name === 'Muž1');
  await api(page, 'entrySave', { race_id: raceId, id: e.id, person: { first_name: 'Muž1', last_name: 'Živák', gender: 'M' }, category_id: e.category_id, events: e.events, bib: e.bib });
  await expect(page.locator('#hz-bysched')).toContainText('Živák', { timeout: 8000 });
  // zpět po kategoriích – také se pamatuje
  await page.click('[data-view=cat]');
  await expect(page).toHaveURL(/\/sprint\/kategorie$/);
  await page.goto('./administrace#race/' + raceId + '/sprint');
  await page.reload();
  await expect(page.locator('[data-group="Open – Muži"]')).toBeVisible();
  expect(errs).toEqual([]);
});

test('jednotný zápis výsledků: čísla z listu, potvrzení časomíry, long distance z papíru (2.8.17)', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  const today = new Date().toISOString().slice(0, 10);
  const race = await api(page, 'raceCreate', { name: 'Zápis e2e', date_from: today, status: 'live', events: ['S', 'L'] });
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  const ev = Object.fromEntries(race.events.map(e => [e.code, e.id]));
  for (let i = 1; i <= 4; i++) await api(page, 'entrySave', { race_id: race.id, person: { first_name: 'Z' + i, last_name: 'Zápisová', gender: 'M' }, category_id: cat['Open – Muži'], events: ['S', 'L'], bib: 40 + i, seed: i });
  await api(page, 'heatsFormatSave', { race_id: race.id, event_id: ev.S, base: { format: 'A', size: 2, fsize: 0, finals: 0, ll: 0, timed: false, style: 'bal', rounds: 3, para_runs: 3, min_races: 1, qrounds: 0, max_finals: 3 }, groups: [] });
  await api(page, 'heatsSeed', { race_id: race.id, event_id: ev.S });
  const hs = (await api(page, 'heatsState', { race_id: race.id })).heats[0];
  // druhá rozjížďka přijde z „časomíry“ (jiné zařízení) → čeká na potvrzení
  const s2 = hs.starts[1];
  await api(page, 'timingPush', { race_id: race.id, device: { id: '01JDEVZAP00000000000000000', name: 'Telefon' }, events: [{ id: '01J' + Array.from({ length: 23 }, () => '0123456789ABCDEFGHJKMNPQRSTVWXYZ'[Math.floor(Math.random() * 32)]).join(''), event_id: ev.S, type: 'result', start_id: s2.id, at_raw: Date.now(), offset: 0,
    data: { rows: s2.rows.map((r, i) => ({ id: r.id, place: i + 1, time: null, status: '' })), hold: 'close', note: 'fotofiniš' } }] });   // 2.9.68: „K potvrzení“
  await page.goto(`./administrace#race/${race.id}/results/zapis`);
  await expect(page.locator('#ze-heat')).toBeVisible();
  const bibs = await page.locator('#ze-rows tr').evaluateAll(trs => trs.map(t => t.getAttribute('data-bib')));
  expect(bibs).toHaveLength(2);
  await page.fill('#ze-input', '999');
  await page.press('#ze-input', 'Enter');
  await expect(page.locator('#ze-msg')).toContainText('999 v této jízdě není');
  await page.fill('#ze-input', `${bibs[1]} ${bibs[0]}`);
  await page.press('#ze-input', 'Enter');
  await expect(page.locator('#ze-msg')).toContainText(`${bibs[1]} → ${bibs[0]}`);
  await expect(page.locator('#ze-rows tr').first()).toHaveAttribute('data-bib', bibs[1]);
  await page.click('#ze-save');
  // další jízda = rozjížďka z časomíry k potvrzení
  await expect(page.locator('#ze-fromtiming')).toBeVisible();
  await expect(page.locator('#ze-fromtiming')).toContainText('těsný dojezd – fotofiniš');
  await expect(page.locator('#ze-save')).toContainText('Potvrdit');
  await page.click('#ze-save');
  await expect(page.getByTestId('toast')).toContainText('Potvrzeno');
  await expect(page.locator('#ze-waitn')).toHaveCount(0);
  await expect(page.locator('.ze-qi').first()).toContainText('zapsáno');
  // long distance z papíru: start vlny a časy čísly
  await page.click('[data-ze=ld1]');
  await expect(page.locator('#ze-nostart')).toBeVisible();
  const mid = new Date(); mid.setHours(0, 0, 1, 0);   // těsně po půlnoci nesmí start spadnout do včerejška
  const st = new Date(Math.max(Date.now() - 3600000, mid.getTime()));
  await page.fill('#ze-nostart input', [st.getHours(), st.getMinutes(), st.getSeconds()].map(x => String(x).padStart(2, '0')).join(':'));
  await page.click('#ze-start');
  await expect(page.locator('#ze-nostart')).toHaveCount(0);
  await page.fill('#ze-input', '42 41:30 41');
  await page.press('#ze-input', 'Enter');
  await expect(page.locator('#ze-msg')).toContainText('U čísla 41 chybí čas');
  await page.fill('#ze-input', '42 41:30 41 42:05');
  await page.press('#ze-input', 'Enter');
  await expect(page.locator('#ze-rows tbody tr').first()).toHaveAttribute('data-bib', '42');
  await expect(page.locator('#ze-rows tbody tr').first().locator('[name=time]')).toHaveValue('41:30');
  await page.locator('#ze-rows tr[data-bib="43"] [name=status]').click();
  await expect(page.locator('#ze-rows tr[data-bib="43"] [name=status]')).toHaveText('DNF');
  // veřejně hned (zápis v administraci je potvrzený)
  const pub = await (await page.request.post('api.php', { headers: { 'X-Sup': '2' }, data: { fn: 'publicRace', args: { slug: race.slug } } })).json();
  expect(pub.res.ld[0].rows.filter(r => r.state === 'done')).toHaveLength(3);
  expect(errs).toEqual([]);
});

test('formát jako 0.21: pravidla pro všechny, karty kategorií, schéma kol, zámek odjeté kategorie (2.8.25)', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  const today = new Date().toISOString().slice(0, 10);
  const race = await api(page, 'raceCreate', { name: 'Formát e2e', date_from: today, status: 'live', events: ['S'] });
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  const ev = race.events.find(e => e.code === 'S').id;
  for (let i = 1; i <= 20; i++) await api(page, 'entrySave', { race_id: race.id, person: { first_name: 'F' + i, last_name: 'Formátový', gender: 'M' }, category_id: cat['Open – Muži'], events: ['S'], bib: 100 + i, seed: i });
  for (let i = 1; i <= 6; i++) await api(page, 'entrySave', { race_id: race.id, person: { first_name: 'Ž' + i, last_name: 'Formátová', gender: 'F' }, category_id: cat['Open – Ženy'], events: ['S'], bib: 200 + i, seed: i });
  await page.goto(`./administrace#race/${race.id}/heats`);
  await page.click('[data-m=format]');   // 2.9.94: výchozí jsou Rozjížďky
  const men = page.locator('[data-fgroup="Open – Muži"]');
  await expect(men.locator('.planviz')).toBeVisible();
  // pravidlo pro všechny: Start max. 6
  await page.click('#pill-size');
  await page.fill('#fr-form [name=size]', '6');
  await page.click('#fr-save');
  await expect(page.locator('#pill-size')).toContainText('max. 6');
  // karta: finále jen A → vlastní nastavení, ↺ jako ostatní
  await men.locator('[data-fin="1"]').click();
  await expect(men).toContainText('vlastní nastavení');
  await men.locator('[data-reset]').click();
  await expect(men).not.toContainText('vlastní nastavení');
  // schéma kol: sloupce, vlastní počet, uložení hodnoty kategorie
  await men.locator('[data-scheme]').click();
  await expect(page.locator('#sc-cols .sch-col').first()).toContainText('20');
  await page.fill('#sc-n', '60');
  await expect(page.locator('#sc-cols .sch-col').first()).toContainText('60');
  await page.fill('#sc-n', '');
  await expect(page.locator('#sc-cols .sch-col').first()).toContainText('20');
  const before = await page.locator('#sc-cols .sch-col').first().locator('.sch-h').count();
  await page.fill('#sc [data-ek=size]', '4');
  await expect.poll(() => page.locator('#sc-cols .sch-col').first().locator('.sch-h').count()).toBeGreaterThan(before);
  await page.click('#sc-save');
  await page.getByRole('button', { name: 'Zavřít' }).last().click();
  await expect(men).toContainText('vlastní nastavení');
  // odjetá kategorie je zamčená; odemknutí jen po napsání SMAZAT
  await api(page, 'heatsSeed', { race_id: race.id, event_id: ev });
  const hs = (await api(page, 'heatsState', { race_id: race.id })).heats.find(h => h.id === ev);
  const s1 = hs.starts.find(s => s.grp === cat['Open – Ženy']);
  await api(page, 'timingPush', { race_id: race.id, device: { id: '01JDEVFMT00000000000000000', name: 'admin' }, events: [{ id: '01J' + Array.from({ length: 23 }, () => '0123456789ABCDEFGHJKMNPQRSTVWXYZ'[Math.floor(Math.random() * 32)]).join(''), event_id: ev, type: 'result', start_id: s1.id, at_raw: Date.now(), offset: 0,
    data: { rows: s1.rows.map((r, i) => ({ id: r.id, place: i + 1, time: null, status: '' })) } }] });
  await page.reload();
  await page.click('[data-m=format]');
  const women = page.locator('[data-fgroup="Open – Ženy"]');
  await expect(page.locator('#fm-lock')).toBeVisible();
  await expect(women.locator('[data-fin="1"]')).toBeDisabled();
  await women.locator('[data-unlock]').click();
  await expect(page.locator('#ul-ok')).toBeDisabled();
  await page.fill('#ul-in', 'SMAZAT');
  await page.click('#ul-ok');
  await expect(women.locator('[data-fin="1"]')).toBeEnabled();
  // 2.8.26: formát B – schéma kol se sloupci bodovaných kol a editorem kategorie; kategorie může dostat formát A
  await page.click('#pill-style');
  await page.click('#fr-save');
  await page.locator('#fm-bar').waitFor();
  await page.click('[data-m=format]').catch(() => {});
  await page.locator('details.card summary', { hasText: 'Další nastavení formátu' }).click();
  await page.selectOption('#hz-format [name=format]', 'B');
  await page.click('#hz-format-save');
  await expect(page.locator('#pill-rounds')).toBeVisible();
  await men.locator('[data-scheme]').click();
  await expect(page.locator('#sc-e')).toBeVisible();
  await expect(page.locator('#sc-cols .sch-col')).toHaveCount(4);
  await page.selectOption('#sc [data-ek=format]', 'A');
  await expect(page.locator('#sc-np')).toBeVisible();
  await page.click('#sc-save');
  await page.getByRole('button', { name: 'Zavřít' }).last().click();
  await expect(men.locator('.planviz')).toBeVisible();
  expect(errs).toEqual([]);
});

test('2.9.68: výsledek z telefonu platí hned, „K potvrzení“ výrazně v administraci; veřejně dráhy × neoficiální × pořadí', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  const today = new Date().toISOString().slice(0, 10);
  const race = await api(page, 'raceCreate', { name: 'Potvrzení e2e', date_from: today, status: 'live', events: ['S'] });
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  const ev = Object.fromEntries(race.events.map(e => [e.code, e.id]));
  for (let i = 1; i <= 6; i++) await api(page, 'entrySave', { race_id: race.id, person: { first_name: 'P' + i, last_name: 'Potvrzová', gender: 'M' }, category_id: cat['Open – Muži'], events: ['S'], bib: 60 + i, seed: i, consent_publish: true });
  await api(page, 'heatsFormatSave', { race_id: race.id, event_id: ev.S, base: { format: 'A', size: 2, fsize: 0, finals: 0, ll: 0, timed: false, style: 'bal', rounds: 3, para_runs: 3, min_races: 1, qrounds: 0, max_finals: 3 }, groups: [] });
  await api(page, 'heatsSeed', { race_id: race.id, event_id: ev.S });
  const hs = (await api(page, 'heatsState', { race_id: race.id })).heats[0];
  const [s1, s2] = hs.starts;
  const rid = () => '01J' + Array.from({ length: 23 }, () => '0123456789ABCDEFGHJKMNPQRSTVWXYZ'[Math.floor(Math.random() * 32)]).join('');
  const phone = (s, data) => api(page, 'timingPush', { race_id: race.id, device: { id: '01JDEVP0T00000000000000000', name: 'Telefon' },
    events: [{ id: rid(), event_id: ev.S, type: 'result', start_id: s.id, at_raw: Date.now(), offset: 0, data: { rows: s.rows.map((r, i) => ({ id: r.id, place: i + 1, time: null, status: '' })), ...data } }] });
  await phone(s1, {});                                   // Uložit → platí hned
  await phone(s2, { hold: 'protest', note: 'dráha 2' });  // K potvrzení
  const st = (await api(page, 'heatsState', { race_id: race.id })).heats[0].starts;
  expect(st[0].conf).toBe('ok');
  expect(st[1].conf).toBe('wait');
  expect(st[1].hold).toBe('protest');
  // veřejně: 1. rozjížďka pořadí, 2. neoficiální „1?“ s důvodem, 3. startovní dráhy
  await page.goto(`./zavod.php?z=${race.slug}&tab=heats`);
  const cards = page.locator('.hc');
  await expect(cards.nth(0).locator('.plc.fin.p1')).toHaveText('1.');
  await expect(cards.nth(1)).toHaveClass(/waiting/);
  await expect(cards.nth(1)).toContainText('protest');
  await expect(cards.nth(1).locator('.plc.prov').first()).toHaveText('1?');
  await expect(cards.nth(1)).not.toContainText('dráha 2');   // poznámka časoměřiče není veřejná
  await expect(cards.nth(2).locator('.plc.lane').first()).toHaveText('D1');
  await expect(cards.nth(2).locator('.hc-cap')).toHaveText('Startovní dráhy');
  // administrace: výrazná karta, lišta nahoře, počet u Výsledků, Potvrdit přímo na kartě
  await page.goto(`./administrace#race/${race.id}/sprint`);
  await expect(page.locator('[data-nav=results]')).toContainText('1');
  await expect(page.locator('#hz-waitbar')).toContainText('Čeká na potvrzení: 1');
  const w = page.locator(`[data-wait="${s2.name}"]`);
  await expect(w).toContainText('protest – dráha 2');
  await page.click(`[data-confirm="${s2.name}"]`);
  await expect(page.getByTestId('toast')).toContainText('Výsledek potvrzen');
  await expect(page.locator('#hz-waitbar')).toHaveCount(0);
  await expect(w).toHaveCount(0);
  expect((await api(page, 'heatsState', { race_id: race.id })).heats[0].starts[1].conf).toBe('ok');
  expect(errs).toEqual([]);
});

test('2.9.69: potvrzení rozjížďky v telefonu – upozornění všude, potvrdit jen pořadatel; foto finiš v telefonu', async ({ page, browser }) => {
  const errs = watchErrors(page);
  await login(page);
  const today = new Date().toISOString().slice(0, 10);
  const race = await api(page, 'raceCreate', { name: 'Telefon potvrzení e2e', date_from: today, status: 'live', events: ['S'] });
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  const ev = Object.fromEntries(race.events.map(e => [e.code, e.id]));
  for (let i = 1; i <= 4; i++) await api(page, 'entrySave', { race_id: race.id, person: { first_name: 'T' + i, last_name: 'Telefonová', gender: 'M' }, category_id: cat['Open – Muži'], events: ['S'], bib: 70 + i, seed: i });
  await api(page, 'heatsFormatSave', { race_id: race.id, event_id: ev.S, base: { format: 'A', size: 2, fsize: 0, finals: 0, ll: 0, timed: false, style: 'bal', rounds: 3, para_runs: 3, min_races: 1, qrounds: 0, max_finals: 3 }, groups: [] });
  await api(page, 'heatsSeed', { race_id: race.id, event_id: ev.S });
  const s2 = (await api(page, 'heatsState', { race_id: race.id })).heats[0].starts[1];
  const rid = () => '01J' + Array.from({ length: 23 }, () => '0123456789ABCDEFGHJKMNPQRSTVWXYZ'[Math.floor(Math.random() * 32)]).join('');
  await api(page, 'timingPush', { race_id: race.id, device: { id: '01JDEVTE100000000000000000', name: 'Telefon' },
    events: [{ id: rid(), event_id: ev.S, type: 'result', start_id: s2.id, at_raw: Date.now(), offset: 0, data: { rows: s2.rows.map((r, i) => ({ id: r.id, place: i + 1, time: null, status: '' })), hold: 'close', note: 'fotka' } }] });
  // pás foto finiše z aplikace k rozjížďce (bez videa)
  const W = 300;
  const b64 = await page.evaluate(w => { const c = document.createElement('canvas'); c.width = w; c.height = 120; const x = c.getContext('2d'); x.fillStyle = '#0369a1'; x.fillRect(0, 0, w, 120); x.fillStyle = '#ef4444'; x.fillRect(150, 30, 20, 60); return c.toDataURL('image/jpeg', 0.8).split(',')[1]; }, W);
  const st0 = Date.now() - 4000;
  await api(page, 'camAppStrip', { race_id: race.id, start_id: s2.id, mime: 'image/jpeg', b64, clip: { uid: 'app-E2ETEL0000000001', device: '📱 E2E', started_at: st0, ended_at: st0 + Math.round((W - 1) / 480 * 1000),
    frames: Array.from({ length: W }, (_, i) => Math.round(i / 480 * 1000) / 1000), fps: 480, width: 1280, height: 720, events: [st0 + 312] } });
  const now = Math.floor(Date.now() / 1000);
  const pin = (await api(page, 'pinCreate', { race_id: race.id, label: 'Cíl', valid_from: now - 60, valid_to: now + 86400 })).pin;
  // PIN časomíry: upozornění vidí, potvrdit nesmí
  const ctx = await browser.newContext({ viewport: { width: 400, height: 860 }, hasTouch: true });
  const ph = await ctx.newPage();
  const errs2 = watchErrors(ph);
  await ph.goto('casomira.php');
  await ph.selectOption('#tm-login [name=race]', race.slug);
  await ph.fill('#tm-login [name=pin]', pin);
  await ph.click('#tm-login [type=submit]');
  await expect(ph.locator('#th-waitbar')).toContainText('K potvrzení: 1');
  await ph.click('#th-waitbar');
  await expect(ph.locator('#th-cflist')).toContainText('Těsný dojezd – fotka');
  await expect(ph.locator('[data-cfgo]')).toHaveCount(0);
  await ph.click('[data-cfshow]');
  await expect(ph.locator('#th-cfban')).toContainText('Potvrdí pořadatel');
  await expect(ph.locator('#th-confirm')).toHaveCount(0);
  // foto finiš v telefonu: pás, průjezd, kurzor klepnutím, bez videa
  await ph.click('#th-cfff');
  await expect(ph.locator('#ff-img')).toBeVisible();
  await expect(ph.locator('#ff .ff-ev')).toHaveCount(1);
  await expect(ph.locator('#ff')).toContainText('Video zůstalo v telefonu');
  const t1 = await ph.locator('#ff-time').textContent();
  await ph.click('#ff-next');
  await ph.click('[aria-label="+10"]');
  await expect(ph.locator('#ff-time')).not.toHaveText(t1);
  await ph.click('[data-ffz="4"]');
  // 2.9.73: pás na celou výšku, otočení na šířku, zpět
  await ph.click('#ff-full');
  await expect(ph.locator('#ff-box.ff-full')).toBeVisible();
  await expect.poll(async () => (await ph.locator('#ff-img').boundingBox()).height).toBeGreaterThan(300);
  await ph.click('#ff-rot');
  await expect(ph.locator('#ff-box.ff-rot')).toBeVisible();
  const t2 = await ph.locator('#ff-time').textContent();
  await ph.locator('#ff-in').click({ position: { x: 5, y: 40 } });
  await expect(ph.locator('#ff-time')).not.toHaveText(t2);
  await ph.click('#ff-unfull');
  await expect(ph.locator('#ff-box.ff-full')).toHaveCount(0);
  await ph.click('#ff-close');
  // pořadatel v časomíře potvrdí
  await page.goto(`casomira.php?race=${race.id}`);
  await page.click('#th-waitbar');
  await page.click('[data-cfshow]');
  await page.click('#th-confirm');
  await expect(page.getByTestId('toast')).toContainText('potvrzena');
  await expect(page.locator('#th-waitbar')).toHaveCount(0);
  await expect.poll(async () => (await api(page, 'heatsState', { race_id: race.id })).heats[0].starts[1].conf).toBe('ok');
  // telefon s PINem: upozornění po obnovení zmizí
  await ph.click('#tm-net');
  await expect(ph.locator('#th-waitbar')).toHaveCount(0, { timeout: 15000 });
  // odhlášení a přihlášení účtem v časomíře
  await ph.click('#tm-title');
  await expect(ph.locator('#tm-who')).toContainText('PIN časomíry Cíl');
  const nav = ph.waitForEvent('load');
  await ph.click('#tm-logout');
  await nav;
  await expect(ph.locator('#tm-login')).toBeVisible();
  await ph.click('[data-lm=acct]');
  await ph.fill('#tm-login [name=email]', ADMIN.email);
  await ph.fill('#tm-login [name=password]', ADMIN.password);
  await ph.click('#tm-login [type=submit]');
  await expect(ph.locator('#tm-races')).toBeVisible();
  await ph.locator('#tm-races button', { hasText: 'Telefon potvrzení e2e' }).click();
  await ph.click('#tm-title');
  await expect(ph.locator('#tm-who')).toContainText('Přihlášen:');
  expect(errs).toEqual([]);
  expect(errs2).toEqual([]);
  await ctx.close();
});
