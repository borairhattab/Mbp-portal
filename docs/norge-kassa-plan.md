# niptonline.no: plan för kassan och flödet efter köpet

Status: **etapp 1 (grunden) utlagd 2026-12-20, etapp 2 (klinikportalen) utlagd 2026-12-21, etapp 4a (mejl, SMS, orderbekräftelse på norska) utlagd 2026-12-21. Etapp 4b (patientsidan + hälsodeklarationen på norska) utlagd 2026-12-21. Etapp 3 (kassan) byggd 2026-12-21 på grenen feat/norge-kassa, ej utlagd. Etapp 5 inte påbörjad.** Kvar i etapp 1: Vivi Care-journalen tar fortfarande inte emot 11 siffror (brytaren är av; fråga Vivi vad de vill ha). Skriven 2026-12-20. Bygger på `norge-klinik-plan.md` (klinikportalen) och besluten därefter. Där de skiljer sig gäller den här.

## 1. Det här behöver du bestämma

| # | Fråga | Mitt förslag |
|---|---|---|
| 1 | Ska vi öppna med bara Strömstad tills kitfrakten till Norge är löst? | **Beslutat 2026-12-20:** nej, båda valen öppnas från start. Kit kan skickas till Norge; det är en kostnadsfråga, inget hinder. |
| 2 | Klinikportalen för Strömstad före eller efter lansering? Specen satte den först. | **Beslutat 2026-12-20:** före. Allt byggs klart innan lansering, det är ingen brådska. Klinikportalen byggs med inloggning från början. |
| 3 | Behövs remiss i Giddir/LabPortalen för Strömstadpatienter? | Vet inte. Kolla samtidigt med reservnumren. |
| 4 | Vilket språk skriver läkaren på, och vem granskar de norska texterna? | En norskspråkig granskar allt före lansering. |
| 5 | Vilken avsändare ska mejlen ha? | info@niptonline.no, med egen brevlåda. |
| 6 | Vad ska norska ordrar heta i portalen? Svenska niptonline-ordrar har redan förled **NO** (NiptOnline). | **Beslutat 2026-12-20:** **NOR** för norska ordrar (till exempel NOR2831), plus 🇳🇴. Svenska niptonline-ordrar heter fortsatt NO. |

## 2. Förslaget i korthet

- **Samma kassa och samma backend som niptonline.se.** Ingen kopia av kod. niptonline.no får samma plugin med en inställning för marknad (språk, valuta, adresser).
- **Ordern är en vanlig niptonline-order med ett nytt fält, marknad = NO.** Då fungerar hälsodeklaration, patientsida, leverans av svar, könsavslöjande och meddelanden utan att byggas om. Samma fält kan senare bära DK.
- **niptonline.se ska se ut och bete sig exakt som idag.** Allt nytt slår bara till när marknaden är NO.

## 3. Kassan

| Del | Förslag |
|---|---|
| Priser | Basic 5 290, Standard 5 990, Pro 7 490 NOK. Tvillingpaketen lika med Basic och Pro (mitt antagande). Preliminära. |
| Betalning | Kort och Klarna i NOK, samma Stripe-konto. Klarna provas i Stripes testläge innan vi lovar det. |
| Klinikval | Före betalning: **Kliniken i Strömstad** (klart på kliniken, 0 NOK) eller **annan klinik** (kit hemskickat, 200 NOK): först stad, sedan klinik. |
| Strömstad | Skriv tydligt att provtagningen bara sker på måndagar, och länka till bokningen. |
| Personnummer | Fødselsnummer (11 siffror) och D-nummer. Fel kontrollsiffra ger en varning, inte stopp. |
| Adress och mobil | Norskt postnummer (4 siffror). +47 läggs till automatiskt. |
| Rabattkoder | Bara procentkoder. Koder med fast belopp är i svenska kronor. |
| Villkor | Norska köpvillkor och integritetspolicy (jurist/DPO). |

Kliniklistan med städer hämtas från niptonline.se, enligt beslutet att synken bara körs där.

## 4. Efter köpet

