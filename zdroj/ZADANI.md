# SUP závody v2 – zadání a rozhodnutí

Přehled verzí:
- 2.0.0 ✅ kostra (instalace, účty a role, organizace, údržba, záznam změn, registr polí, API se schématem)
- 2.1.0 ✅ převod dat z 0.21, závody, přihlášky, osoby, kluby
- 2.1.1 ✅ umístění dat mimo web
- 2.1.2 ✅ veřejná přihláška, startovné a platby, hromadné úpravy, přidělení čísel
- 2.9.97 ✅ Veřejný web: závody zase od nejstarších k nejnovějším
- 2.9.96 ✅ Dorovnání s 0.21: kontrola přihlášek proti databázi, filtry závodníků, vrátit hromadnou úpravu, pozvánka e-mailem, úprava PINu, bodování do Excelu, přenos závodníků
- 2.9.95 ✅ PIN Registrace (dřív Prezentace) – celá záložka Registrace
- 2.9.94 ✅ Sprint a Technical: výchozí záložka Rozjížďky; zrušena záložka Prezentace v Registraci
- 2.9.93 ✅ Položka menu Videa (dřív Videa z cíle) vždy viditelná
- 2.9.92 ✅ Výchozí doba uchování a místo zásad GDPR u závodu
- 2.9.91 ✅ Možné duplicity závodníků a návrhy na sloučení klubů (jako 0.21)
- 2.9.90 ✅ Ranking: filtr „jen zařazené“ v seznamu závodů
- 2.9.89 ✅ Prezentace a podmínky startu (číslo, zaplaceno, prezentován), prezentační stolek, PIN Prezentace, podpisový arch GDPR
- 2.9.88 ✅ Výchozí nastavení nového závodu (sprint B a technical A bez času, vlny longu 1/2/3)
- 2.9.87 ✅ Přidělit jen stálá čísla; stálé číslo i u online přihlášek
- 2.9.86 ✅ Rychlá změna startovních čísel v tabulce Registrace (prohození, stálá čísla, Vrátit)
- 2.9.85 ✅ Android aplikace 0.21 – ikona ve stylu ikon PWA
- 2.9.84 ✅ Ikony PWA v designu aplikace
- 2.9.83 ✅ Čipy od různých poskytovatelů: kódy sad (předpona / posun), sloupce párování, stažení párování
- 2.9.82 ✅ Emulátor dekodéru RACE RESULT (Python + PySide6) na testování čipové časomíry
- 2.9.81 ✅ Čipová časomíra – etapa 2 (živě z dekodéru: most, PIN čipové časomíry)
- 2.9.80 ✅ Čipová časomíra – etapa 1 (čipy, soubor průjezdů, long distance)
- 2.9.79 ✅ Natáčení podle dojezdů i u rozjížděk bez měření času
- 2.9.78 ✅ Natáčení podle dojezdů (aplikace i kamera v časomíře), hromadné mazání
- 2.9.77 ✅ Vzhled aplikace pro Android, zoom posuvníkem, tmavý motiv
- 2.9.76 ✅ Pás foto finiše z aplikace 0.15–0.16 na výšku
- 2.9.75 ✅ Cílová čára u otočeného videa
- 2.9.74 ✅ 🗂 Záznamy v aplikaci, správná poloha videa, ↻ Otočit video
- 2.9.73 ✅ foto finiš na celou výšku, video z aplikace pro Android na vyžádání
- 2.9.72 ✅ vlajka i u domácího státu, výraznější výběr v tmavé časomíře
- 2.9.71 ✅ výchozí státní příslušnost pro závodníky bez státu (nastavitelná, jinak CZE)
- 2.9.70 ✅ startovní číslo v kartě rozjížďky na střed řádku
- 2.9.69 ✅ potvrzení rozjížďky v telefonu, foto finiš a video v telefonu, odhlášení a přihlášení účtem v časomíře
- 2.9.68 ✅ potvrzování výsledků z časomíry jen na žádost (Uložit / K potvrzení), výrazné čekající rozjížďky, dráhy × neoficiální × pořadí na webu
- 2.9.67 ✅ živá aktualizace rozjížděk v administraci, zapamatovaný pohled
- 2.9.66 ✅ detail závodníka vpravo v Registraci
- 2.9.65 ✅ stálá startovní čísla a vlastní čísla s rozsahy sad
- 2.9.64 ✅ registrace ovladatelná klávesnicí
- 2.9.63 ✅ přidání závodníka v registraci s propojením na databázi jako v 0.21, hlavička veřejného profilu jako v 0.21
- 2.9.62 ✅ rok závodu pro věk, automatická kategorie nové přihlášky
- 2.9.61 ✅ veřejný seznam závodů od nejnovějších
- 2.9.60 ✅ Přehled federace v liště jen pro správce (pořadatel a rozhodčí jen Závody)
- 2.9.59 ✅ průvodce – para závod, štafeta a soutěž klubů zaškrtnutím v kroku Závod
- 2.9.58 ✅ zakládání a mazání závodů jen správce (jako 0.21)
- 2.9.57 ✅ smazání závodu jako 0.21 – tlačítko a dialog s opsáním názvu
- 2.9.56 ✅ výchozí zásady zpracování osobních údajů převzaté z 0.21
- 2.9.55 ✅ Můj klub – seznam přihlášek sbalený, čtvercové profilové fotky
- 2.9.54 ✅ účet závodníka na veřejném webu vzhledem jako 0.21 (pás se jménem, záložky, řádky přihlášek)
- 2.9.53 ✅ startovné v eurech, den disciplín ve formuláři závodu, průvodce při prvním vstupu, čas stojí po ukončení
- 2.9.52 ✅ jednotný vzhled editovacích prvků, opravy rozložení
- 2.9.51 ✅ potvrzení v designu aplikace, pořadatelé při založení, smazání závodu
- 2.9.50 ✅ PINy pryč z Long distance, mobilní časomíra v Přehledu
- 2.9.49 ✅ oprava souběžné migrace databáze (duplicate column name)
- 2.9.48 ✅ para jízdy samostatně s vlastním číslováním
- 2.9.47 ✅ fotky v seznamu závodníků, výřez a přiblížení fotky
- 2.9.46 ✅ PINy: vlastní PIN, zobrazení, PIN správy závodu
- 2.9.45 ✅ průběžné výsledky na tabuli, přihláška jako záložka webu závodu
- 2.9.44 ✅ jména v Přihlášených odkazují na profil
- 2.9.43 ✅ stejná ikona všech veřejných stránek
- 2.9.42 ✅ dojetá rozjížďka čekající na potvrzení není veřejně „Na vodě“
- 2.9.41 ✅ seriál na veřejném webu – jedna tabulka, přepínač kategorií jako v administraci
- 2.9.40 ✅ oprava oseknuté grafiky za názvem organizace na veřejném webu
- 2.9.39 ✅ seriál v administraci – jedna tabulka, přepínač kategorií i s podkategoriemi
- 2.9.38 ✅ aplikace 0.13 – upozornění na telefon s pomalým zpomaleným snímáním
- 2.9.37 ✅ aplikace 0.12 – test: záznam přes MediaRecorder
- 2.9.36 ✅ aplikace 0.11 – zpomalené snímání se session parametry (LG G8 jen 15 dávek/s)
- 2.9.35 ✅ aplikace 0.10 – náhled jen před natáčením (LG G8 se zasekává i s TextureView)
- 2.9.34 ✅ aplikace 0.9 – zoom, automatické natáčení podle startu, průjezdy jako značky
- 2.9.33 ✅ aplikace 0.8 – náhled přes TextureView (zaseknutá kamera LG G8)
- 2.9.32 ✅ aplikace 0.7 – kamera přes celou obrazovku, otáčení s telefonem
- 2.9.31 ✅ foto finiš v aplikaci pro Android (krok 2) – pás z telefonu rovnou k rozjížďce
- 2.9.30 ✅ aplikace pro Android 0.5 – pás z dekódovaného videa, pokus o přímé čtení snímků
- 2.9.29 ✅ aplikace pro Android 0.4 – snímky přes OpenGL, pás foto finiše v telefonu
- 2.9.28 ✅ aplikace pro Android 0.3 – zkouška se nezasekne, průběh a diagnostika
- 2.9.27 ✅ aplikace pro Android 0.2 – zkouška s kodérem videa, kratší expozice
- 2.9.26 ✅ oprava stažení aplikace pro Android (Žádná oprávnění)
- 2.9.25 ✅ aplikace pro Android – krok 1 test telefonu; oprava kroku vpřed v přehrávači
- 2.9.24 ✅ foto finiš ze zpomaleného videa (externí kamera, cílová čára, zpomalení)
- 2.9.23 ✅ přiblížení v obraze kamery, oprava vypnuté kamery
- 2.9.22 ✅ přiblížení kamery v cíli (širokoúhlý / teleobjektiv přes zoom)
- 2.9.21 ✅ úloha telefonu u rozjížděk (start / cíl / obojí), Velké / Malé u Dojezdu i bez startu
- 2.9.20 ✅ přesné hodiny časomíry (start a cíl na dvou telefonech)
- 2.9.19 ✅ otáčení telefonu v nainstalované časomíře jako 0.21
- 2.9.18 ✅ videa z cíle pro závodníky (účet, veřejné výsledky), video z externí kamery se srovnáním času
- 2.9.17 ✅ foto finiš, štítky videí podle programu, spárování s rozjížďkou
- 2.9.16 ✅ kamera v cíli jako 0.21 (záznam z časomíry, videa z cíle v administraci)
- 2.9.15 ✅ platební údaje e-mailem, hromadná přihláška trenéra ze souboru
- 2.9.14 ✅ žádosti o započítání do rankingu jako 0.21
- 2.9.13 ✅ upozornění v den závodu jako 0.21
- 2.9.12 ✅ veřejný web: kalendář a logo jako 0.21
- 2.9.11 ✅ tabule jako 0.21
- 2.9.10 ✅ veřejný web: živě a rozjížďky jako 0.21
- 2.9.9 ✅ veřejný web: výsledky jako 0.21
- 2.9.8 ✅ čitelný záznam změn jako 0.21
- 2.9.7 ✅ denní souhrny pořadatelům, upozornění trenérům a správcům
- 2.9.6 ✅ upozornění jako 0.21 – zvoneček, push notifikace, e-maily, zpráva účastníkům
- 2.9.5 ✅ oprava: tabule – Právě dojeto se aktualizuje
- 2.9.4 ✅ harmonogram jako 0.21 – barvy kategorií, kontrola odpočinku, kola pro každé finále
- 2.9.3 ✅ výsledky jako 0.21 – výsledková listina, medailisté, export Komplet a Kluby
- 2.9.2 ✅ trenéři a kluby, odkazy pro kluby
- 2.9.1 ✅ účty závodníků, e-maily (SMTP)
- 2.9.0 ✅ veřejné profily závodníků (etapa 2.9 – profily a účty)
- 2.8.26 ✅ oprava: schéma kol u formátu B
- 2.8.25 ✅ formát sprint / technical jako 0.21 včetně schématu kol
- 2.8.24 ✅ oprava: štafeta ve výsledcích administrace a exportu
- 2.8.23 ✅ štafeta – měření v administraci; harmonogram – nastavení po přepnutí S / T
- 2.8.22 ✅ harmonogram – přetahování jízd (DnD) místo šipek
- 2.8.21 ✅ para long v para závodě samostatně – vlastní start, cíl i ukončení
- 2.8.20 ✅ long distance v administraci – start, cíl, úpravy (bez telefonu)
- 2.8.19 ✅ startovní listina jako v 0.21; aktuální rozjížďka orámovaná, odjeté tmavší
- 2.8.18 ✅ platby jako v 0.21 (QR platba, společná platba, potvrzení o zaplacení, přehled plateb)
- 2.8.17 ✅ jednotný zápis výsledků (Výsledky → Zápis), potvrzování výsledků z časomíry
- 2.8.16 ✅ tisk rozjížděk jako v 0.21 (každá na A4; všechny / nedojeté / jedna)
- 2.8.15 ✅ průvodce nastavením nového závodu
- 2.8.14 ✅ zvuk při Dojezdu, velký Dojezd přes celé okno
- 2.8.13 ✅ tlačítko Dojezd (dřív Čas bez čísla) s přepínačem velké / malé
- 2.8.12 ✅ vlny para v long distance (para závod vlastní start, jinak se Sportem); zrušení startu maže časy bez čísla
- 2.8.11 ✅ režim Přiřadit časy (časy bez čísla postupně klepáním)
- 2.8.10 ✅ čas bez čísla u rozjížděk s měřením a para jízd (časomíra i administrace)
- 2.8.9 ✅ oprava: nainstalovaná časomíra se starou ikonou (manifest bez mezipaměti, úklid starých ikon)
- 2.8.8 ✅ ikony PWA – administrace a časomíra (administrace nově instalovatelná)
- 2.8.7 ✅ oprava: klepnutí na START v časomíře už neprokliká na tlačítko pod prstem
- 2.8.6 ✅ para závod jako 0.21 (záložka Para s měřením a zápisem v tabulce, Nastavení → Para)
- 2.8.5 ✅ parametry kvality startovního pole v seriálu a rankingu jako 0.21 (sbalitelné, náhled křivky)
- 2.8.4 ✅ veřejný web na hlavní adrese, administrace na /administrace
- 2.8.3 ✅ body podle kvality startovního pole jako 0.21 (rozpis, veřejně, přehled, kalendář, závod mimo aplikaci), tmavý motiv v Provozu
- 2.8.2 ✅ Provoz jako 0.21: cron, zálohy databáze, aktualizace verze se zálohou a kontrolou, stav, export záznamu změn, chybový log
- 2.8.1 ✅ závod upravuje jen pořadatel; správce bez přiřazení jen ke čtení (registrace bez kontaktů a startovného, výsledky) jako 0.21
- 2.8.0 ✅ vzhled 0.21 se světlým / tmavým motivem a vlaječkami, hromadná přihláška, Ranking a hromadná úprava v Registraci
- 2.7.3 ✅ časomíra jako 0.21 (Long / Štafeta / Rozjížďky / Para), zápis rozjížďky klepáním, způsob úhrady, redukované pořadí, para celkově
- 2.7.2 ✅ jednotné rozhraní (pohledy, závodník, štítky), Příjmení Jméno, hledání bez diakritiky na veřejném webu
- 2.7.1 ✅ rozjížďky a formát jako v 0.21, obsah uprostřed
- 2.7.0 ✅ nové rozhraní administrace (Správa federace / Správa závodu), soutěž klubů
- 2.6.0 ✅ federace: seriály, bodovací systémy, ranking, závody mimo aplikaci, rozcestník a kalendář
- 2.5.0 ✅ veřejný web závodu, tabule, tisk, export Excel/CSV, kalendář ICS
- 2.4.0 ✅ závod bez internetu na notebooku (telefony přes Wi-Fi), víc zařízení, kontrola kolizí
- 2.3.1 ✅ harmonogram, přesun a zařazení do rozjížďky, štafety
- 2.3.0 ✅ rozjížďky: plánovač a vyřazovací systém, bodovaná kola, para jízdy, časomíra rozjížděk
- 2.2.0 ✅ časomíra long distance (mobilní, i bez signálu), PINy, vlny, výsledky LD, převod LD z 0.21





## 2.9.97 (26. 12. 2026) – řazení závodů na veřejném webu

- Seznam závodů na veřejném webu (Nadcházející, Proběhlé, Vše) je zase seřazený od nejstaršího k nejnovějšímu (vrací změnu z 2.9.61).

## 2.9.96 (26. 12. 2026) – dorovnání s 0.21

- Registr členů se nepřidává (rozhodnutí 26. 12.). Místo něj **kontrola přihlášek proti databázi závodníků** – `Domain\EntryCheck`: členské číslo jiné osoby, jiné členské číslo / pohlaví napojené osoby, nový závodník s prohozeným jménem nebo stejným jménem a ročníkem ±1 / bez ročníku → `status = check`, `entries.check_why` (ORG_ONLY). Online přihláška (ne z účtu), ručně zadaný nový závodník, hromadná ze souboru, trenér / odkaz klubu. V pořádku (hromadně i v kartě) důvod smaže. Podobná jména záměrně ne (kontrola vyřadí z nasazení).
- **Závodníci – rozšířené filtry** jako 0.21.8: `Domain\PersonFilter`, `personsList` (member, f, sort), `personsFilterOptions`; `web/admin/personlist.tsx` (panel, štítky, adresa `#persons/f/<filtry>`, řazení).
- **Vrátit hromadnou úpravu** (poslední, do hodiny): snímek v `settings` `bulk_undo:<závod>`, `entriesEditUndoState`, `entriesEditUndo`; změněné mezitím se přeskočí.
- **Pozvánka uživatele e-mailem**: `userInvite` (nový i stávající uživatel, odkaz `administrace#pozvanka/<token>` 7 dní, v `user_tokens` jen sha256), `inviteCheck`, `inviteAccept` (heslo, přihlášení); bez SMTP se odkaz ukáže správci.
- **Úprava PINu** (`pinUpdate`): označení a platnost, relace PINu do nového konce; PIN správy jen PINy časomíry a ne déle než sám.
- **Bodovací systém do Excelu** (`pointSystemExport` xlsx / csv – Místo, Body; jde nahrát zpět) a **šablona** (`pointSystemTemplate`).
- **Přenos závodníků do jiné instalace** (`Ops\Transfer`, formát sup2-prenos-1; `transferState/Export/Upload/Preview/Import/Delete`; stažení přes zaloha.php; import jen do prázdné instalace, potvrzení PŘENÉST, záloha, porovnání rankingu). Závody v rankingu se převedou na skryté závody mimo aplikaci s pevnou hodnotou.
- Migrace 021 (`entries.check_why`, `user_tokens`).

## 2.9.95 (26. 12. 2026) – PIN Registrace

- Druh PINu `desk` přejmenován z „Prezentace“ na „Registrace“ (v databázi beze změny).
- Přístup: celá záložka Registrace svého závodu (Přihlášky, Platby) – `Kernel::DESK_FNS` (raceGet, entriesList, entrySave, entryCancel, entriesBulk, entriesEdit, entryBib, entryPresent, bibsAssign, paySharedSet, payInfo, payMail, bulkPreview, bulkSave, bulkTemplate, clubCreate, clubRoster, rankingOp, rankingSet, timingState, personSearch, clubsList) a funkce označené `desk`. Přihlášky jako pořadatel (i kontakty a platby). Ne: ostatní záložky, nastavení, PINy, přehled, zpráva účastníkům, cizí závod.
- Administrace: PIN Registrace má v liště jen Registraci, jiné adresy přesměrují na `#race/<id>/entries`; prezentační stolek (DeskShell) zrušen.

## 2.9.94 (25. 12. 2026) – výchozí záložka Rozjížďky

- Sprint a Technical v administraci: přepínač Rozjížďky | Formát se otevře vždy na Rozjížďkách (dřív na Formátu, dokud nebylo nic nasazené).
- Registrace: zrušena záložka Prezentace (stolek) – zbytečná, prezentuje se v tabulce (P, hromadně, detail). Stolek (desk.tsx) zůstává pro PIN Prezentace; stará adresa `#race/…/entries/desk` otevře seznam.

## 2.9.93 (25. 12. 2026) – položka Videa

- Menu závodu: „Videa z cíle“ přejmenováno na „Videa“ (EN „Videos“), položka je vždy viditelná (dřív jen se záznamy); počet videí u ní zůstává.

## 2.9.92 (25. 12. 2026) – výchozí údaje GDPR

- Přihlášky a startovné → Správce údajů: *Doba uchování* výchozí „5 let“, *Kde jsou zásady k dispozici* výchozí „na vývěsce u registrace a na webu pořadatele“.
- Nový závod je dostane rovnou do nastavení (`Races::GDPR_DEFAULTS`), u starších závodů s prázdnými poli je formulář předvyplní; vyplněné hodnoty se nemění.

## 2.9.91 (25. 12. 2026) – možné duplicity závodníků, návrhy na sloučení klubů

- Požadavek: chyběla záložka Závodníci → Možné duplicity a návrhy na sloučení klubů z 0.21.
- `Domain/Dupes.php`: pravidla z 0.21 (Race\Persons::dupes – stejné jméno a ročník / ±1 / bez ročníku, prohozené, podobné křestní jméno vč. domáckých podob, podobné příjmení; různá členská čísla vynechat; Race\Clubs::suggest – klíč bez diakritiky a obecných slov, slova seřazená, Levenshtein ≤ 1 / 2).
- Migrace 020: `person_not_dup` (ULID dvojice), `club_not_same` (normalizované názvy). Převod z 0.21 (`ImportV1::notDup`) v importRun i importAccounts.
- API (jen správce): `personDupes` (race_id?, limit; bez kontaktů), `personNotDup`, `clubSuggest`, `clubNotSame`, `clubMergeGroup` (into, ids, name – přejmenování, starý název jako alias); `clubMerge` sdílí `mergeClub`; `personMerge` maže označení slučované osoby. Audit person.not_dup, club.not_same.
- UI: `web/admin/dupes.tsx` (DupesPanel, ClubSuggest), záložky v Závodníci (`#persons/dupes[/<race>]`), sloučení vybraných klubů v Klubech.
- Testy: `tests/php/zz_duplicity_test.php`, `tests/e2e/p-duplicity.spec.cjs`.

## 2.9.90 (25. 12. 2026) – ranking: jen zařazené závody

- Požadavek: v administraci federace / ranking filtr na zobrazení jen závodů zařazených do rankingu.
- `web/admin/fed.tsx` RankingView: zaškrtávátko *jen zařazené* (`r.on`), kombinuje se s *jen v období*; pamatuje se v localStorage `sup2-rank-on`. Test v `i-federace.spec.cjs`.

## 2.9.89 (25. 12. 2026) – prezentace a podmínky startu, podpisový arch GDPR

- Požadavek: do závodu nasadit jen závodníka s číslem, zaplaceným startovným a prezentovaného. Odpovědi: prezentace jednou za závod; prezentovat smí i PIN; long distance / časomíra jen označí; u nového závodu všechny podmínky zapnuté. Doplněno: podpisový arch GDPR jako v 0.21.
- Migrace 019: `entries.present_at` (ORG_ONLY), `present_by` (nevypisuje se). `Domain/Ready.php`: `settings.ready` {bib, paid, present} (chybí = vypnuto), `missing()`, `map()`; `Rows::entries` → `ready_miss`.
- API: `entryPresent` (ids, on; audit entry.present / entry.unpresent), `deskList`, `deskPay` (hotově), `raceReadySave` (audit race.ready); `heatsSeed` arg `all` (vrací `skipped`), `heatsNotReady`; `TimingApi::state` → `miss` u řádků longu. `raceCreate` zapne podmínky (`Races::newDefaults()`).
- PIN druhu `desk` (Prezentace): jen funkce s `'desk' => true` (deskList, deskPay, entryPresent, entryBib – řádky bez kontaktů). Přihlášení jako PIN správy.
- UI: `web/admin/desk.tsx` (DeskPage, ReadyCard, výběr při nasazení), Registrace (✓P / ⚠, dlaždice, P, hromadně, detail, záložka Prezentace, samostatný stolek pro PIN), `web/admin/gdpr.tsx` (podpisový arch bez e-mailů), ⚠ v časomíře a ve startovní listině longu.
- Testy: `tests/php/zz_prezentace_test.php`, `tests/e2e/o-prezentace.spec.cjs`.

