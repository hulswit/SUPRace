# SUP závody v2 – technický popis

Návrh: [NAVRH.md](NAVRH.md) · etapy: [PLAN.md](PLAN.md) · zadání: [ZADANI.md](ZADANI.md) · pro správce: [NAVOD.md](NAVOD.md).

## Struktura

```
app/
  bootstrap.php         verze (APP_VERSION), složka dat sup_data_dir(): SUP_DATA_DIR → data-path.php → ../sup-data-v2 (config.json / .sup-data) → ROOT/data;
                        DATA_DIR, DATA_LOC (env | path | sibling | inside); autoload Sup\ → app/src
  src/Ops/Offline.php   závod bez internetu: balíček sup2-race-1 (JSON + gzip; checkout / return), zámek races.lock_device (= klíč převzetí,
                        Kernel vrací OFFLINE), installLocal (config.json local), import (osoby a kluby napojit, složení nahradit, události
                        a audit INSERT OR IGNORE; upsert ON CONFLICT – ne REPLACE kvůli kaskádám), lanIps
  src/Api/OfflineApi.php offlineInfo / Checkout / Cancel / Upload / Import / Return, localUpload + localInstall (před instalací), localInfo
  notebook/             skripty pro notebook: Pripravit-PHP.bat (+ ps1), Spustit-zavod.bat, spustit-zavod.sh (php -S 0.0.0.0:8090 -t public)
  src/Ops/              DataDir (umístění dat: kontrola cíle, přesun z data/ mimo web s ověřením kopie, data-stara-RRRRMMDD),
                        Backup (2.8.2: zálohy DATA_DIR/backups – VACUUM INTO, gzip, rotace, obnova přes ATTACH tabulku po tabulce, sessions zůstávají),
                        Cron (plánované úlohy: cleanup každý běh, denně series / seeding / archive / backup / logs / optimize; cron_runs; náhradně po odpovědi
                        přes fastcgi_finish_request); Api/OpsApi.php opsState / opsSave / cronRun / backup* / maint* / logClear / auditExport
  cli.php               php app/cli.php cron [daily] | backup | maintenance off
  Core/Maintenance      maintenance.json {on, since, eta, until, backup, from_version, log_size}; automatický konec; finish() = migrace + kontroly
  migrations/NNN_*.php  migrace (vrací fn(PDO)); 001_zaklad = celé schéma jádra
  lang/cs.php, en.php   texty serveru (chyby)
  src/Core/             Db (SQLite WAL, tx, migrate), Ulid, Config (data/config.json + tabulka settings), Auth (relace, role, CSRF),
                        Throttle, Audit, Maintenance (data/maintenance.json), I18n, Page (HTML obal s CSP)
  src/Api/              Kernel (jediný vstup + oprávnění + kontrola vstupů + údržba + zámek offline + transakce + rev závodu),
                        Schema (popis vstupů → kontrola i TypeScript typy), ApiError, moduly *Api.php (fns() = popis funkcí)
  src/Privacy/          Fields (registr polí × pohledy), Privacy::view – jediná cesta osobních údajů do výstupů
  src/Domain/           doménová logika: Org, Template (šablona ČFSAS – disciplíny, kategorie, sady čísel), Races (slug, setup),
                        Persons (hledání, uložení, shoda, souhlasy), Clubs (norm, aliasy, ensure), Rows (výstupy přes Privacy),
                        ImportV1 (převod z 0.21, mapa ID v1_map pro další etapy),
                        Fees (startovné jako 0.21: ceník, termíny, za disciplínu, na místě, člen, sleva; IBAN, VS, QR SPD/EPC)
  src/Domain/PrivacyPolicy.php výchozí zásady zpracování osobních údajů (2.9.56, jako 0.21 Race\Privacy): šablona app/templates/zasady-gdpr.md,
                        doplnění míst [***…***] z údajů správce, kontrola nevyplněných míst před zapnutím online přihlášek
  app/templates/zasady-gdpr.md šablona výchozích zásad GDPR (převzatá z 0.21)
  src/Domain/Chips.php  čipová časomíra (2.9.80): formát průjezdů (settings.chip, RACE RESULT / CSV / vlastní), parse, import souboru, apply do long distance, párování čipů;
                        Api/ChipApi.php, web/admin/chips.tsx, migrace 018_cipy.php (entries.chip, chip_reads);
  src/Domain/EntryCheck.php kontrola přihlášky proti databázi závodníků (2.9.96; entries.check_why, migrace 021_kontrola_pozvanky.php)
  src/Domain/PersonFilter.php rozšířené filtry seznamu závodníků (2.9.96); web/admin/personlist.tsx
  src/Ops/Transfer.php  přenos závodníků do jiné instalace (2.9.96, sup2-prenos-1); web/admin/transfer.tsx; pozvánky uživatelů (UsersApi userInvite, user_tokens)
  src/Domain/Dupes.php  možné duplicity osob a návrhy na sloučení klubů (2.9.91); migrace 020_duplicity.php; web/admin/dupes.tsx
  src/Domain/Ready.php  připravenost ke startu (2.9.89): settings.ready {bib, paid, present}, chybějící podmínky; migrace 019_prezentace.php
                        (entries.present_at, present_by); web/admin/desk.tsx podmínky startu (stolek od 2.9.95 nepoužit; PIN Registrace = celá záložka Registrace, Kernel::DESK_FNS); web/admin/gdpr.tsx podpisový arch GDPR;
                        2.9.81: živě – push (chipPush, PIN druhu chip), stav mostu DATA_DIR/cache/chiplive-<závod>.json;
                        2.9.83: kódy sad (bibOf / chipOfBib), sloupce párování, export párování (chipExport)
  src/Domain/Bibs.php   startovní čísla (2.9.65): režim závodu fed (stálá čísla osob perm_kids/open/sport, rezervace, jiné číslo pro závod)
                        nebo own (rozsahy od–do pro sady), přidělení, kontrola platnosti (bib_warn), přehled sad
  src/Domain/Ld.php     long distance: výpočet ze sledu událostí (project: řádky, časy bez čísla, vlny, ukončení, výsledek každé události),
                        pořadí v kategorii, para koeficient, PL podle kategorie prone
  src/Domain/Planner.php plánovač vyřazovacího formátu (převzatý z 0.21 beze změny pravidel)
  src/Domain/Heats.php  rozjížďky: skupiny (kategorie), nasazení (had, bodovaná kola, seedAvoid), postup Q + q, finále, lucky losers (počítané),
                        body, para jízdy, pořadí; project() = stav z starts/start_slots + událostí hstart / hcancel / tap / hstatus / result / void
  src/Domain/Schedule.php harmonogram (0.21 Race\Schedule): základ S (S + PS) a T (T + PT), settings.schedule[S|T], plánovaná kola podle plánu skupiny,
                        časy (kola okruhu, pauza, zpoždění, pevný začátek kola), ruční pořadí (uid kód|skupina|kolo|rozjížďka), kontroly
  src/Domain/Relay.php  štafety: týmy (teams, team_members po úsecích), kontrola složení; měření = Ld::project se závodníky = týmy
  src/Api/HeatsApi.php  heatsState (i PIN; starty seřazené a očíslované podle harmonogramu + schedule), heatsFormatSave, heatsPlans, heatsSeed,
                        heatsAdvance, heatsUndo, heatsMove, heatsAddOptions, heatsAdd, scheduleSave, scheduleOrder; výsledky přes timingPush
  src/Api/RelayApi.php  relayState, relayCfgSave (race_events R .format), teamSave, teamDelete, teamPaid
  src/Api/TimingApi.php PINy (pinsList/pinCreate/pinShow/pinDelete, loginPin – relace kind 'pin': PIN časomíry jen funkce s 'pin' => true, PIN správy (2.9.46) i funkce závodu – Kernel MANAGE_FNS / MANAGE_DENY; web/admin/pins.tsx), ldWavesSave,
                        timingState / timingPoll / timingPush / timingDevices / timingChecks (kolize: outcome.check) (dávka ≤100 událostí; duplicitní ID = původní výsledek; at = at_raw + offset,
                        mimo [teď−12 h, teď+5 s] čas serveru; cursor = pořadí příjmu)
  src/Domain/Confirm.php potvrzení výsledků z časomíry (2.8.17): stav ok / wait podle událostí confirm a zápisů z administrace; veřejný pohled
                        (Confirm::$public) vynechá změny po posledním potvrzení
  src/Domain/Results.php výsledky všech disciplín (rozjížďky ze standings, LD/štafeta z Ld::project: ztráta, RUN/WAIT), podkategorie
                        (sub_min, vnořené), celkové pořadí (body za místa, váhy), medailisté; people(race, view) přes Privacy
  src/Api/PublicApi.php veřejný web a tabule: publicRaces, publicRace (people jen veřejný pohled, rozjížďky dle harmonogramu, LD živě,
                        podkategorie bez nesouhlasících), publicPoll (rev); Příprava = NOT_FOUND
  src/Api/ResultsApi.php resultsCfg / resultsCfgSave (settings.results), resultsExport (xlsx | csv, pohled export – ročník, bez kontaktů)
  src/Ops/Xlsx.php      minimální zápis XLSX (ZipArchive, inlineStr) a CSV (BOM, středník)
  src/Fed/               federace (převzato z 0.21 beze změny pravidel): PointSystems (tabulka ČFSAS, poměrné řady), Series (přepočet do series_results,
                        pořadí, podkategorie, shoda, duplicity), FieldQuality (body vítěze podle kvality pole, rekurzivně do minulosti), Ranking (období,
                        N nejlepších, počáteční ranking, k datu, stát, pozice pro nasazení; cache data/cache/ranking-*.json), Source (výsledky závodu
                        v aplikaci i mimo ni ve skupinách 0.21), People (osoby, fed_links), Seeding (nasazení přihlášek z rankingu), ExtImport (rozbor
                        a napojení výsledků mimo aplikaci), Parse (disciplína, kategorie, pohlaví, stát), Calendar (kalendář, kolize, úkoly)
  src/Api/FedApi.php    fedHome, fedCalendar, pointSystem*, series*, ranking*, ext*, veřejně publicCalendar / publicSeries / publicRanking / publicExt
  src/Ops/Sheet.php     čtení .xlsx (první list) / .csv / vloženého textu
  src/Domain/ClubCup.php soutěž klubů (0.21 Race\ClubCup): nastavení settings.cup (jinak v1.ccup), soupisky entries.cup_club_id, kandidáti,
                        výpočet (redukované pořadí, DNF/DSQ/DNS, započtené, náhrady, shoda), list exportu, adoptLegacy (team_name → cup_club_id)
  src/Api/EntryToolsApi.php  nástroje Registrace (2.8.0): rankingSet / rankingOp, clubRoster / clubCreate, bulkTemplate / bulkPreview / bulkSave, entriesEdit
  src/Domain/Para.php    para závod (0.21 Race\Para): nastavení (settings.para před v1), disciplíny, faktory PD, celkové pořadí para; Api/ParaApi.php paraCfg / paraCfgSave
  src/Api/CupApi.php    cupState, cupCfgSave, cupCandidates, cupTeamSave; RacesApi::raceOverview (přihlášky, seriály, soutěž, para, poslední změny);
                        ResultsApi::resultsView (výsledky pro administraci, medailisté)
  src/Api/PayApi.php    platby (2.8.18): payInfo (QR podle skupin VS – společná platba = stejný VS), paySharedSet (společný VS / zrušení)
  src/Api/RegApi.php    raceRegSave (nastavení přihlašování a ceníku), regInfo / regQuote / regSubmit (veřejná přihláška)
public/                 kořen webu: index.php (2.8.4: veřejný web = zavod.php; před instalací → administrace), administrace.php (/administrace přes .htaccess, router.php pro php -S), cron.php (?key= plánované úlohy), zaloha.php (?f= stažení zálohy, správce), prihlaska.php (veřejná přihláška ?z=slug), casomira.php (PWA časomíra),
                        zavod.php (veřejný web ?z=slug, &embed=1, &print=results|start|medals&d=…; bez z = seznam), tabule.php (?z=&d=&s=),
                        ics.php (kalendář, ?z=slug), logo.php (logo organizace ze složky dat uploads/, přísné CSP), video.php (video z cílové kamery ?race=&id=, Range, jen pořadatel / PIN závodu – 2.9.16; ?…&k= podepsaný odkaz závodníka – 2.9.18), zaznam.php (stránka videa z cíle pro závodníka – 2.9.18), cas.php (čas serveru pro přesné hodiny časomíry – 2.9.20),
                        manifest.webmanifest, sw.js (mezipaměť stránky a assets, API nikdy), api.php, .htaccess,
                        aplikace.php (2.9.25: stažení aplikace SUP Fotofiniš pro Android + odkaz supfotofinis://nastav?u= pro propojení; ?apk=1 stažení), stahnout/sup-fotofinis.apk (2.9.26: ne app/ – kořenový .htaccess app/ zakazuje), stahnout/most-cipy.py (2.9.81: most čipové časomíry – Python, dekodér RACE RESULT / TCP / soubor → chipPush), stahnout/emulator-dekoderu.py (2.9.82: emulátor dekodéru RACE RESULT s okny, PySide6),
                        assets/ (sestavené Vite; .vite/manifest.json čte Page::assets – CSS a sdílené části vstupu)
web/                    frontend ve zdrojích (TypeScript + Preact): shared/ (api klient, api.gen.ts, i18n, home.ts výchozí stát (2.9.71), color, ulid, ui, search.ts hledání bez diakritiky, tokens.css), admin/, reg/ (veřejná přihláška: form.tsx RegForm – samostatně i jako záložka webu závodu 2.9.45, QR přes qrcode-generator),
                        web/ (veřejný web, fed.tsx = kalendář federace, seriál, ranking, výsledky mimo aplikaci; common.ts sdílí s tabulí: useRace, fmt, heatQueue, medals), board/ (tabule),
                        admin/ (shell.tsx kostra – hlavička, lišta, Ctrl K, PageHead, Stat, statusBadge; kit.tsx jednotné prvky – Seg, Racer, ResFlag, ResStatus, EntryStatus; icons.tsx; race.tsx stránka závodu – přehled, nastavení s menu;
                        entries.tsx Registrace + Platby; heats.tsx Sprint/Technical + Harmonogram s časovou osou; cup.tsx soutěž klubů; para.tsx; printheats.tsx tisk rozjížděk (2.8.16); resentry.tsx jednotný zápis výsledků (2.8.17); payments.tsx QR platba, společná platba, potvrzení, přehled plateb (2.8.18); startlist.tsx startovní listina pro kluby / po disciplínách (2.8.19); ldcontrol.tsx obsluha long distance v administraci (2.8.20); shared/ldpart.ts části long distance – para long v para závodě samostatně (2.8.21); admin/sortdrag.ts přetažení řádků za úchyt – harmonogram (2.8.22); relay.tsx – měření štafety v administraci přes LdControl (2.8.23); format.tsx formát rozjížděk a schéma kol jako 0.21 (2.8.25); Fed/Profiles.php a web/profile.tsx veřejné profily závodníků (2.9.0); Domain/Racers.php, Api/RacerApi.php, Core/Mailer.php, web/account.tsx a admin/accounts.tsx účty závodníků a e-maily (2.9.1); Domain/Coaches.php, Domain/ClubEntries.php, Api/ClubApi.php a web/club.tsx trenéři a odkazy pro kluby (2.9.2, public/klub.php); printres.tsx výsledková listina a medailisté (2.9.3); Core/WebPush.php, Domain/Notify.php, Api/NotifyApi.php, shared/notify.tsx a admin/message.tsx upozornění a zpráva účastníkům (2.9.6); Domain/NotifyDaily.php denní souhrny (2.9.7); Domain/NotifyRace.php upozornění v den závodu (2.9.13); Fed/RankRequests.php, Api/RankReqApi.php, web/rankreq.tsx a admin/rankreq.tsx žádosti o započítání do rankingu (2.9.14); Core/AuditText.php a admin/audit.tsx čitelný záznam změn (2.9.8); Domain/Camera.php, Api/CamApi.php, timing/camera.tsx, admin/videos.tsx, shared/videnc.ts (záznam videa WebCodecs + mp4-muxer / MediaRecorder) a shared/camline.ts kamera v cíli a videa z cíle (2.9.16); web/clip.tsx video z cíle pro závodníka se štítkem (2.9.18); live.tsx živá aktualizace stránek závodu – useLive (timingPoll), LiveBadge, zvýraznění dojetých rozjížděk (2.9.67); bibs.tsx nastavení startovních čísel – čísla federace / vlastní rozsahy (2.9.65); wizard.tsx průvodce nastavením závodu (2.8.15); ld.tsx Long distance + WavesEditor;
                        results.tsx výsledky a výstupy; fonts.css písma z @fontsource), admin/fed.tsx (federace), timing/ (časomíra: idb.ts fronta + stav v IndexedDB, sync.ts odesílání/posun času/obnova, common.tsx siréna/start/VRÁTIT, main.tsx LD, heats.tsx rozjížďky – Uložit / K potvrzení od 2.9.68, potvrzení v telefonu 2.9.69; finish.tsx foto finiš a video z cíle v telefonu 2.9.69), static/ (zvuky, ikony → assets/)
android/                aplikace SUP Fotofiniš pro Android (2.9.25 test telefonu – MainActivity, GlStrip; 2.9.31 foto finiš – Finish = úvodní část (PIN, kamera), CamActivity = kamera přes celou obrazovku (2.9.32), Api = PIN a api.php, LiveCam = kamera + kodér + MP4, GlBase / LiveGl = náhled, LineGl + StripMaker = pás z dekódovaného videa, LineView = čára, Crossings = průjezdy v pásu (2.9.34), HsSession = zpomalené snímání se session parametry (2.9.36), VideoUp = nahrání videa na vyžádání (2.9.73), Records + RecordsActivity = 🗂 Záznamy (2.9.74), Ui = vzhled jako web a tmavý motiv, písma v assets/fonts (2.9.77)): Java bez Gradle, AndroidManifest.xml, res/ ikony,
                        build.sh (aapt + javac + dalvik-exchange + apksigner z balíčků Ubuntu) → public/stahnout/sup-fotofinis.apk; podpisový klíč
                        sup-fotofinis.jks musí zůstat stejný (jinak nejde aktualizovat přes starou verzi); android/ do zipu nejde
tests/                  php/ (vlastní spouštěč), ts/ (Vitest), e2e/ (Playwright, *.spec.cjs)
tools/                  gen-api.php (api.gen.ts), package.php (zip)
```

