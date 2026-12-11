# Telefonkö via 46elks: kartläggning och plan (2026-12-11)

Status: **fas 0 klar, fas 1 + 2 byggda (2026-12-11), ej deployade**. Inget är ändrat live eller hos 46elks. Se avsnitt 15.
Underlag: ägarens ursprungliga specifikation (ChatGPT) + senare förtydligande, som går före där de skiljer sig.

## 1. Kort svar

Det går att bygga med det vi redan har (46elks, WordPress, portalen). Ingen extern växeltjänst behövs.
Tre saker måste provas med riktiga testsamtal innan resten byggs, se avsnitt 4.

## 2. Vad som redan finns

| Del | Var | Återanvänds till |
|---|---|---|
| 46elks-inloggning (krypterad), API-anrop | `includes/telephony.php` | allt |
| Direkt vidarekoppling: numrets `voice_start` = `{"connect": mobil}`, av = avvisa | `mbp_tel_voice_start_json()` | läge 1, oförändrat |
| Uppringning: ringer personalens mobil, kopplar kunden, kunden ser tjänstenumret | `mbp_tel_route_call()` | återuppringning |
| Utgående SMS (avsändare `NiptOnline`), inkommande SMS, hemlig token på webhooks | `telephony.php` | SMS till ägaren, webhook-skydd |
| Telefoni-flik | `TelefoniScreen.tsx` | reglage och kölista |

Det finns ingen röst-webhook idag. 46elks får bara en fast JSON, så vidarekopplingen fungerar även om vår server ligger nere.

## 3. Verifierat i 46elks dokumentation

- Inkommande samtal skickar en POST till `voice_start`-webhooken med `callid`, `from`, `to`. Vi svarar med nästa steg.
- `ivr` spelar upp ljud och tar emot knapptryck (`timeout` 1–30 s, `repeat` förval 3), sedan anropas `next`.
- `connect` kopplar samtalet och anropar sedan `next` med `success`, `failed` eller `busy`. Alltså kan kunden gå tillbaka till kön.
- `whenhangup` anropar oss när samtalet avslutas, så vi vet när kunden lagt på.
- Svarar vår webhook inte med 2xx försöker 46elks igen.
- Webhooks kommer från 176.10.154.199, 85.24.146.132, 185.39.146.243 och 2001:9b0:2:902::199.
- Det finns ingen dokumenterad funktion för att flytta ett pågående samtal utifrån, och talsyntes är experimentell. Meddelandena måste vara inspelade filer (MP3, WAV eller OGG).

