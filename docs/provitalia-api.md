# Provitalia × Mina Blodprover – API (version 1)

Det här dokumentet beskriver hur Provitalias system skickar provbeställningar till Mina Blodprover (Galenius Health AB) och hämtar provsvar. Det är skrivet för att kunna läsas av både utvecklare och kodassistenter: alla anrop, fält, felkoder och händelser står med exakta format, och kodexemplen är testade.

**Basadress:** `https://minablodprover.se/wp-json/mbp/v1`
**Format:** JSON (UTF-8) över HTTPS. Provsvaret är en PDF.
**Tider:** ISO 8601, t.ex. `2026-11-06T09:12:10+01:00` eller `2026-11-06T08:12:10+00:00`.

---

## 1. Översikt

Provitalia betalar inte vid beställning. Vi fakturerar Provitalia i efterhand per paket. Vi kontaktar aldrig patienten: all kommunikation med patienten går via Provitalia.

```
Provitalia                                   Mina Blodprover
    │  1. POST /partner/orders  ───────────────▶│  order skapas (status: received)
    │                                           │  vi skickar remissen manuellt
    │◀──────────── webhook: referral_sent ──────│  (status: referral_sent)
    │  2. Provitalia talar om för patienten att │
    │     gå och lämna prov                     │
    │                                           │  provet analyseras, vi laddar upp svaret
    │◀──────────── webhook: result_ready ───────│  (status: result_ready)
    │  3. GET /partner/orders/{id}/result  ────▶│  PDF skickas
    │  4. POST /partner/orders/{id}/result/ack ▶│  (status: completed)
    │                                           │  vi raderar patientuppgifter och PDF
```

Ni behöver bara implementera tre saker:

1. **Skicka beställningar** (`POST /partner/orders`) och hämta paketlistan (`GET /partner/packages`).
2. **Ta emot webhooks** (`referral_sent`, `result_ready`, och om rättelse är påslagen `result_corrected` och `correction_declined`) och verifiera signaturen (avsnitt 5).
3. **Hämta provsvaret och kvittera** (`GET .../result`, `POST .../result/ack`).

Webhooks är en *notis*. De innehåller inga personuppgifter och inget provsvar. Hämta alltid aktuell status med `GET /partner/orders/{id}`. Vi rekommenderar att ni dessutom pollar ordrar som inte är `completed` var 15:e minut som reservlösning om en webhook skulle utebli.

## 2. Grunder

### Autentisering

Varje anrop under `/partner/` kräver en API-nyckel. Skicka den på något av två sätt:

