<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function mbp_portal_register_order_routes(): void {
    $ns = 'mbp/v1';
    $auth = 'mbp_portal_auth_required';

    register_rest_route( $ns, '/orders', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_get_orders',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_get_order',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/status', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_update_order_status',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/refund', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_refund_order',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/notes', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_add_order_note',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/email', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_send_customer_email',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/assign', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_assign_order',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/kit-id', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_set_kit_id',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/remiss-giddir', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_set_remiss_giddir',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/dr-portal', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_set_dr_portal',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/postnord', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_set_postnord',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/flag', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_flag_order',
        'permission_callback' => $auth,
    ] );
}

/* ---------- Format helpers ---------- */

function mbp_portal_format_order( WC_Order $order ): array {
    $attr = mbp_portal_attr_portal_fields( $order, mbp_portal_attr_viewer_is_owner() );
    $items = [];
    foreach ( $order->get_items() as $item ) {
        $product = $item->get_product();
        $sku     = $product ? $product->get_sku() : '';
        $items[] = [
            'id'       => $item->get_id(),
            'name'     => $item->get_name(),
            'sku'      => $sku,
            'quantity' => $item->get_quantity(),
            'price'    => (float) $item->get_subtotal() / max( 1, $item->get_quantity() ),
            'subtotal' => (float) $item->get_subtotal(),
        ];
    }

    $wc_status = $order->get_status();
    $status    = mbp_portal_map_wc_status( $wc_status );
    $giddir_at = $order->get_meta( '_mbp_giddir_moved_at' );
    $giddir    = ! empty( $giddir_at );
    if ( $giddir ) $status = 'journal';

    $notes_raw = wc_get_order_notes( [ 'order_id' => $order->get_id(), 'type' => 'any' ] );
    $notes     = [];
    foreach ( $notes_raw as $note ) {
        $notes[] = [
            'id'     => $note->id ?? $note->comment_ID ?? null,
            'author' => $note->added_by,
            'text'   => $note->content,
            'kind'   => $note->customer_note ? 'kund' : 'intern',
            't'      => mbp_portal_wc_datetime_to_iso( $note->date_created ),
        ];
    }

    $pnr_enc    = $order->get_meta( '_mbp_pnr_enc' );
    // Läs maskerat värde direkt från meta (sparat av mbp-pnr-secure vid checkout)
    $pnr_masked = $pnr_enc ? ( $order->get_meta( '_mbp_pnr_masked' ) ?: mbp_portal_mask_from_enc( $pnr_enc ) ) : '';

    // Provpaket-snapshot
    $snapshot_raw = $order->get_meta( '_mbp_package_snapshot' );
    $snapshot     = $snapshot_raw ? json_decode( $snapshot_raw, true ) : null;

    // Om ingen snapshot finns, ta aktuell katalog för produkterna
    if ( ! $snapshot ) {
        $snapshot = mbp_portal_build_live_snapshot( $order );
        if ( $snapshot ) {
            // Spara snapshot direkt för framtida visningar
            $order->update_meta_data( '_mbp_package_snapshot', json_encode( $snapshot ) );
            $order->save();
        }
    }

    $date_created = $order->get_date_created();

    return [
        'id'              => $order->get_id(),
        'number'          => $order->get_order_number(),
        'brand'           => mbp_portal_order_brand( $order ),
        'status'          => $status,
        'giddir'          => $giddir,
        'redacted'        => $giddir || (bool) $order->get_meta( '_mbp_pv_data_deleted_at' ), // journal (Giddir) eller Provitalia-radering
        'giddirAt'        => $giddir_at ?: null,
        'customer'        => [
            'name'      => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
            // Förnamn och efternamn var för sig (för kopiering i patientkortet).
            'firstName' => trim( (string) $order->get_billing_first_name() ),
            'lastName'  => trim( (string) $order->get_billing_last_name() ),
            'email'   => $order->get_billing_email(),
            'phone'   => $order->get_billing_phone(),
            'address' => mbp_portal_format_address( $order ),
            // Leveransuppgifterna uppdelade i PostNords fält (för ifyllning/kopiering av fraktsedel).
            'shipTo'  => mbp_portal_ship_to( $order ),
        ],
        'items'           => $items,
        'subtotal'        => (float) $order->get_subtotal(),
        'shipping'        => (float) $order->get_shipping_total(),
        'totalTax'        => (float) $order->get_total_tax(),
        'total'           => (float) $order->get_total(),
        'totalRefunded'   => (float) $order->get_total_refunded(),
        'payment'         => [
            'method' => $order->get_payment_method_title(),
            'status' => $order->is_paid() ? 'betald' : 'vantar',
            'paidAt' => mbp_portal_wc_datetime_to_iso( $order->get_date_paid() ),
        ],
        'ort'             => (string) $order->get_meta( '_billing_provtagningsort' ),
        'pnrMasked'       => $pnr_masked,
        'hasPnr'          => ! empty( $pnr_enc ),
        'niptRevealSex'   => $order->get_meta( '_mbp_nipt_reveal_sex' ) ?: '',
        'niptExtraInfo'   => (string) $order->get_meta( '_mbp_nipt_extra_info' ),
        'customerNote'    => (string) $order->get_customer_note(),
        'hdStatus'        => $order->get_meta( '_mbp_hd_status' ) ?: 'none',
        'hdSentAt'        => $order->get_meta( '_mbp_hd_sent_at' ) ?: null,
        'hdSubmittedAt'   => $order->get_meta( '_mbp_hd_submitted_at' ) ?: null,
        'hdDeletedAt'     => $order->get_meta( '_mbp_hd_deleted_at' ) ?: null,
        'samplingStatus'      => $order->get_meta( '_mbp_sampling_status' ) ?: 'none',
        'samplingSentAt'      => $order->get_meta( '_mbp_sampling_sent_at' ) ?: null,
        'samplingDate'        => $order->get_meta( '_mbp_sampling_date' ) ?: null,
        'samplingTime'        => $order->get_meta( '_mbp_sampling_time' ) ?: null,
        'samplingComment'     => $order->get_meta( '_mbp_sampling_comment' ) ?: null,
        'samplingSubmittedAt' => $order->get_meta( '_mbp_sampling_submitted_at' ) ?: null,
        'niptProcessSentAt'   => $order->get_meta( '_mbp_nipt_token_sent_at' ) ?: null,
        'niptLastSeenAt'      => $order->get_meta( '_mbp_nipt_last_seen_at' ) ?: null,
        'niptResultDeliveredAt' => $order->get_meta( '_mbp_nipt_result_delivered_at' ) ?: null,
        'niptClosedAt'    => $order->get_meta( '_mbp_nipt_closed_at' ) ?: null,
        // Patientenkät: skickad (personal) och besvarad (markör, aldrig själva svaret).
        'niptSurveySentAt' => $order->get_meta( '_mbp_nipt_survey_sent_at' ) ?: null,
        'niptSurveyDone'   => (bool) $order->get_meta( '_mbp_nipt_survey_done_at' ),
        'messageThreadStatus' => $order->get_meta( '_mbp_message_thread_status' ) ?: 'open',
        'unseenEventTypes' => mbp_portal_get_unseen_event_types_for_order( $order->get_id() ),
        'created'         => mbp_portal_wc_datetime_to_iso( $date_created ) ?? '',
        'notes'           => $notes,
        'assignee'        => (int) $order->get_meta( '_mbp_portal_assignee' ) ?: null,
        'kitId'           => (string) $order->get_meta( '_mbp_kit_id' ) ?: null,
        // Manuell markering: remissen är skickad i Giddir (Giddir pratar inte med portalen).
        'remissGiddirAt'  => (string) $order->get_meta( '_mbp_remiss_giddir_at' ) ?: null,
        'remissGiddirBy'  => (string) $order->get_meta( '_mbp_remiss_giddir_by' ) ?: null,
        // Provitalia: partnerns order-id, paketnyckel, steg och webhook-händelser (null för andra ordrar).
        'provitalia'      => mbp_pv_order_view( $order ),
        // Manuell markering: patienten är överförd till Geneplanets Dr.Portal.
        'drPortalAt'      => (string) $order->get_meta( '_mbp_dr_portal_at' ) ?: null,
        'drPortalBy'      => (string) $order->get_meta( '_mbp_dr_portal_by' ) ?: null,
        // Manuell markering: fraktsedel skapad hos PostNord.
        'postnordAt'      => (string) $order->get_meta( '_mbp_postnord_at' ) ?: null,
        'postnordBy'      => (string) $order->get_meta( '_mbp_postnord_by' ) ?: null,
        // Bara en flagga – själva gclid lämnar aldrig servern till portalen.
        'fromAds'         => mbp_portal_attr_from_ads( $order ),
        // Första/sista annonsklicket: bara för ägare (annars null). Se niptonline-attribution.php.
        'attribution'     => $attr['attribution'],
        'adCampaign'      => $attr['adCampaign'],
        'adTerm'          => $attr['adTerm'],
        'flaggad'         => (bool) $order->get_meta( '_mbp_portal_flagged' ),
        'packageSnapshot' => $snapshot,
    ];
}

