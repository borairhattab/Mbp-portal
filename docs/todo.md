# To-do (MBP Portal)

Enda platsen för vad som är öppet. Klart = ta bort raden (historiken finns i git och i `docs/live-state.md`). Senast rensad 2026-12-16.

## Högst prioritet
- **VIKTIGT: utforska hur reservnummer fungerar i Giddir och LabPortalen (ägaren 2026-12-20).** Gäller norska patienter. Ta reda på hur ett reservnummer skapas och anges och om remiss går att skicka på det i båda systemen. Provsvaret är **inte** beroende av remissen: i Doctors Portalen anges bara provkit-ID och personnummer, men personnumret kan ha ett annat format än det svenska. Doctors Portalen är klar (ägaren 2026-12-20): lösenordet till svarsmejlet läggs in för hand utan formatkrav, så både svenskt och norskt nummer fungerar. Vid bygget: norska texter ska ange 11 siffror (svenska säger "10 siffror utan bindestreck"), och Doctors-skriptet (`tools/doctors-portal-fyll-i.user.js`) lämnar födelsedatum tomt för ett 11-siffrigt nummer.

## Att bygga / utreda
- **Ekonomi-dashboard:** fas 4 och 5 återstår (fas 1–3 är deployade). Plan: `docs/dashboard-plan.md`.
- **Tillval i niptonline-kassan:** analystillval, blodprovssvar-PDF och betald Digital gender reveal. Kartlagt, ej byggt. Väntar på Provio, priser och start-OK.
- **Ta bort Google Ads-CSV-exporten** (`mbp-ads-conversions`, kortet i Inställningar). Beslutat 2026-12-13: vi rapporterar inget till Google. Väntar på ägarens OK till deploy.
- **niptonline.no + klinikportal (Strömstad):** spec för godkännande i `docs/norge-klinik-plan.md` (norska ordrar i egen flik, klinikinloggning, provkit tilldelade kliniken, fødselsnummer som reservnummer). Klinikportalen (etapp 2) byggd 2026-12-21 men inte utlagd, se `docs/norge-klinik-plan.md`. Kassa/hemsida inte byggda. Väntar på ägarens svar på de öppna frågorna längst ner i specen. **Tillägg 2026-12-19:** även niptonline.dk (Danmark, EU) planeras; .no/.dk byggs som kopior av niptonline.se första året, hosting-lösning avgörs inom året, sidbeslut och teknisk inventering i `docs/niptonline-marknader-no-dk.md`.
- **niptonline.no, kassan och flödet efter köpet (2026-12-20):** plan för godkännande i `docs/norge-kassa-plan.md`. Inget byggt. Väntar på ägarens svar på frågorna i avsnitt 1. Beslutat: norska ordrar får förled NOR.
- **Villkor och policy för Strömstad (ägaren 2026-12-21, tas på slutet tillsammans med köpvillkor och integritetspolicy):** (1) Strömstad fakturerar för varje genomförd provtagning, även när analysen inte kan ge resultat och patienten får pengarna tillbaka (då faktureras vi inte av Life Genomics, men provtagaren tar betalt för sin tjänst ändå). (2) Uteblir patienten från provtagningen: avgörs senare, möjligen en uteblivningsavgift som dras från det patienten betalat. (3) Fakturaunderlaget per månad (antal provtagna) ska kunna tas ut ur portalen; rapport byggs i fliken Kliniker.
- **Leveranslöftet "provkit skickas inom 24 timmar" för Norge och Danmark (2026-12-20):** svenska sidor behåller det (ägarens besked). Ta ställning senare till vad som ska gälla för niptonline.no och niptonline.dk, innan de öppnar. Gäller norska kopian (`wordpress-theme/niptonline-no`), en kommande dansk kopia och orderbekräftelsen från MBP (`mbp-portal-api/templates/emails/niptonline-order-email.php`), som delas mellan marknaderna.
- **niptonline.no, Kontakt-sidan (2026-12-20):** redigera med korrekta adresser och korrekt information när det är dags. Nu står de svenska e-postadresserna (info@/dpo@niptonline.se) och "svar inom 24 timmar alla dagar", oförändrat från svenska sidan.
- **Redesign av minablodprover.se:** plan i `docs/redesign-plan.md`, ej påbörjad (re-skin på Blocksy/Elementor, inkl. snippet-/CSS-granskning).
- **Telefonkön:** röstklippet för "maxtid" saknas (övriga klipp är live).

## Beslut som väntar på ägaren
- **VIKTIGT: data kvar efter "Avsluta ärende".** HD, personnummer, kunduppgifter, meddelanden och kön-PDF raderas aldrig på niptonline-ordrar. Beslut om radering/gallring saknas.
- **Gallring av chattmeddelanden** (`mbp_portal_messages`): inget raderas idag, reglerna är obestämda. Loggar sparas tills vidare för evigt (beslut 2026-11-26).
- **Integritetspolicy niptonline.se (NÄSTA, Vivi Care är klart 2026-12-16):** textförslag med de ändringar vi diskuterat finns i `docs/integritetspolicy-ny-text-2026-12-16.md` (bygger på genomgången i `docs/integritetspolicy-uppdatering-2026-12.md`). Inget publicerat. Kvar: ägaren beslutar lagringstiderna (se filen), Google Ads-CSV-exporten tas bort först (se ovan), bekräfta biträdesavtal med 46elks och om Vivi Care själva notifierar patienter, DPO läser, gallring byggs, sedan publiceras sidan.
- **niptonline AI-synlighet:** geoblocken stänger ute ChatGPT-/Claude-bottar, FAQ-/medicinsk schema och llms.txt saknas. Inget ändrat, beslut om bottar väntar.

## På vänt
- **Danmark (niptonline.dk) / nordisk expansion:** underlag finns, ej utrett vidare. Norge i andra hand. Ägarens underlag (2026-11-28): `docs/niptonline-expansion-underlag.md`. Norge: underlagets avsnitt om norska hinder gäller inte upplägget med vård i Sverige (ägarens besked 2026-12-20, svensk lag gäller).
