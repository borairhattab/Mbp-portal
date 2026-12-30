# Integritetspolicy niptonline.se: slutlig text för granskning (2026-12-30)

Status: **godkänd punkt för punkt av ägaren och PUBLICERAD 2026-12-30.** Texten nedan är exakt den som `wordpress-theme/niptonline/page-integritetspolicy.php` får när policyn publiceras. Underlag: `integritetspolicy-uppdatering-2026-12.md` och beslutslistan i `integritetspolicy-ny-text-2026-12-16.md`. Gallringen som punkt 7 beskriver är byggd (`docs/gallring.md`) och står i läge dry tills ägaren slår på den.

Ändrat jämfört med den publicerade versionen (2026-10-28): punkt 2 (personnummer, förlossningsdatum, SMS och samtal, leveransuppgifter, journal, provsvar/kön, remiss), punkt 3 (SMS/mejl/telefon, leverans, journal i Vivi Care, leverans av provsvar), punkt 4 (tre typer av mottagare), punkt 5, punkt 6, punkt 7 (lagringstider enligt gallringen), punkt 8 (journalutdrag). Punkt 1 och 9-12 oförändrade.

---

*Senast uppdaterad: 2026-12-30*

## 1. Vem är personuppgiftsansvarig?

**Galenius Health AB** (org.nr 559522-9054) driver niptonline.se och är personuppgiftsansvarig för behandlingen av dina personuppgifter när du beställer eller genomför en NIPT-undersökning. Vi hanterar all information i enlighet med Dataskyddsförordningen (GDPR), Patientdatalagen (2008:355), Patientsäkerhetslagen (2010:659) samt övrig tillämplig svensk lagstiftning. Har du frågor om hur vi hanterar dina uppgifter, kontakta oss på info@niptonline.se .

Vi har utsett ett dataskyddsombud som arbetar med frågor om vår efterlevnad av dataskyddsreglerna. Du når dataskyddsombudet på dpo@niptonline.se .

## 2. Vilka uppgifter samlar vi in?

Beroende på hur du använder tjänsten samlar vi in:

