/**
 * Sizes each Portava join form frame to the form inside it, so the frame
 * grows and shrinks with each step instead of scrolling inside itself.
 *
 * The form posts its height; a message is trusted only from the frame being
 * resized, and only from the origin that frame was pointed at. A number is
 * read and a height set — nothing else crosses. The same logic as the script
 * Portava serves for sites without this plugin (/api/embed/join.js).
 *
 * @package Portava
 */
( function () {
	'use strict';

	if ( window.__portavaJoin ) {
		return;
	}
	window.__portavaJoin = true;

	window.addEventListener( 'message', function ( event ) {
		var data = event.data;
		if ( ! data || data.type !== 'portava:join:height' || typeof data.height !== 'number' ) {
			return;
		}
		var frames = document.querySelectorAll( 'iframe[data-portava-join]' );
		for ( var i = 0; i < frames.length; i++ ) {
			var frame = frames[ i ];
			if ( frame.contentWindow !== event.source ) {
				continue;
			}
			var origin;
			try {
				origin = new URL( frame.src, window.location.href ).origin;
			} catch ( e ) {
				return;
			}
			if ( origin !== event.origin ) {
				return;
			}
			frame.style.height = Math.max( 240, Math.min( Math.ceil( data.height ), 20000 ) ) + 'px';
			frame.style.minHeight = '0';
			return;
		}
	} );
} )();