## 2.9.88 (25. 12. 2026) – výchozí nastavení nového závodu

- Požadavek: u nového závodu výchozí sprint formát B bez měření času, technical formát A bez měření času; long distance vlny Open muži 1, Open ženy 2, všichni ostatní 3.
- `Races::setup(..., $defaults)` – z `raceCreate` a `raceUpdate` (nově přidaná disciplína): format S {format B, timed false}, T {format A, timed false} (`Races::NEW_FORMATS`), L {waves} z `Races::ldWaves` (po založení kategorií; para kategorie dál řídí `Ld::effWaves`). Převod z 0.21 (formáty z importu) beze změny, `Heats::DEFAULTS` beze změny – stávající závody se nemění.
- Testy starších funkcí běží se starými výchozími hodnotami (`SUP_OLD_DEFAULTS=1` v tests/php/run.php a v playwright.config.cjs); nové výchozí hodnoty ověřuje `zz_vychozi_test.php`.

## 2.9.87 (24. 12. 2026) – jen stálá čísla, ostatní bez čísla

- Požadavek: nepřidělovat čísla automaticky – závodníci bez stálého čísla zůstanou bez čísla (čísla se přidělují v registraci podle velikosti, klubu…); stálé číslo automaticky i u online přihlášek.
- `Bibs::assign($raceId, $permOnly)` – jen krok 1 (stálá čísla majitelům); `bibsAssign` arg `what` all|perm (audit `what`, hláška `bibs.done_perm`).
- `Bibs::fillPerm` (stálé číslo přihlášce bez čísla, ne perm_off, ne odhlášené, režim fed, když není obsazené) po uložení přihlášky v `RegApi` (web, účet závodníka, odkaz klubu) a `EntryToolsApi::enter` (hromadně, klub).
- Registrace: tlačítka *Přidělit stálá čísla* (jen režim fed) a *Přidělit čísla všem* (dosavadní, id en-bibs).

## 2.9.86 (24. 12. 2026) – rychlá změna startovních čísel

- Požadavek: ruční přidělování / změna automaticky přidělených čísel v Registraci rychleji a jednodušeji. Vybrány body návrhu 1 (psaní v tabulce), 2 (Prohodit), 3 (stálá čísla – stačí „jen pro tento závod“, evidence se nemění) a 6 (pojistky); jen pořadatel a PIN správy.
- `entryBib(race_id, id, bib|null, expect?, swap?)` (auth race, ne PIN časomíry): `expect` = číslo, které uživatel viděl – jinak CONFLICT `bib.changed` (extra current); stálé číslo (režim fed, `Bibs::permFor`): perm_off = číslo ≠ stálé (null → 0); `Bibs::saveError` jako u uložení přihlášky; obsazené číslo v sadě → VALIDATION `entry.bib_dup` s extra `dup` {id, name, bib, gets}; `swap` = držitel dostane dosavadní číslo (i žádné), jeho perm_off stejně, kontrola cizího stálého čísla i pro něj (pak se odmítne celé). Záznam změn `entry.save` s changes bib (a perm_off) u obou. Vrací {rows (annotate), perm_off, swapped}.
- Administrace (`entries.tsx`): pole čísla v řádku (klepnutí na číslo, F2, číslice na zvýrazněném řádku), Enter/Tab/↓ uloží a jde na další, ↑/Shift+Tab na předchozí, Esc zruší, blur uloží; nabídka Prohodit (fokus, Esc zruší); hláška s Vrátit (u prohození bez původního čísla vrací držitel); řádky se po uložení jen nahradí (`patch` z `race.tsx`), bez načtení celé registrace.

## 2.9.85 (24. 12. 2026) – ikona Android aplikace

- Požadavek: podobná ikona i pro Android aplikaci (foto finiš).
- `tools/ikony.py`: motiv fotoaparát (bílé tělo, černý objektiv s bílým kroužkem) se svislou modrou cílovou čárou na černém pozadí. `android/res/mipmap-*/ic_launcher.png` (48–192 px, celoplošné) pro Android 6–7, adaptivní ikona `mipmap-anydpi-v26/ic_launcher.xml` (pozadí `@color/ic_launcher_bg` #000000 v `values/ic_launcher.xml`, popředí `ic_launcher_foreground.png` 108 dp s motivem v bezpečné zóně, 0,74). aapt s android.jar 23 prvek adaptive-icon přeloží (kontroluje jen atribut android:drawable).
- Aplikace 0.21 (versionCode 21), jinak beze změn.

## 2.9.84 (24. 12. 2026) – ikony PWA

- Požadavek: ikony PWA mobilních aplikací víc odpovídající designu aplikace.
- `tools/ikony.py` (fontTools + rsvg-convert, písmo Barlow Condensed 800 z @fontsource jako křivky): administrace „SUP))“ (bílé SUP, modré „))“ jako logo v liště), časomíra ploché stopky (bílý ciferník, modrá výseč); černý celoplošný čtverec (ostré hrany), maskable s motivem v bezpečné zóně (0,66), apple 0,8, 32 px zjednodušené. Zdrojová SVG `web/static/icons/{admin,timing}.svg`, `public/favicon.ico` z ikony administrace.
- Manifesty: theme_color a background_color #000000 (horní lišta), verze ikon ?v=2.9.84.

## 2.9.83 (24. 12. 2026) – čipy od různých poskytovatelů, opakující se čísla v sadách

- Požadavek: startovní čísla se v kategoriích (sadách) opakují; aplikace může u různých závodů používat časomíry různých poskytovatelů, takže druh čipů nejde určit dopředu. Dotaz: export párování pro emulátor.
- `settings.chip.sets` {group_id: {pre, add}} (jen neprázdná pravidla, předpona A–Z 0–9 do 8 znaků, posun 0–999999): v režimu čip = číslo `Chips::bibOf` – čip = předpona + (číslo + posun), vyhrává nejdelší sedící předpona, pak největší posun; holé číslo = sady bez pravidla (všechny sady s pravidlem → nikomu; bez pravidel kterákoli sada jako dosud). `apply` filtruje kandidáty podle sady (`Ld` řádek `set`). `chipOfBib` – opačný směr pro export.
- `chipCfgSave` přijímá `sets` jako seznam {group_id, pre, add} (sada musí patřit závodu, chyba `chip.pre_bad`), záznam změn „Kódy sad čipů“ čitelně; `ChipApi::out` vrací `sets` jako objekt.
- `chipPairs` volitelně `cols` {bib, chip, set} (sloupce od 1, sada 0 = bez) – soubory poskytovatelů; uvozovky kolem hodnot se ořežou.
- `chipExport` (pořadatel, audit `chip.export`, bez rev): „cislo;cip;sada“ (záhlaví, CRLF), řazeno podle sady a čísla, přihlášky s čipem a v režimu čip = číslo i ostatní s číslem (čip podle kódů sad) – pro emulátor dekodéru a poskytovatele.
- Administrace: tabulka Kódy sad (při zapnutém čip = číslo a víc sadách, příklad pro č. 12), tlačítko Stáhnout párování, v Hromadně vložit sloupce a načtení souboru (UTF-8 / Windows-1250).

## 2.9.82 (24. 12. 2026) – emulátor dekodéru

