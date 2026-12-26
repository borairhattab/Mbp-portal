# Avvikelsehantering – plan för Mina Blodprover

## Bakgrund

Mina Blodprover och Göta Vaccin ingår båda i Galenius Health AB. Ett liknande avvikelsehanteringssystem (ledningssystem enligt patientsäkerhetslagen 3 kap. och SOSFS 2011:9) har redan byggts och driftsatts för Göta Vaccin, i deras separata WordPress-baserade personalportal. Den lösningen går **inte** att kopiera rakt av hit — Göta Vaccins portal är ett shortcode-baserat WordPress-plugin med `current_user_can()`/wp-admin, medan Mina Blodprover är ett **REST API-plugin (`wordpress-plugin/mbp-portal-api/`) + React-SPA (`portal-frontend/`)** med eget cookie-baserat inloggningssystem (`mbp_portal_users`, roller `agare`/`lakare`).

Den här filen beskriver **vad** som ska byggas (funktionskraven, redan beslutade tillsammans med kunden) så att en session som jobbar direkt i den här mappen kan bygga **hur** (ny REST-route + React-sida), med full kontext om befintliga mönster i `mbp-portal-api` och `portal-frontend`.

## Funktionskrav (beslutade)

En avvikelse är en händelse i vår hantering — **inte** en känd medicinsk risk (t.ex. en normal reaktion vid provtagning räknas inte som avvikelse, motsvarande hur "biverkning" uteslöts hos Göta Vaccin). Exempel: fel prov skickat till fel patient, felaktig eller missad uppgift i en beställning, tekniskt fel som gett fel information till patient, förväxling av patienter, brister i journalföring.

1. **Rapportering**: alla inloggade användare (oavsett roll, `agare` och `lakare`) ska kunna rapportera en avvikelse via ett formulär i React-appen. Fält:
   - Datum för händelsen
   - Vad hände (obligatoriskt)
   - Trolig orsak
   - Hur upptäcktes det
   - Konsekvens för patienten
   - Kunde det förhindrats
   - Valfri koppling till en patient/order (fritext namn + ev. sista siffror personnummer — ingen strukturerad sökning krävs i första versionen)
2. **Synlighet**: inkomna rapporter ska bara synas för rollen `agare` (motsvarar admin/MAL-funktionen hos Göta Vaccin), i en egen vy i React-appen — inte synlig för `lakare` efter inskick (samma "enbart hos admin"-krav som hos Göta Vaccin).
3. **Avisering**: en räknare/badge i navigeringen som visar antal ohanterade ärenden när `agare` är inloggad. Ingen mailavisering.
4. **Bedömning**: `agare` (i rollen som MAL) öppnar en rapport, sätter allvarlighetsgrad (Lindrig / Måttlig / Allvarlig), och vid Allvarlig en Lex Maria-bedömning (Ja/Nej + motivering till IVO). Fyller i beslutad åtgärd och uppföljningsanteckningar.
5. **Statusflöde**: två vyer — "Ohanterade" (default) och "Hanterade". Att spara en bedömning flyttar ärendet till Hanterade.
6. **Kryptering**: fritextfälten kan innehålla patientuppgifter och ska krypteras i databasen, samma princip som `MBP_HD_KEY_B64` för hälsodeklarationer — mynta en ny egen nyckelkonstant, t.ex. `MBP_AVVIKELSE_KEY_B64`, i `wp-config.php`.
7. **Loggning**: inskickning, öppning och hantering ska loggas — antingen i den befintliga `mbp_portal_access_log`-tabellen (om den är generisk nog för nya åtgärdstyper, se `includes/rest/logs.php` och `includes/db.php` rad ~140) eller i en ny dedikerad logg om den befintliga är för hårt knuten till PNR-uppslag. Loggen ska **aldrig kunna raderas** manuellt (samma princip som Göta Vaccins 5-års-regel enligt HSLF-FS 2016:40 4 kap. 9 §) — bekräfta om samma lagringsregel gäller för Mina Blodprovers verksamhet innan ni bygger bort någon raderingsmöjlighet.
8. **Ingen radering av avvikelserapporter** från vare sig `lakare` eller `agare`-sidan i den här första versionen.

