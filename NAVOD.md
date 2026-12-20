# SUP závody v2 – návod pro správce

Verze **2.0.0** (kostra): instalace, přihlášení, uživatelé a role, nastavení organizace, údržba, záznam změn.
Závody, přihlášky a časomíra přibývají v dalších etapách (viz [PLAN.md](PLAN.md)).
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
4. Otevřete adresu subdomény (např. `https://v2.vasklub.cz/`). Objeví se **Instalace**: název organizace, vaše jméno, e-mail a heslo
   (aspoň 10 znaků). Tlačítkem **Nainstalovat** vznikne databáze ve složce `data/` a jste přihlášení jako správce.
5. Na **Přehledu** se správci zobrazí červené upozornění, pokud je složka dat uvnitř webu nebo je PHP příliš staré.
6. Ověření ochrany dat: adresa `https://v2.vasklub.cz/data/sup.sqlite` i `…/app/bootstrap.php` musí skončit chybou
   (403 nebo 404), nikdy stažením souboru.

### Jiné umístění dat (nepovinné)

Data můžete mít i v jiné složce mimo web. V kořeni aplikace (vedle `app/`) vytvořte soubor `data-path.php`:

```php
<?php return '/cesta/k/datum/sup-v2-data';
```

Případně nastavte proměnnou prostředí `SUP_DATA_DIR`.

## Administrace (2.0)

- **Přehled:** verze, upozornění a **Údržba**. Údržbu zapínáte před nahráním nové verze. Během ní nejdou zápisy, čtení a přihlášení správce fungují.
- **Uživatelé** (jen správce): přidání a úprava účtů.
  - **Role:** *Správce* (vše), *Pořadatel* (své závody, od 2.1), *Rozhodčí* (měření, od 2.2), *Trenér* (svůj klub, později).
  - **Vypnutí a změna role:** vypnutý účet se nepřihlásí. Při vypnutí, změně role nebo hesla se uživatel všude odhlásí.
  - **Vlastní účet:** sami sobě správce roli ani účet nevypnete.
- **Organizace** (jen správce):
  - název,
  - barva organizace (text na ní se automaticky zvolí bílý nebo černý podle kontrastu),
  - veřejný web i anglicky.
- **Záznam změn** (jen správce): kdo co kdy změnil. Hesla se nezapisují.
- **Můj účet:** jméno, jazyk administrace, změna hesla (ostatní přihlášení se odhlásí).
- **Jazyk:** přepínač CZ / EN v horní liště.

**Bezpečnost:**
- Hesla a přihlašovací tokeny se ukládají jen jako hash.
- Přihlášení má limit 8 pokusů za 10 minut (podle IP a e-mailu).
- Všechny zápisy jsou chráněné proti podvrženým požadavkům (CSRF).

## Aktualizace na novou verzi

1. **Přehled → Zapnout údržbu.**
2. Přes FTP nahrajte obsah nového zipu přes stávající soubory. Složku `data/` zip neobsahuje, data zůstanou.
3. Otevřete administraci. Změny databáze (migrace) se provedou samy při prvním požadavku.
4. **Přehled → Ukončit údržbu.**

U každé verze je v poznámce níže uvedeno, zda se mění databáze.

## Poznámky k verzím

**2.0.0** (20. 12. 2026): první verze v2 – kostra. Nová instalace, databáze se zakládá od nuly.