```
Authorization: Bearer mbpk_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
X-Api-Key: mbpk_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

- Anropen görs från er server, aldrig från patientens webbläsare. Nyckeln börjar med `mbpk_`. Vi sparar bara en hash av den, så den visas bara en gång när vi skapar den. Förvara den som en hemlighet (miljövariabel eller hemlighetshantering, aldrig i frontend-kod eller i versionshantering).
- Nyckeln kan vara låst till era server-IP-adresser (enstaka adresser och IPv4-intervall som `203.0.113.0/24`). Ge oss de utgående adresser ni anropar från. Anrop från andra adresser får 403.
- Vi kan när som helst spärra en nyckel och skapa en ny. Berätta om ni misstänker att nyckeln läckt.

### Gränser

| Gräns | Värde | Svar vid överträdelse |
|---|---|---|
| Anrop per nyckel och minut | 120 | `429 rate_limited` |
| Felaktiga nycklar per IP-adress och 15 min | 10 | `429 rate_limited` |

### Felformat

Alla fel har HTTP-statuskod och en JSON-kropp:

```json
{
  "code": "validation_failed",
  "message": "Ogiltiga fält.",
  "data": {
    "status": 422,
    "errors": { "patient.personnummer": "Ogiltigt personnummer. Formatet är ÅÅÅÅMMDD-XXXX." }
  }
}
```

`code` är stabil och avsedd för kod. `message` är på svenska och avsedd för människor. `data.errors` finns bara vid `validation_failed` och `unknown_package`.

| HTTP | `code` | Betydelse |
|---|---|---|
| 401 | `invalid_api_key` | Nyckeln saknas, är fel eller spärrad |
| 403 | `ip_not_allowed` | Anropet kommer från en IP-adress som inte är tillåten för nyckeln |
| 404 | `order_not_found` | Ordern finns inte (eller fel `partner_order_id`) |
| 404 | `result_not_ready` | Provsvaret är inte uppladdat än |
| 409 | `partner_order_id_conflict` | `partner_order_id` finns redan för ett annat paket |
| 409 | `not_fetched` | Ni försökte kvittera innan ni hämtat provsvaret |
| 403 | `corrections_disabled` | Rättelse på samma order är inte påslagen (3.6) |
| 409 | `not_correctable` | Ordern har inget kvitterat provsvar att rätta (3.6) |
| 409 | `correction_open` | En begäran om rättelse är redan öppen (3.6) |
| 410 | `result_purged` | Provsvaret är raderat från vår server |
| 422 | `validation_failed` | Ogiltiga fält, se `data.errors` |
| 422 | `unknown_package` | Okänd paketnyckel |
| 422 | `sha256_mismatch` | Kontrollsumman vid kvittens stämmer inte |
| 429 | `rate_limited` | För många anrop |
| 500 | `enc_failed`, `order_failed`, `result_unreadable` | Fel hos oss. Försök igen, annars kontakta oss |
| 503 | `busy` | Ett samtidigt anrop med samma `partner_order_id` pågår. Försök igen strax |

Försök igen vid 429, 500 och 503 (med växande väntetid). Ett `429` har rubriken `Retry-After` med antal hela sekunder att vänta (1 till 60 vid för många anrop per minut, upp till 900 vid för många felaktiga nycklar). Vänta så länge innan nästa anrop. Försök **inte** igen oförändrat vid 4xx i övrigt, felet ligger i anropet.

## 3. Endpoints

### 3.1 `GET /partner/packages`

Listar de paket ni kan beställa. Hämta listan vid start och cacha den en kort stund, den ändras sällan.

```bash
curl -s https://minablodprover.se/wp-json/mbp/v1/partner/packages \
  -H "Authorization: Bearer $MBP_API_KEY"
```

```json
{
  "packages": [
    {
      "package": "obesitas-bas",
      "name": "Obesitaspaket Bas",
      "patient_instruction": "(exempeltext) Du ska vara fastande 8–12 timmar före provtagningen.",
      "tests": [
        { "code": "HBA1C", "name": "HbA1c", "material": "EDTA-blod", "category": "Diabetes" }
      ]
    }
  ]
}
```

| Fält | Betydelse |
|---|---|
| `package` | Paketnyckel. Används som `package` i beställningen. 2–40 tecken: gemener, siffror, `-` och `_`, börjar med gemen eller siffra |
| `name` | Paketets namn |
| `patient_instruction` | Text som ska visas för patienten inför provtagningen (fasta, legitimation m.m.). Visa den ordagrant, vi ansvarar för innehållet |
| `tests` | De analyser paketet innehåller |

### 3.2 `POST /partner/orders`

Skapar en beställning. Anropet är **idempotent** på `partner_order_id`: skickar ni samma anrop igen (t.ex. efter en timeout) skapas ingen ny order.

```bash
curl -s -X POST https://minablodprover.se/wp-json/mbp/v1/partner/orders \
  -H "Authorization: Bearer $MBP_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "partner_order_id": "PV-2026-000123",
    "package": "obesitas-bas",
    "patient": {
      "first_name": "Anna",
      "last_name": "Andersson",
      "personnummer": "19900101-1239",
      "email": "anna@example.com",
      "phone": "+46701234567",
      "height_cm": 171,
      "weight_kg": 90.3
    }
  }'
