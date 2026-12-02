# Svar från Galenius Health AB på förslaget "Rättelse av provsvar på samma order" (2026-12-02)

Svar på Provitalias dokument "Rättelse av provsvar på samma order: förslag från Provitalia AB till Galenius Health AB (2026-12-02)". Hänvisningar som R2, del A och del B pekar på det dokumentet. Inga hemligheter står i detta dokument.

## 1. Sammanfattning

- Vi godkänner förslaget, både del A och del B, och har byggt det så som det står, med de justeringar som listas i avsnitt 2.
- Funktionen ligger bakom en brytare hos oss som är **avstängd** tills ni har skrivit att er mottagare tar emot `result_corrected` och `correction_declined`. Medan den är avstängd fungerar allt som förut (ett filbyte efter kvittens ger 409, en begäran ger 403 `corrections_disabled`). Vi skickar alltså inga nya händelser till er innan ni sagt till.
- Reservvägen med en ny order gäller oförändrat för ordrar där patientuppgifterna är raderade hos oss.
- Uppdaterad API-beskrivning (`provitalia-api.md`, avsnitt 3.6, och `provitalia-api.openapi.yaml`) följer med. Det är den som gäller om den skiljer sig från detta dokument.

## 2. Det som skiljer sig från ert förslag

| Punkt | Ert förslag | Så blev det hos oss | Varför |
|---|---|---|---|
| Fel `sha256` vid kvittens (R9) | 409 | **422 `sha256_mismatch`** (som i dag) | Det är redan så vårt API svarar och ger inget nytt fel att hantera. 409 används för fel ordning (`not_fetched`). Behandla 409 och 422 på samma sätt: hämta filen igen |
| `409 not_correctable` | Både "inget kvitterat provsvar" och "begäran redan öppen" | **Två koder:** `not_correctable` (inget kvitterat provsvar) och `correction_open` (en begäran är redan öppen) | Ni ska kunna skilja dem åt utan att tolka texten |
| `409 result_purged` | "Ordern är raderad hos er" | Gäller när **patientuppgifterna** är raderade. Är bara PDF:en raderad men patienten finns kvar tar vi emot begäran och rättar | Utan patienten kan vi inte hitta det rättade provsvaret. Med patienten kan vi det |
| Funktionen avstängd | | `403 corrections_disabled` | Brytaren ovan |
| Versionsräkning | `result.version` från 1 | Samma, men versionen ökar vid **varje** filbyte, även ett byte före er kvittens | Ni får alltid veta att filen ändrats |
| Före er kvittens | Punkt 7 gäller | Ett filbyte före kvittens ger ett nytt **`result_ready`** (som i dag), inte `result_corrected`. `result_corrected` skickas bara när en kvitterad order får en ny version | Före kvittens har ni inte accepterat någon fil än |
| Händelse när ni begär rättelse | Ej angivet | Vi skickar **ingen** händelse när ni själva begär. Svaret på anropet är bekräftelsen | Ni skickade begäran, ni vet redan om den |
| Nya fält | `result.version`, `result.corrected_at`, `correction` | Samma, och dessutom `result_version` i kvittenssvaret samt headern `X-MBP-Result-Version` på `GET …/result` | Så ni ser versionen utan att läsa ordern |

Allt annat är som ni skrev: fälten `request_id` och `reason` med de fem orsakerna, 201 och 200, `correction.state` (`open`, `corrected`, `declined`), händelserna `result_corrected` och `correction_declined` med samma kropp, signatur och omförsök som övriga händelser, och 409 `result_purged` för raderad order.

## 3. Svar på era frågor (avsnitt 7)

**1. Går del A och B att bygga så som de står?** Ja, med justeringarna i avsnitt 2.

**2. Behåller ni äldre filversioner?** Nej. Vi behåller bara den senaste filen. När en ny version laddas upp raderas den gamla från vår server. Vi sparar bara metadata om äldre versioner (versionsnummer, uppladdningstid, kontrollsumma och när ni kvitterade). Det är ett avsiktligt val: om en fil har skickats för fel patient ska den inte ligga kvar hos oss.

