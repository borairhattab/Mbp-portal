#!/usr/bin/env bash
# Deploy: patientdokument som { label, url } på niptonline.se (ersätter bilage-ID-designen).
#
#   tools/deploy-patientdokument.sh preflight     # läser bara, ändrar inget på servern
#   tools/deploy-patientdokument.sh deploy        # backup -> plugin -> migrera option -> verifiera -> bygg + ladda upp portal
#   tools/deploy-patientdokument.sh rollback TS   # TS = tidsstämpeln som deploy skrev ut
#
# Förutsättningar: ssh.simply.com nåbart (inte jobb-wifi), ~/.ssh/mbp_portal och ~/.ssh/niptonline_portal.
# Kör från mbp-portal/ (rotmappen). Gör ingenting ändrat förrän "deploy" körs.
set -euo pipefail
cd "$(dirname "$0")/.."

MK="ssh -i $HOME/.ssh/mbp_portal -o BatchMode=yes -o ConnectTimeout=20"
NK="ssh -i $HOME/.ssh/niptonline_portal -o BatchMode=yes -o ConnectTimeout=20"
M="minablodprover.se@ssh.simply.com"
N="niptonline.se@ssh.simply.com"
SCP_M="scp -q -i $HOME/.ssh/mbp_portal -o ConnectTimeout=20"

PLUGIN_LOCAL="wordpress-plugin/mbp-portal-api/includes/admin-nipt-documents.php"
PLUGIN_REL="wp-content/plugins/mbp-portal-api/includes/admin-nipt-documents.php"   # relativt public_html
PDF_LOCAL="docs/blanketter/Information-till-provtagare-niptonline.pdf"
PDF_URL="https://niptonline.se/wp-content/uploads/2026/10/Information-till-provtagare-niptonline.pdf"
BACKUPS="mbp-backups"   # relativt hemkatalogen på MBP-servern

die() { echo "AVBRYTER: $*" >&2; exit 1; }

preflight() {
  echo "== preflight (läser bara) =="
  $MK "$M" 'echo "MBP-ssh OK"' || die "kan inte nå MBP över ssh"
  $NK "$N" 'echo "niptonline-ssh OK"' || die "kan inte nå niptonline över ssh"

  echo "-- php -l (via stdin, skriver inget på servern)"
  $MK "$M" 'php -l' < "$PLUGIN_LOCAL" || die "syntaxfel i $PLUGIN_LOCAL"

  echo "-- niptonline-filen finns, är en PDF och matchar lokal kopia"
  local ct code live_md5 loc_md5
  code="$(curl -s -m 20 -o /dev/null -w '%{http_code}' "$PDF_URL")"
  ct="$(curl -sI -m 20 "$PDF_URL" | tr -d '\r' | awk -F': ' 'tolower($1)=="content-type"{print $2}')"
  [ "$code" = "200" ] || die "$PDF_URL svarade HTTP $code"
  case "$ct" in application/pdf*) ;; *) die "fel content-type: $ct";; esac
  live_md5="$(curl -s -m 30 "$PDF_URL" | md5 -q)"
  loc_md5="$(md5 -q "$PDF_LOCAL")"
  [ "$live_md5" = "$loc_md5" ] || die "niptonline-filen ($live_md5) skiljer från lokal ($loc_md5)"

  echo "-- nuvarande tillstånd på MBP (så att du ser vad som ändras)"
  $MK "$M" 'cd public_html && echo "option mbp_nipt_patient_documents:" && wp option get mbp_nipt_patient_documents --format=json 2>/dev/null | tail -1 && echo "option mbp_nipt_patient_document_urls:" && (wp option get mbp_nipt_patient_document_urls --format=json 2>/dev/null | tail -1 || true)'

  echo "-- lokal portalbyggnad (till tillfällig mapp, rör inte dist/)"
  local tmp; tmp="$(mktemp -d)"
  (cd portal-frontend && npx vite build --outDir "$tmp/dist" --emptyOutDir >/dev/null 2>&1) || die "portalbygget misslyckades"
  [ "$(grep -c 'undefined/wp-' "$tmp"/dist/assets/index-*.js || true)" = "0" ] || die "bygget innehåller 'undefined/wp-' (saknas .env.local?)"
  grep -q 'niptonline.se/wp-content/uploads/2026/10/Information-till-provtagare' "$tmp"/dist/assets/index-*.js || die "bygget saknar niptonline-URL:en"
  rm -rf "$tmp"
  echo "PREFLIGHT OK"
}

