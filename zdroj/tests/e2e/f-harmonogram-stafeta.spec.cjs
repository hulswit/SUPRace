// 2.3.1: harmonogram (časy, ruční pořadí), přesun a dodatečné zařazení do rozjížďky, štafeta (týmy v administraci, měření v časomíře).
const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });
const ADMIN = { email: 'spravce@example.cz', password: 'Spravce-heslo-1' };
let raceId = '', slug = '', pin = '', cat = {};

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
async function api(page, fn, args) {
  return page.evaluate(async ([fn, args]) => {
    const st = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json' }, body: JSON.stringify({ fn: 'status', args: {} }) })).json();
    const r = await (await fetch('api.php', { method: 'POST', headers: { 'X-Sup': '2', 'Content-Type': 'application/json', 'X-CSRF-Token': st.res.me.csrf }, body: JSON.stringify({ fn, args }) })).json();
    if (!r.ok) throw new Error(r.error);
    return r.res;
  }, [fn, args]);
}

/** 2.9.51: potvrzení jsou v designu aplikace (#ask) – automaticky potvrdit (dřív page.on('dialog', accept)). */
async function autoAsk(page) {
  await page.addInitScript(() => {
    new MutationObserver(() => { const b = document.querySelector('#ask-ok'); if (b && !b.dataset.auto) { b.dataset.auto = '1'; setTimeout(() => b.click(), 0); } })
      .observe(document, { childList: true, subtree: true });
  });
}

test('harmonogram: časy, ruční pořadí; přesun a dodatečné zařazení do rozjížďky', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  const race = await api(page, 'raceCreate', { name: 'Den e2e', date_from: '2030-06-01', status: 'live', events: ['S', 'R'] });
  raceId = race.id; slug = race.slug;
  cat = Object.fromEntries(race.categories.map(c => [c.name, c.id]));
  for (let i = 1; i <= 10; i++) await api(page, 'entrySave', { race_id: raceId, person: { first_name: 'Muž' + i, last_name: 'Denní', gender: 'M', birth_year: 1990 }, category_id: cat['Open – Muži'], events: ['S'], bib: i, seed: i });
  for (let i = 1; i <= 3; i++) await api(page, 'entrySave', { race_id: raceId, person: { first_name: 'Žena' + i, last_name: 'Denní', gender: 'F', birth_year: 1991 }, category_id: cat['Open – Ženy'], events: ['S'], bib: 20 + i, seed: i });
  const ev = Object.fromEntries(race.events.map(e => [e.code, e.id]));
  await api(page, 'heatsFormatSave', { race_id: raceId, event_id: ev.S, base: { format: 'A', size: 6, fsize: 0, finals: 0, ll: 0, timed: true, style: 'bal', rounds: 3, para_runs: 3, min_races: 1, qrounds: 0, max_finals: 4 }, groups: [] });
  await api(page, 'heatsSeed', { race_id: raceId, event_id: ev.S });
  pin = (await api(page, 'pinCreate', { race_id: raceId, label: 'Cíl', valid_from: Math.floor(Date.now() / 1000) - 60, valid_to: Math.floor(Date.now() / 1000) + 7200 })).pin;

  await page.goto('./administrace#race/' + raceId + '/schedule');
  await page.fill('#sch-form [name=start]', '10:00');
  await page.fill('#sch-form [name=step]', '5');
  await page.click('#sch-save');
  await expect(page.getByTestId('toast')).toContainText('Uloženo');
  const rows = page.locator('#sch-items tbody tr');
  await expect(rows.nth(0)).toContainText('10:00');
  await expect(rows.nth(1)).toContainText('10:05');
  await expect(page.locator('#sch-items')).toContainText('plánováno');
  const first = await rows.nth(0).getAttribute('data-uid');
  // 2.8.22: klávesnice na úchytu ⠿
  await page.focus('[data-drag="1"]');
  await page.keyboard.press('ArrowDown');
  await expect(rows.nth(1)).toHaveAttribute('data-uid', first);
  await page.click('#sch-auto');
  await expect(rows.nth(0)).toHaveAttribute('data-uid', first);
  // přetažení myší za úchyt pod druhou jízdu (jako 0.21)
  const grip = await page.locator('[data-drag="1"]').boundingBox();
  const lastBox = await rows.nth(1).boundingBox();
  await page.mouse.move(grip.x + grip.width / 2, grip.y + grip.height / 2);
  await page.mouse.down();
  await page.mouse.move(grip.x + 5, lastBox.y + lastBox.height - 2, { steps: 8 });
  await expect(page.locator('.sdrop')).toBeVisible();
  await page.mouse.up();
  await expect(rows.nth(1)).toHaveAttribute('data-uid', first);
  await page.click('#sch-auto');
  await expect(rows.nth(0)).toHaveAttribute('data-uid', first);

  // přesun: klepnutí na závodníka v rozjížďce 1 → do rozjížďky 2
  await page.click('[data-nav=sprint]');
  const heats = page.locator('[data-group="Open – Muži"] .hz-heat:not(.plan)');
  await expect(heats).toHaveCount(2);
  await heats.nth(0).locator('tr[data-row="1"] .mvbtn').click();
  await page.locator('#hz-move button', { hasText: 'Rozjížďka 2' }).click();
  await expect(page.getByTestId('toast')).toContainText('Přesunuto');
  await expect(heats.nth(1).locator('tr[data-row="1"]')).toHaveCount(1);
  // pozdní přihláška → zařazení
  await api(page, 'entrySave', { race_id: raceId, person: { first_name: 'Pozdní', last_name: 'Denní', gender: 'M', birth_year: 1990 }, category_id: cat['Open – Muži'], events: ['S'], bib: 50 });
  await page.reload();
  await page.click('[data-group="Open – Muži"] .hz-unseeded [data-add="50"]');
  await page.click('#hz-add-go');
  await expect(page.getByTestId('toast')).toContainText('Zařazeno');
  await expect(page.locator('.hz-unseeded')).toHaveCount(0);
  expect(errs).toEqual([]);
});

