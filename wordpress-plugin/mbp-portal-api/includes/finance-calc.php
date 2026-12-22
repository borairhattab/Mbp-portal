<?php
/*
 * Ekonomiberäkningar för översikten (ägare). RENA funktioner: ingen databas, ingen WordPress, bara arrayer in och ut,
 * så att de kan testas utan sajten (tests/dashboard/test_finance.php). Allt i HELA ÖRE och EXKLUSIVE moms.
 *
 * Orderpost (platt array, byggs av finance.php från WooCommerce):
 *   id, day 'ÅÅÅÅ-MM-DD' (svensk dag), brand, market ('SE'|'NO', valfri, standard SE), net (öre, exkl. moms, efter återbetalning), excluded (bool: manuellt markerad som test),
 *   items: [ { key, name, qty, line (öre, exkl. moms, före rabatt) } ]
 * Prispost:    { key, from 'ÅÅÅÅ-MM-DD', cents }
 * Utgiftspost: { id, date, category, brand ('' = gemensam), cents, recurring (bool), rfrom, rto ('' = tills vidare) }
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const MBP_FIN_BRANDS = [ 'minablodprover', 'niptonline', 'provitalia' ];
/**
 * Delar som översikten kan räkna för sig (och slå ihop): verksamheterna, men niptonline delat i svenska (niptonline) och norska
 * (niptonline_no) ordrar. Utgifter och annonser hör till verksamheten och räknas på niptonline (svenska); norska delen har inga egna tills vidare.
 */
const MBP_FIN_SEGMENTS = [ 'minablodprover', 'niptonline', 'niptonline_no', 'provitalia' ];

/** Delen en order hör till: norska niptonline-ordrar är niptonline_no, annars verksamhetens nyckel. */
function mbp_fin_segment( string $brand, string $market = 'SE' ): string {
    return ( $brand === 'niptonline' && $market === 'NO' ) ? 'niptonline_no' : $brand;
}

/** Urvalet från begäran ('all' eller kommaseparerade delar) som 'all' eller en lista giltiga delar. Alla fyra = 'all'. */
function mbp_fin_parse_selection( $raw ) {
    $list = array_values( array_unique( array_filter( array_map( 'trim', explode( ',', (string) $raw ) ), static fn( $k ) => in_array( $k, MBP_FIN_SEGMENTS, true ) ) ) );
    return ( ! $list || count( $list ) === count( MBP_FIN_SEGMENTS ) ) ? 'all' : $list;
}

/** Ingår delen i urvalet ('all' eller lista)? */
function mbp_fin_selected( $sel, string $segment ): bool {
    return $sel === 'all' || in_array( $segment, (array) $sel, true );
}
/** Verksamheter där inköpspriset varierar för mycket för att sättas per produkt: saknat pris är ingen varning, inköp räknas som 0. */
const MBP_FIN_COST_FREE_BRANDS = [ 'minablodprover', 'provitalia' ];

/** niptonline startade sin verksamhet 1 oktober 2026 (ägarens besked). Annonser och utgifter före det hör till Mina Blodprover. */
const MBP_FIN_NIPT_START = '2026-10-01';

function mbp_fin_start_brand( string $brand, string $day ): string {
    return ( $brand === 'niptonline' && $day < MBP_FIN_NIPT_START ) ? 'minablodprover' : $brand;
}

/** Flyttar niptonline-utgifter före startdatumet till Mina Blodprover. En återkommande utgift som sträcker sig över datumet delas i två. */
function mbp_fin_apply_start_to_expenses( array $expenses ): array {
    $first = MBP_FIN_NIPT_START;                                              // första månaden niptonline
    $prev  = substr( mbp_fin_shift_month( substr( $first, 0, 7 ), -1 ), 0, 7 ) . '-01';   // sista månaden före
    $out = [];
    foreach ( $expenses as $e ) {
        if ( ( $e['brand'] ?? '' ) !== 'niptonline' ) { $out[] = $e; continue; }
        if ( empty( $e['recurring'] ) ) { $e['brand'] = mbp_fin_start_brand( 'niptonline', (string) $e['date'] ); $out[] = $e; continue; }
        $rfrom = (string) $e['rfrom']; $rto = (string) ( $e['rto'] ?? '' );
        if ( $rfrom === '' || $rfrom >= $first ) { $out[] = $e; continue; }
        $out[] = array_merge( $e, [ 'brand' => 'minablodprover', 'rto' => ( $rto !== '' && $rto < $prev ) ? $rto : $prev ] );
        if ( $rto === '' || $rto >= $first ) $out[] = array_merge( $e, [ 'rfrom' => $first ] );
    }
    return $out;
}

