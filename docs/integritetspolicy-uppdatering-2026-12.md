# Integritetspolicy niptonline.se: genomgång och utkast (2026-12-13)

Status: **utkast, inget publicerat.** Publicerad policy: `wordpress-theme/niptonline/page-integritetspolicy.php`, "Senast uppdaterad 2026-10-28". Underlag: koden i repot per 2026-12-13. Allt under "Verifiera" är sådant jag inte kunnat avgöra ur koden.

Gäller bara niptonline.se. Mina Blodprover har egen policy och ska inte ändras här (beslut 2026-12-13).

## 1. Det som har hänt sedan 2026-10-28 och inte står i policyn

| # | Nytt | Personuppgifter | Vad koden gör |
|---|---|---|---|
| A | **SMS och samtal via 46elks** (live sedan 2026-11-10) | Telefonnummer, SMS-text, tid, leveransstatus | SMS-text krypterad. Logg i `mbp_portal_telephony_log`. **Ingen gallring finns.** Ingen samtalsinspelning (verifiera hos 46elks). |
| B | **Automatiska SMS och mejl** (kit på väg med kortlänk, "provsvar klart", läkarmeddelande) | Förnamn, telefonnummer, länk till patientsidan | Kit-SMS en gång per order. Kortlänk `niptonline.se/p/<kod>` ger ingen åtkomst i sig. Provsvar och personnummer skickas aldrig i SMS. |
| C | **Telefonkö** (byggd 2026-12-11, röstklipp live 2026-12-12) | Uppringarens nummer, förnamn och ordernummer (efter uppslag på numret) | Numret krypterat, raden raderas när ärendet är klart. Ingen inspelning. Väntetid kostar inget. SMS till ägaren med numret. **Obs:** planen sa "ingen orderkoppling", men sedan 2026-12-12 slås ordern upp på numret som ringer. |
| D | **PostNord** (kitfrakt, spårning, manuella fraktsedlar, QR-retur) | Namn, adress, telefon, e-post till PostNord | PostNord får uppgifterna för att leverera. QR-retur skickas av PostNord till patientens e-post/SMS. Manuella fraktsedlar rensas på kunduppgifter 7+ dagar efter leverans (högst 90 dagar). |
| E | **Provsvars-PDF och kön-PDF, "Det stora ögonblicket"** | Provsvar, fostrets kön | Krypterat. PDF raderas 7 dagar efter första nedladdning (senast 30). Kön raderas 7 dagar efter första öppning (senast 60). **Delbar länk till anhöriga** (giltig 7 dagar, kräver inget personnummer, visar bara avslöjandet). |
| F | **Allmänremiss (PDF)** som patienten hämtar | Namn, personnummer, hälsouppgifter | Krypterad, raderas via samma städning. |
| G | **Remiss och ifyllning hos laboratorie-/remisssystem** (LabPortalen, Doctors Portal) | Personnummer, namn, kontaktuppgifter, hälsodeklaration | Personalen fyller i via Tampermonkey-skript. Inget lagras hos oss i skriptet (högst 5 min). Mottagare: se fråga 4. |
| H | **Hälsodeklaration: bara beräknat förlossningsdatum, veckobekräftelse, "Granska mina svar", öppna för rättelse** | Hälsouppgifter | Policyn nämner "graviditetsvecka". Rättelse och läsvy stödjer rätten till rättelse och tillgång. |
| I | **Kliniker nära dig** på patientsidan | Postnummer eller webbläsarens position | Används bara i anropet, lagras och loggas inte. Ingen extern geokodare. |
| J | **Flaggning, klocka, orderanteckningar, åtkomstlogg** (interna) | Ärendehantering | Personal. Åtkomstloggen sparar vem som läst hälsodeklaration m.m. |
| K | **Ekonomi och Google Ads-kostnad** | Inga personuppgifter | Aggregerat. Behöver inte nämnas. |

## 2. Saker i den publicerade texten som inte stämmer (eller inte kan visas stämma)

