# SUP závody v2 – zadání a rozhodnutí

Přehled verzí:
- 2.0.0 ✅ kostra (instalace, účty a role, organizace, údržba, záznam změn, registr polí, API se schématem)
- 2.1.0 ✅ převod dat z 0.21, závody, přihlášky, osoby, kluby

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

## 2.1.0 (20. 12. 2026) – převod dat, závody, přihlášky, osoby, kluby

- Zadání: „Tady jsou aktuální data pro etapu 2.1“ (databáze SQLite 0.21.69).
  - Obsah databáze: 590 osob, z toho 147 sloučených; 16 klubů; 41 závodů, z toho 8 v aplikaci a 33 mimo ni; 210 přihlášek; 4 štafety; 8 uživatelů; 1 562 záznamů souhlasů; 205 členství.
- Etapa 2.1 je rozdělená:
  - 2.1.0 = převod dat a správa,
  - 2.1.1 = veřejný přihlašovací formulář, startovné a VS, hromadné úpravy, přidělování čísel.
- Hotovo:
  - **Převod dat v administraci:** nahrání souboru po částech, náhled, převod v jedné transakci a mapa ID pro další etapy.
    Převádí uživatele s hesly, kluby a aliasy (text klubu → klub, „Bez oddílu“ = bez klubu), osoby (sloučené → jedna), členství,
    historii souhlasů, závody i mimo aplikaci, disciplíny a kategorie podle šablony, přihlášky, štafety a přístupy pořadatelů.
    Nepřevádí SMTP heslo ani jiná citlivá nastavení.
  - **Závody:** seznam, založení, úprava a přístup pořadatelů.
  - **Přihlášky:**
    - **Seznam:** filtry, čísla v barvě sady.
    - **Nová přihláška:** hledání osoby v registru bez kontaktů; shoda osoby podle jména, příjmení a ročníku bez diakritiky.
    - **Kontroly a úpravy:** jedinečné číslo v sadě, odhlášení a obnovení, historie souhlasů.
  - **Osoby:** seznam, karta s přihláškami, členstvím a souhlasy, sloučení.
  - **Kluby:** aliasy, sloučení.
- Ověřeno převodem skutečné databáze. Výsledek: 443 osob (147 sloučených), 97 klubů (81 nově z textu u osob), 41 závodů, 210 přihlášek, 553 disciplín,
  4 štafety s 16 členy, 1 562 souhlasů, 205 členství, 10 přístupů pořadatelů. Žádná přihláška nezůstala bez osoby nebo kategorie.
- Testy: PHP 31, Vitest 5, e2e 7.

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