/** Intäkt för en order i öre exkl. moms: total minus moms, minus återbetalt (delåterbetalning dras av i samma proportion). */
function mbp_fin_net_cents( float $total, float $tax, float $refunded ): int {
    $t = (int) round( $total * 100 );
    $x = (int) round( $tax * 100 );
    $r = (int) round( $refunded * 100 );
    $ex = $t - $x;
    if ( $r <= 0 || $t <= 0 ) return $ex;
    return $ex - (int) round( ( $r * $ex ) / $t );
}

/** Nyckel för en orderrad: variant-ID om det finns (NIPT-paketen), annars produkt-ID. */
function mbp_fin_item_key( int $variation_id, int $product_id ): string {
    return $variation_id > 0 ? 'v' . $variation_id : 'p' . $product_id;
}

function mbp_fin_valid_day( string $d ): bool {
    if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) ) return false;
    return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
}

function mbp_fin_month_start( string $month ): string { return $month . '-01'; }
function mbp_fin_month_end( string $month ): string {
    return $month . '-' . str_pad( (string) cal_days_in_month( CAL_GREGORIAN, (int) substr( $month, 5, 2 ), (int) substr( $month, 0, 4 ) ), 2, '0', STR_PAD_LEFT );
}
function mbp_fin_shift_month( string $month, int $delta ): string {
    $y = (int) substr( $month, 0, 4 ); $m = (int) substr( $month, 5, 2 ) - 1 + $delta;
    $y += intdiv( $m, 12 ); $m = $m % 12; if ( $m < 0 ) { $m += 12; $y--; }
    return sprintf( '%04d-%02d', $y, $m + 1 );
}
function mbp_fin_days_between( string $a, string $b ): int {   // inklusive
    return (int) ( ( strtotime( $b . ' 00:00:00 UTC' ) - strtotime( $a . ' 00:00:00 UTC' ) ) / 86400 ) + 1;
}

/** Inköpspris (öre) för en produkt en viss dag: senaste priset som börjar gälla senast den dagen. null = inget pris. */
function mbp_fin_price_at( array $prices, string $key, string $day ): ?int {
    $best = null; $best_from = '';
    foreach ( $prices as $p ) {
        if ( $p['key'] !== $key || $p['from'] > $day ) continue;
        if ( $best === null || $p['from'] >= $best_from ) { $best = (int) $p['cents']; $best_from = $p['from']; }
    }
    return $best;
}

/**
 * Hur mycket av en utgift som hör till dagintervallet [from, to] (inklusive), i öre.
 * Enstaka utgift: hela beloppet om datumet ligger i intervallet. Återkommande (månadsvis): räknas per kalendermånad
 * (från startmånadens början till slutmånadens slut), och för varje månad som överlappar intervallet tas den del av månaden
 * som ligger inom intervallet. En hel månad ger alltså hela beloppet.
 */