/**
 * Mottagare för fraktsedeln, uppdelad i fält. Kitet skickas till LEVERANSadressen, så den används
 * (inklusive leveransnamn och -telefon) när den finns, annars faktureringsuppgifterna. Hela adressen
 * hämtas från SAMMA grupp, så att en leveransgata aldrig blandas med en faktureringsort.
 * Efter flytt till Giddir är uppgifterna raderade i ordern och alla fält blir tomma.
 */
function mbp_portal_ship_to( WC_Order $order ): array {
    $use_ship = trim( (string) $order->get_shipping_address_1() ) !== '';
    $g = static function ( string $field ) use ( $order, $use_ship ): string {
        $m = ( $use_ship ? 'get_shipping_' : 'get_billing_' ) . $field;
        return trim( (string) $order->$m() );
    };
    $name = trim( $g( 'first_name' ) . ' ' . $g( 'last_name' ) );
    if ( $name === '' ) {
        $name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
    }
    $phone = '';
    if ( $use_ship && method_exists( $order, 'get_shipping_phone' ) ) {
        $phone = trim( (string) $order->get_shipping_phone() );
    }
    if ( $phone === '' ) {
        $phone = trim( (string) $order->get_billing_phone() );
    }
    return [
        'name'     => $name,
        'address1' => $g( 'address_1' ),
        'address2' => $g( 'address_2' ),
        'postcode' => $g( 'postcode' ),
        'city'     => $g( 'city' ),
        'country'  => $g( 'country' ) ?: 'SE',
        'phone'    => $phone,
        'email'    => trim( (string) $order->get_billing_email() ),
    ];
}

