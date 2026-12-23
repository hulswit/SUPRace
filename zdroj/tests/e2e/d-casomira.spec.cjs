// 2.2.0: long distance – PIN časomíry, mobilní časomíra (start vlny, cíl číslem i dlaždicí, VRÁTIT, čas bez čísla, bez signálu), ukončení, výsledky v administraci.
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };
let pin = '';

function watchErrors(page) {
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  page.on('console', m => { if (m.type() === 'error' && !/status of [45]\d\d|Failed to fetch|ERR_INTERNET_DISCONNECTED/.test(m.text())) errs.push(m.text()); });
  return errs;
}
async function adminLd(page) {
  await page.goto('./administrace');
  await page.fill('[name=email]', ADMIN.email);
  await page.fill('[name=password]', ADMIN.password);
  await page.click('#login [type=submit]');
  await expect(page.locator('header.topbar')).toBeVisible();
  await page.click('nav.rail >> text=Závody');
  await page.locator('#races tr', { hasText: 'JBC SUP Race 2027' }).click();
  await page.click('[data-nav=ld]');
}

/** 2.9.51: potvrzení jsou v designu aplikace (#ask) – automaticky potvrdit (dřív page.on('dialog', accept)). */
async function autoAsk(page) {
  await page.addInitScript(() => {
    new MutationObserver(() => { const b = document.querySelector('#ask-ok'); if (b && !b.dataset.auto) { b.dataset.auto = '1'; setTimeout(() => b.click(), 0); } })
      .observe(document, { childList: true, subtree: true });
  });
}

