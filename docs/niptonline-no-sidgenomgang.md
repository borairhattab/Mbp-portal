# niptonline.no: vad som måste justeras på de nio kvarvarande sidorna

Genomgång 2026-12-20 av de svenska texterna, mot `norge-klinik-plan.md`. **Gjort sedan dess:** Så går det till är omskriven. **Beslut 1 (ägaren 2026-12-20):** både Strömstad och övriga kliniker erbjuds; kit skickas hem till alla utom Strömstadspatienter.

## Beslut som styr texterna (ägaren)

1. **Vid lansering: bara Strömstad, eller även övriga svenska kliniker?** Med bara Strömstad hämtar patienten inget kit hem (kitet finns på kliniken): inget 24-timmarslöfte, ingen egen inlämning hos PostNord, ingen karta. Med övriga kliniker krävs två flöden och kit skickat till Norge (frakt och tull olöst). Rekommendation: bara Strömstad.
2. **Betalning (BESLUTAT 2026-12-20):** kort eller Klarna, samma Stripe-konto som den svenska verksamheten. Klarna kräver att norska kunder debiteras i **NOK** ([Stripes Klarna-villkor](https://docs.stripe.com/payments/klarna), gränsöverskridande betalningar i kundens valuta), så priserna måste sättas i NOK. Klarna ska också slås på i Stripe. Vipps är inte byggt.
3. **Förhöjd sannolikhet (ägaren 2026-12-20, preliminärt):** vi går igenom svaret i ett läkarmöte och stöttar patienten i nästa steg i kontakten med vårdgivare på hemorten. Lova inte remiss: det är inte klarlagt om den får skickas till norska vårdgivare.
4. **Sidan NIPT eller KUB:** det norska offentliga erbjudandet är tidig ultraljud och NIPT, inte KUB (min uppfattning om KUB, inte kontrollerad). Rekommendation: gör om till "offentligt tilbud eller privat NIPT".

## Fakta om Norge (webbsökning 2026-12-20)

- Alla gravida erbjuds gratis tidig ultraljud i vecka 11–14.
- NIPT för trisomi 13, 18 och 21 är gratis för den som är 35 år eller äldre vid termin, eller har annan indikation. Källorna skiljer sig något om just 35-årsgränsen.
- Källor: [Helsedirektoratet om NIPT](https://www.helsedirektoratet.no/lov-og-forskrift/bioteknologi/fosterdiagnostikk/informasjon-om-fosterdiagnostikk-til-helsepersonell-i-svangerskapsomsorgen-i-den-kommunale-helse-og-omsorgstjenesten/non-invasiv-prenatal-test-nipt-for-trisomi-13-18-og-21/generelt), [tidig ultraljud](https://www.helsedirektoratet.no/lov-og-forskrift/bioteknologi/fosterdiagnostikk/informasjon-om-fosterdiagnostikk-til-helsepersonell-i-svangerskapsomsorgen-i-den-kommunale-helse-og-omsorgstjenesten/tidlig-ultralyd-svangerskapsuke-uke-11-0--13-6-/generelt).

## Ändras oavsett besluten

- "Oavsett var du bor", "ingen resa till en storstadsklinik", "även på mindre orter": stryks. Norska patienter måste resa till Sverige.
- "Din vårdcentral kan hjälpa till med provtagningen": stryks.
- Svenska regioner, ålderserbjudande och "gratis via regionen": ersätts med de norska reglerna ovan.
- **Akuta besvär:** "1177 Vårdguiden eller 112" blir "legevakt 116 117 eller nødnummer 113". 112 går till polisen i Norge.
- Svenska Downföreningen: norsk organisation (kontrolleras) eller allmän formulering.
- "Barnmorska" och "mödravård": "jordmor" och "svangerskapsomsorgen" (i Norge följer ofta även fastlegen).
- "Helt tillåtet i Sverige" (barnets kön): skrivs som att undersökningen görs i Sverige, enligt svensk lag, där det är tillåtet.
- Priser visas i SEK. E-post är info@niptonline.se tills en norsk finns.

## Sida för sida

| Sida | Kan översättas rakt | Måste skrivas om | Beror på beslut |
|---|---|---|---|
| Så går det till | Analys och svar | Alla fyra stegen (kit hem, Swish, 160 platser Ystad–Kiruna, inlämning hos PostNord) | 1, 2 |
| Priser | Vad paketen skiljer, ultraljud ingår inte, nytt prov vid inkonklusivt | "Provkitet kommer hem … där du bor", "gratis via region", Klarna, länken till jämförelsesidan (finns inte i NO) | 1, 2 |
| Vanliga frågor (ca 60 frågor) | Medicinska frågor om testet, trisomier, IVF, fetal fraktion | Betalning, provkit, provtagning, kostnad, regioner, KUB-frågorna, Downföreningen, "Fosterdiagnostik i Sverige" | 1–4 |
| Här finns vi | Inledning om drop-in (vid flera kliniker) | Hela sidan. Strömstad finns inte i Provio-kartan och behöver ett eget kort med adress, resväg och bokning | 1 |
| Om oss | IVO, Swedac, Life Genomics, egen läkare | Huvudbudskapet om tillgänglighet och hela "digitala modellen" | 1 |
| Kontakt | Patientportalen, bolagsuppgifter, dataskyddsombud | Akutnummer, länken i kit-mejlet, svarstid inom 24 timmar (bekräfta att den gäller) | 1 |
| Privat NIPT | Ingen remiss, samma metod | "Tre vanliga skäl": skrivs om efter norska regler (under 35, fler avvikelser, från vecka 10) | 1 |
| NIPT eller KUB | Tabellens mätvärden | Offentligt erbjudande, region- och ålderstexterna, KUB:s roll | 4 |
| Barnets kön | Hur det går till, tvillingar | Avsnittet "Fullt tillåtet i Sverige" | |

## Redan översatta sidor som påverkas av beslut 1

Startsidan, om-nipt, vecka 10, patientportalen, tvillingar, labbsidan och paketkorten säger "over 140 prøvetakingssteder" och att prøvesettet sendes hjem. Väljs bara Strömstad måste de justeras.

## Sett på den svenska sajten (inte norskt)

`page-vanliga-fragor.php`, frågan "Vad kan man upptäcka med NIPT?": säger att 22q11.2 analyseras "mot en extra kostnad", medan Pro-paketet enligt övriga sidor inkluderar det bland 92 syndrom. Bör rättas om ingen tilläggskostnad finns.