1. **"Vi rapporterar inga köp eller andra händelser tillbaka till Google"** (punkt 2, Tekniska uppgifter). Det finns en manuell CSV-export för offline-konverteringar (`mbp-ads-conversions`): gclid, tidpunkt och ett fast värde på 1 kr, bara med samtycke och bara när ägaren själv laddar upp filen. Annonsattributionsplanen (`docs/annonsattribution-plan.md` §7) flaggade redan att texten bör ändras. **Antingen** används exporten och texten ska ändras, **eller** den används inte och vi bör stänga av/ta bort den. Se fråga 2.
2. **Punkt 7, "sparas endast så länge det krävs".** Idag raderas inget på niptonline-ordrar efter "Avsluta ärende": personnummer, kunduppgifter, hälsodeklaration, meddelanden, SMS- och samtalslogg ligger kvar. Det går att försvara för vårddokumentation (10 år enligt patientdatalagen), men inte för allt annat. Policyn säger mer än vi gör. Se fråga 3.
3. **Punkt 4 (mottagare)** nämner bara "tekniska leverantörer", Stripe och laboratoriet. Saknas: 46elks, PostNord, Provio (nattlig synk av kliniklistor, inga patientuppgifter), samt lab-/remisssystemen (fråga 4).
4. **Punkt 5 (utanför EU/EES)** är allmän. Behöver stämmas av mot faktiska leverantörer (Stripe, Umami, 46elks m.fl.). Verifiera.
5. **"Enkätsvar kopplas inte till din beställning"** och övriga enkätpåståenden: oförändrade sedan förra granskningen, inga nya skäl att ändra.

## 3. Utkast till nya och ändrade textdelar

Kursivt = ny text. Tonen följer resten av policyn. **Ingen text är godkänd av dig eller DPO.**

### Datum (högst upp)
*Senast uppdaterad: 2026-12-XX* (sätts vid publicering).

### Punkt 2: Vilka uppgifter samlar vi in? (lägg till)
- *SMS och samtal:* om du ger oss ditt telefonnummer skickar vi SMS om din beställning, till exempel när provkitet skickats och när ditt provsvar är klart, och vår personal kan ringa eller svara på dina SMS. Vi sparar telefonnumret, SMS-texten (krypterad), tidpunkten och om meddelandet kom fram. Provsvar och personnummer skickas aldrig i SMS. Samtal spelas inte in. Om du ringer oss kan vi se ditt telefonnummer och koppla det till din beställning så att vi kan hjälpa dig snabbare. Ringer du när alla är upptagna kan du välja att bli uppringd; då sparar vi ditt nummer tillfälligt i en kölista som tas bort när ärendet är hanterat.
- *Leveransuppgifter:* för att skicka provkitet och ta emot provet i retur lämnar vi namn, adress, telefonnummer och e-postadress till PostNord (se punkt 4).
- *Provsvar i PDF och fostrets kön:* om du valt att få ditt provsvar eller fostrets kön som PDF eller som digitalt avslöjande sparar vi dem krypterat tillfälligt (se punkt 7). Du kan själv skapa en länk som du delar med anhöriga; den som har länken kan se avslöjandet i 7 dagar utan personnummer.
- *Remiss:* om du fått en allmänremiss från oss sparar vi den som krypterad PDF tillfälligt så att du kan hämta den.
- Ändra "graviditetsvecka" till "beräknat förlossningsdatum och graviditetsvecka".
- Tekniska uppgifter: ta bort eller ändra meningen om att vi inte rapporterar något till Google (se avsnitt 2.1).

### Punkt 3: Varför och med vilket lagstöd? (lägg till)
- *Meddela dig om din beställning via SMS, mejl och telefon* (kit på väg, provsvar klart, svar på dina frågor, återuppringning) — rättslig grund: **fullgörande av avtal**. Ingen marknadsföring via SMS.
- *Leverans av provkit och retur av prov* (uppgifter till PostNord) — **fullgörande av avtal**.
- *Leverans av provsvar och fostrets kön i PDF eller som digitalt avslöjande* — **fullgörande av avtal** (och, för hälsouppgifter, att tillhandahålla vård).
- *Mäta annonsresultat:* om CSV-exporten behålls, lägg till att klick-ID och tidpunkt för köpet kan skickas till Google Ads av ägaren för att se vilka annonser som gett köp (**ditt samtycke**, inga namn eller ordervärden).

### Punkt 4: Mottagare (lägg till under personuppgiftsbiträden)
- *46elks AB (Sverige): SMS och telefoni.*
- *PostNord: transport av provkit och prov. PostNord hanterar de uppgifter de får för transporten under egna villkor och är då egen personuppgiftsansvarig.* (Verifiera rollen.)
- *Laboratoriets och remisssystemens roller:* beskriv vilka system personalen skickar remiss/uppgifter till (Doctors Portal, LabPortalen, Synlab/Unilabs) och i vilken roll (fråga 4).

