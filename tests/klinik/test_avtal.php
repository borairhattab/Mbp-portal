<?php
/* PHP-tester för avtal med kliniker (texten, platshållare, fingeravtryck, signaturkopia), utan WordPress/databas:
 *   php tests/klinik/test_avtal.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP), se tools/run-php-tests.sh. */
define( 'ABSPATH', '/fake/wp/' ); define( 'MINUTE_IN_SECONDS', 60 );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
function add_action( ...$a ) {} function add_filter( ...$a ) {}
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_salt( $x = '' ) { return 'testsalt'; }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
$n = 0; $fel = 0;
function t( string $name, $got, $want ): void {
    global $n, $fel; $n++;
    if ( $got !== $want ) { $fel++; echo "FEL $name\n  fick   " . json_encode( $got ) . "\n  väntade " . json_encode( $want ) . "\n"; }
}
require $plugin_dir . '/includes/clinic-agreements.php';

// Rensning
t( 'clean: radbrytningar', mbp_agr_clean_text( "a\r\nb\r\n\r\n\r\n\r\nc  \n" ), "a\nb\n\nc" );
t( 'clean: taggar bort', mbp_agr_clean_text( 'Hej <script>x</script> du' ), 'Hej x du' );

// Platshållare: korta och långa hakparenteser hittas, vanlig text inte
t( 'platshållare: kort', mbp_agr_placeholders( 'Pris [belopp] kr' ), [ '[belopp]' ] );
t( 'platshållare: lång', count( mbp_agr_placeholders( '[' . str_repeat( 'x', 300 ) . ']' ) ), 1 );
t( 'platshållare: inga', mbp_agr_placeholders( 'Pris 500 kr per provtagning (exkl. moms).' ), [] );
t( 'platshållare: dubbletter slås ihop', mbp_agr_placeholders( '[a] och [a] och [b]' ), [ '[a]', '[b]' ] );

// Utkastet innehåller platshållare (kan inte skickas orört) och de kända klamrarna
$draft = mbp_agr_draft_body();
t( 'utkast: inga hakparentes-platshållare kvar', mbp_agr_placeholders( $draft ), [] );
t( 'utkast: ryms i maxlängden', strlen( $draft ) < MBP_AGR_MAX_BODY, true );
foreach ( [ '# Bilaga A. Ersättning', '# Bilaga B. Personuppgiftsbiträdesavtal', '500 kronor', '300 kronor', '250 kronor', '150 kronor', '50 procent', 'artikel 28', 'inom 24 timmar' ] as $k ) t( "utkast: innehåller $k", strpos( $draft, $k ) !== false, true );
t( 'utkast: Galenius är vårdgivare (upplägg A)', strpos( $draft, 'Galenius är vårdgivare för verksamheten' ) !== false, true );
t( 'utkast: inget krav på klinikens egen IVO-registrering', strpos( $draft, 'registrerad vårdgivare hos IVO' ), false );
t( 'utkast: ingen journalklausul för biträdet', strpos( $draft, 'själv personuppgiftsansvarig för den dokumentationen' ), false );
t( 'utkast: Boka Direkt-undantaget finns', strpos( $draft, 'Boka Direkt' ) !== false && strpos( $draft, 'Inga patientuppgifter lagras hos Kliniken' ), false );
t( 'utkast: försäkringen omfattar inte längre provtagning hos kliniken', strpos( $draft, 'inklusive provtagningen hos Kliniken' ), false );
t( 'utkast: klinikens ansvars- och patientförsäkring', strpos( $draft, 'Kliniken ska ha ansvarsförsäkring och patientförsäkring som omfattar uppdraget' ) !== false, true );
t( 'utkast: förlorad legitimation är allvarligt avtalsbrott', strpos( $draft, 'förlorar sin legitimation' ) !== false, true );
t( 'utkast: förhandling före tvist', strpos( $draft, 'försöka hitta en överenskommelse' ) !== false, true );
t( 'utkast: Galenius signerar när avtalet skickas till kliniken', strpos( $draft, 'Galenius signerar när avtalet skickas till Kliniken.' ) !== false && strpos( $draft, 'från personalportalen' ), false );
t( 'utkast: inget fast belopp 250 kr per besök och inget om ångrad provtagning', strpos( $draft, 'besök: 250 kronor per besök' ) === false && strpos( $draft, 'ångrats' ) === false, true );
t( 'utkast: Bilaga B definierar Personuppgifterna och undantar bokningsuppgifter', strpos( $draft, 'kallas nedan "Personuppgifterna"' ) !== false && strpos( $draft, 'ingår inte i Personuppgifterna' ) !== false && strpos( $draft, 'är inte underbiträde' ) !== false, true );
t( 'utkast: bokning av patienten eller av Galenius, i både punkt 8 och Bilaga B', substr_count( $draft, 'oavsett om det är patienten eller' ), 2 );
t( 'utkast: tjänstenamnet nämns i båda', substr_count( $draft, 'Provtagning - NIPT' ), 2 );
t( 'utkast: bokningen är en känslig uppgift, i båda', substr_count( $draft, 'bokningen en känslig uppgift' ), 2 );
t( 'utkast: Galenius org.nr', strpos( $draft, '559522-9054' ) !== false, true );
foreach ( [ '{{klinik_bolag}}', '{{klinik_orgnr}}', '{{klinik_adress}}', '{{signerare}}' ] as $k ) t( "utkast: $k finns", strpos( $draft, $k ) !== false, true );