test('administrace: vlny a PIN časomíry (zobrazí se jen jednou)', async ({ page }) => {
  const errs = watchErrors(page);
  await adminLd(page);
  await expect(page.locator('[data-ld=L]')).toBeVisible();
  // 2.9.50: PINy ani odkaz na časomíru už nejsou v Long distance – odkaz je v Přehledu, PINy v Nastavení → PINy
  await expect(page.locator('#pins')).toHaveCount(0);
  await expect(page.locator('#ld-link')).toHaveCount(0);
  await page.click('[data-nav=overview]');
  await expect(page.locator('#ov-timing a.primary')).toHaveAttribute('href', /casomira\.php\?race=/);
  await page.click('#ov-timing a[href$="/settings/pins"]');
  await page.click('#pin-add');
  await page.fill('.sheet [name=label]', 'Cíl – Jana');
  await page.click('#pin-save');
  pin = (await page.locator('#pin-value').textContent()).trim();
  expect(pin).toMatch(/^\d{6}$/);
  await page.click('.sheet >> text=Hotovo');
  await expect(page.locator('#pins [data-pin="Cíl – Jana"]')).toBeVisible();
  await expect(page.locator('#pins')).not.toContainText(pin);
  // 2.9.46: PIN jde znovu zobrazit
  await page.click('#pins [data-show="Cíl – Jana"]');
  await expect(page.locator('#pins [data-pin="Cíl – Jana"] [data-pinval]')).toHaveText(pin);
  // vlastní PIN 4–6 číslic, druh Správa závodu
  await page.click('#pin-add');
  await page.selectOption('.sheet [name=kind]', 'manage');
  await page.fill('.sheet [name=pin]', '12');
  await page.click('#pin-save');
  await expect(page.locator('.sheet .err')).toContainText('4 až 6');
  await page.fill('.sheet [name=pin]', '4321');
  await page.click('#pin-save');
  await expect(page.locator('#pin-value')).toHaveText('4321');
  await page.click('.sheet >> text=Hotovo');
  await expect(page.locator('#pins [data-pin="Správa závodu"]')).toContainText('Správa závodu');
  await expect(page.locator('#pin-manage-url a')).toHaveAttribute('href', /administrace#pin\/jbc-2027$/);
  expect(errs).toEqual([]);
});

test('PIN správy závodu: administrace jen tohoto závodu (2.9.46)', async ({ browser }) => {
  const ctx = await browser.newContext();
  const page = await ctx.newPage();
  const errs = watchErrors(page);
  await page.goto('./administrace#pin/jbc-2027');
  await expect(page.locator('#login-pin')).toBeVisible();
  await expect(page.locator('#login-pin [name=race]')).toHaveValue('jbc-2027');
  await page.fill('#login-pin [name=pin]', pin);   // PIN časomíry do administrace nepustí
  await page.click('#login-pin [type=submit]');
  await expect(page.locator('#login-pin [role=alert]')).toBeVisible();
  await page.fill('#login-pin [name=pin]', '4321');
  await page.click('#login-pin [type=submit]');
  await expect(page.locator('header.topbar')).toBeVisible();
  await expect(page).toHaveURL(/#race\//);
  await expect(page.locator('.ctx-name')).toContainText('JBC SUP Race 2027');
  await expect(page.locator('#race-back')).toHaveCount(0);
  await expect(page.locator('#bell')).toHaveCount(0);
  await page.click('[data-nav=entries]');
  await expect(page.locator('#entries tbody tr').first()).toBeVisible();
  // jinam se nedostane
  await page.goto('./administrace#races');
  await expect(page).toHaveURL(/#race\//);
  // PINy: PIN správy nezobrazí ani nesmaže, PIN časomíry ano
  await page.click('[data-nav=settings]');
  await page.click('[data-set=pins]');
  await expect(page.locator('#pins [data-pin="Správa závodu"] [data-show]')).toHaveCount(0);
  await expect(page.locator('#pins [data-pin="Správa závodu"]')).toContainText('přihlášeni jím');
  await page.click('#pins [data-show="Cíl – Jana"]');
  await expect(page.locator('#pins [data-pin="Cíl – Jana"] [data-pinval]')).toHaveText(pin);
  await page.click('#umenu');
  await page.click('#logout');
  await expect(page.locator('#login')).toBeVisible();
  expect(errs).toEqual([]);
  await ctx.close();
});

test('mobilní časomíra: PIN, start vlny, cíl, VRÁTIT, čas bez čísla, bez signálu, ukončení', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 400, height: 860 }, hasTouch: true });
  const page = await ctx.newPage();
  const errs = watchErrors(page);
  await page.goto('casomira.php');
  await page.selectOption('#tm-login [name=race]', 'jbc-2027');
  await page.fill('#tm-login [name=pin]', '000000');
  await page.click('#tm-login [type=submit]');
  await expect(page.locator('#tm-login [role=alert]')).toBeVisible();
  await page.fill('#tm-login [name=pin]', pin);
  await page.click('#tm-login [type=submit]');
  await expect(page.locator('.tm-tabs')).toBeVisible();

  // start: potvrzení klepnutím na velké START
  await page.click('[data-tab=start]');
  await page.click('[data-start="1"]');
  await expect(page.locator('#tm-cd')).toBeVisible();
  await page.tap('#tm-cd-go');
  await expect(page.locator('#tm-cd')).toHaveCount(0);
  await page.waitForTimeout(700);
  await expect(page.locator('#tm-shield')).toHaveCount(0);
  await expect(page.locator('#tm-disp .muted')).toBeVisible();   // klepnutí po startu neprošlo na klávesnici pod prstem
  // po startu poslední vlny se časomíra přepne na Cíl (jako 0.21)
  await expect(page.locator('[data-tab=fin][aria-selected=true]')).toBeVisible();
  await page.click('[data-tab=start]');
  await expect(page.locator('[data-wave="1"].on')).toBeVisible();
  await expect(page.locator('#tm-net')).toHaveText('●');

  // cíl číslem z klávesnice → upozornění s VRÁTIT
  await page.click('[data-tab=fin]');
  const tiles = page.locator('#tm-tiles .tm-tile');
  const before = await tiles.count();
  expect(before).toBeGreaterThan(1);
  const bib = await page.locator('#tm-tiles .tm-tile:not([data-tile=""])').first().getAttribute('data-tile');
  for (const d of bib) await page.click(`.tm-keys [data-k="${d}"]`);
  await page.click('.tm-keys [data-k=fin]');
  const toast = page.getByTestId('toast');
  await expect(toast.locator('button', { hasText: 'VRÁTIT' })).toBeVisible();
  await expect(tiles).toHaveCount(before - 1);
  await toast.locator('button', { hasText: 'VRÁTIT' }).click();
  await expect(page.getByTestId('toast')).toContainText('Vráceno');
  await expect(tiles).toHaveCount(before);

  // čas bez čísla → přiřadit klepnutím na dlaždici
  await page.click('#tm-blank');
  await expect(page.locator('#tm-free [data-free]')).toHaveCount(1);
  await page.locator('#tm-free [data-free]').click();
  await expect(page.locator('#tm-disp')).toContainText('přiřadit');
  await tiles.first().click();
  await expect(page.locator('#tm-free [data-free]')).toHaveCount(0);
  await expect(tiles).toHaveCount(before - 1);

  // bez signálu: zápis čeká v telefonu, po připojení odejde sám
  await ctx.setOffline(true);
  await tiles.first().click();
  await expect(page.getByTestId('toast')).toContainText('Uloženo v telefonu');
  await expect(page.locator('#tm-net')).toHaveText('⏳ 1');
  await expect(tiles).toHaveCount(before - 2);
  await ctx.setOffline(false);
  await expect(page.locator('#tm-net')).toHaveText('●', { timeout: 15000 });

  // výsledky + penalizace z akční nabídky
  await page.click('[data-tab=res]');
  await expect(page.locator('#tm-res .tm-rrow')).toHaveCount(2);
  await page.locator('#tm-res .tm-rrow').first().click();
  await page.fill('#tm-act [name=pen]', '30');
  await page.locator('#tm-act .row', { has: page.locator('[name=pen]') }).locator('button').click();
  await expect(page.locator('#tm-res .tm-pen')).toContainText('+30 s');

  // ukončení: zbytek na trati DNF
  await page.click('[data-tab=start]');
  await page.click('#tm-close');
  await page.click('#tm-conf-go');
  await expect(page.locator('.banner.good')).toBeVisible();
  // 2.9.53: po ukončení čas stojí
  await expect(page.locator('#tm-big')).toHaveClass(/stopped/);
  const t1 = await page.locator('#tm-big').textContent();
  await page.waitForTimeout(1500);
  await expect(page.locator('#tm-big')).toHaveText(t1);
  await expect(page.locator('.tm-run').first()).toHaveClass(/stopped/);
  await page.click('[data-tab=res]');
  await expect(page.locator('#tm-res')).toContainText('DNF');
  expect(errs).toEqual([]);
  await ctx.close();
});