| Steg | Strömstad | Annan klinik |
|---|---|---|
| Direkt vid betalning | Orderbekräftelse på norska **med portallänk** | Samma |
| Kit | Finns på kliniken. Inget "kitet är skickat"-mejl. | Personalen skapar fraktsedel för hand hos PostNord, sedan "kitet är på väg". |
| Patienten | Hälsodeklaration, bokar tid | Hälsodeklaration, tar med kitet till kliniken |
| Provet | Tas på kliniken, patienten postar det i Sverige | Samma |
| Provkit-ID | Sjuksköterskan väljer i klinikportalen | Personalen registrerar före utskick |
| Svaret | Patientportalen. Vid förhöjd sannolikhet läkarmöte och stöd i kontakten med vården hemma. | Samma |

Återbetalning görs i NOK via Stripe som idag. **Byt paket** stängs av för norska ordrar tills vidare, eftersom den bara räknar i svenska kronor.

**Returen är löst (ägaren 2026-12-20):** kliniken får fraktsedlar och fraktpåsar för returen.

**Klinikportalen (ägaren 2026-12-20, flödet diskuteras fortfarande):**

- **Klinikportalen visar bara patienter som valt Kliniken i Strömstad** (ägaren 2026-12-20). Väljer patienten en annan klinik syns ordern bara i personalportalen, i fliken för norska ordrar, och Strömstad får inga uppgifter om patienten. Spärren ska sitta på servern, så att klinikinloggningen inte kan hämta andra ordrar. Strömstadpatienter syns på båda ställena. Byter personalen klinik på en order följer synligheten med.
- Hälsodeklarationen är **obligatorisk före provtagning**, och en **läkare behöver titta på flera delar av den** innan provet tas (inte bara frågan om heparin). Läkarna granskar alltid direkt när den kommer in, så det behövs **ingen godkänn-knapp**. Klinikportalen visar bara om den är ifylld.
- Norska patienter får **SMS om hälsodeklarationen direkt vid orderbekräftelsen** (svenska får det när kitet skickas).
- **Ingen synk av bokade tider** (ägaren 2026-12-20): tiden är inte så viktig så länge hälsodeklarationen är ifylld. Bokningen ligger kvar i Bokadirekt, där Ancis ser sina tider. Inga webhooks, ingen vidarebefordran av mejl och inget extra steg för patienten. Provtagningstiden registreras när kitet skannas.
- **Ni ska notifieras när kliniken registrerar en provtagning** (ägaren 2026-12-20). Samma som när en patient rapporterar själv: klockan i personalportalen och ett mejl, **inget SMS**. Ångrar kliniken registreringen ska även det synas i klockan.
- **Saknas hälsodeklarationen vid besöket** kan kliniken skicka den på nytt från patientens sida (SMS och mejl), så att patienten fyller i den på plats och besöket inte går förlorat (ägaren 2026-12-20). **Ingen extra notis** utöver den vanliga när en hälsodeklaration fylls i (klockan och mejl), och **kliniken väntar inte på läkarens klartecken** (ägaren 2026-12-20).
- **Provkit-ID väljs genom att skanna eller ur en rullista** med klinikens oanvända kit (ägaren 2026-12-20), för den som sitter vid dator eller inte vill skanna.
- **Inloggning (beslutat):** sidan med användarnamn och lösenord har ett val mellan **SMS-kod** och **authenticator**, som måste göras innan "Logga in" går att trycka. Nästa steg är ett fält för den 6-siffriga koden.

## 5. Hittat i koden: det som stoppar norska patienter idag

Läst i koden, inte provkört.