// Ifyllnad av motpartens uppgifter
$v = [ 'name' => 'Klinik AB', 'org' => '559270-4380', 'address' => 'Gatan 1, 45230 Strömstad', 'signer' => 'Anna Svensson, Sjuksköterska' ];
$filled = mbp_agr_fill( $draft, $v );
t( 'fill: inga klamrar kvar', strpos( $filled, '{{' ), false );
t( 'fill: bolaget in', strpos( $filled, 'Klinik AB, org.nr 559270-4380' ) !== false, true );
t( 'fill: ifyllt avtal har inga platshållare (kan skickas)', mbp_agr_placeholders( $filled ), [] );
t( 'fill: bolaget även i Bilaga B', substr_count( $filled, 'Klinik AB, org.nr 559270-4380' ), 2 );
t( 'fill: okänd klammer lämnas', strpos( mbp_agr_fill( 'x {{okänd}}', $v ), '{{okänd}}' ) !== false, true );

// HTML: allt escapas, rubriker och punkter görs om
$h = mbp_agr_body_html( "# Titel\n\nStycke <b>1</b>\nrad 2\n\n- ett\n- två\n\n## Under\nText" );
t( 'html: h2', strpos( $h, '<h2' ) !== false && strpos( $h, 'Titel</h2>' ) !== false, true );
t( 'html: h3', strpos( $h, 'Under</h3>' ) !== false, true );
t( 'html: lista', substr_count( $h, '<li>' ), 2 );
t( 'html: escapar taggar', strpos( $h, '<b>' ), false );
t( 'html: escapad text finns', strpos( $h, '&lt;b&gt;1&lt;/b&gt;' ) !== false, true );
t( 'html: radbrytning i stycke', strpos( $h, 'rad 2' ) !== false && strpos( $h, '<br>' ) !== false, true );

// Fingeravtryck
t( 'hash: samma text samma värde', mbp_agr_hash( 'T', 'B' ), mbp_agr_hash( 'T', 'B' ) );
t( 'hash: ändrad text ändrar värdet', mbp_agr_hash( 'T', 'B' ) !== mbp_agr_hash( 'T', 'B ' ), true );
t( 'hash: titeln ingår', mbp_agr_hash( 'T', 'B' ) !== mbp_agr_hash( 'T2', 'B' ), true );
t( 'hash: 64 tecken', strlen( mbp_agr_hash( 'T', 'B' ) ), 64 );

// SMS-kodens hash är bunden till avtal och användare
$c = mbp_agr_code_hash( '123456', 7, 3 );
t( 'kod: samma ger samma', $c, mbp_agr_code_hash( '123456', 7, 3 ) );
t( 'kod: annat avtal', $c !== mbp_agr_code_hash( '123456', 8, 3 ), true );
t( 'kod: annan användare', $c !== mbp_agr_code_hash( '123456', 7, 4 ), true );
t( 'kod: fel kod', $c !== mbp_agr_code_hash( '654321', 7, 3 ), true );

