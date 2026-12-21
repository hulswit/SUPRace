# SUP závody v2 – návrh nové verze od nuly

Stav: **návrh k odsouhlasení** (20. 12. 2026). Kód zatím nevzniká.
Dosavadní aplikace (0.21.69, složka `nova-verze/`) běží dál pro testy. Opravují se v ní jen chyby, nové funkce vznikají jen ve v2.

Rozhodnuto 20. 12. 2026:
- **Rozsah:** nejdřív jádro, pak doplňky. Jádro = závody, přihlášky, časomíra všech formátů, výsledky, offline režim a ochrana údajů.
- **Technologie:** PHP + SQLite. Frontend je sestavený (TypeScript + Preact) a nahrává se hotový zip přes FTP jako dnes.
- **Dosavadní aplikace:** běží dál, jen opravy.
- **Umístění:** soubory nové verze jsou ve složce `v2/` tohoto projektu.
- **Databáze:** jen SQLite. MySQL se nepodporuje.
- **Hosting:** PHP 8.5, vlastní subdoména. Minimum v2 je PHP 8.2, cílová verze 8.5.
- **Offline:** počítá se s tím, že na místě není ani Wi-Fi. Pak se měří jen na notebooku. Když Wi-Fi je (notebook nebo telefon jako
  hotspot), připojí se k notebooku i telefony.
- **Angličtina:** veřejný web a přihláška hned dvojjazyčně (cs/en).
- **Data:** ze 0.21.69 se převede vše, co dává smysl, včetně kontaktů. Zdroj je databáze SQLite od uživatele, cíl je testovací
  instalace v2. Data se nedávají do projektu ani do testů.

---

## 1. Zásady

1. **Jeden model měření pro všechny formáty.** Long distance, rozjížďky, para i štafeta zapisují stejné *události* do jednoho
   záznamu. Výsledky se z nich počítají podle pravidel formátu.
2. **Offline je základ, ne doplněk.** Každý záznam má náhodné ID (ULID), které vzniká v zařízení. Synchronizace je stejná pro telefon
   bez signálu, víc telefonů i notebook bez internetu. Při vrácení dat se nic nepřečíslovává.
3. **Ochrana osobních údajů na jednom místě.** Každé pole osoby a přihlášky má v registru polí určeno, ve kterých výstupech smí být.
   Výstupy (API, veřejný web, tisk, export, offline balíček) pole jinak než přes registr nepouštějí.
4. **API se schématem.** Každá funkce má popsané vstupy, výstupy a oprávnění. Kontrola, oprávnění, audit a typy pro frontend z toho
   vznikají automaticky.
5. **Sdílené komponenty a barvy.** Upozornění, dialog, dlaždice, klávesnice, tabulka a formulářová pole existují jednou. Barvy mají
   zaručený kontrast i proti barvě organizace (poučení z upozornění 0.21.67–0.21.69).
6. **Jednoduchý provoz zůstává.** Běžný PHP hosting, SQLite, data mimo web, zip přes FTP, údržbový režim, zálohy.

## 2. Technologie a struktura

| Vrstva | Volba | Proč |
|---|---|---|
| Server | PHP 8.2+, bez frameworku, PSR-4 autoload, Composer jen pro vývoj (PHPUnit, PHPStan) | Běží na běžném hostingu, do zipu nejde nic navíc |
| Databáze | SQLite (WAL), migrace od čistého schématu 001 | Jeden soubor, zálohy kopií |
| Frontend | TypeScript, Preact + signals, Vite; výstup do `public/assets/` | Komponenty místo HTML v řetězcích, typy z API |
| Časomíra | PWA, IndexedDB (fronta událostí, stav závodu), service worker | Spolehlivější než localStorage, víc místa |
| Testy | PHPUnit (pravidla, API, soukromí), Vitest (logika ve frontendu), Playwright (scénáře) | Scénáře se převezmou z dnešních e2e testů |

