/* niptonline.se – "Ditt stora ögonblick" (gender reveal).
 *
 * Sidan laddas helt neutral. Könet finns INTE i HTML, JS eller någon status förrän någon trycker "Öppna" och
 * servern svarar på en POST. Färgen på konfettin kommer från det svaret.
 *
 * Två sorters länkar (servern avgör, se status.kind):
 *   main  – personalens länk till patienten (personnummer): valsida med "Ladda ner som fil (PDF)" och
 *           "Det stora ögonblicket" (Öppna / Dela ögonblicket med anhöriga).
 *   share – länken som patienten delar till anhöriga: ingen inloggning, bara "Öppna".
 *
 * Förhandsvisning utan server (för personal): ?demo=girl | ?demo=boy
 *   valfritt: &view=pdf|moment|share   &state=early|expired|blocked|invalid   &pnr=1
 */
( function () {
  'use strict';

  var root = document.getElementById( 'rv-root' );
  if ( ! root ) return;
  var API = root.getAttribute( 'data-api' ) || '';
  var LOGO = root.getAttribute( 'data-logo' ) || '';
  var q = new URLSearchParams( window.location.search );
  var token = q.get( 'token' ) || '';
  var demo = [ 'girl', 'boy' ].indexOf( q.get( 'demo' ) ) >= 0 ? q.get( 'demo' ) : '';
  var reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

  /* Tårtan: elfenbensvit tvåvåningstårta på guldfot med glasyrdropp, guldband, pärlor och en medaljong med frågetecken.
   * Byggs i JS så att droppen och pärlraden följer tårtornas kurvatur. Behåll: klassen .top (lyfts vid smällen),
   * .flame (fladdrar) och viewBox 320x290 (konfettins utgångspunkt räknas ur den). */
  function cakeSvg() {
    function arcY( cx, cy, rx, ry, x ) { var t = ( x - cx ) / rx; return cy + ry * Math.sqrt( Math.max( 0, 1 - t * t ) ); }
    // Glasyrdropp längs tårtans främre kant: [bredd, djup] per tupp, från höger till vänster.
    function skirt( cx, cy, rx, ry, drops, pad ) {
      var x1 = cx + rx, total = 0, i;
      for ( i = 0; i < drops.length; i++ ) total += drops[ i ][ 0 ];
      var k = ( rx * 2 ) / total, xs = x1, d = 'M' + ( cx - rx ) + ' ' + cy + ' A' + rx + ' ' + ry + ' 0 0 0 ' + x1 + ' ' + cy + ' L' + x1 + ' ' + ( cy + pad );
      for ( i = 0; i < drops.length; i++ ) {
        var xe = xs - drops[ i ][ 0 ] * k, y0 = arcY( cx, cy, rx, ry, xs ) + pad, y1 = arcY( cx, cy, rx, ry, xe ) + pad, dd = drops[ i ][ 1 ];
        d += ' L' + xs.toFixed( 1 ) + ' ' + y0.toFixed( 1 ) + ' C' + xs.toFixed( 1 ) + ' ' + ( y0 + dd ).toFixed( 1 ) + ' ' + xe.toFixed( 1 ) + ' ' + ( y1 + dd ).toFixed( 1 ) + ' ' + xe.toFixed( 1 ) + ' ' + y1.toFixed( 1 );
        xs = xe;
      }
      return d + ' L' + ( cx - rx ) + ' ' + cy + ' Z';
    }
    function band( cx, y, rx, ry, hgt ) {
      return 'M' + ( cx - rx ) + ' ' + y + ' A' + rx + ' ' + ry + ' 0 0 0 ' + ( cx + rx ) + ' ' + y + ' v' + hgt + ' A' + rx + ' ' + ry + ' 0 0 1 ' + ( cx - rx ) + ' ' + ( y + hgt ) + ' Z';
    }
    function pearls( cx, cy, rx, ry, n, r ) {
      var s = '';
      for ( var i = 0; i < n; i++ ) {
        var x = cx - rx + 12 + ( ( rx * 2 - 24 ) * i ) / ( n - 1 );
        s += '<circle cx="' + x.toFixed( 1 ) + '" cy="' + ( arcY( cx, cy, rx, ry, x ) - r * .6 ).toFixed( 1 ) + '" r="' + r + '" fill="url(#rvc-pearl)"/>';
      }
      return s;
    }
    function spark( x, y, s, d ) {
      return '<g transform="translate(' + x + ' ' + y + ') scale(' + s + ')"><path class="sp d' + d + '" d="M0 -9 Q1.4 -1.4 9 0 Q1.4 1.4 0 9 Q-1.4 1.4 -9 0 Q-1.4 -1.4 0 -9Z" fill="url(#rvc-gold)"/></g>';
    }
    var bigDrops = [ [ 1, 14 ], [ 1.1, 24 ], [ .9, 12 ], [ 1.2, 30 ], [ 1, 15 ], [ 1.3, 26 ], [ .9, 13 ], [ 1.1, 28 ], [ 1, 14 ], [ 1.2, 22 ] ];
    var topDrops = [ [ 1, 10 ], [ 1.2, 18 ], [ .9, 9 ], [ 1.3, 20 ], [ 1, 11 ], [ 1.2, 17 ], [ 1, 9 ] ];
    return '' +
    '<svg class="rv-cake" viewBox="0 0 320 290" role="img" aria-label="En festlig tårta med ett frågetecken" xmlns="http://www.w3.org/2000/svg">' +
      '<defs>' +
        '<linearGradient id="rvc-gold" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#9a7430"/><stop offset=".22" stop-color="#e8cd86"/><stop offset=".4" stop-color="#fff2c2"/><stop offset=".62" stop-color="#d4ac5c"/><stop offset=".85" stop-color="#a47a30"/><stop offset="1" stop-color="#d8b867"/></linearGradient>' +
        '<linearGradient id="rvc-goldv" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f6e3ac"/><stop offset=".55" stop-color="#d4ac5c"/><stop offset="1" stop-color="#a47a30"/></linearGradient>' +
        '<linearGradient id="rvc-body" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#e6d2bb"/><stop offset=".2" stop-color="#fffaf2"/><stop offset=".42" stop-color="#fffdf9"/><stop offset=".78" stop-color="#f1e2d0"/><stop offset="1" stop-color="#d9c2a8"/></linearGradient>' +
        '<linearGradient id="rvc-frost" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#f1e6d8"/><stop offset=".25" stop-color="#ffffff"/><stop offset=".6" stop-color="#fffefb"/><stop offset="1" stop-color="#eadcca"/></linearGradient>' +
        '<linearGradient id="rvc-topface" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#f4e9db"/></linearGradient>' +
        '<linearGradient id="rvc-plate" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#eadfd2"/></linearGradient>' +
        '<radialGradient id="rvc-pearl" cx=".35" cy=".3" r=".8"><stop offset="0" stop-color="#ffffff"/><stop offset=".6" stop-color="#f1e7da"/><stop offset="1" stop-color="#cdbba3"/></radialGradient>' +
        '<radialGradient id="rvc-med" cx=".4" cy=".35" r=".85"><stop offset="0" stop-color="#fffefb"/><stop offset="1" stop-color="#f0dfc8"/></radialGradient>' +
        '<radialGradient id="rvc-sh" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#6b4a32" stop-opacity=".34"/><stop offset="1" stop-color="#6b4a32" stop-opacity="0"/></radialGradient>' +
        '<radialGradient id="rvc-halo" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#ffd98a" stop-opacity=".5"/><stop offset="1" stop-color="#ffd98a" stop-opacity="0"/></radialGradient>' +
        '<linearGradient id="rvc-flame" x1="0" y1="1" x2="0" y2="0"><stop offset="0" stop-color="#ff9a3c"/><stop offset=".6" stop-color="#ffc24d"/><stop offset="1" stop-color="#fff0b0"/></linearGradient>' +
      '</defs>' +
      // glans bakom och skugga under
      '<ellipse cx="160" cy="150" rx="160" ry="130" fill="url(#rvc-halo)" opacity=".35"/>' +
      '<ellipse cx="160" cy="283" rx="124" ry="8" fill="url(#rvc-sh)"/>' +
      // tårtfat med fot
      '<ellipse cx="160" cy="280" rx="54" ry="6" fill="url(#rvc-goldv)"/>' +
      '<path d="M139 279 Q151 266 153 254 L167 254 Q169 266 181 279 Z" fill="url(#rvc-gold)"/>' +
      '<ellipse cx="160" cy="254" rx="150" ry="14" fill="url(#rvc-goldv)"/>' +
      '<ellipse cx="160" cy="251" rx="150" ry="13" fill="url(#rvc-plate)" stroke="#d4ac5c" stroke-width=".9"/>' +
      '<ellipse cx="160" cy="251" rx="137" ry="10.5" fill="none" stroke="#e6d6bf" stroke-width=".8"/>' +
      // nedre våningen
      '<path d="M44 156 V240 A116 12 0 0 0 276 240 V156 Z" fill="url(#rvc-body)"/>' +
      '<path d="M44 156 V240 A116 12 0 0 0 276 240 V156" fill="none" stroke="#e1cdb6" stroke-width=".9"/>' +
      '<ellipse cx="160" cy="156" rx="116" ry="12" fill="url(#rvc-topface)" stroke="#eadbc7" stroke-width=".9"/>' +
      '<path d="' + skirt( 160, 156, 116, 12, bigDrops, 4 ) + '" fill="url(#rvc-frost)" stroke="#e9dcc9" stroke-width=".8"/>' +
      '<path d="' + band( 160, 222, 116, 12, 8 ) + '" fill="url(#rvc-gold)"/>' +
      pearls( 160, 240, 116, 12, 17, 3.6 ) +
      // medaljong med frågetecken
      '<circle cx="160" cy="198" r="27" fill="url(#rvc-gold)"/>' +
      '<circle cx="160" cy="198" r="23" fill="url(#rvc-med)"/>' +
      '<circle cx="160" cy="198" r="19.5" fill="none" stroke="#d4ac5c" stroke-width=".9" stroke-dasharray="1.6 2.6" stroke-linecap="round"/>' +
      '<text x="160" y="210" text-anchor="middle" font-family="Fraunces, Georgia, serif" font-size="35" font-weight="600" fill="url(#rvc-gold)">?</text>' +
      // skugga från övre våningen
      '<ellipse cx="160" cy="161" rx="84" ry="10" fill="#6b4a32" opacity=".13"/>' +
      // övre våningen + ljus (lyfts vid smällen)
      '<g class="top">' +
        '<path d="M84 106 V150 A76 9 0 0 0 236 150 V106 Z" fill="url(#rvc-body)"/>' +
        '<path d="M84 106 V150 A76 9 0 0 0 236 150 V106" fill="none" stroke="#e1cdb6" stroke-width=".9"/>' +
        '<ellipse cx="160" cy="106" rx="76" ry="9" fill="url(#rvc-topface)" stroke="#eadbc7" stroke-width=".9"/>' +
        '<path d="' + skirt( 160, 106, 76, 9, topDrops, 3 ) + '" fill="url(#rvc-frost)" stroke="#e9dcc9" stroke-width=".8"/>' +
        '<path d="' + band( 160, 134, 76, 9, 6 ) + '" fill="url(#rvc-gold)"/>' +
        pearls( 160, 148, 76, 9, 11, 2.9 ) +
        // ljus
        '<ellipse cx="160" cy="102" rx="9" ry="3" fill="url(#rvc-goldv)"/>' +
        '<rect x="156" y="66" width="8" height="36" rx="2" fill="#fffaf0" stroke="#e3d0b6" stroke-width=".8"/>' +
        '<path d="M156 74 l8 -3 M156 82 l8 -3 M156 90 l8 -3 M156 98 l8 -3" stroke="#d4ac5c" stroke-width="1.6" fill="none"/>' +
        '<path d="M160 66 v-4" stroke="#6b4a32" stroke-width="1.3" stroke-linecap="round"/>' +
        '<g class="flame">' +
          '<circle cx="160" cy="48" r="24" fill="url(#rvc-halo)"/>' +
          '<path d="M160 32 c10 12 12 19 0 31 c-12 -12 -10 -19 0 -31z" fill="url(#rvc-flame)"/>' +
          '<path d="M160 45 c4.5 6 5.5 10 0 16 c-5.5 -6 -4.5 -10 0 -16z" fill="#fff6cf"/>' +
        '</g>' +
      '</g>' +
      // gnistor
      spark( 36, 122, 1, 1 ) + spark( 286, 104, 1.15, 2 ) + spark( 64, 60, .7, 3 ) + spark( 262, 52, .75, 4 ) + spark( 296, 176, .6, 2 ) + spark( 24, 190, .6, 4 ) +
    '</svg>';
  }
  var CAKE = cakeSvg();

  function h( tag, attrs, kids ) {
    var e = document.createElement( tag );
    Object.keys( attrs || {} ).forEach( function ( k ) {
      if ( k === 'text' ) e.textContent = attrs[ k ];
      else if ( attrs[ k ] !== null && attrs[ k ] !== undefined ) e.setAttribute( k, attrs[ k ] );
    } );
    ( kids || [] ).forEach( function ( c ) { if ( c ) e.appendChild( c ); } );
    return e;
  }

  /* ---------- Sidans ram ---------- */
  var page = h( 'div', { 'class': 'rv' } );
  if ( demo ) {
    var bar = h( 'div', { 'class': 'rv-demo' } );
    bar.appendChild( document.createTextNode( 'Förhandsvisning – så här ser sidan ut för patienten. Inget är kopplat till någon order. Avslöjandet blir:' ) );
    [ [ 'girl', 'Flicka' ], [ 'boy', 'Pojke' ] ].forEach( function ( o ) {
      var b = h( 'button', { type: 'button', text: o[ 1 ], 'aria-pressed': String( demo === o[ 0 ] ) } );
      b.addEventListener( 'click', function () { q.set( 'demo', o[ 0 ] ); window.location.search = q.toString(); } );
      bar.appendChild( b );
    } );
    page.appendChild( bar );
  }
  var header = h( 'header', { 'class': 'rv-header' } );
  if ( LOGO ) header.appendChild( h( 'img', { src: LOGO, alt: 'niptonline.se' } ) );
  page.appendChild( header );
  var main = h( 'main', { 'class': 'rv-main' } );
  var card = h( 'div', { 'class': 'rv-card' } );
  var cakeWrap = h( 'div' ); cakeWrap.innerHTML = CAKE;
  var cake = cakeWrap.firstChild;
  var content = h( 'div', { 'aria-live': 'polite' } );
  card.appendChild( cake ); card.appendChild( content );
  main.appendChild( card ); page.appendChild( main );
  root.innerHTML = ''; root.appendChild( page );

  /* ---------- Konfetti (eget, inga beroenden) ---------- */
  var PALETTE = {
    girl: [ '#f48fb1', '#ec5f94', '#ffc2d9', '#ffffff', '#f8bbd0', '#d9b46c' ],
    boy:  [ '#64b5f6', '#2f7fd3', '#b9dcff', '#ffffff', '#90caf9', '#d9b46c' ]
  };
  var activeConfetti = null;

  function confetti( sex, ox, oy ) {
    if ( reduceMotion ) return;
    if ( activeConfetti ) activeConfetti.stop();
    var colors = PALETTE[ sex ] || PALETTE.girl;
    var cv = document.createElement( 'canvas' ); cv.className = 'rv-confetti'; cv.setAttribute( 'aria-hidden', 'true' );
    document.body.appendChild( cv );
    var ctx = cv.getContext( '2d' ), dpr = Math.min( window.devicePixelRatio || 1, 2 ), W = 0, H = 0;
    function resize() { W = window.innerWidth; H = window.innerHeight; cv.width = W * dpr; cv.height = H * dpr; ctx.setTransform( dpr, 0, 0, dpr, 0, 0 ); }
    resize(); window.addEventListener( 'resize', resize );
    var parts = [], t0 = performance.now(), last = t0, rainUntil = t0 + 4200, running = true;
    function add( x, y, vx, vy ) {
      parts.push( { x: x, y: y, vx: vx, vy: vy, w: 6 + Math.random() * 7, h: 8 + Math.random() * 9, rot: Math.random() * 6.28, vr: ( Math.random() - .5 ) * .35,
        color: colors[ ( Math.random() * colors.length ) | 0 ], round: Math.random() < .25, wob: Math.random() * 6.28 } );
    }
    function burst( n, spread, vmin, vmax ) {
      for ( var i = 0; i < n; i++ ) {
        var a = ( -90 + ( Math.random() - .5 ) * spread ) * Math.PI / 180, v = vmin + Math.random() * ( vmax - vmin );
        add( ox, oy, Math.cos( a ) * v, Math.sin( a ) * v );
      }
    }
    var scale = Math.max( .7, Math.min( 1.25, W / 700 ) );
    burst( 150, 110, 9 * scale, 19 * scale );
    setTimeout( function () { if ( running ) burst( 110, 150, 7 * scale, 16 * scale ); }, 350 );
    setTimeout( function () { if ( running ) burst( 90, 180, 6 * scale, 14 * scale ); }, 950 );
    function frame( now ) {
      if ( ! running ) return;
      var dt = Math.min( ( now - last ) / 16.67, 3 ); last = now;
      if ( now < rainUntil ) { for ( var k = 0; k < 2; k++ ) add( Math.random() * W, -12, ( Math.random() - .5 ) * 1.2, 1.5 + Math.random() * 2 ); }
      ctx.clearRect( 0, 0, W, H );
      for ( var i = parts.length - 1; i >= 0; i-- ) {
        var p = parts[ i ];
        p.vy += .22 * dt; p.vx *= Math.pow( .985, dt ); p.vy *= Math.pow( .992, dt );
        p.x += p.vx * dt + Math.sin( p.wob += .07 * dt ) * .6; p.y += p.vy * dt; p.rot += p.vr * dt;
        if ( p.y > H + 30 || p.x < -40 || p.x > W + 40 ) { parts.splice( i, 1 ); continue; }
        ctx.save(); ctx.translate( p.x, p.y ); ctx.rotate( p.rot ); ctx.fillStyle = p.color;
        if ( p.round ) { ctx.beginPath(); ctx.arc( 0, 0, p.w / 2, 0, 6.283 ); ctx.fill(); }
        else { ctx.fillRect( -p.w / 2, -p.h / 2, p.w, p.h * Math.abs( Math.cos( p.rot * .6 ) * .6 + .4 ) ); }
        ctx.restore();
      }
      if ( parts.length === 0 && now > rainUntil ) { stop(); return; }
      requestAnimationFrame( frame );
    }
    function stop() { running = false; window.removeEventListener( 'resize', resize ); if ( cv.parentNode ) cv.parentNode.removeChild( cv ); if ( activeConfetti && activeConfetti.stop === stop ) activeConfetti = null; }
    activeConfetti = { stop: stop };
    requestAnimationFrame( frame );
  }

  /* ---------- Hjälpare ---------- */
  var timer = null;
  var curShowsCake = true; // styr om bilden visas i felvyer
  function clearTimer() { if ( timer ) { clearInterval( timer ); timer = null; } }
  function fmtWhen( iso ) {
    var d = new Date( iso ); if ( isNaN( d.getTime() ) ) return '';
    var o = { timeZone: 'Europe/Stockholm' };
    return d.toLocaleDateString( 'sv-SE', Object.assign( { weekday: 'long', day: 'numeric', month: 'long' }, o ) )
      + ' kl. ' + d.toLocaleTimeString( 'sv-SE', Object.assign( { hour: '2-digit', minute: '2-digit' }, o ) );
  }
  function fmtDay( iso ) {
    var d = new Date( iso ); if ( isNaN( d.getTime() ) ) return '';
    return d.toLocaleDateString( 'sv-SE', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'Europe/Stockholm' } );
  }
  function fmtLeft( ms ) {
    var m = Math.max( 0, Math.floor( ms / 60000 ) ), d = Math.floor( m / 1440 ), hh = Math.floor( ( m % 1440 ) / 60 ), mm = m % 60;
    if ( d > 0 ) return d + ( d === 1 ? ' dag ' : ' dagar ' ) + hh + ( hh === 1 ? ' timme' : ' timmar' );
    if ( hh > 0 ) return hh + ( hh === 1 ? ' timme ' : ' timmar ' ) + mm + ( mm === 1 ? ' minut' : ' minuter' );
    return mm > 0 ? mm + ( mm === 1 ? ' minut' : ' minuter' ) : 'mindre än en minut';
  }
  function setCake( show, dim ) {
    curShowsCake = show;
    cake.style.display = show ? '' : 'none';
    cake.classList.remove( 'popped', 'shake', 'rumble1', 'rumble2', 'rumble3' );
    cake.classList.toggle( 'dim', !! dim );
    root.firstChild.removeAttribute( 'data-sex' );
  }

  function simple( title, text, dim ) {
    clearTimer();
    setCake( curShowsCake, dim );
    content.innerHTML = '';
    content.appendChild( h( 'h1', { text: title } ) );
    content.appendChild( h( 'p', { text: text } ) );
    return content;
  }
  function showInvalid() { simple( 'Länken fungerar inte', 'Länken är ogiltig eller har gått ut. Kontakta oss så hjälper vi dig.', true ); }
  function showExpired() { simple( 'Länken har gått ut', 'Det går inte längre att öppna. Kontakta oss om du behöver hjälp.', true ); }
  function showBlocked() { simple( 'Sidan är spärrad', 'Efter flera felaktiga försök har vi spärrat sidan för din säkerhet. Kontakta oss så hjälper vi dig.', true ); }

  function showEarly( st ) {
    var box = simple( 'Det stora ögonblicket öppnas snart', 'Det går att öppna ' + fmtWhen( st.unlockAt ) + '.', true );
    var left = h( 'p', { 'class': 'rv-small' } ); box.appendChild( left );
    var target = new Date( st.unlockAt ).getTime();
    function tick() {
      var ms = target - Date.now();
      if ( ms <= 0 ) { clearTimer(); load(); return; }
      left.textContent = 'Det är ' + fmtLeft( ms ) + ' kvar.';
    }
    tick(); timer = setInterval( tick, 20000 );
  }

  /* Felsvar från servern -> rätt vy. Returnerar true om en hel vy byttes. */
  function handleFail( res, fail ) {
    if ( res.status === 423 ) { showBlocked(); return true; }
    if ( res.status === 410 ) { showExpired(); return true; }
    if ( res.status === 404 ) { showInvalid(); return true; }
    if ( res.status === 403 && res.unlockAt ) { showEarly( { unlockAt: res.unlockAt } ); return true; }
    if ( res.status === 403 ) fail( 'Personnumret stämmer inte. Kontrollera och försök igen.' );
    else fail( 'Något gick fel. Kontrollera din uppkoppling och försök igen.' );
    return false;
  }
  function errBox() { return h( 'div', { 'class': 'rv-err', role: 'alert', style: 'display:none' } ); }
  function showErr( box, msg ) { box.textContent = msg; box.style.display = 'block'; }

  /* ---------- Valsidan (personalens länk) ---------- */
  function showMenu( st ) {
    clearTimer();
    var hasPdf = !! ( st.options && st.options.pdf ), hasMoment = !! ( st.options && st.options.moment );
    setCake( hasMoment, false );
    content.innerHTML = '';
    content.appendChild( h( 'h1', { text: st.firstName ? 'Hej ' + st.firstName + ', ditt stora ögonblick väntar' : 'Ditt stora ögonblick väntar' } ) );
    content.appendChild( h( 'p', { text: 'Välj hur du vill gå vidare. Inget visas förrän du själv trycker.' } ) );

    var input = null;
    if ( st.requirePnr ) {
      input = h( 'input', { id: 'rv-pnr', type: 'text', inputmode: 'numeric', autocomplete: 'off', maxlength: '13', placeholder: 'ÅÅMMDDNNNN', 'aria-describedby': 'rv-pnr-help' } );
      content.appendChild( h( 'div', { 'class': 'rv-field' }, [
        h( 'label', { 'for': 'rv-pnr', text: 'Ditt personnummer' } ), input,
        h( 'p', { id: 'rv-pnr-help', 'class': 'rv-small', text: '10 siffror, utan bindestreck. Behövs för valen nedan.', style: 'margin:6px 0 0;text-align:center' } )
      ] ) );
    }
    var err = errBox(); content.appendChild( err );
    function pnrOrFail() {
      err.style.display = 'none';
      var pnr = input ? input.value.replace( /[\s-]/g, '' ) : '';
      if ( input && ! /^(\d{10}|\d{12})$/.test( pnr ) ) { showErr( err, 'Ange ditt personnummer med 10 siffror, utan bindestreck.' ); input.focus(); return null; }
      return pnr;
    }
    function fail( msg ) { showErr( err, msg ); }

    /* Val 1: ladda ner som fil */
    if ( hasPdf ) {
      var o1 = h( 'section', { 'class': 'rv-opt' } );
      o1.appendChild( h( 'h2', { text: 'Ladda ner som fil (PDF)' } ) );
      o1.appendChild( h( 'p', { text: 'Filen avslöjar könsbestämmelsen. Ge den till den som ska förbereda överraskningen, eller öppna den själv när du är redo.' } ) );
      var dl = h( 'button', { type: 'button', 'class': 'rv-btn ghost', text: 'Ladda ner' } );
      var sure = h( 'div', { style: 'display:none;margin-top:10px' } );
      sure.appendChild( h( 'p', { text: 'Är du säker? Filen avslöjar könsbestämmelsen.', style: 'font-weight:600;margin-bottom:10px' } ) );
      var yes = h( 'button', { type: 'button', 'class': 'rv-btn', text: 'Ja, ladda ner' } );
      var no = h( 'button', { type: 'button', 'class': 'rv-btn ghost', text: 'Avbryt', style: 'margin-left:8px' } );
      sure.appendChild( yes ); sure.appendChild( no );
      var ok1 = h( 'div', { 'class': 'rv-ok', role: 'status', style: 'display:none' } );
      o1.appendChild( dl ); o1.appendChild( sure ); o1.appendChild( ok1 );
      content.appendChild( o1 );
      dl.addEventListener( 'click', function () { ok1.style.display = 'none'; if ( pnrOrFail() === null ) return; dl.style.display = 'none'; sure.style.display = 'block'; yes.focus(); } );
      no.addEventListener( 'click', function () { sure.style.display = 'none'; dl.style.display = ''; dl.focus(); } );
      yes.addEventListener( 'click', function () {
        var pnr = pnrOrFail(); if ( pnr === null ) return;
        yes.disabled = true; yes.textContent = 'Hämtar…';
        function done() { yes.disabled = false; yes.textContent = 'Ja, ladda ner'; sure.style.display = 'none'; dl.style.display = ''; dl.textContent = 'Ladda ner igen'; }
        if ( demo ) { setTimeout( function () { done(); ok1.textContent = 'Förhandsvisning: här hade filen laddats ner.'; ok1.style.display = 'block'; }, 400 ); return; }
        fetchPdf( pnr ).then( function ( res ) {
          done();
          if ( res.ok ) { ok1.textContent = 'Filen har laddats ner. Hittar du den inte, kolla mappen Hämtade filer.'; ok1.style.display = 'block'; return; }
          handleFail( res, fail );
        } ).catch( function () { done(); fail( 'Något gick fel. Kontrollera din uppkoppling och försök igen.' ); } );
      } );
    }

    /* Val 2: det stora ögonblicket */
    if ( hasMoment ) {
      var o2 = h( 'section', { 'class': 'rv-opt' } );
      o2.appendChild( h( 'h2', { text: 'Det stora ögonblicket' } ) );
      o2.appendChild( h( 'p', { text: 'Öppna visar avslöjandet för dig. Dela ögonblicket med anhöriga ger dig en länk att skicka vidare. Då ser du inget själv.' } ) );
      var row = h( 'div', { 'class': 'rv-btnrow' } );
      var openBtn = h( 'button', { type: 'button', 'class': 'rv-btn', text: 'Öppna' } );
      var shareBtn = h( 'button', { type: 'button', 'class': 'rv-btn ghost', text: 'Dela ögonblicket med anhöriga' } );
      row.appendChild( openBtn ); row.appendChild( shareBtn );
      var sharePanel = h( 'div', { style: 'display:none' } );
      o2.appendChild( row ); o2.appendChild( sharePanel );
      content.appendChild( o2 );

      openBtn.addEventListener( 'click', function () {
        var pnr = pnrOrFail(); if ( pnr === null ) return;
        openBtn.disabled = true; openBtn.textContent = 'Ett ögonblick…';
        function back() { openBtn.disabled = false; openBtn.textContent = 'Öppna'; }
        openMoment( pnr ).then( function ( res ) {
          if ( res.ok ) { reveal( res.sex, { kind: 'main' } ); return; }
          back(); handleFail( res, fail );
        } ).catch( function () { back(); fail( 'Något gick fel. Kontrollera din uppkoppling och försök igen.' ); } );
      } );

      function renderShare( data ) {
        sharePanel.innerHTML = ''; sharePanel.style.display = 'block';
        sharePanel.appendChild( h( 'p', { text: 'Din länk till anhöriga', style: 'font-weight:650;margin:14px 0 6px' } ) );
        var urlIn = h( 'input', { type: 'text', readonly: 'readonly', value: data.url, 'aria-label': 'Länk till anhöriga', 'class': 'rv-link' } );
        urlIn.addEventListener( 'focus', function () { urlIn.select(); } );
        var copy = h( 'button', { type: 'button', 'class': 'rv-btn', text: 'Kopiera länk' } );
        var copied = h( 'span', { 'class': 'rv-small', style: 'margin-left:10px' } );
        copy.addEventListener( 'click', function () {
          function sel() { urlIn.focus(); urlIn.select(); copied.textContent = 'Markerad, kopiera med Ctrl/Cmd+C.'; }
          if ( navigator.clipboard && navigator.clipboard.writeText ) navigator.clipboard.writeText( data.url ).then( function () { copied.textContent = 'Kopierad!'; }, sel ); else sel();
        } );
        sharePanel.appendChild( urlIn );
        var r2 = h( 'div', { 'class': 'rv-btnrow', style: 'margin-top:10px' } );
        r2.appendChild( copy );
        if ( navigator.share ) {
          var sh = h( 'button', { type: 'button', 'class': 'rv-btn ghost', text: 'Dela…' } );
          sh.addEventListener( 'click', function () { navigator.share( { title: 'Ett stort ögonblick', text: 'Här är ett stort ögonblick att öppna.', url: data.url } ).catch( function () {} ); } );
          r2.appendChild( sh );
        }
        r2.appendChild( copied );
        sharePanel.appendChild( r2 );
        sharePanel.appendChild( h( 'p', { 'class': 'rv-small', style: 'margin-top:12px;text-align:left',
          text: 'Länken gäller till ' + fmtDay( data.expiresAt ) + ' (7 dagar). Den som får den kan öppna den direkt, utan personnummer. Du ser inte vad den visar.' } ) );
        var re = h( 'button', { type: 'button', 'class': 'rv-btn ghost', text: 'Skapa en ny länk', style: 'margin-top:6px' } );
        var reSure = h( 'div', { style: 'display:none;margin-top:8px;text-align:left' } );
        reSure.appendChild( h( 'p', { text: 'Den gamla länken slutar fungera. Vill du byta?', style: 'font-weight:600;margin-bottom:8px' } ) );
        var reYes = h( 'button', { type: 'button', 'class': 'rv-btn', text: 'Ja, byt länk' } );
        var reNo = h( 'button', { type: 'button', 'class': 'rv-btn ghost', text: 'Avbryt', style: 'margin-left:8px' } );
        reSure.appendChild( reYes ); reSure.appendChild( reNo );
        re.addEventListener( 'click', function () { re.style.display = 'none'; reSure.style.display = 'block'; } );
        reNo.addEventListener( 'click', function () { reSure.style.display = 'none'; re.style.display = ''; } );
        reYes.addEventListener( 'click', function () {
          var pnr = pnrOrFail(); if ( pnr === null ) return;
          reYes.disabled = true; reYes.textContent = 'Byter…';
          shareReq( pnr, true ).then( function ( res ) {
            if ( res.ok ) { renderShare( res ); return; }
            reYes.disabled = false; reYes.textContent = 'Ja, byt länk'; handleFail( res, fail );
          } ).catch( function () { reYes.disabled = false; reYes.textContent = 'Ja, byt länk'; fail( 'Något gick fel. Försök igen.' ); } );
        } );
        sharePanel.appendChild( re ); sharePanel.appendChild( reSure );
      }

      shareBtn.addEventListener( 'click', function () {
        var pnr = pnrOrFail(); if ( pnr === null ) return;
        shareBtn.disabled = true; shareBtn.textContent = 'Skapar länk…';
        function back() { shareBtn.disabled = false; shareBtn.textContent = 'Dela ögonblicket med anhöriga'; }
        shareReq( pnr, false ).then( function ( res ) {
          back();
          if ( res.ok ) { renderShare( res ); return; }
          handleFail( res, fail );
        } ).catch( function () { back(); fail( 'Något gick fel. Kontrollera din uppkoppling och försök igen.' ); } );
      } );
    }

    content.appendChild( h( 'p', { 'class': 'rv-small', style: 'margin-top:18px', text: 'Du kan komma tillbaka till den här sidan med samma länk i en vecka efter att du först öppnade den.' } ) );
    if ( input ) input.focus();
  }

  /* ---------- Anhörigas länk: bara "Öppna" ---------- */
  function showShared( st ) {
    clearTimer();
    setCake( true, false );
    content.innerHTML = '';
    content.appendChild( h( 'h1', { text: 'Ett stort ögonblick väntar på dig' } ) );
    content.appendChild( h( 'p', { text: 'Någon vill dela ett särskilt ögonblick med dig. Tryck på knappen när du är redo, då visas det direkt.' } ) );
    var err = errBox();
    var btn = h( 'button', { type: 'button', 'class': 'rv-btn', text: 'Öppna' } );
    content.appendChild( btn ); content.appendChild( err );
    if ( st.expiresAt ) content.appendChild( h( 'p', { 'class': 'rv-small', style: 'margin-top:16px', text: 'Länken gäller till ' + fmtDay( st.expiresAt ) + '. Inte redo än? Spara länken och kom tillbaka.' } ) );
    function fail( msg ) { showErr( err, msg ); btn.disabled = false; btn.textContent = 'Öppna'; }
    btn.addEventListener( 'click', function () {
      err.style.display = 'none'; btn.disabled = true; btn.textContent = 'Ett ögonblick…';
      openMoment( '' ).then( function ( res ) {
        if ( res.ok ) { reveal( res.sex, { kind: 'share', expiresAt: st.expiresAt } ); return; }
        if ( ! handleFail( res, fail ) ) { btn.disabled = false; btn.textContent = 'Öppna'; }
      } ).catch( function () { fail( 'Något gick fel. Kontrollera din uppkoppling och försök igen.' ); } );
    } );
    btn.focus();
  }

  /* ---------- Avslöjandet: nedräkning -> BOOM -> resultat ---------- */
  var seq = 0; // avbryter en pågående nedräkning om en ny startar

  function rumble( level ) {
    cake.classList.remove( 'rumble1', 'rumble2', 'rumble3', 'shake' );
    if ( level ) cake.classList.add( 'rumble' + level );
  }

  /* Själva smällen: toppen lyfts, konfetti ur tårtan, färgen på sidan byts. */
  function explode( sex ) {
    var r = cake.getBoundingClientRect();
    var ox = r.left + r.width * ( 160 / 320 ), oy = r.top + r.height * ( 108 / 290 );
    rumble( 0 ); cake.classList.remove( 'popped' ); void cake.getBoundingClientRect();
    cake.classList.add( 'popped' );
    root.firstChild.setAttribute( 'data-sex', sex );
    confetti( sex, ox, oy );
  }

  /* Könet finns bara i minnet här. Det skrivs inte ut i sidan förrän smällen. */
  function startCountdown( sex, opt ) {
    clearTimer();
    var mine = ++seq;
    setCake( true, false );
    content.innerHTML = '';
    var big = h( 'div', { 'class': 'rv-count', role: 'status', 'aria-live': 'assertive' } );
    var hint = h( 'p', { 'class': 'rv-small', text: 'Gör dig redo…' } );
    content.appendChild( big ); content.appendChild( hint );
    var n = 3;
    function tick() {
      if ( mine !== seq ) return;
      if ( n > 0 ) {
        big.textContent = String( n );
        big.classList.remove( 'tick' ); void big.offsetWidth; big.classList.add( 'tick' );
        rumble( 4 - n );
        n--;
        timer = setTimeout( tick, 1000 );
        return;
      }
      explode( sex );
      showResult( sex, opt ); // smällen och beskedet kommer samtidigt
    }
    tick();
  }

  function showResult( sex, opt ) {
    var girl = sex === 'girl';
    content.innerHTML = '';
    var res = h( 'div', { 'class': 'rv-result' } );
    // Rubriken läses som "Det är en Flicka" av skärmläsare: lilla raden ligger inuti rubriken.
    var title = h( 'h1', { 'class': 'rv-word', tabindex: '-1' }, [ h( 'span', { 'class': 'rv-isa', text: 'Det är en' } ) ] );
    title.appendChild( document.createTextNode( girl ? 'Flicka' : 'Pojke' ) );
    res.appendChild( title );
    res.appendChild( h( 'p', { 'class': 'sub', text: 'Stort grattis!' } ) );
    var actions = h( 'div', { 'class': 'rv-actions' } );
    var again = h( 'button', { type: 'button', 'class': 'rv-btn ghost', text: 'Spela upp igen' } );
    again.addEventListener( 'click', function () { cake.classList.remove( 'popped' ); root.firstChild.removeAttribute( 'data-sex' ); startCountdown( sex, opt ); } );
    actions.appendChild( again );
    var note = opt && opt.kind === 'share' && opt.expiresAt
      ? 'Länken fungerar till ' + fmtDay( opt.expiresAt ) + '.'
      : 'Länken fungerar i en vecka efter att du först öppnade den.';
    actions.appendChild( h( 'p', { 'class': 'rv-small', style: 'margin-top:14px', text: note } ) );
    res.appendChild( actions );
    content.appendChild( res );
    setTimeout( function () { try { title.focus( { preventScroll: true } ); } catch ( e ) {} }, 600 );
  }

  // Samma ingång som tidigare: allt som "avslöjar" går via nedräkningen.
  function reveal( sex, opt ) { startCountdown( sex, opt ); }

  /* ---------- Server ---------- */
  function post( path, body ) {
    return fetch( API + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, cache: 'no-store', body: JSON.stringify( body ) } );
  }
  function errInfo( r ) {
    return r.json().catch( function () { return {}; } ).then( function ( d ) { return { ok: false, status: r.status, unlockAt: d && d.data ? d.data.unlockAt : null }; } );
  }

  function openMoment( pnr ) {
    if ( demo ) return new Promise( function ( resolve ) { setTimeout( function () { resolve( { ok: true, sex: demo } ); }, 250 ); } );
    return post( '/nipt-reveal/open', { token: token, pnr: pnr } ).then( function ( r ) {
      return r.json().catch( function () { return {}; } ).then( function ( d ) {
        if ( r.ok && d && ( d.sex === 'girl' || d.sex === 'boy' ) ) return { ok: true, sex: d.sex };
        return { ok: false, status: r.status, unlockAt: d && d.data ? d.data.unlockAt : null };
      } );
    } );
  }

  function shareReq( pnr, regenerate ) {
    if ( demo ) return new Promise( function ( resolve ) { setTimeout( function () {
      resolve( { ok: true, url: 'https://niptonline.se/avslojande/?token=' + ( regenerate ? 'ny-' : '' ) + 'forhandsvisning', expiresAt: new Date( Date.now() + 7 * 86400000 ).toISOString() } );
    }, 300 ); } );
    return post( '/nipt-reveal/share', { token: token, pnr: pnr, regenerate: !! regenerate } ).then( function ( r ) {
      return r.json().catch( function () { return {}; } ).then( function ( d ) {
        if ( r.ok && d && d.url ) return { ok: true, url: d.url, expiresAt: d.expiresAt };
        return { ok: false, status: r.status, unlockAt: d && d.data ? d.data.unlockAt : null };
      } );
    } );
  }

  /* Filen går via niptonline.se (aldrig en annan domän). */
  function fetchPdf( pnr ) {
    return fetch( API.replace( /\/nipt$/, '' ) + '/nipt-reveal-pdf', { method: 'POST', headers: { 'Content-Type': 'application/json' }, cache: 'no-store', body: JSON.stringify( { token: token, pnr: pnr } ) } )
      .then( function ( r ) {
        var ct = r.headers.get( 'content-type' ) || '';
        if ( r.ok && ct.indexOf( 'application/pdf' ) === 0 ) {
          return r.blob().then( function ( blob ) {
            var url = URL.createObjectURL( blob ), a = document.createElement( 'a' );
            a.href = url; a.download = 'information.pdf'; document.body.appendChild( a ); a.click(); a.remove();
            setTimeout( function () { URL.revokeObjectURL( url ); }, 60000 );
            return { ok: true };
          } );
        }
        return errInfo( r );
      } );
  }

  function load() {
    if ( demo ) { demoState(); return; }
    if ( ! token ) { showInvalid(); return; }
    content.innerHTML = ''; content.appendChild( h( 'p', { 'class': 'rv-loading', text: 'Ett ögonblick…' } ) );
    fetch( API + '/nipt-reveal/status?token=' + encodeURIComponent( token ), { cache: 'no-store' } )
      .then( function ( r ) { return r.json().then( function ( d ) { return { ok: r.ok, d: d }; } ); } )
      .then( function ( x ) {
        if ( ! x.ok || ! x.d || ! x.d.valid ) { curShowsCake = true; showInvalid(); return; }
        var st = x.d;
        curShowsCake = st.kind === 'share' || !! ( st.options && st.options.moment );
        if ( st.expired ) showExpired();
        else if ( st.blocked ) showBlocked();
        else if ( st.isLocked && st.unlockAt ) showEarly( st );
        else if ( st.kind === 'share' ) showShared( st );
        else showMenu( st );
      } )
      .catch( function () { simple( 'Något gick fel', 'Kontrollera din uppkoppling och ladda om sidan.', true ); } );
  }

  function demoState() {
    var s = q.get( 'state' ), v = q.get( 'view' );
    curShowsCake = v !== 'pdf';
    if ( s === 'early' ) showEarly( { unlockAt: new Date( Date.now() + 2 * 86400000 + 5 * 3600000 ).toISOString() } );
    else if ( s === 'expired' ) showExpired();
    else if ( s === 'blocked' ) showBlocked();
    else if ( s === 'invalid' ) showInvalid();
    else if ( v === 'share' ) showShared( { expiresAt: new Date( Date.now() + 6 * 86400000 ).toISOString() } );
    else showMenu( { firstName: 'Anna', requirePnr: q.get( 'pnr' ) === '1', options: { pdf: v !== 'moment', moment: v !== 'pdf' } } );
  }

  load();
} )();