1. **Kassan** godkänner bara svenskt personnummer och sätter landet till Sverige.
2. **Hälsodeklarationen** kräver svenskt personnummer. En norsk patient kan inte skicka in den, och utan den går provtagningen inte att rapportera.
3. **Provsvar och könsavslöjande** kan inte öppnas, eftersom kontrollen kräver ett sparat nummer med 12 siffror.
4. **Journalföringen i Vivi Care** (brytaren är av idag) säger nej till ett nummer med 11 siffror.
5. **Ekonomi-dashboarden** skulle räkna norska kronor som svenska. Vi behöver spara beloppet i SEK från Stripe på varje norsk order.
6. **Om portallänken bara skapas tidigare går kit-SMS och automatiska utskick förlorade**, eftersom de startar när länken skapas vid "kit skickat". Startpunkten måste flyttas för norska ordrar.
7. **Fraktsedel via API** nekar adresser utanför Sverige. Manuell fraktsedel räcker i början.
8. **Länkar i mejl och SMS** pekar alltid på niptonline.se. De måste följa marknaden.

## 6. Byggordning

1. **Grunden på minablodprover.se** (syns inte för någon): marknadsfält, fødselsnummer i hela kedjan, valuta och SEK-belopp, länkar per marknad, ordernamn. Testas med handskapade ordrar.
2. **Klinikportalen** för Strömstad enligt `norge-klinik-plan.md`, med inloggning från början.
3. **Kassan** för niptonline.no, provad lokalt i staging.
4. **Efter köpet:** mejl, SMS, patientsida och hälsodeklaration på norska, stegen för Strömstad.
5. **niptonline.no sätts upp:** webbhotell, Stripes skarpa nyckel, mejlbrevlåda, deploy-skript och drift-kontroll även för den sajten. Första ordern gör du själv och återbetalar.

Varje etapp godkänns och deployas för sig.

## 7. Måste vara klart före lansering, utanför bygget

- [ ] Reservnummer i Giddir och LabPortalen, och vilket format de vill ha.
- [ ] Life Genomics: på vilket språk kommer svars-PDF:en? (Fødselsnummer och lösenord är klart, ägaren 2026-12-20: lösenordet läggs in för hand i Doctors Portalen utan formatkrav. Norska texter ska ange 11 siffror.)
- [ ] Ancis: bokning för NIPT i Strömstad och gatunummer.
- [ ] PostNord: pris och tullhandlingar för kit till Norge (för att stämma av fraktavgiften på 200 NOK).
- [ ] Norska köpvillkor, integritetspolicy och cookiepolicy, biträdesavtal med kliniken.
- [ ] Språkgranskning.
- [ ] Vad som gäller för "skickas inom 24 timmar".

## 8. Underlag för bygget

| Område | Var |
|---|---|
| Order och betalning | `mbp-portal-api/includes/rest/niptonline-shop.php` |
| Kassan | `niptonline-checkout/templates/kassa.php`, `assets/checkout.js`, `templates/tack.php` |
| Patientsidan (svenska strängar direkt i koden) | `niptonline-checkout/includes/nipt-process.php` |
| Länk, kit-SMS, utskick | `templates/emails/niptonline-order-email.php`, `rest/nipt-process.php`, `niptonline-shortlink.php`, `auto-messages.php` |
| Personnummer | `hd-schema.php`, `niptonline-delivery.php`, `vivi-care.php`, `rest/pnr.php`, `tools/doctors-portal-fyll-i.user.js` |
| Valuta | `finance.php`, `package-change.php`, portalens `lib/revenue.ts` |
| Frakt | `postnord.php`, `postnord-shipments.php` |
| Ordernamn | `brand.php` |
| Kliniklista | `wordpress-theme/niptonline/niptonline-clinics.php` |

## 9. Etapp 4a: norska mejl och SMS (utlagd 2026-12-21)

Allt ligger i `includes/market-texts.php`; svenska ordrar går aldrig genom den (orderbekräftelsens HTML och mejlramen är verifierade byte för byte mot de gamla).

