jQuery( function() {
	jQuery( '.switch-team' ).on( 'click', function() {
		var id = jQuery( '.wpcm-dashboard' ).find( '[name=team_select]' ).val();
		jQuery.ajax( {
			url: 'admin.php?page=wpcm-dashboard',
			method: 'post',
			data: { team_select: id },
			success: function( data ) {
				window.location.reload( data );
			}
		} );
	} );
} );
