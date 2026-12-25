/**
 * Beziworld Cookie Consent: behaviour of the plugin screen.
 *
 * Scan progress, category changes and classification through the REST API,
 * the before-consent check, local fonts, switch labels, the live banner
 * preview with a contrast check, and the copy button of the About tab. Every
 * form also works without this script.
 */
( function () {
	'use strict';

	var A = window.bwccAdmin || {};
	var T = A.i18n || {};

	/**
	 * Calls a REST route of the plugin.
	 *
	 * @param {string} path   Route.
	 * @param {string} method HTTP method.
	 * @param {Object} data   Body.
	 * @return {Promise} Response data.
	 */
	function api( path, method, data ) {
		return window.fetch( A.root + path, {
			method: method || 'GET',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': A.nonce },
			body: data ? JSON.stringify( data ) : undefined,
		} ).then( function ( r ) {
			return r.json().then( function ( json ) {
				if ( ! r.ok ) {
					throw json;
				}
				return json;
			} );
		} );
	}

	/**
	 * Replaces %s, %1$d and similar placeholders.
	 *
	 * @param {string} text Text.
	 * @return {string} Result.
	 */
	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( text || '' ).replace( /%(\d+\$)?[sd]/g, function ( m, pos ) {
			var value = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
			return undefined === value ? '' : value;
		} );
	}

	// Actions that cannot be undone ask first.
	document.querySelectorAll( '[data-bwcc-confirm]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function ( event ) {
			if ( ! window.confirm( button.getAttribute( 'data-bwcc-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );

	// Scan with progress; each status request advances the scan by one batch.
	document.querySelectorAll( '[data-bwcc-scan]' ).forEach( function ( box ) {
		var button = box.querySelector( '[data-bwcc-scan-start]' );
		var bar = box.querySelector( '[data-bwcc-scan-progress]' );
		var status = box.querySelector( '[data-bwcc-scan-status]' );
		var poll = function () {
			api( 'scan?step=1' ).then( function ( state ) {
				var pct = state.total ? Math.round( ( 100 * state.done ) / state.total ) : 0;
				bar.hidden = false;
				bar.firstElementChild.style.width = pct + '%';
				status.textContent = format( T.scanning, state.done, state.total );
				if ( 'running' === state.status ) {
					window.setTimeout( poll, 400 );
				} else {
					status.textContent = T.done;
					window.location.href = box.getAttribute( 'data-next' );
				}
			} ).catch( function () {
				status.textContent = T.failed;
				button.disabled = false;
			} );
		};
		button.addEventListener( 'click', function () {
			button.disabled = true;
			api( 'scan', 'POST', {} ).then( poll ).catch( function () {
				status.textContent = T.failed;
				button.disabled = false;
			} );
		} );
		if ( box.getAttribute( 'data-running' ) ) {
			button.disabled = true;
			poll();
		}
	} );

	// Category and visibility of services.
	document.querySelectorAll( 'tr[data-bwcc-service]' ).forEach( function ( row ) {
		var id = row.getAttribute( 'data-bwcc-service' );
		var flash = function () {
			row.classList.add( 'is-saved' );
			window.setTimeout( function () {
				row.classList.remove( 'is-saved' );
			}, 1200 );
		};
		var select = row.querySelector( '[data-bwcc-category-select]' );
		if ( select ) {
			select.addEventListener( 'change', function () {
				api( 'services/' + encodeURIComponent( id ), 'POST', { category: select.value } ).then( flash );
			} );
		}
		var visible = row.querySelector( '[data-bwcc-visible]' );
		if ( visible ) {
			visible.addEventListener( 'change', function () {
				api( 'services/' + encodeURIComponent( id ), 'POST', { status: visible.checked ? 'active' : 'ignored' } ).then( flash );
			} );
		}
	} );

	// Classification of unknown items.
	document.querySelectorAll( 'tr[data-bwcc-item] [data-bwcc-classify]' ).forEach( function ( select ) {
		select.addEventListener( 'change', function () {
			if ( ! select.value ) {
				return;
			}
			var row = select.closest( 'tr' );
			api( 'classify', 'POST', { key: row.getAttribute( 'data-bwcc-item' ), category: select.value } ).then( function () {
				row.parentNode.removeChild( row );
			} );
		} );
	} );

	// Before-consent check.
	document.querySelectorAll( '[data-bwcc-diagnose]' ).forEach( function ( button ) {
		var status = button.parentNode.querySelector( '[data-bwcc-diagnose-status]' );
		button.addEventListener( 'click', function () {
			button.disabled = true;
			status.textContent = T.running;
			api( 'diagnostics', 'POST', {} ).then( function () {
				window.location.href = button.getAttribute( 'data-next' );
			} ).catch( function () {
				status.textContent = T.failed;
				button.disabled = false;
			} );
		} );
	} );

	// Local Google Fonts.
	var fontStatus = document.querySelector( '[data-bwcc-font-status]' );
	var localize = function ( url, button ) {
		button.disabled = true;
		api( 'fonts', 'POST', { url: url } ).then( function ( result ) {
			fontStatus.textContent = result.message;
			window.setTimeout( function () {
				window.location.reload();
			}, 900 );
		} ).catch( function ( error ) {
			fontStatus.textContent = ( error && error.message ) || T.failed;
			button.disabled = false;
		} );
	};
	document.querySelectorAll( '[data-bwcc-font]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			localize( button.getAttribute( 'data-bwcc-font' ), button );
		} );
	} );
	var manual = document.querySelector( '[data-bwcc-font-manual]' );
	if ( manual ) {
		manual.addEventListener( 'click', function () {
			localize( document.getElementById( 'bwcc-font-url' ).value, manual );
		} );
	}

	// Live labels of switches.
	document.querySelectorAll( '.bwcc-switch-label' ).forEach( function ( label ) {
		var input = label.parentNode.querySelector( 'input[type="checkbox"]' );
		input.addEventListener( 'change', function () {
			label.textContent = input.checked ? label.getAttribute( 'data-on' ) : label.getAttribute( 'data-off' );
		} );
	} );

	/**
	 * Parses a supported CSS colour to RGBA channels.
	 *
	 * @param {string} value Colour.
	 * @return {Array|null} Red, green, blue and alpha.
	 */
	function parseColor( value ) {
		var hex = String( value || '' ).trim().match( /^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i );
		if ( hex ) {
			var v = hex[ 1 ];
			if ( v.length < 5 ) {
				v = v.split( '' ).map( function ( c ) { return c + c; } ).join( '' );
			}
			return [ parseInt( v.substr( 0, 2 ), 16 ), parseInt( v.substr( 2, 2 ), 16 ), parseInt( v.substr( 4, 2 ), 16 ), v.length > 6 ? parseInt( v.substr( 6, 2 ), 16 ) / 255 : 1 ];
		}
		var fn = String( value || '' ).trim().match( /^rgba?\((.*)\)$/i );
		if ( ! fn ) {
			return null;
		}
		var parts = fn[ 1 ].split( ',' ).map( function ( part ) { return part.trim(); } );
		if ( parts.length < 3 || parts.length > 4 ) {
			return null;
		}
		var channels = parts.slice( 0, 3 ).map( function ( part ) {
			return part.slice( -1 ) === '%' ? parseFloat( part ) * 2.55 : parseFloat( part );
		} );
		var alpha = 4 === parts.length ? ( parts[ 3 ].slice( -1 ) === '%' ? parseFloat( parts[ 3 ] ) / 100 : parseFloat( parts[ 3 ] ) ) : 1;
		return channels.concat( alpha );
	}

	// Keep the native picker and the editable CSS value in sync.
	document.querySelectorAll( '[data-bwcc-color-picker]' ).forEach( function ( picker ) {
		var input = document.getElementById( picker.getAttribute( 'data-bwcc-color-picker' ) );
		var syncPicker = function () {
			var rgba = parseColor( input.value );
			if ( rgba ) {
				picker.value = '#' + rgba.slice( 0, 3 ).map( function ( channel ) {
					return Math.round( channel ).toString( 16 ).padStart( 2, '0' );
				} ).join( '' );
			}
		};
		picker.addEventListener( 'input', function () {
			input.value = picker.value;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		input.addEventListener( 'input', syncPicker );
		syncPicker();
	} );

	/**
	 * Relative luminance of an RGB colour.
	 *
	 * @param {Array} rgba Colour channels.
	 * @return {number} Luminance.
	 */
	function luminance( rgba ) {
		var rgb = rgba.slice( 0, 3 ).map( function ( channel ) {
			var c = channel / 255;
			return c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * rgb[ 0 ] + 0.7152 * rgb[ 1 ] + 0.0722 * rgb[ 2 ];
	}

	// Live preview of the banner.
	var preview = document.querySelector( '[data-bwcc-preview]' );
	if ( preview ) {
		var root = preview.querySelector( '#bwcc' );
		var contrast = document.querySelector( '[data-bwcc-contrast]' );
		var field = function ( id ) {
			return document.querySelector( '[data-bwcc-field="' + id + '"]' );
		};
		var value = function ( id, fallback ) {
			var el = field( id );
			return el ? el.value : fallback;
		};
			var update = function () {
			if ( ! root ) {
				return;
			}
			var layout = value( 'layout', root.className.match( /bwcc--(bar|corner|modal)/ ) ? RegExp.$1 : 'bar' );
			var keep = root.className.match( /bwcc--pos-(\w+)/ );
			var pos = 'bar' === layout ? value( 'bar_position', keep ? keep[ 1 ] : 'bottom' ) : value( 'corner_position', keep ? keep[ 1 ] : 'right' );
			if ( 'bar' === layout && 'left' === pos ) {
				pos = 'bottom';
			}
			var theme = value( 'theme', ( root.className.match( /bwcc--theme-(\w+)/ ) || [ '', 'auto' ] )[ 1 ] );
			root.className = 'bwcc bwcc--' + layout + ' bwcc--pos-' + pos + ' bwcc--theme-' + theme + ' bwcc--preview';
				var colors = value( 'colors', preview.getAttribute( 'data-colors' ) );
				document.querySelectorAll( '.bwcc-row--color_accent, .bwcc-row--color_background, .bwcc-row--color_text' ).forEach( function ( row ) {
					row.hidden = 'custom' !== colors;
				} );
				document.querySelectorAll( '.bwcc-row--bar_position' ).forEach( function ( row ) { row.hidden = 'bar' !== layout; } );
				document.querySelectorAll( '.bwcc-row--corner_position' ).forEach( function ( row ) { row.hidden = 'corner' !== layout; } );
			var props = [ 'accent', 'background', 'text' ];
			var map = { accent: '--bwcc-accent', background: '--bwcc-bg', text: '--bwcc-fg' };
				props.forEach( function ( p ) {
					var el = field( 'color_' + p );
					if ( 'custom' === colors && el ) {
						root.style.setProperty( map[ p ], el.value );
					} else {
						root.style.removeProperty( map[ p ] );
					}
				} );
				var reopen = preview.querySelector( '#bwcc-reopen' );
				if ( reopen ) {
					props.forEach( function ( p ) {
						if ( 'custom' === colors && field( 'color_' + p ) ) {
							reopen.style.setProperty( map[ p ], field( 'color_' + p ).value );
						} else {
							reopen.style.removeProperty( map[ p ] );
						}
					} );
					var reopenPosition = value( 'reopen_position', preview.getAttribute( 'data-reopen-position' ) || 'left' );
					reopen.className = 'bwcc-reopen bwcc-reopen--' + reopenPosition;
					reopen.hidden = field( 'show_reopen' ) ? ! field( 'show_reopen' ).checked : '1' !== preview.getAttribute( 'data-reopen' );
				}
				var radius = field( 'radius' );
				if ( radius ) {
					root.style.setProperty( '--bwcc-radius', radius.value + 'px' );
					if ( reopen ) {
						reopen.style.setProperty( '--bwcc-radius', radius.value + 'px' );
					}
			}
				var close = root.querySelector( '.bwcc-close' );
				if ( close ) {
					close.hidden = field( 'close_button' ) ? ! field( 'close_button' ).checked : '1' !== preview.getAttribute( 'data-close' );
				}
				var texts = { text_title: '.bwcc-banner__title', text_message: '[data-bwcc-model-text="in"]', text_optout_message: '[data-bwcc-model-text="out"]', text_notice_message: '[data-bwcc-model-text="notice"]', text_accept: '[data-bwcc-action="accept"]', text_reject: '[data-bwcc-action="reject"]', text_settings: '[data-bwcc-action="settings"]' };
			Object.keys( texts ).forEach( function ( key ) {
				var el = field( key );
				var target = root.querySelector( texts[ key ] );
				if ( el && target ) {
					if ( ! target.hasAttribute( 'data-default' ) ) {
						target.setAttribute( 'data-default', target.textContent );
					}
					target.textContent = el.value || target.getAttribute( 'data-default' );
				}
			} );
			if ( contrast ) {
				var accent = field( 'color_accent' );
				var bg = field( 'color_background' );
				if ( 'custom' === colors && accent && bg ) {
						var accentRgba = parseColor( accent.value );
						var bgRgba = parseColor( bg.value );
						if ( ! accentRgba || ! bgRgba ) {
							contrast.textContent = '';
							return;
						}
						var mixed = accentRgba.slice( 0, 3 ).map( function ( channel, i ) { return channel * accentRgba[ 3 ] + bgRgba[ i ] * ( 1 - accentRgba[ 3 ] ); } );
						var l1 = luminance( mixed );
						var l2 = luminance( bgRgba );
					var ratio = ( Math.max( l1, l2 ) + 0.05 ) / ( Math.min( l1, l2 ) + 0.05 );
					contrast.textContent = format( T.contrast, ratio.toFixed( 2 ) ) + ( ratio < 4.5 ? ' ' + T.lowContrast : '' );
					contrast.classList.toggle( 'is-low', ratio < 4.5 );
				} else {
					contrast.textContent = '';
				}
			}
		};
		document.querySelectorAll( '[data-bwcc-field]' ).forEach( function ( el ) {
			el.addEventListener( 'input', update );
			el.addEventListener( 'change', update );
		} );
		update();
	}

	// File fields show the name of the chosen file next to the button.
	document.querySelectorAll( '.bwcc-file__input' ).forEach( function ( input ) {
		input.addEventListener( 'change', function () {
			var name = input.parentNode.querySelector( '[data-bwcc-file-name]' );
			if ( name && input.files && input.files[ 0 ] ) {
				name.textContent = input.files[ 0 ].name;
			}
		} );
	} );

	// Copy button of the About tab.
	if ( navigator.clipboard ) {
		document.querySelectorAll( '.bwcc-about-copy' ).forEach( function ( button ) {
			button.hidden = false;
			var text = button.textContent;
			button.addEventListener( 'click', function () {
				navigator.clipboard.writeText( button.getAttribute( 'data-copy' ) ).then( function () {
					button.textContent = button.getAttribute( 'data-done' );
					window.setTimeout( function () {
						button.textContent = text;
					}, 2000 );
				} );
			} );
		} );
	}
}() );