## Teknisk riktning (att verifiera/utforska i den här mappen)

- Ny fil `wordpress-plugin/mbp-portal-api/includes/rest/deviations.php`, registrerad som REST-routes under `mbp/v1/`, samma mönster som `includes/rest/pnr.php` och `includes/rest/users.php` (auth-check mot `$user['role']`, se `includes/auth.php` rad ~89 för hur `agare`-kontroll görs idag).
- Ny tabell (`{prefix}mbp_deviation_reports`), skapad i `includes/db.php` enligt samma mönster som `mbp_portal_access_log` (rad ~140).
- Ny React-sida/route i `portal-frontend/src` (kolla `src/components` och ev. routing-uppsättning för hur befintliga sidor, t.ex. Inställningar/Användare, är byggda — matcha samma UI-bibliotek och TanStack Query-mönster som redan används för andra API-anrop).
- Badge/räknare i navigeringen — leta upp hur ev. befintliga notiser/räknare redan visas i gränssnittet (om någon sådan mekanism redan finns) innan en ny byggs från grunden.

## Referens

Göta Vaccins skriftliga rutin (separat dokument hos dem, `Rutin-avvikelsehantering.md`) beskriver samma process i ord: rapportering utan fördröjning → MAL bedömer allvarlighetsgrad och ev. Lex Maria → beslutad åtgärd → löpande uppföljning → årlig patientsäkerhetsberättelse (ansvarig: verksamhetschefen). Mina Blodprover behöver ett eget, motsvarande skriftligt rutindokument — det är inte skrivet ännu och ingår inte i den här filen, men bör tas fram parallellt med den tekniska lösningen.


## Flera verksamheter och kliniker (byggt 2026-12-25, se `tools/deploy-avvikelse-verksamhet.sh`)

Planen ovan skrevs när portalen bara hade en verksamhet. Nu gäller:

- **Verksamhet är obligatorisk** på varje avvikelse: `minablodprover`, `niptonline_se`, `niptonline_no`, `provitalia` (varumärke + marknad, samma indelning som ordernumren MBP/NO/NOR/PV). Kod: `includes/deviation-scope.php`.
- **Order:** valfri, men måste tillhöra vald verksamhet (servern avvisar annars). Personal söker bara bland ordrar i vald verksamhet.
- **Personal** (ägare och läkare) kan rapportera för alla verksamheter. Bara ägaren ser, filtrerar (per verksamhet) och bedömer rapporterna. Räknaren i navigeringen räknar alla ohanterade, även klinikernas.
- **Kliniker** rapporterar i klinikportalen (menyval Avvikelser). Behörigheten styrs av kolumnen `mbp_clinics.services` (kommaseparerade verksamheter), som ägaren ställer in i Inställningar > Kliniker > Samarbetet gäller. Servern kräver att (1) verksamheten finns i klinikens lista (annars 403) och (2) ordern, om en anges, har `_mbp_clinic_id` = kliniken (annars 404, samma svar som "finns inte"). Klinik-id kommer alltid från inloggningen. Kliniken ser inte rapporten igen efter inskick. Högst 10 rapporter per timme och användare. Allt loggas i klinikens revisionslogg (`DEVIATION_REPORTED`).
- **Strömstad:** niptonline.se + niptonline.no. Ingen klinik har Provitalia eller Mina Blodprover. Ny klinik utan val kan inte rapportera något.
- **Tabellen** `mbp_deviation_reports` har fått `reporter_type` (`staff`/`clinic`, id-serierna för personal och klinikanvändare är skilda), `clinic_id` och `business`. Äldre rapporter har `business = ''`: visas som "Ej angiven", eller härleds från ordern om den finns.
- **Ej gjort:** kliniken ser inte status på sina egna rapporter; klinikportalens patientlista och övriga funktioner är fortfarande bara niptonline (behörighetslistan styr än så länge bara avvikelser).
