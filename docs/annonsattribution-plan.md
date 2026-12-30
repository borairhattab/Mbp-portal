# Annonsattribution på ordern (första och sista annonsklicket) – plan och DPIA-underlag

> **2026-12-30 (SLUT): hela annonsattributionen är borttagen** (`tools/deploy-annonsattribution-bort.sh`): serverfilen `niptonline-attribution.php` ersatt av `niptonline-gclid.php` (bara gclid-delen), attributionsblocken i `site.js`/`checkout.js` och portalens kort borta. Den hade aldrig varit påslagen och ingen order hade `_mbp_attr_*`-data. Dokumentet nedan är bara historik.

> **2026-12-30:** CSV-exporten för offline-konverteringar (mu-pluginet `mbp-ads-conversions`, kortet "Köpsignal till Google Ads") är borttagen på ägarens beslut: vi rapporterar inget till Google. Resten av planen nedan beskriver det som fanns innan.

Status 2026-10-25: **mörkt deployad till live (funktionen avstängd).** Serverkoden, portalen, `site.js`/`checkout.js` (med `ATTR_ENABLED = false`) och policytexten är live. För besökare är inget ändrat. Kvar: webbläsartestet (avsnitt 6 C), kontroll av Google Ads spårningsmall (Cowork-uppgift `cowork-google-ads-sparningsmall-20261025.md`) och påslag (6 D). Ägaren beslutade 2026-10-25 att samtycke är tillräcklig grund och att jurist/DPO-granskning inte avvaktas; DPIA och policy är uppdaterade.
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
| 5 | **Ny** `wordpress-plugin/mbp-portal-api/includes/niptonline-attribution.php` (+ en `require_once`-rad i `mbp-portal-api.php`) | `mbp_portal_attr_sanitize()` (vitlista av fältnamn, teckenregler, längdgränser, `ts` kontrolleras, JSON max 4 kB som skyddsnät, släpper allt som inte är ett objekt), raderingskrok och gallringsjobb, se 7. |
| 6 | `wordpress-plugin/mbp-portal-api/includes/rest/niptonline-shop.php` (`create-payment`) | Läser `attr_first`/`attr_last`, kör dem genom sanitizern och sparar som `_mbp_attr_first` / `_mbp_attr_last` (JSON). **Bara ordermeta läggs till**, ingenting annat i betalflödet ändras. `_mbp_gclid` sparas som idag. |
| 7 | `wordpress-plugin/mbp-portal-api/includes/rest/orders.php` | `mbp_portal_format_order`: nytt fält `attribution: {first, last}` för niptonline-ordrar. Orderlistan får `adCampaign` och `adTerm`. `fromAds` ger samma resultat som förut för alla befintliga ordrar (kontrollerat mot 42 riktiga ordrar) och blir dessutom sant för ordrar med sparad attribution eller flaggan `_mbp_from_ads` (iOS-klick utan gclid, och ordrar vars gclid gallrats). Ordrar utan nya fält ger `attribution: null`. |
| 8 | `portal-frontend/src/types.ts`, `components/screens/DetailScreen.tsx`, `components/screens/OrdersScreen.tsx` | Detaljvyn: kort "Annonsattribution" med första och sista klicket. Orderlistan: kolumn "Kampanj / sökord" för annonsordrar (**borttagen 2026-10-28**, tog plats från statusbadgen; kampanj och sökord visas kvar i ordern och ska sammanställas i Marknadsföringsfliken). Bygg och upload av portalen. |
| 9 | `docs/teknisk-arkitektur.md`, `wordpress-theme/niptonline/page-integritetspolicy.php` | Dokumentation. Policytexten läggs in **först efter jurist/DPO-granskning** (se 5). |

Rörs inte: `niptonline-umami-session-utm.php`, Umami-spårningen, Stripe-flödet, `rest-checkout.php`, `mbp-ads-conversions.php` (CSV till Google: gclid + tid + 1 kr, utan attribution).

## 3. Beslut (ägaren, 2026-10-25)

1. **Branch/staging:** alternativ B. Mörk deploy (funktionen avstängd) och ett enda test med ägaren vid datorn, efter uttrycklig ok. Inget git fanns, så repot är nu initierat med en baslinje-commit (lokal kopia = live) och arbetet ligger på branchen `feature/annonsattribution` i en separat arbetsyta, så att `mbp-portal` hela tiden matchar live.
2. **Åtkomst:** bara rollen `agare`. Servern skickar attributionen bara till ägare; övriga får `null`.
3. **Orderlistans kolumn:** sista klicket, med första som reserv. Detaljvyn visar båda.
4. **Gallring:** 24 månader för `_mbp_attr_*`. `_mbp_gclid` på ordern gallras efter 90 dagar. Flaggan `_mbp_from_ads` sätts först så att "Annons"-märkningen finns kvar.
5. **gbraid/wbraid (iOS):** med. De räknas som annonslandning, sparas, och en order med bara gbraid/wbraid blir "Annons"-märkt.

