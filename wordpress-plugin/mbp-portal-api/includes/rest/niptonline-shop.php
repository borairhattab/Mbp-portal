<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * niptonline.se:s butik-API mot minablodprover.se:s delade WooCommerce
 * (se docs/niptonline-plan.md, Fas 3). Två publika endpoints:
 *
 *   GET  mbp/v1/niptonline/packages
 *        Auktoritativ paketlista (slug -> variant) med LIVE-pris från
 *        WooCommerce. niptonline.se:s infosidor + kassa läser den här, så
 *        priser aldrig hårdkodas på niptonline.se. Om NIPT-produktens
 *        varianter byggs om: uppdatera mappen nedan.
 *
 *   POST mbp/v1/niptonline/attach-pnr   { order_id, order_key, personnummer }
 *        niptonline.se:s headless Store API-kassa kör inte snippet 28 /
 *        mbp-pnr-secure (som bara hakar klassisk checkout), så personnumret
 *        fästs på ordern här istället, med EXAKT samma format som
 *        MBP_PNR_Secure_Fixed::encrypt (sodium_crypto_secretbox, nyckel
 *        MBP_PNR_KEY_B64) så att mbp-pnr-report.php kan dekryptera det.
 *        Endast niptonline-märkta, obetalda ordrar; order_key krävs.
 *
 * CORS: /mbp/v1 är redan cross-origin-öppnat för niptonline.se (Fas 2).
 */

/* slug -> variant-ID på produkt "NIPT test online" (ID 33).
 * Uppdatera om varianterna byggs om / fler paket tillkommer (Twins m.m.). */
function mbp_portal_niptonline_package_map(): array {
    return [
        'basic'       => 2716,
        'standard'    => 2717,
        'pro'         => 2718,
        'twins-basic' => 3706,
        'twins-pro'   => 3707,
    ];
}

/* Korta innehållspunkter per paket – delad källa för kassans summering.
 * Övrig marknadsföringstext bor på niptonline.se:s infosidor. */
function mbp_portal_niptonline_package_included(): array {
    // Varje paket listar ALLT som ingår (inga "Allt i NIPT X"-hänvisningar –
    // kunden ser bara det valda paketet). Omfattning enligt Life Genomics.
    // Fostrets kön är valfritt; för tvillingar är det Y-kromosomdetektion.
    $sex  = 'Fostrets kön – valfritt, du väljer själv om du vill veta';
    $twin = 'Könsbesked via Y-kromosomdetektion – valfritt (visar om minst en pojke finns)';
    return [
        'basic' => [
            'Trisomi 21 (Downs syndrom), 18 (Edwards syndrom) och 13 (Pataus syndrom)',
            $sex,
        ],
        'standard' => [
            'Trisomi 21, 18 och 13',
            'Könskromosomavvikelser (Turner, Klinefelter, Triple X, Jacobs)',
            $sex,
        ],
        'pro' => [
            'Trisomi 21, 18 och 13',
            'Könskromosomavvikelser (Turner, Klinefelter, Triple X, Jacobs)',
            'Trisomi 9, 16 och 22',
            '92 mikrodeletionssyndrom, inklusive DiGeorge (22q11.2)',
            $sex,
        ],
        'twins-basic' => [
            'Trisomi 21, 18 och 13',
            'Anpassad för tvillinggraviditet',
            $twin,
        ],
        'twins-pro' => [
            'Trisomi 21, 18 och 13',
            'Trisomi 9, 16 och 22',
            '92 mikrodeletionssyndrom, inklusive DiGeorge (22q11.2)',
            'Anpassad för tvillinggraviditet',
            $twin,
        ],
    ];
}

function mbp_portal_register_niptonline_shop_routes(): void {
    register_rest_route( 'mbp/v1', '/niptonline/packages', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_niptonline_packages',
        'permission_callback' => '__return_true',
    ] );

    // Stripe PaymentIntent-tillstånd för en order – niptonline.se:s proxy kan
    // inte fråga Stripe direkt (den hemliga nyckeln bor bara här). Används för
    // 3DS: pluginet surfar inte client_secret genom Store API, så vi hämtar
    // det här. Markerar även ordern betald om PI:t hunnit bli 'succeeded'
    // (vi har ännu ingen Stripe-webhook uppsatt).
    register_rest_route( 'mbp/v1', '/niptonline/intent', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_niptonline_intent',
        'permission_callback' => '__return_true',
        'args'                => [
            'order_id'  => [ 'required' => true ],
            'order_key' => [ 'required' => true ],
        ],
    ] );

    register_rest_route( 'mbp/v1', '/niptonline/attach-pnr', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_niptonline_attach_pnr',
        'permission_callback' => '__return_true',
        'args'                => [
            'order_id'     => [ 'required' => true ],
            'order_key'    => [ 'required' => true ],
            'personnummer' => [ 'required' => true ],
        ],
    ] );

    // Skapar WC-order + Stripe PaymentIntent direkt (förbi WooCommerce Store API
    // och woocommerce-gateway-stripe:s checkout-väg – den fightas med
    // Confirmation Token / 3DS / Klarna / Link). Webbläsaren bekräftar sedan
    // PI:t med stripe.confirmPayment. Anropas av niptonline.se:s proxy.
    register_rest_route( 'mbp/v1', '/niptonline/create-payment', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_niptonline_create_payment',
        'permission_callback' => '__return_true',
    ] );

    // Förhandsgranskar en rabattkod (bara en preview – create-payment räknar
    // alltid om beloppet själv, se niptco_rest_validate_coupon-kommentaren på
    // niptonline.se). Läser bara av WC_Coupon:s egna fält, rör aldrig
    // usage_count eller skapar någon order – se mbp_portal_niptonline_coupon_check().
    register_rest_route( 'mbp/v1', '/niptonline/validate-coupon', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_niptonline_validate_coupon',
        'permission_callback' => '__return_true',
    ] );

    // Stripe-webhook (payment_intent.succeeded m.fl.) – markerar ordern betald.
    // Köpstatistik (tid + paket, inga personuppgifter) till niptonline.se:s
    // wp-admin-ruta. Skyddad med delad nyckel (MBP_NIPTONLINE_STATS_KEY).
    register_rest_route( 'mbp/v1', '/niptonline/pkg-sales', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_niptonline_pkg_sales',
        'permission_callback' => 'mbp_portal_niptonline_pkg_sales_auth',
    ] );
    register_rest_route( 'mbp/v1', '/niptonline/stripe-webhook', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_niptonline_stripe_webhook',
        'permission_callback' => '__return_true',
    ] );

    // Klienten hann skicka GA4-purchase – markera så serverside-fallbacken
    // (GA4 Measurement Protocol, schemalagd i finalize_order) inte
    // dubbelräknar. Anropas av niptonline.se:s /tack via dess proxy.
    register_rest_route( 'mbp/v1', '/niptonline/ga-confirm', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_niptonline_ga_confirm',
        'permission_callback' => '__return_true',
    ] );
}

