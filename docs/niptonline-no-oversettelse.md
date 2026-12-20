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
- Startsidan (hero, FAQ, paketjämförelse, kort; vårdcentral-rådet är ersatt med "hjelper vi deg")
- `nipt-vecka-10`, `nipt-tillforlitlighet`, `patientportalen`, `om-nipt`, `nipt-begransningar`, `nipt-tvillingar`, `jamfor-provpaket`, `var-analyseras-ditt-prov` (med titel, beskrivning och FAQ-schema)
- Faktakollen ("Faktasjekken"): index, ordlistan och de 19 syndromsidorna
- Delade block: förtroenderad, paketkort och paketbyte, "allt ingår", labbrutan, kliniklistornas rubriker, landningssidornas hero, steg, guide, FAQ och avslutande knapp

Därmed är hela grupp A i `niptonline-marknader-no-dk.md` (rak översättning) klar.

## Inte översatt än (fortfarande svenska)
Grupp B, som kräver omskrivna stycken för Norge: `nipt-pris`, `nipt-barnets-kon`, `nipt-eller-kub`, `privat-nipt`, `om-oss`, `kontakt`, `vanliga-fragor`, `sa-gar-det-till`, `har-finns-vi`. Grupp C (jurist/DPO): `kopvillkor`, `integritetspolicy`, cookiepolicy.

När `har-finns-vi` översätts: dess lokala FAQ-frågor måste börja likadant som prefixen i `niptonline_faq_items()` ("Hva koster NIPT", "Hvor raskt får jeg svar", "Trenger jeg henvisning"), annars visas frågor dubbelt.

## Kontrolleras före publicering (`NO-SJEKK` i koden)
1. **Kit och leverans för Norge:** "vi skickar provkitet inom 24 timmar" och meningen i patientportalen om mejlet när kitet skickats. Strömstad lämnar kitet på kliniken, och post till Norge har tull.
2. **Jämförande påståenden** ("12 gånger färre falska provsvar", "70 gånger färre än KUB") mot norska marknadsföringsregler för hälsotjänster.
3. **E-postadress:** sidorna pekar på info@niptonline.se.
4. **NOK-priser** saknas. Produktschemat är avstängt och prissidorna är oöversatta.
5. **Cookiepolicy, integritetspolicy och köpvillkor** skrivs för Norge med jurist/DPO.
6. **Språkgranskning** av en person med norska som modersmål, helst med medicinsk bakgrund.
7. **Norsk bioteknologilag (inte utrett om den träffar oss).** § 4-5 förbjuder att upplysa om fostrets kön före svangerskapsuke 12, och privata virksomheter som tilbyr fosterdiagnostikk (även bara NIPT) måste ha godkjenning från Helsedirektoratet (§ 7-1). Sidorna och paketkorten lovar könsbestämning, och vecka 10+0. Vården ges i Sverige av svensk vårdgivare; om lagen ändå gäller marknadsföring och besked till norska patienter måste en jurist avgöra **före lansering**. Källa: [Helsedirektoratet](https://www.helsedirektoratet.no/lov-og-forskrift/bioteknologi/fosterdiagnostikk/fosterdiagnostikk-informasjon-om-regelverk-virksomhetsgodkjenning-og-oversikt-over-godkjente-virksomheter). Lovtexten är inte kontrollerad direkt på Lovdata.
8. **Faktasjekken:** svenska patientföreningar och 1177 är ersatta med generella formuleringar och Helsenorge. Lägg in verifierade norska organisationer. Statistiken från Socialstyrelsen gäller Sverige.
9. **Sidtitlar i WordPress** (databasen) för syndromsidorna måste vara norska på den riktiga sajten; titel och beskrivning byggs av dem.
10. **Priser visas i SEK** i väntan på NOK-priser.

## Beslut som behövs
- **Webbadresser.** Sidorna har kvar svenska adresser (`/nipt-vecka-10/`, `/sa-gar-det-till/`). Norska adresser (till exempel `/nipt-uke-10/`) är bättre för SEO, men bör bestämmas **före lansering**: byte efteråt kräver omdirigeringar. Byts de måste mallfilnamn och interna länkar ändras.
- **Kassan och patientsidan** ligger i pluginet `niptonline-checkout`, som är **delat med niptonline.se**. De kan inte översättas på plats. Antingen språkstöd i pluginet (svenska oförändrad som standard) eller en norsk kopia. Språkstöd rekommenderas, eftersom en kopia måste hållas i synk med alla framtida rättningar.
- **Patientresans texter i MBP-backend** (mejl, SMS, hälsodeklaration, PDF:er) är inte inventerade.
