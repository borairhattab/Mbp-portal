# PostNord-integration: spårning i orderdetaljen och fraktsedel via API

Status: **fas 1 (kartläggning mot sandlådan) klar 2026-11-29, inget byggt i portalen.** Se avsnitt 3b. Sandlådenyckeln ligger i `.secrets/postnord.txt` (`sandbox=`).
Ersätter på sikt Tampermonkey-skriptet (`tools/postnord-fyll-i.user.js`, se `docs/postnord-fyll-i.md`).

## 1. Mål

1. Se var paketet är direkt i orderdetaljen, utan att gå till PostNords sida.
2. Skapa fraktsedeln direkt från portalen via PostNords API, så att försändelsenumret sparas automatiskt och
   Tampermonkey-skriptet (och dess risker) kan tas bort.
3. På sikt: låta "kitet är levererat" styra påminnelse-SMS:et i stället för ett fast antal dagar (se `todo_doctor_auto_message`).

## 2. Nuläge (verifierat i koden 2026-11-29)

- Fraktsedeln skapas på PostNords webbplats via en sparad fraktmall (`POSTNORD_TEMPLATE_URL` i `DetailScreen.tsx`).
  Knappen **PostNord** öppnar mallen, och Tampermonkey-skriptet fyller i fälten från portalen via `window.postMessage`.
- Portalen sparar bara en manuell markering: `_mbp_postnord_at` / `_mbp_postnord_by` ("Fraktsedel skapad"), endpoint `POST /orders/{id}/postnord`.
- **Försändelsenumret sparas inte.** Därför går det inte att fråga PostNord om status i dag.
- Orderdata som redan finns: leveransnamn och adress uppdelade för PostNords fält (`customer.shipTo`), mobil i E.164, e-post.
- Kitet skickas ut till patienten; patienten lämnar sedan kitet hos **PostNord-ombud** (inte brevlåda).

## 3. Det som är oklart och måste verifieras mot PostNords officiella dokumentation

Uppgifter hittills kommer delvis från sekundära källor. Ingenting nedan får byggas på innan det är bekräftat.

| Fråga | Varför det spelar roll |
|---|---|
| Hur skickas API-nyckeln (query-param `apikey` eller header)? | Avgör hur anropen byggs |
| Finns uppslag på **egen referens + kundnummer** (`findByReference`)? | Då räcker ordernumret i referensfältet, inga försändelsenummer behöver sparas |
| Vilket API skapar fraktsedel (Shipping/Booking, EDI) och krävs särskilt avtal på kundnumret? | Ägaren har ett kundnummer, men API-rätten kan behöva aktiveras av PostNord |
| Vilka tjänstekoder (service codes) gäller för kit ut till patienten och för returen? | Fel tjänst kostar pengar |
| Hur ser returen ut: förbetald fraktsedel i kitet, QR-kod hos ombud eller annat? | Styr om vi skapar en eller två etiketter per order |
| Etikettformat (PDF/ZPL), pappersstorlek och skrivare | Styr vad API:et ska returnera |
| Anropsgränser och pris per anrop | Styr hur ofta vi får hämta status |
| Vilka uppgifter Track & Trace returnerar om mottagaren | Portalen ska bara visa status, aldrig onödiga personuppgifter |

## 3b. Fas 1-resultat: bekräftat mot sandlådan (2026-11-29)

Allt nedan är provat med sandlådenyckeln mot `https://atapi2.postnord.com` (produktion: `https://api2.postnord.com`). Inga riktiga försändelser eller patientuppgifter.

| Fråga | Svar (bekräftat) |
|---|---|
| Hur skickas nyckeln? | **Query-param `apikey`.** Header `X-API-KEY` ger 403 "Missing API Key"; fel nyckel ger 403 "Invalid API Key". |
| Spårning | `GET /rest/shipment/v5/trackandtrace/findByIdentifier.json?apikey=…&id=<försändelsenr>&locale=sv` ger 200. Okänt nummer ger `{"TrackingInformationResponse":{"shipments":[]}}` (tom lista, inte fel). |
| Uppslag på egen referens | `findByReference.json` finns men kräver **`customerNumber`** (400 annars). Kräver alltså kundnumret. |
| Skapa fraktsedel | **Fungerar med din nyckel.** `POST /rest/shipment/v3/edi/labels/pdf?apikey=…&paperSize=LABEL` (även `/edi/labels/zpl` och `/edi` utan etikett). Ingen särskild aktivering behövdes i sandlådan. |
| Vad svaret innehåller | `bookingResponse.bookingId`, `idInformation[0].ids[0].value` = **försändelsenummer (itemId, 20 siffror)**, `urls[0].url` = spårningslänk, `labelPrintout[0].printout.data` = **etiketten som base64-PDF** (`labelFormat: PDF`, ca 16 kB, en sida). Etiketten har egen referens (vårt ordernummer) och streckkod. |
| Kostnad | PostNords Booking API-sida: gratis att använda, ingen avgift per etikett eller anrop, du faktureras bara för försändelser som skickas. Du måste vara PostNord-företagskund. |

