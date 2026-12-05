<?php
/**
 * Nattlig synk av provtagningsställen från Provios API (2026-11-12).
 *
 * GET https://api.provio.nu/v1/locations (nyckel: NIPTCO_PROVIO_API_KEY i wp-config.php).
 * Datan normaliseras och sparas i optionen `niptonline_provio_data` (inte autoload). Sidorna läser
 * bara den sparade kopian (se niptonline-clinics.php) – ingen sidvisning anropar Provio.
 *
 *  - Kör varje natt ~03:30 via WP-cron (hook niptonline_provio_sync_event). Första gången (ingen
 *    data än) körs den ~1 minut efter första sidladdning.
 *  - Manuellt:  wp eval 'print_r( niptonline_provio_sync() );'
 *  - Säkerhetsspärrar: fel/ovanligt få platser => gamla datan behålls. Efter 3 nätter i rad med fel
 *    mejlas ägaren.
 *  - Ändrad data => page-cachen (W3 Total Cache) töms, och ett mejl med skillnaderna skickas
 *    (borttagna/nya/ändrade kliniker, slutdatum, nya kliniker som saknar ortssida).
 *
 * Tester kan peka om optionen med define('NIPT_PROVIO_OPTION', '...') och stänga av mejl/cache
 * med define('NIPT_PROVIO_NOMAIL', true) / define('NIPT_PROVIO_NOFLUSH', true).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const NIPT_PROVIO_URL = 'https://api.provio.nu/v1/locations';

/* ============================================================
   NORMALISERING
   ============================================================ */

/** Kompakta öppettider av Provios `weekly`: "mån–fre 08:00–16:00, lör 09:00–12:00". Tom sträng om inget går att läsa. */
function niptonline_provio_fmt_hours( $weekly ) {
    if ( ! is_array( $weekly ) || ! $weekly ) return '';
    $names = [ 'monday' => 'mån', 'tuesday' => 'tis', 'wednesday' => 'ons', 'thursday' => 'tors',
               'friday' => 'fre', 'saturday' => 'lör', 'sunday' => 'sön' ];
    $by = [];
    foreach ( $weekly as $r ) {
        $d = is_array( $r ) ? (string) ( $r['day'] ?? '' ) : '';
        $o = is_array( $r ) ? (string) ( $r['opens'] ?? '' ) : '';
        $c = is_array( $r ) ? (string) ( $r['closes'] ?? '' ) : '';
        if ( ! isset( $names[ $d ] ) || ! preg_match( '/^\d{2}:\d{2}$/', $o ) || ! preg_match( '/^\d{2}:\d{2}$/', $c ) ) continue;
        $by[ $d ][] = $o . '–' . $c;
    }
    if ( ! $by ) return '';
    $groups = [];
    $gi     = null;
    foreach ( array_keys( $names ) as $d ) {
        if ( ! isset( $by[ $d ] ) ) { $gi = null; continue; }
        sort( $by[ $d ] );
        $sig = implode( ' & ', $by[ $d ] );
        if ( $gi !== null && $groups[ $gi ]['sig'] === $sig ) {
            $groups[ $gi ]['to'] = $d;
        } else {
            $groups[] = [ 'from' => $d, 'to' => $d, 'sig' => $sig ];
            $gi = count( $groups ) - 1;
        }
    }
    $parts = [];
    foreach ( array_slice( $groups, 0, 4 ) as $g ) {
        $label   = $g['from'] === $g['to'] ? $names[ $g['from'] ] : $names[ $g['from'] ] . '–' . $names[ $g['to'] ];
        $parts[] = $label . ' ' . $g['sig'];
    }
    return implode( ', ', $parts ) . ( count( $groups ) > 4 ? ' …' : '' );
}

/**
 * Telefonfältet är fritext hos Provio ("Boka tid genom att ringa 026107560" förekommer). Bara värden som
 * ser ut som ett rent telefonnummer används. Returnerar [ visningstext, tel-länk ] eller [ '', '' ].
 */