/* ---------------- rabattkod ---------------- */

/**
 * Validerar en rabattkod mot WC_Coupon:s egna fält (giltighetstid,
 * användningsgräns, produktbegränsning, min/max-belopp) UTAN att skapa
 * en order eller röra usage_count. Används av både förhandsgranskningen
 * och själva order-skapandet, så de aldrig kan ge olika svar.
 *
 * VIKTIGT: testat explicit att varken new WC_Order() eller $order->apply_coupon()
 * är säkra att anropa bara för en förhandsgranskning – båda har biverkningar
 * (en skapar genast en riktig order-rad, den andra ökar usage_count direkt,
 * inte bara när ordern faktiskt betalas). Den här funktionen läser bara
 * WC_Coupon:s egna properties, helt side-effect-fri.
 *
 * usage_limit_per_user och email_restrictions kontrolleras medvetet INTE
 * här (headless kassa utan inloggad WP-användare) – om det någonsin blir
 * aktuellt fångas det ändå upp av den riktiga valideringen i create-payment.
 */
function mbp_portal_niptonline_coupon_check( string $raw_code, WC_Product $variation, float $price ): array {
    $raw_code = trim( $raw_code );
    if ( $raw_code === '' ) return [ 'ok' => false, 'message' => 'Ange en rabattkod.' ];

    $coupon_id = wc_get_coupon_id_by_code( $raw_code );
    if ( ! $coupon_id ) return [ 'ok' => false, 'message' => 'Koden hittades inte.' ];

    $coupon = new WC_Coupon( $coupon_id );

    $expires = $coupon->get_date_expires();
    if ( $expires && $expires->getTimestamp() < time() ) {
        return [ 'ok' => false, 'message' => 'Koden har gått ut.' ];
    }

    $limit = (int) $coupon->get_usage_limit();
    if ( $limit > 0 && (int) $coupon->get_usage_count() >= $limit ) {
        return [ 'ok' => false, 'message' => 'Koden har redan använts max antal gånger.' ];
    }

    $variation_id = $variation->get_id();
    $parent_id    = $variation->get_parent_id();
    $included = $coupon->get_product_ids();
    if ( ! empty( $included ) && ! in_array( $variation_id, $included, true ) && ! in_array( $parent_id, $included, true ) ) {
        return [ 'ok' => false, 'message' => 'Koden gäller inte för det valda paketet.' ];
    }
    $excluded = $coupon->get_excluded_product_ids();
    if ( ! empty( $excluded ) && ( in_array( $variation_id, $excluded, true ) || in_array( $parent_id, $excluded, true ) ) ) {
        return [ 'ok' => false, 'message' => 'Koden gäller inte för det valda paketet.' ];
    }

    $min = (float) $coupon->get_minimum_amount();
    if ( $min > 0 && $price < $min ) return [ 'ok' => false, 'message' => 'Ordersumman är för låg för den här koden.' ];
    $max = (float) $coupon->get_maximum_amount();
    if ( $max > 0 && $price > $max ) return [ 'ok' => false, 'message' => 'Ordersumman är för hög för den här koden.' ];

    $type     = $coupon->get_discount_type();
    $amount   = (float) $coupon->get_amount();
    $discount = ( $type === 'percent' ) ? round( $price * ( $amount / 100 ), 2 ) : $amount;
    $discount = min( $discount, $price );
    $total    = max( 0, round( $price - $discount, 2 ) );

    return [ 'ok' => true, 'coupon' => $coupon, 'code' => $coupon->get_code(), 'discount' => $discount, 'total' => $total ];
}

function mbp_portal_niptonline_validate_coupon( WP_REST_Request $req ) {
    $p = $req->get_json_params();
    if ( ! is_array( $p ) ) $p = $req->get_params();

    $slug = sanitize_key( (string) ( $p['package_slug'] ?? '' ) );
    $code = (string) ( $p['coupon'] ?? '' );
    $is_no = mbp_no_requested( $p );

    $map          = mbp_portal_niptonline_package_map();
    $variation_id = (int) ( $map[ $slug ] ?? 0 );
    $variation    = $variation_id ? wc_get_product( $variation_id ) : null;
    if ( ! ( $variation instanceof WC_Product ) ) {
        return new WP_REST_Response( [ 'ok' => false, 'message' => 'Okänt provpaket.' ], 200 );
    }

    $price  = $is_no ? mbp_no_price( $slug ) : (float) $variation->get_price();
    if ( $price === null ) return new WP_REST_Response( [ 'ok' => false, 'message' => mbp_no_msg( 'Okänt provpaket.' ) ], 200 );
    $result = mbp_portal_niptonline_coupon_check( $code, $variation, $price );
    if ( $is_no ) $result = mbp_no_coupon_filter( $result );
    if ( ! $result['ok'] ) {
        return new WP_REST_Response( [ 'ok' => false, 'message' => $is_no ? mbp_no_msg( $result['message'] ) : $result['message'] ], 200 );
    }

    return new WP_REST_Response( [
        'ok'       => true,
        'code'     => $result['code'],
        'discount' => $result['discount'],
        'total'    => $result['total'],
    ], 200 );
}

/* ---------------- create-payment ---------------- */

