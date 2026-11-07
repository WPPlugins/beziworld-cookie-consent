/**
 * Beziworld Cookie Consent: browser scanner.
 *
 * Loaded for administrators (and optionally for a sample of visitors). It
 * reports what scripts set in the browser, which the server-side crawler
 * cannot see: names of cookies, localStorage and sessionStorage keys,
 * IndexedDB databases and the host names of requested resources. Values,
 * paths and query strings are never sent.
 */
( function ( w, d ) {
	'use strict';

	var U = w.bwccUi;
	if ( ! U || ! U.beacon || w.bwccBeacon ) {
		return;
	}
	w.bwccBeacon = 1;
	var hosts = {};

	/**
	 * Records the host of a resource URL.
	 *
	 * @param {string} url URL.
	 */
	function addHost( url ) {
		try {
			var h = new URL( url, w.location.href ).hostname;
			if ( h ) {
				hosts[ h ] = 1;
			}
		} catch ( e ) {}
	}

	if ( w.performance && w.performance.getEntriesByType ) {
		w.performance.getEntriesByType( 'resource' ).forEach( function ( entry ) {
			addHost( entry.name );
		} );
	}
	if ( w.PerformanceObserver ) {
		try {
			new w.PerformanceObserver( function ( list ) {
				list.getEntries().forEach( function ( entry ) {
					addHost( entry.name );
				} );
			} ).observe( { type: 'resource', buffered: true } );
		} catch ( e ) {}
	}

	/**
	 * Keys of a web storage area.
	 *
	 * @param {string} name localStorage or sessionStorage.
	 * @return {string[]} Keys.
	 */
	function keys( name ) {
		var out = [];
		try {
			var s = w[ name ];
			for ( var i = 0; i < s.length && i < 200; i++ ) {
				out.push( s.key( i ) );
			}
		} catch ( e ) {}
		return out;
	}

	/**
	 * Sends the report.
	 *
	 * @param {string[]} databases IndexedDB names.
	 */
	function send( databases ) {
		var cookies = d.cookie ? d.cookie.split( ';' ).map( function ( c ) {
			return c.split( '=' )[ 0 ].replace( /^\s+|\s+$/g, '' );
		} ).filter( Boolean ) : [];
		var body = {
			page: w.location.pathname,
			cookies: cookies.slice( 0, 200 ),
			local: keys( 'localStorage' ),
			session: keys( 'sessionStorage' ),
			idb: databases.slice( 0, 50 ),
			hosts: Object.keys( hosts ).slice( 0, 200 ),
		};
		var headers = { 'Content-Type': 'application/json' };
		if ( U.nonce ) {
			headers[ 'X-WP-Nonce' ] = U.nonce;
		}
		w.fetch( U.beacon.e, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: headers, body: JSON.stringify( body ) } ).catch( function () {} );
	}

	/**
	 * Collects IndexedDB names, then sends the report.
	 */
	function collect() {
		if ( w.indexedDB && w.indexedDB.databases ) {
			w.indexedDB.databases().then( function ( list ) {
				send( list.map( function ( db ) {
					return db.name;
				} ).filter( Boolean ) );
			} ).catch( function () {
				send( [] );
			} );
		} else {
			send( [] );
		}
	}

	w.setTimeout( collect, 6000 );
	d.addEventListener( 'bwcc:consent', function () {
		w.setTimeout( collect, 5000 );
	} );
}( window, document ) );
