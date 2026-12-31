# MBP Portal: regler för alla sessioner (läs detta först)

Repot innehåller koden för minablodprover.se, niptonline.se och personalportalen (plugin `mbp-portal-api`, `niptonline-checkout`, temat, React-portalen i `portal-frontend`). **Det som ligger live är sanningen och är beslutat. Det får aldrig gå förlorat.** Riktiga patienter använder det. Svara på svenska, informell ton.

## Gyllene regler
1. **Main ska alltid vara identisk med live.** Kontrolleras av `tools/drift-check.sh` (läser bara, ca 15 s). Den som ser drift stoppar och säger till.
2. **Redigera aldrig i main-ytan** (`mbp-portal/`). Varje session skapar sin egen arbetsyta och gren: `tools/new-session.sh <ämne>` ger `../mbp-<ämne>` på grenen `feat/<ämne>`. Då kan ingen leverera någon annans halvfärdiga arbete.
3. **Deploya bara via `tools/ship.sh <deploy-skript>`.** Den kräver committad kod, att grenen har senaste main, att live == main, tar ett lås (en deploy i taget), kör skriptet, kontrollerar att live == grenen, fast-forwardar main, taggar `live-<datum-tid>` och skriver en markör på servern. **GitHub uppdateras manuellt av användaren** (beslut 2026-12-05: ingen full diskåtkomst till bash, så inget bakgrundsjobb; Claude Codes auto-läge blockerar pushar från sessioner). **Därför gäller: avsluta varje leverans/bygge med exakta kommandon som användaren klistrar in i Terminal**, t.ex. `cd "/Users/borair/Desktop/MBP Portal/mbp-portal" && git push origin main` och, efter en deploy, `git push origin <live-taggen>` (skriv ut det riktiga taggnamnet). Kontrollera efteråt med `git ls-remote origin` att GitHub matchar. `tools/ship.sh --no-deploy` slår bara ihop docs/verktyg/tester som inte ska ut. **`ship.sh` kör `tools/run-all-tests.sh` (alla tester, ca 15 s) före varje deploy och stoppar om något är rött.** Nya tester läggs i `tools/run-php-tests.sh` (PHP) eller `tools/run-all-tests.sh`.
4. **Committa före deploy.** Bygg frontend, committa `portal-frontend/dist/index.html` och källan, kör sedan ship. (`dist/assets/` är ignorerad, bundles byggs om från källan och finns kvar på servern.)
5. **Ingen deploy utan backup och återställning.** Nya deploy-skript kopierar `tools/deploy-klocka-sms.sh` som mall: backup på servern, `php -l`, kontroll före/efter, automatisk rollback. De behöver inte längre hårdkoda md5 (ship har redan kontrollerat live == main).
6. **Rör aldrig live-data för att "testa".** Databas, patientordrar, brytare (`mbp_pv_corrections` är PÅ och ska förbli på, Provitalia är live sedan 2026-12-13; slå aldrig av den utan uttrycklig begäran) och Provitalia-API:t ändras bara på uttrycklig begäran. Flera deployer har fått 429 av upprepade anrop mot partner-API:t: varje anrop utan nyckel mot `/partner/*` räknas som felförsök per IP (10 på 15 min ger 429, och skriptet rullar då tillbaka en frisk deploy). **Skicka därför aldrig anrop utan nyckel mot `/partner/*` i en kontroll.** Använd `mbp_partner_guard` från `tools/lib-health.sh` (frågar WordPress på servern om rutten finns och kräver partner-nyckel, ingen räknare berörs). `tests/git-workflow/test_no_partner_probes.sh` fångar nya skript som gör fel.
7. **Hemligheter och personuppgifter hör inte hemma i repot** (`.secrets/`, `.env*`, nycklar, samtyckes-PDF:er, personnummer). `.githooks/pre-commit` spärrar de vanligaste. Aktivera i ny klon: `git config core.hooksPath .githooks`.
8. **Radera inget oåterkalleligt** (filer, grenar, arbetsytor, server) utan att först titta på det och be användaren om OK. `tools/end-session.sh <ämne>` städar bara levererade sessioner.

## Arbetsgång
```
tools/new-session.sh sms-mall        # egen arbetsyta + gren
cd ../mbp-sms-mall
... ändra, testa (tools/run-php-tests.sh, npm run build i portal-frontend) ...
git add … && git commit
tools/ship.sh tools/deploy-mitt-skript.sh     # eller: tools/ship.sh --no-deploy
tools/end-session.sh sms-mall
```
Går något fel mitt i: skriptet återställer själv och slår inte ihop något. Ta aldrig bort låset för hand om du inte sett att processen är död.

## Om drift upptäcks (live skiljer sig från main)
Något ändrades på servern utan git (eller en deploy slogs inte ihop). Gör inte en vanlig deploy ovanpå. `tools/new-session.sh drift-<datum>`, `tools/live-sync.sh pull` i den arbetsytan, granska `git diff`, committa ("Synk från live: …"), `tools/ship.sh --no-deploy`. Fråga användaren om något ser oväntat ut.

## Sådant som inte finns i git (se docs/live-state.md)
Databas och WordPress-inställningar, WooCommerce, Code Snippets/Elementor, `wp-config.php`, uppladdade filer, galenius.se och gotavaccin.se. Dokumentera brytare och engångsändringar där, och för in dem i `docs/live-state.md` när de görs.

## Verktyg (alla i `tools/`)
`live-sync.sh` (check/pull live↔lokalt) · `drift-check.sh` · `new-session.sh` · `ship.sh` · `end-session.sh` · `session-status.sh` (körs automatiskt vid sessionsstart) · `lib-health.sh` (delade hälsokontroller för deploy-skript, t.ex. `mbp_partner_guard`) · `run-php-tests.sh` (PHP-tester körs på servern i en tillfällig katalog) · `stage-local.sh` (lokal staging av niptonline-temat/pluginet; **stagea alltid ändringar där före deploy**, ägarens önskan 2026-12-20; täcker inte MBP/portalen, se `docs/staging-lokal.md`) · `auto-push.sh` + `launchd/se.mbp.auto-push.plist` (byggt men EJ i bruk, kräver full diskåtkomst; används bara om projektet flyttas från Skrivbordet), `launchd/se.mbp.drift-check.plist` (valfri daglig drift-kontroll). Tester för arbetsflödet: `bash tests/git-workflow/test_workflow.sh`.
Bakgrund och beslut: `docs/teknisk-arkitektur.md` §11, `docs/live-state.md`.