function mbp_portal_niptonline_create_payment( WP_REST_Request $req ) {
    $err = static function ( string $msg, int $status = 200 ) {
        return new WP_REST_Response( [ 'ok' => false, 'message' => $msg ], $status );
    };

    $p = $req->get_json_params();
    if ( ! is_array( $p ) ) $p = $req->get_params();
    $g = static function ( $k ) use ( $p ) { return isset( $p[ $k ] ) ? trim( (string) $p[ $k ] ) : ''; };

    // Norska kassan (market=NO): NOK, fødselsnummer, klinikval och avgift för kit hem. Se includes/market-checkout.php.
    // Svenska beställningar tar exakt samma väg som förut.
    $is_no = mbp_no_requested( $p );
    if ( $is_no ) {
        $err = static function ( string $msg, int $status = 200 ) {
            return new WP_REST_Response( [ 'ok' => false, 'message' => mbp_no_msg( $msg ) ], $status );
        };
    }

    $slug       = sanitize_key( $g( 'package_slug' ) );
    $coupon_raw = $g( 'coupon' );
    $pnr        = preg_replace( '/\s+/', '', $g( 'personnummer' ) );
    $reveal_sex = ( $g( 'reveal_sex' ) === 'yes' ) ? 'yes' : 'no';
    $extra_info = sanitize_textarea_field( $g( 'extra_info' ) );
    // GA4 serverside-fallback (se mbp_portal_niptonline_ga4_mp_check) +
    // framtida Google Ads-koppling. Tomma om besökaren nekat
    // statistik/marknadsföring i Complianz – inget att skicka då.
    $ga_client_id = preg_replace( '/[^0-9.]/', '', $g( 'ga_client_id' ) );
    $gclid        = sanitize_text_field( $g( 'gclid' ) );

    $f = [
        'first_name' => $g( 'first_name' ), 'last_name' => $g( 'last_name' ),
        'email'      => $g( 'email' ),      'phone'     => $g( 'phone' ),
        'address_1'  => $g( 'address_1' ),  'address_2' => $g( 'address_2' ),
        'postcode'   => $g( 'postcode' ),   'city'      => $g( 'city' ),
    ];
    foreach ( [ 'first_name', 'last_name', 'email', 'phone', 'address_1', 'postcode', 'city' ] as $k ) {
        if ( $f[ $k ] === '' ) return $err( 'Fyll i alla obligatoriska fält.' );
    }
    if ( ! is_email( $f['email'] ) ) return $err( 'Ogiltig e-postadress.' );
    $no_clinic = $no_help = $pnr_stored = null;
    if ( $is_no ) {
        $phone_e164 = mbp_no_phone_normalize( $f['phone'] );
        if ( $phone_e164 === null ) return $err( 'Ange ett giltigt mobilnummer.' );
        $f['phone'] = $phone_e164;
        if ( ! mbp_no_postcode_ok( $f['postcode'] ) ) return $err( 'Ogiltigt postnummer.' );
        $f['postcode'] = trim( $f['postcode'] );
        $fnr = mbp_fnr_normalize( $pnr );
        if ( $fnr === null ) return $err( 'Ogiltigt fødselsnummer.' );
        $no_clinic = mbp_no_clean_clinic_choice( $p );
        if ( isset( $no_clinic['error'] ) ) return $err( $no_clinic['error'] );
        $no_help = mbp_no_booking_help( $p );
    } else {
        $phone_norm = preg_replace( '/[^\d+]/', '', $f['phone'] );
        if ( ! preg_match( '/^07\d{8}$/', $phone_norm )
            && ! preg_match( '/^(\+46|0046)7\d{8}$/', $phone_norm )
            && ! preg_match( '/^\+[1-9]\d{7,14}$/', $phone_norm ) ) {
            return $err( 'Ange ett giltigt mobilnummer.' );
        }
        // Svenskt personnummer. (Undantaget ?fnr=1/allow_fnr för norskt fødselsnummer på svenska kassan är borttaget vid
        // lanseringen av norska sajten 2026-12; norska kunder använder norska kassan.)
        $pnr_stored = mbp_portal_niptonline_pnr_accept( $pnr, false );
        if ( $pnr_stored === null ) {
            return $err( 'Ogiltigt personnummer. Formatet är ÅÅÅÅMMDD-XXXX.' );
        }
    }

    $map = mbp_portal_niptonline_package_map();
    $variation_id = (int) ( $map[ $slug ] ?? 0 );
    $variation = $variation_id ? wc_get_product( $variation_id ) : null;
    if ( ! ( $variation instanceof WC_Product ) ) {
        return $err( 'Det valda provpaketet kunde inte hittas.' );
    }

    // Rabattkod – omvaliderad här (klienten kan inte lita på sin egen
    // förhandsgranskning), samma biverkningsfria kontroll som
    // mbp_portal_niptonline_validate_coupon() använder.
    $coupon_result = null;
    $pkg_price = $is_no ? mbp_no_price( $slug ) : (float) $variation->get_price();
    if ( $pkg_price === null ) return $err( 'Det valda provpaketet kunde inte hittas.' );
    if ( $coupon_raw !== '' ) {
        $coupon_result = mbp_portal_niptonline_coupon_check( $coupon_raw, $variation, $pkg_price );
        if ( $is_no ) $coupon_result = mbp_no_coupon_filter( $coupon_result );
        if ( ! $coupon_result['ok'] ) {
            return $err( $coupon_result['message'] );
        }
    }

    // --- WC-order ---
    $order = wc_create_order( [ 'status' => 'pending' ] );
    if ( is_wp_error( $order ) ) return $err( 'Kunde inte skapa order.', 500 );

    $order->add_product( $variation, 1 );
    if ( $is_no ) {
        // Priset i NOK: paketraden får NOK-beloppet, valutan sätts i mbp_no_apply_to_order() nedan.
        foreach ( $order->get_items( 'line_item' ) as $line_item ) {
            $line_item->set_subtotal( $pkg_price );
            $line_item->set_total( $pkg_price );
            $line_item->save();
        }
    }

    if ( $coupon_result ) {
        // Lägger till posten manuellt i stället för $order->apply_coupon() –
        // den metoden ökar usage_count OMEDELBART, oavsett om betalningen
        // sedan lyckas eller överges. usage_count räknas upp korrekt först
        // i mbp_portal_niptonline_finalize_order(), när ordern faktiskt
        // går till betald.
        //
        // VIKTIGT: calculate_totals() läser INTE kupong-postens eget
        // discount-fält för att räkna fram summan – den räknar bara
        // raden subtotal (före rabatt) minus total (efter rabatt) på
        // varje produktrad. Kupong-posten nedan är bara en visningsrad
        // i orderadmin ("Rabattkod: XXX") – den faktiska rabatten måste
        // sättas genom att sänka produktradens egen 'total'.
        foreach ( $order->get_items( 'line_item' ) as $line_item ) {
            $line_item->set_total( max( 0, (float) $line_item->get_subtotal() - $coupon_result['discount'] ) );
            $line_item->save();
        }

        $coupon_item = new WC_Order_Item_Coupon();
        $coupon_item->set_code( $coupon_result['code'] );
        $coupon_item->set_discount( $coupon_result['discount'] );
        $coupon_item->set_discount_tax( 0 );
        $order->add_item( $coupon_item );
        $order->update_meta_data( '_mbp_coupon_code', $coupon_result['code'] );
    }
    $addr = [
        'first_name' => $f['first_name'], 'last_name' => $f['last_name'],
        'address_1'  => $f['address_1'],  'address_2' => $f['address_2'],
        'city'       => $f['city'],       'postcode'  => $f['postcode'],
        'country'    => $is_no ? 'NO' : 'SE',
    ];
    $order->set_address( $addr + [ 'email' => $f['email'], 'phone' => $f['phone'] ], 'billing' );
    $order->set_address( $addr, 'shipping' );
    $order->set_payment_method( 'stripe' );
    $order->set_payment_method_title( 'Kort' ); // förfinas till faktisk metod när PI:t bekräftats
    $order->update_meta_data( '_mbp_brand', 'niptonline' );
    $order->update_meta_data( '_created_via', 'niptonline' );
    if ( $is_no ) mbp_no_apply_to_order( $order, $no_clinic, $no_help );

    $order->update_meta_data( '_mbp_package_slug', $slug ); // för GA4-fallbacken, se mbp_portal_niptonline_ga4_mp_check
    if ( $ga_client_id !== '' ) {
        $order->update_meta_data( '_mbp_ga_client_id', $ga_client_id );
    }
    if ( $gclid !== '' ) {
        $order->update_meta_data( '_mbp_gclid', $gclid );
    }
    // Första/sista annonsklicket (kampanj, sökord, landningssida). Skickas bara av
    // webbläsaren efter marknadsföringssamtycke och saneras här mot vitlista. Se
    // includes/niptonline-attribution.php. Rör inget annat i betalflödet.
    mbp_portal_attr_save_from_request( $order, $p );

    // NIPT-specifika kassafrågor
    $order->update_meta_data( '_mbp_nipt_reveal_sex', $reveal_sex );
    if ( $extra_info !== '' ) {
        $order->update_meta_data( '_mbp_nipt_extra_info', $extra_info );
    }
    $note_lines = [ 'Önskar veta fostrets kön: ' . ( $reveal_sex === 'yes' ? 'Ja' : 'Nej' ) ];
    if ( $extra_info !== '' ) {
        $note_lines[] = '';
        $note_lines[] = 'Annan viktig information från kunden:';
        $note_lines[] = $extra_info;
    }
    if ( $is_no ) $note_lines = array_merge( $note_lines, [ '' ], mbp_no_note_lines( $no_clinic, $no_help ) );
    $order->set_customer_note( implode( "\n", $note_lines ) );

    $order->calculate_totals();

    // personnummer krypterat
    $pnr12  = $is_no ? (string) $fnr : (string) $pnr_stored;
    $cipher = mbp_portal_niptonline_pnr_encrypt( $pnr12 );
    if ( $cipher !== false ) {
        $order->update_meta_data( '_mbp_pnr_enc', $cipher );
        $order->update_meta_data( '_mbp_pnr_masked', strlen( $pnr12 ) === 11 ? mbp_portal_mask_pnr( $pnr12 ) : substr( $pnr12, 0, 8 ) . '-****' );
    }
    $order->save();

    // --- Stripe PaymentIntent ---
    $amount = (int) round( (float) $order->get_total() * 100 );
    $body   = [
        'amount'                 => $amount,
        'currency'               => strtolower( $order->get_currency() ),
        'capture_method'         => 'automatic',
        'description'            => ( $is_no ? 'niptonline.no order #' : 'niptonline.se order #' ) . $order->get_id(),
        'metadata[order_id]'     => $order->get_id(),
        'metadata[order_key]'    => $order->get_order_key(),
        'metadata[brand]'        => 'niptonline',
        // Inget receipt_email här avsiktligt – om det sätts skickar Stripe
        // ALLTID sitt eget engelska kvittomejl, oavsett Dashboard-inställningen
        // för "email customers about successful payments". Vårt eget
        // orderbekräftelsemejl (customer-processing-order.php) fungerar som
        // kvitto och visar nu även maskerat kortnummer, se wc_order_payment_card_info-filtret nedan.
        'payment_method_types[0]' => 'card',
        'payment_method_types[1]' => 'klarna',
    ];
    list( $code, $pi ) = mbp_portal_niptonline_stripe_post( 'payment_intents', http_build_query( $body ) );
    if ( $code >= 300 || empty( $pi['id'] ) ) {
        $order->update_status( 'failed', 'Stripe PaymentIntent kunde inte skapas: ' . ( $pi['error']['message'] ?? ( 'HTTP ' . $code ) ) );
        return $err( 'Betalningen kunde inte startas. Försök igen.', 200 );
    }

    $order->update_meta_data( '_stripe_intent_id', $pi['id'] );
    $order->update_meta_data( '_stripe_upe_payment_type', '' );
    $order->save();

    return new WP_REST_Response( [
        'ok'            => true,
        'order_id'      => $order->get_id(),
        'order_key'     => $order->get_order_key(),
        'client_secret' => $pi['client_secret'],
        'amount'        => $amount,
        'currency'      => strtolower( $order->get_currency() ),
    ], 200 );
}