- **Kontaktuppgifter:** namn, e-postadress, telefonnummer, leveransadress.
- **Personnummer** — krävs för korrekt provsvar, remiss och journalföring.
- **Hälsouppgifter** — dina svar i hälsodeklarationen (t.ex. beräknat förlossningsdatum och graviditetsvecka, tidigare graviditeter, relevant sjukdomshistorik) samt resultatet av din NIPT-analys.
- **Betalningsuppgifter** — kortuppgifter hanteras direkt av vår betalningsleverantör Stripe och lagras aldrig av oss (se punkt 4).
- **Meddelanden** du skickar till oss via patientportalen, t.ex. frågor till ansvarig läkare.
- **SMS och samtal** — om du ger oss ditt telefonnummer skickar vi SMS om din beställning, till exempel när provkitet skickats och när ditt provsvar är klart. Vår personal kan också ringa dig eller svara på dina SMS. Vi sparar telefonnumret, SMS-texten (krypterad), tidpunkten och om meddelandet kom fram. Provsvar och personnummer skickas aldrig i SMS. Samtal spelas inte in. Om du ringer oss kan vi se ditt telefonnummer och koppla det till din beställning, så att vi kan hjälpa dig snabbare. Om alla är upptagna kan du välja att bli uppringd. Då sparar vi ditt nummer tillfälligt i en kölista som tas bort när ärendet är hanterat.
- **Leveransuppgifter** — för att skicka provkitet och ta emot ditt prov i retur lämnar vi ditt namn, din adress, ditt telefonnummer och din e-postadress till PostNord (se punkt 4).
- **Journal** — när ansvarig läkare fört över din hälsodeklaration till journalen skapas en journalpost i vårt journalsystem Vivi Care. Journalposten innehåller dina svar i hälsodeklarationen, en eventuell remiss och läkarens bedömning.
- **Provsvar och fostrets kön som PDF eller digitalt avslöjande** — om du får ditt provsvar eller fostrets kön som PDF eller digitalt avslöjande sparar vi dem krypterat tillfälligt (se punkt 7). Du kan själv skapa en länk som du delar med anhöriga. Den som har länken kan se avslöjandet i 7 dagar, utan personnummer.
- **Remiss** — har du fått en allmänremiss från oss sparar vi den tillfälligt som krypterad PDF, så att du kan hämta den.
- **Enkätsvar** — om du väljer att svara på vår enkät efter att du fått ditt provsvar: dina svar (betyg, valda alternativ och eventuella egna kommentarer) och datumet för svaret. Enkäten är frivillig och dina svar kopplas inte till din beställning. Vi noterar bara *att* du har besvarat enkäten, inte vad du svarat. Om du själv kryssar i att vi får visa ditt omdöme på webbplatsen sparar vi också den ålder du anger.
- **Besök i patientportalen** — tidpunkten för ditt senaste besök på din sida i patientportalen. Vi sparar bara den senaste tidpunkten, ingen historik över dina besök.
- **Annonsuppgifter** — om du kommer till oss via en Google Ads-annons och har godkänt cookies för marknadsföring: vilken annonskampanj, vilket annonssökord (det sökord vi valt för annonsen, inte vad du själv sökt på) och vilken sida du kom till, för ditt första och ditt senaste annonsklick, samt tidpunkten. Se punkt 3 och 7.
- **Tekniska uppgifter** — anonym besöksstatistik: vilka sidor som besöks (via verktyget Umami) hur många gånger varje paket väljs i kassan (räknas på vår egen server som ett antal per timme, utan koppling till dig som person) samt vilka orter och provtagningsställen som visas eller väljs i kartan och listorna (via Umami, utan koppling till dig som person). Ingen cookie sätts för statistiken. Om du kommer till webbplatsen via en av våra annonser i Google sparar vi annonsens kampanjuppgifter (kampanj-ID, det sökord annonsen bygger på, matchningstyp och den sida du först kom till) tillfälligt i webbläsarens sessionslagring (sessionStorage) på din enhet och skickar dem till Umami, så att vi kan se vilka annonser och sökord som leder till besök. Uppgifterna innehåller inga personuppgifter och raderas automatiskt när du stänger fliken. Vi sparar annonsens sökord, aldrig vad du själv sökte efter. Statistiken kan inte kopplas till dig som person. Vi annonserar i Googles sökresultat (Google Ads). När du klickar på en av våra annonser lägger Google till ett annonsklicks-ID (gclid) i webbadressen. Det sparas — på din enhet i högst 90 dagar och tillsammans med din beställning — bara om du har godkänt cookies för marknadsföring. Vi rapporterar inga köp eller andra händelser tillbaka till Google. Ingen mätning sker på bekräftelsesidan efter köp. Övriga cookies styrs via vår cookiebanner, se vår cookiepolicy (/cookie-policy/) för detaljer.

## 3. Varför behandlar vi dina uppgifter, och med vilket lagstöd?