### Punkt 6: Skydd (lägg till)
*Provsvars-PDF, kön och remiss lagras krypterade utanför webbroten och nås bara via din personliga länk och ditt personnummer. Efter fem felaktiga försök låses åtkomsten.*

### Punkt 7: Lagring (ersätt/komplettera, beroende på besluten i avsnitt 4)
- *Provsvars-PDF: raderas 7 dagar efter första nedladdning, senast 30 dagar efter uppladdning. Fostrets kön och kön-PDF: raderas 7 dagar efter att du öppnat dem (och inte före att en delad länk gått ut), senast 60 dagar. Länk till anhöriga gäller 7 dagar.*
- *Kit-fraktsedlar som skapats manuellt: kunduppgifterna rensas efter 7 dagar eller mer efter leverans, senast efter 90 dagar.*
- *SMS och samtalslogg: [period att besluta].*
- *Köplats vid telefonkö: raderas när ärendet är hanterat.*
- *Meddelanden i patientportalen, kunduppgifter och personnummer efter avslutat ärende: [att besluta; se avsnitt 4 och fråga 3].*

## 4. Beslut och svar (uppdaterat 2026-12-13 efter ägarens svar)

1. **Omfattning: bara niptonline.se.** Mina Blodprover har egen policy och rörs inte här. (Avgjort.)
2. **Google Ads CSV-exporten behålls.** Policyn måste då bli sann, se avsnitt 4.1.
3. **Lagring:** ägaren vill att SMS-/samtalslogg och meddelanden finns kvar till efter förlossningen. Alternativt journalföring i Vivi Care, så att hälsodeklarationen flyttas dit. Se avsnitt 4.2 (kräver ett beslut om en konkret tid).
4. **Biträdesavtal finns** med LabPortalen, Synlab, Unilabs, Life Genomics och (tror ägaren) 46elks. Se avsnitt 4.3: Life Genomics kan inte vara både biträde och gemensamt ansvarig för samma behandling. Avtalen behöver kontrolleras mot texten i punkt 4.
5. **46elks:** ägaren tror att avtal finns. Bekräfta (avtalet ska vara med Galenius Health AB; kontot delas med Göta vaccin).
6. **PostNord:** utrett, se avsnitt 4.4.
7. **DPO** ska läsa texten (särskilt "provsvar klart"-SMS och lagringstiderna).

### 4.1 Google Ads CSV: hur den påverkar policyn
Själva exporten är redan förenlig med samtyckesmodellen (bara ordrar där besökaren godkänt marknadsföringscookies, bara gclid + köptid + fast värde 1 kr, inga namn, ingen e-post, inget ordernummer eller paket). Det som ändras i policyn:
- Ta bort meningen "Vi rapporterar inga köp eller andra händelser tillbaka till Google" (punkt 2) och "Ingen mätning sker…" får stå kvar bara om den fortfarande stämmer.
- **Google blir mottagare** av klick-ID och köptidpunkt (punkt 4), för ändamålet att se vilka annonser som leder till köp (punkt 3). Rättslig grund är samma samtycke som för klick-ID i övrigt, som kan återkallas.
- Överföring till tredjeland (Googles servrar, ofta USA) hör hemma i punkt 5.
- Lagringstid: klick-ID raderas från ordern efter 90 dagar (redan beskrivet). Det som skickats till Google omfattas av Googles egna villkor.
- Internt: DPIA-raden 93 ("rapporteras inte som konvertering till Google") ska uppdateras, och iOS-ID (gbraid/wbraid) exporteras inte idag.
Förslag på text i punkt 3: *Mäta köp från våra annonser: om du kommit via en Google Ads-annons och godkänt marknadsföringscookies kan vi i efterhand skicka annonsklickets ID och tidpunkten för köpet till Google, så att vi ser vilka annonser som gett köp. Inga namn, kontaktuppgifter, ordervärden eller uppgifter om vilket paket du köpt skickas. Rättslig grund: ditt samtycke, som du kan återkalla via cookieinställningarna.*

