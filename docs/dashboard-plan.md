# Ny dashboard (översikten): kartläggning, plan och designförslag

Status 2026-12-10 (uppdaterad): fas 1 och 2 är deployade. **Fas 3 (Google Ads) byggd, se §8.** Ursprunglig status: plan och designförslag. Ägaren vill kunna se intäkter, utgifter (inköpspris per paket), Google Ads-kostnad och resultat, med finare diagram. "Flyttade till journal", "Att hantera" och "Senaste beställningarna" tas bort (kollas aldrig i översikten, bara i beställningslistorna).

Designförslag (mockups med påhittade siffror): artifact "Ny dashboard – designförslag" (förslag A "Ekonomi först", förslag B "Resultatbrygga").

## 1. Kartläggning: hur det ser ut idag

**Kod:** `portal-frontend/src/components/screens/DashboardScreen.tsx` (353 rader), `PeriodSales.tsx` (139), `lib/period.ts` (113), `lib/invoicing.ts` (`krCents`). Inget diagrambibliotek finns (`recharts`, `chart.js` osv. saknas i `package.json`): stapeldiagrammet är handritade `div`-staplar.

**Vad som visas nu:**

| Del | Behåll? |
|---|---|
| Hälsning + knapp "Alla beställningar" | Förenklas |
| Verksamhetsfilter (Alla / Mina Blodprover / niptonline / Provitalia) med antal | Behåll |
| KPI "Nya beställningar" och "Färdigbehandlad/Provkit skickat" | **Beslut behövs** (se 6) |
| KPI "Flyttade till journal" | **Tas bort** (ägarens beslut) |
| KPI "Omsättning" + `PeriodSales` (period, nyckeltal, tabell per produkt) | Behåll idén, bygg om |
| Stapeldiagram "Beställningar senaste 7 dagarna" | Ersätts av finare diagram |
| "Att hantera" | **Tas bort** |
| "Senaste beställningarna" | **Tas bort** |

**Hur siffrorna räknas idag:** allt beräknas i webbläsaren från orderlistan. Portalen hämtar *alla* ordrar (50 per sida, högst 20 sidor, alltså högst 1 000 ordrar) och uppdaterar var 60:e sekund. Omsättning = ordertotal minus återbetalt, per svensk kalenderdag, exklusive status `aterbetald` och `avbruten`. Perioder: månad, år, senaste 30 dagarna, hela tiden, eget intervall.

**Vilka ser den:** översikten visas för alla inloggade roller. Ekonomi (utgifter, resultat) får inte nå andra än ägare, och det måste stängas **på servern**, inte bara döljas i gränssnittet (rollen `agare`, samma mönster som `mbp_portal_agare_required`).

**Data som redan finns (kan återanvändas):**
- Orders: `total`, `totalTax`, `shipping`, `totalRefunded`, `refunds[]`, `items[]` (namn, antal, belopp), `brand`, `status`, betalstatus, skapad-tid.
- Annonsattribution (bara ägare): `fromAds`, kampanj och sökord per order (`_mbp_attr_*`, gclid). Funktionen är dock mörkt deployad/avstängd enligt `docs/annonsattribution-plan.md`: kolla läget innan vi bygger på den.
- Provitalia: fakturarader med `totalCents`, `taxCents`, fakturerad ja/nej (`InvoicingScreen`).

**Data som SAKNAS (måste byggas):**

| Behov | Finns idag? |
|---|---|
| Inköpspris per paket/analys | **Nej, finns ingenstans** |
| Google Ads-kostnad | **Nej.** Bara gclid/UTM på ordern och en CSV med konverteringar *till* Google. Ingen kostnad hämtas *från* Google |
| Stripe-avgifter | **Nej**, sparas inte på ordern |
| SMS/telefoni-kostnad (46elks) | **Nej**, inte sparad |
| Övriga utgifter (bokföring, hosting, engångsposter) | **Nej** |

## 2. Mål och principer

1. Se **intäkter, utgifter och resultat** per period och per verksamhet, med inköpspris per paket och annonskostnad.
2. Finare diagram: staplar per månad, resultatbrygga (intäkt → avdrag → resultat), kostnadsfördelning, lönsamhet per paket, annonsnyckeltal.
3. **Ekonomi bara för ägare, kontrollerat på servern.**
4. Ta aldrig bort historik: ändrat inköpspris gäller framåt ("gäller från datum"), gamla ordrar behåller sitt pris.
5. Visa hellre "saknar inköpspris" än att tyst räkna 0.
6. Inga personuppgifter i ekonomivyn: bara summor, paket och kampanjer.
7. Rör inte live-data: nya tabeller skapas med samma mönster som partnernycklar (`ensure_table`), inga ändringar på befintliga ordrar.

