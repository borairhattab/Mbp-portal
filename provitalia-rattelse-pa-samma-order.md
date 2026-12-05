# Rättelse av provsvar på samma order: förslag från Provitalia AB till Galenius Health AB (2026-12-02)

Det här dokumentet är skrivet för Galenius utvecklare och för den Claude-session som bygger partner-API:t. Det bygger vidare på ert dokument "Läget inför första provet" (2026-12-02), avsnitt 3, och på vårt besked från 2026-11-30, avsnitt 4. Inga hemligheter står i dokumentet.

## 1. Sammanfattning

- Första provet gick igenom 2026-12-02: order 3882, paketlistan, "Testa webhook", `referral_sent`, `result_ready`, hämtning och kvittens fungerade utan fel och utan omförsök.
- Provitalias ägare vill ändra hur rättelser går till. En rättelse ska ligga på **den ursprungliga ordern**, inte på en ny.
- Två saker ska gå att göra:
  - **A. Ni rättar på eget initiativ.** Er personal laddar upp rätt fil på samma order, också efter vår kvittens, och vi får en signal om det.
  - **B. Vi begär rättelse.** Vår läkare begär rättelse av ett provsvar på den ursprungliga ordern, utan att några personuppgifter skickas igen.
- Vägen med en ny order (vårt besked 2026-11-30, avsnitt 4) ligger kvar som reserv för rättelser som kommer efter att ni raderat ordern. Den är byggd hos oss och kräver inget nytt av er.
- Det ni behöver bygga står i avsnitt 2 till 4. Våra frågor står i avsnitt 7.

## 2. Del A: ny filversion på en kvitterad order

**I dag:** en kvitterad fil kan inte bytas, försöket ger 409.

**Förslag:**

1. Er personal kan ladda upp en ny PDF på en order med status `completed`, så länge ordern inte är raderad hos er. I portalen bekräftar personalen att det är en rättelse.
2. Filen sparas som en ny version. Första filen är version 1, nästa version 2 och så vidare.
3. Ordern går tillbaka från `completed` till `result_ready`.
4. Ni skickar en ny webhook-händelse, **`result_corrected`**, till vår mottagaradress. Samma kropp som övriga händelser (`event`, `event_id`, `partner_order_id`), nytt `event_id`, samma signatur och samma omförsök.
5. `GET /partner/orders/{partner_order_id}` visar den senaste versionen i `result`, med två nya fält:

   | Fält | Typ | Betydelse |
   |---|---|---|
   | `result.version` | heltal, från 1 | Vilken version `sha256` och filen gäller |
   | `result.corrected_at` | tidpunkt eller `null` | När den senaste rättelsen laddades upp. `null` för version 1 |

6. `GET …/result` ger alltid den senaste versionen.
7. Vi kvitterar med `POST …/result/ack` och skickar med `sha256` för den fil vi hämtat. Stämmer den inte med den senaste versionen svarar ni 409, och vi hämtar om. Efter kvittensen blir ordern `completed` igen.
8. Er radering räknas från den **senaste** kvittensen, inte den första.
9. Är ordern redan raderad hos er går det inte att ladda upp. Portalen säger då till personalen att kontakta Provitalia, och vi lägger en ny order enligt reservvägen.
10. Ingen ny remiss skickas, patienten kontaktas inte och rättelsen debiteras inte.

**Samma sak före vår kvittens:** vi kvitterar normalt inom några sekunder, men om er personal byter fil mellan vår hämtning och vår kvittens ska punkt 7 gälla (409, vi hämtar om). Beskriv hur det fungerar i dag.

## 3. Del B: vi begär rättelse

**Nytt anrop:** `POST /partner/orders/{partner_order_id}/correction-request`

Kropp:

| Fält | Typ | Betydelse |
|---|---|---|
| `request_id` | sträng, 1 till 64 tecken ur `A-Z a-z 0-9 . _ : -` | Vårt id för begäran. Samma id igen ger samma svar och skapar ingen ny begäran |
| `reason` | en av `wrong_file`, `wrong_patient`, `unreadable`, `incomplete`, `other` | Orsak. Ingen fritext, så att inga personuppgifter eller medicinska uppgifter hamnar i fältet |

Svar:

| Svar | När |
|---|---|
| 201 | Begäran är skapad |
| 200 | Samma `request_id` har redan tagits emot |
| 409 `result_purged` | Ordern är raderad hos er. Vi går då över till reservvägen med ny order |
| 409 `not_correctable` | Ordern har inget kvitterat provsvar, eller en begäran är redan öppen |

Hos er:

1. Begäran syns för er personal i portalen på den ursprungliga ordern, med orsaken.
2. Ordern får ett nytt objekt i `GET /partner/orders/{partner_order_id}`:

   | Fält | Betydelse |
   |---|---|
   | `correction.request_id` | Vårt id |
   | `correction.reason` | Orsaken vi skickade |
   | `correction.requested_at` | När ni tog emot begäran |
   | `correction.state` | `open`, `corrected` eller `declined` |

3. Personalen gör ett av två:
   - **Rättar:** laddar upp rätt fil. Då gäller del A, och `correction.state` blir `corrected`.
   - **Avslår:** filen var rätt. `correction.state` blir `declined`, och ni skickar webhook-händelsen **`correction_declined`**. Ordern står kvar som `completed`.
4. Så länge en begäran är `open` raderar ni inte ordern.
5. Inga personuppgifter skickas i anropet. Ni har redan patienten på ordern.

## 4. Nya webhook-händelser i korthet

| Händelse | När | Vad vi gör |
|---|---|---|
| `result_corrected` | En ny filversion har laddats upp på en order, oavsett om vi begärt det eller inte | Läser ordern, hämtar filen, kontrollerar `sha256`, kvitterar. Den äldre filen märks som ersatt hos oss och läkaren går igenom den nya |
| `correction_declined` | Er personal har avslagit vår begäran | Läser ordern och visar för läkaren att begäran avslogs |

Som förut litar vi inte på något i signalen utöver händelsens namn och vårt eget `partner_order_id`. Allt annat läser vi från ordern.

## 5. Ordning för införandet

1. Ni svarar på frågorna i avsnitt 7.
2. Vi bygger vår del på testmiljön. Vår mottagare svarar i dag 200 på händelser den inte känner till och gör inget med dem, så en `result_corrected` som skickas för tidigt går förlorad utan felmeddelande. Skicka därför inga nya händelser till oss förrän vi skrivit att vi tar emot dem.
3. Ni slår på del A och B för Provitalia.
4. Vi provar tillsammans enligt avsnitt 6.

Under tiden gäller reservvägen: Borair kontaktar oss, och vår läkare lägger en ny order.

## 6. Prov

Körs på testmiljön med testpersonen från första provet och en order som börjar på `PV-STG-`.

| Nr | Vad | Väntat resultat |
|---|---|---|
| R1 | Vanlig order fram till kvittens, som i första provet | Ordern är `completed` |
| R2 | Ni laddar upp en ny fil på samma order | Ordern blir `result_ready`, `result.version` är 2, vi får `result_corrected` |
| R3 | Vi hämtar och kvitterar | Ordern blir `completed`. Kontrollsumman hos oss är densamma som den ni anger för version 2 |
| R4 | Vi skickar en begäran om rättelse med orsaken `wrong_file` | 201. Begäran syns i er portal. `correction.state` är `open` |
| R5 | Samma `request_id` en gång till | 200, ingen ny begäran |
| R6 | Ni rättar: laddar upp en ny fil | Som R2 och R3 med version 3. `correction.state` är `corrected` |
| R7 | Ny begäran, och ni avslår | Vi får `correction_declined`. `correction.state` är `declined`. Ordern är `completed` |
| R8 | Begäran på en raderad order | 409 `result_purged` |
| R9 | Kvittens med en `sha256` som inte hör till senaste versionen | 409 |

## 7. Frågor till er

1. Går del A och del B att bygga så som de står? Skriv vad ni vill ändra, också namn på fält och händelser. Vi anpassar oss.
2. Behåller ni äldre filversioner, eller ersätts filen? För oss räcker det att den senaste går att hämta. Vi sparar själva alla versioner vi kvitterat.
3. Kan raderingen räknas från den senaste kvittensen (avsnitt 2, punkt 8) och vänta medan en begäran är öppen (avsnitt 3, punkt 4)?
4. Hur fungerar ett filbyte före vår kvittens i dag?
5. Behöver er personal något mer än orsaken för att kunna handlägga en begäran? Vi vill inte skicka fritext.
6. Finns det en gräns för hur många versioner en order kan få? Vi föreslår ingen gräns från vår sida.

## 8. Det vi bygger hos oss

- Mottagaren tar emot `result_corrected` och `correction_declined`.
- Varje filversion sparas på samma order. Den äldre märks som ersatt och raderas inte.
- Läkaren får en tydlig markering i ärendet när ett rättat provsvar kommit in och måste gå igenom det på nytt. Patienten ser inte den nya filen förrän läkaren gått igenom den.
- Knappen "Begär rättelse" på provsvaret, med de fem orsakerna.
- Reservvägen med ny order ligger kvar för ordrar som är raderade hos er.

Kontakt: svara på det mejl som det här dokumentet kom med.
