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
- `nipt-pris`, omskriven för Norge (2026-12-20). **Preliminära priser i NOK (ägaren):** Basic 5 290, Standard 5 990, Pro 7 490; tvillingpaketen satta lika (Twins Basic 5 290, Twins Pro 7 490, mitt antagande). Kassan (WooCommerce) behöver samma priser när den byggs. Frakt: ingen avgift (ägaren 2026-12-21 och 2026-12-26). Kit hem till Norge betalar vi; Strömstad hämtas på kliniken. Alla 200 NOK-texter i temat borttagna 2026-12-26. "Innen 24 timer" står kvar.
- `privat-nipt`, omskriven (2026-12-20) till jämförelse Norge/Sverige. Norska regler för privat NIPT enligt [Helsenorge](https://www.helsenorge.no/undersokelse-og-behandling/fosterdiagnostikk/) och [Helsedirektoratets godkännandekrav](https://www.helsedirektoratet.no/lov-og-forskrift/bioteknologi/fosterdiagnostikk/fosterdiagnostikk-informasjon-om-regelverk-virksomhetsgodkjenning-og-oversikt-over-godkjente-virksomheter) (april 2026): godkänd verksamhet, bara trisomi 13/18/21, inget kön, från 10+0 efter ultraljud, ingen remiss. Kontrollera uppgifterna igen före lansering.
- `nipt-barnets-kon` (2026-12-20): översatt och anpassad. Avsnittet om reglerna säger att NIPT i Norge vanligtvis inte ska användas för könsbesked men att det är tillåtet när provet tas i Sverige.
- `om-oss` (2026-12-20): översatt och anpassad. Borttaget: "ingen resa till en storstadsklinik", rådet om vårdcentral och att läkaren skickar remiss (ersatt med stöd i kontakten med vården på hemorten). Ny sektion om utökat NIPT ("En kort reise til Sverige").
- **Portallänken (ägaren 2026-12-20):** norska kunder får länken redan i orderbekräftelsemejlet. Sidorna säger det nu; **måste byggas** i beställnings- och mejlflödet.
- `vanliga-fragor` (2026-12-20): skriven om på norska med egen sektion "NIPT i Sverige for norske kvinner". KUB, Sverigespecifikt och dubbletter borttagna.
- `kontakt` (2026-12-20): akutnummer 116 117 / 113. E-post info@/dpo@niptonline.se och "svar inom 24 timmar alla dagar" behålls tills ägaren säger annat.
- `har-finns-vi`, omskriven för Norge (2026-12-20): kort för Strömstad ovanför kartan, övriga kliniker i kartan med kit hemskickat. Kliniken är Ancis BodyMind (Trollhättan, filial i Strömstad på måndagar), Salong Inside Out, Östra Klevgatan ([Bokadirekt](https://www.bokadirekt.se/places/bodymind-8272)). **Saknas:** gatunummer och bokning för NIPT i Strömstad. Själva Provio-kartan är på svenska (extern widget).
- `sa-gar-det-till`, omskriven för Norge (2026-12-20): bestill og betal (kort eller Klarna), velg klinikk, blodprøve, svar. Patienten väljer klinik; Strömstad kräver inget kit hem, övriga får kit hemskickat och lämnar provet hos PostNord i Sverige (ägaren). Klinikvalet för norska kunder är inte byggt, frakt/tull för kit till Norge är olöst. Alla patienter, även i Strömstad, lämnar själva in provet hos PostNord i Sverige (ägaren).
- Faktakollen ("Faktasjekken"): index, ordlistan och de 19 syndromsidorna
- Delade block: förtroenderad, paketkort och paketbyte, "allt ingår", labbrutan, kliniklistornas rubriker, landningssidornas hero, steg, guide, FAQ och avslutande knapp

Därmed är hela grupp A i `niptonline-marknader-no-dk.md` (rak översättning) klar.

## Inte översatt än (fortfarande svenska)
Sidan `nipt-eller-kub` är borttagen i NO (ägaren 2026-12-20): KUB är ersatt av NIPT i det offentliga utbudet ([Bioteknologirådet](https://bioteknologiradet.no/temaer/fosterdiagnostikk/)). Skapa inte WordPress-sidan på den norska sajten.

KUB nämns inte på den norska sajten (ägaren 2026-12-20), inte heller jämförelsen "70 ganger" mot traditionell screening. Gäller även `vanliga-fragor` när den översätts.

Grupp B är klar. Grupp C (jurist/DPO): `kopvillkor`, `integritetspolicy`, cookiepolicy.

När `har-finns-vi` översätts: dess lokala FAQ-frågor måste börja likadant som prefixen i `niptonline_faq_items()` ("Hva koster NIPT", "Hvor raskt får jeg svar", "Trenger jeg henvisning"), annars visas frågor dubbelt.

## Kontrolleras före publicering (`NO-SJEKK` i koden)
1. **Kit och leverans för Norge:** "vi skickar provkitet inom 24 timmar" och meningen i patientportalen om mejlet när kitet skickats. Strömstad lämnar kitet på kliniken, och post till Norge har tull.
2. **Jämförande påståenden** ("12 gånger färre falska provsvar") mot norska marknadsföringsregler för hälsotjänster.
3. **E-postadress:** sidorna pekar på info@niptonline.se.
4. **NOK-priser** saknas. Produktschemat är avstängt och prissidorna är oöversatta.
5. **Cookiepolicy, integritetspolicy och köpvillkor** skrivs för Norge med jurist/DPO.
6. **Språkgranskning** av en person med norska som modersmål, helst med medicinsk bakgrund.
7. **Norsk lag: avgjort.** Ägarens besked 2026-12-20: det är konstaterat att norska kvinnor får söka vård utomlands, och då gäller reglerna i landet där vården ges. Norska kvinnor kan därför köpa svenskanalyserad NIPT av svensk vårdgivare utan andra begränsningar än dem i svensk lag.
8. **Faktasjekken:** svenska patientföreningar och 1177 är ersatta med generella formuleringar och Helsenorge. Lägg in verifierade norska organisationer. Statistiken från Socialstyrelsen gäller Sverige.
9. **Sidtitlar i WordPress** (databasen) för syndromsidorna måste vara norska på den riktiga sajten; titel och beskrivning byggs av dem.
10. **Priser visas i SEK** i väntan på NOK-priser.

## Beslut som behövs
- **Webbadresser.** Sidorna har kvar svenska adresser (`/nipt-vecka-10/`, `/sa-gar-det-till/`). Norska adresser (till exempel `/nipt-uke-10/`) är bättre för SEO, men bör bestämmas **före lansering**: byte efteråt kräver omdirigeringar. Byts de måste mallfilnamn och interna länkar ändras.
- **Kassan och patientsidan** ligger i pluginet `niptonline-checkout`, som är **delat med niptonline.se**. De kan inte översättas på plats. Antingen språkstöd i pluginet (svenska oförändrad som standard) eller en norsk kopia. Språkstöd rekommenderas, eftersom en kopia måste hållas i synk med alla framtida rättningar.
- **Patientresans texter i MBP-backend** (mejl, SMS, hälsodeklaration, PDF:er) är inte inventerade.

## Sektionen "Hvorfor NIPT i Sverige?" (startsidan, 2026-12-20)

Ägarens budskap: utökat NIPT är inte tillåtet för gravida i allmänhet i Norge, men kan lagligt tas hos svensk, registrerad vårdgivare med provtagning i Sverige.

- Belägg: [Bioteknologirådet 2022](https://www.bioteknologiradet.no/filarkiv/2022/09/2022-09-26-Uttalelse-fra-Bioteknologiradet_Fosterdiagnostikk-i-utlandet-og-personvern-AA-4.pdf) (fler analyser än trisomi 13/18/21 kräver departementets godkännande; gravida reser till Sverige och Danmark), [bioteknologiloven § 1-2](https://lovdata.no/dokument/NL/lov/2003-12-05-100) (lagen gäller i Norge).
- Sidan bygger nu på [patientrörlighetsdirektivet 2011/24/EU](https://eur-lex.europa.eu/legal-content/SV/TXT/?uri=CELEX:32011L0024) (skäl 19, art. 4: behandlingslandets lagstiftning), [i kraft i Norge 2015](https://snl.no/pasientrettighetsdirektivet). Meningen om bioteknologiloven är borttagen från sidan.
- Inget uttalande hittat där norska myndigheter uttryckligen *tillåter* det. Sidan påstår därför inte det i någon myndighets namn.

## Ordvalg (besluttet 2026-12-20)

- Ikke bruk «privat» om NIPT på den norske siden. Skriv «NIPT» / «NIPT i Norge eller i Sverige». Gjelder også sidene som gjenstår å oversette. «Privateide» om laboratoriet (eierskap) står.

## Status NO-SJEKK (2026-12-30)
Stängda: 24-timmarslöftet (= kitet skickas inom 24 h), e-postadress (info@niptonline.se), jämförande påståendet "12 ganger" (ersatt med labbets egen formulering, spesifisitet över 99,9 %), toll och Klarna (ägaren: lösta), patientorganisationer (inga fler). Kvar: produktdata/schema.org (`functions.php`, görs efter lansering), språkgranskning av norsk person, jurist/DPO på personvern och köpvillkor.
