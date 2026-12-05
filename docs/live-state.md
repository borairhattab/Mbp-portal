# Live-läge som inte finns i git

Git täcker kod (plugins, tema, mu-plugins, portalens frontend, utvalda filer). Allt nedan ligger i databasen eller på servern och måste dokumenteras här när det ändras. Uppdatera filen i samma leverans som ändringen.

## Brytare och inställningar (databas, `wp_options` m.m.)
| Namn | Läge (2026-12-05) | Betydelse |
|---|---|---|
| `mbp_pv_corrections` | **AV** | Rättelse av provsvar på samma order. Slås på först när Provitalia bekräftat att deras mottagare hanterar `result_corrected` / `correction_declined`, och av användaren själv. |
| `mbp_pv_tombstones` | kontrollera i databasen | Helt raderade, avbrutna Provitalia-ordrar ger GET 200 `cancelled`+`deleted:true` och POST samma id 409 `order_cancelled`. |
| Provitalia partner-nycklar | produktionsnyckel #6 aktiv, testnyckel #5 finns kvar | Testnyckeln spärras först när Provitalia säger till. Nyckeln visas aldrig i klartext efter skapande. |

## Utanför git
- **WordPress/WooCommerce:** produkter, priser, betalningar (WooPayments, Stripe), sidor, Code Snippets, Custom CSS/JS, Elementor-innehåll. `wp-config.php` och alla hemligheter.
- **Uppladdade filer** i `wp-content/uploads` (utom de som jämförs i `tools/live-sync.sh`).
- **galenius.se:** Elementor HTML-widget `6da843e` på sida 7 ("Välj tjänst"-korten). SSH-nyckel `~/.ssh/galenius_portal`.
- **gotavaccin.se:** mu-plugin `disable-blog.php` (blogg avstängd). SSH-nyckel `~/.ssh/gotavaccin`.
- **Server-backuper:** `mbp-backups/` (skapas av deploy-skripten), samt Simply.com:s dagliga backuper av webbplatserna och databasen (bekräftat av ägaren 2026-12-05).
- **Cron/schemalagda jobb** i WordPress (t.ex. nattlig Provio-synk av kliniklistor, avisering, webhook-omförsök).

## Så uppdaterar du
Ändra du en brytare, ett pris eller något annat som bara finns i databasen: skriv det här (vad, när, varför, hur man backar) och committa i samma gren.