test('štafeta: nastavení, tým se členy, kontrola složení', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  await page.goto('./administrace#race/' + raceId + '/relay');
  await expect(page.locator('#rl-cfg')).toBeVisible();
  await page.fill('#rl-cfg [name=fee]', '400');
  await page.click('#rl-cfg-save');
  await expect(page.getByTestId('toast')).toContainText('Uloženo');
  const addTeam = async (name, picks) => {
    await page.click('#rl-add');
    await page.fill('#rl-team [name=team_name]', name);
    for (const p of picks) { await page.fill('#rl-team [name=find]', 'Denní'); await page.click(`#rl-found [data-pick="${p}"]`); }
    await page.click('#rl-save');
  };
  // tři muži → chyba
  await addTeam('Moc mužů', [1, 2, 3, 21]);
  await expect(page.getByTestId('toast')).toContainText('nejvýš 2');
  await page.locator('#rl-legs [data-leg="3"] button', { hasText: '✕' }).click();
  await page.fill('#rl-team [name=find]', 'Žena2'); await page.click('#rl-found [data-pick="22"]');
  await page.fill('#rl-team [name=team_name]', 'Smíšený');
  await page.click('#rl-save');
  await expect(page.locator('#rl-teams [data-team="Smíšený"]')).toBeVisible();
  await expect(page.locator('#rl-teams [data-team="Smíšený"] .bib')).toHaveText('22');
  await expect(page.locator('#relay')).toContainText('nezaplaceno 400');
  expect(errs).toEqual([]);
});

test('časomíra: štafeta jako long distance, rozjížďky s časem z harmonogramu', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 400, height: 860 }, hasTouch: true });
  const page = await ctx.newPage();
  const errs = watchErrors(page);
  await page.goto('casomira.php');
  await page.selectOption('#tm-login [name=race]', slug);
  await page.fill('#tm-login [name=pin]', pin);
  await page.click('#tm-login [type=submit]');
  await page.click('#tm-title');
  await page.click('[data-view=heats]');
  await expect(page.locator('#th-sel option').first()).toContainText('č. 1');
  await expect(page.locator('#th-sel option').first()).toContainText('10:00');
  await page.click('#tm-title');
  await page.click('[data-view=relay]');
  await page.click('[data-tab=start]');
  await page.click('[data-start="1"]');
  await page.locator('#tm-cd-go').dispatchEvent('pointerdown');
  await page.click('[data-tab=fin]');
  await page.click('#tm-tiles [data-tile="22"]');
  await expect(page.getByTestId('toast')).toContainText('Smíšený');
  expect(errs).toEqual([]);
  await ctx.close();
});