/* ---------------- stripe-webhook ---------------- */

function mbp_portal_niptonline_stripe_webhook( WP_REST_Request $req ) {
    $payload = $req->get_body();
    $sig     = $req->get_header( 'stripe_signature' );
    $secret  = mbp_portal_niptonline_stripe_webhook_secret();

    // Signaturverifiering (om webhook secret är satt).
    if ( $secret ) {
        if ( ! mbp_portal_niptonline_verify_stripe_sig( $payload, (string) $sig, $secret ) ) {
            return new WP_REST_Response( [ 'ok' => false ], 400 );
        }
    }

    $event = json_decode( $payload, true );
    $type  = $event['type'] ?? '';
    $obj   = $event['data']['object'] ?? [];

    // charge.succeeded borttagen avsiktligt 2026-10-04: Stripe skickar den
    // för SAMMA betalning som payment_intent.succeeded, oftast inom samma
    // sekund – två separata webhook-leveranser som båda försökte slutföra
    // ordern och ibland hann racea förbi låset i finalize_order() (dubbla
    // "Betalning via Kort"-anteckningar + dubbla bekräftelsemejl, upptäckt
    // på order #3749). payment_intent.succeeded räcker ensamt, plus /tack-
    // sidans pollning som reserv om webhooken skulle utebli helt.
    // Betallänk för paketbyte (skapad i portalen, se package-change.php): hanteras separat och får aldrig
    // röra ordens betalstatus (ordern är redan betald, ett misslyckat försök ska inte sätta den "failed").
    if ( in_array( $type, [ 'payment_intent.succeeded', 'payment_intent.processing', 'payment_intent.payment_failed' ], true )
        && ( $obj['metadata']['kind'] ?? '' ) === 'package_upgrade' ) {
        if ( $type === 'payment_intent.succeeded' && function_exists( 'mbp_pkg_webhook_succeeded' ) ) mbp_pkg_webhook_succeeded( (array) $obj );
        return new WP_REST_Response( [ 'ok' => true ], 200 );
    }

    $handled = [ 'payment_intent.succeeded', 'payment_intent.processing', 'payment_intent.payment_failed' ];
    if ( in_array( $type, $handled, true ) ) {
        $pi_id    = $obj['payment_intent'] ?? ( $obj['id'] ?? '' );
        $order_id = (int) ( $obj['metadata']['order_id'] ?? 0 );
        // charge.* ärver inte PI:ns metadata – slå då upp ordern via _stripe_intent_id.
        if ( ! $order_id && $pi_id ) {
            $ids      = wc_get_orders( [ 'limit' => 1, 'return' => 'ids', 'meta_key' => '_stripe_intent_id', 'meta_value' => $pi_id ] );
            $order_id = $ids ? (int) $ids[0] : 0;
        }
        $order = $order_id ? wc_get_order( $order_id ) : null;

        if ( $order instanceof WC_Order && $order->get_meta( '_mbp_brand' ) === 'niptonline' ) {
            if ( $type === 'payment_intent.payment_failed' ) {
                if ( ! $order->is_paid() && $order->get_status() !== 'failed' ) {
                    $why = $obj['last_payment_error']['message'] ?? 'okänt fel';
                    $order->update_status( 'failed', 'Stripe: betalningen misslyckades (' . $why . ').' );
                }
            } elseif ( ! $order->is_paid() ) {
                if ( $type === 'payment_intent.processing' ) {
                    $order->update_status( 'on-hold', 'Stripe: betalning behandlas (Klarna).' );
                } else {
                    // Slutförs via den låsta hjälparen – webhooken och /tack-
                    // pollens intent-anrop kan annars köra payment_complete()
                    // samtidigt (dubbla mejl + dubbla anteckningar).
                    mbp_portal_niptonline_finalize_order( $order, (string) $pi_id );
                }
            }
        }
    }

    return new WP_REST_Response( [ 'ok' => true ], 200 );
}