```

| Fält | Krav |
|---|---|
| `partner_order_id` | Ert eget unika order-id. 1–64 tecken: `A–Z a–z 0–9 . _ : -` |
| `package` | En paketnyckel från `GET /partner/packages` |
| `patient.first_name`, `patient.last_name` | Obligatoriska, högst 60 tecken var |
| `patient.personnummer` | Obligatoriskt. Svenskt person- eller samordningsnummer. Skicka helst 12 siffror: `ÅÅÅÅMMDD-XXXX` eller `ÅÅÅÅMMDDXXXX`. Kontrollsiffra (Luhn) och datum kontrolleras. Samordningsnummer (dag + 60) godtas. 10 siffror godtas men århundradet gissas, så skicka alltid 12 |
| `patient.email` | Obligatorisk, giltig e-postadress |
| `patient.phone` | Obligatoriskt. 7–15 siffror, valfritt inledande `+`. Mellanslag och bindestreck tas bort |
| `patient.height_cm`, `patient.weight_kg` | Längd i cm (50–250, heltal) och vikt i kg (10–400, högst en decimal: `90.3`; `"90,3"` som text godtas också). **Skicka alltid båda för paket som innehåller eGFR (viktpaketet): labbet kräver dem för att beräkna eGFR.** Tekniskt valfria hos oss, så en order utan dem avvisas inte, men då måste vi fylla i måtten för hand i labbets system. Ogiltigt värde ger `422` med `patient.height_cm` respektive `patient.weight_kg` i `errors`. Lagras krypterat och raderas tillsammans med övriga patientuppgifter |

**Svar `201 Created`** (ny order):

```json
{
  "duplicate": false,
  "partner_order_id": "PV-2026-000123",
  "order_number": "3801",
  "package": "obesitas-bas",
  "status": "received",
  "created_at": "2026-11-06T09:12:10+00:00"
}
```

**Svar `200 OK`** (samma `partner_order_id` och paket fanns redan): samma form med `"duplicate": true` och aktuell `status`. Patientuppgifterna i det andra anropet ignoreras, de uppdaterar inte den befintliga ordern.

**Svar `409 partner_order_id_conflict`** om `partner_order_id` redan används för ett annat paket.

**Svar `409 order_cancelled`** om `partner_order_id` tillhör en order som vi avbrutit och raderat (avsnitt 4). Använd ett nytt `partner_order_id`.

`order_number` är vårt ordernummer. Använd det när ni kontaktar oss om en order.

Ordrar går inte att ändra eller avbryta via API:et. Kontakta oss. Vi avbryter ordrar i vår portal, och ni ser det som status `cancelled` (avsnitt 4).

### 3.3 `GET /partner/orders/{partner_order_id}`

Aktuell status för en order.

```bash
curl -s https://minablodprover.se/wp-json/mbp/v1/partner/orders/PV-2026-000123 \
  -H "Authorization: Bearer $MBP_API_KEY"
```

```json
{
  "partner_order_id": "PV-2026-000123",
  "order_number": "3801",
  "package": "obesitas-bas",
  "status": "result_ready",
  "created_at": "2026-11-06T09:12:10+00:00",
  "result": {
    "uploaded_at": "2026-11-12T10:00:00+00:00",
    "size": 384608,
    "sha256": "94bc531dbce933508dab8e7b17b3ff7fbadcfcc29864daeb47954263133740cd"
  }
}
```

`result` finns när provsvaret är uppladdat och inte raderat. `sha256` är kontrollsumman av PDF-filen (hex, gemener). `result.version` är filens version (1 för första filen, 2 efter en rättelse, och så vidare) och `result.corrected_at` är när den senaste versionen laddades upp (`null` för version 1). Har ni begärt rättelse (avsnitt 3.6) finns även `correction` med `request_id`, `reason`, `requested_at` och `state` (`open`, `corrected` eller `declined`).

### 3.4 `GET /partner/orders/{partner_order_id}/result`

Hämtar provsvaret som PDF.

```bash
curl -s -D headers.txt -o provsvar.pdf \
  https://minablodprover.se/wp-json/mbp/v1/partner/orders/PV-2026-000123/result \
  -H "Authorization: Bearer $MBP_API_KEY"
```

Svaret är `200` med `Content-Type: application/pdf`, `Content-Disposition: attachment; filename="provsvar-PV-2026-000123.pdf"` och headrarna `X-MBP-Result-Sha256` (samma kontrollsumma som i `result.sha256`) och `X-MBP-Result-Version` (samma som `result.version`). Filen kan hämtas flera gånger. Ni får alltid den senaste versionen.

| HTTP | `code` | Betydelse |
|---|---|---|
| 404 | `result_not_ready` | Provsvaret är inte uppladdat än |
| 410 | `result_purged` | Provsvaret är raderat från vår server |

Beräkna SHA-256 på de mottagna byten och jämför med `X-MBP-Result-Sha256` innan ni sparar filen.

### 3.5 `POST /partner/orders/{partner_order_id}/result/ack`

Kvittera att ni har hämtat och sparat provsvaret. **Först efter kvittensen kan vi radera patientuppgifter och PDF**, så kvittera först när filen är säkert lagrad hos er. Ni måste ha hämtat filen (3.4) minst en gång innan ni kan kvittera.

```bash
curl -s -X POST https://minablodprover.se/wp-json/mbp/v1/partner/orders/PV-2026-000123/result/ack \
  -H "Authorization: Bearer $MBP_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{ "sha256": "94bc531dbce933508dab8e7b17b3ff7fbadcfcc29864daeb47954263133740cd" }'
