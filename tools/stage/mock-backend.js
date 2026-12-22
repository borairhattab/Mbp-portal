#!/usr/bin/env node
/**
 * Låtsas-backend för lokal staging. Ersätter minablodprover.se (MBP) när niptonline-temat/pluginet
 * provas lokalt. Lyssnar bara på 127.0.0.1. Anropas av WordPress PHP server-till-server
 * (konstanten NIPTCO_BACKEND_BASE i den lokala wp-config.php), aldrig av webbläsaren.
 *
 *  - SKICKAR ALDRIG VIDARE något till minablodprover.se eller någon annan. Allt svar är påhittat.
 *  - Skapar inga ordrar. create-payment och rabattkoder svarar med att staging är avstängd.
 *  - Loggar varje anrop (metod + sökväg, inga kroppar) till .stage/mock.log, så att man kan se
 *    att inget annat än den här servern har anropats.
 *
 * Användning: node mock-backend.js <port> <loggfil>
 */
const http = require( 'http' );
const fs   = require( 'fs' );

const PORT = parseInt( process.argv[2] || '8768', 10 );
const LOG  = process.argv[3] || '';

// Påhittade paket i samma format som mbp/v1/niptonline/packages (priser från temats niptonline_packages()).
const included = {
	basic:         [ 'Trisomi 21 (Downs syndrom), 18 (Edwards syndrom) och 13 (Pataus syndrom)', 'Fostrets kön – valfritt, du väljer själv om du vill veta' ],
	standard:      [ 'Trisomi 21, 18 och 13', 'Könskromosomavvikelser (Turner, Klinefelter, Triple X, Jacobs)', 'Fostrets kön – valfritt, du väljer själv om du vill veta' ],
	pro:           [ 'Trisomi 21, 18 och 13', 'Könskromosomavvikelser (Turner, Klinefelter, Triple X, Jacobs)', 'Trisomi 9, 16 och 22', '92 mikrodeletionssyndrom, inklusive DiGeorge (22q11.2)', 'Fostrets kön – valfritt, du väljer själv om du vill veta' ],
	'twins-basic': [ 'Trisomi 21, 18 och 13', 'Anpassad för tvillinggraviditet', 'Könsbesked via Y-kromosomdetektion – valfritt (visar om minst en pojke finns)' ],
	'twins-pro':   [ 'Trisomi 21, 18 och 13', 'Trisomi 9, 16 och 22', 'Anpassad för tvillinggraviditet', 'Könsbesked via Y-kromosomdetektion – valfritt (visar om minst en pojke finns)' ],
};
const prices = { basic: 4290, standard: 4790, pro: 6490, 'twins-basic': 4290, 'twins-pro': 6490 };
const packages = Object.keys( prices ).map( ( slug, i ) => ( {
	slug, name: 'NIPT test online - ' + slug.toUpperCase().replace( '-', ' ' ), variation_id: 9000 + i, product_id: 9000,
	sku: 'STAGE-' + slug, price: prices[ slug ], regular_price: prices[ slug ], currency: 'SEK', active: true, included: included[ slug ],
} ) );

const reviews = [
	{ text: 'Testomdöme för stagingmiljön – inte ett riktigt omdöme.', age: 31, date: '2026-11-01' },
	{ text: 'Ännu ett påhittat testomdöme för att se layouten.', age: 28, date: '2026-10-15' },
	{ text: 'Och ett tredje, bara för kortraden.', age: 34, date: '2026-09-20' },
];

// Norska paket (NOK) när anropet har market=NO, som mbp/v1/niptonline/packages?market=NO.
const pricesNo = { basic: 5290, standard: 5990, pro: 7490, 'twins-basic': 5290, 'twins-pro': 7490 };
const packagesNo = packages.map( ( p ) => Object.assign( {}, p, { price: pricesNo[ p.slug ], regular_price: pricesNo[ p.slug ], currency: 'NOK', kit_fee: 0 } ) );

