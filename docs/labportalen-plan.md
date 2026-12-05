# LabPortalen: knapp, bock och ifyllnadsskript (2026-11-21)

Status: **DEPLOYAT 2026-11-22** (PHP + frontend live; `live-sync.sh check`: ALLT I SYNK). Backup: server `~/mbp-backups/labportalen-20261122-000811` (3 PHP-filer + hela portal-katalogen), lokalt `_backups/2026-11-22-labportalen/dist-before`. Frontend-bundle `index-w91NMZrP.js`. PHP-testerna gröna på servern. **Tampermonkey-skriptet är INTE installerat/testat mot riktiga labportalen än** (installeras av användaren: Tampermonkey → nytt skript → klistra in `tools/labportalen-fyll-i.user.js`).

## Flödet i labportalen (manuellt idag)
Inloggning: `https://login.labportalen.se/` (lösenord).
1. Patientöversikt → mata in personnummer → skapa patient (våra patienter finns inte sedan tidigare i organisationen).
2. Skapa remiss → "Skapa remiss som mig själv" → OK.
3. Modal: välj labb, **Synlab eller Unilabs**. Det måste göras **en remiss per labb**, en i taget. Efter första remissen börjar man om från "Skapa remiss".
4. Remisskommentar, alltid samma mening: `Provio/Galenius/Niptonline`.
5. Scrolla ner, dubbelklicka **NIPT** (ensam under "Grupper") så flyttas den till "valda analyser".
6. Spara. Därefter olika flöde per labb (två klick), som personalen gör själv.

## Del 1: knapp och bock "LabPortalen"
- Backend `wordpress-plugin/mbp-portal-api/includes/rest/orders.php`: ny `/orders/{id}/remiss-lp`, kopia av `mbp_portal_set_remiss_giddir`.
  - Meta `_mbp_remiss_lp_at` och `_mbp_remiss_lp_by`, orderanteckning, logg `REMISS-LP-SATT` / `REMISS-LP-BORTTAGEN`.
  - Fälten `remissLpAt` och `remissLpBy` i order-svaret (nära rad 206). Idempotent som Giddir.
- Frontend: `SplitLink` bredvid Giddir i `DetailScreen.tsx` (~rad 1069). Etikett "LabPortalen", ingen logga, `href` = inloggningsadressen. Text "Markera: Remiss skickad" / "Remiss skickad i LabPortalen". Typer i `types.ts`, anrop i `api.ts`.
- Tidslinjen (~rad 2811) får ett steg för LP.

## Del 2: Provitalia (SISTA steget i bygget)
Beslut av användaren 2026-11-21:
- Knappen heter **"Remisser skickade"** (remissen skickas inte till Provitalia; knappen berättar bara att remisserna är klara i båda systemen).
- Den är låst tills både Giddir och LP är markerade.
- Den är det som skickar webhooken `referral_sent` till Provitalia. Idag triggas den av Giddir-bocken (`mbp_pv_wh_enqueue( $order, 'referral_sent' )` i `mbp_portal_set_remiss_giddir`): flytta det till den nya endpointen. Giddir-bocken och LP-bocken blir rena markeringar utan webhook.
- Spärren mot ångra när notisen levererats (`mbp_provitalia_notified`, 409) flyttas till den nya knappen.
- Ångra innan notisen kommit fram tar bort den väntande händelsen, som idag.
- **Ingen bakåtkompatibilitet behövs**: Provitalia har inte börjat jobba och det finns inga riktiga ordrar.
- Uppdatera tidslinjens steg för Provitalia (`DetailScreen.tsx` ~rad 2811, texten nämner Giddir) och `docs/provitalia-api.md` (utskickat dokument, säg till innan ändring skickas vidare). Tester i `tests/provitalia/`.
- Kontrollera vilken katalog som är levande kod (`mbp-portal` eller `mbp-portal-provitalia`) före deploy.

