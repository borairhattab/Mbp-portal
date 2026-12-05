# Redigerad provsvars-PDF och "Det stora ögonblicket" (niptonline.se)

Status: live sedan 2026-11-19, uppdaterad 2026-11-21 (ny tårta, listan Senast inloggad). Ingen riktig patient hade använt det när dokumentet skrevs.

Inga nycklar eller lösenord står här, bara namnen på konstanterna som håller dem.

## 1. Varför det finns

Life Genomics kan inte ta fram en rapport utan könsuppgift. En patient ville ha en rapport utan kön och få könet separat, inför en gender reveal-fest. Personalen redigerar därför PDF:en själv och laddar upp den på ordern. Originalet finns kvar hos Life Genomics och sparas inte hos oss, så lagringstiden är kort. Life Genomics mejlar bara patienten efter personalens manuella klick.

Funktionen är bara för niptonline-ordrar. Allt som rör könet ska vara hemligt tills patienten själv trycker "Öppna".

## 2. Vad patienten ser

Patienten har sin vanliga processlänk (`/nipt-process/?token=…`, sidan `[mbp_nipt_process]`). Där finns två saker, beroende på vad personalen lagt in:

1. **Provsvaret som fil.** En ruta på processsidan. Patienten skriver sitt personnummer (10 siffror, utan bindestreck) och hämtar den redigerade PDF:en.
2. **Det stora ögonblicket.** Personalen skickar en egen länk, `https://niptonline.se/avslojande/?token=…`. Den kräver personnummer, om inte personalen stängt av det för ordern. Länken leder till en valsida med upp till två val:
   - **Ladda ner som fil (PDF).** Kön-PDF:en, till exempel till den som ska förbereda överraskningen. Extra bekräftelse före nedladdning.
   - **Det stora ögonblicket.** Två knappar:
     - **Öppna** visar avslöjandet för patienten: en tårta som vibrerar, nedräkning 3-2-1, "Det är en" och sedan Flicka eller Pojke, med rosa eller blå konfetti.
     - **Dela ögonblicket med anhöriga** skapar en separat länk som patienten själv skickar vidare. Patienten ser inte könet när hen delar.

**Länken till anhöriga** kräver inget personnummer och visar bara avslöjandet. Den gäller 7 dagar från att den skapades och kan visas igen eller bytas ut av patienten. Ett nytt kön gör en tidigare delad länk ogiltig.

Orden i texterna är valda med avsikt: sidan säger aldrig "tårta" och aldrig "filen visar könet" (det antyder könsorgan). Det heter "Filen avslöjar könsbestämmelsen", "Det stora ögonblicket", "Öppna" och "Dela ögonblicket med anhöriga".

Länken kan skickas med ett mejl med rubriken "Ditt stora ögonblick väntar". Mejlet nämner inget om kön.

## 3. Vad personalen gör i portalen

Allt finns i kortet **Leverans till patienten**, längst ner i orderdetaljen (bara niptonline-ordrar). Källa: `portal-frontend/src/components/screens/NiptDeliveryCard.tsx`.

**Provsvars-PDF:**
- Ladda upp, visa och radera. Max 10 MB.
- **Mejla patienten att provsvaret finns.** Mejlar den befintliga processlänken och säger inget om kön. Sparar tidpunkten, så kortet visar om patienten är aviserad.
- **Lås upp**, om patienten spärrats efter fel personnummer.

**Det stora ögonblicket:**
- Ladda upp en kön-PDF (valfritt).
- Välj kön, Flicka eller Pojke (valfritt). Valet bekräftas i en ruta med texten att ett fel syns på festen, så kontrollera mot originalrapporten. Portalen kan inte jämföra PDF och kön, så personalen ansvarar för att de stämmer.
- Ange när knappen "Öppna" öppnas (valfritt) och om personnummer ska krävas.
- **Skapa länk** eller **Skapa länk och mejla patienten.** Länken visas bara i det ögonblicket. Skapar man en ny slutar den gamla fungera.
- Kortet visar status: länk skapad eller mejlad, när patienten först öppnade, om länken till anhöriga finns, när den gäller till och hur många gånger den öppnats. Det visar aldrig könet.
- Förhandsvisning av sidan utan koppling till en order finns via en länk i kortet (`/avslojande/?demo=girl&view=…`).
- Allt kan raderas manuellt.

