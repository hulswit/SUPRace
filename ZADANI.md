# SUP závody v2 – zadání a rozhodnutí

Přehled verzí: 2.0.0 ✅ kostra (instalace, účty a role, organizace, údržba, záznam změn, registr polí, API se schématem).

## Výchozí zadání (20. 12. 2026)

- „Kdybys měl dnešní funkčnost aplikace vytvořit z nuly bez nutnosti migrovat ze starších verzí, co bys udělal jinak?“
  Odpověď: jeden model měření (události), offline od začátku (ULID), registr polí pro ochranu údajů, API se schématem,
  sdílené komponenty s hlídaným kontrastem, video jako MP4, které jde posouvat.
- „Zatím je aplikace jen v testovací fázi a můžeme klidně zahodit všechna data (vyexportovat, co je třeba pro testování nové verze).
  Takže můžeme novou verzi od nuly začít jako nový projekt.“
- Rozhodnutí:
  - **Rozsah:** jádro, pak doplňky.
  - **Technologie:** PHP + SQLite, frontend sestavený (TS + Preact).
  - **Stará verze:** běží dál, jen opravy.
  - **Umístění:** složka `v2/` v projektu.
- Upřesnění:
  - **Databáze:** jen SQLite. Uživatel se ptal, zda MySQL přináší zásadní výhodu. Pro tento případ ne: běží jeden server s malým
    počtem souběžných zápisů, kde SQLite stačí a zálohuje se kopií souboru.
  - **Hosting:** PHP 8.5, vlastní subdoména.
  - **Offline:** zpravidla bez Wi-Fi (pak jen notebook). Když Wi-Fi je, připojí se telefony k notebooku.
  - **Jazyky:** angličtina hned.
  - **Data:** převést vše, co dává smysl, včetně kontaktů. Uživatel dodá databázi SQLite.

## 2.0.0 (20. 12. 2026) – kostra

- Server:
  - **API:** jediné API s popisem funkcí (oprávnění, vstupy, typ výsledku, limity) a generátor TypeScript typů.
  - **Relace a ochrana:** tokeny jen jako hash, CSRF, limit přihlášení.
  - **Role:** správce, pořadatel, rozhodčí, trenér.
  - **Provoz:** audit bez hesel, údržbový režim, zámek závodu pro offline měření.
  - **Databáze:** migrace s čistým schématem jádra (osoby, kluby, závody, disciplíny, kategorie, skupiny, přihlášky, týmy, PINy,
    zařízení, starty, sloty, události, výsledky).
  - **Ochrana údajů:** registr polí (veřejně, pořadatel, časomíra, trenér, tisk, export, offline) s testy.
- Frontend:
  - **Sestavení:** Vite + Preact + TypeScript.
  - **Sdílené komponenty:** tlačítko, pole, výběr, upozornění dole na 3 s s kontrastními barvami, dialog.
  - **Barva organizace:** text na ní se vybírá podle kontrastu.
  - **Administrace:** instalace, přihlášení, uživatelé, organizace, můj účet, záznam změn, údržba; CZ/EN.
- Testy: PHP 19, Vitest 5, e2e 3.
