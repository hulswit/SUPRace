# SUP závody v2 – návod pro správce

Verze **2.9.97**:
- instalace, přihlášení, uživatelé a role, organizace, údržba, záznam změn, umístění dat,
- **převod dat z 0.21**,
- **administrace** se Správou federace a Správou závodu (lišta ikon, hledání Ctrl K),
- **závody** s disciplínami, kategoriemi a sadami čísel,
- **registrace** (i veřejný formulář se startovným) s **platbami**, **osoby** a **kluby**,
- **časomíra long distance** na telefonu, i bez signálu, a **kamera v cíli** (videa z cílové čáry, foto finiš),
- **rozjížďky** (sprint, technical race, prone, para jízdy) s harmonogramem v administraci i v časomíře,
- **štafety** a **soutěž klubů**,
- **závod bez internetu** na notebooku (telefony přes Wi-Fi notebooku) a víc měřicích telefonů najednou,
- **veřejný web**, tabule, tisk a export,
- **federace**: seriály, ranking, bodovací systémy, závody mimo aplikaci.

Další přibývá v dalších etapách (viz [PLAN.md](PLAN.md)).
Dosavadní aplikace 0.21.x běží dál na své adrese. v2 má vlastní subdoménu a vlastní data, navzájem se neovlivňují.

## Co hosting musí umět

- PHP **8.2 nebo novější** (doporučeno 8.5), rozšíření `pdo_sqlite` a `mbstring` (bývají zapnutá).
- Vlastní subdoménu, u které jde nastavit **kořen webu na složku `public/`**.
- Zápis do složky dat (výchozí `data/` vedle `public/`, tedy mimo web).

## Instalace

1. Rozbalte zip. Vznikne složka `sup-zavody-v2/` se složkami `app/`, `public/` a soubory `.htaccess`, `NAVOD.md`…
2. Nahrajte **obsah** složky `sup-zavody-v2/` přes FTP do složky subdomény (např. `/v2.vasklub.cz/`).
3. V administraci hostingu nastavte u subdomény **kořen webu** na podsložku `public/`
   (např. `/v2.vasklub.cz/public`). Složky `app/` a `data/` pak z webu dostupné nejsou.
   - Když kořen webu změnit nejde, funguje i kořen na celou složku. Soubor `.htaccess` v ní pošle vše do `public/` a ostatní složky zablokuje.
     Ověřte to podle kroku 6.
4. Otevřete adresu subdomény (např. `https://v2.vasklub.cz/`, přesměruje se na `…/administrace`). Objeví se **Instalace**: název organizace, vaše jméno, e-mail a heslo
   (aspoň 10 znaků). Tlačítkem **Nainstalovat** vznikne databáze ve složce `data/` a jste přihlášení jako správce.
5. Nahoře v administraci se správci zobrazí červené upozornění, pokud jsou data uvnitř aplikace nebo webu, nebo je PHP příliš staré.
   Data přesunete mimo web na kartě **Umístění dat** (viz níže). Doporučujeme to udělat hned po instalaci.
6. Ověření ochrany dat: adresa `https://v2.vasklub.cz/data/sup.sqlite` i `…/app/bootstrap.php` musí skončit chybou
   (403 nebo 404), nikdy stažením souboru.

### Umístění dat (od 2.1.1)

Karta **Provoz → Umístění dat** (jen správce, do 2.6.0 Přehled → Umístění dat) ukazuje:
- kde je složka s daty (databáze, `config.json` s tajným klíčem, nahraný soubor převodu),
- jestli je dostupná z webu.

**Kde aplikace data hledá** (stejně jako 0.21), v tomto pořadí:
1. proměnná prostředí `SUP_DATA_DIR`,
2. soubor **`data-path.php`** v kořeni aplikace (vlastní cesta),
3. složka **`sup-data-v2/` vedle složky aplikace** (pozná se podle `config.json` nebo značky `.sup-data`),
4. `data/` uvnitř aplikace (výchozí po instalaci).

Ve v2 má složka jiný název než v 0.21 (`sup-data`), takže se data obou aplikací nepomíchají, ani když leží vedle sebe.

**Přesunout mimo web** (jen když jsou data v `data/` uvnitř aplikace; jedním směrem):
1. **Cílová složka** je předvyplněná: `sup-data-v2` vedle aplikace. Leží-li aplikace v podsložce webu, je o úroveň výš.
2. **Ověřit** zkontroluje:
   - celou cestu,
   - že je cíl mimo aplikaci i mimo kořen webu,
   - povolení hostingu (`open_basedir`),
   - že cílová složka neexistuje nebo je prázdná,
   - zápis a místo na disku.
3. Po potvrzení (napsat **PŘESUNOUT**) aplikace postupně:
   1. zapne údržbu,
   2. zkopíruje soubory,
   3. pod zámkem zápisu zkopíruje databázi a ověří ji (integrita, počty závodů, přihlášek, osob, uživatelů, záznamů změn a souhlasů),
   4. přepne se do nové složky (jiná než výchozí se zapíše do `data-path.php`).

   V nové složce údržba neběží.
4. Když cokoli selže, nic se nezmění a data zůstanou, kde byla.
5. Původní složka se přejmenuje na **`data-stara-RRRRMMDD`** (z webu zakázaná). Po ověření, že vše funguje, ji smažte tlačítkem **Smazat**. Obsahuje kopii databáze.
6. Přihlášení zůstanou platná.

**Ruční přesun přes FTP:**
1. Zapněte údržbu.
2. Zkopírujte celou složku `data/` jako `sup-data-v2/` vedle složky aplikace.
3. Smažte nebo přejmenujte `data/`.
4. Ukončete údržbu.

**Jiné místo:** v kořeni aplikace vytvořte `data-path.php` s cestou:

```php
<?php return '/cesta/k/datum/sup-v2-data';
```

## Adresy (od 2.8.4)

- **Hlavní adresa** (např. `https://suprace.tomh.cz/`) = **veřejný web**: kalendář závodů, seriály, ranking; web závodu `?z=<zkratka>`
  (i dosavadní `zavod.php?z=<zkratka>`). Dole odkaz **Administrace**.
- **Administrace** = `…/administrace` (např. `https://suprace.tomh.cz/administrace`). Dřívější záložky do administrace (hlavní adresa
  s `#race/…`, `#fed/…`) se přesměrují samy. Před instalací vede hlavní adresa rovnou do instalace.
- **Časomíra** `…/casomira.php`, **přihláška** `…/prihlaska.php?z=<zkratka>`, **tabule** `…/tabule.php?z=<zkratka>` beze změny.
- Na hostingu přesměrování zařizuje `public/.htaccess` (Apache s mod_rewrite). Bez mod_rewrite funguje `…/administrace.php`.
  Na notebooku zařizuje totéž `public/router.php` (skripty ve složce `notebook/` ho používají samy).

## Administrace (od 2.7.0)

**Rozvržení:**
- **Horní lišta:** název organizace (odkaz na úvod), v závodě tlačítko **‹ Závody** s názvem, termínem a stavem závodu,
  **Hledat… (Ctrl K)** a menu uživatele (Můj účet, jazyk CZ / EN, **Motiv**, Odhlásit).
- **Vzhled (od 2.8.0) jako v 0.21:** písmo Barlow Condensed / Inter / JetBrains Mono, ostré hrany, hlavička v barvě organizace (výchozí černá),
  zvýraznění světle modré. **Motiv** Auto (podle systému) / Světlý / Tmavý se volí v menu uživatele nebo v Můj účet, na veřejném webu
  ikonou vedle jazyka a v časomíře v nabídce z titulku; volba platí v daném zařízení. Stát závodníka i závodu se ukazuje **vlaječkou**
  (obrázky jsou přibalené, fungují i offline; neznámý kód se ukáže jako text).
- **Hledání Ctrl K** (na Macu ⌘K): napište část názvu závodu nebo stránky, šipkami vyberte, Enter otevře.
- **Lišta vlevo** (na telefonu dole) má dva kontexty:
  - **Správa federace** (správce): Přehled, Závody, Kalendář, Seriály, Ranking, Bodování, Závodníci, Kluby, Uživatelé, Nastavení, Provoz, Záznam změn.
    Pořadatel a rozhodčí vidí jen Závody (přiřazené; od 2.9.60 bez Přehledu, který by ukazoval totéž), trenér Přehled se svým účtem.
  - **Správa závodu** (po otevření závodu): Přehled, Registrace, Sprint, Technical, Long distance, Para, Harmonogram, Štafeta, Soutěž klubů,
    Výsledky, Nastavení. Položka se ukáže, jen když ji závod má (např. Štafeta jen se štafetou, Soutěž klubů jen zapnutá).
    U Registrace je počet přihlášených, tečka upozorňuje na přihlášky ke kontrole.

**Stránky federace:**
- **Provoz** (jen správce; od 2.8.2 jako v 0.21) – viz kapitola Provoz.
- **Uživatelé** (jen správce): přidání a úprava účtů.
  - **Pozvánka e-mailem** (od 2.9.96, jako v 0.21): v okně uživatele (nového i stávajícího) **✉ Poslat pozvánku e-mailem** – uživatel dostane odkaz
    a heslo si nastaví sám (odkaz platí 7 dní a jen jednou; heslo pak v okně nevyplňujte). Odkaz se ukáže i správci ke zkopírování – když nejsou
    nastavené e-maily, pošlete ho uživateli sami. Po nastavení hesla je uživatel rovnou přihlášený.
  - **Role:** *Správce* (federace: závody, seriály, ranking, osoby, kluby, uživatelé), *Pořadatel* (své závody), *Rozhodčí* (měření), *Trenér* (správce klubu – role účtu závodníka, viz Trenéři a kluby).
  - **Závod upravuje jen jeho pořadatel** (od 2.8.1, jako 0.21): správce, který není pořadatelem závodu, v něm vidí jen *Registraci* a *Výsledky*,
    obojí jen ke čtení a bez kontaktů, poznámek, startovného a plateb, a v *Nastavení* přiřazení pořadatelů. Tlačítkem **Stát se pořadatelem**
    se přiřadí sám a pak vidí a spravuje celý závod. **Závod zakládá a maže jen správce** (od 2.9.58 jako v 0.21); při založení vybere pořadatele.
    Závody mimo aplikaci (jen výsledky pro seriály a ranking) spravuje dál správce.
  - **Vypnutí a změna role:** vypnutý účet se nepřihlásí. Při vypnutí, změně role nebo hesla se uživatel všude odhlásí.
  - **Vlastní účet:** sami sobě správce roli ani účet nevypnete.
- **Nastavení** (jen správce): název organizace, **barva hlavičky** (text na ní se automaticky zvolí bílý nebo černý podle kontrastu),
  **barva zvýraznění** (hlavní tlačítka, aktivní záložky; od 2.8.0, z 0.21 se převezme), veřejný web i anglicky,
  **výchozí státní příslušnost** (od 2.9.71, třípísmenný kód; prázdné = CZE; z 0.21 se převezme). Platí pro závodníky bez zadaného státu – ve výsledcích,
  redukovaném pořadí, soutěži klubů, u volby startovného v € a e-mailů cizincům; nové osoby, kluby a závody ji dostanou předvyplněnou. V Registraci
  je u závodníka bez státu výchozí stát šedě. Vlajka se od 2.9.72 zobrazuje u všech států včetně domácího (závodník bez státu má vlajku výchozího státu).
- **Záznam změn** (jen správce; od 2.9.8 čitelně jako v 0.21): kdy, kdo (uživatel, PIN časomíry, závodník, odkaz klubu, systém), **akce**
  česky (anglicky podle jazyka), **koho se týká** (číslo a jméno závodníka, uživatel, klub…) s odkazem na závod a **podrobnosti** – u úprav
  jen změněné údaje „staré → nové“ (např. *Kategorie: Open – Ženy → Sport – Ženy · Zaplaceno: ne → ano*). Filtr **Přihlášení / Závody /
  Přihlášky / Rozjížďky a harmonogram / Závodníci a kluby / Federace / Uživatelé a nastavení / Provoz a zálohy**, výběr závodu, **Starší**.
  Hesla se nezapisují; u kontaktů, poznámek a para třídy je jen „změněno“. **Přehled závodu → Poslední změny** ukazuje totéž
  a **Celý záznam změn →** otevře záznam závodu (vidí ho i pořadatel). Export záznamu změn (Provoz) má sloupce Akce, Týká se a Podrobnosti.
- **Můj účet** (menu uživatele): jméno, jazyk administrace, změna hesla (ostatní přihlášení se odhlásí).

**Bezpečnost:**
- Hesla a přihlašovací tokeny se ukládají jen jako hash.
- Přihlášení má limit 8 pokusů za 10 minut (podle IP a e-mailu).
- Všechny zápisy jsou chráněné proti podvrženým požadavkům (CSRF).

## Provoz (od 2.8.2, jako v 0.21)

**Provoz** (jen správce) má nahoře dlaždice: verze aplikace a databáze, velikost databáze, kdy naposledy běžely plánované úlohy, počet záloh.

- **Aktualizace verze** ve třech krocích:
  1. **Zapnout údržbu** – zvolíte předpokládanou dobu; nejdřív se udělá **záloha databáze**. Když dnes probíhá závod nebo časomíra
     zapisovala v posledních 15 minutách, aplikace se zeptá, jestli zapnout i tak. Během údržby nejdou zápisy (přihlášky, úpravy,
     časomíra drží zápisy v telefonu a odešle je po skončení), čtení a veřejný web fungují. **Automatický konec** po 2 hodinách (pojistka),
     tlačítkem **+ Prodloužit o 30 min**.
  2. **Nahrát soubory přes FTP** – obsah složky `sup-zavody-v2/` ze zipu přes stávající soubory.
  3. **Zkontrolovat a ukončit** – provede migraci databáze, zkontroluje verzi, soubory administrace a nové chyby v logu; když je vše
     v pořádku, údržba se vypne. Jinak ukáže, co neprošlo (**Ukončit i tak**). **Vypnout bez kontroly** jen v nouzi.
  - Nouzově: smažte přes FTP soubor `maintenance.json` ve složce dat, nebo `php app/cli.php maintenance off`.
- **Umístění dat** – viz níže.
- **Stav:** PHP, OPcache, režim databáze (WAL), rozšíření PHP, zápis do složky dat a volné místo, počty závodů, přihlášek, osob…
- **Plánované úlohy:**
  - Každý běh: úklid přihlášení a dočasných souborů. **1× denně** navíc: **záloha databáze** (s rotací), přepočet seriálů, nasazení
    přihlášek z rankingu, archivace proběhlých závodů (je-li zapnutá), zkrácení logu, optimalizace databáze. Během údržby se nespouští.
  - **Cron hostingu** (doporučeno 1× za hodinu) – příkaz `php …/app/cli.php cron`, nebo adresa `…/cron.php?key=…` (pro hosting, který umí
    jen „otevřít URL“, např. Wedos). Obojí je na kartě s tlačítkem Kopírovat. Adresu nikomu nedávejte, obsahuje klíč.
  - **Náhradní spouštění bez cronu** (zapnuté): po akci přihlášeného uživatele, nejvýš 1× za hodinu, v den závodu bez denních úloh.
    Funguje jen na hostingu s PHP-FPM nebo LiteSpeed (jinak karta upozorní – nastavte cron).
  - Nastavení: denní automatická záloha, kolik automatických záloh ponechat (výchozí 14), archivace proběhlých závodů po N dnech (0 = ne).
  - **▶ Spustit teď** / **▶ Včetně denních**, tabulka **Posledních běhů** (najetím na úlohu se ukáže výsledek).
- **Zálohy databáze:** **+ Vytvořit zálohu**, seznam (automatická, ruční, před aktualizací, před údržbou, před obnovou), **Stáhnout**,
  **Obnovit** (potvrzení slovem OBNOVIT; současný stav se předtím uloží jako záloha „před obnovou“, starší záloha se převede na aktuální
  databázi, přihlášení zůstanou), **✕** smazat. Zálohy jsou ve složce dat v `backups/` (komprimované .sqlite.gz). Před každou změnou
  databáze při aktualizaci verze se záloha udělá sama. Pro obnovu na jiném serveru je potřeba i `config.json`.
- **Přenos závodníků do jiné instalace** (od 2.9.96, jako v 0.21) – např. ze zkušební instalace do ostrého provozu:
  1. Ve zdrojové instalaci vyčistěte duplicity (*Závodníci → Možné duplicity*, *Kluby → Návrhy ke sloučení*).
  2. **⬇ Vytvořit soubor přenosu** a **Stáhnout** (`prenos-….json.gz`).
  3. Novou instalaci nainstalujte a nic dalšího v ní nedělejte – import jde jen do instalace bez závodníků, přihlášek a závodů.
  4. V nové instalaci **Nahrát soubor** (velký soubor jde i přes FTP do složky dat `backups/`) → **Náhled a import…** → počty → napište **PŘENÉST**
     → **Importovat**. Před importem se udělá záloha. Aplikace pak porovná ranking se zdrojovou instalací.
  5. Soubor přenosu pak smažte v obou instalacích (obsahuje kontakty a fotky).

  **Přenese se:** závodníci (údaje, kontakty, stálá čísla, počáteční ranking, para třída, poznámka), souhlasy s historií (bez vazby na závody), fotky,
  členství, kluby s aliasy, „nejde o duplicitu / o stejný klub“, spojení závodníků v seriálech, bodovací systémy, barvy a logo, výchozí stát a nastavení
  rankingu. **Výsledky pro ranking:** závody mimo aplikaci s výsledky a závody v aplikaci zařazené do rankingu s konečnými výsledky – ty jako **skryté závody
  mimo aplikaci** s pevnou hodnotou (body vítěze Open a Sport; u kvality pole se tím ranking může mírně lišit). **Nepřenáší se:** přihlášky, rozjížďky,
  seriály, uživatelé, PINy, účty závodníků, trenéři, žádosti, záznam změn a ostatní nastavení (název organizace a e-maily zůstanou z nové instalace).
- **Převod dat z 0.21**, **Exporty** (záznam změn CSV / Excel za období a závod; kompletní export závodu), **Chybový log** (posledních
  40 řádků, Vymazat).

## Převod dat z dosavadní aplikace (0.21)

Jen správce, **Provoz → Převod dat z verze 0.21 → Otevřít převod**.

1. V dosavadní aplikaci si stáhněte databázi: **Provoz → Zálohy → stáhnout** (soubor `.sqlite`), nebo přes FTP soubor `sup.sqlite` ze složky dat.
2. V2 → **Převod dat → Soubor databáze** → vyberte soubor. Nahraje se po částech (průběh v procentech) a zkontroluje se, že jde o databázi 0.21.
3. Zobrazí se počty v souboru: uživatelé, kluby, osoby, závody, přihlášky, štafety, souhlasy, členství.
4. **Převést data.**

### Co se převede

- **Uživatelé:** se stejnými hesly i rolemi a s přístupy pořadatelů k závodům.
  - Účet, který už ve v2 existuje (stejný e-mail), zůstane beze změny.
  - Uživatel, který v 0.21 neměl heslo, se nepřihlásí, dokud mu správce heslo nenastaví (**Uživatelé**).
- **Organizace:** název a barva.
- **Kluby a aliasy:**
  - Klub zapsaný u osoby jen textem se přiřadí ke stejnojmennému klubu nebo aliasu (bez ohledu na diakritiku a velká písmena), jinak vznikne nový.
  - Hodnoty jako „Bez oddílu“ nebo „N/a“ znamenají bez klubu.
  - Země klubu se určí podle nejčastější národnosti jeho členů.
- **Osoby:**
  - Sloučené osoby z 0.21 se převedou jako jedna osoba.
  - Kontakty a para třída z přihlášky doplní osobu, když je nemá.
- **Členství a souhlasy:** členství ve federaci a celá historie souhlasů (kdo, kdy, jak, v jakém závodě).
- **Závody:**
  - Patří sem i závody mimo aplikaci.
  - Disciplíny, kategorie a sady čísel se vytvoří podle šablony ČFSAS.
  - Stav závodu se odvodí podle data a otevřených přihlášek: příprava, přihlášky, proběhl, archiv.
- **Přihlášky:** čísla, kategorie, disciplíny, platby, VS, poznámky, souhlasy, tým, kdo přihlásil, odhlášení.
- **Štafety:** týmy s členy.

### Co se zatím nepřevede

- **Převádí se zvlášť:** seriály a výsledky závodů mimo aplikaci (od 2.6.0 se stejným převodem), účty závodníků a trenéři
  (tlačítko **Doplnit účty a trenéry**, viz Účty závodníků).
- **Nepřevádí se:**
  - heslo SMTP (zadejte ho znovu v Nastavení → E-maily),
  - historie změn z 0.21,
  - fotky závodníků a logo organizace (nahrajte znovu),
  - videa z cíle,
  - upozornění.

### Opakovaný převod

Když už ve v2 závody, osoby nebo kluby jsou, převod jde spustit znovu jen se zaškrtnutím **Smazat dosavadní závody, osoby a kluby**.
Uživatelé zůstanou. Hodí se při testování, kdy se převádí novější záloha.

## Závody a přihlášky

- **Závody:**
  - **Seznam:** nadcházející / proběhlé / vše, po měsících. Správce vidí všechny závody (zaškrtnutím i závody mimo aplikaci), pořadatel jen přiřazené.
  - **Nový závod:** název, data, stav, místo, země, disciplíny (S, T, L, PS, PT, PL, štafeta), web a popis.
    **Výchozí nastavení (od 2.9.88)** nového závodu i disciplíny přidané později: **sprint formát B bez měření času**, **technical formát A
    bez měření času**, **long distance ve vlnách: Open muži 1. vlna, Open ženy 2. vlna, všichni ostatní 3. vlna**. Vše jde v závodě změnit;
    dosavadní závody a závody převedené z 0.21 se nemění.
    **Rok závodu (pro věk)** (od 2.9.62 jako v 0.21): věk = rok závodu − rok narození – podle něj se určuje kategorie Děti (do 15 let), podkategorie
    (Junior, Master 40+…), startovné a děti ve štafetě. Výchozí je rok začátku závodu a sleduje datum; jiný rok zadejte jen výjimečně
    (např. prosincový závod, který patří do další sezóny).
    Kategorie a sady čísel se založí podle šablony ČFSAS.
    - Kategorie: Děti, Open, Sport, ParaSup × ženy a muži, Prone ženy a muži.
    - Sady čísel: Děti – Dívky, Děti – Chlapci, Open – Ženy, Open – Muži, Sport, ParaSup.
  - **Kdo zakládá a maže** (od 2.9.58 jako v 0.21): jen správce federace. Pořadatel nový závod nezaloží ani nesmaže – požádá správce, který závod založí
    a přiřadí mu ho; místo smazání může pořadatel závod archivovat.
  - **Průvodce nastavením** (od 2.8.15, jako v 0.21): otevře se sám při **prvním vstupu pořadatele** do závodu založeného v administraci (od 2.9.53 – i když závod založil správce a pořadatele přiřadil později), kdykoli znovu v **Nastavení → Průvodce nastavením**.
    Kroky: 🏁 **Závod** (údaje, disciplíny, u vícedenního závodu, který den se jede která disciplína, a od 2.9.59 zaškrtnutí **Para závod**, **Pojede se štafeta**
    a **Soutěž klubů** – podrobnosti pak v Nastavení → Para / Štafeta / Soutěž klubů) → 🏆 **Rozjížďky** (formát sprintu a technicalu, jen když se jedou) → 🌊 **Long distance**
    (startovní vlny po kategoriích, jdou nastavit už před přihláškami) → 💳 **Startovné** → ✍ **Přihlášky** (online přihlášky, GDPR) → ✅ **Hotovo**.
    Každý krok se ukládá tlačítkem **Uložit a pokračovat**, krok jde **přeskočit** nebo se k němu vrátit klepnutím na jeho název nahoře.
    **Hotovo** ukáže, co ještě chybí (prázdný ceník, správce osobních údajů, číslo účtu – s odkazem na krok), stav online přihlášek
    s tlačítkem **Otevřít přihlášky** (přepne závod do stavu Přihlášky), odkazy na web závodu a přihlášku s **Kopírovat**
    a co přijde na řadu v den závodu (harmonogram, PINy časomíry, pořadatelé).
- **Závod → Přehled:** dlaždice (přihlášeno, ke kontrole, bez čísla, zaplaceno), údaje závodu se stavem online přihlášek,
  **Kompletní export**, odkaz na veřejný web, **Připravenost** (kontrola přihlášek, čísla, platby, souhlasy, týmy štafety – s odkazem na nápravu),
  body vítěze v seriálech, počty podle kategorií a disciplín, poslední změny.