## 4. Skydd

| Skydd | Hur |
|---|---|
| Två faktorer för patienten | Token i länken plus personnumret (10 siffror). Reveal kan stängas av per order. |
| Spärr | 5 felaktiga personnummer låser leveransen. Personalen låser upp eller skapar en ny länk. Spärren loggas som aktivitet i klockan (`delivery_locked`). |
| Inget förbrukas av mejlskannrar | Allt hämtas med POST. Att bara öppna länken ändrar inget. |
| Könet är hemligt | Krypterat på ordern. Står aldrig i HTML, JS, status, orderanteckningar, mejl eller loggar. Skickas först som svar på "Öppna". |
| PDF:er | Krypterade med libsodium (secretbox), nyckel härledd ur `MBP_PNR_KEY_B64`. Lagras utanför webbroten med slumpat filnamn (`~/mbp-private/niptonline-delivery`). Katalogen hittas med `realpath` (se gotchas). |
| Token | Bara sha256-hashen sparas för uppslagning. Länken till anhöriga finns även krypterad, så att patienten kan visa den igen. |
| Hastighetsgräns | Per IP i proxyn på niptonline.se, och per patientanrop i backend. |
| Sidan | `Referrer-Policy: no-referrer`, `noindex`, ingen cache. `/avslojande/` är utesluten ur sitemap och sökindex. |
| Logg | Uppladdning, visning, radering, avisering, nedladdning och fel personnummer loggas med åtgärder som `NIPT-LEVERANS-…` och `NIPT-REVEAL-…`. |

## 5. Hur länge saker sparas

Cron `mbp_dl_cleanup_cron` körs dagligen. Konstanterna sitter överst i `niptonline-delivery.php`.

- **Provsvars-PDF:** raderas 7 dagar efter första nedladdning, senast 30 dagar efter uppladdning.
- **Kön-PDF och kön:** raderas 7 dagar efter att patienten först öppnade länken, senast 60 dagar efter att ögonblicket sattes. Aldrig före att en delad länk gått ut plus ett dygn.
- **Delad länk:** 7 dagar från att den skapades.

**Inte byggt än:** automatisk radering när personalen trycker "Avsluta ärende". Idag gäller bara tiderna ovan eller manuell radering. Hakpunkten är `mbp_portal_nipt_process_close()` i `rest/nipt-process.php`. Se även beslutet om övrig patientdata efter avslutat ärende (inget beslut tagit; hälsodeklaration, personnummer, kunduppgifter och meddelanden raderas aldrig automatiskt).

## 6. Teknisk karta

### Backend (minablodprover.se, pluginet `mbp-portal-api`)

`includes/niptonline-delivery.php`. All logik: krypterad lagring, två fack (`pdf` och `sex`), spärr, cron, rutter. Dokumentationen överst i filen är den detaljerade referensen, inklusive alla meta-nycklar.

Rutter under `mbp/v1`:

| Rutt | Vem | Vad |
|---|---|---|
| `/orders/{id}/nipt-delivery/pdf` (och `.../pdf/delete`) | personal | Ladda upp, visa och radera provsvars-PDF |
| `.../sexpdf` (och `.../sexpdf/delete`) | personal | Samma för kön-PDF |
| `.../notify`, `.../unlock` | personal | Mejla patienten, lås upp |
| `.../reveal`, `.../reveal/value`, `.../reveal/link`, `.../reveal/delete` | personal | Sätt kön, läs värdet för kontroll, skapa länk (och mejla), radera |
| `/nipt-delivery/pdf` | patient | Hämta provsvars-PDF (POST) |
| `/nipt-reveal/status` | patient | Neutral status, vilka val som finns (GET) |
| `/nipt-reveal/open` | patient | Öppna avslöjandet, svarar med könet (POST) |
| `/nipt-reveal/share` | patient | Skapa eller visa länken till anhöriga (POST) |
| `/nipt-reveal/pdf` | patient | Hämta kön-PDF (POST) |

