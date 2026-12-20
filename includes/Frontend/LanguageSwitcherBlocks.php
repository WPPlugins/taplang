<?php

namespace TapLang\Frontend;

use TapLang\Core\Language;

defined( 'ABSPATH' ) || exit;

/**
 * Bloki przełącznika języków dla motywów blokowych (edytor witryny).
 *
 * - `taplang/language-switcher` — samodzielny blok, renderuje ten sam szablon co shortcode.
 * - `taplang/navigation-language-switcher` — tylko wewnątrz bloku Nawigacja; renderuje
 *   pozycje `<li>` w markupie bloków nawigacji rdzenia, więc wygląda jak natywne menu
 *   (lista języków lub podmenu z bieżącym językiem jako nagłówkiem).
 *
 * Blok Nawigacja dopuszcza tylko wybrane bloki potomne, ale edytor wpuszcza też blok,
 * który sam deklaruje `parent: core/navigation` — stąd dwa osobne bloki.
 */
class LanguageSwitcherBlocks {

	public const BLOCK     = 'taplang/language-switcher';
	public const NAV_BLOCK = 'taplang/navigation-language-switcher';

	private const EDITOR_SCRIPT = 'taplang-switcher-blocks';
	private const NAV_STYLE     = 'taplang-navigation-switcher';
	private const BLOCK_STYLE   = 'taplang-switcher-block';

	public function __construct( private readonly LanguageSwitcher $switcher ) {}

	public function register(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			self::EDITOR_SCRIPT,
			TAPLANG_URL . 'assets/js/blocks/language-switcher.js',
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data' ],
			TAPLANG_VERSION,
			true
		);

		// Bez pliku — same reguły inline, potrzebne niezależnie od „Wyglądu przełącznika”
		// (motyw nie zna klas pozycji bez tłumaczenia).
		wp_register_style( self::NAV_STYLE, false, [], TAPLANG_VERSION );
		wp_add_inline_style(
			self::NAV_STYLE,
			'.taplang-nav-switcher__item--no-translation>.wp-block-navigation-item__content{opacity:.5;cursor:default}'
			. '.taplang-nav-switcher .wp-block-navigation-item__label{display:inline-flex;align-items:center;gap:4px}'
			. '.taplang-nav-switcher .taplang-switcher__flag{margin-right:0!important}'
		);

		// Sam układ (bez kolorów i ramek) — motyw blokowy nie ma stylów dla listy przełącznika,
		// więc w trybie „Dopasuj do motywu” byłaby to pionowa lista z punktorami, a podmenu
		// listy rozwijanej nigdy by się nie chowało.
		$root = '.wp-block-taplang-language-switcher';
		wp_register_style( self::BLOCK_STYLE, false, [], TAPLANG_VERSION );
		wp_add_inline_style(
			self::BLOCK_STYLE,
			"{$root} .taplang-switcher{display:flex;flex-wrap:wrap;align-items:center;gap:.75em;margin:0;padding:0;list-style:none}"
			. "{$root} .taplang-switcher__item{list-style:none;margin:0}"
			. "{$root} .taplang-switcher__link{display:inline-flex;align-items:center;gap:4px}"
			. "{$root} .taplang-switcher__link--no-translation{opacity:.5}"
			. "{$root} .taplang-switcher--dropdown .taplang-switcher__item--current{position:relative}"
			. "{$root} .taplang-switcher--dropdown .sub-menu{display:none;position:absolute;top:100%;left:0;z-index:100;margin:0;padding:.5em;list-style:none;background:var(--wp--preset--color--base,#fff);box-shadow:0 2px 8px rgba(0,0,0,.12);white-space:nowrap}"
			. "{$root} .taplang-switcher--dropdown .taplang-switcher__item--current:hover>.sub-menu,"
			. "{$root} .taplang-switcher--dropdown .taplang-switcher__item--current:focus-within>.sub-menu{display:block}"
		);

		$attributes = static fn( string $default_style ): array => [
			'style' => [
				'type'    => 'string',
				'enum'    => [ 'list', 'dropdown' ],
				'default' => $default_style,
			],
			'flags' => [
				'type'    => 'string',
				'enum'    => array_merge( [ '' ], LanguageSwitcher::FLAG_MODES ),
				'default' => '',
			],
		];
		$keywords = [ __( 'language', 'taplang' ), __( 'translation', 'taplang' ), __( 'flag', 'taplang' ) ];

