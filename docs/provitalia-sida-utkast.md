# Utkast: sidan minablodprover.se/provitalia/ (för patienter hos Provitalia)

UTKAST för godkännande. Inget är byggt i WordPress. Texten är skriven för patienten.

## Syfte och regler
- En egen, samvarumärkt "Här finns vi"-sida för Provitalias patienter. Provitalia länkar dit från Mitt Provitalia och från sitt mejl när remissen är skickad.
- Bara Provitalia. Inga andra partners, ingen butik.
- Patienten kontaktar **Provitalia via Mitt Provitalia**. Provitalia kontaktar oss vid behov. Inga kontaktuppgifter till oss på sidan.
- Ingen patientuppgift i adressen. Ingen order- eller patientspecifik information på sidan.

## Sidans innehåll

**Huvud:** logotyp Mina Blodprover + texten "i samarbete med" + logotyp Provitalia. Ingen shopmeny, ingen varukorg, inga paket eller priser.

**Rubrik:** Här finns vi – provtagning för dig som är patient hos Provitalia

**Inledning:**
Din läkare på Provitalia har beställt blodprov åt dig. Remissen har skickats digitalt och är kopplad till ditt personnummer. Du behöver inte ta med något papper.

**Så går det till**
1. **Välj provtagare.** Du väljer själv vilken provtagare du vill gå till. Hitta en nära dig på kartan nedan.
2. **Kolla om du behöver boka tid.** Vissa provtagare tar emot utan tidsbokning (drop-in), andra kräver tidsbokning. Kontrollera det noga innan du åker.
3. **Ta med giltig legitimation.** Utan legitimation kan provet inte tas.
4. **Kom fastande.** Proverna ska tas fastande, helst på morgonen.

**Karta** (Provio, samma samling som på Här finns vi; adresser, öppettider och uppgift om drop-in eller tidsbokning).

**Efter provtagningen**
Ditt provsvar går till Provitalia. Din läkare går igenom det, och du får besked via Mitt Provitalia.

**Frågor?**
Kontakta Provitalia via Mitt Provitalia. Har du frågor om din behandling eller ditt provsvar skriver du till din läkare där.

**Sidfot:** Mina Blodprover är en del av Galenius Health AB, registrerad vårdgivare hos Inspektionen för vård och omsorg (IVO). Länkar till integritetspolicy och cookiepolicy.

## Skiss
```
┌──────────────────────────────────────────────┐
│  [Mina Blodprover]   i samarbete med   [Provitalia] │
├──────────────────────────────────────────────┤
│  Här finns vi – provtagning för dig som är   │
│  patient hos Provitalia                      │
│                                              │
│  Din läkare på Provitalia har beställt …     │
│                                              │
│  1  Välj provtagare                          │
│  2  Kolla om du behöver boka tid             │
│  3  Ta med giltig legitimation               │
│  4  Kom fastande                             │
│                                              │
│  ┌────────────── Provio-karta ─────────────┐ │
│  │                                         │ │
│  └─────────────────────────────────────────┘ │
│                                              │
│  Efter provtagningen …                       │
│  Frågor? Kontakta Provitalia via Mitt …      │
├──────────────────────────────────────────────┤
│  Galenius Health AB · IVO · Integritet       │
└──────────────────────────────────────────────┘
```

## Hur jag skulle bygga den (efter ditt "kör")
- Ny sida i WordPress med adressen `/provitalia/`, i en renare mall utan butikens meny och varukorg.
- Dold för sökmotorer (noindex) och borttagen ur sajtkartan, som de dolda Provitalia-produkterna.
- Ingen annonsspårning på sidan. Samtyckesbannern följer sajtens vanliga regler.
- Samma Provio-karta som på Här finns vi (`data-collection="galenius"`).
- Provitalias logotyp läggs in först när de godkänt den.

## Det som kvarstår
- Provitalias logotyp och deras ok.
- Ditt godkännande av texten, särskilt punkt 4 (fastande). Jag har bara använt det som redan står i paketets patientinstruktion och inte lagt till något om vatten eller medicin.
- Att Provitalia faktiskt har "Mitt Provitalia" i drift för frågor (deras patientsteg är enligt dem inte klara än).
