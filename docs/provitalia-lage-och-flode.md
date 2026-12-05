# Läget inför första provet: hela vägen för en order (Galenius Health AB till Provitalia AB, 2026-12-02)

Svar på ert besked "Besked från Provitalia AB till Galenius Health AB inför första provet (2026-11-30)". Dokumentet beskriver hela vägen för en order, vad som är klart hos oss och vad som återstår. Inga hemligheter står i dokumentet.

## 1. Sammanfattning

- Vi har läst ert besked och jämfört det med vår kod. Allt i era avsnitt 2, 7 och 8 stämmer med hur vårt system fungerar. Vi ändrar inget i API:t.
- Tre saker är öppna, och de står i avsnitt 5: tidsfönstret, testpersonens personnummer och rättelseordrar.
- Nyckel och webhook-hemlighet skapar vi först när tidsfönstret är bekräftat. De lämnas över enligt det vi skrev i avsnitt 4 i vårt förra svar (Bitwarden Send, två separata länkar, en visning vardera).

## 2. Hela vägen för en order

| Steg | Vem | Vad händer | Status i API:t |
|---|---|---|---|
| 1 | Provitalia | Ni lägger beställningen med `POST /partner/orders`: patientuppgifter, paketet `obesitas` och ert `partner_order_id`. Ni får 201. Ordern går att läsa direkt. | `received` |
| 2 | Galenius | Ordern tas emot hos oss. Patienten får inga mejl eller SMS från oss, de är avstängda för era ordrar. | `received` |
| 3 | Galenius | Vår personal skickar remissen digitalt i Giddir och i LabPortalen. Remissen går på patientens personnummer. | `received` |
| 4 | Galenius | När remissen är skickad i båda trycker personalen på "Remisser skickade". | `referral_sent` |
| 5 | Galenius (automatiskt) | Webhooken `referral_sent` skickas till er. Svarar ni inte 2xx inom 8 sekunder gör vi omförsök efter 1 minut, 5 minuter, 30 minuter, 2 timmar, 12 timmar och 24 timmar. | |
| 6 | Provitalia | Ni meddelar patienten att remissen är skickad. Vi kontaktar aldrig patienten. Ni kan länka till `https://minablodprover.se/provitalia/`, där patienten hittar provtagare. Texten i `patient_instruction` säger att patienten ska ta med legitimation och komma fastande. | |
| 7 | Patienten | Väljer själv provtagare och lämnar provet. | |
| 8 | Galenius | När svaret kommit i Giddir laddar vår personal upp PDF:en på ordern. Filen är en vanlig PDF utan lösenord, under 5 MiB. | `result_ready` |
| 9 | Galenius (automatiskt) | Webhooken `result_ready` skickas till er, med samma omförsök som i steg 5. | |
| 10 | Provitalia | Ni hämtar ordern och filen, kontrollerar `result.sha256` och kvitterar med `POST …/result/ack`. Kvittensen går att skicka direkt efter hämtningen. | `completed` |
| 11 | Provitalia | Er läkare går igenom svaret och patienten får besked hos er. | |
| 12 | Galenius | Vi raderar patientuppgifter och PDF för hand efter kvittensen, normalt inom 10 dagar, och aldrig före. Därefter svarar `GET /partner/orders/{id}` fortfarande 200 men utan `result`, och `GET …/result` svarar 410 `result_purged`. | |
| 13 | Galenius | Vi tar fram fakturaunderlag per månad. | |

Ni frågar dessutom själva var 15:e minut om öppna ordrar. En webhook som inte kommer fram gör därför inget.

Om vi får fel nyckel eller fel avsändaradress från er får ni 401 eller 403. Ni har skrivit att er klient då pausar i 60 minuter, så säg till oss direkt om första anropet får ett sådant svar.

## 3. Rättelse av ett kvitterat provsvar

Så här gör vi, i samma ordning som ni beskrev i avsnitt 4 i ert besked:

1. En kvitterad fil byts inte. Ett försök ger 409.
2. Borair kontaktar er och anger det ursprungliga `partner_order_id`.
3. Ni lägger en ny order för patienten, med nytt `partner_order_id` och samma paket.
4. Vi laddar upp den rättade PDF:en på den nya ordern. Ingen ny remiss skickas och patienten kontaktas inte.
5. Ordern debiteras inte. Vi anger det som referens i vårt fakturaunderlag.

**Svar på er fråga i avsnitt 4:** när funktionen är byggd hos oss går en rättelseorder direkt till `result_ready`, utan `referral_sent`. Funktionen ingår inte i första provet och byggs efter det. Tills dess går en rättelseorder genom samma steg som en vanlig order, och ni får då ett `referral_sent` som ni kan bortse från på rättelseordrar. Båda ordningarna fungerar enligt er, så ni behöver inte ändra något.

## 4. Provet

Provet följer vägen i avsnitt 2 med en order som börjar på `PV-STG-`. Ordningen och stegen T1 till T10 är de som står i avsnitt 7 i ert besked:

1. Vi lämnar nyckel och webhook-hemlighet, och ni lägger in dem på testservern.
2. Ni kör `GET /partner/packages` (T1).
3. Ni säger till när mottagaren är tänd, och vi trycker på "Testa webhook" (T2).
4. Ni lägger testordern (T3), och vi meddelar ordernumret (T4).
5. Vi markerar remissen som skickad (T5) och laddar upp testfilen (T6). Vi meddelar filens storlek och SHA-256.
6. Ni hämtar filen och kvitterar (T7), och vi kontrollerar att kontrollsumman stämmer (T8).
7. Vi raderar testordern och bekräftar skriftligt med klockslag (T9), och vi spärrar testnyckeln efter provet.
8. Vi byter checklistor (T10).

Före provet kör vi testvektorn för webhook-signaturen med vår riktiga sändare och skickar värdet till er.

## 5. Läget

**Klart hos oss**
- Webhooks, PDF-hämtning, kvittens, radering och fakturaunderlag finns och är testade.
- Rubriken `Retry-After` på 429-svar är i drift.
- Vi har kört hela kedjan internt med en egen testorder. Den är raderad.
- Kartsidan `https://minablodprover.se/provitalia/` är publicerad. Ordmärket från er (`provitalia-ordmarke.png`) är inlagt och publiceras före provfönstret.
- Mottagaradressen i avsnitt 2 i ert besked registrerar vi när tidsfönstret är bekräftat, och vi skickar ingenting dit före ert besked att mottagaren är tänd.

**Öppet**

| Fråga | Läget |
|---|---|
| Tidsfönster | Vi återkommer med två förslag på tid, ungefär en timme. Därefter avtalar Borair med er utvecklare. |
| Testpersonens personnummer 19800719-9295 | Numret är formellt giltigt och vårt API accepterar det. Vi har inte kunnat bekräfta att det finns bland Skatteverkets testpersonnummer. Skicka gärna en länk eller en referens till listan det hör till, så bekräftar vi därefter. Ingen remiss skickas för testordern. |
| Rättelseordrar | Byggs efter första provet. Se avsnitt 3. |
| Nyckel och webhook-hemlighet | Skapas av oss när tiden är bekräftad. Se avsnitt 1. |

**Vad vi behöver från er**
1. Källan till testpersonnumret.
2. Att ni tar emot tidsförslagen och bekräftar en tid.
3. Besked när mottagaren är tänd, efter att ni lagt in nyckel och hemlighet.

Kontakt: Borair Hattab, info@minablodprover.se, +46 73 948 93 38.
