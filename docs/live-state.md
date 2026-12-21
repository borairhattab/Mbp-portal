# Live-läge som inte finns i git

Git täcker kod (plugins, tema, mu-plugins, portalens frontend, utvalda filer). Allt nedan ligger i databasen eller på servern och måste dokumenteras här när det ändras. Uppdatera filen i samma leverans som ändringen.

## Brytare och inställningar (databas, `wp_options` m.m.)
| Namn | Läge (2026-12-05) | Betydelse |
|---|---|---|
| `mbp_pv_corrections` | **AV** | Rättelse av provsvar på samma order. Slås på först när Provitalia bekräftat att deras mottagare hanterar `result_corrected` / `correction_declined`, och av användaren själv. |
| `mbp_pq_mode` | **direct** (kön AV) | Telefonkö. `queue` pekar numrets voice_start på kön. Slås på av ägaren i portalen (Telefoni > Telefonkö) och påverkar direkt nya samtal. Inställningar i `mbp_pq_settings`. Tabell `mbp_portal_phone_queue` skapas vid första anropet. Nödläge: välj Direkt i portalen, eller sätt vidarekoppling i 46elks kontrollpanel. Deployad 2026-12-11. |
| `mbp_vivi_settings` (ny, byggd 2026-12-13, ej deployad) | **AV** (saknas = av) | Vivi Care-journalföring för niptonline. `{enabled, tenantId, allowDoctors}`. Slås på av ägaren i Inställningar > Vivi Care efter att Tenant-GUID lagts in. Inga anrop mot Vivi Care förrän dess, och därefter bara när personalen själv loggat in med BankID. Posten signeras inte av portalen, och inget raderas automatiskt. Se `docs/vivi-care-plan.md`. |
| `mbp_pv_tombstones` | kontrollera i databasen | Helt raderade, avbrutna Provitalia-ordrar ger GET 200 `cancelled`+`deleted:true` och POST samma id 409 `order_cancelled`. |
| Provitalia partner-nycklar | produktionsnyckel #6 aktiv, testnyckel #5 finns kvar | Testnyckeln spärras först när Provitalia säger till. Nyckeln visas aldrig i klartext efter skapande. |
| `wp_mbp_cost_prices` (tabell, ny 2026-12-10) | 5 rader | Inköpspris per produkt (exkl. moms) med giltigt-från-datum. Startdata lades in av `tools/deploy-ekonomi.sh` på ägarens begäran: variant 2716 Basic och 3706 Twins Basic 2 800 kr, 2717 Standard 2 900 kr, 2718 Pro och 3707 Twins Pro 4 500 kr, alla från start. Ägaren ändrar via Inställningar > Ekonomi. Mina Blodprover och Provitalia har medvetet inget pris (varierar). Tabellen lämnas kvar vid rollback. |
| `wp_mbp_expenses` (tabell, ny 2026-12-10) | tom vid start | Ägarens egna utgifter (enstaka och återkommande per månad), mjuk radering via `deleted_at`. |
| `mbp_fin_excluded_products` (option) | tom vid start | Produkter som inte räknas i ekonomin (t.ex. testprodukter), satt i Inställningar > Ekonomi. |
| `_mbp_finance_exclude` (order-meta) | ingen order markerad | Order markerad som test av ägare (orderdetaljens meny). Räknas inte i översiktens siffror. |
| `mbp_fin_db_v` (option) | `1` | Schemaversion för de två tabellerna ovan. |
| `wp_mbp_ads_spend` (tabell, ny i fas 3) | tom tills skriptet körts | Google Ads-kostnad per dag och kampanj (öre, SEK), skickas in av Google Ads-skriptet. Skapas av `includes/ads.php`. Tabellen lämnas kvar vid rollback. |
| `mbp_ads_key_hash` (option) | saknas tills ägaren skapar nyckel | SHA-256 av nyckeln som Google Ads-skriptet skickar i rubriken `X-MBP-Ads-Key`. Nyckeln visas en gång i Inställningar > Ekonomi > Google Ads och sparas aldrig i klartext (inte i repot). Utan hash är inläsningen AV. Fel nyckel: 10 försök per IP och 15 min, sedan 429. |
| `mbp_ads_brands` (option) | tom | Kampanj-id → verksamhet (`*` = standard för nya kampanjer, annars niptonline). Ändras i Inställningar > Ekonomi > Google Ads. |
| `mbp_ads_last_ingest`, `mbp_ads_db_v` (options) | – | Senaste inläsning (tid, antal rader) och schemaversion för annonstabellen. |
| `MBP_PROVIO_API_KEY` (konstant i `wp-config.php`, minablodprover.se) | läggs dit före deploy av `deploy-provitalia-klinikdata.sh` | Provio-nyckeln för minablodprovers egen klinikdata (samma Provio-konto som alltid varit minablodprovers). Används bara av `includes/provio-clinics.php`. Aldrig i repot. Backa: ta bort raden; listan på `/provitalia/` visar då senast sparade data. |
| `mbp_provio_data`, `mbp_provio_status` (options, minablodprover.se) | skapas av första synken | Sparade Provio-platser (id → post) och synkstatus (senaste lyckade, antal fel i rad, senaste fel). Nattlig synk via cron `mbp_provio_sync_event`; manuellt: `wp eval 'print_r( mbp_provio_sync() );'`. Vid fel eller om antalet platser rasar behålls gamla listan; mejl efter 3 misslyckade nätter. Öppna endpointen `POST /wp-json/mbp/v1/clinics-near` (60 anrop / 15 min / IP) använder datan. Helt skild från niptonline. |
| `data/se-postcodes.json` (plugin mbp-portal-api, minablodprover.se) | OSM-tabell från 2026-12-18 | Postnummer → plats för "närmaste provtagare". Från 2026-12-18 OpenStreetMap-bearbetning från Provitalia (12 055 postnummer) + GeoNames för resten; innan dess enbart GeoNames, som gav stadens mitt för de flesta storstadspostnummer. Byggs om med `tools/build-se-postcodes.py`. Källhänvisning (OSM/ODbL, GeoNames) i sidfoten på /provitalia/. Niptonlines kopia av tabellen är fortfarande den gamla. |

