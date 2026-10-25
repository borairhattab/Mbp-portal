# Annonsattribution på ordern (första och sista annonsklicket) – plan och DPIA-underlag

Status: **plan, väntar på ägarens godkännande. Ingen kod är skriven och inget är deployat.** Skriven 2026-10-25.
Utgångsläge (kontrollerat 2026-10-25): ordern bär bara `_mbp_gclid` (2 av 5 niptonline-ordrar). gclid sparas i `localStorage` `niptco_gclid` (90 dagar, bakom marknadsföringssamtycke). UTM finns bara i `sessionStorage` (`nipt_utm`) och skickas bara till Umami.

## 1. Vad som ska sparas

Vid landning med annonsparametrar, alltså `gclid` finns **eller** `utm_medium` är `cpc` (versaler/gemener spelar ingen roll).

| Fält | Källa | Regler |
|---|---|---|
| gclid | `?gclid=` | tecken `A-Za-z0-9_-`, max 150 |
| utm_source, utm_medium | URL | max 100 tecken |
| utm_campaign | URL (kampanj-id) | max 100 |
| utm_term | URL (annonsens sökord, `{keyword}`) | max 100 |
| utm_content | URL (matchtyp e/p/b) | max 100 |
| utm_adgroup, utm_creative | URL | max 100 |
| landing_path | `location.pathname` | **bara sökväg**, ingen query/hash, max 150 |
| referrer_domain | `document.referrer` | **bara domän**, tom om egen domän, max 100 |
| ts | klickets tidpunkt | sparas som ISO-tid (UTC) |

Sparas **inte**: besökarens faktiska sökfras, IP, enhets-id, full URL med query, något annat som identifierar personen.

- **First touch:** nyckel `niptco_first_touch`, skrivs bara om den saknas eller är äldre än 90 dagar.
- **Last touch:** nyckel `niptco_last_touch`, skrivs över vid varje annonslandning.
- **Giltighet:** 90 dagar (som gclid). Utgångna värden rensas när de läses.
- **Samtycke:** allt ovan sker bara om Complianz-kategorin `marketing` är godkänd. Utan samtycke sparas inget nytt och ingenting skickas med ordern.

## 2. Filer som ändras och vad som ändras

| # | Fil | Ändring |
|---|---|---|
| 1 | `wordpress-theme/niptonline/assets/js/site.js` | Ny block bredvid gclid-blocket (gclid-blocket och `niptco_gclid` lämnas **oförändrade**). Läser URL-parametrar vid sidladdning, bygger touch-objektet, skriver first/last bakom samtycke. Om samtycket kommer senare under samma sidvisning (`cmplz_enable_category`) sparas värdena då. Rensar nycklarna när samtycke saknas vid laddning eller återkallas (`cmplz_revoke`, `cmplz_status_change`). Funktionsflagga `ATTR_ENABLED` (start: `false`). |
| 2 | `wordpress-plugin/niptonline-checkout/assets/checkout.js` | I kassans betalanrop läses first/last (kontrollerar samtycke **när anropet görs**, inte bara när de sparades) och skickas med som `attr_first` och `attr_last`. `gclid` skickas som idag. |
| 3 | `wordpress-plugin/niptonline-checkout/niptonline-checkout.php`, `wordpress-theme/niptonline/functions.php` | Versionsnummer upp (`NIPTCO_VER`, `NIPT_THEME_VERSION`) så att webbläsare hämtar ny JS. |
| 4 | `wordpress-plugin/niptonline-checkout/includes/rest-checkout.php` | **Ingen ändring behövs.** Proxyn skickar hela JSON-kroppen vidare till MBP (kontrollerat i koden). Serverns vitlista är skyddet. |
| 5 | **Ny** `wordpress-plugin/mbp-portal-api/includes/niptonline-attribution.php` (+ en `require_once`-rad i `mbp-portal-api.php`) | `mbp_portal_attr_sanitize()` (vitlista av fältnamn, teckenregler, längdgränser, `ts` kontrolleras, JSON max 2 kB, släpper allt som inte är ett objekt), raderingskrok och gallringsjobb, se 7. |
| 6 | `wordpress-plugin/mbp-portal-api/includes/rest/niptonline-shop.php` (`create-payment`) | Läser `attr_first`/`attr_last`, kör dem genom sanitizern och sparar som `_mbp_attr_first` / `_mbp_attr_last` (JSON). **Bara ordermeta läggs till**, ingenting annat i betalflödet ändras. `_mbp_gclid` sparas som idag. |
| 7 | `wordpress-plugin/mbp-portal-api/includes/rest/orders.php` | `mbp_portal_format_order`: nytt fält `attribution: {first, last}` för niptonline-ordrar. Orderlistan får `adCampaign` och `adTerm`. `fromAds` ändras inte. Ordrar utan nya fält ger `attribution: null`. |
| 8 | `portal-frontend/src/types.ts`, `components/screens/DetailScreen.tsx`, `components/screens/OrdersScreen.tsx` | Detaljvyn: kort "Annonsattribution" med första och sista klicket. Orderlistan: kolumn "Kampanj / sökord" för annonsordrar. Bygg och upload av portalen. |
| 9 | `docs/teknisk-arkitektur.md`, `wordpress-theme/niptonline/page-integritetspolicy.php` | Dokumentation. Policytexten läggs in **först efter jurist/DPO-granskning** (se 5). |

