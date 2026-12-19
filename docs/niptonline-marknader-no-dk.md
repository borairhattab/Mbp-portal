# niptonline.no och niptonline.dk: kartläggning och beslut (2026-12-19)

Status: **underlag och beslut, inget byggt.** Skrivet efter genomgång av koden i `wordpress-theme/niptonline/` och `wordpress-plugin/niptonline-checkout/`. Det som står som "verifierat" är läst i koden eller testat. Det som står som "ej kartlagt" är det inte.

Hör ihop med `docs/norge-klinik-plan.md` (norska ordrar, klinikportal Strömstad).

## 1. Beslut

- Ägaren har köpt domänerna niptonline.no och niptonline.dk och ett webbhotellpaket per domän (Simply Basic, 29 kr första året). Andra året kostar paketet ca 2 000 kr/år plus ca 200 kr/år för domänen (ägarens uppgift).
- **Under det första året byggs .no och .dk som kopior av niptonline.se** (egen WordPress per domän, samma tema och samma plugin `niptonline-checkout`). Under året utvärderas marknaderna.
- **Den långsiktiga lösningen avgörs inom året** (före förnyelsen, ca 2027-12). Mål: behålla domänerna men inte betala för ett webbhotell per domän. Alternativen finns i avsnitt 3.
- Danmark: samma modell som Sverige (kit hem, provtagare). Provtagaren är under förhandling. Danmark är inom EU.
- Norge: Strömstad-kliniken (kit på lager) och, senare, Provio-kliniker i Sverige. Se norge-klinik-planen.
- Ordrarna ska ligga i samma portal. Förslag: ett fält `marknad` (SE/NO/DK) på ordern, med flagga, valuta och egen flik. Inte en särlösning per land.

## 2. Teknisk inventering av niptonline.se (verifierad i koden)

niptonline.se är en "headless" frontend. All order-, patient- och Stripe-hemlighetsdata ligger på minablodprover.se (MBP). På niptonline.se finns bara Stripes publika nyckel.

| Funktion | Hur den fungerar | Kan vara statisk? |
|---|---|---|
| Innehållssidor (75 mallfiler i temat) | PHP bara för header/footer, delade block och JSON-LD. Inget kontaktformulär (bara `mailto:`) | Ja |
| SEO (title, meta, hreflang, schema, noindex), sitemap, robots | PHP/WordPress vid sidvisning | Ja, genereras vid bygget |
| Ortssidor och listor på `/har-finns-vi/` | Läser kliniklistan från nattlig Provio-synk (WP-option) | Ja, men bygget måste köras om när datan ändras |
| Provio-kartan | `embed.js`/iframe från provio.nu i webbläsaren, bakom samtycke | Ja, samtycket måste ersättas |
| Kassa (`kassa.php`, `checkout.js`, Stripe.js) | Formulär och betalning körs i webbläsaren | Ja |
| Kassans anrop (checkout, confirm, rabattkod, order-status, ga-confirm) | PHP-proxy server-till-server mot MBP | **Nej, kräver ett serverled** |
| Paketlistan och priser | Cachad serverkopia, cron var 4:e minut | Delvis: kan hämtas i webbläsaren via proxy |
| Patientsidan `/nipt-process/` (2 353 rader) | Nästan allt är JS i webbläsaren; PHP skickar bara in API-adresser och logga | Ja |
| Patientsidans anrop (15 tillåtna sökvägar), PDF-hämtning (provsvar, remiss, reveal) | Samma proxy, PDF:en är binär | **Nej, kräver ett serverled** |
| Reveal-sidan `/avslojande/` | `reveal.js` i webbläsaren, plus proxyn | Ja, plus proxy |
| Kortlänk `/p/<kod>` | Servern slår upp koden mot MBP och svarar 302 | **Nej, kräver en liten serverfunktion** |
| Närmaste klinik (`clinics-near`) | Postnummertabell (528 KB, bara svenska postnummer), avståndsberäkning, stryp per IP | Ja i princip (ren beräkning) |
| Provio-synk nattetid | WP-cron 03:30, diff, mejlrapport, larm | **Nej, behöver ett schemalagt jobb** |
| Omdömen `[niptonline_omdomen]` | Hämtas server-till-server, cache 1 h | Delvis |
| Paketstatistik i kassan | Egen databastabell + WP-adminwidget + CSV | Nej, ersätts av Umami-händelser eller tas bort |
| Umami, UTM-skriptet | Ren JS, cookielöst | Ja |
| Cookie-samtycke (Complianz) | Styr kartan och sparandet av gclid. Annonsattributionen är avstängd i koden (`ATTR_ENABLED = false`) | Måste ersättas |
| W3 Total Cache | Sidcache | Behövs inte |