**Minsta fungerande bokning (provad, sandlåda):** JSON `EdiInstruction` med `messageDate`, `messageFunction:"Instruction"`, `messageId`, `application{applicationId,name,version}`,
`updateIndicator:"Original"`, och `shipment[0]` med `shipmentIdentification.shipmentId:"0"`, `dateAndTimes.loadingDate`, `service.basicServiceCode`, `numberOfPackages`,
`totalGrossWeight{value,unit:"KGM"}`, `references[{referenceNo, referenceType:"CU"}]`, `parties.consignor` (`issuerCode:"Z12"`, `partyIdentification{partyId=kundnummer, partyIdType:"160"}`, `party`),
`parties.consignee.party` (`nameIdentification.name`, `address{streets:[…], postalCode, city, countryCode}`, `contact{contactName, emailAddress, smsNo}`) och `goodsItem[{packageTypeCode:"PC", items[{itemIdentification.itemId:"0", grossWeight}]}]`.
Adressfältet heter `streets` (lista), inte `streetName`. Provpayloaden ligger i scratchpad (`pn/book2.json`), ska flyttas in i koden i fas 3.

**Det sandlådan INTE kunde besvara (kräver ditt kundnummer/produktion):**
- Sandlådan varnade: *"Invalid Customer Number for Application Id … LOG mode, soon to be activated"*. Idag loggas det bara, men **PostNord kommer att börja kräva giltigt kundnummer kopplat till vårt applicationId.** Det avgör vi i fas 3 med riktiga kundnumret; applikations-id:t (1438 i provet är ett exempel) ska bekräftas av PostNord.
- **Spårningssvarets innehåll** (status, händelser, tider): sandlådans testförsändelser spåras inte (tom lista), så svarsformen är oprovad. Provas först med en riktig försändelse i produktion (en läsning, inga ändringar).
- Vilken **tjänstekod** ni använder idag. Provet använde 19 ("PostNord Service Point" på etiketten); jämför med era skärmdumpar av fraktmallen.
- Retur: oprovad. PostNord erbjuder även QR-kod för etikettfri retur hos ombud (Booking API).
- Tidpunkt: `loadingDate` är avlämningsdag; ska väljas så att kitet inte bokas för en passerad dag.

**Slutsats för beslutspunkten:** vi kan skapa fraktsedeln via API och få försändelsenumret direkt, så **fas 2 (spårning) och fas 3 (fraktsedel) kan byggas ihop**: numret sparas på ordern när etiketten skapas och spårning slår upp på det. Referensuppslag behövs inte. Äldre ordrar utan sparat nummer får fortsatt manuell länk, eller inklistrat nummer.

## 3c. Nytt underlag från ägaren (2026-11-29): Life Genomics som avsändare + returetikett

- Ägaren har **två kundnummer**: Galenius (Galenius betalar, används idag) och **Life Genomics (Life Genomics betalar)**. Det senare ska börja användas.
- Nytt flöde: **kunden är mottagare** (adress från ordern), **avsändare = Life Genomics**, och kunden får **samtidigt en returetikett** för att skicka provet tillbaka direkt till Life Genomics.
- Konsekvenser för bygget:
  - Kundnummer och avsändaruppgifter ska vara **inställningar** (inte hårdkodade), så vi kan välja Life Genomics (nytt) eller Galenius (reserv) och byta utan ny kod. Troligen separat nyckel/applikation per kundnummer: bekräfta med PostNord.
  - **Retur**: oklart om det är en andra försändelse (Life Genomics som mottagare, patienten som avsändare) eller en PostNord-returtjänst kopplad till utskicket (QR/etikett i paketet). Sökning visar att PostNord har returprodukter (Return Drop Off, QR-retur kopplad till MyPack Collect/Home, Return Pickup), men **koden och hur den kopplas i EDI-anropet är obekräftat**. Provas i sandlådan i fas 3 och bekräftas med PostNord.
  - Kostnaden hamnar hos Life Genomics: kontrollera i avtalet att **returen faktureras samma kundnummer** och vilken tjänst som gäller.
  - Personuppgifter: patientens adress skickas till PostNord med Life Genomics som avsändare. Life Genomics är redan mottagare av provet; avgör om integritetsunderlaget/biträdesavtalet behöver nämna det.
  - Alla andra tillägg i plan avsnitt 3 gäller fortfarande (spårning på sparat nummer; Tampermonkey tas bort först efter stabil användning).
