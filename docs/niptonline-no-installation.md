# Norska sajten på niptonline.se/no/: installation (plan, 2026-12-26)

Beslut: egen WordPress i en mapp på samma webbhotell, avskalad (21 sidor), noindex tills lansering. Hela sajten kommer när niptonline.no finns.
Undersökt 2026-12-26 (skrivskyddat) på niptonline.se: Apache + mod_rewrite, PHP 8.5, WP-CLI 2.12, 199 GB ledigt, DB-användaren har ALL PRIVILEGES på databasen (annat tabellprefix går bra, ingen ny databas behövs). Test med en tillfällig mapp (`no-teststub`) visade att en egen `index.php` och `.htaccess` i undermapp serveras utan att svenska sajten kapar den.

## Viktigt om namnet /no/
Svenska sajten har dolda sidor `/no/`, `/no/kassa/` och `/no/tack/` (id 109–111) som används av den dolda norska kassan. En riktig mapp `/no/` tar över de adresserna. Därför: bygg och testa i en mapp med annat namn (förslag `no-ny`) och flytta till `/no/` vid övergången. Vid övergången läggs 109–111 i papperskorgen, `?fnr=1`-undantaget tas bort, kupongen `norge1000` och `mbp_no_fixed_coupons` städas.

## Innehåll
- Tema: `wordpress-theme/niptonline-no` (tillgångarna är symlänkar till svenska temat: kopiera med `cp -RL`).
- Plugin: `wordpress-plugin/niptonline-checkout` (samma som svenska sajten; marknad styrs av konstanter i wp-config).
- Sidor: `tools/no-install/seed-pages.php` (22 sidor; idempotent; sätter noindex = `blog_public` 0). Lista: se filen. Måste vara lika med `niptonline_lite_pages()` i temats functions.php.
- wp-config i den nya installationen (egen fil, eget tabellprefix, egna salter): `NIPTCO_MARKET` = 'NO', `NIPTONLINE_LITE` = true, backend-nyckel (samma hemlighet som svenska sajten använder, kopieras på servern, aldrig via chatten/repot), `NIPTCO_STROMSTAD_ADDRESS`. Admin-lösenordet väljer ägaren själv.
- Inga andra plugin än Complianz: ingen W3 Total Cache, ingen IP Location Block (Norge är ändå tillåtet).
- **Cookie-samtycke (beslut 2026-12-26): Complianz GRATIS installeras i den nya installationen**, region EU (täcker Norge), banner på norska. Skälen: samma cookie-bild som svenska sajten (Umami Cloud är cookielöst, UTM i sessionStorage, Stripe-cookies i kassan bedöms nödvändiga), 22 sidor ryms inom gratisversionens skanning (första 50 sidorna; bannern är inte sidbegränsad). Inställningarna (ca 95) görs om för hand. Gratis ger bara cookie policy; personvern och villkor skrivs av oss. Att kontrollera vid installationen: om norska finns bland banner/dokumentspråken i gratisversionen, att samtyckescookien delas med svenska sajten (samma domän), att skanningen ser Stripe/Umami. Premium kräver licens per installation (en enkelsajtslicens kan inte aktiveras flera gånger på samma domän): bara aktuellt vid uppgradering, fråga Complianz support då.

## Lokalt före servern
`tools/stage-local.sh start nolite` bygger exakt denna avskalade sajt lokalt; `check nolite` går igenom sidorna (2026-12-26: 22 av 22 ok, 0 döda länkar, 0 PHP-fel).

## Öppna punkter före lansering
Språkgranskning av norsktalande; villkor, personvern och informasjonskapsler (skrivs sist); cookie-samtycke (se ovan, Complianz gratis); Klarna i Stripes testläge; Umami-id för NO; norska startsidans text och kassan granskas i staging; IP-baserad döljning av svenska priser och flaggor på svenska sajten byggs sist.