function mbp_portal_niptonline_stripe_webhook_secret(): string {
    $s = get_option( 'woocommerce_stripe_settings' );
    if ( ! is_array( $s ) ) return '';
    $test = ( ( $s['testmode'] ?? 'yes' ) === 'yes' );
    return (string) ( defined( 'MBP_NIPTONLINE_STRIPE_WH_SECRET' ) ? MBP_NIPTONLINE_STRIPE_WH_SECRET
        : ( $test ? ( $s['test_webhook_secret'] ?? '' ) : ( $s['webhook_secret'] ?? '' ) ) );
}

function mbp_portal_niptonline_verify_stripe_sig( string $payload, string $header, string $secret ): bool {
    $ts = ''; $v1 = [];
    foreach ( explode( ',', $header ) as $part ) {
        $kv = explode( '=', trim( $part ), 2 );
        if ( count( $kv ) !== 2 ) continue;
        if ( $kv[0] === 't' ) $ts = $kv[1];
        if ( $kv[0] === 'v1' ) $v1[] = $kv[1];
    }
    if ( $ts === '' || ! $v1 ) return false;
    if ( abs( time() - (int) $ts ) > 300 ) return false;
    $expected = hash_hmac( 'sha256', $ts . '.' . $payload, $secret );
    foreach ( $v1 as $sig ) {
        if ( hash_equals( $expected, $sig ) ) return true;
    }
    return false;
}

function mbp_portal_niptonline_stripe_post( string $path, string $body ) {
    $sk = mbp_portal_niptonline_stripe_secret();
    if ( ! $sk ) return [ 500, [ 'error' => [ 'message' => 'Ingen Stripe-nyckel.' ] ] ];
    $r = wp_remote_post( 'https://api.stripe.com/v1/' . $path, [
        'timeout' => 30,
        'headers' => [ 'Authorization' => 'Bearer ' . $sk, 'Content-Type' => 'application/x-www-form-urlencoded' ],
        'body'    => $body,
    ] );
    if ( is_wp_error( $r ) ) return [ 500, [ 'error' => [ 'message' => $r->get_error_message() ] ] ];
    return [ (int) wp_remote_retrieve_response_code( $r ), json_decode( wp_remote_retrieve_body( $r ), true ) ];
}

/* ---------------- packages ---------------- */

function mbp_portal_niptonline_packages( WP_REST_Request $req ) {
    $is_no    = mbp_no_requested( (array) $req->get_params() ); // norska kassan: priser i NOK (market.php/market-checkout.php)
    $map      = mbp_portal_niptonline_package_map();
    $included = mbp_portal_niptonline_package_included();
    $out      = [];

    foreach ( $map as $slug => $variation_id ) {
        $v = wc_get_product( $variation_id );
        if ( ! ( $v instanceof WC_Product ) || ! $v->is_type( 'variation' ) ) {
            continue;
        }
        $no_price = $is_no ? mbp_no_price( $slug ) : null;
        if ( $is_no && $no_price === null ) continue;
        $out[] = [
            'slug'          => $slug,
            'name'          => $v->get_name(),          // "NIPT test online - NIPT PRO"
            'variation_id'  => (int) $variation_id,
            'product_id'    => (int) $v->get_parent_id(),
            'sku'           => $v->get_sku(),
            'price'         => $is_no ? (float) $no_price : (float) $v->get_price(),
            'regular_price' => $is_no ? (float) $no_price : (float) $v->get_regular_price(),
            'currency'      => $is_no ? 'NOK' : get_woocommerce_currency(),
            'active'        => ( $v->get_status() === 'publish' && $v->is_purchasable() && $v->is_in_stock() ),
            'included'      => $included[ $slug ] ?? [],
        ] + ( $is_no ? [ 'kit_fee' => mbp_no_kit_fee() ] : [] ); // norska kassan visar avgiften för kit hem från samma källa som debiteringen
    }

    $res = rest_ensure_response( [ 'packages' => $out ] );
    $res->header( 'Cache-Control', 'public, max-age=120' );
    return $res;
}

/* ---------------- intent (Stripe PaymentIntent-tillstånd) ---------------- */

/** Hemlig Stripe-nyckel för niptonlines fristående konto. */
function mbp_portal_niptonline_stripe_secret(): string {
    $s = get_option( 'woocommerce_stripe_settings' );
    if ( ! is_array( $s ) ) return '';
    $test = ( ( $s['testmode'] ?? 'yes' ) === 'yes' );
    return (string) ( $test ? ( $s['test_secret_key'] ?? '' ) : ( $s['secret_key'] ?? '' ) );
}

function mbp_portal_niptonline_stripe_get( string $path ) {
    $sk = mbp_portal_niptonline_stripe_secret();
    if ( ! $sk ) return null;
    $r = wp_remote_get( 'https://api.stripe.com/v1/' . $path, [
        'timeout' => 20,
        'headers' => [ 'Authorization' => 'Bearer ' . $sk ],
    ] );
    if ( is_wp_error( $r ) ) return null;
    return json_decode( wp_remote_retrieve_body( $r ), true );
}

