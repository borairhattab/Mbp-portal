# To-do (MBP Portal)

Enda platsen för vad som är öppet. Klart = ta bort raden (historiken finns i git och i `docs/live-state.md`). Senast rensad 2026-12-13.

## Att bygga / utreda
- **Ekonomi-dashboard:** fas 4 och 5 återstår (fas 1–3 är deployade). Plan: `docs/dashboard-plan.md`.
- **Tillval i niptonline-kassan:** analystillval, blodprovssvar-PDF och betald Digital gender reveal. Kartlagt, ej byggt. Väntar på Provio, priser och start-OK.
- **Journalföring i Vivi Care:** tillagd 2026-12-11, inget utrett.
- **Redesign av minablodprover.se:** plan i `docs/redesign-plan.md`, ej påbörjad (re-skin på Blocksy/Elementor, inkl. snippet-/CSS-granskning).
- **Telefonkön:** röstklipp för "maxtid" och "ej uppringning" saknas (övriga 7 klipp är live).

## Beslut som väntar på ägaren
- **VIKTIGT: data kvar efter "Avsluta ärende".** HD, personnummer, kunduppgifter, meddelanden och kön-PDF raderas aldrig på niptonline-ordrar. Beslut om radering/gallring saknas.
- **Gallring av chattmeddelanden** (`mbp_portal_messages`): inget raderas idag, reglerna är obestämda. Loggar sparas tills vidare för evigt (beslut 2026-11-26).
- **Integritetspolicy för SMS/telefoni:** policyn nämner inte SMS/46elks. Textförslag klart. Väntar på DPO, lagringstid för SMS-logg och biträdesavtal med 46elks.
- **niptonline AI-synlighet:** geoblocken stänger ute ChatGPT-/Claude-bottar, FAQ-/medicinsk schema och llms.txt saknas. Inget ändrat, beslut om bottar väntar.

## På vänt
- **Danmark (niptonline.dk) / nordisk expansion:** underlag finns, ej utrett vidare. Norge i andra hand.
