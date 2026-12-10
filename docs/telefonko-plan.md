# Telefonkö via 46elks: kartläggning och plan (2026-12-11)

Status: **kartlagt, inget byggt**. Inget är ändrat live eller hos 46elks.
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
   - maxväntetiden nådd: erbjud återuppringning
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
3. Öppettider.
4. Senare vid behov: fler verksamheter (egna nummer, texter, tider).

Deploy som vanligt via `tools/ship.sh` med backup och rollback. Nödläge: sätt numret till fast vidarekoppling i 46elks kontrollpanel.

## 9. Avsteg från ursprungsspecen

- Två lägen i stället för fyra. "Tillgängligt", "Återuppringning" och "Stängt" utgår som egna lägen.
- Ingen historik över genomförda eller missade samtal hos oss (ägarens beslut). 46elks har loggarna och SMS:et har numret.
- Administrationen läggs i portalens Telefoni-flik, inte i WordPress admin eller ett separat plugin ("Galenius Connect"). Koden hålls i egen fil så att den kan brytas ut senare.
- Bekräftelse-SMS till kunden finns kvar som av/på-val.

## 10. Frågor till ägaren

1. **Utanför öppettider:** meddelande om öppettider + "tryck 1 så ringer vi" (förslag), eller något annat? Ska du få SMS direkt då, eller först när vi öppnar (förslag: när vi öppnar)?
2. **Röstmeddelanden:** spelar du in själv, eller ska vi ta fram en syntetisk röst?
3. **Maxväntetid:** förslag 10 minuter.
4. **Dolt nummer:** får vänta i kön men kan inte bli uppringd (förslag).
5. **Utländska nummer:** återuppringning bara till svenska, som idag (förslag).
