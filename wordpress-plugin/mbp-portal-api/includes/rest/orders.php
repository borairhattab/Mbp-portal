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

    register_rest_route( $ns, '/orders/(?P<id>\d+)/kit-id/replace', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_replace_kit_id',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/remiss-giddir', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_set_remiss_giddir',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/remisser-skickade', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_set_remisser_done',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/remiss-lp', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_set_remiss_lp',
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
        'market'          => mbp_portal_order_market( $order ),
        'currency'        => (string) $order->get_currency(),
        'sekRatio'        => mbp_market_sek_ratio_saved( $order ),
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
        // Varje återbetalning med anledning (och operatör inom hakparentes) – visas i varningsrutan på orderdetaljen.
        'refunds'         => array_values( array_map( static function ( $r ) {
            return [
                'id'     => $r->get_id(),
                'amount' => abs( (float) $r->get_amount() ),
                'reason' => (string) $r->get_reason(),
                't'      => mbp_portal_wc_datetime_to_iso( $r->get_date_created() ),
            ];
        }, $order->get_refunds() ) ),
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
        'hdReopened'      => (string) $order->get_meta( '_mbp_hd_reopened_at' ) !== '' && $order->get_meta( '_mbp_hd_status' ) === 'submitted',
        'hdAccess'        => function_exists( 'mbp_hd_patient_access' ) ? mbp_hd_patient_access( $order ) : 'none',
        'hdSentAt'        => $order->get_meta( '_mbp_hd_sent_at' ) ?: null,
        'hdSubmittedAt'   => $order->get_meta( '_mbp_hd_submitted_at' ) ?: null,
        'hdDeletedAt'     => $order->get_meta( '_mbp_hd_deleted_at' ) ?: null,
        'samplingStatus'      => $order->get_meta( '_mbp_sampling_status' ) ?: 'none',
        'samplingSentAt'      => $order->get_meta( '_mbp_sampling_sent_at' ) ?: null,
        'samplingDate'        => $order->get_meta( '_mbp_sampling_date' ) ?: null,
        'samplingTime'        => $order->get_meta( '_mbp_sampling_time' ) ?: null,
        'samplingComment'     => $order->get_meta( '_mbp_sampling_comment' ) ?: null,
        'samplingSubmittedAt' => $order->get_meta( '_mbp_sampling_submitted_at' ) ?: null,
        // Klinikportalen (Strömstad): vald klinik och när kliniken registrerade provtagningen.
        'clinicId'            => (int) $order->get_meta( '_mbp_clinic_id' ) ?: null,
        'clinicSampledAt'     => $order->get_meta( '_mbp_clinic_sampled_at' ) ?: null,
        'clinicBookedAt'      => function_exists( 'mbp_clinic_booking_at' ) ? mbp_clinic_booking_at( $order ) : null,
        'clinicBookedBy'      => (string) $order->get_meta( '_mbp_clinic_booked_by' ) ?: null,
        // Norska ordrar: klinikvalet från kassan (lista och orderdetalj) och om patienten vill ha hjälp med tidbokning.
        'noClinic'            => function_exists( 'mbp_no_clinic_choice_view' ) ? mbp_no_clinic_choice_view( $order ) : null,
        'niptProcessSentAt'   => $order->get_meta( '_mbp_nipt_token_sent_at' ) ?: null,
        'niptLastSeenAt'      => $order->get_meta( '_mbp_nipt_last_seen_at' ) ?: null,
        'niptResultDeliveredAt' => $order->get_meta( '_mbp_nipt_result_delivered_at' ) ?: null,
        'niptClosedAt'    => $order->get_meta( '_mbp_nipt_closed_at' ) ?: null,
        'viviHdSentAt'    => $order->get_meta( '_mbp_vivi_hd_sent_at' ) ?: null,   // hälsodeklarationen skickad till Vivi Care
        // Patientenkät: skickad (personal) och besvarad (markör, aldrig själva svaret).
        'niptSurveySentAt' => $order->get_meta( '_mbp_nipt_survey_sent_at' ) ?: null,
        'niptSurveyShownAt' => $order->get_meta( '_mbp_nipt_survey_shown_at' ) ?: null,
        'niptSurveyDone'   => (bool) $order->get_meta( '_mbp_nipt_survey_done_at' ),
        'messageThreadStatus' => $order->get_meta( '_mbp_message_thread_status' ) ?: 'open',
        'unseenEventTypes' => mbp_portal_get_unseen_event_types_for_order( $order->get_id() ),
        'created'         => mbp_portal_wc_datetime_to_iso( $date_created ) ?? '',
        'notes'           => $notes,
        'assignee'        => (int) $order->get_meta( '_mbp_portal_assignee' ) ?: null,
        'kitId'           => (string) $order->get_meta( '_mbp_kit_id' ) ?: null,
        // Tidigare (förbrukade/ersatta) provkit, nyast först. Kommentaren visas bara i orderns egen vy.
        'kitIdHistory'    => mbp_portal_kit_history( $order ),
        // Manuell markering: remissen är skickad i Giddir (Giddir pratar inte med portalen).
        'remissGiddirAt'  => (string) $order->get_meta( '_mbp_remiss_giddir_at' ) ?: null,
        'remissGiddirBy'  => (string) $order->get_meta( '_mbp_remiss_giddir_by' ) ?: null,
        // Manuell markering: remissen är skickad i LabPortalen (Synlab + Unilabs). Pratar inte med portalen.
        'remissLpAt'      => (string) $order->get_meta( '_mbp_remiss_lp_at' ) ?: null,
        'remissLpBy'      => (string) $order->get_meta( '_mbp_remiss_lp_by' ) ?: null,
        // Provitalia: "Remisser skickade" (båda remissystemen klara). Det är den som skickar webhooken referral_sent.
        'remisserDoneAt'  => (string) $order->get_meta( '_mbp_remisser_done_at' ) ?: null,
        'remisserDoneBy'  => (string) $order->get_meta( '_mbp_remisser_done_by' ) ?: null,
        // Provitalia: partnerns order-id, paketnyckel, steg och webhook-händelser (null för andra ordrar).
        'provitalia'      => mbp_pv_order_view( $order ),
        // niptonline: provsvars-PDF och reveal-kuvert (inga hemligheter, bara status). null för andra ordrar.
        'niptDelivery'    => mbp_dl_order_view( $order ),
        // Manuell markering: patienten är överförd till Geneplanets Dr.Portal.
        'drPortalAt'      => (string) $order->get_meta( '_mbp_dr_portal_at' ) ?: null,
        'drPortalBy'      => (string) $order->get_meta( '_mbp_dr_portal_by' ) ?: null,
        // Manuell markering: fraktsedel skapad hos PostNord.
        'postnordAt'      => (string) $order->get_meta( '_mbp_postnord_at' ) ?: null,
        'postnordBy'      => (string) $order->get_meta( '_mbp_postnord_by' ) ?: null,
        // Fraktsedel skapad via PostNord-API: försändelsenummer för utgående kit och retur (null = ej bokad via API).
        'pnOutId'         => (string) $order->get_meta( '_mbp_pn_out_id' ) ?: null,
        'pnRetId'         => (string) $order->get_meta( '_mbp_pn_ret_id' ) ?: null,
        'pnBookedAt'      => (string) $order->get_meta( '_mbp_pn_booked_at' ) ?: null,
        // Paketbyten (uppgradering/nedgradering) på ordern, äldst först. Se includes/package-change.php.
        'packageChanges'  => function_exists( 'mbp_pkg_changes_public' ) ? mbp_pkg_changes_public( $order ) : [],
        // Bara en flagga – själva gclid lämnar aldrig servern till portalen.
        'fromAds'         => mbp_portal_attr_from_ads( $order ),
        // Första/sista annonsklicket: bara för ägare (annars null). Se niptonline-attribution.php.
        'attribution'     => $attr['attribution'],
        'adCampaign'      => $attr['adCampaign'],
        'adTerm'          => $attr['adTerm'],
        // Ekonomi: markerad som test (räknas inte i översiktens siffror). Sätts bara av ägare, se finance.php.
        'financeExcluded' => (bool) $order->get_meta( '_mbp_finance_exclude' ),
        'flaggad'         => (bool) $order->get_meta( '_mbp_portal_flagged' ),
        'flaggadAv'       => (string) $order->get_meta( '_mbp_portal_flagged_by' ) ?: null,
        'flaggadAt'       => (string) $order->get_meta( '_mbp_portal_flagged_at' ) ?: null,
        'flaggadNot'      => (string) $order->get_meta( '_mbp_portal_flagged_note' ) ?: null,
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
    $search_n      = mbp_portal_order_label_number( $search ); // 'PV3882' söker på ordernumret 3882
    if ( $search_n !== null ) $search = $search_n;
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

        // Flaggade avbrutna/misslyckade ordrar tas alltid med (oavsett ålder) så att filtret "Flaggade" är komplett.
        // Portalen slår ihop listan på order-id, så dubbletter mot raderna ovan är ofarliga.
        $flagged_extra = wc_get_orders( [
            'type'       => 'shop_order',
            'limit'      => 50,
            'orderby'    => 'date',
            'order'      => 'DESC',
            'status'     => [ 'wc-failed', 'wc-cancelled' ],
            'meta_key'   => '_mbp_portal_flagged',
            'meta_value' => '1',
        ] );
        foreach ( (array) $flagged_extra as $fo ) {
            if ( is_a( $fo, 'WC_Order_Refund' ) ) continue;
            $formatted[] = mbp_portal_format_order( $fo );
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

    // niptonline: "Färdigbehandlad" = provkitet är skickat (mejlet "Ditt provkit är på väg"). Provkit-ID måste
    // vara registrerat först, annars vet vi inte vilket kit patienten fått.
    if ( $wc_status === 'completed' && $order->get_status() !== 'completed'
        && $order->get_meta( '_mbp_brand' ) === 'niptonline'
        && trim( (string) $order->get_meta( '_mbp_kit_id' ) ) === '' ) {
        return new WP_Error(
            'mbp_kit_id_missing',
            'Provkit-ID saknas. Registrera Provkit-ID innan ordern markeras som skickad.',
            [ 'status' => 409 ]
        );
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
/*
 * Håller tillbaka WooCommerce:s återbetalningsmejl tills Stripe bekräftat.
 *
 * wc_create_refund() skickar kundmejlet ("Vi har återbetalat …") i samma stund som
 * återbetalningsposten skapas, alltså INNAN gatewayen anropat Stripe. Misslyckas
 * Stripe rullas posten tillbaka, men patienten har då redan fått mejlet.
 *
 * Lösning: koppla bort WooCommerce:s mejl-callbacks (skicka direkt ELLER köa) under
 * själva wc_create_refund(), notera vilken händelse som utlöstes, och avfyra
 * notifieringen manuellt först när process_refund() gett true. Se
 * mbp_portal_refund_mail_hold_start / _stop / _send.
 */
const MBP_PORTAL_REFUND_MAIL_ACTIONS = [ 'woocommerce_order_partially_refunded', 'woocommerce_order_fully_refunded' ];

function mbp_portal_refund_mail_block_enabled(): bool { return false; }

function mbp_portal_refund_mail_hold_start(): stdClass {
    $h = new stdClass();
    $h->event   = null;   // [ 'partial'|'full', order_id, refund_id ]
    $h->removed = [];     // [ [action, callback], … ] som ska återställas
    $h->blocked = false;  // reservläge: stäng av via woocommerce_email_enabled_*

    $h->cap_partial = static function ( $oid, $rid = 0 ) use ( $h ) { $h->event = [ 'partial', (int) $oid, (int) $rid ]; };
    $h->cap_full    = static function ( $oid, $rid = 0 ) use ( $h ) { $h->event = [ 'full', (int) $oid, (int) $rid ]; };
    add_action( 'woocommerce_order_partially_refunded', $h->cap_partial, 5, 2 );
    add_action( 'woocommerce_order_fully_refunded',     $h->cap_full,    5, 2 );

    foreach ( MBP_PORTAL_REFUND_MAIL_ACTIONS as $action ) {
        foreach ( [ 'send_transactional_email', 'queue_transactional_email' ] as $method ) {
            $cb = [ 'WC_Emails', $method ];
            $prio = has_action( $action, $cb );
            if ( $prio !== false && remove_action( $action, $cb, $prio ) ) {
                $h->removed[] = [ $action, $cb, $prio ];
            }
        }
    }
    if ( ! $h->removed ) {
        // Hittade inte WooCommerce:s callbacks (ändrad intern struktur?) – stäng i stället av
        // mejlen via enabled-filtret så att inget går iväg i förtid.
        add_filter( 'woocommerce_email_enabled_customer_refunded_order',           'mbp_portal_refund_mail_block_enabled', 9999 );
        add_filter( 'woocommerce_email_enabled_customer_partially_refunded_order', 'mbp_portal_refund_mail_block_enabled', 9999 );
        $h->blocked = true;
    }
    return $h;
}

/** Återställ allt som hold_start ändrade. Skickar inget; händelsen finns kvar i $h->event. */
function mbp_portal_refund_mail_hold_stop( stdClass $h ): void {
    remove_action( 'woocommerce_order_partially_refunded', $h->cap_partial, 5 );
    remove_action( 'woocommerce_order_fully_refunded',     $h->cap_full,    5 );
    foreach ( $h->removed as [ $action, $cb, $prio ] ) {
        add_action( $action, $cb, $prio, 10 );
    }
    $h->removed = [];
    if ( $h->blocked ) {
        remove_filter( 'woocommerce_email_enabled_customer_refunded_order',           'mbp_portal_refund_mail_block_enabled', 9999 );
        remove_filter( 'woocommerce_email_enabled_customer_partially_refunded_order', 'mbp_portal_refund_mail_block_enabled', 9999 );
        $h->blocked = false;
    }
}

/** Skicka det tillbakahållna mejlet (anropas först när Stripe bekräftat). Ett mejlfel får inte välta en lyckad återbetalning. */
function mbp_portal_refund_mail_hold_send( stdClass $h ): void {
    if ( ! $h->event ) return;
    [ $kind, $oid, $rid ] = $h->event;
    $h->event = null; // aldrig två gånger
    try {
        do_action( $kind === 'full' ? 'woocommerce_order_fully_refunded_notification' : 'woocommerce_order_partially_refunded_notification', $oid, $rid );
    } catch ( Throwable $e ) {
        error_log( 'mbp-portal: återbetalningsmejl för order ' . $oid . ' misslyckades: ' . $e->getMessage() );
    }
}

/**
 * En hel återbetalning sätter ordern till "refunded" direkt i wc_create_refund(), före Stripe-anropet.
 * Om Stripe sedan nekar tas återbetalningen bort men statusen blir kvar – återställ den här.
 * Mejl stängs av under återställningen så att kunden inte får t.ex. ett nytt "slutförd"-mejl.
 */
function mbp_portal_refund_restore_status( int $order_id, string $prev_status ): void {
    $o = wc_get_order( $order_id );
    if ( ! $o || $prev_status === '' || $o->get_status() === $prev_status ) {
        return;
    }
    add_filter( 'pre_wp_mail', '__return_true', 9999 );
    try {
        $o->update_status( $prev_status, 'Status återställd: Stripe-återbetalningen misslyckades. ' );
    } catch ( \Throwable $e ) {
        error_log( '[mbp-portal] kunde inte återställa orderstatus efter misslyckad återbetalning: ' . $e->getMessage() );
    } finally {
        remove_filter( 'pre_wp_mail', '__return_true', 9999 );
    }
}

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

    // Kundmejlet hålls tillbaka tills Stripe bekräftat (se mbp_portal_refund_mail_hold_start).
    $prev_status = $order->get_status();
    $mail_hold   = mbp_portal_refund_mail_hold_start();
    try {
        $wc_refund = wc_create_refund( [
            'order_id' => $order->get_id(),
            'amount'   => $amount,
            'reason'   => $full_reason,
        ] );
    } finally {
        mbp_portal_refund_mail_hold_stop( $mail_hold );
    }
    if ( is_wp_error( $wc_refund ) ) {
        return new WP_Error( 'mbp_refund_failed', 'Kunde inte skapa återbetalningen: ' . $wc_refund->get_error_message(), [ 'status' => 500 ] );
    }

    $gateways = WC()->payment_gateways()->payment_gateways();
    $gateway  = $gateways['stripe'] ?? null;
    if ( ! $gateway ) {
        $wc_refund->delete( true );
        mbp_portal_refund_restore_status( $order->get_id(), $prev_status );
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
        mbp_portal_refund_restore_status( $order->get_id(), $prev_status );
        $msg = is_wp_error( $result ) ? $result->get_error_message() : 'Okänt fel från Stripe (inget svar).';
        return new WP_Error( 'mbp_refund_failed', 'Återbetalningen misslyckades: ' . $msg, [ 'status' => 500 ] );
    }

    // Stripe har bekräftat (true) – först nu får patienten sitt återbetalningsmejl.
    mbp_portal_refund_mail_hold_send( $mail_hold );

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

        // Bara aktiva ordrar håller ID:t upptaget. Avbrutna, misslyckade och återbetalda
        // ordrar släpper det (kitet är då antingen aldrig skickat, returnerat oanvänt eller
        // förbrukat – ett förbrukat kit-ID dyker ändå aldrig upp igen). ID:t ligger kvar
        // på den gamla ordern som historik.
        $dupes = wc_get_orders( [
            'type'       => 'shop_order',
            'status'     => [ 'pending', 'processing', 'on-hold', 'completed' ],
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

    // Samma ID kan sitta kvar på en avbruten/återbetald order – notera det så det syns.
    $inactive_note = '';
    if ( $kit_id !== '' ) {
        $inactive = wc_get_orders( [
            'type'       => 'shop_order',
            'status'     => [ 'cancelled', 'failed', 'refunded' ],
            'limit'      => 1,
            'exclude'    => [ $order->get_id() ],
            'meta_key'   => '_mbp_kit_id',
            'meta_value' => $kit_id,
            'return'     => 'ids',
        ] );
        if ( ! empty( $inactive ) ) {
            $prev = wc_get_order( (int) $inactive[0] );
            $inactive_note = ' Obs: ID:t fanns tidigare på ' . ( $prev ? wc_get_order_status_name( $prev->get_status() ) : 'inaktiv' )
                . ' order #' . ( $prev ? $prev->get_order_number() : $inactive[0] ) . '.';
        }
    }

    $operator = mbp_portal_get_current_user();
    $order->add_order_note( sprintf(
        'Provkit-ID %s av %s: %s%s.%s',
        $kit_id === '' ? 'borttaget' : ( $old === '' ? 'satt' : 'ändrat' ),
        $operator['name'],
        $kit_id === '' ? $old : $kit_id,
        ( $old !== '' && $kit_id !== '' ) ? ' (var ' . $old . ')' : '',
        $inactive_note
    ), false );
    mbp_portal_write_extended_log( 'KIT-ID-SATT', $order->get_id(), $operator );

    return rest_ensure_response( [ 'kitId' => $kit_id !== '' ? $kit_id : null ] );
}

/** Tidigare provkit på ordern (lista med id, note, replacedAt, replacedBy, samplingDate, samplingTime), nyast först. */
function mbp_portal_kit_history( WC_Order $order ): array {
    $raw = (string) $order->get_meta( '_mbp_kit_id_history' );
    if ( $raw === '' ) return [];
    $list = json_decode( $raw, true );
    return is_array( $list ) ? array_values( $list ) : [];
}

/**
 * Nytt provkit: patienten har förbrukat sitt kit och får ett nytt. Det aktuella ID:t flyttas till historiken
 * (med kommentar, vem och när), det nya blir aktuellt, och allt som hörde till det gamla kitet nollställs:
 *  - fraktsedel (PostNord), remisser (Giddir + LabPortalen, "Remisser skickade") och Dr.Portal-överföring
 *    så att ordern dyker upp i "Remisser att skicka" igen,
 *  - patientens provtagningsrapport (datum/tid/kommentar), så att patienten är tillbaka på steget "Provtagning".
 * Hälsodeklarationen gäller fortfarande. Ingen status ändras och ingen avisering skickas till patienten.
 * "Ändra" (mbp_portal_set_kit_id) är kvar för rena felskrivningar och sparar ingen historik.
 */
function mbp_portal_replace_kit_id( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) {
        return new WP_Error( 'mbp_bad_request', 'Nytt provkit kan bara registreras på niptonline-ordrar.', [ 'status' => 400 ] );
    }
    if ( $order->get_meta( '_mbp_nipt_closed_at' ) || $order->get_meta( '_mbp_nipt_result_delivered_at' ) ) {
        return new WP_Error( 'mbp_conflict', 'Ärendet är avslutat eller provsvaret är levererat. Nytt provkit kan inte registreras.', [ 'status' => 409 ] );
    }

    $old = trim( (string) $order->get_meta( '_mbp_kit_id' ) );
    if ( $old === '' ) {
        return new WP_Error( 'mbp_bad_request', 'Ordern har inget Provkit-ID att byta ut. Registrera ID:t på vanligt sätt.', [ 'status' => 400 ] );
    }

    $new = trim( (string) ( $req->get_param( 'kit_id' ) ?? '' ) );
    if ( $new === '' || strlen( $new ) > 40 || ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9\-]*$/', $new ) ) {
        return new WP_Error(
            'mbp_bad_request',
            'Provkit-ID får bara innehålla siffror, bokstäver och bindestreck (utan mellanslag), högst 40 tecken.',
            [ 'status' => 400 ]
        );
    }
    if ( strcasecmp( $new, $old ) === 0 ) {
        return new WP_Error( 'mbp_bad_request', 'Det nya Provkit-ID:t är samma som det aktuella.', [ 'status' => 400 ] );
    }

    $note = sanitize_text_field( (string) ( $req->get_param( 'note' ) ?? '' ) );
    $note = trim( function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 140 ) : substr( $note, 0, 140 ) );

    // En redan bokad fraktsedel: hör den till det gamla kitet (arkiveras, standard) eller till det nya (behålls)?
    $shipping = (string) ( $req->get_param( 'shipping' ) ?? 'archive' );
    if ( ! in_array( $shipping, [ 'archive', 'keep' ], true ) ) {
        return new WP_Error( 'mbp_bad_request', 'Ogiltigt val för fraktsedeln (archive eller keep).', [ 'status' => 400 ] );
    }

    $history = mbp_portal_kit_history( $order );
    foreach ( $history as $h ) {
        if ( isset( $h['id'] ) && strcasecmp( (string) $h['id'], $new ) === 0 ) {
            return new WP_Error( 'mbp_kit_id_taken', 'Provkit-ID ' . $new . ' har redan använts på den här ordern.', [ 'status' => 409 ] );
        }
    }

    // Får inte finnas som aktuellt ID, eller som tidigare ID, på någon annan aktiv order.
    $active = [ 'pending', 'processing', 'on-hold', 'completed' ];
    $dupes  = wc_get_orders( [
        'type' => 'shop_order', 'status' => $active, 'limit' => 1, 'exclude' => [ $order->get_id() ],
        'meta_key' => '_mbp_kit_id', 'meta_value' => $new, 'return' => 'ids',
    ] );
    if ( empty( $dupes ) ) {
        $dupes = wc_get_orders( [
            'type' => 'shop_order', 'status' => $active, 'limit' => 1, 'exclude' => [ $order->get_id() ], 'return' => 'ids',
            'meta_query' => [ [ 'key' => '_mbp_kit_id_history', 'value' => '"id":' . wp_json_encode( $new ), 'compare' => 'LIKE' ] ],
        ] );
    }
    if ( ! empty( $dupes ) ) {
        $other = wc_get_order( (int) $dupes[0] );
        return new WP_Error(
            'mbp_kit_id_taken',
            'Provkit-ID ' . $new . ' är redan registrerat på order #' . ( $other ? $other->get_order_number() : $dupes[0] ) . '.',
            [ 'status' => 409 ]
        );
    }

    $operator  = mbp_portal_get_current_user();
    $had_sampl = ( $order->get_meta( '_mbp_sampling_status' ) ?: 'none' ) === 'submitted';

    array_unshift( $history, [
        'id'           => $old,
        'note'         => $note !== '' ? $note : null,
        'replacedAt'   => current_time( 'mysql' ),
        'replacedBy'   => (string) $operator['name'],
        // Provtagningen som gjordes med det gamla kitet (bara datum/tid, inte patientens fritext).
        'samplingDate' => $had_sampl ? ( (string) $order->get_meta( '_mbp_sampling_date' ) ?: null ) : null,
        'samplingTime' => $had_sampl ? ( (string) $order->get_meta( '_mbp_sampling_time' ) ?: null ) : null,
    ] );

    $order->update_meta_data( '_mbp_kit_id', $new );
    $order->update_meta_data( '_mbp_kit_id_history', wp_json_encode( $history, JSON_UNESCAPED_UNICODE ) );

    // Nollställ allt som hörde till det gamla kitet. Fraktsedeln nollställs bara om den hörde till det gamla kitet.
    $ship = function_exists( 'mbp_pn_kit_change_shipping' ) ? mbp_pn_kit_change_shipping( $order, $shipping ) : 'none';
    foreach ( [
        '_mbp_remiss_giddir_at', '_mbp_remiss_giddir_by',
        '_mbp_remiss_lp_at', '_mbp_remiss_lp_by',
        '_mbp_remisser_done_at', '_mbp_remisser_done_by',
        '_mbp_dr_portal_at', '_mbp_dr_portal_by',
    ] as $k ) {
        $order->delete_meta_data( $k );
    }
    // Fraktsedeln (markeringen "Fraktsedel skapad") nollställs om den hörde till det gamla kitet. Behålls den
    // (bokad för det nya kitet) lämnas både bokningen och markeringen orörda.
    if ( $ship !== 'kept' ) {
        foreach ( [ '_mbp_postnord_at', '_mbp_postnord_by' ] as $k ) $order->delete_meta_data( $k );
    }
    if ( $had_sampl ) {
        foreach ( [ '_mbp_sampling_date', '_mbp_sampling_time', '_mbp_sampling_comment', '_mbp_sampling_submitted_at' ] as $k ) {
            $order->delete_meta_data( $k );
        }
        $order->update_meta_data( '_mbp_sampling_status', 'none' );
    }
    $order->save();

    $order->add_order_note( sprintf(
        'Nytt provkit registrerat av %s: %s (ersätter %s).%s %s och Dr.Portal-markeringar nollställda%s.%s',
        $operator['name'], $new, $old,
        $note !== '' ? ' Kommentar: ' . $note . '.' : '',
        $ship === 'kept' ? 'Remiss-' : 'Fraktsedel-, remiss-',
        $had_sampl ? ' samt rapporterad provtagning' : '',
        $ship === 'kept' ? ' Bokad fraktsedel behölls för det nya kitet.' : ( $ship === 'archived' ? ' Bokad fraktsedel arkiverades (etiketterna finns kvar i historiken).' : '' )
    ), false );
    mbp_portal_write_extended_log( 'KIT-ID-BYTT', $order->get_id(), $operator );

    return rest_ensure_response( mbp_portal_format_order( $order ) );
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

    // Provitalia: webhooken skickas inte av den här markeringen utan av "Remisser skickade". Är den redan satt
    // går Giddir-markeringen inte att ångra (ångra "Remisser skickade" först).
    if ( $is_pv && ! $sent && $had !== '' && (string) $order->get_meta( '_mbp_remisser_done_at' ) !== '' ) {
        return new WP_Error( 'mbp_remisser_done', 'Ångra "Remisser skickade" först.', [ 'status' => 409 ] );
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

    $order->add_order_note( sprintf(
        $sent ? 'Remiss markerad som skickad i Giddir av %s.' : 'Markeringen "Remiss skickad i Giddir" borttagen av %s.',
        $operator['name']
    ), false );
    mbp_portal_write_extended_log( $sent ? 'REMISS-GIDDIR-SATT' : 'REMISS-GIDDIR-BORTTAGEN', $order->get_id(), $operator );

    return rest_ensure_response( $state( $order ) );
}

/**
 * "Remiss skickad i LabPortalen": manuell markering på ordern, samma upplägg som Giddir-markeringen
 * (mbp_portal_set_remiss_giddir) men med egna fält (`_mbp_remiss_lp_at/_by`). LabPortalen kommunicerar inte
 * med portalen, så personalen bockar av själva när remisserna (Synlab + Unilabs) är skickade.
 * Idempotent: ett andra "skickad" skriver inte över första tidpunkten. sent=false tar bort markeringen.
 */
function mbp_portal_set_remiss_lp( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $param = $req->get_param( 'sent' );
    $sent  = null === $param ? true : rest_sanitize_boolean( $param );
    $had   = (string) $order->get_meta( '_mbp_remiss_lp_at' );

    $state = static function ( WC_Order $o ): array {
        return [
            'remissLpAt' => (string) $o->get_meta( '_mbp_remiss_lp_at' ) ?: null,
            'remissLpBy' => (string) $o->get_meta( '_mbp_remiss_lp_by' ) ?: null,
        ];
    };

    // Provitalia: är "Remisser skickade" satt går LabPortalen-markeringen inte att ångra (ångra den först).
    if ( ! $sent && $had !== '' && mbp_portal_is_provitalia_order( $order ) && (string) $order->get_meta( '_mbp_remisser_done_at' ) !== '' ) {
        return new WP_Error( 'mbp_remisser_done', 'Ångra "Remisser skickade" först.', [ 'status' => 409 ] );
    }

    if ( ( $sent && $had !== '' ) || ( ! $sent && $had === '' ) ) {
        return rest_ensure_response( $state( $order ) );
    }

    $operator = mbp_portal_get_current_user();
    if ( $sent ) {
        $order->update_meta_data( '_mbp_remiss_lp_at', current_time( 'mysql' ) );
        $order->update_meta_data( '_mbp_remiss_lp_by', (string) $operator['name'] );
    } else {
        $order->delete_meta_data( '_mbp_remiss_lp_at' );
        $order->delete_meta_data( '_mbp_remiss_lp_by' );
    }
    $order->save();

    $order->add_order_note( sprintf(
        $sent ? 'Remiss markerad som skickad i LabPortalen av %s.' : 'Markeringen "Remiss skickad i LabPortalen" borttagen av %s.',
        $operator['name']
    ), false );
    mbp_portal_write_extended_log( $sent ? 'REMISS-LP-SATT' : 'REMISS-LP-BORTTAGEN', $order->get_id(), $operator );

    return rest_ensure_response( $state( $order ) );
}

/**
 * "Remisser skickade" (bara Provitalia-ordrar): personalen har skickat remissen i BÅDA remissystemen
 * (Giddir + LabPortalen). Det är den här markeringen som skickar webhooken `referral_sent` till Provitalia,
 * och som gör att Provitalias patient får gå och provta. Giddir- och LabPortalen-markeringarna är bara
 * markeringar och skickar ingenting själva.
 *
 * sent=true kräver att båda markeringarna är satta (annars 409). sent=false tar bort markeringen, men när
 * notisen redan kommit fram till Provitalia går den inte att ångra (409): deras patient har då fått besked.
 * Ångras den innan notisen kommit fram tas den väntande händelsen bort så att den aldrig skickas senare.
 * Idempotent: ett andra "skickad" skriver inte över första tidpunkten och skickar ingen ny webhook.
 */
function mbp_portal_set_remisser_done( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }
    if ( ! mbp_portal_is_provitalia_order( $order ) ) {
        return new WP_Error( 'mbp_bad_request', '"Remisser skickade" gäller bara Provitalia-ordrar.', [ 'status' => 400 ] );
    }

    $param = $req->get_param( 'sent' );
    $sent  = null === $param ? true : rest_sanitize_boolean( $param );
    $had   = (string) $order->get_meta( '_mbp_remisser_done_at' );
    if ( $sent && $had === '' && mbp_pv_is_cancelled( $order ) ) {
        return new WP_Error( 'mbp_cancelled', 'Ordern är avbruten. Ångra avbrytandet först.', [ 'status' => 409 ] );
    }

    $state = static function ( WC_Order $o ): array {
        return [
            'remisserDoneAt' => (string) $o->get_meta( '_mbp_remisser_done_at' ) ?: null,
            'remisserDoneBy' => (string) $o->get_meta( '_mbp_remisser_done_by' ) ?: null,
            'provitalia'     => mbp_pv_order_view( $o ),
        ];
    };

    if ( $sent && $had === '' ) {
        if ( (string) $order->get_meta( '_mbp_remiss_giddir_at' ) === '' || (string) $order->get_meta( '_mbp_remiss_lp_at' ) === '' ) {
            return new WP_Error( 'mbp_remisser_missing', 'Markera först att remissen är skickad i både Giddir och LabPortalen.', [ 'status' => 409 ] );
        }
    }
    if ( ! $sent && $had !== '' ) {
        foreach ( mbp_pv_wh_events( $order ) as $ev ) {
            if ( $ev['event'] === 'referral_sent' && $ev['status'] === 'delivered' ) {
                return new WP_Error( 'mbp_provitalia_notified', 'Provitalia har redan fått beskedet om remisserna och markeringen kan inte ångras.', [ 'status' => 409 ] );
            }
        }
    }

    if ( ( $sent && $had !== '' ) || ( ! $sent && $had === '' ) ) {
        return rest_ensure_response( $state( $order ) );
    }

    $operator = mbp_portal_get_current_user();
    if ( $sent ) {
        $order->update_meta_data( '_mbp_remisser_done_at', current_time( 'mysql' ) );
        $order->update_meta_data( '_mbp_remisser_done_by', (string) $operator['name'] );
    } else {
        $order->delete_meta_data( '_mbp_remisser_done_at' );
        $order->delete_meta_data( '_mbp_remisser_done_by' );
    }
    $order->save();

    if ( $sent ) {
        mbp_pv_wh_enqueue( $order, 'referral_sent' ); // notis till Provitalia (skickas direkt, annars köas den)
    } else {
        // ångrad innan notisen kommit fram: ta bort den väntande händelsen så den inte skickas senare
        mbp_pv_wh_save_events( $order, array_values( array_filter( mbp_pv_wh_events( $order ), static fn( $e ) => $e['event'] !== 'referral_sent' ) ) );
    }

    $order->add_order_note( sprintf(
        $sent ? 'Remisser markerade som skickade (Giddir + LabPortalen) av %s.' : 'Markeringen "Remisser skickade" borttagen av %s.',
        $operator['name']
    ), false );
    mbp_portal_write_extended_log( $sent ? 'REMISSER-KLARA-SATT' : 'REMISSER-KLARA-BORTTAGEN', $order->get_id(), $operator );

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

    $state = static function ( WC_Order $o ) use ( &$extra ): array {
        return [
            'drPortalAt' => (string) $o->get_meta( '_mbp_dr_portal_at' ) ?: null,
            'drPortalBy' => (string) $o->get_meta( '_mbp_dr_portal_by' ) ?: null,
            'status'     => mbp_portal_map_wc_status( $o->get_status() ),
            'warning'    => $extra['warning'] ?? null,
        ];
    };
    $extra = [];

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

    // Norska klinikordrar (Strömstad): överförd till Dr.Portal = färdigbehandlad i samma svep, utan kundmejl (includes/no-spar.php).
    if ( function_exists( 'mbp_no_dr_portal_completes' ) ) {
        $extra = mbp_no_dr_portal_completes( $order, $sent, (string) $operator['name'] );
        if ( ! empty( $extra['warning'] ) ) $order->add_order_note( $extra['warning'], false );
    }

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

    // Sätter flaggan uttryckligen ({flagged: true|false}) så att två som klickar samtidigt inte tar bort varandras flagga.
    // Utan "flagged" i anropet växlas värdet (bakåtkompatibelt med gamla portalbyggen).
    $param = $req->get_param( 'flagged' );
    $flagged = $param === null ? ! (bool) $order->get_meta( '_mbp_portal_flagged' ) : rest_sanitize_boolean( $param );
    $was     = (bool) $order->get_meta( '_mbp_portal_flagged' );
    $operator = mbp_portal_get_current_user();

    if ( $flagged ) {
        // Valfri enradig anledning, max 140 tecken. Kan innehålla personuppgifter, så den behandlas som en ordernotering.
        $note = sanitize_text_field( (string) ( $req->get_param( 'note' ) ?? '' ) );
        $note = trim( function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 140 ) : substr( $note, 0, 140 ) );
        $order->update_meta_data( '_mbp_portal_flagged', '1' );
        $order->update_meta_data( '_mbp_portal_flagged_by', (string) $operator['name'] );
        $order->update_meta_data( '_mbp_portal_flagged_at', current_time( 'mysql' ) );
        if ( $note !== '' ) {
            $order->update_meta_data( '_mbp_portal_flagged_note', $note );
        } else {
            $order->delete_meta_data( '_mbp_portal_flagged_note' );
        }
    } else {
        $order->delete_meta_data( '_mbp_portal_flagged' );
        $order->delete_meta_data( '_mbp_portal_flagged_by' );
        $order->delete_meta_data( '_mbp_portal_flagged_at' );
        $order->delete_meta_data( '_mbp_portal_flagged_note' );
    }
    $order->save();

    if ( $flagged !== $was || $flagged ) {
        $order->add_order_note(
            $flagged
                ? 'Order flaggad av ' . $operator['name'] . ( ! empty( $note ) ? ': ' . $note : '.' )
                : 'Flagga borttagen av ' . $operator['name'] . '.',
            false
        );
        mbp_portal_write_extended_log( $flagged ? 'ORDER-FLAGGAD' : 'ORDER-FLAGGA-BORTTAGEN', $order->get_id(), $operator );
    }

    return rest_ensure_response( [
        'flaggad'    => $flagged,
        'flaggadAv'  => $flagged ? (string) $operator['name'] : null,
        'flaggadAt'  => $flagged ? (string) $order->get_meta( '_mbp_portal_flagged_at' ) : null,
        'flaggadNot' => $flagged ? ( (string) $order->get_meta( '_mbp_portal_flagged_note' ) ?: null ) : null,
    ] );
}
