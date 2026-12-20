/**
 * Bloki przełącznika języków — edytor.
 *
 * Definicje (tytuł, atrybuty, parent, supports) przychodzą z PHP (register_block_type),
 * tu dokładamy tylko edycję. Oba bloki są dynamiczne: save() zwraca null, a podgląd
 * składamy z danych tapLangSwitcherBlock zamiast pytać serwer o render.
 */
( function ( wp, data ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! data ) {
		return;
	}

	var el                = wp.element.createElement;
	var Fragment          = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps     = wp.blockEditor.useBlockProps;
	var PanelBody         = wp.components.PanelBody;
	var SelectControl     = wp.components.SelectControl;
	var t                 = data.i18n || {};
	var languages         = data.languages || [];

	function resolveFlagMode( flags ) {
		return flags || data.globalFlag || 'flag_name';
	}

	function label( lang, mode ) {
		var parts = [];

		if ( 'none' !== mode && lang.flagUrl ) {
			parts.push( el( 'img', {
				key: 'flag',
				className: 'taplang-switcher__flag',
				src: lang.flagUrl,
				width: 20,
				height: 15,
				alt: '',
				style: { verticalAlign: 'middle', marginRight: '6px', display: 'inline-block' }
			} ) );
		}
		if ( 'none' === mode || 'flag_code' === mode ) {
			parts.push( el( 'span', { key: 'code', className: 'taplang-switcher__code' }, lang.code.toUpperCase() ) );
		}
		if ( 'none' === mode || 'flag_name' === mode ) {
			parts.push( el( 'span', { key: 'name', className: 'taplang-switcher__name' }, lang.name ) );
		}

		return parts;
	}

	function currentLanguage() {
		for ( var i = 0; i < languages.length; i++ ) {
			if ( languages[ i ].code === data.current ) {
				return languages[ i ];
			}
		}
		return languages[ 0 ];
	}

	function controls( attributes, setAttributes, dropdownLabel ) {
		return el( InspectorControls, null,
			el( PanelBody, { title: t.settings },
				el( SelectControl, {
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
					label: t.style,
					value: attributes.style,
					options: [
						{ label: t.list, value: 'list' },
						{ label: dropdownLabel, value: 'dropdown' }
					],
					onChange: function ( value ) { setAttributes( { style: value } ); }
				} ),
				el( 'div', { style: { height: '16px' } } ),
				el( SelectControl, {
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
					label: t.flags,
					value: attributes.flags,
					options: [
						{ label: t.flagsDefault, value: '' },
						{ label: t.flagName, value: 'flag_name' },
						{ label: t.flagCode, value: 'flag_code' },
						{ label: t.flagOnly, value: 'flag' },
						{ label: t.noFlags, value: 'none' }
					],
					onChange: function ( value ) { setAttributes( { flags: value } ); }
				} ),
				el( 'p', { className: 'components-base-control__help', style: { marginTop: '16px' } }, t.previewNotice )
			)
		);
	}

	/* ---------- Samodzielny blok: ten sam markup co szablon shortcode'u ---------- */

	function StandaloneEdit( props ) {
		var attributes = props.attributes;
		var blockProps = useBlockProps();
		var mode       = resolveFlagMode( attributes.flags );
		var current    = currentLanguage();
		var preview;

		if ( languages.length < 2 ) {
			preview = el( 'p', { className: 'taplang-switcher__empty' }, t.noLanguages );
		} else if ( 'dropdown' === attributes.style ) {
			preview = el( 'ul', { className: 'taplang-switcher taplang-switcher--dropdown' },
				el( 'li', { className: 'taplang-switcher__item taplang-switcher__item--current menu-item-has-children' },
					el( 'span', { className: 'taplang-switcher__link' }, label( current, mode ) )
				)
			);
		} else {
			preview = el( 'ul', { className: 'taplang-switcher' },
				languages.map( function ( lang ) {
					var isCurrent = lang.code === current.code;
					return el( 'li', {
						key: lang.code,
						className: 'taplang-switcher__item' + ( isCurrent ? ' taplang-switcher__item--current' : '' )
					}, el( 'span', { className: 'taplang-switcher__link' }, label( lang, mode ) ) );
				} )
			);
		}

		return el( Fragment, null,
			controls( attributes, props.setAttributes, t.dropdown ),
			el( 'div', blockProps, preview )
		);
	}

	/* ---------- Wariant w bloku Nawigacja: pozycje menu rdzenia ---------- */

	function navItem( lang, mode, key ) {
		return el( 'span', { key: key, className: 'wp-block-navigation-item__content' },
			el( 'span', { className: 'wp-block-navigation-item__label', style: { display: 'inline-flex', alignItems: 'center', gap: '4px' } },
				label( lang, mode )
			)
		);
	}

	function NavigationEdit( props ) {
		var attributes = props.attributes;
		var mode       = resolveFlagMode( attributes.flags );
		var current    = currentLanguage();
		var isDropdown = 'dropdown' === attributes.style;
		var blockProps = useBlockProps( {
			className: 'wp-block-navigation-item taplang-nav-switcher' + ( isDropdown ? ' has-child' : '' ),
			style: isDropdown ? undefined : { display: 'flex', gap: 'inherit' }
		} );
		var content;

		if ( languages.length < 2 ) {
			content = el( 'span', { className: 'wp-block-navigation-item__content' }, t.noLanguages );
		} else if ( isDropdown ) {
			content = navItem( current, mode, 'current' );
		} else {
			content = languages.map( function ( lang ) {
				return navItem( lang, mode, lang.code );
			} );
		}

		return el( Fragment, null,
			controls( attributes, props.setAttributes, t.submenu ),
			el( 'li', blockProps, content )
		);
	}

	var icon = el( 'svg', { xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', width: 24, height: 24, 'aria-hidden': true },
		el( 'path', { d: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm6.93 8h-3.02a14.7 14.7 0 0 0-1.3-5.6A7.02 7.02 0 0 1 18.93 11ZM12 5.04c.9 1.2 1.77 3.32 1.9 5.96h-3.8c.13-2.64 1-4.76 1.9-5.96ZM9.39 5.4A14.7 14.7 0 0 0 8.09 11H5.07a7.02 7.02 0 0 1 4.32-5.6ZM5.07 13h3.02c.12 2.1.58 4.04 1.3 5.6A7.02 7.02 0 0 1 5.07 13ZM12 18.96c-.9-1.2-1.77-3.32-1.9-5.96h3.8c-.13 2.64-1 4.76-1.9 5.96Zm2.61-.36c.72-1.56 1.18-3.5 1.3-5.6h3.02a7.02 7.02 0 0 1-4.32 5.6Z' } )
	);

	wp.blocks.registerBlockType( 'taplang/language-switcher', {
		icon: icon,
		edit: StandaloneEdit,
		save: function () { return null; }
	} );

	wp.blocks.registerBlockType( 'taplang/navigation-language-switcher', {
		icon: icon,
		edit: NavigationEdit,
		save: function () { return null; }
	} );
}( window.wp, window.tapLangSwitcherBlock ) );