- **Avsändare (skärmdump från ägaren 2026-11-29, PostNord-portalens "Avsändare"):** Life Genomics AB, **kundnummer 20999769**, Odinsgatan 28, 411 03 Göteborg, info@lifegenomics.se.
  Sandlådetest med detta som `consignor` gav OK + etikett, men samma varning "Invalid Customer Number for Application Id" (LOG mode). Förväntat: sandlådan känner inte till kundnumret; avgörs mot produktion med rätt nyckel/applikation.
- **Tjänst (ägaren 2026-11-29):** ni använder **Home Small Prio** (PostNord Home Small Prio) och vill kunna skapa **returetikett samtidigt**, som går tillbaka till Life Genomics.
  Provat i sandlådan: kod **17 = PostNord Home**, 18 = Business, 19 = Service Point, 85 = Part Loads fungerar; 22, 28, 54, 72–79, 89 avvisas ("unable to allocate id for this basicServiceCode … customer number"), 30 ogiltig, 87 "soon to be decommissioned".
  Koden för **Home Small Prio hittades inte**: en norsk PostNord-text anger kod 72 för MyPack Home Small (avvisad i svensk sandlåda), PostNord har döpt om MyPack Home Small till PostNord Home Small (maj 2025) och Prio är en egen produkt. **Koden måste läsas ur en riktig fraktsedel/fraktmall (etiketten skriver ut tjänstekoden) eller bekräftas av PostNord**, annars riskerar vi fel produkt och pris.
- **Avläst i PostNords företagsportal (ägarens inloggning, 2026-11-29, bara läsning):**
  - Konto: Life Genomics AB (kundnummer 20999769). Två sparade mallar, båda med beskrivning "niptonline.se": **Home Small Prio** och **Service Point**.
  - **Home Small Prio:** max längd 60 cm, längd+bredd+höjd max 90 cm, **max vikt 3 000 g**. Mottagarfält: för- och efternamn, C/o, adressrad 1 och 2, land, postnummer, postort, portkod, mobil, e-post. Under "Avancerat": Återförsäljar-ID, Sortpos, Söktagg (alla valfria).
  - Försändelsenummer för Home Small Prio ser ut som `UI020231096SE` (13 tecken, S10-format), alltså inte 20-siffrigt som i sandlådetestet med kod 19/17. Bokningssvarets `itemId` för Home Small Prio ska därför kontrolleras i fas 3 (formatet påverkar spårning och validering).
  - **Retur = "Skapa retur" på en redan skapad försändelse.** Dialogen säger: *en QR-kod skapas som returavsändaren kan visa hos ett ombud för att få fraktsedeln utskriven*; man kan välja att skicka QR-koden direkt till returavsändaren som **SMS och/eller e-post**. Det är alltså **ingen färdig etikett i paketet** utan en QR-retur (patienten lämnar hos ombud, vilket stämmer med "lämna hos postombud"). Menyn "Skapa" innehåller bara Tullfakturor.
  - Tjänstekoden för Home Small Prio visas inte i portalens gränssnitt. Behöver fortfarande bekräftas: koden för Home Small Prio och hur QR-retur skapas via Booking API (PostNord anger att Booking API stöder QR-koder för etikettfri retur, kopplat till MyPack Collect/Home).
- **Returetikett (ägaren 2026-11-29, skärmdump från mottagarsteget i portalen):** under **"Leveranstillägg"** finns tre val: *Skriv ut fraktsedel på ombud*, *Endast postlåda* och **"Inkludera fraktsedel för retur"** (ikryssat). Life Genomics brukar använda det, så returetiketten följer med paketet till patienten. Detta ersätter min tidigare slutsats om QR-retur ("Skapa retur" i efterhand är en annan, senare väg).
  Sandlådeprov: tilläggstjänster anges i EDI som lista `service.additionalServiceCode: ["F5"]` (objektformat ger 500). Jag provade alla tvåteckenskoder mot tjänst 17: 41 godkänns. På etiketten skrivs **F5 = "Förberedd retur"** (troligen "Inkludera fraktsedel för retur") och D1 = "Return to Sender" (obeställbart, annan sak). F5 gav en etikett och ett försändelsenummer, **inget separat returdokument i svaret** (en sida, `printoutComposition` oförändrad), så det är **oklart om returetiketten skapas först i produktion, i en andra sida/andra anrop, eller via PostNords returflöde.** Måste jämföras med en riktig fraktsedel från portalen (PDF med retur) eller bekräftas av PostNord innan fas 3.
  Godkända tilläggskoder för tjänst 17 i sandlådan: A2 A5 A6 A7 A8 B7 B8 C2 C4 C5 C6 C7 D1 D2 D3 D4 E1 E8 F5 G3 G5 H1 H9 M5 M7 V5 W1 X9 Z2 11 19 21 23 27 29 30 45 47 52 54 90 (D8, F1, F2, V2, 24 kräver extra fält; 39 kräver kundnummer).
