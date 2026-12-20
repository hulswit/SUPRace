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
| **2.3 Měření – rozjížďky, para, štafeta** | Plánovač a vyřazovací systém (převzaté pravidla a testy), nasazení, harmonogram, start rozjížďky, pořadí klepnutím, těsné dojezdy, postupy Q/q/LL, bodovaná kola, para jízdy na čas a para LD, štafety | Sprint a technical se semifinále a finále, para a štafeta jako v 0.21.69 |
| **2.4 Offline a víc zařízení** | Víc telefonů najednou, konflikty „ke kontrole“, notebook jako místní server, převzetí a vrácení závodu bez přečíslování | Závod odjetý na notebooku se 2 telefony se vrátí na web beze ztráty |
| **2.5 Veřejný web a výstupy** | Web závodu (přihlášení, startovky, rozjížďky, výsledky, tabule), tisk, exporty, kalendář (ICS) | Pořadatel může závod vypsat a zveřejnit výsledky jen ve v2 |
| **Doplňky (pořadí dohodneme)** | Kamera v cíli a foto finiš (WebCodecs MP4), účty závodníků, trenéři a kluby, ranking, seriály a Český pohár, federace a kalendář, závody mimo aplikaci, upozornění (e-mail, push), soutěž klubů, profily závodníků, žádosti, přenos dat | Dle dohody |

Po etapě 2.5 lze v2 použít na ostrý závod místo 0.21.x (pokud nejsou potřeba doplňky).
