# Lokal staging (niptonline-temat och pluginet)

Införd 2026-12-20. Ägarens önskan: **allt ska kunna stageas innan deploy.** Den här miljön täcker niptonline.se:s frontend (och kommande .no/.dk). Den täcker **inte** minablodprover.se, personalportalen eller `mbp-portal-api` (se "Luckor").

## Förutsättningar (en gång)
- PHP 8.5, samma som servern: `brew install php@8.5` (skriptet använder `/opt/homebrew/opt/php@8.5/bin/php`, annan sökväg via `STAGE_PHP`).
- Node (finns redan).
- `tools/stage-local.sh setup` laddar ner WordPress (med kontrollsumma) och SQLite-pluginet till `~/.cache/mbp-stage`.

## Användning
```
tools/stage-local.sh start se     # bygger första gången, sedan startar http://localhost:8767
tools/stage-local.sh check se     # alla sidor: HTTP-status, PHP-varningar, anrop mot låtsas-backenden
tools/stage-local.sh stop
tools/stage-local.sh reset se     # radera den lokala kopian (byggs om)
```
Temat och pluginet är länkade från arbetsytan, så du ser exakt det du ska deploya. Ändra filen, ladda om sidan.
Lokal admin-inloggning finns i `.stage/<marknad>/admin-login.txt` (ignorerad av git).

## Säkerhet
- WordPress får bara anropa localhost (`WP_HTTP_BLOCK_EXTERNAL`). Backenden är `tools/stage/mock-backend.js`, som aldrig skickar något vidare. Inga ordrar skapas, inga mejl skickas, cron och uppdateringar är av.
- **Webbläsaren** är inte spärrad: Stripe.js, Provio-kartan och Umami-skriptet laddas från sina riktiga adresser. Umami räknar bara domänen niptonline.se och räknar alltså inte localhost.
- Alltid port 8767. Stoppa servern när du är klar.

## Luckor (byggda senare om det behövs)
- **Patientsidan** `/nipt-process/`: sidan laddas, men låtsas-backenden svarar inte på patientanropen än. Testdata måste skrivas.
- **Betalningssteget** i kassan: kräver Stripes hemliga testnyckel för att skapa en riktig test-PaymentIntent. Den finns inte i repot. Kassan kan provas fram till betalningen.
- **Cookiebannern (Complianz)** är inte installerad lokalt, så kartan laddas direkt utan samtycke. På live väntar den på samtycke.
- **Sidor som bara finns i live-databasen** (cookie-policy, innehåll på vissa sidor) är tomma eller saknas.
- **Provio-synken** körs inte; kliniklistorna kommer från reservlistan i temat.
- **MBP-pluginet och personalportalen** har ingen lokal staging. De kräver WooCommerce och mer testdata.

## .no och .dk
Lägg temakopiorna i `wordpress-theme/niptonline-no` och `wordpress-theme/niptonline-dk`. Kör sedan `start no` / `start dk`. I stagingen länkas de alltid in som `themes/niptonline`, eftersom pluginet och temat har den sökvägen hårdkodad. Samma sak måste gälla på de riktiga servrarna (eller så ändras sökvägarna först).

## Före deploy (checklista)
1. `tools/stage-local.sh check se`: alla sidor 200 och 0 PHP-varningar.
2. Titta på de ändrade sidorna i webbläsaren (mobil och dator).
3. Committa, kör sedan `tools/ship.sh <deploy-skript>` (som vanligt, med backup och återställning).
