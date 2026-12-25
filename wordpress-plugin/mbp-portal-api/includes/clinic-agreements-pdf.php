<?php
/**
 * PDF-kopia av ett signerat avtal (bifogas mejlet när båda parter har signerat).
 *
 * Egen liten PDF-skrivare utan externa bibliotek (servern har inget): enbart text i standardtypsnitten Helvetica och
 * Helvetica-Bold (WinAnsi, täcker svenska och norska tecken), A4, radbrytning, numrerade sidor, nya bilagor på ny sida
 * och en signaturruta sist. Texten kommer från avtalets frusna kopia (body), så PDF:en är alltid identisk med det som signerades.
 * Samma enkla format som resten av avtalsfunktionen: "# Rubrik", "## Underrubrik", "- punkt", tomma rader mellan stycken.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'MBP_Agr_Pdf' ) ) {

class MBP_Agr_Pdf {
    const W = 595.28; const H = 841.89;
    const ML = 56.0; const MR = 56.0; const MT = 58.0; const MB = 66.0;
    const BODY = 10.5; const LEAD = 15.0;

    private $pages = [];
    private $buf = '';
    private $y = 0.0;
    private $footer = '';
    private $title = '';

    public function __construct( string $title, string $footer ) {
        $this->title  = $title;
        $this->footer = $footer;
        $this->y = self::H - self::MT;
    }

    /* ---------- Teckenkodning och bredder ---------- */

    /** UTF-8 -> Windows-1252 (ett tecken = en byte). Tecken som saknas blir '?'. */
    public static function enc( string $s ): string {
        $s = str_replace( [ "\r\n", "\r", "\t", "\xC2\xAD" ], [ "\n", "\n", ' ', '' ], $s );
        if ( function_exists( 'mb_convert_encoding' ) ) {
            $r = @mb_convert_encoding( $s, 'Windows-1252', 'UTF-8' );
            if ( is_string( $r ) ) return $r;
        }
        $r = @iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s );
        return is_string( $r ) ? $r : preg_replace( '/[^\x20-\x7E\n]/', '?', $s );
    }

    private static function asciiWidths( bool $bold ): array {
        static $reg = null, $bol = null;
        if ( $reg === null ) {
            $reg = [ 278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278, 556,556,556,556,556,556,556,556,556,556, 278,278,584,584,584,556,
                     1015, 667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,
                     278,278,278,469,556,333, 556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,
                     334,260,334,584 ];
            $bol = [ 278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278, 556,556,556,556,556,556,556,556,556,556, 333,333,584,584,584,611,
                     975, 722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,
                     333,278,333,584,556,333, 556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,
                     389,280,389,584 ];
        }
        return $bold ? $bol : $reg;
    }

    /** Teckenbredd (tusendelar av fontstorleken) för kod 0-255 i Windows-1252. */
    public static function cw( int $c, bool $bold ): int {
        if ( $c >= 32 && $c <= 126 ) return self::asciiWidths( $bold )[ $c - 32 ];
        if ( $c === 0xA0 ) return 278;
        if ( $c === 0x95 ) return 350;
        if ( $c === 0x96 ) return 556;
        if ( $c === 0x97 ) return 1000;
        if ( $c === 0x85 ) return 1000;
        if ( $c === 0x91 || $c === 0x92 ) return $bold ? 278 : 222;
        if ( $c === 0x93 || $c === 0x94 ) return $bold ? 500 : 333;
        if ( $c === 0x80 ) return 556;
        if ( $c === 0xB0 ) return 400;
        if ( $c === 0xB1 || $c === 0xD7 || $c === 0xF7 ) return 584;
        if ( $c === 0xA9 ) return 737;
        if ( $c === 0xAB || $c === 0xBB ) return 556;
        // Accentbokstäver har samma bredd som grundbokstaven
        if ( $c === 0xC6 ) return $bold ? 1000 : 1000;
        if ( $c === 0xE6 ) return 889;
        if ( $c === 0xD8 ) return 778;
        if ( $c === 0xF8 ) return 611;
        if ( $c === 0xDF ) return 611;
        $base = null;
        if ( $c >= 0xC0 && $c <= 0xC5 ) $base = 65;      // A
        elseif ( $c === 0xC7 ) $base = 67;               // C
        elseif ( $c >= 0xC8 && $c <= 0xCB ) $base = 69;  // E
        elseif ( $c >= 0xCC && $c <= 0xCF ) $base = 73;  // I
        elseif ( $c === 0xD1 ) $base = 78;               // N
        elseif ( $c >= 0xD2 && $c <= 0xD6 ) $base = 79;  // O
        elseif ( $c >= 0xD9 && $c <= 0xDC ) $base = 85;  // U
        elseif ( $c === 0xDD ) $base = 89;               // Y
        elseif ( $c >= 0xE0 && $c <= 0xE5 ) $base = 97;  // a
        elseif ( $c === 0xE7 ) $base = 99;               // c
        elseif ( $c >= 0xE8 && $c <= 0xEB ) $base = 101; // e
        elseif ( $c >= 0xEC && $c <= 0xEF ) $base = 105; // i
        elseif ( $c === 0xF1 ) $base = 110;              // n
        elseif ( $c >= 0xF2 && $c <= 0xF6 ) $base = 111; // o
        elseif ( $c >= 0xF9 && $c <= 0xFC ) $base = 117; // u
        elseif ( $c === 0xFD || $c === 0xFF ) $base = 121; // y
        if ( $base !== null ) return self::asciiWidths( $bold )[ $base - 32 ];
        return 556;
    }

    /** Textbredd i punkter för en redan kodad (Windows-1252) sträng. */
    public static function width( string $s, bool $bold, float $size ): float {
        $w = 0;
        $n = strlen( $s );
        for ( $i = 0; $i < $n; $i++ ) $w += self::cw( ord( $s[ $i ] ), $bold );
        return $w * $size / 1000.0;
    }

    /** Bryter en kodad rad i delar som ryms inom $maxw punkter. Ord som är för långa bryts mitt i. */
    public static function wrap( string $s, bool $bold, float $size, float $maxw ): array {
        $maxw *= 0.985; // liten marginal eftersom bredderna är standardvärden
        $lines = [];
        $line  = '';
        foreach ( explode( ' ', $s ) as $word ) {
            $cand = $line === '' ? $word : $line . ' ' . $word;
            if ( self::width( $cand, $bold, $size ) <= $maxw ) { $line = $cand; continue; }
            if ( $line !== '' ) { $lines[] = $line; $line = ''; }
            if ( self::width( $word, $bold, $size ) <= $maxw ) { $line = $word; continue; }
            // Ordet ryms inte ens ensamt: bryt tecken för tecken
            $part = '';
            $n = strlen( $word );
            for ( $i = 0; $i < $n; $i++ ) {
                if ( $part !== '' && self::width( $part . $word[ $i ], $bold, $size ) > $maxw ) { $lines[] = $part; $part = ''; }
                $part .= $word[ $i ];
            }
            $line = $part;
        }
        $lines[] = $line;
        return $lines;
    }

    private static function esc( string $s ): string {
        return str_replace( [ '\\', '(', ')' ], [ '\\\\', '\\(', '\\)' ], $s );
    }

    private static function num( float $v ): string {
        return number_format( $v, 2, '.', '' );
    }

    /* ---------- Sidor ---------- */

    private function newPage(): void {
        $this->pages[] = $this->buf;
        $this->buf = '';
        $this->y = self::H - self::MT;
    }

    private function ensure( float $h ): void {
        if ( $this->y - $h < self::MB ) $this->newPage();
    }

    private function put( string $enc, bool $bold, float $size, float $x ): void {
        if ( $enc === '' ) return;
        $this->buf .= 'BT /' . ( $bold ? 'F2' : 'F1' ) . ' ' . self::num( $size ) . ' Tf ' . self::num( $x ) . ' ' . self::num( $this->y ) . ' Td (' . self::esc( $enc ) . ") Tj ET\n";
    }

    public function space( float $h ): void {
        $this->y -= $h;
    }

    /** Ny sida om något redan står på den här (för bilagor). */
    public function pageBreakIfUsed(): void {
        if ( $this->buf !== '' ) $this->newPage();
    }

    /** Text i flera rader (varje källrad bryts för sig). */
    public function para( string $text, bool $bold = false, float $size = self::BODY, float $lead = self::LEAD, float $indent = 0.0, float $after = 6.0 ): void {
        $maxw = self::W - self::ML - self::MR - $indent;
        foreach ( explode( "\n", self::enc( $text ) ) as $src ) {
            foreach ( self::wrap( $src, $bold, $size, $maxw ) as $ln ) {
                $this->ensure( $lead );
                $this->y -= $lead;
                $this->put( $ln, $bold, $size, self::ML + $indent );
            }
        }
        $this->y -= $after;
    }

    public function bullet( string $text, float $size = self::BODY, float $lead = self::LEAD ): void {
        $indent = 16.0;
        $maxw = self::W - self::ML - self::MR - $indent;
        $first = true;
        foreach ( self::wrap( self::enc( $text ), false, $size, $maxw ) as $ln ) {
            $this->ensure( $lead );
            $this->y -= $lead;
            if ( $first ) { $this->put( "\x95", false, $size, self::ML + 4 ); $first = false; }
            $this->put( $ln, false, $size, self::ML + $indent );
        }
        $this->y -= 2.0;
    }

    public function h1( string $text ): void {
        $this->pageBreakIfUsed();
        $this->para( $text, true, 18.0, 24.0, 0.0, 10.0 );
    }

    public function h2( string $text ): void {
        $this->ensure( 70.0 );
        $this->y -= 8.0;
        $this->para( $text, true, 12.5, 17.0, 0.0, 4.0 );
    }

    public function rule(): void {
        $this->ensure( 12.0 );
        $this->y -= 6.0;
        $this->buf .= '0.8 w 0.78 0.84 0.86 RG ' . self::num( self::ML ) . ' ' . self::num( $this->y ) . ' m ' . self::num( self::W - self::MR ) . ' ' . self::num( $this->y ) . " l S\n";
        $this->y -= 8.0;
    }

    /** Rad med etikett till vänster och värde till höger (värdet bryts vid behov). */
    public function kv( string $k, string $v, float $size = 10.0, float $lead = 14.0, float $kw = 120.0 ): void {
        $maxw = self::W - self::ML - self::MR - $kw;
        $lines = self::wrap( self::enc( $v ), false, $size, $maxw );
        $this->ensure( $lead * count( $lines ) );
        $first = true;
        foreach ( $lines as $ln ) {
            $this->y -= $lead;
            if ( $first ) { $this->put( self::enc( $k ), true, $size, self::ML ); $first = false; }
            $this->put( $ln, false, $size, self::ML + $kw );
        }
    }

    /** Ritar avtalstexten i det enkla formatet. */
    public function body( string $text ): void {
        $para = [];
        $flush = function () use ( &$para ) {
            if ( $para ) $this->para( implode( "\n", $para ) );
            $para = [];
        };
        $inList = false;
        foreach ( explode( "\n", str_replace( "\r", '', $text ) ) as $line ) {
            if ( preg_match( '/^-\s+(.*)$/u', $line, $m ) ) { $flush(); $this->bullet( $m[1] ); $inList = true; continue; }
            if ( $inList ) { $this->space( 6.0 ); $inList = false; }
            if ( preg_match( '/^##\s+(.*)$/u', $line, $m ) ) { $flush(); $this->h2( $m[1] ); continue; }
            if ( preg_match( '/^#\s+(.*)$/u', $line, $m ) ) { $flush(); $this->h1( $m[1] ); continue; }
            if ( trim( $line ) === '' ) { $flush(); continue; }
            $para[] = $line;
        }
        $flush();
    }

    /* ---------- Filen ---------- */

    public function output( string $author, string $created ): string {
        $this->pages[] = $this->buf;
        $this->buf = '';
        $pages = $this->pages;
        $n = count( $pages );
        $foot = self::enc( $this->footer );
        foreach ( $pages as $i => $c ) {
            $label = self::enc( 'Sida ' . ( $i + 1 ) . ' av ' . $n );
            $c .= "0.8 w 0.78 0.84 0.86 RG " . self::num( self::ML ) . ' 46 m ' . self::num( self::W - self::MR ) . " 46 l S\n";
            $c .= 'BT /F1 8 Tf 0.36 0.42 0.44 rg ' . self::num( self::ML ) . ' 34 Td (' . self::esc( $foot ) . ") Tj ET\n";
            $c .= 'BT /F1 8 Tf 0.36 0.42 0.44 rg ' . self::num( self::W - self::MR - self::width( $label, false, 8.0 ) ) . ' 34 Td (' . self::esc( $label ) . ") Tj ET\n";
            $pages[ $i ] = "0 0 0 rg 0 0 0 RG\n" . $c;
        }

        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        for ( $i = 0; $i < $n; $i++ ) $kids[] = ( 5 + 2 * $i ) . ' 0 R';
        $objs[2] = '<< /Type /Pages /Kids [ ' . implode( ' ', $kids ) . ' ] /Count ' . $n . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        foreach ( $pages as $i => $c ) {
            $pid = 5 + 2 * $i; $cid = $pid + 1;
            $objs[ $pid ] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::num( self::W ) . ' ' . self::num( self::H ) . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $cid . ' 0 R >>';
            $objs[ $cid ] = '<< /Length ' . strlen( $c ) . " >>\nstream\n" . $c . "endstream";
        }
        $iid = 5 + 2 * $n;
        $objs[ $iid ] = '<< /Title (' . self::esc( self::enc( $this->title ) ) . ') /Author (' . self::esc( self::enc( $author ) ) . ') /Producer (MBP Portal) /CreationDate (D:' . $created . ') >>';

        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offs = [];
        for ( $k = 1; $k <= $iid; $k++ ) {
            $offs[ $k ] = strlen( $out );
            $out .= $k . " 0 obj\n" . $objs[ $k ] . "\nendobj\n";
        }
        $xref = strlen( $out );
        $out .= "xref\n0 " . ( $iid + 1 ) . "\n0000000000 65535 f \n";
        for ( $k = 1; $k <= $iid; $k++ ) $out .= sprintf( "%010d 00000 n \n", $offs[ $k ] );
        $out .= 'trailer << /Size ' . ( $iid + 1 ) . ' /Root 1 0 R /Info ' . $iid . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $out;
    }
}

}