- **RIKTIG ETIKETT från portalen (ägarens egen testförsändelse, 2026-11-29) – avgör designen:** "Inkludera fraktsedel för retur" skapar **två försändelser** som skrivs ut på **en sida med två etiketter**:
  - **Höger, utgående:** *PostNord Home Small Prio*, kundnummer 209 99769, avsändare Life Genomics AB, mottagare patienten, tillägg **"LEVERANS VID DÖRR"**, vikt 500 g, referens "Exempt Human Specimens", försändelsenummer i **S10-format** (`UI 02 098 405 1 SE`). Ingen numerisk tjänstekod syns på den etiketten.
  - **Vänster, retur:** *PostNord Return*, **tjänstekod 24**, avsändare patienten, mottagare Life Genomics AB, samma referens, vikt 0,5 kg, eget försändelsenummer (18 siffror, `(00) 5731…`, annan serie än utgående).
  - I portalens lista visas de som två rader: "Home Small Prio" (patienten) och "Return" (Life Genomics).
  - Sandlådan: **tjänst 24 = "PostNord Return" fungerar** (tidigare gissad F5 "Förberedd retur" var fel spår). Home Small Prio finns **inte** bland tvåsiffriga koder i sandlådan (17 Home, 18 Business, 19 Service Point, 20 Return Pickup, 24 Return, 57 Parcel Special m.fl.); koder som 22, 28, 54, 72–79 avvisas med "unable to allocate id" för kundnumret. Home Small Prio ger S10-nummer, så det är en annan produktfamilj än de SSCC-baserade, och måste bokas med sin egen kod som sannolikt först går att verifiera i produktion eller via PostNord.
  - **Plan för fas 3 (justerad):** boka två försändelser i samma flöde: (1) utgående Home Small Prio + tillägget "leverans vid dörr", (2) retur med tjänst 24 där avsändare = patienten och mottagare = Life Genomics; slå ihop till en PDF med två etiketter (eller två PDF:er); spara **båda** försändelsenumren på ordern; spåra utgående för "kit levererat".
  - Öppet: exakt `basicServiceCode`/tillägg för Home Small Prio och "leverans vid dörr" (fråga PostNord eller läs ur Track & Trace-svaret för en riktig försändelse i produktion: `service`-fältet), och vad retur kostar/faktureras på (kundnummer 209 99769).
- **LÖST 2026-11-29: Home Small Prio = basicServiceCode 86.** Ägaren påminde om att Home Small Prio tidigare hette Varubrev (1:a klass). PostNords särskilda villkor (maj 2026) anger: *Varubrev döps om till PostNord Home Small den 4 maj 2026; produktkod 11 blir PostNord Home Small och produktkod 86 blir PostNord Home Small Prio* (Home Small = tidigare Varubrev Ekonomi). Sandlådan bekräftar: **86 ger etikett "PostNord Home Small Prio"**, kundnr 209 99769, **"LEVERANS VID DÖRR" som standardtillägg**, S10-nummer (`UU…SE`), identisk med ägarens riktiga etikett. 11 = "Postnord Home Small". (Mitt tidigare svep missade 86 för att etiketttexten inte lästes.)
  **Fullt flöde provat i sandlådan (ett anrop):** `shipment[]` med två poster: (1) `basicServiceCode:"86"`, consignor Life Genomics (kundnr 20999769), consignee patienten; (2) `basicServiceCode:"24"` (retur), consignor/consignee ombytta (patienten avsändare, Life Genomics mottagare, kundnummer-blocket på Life Genomics-sidan). Resultat: OK för båda, **två försändelsenummer** (`UU…SE` utgående, 20 siffror retur), **två `labelPrintout`** (en PDF per försändelse) och en spårningslänk vardera. Kundnummervarningen (LOG mode) kvarstår tills produktionsnyckel.
  Provpayload: `pn/pair.json` i scratchpad; flytta in i koden i fas 3. Kvar att verifiera i produktion: att returens avsändare/kundnummer faktureras rätt, och att de två PDF:erna kan läggas sida vid sida på en sida som i portalens utskrift (A5/etikettstorlek, `paperSize`).
