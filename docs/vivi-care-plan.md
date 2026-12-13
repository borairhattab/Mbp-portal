# Vivi Care-integration för niptonline: kartläggning och plan (2026-12-13)

Status: **BYGGT 2026-12-13 (grenen feat/vivi-care), EJ deployat, inga anrop gjorda mot Vivi Care.** Beslut från ägaren: samma tenant som Göta Vaccin, bara ägaren journalför till att börja med, hälsodeklaration + remiss + kort bedömning ingår (inte provsvar, meddelanden, SMS eller samtalslogg), journalposter "Hälsodeklaration" och "Remiss" (egna poster, bedömningen i den första), manuell signering, manuell radering. Deploy: `tools/ship.sh tools/deploy-vivi-care.sh`. Kvar före skarp användning: Tenant-GUID i Inställningar, testpatient (se frågor nedan).

Tidigare status: kartlagt, inget byggt. Beslut 2026-12-13: Vivi Care byggs nu, och integritetspolicyn skrivs om när den är på plats (`docs/integritetspolicy-uppdatering-2026-12.md`).

Underlag: Göta Vaccins färdiga integration (`Desktop/Göta vaccin/Vaccination plugin/includes/portal/vivi-care-api.php`, `admin/admin-vivi-care.php`, `Teknisk-beskrivning-vaccinationssystem.md`) och Vivi Cares API-dokumentation (`Vivi_Care_Integration.zip`: PublicJournalApi.md, PublicPersonnelApi.md, BankID-demo). Båda verksamheterna tillhör Galenius och använder samma API.

## 1. Hur Vivi Care-API:t fungerar (public/v1)

Bas: `https://api.vivi.care/public/v1`. Alla anrop har headern `tenant: <tenant-GUID>`. Inloggade anrop har `Authorization: Bearer <accessToken>`.

| Steg | Anrop | Anmärkning |
|---|---|---|
| 1 | `POST /bankid/start` `{"qr": true}` | Svar: `id`, `qr`, `bankIdAutoStartToken`. QR-koden ritas upp i portalen. |
| 2 | `POST /bankid/status` `{"id": …}` | Pollas varje sekund. `pending-user-action` ger ny `qr` (ritas om). `OK` ger `accessToken` och `refreshToken`. |
| (3) | `POST /auth/refresh` | Förnyar token utan ny BankID. Göta Vaccin använder det inte. |
| 4 | `POST /journal` | Skapar journalpost (och valfritt vaccinationsposter). Patienten slås upp på `patient.id` eller 12-siffrigt `patient.ssn`; finns den inte skapas den. Inloggad användare måste vara `clinician` eller `admin` i Vivi Care. |
| 5 | `POST /journal/{recordId}/sign` | Signerar och låser posten. **Göta Vaccin anropar inte detta**, så posterna där är osignerade. |
| – | `GET /personnel` | Personal-ID för `vaccinatorUserId`. Behövs inte för NIPT (inga vaccinationer). |

**BankID är personligt.** Journalanropet görs med den inloggade personalens egen BankID-session, så journalen får rätt författare. Ingen systemnyckel finns. Det är alltså en läkare som loggar in och skickar, inte portalen i bakgrunden.

Journalnyttolasten (Göta Vaccin): `patient {ssn, givenName, familyName, email, phoneNo}`, `language: "sv"`, `date`, `recordName`, `recordItems [{name, value, sortOrder}]`, `vaccinations []`.

## 2. Hur Göta Vaccin gör det (mönstret vi återanvänder)

- Tenant-GUID sparas som inställning (`gv_vivi_tenant_id`), inte i koden.
- Tokenen sparas per inloggad användare i en transient i ~58 minuter (`gv_vivi_token_<userId>`). Inget lagras långvarigt.
- Journaltexten byggs av hälsodeklarationen (`vaccination_system_generate_journal_text`): inledande rad om att deklarationen fyllts i digitalt och avstämts mot legitimation, frågor och svar, bedömning, planering. Personalen kan redigera texten i en ruta före inskick.
- Ett fönster i portalen: BankID-QR först (om ingen giltig token), sedan journaltext och "Skicka till Vivi Care". Fel 401 rensar token och ber om ny inloggning.
- Efter lyckat anrop sätts `vivi_journaled_at` på deklarationen, en åtkomstlogg skrivs, och statusen blir "journalförd". **Hälsodeklarationens innehåll raderas efter bekräftad journalföring**, eftersom journalen i Vivi Care är den lagringspliktiga kopian. Samma princip är det vi vill åt för niptonline.