// Signerad kopia: båda parternas signaturer, rätt bolagsnamn, fingeravtryck
$a = [ 'id' => 12, 'title' => 'Samarbetsavtal', 'body' => "# X\n\nText", 'body_hash' => str_repeat( 'a', 64 ), 'sent_by_name' => 'Ägare Ägarsson', 'sent_at' => '2026-12-23 10:00:00', 'sent_ip' => '1.2.3.4',
       'signer_name' => 'Anna Svensson, Sjuksköterska', 'signed_at' => '2026-12-23 11:00:00', 'signed_mobile_masked' => '+46•••••12', 'signed_ip' => '5.6.7.8', 'counterparty_name' => 'Klinik AB' ];
$m = mbp_agr_signed_mail_html( $a, 'Salong Fel Namn' );
t( 'mejl: motpartens bolag, inte klinikens visningsnamn', strpos( $m, 'Klinik AB' ) !== false && strpos( $m, 'Salong Fel Namn' ) === false, true );
t( 'mejl: Galenius signatur', strpos( $m, 'Ägare Ägarsson' ) !== false && strpos( $m, 'Galenius Health AB' ) !== false, true );
t( 'mejl: klinikens signerare och SMS-kod', strpos( $m, 'Anna Svensson, Sjuksköterska' ) !== false && strpos( $m, 'SMS-kod' ) !== false, true );
t( 'mejl: fingeravtryck och id', strpos( $m, str_repeat( 'a', 64 ) ) !== false && strpos( $m, 'Avtals-ID: 12' ) !== false, true );

// Mejl: text om bifogad PDF bara när PDF finns
$m2 = mbp_agr_signed_mail_html( $a, 'Klinik', true );
t( 'mejl: nämner bifogad PDF', strpos( $m2, 'bifogade PDF' ) !== false && strpos( $m, 'bifogade PDF' ) === false, true );

// PDF-kopian
t( 'pdf: filnamn', mbp_agr_pdf_filename( $a ), 'Samarbetsavtal-12-signerat.pdf' );
t( 'pdf: kodning åäöÅÄÖøØ–', bin2hex( MBP_Agr_Pdf::enc( 'åäöÅÄÖøØ–' ) ), 'e5e4f6c5c4d6f8d896' );
t( 'pdf: okänt tecken blir ?', MBP_Agr_Pdf::enc( "日" ), '?' );
t( 'pdf: bredd av tom sträng', MBP_Agr_Pdf::width( '', false, 10.0 ), 0.0 );
t( 'pdf: bredd 10 pt mellanslag', round( MBP_Agr_Pdf::width( ' ', false, 10.0 ), 2 ), 2.78 );
t( 'pdf: fetstil bredare än normal', MBP_Agr_Pdf::width( 'Avtal', true, 10.0 ) > MBP_Agr_Pdf::width( 'Avtal', false, 10.0 ), true );
t( 'pdf: breddtabellerna har 95 tecken', [ MBP_Agr_Pdf::cw( 126, false ), MBP_Agr_Pdf::cw( 126, true ) ], [ 584, 584 ] );
$wr = MBP_Agr_Pdf::wrap( 'Detta är en ganska lång mening som måste brytas i flera rader för att få plats på sidan.', false, 10.5, 150.0 );
$okw = true; foreach ( $wr as $l ) if ( MBP_Agr_Pdf::width( $l, false, 10.5 ) > 150.0 ) $okw = false;
t( 'pdf: radbrytning ryms i bredden', $okw && count( $wr ) > 2, true );
$wr2 = MBP_Agr_Pdf::wrap( str_repeat( 'x', 200 ), false, 10.5, 150.0 );
$okw2 = true; foreach ( $wr2 as $l ) if ( MBP_Agr_Pdf::width( $l, false, 10.5 ) > 150.0 ) $okw2 = false;
t( 'pdf: för långt ord bryts mitt i', $okw2 && count( $wr2 ) > 1, true );

