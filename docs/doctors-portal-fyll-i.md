# Doctors Portal: automatisk ifyllning av patienten (hälsodeklarationen)

Status: byggt och testat mot en förenklad formulärkopia, **ej deployat** och **ej provat mot den riktiga sidan**.

## Vad det gör
Knappen **Fyll i Doctors Portal** i hälsodeklarationens fönster (efter "Visa hälsodeklaration"):
- öppnar `https://doctors.geneplanet.com/patients/add`, och
- fyller i Patientnamn, Efternamn, Födelsedatum (räknas ut ur personnumret), Telefon, E-post, Längd, Vikt, Personnummer, Beräknat förlossningsdatum, Datum för senaste ultraljud, Antal graviditeter (Gravida) och Antal födslar (Para). **Korionicitet** (hälsodeklarationens fråga "Vet du om fostren har varsin moderkaka?", `separate_placentas`, bara vid 2 foster) fylls AVSIKTLIGT INTE i – personalen gör det själv; skriptet läser bara de fält som listas här. **Tidigare screeningtest** sätts alltid till "Inget test utfört" (oavsett patientens svar). **Provtagningsdatum och -tid** hämtas från patientens rapportering av provtagning (`order.samplingDate/samplingTime`), inte från hälsodeklarationen, och fylls bara i om patienten rapporterat en tid.
- Fyller **inte** i: följdfrågor, Vanishing Twin-syndrom (saknar motsvarighet i hälsodeklarationen), kön, antal foster, graviditetslängd (automatisk beräkning), rutan "Jag bekräftar…". Skriptet sparar aldrig.
- Fyller från och med 1.5.0 även i **Provtagningskit-streckkod** (Provkit-ID) och **ja/nej-frågorna** (se nedan).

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

## Version 1.5.0 (2026-11-12): Provkit-ID och ja/nej-frågor
**Ej provat mot riktiga Doctors Portal** (bara mot en förenklad kopia i jsdom). Portalen skickar nu `kit_id` och `yn` (ja/nej-svar per nyckel) med meddelandet.
- **Streckkod:** fältet `input[name=kitBarcode]` är ett sökfält med rullista (ng-bootstrap typeahead). Skriptet skriver in kit-ID:t, väntar på att rullistan visar raden med exakt samma ID och klickar den. Finns inget sådant ID visas "finns inte i listan" i rutan (kitet är då inte registrerat hos Doctors Portal) och ID:t står kvar inskrivet. Två försök, sedan klart. Antagen struktur: rader som `ngb-typeahead-window button`.
- **Ja/nej:** frågan hittas på sin rubrik (mönstren i `YESNO` överst i skriptet), inte på ordning. Knapparna är `gpu-option-button` med texten Ja/Nej. Nyckeln är samma som i `hd-schema.php` (`ivf`, `heparin`, `cancer_history` …). Patientens svar "Vet ej" (finns inte i Doctors Portal) klickas som **Nej** (version 1.5.1). Varje fråga klickas **en gång**; klicket kontrolleras (klassen på knappen ändras) och den klickade knappen får en grön ram. redan valda frågor och frågor som inte hittas lämnas åt dig och visas med ✗ i rutan.
- Följdfrågor (t.ex. äggkälla vid IVF) fylls inte i: de matar du in själv som kontroll. Vanishing Twin-syndrom saknas i hälsodeklarationen.
- Ny fråga hos Doctors Portal? Lägg en rad i `YESNO` (nyckel, etikett, rubrikmönster); finns frågan inte i `hd-schema.php` måste den läggas där först.

## Version 1.6.0 (2026-11-12): fostrets kön och Vanishing Twin
- **Fostrets kön:** hälsodeklarationens "Vill du veta fostrets kön?" (Ja/Nej) klickas på knapparna `genderInformationYes`/`genderInformationNo` (fasta id i Doctors Portal). Antagande: Ja hos dem betyder att kön ska meddelas. Kontrollera rubriken första gången.
- **Vanishing Twin-syndrom:** finns inte i hälsodeklarationen och får alltid **Nej** (`fixed: 'nej'` i `YESNO`; ändra där om det behövs). Frågan hittas på rubriken (`/vanishing twin/`).
- Följdfrågor och antal foster fylls fortfarande inte i.

## Version 1.6.1 (2026-11-12): DHL-fraktsedelnummer
Fältet `#dhlWaybill` (obligatoriskt, används aldrig) fylls alltid i med `00-0000-00` (`WAYBILL_ALWAYS` överst i skriptet). Fältet har en egen formatering (`appdhlwaybill`); visar det något annat än siffrorna `00000000` efteråt markeras det ✗ i rutan. Antal foster fylls i av Doctors Portal själv när paket väljs.