```
v2/
  app/            server: src/ (Domain, Api, Sync, Privacy, Ops), migrations/, schema/ (popis API)
  web/            frontend ve zdrojích: shared/ (komponenty, barvy, API klient), admin/, timing/, public/, racer/
  public/         kořen webu: index.php, api.php, sync.php, video.php, sestavené assets/
  tests/          php/, ts/, e2e/
  tools/          sestavení zipu, generátor typů z API, export testovacích dat ze staré verze
  docs/           NAVRH.md, PLAN.md, NAVOD.md, ZADANI.md, PRAVIDLA.md (pravidla formátů, převzatá z VYRAZOVANI.md)
```

Sestavení: `npm run build` + `php tools/package.php` → `sup-zavody-2.x.y.zip` (bez node_modules, testů a zdrojů TS).
Verze se číslují `2.0.0`, `2.1.0` … (minor = nová funkce, patch = oprava).

## 3. Datový model (jádro)

Všechna ID jsou **ULID** (26 znaků, řadí se podle času). Výjimkou jsou malé číselníky (role, disciplíny).

**Organizace a přístupy**
- `users` (e-mail, hash hesla, role: správce / pořadatel / rozhodčí / trenér), `user_races` (kdo spravuje který závod)
- `pins` (PIN časomíry pro závod, hash, platnost, štítek), `sessions`, `devices` (zařízení časomíry: id, název, poslední synchronizace)

**Lidé**
- `persons` (jméno, příjmení, pohlaví, ročník, národnost, klub, členské číslo, kontakt, souhlasy). Jedna osoba napříč závody.
- `clubs` (+ aliasy)

**Závod**
- `races` (slug, název, místo, datum od–do, stav: příprava / přihlášky / probíhá / ukončen / archiv, `settings` = JSON podle schématu verze N)
- `race_events`: disciplíny závodu. Druh: `heats` (sprint, technical), `wave` (long distance), `relay`. Formát je JSON:
  plán kol z plánovače, časomíra ano/ne, velikosti, LL, para.
- `categories` (věk, pohlaví, druh prkna, para PD…) a `groups` (skupiny startu a barva čísla)
- `entries` (osoba × závod: číslo, kategorie, disciplíny, platba, VS, souhlas se zveřejněním, poznámka, zdroj)
- `teams` + `team_members` (štafety)

**Měření**
- `starts`: jedna vlna nebo jedna rozjížďka. Obsahuje: disciplína, kolo, typ (heat / semi / final / pts / run / wave), číslo rozjížďky,
  plánovaný čas a pořadí v harmonogramu.
- `start_slots`: kdo jede (přihláška nebo tým, pozice nebo dráha).
- `events`: **zapisuje se jen přidáváním, nic se nepřepisuje**. Každá událost má:
  - `id` (ULID), `race_id`, `device_id`, `seq` (pořadí v zařízení),
  - `at` (čas události podle zařízení), `server_at`, `actor` (uživatel nebo PIN),
  - `type` a `data` (JSON). Typy:
    - `start`, `start_cancel`,
    - `finish` (čas + číslo / slot / nic),
    - `assign` (přiřazení času bez čísla), `order` (pořadí rozjížďky), `time` (ruční čas),
    - `status` (DNS/DNF/DSQ), `penalty`, `swap`, `void` (zrušení jiné události), `close` / `reopen`.
- `results`: **počítaná** tabulka (umístění, čas, stav, penalizace, postup Q/q, body). Přepočítá se po každé změně událostí
  dané disciplíny. Veřejný web a exporty čtou jen ji.
- `rev` (verze dat závodu pro rychlý dotaz „změnilo se něco?“)

**Ostatní:** `audit` (změny v administraci, např. přihlášky a nastavení; měření má historii přímo v `events`), `settings` (organizace), `media` (videa, viz kap. 8).

Proč události:
- **Bezpečné vracení:** VRÁTIT = `void`, nic se nemaže.
- **Úplná historie:** vidíme, kdo co kdy zapsal a z kterého zařízení.
- **Bez kolizí:** víc zařízení jen přidává události, žádné přepisování.
- **Přepočet:** opravená pravidla formátu přepočítají výsledky ze stejných dat.