## 3. Teknisk lösning

**3.1 Serverberäkning i stället för webbläsaren.** Ny rutt `GET /mbp/v1/finance/summary?from=&to=&brand=&group=month|brand|package` (ägare). Servern summerar intäkter, återbetalt, inköp, annonser, avgifter, övriga utgifter och resultat. Skäl: webbläsaren har högst 1 000 ordrar, kostnader ska inte skickas till övriga roller, siffrorna blir testbara i PHP-tester och snabbare. Den gamla klientberäkningen (`salesSummary`) kan finnas kvar tills fas 2 är klar.

**3.2 Nya tabeller** (skapas av pluginet, ändrar inga befintliga):
- `mbp_cost_prices`: paketnyckel/produkt, inköpspris (öre), `gäller_från`. Pris vid orderdatum slås upp vid beräkning.
- `mbp_expenses`: datum, kategori, verksamhet (eller alla), belopp, anteckning, återkommande månadsvis (från–till), källa (manuell/automatisk).
- `mbp_ads_spend`: datum, kampanj-id, kampanjnamn, kostnad (öre), klick, visningar, konverteringar.

**3.3 Google Ads-kostnad, tre vägar:**

| Väg | Bra | Dåligt |
|---|---|---|
| **A. Google Ads-skript** i annonskontot som varje natt postar kostnad per dag och kampanj till vår REST-rutt med en hemlig nyckel | Ingen API-ansökan, ingen utvecklartoken, ingen OAuth. Du ser skriptet i Ads | Kräver att du klistrar in skriptet i Ads en gång. Nyckeln ligger i WordPress-inställning, aldrig i repot |
| B. Google Ads API | "Rätt" lösning | Utvecklartoken kräver ansökan och godkännande, OAuth, mer underhåll |
| C. Manuell CSV/månadssumma | Funkar direkt | Handarbete, släpar efter |

**Rekommendation: A, med C som reserv.** Kampanj → verksamhet kopplas i en liten inställning (idag troligen allt till niptonline).

**3.4 Stripe-avgifter:** webhooken finns redan. Spara faktisk avgift (`balance_transaction.fee`) på ordern vid betalning, och fyll i äldre via en läsning mot Stripe (kräver ägarens OK, rör inget i Stripe). Tillfällig schablon tills dess.

**3.5 SMS/telefoni:** 46elks ska enligt sitt API ange kostnad per SMS/samtal (verifieras i fas 4 innan vi bygger). Hämta och summera per månad. Prioriteras sist, litet belopp.

**3.6 Diagram:** inga tunga bibliotek behövs. Egna små SVG-komponenter (staplar, donut, linje/yta, resultatbrygga, sparkline) i portalens färger, samma som mockupen. Alternativt `recharts` (~100 kB) om vi vill ha hover-tooltips direkt: **beslut** (se 6).

## 4. Faser (varje fas deployas för sig via `tools/ship.sh`, med backup och rollback)

| Fas | Innehåll | Ny data? | Risk |
|---|---|---|---|
| **1. Rensa + finare intäktsdiagram** | Ta bort journal-kort, Att hantera, Senaste beställningar. Nya diagram på det som redan finns (intäkt per månad och verksamhet, per paket, topplista). Bara frontend. | Nej | Låg |
| **2. Inköpspriser + utgifter + resultat** | Tabeller, inställningssidor ("Inköpspris per paket", "Utgifter"), `finance/summary`, resultatbrygga, lönsamhet per paket, kostnadsfördelning. Ägare-skydd på servern. | Ja (nya tabeller) | Medel |
| **3. Google Ads** | Skript + inläsningsrutt, kampanjtabell, kr/order, intäkt per annonskrona (ROAS). | Ja | Medel |
| **4. Stripe-avgifter och SMS-kostnad** | Faktiska avgifter på ordern, 46elks-kostnad. | Ja | Medel |
| **5. Finish** | Jämförelse mot förra perioden, Excel-export för bokföringen, mobilanpassning. | Nej | Låg |

Varje fas: PHP-tester (summering, avrundning, återbetalningar, saknade priser, ägarskydd), jsdom-test av vyn, förhandsvisning före deploy, backup + rollback enligt `deploy-klocka-sms.sh`-mallen.

## 5. Designförslag

- **A · Ekonomi först:** KPI-rad (intäkter, utgifter, resultat, marginal, Google Ads), stort månadsdiagram med staplad utgift, "Vart pengarna går" (donut), per verksamhet, lönsamhet per paket, Google Ads (veckokurva + kampanjtabell).
- **B · Resultatbrygga:** ett stort resultatnummer med en resultatbrygga som visar vad som dras av på vägen, tre verksamhetskort med sparkline, inmatning av utgifter och inköpspriser på samma sida, "Betalar annonserna sig?".
- **Rekommendation:** A som grund (bäst överblick över tid) med B:s resultatbrygga som hjälte överst. Inställningarna för utgifter och inköpspris hör hemma under Inställningar, inte i översikten.

