/* Cart Recovery admin: the copy button of the prepared cart link. Plain script, no build step. */
( function () {
	'use strict';

	function done( button ) {
		var label = button.getAttribute( 'data-drovne-crl-label' ) || button.textContent;
		button.setAttribute( 'data-drovne-crl-label', label );
		button.textContent = ( window.drovneCrlAdmin && window.drovneCrlAdmin.copied ) || label;
		window.setTimeout( function () {
			button.textContent = label;
		}, 2000 );
	}

	// Older way, for plain http sites and browsers that refuse the clipboard: the text stays selected anyway.
	function fallback( field, button ) {
		field.focus();
		field.select();
		try {
			if ( document.execCommand( 'copy' ) ) {
				done( button );
			}
		} catch ( e ) {
			// Nothing else to do: the manager can copy the selected text.
		}
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-drovne-crl-copy]' );
		if ( ! button ) {
			return;
		}

		var field = document.getElementById( button.getAttribute( 'data-drovne-crl-copy' ) );
		if ( ! field ) {
			return;
		}

		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( field.value ).then(
				function () {
					done( button );
				},
				function () {
					fallback( field, button );
				}
			);
			return;
		}

		fallback( field, button );
	} );
}() );