function niptonline_provio_clean_phone( $raw ) {
    $raw = trim( (string) $raw );
    if ( $raw === '' || ! preg_match( '/^[+0-9()\s.\-]{6,24}$/', $raw ) ) return [ '', '' ];
    $raw    = str_replace( '(0)', '', $raw );
    $digits = preg_replace( '/[^0-9+]/', '', $raw );
    if ( strlen( preg_replace( '/\D/', '', $digits ) ) < 6 ) return [ '', '' ];
    $disp = preg_replace( '/^\+46\s*/', '0', $raw );   // +46 70 … -> 070 …
    return [ trim( $disp ), $digits ];
}

/** Ett Provio-objekt -> vår kompakta post. Null om id/namn saknas. */
function niptonline_provio_normalise( $l ) {
    if ( ! is_array( $l ) || empty( $l['id'] ) || empty( $l['name'] ) ) return null;
    $a     = is_array( $l['address'] ?? null ) ? $l['address'] : [];
    $line1 = trim( (string) ( $a['line1'] ?? '' ) );
    $line2 = rtrim( trim( (string) ( $a['line2'] ?? '' ) ), ' .' );
    $addr  = $line1;
    // Radtillägget ("Plan 4", "ICA Tornet") är ofta till hjälp, men ibland en hel vägbeskrivning – då utelämnas det.
    if ( $line2 !== '' && mb_strlen( $line2 ) <= 40 ) $addr = $addr !== '' ? $addr . ', ' . $line2 : $line2;
    if ( $addr === '' ) $addr = trim( explode( ',', (string) ( $a['display'] ?? '' ) )[0] );

    $zd  = preg_replace( '/\D/', '', (string) ( $a['postcode'] ?? '' ) );
    $zip = strlen( $zd ) === 5 ? substr( $zd, 0, 3 ) . ' ' . substr( $zd, 3 ) : trim( (string) ( $a['postcode'] ?? '' ) );
    $ort = trim( preg_replace( '/,\s*Sverige$/u', '', (string) ( $a['city'] ?? '' ) ) );

    $sv = function ( $list ) {
        $out = [];
        foreach ( (array) $list as $x ) {
            $t = is_array( $x ) ? trim( (string) ( $x['sv'] ?? '' ) ) : '';
            if ( $t !== '' ) $out[] = $t;
        }
        return $out;
    };
    $booking = $sv( $l['booking_types'] ?? [] );
    $mobile  = in_array( 'Mobil enhet', $sv( $l['location_types'] ?? [] ), true )
            || false !== stripos( (string) $l['name'], 'mobil vårdenhet' );

    $oh     = is_array( $l['opening_hours'] ?? null ) ? $l['opening_hours'] : [];
    $weekly = $oh['weekly'] ?? [];
    if ( ! $weekly ) {
        foreach ( (array) ( $oh['periods'] ?? [] ) as $p ) {
            if ( ! empty( $p['is_default'] ) && ! empty( $p['weekly'] ) ) { $weekly = $p['weekly']; break; }
        }
    }

    $contact = is_array( $l['contact'] ?? null ) ? $l['contact'] : [];
    list( $phone, $tel ) = niptonline_provio_clean_phone( $contact['phone'] ?? '' );
    $book = trim( (string) ( $l['booking_url'] ?? '' ) );
    if ( ! preg_match( '#^https://[^\s]+$#i', $book ) ) $book = '';

    $co = is_array( $l['coordinates'] ?? null ) ? $l['coordinates'] : [];
    return [
        'id'          => (string) $l['id'],
        'name'        => trim( (string) $l['name'] ),
        'addr'        => $addr,
        'zip'         => $zip,
        'ort'         => $ort,
        'county'      => trim( (string) ( $l['county'] ?? '' ) ),
        'lat'         => isset( $co['lat'] ) ? round( (float) $co['lat'], 5 ) : null,
        'lng'         => isset( $co['lng'] ) ? round( (float) $co['lng'], 5 ) : null,
        'phone'       => $phone,
        'tel'         => $tel,
        'book_url'    => $book,
        'booking'     => $booking,
        'hours'       => niptonline_provio_fmt_hours( $weekly ),
        'mobile'      => $mobile,
        'status'      => (string) ( $l['status'] ?? 'active' ),
        'active_from' => $l['active_from'] ?? null,
        'last_day'    => $l['last_day_shown'] ?? null,
    ];
}

