# Landningssidor: Ads-trafik till kassan (branch `feature/landningssidor`, 2026-10-25)

Status: **byggt och verifierat lokalt/via serverns `php`, INTE deployat.** Version 1.38.0 av temat.

## Vad som ändrats (alla filer i `wordpress-theme/niptonline/`)
| Fil | Ändring |
|---|---|
| `landing-components.php` (ny) | Delade komponenter: `niptonline_landing_hero`, `niptonline_landing_prices`, `niptonline_price_block`, `niptonline_steps_section`, `niptonline_guide_box/_section`, `niptonline_faq_section`, `niptonline_landing_cta`, `niptonline_svarstid`, `niptonline_umami_attrs`, `niptonline_is_landing_page` |
| `functions.php` | Version 1.38.0, `require` av komponentfilen, `compact`-rad i `niptonline_packages()`, `niptonline_tier_cards()` med kompakt variant + Umami, `niptonline_no_slots_notice()` med knapp (och `$inline`) |
| `page-vanliga-fragor.php`, `page-nipt-begransningar.php`, `page-privat-nipt.php` | Bara svaret på "förhöjd sannolikhet/avvikande svar" läser nu från `niptonline_text_avvikande_svar()` (samma text som tidigare på `/vanliga-fragor/`) |
| `front-page.php` | Sektionen "Därför väljer kvinnor NIPT" flyttad till strax före "Var analyseras ditt prov" (steg och priser högre upp). Hårdkodade priskort, steg och "Osäker på vilket paket"-ruta ersatta av komponenterna (priser från `niptonline_packages()` enbart) |
| `page-har-finns-vi.php` | Ny ordning, hero med två knappar, ankare `#karta`, kartans knapp borttagen, FAQ + slutknapp |
| `page-nipt-<stad>.php` ×27 | Omskrivna med skript: samma lokala texter, delade komponenter |
| `header.php` | Header-CTA går till `#priser` på landningssidor (annars `/nipt-pris/` som förut) |
| `style.css`, `assets/js/site.js` | Nya regler/skript, scopade. `ATTR-BEGIN…END` och gclid-blocken orörda |

## Beslut jag tagit utan ditt uttryckliga svar (ändra före deploy om du vill annat)
1. Kompaktkortets knapp: full bredd, 46 px (inte bredvid "Visa mer" som i bilden).
2. "Osäker på vilket paket"-rutan (`.nipt-guide`) ligger under stegen på landningssidorna.
3. Umami: snake_case, **utan paketnamn** (`bestall_klick` + `sida`), eftersom sajten medvetet håller paketval borta från Umami.
4. Header-CTA → `#priser` på landningssidor.
5. Svarstiden: bara nya komponenter använder `niptonline_svarstid()`. De ~130 hårdkodade förekomsterna är orörda.
6. Startsidans kort är oförändrade stora (510 px på mobil); ingen trimning gjord.
7. Twin-korten fick egna kompaktrader (se `niptonline_packages()`).
8. Stadssidornas prosa ("Så gör du i X") ligger kvar under kliniklistan som lokal SEO-text. De 5 stegen fanns inte som komponent.
9. Orderbekräftelsen (`mbp-portal-api/.../niptonline-order-email.php:51`) ändrades 2026-10-28 från "Inom 1 arbetsdag, ingen underskrift krävs vid leverans." till "Skickas inom 24 timmar." (ägarbeslut).

## FAQ: inga utkast kvar
- "Är NIPT gratis i [stad]?" är **struken** (ägarbeslut 2026-10-25: villkoren skiljer sig mellan regioner och är för svåra att hålla aktuella).
- "Vad händer vid avvikande svar?" publiceras med **samma ordagranna svar som redan fanns på `/vanliga-fragor/`** (ägarbeslut 2026-10-25: svaren måste stämma överens). Texten ligger nu på ETT ställe, `niptonline_text_avvikande_svar()` i `landing-components.php`, och används av startsidans FAQ (som tidigare hade en avvikande kortversion), landningssidornas FAQ, `/vanliga-fragor/`, `/nipt-begransningar/` och `/privat-nipt/`. Ändras texten ska den ändras där (och medicinskt granskas).
- Utkastmekanismen (`'draft' => true` i `niptonline_faq_items()`, förhandsgranskning med `?visa_utkast=1` som admin) finns kvar men används inte just nu.
- Övriga FAQ-svar är sajtens egna befintliga texter (pris, svarstid, remiss, lediga tider, plus stadens egna frågor).

## Deploy-checklista (när du är vid datorn)
1. `tools/live-sync.sh check` (ska säga ALLT I SYNK). Skiljer något: `pull` först.
2. Backup på servern: kopiera berörda filer till `/var/www/niptonline.se/theme-backups/landningssidor-<datum>/` (hela temat räcker).
3. `scp` (nyckel `~/.ssh/niptonline_portal`): `landing-components.php`, `functions.php`, `front-page.php`, `header.php`, `page-har-finns-vi.php`, `page-vanliga-fragor.php`, `page-nipt-begransningar.php`, `page-privat-nipt.php`, de 27 `page-nipt-*.php` (bara stad-sidorna), `style.css`, `assets/js/site.js`.
4. `php -l` på varje uppladdad fil, sedan `wp w3-total-cache flush all`.
5. Kontrollera `/har-finns-vi/`, `/nipt-stockholm/`, `/nipt-goteborg/`, `/nipt-malmo/`, startsidan på 390 och 1280 px; klicka alla Beställ-knappar (ska gå till `/kassa/?paket=…`).
6. Hämta tillbaka filerna lokalt och kör `live-sync.sh check`; merga sedan grenen till `main`.

## Så verifierades det
Inget PHP finns lokalt. Mallarna kördes med en liten WordPress-stubb via serverns `php` (stdin, ingen skrivning) och den HTML:en granskades automatiskt och med Chrome (390/1280 px): 29 sidor utan PHP-varningar, rätta paket/priser/köplänkar, sektionsordning, FAQ = schema, inga pekytor < 44 px, inget horisontellt överflöd.

## Ändringar efter ägargenomgång (2026-10-25)
- Kartsidans sekundärknapp heter "Till provtagningsställen" (som stadssidorna). Den går fortfarande till kartan (`#karta`); Umami-händelsen heter `till_provtagningsstallen` (egenskapen `sida` skiljer sidorna åt).
- Startsidan: ordningen är nu hero, tre steg, priser och paket, jämför provpaket, "Därför väljer kvinnor NIPT", "Var analyseras ditt prov", resten som förut.
- Kartsektionen har rubriken "Hitta din närmsta klinik" ovanför texten "När ditt provkit har kommit hem …". Knappen "Till provtagningsställen" scrollar till sektionens topp (rubrik + text syns under headern, kartan börjar under texten), inte till kartan själv.