- **Hantera och administrera din beställning** (namn, kontaktuppgifter, leveransadress) — rättslig grund: **fullgörande av avtal**.
- **Meddela dig om din beställning via SMS, mejl och telefon** — till exempel när provkitet skickats och när ditt provsvar är klart, svar på dina frågor och återuppringning om du valt det i telefonkön — rättslig grund: **fullgörande av avtal**. Vi skickar ingen marknadsföring via SMS.
- **Leverans av provkit och retur av prov** — vi lämnar ditt namn, din adress, ditt telefonnummer och din e-postadress till PostNord för transporten — rättslig grund: **fullgörande av avtal**.
- **Utfärda remiss, ta emot provsvar och föra journal enligt Patientdatalagen** (personnummer, hälsodeklaration, remiss, läkarens bedömning och provresultat) — rättslig grund: **rättslig förpliktelse** som vårdgivare. Journalen förs i journalsystemet Vivi Care. Ingen marknadsföringsbehandling sker utan ditt uttryckliga samtycke.
- **Leverans av provsvar och fostrets kön som PDF eller digitalt avslöjande** — rättslig grund: **fullgörande av avtal**, och för hälsouppgifterna att **tillhandahålla vård**.
- **Bokföring och skattelagstiftning** (betalningshistorik) — rättslig grund: **rättslig förpliktelse**.
- **Enkät för att utvärdera och förbättra tjänsten** — när ditt provsvar levererats kan vår personal skicka dig ett mejl med en inbjudan till en frivillig enkät. Mejlet innehåller bara inbjudan. Dina svar sammanställs utan koppling till din beställning och ses bara av verksamhetens ägare. Rättslig grund: **berättigat intresse** att följa upp och förbättra kvaliteten på tjänsten.
- **Visa ditt omdöme på webbplatsen** — bara om du själv kryssar i att du godkänner det i enkäten. Då kan ditt svar på frågan ”Vad var bäst?” visas på niptonline.se tillsammans med din ålder, till exempel ”Kvinna, 40 år”, aldrig med namn eller något annat som pekar ut dig. Verksamhetens ägare läser och godkänner varje omdöme innan det visas. Rättslig grund: **ditt uttryckliga samtycke**, som du kan återkalla när som helst genom att mejla info@niptonline.se . Då tar vi bort omdömet från webbplatsen. Eftersom omdömet visas offentligt bör du inte skriva något du inte vill ska vara synligt för andra.
- **Följa upp ditt ärende i patientportalen** — vi sparar tidpunkten för ditt senaste besök på din sida så att vår personal kan se om du hunnit ta del av information, ditt provsvar eller enkäten innan vi eventuellt kontaktar dig. Tidpunkten ses bara av vår personal. Rättslig grund: **berättigat intresse** att kunna hantera och följa upp ärenden.
- **Anonym besöksstatistik för att förbättra webbplatsen och utvärdera våra annonser** — rättslig grund: **berättigat intresse**. Statistiken är aggregerad och kan inte kopplas till dig som person.
- **Annonsklicks-ID från Google Ads (gclid, på iOS gbraid eller wbraid)** — rättslig grund: **ditt samtycke** (cookies för marknadsföring). Du kan återkalla samtycket när som helst via cookieinställningarna.
- **Mäta resultatet av våra annonser (kampanj och sökord)** — för att se vilka annonser som leder till beställningar sparar vi, kopplat till din beställning, de annonsuppgifter som beskrivs i punkt 2. Vi sparar inte vad du själv sökt på. Rättslig grund: **ditt samtycke** (cookies för marknadsföring), som du kan återkalla när som helst via cookieinställningarna. Uppgifterna ses bara av verksamhetens ägare och delas inte med någon annan. Godkänner du inte marknadsföringscookies sparas inget av detta.

Personnummer och hälsouppgifter räknas som känsliga personuppgifter enligt GDPR artikel 9 och hanteras med extra skydd — se punkt 6.

## 4. Vem delar vi dina uppgifter med?

Uppgifter delas endast vid behov, med tre typer av mottagare:

**Personuppgiftsbiträden** (agerar enbart på vår instruktion och under biträdesavtal):

- **Vivi Care** (journalsystemet där din journal förs),
- **Stripe** (betalning),
- **LabPortalen och Giddir** (remisshantering),
- **Provio Nordic AB**, som förmedlar provtagning genom ett nätverk av provtagningskliniker. Klinikerna i Provios nätverk omfattas av vårt avtal med Provio och får bara de uppgifter som behövs för provtagningen,
- **provtagningskliniker utanför Provios nätverk** som vi samarbetar med. Med dem har vi egna biträdesavtal, och de får bara de uppgifter som behövs för provtagningen,
- övriga tekniska leverantörer (drift, e-post, IT-system och anonym webbanalys).

