# Doctors Portal: automatisk ifyllning av patienten (hälsodeklarationen)

Status: byggt och testat mot en förenklad formulärkopia, **ej deployat** och **ej provat mot den riktiga sidan**.

## Vad det gör
Knappen **Fyll i Doctors Portal** i hälsodeklarationens fönster (efter "Visa hälsodeklaration"):
- öppnar `https://doctors.geneplanet.com/patients/add`, och
- fyller i Patientnamn, Efternamn, Födelsedatum (räknas ut ur personnumret), Telefon, E-post, Längd, Vikt, Personnummer, Beräknat förlossningsdatum, Datum för senaste ultraljud, Antal graviditeter (Gravida) och Antal födslar (Para). **Tidigare screeningtest** sätts alltid till "Inget test utfört" (oavsett patientens svar). **Provtagningsdatum och -tid** hämtas från patientens rapportering av provtagning (`order.samplingDate/samplingTime`), inte från hälsodeklarationen, och fylls bara i om patienten rapporterat en tid.
- Fyller **inte** i: ja/nej-frågor, kön, antal foster, graviditetslängd (automatisk beräkning), streckkod, DHL-nummer och rutan "Jag bekräftar…". Skriptet sparar aldrig.

Fälten finns först när ett paket (t.ex. Basic) är valt. Skriptet väntar på dem i upp till 5 minuter.

## Installera (en gång, Chrome)
Tampermonkey → Skapa nytt skript → klistra in hela `tools/doctors-portal-fyll-i.user.js` → Spara. Ladda om portalen. Utan skriptet visar knappen ett meddelande och gör inget.

## Hur uppgifterna rör sig
Som PostNord-skriptet: `window.postMessage` inom portalsidan → Tampermonkeys eget lager (högst 5 min) → Doctors Portal fyller i och raderar dem direkt. Inget via adressfält, urklipp eller server. Hälsodeklarationen måste redan vara uppvisad (dekrypterad och loggad som HD-DEKRYPTERING) för att knappen ska ha något att skicka.

## Justera (överst i skriptet)
- `DATE_ORDER`: alla datumfält skrivs `dmy` (DD.MM.ÅÅÅÅ). `mdy` (MM.DD.ÅÅÅÅ) provades först och gav "Födelsedatum är ogiltigt" i Doctors Portal 2026-11-02.
- `PNR_FORMAT`: `10` (standard: ÅÅMMDDNNNN, inga bindestreck), `asis`, `12`, `12dash`, `10dash`.
- `SCREENING_ALWAYS`: värdet som alltid väljs i "Tidigare screeningtest".
- Fält som redan fyllts i rörs inte igen, så dina egna ändringar skrivs inte över. Byter du paket efter ifyllnaden töms formuläret och skriptet fyller inte i igen (klicka knappen i portalen igen).
- Fälten hittas på id (`firstName`, `birthday`, `dueDate`, `dateOfLastUltrasoundScan`, `priorScreeningTestType` …); Gravida/Para saknar id och hittas på rubriktexten.
- Maskerade datumfält: om värdet inte tas emot provar skriptet `execCommand('insertText')`.

## Version 1.3.0 (2026-11-02, efter första riktiga försöket)
Första försöket visade: Doctors Portal bytte året i födelsedatum och förlossningsdatum mot innevarande år när hela datumet skrevs in på en gång (`07.12.1998` blev `07.12.2026`, `18.04.2027` blev `18.04.2026`), och provtagningsdatum, Gravida och Para hittades inte (fälten saknar id).
- Datumfälten skrivs nu **tecken för tecken** med webbläsarens egen inmatning (`DATE_TYPING`, `TYPE_DELAY_MS`). Försök 1: hela datumet med punkter. Försök 2: bara siffror (om fältet själv sätter in punkterna). Försök 3: hela värdet på en gång.
- Provtagningsdatum = fältet precis före tidsfältet; Gravida/Para = de två talfält som saknar id. Etiketter med inbäddade fält hittas också.
- Kontroll efter ifyllnad: datum/personnummer/tid som sidan ändrat skrivs om en gång; rutan visar annars vad som skrevs och vad fältet visar.
- **Ej provat i riktiga Chrome mot Doctors Portal** (jsdom saknar webbläsarens inmatning).

## Version 1.4.0 (2026-11-02): datum väljs i kalendern
**Orsak till att året blev innevarande år:** Doctors Portal (Angular, ng-bootstrap-kalender) tolkar inskrivna datum med `general.dateFormat` från språkfilen. På svenska är den `DD.MM.ÅÅÅÅ` (engelska `DD.MM.YYYY`). Bokstaven Å är ingen årssymbol för datumtolken (moment), så det inskrivna året ignoreras och innevarande år används. Därför fungerar bara kalendern på svenska.
- Skriptet öppnar nu kalendern, väljer år (select), månad (select) och klickar dagen, som en användare. Inskrivning (hela datumet, bara siffror, hela värdet) är reserv.
- Kalenderns uppbyggnad är antagen efter ng-bootstraps standard (`ngb-datepicker`, två `select` för månad/år, `.ngb-dp-day`). **Ej provat mot riktiga sidan.** Rutan visar ett spår per försök ("kalender öppen › klickade dag 17 › värde: …") om något går fel.
- Alternativ om kalendern inte går att styra: byt Doctors Portals språk (nere till vänster) till English, då fungerar inskrivning (`DD.MM.YYYY`).
- "Tidigare screeningtest" hittas även i engelskt gränssnitt.