## 4. Měření a výpočet výsledků

- **Pravidla formátů** jsou čisté funkce v PHP (`Domain\Format\*`): vstup = starty, sloty a platné události, výstup = výsledky.
  Plánovač a vyřazovací systém (Q + q, finále A/B…, LL, bodovaná kola, para jízdy na čas) se převezmou z dnešních
  `Planner`, `Knockout` a `docs/VYRAZOVANI.md` jako hotová specifikace i s testovacími případy.
- **Časomíra v telefonu** potřebuje okamžitý přehled i bez serveru: kdo je na trati, poslední dojezd, pořadí rozjížďky. K tomu má
  zjednodušený výpočet v TypeScriptu (jen stav na trati a pořadí, ne postupy a body). Oficiální výsledek počítá vždy server.
- **Konflikty:** dvě zařízení zapíšou cíl stejného čísla → platí dřívější `at`, druhý zápis se označí „ke kontrole“ a zobrazí se rozhodčímu.
  Žádná data se tiše nezahodí.
- **Čas zařízení:** každé zařízení si při synchronizaci změří posun proti serveru. `at` se ukládá opravený a k němu původní hodnota.

## 5. Synchronizace a offline

Jeden protokol `sync.php` pro všechny případy:
- **push:** zařízení pošle nové události (podle `id` bezpečně opakovatelné) a přihlášky nebo osoby založené na místě (také ULID).
- **pull:** od kurzoru (poslední `server_at`) dostane nové události, změněné přihlášky a starty závodu. Kontakty dostane jen podle registru polí.

Případy:
1. **Telefon bez signálu:** události čekají v IndexedDB a odejdou, až bude spojení (dnešní chování, jen robustnější).
2. **Víc telefonů na místě bez internetu:** notebook s místní aplikací slouží jako **místní server**. Telefony se k němu připojí přes
   Wi-Fi notebooku nebo hotspot a synchronizují se s ním stejně jako s webem.
3. **Notebook bez internetu (dnešní „převzetí závodu“):** notebook si stáhne závod jako běžné zařízení, online se závod zamkne pro měření.
   Po návratu notebook pošle své události a nové přihlášky. Díky ULID se nic nepřečíslovává.
4. **Smíšené:** část telefonů online, notebook offline. Zámek určuje, kdo je pro závod „hlavní server“, aby nevznikly dvě pravdy.

## 6. API

- `api.php` přijímá `{fn, args}` jako dnes. Každá funkce je popsaná ve `app/schema/` (PHP pole nebo atributy):
  - `args`: typy, povinnost, rozsahy,
  - `auth`: role, PIN se závodem, vlastník,
  - `write`: ano/ne (CSRF, audit, zámek offline, údržba),
  - `rate`: limit.
- Generátor z popisu udělá `web/shared/api.gen.ts` (typy a klient). Změna API, kterou frontend nedožene, se projeví chybou při sestavení.
- Chyby mají jednotné kódy (AUTH, CSRF, FORBIDDEN, VALIDATION, CONFLICT, OFFLINE, MAINTENANCE, RATE) a české texty.

## 7. Oprávnění a ochrana údajů

Registr polí (`app/src/Privacy/Fields.php`). Každé pole osoby a přihlášky má seznam **pohledů**, ve kterých smí být:

| Pohled | Kdo / kde | Příklad omezení |
|---|---|---|
| `public` | veřejný web, výsledky, startovky | bez ročníku, členského čísla, poznámky, telefonu a e-mailu; bez souhlasu jen startovní číslo |
| `organizer` | pořadatel závodu | vše |
| `timing` | časomíra (PIN) | číslo, jméno, kategorie; žádné kontakty |
| `coach` | trenér klubu | své závodníky, bez kontaktů |
| `print` | tištěné startovky | bez kontaktů a poznámek |
| `export` | exporty | bez kontaktů |
| `offline` | balíček pro notebook | kontakty jen u přihlášených do závodu, nikdy fotky |