**Gemensamt personuppgiftsansvariga** (vi delar ansvaret för behandlingen tillsammans):

- Laboratoriet (Life Genomics AB) som utför den medicinska analysen. För den delen av behandlingen är Galenius Health AB och laboratoriet gemensamt personuppgiftsansvariga enligt artikel 26 GDPR. Innan analysen påbörjas mailar laboratoriet ett eget samtyckesformulär till dig, separat från beställningen hos oss — analysen påbörjas inte förrän det är signerat. Samtycket beskriver ansvarsfördelningen mellan oss närmare, och laboratoriets egen integritetsinformation styr hur de i övrigt hanterar dina uppgifter under analysen. Du kan vända dig till oss eller till laboratoriet för att utöva dina rättigheter avseende denna behandling.

**Egna personuppgiftsansvariga** (ansvarar själva för sin behandling):

- **PostNord** transporterar provkitet och ditt prov. De uppgifter PostNord får för transporten behandlar PostNord enligt sin egen integritetspolicy, som du hittar i PostNords integritetsmeddelande (https://www.postnord.se/integritetsmeddelande/).
- **46elks AB** förmedlar våra SMS och samtal. 46elks är teleoperatör och behandlar uppgifterna enligt lagen om elektronisk kommunikation och sin egen integritetspolicy.

All behandling sker under sekretess enligt dataskyddslagstiftningen.

## 5. Överförs dina uppgifter utanför EU/EES?

Vi strävar efter att dina uppgifter stannar inom EU/EES. Journalsystemet Vivi Care behandlar dina uppgifter i Sverige. Laboratoriet för inte över uppgifter till länder utanför EU/EES, och SMS och samtal via 46elks behandlas inom EU. Vissa av våra leverantörer, till exempel betalningsleverantören Stripe och leverantörer av IT- och supportsystem, ingår i koncerner med verksamhet utanför EU/EES eller använder underleverantörer där. När uppgifter förs över i sådana fall skyddas de genom EU-kommissionens standardavtalsklausuler eller motsvarande skyddsåtgärder. Du kan be om en kopia av skyddsåtgärderna via dpo@niptonline.se .

## 6. Hur skyddar vi dina uppgifter?

Ditt personnummer, dina svar i hälsodeklarationen, dina meddelanden och eventuella avvikelser krypteras redan i kassan och portalen innan de sparas, och kan bara läsas av behörig personal. All trafik till webbplatsen sker krypterat (HTTPS), i linje med Socialstyrelsens och IVO:s krav. Din journal förs i journalsystemet Vivi Care, där journaler krypteras vid både överföring och lagring. Kommunikation med laboratoriet sker via krypterade anslutningar. Åtkomsten till känsliga uppgifter är begränsad till personal som behöver den för att utföra sitt arbete, och vi loggar vem som öppnar en beställning och när. Provtagningskliniker får bara de uppgifter som behövs för provtagningen. Kliniker utanför Provios nätverk får tillgång till vår klinikportal först när de skrivit under biträdesavtal med oss. Enkätsvar krypteras innan de sparas och kan bara läsas av verksamhetens ägare.

## 7. Hur länge sparar vi dina uppgifter?

Din journal i Vivi Care (hälsodeklaration, remiss och läkarens bedömning) sparas enligt Patientdatalagen, normalt minst 10 år efter senaste anteckning. Vår egen kopia av din hälsodeklaration tar vi bort automatiskt 30 dagar efter att din journalpost skapats och signerats. Ditt personnummer i patientportalen tas bort när journalposten är signerad och ditt ärende avslutats, senast 12 månader efter att journalposten skapades. Provsvars-PDF och remiss raderas 7 dagar efter att du hämtat dem, och senast 30 dagar efter uppladdning. Fostrets kön och kön-PDF raderas 7 dagar efter att du öppnat dem, senast 60 dagar. En länk som du delar med anhöriga gäller i 7 dagar. Kunduppgifter på manuellt skapade fraktsedlar rensas automatiskt 30 dagar efter leverans, senast 90 dagar efter att fraktsedeln skapades. Din plats i telefonkön raderas när ärendet är hanterat. SMS, samtalslogg och meddelanden i patientportalen sparas i 12 månader efter att ärendet avslutats, så att vi kan hjälpa dig om något skulle komma upp efter förlossningen, och raderas därefter. Uppgifter om din beställning (namn, kontaktuppgifter, betalning) sparas till utgången av det sjunde året efter köpet enligt bokföringslagen, och anonymiseras därefter. Laboratoriets lagringstider framgår av samtyckesformuläret du får från laboratoriet. Övriga uppgifter sparas endast så länge det krävs för ändamålet ovan eller enligt lag. Uppgifter som endast grundar sig på samtycke (t.ex. vissa cookies) sparas till dess du återkallar samtycket. Anonym besöksstatistik innehåller inget som identifierar dig och sparas hos Umami i högst sex månader. Annonsens kampanjuppgifter i webbläsarens sessionslagring raderas när du stänger fliken. Annonsklicks-ID (gclid) i din webbläsare sparas i högst 90 dagar. Annonsuppgifter som kopplats till din beställning (kampanj, sökord, landningssida) sparas i högst 24 månader och Googles annonsklicks-ID på beställningen i högst 90 dagar, och raderas därefter automatiskt; i din webbläsare sparas de i högst 90 dagar. Paketräknaren på vår egen server sparar endast antal per timme. Enkätsvar sparas så länge de behövs för att utvärdera och förbättra tjänsten. Ett omdöme som visas på webbplatsen visas tills du ber oss ta bort det eller tills vi själva tar bort det. Tidpunkten för ditt senaste besök i patientportalen sparas på din beställning och hanteras som övriga beställningsuppgifter.

## 8. Dina rättigheter

Du har rätt att:

- få veta vilka uppgifter vi har om dig och begära ett registerutdrag,
- begära rättelse av felaktiga uppgifter,
- begära radering, i den mån vi inte är skyldiga att spara uppgifterna (t.ex. enligt patientdatalagen eller bokföringslagen),
- begära begränsning av behandlingen eller invända mot den,
- få ut dina uppgifter i ett maskinläsbart format (dataportabilitet), och
- återkalla ett lämnat samtycke när som helst, utan att det påverkar behandling som redan skett.

Vi journalför i Vivi Care, och om du önskar ett utdrag ur din journal mejlar du oss på info@niptonline.se . Din journal innehåller din hälsodeklaration, ditt provresultat, eventuell remiss och läkarens bedömning.

Eftersom enkätsvaren inte är kopplade till din beställning kan vi inte på egen hand hitta just dina svar. Vill du att ett enkätsvar eller ett omdöme på webbplatsen tas bort, mejla oss och beskriv det (till exempel vad du skrev och ungefär när), så tar vi bort det.

Du har också rätt att lämna klagomål till **Integritetsskyddsmyndigheten (IMY)** om du anser att vi behandlar dina uppgifter felaktigt.

## 9. Automatiserat beslutsfattande

Vi använder inget automatiserat beslutsfattande. Alla beslut som rör din undersökning och ditt provsvar fattas av vårdpersonal — provsvar bedöms alltid manuellt, och vid avvikande resultat erbjuds du alltid uppföljande rådgivning.

## 10. Cookies

Läs mer om vilka cookies vi använder och hur du styr ditt samtycke i vår cookiepolicy (/cookie-policy/).

## 11. Ändringar av policyn

Vi kan uppdatera den här policyn, exempelvis vid ändrad lagstiftning eller nya leverantörer. Väsentliga ändringar meddelas på webbplatsen. Datumet högst upp visar när policyn senast uppdaterades.

## 12. Kontakt

Har du frågor om den här policyn eller vill utöva någon av dina rättigheter, kontakta oss på info@niptonline.se  eller vårt dataskyddsombud på dpo@niptonline.se .
