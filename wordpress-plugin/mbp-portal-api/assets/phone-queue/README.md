# Röstklipp till telefonkön

Lägg inspelningarna här (MP3, WAV eller OGG) med exakt dessa filnamn. Saknas en fil spelas ett tillfälligt pip.
Väntemusiken ligger inbakad i varje klipp. Valfri knapp under klippet = "ring upp mig", så säg "tryck 1" tidigt.

| Fil | När |
|---|---|
| forsta-7, forsta-9, forsta-flera | Första gången kunden hör något (hälsning + nummer + uppmaning) |
| igen-7, igen-9, igen-flera | Varje upprepning (kort: nummer + uppmaning, ingen hälsning) |
| bekraftelse | Kunden har valt uppringning, innan samtalet läggs på (även om kunden ringer igen) |
| maxtid | Efter max väntetid (30 min): erbjud uppringning en sista gång |
| ej-uppringning | Kunden trycker men numret är dolt/utländskt, så vi kan inte ringa upp |

Numret som sägs (7, 9, "många före dig") hör ihop med verklig plats: 1 → 7, 2–3 → 9, 4 eller fler → flera.
Ändras gränserna görs det i `MBP_PQ_BUCKETS` i `includes/phone-queue.php`.