## Del 3: Tampermonkey `tools/labportalen-fyll-i.user.js`
Samma mönster som `doctors-portal-fyll-i.user.js`: `postMessage` från portalen → Tampermonkey-lager (max 5 min) → ifyllnad → radering. Portalen skickar bara personnumret.
- `@match` på portalen och `login.labportalen.se`/labportalens domän (kräver att jag ser sidan).
- Steg: Patientöversikt → personnummer → skapa patient → Skapa remiss → som mig själv → OK → välj labb → kommentar → dubbelklick NIPT → **stopp före Spara**. Skriptet sparar och bekräftar aldrig.
- Efter att personalen sparat: skriptet fortsätter med nästa labb (Synlab först, sedan Unilabs) från "Skapa remiss". Personnumret ligger kvar i lagret tills båda är klara.
- Risk att testa: dubbelklick på listan i ett ramverk kan kräva riktiga mus-händelser; datum/inmatning i fält kan behöva tecken-för-tecken som i Doctors-skriptet.
- Ingen separat "Fyll i"-knapp och inget med hälsodeklarationen att göra: LabPortalen-knappen bredvid Giddir ÄR knappen (klick = öppna labportalen + lämna personnumret till skriptet). Öppet: finns personnumret sparat på Provitalia-ordrar?

## Kartläggning av labportalen (2026-11-21, via Claude in Chrome + utdrag från användaren)
**Toppsidan `login.labportalen.se`** är MudBlazor (Blazor). Alla vyer ligger på `/patient` (ingen adressändring mellan stegen), id:n slumpas vid varje sidladdning → hitta på text. Inmatning kräver riktiga `input`/`change`-händelser.
1. Fliken "Patientöversikt" öppnar dialogen "Sök patient": rullista "Fullständigt Patient ID", textfält "Sök på Patient ID (ÅÅÅÅMMDDNNNN)" (12 siffror, inga streck), knapparna **Sök** och **Lägg upp ny patient**.
2. "Lägg upp ny patient": dialog med Patient ID, Förnamn, Efternamn, Adress… (låsta efter uppslag mot folkbokföringen), knapparna **Mot folkbokföringen**, **Spara**, **Avbryt**. Efter Spara hamnar man på patientsidan (rubrik: personnummer + namn; knappar "Sök patient", "Skapa remiss", "Registrera resultat").
3. "Skapa remiss" → dialog "Skapa remiss för annan remittent": knappen **Skapa remiss som mig själv** (fyller i "Vald remittent: … > Galenius Health AB"), beställningstid (förifylld, rörs ej), **OK**/Avbryt.
4. Efter OK: remissformuläret är en **iframe från `https://eremiss3.infosolutions.se/`** (annan domän → Tampermonkey måste matcha den domänen; GM-lagret delas). ASP.NET WebForms + Telerik:
   - Mottagare: `select#lbxLaboratory`, värde `1` = SYNLAB (förvalt), `12` = Unilabs Laboratoriemedicin. `onchange` gör `__doPostBack` → **formuläret laddas om** (Beställarkod byts, provtagningstid uppdateras, gul banner visas för Unilabs). Välj labb FÖRST, skriv kommentaren sedan.
   - Remisskommentar: `textarea#txtComment` (`name=txtComment`, `onchange/onkeyup=Count(this,1500)`). Fast text: `Provio/Galenius/Niptonline`. "Intern remisskommentar" rörs ej.
   - Grupper: Telerik RadTreeView `#blankett1_rtvorggroups`, noden NIPT = `.rtTemplate > span` med texten NIPT (har en dold undernod "Provtagning för annat lab, utan logistik" som ska lämnas). **Dubbelklick på NIPT** lägger den i `select#blankett1_lbxSelected` (Valda analyser, flervalslista, tom från början).
   - Spara/Skicka trycks av användaren (skriptet rör aldrig knappar i formuläret).
5. Efter att remissen skickats hamnar man på patientsidan igen (remissen syns i patientöversikten) med "Skapa remiss" synlig → nästa labb görs från "Skapa remiss".
6. En gul banner i Unilabs-formuläret säger att funktionen "spara remiss" är avstängd (2026-11-04) och att remissen måste skickas om provtagning ska ske hos Unilabs.
7. Beställarkod: 50993035 (Synlab), 40043601 (Unilabs), förifyllda.