const readTokens = new Set();

function send( res, code, obj ) {
	const body = JSON.stringify( obj );
	res.writeHead( code, { 'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'no-store' } );
	res.end( body );
}

http.createServer( ( req, res ) => {
	const url  = new URL( req.url, 'http://127.0.0.1' );
	const path = url.pathname.replace( /^\/wp-json\/mbp\/v1\//, '' ).replace( /\/$/, '' );
	if ( LOG ) {
		try { fs.appendFileSync( LOG, new Date().toISOString() + ' ' + req.method + ' ' + path + '\n' ); } catch ( e ) {}
	}
	let body = '';
	req.on( 'data', ( c ) => { if ( body.length < 4096 ) body += c; } ); // kroppen används bara för mark-read-token och loggas aldrig
	req.on( 'end', () => {
		if ( req.method === 'GET'  && path === 'niptonline/packages' ) return send( res, 200, { packages: url.searchParams.get( 'market' ) === 'NO' ? packagesNo : packages } );
		if ( req.method === 'GET'  && path === 'survey/reviews' )      return send( res, 200, reviews );
		if ( req.method === 'POST' && path === 'niptonline/create-payment' )
			return send( res, 200, { ok: false, message: 'Staging: betalning är avstängd i den lokala stagingmiljön.' } );
		if ( req.method === 'POST' && path === 'niptonline/validate-coupon' )
			return send( res, 200, { ok: false, message: 'Staging: rabattkoder är avstängda.' } );
		if ( req.method === 'POST' && path === 'niptonline/ga-confirm' ) return send( res, 200, { ok: true } );
		if ( req.method === 'POST' && path === 'niptonline/short-resolve' ) return send( res, 200, { ok: false } );
		if ( path === 'niptonline/intent' || path === 'niptonline/order-status' )
			return send( res, 404, { error: 'staging_no_orders' } );
		// Patientsidan, bara det som behövs för att prova meddelande-kortet: token "olast" = ett oläst meddelande,
		// "flera" = tre olästa, "last" = inga olästa. Läst-läget hålls i minnet (nollställs när servern startas om).
		if ( path === 'nipt-process/status' && req.method === 'GET' ) {
			return send( res, 200, {
				valid: true, closed: false, cancelled: false, market: url.searchParams.get( 'market' ) || 'SE', firstName: 'Test',
				paid: true, kitShipped: true,
				hd: { status: 'none' }, sampling: { status: 'none' }, result: {}, survey: {}, delivery: {},
			} );
		}
		if ( path === 'nipt-process/messages' && req.method === 'GET' ) {
			const tok = url.searchParams.get( 'token' ) || '';
			const n = readTokens.has( tok ) ? 0 : ( tok === 'flera' ? 3 : ( tok === 'olast' ? 1 : 0 ) );
			const msgs = [];
			for ( let i = 0; i < Math.max( n, 1 ); i++ ) msgs.push( { id: i + 1, sender: 'staff', text: 'Testmeddelande ' + ( i + 1 ) + ' från läkaren (staging).', createdAt: '2026-12-22T08:53:44+01:00', readAt: n ? null : '2026-12-22T09:00:00+01:00' } );
			return send( res, 200, { valid: true, status: 'open', messages: msgs, unreadCount: n } );
		}
		if ( path === 'nipt-process/messages/mark-read' && req.method === 'POST' ) {
			let tok = '';
			try { tok = JSON.parse( body ).token || ''; } catch ( e ) {}
			readTokens.add( tok );
			return send( res, 200, { ok: true } );
		}
		// Övriga patientanrop (hd/*, sampling-time/*, nipt-reveal/* m.fl.): inte byggt.
		return send( res, 404, { error: 'mock_not_implemented', path } );
	} );
} ).listen( PORT, '127.0.0.1', () => console.log( 'mock-backend på 127.0.0.1:' + PORT ) );
