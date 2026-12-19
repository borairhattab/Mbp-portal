# Norsk temakopia (`wordpress-theme/niptonline-no`): läge och öppna punkter

Påbörjad 2026-12-20. **Inget är deployat någonstans.** Arbetet ligger på grenen `feat/niptonline-no` och slås inte ihop med main förrän det finns en norsk sajt att deploya till (main ska vara identisk med live).

Prova lokalt: `tools/stage-local.sh start no`, sedan `check no` (sidor, döda länkar, PHP-varningar). Se `docs/staging-lokal.md`.

## Uppbyggnad
- Kod är en kopia av `niptonline`. Bilder, video, typsnitt och kit-rutor är symlänkar till originalet (`assets/`), så de dubbleras inte. **Ett framtida deploy-skript måste följa symlänkarna** (till exempel `tar -h`).
- 33 svenskspecifika sidor finns inte i kopian: 29 ortssidor, `jamforelse`, `prismatchning`, `en`, `ar`.
- Borttaget i NO: prismatchning (ruta, rad i paketkorten, FAQ-frågor), svenska ortslistor på `har-finns-vi`, Umami (inget norskt id), hreflang, produktschema med SEK, nattlig Provio-synk (körs bara på .se).
- `lang="nb-NO"`. Bokmål, du-form.

## Översatt
- Header, meny, footer
- `nipt-vecka-10`, `nipt-tillforlitlighet`, `patientportalen` (inklusive titel, beskrivning och FAQ-schema)

## Inte översatt än (fortfarande svenska)
Startsidan, `om-nipt`, `nipt-begransningar`, `nipt-tvillingar`, Faktakollen (index + 19), `jamfor-provpaket`, `var-analyseras-ditt-prov`, `om-oss`, `kontakt`, `nipt-pris`, `nipt-barnets-kon`, `nipt-eller-kub`, `privat-nipt`, `vanliga-fragor`, `sa-gar-det-till`, `har-finns-vi`, `kopvillkor`, `integritetspolicy`. Delade block i `functions.php` och `landing-components.php` (förtroenderad, paketkort, "ingår"-block, labbblock).

## Kontrolleras före publicering (`NO-SJEKK` i koden)
1. **Kit och leverans för Norge:** "vi skickar provkitet inom 24 timmar" och meningen i patientportalen om mejlet när kitet skickats. Strömstad lämnar kitet på kliniken, och post till Norge har tull.
2. **Jämförande påståenden** ("12 gånger färre falska provsvar", "70 gånger färre än KUB") mot norska marknadsföringsregler för hälsotjänster.
3. **E-postadress:** sidorna pekar på info@niptonline.se.
4. **NOK-priser** saknas. Produktschemat är avstängt och prissidorna är oöversatta.
5. **Cookiepolicy, integritetspolicy och köpvillkor** skrivs för Norge med jurist/DPO.
6. **Språkgranskning** av en person med norska som modersmål, helst med medicinsk bakgrund.

## Beslut som behövs
- **Webbadresser.** Sidorna har kvar svenska adresser (`/nipt-vecka-10/`, `/sa-gar-det-till/`). Norska adresser (till exempel `/nipt-uke-10/`) är bättre för SEO, men bör bestämmas **före lansering**: byte efteråt kräver omdirigeringar. Byts de måste mallfilnamn och interna länkar ändras.
- **Kassan och patientsidan** ligger i pluginet `niptonline-checkout`, som är **delat med niptonline.se**. De kan inte översättas på plats. Antingen språkstöd i pluginet (svenska oförändrad som standard) eller en norsk kopia. Språkstöd rekommenderas, eftersom en kopia måste hållas i synk med alla framtida rättningar.
- **Patientresans texter i MBP-backend** (mejl, SMS, hälsodeklaration, PDF:er) är inte inventerade.