- **UTSKRIFT (ägarens krav 2026-11-29): ska skrivas ut exakt som den riktiga PDF:en** så den fungerar på ägarens etikettskrivare. Mått på ägarens PDF: **A4 stående (595×842 pt), en sida, två etiketter sida vid sida, var och en en halv A4-bredd (≈298 pt) och ≈538 pt hög, överkant ≈149 pt från sidans topp, streckade skärlinjer; vänster = retur (PostNord Return, kod 24), höger = utgående (Home Small Prio).** Originalet är skapat av Labelary via PostNords portal.
  Provat: API:et ger **en PDF per försändelse** (inget val att slå ihop). `paperSize=LABEL` ger 298 pt breda sidor (retur 298×538, utgående 298×453), `A4` ger en etikett mitt på A4, `A5` 420×595, `A6` ger ingen data; `multiPDF`/`labelsPerPage`/`rotate` ändrar inget. **Lösning: använd `paperSize=LABEL` och lägg ihop de två PDF:erna på en A4-sida med `pdf-lib`** (retur x=0, utgående x=A4/2, båda 149 pt från toppen, streckad ram 298×538 pt). Prototyp i scratchpad `pn/compose/compose.mjs`; resultatet liknar portalens PDF mycket nära (skickat till ägaren som `Testetikett-retur-vanster-utgaende-hoger.pdf`).
  Var det görs i bygget: i portalens frontend (webbläsaren, `pdf-lib`, MIT, inget patientdata lämnar våra servrar) eller i PHP (FPDI). Rekommendation: webbläsaren, eftersom utskriften sker där. Utgående etikett är 453 pt hög mot returens 538: den toppjusteras som i originalet. **Måste verifieras mot ägarens skrivare** (skala 100 %, ingen "anpassa till sida").
