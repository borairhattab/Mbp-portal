# Norska URL-namn (niptonline.no / byggsajten no-ny)

Beslut 2026-12-30 (ägaren): de elva sidor som hade svenska adresser får norska, före lansering (inga omdirigeringar behövs då).

| Före | Efter |
|---|---|
| `/sa-gar-det-till/` | `/slik-fungerer-det/` |
| `/har-finns-vi/` | `/her-finner-du-oss/` |
| `/kopvillkor/` | `/kjopsvilkar/` |
| `/integritetspolicy/` | `/personvern/` |
| `/vanliga-fragor/` | `/vanlige-sporsmal/` |
| `/nipt-tillforlitlighet/` | `/nipt-treffsikkerhet/` |
| `/nipt-begransningar/` | `/nipt-begrensninger/` |
| `/nipt-barnets-kon/` | `/nipt-barnets-kjonn/` |
| `/nipt-tvillingar/` | `/nipt-tvillinger/` |
| `/jamfor-provpaket/` | `/sammenlign-pakker/` |
| `/patientportalen/` | `/pasientportalen/` |

Oförändrade (fungerar på norska eller delas med svenska sajten): `nipt-pris`, `kassa`, `tack`, `kontakt`, `cookie-policy`, `om-oss`, `om-nipt`, `privat-nipt`, `nipt-process`, `avslojande`.

## Vad som ändrades
- Temat `niptonline-no`: de elva mallfilerna `page-<namn>.php` döpta om, alla länkar, `niptonline_lite_pages()` och SEO-listan i `functions.php`. WordPress väljer mall efter sidans namn, så namnet i databasen och mallfilen måste byta samtidigt.
- Pluginet `niptonline-checkout`: `templates/kassa-no.php` (länkar till vilkor och personvern i kassan), `includes/market.php` (kartans standardadress för den norska marknaden) och `includes/nearest-clinics.php` (kartlänken på patientsidan väljer norskt namn bara för den norska marknaden; svenska oförändrad).
- Verktyg: `tools/deploy-no-install.sh`, `tools/no-install/seed-pages.php`, `tools/deploy-no-theme.sh` har de nya namnen. Deploy: `tools/deploy-no-url.sh` (tema, sidnamn i databasen och tre pluginfiler i ett steg).
- Databasen (byggsajten no-ny): bara `post_name` på de elva sidorna, plus att Complianz-cachen `cmplz_transients` rensas. Gamla namn sparas i backupen (`slugs.txt`) för återställning.

## Kvar att göra vid lanseringen
- Skripten `deploy-no-cutover.sh`, `deploy-se-norge-lansering.sh` och `deploy-se-fnr-bort.sh` (gren `feat/svensk-sajt-norge`) ska läsas igenom och använda de nya namnen om de nämner några av de gamla.
- Efter lansering på `niptonline.no` kräver varje namnbyte en 301.