test('administrace: výsledky long distance', async ({ page }) => {
  const errs = watchErrors(page);
  await adminLd(page);
  await expect(page.locator('[data-ld=L] .badge').first()).toContainText('ukončeno');
  await expect(page.locator('[data-ld=L] tr[data-lc]').first()).toBeVisible();
  await expect(page.locator('[data-ld=L]')).toContainText('+30 s');
  expect(errs).toEqual([]);
});

test('long distance v administraci bez telefonu: start, cíl číslem, jen čas, přiřazení, úprava, ukončení (2.8.20)', async ({ page }) => {
  const errs = watchErrors(page);
  await autoAsk(page);
  await adminLd(page);
  const api = (fn, args) => page.evaluate(async ([fn, args]) => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': st.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error);
    return r.res;
  }, [fn, args]);
  const race = await api('raceCreate', { name: 'LD admin e2e', date_from: new Date().toISOString().slice(0, 10), status: 'live', events: ['L'] });
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  for (const [n, bib] of [['Alfa', 71], ['Beta', 72], ['Gama', 73]])
    await api('entrySave', { race_id: race.id, person: { first_name: n, last_name: 'Pádlo', gender: 'M' }, category_id: cat['Open – Muži'], events: ['L'], bib });
  await page.goto(`./administrace#race/${race.id}/ld`);
  const lc = page.locator('#lc-L');
  await lc.locator('[data-start="1"]').click();
  await expect(lc.locator('.lc-wave.on .lc-clock')).toBeVisible();
  // cíl číslem
  await page.fill('#lc-no', '72');
  await page.press('#lc-no', 'Enter');
  await expect(lc.locator('tr[data-lc="72"]')).toContainText('1.');
  await expect(page.locator('#lc-last')).toContainText('Pádlo');
  // jen čas → přiřazení
  await page.click('#lc-blank');
  await expect(page.locator('#lc-free .lc-chip')).toHaveCount(1);
  await page.locator('#lc-free').getByRole('button', { name: 'Přiřadit' }).click();
  await page.fill('#lc-asno', '71');
  await page.locator('#lc-asform [type=submit]').click();
  await expect(page.locator('#lc-free')).toHaveCount(0);
  await expect(lc.locator('tr[data-lc="71"]')).toContainText('2.');
  // 🏁 v řádku a úprava: DNF + penalizace
  await lc.locator('[data-fk="73"]').click();
  await expect(lc.locator('tr[data-lc="73"]')).toContainText('3.');
  await lc.locator('[data-row="72"]').click();
  await page.locator('#lc-row [data-padd="30"]').click();
  await expect(lc.locator('tr[data-lc="72"]')).toContainText('+30 s');
  await lc.locator('[data-row="73"]').click();
  await page.click('#lc-st [data-v=DNF]');
  await page.click('#lc-row-save');
  await expect(lc.locator('tr[data-lc="73"]')).toContainText('DNF');
  // ukončení
  await page.click('#lc-close');
  await expect(page.locator('#lc-reopen')).toBeVisible();
  // veřejně hned (zápis v administraci je potvrzený)
  const pub = await (await page.request.post('api.php', { headers: { 'X-Sup': '2' }, data: { fn: 'publicRace', args: { slug: race.slug } } })).json();
  expect(pub.res.ld[0].closed).toBe(true);
  expect(pub.res.ld[0].rows.filter(r => r.state === 'done')).toHaveLength(3);
  expect(errs).toEqual([]);
});

