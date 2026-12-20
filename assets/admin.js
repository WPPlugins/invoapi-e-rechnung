/**
 * invoapi E-Rechnung – admin scripts for the WooCommerce → Settings → E-Rechnung tab.
 * Configuration comes from window.invoapiWc (added with wp_add_inline_script).
 * Each part only runs when its elements are on the page.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.invoapiWc || {};
	var p = cfg.prefix || 'invoapi_wc_';

	/** Enter in a field must not submit WooCommerce's surrounding settings form. */
	function onEnter( el, fn ) {
		el.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				fn();
			}
		} );
	}

	// -- Rechnungen: search ----------------------------------------------------------
	function initSearch() {
		var input = document.getElementById( 'invoapi-search' );
		var go = document.getElementById( 'invoapi-search-go' );
		if ( ! input || ! go || ! cfg.listBase ) {
			return;
		}
		function search() {
			var q = input.value.trim();
			window.location.href = q ? cfg.listBase + '&invoapi_s=' + encodeURIComponent( q ) : cfg.listBase;
		}
		onEnter( input, search );
		go.addEventListener( 'click', search );
	}

	// -- Erstellen: one invoice, or many for older orders ------------------------------
	function initCreate() {
		var order = document.getElementById( 'invoapi-create-order' );
		var go = document.getElementById( 'invoapi-create-go' );
		if ( order && go && cfg.createUrl ) {
			var make = function () {
				var id = parseInt( order.value, 10 );
				if ( id > 0 ) {
					window.location.href = cfg.createUrl + '&order_id=' + id;
				}
			};
			onEnter( order, make );
			go.addEventListener( 'click', make );
		}
		var backfill = document.getElementById( 'invoapi-backfill-go' );
		if ( backfill && cfg.backfillUrl ) {
			backfill.addEventListener( 'click', function () {
				var from = document.getElementById( 'invoapi-backfill-from' ).value;
				var send = document.getElementById( 'invoapi-backfill-send' ).checked;
				var status = document.getElementById( 'invoapi-backfill-status' ).value;
				if ( ! window.confirm( cfg.i18n.confirmBackfill ) ) {
					return;
				}
				window.location.href = cfg.backfillUrl + '&status=' + encodeURIComponent( status ) + '&from=' + encodeURIComponent( from ) + ( send ? '&send=1' : '' );
			} );
		}
	}

	// -- Einstellungen: live preview of the next invoice number --------------------------
	function initNumberPreview() {
		var out = document.getElementById( 'invoapi-number-preview' );
		if ( ! out ) {
			return;
		}
		function el( id ) {
			return document.getElementById( p + id );
		}
		function affix( text ) {
			var d = new Date();
			var pad = function ( n ) {
				return ( n < 10 ? '0' : '' ) + n;
			};
			return ( text || '' ).split( '[Y]' ).join( d.getFullYear() ).split( '[y]' ).join( String( d.getFullYear() ).slice( 2 ) ).split( '[m]' ).join( pad( d.getMonth() + 1 ) ).split( '[d]' ).join( pad( d.getDate() ) );
		}
		function update() {
			if ( ! el( 'number_mode' ) ) {
				return;
			}
			var byOrder = el( 'number_mode' ).value === 'order';
			var core = byOrder ? '1234' : String( Math.max( 1, parseInt( el( 'number_next' ).value, 10 ) || 1 ) );
			var len = Math.max( 1, Math.min( 12, parseInt( el( 'number_padding' ).value, 10 ) || 1 ) );
			if ( ! byOrder ) {
				while ( core.length < len ) {
					core = '0' + core;
				}
			}
			out.textContent = affix( el( 'number_prefix' ).value ) + core + affix( el( 'number_suffix' ).value );
		}
		[ 'number_mode', 'number_prefix', 'number_suffix', 'number_padding', 'number_next' ].forEach( function ( id ) {
			var e = el( id );
			if ( e ) {
				e.addEventListener( 'input', update );
				e.addEventListener( 'change', update );
			}
		} );
		update();
	}

	// -- Design: images from the media library (logo, signature) -------------------------
	function initMediaFields() {
		$( '.invoapi-media-field' ).each( function () {
			var wrap = $( this );
			var key = wrap.data( 'key' );
			var input = $( '#' + key );
			var frame;
			$( '#' + key + '_choose' ).on( 'click', function ( e ) {
				e.preventDefault();
				if ( ! window.wp || ! wp.media ) {
					return;
				}
				if ( ! frame ) {
					frame = wp.media( { title: wrap.data( 'title' ), library: { type: [ 'image/png', 'image/jpeg' ] }, multiple: false } );
					frame.on( 'select', function () {
						var a = frame.state().get( 'selection' ).first().toJSON();
						input.val( a.id ).trigger( 'change' );
						$( '#' + key + '_preview' ).show().find( 'img' ).attr( 'src', a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url );
						$( '#' + key + '_remove' ).show();
					} );
				}
				frame.open();
			} );
			$( '#' + key + '_remove' ).on( 'click', function ( e ) {
				e.preventDefault();
				input.val( '' ).trigger( 'change' );
				$( '#' + key + '_preview' ).hide();
				$( this ).hide();
			} );
		} );
	}

	// -- Design: templates, colours and the live PDF preview ------------------------------
	function initDesign() {
		var frame = document.getElementById( 'invoapi-preview-pdf' );
		if ( ! frame || ! cfg.design ) {
			return;
		}
		var d = cfg.design;
		var status = $( '#invoapi-preview-status' );
		var timer, current, seq = 0;

		function setColor( id, value ) {
			$( '#' + id ).val( value );
			$( '#' + id + '_picker' ).val( value || '#16181d' ).css( 'opacity', value ? 1 : 0.45 );
		}
		$( '.invoapi-color-picker' ).on( 'input change', function () {
			setColor( $( this ).data( 'target' ), this.value );
			schedule();
		} );
		$( '.invoapi-color-clear' ).on( 'click', function ( e ) {
			e.preventDefault();
			setColor( $( this ).data( 'target' ), '' );
			schedule();
		} );
		$( '#' + p + 'design_template' ).on( 'change', function () {
			$.each( d.templates[ this.value ] || {}, function ( key, value ) {
				var field = $( '#' + p + key );
				if ( /accent|header_/.test( key ) ) {
					setColor( p + key, value );
				} else if ( field.is( ':checkbox' ) ) {
					field.prop( 'checked', value === 'yes' );
				} else {
					field.val( value );
				}
			} );
		} );
		function footerVisibility() {
			$( '#' + p + 'design_footer' ).closest( 'tr' ).toggle( $( '#' + p + 'design_footer_mode' ).val() === 'custom' );
		}
		footerVisibility();

		function values() {
			var v = {};
			$.each( d.keys, function ( i, k ) {
				v[ k ] = $( '#' + p + k ).val() || '';
			} );
			$.each( d.checks, function ( i, k ) {
				v[ k ] = $( '#' + p + k ).is( ':checked' ) ? 'yes' : 'no';
			} );
			return v;
		}
		function schedule() {
			clearTimeout( timer );
			timer = setTimeout( load, 600 );
			status.text( cfg.i18n.updating ).show();
		}
		function load() {
			var mine = ++seq;
			$.post( cfg.ajaxUrl, { action: 'invoapi_wc_preview', _wpnonce: d.nonce, values: values() } )
				.done( function ( r ) {
					if ( mine !== seq ) {
						return;
					}
					if ( ! r || ! r.success ) {
						status.text( ( r && r.data && r.data.message ) || cfg.i18n.unavailable );
						return;
					}
					var bytes = Uint8Array.from( atob( r.data.pdf ), function ( c ) {
						return c.charCodeAt( 0 );
					} );
					if ( current ) {
						URL.revokeObjectURL( current );
					}
					current = URL.createObjectURL( new Blob( [ bytes ], { type: 'application/pdf' } ) );
					frame.src = current + '#toolbar=0&navpanes=0&view=FitH';
					status.hide();
				} )
				.fail( function () {
					if ( mine === seq ) {
						status.text( cfg.i18n.unavailable );
					}
				} );
		}
		$( '.invoapi-design' ).on( 'input change', 'input, select, textarea', function () {
			if ( this.id === p + 'design_footer_mode' ) {
				footerVisibility();
			}
			schedule();
		} );
		load();
	}

	$( function () {
		initSearch();
		initCreate();
		initNumberPreview();
		initMediaFields();
		initDesign();
	} );
} )( jQuery );