## Installationsskriptet (förberett 2026-12-26, ej körd)
`tools/deploy-no-install.sh check|deploy|rollback <backupmapp>`, körs via `tools/ship.sh`. Serverdelarna ligger i `tools/no-install/` (`remote-install.sh`, `remote-rollback.sh`, `seed-pages.php`).
- **Check** (läsläge): kontrollerar lokalt (php -l, bara avsedd plugin-ändring) och på servern (mappen `no-ny` och tabeller `no_%` saknas, 8 konfigurationsrader finns, kärnans checksummor, disk, utgångsläge, partner-guard).
- **Deploy**: backup av svenska `templates/kassa-no.php`, byter den (bokningshjälp förbockad), bygger paket (tema med länkar uppslagna, plugin utan `_backups`), skapar `public_html/no-ny` med markör, kopierar kärnfiler, skriver ny `wp-config.php` (databasuppgifter, Stripe-PK och Provio-nyckel kopieras utan att skrivas ut, nya salter, prefix `no_`, `NIPTCO_MARKET=NO`, `NIPTONLINE_LITE`), egen `.htaccess`, `wp core install` med slumpat engångslösenord (visas/sparas aldrig), aktiverar tema + checkout-plugin, skapar de 22 sidorna, kopierar Provio-kliniklistan. Complianz kopieras men aktiveras inte. Efterkontroller: alla sidor 200, noindex, NOK, inga SEK/BankID, kliniklistan, svenska sajterna oförändrade. Vid fel: automatisk återställning.
- **Rollback**: tar bara bort mappen (om markören finns) och tabeller som börjar med `no_`, och återställer `kassa-no.php`.
- Efter deploy: ägaren sätter eget admin-lösenord i sin egen Terminal (kommandot skrivs ut av skriptet). `tools/live-sync.sh` jämför nya sajtens tema och plugin mot grenen; vid flytt till `/no/` ändras sökvägen där.

## Lanseringsdagen: ett kommando (uppdaterat 2026-12-31)
`NO_LAUNCH_CONFIRM=lansera tools/ship.sh tools/deploy-norge-lansering.sh` kör steg 0 (norska temat till no-ny, så att hreflang nb-NO finns och flytten känner igen den nya sajten) och stegen 2, 2b och 3 nedan i ett svep (flytten, fnr-undantaget bort, flaggor/prisdöljning). Skälet: kördes de som tre separata ship-körningar skulle `ship` efter den första konstatera att live inte matchar grenen (svenska temats flaggor är inte deployade än), stanna utan att uppdatera main, och nästa körning stoppa på drift-kontrollen. `tools/deploy-norge-lansering.sh check` är läsläge (kör flytten och fnr-steget; steg 3 vägrar före flytten med flit). Återställning: `tools/deploy-norge-lansering.sh rollback <backupmapp flytten> <backupmapp lanseringen> <tidsstämpel fnr>` (skrivs ut i slutet). URL-namnen är de norska (se `docs/no-url-namn.md`).

## Lanseringsdagen (norska sajten på /no/) – ordning
Byggt och provat lokalt 2026-12-28, EJ deployat. Svenska sajtens delar kör först när `/no/` är den nya norska sajten.
1. Norska byggsajten (`public_html/no-ny`) klar: språkgranskning, Complianz, juridiska sidor, Klarna-test (norskt konto), ev. bokningslänk.
2. Flytta `no-ny` → `no`: `NO_LAUNCH_CONFIRM=lansera tools/ship.sh tools/deploy-no-cutover.sh` (check körs först utan flaggan). Gör backup (wp-config, .htaccess, DB-dump av `no_`-tabeller, sidstatus), byter mapp, `.htaccess`/wp-config, `wp search-replace`, `blog_public=1`, sidorna 109–111 till papperskorgen; auto-rollback vid fel, manuellt `rollback <backupmapp>`. `tools/live-sync.sh` och `tools/deploy-no-theme.sh` följer `/no/` efteråt. Granska kupong `norge1000` (`mbp_no_fixed_coupons`).
2b. Ta bort `?fnr=1`-undantaget på svenska kassan: `tools/ship.sh tools/deploy-se-fnr-bort.sh` (JS på niptonline.se + PHP på minablodprover.se, backup och rollback). Kör efter cutover.
3. Därefter `tools/ship.sh tools/deploy-se-norge-lansering.sh`: flaggor (svensk/norsk/brittisk) i växlaren, prisdöljning för norska IP, hreflang nb-NO, `/ar/` tas ur växlare och hreflang och sätts till utkast. Skriptet vägrar köra om `/no/` inte är nya norska sajten, om sidcachen är på eller om landsuppslaget inte fungerar. Rollback återställer även `/ar/`-statusen.
4. Norska temat får ett ömsesidigt hreflang på startsidan (sv/x-default mot niptonline.se). Ligger redan i temat och går ut med nästa temauppladdning.
- Prisdöljningen (`wordpress-theme/niptonline/geo-no.php`): bara utloggade besökare med norsk IP (IP Location Block, lokal databas). Våra paketpriser byts mot länken "se norske priser", en smal ruta överst länkar till norska sajten. Kassa, tack och patientsidor berörs inte. JSON-LD-priser (osynliga) lämnas. Test lokalt: header `X-Test-Country: NO` (bara när `WP_ENVIRONMENT_TYPE=local`).
- Observera: en svensk besökare som reser i Norge ser också länken i stället för priserna (kassan visar dem som vanligt).
