# minablodprover.se — designbyte (lagrad för senare)

Status: **Diskussion klar, inget påbörjat.** Sparad 2026-08-07. Använd den här filen som utgångspunkt när arbetet ska starta.

## Mål

Förnya minablodprover.se:s visuella design ("designspråk") — **samma text som redan finns, samma logga**, men ny känsla (färger, typografi, komponentstil). Design tas fram tillsammans i Claude (mockuper i Artifacts) innan något rörs på skarpa sajten.

## Plattform

WordPress + **Elementor** (sidbyggare) + temat **Blocksy**, gratisversioner av båda. WooCommerce för butiken. Kassaflödet (inkl. `mbp-tack-giddir`-pluginet och varukorgsfixen) är redan byggt och ska inte påverkas.

## Inventering av befintlig anpassad kod (gjord 2026-08-07, läsande — inget ändrat)

Ägaren har kringgått Elementor/Blocksy-betalfunktioner med egen CSS och kodsnuttar. Kartlagt via SSH:

### `custom-css-js`-pluginet — 7 block, alla aktiva
Ren visuell CSS/JS (rundade knappar, sticky header, produktbildlayout, kassa-utseende). Inget funktionellt gömt — säkert att ersätta helt.

### `code-snippets`-pluginet — 56 st totalt, 33 aktiva, 23 vilande/avstängda
Delar upp sig i tre grupper:

1. **Funktionellt kritiska — måste hanteras varsamt, inte bara omstajlas:**
   - **"Personnummer i kassan"** (snippet-id 28) — lägger till/validerar personnummerfälten i kassan, visar maskerat i orderadmin. Hänger ihop med hela PNR-krypteringspipelinen. **Får inte tappas bort vid ett designbyte.**
   - **"Side Cart Drawer"** (snippet-id 7) — egenbyggd utfällbar varukorg, en egen liten applikation, inte bara CSS.

2. **Ren kassa/produktlist-styling** — brittig (mycket `!important` mot specifika klasser, inte variabelbaserad), men ofarlig att ersätta om det görs medvetet.

3. **Produktbeskrivningarna (~20 st "Kortkod X"-snuttar, en per provpaket) — goda nyheter:** alla delar samma designsystem via CSS-variabler definierade centralt i EN snutt ("CSS för alla produkt short codes", id 37, `--mbp2-*`-variabler). En ny design för alla 20 produktbeskrivningar kan troligen nås genom att bara uppdatera variablerna på **ett** ställe — texten/strukturen i de enskilda snuttarna rörs inte. (En av snuttarna är namngiven "(Claude)" — verkar redan vara systematiskt uppbyggt av en tidigare session.)

23 snuttar är avstängda/vilande (bl.a. en BankID-callback, en "tvinga betalknapp") — historisk kod, ingen brådska, kan städas bort senare.

## Beslut: re-skinna på befintlig plattform, INTE bygga ett eget tema

Övervägde ett helt eget tema (rent kalkylerat utifrån vad vi designar), men avrådde efter avvägning:

- Ett eget tema kräver att WooCommerce (kassa, kundvagn, produktarkiv, mitt-konto) byggs om från grunden — Blocksy löser redan allt detta.
- Sidornas innehåll sitter i Elementors egen JSON-struktur — konverteras inte automatiskt, måste byggas om sida för sida manuellt (en innehålls-migrering ovanpå designjobbet).
- De funktionellt kritiska snuttarna (personnummerfält, varukorgslåda) är stylade mot Blocksys HTML-struktur — ett nytt tema genererar annan HTML, så de måste byggas om mot ny struktur oavsett.
- Större blast radius på en skarp, intäktsgenererande butik (kassa/betalning/GDPR/spårning måste verifieras samtidigt istället för sida för sida).

**Vald väg:** behåll Blocksy + Elementor som motor, men ersätt ALL gammal lapp-på-lapp-CSS med **en enda, genomtänkt stilfil** byggd direkt från den nya designen — inte en försiktig justering av det gamla. De funktionellt kritiska bitarna byggs om rent mot den nya designen som en medveten del av jobbet.

## Föreslagen process (när vi startar)

1. **Designutforskning i Artifacts** — riktig text + riktig logga, 2–3 förslag på ny riktning, helt riskfritt (rör inte sajten).
2. **Destillera vald riktning till designtokens** (färger, typsnitt, mellanrum, komponentstil).
3. **Implementation, i ordning efter risk:**
   - Produktbeskrivningarna (snabbt — central variabeluppdatering, se ovan).
   - Blocksys globala inställningar (färger/typsnitt/containerbredder).
   - Kassa/produktlist-CSS — medveten genomskrivning, inte radering (hårdkodat, inte variabelbaserat idag).
   - Personnummerfält + varukorgslåda — byggs om rent mot ny design, funktionen (validering, WooCommerce-hooks) rörs inte.
4. **Gradvis utrullning** — startsida + en nyckelsida först, verifiera kassa/GDPR/spårning fortfarande fungerar, sedan resten.

## Öppna frågor innan start
- Finns en bra logotyp-fil (vektor/hög upplösning) att utgå från, utöver kopian som redan används i personalportalen?
- Referenser/inspiration ägaren gillar, eller ska jag föreslå distinkta riktningar att välja mellan?