Orderns REST-svar har fältet `niptDelivery` (bara status, aldrig könet), och `nipt-process/status` har fältet `delivery` för patientens sida. Båda byggs i `niptonline-delivery.php`.

### Patientsidan och proxyn (niptonline.se, pluginet `niptonline-checkout`)

- `includes/nipt-reveal.php`. Skapar sidan `/avslojande/` (WP-sida med id 102, titel "Ditt stora ögonblick", shortcode `[mbp_nipt_reveal]`). Renderar en fristående HTML-sida och sätter säkerhetsrubrikerna.
- `assets/reveal.js` och `assets/reveal.css`. All patientupplevelse (valsida, delning, nedräkning, konfetti, resultat, felvyer).
- `includes/rest-nipt-proxy.php`. Patientens webbläsare anropar bara niptonline.se. Proxyn har en **allowlist** av sökvägar som vidarebefordras till minablodprover.se (`nipt-reveal/status|open|share`, med flera) och två egna binära rutter för PDF:er: `/niptco/v1/nipt-pdf` och `/niptco/v1/nipt-reveal-pdf`. Lägg till en ny backend-rutt i allowlisten, annars når den inte patienten.
- `includes/nipt-process.php`. Nedladdningsrutan på processsidan.
- Temat `niptonline`: `functions.php` och `seo.php` har `avslojande` i listorna för noindex och sitemap-uteslutning.
- Cache-bust: pluginets versionsnummer `NIPTCO_VER` i `niptonline-checkout.php` (idag 0.11.1). Höj det när `reveal.js` eller `reveal.css` ändras, annars kan webbläsare visa gamla filer.

### Portalen

- `portal-frontend/src/components/screens/NiptDeliveryCard.tsx`. Kortet längst ner i orderdetaljen.
- `lib/api.ts`: `niptDeliveryApi`. `types.ts`: typerna `NiptDelivery*`.

## 7. Tårtan

Utseendet byggs i JavaScript av funktionen `cakeSvg()` i `assets/reveal.js` och animeras av `assets/reveal.css`. Det är en elfenbensvit tvåvåningstårta med glasyrdropp, guldband, pärlor, en medaljong med frågetecken, ett guldfat, ett ljus med låga och blinkande guldgnistor. Den är avsiktligt könsneutral.

**Vill du byta utseende** ändras bara `cakeSvg()` och CSS:en. Servern och portalen berörs inte. Behåll dessa tre saker, annars slutar animationen fungera:

- Gruppen med klassen **`.top`**. Den lyfts vid smällen.
- Gruppen med klassen **`.flame`**. Den fladdrar och släcks vid smällen.
- **`viewBox="0 0 320 290"`**. Konfettins startpunkt räknas ut ur den (`160/320`, `108/290` i funktionen `explode()`).

Gradienternas id:n börjar på `rvc-`. Paletten för konfettin heter `PALETTE`.

**Förhandsgranska innan du ändrar live:** `?demo=girl` eller `?demo=boy` på `/avslojande/` kör sidan utan server och utan order. Parametrarna `&view=pdf|moment|share` och `&state=early|expired|blocked|invalid` visar olika lägen. Mockupen som godkändes 2026-11-21 ligger som Artifact: https://claude.ai/artifact/PhhgbYJEk3YYrmE7Anw6vp

Rörelser stängs av för besökare som valt "minska rörelser" i sin enhet. Tårtan grånar vid ogiltig länk.

## 8. Testa

**Backend-test:** `tests/niptonline-delivery/test_delivery.php` (cirka 180 kontroller, WordPress och WooCommerce är fejkade). Datorn saknar PHP, så testet körs på servern:

```
tar -C <repo> -cf - tests/niptonline-delivery wordpress-plugin/mbp-portal-api \
  | ssh <server> 'D=$(mktemp -d ~/dl-scratch.XXXX); tar -xf - -C $D; php $D/tests/niptonline-delivery/test_delivery.php $D/wordpress-plugin/mbp-portal-api; rm -rf $D'
```

**Rökprov live:** skapa en tillfällig testorder, kör hela kedjan (ladda upp, skapa länk, öppna, dela, hämta PDF via niptonline-proxyn) och radera ordern. Ordernummer som använts av tester är hoppade i serien (3826 till 3840).

