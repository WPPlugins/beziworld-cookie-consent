/**
 * Beziworld Cookie Consent: head bootstrap.
 *
 * Printed inline as the first script of the head, right after the
 * configuration (window.bwccConfig). It reads the stored consent, resolves
 * the legal preset for the known region (the strictest one while the region
 * is unknown), sends the Google Consent Mode default before any tag loads and
 * holds back scripts and iframes that other scripts inject before consent.
 *
 * The user interface and the unblocking live in consent.js.
 */
( function ( w, d ) {
	'use strict';

	var C = w.bwccConfig;
	if ( ! C || ( w.bwcc && w.bwcc.head ) ) {
		return;
	}
	var nav = w.navigator || {};
	var EXEC = /^(|text\/javascript|application\/javascript|module|text\/ecmascript|application\/ecmascript|application\/x-javascript)$/i;

	/**
	 * Reads a cookie by name.
	 *
	 * @param {string} name Cookie name.
	 * @return {string} Value or an empty string.
	 */
	function readCookie( name ) {
		var parts = ( '; ' + d.cookie ).split( '; ' + name + '=' );
		return parts.length > 1 ? parts.pop().split( ';' )[ 0 ] : '';
	}

	/**
	 * Decodes the payload of the consent cookie (base64url JSON before the dot).
	 *
	 * @param {string} raw Cookie value.
	 * @return {Object|null} Consent.
	 */
	function parseConsent( raw ) {
		try {
			var s = decodeURIComponent( raw ).split( '.' )[ 0 ].replace( /-/g, '+' ).replace( /_/g, '/' );
			while ( s.length % 4 ) {
				s += '=';
			}
			var c = JSON.parse( decodeURIComponent( escape( w.atob( s ) ) ) );
			return c && c.id && c.cats ? c : null;
		} catch ( e ) {
			return null;
		}
	}

	var gpc = nav.globalPrivacyControl === true || nav.globalPrivacyControl === '1' || nav.globalPrivacyControl === 1;

	/**
	 * Region code: from the page (server mode) or the region cookie.
	 *
	 * @return {string} Code or an empty string.
	 */
	function regionCode() {
		var r = 'server' === C.geo.m ? C.geo.r || '' : readCookie( C.rc );
		return /^[A-Z]{2}(-[A-Z0-9]{1,3})?$/.test( r ) && 'XX' !== r ? r : '';
	}

	/**
	 * Preset id for a region; never weaker than the device time zone suggests.
	 *
	 * @param {string} code Region code.
	 * @return {string} Preset id.
	 */
	function presetFor( code ) {
		if ( 'off' === C.geo.m ) {
			return C.p[ C.geo.d ] ? C.geo.d : C.fb;
		}
		var id = code ? C.map[ code ] || C.map[ code.slice( 0, 2 ) ] || '' : '';
		if ( ! id || ! C.p[ id ] ) {
			return C.fb;
		}
		if ( C.tz && C.p[ C.tzp ] && C.p[ id ].s < C.p[ C.tzp ].s ) {
			try {
				if ( /^(Europe\/|Atlantic\/(Reykjavik|Faroe|Faeroe|Canary|Madeira|Azores)$)/.test( Intl.DateTimeFormat().resolvedOptions().timeZone || '' ) ) {
					id = C.tzp;
				}
			} catch ( e ) {}
		}
		return id;
	}

	/**
	 * Whether GPC switches marketing off in a preset.
	 *
	 * @param {Object} P Preset.
	 * @return {boolean} Result.
	 */
	function gpcOff( P ) {
		return gpc && ( 'optout' === P.g || ( 'reject_marketing' === P.g && C.gpcm ) );
	}

	/**
	 * Categories that run before a decision in a preset.
	 *
	 * @param {Object} P Preset.
	 * @return {string[]} Categories.
	 */
	function defaults( P ) {
		var cats = C.req.slice();
		for ( var i = 0; i < P.oo.length; i++ ) {
			if ( ! ( 'marketing' === P.oo[ i ] && gpcOff( P ) ) ) {
				cats.push( P.oo[ i ] );
			}
		}
		return cats;
	}

	/**
	 * Whether a stored consent is still valid.
	 *
	 * @param {Object} s Consent.
	 * @param {Object} P Current preset.
	 * @return {boolean} Result.
	 */
	function isValid( s, P ) {
		// A page from a page cache may carry an older version or list than the consent itself.
		if ( ! s || +s.v < +C.v ) {
			return false;
		}
		var months = Math.min( P.x, ( C.p[ s.preset ] || P ).x );
		if ( ( +s.ts + months * 2592000 ) * 1000 < Date.now() ) {
			return false;
		}
		if ( C.rn ) {
			for ( var i = 0; i < s.cats.length; i++ ) {
				var c = s.cats[ i ];
				if ( 'necessary' !== c && C.sa && +s.ts < +( C.sa[ c ] || 0 ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Current state: region, preset, stored consent and allowed categories.
	 *
	 * @return {Object} State.
	 */
	function evaluate() {
		var code = regionCode();
		var pid = presetFor( code );
		var P = C.p[ pid ];
		var stored = parseConsent( readCookie( C.ck.n ) );
		var valid = isValid( stored, P );
		return {
			region: code,
			preset: pid,
			P: P,
			consent: valid ? stored : null,
			stored: stored,
			decided: valid,
			cats: valid ? stored.cats.slice() : defaults( P ),
			gpc: gpc,
		};
	}

	var state = evaluate();

	/**
	 * Whether any of space-separated categories is allowed.
	 *
	 * @param {string} cats Categories.
	 * @return {boolean} Result.
	 */
	function allowed( cats ) {
		var list = String( cats || '' ).split( ' ' );
		for ( var i = 0; i < list.length; i++ ) {
			if ( 'necessary' === list[ i ] || state.cats.indexOf( list[ i ] ) > -1 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Google Consent Mode signals for categories.
	 *
	 * @param {string[]} cats Categories.
	 * @return {Object} Signals.
	 */
	function signals( cats ) {
		var out = {};
		for ( var k in C.cm.map ) {
			if ( Object.prototype.hasOwnProperty.call( C.cm.map, k ) ) {
				var list = C.cm.map[ k ];
				var ok = 'security_storage' === k;
				for ( var i = 0; i < list.length; i++ ) {
					if ( cats.indexOf( list[ i ] ) > -1 ) {
						ok = true;
					}
				}
				out[ k ] = ok ? 'granted' : 'denied';
			}
		}
		return out;
	}

	w.dataLayer = w.dataLayer || [];
	var gtag = function () {
		w.dataLayer.push( arguments );
	};
	if ( 'function' !== typeof w.gtag ) {
		w.gtag = gtag;
	}

	if ( C.cm.on ) {
		if ( ! state.decided && ! state.region && C.cm.rd && 'off' !== C.geo.m ) {
			// Region-specific defaults let Google apply opt-out defaults only where they are lawful.
			var byPreset = {};
			for ( var code in C.map ) {
				if ( Object.prototype.hasOwnProperty.call( C.map, code ) ) {
					( byPreset[ C.map[ code ] ] = byPreset[ C.map[ code ] ] || [] ).push( code );
				}
			}
			for ( var pid in byPreset ) {
				if ( C.p[ pid ] && C.p[ pid ].oo.length ) {
					var regional = signals( defaults( C.p[ pid ] ) );
					regional.region = byPreset[ pid ];
					regional.wait_for_update = C.cm.w;
					gtag( 'consent', 'default', regional );
				}
			}
		}
		var base = signals( state.cats );
		if ( ! state.decided ) {
			base.wait_for_update = C.cm.w;
		}
		gtag( 'consent', 'default', base );
		if ( C.cm.red ) {
			gtag( 'set', 'ads_data_redaction', state.cats.indexOf( 'marketing' ) < 0 );
		}
		if ( C.cm.pt ) {
			gtag( 'set', 'url_passthrough', true );
		}
	}
	w.dataLayer.push( {
		event: 'bwcc_consent_default',
		bwcc_categories: state.cats.slice(),
		bwcc_region: state.region,
		bwcc_preset: state.preset,
		bwcc_decided: state.decided,
	} );

	if ( C.ad ) {
		if ( C.ad.uet ) {
			w.uetq = w.uetq || [];
			w.uetq.push( 'consent', 'default', { ad_storage: allowed( 'marketing' ) ? 'granted' : 'denied' } );
		}
		if ( C.ad.matomo ) {
			w._paq = w._paq || [];
			w._paq.push( [ 'requireConsent' ] );
			if ( allowed( 'statistics' ) ) {
				w._paq.push( [ 'setConsentGiven' ] );
			}
		}
	}

	/**
	 * Whether a URL matches a pattern (same rules as the PHP Url::matches()).
	 *
	 * @param {string} url     URL.
	 * @param {string} pattern Pattern.
	 * @return {boolean} Result.
	 */
	function matches( url, pattern ) {
		if ( ! pattern ) {
			return false;
		}
		if ( '~' === pattern.charAt( 0 ) ) {
			try {
				return new RegExp( pattern.slice( 1 ), 'i' ).test( url );
			} catch ( e ) {
				return false;
			}
		}
		var a = d.createElement( 'a' );
		a.href = url;
		var host = ( a.hostname || '' ).toLowerCase();
		var tail = ( a.pathname.charAt( 0 ) === '/' ? a.pathname : '/' + a.pathname ) + ( a.search || '' );
		if ( '/' === pattern.charAt( 0 ) ) {
			return a.pathname.toLowerCase().indexOf( pattern.toLowerCase() ) > -1;
		}
		var slash = pattern.indexOf( '/' );
		var ph = ( slash < 0 ? pattern : pattern.slice( 0, slash ) ).toLowerCase();
		var pp = slash < 0 ? '' : pattern.slice( slash );
		if ( host !== ph && host.slice( -ph.length - 1 ) !== '.' + ph ) {
			return false;
		}
		return ! pp || 0 === tail.toLowerCase().indexOf( pp.toLowerCase() );
	}

	/**
	 * Whether a URL belongs to the site.
	 *
	 * @param {string} url URL.
	 * @return {boolean} Result.
	 */
	function firstParty( url ) {
		var a = d.createElement( 'a' );
		a.href = url;
		var host = ( a.hostname || '' ).toLowerCase();
		if ( ! host || host === w.location.hostname ) {
			return true;
		}
		for ( var i = 0; i < C.fp.length; i++ ) {
			if ( host === C.fp[ i ] || host.slice( -C.fp[ i ].length - 1 ) === '.' + C.fp[ i ] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Rule for a URL: the longest matching pattern wins.
	 *
	 * @param {string} url URL.
	 * @return {Object|null} Rule with c (categories) and s (service), or null.
	 */
	function ruleForUrl( url ) {
		if ( ! url || /^(data|blob|about|javascript):/i.test( url ) ) {
			return null;
		}
		var best = null;
		var len = 0;
		for ( var i = 0; i < C.rules.length; i++ ) {
			var h = C.rules[ i ].h || [];
			for ( var j = 0; j < h.length; j++ ) {
				if ( h[ j ].length > len && matches( url, h[ j ] ) ) {
					best = C.rules[ i ];
					len = h[ j ].length;
				}
			}
		}
		if ( best ) {
			return 'necessary' === best.c ? null : best;
		}
		return C.st && ! firstParty( url ) ? { c: 'marketing', s: 'unknown', e: 'generic' } : null;
	}

	/**
	 * Rule for an inline script.
	 *
	 * @param {string} code Script text.
	 * @return {Object|null} Rule.
	 */
	function ruleForInline( code ) {
		if ( ! code ) {
			return null;
		}
		for ( var i = 0; i < C.rules.length; i++ ) {
			var list = C.rules[ i ].i || [];
			for ( var j = 0; j < list.length; j++ ) {
				var p = list[ j ];
				var hit = false;
				if ( '~' === p.charAt( 0 ) ) {
					try {
						hit = new RegExp( p.slice( 1 ) ).test( code );
					} catch ( e ) {}
				} else {
					hit = code.indexOf( p ) > -1;
				}
				if ( hit ) {
					return C.rules[ i ];
				}
			}
		}
		return null;
	}

	var held = [];
	var ran = {};

	/**
	 * Remembers the categories of a script that is running, so that a later
	 * withdrawal of any of them reloads the page.
	 *
	 * @param {string} cats Space-separated categories.
	 */
	function markRan( cats ) {
		String( cats || '' ).split( ' ' ).forEach( function ( cat ) {
			if ( cat ) {
				ran[ cat ] = 1;
			}
		} );
	}

	/**
	 * Holds back a script or iframe that is about to be inserted.
	 *
	 * @param {Element} el Element.
	 */
	function hold( el ) {
		if ( ! el || 1 !== el.nodeType || el.bwccOk || el.hasAttribute( 'data-bwcc-ignore' ) ) {
			return;
		}
		var tag = el.tagName;
		var rule = null;
		if ( 'SCRIPT' === tag ) {
			var type = el.getAttribute( 'type' ) || '';
			if ( el.hasAttribute( 'data-bwcc-category' ) || ! EXEC.test( type ) || ( el.id && 0 === el.id.indexOf( 'bwcc-' ) ) ) {
				return;
			}
			var src = el.getAttribute( 'src' );
			rule = src ? ruleForUrl( src ) : ruleForInline( el.text );
			if ( rule && ! allowed( rule.c ) ) {
				if ( type ) {
					el.setAttribute( 'data-bwcc-type', type );
				}
				el.setAttribute( 'type', 'text/plain' );
				el.setAttribute( 'data-bwcc-category', rule.c );
				el.setAttribute( 'data-bwcc-service', rule.s );
				held.push( el );
			} else if ( rule ) {
				markRan( rule.c );
			}
		} else if ( 'IFRAME' === tag ) {
			var isrc = el.getAttribute( 'src' );
			rule = isrc ? ruleForUrl( isrc ) : null;
			if ( rule && ! allowed( rule.c ) ) {
				el.setAttribute( 'data-bwcc-src', isrc );
				el.setAttribute( 'data-bwcc-category', rule.c );
				el.setAttribute( 'data-bwcc-service', rule.s );
				el.removeAttribute( 'src' );
				held.push( el );
			}
		}
	}

	/**
	 * Holds back scripts and iframes inside a node about to be inserted.
	 *
	 * @param {Node} node Node.
	 */
	function holdTree( node ) {
		if ( ! node ) {
			return;
		}
		if ( 1 === node.nodeType && ( 'SCRIPT' === node.tagName || 'IFRAME' === node.tagName ) ) {
			hold( node );
		} else if ( ( 1 === node.nodeType || 11 === node.nodeType ) && node.querySelectorAll ) {
			var list = node.querySelectorAll( 'script,iframe' );
			for ( var i = 0; i < list.length; i++ ) {
				hold( list[ i ] );
			}
		}
	}

	if ( C.dyn && C.rules.length ) {
		var NP = w.Node && w.Node.prototype;
		var EP = w.Element && w.Element.prototype;
		var wrap = function ( proto, name, argIndex ) {
			var original = proto && proto[ name ];
			if ( 'function' !== typeof original ) {
				return;
			}
			proto[ name ] = function () {
				for ( var i = argIndex; i < arguments.length; i++ ) {
					holdTree( arguments[ i ] );
				}
				return original.apply( this, arguments );
			};
		};
		wrap( NP, 'appendChild', 0 );
		wrap( NP, 'insertBefore', 0 );
		wrap( NP, 'replaceChild', 0 );
		wrap( EP, 'append', 0 );
		wrap( EP, 'prepend', 0 );
		wrap( EP, 'before', 0 );
		wrap( EP, 'after', 0 );
		wrap( EP, 'replaceWith', 0 );
		wrap( EP, 'insertAdjacentElement', 1 );

		// Scripts created with document.createElement keep the blocked state when src or type change later.
		var create = d.createElement;
		var srcDesc = w.Object.getOwnPropertyDescriptor( w.HTMLScriptElement.prototype, 'src' );
		var typeDesc = w.Object.getOwnPropertyDescriptor( w.HTMLScriptElement.prototype, 'type' );
		d.createElement = function () {
			var el = create.apply( d, arguments );
			if ( el && 'SCRIPT' === el.tagName && srcDesc && typeDesc ) {
				try {
					w.Object.defineProperties( el, {
						src: {
							configurable: true,
							get: function () {
								return srcDesc.get.call( this );
							},
							set: function ( value ) {
								var rule = el.bwccOk || this.hasAttribute( 'data-bwcc-ignore' ) ? null : ruleForUrl( String( value ) );
								if ( rule && ! allowed( rule.c ) ) {
									typeDesc.set.call( this, 'text/plain' );
									this.setAttribute( 'data-bwcc-category', rule.c );
									this.setAttribute( 'data-bwcc-service', rule.s );
									held.push( this );
								}
								srcDesc.set.call( this, value );
							},
						},
						type: {
							configurable: true,
							get: function () {
								return typeDesc.get.call( this );
							},
							set: function ( value ) {
								if ( this.hasAttribute( 'data-bwcc-category' ) && ! this.bwccOk ) {
									this.setAttribute( 'data-bwcc-type', value );
									return;
								}
								typeDesc.set.call( this, value );
							},
						},
					} );
				} catch ( e ) {}
			}
			return el;
		};

		// Safety net for parser-inserted scripts when the page was not rewritten on the server.
		if ( w.MutationObserver ) {
			new w.MutationObserver( function ( records ) {
				for ( var i = 0; i < records.length; i++ ) {
					var added = records[ i ].addedNodes;
					for ( var j = 0; j < added.length; j++ ) {
						var n = added[ j ];
						if ( 1 === n.nodeType && ( 'SCRIPT' === n.tagName || 'IFRAME' === n.tagName ) && ! n.bwccSeen ) {
							n.bwccSeen = 1;
							hold( n );
						}
					}
				}
			} ).observe( d.documentElement, { childList: true, subtree: true } );
		}
		d.addEventListener( 'beforescriptexecute', function ( e ) {
			if ( e.target.getAttribute && 'text/plain' === e.target.getAttribute( 'type' ) && e.target.hasAttribute( 'data-bwcc-category' ) ) {
				e.preventDefault();
			}
		}, true );
	}

	var queue = [];
	w.bwcc = {
		head: 1,
		config: C,
		state: state,
		held: held,
		ran: ran,
		markRan: markRan,
		gtag: gtag,
		allowed: allowed,
		signals: signals,
		defaults: defaults,
		evaluate: function () {
			var next = evaluate();
			state = next;
			w.bwcc.state = next;
			return next;
		},
		setCategories: function ( cats ) {
			state.cats = cats.slice();
		},
		ruleForUrl: ruleForUrl,
		ruleForInline: ruleForInline,
		parseConsent: parseConsent,
		readCookie: readCookie,
		queue: queue,
		getConsent: function () {
			return { categories: state.cats.slice(), decided: state.decided, region: state.region, preset: state.preset, id: state.consent ? state.consent.id : '', gpc: gpc };
		},
		hasConsent: function ( cat ) {
			return allowed( cat );
		},
		open: function () {
			queue.push( [ 'open' ] );
		},
		setConsent: function ( cats, method ) {
			queue.push( [ 'setConsent', cats, method ] );
		},
		onChange: function ( fn ) {
			queue.push( [ 'onChange', fn ] );
		},
	};
}( window, document ) );
