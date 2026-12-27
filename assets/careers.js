( function () {
	'use strict';

	function check( form ) {
		var input = form.querySelector( 'input[type="file"]' );
		var out = form.querySelector( '[data-megv-jb-error="cv"]' );
		var file = input && input.files && input.files[ 0 ];
		var message = '';

		if ( file && ! /\.(pdf|docx?)$/i.test( file.name ) ) {
			message = form.getAttribute( 'data-type-error' );
		} else if ( file && file.size > Number( form.getAttribute( 'data-max' ) ) ) {
			message = form.getAttribute( 'data-size-error' );
		}
		if ( ! input ) {
			return true;
		}
		out.textContent = message;
		input.setCustomValidity( message );
		if ( message ) {
			input.setAttribute( 'aria-invalid', 'true' );
			input.setAttribute( 'aria-describedby', out.id );
		} else {
			input.removeAttribute( 'aria-invalid' );
		}
		return ! message;
	}

	document.querySelectorAll( 'form.megv-jb-form' ).forEach( function ( form ) {
		var button = form.querySelector( '.megv-jb-submit' );
		var label = button.textContent;

		form.addEventListener( 'change', function ( event ) {
			if ( 'file' === event.target.type ) {
				check( form );
			}
		} );
		form.addEventListener( 'submit', function ( event ) {
			if ( ! check( form ) || button.disabled ) {
				event.preventDefault();
				return;
			}
			button.disabled = true;
			button.textContent = form.getAttribute( 'data-sending' );
		} );
		// Coming back with the browser's Back button must leave the form usable.
		window.addEventListener( 'pageshow', function () {
			button.disabled = false;
			button.textContent = label;
		} );
	} );
}() );