- Požadavek: jednoduchá aplikace pro Windows emulující průjezdy – klepnutí na startovní číslo pošle průjezd; v Pythonu s PySide6.
- `public/stahnout/emulator-dekoderu.py` (PySide6): TCP server s protokolem dekodéru RACE RESULT (GETPROTOCOL, SETPROTOCOL, PASSINGS;N;soubor, od:počet + prázdný řádek / ONLY N, GETTIME, PING, SETPUSHPASSINGS s #P), záznam průjezdu `číslo;čip;datum;čas;1;5;-58;[00];0;1;smyčka;0;0`. Okno: port, stav (připojení), smyčka, datum 0000-00-00, čísla od–do s předponou čipu nebo párování ze souboru „číslo;čip[;sada]“ (cp1250 i UTF-8), mřížka tlačítek s počtem průjezdů, pole číslo/čip + Enter, seznam průjezdů, nový soubor. Nastavení v QSettings. Bez PySide6 vypíše, jak ho nainstalovat.
- Administrace: odkaz ke stažení v kartě Živě z dekodéru (krok 4).

## 2.9.81 (24. 12. 2026) – čipová časomíra, etapa 2 (živě)

- Požadavek: data z čipové časomíry RACE RESULT živě během závodu, konfigurovatelně pro jiné systémy.
- Protokol dekodéru RACE RESULT (TCP 3601, text, CrLf): GETPROTOCOL / SETPROTOCOL (nejvyšší podporovaná verze), `PASSINGS` → `PASSINGS;N;soubor`, `od:počet` → záznamy průjezdů a prázdný řádek (`ONLY N` mimo rozsah), `GETTIME`. Most používá dotazování (pull) po 1 s – funguje i se staršími dekodéry, po výpadku pokračuje od posledního přečteného průjezdu; nový soubor dekodéru (jiné číslo souboru nebo méně průjezdů) = čte od začátku.
- Most `public/stahnout/most-cipy.py` (Python 3.8+, jen standardní knihovna): zdroje `--dekoder` (RACE RESULT), `--tcp` (obecné řádky po síti, `--prikaz`), `--soubor` (dopisovaný soubor), `--zkusebni-dekoder` (napodobí dekodér; čip + Enter, `--cipy`, `--kazdych`). Přihlášení `loginPin` s `chip: true` (PIN se zadává při spuštění, neukládá se), fronta `most-cipy-<závod>.fronta` a stav `.stav` vedle skriptu, dávky po 200 řádcích, hlášení každých 10 s, při výpadku opakování s prodlevou; odmítnutá dávka → po jednom řádku, odmítnutý řádek do `.odmitnute`.
- PIN druhu `chip`: `loginPin(chip=true)` přihlásí jen PIN čipů, časomíra a administrace PIN čipů nepřijmou; Kernel – relace PINu čipů smí jen funkce s `'chip' => true` (chipPush). PIN vytvoří jen pořadatel s účtem (PIN správy dál jen PINy časomíry – nezobrazí ani nesmaže PIN čipů).
- `chipPush(race_id, lines ≤ 500, src, info)` (`'rev' => false` – Kernel u něj nezvyšuje rev; změnu ohlásí `apply` jen při novém dojezdu): `Chips::push` – parse podle nastavení formátu, `INSERT OR IGNORE` (stejný průjezd podruhé se přeskočí), `apply` při nových průjezdech nebo nejvýš 1× za 5 s; stav mostu `DATA_DIR/cache/chiplive-<závod>.json` (poslední spojení, zdroj, verze, průjezdů v dekodéru, fronta, chyba, přijato, odchylka hodin dekodéru = čas dne dekodéru − čas serveru v okamžiku zjištění). `chipState.live`. Archivovaný závod průjezdy nepřijme, závod převzatý notebookem také ne (zámek offline).
- `chipCfgSave`: změna posunu přepočítá `at_ms` průjezdů, které ještě nejsou dojezdem (`Chips::reoffset`).
- Administrace: karta *Živě z dekodéru* (stav mostu, hodiny dekodéru a *Srovnat posunem*, návod: PIN, stažení, příkaz se zkratkou závodu a adresou, zkušební dekodér); obnovování po 3 s, když most běží. PINy: druh *Čipová časomíra*.
- Etapa 3: rozjížďky, foto finiš, kamery podle průjezdů.

## 2.9.80 (24. 12. 2026) – čipová časomíra, etapa 1

- Požadavek: připravit aplikaci na čipovou časomíru typu RACE RESULT, konfigurovatelně pro odchylky jiných systémů; cíl jsou živá data (etapa 2), teď etapa 1.
- Migrace 018: `entries.chip` (jedinečný v závodě, Privacy ORG_ONLY), `chip_reads` (čip, at_ms = čas serveru, raw_ms = čas dekodéru, loc, src, status, event_ref).
- `Domain\Chips`: `cfg` (settings.chip – preset raceresult / csv / custom, čip = číslo, oddělovač, záhlaví, sloupce, formát času, posun, místa, opakované čtení, nejkratší čas), `parse` (řádek → průjezd; RACE RESULT záznam průjezdu dekodéru, značka na začátku se vynechá, datum 0000-00-00 = den závodu), `import` (náhled / uložení, duplicity podle čip + raw + místo), `apply` (do long distance: první průjezd ≥ start vlny + min, dedup, po cíli, před startem, neznámý, mimo LD; událost `finish` s entrant_id, actor chip, zařízení chip:<závod>), `pairs` (číslo;čip[;sada nebo kategorie]), `state`.
- `ChipApi`: chipState, chipCfgSave, chipSet, chipPairs, chipClear (čipy / průjezdy), chipImport, chipApply; entrySave volitelně `chip`. Audit chip.*.
- Administrace: Nastavení → Čipová časomíra (web/admin/chips.tsx) – seznam čipů se čtečkou (Enter → další), hromadné párování, soubor průjezdů s náhledem, poslední průjezdy, formát a pravidla; pole Čip v kartě přihlášky a detailu.
- Etapa 2: živý příjem (most k dekodéru RACE RESULT TCP 3601 / push, PIN „čipová časomíra“) se stejným `parse` a `apply`; etapa 3: rozjížďky, foto finiš, kamery.

## 2.9.79 (23. 12. 2026) – podle dojezdů i bez měření času

- Rozjížďka bez měření času nemá start → aplikace 0.19 ji nevybrala ani nezapnula předzáznam. Aplikace 0.20: v režimu podle dojezdů předzáznam pořád (znovu po otevření kamery), `camPing` bez start_id po 1 s (rozjížďka s nejnovějšími dojezdy), první dojezd nové rozjížďky spustí záznam a rozjížďku vybere; konec jako dosud. Časomíra posílá dojezdy i u rozjížděk bez měření (beze změny), kamera v časomíře se ptala na nejnovější rozjížďku už ve 2.9.78.

## 2.9.78 (23. 12. 2026) – natáčení podle dojezdů, hromadné mazání

- Požadavek: hromadné mazání; aplikaci (a kameru v časomíře) synchronizovat tak, aby nezačala X s po startu, ale zaznamenala Y s před prvním dojezdem a skončila po daném čase nebo s posledním dojezdem.
- Klepnuté dojezdy jsou v časomíře jen v konceptu do Uložit → nový signál `camFinPing` (start_id, n dojezdů, of závodníků) z `finPing` v timing/sync.ts (jen online, nejvýš 2× za s, poslední stav vždy), uložený v `DATA_DIR/cache/finping-<závod>.json` (první / poslední podle hodin serveru, 3 h); `camPing` vrací stav rozjížďky nebo nejnovější. Bez zápisu do databáze a bez rev.
- Aplikace 0.19: `LiveCam` předzáznam – fronta zakódovaných snímků od klíčového snímku (`setPre`, nejvýš 200 MB), `startRec(path, rot, fromWall)` zapíše frontu od posledního klíčového snímku před fromWall; ⏱ režimy 0 / 1 (start) / 2 (dojezdy: pre, nejdéle, konec po posledním); po startu rozjížďky předzáznam pre + 6 s, `camPing` po 1 s, konec = min(první + nejdéle, poslední + konec, když n ≥ of nebo uložený výsledek). Způsob náhledu 2 předzáznam neumí.
- Kamera v časomíře: ⚙ *Nahrávat podle dojezdů* (nejdéle, konec po posledním) – záznam s předzáznamem fronty snímků, `camPing` po 1 s.
- Hromadné mazání: aplikace 🗂 Záznamy (výběr, Odeslané, Vše, dlouhé podržení); administrace Videa z cíle – zaškrtávátka, `camDeleteMany` what=ids.

## 2.9.77 (23. 12. 2026) – vzhled aplikace pro Android

- Požadavek: tlačítka zoomu nastojato nejsou vidět; vzhled bližší webu, ať aplikace vypadá i s vypnutou kamerou. Zvolena varianta B (jedno tlačítko zoomu + posuvník) a tmavý motiv.
- `Ui` (barvy podle tokens.css, světlý / tmavý podle `uiMode`, `Ui.theme` = Theme.Material(.Light).NoActionBar, písma Barlow Condensed 600 a JetBrains Mono 500 v `assets/fonts`, OFL), `build.sh` balí `-A assets`.
- Úvod: hlavička, karty Závod / Kamera / Záznamy, primární tlačítko; Záznamy s hlavičkou. Kamera: horní lišta ve dvou řádcích (rozjížďka, ⏱, ⋮ – dialog: obnovit, náhled, Záznamy), `layoutCtl` – nastojato pruh dole, naležato sloupec 84 dp vpravo (`onConfigurationChanged`); zoom: tlačítko s hodnotou, posuvník logaritmicky 1× … max, schová se po 4 s, dvojklik 1×; stavový pruh jen s textem.

## 2.9.76 (23. 12. 2026) – pás foto finiše na výšku

- Chyba aplikace 0.15–0.16: MP4 má orientation hint, `MediaExtractor` ho předá dekodéru jako `rotation-degrees` a dekodér otočí výstup na plochu; `StripMaker` ale mapuje čáru přes matici náhledu na neotočené snímky → pás ze špatné čáry (vodorovné pruhy). Oprava: `rotation-degrees` = 0 před `configure`. Aplikace 0.17.

## 2.9.75 (23. 12. 2026) – cílová čára u otočeného videa

- Chyba: `Camera::rotate` otáčel s videem i čáru, ale čára z aplikace do 0.14 je v obrazu telefonu (snímač otočený o 90°), ne v souřadnicích souboru – po otočení videa na výšku byla čára otočená navíc.
- Model: `meta.line` v obrazu otočeném o `lrot` proti snímkům souboru, `meta.rot` = otočení souboru (tkhd, i čtené ze souboru – `fileDeg`); `Camera::view` vrací čáru otočenou o rot − lrot (`shownLine`, `rotLine`). `lineMeta` doplní staré záznamy (aplikace do 0.14: lrot 90; 0.15: lrot = otočení souboru; ostatní: lrot = rot; otočené ve 2.9.74: čára se vrátí o −rot), `lv = 2`. `rotate` mění jen rot, `extSet` ukládá čáru s lrot = rot.
- Aplikace 0.16: `camAppStrip` clip.lrot = (SENSOR_ORIENTATION + view.rot) % 360.

## 2.9.74 (23. 12. 2026) – záznamy v aplikaci, poloha videa

- Aplikace 0.15: `Records` (seznam, úklid KEEP 50 – nejdřív s videem na serveru, odeslání pásu z uloženého `<uid>.jpg` a klipu v `<uid>.json`, stav ze serveru), `RecordsActivity` (seznam, detail s VideoView – rychlost přes PlaybackParams, krok po snímku podle vt, seekTo SEEK_CLOSEST reflexí; nahrát vše s jen Wi-Fi), tlačítko 🗂 Záznamy na úvodní obrazovce.
- Poloha videa: `LiveCam.startRec(path, rot)` → `MediaMuxer.setOrientationHint((SENSOR_ORIENTATION + view.rot) % 360)`; čára klipu otočená o view.rot do souřadnic přehrávaného videa (pás dál z neotočeného obrazu – byl správně).
- Server: `camAppStatus` (uid → pás, video, přijato, spárováno), `camRotate` + `Camera::rotate` (matice v tkhd stopy videa +90°, čára v meta, šířka ↔ výška; audit `cam.rotate`); admin ↻ Otočit v přehrávači (pořadatel / PIN správy).

## 2.9.73 (23. 12. 2026) – foto finiš na celou výšku, video z aplikace

- Časomíra (`web/timing/finish.tsx`): ⛶ = `.ff-full` (fixed přes celé okno, výška pásu podle ResizeObserver), ↻ = `.ff-rot` (rotate 90°, souřadnice klepnutí z osy Y). Administrace (`web/admin/videos.tsx` Strip): ⛶ = `.pf-full`, ← → / Shift, Esc.
- Server: `camAppVideo` (race_id, uid, size, mime video/mp4, vt) ohlásí video k záznamu z aplikace (reason app); `Camera::chunk` přijímá části i u hotového záznamu app bez souboru; stejné ohlášení naváže. vt se uloží jen při počtu rovném sloupcům pásu. Audit `cam.app_video`.
- Aplikace 0.14: `VideoUp` (ohlášení + části 1 MB, navázání), `<uid>.json` u každého záznamu (vt, čas, rozjížďka, odesláno, video), tlačítko ⬆ Nahrát video v CamActivity, dotaz na mobilních datech (ACCESS_NETWORK_STATE), prune maže i .json.

## 2.9.72 (23. 12. 2026) – vlajka i u domácího státu, výběr v tmavé časomíře

- Časomíra: vybrané přepínače (disciplíny, záložky Start/Cíl/Výsledky, režimy, 123/Abc, čipy) mají `background: var(--ink); color: var(--bg)` místo napevno černé – v tmavém motivu se obrátí na bílou, ve světlém beze změny.
- Výsledky (admin i veřejný web), medailisté, seriály, ranking, výsledky mimo aplikaci a kalendář (admin i veřejný) zobrazují vlajku u každého státu; podmínka `nat !== homeNat` odstraněna. Závodník bez státu má účinný stát výchozí (2.9.71), takže vlajku dostane také.

## 2.9.71 (23. 12. 2026) – výchozí státní příslušnost

- `orgSave` má `nat` (null = beze změny, '' = CZE), ukládá do `Config fed.nat` (dřív jen z převodu 0.21, bez UI); `Org::public()` vrací `nat`, je v boot datech stránek, `status`, `publicRace.org` a `regInfo`.
- Účinný stát `person.nation ?: People::nat()`: `Results::people` (výsledky, redukované pořadí, veřejný web, export), `PayApi` (e-mail v angličtině), noví závodníci (účet, klub), `Clubs::ensure`; uložený prázdný stát zůstává prázdný.
- Frontend: `web/shared/home.ts` (`homeNat`, `natOf`) místo napevno `CZE` – vlajky, výchozí stát formulářů, € pro cizince v přihlášce.

## 2.9.70 (23. 12. 2026) – zarovnání čísla v kartě rozjížďky

- Veřejný web: `.who.wst` zarovnává číslo, jméno a klub svisle na střed (dřív číslo nahoře), stejně jako pořadí v řádku.

## 2.9.69 (23. 12. 2026) – potvrzení a foto finiš v telefonu, odhlášení v časomíře

- Časomíra: oranžové `#th-waitbar` „⚠ K potvrzení: N“ na všech telefonech (mimo pohled Kamera), seznam s důvodem a poznámkou, skok na rozjížďku
  (pohled heats/para, disciplína, jízda). Pruh `#th-cfban` u čekající rozjížďky. Potvrzení = událost `confirm` z telefonu; jen účet nebo PIN
  správy (pravidlo beze změny, server odmítá `res.confirm_pin`), PIN časomíry tlačítko nemá.
- `web/timing/finish.tsx`: pás foto finiše (`camStart` + `camGet`, PIN smí číst), kurzor, přiblížení, průjezdy (`events`) a klepnutí (`taps`),
  video až na vyžádání (`video.php`), synchronizace kurzoru s videem (vt / frames). Jen prohlížení.
- Přihlášení časomíry PIN / Účet (`login`), v nabídce kdo je přihlášen a Odhlásit (`logout`, upozornění na neodeslané zápisy).

## 2.9.68 (23. 12. 2026) – potvrzování jen na žádost, tři podoby karet rozjížděk

- Časomíra v telefonu: **Uložit** (výsledek platí hned) a **⚠ K potvrzení** s důvodem (těsný dojezd / protest / jiné) a poznámkou;
  událost `result` nese `data.hold` a `data.note` (max 200 znaků). Long distance z telefonu platí hned.
- Server: `Confirm::strict()` = `settings.results.confirm_all` (výchozí vypnuto). Bez něj se výsledek z telefonu bez `hold` a `hcancel`
  potvrzují samy; `Confirm::holds()` vrací důvod a poznámku. `heatsState` vrací `hold`, `hold_note`; `raceOverview.wait` = počet čekajících.
  Veřejně `starts[].hold` a `prov` (neoficiální pořadí), poznámka nikdy.
- Administrace: karta čekající rozjížďky s oranžovým rámečkem, důvodem a **✓ Potvrdit** (událost `confirm` z administrace), lišta
  `#hz-waitbar`, počet u Výsledků, důvod v Zápisu výsledků. Nastavení přejmenováno na „Všechny výsledky z časomíry vždy potvrzovat“.
- Veřejný web: dráhy „D1“ čárkovaně, neoficiální „1?“ oranžově, pořadí „1.–3.“ medailově; popisky Startovní dráhy / Neoficiální dojezd /
  Pořadí v cíli.
- Bezpečnost (schváleno uživatelem): výsledek z PINu časomíry bez „K potvrzení“ platí hned; potvrzovat smí dál jen pořadatel nebo PIN pro správu.

## 2.9.67 (23. 12. 2026) – živé rozjížďky v administraci, zapamatovaný pohled

Zadání: „V administraci závodu v jeho průběhu, pokud se dívám na rozjížďky a někdo je zadává na telefonu, chci vidět aktualizovaná data a chci, abys sis pamatoval poslední pohled, jestli byl po kategoriích nebo podle harmonogramu. Návrhy“ → zvolena doporučená varianta (živá aktualizace, pamatování pohledu, Sledovat aktuální).

- web/admin/live.tsx: useLive – každé 2,5 s timingPoll (revize závodu), při změně načíst znovu; karta na pozadí neposílá; s otevřeným oknem (a v Zápisu při fokusu v poli) změna čeká; LiveBadge; markFinished/flashStarts – zvýraznění nově dojetých rozjížděk na 4 s.
- Sprint/Technical (HeatsTab), Harmonogram (ScheduleTab), Výsledky → Zápis (EntryBoard, dřív 20 s).
- Souběžný zápis: při čekající změně se načte nový stav a otevřené okno výsledků rozjížďky ukáže varování, pokud se jeho rozjížďka změnila.
- Pohled: localStorage sup2-hz-view-S/T + adresa …/sprint/harmonogram | kategorie (adresa má přednost); 📍 Sledovat aktuální (sup2-hz-follow).
- Databáze se nemění.

## 2.9.66 (23. 12. 2026) – detail závodníka v Registraci

Zadání: „V registraci přidej detail závodníka vpravo jako ve staré verzi“

- Jako 0.21 (race.js showDetail): na okně od 1100 px klepnutí na řádek otevře panel vpravo (sticky), tabulka skryje podkategorii, ročník, stát a startovné.
- Panel: číslo v barvě sady, jméno, klub · kategorie · podkategorie, štítky (stav, platba, zdroj, člen), upozornění na neplatné číslo, ročník s věkem, disciplíny, stát, stálé číslo, startovné (VS, úhrada, datum), e-mail, telefon, souhlasy, přihlášen (#pořadí), tým, poznámka.
- Akce: Upravit, Zaplaceno / Zrušit platbu, QR platba, Potvrzení (A4), Odhlásit / Obnovit; správce bez přiřazení jen čte.
- Dvojklik (na řádek z prvního klepnutí) nebo Enter = karta, šipky přepínají závodníka v panelu, Esc zavře; na úzkém okně klepnutí = karta jako dosud.
- Databáze se nemění.

## 2.9.65 (23. 12. 2026) – stálá startovní čísla, vlastní čísla

Zadání: „Ještě nám u závodníků chybí stálá startovní čísla a možnost v nastavení závodu vybrat, zda použiji čísla federace s vyhrazenými stálými čísly nebo vlastní. Pokud vlastní, tak dát možnost stanovit, která kategorie / pohlaví začíná kterým číslem, pro jejich automatické přiřazování a eventuální kontrolu, zda má závodník platné číslo. Pamatovat na to, že u základní sady čísel se čísla opakují jako dosud.“

- Osoba: perm_kids, perm_open, perm_sport (jako 0.21; Sport i pro ParaSup), jedinečnost v rámci druhu (Děti a Open podle pohlaví), hledání podle stálého čísla, sloupec v seznamu, v nabídce osob v Registraci.
- Závod: settings.bibs = { mode: fed | own, ranges: { sada: { from, to } } }; Nastavení → Startovní čísla (tabulka sad: přihlášeno, nejvyšší číslo, rezervovaná stálá čísla / od–do, neplatná).
- fed: sady od 1 (čísla se opakují), nová přihláška bez čísla dostane stálé číslo, Přidělit čísla dá majitelům stálá a ostatním nejnižší volná mimo rezervovaná, cizí stálé číslo nejde uložit; přihláška *Jiné číslo pro tento závod* (entries.perm_off).
- own: stálá čísla se nepoužijí, Přidělit čísla od začátku rozsahu sady, při vyčerpání hlášení; sada bez rozsahu od 1.
- Kontrola (bib_warn): mimo rozsah, cizí stálé číslo, majitel s jiným číslem – ⚠ v Registraci s dlaždicí-filtrem, v kartě přihlášky, v Připravenosti; neblokuje uložení.
- Převod z 0.21: stálá čísla osob, perm_off přihlášek, perm_mode off → vlastní čísla; doplnění do převedených dat tlačítkem Doplnit účty a trenéry.
- Nový soubor app/src/Domain/Bibs.php, web/admin/bibs.tsx, migrace 017_stala_cisla.php. Databáze se mění.

## 2.9.64 (23. 12. 2026) – registrace klávesnicí

Zadání: „Je možnost v registraci nahradit pohled na závodníky tabulkou, kde se dá pohybovat klávesami?“ – zvolena varianta *Pohyb a otevření* (bez úprav v buňkách).

- Tabulka přihlášek: ↑ ↓, PageUp/PageDown, Home/End posouvají zvýrazněný řádek (s posunem do viditelné části), Enter otevře kartu, mezerník zaškrtne, / hledání, ↓/Enter z hledání do tabulky, Esc zruší zvýraznění; nápověda pod tabulkou (na dotykových zařízeních skrytá).
- Klávesy se neberou při psaní do polí ani při otevřené kartě; správce bez přiřazení (jen ke čtení) se jen pohybuje.
- Oprava: Esc hned po otevření okna (veřejný web, karty administrace) se neztratí – posluchač se připojuje hned po vykreslení.
- Databáze se nemění.

## 2.9.63 (23. 12. 2026) – propojení se závodníkem z databáze, hlavička profilu

Zadání: „Změň logiku přidávání nového závodníka v registraci podle staré verze. Myšleno linkování se závodníky z databáze. Zvláštní políčko a po výběru zbytek jen ke čtení a možnost link zrušit.“ a „Ve veřejném profilu závodníka změň hlavičku podle staré verze (větší obrázek, ...)“

- Nová přihláška: políčko *Najít v databázi závodníků* (personSearch s race_id vrací i *už přihlášen* a poslední závod), klávesy šipky/Enter/Esc, poslední řádek *Nikdo z nich – zadat nového*.
- Po výběru: jméno, příjmení, ročník jen ke čtení, pohlaví zamčené, zelený pruh s *Zrušit výběr*; kategorie z posledního závodu, když sedí věk.
- Už přihlášený: kliknutí otevře jeho přihlášku místo duplicity.
- Veřejný profil: pás přes celou šířku v barvě webu, čtvercová fotka 220 px (mobil 132), jméno 46 px, řádky klub · stát · kategorie a sezóna, statistiky v mřížce 2 × 2. Soukromí beze změny.
- Databáze se nemění.

## 2.9.62 (23. 12. 2026) – rok závodu, automatická kategorie

Zadání: „Závod musí mít nastaven rok závodu jako ve staré verzi pro nastavení kategorií. Při zadávání nového závodníka v registraci závodu automaticky přiděl kategorii s možností ji ručně změnit.“

- `Races::year($race)`: `settings.year` (2000–2100), jinak rok `date_from` – použito ve všech výpočtech věku (RegApi, EntryToolsApi, ClubEntries, Results, Relay, Fees). Rok z převodu 0.21 (`settings.year`) se použije sám.
- `raceCreate` / `raceUpdate`: `year` (int | null); shodný s rokem začátku se neukládá (sleduje datum); změna v záznamu změn.
- Formulář závodu: pole „Rok závodu (pro věk)“ – sleduje datum začátku, dokud ho pořadatel nezmění. Frontend `raceYear()` (Registrace, startovní listiny).
- Karta přihlášky (nová): kategorie podle pohlaví a ročníku (≤ 15 let v roce závodu Děti, jinak Open, bez para a prone), dokud ji pořadatel nezmění; výběr osoby z registru nebo „Nová osoba“ automatiku obnoví.
- Testy: PHP „Rok závodu pro věk…“, e2e `b-prevod` (automatická a ruční kategorie).

## 2.9.61 (23. 12. 2026) – seznam závodů od nejnovějších

Zadání: „Na veřejném webu v seznamu závodů je řaď od nejnovějších k nejstarším.“

- `web/web/fed.tsx` kalendář: seznam ve všech pohledech (Nadcházející / Proběhlé / Vše) sestupně podle data začátku; `li.raceitem[data-date]`. e2e `i-federace` kontroluje pořadí.

## 2.9.60 (23. 12. 2026) – Přehled jen pro správce

Zadání: „Záložka přehled v administraci federace pro pořadatele asi nedává smysl zobrazovat. Nebo tam teoreticky něco uvidí?“

- Pořadateli (a rozhodčímu) Přehled ukazoval jen seznam jeho závodů – totéž co Závody (fedHome je jen pro správce). `fedItems`: `home` jen správce a trenér (trenér má v Přehledu svůj účet); úvodní adresa pořadatele zvýrazní Závody.
- e2e `j-rozhrani`: pořadatel – v liště jen Závody, bez tlačítka Nový závod.

## 2.9.59 (23. 12. 2026) – průvodce: para závod, štafeta, soutěž klubů

Zadání: „V průvodci nastavením závodu v záložce závod je třeba mít i nastavení, jestli jde o Para závod, jestli se pojede štafeta a zda bude soutěž klubů. Jen zaškrtnout.“

- `RaceForm` s `wizard`: karta „Další součásti závodu“ (`#race-extras`) – `x_para` (jen se kategorií ParaSup; `paraCfgSave` mode race / cat, ostatní hodnoty beze změny), `x_relay` (disciplína R; čip R se v průvodci neukazuje), `x_cup` (`cupCfgSave` on, ostatní pravidla beze změny). Uloží se spolu s údaji závodu. API beze změny.
- e2e `b-prevod` (průvodce): zaškrtnutí → v liště závodu Štafeta, Soutěž klubů a Para.

## 2.9.58 (23. 12. 2026) – práva zakládání a mazání závodů jako 0.21

Zadání: „Vrať pravidla pro vytváření a mazání závodů ze staré verze.“

- `raceCreate` a `raceDelete`: auth `admin` (dřív `roles:admin,organizer` a `race`); zrušeno automatické přiřazení zakládajícího pořadatele.
- Administrace: *Nový závod* jen správce; *Smazat závod…* jen správce – v Nastavení → Závod, u závodu, kde správce není pořadatelem, v Nastavení pod Pořadateli.
- PHP test `zavody` (pořadatel nezaloží ani nesmaže, správce smaže i cizí závod).

## 2.9.57 (23. 12. 2026) – smazání závodu jako 0.21

Zadání: „Mazání závodu předělej podle staré verze – jen tlačítko a potvrzení s nutností zapsat název závodu v dialogu.“

- `web/admin/race.tsx` RaceDeleteCard: místo karty s polem tlačítko *Smazat závod…* (`#race-del`) → Sheet `#race-delete` s textem, polem `confirm_name`, *Zpět* a *Smazat natrvalo* (`#race-del-go`, aktivní až po shodě názvu); bez druhého potvrzení. API beze změny.
- Otevřené otázky pro zadavatele: kdo smí závod mazat a zakládat (v 0.21 obojí jen správce), instalace pro jeden závod.

## 2.9.56 (23. 12. 2026) – výchozí zásady GDPR jako 0.21

Zadání: „K nastavení závodu převezmi výchozí zásady zpracování osobních údajů ze staré verze.“

- `app/templates/zasady-gdpr.md` (beze změny z 0.21), `Domain\PrivacyPolicy` (template, fill, placeholders – jako 0.21 Race\Privacy).
- `racePrivacyFill` (auth race): šablona (prázdný text) nebo text s doplněnými místy z údajů správce → `{ text, missing }`.
- `raceRegSave`: `gdpr` navíc `ico`, `addr`, `phone`, `reg`; místa [***…***] se při uložení doplní z údajů správce; se zbylými místy a zapnutými online přihláškami chyba `privacy.placeholders` (pole `privacy_text`).
- Nastavení → Přihlášky a startovné (i průvodce): nová pole správce, větší pole zásad, předvyplnění šablonou (bez zásad, přihlášky vypnuté), Vložit výchozí zásady (s potvrzením), Doplnit údaje správce do textu, výpis chybějících míst.
- Veřejná přihláška: řádky `#` v zásadách jako nadpisy.
- Testy: PHP „Výchozí zásady…“, e2e `c-prihlasovani` (vložení a doplnění), `b-prevod` (průvodce se sídlem správce).

## 2.9.55 (23. 12. 2026) – sbalené přihlášky klubu, čtvercové fotky

Zadání: „V záložce můj klub závody kde už mám závodníky přihlášené nech jejich seznam sbalený. Čtvercové profilové obrázky napříč veřejným webem.“

- `web/web/club.tsx` RaceCard: seznam přihlášek v `<details class="club-list">` (výchozí sbalený, tabulka se vykreslí až po rozbalení); po přidání ze seznamu / ze souboru se rozbalí sám. Platí pro Můj klub i `klub.php`.
- `web/web/web.css`, `web/shared/tokens.css`: `.pf-photo`, `.pf-item .av`, `.acc-av`, `.ac-photo`, `.pc-cv` bez zaoblení.
- `web/admin/race.tsx`: automatické otevření průvodce reaguje i na změnu `fed_view` (po „Stát se pořadatelem“) – dřív se přesměrování spustilo nahodile později (nestabilní e2e `b-prevod`).
- e2e `k-ucty` (sbalený seznam po načtení), `b-prevod` (čeká na průvodce).

## 2.9.54 (23. 12. 2026) – účet závodníka jako 0.21

Zadání: „Stránka závodníka na veřejném webu když je přihlášen předělat podle staré verze.“

- `web/web/account.tsx`: přihlášená část přestavěná podle `ucet.php` 0.21 – pás `.ac-hero` (fotka / iniciály, jméno, klub, stát, „Člen ČFSAS · č.“ – jen vlastní účet), *Veřejný profil ↗*, záložky `#ac-tabs` (hash `#/ranking`, `#/klub`, `#/udaje`, `#/upozorneni`, `#/zabezpeceni`).
- Moje závody: řádky `.ac-entry` (datum v rámečku, závod, místo · disciplíny · číslo, platba, změny do), Zaplatit – QR v okně, Upravit disciplíny v okně, Odhlásit se s potvrzením; Otevřené přihlášky; Proběhlé závody.
- Moje údaje: Kontakty a klub, Fotka do profilu, Souhlasy, Osobní údaje se žádostí o opravu. Zabezpečení: heslo, Zařízení, Moje data, Zrušení účtu.
- API ani databáze beze změny. e2e `k-ucty` podle záložek; `e-rozjizdky` – start vlny těsně po půlnoci nespadne do včerejška.

## 2.9.53 (22. 12. 2026) – eura, dny disciplín, průvodce, zastavení času

Zadání: „Chybí startovné v Eurech. Při prvním spuštění stránky závodu, pusť průvodce. V průvodci se nejdřív musí nastavit, který den se jede která disciplína, než se vyplňuje startovné. Ideálně na stránce Závod pod seznamem disciplín, které se pojedou, místo stránky Přihlášky.“ a „Po ukončení závodu (long, para long, štafeta), zastavit čas.“

- `Fees::validate` přijímá `eur` (on, ceník, member, onsite, IBAN, BIC); `Fees::eurOn / curOf / canPay`. `raceRegSave.fees.eur` nepovinné.
- Veřejná přihláška: `regInfo.eur / online_pay_eur`, `regQuote.currency`, `regSubmit.entry.currency` (i `racerEnter`); € jen při zapnuté druhé měně. Formulář: volba měny, výchozí € pro národnost mimo CZE a anglickou verzi bez národnosti (dokud ji závodník nezmění).
- Administrace: druhý ceník v Nastavení → Přihlášky a startovné (Předvyplnit z Kč, kurz 25), měna v kartě přihlášky (`entrySave.currency`), hromadné úpravě (`entriesEdit.set.currency`), hromadné přihlášce klubu (`clubCreate.currency`); trenér / odkaz klubu (`racerClubEnter / clubLinkEnter.currency`). Součty po měnách (`moneySum`).
- `disc_days` v `raceCreate / raceUpdate` (den nejvýš podle termínu, bez štafety); v RaceForm pod disciplínami; z Přihlášek odebráno (`raceRegSave.disc_days` nepovinné – bez něj se dny nemění).
- `raceCreate.wizard` (formulář administrace) → `settings.wizard.seen = false`; stránka závodu pořadatele (ne pohled federace) při prvním vstupu přesměruje na průvodce a zavolá `raceWizardSeen`.
- Mobilní časomíra – záložka Start: čas vlny i velké stopky stojí po ukončení (nebo když z vlny nikdo není na trati), ukazují poslední dojezd – stejně jako administrace, web a tabule.

## 2.9.52 (22. 12. 2026) – vzhled editovacích prvků

Zadání: „Na některých místech jsou editovací prvky bez stylingu aplikace a někde je layout rozhozený.“

- Výchozí styl pro všechna `input`/`select`/`textarea` bez vlastní třídy (`:where(...)`, nulová specifičnost – vlastní třídy mají přednost): rámeček, pozadí, barva, focus jako `.field`; číselná pole bez systémových šipek; zakázaná pole ztlumená.
- Schéma kol: výběry Formát/Styl/Kol před fin. se roztáhnou na celý text, pole stejné výšky.
- Smazat závod: tlačítko zarovnané dole s polem a stejně vysoké.

## 2.9.51 (22. 12. 2026) – potvrzení, pořadatelé, smazání závodu

Zadání: „V aplikaci jsou teď dva druhy potvrzovacích dialogů… Sjednoť je na vlastní.“ „V administraci chybí možnost smazat závod.“ „Při vytváření závodu přiřadit pořadatele. Výchozí je bez pořadatele.“

- web/shared/ui: `ask(msg, {danger, ok, title})` → Promise<boolean> a `notice(msg)`; okno #ask (#ask-ok, #ask-no), Esc / mimo = Zrušit, nad otevřeným oknem. Všechna `confirm()` / `alert()` nahrazena.
- raceCreate: `users` (pořadatelé); administrace posílá výběr (výchozí prázdný), bez `users` zakladatel (API). Pořadatel-zakladatel zůstává vždy. Upozornění přiřazeným. Po založení bez sebe → Nastavení (pohled federace).
- raceDelete: auth race, jen uživatel (ne PIN; MANAGE_DENY), opsaný název, záloha pred-smazanim, smaže results/sessions/series_results a závod (CASCADE), videa ze složky, přepočet seriálů, audit race.delete. UI: Nastavení → Závod → Smazat závod.

## 2.9.50 (22. 12. 2026) – časomíra v Přehledu

Zadání: „Odeber piny závodu z long distance záložky. Otevření mobilní časomíry přesuň z long distance do přehledu.“

- ld.tsx: bez PinsCard a karty #ld-link.
- race.tsx Overview: karta #ov-timing (Mobilní časomíra, Otevřít časomíru, odkaz PINy → Nastavení → PINy).

## 2.9.49 (22. 12. 2026) – oprava migrace

Hlášení: „chyba při nasazování 2.9.47 – heatsState: PDOException: duplicate column name: kind @ 016_piny.php:10“.

- Příčina: Db::migrate četl seznam provedených migrací před zámkem; dva souběžné požadavky (telefony časomíry) spustily stejnou migraci a druhý narazil na existující sloupec.
- Db::migrate po BEGIN IMMEDIATE znovu ověří tabulku migrations a provedenou migraci přeskočí.
- 016_piny přidává sloupce jen, když chybí (PRAGMA table_info).

## 2.9.48 (22. 12. 2026) – para jízdy samostatně

Zadání: „V para závodu se para rozjížďky nemají míchat mezi ostatní rozjížďky, ale jsou samostatně jen v para záložce s vlastním číslováním.“

- Harmonogram (Schedule::build) vynechává skupiny para_run – para jízdy nemají plánovaný čas a neposouvají ostatní rozjížďky.
- HeatsApi::states: start má `para`; para jízdy číslované zvlášť 1, 2, 3… (kolo, jízda), řazené za ostatní.
- Administrace Sprint/Technical: para skupina ani para jízdy se neukazují, odkaz „Para →“; Zápis výsledků P1, P2…
- Veřejný web, tabule, „na řadě“, upozornění: para jízdy mimo frontu; veřejný pohled Podle harmonogramu má oddíl ♿ Para. Časomíra: pohled Para (už dříve), označení P.

## 2.9.47 (22. 12. 2026) – profilové fotky

Požadavek: „Na veřejném webu i v seznamech závodníků po vyhledávání na záložce Závodníci zobrazovat profilový obrázek závodníka.
U nahrávání profilového obrázku přidat zoomování jako ve staré verzi“

- `Profiles::search` vrací `photo` (náhled `foto.php?id=…&s=1`, jen consent_photo i consent_publish; id osoby ven nejde), `web/web/profile.tsx` seznam s fotkou
- `web/shared/photocrop.tsx` (`PhotoCropSheet`, `readPhoto`) – port 0.21 SupPhoto: čtvercový výřez, posun tažením, přiblížení 1–4×, JPEG ≤ 800 px; použito v účtu závodníka
- testy: `profily` (PHP), `k-ucty` (e2e, fixtures/foto.png)

## 2.9.46 (22. 12. 2026) – PINy jako ve staré verzi

Požadavek: „Správa PINů – Mít možnost zadat vlastní pin 4 až 6 číslic, bez kontroly složitosti. Možnost pro pořadatele pin zobrazit.
PIN i pro správu závodu, jako ve staré verzi“

- migrace `016_piny.php`: `pins.kind` (timing | manage), `pins.pin_enc` (sodium secretbox, klíč z tajemství instalace – `Auth::sealPin / openPin`);
  přihlášení dál přes `password_verify(pin_hash)`
- `pinCreate` kind + pin (^\d{4,6}$, jedinečný u závodu), `pinShow` (audit pin.show), `pinsList` kind / can_show / mine, `pinRaces` / `loginPin` manage
- PIN správy (`Auth::managePin`, `Auth::canRace`): Kernel povolí funkce `auth race` svého závodu + personSearch, clubsList, auditList (jen svůj závod);
  zakázáno raceMessageSend; PINy jen časomíry (vytvořit / zobrazit / smazat), platnost nejvýš do konce vlastního PINu; potvrzení výsledků
  (Confirm::admin – zařízení admin a PIN správy), mazání videí
- administrace: přihlášení „PIN závodu“ (`#pin/<slug>`), PIN relace jen na stránce svého závodu (bez zvonečku, seznamu závodů, Můj účet),
  `web/admin/pins.tsx` (Nastavení → PINy, Long distance)
- testy: `piny` (PHP), `d-casomira` (e2e)

## 2.9.45 (22. 12. 2026) – průběžné výsledky na tabuli, přihláška v záložce

Požadavky: „Na tabuli typu Výsledky zobrazovat i průběžné výsledky“; „Na veřejném webu závodu – Přihlásit se nechej jako ostatní záložky v rámci
webu závodu a ne samostatně“

- tabule (`web/board/main.tsx`): řádky s průběžným umístěním `pos` (rank je do dojetí skupiny null), umístění `rank ?? pos`, medaile jen u konečných
- `web/reg/form.tsx` – `RegForm({ slug, embedded })` vyčleněný z `web/reg/main.tsx` (ten jen samostatná stránka prihlaska.php)
- web závodu: záložka `reg` (když jsou přihlášky otevřené), popis závodu nad ní, bez hledání; Toaster
- odkazy `zavod.php?z=…&tab=reg`: kalendář, účet závodníka, upozornění „přihlášky jsou otevřené“, odkaz v nastavení přihlášek
- e2e: `h-verejny-web` tabule průběžně, `c-prihlasovani` přihláška v záložce + stará adresa

## 2.9.44 (22. 12. 2026) – přihlášení s odkazem na profil

Požadavek: „na veřejném webu závodu v registraci napoj jména závodníků na jejich profil jako na ostatních záložkách“

- `web/web/main.tsx` Entries: jméno s `prof` jako odkaz `a.plink` (bez souhlasu odkaz není – `prof` chybí)
- e2e `h-verejny-web` profil: proklik z Přihlášených

## 2.9.43 (22. 12. 2026) – ikona veřejného webu

Požadavek: „všechny stránky veřejného webu by měli mít stejnou ikonu“

- `Page::render` přidá stránkám bez vlastní ikony společnou sadu (`Page::icons()`: admin-32, admin-192, apple-touch admin-apple-180);
  administrace a časomíra si nechávají svou
- `aplikace.php` stejné odkazy, nový `public/favicon.ico` (16/32/48 z ikony administrace)
- test `zz_web_slozky` 2.9.43

## 2.9.42 (22. 12. 2026) – rozjížďka čekající na potvrzení

Požadavek: „Pokud má sprint nebo technical nastavené měření času a rozjížďka se odstartuje a všem se zapíší časy, je v administraci označena jako
dojetá (zapsáno). Na veřejném webu zůstává jako na vodě.“

Příčina: výsledky z mobilní časomíry se veřejně ukazují až po potvrzení (2.8.17); start potvrzení nepotřebuje, takže rozjížďka veřejně visela „na vodě“.

- veřejná data rozjížďky mají `wait` = v časomíře dojetá, výsledek čeká na potvrzení (bez výsledků); částečně dojetá zůstává „Na vodě“
- veřejný web a tabule: „Dojeto – čeká na potvrzení“, rozjížďka se nepočítá jako na vodě ani na řadě
- administrace → Rozjížďky: u dojeté rozjížďky čekající na potvrzení „⚠ potvrdit“ místo ✓
- test `potvrzeni` 2.9.42

## 2.9.41 (22. 12. 2026) – seriál na veřejném webu jako v administraci

- Zadání: „Na veřejném webu – Seriály stejné filtrování jako v administraci.“
- `Tables` (web/web/fed.tsx): skupina a Celkově / disciplína beze změny, pod tím `#ser-cls` – tlačítka kategorií (i podkategorie `subs`
  z publicSeries, kurzívou `.chip.segsub`, s počtem řádků), jedna tabulka `#ser-table`; prázdná kategorie „Zatím nikdo.“
- e2e: veřejná záložka Seriály – jedna tabulka s vítězem.

## 2.9.40 (22. 12. 2026) – oprava hlavičky veřejného webu

- Chyba: „Na veřejném webu je grafika za názvem organizace oseknutá.“ Příčina: `.porg i` má záporné prostrkání (−0,12 em), takže druhá
  závorka „))“ přesahuje okraj prvku a `.porg` s `overflow: hidden` (kvůli zkrácení dlouhého názvu) ji ořízne. Oprava: `padding-right: .2em`
  a `flex: none` (značka se nezmenší ani při dlouhém názvu).

