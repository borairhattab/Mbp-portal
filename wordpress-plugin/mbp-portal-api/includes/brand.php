<?php
/*
 * Varumärkesmedveten länkbyggnad för NIPT-flödet (se docs/niptonline-plan.md).
 *
 * niptonline.se ska dela backend med minablodprover.se, men patientlänkar och
 * mejl ska peka på rätt domän beroende på vilket varumärke ordern lades
 * under. Ordrar märks med _mbp_brand redan här vid checkout på
 * minablodprover.se ("minablodprover"); niptonline.se:s egen headless kassa
 * (Fas 3) sätter "niptonline" istället. Allt som saknar märkning (ordrar
 * lagda innan detta fanns) behandlas som minablodprover.se, så det här är
 * bakåtkompatibelt med alla befintliga ordrar.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once __DIR__ . '/market.php'; // ordernamn och länkar beror på marknaden

if ( ! defined( 'MBP_NIPTONLINE_ORIGIN' ) ) {
    define( 'MBP_NIPTONLINE_ORIGIN', 'https://niptonline.se' );
}

/**
 * Giltiga webbläsar-origins för niptonline.se:s headless kassa/frontend.
 * Delas av kassefiltren i niptonline-checkout.php. (cors.php har i dag en
 * egen inline-kopia av samma lista – den kan pekas om hit vid nästa
 * genomgång av cors.php, men lämnas orörd nu för att slippa omverifiera
 * den redan driftsatta CORS-koden.)
 */
function mbp_portal_niptonline_origins(): array {
    return [ 'https://niptonline.se', 'https://www.niptonline.se' ];
}

/**
 * True om det aktuella HTTP-anropet kommer från niptonline.se:s frontend.
 * Används för att villkora betalgateway-synlighet och ordermärkning i
 * kassan, där ordern ännu inte finns (eller inte är märkt) när beslutet
 * måste tas. Origin-headern sätts alltid av webbläsaren på cross-origin
 * fetch/XHR mot Store API:et; Referer används som reserv.
 */
function mbp_portal_request_from_niptonline(): bool {
    $origins = mbp_portal_niptonline_origins();

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ( $origin !== '' ) {
        return in_array( $origin, $origins, true );
    }

    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    if ( $referer !== '' ) {
        $scheme = wp_parse_url( $referer, PHP_URL_SCHEME );
        $host   = wp_parse_url( $referer, PHP_URL_HOST );
        if ( $scheme && $host ) {
            return in_array( strtolower( $scheme . '://' . $host ), $origins, true );
        }
    }

    return false;
}

/**
 * Ordens varumärke som portalen visar: 'niptonline', 'provitalia' eller
 * 'minablodprover' (även för omärkta ordrar).
 */
function mbp_portal_order_brand( WC_Order $order ): string {
    $brand = $order->get_meta( '_mbp_brand' );
    return in_array( $brand, [ 'niptonline', 'provitalia' ], true ) ? $brand : 'minablodprover';
}

/**
 * Ordernummer i portalen: prefix per verksamhet så att de går att skilja åt. Bara VISNING. Det riktiga ordernumret i
 * WooCommerce (och i mejl till kunder, Stripe och Provitalias API) är oförändrat.
 *   niptonline -> NO3790 (norska niptonline-ordrar NOR3791), Provitalia -> PV3882, minablodprover (och omärkta) -> MBP3825
 */
function mbp_portal_order_prefix( string $brand ): string {
    return $brand === 'niptonline' ? 'NO' : ( $brand === 'provitalia' ? 'PV' : 'MBP' );
}

function mbp_portal_order_label( WC_Order $order ): string {
    $prefix = mbp_portal_order_market( $order ) === 'NO' ? 'NOR' : mbp_portal_order_prefix( mbp_portal_order_brand( $order ) );
    return $prefix . $order->get_order_number();
}

/** 'PV3882', 'pv 3882', 'MBP#3825' -> '3882' / '3825'. Annars null (sökningen gäller då texten som den står). */
function mbp_portal_order_label_number( string $q ): ?string {
    return preg_match( '/^\s*(?:NOR|NO|PV|MBP)\s*#?\s*(\d+)\s*$/i', $q, $m ) ? $m[1] : null;
}

