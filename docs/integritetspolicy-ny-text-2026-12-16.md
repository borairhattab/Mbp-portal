# Integritetspolicy niptonline.se: textförslag efter Vivi Care (2026-12-16)

Status: **ersatt av `integritetspolicy-slutlig-text-2026-12-30.md`, som publicerades 2026-12-30.** Det här var förslaget. Gäller `wordpress-theme/niptonline/page-integritetspolicy.php` (nu "Senast uppdaterad 2026-10-28"). Bygger på genomgången i `integritetspolicy-uppdatering-2026-12.md` och ägarens beslut (bara niptonline.se, inget till Google, Life Genomics gemensamt ansvarig art. 26, Vivi Care = journalsystem med biträdesavtal Galenius–Vivi Care, PostNord egen ansvarig).

**Så läser du:** per punkt står vad som ska läggas till eller bytas ut. Text i **[hakparentes]** är beslut som ägaren måste ta innan publicering. Punkterna 1, 8, 9, 10, 11 och 12 i policyn ändras inte (utom datumet).

## Beslut som behövs innan texten kan publiceras

| # | Fråga | Förslag |
|---|---|---|
| B1 | Hur länge ska **SMS-logg, samtalslogg och meddelanden** ligga kvar? Ägaren vill att de finns kvar till efter förlossningen om det skulle komma på tal. | **12 månader efter "Avsluta ärende".** Ärendet avslutas strax efter provsvaret (vecka ca 10–14) och förlossningen sker ca 6 månader senare, så 12 månader täcker förlossning med marginal. Går att bygga med fältet som redan finns (`niptClosedAt`). |
| B2 | **Hälsodeklaration och personnummer** i portalen efter journalföring i Vivi Care. | **Raderas av personalen direkt efter att posten signerats i Vivi Care** (knappen "Radera hälsodeklaration" finns redan och loggas). Journalen i Vivi Care är den lagringspliktiga kopian (10 år). Personnumret raderas med samma rutin. |
| B3 | **Kunduppgifter och order** (namn, adress, e-post, telefon, betalning) efter avslutat ärende. | **7 år** (bokföringslagen). Därefter raderas orderns kunduppgifter. Behöver byggas om det ska vara automatiskt. |
| B4 | Ska texten **lova automatisk gallring** (B1 och B3) eller beskriva dagens läge ("raderas manuellt")? | Bygg gallringen först och publicera sedan. Att publicera en lagringstid som inte efterlevs är värre än dagens text. |

## Punkt 2: Vilka uppgifter samlar vi in?

**Byt** raden "Personnummer" och raden "Hälsouppgifter" mot:

- **Personnummer:** krävs för korrekt provsvar, remiss och journalföring. Är det du som fyller i hälsodeklarationen åt någon annan använder vi uppgifterna (namn och personnummer) som står i hälsodeklarationen, eftersom det är den personens journal vi för.
- **Hälsouppgifter:** dina svar i hälsodeklarationen (t.ex. beräknat förlossningsdatum, graviditetsvecka, tidigare graviditeter, relevant sjukdomshistorik) samt resultatet av din NIPT-analys.

**Lägg till** (efter "Meddelanden"):

- **SMS och samtal:** om du ger oss ditt telefonnummer skickar vi SMS om din beställning, till exempel när provkitet skickats och när ditt provsvar är klart, och vår personal kan ringa dig eller svara på dina SMS. Vi sparar telefonnumret, SMS-texten (krypterad), tidpunkten och om meddelandet kom fram. Provsvar och personnummer skickas aldrig i SMS. Samtal spelas inte in. Ringer du oss kan vi se ditt telefonnummer och koppla det till din beställning så att vi kan hjälpa dig snabbare. Ringer du när alla är upptagna kan du välja att bli uppringd. Då sparar vi ditt nummer tillfälligt i en kölista som tas bort när ärendet är hanterat.
- **Leveransuppgifter:** för att skicka provkitet och ta emot ditt prov i retur lämnar vi ditt namn, din adress, ditt telefonnummer och din e-postadress till PostNord (se punkt 4).
- **Journal i Vivi Care:** när ansvarig läkare fört över din hälsodeklaration till journalen skapas en journalpost i vårt journalsystem Vivi Care. Den innehåller dina svar i hälsodeklarationen, en eventuell remiss och läkarens korta bedömning. Provsvar, meddelanden, SMS och samtalsloggar förs inte in i journalen.
- **Provsvar och fostrets kön som PDF eller digitalt avslöjande:** om du får ditt provsvar eller fostrets kön som PDF eller som digitalt avslöjande sparar vi dem krypterat tillfälligt (se punkt 7). Du kan själv skapa en länk som du delar med anhöriga. Den som har länken kan se avslöjandet i 7 dagar utan personnummer.
- **Remiss:** har du fått en allmänremiss från oss sparar vi den tillfälligt som krypterad PDF så att du kan hämta den.

**Tekniska uppgifter:** ingen ändring. Meningen "Vi rapporterar inga köp eller andra händelser tillbaka till Google" stämmer och ska stå kvar. **Förutsättning:** Google Ads-CSV-exporten (`mbp-ads-conversions`) är borttagen när policyn publiceras (väntar på ägarens OK, se `docs/todo.md`).

## Punkt 3: Varför behandlar vi dina uppgifter, och med vilket lagstöd?

**Lägg till** tre rader:

- **Meddela dig om din beställning via SMS, mejl och telefon** (provkit på väg, provsvar klart, svar på dina frågor, återuppringning) – rättslig grund: **fullgörande av avtal**. Vi skickar ingen marknadsföring via SMS.
- **Leverans av provkit och retur av prov** (uppgifter till PostNord), samt **leverans av provsvar och fostrets kön som PDF eller digitalt avslöjande** – rättslig grund: **fullgörande av avtal**. För hälsouppgifter dessutom att tillhandahålla vård.
- **Journalföring i Vivi Care** – ingår redan i raden om journalföring enligt patientdatalagen. Ändra den raden till: "*Utfärda remiss, ta emot provsvar och föra journal enligt patientdatalagen (personnummer, hälsodeklaration, remiss och läkarens bedömning, som förs in i journalsystemet Vivi Care) – rättslig grund: **rättslig förpliktelse** som vårdgivare.*"

## Punkt 4: Vem delar vi dina uppgifter med?

**Byt** listan över personuppgiftsbiträden mot (rollerna bör bekräftas av DPO):

- **Vivi Care** (journalsystem för din journal),
- **46elks AB** (SMS och telefoni) [bekräfta biträdesavtal],
- **Stripe** (betalning),
- **LabPortalen** (hantering av remisser till laboratoriet),
- **Synlab och Unilabs** (provtagning på de provtagningsställen du väljer),
- **Umami** (anonym besöksstatistik),
- övriga tekniska leverantörer (drift och IT-system).

**Lägg till** under "Gemensamt personuppgiftsansvariga" ingen ändring (laboratoriet/Life Genomics stämmer redan).

**Lägg till** ett nytt stycke "**Egna personuppgiftsansvariga**":

- ***PostNord** transporterar provkit och prov. För de uppgifter PostNord får för transporten (namn, adress, telefon och e-post för avsändare och mottagare, spårning) är PostNord egen personuppgiftsansvarig och behandlar dem enligt sin egen integritetspolicy.*

## Punkt 6: Hur skyddar vi dina uppgifter?

**Byt** meningen "Kommunikation med laboratoriet sker via krypterade anslutningar och under personuppgiftsbiträdesavtal" mot "*Kommunikation med laboratoriet sker via krypterade anslutningar och under avtal.*" (Life Genomics är gemensamt ansvarig, inte biträde.)

**Lägg till**: "*Din journal förs i Vivi Care, där åtkomsten kräver personlig inloggning med BankID och är begränsad till behörig vårdpersonal. Provsvars-PDF, fostrets kön och remisser sparas krypterade och nås bara via din personliga länk och ditt personnummer. Efter fem felaktiga försök låses åtkomsten. SMS-text sparas krypterat.*"

## Punkt 7: Hur länge sparar vi dina uppgifter?

**Byt** inledningen "Vårddokumentation sparas enligt Patientdatalagen…" mot (innehåll beroende på B1–B3):

> *Din journal i Vivi Care (hälsodeklaration, remiss och läkarens bedömning) sparas enligt patientdatalagen, normalt minst 10 år efter senaste anteckning. När hälsodeklarationen förts över till journalen tar vi bort vår egen kopia av hälsodeklarationen och ditt personnummer i patientportalen **[B2]**. Provsvars-PDF raderas 7 dagar efter att du hämtat den och senast 30 dagar efter uppladdning. Fostrets kön och kön-PDF raderas 7 dagar efter att du öppnat dem, senast 60 dagar. En länk som du delar med anhöriga gäller i 7 dagar. En remiss som du hämtar raderas enligt samma städning. Kunduppgifter på manuellt skapade fraktsedlar rensas 7 dagar efter leverans, senast efter 90 dagar. Din plats i telefonkön raderas när ärendet är hanterat. SMS, samtalslogg och meddelanden i patientportalen sparas **[12 månader efter avslutat ärende, B1]** så att vi kan hjälpa dig om något skulle komma upp efter förlossningen, och raderas därefter. Uppgifter om din beställning (namn, kontaktuppgifter, betalning) sparas i sju år enligt bokföringslagen **[B3]**.*

Resten av punkt 7 (Umami, annonsuppgifter, enkät, omdöme, besökstidpunkt) ändras inte.

## Punkt 5: Överföring utanför EU/EES

Ingen textändring föreslagen, men **verifiera** innan publicering var Vivi Care, 46elks, Stripe och Umami faktiskt behandlar data. Stämmer inte "kan behandla uppgifter utanför EU/EES" ska meningen preciseras.

## Datum

"Senast uppdaterad: 2026-12-XX" sätts vid publicering.

## Att verifiera före publicering

- Skickar Vivi Care egna meddelanden till patienten när en journalpost skapas, och ser patienten journalen på Mina sidor? (Fråga till Vivi Care. Påverkar punkt 2 och 4.)
- 46elks biträdesavtal och att ingen samtalsinspelning är aktiv.
- Umami-lagring "högst sex månader" och var Umami körs.
- Roller för LabPortalen, Synlab och Unilabs (DPO).
- Att `cookie-policy` inte påverkas.

## Genomförande

1. Ägaren beslutar B1–B4, DPO läser.
2. Google Ads-CSV-exporten tas bort (deploy).
3. Gallring (B1, B3) byggs och deployas, om texten ska lova den.
4. `page-integritetspolicy.php` ändras i egen arbetsyta, backup av live-filen, deployskript efter mallen, ship, push-kommandon.
5. `docs/live-state.md` och minnesanteckningen uppdateras.