**3. Kan raderingen räknas från den senaste kvittensen och vänta medan en begäran är öppen?** Ja, båda delarna. Vi raderar varken patientuppgifter eller PDF medan en begäran är öppen, och inte heller efter en ny version förrän ni kvitterat den. Raderingen räknas från den senaste kvittensen. En begäran går alltså att göra så länge patientuppgifterna finns kvar, tidigast till `result_available_until` i den senaste kvittensen (10 dagar efter kvittensen). Vi raderar för hand, så fönstret kan vara längre, men räkna inte med det.

**4. Hur fungerar ett filbyte före er kvittens i dag?** Efter ett filbyte räknas filen som ohämtad. En kvittens utan ny hämtning ger `409 not_fetched`. En kvittens med `sha256` för den gamla filen ger `422 sha256_mismatch`. Ni hämtar om (`GET …/result`) och kvitterar med den nya kontrollsumman. Varje filbyte före kvittens skickar dessutom ett nytt `result_ready`.

**5. Behöver er personal mer än orsaken?** Nej, orsaken räcker för att komma igång. Skicka ingen fritext i anropet. Vid orsaken `other` eller om något är oklart kontaktar vår personal er på e-post eller telefon och hänvisar till `partner_order_id` och `request_id`. Kontakt: info@minablodprover.se, +46 73 948 93 38.

**6. Finns det en gräns för antal versioner?** Nej, ingen gräns för er. Vi sparar metadata för de senaste 50 versionerna per order.

## 4. Fel patient (`wrong_patient`)

Om orsaken är `wrong_patient` kan det betyda att en annan patients provsvar har skickats till er. Vi behandlar det som en avvikelse. Vår personal får en tydlig varning på ordern. Vi ber er **radera den felaktiga filen hos er och bekräfta det skriftligt** till oss med klockslag. Ni behöver inte vänta på vår rättade fil för att radera.

## 5. Så slår vi på funktionen och provar den

1. Vi driftsätter ändringen hos oss. Brytaren är **av**. Inget ändras för er.
2. Ni bygger er del och skriver till oss när er mottagare tar emot `result_corrected` och `correction_declined`.
3. Vi slår på brytaren och skriver att vi gjort det.
4. Vi provar tillsammans på testmiljön med en order som börjar på `PV-STG-` och testpersonen från första provet. Er tabell R1 till R9 gäller. Vi förtydligar bara vem som gör vad:

| Nr | Vad | Vem | Väntat resultat |
|---|---|---|---|
| R1 | Order fram till kvittens, som i första provet | Er och vi | Ordern är `completed` |
| R2 | Ny fil laddas upp på samma order | **Vi** (vår personal, med bekräftelse att det är en rättelse) | `result_ready`, `result.version` 2, ni får `result_corrected` |
| R3 | Hämta och kvittera | **Ni** | `completed`, samma kontrollsumma som i `result.sha256` |
| R4 | Begäran med orsaken `wrong_file` | **Ni** | 201, `correction.state` är `open`. Vi ser begäran i portalen och får ett mejl |
| R5 | Samma `request_id` en gång till | **Ni** | 200, ingen ny begäran |
| R6 | Rättelse av begäran | **Vi** laddar upp en ny fil | Version 3, `correction.state` är `corrected`, ni får `result_corrected` |
| R7 | Ny begäran som vi avslår | **Ni** begär, **vi** avslår | Ni får `correction_declined`, `correction.state` är `declined`, ordern är `completed` |
| R8 | Begäran på en order där patientuppgifterna är raderade | **Ni** | 409 `result_purged` |
| R9 | Kvittens med `sha256` som inte hör till senaste versionen | **Ni** | **422** `sha256_mismatch` |

Vi tillägger två kontroller: en begäran medan en annan är öppen ska ge `409 correction_open`, och ett försök att begära rättelse på en order utan kvitterat provsvar ska ge `409 not_correctable`.

## 6. Det här behöver vi från er

1. Besked om att justeringarna i avsnitt 2 är ok, särskilt 422 för fel kontrollsumma och att versionen ökar vid varje filbyte.
2. Besked när er mottagare tar emot `result_corrected` och `correction_declined`. Vi slår inte på funktionen före det.
3. Ett förslag på tid för prov R1 till R9.

Kontakt: Borair Hattab, info@minablodprover.se, +46 73 948 93 38.