## API

`POST api.php` s hlavičkami `X-Sup: 2`, `X-CSRF-Token` (u zápisů přihlášených), `X-Lang`, `X-Device` (zařízení časomíry), tělo `{fn, args}`.
Odpověď `{ok: true, res}`, nebo `{ok: false, code, error, fields}`.
Kódy chyb: AUTH, CSRF, FORBIDDEN, VALIDATION, NOT_FOUND, CONFLICT, RATE, MAINTENANCE, OFFLINE, UNKNOWN_FN, INSTALLED, NOT_INSTALLED, SERVER.

Každá funkce je popsaná v modulu (`fns()`):

| Klíč | Hodnoty a význam |
|---|---|
| `auth` | `public`, `user`, `admin`, `roles:a,b`, `race` (args.race_id + přiřazení k závodu v user_races – i správce; nebo PIN závodu; správce u závodu mimo aplikaci) |
| `fed` | Čtecí funkce závodu dostupná i správci bez přiřazení (`Auth::fedViewer`) – data bez kontaktů a plateb (2.8.1: raceGet, entriesList, resultsView, resultsExport) |
| `write` | Zápis: CSRF, údržba, zámek offline, transakce, `races.rev + 1` |
| `args` | Popis vstupů pro Schema |
| `ret` | TypeScript typ výsledku |
| `rate` | `[počet, s, 'ip' / 'ip+pole']` |
| `pre` | Funguje i před instalací |
| `maint` | Smí i při údržbě |
| `tx` | `false` = funkce si transakci řídí sama (zálohy, obnova, úlohy – VACUUM a ATTACH v transakci nejdou) |

