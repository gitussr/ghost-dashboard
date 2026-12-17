/**
 * Ghost Dashboard — module screens: confirm destructive forms, media picker.
 * Copyright (C) 2026 Chiranjit Karmakar — https://chiranjitkarmakar.com
 * Licensed under GPL-2.0-or-later. See LICENSE.txt.
 */
( function () {
	'use strict';

	document.addEventListener( 'submit', function ( e ) {
		var form = e.target.closest ? e.target.closest( '[data-gd-confirm]' ) : null;
		if ( form && ! window.confirm( form.getAttribute( 'data-gd-confirm' ) ) ) {
			e.preventDefault();
		}
	} );

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.gd-media' ) : null;
		if ( ! btn || ! window.wp || ! wp.media ) {
			return;
		}
		e.preventDefault();
		var input = document.getElementById( btn.getAttribute( 'data-target' ) );
		var frame = wp.media( { title: btn.textContent, library: { type: 'image' }, multiple: false } );
		frame.on( 'select', function () {
			var file = frame.state().get( 'selection' ).first().toJSON();
			if ( input ) {
				input.value = file.url;
			}
		} );
		frame.open();
	} );
}() );
