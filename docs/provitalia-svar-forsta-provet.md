# Svar från Galenius Health AB på Provitalias provinstruktion (version 2, 2026-11-24)

Gäller första provet mot Provitalias testmiljö. Inga hemligheter står i detta dokument.

## 1. Bekräftelser och det ni bad om (B1 till B14)

| Nr | Ert behov | Vårt svar |
|---|---|---|
| B1 | Testnyckel | Skapas av oss när ni bekräftat tidsfönstret (avsnitt 3). Skild från den framtida produktionsnyckeln. Ingen utgångstid: den gäller tills vi spärrar den, och vi spärrar den efter provet. Lämnas över enligt avsnitt 4. Låst till 77.42.30.117. |
| B2 | Basadress | Bekräftat: `https://minablodprover.se/wp-json/mbp/v1`. Ingen annan adress för test. |
| B3 | Paketnyckel | `obesitas` (paketet heter "Obesitasprover - PV"). `obesitas-bas` i vår API-beskrivning var bara ett exempel. Ställ in `obesitas`. |
| B4 | Våra sändande IP-adresser | Webhooks skickas från **93.191.156.41** (IPv4, mätt från servern). Ingen IPv6. Adressen är webbhotellets (Simply.com), så vi kan inte garantera att den är fast om hotellet flyttar oss. Låt därför signaturen avgöra och använd adressen bara som extra kontroll. Vi meddelar om den ändras, men kan inte lova förvarning. |
| B5 | Endpoint-adresser | Bekräftat: inga andra adresser än basadressen. Inga separata adresser för PDF eller kvittens. |
| B6 | Kontakt vid incident | Borair Hattab, info@minablodprover.se, tel +46 73 948 93 38. Nåbar tider avtalas tillsammans med tidsfönstret. |
| B7 | Testmarkering | Se svar 3 nedan. |
| B8 | Testfil | Testfilen är en vanlig PDF utan lösenord och under 5 MiB, ingen riktig patientfil. Den innehåller inte testpersonens namn och personnummer. Vi meddelar filens storlek och SHA-256 när vi laddat upp den (T6). |
| B9 | Mottagaradress registrerad | Vi registrerar adressen i avsnitt 6.1 (och bara den) när ni bekräftat tidsfönstret. Vi skickar ingenting före ert besked att mottagaren är tänd. Vi bekräftar skriftligt utan att skriva hemligheten. |
| B10 | Tidsfönster och person | Borair hanterar testordern för hand. Tidsfönstret avtalar Borair direkt med er utvecklare. |
| B11 | Bekräftelse på radering | Skickas skriftligt med klockslag efter T9. |
| B12 | Svar på avsnitt 13 | Se avsnitt 2 nedan. |
| B13 | Webhook-hemlighet | Egen hemlighet för testmiljön, skild från produktionshemligheten. Lämnas över enligt avsnitt 4. |
| B14 | Signaturuppgifter | Metoden stämmer med ert avsnitt 6.1: `X-MBP-Signature: sha256=` följt av hex (gemener) av HMAC-SHA256 med webhook-hemligheten som nyckel över `<X-MBP-Timestamp>.<rå kropp>`. Rubriker vi skickar: `X-MBP-Signature`, `X-MBP-Timestamp`, `X-MBP-Event`, `X-MBP-Event-Id`. Vår egen test av testvektorn i API-dokumentet gav samma värde med fyra olika implementationer, bland dem vår sändare. Vi kör om den med den riktiga sändaren före provet och rapporterar värdet. Se även svar 1 nedan. |

## 2. Svar på era frågor (avsnitt 13)

**1. Webhook.**
(a) Ja, signaturmetoden är exakt den ni beskriver, och testvektorn ger samma värde.
(b) Ja. Varje försök får en ny `X-MBP-Timestamp` (tiden då anropet skickas) och samma `event_id`.
(c) Ja. Vår servers klocka visade samma sekund som en annan tidssynkroniserad dator när vi jämförde den 2026-11-26.
(d) Varje 2xx inom 8 sekunder räknas som levererat. Allt annat (annan statuskod, timeout, anslutningsfel) ger omförsök efter 1 minut, 5 minuter, 30 minuter, 2 timmar, 12 timmar och 24 timmar, alltså sju försök totalt. Därefter markeras händelsen som misslyckad hos oss, och vi kan skicka om den för hand med samma `event_id`. Be oss i så fall om det.
(e) Det sker normalt inte att `referral_sent` kommer efter `result_ready` för samma order, och ordningen spelar ingen roll för er. Ja, vi kan skicka en ping på begäran (knappen "Testa webhook" i vår portal).

**2. Testnyckel och fakturering.** Testnyckeln är skild från produktionsnyckeln. Testordern faktureras inte: vi raderar den efter provet och tar inte med den i något fakturaunderlag.

**3. Testmarkering.** Ja. `partner_order_id` som börjar på `PV-STG-` tillsammans med testpersonens personnummer räcker. Vi behandlar varje annan order med er nyckel under provet som ett fel och rör den inte.

**4. Paketnyckel.** `obesitas`. Se B3.