## 4. Radering och gallring

- **Radering:** `_mbp_attr_first`, `_mbp_attr_last` och `_mbp_gclid` läggs till i WooCommerces raderingsfilter `woocommerce_privacy_remove_order_personal_data_meta` (filtret finns i WooCommerce 11.2.1, kontrollerat), så att de raderas när kunduppgifter raderas via WordPress dataraderingsverktyg.
- **Gallring:** WP-cron-jobb (dagligen) tar bort `_mbp_attr_*` på ordrar äldre än gallringstiden.
- **Återkallat samtycke:** webbläsarens nycklar rensas. Det som redan sparats på en order är kopplat till köpet och följer ordens livscykel (24 månader eller radering).

## 5. Tester och resultat

Körs med `node tests/attribution/run-js-tests.js` (webbläsarkoden i en fejkad miljö: Complianz, localStorage, klocka) och `php tests/attribution/test_sanitize.php <sökväg till niptonline-attribution.php>` (på servern, utan WordPress/databas).

| Test | Resultat |
|---|---|
| Utan samtycke sparas inget nytt, gamla värden rensas, kassan skickar inget | OK |
| Med samtycke och `?gclid=TEST&utm_medium=cpc&utm_campaign=1&utm_term=test&utm_content=e`: first och last sparas med rätt fält, bara sökväg och bara referrer-domän | OK |
| Andra annonsklicket skriver inte över first men skriver över last | OK |
| Landning utan parametrar efter annonsklick: first/last finns kvar och skickas i kassan (inom 90 dagar) | OK |
| 90 dagar: utgångna värden skickas inte; nytt klick ersätter utgången first | OK |
| Samtycke senare under sidvisningen sparar då; annan kategori sparar inte; Complianz ej laddat ännu rensar inte | OK |
| Återkallat samtycke (`cmplz_revoke`) rensar | OK |
| utm_medium=CPC, gbraid, wbraid räknas; organisk/utan parametrar sparas inte | OK |
| Avstängd flagga utan testläge sparar inget | OK |
| Manipulerade värden i webbläsaren (långa strängar, kontrolltecken) kortas/rensas | OK |
| Servern: HTML, citattecken, kontrolltecken, långa strängar, arrays/objekt, okända nycklar (e-post, IP, personnummer, sökfras, URL), enorm payload, ogiltiga klick-id, landningssida med query/hash/HTML, referrer som hel URL, orimlig tidsstämpel | OK |
| Orderlagring: first och last sparas som JSON; null/skräp/saknade fält sparar inget | OK |
| Portalen: ägare får first/last och kampanj/sökord; läkare får null; klick-id-värdet lämnar aldrig servern; trasig JSON kraschar inte | OK |
| Gamla ordrar: "Annons"-märkningen **identisk** med förut. Kontrollerat mot alla 42 riktiga ordrar (flaggor, inga personuppgifter): 0 avvikelser | OK |
| Radering via WooCommerce dataraderingsverktyg tar bort attribution, gclid och flagga och sparar ordern | OK |
| Gallring: >24 mån attribution raderas, yngre behålls; gclid >90 dagar raderas med flagga kvar; färska ordrar orörda | OK |
| Sabotagetest: koden gjordes avsiktligt fel (first skrivs över; samtyckeskontroll borta) och testerna föll som de ska | OK |

Totalt 34 JS-tester och 48 PHP-tester gröna. Portalen bygger utan typfel.

**Inte testat (kräver live eller en riktig webbläsare):** hela kedjan webbläsare → kassa → order → portal med en riktig order; Complianz-bannern i en riktig webbläsare (testet använder en fejkad Complianz med samma händelsenamn som jag läst i `complianz.js`); portalens utseende (kortet och kolumnen byggs och typkontrolleras men har inte visats i en webbläsare); WP-cron-jobbets schemaläggning; gallringsfrågorna mot riktig HPOS-databas (testade med fejkade frågor).

## 6. Före live – vad du behöver göra