- **Mejl till patienten** (nyckel i sista parametern till `mbp_portal_send_patient_mail`): hälsodeklaration, rättelse av hälsodeklaration, påminnelse om provtagning, personlig sida/processlänk (även "skicka länken igen"), notis om nytt läkarmeddelande, remiss, provsvar, Det stora ögonblicket. Mejl till personalen är kvar på svenska.
- **Orderbekräftelsen** (WooCommerce-mallen): norska texter, ämnesrader, etiketter och sidfot. Skiljer på klinikval (`_mbp_clinic_id` satt = provtagning på kliniken, inget kit hem) och kit hem.
- **Portallänk och hälsodeklaration-SMS direkt vid orderbekräftelsen** för norska ordrar (beslut 2026-12-20), i stället för när kitet skickas. Även de automatiska utskicken (läkarmeddelande, påminnelse-SMS) startar då.
- **SMS:** kit/hälsodeklaration, påminnelserna och läkarmeddelandet har fasta norska texter (de svenska inställningstexterna i Automatiska utskick gäller bara svenska ordrar).
- **Kontaktadress** i norska mejl är info@niptonline.se tills niptonline.no har egen brevlåda; sätt `MBP_NIPTONLINE_NO_EMAIL` i wp-config.php då (etapp 5).
- **Inte gjort än (etapp 4b):** patientsidan och hälsodeklarationsformuläret på norska, enkätmejlet, personalens SMS-mallar, mejl om paketbyte (stängt för norska ordrar), avsändarnamn/brevlåda niptonline.no. Texterna är skrivna av Claude och ska språkgranskas av en norskspråkig.

## 10. Etapp 4b: patientsidan och hälsodeklarationen på norska (byggd 2026-12-21, ej utlagd)

**Hur:** patientsidan (`[mbp_nipt_process]`, körs på niptonline.se:s server) och hälsodeklarationsformuläret har kvar sin svenska kod. En ny fil `niptonline-checkout/assets/nipt-nb.js` översätter den synliga texten i webbläsaren (text, placeholder, title, aria-label) med en ordlista, där nyckeln är den exakta svenska texten. Filen laddas **bara** när statussvaret har `market: "NO"` eller sidan körs på niptonline.no. Svenska patienter laddar den aldrig, och deras sida är oförändrad (jämförd byte för byte mot gamla koden, 5 lägen x 3 vyer).

**Visningsöversättning enbart.** Det som lagras är oförändrat: hälsodeklarationens svarsalternativ (t.ex. "Ja", "Nej", "Friskförklarad") är fortfarande de svenska strängarna som värde, bara den synliga texten är norsk. Patientens och läkarens egna meddelanden i chatten översätts aldrig (de skyddas av `.mbp-nipt-msg-bubble`). Läkarens meddelanden är svenska tills chattöversättning byggs (se todo).

**Norskt läge ändrar också:** datumformat (nb-NO, norska veckodagar/månader i paketkortet), fødselsnummer med 11 siffror i nedladdningsrutorna för remiss och provsvar (servern godtog redan 11 siffror), `<html lang="nb">`.

**Underhåll:** ordlistan ligger i `tools/i18n-nb/dict_app.py` (patientsidans JS-texter) och `dict_hd.py` (hälsodeklarationens fält, serverfel, mönster med dynamiska delar). Efter ändring: `python3 tools/i18n-nb/gen.py`, sedan `node tests/nb/test_nipt_nb.js`. Ny svensk text på patientsidan som saknas i ordlistan visas på svenska i norskt läge (ingen krasch). Hälsodeklarationens schema (`mbp_hd_schema()`) är genomgånget mot ordlistan; ny fältetikett där kräver en ny rad.

**Servern:** `rest/nipt-process.php` skickar med `market` i statussvaret. Deploy: `tools/deploy-norge-patientsida.sh` (både minablodprover.se och niptonline.se, backup och rollback på båda).

**Inte med i 4b:** enkätmejlet, `/avslojande/` (Det stora ögonblicket) och tack-sidan, personalens SMS-mallar, avsändar-/svarsadress `info@niptonline.no` (patientsidans kontaktadress är fortfarande info@niptonline.se), patientsidans "kliniker nära dig" (bara svenska postnummer), norskspråkig granskning av alla texter (skrivna av Claude).

## 11. Etapp 3: kassan på niptonline.no (byggd 2026-12-21, ej utlagd)