## Skriptet `tools/labportalen-fyll-i.user.js` (v0.1.0, byggt 2026-11-21, EJ TESTAT mot riktiga sidan)
- Portalen skickar bara personnumret. Skriptet visar en ruta på labportalen: "Skapa remiss till Synlab" → hittar/söker patient (har patienten inte lagts upp stannar det och ber dig trycka Mot folkbokföringen + Spara själv, sedan "Fortsätt") → Skapa remiss → som mig själv → OK → i iframen: välj labb, kommentar, dubbelklicka NIPT → **stopp**. Efter att du skickat remissen frågar rutan "Skickade du remissen?" och erbjuder nästa labb (Synlab först, sedan Unilabs).
- Spara/skicka-knappar i formuläret klickas aldrig. "Lägg upp ny patient" klickas bara efter 5 s utan träff på sökningen.
- Osäkerheter att verifiera i test: (a) om dubbelklicks-händelsen via `dispatchEvent` räcker för Telerik-trädet, (b) hur sökrutan beter sig vid noll träffar, (c) att MudBlazor tar emot det inskrivna personnumret.

## Vad som byggdes (2026-11-21)
**Del 1 (alla varumärken):** `/orders/{id}/remiss-lp` (`mbp_portal_set_remiss_lp`, meta `_mbp_remiss_lp_at/_by`, logg `REMISS-LP-SATT/-BORTTAGEN`), fälten `remissLpAt/By`, `SplitLink` "LabPortalen" (text, ingen logga, öppnar `https://login.labportalen.se/`) bredvid Giddir, `ordersApi.setRemissLp`. `SplitLink.logo` är nu valfri.
**LabPortalen-knappen = fyll i-knappen (korrigerat 2026-11-22):** huvudknappen bredvid Giddir öppnar labportalen OCH skickar personnumret till skriptet (`handleLabportalen`, `SplitLink.onOpen`). Personnumret hämtas med samma loggade anrop som "visa personnummer" (`pnrApi.reveal`, inget behöver visas först) och skickas BARA som `personnummer` via `postMessage` (`type: 'labportalen-fill'`). Fliken öppnas först (så att den inte blockeras). Kräver att skriptet satt `data-mbp-lp-script` på `<html>`; annars öppnas labportalen utan ifyllnad och ett meddelande visas. Ingenting läggs i hälsodeklarationens fönster.
**Del 2 (bara Provitalia):**
- Ny knapp **"Remisser skickade"** (menyn: "Markera: Remisser skickade" avstängd tills både Giddir och LabPortalen är bockade; efter markering visas "Ångra markering"). Endpoint `/orders/{id}/remisser-skickade` (`mbp_portal_set_remisser_done`), meta `_mbp_remisser_done_at/_by`, logg `REMISSER-KLARA-SATT/-BORTTAGEN`, fälten `remisserDoneAt/By`.
- Det är nu DEN markeringen som köar/skickar webhooken `referral_sent` (flyttad från Giddir-bocken). Giddir- och LP-bockarna är rena markeringar.
- Krav för att markera: både `_mbp_remiss_giddir_at` och `_mbp_remiss_lp_at` satta (annars 409). Ångra: 409 om `referral_sent` redan är `delivered` (som förut); annars tas den väntande händelsen bort. Medan "Remisser skickade" är satt går varken Giddir- eller LP-bocken att ångra (409 "Ångra Remisser skickade först"). Endast Provitalia-ordrar (andra: 400).
- Partnerstatusen `referral_sent` (`mbp_partner_order_status` i `partner-api.php`) och portalens steg `remiss_skickad` (`mbp_pv_stage` i `partner-results.php`) styrs nu av `_mbp_remisser_done_at` i stället för `_mbp_remiss_giddir_at`.
- Provitalia-kortets tidslinje: Beställning mottagen → Remiss i Giddir → Remiss i LabPortalen → Remisser skickade (+ notisraden) → Provsvar … ("Provsvar uppladdat" visas nu efter Remisser skickade).
- Ingen bakåtkompatibilitet (inga riktiga Provitalia-ordrar finns än).
- `docs/provitalia-api.md` ändrades INTE: betydelsen av `referral_sent` är densamma ("remissen skickad, patienten kan provta").
- Tester uppdaterade: `tests/provitalia/test_webhooks.php` (nytt avsnitt om Giddir/LP/Remisser skickade, spärrar, vanliga ordrar) och `test_results.php` (statuskedjan använder `_mbp_remisser_done_at`). Körs på servern: `php tests/provitalia/<fil>.php <plugin-katalog>`.
- Serverns `~` är `/var/www/minablodprover.se/`; webbroten är `~/public_html/` (alltså ligger `~/mbp-backups/` och tillfälliga mappar i `~` UTANFÖR webbroten). Jag påstod felaktigt tidigare att `~` var webbroten. Testmappar läggs ändå i `/tmp`. I zsh delas inte `for f in $VAR` upp på mellanslag: använd arrayer i deploy-skript.

