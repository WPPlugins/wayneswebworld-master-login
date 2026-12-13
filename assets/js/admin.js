/**
 * Master Login – admin screen: live preview, colour pickers, logo picker, "Add my IP".
 */
jQuery( function ( $ ) {
	var cfg = window.wwwmlAdmin || {};

	// Close the "saved" pop-up.
	$( '.wwwml-modal-close-btn, .wwwml-modal-overlay' ).on( 'click', function ( e ) {
		if ( e.target === this ) {
			$( '#wwwml-success-modal' ).fadeOut( 300, function () {
				$( this ).remove();
			} );
		}
	} );

	// Colour pickers with live preview.
	var colourTargets = {
		wwwml_bg_color: function ( c ) {
			$( '#wwwml-live-preview-frame' ).css( 'background-color', c );
			$( '#wwwml-prev-card input' ).css( 'background-color', c );
		},
		wwwml_form_bg_color: function ( c ) {
			$( '#wwwml-prev-card' ).css( 'background-color', c );
		},
		wwwml_text_color: function ( c ) {
			$( '#wwwml-live-preview-frame, #wwwml-prev-card label, #wwwml-prev-card input, #wwwml-prev-nav' ).css( 'color', c );
		},
		wwwml_accent_color: function ( c ) {
			$( '#wwwml-prev-banner' ).css( 'border-left-color', c );
			$( '#wwwml-prev-footer a' ).css( 'color', c );
			if ( ! $( '#wwwml_logo_id' ).val() ) {
				$( '#wwwml-prev-logo-container' ).css( 'color', c );
			}
		},
		wwwml_button_bg: function ( c ) {
			$( '#wwwml-prev-btn' ).css( 'background-color', c );
		},
		wwwml_button_text: function ( c ) {
			$( '#wwwml-prev-btn' ).css( 'color', c );
		},
		wwwml_header_color: function ( c ) {
			$( '#wwwml-prev-subtext' ).css( 'color', c );
		},
		wwwml_banner_color: function ( c ) {
			$( '#wwwml-prev-banner' ).css( 'color', c );
		}
	};

	$( '.wwwml-color-picker' ).wpColorPicker( {
		change: function ( event, ui ) {
			var fn = colourTargets[ $( this ).attr( 'id' ) ];
			if ( fn ) {
				fn( ui.color.toString() );
			}
		}
	} );

	// Fonts and sizes.
	var typeTargets = {
		wwwml_text_font: [ '#wwwml-live-preview-frame, #wwwml-prev-card label', 'font-family' ],
		wwwml_text_size: [ '#wwwml-live-preview-frame, #wwwml-prev-card label', 'font-size' ],
		wwwml_header_font: [ '#wwwml-prev-subtext', 'font-family' ],
		wwwml_header_size: [ '#wwwml-prev-subtext', 'font-size' ],
		wwwml_banner_font: [ '#wwwml-prev-banner', 'font-family' ],
		wwwml_banner_size: [ '#wwwml-prev-banner', 'font-size' ]
	};
	$.each( typeTargets, function ( id, target ) {
		$( '#' + id ).on( 'change', function () {
			$( target[ 0 ] ).css( target[ 1 ], $( this ).val() );
		} );
	} );

	// Text.
	$( '#wwwml_header_text' ).on( 'input', function () {
		$( '#wwwml-prev-subtext' ).text( $( this ).val() );
	} );
	$( '#wwwml_banner_text' ).on( 'input', function () {
		$( '#wwwml-prev-banner' ).text( $( this ).val() );
	} );
	$( '#wwwml_remove_lostpassword' ).on( 'change', function () {
		$( '#wwwml-prev-nav' ).toggle( ! $( this ).is( ':checked' ) );
	} );

	// Logo picker.
	var frame;
	$( '#wwwml-upload-logo-btn' ).on( 'click', function ( e ) {
		e.preventDefault();
		if ( frame ) {
			frame.open();
			return;
		}
		frame = wp.media( {
			title: cfg.chooseLogo || 'Select logo',
			button: { text: cfg.useImage || 'Use this image' },
			library: { type: 'image' },
			multiple: false
		} );
		frame.on( 'select', function () {
			var att = frame.state().get( 'selection' ).first().toJSON();
			$( '#wwwml_logo_id' ).val( att.id );
			$( '#wwwml-logo-preview-wrapper' ).empty().append(
				$( '<img>', { src: att.url, alt: '', 'class': 'wwwml-logo-thumb' } )
			);
			$( '#wwwml-prev-logo-container' ).empty().css( {
				'background-image': 'url("' + encodeURI( att.url ) + '")',
				height: '90px'
			} );
		} );
		frame.open();
	} );

	$( '#wwwml-remove-logo-btn' ).on( 'click', function ( e ) {
		e.preventDefault();
		$( '#wwwml_logo_id' ).val( '' );
		$( '#wwwml-logo-preview-wrapper' ).empty();
		$( '#wwwml-prev-logo-container' )
			.css( {
				'background-image': 'none',
				height: 'auto',
				color: $( '#wwwml_accent_color' ).val() || '#00e5ff'
			} )
			.empty()
			.append( $( '<span>', { id: 'wwwml-prev-sitetitle', text: cfg.siteTitle || '' } ) );
	} );

	// "Add my IP" to the whitelist box.
	$( '#wwwml-add-my-ip' ).on( 'click', function () {
		var $box = $( '#wwwml_ip_whitelist' );
		var ip = cfg.currentIp || '';
		if ( ! ip ) {
			return;
		}
		var lines = $box.val().split( /\r?\n/ ).map( function ( l ) {
			return l.split( '#' )[ 0 ].trim();
		} );
		if ( lines.indexOf( ip ) === -1 ) {
			var current = $box.val().replace( /\s+$/, '' );
			$box.val( ( current ? current + '\n' : '' ) + ip + ' # my IP' );
		}
		$box.focus();
	} );

	// Optional "Secured by" credit: show/hide it in the Live Preview.
	$( '#wwwml_show_credit' ).on( 'change', function () {
		$( '#wwwml-prev-footer' ).toggle( this.checked );
	} );
} );