function mbp_portal_niptonline_intent( WP_REST_Request $req ) {
    $deny = static function () {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    };

    $id    = absint( $req->get_param( 'order_id' ) );
    $key   = (string) $req->get_param( 'order_key' );
    $order = $id ? wc_get_order( $id ) : null;

    if ( ! ( $order instanceof WC_Order ) ) return $deny();
    if ( $key === '' || ! hash_equals( $order->get_order_key(), $key ) ) return $deny();
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return $deny();

    $out = [
        'order_status' => $order->get_status(),
        'paid'         => (bool) $order->is_paid(),
        'intent_status'   => '',
        'client_secret'   => '',
        'redirect_to_url' => '',
    ];

    $pi_id = $order->get_meta( '_stripe_intent_id' );
    if ( ! $pi_id || $out['paid'] ) {
        return rest_ensure_response( $out );
    }

    $pi = mbp_portal_niptonline_stripe_get( 'payment_intents/' . rawurlencode( $pi_id ) . '?expand[]=latest_charge' );
    if ( ! is_array( $pi ) || empty( $pi['status'] ) ) {
        return rest_ensure_response( $out );
    }

    $out['intent_status'] = $pi['status'];
    $out['client_secret'] = (string) ( $pi['client_secret'] ?? '' );

    $na = $pi['next_action'] ?? null;
    if ( is_array( $na ) && ! empty( $na['redirect_to_url']['url'] ) ) {
        $out['redirect_to_url'] = (string) $na['redirect_to_url']['url'];
    }

    // Vilken metod användes egentligen? (för både titel och slutförings-anteckning)
    $pm_type = $pi['latest_charge']['payment_method_details']['type'] ?? '';
    $labels  = [ 'card' => 'Kort', 'klarna' => 'Klarna', 'link' => 'Link' ];
    $label   = $pm_type ? ( $labels[ $pm_type ] ?? ucfirst( $pm_type ) ) : '';

    if ( $label && $order->get_payment_method_title() === 'Kort' && ! $order->is_paid() ) {
        $order->set_payment_method_title( $label );
        $order->save();
    }

    // Fallback om webhooken skulle vara sen/utebli. Låst hjälpare så att den
    // och webhooken inte kör payment_complete() samtidigt.
    if ( $pi['status'] === 'succeeded' && ! $order->is_paid() ) {
        mbp_portal_niptonline_finalize_order( $order, (string) $pi_id, $label );
        $order = wc_get_order( $order->get_id() );
        $out['paid']         = (bool) $order->is_paid();
        $out['order_status'] = $order->get_status();
    }

    return rest_ensure_response( $out );
}

/**
 * Slutför en niptonline-order EN gång, även om webhooken och /tack-pollens
 * intent-anrop anropar samtidigt. MySQL-lås (GET_LOCK) ger äkta atomicitet
 * mellan de två separata PHP-anropen.
 */
function mbp_portal_niptonline_finalize_order( WC_Order $order, string $pi_id, string $method_label = '' ): bool {
    global $wpdb;
    $id = $order->get_id();

    // Snabb koll utan lås.
    $fresh = wc_get_order( $id );
    if ( ! $fresh ) return false;
    if ( $fresh->is_paid() || $fresh->has_status( 'refunded' ) ) return false;

    $lock = 'mbp_niptco_fin_' . $id;
    if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 8 ) ) !== 1 ) {
        return false; // en annan process håller på – låt den sköta det
    }
    try {
        // wc_get_order() ger här tillbaka samma cachade kopia som snabbkollen
        // ovan läste – även om processen som höll låset hunnit slutföra
        // ordern under tiden. Resultat: båda körde payment_complete() och
        // kund + admin fick dubbla mejl (order #3763, 2026-10-22). Därför
        // läses statusen rakt ur databasen, förbi WC:s orders-cache. Ger
        // frågan inget svar (t.ex. order utanför HPOS-tabellen) gäller
        // enbart kontrollerna nedanför, som förut.
        $status_tbl = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
            ? "{$wpdb->prefix}wc_orders"
            : null;
        if ( $status_tbl ) {
            $db_status = (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$status_tbl} WHERE id = %d", $id ) );
            $db_status = preg_replace( '/^wc-/', '', $db_status );
            if ( $db_status !== '' && ( in_array( $db_status, wc_get_is_paid_statuses(), true ) || $db_status === 'refunded' ) ) {
                return false;
            }
        }

        $order = wc_get_order( $id ); // färsk igen, nu bakom låset
        if ( ! $order || $order->is_paid() || $order->has_status( 'refunded' ) ) {
            return false;
        }
        if ( $method_label && $order->get_payment_method_title() === 'Kort' ) {
            $order->set_payment_method_title( $method_label );
        }

        // Hämta kortets varumärke + sista 4 siffror från Stripe INNAN
        // payment_complete() – den anropet byter orderstatus direkt och
        // det utlöser bekräftelsemejlet SYNKRONT. Sparas kortdatan efter,
        // hinner mejlet redan gå ut utan den (upptäckt via en riktig
        // testorder: datan fanns på ordern i efterhand, men mejlet hade
        // redan skickats med bara "Kort", inga siffror).
        $pi_full  = mbp_portal_niptonline_stripe_get( 'payment_intents/' . rawurlencode( $pi_id ) . '?expand[]=latest_charge' );
        $card     = $pi_full['latest_charge']['payment_method_details']['card'] ?? null;
        $charge_id = $pi_full['latest_charge']['id'] ?? '';
        if ( $card && ! empty( $card['last4'] ) ) {
            $order->update_meta_data( '_mbp_card_brand', (string) ( $card['brand'] ?? '' ) );
            $order->update_meta_data( '_mbp_card_last4', (string) $card['last4'] );
            $order->save();
        }

        $order->payment_complete( $pi_id );

        // payment_complete() satte transaction_id till PaymentIntent-ID:t
        // (pi_...), men WooCommerce Stripe-pluginets egen "Återbetala"-knapp
        // i adminvyn skickar transaction_id rakt av som Stripes "charge"-
        // parameter – som bara accepterar ett CHARGE-ID (ch_... eller
        // py_... för Klarna), inte ett PaymentIntent-ID. Utan den här
        // rättningen misslyckas admin-återbetalningar alltid med ett
        // generiskt API-fel. Upptäckt via ett riktigt återbetalningsförsök.
        if ( $charge_id ) {
            $order->set_transaction_id( $charge_id );
            $order->save();
        }

        // Pluginets egen "Återbetala"-knapp hoppar annars tyst över själva
        // Stripe-anropet: process_refund() kollar en egen flagga
        // (_stripe_charge_captured) innan den ens försöker – satt av deras
        // normala kassaväg, men aldrig av vårt eget direkta API-anrop. Utan
        // den här raden returnerar process_refund() null (ingen förklaring),
        // vilket WooCommerce visar som "Ett fel uppstod...". PaymentIntenten
        // skapas alltid med capture_method=automatic (se create_payment), så
        // den ÄR fångad – vi bara aldrig bokfört det i deras format förut.
        if ( class_exists( 'WC_Stripe_Order_Helper' ) ) {
            WC_Stripe_Order_Helper::get_instance()->set_stripe_charge_captured( $order, true );
            // set_stripe_charge_captured() anropar bara update_meta_data(),
            // ALDRIG save() – utan den här raden försvinner ändringen bara
            // tyst (upptäckt när ett riktigt återbetalningsförsök trots
            // allt visade amount_refunded=0 hos Stripe, fast WooCommerce
            // ändå markerade ordern som återbetalad).
            $order->save();
        }

        // Rabattkodens usage_count räknas INTE upp här manuellt – WooCommerce
        // gör det redan helt automatiskt via sin egen wc_update_coupon_usage_counts(),
        // hookad på bl.a. woocommerce_order_status_processing (som payment_complete()
        // precis utlöste ovan). Den körs mot order->get_coupon_codes(), som vår
        // WC_Order_Item_Coupon-post (satt i create_payment) gör att den hittar.
        // Upptäckt genom en riktig testbetalning: usage_count blev 2 (en gång
        // härifrån, en gång från WC:s egen hook) innan den här koden togs bort.
        // WC:s version har dessutom en inbyggd spärr (_recorded_coupon_usage_counts)
        // mot att räkna samma order flera gånger, vilket vår egen variant saknade.

        // GA4 serverside-fallback (mbp_niptonline_ga4_mp_check) schemaläggs
        // inte längre: ingen spårning efter kassan (ägarbeslut 2026-10-12,
        // GA4 ersatt av Umami). Funktionen och ga-confirm-routen ligger kvar
        // oanvända.

        return true;
    } finally {
        $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
    }
}