## Utanför git
- **WordPress/WooCommerce:** produkter, priser, betalningar (WooPayments, Stripe), sidor, Code Snippets, Custom CSS/JS, Elementor-innehåll. `wp-config.php` och alla hemligheter.
- **Uppladdade filer** i `wp-content/uploads` (utom de som jämförs i `tools/live-sync.sh`).
- **galenius.se:** Elementor HTML-widget `6da843e` på sida 7 ("Välj tjänst"-korten). SSH-nyckel `~/.ssh/galenius_portal`.
- **gotavaccin.se:** mu-plugin `disable-blog.php` (blogg avstängd). SSH-nyckel `~/.ssh/gotavaccin`.
- **Server-backuper:** `mbp-backups/` (skapas av deploy-skripten), samt Simply.com:s dagliga backuper av webbplatserna och databasen (bekräftat av ägaren 2026-12-05).
- **Cron/schemalagda jobb** i WordPress (t.ex. nattlig Provio-synk av kliniklistor, avisering, webhook-omförsök).

## Engångsändringar i databasen
- **2026-12-18, personnummer i klartext:** `mbp-pnr-secure` sparade aldrig `billing_personnummer_repeat` medvetet, men WooCommerce gjorde det automatiskt. Rättat i 1.2.0 (`deploy-pnr-klartext.sh`, live-taggen från 2026-12-18 kl. 00:37). Därefter raderades de okrypterade kopiorna med ägarens godkännande: 29 rader `_billing_personnummer_repeat` i `wc_orders_meta` och 2 rader `billing_personnummer_repeat` i `usermeta`. `_mbp_pnr_enc` (119) och `_mbp_pnr_masked` (138) oförändrade. **Går inte att backa** (äldre databasbackuper från Simply innehåller dem tills de gallras). Kontroll efter nästa riktiga order: båda nycklarna ska ha 0 rader.

