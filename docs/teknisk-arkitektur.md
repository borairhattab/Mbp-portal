# Teknisk arkitektur – minablodprover.se (MBP) och niptonline.se

Status: verifierad mot live-systemen 2026-10-23 (läsande kontroller). Det som inte kunnat verifieras står under "Ej verifierat". Källor till detaljer finns i `niptonline-plan.md` (historik och beslut), `README_DEPLOY.md` (installation av MBP-delen), `analyskatalog.md` och DPIA:n (`dpia-niptonline.md`, i projektmappen Niptonline).

Inga nycklar, lösenord eller token står i det här dokumentet – bara *namnen* på de konstanter som håller dem.

## 1. Översikt i en bild

```
 Patient/kund                                   Personal (läkare/ägare)
     │                                                 │
     ├── minablodprover.se (WordPress + Blocksy)       │
     │        │  egen kassa, WooPayments               │
     │        ▼                                        │
     │   ┌───────────────────────────────────────────────────────────┐
     │   │ minablodprover.se – DELAD BACKEND                         │
     │   │  • WooCommerce 11 (HPOS) – ALLA ordrar, båda varumärkena  │◄── Personalportalen
     │   │  • plugin mbp-portal-api  → REST  /wp-json/mbp/v1/…       │    minablodprover.se/portal
     │   │  • Stripe-webhook, kryptering, mejl, tabeller mbp_*       │    (React, flikar per varumärke)
     │   └───────────────────────────────────────────────────────────┘
     │        ▲  server-till-server (wp_remote_*) + patientsidans fetch
     └── niptonline.se (eget WordPress, eget wp-admin)
              tema "niptonline" + plugin "niptonline-checkout"
              kassa (Stripe Elements), tack-sida, patientsida (shortcode)
              betalning: Stripe (eget konto), INTE WooPayments
```

**Affärsläge (ägarbeslut, bekräftat 2026-10-23): minablodprover.se säljer inte längre NIPT. All NIPT säljs via niptonline.se.** MBP:s sida `/nipt/` är en hänvisning till niptonline.se. Det är därför niptonline.se:s patientsidor som är de avgörande för patienter. Produkten "NIPT test online" (produkt 33, varianterna Basic/Standard/PRO) finns kvar i MBP:s WooCommerce eftersom niptonline-ordrar använder den som orderrad; se öppen punkt i avsnitt 12.

Kärnidén: **en** WooCommerce-installation och **en** portal för båda varumärkena. niptonline.se är en "headless" frontend på egen domän som pratar med MBP:s backend. Varje order märks med `_mbp_brand`. Ordrar utan märkning räknas som minablodprover (bakåtkompatibelt).

## 2. De två sajterna

| | minablodprover.se (MBP) | niptonline.se |
|---|---|---|
| Roll | Butik + hela backend + personalportal | Frontend för NIPT: info, kassa, patientsida |
| WordPress | Eget, med WooCommerce 11.2.1 (HPOS på) | Eget, **utan** WooCommerce |
| wp-admin | Ja – används för ordrar, produkter, rapporter | Ja, separat – används för innehåll (sidor), cookie-banner, statistikruta |
| Tema | Blocksy 2.1.35 + barntema `Blocksy-child` (+ Elementor) | Eget tema `niptonline` (84 filer, byggt för projektet) |
| Egna plugins | `mbp-portal-api` 1.0.0, `mbp-pnr-secure` 1.1.0, `mbp-tack-giddir` 1.0.0 | `niptonline-checkout` 0.10.10 |
| Mu-plugins | `mbp-pnr-report` (rapportsidan), `mbp-ads-conversions`, `mbp-log-test`, `noindex-integritetspolicy` | `niptonline-umami-session-utm`, `noindex-integritetspolicy` |
| Övriga plugins | WooPayments 10.7.1, WooCommerce Stripe Gateway 10.9.0, Complianz, iubenda, Easy WP SMTP, Jetpack, Code Snippets, GTM Server Side, Google Listings & Ads, WPForms, Loco Translate m.fl. | Complianz, Easy WP SMTP, W3 Total Cache, SVG Support |
| Betalning | **WooPayments** (kort + Klarna) | **Stripe** (eget konto, egen integration – se 4) |
| Hosting | Simply.com (SSH `ssh.simply.com`, WP i `public_html`) | Simply.com (SSH `ssh.simply.com`, WP i `/var/www/niptonline.se/public_html`) |
| PHP/WP (CLI) | PHP 8.5, WordPress 7.1.3 | PHP 8.5, WordPress 7.1.3 |