/**
 * Visar kortets varumärke + sista 4 siffror i orderbekräftelsemejlet och
 * adminvyn – samma officiella filter WooCommerce Payments själv använder
 * (se Automattic\WooCommerce\Internal\Orders\PaymentInfo::get_card_info()).
 * Datan sätts på ordern i mbp_portal_niptonline_finalize_order() när
 * betalningen bekräftas.
 */
add_filter( 'wc_order_payment_card_info', 'mbp_portal_niptonline_card_info', 10, 2 );
function mbp_portal_niptonline_card_info( $info, $order ) {
    if ( ! ( $order instanceof WC_Order ) || $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) {
        return $info;
    }
    $last4 = $order->get_meta( '_mbp_card_last4' );
    if ( ! $last4 ) {
        return $info;
    }
    return [
        'payment_method' => $order->get_payment_method(),
        'brand'          => (string) $order->get_meta( '_mbp_card_brand' ),
        'last4'          => (string) $last4,
    ];
}

add_action( 'mbp_niptonline_ga4_mp_check', 'mbp_portal_niptonline_ga4_mp_check' );
/**
 * Serverside GA4 Measurement Protocol-fallback för purchase. Körs 10 min
 * efter att en niptonline-order gått till betald (schemalagt i
 * mbp_portal_niptonline_finalize_order). Skickar bara om klienten inte
 * redan hunnit fyra gtag('event','purchase',...) själv – annars räknas
 * köpet dubbelt i GA4.
 */
function mbp_portal_niptonline_ga4_mp_check( int $order_id ): void {
    $order = wc_get_order( $order_id );
    if ( ! ( $order instanceof WC_Order ) ) return;
    if ( $order->get_meta( '_mbp_ga_client_fired' ) === 'yes' ) return; // klienten hann redan
    if ( $order->get_meta( '_mbp_ga_mp_sent' ) === 'yes' ) return;       // redan skickat (idempotens)

    $client_id = $order->get_meta( '_mbp_ga_client_id' );
    if ( ! $client_id ) return;

    $measurement_id = defined( 'MBP_NIPTONLINE_GA4_MEASUREMENT_ID' ) ? MBP_NIPTONLINE_GA4_MEASUREMENT_ID : 'G-HM9RDGY9R1';
    $api_secret     = defined( 'MBP_NIPTONLINE_GA4_MP_SECRET' ) ? MBP_NIPTONLINE_GA4_MP_SECRET : '';
    if ( ! $api_secret ) return; // inte konfigurerat än

    // OBS: skickar medvetet INGEN items-array (paketnamn/kategori, t.ex.
    // "Twins") – NIPT-paketet avslöjar graviditetsdetaljer som inte ska
    // lämna sajten till Google så fort Ads-kontot länkas. Samma princip
    // som klientsidans trackPurchase() i tack.js.
    $body = [
        'client_id' => $client_id,
        'events'    => [ [
            'name'   => 'purchase',
            'params' => [
                'transaction_id' => (string) $order->get_order_number(),
                'value'          => (float) $order->get_total(),
                'currency'       => $order->get_currency(),
            ],
        ] ],
    ];

    wp_remote_post( 'https://www.google-analytics.com/mp/collect?measurement_id=' . rawurlencode( $measurement_id ) . '&api_secret=' . rawurlencode( $api_secret ), [
        'timeout' => 15,
        'headers' => [ 'Content-Type' => 'application/json' ],
        'body'    => wp_json_encode( $body ),
    ] );

    $order->update_meta_data( '_mbp_ga_mp_sent', 'yes' );
    $order->save();
}

/**
 * Klienten hann skicka GA4-purchase själv – markera så
 * mbp_portal_niptonline_ga4_mp_check inte dubbelräknar. Samma
 * order_key-verifiering som order-status-endpointen.
 */
function mbp_portal_niptonline_ga_confirm( WP_REST_Request $req ) {
    $p     = $req->get_json_params();
    if ( ! is_array( $p ) ) $p = $req->get_params();
    $id    = absint( $p['order'] ?? 0 );
    $key   = (string) ( $p['key'] ?? '' );
    $order = $id ? wc_get_order( $id ) : null;

    if ( ( $order instanceof WC_Order )
        && $key !== ''
        && hash_equals( $order->get_order_key(), $key )
        && $order->get_meta( '_mbp_brand' ) === 'niptonline' ) {
        $order->update_meta_data( '_mbp_ga_client_fired', 'yes' );
        $order->save();
    }
    // Alltid ok=true oavsett – webbläsaren gör inget med svaret, och att
    // avslöja om en order finns är onödig information att läcka.
    return new WP_REST_Response( [ 'ok' => true ], 200 );
}

/* ---------------- attach-pnr ---------------- */
/* Samma normalisering/validering/kryptering som MBP_PNR_Secure_Fixed. */

/**
 * Personnumret som ska sparas, eller null om det inte godtas. Normalt 12 siffror (svenskt, Luhn-kontrollerat).
 * Med $allow_fnr (används av klinikportalen för norska ordrar, inte längre av svenska kassan) godtas även ett norskt fødselsnummer på 11 siffror, sparat som 11 siffror
 * (samma format som norska ordrar; portalens maskning och nedladdningskontrollen hanterar det).
 */
