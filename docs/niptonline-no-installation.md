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
- Inga andra plugin: ingen W3 Total Cache, ingen IP Location Block (Norge är ändå tillåtet), cookie-samtycke (Complianz) behöver beslutas före lansering.

## Lokalt före servern
`tools/stage-local.sh start nolite` bygger exakt denna avskalade sajt lokalt; `check nolite` går igenom sidorna (2026-12-26: 22 av 22 ok, 0 döda länkar, 0 PHP-fel).

## Öppna punkter före lansering
Språkgranskning av norsktalande; villkor, personvern och informasjonskapsler (skrivs sist); cookie-samtycke; Klarna i Stripes testläge; Umami-id för NO; norska startsidans text och kassan granskas i staging; IP-baserad döljning av svenska priser och flaggor på svenska sajten byggs sist.