Pořadí kontrol:
1. instalace,
2. oprávnění (před kontrolou vstupů),
3. vstupy,
4. přístup k závodu,
5. CSRF,
6. údržba,
7. limit pokusů,
8. transakce se zámkem offline.

Po změně API spusťte `npm run build` (spustí `tools/gen-api.php`, `tsc` a `vite build`). Frontend, který API nedožene, neprojde kontrolou typů.

## Vývoj a testy

```
npm install
npm run build                         # api.gen.ts + kontrola typů + sestavení do public/assets
php tests/php/run.php [filtr]         # PHP testy (každý test nad čistou databází)
npx vitest run                        # testy sdíleného TS (barvy, ULID)
CHROME_PATH=/usr/bin/google-chrome npx playwright test -c playwright.config.cjs   # e2e (vlastní php -S a .e2e-data)
php tools/package.php [složka]        # zip sup-zavody-<verze>.zip
python3 tools/ikony.py                # 2.9.84: ikony PWA (web/static/icons) a favicon.ico, 2.9.85: ikona Android aplikace (android/res, i adaptivní) – fontTools, rsvg-convert
```

## Převod z 0.21

`Domain\ImportV1`: soubor `data/import-v1.sqlite` (nahraný přes `importUpload` po 1,5 MB v base64) → `run()` v jedné transakci.
Mapa `v1_map(kind, old_id, new_id)` (user, club, person, race, entry, team) slouží dalším etapám (výsledky rozjížděk a LD, výsledky mimo aplikaci, seriály).
Nastavení závodu z 0.21, která v2 zatím nepoužívá (formáty, plány, harmonogram, vlny, para, prone, soutěž klubů…), jsou v `races.settings.v1`.
Totéž pro disciplíny je v `race_events.format.v1`.
Testy: `tests/php/prevod_test.php` (malá databáze z `tests/fixtures/v1-mini.php`).
Skutečnou databázi lze lokálně ověřit takto: `SUP_V1_DB=/cesta/sup.sqlite php tests/php/run.php prevod`. Data nepatří do repozitáře.

## Zásady kódu

- ID = ULID (`Core\Ulid`, `web/shared/ulid.ts`).
- Osobní údaje ven jen přes `Privacy::view`. Nový sloupec osoby nebo přihlášky musí být v `Privacy\Fields`, jinak test selže.
- Texty: server `app/lang`, frontend `addTexts(cs, en)` u každé části. Každý text česky i anglicky.
- Vzhled (2.8.0) jako 0.21: proměnné a motivy v `web/shared/tokens.css` (theme-light / theme-dark, `ThemeSwitch`, `applyOrg(barva, zvýraznění)`), písma `web/shared/fonts`, vlajky `web/shared/flag.tsx` + `web/static/flags` (flag-icons, MIT).
- UI jen ze sdílených komponent (`web/shared/ui`). Upozornění = `toast()`: dole, 3 s (chyba 5 s), vlastní kontrastní barvy.
- CSP: bez inline skriptů a stylů v HTML. Boot data jdou v `<script type="application/json" id="boot">`.
