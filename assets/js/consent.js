/**
 * Beziworld Cookie Consent: banner, preference centre and unblocking.
 *
 * Works on top of the head bootstrap (window.bwcc). Resolves the region
 * through the no-cache endpoint, shows the banner variant of the legal
 * preset, records decisions, restores held-back content in the original
 * order, deletes cookies of withdrawn categories and informs Google Consent
 * Mode, the dataLayer, the WP Consent API and the registered adapters.
 *
 * Public API: window.bwcc.getConsent(), setConsent(), open(), onChange(),
 * hasConsent(); DOM events bwcc:ready and bwcc:consent on document.
 */
( function ( w, d ) {
	'use strict';

	var B = w.bwcc;
	var U = w.bwccUi;
	if ( ! B || ! B.head || ! U || B.ui ) {
		return;
	}
	var C = B.config;
	var listeners = [];
	var ran = B.ran;
	var reloadNeeded = false;
	var retryTimer = 0;
	var RETRY = [ 5000, 30000, 120000 ];
	var root;
	var banner;
	var prefs;
	var lastFocus = null;

	/**
	 * Fires a DOM event on the document.
	 *
	 * @param {string} name   Event name.
	 * @param {Object} detail Detail.
	 */
	function emit( name, detail ) {
		var ev;
		try {
			ev = new w.CustomEvent( name, { detail: detail } );
		} catch ( e ) {
			ev = d.createEvent( 'CustomEvent' );
			ev.initCustomEvent( name, false, false, detail );
		}
		d.dispatchEvent( ev );
	}

	/**
	 * Writes a first-party cookie.
	 *
	 * @param {string} name    Name.
	 * @param {string} value   Value.
	 * @param {number} expires Unix time, 0 for a session cookie.
	 */
	function writeCookie( name, value, expires ) {
		var c = name + '=' + value + '; path=/; SameSite=Lax';
		if ( expires ) {
			c += '; expires=' + new Date( expires * 1000 ).toUTCString();
		}
		if ( C.ck.d ) {
			c += '; domain=' + C.ck.d;
		}
		if ( C.ck.s || 'https:' === w.location.protocol ) {
			c += '; Secure';
		}
		d.cookie = c;
	}

	/**
	 * URL-safe base64 of a UTF-8 string.
	 *
	 * @param {string} s String.
	 * @return {string} Encoded.
	 */
	function b64( s ) {
		return w.btoa( unescape( encodeURIComponent( s ) ) ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	}

	/**
	 * Random version 4 UUID.
	 *
	 * @return {string} UUID.
	 */
	function uuid() {
		if ( w.crypto && w.crypto.randomUUID ) {
			return w.crypto.randomUUID();
		}
		var b = new Uint8Array( 16 );
		( w.crypto || w.msCrypto ).getRandomValues( b );
		b[ 6 ] = ( b[ 6 ] & 15 ) | 64;
		b[ 8 ] = ( b[ 8 ] & 63 ) | 128;
		var h = [];
		for ( var i = 0; i < 16; i++ ) {
			h.push( ( b[ i ] + 256 ).toString( 16 ).slice( 1 ) );
		}
		return h.slice( 0, 4 ).join( '' ) + '-' + h.slice( 4, 6 ).join( '' ) + '-' + h.slice( 6, 8 ).join( '' ) + '-' + h.slice( 8, 10 ).join( '' ) + '-' + h.slice( 10 ).join( '' );
	}

	/**
	 * Deletes a cookie on this host and every parent domain.
	 *
	 * @param {string} name Cookie name.
	 */
	function deleteCookie( name ) {
		var parts = w.location.hostname.split( '.' );
		var paths = [ '/', w.location.pathname ];
		var past = '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=';
		for ( var p = 0; p < paths.length; p++ ) {
			d.cookie = name + past + paths[ p ];
			for ( var i = 0; i < parts.length - 1; i++ ) {
				var domain = parts.slice( i ).join( '.' );
				d.cookie = name + past + paths[ p ] + '; domain=' + domain;
				d.cookie = name + past + paths[ p ] + '; domain=.' + domain;
			}
		}
	}

	/**
	 * Names of the cookies currently set.
	 *
	 * @return {string[]} Names.
	 */
	function cookieNames() {
		var out = [];
		var list = d.cookie ? d.cookie.split( ';' ) : [];
		for ( var i = 0; i < list.length; i++ ) {
			var n = list[ i ].split( '=' )[ 0 ].replace( /^\s+|\s+$/g, '' );
			if ( n ) {
				out.push( n );
			}
		}
		return out;
	}

	/**
	 * Whether a name matches a pattern with an optional trailing *.
	 *
	 * @param {string} pattern Pattern.
	 * @param {string} name    Name.
	 * @return {boolean} Result.
	 */
	function nameMatches( pattern, name ) {
		return '*' === pattern.slice( -1 ) ? 0 === name.indexOf( pattern.slice( 0, -1 ) ) : pattern === name;
	}

	/**
	 * Whether a name matches any pattern of the given categories.
	 *
	 * @param {Object}   map  Patterns by category.
	 * @param {string[]} cats Categories.
	 * @param {string}   name Name.
	 * @return {boolean} Result.
	 */
	function belongsTo( map, cats, name ) {
		return cats.some( function ( cat ) {
			return ( ( map && map[ cat ] ) || [] ).some( function ( pattern ) {
				return nameMatches( pattern, name );
			} );
		} );
	}

	/**
	 * Removes cookies and storage keys of categories without consent.
	 *
	 * Names that a necessary service or an allowed category also uses stay.
	 *
	 * @param {string[]} cats Allowed categories.
	 * @param {string[]} gone Categories to clear.
	 */
	function clearCategories( cats, gone ) {
		var keep = [ 'necessary' ].concat( cats );
		cookieNames().forEach( function ( name ) {
			if ( name !== C.ck.n && name !== C.rc && belongsTo( U.ck, gone, name ) && ! belongsTo( U.ck, keep, name ) ) {
				deleteCookie( name );
			}
		} );
		[ 'localStorage', 'sessionStorage' ].forEach( function ( store ) {
			try {
				var s = w[ store ];
				for ( var k = s.length - 1; k >= 0; k-- ) {
					var key = s.key( k );
					if ( belongsTo( U.ls, gone, key ) && ! belongsTo( U.ls, keep, key ) ) {
						s.removeItem( key );
					}
				}
			} catch ( e ) {}
		} );
	}

	/**
	 * Passes a load or error event of a restored script on to the element it
	 * replaced, where the page attached its handlers.
	 *
	 * @param {Element} from Restored script.
	 * @param {Element} to   Held-back script.
	 */
	function forwardEvents( from, to ) {
		[ 'load', 'error' ].forEach( function ( type ) {
			from.addEventListener( type, function () {
				to.dispatchEvent( new w.Event( type ) );
			} );
		} );
	}

	/**
	 * Restores held-back scripts of allowed categories, one after another.
	 *
	 * Scripts without async wait for the previous external script to load,
	 * so the original execution order is kept. Handlers attached to the
	 * held-back element run when its replacement loads or fails.
	 */
	function restoreScripts() {
		var list = d.querySelectorAll( 'script[type="text/plain"][data-bwcc-category]' );
		var todo = [];
		for ( var i = 0; i < list.length; i++ ) {
			if ( B.allowed( list[ i ].getAttribute( 'data-bwcc-category' ) ) && ! list[ i ].bwccDone ) {
				list[ i ].bwccDone = 1;
				todo.push( list[ i ] );
			}
		}
		var next = function () {
			var old = todo.shift();
			if ( ! old ) {
				return;
			}
			var s = d.createElement( 'script' );
			s.bwccOk = 1;
			var attrs = old.attributes;
			for ( var a = 0; a < attrs.length; a++ ) {
				var n = attrs[ a ].name;
				if ( 'type' !== n && 'src' !== n && 'onload' !== n && 'onerror' !== n && 0 !== n.indexOf( 'data-bwcc-' ) ) {
					s.setAttribute( n, attrs[ a ].value );
				}
			}
			if ( old.nonce ) {
				// Browsers hide the attribute, so the value is only available as a property.
				s.nonce = old.nonce;
			}
			var type = old.getAttribute( 'data-bwcc-type' );
			if ( type ) {
				s.setAttribute( 'type', type );
			}
			B.markRan( old.getAttribute( 'data-bwcc-category' ) );
			var src = old.getAttribute( 'src' );
			if ( src ) {
				var wait = ! old.hasAttribute( 'async' );
				s.async = ! wait;
				forwardEvents( s, old );
				if ( wait ) {
					var done = false;
					var go = function () {
						if ( ! done ) {
							done = true;
							next();
						}
					};
					s.addEventListener( 'load', go );
					s.addEventListener( 'error', go );
					w.setTimeout( go, 4000 );
				}
				s.src = src;
				old.parentNode.replaceChild( s, old );
				if ( ! wait ) {
					next();
				}
			} else {
				s.text = old.text;
				old.parentNode.replaceChild( s, old );
				next();
			}
		};
		next();
	}

	/**
	 * Removes executable elements from content inserted after consent.
	 *
	 * Gated content and held iframes are filtered on the server already;
	 * this keeps a modified template override from turning the gate into a
	 * way to run code, because scripts imported from a template would run.
	 *
	 * @param {DocumentFragment} frag Imported template content.
	 * @return {DocumentFragment} The same fragment.
	 */
	function inertContent( frag ) {
		var list = frag.querySelectorAll( 'script,object,embed' );
		for ( var i = 0; i < list.length; i++ ) {
			if ( list[ i ].parentNode ) {
				list[ i ].parentNode.removeChild( list[ i ] );
			}
		}
		return frag;
	}

	/**
	 * Restores iframes, images, stylesheets and gated content of allowed categories.
	 */
	function restoreContent() {
		var ph = d.querySelectorAll( '[data-bwcc-placeholder]' );
		for ( var i = 0; i < ph.length; i++ ) {
			if ( B.allowed( ph[ i ].getAttribute( 'data-bwcc-category' ) ) ) {
				var tpl = ph[ i ].querySelector( 'template' );
				if ( tpl ) {
					var frag = tpl.content ? inertContent( d.importNode( tpl.content, true ) ) : null;
					if ( frag ) {
						var fr = frag.querySelectorAll( 'iframe[data-bwcc-held]' );
						for ( var f = 0; f < fr.length; f++ ) {
							fr[ f ].removeAttribute( 'data-bwcc-held' );
							fr[ f ].bwccOk = 1;
						}
						ph[ i ].parentNode.replaceChild( frag, ph[ i ] );
					}
				}
			}
		}
		var gated = d.querySelectorAll( 'template[data-bwcc-gate]' );
		for ( var g = 0; g < gated.length; g++ ) {
			if ( B.allowed( gated[ g ].getAttribute( 'data-bwcc-category' ) ) && gated[ g ].content ) {
				var box = gated[ g ].parentNode;
				var content = inertContent( d.importNode( gated[ g ].content, true ) );
				var notice = box.querySelector( '[data-bwcc-gate-notice]' );
				if ( notice ) {
					notice.parentNode.removeChild( notice );
				}
				gated[ g ].parentNode.replaceChild( content, gated[ g ] );
			}
		}
		var els = d.querySelectorAll( '[data-bwcc-src],[data-bwcc-href]' );
		for ( var e = 0; e < els.length; e++ ) {
			var el = els[ e ];
			if ( ! B.allowed( el.getAttribute( 'data-bwcc-category' ) ) ) {
				continue;
			}
			el.bwccOk = 1;
			if ( el.hasAttribute( 'data-bwcc-srcset' ) ) {
				el.setAttribute( 'srcset', el.getAttribute( 'data-bwcc-srcset' ) );
				el.removeAttribute( 'data-bwcc-srcset' );
			}
			if ( el.hasAttribute( 'data-bwcc-src' ) ) {
				el.setAttribute( 'src', el.getAttribute( 'data-bwcc-src' ) );
				el.removeAttribute( 'data-bwcc-src' );
			}
			if ( el.hasAttribute( 'data-bwcc-href' ) ) {
				el.setAttribute( 'rel', el.getAttribute( 'data-bwcc-rel' ) || 'stylesheet' );
				el.setAttribute( 'href', el.getAttribute( 'data-bwcc-href' ) );
				el.removeAttribute( 'data-bwcc-href' );
			}
		}
		renderDynamicPlaceholders();
	}

	/**
	 * Wraps iframes held by the head script in a simple placeholder.
	 */
	function renderDynamicPlaceholders() {
		var list = d.querySelectorAll( 'iframe[data-bwcc-src]:not([data-bwcc-wrapped])' );
		for ( var i = 0; i < list.length; i++ ) {
			var fr = list[ i ];
			fr.setAttribute( 'data-bwcc-wrapped', '1' );
			if ( ! U.tpl || ! fr.parentNode ) {
				continue;
			}
			var box = d.createElement( 'div' );
			box.innerHTML = U.tpl;
			var node = box.firstElementChild;
			if ( ! node ) {
				continue;
			}
			node.setAttribute( 'data-bwcc-category', fr.getAttribute( 'data-bwcc-category' ) );
			node.setAttribute( 'data-bwcc-service', fr.getAttribute( 'data-bwcc-service' ) );
			fr.parentNode.insertBefore( node, fr );
			fr.style.display = 'none';
			node.bwccFrame = fr;
		}
		var dyn = d.querySelectorAll( '[data-bwcc-placeholder][data-bwcc-dynamic]' );
		for ( var j = 0; j < dyn.length; j++ ) {
			var p = dyn[ j ];
			if ( p.bwccFrame && B.allowed( p.getAttribute( 'data-bwcc-category' ) ) ) {
				p.bwccFrame.style.display = '';
				p.parentNode.removeChild( p );
			}
		}
	}

	/**
	 * Informs Google, the dataLayer, adapters and the WP Consent API.
	 *
	 * @param {string[]} cats   Allowed categories.
	 * @param {string}   method Decision method.
	 */
	function notify( cats, method ) {
		var has = function ( c ) {
			return cats.indexOf( c ) > -1;
		};
		if ( C.cm.on ) {
			B.gtag( 'consent', 'update', B.signals( cats ) );
			if ( C.cm.red ) {
				B.gtag( 'set', 'ads_data_redaction', ! has( 'marketing' ) );
			}
		}
		w.dataLayer.push( {
			event: 'bwcc_consent_update',
			bwcc_categories: cats.slice(),
			bwcc_method: method,
			bwcc_region: B.state.region,
			bwcc_preset: B.state.preset,
		} );
		var ad = C.ad || {};
		try {
			if ( ad.uet ) {
				w.uetq = w.uetq || [];
				w.uetq.push( 'consent', 'update', { ad_storage: has( 'marketing' ) ? 'granted' : 'denied' } );
			}
			if ( ad.clarity && 'function' === typeof w.clarity ) {
				w.clarity( 'consentv2', { ad_Storage: has( 'marketing' ) ? 'granted' : 'denied', analytics_Storage: has( 'statistics' ) ? 'granted' : 'denied' } );
			}
			if ( ad.meta && 'function' === typeof w.fbq ) {
				w.fbq( 'consent', has( 'marketing' ) ? 'grant' : 'revoke' );
			}
			if ( ad.tiktok && w.ttq ) {
				if ( has( 'marketing' ) && w.ttq.grantConsent ) {
					w.ttq.grantConsent();
				} else if ( ! has( 'marketing' ) && w.ttq.revokeConsent ) {
					w.ttq.revokeConsent();
				}
			}
			if ( ad.matomo ) {
				w._paq = w._paq || [];
				w._paq.push( [ has( 'statistics' ) ? 'setConsentGiven' : 'forgetConsentGiven' ] );
			}
			if ( ad.hotjar && 'function' === typeof w.hj && ! has( 'statistics' ) ) {
				w.hj( 'event', 'bwcc_consent_withdrawn' );
			}
		} catch ( e ) {}
		if ( U.wpca ) {
			w.wp_consent_type = 'in' === B.state.P.m ? 'optin' : 'optout';
			emit( 'wp_consent_type_defined', {} );
			if ( 'function' === typeof w.wp_set_consent ) {
				for ( var cat in U.wpcm ) {
					if ( Object.prototype.hasOwnProperty.call( U.wpcm, cat ) ) {
						for ( var i = 0; i < U.wpcm[ cat ].length; i++ ) {
							w.wp_set_consent( U.wpcm[ cat ][ i ], has( cat ) ? 'allow' : 'deny' );
						}
					}
				}
			}
		}
	}

	/**
	 * Applies a set of categories: restores, withdraws and informs.
	 *
	 * @param {string[]} cats   Allowed categories.
	 * @param {string}   method Method.
	 * @param {boolean}  silent Whether to skip events (initial state).
	 * @param {boolean}  full   Whether to clear every category without consent, not only the withdrawn ones.
	 */
	function apply( cats, method, silent, full ) {
		var prev = B.state.cats.slice();
		B.setCategories( cats );
		var missing = function ( c ) {
			return cats.indexOf( c ) < 0;
		};
		var removed = prev.filter( missing );
		clearCategories( cats, full ? C.cats.filter( missing ) : removed );
		for ( var i = 0; i < removed.length; i++ ) {
			if ( ran[ removed[ i ] ] ) {
				reloadNeeded = true;
			}
		}
		restoreScripts();
		restoreContent();
		if ( ! silent ) {
			notify( cats, method );
			var detail = { categories: cats.slice(), previous: prev, method: method, consent: B.getConsent() };
			emit( 'bwcc:consent', detail );
			for ( var l = 0; l < listeners.length; l++ ) {
				try {
					listeners[ l ]( detail );
				} catch ( e ) {}
			}
		}
	}

	/**
	 * Records a decision: cookie, log and application.
	 *
	 * @param {string[]} cats   Allowed categories.
	 * @param {string}   method Method.
	 */
	function decide( cats, method ) {
		var list = C.req.slice();
		for ( var i = 0; i < cats.length; i++ ) {
			if ( C.cats.indexOf( cats[ i ] ) > -1 && list.indexOf( cats[ i ] ) < 0 ) {
				list.push( cats[ i ] );
			}
		}
		var st = B.state;
		var sh = {};
		for ( var j = 0; j < list.length; j++ ) {
			if ( C.sh[ list[ j ] ] ) {
				sh[ list[ j ] ] = C.sh[ list[ j ] ];
			}
		}
		var consent = {
			id: st.stored && st.stored.id ? st.stored.id : uuid(),
			v: C.v,
			ts: Math.floor( Date.now() / 1000 ),
			cats: list,
			region: st.region,
			preset: st.preset,
			method: method,
			gpc: st.gpc ? 1 : 0,
			sh: sh,
		};
		for ( var a in C.sa || {} ) {
			// A device clock that runs late must not outdate the decision just made.
			consent.ts = Math.max( consent.ts, +C.sa[ a ] || 0 );
		}
		var months = st.P.x;
		var raw = b64( JSON.stringify( consent ) ) + '.';
		writeCookie( C.ck.n, raw, consent.ts + months * 2592000 );
		st.consent = consent;
		st.stored = consent;
		st.decided = true;
		hideBanner();
		apply( list, method, false, true );
		updateId( consent.id );
		send( consent, raw, 0, function () {
			if ( reloadNeeded ) {
				// Scripts of the withdrawn categories may have written their cookies again in the meantime.
				clearCategories( st.cats, C.cats.filter( function ( c ) {
					return st.cats.indexOf( c ) < 0;
				} ) );
				w.location.reload();
			}
		} );
	}

	/**
	 * Sends a decision to the consent endpoint, which logs it and signs the cookie.
	 *
	 * A decision that could not be saved (no connection, server error, too many
	 * requests) is sent again a few times on this page and then on the next
	 * page view, because its cookie stays unsigned. The server recognises a
	 * repeated decision by its age and does not log it twice. When the server
	 * refuses the decision itself, the cookie is marked so it is not sent again.
	 *
	 * @param {Object}   consent Consent.
	 * @param {string}   raw     Unsigned cookie value of the consent.
	 * @param {number}   attempt Number of the attempt on this page; from 1 for a repeated decision.
	 * @param {Function} done    Called once, when finished or after 1.5 seconds.
	 */
	function send( consent, raw, attempt, done ) {
		w.clearTimeout( retryTimer );
		if ( ! w.fetch ) {
			done();
			return;
		}
		var finished = false;
		var finish = function () {
			if ( ! finished ) {
				finished = true;
				w.clearTimeout( timer );
				done();
			}
		};
		var timer = w.setTimeout( finish, 1500 );
		var isCurrent = function () {
			return raw === B.readCookie( C.ck.n );
		};
		var later = function () {
			if ( attempt < RETRY.length && isCurrent() ) {
				w.clearTimeout( retryTimer );
				retryTimer = w.setTimeout( function () {
					if ( isCurrent() ) {
						send( consent, raw, attempt + 1, function () {} );
					}
				}, RETRY[ attempt ] );
			}
		};
		var body = { consent: consent, bv: C.bv, url: w.location.href };
		if ( attempt ) {
			body.age = Math.max( 0, Math.floor( Date.now() / 1000 ) - consent.ts );
		}
		var post = function ( nonce ) {
			var headers = { 'Content-Type': 'application/json' };
			if ( nonce ) {
				headers[ 'X-WP-Nonce' ] = nonce;
			}
			return w.fetch( U.rest, {
				method: 'POST',
				credentials: 'same-origin',
				headers: headers,
				keepalive: true,
				body: JSON.stringify( body ),
			} ).then( function ( r ) {
				if ( 403 === r.status && nonce ) {
					// The nonce of a page left open for long has expired; guests need none.
					U.nonce = '';
					return post( '' );
				}
				return r;
			} );
		};
		post( U.nonce ).then( function ( r ) {
			if ( r.ok ) {
				return r.json().then( function ( data ) {
					if ( data && data.value && isCurrent() ) {
						writeCookie( C.ck.n, data.value, data.expires );
					}
				} );
			}
			if ( r.status >= 400 && r.status < 500 && 408 !== r.status && 425 !== r.status && 429 !== r.status ) {
				if ( isCurrent() ) {
					writeCookie( C.ck.n, raw + '0', consent.ts + B.state.P.x * 2592000 );
				}
				return;
			}
			later();
		} ).then( finish, function () {
			later();
			finish();
		} );
	}

	/**
	 * Sends the stored decision again when it was never confirmed by the server.
	 */
	function resend() {
		var raw = B.readCookie( C.ck.n );
		var consent = B.state.consent;
		if ( consent && '.' === raw.slice( -1 ) ) {
			send( consent, raw, 1, function () {} );
		}
	}

	/**
	 * Shows the consent ID in the preference centre.
	 *
	 * @param {string} id Consent ID.
	 */
	function updateId( id ) {
		var decl = d.querySelectorAll( '[data-bwcc-declaration-id]' );
		for ( var i = 0; i < decl.length && id; i++ ) {
			decl[ i ].querySelector( 'code' ).textContent = id;
			decl[ i ].hidden = false;
		}
		if ( ! prefs ) {
			return;
		}
		var wrap = prefs.querySelector( '[data-bwcc-id-wrap]' );
		var code = prefs.querySelector( '[data-bwcc-id]' );
		if ( wrap && code && id ) {
			code.textContent = id;
			wrap.hidden = false;
		}
	}

	/**
	 * Shows the parts of the banner that belong to the legal model.
	 */
	function prepareBanner() {
		var st = B.state;
		var P = st.P;
		root.setAttribute( 'data-bwcc-model', P.m );
		var blocks = root.querySelectorAll( '[data-bwcc-model-text]' );
		for ( var i = 0; i < blocks.length; i++ ) {
			blocks[ i ].hidden = blocks[ i ].getAttribute( 'data-bwcc-model-text' ) !== P.m;
		}
		var show = function ( sel, on ) {
			var list = root.querySelectorAll( sel );
			for ( var j = 0; j < list.length; j++ ) {
				list[ j ].hidden = ! on;
			}
		};
		show( '[data-bwcc-action="reject"]', 'in' === P.m || ( P.r && 'notice' !== P.m ) );
		show( '[data-bwcc-action="accept"]', 'notice' !== P.m );
		show( '[data-bwcc-action="ok"]', 'notice' === P.m );
		show( '[data-bwcc-action="optout"]', 'out' === P.m );
		show( '[data-bwcc-gpc]', st.gpc && 'ignore' !== P.g );
		show( '[data-bwcc-gpc="optin"]', st.gpc && 'reject_marketing' === P.g && !! C.gpcm );
		show( '[data-bwcc-gpc="optout"]', st.gpc && 'optout' === P.g );
		var choices = d.querySelectorAll( '[data-bwcc-choices]' );
		for ( var k = 0; k < choices.length; k++ ) {
			choices[ k ].hidden = ! P.pc;
		}
	}

	/**
	 * Whether the visitor is a search engine crawler.
	 *
	 * @return {boolean} Result.
	 */
	function isBot() {
		return /bot\b|crawl|spider|slurp|bingpreview|mediapartners|facebookexternalhit|embedly|duckduckgo|yandex|baidu|semrush|ahrefs/i.test( w.navigator.userAgent || '' );
	}

	/**
	 * Shows the banner.
	 */
	function showBanner() {
		if ( ! banner ) {
			return;
		}
		prepareBanner();
		root.hidden = false;
		if ( 'modal' === U.layout && banner.showModal ) {
			if ( ! banner.open ) {
				banner.showModal();
			}
			if ( U.lock ) {
				d.documentElement.classList.add( 'bwcc-lock' );
			}
		} else if ( banner.show ) {
			if ( ! banner.open ) {
				banner.show();
			}
		} else {
			banner.setAttribute( 'open', '' );
		}
		root.classList.add( 'bwcc--visible' );
		w.requestAnimationFrame( function () {
			d.documentElement.style.setProperty( '--bwcc-banner-h', banner.offsetHeight + 'px' );
			d.documentElement.classList.add( 'bwcc-has-banner' );
		} );
	}

	/**
	 * Hides the banner.
	 */
	function hideBanner() {
		if ( banner && banner.open ) {
			banner.close();
		}
		if ( banner ) {
			banner.removeAttribute( 'open' );
		}
		d.documentElement.classList.remove( 'bwcc-has-banner', 'bwcc-lock' );
	}

	/**
	 * Opens the preference centre.
	 *
	 * @param {string} focusCat Category whose switch receives focus.
	 */
	function openPrefs( focusCat ) {
		if ( ! prefs ) {
			return;
		}
		lastFocus = d.activeElement;
		root.hidden = false;
		var boxes = prefs.querySelectorAll( 'input[data-bwcc-cat]' );
		for ( var i = 0; i < boxes.length; i++ ) {
			var cat = boxes[ i ].getAttribute( 'data-bwcc-cat' );
			boxes[ i ].checked = 'necessary' === cat || B.state.cats.indexOf( cat ) > -1;
		}
		prepareBanner();
		if ( banner && banner.open ) {
			hideBanner();
		}
		if ( prefs.showModal ) {
			prefs.showModal();
		} else {
			prefs.setAttribute( 'open', '' );
		}
		var target = focusCat ? prefs.querySelector( 'input[data-bwcc-cat="' + focusCat + '"]' ) : null;
		( target || prefs.querySelector( '.bwcc-prefs__title' ) || prefs ).focus();
	}

	/**
	 * Closes the preference centre.
	 */
	function closePrefs() {
		if ( prefs && prefs.open ) {
			prefs.close();
		}
		if ( ! B.state.decided ) {
			showBanner();
		}
		if ( lastFocus && lastFocus.focus ) {
			lastFocus.focus();
		}
	}

	/**
	 * Categories selected in the preference centre.
	 *
	 * @return {string[]} Categories.
	 */
	function selected() {
		var out = [];
		var boxes = prefs.querySelectorAll( 'input[data-bwcc-cat]' );
		for ( var i = 0; i < boxes.length; i++ ) {
			if ( boxes[ i ].checked ) {
				out.push( boxes[ i ].getAttribute( 'data-bwcc-cat' ) );
			}
		}
		return out;
	}

	/**
	 * Every optional category.
	 *
	 * @return {string[]} Categories.
	 */
	function all() {
		return C.cats.slice();
	}

	/**
	 * Categories after an opt-out of sale, sharing and targeted advertising.
	 *
	 * @return {string[]} Categories.
	 */
	function withoutMarketing() {
		return B.state.cats.filter( function ( c ) {
			return 'marketing' !== c;
		} );
	}

	/**
	 * Handles clicks on banner, preference centre, placeholder and links.
	 *
	 * @param {Event} e Click event.
	 */
	function onClick( e ) {
		var t = e.target && e.target.closest ? e.target.closest( '[data-bwcc-action],[data-bwcc-open],[data-bwcc-load],a[href="#bwcc-settings"],.bwcc-open-settings,[data-bwcc-choices]' ) : null;
		if ( ! t ) {
			return;
		}
		var action = t.getAttribute( 'data-bwcc-action' );
		if ( t.hasAttribute( 'data-bwcc-load' ) ) {
			var box = t.closest( '[data-bwcc-category]' );
			var cats = B.state.cats.concat( ( box ? box.getAttribute( 'data-bwcc-category' ) : '' ).split( ' ' ).slice( 0, 1 ) );
			decide( cats, 'placeholder' );
			return;
		}
		if ( t.hasAttribute( 'data-bwcc-choices' ) ) {
			e.preventDefault();
			openPrefs( 'marketing' );
			return;
		}
		if ( ! action ) {
			e.preventDefault();
			openPrefs();
			return;
		}
		e.preventDefault();
		switch ( action ) {
			case 'accept':
				decide( all(), 'accept_all' );
				closeIfOpen();
				break;
			case 'reject':
				decide( C.req.slice(), 'reject_all' );
				closeIfOpen();
				break;
			case 'ok':
				decide( B.state.cats.slice(), 'implicit' );
				break;
			case 'optout':
				decide( withoutMarketing(), 'reject_all' );
				closeIfOpen();
				break;
			case 'close':
				if ( B.state.P.cr ) {
					decide( C.req.slice(), 'close' );
				} else {
					hideBanner();
				}
				break;
			case 'settings':
				openPrefs();
				break;
			case 'save':
				decide( selected(), 'custom' );
				closeIfOpen();
				break;
			case 'prefs-close':
				closePrefs();
				break;
		}
	}

	/**
	 * Closes the preference centre after a decision and keeps the keyboard
	 * focus on the page: on the element that opened it, or on the button that
	 * reopens the settings when that element is gone or hidden.
	 */
	function closeIfOpen() {
		var inPrefs = prefs && prefs.open;
		if ( inPrefs ) {
			prefs.close();
		}
		var back = inPrefs ? lastFocus : null;
		var usable = back && back.focus && back !== d.body && ( ! root || ! root.contains( back ) );
		var target = usable ? back : d.getElementById( 'bwcc-reopen' );
		if ( target && target.focus ) {
			target.focus();
		}
	}

	/**
	 * Resolves the region through the endpoint, at most once per session.
	 *
	 * @param {Function} done Called with whether the preset changed.
	 */
	function resolveRegion( done ) {
		if ( 'browser' !== C.geo.m || B.readCookie( C.rc ) || ! w.fetch ) {
			done( false );
			return;
		}
		var finished = false;
		var end = function ( changed ) {
			if ( ! finished ) {
				finished = true;
				done( changed );
			}
		};
		w.setTimeout( function () {
			end( false );
		}, 1500 );
		w.fetch( C.geo.u, { credentials: 'same-origin', cache: 'no-store' } ).then( function ( r ) {
			return r.ok ? r.json() : null;
		} ).then( function ( data ) {
			var code = data && data.region ? String( data.region ) : 'XX';
			if ( ! B.readCookie( C.rc ) ) {
				writeCookie( C.rc, code, 0 );
			}
			var before = B.state.preset;
			B.evaluate();
			end( before !== B.state.preset );
		} ).catch( function () {
			end( false );
		} );
	}

	/**
	 * Runs the queued API calls made before this script loaded.
	 */
	function flushQueue() {
		var q = B.queue.splice( 0 );
		for ( var i = 0; i < q.length; i++ ) {
			var call = q[ i ];
			if ( B[ call[ 0 ] ] ) {
				B[ call[ 0 ] ].apply( B, call.slice( 1 ) );
			}
		}
	}

	/**
	 * Starts the interface once the DOM is ready.
	 */
	function start() {
		root = d.getElementById( 'bwcc' );
		banner = d.getElementById( 'bwcc-banner' );
		prefs = d.getElementById( 'bwcc-prefs' );
		if ( root && d.body.firstChild !== root ) {
			// The banner comes first in the tab order.
			d.body.insertBefore( root, d.body.firstChild );
		}
		var tpl = d.getElementById( 'bwcc-placeholder-tpl' );
		U.tpl = tpl ? tpl.innerHTML : '';
		d.addEventListener( 'click', onClick );
		if ( prefs ) {
			prefs.addEventListener( 'cancel', function ( e ) {
				e.preventDefault();
				closePrefs();
			} );
		}
		if ( banner ) {
			banner.addEventListener( 'cancel', function ( e ) {
				e.preventDefault();
			} );
		}
		if ( B.state.consent ) {
			updateId( B.state.consent.id );
		}
		renderDynamicPlaceholders();
		resolveRegion( function ( changed ) {
			var st = B.state;
			if ( changed && ! st.decided ) {
				apply( st.cats, 'implicit', false );
			} else if ( ! st.decided ) {
				apply( st.cats, 'implicit', true );
			}
			if ( st.decided ) {
				apply( st.cats, 'stored', true );
				resend();
				if ( U.wpca ) {
					notify( st.cats, 'stored' );
				}
			} else if ( ! ( U.bots && isBot() ) ) {
				showBanner();
			}
			var reopen = d.getElementById( 'bwcc-reopen' );
			if ( reopen ) {
				reopen.hidden = false;
			}
			prepareBanner();
			B.ui = 1;
			flushQueue();
			emit( 'bwcc:ready', B.getConsent() );
			if ( U.beacon && ( U.beacon.a || Math.random() * 100 < U.beacon.pc ) ) {
				var s = d.createElement( 'script' );
				s.bwccOk = 1;
				s.src = U.beacon.u;
				s.async = true;
				d.body.appendChild( s );
			}
		} );
	}

	B.open = function ( cat ) {
		openPrefs( cat );
	};
	B.showBanner = showBanner;
	B.setConsent = function ( cats, method ) {
		if ( cats && ! Array.isArray( cats ) ) {
			var list = [];
			for ( var k in cats ) {
				if ( cats[ k ] ) {
					list.push( k );
				}
			}
			cats = list;
		}
		decide( cats || [], method || 'api' );
	};
	B.acceptAll = function () {
		decide( all(), 'accept_all' );
	};
	B.rejectAll = function () {
		decide( C.req.slice(), 'reject_all' );
	};
	B.onChange = function ( fn ) {
		if ( 'function' === typeof fn ) {
			listeners.push( fn );
		}
		return function () {
			listeners = listeners.filter( function ( f ) {
				return f !== fn;
			} );
		};
	};

	if ( 'loading' === d.readyState ) {
		d.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}( window, document ) );
