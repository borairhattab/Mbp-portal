# "Skriv remiss" i orderdetaljen: kartläggning (2026-12-11)

Status: **byggt 2026-12-11, ej deployat** (`tools/deploy-skriv-remiss.sh`). Gäller niptonline-ordrar (remiss-facket finns bara där).

## Kort svar

Går att bygga till stor del av det som redan finns. Portalen skapar PDF:en i webbläsaren (`pdf-lib` används redan för fraktsedlar) och laddar upp den till befintligt remiss-fack. Då behövs ingen ny lagring och patientsidan behöver inte ändras.

## Fälten

Alla fält är förifyllda och går att redigera innan PDF:en skapas.

| # | Rubrik | Förifylls från | Anmärkning |
|---|---|---|---|
| 1 | Remitterande enhet | sparat standardvärde | **text behövs** |
| 2 | Remitterande läkare | inloggad användares namn + titel, annars standardvärde | **namn/titel behövs** |
| 3 | Remissmottagande enhet | sparat standardvärde eller tomt | **text behövs** |
| 4 | Patient: personnummer | `_mbp_pnr_enc` (dekrypteras, loggas) | se risk 1 |
| 4 | Patient: namn, adress, telefon | orderns fakturauppgifter | leveransadressen kan vara en annan |
| 5 | Frågeställning | mall | **text behövs** |
| 6 | Remissdatum | dagens datum | |
| 7 | Anamnes | hälsodeklarationen (`_mbp_hd_enc`, dekrypteras, loggas) | se nedan |

**Anamnes** byggs i denna ordning:
- Provtagningsdatum (`_mbp_sampling_date`, patientens egen rapport) och paket (t.ex. NIPT Pro).
- Graviditetsvecka vid provtagning, räknad från beräknad förlossning med befintliga `mbp_hd_ga_from_edd()`. Exempel: "v. 11+3".
- Hälsodeklarationen: aktuell graviditet, längd och vikt, medicinska uppgifter, som "Fråga: svar". Kontaktuppgifter upprepas inte.

Saknas deklaration eller provtagningsdatum visas en varning och fältet fylls i för hand.

## Gränssnitt

- Knappen **Skriv remiss** i avsnittet Allmänremiss, bredvid "Ladda upp remiss (PDF)". Uppladdning finns kvar.
- Formulär i egen komponent (nya hooks får inte hamna efter den tidiga returen i `DetailScreen.tsx`).
- **Förhandsgranska** → **Spara till ordern**. Finns redan en remiss frågar den innan den ersätts.
- **Ladda ner** en egen kopia.
- Mejlet till patienten skickas som idag bara när du trycker på knappen.

## Teknik

- Ny rutt `GET /orders/{id}/referral-prefill` (inloggad): samlar fälten och loggar att personnummer och deklaration lästs.
- Ny fil för PDF-bygget i frontend (A4, radbrytning, flera sidor, sidhuvud med personnummer på varje sida).
- Uppladdning via befintlig `POST` för remiss (kryptering, loggning, orderanteckning följer med).
- Standardvärden (1, 3, 5) sparas som inställning, redigerbara av ägaren.
- Typsnitt: `pdf-lib`:s standardtypsnitt klarar å, ä, ö men kraschar på vissa andra tecken (t.ex. ć). Bygg in ett typsnitt.
- Formulärets innehåll sparas inte separat, bara PDF:en.

## Risker att ta ställning till

1. **Personnumret kan vara raderat.** "Flytta till journal" tar bort det från ordern. Då får det hämtas ur hälsodeklarationen eller skrivas in. Patienten kan dessutom inte öppna remissen, eftersom nedladdningen kontrollerar mot orderns personnummer.
2. **PDF:en raderas automatiskt** (7 dagar efter första nedladdning, senast 30 dagar). En remiss är en journalhandling, så en kopia behöver sparas i journalen (jfr to-do: Vivi Care).
3. **Underskrift.** PDF:en är inte signerad. Räcker utskrivet läkarnamn för mottagaren?
4. **Vem får skriva remiss?** Portalen har rollerna ägare, läkare och personal. Förslag: bara ägare och läkare.

## Frågor till ägaren

1. Texten för remitterande enhet, remitterande läkare och mottagande enhet.
2. Vart går remissen, och vilken standardtext ska frågeställningen ha? Eftersom provtagningsveckan ska med antar jag att det är vidare utredning efter ett svar, t.ex. "Förhöjd sannolikhet för ___ vid NIPT. Tacksam för bedömning och vidare utredning."
3. Hela hälsodeklarationen i anamnesen, eller bara det medicinskt relevanta (utan t.ex. "vill du veta kön")?
4. Behövs NIPT-resultatet som eget fält, eller räcker frågeställningen?

## Bygge

Ett steg: rutt + formulär + PDF + inställningar, test lokalt med påhittade uppgifter, förhandsvisning av PDF:en för godkännande, sedan deploy via `tools/ship.sh` med backup och rollback.

## Ägarens beslut och avsteg i bygget (2026-12-11)

- Remitterande enhet: Nipt Online, Galenius Health AB, Gamla vägen 1, 426 77 Västra Frölunda.
- Mottagande enhet fylls i för hand efter samråd med patienten.
- Remitterande läkare = ansvarig läkare på ordern (krävs).
- Anamnes: analys, provtagningsdatum, graviditetsvecka, hela "aktuell graviditet", tidigare graviditeter och födslar, ärftlighet, BMI. Övriga medicinska svar tas inte med.
- Frågeställningen har förslaget som mall; `___` måste fyllas i innan remissen kan sparas.
- Standardtexterna ligger i `includes/rest/referral.php`, inte som inställning i portalen.
- Inget typsnitt är inbäddat: tecken utanför standardtypsnittet skrivs utan accent och visas som varning i formuläret.
- Layout (ägarens val av tre förslag): blankett med rutor, rubrik "Allmänremiss", ingen signaturruta.
- Önskemålet om att få veta fostrets kön tas inte med i remissen.

## Anamnesen som löpande text (2026-12-11)

Ersätter punktlistan. Mall "Inkonklusivt NIPT" i `referral.php`, ägarens text. Provtagning 1 och 2 tas ur kit-historiken ("Nytt kit") och aktuell rapport. Luckor skrivs `___` och spärrar sparning. Mall "Högrisk NIPT" (senaste provet) tillagd samma dag. Mallen väljs i formuläret, ingen är förvald.

**Tom remiss (2026-12-11):** tredje val i formuläret. Frågeställningen är tom och anamnesen innehåller hela hälsodeklarationen rad för rad (utom namn, kontaktuppgifter, personnummer och önskemål om fostrets kön) samt provtagningsdatum. Formuläret påminner om att stryka det mottagaren inte behöver.