Beslut (ägaren, 2026-12-21):
- Norska patienter väljer bara bland svenska kliniker (ingen provtagning i Norge) eller kliniken i Strömstad. Ingen norsk klinikslista.
- Ortordning i listan: Strömstad (egen radio), därefter Karlstad, Östersund, Hede, Kiruna, Stockholm, Göteborg, sedan resten alfabetiskt.
- Varningsruta före klinikvalet (provet tas hos vald klinik i Sverige, ta med legitimation, vecka 10+0, vissa kliniker kräver tid). Texten är skriven av Claude och ska granskas av ägaren/läkaren och en norsktalande.
- Kryssrutan "Jeg vil ha hjelp med timebestilling hos valgt klinikk" (+ valfritt önskemål). Vid betald order flaggas ordern i portalen med anledningen och en klockhändelse skapas. Nämn aldrig BankID i norska texter.
- Provio-kartan bäddas inte in i kassan: knappen öppnar `/har-finns-vi/?klinik=<id>#provio-map` i ny flik. "Veibeskrivelse" öppnar Google Maps med kundens fulla adress som start (texten säger att adressen skickas). Avstånd (luftlinje) visas när norskt postnummer är angivet, via en postnummertabell i webbläsaren (data/no-postcodes.json, byggd 2026-12-21 av `tools/build-no-postcodes.py` från GeoNames NO, CC BY 4.0; 5 132 postnummer, ca 115 kB; ange källan 'Postnummerdata från GeoNames (CC BY 4.0)' i norska integritetspolicyn/sidfoten).
- Priser (NOK, ändrat 2026-12-21): Basic 5 290, Standard 5 990, Pro 7 490, Twins Basic 5 290, Twins Pro 7 490, allt inkluderat som i Sverige (provtagning, frakt av provkit hem och retur till labb, läkarbedömning, uppföljning) (kan åsidosättas med option `mbp_no_prices`). Ingen moms på provet (WooCommerce-skatten gäller bara SE, kontrollerat: norsk order får ingen moms).
- Ingen fraktavgift (beslut 2026-12-21: frakten ingår i priset, den tidigare avgiften på 200 NOK är struken). Mekanismen finns kvar avstängd (option `mbp_no_kit_fee`, standard 0). Frakt-/tull-/momsfrågor (DHL Express DTP, PostNord DDP, VOEC, proforma) utreds, se docs/todo.md.

Byggt:
- MBP-pluginet: `includes/market-checkout.php` (priser, avgift, klinikval, tidbokningshjälp, fødselsnummer, felmeddelanden på norska), NO-gren i `niptonline-shop.php` (packages/validate-coupon/create-payment med `market=NO`; svensk väg orörd), orderbekräftelsen nämner vald klinik. Test: `tests/marknad/test_market_checkout.php` (42 kontroller).
- niptonline-pluginet: `market.php` (marknad = konstanten `NIPTCO_MARKET` eller värdnamn niptonline.no), `clinic-list.php` (publik rutt `niptco/v1/clinic-list`), `templates/kassa-no.php`, `tack-no.php`, `assets/checkout-no.js/css`, `tack-no.js`. Svenska kassan använder fortfarande `kassa.php`/`checkout.js` oförändrade.
- Konstanter att sätta på niptonline.no när uppgifterna finns: `NIPTCO_STROMSTAD_ADDRESS`, `NIPTCO_STROMSTAD_BOOKING_URL`, `NIPTCO_CONTACT_EMAIL`, ev. `NIPTCO_MAP_PATH`.
- Staging: `tools/stage-local.sh start no` (svenska temat + `NIPTCO_MARKET=NO`, NOK-paket i låtsas-backenden).
- Deploy: `tools/deploy-norge-kassa.sh` (kontrollerar bl.a. att svenska paketsvaret och svenska kassan/tack-sidan är identiska byte för byte).

Kvar (etapp 3b och före lansering): personalportalen (klockhändelsetypen `booking_help`, visa vald klinik/önskemål i orderdetaljen, knapp "Tid bokad"), Stripe NOK + Klarna i testläge, språkgranskning, Strömstads adress och bokningslänk, Provio-embed på niptonline.no, 24-timmarslöftet, fraktbeslut.