Rörs inte: `niptonline-umami-session-utm.php`, Umami-spårningen, Stripe-flödet, `rest-checkout.php`, `mbp-ads-conversions.php` (CSV till Google: gclid + tid + 1 kr, utan attribution).

## 3. Beslut jag behöver från dig

1. **Branch/staging.** `mbp-portal` är **inte ett git-repo** och niptonline.se har **ingen staging-miljö**. Förslag: jag kör `git init`, committar nuvarande (synkade) läge som bas och arbetar på branchen `feature/annonsattribution`. För test utan live: JS-testerna körs lokalt i headless Chrome med låtsas-Complianz, sanitizern testas som en ren PHP-funktion (CLI på servern, utan WordPress eller databas). **Det som inte går att testa utan live** är hela kedjan webbläsare → kassa → order → portal. Alternativ: (A) du skapar en staging-kopia av MBP och niptonline, (B) jag deployar "mörkt" (flaggan av, servern lägger bara till fält som inte skickas) och kör ett enda test med dig vid datorn, med din uttryckliga ok. Rekommendation: B.
2. **Vem ser attributionen i portalen?** Förslag: bara rollen `agare` (kampanj + sökord på en NIPT-order kan antyda graviditet; `lakare` behöver det inte). Alla portalanvändare ser idag alla ordrar.
3. **Vilken touch i orderlistans kolumn?** Förslag: sista klicket (det som ledde till köp), reservera första om sista saknas. Detaljvyn visar båda.
4. **Gallringstid:** förslag 24 månader för `_mbp_attr_*`. Separat förslag: `_mbp_gclid` på ordern gallras efter 90 dagar (Googles fönster; i dag finns ingen gallring).
5. **gbraid/wbraid** (iOS) ingår inte i listan du gav. Utan dem blir iOS-klick utan gclid, alltså underrapporterade. Vill du ha dem med?

## 4. Radering och gallring

- **Radering:** `_mbp_attr_first`, `_mbp_attr_last` och `_mbp_gclid` läggs till i WooCommerces raderingsfilter `woocommerce_privacy_remove_order_personal_data_meta` (filtret finns i WooCommerce 11.2.1, kontrollerat), så att de raderas när kunduppgifter raderas via WordPress dataraderingsverktyg.
- **Gallring:** WP-cron-jobb (dagligen) tar bort `_mbp_attr_*` på ordrar äldre än gallringstiden.
- **Återkallat samtycke:** webbläsarens nycklar rensas. Det som redan sparats på en order är kopplat till köpet och följer ordens livscykel (24 månader eller radering).

## 5. Tester (när planen är godkänd)

| Test | Hur | Var |
|---|---|---|
| Utan samtycke sparas inget och ordern får inga fält | headless Chrome, låtsas-Complianz | lokalt |
| Med samtycke: `?gclid=TEST&utm_medium=cpc&utm_campaign=1&utm_term=test&utm_content=e` sparar first och last | samma | lokalt |
| Andra annonsklicket skriver inte över first men skriver över last | samma | lokalt |
| Landning utan parametrar efter annonsklick: first/last finns kvar (inom 90 dagar) | samma | lokalt |
| 90 dagar gamla värden rensas | låtsas-klocka | lokalt |
| Manipulerade värden (långa strängar, HTML, citattecken, kontrolltecken, fel typ, för stor JSON) saneras eller avvisas | sanitizern som ren PHP-funktion | CLI på servern, ingen WP/DB |
| Ordern får båda touch-objekten | hela kedjan | **kräver live eller staging, se beslut 1** |
| Gamla ordrar utan fält: "Annons"-märkningen är oförändrad, `attribution: null` | orders.php-formateringen | **kräver live eller staging** (jag kan bara testa den nya hjälpfunktionen med låtsas-order lokalt) |

## 6. Före live (checklista för dig)

1. Jurist/dataskyddsombud har granskat texten i avsnitt 7 och DPIA:n är uppdaterad (ny risk 11, ändrade rader).
2. Policytexten (7.2) är på plats i `page-integritetspolicy.php` (jag lägger in den efter din ok).
3. I Google Ads: spårningsmallen använder `{campaignid}`, `{keyword}`, `{matchtype}`, `{adgroupid}`, `{creative}`, **inte `{query}`**. Jag kan inte se Ads-kontot, så det måste du kontrollera.
4. Beslut 1–5 ovan.
5. Deploy "mörkt" först, sedan slå på flaggan efter testet.

## 7. Text till DPIA och integritetspolicy

> **UTKAST. Måste granskas av jurist eller dataskyddsombud innan det går live. Innehållet är mitt förslag utifrån koden, inte juridisk rådgivning.**

### 7.1 Till DPIA:n (föreslagna tillägg)

