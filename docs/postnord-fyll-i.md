# PostNord: automatisk ifyllning av fraktmallen (branch `feature/postnord-hjalp`)

Status: byggt och testat (se längst ned), **ej deployat**.

## Vad det gör
Knappen **PostNord** i orderns sidhuvud (bara niptonline-ordrar som inte flyttats till journal):
- öppnar din sparade fraktmall hos PostNord, och
- om fyllningsskriptet är installerat fylls Mottagare-fälten i automatiskt (För- och efternamn, C/o, Adressrad 1 och 2, Postnummer, Postort, Mobiltelefon, E-post). Skriptet trycker **aldrig** Spara.
- pilen bredvid öppnar en panel med uppgifterna att kopiera (reservväg) och "Markera: Fraktsedel skapad" (grön bock i hörnet, "Ångra markering").

Backend: `customer.shipTo` (leveransnamn och -adress uppdelade; faktureringsuppgifter om leveransadress saknas) och `POST /orders/{id}/postnord` ({sent: bool}, idempotent, privat ordernotering, logg `POSTNORD-SATT/-BORTTAGEN`, ordermeta `_mbp_postnord_at/_by`).

## Installera skriptet (en gång, Chrome)
1. Installera tillägget **Tampermonkey** från Chrome Web Store.
2. Tampermonkey-ikonen → **Skapa nytt skript** → ta bort allt → klistra in hela `tools/postnord-fyll-i.user.js` → Arkiv → Spara.
3. Ladda om portalen (Cmd+Shift+R). I orderns PostNord-panel står nu att skriptet är installerat.

## Hur uppgifterna rör sig
Portalen skickar uppgifterna med `window.postMessage` inom samma sida. Skriptet sparar dem i Tampermonkeys eget lager i högst 5 minuter, PostNord-sidan hämtar dem, fyller i och raderar dem direkt. Ingenting går via adressfältet, urklippet eller någon server. Skriptet gör ingenting på PostNords sida om inga uppgifter väntar. Skriptet läser bara meddelanden som kommer från portalsidan själv (samma fönster och samma ursprung).

## Justera vid behov (överst i skriptet)
- `PHONE_FORMAT`: `'e164'` (+46701234567, standard) eller `'national'` (0701234567) om PostNords mobilfält vill ha något annat.
- Fälten hittas på rubriktext (`FIELDS`). Ändrar PostNord en rubrik: ändra texten där. Resultatrutan längst ned till höger visar vilka fält som inte hittades.
- Mallens adress ligger i `POSTNORD_TEMPLATE_URL` i `DetailScreen.tsx` (kan åsidosättas med `VITE_POSTNORD_TEMPLATE_URL` vid bygge). Den kräver inloggning hos PostNord.

## Testat (lokalt, formulärkopia byggd efter PostNords formulär)
18/18: fullt flöde (8 fält, formuläret registrerar värdena som ett React-formulär), väntar på sent renderat formulär, raderar uppgifter efter ifyllning, gör inget utan väntande uppgifter, ignorerar utgångna uppgifter, ignorerar meddelanden från annan ram, sanerar skräpdata, reservpanel utan skript. Backend: 12/12 stubbtester (leverans- vs faktureringsadress, raderade ordrar, idempotens, ångra, 404).
**Ej testat mot PostNords riktiga, inloggade sida** (kräver ditt första försök).

## Deploy (när du säger till)
`orders.php` på MBP-servern (först), sedan portalens JS och `index.html`. Skriptet installerar du själv i din webbläsare.
