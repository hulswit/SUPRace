# SUP závody v2

- `sup-zavody-v2/` – hotová aplikace (obsah zipu verze), nahrává se přes FTP na hosting podle `sup-zavody-v2/NAVOD.md`.
- `zdroj/` – zdrojové kódy (PHP, Preact/TypeScript, testy, nástroje, Android aplikace). Sestavení: `cd zdroj && npm ci && npm run build && php tools/package.php <složka>`.
- `data-path.php` – cesta ke složce s daty na hostingu.

Klíč pro podpis Android aplikace (`android/sup-fotofinis.jks`) v repozitáři není – je uložený mimo něj.