### 4.2 Lagring av SMS, samtalslogg, meddelanden (och hälsodeklaration, personnummer)
Problemet är inte att vi sparar länge utan att policyn lovar "endast så länge det krävs" medan inget gallras och ingen tid anges. Dataskyddsförordningen kräver att vi anger lagringstid (eller kriterierna) och att den har ett ändamål. "Om det skulle komma på tal" är för vagt som ändamål; ett konkret ändamål ("kunna besvara frågor och klagomål, och visa vad vi kommunicerat med dig, till en tid efter beräknad förlossning") är bättre. Alternativ:
- **A. Behåll i portalen, med fast tid** (t.ex. beräknat förlossningsdatum + 6 eller 12 månader, eller fast 24 månader efter avslutat ärende). Kräver gallring (cron, jfr `mbp_attr_gallring_daily`) och ett uttryckligt beslut. Det beräknade förlossningsdatumet finns redan på ordern.
- **B. Journalför i Vivi Care.** Hälsodeklaration och läkarkommunikation som är vård hör till journalen (patientdatalagen, normalt minst 10 år). Då behöver portalen inte spara dem efter avslutat ärende, och SMS-logg, samtalslogg och driftmeddelanden kan gallras efter en kort tid (t.ex. 12 månader). Det är det renaste, men Vivi Care-journalen är inte utredd eller byggd. **Policyn får inte lova det förrän det finns.**
- **Rekommendation:** gör A nu med en tid ägaren väljer (så att policyn blir sann), och korta tiderna när B är på plats. Meddelanden som är medicinsk kommunikation med läkare kan räknas som vårddokumentation (DPO bedömer). Det är också det som avgör om 10 år gäller för just dem.

### 4.3 Roller: biträde eller gemensamt ansvar?
Policyn punkt 4 säger att laboratoriet (Life Genomics) är **gemensamt personuppgiftsansvarig** enligt artikel 26 för analysen, med eget samtyckesformulär. Ägaren har också **biträdesavtal** med Life Genomics. De två går inte ihop för samma behandling: ett biträde följer bara våra instruktioner, en gemensam ansvarig bestämmer själv över ändamål och medel. Rimligt är att båda stämmer för olika delar (t.ex. Life Genomics som biträde för Doctors Portal-systemet, men eget/gemensamt ansvar för analysen), men då måste texten säga det. **Behov:** läs avtalen och beskriv rollerna rätt (Life Genomics, Synlab, Unilabs, LabPortalen).

### 4.4 PostNord
Utrett ur PostNords egna dokument (se källor nedan):
- **För själva paketinnehållet** är PostNord varken ansvarig eller biträde. Avsändaren (vi) är ansvarig. Våra kit och prov innehåller dock inga personuppgifter i klartext utöver det som står på paketet.
- **För logistikuppgifter** (namn, adress, telefon och e-post för avsändare och mottagare, spårning, utlämning) säger PostNord Sverige AB att de är **personuppgiftsansvariga** när de behandlar uppgifterna för sortering, spårning och utdelning.
- **Slutsats:** PostNord är **egen personuppgiftsansvarig** för transportuppgifterna, inte vårt biträde. Ingen biträdesavtalsmall behövs. Policyn ska säga att vi lämnar uppgifterna till PostNord för transporten, och att PostNord ansvarar för sin egen behandling enligt sin integritetspolicy (länk).
- Osäkert: om vårt avtal/villkor med PostNord (API-avtalet för fraktsedlar) säger något annat. Läs det.
Källor: [PostNord Sverige, privacy policy](https://www.postnord.se/en/privacy-policy/), [PostNord group, privacy notice](https://group.postnord.com/privacy-notice/), [PostNord, camera surveillance notice (om avsändare/innehåll)](https://www.postnord.se/en/privacy-notice--camera-surveillance/).

## 5. Verifiera (jag kunde inte avgöra ur koden)
- Att ingen samtalsinspelning är aktiv hos 46elks.
- Umami-lagring "högst sex månader" och var Umami körs.
- Stripe, Umami och 46elks faktiska datacenter/överföringar (punkt 5).
- Om `cookie-policy` behöver ändras (jag har inte läst den; SMS och PostNord rör inte cookies, men Google Ads-texten gör det).

## 6. Genomförande när besluten finns
1. Du och DPO godkänner texten.
2. Eventuell gallring byggs och deployas först (om vi anger lagringstid).
3. Jag ändrar `page-integritetspolicy.php` i en egen arbetsyta, backup av live-filen, deployskript efter mallen, ship, klistra in push-kommandon.
4. Uppdatera `docs/live-state.md` och minnesanteckningen.
