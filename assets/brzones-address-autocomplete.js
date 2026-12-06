/*
 * BRZones Address Autocomplete: fills in the state and city when the buyer types a postcode.
 *
 * Checkout block: watches the WooCommerce cart store (wc/store/cart) and writes the state and city back through it.
 * Classic checkout and My account address forms: watches #billing_postcode / #shipping_postcode.
 * The city is only filled when it is empty or still holds what this script put there; when several places share the
 * postcode the city box offers them as a list. If the lookup fails nothing changes and the fields work as usual.
 */
( function () {
	'use strict';
	var cfg = window.brzonesAddressAutocomplete || {};
	if ( ! cfg.url || window.__brzonesAA ) {
		return;
	}
	window.__brzonesAA = true;
	var T = cfg.t || {};

	// Shortest complete postcode per country: no lookup before that (default 3).
	var MIN = { AU: 4, NZ: 4, AT: 4, BE: 4, CH: 4, DK: 4, NO: 4, HU: 4, ZA: 4, PH: 4, US: 5, DE: 5, FR: 5, IT: 5, ES: 5, MX: 5, MY: 5, TH: 5,
		FI: 5, SE: 5, HR: 5, TR: 5, ID: 5, KR: 5, PK: 5, GB: 5, CA: 6, IN: 6, SG: 6, CN: 6, RU: 6, VN: 6, JP: 7, BR: 8, PT: 8, PL: 6,
		NL: 6, CZ: 5, SK: 5, GR: 5 };
	var answers = {};

	function clean( v ) {
		return String( v == null ? '' : v ).trim().toUpperCase().replace( /\s+/g, ' ' );
	}
	function ready( country, postcode ) {
		return /^[A-Z]{2}$/.test( country ) && postcode.replace( /[\s-]/g, '' ).length >= ( MIN[ country ] || 3 );
	}
	function lookup( country, postcode ) {
		var k = country + '|' + postcode;
		if ( ! answers[ k ] ) {
			var sep = cfg.url.indexOf( '?' ) >= 0 ? '&' : '?';
			answers[ k ] = fetch( cfg.url + sep + 'country=' + encodeURIComponent( country ) + '&postcode=' + encodeURIComponent( postcode ), { credentials: 'same-origin' } )
				.then( function ( r ) { return r.ok ? r.json() : { ok: false }; } )
				.catch( function () { return { ok: false }; } )
				.then( function ( d ) {
					if ( ! d || ! d.ok ) {
						delete answers[ k ]; // try again on the next change
					}
					return d || { ok: false };
				} );
		}
		return answers[ k ];
	}

	// ------------------------------------------------------------------ shared bits

	function datalist( input, cities ) {
		if ( ! input ) {
			return;
		}
		var id = input.id + '-brzones-aa-list';
		var list = document.getElementById( id );
		if ( ! cities || cities.length < 2 ) {
			if ( list && input.getAttribute( 'list' ) === id ) {
				input.removeAttribute( 'list' );
			}
			return;
		}
		if ( ! list ) {
			list = document.createElement( 'datalist' );
			list.id = id;
			document.body.appendChild( list );
		}
		list.innerHTML = '';
		cities.forEach( function ( c ) {
			var o = document.createElement( 'option' );
			o.value = c;
			list.appendChild( o );
		} );
		input.setAttribute( 'list', id );
	}
	function hint( anchor, d, city ) {
		if ( ! cfg.hint || ! anchor || ! anchor.parentNode ) {
			return;
		}
		var id = ( anchor.id || 'brzones-aa' ) + '-brzones-aa-hint';
		var box = document.getElementById( id );
		if ( ! box ) {
			box = document.createElement( 'p' );
			box.id = id;
			box.className = 'brzones-aa-hint';
			box.setAttribute( 'aria-live', 'polite' );
			anchor.parentNode.insertBefore( box, anchor.nextSibling );
		}
		if ( ! d ) {
			box.textContent = '';
			return;
		}
		// name the city only when the city box now holds it (a city the buyer typed is kept, and not contradicted here)
		var text = '✓ ' + ( T.found || 'Filled in from the postcode' ) + ': ' + [ city, d.state || d.stateName ].filter( Boolean ).join( ', ' );
		if ( d.cities && d.cities.length > 1 && T.places ) {
			text += ' · ' + T.places.replace( '%d', d.cities.length );
		}
		box.textContent = text;
	}

	// ------------------------------------------------------------------ checkout block

	function startBlocks() {
		var data = window.wp && window.wp.data;
		if ( ! data || ! data.select( 'wc/store/cart' ) ) {
			return false;
		}
		var store = data.select( 'wc/store/cart' );
		var actions = data.dispatch( 'wc/store/cart' );
		var seen = { shipping: '', billing: '' };
		var auto = { shipping: '', billing: '' };
		var timers = {};

		function address( type ) {
			var c = store.getCustomerData() || {};
			return ( type === 'shipping' ? c.shippingAddress : c.billingAddress ) || {};
		}
		function apply( type, d ) {
			var a = address( type );
			if ( clean( a.postcode ) !== d.postcode || ( a.country || '' ) !== d.country ) {
				return; // the buyer moved on
			}
			var change = {};
			if ( d.state && a.state !== d.state ) {
				change.state = d.state;
			}
			if ( d.city && ( ! String( a.city || '' ).trim() || a.city === auto[ type ] ) && a.city !== d.city ) {
				change.city = d.city;
			}
			auto[ type ] = d.city || '';
			if ( change.state || change.city ) {
				( type === 'shipping' ? actions.setShippingAddress : actions.setBillingAddress )( change );
			}
			datalist( document.getElementById( type + '-city' ), d.cities );
			var pc = document.getElementById( type + '-postcode' );
			hint( pc && pc.closest( '.wc-block-components-text-input' ), d, change.city || a.city === d.city ? d.city : '' );
		}
		function check( type ) {
			var a = address( type );
			var country = String( a.country || '' ).toUpperCase();
			var postcode = clean( a.postcode );
			var k = country + '|' + postcode;
			if ( k === seen[ type ] ) {
				return;
			}
			seen[ type ] = k;
			clearTimeout( timers[ type ] );
			if ( ! ready( country, postcode ) ) {
				return;
			}
			timers[ type ] = setTimeout( function () {
				lookup( country, postcode ).then( function ( d ) {
					if ( d && d.ok ) {
						apply( type, d );
					}
				} );
			}, 400 );
		}
		// The starting address (e.g. a returning buyer) counts as seen: only changes are looked up.
		[ 'shipping', 'billing' ].forEach( function ( t ) {
			var a = address( t );
			seen[ t ] = String( a.country || '' ).toUpperCase() + '|' + clean( a.postcode );
		} );
		data.subscribe( function () {
			check( 'shipping' );
			check( 'billing' );
		} );
		return true;
	}

	// ------------------------------------------------------------------ classic checkout and My account

	function startClassic() {
		var $ = window.jQuery;
		function fire( el ) {
			if ( $ ) {
				$( el ).trigger( 'change' );
			} else {
				el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}
		function fold( s ) {
			return String( s == null ? '' : s ).toLowerCase().replace( /[^a-z0-9]/g, '' );
		}
		function fill( type, d ) {
			var stateEl = document.getElementById( type + '_state' );
			if ( stateEl && ( d.state || d.stateName ) ) {
				if ( stateEl.tagName === 'SELECT' ) {
					var pick = '';
					for ( var i = 0; i < stateEl.options.length; i++ ) {
						var o = stateEl.options[ i ];
						if ( o.value && ( o.value === d.state || fold( o.text ) === fold( d.stateName ) ) ) {
							pick = o.value;
							break;
						}
					}
					if ( pick && stateEl.value !== pick ) {
						stateEl.value = pick;
						fire( stateEl );
					}
				} else if ( stateEl.type !== 'hidden' && ( ! stateEl.value.trim() || stateEl.value === stateEl.getAttribute( 'data-brzones-aa' ) ) ) {
					var v = d.state || d.stateName;
					stateEl.value = v;
					stateEl.setAttribute( 'data-brzones-aa', v );
					fire( stateEl );
				}
			}
			var cityEl = document.getElementById( type + '_city' );
			if ( cityEl && d.city ) {
				if ( ! cityEl.value.trim() || cityEl.value === cityEl.getAttribute( 'data-brzones-aa' ) ) {
					if ( cityEl.value !== d.city ) {
						cityEl.value = d.city;
						fire( cityEl );
					}
					cityEl.setAttribute( 'data-brzones-aa', d.city );
				}
				datalist( cityEl, d.cities );
			}
			hint( document.getElementById( type + '_postcode' ), d, cityEl && cityEl.value === d.city ? d.city : '' );
			if ( $ && document.querySelector( 'form.checkout' ) ) {
				$( document.body ).trigger( 'update_checkout' );
			}
		}
		var timers = {};
		var seen = {};
		function onChange( e ) {
			var t = e.target;
			if ( ! t || ( t.id !== 'billing_postcode' && t.id !== 'shipping_postcode' ) ) {
				return;
			}
			var type = t.id.split( '_' )[ 0 ];
			var countryEl = document.getElementById( type + '_country' );
			var country = String( countryEl ? countryEl.value : '' ).toUpperCase();
			var postcode = clean( t.value );
			var k = country + '|' + postcode;
			if ( k === seen[ type ] ) {
				return;
			}
			seen[ type ] = k;
			clearTimeout( timers[ type ] );
			if ( ! ready( country, postcode ) ) {
				hint( t, null );
				return;
			}
			timers[ type ] = setTimeout( function () {
				lookup( country, postcode ).then( function ( d ) {
					if ( d && d.ok && clean( t.value ) === postcode ) {
						fill( type, d );
					}
				} );
			}, 400 );
		}
		document.addEventListener( 'input', onChange, true );
		document.addEventListener( 'change', onChange, true );
	}

	function start() {
		// The checkout block keeps its fields in the cart store; elsewhere the fields are plain form inputs.
		if ( document.querySelector( '.wp-block-woocommerce-checkout, .wc-block-checkout' ) ) {
			var tries = 0;
			( function wait() {
				if ( ! startBlocks() && tries++ < 50 ) {
					setTimeout( wait, 200 );
				}
			}() );
		} else {
			startClassic();
		}
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