**5. Remiss.** Remittent är den personal hos Galenius som arbetar i vår portal och skickar remissen. Remissen skickas digitalt i Giddir och i LabPortalen och går på patientens personnummer. Personalen markerar först i vår portal att remissen skickats i Giddir och i LabPortalen, och trycker sedan på "Remisser skickade". Det är först då `referral_sent` skickas till er. Vi kontaktar aldrig patienten. För testordern utfärdas ingen verklig remiss och inget skickas till något laboratorium. Testpersonens personnummer finns inte hos någon verklig person.
Vi föreslår att Provitalias meddelande till patienten, när ni ser `referral_sent`, säger: att remissen skickats digitalt, att patienten får välja fritt vilken provtagare hen vill gå till, att hen ska ta med legitimation och komma fastande (den texten finns redan i vårt fält `patient_instruction`).

**Karta över provtagare.** Patienten behöver kunna hitta en provtagare. Vi gör en egen sida åt era patienter, "Mina Blodprover i samarbete med Provitalia", med kartan över provtagare, adresser och öppettider samt de instruktioner patienten behöver (legitimation, fastande, drop-in eller tidsbokning). Länka dit från Mitt Provitalia och från mejlet: `https://minablodprover.se/provitalia/`. Adressen är fast, och sidan är publicerad före provfönstret. Länken innehåller ingen patientuppgift. Sidan hänvisar patienten till Provitalia via Mitt Provitalia för alla frågor, och ni kontaktar oss vid behov. Sidhuvudet visar ert ordmärke "provitalia" först, sedan "i samarbete med" och Mina Blodprovers logotyp. Ordmärket visas som i er sajts sidhuvud (text i fetstilt Georgia). Hör av er om ni vill att vi ändrar det, eller skicka en SVG-fil om ni hellre vill att vi använder den. Sidan är dold för sökmotorer, har ingen annonsspårning och visar ingen patientuppgift.

**6. PDF.** Under 5 MiB, utan lösenord. Patientens namn och personnummer står alltid i PDF:en. Testfilen i provet är en vanlig PDF utan testpersonens uppgifter, så läkaren kan inte kontrollera namnet i just den.

**7. Rättade svar.** Före er kvittens kan vi ersätta filen under samma order (ny `result.sha256`). Efter kvittens går det inte att byta filen: ett försök ger 409. Vid en rättelse efter kvittens kontaktar Borair er (info@minablodprover.se, tel +46 73 948 93 38) med det ursprungliga `partner_order_id`. Ni lägger då en ny order för patienten (nytt `partner_order_id`), och vi laddar upp den rättade PDF:en på den nya ordern. En kvitterad fil kan inte bytas. Den nya ordern debiteras inte, och vi anger det som referens i vårt fakturaunderlag.

**8. Radering.** Vi raderar patientuppgifter och PDF för hand efter kvittensen. `result_available_until` i kvittenssvaret är tidigast, inte garanterad tidpunkt. Vi raderar normalt inom 10 dagar efter kvittensen. Efter radering svarar `GET /partner/orders/{id}` fortfarande 200 (utan `result`), även efter 10 dygn, och `GET .../result` svarar 410 `result_purged`. Vi raderar aldrig något före kvittensen.

**9. Retry-After.** Ja. Ett 429-svar har rubriken `Retry-After` med hela sekunder: 1 till 60 vid för många anrop per minut (resten av kalenderminuten), och upp till 900 vid för många felaktiga nycklar från samma adress.

**10. Läs efter skriv.** Ja. Ordern går att läsa direkt efter 201. PDF:en går att hämta direkt när `result` visas, och kvittensen går att ta emot direkt efter hämtningen.

**11. Skydd framför API:t.** Nej. Vi har inget botskydd, ingen cache och ingen omdirigering framför `/partner/`. Vi har kontrollerat att ett anrop utan nyckel ger JSON 401 utan `Location` och utan `Content-Encoding` när `Accept-Encoding: identity` skickas. Webbhotellets egna skydd kan vi inte garantera utöver den kontrollen.

**12. Nyckelns livslängd.** Ingen utgångstid. Vi kan ha flera nycklar samtidigt och byta utan avbrott. Vi spärrar testnyckeln efter provet och skapar en ny för produktion. Webhook-hemligheten byts på avtalad tid.

**13. Order lagd av misstag.** Kontakta Borair på e-postadressen i B6. Vi svarar inom provets tidsfönster.

**14. Driftfönster.** Inga kända avbrott eller underhåll under det avtalade tidsfönstret. Borair hanterar testordern för hand under fönstret.

## 3. Förslag på genomförande

1. Borair och er utvecklare avtalar tidsfönstret, och ni lämnar testpersonens uppgifter.
2. Vi skapar testnyckeln och webhook-hemligheten och låser nyckeln till 77.42.30.117.
3. Vi lämnar över dem enligt avsnitt 4. Ni lägger dem själva på testservern.
4. Ni tänder mottagaren och säger till. Vi trycker då på "Testa webhook" (T2).
5. Ni lägger testbeställningen (T3). Vi följer T4 till T9 i er plan. Vi raderar testordern efteråt och bekräftar skriftligt.

## 4. Hur hemligheterna lämnas över

Vi godkänner ert förslag i avsnitt 10.2: en engångslänk som ni hämtar själva och som försvinner efter första läsning eller efter kort tid. Vi använder Bitwarden Send. API-nyckeln och webhook-hemligheten skickas som två separata länkar, med en tillåten visning och kort giltighetstid, och aldrig i samma meddelande som det här dokumentet eller i klartext i mejl. Ni behöver inget konto för att öppna länkarna. Länken lägger vi i ett eget meddelande till den person ni anger. Bekräfta gärna mottagandet utan att upprepa hemligheten. Föredrar ni en annan kanal säger ni till.
