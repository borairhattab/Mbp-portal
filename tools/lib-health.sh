#!/bin/bash
# Gemensamma hälsokontroller för deploy-skripten. Källas med:  . tools/lib-health.sh
#
# VARFÖR DET HÄR FINNS (2026-12-07):
#   Partner-API:t (/partner/*) räknar varje anrop utan giltig nyckel som ett felaktigt försök per IP
#   (MBP_PARTNER_MAX_FAILS = 10 per 15 min, se partner-api.php). Deploy-skripten kontrollerade förut att
#   partner-API:t "fortfarande kräver nyckel" genom att anropa det utan nyckel och vänta 401. Några körningar
#   i rad gav 429 från vår egen dator, och skriptet tolkade det som ett fel och rullade tillbaka en frisk deploy.
#
#   REGEL: skicka ALDRIG anrop utan nyckel mot /partner/* i en kontroll. Fråga i stället WordPress på servern
#   vilken autentisering rutten har (inget HTTP-anrop, ingen räknare berörs). Det bevisar det kontrollen
#   egentligen ville bevisa: rutten finns och kräver partner-nyckel.
#
# Kräver att anropande skript har definierat mk() (ssh till minablodprover.se, se mallen deploy-klocka-sms.sh).

# mbp_partner_guard [sökväg...]
#   Skriver "ok" om varje sökväg matchar en registrerad REST-rutt där ALLA hanterare har
#   permission_callback = mbp_partner_authenticate. Annars "FEL(<sökväg>=<tillstånd>,...)".
#   Utan argument kontrolleras /partner/packages och /partner/orders/<id>.
#   Sökvägarna är hela REST-sökvägar, t.ex. /mbp/v1/partner/orders/PV-X/correction-request.
mbp_partner_guard() {
  local paths=("$@") php b64 out p list=""
  [ ${#paths[@]} -eq 0 ] && paths=("/mbp/v1/partner/packages" "/mbp/v1/partner/orders/PV-KONTROLL")
  for p in "${paths[@]}"; do
    case "$p" in *[!A-Za-z0-9/_.:-]*) echo "FEL(ogiltig sökväg: $p)"; return 1;; esac
    list="$list'$p',"
  done
  php='<?php
$expect = "mbp_partner_authenticate";
$routes = rest_get_server()->get_routes();
$res = [];
foreach ( ['"$list"'] as $path ) {
    $state = "saknas";
    foreach ( $routes as $pattern => $handlers ) {
        if ( ! preg_match( "@^" . $pattern . "$@i", $path ) ) { continue; }
        $state = "ok";
        foreach ( $handlers as $h ) {
            $pc = $h["permission_callback"] ?? null;
            if ( $pc !== $expect ) { $state = "ANNAN-AUTH"; }
        }
        break;
    }
    $res[] = $path . "=" . $state;
}
echo "GUARD:" . implode( ",", $res ) . ":GUARD";'
  b64="$(printf '%s' "$php" | base64 | tr -d '\n')"
  # Servern svarar ibland tomt när flera SSH-anslutningar kommer tätt (2026-12-19): försök upp till 3 gånger innan det räknas som fel.
  local try
  for try in 1 2 3; do
    out="$(mk "f=/tmp/mbp_guard_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'GUARD:[^:]*:GUARD'; rm -f \$f" 2>/dev/null | head -1)"
    [ -n "$out" ] && break
    sleep 3
  done
  out="${out#GUARD:}"; out="${out%:GUARD}"
  if [ -z "$out" ]; then echo "FEL(inget svar från servern)"; return 1; fi
  if echo "$out" | grep -q '=saknas\|=ANNAN-AUTH'; then echo "FEL($out)"; return 1; fi
  echo "ok"
}
