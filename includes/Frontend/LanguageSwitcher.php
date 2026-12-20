<?php

namespace TapLang\Frontend;

use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;
use TapLang\Core\TaxonomyRelationManager;

defined( 'ABSPATH' ) || exit;

class LanguageSwitcher {

	/** Tryby wyświetlania flag — te same co w ustawieniu „Flagi". */
	public const FLAG_MODES = [ 'flag_name', 'flag_code', 'flag', 'none' ];

	private TranslationUrlResolver $url_resolver;

	public function __construct(
		private readonly LanguageManager $language_manager,
		?TranslationUrlResolver $url_resolver = null,
	) {
		$this->url_resolver = $url_resolver ?? new TranslationUrlResolver(
			new PostRelationManager(),
			new TaxonomyRelationManager()
		);
	}

	public function register_shortcode(): void {
		add_shortcode( 'taplang_switcher', [ $this, 'render_shortcode' ] );
	}

	/** @param array<string,mixed>|string $atts */
	public function render_shortcode( $atts ): string {
		$atts = shortcode_atts(
			[
				// Puste = zdecyduje ustawienie „Flagi" ze strony ustawień.
				'show_flags'  => '',
				'show_names'  => 'yes',
				'style'       => 'list', // list | dropdown
			],
			$atts,
			'taplang_switcher'
		);

		return $this->render( $atts );
	}

	/**
	 * Tryb wyświetlania flag: 'none' | 'flag' | 'flag_name' | 'flag_code'.
	 * Atrybut shortcode'u (yes/no) ma pierwszeństwo przed ustawieniem globalnym.
	 *
	 * @param array<string,mixed> $args
	 */
	public static function resolve_flag_mode( array $args = [] ): string {
		// Blok i widżet Elementora podają tryb wprost (puste = ustawienie globalne).
		$mode = (string) ( $args['flag_mode'] ?? '' );
		if ( in_array( $mode, self::FLAG_MODES, true ) ) {
			return $mode;
		}

		$option = (string) get_option( 'taplang_switcher_show_flags', 'flag_name' );
		$att    = (string) ( $args['show_flags'] ?? '' );

		if ( '' === $att ) {
			return $option;
		}

		if ( in_array( $att, [ 'no', 'none', '0', 'false' ], true ) ) {
			return 'none';
		}

		// show_flags="yes" bez dalszych ustaleń — flaga plus to, co i tak by było widać.
		return 'none' === $option ? 'flag_name' : $option;
	}

	public static function flag_img( string $code ): string {
		$url = \TapLang\Core\Language::get_flag_url( $code );

		if ( '' === $url ) {
			return '';
		}

		return '<img class="taplang-switcher__flag" src="' . esc_url( $url ) . '"'
			. ' width="20" height="15" alt="" loading="lazy"'
			. ' style="vertical-align:middle;margin-right:6px;display:inline-block;">';
	}

	/**
	 * Wnętrze pozycji przełącznika: flaga + kod + nazwa, wg trybu z resolve_flag_mode().
	 *
	 * @param array<string,mixed> $args
	 */
	public static function label_html( string $code, string $native_name, string $flag_mode, array $args = [] ): string {
		$show_code  = in_array( $flag_mode, [ 'none', 'flag_code' ], true );
		$show_names = in_array( $flag_mode, [ 'none', 'flag_name' ], true )
			&& 'yes' === ( $args['show_names'] ?? 'yes' );

		$html = 'none' !== $flag_mode ? self::flag_img( $code ) : '';
		if ( $show_code ) {
			$html .= '<span class="taplang-switcher__code">' . esc_html( strtoupper( $code ) ) . '</span>';
		}
		if ( $show_names ) {
			$html .= '<span class="taplang-switcher__name">' . esc_html( $native_name ) . '</span>';
		}

		return $html;
	}

	/** @param array<string,mixed> $args */
	public function render( array $args = [] ): string {
		$languages    = $this->language_manager->get_public_languages();
		$current_lang = $this->language_manager->get_current_language();
		$urls         = $this->url_resolver->get_urls_for_current_request();

		$template = 'dropdown' === ( $args['style'] ?? 'list' )
			? 'templates/frontend/language-switcher-dropdown.php'
			: 'templates/frontend/language-switcher.php';

		ob_start();
		require TAPLANG_DIR . $template;
		return (string) ob_get_clean();
	}

	public function get_language_manager(): LanguageManager {
		return $this->language_manager;
	}

	/** @return array<string,string> kod języka => URL bieżącej strony w tym języku (tylko istniejące tłumaczenia) */
	public function get_urls_for_current_request(): array {
		return $this->url_resolver->get_urls_for_current_request();
	}

	public function enqueue_style(): void {
		if ( 'plugin' !== get_option( 'taplang_switcher_style', 'theme' ) ) {
			return;
		}

		wp_enqueue_style(
			'taplang-frontend',
			TAPLANG_URL . 'assets/css/frontend.css',
			[],
			TAPLANG_VERSION
		);
	}
}