## 2.9.39 (22. 12. 2026) – seriál v administraci: jedna tabulka a přepínač kategorií

- Zadání: „V administraci / Seriály nech jen jeden list a přidej filtr kategorie Dívky, Chlapci, … jako v rankingu, ale i s podkategoriemi.
  Výběr celkově / long… nechej.“
- `SeriesTables` (web/admin/fed.tsx): skupina (SUP / Prone…) a Celkově / disciplína beze změny; pod tím `#ser-cls` – Seg se všemi tabulkami
  dané volby (kategorie i podkategorie, podkategorie kurzívou `.segsub`, počet řádků) a jen jedna tabulka `#ser-table` (výchozí první
  neprázdná; vybraná kategorie zůstane i při změně disciplíny, pokud v ní je). Prázdná kategorie: „Zatím nikdo.“

## 2.9.38 (22. 12. 2026) – aplikace pro Android 0.13: upozornění na pomalé snímání

- Test 0.12 LG G8 přes MediaRecorder: 720p240 → 60,6 snímků/s, 720p120 → 30,2 – stejně jako vlastní kodér, 15 dávek/s. Závěr: LG aplikacím
  plné zpomalené snímání nedovolí (vlastní kodér s náhledem i bez, session parametry, ImageReader – odmítnut, MediaRecorder). Pro LG zůstává
  zpomalené video z Fotoaparátu nahrané v administraci (2.9.24).
- Zadání: „Doplň“ upozornění. 0.13: po natočení, když průměrné snímky/s < 60 % slíbených → „⚠ Telefon snímá jen … snímků/s (místo …) – pro
  foto finiš použijte zpomalené video z Fotoaparátu…“ v popisu pásu a jako oznámení (pás se i tak odešle). Naměřené snímky/s se pamatují
  k volbě kamery (`ff_meas_<volba>`, i z testu telefonu s kodérem / MediaRecorderem) a ukážou se na úvodní obrazovce pod volbou kamery
  (zeleně ✓ / červeně ⚠).

## 2.9.37 (22. 12. 2026) – aplikace pro Android 0.12: test přes MediaRecorder

- Test 0.11 LG G8: session parametry přijaté (`control.aeTargetFpsRange`), přesto 15 dávek/s (720p120 → 30 snímků/s, 720p240 → 60).
  Přímé čtení (ImageReader YUV) zpomalené snímání odmítne: „Surface format(35) is not for preview or hardware video encoding“ – povolený je jen
  formát PRIVATE (z Javy nečitelný bez NDK).
- 0.12 (jen test telefonu): volba „Záznam přes MediaRecorder“ – `MediaRecorder` (SURFACE, MPEG_4, H.264, snímky/s = zpomalení, velikost,
  datový tok) jako záznamový výstup místo vlastního kodéru; po zkoušce časy vzorků ze souboru (MediaExtractor), velikost a pás ze středové čáry
  (StripMaker). Když LG takto dá 120 / 240 snímků/s, foto finiš pro něj přejde na MediaRecorder.

## 2.9.36 (22. 12. 2026) – aplikace pro Android 0.11: session parametry

- Test 0.10 LG G8, „bez náhledu – jen kodér“: 720p120 – kodér 136 snímků za 4,5 s (30,7/s), uvnitř dávky po 4,17 ms, dávky po ~66–125 ms;
  výsledky 15/s; 720p240 – 276 snímků (60,6/s), dávka 4, 15 dávek/s. Kodér i bez náhledu dostává jen ~15 dávek/s místo 30–60 → kamera
  snímá zpomaleně, ale požadavky zpracovává pomalu. Domněnka: HAL bez session parametrů nastaví snímání na výchozí rozsah snímků/s
  (createConstrainedHighSpeedCaptureSession je nepředá).
- 0.11: `HsSession.create` – Android 9+ reflexí `SessionConfiguration(SESSION_HIGH_SPEED, OutputConfiguration…)` +
  `setSessionParameters(CONTROL_AE_TARGET_FPS_RANGE)` → `CameraDevice.createCaptureSession`; jinak stará cesta. Použito v `LiveCam`
  i v testu (výpis „se session parametry“ a seznam session klíčů kamery). Kodér `priority = 0` (reálný čas).

## 2.9.35 (22. 12. 2026) – aplikace pro Android 0.10: náhled jen před natáčením

- Chyba: LG G8 se zasekne i s náhledem přes TextureView (celá aplikace). Domněnka: grafika telefonu se zasekne na snímcích zpomaleného
  snímání v náhledu (OpenGL vlastní i systémový) – kamera pak čeká a stojí i kodér.
- `LiveCam.mode`: 0 OpenGL, 1 TextureView, 2 = běžné snímání (`createCaptureSession`, TEMPLATE_PREVIEW) jen do TextureView pro zamíření;
  ⏺ → zpomalené snímání jen do kodéru (`highSpeed(null)`, bez náhledu), MP4 se založí s prvním snímkem (výstupní formát až pak), požadavek
  na klíčový snímek; ⏹ → zpět běžný náhled. Matice náhledu z běžného náhledu (stejné otočení snímače). Zoom i v běžném náhledu.
- `CamActivity`: `ff_mode` (staré `ff_tv` → 1), 👁 = další způsob; před spuštěním `ff_probe` (commit), smaže se po 5 snímcích náhledu – když
  se aplikace zasekne a zavře se, příště se rovnou zkusí další způsob. Automatické přepnutí nejvýš 2× za otevření.
- Test telefonu: „Bez náhledu – jen kodér“ (zpomalené snímání jen do kodéru).

## 2.9.34 (22. 12. 2026) – aplikace pro Android 0.9: zoom, automatické natáčení, značky průjezdů

- Zadání: „Dále přidej zoom jako v časomíře, automatické spuštění a značky průjezdů.“
- Zoom: `LiveCam.setZoom` – výřez snímače `SCALER_CROP_REGION` (v zpomaleném snímání povolený) do `SCALER_AVAILABLE_MAX_DIGITAL_ZOOM`
  (nejvýš 8×), nový opakovaný požadavek; tlačítka 1 / 1,5 / 2 / 3 / 4 / 6 / 8× podle možností a dva prsty (`LineView.pinch`,
  ScaleGestureDetector – dva prsty čáru nehýbou); zapamatuje se (`ff_zoom`); při natáčení a skládání zamčeno.
- Automatika (⏱, `ff_auto`, `ff_delay` výchozí 40 s, `ff_dur` výchozí 25 s, nejvýš 19000 / snímky/s ≤ 60 s): každé 2 s `timingPoll` (rev),
  při změně `camHeats` – nově vrací `at` (start rozjížďky, ms serveru). Nejnovější odstartovaná nedokončená rozjížďka (≤ 15 min) se vybere,
  odpočet do start + zpoždění, natáčení start + zpoždění … + délka (čas serveru = hodiny telefonu + posun). Každá rozjížďka jen jednou
  (i po ručním ⏺). Ruční ⏺ / ⏹ dál funguje.
- Průjezdy: `Crossings.find` = přepis `stripCrossings` (medián řádků, popředí, souvislé oblasti, sloučení částí; první sloupec = čas) →
  `events` (ms serveru) do `camAppStrip`; server je uloží (mimo záznam ±1 s zahodí), `trig_at` = první. Administrace: u pásu z aplikace bere
  ⚡ Automaticky průjezdy z telefonu; bez značek se doplní samy (s klepnutími časoměřiče spárované s čísly). V telefonu červené čáry v pásu.
- Paměť: pás nejvýš ~6 Mpx (dlouhý záznam = nižší pás), `largeHeap`.
- Testy: PHP (events, trig_at, camHeats at), e2e (značka z telefonu hned v seznamu).

## 2.9.33 (22. 12. 2026) – aplikace pro Android 0.8: zaseknutá kamera

- Test LG LM-G810 (G8, Android 12): 1280×720 · 120 – kamera se rozběhne a zasekne: výsledky 16 snímků, náhled do OpenGL 1 snímek,
  kodér (OMX.qcom) 16 snímků; ve foto finiši „Kamera se ještě připravuje“. Náhled do OpenGL dostal jediný snímek → kamera čeká na náhled
  a stojí i záznam. Snímač: 720p a 1080p až 240 (720p jen 120 pevně? výpis 240 i 120), REALTIME.
- 0.8: `LiveCam` umí náhled do TextureView (systém ho kreslí sám; matice náhledu z jeho SurfaceTexture v onSurfaceTextureUpdated,
  `hasLive / liveMatrix / imgW / imgH / previewFrames`). `CamActivity`: TextureView pod `LineView` (`overlay` – jen čára, poměr stran ow × oh),
  `tvTransform` (poměr stran, otočení, střed); pojistka: do 4,5 s méně než 5 snímků náhledu nebo chyba kamery před náhledem → jednou
  přepnout způsob náhledu (`ff_tv`, zapamatuje se); 👁 přepíná ručně. Test telefonu: volba „Náhled přes TextureView“ (počet obnovení náhledu).

## 2.9.32 (22. 12. 2026) – aplikace pro Android 0.7: kamera přes celou obrazovku

- Zadání: „Aplikace neragule na otáčení telefonu, aby i video otočila správně. Ovládání je těžkopádné. Video přes celé a ovládací prvky nad ním.“
- `CamActivity` (fullSensor, configChanges – kamera se při otočení nerestartuje; celá obrazovka, immersive): `LineView` přes celou plochu
  (`fill`), nahoře poloprůhledná lišta ✕ / rozjížďka (bílý text) / ⟳ / hodiny, dole stav, Odeslat znovu, hotový pás (klepnutím skrýt)
  a │ ─ ↻ + kulaté ⏺ / ⏹ s časem. Otočení obrazu = (360 − otočení displeje + ruční ↻) % 360, `DisplayListener` hlídá i otočení o 180°.
  Kamera se zavře v onPause, otevře v onResume.
- `Finish` = úvodní část (PIN, volba kamery, 📷 Otevřít kameru, upozornění na neodeslaný pás); `Finish.Store` sdílí spojení a neodeslaný
  pás; `CamActivity.sendPending` odešle i po přihlášení na úvodní obrazovce.

## 2.9.31 (22. 12. 2026) – foto finiš v aplikaci pro Android (krok 2)

- Výsledky 0.5 (Xiaomi): 720p480 – kodér 476,7 snímků/s (2076 snímků za 4,5 s), dekódování a čtení čáry 7,3 s (1,6× déle než záznam),
  pás ze všech snímků. → foto finiš jde dělat v telefonu. Zadání: posílat jen pás (video případně později na vyžádání), spouštění zatím ručně.
- Server: `Camera::appStrip` + API `camAppStrip` (PIN smí; uid; started_at / ended_at serverové ms, nejvýš 2 min; frames = čas každého sloupce;
  fps ≤ 1000; pás přes `strip()` – šířka musí sedět s počtem časů, jinak se záznam smaže; volitelně `start_id` → `pairHeat`). Záznam:
  `reason = 'app'`, `file = ''`, `mime = ''`, `size = 0`, `meta.app`. `view.url = null` bez souboru; `racerClips` jen se souborem (závodníkům ne);
  `label` „Foto finiš z aplikace hh:mm:ss“; záznam změn `cam.app`.
- Administrace: přehrávač pro pás bez videa (`#cv-app-h`): ◀ ▶ po sloupcích, čas sloupce, pás se značkami a návrhem pořadí jako u videa;
  v seznamu bez MB.
- Aplikace 0.6: `Api` (api.php s X-Sup, X-CSRF-Token, cookie sup2 v nastavení aplikace – PIN se neukládá; pinRaces / loginPin / camHeats;
  hodiny cas.php), `LiveCam` (high speed: náhled do `LiveGl` + kodér H.264 bez B-snímků; ⏺ = MediaMuxer od klíčového snímku, ⏹ = uzavřít),
  `LiveGl` (náhled 640 bodů každých 150 ms v souřadnicích obrazu podle matice SurfaceTexture), `LineView` (čára A–B, otočení zobrazení po 90°),
  `StripMaker` + `LineGl` (MediaExtractor → dekodér → snímek po snímku čára A → B; souřadnice: matice náhledu → buffer kamery (bez převrácení y)
  → matice dekodéru – dekódované snímky nemají otočení snímače), `Finish` (obrazovka; časy: časy dekodéru srovnané na časy z kodéru,
  převod elapsedRealtimeNanos / nanoTime → hodiny telefonu → + posun serveru; kontrola základu času proti okamžiku ⏹, jinak odhad;
  JPEG ≤ 1,9 MB – nižší kvalita, pak nižší pás; neodeslaný pás → Odeslat znovu / po přihlášení). Video v soukromé složce, posledních 20.
  Test telefonu pod tlačítkem 🔧.
- Testy: PHP (PIN, pás bez videa, časy, spárování, stejné uid, nesedící pás, neplatná rozjížďka, 2 min, závodníkům ne); e2e (pás v administraci).
- Telefon jsem nemohl vyzkoušet – ověří se na místě (hlavně orientace čáry vůči pásu a časy).

## 2.9.30 (22. 12. 2026) – aplikace pro Android 0.5

- Výsledky 0.4 (Xiaomi): 720p480 – z kodéru 480,9 snímků/s (po 2,08 ms, nic nevynecháno, 1930 snímků), náhled do aplikace (OpenGL) jen 60;
  1080p240 – z kodéru 236,6 (12 vynecháno, mezera až 37,5 ms), náhled 58,4. Expozice 1/490 s při 480. → plnou rychlost dostává jen záznamový
  výstup (kodér), náhled telefon omezuje na obnovovací frekvenci displeje. Nejlepší volba: 1280×720 · 480.
- 0.5: kodér ukládá zakódované snímky (do 150 MB) a výstupní formát; po snímání (`afterCapture`, mimo vlákna kamery) se kamera zastaví
  a video se dekóduje (MediaCodec → plocha GlStrip, další snímek až po zpracování předchozího – semafor `avail`) → pás z každého snímku,
  výpis „po dekódování“ a doba dekódování (kolikrát pomaleji než skutečnost). Pojistka po snímání 120 s.
- Pokus „Přímé čtení snímků“ (API 29+): `ImageReader.newInstance(w, h, YUV_420_888, 12, VIDEO_ENCODE | CPU_READ_OFTEN)` reflexí jako záznamový
  výstup místo kodéru; středový sloupec z rovin Y/U/V → RGBA. Pokud ho telefon přijme a dá plnou rychlost, odpadne kódování i dekódování.
- Pás: přednost přímé čtení → dekódované video → náhled.

## 2.9.29 (22. 12. 2026) – aplikace pro Android 0.4

- Výsledky 0.3 (Xiaomi): bez kodéru i s ním `CaptureResult` po 16,66 ms (60/s; dávka 8 resp. 16 bez kodéru, 1 s kodérem), ale kodér
  `c2.qti.avc.encoder` 1080p240 zpracoval za 4,5 s 932 snímků (≈ 207/s včetně náběhu, 54 Mb/s) → snímač běží 240 snímků/s, telefon jen
  neposílá výsledek ke každému snímku. Zkouška se už nezasekla.
- 0.4: snímky se měří tam, kde opravdu chodí: `GlStrip` – kamera kreslí do SurfaceTexture s vlastním EGL kontextem (pbuffer 1 × 1);
  na každý snímek `updateTexImage`, čas `getTimestamp`, vykreslení středové čáry (u = 0,5 v souřadnicích snímače, přes transformační matici)
  do FBO 1 × N (N = výška ≤ 1080) a `glReadPixels` → sloupec pásu (nejvýš 480 × 5 sloupců). Kodér: časy `presentationTimeUs`.
  Výpis: výsledky snímání / do aplikace (OpenGL) / z kodéru – snímky/s, medián intervalu, nejdelší mezera, vynechané. Verdikt = nejvyšší.
  Po zkoušce se ukáže pás foto finiše (sloupec = snímek). Náhled TextureView se už nepoužívá.
- To je jádro kroku 2: pás foto finiše skládaný přímo v telefonu z každého snímku.

## 2.9.28 (22. 12. 2026) – aplikace pro Android 0.3

- Chyba v 0.2 (Xiaomi 24117RK2CG): zkouška 1920×1080 · 240 zůstala na „snímám…“ – nedokončila se.
- Možné příčiny: kodér a kamera na jednom vlákně (stop() kodéru čeká na vlákno, na kterém běží), konec zkoušky na vlákně kamery, žádná pojistka.
- 0.3: průběh (`Run`: fáze, snímky, snímky z kodéru, nezdařené snímky) se během zkoušky vypisuje; konec zkoušky na hlavním vlákně, úklid
  (relace, kamera, kodér) v samostatném vlákně; kodér na vlastním vlákně; pojistka 12 s → výsledek s fází, kde se zasekla; `onCaptureFailed`
  se počítá; velikost dávky požadavků do výpisu; volba „Bez kodéru (jen náhled)“ pro srovnání s 0.1.

## 2.9.27 (22. 12. 2026) – aplikace pro Android 0.2

- Výsledek prvního testu (Xiaomi 24117RK2CG, Android 17): zadní kamera nabízí zpomalené snímání 1920×1080 a 720p až 240 (720p i 480),
  ale zkouška naměřila 60 snímků/s; čas snímku REALTIME (převod na čas serveru jde), expozice v místnosti 1/243 s; hodiny telefonu +1,1 s
  proti serveru.
- Příčina 60 snímků/s: relace jen s náhledem – Camera2 pak smí zpomalené snímání pustit pomaleji (náhled [30, X]). 0.2 přidá kodér H.264
  (MediaCodec, vstupní plocha) jako záznamový výstup; zakódované snímky jen počítá (kodér zvládl N snímků, Mb/s). Pokusy nastavení kodéru:
  snímky/s + provozní rychlost, bez provozní rychlosti, 30 + provozní rychlost; když nejde, zkouška jen s náhledem.
