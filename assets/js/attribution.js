/**
 * Zaptick form connector — attribution capture.
 * Stores UTM parameters and ad click IDs from the landing URL in a
 * first-party cookie so they can be attached to any later form submission.
 * Last-touch: if the URL carries any tracked parameter, the stored set is
 * replaced; otherwise the existing cookie is left as is.
 */
( function () {
	try {
		var cfg = window.zaptickAttr || {};
		var name = cfg.cookie || 'zaptick_attr';
		var days = parseInt( cfg.days, 10 ) || 90;
		var keys = cfg.keys || [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid', 'ttclid' ];

		var params = new URLSearchParams( window.location.search );
		var found = {};
		var any = false;

		for ( var i = 0; i < keys.length; i++ ) {
			var v = params.get( keys[ i ] );
			if ( v ) {
				found[ keys[ i ] ] = v.substring( 0, 255 );
				any = true;
			}
		}

		if ( ! any ) {
			return;
		}

		var expires = new Date( Date.now() + days * 864e5 ).toUTCString();
		var secure = window.location.protocol === 'https:' ? '; Secure' : '';
		document.cookie = name + '=' + encodeURIComponent( JSON.stringify( found ) ) +
			'; expires=' + expires + '; path=/; SameSite=Lax' + secure;
	} catch ( e ) {
		// Never break the page over attribution.
	}
} )();