		register_block_type( self::BLOCK, [
			'api_version'           => 3,
			'title'                 => __( 'Language Switcher', 'taplang' ),
			'description'           => __( 'Links to the current page in the other languages of the site.', 'taplang' ),
			'category'              => 'widgets',
			'icon'                  => 'translation',
			'keywords'              => $keywords,
			'attributes'            => $attributes( 'list' ),
			'supports'              => [
				'html'       => false,
				'spacing'    => [ 'margin' => true, 'padding' => true ],
				'typography' => [ 'fontSize' => true ],
				'color'      => [ 'text' => true, 'background' => true, 'link' => true ],
			],
			'editor_script_handles' => [ self::EDITOR_SCRIPT ],
			'style_handles'         => [ self::BLOCK_STYLE ],
			'render_callback'       => [ $this, 'render_block' ],
		] );

		register_block_type( self::NAV_BLOCK, [
			'api_version'           => 3,
			'title'                 => __( 'Language Switcher', 'taplang' ),
			'description'           => __( 'Languages as navigation menu items: a list or a submenu.', 'taplang' ),
			'category'              => 'widgets',
			'icon'                  => 'translation',
			'keywords'              => $keywords,
			'parent'                => [ 'core/navigation' ],
			'uses_context'          => [ 'showSubmenuIcon' ],
			'attributes'            => $attributes( 'dropdown' ),
			'supports'              => [ 'html' => false, 'reusable' => false ],
			'editor_script_handles' => [ self::EDITOR_SCRIPT ],
			'style_handles'         => [ self::NAV_STYLE ],
			'render_callback'       => [ $this, 'render_navigation_block' ],
		] );
	}

	/** Dane do podglądu w edytorze (podgląd liczony po stronie JS — bez żądań REST). */
	public function localize_editor_data(): void {
		$manager   = $this->switcher->get_language_manager();
		$default   = $manager->get_default_language();
		$languages = [];

		foreach ( $manager->get_public_languages() as $code => $language ) {
			$languages[] = [
				'code'    => (string) $code,
				'name'    => $language->native_name,
				'flagUrl' => Language::get_flag_url( (string) $code ),
			];
		}

		wp_localize_script( self::EDITOR_SCRIPT, 'tapLangSwitcherBlock', [
			'languages'  => $languages,
			'current'    => $default ? $default->code : '',
			'globalFlag' => (string) get_option( 'taplang_switcher_show_flags', 'flag_name' ),
			'i18n'       => [
				'settings'      => __( 'Switcher settings', 'taplang' ),
				'style'         => __( 'Display', 'taplang' ),
				'list'          => __( 'List', 'taplang' ),
				'dropdown'      => __( 'Dropdown list', 'taplang' ),
				'submenu'       => __( 'Submenu', 'taplang' ),
				'flags'         => __( 'Flags', 'taplang' ),
				'flagsDefault'  => __( 'As in TapLang settings', 'taplang' ),
				'flagName'      => __( 'Flag and language name', 'taplang' ),
				'flagCode'      => __( 'Flag and code (PL, EN…)', 'taplang' ),
				'flagOnly'      => __( 'Flag only', 'taplang' ),
				'noFlags'       => __( 'No flags', 'taplang' ),
				'noLanguages'   => __( 'Add at least two languages in TapLang settings to use the switcher.', 'taplang' ),
				'previewNotice' => __( 'Preview — on the site the links lead to the current page in each language.', 'taplang' ),
			],
		] );
	}

	/** Podgląd w edytorze stylujemy tak jak front: arkusz wtyczki tylko w trybie „Domyślny styl wtyczki”. */
	public function enqueue_editor_preview_style(): void {
		if ( is_admin() ) {
			$this->switcher->enqueue_style();
		}
	}

	/** @param array<string,mixed> $attributes */
	public function render_block( array $attributes ): string {
		$html = $this->switcher->render( self::switcher_args( $attributes ) );
		if ( '' === trim( $html ) ) {
			return '';
		}

		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}

	/**
	 * @param array<string,mixed> $attributes
	 * @param string              $content
	 * @param \WP_Block|null      $block
	 */
	public function render_navigation_block( array $attributes, $content = '', $block = null ): string {
		$manager   = $this->switcher->get_language_manager();
		$languages = $manager->get_public_languages();
		if ( count( $languages ) < 2 ) {
			return '';
		}

		$current   = $manager->get_current_language();
		$urls      = $this->switcher->get_urls_for_current_request();
		$args      = self::switcher_args( $attributes );
		$flag_mode = LanguageSwitcher::resolve_flag_mode( $args );

		if ( 'dropdown' !== $args['style'] ) {
			$html = '';
			foreach ( $languages as $code => $language ) {
				$html .= self::nav_item( (string) $code, $language->native_name, $flag_mode, $urls[ $code ] ?? null, $code === $current->code );
			}
			return $html;
		}

		$submenu = '';
		foreach ( $languages as $code => $language ) {
			if ( $code !== $current->code ) {
				$submenu .= self::nav_item( (string) $code, $language->native_name, $flag_mode, $urls[ $code ] ?? null, false );
			}
		}

		$show_icon = $block instanceof \WP_Block && ! empty( $block->context['showSubmenuIcon'] );
		$icon      = '';
		if ( $show_icon && function_exists( 'block_core_shared_navigation_render_submenu_icon' ) ) {
			$icon = '<span class="wp-block-navigation__submenu-icon">' . block_core_shared_navigation_render_submenu_icon() . '</span>';
		}

		// Bez przycisku i bez klasy open-on-hover-click: podmenu otwiera CSS rdzenia
		// (:hover i :focus-within), więc działa także bez skryptu interakcji Nawigacji.
		// Nagłówek musi przyjmować fokus klawiatury (:focus-within otwiera podmenu) — link do
		// bieżącej strony, a gdy resolver go nie zna (strona bez grupy tłumaczeń) — tabindex.
		$current_url = $urls[ $current->code ] ?? '';
		$head        = '<a class="wp-block-navigation-item__content"'
			. ( '' !== $current_url ? ' href="' . esc_url( $current_url ) . '"' : ' tabindex="0"' )
			. ' lang="' . esc_attr( $current->code ) . '">'
			. '<span class="wp-block-navigation-item__label">'
			. LanguageSwitcher::label_html( $current->code, $current->native_name, $flag_mode )
			. '</span></a>';

		return '<li class="wp-block-navigation-item has-child wp-block-navigation-submenu taplang-nav-switcher">'
			. $head
			. $icon
			. '<ul class="wp-block-navigation__submenu-container wp-block-navigation-submenu">' . $submenu . '</ul>'
			. '</li>';
	}

	/**
	 * @param array<string,mixed> $attributes
	 * @return array{style:string,flag_mode:string}
	 */
	public static function switcher_args( array $attributes ): array {
		return [
			'style'     => 'dropdown' === ( $attributes['style'] ?? '' ) ? 'dropdown' : 'list',
			'flag_mode' => (string) ( $attributes['flags'] ?? '' ),
		];
	}

	private static function nav_item( string $code, string $native_name, string $flag_mode, ?string $url, bool $is_current ): string {
		$classes = 'wp-block-navigation-item wp-block-navigation-link taplang-nav-switcher taplang-nav-switcher__item';
		$label   = '<span class="wp-block-navigation-item__label">'
			. LanguageSwitcher::label_html( $code, $native_name, $flag_mode )
			. '</span>';
		$title   = 'flag' === $flag_mode ? ' title="' . esc_attr( $native_name ) . '"' : '';

		if ( $is_current ) {
			$classes .= ' current-menu-item';
		} elseif ( ! $url ) {
			$classes .= ' taplang-nav-switcher__item--no-translation';
		}

		if ( $url ) {
			$inner = '<a class="wp-block-navigation-item__content" href="' . esc_url( $url ) . '"'
				. ' lang="' . esc_attr( $code ) . '" hreflang="' . esc_attr( $code ) . '"'
				. ( $is_current ? ' aria-current="true"' : '' ) . $title . '>' . $label . '</a>';
		} else {
			$inner = '<span class="wp-block-navigation-item__content"' . $title . '>' . $label . '</span>';
		}

		return '<li class="' . esc_attr( $classes ) . '">' . $inner . '</li>';
	}
}