- Volba „Kratší expozice“: `CONTROL_AE_EXPOSURE_COMPENSATION` −2 EV (ruční expozice v relaci zpomaleného snímání nejde).
- Výpis všech rozsahů snímků/s u každého rozlišení; nejvyšší hodnota bez pevného rozsahu jde zkusit jako proměnná. Verdikt po zkoušce pod 110
  snímků/s: „Při zkoušce jen N snímků/s“.

## 2.9.26 (22. 12. 2026) – oprava stažení aplikace pro Android

- Chyba: „aplikace nejde stáhnout (Žádná oprávnění)“. Příčina: kořen webu míří na celou složku aplikace a kořenový `.htaccess` vrací 403 pro
  cesty `app/…` (zdrojové kódy PHP) – i pro `public/app/sup-fotofinis.apk`. Testy běží s kořenem `public/`, proto to nezachytily.
- APK v `public/stahnout/`; `aplikace.php?apk=1` ho posílá s `application/vnd.android.package-archive` a `Content-Disposition: attachment`.
- Test `zz_web_slozky`: žádná položka v `public/` nesmí odpovídat zakázaným jménům z kořenového `.htaccess`.

## 2.9.25 (22. 12. 2026) – aplikace pro Android, krok 1: test telefonu

- Zadání: při závodě zdržuje natočit video, donést k počítači, nahrát a skládat foto finiš – aplikace v telefonu to udělá hned. Krok 1 = zjistit,
  které telefony to umějí. Chyba: v přehrávači videí funguje krok zpět, ale ne vpřed.
- `android/`: Java (bez Kotlinu a Gradle – Google Maven tu není dostupný), API 23+ (cíl 34), jedna aktivita bez XML rozvržení.
  Kamery přes Camera2: `getCameraIdList` + fyzické objektivy (`getPhysicalCameraIds` reflexí) + skrytá ID 0–15; ohnisko ekv. 35 mm, záběr,
  úroveň HW, `SENSOR_INFO_TIMESTAMP_SOURCE`, ruční expozice, nejkratší expozice, AE max fps, 1080p min. frame duration, high-speed velikosti
  a pevné rozsahy ≥ 120 → volby zkoušky. Zkouška: `createConstrainedHighSpeedCaptureSession` (jen náhled TextureView), `createHighSpeedRequestList`,
  `setRepeatingBurst` 4,5 s; z `SENSOR_TIMESTAMP` (bez prvních 0,5 s) skutečné fps, medián intervalu, nejdelší mezera, vynechané snímky;
  medián `SENSOR_EXPOSURE_TIME` (rozmaz při 5 m/s); rozdíl časové značky proti `elapsedRealtimeNanos` / `nanoTime` → zda jde čas snímku
  převést na čas serveru. Hodiny: 12 dotazů na cas.php (první zahozen), nejrychlejší třetina, medián posunu, přesnost = min RTT / 2.
  Odkaz `supfotofinis://nastav?u=` uloží adresu. Výsledek: Sdílet (ACTION_SEND) / Kopírovat. Nic se neukládá na server.
- `android/build.sh` (aapt, javac -source 8, dalvik-exchange, zipalign, apksigner v1–v3) → `public/app/sup-fotofinis.apk`; `.htaccess` MIME apk.
- `public/aplikace.php` (veřejná, bez dat závodů, CSP): stažení, propojení (jen v Androidu), postup. Administrace: Videa z cíle → 📱 (`#cv-app`) QR.
- Oprava kroku vpřed: krok hledal poslední pozici snímku ≤ čas zobrazeného snímku; ten bývá o zlomek ms před uloženou pozicí, takže krok vpřed
  skončil na tomtéž snímku. Teď nejbližší snímek; bez pozic snímků skok na střed snímku; další klepnutí navazuje na cíl předchozího.
- Testy: e2e krok vpřed 3× + zpět (s pozicemi snímků i bez), QR a stažení apk; ustálený test párování videa s rozjížďkou.

## 2.9.24 (22. 12. 2026) – foto finiš ze zpomaleného videa

- Zadání: mezikrok před vlastní Android aplikací – zpomalené video 120 / 240 fps z Fotoaparátu nahrát a poskládat z něj foto finiš.
- `Camera::extSet` / API `camExt` (PIN smí, audit `cam.ext`): `slow` 1 / 2 / 4 / 8 / 16 – `meta.ext.slow`, `vlen` (délka videa ms), `vfps`
  (snímky/s ve videu); `ended_at` = začátek + vlen / slow, `fps` = vfps × slow (skutečné), srovnání času se zruší. `line` – `normLine`,
  smaže pás foto finiše. `sync`: pozice ve videu / slow. `view.ext.slow`, zaznam.php posílá `clip.ext.slow`.
- `camline.ts`: `slowOf`, `clipTimeAt` / `clipPosOf` bez snímků = čas videa / slow; `stripFromVideo(…, vfps)` přehrává 50 / vfps × (240 → 0,2×),
  aby `requestVideoFrameCallback` nevynechal snímek.
- Přehrávač: řádek `#cv-ext` (Zpomalení, snímky/s ve videu a skutečně, ✎ Zakreslit / Upravit cílovou čáru – tažení A / B / celé čáry na plátně
  `.cv-ov.edit`, │ ─, Uložit čáru); sloupec pásu / krokování / stažení podle snímků/s videa. Sonda při nahrání měří snímky/s při 0,2×.
- Testy: PHP zpomalení, srovnání, čára, smazání pásu; e2e – čára a foto finiš z videa, zpomalení 8×, video 240 fps (rozpoznání, pás > 420 sloupců).

## 2.9.23 (22. 12. 2026) – přiblížení v obraze kamery

- Zadání: přiblížení ovládat interaktivně přímo v zobrazení zapnuté kamery; vypnutá kamera ukazovala přes část poslední snímek.
- `camera.tsx`: `ZoomBar` v `.cm-view` (pravý dolní roh, nezakryje úchyty čáry) – volby 0,5 / 1 / 2 / 3 / 5× v rozsahu telefonu, ⇕ posuvník
  (během tažení bez ukládání, po puštění uložit); dvěma prsty na plátně (`touchstart` / `touchmove`, nejvýš ~11 změn za s, tažení čáry se zruší).
  ⚙ Kamera už jen informace. `stop()`: plátno vymazat a odebrat, `zoomCap` null; `CamView` plátno vkládá jen se zapnutou kamerou.
- e2e l-kamera: podstrčené schopnosti kamery se zoomem – volby v obraze, posuvník, uložení; po vypnutí žádné plátno.

## 2.9.22 (22. 12. 2026) – přiblížení kamery

- Zadání: vybrat zadní objektiv (hlavní / tele / širokoúhlý); zvolena varianta přes přiblížení (zoom), ne výběr zařízení.
- `camera.tsx`: `cfg.zoom` (0 = nenastavovat), po `getUserMedia` `initZoom()` – `track.getCapabilities().zoom` → `C.zoomCap`, uložený zoom se použije;
  `setZoom(z)` = `applyConstraints({ advanced: [{ zoom }] })`, zaokrouhlení na krok, uložení skutečné hodnoty z `getSettings()`, po změně objektivu
  přepočet plátna (mimo nahrávání). Změna přední / zadní kamery zoom vynuluje.
- ⚙ Kamera: `ZoomField` – posuvník (do 10×), rychlé volby 0,5 / 1 / 2 / 3 / 5× v rozsahu telefonu, nápověda; bez kamery / bez podpory jen text.
- e2e l-kamera: pole Přiblížení v nastavení (falešná kamera zoom nemá → hláška).

## 2.9.21 (22. 12. 2026) – úloha telefonu u rozjížděk

- Zadání: telefon v cíli, když startuje jiný telefon, neměl přepínač velikosti tlačítka Dojezd; dát na výběr startér / cíl / obojí.
- `heats.tsx`: signál `role` ('both' | 'start' | 'fin', localStorage `sup2-th-role`), seg `#th-role` pod výběrem jízdy. `canStart` / `canFin`:
  start a zrušení startu jen se startem, Dojezd, klepání, stavy, přiřazení časů, Zpět / Vymazat / Uložit jen s cílem. Jen start: `#th-nextheat`
  na další neodstartovanou jízdu. Jen cíl bez startu: `#th-wait`, Dojezd i bez startu (velký s „čeká na start“).
- Přepínač `#th-fsize` (⇱ Velké) přesunut z řádku stopek k tlačítku Dojezd (`.th-finrow`) – je i před startem.
- Čekání na start (Jen cíl, nebo klepnuté dojezdy bez startu): `poll()` každé 2 s.

## 2.9.20 (22. 12. 2026) – přesné hodiny časomíry

- Zadání: sprint do 15 s, start měří jeden telefon, dojezdy druhý – chyba hodin telefonů nesmí zkreslit čas (postup časem).
- `public/cas.php` → `{"t": ms}` bez bootstrapu a databáze. `sync.ts syncClock(n=12)`: dotazy po sobě, posun = t − (d0 + odezva/2), třetina
  nejrychlejších (aspoň 3) → medián posunu; přesnost `clockErr` = polovina nejkratší odezvy. Po init, online, viditelnosti, každou minutu,
  6 dotazů při ▶ Start rozjížďky; platí 10 min. Hrubý posun z `timingState` jen bez přesné synchronizace.
- `emit`: `hstart`, `tap`, `result` nesou `data.ce` (ms). `Heats::project`: start `ces` + zařízení, výsledek/klepnutí `cer` (stejné zařízení = 0);
  `starts[].ce` = ces + cer (0 = jeden telefon, null = neznámé – zápis z administrace nebo starší časomíra). Typ `heatsState` / `timingState` rozšířen.
- `result` řádek s `tap` bez `time` u měřené rozjížďky: čas = tap − start (telefon v cíli start nemusí znát; události jdou podle `at_ms`).
- Časomíra: ⚑ Dojezd a klepání i bez startu na tomto telefonu (nápověda, okamžitý dotaz na stav), odznak ⏱ hodiny ±X ms (klepnutím
  ověřit), ⚠ časy rozjížďky ±X ms nad 50 ms; administrace Výsledky → Zápis banner `#ze-ce`.
- Testy `rz_hodiny_test.php`, e2e e-rozjizdky (odznak hodin, nápověda).

## 2.9.19 (22. 12. 2026) – otáčení telefonu v časomíře

- `public/manifest.webmanifest`: `orientation` `any` místo `portrait` (jako 0.21.34 – nainstalovaná PWA se jinak neotáčí, na šířku jen přes
  automatické otočení pohledu Kamera). Rozložení na šířku (Long, Rozjížďky, Kamera) ověřeno snímky 844×390.
- `timing.css`: `body[data-cmvrot] .overlay .sheet` otočí okna (⚙ Kamera) s otočeným pohledem kamery (jako 0.21.36).
- NAVOD: opravené zastaralé texty (co se převádí z 0.21, potvrzení přihlášky, role trenéra).

## Rozhodnutí 22. 12. 2026

- Nastavení závodu po sekcích s jedním Uložit (jako 0.21) se dělat nebude – zůstává vnitřní menu s ukládáním po sekcích.

## 2.9.18 (22. 12. 2026) – kamera v cíli (3. část: videa pro závodníky, externí kamera)

- Bez migrace. Externí video: `camBegin` s `clip.ext {src, est: file|guess}` – začátek až 400 dní zpět (nahrává se i po závodě), `reason` = `ext`,
  MIME navíc `video/quicktime` (.mov, jen externí), kontrola hlavičky ftyp/wide/free/mdat/moov/skip. `meta.ext {src, est, synced}`.
- `camSync` (PIN smí, write, audit `cam.sync`): `pos_ms` = pozice zobrazeného snímku; `no` = startovní číslo – nejbližší dojezd čísla v long distance
  (pohled pořadatele), nebo `clock` hh:mm:ss[.d] místního času (přes půlnoc ±12 h). Posune started/ended/trig, `meta.ext.synced {by, no|clock, at}`.
  Jen pro externí video (video z časomíry má přesný čas).
- `Camera::racerClips(race)`: z **veřejných (potvrzených) dat** (`Confirm::$public`) pro každý dojezd long distance (vlny) nejbližší video
  (dojezd v klipu ±3 s, přednost má klip, ve kterém dojezd je) → {clip, fin, start}; cache podle závodu, rev a seznamu klipů.
- Odkaz `zaznam.php?v&e&d&t&k`: `t=a` z účtu (racerHome `entries[].videos`), `t=p` z veřejných výsledků (`publicRace.videos[entry][disc]`, jen
  `consent_publish`). `k` = prvních 24 znaků `Config::sign("camv|t|clip|entry|disc")`. `racerCheck`: podpis, přihláška ze závodu klipu a nezrušená,
  závod mimo přípravu, u `p` souhlas, klip pořád patří k dojezdu. `video.php?…&k=` stejnou kontrolou (bez pásu foto finiše), jinak 404.
- `web/clip.tsx`: přehrávač se štítkem v canvasu (číslo jméno, klub · stát, žlutý čas na trati od startu vlny), stažení čisté / se štítkem
  (`videnc.burn`). Na stránce není ročník ani kontakty.
- Administrace: ⬆ Nahrát video z kamery (sonda délky, rozměrů a snímků/s přes requestVideoFrameCallback; HEVC = hláška o H.264; čas konce =
  lastModified souboru, jinak teď a `est=guess`; části po 1,5 MB), řádek srovnání u externího videa v přehrávači, 📷 Video z kamery v hlavičce
  Long distance, dokud závod nemá videa.

## 2.9.17 (22. 12. 2026) – kamera v cíli (2. část: foto finiš a rozjížďky)

- Migrace `015_video_rozjizdky`: `heat_videos` (race_id, start_id → starts ON DELETE CASCADE, clip_id → cam_clips ON DELETE CASCADE, paired_at ms).
- `Camera::strip` / `stripFile` (WebP / JPEG / PNG ≤ 2,9 MB, kontrola getimagesizefromstring, `<id>-pf.<ext>`, meta.pf {ext, w, h, v}); `video.php?…&pf=1`.
- `Camera::taps` – klepnutí časoměřiče z posledního výsledku rozjížďky (`result` rows[].tap = serverový čas, posílá mobilní časomíra od 2.9.17;
  hcancel je ruší); `finTimes` je zahrnuje. `Camera::program` – štítky {f S | T | L | R, label, start_id?, man?} a údaje rozjížděk
  {clips, at, taps, label, man}: ruční spárování > okno startu (do dalšího startu disciplíny, max. 15 min) a klepnutí (−20 s … +5 s); finish ±3 s.
- API: camStrip (PIN ano, bez rev), camHeats, camStart, camPair (PIN ano; audit cam.pair / cam.unpair); camList má `tags`, `paired` = dojezd nebo štítek;
  camDeleteMany loose nemaže videa se štítkem.
- Frontend: `shared/camline.ts` – stripBlob, stripFromVideo, stripCrossings, alignTaps (port 0.21.55–56, časy v ms); časomíra skládá pás při záznamu;
  `admin/videos.tsx` – Strip (pás, zoom, kurzor, značky, ⚡), filtr programu, PairRow, PhotoFinishSheet, ProposalBox; zápis výsledků (`resentry.tsx` HeatPanel,
  `heats.tsx` ResultSheet) – 📷 Foto finiš a návrh ke schválení.
- Zatím ne: videa pro závodníky (účet, veřejné výsledky), video z externí kamery se srovnáním času, uložení videí v prohlížeči mezi návštěvami.

## 2.9.16 (22. 12. 2026) – kamera v cíli (1. část: záznam a videa z cíle)

- Migrace `014_kamera`: tabulka `cam_clips` (race_id, uid z telefonu, started_at / ended_at / trig_at v ms serveru, events = průjezdy (ms),
  frames = časy snímků od začátku klipu (s), meta JSON {vt – pozice snímků ve videu (s), line – cílová čára}, mime, size, received, status part | ok).
- `Domain\Camera`: begin (opakovatelné podle uid), chunk (offset = přijato, nesedící offset jen vrátí stav, po poslední části kontrola hlavičky
  MP4 `ftyp` / WebM EBML), list, get, delete, deleteMany (all | loose), summary, finTimes (události finish a tap bez zrušených), pairedIds (±3 s),
  loose (průjezd bez dojezdu do 2 s), file. Soubory `DATA_DIR/video/<závod>/<id>.<mp4|webm>`, `.htaccess` deny.
- `Api\CamApi`: camBegin, camChunk (PIN ano, bez transakce a bez zvýšení rev závodu, archivovaný závod ne), camList, camGet (PIN ano),
  camDelete, camDeleteMany (jen účet pořadatele, i archivovaný závod). Záznam změn cam.upload (jednou za klip), cam.delete, cam.delete_many.
- `public/video.php`: přehrání s HTTP Range, jen PIN toho závodu nebo `Auth::canRace`; `dl=1` = stažení.
- `raceOverview.cam` (souhrn) – položka menu závodu **Videa z cíle**, jakmile má závod video.
- Časomíra: `web/timing/camera.tsx` (port camera.js 0.21: fronta snímků, detekce v koridoru čáry se směrem, záznam přes `shared/videnc.ts`
  – WebCodecs H.264 + mp4-muxer nebo MediaRecorder, IndexedDB `sup2-cam`, odesílání po 768 kB, otočení podle gravitace).
- Administrace: `web/admin/videos.tsx` (VideosPage, VideosSheet, Player – video načtené celé jako blob, overlay času a čáry, krokování podle vt,
  burn = stažení s vypáleným časem; useClips/clipFor/LooseCard pro Long distance). `shared/camline.ts` – kresba čáry a převody čas ↔ pozice.
- Zatím ne (další verze): foto finiš, štítky podle programu a spárování s rozjížďkou, videa pro závodníky, video z externí kamery.

## 2.9.15 (22. 12. 2026) – platební údaje e-mailem, hromadná přihláška trenéra ze souboru

- `Mailer::send($to, $subject, $text, $files = [])` – přílohy (multipart/mixed, base64); log transport zapisuje názvy a velikosti příloh.
- `PayApi::mail` + funkce `payMail` (auth race, ne PIN, bez transakce, nejvýš 300 plateb): targets [{vs, png?, to?}], skupiny podle `PayApi::groups`,
  příjemci = e-maily nezaplacených přihlášek té platby (nebo `to`), PNG z prohlížeče (≤ 400 kB, kontrola PNG) jako příloha `qr-platba-<vs>.png`;
  text česky, pro cizince (stát mimo CZE / SVK) i anglicky; záznam změn `pay.mail`. `web/admin/payments.tsx` MailPay (jedna platba s jinou adresou, mřížka hromadně).
- `ClubEntries::filePreview / fileSave` nad `EntryToolsApi::bulkParse` (nově veřejná): klub = klub trenéra / odkazu; stavy new / update (jen přihláška
  podaná klubem) / same / locked / error (chybí ročník, osoba jiného klubu); missing jen vlastní přihlášky. Uložení přes `ClubEntries::enter` (společný VS,
  upozornění) a `ClubEntries::edit`. API: racerClubFileTemplate / Preview / Save, clubLinkFileTemplate / Preview / Save. `web/web/club.tsx` FileEntry.
- Testy: `zz_platba_mail_test.php`, `zz_trener_soubor_test.php`; e2e j-rozhrani (tlačítko e-mailu), k-ucty (soubor přes odkaz pro klub).

## 2.9.14 (22. 12. 2026) – žádosti o započítání do rankingu jako 0.21

- Nový `app/src/Fed/RankRequests.php` (podle 0.21 Race\RankRequests): create (kontroly: období rankingu, ne budoucí, disciplína, kategorie Open / Sport / Děti /
  ParaSup, pohlaví osoby, umístění ≤ startujících, soubor nebo odkaz http(s), duplicita datum + disciplína), storeFile (PDF / JPG / PNG podle obsahu, ≤ 2,5 MB,
  `DATA_DIR/requests/` s .htaccess), view / ofPerson / admin (návrh závodu ± 1 den a similar_text), file, approve (závod mimo aplikaci vybraný nebo nový – skrytý,
  stav proběhl; ext_results + ext_imports „žádost závodníka“, rank_on + rank_open / rank_sport + rank_mode fixed, Series::recalcRace, Seeding::upcoming),
  reject (důvod povinný), cancel, forgetAccount (Racers::delete).
- Údaje v `rank_requests.data` (JSON; account_id, file…) – bez migrace. Stav open / approved / rejected / cancelled / dropped (převedené `new` = otevřená).
- Nový `app/src/Api/RankReqApi.php`: racerRankReqs, racerRankReqCreate (limit 20 / h), racerRankReqCancel, rankReqs, rankReqFile, rankReqApprove, rankReqReject (správce).
- Upozornění: správcům admin_req (`rr:<id>`), závodníkovi account + e-mail (`rrd:<id>`). Úkol `rank_requests` na přehledu federace. Záznam změn rank_request.*.
- Sloučení osob přesune i žádosti a výsledky mimo aplikaci.
- Frontend: `web/web/rankreq.tsx` (účet → Ranking, `#/ranking`), `web/admin/rankreq.tsx` (Ranking → Žádosti závodníků).
- Testy: `zz_zadosti_test.php`; e2e k-ucty (formulář, doklad ke stažení, schválení).

## 2.9.13 (22. 12. 2026) – upozornění v den závodu jako 0.21

- Nový `app/src/Domain/NotifyRace.php`: `active` (od předchozího dne do posledního dne závodu; ne mimo aplikaci ani příprava), `scan` (závodníci + pořadatelé),
  `touch` (Kernel::exec po zápisu s race_id), `afterResponse` (Kernel po odpovědi, před Notify::afterResponse), `cron` (z Notify::cron).
- Závodník (druh `raceday`, výchozí zapnuto): z `PublicApi::data` (Confirm::$public – jen potvrzené) v jazyce účtu; fronta jízd podle harmonogramu
  (S + PS, T + PT): `hs:<start>` nasazení, `hn:<start>` ≤ 2 nedojeté jízdy před ním (když závod běží) nebo ≤ 15 min podle plánu, `hr:<start>` výsledek
  (místo / stav, čas, Q / q / → X / LL; q? se odloží), `lf:<kód>:<přihláška>` dojezd LD (čas, penalizace, průběžné pořadí v kategorii).
- Pořadatel (druh `race_ops`): `cw:<start>` výsledek rozjížďky čeká na potvrzení, `cwl:<disciplína>:<15 min>` dojezdy LD čekají, `ck:<událost>` kolize zápisů.
- Testy: `zz_den_zavodu_test.php` (`NotifyRace::$now` pro pevný čas).

## 2.9.12 (22. 12. 2026) – kalendář a logo jako 0.21

