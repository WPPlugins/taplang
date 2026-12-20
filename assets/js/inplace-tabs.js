/* global jQuery */
/**
 * Zakładki języków w panelu tłumaczeń w miejscu (produkt, term).
 *
 * Nieaktywne panele są przesuwane poza ekran, a nie ukrywane `display:none` —
 * TinyMCE inicjalizowany w ukrytym kontenerze dostaje zerową wysokość.
 */
( function ( $ ) {
	'use strict';

	function activate( $root, lang, focus ) {
		var $tabs   = $root.find( '.taplang-inplace__tab' );
		var $panels = $root.find( '.taplang-inplace__panel' );
		var $tab    = $tabs.filter( '[data-lang="' + lang + '"]' );

		if ( ! $tab.length ) {
			return;
		}

		$tabs.removeClass( 'is-active' ).attr( { 'aria-selected': 'false', tabindex: '-1' } );
		$tab.addClass( 'is-active' ).attr( { 'aria-selected': 'true', tabindex: '0' } );
		$panels.removeClass( 'is-active' ).filter( '[data-lang="' + lang + '"]' ).addClass( 'is-active' );

		if ( focus ) {
			$tab.trigger( 'focus' );
		}

		// Edytor zainicjalizowany poza ekranem bywa źle zwymiarowany — odśwież po pokazaniu.
		if ( window.tinymce ) {
			$panels.filter( '.is-active' ).find( 'textarea.wp-editor-area' ).each( function () {
				var editor = window.tinymce.get( this.id );
				if ( editor ) {
					editor.fire( 'ResizeEditor' );
				}
			} );
		}
	}

	function editorFor( $control ) {
		var id = $control.attr( 'id' );
		var editor = id && window.tinymce ? window.tinymce.get( id ) : null;

		return editor && ! editor.isHidden() ? editor : null;
	}

	function getValue( $control ) {
		var editor = editorFor( $control );

		return $.trim( editor ? editor.getContent() : String( $control.val() || '' ) );
	}

	function setValue( $control, value ) {
		var editor = editorFor( $control );

		if ( editor ) {
			editor.setContent( value );
			editor.save();
		}
		$control.val( value ).trigger( 'change' );
	}

	/** Pola, które tłumaczy serwer: pola obiektu + elementy spoza panelu (np. opisy wariantów). */
	function collect( $root, lang ) {
		var $panel = $root.find( '.taplang-inplace__panel[data-lang="' + lang + '"]' );
		var fields = {};
		var extra  = {};

		$panel.find( '.taplang-inplace__field' ).each( function () {
			fields[ $( this ).data( 'field' ) ] = $( this ).find( 'input[type="text"], textarea' ).first();
		} );

		$( '[data-taplang-i18n-key][data-lang="' + lang + '"]' ).each( function () {
			extra[ $( this ).data( 'taplang-i18n-key' ) ] = $( this );
		} );

		return { fields: fields, extra: extra };
	}

	function translateTab( $root, lang, $button, $message ) {
		var config  = window.tapLangInPlace;
		var targets = collect( $root, lang );
		var filled  = false;

		$.each( targets.fields, function ( key, $control ) {
			if ( 'slug' !== key && $control.length && getValue( $control ) ) {
				filled = true;
			}
		} );

		if ( filled && ! window.confirm( config.i18n.overwrite ) ) {
			return;
		}

		$button.prop( 'disabled', true );
		$message.text( config.i18n.translating );

		window.wp.apiFetch( {
			path: config.path,
			method: 'POST',
			data: {
				object_type: $root.data( 'object-type' ),
				object_id: $root.data( 'object-id' ),
				lang: lang,
				extra_keys: Object.keys( targets.extra )
			}
		} ).then( function ( response ) {
			var values = response.values || {};

			$.each( values, function ( key, value ) {
				var $control = targets.fields[ key ] || targets.extra[ key ];
				if ( $control && $control.length && 'slug' !== key ) {
					setValue( $control, value );
				}
			} );

			// Slug tylko, gdy pusty — ręcznie ustawiony adres zostaje.
			if ( response.slug && targets.fields.slug && targets.fields.slug.length && ! getValue( targets.fields.slug ) ) {
				setValue( targets.fields.slug, response.slug );
			}

			$message.text( $.isEmptyObject( response.errors || {} ) ? config.i18n.done : config.i18n.partial );
		} ).catch( function ( error ) {
			$message.text( ( error && error.message ) ? error.message : config.i18n.failed );
		} ).finally( function () {
			$button.prop( 'disabled', false );
		} );
	}

	$( function () {
		$( '.taplang-inplace' ).each( function () {
			var $root = $( this );

			if ( window.tapLangInPlace && window.wp && window.wp.apiFetch ) {
				$root.find( '.taplang-inplace__actions' ).each( function () {
					var $slot    = $( this );
					var lang     = $slot.data( 'lang' );
					var $button  = $( '<button type="button" class="button button-small"></button>' ).text( window.tapLangInPlace.i18n.translate );
					var $message = $( '<span class="taplang-inplace__message" role="status" aria-live="polite"></span>' );

					$button.on( 'click', function () {
						translateTab( $root, lang, $button, $message );
					} );
					$slot.append( $button, ' ', $message );
				} );
			}

			$root.find( '.taplang-inplace__tab' ).attr( 'tabindex', function () {
				return $( this ).hasClass( 'is-active' ) ? '0' : '-1';
			} );

			$root.on( 'click', '.taplang-inplace__tab', function () {
				activate( $root, $( this ).data( 'lang' ), false );
			} );

			// Strzałki między zakładkami (wzorzec WAI-ARIA tablist).
			$root.on( 'keydown', '.taplang-inplace__tab', function ( event ) {
				var $tabs = $root.find( '.taplang-inplace__tab' );
				var index = $tabs.index( this );

				if ( 'ArrowRight' === event.key || 'ArrowLeft' === event.key ) {
					event.preventDefault();
					index = ( index + ( 'ArrowRight' === event.key ? 1 : -1 ) + $tabs.length ) % $tabs.length;
					activate( $root, $tabs.eq( index ).data( 'lang' ), true );
				}
			} );

			// Link z kolumny listy: …post.php?post=5&action=edit#taplang-inplace-en
			var match = /^#taplang-inplace-(.+)$/.exec( window.location.hash );
			if ( match ) {
				activate( $root, match[ 1 ], false );
				$root.closest( '.postbox, .taplang-inplace-term' ).get( 0 ).scrollIntoView();
			}
		} );
	} );
}( jQuery ) );