Båda sajterna ligger hos Simply.com men som **separata webbhotell** med egna användare och SSH-nycklar. Hostens brandvägg svarar `454/455` på automatiska anrop utifrån (t.ex. curl), så verifiering görs från servern själv eller i webbläsare.

## 3. Hur varumärken hålls isär på den delade backend

- **Märkning:** `_mbp_brand` på ordern. niptonline-ordrar får `niptonline` vid skapandet (`create-payment`). MBP-ordrar har normalt *ingen* märkning. Filter för "bara MBP" måste därför vara "saknar nyckeln **eller** != niptonline" – ett enkelt `!=` ger 0 träffar (HPOS).
- **Länkbygge:** `includes/brand.php` väljer domän för patientlänkar och mejl efter varumärke. niptonline-origin (`https://niptonline.se`, `https://www.niptonline.se`) listas i `brand.php` och i CORS (`cors.php`).
- **Betalgateways:** filtret `mbp_portal_filter_gateways_by_brand` (i `includes/niptonline-checkout.php`) visar bara `woocommerce_payments*` för MBP och bara `stripe*` för niptonline-origin. På MBP är *både* gateway-uppsättningarna aktiverade i WooCommerce; det är filtret som styr vad kunden ser.
- **Personalportalen:** ordrar delas upp i en flik per varumärke (`brandOf(order)`, valet sparas i webbläsaren), och niptonline-ordrar har egna knappar och egen text (t.ex. "Mejla patient" i stället för "Mejla kund"). Det som är MBP-specifikt (hälsodeklaration, provtagningstid) döljs för niptonline.
- **Rapporter i wp-admin:** WooCommerce → *MBP Rapporter* (mu-pluginet `mbp-pnr-report`) och dess CSV-export utesluter niptonline-ordrar sedan 2026-10-23. Andra standardvyer i WooCommerce (ordrar, analys) visar fortfarande båda varumärkena.
- **Katalog:** analyskatalogen (`mbp_portal_catalog`) är MBP:s; niptonline berörs bara av koden `EXT_PROVKIT`. Se `analyskatalog.md`.

## 4. Betalningar

### minablodprover.se – WooPayments
Standardflöde i WooCommerce-kassan med gatewayerna `woocommerce_payments` (kort) och `woocommerce_payments_klarna`. Live-läge. Återbetalningar görs i WooCommerce.

### niptonline.se – Stripe, egen integration
niptonline har ett **eget Stripe-konto**, skilt från WooPayments (beslut 2026-08-26/28, se `niptonline-plan.md`). Det går *inte* via WooCommerce kassa/Store API – den vägen provades och övergavs (v0.5.0). Dagens flöde:

1. Kunden fyller i kassan på niptonline.se (`kassa.php`, `checkout.js`, Stripe Payment Element; publik nyckel i konstanten `NIPTCO_STRIPE_PK`).
2. `niptco/v1/checkout` på niptonline.se vidarebefordrar server-till-server till `POST mbp/v1/niptonline/create-payment` på MBP.
3. `create-payment` skapar en `WC_Order` (märkt `niptonline`, rabattkod tillämpas serverside, belopp räknas om serverside), skapar Stripe-PaymentIntent via Stripes API och returnerar `client_secret`.
4. Kunden betalar i webbläsaren mot Stripe (kort eller Klarna, Klarna med omdirigering). Efter betalning skickas kunden till `https://niptonline.se/tack/`.
5. Ordern markeras betald på två vägar som båda går via **`mbp_portal_niptonline_finalize_order()`**: Stripe-webhooken `POST mbp/v1/niptonline/stripe-webhook` (HMAC-verifierad, konstanten `MBP_NIPTONLINE_STRIPE_WH_SECRET`; hanterar `payment_intent.succeeded/processing/payment_failed`) och `/tack`-sidans poll (`niptonline/intent`, `order-status`) som reserv.
6. `finalize_order` ska köra `payment_complete()` **en** gång, skyddat av MySQL-lås `GET_LOCK('mbp_niptco_fin_<id>')`. Sedan 2026-10-23 läser den orderstatus direkt ur databasen bakom låset, eftersom WooCommerce orders-cache annars gav en gammal kopia och dubbla mejl (order #3763).
7. WooCommerce Stripe-pluginet används inte för själva betalningen, men niptonlines Stripe-nycklar lagras i dess inställningar (`woocommerce_stripe_settings`) och kod läser dem därifrån, och dess "Återbetala"-knapp används för återbetalningar. `finalize_order` sätter därför `transaction_id` till charge-id och flaggan `_stripe_charge_captured` så att återbetalning fungerar.

Live-läge för både WooPayments och Stripe-pluginet (kontrollerat 2026-10-23, `testmode=no`).

## 5. Flödet för en niptonline-order, från köp till provsvar

1. Betalning enligt 4 → orderstatus `processing`, mejl "Behandlar beställning" (kund) och "Ny beställning" (admin, innehåller bara ordernummer).
2. Kunden får en **patientlänk** (token) till en sida på niptonline.se med shortcoden `[mbp_nipt_process]`. Pluginet `niptonline-checkout` renderar sidan; den hämtar all data via MBP:s REST (`nipt-process/*`). Samma länk används genom hela resan: hälsodeklaration, provtagningsrapport, meddelanden till läkare.
3. Personalen arbetar i portalen: skicka/skicka om länk, se hälsodeklaration (dekrypteras vid visning, loggas), skicka remiss till Giddir, ange provkit-ID, svara på meddelanden, markera provsvar som rapporterat, avsluta ärendet. Provsvar rapporteras via ett externt journalsystem, inte härifrån.
4. Meddelanden mellan patient och läkare lagras krypterade (`mbp_portal_messages`, nyckel `MBP_MESSAGE_KEY_B64`). Mejlaviseringar innehåller aldrig meddelandetexten, bara en länk.
5. Särskild leverans: personalen kan ladda upp en redigerad provsvars-PDF och lägga in ett kön för "Det stora ögonblicket" (gender reveal, `/avslojande/`) på ordern. Skyddas av processlänk plus personnummer och raderas automatiskt efter några dagar. Se `gender-reveal.md`. Samma dokument beskriver listan "Senast inloggad" i portalen (patientens senaste besök).

## 6. Personalportalen

- React/Vite-app, byggs lokalt (`npm run build`) och laddas upp till `minablodprover.se/portal/`. Källkod: `portal-frontend/`.
- Delar origin med WordPress, anropar `/wp-json/mbp/v1/…` (ingen CORS för portalen).
- **Egen användarhantering**, inte WordPress-användare: tabellen `mbp_portal_users`, roller `agare` och `lakare`, lösenord (bcrypt), TOTP-2FA, session-cookie `mbp_session` (8 h, `SameSite=Lax`), inbjudningsflöde. Åtkomstlogg i `mbp_portal_access_log`.
- Funktioner: orderlista med flikar per varumärke, orderdetalj, paketredigering, analyskatalog, avvikelsehantering (`mbp_deviation_reports`, krypterad), användare, loggar.
- API:et: ca 70 rutter under `mbp/v1` (auth, orders, catalog, paket, deviations, hd, sampling-time, nipt-process, users, logs, ads, niptonline/*).

## 7. Data, kryptering och nycklar

Känsliga uppgifter krypteras med libsodium (`secretbox`). Nycklarna ligger som konstanter i `wp-config.php` på **minablodprover.se** (aldrig i repot). Konstantnamn:

| Konstant | Skyddar |
|---|---|
| `MBP_PNR_KEY_B64` | Personnummer (`_mbp_pnr_enc` på ordern) |
| `MBP_HD_KEY_B64` | Hälsodeklarationer |
| `MBP_MESSAGE_KEY_B64` | Meddelanden patient↔läkare |
| `MBP_AVVIKELSE_KEY_B64` | Avvikelserapporter |
| `MBP_NIPT_TOKEN_KEY_B64` | Patientlänkens token (kan återskapas för att skicka länken) |
| `MBP_NIPTONLINE_STRIPE_WH_SECRET` | Verifiering av Stripe-webhook |
| `MBP_NIPTONLINE_SMTP_*` | Utgående mejl för niptonline (host, port, krypt., användare, lösen) |
| `MBP_NIPTONLINE_STATS_KEY`, `MBP_NIPTONLINE_GA4_MP_SECRET` | Statistikruta / GA4 (GA4 är avstängt, se 9) |

På niptonline.se finns bara `NIPTCO_STRIPE_PK` (publik), `NIPTCO_STATS_KEY` och `NIPTCO_PROVIO_API_KEY`. Ingen order- eller patientdata lagras på niptonline.se: kassan och patientsidan skickar och hämtar via REST mot MBP. (Övriga formulär på niptonline.se, t.ex. kontakt, är inte granskade för det här dokumentet.)

Egna databastabeller (prefix `clk12e5923834_`): `mbp_portal_users`, `mbp_portal_access_log`, `mbp_portal_order_events`, `mbp_portal_messages`, `mbp_portal_catalog`, `mbp_deviation_reports`. Allt övrigt är WooCommerce/WordPress (ordrar i HPOS-tabellerna `wc_orders*`).

**Annonsattribution (deployad avstängd 2026-10-25, se `annonsattribution-plan.md`):** första och sista annonsklicket (kampanj, annonsens sökord, matchtyp, landningssida m.m.) sparas som ordermeta `_mbp_attr_first`/`_mbp_attr_last` (JSON) bara om kunden godkänt marknadsföringscookies. Webbläsaren sparar `niptco_first_touch`/`niptco_last_touch` i localStorage (90 dagar, `site.js`), kassan skickar dem vid betalning, `create-payment` sanerar mot vitlista (`includes/niptonline-attribution.php`). Bara rollen `agare` får fälten i portalen. Funktionen styrs av `ATTR_ENABLED` i `site.js` (avstängd) och kan testas i en enskild webbläsare med `localStorage.setItem('niptco_attr_test','1')`. Gallring dagligen (`mbp_attr_gallring_daily`): attribution 24 månader, `_mbp_gclid` 90 dagar (flaggan `_mbp_from_ads` behåller "Annons"-märket). Raderas även via WooCommerce dataraderingsverktyg.

Schemalagt: `mbp_monthly_log_archive` (arkiverar åtkomstloggar), `mbp_attr_gallring_daily` (gallring av annonsattribution). Stripe-reservvägar bygger på webhook + poll, inte på cron.

## 8. E-post

- WooCommerce skickar alla orderrelaterade mejl från MBP-servern, även för niptonline-ordrar. Mallar och varumärkesanpassning: `includes/niptonline-emails.php`, `templates/emails/niptonline-order-email.php`.
- niptonline-mejl går via niptonlines egna SMTP-uppgifter (`MBP_NIPTONLINE_SMTP_*`), MBP:s via Easy WP SMTP. niptonline.se har dessutom Easy WP SMTP för sina egna WordPress-mejl.
- Adminmejlet för niptonline-ordrar innehåller medvetet bara ordernummer (integritet).

## 9. Tredjeparter och integrationer

| Tjänst | Används för | Var |
|---|---|---|
| Stripe (niptonline-konto) | Betalning niptonline | MBP (API + webhook), niptonline.se (publik nyckel i webbläsaren) |
| WooPayments (Stripe-baserat) | Betalning MBP | MBP |
| Klarna | Delbetalning, båda varumärkena (via respektive betalväg) | – |
| Giddir | Remiss/journalöverföring; pluginet `mbp-tack-giddir` visar tack-sida med knapp till Giddir; i rapportsidan markeras ordrar utan sparat personnummer som "Överförd till Giddir" | MBP |
| Life Genomics | NIPT-partner; avtal om gemensamt personuppgiftsansvar finns i projektmappen (`avtal-gemensamt-personuppgiftsansvar-life-genomics.md`) | – |
| Provio | Klinikkarta på niptonline.se (sidan "Här finns vi"; `NIPTCO_PROVIO_API_KEY`) | niptonline.se |
| Umami | Webbstatistik för niptonline (ersatte GA4 2026-10-12; mu-plugin `niptonline-umami-session-utm`) | niptonline.se |
| Complianz | Cookie-samtycke | båda (på MBP även iubenda) |
| Google Ads / GTM | Konverteringsspårning MBP (`mbp-ads-conversions`, GTM Server Side) | MBP |

## 10. Drift, filer och backuper

- **Deploy sker med scp/ssh direkt till servern** (inget CI, inget git för någon av sajterna). Före varje ändring: kopiera filen till backupmapp på servern, ladda upp, kör `php -l` på filen. Portal-frontend: bygg lokalt, ladda upp `index-*.js` först och sedan `index.html`.
- Backupmappar på servrarna: MBP `~/mbp-backups/`, `~/mbp-portal-frontend-backups/`, `~/mbp-deploy-staging/`; niptonline `/var/www/niptonline.se/theme-backups/` (och flera ämnesvisa mappar).
- Cache: niptonline.se använder W3 Total Cache (`advanced-cache.php`); patientsidan skickar `nocache_headers`. MBP har ingen aktiv cache-plugin (hostens egen cache ej kontrollerad).
- SSH-nycklar ligger lokalt hos ägaren (`~/.ssh/mbp_portal`, `~/.ssh/niptonline_portal`). Deras innehåll hör inte hemma i något dokument.

## 11. Var källkoden finns – live och lokalt ska alltid vara identiska

**Regel:** live är sanningen, och `main` i git ska alltid vara identisk med den. Ingen ändring görs utan att först jämföra mot live. Efter varje deploy ska `main` vara uppdaterad.

**Historik.** Repot blev ett git-repo 2026-10-25. Rutinen höll till 2026-11-06. Därefter byggde flera parallella sessioner direkt i samma arbetsyta och deployade utan att committa, och `main` låg en månad efter live. Den 2026-12-05 synkades allt (taggen `live-2026-12-05`, 79 commits) och arbetsflödet nedan infördes så att det inte händer igen.

**Arbetsflöde (detaljer i `CLAUDE.md`):**
- Varje session har en egen arbetsyta (git worktree) och gren: `tools/new-session.sh <ämne>`. Ingen redigerar i main-ytan.
- Leverans sker med `tools/ship.sh <deploy-skript>`: kräver committad kod, grenen à jour med main, ren main-yta och `live == main`; tar ett lås (en deploy i taget); kör deploy-skriptet (backup, lint, rollback); kontrollerar `live == grenen`; fast-forwardar `main`; taggar `live-<datum-tid>`; skriver markören `mbp-backups/DEPLOYED_COMMIT` på servern. GitHub (`origin`, privat) uppdateras manuellt av ägaren efter varje leverans (`git push origin main` + ev. `git push origin <live-tagg>`); sessionerna ger exakta kommandon. `tools/auto-push.sh` (launchd) finns byggt men är inte i bruk, eftersom macOS kräver full diskåtkomst för bash när projektet ligger på Skrivbordet. `tools/ship.sh --no-deploy` slår bara ihop ändringar som inte ska ut.
- `tools/drift-check.sh` jämför live mot `main` från en ren export (påverkas inte av ocommittade filer) och larmar vid skillnad. `tools/session-status.sh` körs vid varje sessionsstart (hook) och varnar för ocommittat i main-ytan, sessioner utanför egen arbetsyta, och en live-markör som inte finns i main. Valfri daglig kontroll: `tools/launchd/`.
- `.githooks/pre-commit` spärrar nycklar, hemliga filer och personnummer.
- Det som inte finns i git (databas, inställningar, Elementor, snippets, andra sajter) listas i `docs/live-state.md`.

Verktyg: `tools/live-sync.sh`
- `tools/live-sync.sh check` – läser bara, jämför all kod mot live och avslutar med fel om något skiljer. Kör före varje ändring och efter varje deploy.
- `tools/live-sync.sh pull` – hämtar live → lokalt. Filer som skrivs över sparas först i `<katalog>/_backups/<datum>/`. Skriptet laddar aldrig upp något.

Vad som jämförs (status 2026-10-23: allt identiskt):

| Del på live | Lokal katalog |
|---|---|
| MBP: plugin `mbp-portal-api` | `wordpress-plugin/mbp-portal-api/` (undantag: `data/klinisk-kemi.json`, se `analyskatalog.md`) |
| MBP: plugins `mbp-tack-giddir`, `mbp-pnr-secure` | `wordpress-plugin/mbp-tack-giddir/`, `wordpress-plugin/mbp-pnr-secure/` |
| MBP: mu-plugins (`mbp-pnr-report`, `mbp-ads-conversions`, …) | `wordpress-plugin/mu-plugins/` |
| MBP: barntema `Blocksy-child` | `wordpress-theme/Blocksy-child/` |
| niptonline.se: plugin `niptonline-checkout` | `wordpress-plugin/niptonline-checkout/` |
| niptonline.se: tema `niptonline` | `wordpress-theme/niptonline/` |
| niptonline.se: mu-plugins | `wordpress-plugin/mu-plugins-niptonline/` |
| Info-blankett till provtagare (PDF, uppladdad fil) | `docs/blanketter/Information-till-provtagare-niptonline.pdf` med källa i `docs/blanketter/provtagare-kalla/`, se `docs/blanketter/README.md`. Jämförs mot live via checksumma |
| Portalens frontend (bygge) | `portal-frontend/dist/` (källa i `portal-frontend/src/`); `index.html` jämförs, äldre `index-*.js` på live är tidigare builds för återställning |

Inte med i jämförelsen: övriga uppladdade filer i `wp-content/uploads`, `wp-config.php` och andra hemligheter (hör aldrig hemma i repot), WordPress-kärnan, tredjepartsplugins, uppladdade filer och databasen.

## 12. Kända risker och fallgropar

1. **Patientsidan finns i två kopior.** `mbp-portal-api/includes/shortcode-nipt-process.php` (MBP, `minablodprover.se/nipt-process/`) och `niptonline-checkout/includes/nipt-process.php` (niptonline.se) är separata, delvis divergerade filer (ca 140 rader skiljer). Eftersom all NIPT nu säljs via niptonline.se är **niptonline-kopian den som patienterna ser**; MBP-kopian behövs bara för äldre MBP-ordrar (t.ex. #3610, #3619). **Ändringar i patientsidan görs i niptonline-kopian först och i MBP-kopian så länge den finns.** Radbrytning i meddelanden (`white-space: pre-wrap`) är rättad i båda 2026-10-23.
2. **Två Stripe-uppsättningar på samma WooCommerce.** Båda gateway-uppsättningarna är aktiverade och endast ett origin-filter döljer rätt par. Ändra inte filtret utan att testa båda kassorna.
3. **Cachad orderkopia i WooCommerce.** Kod som väntar på ett lås och sedan läser ordern via `wc_get_order()` får en gammal kopia. Läs status direkt ur databasen bakom lås.
4. **Order-ID delas med alla inlägg.** Luckor i ordernumren är normala (t.ex. #3762 var ett WordPress-utkast).
5. **Rapporter/exporter utan varumärkesfilter** läcker niptonline-uppgifter till MBP-vyer. Nya admin-vyer ska filtrera på `_mbp_brand`.
6. **Seed av analyskatalogen** lägger bara till nya koder och ignorerar `visningsnamn`.
7. **Produkt 33 "NIPT test online" är fortfarande publicerad och köpbar på minablodprover.se** (dold i katalogen men nåbar via `minablodprover.se/produkt/nipt/`, priser 3 990 / 4 490 / 5 990 kr) fast MBP inte säljer NIPT. Den kan inte avpublicerats: niptonline-ordrar skapas med varianterna som orderrader. **Beslut 2026-10-23 (ägaren): lämnas som den är.** Alla publicerade MBP-sidor hänvisar till niptonline.se för köp, så direktköp på MBP är osannolikt, och om det ändå sker processas ordern manuellt – båda sajterna tillhör samma aktiebolag. Ingen teknisk spärr byggs. Om beslutet ändras: blockera köp av produkten i MBP:s egen kassa men tillåt `create-payment`.
8. **macOS-skräpfiler (`._*`)** skapas när filer laddas upp från en Mac (tar/scp). 15 st flyttades 2026-10-23 till `~/mbp-backups/macos-junk-20261023/` (MBP) och `/var/www/niptonline.se/plugin-backups/macos-junk-20261023/` (niptonline.se). Kolla efter nya efter större uppladdningar: `find <plugin/tema> -name '._*'`.

## 12b. Provtagningsställen på niptonline.se (Provio-synk, 2026-11-12)

Kliniklistorna på de lokala sidorna (`/nipt-<ort>/`), kartsidans ortsiffror, Place-schemat och sifforna "över 140 ställen i över 100 orter" räknas ut ur **Provios API** (`GET https://api.provio.nu/v1/locations`, nyckel `NIPTCO_PROVIO_API_KEY` i wp-config.php, skrivskyddat).

- **Synk:** `niptonline-provio-sync.php` hämtar varje natt ~03:30 (WP-cron, hook `niptonline_provio_sync_event`) och sparar en normaliserad kopia i optionen `niptonline_provio_data` (inte autoload). Sidorna läser bara kopian – ingen sidvisning anropar Provio. Manuellt: `wp eval 'print_r( niptonline_provio_sync() );'`.
- **Placering:** `niptonline-clinics.php` har den fasta placeringen (vilken klinik som hör till vilken ortssida, 36 set) och reservdata. Borttagna kliniker försvinner automatiskt; nya placeras via regler (ort, för Stockholms stadsdelar postnummer) och annars syns de bara i kartan.
- **Reserv/kill-switch:** saknas live-data (första körningen, API nere) används reservlistan. `wp option update niptonline_clinics_source static` tvingar reservlistan; `wp option delete niptonline_clinics_source` återgår.
- **Säkerhetsspärrar:** fel eller ovanligt få platser (<60 % av förra gången) behåller gamla datan; mejl till `admin_email` efter 3 nätter i rad med fel.
- **Mejl vid ändring:** när kartan ändrats (borttagna/nya/ändrade kliniker, slutdatum, tomma ortssidor) skickas en textrapport till `admin_email`, och W3TC-cachen töms.
- **Visning:** Drop-in/Tidsbokning, öppettider (bara fasta enheter), telefon (bara om fältet är ett rent nummer – Provios telefonfält är ibland fritext) och bokningslänk. Öppettider finns för ca 63 % av kliniker.
- **Fallgrop:** handskriven brödtext som nämner enskilda kliniker eller adresser (t.ex. "samarbetar vi med X på Y-gatan") uppdateras inte av sig själv – det är det mejlrapporten påminner om. Rättades 2026-11-12 för Gävle, Helsingborg, Kristianstad, Karlskrona och Sundsvall.
- **Backuper på servern:** `/var/www/niptonline.se/theme-backups/provio-sync-20261112/` (filerna före ändringen).
- **Larmförbättringar 2026-11-25:** (1) rapporten för NYA kliniker på en befintlig ortssida innehåller en rad "ATGÄRD: sidans handskrivna text … läs igenom och uppdatera" (Västerås fick en tredje mottagning 15/11 utan att texten "två mottagningar" ändrades). (2) Ny diff-kategori `activated`: en klinik som var dold (`status = in_progress`, "öppnar snart") och blir synlig mejlas som "NU SYNLIGA i listorna". (3) Misslyckade rapportmejl (t.ex. SMTP-timeout 14/11) köas i optionen `niptonline_provio_data_pending_reports` och skickas om vid nästa lyckade synk med "(skickas om)" i ämnet. Easy WP SMTP loggar bara misslyckade utskick (tabell `<prefix>easywpsmtp_debug_events`).
- **Antal i texten:** `niptonline_count_word( $n, $cap )` / `niptonline_count_word_of( [ 'set', … ], $cap )` skriver antal som ord ("sju", "tolv"; siffror över 12) och används i rubriker/metatitlar så att de följer listan. Namn i brödtext är fortfarande handskrivna – dem påminner mejlet om. Server-backuper: `theme-backups/provio-report-20261125/` och `theme-backups/ortssidor-20261125/`.

## 13. Ej verifierat / att komplettera

- DNS, domänregistrator, e-postleverantör för inkommande post, ev. CDN/Cloudflare.
- Serverns **webb**-PHP-version (uppgifterna ovan är CLI-versioner).
- Backup-schema för databas och filer hos Simply.com (egna filbackuper listade i 10, men inte hostens).
- Övervakning/uptime-larm.
- Vilket Stripe-konto WooPayments hör till och vem som har åtkomst till respektive konto.
- Fullständig lista över underbiträden för DPIA:n bör stämmas av mot tabellen i 9.