/* ============================================================
   HÄMTNING
   ============================================================ */

/** Rå lista av Provio-platser, eller WP_Error. */
function niptonline_provio_fetch() {
    if ( ! defined( 'NIPTCO_PROVIO_API_KEY' ) || ! NIPTCO_PROVIO_API_KEY ) {
        return new WP_Error( 'no_key', 'NIPTCO_PROVIO_API_KEY saknas i wp-config.php.' );
    }
    $res = wp_remote_get( NIPT_PROVIO_URL, [
        'timeout'    => 25,
        'user-agent' => 'niptonline.se/provio-sync',
        'headers'    => [ 'Authorization' => 'Bearer ' . NIPTCO_PROVIO_API_KEY, 'Accept' => 'application/json' ],
    ] );
    if ( is_wp_error( $res ) ) return $res;
    $code = (int) wp_remote_retrieve_response_code( $res );
    if ( $code !== 200 ) return new WP_Error( 'http_' . $code, 'Provio svarade HTTP ' . $code . '.' );
    $json = json_decode( wp_remote_retrieve_body( $res ), true );
    if ( ! is_array( $json ) || ! isset( $json['locations'] ) || ! is_array( $json['locations'] ) ) {
        return new WP_Error( 'bad_json', 'Oväntat svar från Provio (ingen locations-lista).' );
    }
    return $json['locations'];
}

/* ============================================================
   JÄMFÖRELSE + RAPPORT
   ============================================================ */

/** Skillnader som påverkar texterna på sidorna (inte öppettider/telefon, som ändras ofta). */
function niptonline_provio_diff( array $old, array $new ) {
    $diff = [ 'added' => [], 'removed' => [], 'changed' => [], 'closing' => [], 'opening' => [], 'activated' => [] ];
    foreach ( $new as $id => $n ) if ( ! isset( $old[ $id ] ) ) $diff['added'][ $id ] = $n;
    foreach ( $old as $id => $o ) if ( ! isset( $new[ $id ] ) ) $diff['removed'][ $id ] = $o;
    foreach ( $new as $id => $n ) {
        if ( ! isset( $old[ $id ] ) ) continue;
        $o = $old[ $id ];
        $ch = [];
        foreach ( [ 'name', 'addr', 'zip', 'ort' ] as $f ) {
            if ( ( $o[ $f ] ?? '' ) !== ( $n[ $f ] ?? '' ) ) $ch[ $f ] = [ $o[ $f ] ?? '', $n[ $f ] ?? '' ];
        }
        if ( $ch ) $diff['changed'][ $id ] = $ch;
        if ( ! empty( $n['last_day'] ) && ( $o['last_day'] ?? null ) !== $n['last_day'] ) $diff['closing'][ $id ] = $n;
        if ( ( $n['status'] ?? '' ) === 'in_progress' && ( $o['status'] ?? '' ) !== 'in_progress' ) $diff['opening'][ $id ] = $n;
        // Var dold ("öppnar snart") men syns nu i listorna – ska inte passera tyst.
        if ( ( $o['status'] ?? '' ) === 'in_progress' && ( $n['status'] ?? '' ) !== 'in_progress' ) $diff['activated'][ $id ] = $n;
    }
    return $diff;
}

/** Vilka ortssidor (sökvägar) en klinik ligger på enligt den fasta placeringen. */
function niptonline_provio_pages_for( $id ) {
    $pages = niptonline_clinic_set_pages();
    $out   = [];
    foreach ( niptonline_clinic_sets_static() as $key => $list ) {
        foreach ( $list as $c ) {
            if ( $c['id'] === $id && isset( $pages[ $key ] ) ) $out[ $pages[ $key ] ] = true;
        }
    }
    return array_keys( $out );
}

/**
 * Kontroll att kartfiltret (data-services-exclude=NIPT_MAP_EXCLUDE_SERVICE) fortfarande döljer rätt platser.
 * Kartan kan inte filtrera på id, så de spärrade klinikerna döljs via tjänsten de råkar vara ensamma om.
 * Returnerar varningstext, tom sträng om allt stämmer.
 */