**A.4 Kategorier av personuppgifter – ny rad.** *Annonsattribution på order.* För beställningar som kommer från en Google Ads-annons sparas, bara om besökaren godkänt marknadsföringscookies, uppgifter om det första och det sista annonsklicket: annonskampanjens id, annonsgruppens id, annonsens sökord (det nyckelord annonsören valt, inte besökarens egen sökning), matchningstyp, annons-id, källa och medium, Google Ads klick-id (gclid), landningssidans sökväg (utan frågesträng), domänen för sidan besökaren kom från samt klickets tidpunkt. Uppgifterna är kopplade till ordern och därmed indirekt till en person. Eftersom beställningen avser ett graviditetsrelaterat test kan sökord och landningssida tillsammans med ordern antyda en graviditet; uppgifterna behandlas därför som potentiellt känsliga.

**A.1 Syfte.** Mäta vilka annonskampanjer och sökord som leder till köp, för att kunna förbättra och prioritera annonseringen.

**A.2 Rättslig grund.** Samtycke (art. 6.1 a GDPR) och, för lagringen i besökarens webbläsare, samtycke enligt LEK 6 kap. 18 §. Samtycket lämnas och kan återkallas när som helst i cookiebannern. Utan samtycke sparas inget och köpet påverkas inte.

**A.7 Lagringstid.** I webbläsaren (localStorage): högst 90 dagar; rensas direkt om samtycket återkallas. På ordern: [24 månader – *förslag, ska beslutas*], därefter raderas uppgifterna automatiskt. Uppgifterna raderas även om kunduppgifterna raderas via WordPress dataraderingsverktyg.

**Åtkomst.** [Endast ägarrollen i personalportalen – *förslag, ska beslutas*]. Uppgifterna visas inte för patienter, ingår inte i mejl, rapporter eller CSV-exporter och lämnas inte till tredje part. Umami får dem inte. Det som laddas upp till Google Ads (efter ägarens manuella uppladdning) är oförändrat bara gclid, tidpunkt och ett fast värde.

**B (nödvändighet/proportionalitet).** Minimerat till de fält som krävs för att koppla ett köp till kampanj och sökord. Sparar inte besökarens sökfras, IP, enhets-id eller full URL. Värden saneras och längdbegränsas på servern.

**D. Ny risk 11.** *Annonsattribution på order kopplar beteende (sökord, landningssida) till en beställning av ett graviditetsrelaterat test.* Sannolikhet: låg. Konsekvens: medel (indirekt hälsoinformation). Åtgärder: endast med samtycke; bara annonsörens nyckelord, aldrig `{query}`; begränsad åtkomst; ingen export; gallring; radering vid dataradering; lagring på enheten rensas vid återkallat samtycke. Kvarstående risk: [låg–medel – *bedöms av DPO*].

**Observation till granskaren.** DPIA rad 93 säger att gclid "skickas inte vidare och rapporteras inte som konvertering till Google". Sedan dess finns en manuell CSV-export för offline-konverteringar (mu-pluginet `mbp-ads-conversions`; gclid, tidpunkt, 1 kr). Raden bör uppdateras oavsett den här ändringen. DPIA risk 10 (UTM i sessionStorage utan samtyckeskoppling) är fortfarande öppen och rörs inte av den här ändringen.

### 7.2 Till integritetspolicyn (föreslagen punkt, i listan över ändamål)

> **Mäta resultatet av våra annonser (kampanj och sökord)** — Om du kommer till oss via en Google Ads-annons och har godkänt cookies för marknadsföring sparar vi, kopplat till din beställning, vilken annonskampanj, vilket annonssökord och vilken sida du kom till (första och senaste annonsklicket), samt tidpunkten. Vi sparar inte vad du själv sökt på. Syftet är att se vilka annonser som fungerar. Rättslig grund: **ditt samtycke**, som du kan återkalla när som helst via cookieinställningarna. Uppgifterna sparas i din webbläsare i högst 90 dagar och på din beställning i [24 månader], och ses bara av [ägaren]. De delas inte med någon annan. Om du inte godkänner marknadsföringscookies sparas inget av detta.

## 8. Vad jag kontrollerade och inte kunde kontrollera

Kontrollerat (kod och live-system, läsande): att gclid-blocket i `site.js`, `checkout.js`, `create-payment` och `orders.php` fungerar som beskrivet; att proxyn i `rest-checkout.php` skickar hela JSON-kroppen vidare; att `site.js` laddas på alla sidor; att WooCommerces raderingsfilter finns; att Complianz skickar `cmplz_revoke`, `cmplz_status_change`, `cmplz_enable_category` och `cmplz_cookie_warning_loaded` (namnen finns i `complianz.js`); att repot inte är git och att ingen staging finns.

Inte kontrollerat: vad `detail`-objektet i Complianz-händelserna innehåller (jag verifierar det när jag skriver koden), hur bannern beter sig i en riktig webbläsare, Google Ads-kontots spårningsmall, att Umami tar emot UTM, och om något externt system läser ordermeta direkt.