## 3. Vad niptonline har idag (att bygga mot)

- Hälsodeklaration krypterad på ordern (`hd-crypto.php`, `hd-schema.php`). Personnummer krypterat (`_mbp_pnr_enc`).
- **Nuvarande journalsteg är manuellt och heter Giddir:** "Markera som flyttad till journal" (`mbp_portal_giddir_move`, `rest/pnr.php`) **raderar personnumret** och sätter `_mbp_giddir_moved_at`. Personalen för alltså över uppgifterna för hand till ett externt journalsystem, och bockar av. Remiss-bockarna Giddir och LabPortalen är separata.
- Hälsodeklarationen "fylls i" i Doctors Portal via Tampermonkey (inte journal).
- I orderytan finns redan en markering för det kommande steget: "Skicka till journal (Vivi Care) läggs till här senare" (`DetailScreen.tsx`, valen efter "Provsvar rapporterat").
- Meddelanden mellan patient och läkare, SMS-/samtalslogg och läkarmeddelanden ligger i portalen och rensas aldrig (se `docs/todo.md`).

## 4. Förslag till bygge

Samma mönster som Göta Vaccin, anpassat till portalens React-gränssnitt och REST-rutter (`mbp/v1/...`), inte `wp_ajax`.

1. **Inställningar (bara ägare):** Tenant-GUID i Inställningar (sparas som WordPress-option, visas maskerat). Brytare "Vivi Care på/av" (standard AV).
2. **Backend** `includes/vivi-care.php` (egen fil): hjälpfunktion `mbp_vivi_request`, BankID start/status, token per användare i transient (~58 min, aldrig i klartext i databasen), journalrutt `POST /mbp/v1/orders/{id}/vivi-journal`. Allt kräver läkarroll/ägare. Åtkomstlogg `VIVI-JOURNAL` med vem, när, order, recordId. Inga anrop utan inloggad personal.
3. **Journaltext** från hälsodeklarationen + provtagningsuppgifter (Provkit-ID, provtagningsdatum, klinik), remiss, provsvar rapporterat (datum, inget provsvar i klartext om inte ni vill), samt läkarkommunikation om ni vill (fråga 3). Personalen kan redigera texten före inskick.
4. **Frontend:** fönster med BankID-QR (som i Göta Vaccin) och förhandsvisning av journaltexten, knapp "Skicka till Vivi Care" som val under "Att göra nu" efter att provsvaret rapporterats. Efter lyckat inskick: markera ordern "Journalförd i Vivi Care" (tidpunkt och vem).
5. **Efter journalföring (kräver ägarens beslut, se fråga 6):** radera det som journalen nu bär, i samma anda som Göta Vaccin: hälsodeklarationens innehåll, och därefter övriga känsliga uppgifter. Personnummer raderas redan vid "flytta till journal". Meddelanden/SMS/samtalslogg gallras enligt tid som beslutas i integritetsarbetet.
6. **Test:** PHP-tester för payload, felhantering och token (utan nätverk, med fejkat svar), jsdom-test för fönstret. Ett riktigt prov mot Vivi Care görs först när ägaren sagt till och bara med en testpatient (se fråga 7).
7. **Deploy:** nytt deploy-skript efter mallen `tools/deploy-klocka-sms.sh` (backup, `php -l`, kontroll före och efter, rollback), via `tools/ship.sh`. Brytaren AV vid deploy, ägaren slår på.

## 5. Frågor till ägaren (behövs före bygget)

