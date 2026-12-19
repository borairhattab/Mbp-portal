<?php
/**
 * Router för PHPs inbyggda server (lokal staging). Ger WordPress snygga länkar (/nipt-pris/)
 * och släpper igenom riktiga filer (bilder, css, js, wp-admin/*.php).
 */
$path = (string) parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH );
$root = (string) $_SERVER['DOCUMENT_ROOT'];
$file = $root . $path;

if ( $path !== '/' && is_file( $file ) ) {
	return false; // låt servern leverera filen / köra .php-filen
}
if ( $path !== '/' && is_dir( $file ) && is_file( rtrim( $file, '/' ) . '/index.php' ) && strpos( $path, '/wp-admin' ) === 0 ) {
	$_SERVER['SCRIPT_NAME'] = rtrim( $path, '/' ) . '/index.php';
	require rtrim( $file, '/' ) . '/index.php';
	return true;
}
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
require $root . '/index.php';
