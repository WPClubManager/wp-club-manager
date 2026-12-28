jQuery( function( $ ) {

	$( '.button-next' ).on( 'click', function() {
		$( '.wpcm-setup-content' ).block( {
			message: null,
			overlayCSS: {
				background: '#fff',
				opacity: 0.6
			}
		} );
		return true;
	} );

	$( '#wpcm-location-picker' ).locationpicker( {
		location: {
			latitude: Number( $( '.wpcm-latitude' ).val() ),
			longitude: Number( $( '.wpcm-longitude' ).val() )
		},
		radius: 0,
		inputBinding: {
			latitudeInput: $( '.wpcm-latitude' ),
			longitudeInput: $( '.wpcm-longitude' ),
			locationNameInput: $( '.wpcm-address' )
		},
		enableAutocomplete: true
	} );

} );