### Viktiga fynd
1. **Proxyn är obligatorisk.** Koden förklarar att Simplys botvägg blockerar webbläsaranrop direkt mot minablodprover.se men släpper igenom PHP-anrop från niptonline.se. Test 2026-12-19: ett direkt anrop utifrån (skrivskyddat, mot den publika paketlistan) gav **HTTP 454** från Simply oavsett Origin-header. Webbläsarfallet (cross-origin XHR) är inte självständigt testat, det bygger på kodkommentaren.
2. **Okänt:** om Simplys botvägg släpper igenom en Cloudflare Worker eller liknande, och om den släpper igenom ett webbläsaranrop från .no/.dk mot niptonline.se:s befintliga proxy. Båda måste testas innan man bygger statiskt.
3. **Lågkostnadsidé:** behåll niptonline.se:s WordPress som API-gateway för alla marknader. .no/.dk blir då statiska sajter på gratis hosting och anropar `niptonline.se/wp-json/niptco/v1/...`. Kräver bara CORS för de nya domänerna. Ej testat.
4. **Nattsynken av kliniker behöver bara köras på niptonline.se** (ägarbeslut). De andra sajterna hämtar kliniklistan via ett läsanrop dit. Gäller bara svenska Provio-kliniker. Danmark får egen provtagare som inte finns i Provio.
5. **Samtycke = cookiesamtycke, inte patientens samtycke.** Patientens samtycke ligger i hälsodeklarationen på MBP och påverkas inte. Kartan behöver samtycke (marknadsföringskategori). gclid-sparandet kan tas bort (beslut 2026-12-13: inget rapporteras till Google). En egen "Visa kartan"-ruta som laddar iframen först vid klick kan ersätta bannern. Om det räcker rättsligt är en fråga för DPO och är inte avgjord.
6. Korrigering av tidigare uttalande: det finns inget kontaktformulär, och inga texter redigeras i en editor. Kliniklistorna hämtas nattetid, inte vid sidvisning.

### Ej kartlagt
- Innehållet i WordPress-databasen på niptonline.se (sidorna kassa, tack, nipt-process, avslojande, patientportalen och cookie-policy ligger där med shortcodes).
- Live-inställningar för Complianz, W3TC och andra plugin, samt `wp-config.php`-konstanter.
- **Patientresans texter i MBP-backend:** mejlmallar, SMS, hälsodeklarationens formulär och enkäten, remiss- och provsvars-PDF:er. De är på svenska och behöver en språkstrategi för norska/danska patienter (och vilket språk läkaren skriver svar på). Inte inventerat.
- Alla svenska texter som ligger hårdkodade i `functions.php`, `landing-components.php`, `checkout.js` och `nipt-process.php` (patientsidan har över 2 000 rader med strängar).
- Hur .no/.dk ska hantera hreflang mellan domänerna.

## 3. Hosting: alternativ för långsiktigt

Simply-uppgifter är ägarens eller sökresultat, inte verifierade mot Simply:

1. **Extra domäner på ett befintligt webbhotell med en gemensam WordPress** (flerspråksplugin med en domän per språk). Simply anger obegränsat antal extra domäner per webbhotell, men inte om de kan visa en egen webbplats. Måste bekräftas med Simplys support. Berör sajten som är live, så testas i en testkopia först.
2. **Statiska sajter på gratis hosting** (Cloudflare Pages, Netlify) med niptonline.se som API-gateway (fynd 3). Nästan noll löpande kostnad, men en byggtid och en omskrivning av innehåll till filer.
3. **Bara omdirigering** från domänerna till en undersida på niptonline.se. Billigast, men ingen egen domän i adressfältet.
4. **Ett webbhotell per domän** (som idag). Enklast och säkrast, men dyrast.

Frågor att ställa till Simplys support: (a) kan en extra domän få egen mapp, egen WordPress och egen databas på samma webbhotell? (b) följer SSL med på extra domäner? (c) kan en domän behållas utan webbhotell, och till vilket pris?

## 4. Sidbeslut för .no och .dk