```

`sha256` är valfri men rekommenderas: stämmer den inte med filen hos oss får ni `422 sha256_mismatch` och ska hämta filen igen.

```json
{
  "partner_order_id": "PV-2026-000123",
  "status": "completed",
  "acked_at": "2026-11-12T11:30:00+00:00",
  "result_version": 1,
  "result_available_until": "2026-11-22T11:30:00+00:00"
}
```

Kvittensen är idempotent: ett andra anrop ger samma svar. `409 not_fetched` om ni inte hämtat filen. Kvittensen gäller den version ni hämtat. Laddar vi upp en rättad fil (avsnitt 3.6) nollställs hämtning och kvittens, och ni hämtar och kvitterar den nya versionen. Efter kvittens kan filen raderas hos oss (planerat tidigast vid `result_available_until`), så spara den hos er först.

### 3.6 Rättelse av ett provsvar: `POST /partner/orders/{partner_order_id}/correction-request`

Om ett provsvar du redan kvitterat är fel kan ni begära rättelse **på samma order**. Det kräver inga personuppgifter och ingen ny order. Funktionen är avstängd hos oss tills vi har kommit överens om att den slås på. Innan dess ger anropet `403 corrections_disabled`.

```bash
curl -s -X POST https://minablodprover.se/wp-json/mbp/v1/partner/orders/PV-2026-000123/correction-request \
  -H "Authorization: Bearer $MBP_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{ "request_id": "corr-0001", "reason": "wrong_file" }'
