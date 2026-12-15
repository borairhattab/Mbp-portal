# To-do (MBP Portal)

Enda platsen för vad som är öppet. Klart = ta bort raden (historiken finns i git och i `docs/live-state.md`). Senast rensad 2026-12-13.

## Att bygga / utreda
- **Ekonomi-dashboard:** fas 4 och 5 återstår (fas 1–3 är deployade). Plan: `docs/dashboard-plan.md`.
- **Tillval i niptonline-kassan:** analystillval, blodprovssvar-PDF och betald Digital gender reveal. Kartlagt, ej byggt. Väntar på Provio, priser och start-OK.
- **Vivi Care (DEPLOYAD 2026-12-14, brytaren AV, tagg live-20261215-2132 (senaste; rubrik Nipt journal; signerar direkt vid inskick + redigerbar hälsodeklarationstext; hälsodeklarationens person har företräde; 2026-12-15 steg efter provsvar: Journalför låg risk / hög risk med standardtexter, hög risk har lucka ___ som måste fyllas i)).** Kvar: ägaren lägger in Tenant-GUID och slår på i Inställningar > Vivi Care; fråga Vivi Care om de skickar notiser till nya patienter och om patienten ser posterna på Mina sidor; riktig test med testpatient (hennes OK, posten kan inte raderas); kontrollera hur posterna ser ut i Vivi. Senare: autosignering, ev. PDF-bilaga (om Vivi har rutt), gallring av SMS-/samtalslogg/meddelanden, sedan ny integritetspolicy. Plan: `docs/vivi-care-plan.md`.
- **Ta bort Google Ads-CSV-exporten** (`mbp-ads-conversions`, kortet i Inställningar). Beslutat 2026-12-13: vi rapporterar inget till Google. Väntar på ägarens OK till deploy.
- **Redesign av minablodprover.se:** plan i `docs/redesign-plan.md`, ej påbörjad (re-skin på Blocksy/Elementor, inkl. snippet-/CSS-granskning).
- **Telefonkön:** röstklippet för "maxtid" saknas (övriga klipp är live).

## Beslut som väntar på ägaren
- **VIKTIGT: data kvar efter "Avsluta ärende".** HD, personnummer, kunduppgifter, meddelanden och kön-PDF raderas aldrig på niptonline-ordrar. Beslut om radering/gallring saknas.
- **Gallring av chattmeddelanden** (`mbp_portal_messages`): inget raderas idag, reglerna är obestämda. Loggar sparas tills vidare för evigt (beslut 2026-11-26).
- **Integritetspolicy niptonline.se (SKJUTEN tills Vivi Care är på plats, beslut 2026-12-13):** genomgång och textutkast finns i `docs/integritetspolicy-uppdatering-2026-12.md` (SMS/46elks, telefonkö, PostNord, kön-PDF/delbar länk, remiss, lagringstider). Skrivs om efter Vivi Care. Kvar: bekräfta biträdesavtal med 46elks, DPO läser. Life Genomics = gemensamt ansvariga (art. 26), stämmer redan i texten.
- **niptonline AI-synlighet:** geoblocken stänger ute ChatGPT-/Claude-bottar, FAQ-/medicinsk schema och llms.txt saknas. Inget ändrat, beslut om bottar väntar.

## På vänt
- **Danmark (niptonline.dk) / nordisk expansion:** underlag finns, ej utrett vidare. Norge i andra hand.