deploy() {
  preflight
  local TS; TS="$(date +%Y%m%d-%H%M%S)"
  echo; echo "== deploy, tidsstämpel $TS (spara den för rollback) =="

  echo "-- 1/6 backup på MBP-servern"
  $MK "$M" bash -s <<REMOTE
set -e
mkdir -p ~/$BACKUPS
cd public_html
cp -p $PLUGIN_REL ~/$BACKUPS/admin-nipt-documents.php.pre-patientdok-$TS
wp option get mbp_nipt_patient_documents --format=json 2>/dev/null | tail -1 > ~/$BACKUPS/option-patient-documents.pre-patientdok-$TS.json
(wp option get mbp_nipt_patient_document_urls --format=json 2>/dev/null | tail -1 || echo '{}') > ~/$BACKUPS/option-patient-document-urls.pre-patientdok-$TS.json
cp -a portal ~/$BACKUPS/portal.pre-patientdok-$TS
ls -la ~/$BACKUPS | grep "pre-patientdok-$TS"
REMOTE

  echo "-- 2/6 ladda upp pluginfilen och 3/6 migrera optionen direkt efter (patienten saknar dokumentet i sekunder)"
  $SCP_M "$PLUGIN_LOCAL" "$M:public_html/$PLUGIN_REL"
  $MK "$M" bash -s <<REMOTE
set -e
cd public_html
php -l $PLUGIN_REL
wp option update mbp_nipt_patient_documents '[{"label":"Provtagningsinstruktioner","url":"$PDF_URL"}]' --format=json
REMOTE

  echo "-- 4/6 verifiera vad patienten får"
  local out
  out="$($MK "$M" 'cd public_html && wp eval "echo json_encode(mbp_nipt_get_documents(), JSON_UNESCAPED_SLASHES);" 2>&1 | tail -1')"
  echo "$out"
  echo "$out" | grep -q "\"url\":\"$PDF_URL\"" || die "dokumentlistan innehåller inte niptonline-URL:en. Kör: $0 rollback $TS"
  echo "$out" | grep -qi 'minablodprover' && die "dokumentlistan innehåller minablodprover. Kör: $0 rollback $TS"
  echo "-- (negativt test) en MBP-URL ska döljas av koden:"
  $MK "$M" 'cd public_html && wp eval "var_dump( mbp_nipt_document_url_is_allowed(\"https://minablodprover.se/x.pdf\"), mbp_nipt_document_url_is_allowed(\"https://niptonline.se.evil.com/x.pdf\"), mbp_nipt_document_url_is_allowed(\"http://niptonline.se/x.pdf\"), mbp_nipt_document_url_is_allowed(\"https://niptonline.se/x.pdf\") );" 2>&1 | tail -4'
  echo "   (ska vara: false false false true)"

  echo "-- 5/6 bygg portalen (dist/) och ladda upp"
  (cd portal-frontend && npm run build >/dev/null 2>&1) || die "portalbygget misslyckades. Pluginet är redan deployat; portalen orörd."
  [ "$(grep -c 'undefined/wp-' portal-frontend/dist/assets/index-*.js || true)" = "0" ] || die "bygget innehåller 'undefined/wp-'. Portalen orörd."
  $SCP_M portal-frontend/dist/assets/* "$M:public_html/portal/assets/"
  $SCP_M portal-frontend/dist/index.html "$M:public_html/portal/index.html"
  local l r
  l="$(md5 -q portal-frontend/dist/index.html)"
  r="$($MK "$M" 'md5sum public_html/portal/index.html' | cut -d' ' -f1)"
  [ "$l" = "$r" ] || die "portalens index.html skiljer mellan lokal och live. Kör: $0 rollback $TS"

  echo "-- 6/6 ta bort den gamla override-optionen (ersatt av url i posten; backup finns)"
  $MK "$M" 'cd public_html && wp option delete mbp_nipt_patient_document_urls 2>&1 | tail -1'

  echo; echo "== klart. Kör nu: tools/live-sync.sh check =="
  echo "Rollback vid problem: $0 rollback $TS"
}

rollback() {
  local TS="${1:-}"; [ -n "$TS" ] || die "ange tidsstämpel: $0 rollback YYYYMMDD-HHMMSS"
  echo "== rollback till $TS =="
  $MK "$M" bash -s <<REMOTE
set -e
cd public_html
B=~/$BACKUPS
test -f \$B/admin-nipt-documents.php.pre-patientdok-$TS
cp -p \$B/admin-nipt-documents.php.pre-patientdok-$TS $PLUGIN_REL
wp option update mbp_nipt_patient_documents --format=json < \$B/option-patient-documents.pre-patientdok-$TS.json
wp option update mbp_nipt_patient_document_urls --format=json < \$B/option-patient-document-urls.pre-patientdok-$TS.json
cp -a \$B/portal.pre-patientdok-$TS/. portal/
php -l $PLUGIN_REL
wp eval "echo json_encode(mbp_nipt_get_documents(), JSON_UNESCAPED_SLASHES);" 2>&1 | tail -1
REMOTE
  echo "Rollback klar. Kontrollera patientens sida och personalens meny."
}

case "${1:-}" in
  preflight) preflight ;;
  deploy)    deploy ;;
  rollback)  rollback "${2:-}" ;;
  *) echo "Användning: $0 preflight | deploy | rollback TS"; exit 2 ;;
esac