function mbp_portal_format_address( WC_Order $order ): string {
    // Föredra leveransadress (dit provtagningskitet postas), annars fakturaadress.
    $line1    = $order->get_shipping_address_1() ?: $order->get_billing_address_1();
    $line2    = $order->get_shipping_address_2() ?: $order->get_billing_address_2();
    $postcode = $order->get_shipping_postcode() ?: $order->get_billing_postcode();
    $city     = $order->get_shipping_city() ?: $order->get_billing_city();
    $country  = $order->get_shipping_country() ?: $order->get_billing_country();

    $street = trim( $line1 . ( $line2 ? ', ' . $line2 : '' ) );
    $locality = trim( $postcode . ' ' . $city );

    $parts = array_filter( [ $street, $locality ] );
    if ( $country && $country !== 'SE' ) {
        $parts[] = $country;
    }

    return implode( ', ', $parts );
}

function mbp_portal_map_wc_status( string $wc_status ): string {
    $map = [
        'processing' => 'behandlas',
        'completed'  => 'fardighbehandlad',
        'refunded'   => 'aterbetald',
        'on-hold'    => 'behandlas',
        'pending'    => 'behandlas',
        'failed'     => 'avbruten',
        'cancelled'  => 'avbruten',
    ];
    return $map[ $wc_status ] ?? 'behandlas';
}

function mbp_portal_map_portal_status( string $portal_status ): string {
    $map = [
        'behandlas'        => 'processing',
        'fardighbehandlad' => 'completed',
        'aterbetald'       => 'refunded',
    ];
    return $map[ $portal_status ] ?? 'processing';
}

function mbp_portal_build_live_snapshot( WC_Order $order ): ?array {
    if ( ! function_exists( 'wc_get_product' ) ) return null;
    $snapshot = [];
    foreach ( $order->get_items() as $item ) {
        $product_id = $item->get_product_id();
        $product    = wc_get_product( $product_id );
        if ( ! $product ) continue;
        $koder = $product->get_meta( '_mbp_package_tests' );
        if ( ! $koder ) continue;
        $koder = is_array( $koder ) ? $koder : json_decode( $koder, true );
        if ( ! is_array( $koder ) ) continue;
        foreach ( $koder as $kod ) {
            $snapshot[] = [ 'sku' => $product->get_sku(), 'product' => $product->get_name(), 'kod' => $kod ];
        }
    }
    return $snapshot ?: null;
}

/* ---------- Route handlers ---------- */