## 6. Beslut från ägaren (tagna 2026-12-10)

1. **Moms:** allt visas **exklusive moms** (resultatet ska stämma med bokföringen). Kvar att kolla: vilka paket som har moms (sjukvård är ofta momsfri). `totalTax` finns på ordern.
2. **Nyckeltalskort:** de gamla korten tas bort, verksamhetskorten ersätter dem.
3. **Google Ads:** väg A, ett Google Ads-skript som skickar dagens kostnad till portalen varje natt (hemlig nyckel, inte i repot).
4. **Provitalia:** intäkten räknas den dag ordern skapas.
5. **Egna utgifter:** ja, inklusive återkommande månadsutgifter. Kvar: lista på fasta utgifter, och om de ska ligga per verksamhet eller gemensamt.
6. **Inköpspris:** prislista i portalen med giltigt-från-datum. Kvar: ägaren anger priserna per paket (inkl. vad Provitalia-paketet kostar hos labbet).
7. **Diagram:** egna SVG-komponenter (ingen ny dependency).
8. **Testordrar:** uteslutas automatiskt (kända prefix/teststatus) plus manuell markering per order.
9. **Design:** C (verksamhetskorten överst, resultatbrygga, månadsdiagram, lönsamhet per paket, Google Ads; hovervärde på staplar; på pekskärm tryck för att visa värdet).

## 7. Risker och fallgropar

- Moms och periodisering ger fel siffror om de inte beslutas först.
- Ordrar utan inköpspris får varning ("saknar inköpspris"), inte 0.
- Annonsattributionen är avstängd/mörk: ROAS per kampanj bygger på den, så den behöver slås på (eller så räknar vi bara total annonskostnad mot total intäkt från annonsordrar via gclid).
- Partner-API:t: nya rutter ska följa samma regel som tidigare (inga kontroller med anrop utan nyckel, se `tools/lib-health.sh`).
- Webbläsarens 1 000-ordersgräns: därför servern i fas 2.

## 8. Fas 3: Google Ads (byggd 2026-12-10)

- **Inläsning:** `POST /mbp/v1/ads/ingest` med rubriken `X-MBP-Ads-Key` (hash i option `mbp_ads_key_hash`, aldrig i repot). Skriptet (genereras i Inställningar > Ekonomi > Google Ads, mall i `portal-frontend/src/lib/adsScript.ts`) körs i annonskontot varje natt och skickar de senaste 35 dagarna; rader skrivs över per (dag, kampanj). Kontot måste vara SEK (annars avvisas anropet). Felaktig nyckel: 10 per IP och 15 min, sedan 429.
- **Tabell:** `wp_mbp_ads_spend` (dag, kampanj-id, namn, kostnad i öre, klick, visningar, konverteringar).
- **Verksamhet per kampanj:** option `mbp_ads_brands` (`*` = standard, annars niptonline), ändras i inställningen.
- **Siffror:** annonskostnaden dras av i resultatet (totalt, per verksamhet, per månad) och visas som egen post i resultatbryggan och månadsdiagrammet. Annonskort i översikten: kostnad, klick, ordrar via annons, kostnad per order, intäkt per annonskrona (ROAS).
- **ROAS:** bygger på ordrar med sparat annonsklick (`_mbp_gclid`, bara niptonline-kassan sparar det) och räknas därför på total nivå, inte per kampanj. Konverteringar kommer från Google och visas per kampanj.
- **Dubbelräkning:** läggs annonskostnaden också in som utgift under Ekonomi räknas den två gånger. Ange inte Google Ads som utgift.
- **Tester:** `tests/dashboard/test_finance.php` (annonssummering, inläsningsvalidering, rutternas autentisering) och `tests/dashboard/test_adsscript.ts` (kör det genererade skriptet mot låtsas-objekt).
- **Deploy:** `tools/deploy-ads.sh`. Kontrollerar aldrig `/ads/ingest` med anrop utan nyckel.
- **Startdatum niptonline (2026-12-11, ägarens besked):** niptonline startade 2026-10-01. Annonser och utgifter märkta niptonline före det räknas till Mina Blodprover (`MBP_FIN_NIPT_START` i `finance-calc.php`). Inga niptonline-ordrar fanns före datumet. Ingen data ändras, bara hur den räknas.
- **Deploy:** `tools/deploy-nipt-start.sh`.