- **Officiell dokumentation läst (ägaren skickade länken 2026-11-29): PostNords utvecklarportal, Booking APIs v3.5.29.1** (`developer.postnord.com/apis/details/7SnWopsBdefNMJq7T-pg`, bas-URL `api2.postnord.com`, OAS 2.0, **ej OAuth-skyddad** ("SECURED: false", så `apikey` räcker). Användningsfall: *Book EDI Instruction (+ labels PDF|ZPL)*, *Book Digital Returns (+ labels PDF|ZPL|QR)*, *Book Pickups*, *Book Customs*, *Get labels and documents*, samt *Print Label Options*. Detta är rätt API att prenumerera på (+ Track & Trace).
  **Förutsättning enligt sidan:** *"There are several pre-conditions to use the APIs, so please contact your PostNord organization"*; för Sverige **kundintegration.se@postnord.com**. Alltså: be dem bekräfta/aktivera Booking API på kundnummer 20999769 innan produktionsstart.
  **Officiell tjänste-/tilläggslista** (`developer.postnord.com/edi/serviceCode`, 3 481 rader, sökbar): **86 = "Varubrev 1:a Klass"** (= Home Small Prio; bekräftar koden), 11 = PostNord Home Small. Giltiga tillägg för 86: 16 Söndagsinlämning, A2 eBrevsavisering, A3 SMS-avisering, **C2 Print Label** (= portalens "Skriv ut fraktsedel på ombud"), C7 FlexChange, **J9 Mailbox only** (= "Endast postlåda"), K1 Disable notifications, K2 Disable Track and Trace, W1 Förpackning ingår, X9 Additional charge file. **Inga obligatoriska tillägg.** "Leverans vid dörr" är standard (inget tillägg). Portalens val "Inkludera fraktsedel för retur" är ingen tilläggskod för 86 utan skapar en andra försändelse (tjänst 24, "PostNord Return"), vilket är precis det vi provade.
  **Att besluta:** PostNord skickar egna aviseringar till patienten när mobil/e-post anges. Vill vi det? Annars `K1 Disable notifications` (gäller för SE-mottagare) så att bara våra egna SMS/mejl går ut; A3 SMS-avisering är valbart. Ska bestämmas med ägaren innan produktion.
- **PRODUKTIONSNYCKEL KONTROLLERAD 2026-11-29** (sparad som `prod=` i `.secrets/postnord.txt`, 32 tecken, rättighet 600; ägaren klistrade in den i chatten, byt gärna ut den när allt är klart). Resultat mot `api2.postnord.com`:
  - **Track & Trace fungerar** (HTTP 200) och hittade ägarens egen testförsändelse `UI020984051SE`: `service{code:"86", name:"PostNord Home Small Prio", issuerCode:"Z12"}` (bekräftar koden i produktion), `status:"INFORMED"`, `statusText{header:"Inväntar försändelse", body}`, `items[].events[]{eventTime, eventCode, status, eventDescription, location.displayName}`, `assessedWeight`, `shipmentReferences[{type:"CU", value}]`, `consignor/consignee` (personuppgifter, ska **inte** visas eller loggas i portalen). Svarsformen är nu känd för spårningskortet: visa `statusText.header`, senaste `events[]` (tid, plats) och länk.
  - **Booking API accepterar nyckeln** (HTTP 400 "Invalid indata object EdiInstruction" på tomt anrop, alltså inte 403). **Ingen riktig försändelse har bokats** i produktion. Första skarpa bokning görs först med ägarens go, på en testorder med ägarens egen adress (kostar en försändelse), och först då syns om PostNord kräver aktivering på kundnumret.
  - Referens: ägarens portalmall sätter referensen "Exempt Human Specimens" (visas på båda etiketterna). Beslut: behålla den texten som `CU`-referens på etiketterna och spara ordernumret hos oss (spårning sker via sparat försändelsenummer, inte referens).
  - **Referensen styrs av oss i API-anropet, inte av portalens mall** (ägaren kan inte ändra Life Genomics mall, men API:et använder den inte). Sandlådeprov: valfri text accepteras; **flera referenser går att skicka** (`CU` + `CU`, eller `CU` + `ZZZ`), och **etiketten skriver ut den första** ("Reference: Exempt Human Specimens"). Plan: första referensen = "Exempt Human Specimens" (som idag, formellt Life Genomics val, bekräfta med dem att texten ska vara kvar), andra = vårt ordernummer. Ordernumret syns då i PostNords system men inte på etiketten.
  - **BESLUT (ägaren 2026-11-29): första referensen på etiketterna ska vara "Niptonline.se"** (inte "Exempt Human Specimens"). Gäller både utgående (86) och retur (24). Andra referensen = ordernumret (skrivs inte ut på etiketten). Texten ska vara en inställning, inte hårdkodad. Anmärkning: ägaren valde detta medvetet trots att Life Genomics mall använder "Exempt Human Specimens"; om PostNord/Life Genomics senare kräver den texten är det en enkel inställningsändring.
  - **BESLUT (ägaren 2026-11-29): PostNords egna aviseringar till patienten ska vara PÅ** (ingen K1). Mobil och e-post skickas med på försändelsen som idag.
  - **Knappen "PostNord" i orderdetaljens sidhuvud (förslag):** blir huvudknappen **"Skapa fraktsedel"** (API) när fas 3 är klar. Efter lyckad bokning: sätter `_mbp_postnord_at/_by` automatiskt (samma markering som idag), visar spårningsstatus + försändelsenummer, och knappar för "Skriv ut etiketter" (A4-sidan) och "Spåra". Den gamla vägen (öppna PostNords mall + Tampermonkey-ifyllning + manuell markering) ligger kvar en tid som **reservväg i pilmenyn**, och tas bort först när API-vägen använts på riktiga ordrar utan problem (fas 5). Gamla ordrar behåller sin markering. Spärr mot dubbelbokning på ordern, och en "Ångra fraktsedel" (Booking API har borttagning av EDI-bokning) att undersöka.
- Ägaren behöver ge: ~~Life Genomics kundnummer~~ (har gett) och + **adress/kontakt för avsändare och för returmottagare**, och hur returetiketten fungerar idag i fraktmallen (skärmdump).

## 4. Faser

**Fas 0: förberedelser (ägaren, några dagar).** Se checklistan i avsnitt 8. Utan dessa kan inget byggas.

**Fas 1: kartläggning (Claude, ca en halv dag).** Läs PostNords utvecklardokumentation, besvara tabellen i avsnitt 3, provanropa **sandlådan**,
komplettera den här planen med bekräftade anrop, fält och felkoder. Beslutspunkt: välj väg för spårning (referens eller sparat nummer).

**Fas 2: spårningskort i orderdetaljen.**
- Backend: `GET /orders/{id}/postnord-status` (personal, inloggning krävs). Hämtar status server-till-server, cachar svaret kort (förslag 10 min),
  returnerar bara status, senaste händelse (tid, ort) och en länk till PostNords spårningssida.
- Datamodell: antingen uppslag på referens (ordernummer) eller nytt orderfält `_mbp_postnord_tracking_id` som fylls via skanning/inklistring tills fas 3.
- Frontend: kort under fraktuppgifterna, samma stil som övriga kort. Fel visas som "kunde inte hämta status", inte som tomt.
- Nyckeln lagras krypterad i portalen (som 46elks-uppgifterna), aldrig i frontend eller loggar.

**Fas 3: fraktsedel via API (ersätter Tampermonkey).**
- Knappen "Skapa fraktsedel" i orderdetaljen anropar backend, som bokar försändelsen hos PostNord och sparar `_mbp_postnord_tracking_id`
  (och returens nummer om den är en separat försändelse). Samma markering `_mbp_postnord_at/_by` sätts, så befintliga vyer och filter fortsätter fungera.
- Etiketten hämtas som PDF och öppnas för utskrift. Dubbelklick får inte ge två försändelser (spärr på order, som vid andra utskick).
- Fel från PostNord (ogiltig adress, avvisad tjänst) visas i klartext och lämnar ordern oförändrad.
- Tampermonkey-knappen och skriptet tas bort först när fas 3 har använts på riktiga ordrar utan problem. Fram till dess ligger de kvar som reservväg.

**Fas 4: "kit levererat" som utlösare.** Spårningsstatus pollas (schemalagt jobb i Action Scheduler) för ordrar med utskickat kit. När status blir levererat/redo att hämtas
sätts `_mbp_kit_delivered_at` och påminnelse-SMS:et kan skickas den dagen. Inställning i fliken Automatiska utskick: "räkna från leverans" eller "räkna från kit-skick".

**Fas 5: avveckla.** Ta bort Tampermonkey-skriptet, `docs/postnord-fyll-i.md` och `data-mbp-postnord-script`-hanteringen när fas 3 är stabil.

## 5. Säkerhet och integritet

- API-nyckeln krypteras och visas aldrig igen i portalen (samma mönster som 46elks). Separata nycklar för sandlåda och produktion.
- Vid fraktsedel via API skickas patientens namn, adress, telefon och e-post till PostNord från **vår server**. Det görs i dag manuellt i personalens webbläsare, så ändringen är teknisk,
  inte ny typ av uppgifter, men den ska stå i integritetsunderlaget och i personuppgiftsbiträdesavtalet med PostNord ska det framgå att tjänsten används.
- Skicka bara de fält PostNord kräver. Aldrig hälsouppgifter, personnummer eller provinnehåll.
- Statussvaret loggas inte i sin helhet; åtgärder (skapad fraktsedel) skrivs i åtkomstloggen med order-id, inte med adress.

## 6. Test och utrullning

- Alla anrop provas först mot PostNords sandlåda. Inga riktiga försändelser skapas före fas 3-godkännande.
- Fas 3 rullas ut med en order i taget under övervakning (jämför etiketten med den du skapar manuellt idag).
- Kill switch i fliken Automatiska utskick eller en egen inställning: stänger av API-vägen och faller tillbaka på manuell mall.
- Backup och rollback som vid tidigare driftsättningar (`~/mbp-backups/<tid>/`, `live-sync.sh check` före och efter).

## 7. Risker

| Risk | Åtgärd |
|---|---|
| API-åtkomst för att skapa fraktsedel ingår inte i avtalet | Fas 2 (spårning) levererar värde ändå; be PostNord aktivera tidigt |
| Fel tjänstekod ger fel pris eller fel leveranssätt | Jämför mot en manuellt skapad sedan i sandlåda och första riktiga order |
| Tekniskt fel mitt i bokning ger dubbla försändelser | Idempotens: spärra order före anrop, spara numret direkt, avbryt-funktion |
| PostNord ändrar API | Isolera allt i en fil/klass; felvisning i klartext |
| Statusen är försenad eller saknas för vissa försändelser | Visa tydligt "ingen status än" |
| Ägarens avtal/priser ändras | Priset syns hos PostNord, inte i portalen; ingen prislogik i koden |

## 8. Checklista: det ägaren behöver göra (fas 0)

1. Skapa konto i PostNords utvecklarportal (produktion) och **sandlåda**; skapa en API-nyckel för varje.
   Lägg dem i `mbp-portal/.secrets/postnord.txt` (en rad per nyckel, märkta "sandbox" och "prod"). Klistra inte in dem i chatten.
2. Notera **kundnummer** och avtalets tjänster. Be PostNords kundtjänst/integrationssupport bekräfta att **API för fraktsedel** är aktiverat på kundnumret,
   och fråga vilka tjänstekoder som gäller för kit ut och retur.
3. Skärmdumpar av fraktmallen med **alla fält** (särskilt referensfältet) och en färdig fraktsedel (PDF) för en riktig order med försändelsenumret synligt.
4. Berätta hur **returen** fungerar (förbetald sedan i kitet, QR eller annat).
5. Berätta vilken **skrivare** och vilket etikettformat ni använder, och ungefär hur många kit som skickas per dag.

## 9. Beslut som återstår

- Spårning via egen referens eller sparat försändelsenummer (avgörs i fas 1).
- Ska en eller två etiketter skapas per order (ut och retur)? Ägaren vill att kunden får returetikett samtidigt (2026-11-29); återstår hur den tekniskt kopplas.
- Ska "levererat" vara utlösaren för påminnelse-SMS:et (fas 4) eller ska fast dag räcka?
- Vem får skapa fraktsedel i portalen (alla med inloggning eller bara ägare)?

## 10. BYGGSTATUS 2026-11-29 (byggt och testat, EJ driftsatt)

**Backend** (`wordpress-plugin/mbp-portal-api/includes/postnord.php`, ny; `mbp-portal-api.php` require; `rest/orders.php`: `pnOutId/pnRetId` i order-JSON + arkivering vid nytt kit):
inställningar (option `mbp_postnord_settings`, standard **av**), nycklar krypterade (`mbp_postnord_keys_enc`, prod + sandbox), `mbp_pn_build_edi` (utgående 86 + retur 24, validering: SE-adress, 5-siffrigt postnummer, ort ≤ 35, adressdelning portad från TS, portkod som sista adressrad), `mbp_pn_book_order` (lås mot dubbelbokning, sparar delresultat, `partial`), spårning `mbp_pn_track` (10 min cache, inga personuppgifter), rutter: `GET /orders/{id}/postnord/state`, `POST .../book` (kräver `confirm`), `GET .../tracking`, `GET .../labels`, `GET|PUT /settings/postnord` + `POST /settings/postnord/check` (ägare). Lagrar på ordern: `_mbp_pn_out_id/_ret_id/_out_url/_ret_url/_label_out/_label_ret/_booking_id/_booked_at/_booked_by/_env/_warning/_partial/_history`; sätter även `_mbp_postnord_at/_by` (samma markering som idag). Åtkomstlogg: `POSTNORD-BOKAD`, `POSTNORD-ETIKETT`.
**Frontend:** `PostNordApi.tsx` (knapp "Skapa fraktsedel"/"Etiketter" med bekräftelsedialog, meny med utskrift/PDF/spåra/reservväg, kort "PostNord" med status och händelser), `PostNordTab.tsx` (Inställningar → PostNord: av/på, läge skarp/test, nycklar, kontroll, referens, vikt), `lib/postnordLabels.ts` (A4-sida med två etiketter via `pdf-lib`, lazy-laddad), `DetailScreen.tsx` (knapp byts mot API-knapp bara när API:et är på; gamla mallknappen som reservväg).
**Test:** 50/50 kontroller gick igenom på servern mot PostNords SANDLÅDA (påhittad testorder, raderad), från en tillfällig mapp utan att skarpa pluginet ändrades: adressdelning, EDI-byggaren, validering, avvisat svar, nätverksfel (nyckeln maskas), dubbelbokningsspärr och lås, riktig sandlådebokning (två nummer, två PDF:er, anteckning, markering), spårning utan personuppgifter, delbokning, arkivering vid nytt kit, sanering av inställningar. Frontend typkontrolleras och bygger.
**Ej gjort / kvar:** driftsättning (väntar på ägarens go), spara prod-nyckeln i portalen, första skarpa bokning på testorder med ägarens adress, "Ångra fraktsedel" (Booking API-borttagning, ej provad), dörrkodsfältet (EDI-fältnamnet okänt; portkod ligger som sista adressrad), applicationId 1438 är ett antagande (PostNord varnar "Invalid Customer Number for Application Id", loggläge; ska bekräftas i första skarpa bokning), jämförelse av etikettsidan mot ägarens skrivare.

## 11. Swagger läst 2026-11-29 (ägarens inloggade Chrome, developer.postnord.com, Booking APIs 3.5.29.1)

- **Dörrkod:** EDI-adressmodellen har bara `streets[]`, `postalCode`, `placeName`, `state`, `city`, `countryCode`. **Inget eget portkods-/dörrkodsfält finns**, så portkod som sista adressrad (nuvarande lösning) är rätt. `contact` har `contactName`, `emailAddress`, `phoneNo`, `smsNo`.
- **Rutter i Booking API (alla POST utom health):** `/rest/shipment/v3/edi`, `/edi/labels/pdf|zpl`, `/labels/ids/pdf|zpl` (hämta etikett igen med printId), `/labels/printoptions/ids`, `/returns/edi` (+ `/labels/pdf|zpl`, "Digital Returns"/QR), `/pickups`, `/customs/*`, `/dangerousgoods`. **Ingen DELETE-rutt.**
- **Ångra/borttagning:** `updateIndicator` har värdena `Original | Update | Deletion` ("Deletion kan bara göras om en Original finns; stöds för Z12 Sverige"). **Sandlådeprov: ett Deletion-anrop (samma `messageId` eller `shipmentId` = tilldelat nummer) skapade i stället NYA försändelser** (nya nummer), så borttagning är **inte löst**. Modellen `deleteEdiRequest {ids:[{id}]}` finns men ingen rutt som använder den hittades. "Ångra fraktsedel" är därför inte byggd. Fråga PostNord (kundintegration.se@postnord.com) hur en felbokad försändelse avbokas via API, eller avboka i PostNords portal. Bokade men oinlämnade försändelser: kontrollera med PostNord om de debiteras.
- Sandlådetester skapade 4 extra testförsändelser vid detta sökande (påhittade uppgifter, sandlåda, inga kostnader).
