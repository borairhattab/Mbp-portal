# Analyskatalogen (`klinisk-kemi.json`) – vad den är och vilken fil som gäller

Skriven 2026-10-22/23. Gäller **minablodprover.se (MBP)**, inte niptonline.

## Vad den är

- Katalogen över labbets analyser (klinisk kemi): provkod, namn, material, kategori och ett kundvänligt `visningsnamn`.
- Den **gällande** katalogen är databastabellen `{prefix}mbp_portal_catalog` på minablodprover.se (266 rader 2026-10-23). Den används av portalens paketvy (välj analyser till ett paket) och av orderns "Analyser i remissen" (snapshot sparas vid betalning, se `mbp_portal_save_package_snapshot` i `includes/rest/catalog.php`).
- `wordpress-plugin/mbp-portal-api/data/klinisk-kemi.json` är en **fil-kopia av tabellen**. Ingen kod läser den. Den används bara som frökälla (README_DEPLOY steg 6, `POST /wp-json/mbp/v1/catalog/seed`) och som dokumentation/backup.
- Niptonline berörs bara av koden `EXT_PROVKIT` ("Prov-kit"), som är kopplad till produkt 33 "NIPT test online" så att NIPT-ordrar får en rad i "Analyser i remissen". Ingen av de övriga analyserna har med niptonline att göra, och katalogen visas aldrig för patienter.

## Viktigt att veta om seed-endpointen

`mbp_portal_seed_catalog` lägger **bara till koder som saknas** och hoppar över alla som redan finns. Den sätter alltid `visningsnamn = NULL` på nya rader och läser inte fältet i filen. Konsekvenser:

- En seed kan inte ändra eller skriva över befintliga rader (ofarlig mot live-databasen).
- `visningsnamn` i filen importeras aldrig. De är satta direkt i databasen/portalen. Filen är därför en *backup av namnen*, inte en källa som kan återskapa dem via seed.

## Beslut 2026-10-23: filen i repot = export från databasen

**Läget före beslutet.** Tre versioner av samma katalog:

| Version | Rader | `visningsnamn` | Skillnad mot databasen |
|---|---|---|---|
| Databasen (live) | 266 | 266 av 266 | – (sanningen) |
| Lokal fil (14 juni) | 260 | 260 av 260 | 1 rad: `BNABS` (kategori), saknade 6 koder |
| Fil på servern (12 juni) | 260 | 0 av 260 | alla 260 rader |

De 6 koder som bara fanns i databasen (tillagda direkt i portalen): `BMCHC`, `PTRANSMATT`, `PPSAF`, `SBORRM`, `SBORRG`, `EXT_PROVKIT`.

**Alternativ vi vägde.**

1. *Skriva över lokala filen med serverns.* Avfärdat: serverns är äldst och saknar alla 260 visningsnamn. Vi skulle förlora den enda filkopian av namnen. Ingen effekt på live, men en ren nedgradering lokalt.
2. *Behålla lokala filen som den var.* Avfärdat: den saknar 6 koder och har fel kategori på `BNABS` jämfört med det som körs. En ny seed från den hade tappat de 6 koderna.
3. *Exportera från databasen och använda som lokal fil.* **Valt.** Databasen är det som körs i drift, så filen blir en komplett och korrekt kopia av verkligheten. Exporten är en ren läsning från live och ändrar inget där.

**Hur beslutet togs.** Jämförelse av båda filerna mot databasen rad för rad (kod, namn, material, kategori, visningsnamn), samt läsning av live-koden för `seed_catalog` för att bekräfta att ingen fil kan påverka befintliga databasrader. Ägaren (Borair) godkände alternativ 3 och bad att avvägningen dokumenteras.

**Genomfört.**
- Lokala `data/klinisk-kemi.json` ersatt med databasexport (266 rader, samma fältordning och stil som förut: `kod, namn, visningsnamn, material, kategori`). Verifierat: filens innehåll == databasen.
- Tidigare lokal fil sparad i `wordpress-plugin/mbp-portal-api/_backups/2026-10-22/klinisk-kemi.json.before-db-export`.
- Filen på servern är **inte** uppdaterad (ingen kod läser den). Den kan lämnas som den är eller laddas upp vid nästa plugin-deploy – ingen skillnad i drift.

## Öppen punkt

`BNABS` (Neutrofila-B, visas som "Neutrofiler") ligger i databasen under kategori **"Övrigt"**, medan den äldre lokala filen hade **"Blodstatus"** (som övriga blodstatus-analyser). Exporten följer databasen, alltså "Övrigt". Troligen är "Blodstatus" det avsedda – att ändra det görs i portalens katalog (`PATCH` på katalogposten), därefter exporteras filen på nytt. Ej åtgärdat – ägaren avgör.

## Att uppdatera filen framöver

Filen blir inaktuell så fort någon lägger till eller ändrar en analys i portalen. Exportera då om från databasen (läsning, ändrar inget live) och spara den gamla versionen i `_backups/<datum>/`. Gör inte tvärtom (seed från fil) för att "återställa" – se avsnittet om seed ovan.