## Kvar / att verifiera
- Installera skriptet i Tampermonkey (användaren). Deploy av plugin + frontend är gjord.
- Testa skriptet mot labportalen med en testpatient. Osäkra punkter: (a) dubbelklicks-händelsen på NIPT (Telerik) via `dispatchEvent`, (b) sökrutans beteende vid noll träffar (skriptet väntar 5 s, klickar sedan "Lägg upp ny patient" och ber dig trycka Mot folkbokföringen + Spara själv), (c) att MudBlazor tar emot personnumret, (d) att iframens skript kör (Tampermonkey måste få köra på `eremiss3.infosolutions.se`).
- Ordning Synlab → Unilabs och "visa ruta, fortsätt inte själv" är mina förslag; användaren svarade inte på dem.
- Finns personnumret på Provitalia-ordrar (HD-fönstret)? Ej undersökt; Provitalia har inga riktiga ordrar än.
- Äldre kopior `mbp-portal-attr` och `mbp-portal-provitalia` är inte uppdaterade (de saknar partner-API respektive är separata kopior).

## Skript v0.2.0 (2026-11-22)
- Användartest av v0.1.0: dubbelklicket på NIPT (syntetiska händelser) fungerade INTE i verkliga labportalen. Efter att NIPT lagts till manuellt visas en frågetabell ("Frågeställning / Svar / Obligatorisk / Tillhörande") med "Har patienten med sig eget provmaterial?" (select) och "Information inför/till provtagning" (textarea), samt knapparna Spara, Provtagningsvy, Skriv ut remiss, Avbryt.
- v0.2.0 försöker NIPT på fyra sätt i tur och ordning: (1) fullt musförlopp på texten, (2) på noden (.rtIn), (3) samma förlopp injicerat i sidans egen JS-värld, (4) Telerik-API (`$find('blankett1_rtvorggroups')`, markera noden + anropa trädets dubbelklickshanterare). Misslyckas alla visas en "Felsökning:"-rad i rutan som säger vilka som provats.
- Nytt: efter NIPT sätts "Har patienten med sig eget provmaterial?" alltid till "Ja" (hittas via radens text). "Information inför/till provtagning" lämnas orörd tills användaren säger vad som ska stå där.
- jsdom-test uppdaterat (scratchpad lptest/test-form.js): Ja sätts, Spara klickas aldrig, fallbackmeddelandet visas. Osäkert tills det provats mot riktiga labportalen: vilket av de fyra NIPT-sätten som funkar.

## Skript v0.3.0 (2026-11-22): sökningen laddar om hela sidan
- Fynd i riktiga labportalen (Chrome-inspektion): "Sök patient"-rutan har ett dolt fält + textfältet "Sök på Patient ID (ÅÅÅÅMMDDNNNN)" och knapparna Sök / Lägg upp ny patient (inte inaktiverade). Trycker man Sök sker en FULL sidladdning till `https://login.labportalen.se/patient?pID=ÅÅÅÅMMDDNNNN`. Det dödade skriptets pågående körning (v0.1/0.2), som sedan visade "avbrutet steg".
- v0.3.0: ensurePatient går direkt till `/patient?pID=<12 siffror>` (state `stage:'nav'`, `navTried:true`), och efter omladdningen fortsätter labTop av sig självt (auto-resume ~0,8 s efter laddning) → väntar på rubrik + "Skapa remiss" → skapa remiss → iframe. Sökrutan är kvar som reserv (och för "Lägg upp ny patient" om patienten saknas; beteendet för okänt pID på direktadressen är OKÄNT). Fortsätt-knappen nollställer `navTried`.
- jsdom-test (scratchpad lptest/test-top.js): resume på patientsidan går hela vägen till formulär-iframen; fel sida försöker navigera.