function mbp_portal_get_orders( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $status_filter = sanitize_text_field( $req->get_param( 'status' ) ?? 'all' );
    $search        = sanitize_text_field( $req->get_param( 'search' ) ?? '' );
    $page          = max( 1, (int) $req->get_param( 'page' ) );
    $per_page      = min( 50, max( 10, (int) ( $req->get_param( 'per_page' ) ?: 20 ) ) );
    $orderby       = in_array( $req->get_param( 'orderby' ), [ 'date', 'total' ], true ) ? $req->get_param( 'orderby' ) : 'date';
    $order         = $req->get_param( 'order' ) === 'asc' ? 'ASC' : 'DESC';

    $args = [
        'type'     => 'shop_order',
        'limit'    => $per_page,
        'paged'    => $page,
        'orderby'  => $orderby,
        'order'    => $order,
        'paginate' => true,
    ];

    if ( $status_filter === 'avbruten' ) {
        $args['status'] = [ 'wc-failed', 'wc-cancelled' ];
    } elseif ( $status_filter !== 'all' && $status_filter !== 'journal' ) {
        $args['status'] = mbp_portal_map_portal_status( $status_filter );
    } elseif ( $status_filter === 'all' ) {
        $args['status'] = [ 'wc-processing', 'wc-completed', 'wc-refunded', 'wc-on-hold' ];
    }

    if ( $search ) {
        $args['search'] = $search;
    }

    $result = wc_get_orders( $args );
    $orders = is_object( $result ) ? $result->orders : (array) $result;
    $total  = is_object( $result ) ? $result->total : count( $orders );
    $pages  = is_object( $result ) ? $result->max_num_pages : 1;

    $formatted = [];
    foreach ( $orders as $order ) {
        if ( is_a( $order, 'WC_Order_Refund' ) ) continue;
        $f = mbp_portal_format_order( $order );

        // Filtrera "journal" i PHP (baserat på meta-flagga)
        if ( $status_filter === 'journal' && ! $f['giddir'] ) continue;
        if ( $status_filter !== 'all' && $status_filter !== 'journal' && $f['giddir'] ) continue;

        $formatted[] = $f;
    }

    // I "alla"-vyn: lägg även med de senaste avbrutna/misslyckade ordrarna
    // (så personalen ser hur många beställningsförsök som inte går igenom).
    // Begränsat antal så gamla inte tränger ut aktiva; syns även i sitt eget
    // "Avbrutna"-filter (hanteras ovan).
    if ( $status_filter === 'all' && $page === 1 ) {
        $extra = wc_get_orders( [
            'type'         => 'shop_order',
            'limit'        => 12,
            'orderby'      => 'date',
            'order'        => 'DESC',
            'status'       => [ 'wc-failed', 'wc-cancelled' ],
            'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ),
        ] );
        foreach ( (array) $extra as $eo ) {
            if ( is_a( $eo, 'WC_Order_Refund' ) ) continue;
            $formatted[] = mbp_portal_format_order( $eo );
        }
    }

    $response = rest_ensure_response( $formatted );
    $response->header( 'X-WP-Total', $total );
    $response->header( 'X-WP-TotalPages', $pages );
    return $response;
}

function mbp_portal_get_order( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }
    return rest_ensure_response( mbp_portal_format_order( $order ) );
}

function mbp_portal_update_order_status( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $new_status = sanitize_text_field( $req->get_param( 'status' ) ?? '' );
    $wc_status  = mbp_portal_map_portal_status( $new_status );

    // "journal" sätts via pnr-endpoint, inte här
    if ( $new_status === 'journal' ) {
        return new WP_Error( 'mbp_bad_request', 'Använd /giddir-endpointen för att flytta till journal.', [ 'status' => 400 ] );
    }

    $operator  = mbp_portal_get_current_user();
    $note_text = 'Status ändrad till "' . ucfirst( $new_status ) . '" av ' . $operator['name'] . '.';
    $order->set_status( $wc_status, $note_text );
    $order->save();

    return rest_ensure_response( mbp_portal_format_order( $order ) );
}

/**
 * Riktig återbetalning (hel eller delvis) – samma flöde som WooCommerce:s
 * egen adminvy: skapar en WC_Order_Refund-post och låter Stripe-gatewayen
 * faktiskt anropa Stripe (process_refund). Fungerar för alla ordrar vars
 * betalningsmetod är 'stripe', oavsett brand (niptonline eller
 * minablodprover) – gatewayen läser av ordern (transaction_id,
 * _stripe_charge_captured) som den redan bygger upp själv.
 *
 * Misslyckas Stripe-anropet tas WC-refund-posten bort igen, precis som
 * WooCommerce:s egen admin-AJAX-handler gör – annars skulle ordern visa
 * en "återbetalning" som aldrig faktiskt gick till kunden.
 */
