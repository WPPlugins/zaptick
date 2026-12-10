jQuery( function ( $ ) {
	// "Send to Zaptick as": the key box is only for typing a key by hand
	// ("Custom field" / "Another custom field"); fields picked from the
	// Zaptick list need no key.
	function syncRow( $select ) {
		var $row = $select.closest( 'tr' );
		var $key = $row.find( '.zt-cf-key' );
		var custom = $select.val() === 'custom';

		if ( custom && ! $key.val() ) {
			$key.val( $key.data( 'suggest' ) );
		}
		$key.toggle( custom );
		$row.find( '.zt-cf-missing' ).toggle( custom );
		syncDim( $row );
	}

	// Grey out rows that send nothing.
	function syncDim( $row ) {
		var off = $row.find( '.zt-send-as' ).val() === '' && ! $row.find( '.zt-col-tag input' ).is( ':checked' );
		$row.toggleClass( 'zt-row-off', off );
	}

	$( document ).on( 'change', '.zt-send-as', function () {
		syncRow( $( this ) );
	} );

	// A key typed by hand: drop the "not found" note until the page reloads.
	$( document ).on( 'input', '.zt-cf-key', function () {
		$( this ).closest( 'td' ).find( '.zt-cf-missing' ).remove();
	} );

	$( document ).on( 'change', '.zt-col-tag input', function () {
		syncDim( $( this ).closest( 'tr' ) );
	} );

	// Show / hide the API key.
	$( document ).on( 'click', '.zt-reveal', function () {
		var $btn = $( this );
		var $input = $( '#' + $btn.data( 'target' ) );
		var show = $input.attr( 'type' ) === 'password';
		$input.attr( 'type', show ? 'text' : 'password' );
		$btn.text( show ? $btn.data( 'hide' ) : $btn.data( 'show' ) );
	} );

	// Buttons that wait on Zaptick (it can take ~16 s): show progress, block double clicks.
	$( 'form' ).on( 'submit', function () {
		var $buttons = $( this ).find( 'button[data-busy]' );
		if ( this.id ) {
			$buttons = $buttons.add( 'button[data-busy][form="' + this.id + '"]' );
		}
		// After this tick, so the form is already on its way.
		setTimeout( function () {
			$buttons.each( function () {
				$( this ).prop( 'disabled', true ).text( $( this ).data( 'busy' ) );
			} );
		}, 0 );
	} );

	// Warn before leaving a form screen with unsaved changes.
	var dirty = false;

	// "+ Add custom field": a Zaptick key typed by hand + the form field that fills it.
	$( document ).on( 'click', '.zt-extra-add', function () {
		var $box = $( this ).closest( '.zt-extra' );
		var $body = $box.find( '.zt-extra-rows' );
		var next = parseInt( $body.attr( 'data-next' ), 10 ) || 0;
		var html = $( '#zt-extra-template' ).html().replace( /__i__/g, String( next ) );
		var $row = $( $.parseHTML( $.trim( html ) ) ).filter( 'tr' );

		$body.attr( 'data-next', next + 1 ).append( $row );
		$box.find( '.zt-extra-table' ).prop( 'hidden', false );
		$row.find( '.zt-extra-key' ).trigger( 'focus' );
		dirty = true;
	} );

	$( document ).on( 'click', '.zt-extra-remove', function () {
		var $box = $( this ).closest( '.zt-extra' );
		$( this ).closest( 'tr' ).remove();
		if ( ! $box.find( '.zt-extra-rows tr' ).length ) {
			$box.find( '.zt-extra-table' ).prop( 'hidden', true );
		}
		dirty = true;
	} );
	$( '#zt-form' ).on( 'change input', function () {
		dirty = true;
	} );
	$( document ).on( 'click', 'button[form="zt-form"]', function () {
		dirty = false;
	} );
	$( '#zt-form' ).on( 'submit', function () {
		dirty = false;
	} );
	$( window ).on( 'beforeunload', function () {
		if ( dirty ) {
			return true;
		}
	} );
} );