/** True om texten är ordernumret ('3882') eller dess etikett ('PV3882', 'pv 3882', '#PV3882'). Används vid bekräftelse av radering. */
function mbp_portal_order_input_matches( WC_Order $order, string $input ): bool {
    $in = strtoupper( preg_replace( '/[\s#]+/', '', $input ) );
    return $in !== '' && ( $in === (string) $order->get_order_number() || $in === strtoupper( mbp_portal_order_label( $order ) ) );
}

/**
 * True för ordrar från partnern Provitalia (_mbp_brand = provitalia). Tar emot
 * vad som helst (t.ex. WC-mejlens $object, som kan vara null eller en
 * användare) så att den går att använda direkt i mejlfilter.
 *
 * Provitalia-ordrar får aldrig leda till kontakt med patienten från oss –
 * all patientkommunikation går via Provitalia. Se includes/provitalia.php.
 */
function mbp_portal_is_provitalia_order( $order ): bool {
    return $order instanceof WC_Order && $order->get_meta( '_mbp_brand' ) === 'provitalia';
}

/**
 * Sätter _mbp_brand på ordern vid checkout, om den inte redan är märkt.
 * Idempotent och additiv – ändrar inget befintligt beteende, gör bara
 * varumärket explicit och sökbart (behövs av personalportalens
 * varumärkesväljare i Fas 5).
 *
 * niptonline.se:s egen kassa (Fas 3) sätter "niptonline" innan denna hook
 * hinner köra (eller via ett REST-anrop direkt mot Store API:et), så den
 * tidiga return:en här skyddar mot att av misstag skriva över det.
 */
add_action( 'woocommerce_checkout_order_created', 'mbp_portal_tag_order_brand_on_checkout' );
function mbp_portal_tag_order_brand_on_checkout( WC_Order $order ): void {
    if ( $order->get_meta( '_mbp_brand' ) ) return;
    $order->update_meta_data( '_mbp_brand', 'minablodprover' );
    $order->save();
}

/**
 * Returnerar rätt patientvänd bas-URL för länkar/mejl, baserat på ordens
 * varumärke. Används istället för home_url() överallt där en patientlänk
 * eller ett mejl byggs (processlänk, hälsodeklaration, provtagningstid,
 * "du har fått svar"-mejl, auto-inkluderingen i "Färdigbehandlad"-mejlet).
 */
function mbp_portal_get_patient_portal_base_url( WC_Order $order ): string {
    if ( $order->get_meta( '_mbp_brand' ) === 'niptonline' ) {
        if ( mbp_portal_order_market( $order ) === 'NO' ) return MBP_NIPTONLINE_NO_ORIGIN;
        return MBP_NIPTONLINE_ORIGIN;
    }
    return home_url();
}

/**
 * Patientlänk för ett enskilt processteg (hälsodeklaration / provtagningstid),
 * som personal skickar via portalen.
 *
 * minablodprover.se har separata sidor /halsodeklaration/ och /provtagningstid/.
 * niptonline.se har INGA sådana sidor – hela patientprocessen (HD + provtagning
 * + meddelanden) ligger på EN sida, /nipt-process/, som tar emot NIPT-
 * processtoken (rest/health-declaration.php och rest/sampling-time.php
 * accepterar samma token). Så för niptonline-ordrar pekar vi alltid på
 * /nipt-process/ med en giltig processtoken istället – en död
 * /provtagningstid/-länk är annars resultatet.
 *
 * Befintlig, aktiv processlänk återanvänds (den stegspecifika token sparas
 * fortfarande på ordern så minablodprover-flödet är oförändrat); bara om
 * ingen aktiv processlänk finns mintas en ny.
 *
 * @param string $step_slug   'halsodeklaration' | 'provtagningstid' (minablodprover).
 * @param string $step_token  den stegspecifika råtoken (minablodprover).
 */
function mbp_portal_patient_step_link( WC_Order $order, string $step_slug, string $step_token ): string {
    $base = untrailingslashit( mbp_portal_get_patient_portal_base_url( $order ) );

    if ( $order->get_meta( '_mbp_brand' ) === 'niptonline' ) {
        if ( function_exists( 'mbp_portal_nipt_get_current_link' ) ) {
            $existing = mbp_portal_nipt_get_current_link( $order );
            if ( $existing ) {
                return $existing;
            }
        }
        if ( function_exists( 'mbp_portal_nipt_mint_token' ) ) {
            return $base . '/nipt-process/?token=' . mbp_portal_nipt_mint_token( $order );
        }
    }

    return $base . '/' . trim( $step_slug, '/' ) . '/?token=' . $step_token;
}