- `web/web/fed.tsx` Races: hlavičky měsíců (u proběhlých sezóna), filtr země (`#cal-cn`) a disciplín (`#cal-disc`, více najednou),
  MiniCal (`#calmini`, tečky ve dnech se závody podle filtrů kromě času, seriál = zvýrazněná tečka, klepnutí → posun a zvýraznění závodu),
  okno Odebírat kalendář (`#cal-sub`, `#icsurl`, webcal:, návod Google / Apple / Outlook), detail závodu (📅, Google kalendář, `ics.php?z=`),
  CalLive (pruh Živě a karta Právě dojeto pro dnešní závod; jména jen se souhlasem – jinak „Jméno nezveřejněno“), prázdný stav s odkazem na proběhlé a zrušením filtrů.
- Logo: `Org::saveLogo/deleteLogo/logoUrl`, soubor `DATA_DIR/uploads/logo.<ext>`, Config org['logo']; API `orgLogo`, `orgLogoDelete` (správce, záznam `org.logo`),
  `orgSave` logo zachová; `public/logo.php` s CSP `default-src 'none'`, nosniff. SVG s `<script`, `foreignObject`, `on…=`, `javascript:`, `ENTITY`
  nebo odkazem ven se odmítne. Logo v hlavičce administrace, veřejného webu (`.plogo`) a tabule (`.bd-logo`).
- Logo z 0.21 se nepřevádí (soubor mimo databázi) – nahraje se znovu.
- Testy: `zz_logo_test.php`; e2e i-federace kontroluje malý kalendář a okno odběru.

## 2.9.11 (22. 12. 2026) – tabule jako 0.21

- `web/board/main.tsx` přepsaná podle 0.21 (web.js boardRender): HeatsBoard (prep, then 4, Na startu s předchozím kolem, Právě dojeto se značkami
  a Vypadl, Předtím dojeto se stupni), LdBoard (Právě v cíli, vlny s ukazatelem a vede / vítěz, Ještě na trati, Nedokončili), Rotation (stránky 10 / 16),
  ResOnly (A = 20 na stránku ve dvou sloupcích, B = 3 skupiny po 8; podpisy skupin → skok a zvýraznění nových výsledků), ovládání `.bd-tools`
  (myš, Esc), adresa `d`, `pohled`, `rozlozeni`, `s`; volby rozložení a střídání v localStorage; hustota řádků data-d 1–4 (useLayoutEffect).
- `board.css`: barvy organizace (--brand) jako 0.21. Na webu závodu u rozjížděk tlačítko 📺 Výsledky.

## 2.9.10 (22. 12. 2026) – veřejný web: živě a rozjížďky jako 0.21

- Jen frontend (`web/web/main.tsx`, `web.css`): LiveStrip (den závodu nebo stav Probíhá, ne v iframe), Heats (Po kategoriích / Podle harmonogramu
  v localStorage `sup2-hmode`, plánovaná kola jako karty, Sledovat aktuální `sup2-follow-cur` = scrollIntoView karty na řadě), HeatCard (Mk: Q, q, q?, →X, LL;
  sbalování v mobilní verzi), WhoStack (jméno a pod ním klub), LdLive (vlny s hodinami, filtr kategorie a stavu, ztráta od vítěze kategorie),
  přepínač Mobilní / Plná verze (`sup2-mobile`, výchozí podle šířky), 🔍 u záložek podle hledání.

## 2.9.9 (22. 12. 2026) – veřejný web: výsledky jako 0.21

- Veřejný web dokončujeme podle 0.21 ve čtyřech krocích: 2.9.9 výsledky, 2.9.10 živě a rozjížďky, 2.9.11 tabule, 2.9.12 kalendář.
- `PublicApi`: v redukovaném pořadí zůstává `orig` (původní umístění), celkové pořadí nese `series` a `weights` (text pravidel), skupiny `para`,
  soutěž klubů `count`, `cats`, `fill` a efektivní stát uzavřené soutěže. Soutěž klubů veřejně dál jen kluby a body (bez jmen).
- `web/web/main.tsx`: Results – pohledy disciplín (bez para skupin v para závodě), Celkově, Para, Štafeta, Soutěž klubů; výběr státu;
  GroupTable s podkategorií, penalizací, LL, původním umístěním a pořadím podkategorií; RelayTable; adresa podle pohledu (tab, d, nat).

## 2.9.8 (22. 12. 2026) – čitelný záznam změn (jako 0.21)