function mbp_portal_refund_order( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $amount = (float) $req->get_param( 'amount' );
    $reason = sanitize_textarea_field( (string) ( $req->get_param( 'reason' ) ?? '' ) );

    if ( $amount <= 0 ) {
        return new WP_Error( 'mbp_bad_request', 'Ange ett belopp större än 0.', [ 'status' => 400 ] );
    }

    $remaining = (float) $order->get_total() - (float) $order->get_total_refunded();
    if ( $amount > $remaining + 0.01 ) {
        return new WP_Error(
            'mbp_bad_request',
            'Beloppet överstiger vad som återstår att återbetala (' . wc_format_decimal( $remaining, 2 ) . ' ' . $order->get_currency() . ').',
            [ 'status' => 400 ]
        );
    }

    if ( $order->get_payment_method() !== 'stripe' ) {
        return new WP_Error(
            'mbp_bad_request',
            'Återbetalning via portalen stöds bara för kortbetalningar via Stripe (betalningsmetod: ' . $order->get_payment_method_title() . ').',
            [ 'status' => 400 ]
        );
    }

    $operator    = mbp_portal_get_current_user();
    $full_reason = trim( ( $reason !== '' ? $reason . ' ' : '' ) . '[' . $operator['name'] . ']' );

    $wc_refund = wc_create_refund( [
        'order_id' => $order->get_id(),
        'amount'   => $amount,
        'reason'   => $full_reason,
    ] );
    if ( is_wp_error( $wc_refund ) ) {
        return new WP_Error( 'mbp_refund_failed', 'Kunde inte skapa återbetalningen: ' . $wc_refund->get_error_message(), [ 'status' => 500 ] );
    }

    $gateways = WC()->payment_gateways()->payment_gateways();
    $gateway  = $gateways['stripe'] ?? null;
    if ( ! $gateway ) {
        $wc_refund->delete( true );
        return new WP_Error( 'mbp_refund_failed', 'Stripe-gatewayen är inte tillgänglig.', [ 'status' => 500 ] );
    }

    // Strikt kontroll mot `true` – process_refund() returnerar WP_Error,
    // false ELLER null vid fel (null vid t.ex. saknad _stripe_charge_captured-
    // flagga, se niptonline-shop.php). Bara true är en bekräftad lyckad
    // återbetalning; allt annat rullas tillbaka. En lösare kontroll (bara
    // mot WP_Error/false) skulle missa null-fallet och låta en order visas
    // som återbetald utan att Stripe faktiskt skickat tillbaka några pengar.
    $result = $gateway->process_refund( $order->get_id(), $amount, $full_reason );
    if ( true !== $result ) {
        $wc_refund->delete( true );
        $msg = is_wp_error( $result ) ? $result->get_error_message() : 'Okänt fel från Stripe (inget svar).';
        return new WP_Error( 'mbp_refund_failed', 'Återbetalningen misslyckades: ' . $msg, [ 'status' => 500 ] );
    }

    $order = wc_get_order( $order->get_id() ); // färsk, efter gatewayens egna uppdateringar
    return rest_ensure_response( mbp_portal_format_order( $order ) );
}

function mbp_portal_add_order_note( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $text          = sanitize_textarea_field( $req->get_param( 'text' ) ?? '' );
    // En kundanteckning mejlas till kunden av WooCommerce – aldrig för Provitalia-ordrar.
    $customer_note = (bool) $req->get_param( 'customer_note' ) && ! mbp_portal_is_provitalia_order( $order );

    if ( ! $text ) {
        return new WP_Error( 'mbp_bad_request', 'Anteckningstext saknas.', [ 'status' => 400 ] );
    }

    $operator  = mbp_portal_get_current_user();
    $full_text = $text . ' [' . $operator['name'] . ']';
    $note_id   = $order->add_order_note( $full_text, $customer_note );

    return rest_ensure_response( [
        'id'     => $note_id,
        'text'   => $text,
        'author' => $operator['name'],
        'kind'   => $customer_note ? 'kund' : 'intern',
        't'      => current_time( 'c' ),
    ] );
}