**A. Innan något deployas**
1. ~~Jurist/DPO granskar texterna~~ — ägaren har beslutat att samtycke räcker och att granskning inte avvaktas (2026-10-25). DPIA:n är uppdaterad (A.1, A.4, A.7, B, ny risk 11, rad 93 rättad, ny åtgärd 7); `.docx`-versionen är inte regenererad.
2. Kontrollera i Google Ads att spårningsmallen använder `{campaignid}`, `{keyword}`, `{matchtype}`, `{adgroupid}`, `{creative}` och **inte `{query}`**. Jag kan inte se Ads-kontot.
3. ~~Policytexten~~ — **klar och live 2026-10-25** (punkt 2, 3 och 7 i integritetspolicyn, datum uppdaterat).

**B. Mörk deploy — GENOMFÖRD 2026-10-25** (backup: `~/mbp-backups/attr-deploy-20261025-111039/` på MBP, `theme-backups/attr-deploy-20261025-111039/` på niptonline.se)
Det som läggs ut: serverkoden (`niptonline-attribution.php` m.fl.), `site.js`/`checkout.js` med funktionen avstängd, och den nya portalen. Efter deployen:
- För besökare är allt som förut. `ATTR_ENABLED = false`, så `site.js` sparar inget. Kassan skickar `null`.
- ~~Ägare ser en tom kolumn "Kampanj / sökord" på niptonline-fliken.~~ Kolumnen är borttagen 2026-10-28; kortet "Annonsattribution" i ordern finns kvar.
- Den dagliga gallringen startar. Den raderar `_mbp_gclid` på ordrar äldre än 90 dagar (och sätter `_mbp_from_ads`). Idag finns inga sådana (äldsta gclid-order är från 2026-10-17), så inget händer förrän 2027-01-15.

**C. Test med dig vid datorn**
1. I din webbläsare, på niptonline.se: `localStorage.setItem('niptco_attr_test','1')` (påverkar bara din webbläsare), godkänn marknadsföringscookies.
2. Öppna `https://niptonline.se/nipt-stockholm/?gclid=TEST123&utm_medium=cpc&utm_campaign=111&utm_term=test&utm_content=e&utm_adgroup=22&utm_creative=33`, sedan en andra länk med `utm_campaign=222`, sedan startsidan utan parametrar.
3. Kontrollera `localStorage.niptco_first_touch` (kampanj 111) och `niptco_last_touch` (kampanj 222).
4. Lägg en testbeställning (kassan skapar en order och en PaymentIntent men debiterar inget förrän du betalar; avbryt före betalning). Kontrollera i portalen som ägare att ordern visar första och sista klicket, att orderlistan visar kampanj/sökord, och att en läkare **inte** ser dem. Testordern raderas efteråt (med din ok).
5. Nekat samtycke: upprepa utan godkännande och kontrollera att inget sparas.

**D. Slå på**
Sätt `ATTR_ENABLED = true` i `site.js`, bumpa temaversionen och deploya (kräver ditt "kör"). Ta bort testnyckeln i din webbläsare.

**E. Efter live**
Uppdatera `docs/teknisk-arkitektur.md` (görs på branchen), kontrollera `tools/live-sync.sh check`, och gör en första kontroll av gallringsjobbet i loggen (`mbp-attr`) när första ordern passerat 90 dagar.

Not om iOS: `gbraid`/`wbraid` sparas och märker ordern som annons, men CSV-exporten för offline-konverteringar (`mbp-ads-conversions`) hanterar än så länge bara gclid. Google kräver en annan filmall för gbraid/wbraid. Det är en separat ändring.

## 7. Text till DPIA och integritetspolicy

> **UTKAST. Måste granskas av jurist eller dataskyddsombud innan det går live. Innehållet är mitt förslag utifrån koden, inte juridisk rådgivning.**

### 7.1 Till DPIA:n (föreslagna tillägg)

**A.4 Kategorier av personuppgifter – ny rad.** *Annonsattribution på order.* För beställningar som kommer från en Google Ads-annons sparas, bara om besökaren godkänt marknadsföringscookies, uppgifter om det första och det sista annonsklicket: annonskampanjens id, annonsgruppens id, annonsens sökord (det nyckelord annonsören valt, inte besökarens egen sökning), matchningstyp, annons-id, källa och medium, Google Ads klick-id (gclid, för iOS-klick gbraid eller wbraid), landningssidans sökväg (utan frågesträng), domänen för sidan besökaren kom från samt klickets tidpunkt. Uppgifterna är kopplade till ordern och därmed indirekt till en person. Eftersom beställningen avser ett graviditetsrelaterat test kan sökord och landningssida tillsammans med ordern antyda en graviditet; uppgifterna behandlas därför som potentiellt känsliga.

