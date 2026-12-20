/* global tapLangAcf, acf, jQuery */
(function ($) {
	'use strict';

	if ( typeof tapLangAcf === 'undefined' || ! tapLangAcf.active ) { return; }

	var TRANSLATE_ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="currentColor" style="vertical-align:middle;margin-right:3px;flex-shrink:0"><path d="M12.87 15.07l-2.54-2.51.03-.03A17.52 17.52 0 0 0 14.07 6H17V4h-7V2H8v2H1v2h11.17C11.5 7.92 10.44 9.75 9 11.35 8.07 10.32 7.3 9.19 6.69 8h-2c.73 1.63 1.73 3.17 2.98 4.56l-5.09 5.02L4 19l5-5 3.11 3.11.76-2.04zM18.5 10h-2L12 22h2l1.12-3h4.75L21 22h2l-4.5-12zm-2.62 7l1.62-4.33L19.12 17h-3.24z"/></svg>';
	var BTN_LABEL   = TRANSLATE_ICON + tapLangAcf.translateLabel;
	var BTN_LOADING = '<span class="spinner is-active" style="float:none;width:14px;height:14px;margin:0 3px 0 0;vertical-align:middle;"></span>...';

	var TRANSLATABLE_TYPES = [ 'text', 'textarea', 'wysiwyg', 'url' ];

	function translateField( $fieldEl, type ) {
		var $input = type === 'wysiwyg'
			? $fieldEl.find( '.wp-editor-area' )
			: $fieldEl.find( 'input[type="text"], textarea' ).first();

		if ( ! $input.length ) { return; }

		var text;
		if ( type === 'wysiwyg' ) {
			var editorId = $input.attr( 'id' );
			text = ( typeof tinyMCE !== 'undefined' && tinyMCE.get( editorId ) )
				? tinyMCE.get( editorId ).getContent()
				: $input.val();
		} else {
			text = $input.val();
		}

		if ( ! text || ! text.trim() ) { return; }

		var $btn = $fieldEl.find( '.taplang-acf-translate' );
		$btn.prop( 'disabled', true ).html( BTN_LOADING );

		$.ajax( {
			url: tapLangAcf.restUrl + 'taplang/v1/translate',
			method: 'POST',
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', tapLangAcf.restNonce );
			},
			contentType: 'application/json',
			data: JSON.stringify( {
				text:        text,
				source_lang: tapLangAcf.sourceLang,
				target_lang: tapLangAcf.targetLang,
			} ),
			success: function ( response ) {
				$btn.prop( 'disabled', false ).html( BTN_LABEL );
				if ( ! response || ! response.translated_text ) { return; }

				if ( type === 'wysiwyg' ) {
					var edId = $input.attr( 'id' );
					if ( typeof tinyMCE !== 'undefined' && tinyMCE.get( edId ) ) {
						tinyMCE.get( edId ).setContent( response.translated_text );
					} else {
						$input.val( response.translated_text );
					}
				} else {
					$input.val( response.translated_text ).trigger( 'change' );
				}
			},
			error: function () {
				$btn.prop( 'disabled', false ).html( BTN_LABEL );
			},
		} );
	}

	function addTranslateButton( $fieldEl, type ) {
		if ( $fieldEl.find( '.taplang-acf-translate' ).length ) { return; }

		var $btn = $( '<button>', {
			type:  'button',
			class: 'taplang-acf-translate button button-small',
			title: tapLangAcf.translateTitle,
			html:  BTN_LABEL,
			css:   { marginLeft: '8px', display: 'inline-flex', alignItems: 'center' },
		} );

		$fieldEl.find( '.acf-label label' ).after( $btn );

		$btn.on( 'click', function () {
			translateField( $fieldEl, type );
		} );
	}

	// Używa data-type z elementu DOM — działa zarówno w Gutenbergu jak i Classic Editor
	// bez potrzeby czekania na obiekt acf.getField()
	function processFields( $context ) {
		$context.find( '.acf-field' ).each( function () {
			var $el  = $( this );
			var type = $el.data( 'type' ) || '';
			if ( TRANSLATABLE_TYPES.indexOf( type ) !== -1 ) {
				addTranslateButton( $el, type );
			}
		} );
	}

	if ( typeof acf !== 'undefined' ) {
		acf.addAction( 'ready', function () {
			processFields( $( document ) );
		} );
		acf.addAction( 'append', function ( $el ) {
			processFields( $el );
		} );
	} else {
		// Fallback dla Classic Editor gdy acf JS nie był jeszcze załadowany w momencie uruchomienia IIFE
		$( document ).ready( function () {
			processFields( $( document ) );
		} );
	}

}( jQuery ) );