function mbp_fin_expense_in_range( array $e, string $from, string $to ): int {
    $cents = (int) $e['cents'];
    if ( empty( $e['recurring'] ) ) return ( $e['date'] >= $from && $e['date'] <= $to ) ? $cents : 0;
    $rfrom = substr( (string) $e['rfrom'], 0, 7 );
    $rto   = (string) ( $e['rto'] ?? '' ) !== '' ? substr( (string) $e['rto'], 0, 7 ) : '';
    if ( $rfrom === '' ) return 0;
    $m = max( $rfrom, substr( $from, 0, 7 ) );
    $last = substr( $to, 0, 7 );
    if ( $rto !== '' && $rto < $last ) $last = $rto;
    $sum = 0;
    for ( $i = 0; $m <= $last && $i < 1200; $i++, $m = mbp_fin_shift_month( $m, 1 ) ) {
        $a = max( $from, mbp_fin_month_start( $m ) );
        $b = min( $to, mbp_fin_month_end( $m ) );
        if ( $a > $b ) continue;
        $sum += (int) round( $cents * mbp_fin_days_between( $a, $b ) / mbp_fin_days_between( mbp_fin_month_start( $m ), mbp_fin_month_end( $m ) ) );
    }
    return $sum;
}

/** Utgifter i ett intervall, filtrerade på verksamhet: 'all' = alla; annars bara den verksamhetens egna (gemensamma ('') utelämnas). */
function mbp_fin_expenses_total( array $expenses, string $from, string $to, $brand, ?array &$by_category = null ): int {
    $sum = 0; $by_category = [];
    foreach ( $expenses as $e ) {
        if ( $brand !== 'all' && ! in_array( $e['brand'], (array) $brand, true ) ) continue;
        $c = mbp_fin_expense_in_range( $e, $from, $to );
        if ( $c === 0 ) continue;
        $sum += $c;
        $cat = $e['category'] !== '' ? $e['category'] : 'Övrigt';
        $by_category[ $cat ] = ( $by_category[ $cat ] ?? 0 ) + $c;
    }
    arsort( $by_category );
    return $sum;
}

/**
 * Sammanställning för översikten.
 * $opts: from, to (?string, null = obegränsat), brand ('all' | en lista delar, se MBP_FIN_SEGMENTS), end_month ('ÅÅÅÅ-MM', sista månaden i månadsserien),
 *        months (antal, standard 12), today ('ÅÅÅÅ-MM-DD'), excluded_products (lista nycklar som inte räknas, t.ex. testprodukter),
 *        ads (lista {day, campaignId, campaign, brand, cents, clicks, impressions, conversions} från Google Ads, redan kopplade till verksamhet).
 * Orderposter kan ha 'gclid' => true (kom via annons): ger ordrar och intäkt från annonser.
 */