```

| Fält | Typ | Betydelse |
|---|---|---|
| `request_id` | sträng, 1 till 64 tecken ur `A-Z a-z 0-9 . _ : -` | Ert id för begäran. Samma id igen ger samma svar och skapar ingen ny begäran |
| `reason` | `wrong_file`, `wrong_patient`, `unreadable`, `incomplete` eller `other` | Orsak. Ingen fritext, så att inga personuppgifter eller medicinska uppgifter hamnar i fältet |

Svaret är orderobjektet (som i 3.3) med `correction`:

```json
{
  "partner_order_id": "PV-2026-000123",
  "status": "completed",
  "correction": { "request_id": "corr-0001", "reason": "wrong_file", "requested_at": "2026-11-20T08:00:00+00:00", "state": "open" }
}
```

| HTTP | `code` | Betydelse |
|---|---|---|
| 201 | | Begäran är skapad |
| 200 | | Samma `request_id` har redan tagits emot (ingen ny begäran) |
| 403 | `corrections_disabled` | Funktionen är inte påslagen |
| 404 | `order_not_found` | Okänd order |
| 409 | `not_correctable` | Ordern har inget kvitterat provsvar |
| 409 | `correction_open` | En annan begäran är redan öppen på ordern |
| 409 | `result_purged` | Patientuppgifterna är raderade hos oss. Lägg en ny order för rättelsen |
| 422 | `validation_failed` | Ogiltigt `request_id` eller `reason` (se `data.errors`) |

**Vad som händer hos oss.** Begäran syns för vår personal på ordern, med orsaken, och de får ett mejl. Personalen gör ett av två:

- **Rättar:** laddar upp en ny PDF på samma order. Den nya filen blir en ny version (`result.version` ökar), den gamla filen raderas från vår server (bara version, tid och kontrollsumma sparas), ordern går tillbaka från `completed` till `result_ready` och vi skickar `result_corrected`. `correction.state` blir `corrected`. Ni hämtar filen, kontrollerar `sha256` och kvitterar på nytt (3.4 och 3.5).
- **Avslår:** filen var rätt. `correction.state` blir `declined`, ordern står kvar som `completed` och vi skickar `correction_declined`.

Vår personal kan också rätta på eget initiativ utan en begäran från er. Då skickas `result_corrected` på samma sätt. Före er kvittens ger ett filbyte ett nytt `result_ready` (som i dag).

**Radering.** Vi raderar inte patientuppgifter eller PDF medan en begäran är öppen. Raderingen räknas från den senaste kvittensen. En begäran går att göra så länge patientuppgifterna finns kvar, tidigast till `result_available_until` i den senaste kvittensen. Efter radering gäller en ny order.

**Orsaken `wrong_patient`.** Om ett provsvar har skickats för fel patient behandlar vi det som en avvikelse. Spärra den felaktiga filen hos er (Provitalias beslut 2026-12-03, i stället för att radera den) och bekräfta det skriftligt till oss med klockslag.

## 4. Statusar

`status` i svaren från `GET /partner/orders/{id}`:

| `status` | Betydelse | Vad ni gör |
|---|---|---|
| `received` | Beställningen är mottagen | Vänta på `referral_sent` |
| `referral_sent` | Remissen är skickad, patienten kan lämna prov | Be patienten gå och lämna prov (avsnitt 6) |
| `result_ready` | Provsvaret är uppladdat | Hämta PDF:en och kvittera |
| `completed` | Ni har kvitterat | Inget mer. Efter en rättelse (3.6) går ordern tillbaka till `result_ready` tills ni kvitterat den nya versionen |
| `cancelled` | Ordern är avbruten hos oss (makulerad) | Markera ordern som avbruten hos er. Provsvar kommer inte. Fakturering sker inte |

### Avbruten order

Vi kan avbryta en order, till exempel vid dubblett eller felaktig order. Det syns bara som att `status` blir `cancelled` när ni frågar om ordern (`GET /partner/orders/{id}`). Vi skickar ingen webhook. Ni ser det när ni frågar om öppna ordrar, vilket ni redan gör regelbundet, och behöver bara hantera statusen. Avbrutna ordrar faktureras inte.

- Ett avbrott kan ångras hos oss så länge ordern inte raderats. Ordern får då sin förra status tillbaka (till exempel `received`). Fråga därför om ordern igen i stället för att räkna med att `cancelled` är slutgiltigt.
- Vi kan radera en avbruten order helt hos oss (patientuppgifter, personnummer och fil). `GET /partner/orders/{id}` ger då fortfarande `200` med `status: cancelled`, `deleted: true`, `package`, `created_at` och `cancelled_at`. Inga personuppgifter eller `result` finns med. Övriga anrop på ordern (`/result`, `/result/ack`, `/correction-request`) ger `404 order_not_found`.
- Samma `partner_order_id` kan inte användas på nytt efter en radering: `POST /partner/orders` ger `409 order_cancelled`. Använd ett nytt `partner_order_id` för en ny order.
- Har ni tagit emot en remiss för en avbruten order behöver ni inte göra något. Vi drar tillbaka remissen i våra system.

## 5. Webhooks

Vi anropar en adress hos er när något händer. Adressen och en delad hemlighet (`whsec_…`) lägger vi in i vår portal. Skicka oss er adress, den måste börja med `https://` och vara nåbar från internet. Hemligheten visas för oss bara en gång när den skapas. Vi ger er den på ett säkert sätt, inte i samma meddelande som dokumentet.

### Händelser

| `event` | När | Innehåller `partner_order_id` |
|---|---|---|
| `referral_sent` | Remissen har skickats, patienten kan lämna prov | ja |
| `result_ready` | Provsvaret är uppladdat och kan hämtas | ja |
| `result_corrected` | En ny version av provsvaret har laddats upp efter er kvittens (3.6). Hämta och kvittera på nytt | ja |
| `correction_declined` | Vi har avslagit er begäran om rättelse (filen var rätt) | ja |
| `ping` | Vi har tryckt på "testa" i portalen | nej |

### Anropet

```
POST <er adress>
Content-Type: application/json
User-Agent: MinaBlodprover-Webhook/1
X-MBP-Event: referral_sent
X-MBP-Event-Id: evt_0123456789abcdef
X-MBP-Timestamp: 1793956330
X-MBP-Signature: sha256=3f1c…

{"event":"referral_sent","event_id":"evt_0123456789abcdef","occurred_at":"2026-11-06T09:24:53+00:00","partner_order_id":"PV-2026-000123"}
```

Kroppen innehåller aldrig personuppgifter eller provsvar.

### Verifiera signaturen (obligatoriskt)

Signaturen är en HMAC-SHA256 med hemligheten som nyckel över strängen `"<X-MBP-Timestamp>.<rå kropp>"`, hexkodad och med prefixet `sha256=`.

Gör så här i exakt denna ordning:

1. Läs den **råa** kroppen (de oförändrade byten, inte omserialiserad JSON).
2. Kontrollera att `X-MBP-Timestamp` ligger högst 5 minuter från er klocka (skydd mot återspelning).
3. Räkna ut `sha256=` + hex(HMAC-SHA256(hemlighet, timestamp + "." + kropp)).
4. Jämför med `X-MBP-Signature` med en konstanttidsjämförelse. Avvisa med `401` vid avvikelse.

**Node.js / TypeScript (Express):**

```js
import crypto from 'node:crypto'
import express from 'express'

const SECRET = process.env.MBP_WEBHOOK_SECRET          // whsec_…
const app = express()

// Viktigt: ta emot RÅ kropp, inte parsad JSON, för att signaturen ska gå att verifiera.
app.post('/webhooks/mina-blodprover', express.raw({ type: 'application/json' }), (req, res) => {
  const ts = req.header('X-MBP-Timestamp') ?? ''
  const sig = req.header('X-MBP-Signature') ?? ''
  const body = req.body                                   // Buffer

  if (!/^\d+$/.test(ts) || Math.abs(Date.now() / 1000 - Number(ts)) > 300) return res.sendStatus(401)
  const expected = 'sha256=' + crypto.createHmac('sha256', SECRET).update(`${ts}.`).update(body).digest('hex')
  const a = Buffer.from(expected), b = Buffer.from(sig)
  if (a.length !== b.length || !crypto.timingSafeEqual(a, b)) return res.sendStatus(401)

  const event = JSON.parse(body.toString('utf8'))
  // Avduplicera på event.event_id, hantera event.event, svara snabbt.
  res.sendStatus(200)
})
```

**Python (Flask):**

```python
import hashlib, hmac, os, time
from flask import Flask, request, abort

SECRET = os.environ["MBP_WEBHOOK_SECRET"].encode()   # whsec_…
app = Flask(__name__)

@app.post("/webhooks/mina-blodprover")
def webhook():
    ts = request.headers.get("X-MBP-Timestamp", "")
    sig = request.headers.get("X-MBP-Signature", "")
    body = request.get_data()                         # rå kropp (bytes)
    if not ts.isdigit() or abs(time.time() - int(ts)) > 300:
        abort(401)
    expected = "sha256=" + hmac.new(SECRET, ts.encode() + b"." + body, hashlib.sha256).hexdigest()
    if not hmac.compare_digest(expected, sig):
        abort(401)
    event = request.get_json(force=True)
    # Avduplicera på event["event_id"], hantera event["event"], svara snabbt.
    return "", 200
```

**PHP:**

```php
$secret = getenv('MBP_WEBHOOK_SECRET');                       // whsec_…
$body   = file_get_contents('php://input');                   // rå kropp
$ts     = $_SERVER['HTTP_X_MBP_TIMESTAMP'] ?? '';
$sig    = $_SERVER['HTTP_X_MBP_SIGNATURE'] ?? '';
if (!ctype_digit($ts) || abs(time() - (int) $ts) > 300) { http_response_code(401); exit; }
$expected = 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, $secret);
if (!hash_equals($expected, $sig)) { http_response_code(401); exit; }
$event = json_decode($body, true);
// Avduplicera på $event['event_id'], hantera $event['event'], svara snabbt.
http_response_code(200);
```

**Testvektor** för att kontrollera er implementation: hemlighet `whsec_testsecret`, timestamp `1793956330`, kropp
`{"event":"ping","event_id":"evt_0123456789abcdef","occurred_at":"2026-11-06T09:24:53+00:00"}`
ger signaturen `sha256=58f3bf03a587f395dbf87905a39ce1d1e73831c27507f8f05320ddbaf68e506f`. (Samma värde ger HMAC-implementationerna i Node.js, Python och PHP ovan, och vår egen sändare.)

### Svar och omförsök

- Svara `2xx` inom 8 sekunder. Gör det tungt arbetet efteråt (köa det), svara först.
- Vi följer inga omdirigeringar.
- Annat svar än 2xx, timeout eller anslutningsfel räknas som misslyckat. Vi försöker då igen efter 1 min, 5 min, 30 min, 2 h, 12 h och 24 h (7 försök totalt). Därefter ger vi upp och vi kan skicka om manuellt.
- Alla försök för samma händelse har samma `event_id`. Leveransen är *minst en gång*, så **avduplicera på `event_id`**.
- Händelser kan komma i annan ordning än de inträffade. Lita på `GET /partner/orders/{id}` för det aktuella läget.