function mbp_portal_send_customer_email( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    // Provitalia-ordrar: all patientkommunikation går via Provitalia.
    if ( mbp_portal_is_provitalia_order( $order ) ) {
        return new WP_Error( 'mbp_provitalia_no_patient_mail', 'Provitalia-patienter kontaktas aldrig från portalen. All kommunikation går via Provitalia.', [ 'status' => 403 ] );
    }

    $subject  = sanitize_text_field( $req->get_param( 'subject' ) ?? '' );
    $body     = wp_kses_post( $req->get_param( 'body' ) ?? '' );
    $to_email = $order->get_billing_email();

    if ( ! $subject || ! $body || ! $to_email ) {
        return new WP_Error( 'mbp_bad_request', 'Ämne, meddelande och mottagare krävs.', [ 'status' => 400 ] );
    }

    // Niptonline-ordrar: niptonline-mall, logga och avsändare info@niptonline.se
    // (samma väg som portalens övriga patientmejl). Fritexten escapeas och delas
    // upp i stycken vid tomma rader.
    if ( $order->get_meta( '_mbp_brand' ) === 'niptonline' ) {
        $plain  = sanitize_textarea_field( (string) $req->get_param( 'body' ) );
        $paras  = array_filter( array_map( 'trim', preg_split( '/\R{2,}/', $plain ) ) );
        $inner  = '';
        foreach ( $paras as $para ) {
            $inner .= '<p>' . nl2br( esc_html( $para ) ) . '</p>';
        }
        $sent = $inner !== '' && mbp_portal_send_patient_mail(
            $order, $to_email, $subject, $inner, '', '', '', $subject, $subject
        );
        if ( ! $sent ) {
            return new WP_Error( 'mbp_mail_failed', 'Mejlet kunde inte skickas. Kontrollera SMTP-inställningarna.', [ 'status' => 500 ] );
        }
        $operator = mbp_portal_get_current_user();
        $order->add_order_note( 'Mejl skickat till patient av ' . $operator['name'] . ': "' . $subject . '"', false );
        return rest_ensure_response( [ 'ok' => true ] );
    }

    $headers  = [ 'Content-Type: text/html; charset=UTF-8' ];
    $from_name  = get_bloginfo( 'name' );
    $from_email = get_option( 'admin_email' );
    $headers[]  = "From: {$from_name} <{$from_email}>";

    $sent = wp_mail( $to_email, $subject, nl2br( $body ), $headers );

    if ( ! $sent ) {
        return new WP_Error( 'mbp_mail_failed', 'Mejlet kunde inte skickas. Kontrollera SMTP-inställningarna.', [ 'status' => 500 ] );
    }

    $operator = mbp_portal_get_current_user();
    $order->add_order_note( 'Mejl skickat till kund av ' . $operator['name'] . ': "' . $subject . '"', false );

    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_portal_assign_order( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $assignee_id = $req->get_param( 'user_id' ) !== null ? (int) $req->get_param( 'user_id' ) : null;
    $operator    = mbp_portal_get_current_user();

    if ( $assignee_id ) {
        $assignee = mbp_portal_get_user_by_id( $assignee_id );
        if ( ! $assignee ) {
            return new WP_Error( 'mbp_not_found', 'Användaren hittades inte.', [ 'status' => 404 ] );
        }
        $order->update_meta_data( '_mbp_portal_assignee', $assignee_id );
        $order->add_order_note( 'Tilldelad ' . $assignee['name'] . ' av ' . $operator['name'] . '.', false );
    } else {
        $order->delete_meta_data( '_mbp_portal_assignee' );
        $order->add_order_note( 'Tilldelning borttagen av ' . $operator['name'] . '.', false );
    }

    $order->save();
    return rest_ensure_response( mbp_portal_format_order( $order ) );
}

/**
 * Provkit-ID: numret på provkitet som skickats hem till patienten. Används för att
 * identifiera patienten i labbets remisssystem, så det måste vara exakt och unikt.
 * Tillåter bokstäver, siffror och bindestreck (inga mellanslag). Tomt värde rensar fältet.
 * Ett ID som redan sitter på en annan order avvisas – annars kan två patienter få samma ID.
 */
function mbp_portal_set_kit_id( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $kit_id = trim( (string) ( $req->get_param( 'kit_id' ) ?? '' ) );

    if ( $kit_id !== '' ) {
        if ( strlen( $kit_id ) > 40 || ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9\-]*$/', $kit_id ) ) {
            return new WP_Error(
                'mbp_bad_request',
                'Provkit-ID får bara innehålla siffror, bokstäver och bindestreck (utan mellanslag), högst 40 tecken.',
                [ 'status' => 400 ]
            );
        }

        $dupes = wc_get_orders( [
            'type'       => 'shop_order',
            'limit'      => 1,
            'exclude'    => [ $order->get_id() ],
            'meta_key'   => '_mbp_kit_id',
            'meta_value' => $kit_id,
            'return'     => 'ids',
        ] );
        if ( ! empty( $dupes ) ) {
            $other = wc_get_order( (int) $dupes[0] );
            return new WP_Error(
                'mbp_kit_id_taken',
                'Provkit-ID ' . $kit_id . ' är redan registrerat på order #' . ( $other ? $other->get_order_number() : $dupes[0] ) . '.',
                [ 'status' => 409 ]
            );
        }
    }

    $old = (string) $order->get_meta( '_mbp_kit_id' );
    if ( $old === $kit_id ) {
        return rest_ensure_response( [ 'kitId' => $kit_id !== '' ? $kit_id : null ] );
    }

    if ( $kit_id === '' ) {
        $order->delete_meta_data( '_mbp_kit_id' );
    } else {
        $order->update_meta_data( '_mbp_kit_id', $kit_id );
    }
    $order->save();

    $operator = mbp_portal_get_current_user();
    $order->add_order_note( sprintf(
        'Provkit-ID %s av %s: %s%s.',
        $kit_id === '' ? 'borttaget' : ( $old === '' ? 'satt' : 'ändrat' ),
        $operator['name'],
        $kit_id === '' ? $old : $kit_id,
        ( $old !== '' && $kit_id !== '' ) ? ' (var ' . $old . ')' : ''
    ), false );
    mbp_portal_write_extended_log( 'KIT-ID-SATT', $order->get_id(), $operator );

    return rest_ensure_response( [ 'kitId' => $kit_id !== '' ? $kit_id : null ] );
}

