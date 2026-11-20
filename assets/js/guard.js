/**
 * Tedasuke Form Spam Guard: front-end script.
 *
 * When a visitor presses a button on an MW WP Form form, this script holds the
 * submission for a moment, obtains proof that a real browser is at work
 * (a ticket, a reCAPTCHA token or a Turnstile token), then lets the form go.
 *
 * Two rules it must never break:
 *  - The proof is obtained when the button is pressed, never when the page
 *    loads. A proof made at page load expires while a long form is being
 *    filled in, and the visitor is then unable to send at all.
 *  - Which button was pressed (confirm, back or send) must reach the server
 *    unchanged. MW WP Form decides what to do from the button's name.
 */
( function () {
	'use strict';

	var cfg = window.spfmwfConfig;
	if ( ! cfg ) {
		return;
	}

	var FORM = '.mw_wp_form form';
	var BUTTONS = 'input[type="submit"], button[type="submit"], button:not([type])';
	var STORE = 'spfmwf_ticket_';
	var ticketRequests = {};

	function formId( form ) {
		var field = form.querySelector( 'input[name="' + cfg.formIdField + '"]' );
		return field ? field.value : '0';
	}

	function setHidden( form, name, value ) {
		var field = form.querySelector( 'input[type="hidden"][name="' + name + '"]' );
		if ( ! field ) {
			field = document.createElement( 'input' );
			field.type = 'hidden';
			field.name = name;
			form.appendChild( field );
		}
		field.value = value;
	}

	function withTimeout( promise, ms ) {
		return new Promise( function ( resolve, reject ) {
			var timer = setTimeout( function () {
				reject( new Error( 'timeout' ) );
			}, ms );
			promise.then(
				function ( value ) {
					clearTimeout( timer );
					resolve( value );
				},
				function ( error ) {
					clearTimeout( timer );
					reject( error );
				}
			);
		} );
	}

	function waitFor( test, ms ) {
		return new Promise( function ( resolve, reject ) {
			var started = Date.now();
			( function poll() {
				var found = test();
				if ( found ) {
					resolve( found );
				} else if ( Date.now() - started > ms ) {
					reject( new Error( 'provider_not_loaded' ) );
				} else {
					setTimeout( poll, 100 );
				}
			} )();
		} );
	}

	/* ---------- Built-in check: ticket ---------- */

	function readTicket( id ) {
		try {
			return JSON.parse( window.sessionStorage.getItem( STORE + id ) );
		} catch ( e ) {
			return null;
		}
	}

	function writeTicket( id, data ) {
		try {
			window.sessionStorage.setItem( STORE + id, JSON.stringify( data ) );
		} catch ( e ) {
			// Storage can be unavailable (private mode). The ticket is then simply not reused.
		}
	}

	function forgetTicket( id ) {
		try {
			window.sessionStorage.removeItem( STORE + id );
		} catch ( e ) {
			// Nothing to forget.
		}
	}

	function usableTicket( id ) {
		var data = readTicket( id );
		if ( ! data || ! data.t ) {
			return null;
		}
		var fresh = Date.now() - data.at < cfg.ticketTtl * 1000;
		return fresh && ( data.uses || 0 ) < cfg.ticketUses ? data : null;
	}

	function requestTicket( id ) {
		if ( ! ticketRequests[ id ] ) {
			ticketRequests[ id ] = window
				.fetch( cfg.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: 'action=' + encodeURIComponent( cfg.ticketAction ) + '&form_id=' + encodeURIComponent( id ),
				} )
				.then( function ( response ) {
					if ( ! response.ok ) {
						throw new Error( 'ticket_http_' + response.status );
					}
					return response.json();
				} )
				.then( function ( json ) {
					if ( ! json || ! json.success || ! json.data || ! json.data.ticket ) {
						throw new Error( 'ticket_bad_response' );
					}
					var data = { t: json.data.ticket, at: Date.now(), wait: Number( json.data.wait ) || 0, uses: 0 };
					writeTicket( id, data );
					return data;
				} );
			// A failed request must not be remembered, so the next attempt can retry.
			ticketRequests[ id ].then(
				function () {
					delete ticketRequests[ id ];
				},
				function () {
					delete ticketRequests[ id ];
				}
			);
		}
		return ticketRequests[ id ];
	}

	function ticketProof( form ) {
		var id = formId( form );
		var known = usableTicket( id );

		return ( known ? Promise.resolve( known ) : requestTicket( id ) )
			.then( function ( data ) {
				// The server refuses a ticket younger than "wait" seconds. Most people take
				// far longer than that to fill in a form; for the few who do not, wait here
				// rather than let the server turn them away.
				var remaining = data.wait * 1000 + 500 - ( Date.now() - data.at );
				return new Promise( function ( resolve ) {
					setTimeout( function () {
						resolve( data );
					}, Math.max( 0, remaining ) );
				} );
			} )
			.then( function ( data ) {
				data.uses = ( data.uses || 0 ) + 1;
				writeTicket( id, data );
				return data.t;
			} );
	}

	/* ---------- reCAPTCHA v3 ---------- */

	function recaptchaProof() {
		return waitFor( function () {
			var g = window.grecaptcha;
			return g && g.ready && g.execute ? g : null;
		}, 8000 ).then( function ( g ) {
			return new Promise( function ( resolve, reject ) {
				g.ready( function () {
					try {
						g.execute( cfg.siteKey, { action: cfg.action } ).then( resolve, reject );
					} catch ( error ) {
						// grecaptcha throws straight away when the site key is wrong. Without
						// this the visitor would wait for the timeout before seeing anything.
						var text = String( ( error && error.message ) || error );
						reject( new Error( /site key/i.test( text ) ? 'recaptcha_invalid_site_key' : 'recaptcha_' + text ) );
					}
				} );
			} );
		} );
	}

	/* ---------- Cloudflare Turnstile ---------- */

	function turnstileProof( form ) {
		return waitFor( function () {
			var t = window.turnstile;
			return t && t.render && t.execute ? t : null;
		}, 8000 ).then( function ( t ) {
			return new Promise( function ( resolve, reject ) {
				var box = form.querySelector( '.spfmwf-turnstile' );
				if ( ! box ) {
					reject( new Error( 'turnstile_no_container' ) );
					return;
				}

				// The callbacks are looked up at call time, so each press of the button
				// is answered by its own promise even though the widget is created once.
				box.spfmwfResolve = resolve;
				box.spfmwfReject = reject;

				if ( box.spfmwfWidget ) {
					t.reset( box.spfmwfWidget );
				} else {
					box.spfmwfWidget = t.render( box, {
						sitekey: cfg.siteKey,
						action: cfg.action,
						execution: 'execute',
						appearance: 'interaction-only',
						'response-field': false,
						callback: function ( token ) {
							if ( box.spfmwfResolve ) {
								box.spfmwfResolve( token );
							}
						},
						'error-callback': function ( code ) {
							if ( box.spfmwfReject ) {
								box.spfmwfReject( new Error( 'turnstile_' + code ) );
							}
							return true;
						},
					} );
				}
				t.execute( box );
			} );
		} );
	}

	function proof( form ) {
		if ( 'recaptcha' === cfg.provider ) {
			return withTimeout( recaptchaProof(), 15000 );
		}
		if ( 'turnstile' === cfg.provider ) {
			// Turnstile sometimes asks the visitor to tick a box, so allow more time.
			return withTimeout( turnstileProof( form ), 90000 );
		}
		return withTimeout( ticketProof( form ), 30000 );
	}

	/* ---------- Submission ---------- */

	// Removes the "which button was pressed" field left by an earlier attempt,
	// so a button pressed before can never be mistaken for the one pressed now.
	function clearCarried( form ) {
		var carried = form.querySelectorAll( 'input[data-spfmwf-carried]' );
		for ( var i = 0; i < carried.length; i++ ) {
			carried[ i ].parentNode.removeChild( carried[ i ] );
		}
	}

	function send( form, button, attempt ) {
		if ( button && button.name ) {
			// Carry the pressed button as a hidden field. A native submit() does not
			// include any button, and MW WP Form disables a button on its second click,
			// so the button itself cannot be relied on to reach the server.
			var carried = document.createElement( 'input' );
			carried.type = 'hidden';
			carried.name = button.name;
			carried.value = button.value;
			carried.setAttribute( 'data-spfmwf-carried', '1' );
			form.appendChild( carried );
		}
		// Called through the prototype because a field named "submit" would hide form.submit.
		HTMLFormElement.prototype.submit.call( form );

		// If the visitor stops the page load, the form must not stay locked forever.
		setTimeout( function () {
			if ( form.spfmwfAttempt === attempt ) {
				release( form );
			}
		}, 20000 );
	}

	function release( form ) {
		form.spfmwfPending = false;
		form.removeAttribute( 'aria-busy' );
		form.classList.remove( 'spfmwf-busy' );
	}

	// Older browsers do not report which button submitted the form.
	document.addEventListener(
		'click',
		function ( event ) {
			var button = event.target && event.target.closest ? event.target.closest( BUTTONS ) : null;
			if ( button && button.form && button.form.matches( FORM ) ) {
				button.form.spfmwfButton = button;
			}
		},
		true
	);

	// Listening on document means this runs after any handler attached to the
	// form itself. If one of those already stopped the submission (for example
	// its own input check failed), this script must not push it through.
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.matches || ! form.matches( FORM ) || event.defaultPrevented ) {
			return;
		}

		var button = event.submitter || form.spfmwfButton || null;

		if ( button && button.name === cfg.backButton ) {
			// Going back sends nothing, so let it through untouched. If a send is
			// still waiting for its proof, call it off: the visitor changed their
			// mind, and a send that fired after "Back" would be exactly wrong.
			form.spfmwfAttempt = ( form.spfmwfAttempt || 0 ) + 1;
			release( form );
			clearCarried( form );
			return;
		}

		event.preventDefault();
		if ( form.spfmwfPending ) {
			// Already on its way. Ignore further presses until it is done.
			return;
		}
		clearCarried( form );
		var attempt = ( form.spfmwfAttempt = ( form.spfmwfAttempt || 0 ) + 1 );
		form.spfmwfPending = true;
		form.setAttribute( 'aria-busy', 'true' );
		form.classList.add( 'spfmwf-busy' );

		proof( form )
			.then(
				function ( token ) {
					setHidden( form, 'spfmwf_token', token );
				},
				function ( error ) {
					// Send anyway and let the server decide and explain. Silently doing
					// nothing would leave the visitor staring at a dead button.
					setHidden( form, 'spfmwf_error', String( ( error && error.message ) || error ).slice( 0, 60 ) );
				}
			)
			.then( function () {
				if ( form.spfmwfAttempt === attempt ) {
					send( form, button, attempt );
				}
			} );
	} );

	function prepare( form ) {
		if ( form.spfmwfReady ) {
			return;
		}
		form.spfmwfReady = true;

		if ( 'builtin' !== cfg.provider ) {
			return;
		}

		var id = formId( form );

		if ( form.querySelector( '.spfmwf-error .error' ) ) {
			// The server just refused a ticket. Do not offer it the same one again.
			forgetTicket( id );
		}

		// Fetch the ticket as soon as the visitor starts on the form, so the
		// required waiting time passes while they are typing.
		var warm = function () {
			form.removeEventListener( 'focusin', warm );
			form.removeEventListener( 'pointerdown', warm );
			if ( ! usableTicket( id ) ) {
				requestTicket( id ).catch( function () {
					// It is requested again when the form is sent.
				} );
			}
		};
		form.addEventListener( 'focusin', warm );
		form.addEventListener( 'pointerdown', warm );
	}

	function prepareAll() {
		var forms = document.querySelectorAll( FORM );
		for ( var i = 0; i < forms.length; i++ ) {
			prepare( forms[ i ] );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', prepareAll );
	} else {
		prepareAll();
	}

	// A page restored from the back/forward cache keeps its old state.
	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted ) {
			var forms = document.querySelectorAll( FORM );
			for ( var i = 0; i < forms.length; i++ ) {
				release( forms[ i ] );
			}
		}
	} );
} )();