function niptonline_provio_filter_check( array $raw ) {
    $svc     = NIPT_MAP_EXCLUDE_SERVICE;
    $blocked = niptonline_clinic_blocked_ids();
    $has     = function ( $l ) use ( $svc ) {
        foreach ( (array) ( $l['services'] ?? [] ) as $s ) {
            if ( is_array( $s ) && ( $s['sv'] ?? '' ) === $svc ) return true;
        }
        return false;
    };
    $leak = [];
    $side = [];
    $seen = [];
    foreach ( $raw as $l ) {
        if ( ! is_array( $l ) || empty( $l['id'] ) ) continue;
        $id = (string) $l['id'];
        if ( isset( $blocked[ $id ] ) ) {
            $seen[ $id ] = true;
            if ( ! $has( $l ) ) $leak[] = $blocked[ $id ];
        } elseif ( $has( $l ) ) {
            $side[] = trim( (string) ( $l['name'] ?? $id ) );
        }
    }
    $out = '';
    if ( $leak ) {
        $out .= "⚠ KARTAN VISAR SPÄRRAD KLINIK: " . implode( ', ', $leak ) . " har inte längre tjänsten \"$svc\", så kartfiltret döljer den inte. "
              . "Hör av dig till Claude för ett nytt sätt att dölja den.\n";
    }
    if ( $side ) {
        $out .= "⚠ KARTFILTRET DÖLJER FLER ÄN PLANERAT: \"$svc\" finns nu även på: " . implode( ', ', $side ) . ". Dessa är dolda i kartan men syns i listorna.\n";
    }
    return $out;
}

