import json,re,sys
import os; HERE=os.path.dirname(os.path.abspath(__file__)); sys.path.insert(0,HERE)
from dict_app import APP
from dict_hd import HD, PATTERNS
D={}
D.update(APP); D.update(HD)
norm=lambda s: s.replace('\u00ad','')
D={norm(k):v for k,v in D.items()}
# mönster -> [regex-källa, mall]
pats=[]
for rx,tpl in PATTERNS:
    t=re.sub(r'\{t:(\d)\}',r'$t\1',tpl)
    t=re.sub(r'\{(\d)\}',r'$\1',t)
    pats.append([rx,t])
head='''/* NIPT-patientsidan på norsk (bokmål). Laddas bara när beställningen är norsk (status.market === 'NO').
   GENERERAD FIL (tools/i18n-nb/gen.py). Ändra ordlistorna dict_app.py / dict_hd.py och kör: python3 tools/i18n-nb/gen.py
   Visningsöversättning enbart: lagrade värden (t.ex. hälsodeklarationens svarsalternativ) är fortfarande de svenska
   strängarna – <option value>, radio value och dylikt ändras aldrig, bara den synliga texten. */
(function () {
    'use strict';
    if ( window.MBP_NB ) return;
    const DICT = '''
body='''
    const PATTERNS = '''
tail='''
    const KEYS_SUB = Object.keys( DICT ).filter( k => k.length >= 12 ).sort( ( a, b ) => b.length - a.length );
    const PAT = PATTERNS.map( p => [ new RegExp( p[0] ), p[1] ] );
    const SHY = /\\u00ad/g;
    const seen = new WeakMap();

    function lookup( s ) {
        return Object.prototype.hasOwnProperty.call( DICT, s ) ? DICT[ s ] : null;
    }

    // Mjuka bindestreck som den svenska sidan sätter i långa ord (så de bryts på smala skärmar) sätts även i de norska orden.
    const SHY_WORDS = [ [ 'Helseerklæring', 'Helse\u00ADerklæring' ], [ 'Prøvetaking', 'Prøve\u00ADtaking' ], [ 'Prøvesvar', 'Prøve\u00ADsvar' ] ];
    function tr( raw ) {
        const hadShy = raw != null && String( raw ).indexOf( '\u00ad' ) !== -1;
        const t = tr0( raw );
        if ( ! hadShy || t === raw ) return t;
        return SHY_WORDS.reduce( ( s, w ) => s.split( w[ 0 ] ).join( w[ 1 ] ), String( t ) );
    }
    function tr0( raw ) {
        if ( raw == null ) return raw;
        const s0 = String( raw ).replace( SHY, '' );
        if ( ! s0.trim() ) return raw;
        const lead = s0.match( /^\\s*/ )[ 0 ];
        const trail = s0.match( /\\s*$/ )[ 0 ];
        const s = s0.trim();

        let r = lookup( s );
        if ( r !== null ) return lead + r + trail;
        // dekorationer runt texten: "⚠ ", "🔒 ", "✕ ", " *", " ↓", " →"
        const m = s.match( /^([^\\p{L}\\p{N}"«]*)(.*?)(\\s*[*↓→]+)?$/su );
        if ( m && m[ 2 ] ) {
            r = lookup( m[ 2 ] );
            if ( r !== null ) return lead + m[ 1 ] + r + ( m[ 3 ] || '' ) + trail;
        }
        for ( let i = 0; i < PAT.length; i++ ) {
            const mm = s.match( PAT[ i ][ 0 ] );
            if ( mm ) {
                const out = PAT[ i ][ 1 ].replace( /\\$t(\\d)|\\$(\\d)/g, ( _, a, b ) => {
                    if ( a ) { const v = mm[ +a ]; const t = tr( v ); return t; }
                    return mm[ +b ];
                } );
                return lead + out + trail;
            }
        }
        // längre texter: byt ut kända fraser inuti (t.ex. fras + dynamiskt datum)
        let out = s, changed = false;
        for ( let i = 0; i < KEYS_SUB.length; i++ ) {
            const k = KEYS_SUB[ i ];
            if ( out.indexOf( k ) !== -1 ) { out = out.split( k ).join( DICT[ k ] ); changed = true; }
        }
        return changed ? lead + out + trail : raw;
    }

    const ATTRS = [ 'placeholder', 'title', 'aria-label', 'alt' ];
    const SKIP = { SCRIPT: 1, STYLE: 1, TEXTAREA: 1 };

    function textNode( n ) {
        const v = n.nodeValue;
        if ( seen.get( n ) === v ) return;
        const t = tr( v );
        if ( t !== v ) n.nodeValue = t;
        seen.set( n, n.nodeValue );
    }
    function elementAttrs( e ) {
        for ( let i = 0; i < ATTRS.length; i++ ) {
            const a = e.getAttribute && e.getAttribute( ATTRS[ i ] );
            if ( a ) { const t = tr( a ); if ( t !== a ) e.setAttribute( ATTRS[ i ], t ); }
        }
    }
    // Patientens och läkarens egna meddelanden är fri text och får aldrig översättas/ändras.
    function skipped( n ) {
        const e = n.nodeType === 1 ? n : n.parentElement;
        return !! ( e && e.closest && e.closest( '.mbp-nipt-msg-bubble, [data-nb-skip]' ) );
    }
    function walk( root ) {
        if ( skipped( root ) ) return;
        if ( root.nodeType === 3 ) { if ( ! ( root.parentNode && SKIP[ root.parentNode.nodeName ] ) ) textNode( root ); return; }
        if ( root.nodeType !== 1 ) return;
        elementAttrs( root ); // även på t.ex. textarea (placeholder, aria-label)
        if ( SKIP[ root.nodeName ] ) return;
        for ( let c = root.firstChild; c; c = c.nextSibling ) walk( c );
    }

    let obs = null;
    function start( root ) {
        document.documentElement.setAttribute( 'lang', 'nb' );
        document.title = tr( document.title );
        walk( root );
        if ( obs ) obs.disconnect();
        obs = new MutationObserver( muts => {
            obs.disconnect();
            try {
                muts.forEach( m => {
                    if ( m.type === 'characterData' ) walk( m.target );
                    else if ( m.type === 'attributes' ) { if ( ! skipped( m.target ) ) elementAttrs( m.target ); }
                    else m.addedNodes.forEach( walk );
                } );
            } finally { observe( root ); }
        } );
        observe( root );
    }
    function observe( root ) {
        obs.observe( root, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS } );
    }

    window.MBP_NB = {
        tr: tr,
        start: start,
        locale: 'nb-NO',
        days: [ 'søn', 'man', 'tir', 'ons', 'tor', 'fre', 'lør' ],
        months: [ 'jan', 'feb', 'mars', 'apr', 'mai', 'juni', 'juli', 'aug', 'sep', 'okt', 'nov', 'des' ],
        pnrRe: /^\\d{11}$/,
    };
})();
'''
js=head+json.dumps(D,ensure_ascii=False,indent=1)+';\n'+body+json.dumps(pats,ensure_ascii=False,indent=1)+';\n'+tail
open(sys.argv[1] if len(sys.argv)>1 else os.path.join(HERE,'..','..','wordpress-plugin','niptonline-checkout','assets','nipt-nb.js'),'w',encoding='utf8').write(js)
print(len(D),'entries',len(js),'bytes')
