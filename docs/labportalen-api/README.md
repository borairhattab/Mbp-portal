# LabPortalen / eRemiss: API-kartläggning (2026-11-23)

Hämtat 2026-11-23 från `https://eremiss3.infosolutions.se/eremissinfo/eremissinfo.asmx?WSDL` (öppet, ingen inloggning).
- `eremissinfo.wsdl.xml`: WSDL som den såg ut då.
- `eremissinfo-schema-extrakt.txt`: fält, typer, minOccurs ur WSDL (genererad, inte handskriven).

Verifierat (ur WSDL): 27 operationer, SOAP 1.1 + 1.2, namnrymd `http://tempuri.org/`, inga SOAP-headers, inget lösenordsfält, inga documentation-taggar.
EJ verifierat: autentisering, testmiljö, vilka versioner som är "gällande", pris/avtal. (Provsvar via LP behövs inte: användaren vill bara skicka remiss, 2026-11-23.) Måste bekräftas av Infosolutions (support@infosolutions.se).
De två äldre PDF:erna (Labportalen_integration-2.11.pdf, Regler-foer-integration-av-LabPortalen.pdf) och infosolutions.se/nyheter + /labportalen/tjansterfunktioner gav 404 för våra hämtningar 2026-11-23.
Ingen operation har anropats mot tjänsten. Ingen integrationskod är skriven.