**A.1 Syfte.** Mäta vilka annonskampanjer och sökord som leder till köp, för att kunna förbättra och prioritera annonseringen.

**A.2 Rättslig grund.** Samtycke (art. 6.1 a GDPR) och, för lagringen i besökarens webbläsare, samtycke enligt LEK 6 kap. 18 §. Samtycket lämnas och kan återkallas när som helst i cookiebannern. Utan samtycke sparas inget och köpet påverkas inte.

**A.7 Lagringstid.** I webbläsaren (localStorage): högst 90 dagar; rensas direkt om samtycket återkallas. På ordern: kampanjuppgifterna 24 månader, Googles klick-id (gclid/gbraid/wbraid) 90 dagar (motsvarar Googles fönster för konverteringsimport); därefter raderas uppgifterna automatiskt. En enda flagga "kom via annons" (utan kampanj, sökord eller klick-id) finns kvar på ordern. Uppgifterna raderas även om kunduppgifterna raderas via WordPress dataraderingsverktyg.

**Åtkomst.** Endast ägarrollen i personalportalen (beslutat; servern skickar inte uppgifterna till övriga roller). Själva klick-id-värdet visas inte ens för ägaren. Uppgifterna visas inte för patienter, ingår inte i mejl, rapporter eller CSV-exporter och lämnas inte till tredje part. Umami får dem inte. Det som laddas upp till Google Ads (efter ägarens manuella uppladdning) är oförändrat bara gclid, tidpunkt och ett fast värde.

**B (nödvändighet/proportionalitet).** Minimerat till de fält som krävs för att koppla ett köp till kampanj och sökord. Sparar inte besökarens sökfras, IP, enhets-id eller full URL. Värden saneras och längdbegränsas på servern.

**D. Ny risk 11.** *Annonsattribution på order kopplar beteende (sökord, landningssida) till en beställning av ett graviditetsrelaterat test.* Sannolikhet: låg. Konsekvens: medel (indirekt hälsoinformation). Åtgärder: endast med samtycke; bara annonsörens nyckelord, aldrig `{query}`; begränsad åtkomst; ingen export; gallring; radering vid dataradering; lagring på enheten rensas vid återkallat samtycke. Kvarstående risk: [bedöms av DPO].

**Observation till granskaren.** DPIA rad 93 säger att gclid "skickas inte vidare och rapporteras inte som konvertering till Google". Sedan dess finns en manuell CSV-export för offline-konverteringar (mu-pluginet `mbp-ads-conversions`; gclid, tidpunkt, 1 kr). Raden bör uppdateras oavsett den här ändringen. DPIA risk 10 (UTM i sessionStorage utan samtyckeskoppling) är fortfarande öppen och rörs inte av den här ändringen.

### 7.2 Till integritetspolicyn (föreslagen punkt, i listan över ändamål)

> **Mäta resultatet av våra annonser (kampanj och sökord)** — Om du kommer till oss via en Google Ads-annons och har godkänt cookies för marknadsföring sparar vi, kopplat till din beställning, vilken annonskampanj, vilket annonssökord och vilken sida du kom till (första och senaste annonsklicket), samt tidpunkten. Vi sparar inte vad du själv sökt på. Syftet är att se vilka annonser som fungerar. Rättslig grund: **ditt samtycke**, som du kan återkalla när som helst via cookieinställningarna. Uppgifterna sparas i din webbläsare i högst 90 dagar och på din beställning i 24 månader (Googles klick-id i 90 dagar), och ses bara av verksamhetens ägare. De delas inte med någon annan. Om du inte godkänner marknadsföringscookies sparas inget av detta.

## 8. Vad jag kontrollerade och inte kunde kontrollera

Kontrollerat (kod och live-system, läsande): att gclid-blocket i `site.js`, `checkout.js`, `create-payment` och `orders.php` fungerar som beskrivet; att proxyn i `rest-checkout.php` skickar hela JSON-kroppen vidare; att `site.js` laddas på alla sidor; att WooCommerces raderingsfilter finns; att Complianz skickar `cmplz_revoke`, `cmplz_status_change`, `cmplz_enable_category` och `cmplz_cookie_warning_loaded` (namnen finns i `complianz.js`); att repot inte är git och att ingen staging finns.

Inte kontrollerat: vad `detail`-objektet i Complianz-händelserna innehåller (jag verifierar det när jag skriver koden), hur bannern beter sig i en riktig webbläsare, Google Ads-kontots spårningsmall, att Umami tar emot UTM, och om något externt system läser ordermeta direkt.
