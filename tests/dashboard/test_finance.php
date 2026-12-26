<?php
/* PHP-tester för ekonomin i översikten (utan WordPress/databas):
 *   php tests/dashboard/test_finance.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP), se tools/run-php-tests.sh. */
define( 'ABSPATH', '/fake/wp/' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
$GLOBALS['routes'] = []; $GLOBALS['filters'] = [];
function register_rest_route( $ns, $route, $args ) { $GLOBALS['routes'][ $route ] = $args; }
function add_action( $tag, $cb, $p = 10, $a = 1 ) { $GLOBALS['filters'][ $tag ][] = $cb; }
function get_option( $k, $d = false ) { return $d; }
function update_option( $k, $v, $a = null ) { return true; }
function is_wp_error( $x ) { return false; }

$n = 0; $f = 0;
function t( string $name, $got, $want ): void {
    global $n, $f; $n++;
    if ( $got !== $want ) { $f++; echo "FEL $name\n  fick   " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  väntade " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n"; }
}

require $plugin_dir . '/includes/finance-calc.php';

/* ---- Intäkt exkl. moms ---- */
t( 'momsfri order', mbp_fin_net_cents( 4290, 0, 0 ), 429000 );
t( 'moms dras av', mbp_fin_net_cents( 1250, 250, 0 ), 100000 );
t( 'delåterbetalning momsfri', mbp_fin_net_cents( 1290, 0, 290 ), 100000 );
t( 'delåterbetalning med moms proportionellt', mbp_fin_net_cents( 1250, 250, 625 ), 50000 );
t( 'helt återbetald', mbp_fin_net_cents( 1000, 0, 1000 ), 0 );
t( 'flyttal 0,1 x 10', mbp_fin_net_cents( 0.1 * 3, 0, 0 ), 30 );

/* ---- Nycklar och datum ---- */
t( 'variant ger v-nyckel', mbp_fin_item_key( 2716, 33 ), 'v2716' );
t( 'utan variant ger p-nyckel', mbp_fin_item_key( 0, 2791 ), 'p2791' );
t( 'giltigt datum', mbp_fin_valid_day( '2026-02-28' ), true );
t( 'ogiltigt datum 30 feb', mbp_fin_valid_day( '2026-02-30' ), false );
t( 'skräp är inte datum', mbp_fin_valid_day( 'imorgon' ), false );
t( 'månad framåt över årsskifte', mbp_fin_shift_month( '2026-12', 1 ), '2027-01' );
t( 'månad bakåt över årsskifte', mbp_fin_shift_month( '2026-01', -1 ), '2025-12' );
t( 'månad bakåt 12', mbp_fin_shift_month( '2026-12', -11 ), '2026-01' );
t( 'sista dag skottår', mbp_fin_month_end( '2028-02' ), '2028-02-29' );

/* ---- Prishistorik ---- */
$prices = [
    [ 'key' => 'v2716', 'from' => '2000-01-01', 'cents' => 280000 ],
    [ 'key' => 'v2716', 'from' => '2027-01-01', 'cents' => 300000 ],
    [ 'key' => 'v2717', 'from' => '2000-01-01', 'cents' => 290000 ],
];
t( 'gammalt pris före höjning', mbp_fin_price_at( $prices, 'v2716', '2026-12-31' ), 280000 );
t( 'nytt pris från och med datumet', mbp_fin_price_at( $prices, 'v2716', '2027-01-01' ), 300000 );
t( 'okänd produkt saknar pris', mbp_fin_price_at( $prices, 'v9999', '2026-12-01' ), null );
t( 'pris som börjar gälla senare ger null', mbp_fin_price_at( [ [ 'key' => 'x', 'from' => '2027-01-01', 'cents' => 1 ] ], 'x', '2026-12-01' ), null );

/* ---- Utgifter ---- */
$single = [ 'id' => 1, 'date' => '2026-11-15', 'category' => 'Program', 'brand' => '', 'cents' => 50000, 'recurring' => false, 'rfrom' => '', 'rto' => '' ];
t( 'enstaka utgift i intervall', mbp_fin_expense_in_range( $single, '2026-11-01', '2026-11-30' ), 50000 );
t( 'enstaka utgift utanför', mbp_fin_expense_in_range( $single, '2026-12-01', '2026-12-31' ), 0 );
$rec = [ 'id' => 2, 'date' => '2026-10-20', 'category' => 'Lokal', 'brand' => '', 'cents' => 300000, 'recurring' => true, 'rfrom' => '2026-10-01', 'rto' => '' ];
t( 'återkommande: hel månad ger hela beloppet', mbp_fin_expense_in_range( $rec, '2026-11-01', '2026-11-30' ), 300000 );
t( 'återkommande: halv månad prorateras (15 av 30 dagar)', mbp_fin_expense_in_range( $rec, '2026-11-16', '2026-11-30' ), 150000 );
t( 'återkommande: tre månader', mbp_fin_expense_in_range( $rec, '2026-10-01', '2026-12-31' ), 900000 );
t( 'återkommande: före startmånaden', mbp_fin_expense_in_range( $rec, '2026-08-01', '2026-09-30' ), 0 );
t( 'återkommande: startmånaden räknas hel även om datumet är mitt i', mbp_fin_expense_in_range( $rec, '2026-10-01', '2026-10-31' ), 300000 );
$rec_end = [ 'id' => 3, 'date' => '2026-01-05', 'category' => 'Lokal', 'brand' => 'niptonline', 'cents' => 100000, 'recurring' => true, 'rfrom' => '2026-01-01', 'rto' => '2026-03-01' ];
t( 'återkommande med slut: jan-mar = 3 månader', mbp_fin_expense_in_range( $rec_end, '2026-01-01', '2026-12-31' ), 300000 );
t( 'återkommande med slut: efter slutmånaden 0', mbp_fin_expense_in_range( $rec_end, '2026-04-01', '2026-04-30' ), 0 );
$by = [];
t( 'utgifter per verksamhet: bara egna när verksamhet vald', mbp_fin_expenses_total( [ $single, $rec_end ], '2026-01-01', '2026-12-31', 'niptonline', $by ), 300000 );
t( 'utgifter alla = gemensamma + egna', mbp_fin_expenses_total( [ $single, $rec_end ], '2026-01-01', '2026-12-31', 'all', $by ), 350000 );
t( 'utgifter per kategori sorterade störst först', array_keys( $by ), [ 'Lokal', 'Program' ] );

/* ---- Sammanställning ---- */
$O = static function ( int $id, string $day, string $brand, int $net, array $items, bool $excl = false ): array {
    return [ 'id' => $id, 'day' => $day, 'brand' => $brand, 'net' => $net, 'excluded' => $excl, 'items' => $items ];
};
$I = static fn( string $key, string $name, int $qty, int $line ): array => [ 'key' => $key, 'name' => $name, 'qty' => $qty, 'line' => $line ];
$orders = [
    $O( 1, '2026-12-02', 'niptonline', 429000, [ $I( 'v2716', 'NIPT Basic', 1, 429000 ) ] ),
    $O( 2, '2026-12-03', 'niptonline', 479000, [ $I( 'v2717', 'NIPT Standard', 1, 479000 ) ] ),
    $O( 3, '2026-12-04', 'minablodprover', 89000, [ $I( 'p24', 'Sköldkörteltest', 1, 89000 ) ] ),        // saknar inköpspris
    $O( 4, '2026-12-05', 'minablodprover', 50000, [ $I( 'p2791', 'Testprodukt', 1, 50000 ) ] ),         // uteslutet via produkt
    $O( 5, '2026-12-06', 'niptonline', 429000, [ $I( 'v2716', 'NIPT Basic', 1, 429000 ) ], true ),      // uteslutet via order
    $O( 6, '2026-11-20', 'niptonline', 649000, [ $I( 'v2716', 'NIPT Basic', 1, 649000 ) ] ),            // nov
    $O( 7, '2025-12-20', 'niptonline', 111100, [ $I( 'v2716', 'NIPT Basic', 1, 111100 ) ] ),            // utanför 12 mån
];
$expenses = [
    [ 'id' => 1, 'date' => '2026-12-01', 'category' => 'Lokal', 'brand' => '', 'cents' => 300000, 'note' => '', 'recurring' => true, 'rfrom' => '2026-11-01', 'rto' => '' ],
    [ 'id' => 2, 'date' => '2026-12-10', 'category' => 'Marknadsföring', 'brand' => 'niptonline', 'cents' => 100000, 'note' => '', 'recurring' => false, 'rfrom' => '', 'rto' => '' ],
];
$opts = [ 'from' => '2026-12-01', 'to' => '2026-12-31', 'brand' => 'all', 'end_month' => '2026-12', 'months' => 12, 'today' => '2026-12-10', 'excluded_products' => [ 'p2791' ] ];
$r = mbp_fin_summarize( $orders, $prices, $expenses, $opts );
t( 'december: intäkt = order 1+2+3', $r['revenueCents'], 429000 + 479000 + 89000 );
t( 'december: inköp = 2800+2900 (order 3 saknar pris)', $r['purchaseCents'], 280000 + 290000 );
t( 'december: antal ordrar (uteslutna räknas inte)', $r['orders'], 3 );
t( 'december: utgifter = 3000 hyra + 1000 marknad', $r['expensesCents'], 400000 );
t( 'december: resultat', $r['resultCents'], 997000 - 570000 - 400000 );
t( 'december: Mina Blodprover utan pris är ingen varning (inköpspriset varierar)', $r['missingCost'], [] );
t( 'december: 2 uteslutna ordrar (testprodukt + manuell)', $r['excludedOrders'], 2 );
t( 'december: gemensamma utgifter separat', $r['commonExpensesCents'], 300000 );
t( 'december: marginal i procent', $r['marginPct'], round( 100 * 27000 / 997000, 1 ) );
t( 'per verksamhet: niptonline intäkt', $r['byBrand']['niptonline']['revenueCents'], 908000 );
t( 'per verksamhet: niptonline resultat (egna utgifter 1000)', $r['byBrand']['niptonline']['resultCents'], 908000 - 570000 - 100000 );
t( 'per verksamhet: minablodprover resultat utan gemensamma', $r['byBrand']['minablodprover']['resultCents'], 89000 );
t( 'serie: 12 månader, äldst först', [ $r['byMonth'][0]['month'], $r['byMonth'][11]['month'], count( $r['byMonth'] ) ], [ '2026-01', '2026-12', 12 ] );
t( 'serie: november intäkt', $r['byMonth'][10]['revenueCents'], 649000 );
t( 'serie: november inköp', $r['byMonth'][10]['purchaseCents'], 280000 );
t( 'serie: november utgifter (hyra från nov)', $r['byMonth'][10]['expensesCents'], 300000 );
t( 'serie: order äldre än 12 månader ingår inte', array_sum( array_column( $r['byMonth'], 'revenueCents' ) ), 997000 + 649000 );
t( 'paket: NIPT Basic 1 st, marginal 1490', [ $r['byPackage'][0]['name'], $r['byPackage'][0]['qty'], $r['byPackage'][0]['marginCents'] ], [ 'NIPT Standard', 1, 479000 - 290000 ] );
$basic = array_values( array_filter( $r['byPackage'], fn( $p ) => $p['key'] === 'v2716' ) )[0];
t( 'paket: Basic marginal', $basic['marginCents'], 429000 - 280000 );
$sk = array_values( array_filter( $r['byPackage'], fn( $p ) => $p['key'] === 'p24' ) )[0];
t( 'paket i Mina Blodprover utan pris: ingen marginal (null, inte 0), markerat som varierande', [ $sk['marginCents'], $sk['marginPct'], $sk['missingQty'], $sk['costVaries'] ], [ null, null, 0, true ] );
$rmiss = mbp_fin_summarize( [ $O( 20, '2026-12-08', 'niptonline', 100000, [ $I( 'v9999', 'NIPT Nytt', 2, 100000 ) ] ), $O( 21, '2026-12-08', 'provitalia', 50000, [ $I( 'p500', 'Provitalia-paket', 1, 50000 ) ] ) ], $prices, [], $opts );
t( 'niptonline-produkt utan pris ger varning', $rmiss['missingCost'], [ [ 'key' => 'v9999', 'name' => 'NIPT Nytt', 'qty' => 2 ] ] );
t( 'Provitalia utan pris ger ingen varning', count( $rmiss['missingCost'] ), 1 );
$pv = array_values( array_filter( $rmiss['byPackage'], fn( $p ) => $p['key'] === 'p500' ) )[0];
t( 'Provitalia-paket: varierar, ingen marginal', [ $pv['costVaries'], $pv['marginCents'] ], [ true, null ] );
$nn = array_values( array_filter( $rmiss['byPackage'], fn( $p ) => $p['key'] === 'v9999' ) )[0];
t( 'niptonline-paket utan pris: saknas (inte varierar)', [ $nn['costVaries'], $nn['marginCents'], $nn['missingQty'] ], [ false, null, 2 ] );
t( 'utgiftskategorier', $r['expensesByCategory'], [ [ 'category' => 'Lokal', 'cents' => 300000 ], [ 'category' => 'Marknadsföring', 'cents' => 100000 ] ] );

$rn = mbp_fin_summarize( $orders, $prices, $expenses, array_merge( $opts, [ 'brand' => 'niptonline' ] ) );
t( 'verksamhet vald: intäkt', $rn['revenueCents'], 908000 );
t( 'verksamhet vald: utgifter bara egna', $rn['expensesCents'], 100000 );
t( 'verksamhet vald: serien följer verksamheten (nov)', $rn['byMonth'][10]['revenueCents'], 649000 );
t( 'verksamhet vald: serien utan gemensam hyra i nov', $rn['byMonth'][10]['expensesCents'], 0 );
$rm = mbp_fin_summarize( $orders, $prices, $expenses, array_merge( $opts, [ 'brand' => 'minablodprover' ] ) );
t( 'annan verksamhet: resultat = intäkt, saknat pris ger inköp 0', [ $rm['revenueCents'], $rm['purchaseCents'], $rm['resultCents'] ], [ 89000, 0, 89000 ] );

$ra = mbp_fin_summarize( $orders, $prices, $expenses, array_merge( $opts, [ 'from' => null, 'to' => null ] ) );
t( 'hela tiden: alla giltiga ordrar (1,2,3,6,7)', $ra['orders'], 5 );
t( 'hela tiden: utgifter räknas bara till och med innevarande månad (hyra nov+dec + marknad)', $ra['expensesCents'], 600000 + 100000 );
$rf = mbp_fin_summarize( [], $prices, $expenses, array_merge( $opts, [ 'from' => '2026-01-01', 'to' => '2026-12-31' ] ) );
t( 'år utan ordrar: inga fel, resultat = minus utgifter', [ $rf['orders'], $rf['resultCents'], $rf['marginPct'] ], [ 0, -700000, null ] );
$rz = mbp_fin_summarize( [], [], [], $opts );
t( 'helt tomt', [ $rz['revenueCents'], $rz['resultCents'], $rz['byPackage'] ], [ 0, 0, [] ] );


/* ---- Google Ads ---- */
$adsRows = [
    [ 'day' => '2026-12-02', 'campaignId' => '111', 'campaign' => 'NIPT sök', 'brand' => 'niptonline', 'cents' => 50000, 'clicks' => 40, 'impressions' => 900, 'conversions' => 2.0 ],
    [ 'day' => '2026-12-03', 'campaignId' => '111', 'campaign' => 'NIPT sök (ny)', 'brand' => 'niptonline', 'cents' => 30000, 'clicks' => 20, 'impressions' => 500, 'conversions' => 1.0 ],
    [ 'day' => '2026-12-04', 'campaignId' => '222', 'campaign' => 'Blodprov', 'brand' => 'minablodprover', 'cents' => 10000, 'clicks' => 8, 'impressions' => 200, 'conversions' => 0.5 ],
    [ 'day' => '2026-11-20', 'campaignId' => '111', 'campaign' => 'NIPT sök', 'brand' => 'niptonline', 'cents' => 70000, 'clicks' => 30, 'impressions' => 700, 'conversions' => 1.0 ],
    [ 'day' => '2026-12-20', 'campaignId' => '111', 'campaign' => 'Framtid', 'brand' => 'niptonline', 'cents' => 99999, 'clicks' => 1, 'impressions' => 1, 'conversions' => 0 ],   // efter idag: räknas inte
];
$ordersG = $orders;
$ordersG[0]['gclid'] = true;    // order 1 (429 000) kom via annons
$ordersG[4]['gclid'] = true;    // order 5 är uteslutet: får inte räknas
$ra1 = mbp_fin_summarize( $ordersG, $prices, $expenses, array_merge( $opts, [ 'ads' => $adsRows ] ) );
t( 'ads: kostnad i perioden (framtida rad räknas inte)', $ra1['adsCents'], 90000 );
t( 'ads: klick, visningar, konverteringar', [ $ra1['ads']['clicks'], $ra1['ads']['impressions'], $ra1['ads']['conversions'] ], [ 68, 1600, 3.5 ] );
t( 'ads: ordrar och intäkt via annons (uteslutet räknas inte)', [ $ra1['ads']['adOrders'], $ra1['ads']['adRevenueCents'] ], [ 1, 429000 ] );
t( 'ads: kostnad per order och intäkt per annonskrona', [ $ra1['ads']['costPerOrderCents'], $ra1['ads']['roas'] ], [ 90000, 4.77 ] );
t( 'ads: resultatet minskar med annonskostnaden', $ra1['resultCents'], $r['resultCents'] - 90000 );
t( 'ads: per verksamhet', [ $ra1['byBrand']['niptonline']['adsCents'], $ra1['byBrand']['minablodprover']['adsCents'], $ra1['byBrand']['provitalia']['adsCents'] ], [ 80000, 10000, 0 ] );
t( 'ads: verksamhetens resultat minskar', $ra1['byBrand']['niptonline']['resultCents'], $r['byBrand']['niptonline']['resultCents'] - 80000 );
t( 'ads: månadsserien (nov och dec)', [ $ra1['byMonth'][10]['adsCents'], $ra1['byMonth'][11]['adsCents'] ], [ 70000, 90000 + 99999 ] );
t( 'ads: kampanjer sorterade på kostnad, senaste namn', array_map( fn( $c ) => [ $c['id'], $c['name'], $c['costCents'] ], $ra1['ads']['campaigns'] ), [ [ '111', 'NIPT sök (ny)', 80000 ], [ '222', 'Blodprov', 10000 ] ] );
$ra2 = mbp_fin_summarize( $ordersG, $prices, $expenses, array_merge( $opts, [ 'ads' => $adsRows, 'brand' => 'niptonline' ] ) );
t( 'ads: verksamhet vald räknar bara dess kampanjer', [ $ra2['adsCents'], count( $ra2['ads']['campaigns'] ) ], [ 80000, 1 ] );
t( 'ads: utan annonsdata blir allt noll och roas null', [ $r['adsCents'], $r['ads']['roas'], $r['ads']['costPerOrderCents'], $r['ads']['campaigns'] ], [ 0, null, null, [] ] );
$ra3 = mbp_fin_summarize( $ordersG, $prices, $expenses, array_merge( $opts, [ 'ads' => [ [ 'day' => '2026-12-02', 'campaignId' => '9', 'campaign' => 'X', 'brand' => 'okänd', 'cents' => 5000, 'clicks' => 1, 'impressions' => 1, 'conversions' => 0 ] ] ] ) );
t( 'ads: okänd verksamhet hamnar på niptonline', $ra3['byBrand']['niptonline']['adsCents'], 5000 );

/* ---- niptonline startade 1 oktober 2026: annonser och utgifter före det hör till Mina Blodprover ---- */
$A = static fn( string $day, int $cents ): array => [ 'day' => $day, 'campaignId' => '111', 'campaign' => 'NIPT', 'brand' => 'niptonline', 'cents' => $cents, 'clicks' => 1, 'impressions' => 1, 'conversions' => 0 ];
$optsStart = array_merge( $opts, [ 'from' => null, 'to' => null, 'ads' => [ $A( '2026-09-30', 1000 ), $A( '2026-10-01', 200 ) ] ] );
$rs = mbp_fin_summarize( [], [], [], $optsStart );
t( 'start: annons 30 sep → Mina Blodprover, 1 okt → niptonline', [ $rs['byBrand']['minablodprover']['adsCents'], $rs['byBrand']['niptonline']['adsCents'], $rs['adsCents'] ], [ 1000, 200, 1200 ] );
t( 'start: kampanjen visas med senaste verksamheten', $rs['ads']['campaigns'][0]['brand'], 'niptonline' );
$rsn = mbp_fin_summarize( [], [], [], array_merge( $optsStart, [ 'brand' => 'niptonline' ] ) );
t( 'start: niptonline-filtret räknar bara annonser från 1 okt', [ $rsn['adsCents'], $rsn['byMonth'][8]['adsCents'], $rsn['byMonth'][9]['adsCents'] ], [ 200, 0, 200 ] );
$X = static fn( string $date, bool $rec, string $rfrom, string $rto ): array => [ 'id' => 1, 'date' => $date, 'category' => 'K', 'brand' => 'niptonline', 'cents' => 100, 'note' => '', 'recurring' => $rec, 'rfrom' => $rfrom, 'rto' => $rto ];
$sp = static function ( array $e ): array { return array_map( static fn( $x ) => [ $x['brand'], $x['rfrom'], $x['rto'] ], mbp_fin_apply_start_to_expenses( [ $e ] ) ); };
t( 'start: engångsutgift före start', mbp_fin_apply_start_to_expenses( [ $X( '2026-09-15', false, '', '' ) ] )[0]['brand'], 'minablodprover' );
t( 'start: engångsutgift från start', mbp_fin_apply_start_to_expenses( [ $X( '2026-10-01', false, '', '' ) ] )[0]['brand'], 'niptonline' );
t( 'start: återkommande utan slut delas', $sp( $X( '2026-08-01', true, '2026-08-01', '' ) ), [ [ 'minablodprover', '2026-08-01', '2026-09-01' ], [ 'niptonline', '2026-10-01', '' ] ] );
t( 'start: återkommande som slutar före start flyttas bara', $sp( $X( '2026-07-01', true, '2026-07-01', '2026-08-01' ) ), [ [ 'minablodprover', '2026-07-01', '2026-08-01' ] ] );
t( 'start: återkommande från start rörs inte', $sp( $X( '2026-10-01', true, '2026-10-01', '' ) ), [ [ 'niptonline', '2026-10-01', '' ] ] );
$rx = mbp_fin_summarize( [], [], [ $X( '2026-08-01', true, '2026-08-01', '' ) ], array_merge( $opts, [ 'from' => null, 'to' => null ] ) );
t( 'start: delad utgift summeras en gång (aug–dec = 5 månader)', [ $rx['expensesCents'], $rx['byBrand']['minablodprover']['expensesCents'], $rx['byBrand']['niptonline']['expensesCents'] ], [ 500, 200, 300 ] );

/* ---- Inläsning från Google Ads-skriptet ---- */
[ $nr, $nbad ] = mbp_ads_normalize_rows( [
    [ 'date' => '2026-12-09', 'campaignId' => '123', 'campaign' => 'Kampanj', 'costMicros' => 12345678, 'clicks' => '7', 'impressions' => 100, 'conversions' => 1.234 ],
    [ 'date' => '2026-12-09', 'campaignId' => 456, 'costMicros' => '10000' ],
    [ 'date' => '2026-12-32', 'campaignId' => '1', 'costMicros' => 1 ],                 // ogiltigt datum
    [ 'date' => '2030-01-01', 'campaignId' => '1', 'costMicros' => 1 ],                 // framtiden
    [ 'date' => '2020-01-01', 'campaignId' => '1', 'costMicros' => 1 ],                 // för gammalt
    [ 'date' => '2026-12-09', 'campaignId' => 'a b', 'costMicros' => 1 ],               // ogiltigt id
    [ 'date' => '2026-12-09', 'campaignId' => '1', 'costMicros' => -5 ],                // negativt
    [ 'date' => '2026-12-09', 'campaignId' => '1', 'costMicros' => 'abc' ],             // ingen siffra
    'skräp',
], '2026-12-10' );
t( 'inläsning: antal giltiga och avvisade', [ count( $nr ), $nbad ], [ 2, 7 ] );
t( 'inläsning: miljondelar blir öre (12 345 678 µ = 12,35 kr)', $nr[0]['cents'], 1235 );
t( 'inläsning: heltal och avrundning', [ $nr[0]['clicks'], $nr[0]['conversions'], $nr[1]['campaignId'], $nr[1]['cents'], $nr[1]['campaign'] ], [ 7, 1.23, '456', 1, '' ] );
t( 'inläsning: inte en lista ger tomt', mbp_ads_normalize_rows( 'x', '2026-12-10' ), [ [], 0 ] );

/* ---- Ägarskydd: alla ekonomirutter kräver ägare ---- */
define( 'MBP_PORTAL_TEST', 1 );
function register_activation_hook() {}
function wp_json_encode( $d ) { return json_encode( $d ); }
function current_time( $t ) { return '2026-12-10 12:00:00'; }
class WP_REST_Request {}
class WP_Error {}
class WC_Order {}
class WC_Order_Refund {}
require $plugin_dir . '/includes/finance.php';
foreach ( $GLOBALS['filters']['rest_api_init'] ?? [] as $cb ) $cb();
$bad = []; $count = 0; $keyAuth = [];
foreach ( $GLOBALS['routes'] as $route => $args ) {
    $defs = isset( $args['methods'] ) ? [ $args ] : $args;
    foreach ( $defs as $d ) {
        $count++;
        $pc = $d['permission_callback'] ?? '';
        if ( $route === '/ads/ingest' ) { $keyAuth[] = $pc; continue; }   // enda rutten utan ägarinloggning: kräver i stället Google Ads-nyckeln
        if ( $pc !== 'mbp_portal_agare_required' ) $bad[] = $route;
    }
}
t( 'alla ekonomirutter utom annonsinläsningen kräver ägare (mbp_portal_agare_required)', $bad, [] );
t( 'annonsinläsningen kräver annonsnyckeln (mbp_ads_authenticate)', $keyAuth, [ 'mbp_ads_authenticate' ] );
t( 'ekonomi- och annonsrutterna är registrerade (14 st)', $count, 14 );
t( 'kronor till öre: komma och mellanslag', mbp_fin_kr_to_cents( '1 250,50' ), 125050 );
t( 'kronor till öre: skräp ger null', mbp_fin_kr_to_cents( 'abc' ), null );
t( 'kronor till öre: negativt ger null', mbp_fin_kr_to_cents( '-5' ), null );

/* ---- Norska delen och flerval (översikten) ---- */
t( 'segment: norsk niptonline-order', mbp_fin_segment( 'niptonline', 'NO' ), 'niptonline_no' );
t( 'segment: svensk niptonline-order', mbp_fin_segment( 'niptonline', 'SE' ), 'niptonline' );
t( 'segment: andra verksamheter påverkas inte av marknad', mbp_fin_segment( 'minablodprover', 'NO' ), 'minablodprover' );
t( 'urval: tomt och okänt ger alla', [ mbp_fin_parse_selection( '' ), mbp_fin_parse_selection( 'skräp' ), mbp_fin_parse_selection( 'all' ) ], [ 'all', 'all', 'all' ] );
t( 'urval: en del', mbp_fin_parse_selection( 'niptonline_no' ), [ 'niptonline_no' ] );
t( 'urval: två delar, skräp och dubbletter rensas', mbp_fin_parse_selection( 'niptonline, niptonline_no,niptonline,x' ), [ 'niptonline', 'niptonline_no' ] );
t( 'urval: alla fyra delar = alla', mbp_fin_parse_selection( 'minablodprover,niptonline,niptonline_no,provitalia' ), 'all' );
$NO = static fn( int $id, string $day, int $net, array $items ): array => [ 'id' => $id, 'day' => $day, 'brand' => 'niptonline', 'market' => 'NO', 'net' => $net, 'excluded' => false, 'items' => $items ];
$ordersNo = array_merge( $orders, [ $NO( 30, '2026-12-07', 600000, [ $I( 'v2716', 'NIPT Basic', 1, 600000 ) ] ) ] );
$rNoAll = mbp_fin_summarize( $ordersNo, $prices, $expenses, $opts );
t( 'norsk del: egen post per verksamhet', [ $rNoAll['byBrand']['niptonline_no']['revenueCents'], $rNoAll['byBrand']['niptonline_no']['orders'], $rNoAll['byBrand']['niptonline_no']['purchaseCents'] ], [ 600000, 1, 280000 ] );
t( 'norsk del: räknas inte in i svenska niptonline', $rNoAll['byBrand']['niptonline']['revenueCents'], 908000 );
t( 'alla: totalen innehåller norska ordrar', $rNoAll['revenueCents'], 997000 + 600000 );
$rOnlyNo = mbp_fin_summarize( $ordersNo, $prices, $expenses, array_merge( $opts, [ 'brand' => [ 'niptonline_no' ] ] ) );
t( 'bara norska: intäkt, inköp, ordrar', [ $rOnlyNo['revenueCents'], $rOnlyNo['purchaseCents'], $rOnlyNo['orders'] ], [ 600000, 280000, 1 ] );
t( 'bara norska: inga utgifter (de hör till svenska niptonline)', [ $rOnlyNo['expensesCents'], $rOnlyNo['resultCents'] ], [ 0, 320000 ] );
t( 'bara norska: serien följer valet', $rOnlyNo['byMonth'][11]['revenueCents'], 600000 );
$rSeNo = mbp_fin_summarize( $ordersNo, $prices, $expenses, array_merge( $opts, [ 'brand' => [ 'niptonline', 'niptonline_no' ] ] ) );
t( 'svenska + norska: intäkt och inköp läggs ihop', [ $rSeNo['revenueCents'], $rSeNo['purchaseCents'], $rSeNo['orders'] ], [ 908000 + 600000, 570000 + 280000, 3 ] );
t( 'svenska + norska: niptonlines egna utgifter, inte gemensamma', $rSeNo['expensesCents'], 100000 );
t( 'svenska + norska: resultat', $rSeNo['resultCents'], 1508000 - 850000 - 100000 );
t( 'svenska + norska: paketen summeras över båda', array_values( array_filter( $rSeNo['byPackage'], fn( $p ) => $p['key'] === 'v2716' ) )[0]['qty'], 2 );
t( 'svenska + norska: serien följer valet (nov = bara svensk order)', $rSeNo['byMonth'][10]['revenueCents'], 649000 );
$rMixed = mbp_fin_summarize( $ordersNo, $prices, $expenses, array_merge( $opts, [ 'brand' => [ 'minablodprover', 'niptonline_no' ] ] ) );
t( 'minablodprover + norska: bara de två', [ $rMixed['revenueCents'], $rMixed['orders'] ], [ 89000 + 600000, 2 ] );
t( 'tidigare sträng-värde fungerar fortfarande', mbp_fin_summarize( $ordersNo, $prices, $expenses, array_merge( $opts, [ 'brand' => 'niptonline' ] ) )['revenueCents'], 908000 );


echo ( $n - $f ) . "/$n ok\n";
exit( $f ? 1 : 0 );