- **Závod → Registrace:**
  - **Dlaždice** jsou zároveň rychlé filtry: přihlášení, ke kontrole, nezaplaceno, bez čísla, bez souhlasu se zveřejněním, odhlášení.
  - **Filtry:** hledání podle jména, klubu, čísla a ročníku; kategorie, muži / ženy, disciplína, klub; řazení podle čísla, jména, klubu nebo nejnovějších.
  - **Seskupit do kategorií** (zapnuté): přihlášky pod barvou sady čísel.
  - **Sloupce:** číslo v barvě sady, jméno a klub, podkategorie (Děti 9, Junior, Master 40+…) barevně, ročník, disciplíny, stát, stav, startovné (✓ = zaplaceno).
  - **Přidělit čísla**, **Startovní listina** (tisk), hromadné akce po zaškrtnutí.
  - **Detail závodníka vpravo** (od 2.9.66 jako v 0.21, na širokém okně): klepnutí na řádek otevře vedle tabulky panel – číslo, jméno, klub,
    kategorie a podkategorie, stav, platba, zdroj přihlášky a členství, upozornění na neplatné číslo, ročník a věk, disciplíny, stát, stálé číslo,
    startovné s VS a úhradou, e-mail a telefon (odkazy), souhlasy, kdy se přihlásil (#pořadí), tým a poznámka. Tlačítka **Upravit** (karta),
    **✓ Zaplaceno** / **Zrušit platbu**, **QR platba**, **🖨 Potvrzení**, **Odhlásit** / **Obnovit**. S otevřeným panelem tabulka skryje
    podkategorii, ročník, stát a startovné (jsou v panelu). Šipky ↑ ↓ přepínají závodníky v panelu, **dvojklik** nebo **Enter** otevře
    kartu přímo, **Esc** panel zavře. Na úzkém okně (telefon) otevře klepnutí rovnou kartu.
  - **Klávesnice** (od 2.9.64): **↑ ↓** posouvá zvýrazněný řádek (také PageUp / PageDown, Home / End), **Enter** otevře přihlášku, **mezerník**
    ji zaškrtne pro hromadné akce, **/** skočí do hledání (z hledání **↓** nebo **Enter** zpět do tabulky), **Esc** zvýraznění zruší.
    Po zavření karty přihlášky zůstane zvýrazněný stejný řádek.
  - **Startovní listina** (od 2.8.19 jako v 0.21) ve dvou podobách:
    - *Pro kluby* – výdej čísel: každý klub na samostatné stránce, závodníci abecedně (číslo v barvě sady, ročník, kategorie a podkategorie,
      disciplíny), volitelně **startovné a platba** (zaplaceno / částka, dole *K doplacení* s VS); výběr všech klubů, jednoho klubu, nebo jen
      přihlášek podle filtru Registrace.
    - *Po disciplínách a kategoriích* – pro startéry a rozhodčí: každá disciplína na nové stránce, kategorie podle čísla (klub, podkategorie,
      sloupec ✓), long distance **po vlnách** se sloupci Start a Cíl.
    - Bez odhlášených; volitelně i přihlášky ke kontrole. Kontakty ani poznámky se netisknou, jména jsou i bez souhlasu se zveřejněním
      (listina je pro pořadatele a kluby; veřejná startovka na webu závodu souhlasy dál respektuje).
  - **Hromadná přihláška** (od 2.8.0, jako 0.21) – dva způsoby:
    - **Vybrat závodníky klubu z databáze:** napíšete klub, ukážou se jeho závodníci z databáze (už přihlášení šedě), zaškrtnete,
      kdo startuje, disciplíny nastavíte pro všechny a u jednotlivce upravíte klepnutím na zkratku, kategorie se navrhne podle poslední
      přihlášky a věku. Pak platba (**převodem – společný variabilní symbol klubu** nebo hotově) a případně **Klub potvrzuje souhlasy**.
    - **Načíst soubor:** šablona hromadné přihlášky ČFSAS (.xlsx, ke stažení v okně), CSV nebo řádky vložené z Excelu (se záhlavím).
      Náhled ukáže nové, aktualizace, beze změny, ke kontrole (možná duplicita) a chyby; u opraveného seznamu klubu nabídne odhlášení
      těch, kdo v novém seznamu chybí. Uloží se jen zaškrtnuté, volitelně se společným VS klubu.
  - **⇅ Ranking:** nasazení do rozjížděk po kategoriích (1 = nejlepší). Zápis čísla (s posunem ostatních), **1, 2, 3…** (přečíslování bez
    mezer), **Přidělit z rankingu** (pořadí podle rankingu federace), **Vymazat**. Ruční zadání má přednost před rankingem.
  - **Vybrat podle čísel** („12, 15, 30–38“) a po zaškrtnutí **Hromadná úprava…**: klub, kategorie, stát, disciplíny (přidat / odebrat /
    nastavit), souhlasy, způsob platby, sleva, stav, připojení poznámky – nejdřív náhled, co se u koho změní, pak uložení.
    **Vrátit** (od 2.9.96, jako v 0.21): poslední hromadnou úpravu závodu jde do hodiny vrátit – tlačítkem v hlášce po uložení nebo pruhem
    *↶ Vrátit hromadnou úpravu* nad tabulkou. Přihlášky, které se mezitím změnily jinak, zůstanou (aplikace vypíše kolik).
  - **Platby** (přepínač vpravo nahoře): předepsáno, zaplaceno (převodem / hotově / kartou podle skutečné úhrady), nezaplaceno, osvobozeno;
    filtr klubu, stavu a úhrady; u řádku **Převodem** / **Hotově** (od 2.7.3 se zapíše, jak bylo zaplaceno; v kartě přihlášky i kartou);
    u řádku **Zaplaceno** jedním klepnutím (a **zrušit**), hromadně po zaškrtnutí, **Tisk přehledu plateb**.
    Od 2.8.18 jako v 0.21:
    - **QR platba** (tlačítko **QR** u nezaplaceného, v kartě přihlášky, nebo hromadně): okno s QR kódem (QR Platba, v € QR SEPA), částkou,
      účtem, VS, zprávou, příjemcem a splatností; **Kopírovat obrázek** (vložit do zprávy Ctrl+V), **Stáhnout PNG**, **Kopírovat údaje**,
      na telefonu **Sdílet…**; **✓ Zaplaceno převodem**; **Tisk**.
    - **✉ Poslat e-mailem** (od 2.9.15, jako 0.21): platební údaje (částka, účet, VS, zpráva, příjemce, splatnost, IBAN) a **QR kód v příloze** –
      na e-maily z přihlášek (u společné platby všem nezaplaceným, kteří ji sdílejí), nebo na zadanou **jinou adresu** (např. trenérovi). V mřížce
      *Každý zvlášť* tlačítko **✉ Poslat všem e-mailem** (každá platba jedním e-mailem, nejvýš 300). Bez e-mailu, zaplacené a bez startovného
      se vynechají (aplikace vypíše koho). Cizincům (stát mimo CZE a SVK) přijde e-mail i anglicky. Vyžaduje nastavené e-maily (Nastavení → E-maily).
    - **QR pro víc vybraných:** *Jedním převodem (společná platba)* – vybraní dostanou společný VS (předčíslí + 9 + pořadí, jako u hromadné
      přihlášky klubu) a jeden QR na celou nezaplacenou částku; nebo *Každý zvlášť* – mřížka QR kódů k tisku nebo rozeslání.
      Kdo platí v Kč a kdo v €, jedním převodem zaplatit nejde.
    - **Společná platba / Zrušit společnou** po zaškrtnutí; u VS značka *spol.* QR kterékoli přihlášky ze společné platby je vždy na celou
      nezaplacenou částku všech, kdo VS sdílejí.
    - Hromadně **✓ Zaplaceno** s volbou úhrady (podle zvoleného způsobu / převodem / hotově / kartou) a **datem platby**.
    - **🖨 Potvrzení o zaplacení** (u zaplaceného řádku nebo hromadně): A4, jedno na platbu – jednotlivec nebo celá společná platba
      (plátce = klub), závod, příjemce, způsob a datum úhrady, závodníci s částkami, místo pro podpis a razítko.
    - **Tisk přehledu plateb**: souhrn (předepsáno, převodem, hotově, kartou, nezaplaceno, osvobozeno), převody podle VS (společná platba
      jedním řádkem), hotově, kartou, nezaplaceno.
    - Filtr stavu i *Osvobozeno* a *Cena neurčena*.
    - **Nový závodník se startovným:** po uložení okno *Zaplaceno hotově / QR platba / Později*.
- **Přidat přihlášku (+ Nový závodník):**
  - **Osoba** (od 2.9.63 jako v 0.21; od 2.9.65 nabídka ukazuje i stálá čísla): nahoře je zvláštní políčko **Najít v databázi závodníků** (jméno, ročník, klub, členské nebo stálé číslo; šipky, Enter, Esc).
    Nabídka ukáže ročník, klub, stát a poslední závod; kdo už v závodě je, má štítek *už přihlášen #n* a kliknutím se otevře jeho přihláška.
    Po výběru jsou jméno, příjmení, ročník a pohlaví **jen ke čtení** (opravuje je správce v Závodníci) a kategorie se převezme z posledního závodu, když sedí věk.
    **Zrušit výběr** propojení zruší a pole vyprázdní. Poslední řádek nabídky **＋ Nikdo z nich – zadat nového závodníka** založí novou osobu.
  - **Kategorie** (od 2.9.62 jako v 0.21): u nové přihlášky se přidělí sama podle pohlaví a ročníku – do 15 let v roce závodu Děti, jinak Open.
    Ručně ji můžete změnit (pak už ji změna ročníku nepřepíše).
    Stejné jméno, příjmení a ročník se považují za stejnou osobu.
  - **Klub:** stačí napsat název nebo alias.
  - **Startovní číslo:** musí být jedinečné v rámci sady čísel.
  - **Ostatní údaje:** disciplíny, platba, způsob platby, VS, tým, poznámka a souhlasy.
  - **Historie souhlasů:** každá změna souhlasu se zapíše.
- **Úprava přihlášky:** klepnutím na řádek. Tamtéž **Odhlásit** (přihláška zůstane jako odhlášená) a **Obnovit**.
- **Závod → Nastavení** má vnitřní menu:
  - **Závod:** údaje závodu. Disciplínu s přihláškami nejde odebrat.
    Pod formulářem tlačítko **Smazat závod…** (od 2.9.57 jako v 0.21): dialog, ve kterém se opíše název závodu, a **Smazat natrvalo**
    (jde až po správném názvu). Před smazáním se udělá záloha, záznam změn zůstává. Smazat může jen správce (od 2.9.58, i u závodu, kde není pořadatelem –
    tlačítko je pak v Nastavení pod Pořadateli), ne pořadatel ani PIN.
  - **Přihlášky a startovné:** viz Přihlašování a startovné.
  - **Startovní čísla** (od 2.9.65, jako stálá čísla v 0.21):
    - **Čísla federace se stálými čísly** (výchozí): každá sada čísel se čísluje od 1 a čísla se v různých sadách opakují jako dosud.
      Závodník se **stálým číslem** ho dostane sám – nová přihláška bez čísla z administrace i (od 2.9.87) **online přihláška**, přihláška z odkazu klubu
      a hromadné přidání; stálá čísla ostatních se nikomu jinému nepřidělí
      a ručně zadat cizí stálé číslo nejde. V kartě přihlášky je u čísla „Stálé číslo N z evidence závodníků“ a volba **Jiné číslo pro tento
      závod** (např. zapomněl číslo doma – dostane jiné, jeho stálé zůstane v závodě volné).
    - **Vlastní čísla**: stálá čísla se nepoužijí. U každé sady (kategorie a pohlaví) zadáte **Od** a případně **Do** – Přidělit čísla dá
      nejnižší volné číslo v rozsahu (když dojde, ohlásí to), sada bez rozsahu se čísluje od 1. Překrývající se rozsahy aplikace jen upozorní.
    - Tabulka sad ukazuje přihlášené, nejvyšší číslo, rezervovaná stálá čísla (čísla federace) a počet **neplatných čísel**.
    - **Kontrola:** číslo mimo rozsah sady, cizí stálé číslo nebo majitel stálého čísla s jiným číslem – v Registraci ⚠ u čísla (najetím důvod),
      dlaždice *neplatné číslo* (filtr), v kartě přihlášky pod číslem a v Přehledu → Připravenost. Uložení to neblokuje (kromě cizího stálého čísla).
  - **Výsledky:** podkategorie a celkové pořadí.
  - **Soutěž klubů:** viz Soutěž klubů.
  - **Zařízení a offline:** viz Zařízení a Závod bez internetu.
  - **Pořadatelé** (jen správce): kdo závod spravuje.

## Para (od 2.7.0, para závod jako 0.21 od 2.8.6)

**Nastavení → Para** (u závodu s kategorií ParaSup): **Hodnocení** – *Běžný závod* (ParaSup je podkategorie Sportu a jede v běžných
jízdách) nebo *Para závod* (ParaSup hlavní kategorie, čas × faktor); u para závodu **disciplíny**, v nichž para jede, **počet jízd**
Sprintu a Technicalu (při 2 a více se nejhorší škrtá) a **faktory** tříd PD1–PD4.

**Závod → Para** v para závodě má přepínač **Sprint / Technical / Long distance / Výsledky / Závodníci** (jen konané disciplíny):
- **Sprint, Technical** – časované jízdy, muži a ženy jedou společně. **Nasadit jízdy** nasadí všechny para závodníky dohromady
  (v každé jízdě s jinými soupeři); přihlášení po nasazení jsou v pruhu *Nezařazení* s tlačítkem **Zařadit**.
  U rozjížďky **▶ Start** spustí stopky; cíl se zapíše klepnutím na **Cíl** v řádku, na dlaždici v *Na trati* nebo napsáním
  **startovního čísla** + Enter. Čas a stav (DNS / DNF / DSQ) jde také **zapsat nebo opravit přímo v tabulce** (uloží se po Enter
  nebo opuštění pole; pořadí v rozjížďce se dopočítá podle času). **Zrušit start** smaže časy rozjížďky.
  Vpravo je **průběžné pořadí** (součet jízd bez nejhorší × faktor PD). **Startovky** vytisknou jízdy. Telefony mohou měřit souběžně
  (časomíra, pohled Para) – stránka se obnovuje sama.
- **Long distance** – para long se obsluhuje přímo tady (od 2.8.21): vlastní start vlny, cíl číslem, časy bez čísla, úpravy, výsledky × faktor třídy a vlastní ukončení, nezávisle na hlavním longu (nebo v mobilní časomíře, pohled Para).
- **Výsledky** – výsledky disciplín zvlášť ženy a muži a **celkové pořadí** (součet přepočtených časů).
- **Závodníci** – para závodníci s třídou PD (chybějící třída je vyznačená).

Mimo para závod zobrazuje Para seznam para závodníků a jejich výsledky; jízdy se nasazují a měří v záložkách disciplín.

## Soutěž klubů (od 2.7.0)

Pravidla jsou převzatá z 0.21 beze změny.
- **Zapnutí:** Závod → Nastavení → Soutěž klubů → **Vypsat soutěž klubů**.
  - **Druh:** *uzavřená* (jen závodníci jednoho státu, body z redukovaného pořadí – cizinci se vynechají a ostatní se posunou) nebo *otevřená* (všichni, úplné pořadí).
  - **Stát:** prázdný = výchozí stát závodu (jinak stát federace, jinak CZE).
  - **Disciplíny** (Sprint, Technical, Long distance – prone se nepočítá), **kategorie**, max. členů soupisky, min. startujících,
    počet započtených výsledků z disciplíny, z kolika různých kategorií, náhradní body, body za 1. místo.
- **Závod → Soutěž klubů:**
  - **+ Přidat klub** → vyberte klub závodu → zaškrtněte závodníky. Nabízejí se jen přihlášení za ten klub; kdo nejde nominovat, má důvod
    (jiný stát, kategorie mimo soutěž, nejede disciplínu soutěže).
  - **Upravit soupisku**, **Odebrat**. Když závodník změní klub, jeho nominace přestane platit.
  - **Pořadí** pod soupiskami (i ve Výsledcích): klepnutím na klub se zobrazí rozpis – body každého závodníka, přeškrtnuté se nezapočítaly,
    náhrady za chybějící kategorii nebo výsledek; * = průběžné.
- **Body:** umístění v kategorii (1. místo = nastavené body, výchozí 0), DNF / DSQ = počet startujících, DNS = nejvyšší počet přihlášených kategorie.
  Nejnižší součet vyhrává, při shodě rozhoduje víc lepších výsledků.
- **Veřejně:** na webu závodu ve Výsledcích **Soutěž klubů** – jen kluby a body, bez jmen.
- **Export:** list Soutěž klubů v exportu výsledků (pořadí a rozpis).
- **Převod z 0.21:** nastavení i soupisky se převzaly (při převodu i u dosavadních převedených dat – migrace 008).

## Přihlašování a startovné (od 2.1.2)

**Závod → Nastavení → Přihlášky a startovné:**
- **Online přihláška na webu.** Formulář je otevřený, když je stav závodu **Přihlášky**, online přihláška je zapnutá a nevypršela uzávěrka.
  Odkaz `…/prihlaska.php?z=<adresa-závodu>` je tu ke zkopírování; s `&lang=en` se otevře anglicky.
- **Souhlasy a zásady:**
  - **Souhlas se zveřejněním jména:** může být povinný.
  - **Zásady:** text zásad zpracování osobních údajů se ve formuláři rozbalí (řádky začínající # jako nadpisy).
  - **Správce údajů:** organizace, kontakt, doba uchování, místo, kde jsou zásady k dispozici, a od 2.9.56 IČO, sídlo, telefon a zápis v rejstříku.
    Od 2.9.92 je předvyplněno *Doba uchování* = „5 let“ a *Kde jsou zásady k dispozici* = „na vývěsce u registrace a na webu pořadatele“ (u závodu, kde zatím nic vyplněno nebylo; po uložení lze přepsat).
  - **Výchozí zásady** (od 2.9.56, jako 0.21): u závodu bez zásad a s vypnutými online přihláškami se text předvyplní šablonou; jinak ji vloží
    tlačítko **Vložit výchozí zásady**. Místa v [*** ***] se doplní z údajů správce (tlačítkem **Doplnit údaje správce do textu** a znovu při uložení);
    nevyplněné IČO, telefon a zápis v rejstříku se z věty vypustí. Co se závodu netýká (velikost trička, čip, krizový kontakt), smažte.
    **Dokud text obsahuje [*** ***], nejde zapnout online přihlašování** (aplikace vypíše, co chybí).
- **Den konání disciplín** (od 2.9.53 v **Nastavení → Závod** pod disciplínami a v prvním kroku průvodce): u vícedenního závodu podle něj počítá ceník počet dnů.
- **Startovné** (stejná pravidla jako v 0.21):
  - **Ceník:** řádek = kategorie (Děti, Open, Sport, ParaSup) a vybrané věkové podkategorie (Junior, Master 40+ …).
    Sloupec = počet dnů závodu, nebo **cena za každou disciplínu** u skupin, kde to zapnete.
  - **Termíny zvýhodněného startovného:** ceny při přihlášení do data. Prázdné pole = cena dalšího termínu.
  - **Příplatek na místě** (přihláška zadaná pořadatelem v den závodu nebo později) a **sleva pro členy** (s členským číslem).
- **Platba převodem:**
  - účet (z čísla účtu se vytvoří IBAN),
  - příjemce, zpráva,
  - **předčíslí VS** (VS = předčíslí + pořadové číslo přihlášky),
  - splatnost, SWIFT,
  - výchozí způsob platby.

  Bez účtu se platí jen hotově na místě.
- **Startovné i v eurech** (od 2.9.53, jako 0.21): zaškrtnutím se objeví druhý ceník v € (stejné skupiny, dny a termíny; **Předvyplnit z Kč**
  kurzem 25 doplní prázdné buňky), sleva pro členy a příplatek na místě v €, **IBAN a BIC pro platby v eurech** (prázdné = IBAN účtu). Závodník
  si ve formuláři zvolí měnu – cizincům (národnost mimo CZE) a v anglické verzi se předvybírají eura; platba v € má **SEPA QR**. Měnu jde
  nastavit i v kartě přihlášky, v hromadné úpravě, v hromadné přihlášce klubu a v přihlášce trenéra / odkazu pro klub. Součty v Registraci,
  Platbách a Přehledu jsou zvlášť v Kč a v €.

**Veřejný formulář (česky / anglicky):**
- **Formulář:** údaje závodníka, kategorie (Děti jen do 15 let v roce závodu), disciplíny, způsob platby a souhlasy.
  Startovné se počítá průběžně.
- **Potvrzení:** pořadové číslo, startovné s rozpisem a platební údaje s **QR platbou**.
- **Existující osoba:** když se přihlásí osoba, která už v registru je (shoda jména, příjmení a ročníku), formulář **nepřepíše** její údaje.
  Jen doplní prázdné, např. telefon. Rozdíly (jiný e-mail, klub…) zapíše do poznámky přihlášky ke kontrole pořadatelem.
  Druhá přihláška téže osoby na stejný závod přihlášku aktualizuje.
- **Kontrola proti databázi závodníků** (od 2.9.96, místo registru z 0.21): přihláška nového závodníka (online, ručně zadaná, hromadná ze souboru,
  od trenéra nebo odkazem klubu) se porovná s databází podle **jména, roku narození a členského čísla**. Přihláška dostane stav **Ke kontrole**
  s důvodem, když:
  - členské číslo má v databázi někdo jiný,
  - závodník napojený podle jména a ročníku má v databázi jiné členské číslo nebo jiné pohlaví,
  - nový závodník je v databázi s prohozeným jménem a příjmením, nebo se stejným jménem a jiným (±1) či chybějícím ročníkem.

  Důvod je v Registraci u stavu (najetím myši), v detailu závodníka a v kartě přihlášky. Po ověření **✓ Údaje jsou správně** (nebo stav *V pořádku*)
  důvod zmizí. Závodník vybraný z databáze ani přihláška z účtu závodníka se nekontrolují. Podobná jména (překlep, domácká podoba) ukazuje
  *Závodníci → Možné duplicity* – přihláška ke kontrole se totiž nenasazuje do rozjížděk.
- **Ochrana:**
  - past na roboty (skryté pole),
  - nejvýš 10 přihlášek za hodinu z jednoho zařízení,
  - každý souhlas se zapíše do historie i s verzí zásad.
- **E-mail:** závodník s účtem dostane upozornění *Přihláška přijata* (i e-mailem, viz Upozornění); bez účtu stránka po odeslání nabídne **Vytvořit účet**.

**Závod → Registrace:**
- **Sloupec Startovné:** najetím myši se ukáže rozpis. Nad seznamem je součet startovného a nezaplacených částek.
- **Hromadné úpravy:** zaškrtněte přihlášky (nebo všechny v hlavičce) a zvolte *Zaplaceno*, *Nezaplaceno*, *Ke kontrole*, *V pořádku*, *Odhlásit* nebo *Obnovit*.
- **Přidělit stálá čísla** (od 2.9.87, jen u čísel federace): majitelům stálých čísel bez čísla dá jejich stálé číslo, **ostatní zůstanou bez čísla** –
  čísla jim přidělíte až v registraci (podle velikosti, klubu…) rychlou změnou čísla v tabulce.
- **Přidělit čísla všem** (u vlastních čísel závodu *Přidělit čísla*): přihláškám bez čísla přidělí další volné číslo v jejich sadě, v pořadí přihlášení
  (majitelům stálé číslo). Odhlášené se přeskočí.
- **Karta přihlášky:**
  - **Sleva:** částka, `20 %` nebo `osvobozen`.
  - **Rozpis startovného.**
  - **VS:** prázdné pole = automatický VS, který je vidět šedě.

## Long distance a časomíra (od 2.2.0)

V závodě s long distance je záložka **Long distance**:
- **Mobilní časomíra:** odkaz otevře časomíru (`casomira.php`). V telefonu ji lze přidat na plochu jako aplikaci.
- **PINy časomíry:** **Nový PIN** – označení (např. „Cíl – Jana“) a platnost. PIN se zobrazí **jen jednou**, opište ho.
  **Upravit** (od 2.9.96) změní označení a platnost PINu; přihlášená zařízení platí do nového konce. PIN správy upraví jen PINy časomíry a ne déle, než platí sám.
  Kdo se přihlásí PINem, vidí jen časomíru tohoto závodu (žádné kontakty ani nastavení). Smazáním PINu se jeho telefony odhlásí.
  Pořadatel a rozhodčí se do časomíry mohou přihlásit i svým účtem.
- **Vlny:** u každé kategorie číslo vlny. Uložte před startem. **ParaSup** (od 2.8.12) se nevolí: v **para závodě** má vlastní start –
  vlnu za ostatními (v časomíře v pohledu Para), takže se s normálním longem nemíchá; v **běžném závodě** jede ve vlně **Sportu**
  téhož pohlaví. Vlna, ve které už para závodníci mají výsledky, se zpětně nemění (proběhlé závody zůstávají beze změny).
- **Výsledky:** průběžně podle kategorií (obnovují se samy).
- **Obsluha bez telefonu** (od 2.8.20, jako v 0.21) – celý long distance jde odjet jen v administraci:
  - **Startovní vlny:** karta každé vlny (kategorie, počty na trati / v cíli, běžící čas); **▶ Start** odstartuje vlnu hned,
    **✎ Čas startu** opraví čas (dojezdy zůstanou, časy se přepočítají), **✕ Zrušit start**. Nastavení vln je nad tím ve sbaleném ⚙ Vlny.
  - **Cíl:** napište číslo a Enter (nebo **🏁 Cíl**); **Jen čas** zapíše čas bez čísla. Má-li číslo na trati víc závodníků (různé sady),
    aplikace se zeptá, kdo dojel. U posledního dojezdu ↶ (zrušit dojezd), ⇄ (prohodit čas) a ⚠ (penalizace).
  - **Časy bez čísla:** **Přiřadit** (číslem nebo klepnutím na závodníka na trati), ✕ smazat.
  - **Výsledky** s filtrem Všichni / Jen na trati / Jen dojeto a hledáním; u závodníka na trati **🏁** (dojel teď), **Upravit**: čas na trati
    (prázdné = zrušit dojezd), stav DNF / DNS / DSQ, penalizace (+10 s … +2 min, vlastní s důvodem, s náhledem pořadí), prohození času.
  - **Ukončit závod** (na trati DNF, neodstartovaní DNS) a **Znovu otevřít**.
  - Telefony a administrace mohou měřit souběžně; zápisy z administrace jsou potvrzené (na veřejném webu hned).
- **Para long v para závodě** (od 2.8.21) jede **úplně samostatně** – vlastní vlna, start, cíl, časy bez čísla i ukončení. V záložce Long distance je jen
  hlavní long (s odkazem **Otevřít Para →**), para long obsluhujete v záložce **Para → Long distance** stejnými ovládacími prvky. Ukončení hlavního longu
  para závodníkům nic nezmění a naopak; číslo para závodníka zapsané v cíli hlavního longu se nepřiřadí (zůstane jako čas bez čísla). Totéž platí
  v mobilní časomíře (pohled Long distance × Para). V běžném závodě jede ParaSup se Sportem jako dosud.

V časomíře (od 2.7.3 rozvržení jako v 0.21): nahoře ikona a název pohledu – klepnutím nabídka **Long / Štafeta / Rozjížďky / Para**,
obnovení dat, změna závodu a jazyk. Long, štafeta a para long mají záložky **Start – Cíl – Výsledky**; po startu poslední vlny se časomíra
přepne na Cíl a zvolená záložka se pamatuje.
- **Start:** **▶ Start vlny** → do 10 s klepněte na velké **START** v okamžiku startu (zazní siréna). Bez klepnutí se start zruší.
  Čas startu jde opravit, start zrušit. **Ukončit závod** dá DNF závodníkům na trati a DNS neodstartovaným; jde znovu otevřít.
- **Cíl:** číslo na klávesnici a **CÍL**, nebo klepnutí na dlaždici závodníka. Po zápisu je v upozornění **VRÁTIT**.
  **Jen čas – číslo doplním** zapíše čas bez čísla; čas pak vyberte a klepněte na závodníka (nebo zadejte číslo a **PŘIŘADIT**).
  Pod časy startů vln (např. „1 10:40:10 2 10:40:17“) je přepínač **123 / Abc** – Abc hledá závodníky na trati podle příjmení, jména
  nebo klubu. U posledního dojezdu jsou tlačítka ⇄ (prohození), ⚠ (penalizace) a ↶ (zrušení dojezdu).
  Režimy **DNF / DNS / DSQ / ⚠ Pen.** označí závodníka klepnutím (penalizace +10 / 30 / 60 / 120 s s důvodem nebo ✕ zrušení);
  po 20 s nečinnosti se režim vrátí na Cíl.
- **Výsledky:** hledání čísla nebo jména, filtr kategorie; klepnutím na závodníka stav, penalizace, ruční čas, zrušení dojezdu nebo prohození času.
- **Přihlášení a odhlášení** (od 2.9.69): přihlašovací obrazovka časomíry má přepínač **PIN / Účet** (PIN časomíry nebo správy závodu,
  nebo e-mail a heslo pořadatele či rozhodčího – pak výběr závodu). V nabídce z titulku je vidět, kdo je přihlášen, a **Odhlásit**;
  neodeslané zápisy zůstanou v telefonu (aplikace se zeptá) a odešlou se po dalším přihlášení k tomu závodu.
- **Bez signálu:** zapisujte dál. Vpravo nahoře je ⏳ s počtem čekajících zápisů; po připojení se odešlou samy (● = vše odesláno).
  Aby se časomíra otevřela i bez signálu, otevřete ji v telefonu předem, když je signál.

## Rozjížďky (od 2.3.0)

**Závod → Sprint** a **Závod → Technical** (každá se svou prone verzí – přepínač pod nadpisem, když závod má obě).
Vpravo nahoře přepínač **Rozjížďky | Formát** (jako v 0.21; od 2.9.94 se vždy otevře Rozjížďky, do té doby se před nasazením otevíral Formát).

**Rozjížďky:**
- **Po kategoriích:** každá kategorie má sloupce kol (1. kolo, 2. kolo… Finále) s rozjížďkami; kola, která ještě nejsou nasazená,
  jsou podle harmonogramu jako „Plánováno“. U kategorie **Výsledky (průběžné / konečné)**, **Nasadit / Přenasadit**, **Smazat poslední kolo**, **Další kolo →**.
- **Podle harmonogramu:** všechny jízdy disciplíny (i prone) v pořadí č. 1, 2, 3… s časy.
- Nahoře **Nasadit všechny skupiny**, **Harmonogram dne →**, **Tisk** (od 2.8.16 jako v 0.21: každá rozjížďka na jeden list A4 na šířku
  v pořadí harmonogramu – pozice, číslo v barvě sady, jméno, klub a prázdné sloupce *Pořadí v cíli* a u měřených rozjížděk *Čas* pro ruční
  zápis; volba **Všechny nasazené**, **Jen nedojeté** nebo **Jedna rozjížďka**; jednu rozjížďku vytiskne i ikona 🖨 na její kartě), shrnutí formátu s odkazem **změnit**
  a pruh **▶ Na řadě** s tlačítkem **Zapsat výsledky**. Od 2.8.19 je aktuální rozjížďka (spuštěná, jinak první neodjetá podle harmonogramu)
  **orámovaná** se štítkem *▶ Na řadě / Jede* a odjeté mají **tmavší pozadí** – stejně v harmonogramu a ve frontě Výsledky → Zápis.
- **Karta rozjížďky:** pořadí na startu, číslo, jméno a klub; klepnutím na závodníka (⇄) ho přesunete do jiné rozjížďky téhož kola,
  dvojklikem na kartu nebo tlačítkem **Výsledky** zapíšete výsledky.

**Živá aktualizace a zapamatovaný pohled** (od 2.9.67):
- Sprint, Technical, Harmonogram i Výsledky → Zápis se **obnovují samy**: stránka se každé 2–3 s zeptá serveru, jestli se v závodě něco
  změnilo (zápis z telefonu, jiný uživatel), a jen tehdy načte data znovu. Nahoře je ukazatel **● živě · aktualizováno před N s**
  (červený = bez spojení). Karta prohlížeče na pozadí se neptá, po návratu se obnoví hned. Právě dojetá rozjížďka se na chvíli zvýrazní.
- Rozepsaná práce se nepřepíše: s otevřeným oknem (zápis výsledků, přesun závodníka…) a v Zápisu i při psaní do pole změny počkají
  (*změny čekají na zavření okna*) a načtou se po zavření. Když rozjížďku, kterou máte otevřenou, mezitím zapsal telefon nebo jiný
  uživatel, okno to ukáže – uložením byste jeho zápis přepsali.
- Pohled **Po kategoriích / Podle harmonogramu** se pamatuje v tomto prohlížeči (zvlášť Sprint a Technical, pro všechny závody) a je
  v adrese (`…/sprint/harmonogram`, `…/sprint/kategorie`) – funguje Zpět i záložka.
- V pohledu podle harmonogramu **📍 Sledovat aktuální**: stránka se po každé změně posune na rozjížďku, která je na řadě (volba se pamatuje).

**Formát** (od 2.8.25 jako v 0.21):
- **Pravidla pro všechny** (černý pruh) – klepnutím okno s volbami, uloží se hned:
  **Start: max.** (velikost rozjížďky, nejméně v rozjížďce, přeplnění), **Časy** (měříme / jen pořadí),
  **Finále** (jen A, A + B, A + B + C, všichni; velikost finále, lucky losers, nejvíc finále),
  **Průběh** (styl Rychlý / Vyvážený / Víc jízd, kol před finále, min. jízd) nebo u formátu B **Vícekolová kvalifikace** (počet kol).
- **Další nastavení formátu** po sekcích **Základ – Průběh – Finále**; při psaní ukazují karty kategorií **náhled** s neuloženými hodnotami
  (**Zrušit změny** / **Uložit pro všechny**).
- **Karty kategorií** (od největší): obrázkové schéma kol (rozjížďky → semifinále → finále), počet jízd pro finalisty A a kolik vypadne;
  rychlé volby **Kol:** (★ doporučený), **Finále**, **Lucky losers** jen pro kategorii (**vlastní nastavení**), **↺ jako ostatní**, **Schéma kol**.
- **Kategorie, které už jely, jsou zamčené** 🔒 – změna pro všechny je nemění. **Odemknout a změnit…** chce napsat **SMAZAT**; změna formátu
  pak smaže rozjížďky a výsledky kategorie a nasadí ji znovu.
- **Schéma kol** (okno): sloupce kol – rozjížďky s počty, kolik vypadne, mezi sloupci pravidlo postupu (místa z každé rozjížďky, nejrychlejší
  z ostatních), finále s lucky losers; u nasazené skupiny stav kol (dojeto / probíhá / plán). Výběr skupiny nebo **vlastní počet** závodníků,
  **vlastní hodnoty kategorie** (formát, styl, kol před finále, max. v rozjížďce, finále, velikost finále, LL – prázdné = disciplína),
  plány plánovače **Doporučený ★ / Alternativy** s **Použít tento plán pro kategorii**, **Uložit pro kategorii**, **Tisk** (A4 na šířku).
  U **formátu B** (od 2.8.26) sloupce bodovaných kol (všichni v každém kole) a finále podle bodů; kategorie může mít vlastní počet kol,
  velikost rozjížďky, finále, LL – nebo i **formát A** (pak se ukážou plány plánovače).

- **Skupiny** jsou kategorie (u prone disciplín Prone ženy a muži; ParaSup mimo para závod společně).
  Klepnutím na skupinu se zobrazí její plán a rozjížďky. Před nasazením lze vybrat jinou alternativu plánu.
- **Nasadit vše / Nasadit:** podle pole **Nasazení (ranking)** u přihlášky (1 = nejlepší), bez něj losem. Had: 1→A, 2→B, 3→C, 4→C…
  Přenasadit skupinu s výsledky jde jen s potvrzením (výsledky se zahodí).
  Kdo se přihlásí po nasazení, je u skupiny uvedený jako nenasazený – přenasaďte skupinu, dokud nemá výsledky.
- **Výsledky** u rozjížďky (od 2.7.3 jako v 0.21): klepejte na závodníky v pořadí dojezdu (opětovné klepnutí pořadí zruší), tlačítko stavu
  přepíná DNS → DNF → DSQ, čas (m:ss.d) rozhoduje při shodě umístění napříč rozjížďkami; **Zpět**, **Vymazat**, **Uložit výsledky**.
  Para časovaná jízda: jen časy, pořadí se dopočte. Uložení nahradí dosavadní výsledky rozjížďky.
  Značky: **>A**, **>B** (do finále), **Q** (postup umístěním), **q** (postup časem), **q?** (kandidát, čeká se na ostatní rozjížďky).
- **Další kolo →:** po dojetí kola nasadí další kolo podle plánu (nebo finále podle bodů). **Smazat poslední kolo** vrátí skupinu o kolo zpět.
- **Lucky losers:** jakmile dojede nižší finále, jeho nejlepší se sami objeví ve vyšším finále (značka LL).
- **Pořadí** skupiny: konečné po dojetí finále, do té doby průběžné.
- **Přesun závodníka** (od 2.3.1): klepnutím na závodníka v rozjížďce, která ještě nejela, ho přesunete do jiné rozjížďky téhož kola.
- **Pozdě přihlášení** (od 2.3.1): u skupiny jsou uvedení jako nenasazení s tlačítkem **+ jméno**. Zařadí se do rozjížďky 1. kola
  (předvybraná je nejméně plná), u bodovaných kol a para jízd do rozjížďky v každém kole. Jen dokud ty rozjížďky nejely.

**Závod → Harmonogram** (od 2.3.1, od 2.7.0 samostatná položka; přepínač Sprint / Technical; Prone a para jízdy jsou v něm také):
- **Časová osa dne:** barevné bloky jízd (barva sady čísel kategorie, šířka podle délky), aktuální jízda orámovaná, počet jízd, odhad konce, upozornění.
- **Nastavení:** začátek, délka jízdy (min), přechod mezi jízdami, polední pauza (jízda, která by ji nestihla, jede až po ní),
  pořadí jízd po kategoriích nebo střídavě, pauza mezi koly kategorie a konec dne (obojí jen upozorní).
- **Kola okruhu:** minuty na kolo okruhu a počet kol v rozjížďce (R), semifinále (SF) a **v každém finále** (A, B, C… – sloupce do posledního
  konaného finále, od 2.9.4 jako v 0.21; nižší finále bez hodnoty jede jako B) – pro všechny i zvlášť pro kategorii (prázdné = jako všichni).
  Délka jízdy = kola × minuty + přechod; bez minut se použije délka jízdy.
- **Pevný začátek kola** (R1, R2, SF, F) a **pořadí kategorií** – přetažením za úchyt ⠿ (od 2.8.22).
- **Jízdy:** čas od–do, skupina s **barevnou tečkou kategorie** (barva sady čísel, od 2.9.4 jako v 0.21), počet závodníků; kola, která ještě
  nejsou nasazená, jsou „plánováno“ podle plánu skupiny.
- **Kontrola (od 2.9.4 jako v 0.21)** – sloupec u každé jízdy: *odpočinek 45 min* (od konce předchozího kola téže kategorie), *na řadě*,
  *jede se*, *odjeto*; žlutě *jen 15 min po Rozjížďka 2 (pauza 30 min)* – méně než **Pauza mezi koly**; červeně kolo, které jede dřív než
  předchozí kolo kategorie. Žlutě i **závodník ve dvou kategoriích** harmonogramu (např. Sprint i Prone Sprint), když jeho jízdy jdou
  po sobě s menším odstupem než pauza mezi koly (nejméně 10 min) nebo se překrývají. Nad seznamem je souhrn: mezi kterými koly kategorie
  chybí pauza (poslední jízda jednoho kola → první jízda dalšího) a kterým závodníkům jízdy kolidují. Problémové jízdy jsou orámované
  i na časové ose; nahoře počet upozornění / *bez konfliktů*.
  Pořadí změníte **přetažením za úchyt ⠿** na začátku řádku (od 2.8.22, jako v 0.21 – myší i prstem; z klávesnice šipkami na úchytu).
  Při tažení ukazuje čára, kam jízda dopadne; červená čára s důvodem = sem nejde (odjeté jízdy 🔒 jsou zamčené a nic se před ně nedá,
  kola kategorie musí jít za sebou: rozjížďky → semifinále → finále). **Automatické pořadí** ruční změny zruší.
  Přenasazená skupina se vrátí do automatického pořadí.
- **+5 / +10 min:** zpoždění všech čekajících jízd; **Zrušit zpoždění**.
- Čísla jízd (#) a časy z harmonogramu vidí i časomíra.

## Štafeta (od 2.3.1)

**Závod → Štafeta** (u závodu s disciplínou Štafeta):
- **Nastavení:** členů týmu, nejvýš dospělých mužů a žen (dítě do 15 let v roce závodu může nahradit kohokoli), startovné za tým, popis trati.
- **Nový tým:** název a členové v pořadí úseků (hledání podle jména, čísla nebo klubu). Člen musí být přihlášený na závod
  (do štafety nemusí mít disciplínu Štafeta) a smí být jen v jednom týmu. **Číslo týmu** = číslo člena na posledním úseku.
- **Zaplaceno** zaškrtnutím; nahoře součet startovného a nezaplaceno. Tým se zápisem v měření smazat nejde (dejte mu DNS).
- **Měření** v časomíře: štafeta je mezi disciplínami nahoře a měří se jako long distance (Start, Cíl číslem nebo klepnutím, stavy,
  penalizace, ukončení). Pořadí a časy jsou v záložce Štafeta.
- **Měření v administraci** (od 2.8.23, jako long distance od 2.8.20 – závod obsloužíte i bez telefonu): karta **⏱ Měření** pod týmy –
  ▶ Start (stopky, ✎ čas startu, ✕ zrušit start), cíl číslem týmu + Enter (nebo 🏁 Cíl), Jen čas a Přiřadit, poslední dojezd ↶ ⇄ ⚠,
  výsledky s 🏁 / Upravit (čas, DNF / DNS / DSQ, penalizace, prohození), Ukončit závod / Znovu otevřít. Telefony mohou měřit souběžně.

**V časomíře** (stejná aplikace a PIN jako u long distance; od 2.7.3 jako v 0.21, jedna obrazovka bez záložek) – pohled **Rozjížďky**,
disciplíny (Sprint, Technical, Prone) v čipech nahoře:
- **Jízda:** výběr „č. 1 · Děti – Dívky · 1. kolo, rozjížďka 1 · 10:00“ (✓ = zapsáno), tlačítko **▶ Na řadě** skočí na první nezapsanou.
- **START ROZJÍŽĎKY** (když se měří časy) → do 10 s klepnout na velké **START** (siréna). **Zrušit start** ho zruší.
- **Seznam závodníků:** klepejte v pořadí dojezdu (opětovné klepnutí pořadí zruší, čas od startu se vezme z okamžiku klepnutí),
  tlačítko stavu přepíná DNS → DNF → DSQ. Nahoře „Dojezd: 5 → 3 → …“, klepnutí do 1 s po sobě označí **těsný dojezd**.
- **Zpět**, **Vymazat**, **Uložit** – uloží celou rozjížďku (výsledek platí hned) a přejde na další jízdu. **⚠ K potvrzení** (od 2.9.68) uloží
  výsledek s důvodem (těsný dojezd – předvybrán při těsném dojezdu, protest, jiné) a poznámkou; čeká na potvrzení pořadatelem. Bez signálu se
  uložení odešle samo (⏳).
- **Rozjížďky k potvrzení v telefonu** (od 2.9.69): když nějaká rozjížďka čeká na potvrzení (uložená *K potvrzení*), svítí na **všech
  telefonech** časomíry nahoře oranžové **⚠ K potvrzení: N**. Klepnutí otevře seznam s důvodem a poznámkou; **Otevřít** přepne na rozjížďku
  (pohled, disciplína, jízda). U čekající rozjížďky je pruh *Čeká na potvrzení* s tlačítky **🎬 Foto finiš a video** a **✓ Potvrdit**.
  Potvrdit smí jen telefon přihlášený **účtem pořadatele** nebo **PINem pro správu závodu** (i rovnou ze seznamu ✓); s PINem časomíry se
  tlačítko nezobrazí – pořadí jde opravit a uložit znovu (Uložit = platí, nebo znovu K potvrzení). Ve výběru jízdy má čekající rozjížďka ⚠.
- **🎬 Foto finiš a video v telefonu** (od 2.9.69, u rozjížďky po startu nebo zápisu): nejdřív se načte jen **pás foto finiše** (malý obrázek) –
  klepnutím nebo tažením se posouvá kurzor (žlutý) s časem snímku a časem od startu, přiblížení *Celý / 2× / 4× / 8×*, červeně průjezdy
  kamery, modře klepnutí časoměřiče s číslem; ◀ ▶ po snímku, ⏪ ⏩ po 10, posuvník. **Video** se stáhne až tlačítkem *Načíst video (N MB)*
  (šetří data) a jde s kurzorem, ▶ 0,25× přehraje zpomaleně. **⛶** (od 2.9.73) roztáhne pás **na celou výšku obrazovky** (bez videa, ovládání
  v tenkých lištách), **↻** ho otočí na šířku i při zamčeném otáčení telefonu, ✕ zpět. Víc videí k rozjížďce = přepínač nahoře. Značky a návrh pořadí z foto finiše
  zůstávají v administraci.
- **Čas bez čísla** (od 2.8.10, rozjížďky s měřením času a para jízdy): když číslo nestihnete přečíst, klepněte po startu na
  **⏱ Čas bez čísla** v okamžiku dojezdu. V řádku *Dojezd* se objeví štítek **? 0:52.3**, který **drží místo v pořadí** (kdo dojede
  po něm, je o místo níž). Číslo přiřadíte později: klepněte na štítek a pak na závodníka – převezme místo i čas. Ve výběru jde čas
  také **smazat**. **Uložit výsledky** s nepřiřazeným časem nejde, dokud někdo z rozjížďky nemá výsledek (místo, čas nebo stav);
  když už ho mají všichni, aplikace se zeptá a nepřiřazené časy zahodí. U para jízdy dostane závodník jen čas (pořadí se dopočte).
  V administraci (Závod → Para) je stejné tlačítko u měření: štítek vyberte a stiskněte **Cíl** u závodníka (v tabulce, na dlaždici
  nebo číslem) – zapíše se okamžik původního klepnutí. Nepřiřazené časy si administrace pamatuje i po obnovení stránky.
- **Úloha telefonu** (od 2.9.21): pod výběrem jízdy přepínač **Start i cíl / Jen start / Jen cíl** (pamatuje se v telefonu).
  *Jen start* – startér: ▶ Start, Zrušit start a po startu **Další jízda →**; dojezdy ani uložení výsledků se nezobrazují.
  *Jen cíl* – bez startu: dokud start z telefonu startéra nedorazí, ukazuje *Čeká se na start* (stav se ověřuje každé 2 s), dojezdy jde klepat
  hned (⚑ Dojezd s přepínačem **⇱ Velké** i bez startu, klepání na závodníky). *Start i cíl* = jeden telefon dělá obojí jako dosud.
- **Start a cíl na dvou telefonech** (od 2.9.20): čas jízdy = dojezd − start, oba okamžiky v čase serveru. Časomíra si proto hodiny
  telefonu ověřuje sérií malých dotazů na server (po spuštění, každou minutu a těsně před startem rozjížďky) a u rozjížďky s měřením času
  ukazuje **⏱ hodiny ±X ms** – zeleně do ±50 ms, oranžově víc (slabý signál), červeně *neověřené* (bez spojení). Klepnutím se hodiny ověří znovu.
  Telefon v cíli **nemusí start znát**: klepejte dojezdy (i ⚑ Dojezd) hned – zapíše se okamžik klepnutí a čas jízdy se dopočte, jakmile
  start z druhého telefonu dorazí na server (i když výsledky v cíli uložíte dřív). Když start i dojezdy měří jeden telefon, přesnost hodin nehraje roli.
  Pokud součet nejistot obou telefonů přesáhne 50 ms, ukáže to časomíra (*⚠ časy rozjížďky ±X ms*) i **Výsledky → Zápis** – postup časem
  s menším rozdílem ověřte (foto finiš).
- **Dojezd – velké tlačítko** (od 2.8.13): tlačítko času bez čísla se jmenuje **⚑ Dojezd**. Přepínač **⇱ Velké / ⇲ Malé** vedle stopek
  ho zvětší **přes celé okno** (od 2.8.14) – časoměřič nemusí koukat, kam klepe, a sleduje dojezdy; tlačítko ukazuje, kolikáté místo
  příští klepnutí zapíše, poslední čas a stopky. Zpět na malé (přiřazení čísel, seznam) přepne **⇲ Malé** v rohu. Výchozí je malé,
  volba se pamatuje v telefonu (v administraci v prohlížeči). Čas se zapíše už při dotyku; každý dojezd **zazní klaksonem** a krátce zavibruje
  (zvuk zazní až po prvním dotyku na stránce – pravidlo prohlížečů; v telefonu nechte zapnutý zvuk).
- **Přiřadit časy** (od 2.8.11): u těsných dojezdů, kdy časoměřič naťuká všechny průjezdy jen jako čas bez čísla, zapněte
  **≡ Přiřadit časy (n)** a klepejte na závodníky v pořadí, jak dojeli – každý dostane nejstarší nepřiřazený čas (pruh ukazuje
  „další: 3. místo · 0:52.3, zbývá 2“). **Vrátit poslední** vrátí čas zpět mezi nepřiřazené, **Hotovo** režim vypne; po posledním
  čase se vypne sám. Zbytečný čas smažete i v režimu (klepnout na štítek → Smazat čas) a **Čas bez čísla** jde přidávat dál
  (zařadí se na konec). V administraci (Para) se stiskne **Cíl** u závodníka; Vrátit poslední tam zruší uložený cíl.
- **Para** (pohled Para v para závodě): časované jízdy na stejné obrazovce – po startu jízdy klepnutí na závodníka zapíše čas jízdy
  (cíl − start), opětovné klepnutí ho smaže; čas jde zapsat i ručně (m:ss.d). Para long je na téže stránce jako long.

## Kamera v cíli (od 2.9.16, jako 0.21.30)

Mobilní časomíra má pohled **📹 Kamera** (nabídka po klepnutí na název nahoře). Telefon na stativu snímá cílovou čáru a při průjezdu
sám nahraje krátké video s předzáznamem a dozáznamem. Čas každého snímku je **serverový** – stejný jako u dojezdů zapsaných časomírou.
- **Přihlášení:** PIN časomíry nebo účet pořadatele. Kamerový telefon je samostatný telefon, cíl se dál zapisuje druhým (nebo v administraci).
- **▶ Zapnout** spustí kameru (prohlížeč se zeptá na povolení). **Na výšku** nahrává video na výšku, **na šířku** na šířku (obraz zabere
  celou výšku displeje, ovládání je vpravo). Má-li telefon zamčené otáčení obrazovky, kamera pozná polohu podle naklonění a pohled otočí sama.
- **Cílová čára:** azurová čára v obraze; body **A** a **B** posunete tažením, celou čáru tažením za její střed. Pro polohu na výšku a na šířku
  se nastavuje zvlášť. Zelená šipka ukazuje směr, ve kterém se průjezd počítá (v ⚙ *oba směry* nebo *jen ve směru šipky*, ⇄ otočí šipku).
- **Detekce:** pruh pod obrazem ukazuje, jak velká část čáry se změnila (oranžová značka = práh). Překročí-li práh, nahraje se video.
  Na vodě reaguje i na vlny a odlesky – když se video spouští zbytečně, snižte v ⚙ citlivost nebo zvyšte práh, případně zužte pásmo čáry.
- **● Nahrát** spustí ruční záznam, **■ Stop** ho ukončí (nejdéle do *Nejdelší klip*). Vypnutím *Nahrávat automaticky* v ⚙ zůstane jen ruční záznam.
- **⚙ Kamera:** předzáznam a dozáznam, snímky za sekundu, rozlišení (720p / 1080p), formát (MP4, když ho prohlížeč umí, jinak WebM),
  kvalita, přední / zadní kamera, zvuk při průjezdu (🔊, *Vyzkoušet*).
- **Odeslání:** video se nejdřív uloží v telefonu a pak odešle po částech. Bez signálu počká a odešle se samo (seznam *Videa z tohoto telefonu*:
  ⬆ procenta, ✓ na serveru). Telefon může mezitím přepnout na jiný pohled časomíry – kamera běží dál.
- **Administrace:** v menu závodu je položka **Videa** (od 2.9.93 vždy, i před prvním videem – lze rovnou nahrát video z kamery; do 2.9.92 *Videa z cíle* jen se záznamy), s počtem videí. Seznam videí s filtrem *Vše / K dojezdu / Bez dojezdu*
  a přehrávač: ◀ snímek / snímek ▶, ±1 s, rychlost, posuvník se značkami průjezdů, tlačítka průjezdů, **čas snímku** (serverový) a přes video
  **čas a cílová čára** (přepínač). Video se při otevření načte celé do prohlížeče (poslední 3 zůstávají v paměti), pak jde posouvat kamkoli.
  **⬇ Stáhnout** stáhne čisté video, **⬇ S časem a čarou** ho v prohlížeči přepočítá s vypáleným časem a čarou (trvá jako video).
- **Long distance (i para long):** u dojezdu a času bez čísla, ke kterému je video (±3 s), je **🎬** – otevře přehrávač na čase dojezdu
  (ukazuje i rozdíl snímku proti zapsanému času). Tlačítko **🎬 Videa z cíle** otevře všechna videa.
- **Průjezdy kamerou bez dojezdu:** když kamera zaznamenala průjezd, ale do 2 s není zapsaný žádný dojezd ani čas bez čísla, ukáže se
  v Long distance karta **🎬 Průjezdy kamerou bez dojezdu**: *🎬 Video* ukáže, kdo to byl, **+ Čas bez čísla** zapíše čas průjezdu
  (pak ho přiřadíte jako obvykle). Totéž jde z přehrávače: *+ Čas bez čísla z tohoto snímku*.
- **Mazání:** jen pořadatel (ne PIN) – u videa *Smazat*, dole *Smazat bez dojezdu* a *Smazat vše*; od 2.9.78 i **vybraná videa** – zaškrtávátka v seznamu, *Vybrat vše v seznamu* (podle filtru) a *Smazat vybraná (N)*.
- **Nahrávat podle dojezdů** (od 2.9.78, ⚙ Kamera): kamera v časomíře spustí záznam s předzáznamem, když časoměřič na jiném telefonu klepne první dojezd rozjížďky, a skončí po posledním dojezdu (+ nastavené sekundy), nejpozději po nastavené době. Předzáznam nastavte aspoň 4 s (signál jde přes server asi 1–2 s). Videa, která se teprve nahrávají, zůstanou.
  U archivovaného závodu nabídne stránka smazání (videa zabírají místo); nahrávat do archivovaného závodu už nejde.
- **Kde videa leží:** ve složce s daty mimo web (`video/<závod>/`, zakázaná pro web). Přehraje je jen pořadatel a rozhodčí závodu a PIN časomíry
  toho závodu (`video.php` s kontrolou přihlášení). Do záloh, exportů ani offline balíčku se nedostanou. Jedno video nejvýš 300 MB a 10 minut.
- **Telefony:** Android (Chrome) i iPhone (Safari, iOS 15 a novější).
- **Přiblížení a objektiv** (od 2.9.22, od 2.9.23 přímo v obraze): po zapnutí kamery jsou v pravém dolním rohu obrazu volby **0,5 / 1 / 2 / 3 / 5**
  (jen ty, které telefon umí; zvolená žlutě), **⇕** otevře posuvník pro jemné nastavení; přiblížit jde i **dvěma prsty** v obraze. Na telefonech s více zadními objektivy se pod 1× přepne na **širokoúhlý**, nad 2–3× na **teleobjektiv** (jako v aplikaci
  Fotoaparát). Volba se pamatuje v telefonu. Pro cíl je nejlepší **1×** (hlavní kamera – nejvíc světla, nejvíc snímků/s); širokoúhlý ohýbá okraje
  obrazu, cílovou čáru pak mějte uprostřed; teleobjektiv se hodí jen při dobrém světle, když telefon stojí daleko od bójí. Přiblížení umí hlavně
  Chrome na Androidu; kde ho telefon nebo prohlížeč nenabízí (často iPhone), ukáže se *přiblížení nenabízí*.
- **Otáčení telefonu** (od 2.9.19 i v nainstalované časomíře, jako 0.21.34): časomíra se otáčí s telefonem – na šířku má kamera obraz přes
  celou výšku a ovládání vpravo, ostatní pohledy se roztáhnou do šířky. Má-li telefon zamčené otáčení obrazovky, pohled Kamera se podle
  naklonění otočí sám (i s okny nastavení). Kdo má časomíru nainstalovanou z dřívější verze, musí ji **odinstalovat a nainstalovat znovu**
  (Android si zámek na výšku pamatuje z instalace).
- **Zařazení do programu** (od 2.9.17, jako 0.21.58): každé video má **štítek**, kam patří – *Sprint · Open – Muži · Finále A* (rozjížďka podle
  startu z časomíry, do dalšího startu disciplíny, nejvýš 15 min, nebo podle klepnutí časoměřiče), *Long distance* (dojezd v čase videa ±3 s), *Štafeta*.
  Filtr videí: *Vše, Sprint, Technical, Long distance, Štafeta, Nepřiřazená*. Z Long distance (a Štafety) se tlačítko 🎬 Videa z cíle otevře s jejím filtrem.
  *Smazat nepřiřazená* nemaže videa zařazená do programu.
- **🔗 Spárování videa s rozjížďkou** (od 2.9.17, jako 0.21.60): rozjížďka bez měření času nemá start ani klepnutí časoměřiče, podle kterých by se video
  našlo samo. V přehrávači **🔗 Spárovat s rozjížďkou…** → vyberte rozjížďku → **Spárovat** (štítek 🔗, ✕ spárování zruší). Ve foto finiši rozjížďky
  **🔗 Spárovat s touto rozjížďkou**. Ruční spárování má přednost před automatickým. Přenasazením rozjížděk spárování zanikne.
- **📷 Foto finiš** (od 2.9.17, jako 0.21.55): telefon při nahrávání z každého snímku vezme řadu bodů přesně na **cílové čáře** a poskládá je vedle
  sebe – vznikne pás *vodorovně čas, svisle cílová čára*. Kdo čáru neprotíná (břeh, bóje), slije se do vodorovných pruhů; každý závodník se objeví
  v okamžiku, kdy jeho prkno čáru protne. Pás se nahraje spolu s videem a v přehrávači je pod videem:
  - **klepnutí / tažení v pásu** posune video na ten snímek (čas snímku u žlutého kurzoru), přehrávání posouvá kurzor; zoom *Celý / 1× … 8×*,
  - **⛶** (od 2.9.73) roztáhne pás na **celou výšku okna** – nahoře čas snímku a čas od startu, ◀ ▶ a šipky ← → po snímku (Shift po 10), Esc nebo ✕ zpět,
  - **＋ Značka na kurzoru** – značky v pásu (modře, číslované) a v tabulce s časem a rozdílem od první značky; *těsně* = do 0,2 s za předchozí;
    ◎ na snímek značky, ⇥ posune značku na kurzor, ✕ smaže,
  - **⚡ Značky z průjezdů** najde průjezdy v pásu samo (vše, co se výrazně liší od vody a břehu; značka na prvním sloupci = špička prkna).
    Značky vždy zkontrolujte – na vodě může průjezd „najít“ i vlna nebo pádlo,
  - u videí bez pásu **Vytvořit foto finiš z videa** (video se přehraje a pás se uloží – trvá jako video; potřebuje uloženou cílovou čáru).
  Přesnost je **jeden snímek** (30 snímků/s ≈ 0,03 s). **Kamera musí stát v prodloužení cílové čáry** (z boku, kolmo na trať) a čára v obraze
  ležet na spojnici cílových bójí.
- **Foto finiš u rozjížděk** (od 2.9.17, jako 0.21.55): v zápisu výsledků rozjížďky (**Výsledky → Zápis** nebo okno *Výsledky* rozjížďky ve Sprintu /
  Technicalu) tlačítko **📷 Foto finiš** otevře videa rozjížďky (spárovaná, jinak podle startu nebo klepnutí; filtr *Této rozjížďky*). Na špičku prkna
  každého závodníka dejte značku a vyberte, kdo to je. **Navrhnout pořadí** (u rozjížďky se startem *a časy* od startu) vrátí do zápisu výsledků
  **návrh ke schválení**: pořadí s porovnáním se zapsaným (*zapsáno: 2.*), sporné dojezdy *těsně*. **✓ Použít návrh** přepíše pořadí (a časy) v zápisu –
  uloží se teprve uložením výsledků; **Zahodit návrh** nechá zapsané. Neoznačení závodníci zůstanou za označenými. Značky mohou být i ve víc videích.
- **Kamera + časoměřič na dvou telefonech** (od 2.9.17, jako 0.21.56): jeden telefon u cílové čáry jako **📹 Kamera**, na druhém časoměřič v **🏁 Rozjížďkách**
  klepe závodníky v pořadí dojezdu. Časomíra s výsledkem uloží i čas každého klepnutí (i u rozjížděk bez měření času). Ve foto finiši pak **⚡ Značky
  z průjezdů** spojí průjezdy kamery se závodníky podle pořadí klepnutí: zpoždění klepnutí se dopočte samo, falešné průjezdy (vlna) se přeskočí.
  Značka *odhad* = kamera průjezd nenašla, značka je podle klepnutí – posuňte ji na špičku prkna. U **těsného dojezdu** (klepnutí do 1 s po sobě)
  rozhodne pohled do pásu – u značky vyberte správného závodníka. Pak *Navrhnout pořadí* a schválit jako obvykle.
- **📷 Video z externí kamery** (od 2.9.18, jako 0.21.66): když telefon s časomírou u cíle nebyl, nahrajte video z jiného telefonu nebo akční kamery
  (GoPro, DJI Osmo…). **Long distance → 📷 Video z kamery** (nebo **Videa**) → **⬆ Nahrát video z kamery**, vyberte soubor MP4 / MOV / WebM
  (nejvýš 10 minut a 300 MB – delší video zkraťte v aplikaci kamery na úsek s dojezdy). Video musí být v kodeku **H.264**: HEVC (H.265) prohlížeč
  většinou nepřehraje – iPhone: *Nastavení → Fotoaparát → Formáty → Nejkompatibilnější*, GoPro / DJI: kodek H.264. Nahrává se po částech
  a při výpadku spojení stačí soubor vybrat znovu. Z okna rozjížďky (🎬 / 📷) se nahrané video rovnou spáruje s rozjížďkou.
- **Srovnání času externího videa**: hodiny kamery nejdou přesně, proto se čas videa jen **odhadne** z času souboru (štítek *čas odhadnutý*). Najděte
  ve videu snímek, kde dojíždí závodník s dojezdem v long distance, napište jeho **číslo** a klepněte **dojíždí ✓** – čas celého videa se posune
  podle jeho dojezdu. Bez měření stačí do *čas snímku* napsat čas zobrazeného snímku (např. z hodin v záběru) jako `hh:mm:ss.d` a **Nastavit**.
  Po srovnání se video zařadí k dojezdům a do programu jako video z časomíry; srovnání jde kdykoli zopakovat.
- **Foto finiš ze zpomaleného videa** (od 2.9.24): většina telefonů natočí ve Fotoaparátu **zpomalené video 120 nebo 240 snímků/s** – foto finiš
  z něj má sloupec každé ~4 ms (z časomíry ~33 ms). Postup: telefon na stativ z boku v prodloužení cílové čáry (během videa se nesmí hýbat),
  natočit zpomaleně dojezd, nahrát (**⬆ Nahrát video z kamery**), v přehrávači **✎ Zakreslit cílovou čáru** (body A a B tažením na cílové bóje)
  → **Uložit čáru** → pod videem **Vytvořit foto finiš z videa** (přehraje se zpomaleně, trvá déle než video), pak značky a návrh pořadí jako jindy.
  Aplikace sama pozná, kolik snímků/s video má (*ve videu 240 snímků/s*). Některé telefony ale zpomalené video ukládají jako 30 snímků/s,
  které se přehrává pomalu – pak v řádku videa nastavte **Zpomalení** (240 → 30 = **8×**), časy se přepočítají (*skutečně 240 snímků/s*).
  Změna zpomalení zruší srovnání času – čas srovnejte až po ní. Nová čára smaže dosavadní pás foto finiše.
- **📱 Foto finiš v aplikaci pro Android** (od 2.9.31): telefon na stativu natočí dojezd zpomaleně (např. 1280×720 · 480 snímků/s), sám složí
  pás foto finiše z každého snímku a pošle ho k rozjížďce – bez nošení videa k počítači. Postup: v aplikaci **Přihlásit PINem** (PIN časomíry),
  zvolit kameru a **📷 Otevřít kameru** – obraz přes celou obrazovku, otáčí se s telefonem (od 2.9.32). Nahoře rozjížďka (⟳ obnoví seznam)
  a přesnost hodin, v obraze přetáhnout body **A** a **B** na cílové bóje, dole │ ─ (čára přes střed), ↻ (pootočí obraz, kdyby ho telefon
  otočil špatně) a velké tlačítko **⏺** před dojezdem / **⏹** po dojezdu (nejvýš 20 s). Když se obraz po spuštění zasekne
  (některé telefony, např. LG G8), aplikace sama přepne na jiný způsob náhledu; ručně ho přepíná 👁 nahoře (od 2.9.33). Způsoby: *OpenGL*,
  *systémový* a *jen před natáčením* (od 2.9.35 – náhled běží normálně, při ⏺ se kamera přepne na zpomalené snímání bez náhledu, obraz při
  natáčení stojí, natáčení začne asi o 1 s později). Když se aplikace zasekne úplně, zavřete ji – při dalším otevření kamery zkusí další způsob.
  **Telefony, které aplikacím nedovolí plné zpomalené snímání** (LG G8: jen 30–60 snímků/s místo 120–240, i když ho nabízejí): aplikace po
  natočení (i po testu telefonu) upozorní „⚠ Telefon snímá jen … snímků/s“ a na úvodní obrazovce u volby kamery ukáže naposledy naměřené
  snímky/s. Pro takový telefon použijte zpomalené video z jeho Fotoaparátu a nahrajte ho v administraci (📹 Videa → ⬆ Nahrát video).
  Od 2.9.34: **zoom** tlačítky 1× 1,5× 2× … nad ⏺ nebo dvěma prsty v obraze (při natáčení ne; čáru zakreslete až po zoomu).
  **⏱ Automaticky:** zapnout, nastavit *začít … s po startu* (např. 40 s u sprintu – dojezd prvních) a *natáčet … s* (nejvýš 39 s při 480
  snímcích/s, 60 s při 240). Když časomíra zapíše start rozjížďky, aplikace ji sama vybere, odpočítává a natáčení spustí i zastaví; ⏺ / ⏹ jde dál
  i ručně. **Průjezdy:** telefon v pásu najde průjezdy čárou (červené čáry v náhledu pásu, počet v popisu) a pošle je s pásem – v administraci
  jsou značky foto finiše hned připravené (a s klepnutími časoměřiče se spárují s čísly), stačí je zkontrolovat a doplnit závodníky. Telefon pás složí (asi 1,6× déle, než trval záznam) a pošle;
  v administraci je pak u rozjížďky v **📷 Foto finiš** (a v 📹 Videa jako *📱 foto finiš z aplikace*) – značky, návrh pořadí, Použít jako jindy.
  Časy sloupců jsou serverové (aplikace srovná hodiny proti serveru). Bez rozjížďky (nebo bez přihlášení) se pás spáruje v administraci,
  resp. odešle po přihlášení (**Odeslat znovu**). Video zůstává v telefonu (posledních 20 záznamů). **⬆ Nahrát video** (od 2.9.73, aplikace 0.14) – tlačítko se objeví po odeslání pásu a nahraje
  video k tomuto záznamu po částech (po výpadku stačí klepnout znovu, naváže); na mobilních datech se aplikace nejdřív zeptá (video má desítky MB).
  Pak jde video přehrát s kurzorem foto finiše v administraci i v časomíře (🎬 Foto finiš a video).
  **Vzhled aplikace** (od 2.9.77, aplikace 0.18) jako web: černá hlavička, karty *Závod* (přihlášení, hodiny, *Přihlásit PINem* / *Změnit závod / PIN*),
  *Kamera* (volba a naměřené snímky/s) a *Záznamy* (počet, místo, kolik čeká na odeslání), velké tlačítko **📷 Otevřít kameru**; tmavý motiv
  podle nastavení telefonu. V kameře nahoře rozjížďka přes celou šířku, pod ní hodiny a automatika, **⏱** automatika a **⋮** (obnovit rozjížďky,
  jiný způsob náhledu, Záznamy); dole │ ─ ↻, ⏺ a **zoom** – tlačítko s aktuálním přiblížením (např. *2,4×*): klepnutí otevře posuvník
  (1× … nejvíc, klepnutí na krajní hodnotu skočí na ni), **dvojklik vrátí 1×**, dál jde přibližovat dvěma prsty. Telefon naležato má ovládání
  ve sloupci vpravo, obraz přes celou výšku.
  **⏱ Natáčení podle dojezdů** (od 2.9.78, aplikace 0.19): v ⏱ volba *Podle dojezdů z časomíry* – *předzáznam … s před prvním dojezdem*
  (1–10 s, výchozí 5), *nejdéle … s od prvního dojezdu*, *konec … s po posledním dojezdu*. Aplikace drží posledních pár sekund videa
  v paměti (od 2.9.79 pořád, ne až po startu – funguje i u **rozjížděk bez měření času**, které se v časomíře nestartují). Když časoměřič na jiném telefonu (pohled Rozjížďky) klepne **první dojezd** (závodníka
  nebo ⚑ Dojezd), aplikace rozjížďku vybere a uloží video od předzáznamu před ním; natáčení skončí po posledním dojezdu (klepnuto tolik dojezdů, kolik je
  závodníků, nebo uložený výsledek) + nastavené sekundy, nejpozději po nastavené době. Video i pás tak obsahují jen dojezdy. Volba *Podle startu
  rozjížďky* (X s po startu) zůstává. Způsob náhledu *jen před natáčením* předzáznam neumí – natáčení pak začne s prvním dojezdem.
  Signál dojezdu jde přes server (jen online, asi 1–2 s) – časomíra posílá při každém klepnutém dojezdu krátkou zprávu, výsledek se ukládá
  dál až tlačítkem Uložit.
  **Hromadné mazání záznamů** (od 2.9.78): v 🗂 Záznamy **☐ Vybrat** (nebo dlouhé podržení řádku), zaškrtnout, rychlé volby *Odeslané*
  (pás i video už na serveru) a *Vše*, **🗑 Smazat (N)** – před smazáním aplikace upozorní, kolik vybraných má pás nebo video jen v telefonu.
  **🗂 Záznamy** (od 2.9.74, aplikace 0.15) na úvodní obrazovce aplikace: seznam uložených záznamů (nejnovější nahoře) s náhledem pásu, rozjížďkou,
  délkou, snímky/s, průjezdy a stavem *Pás ✓ odeslán / ⚠ neodeslán* a *Video ✓ na serveru / jen v telefonu / ⬆ %* (stav se ověří na serveru).
  Klepnutím detail: pás, **přehrání videa** (▶, 0,25× / 1×, |◀ ▶| po snímku, posuvník s časem), **📤 Odeslat pás** (i k jiné rozjížďce nebo znovu),
  **⬆ Nahrát video**, **🗑 Smazat**. Nahoře **⬆ Nahrát všechna videa** (s volbou *jen přes Wi-Fi*; neodeslaný pás se pošle napřed). Telefon drží
  nejvýš 50 záznamů – při překročení maže nejdřív nejstarší s videem už na serveru. Záznam z jiného závodu se do přihlášeného závodu neposílá.
  **Otočení videa:** od aplikace 0.15 má video v hlavičce otočení jako náhled při natáčení (na výšku zůstane na výšku). Video, které se nahrálo
  naležato (dřívější verze aplikace, kamera uložená na bok), otočí v přehrávači administrace **↻ Otočit** (o 90° po směru hodin; mění se jen hlavička
  souboru, pás foto finiše zůstává). Cílová čára přes video se od 2.9.75 zobrazí vždy v poloze, ve které ji telefon zakreslil – po otočení
  videa do správné polohy sedí (aplikace 0.16 posílá i polohu čáry).
- **📱 Aplikace pro Android – test telefonu** (od 2.9.25, v aplikaci 🔧 Test telefonu): cíl je foto finiš přímo v telefonu (natočit, poskládat a hned poslat do
  aplikace, bez nošení videa k počítači). Nejdřív je potřeba zjistit, které telefony to umějí. **📹 Videa → 📱 Aplikace pro Android** ukáže
  QR kód stránky **aplikace.php** – v telefonu s Androidem aplikaci **SUP Fotofiniš** stáhněte a nainstalujte (není z Obchodu Play; povolit instalaci
  z prohlížeče, Play Protect → *Přesto nainstalovat*), pak na stránce **Propojit aplikaci s tímto webem**. Aplikace vypíše kamery (zadní / přední,
  ohnisko, zpomalené snímání, nejkratší expozice), **⏱ Ověřit hodiny proti serveru** (rozdíl a přesnost) a **▶ Vyzkoušet** – 4 s zpomaleného
  snímání se skutečně naměřenými snímky/s, vynechanými snímky, expozicí a tím, zda jde čas snímku převést na čas serveru. Nahoře je verdikt
  (✅ 240 / 120 snímků/s, nebo ❌ – pak zůstává zpomalené video z Fotoaparátu). **Sdílet výsledek** pošle text. Aplikace nic neukládá ani neodesílá.
- **🎬 Video z cíle pro závodníky** (od 2.9.18, jako 0.21.43–0.21.44): k dojezdu v long distance, který má ve videu záběr (video do 3 s od času
  dojezdu), dostane závodník odkaz **🎬 Video z cíle** v účtu (*Moje závody*) a ve **veřejných výsledcích** long distance (🎬 u výsledku – jen se
  souhlasem se zveřejněním jména). Stránka videa ukáže přes video štítek: číslo, jméno, klub a stát a žlutý **čas na trati** od startu vlny (bez
  penalizací – oficiální je výsledková listina). Video jde stáhnout čisté, nebo **se jménem a časem** (přepočet v prohlížeči). Odkaz je podepsaný –
  nejde upravit na cizí video; po odvolání souhlasu veřejný odkaz přestane platit, po zrušení přihlášky nebo smazání videa také. Video se ukáže, až
  jsou výsledky zveřejněné (potvrzené).

## Rychlá změna startovních čísel v Registraci (od 2.9.86)

Číslo se mění přímo v tabulce Registrace, bez otevírání karty přihlášky (pořadatel a PIN správy závodu):
- **klepnutí na číslo** v řádku, nebo na zvýrazněném řádku **F2**, nebo rovnou **číslice** (začne psát nové číslo);
- **Enter** (Tab, ↓) uloží a pole skočí na **další řádek** – čísla jde přepisovat jedno za druhým; ↑ / Shift+Tab na předchozí;
  **Esc** zruší úpravu; prázdné pole = bez čísla. Ukládá se jen číslo (rychlé i na slabém signálu).
- **Obsazené číslo** ve stejné sadě: místo chyby nabídka *„Číslo 15 má Novák Jan – Prohodit / Zrušit“*; **Prohodit** (Enter) vymění čísla
  obou závodníků najednou (kdo měnil závodník bez čísla, držitel zůstane bez čísla). Prohození, po kterém by někdo dostal cizí stálé číslo, se odmítne celé.
- **Stálá čísla federace:** jiné číslo, než je stálé, se samo označí jako *jiné číslo pro tento závod* (stálé zůstane volné); návrat na stálé číslo
  označení zruší. U pole je nápověda „stálé č. 23“.
- Po každé změně hláška s tlačítkem **Vrátit**; všechny změny jsou v záznamu změn. Když číslo mezitím změnil někdo jiný (jiné zařízení),
  uložení to ohlásí a nic nepřepíše – tabulka se načte znovu.

## Prezentace a připravenost ke startu (od 2.9.89)

**Podmínky startu** (Závod → Nastavení → Registrace → *Podmínky startu*): závodník je připravený, když má **startovní číslo**,
**zaplacené startovné** (startovné 0 Kč se počítá jako zaplacené) a je **prezentován**. Každou podmínku jde vypnout. U **nového závodu**
jsou všechny tři zapnuté; dosavadní závody je mají vypnuté (zapnete je stejným nastavením).

- **Sprint a technical:** *Nasadit do rozjížděk* nabídne, když někdo připravený není: *Nasadit jen připravené* (výchozí; seznam nepřipravených
  a co jim chybí) nebo *Nasadit všechny*. Nepřipravení zůstanou mimo rozjížďky; po prezentaci je nasadíte znovu, nebo je přidáte ručně.
- **Long distance a časomíra:** nepřipravení se jen **označí ⚠** (časomíra v telefonu, obsluha longu, startovní listina po disciplínách) – nikoho to neblokuje.
- **Registrace → tabulka:** u prezentovaného **✓P**, u nepřipraveného **⚠** (najetím myší, co chybí); dlaždice *neprezentováno* a
  *nepřipraveno ke startu*; klávesa **P** na zvýrazněném řádku přepne prezentaci; hromadně *Prezentovat* / *Zrušit prezentaci*; v detailu
  přihlášky řádek Prezentace a tlačítko. Prezentace je **jednou za závod** (ne za disciplínu).
- **PIN Registrace** (do 2.9.94 *PIN Prezentace*): PINy závodu → druh *Registrace*. Přihlášení jako PIN správy (administrace → *PIN závodu*) –
  otevře se **celá záložka Registrace** tohoto závodu (od 2.9.95): přihlášky včetně kontaktů, úprava a přidání závodníka, platby (QR, e-mail, společná
  platba), startovní čísla, prezentace, hromadné přihlášky, nasazení (ranking), startovní listina, podpisový arch GDPR. Jiné záložky (rozjížďky,
  výsledky, nastavení, PINy) ani zpráva účastníkům nejsou. Prezentační stolek z 2.9.89 se už nepoužívá – prezentuje se v tabulce.

## Podpisový arch GDPR (od 2.9.89)

**Registrace → Podpisový arch GDPR** (jako ve verzi 0.21): listy **A – souhlas se zpracováním osobních údajů** a **B – souhlas se zveřejněním jména**
(každý na samostatných listech), řazení po kategoriích / po klubech / abecedně / podle čísla, prázdné řádky navíc, každá kategorie či klub na novou
stránku, případně jen závodníci bez souhlasu z přihlášky. Hlavička: závod, datum, místo, text souhlasu a údaje správce z Nastavení → GDPR.
Sloupce: číslo, jméno (u dětí „zákonný zástupce“), **klub**, podpis, datum. Oproti 0.21 **bez e-mailů** – tištěné listiny neobsahují kontakty.

## Čipová časomíra (od 2.9.80; živě od 2.9.81)

**Závod → Nastavení → Čipová časomíra** (u závodu s long distance). Připraveno pro RACE RESULT, formát průjezdů jde nastavit i pro jiné systémy.
Průjezdy přicházejí **živě** z mostu u dekodéru (níže), nebo se načtou ze souboru.

- **Živě z dekodéru (od 2.9.81):** na notebooku v cíli běží **most** (`most-cipy.py`, stáhnete ho na této stránce) – čte průjezdy
  z dekodéru a hned je posílá do aplikace; dojezdy se zapisují do long distance během závodu (stejná pravidla jako u souboru, níže).
  1. **PIN čipové časomíry** – tlačítko *Vytvořit PIN* (nebo PINy závodu → druh *Čipová časomíra*). Tento PIN smí jen posílat průjezdy
     do tohoto závodu – do časomíry v telefonu ani do administrace se jím přihlásit nejde. Vytváří ho pořadatel s účtem.
  2. Na notebooku **Python 3.8+** (python.org; na Windows při instalaci zaškrtněte *Add python.exe to PATH*), stáhněte `most-cipy.py`.
  3. V příkazovém řádku ve složce se souborem spusťte příkaz ze stránky (zkopírujete ho), např.
     `py most-cipy.py --server https://suprace.tomh.cz --zavod <zkratka> --dekoder 192.168.1.10` – zeptá se na PIN (nikam ho neukládá).
     Dvojklik na soubor se zeptá na všechno. Na Macu / v Linuxu `python3` místo `py`.
  - **Zdroje:** `--dekoder IP` (RACE RESULT, TCP 3601 – most se každou sekundu ptá na nové průjezdy a pamatuje si, kde skončil),
    `--tcp IP:PORT` (jiná časomíra, která po síti posílá řádky průjezdů; úvodní příkaz `--prikaz`), `--soubor CESTA` (soubor, který časomíra
    průběžně doplňuje). Řádky se čtou podle *Formátu a pravidel* – jiný systém se přizpůsobí nastavením, ne úpravou mostu.
  - Dekodér musí být v **provozním režimu** (Operation mode), notebook ve stejné síti. Most čte všechny průjezdy aktuálního souboru dekodéru
    (stejný průjezd podruhé aplikace přeskočí); `--jen-nove` při prvním spuštění vynechá starší, `--od N` čte od průjezdu N.
  - **Výpadek signálu:** průjezdy čekají v notebooku (soubor `most-cipy-<závod>.fronta` vedle mostu) a odešlou se samy, i po novém spuštění.
  - **Stav mostu** na stránce: připojeno / spojení přerušeno, dekodér, počet průjezdů v dekodéru, přijaté, kolik čeká v notebooku, chyba
    (např. nedostupný dekodér). Průjezdy se při běžícím mostu obnovují samy.
  - **Hodiny dekodéru:** most hlásí čas dekodéru a stránka ukáže, o kolik jde napřed nebo pozadu proti serveru (a tím telefonům v cíli).
    *Srovnat posunem* nastaví *Posun hodin časomíry*; změna posunu přepočítá i už přijaté průjezdy, které ještě nejsou dojezdem.
  - **Vyzkoušení bez dekodéru (od 2.9.82): emulátor dekodéru** `emulator-dekoderu.py` (stáhnete na stejné stránce; jednou
    `py -m pip install PySide6`) – okno s tlačítky startovních čísel, **klepnutí = průjezd teď**. Navenek se chová jako dekodér RACE RESULT
    (port 3601), most se k němu připojí s `--dekoder 127.0.0.1` (z jiného počítače v síti IP adresou počítače s emulátorem).
    Čip u tlačítka = *předpona + číslo* (v administraci pak *Čip nese startovní číslo*, nebo čipy přidělte stejně), nebo **Načíst párování…**
    – soubor „číslo;čip[;sada]“ jako pro *Hromadně vložit*, tlačítka pak posílají skutečné čipy (číslo ve víc sadách má tlačítko pro každou sadu).
    Pole *Číslo nebo čip + Enter* (číslo = tlačítko, jiný text = čip, třeba neznámý), *Smyčka* (LoopID pro *Jen místa / smyčky*),
    *Datum 0000-00-00*, seznam průjezdů a **Nový soubor průjezdů** (most pak čte od začátku). Bez PySide6 jde i
    `py most-cipy.py --zkusebni-dekoder` v příkazovém řádku (čip + Enter = průjezd).

- **Čipy závodníků:** seznam závodníků (číslo, jméno, kategorie) s polem *Čip*. **Čtečkou čipů** (připojenou jako klávesnice): klepněte do pole
  u závodníka a načtěte čip – po Enter se uloží a kurzor skočí na dalšího bez čipu (výdej čísel a čipů u stolku). Hledání číslem, jménem
  nebo čipem, *jen bez čipu*. **Hromadně vložit…** – řádky „číslo;čip“ z Excelu nebo CSV (číslo, které je ve víc sadách, doplňte sadou nebo
  kategorií: „1;A100;Sport“), *Náhled* ukáže chyby, *Uložit čipy*. **Smazat všechny čipy**. Čip jde zadat i v kartě přihlášky (pole *Čip*)
  a je vidět v detailu závodníka v Registraci. Jeden čip smí mít v závodě jen jeden závodník.
- **Průjezdy ze souboru:** *Soubor…* (soubor průjezdů z dekodéru RACE RESULT – z USB nebo export, nebo z jiné časomíry) nebo vložený text →
  *Náhled* (počty řádků, průjezdů, známých a neznámých čipů, už uložených) → **Uložit a vyhodnotit**. Průjezdy se vyhodnotí do long distance:
  - **dojezd** = první průjezd závodníka na trati nejdříve *nejkratší čas na trati* po startu jeho vlny (start vlny zapisuje časomíra jako dosud),
  - průjezd do *opakované čtení* s po dojezdu se slije, pozdější je *po cíli* (kolo, výjezd z vody) – oboje se ignoruje,
  - průjezd před startem vlny = *před startem*, neznámý čip = *neznámý čip* – po doplnění čipu nebo startu vlny **Znovu vyhodnotit**,
  - závodník, který už dojezd má (z telefonu nebo administrace), se nepřepíše.
  Dojezdy z čipů jsou v long distance jako zápisy časomíry (opravují se tam, potvrzují jako zápisy z telefonů, když je potvrzování zapnuté).
  Opakovaně nahraný soubor nevadí – uložené průjezdy se přeskočí. **Poslední průjezdy** ukazují čas, čip, závodníka, místo a stav.
  **Smazat průjezdy** smaže načtené průjezdy (dojezdy v long distance zůstanou).
- **Čipy od různých poskytovatelů (od 2.9.83):** každý závod má vlastní nastavení, takže jde přizpůsobit čipům, které daný poskytovatel časomíry dodá:
  - **čipy s vlastním kódem** (transpondéry) se párují se závodníky – čtečkou, nebo **Hromadně vložit…** ze souboru od poskytovatele:
    nastavíte, ve kterém **sloupci je číslo, čip a sada** (0 = bez sady), soubor jde načíst tlačítkem *Ze souboru* (UTF-8 i Windows-1250),
    záhlaví se přeskočí. Opakující se čísla v sadách tu nevadí – čip patří přihlášce.
  - **čipy s číslem** (*Čip nese startovní číslo*): když se čísla v sadách opakují (stálá čísla federace), nastavte **Kódy sad** – pro sadu
    **předponu** a/nebo **posun čísla**: čip = předpona + (číslo + posun), např. Sport „S12“ nebo „1012“; sady bez kódu používají holé číslo
    (tabulka ukáže příklad pro č. 12). Bez kódů se číslo, které je na trati ve víc sadách, zapíše až po ruční kontrole (stav *mimo*).
  - **Stáhnout párování** (u seznamu čipů): soubor „číslo;čip;sada“ – pro emulátor dekodéru (*Načíst párování…*) nebo pro poskytovatele časomíry;
    v režimu čip = číslo i čipy podle kódů sad. Stažení je v záznamu změn; čipy dál nejsou v exportech ani veřejně.
- **Formát a pravidla:** *Systém* – **RACE RESULT – dekodér** (záznam průjezdu „číslo průjezdu;čip;datum;čas;…;smyčka“, datum 0000-00-00 =
  den závodu), *CSV – čip, čas*, nebo *Vlastní*: oddělovač, záhlaví, sloupce čipu, času, data a místa, formát času (hh:mm:ss.kkk, sekundy od půlnoci,
  ms od 1970, ISO). **Čip nese startovní číslo** – čipy s číslem, bez párování (číslo, které je na trati ve víc sadách, se zapíše až po ruční kontrole).
  **Posun hodin časomíry** (ms, když hodiny dekodéru jdou jinak), **Jen místa / smyčky** (např. jen cílová smyčka 1), **Opakované čtení do**
  (výchozí 5 s), **Nejkratší čas na trati** (výchozí 30 s).
- Čip není nikde veřejně, v exportech ani na tiskových listinách; do balíčku pro notebook jde u přihlášek. Průjezdy zůstávají na serveru
  (do notebooku nejdou – načtěte soubor tam, kde závod právě běží; most posílá jen na server). Závod převzatý notebookem (offline) průjezdy z mostu
  nepřijme, archivovaný také ne.

## Zařízení a víc telefonů (od 2.4.0)

**Závod → Nastavení → Zařízení a offline:**
- **Telefony a časomíra:** adresa časomíry s QR kódem (na notebooku adresy v místní síti), seznam telefonů, které měřily
  (kdo, kolik zápisů, kdy naposledy odeslaly).
- Měřit může víc telefonů najednou (např. start a cíl, nebo dva v cíli). Zápisy se počítají podle času, kdy vznikly v telefonu
  (opraveného o rozdíl hodin telefonu a serveru), ne podle toho, kdy dorazily – telefon bez signálu může poslat zápisy později.
- **Kontrola zápisů:** když dva telefony zapíšou tentýž dojezd (nebo dvakrát start), platí dřívější zápis a ostatní jsou tu ke kontrole.
  U long distance se navíc uloží jako čas bez čísla, takže se nic neztratí. **Zrušit zápis** ho odstraní (jako VRÁTIT).

## Závod bez internetu – notebook (od 2.4.0)

Celý závod jde vést na notebooku (Windows, Mac nebo Linux) bez internetu. Telefony se připojí na Wi-Fi notebooku (hotspot) nebo na
společnou Wi-Fi; bez Wi-Fi jde časomíra otevřít přímo na notebooku. Podrobně i v `notebook/CTIMNE.txt`.

**Doma, s internetem**
1. Rozbalte zip aplikace na notebook (např. `C:\SUP\sup-zavody-v2`). Windows: spusťte `notebook\Pripravit-PHP.bat` (stáhne PHP, jednou;
   když PHP nejde spustit, nainstalujte *Microsoft Visual C++ Redistributable x64* – odkaz vypíše skript). Mac / Linux: PHP 8.2+ se SQLite.
2. Telefony, které měřily online, nechte odeslat všechny zápisy (⏳ zmizí).
3. Online: **závod → Zařízení → Převzít do notebooku** a uložte soubor `….sup2zavod`. Online se závod **zamkne jen pro čtení**
   (nahoře svítí pruh) a online přihláška se zavře. Balíček jde stáhnout znovu (**Stáhnout balíček znovu**, stejné převzetí).
4. Na notebooku spusťte `notebook\Spustit-zavod.bat` (Mac / Linux `notebook/spustit-zavod.sh`) – otevře se prohlížeč.
   Zvolte **Notebook: založit z balíčku závodu**, nahrajte balíček, zadejte jméno, e-mail a heslo správce notebooku.
   Windows se zeptá na přístup PHP k síti – povolte pro soukromou síť (jinak se telefony nepřipojí).

**Na závodě**
5. Spusťte `Spustit-zavod.bat` a okno nechte otevřené po celý závod (zavřením se aplikace zastaví, data zůstanou).
6. Pracujete jako online: přihlášky na místě (evidence osob je v balíčku, kontakty jen u přihlášených), rozjížďky, long distance, štafeta.
   PINy časomíry z online platí i na notebooku. Nahoře svítí pruh „Místní závod na notebooku“.
7. Telefony: **závod → Zařízení** ukazuje adresu notebooku (např. `http://192.168.137.1:8090/casomira.php`) a QR kód.
8. Data jsou ve složce `data` (nebo `sup-data-v2` vedle aplikace) – na konci dne ji zkopírujte na flashku.

**Po závodě, s internetem**
9. Na notebooku: **závod → Zařízení → Vrátit závod online** – stáhne se soubor `…-vysledky-….sup2zavod`.
10. Online: **závod → Zařízení → Nahrát výsledky z notebooku** – náhled (přihlášky, nové, nové osoby, zápisy měření), potvrzení slovem **NAHRÁT**.
    Složení závodu (přihlášky, rozjížďky, týmy, nastavení) se nahradí stavem z notebooku, zápisy měření a záznam změn se připojí,
    nové osoby se napojí na evidenci (stejné jméno a ročník), závod se odemkne. Nic se nepřečísluje.

- **Zrušit převzetí** (potvrzení ZRUŠIT) odemkne závod bez dat z notebooku – balíček z notebooku pak už nejde nahrát.
- **Další závod na notebooku:** smažte nebo přejmenujte složku `data` a začněte bodem 3.
- Na notebooku a online mějte stejnou verzi aplikace (náhled na rozdíl upozorní).

## Veřejný web, tabule a výstupy (od 2.5.0)

Od 2.7.3 jsou ve Výsledcích také **Para celkově** (para závod s aspoň dvěma disciplínami: součet přepočtených časů, zvlášť ženy a muži)
a výběr **Redukované pořadí** (jen závodníci zvoleného státu, přečíslovaní – jako v 0.21; export pak obsahuje i redukované listy).

Vše je v **Závod → Výsledky** (od 2.7.0 přepínač disciplín, Celkově, Medailisté a **Web, tabule, tisk**; podkategorie a celkové pořadí v Nastavení → Výsledky).

- **Výsledky v administraci:** tabulky po kategoriích se jmény všech (i bez souhlasu), podkategorie, hledání, tisk; **Medailisté** i průběžně.
- **🖨 Výsledková listina (od 2.9.3, jako 0.21.6)** – tlačítko u každé disciplíny, u *Celkově* a *Para celkově* (a ve *Web, tabule, tisk*):
  A4 na výšku, záhlaví s názvem závodu, místem, datem a názvem organizace; nadpis *Výsledková listina – disciplína*, **KONEČNÉ / PRŮBĚŽNÉ VÝSLEDKY**
  a jak se pořadí počítá; tabulka za každou skupinu (mezi stránky se nedělí): pořadí, číslo, příjmení a jméno, klub, stát, podkategorie s pořadím
  v ní, výsledek (penalizace v rámečku, DNF/DSQ/DNS šedě na konci) a u long distance a štafety ztráta; celkové pořadí = umístění v disciplínách a body.
  Závodník bez souhlasu se zveřejněním jen číslem; ročník, kontakty ani poznámky se netisknou. S vybraným státem se tiskne redukované pořadí.
  Para závod: každá para disciplína a para celkově na vlastní straně (v disciplíně se pak para kategorie netisknou).
- **🥇 Medailisté (od 2.9.3 jako 0.21)** – výběr **disciplíny** (*Všechny*, jednotlivé disciplíny, *Celkově*, *Para celkově*), **Seskupit**
  *kategorie a pohlaví* (výchozí – pro vyhlašování: blok za skupinu, v něm disciplíny v pořadí Sprint → Technical → Long → prone → celkově,
  podkategorie hned pod svou disciplínou) nebo *disciplíny*, zaškrtávátka **podkategorie** a **jen konečné** (výchozí zapnuto – průběžné
  výsledky se neukážou ani nevytisknou; průběžné mají štítek PRŮBĚŽNÉ). Volba se pamatuje v prohlížeči. **🖨 Tisknout …** vytiskne A4 podle výběru
  ve dvou sloupcích (pořadí, jméno, drobně klub); aby se vešla na jednu stránku, písmo se zmenšuje z 12 na 8 pt, pak se vynechá klub, jinak tisk
  pokračuje na další straně (aplikace upozorní). Při seskupení podle disciplín je každá disciplína na samostatné stránce.
- **Export Excel / CSV (od 2.9.3 jako 0.21):** navíc list **Komplet** – výsledky všech disciplín v jedné tabulce ve formátu importu závodu mimo
  aplikaci (Disciplína, Kategorie, Pohlaví, Pořadí nebo DNF/DNS/DSQ, Jméno, Příjmení, Rok narození, Klub, Členské číslo, Stát, Čas u long distance);
  soubor jde rovnou nahrát v *Závod mimo aplikaci → Import výsledků*, import si list Komplet vybere sám. **Pozor:** jsou v něm i závodníci
  bez souhlasu se zveřejněním – po importu do závodu mimo aplikaci by jejich jména byla veřejná. List **Kluby** – výsledky seřazené po klubech
  (průběžné skupiny označené).
- **Zápis výsledků** (od 2.8.17, přepínač **Výsledky | Zápis** vpravo nahoře) – jednotný zápis pro všechny disciplíny, navíc k dosavadním
  oknům zápisu ve Sprintu, Technicalu a Para:
  - **Vlevo fronta jízd dne:** rozjížďky a para jízdy (zkratka disciplíny, číslo a čas z harmonogramu), pod nimi vlny long distance.
    Značky: *✓ zapsáno*, *⚠ potvrdit* (výsledek přišel z mobilní časomíry), *na řadě*; nahoře počet jízd k potvrzení.
  - **Rozjížďka:** do pole **Dojezd** napište čísla z vytištěného listu v pořadí dojezdu (např. `31 14 55`) a Enter; čas jde připsat za číslo
    (`31 1:02.3`). Nebo klepejte na jména. Stav DNS → DNF → DSQ tlačítkem v řádku, čas v řádku. **Uložit a další jízda** uloží a otevře další
    nezapsanou jízdu. Para jízda: číslo a čas (`31 1:02.3 14 1:05.0`), pořadí se dopočte.
  - **Výsledek z časomíry:** jízda je označená ⚠, nahoře upozornění; zkontrolujte ho a tlačítkem **Potvrdit a další jízda** potvrďte
    (když ho opravíte, tlačítko ho uloží – i to je potvrzení).
  - **Long distance:** vyberte vlnu. Když neodstartovala v časomíře, zadejte čas startu z papíru (hh:mm:ss, dnešek). Do pole **Dojezd** čísla
    s časem na trati (`31 1:02:15 14 1:03:40`) – zapíšou se hned. V řádku jde opravit čas, penalizaci v sekundách a stav (DNF → DNS → DSQ).
    Dojezdy z časomíry potvrdíte u závodníka (**⚠ Potvrdit**) nebo všechny najednou (**Potvrdit vše z časomíry**).
  - **Potvrzování jen na žádost (od 2.9.68):** časoměřič v telefonu ukládá rozjížďku tlačítkem **Uložit** – výsledek platí hned a je hned
    na veřejném webu. Tlačítkem **⚠ K potvrzení** (důvod *těsný dojezd* / *protest* / *jiné* a nepovinná poznámka) výsledek uloží, ale čeká na
    potvrzení pořadatelem. Long distance z telefonu platí hned. Rozjížďka k potvrzení je v administraci výrazná: oranžový rámeček a důvod
    na kartě v Rozjížďkách (Po kategoriích i Podle harmonogramu) s tlačítkem **✓ Potvrdit** přímo na kartě, lišta nahoře
    *Čeká na potvrzení: N* s odkazy na rozjížďky, počet u **Výsledků** v levém menu a důvod s poznámkou v Zápisu výsledků. Pořadateli přijde
    upozornění (Den závodu). Potvrzovat smí jen přihlášený pořadatel nebo PIN pro správu závodu, ne PIN časomíry.
  - **Na veřejném webu** je rozjížďka k potvrzení vidět jako *neoficiální dojezd*: oranžový rámeček, *Čeká na potvrzení · důvod* a pořadí
    s otazníkem (*1?*, *2?*); poznámka časoměřiče veřejná není. Na tabuli je do potvrzení poslední potvrzený stav. Zápis v administraci je
    potvrzený sám. Kdo chce potvrzovat všechno jako dřív, zapne **Nastavení → Výsledky → Všechny výsledky z časomíry vždy potvrzovat** – pak
    jsou výsledky z časomíry (i long distance) veřejně až po potvrzení. Proběhlé a archivované závody se zveřejňují celé. Štafeta se nepotvrzuje.
  - **Karty rozjížděk na veřejném webu** rozlišují tři stavy: před dojezdem **startovní dráhy** (čárkovaný rámeček *D1*, *D2*…), neoficiální
    dojezd (*1?* oranžově) a **pořadí v cíli** (*1.*, *2.*, *3.* zlatě, stříbrně, bronzově).

- **Veřejný web závodu** `zavod.php?z=<zkratka>` (odkaz dejte na web klubu nebo do propozic):
  - záložky Přihlášení, Rozjížďky (podle harmonogramu, další jízda orámovaná), Long distance živě a Výsledky (KONEČNÉ / PRŮBĚŽNÉ);
  - hledání jména, čísla nebo klubu a ★ sledování závodníků;
  - stránka se sama obnovuje (po 20 s), přepíná CZ / EN, tlačítko Přihlásit se vede na přihlášku, je-li otevřená;
  - `&embed=1` skryje hlavičku pro vložení do jiného webu (iframe); `zavod.php` bez zkratky je seznam závodů.
  - Závod ve fázi **Příprava** se nezobrazuje.
  - **Živě a rozjížďky (od 2.9.10 jako 0.21):** v den závodu pruh **Živě** (co je na vodě a na řadě s časem startu, kolik je na trati
    long distance, tlačítko **Sledovat výsledky**). **Rozjížďky:** disciplína, **Po kategoriích / Podle harmonogramu**, karty rozjížděk
    (#pořadí, název, skupina, čas, *Na řadě* orámovaná, *dojeto*, *bude nasazeno*; pořadí, čas a značky postupu **Q**, **q**, **q?**, **→ A**,
    **LL**), **📍 Sledovat aktuální** (stránka se drží u rozjížďky na řadě), **📺 Tabule**. **Long distance živě:** vlny s během času (zastaví se,
    když jsou všichni v cíli), start a počet v cíli, výběr kategorie, **Vše / V cíli / Na trati / Nedokončili**, tabulky se ztrátou.
    **Mobilní / Plná verze** (v mobilní jsou karty rozjížděk sbalené, rozbalená je ta na řadě a ta s hledaným závodníkem; pamatuje se).
    Při hledání se u záložek, kde je hledaný závodník, ukáže 🔍.
  - **Výsledky (od 2.9.9 jako 0.21):** pohledy disciplín, **🏆 Celkově** s vysvětlením pravidel, **♿ Para** (para závod – para disciplíny
    a para celkově zvlášť, v disciplínách se para skupiny nezobrazují), **🔁 Štafeta** (číslo týmu, tým a členové, výsledek, ztráta)
    a **🏅 Soutěž klubů** (pravidla, body po disciplínách, kluby mimo soutěž). Tabulky: pořadí, číslo, jméno s klubem a vlajkou,
    podkategorie, výsledek s penalizací, ztráta; pořadí podkategorií rozbalitelné s celkovým umístěním. **Státní příslušnost** – redukované
    pořadí státu (umístění přečíslovaná, v závorce původní). Adresa se mění podle pohledu (`&tab=res&d=L&nat=SVK`), jde poslat dál.
- **Tabule** `tabule.php?z=<zkratka>&d=S` (disciplína S, T, L, PS…) pro televizi nebo projektor, celá obrazovka F11 (od 2.9.11 jako 0.21):
  - **Rozjížďky:** vlevo **Připravuje se** (rozjížďka po té na startu, se závodníky a jejich výsledkem z předchozího kola) a **Na řadě** (další 4
    s časem), uprostřed **Na startu** (dráhy, klub, předchozí kolo), vpravo **Právě dojeto** (pořadí, čas, postup Q / q / q? / → A / LL, *Vypadl*)
    a **Předtím dojeto** (stupně vítězů). Po poslední rozjížďce střídání výsledků.
  - **Long distance:** **Právě v cíli** (nejnovější nahoře, umístění v kategorii), **vlny** (čas, ukazatel v cíli, kdo vede / vítěz), **Ještě na trati**
    a **Nedokončili** (čísla), střídání výsledků po kategoriích a podkategoriích; po ukončení pruh *Závod ukončen*.
  - **Jen výsledky** (`&pohled=vysledky`, na webu závodu tlačítko **📺 Výsledky** u rozjížděk): rozložení **A** (jedna kategorie ve dvou sloupcích,
    `&rozlozeni=a`) nebo **B** (tři kategorie najednou, prvních 8), střídání `&s=5`–`60` s; po nových výsledcích tabule skočí na tu kategorii
    a krátce ji zvýrazní (*Nové výsledky*). Kategorie, podkategorie i celkové pořadí; průběžné se štítkem.
  - **Ovládání** se ukáže při pohybu myši: disciplína, **Jen výsledky / Celá tabule**, **A / B**, **Střídání**, jazyk, **⛶** celá obrazovka, **✕**
    (nebo Esc) zpět na web závodu. Volby se propisují do adresy – tu uložte jako záložku pro televizi.
  - Seznamy, které se nevejdou, se samy zmenší. V rohu je QR kód na web závodu. Na notebooku bez internetu funguje stejně (adresa notebooku z karty Zařízení).
- **Tisk** (A4, otevře se tiskový dialog): výsledky (vše nebo disciplína, Celkově), startovní listiny, medailisté
  (1.–3. v konečných skupinách a podkategoriích).
- **Export** Excel (.xlsx) a CSV: list za každou disciplínu, celkové pořadí a přihlášky – s ročníkem a podkategorií, bez kontaktů.
- **Podkategorie a celkové pořadí:** nejmenší počet závodníků pro vyhlášení podkategorie (0 = nevyhlašovat), vnořené podkategorie,
  celkové pořadí ze zvolených disciplín (body za místa, při shodě rozhoduje disciplína s vyšší vahou). Převzato z 0.21.
- **Kalendář:** `ics.php` pro odběr všech zveřejněných závodů (Google / Apple kalendář), `ics.php?z=<zkratka>` jeden závod.
  Ve veřejném kalendáři tlačítko **📅 Odebírat kalendář** (adresa ke zkopírování, Otevřít v kalendáři, návod pro Google, Apple a Outlook)
  a u každého závodu 📅 **detail** s přidáním do Google kalendáře a stažením .ics (od 2.9.12).
- **Logo** organizace: Nastavení → Organizace → Logo (PNG, JPG, WEBP, GIF nebo SVG do 1 MB). Zobrazí se v hlavičce administrace,
  veřejného webu a na tabuli. SVG se skripty, obsluhou událostí nebo odkazy ven se odmítne; soubor je ve složce dat `uploads/`.

Co je veřejně vidět: jméno, klub a stát jen se souhlasem se zveřejněním, jinak jen startovní číslo; ročník, kontakty a poznámky nikdy.
Závodník bez souhlasu se nezobrazuje v seznamech podkategorií (prozradily by věk), jeho umístění se ale počítá.

## Profily závodníků (od 2.9.0, jako 0.21)

- **Veřejný profil** `zavod.php?p=<jméno-otisk>`: hlavička (jméno, klub, stát, kategorie, od které sezóny závodí, poslední start; počet závodů,
  startů, vítězství a umístění na pódiu), **Přihlášky na závody** (nadcházející závody s disciplínami a startovním číslem) a **Historie výsledků**
  se sezónami a disciplínami – datum, závod, disciplína, kategorie, pořadí (1.–3. barevně, DNF / DSQ), čas a **body ze seriálů** (hlavní seriál tučně).
  **Sdílet profil**, **Stáhnout CSV**, **Nahlásit chybu**.
- **Závodníci** (záložka veřejného kalendáře, `zavod.php?zavodnici=1`): hledání podle jména nebo klubu (bez háčků a čárek).
- **Odkazy na profil:** jména ve výsledcích a přihláškách webu závodu, v seriálech a rankingu (jen u zveřejněných jmen).
- **Co v profilu je:** jen konečné a potvrzené výsledky se souhlasem se zveřejněním (u přihlášky; u závodu mimo aplikaci podle importu), ze všech
  veřejných závodů včetně závodů mimo aplikaci; DNS se nezobrazuje. Osoby spojené v seriálech (stejný závodník) mají jeden profil.
  **Nikdy:** ročník, členské číslo, kontakty, poznámky, para třída. Adresa obsahuje jen otisk – nic z ní nejde zjistit.
- Profil závodníka bez souhlasu neexistuje; přihlášený bez výsledků se souhlasem má profil s přihláškami.

## Účty závodníků (od 2.9.1, jako 0.21)

- **Nejdřív e-maily:** Nastavení → **E-maily** – způsob odesílání *SMTP server* (server, zabezpečení STARTTLS 587 / SSL 465, přihlašovací jméno,
  heslo, odesílatel), případně *funkce mail() hostingu*. *Poslat zkušební e-mail* ověří nastavení. Heslo SMTP se ukládá **zašifrované** klíčem
  instalace a už se nikdy nezobrazí (pole „Uložené – vyplňte jen pro změnu“). Heslo z 0.21 se nepřenáší – zadejte ho znovu.
  Bez nastavených e-mailů si závodníci účet nezaloží ani neobnoví heslo (přihlášení heslem funguje).
- **Účet závodníka** `ucet.php` (v hlavičce veřejného webu odkaz *Přihlásit* / jméno přihlášeného): přihlášení **heslem** nebo **odkazem e-mailem**,
  *Zapomenuté heslo*, *Nový účet* (jméno, příjmení, ročník, pohlaví, e-mail, heslo, souhlas → potvrzovací odkaz platí 2 dny).
  Po potvrzení se účet napojí na závodníka v registru se stejným jménem, ročníkem a e-mailem; když má závodník v registru jiný e-mail, vznikne
  **žádost o propojení** pro správce; když závodník neexistuje, založí se nový.
- **Z přihlášky:** po odeslání veřejné přihlášky nabídne stránka **Vytvořit účet** – na e-mail z přihlášky přijde odkaz pro nastavení hesla
  a účet se rovnou napojí na závodníka té přihlášky.
- **V účtu** (od 2.9.54 vzhledem jako 0.21): nahoře pás s fotkou (nebo iniciálami), jménem, klubem, státem a členstvím ČFSAS, tlačítko
  *Veřejný profil ↗* a záložky (odkaz na záložku: `ucet.php#/udaje`, `#/zabezpeceni`, `#/upozorneni`, `#/ranking`, `#/klub`):
  - *Moje závody* – **Přihlášky na závody** (datum, závod, místo, disciplíny, startovní číslo, Zaplaceno / Nezaplaceno, částka a splatnost;
    tlačítka **Zaplatit – QR**, do uzávěrky **Upravit disciplíny** a **Odhlásit se**; odhlášený se změnou disciplín znovu přihlásí),
    **Otevřené přihlášky** (*Přihlásit se*), **Proběhlé závody** s odkazem na výsledky;
  - *Ranking* (žádosti o ranking), *Můj klub* (trenér), *Upozornění*;
  - *Moje údaje* – **Kontakty a klub** (klub – jen nečlen, stát, telefon, e-mail se mění až po potvrzení odkazem), **Fotka do profilu**,
    **Souhlasy** (zveřejnění jména a fotek – platí pro všechny přihlášky i minulé, s historií), **Osobní údaje** (jméno, příjmení, ročník
    a pohlaví jen **žádostí o opravu**, vyřízené žádosti pod tím);
  - *Zabezpečení* – změna hesla, **Zařízení** (odhlášení ostatních, Odhlásit se), **Moje data** (stažení JSON), **Zrušení účtu**.
- **Přihláška z účtu:** přihlášený závodník má na `prihlaska.php` jméno, ročník a e-mail z účtu a vyplní jen kategorii, disciplíny a souhlasy;
  stávající přihlášku na ten závod upraví.
- **Fotka** se zmenší (nejvýš 800 px, náhled 160 px), přepočítá bez údajů z fotoaparátu a uloží do složky dat (`photos/`). Veřejně (profil) se ukáže
  jen se souhlasem se zveřejněním fotky. Do offline balíčku, exportů ani na tištěné listiny se nedostane. Zálohy databáze fotky neobsahují.
- **Zrušení účtu** smaže účet, kontakty a fotku závodníka a odvolá souhlasy se zveřejněním; výsledky zůstanou pod startovním číslem.
- **Správa:** lišta **Účty závodníků** – *Žádosti* (propojení účtu, oprava jména / ročníku / pohlaví → *Schválit* / *Zamítnout*), seznam účtů
  s hledáním, nepotvrzené účty (*Potvrdit* ručně, *Poslat znovu*), *Propojit* / *Odpojit* závodníka, *Zrušit účet*. Úkony závodníků jsou
  v Záznamu změn jako „závodník &lt;e-mail&gt;“.
- **Převod z 0.21:** Provoz → Převod dat → po nahrání souboru 0.21 tlačítko **Doplnit účty závodníků** – doplní účty (e-mail, heslo – přihlášení
  funguje beze změny, napojení na závodníka) a otevřené žádosti do už převedených dat; existující účty přeskočí. Relace se nepřevádějí
  (závodník se přihlásí znovu), fotky z 0.21 také ne (závodník si ji nahraje znovu).
- **Bezpečnost:** heslo jen jako hash, relace (cookie `sup2r`, 30 dní) i jednorázové odkazy jen jako hash, vlastní CSRF, limity pokusů;
  odpovědi na žádosti s e-mailem jsou vždy stejné (nejde zjistit, kdo má účet). Účet závodníka nemá přístup do administrace.

## Trenéři a kluby (od 2.9.2, jako 0.21)

- **Role správce klubu:** závodník s účtem otevře v účtu záložku **Můj klub**, vybere klub ze seznamu a pošle žádost (s poznámkou, kdo v klubu je).
  Správci federace přijde e-mail. **Účty závodníků → Trenéři – správci klubů:** *Schválit* / *Zamítnout* (důvod se pošle žadateli e-mailem),
  u schválených **Odebrat roli**. Jeden účet může spravovat víc klubů.
- **Můj klub** (po schválení): závody s otevřenou online přihláškou a závody, kde má klub přihlášky.
  - **Přihlášky klubu** (od 2.9.55 sbalené – rozbalí se klepnutím na „Přihlášky klubu (počet)“, po přihlášení dalších závodníků samy):
    závodníci klubu v závodě (číslo, kategorie, disciplíny, startovné, kdo přihlášku podal). Přihlášky podané klubem jde do uzávěrky
    **upravit** (kategorie, disciplíny) nebo **odhlásit**; přihlášky, které si závodník podal sám nebo zadal pořadatel, jsou jen ke čtení.
  - **+ Přihlásit závodníky:** seznam závodníků klubu z registru (bez kontaktů; už přihlášení jsou označení), u každého navržená kategorie a disciplíny,
    **+ Nový závodník** (není v registru – založí se v klubu), platba **převodem jedním společným VS za klub** (nezaplacený VS klubu se použije znovu)
    nebo hotově, potvrzení souhlasů závodníků. **Společná platba klubu** má QR kód.
  - Závodník s e-mailem dostane zprávu o přihlášce a odhlášce od klubu.
  - **📄 Ze souboru** (od 2.9.15): šablona hromadné přihlášky ČFSAS (.xlsx, ke stažení), CSV nebo tabulka vložená z Excelu. **Náhled** ukáže
    u každého řádku *přihlásit* / *změnit* (přihláška podaná klubem) / *beze změny* / *přihlášen jinak* (přihlásil se sám nebo pořadatel – změní jen
    on) / *chyba* (chybí pohlaví nebo ročník, kategorie, disciplína, závodník jiného klubu). Opravený seznam stačí nahrát znovu – přihlášky od klubu,
    které v něm chybí, nabídne k odhlášení. Platba a souhlasy jako u výběru ze seznamu (společný VS klubu). Funguje v **Můj klub** i přes **odkaz pro klub**.
  - **Soutěž klubů:** soupisku klubu jde nastavit do uzávěrky.
  - **Výsledky klubu** za období (výchozí letošní sezóna): všichni závodníci klubu jménem (i bez souhlasu se zveřejněním), konečné i průběžné
    (označené *), **Stáhnout CSV**.
- **Odkaz pro klub** (bez účtu): **Závod → Nastavení → Odkazy pro kluby** – napište klub a **Vytvořit odkaz**. Odkaz `klub.php?k=…` se ukáže jen
  jednou, pošlete ho trenérovi klubu. Klub přes něj přihlásí a upraví své závodníky na tento závod – i když online přihláška není zapnutá
  (závod v Přípravě nebo Přihláškách), do uzávěrky přihlášek (jinak do dne závodu), nejvýš 120 dní. Přehled odkazů (platí / zrušen / vypršel,
  kdy byl použit), **Zrušit**. V databázi je jen otisk odkazu.
- Přihlášky od klubu mají v Registraci zdroj *klub* a v poli *Přihlásil* trenéra nebo „klub … (odkaz od pořadatele)“. V Záznamu změn je
  „závodník <e-mail>“ (trenér) nebo „odkaz klubu …“.
- **Převod z 0.21:** **Provoz → Převod dat → Doplnit účty a trenéry** doplní role trenérů a odkazy pro kluby (fungují dál na stejné adrese).

## Upozornění (od 2.9.6, jako 0.21)

- **Zvoneček** v liště administrace (u přihlášeného uživatele) a záložka **Upozornění** v účtu závodníka ukazují počet nepřečtených.
  Klepnutím se upozornění označí jako přečtené a otevře se odkaz (přihláška, registrace, výsledky…). **Označit vše jako přečtené**,
  **Smazat přečtené**, **Smazat vše** (potvrzení druhým klepnutím), smazání jednoho ✕ nebo přejetím do strany. Upozornění se po 180 dnech mažou sama.
- **Nastavení** (administrace: **Můj účet → Upozornění**, závodník: záložka Upozornění): **Zapnout na tomto zařízení**
  (push – telefon nebo počítač, i když stránka není otevřená), **Vypnout**, **Poslat zkušební**, seznam zařízení
  (nejvýš 10, odebrat), druhy upozornění k zapnutí a vypnutí. Každé upozornění přijde do zvonečku, jako push do zapnutých zařízení
  a e-mailem (když je nastavené SMTP).
- **Závodník** (s účtem): přihláška přijata / změněna / odhlášena (i když ji zadal pořadatel nebo klub), platba přijata, připomínka
  nezaplaceného startovného před uzávěrkou, nový závod s otevřenou přihláškou (výchozí vypnuto), konečné výsledky závodu, změny účtu
  (schválená změna údajů, role trenéra), **zprávy od pořadatele**.
- **Pořadatel** závodu: nová přihláška, změna a odhláška (s tím, odkud přišla – web, účet závodníka, trenér, odkaz klubu), hromadné
  přihlášky klubu, změna pořadatelů závodu („přidal vás jako pořadatele“). Vlastní změny pořadatel nedostává.
- **Denní souhrny (od 2.9.7, jako 0.21)** – jednou denně od nastavené hodiny (**Provoz → Plánované úlohy → Hodina denních souhrnů**,
  výchozí 18): pořadateli **souhrn přihlášek a odhlášek** za den (jen když se něco změnilo), **uzávěrka zítra** a **kontrola den před závodem**
  (co chybí: ceník, číslo účtu, správce osobních údajů, čísla, přihlášky ke kontrole, nezaplacené, PIN časomíry platný v den závodu).
  Hned po uzávěrce online přihlášek pořadatelé dostanou **Přihlášky uzavřeny** se stavem přihlášek.
- **Den závodu (od 2.9.13, jako 0.21)** – od předchozího dne do konce závodu:
  - **závodník** (druh *Den závodu*): **nasazení do rozjížďky** (disciplína, kategorie, kolo, číslo jízdy, plánovaný čas, dráha – i po postupu
    do dalšího kola), **Za chvíli startujete / Jste na řadě** (když jsou před jeho jízdou nejvýš 2 nedojeté jízdy, nebo 15 minut před plánovaným
    časem), **výsledek jízdy** s umístěním, časem a postupem (Q, q, do finále A…, lucky loser; při *q?* se čeká na ostatní rozjížďky)
    a **dojezd v long distance** (čas a průběžné pořadí v kategorii). Vše až z potvrzených výsledků – co ještě není na veřejném webu, závodník nedostane.
  - **pořadatel** (druh *Den závodu*): **výsledek z časomíry čeká na potvrzení** (rozjížďka; u long distance souhrnně nejvýš jednou za 15 minut)
    a **kontrola zápisů** (dva telefony zapsaly tentýž dojezd nebo start).
  - Počítá se po každém zápisu závodu (po odeslání odpovědi, závod se tím nezdrží) a při každém běhu cronu – proto v den závodu doporučujeme
    cron **každou minutu**.
- **Trenér** (účet se schválenou rolí správce klubu; druh *Trenér*): nový závod s otevřenými přihláškami, uzávěrka do 3 dnů (s počtem přihlášených
  z klubu), **klub zaplacen** (po zaplacení poslední přihlášky klubu), **výsledky klubu** po konečných výsledcích (počet závodníků, stupně vítězů).
- **Správce federace** (druhy jen pro správce): **nové žádosti** (role trenéra, oprava údajů, propojení účtu), **provoz** – selhaná plánovaná úloha
  a nové chyby v logu (denně), v pondělí **týdenní souhrn úkolů** z přehledu federace.
- **Zpráva účastníkům:** **Registrace → ✉ Zpráva účastníkům** – komu (všichni / nezaplacení / disciplína), jak (upozornění i e-mail /
  jen push / jen e-mail), předmět a text. Okno ukáže počet příjemců (s účtem, jen e-mailem, bez kontaktu). Nejvýš 10 zpráv za den
  na závod, historie odeslaných zpráv. Posílá jen přihlášený pořadatel (ne PIN).
- **Odesílání:** upozornění se posílají hned po akci (na pozadí po odpovědi serveru) a při každém spuštění **cronu**; připomínky
  a výsledky kontroluje cron. Pro včasná upozornění nastavte cron hostingu **každou minutu** (Provoz → Plánované úlohy, úloha *Upozornění*).
  Nedoručené se zkouší znovu, neplatná zařízení se odeberou sama.
- **Push** funguje jen přes **HTTPS**. Na iPhonu / iPadu jen ze stránky přidané na plochu (Sdílet → Přidat na plochu).
  Klíče VAPID se vytvoří samy, soukromý klíč je v databázi zašifrovaný.

## Federace (od 2.6.0)

Lišta **Správa federace** (správce): Přehled, Kalendář, Seriály, Ranking, Bodování. Pravidla výpočtu jsou stejná jako v 0.21.

- **Přehled:** sezóna (závody, přihlášky, osoby, seriály), probíhající a nejbližší závod, **Ke schválení** (závody mimo aplikaci bez výsledků,
  proběhlé závody v seriálu bez konečných výsledků, závody bez pořadatele, kolize termínů, závody k archivaci, možná stejní závodníci, uživatelé
  bez hesla – klepnutím se rozbalí s odkazy) a průběžné pořadí hlavního seriálu.
- **Kalendář:** závody roku po měsících (i mimo aplikaci a skryté), seriály, pořadatelé, počty přihlášek, kolize termínů, tisk.
- **Seriály:** *+ Nový seriál* – název, rok (věk pro podkategorie), stav (skrytý = není veřejně), zkratka, hlavní seriál, bodovací systém,
  pravidla (v disciplíně / celkově nejlepších, boduje se od N startujících, para seriál, výchozí body vítěze) a parametry **kvality startovního pole**.
  V seriálu: zařazení závodu (i mimo aplikaci, i z předchozího roku), **Body** (pevně / podle kvality pole, Open + Děti a Sport, finále), *Vyřadit*,
  stav disciplín po přepočtu, pořadí celkově, v podkategoriích a po disciplínách (klepnutím na závodníka detail se škrtnutými výsledky),
  **Možná stejní závodníci → Spojit**, *⟳ Přepočítat*, export Excel / CSV, *Veřejně ↗*. Body se přepočítají samy po změně výsledků.
- **Ranking:** období a počet nejlepších výsledků (*⚙ Nastavení*, i parametry kvality pole pro závody bez seriálu), *K datu*, výběr státu,
  **Závody v rankingu** (zaškrtnutí, hodnota pevně / podle kvality pole, vlastní hodnota, seriál hodnoty, *Zařadit / Vyřadit celý seriál*; filtry *jen v období* a od 2.9.90 *jen zařazené* – jen závody zařazené do rankingu, volba se pamatuje v prohlížeči),
  tabulky Muži, Ženy, Chlapci, Dívky, Sport, Prone, export Excel. Kdo nemá body, řadí se podle počátečního rankingu.
  **Nasazení přihlášek** se doplňuje samo z rankingu (do dne závodu dnešní, potom zmrazený k datu závodu) – při uložení přihlášky,
  při změně rankingu a před nasazením rozjížděk. Ručně zadané nebo vymazané nasazení má přednost.
- **Body podle kvality startovního pole** (jako 0.21): u závodu v seriálu (tlačítko **Body**) nebo v rankingu zvolte *Body vítěze:
  podle kvality pole*. Okno pak ukáže **rozpis výpočtu** po kategoriích (přihlášení, ΣR nejlepších, R<sub>ref</sub>, body vítěze; klepnutím na
  kategorii pětice závodníků a vzorec). Do dne závodu je hodnota **odhad** podle aktuálních přihlášek a dnešního rankingu, v den závodu se
  ranking zmrazí. Stejnou volbu má i závod mimo aplikaci u každého seriálu. Tabulka bodů vítěze po kategoriích je na **veřejném webu
  závodu** (záložka Přihlášení), v **přehledu závodu** v administraci a jedním řádkem ve **veřejném kalendáři**. Parametry vzorce
  (základ, bonus, strop, počet nejlepších, strmost) jsou v nastavení seriálu (*Upravit*) a v nastavení rankingu v rozbalovacím bloku
  **Body podle kvality startovního pole**; náhled křivky ukazuje body vítěze Open podle síly pole x = ΣR / R<sub>ref</sub>
  (čárkovaně lineární průběh pro srovnání). Strmost 1 = lineárně, vyšší = slabší pole dostane méně bodů.
- **Bodovací systémy:** vestavěná tabulka ČFSAS (zamčená) a vlastní poměrné řady (vložit čísla, buňky Místo / Body z Excelu, nebo nahrát
  .xlsx / .csv), konec řady 0 bodů nebo body posledního místa, výchozí systém pro nové seriály a závody bez seriálu, duplikovat, smazat nepoužívaný.
  Od 2.9.96 **⬇ Excel** u systému stáhne řadu *Místo / Body* (jde rovnou nahrát zpět, třeba do jiné instalace) a **⬇ Šablona .xlsx** vzor nového systému s návodem.
- **Závod mimo aplikaci:** *Závody → + Závod mimo aplikaci* (název, termín, místo, země, web, popis, disciplíny, skrytý, seriály s body vítěze).
  Na stránce závodu **Import výsledků**: soubor .xlsx / .csv nebo vložená tabulka z Excelu (české i anglické sloupce, „Novák, Petr“,
  kategorie a pohlaví v jednom sloupci, pořadí dopočte z celkového pořadí nebo času), **Náhled** s napojením na osoby (✓ v evidenci,
  ⚠ podobné jméno – vyberte osobu, nová osoba) a body v seriálech, **Uložit výsledky** nahradí jen disciplíny ze souboru.
  Dále uložené výsledky po disciplínách (*Smazat* disciplínu), export (Excel ve formátu importu), historie importů, *Smazat závod*.
- **Veřejně:** `zavod.php` = kalendář federace se záložkami **Závody** (nadcházející / proběhlé / vše, sezóna, seriál, země, disciplíny, hledání,
  závody po měsících od nejstarších k nejnovějším (od 2.9.97 opět jako v 0.21), malý kalendář s tečkami ve dnech závodů – klepnutím se závod v seznamu zvýrazní, pruh **Živě** a **Právě dojeto**
  u dnes probíhajícího závodu, štítky seriálů
  s body vítěze, přihláška, výsledky, odběr kalendáře), **Seriály** (`?serial=…`) a **Ranking** (`?ranking=1`, k datu, stát).
  Výsledky závodu mimo aplikaci: `zavod.php?z=<zkratka>`. Veřejně bez ročníků a členských čísel; v seriálech a rankingu bez souhlasu
  se zveřejněním „Jméno nezveřejněno“. Skryté závody a seriály se nezobrazují.
- **Žádosti závodníků o započítání závodu mimo federaci do rankingu (od 2.9.14, jako 0.21):**
  - **Závodník** v účtu → záložka **Ranking** → **+ Nová žádost**: název závodu, datum (jen v období rankingu, ne v budoucnu), místo, disciplína,
    kategorie, umístění v kategorii, počet startujících, **výsledková listina** (PDF, JPG nebo PNG do 2,5 MB) nebo **odkaz na výsledky**, poznámka.
    Stejný závod a disciplínu jde podat jen jednou. V přehledu vidí stav (čeká / schváleno s hodnotou závodu a body / zamítnuto s důvodem)
    a otevřenou žádost může **zrušit**.
  - **Správci** přijde upozornění (*nové žádosti*) a úkol na **Přehledu**. **Ranking → Žádosti závodníků**: kdo (ročník, klub, členství, e-mail
    účtu), závod, disciplína, umístění, **Stáhnout doklad**, odkaz. **Schválit…** – vyberte **závod mimo aplikaci** (navrhne se závod ve stejném
    termínu s nejpodobnějším názvem) nebo **nový** (název, datum, místo, země, skrytý), **hodnotu závodu** (body vítěze Open / Sport), případně opravte
    umístění a kategorii a připište poznámku. Výsledek se zapíše do závodu mimo aplikaci, závod se zařadí do rankingu se zadanou hodnotou a závodník
    dostane upozornění i e-mail s body. **Zamítnout…** vyžaduje důvod (pošle se závodníkovi).
  - Doklad je ve složce dat `requests/` (z webu nedostupný) a vidí ho jen správce; při zrušení žádosti nebo účtu se smaže. Žádosti převedené z 0.21
    jsou v seznamu také (jejich doklady zůstaly v datech 0.21).

## Osoby a kluby (správce)

- **Osoby:**
  - **Seznam:** hledání a úprava údajů, souhlasů a členství (hledat jde i podle stálého čísla).
  - **Rozšířené filtry** (od 2.9.96, jako v 0.21.8): přepínač *Všichni / Členové / Nečlenové* a tlačítko **Další filtry** (na tlačítku počet zapnutých):
    *Profil* – pohlaví, kategorie podle věku v letošním roce (Děti 9 / 12 / 13–15, Junior, Open, Master 40+, Senior 50+, Veterán 60+, *má kategorii* /
    *bez kategorie* = chybí ročník), para třída (jakákoli, PD1–PD4, bez třídy), státní příslušnost, klub (i *bez klubu*), ročník od–do;
    *Aktivita* – závodil v roce (přihlášky i výsledky mimo aplikaci), závody (má přihlášky / jen výsledky mimo aplikaci / žádné), ranking (v rankingu / mimo),
    stálé číslo; *Údaje a souhlasy* – chybí ročník / pohlaví / klub / e-mail / para třída u ParaSup, bez souhlasu se zveřejněním jména / zpracováním / fotkou,
    účet závodníka, fotka. Zapnuté filtry jsou štítky (✕ zruší jeden, *Zrušit filtry* všechny) a jsou v adrese stránky – odkaz jde poslat.
    Sloupce **Para**, **Závody** (+ výsledky mimo aplikaci) a **Poslední závod**; řazení klepnutím na záhlaví (jméno, ročník, závody, poslední závod; podruhé sestupně).
  - **Stálá startovní čísla** (od 2.9.65): na kartě osoby zvlášť **Děti**, **Open** a **Sport** (Sport platí i pro ParaSup). Děti a Open platí v sadě
    podle pohlaví (stejné číslo může mít chlapec i dívka), Sport společně; dvěma závodníkům stejné číslo dát nejde. V seznamu sloupec *Stálé č.*
  - **Karta osoby:** přihlášky ve všech závodech, členství a historie souhlasů.
  - **Sloučit s jinou osobou:** přihlášky a souhlasy se přesunou, chybějící údaje se doplní a duplicitní osoba se smaže.
    Když jsou obě osoby přihlášené do stejného závodu, sloučení nejde.
  - **Možné duplicity** (od 2.9.91 jako v 0.21; záložka Závodníci → Možné duplicity, u záložky počet): dvojice, které jsou nejspíš stejný
    člověk – stejné jméno a ročník, stejné jméno a ročník ±1, stejné jméno bez ročníku, prohozené jméno a příjmení, podobné křestní jméno
    (i domácká podoba – Honza / Jan) nebo podobné příjmení při stejném ročníku. Dvojice dvou osob s různým členským číslem se nenabízejí.
    U dvojice počet startů, členství a účet závodníka; **Ponechat tento** sloučí druhý záznam do tohoto, **Nejde o duplicitu** dvojici
    skryje natrvalo, **Otevřít** kartu osoby. Adresa `administrace#persons/dupes/<id závodu>` ukáže jen dvojice se závodníky závodu.
- **Kluby:**
  - **Údaje:** název, zkratka, země a aliasy (jiné názvy, podle kterých se klub najde).
  - **Sloučení do jiného klubu:** osoby se přesunou a název slučovaného klubu se stane aliasem.
    Hodí se pro dvojice z převodu, např. „Aloha bar“ a „AWH Aloha bar“.
  - **Návrhy ke sloučení** (od 2.9.91 jako v 0.21, nahoře v Klubech): skupiny klubů, které jsou nejspíš stejný klub – jiná diakritika,
    „z.s.“, „TJ“, „SK“, „SUP“, „klub“, pořadí slov, překlep. Vyberte klub, který zůstane (předvybraný je ten s nejvíc osobami a přihláškami),
    případně upravte **výsledný název** a **Sloučit** – ostatní kluby se do něj převedou (osoby, trenéři, odkazy pro kluby) a jejich názvy
    (i původní název, když ho měníte) se uloží jako aliasy, takže se na něj převedou i nové přihlášky a importy. **Nejde o stejný klub**
    skupinu skryje natrvalo.
  - **Sloučit vybrané** (od 2.9.91): zaškrtněte v seznamu dva a víc klubů – stejné okno s volbou klubu, který zůstane, a jeho názvu.
  - Označení „nejde o duplicitu“ a „nejde o stejný klub“ z 0.21 převezme převod dat i *Doplnit účty a trenéry*.

## Aktualizace na novou verzi

1. **Provoz → Zapnout údržbu** (do verze 2.6.0 **Přehled → Zapnout údržbu**).
2. Přes FTP nahrajte obsah nového zipu přes stávající soubory. Složku `data/` zip neobsahuje, data zůstanou.
3. Otevřete administraci. Změny databáze (migrace) se provedou samy při prvním požadavku.
4. **Provoz → Ukončit údržbu.**

U každé verze je v poznámce níže uvedeno, zda se mění databáze.

## Poznámky k verzím

**Z verze 2.9.96 na 2.9.97:** Veřejný web – seznam závodů (Nadcházející, Proběhlé i Vše) je opět seřazený **od nejstarších k nejnovějším**. **Databáze se nemění.**

**Z verze 2.9.95 na 2.9.96:** **Kontrola přihlášek proti databázi závodníků** (jméno, rok narození, členské číslo → stav Ke kontrole s důvodem, **✓ Údaje jsou správně**), **rozšířené filtry v Závodníci** (jako 0.21.8), **vrácení hromadné úpravy** v Registraci (do hodiny), **pozvánka uživatele e-mailem**, **úprava označení a platnosti PINu**, **bodovací systém a šablona do Excelu**, **přenos závodníků do jiné instalace** (Provoz). **Databáze se mění** (migrace 021 – důvod kontroly u přihlášek, tabulka pozvánek; proběhne sama při *Zkontrolovat a ukončit*). Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.94 na 2.9.95:** **PIN Prezentace** se jmenuje **PIN Registrace** a otevře **celou záložku Registrace** svého závodu (přihlášky i s kontakty, platby, čísla, prezentace, hromadné přihlášky, tisk) – dřív jen prezentační stolek. Platí i pro už vytvořené PINy tohoto druhu. **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.93 na 2.9.94:** Sprint a Technical v administraci se otevřou vždy na záložce **Rozjížďky** (dřív na Formátu, dokud nic nebylo nasazené). V Registraci není záložka **Prezentace** – prezentuje se v tabulce (klávesa P, hromadně, detail přihlášky); stolek zůstává pro PIN Prezentace. **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.92 na 2.9.93:** Položka menu závodu **Videa z cíle** se jmenuje **Videa** a je vidět vždy (i v závodě bez videí – nahrání videa z kamery, aplikace pro Android). **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.91 na 2.9.92:** Výchozí **doba uchování** („5 let“) a **místo zásad GDPR** („na vývěsce u registrace a na webu pořadatele“) v Přihláškách a startovném. Závody s již vyplněnými údaji se nemění. **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.90 na 2.9.91:** **Možné duplicity závodníků** (Závodníci → Možné duplicity) a **návrhy na sloučení klubů** (nahoře v Klubech, i sloučení vybraných) jako v 0.21. Označení „nejde o duplicitu / o stejný klub“ z 0.21 převezmete tlačítkem Provoz → Převod dat → **Doplnit účty a trenéry** (soubor 0.21 musí být nahraný). **Databáze se mění** (migrace 020 – tabulky těchto označení; proběhne sama při *Zkontrolovat a ukončit*). Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.89 na 2.9.90:** Federace → Ranking → Závody v rankingu: filtr **jen zařazené** (zobrazí jen závody zařazené do rankingu). **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.88 na 2.9.89:** **Prezentace a podmínky startu** (číslo, zaplaceno, prezentován) – u nového závodu zapnuté, dosavadní závody je mají vypnuté (Nastavení → Registrace → Podmínky startu); Registrace → **Prezentace** (stolek), ✓P / ⚠ v tabulce, klávesa P; nasazení do rozjížděk jen připravených; ⚠ v časomíře a u longu; nový druh **PIN Prezentace**; **podpisový arch GDPR** v Registraci. **Databáze se mění** (migrace 019 – sloupce prezentace u přihlášek; proběhne sama při *Zkontrolovat a ukončit*). Časomíru v telefonech obnovte; aplikaci v telefonu stahovat není potřeba.

**Z verze 2.9.87 na 2.9.88:** **Výchozí nastavení nového závodu:** sprint formát B bez měření času, technical formát A bez měření času, long distance ve vlnách Open muži 1, Open ženy 2, ostatní 3 (platí i pro disciplínu přidanou do závodu později). Dosavadní závody se nemění. **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.86 na 2.9.87:** **Přidělit stálá čísla** v Registraci – jen majitelům stálých čísel, ostatní zůstanou bez čísla (dosavadní tlačítko je **Přidělit čísla všem**); majitel stálého čísla ho dostane hned i u **online přihlášky**, z odkazu klubu a při hromadném přidání. **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.85 na 2.9.86:** **Rychlá změna startovních čísel** přímo v tabulce Registrace (klepnutí na číslo, F2 nebo číslice; Enter uloží a jde na další řádek), obsazené číslo jde **prohodit** jedním klepnutím, jiné číslo než stálé se samo označí „jen pro tento závod“, hláška s **Vrátit**. **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.84 na 2.9.85:** **Android aplikace 0.21 – nová ikona** ve stylu ikon aplikací (černá, bílá, modrá): fotoaparát s modrou cílovou čárou, na Androidu 8+ adaptivní (sedne do kruhu, zaobleného čtverce i čtverce). Aplikaci v telefonu stáhněte znovu (Aplikace → Stáhnout), jinak se nic nemění. **Databáze se nemění.** Časomíru obnovovat není potřeba.

**Z verze 2.9.83 na 2.9.84:** **Nové ikony aplikací** v designu aplikace (černá, bílá, modrá, ostré hrany): administrace jako logo v horní liště „SUP))“, časomíra ploché stopky; i ikona v prohlížeči (favicon). **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba – na ploše telefonu se ikona změní, až si ji telefon obnoví (u některých telefonů až po odebrání a novém přidání na plochu).

**Z verze 2.9.82 na 2.9.83:** **Čipy od různých poskytovatelů:** kódy sad pro čipy s číslem (předpona / posun čísla, když se čísla v sadách opakují), párování ze souboru poskytovatele s volbou sloupců čísla, čipu a sady, **Stáhnout párování** (soubor „číslo;čip;sada“ pro emulátor dekodéru). **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.81 na 2.9.82:** **Emulátor dekodéru** `emulator-dekoderu.py` (Python + PySide6) na vyzkoušení čipové časomíry bez dekodéru – klepnutím na startovní číslo vznikne průjezd, most ho přečte jako ze skutečného dekodéru. Stáhnete ho v Nastavení → Čipová časomíra. **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.80 na 2.9.81:** **Čipová časomíra živě:** most `most-cipy.py` na notebooku u dekodéru RACE RESULT (nebo jiné časomíry či souboru) posílá průjezdy hned do aplikace, nový druh PINu *Čipová časomíra*, stav mostu a srovnání hodin dekodéru na stránce Nastavení → Čipová časomíra. **Databáze se nemění.** Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.79 na 2.9.80:** **Čipová časomíra – etapa 1:** čipy závodníků (Nastavení → Čipová časomíra, i čtečkou a hromadně, pole Čip v kartě přihlášky), načtení souboru průjezdů (RACE RESULT nebo nastavitelný formát) a vyhodnocení do long distance. **Databáze se mění** (migrace 018: čip u přihlášky, tabulka průjezdů čipů) – proběhne sama při „Zkontrolovat a ukončit“. Časomíru obnovovat ani aplikaci stahovat není potřeba.

**Z verze 2.9.78 na 2.9.79:** Natáčení podle dojezdů v aplikaci pro Android (0.20) i u **rozjížděk bez měření času** – předzáznam běží pořád a natáčení spustí první klepnutý dojezd kterékoli rozjížďky. **Aplikaci v telefonu stáhněte znovu** (verze 0.20). Časomíru obnovovat není potřeba. **Databáze se nemění.**

**Z verze 2.9.77 na 2.9.78:** **Natáčení podle dojezdů** – aplikace pro Android (0.19, ⏱ *Podle dojezdů z časomíry*) a kamera v časomíře (⚙ *Nahrávat podle dojezdů*) uloží video od předzáznamu před prvním klepnutým dojezdem a skončí po posledním. **Hromadné mazání** – v aplikaci v 🗂 Záznamy (výběr, *Odeslané*, *Vše*) a v administraci ve Videích z cíle (zaškrtnutím). **Časomíru v telefonech obnovte** (posílá klepnuté dojezdy kamerám), **aplikaci v telefonu stáhněte znovu** (verze 0.19). **Databáze se nemění.**

**Z verze 2.9.76 na 2.9.77:** **Nový vzhled aplikace pro Android** (0.18) jako web, tmavý motiv podle telefonu, zoom jedním tlačítkem s posuvníkem (dřív se tlačítka zoomu na výšku nevešla), naležato ovládání ve sloupci vpravo. **Aplikaci v telefonu stáhněte znovu** (verze 0.18). Časomíru obnovovat není potřeba. **Databáze se nemění.**

**Z verze 2.9.75 na 2.9.76:** Oprava aplikace pro Android (0.17): od verze 0.15 se pás foto finiše při telefonu na výšku skládal špatně (z vodorovných pruhů), protože telefon natočené video při skládání otočil. **Aplikaci v telefonu stáhněte znovu** (verze 0.17). Časomíru obnovovat není potřeba. **Databáze se nemění.**

**Z verze 2.9.74 na 2.9.75:** Oprava: po **↻ Otočit** video v administraci zůstávala **cílová čára** otočená špatně – teď se zobrazí v poloze, ve které ji telefon zakreslil (i u videí otočených ve 2.9.74). Aplikace pro Android 0.16 posílá polohu čáry s pásem – **aplikaci v telefonu stáhněte znovu**. Časomíru obnovovat není potřeba. **Databáze se nemění.**

**Z verze 2.9.73 na 2.9.74:** Aplikace pro Android 0.15: **🗂 Záznamy** – procházení uložených foto finišů a videí, přehrání, odeslání pásu a nahrání videa na vyžádání (i všech najednou přes Wi-Fi). Video se nahrává ve správné poloze (dřív na výšku natočené video bylo naležato); už nahrané video otočí v administraci **↻ Otočit**. **Aplikaci v telefonu stáhněte znovu** (verze 0.15). Časomíru obnovovat není potřeba. **Databáze se nemění.**

**Z verze 2.9.72 na 2.9.73:** **Foto finiš na celou výšku** (⛶ v časomíře – i otočený na šířku – a v administraci). **Video z aplikace pro Android** na vyžádání (⬆ Nahrát video po odeslání pásu). Časomíru v telefonech obnovte, **aplikaci v telefonu stáhněte znovu** (verze 0.14). **Databáze se nemění.**

**Z verze 2.9.71 na 2.9.72:** Vlajka státu se zobrazuje i u domácího státu (výsledky, medailisté, seriály, ranking, kalendář). V tmavém motivu časomíry je vybraná volba bílá s černým písmem (dřív černá jako pozadí). **Časomíru v telefonech obnovte.** **Databáze se nemění.**

**Z verze 2.9.70 na 2.9.71:** **Výchozí státní příslušnost** v Nastavení → Organizace (prázdné = CZE) – platí pro závodníky bez zadaného státu (výsledky, redukované pořadí, startovné v €, nové osoby a kluby). **Databáze se nemění.**

**Z verze 2.9.69 na 2.9.70:** Veřejný web – v kartách rozjížděk je startovní číslo svisle na středu řádku stejně jako pořadí. **Databáze se nemění.**

**Z verze 2.9.68 na 2.9.69:** **Potvrzení rozjížďky v telefonu** – na všech telefonech upozornění *⚠ K potvrzení: N* se seznamem a skokem na rozjížďku,
potvrdit smí telefon s účtem pořadatele nebo PINem pro správu. **Foto finiš v telefonu** – pás s kurzorem, průjezdy a klepnutími, video na vyžádání.
**Odhlášení v časomíře** a přihlášení **PINem nebo účtem**. Časomíru v telefonech obnovte. **Databáze se nemění.**

**Z verze 2.9.67 na 2.9.68:** **Potvrzování výsledků z časomíry jen na žádost:** v telefonu **Uložit** (platí hned) a **⚠ K potvrzení**
(těsný dojezd / protest / jiné). Rozjížďky k potvrzení jsou v administraci výrazné (rámeček, důvod, **✓ Potvrdit** na kartě, lišta nahoře, počet
u Výsledků). Veřejný web odlišuje startovní dráhy (*D1*), neoficiální dojezd (*1?*) a pořadí v cíli (*1.* barevně). Kdo chce potvrzovat vše jako
dřív, zapne *Nastavení → Výsledky → Všechny výsledky z časomíry vždy potvrzovat* (dosavadní nastavení se nepřebírá). **Časomíru v telefonech
obnovte.** **Databáze se nemění.**

**Z verze 2.9.66 na 2.9.67:** **Rozjížďky v administraci se obnovují samy** (zápisy z telefonů do pár sekund, ukazatel *živě*, zvýraznění právě dojeté rozjížďky; i Harmonogram a Výsledky → Zápis) a **pamatují si pohled** Po kategoriích / Podle harmonogramu; v harmonogramu volba **📍 Sledovat aktuální**. Rozepsaný zápis výsledků se nepřepíše, souběžný zápis téže rozjížďky okno ohlásí. **Databáze se nemění.**

**Z verze 2.9.65 na 2.9.66:** **Detail závodníka vpravo v Registraci** jako v 0.21 – klepnutí na řádek otevře panel s údaji, kontakty, startovným a souhlasy a s rychlými akcemi (Upravit, Zaplaceno, QR platba, Potvrzení, Odhlásit); dvojklik nebo Enter otevře kartu, šipky přepínají, Esc zavře. **Databáze se nemění.**

**Z verze 2.9.64 na 2.9.65:** **Stálá startovní čísla jako v 0.21** – u závodníka (Závodníci → karta: Děti, Open, Sport) a v **Nastavení závodu → Startovní čísla** volba *Čísla federace se stálými čísly* (výchozí, čísla v sadách od 1 jako dosud) nebo *Vlastní čísla* s rozsahem od–do pro každou sadu; automatické přidělení, kontrola platného čísla (⚠ v Registraci, Připravenost), u přihlášky *Jiné číslo pro tento závod*. Stálá čísla z 0.21: **Provoz → Převod dat → Doplnit účty a trenéry** (soubor 0.21 musí být nahraný) – doplní stálá čísla osob a závody s volbou „stálá čísla nepoužívat“ přepne na vlastní čísla. **Databáze se mění** (migrace 017: stálá čísla osob a volba u přihlášky) – proběhne sama při „Zkontrolovat a ukončit“.

**Z verze 2.9.63 na 2.9.64:** **Registrace ovladatelná klávesnicí** – šipky posouvají zvýrazněný řádek, Enter otevře přihlášku, mezerník zaškrtne, / hledání, Esc zruší. Oprava: okna na veřejném webu a karty v administraci se někdy nezavřela klávesou Esc stisknutou hned po otevření. **Databáze se nemění.**

**Z verze 2.9.62 na 2.9.63:** **Přidání závodníka v Registraci** jako v 0.21 – zvláštní políčko *Najít v databázi závodníků*, po výběru jsou jméno, ročník a pohlaví jen ke čtení, *Zrušit výběr* propojení zruší; už přihlášeného nabídka označí a otevře jeho přihlášku. **Hlavička veřejného profilu závodníka** jako v 0.21 – pás přes celou šířku, velká fotka, velké jméno a statistiky 2 × 2. **Databáze se nemění.**

**Z verze 2.9.61 na 2.9.62:** **Rok závodu (pro věk)** v údajích závodu (jako v 0.21) – podle něj se počítá věk pro Děti, podkategorie, startovné a štafetu; rok převedený z 0.21 platí. **Nová přihláška** v Registraci dostane kategorii automaticky podle pohlaví a ročníku (Děti / Open), jde ručně změnit. **Databáze se nemění.**

**Z verze 2.9.60 na 2.9.61:** Veřejný web – seznam závodů (Nadcházející, Proběhlé i Vše) je seřazený **od nejnovějších k nejstarším**. **Databáze se nemění.**

**Z verze 2.9.59 na 2.9.60:** Pořadatel a rozhodčí nemají v liště administrace položku **Přehled** (zobrazovala totéž co Závody); po přihlášení se otevřou Závody. **Databáze se nemění.**

**Z verze 2.9.58 na 2.9.59:** Průvodce nastavením, krok **Závod**: zaškrtnutím se nastaví **para závod**, **štafeta** a **soutěž klubů** (podrobnosti dál v Nastavení závodu). **Databáze se nemění.**

**Z verze 2.9.57 na 2.9.58:** **Zakládání a mazání závodů jako v 0.21** – nový závod zakládá a závod maže jen správce federace (i závod, kde není pořadatelem); pořadatel tlačítko *Nový závod* ani *Smazat závod…* nemá. **Databáze se nemění.**

**Z verze 2.9.56 na 2.9.57:** **Smazání závodu jako v 0.21** – v Nastavení → Závod jen tlačítko *Smazat závod…*, název se opisuje v dialogu (tlačítko *Smazat natrvalo* je aktivní až po správném názvu). **Databáze se nemění.**

**Z verze 2.9.55 na 2.9.56:** **Výchozí zásady zpracování osobních údajů jako v 0.21** (Nastavení → Přihlášky a startovné, i krok Přihlášky v průvodci): šablona s doplněním údajů správce (nová pole IČO, sídlo, telefon, zápis v rejstříku), tlačítka Vložit výchozí zásady a Doplnit údaje správce; s nevyplněnými místy [*** ***] nejde zapnout online přihlašování. Na webu se nadpisy zásad zobrazí tučně. Nový soubor `app/templates/zasady-gdpr.md`. **Databáze se nemění.**

**Z verze 2.9.54 na 2.9.55:** Můj klub (i odkaz pro klub): u závodů, kde má klub přihlášky, je jejich seznam **sbalený** (rozbalí se klepnutím). Profilové fotky na veřejném webu (účet, profil, hledání závodníků, výřez fotky) jsou **čtvercové** jako v 0.21. Průvodce nastavením se po „Stát se pořadatelem“ otevře hned (dřív nahodile později). **Databáze se nemění.**

**Z verze 2.9.53 na 2.9.54:** **Účet závodníka** (`ucet.php`) vypadá jako v 0.21: pás s fotkou, jménem a klubem, tlačítko Veřejný profil a záložky Moje závody, Ranking, Můj klub, Moje údaje, Upozornění, Zabezpečení. Přihlášky jako řádky s datem, stavem platby a tlačítky Zaplatit – QR, Upravit disciplíny a Odhlásit se. **Databáze se nemění.**

**Z verze 2.9.52 na 2.9.53:** **Startovné v eurech** (Nastavení → Přihlášky a startovné → Startovné i v eurech): ceník, sleva a příplatek v €, IBAN a BIC; volba měny ve veřejné přihlášce (cizincům eura), v kartě přihlášky, hromadné úpravě a přihláškách klubů; platba v € se SEPA QR. **Den konání disciplín** se nastavuje v Nastavení → Závod pod disciplínami (a v prvním kroku průvodce, před startovným). **Průvodce nastavením** se otevře sám při prvním vstupu pořadatele do nového závodu. **Po ukončení závodu** (long distance, para long, štafeta) v mobilní časomíře čas stojí a ukazuje poslední dojezd. **Databáze se nemění.**

**Z verze 2.9.51 na 2.9.52:** Všechna editovací pole, výběry a číselná pole mají jednotný vzhled aplikace (i ta, která ho dřív neměla – např. váhy disciplín u celkového pořadí, schéma kol, vyhledávání); výběry ve schématu kol ukazují celý text, tlačítko Smazat závod je zarovnané s polem. **Databáze se nemění.**

**Z verze 2.9.50 na 2.9.51:** Všechna potvrzení a upozornění (smazání, nasazení, ukončení, zrušení startu…) jsou v designu aplikace místo systémového okna prohlížeče – v administraci, časomíře i na veřejném webu; mazací akce mají červené tlačítko, Esc nebo klepnutí mimo okno = Zrušit. Nový závod: při založení se vybírají **pořadatelé**, výchozí je **bez pořadatele** (správce pak závod vidí jako federace a může se stát pořadatelem); pořadatel, který závod zakládá, jím zůstává. **Smazání závodu:** Nastavení → Závod → Smazat závod (opsat název; před smazáním se vytvoří záloha, záznam změn zůstává). Smazat může pořadatel závodu nebo správce, ne PIN. **Databáze se nemění.**

**Z verze 2.9.49 na 2.9.50:** Záložka Long distance už neobsahuje PINy závodu ani odkaz na mobilní časomíru. Odkaz **Otevřít časomíru** je v **Přehledu** závodu (s tlačítkem PINy), PINy se spravují v **Nastavení → PINy**. **Databáze se nemění.**

**Z verze 2.9.48 na 2.9.49:** Oprava aktualizace databáze: když se po nahrání nové verze ozvalo víc požadavků najednou (např. telefony časomíry), mohla se úprava databáze spustit dvakrát a v logu se objevila chyba „duplicate column name“ (u 2.9.47 v 016_piny.php). Teď se úprava po získání zámku znovu ověří a sloupce, které už existují, se přeskočí. **Databáze se nemění** (jen se dokončí případně nedokončená úprava z 2.9.46).

**Z verze 2.9.47 na 2.9.48:** Para závod: para jízdy (sprint, technical) se nemíchají mezi ostatní rozjížďky – nejsou v harmonogramu, v přehledu rozjížděk, na tabuli ani v „na řadě“; jsou samostatně v záložce Para s vlastním číslováním 1, 2, 3… (v Zápisu výsledků a v časomíře jako P1, P2…, na veřejném webu v pohledu Podle harmonogramu v samostatném oddílu ♿ Para). Číslování ostatních rozjížděk se tím posune (bez para jízd). **Databáze se nemění.**

**Z verze 2.9.46 na 2.9.47:** Veřejný web → Závodníci: v seznamu po hledání je u závodníka jeho profilová fotka (jen se souhlasem se
zveřejněním fotky i jména, jako v profilu). Účet závodníka → Fotka: po výběru souboru výřez a přiblížení jako ve staré verzi (posun tažením,
přiblížení posuvníkem nebo kolečkem myši), uloží se čtverec bez metadat. **Databáze se nemění.**

**Z verze 2.9.45 na 2.9.46:** PINy jako ve staré verzi. Závod → Nastavení → **PINy** (a dál i v záložce Long distance): druh **Časomíra**
nebo **Správa závodu**, vlastní PIN 4–6 číslic (bez kontroly složitosti; prázdné = náhodný 6místný), PIN jde kdykoli znovu zobrazit 👁
(zobrazení se zapíše do záznamu změn). **PIN správy** otevře administraci jen tohoto závodu se vším jako pořadatel – přihlášení:
administrace → „PIN závodu“ → závod → PIN (odkaz `administrace#pin/<závod>` je u PINů). PIN správy vytvoří, zobrazí a smaže jen PINy
časomíry, zprávu účastníkům neposílá; výsledky potvrdit smí. PINy z dřívějších verzí jsou časomíra a zobrazit nejdou (vytvořte nové).
**Databáze se mění** (PINy: druh a zašifrovaný PIN) – po nahrání proběhne sama při „Zkontrolovat a ukončit“.

**Z verze 2.9.44 na 2.9.45:** Tabule v režimu Jen výsledky (i střídání výsledků na celé tabuli) ukazuje i průběžné výsledky rozjížděk
s průběžným umístěním (označené PRŮBĚŽNÉ). Přihláška je na webu závodu záložka „✍ Přihlásit se“ jako ostatní (bez hledání); odkazy z kalendáře,
z účtu závodníka, z upozornění a odkaz v administraci (Přihlášky → nastavení) vedou na ni. Dřívější adresa `prihlaska.php?z=…` dál funguje.
**Databáze se nemění.**

**Z verze 2.9.43 na 2.9.44:** Web závodu → Přihlášení: jméno závodníka (se souhlasem se zveřejněním) vede na jeho profil stejně jako
v rozjížďkách a výsledcích. **Databáze se nemění.**

**Z verze 2.9.42 na 2.9.43:** Všechny stránky veřejného webu (kalendář, web závodu, přihláška, tabule, účet závodníka, klub, video z cíle,
stažení aplikace) mají v prohlížeči stejnou ikonu jako administrace (pohár a pádlo); přibyl i `favicon.ico`. Časomíra má dál svou ikonu.
**Databáze se nemění.**

**Z verze 2.9.41 na 2.9.42:** Měřená rozjížďka (sprint, technical), kterou časomíra odstartovala a zapsala všem dojezdy, se na veřejném webu
a na tabuli už neukazuje jako „Na vodě“, ale „Dojeto – čeká na potvrzení“ (výsledky se zveřejní po potvrzení v Zápisu výsledků) a na řadě je další
rozjížďka. V administraci v Rozjížďkách má taková rozjížďka místo ✓ značku „⚠ potvrdit“. Potvrzování lze vypnout ve Výsledcích → Nastavení.
**Databáze se nemění.**

**Z verze 2.9.40 na 2.9.41:** Veřejný web → Seriály: stejně jako v administraci jedna tabulka a přepínač kategorií (i podkategorie, kurzívou,
s počtem lidí); Celkově / disciplína zůstává. **Databáze se nemění.**

**Z verze 2.9.39 na 2.9.40:** Oprava: na veřejném webu byla grafika „))“ za názvem organizace oseknutá. **Databáze se nemění.**

**Z verze 2.9.38 na 2.9.39:** Administrace → Seriály: pořadí seriálu jen jako jedna tabulka – kategorii (Dívky, Chlapci, … i podkategorie,
ty kurzívou) vyberete přepínačem s počtem lidí jako v rankingu; volba Celkově / disciplína zůstává. **Databáze se nemění.**

**Z verze 2.9.37 na 2.9.38:** Aplikace SUP Fotofiniš 0.13: upozornění, když telefon snímá výrazně pomaleji, než slibuje (LG G8), a naposledy
naměřené snímky/s u volby kamery. Aplikaci stáhněte znovu. **Databáze se nemění.**

**Z verze 2.9.36 na 2.9.37:** Aplikace SUP Fotofiniš 0.12: v testu telefonu volba *Záznam přes MediaRecorder* (cesta, kterou používá
Fotoaparát) – ověření pro telefony, kterým zpomalené snímání do kodéru nejde plnou rychlostí. Aplikaci stáhněte znovu. **Databáze se nemění.**

**Z verze 2.9.35 na 2.9.36:** Aplikace SUP Fotofiniš 0.11: zpomalené snímání se nastavuje i s rozsahem snímků/s předem (Android 9+) –
LG G8 bez toho snímal jen 30–60 snímků/s. Aplikaci stáhněte znovu. **Databáze se nemění.**

**Z verze 2.9.34 na 2.9.35:** Aplikace SUP Fotofiniš 0.10: třetí způsob náhledu *jen před natáčením* pro telefony, kterým se zpomalené
snímání s náhledem zasekne (LG G8); po zaseknutí a zavření aplikace se příště zkusí další způsob sám. Test telefonu: volba *Bez náhledu – jen kodér*.
Aplikaci stáhněte znovu. **Databáze se nemění.**

**Z verze 2.9.33 na 2.9.34:** Aplikace SUP Fotofiniš 0.9: zoom (tlačítka a dvěma prsty), automatické natáčení podle startu rozjížďky,
průjezdy nalezené v telefonu = značky foto finiše v administraci hned připravené. Aplikaci stáhněte znovu. **Databáze se nemění.**

**Z verze 2.9.32 na 2.9.33:** Aplikace SUP Fotofiniš 0.8: oprava zaseknuté kamery na některých telefonech (LG G8) – druhý způsob náhledu,
přepne se sám nebo 👁; v testu telefonu volba *Náhled přes TextureView*. Aplikaci stáhněte znovu. **Databáze se nemění.**

**Z verze 2.9.31 na 2.9.32:** Aplikace SUP Fotofiniš 0.7: kamera přes celou obrazovku s ovládáním nad obrazem, obraz se otáčí s telefonem.
Aplikaci v telefonu stáhněte znovu. **Databáze se nemění.**

**Z verze 2.9.30 na 2.9.31:** **Foto finiš v aplikaci pro Android** (aplikace 0.6): přihlášení PINem časomíry, výběr rozjížďky, čára v náhledu,
⏺ / ⏹ ručně, pás z každého snímku (až 480 snímků/s) se sám odešle k rozjížďce. V administraci se pás bez videa zobrazí s krokováním po
snímcích. Aplikaci v telefonu stáhněte znovu. **Databáze se nemění.**

**Z verze 2.9.29 na 2.9.30:** Aplikace SUP Fotofiniš 0.5: kodér videa potvrdil plných 480 snímků/s (720p) a 240 (1080p), náhled do aplikace
ale Xiaomi omezuje na 60. Pás foto finiše se proto skládá z natočeného videa – telefon ho po zkoušce dekóduje snímek po snímku (ukáže,
jak dlouho to trvá). Pokus *Přímé čtení snímků* (Android 10+) zkusí snímky číst bez kódování. Aplikaci stáhněte znovu. **Databáze se nemění.**

**Z verze 2.9.28 na 2.9.29:** Aplikace SUP Fotofiniš 0.4: snímky počítá tam, kde opravdu přicházejí (do aplikace a z kodéru videa) –
telefon Xiaomi hlásil jen každý 4. snímek, i když snímal 240 snímků/s. Po zkoušce ukáže **pás foto finiše** ze středové čáry obrazu
(zamávejte rukou před telefonem). Aplikaci v telefonu stáhněte znovu. **Databáze se nemění.**

**Z verze 2.9.27 na 2.9.28:** Aplikace SUP Fotofiniš 0.3: zkouška se už nezasekne na „snímám…“ – během snímání ukazuje fázi a počty
snímků, po 12 s skončí s popisem, kde se zastavila; volba *Bez kodéru* pro srovnání. Aplikaci v telefonu stáhněte znovu. **Databáze se nemění.**

**Z verze 2.9.26 na 2.9.27:** Aplikace SUP Fotofiniš 0.2 (test telefonu): zkouška zpomaleného snímání teď běží jako skutečný záznam
(s kodérem videa) – bez něj telefon smí snímat pomaleji (Xiaomi ukázal 60 místo 240 snímků/s). Volba *Kratší expozice*, výpis všech
rozsahů snímků/s. Aplikaci v telefonu aktualizujte stažením znovu (instaluje se přes starou). **Databáze se nemění.**

**Z verze 2.9.25 na 2.9.26:** Oprava: aplikaci pro Android nešlo stáhnout (*Žádná oprávnění*) – na hostingu, kde web míří na celou složku
aplikace, je cesta app/ zakázaná. Aplikace je teď ve složce stahnout/ a stahuje se přes aplikace.php. Složku public/app/ na serveru můžete smazat.
**Databáze se nemění.**

**Z verze 2.9.24 na 2.9.25:** **Aplikace SUP Fotofiniš pro Android – krok 1 (test telefonu)**: stránka aplikace.php se stažením
a propojením, 📱 v Videa z cíle. Oprava: v přehrávači videí nefungoval krok o snímek vpřed. **Databáze se nemění.**

**Z verze 2.9.23 na 2.9.24:** **Foto finiš ze zpomaleného videa** (120 / 240 snímků/s z Fotoaparátu telefonu): zakreslení cílové čáry
do videa z externí kamery, rozpoznání snímků/s, nastavení zpomalení pro video uložené pomaleji, foto finiš se sloupcem na každý snímek. **Databáze se nemění.**

**Z verze 2.9.22 na 2.9.23:** **Přiblížení přímo v obraze kamery** (volby v rohu obrazu, posuvník, dvěma prsty) místo ⚙ Kamera. Oprava: vypnutá
kamera nechávala v náhledu poslední snímek a nápis *Kamera je vypnutá* jen v úzkém pruhu. Časomíru v telefonech obnovte. **Databáze se nemění.**

**Z verze 2.9.21 na 2.9.22:** **Přiblížení kamery v cíli** (⚙ Kamera) – posuvník a rychlé volby, přepnutí na širokoúhlý objektiv
nebo teleobjektiv, kde to telefon umí. Časomíru v telefonech obnovte. **Databáze se nemění.**

**Z verze 2.9.20 na 2.9.21:** **Úloha telefonu u rozjížděk** – Start i cíl / Jen start / Jen cíl; přepínač **Velké / Malé** u tlačítka Dojezd
i před startem (dřív chyběl, když startoval jiný telefon). Časomíru v telefonech obnovte. **Databáze se nemění.**

**Z verze 2.9.19 na 2.9.20:** **Přesné hodiny časomíry** pro rozjížďky se startem na jednom a dojezdy na druhém telefonu (dřív mohla
chyba hodin dosáhnout i desetin sekundy): ověřování hodin proti serveru, ukazatel přesnosti, dojezdy i bez startu na telefonu v cíli
(čas se dopočte na serveru), upozornění na nepřesné časy v zápisu výsledků. Nový soubor `public/cas.php`. Časomíru v telefonech obnovte.
**Databáze se nemění.**

**Z verze 2.9.18 na 2.9.19:** **Otáčení telefonu v nainstalované časomíře** jako v 0.21 (dřív zůstávala zamčená na výšku); v otočeném
pohledu Kamera se otáčí i okna nastavení. Časomíru nainstalovanou na plochu **odinstalujte a nainstalujte znovu** (v prohlížeči stačí obnovit).
Opravené zastaralé texty návodu. **Databáze se nemění.**

**Z verze 2.9.17 na 2.9.18:** **Videa z cíle pro závodníky** – odkaz 🎬 v účtu závodníka a ve veřejných výsledcích long distance (jen se
souhlasem se zveřejněním), stránka videa se štítkem (číslo, jméno, klub, čas na trati) a stažením se jménem a časem; **nahrání videa z externí
kamery** (GoPro, telefon – MP4 / MOV) se srovnáním času podle dojezdu nebo času snímku. Nové soubory `public/zaznam.php` a `assets/` (nahrajte celou
složku). **Databáze se nemění.**

**Z verze 2.9.16 na 2.9.17:** **Foto finiš jako 0.21** – pás z cílové čáry (z telefonu, nebo vytvořený z videa), značky ručně i z průjezdů,
**návrh pořadí a časů** v zápisu výsledků rozjížďky; **štítky videí podle programu** (rozjížďka, long distance, štafeta) s filtrem, **spárování videa
s rozjížďkou**, spojení průjezdů kamery s klepnutím časoměřiče. Časomíru v telefonech po aktualizaci obnovte (nová verze ukládá pás a čas klepnutí).
**Databáze se mění** (tabulka spárování videí s rozjížďkami – aktualizuje se sama).

**Z verze 2.9.15 na 2.9.16:** **Kamera v cíli jako 0.21** – pohled 📹 Kamera v mobilní časomíře (cílová čára, automatický i ruční záznam,
odeslání po částech i bez signálu), v administraci **Videa z cíle** (přehrávač s časem snímku, čas a čára přes video, stažení, mazání),
🎬 u dojezdů long distance a průjezdy kamerou bez dojezdu. **Databáze se mění** (nová tabulka videí – aktualizuje se sama při prvním otevření).

**Z verze 2.9.14 na 2.9.15:** **Platební údaje e-mailem** (okno QR platby → ✉ Poslat e-mailem, QR v příloze; hromadně v mřížce Každý zvlášť)
a **hromadná přihláška klubu ze souboru** pro trenéry a odkaz pro klub (šablona ČFSAS, náhled, oprava seznamu s odhlášením chybějících). **Databáze se nemění.**

**Z verze 2.9.13 na 2.9.14:** **Žádosti o započítání závodu do rankingu jako v 0.21** – formulář v účtu závodníka (záložka Ranking)
s výsledkovou listinou nebo odkazem, vyřízení správcem na stránce Ranking (schválení do závodu mimo aplikaci s hodnotou závodu, zamítnutí s důvodem),
úkol na Přehledu a upozornění. **Databáze se nemění** (údaje žádostí se ukládají do dosavadní tabulky žádostí).

**Z verze 2.9.12 na 2.9.13:** **Upozornění v den závodu jako v 0.21** – závodníkům s účtem nasazení do rozjížďky, „za chvíli startujete“,
výsledek jízdy s postupem a dojezd v long distance (vždy z potvrzených výsledků); pořadatelům výsledky čekající na potvrzení a kolize zápisů z telefonů.
Nový druh upozornění *Den závodu* je zapnutý (vypne se v nastavení upozornění). **Databáze se nemění.**

**Z verze 2.9.11 na 2.9.12:** **Kalendář jako v 0.21** – závody po měsících, filtr země a disciplín, malý měsíční kalendář vedle seznamu,
okno **Odebírat kalendář** (adresa ics, otevření v kalendáři, návod Google / Apple / Outlook), detail závodu s přidáním do Google kalendáře a .ics,
pruh **Živě** a **Právě dojeto** pro dnes probíhající závod. **Logo organizace** (Nastavení → Organizace) v hlavičce administrace,
veřejného webu a na tabuli – logo z 0.21 se nepřevádí (byl to soubor), nahrajte ho znovu. Nový soubor `public/logo.php`.
**Databáze se nemění.**

**Z verze 2.9.10 na 2.9.11:** **Tabule jako v 0.21** – rozjížďky ve třech sloupcích (připravuje se, na startu, právě dojeto s postupem),
long distance s vlnami a čísly na trati, **jen výsledky** v rozložení A / B se střídáním a skokem na nové výsledky, ovládání myší, barvy organizace.
**Databáze se nemění.**

**Z verze 2.9.9 na 2.9.10:** **Živě a rozjížďky na veřejném webu jako v 0.21** – pruh Živě, rozjížďky po kategoriích i podle harmonogramu
se značkami postupu, Sledovat aktuální, long distance s vlnami a filtry, mobilní verze, 🔍 u záložek při hledání. **Databáze se nemění.**

**Z verze 2.9.8 na 2.9.9:** **Výsledky na veřejném webu jako v 0.21** – Celkově s pravidly, Para, Štafeta, Soutěž klubů s pravidly,
výběr státní příslušnosti (redukované pořadí s původním umístěním), podkategorie a penalizace v tabulkách, odkaz na zvolený pohled.
**Databáze se nemění.**

**Z verze 2.9.7 na 2.9.8:** **Čitelný záznam změn** jako v 0.21 – akce česky, koho se týká, u úprav jen změněné údaje „staré → nové“,
filtr skupin a závodu; v přehledu závodu poslední změny čitelně a celý záznam závodu i pro pořadatele; čitelný export. Starší záznamy
se zobrazí také čitelně (úpravy přihlášek, závodů a uživatelů z dřívějška ukážou uložené hodnoty, ne rozdíl). **Databáze se nemění.**

**Z verze 2.9.6 na 2.9.7:** **Denní souhrny** pořadatelům (přihlášky za den, uzávěrka zítra / proběhla, kontrola den před závodem),
upozornění **trenérům** (nový závod, uzávěrka, zaplacený klub, výsledky klubu) a **správcům** (žádosti, selhané úlohy a chyby v logu, týdenní
souhrn). V Provozu nové pole **Hodina denních souhrnů** (výchozí 18). **Databáze se nemění.**

**Z verze 2.9.5 na 2.9.6:** **Upozornění jako v 0.21** – zvoneček v administraci a v účtu závodníka, push notifikace do telefonu
a počítače, e-maily, nastavení druhů upozornění, zpráva účastníkům z Registrace. Nová úloha cronu *Upozornění* – doporučeno spouštět cron
každou minutu. **Databáze se mění** (migrace 013 – tabulky upozornění, fronta, nastavení a zařízení; proběhne sama při ukončení údržby).

**Z verze 2.9.4 na 2.9.5:** Oprava tabule: **Právě dojeto** ukazuje poslední zapsanou rozjížďku – i když byla zapsaná v administraci
bez startu z časomíry (dřív zůstávala zobrazená stará rozjížďka). **Databáze se nemění.**

**Z verze 2.9.3 na 2.9.4:** **Harmonogram jako v 0.21** – barevná tečka kategorie v seznamu jízd, sloupec **Kontrola** (odpočinek od
předchozího kola, upozornění na krátkou pauzu, souhrn po kolech), hlídání závodníka ve dvou kategoriích (Sprint i Prone) a počet kol okruhu
pro **každé finále** (A, B, C…). **Databáze se nemění.**

**Z verze 2.9.2 na 2.9.3:** **Výsledky jako v 0.21** – výsledková listina A4 u každé disciplíny, celkového pořadí a para závodu;
medailisté s výběrem disciplíny, seskupením podle kategorie a pohlaví nebo disciplín, podkategoriemi, *jen konečné* a tiskem na jednu A4;
v exportu listy **Komplet** (formát importu závodu mimo aplikaci – import si ho vybere sám) a **Kluby**. **Databáze se nemění.**

**Z verze 2.9.1 na 2.9.2:** **Trenéři a kluby** jako v 0.21 – žádost o roli správce klubu z účtu závodníka, schválení v Účtech závodníků,
**Můj klub** (přihlášky klubu, hromadné přihlášení se společným VS, úpravy, soupiska soutěže klubů, výsledky klubu) a **odkazy pro kluby**
bez účtu (Nastavení závodu → Odkazy pro kluby). **Databáze se mění** (migrace 012: trenéři a odkazy pro kluby) – aktualizuje se sama.
Po nasazení: **Provoz → Převod dat → Doplnit účty a trenéry** převede trenéry a odkazy pro kluby z 0.21 (soubor 0.21 musí být nahraný).

**Z verze 2.9.0 na 2.9.1:** **Účty závodníků** (`ucet.php`) jako v 0.21 a **E-maily** v Nastavení (SMTP, heslo šifrovaně).
**Databáze se mění** (nové tabulky účtů, relací, odkazů a žádostí; fotka u závodníka) – aktualizuje se sama po nasazení (zálohu udělá aplikace).
Po nasazení: Nastavení → E-maily (vyplnit SMTP, poslat zkušební e-mail) a Provoz → Převod dat → **Doplnit účty závodníků** (soubor 0.21 musí být
nahraný; když už není, nahrajte ho znovu – převedená data se nemažou).

**Z verze 2.8.26 na 2.9.0:** **Veřejné profily závodníků** – historie výsledků, přihlášky na závody, hledání závodníků (záložka Závodníci)
a odkazy ze jmen ve výsledcích, seriálech a rankingu. Další na řadě: účty závodníků (2.9.1) a trenéři (2.9.2). **Databáze se nemění.**

**Z verze 2.8.25 na 2.8.26:** Oprava: **Schéma kol u formátu B** – okno má sloupce bodovaných kol a finále a jdou v něm nastavit hodnoty kategorie
(i formát A); dřív se zmenšilo jen na jeden řádek. **Databáze se nemění.**

**Z verze 2.8.24 na 2.8.25:** **Formát sprintu a technicalu jako v 0.21** – okna pravidel pro všechny, další nastavení po sekcích s náhledem,
zámek kategorií, které už jely (odemknutí slovem SMAZAT), **Schéma kol** se sloupci kol, plány, vlastními hodnotami kategorie a tiskem. **Databáze se nemění.**

**Z verze 2.8.23 na 2.8.24:** Oprava: **štafeta ve Výsledcích administrace** (i v exportu) ukazuje číslo a název týmu se členy – dřív „–“ a „—“.
**Databáze se nemění.**

**Z verze 2.8.22 na 2.8.23:** **Štafeta se měří i v administraci** (start, cíl číslem týmu, úpravy, ukončení – bez telefonu, jako long distance).
**Harmonogram:** při přepnutí Sprint / Technical se v rozbaleném nastavení ukážou hodnoty vybrané disciplíny (dřív zůstávaly předchozí). **Databáze se nemění.**

**Z verze 2.8.21 na 2.8.22:** **Harmonogram – přetahování jízd** za úchyt ⠿ místo šipek (jako 0.21), i pořadí kategorií. **Databáze se nemění.**

**Z verze 2.8.20 na 2.8.21:** **Para long v para závodě zase samostatně** – v administraci (Long distance × Para → Long distance) i v mobilní
časomíře má vlastní start, cíl i ukončení a nemíchá se do hlavního longu. **Databáze se nemění.**

**Z verze 2.8.19 na 2.8.20:** **Long distance obsloužíte i bez telefonu** – v záložce Long distance start vln, cíl číslem, časy bez čísla,
úpravy, penalizace a ukončení jako v 0.21. **Databáze se nemění.**

**Z verze 2.8.18 na 2.8.19:** **Startovní listina jako v 0.21** (pro kluby s platbou / po disciplínách a kategoriích, long distance po vlnách);
aktuální rozjížďka orámovaná, odjeté tmavší (rozjížďky, harmonogram, zápis). **Databáze se nemění.**

**Z verze 2.8.17 na 2.8.18:** **Platby jako v 0.21** – QR platba (sdílení obrázku a údajů), společná platba za víc závodníků (jeden VS, jeden QR),
QR každý zvlášť, potvrzení o zaplacení, tiskový přehled plateb, datum platby hromadně, okno platby po přidání závodníka. **Databáze se nemění.**

**Z verze 2.8.16 na 2.8.17:** **Zápis výsledků** ve Výsledky → Zápis (fronta jízd dne, čísla z listu, long distance z papíru) a
**potvrzování výsledků z časomíry** – na veřejném webu jsou až po potvrzení (u závodů v přípravě, přihláškách a probíhajících; vypnout
v Nastavení → Výsledky). Proběhlé závody se nemění. **Databáze se nemění.**

**Z verze 2.8.15 na 2.8.16:** **Tisk rozjížděk jako v 0.21** – každá rozjížďka na jeden list A4 na šířku; všechny nasazené, jen nedojeté
nebo jedna vybraná (i ikonou 🖨 na kartě rozjížďky). **Databáze se nemění.**

**Z verze 2.8.14 na 2.8.15:** **Průvodce nastavením závodu** – otevře se po založení závodu, jinak v Nastavení → Průvodce nastavením.
**Databáze se nemění.**

**Z verze 2.8.13 na 2.8.14:** **Dojezd** přehraje zvuk (klakson) a velká verze zabírá **celé okno** – zpět se přepne tlačítkem
**⇲ Malé** v rohu. **Databáze se nemění.**

**Z verze 2.8.12 na 2.8.13:** Tlačítko **Čas bez čísla** v rozjížďkách se jmenuje **Dojezd** a má přepínač **Velké / Malé**.
**Databáze se nemění.**

**Z verze 2.8.11 na 2.8.12:** **Vlny para v long distance**: v para závodě vlastní start (vlna za ostatními), v běžném závodě
se Sportem. **Zrušení startu** smaže i časy bez čísla (rozjížďka; u long distance časy po zrušeném startu, pokud nepatří jiné
jedoucí vlně). **Databáze se nemění.**

**Z verze 2.8.10 na 2.8.11:** Režim **Přiřadit časy** – časy bez čísla se přiřadí postupným klepáním na závodníky v pořadí dojezdu
(mobilní časomíra i Závod → Para). **Databáze se nemění.**

**Z verze 2.8.9 na 2.8.10:** **Čas bez čísla** i u rozjížděk s měřením času a u para časovaných jízd (mobilní časomíra
i Závod → Para v administraci) – viz Časomíra → Rozjížďky. **Databáze se nemění.**

**Z verze 2.8.8 na 2.8.9:** Oprava: nainstalovaná časomíra mohla mít dál **starou ikonu** – prohlížeč si podržel starý manifest
a na serveru zůstaly staré soubory ikon (FTP nic nemaže). Manifest se teď vždy ověřuje u serveru, odkazy na něj a na ikony nesou číslo
verze a **Zkontrolovat a ukončit** smaže zastaralé ikony (v kontrolách řádek *Zastaralé soubory*). Po aktualizaci časomíru v telefonu
**odinstalujte a nainstalujte znovu** (Android: podržet ikonu → Odinstalovat; pak v Chromu otevřít časomíru → menu → Přidat na plochu).
**Databáze se nemění.**

**Z verze 2.8.7 na 2.8.8:** **Ikony aplikací** – administrace (pohár s pádlem) a mobilní časomíra (stopky s paddleboardistou).
Administraci jde nově **nainstalovat jako aplikaci** (Chrome / Edge: ikona instalace v adresním řádku nebo menu → *Nainstalovat*;
Android: menu → *Přidat na plochu*; iPhone: Sdílet → *Přidat na plochu*), časomíra se instaluje stejně ze stránky časomíry.
Obě aplikace jsou samostatné (vlastní ikona a název). Kdo už má časomíru nainstalovanou, uvidí novou ikonu po aktualizaci aplikace
prohlížečem (obvykle do druhého dne), nebo ji odinstaluje a nainstaluje znovu. **Databáze se nemění.**

**Z verze 2.8.6 na 2.8.7:** Oprava mobilní časomíry (jako 0.21.54): po startu vlny nebo rozjížďky klepnutím na velké **START**
se zvednutí prstu už nepropíše na tlačítko či závodníka, který se mezitím objevil pod prstem. **Databáze se nemění.**

**Z verze 2.8.5 na 2.8.6:** **Para závod jako v 0.21** – záložka Para s časovanými jízdami (start, cíl klepnutím nebo číslem,
zápis časů a stavů v tabulce, průběžné pořadí, startovky), Long distance para, výsledky a celkové pořadí; nová sekce **Nastavení → Para**
(hodnocení, disciplíny, počet jízd, faktory PD). Oprava: v para jízdách se čas z klepnutí v cíli zapisuje i tehdy, když má Sprint
či Technical vypnuté měření časů (dosud zůstal jen pořadí). **Databáze se nemění.**

**Z verze 2.8.4 na 2.8.5:** Parametry **bodů podle kvality startovního pole** v úpravě seriálu a v nastavení rankingu jsou jako v 0.21
sbalitelný blok (výchozí sbaleno) s popisem vzorce, tabulkou kategorií, strmostí a **náhledem křivky**. **Databáze se nemění.**

**Z verze 2.8.3 na 2.8.4:** Na **hlavní adrese je veřejný web** (kalendář, seriály, ranking, weby závodů), **administrace je na
`…/administrace`**. Staré záložky administrace se přesměrují. Na notebooku se otevře rovnou administrace (skripty v `notebook/`
nahrajte také). Opraveno rozložení řádku závodu v kalendáři s body podle kvality pole. **Databáze se nemění.**

**Z verze 2.8.2 na 2.8.3:** **Body podle kvality startovního pole** jako v 0.21: rozpis výpočtu v okně závodu v seriálu, volba u závodu
mimo aplikaci, tabulka bodů vítěze na veřejném webu závodu, v přehledu závodu a v kalendáři. Oprava: výpočet podle kvality pole občas
selhal při prvním načtení (stránka seriálu, veřejný web). V Provozu čitelná pole s cestou a adresou v tmavém motivu. **Databáze se nemění.**

**Z verze 2.8.1 na 2.8.2:** **Provoz jako v 0.21**: aktualizace verze ve třech krocích (údržba se zálohou, automatickým koncem
a kontrolou), stav serveru, **plánované úlohy** (cron hostingu přes příkaz nebo adresu, náhradní spouštění, denní záloha, přepočet
seriálů, archivace), **zálohy databáze** (vytvoření, stažení, obnova, rotace; automaticky před aktualizací databáze), export záznamu změn,
chybový log. **Databáze se mění** (migrace 010: běhy plánovaných úloh) – migrace se provede sama a předtím se udělá záloha. Po nasazení
nastavte v administraci hostingu **cron** (Provoz → Plánované úlohy, adresa nebo příkaz), aby se zálohy dělaly i bez přihlášených uživatelů.

**Z verze 2.8.0 na 2.8.1:** **Závod upravuje jen jeho pořadatel** (jako 0.21). Správce bez přiřazení k závodu vidí jen Registraci a Výsledky
jen ke čtení, bez kontaktů a startovného, a v Nastavení může přiřadit pořadatele nebo se tlačítkem *Stát se pořadatelem* přiřadit sám.
Zakladatel nového závodu je rovnou jeho pořadatelem. **Databáze se nemění.** Po nasazení si správci, kteří závody sami vedou,
přiřadí závody tlačítkem *Stát se pořadatelem* (převod z 0.21 přenesl přiřazení pořadatelů tak, jak byla).

**Z verze 2.7.3 na 2.8.0:** **Vzhled jako 0.21** v administraci, na veřejném webu, v časomíře, přihlášce i tabuli (písma, ostré hrany,
černá hlavička a světle modré zvýraznění – barvy jdou změnit v Nastavení). **Světlý / tmavý motiv** (podle systému nebo ručně, v každém
zařízení zvlášť). **Vlaječky států** u závodníků, závodů, v rankingu i výsledcích. Veřejný web závodu má hlavičku se záložkami jako 0.21
a přihlášené v tabulce (číslo, jméno, klub, podkategorie, stát, disciplíny). V Registraci **Hromadná přihláška** (z databáze klubu nebo
ze souboru), **⇅ Ranking**, **Vybrat podle čísel** a **Hromadná úprava** s náhledem. **Databáze se nemění** (barva zvýraznění se ukládá
do nastavení organizace; bez ní platí světle modrá).

**Z verze 2.7.2 na 2.7.3:** Mobilní časomíra jako v 0.21: nabídka pohledů z titulku (Long, Štafeta, Rozjížďky, Para), rozjížďky na jedné
obrazovce bez záložek jako seznam (klepání v pořadí dojezdu, uložení celé rozjížďky), long s hledáním podle jména a akcemi u posledního dojezdu.
V administraci se výsledky rozjížďky zapisují klepáním v pořadí dojezdu. **Skutečný způsob úhrady** (převodem / hotově / kartou) zvlášť od
zvoleného způsobu platby. Výsledky: **redukované pořadí** podle státu a **para celkově**. V para závodě jedou ženy a muži para jízdy společně
(pořadí zvlášť, jako 0.21). **Databáze se mění** (migrace 009: způsob úhrady; doplní se z převodu 0.21, jinak podle zvoleného způsobu).
Para rozjížďky para závodu z 0.21 převedete opakovaným **Převodem dat**.

**Z verze 2.7.1 na 2.7.2:** Sjednocené rozhraní: všude stejný přepínač pohledů (tlačítkový pruh), stejné zobrazení závodníka
(číslo v barvě sady, **Příjmení Jméno**, klub pod jménem) a stejné štítky stavu (průběžné / konečné, DNS / DNF / DSQ, stav závodu).
Klepnutím na jméno závodníka kdekoli v závodě (rozjížďky, výsledky, LD, Para, soutěž klubů) se otevře jeho přihláška; v rozjížďkách
se závodník přesouvá tlačítkem ⇄. Ve Výsledcích lze filtrovat kategorii. Jména jsou všude v pořadí **Příjmení Jméno** (i ve veřejném
webu, seriálech a rankingu). **Hledání na veřejném webu nerozlišuje háčky a čárky** (např. „webova“ najde „Webová“), stejně jako
v administraci. **Databáze se nemění.**

**Z verze 2.7.0 na 2.7.1:** Obsah administrace je na širokém okně uprostřed (jako v 0.21). Sprint a Technical mají přepínač
**Rozjížďky | Formát**: rozjížďky po kategoriích ve sloupcích kol nebo podle harmonogramu, formát s pravidly pro všechny a kartami kategorií
(viz Rozjížďky). **Databáze se nemění.**

**Z verze 2.6.0 na 2.7.0:** Nové rozhraní administrace (viz Administrace): horní lišta s hledáním Ctrl K, lišta ikon pro Správu federace
a Správu závodu, Přehled závodu, Registrace s dlaždicemi a Platbami, Sprint a Technical zvlášť, samostatný Harmonogram s časovou osou,
Para, Výsledky přímo v administraci (tabulky, medailisté), Nastavení závodu s vnitřním menu. Nově **Soutěž klubů** (viz Soutěž klubů).
Údržba a převod dat jsou v **Provozu**. Dřívější odkazy (`#race/…/heats`, `…/reg`, `…/devices`) se přesměrují.
**Databáze se mění** (migrace 008: nominace na soupisku soutěže klubů; převezme soupisky z 0.21). Migrace se provede sama.

**Z verze 2.5.0 na 2.6.0:** Federace – seriály, bodovací systémy, ranking, závody mimo aplikaci, rozcestník a kalendář (viz Federace).
Nové menu **Federace**, `zavod.php` bez zkratky je kalendář federace. **Databáze se mění** (migrace 007: bodovací systémy, seriály,
výsledky mimo aplikaci, ranking závodů a osob, spojení osob, žádosti, původ nasazení). Migrace se provede sama.
Data federace z 0.21 převedete opakovaným **Převodem dat** se zaškrtnutím **Smazat dosavadní závody, osoby a kluby** (smaže i údaje zadané ve v2).

**Z verze 2.4.0 na 2.5.0:** Veřejný web závodu, tabule, tisk, export a kalendář (viz Veřejný web, tabule a výstupy).
Nová záložka **Výsledky** u závodu a stránky `zavod.php`, `tabule.php`, `ics.php`. **Databáze se nemění.**
Nastavení podkategorií a celkového pořadí z 0.21 se použije, dokud ho v záložce Výsledky neuložíte.

**Z verze 2.3.1 na 2.4.0:** Závod bez internetu na notebooku, víc telefonů a kontrola zápisů (viz Zařízení a Závod bez internetu).
Nová záložka **Zařízení** u závodu a složka `notebook/` v zipu. **Databáze se mění** (migrace 006: kdo závod převzal). Migrace se provede sama.
Zápisy měření se nově počítají podle času vzniku v telefonu (dřív podle pořadí doručení) – u dosavadních dat se výsledky nemění,
pokud telefony neposílaly zápisy se zpožděním.

**Z verze 2.3.0 na 2.3.1:** Harmonogram, přesun a zařazení do rozjížďky, štafety (viz Rozjížďky a Štafeta). **Databáze se mění**
(migrace 005: zaplaceno a pořadí týmů štafety). Migrace se provede sama. Harmonogram, nastavení a týmy štafety z 0.21 včetně měření
převedete opakovaným **Převodem dat** se zaškrtnutím **Smazat dosavadní závody, osoby a kluby** (smaže i přihlášky zadané ve v2).

**Z verze 2.2.0 na 2.3.0:** Rozjížďky (viz Rozjížďky). **Databáze se mění** (migrace 004: skupina rozjížďky, nasazení přihlášky).
Migrace se provede sama. Rozjížďky, jejich výsledky a nasazení (ranking) z 0.21 převedete opakovaným **Převodem dat** se zaškrtnutím
**Smazat dosavadní závody, osoby a kluby** (smaže i přihlášky zadané ve v2). Skupiny, které 0.21 nasadila dosavadním systémem (bez plánu),
nasaďte ve v2 znovu, než pojedou další kolo.

**Z verze 2.1.2 na 2.2.0:** Časomíra long distance (viz Long distance a časomíra). **Databáze se mění** (migrace 003: vazba událostí na disciplínu,
poslední použití PINu, označení zařízení). Migrace se provede sama. Výsledky LD z 0.21 převedete opakovaným **Převodem dat**
se zaškrtnutím **Smazat dosavadní závody, osoby a kluby** (smaže i přihlášky zadané ve v2).

**Z verze 2.1.1 na 2.1.2:** Přihlašování, startovné a hromadné úpravy (viz Přihlašování a startovné). U převedených závodů zůstal ceník a platební údaje z 0.21.
Zkontrolujte je v **Závod → Přihlašování**. **Databáze se nemění.**

**Z verze 2.1.0 na 2.1.1:** Nová karta **Přehled → Umístění dat**. Přesuňte data mimo web.
Data se pak najdou sama, i když složku aplikace při aktualizaci smažete a nahrajete znovu. **Databáze se nemění.**

**Z verze 2.0.0 na 2.1.0:** **Databáze se mění** (migrace 002: souhlasy, členství, rozšíření osob, závodů, kategorií a přihlášek). Migrace se provede sama.
Pak **Převod dat** (viz výše).

**2.0.0** (20. 12. 2026): první verze v2 – kostra. Nová instalace, databáze se zakládá od nuly.