function mbp_fin_summarize( array $orders, array $prices, array $expenses, array $opts ): array {
    $from  = $opts['from'] ?? null;  $to = $opts['to'] ?? null;
    $brand = $opts['brand'] ?? 'all';
    $today = $opts['today'];
    $months_n = (int) ( $opts['months'] ?? 12 );
    $end_month = $opts['end_month'];
    $excluded_products = array_flip( $opts['excluded_products'] ?? [] );

    $expenses = mbp_fin_apply_start_to_expenses( $expenses );
    // Utgifter räknas aldrig längre fram än slutet av innevarande månad.
    $exp_cap = mbp_fin_month_end( substr( $today, 0, 7 ) );
    $range_from = $from ?? '2000-01-01';
    $range_to   = min( $to ?? $exp_cap, $exp_cap );

    $month_keys = [];
    for ( $i = $months_n - 1; $i >= 0; $i-- ) $month_keys[] = mbp_fin_shift_month( $end_month, -$i );
    $series = [];
    foreach ( $month_keys as $mk ) $series[ $mk ] = [ 'month' => $mk, 'revenueCents' => 0, 'purchaseCents' => 0, 'adsCents' => 0 ];

    $zero_b = static fn() => [ 'revenueCents' => 0, 'purchaseCents' => 0, 'orders' => 0, 'adsCents' => 0 ];
    $by_brand = [ 'minablodprover' => $zero_b(), 'niptonline' => $zero_b(), 'niptonline_no' => $zero_b(), 'provitalia' => $zero_b() ];
    $tot = [ 'revenueCents' => 0, 'purchaseCents' => 0, 'orders' => 0 ];
    $pk = []; $missing = []; $excluded_orders = 0;
    $ad_orders = 0; $ad_revenue = 0;   // ordrar som kom via en Google-annons (gclid)

    foreach ( $orders as $o ) {
        $day = $o['day'];
        $in_range = ( $from === null || $day >= $from ) && ( $to === null || $day <= $to );
        $month = substr( $day, 0, 7 );
        $in_series = isset( $series[ $month ] );
        if ( ! $in_range && ! $in_series ) continue;

        $skip = ! empty( $o['excluded'] );
        foreach ( $o['items'] as $it ) if ( isset( $excluded_products[ $it['key'] ] ) ) $skip = true;
        if ( $skip ) { if ( $in_range ) $excluded_orders++; continue; }

        $b = in_array( $o['brand'], MBP_FIN_BRANDS, true ) ? $o['brand'] : 'minablodprover';
        $purchase = 0; $order_missing = [];
        $cost_free = in_array( $b, MBP_FIN_COST_FREE_BRANDS, true );
        foreach ( $o['items'] as $it ) {
            $p = mbp_fin_price_at( $prices, $it['key'], $day );
            if ( $p === null ) { if ( ! $cost_free ) $order_missing[] = $it; continue; }
            $purchase += $p * (int) $it['qty'];
        }
        $seg = mbp_fin_segment( $b, (string) ( $o['market'] ?? 'SE' ) );
        $brand_ok = mbp_fin_selected( $brand, $seg );

        if ( $in_series && $brand_ok ) {
            $series[ $month ]['revenueCents']  += (int) $o['net'];
            $series[ $month ]['purchaseCents'] += $purchase;
        }
        if ( ! $in_range ) continue;

        $by_brand[ $seg ]['revenueCents'] += (int) $o['net'];
        $by_brand[ $seg ]['purchaseCents'] += $purchase;
        $by_brand[ $seg ]['orders']++;
        if ( ! $brand_ok ) continue;

        $tot['revenueCents'] += (int) $o['net'];
        $tot['purchaseCents'] += $purchase;
        $tot['orders']++;
        if ( ! empty( $o['gclid'] ) ) { $ad_orders++; $ad_revenue += (int) $o['net']; }
        foreach ( $o['items'] as $it ) {
            $k = $it['key'];
            if ( ! isset( $pk[ $k ] ) ) $pk[ $k ] = [ 'key' => $k, 'name' => $it['name'], 'qty' => 0, 'revenueCents' => 0, 'purchaseCents' => 0, 'missingQty' => 0, 'varyingQty' => 0 ];
            $pk[ $k ]['name'] = $it['name'];
            $pk[ $k ]['qty'] += (int) $it['qty'];
            $pk[ $k ]['revenueCents'] += (int) $it['line'];
            $pr = mbp_fin_price_at( $prices, $k, $day );
            if ( $pr === null ) $pk[ $k ][ $cost_free ? 'varyingQty' : 'missingQty' ] += (int) $it['qty'];
            else $pk[ $k ]['purchaseCents'] += $pr * (int) $it['qty'];
        }
        foreach ( $order_missing as $it ) {
            $k = $it['key'];
            if ( ! isset( $missing[ $k ] ) ) $missing[ $k ] = [ 'key' => $k, 'name' => $it['name'], 'qty' => 0 ];
            $missing[ $k ]['qty'] += (int) $it['qty'];
        }
    }

    // Google Ads: kostnad per dag och kampanj (redan kopplad till verksamhet). Räknas aldrig längre fram än idag.
    $ads_from = $range_from; $ads_to = min( $to ?? $today, $today );
    $ads_tot = [ 'costCents' => 0, 'clicks' => 0, 'impressions' => 0, 'conversions' => 0.0 ];
    $ads_camp = [];
    foreach ( $opts['ads'] ?? [] as $a ) {
        $ab = in_array( $a['brand'] ?? '', MBP_FIN_BRANDS, true ) ? $a['brand'] : 'niptonline';
        $ab = mbp_fin_start_brand( $ab, $a['day'] );
        $am = substr( $a['day'], 0, 7 );
        $a_ok = mbp_fin_selected( $brand, $ab );
        if ( $a_ok && isset( $series[ $am ] ) ) $series[ $am ]['adsCents'] += (int) $a['cents'];
        if ( $a['day'] < $ads_from || $a['day'] > $ads_to ) continue;
        $by_brand[ $ab ]['adsCents'] += (int) $a['cents'];
        if ( ! $a_ok ) continue;
        $ads_tot['costCents'] += (int) $a['cents'];
        $ads_tot['clicks'] += (int) $a['clicks'];
        $ads_tot['impressions'] += (int) $a['impressions'];
        $ads_tot['conversions'] += (float) $a['conversions'];
        $cid = (string) $a['campaignId'];
        if ( ! isset( $ads_camp[ $cid ] ) ) $ads_camp[ $cid ] = [ 'id' => $cid, 'name' => (string) $a['campaign'], 'brand' => $ab, 'costCents' => 0, 'clicks' => 0, 'impressions' => 0, 'conversions' => 0.0, 'last' => '' ];
        $c = &$ads_camp[ $cid ];
        if ( $a['day'] >= $c['last'] ) { $c['last'] = $a['day']; $c['name'] = (string) $a['campaign']; $c['brand'] = $ab; }
        $c['costCents'] += (int) $a['cents']; $c['clicks'] += (int) $a['clicks']; $c['impressions'] += (int) $a['impressions']; $c['conversions'] += (float) $a['conversions'];
        unset( $c );
    }
    $campaigns = array_values( $ads_camp );
    foreach ( $campaigns as &$cc ) { unset( $cc['last'] ); $cc['conversions'] = round( $cc['conversions'], 1 ); }
    unset( $cc );
    usort( $campaigns, static fn( $a, $b ) => $b['costCents'] <=> $a['costCents'] ?: strcmp( $a['name'], $b['name'] ) );

    // Utgifter
    $by_cat = [];
    $exp_total = mbp_fin_expenses_total( $expenses, $range_from, $range_to, $brand, $by_cat );
    foreach ( $by_brand as $bk => &$bb ) {
        $bb['expensesCents'] = mbp_fin_expenses_total( $expenses, $range_from, $range_to, $bk );
        $bb['resultCents']   = $bb['revenueCents'] - $bb['purchaseCents'] - $bb['expensesCents'] - $bb['adsCents'];
    }
    unset( $bb );
    $common = 0;
    foreach ( $expenses as $e ) if ( $e['brand'] === '' ) $common += mbp_fin_expense_in_range( $e, $range_from, $range_to );

    $out_series = [];
    foreach ( $series as $mk => $s ) {
        $ex = mbp_fin_expenses_total( $expenses, mbp_fin_month_start( $mk ), min( mbp_fin_month_end( $mk ), $exp_cap ), $brand );
        if ( mbp_fin_month_start( $mk ) > $exp_cap ) $ex = 0;
        $s['expensesCents'] = $ex;
        $s['resultCents'] = $s['revenueCents'] - $s['purchaseCents'] - $ex - $s['adsCents'];
        $out_series[] = $s;
    }

    $packages = [];
    foreach ( $pk as $p ) {
        $has_cost = $p['missingQty'] === 0 && $p['varyingQty'] === 0;
        $p['costVaries'] = $p['missingQty'] === 0 && $p['varyingQty'] > 0;   // inköpspriset varierar (Mina Blodprover/Provitalia): ingen marginal, ingen varning
        $p['marginCents'] = $has_cost ? $p['revenueCents'] - $p['purchaseCents'] : null;
        $p['marginPct']   = ( $has_cost && $p['revenueCents'] > 0 ) ? round( 100 * ( $p['revenueCents'] - $p['purchaseCents'] ) / $p['revenueCents'], 1 ) : null;
        $packages[] = $p;
    }
    usort( $packages, static fn( $a, $b ) => $b['revenueCents'] <=> $a['revenueCents'] ?: strcmp( $a['name'], $b['name'] ) );

    $categories = [];
    foreach ( $by_cat as $c => $v ) $categories[] = [ 'category' => $c, 'cents' => $v ];

    $result = $tot['revenueCents'] - $tot['purchaseCents'] - $exp_total - $ads_tot['costCents'];
    return [
        'revenueCents'    => $tot['revenueCents'],
        'purchaseCents'   => $tot['purchaseCents'],
        'expensesCents'   => $exp_total,
        'adsCents'        => $ads_tot['costCents'],
        'ads'             => [
            'costCents' => $ads_tot['costCents'], 'clicks' => $ads_tot['clicks'], 'impressions' => $ads_tot['impressions'],
            'conversions' => round( $ads_tot['conversions'], 1 ),
            'adOrders' => $ad_orders, 'adRevenueCents' => $ad_revenue,
            'roas' => $ads_tot['costCents'] > 0 ? round( $ad_revenue / $ads_tot['costCents'], 2 ) : null,
            'costPerOrderCents' => $ad_orders > 0 ? (int) round( $ads_tot['costCents'] / $ad_orders ) : null,
            'campaigns' => $campaigns,
        ],
        'expensesByCategory' => $categories,
        'commonExpensesCents' => $common,
        'resultCents'     => $result,
        'marginPct'       => $tot['revenueCents'] > 0 ? round( 100 * $result / $tot['revenueCents'], 1 ) : null,
        'orders'          => $tot['orders'],
        'byBrand'         => $by_brand,
        'byMonth'         => $out_series,
        'byPackage'       => $packages,
        'missingCost'     => array_values( $missing ),
        'excludedOrders'  => $excluded_orders,
    ];
}