/** Textrapport (tom sträng om inget är värt att meddela). Anropas efter att cachen nollställts. */
function niptonline_provio_report( array $diff, array $old, array $new ) {
    $L = function ( $c ) { return $c['name'] . ' (' . trim( $c['addr'] . ', ' . $c['zip'] . ' ' . $c['ort'], ' ,' ) . ')'; };
    $sections = [];

    if ( $diff['removed'] ) {
        $t = "BORTTAGNA ur Provio-kartan (" . count( $diff['removed'] ) . ") – försvinner automatiskt från listorna:\n";
        foreach ( $diff['removed'] as $id => $c ) {
            $p = niptonline_provio_pages_for( $id );
            $t .= '  - ' . $L( $c ) . ( $p ? "\n      låg på: " . implode( ', ', $p ) . ' – kontrollera att den handskrivna texten på sidan inte nämner kliniken' : '' ) . "\n";
        }
        $sections[] = $t;
    }
    if ( $diff['added'] ) {
        $in_sets = [];
        foreach ( niptonline_clinics_sets() as $key => $list ) foreach ( $list as $c ) $in_sets[ $c['id'] ][] = $key;
        $pages = niptonline_clinic_set_pages();
        $t = "NYA kliniker i Provio-kartan (" . count( $diff['added'] ) . "):\n";
        foreach ( $diff['added'] as $id => $c ) {
            if ( ! empty( $in_sets[ $id ] ) ) {
                $pp = [];
                foreach ( $in_sets[ $id ] as $k ) if ( isset( $pages[ $k ] ) ) $pp[ $pages[ $k ] ] = true;
                $hidden = ( ( $c['status'] ?? '' ) === 'in_progress' ) ? " (dold i listorna tills den öppnar)" : '';
                $t .= '  - ' . $L( $c ) . "\n      placerades automatiskt på: " . implode( ', ', array_keys( $pp ) ) . $hidden . "\n";
                if ( $pp ) $t .= "      ⚠ ATGÄRD: sidans handskrivna text (rubrik, ingress, \"så går det till\", FAQ, metabeskrivning) nämner kanske bara de gamla klinikerna och antalet – läs igenom och uppdatera.\n";
            } elseif ( ( $c['status'] ?? '' ) === 'in_progress' ) {
                $t .= '  - ' . $L( $c ) . "\n      dold i listorna tills den öppnar" . ( ! empty( $c['active_from'] ) ? ' (' . $c['active_from'] . ')' : '' )
                    . " – du får ett nytt mejl när den blir synlig.\n";
            } else {
                $t .= '  - ' . $L( $c ) . "\n      ⚠ passar ingen ortssida – syns bara i kartan. Ska en sida/region utökas? Hör av dig till Claude.\n";
            }
        }
        $sections[] = $t;
    }
    if ( $diff['changed'] ) {
        $t = "ÄNDRADE uppgifter (" . count( $diff['changed'] ) . "):\n";
        $labels = [ 'name' => 'namn', 'addr' => 'adress', 'zip' => 'postnr', 'ort' => 'ort' ];
        foreach ( $diff['changed'] as $id => $ch ) {
            $bits = [];
            foreach ( $ch as $f => $v ) $bits[] = $labels[ $f ] . ": " . $v[0] . ' → ' . $v[1];
            $p = niptonline_provio_pages_for( $id );
            $t .= '  - ' . $new[ $id ]['name'] . ' – ' . implode( '; ', $bits ) . ( $p ? ' [' . implode( ', ', $p ) . ']' : '' ) . "\n";
        }
        $sections[] = $t;
    }
    if ( ! empty( $diff['activated'] ) ) {
        $pages = niptonline_clinic_set_pages();
        $in_sets = [];
        foreach ( niptonline_clinics_sets() as $key => $list ) foreach ( $list as $c ) $in_sets[ $c['id'] ][] = $key;
        $t = "NU SYNLIGA i listorna (var \"öppnar snart\" tidigare, ingen annan avisering kommer):\n";
        foreach ( $diff['activated'] as $id => $c ) {
            $pp = [];
            foreach ( ( $in_sets[ $id ] ?? [] ) as $k ) if ( isset( $pages[ $k ] ) ) $pp[ $pages[ $k ] ] = true;
            $t .= '  - ' . $L( $c ) . ( $pp ? "\n      visas nu på: " . implode( ', ', array_keys( $pp ) ) . "\n      ⚠ ATGÄRD: sidans handskrivna text kan nämna fel antal/kliniker – läs igenom och uppdatera." : "\n      ⚠ passar ingen ortssida – syns bara i kartan." ) . "\n";
        }
        $sections[] = $t;
    }
    if ( $diff['closing'] ) {
        $t = "SLUTDATUM satt (kliniken försvinner ur kartan dagen efter):\n";
        foreach ( $diff['closing'] as $id => $c ) $t .= '  - ' . $c['name'] . ' – sista dag ' . $c['last_day'] . "\n";
        $sections[] = $t;
    }
    if ( $diff['opening'] ) {
        $t = "ÖPPNAR SNART (visas inte i listorna förrän öppningsdagen):\n";
        foreach ( $diff['opening'] as $id => $c ) $t .= '  - ' . $c['name'] . ( $c['active_from'] ? ' – öppnar ' . $c['active_from'] : '' ) . "\n";
        $sections[] = $t;
    }

    // Ortssidor som blivit tomma.
    $empty = [];
    $pages = niptonline_clinic_set_pages();
    foreach ( niptonline_clinics_sets() as $key => $list ) {
        if ( ! $list && isset( $pages[ $key ] ) && count( niptonline_clinic_sets_static()[ $key ] ?? [] ) ) $empty[ $pages[ $key ] ] = true;
    }
    if ( $empty ) {
        $sections[] = "⚠ ORTSSIDOR UTAN KLINIKER just nu: " . implode( ', ', array_keys( $empty ) ) . "\n  Sidorna visar tomma listor tills Provio lagt till kliniker igen – texten bör ses över.\n";
    }

    if ( ! $sections ) return '';
    return "Provio-kartan har ändrats sedan förra nattens synk. Listorna och räknarna på niptonline.se har redan uppdaterats av sig själva.\n\n"
         . implode( "\n", $sections )
         . "\nTotalt nu: " . count( $new ) . " platser i " . niptonline_ort_total() . " orter. Sidcachen är tömd.\n";
}

function niptonline_provio_mail( $subject, $body ) {
    if ( defined( 'NIPT_PROVIO_NOMAIL' ) && NIPT_PROVIO_NOMAIL ) return false;
    $to = get_option( 'admin_email' );
    if ( ! $to ) return false;
    return wp_mail( $to, '[niptonline.se] ' . $subject, $body, [ 'Content-Type: text/plain; charset=UTF-8' ] );
}

