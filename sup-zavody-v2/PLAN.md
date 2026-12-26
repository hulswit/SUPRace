# SUP závody v2 – plán etap

Návrh: [NAVRH.md](NAVRH.md). Každá etapa končí nasaditelným zipem, testy a aktualizovaným NAVOD.md.
Stará aplikace 0.21.x běží dál, opravují se v ní jen chyby.

| Etapa | Obsah | Hotovo, když |
|---|---|---|
| **2.0 Kostra** ✅ 2.0.0 | Repozitář, sestavení (Vite + TS + Preact), balení zipu, instalace, údržba, přihlášení a role, registr polí (soukromí), popis API + generátor typů, sada komponent a barvy, testovací běh (PHPUnit, Vitest, Playwright) | Zip jde nainstalovat, správce se přihlásí, testy běží |
| **2.1.0 Převod a správa** ✅ | Převod dat z 0.21 v administraci, závody, přihlášky (seznam, filtry, úprava, odhlášení), osoby (sloučení, historie souhlasů), kluby (aliasy, sloučení) | Data z 0.21 jsou ve v2 |
| **2.1.1 Umístění dat** ✅ | Data mimo web jako v 0.21: složka sup-data-v2 vedle aplikace (najde se sama), data-path.php, karta Přehled → Umístění dat (kontrola cíle, bezpečný přesun, smazání staré složky) | Data mimo kořen webu |
| **2.1.2 Přihlašování** ✅ | Veřejný přihlašovací formulář (cs/en), startovné podle ceníku, VS a platební údaje, hromadné úpravy a přihlášky, přidělování čísel podle sad, kategorie podle věku | Pořadatel vypíše závod a přijímá přihlášky ve v2 |
| **2.2.0 Měření – long distance** ✅ | Události, výpočet výsledků, PINy a zařízení, PWA časomíra (IndexedDB, synchronizace), vlny se startem a sirénou, cíl (klávesnice, sady, kandidáti, hledání), časy bez čísla, penalizace, stavy, ukončení, výsledky LD | Celý LD závod jde odjet na telefonu i bez signálu |
| **2.3.0 Rozjížďky** ✅ | Plánovač a vyřazovací systém z 0.21 (pravidla i testy), nasazení podle nasazení (ranking), bodovaná kola, para jízdy na čas, zápis výsledků v administraci, další kolo, lucky losers, pořadí skupin, časomíra rozjížďky v telefonu (start se sirénou, pořadí klepnutím, stavy, VRÁTIT, bez signálu), převod rozjížděk z 0.21 | Sprint a technical se semifinále a finále, para jízdy jako v 0.21.69 |
| **2.3.1 Harmonogram a štafety** ✅ | Harmonogram (časy jízd, pauzy, ruční pořadí), ruční přesun a dodatečné zařazení závodníka do rozjížďky, štafety | Celý sprintový den podle harmonogramu, štafeta |
| **2.4.0 Offline a víc zařízení** ✅ | Víc telefonů najednou, konflikty „ke kontrole“, notebook jako místní server, převzetí a vrácení závodu bez přečíslování | Závod odjetý na notebooku se 2 telefony se vrátí na web beze ztráty |
| **2.5.0 Veřejný web a výstupy** ✅ | Web závodu (přihlášení, rozjížďky podle harmonogramu, výsledky s podkategoriemi a celkovým pořadím, LD živě, sledování, vložení do jiného webu), tabule, tisk (výsledky, startovky, medailisté), export Excel/CSV, kalendář (ICS) | Pořadatel může závod vypsat a zveřejnit výsledky jen ve v2 |
| **2.6.0 Federace** ✅ | Rozcestník s úkoly, kalendář s kolizemi, seriály (Český pohár, para seriál, více seriálů u závodu, finále, kvalita startovního pole), bodovací systémy, ranking (období, N nejlepších, k datu, stát, počáteční ranking, nasazení přihlášek), závody mimo aplikaci s importem výsledků, veřejný kalendář / seriál / ranking, převod z 0.21 | Body seriálů a ranking z převedených dat sedí s 0.21 |
| **2.7.0 Rozhraní a soutěž klubů** ✅ | Nová kostra administrace (lišta ikon Federace / Závod, hledání Ctrl K, menu uživatele, mobil), přehled závodu s připraveností, Registrace s dlaždicemi a Platbami, Sprint / Technical / Harmonogram (časová osa) / Para, výsledky v administraci, nastavení závodu s vnitřním menu, soutěž klubů (pravidla 0.21, převod soupisek, veřejně, export) | Správa závodu členěná jako v 0.21; soutěž klubů sedí s 0.21 |
| **2.7.2 Jednotné rozhraní** ✅ | Jeden přepínač pohledů, jedno zobrazení závodníka s kartou přihlášky, jednotné štítky stavů, Příjmení Jméno všude, filtr kategorie ve výsledcích, hledání bez diakritiky i na veřejném webu | Části správy se neliší ovládáním |
| **2.7.3 Časomíra jako 0.21** ✅ | Mobilní časomíra s pohledy Long / Štafeta / Rozjížďky / Para jako 0.21 (rozjížďky seznamem bez záložek), zápis rozjížďky klepáním v administraci, způsob úhrady, redukované pořadí, para celkově | Časomíra se ovládá jako 0.21 |
| **2.8.0 Vzhled a nástroje Registrace jako 0.21** ✅ | Vzhled 0.21 všude (písma, barvy, ostré hrany), světlý / tmavý motiv, vlaječky států, veřejný web s hlavičkou a tabulkou přihlášených jako 0.21, hromadná přihláška (z databáze / ze souboru), okno Ranking, výběr podle čísel, hromadná úprava s náhledem | Pořadatel pracuje v Registraci jako v 0.21 |
| **2.8.1 Závod upravuje jen pořadatel** ✅ | Správce bez přiřazení vidí v závodě jen Registraci (bez kontaktů a startovného) a Výsledky jen ke čtení, Nastavení → Pořadatelé, tlačítko Stát se pořadatelem (jako 0.21.31) | Přístup do závodu jako v 0.21 |
| **2.8.2 Provoz jako v 0.21** ✅ | Plánované úlohy (cron hostingu, náhradní spouštění), zálohy databáze (denně, před aktualizací, obnova), aktualizace verze se zálohou a kontrolou, stav serveru, export záznamu změn, chybový log | Provoz bez zásahu přes FTP |
| **2.8.3 Body podle kvality pole** ✅ | Rozpis výpočtu, veřejně na webu závodu a v kalendáři, přehled závodu, závod mimo aplikaci | Jako 0.21 |
| **2.8.4 Adresy** ✅ | Veřejný web na hlavní adrese, administrace na /administrace | Jako 0.21 (web.php / administrace.php) |
| **2.8.5 Kvalita pole – nastavení** ✅ | Parametry kvality pole v seriálu a rankingu sbalitelné, s křivkou a popisem | Jako 0.21 |
| **2.8.6 Para závod jako v 0.21** ✅ | Záložka Para: časované jízdy (start, cíl, zápis v tabulce, průběžné pořadí, startovky), Long distance para, výsledky a celkové pořadí; Nastavení → Para | Para závod jako v 0.21 |
| **2.8.7 Oprava časomíry** ✅ | Klepnutí na START neprokliká na tlačítko pod prstem (štít jako 0.21.54) | Časomíra bez chybných zápisů |
| **2.8.8 Ikony aplikací** ✅ | Ikony PWA administrace a časomíry, administrace instalovatelná | Vlastní ikony na ploše |
| **2.8.9 Oprava ikon** ✅ | Manifest bez mezipaměti, úklid starých ikon při údržbě | Nová ikona po instalaci |
| **2.8.10 Čas bez čísla v rozjížďkách** ✅ | Tlačítko Čas bez čísla v rozjížďkách s měřením a para jízdách, přiřazení později | Jako long distance |
| **2.8.11 Přiřadit časy** ✅ | Časy bez čísla postupně klepáním na závodníky, Vrátit poslední | Rychlé přiřazení u těsných dojezdů |
| **2.8.12 Vlny para, zrušení startu** ✅ | Para závod vlastní start v longu, jinak se Sportem; zrušení startu maže časy bez čísla | Para se nemíchá s longem |
| **2.8.13 Velké tlačítko Dojezd** ✅ | Čas bez čísla → Dojezd, přepínač velké / malé | Snadný zápis dojezdů |
| **2.8.14 Dojezd se zvukem přes celé okno** ✅ | Klakson při Dojezdu, velká verze přes celé okno | Časoměřič sleduje vodu |
| **2.8.15 Průvodce nastavením závodu** ✅ | Kroky Závod → Rozjížďky → Long distance → Startovné → Přihlášky → Hotovo, sám po založení závodu | Nový závod nastavený za pár minut |
| **2.8.16 Tisk rozjížděk** ✅ | Každá rozjížďka na A4 jako 0.21; všechny / nedojeté / jedna | Startovky pro rozhodčí |
| **2.8.17 Jednotný zápis výsledků** ✅ | Výsledky → Zápis: fronta jízd dne, čísla z listu, long distance z papíru; potvrzování výsledků z časomíry před zveřejněním | Zapisovatel u stolu zvládne celý den |
| **2.8.18 Platby jako v 0.21** ✅ | QR platba se sdílením, společná platba, každý zvlášť, potvrzení o zaplacení, přehled plateb | Platby jako v 0.21 |
| **2.8.19 Startovní listina** ✅ | Startovní listina pro kluby / po disciplínách jako 0.21; aktuální rozjížďka orámovaná, odjeté tmavší | Jako 0.21 |
| **2.8.20 Long distance v administraci** ✅ | Start vln, cíl číslem, časy bez čísla, úpravy a ukončení bez telefonu | Jako 0.21 |
| **2.8.21 Para long samostatně** ✅ | V para závodě vlastní start, cíl i ukončení para longu (administrace i časomíra) | Oprava |
| **2.8.22 Harmonogram – přetahování** ✅ | Jízdy a pořadí kategorií přetažením za úchyt ⠿ místo šipek | Jako 0.21 |
| **2.8.23 Štafeta v administraci** ✅ | Start, cíl, úpravy a ukončení štafety bez telefonu; oprava nastavení harmonogramu po přepnutí S / T | Jako 0.21 |
| **2.8.24 Oprava výsledků štafety** ✅ | Číslo a název týmu ve výsledcích administrace a exportu | Oprava |
| **2.8.25 Formát jako v 0.21** ✅ | Pravidla pro všechny, další nastavení s náhledem, zámek odjetých kategorií, schéma kol | Jako 0.21 |
| **2.8.26 Schéma kol formátu B** ✅ | Sloupce bodovaných kol a finále, hodnoty kategorie i u B | Oprava |
| **2.9.0 Profily závodníků** ✅ | Veřejný profil s historií výsledků a přihláškami, hledání závodníků, odkazy ze jmen | Jako 0.21 |
| **2.9.1 Účty závodníků** ✅ | E-maily (SMTP), registrace a přihlášení (heslo, odkaz e-mailem), Moje závody, přihlášky a odhlášky, Moje údaje, souhlasy, fotka, export a zrušení účtu, převod účtů z 0.21 | Jako 0.21 |
| **2.9.2 Trenéři a kluby** ✅ | Žádost o správu klubu, schválení správcem, Můj klub (soupiska, hromadné přihlášky, výsledky, soutěž klubů), odkaz pro klub bez účtu, převod z 0.21 | Jako 0.21 |
| **2.9.3 Výsledky jako v 0.21** ✅ | Výsledková listina A4 (disciplíny, celkově, para), medailisté s výběrem, seskupením a tiskem na jednu A4, export Komplet a Kluby | Jako 0.21 |
| **2.9.4 Harmonogram jako v 0.21** ✅ | Barevná tečka kategorie, sloupec Kontrola s odpočinkem, hlídání pauzy mezi koly a závodníka ve dvou kategoriích, kola pro každé finále | Jako 0.21 |
| **2.9.5 Oprava tabule** ✅ | Právě dojeto = poslední zapsaná rozjížďka (i zapsaná v administraci) | Oprava |
| **2.9.6 Upozornění** ✅ | Zvoneček, push notifikace, e-maily, nastavení druhů, zpráva účastníkům (jako 0.21) | Nové |
| **2.9.21 Úloha telefonu u rozjížděk** ✅ | Start i cíl / Jen start / Jen cíl, Velké / Malé u Dojezdu i bez startu | Nové |
| **2.9.22 Přiblížení kamery** ✅ | Zoom v ⚙ Kamera, přepnutí na širokoúhlý / teleobjektiv, kde to telefon umí | Nové |
| **2.9.23 Přiblížení v obraze** ✅ | Volby a posuvník v obraze kamery, dvěma prsty; oprava vypnuté kamery | Nové |
| **2.9.24 Foto finiš ze zpomaleného videa** ✅ | Cílová čára do videa z externí kamery, 120 / 240 snímků/s, zpomalení | Nové |
| **2.9.25 Android aplikace – krok 1: test telefonu** ✅ | Kamery, zpomalené snímání, naměřené fps, expozice, čas snímku, hodiny; stažení aplikace.php | Nové |
| **2.9.26 Oprava stažení aplikace** ✅ | APK ve stahnout/ (app/ zakázaná kořenovým .htaccess), stažení přes aplikace.php | Oprava |
| **2.9.27 Android aplikace 0.2** ✅ | Zkouška s kodérem videa (skutečné 240 snímků/s), kratší expozice | Podle testu Xiaomi |
| **2.9.28 Android aplikace 0.3** ✅ | Zkouška bez zaseknutí, průběh a diagnostika, volba bez kodéru | Oprava |
| **2.9.29 Android aplikace 0.4** ✅ | Snímky přes OpenGL a z kodéru, pás foto finiše v telefonu | Podle testu 0.3 |
| **2.9.30 Android aplikace 0.5** ✅ | Pás z dekódovaného videa (každý snímek), pokus o přímé čtení | Podle testu 0.4 |
| **2.9.31 Android aplikace – krok 2: foto finiš v telefonu** ✅ | PIN, rozjížďka, čára, ⏺ / ⏹, pás z každého snímku → rozjížďka | Nové |
| **2.9.32 Android aplikace 0.7** ✅ | Kamera přes celou obrazovku, ovládání nad obrazem, otáčení s telefonem | Úprava |
| **2.9.33 Android aplikace 0.8** ✅ | Náhled přes TextureView, samo přepne při zaseknutí (LG G8) | Oprava |
| **2.9.34 Android aplikace 0.9** ✅ | Zoom, automatické natáčení podle startu rozjížďky, průjezdy jako značky | Nové |
| **2.9.35 Android aplikace 0.10** ✅ | Náhled jen před natáčením, samo zkusí další způsob po zaseknutí | Oprava |
| **2.9.36 Android aplikace 0.11** ✅ | Zpomalené snímání se session parametry (LG G8) | Oprava |
| **2.9.36–2.9.38 Android aplikace 0.11–0.13** ✅ | Session parametry, test přes MediaRecorder, upozornění na pomalé snímání (LG G8 aplikacím nedovolí) | Oprava / závěr |
| **2.9.39 Seriál v administraci** ✅ | Jedna tabulka, přepínač kategorií i s podkategoriemi | Úprava |
| **2.9.40–2.9.41 Veřejný web** ✅ | Oprava hlavičky, seriál jako v administraci | Úprava |
| **2.9.42 Potvrzení rozjížďky** ✅ | Veřejně „čeká na potvrzení“ místo „Na vodě“, ⚠ v Rozjížďkách | Oprava |
| **2.9.43 Ikona veřejného webu** ✅ | Jedna ikona všech veřejných stránek, favicon.ico | Úprava |
| **2.9.44 Přihlášení → profil** ✅ | Jména v Přihlášených vedou na profil | Úprava |
| **2.9.45 Tabule, přihláška** ✅ | Průběžné výsledky na tabuli, přihláška jako záložka webu závodu | Úprava |
| **2.9.46 PINy** ✅ | Vlastní PIN, zobrazení PINu, PIN správy závodu | Úprava |
| **2.9.47 Fotky** ✅ | Fotky v seznamu závodníků, výřez a přiblížení fotky | Úprava |
| **2.9.48 Para jízdy** ✅ | Para jízdy para závodu mimo harmonogram ostatních, vlastní číslování | Úprava |
| **2.9.49 Oprava migrace** ✅ | Souběžné spuštění migrace databáze bez chyby „duplicate column name“ | Oprava |
| **2.9.50 Časomíra v Přehledu** ✅ | PINy pryč z Long distance, odkaz na mobilní časomíru v Přehledu závodu | Úprava |
| **2.9.51 Potvrzení, pořadatelé, smazání** ✅ | Potvrzení v designu aplikace, pořadatelé při založení závodu (výchozí žádný), smazání závodu | Úprava |
| ✅ **2.9.52 Vzhled polí** | Jednotný styl všech editovacích prvků, opravy rozložení (schéma kol, smazání závodu) | hotovo |
| ✅ **2.9.53 Eura a průvodce** | Startovné v eurech, den disciplín ve formuláři závodu, průvodce při prvním vstupu, zastavení času po ukončení | hotovo |
| ✅ **2.9.54 Účet závodníka jako 0.21** | Pás se jménem a fotkou, záložky, řádky přihlášek s platbou a akcemi | hotovo |
| ✅ **2.9.55 Sbalené přihlášky klubu, čtvercové fotky** | Můj klub – seznam přihlášek sbalený; profilové fotky čtvercové | hotovo |
| ✅ **2.9.56 Výchozí zásady GDPR** | Šablona zásad zpracování osobních údajů z 0.21 s doplněním údajů správce, kontrola před zapnutím online přihlášek | hotovo |
| ✅ **2.9.57 Smazání závodu jako 0.21** | Tlačítko a dialog s opsáním názvu závodu | hotovo |
| ✅ **2.9.58 Práva závodů jako 0.21** | Zakládat a mazat závody jen správce | hotovo |
| ✅ **2.9.59 Průvodce: para, štafeta, soutěž klubů** | Zaškrtnutí v kroku Závod | hotovo |
| ✅ **2.9.60 Přehled jen pro správce** | Pořadatel a rozhodčí mají v liště jen Závody | hotovo |
| ✅ **2.9.61 Závody od nejnovějších** | Veřejný seznam závodů sestupně | hotovo |
| ✅ **2.9.62 Rok závodu, automatická kategorie** | Rok závodu pro věk jako 0.21; kategorie nové přihlášky podle pohlaví a ročníku | hotovo |
| ✅ **2.9.63 Propojení s databází, hlavička profilu** | Přidání závodníka v registraci a hlavička veřejného profilu jako 0.21 | hotovo |
| ✅ **2.9.64 Registrace klávesnicí** | Pohyb šipkami, Enter, mezerník, / hledání | hotovo |
| ✅ **2.9.65 Stálá startovní čísla** | Stálá čísla osob, čísla federace / vlastní rozsahy sad, kontrola platnosti | hotovo |
| ✅ **2.9.66 Detail závodníka v Registraci** | Panel vpravo jako 0.21 s rychlými akcemi | hotovo |
| ✅ **2.9.67 Živé rozjížďky v administraci** | Automatická obnova, zapamatovaný pohled, sledování aktuální rozjížďky | hotovo |
| **Potvrzování na žádost** ✅ | Uložit / K potvrzení v časomíře, výrazné čekající rozjížďky, dráhy × neoficiální × pořadí na webu | 2.9.68 |
| **Potvrzení a foto finiš v telefonu** ✅ | Upozornění K potvrzení na všech telefonech, potvrzení (pořadatel / PIN správy), pás foto finiše a video na vyžádání, odhlášení a přihlášení účtem v časomíře | 2.9.69 |
| **Výchozí státní příslušnost** ✅ | Nastavení → Organizace, závodník bez státu = výchozí (jinak CZE) | 2.9.71 |
| **Vlajka i u domácího státu** ✅ | vlajka u všech závodníků a závodů; výraznější výběr v tmavé časomíře | 2.9.72 |
| **Foto finiš na celou výšku, video z aplikace** ✅ | ⛶ v časomíře i administraci; ⬆ Nahrát video z aplikace 0.14 | 2.9.73 |
| **Záznamy v aplikaci, poloha videa** ✅ | 🗂 Záznamy (aplikace 0.15), orientace MP4, ↻ Otočit | 2.9.74 |
| **Čára u otočeného videa** ✅ | poloha čáry lrot / rot, aplikace 0.16 | 2.9.75 |
| **Pás foto finiše na výšku** ✅ | dekodér bez otočení (aplikace 0.17) | 2.9.76 |
| **Vzhled aplikace pro Android** ✅ | jako web, tmavý motiv, zoom posuvníkem (aplikace 0.18) | 2.9.77 |
| **Natáčení podle dojezdů, hromadné mazání** ✅ | předzáznam, camFinPing / camPing, aplikace 0.19, kamera v časomíře | 2.9.78 |
| **Podle dojezdů i bez měření času** ✅ | předzáznam pořád, nejnovější rozjížďka (aplikace 0.20) | 2.9.79 |
| **Čipová časomíra – etapa 1** ✅ | čipy, soubor průjezdů, nastavitelný formát, long distance | 2.9.80 |
| **Čipová časomíra – etapa 2** ✅ | živě: most k dekodéru RACE RESULT (TCP 3601), obecné TCP a soubor, PIN čipové časomíry, hodiny dekodéru | 2.9.81 |
| **Čipová časomíra – etapa 3** | rozjížďky, foto finiš, kamery podle průjezdů | další |
| **Emulátor dekodéru** ✅ | PySide6, tlačítka startovních čísel → průjezd, protokol RACE RESULT | 2.9.82 |
| **Čipy od různých poskytovatelů** ✅ | kódy sad (předpona / posun), sloupce párování, stažení párování | 2.9.83 |
| **Ikony PWA** ✅ | v designu aplikace (SUP)), stopky), generátor tools/ikony.py | 2.9.84 |
| **Ikona Android aplikace** ✅ | fotoaparát s cílovou čárou, adaptivní ikona (0.21) | 2.9.85 |
| **Rychlá změna čísel v Registraci** ✅ | psaní čísla v tabulce, Prohodit, stálá čísla, Vrátit | 2.9.86 |
| **Jen stálá čísla** ✅ | Přidělit stálá čísla, stálé číslo u online přihlášek | 2.9.87 |
| **Výchozí nastavení nového závodu** ✅ | sprint B a technical A bez času, vlny longu 1/2/3 | 2.9.88 |
| **Prezentace a podmínky startu** ✅ | číslo, zaplaceno, prezentován; stolek, PIN Prezentace, podpisový arch GDPR | 2.9.89 |
| **Ranking – jen zařazené závody** ✅ | filtr v seznamu závodů rankingu | 2.9.90 |
| **Duplicity závodníků a sloučení klubů** ✅ | možné duplicity, návrhy ke sloučení klubů, sloučení vybraných (jako 0.21) | 2.9.91 |
| **Výchozí údaje GDPR** ✅ | doba uchování 5 let, zásady na vývěsce a webu pořadatele | 2.9.92 |
| **Položka Videa vždy** ✅ | přejmenování z Videa z cíle, viditelná i bez videí | 2.9.93 |
| **Výchozí záložka Rozjížďky** ✅ | Sprint a Technical se otevřou na Rozjížďkách; bez záložky Prezentace v Registraci | 2.9.94 |
| **PIN Registrace** ✅ | dřív PIN Prezentace, celá záložka Registrace | 2.9.95 |
| **Dorovnání s 0.21** ✅ | kontrola přihlášek proti databázi, filtry závodníků, vrátit hromadnou úpravu, pozvánka e-mailem, úprava PINu, bodování do Excelu, přenos závodníků (registr členů ne) | 2.9.96 |
| **Řazení závodů na veřejném webu** ✅ | zpět od nejstarších k nejnovějším | 2.9.97 |
| **Rychlá čísla – další** | nápověda volných čísel v sadě, Přečíslovat výběr od N | později |
| **Vzdálené ovládání kamer** | start/stop natáčení Android aplikace a kamery v časomíře z administrace / jiné časomíry (navrženo 24. 12. 2026) | později |
| **Android aplikace – další** | Video na vyžádání, víc telefonů v cíli | Podle zkušeností z 2.9.34 |
| **2.9.7 Denní souhrny** ✅ | Souhrny pořadatelům, uzávěrky, kontrola před závodem; upozornění trenérům a správcům | Nové |
| **2.9.8 Čitelný záznam změn** ✅ | Akce česky, koho se týká, změny staré → nové, filtr, záznam závodu pro pořadatele, export | Nové |
| **2.9.9 Veřejný web – výsledky** ✅ | Celkově s pravidly, Para, Štafeta, Soutěž klubů, redukované pořadí podle státu, podkategorie | Jako 0.21 |
| **2.9.10 Veřejný web – živě a rozjížďky** ✅ | Pruh Živě, rozjížďky po kategoriích / podle harmonogramu, Sledovat aktuální, long distance s filtry, mobilní verze | Jako 0.21 |
| **2.9.11 Tabule** ✅ | Rozjížďky ve třech sloupcích, long distance s vlnami, jen výsledky A / B se střídáním, ovládání | Jako 0.21 |
| **2.9.12 Kalendář a logo** ✅ | Měsíce, filtr země a disciplín, malý kalendář, odběr ics, detail závodu, Živě; logo organizace | Jako 0.21 |
| **2.9.13 Upozornění v den závodu** ✅ | Nasazení, za chvíli startujete, výsledek s postupem, dojezd LD; pořadateli čekající potvrzení a kolize zápisů | Jako 0.21 |
| **2.9.14 Žádosti o ranking** ✅ | Formulář v účtu závodníka s dokladem, vyřízení správcem (závod mimo aplikaci, hodnota), upozornění | Jako 0.21 |
| **2.9.15 Platba e-mailem, přihláška klubu ze souboru** ✅ | QR platba e-mailem (jednotlivě i hromadně), trenér a odkaz pro klub nahrají šablonu ČFSAS | Jako 0.21 |
| **2.9.16 Kamera v cíli (1. část)** ✅ | Pohled 📹 Kamera v časomíře (detekce průjezdu, ruční záznam, odeslání po částech), Videa z cíle v administraci, 🎬 u dojezdů long distance | Jako 0.21.30–0.21.45 |
| **2.9.17 Foto finiš** ✅ | Pás z cílové čáry, značky ručně i z průjezdů, návrh pořadí v zápisu výsledků, štítky videí podle programu, spárování s rozjížďkou, kamera + časoměřič | Jako 0.21.55–0.21.60 |
| **2.9.18 Videa pro závodníky** ✅ | 🎬 video z cíle v účtu a ve veřejných výsledcích (podepsaný odkaz, souhlas), štítek se jménem a časem, stažení; video z externí kamery se srovnáním času | Jako 0.21.43–0.21.44, 0.21.66 |
| **2.9.19 Otáčení časomíry** ✅ | Nainstalovaná časomíra se otáčí s telefonem, okna kamery se otáčejí s pohledem | Jako 0.21.34–0.21.36 |
| **2.9.20 Přesné hodiny časomíry** ✅ | Synchronizace hodin telefonů se serverem (±ms), dojezdy bez startu na telefonu v cíli, upozornění na nepřesné časy rozjížďky | Nové |
| ~~Nastavení po sekcích s jedním Uložit~~ – nebude (22. 12. 2026) | Nastavení závodu zůstává s vnitřním menu a ukládáním po sekcích | Rozhodnutí uživatele |
| **Doplňky (pořadí dohodneme)** | přenos dat (upřesnit) | Dle dohody |

Po etapě 2.5 lze v2 použít na ostrý závod místo 0.21.x (pokud nejsou potřeba doplňky).
