# Blanketter som följer med provkiten

## Information till provtagare (niptonline)

- **Live-fil:** `https://niptonline.se/wp-content/uploads/2026/10/Information-till-provtagare-niptonline.pdf` (på niptonline-servern: `/var/www/niptonline.se/public_html/wp-content/uploads/2026/10/…`).
- **Hur den når personalen:** portalens menyval "Öppna info-blankett (PDF)" i orderns tre-prickars-meny. Länken är hårdkodad i `portal-frontend/src/components/screens/DetailScreen.tsx` (`INFO_BLANKETT_URL`). Byts filen ut på samma sökväg behöver portalen inte byggas om.
- **Lokal kopia:** `Information-till-provtagare-niptonline.pdf` i den här mappen. Den jämförs mot live av `tools/live-sync.sh check` (samma checksumma ska gälla).
- **Källa:** `provtagare-kalla/index.html` (A4, 794×1122 px) med ikonerna som PNG bredvid. Den är samma sida som Claude-artifacten "Instruktion till provtagare" (https://claude.ai/artifact/JHsa8cXvmA26J8uUBsXtDJ), där texten kan redigeras visuellt.

## ⚠️ Regel: allt patienten ser ska ligga på niptonline.se

Patienten ska bara se niptonlines varumärke. En PDF som öppnas i webbläsaren visar domänen i adressfältet och domänens favicon i fliken, så en fil på minablodprover.se avslöjar MBP. Filer som ska synas i patientportalen ligger därför **bara i niptonline.se:s WordPress** och länkas med niptonline.se-URL.

**Info-blanketten har en enda fil:** `https://niptonline.se/wp-content/uploads/2026/10/Information-till-provtagare-niptonline.pdf` (niptonline-mediabibliotek, ID 96). Både patientens "Provtagningsinstruktioner" och personalens "Öppna info-blankett (PDF)" går dit.

- **Patientlistan** är WP-optionen `mbp_nipt_patient_documents` på MBP-servern: `[{"label":"…","url":"https://niptonline.se/…pdf"}]` (hanteras under Inställningar → NIPT-dokument). Koden (`mbp_nipt_document_url_is_allowed()` i `admin-nipt-documents.php`) släpper bara igenom `https://niptonline.se` eller `www.niptonline.se`, både vid sparande och vid visning. En URL på annan domän sparas inte, döljs för patienten och loggas.
- **Personalens länk** är hårdkodad i `DetailScreen.tsx` (`INFO_BLANKETT_URL`).
- **Nytt patientdokument:** ladda upp PDF:en i niptonline.se:s mediabibliotek (`wp media import`), lägg URL:en under NIPT-dokument på MBP.
- **Gammal MBP-kopia** (`minablodprover.se/…/2026/09/…`, ID 3717 och 3640) används inte längre och kan raderas när deployen är verifierad. Den jämförs inte längre av `live-sync.sh`.
- Införd med `tools/deploy-patientdokument.sh` (preflight / deploy / rollback).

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
2. Backa upp live-filen på niptonline-servern (till `~/niptonline-asset-backups/`), ladda upp den nya på **samma sökväg** (`/var/www/niptonline.se/public_html/wp-content/uploads/2026/10/…`), kontrollera att `md5sum` på servern matchar den lokala filen. Portal och patientlista behöver inte ändras. Cachar webbläsaren kan en gammal version visas en stund hos användaren (hård-ladda om).
3. `tools/live-sync.sh check` ska säga "ALLT I SYNK".
4. **Höj versionssuffixet (`?v=ÅÅÅÅMMDD`).** niptonline.se skickar PDF:en med `cache-control: max-age=31536000` (ett år), så webbläsare som redan öppnat blanketten visar den gamla även efter hård-omladdning. Därför har båda länkarna ett suffix: `INFO_BLANKETT_URL` i `DetailScreen.tsx` (bygg + ladda upp portalen) och URL:en i WP-optionen `mbp_nipt_patient_documents` på MBP-servern (`wp option update`). Sätt dagens datum på båda efter varje byte av PDF:en. Filens sökväg ändras inte, bara `?v=`.

### Ändringslogg

- **2026-11-25:** Datum/Tid-fältet under steg 5 borttaget. Steg 6: meningen "Skriv ner datum och tid ovan." och "och denna blankett" borttagna ("Lägg aluminiumpåsen i lådan, stäng lådan och sätt fast …"). Steg 7: "och posta" ersatt med "lämna in på ditt närmsta Postnord-ombud för att vi ska kunna spåra det. Lägg **EJ** i vanlig brevlåda." (EJ fetstilt och understruket). Sidopanelens bildtext "Lådan + blankett" → "Lådan". Länkarnas `?v=` höjt till 20261125. Tidigare PDF på servern: `~/niptonline-asset-backups/Information-till-provtagare-niptonline.pdf.bak-20261125-112246`. Portal och patientoption före ändringen: `~/mbp-backups/portal.pre-pdfv-20261125-112255` och `option-patient-documents.pre-pdfv-20261125-112255.json`.

- **2026-11-14 (cache):** länkarna till blanketten fick suffixet `?v=20261114` (portalens `INFO_BLANKETT_URL` och patientoptionen), eftersom webbläsare cachade den gamla PDF:en i upp till ett år. Server-backup före ändringen: `~/mbp-backups/portal.pre-pdfv-20261114-231128` och `option-patient-documents.pre-pdfv-20261114-231128.json`.

- **2026-11-14:** Unilabs beställarkod för GIDDIR rättad från 4004382 till 40043820 (i 2026-11-11-versionen nedan stod fortfarande den gamla koden). Tidigare version sparad på servern under `~/niptonline-asset-backups/Information-till-provtagare-niptonline.pdf.bak-20261114-022244`.

- **2026-11-11:** Obs-rutan ersatt. Överst "Provtagningsnätverk: PROVIO. Vi använder både LabPortalen och GIDDIR.", tunn linje, sedan två kolumner med vertikal linje: "Digital remiss i GIDDIR" (Unilabs 4004382, Synlab 50993030) och "Digital remiss i LabPortalen" (Unilabs 40043601, Synlab 50993035). Den gamla Obs-texten ("Detta är enbart en instruktion… Giddir") är borttagen. Marginaler och stegavstånd minskade något så att sidan fortfarande är en A4. Tidigare version sparad på servern som `~/niptonline-asset-backups/Information-till-provtagare-niptonline.pdf.bak-20261111-084802`.

- **2026-10-29 (patientkopia):** patientens länk flyttad till niptonline.se (media-ID 96, `uploads/2026/10/`), så att varken adressfält eller favicon visar minablodprover.se. Pluginet `admin-nipt-documents.php` utökat med `mbp_nipt_patient_document_urls`; tidigare version på MBP-servern som `~/mbp-backups/admin-nipt-documents.php.bak-20261029-111312`.
- **2026-10-29 (senare):** loggan förstorad (46 → 56 px, mindre luft under) och "Obs!"-texten med hängande indrag så att radbrytningen börjar under "Detta". Tidigare version (med info-kortet) sparad på servern som `~/mbp-backups/Information-till-provtagare-niptonline.pdf.bak-20261029-093156`.
- **2026-10-29:** nytt info-kort under ingressen: "Obs! Detta är enbart en instruktion för hur provet ska tas och packas. Remissen är skickad till er digitalt genom Giddir." med beställarkoderna Unilabs 4004382 (vänster) och Synlab 50993030 (höger), etiketterna i fetstil. Sidan komprimerades något (marginaler, stegavstånd, bilder i sidopanelen) för att rymmas på en A4-sida. Tidigare version sparad på servern som `~/mbp-backups/Information-till-provtagare-niptonline.pdf.bak-20261029-010840`.
- **2026-10-25:** steg 1 "ETT" i versaler och understruket; steg 7 "Lägg lådan i medföljande fraktpåse med fraktetikett på och posta." med "Detta steg kan göras av patienten." på egen rad; ikonen för steg 7 bytt från kuvert till fraktpåse, texten "Lådan i fraktpåsen". Tidigare version sparad på servern som `~/mbp-backups/Information-till-provtagare-niptonline.pdf.bak-20261025-022933`.
- **2026-09-24:** första versionen (uppladdad som `2026/09/Information-till-provtagare-niptonline.pdf`, mediabibliotek-ID 3717).

Den äldre MBP-blanketten `uploads/2026/08/Information-till-provtagare.pdf` (ID 3640) används inte av portalen.