/**
 * "Remiss skickad i Giddir": manuell markering på ordern. Giddir kommunicerar inte med portalen,
 * så personalen bockar av själva när remissen är skickad. Skild från "Flytta till Giddir"
 * (journal, `_mbp_giddir_moved_at`), som raderar känsliga uppgifter.
 *
 * sent=true sätter tidpunkt + vem som markerade; sent=false tar bort markeringen (ångra).
 * Idempotent: ett andra "skickad" skriver inte över första tidpunkten.
 */
function mbp_portal_set_remiss_giddir( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $param = $req->get_param( 'sent' );
    $sent  = null === $param ? true : rest_sanitize_boolean( $param );
    $had   = (string) $order->get_meta( '_mbp_remiss_giddir_at' );

    $state = static function ( WC_Order $o ): array {
        return [
            'remissGiddirAt' => (string) $o->get_meta( '_mbp_remiss_giddir_at' ) ?: null,
            'remissGiddirBy' => (string) $o->get_meta( '_mbp_remiss_giddir_by' ) ?: null,
            'provitalia'     => mbp_pv_order_view( $o ),
        ];
    };
    $is_pv = mbp_portal_is_provitalia_order( $order );

    // Provitalia: när notisen redan kommit fram till Provitalia går markeringen inte att ångra
    // (deras patient har då fått besked att gå och provta).
    if ( $is_pv && ! $sent && $had !== '' ) {
        foreach ( mbp_pv_wh_events( $order ) as $ev ) {
            if ( $ev['event'] === 'referral_sent' && $ev['status'] === 'delivered' ) {
                return new WP_Error( 'mbp_provitalia_notified', 'Provitalia har redan fått beskedet om remissen och markeringen kan inte ångras.', [ 'status' => 409 ] );
            }
        }
    }

    if ( ( $sent && $had !== '' ) || ( ! $sent && $had === '' ) ) {
        return rest_ensure_response( $state( $order ) );
    }

    $operator = mbp_portal_get_current_user();
    if ( $sent ) {
        $order->update_meta_data( '_mbp_remiss_giddir_at', current_time( 'mysql' ) );
        $order->update_meta_data( '_mbp_remiss_giddir_by', (string) $operator['name'] );
    } else {
        $order->delete_meta_data( '_mbp_remiss_giddir_at' );
        $order->delete_meta_data( '_mbp_remiss_giddir_by' );
    }
    $order->save();

    if ( $is_pv ) {
        if ( $sent ) {
            mbp_pv_wh_enqueue( $order, 'referral_sent' ); // notis till Provitalia (skickas direkt, annars köas den)
        } else {
            // ångrad innan notisen kommit fram: ta bort den väntande händelsen så den inte skickas senare
            mbp_pv_wh_save_events( $order, array_values( array_filter( mbp_pv_wh_events( $order ), static fn( $e ) => $e['event'] !== 'referral_sent' ) ) );
        }
    }

    $order->add_order_note( sprintf(
        $sent ? 'Remiss markerad som skickad i Giddir av %s.' : 'Markeringen "Remiss skickad i Giddir" borttagen av %s.',
        $operator['name']
    ), false );
    mbp_portal_write_extended_log( $sent ? 'REMISS-GIDDIR-SATT' : 'REMISS-GIDDIR-BORTTAGEN', $order->get_id(), $operator );

    return rest_ensure_response( $state( $order ) );
}

