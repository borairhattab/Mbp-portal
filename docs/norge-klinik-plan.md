# niptonline.no + klinikportal (Strömstad): spec för godkännande

**Strömstadkliniken (2026-12-20):** Ancis BodyMind, huvudklinik i Trollhättan, filial i Strömstad **endast måndagar** (ägaren). Lokal enligt Bokadirekt: Salong Inside Out, Östra Klevgatan.

Status: **etapp 2 (klinikportalen) byggd och deployad 2026-12-21** (`tools/deploy-klinikportalen.sh`; ägaren har klickat igenom den, men en riktig norsk order hos Strömstad är ännu inte sedd). Klinikappen ligger på minablodprover.se/klinik/, personalens hantering i Inställningar > Kliniker och klinikval på norska ordrar. Ej byggt: sjuksköterskan rättar personnummer, bokad tid, utskrift av returetikett, automatisk klinik från kassan (etapp 3). Ursprunglig status: Skriven 2026-12-19 efter diskussion med ägaren. Allt som står under "Att verifiera" är antaganden om dagens kod som måste kontrolleras innan bygge.

## Mål
Norska kunder köper NIPT på **niptonline.no** (NOK). Ordrarna hamnar i samma portal, i en egen flik med 🇳🇴. Provtagningen sker hos **Kliniken i Strömstad**, som har provkit på lager och en egen inloggning där sjuksköterskan registrerar patienten och väljer provkit-ID ur de kit vi tilldelat kliniken. Provio-kliniker för norrmän och svenska patienter via Strömstad kommer senare.

## Flera marknader (tillägg 2026-12-19)
Ägaren har också köpt **niptonline.dk** och ska expandera till Danmark (inom EU, samma modell som Sverige: kit hem, sedan provtagare; provtagaren är under förhandling). Därför ska lösningen byggas för **marknader (SE/NO/DK)**, inte som en särlösning för Norge: ett fält `marknad` på ordern (flagga, valuta, egen flik) och klinikportalen generell (klinik tillhör en marknad). Frontend för .no och .dk byggs under första året (domänerna och ett webbhotell per domän är köpta på 29 kr första året) som kopior av niptonline.se. Långsiktig hosting avgörs inom året. Kartläggning av alla sidor, vad som är svenskspecifikt och vad som översätts, samt teknisk inventering av niptonline.se: **`docs/niptonline-marknader-no-dk.md`**.

## Beslut hittills (ägaren)
- Egen hemsida niptonline.no för norska kunder, med köp av NIPT. Kopplas till vår portal: ordrarna i samma portal, egen flik.
- Strömstad har kiten på lager hos kliniken. Vi skannar och tilldelar kit till kliniken; sjuksköterskan kan bara välja bland dem.
- Tidbokning sker separat, direkt hos klinikens egen Bokadirekt. Patienten anger själv bokad tid i sin patientportal.
- Norska patienter anges med personnummer/fødselsnummer. Beställningssidan på niptonline.no är **inte låst till svenskt personnummerformat**. I Giddir/LabPortalen kan numret anges som **reservnummer**.
- Provio-kliniker ska också kunna erbjudas norrmän, men **kitet till patienten är olöst** (frakt till Norge, tull, retur). Skjuts upp. Strömstad störst, fler kliniker önskas på sikt.
- **Norska patienter måste ange i förväg var de tänker ta provet** (svenskar väljer fritt, Norge styrs mer): antingen **Strömstad** eller **"Annan klinik"**. Väljer de annan klinik anger de **stad** och sedan **klinik** (alla ca 160 Provio-kliniker finns att välja; stad först, sedan rullista med klinikerna i den staden).
- Steg 1 = norska delen. Steg 2 = svenska patienter via vanliga niptonline.se som väljer Strömstad (meddelar oss, bokar i Bokadirekt, ingen Giddir/LabPortalen-remiss).