**Frontend:** `npx tsc -b` och `npm run build` i `portal-frontend/`.

## 9. Deploy och fallgropar

Regler i `teknisk-arkitektur.md`, avsnitt 11, gäller: ta backup, jämför live mot lokalt, ladda upp och kör `tools/live-sync.sh check` efteråt.

| Del | Mål | Nyckel |
|---|---|---|
| `mbp-portal-api` | minablodprover.se, `wp-content/plugins/mbp-portal-api/` | `~/.ssh/mbp_portal` |
| Portalens bygge | minablodprover.se, `public_html/portal/` (filerna i `assets/` först, `index.html` sist) | samma |
| `niptonline-checkout` och temat | niptonline.se | `~/.ssh/niptonline_portal` |

Fallgropar som redan kostat tid:

1. **wp-cli:** `--path=.` ger en ABSPATH som slutar på `/.`, och lagringsmappen hamnade då i `public_html`. Åtgärdat med `realpath()` i `mbp_dl_dir()`. Använd ändå alltid ett absolut `--path` mot minablodprover.se.
2. **zsh:** skriv `${H}:sökväg`, inte `$H:sökväg`. Annars tolkas `:s` som en modifierare och `scp` kopierar tyst fel.
3. **`wp eval … | tail -1`** på minablodprover.se fångar Elementors notis sist. Använd `grep` på raden du väntar dig.
4. **PHP-opcache** på niptonline.se kan ligga en halv minut efter. Vänta innan du dömer en deploy.
5. **Flera sessioner** kan deploya portalen från samma `portal-frontend`. Kolla live `index.html` och källfilernas ändringstid innan du bygger.
6. **`ssh -n`** släcker stdin, så ett skript som pipas till `bash -s` händer inget. Använd inte `-n` då.
7. **Mac-skräpfiler** (`._*`) följer med `tar`. Använd `COPYFILE_DISABLE=1` och sök efter dem efteråt.
8. Skicka aldrig mejl till påhittade adresser vid test. Använd en riktig testadress.

## 10. Senast inloggad (patientens besök)

Personalen ser när patienten senast var inne på sin portal.

- **Registrering:** `rest/nipt-process.php`, funktionen `mbp_portal_nipt_process_get_status`. När patientens sida frågar efter status sparas tidpunkten i `_mbp_nipt_last_seen_at` på ordern, högst var tionde minut. Bara den senaste tidpunkten sparas, ingen historik. Bara anropet från patientens sida räknas, så mejlskannrar som hämtar HTML räknas inte. Mätningen startade 28 okt 2026.
- **Order:** orderns REST-svar har fältet `niptLastSeenAt`.
- **Orderdetalj:** raden "Patienten senast inne …" (`DetailScreen.tsx`).
- **Lista:** knappen **Senast inloggad** i orderlistan öppnar `LastSeenModal.tsx`: patienter med besök, senast inne först, med namn, ordernummer, varumärke, datum, klockslag och hur länge sedan (de 100 senaste). Ett klick öppnar ordern. Knappen ersatte "Mina beställningar".

## 11. Kvar att göra

1. Radera provsvars-PDF, kön-PDF och reveal-länk automatiskt vid "Avsluta ärende" (se avsnitt 5).
2. Besluta om gallring av övrig patientdata efter avslutat ärende.
3. Valfritt, inte beslutat: en automatisk rad i den redigerade PDF:en, "Rapporten har på patientens begäran redigerats, originalet finns hos Life Genomics".
4. Personalen tar bort könet på riktigt ur PDF-filen (inte med en svart ruta) och kontrollerar könskromosomavsnittet och metadata. Portalen kan inte kontrollera det.
5. Städa gamla stagingmappar på servrarna (`~/mbp-deploy-staging/delivery-*`, `notify-*`, `~/staging-delivery-*` på niptonline.se). Backuperna behålls.
6. Ingen riktig patient har använt flödet än. Mejlmallen för reveal-länken är inte granskad i en riktig mejlklient, och tårtan är inte sedd på riktiga telefoner.