## 6. Patientflödet

Vi kontaktar aldrig patienten. Ni ansvarar för all kommunikation:

1. Visa `patient_instruction` för patienten när beställningen är gjord (fasta m.m.).
2. När webhooken `referral_sent` kommer (eller `status` är `referral_sent`) kan patienten gå och lämna prov. Skicka inte patienten före dess: vi skickar remissen manuellt och meddelar er när det är gjort.
3. **Legitimation krävs alltid** vid provtagningen. Tala om för patienten att ta med giltig legitimation.
4. Vissa provtagningsställen tar emot utan tidsbokning (drop-in), andra kräver tidsbokning. Det framgår för varje ställe i kartan nedan, så hänvisa patienten dit för att hitta ett ställe och se om bokning behövs.
5. Patientens provsvar får ni som PDF (avsnitt 3.4). Vi tolkar eller kommenterar inte svaret till patienten.

## 7. Karta över provtagningsställen

Mina Blodprover använder kartan Provio med de anslutna provtagningsställena. Så här bäddas den in:

```html
<div id="provio-map" data-collection="galenius" data-hide-filters="true"></div>
<script src="https://provio.nu/embed.js"></script>
```

- Kartan innehåller Google Maps och ska laddas först när besökaren har godkänt cookies för marknadsföring (kräver en samtyckeslösning på er sida).
- På mobil sätter `embed.js` iframens höjd till 600 px, vilket blir för lite när ett ställe fälls ut. Sätt `#provio-map iframe { height: 960px !important; }` för skärmar under 768 px.
- Kartan fungerar på er domän utan särskild registrering. Provio får, för sin statistik, veta vilken sida (adress och sökväg) kartan visas på.

## 8. Personuppgifter och radering

- Personnumret, längden och vikten lagras krypterat hos oss. Vi skickar aldrig personuppgifter i webhooks.
- Patientuppgifterna (namn, e-post, telefon, personnummer, längd och vikt) raderas hos oss efter att ni kvitterat provsvaret. Raderingen görs normalt manuellt av oss, så den sker inte i samma ögonblick som kvittensen. Därefter finns bara ordernummer, `partner_order_id`, paket och belopp kvar (för fakturering). `GET /partner/orders/{id}` fungerar fortfarande.
- Provsvarets PDF raderas hos oss efter kvittens. Hämta och spara den hos er först. Efter radering ger `GET .../result` svaret `410 result_purged`.
- Vi raderar aldrig något innan ni kvitterat.

## 9. Kom igång

1. Vi skapar en API-nyckel och lägger in er webhook-adress och hemlighet. Ni får nyckel och hemlighet på ett säkert sätt.
2. Ge oss de IP-adresser ni anropar från (valfritt men rekommenderas).
3. Anropa `GET /partner/packages` och kontrollera att anropet och nyckeln fungerar.
4. Vi trycker på "testa webhook" i portalen. Ni ska då få en `ping` med giltig signatur. Svara `200`.
5. Lägg en testbeställning med ett provpaket och ett personnummer vi kommit överens om. Vi går tillsammans igenom hela kedjan: `received`, `referral_sent`, `result_ready`, hämtning, kvittens. Det finns ingen separat testmiljö, så vi markerar testordrar och raderar dem efteråt.
6. Driftsätt.

## 10. Sammanfattning av endpoints

| Metod och sökväg | Syfte | Lyckat svar |
|---|---|---|
| `GET /partner/packages` | Lista paket | 200 |
| `POST /partner/orders` | Skapa beställning (idempotent) | 201 ny, 200 dublett |
| `GET /partner/orders/{partner_order_id}` | Status | 200 |
| `GET /partner/orders/{partner_order_id}/result` | Hämta provsvar (PDF) | 200 |
| `POST /partner/orders/{partner_order_id}/result/ack` | Kvittera hämtat provsvar | 200 |
| `POST /partner/orders/{partner_order_id}/correction-request` | Begär rättelse av kvitterat provsvar (3.6) | 201 ny, 200 dublett |

Frågor om integrationen: galeniushealth@outlook.com

Maskinläsbar beskrivning: `provitalia-api.openapi.yaml` (OpenAPI 3.1) följer med dokumentet.

*Version 1, 2026-11-06.*