test('para závod: para long samostatně – v Long distance jen hlavní long, v Para vlastní start, cíl a ukončení (2.8.21)', async ({ page }) => {
  const errs = watchErrors(page);
  await autoAsk(page);
  await adminLd(page);
  const api = (fn, args) => page.evaluate(async ([fn, args]) => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': st.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error);
    return r.res;
  }, [fn, args]);
  const race = await api('raceCreate', { name: 'Para LD e2e', date_from: new Date().toISOString().slice(0, 10), status: 'live', events: ['L'] });
  await api('paraCfgSave', { race_id: race.id, mode: 'race', discs: null, runs: { S: 2, T: 2 }, factors: { PD1: 0.7, PD2: 0.8, PD3: 0.9, PD4: 1 } });
  const cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  for (const [n, c, bib, pd] of [['Hlavní', 'Open – Muži', 81, ''], ['Parista', 'ParaSup – Muži', 82, 'PD2']])
    await api('entrySave', { race_id: race.id, person: { first_name: n, last_name: 'Pádlo', gender: 'M', para_class: pd }, category_id: cat[c], events: ['L'], bib });
  // Long distance: jen hlavní long, odkaz na Para
  await page.goto(`./administrace#race/${race.id}/ld`);
  await expect(page.locator('#ld-para-note')).toBeVisible();
  const lc = page.locator('#lc-L');
  await expect(lc.locator('tr[data-lc="81"]')).toHaveCount(1);
  await expect(lc.locator('tr[data-lc="82"]')).toHaveCount(0);
  await expect(lc.locator('[data-start]')).toHaveCount(1);
  await lc.locator('[data-start]').click();
  await page.fill('#lc-no', '82');
  await page.press('#lc-no', 'Enter');   // para číslo v hlavním longu se nepřiřadí
  await expect(page.locator('#lc-free .lc-chip')).toHaveCount(1);
  await page.fill('#lc-no', '81');
  await page.press('#lc-no', 'Enter');
  await page.click('#lc-close');
  await expect(page.locator('#lc-reopen')).toBeVisible();
  // Para: vlastní vlna, start, cíl a ukončení
  await page.click('#ld-para-note button');
  const pl = page.locator('[data-ld="para"]');
  await expect(pl.locator('tr[data-lc="82"]')).toHaveCount(1);
  await expect(pl.locator('tr[data-lc="81"]')).toHaveCount(0);
  await expect(pl.locator('#lc-reopen')).toHaveCount(0);
  await pl.locator('[data-start]').click();
  await page.fill('#lc-no', '82');
  await page.press('#lc-no', 'Enter');
  await expect(pl.locator('tr[data-lc="82"]')).toContainText('1.');
  await page.click('#lc-close');
  await expect(pl.locator('#lc-reopen')).toBeVisible();
  const st = (await api('timingState', { race_id: race.id })).events[0];
  expect(st.parts).toEqual({ main: true, para: true });
  expect(st.rows.find(r => r.bib === 82).state).toBe('done');
  expect(errs).toEqual([]);
});
