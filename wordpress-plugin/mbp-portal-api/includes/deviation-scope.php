<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   AVVIKELSER: VERKSAMHET OCH BEHÖRIGHET
   En avvikelse hör till en verksamhet. Verksamhet är varumärke + marknad, så
   niptonline delas i en svensk och en norsk (samma indelning som ordernumren MBP/NO/NOR/PV):
     minablodprover  Mina Blodprover (och omärkta ordrar)
     niptonline_se   niptonline.se
     niptonline_no   niptonline.no (norska niptonline-ordrar, _mbp_market = NO)
     provitalia      Provitalia
   Personalen (ägare och läkare) kan rapportera för alla verksamheter. En klinik kan bara rapportera för de
   verksamheter samarbetet med kliniken gäller (kolumnen mbp_clinics.services, ställs in av ägaren i
   Inställningar > Kliniker), och bara med ordrar som kliniken själv har fått (_mbp_clinic_id = kliniken).
   ============================================================= */

const MBP_DEVIATION_BUSINESSES = [
    'minablodprover' => 'Mina Blodprover',
    'niptonline_se'  => 'niptonline.se',
    'niptonline_no'  => 'niptonline.no',
    'provitalia'     => 'Provitalia',
];

function mbp_portal_business_valid( string $key ): bool {
    return isset( MBP_DEVIATION_BUSINESSES[ $key ] );
}

function mbp_portal_business_label( string $key ): string {
    return MBP_DEVIATION_BUSINESSES[ $key ] ?? '';
}

/** Orderns verksamhet. Omärkta ordrar räknas som Mina Blodprover, som i resten av portalen. */
function mbp_portal_order_business( WC_Order $order ): string {
    $brand = mbp_portal_order_brand( $order );
    if ( $brand === 'niptonline' ) return mbp_portal_order_market( $order ) === 'NO' ? 'niptonline_no' : 'niptonline_se';
    return $brand;
}

/** Verksamhetsnycklarna i en lista eller kommaseparerad text, bara giltiga, utan dubletter, i fast ordning. */
function mbp_portal_business_list( $raw ): array {
    $in = is_array( $raw ) ? $raw : preg_split( '/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
    $in = array_map( 'strval', $in );
    return array_values( array_filter( array_keys( MBP_DEVIATION_BUSINESSES ), fn( $k ) => in_array( $k, $in, true ) ) );
}

/** De verksamheter en klinik har samarbete kring (tom lista = ingen behörighet att rapportera avvikelser). */
function mbp_clinic_services( ?array $clinic ): array {
    return $clinic ? mbp_portal_business_list( (string) ( $clinic['services'] ?? '' ) ) : [];
}

function mbp_portal_businesses_payload( array $keys ): array {
    return array_map( fn( $k ) => [ 'key' => $k, 'label' => MBP_DEVIATION_BUSINESSES[ $k ] ], $keys );
}

/**
 * Kontrollerar vald verksamhet och ev. order för en ny avvikelse. Returnerar [ 'business' => nyckel, 'order' => WC_Order|null ]
 * eller WP_Error. $clinic = klinikens rad när rapportören är klinikanvändare (då gäller klinikens behörighet), null för personal.
 * Personal som utelämnar verksamheten men anger en order får verksamheten från ordern.
 */
function mbp_portal_deviation_resolve_scope( string $business, ?int $order_id, ?array $clinic ) {
    $order = null;
    if ( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
            return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
        }
        // Kliniken får bara se och välja sina egna ordrar. Samma svar som "finns inte" så att inget röjs om andras ordrar.
        if ( $clinic && ( (int) $clinic['id'] <= 0 || (int) $order->get_meta( '_mbp_clinic_id' ) !== (int) $clinic['id'] ) ) {
            return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
        }
        if ( $business === '' && ! $clinic ) $business = mbp_portal_order_business( $order );
    }
    if ( $business === '' ) {
        return new WP_Error( 'mbp_bad_request', 'Välj vilken verksamhet avvikelsen gäller.', [ 'status' => 400 ] );
    }
    if ( ! mbp_portal_business_valid( $business ) ) {
        return new WP_Error( 'mbp_bad_request', 'Okänd verksamhet.', [ 'status' => 400 ] );
    }
    if ( $clinic && ! in_array( $business, mbp_clinic_services( $clinic ), true ) ) {
        return new WP_Error( 'mbp_forbidden', 'Kliniken har inte behörighet att rapportera avvikelser för den verksamheten.', [ 'status' => 403 ] );
    }
    if ( $order && mbp_portal_order_business( $order ) !== $business ) {
        return new WP_Error( 'mbp_bad_request', 'Ordern hör inte till vald verksamhet.', [ 'status' => 400 ] );
    }
    return [ 'business' => $business, 'order' => $order ];
}