/**
 * Rensar och validerar rader från Google Ads-skriptet. Returnerar [ giltiga rader, antal avvisade ].
 * Rad in: date (ÅÅÅÅ-MM-DD), campaignId, campaign, costMicros (miljondels kronor), clicks, impressions, conversions.
 * Rad ut: day, campaignId, campaign, cents (hela öre), clicks, impressions, conversions. Datum högst 800 dagar bakåt, aldrig i framtiden.
 */
function mbp_ads_normalize_rows( $rows, string $today ): array {
    if ( ! is_array( $rows ) ) return [ [], 0 ];
    $oldest = gmdate( 'Y-m-d', strtotime( $today . ' -800 days' ) );
    $newest = gmdate( 'Y-m-d', strtotime( $today . ' +1 day' ) );   // marginal: kontots tidszon kan ligga före
    $ok = []; $bad = 0;
    foreach ( $rows as $r ) {
        if ( ! is_array( $r ) ) { $bad++; continue; }
        $day = isset( $r['date'] ) && is_string( $r['date'] ) ? trim( $r['date'] ) : '';
        $cid = isset( $r['campaignId'] ) ? (string) $r['campaignId'] : '';
        $micros = $r['costMicros'] ?? null;
        if ( ! mbp_fin_valid_day( $day ) || $day < $oldest || $day > $newest
            || ! preg_match( '/^[0-9A-Za-z_-]{1,32}$/', $cid )
            || ! is_numeric( $micros ) || $micros < 0 || $micros > 1e14 ) { $bad++; continue; }
        $clicks = max( 0, (int) ( $r['clicks'] ?? 0 ) ); $impr = max( 0, (int) ( $r['impressions'] ?? 0 ) );
        $conv = is_numeric( $r['conversions'] ?? null ) ? max( 0.0, round( (float) $r['conversions'], 2 ) ) : 0.0;
        $name = isset( $r['campaign'] ) && is_string( $r['campaign'] ) ? trim( $r['campaign'] ) : '';
        $ok[] = [
            'day' => $day, 'campaignId' => $cid, 'campaign' => function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 190 ) : substr( $name, 0, 190 ),
            'cents' => (int) round( (float) $micros / 10000 ), 'clicks' => $clicks, 'impressions' => $impr, 'conversions' => $conv,
        ];
    }
    return [ $ok, $bad ];
}