Temat har 75 mallfiler: 29 ortssidor, 19 tillståndssidor (Faktakollen), 26 övriga och startsidan. Dessutom finns tre sidor som bara ligger i databasen (nipt-process, avslojande, cookie-policy). Ordvolymerna är ungefärliga: text som ligger i PHP-arrayer (till exempel FAQ-svar) kan vara underräknad.

### A. Översätt (innehållet gäller alla länder) — 28 sidor, ca 7 800 ord
- **Om NIPT:** `om-nipt`, `nipt-vecka-10`, `nipt-tillforlitlighet`, `nipt-begransningar`, `nipt-tvillingar`
- **Paketjämförelse:** `jamfor-provpaket`
- **Labbet:** `var-analyseras-ditt-prov` (labbet ligger i Göteborg för alla marknader, Swedac-ackrediteringen är en styrka)
- **Faktakollen:** indexsidan och 19 tillståndssidor (`faktakollen-data.php`, ca 3 400 ord)
- **Patientportalen:** `patientportalen` (funktionell sida, översätts)

### B. Översätt och skriv om landsspecifika stycken — 10 sidor, ca 10 300 ord
- `front-page`: hero, "hela Sverige", antal ställen, priser
- `nipt-pris`: nya priser i NOK/DKK, betalmetoder
- `nipt-barnets-kon`: stycket "fullt tillåtet i Sverige" ska verifieras per land
- `nipt-eller-kub`: det offentliga erbjudandet skiljer sig per land
- `privat-nipt`: handlar om Sveriges regioner, remiss och offentligt erbjudande
- `om-oss`: IVO, "hela Sverige", vårdgivarens ställning i andra länder
- `kontakt`: "1177 Vårdguiden" och 112 byts mot landets motsvarighet (ska verifieras)
- `vanliga-fragor` (3 520 ord): stycken om regioner, KUB, orter, Swish och PostNord
- `sa-gar-det-till`: flödet skiljer (Norge: Strömstad eller kit hem med tull; Danmark: kit hem och provtagare), betalmetoder (Swish byts mot Vipps/MobilePay), PostNord-ombud
- `har-finns-vi`: Norge får Strömstad plus Provio-klinikerna i Sverige. Danmark får egen provtagare, kartan gäller inte.

### C. Juridiska texter, skrivs per land med jurist/DPO — 2 sidor (+1 i databasen), ca 2 300 ord
- `kopvillkor`: svensk lag, momsfrihet enligt mervärdesskattelagen, ångerrätt enligt svensk lag
- `integritetspolicy`: Galenius Health AB, patientdatalagen, personnummer
- `cookie-policy` (databassida): bara om en cookiebanner finns kvar

### D. Funktionella sidor (kassa och patientflöde) — 2 sidor (+2 i databasen)
- `kassa`, `tack`, `nipt-process`, `avslojande`: översätts, och fält ändras: id-nummer (fødselsnummer/CPR som reservnummer, ej låst till svenskt format), postnummer och adressformat, valuta, betalmetoder, momstext.

### E. Svenskspecifikt: bygg inte för .no/.dk — 33 sidor, ca 16 800 ord
- **29 ortssidor** (`nipt-<stad>`): bygger på svenska orter och Provio-kliniker. Ersätt senare med motsvarande sidor för Strömstad (Norge) och danska provtagarorter (Danmark) om SEO motiverar det.
- **`jamforelse`** ("Vi tål att jämföras"): jämför mot svenska aktörer och "svensk vårdgivare registrerad hos IVO". Byggs om per marknad först när det finns en konkurrentanalys för landet.
- **`prismatchning`**: matchning mot svenska konkurrenters totalpris. Gäller inte andra marknader.
- **`en` och `ar`**: språksidor för Sverige. Ingen motsvarighet planeras.

## 5. Nästa steg (inget gjort)
1. Besluta språk och ton: norska (bokmål) och danska.
2. Bestäm hur patientresans backendtexter ska hanteras (mejl, SMS, hälsodeklaration, PDF:er) innan något öppnas för försäljning.
3. Fråga Simplys support enligt avsnitt 3.
4. Kör testet för statisk lösning: en testsida på en egen testdomän som anropar proxyn på niptonline.se (löser CORS- och botväggsfrågan).
5. Verifiera lokalt: reglering av NIPT och könsbesked, marknadsföring av hälsotjänster, tull/moms på kitet (Norge), och vilken svensk vårdgivare som får ta emot norska och danska patienter.
6. Lägg `marknad` på ordern och generalisera klinikportalen till "klinik tillhör en marknad".