## Förslag (att godkänna)
1. **Klinik är en egen post** (namn, land, typ egen/Provio, bokningslänk, aktiv). Strömstad är första egna klinik. Ordern får ett klinikfält. Både Strömstad och annan klinik erbjuds från start (se norge-kassa-plan.md).
2. **Tilldelning efter patientens val:** bara en order där patienten valt Kliniken i Strömstad i kassan får den som klinik och syns i klinikportalen. Övriga norska ordrar syns bara i personalportalen (ägaren 2026-12-20). I portalen går det att byta klinik.
3. **Provtagningstid:** sjuksköterskan registrerar den **faktiska** provtagningstiden när hon väljer kit (standard "nu", går att ändra). Det är den tid labbet behöver. Patienten behöver alltså inte rapportera provtagning själv.
4. **Bokad tid** (från Bokadirekt) anger patienten i patientportalen, frivilligt. Används bara för att kliniken ska se vem som kommer och sortera listan. Om Bokadirekt har kalenderexport/API kan tiderna hämtas automatiskt (okänt, fråga kliniken).
5. **Kliniken ser bara det den behöver:** namn, fødselsnummer, kontaktuppgifter, paket, bokad tid. Inte betalning, chatt, läkarmeddelanden eller andra ordrar. Sjuksköterskan bekräftar legitimationskontroll och kan rätta personnumret vid registreringen (loggas).

## Val av klinik (norska patienter)
Frågan "Var vill du lämna prov?" ställs **i kassan på niptonline.no, före betalning** (förslag), så att vi vet vilken väg ordern ska ta:
1. **Strömstad** (förvalt/rekommenderat): ordern får klinik = Strömstad och följer flödet nedan.
2. **Annan klinik:** patienten väljer **stad** (rullista över städerna i våra kliniklistor), därefter **klinik** (rullista med klinikerna i vald stad, sökbar). Ordern får klinik = vald Provio-klinik.
Valet sparas på ordern och kan ändras av patienten (patientsidan) och av personalen (orderdetaljen).

Kliniklistorna finns redan: nattlig synk från Provio och patientsidans "närmaste klinik". **Att verifiera:** att datan har stad per klinik och går att återanvända i en annan kassa.

**Viktigt för "Annan klinik":** kitet till patienten är olöst (se Steg 2). Tills det är löst har ordern ingen färdig väg. Förslag: ordern märks "Annan klinik: åtgärd krävs" och syns i ett eget filter i den norska fliken så att du hanterar kit/remiss manuellt per patient. Beslut före lansering: antingen är kitfrågan löst, eller så visas "Annan klinik" som "kommer snart"/intresseanmälan så att vi inte säljer något vi inte kan leverera.

## Kit till patienter som väljer annan klinik (ägarens idé 2026-12-19)
Alla utom Strömstad får provkitet **skickat hem till Norge**; tull och moms ska den norska kunden stå för. Beloppet är okänt idag. Kitet är ett tomt provrör i en kartong (lågt värde).

Förslag och att utreda:
- **Få ett riktigt belopp:** be PostNord (och gärna Bring/DHL) om offert för exempelpaketet Sverige till Norge (litet paket, tomt provrör, lågt deklarerat värde, privatperson som mottagare). Fråga om expeditions-/tullavgift för mottagaren, kostnad om avsändaren betalar (DDP), vilken varukod provröret ska ha, vilka tulldokument som krävs, och om VOEC (norska varor under 3 000 NOK) gäller oss.
- **Fast kitfrakt på kassan** för icke-Strömstad ("Frakt av provkit till Norge: X kr", täcker frakt + tullhantering), så att patienten inte får okända avgifter vid dörren. Betalning vid leverans riskerar vägrade paket och förlorade kit. Ägaren avgör: ingå i priset eller separat avgift (rekommendation: separat).
- **Kit på lager hos fler kliniker är inte ett alternativ** (ägaren 2026-12-19). Kit skickas alltså hem till patienten för alla utom Strömstad.
- **Portalen:** order med annan klinik får steget "Skicka provkit till Norge" (registrera Provkit-ID, skapa fraktsedel med tulldokument). **Att verifiera:** klarar PostNord-integrationen utlandspaket och tullpapper? Ordern märks "Åtgärd krävs" tills kitet är skickat.
- **Moms på själva NIPT-testet:** ingen. Vården utförs i Sverige av svensk vårdgivare, så ingen moms tas ut för utländska patienter heller (ägarens bedömning 2026-12-19). Kvar att utreda är bara tull/moms **på kitet som vara** vid import till Norge.