## Klinikportalen (efter driftsättning, etapp 2)
- **Databas:** fyra nya tabeller (`mbp_clinics`, `mbp_clinic_users`, `mbp_clinic_kits`, `mbp_clinic_audit`) skapas av pluginet vid första sidladdningen; "Kliniken i Strömstad" läggs in. Inga klinikanvändare finns förrän ägaren skapar en i Inställningar > Kliniker. Ingen brytare. Vid rollback lämnas tabellerna kvar (tomma, oanvända).
- **Sida utanför git:** `public_html/klinik/index.html` (= `portal-frontend/dist-klinik/klinik.html`, jämförs av `tools/live-sync.sh`). Delar bundles i `/portal/assets/`.
- **Order-meta:** `_mbp_clinic_id` (klinikval), `_mbp_clinic_kit_id`, `_mbp_clinic_sampled_at/by`.

## Dold norsk kassa på niptonline.se (driftsatt 2026-12-21, kvällen)
- **Sidor i databasen (niptonline.se):** tom förälder `no` (id 109) med barnen `kassa` (id 111, `[niptonline_kassa]`) och `tack` (id 110, `[niptonline_tack]`), alltså `/no/kassa/` och `/no/tack/`. Inte länkade, noindex, utanför sitemapen. Klinik är fast (Salong Inside Out, Östra Klevgatan 7, 452 30 Strömstad; ägaren bekräftade adressen 2026-12-21, tidigare stod Västra Klevgatan 1 från salongens hemsida) och tidbokningshjälp alltid på. Backa: `tools/deploy-norge-kassa.sh rollback <backupmapp> <backupmapp>` med mappen `mbp-backups/norge-kassa-*` från taggen ovan (sidorna hamnar i papperskorgen); se `git tag --list 'live-20261221*'` och serverns `mbp-backups/`.
- **Rabattkod:** WooCommerce-kupong `norge1000` (id 3943, minablodprover.se): fast 1 000 kr, engångs (användningsgräns 1), bara Pro (produkt 2718). Skapad 2026-12-21 på ägarens begäran för den första norska patienten. Backa: ta bort kupongen i WooCommerce.
- **Option `mbp_no_fixed_coupons`** (minablodprover.se): `["norge1000"]`. Godkännandelista för fasta NOK-rabattkoder i norska kassan (procentkoder är alltid tillåtna). Utan listan avvisas fasta kuponger för norska ordrar.
- **Norskt fødselsnummer i svenska kassan:** dold flagga `?fnr=1` på niptonline.se/kassa/ (deploy-skript `tools/deploy-norskt-fnr.sh`). Utan flaggan avvisas 11-siffriga nummer som förut. Backa med skriptets rollback och mappen `mbp-backups/norskt-fnr-*` på båda servrarna.
- **Portalen:** etikett för notistypen `booking_help` (`tools/deploy-portal-notisetikett.sh`, backup `mbp-backups/portal-notisetikett-*`).
- **Returetikett för norska ordrar hos egen klinik (Strömstad):** brickan "PostNord retur" i orderremsan (`tools/deploy-klinik-retur-galenius.sh`). Bokar PostNord Return (tjänst 24) med Galenius Health AB (Gamla vägen 1, 426 77 Västra Frölunda) som avsändare och Life Genomics som mottagare, fakturerad Life Genomics (samma kundnummer som övrig frakt), via den manuella fraktsedelns kod, så den syns i Paket på väg kopplad till ordern. Avsändaren ligger som standard i koden (`returnSender` i `mbp_pn_defaults`), ingen databasändring. Ordern minns etiketterna i metafältet `_mbp_pn_clinic_returns` (JSON, nyast först). Rutt: `/orders/<id>/postnord/clinic-return` (GET läge, POST boka, `confirm`, `again` för en extra). Backa: skriptets `rollback`; skapade etiketter ligger kvar hos PostNord och i Paket på väg.
- **Reservetiketter (samma deploy):** Paket på väg > Reservetiketter bokar 1–20 returetiketter (PostNord Return, Galenius Health AB som avsändare, Life Genomics som mottagare och betalare) i ett svep till en kartong med kit. De markeras med `[reserv]` först i anteckningsfältet i tabellen för paketlistan, varnar aldrig för "retur ej inlämnad" och visar sista giltighetsdag (2 månader från bokning, ägarens uppgift; oanvända etiketter debiteras inte). Utskriftsark med två etiketter per A4.

## Så uppdaterar du
Ändra du en brytare, ett pris eller något annat som bara finns i databasen: skriv det här (vad, när, varför, hur man backar) och committa i samma gren.
