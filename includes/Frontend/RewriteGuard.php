<?php

namespace TapLang\Frontend;

use TapLang\Core\LanguageManager;

defined( 'ABSPATH' ) || exit;

/**
 * Dodanie/usunięcie języka albo zmiana jego url_slug zmienia zestaw potrzebnych
 * reguł rewrite (np. ^de/?$), ale flush_rewrite_rules() jest kosztowny i nie
 * może się dziać przy każdym żądaniu. Ta klasa flushuje leniwie: raz, gdy
 * LanguageManager oznaczy taką potrzebę, a niezależnie od tego — jako samonaprawa
 * dla instalacji, które już mają język aktywny, ale reguły dla niego nigdy nie
 * powstały (np. dodany przed tym fixem).
 */
class RewriteGuard {

	private const FLAG = 'taplang_rewrite_flush_needed';

	public function __construct( private readonly LanguageManager $language_manager ) {}

	public function maybe_flush(): void {
		if ( get_option( self::FLAG ) ) {
			delete_option( self::FLAG );
			flush_rewrite_rules();
			return;
		}

		if ( 'directory' !== get_option( 'taplang_url_structure', 'directory' ) ) {
			return;
		}

		if ( $this->has_missing_language_rules() ) {
			flush_rewrite_rules();
		}
	}

	private function has_missing_language_rules(): bool {
		$default = (string) get_option( 'taplang_default_language', '' );
		$rules   = (array) get_option( 'rewrite_rules', [] );

		foreach ( $this->language_manager->get_languages() as $code => $language ) {
			if ( $code === $default ) {
				continue;
			}

			$expected_pattern = '^' . preg_quote( $language->url_slug, '#' ) . '/?$';
			if ( ! array_key_exists( $expected_pattern, $rules ) ) {
				return true;
			}
		}

		return false;
	}
}