test('harmonogram: přepnutí Sprint / Technical načte nastavení dané disciplíny (2.8.23)', async ({ page }) => {
  const errs = watchErrors(page);
  await login(page);
  const race = await api(page, 'raceCreate', { name: 'Den ST e2e', date_from: '2030-06-02', status: 'live', events: ['S', 'T'] });
  const c = Object.fromEntries(race.categories.map(x => [x.name, x.id]));
  for (let i = 1; i <= 4; i++) await api(page, 'entrySave', { race_id: race.id, person: { first_name: 'ST' + i, last_name: 'Denní', gender: 'M', birth_year: 1990 }, category_id: c['Open – Muži'], events: ['S', 'T'], bib: 60 + i });
  await api(page, 'scheduleSave', { race_id: race.id, base: 'S', cfg: { start: '09:00', step: 6 } });
  await api(page, 'scheduleSave', { race_id: race.id, base: 'T', cfg: { start: '14:30', step: 12 } });
  await page.goto('./administrace#race/' + race.id + '/schedule');
  await page.click('[data-sch="S"]');
  if (!(await page.locator('#sch-form').isVisible())) await page.click('#sch-toggle');
  await expect(page.locator('#sch-form [name=start]')).toHaveValue('09:00');
  await expect(page.locator('#sch-form [name=step]')).toHaveValue('6');
  await page.click('[data-sch="T"]');
  if (!(await page.locator('#sch-form').isVisible())) await page.click('#sch-toggle');
  await expect(page.locator('#sch-form [name=start]')).toHaveValue('14:30');
  await expect(page.locator('#sch-form [name=step]')).toHaveValue('12');
  await page.click('[data-sch="S"]');
  if (!(await page.locator('#sch-form').isVisible())) await page.click('#sch-toggle');
  await expect(page.locator('#sch-form [name=start]')).toHaveValue('09:00');
  expect(errs).toEqual([]);
});

test('štafeta v administraci bez telefonu: start, cíl číslem týmu, ukončení (2.8.23)', async ({ page }) => {
  const errs = watchErrors(page);
  await autoAsk(page);
  await login(page);
  const race = await api(page, 'raceCreate', { name: 'Štafeta admin e2e', date_from: '2030-06-03', status: 'live', events: ['R'] });
  const c = Object.fromEntries(race.categories.map(x => [x.name, x.id]));
  await api(page, 'relayCfgSave', { race_id: race.id, size: 2, max_m: 1, max_f: 1, fee: 0 });
  const ids = {};
  for (const [n, g, bib] of [['M1', 'M', 71], ['F1', 'F', 72], ['M2', 'M', 73], ['F2', 'F', 74]])
    ids[n] = (await api(page, 'entrySave', { race_id: race.id, person: { first_name: n, last_name: 'Štafetová', gender: g, birth_year: 1990 }, category_id: c[g === 'M' ? 'Open – Muži' : 'Open – Ženy'], events: ['R'], bib })).id;
  await api(page, 'teamSave', { race_id: race.id, name: 'Alfa', members: [ids.M1, ids.F1] });
  await api(page, 'teamSave', { race_id: race.id, name: 'Beta', members: [ids.M2, ids.F2] });
  await page.goto('./administrace#race/' + race.id + '/relay');
  const lc = page.locator('#rl-timing');
  await expect(lc.locator('[data-start="1"]')).toBeVisible();
  await lc.locator('[data-start="1"]').click();
  await expect(lc.locator('.lc-wave.on .lc-clock')).toBeVisible();
  await page.fill('#lc-no', '74');
  await page.press('#lc-no', 'Enter');
  await expect(lc.locator('tr[data-lc="74"]')).toContainText('1.');
  await page.click('#lc-close');
  await expect(page.locator('#lc-reopen')).toBeVisible();
  await expect(lc.locator('tr[data-lc="72"]')).toContainText('DNF');
  await expect(page.locator('#rl-teams [data-team="Beta"]')).toContainText('1');
  // výsledky v administraci: číslo a název týmu, členové (2.8.23 – dřív „–“ a „—“)
  await page.goto('./administrace#race/' + race.id + '/results');
  const row = page.locator('.restable tbody tr').first();
  await expect(row).toContainText('Beta');
  await expect(row.locator('.bib')).toHaveText('74');
  await expect(row).toContainText('Štafetová');
  const ex = await api(page, 'resultsView', { race_id: race.id });
  expect(Object.values(ex.people).filter(p => p.team).map(p => p.last).sort()).toEqual(['Alfa', 'Beta']);
  expect(errs).toEqual([]);
});