- **Zdravotní údaje** (para klasifikace PD) mají příznak a jdou jen do pohledů, které ho výslovně povolí.
- Výstupy skládá jen `Privacy::view(záznam, pohled)`. Test projde všechny pohledy a ověří, že nic navíc neunikne.
- Dál platí:
  - hesla, PINy a tokeny jen jako hash,
  - CSRF, limity a role kontroluje server,
  - data jsou mimo web,
  - každá změna má audit,
  - upozornění push jen na povolené služby,
  - odkazy na video podepsané HMAC.

## 8. Video a foto finiš (doplněk po jádru, ale v návrhu teď)

- **Nahrávání v telefonu přes WebCodecs + MP4 s indexem na začátku.** Vzniká video, ve kterém jde posouvat kamkoli hned, bez dnešního
  rychlého přehrání 16× a odhadu délky. Prohlížeče bez WebCodecs použijí MediaRecorder jako zálohu, pak se video před odesláním přebalí
  v prohlížeči (mp4box.js).
- **Video z akční kamery** (GoPro, DJI) se při nahrání zkontroluje, a když má index na konci, přebalí se v prohlížeči.
- **Napojení na měření:** video má časový rozsah. Foto finiš ho spojí s událostmi `finish` a `start` podle času, takže spárování
  s rozjížďkou vznikne samo a ručně jen výjimečně.
- Přístup jako dnes: videa vidí jen pořadatel a časomíra, závodníci jen s podepsaným odkazem a souhlasem.

## 9. Frontend

- Čtyři vstupy (každý je samostatná stránka), sdílí `web/shared/`:
  - `admin` (organizace a závody),
  - `timing` (PWA časomíra),
  - `public` (web závodu, kalendář, výsledky),
  - `racer` (účet závodníka, později).
- **Sada komponent:** Button, Toast, Sheet/Dialog, Tile, Keypad, Table, Field, Tabs, Chips, Banner. Každá má testovací stránku.
- **Barvy:**
  - Tokeny (`--surface`, `--ink`, `--brand`, `--brand-ink`, `--accent`, `--danger`…).
  - Barva textu na barvě organizace se dopočítá podle kontrastu.
  - Upozornění a dialogy mají vlastní kontrastní barvy, nezávislé na hlavičce.
- **Stav:** Preact signals. Časomíra má jeden store nad IndexedDB, obrazovky jen zobrazují.
- **Jazyk:** čeština, texty v jednom souboru (připravené na angličtinu pro veřejný web).

## 10. Provoz

- Instalace (`install.php`), údržbový režim, aktualizace zipem přes FTP. Migrace začínají čistým schématem 2.0.
- Zálohy: SQLite `VACUUM INTO` podle plánu, rotace, stažení správcem.
- Plánované úlohy přes adresu (`cron.php?key=`) nebo líně při návštěvě.
- v2 běží vedle dnešní aplikace v jiné složce nebo na subdoméně, s vlastní složkou dat.

## 11. Co se převezme ze staré verze

- **Pravidla:** vyřazovací systém a plánovač (`VYRAZOVANI.md`, `Planner`, `Knockout`), bodování, para jízdy, štafety, prone, penalizace.
  Převezmou se s testovacími případy jako specifikace, kód se přepíše do nového modelu.
- **Zkušenosti z časomíry:**
  - start se sirénou a potvrzením za 10 s,
  - sady čísel podle barev,
  - kandidáti pod klávesnicí,
  - časy bez čísla,
  - těsný dojezd do 1 s,
  - malé upozornění dole (3 s).
- **Scénáře testů:** dnešní e2e testy (144) jako seznam toho, co musí v2 umět. Převádějí se postupně s etapami.
- **Data:** nástroj `tools/import-v1.php` načte databázi SQLite 0.21.69 a převede osoby, kluby, uživatele, závody, přihlášky, starty
  a výsledky (výsledky jako události) včetně kontaktů. Spouští se jen nad instalací uživatele, ne v testech.

## 12. Otevřené otázky

Zodpovězeno 20. 12. 2026 (viz rozhodnutí nahoře). Nové otázky se budou připisovat sem.