function mbp_portal_niptonline_pnr_accept( string $pnr, bool $allow_fnr = false ): ?string {
    $p12 = mbp_portal_niptonline_pnr_normalize12( $pnr );
    if ( preg_match( '/^\d{12}$/', $p12 ) && mbp_portal_niptonline_pnr_luhn_ok( substr( $p12, 2 ) ) ) return $p12;
    if ( $allow_fnr ) {
        $fnr = mbp_fnr_normalize( $pnr );
        if ( $fnr !== null ) return $fnr;
    }
    return null;
}

function mbp_portal_niptonline_pnr_normalize12( string $pnr ): string {
    $digits = preg_replace( '/\D+/', '', $pnr );
    if ( strlen( $digits ) === 10 ) {
        $yy      = (int) substr( $digits, 0, 2 );
        $century = ( $yy > (int) date( 'y' ) ) ? '19' : '20';
        $digits  = $century . $digits;
    }
    return $digits;
}

function mbp_portal_niptonline_pnr_luhn_ok( string $ten ): bool {
    if ( ! preg_match( '/^\d{10}$/', $ten ) ) return false;
    $sum = 0;
    for ( $i = 0; $i < 10; $i++ ) {
        $d = (int) $ten[ $i ];
        if ( $i % 2 === 0 ) { $d *= 2; if ( $d > 9 ) $d -= 9; }
        $sum += $d;
    }
    return $sum % 10 === 0;
}

function mbp_portal_niptonline_pnr_encrypt( string $pnr12 ) {
    if ( ! defined( 'MBP_PNR_KEY_B64' ) ) return false;
    $key = base64_decode( MBP_PNR_KEY_B64, true );
    if ( ! is_string( $key ) || strlen( $key ) !== 32 ) return false;

    if ( function_exists( 'sodium_crypto_secretbox' ) ) {
        $nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
        $cipher = sodium_crypto_secretbox( $pnr12, $nonce, $key );
        return base64_encode( $nonce . $cipher );
    }
    if ( function_exists( 'openssl_encrypt' ) ) {
        $iv  = random_bytes( 12 );
        $tag = '';
        $cipher = openssl_encrypt( $pnr12, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
        if ( $cipher === false ) return false;
        return 'gcm:' . base64_encode( $iv . $tag . $cipher );
    }
    return false;
}

function mbp_portal_niptonline_attach_pnr( WP_REST_Request $req ) {
    $deny = static function ( string $code = 'mbp_not_found', string $msg = 'Ordern hittades inte.', int $status = 404 ) {
        return new WP_Error( $code, $msg, [ 'status' => $status ] );
    };

    $id    = absint( $req->get_param( 'order_id' ) );
    $key   = (string) $req->get_param( 'order_key' );
    $pnr   = (string) $req->get_param( 'personnummer' );
    $order = $id ? wc_get_order( $id ) : null;

    if ( ! ( $order instanceof WC_Order ) ) return $deny();
    if ( $key === '' || ! hash_equals( $order->get_order_key(), $key ) ) return $deny();
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return $deny();

    // Personnumret sätts EN gång och kan inte ändras (order_key är nyckeln).
    if ( $order->get_meta( '_mbp_pnr_enc' ) ) {
        return rest_ensure_response( [ 'ok' => true, 'already' => true ] );
    }
    // Bara på färska ordrar. Den synkrona kort-checkouten via Store API
    // hinner markera ordern betald innan proxyn hinner anropa hit, så vi kan
    // inte kräva "obetald" – men en gammal order ska inte kunna få ett PNR
    // påklistrat i efterhand.
    $created = $order->get_date_created();
    if ( $created && ( time() - $created->getTimestamp() ) > DAY_IN_SECONDS ) {
        return $deny( 'mbp_locked', 'Ordern är för gammal för att koppla personnummer.', 409 );
    }

    if ( mbp_portal_order_market( $order ) === 'NO' ) {
        $pnr12 = (string) mbp_fnr_normalize( $pnr ); // 11 siffror
        if ( $pnr12 === '' ) {
            return new WP_Error( 'mbp_bad_pnr', 'Ogiltigt fødselsnummer (11 siffror).', [ 'status' => 422 ] );
        }
    } else {
        $pnr12 = mbp_portal_niptonline_pnr_normalize12( $pnr );
        if ( ! preg_match( '/^\d{12}$/', $pnr12 ) || ! mbp_portal_niptonline_pnr_luhn_ok( substr( $pnr12, 2 ) ) ) {
            return new WP_Error( 'mbp_bad_pnr', 'Ogiltigt personnummer. Formatet är ÅÅÅÅMMDD-XXXX.', [ 'status' => 422 ] );
        }
    }

    $cipher = mbp_portal_niptonline_pnr_encrypt( $pnr12 );
    if ( $cipher === false ) {
        return new WP_Error( 'mbp_enc_failed', 'Kunde inte lagra personnumret säkert.', [ 'status' => 500 ] );
    }

    $order->update_meta_data( '_mbp_pnr_enc', $cipher );
    $order->update_meta_data( '_mbp_pnr_masked', mbp_portal_mask_pnr( $pnr12 ) );
    $order->save();

    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_portal_niptonline_pkg_sales_auth(): bool {
    if ( ! defined( 'MBP_NIPTONLINE_STATS_KEY' ) || MBP_NIPTONLINE_STATS_KEY === '' ) return false;
    $k = (string) ( $_SERVER['HTTP_X_NIPTCO_KEY'] ?? '' );
    return $k !== '' && hash_equals( MBP_NIPTONLINE_STATS_KEY, $k );
}

/** Betalda niptonline-ordrar: bara betaltid och paket-slug. */
function mbp_portal_niptonline_pkg_sales( WP_REST_Request $req ) {
    $days   = (int) $req->get_param( 'days' );
    $days   = $days > 0 ? min( 365, $days ) : 30;
    $orders = wc_get_orders( [
        'limit'        => -1,
        'meta_key'     => '_mbp_brand',
        'meta_value'   => 'niptonline',
        'status'       => [ 'processing', 'completed', 'on-hold' ],
        'date_created' => '>' . ( time() - $days * DAY_IN_SECONDS ),
    ] );
    $out = [];
    foreach ( $orders as $o ) {
        $paid = $o->get_date_paid();
        if ( ! $paid ) continue;
        $out[] = [
            't'    => wp_date( 'Y-m-d H:i', $paid->getTimestamp() ),
            'slug' => (string) $o->get_meta( '_mbp_package_slug' ),
        ];
    }
    return new WP_REST_Response( [ 'orders' => $out ], 200 );
}