/** Filnamn för PDF-kopian. */
function mbp_agr_pdf_filename( array $a ): string {
    return 'Samarbetsavtal-' . (int) $a['id'] . '-signerat.pdf';
}

/**
 * Bygger PDF-kopian av ett signerat avtal: avtalstexten (frusen vid utskick) och en ruta med de elektroniska signaturerna.
 * Returnerar PDF-innehållet som sträng.
 */
function mbp_agr_pdf( array $a, string $clinic_name ): string {
    if ( ! empty( $a['counterparty_name'] ) ) $clinic_name = (string) $a['counterparty_name'];
    $company = defined( 'MBP_AGR_COMPANY' ) ? MBP_AGR_COMPANY : 'Galenius Health AB';
    $pdf = new MBP_Agr_Pdf( (string) $a['title'] . ' (' . $clinic_name . ')', $company . ' – ' . $a['title'] . ' – Avtals-ID ' . (int) $a['id'] );
    $pdf->body( (string) $a['body'] );

    $pdf->h1( 'Elektroniska signaturer' );
    $pdf->para( 'Avtalet är signerat elektroniskt av båda parter.', false, MBP_Agr_Pdf::BODY, MBP_Agr_Pdf::LEAD, 0.0, 10.0 );
    $pdf->h2( 'För ' . $company );
    $pdf->kv( 'Namn', (string) $a['sent_by_name'] );
    $pdf->kv( 'Signerade', (string) $a['sent_at'] . ' (vid utskick av avtalet)' );
    $pdf->kv( 'IP-adress', (string) $a['sent_ip'] );
    $pdf->space( 6.0 );
    $pdf->h2( 'För ' . $clinic_name );
    $pdf->kv( 'Namn', (string) $a['signer_name'] );
    $pdf->kv( 'Signerade', (string) $a['signed_at'] );
    $pdf->kv( 'Bekräftat med', 'SMS-kod till mobil ' . (string) $a['signed_mobile_masked'] . ', efter inloggning med användarnamn, lösenord och SMS-kod' );
    $pdf->kv( 'IP-adress', (string) $a['signed_ip'] );
    $pdf->rule();
    $pdf->para( 'Avtalets fingeravtryck (SHA-256) beräknas på avtalets titel och text som de såg ut vid utskick:', false, 9.0, 12.5, 0.0, 2.0 );
    $pdf->para( (string) $a['body_hash'], false, 8.5, 12.0, 0.0, 4.0 );
    $pdf->para( 'Avtals-ID: ' . (int) $a['id'], false, 9.0, 12.5, 0.0, 0.0 );

    return $pdf->output( $company, gmdate( 'YmdHis' ) . 'Z' );
}
