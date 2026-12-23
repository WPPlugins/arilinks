/*! AriLinks – https://www.arihub.com/ */
( function () {
	'use strict';

	var data = window.AriLinksData;
	if ( ! data || ! data.url ) {
		return;
	}

	function send( id ) {
		var body = new FormData();
		body.append( 'id', id );
		if ( navigator.sendBeacon && navigator.sendBeacon( data.url, body ) ) {
			return;
		}
		if ( window.fetch ) {
			fetch( data.url, { method: 'POST', body: body, keepalive: true, credentials: 'omit' } ).catch( function () {} );
		}
	}

	function onClick( e ) {
		// Left click and middle click (open in new tab) both count; right click does not.
		if ( 'auxclick' === e.type && 1 !== e.button ) {
			return;
		}
		var a = e.target && e.target.closest ? e.target.closest( 'a[data-arilink]' ) : null;
		if ( a ) {
			send( a.getAttribute( 'data-arilink' ) );
		}
	}

	document.addEventListener( 'click', onClick );
	document.addEventListener( 'auxclick', onClick );
} )();