/**
 * Rapportmejl som inte gick att skicka sparas och försöks igen vid nästa lyckade synk
 * (annars försvinner larmet för alltid – tidigare räckte en enda SMTP-timeout).
 */
function niptonline_provio_pending_name() { return niptonline_provio_option_name() . '_pending_reports'; }

function niptonline_provio_queue_report( $subject, $body ) {
    $q = get_option( niptonline_provio_pending_name(), [] );
    if ( ! is_array( $q ) ) $q = [];
    $q[] = [ 'subject' => $subject, 'body' => $body, 'at' => time() ];
    update_option( niptonline_provio_pending_name(), array_slice( $q, -10 ), false );
}

/** Försöker skicka köade rapporter. Returnerar antal som skickades. */
function niptonline_provio_flush_pending() {
    $q = get_option( niptonline_provio_pending_name(), [] );
    if ( ! is_array( $q ) || ! $q ) return 0;
    $left = [];
    $sent = 0;
    foreach ( $q as $m ) {
        $when = wp_date( 'Y-m-d H:i', (int) ( $m['at'] ?? time() ) );
        $ok = niptonline_provio_mail( $m['subject'] . ' (skickas om)',
            "OBS: det här mejlet skapades $when men kunde inte skickas då – det skickas nu om.\n\n" . $m['body'] );
        if ( $ok ) $sent++; else $left[] = $m;
    }
    if ( $left ) update_option( niptonline_provio_pending_name(), $left, false );
    else delete_option( niptonline_provio_pending_name() );
    return $sent;
}

/* ============================================================
   SYNK
   ============================================================ */

function niptonline_provio_status() {
    $s = get_option( niptonline_provio_option_name() . '_status', [] );
    return is_array( $s ) ? $s : [];
}

