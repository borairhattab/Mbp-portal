#!/bin/bash
# Styr telefonköns prov (fas 0) på servern. Hemliga token lämnar aldrig servern.
#   tools/telefonko-prov.sh on                   sätt numret på provrutten (stänger av sig själv efter 20 min)
#   tools/telefonko-prov.sh off                  lägg tillbaka numrets ursprungliga inställning och bekräfta hos 46elks
#   tools/telefonko-prov.sh call-in +46... [listen|long|dtmf] [+46...mobil [timeout]]  låt 46elks ringa till provnumret från ett annat av kontots nummer
#   tools/telefonko-prov.sh cfg <ivr|play> <5|10|20>  klippläge och klipplängd i sekunder (gäller nya klipp)
#   tools/telefonko-prov.sh connect +467... [s]  koppla pågående provsamtal till numret (valfri timeout i sekunder)
#   tools/telefonko-prov.sh log                  visa loggen
#   tools/telefonko-prov.sh reset                töm loggen
#   tools/telefonko-prov.sh status               visa vad numret pekar på just nu
set -u
KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
CMD="${1:-status}"; ARG1="${2:-}"; ARG2="${3:-}"; ARG3="${4:-}"; ARG4="${5:-}"
case "$CMD" in
  on)      PHP='$r = mbp_tel_probe_start(); echo is_wp_error($r) ? "FEL: ".$r->get_error_message() : "PROVLÄGE PÅ (stänger av sig självt om ".MBP_TEL_PROBE_MINUTES." min)", "\n";' ;;
  off)     PHP='$r = mbp_tel_probe_stop(); echo is_wp_error($r) ? "FEL: ".$r->get_error_message() : "PROVLÄGE AV, numret är återställt och bekräftat", "\n";' ;;
  call-in) PHP='$r = mbp_tel_probe_call_in(getenv("PROBE_TO"), getenv("PROBE_TIMEOUT") ?: "listen", (string) getenv("PROBE_ARG3"), (int) getenv("PROBE_ARG4")); echo is_wp_error($r) ? "FEL: ".$r->get_error_message() : "Samtalet är beställt hos 46elks", "\n";' ;;
  cfg)     PHP='$q = new WP_REST_Request("GET", "/mbp/v1/telephony/probe/control"); $q->set_query_params(["token"=>mbp_tel_webhook_token(),"cmd"=>"cfg","mode"=>getenv("PROBE_TO"),"seconds"=>getenv("PROBE_TIMEOUT")]); echo json_encode(rest_do_request($q)->get_data()), "\n";' ;;
  connect) PHP='$q = new WP_REST_Request("GET", "/mbp/v1/telephony/probe/control"); $q->set_query_params(["token"=>mbp_tel_webhook_token(),"cmd"=>"connect","to"=>getenv("PROBE_TO"),"timeout"=>getenv("PROBE_TIMEOUT")]); $r = rest_do_request($q); echo json_encode($r->get_data()), "\n";' ;;
  log|reset) PHP='$q = new WP_REST_Request("GET", "/mbp/v1/telephony/probe/control"); $q->set_query_params(["token"=>mbp_tel_webhook_token(),"cmd"=>getenv("PROBE_CMD")]); $d = rest_do_request($q)->get_data(); if (isset($d["log"])) { $t0 = $d["log"][0]["t"] ?? 0; foreach ($d["log"] as $e) { $t = $e["t"]; unset($e["t"]); echo sprintf("%s  +%6.1fs  %s", gmdate("H:i:s", (int)$t), $t - $t0, json_encode($e, JSON_UNESCAPED_UNICODE)), "\n"; } echo "väntande koppla: ", json_encode($d["pending"]), "\n"; } else echo json_encode($d), "\n";' ;;
  status)  PHP='$id = mbp_tel_number_id(); $n = mbp_tel_elks("GET", "/numbers/".$id); echo is_wp_error($n) ? "FEL" : "voice_start: ".preg_replace("/token=[A-Za-z0-9]+/", "token=…", $n["voice_start"]), "\n"; echo "provläge: ", get_option("mbp_tel_probe_on") ? "PÅ" : "av", "\n";' ;;
  *) echo "okänt kommando: $CMD"; exit 2 ;;
esac
B64="$(printf '%s' "<?php $PHP" | base64 | tr -d '\n')"
run() {
  ssh -i "$KEY" -o BatchMode=yes -o ConnectTimeout=30 "$HOST" "f=/tmp/prov_\$\$.php; echo $B64 | base64 -d > \$f && cd public_html && PROBE_TO='$ARG1' PROBE_TIMEOUT='$ARG2' PROBE_ARG3='$ARG3' PROBE_ARG4='$ARG4' PROBE_CMD='$CMD' wp eval-file \$f 2>&1; rm -f \$f" \
    | grep -v -e '^PHP:' -e "^  'trace'" -e '^#0' -e '^)' -e "^'" -e '^$' -e 'Elementor'
}
# Servern dödar ibland wp-kommandot. Kommandon som är säkra att upprepa provas om (även koppla, som bara sätter en begäran); samtal aldrig.
case "$CMD" in
  call-in) run ;;
  *) for i in 1 2 3; do out="$(run)"; if [ -n "$out" ] && ! echo "$out" | grep -q 'Killed'; then echo "$out"; exit 0; fi; sleep 3; done; echo "$out"; echo "(servern svarade inte, försök igen)"; exit 1 ;;
esac