/**
 * "Överförd till Dr.Portal": manuell markering på ordern att patienten lagts in i Geneplanets
 * läkarportal (Dr.Portal). Dr.Portal kommunicerar inte med portalen, så personalen bockar av själva.
 * Samma upplägg som mbp_portal_set_remiss_giddir(), med egna fält (`_mbp_dr_portal_at/_by`).
 *
 * sent=true sätter tidpunkt + vem som markerade; sent=false tar bort markeringen (ångra).
 * Idempotent: ett andra "överförd" skriver inte över första tidpunkten.
 */
function mbp_portal_set_dr_portal( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $param = $req->get_param( 'sent' );
    $sent  = null === $param ? true : rest_sanitize_boolean( $param );
    $had   = (string) $order->get_meta( '_mbp_dr_portal_at' );

    $state = static function ( WC_Order $o ): array {
        return [
            'drPortalAt' => (string) $o->get_meta( '_mbp_dr_portal_at' ) ?: null,
            'drPortalBy' => (string) $o->get_meta( '_mbp_dr_portal_by' ) ?: null,
        ];
    };

    if ( ( $sent && $had !== '' ) || ( ! $sent && $had === '' ) ) {
        return rest_ensure_response( $state( $order ) );
    }

    $operator = mbp_portal_get_current_user();
    if ( $sent ) {
        $order->update_meta_data( '_mbp_dr_portal_at', current_time( 'mysql' ) );
        $order->update_meta_data( '_mbp_dr_portal_by', (string) $operator['name'] );
    } else {
        $order->delete_meta_data( '_mbp_dr_portal_at' );
        $order->delete_meta_data( '_mbp_dr_portal_by' );
    }
    $order->save();

    $order->add_order_note( sprintf(
        $sent ? 'Markerad som överförd till Dr.Portal av %s.' : 'Markeringen "Överförd till Dr.Portal" borttagen av %s.',
        $operator['name']
    ), false );
    mbp_portal_write_extended_log( $sent ? 'DR-PORTAL-SATT' : 'DR-PORTAL-BORTTAGEN', $order->get_id(), $operator );

    return rest_ensure_response( $state( $order ) );
}

/**
 * "Fraktsedel skapad hos PostNord": manuell markering på ordern. Fraktsedeln skapas i PostNords egen
 * webbtjänst (ingen API-koppling), så personalen bockar av själva. Samma upplägg som
 * mbp_portal_set_postnord(), med egna fält (`_mbp_postnord_at/_by`).
 *
 * sent=true sätter tidpunkt + vem som markerade; sent=false tar bort markeringen (ångra).
 * Idempotent: ett andra "överförd" skriver inte över första tidpunkten.
 */
function mbp_portal_set_postnord( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $param = $req->get_param( 'sent' );
    $sent  = null === $param ? true : rest_sanitize_boolean( $param );
    $had   = (string) $order->get_meta( '_mbp_postnord_at' );

    $state = static function ( WC_Order $o ): array {
        return [
            'postnordAt' => (string) $o->get_meta( '_mbp_postnord_at' ) ?: null,
            'postnordBy' => (string) $o->get_meta( '_mbp_postnord_by' ) ?: null,
        ];
    };

    if ( ( $sent && $had !== '' ) || ( ! $sent && $had === '' ) ) {
        return rest_ensure_response( $state( $order ) );
    }

    $operator = mbp_portal_get_current_user();
    if ( $sent ) {
        $order->update_meta_data( '_mbp_postnord_at', current_time( 'mysql' ) );
        $order->update_meta_data( '_mbp_postnord_by', (string) $operator['name'] );
    } else {
        $order->delete_meta_data( '_mbp_postnord_at' );
        $order->delete_meta_data( '_mbp_postnord_by' );
    }
    $order->save();

    $order->add_order_note( sprintf(
        $sent ? 'Fraktsedel markerad som skapad hos PostNord av %s.' : 'Markeringen "Fraktsedel skapad" (PostNord) borttagen av %s.',
        $operator['name']
    ), false );
    mbp_portal_write_extended_log( $sent ? 'POSTNORD-SATT' : 'POSTNORD-BORTTAGEN', $order->get_id(), $operator );

    return rest_ensure_response( $state( $order ) );
}

function mbp_portal_flag_order( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $flagged = ! (bool) $order->get_meta( '_mbp_portal_flagged' );
    $order->update_meta_data( '_mbp_portal_flagged', $flagged ? '1' : '' );
    $order->save();

    return rest_ensure_response( [ 'flaggad' => $flagged ] );
}