/** @return array{ok:bool, ...} */
function niptonline_provio_sync( $args = [] ) {
    $dry = ! empty( $args['dry'] );
    if ( get_transient( 'niptonline_provio_lock' ) ) return [ 'ok' => false, 'error' => 'En synk pågår redan.' ];
    set_transient( 'niptonline_provio_lock', 1, 5 * MINUTE_IN_SECONDS );

    $optname = niptonline_provio_option_name();
    try {
        $prev    = get_option( $optname, [] );
        $old_map = ( is_array( $prev ) && ! empty( $prev['map'] ) && is_array( $prev['map'] ) ) ? $prev['map'] : [];
        $status  = niptonline_provio_status();

        $raw = niptonline_provio_fetch();
        $new = [];
        if ( ! is_wp_error( $raw ) ) {
            foreach ( $raw as $l ) {
                $r = niptonline_provio_normalise( $l );
                if ( $r ) $new[ $r['id'] ] = $r;
            }
            if ( count( $new ) < 20 ) {
                $raw = new WP_Error( 'too_few', 'Provio gav bara ' . count( $new ) . ' platser.' );
            } elseif ( $old_map && count( $new ) < 0.6 * count( $old_map ) ) {
                $raw = new WP_Error( 'big_drop', 'Provio gav ' . count( $new ) . ' platser, förra gången ' . count( $old_map ) . ' – gamla datan behålls.' );
            }
        }

        if ( is_wp_error( $raw ) ) {
            $fails = (int) ( $status['fails'] ?? 0 ) + 1;
            if ( ! $dry ) {
                update_option( $optname . '_status', array_merge( $status, [ 'fails' => $fails, 'last_error' => $raw->get_error_message(), 'last_try' => time() ] ), false );
                if ( $fails === 3 || $fails === 10 ) {
                    $since = ! empty( $prev['synced'] ) ? wp_date( 'Y-m-d H:i', (int) $prev['synced'] ) : 'aldrig';
                    niptonline_provio_mail( 'Provio-synken har misslyckats ' . $fails . ' nätter i rad',
                        "Synken av provtagningsställen från Provio har inte lyckats på $fails nätter i rad.\n\nSenaste felet: " . $raw->get_error_message()
                        . "\n\nSidorna visar senast hämtade data (från $since). Ingenting är trasigt för besökarna, men uppgifterna blir inaktuella.\n" );
                }
            }
            return [ 'ok' => false, 'error' => $raw->get_error_message(), 'fails' => $fails ];
        }

        $hash    = md5( wp_json_encode( $new ) );
        $changed = ! $old_map || ( $prev['hash'] ?? '' ) !== $hash;

        if ( $dry ) {
            return [ 'ok' => true, 'dry' => true, 'count' => count( $new ), 'changed' => $changed, 'diff' => niptonline_provio_diff( $old_map, $new ) ];
        }

        update_option( $optname, [ 'synced' => time(), 'hash' => $hash, 'count' => count( $new ), 'map' => $new ], false );
        $fwarn = niptonline_provio_filter_check( $raw );
        update_option( $optname . '_status', [ 'fails' => 0, 'last_ok' => time(), 'last_error' => '', 'last_try' => time(), 'filter_warn' => $fwarn ], false );
        if ( $fwarn !== '' && $fwarn !== ( $status['filter_warn'] ?? '' ) ) {   // mejla bara när varningen är ny/ändrad
            niptonline_provio_mail( 'Kartfiltret behöver ses över', "Provio-datan har ändrats så att kartfiltret inte längre stämmer:\n\n" . $fwarn );
        }
        niptonline_clinics_cache_reset();

        $diff   = niptonline_provio_diff( $old_map, $new );
        $mailed = false;
        if ( $changed ) {
            if ( ! ( defined( 'NIPT_PROVIO_NOFLUSH' ) && NIPT_PROVIO_NOFLUSH ) ) {
                if ( function_exists( 'w3tc_flush_all' ) ) w3tc_flush_all();
                elseif ( function_exists( 'w3tc_pgcache_flush' ) ) w3tc_pgcache_flush();
            }
            if ( $old_map ) {   // första körningen rapporterar inget
                $body = niptonline_provio_report( $diff, $old_map, $new );
                if ( $body !== '' ) {
                    $n       = count( $diff['added'] ) + count( $diff['removed'] ) + count( $diff['changed'] ) + count( $diff['activated'] );
                    $subject = 'Provio-kartan har ändrats' . ( $n ? " ($n kliniker)" : '' );
                    $mailed  = niptonline_provio_mail( $subject, $body );
                    if ( ! $mailed && ! ( defined( 'NIPT_PROVIO_NOMAIL' ) && NIPT_PROVIO_NOMAIL ) ) niptonline_provio_queue_report( $subject, $body );
                }
            }
        }
        // Tidigare misslyckade rapporter försöks igen (även nätter utan ändring).
        if ( ! ( defined( 'NIPT_PROVIO_NOMAIL' ) && NIPT_PROVIO_NOMAIL ) ) niptonline_provio_flush_pending();
        return [ 'ok' => true, 'count' => count( $new ), 'changed' => $changed, 'first' => ! $old_map, 'mailed' => $mailed,
                 'added' => count( $diff['added'] ), 'removed' => count( $diff['removed'] ), 'modified' => count( $diff['changed'] ) ];
    } finally {
        delete_transient( 'niptonline_provio_lock' );
    }
}

/* ============================================================
   CRON
   ============================================================ */

add_action( 'niptonline_provio_sync_event', function () { niptonline_provio_sync(); } );

add_action( 'init', function () {
    if ( defined( 'NIPT_PROVIO_OPTION' ) ) return;   // tester
    if ( ! wp_next_scheduled( 'niptonline_provio_sync_event' ) ) {
        $t = new DateTime( 'tomorrow 03:30', wp_timezone() );
        wp_schedule_event( $t->getTimestamp(), 'daily', 'niptonline_provio_sync_event' );
    }
    // Ingen data alls än (första gången): hämta strax efter första sidladdningen.
    if ( ! get_option( niptonline_provio_option_name(), false ) && ! wp_next_scheduled( 'niptonline_provio_sync_first' ) ) {
        wp_schedule_single_event( time() + 60, 'niptonline_provio_sync_first' );
    }
} );
add_action( 'niptonline_provio_sync_first', function () { niptonline_provio_sync(); } );