1. **Tenant:** Är det samma Tenant-GUID som Göta Vaccin, eller har niptonline egen tenant i Vivi Care? Min tolkning är samma konto (Galenius). Jag har **inte** läst GUID:et ur Göta Vaccins inställningar (finns i deras databas); säg till om jag får hämta det därifrån, annars klistrar du in det i portalens inställning själv.
2. **Vem journalför?** En läkare med eget Vivi Care-konto och roll `clinician`/`admin`. Vilka i teamet ska kunna göra det, och har de BankID-inloggning i Vivi Care sedan tidigare?
3. **Vad ska in i journalen:** hälsodeklaration (ja), provtagning och remiss, provsvaret (resultat eller bara "rapporterat"), läkarmeddelanden (chatt) och SMS-/samtalshändelser? Om meddelandena ska flyttas till Vivi Care kan de gallras ur portalen.
4. **Journalnamn och rubriker:** Göta Vaccin använder `recordName: "Vaccination"` och en rubrik "Aktuellt". Förslag NIPT: `recordName: "NIPT"` och rubrikerna Aktuellt (hälsodeklaration), Bedömning, Provtagning, Plan. Stämmer det med hur ni vill se det?
5. **Signering:** Göta Vaccin signerar inte. Ska NIPT-posten signeras (`/sign`) av läkaren direkt, eller lämnas osignerad som idag?
6. **Radering efter journalföring:** Samma som Göta Vaccin (hälsodeklarationens innehåll raderas efter bekräftad journalföring)? Och vad händer med Giddir-steget: ersätts det av Vivi Care, eller finns båda en tid?
7. **Test:** Får jag använda en testpatient i Vivi Care (finns en demo-/testtenant)? Inga riktiga patientdata skickas utan ditt OK.
8. **Personnummer i journalen:** Vivi Care kräver 12-siffrigt personnummer för uppslag. Portalen har det krypterat; vid inskick dekrypteras det och loggas (`PNR-DEKRYPTERING`) som idag.
9. **Biträdesavtal med Vivi Care:** Göta Vaccins dokument säger att detta var en öppen punkt (augusti 2026, möte med Vivi Care). Är det löst, och gäller det även Galenius Health AB för niptonline?

## 6. Risker och att tänka på

- Personlig BankID per journalföring: en läkare måste vara inloggad, så journalföringen går inte att automatisera. (Bra för spårbarhet, sämre för volym. Vid många ordrar kan "Förnya token" via `/auth/refresh` ge färre inloggningar; Göta Vaccin använder det inte.)
- Token i serverminnet: bara en transient per användare (~58 min). Ingen token i frontend eller i loggar.
- Journalförd data kan inte raderas på patientens begäran (patientdatalagen). Policyn måste säga det när den skrivs om (Göta Vaccins rutin har samma text).
- Dubbelinskick: spärra knappen efter lyckat anrop och spara `recordId`, så att samma order inte journalförs två gånger.
- Servern har tidigare dödat långa `wp`-kommandon. Anropen är korta REST-anrop, så det rör inte detta.

## 7. Patientens kontaktuppgifter skickas inte (beslut 2026-12-14)
Vivi Care skapar en patient om personnumret är nytt och sparar då e-post och telefon om de skickas med. Dokumentationen säger inget om att Vivi då skickar något till patienten, men inte heller motsatsen. Därför skickas bara personnummer och namn, aldrig e-post eller telefon. Fråga Vivi Care om de skickar notiser eller bjuder in nya patienter innan vi eventuellt lägger till kontaktuppgifter.

## 8. Vem journalposten gäller (beslut 2026-12-14)
Ordern kan vara lagd av någon annan än patienten, så namn och personnummer på ordern kan skilja sig från hälsodeklarationen (som patienten själv fyller i). **Hälsodeklarationens person har företräde** (namn och personnummer). Finns ingen läsbar hälsodeklaration används ordern. Skiljer personnumren sig visas en varning och "Skicka" spärras tills personalen kryssat i att posten ska skapas på hälsodeklarationens person (servern kräver `confirmIdentity`). Skiljer bara namnet visas en varning. Fönstret visar alltid "Journalförs på: namn, personnummer (maskat)".