### Prisunderlag för kitfrakt (webbsökning 2026-12-19, ej offert)
Hittat, med osäkerheter:
- **Avsändarens frakt (PostNord Sverige):** ramavtalet för offentlig upphandling (Avropa, prisbilaga 2026, giltig från 1 jan 2026) anger **International Parcel till Norge: 208,16 kr upp till 3 kg, 231,30 kr 3-5 kg, exkl. moms**. Det är ett ramavtalspris och inte säkert vad vi får. Ordinarie företagspris och billigare produkter för små försändelser (brev/varubrev) hittades inte.
- **Mottagarens avgifter i Norge:** importmoms och eventuell tull tas ut från första kronan (350-kronorsgränsen avskaffades 1 jan 2024). Posten Norges **expeditionsavgift** vid tullbehandling: **46 NOK** (varuvärde 0-500 NOK), **78 NOK** (500-3 000 NOK), **278 NOK** (över 3 000 NOK eller begränsade varor). Källa: posten.no, ej daterad tabell vid sidan av 2026 års prislista; 2027 års tabell ej kontrollerad. Gäller Posten Norge: **PostNord Norge kan ha andra avgifter** (inte funnet).
- **VOEC:** säljer vi varor under 3 000 NOK och tar ut norsk moms i kassan (registrering hos Skatteetaten) tas ingen expeditionsavgift ut av Posten vid ankomst. **Oklart om VOEC gäller oss**, eftersom kitet ingår i en vårdtjänst och inte säljs som vara. Att utreda.
- PostNord Sveriges egna tullavgifter (söktreff): 175 kr inkl. moms för vanlig tulldeklaration, 100 kr inkl. moms för förenklad. Oklart om de gäller Sverige-Norge.
- **Inte hittat:** ordinarie PostNord-pris Sverige-Norge för litet paket/brev, pris för DDP (avsändaren betalar tull/avgifter), varukod och regler för tomma provrör. PostNords sidor gick inte att läsa automatiskt (403).
- **Slutsats:** för ett kit av lågt värde ser mottagarens kostnad ut att ligga kring 46 NOK expeditionsavgift plus några kronor i moms, men det behöver bekräftas av PostNord. Hela kostnaden för oss är i första hand avsändarfrakten (ca 208 kr enligt ramavtalet).
- **Frågor att ställa PostNord Sverige (företagssäljare):** pris Sverige-Norge för kartong med ett tomt provrör (under 500 g, 1 kg), deklarerat värde, privatmottagare; DDP-alternativ och pris; vem som tullbehandlar i Norge (PostNord Norge/Posten) och vad mottagaren då betalar; vilken varukod provröret ska ha; krav på tulldokument.

## Flöde (Strömstad)
1. Patienten köper på niptonline.no. Ordern skapas i portalen (varumärke för Norge), märkt 🇳🇴.
2. Mejl och patientsida: "Boka tid hos Kliniken i Strömstad" (Bokadirekt-länk). Efter bokning anger patienten datum och tid.
3. Ordern syns i klinikens lista (efter betalning).
4. Patienten kommer. Sjuksköterskan loggar in, öppnar patienten, kontrollerar legitimation, väljer provkit ur sin lista (eller skannar med kameran), bekräftar "Prov taget".
5. Kitet blir *använt* och kopplas till ordern; Provkit-ID och provtagningstid sätts på ordern. Härifrån följer ordern portalens vanliga flöde.
6. Patienten lämnar själv in provet hos ett PostNord-ombud i Sverige efter provtagningen (ägaren 2026-12-20: går snabbare än att kliniken postar). Kliniken behöver inget steg för att skicka.

## Datamodell
- **Klinik:** id, namn, land, typ, bokningslänk, aktiv.
- **Klinikanvändare:** användarnamn, lösenordshash, klinik-id (exakt en klinik). Skilda från personalens användare. Spärr efter felförsök. Tvåstegsverifiering önskas.
- **Provkit-lager:** Provkit-ID (unikt), klinik-id, status (*tilldelat kliniken / använt / återtaget*), tilldelat datum, använt av, använt datum, order-id.
- **Order:** vald klinik (Strömstad eller en Provio-klinik) och vald stad, klinik-id, land, personnummer-typ (svenskt / fødselsnummer / annat), Provkit-ID, bokad tid, provtagningstid.

## Delar att bygga
**A. Portalen (personal)**
- Visa vald klinik och stad i norska fliken (kolumn och filter), och ett filter "Annan klinik: åtgärd krävs".
- Ny flik i orderlistan (norska ordrar) med 🇳🇴, filter på klinik, klinik-kolumn.
- Sida "Klinikers provkit": välj klinik, skanna kit (befintlig streckkodsskanning för Provkit-ID), stoppa dubbletter och kit som redan används, återta oanvänt kit.
- Klinikfält i orderdetaljen (byt/ta bort).
- Hantera klinikanvändare (skapa, spärra, återställ lösenord).