Källor: [receive-call](https://46elks.com/docs/receive-call), [voice-ivr](https://46elks.com/docs/voice-ivr), [voice-connect](https://46elks.com/docs/voice-connect), [voice-play](https://46elks.com/docs/voice-play), [call-actions](https://46elks.com/docs/call-actions), [ip-addresses](https://46elks.com/docs/ip-addresses), [pricing](https://46elks.com/pricing/se-sek).

## 4. Måste provas först (testnummer)

1. **Knapp 1 under väntetonerna.** Fångar `ivr` siffran mitt i uppspelningen?
2. **Fördröjningen när du trycker "Koppla till mig".** Servern får styra först när aktuellt klipp är slut. Förslag: väntedelen delas i klipp om cirka 5 s. Hörs skarvarna?
3. **Mobilsvar.** Svarar din mobilsvarare räknar 46elks det som besvarat. Parametern `timeout` på `connect` finns i ett exempel i dokumentationen men inte i formatbeskrivningen. Funkar den inte får mobilsvaret stängas av.

Dessutom: **hur många samtidiga samtal numret klarar.** 46elks säljer "extra samtalskanaler" (30 kr/mån) men jag har inte hittat hur många som ingår. Fråga supporten eller kolla i deras kontrollpanel. Utan tillräckligt med kanaler blir det ingen kö.

Proven görs på ett **separat testnummer** (30 kr/mån), så att dagens nummer inte rörs.

## 5. Flöden

### Växling
- **Direkt:** portalen skriver samma fasta JSON till numret som idag.
- **Kö:** portalen pekar `voice_start` på vår webhook.

Ett byte påverkar bara nya samtal. Pågående samtal och väntande återuppringningar ligger kvar.

Med schema påslaget pekar numret alltid på webhooken, och servern avgör läget för varje samtal. Då behövs inget cron-jobb, men även direktläget blir beroende av att servern är uppe.

### Samtal i köläge
1. Webhook: skapa köpost, skicka SMS med länk till ägaren.
2. `ivr`: "Du har plats N i vår telefonkö. Tryck 1 för att bli uppringd."
3. Väntetoner i korta `ivr`-klipp (cirka 20 s totalt), sedan meddelandet igen.
4. Mellan varje klipp kontrollerar servern:
   - ägaren har tryckt "Koppla till mig": `connect` (misslyckas det går kunden tillbaka till steg 2)
   - kunden har tryckt 1: bekräftelse, lägg på, återuppringningskö, nytt SMS
   - maxväntetiden nådd: erbjud återuppringning (30 min)
5. `whenhangup`: ta bort posten om kunden inte begärt återuppringning.

Statusbyten görs atomärt i databasen, så att "Koppla" och knapp 1 samtidigt inte krockar.

Samma nummer får bara en aktiv köplats. SMS till ägaren begränsas per timme, så att upprepade samtal inte ger en SMS-storm.

Köplatsen är den verkliga positionen. Inspelningar för plats 1–5 plus "flera före dig".

## 6. Teknik

- Ny fil `includes/phone-queue.php`. `telephony.php` ändras så lite som möjligt.
- Tabell `mbp_portal_phone_queue`: `callid`, verksamhet, nummer (krypterat), status, tider, hash av länkens token. **Raden raderas** när ärendet är avslutat. Städjobb tar bort rader som blivit hängande.
- Återuppringningen får **inte** gå via `mbp_tel_route_call()` rakt av, eftersom den loggar numret i `mbp_portal_telephony_log`.
- Publika rutter (token + IP-lista): `/phone-queue/voice`, `/phone-queue/step`, `/phone-queue/hangup`.
- Inloggade rutter: läge och inställningar (ägare), kölista, koppla, ring upp, markera hanterad.
- Länksidan: lång slumpad token, giltig några timmar, kräver ingen inloggning. Knapparna gör POST (förhandsvisning av länken får aldrig utlösa något). Den som har länken kan bara se numret och få **ägarens** mobil uppringd.
- Inga medicinska uppgifter, ingen inspelning, inget namn eller orderkoppling.
- IP-listan körs först i loggläge, så att vi ser att webbhotellet visar rätt avsändaradress.

## 7. Kostnad (Sverige, exkl. moms)

| Post | Pris |
|---|---|
| Inkommande samtal som väntar i kön | 0 kr |
| Koppla till mobil / ringa upp | 57 öre per påbörjad minut |
| SMS | 52 öre per del |
| Testnummer | 30 kr/mån |
| Extra samtalskanal, om det behövs | 30 kr/mån |

Vid återuppringning är det två ben (till dig och till kunden), så räkna med dubbel minutkostnad.

## 8. Faser

0. **Prov** på testnummer (avsnitt 4). Går något inte justeras planen här.
1. Kö, knapp 1, SMS, länksida, koppla till mobil, återuppringning.
2. Reglaget Direkt/Kö och kölistan i Telefoni-fliken. Deploy med numret kvar på Direkt.
3. Öppettider (SMS till ägaren går direkt även när det är stängt).
4. Senare vid behov: fler verksamheter (egna nummer, texter, tider).

Deploy som vanligt via `tools/ship.sh` med backup och rollback. Nödläge: sätt numret till fast vidarekoppling i 46elks kontrollpanel.

## 9. Avsteg från ursprungsspecen

- Två lägen i stället för fyra. "Tillgängligt", "Återuppringning" och "Stängt" utgår som egna lägen.
- Ingen historik över genomförda eller missade samtal hos oss (ägarens beslut). 46elks har loggarna och SMS:et har numret.
- Administrationen läggs i portalens Telefoni-flik, inte i WordPress admin eller ett separat plugin ("Galenius Connect"). Koden hålls i egen fil så att den kan brytas ut senare.
- Bekräftelse-SMS till kunden finns kvar som av/på-val.

## 10. Ägarens beslut (2026-12-11)

- SMS till ägaren går **alltid direkt**, även utanför öppettider.
- Röstfilerna tas fram av ägaren i ElevenLabs (MP3).
- Maxväntetid: **30 minuter** (inställbar).

Väntan kostar oss inget: 46elks prislista anger 0 öre per påbörjad minut för inkommande samtal till IVR. Det som kostar är SMS och att koppla till mobil (57 öre/min). Den som ringer betalar sin egen operatör.

30 minuter i klipp om 5 s blir några hundra steg per samtal. Ta med i fas 0 att 46elks inte har något tak för antal steg eller samtalslängd.

## 11. Texter att spela in (ersatt av avsnitt 15)

Ursprungsförslaget (plats 1–5) gäller inte längre. Aktuell lista med filnamn finns i avsnitt 15. Ägaren justerar texterna själv vid inspelning.

## 12. Öppna punkter

1. Utanför öppettider: förslaget är texten "stangt" ovan (inte bekräftat).
2. Dolt nummer: får vänta i kön men kan inte bli uppringd (förslag).
3. Utländska nummer: återuppringning bara till svenska, som idag (förslag).
4. Antal samtidiga samtal hos 46elks.

## 13. Resultat fas 0, del 1 (2026-12-11, utan människa)

Körd på dagens nummer (inte offentligt) med en tillfällig provrutt (`includes/telephony-probe.php`, avstängd som standard, `tools/telefonko-prov.sh`). Göta vaccins nummer användes som avsändare för maskinsamtal; dess egna inställningar rördes inte. Provläget stängdes av efteråt och numrets voice_start bekräftades återställt hos 46elks (`{"connect": <ägarens mobil>}`).

| Prov | Resultat |
|---|---|
| A. 46elks ringer från ett nummer på kontot till vårt | Fungerar. Webhooken får `callid`, `from`, `to`, `direction=incoming`, `result=newincoming`. |
| B. Takt | Klipp på 5 s ger ett nytt steg var **7,4 s**. Vår server svarar på 5 ms. Per klipp tillkommer alltså cirka 2,4 s som 46elks äter: 1 s är `timeout` (kan inte sättas under 1) och resten är hämtning/start. Hörbar tystnad mellan klipp bedöms av människa. |
| C. Koppla till nummer som svarar | Ej körbart utan människa: maskinringaren är själv Göta-numret, och en koppling till samma nummer ger `busy`. |
| D. Misslyckad koppling | `busy` kommer tillbaka på cirka 0,5 s och `next` kan skicka samtalet tillbaka till klippen. |
| "Koppla" under pågående klipp | Servern styr först när klippet är slut: **4,7 s** fördröjning i ett 5 s-klipp. Kortare klipp ger kortare fördröjning, men fler steg. |
| E. Långt samtal | 39 steg på 5 minuter, jämn takt, ingen försämring. Inget tak märkt. (Ett första försök med `repeat: 50` på maskinsidan avbröts efter 16 s, troligen ogiltigt värde. Det var maskinsidan, inte kön.) |
| Samtidiga samtal | **Tre samtal i väntan samtidigt** fungerade utan fel. Fler än så är inte provat. Frågan till 46elks support kvarstår. |
| F. Knapp 1 via maskinsignal | **Ej avgjort.** Siffran skickades som `sound/dtmf/…` från maskinsidan (både under klipp och efter klipp) och fångades aldrig (`noinput`). Kan bero på att 46elks inte skickar vidare maskintoner mellan egna samtal. Måste provas med riktig telefon. |

Tekniska iakttagelser: servern dödar ibland ett `wp eval-file`-kommando (och alltid vid flera parallella), så styrskriptet provar om det som är säkert att upprepa. Webhooken ska alltid svara 200 med giltig JSON (46elks försöker annars igen i minst 6 timmar).

### Kvar att prova tillsammans (människa med riktig telefon)
1. Knapp 1 under ett klipp (`ivr`) och efter klippet.
2. Knapp 1 i `play`-läge (`skippable`): ett svar före klippets slut betyder tryck. Då försvinner den tysta väntesekunden. Provrutten har läget (`cfg play 10`).
3. Hur skarvarna mellan klippen låter (5/10/20 s).
4. Koppla till mobil: svar, och mobilsvar (timeout 8 s respektive längre).
5. Dolt nummer och fördröjning vid "Koppla till mig".

## 14. Resultat fas 0, del 2 (2026-12-11, med människa och riktig telefon)

Körd på dagens nummer, som inte är offentligt. Provläget stängdes av efteråt och numrets voice_start bekräftades återställt hos 46elks.

| Prov | Resultat |
|---|---|
| Knapp 1 under ett klipp, `ivr` | **Fångas.** `result=1`, klippet avbryts direkt. |
| Knapp i tystnaden mellan två klipp | **Fångas inte.** 46elks sparar inget tryck som sker mellan två klipp. Gäller både `ivr` och `play`. |
| `play` med `skippable` | Ett tryck ger `result=failed`, `why=skipped` (ingen siffra, bara "någon tryckte"). Tryck under klipp fångades varje gång. Paus mellan klipp cirka **1,2 s** (mot 2,2 s med `ivr`). |
| Hörbarhet | Pausen mellan 3 s-klipp med ett pip i starten störde inte. Vid längre inspelningar kommer pausen bara en gång per meddelande. |
| Koppla till mobil, svar | `success`, fördröjning från begäran till koppling **2,5 s** i ett 3 s-klipp (resten av klippet måste spelas klart). |
| Avvisat samtal på mobilen | `busy` efter cirka 6,5 s. Kön ska behandla det som att ingen tog samtalet. |
| `timeout` på connect | **Fungerar**: 8 s gav `failed` efter 8 s, 20 s gav `failed` efter 20 s, och samtalet gick direkt tillbaka till klippen. |
| Mobilsvar | Med 40 s tidsgräns svarade mobilsvararen och samtalet räknades som **besvarat** (inget `next` kom). Med 20 s kom `failed` först, så mobilsvaret svarar senare än 20 s. |
| Dolt nummer | Inte provat. |

### Beslut för bygget
- **Väntan = `play` med `skippable`.** Kortare paus, och valfri knapp räknas som "ring upp mig" (en felaktig knapp ger i värsta fall en onödig återuppringning). Vill vi kräva just siffran 1 byts till `ivr`, till priset av längre paus och att trycket måste ske medan ett klipp spelas.
- **Inspelningarna ska vara långa** (10–20 s) och uppmaningen "tryck 1" ska sägas tidigt i meddelandet, eftersom tryck mellan två klipp går förlorade. Den som missar trycker bara igen.
- **Koppla till mobil med `timeout` 20 s** (inställbart, kortare än mobilsvarets 20+ s). `failed` och `busy` betyder: tillbaka till kön med samma plats. `success` betyder att samtalet tagits.
- **"Koppla till mig" kan dröja upp till ett klipp.** Servern får styra först när aktuellt klipp är slut: med klipp på 10 s alltså upp till cirka 10 s. Dagens takt: fördröjning = resten av klippet + cirka 1 s.
- Samtal i väntan samtidigt: tre fungerade. Gränsen är fortfarande okänd, och frågan till 46elks support står kvar.

### Tekniskt om provrutten
Provrutten (`includes/telephony-probe.php`, `tools/telefonko-prov.sh`) är kvar på servern, **avstängd** (provläge AV). Den ska tas bort när riktiga kön är byggd. Servern dödar ofta `wp eval-file`-kommandon; styrskriptet provar om det som går och maskinsamtal + koppling görs i ett enda kommando.


## 15. Byggt (fas 1 + 2, 2026-12-11) – ej deployat

Beslut efter fas 0 (ägarens):
- **Syftet är att så många som möjligt väljer uppringning** (ägaren jobbar heltid med annat och har ingen som hjälper till i telefon). Kön ska ge intrycket att ni sitter i telefon med en annan kund.
- **Numret som sägs är inte den verkliga platsen.** Första kunden hör "nummer 7", plats 2–3 hör "nummer 9", plats 4 eller fler "många före dig" (`MBP_PQ_BUCKETS` i `phone-queue.php`). Ingen hör "nummer 1". Internt (kölistan, SMS) är platsen sann.
- Texter justerar ägaren själv vid inspelning.

Byggt:
- `includes/phone-queue.php` (egen fil), tabell `mbp_portal_phone_queue` (skapas vid första anropet; raden raderas när ärendet är klart, städning var 10:e minut). Numret krypterat, länkens token som hash + krypterad kopia.
- Webhooks `/phone-queue/voice` och `/step` (token i adressen, 46elks IP-adresser räknas bara i `mbp_pq_ipstat`, inget spärras). Alltid 200 med JSON. Fel eller läge Direkt = samma vidarekoppling som förut (`mbp_tel_direct_voice_json`).
- Väntan: `play` + `skippable` (valfri knapp = ring upp mig). Knapp: kunden behåller sin plats i uppringningslistan, SMS till ägaren med numret och länk. Ringer kunden igen får hen bara bekräftelsen (ingen dubblett).
- Dolt eller utländskt nummer: får vänta, men knapptryck ger klippet `ej-uppringning` och tillbaka till kön.
- "Koppla till mig" (länksidan eller portalen): vid nästa klippslut `connect` med `timeout` 20 s. Avvisat/ej svar = tillbaka på samma plats. Kopplingen går före ett samtidigt knapptryck.
- Maxväntetid 30 min (inställbar): klippet `maxtid`, tryck = uppringning, annars läggs samtalet på.
- Skydd: SMS-spärr 8 "någon väntar"-SMS/timme (inställbar), snabb-slinga-spärr, 20 uppringningar/timme, "ring upp" inte oftare än var 30:e sekund per kund. Uppringning loggas inte i `mbp_portal_telephony_log`.
- Länksida `?mbpq=<token>` på minablodprover.se: GET visar bara status (förhandsvisning av länken kan inte utlösa något), knapparna är POST. Sidan uppdaterar sig själv var 8:e sekund medan kunden väntar.
- Portalen: kökort i Telefoni-fliken (läge Direkt/Kö, kölista med Koppla/Ring upp/Klar, max väntetid, mobil för kön, varning om röstfiler saknas).
- `whenhangup` används inte (ej verifierat i dokumentationen): en kund räknas som borta när inget steg kommit på 120 s.
- Provrutten (fas 0) är borttagen ur koden; deploy-skriptet tar bort filen på servern (finns i backupen).

Röstfiler: lägg `assets/phone-queue/<namn>.mp3` (namn och regler i README där): forsta-7, forsta-9, forsta-flera, igen-7, igen-9, igen-flera, bekraftelse, maxtid, ej-uppringning. Saknas en fil spelas ett tillfälligt pip (antal pip visar vilket klipp). Nya filer deployas som vanligt via ship.

Deploy: `tools/ship.sh tools/deploy-telefonko-ko.sh`. Kön är AV efteråt (läge Direkt). Slå på i portalen under Telefoni > Telefonkö. Nödläge: välj Direkt i portalen, eller sätt numrets vidarekoppling i 46elks kontrollpanel.

Att prova med ägaren efter deploy (i den här ordningen): 1) slå på Kö, ring numret, hör pip och få SMS; 2) "Koppla till mig" från länken; 3) tryck en knapp, få SMS med numret, "Ring upp"; 4) växla tillbaka till Direkt.