$a['body'] = mbp_agr_fill( mbp_agr_draft_body(), [ 'name' => 'Klinik AB', 'org' => '559270-4380', 'address' => 'Gatan 1, 45230 Strömstad', 'signer' => 'Anna Svensson' ] );
$a['body'] .= "\n\nText med (parenteser) och \\ snedstreck.";
$pdf = mbp_agr_pdf( $a, 'Klinik' );
t( 'pdf: börjar med %PDF-1.4', substr( $pdf, 0, 8 ), "%PDF-1.4" );
t( 'pdf: slutar med %%EOF', substr( $pdf, -6 ), "%%EOF\n" );
preg_match( '/startxref\n(\d+)\n%%EOF/', $pdf, $mm );
t( 'pdf: startxref pekar på xref', isset( $mm[1] ) && substr( $pdf, (int) $mm[1], 4 ) === 'xref', true );
preg_match( '/xref\n0 (\d+)\n/', $pdf, $mx );
$cnt = (int) ( $mx[1] ?? 0 );
$okoff = $cnt > 5;
preg_match_all( '/(\d{10}) 00000 n \n/', $pdf, $offs );
t( 'pdf: xref har rätt antal poster', count( $offs[1] ), $cnt - 1 );
foreach ( $offs[1] as $i => $off ) if ( strpos( substr( $pdf, (int) $off, 14 ), ( $i + 1 ) . ' 0 obj' ) !== 0 ) $okoff = false;
t( 'pdf: alla xref-offsets pekar på rätt objekt', $okoff, true );
preg_match( '/\/Count (\d+)/', $pdf, $mc );
t( 'pdf: flera sidor (avtal + två bilagor + signaturer)', (int) ( $mc[1] ?? 0 ) >= 5, true );
t( 'pdf: antal sidobjekt = /Count', substr_count( $pdf, '/Type /Page ' ), (int) $mc[1] );
t( 'pdf: sidnumrering', strpos( $pdf, 'Sida 1 av ' . $mc[1] ) !== false, true );
t( 'pdf: parenteser och snedstreck escapas', strpos( $pdf, '\\(parenteser\\)' ) !== false && strpos( $pdf, '\\\\ snedstreck' ) !== false, true );
t( 'pdf: innehåller fingeravtryck och signerare', strpos( $pdf, str_repeat( 'a', 64 ) ) !== false && strpos( $pdf, 'Anna Svensson, Sjuk' ) !== false, true );
t( 'pdf: Length stämmer för varje ström', (function () use ( $pdf ) {
    preg_match_all( '/<< \/Length (\d+) >>\nstream\n/', $pdf, $ls, PREG_OFFSET_CAPTURE );
    foreach ( $ls[1] as $i => $l ) {
        $start = $ls[0][ $i ][1] + strlen( $ls[0][ $i ][0] );
        if ( substr( $pdf, $start + (int) $l[0], 9 ) !== 'endstream' ) return false;
    }
    return count( $ls[1] ) > 0;
})(), true );

// Alla REST-rutters funktioner finns i filen (annars ger WordPress 500 på just de rutterna)
$restsrc = file_get_contents( $plugin_dir . '/includes/rest/clinic-agreements.php' );
preg_match_all( "/\\\$r\\(\\s*'[^']+',\\s*'[A-Z]+',\\s*'(mbp_agr_[a-z_]+)'/", $restsrc, $cbs );
t( 'rutter: hittade alla åtta anropsfunktioner', count( $cbs[1] ), 8 );
foreach ( $cbs[1] as $cb ) t( "rutter: funktionen $cb finns", preg_match( '/^function ' . $cb . '\\(/m', $restsrc ), 1 );
foreach ( [ 'mbp_agr_notify_sms', 'mbp_agr_notify_mail', 'mbp_agr_link', 'mbp_agr_signable' ] as $fn ) t( "rutter: hjälpfunktionen $fn finns", preg_match( '/^function ' . $fn . '\\(/m', $restsrc ), 1 );

// Bcc till ägaren
t( 'bcc: standardadress', mbp_agr_bcc_address(), 'borair@hotmail.com' );
$GLOBALS['opt']['mbp_agr_bcc'] = ''; t( 'bcc: tom option stänger av', mbp_agr_bcc_address(), '' );
$GLOBALS['opt']['mbp_agr_bcc'] = 'inte-en-adress'; t( 'bcc: ogiltig adress ignoreras', mbp_agr_bcc_address(), '' );
$GLOBALS['opt']['mbp_agr_bcc'] = ' annan@example.se '; t( 'bcc: annan adress trimmas', mbp_agr_bcc_address(), 'annan@example.se' );
unset( $GLOBALS['opt']['mbp_agr_bcc'] );

echo "\n$n kontroller, $fel fel\n";
exit( $fel ? 1 : 0 );
