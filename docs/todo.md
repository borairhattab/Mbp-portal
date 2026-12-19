# To-do (MBP Portal)

Enda platsen för vad som är öppet. Klart = ta bort raden (historiken finns i git och i `docs/live-state.md`). Senast rensad 2026-12-16.

## Att bygga / utreda
- **Ekonomi-dashboard:** fas 4 och 5 återstår (fas 1–3 är deployade). Plan: `docs/dashboard-plan.md`.
- **Tillval i niptonline-kassan:** analystillval, blodprovssvar-PDF och betald Digital gender reveal. Kartlagt, ej byggt. Väntar på Provio, priser och start-OK.
- **Ta bort Google Ads-CSV-exporten** (`mbp-ads-conversions`, kortet i Inställningar). Beslutat 2026-12-13: vi rapporterar inget till Google. Väntar på ägarens OK till deploy.
- **niptonline.no + klinikportal (Strömstad):** spec för godkännande i `docs/norge-klinik-plan.md` (norska ordrar i egen flik, klinikinloggning, provkit tilldelade kliniken, fødselsnummer som reservnummer). Inget byggt. Väntar på ägarens svar på de öppna frågorna längst ner i specen. **Tillägg 2026-12-19:** även niptonline.dk (Danmark, EU) planeras; .no/.dk byggs som kopior av niptonline.se första året, hosting-lösning avgörs inom året, sidbeslut och teknisk inventering i `docs/niptonline-marknader-no-dk.md`.
- **Löftet "provkit skickas inom 24 timmar" för dem som inte får kit skickat (2026-12-20):** se över före niptonline.no öppnar och före Strömstad-valet på niptonline.se (kliniken har kiten på lager). Står i temat (`functions.php`, `landing-components.php`, ortssidor, `sa-gar-det-till`, `nipt-vecka-10`, `nipt-pris`, `privat-nipt`, `kopvillkor` m.fl., även `niptonline-no` på grenen `feat/niptonline-no`) och i orderbekräftelsen (`mbp-portal-api/templates/emails/niptonline-order-email.php`). Sök på "24 timmar", "24 timer", "24 hours".
- **Redesign av minablodprover.se:** plan i `docs/redesign-plan.md`, ej påbörjad (re-skin på Blocksy/Elementor, inkl. snippet-/CSS-granskning).
- **Telefonkön:** röstklippet för "maxtid" saknas (övriga klipp är live).

## Beslut som väntar på ägaren
- **VIKTIGT: data kvar efter "Avsluta ärende".** HD, personnummer, kunduppgifter, meddelanden och kön-PDF raderas aldrig på niptonline-ordrar. Beslut om radering/gallring saknas.
- **Gallring av chattmeddelanden** (`mbp_portal_messages`): inget raderas idag, reglerna är obestämda. Loggar sparas tills vidare för evigt (beslut 2026-11-26).
- **Integritetspolicy niptonline.se (NÄSTA, Vivi Care är klart 2026-12-16):** textförslag med de ändringar vi diskuterat finns i `docs/integritetspolicy-ny-text-2026-12-16.md` (bygger på genomgången i `docs/integritetspolicy-uppdatering-2026-12.md`). Inget publicerat. Kvar: ägaren beslutar lagringstiderna (se filen), Google Ads-CSV-exporten tas bort först (se ovan), bekräfta biträdesavtal med 46elks och om Vivi Care själva notifierar patienter, DPO läser, gallring byggs, sedan publiceras sidan.
- **niptonline AI-synlighet:** geoblocken stänger ute ChatGPT-/Claude-bottar, FAQ-/medicinsk schema och llms.txt saknas. Inget ändrat, beslut om bottar väntar.

## På vänt
- **Danmark (niptonline.dk) / nordisk expansion:** underlag finns, ej utrett vidare. Norge i andra hand.
