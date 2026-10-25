# Blanketter som följer med provkiten

## Information till provtagare (niptonline)

- **Live-fil:** `https://minablodprover.se/wp-content/uploads/2026/09/Information-till-provtagare-niptonline.pdf` (på MBP-servern: `public_html/wp-content/uploads/2026/09/Information-till-provtagare-niptonline.pdf`).
- **Hur den når personalen:** portalens menyval "Öppna info-blankett (PDF)" i orderns tre-prickars-meny. Länken är hårdkodad i `portal-frontend/src/components/screens/DetailScreen.tsx` (`INFO_BLANKETT_URL`). Byts filen ut på samma sökväg behöver portalen inte byggas om.
- **Lokal kopia:** `Information-till-provtagare-niptonline.pdf` i den här mappen. Den jämförs mot live av `tools/live-sync.sh check` (samma checksumma ska gälla).
- **Källa:** `provtagare-kalla/index.html` (A4, 794×1122 px) med ikonerna som PNG bredvid. Den är samma sida som Claude-artifacten "Instruktion till provtagare" (https://claude.ai/artifact/JHsa8cXvmA26J8uUBsXtDJ), där texten kan redigeras visuellt.

### Så regenereras PDF:en från källan

```bash
cd docs/blanketter/provtagare-kalla
"/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" --headless=new --disable-gpu \
  --no-pdf-header-footer --virtual-time-budget=15000 \
  --print-to-pdf=../Information-till-provtagare-niptonline.pdf file://$PWD/index.html
```

Sidan hämtar typsnitten Fraunces och Inter från Google Fonts, så det krävs internet. Kontrollera att PDF:en blir **en** A4-sida.

### Byta ut live-filen

1. Redigera texten (i `index.html` eller i artifacten) och generera PDF:en enligt ovan. Titta på den.
2. Backa upp live-filen på servern till `~/mbp-backups/`, ladda upp den nya på samma sökväg, kontrollera att `md5sum` på servern matchar den lokala filen.
3. `tools/live-sync.sh check` ska säga "ALLT I SYNK".

### Ändringslogg

- **2026-10-25:** steg 1 "ETT" i versaler och understruket; steg 7 "Lägg lådan i medföljande fraktpåse med fraktetikett på och posta." med "Detta steg kan göras av patienten." på egen rad; ikonen för steg 7 bytt från kuvert till fraktpåse, texten "Lådan i fraktpåsen". Tidigare version sparad på servern som `~/mbp-backups/Information-till-provtagare-niptonline.pdf.bak-20261025-022933`.
- **2026-09-24:** första versionen (uppladdad som `2026/09/Information-till-provtagare-niptonline.pdf`, mediabibliotek-ID 3717).

Den äldre MBP-blanketten `uploads/2026/08/Information-till-provtagare.pdf` (ID 3640) används inte av portalen.