**B. Klinikportalen** (egen yta, t.ex. `niptonline.se/klinik/`, egna REST-rutter `/clinic/*`)
- Server tvingar alltid klinik-id från inloggningen. Ingen delad åtkomst med personalens API.
- Listor: patienter (bokad tid, status), provkit (lediga/använda).
- Registrera patient/provtagning: välj kit, legitimationskontroll, "Prov taget".
- Mobilanpassad (surfplatta/telefon), kamerascanning av kit.
- Revisionslogg av allt kliniken gör.

**C. niptonline.no**
- Egen webbplats (kopia av niptonline.se med norska texter) och kassa i NOK, kopplad till samma portal-API som niptonline.se. Betalning via Stripe; Vipps önskas (att utreda). Valuta (NOK) att utreda; ingen moms på själva testet (vård i Sverige).
- Klinikval i kassan (Strömstad / annan klinik → stad → klinik), återanvänder kliniklistorna.
- Fødselsnummer-fält utan svensk spärr (se nedan). Landet på ordern styr flaggan.
- Patientsida, hälsodeklaration och mejl på norska (att avgöra).
- Eget geoblock-/trafikregler (dagens geoblock gäller niptonline.se).

**D. Fødselsnummer**
- Svensk validering (12 siffror + Luhn) finns idag i kassan (`checkout.js`, `niptonline-shop.php`), hälsodeklarationen (`hd-schema.php`) och lagring/maskning (`rest/pnr.php`, `mbp-pnr-secure`). Alla får stöd för typ: svenskt eller norskt/annat. Norskt: 11 siffror med mod 11-kontroll som **varning, inte spärr** (sjuksköterskan kontrollerar mot legitimation och kan rätta).
- Krypteras som idag. Visas i portalen som reservnummer med typmarkering.

## Steg 2 (senare)
- **Svenska patienter via Strömstad:** val i kassan eller på patientsidan: Giddir/LabPortalen-remiss ersätts av "Boka tid hos Kliniken i Strömstad". Patienten dyker upp i klinikens lista; resten som steg 1.
- **Provio-kliniker för norrmän:** först när kitfrågan är löst (frakt/tull eller hämtning på kliniken) och Provio bekräftat att fødselsnummer går som reservnummer i Giddir/LabPortalen.

## Att verifiera i koden innan bygge
- Att niptonline.se skapar ordrar via portalens API (`niptonline-shop.php`) så att niptonline.no kan göra detsamma med ett nytt varumärke.
- Vivi Care-journalen: tar den emot ett reservnummer?
- LabPortalen-skriptet (Tampermonkey): kan det skriva in fødselsnummer som reservnummer? Vilket format vill Giddir/LabPortalen ha?
- Orderlistans flikar (`BRANDS` i OrdersScreen) och allt som antar tre varumärken (ekonomi-dashboard, SMS, kortlänk, mejlavsändare).
- Utskick: avsändare/domän för mejl från niptonline.no.

## Öppna frågor till ägaren
1. ~~Vem skickar provet från Strömstad till labbet?~~ Besvarad 2026-12-20: patienten postar själv hos PostNord i Sverige.
2. Betalning: Stripe i NOK, Vipps och eventuell fakturering mot kliniken. (Ingen moms på själva testet: vård utförd i Sverige.)
3. Språk: norska texter på sajt, patientsida, hälsodeklaration, mejl och provsvar. Ansvarig läkare för norska patienter.
4. Tilldelning till kliniken efter patientens val i kassan (bara Strömstadval), med möjlighet att byta.
5. Avtal och regler: biträdesavtal med kliniken (personnummer). Norsk lag: ägarens besked 2026-12-20 är att det är konstaterat att norska kvinnor får söka vård utomlands, och då gäller reglerna i landet där vården ges. Norska kvinnor kan därför köpa svenskanalyserad NIPT av svensk vårdgivare utan andra begränsningar än dem i svensk lag.
6. Antal klinikanvändare och om tvåstegsverifiering ska krävas.

## Föreslagen byggordning
1. Portalsidan: varumärke Norge + flik, klinikpost och klinikfält, provkit-lager med skanning, klinikportal. Testas med ordrar skapade för hand.
2. niptonline.no med kassa (efter att 1 fungerar).
3. Steg 2: svenska patienter via Strömstad.
4. Provio-kliniker för norrmän (när kitfrågan är löst).
