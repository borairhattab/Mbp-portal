# Röstklipp till telefonkön

Lägg inspelningarna här (MP3, WAV eller OGG) med exakt dessa filnamn. Saknas en fil spelas ett tillfälligt pip.
Väntemusiken ligger inbakad i varje klipp. Valfri knapp under klippet = "ring upp mig", så säg "tryck 1" tidigt.
En knapptryckning mellan två klipp försvinner, därför ska uppmaningen komma i början av varje klipp.

## Texter (ägarens, 2026-12-12)

| Fil | Text |
|---|---|
| forsta-7 | Hej och välkommen till Nipt Online. Just nu är det många som ringer till oss och vi besvarar ditt samtal så snart vi kan. Du har nummer 7 i kön. Om du hellre vill bli uppringd när det är din tur, tryck 1. Du behåller din plats i kön. Annars vänta kvar. |
| forsta-9 | Som forsta-7 men "nummer 9". |
| forsta-flera | Som forsta-7 men "nummer 11" (fler än tre före: sägs alltid 11). |
| igen-7, igen-9, igen-flera | Samma inspelning i alla tre (kopiera filen): Det är fortfarande samtal före och vi besvarar ditt samtal så snart vi kan. Tryck 1 om du hellre vill bli uppringd när det är din tur. Du behåller din plats i kön. |
| bekraftelse | Tack, vi ringer upp dig när det är din tur. Var vänlig lägg på luren. |
| maxtid | Det är fortfarande flera samtal före. Tryck 1 så ringer vi upp dig. |
| ej-uppringning | Vi kan tyvärr inte ringa upp till ditt nummer eftersom det är dolt. Du kan vänta kvar, eller ringa igen från ett nummer som inte är dolt. |

Tillägg sist i forsta-* och igen-* (beslutat 2026-12-12), efter "Annars vänta kvar" respektive sista meningen: "Om du redan är patient hos Nipt Online, når du oss snabbast via patientportalen under fliken meddelanden."

## När klippen spelas

- forsta-*: första gången kunden hör något (hälsning + nummer + uppmaning).
- igen-*: varje upprepning (kort, ingen hälsning).
- bekraftelse: kunden har valt uppringning, innan samtalet läggs på (även om kunden ringer igen).
- maxtid: efter max väntetid (30 min), erbjud uppringning en sista gång.
- ej-uppringning: kunden trycker men numret är dolt/utländskt. Efter klippet går samtalet tillbaka till vänteslingan (nästa igen-klipp börjar med tal), så klippet ska sluta med 8–10 s musik. Inspelad 2026-12-13 (23,7 s inkl. musik).
- maxtid ska säga att samtalet avslutas om kunden inte trycker 1 (utan tryck läggs samtalet på). Ej inspelad än.

Numret som sägs hör ihop med verklig plats: 1 → 7, 2–3 → 9, 4 eller fler → 11 (filen heter forsta-flera).
Ändras gränserna görs det i `MBP_PQ_BUCKETS` i `includes/phone-queue.php`.