- `Core/AuditText.php`: názvy akcí (cs/en), pole a hodnoty, podrobnosti jedním řádkem, aktér (uživatel, PIN, závodník, odkaz klubu, systém),
  „týká se“ z cíle záznamu (přihláška #číslo jméno, osoba, uživatel, klub, seriál, tým), skupiny pro filtr, `diff()`; interní ID se nezobrazují.
- Úpravy se zapisují jako `changes` {pole: [staré, nové]} jen se změněnými poli: entry.save (osoba, kategorie, disciplíny, číslo, platba,
  souhlasy…; kontakty, poznámka a para třída jen „…“), race.save, user.save (heslo jen „***“), user.me.
- `auditList` vrací items {label, subject, text, race_name} + more + groups; filtr group; pořadatel smí jen s race_id svého závodu.
  Export záznamu změn čitelně (+ kód akce a původní data). `raceOverview.recent` čitelně, `web/admin/audit.tsx` (AuditTable, RaceAuditSheet).
- Další krok: den závodu (upozornění na rozjížďky, long distance, připravené kolo).

## 2.9.7 (22. 12. 2026) – denní souhrny, trenéři, správci (jako 0.21)

- `Domain/NotifyDaily.php`: jednou denně od hodiny `notif_daily_hour` (Cron::SETTINGS, Provoz) – souhrn přihlášek (od `notif_digest_last`),
  uzávěrka do 30 h, kontrola den před závodem (`missing()`), trenérům uzávěrka do 3 dnů, správcům nové řádky error.log (`notif_err_off`),
  v pondělí úkoly `Fed\Calendar::tasks()`. Dedupe: dig/dl/chk/cdl/err/week.
- `Notify`: druhy digest, deadline, checklist, admin_req, admin_ops, admin_week (user) a club (racer); druhy pro roli se v nastavení ukážou jen
  správci / trenérovi (ROLE_KINDS). `admins()`, `coaches()`, `toCoaches()`, `deadlinePassed()` (okamžitě v cronu), `clubPaid()`
  (entriesBulk, entrySave), `clubResults()` (s konečnými výsledky), nový závod i trenérům.
- Žádosti správcům: role trenéra (Coaches), oprava údajů (racerChange), propojení účtu (Racers claim). Selhaná úloha cronu → admin_ops.
- Další krok: 2.9.8 čitelný záznam změn (jako 0.21), potom den závodu.

## 2.9.6 (22. 12. 2026) – upozornění jako 0.21

- Tabulky `notifs` (zvoneček; dedupe), `notif_queue` (push / mail, opakování 60·2^n s), `notif_prefs`, `push_subs` (migrace 013).
- Web Push bez knihoven (port z 0.21): VAPID ES256, aes128gcm; soukromý klíč VAPID zašifrovaný sodium (klíč z `Config::secret()`).
  Push jen na známé push služby (https). 404/410 zařízení odebere. Nejvýš 10 zařízení na účet.
- Druhy: závodník – přihláška, platba, připomínka platby, nový závod (vypnuto), výsledky, účet, zprávy; pořadatel – registrace,
  pořadatelé závodu. Upozornění jen vlastnímu účtu; smazání účtu závodníka maže zařízení, nastavení i upozornění.
- Zpráva účastníkům: jen přihlášený pořadatel, 10 za den na závod (podle záznamu změn), komu / jak, historie.
- Odesílání po odpovědi (fastcgi_finish_request) a v každém běhu cronu (úloha `notify`); cron dělá připomínky plateb, nové závody,
  konečné výsledky a úklid.
- Další kroky: 2.9.7 denní souhrny pořadatelům, trenéři, správci; 2.9.8 den závodu.

## 2.9.5 (21. 12. 2026) – oprava: tabule Právě dojeto

- Pokyn: „U tabule se neaktualizuje právě dojeto“.
- Příčina: heatQueue řadil dojeté rozjížďky podle času startu (at). Rozjížďka zapsaná v administraci (událost result bez hstart) má at = null,
  spadla na konec a tabule dál ukazovala dřívější odstartovanou rozjížďku.
- Heats::project vrací u rozjížďky last = čas poslední události tap / hstatus / result (po vynechání nepotvrzených změn); publicRace ho posílá,
  heatQueue řadí dojeté podle last (pak at, pak číslo jízdy sestupně). Revize závodu se zvedá při každém zápisu, tabule se tedy obnoví.
- Databáze se nemění. Test: PHP harmonogram „Tabule 2.9.5“.

## 2.9.4 (21. 12. 2026) – harmonogram: barvy kategorií, hlídání odpočinku, kola finále

- Pokyny: „V harmonogramu v seznamu rozjížděk přidej barevné označení kategorie jako ve staré verzi. Hlídání odpočinku jako ve staré verzi“
  a „Ještě jako ve staré verzi umožni počty kol nastavit pro každé finále“.
- Podle 0.21 schedule.js (hdot, note(), sloupec Kontrola, kindsFor) a Race\Schedule::build (rest, restWarn, 0.21.0 pairs).
- Schedule::build: položky nesou ids (přihlášky nasazené jízdy) a rest (minuty od konce předchozího kola téže kategorie – vždy, ne jen
  s nastavenou pauzou); upozornění sch.rest pod nastavenou pauzou zůstává. Souhrn po kolech (sch.rest_sum) při nastavené pauze.
  v2 nemá „start v další kategorii“ (0.21 parent_id) – obdobou je stejná přihláška ve dvou skupinách harmonogramu (Sprint i Prone Sprint):
  odstup jízd < max(10, pauza) → upozornění u pozdější jízdy (sch.twice / sch.twice_same) a v souhrnu (sch.twice_sum).
- heats.tsx: catColor (barva sady čísel kategorie), schNote (bad / warn / odjeto / jede se / na řadě / odpočinek), sloupec Kontrola,
  řádky sch-warn / sch-bad, bloky časové osy warn / bad orámované. Tabulka Kola okruhu: sloupce R, SF, A… do nejvyššího konaného finále
  (aspoň B, nejvýš J), placeholder nižšího finále = hodnota B (server už C–J uměl: Schedule::KINDS, duration → B jako náhrada).
- Databáze se nemění. Test: PHP harmonogram (odpočinek, souhrn, závodník ve Sprintu i Prone Sprintu, délky finále A–D).

## 2.9.3 (21. 12. 2026) – výsledky jako 0.21

- Pokyn: „pokračuj“ – řádek plánu 2.8.27 „Výsledky a nastavení jako v 0.21“; vydáno jako 2.9.3 (za 2.9.2). Část „nastavení po sekcích s jedním
  Uložit“ zůstává v plánu jako samostatný řádek.
- Podle 0.21 results.js (sheetHtml / printSheet 0.21.6 a 0.21.9, medalsBar / medalPages 0.14.25–0.21.5) a ResultsApi export (Komplet 0.13.3, Kluby 0.18.9).
- web/admin/printres.tsx: Sheet + sheetParts + printSheet (výsledková listina; části: disciplína bez para skupin, když má závod Para celkově;
  ALL = celkové pořadí s umístěním v disciplínách a body; PARA = para disciplíny + para celkově, každá na vlastní straně), MedalsView + printMedals
  (výběr v localStorage sup.medals; fit() měří oddíl v #printmeasure 186 × 271 mm, řada 12/11/10/9/8 pt s klubem, 8 pt bez klubu, jinak 10 pt
  na více stran). Tisk přes printJsx (printheats.tsx), pojmenovaná stránka @page rs A4 na výšku.
- Server: Results::people + gender; skupiny disciplín mají para (všechny řádky v para kategorii); řádky celkového pořadí nesou parts
  (umístění / stav / body po disciplínách); Results::medals + complete; resultsView vrací org (název organizace) a u lidí pub (souhlas).
- Soukromí: na listině závodník bez souhlasu jen číslem („bez souhlasu se zveřejněním“), bez klubu a státu; ročník, kontakty a poznámky nikdy.
  Tisk medailistů (podklad pro hlasatele) jmény jako v 0.21. List Komplet obsahuje i jména bez souhlasu (export jen pro pořadatele, upozornění v návodu).
- Ops\Sheet::xlsx čte přednostně list „Komplet“ (jako 0.21), jinak první list – export výsledků jde rovnou importovat do závodu mimo aplikaci.
- Logo organizace v záhlaví listiny zatím není (v2 nemá nastavení loga) – záhlaví má název organizace.
- Databáze se nemění. Testy: PHP vysledky (Komplet, Kluby, zpětný import, pub / org / complete), e2e h-verejny-web (listina s anonymizací,
  medailisté po disciplínách, tisk z Web, tabule, tisk).

## 2.9.2 (21. 12. 2026) – trenéři a kluby

- Podle 0.21 Race\Coaches, ClubEntries, ClubApi a klub.js. Migrace 012: club_coaches (účet závodníka × klub z registru, open / active / rejected /
  revoked), club_links (závod × klub, sha256 tokenu, platnost do uzávěrky, nejvýš 120 dní).
- Domain\Coaches (žádost s e-mailem správcům, schválení / zamítnutí s e-mailem trenérovi, odebrání, kontext trenéra, odkazy – vytvoření, přehled,
  zrušení, kontext odkazu, stav přihlašování: odkaz funguje i bez online přihlášky v přípravě a přihláškách do uzávěrky), Domain\ClubEntries
  (závody klubu, přihlášky bez kontaktů, společné platby s QR, soupiska z registru přes EntryToolsApi::roster, přihlášení členů i nových závodníků
  se společným VS klubu, úpravy jen přihlášek podaných klubem (source = club), e-mail závodníkovi, soutěž klubů, výsledky klubu za období).
- ClubApi: racerClub, racerCoachRequest, racerClubRoster / Enter / Entry / Team / Results (auth racer), clubLink* (veřejné s tokenem, záznam změn
  'l:<id>'), coachesList / coachResolve / coachRevoke (správce), clubLinks / clubLinkCreate / clubLinkRevoke (pořadatel). Sloučení klubů přenese
  trenéry a odkazy. Převod: ImportV1::coaches (v převodu i v Doplnit účty a trenéry); skutečná data: 2 trenéři, 2 odkazy
  (oba už zrušené), 2 odkazy na závod, který v datech není, se přeskočí.
- Web: web/web/club.tsx (Můj klub v účtu, stránka klub.php), public/klub.php, admin/accounts.tsx (Trenéři, ClubLinksCard), Nastavení závodu →
  Odkazy pro kluby. Hromadná přihláška klubu ze souboru (0.21.18.8) zatím jen v administraci. Databáze se mění (012). Testy: PHP ucty_treneri (3),
  fixture převodu s trenérem a odkazem, e2e k-ucty (odkaz pro klub).

## 2.9.1 (21. 12. 2026) – účty závodníků

- Podle 0.21 Racers, RacerApi, Mailer a ucet.js. Core\Mailer (smtp / mail / log, heslo sodium secretbox s klíčem z tajemství instalace,
  API mailSettings / mailSave / mailTest, karta E-maily v Nastavení). Migrace 011: racer_accounts (person_id přímo u účtu, unikátní), racer_sessions
  (sha256 tokenu), racer_tokens (sha256, účely setup / verify / login / reset / email), person_changes, persons.photo.
- Domain\Racers (relace cookie sup2r, přihlášení heslem a odkazem, nový účet s potvrzením a napojením / žádostí o propojení / novou osobou,
  nabídka účtu po přihlášce – podepsaný lístek, změna e-mailu, ruční potvrzení správcem, zrušení účtu), Domain\Photos (GD, JPEG, náhled),
  public/foto.php (jen se souhlasem, majiteli nebo správci), public/ucet.php. Kernel: auth 'racer' s vlastním CSRF, záznam změn jako 'r:&lt;id&gt;'.
- RacerApi: racerMe, Login, LinkRequest, LinkUse, TokenCheck, SetPassword, Signup, Verify, EmailConfirm, Offer, Logout; Home, Save, Consent, Photo,
  Change, Password, LogoutAll, Export, Delete, Enter (RegApi::submit s vlastní osobou), EntryEvents, EntryOff; správa racerAccounts, AdminVerify,
  AdminResend, AdminLink, AdminDelete, personChangeResolve. regSubmit vrací lístek offer. Profil (2.9.0) zobrazuje fotku se souhlasem.
- Převod: ImportV1::accounts (v rámci převodu) a runAccounts / API importAccounts (doplnění do převedených dat podle v1_map); skutečná data: 4 účty,
  všechny napojené. Sloučení osob přenese účet a žádosti. Privacy\Fields: photo jen pro pořadatele (ne offline, export, veřejně).
- Web: web/web/account.tsx, odkaz na účet v hlavičce (top.tsx), přihláška z účtu a „Vytvořit účet“ (reg), admin/accounts.tsx (Účty závodníků,
  MailCard), tlačítko v Převodu dat. Databáze se mění (011). Testy: PHP ucty (7), převod s účty ve fixture, e2e k-ucty.

## 2.9.0 (21. 12. 2026) – profily závodníků

- Pokyn: „Jdeme na profily a účty závodníků a účty trenérů.“ Odpovědi: e-maily přes SMTP z Nastavení (heslo šifrovaně, z 0.21 se nepřenáší);
  trenér jako 0.21 (účet závodníka požádá o správu klubu, správce schválí; plus odkaz pro klub bez účtu); převést účty závodníků a trenéry z 0.21;
  pořadí profil → účet → trenér, každá část jako samostatná verze.
- 2.9.0 podle 0.21 Race\Profiles a profile.js: Fed\Profiles (index z konečných potvrzených výsledků se souhlasem ze všech veřejných závodů i mimo
  aplikaci, nadcházející přihlášky se souhlasem, body ze seriálů, osoby spojené přes fed_links, otisk HMAC v adrese, cache po jazycích),
  API publicProfile a publicPeople; web/web/profile.tsx (profil, hledání), záložka Závodníci, odkazy ze jmen (publicRace people.prof, seriály, ranking).
- Fotky přijdou s účtem závodníka (2.9.1). Databáze se nemění. Testy: PHP profily (souhlas, DNS, bez ročníku a kontaktů, hledání, odkazy),
  e2e h-verejny-web (odkaz z výsledků, profil, hledání).

## 2.8.26 (21. 12. 2026) – schéma kol formátu B

- Pokyn: „Když má disciplína nastavený Formát B, tak se schéma kol zobrazí a hned minimalizuje a nedá se pro kategorii vybrat“ (video).
- Příčina: SchemeSheet u formátu B schoval editor kategorie a místo schématu ukázal jen jeden řádek textu.
- Heats::pointsScheme (sloupce bodovaných kol s rozjížďkami, finále podle bodů přes splitFinals s LL, vypadlí, patička) → heatsScheme bscheme.
  Editor kategorie vždy: u B formát, kol, rozj. max, finále, fin. max, LL; přepnutí kategorie na A ukáže plány. Tisk i u B.
- Databáze se nemění. Testy: PHP rozjizdky (schéma B, vlastní kola, kategorie s formátem A), e2e e-rozjizdky (formát B → schéma, kategorie na A).

## 2.8.25 (21. 12. 2026) – formát jako 0.21 se schématem kol

- Pokyn: „Nastavování formátu sprint a technical jako stará verze včetně schématu kol“.
- Podle 0.21 format.js a heats.js scheme(): nový web/admin/format.tsx (FormatBoard, RuleSheet, UnlockSheet, FormatCard, SchemeSheet, SchemeCols, FormatForm);
  heats.tsx ho používá (FormatForm se dál exportuje pro průvodce).
  - Lišta Pravidla pro všechny: okna Start (max., nejméně, přeplnění), Časy, Finále (počet, velikost, LL, nejvíc finále), Průběh (styl, kol před finále, min. jízd) / Vícekolová kvalifikace.
  - Další nastavení po sekcích s náhledem karet z neuložených hodnot (heatsScheme base).
  - Zámek odjetých kategorií (touched): změna pro všechny jim připne dosavadní hodnoty; odemknutí slovem SMAZAT → uložení formátu kategorii nasadí znovu (heatsSeed force).
  - Schéma kol: Planner::toScheme (sloupce, pravidla postupu, vypadlí, LL), plány Doporučený / Alternativy, vlastní počet, vlastní hodnoty kategorie, tisk A4 na šířku.
- Server: HeatsApi heatsScheme (grp, n, neuložené base / over → n, points, cfg, plans + scheme, cur, stored); heatsFormatSave přijímá hmin a tol.
- Databáze se nemění. Testy: PHP rozjizdky (schéma, vlastní počet, náhled nic neuloží), e2e e-rozjizdky (pravidla, karty, schéma, zámek).

## 2.8.24 (21. 12. 2026) – oprava výsledků štafety

- Pokyn: „Štafeta se ve výsledcích nezobrazuje správně“ (snímek: Výsledky v administraci – číslo „–“, jméno „—“).
- Příčina: výsledky štafety odkazují na ID týmu, resultsView a export znaly jen přihlášky (veřejný web týmy doplňoval sám).
- Results::teams – týmy jako „závodníci“ (číslo = člen posledního úseku, název, členové podle pohledu; bez souhlasu #číslo); resultsView (people + team: true)
  a export je doplní. Jméno týmu v administraci neotevírá přihlášku (Racer bez id) – výsledky i měření štafety.
- Databáze se nemění. Test: e2e f-harmonogram (výsledky štafety v administraci: číslo, název, členové).

## 2.8.23 (21. 12. 2026) – štafeta v administraci, oprava harmonogramu

- Pokyn 1: „V harmonogramu se v rozbaleném nastavení hodnoty nemění když přepínám sprint a technical“ – ScheduleView držel stav formuláře z první
  disciplíny; ScheduleTab ho teď vykresluje s key = disciplína (S / T), takže se formulář, kola okruhu i přetahování načtou znovu.
- Pokyn 2: „Stejně jako long i štafetu je potřeba mít možnost odstartovat a zaznamenat dojezdy v administraci“ – relay.tsx RelayTiming: karta Měření
  s LdControl (2.8.20) nad událostí štafety z timingState (obnovení po 5 s); řádky = týmy (číslo týmu = člen posledního úseku). Server beze změny.
- Databáze se nemění. Testy e2e f-harmonogram: přepnutí S / T, štafeta v administraci (start, cíl číslem, ukončení s DNF).

## 2.8.22 (21. 12. 2026) – harmonogram s přetahováním

- Pokyn: „V harmonogramu DnD přesouvání rozjížděk jako stará verze místo šipek“.
- Podle 0.21 schedule.js (sortDrag, dropOk): web/admin/sortdrag.ts – přetažení za úchyt [data-grip] pointer events (myš, prst, pero), čára cíle,
  neplatné místo červeně s důvodem (před odjeté jízdy nic; kola kategorie za sebou), posun stránky u okraje; puštění = scheduleOrder place (uid, before).
  Klávesnice: šipky na úchytu = move ±1. Odjeté jízdy mají 🔒 místo úchytu. Pořadí kategorií v nastavení harmonogramu také přetažením.
- Server beze změny (place a kontrola pořadí už byly). Databáze se nemění. Test: e2e f-harmonogram (klávesnice na úchytu, přetažení myší).

## 2.8.21 (21. 12. 2026) – para long samostatně

- Pokyn: „Pokud je závod Para, už se nám tam zase míchá para long do normálního longu. Para v takovém závodě jede úplně samostatně s vlastním ukončením
  i startem. Pokud závod para není, je to teď ok.“
- Ld::project: části disciplíny – řádek, vlna i čas bez čísla mají part ('main' | 'para'; para jen při para_wave 'own'); close / reopen s data.part
  ukončí / otevřou jen svou část (bez části celou disciplínu – starší data); parts = {main, para}; closed = všechny části ukončené; cíl číslem s data.part
  hledá jen ve své části; start vlny hlídá ukončení své části. Results: kategorie je kompletní podle ukončení své části.
- web/shared/ldpart.ts (hasParts, ldPart, partData): administrace – záložka Long distance jen hlavní část (+ odkaz do Para), Para → Long distance
  vlastní LdControl part 'para' (obnovení po 5 s); mobilní časomíra – pohledy Long distance a Para přes ldPart, cíl / Dojezd / ukončení nesou part.
- Databáze se nemění. Testy: PHP casomira (části, ukončení zvlášť, cíl číslem v cizí části, reopen jen para), e2e d-casomira (para závod v administraci).

## 2.8.20 (21. 12. 2026) – long distance v administraci

- Pokyn: „Long distance v administraci mít možnost odstartovat i zapsat dojezdy jako ve staré verzi (aby se závod dal obsloužit i bez telefonu)“.
- Podle 0.21 ld.js: web/admin/ldcontrol.tsx (LdControl) v záložce Long distance místo dosavadní tabulky výsledků; vlny sbalené (⚙ Vlny, otevřené do startu).
  Karty vln (▶ Start s potvrzením, stopky do posledního dojezdu, ✎ čas startu = start_edit, ✕ zrušení = start_cancel), cíl číslem (finish no, sets []),
  Jen čas (finish bez čísla), volba při víc stejných číslech (assign), poslední dojezd ↶ (time ms null) ⇄ (swap) ⚠, časy bez čísla (assign / free_delete),
  výsledky po kategoriích s 🏁 (finish entrant) a Upravit (time / status / penalty add|set / swap), Ukončit / Znovu otevřít (close / reopen).
- Stejné události jako mobilní časomíra (TimingApi::timingPush, zařízení „admin“ → potvrzené); obnovení stavu po 5 s. Server beze změny.
- Databáze se nemění. Test: e2e – start, cíl číslem, jen čas a přiřazení, 🏁 v řádku, penalizace, DNF, ukončení, veřejně hned.

## 2.8.19 (21. 12. 2026) – startovní listina, zvýraznění rozjížděk

- Pokyny: „Tisk startovní listiny jako stará verze“; „Orámovat aktuální rozjížďku a odjeté výrazněji barevně odlišit (tmavší pozadí?)“.
- Startovní listina podle 0.21 (race.js startListDialog / startListClubs / startListDiscs, 0.18.32): web/admin/startlist.tsx, tisk přes printJsx (A4 na výšku).
  Pro kluby: klub na stránce, abecedně, s platbou a K doplacení + VS; po disciplínách: skupiny podle pořadí kategorií (prone podle pohlaví), podle čísla,
  LD po skutečných vlnách z časomíry (timingState – i para podle druhu závodu), sloupce Start / Cíl. Místo stavu Chyba z 0.21 volba „I přihlášky ke kontrole“.
  Správce federace bez přiřazení: bez platby. Veřejná startovka (zavod.php?print=start) zůstává ve Výsledky → Web, tabule, tisk.
- Zvýraznění: aktuální = spuštěná a nedojetá, jinak první nedojetá podle harmonogramu (karta .cur – rámeček 3 px a štítek Na řadě / Jede);
  odjeté tmavší pozadí (karta .done, harmonogram tr.sch-done, fronta zápisu .ze-qi.done); harmonogram – aktuální řádek orámovaný (Schedule live).
- Databáze se nemění. Testy: e2e – listina pro kluby (stránky, k doplacení) a po disciplínách; karta odjeté a aktuální rozjížďky.

## 2.8.18 (21. 12. 2026) – platby jako 0.21

- Pokyn: „Platby - QR kódy, společné platby a vše okolo jako stará verze“.
- Podle 0.21 (race.js tabPayments / payDialog / payBulk / payMany / printReceipts, tools.js paymentsHtml): QR okno se sdílením (PNG z canvasu,
  schránka, Web Share), volba jedním převodem / každý zvlášť, společný VS (EntryToolsApi::clubVs – předčíslí + 9 + pořadí), zrušení společné,
  hromadně zaplaceno s úhradou a datem, potvrzení o zaplacení (A4 na výšku, jedno na platbu), přehled plateb, okno po přidání závodníka (0.21.18.16).
- Společná platba ve v2 = víc aktivních přihlášek se stejným VS (vs_eff); ukládá se do entries.vs (jako převedené z 0.21), bez nového sloupce.
- Server: Api/PayApi.php – payInfo (skupiny podle VS, nezaplacená částka, Fees::payInfo; vynechané s důvodem: zaplaceno, bez startovného, Kč i €),
  paySharedSet (on: společný VS, kontrola jedné měny; off: vlastní VS pryč u sdílených). entriesBulk paid + at (datum platby).
- Web: web/admin/payments.tsx (PaySheet, QrSvg, printReceipts, printPayments), printheats.tsx printJsx (společná tisková oblast).
- Neděláme: e-mail s platebními údaji (e-maily ve v2 zatím nejsou), skutečný VS příchozí platby (paid_vs z 0.21 se při převodu propsal do VS).
- Databáze se nemění. Testy: PHP prihlasovani (payInfo, společná platba, datum, zrušení), e2e – QR, jedním převodem, zaplaceno, potvrzení, přehled, okno po přidání.

## 2.8.17 (21. 12. 2026) – jednotný zápis výsledků a potvrzení

- Pokyn: „Jak by vypadal jednotný zápis výsledků?“ → grafický návrh → odpovědi: 1. navíc ke stávajícím oknům, 2. i long distance,
  3. výsledky z časomíry potvrdit, než se zveřejní.
- Výsledky → Zápis (#race/<id>/results/zapis, web/admin/resentry.tsx): fronta = rozjížďky všech heats disciplín (S, T, PS, PT, para jízdy) po
  disciplínách v pořadí harmonogramu, pak vlny LD; panel rozjížďky = pole Dojezd (čísla, čas za číslem), klepání, stav, čas, Uložit a další jízda
  (pushResults – zařízení admin); panel LD = start vlny z papíru (událost start s časem dneška), číslo + čas na trati (události time), oprava času,
  penalizace a stavu v řádku, potvrzení jednotlivě / celé vlny.
- Potvrzení (app/src/Domain/Confirm.php): nová událost confirm (rozjížďka: start_id; LD: data.ids), jen z přihlášené relace uživatele (PIN odmítnut).
  Změnové události (rozjížďky tap / hstatus / result / hcancel; LD finish / assign / time / status / penalty / swap; void podle odkazu) ze zařízení
  „admin“ s přihlášeným uživatelem jsou potvrzené samy. Stav: heatsState starts[].conf, timingState rows[].conf = '' | 'ok' | 'wait'.
- Veřejný web (PublicApi::data → Confirm::$public): Heats::project a Ld::project vynechají změny po posledním potvrzení daného cíle (rozjížďka /
  závodník) → veřejně poslední potvrzený stav. Platí při settings.results.confirm ≠ false (výchozí ano, Nastavení → Výsledky) a stavu závodu
  příprava / přihlášky / probíhá; proběhlé a archivované závody beze změny (převedené výsledky z 0.21 jsou vidět dál). Štafeta mimo.
  Export, administrace, seriály a ranking počítají ze všech výsledků.
- Databáze se nemění (nový typ události v tabulce events). Testy: PHP potvrzeni_test (LD, rozjížďka, vypnutí, proběhlý závod, PIN),
  e2e – zápis čísly, potvrzení časomíry, LD z papíru, potvrzení na veřejném webu.

## 2.8.16 (21. 12. 2026) – tisk rozjížděk

- Pokyn: „Nejdřív tisk rozjížděk jako ve staré verzi. Každá na jednu A4 a vybrat všechny nebo nedojeté nebo konkrétní rozjížďku.“
- Podle 0.21 (heats.js printDialog / printHeats): list A4 na šířku, nahoře název závodu, nadpis „č. pořadí · disciplína · kategorie · rozjížďka · start čas“,
  tabulka Pozice / Číslo (v barvě sady) / Jméno (LL) / Klub / Pořadí v cíli; velikost písma podle počtu závodníků (≤6: 20 pt … >10: 12 pt), řádky 13 mm.
  Navíc: sloupec Čas u rozjížděk s měřením, volba jedné rozjížďky v okně a ikona 🖨 na kartě rozjížďky.
- Rozjížďky obou variant disciplíny (např. Sprint i Prone sprint) v pořadí harmonogramu; plánované (nenasazené) se netisknou.
- Technicky: web/admin/printheats.tsx – Preact render do #printarea, body.printing skryje zbytek stránky, pojmenovaná stránka @page heats (na šířku
  jen pro tento tisk, ostatní tisky administrace zůstávají na výšku). Bez kontaktů a poznámek.
- Databáze se nemění. Test: e2e rozjížďky – počty v okně, jen nedojeté, jedna rozjížďka, ikona na kartě.

## 2.8.15 (21. 12. 2026) – průvodce nastavením závodu

- Pokyn: „Pokračuj podle plánu“ – z řádku plánu „Výsledky a nastavení jako v 0.21“ je v této verzi průvodce nastavením nového závodu
  (jako wizard.js v 0.21); jednotný zápis výsledků a nastavení po sekcích s jedním Uložit přijdou v dalších verzích (Na řadě a tisk už rozjížďky mají).
- Kroky a texty jako 0.21: Závod 🏁 (včetně disciplín), Rozjížďky 🏆 (jen S/T/PS/PT), Long distance 🌊 (jen L/PL), Startovné 💳, Přihlášky ✍,
  Hotovo ✅. Každý krok používá stávající editor (RaceForm, FormatForm, WavesEditor, RegSettings part="fees"/"reg"), takže se nic neduplikuje;
  „Uložit a pokračovat“ uloží a přejde dál, Přeskočit / Zpět, krok drží sessionStorage.
- Vlny LD jdou nastavit před přihláškami: Ld::project vrací cat_waves (vlny všech kategorií disciplíny, i bez závodníků; para podle druhu závodu).
  Editor vln je teď samostatná komponenta WavesEditor (stejná v záložce Long distance i v průvodci).
- Hotovo: chybějící údaje (disciplíny, ceník, číslo účtu při platbě převodem, správce osobních údajů při online přihláškách) s odkazem na krok;
  stav online přihlášek z raceOverview; Otevřít přihlášky = stav závodu Přihlášky (raceUpdate se stávajícími údaji), když jsou online přihlášky vypnuté,
  vede na krok Přihlášky; odkazy na web a přihlášku s Kopírovat; den závodu – harmonogram, PINy (Long distance), pořadatelé.
- Po založení závodu administrace otevře #race/<id>/settings/wizard; v Nastavení je Průvodce první položka.
- Databáze se nemění. Testy: PHP casomira (cat_waves), e2e – průchod průvodcem (formát, vlna, GDPR, otevření přihlášek, odkaz na chybějící krok).

## 2.8.14 (21. 12. 2026) – zvuk a Dojezd přes celé okno

- Pokyn: „U stisknutí "Dojezd" přehraj přiložený zvuk. Tlačítko "Dojezd" udělej ve velkém stavu přes celé okno (bude tam jen přepínač
  zpět na malé), aby se časoměřič nemusel koukat, kam kliká a sledoval dojezdy“ (air_horn_03.wav, 0,3 s, 44,1 kHz mono).
- Zvuk: web/static/sounds/finish.wav; web/shared/sound.ts – Web Audio (dekódovaný buffer, každé klepnutí vlastní zdroj → rychlé dojezdy
  zazní všechny bez zpoždění), náhradně <audio>; přednačtení při otevření časomíry / Para. Hraje mobil i administrace.
- Velký Dojezd: překryv position: fixed přes celé okno (z-index pod odpočtem startu a štítem proti prokliknutí), uvnitř jediné tlačítko
  (DOJEZD, další místo / čas jízdy, poslední čas, stopky a název jízdy) a v rohu ⇲ Malé. Administrace stejně (pa-finfs).
- Test: e2e – překryv zabírá celé okno, klepnutí zapíše čas, ⇲ Malé překryv zavře.

## 2.8.13 (21. 12. 2026) – velké tlačítko Dojezd

- Pokyn: „aby mohl časoměřič snadno zaznamenávat časy v rozjížďkách je potřeba tlačítko Čas bez čísla (Přejmenuj na Dojezd) zvětšit jako
  tlačítko start. Asi by tam měl být přepínač mezi jeho malou a velkou verzí. Ukaž mi návrh“ → návrh → „1. Začni malé a přepne 2. ano (i administrace)“.
- Mobil: signál bigFin (localStorage sup2-th-bigfin), přepínač #th-fsize v řádku stopek; velká verze min. max(170 px, 34 % výšky),
  text DOJEZD + „klepnutí = čas N. místa“ (para: čas jízdy) + poslední čas. Zápis při pointerdown (přesnost), následný click se 1,5 s
  ignoruje (klávesnice jde přes click), vibrace 30 ms a záblesk tlačítka.
- Administrace (Para): stejný název, přepínač #pa-fsize (localStorage sup2-pa-bigfin), velká verze 150 px.
- Test: e2e rozjížďky (přepnutí, skutečné klepnutí = jeden čas, text dalšího místa, přepnutí zpět).

## 2.8.12 (21. 12. 2026) – vlny para, zrušení startu

- Pokyn: „Při zrušení startu smaž časy bez čísla. Pokud je závod Para, tak se para kategorie nepočítá do vln normálního longu a má svůj
  start. Teď se to míchá dohromady. Pokud je závod normální (ne para), tak se para taky nepřiděluje vlna zvlášť, ale patří pod sport.“
- Ld::effWaves (skutečné vlny kategorií): para závod s long distance → para kategorie, které sdílí vlnu s přihlášenými závodníky jiných
  kategorií, dostanou vlastní vlnu max(vlny ostatních) + 1; běžný závod → ParaSup ve vlně Sportu téhož pohlaví (kategorie s kódem Sport).
  Ochrana proběhlých závodů: když para závodníci už mají zápis (finish / time / status / assign) v odstartované dosavadní vlně a nová
  vlna nestartovala, platí dosavadní vlna. Ověřeno na převedených datech: proběhlé závody beze změny, JBC 2027 para → vlna 4.
  Časomíra a administrace dostávají para_wave ('own' | 'sport'); v Long distance → Vlny se pro para kategorie vlna nevolí (popis).
- Zrušení startu: mobil (rozjížďka) smaže rozpracované pořadí i časy bez čísla; administrace Para smaže časy bez čísla po zrušeném startu
  (pokud nemohou patřit jiné běžící rozjížďce); long distance (Ld::project start_cancel) smaže časy bez čísla po startu, které nemohou
  patřit jiné jedoucí vlně (ta odstartovala před nimi).
- Testy: casomira_test (vlny para v obou druzích závodu, ochrana proběhlého závodu, zrušení startu a časy bez čísla), e2e rozjížďky.

## 2.8.11 (21. 12. 2026) – hromadné přiřazení časů

- Pokyn: „U rozjížděk, kde jsou rozdíly malé a časoměřič většinou všechny průjezdy naťuká jen jako čas bez čísla by bylo fajn zrychlit
  přiřazení… zapnu „Přiřadit časy“ a jak klikám na závodníky, tak se jim od prvního přiřazují zaznamenané časy. Ukaž mi návrh“ → návrh
  → „1. Časoměřič časy smaže. Nechat ho mazat časy i v režimu přiřazování 2. Ano nechat (Čas bez čísla) 3. dle doporučení (i administrace)“.
- Mobil: stav bulk + hist (free, závodník, okamžik); další čas = první nepřiřazený v pořadí dojezdu (para: nejdřívější); Vrátit poslední
  vrátí čas na původní místo; režim končí Hotovo, přiřazením posledního času nebo smazáním posledního. Seznam závodníků se nepřeskupuje.
- Administrace (Para): Cíl v režimu odešle tap s okamžikem nejstaršího času; Vrátit poslední = událost void na ten tap + čas zpět do štítků.
- Test: e2e rozjížďky (3 časy, přiřazení 22 a 24, vrácení, 21, smazání posledního → režim skončí).

## 2.8.10 (21. 12. 2026) – čas bez čísla v rozjížďkách

- Pokyn: „U rozjížděk s měřením času v mobilní časomíře také přidej tlačítko na zaznamenání času bez čísla s přiřazením čísla později.
  Ukaž mi návrh“ → návrh (3 stavy obrazovky) → „1. dle doporučení 2. Zeptat a zahodit, jen pokud všichni mají čas 3. všude stejné“.
- Rozhodnutí: čas bez čísla drží místo v dojezdu podle okamžiku klepnutí; přiřazením závodník převezme místo i čas. Uložit
  s nepřiřazeným časem jen, když má výsledek (místo / čas / stav) každý závodník rozjížďky – pak potvrzení a zahození; jinak
  hláška „Přiřaďte čísla…“. Para jízda: čas bez čísla nemá místo, přiřazením se zapíše čas jízdy.
- Mobil (web/timing/heats.tsx): rozpracovaná rozjížďka má fr (id → okamžik podle hodin serveru), v order položky „fr:…“; štítky
  v řádku Dojezd, výběr → pruh s Zrušit výběr / Smazat čas, kandidáti čárkovaně. Zpět a Vymazat počítají s časy bez čísla.
- Administrace (Závod → Para): tlačítko u měření, štítky v prohlížeči (localStorage podle závodu a disciplíny); přiřazení = událost
  tap s původním okamžikem (at_raw), server spočte čas od startu rozjížďky; čas před startem rozjížďky se odmítne. Když všichni
  dojeli a zbyly časy, pruh s Zahodit. Zápis výsledků Sprintu / Technicalu v administraci stopky nemá – tam se nemění.
- Bez změny serveru a databáze. Test: e2e rozjížďky (čas bez čísla → zablokované uložení → přiřazení → smazání).

## 2.8.9 (21. 12. 2026) – stará ikona časomíry

- Pokyn: „časomíra má po nainstalování stále starou ikonu (public/assets/icons/icon-8.png)“.
- Příčina: FTP nahrání nemaže staré soubory (icon-192/512.png zůstaly) a manifest.webmanifest neměl Cache-Control – prohlížeč ho
  podle Last-Modified heuristicky držel v mezipaměti (i přes service worker, který volal fetch bez cache: 'no-cache'), takže instalace
  použila starý manifest se starými ikonami.
- Oprava: .htaccess posílá u *.webmanifest Cache-Control: no-cache; odkazy na manifest a ikony v hlavičce mají ?v=APP_VERSION, ikony
  v manifestech ?v=2.8.9 (při změně ikon zvýšit); service worker stahuje manifest s cache: 'no-cache', mezipaměť sup2-tm-v3.
  Maintenance::cleanup() při Zkontrolovat a ukončit smaže v public/assets/icons vše kromě admin-* a timing-* (kontrola Zastaralé soubory).
- Ověřeno na Apachi (kořen webu = složka aplikace): 2.8.8 + podvržené icon-8.png, nahrání 2.8.9, údržba → staré ikony smazány,
  hlavičky manifestů no-cache. Test v provoz_test.

## 2.8.8 (21. 12. 2026) – ikony aplikací

- Pokyn: „tady máš ikony pro instalaci PWA aplikace. První je pro administraci a druhá pro mobilní časomíru“ (dva obrázky 1024 px,
  zaoblený čtverec na bílém pozadí).
- Rozhodnutí: z obrázku se vyřízne zaoblený čtverec → ikona *any* s průhlednými rohy (32, 192, 512 px), plná ikona *maskable*
  (192, 512 px; obsah zmenšený do bezpečné zóny 80 %, podklad dopočtený přechodem barev rohů, aby nevznikl šev) a čtverec pro iPhone
  (180 px, iOS si rohy zaoblí sám). Soubory web/static/icons/admin-* a timing-* (jen v zipu), staré icon-192/512 odstraněny.
- Administrace má vlastní manifest administrace.webmanifest (id „administrace“), časomíra manifest.webmanifest (id „casomira.php“) –
  obě se instalují jako samostatné aplikace. Administrace registruje týž service worker (ukládá jen časomíru); verze mezipaměti sup2-tm-v2.
  .htaccess povoluje všechny *.webmanifest. Ověřeno v Chromu (Page.getInstallabilityErrors bez chyb pro obě stránky).

## 2.8.7 (21. 12. 2026) – oprava prokliknutí po startu

- Pokyn: „V mobilní časomíře máme stejný problém, jako jsme řešili ve staré verzi. Po startu rozjížďky nebo vlny kliknutím na tlačítko start
  se zároveň stiskne i skryté tlačítko v místě kliknutí pod tlačítkem start.“
- Příčina: START odpaluje už při dotyku (pointerdown, kvůli přesnosti času), odpočet zmizí a click vzniklý zvednutím prstu dopadne na prvek,
  který se pod prstem mezitím objevil (u rozjížďky závodník – zapsal se jako první v cíli).
- Rozhodnutí (jako 0.21.54): clickShield() v web/timing/common.tsx – neviditelná vrstva přes obrazovku spolkne pointerup / touchend / click
  a zmizí 450 ms po zvednutí prstu (nejpozději za 3 s). Tlačítko START reaguje i na click (klávesnice), dvojí odpálení hlídá příznak.
- Test: e2e časomíry a rozjížděk klepou skutečným dotykem (page.tap); bez štítu test rozjížděk selže (označený závodník), se štítem projde.

## 2.8.6 (21. 12. 2026) – para závod jako 0.21

- Pokyn: „Pokračuj“ (podle plánu: Para a výsledky jako v 0.21). Rozděleno: 2.8.6 = para závod, zbytek (jednotný zápis výsledků,
  Na řadě, nastavení po sekcích, průvodce novým závodem) do 2.8.7.
- Rozhodnutí: záložka Para (web/admin/para.tsx) staví na stávajícím modelu rozjížděk (skupina „para“, para_run) a událostech časomíry
  (hstart / tap / hcancel / result) – nic nového v databázi. Měření v administraci posílá události jako telefon (zařízení „admin“,
  posun hodin podle serveru). Zápis času nebo stavu v tabulce = událost result celé rozjížďky (pořadí podle času).
  Para závody nasazené před 0.21.9 (jízdy po kategoriích) se zobrazí po skupinách.
- Nastavení → Para: dosud chybělo jakékoli rozhraní pro paraCfgSave – doplněno (hodnocení, disciplíny, jízdy, faktory s výchozími hodnotami).
- Oprava (Heats): u časované para jízdy je měření času vždy zapnuté – dřív se při formátu bez časů (např. Sprint B převedený z 0.21)
  klepnutím zapsalo jen pořadí bez času. Regresní test v rozjizdky_test.

## 2.8.5 (21. 12. 2026) – parametry kvality pole

- Pokyn: „V editaci seriálu, body podle kvality rozbalovací (výchozí sbaleno) a i s křivkou a popisem jako stará verze.“
- Rozhodnutí: společná komponenta FqFields (seriál i ⚙ Nastavení rankingu) jako sbalitelný blok details: vzorec s popisem,
  tabulka Kategorie × Základ / Bonus / Strop, Počet nejlepších závodníků, Strmost p s nápovědou, náhled křivky Open
  (čárkovaně lineární průběh pro srovnání, hodnoty pro x = 0,25 / 0,5 / 0,75) a upozornění, že změna přepočítá i proběhlé závody
  (u nového seriálu se neukazuje). Strmost se omezuje na 1–3 jako v 0.21. Databáze se nemění.

## 2.8.4 (21. 12. 2026) – adresy

- Pokyn: „Na hlavní adrese (suprace.tomh.cz) by měl být veřejný web a administrace na /administrace.“
- Rozhodnutí: index.php = veřejný web (zavod.php), administrace.php + RewriteRule ^administrace/?$ v public/.htaccess (s lomítkem na konci
  přesměrování bez něj kvůli relativním adresám), public/router.php pro vestavěný server PHP (notebook, testy). Před instalací hlavní adresa
  → administrace. Staré odkazy s #race/… apod. přesměruje veřejný web do administrace. Ověřeno na Apache s kořenem webu = složka aplikace.
## 2.8.3 (21. 12. 2026) – body podle kvality startovního pole

- Pokyn: „Doplň Body podle kvality startovního pole. Nečitelná pole v provozu viz obrázek.“
- Doplněno podle 0.21 (fed.js fqTable, web.js fqCard, cal.js fqBox): rozpis výpočtu v okně Body závodu v seriálu, volba pevně / podle
  kvality pole u závodu mimo aplikaci, karta na veřejném webu (Přihlášení), karta v přehledu závodu, řádek v kalendáři. Jména v rozpisu
  Příjmení Jméno. Oprava FieldQuality (mapa spojení osob z čerstvého výpočtu rankingu jako objekt). Kódy v Provozu barvami motivu.
## 2.8.2 (21. 12. 2026) – provoz

- Pokyn: „cron a zálohy databáze, detailnější stránka provozu jako ve staré verzi“.
- Převzato z 0.21 (Ops\Backup, Ops\Cron, OpsApi, ops.js): dlaždice, karta Aktualizace verze (3 kroky, záloha při zapnutí, varování
  při závodu / aktivní časomíře, automatický konec 2 h, prodloužení, Zkontrolovat a ukončit), Stav, Plánované úlohy (cron.php?key,
  app/cli.php cron, náhradní spouštění 1× za hodinu, v den závodu bez denních úloh), Zálohy (druhy, rotace 14, obnova s potvrzením),
  Exporty, Chybový log.
- Rozdíly proti 0.21: údržba ve v2 dál jen zastaví zápisy (veřejný web běží), nemá ohlášení předem na webu; plánované úlohy nemají
  e-maily a upozornění (v2 je zatím nemá), úklid fotek ani přenos závodníků do jiné instalace. Obnova ponechá přihlášení. Záloha se
  dělá sama i před každou migrací databáze (živá databáze s daty). Chyby serveru API se zapisují do DATA_DIR/error.log.
## 2.8.1 (21. 12. 2026) – přístup správce do závodu

- Pokyn: „V administraci závodu bude všechno jen pořadatel. Admin, pokud není zároveň pořadatel, vidí jen ke čtení registraci bez startovného
  a plateb a výsledky.“ Upřesnění: „Jako stará verze.“
- Rozhodnutí (podle 0.21.31 `Ctx::fedViewer`): `Auth::canRace` = jen přiřazení v user_races (i správce), u závodů mimo aplikaci správce.
  Správce bez přiřazení: lišta Registrace / Výsledky / Nastavení (jen Pořadatelé), pruh „Stát se pořadatelem“; registrace bez e-mailu,
  telefonu, poznámek, členského čísla, startovného a plateb; v údajích závodu chybí fees, gdpr a privacy_text. Kdo závod založí, je jeho
  pořadatelem (v 0.21 vybíral správce pořadatele přímo ve formuláři). Seznam pořadatelů a úkol „závod bez pořadatele“ počítají i správce.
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

## 2.7.3 (20. 12. 2026) – časomíra jako 0.21

- Pokyn: „S tím sjednocováním jsme to trochu přehnali. V mobilní časomíře by měl mít sekci Start-Cíl-Výsledky jen Long, kde to dává smysl,
  jelikož startuje několik vln. U rozjížděk určitě zachovat původní zobrazení jako seznam a ne dlaždice s původní funkcionalitou. A i v administraci
  zapisování výsledků rozjížďky klikáním.“
- Upřesnění: „V mobilní časomíře pro rozjížďky stejné rozhraní jako stará verze, to samé pro long. Štafety jsou velmi zjednodušený long (jedna vlna),
  může mít stejné rozhraní jako long. Para long je taky jako long a para rozjížďky ve své podstatě taky, ale potřebují rozhraní rozjížďky bez
  přepínání záložek, protože sprint může být velmi krátký.“ „I vizuálně se inspiruj starou verzí.“
- Rozhodnutí: pohledy z titulku jako 0.21 (⏱ Long, 🔁 Štafeta, 🏁 Rozjížďky, ♿ Para); rozjížďky = výběr jízdy + ▶ Na řadě + seznam
  (klepání v pořadí, stav DNS → DNF → DSQ, Zpět / Vymazat / Uložit výsledky – celá rozjížďka jednou událostí result); para časované jízdy =
  totéž, klepnutí zapíše čas jízdy; long / štafeta / para long = Start – Cíl – Výsledky (123 / Abc, akce u posledního dojezdu, penalizace s důvodem).
  Vzhled: ostré hrany, zvýraznění světle modrou (--hl), černé aktivní prvky jako 0.21.
- Rozpracováno z 2.8.0 a dodáno: skutečný způsob úhrady (entries.paid_how, migrace 009), redukované pořadí podle státu (administrace, veřejný web
  – data, export), para celkově, společné para jízdy mužů a žen v para závodě (Domain\Para, nastavení settings.para má přednost před v1).

## 2.7.2 (20. 12. 2026) – jednotné rozhraní

- Pokyn: „GUI staré verze bylo více méně OK, ale místy nekonzistentní. V nové ho to chce zachovat a sloučit funkcionalitu, aby se mezi
  jednotlivými částmi nelišila a reflektovala novou datovou strukturu.“ Plán v bodech 1–5 schválen („podle plánu“).
- Pokyn: „Přidej, aby se vyhledávání na veřejném webu chovalo jako v administraci a hledalo bez ohledu na háčky a čárky.“
- Rozhodnutí: pořadí jmen „dle doporučení“ = **Příjmení Jméno všude** (administrace, veřejný web, seriály, ranking, exporty jmen z federace);
  interně se osoba dál páruje podle „Jméno Příjmení“ (import výsledků mimo aplikaci).
- Jednotné prvky (`web/admin/kit.tsx`): přepínač pohledů `Seg` (čipy jen pro vícenásobný výběr ve formulářích), závodník `Racer`
  (klik = karta přihlášky v celém závodě), štítky `ResFlag` / `ResStatus` / `EntryStatus`, `statusBadge` pro stav závodu.
  Společné hledání `web/shared/search.ts` (bez diakritiky, číslo = přesná shoda startovního čísla).
- Přesun v rozjížďkách tlačítkem ⇄ (klik na jméno otevírá přihlášku). Výsledky s filtrem kategorie.
- Do 2.8.0 zbývá: jednotný zápis výsledků / „Na řadě“ / tisk a export, nastavení po sekcích s jedním Uložit, Para jako 0.21,
  redukovaný národní ranking, skutečný způsob úhrady.

## 2.7.1 (20. 12. 2026) – rozjížďky a formát jako 0.21

- Pokyn: „Vycentruj pohled jako v minulé verzi (navigace vlevo jak je a data na střed okna). V rozjížďkách změň pohled jako v minulé verzi,
  zobrazit všechny kategorie a podle harmonogramu. Nastavování formátu jako v minulé verzi.“
- Rozhodnutí: obsah max. 1280 px uprostřed; Sprint / Technical s přepínačem Rozjížďky | Formát; Rozjížďky po kategoriích (sloupce kol,
  plánovaná kola z harmonogramu) a podle harmonogramu; Formát = pruh „Pravidla pro všechny“ (rozbalovací volby) + další nastavení + karty
  kategorií (schéma, plán, finále, LL, vlastní nastavení). Model formátu zůstává z v2 (A vyřazovací / B bodovaná kola), volby 0.21
  „vícekolová kvalifikace“ odpovídá výběr plánu (počet kol).

## 2.7.0 (20. 12. 2026) – rozhraní administrace a soutěž klubů

- Pokyn: „Pojďme UI nové verze dostat na úroveň původní verze a dál. Správa federace / Správa závodu. Graficky zajímavější (ne nutně kopie
  původní verze). Správa závodu rozdělena jako v předchozí verzi (Registrace, Sprint, Technical, Long distance, Para, Harmonogram, Štafeta,
  Soutěž klubů, Výsledky, Nastavení). Platby asi integrovat do Registrace.“
- Předtím (dotaz „Co použití Laravel?“): doporučeno nepřecházet – přepis bez přínosu pro uživatele, FTP hosting, notebook offline, vrstva soukromí.
- Rozhodnutí:
  - **Dvě etapy:** 2.7.0 rozhraní + soutěž klubů, 2.8.0 para závod a výsledky (redukované pořadí, způsob úhrady) jako v 0.21.
  - **Vzhled:** tmavá horní lišta, lišta ikon vlevo (na telefonu dole), nadpisy úzkým písmem verzálkami (Barlow Condensed), čísla neproporcionálním
    (JetBrains Mono); písma přibalená (fungují offline, CSP bez data: URL), jen latinka.
  - **Platby** jsou pohled uvnitř Registrace (přepínač Přihlášky / Platby), ne samostatná položka.
  - **Údržba** a převod dat v novém **Provozu** (Přehled federace je rozcestník).
  - **Soutěž klubů:** pravidla 0.21 beze změny (ověřeno na skutečných datech JBC SUP Race 2027 – soupisky i body všech šesti klubů sedí s 0.21).
    Nominace = entries.cup_club_id (klub osoby); převod z 0.21 (cteam → team_name → cup_club_id, jen když klíč odpovídá klubu osoby).
    Veřejně jen kluby a body (bez jmen). Odkaz pro klub (soupiska trenérem) přijde s trenéry.
  - Adresy zůstávají (veřejný kalendář na zavod.php, administrace na index.php).

## 2.6.0 (20. 12. 2026) – federace

- Pokyn: „Nejprve doděláme správu federace. Seriály, ranking, bodovací systémy, ...“
- Rozhodnutí (odpovědi uživatele):
  - **Rozsah:** seriály + bodovací systémy, ranking, závody mimo aplikaci, rozcestník a kalendář federace.
  - **Pravidla:** převzít 1:1 z 0.21 (ověřeno na skutečných datech – body všech seriálů ČP 2024–2027 i ranking sedí do bodu).
  - **Převod:** všechna data federace (seriály, zařazení a body vítěze, bodovací systémy, nastavení a zařazení rankingu, počáteční ranking,
    závody mimo aplikaci s výsledky a historií importů, ruční spojení osob, nasazení přihlášek a jeho původ).
  - **Žádosti závodníků:** jen převést uložené; formulář přijde s účty závodníků.
- Rozdíly proti 0.21:
  - Osoba ve výsledcích = záznam v evidenci osob (u importu se napojí podle čísla, jména a roku, jinak vznikne nová); „Spojit“ osoby sloučí,
    nejde-li to (dva členové, přihlášky na stejný závod), jen je spojí pro seriály a ranking.
  - Para seriál boduje i long distance para závodu v aplikaci (0.21 tam kvůli chybě body nedala).
  - Skrytý závod (races.hidden) místo stavu „skrytý“.

## 2.5.0 (20. 12. 2026) – veřejný web a výstupy

- Pokyn: „pokračuj“ – etapa 2.5 podle plánu.
- Rozhodnutí (vychází z 0.21):
  - **Web závodu** `zavod.php?z=<zkratka>`: záložky Přihlášení, Rozjížďky (podle harmonogramu, zvýrazněná další jízda), Long distance živě,
    Výsledky (disciplíny, podkategorie, celkové pořadí, KONEČNÉ / PRŮBĚŽNÉ); hledání, sledování závodníků (★, v prohlížeči), obnova po 20 s,
    CZ/EN, `&embed=1` pro vložení do jiného webu. Seznam závodů `zavod.php`. Závod ve fázi Příprava není veřejný.
  - **Tabule** `tabule.php?z=…&d=S|T|L…` (1920×1080): na vodě, na řadě, právě dojeto, střídání výsledků; u LD vlny s časem a poslední v cíli; QR na web.
  - **Tisk** z webu (`&print=results|start|medals`, A4). **Export** Excel (vlastní zápis XLSX bez knihoven) a CSV – s ročníkem, bez kontaktů.
  - **Kalendář** `ics.php` (odběr všech závodů) a `ics.php?z=…`.
  - **Podkategorie a celkové pořadí** jako v 0.21 (min. počet, vnořené; body za místa, váhy disciplín), nastavení v záložce Výsledky.
  - **Soukromí:** veřejně nikdy ročník ani kontakty; bez souhlasu se zveřejněním jen startovní číslo a závodník se neukáže
    v seznamu podkategorie (podkategorie prozrazuje věk) – jeho umístění se ale počítá.

## 2.4.0 (20. 12. 2026) – závod bez internetu a víc zařízení

- Pokyn: „pokračuj“ – etapa 2.4 podle plánu. Výchozí zadání: zpravidla bez Wi-Fi (jen notebook); když Wi-Fi je, telefony se připojí k notebooku.
- Rozhodnutí (vychází z 0.21.65):
  - **Převzetí do notebooku** online (balíček .sup2zavod), online se závod zamkne jen pro čtení; **místní instalace** z balíčku na
    čistém notebooku (správce s heslem); **vrácení** balíčkem s výsledky, online nahrání s potvrzením NAHRÁT; **zrušení převzetí** ZRUŠIT.
  - Proti 0.21: nic se nepřečíslovává (ULID), zápisy měření se při vrácení jen přidají; notebook poslouchá i na místní síti
    (php -S 0.0.0.0:8090), adresy a QR kód pro telefony jsou v aplikaci; skripty pro Windows i Mac / Linux.
  - Balíček: evidence osob kvůli přihlášce na místě, kontakty a para třída jen u přihlášených do závodu (pravidlo soukromí).
  - Při vrácení: osoba vytvořená na notebooku se napojí na shodnou osobu v evidenci (jméno + ročník), klub na stejnojmenný;
    prázdné údaje z notebooku online údaje nesmažou.
  - **Víc zařízení:** výpočet zpracovává zápisy podle času zařízení (opraveného o posun hodin), ne podle pořadí doručení –
    zápis odeslaný později z telefonu bez signálu se zařadí správně. Při kolizi (tentýž dojezd ze dvou telefonů, dvojí start) platí
    dřívější zápis, ostatní jsou v **Kontrole zápisů** (záložka Zařízení) s možností zápis zrušit. Seznam zařízení se počtem zápisů.

## 2.3.1 (20. 12. 2026) – harmonogram, ruční úpravy rozjížděk, štafety

- Pokyn: „Pokračuj“ – dokončení etapy 2.3.
- Rozhodnutí (pravidla 0.21):
  - **Harmonogram** jeden pro Sprint s Prone Sprintem a jeden pro Technical s Prone Technical; para jízdy jsou ve stejném harmonogramu
    (v 0.21 měly vlastní). Délka jízdy z kol okruhu (min/kolo × kola + přechod) nebo pevná, pauza, zpoždění, ruční pořadí, kontrola
    pořadí kol a odpočinku. Jízdy, které ještě nejsou nasazené, se plánují podle plánu skupiny. Čísla jízd v časomíře jsou z harmonogramu.
  - **Ruční úpravy:** přesun závodníka mezi rozjížďkami téhož kola a zařazení pozdě přihlášeného – jen do rozjížděk bez startu a výsledků.
  - **Štafety:** tým = členové v pořadí úseků (nejvýš N dospělých mužů / žen, dítě kohokoli nahradí), číslo týmu = číslo posledního
    úseku, startovné za tým. Měří se stejně jako long distance (hromadný start, cíl, penalizace, stavy) – v časomíře mezi disciplínami.
  - Kontrola „start v další kategorii“ z 0.21 zatím není (v2 ji nemá ani v přihláškách).

## 2.3.0 (20. 12. 2026) – rozjížďky

- Pokyn: „Dále“ – etapa 2.3 podle plánu. Rozdělena na 2.3.0 (rozjížďky, para jízdy, časomíra rozjížděk) a 2.3.1 (harmonogram, ruční přesuny, štafety).
- Rozhodnutí:
  - **Pravidla beze změny z 0.21:** plánovač (Q + q), nasazení hadem, další kolo s co nejméně závodníky ze stejné rozjížďky, finále A, B…,
    lucky losers, bodovaná kola se škrtem nejhoršího kola, para jízdy (součet bez nejhorší × faktor PD), pořadí skupiny. Testy plánovače převzaty.
  - **Jen nový systém (plány):** skupiny z 0.21 nasazené dosavadním systémem se před dalším kolem nasadí znovu.
  - **Skupina = kategorie** (prone disciplíny: Prone ženy / muži; ParaSup mimo para závod společně).
  - **Složení rozjížděk mění jen pořadatel** (nasazení, další kolo). **Výsledky jsou události** jako u long distance: start, klepnutí
    dojezdu (pořadí + čas od startu), stav, celé výsledky z formuláře, VRÁTIT. Lucky losers se dopočítají z výsledků nižšího finále.
  - **Nasazení:** nové pole přihlášky *Nasazení (ranking)*, převádí se z rankingu v 0.21; bez něj stálý los.
  - Časomíra rozjížděk je ve stejné aplikaci jako long distance (stejný PIN, stejná fronta bez signálu).

## 2.2.0 (20. 12. 2026) – časomíra long distance

- Pokyn: „Dále“ – pokračovat podle plánu etapou 2.2.
- Rozhodnutí (z výchozího zadání a 0.21):
  - **Model:** každý zápis časomíry je událost (start vlny, cíl, čas bez čísla, přiřazení, stav, penalizace, oprava, ukončení, vrácení).
    Výsledky se z událostí vždy přepočítají; nic se nepřepisuje, „VRÁTIT“ je další událost.
  - **Bez signálu:** zápisy čekají v telefonu (IndexedDB) a odešlou se samy. Čas se bere z telefonu a opraví o jeho posun proti serveru.
    Stránka časomíry se otevře i bez signálu (service worker), pokud byla v telefonu aspoň jednou otevřena.
  - **PIN:** šestimístný, platí jen pro časomíru jednoho závodu a v zadaném období; uložen jen otisk, zobrazí se jednou.
  - **Start:** jako 0.21 – 10 s na potvrzení klepnutím na velké START, čas při dotyku, siréna.
  - **Převod z 0.21:** starty, dojezdy, časy bez čísla a ukončení LD se převedou na události; vlny podle kategorií.

## 2.1.2 (20. 12. 2026) – přihlašování, startovné, hromadné úpravy

- Zadání: „Dále“ (pokračovat etapou 2.1.2 podle plánu).
- Hotovo:
  - **Startovné:** převedená pravidla 0.21 (Fees): ceník, termíny, za disciplínu, na místě, člen, sleva, VS, IBAN, QR Platba / SEPA QR.
    Převedené závody používají svůj ceník z 0.21 beze změny.
  - **Závod → Přihlašování:** online přihláška, uzávěrka, souhlasy, zásady, správce údajů, dny disciplín, ceník (tabulka), platební údaje.
  - **Veřejná přihláška cs/en** (`prihlaska.php?z=`):
    - průběžný výpočet startovného, potvrzení s QR platbou,
    - souhlasy do historie s verzí zásad,
    - existující osobu formulář nepřepíše (doplní prázdné, rozdíly do poznámky),
    - past na roboty, limit 10 za hodinu.
  - **Přihlášky v administraci:** startovné a součty, hromadné úpravy, přidělení chybějících čísel podle sad, sleva a rozpis v kartě.
  - **Přihlášení:** limit pokusů počítá jen neúspěšné pokusy (úspěšné přihlášení ho vynuluje).
- Zatím ne: potvrzovací e-mail (e-maily v pozdější etapě), platby v eurech se zobrazí, ale v administraci se zatím nenastavují.
- Testy: PHP 42, Vitest 5, e2e 10.

## 2.1.1 (20. 12. 2026) – data mimo web

- Zadání: „Nejprve bych chtěl přesunout data mimo jako u staré verze.“
- Hotovo:
  - **Hledání dat:** stejné pořadí jako v 0.21 (SUP_DATA_DIR → data-path.php → složka vedle aplikace → data/).
    Složka vedle aplikace se jmenuje `sup-data-v2`, aby se nepomíchala s `sup-data` staré verze.
  - **Karta Přehled → Umístění dat:** ukazuje, kde jsou data a zda jsou dostupná z webu.
    Ověří cíl (cesta, mimo aplikaci a web, open_basedir, prázdná složka, zápis, místo).
    Přesun proběhne s potvrzením PŘESUNOUT: údržba, kopie, ověření databáze pod zámkem zápisu, přepnutí, `data-stara-RRRRMMDD` se smazáním.
  - **Upozornění na Přehledu**, dokud jsou data uvnitř aplikace.
  - **Kořenový .htaccess** blokuje `data-stara-*` a `data-path.php`.
- Testy: PHP 35 (přesun do výchozí i vlastní složky, neplatný cíl nic nezmění, oprávnění). Ověřeno i v prohlížeči na serveru s daty v `data/`.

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

## 2.8.0 – vzhled a Registrace jako 0.21

Zadání: „Přenes původní styling do aplikace, veřejného webu i mobilní časomíry, včetně světlého/tmavého motivu. Včetně vlaječek stát.
V registraci závodu nastavení rankingu pro závod, hromadné přihlášky, ...“

Rozhodnutí:
- Barvy, písma a ostré hrany z 0.21 ve sdílených proměnných (web/shared/tokens.css); motiv Auto / Světlý / Tmavý jako 0.21 (třídy theme-light /
  theme-dark), volba v zařízení (localStorage + cookie, aby stránka neproblikla). Barva hlavičky a barva zvýraznění v Nastavení organizace.
- Vlaječky přibalené (flag-icons, MIT, jen státy z číselníku) – žádné načítání z cizího serveru, fungují offline.
- Registrace: okno Ranking (= nasazení přihlášek ve skupině, „nastavení rankingu pro závod“), hromadná přihláška z databáze i ze souboru
  (šablona ČFSAS z 0.21), výběr podle čísel, hromadná úprava s náhledem. Kontakty se v nástrojích nevracejí.
- Odkaz pro klub bez účtu a Zpráva účastníkům zatím ne (vyžadují nové tabulky a e-maily) – další verze.
