<?php

namespace TapLang\Core;

use TapLang\Frontend\TranslationUrlResolver;

defined( 'ABSPATH' ) || exit;

class HreflangManager {

	public function __construct(
		private readonly LanguageManager        $language_manager,
		private readonly TranslationUrlResolver $url_resolver,
	) {}

	public function output_tags(): void {
		$urls = $this->url_resolver->get_urls_for_current_request();
		if ( empty( $urls ) ) {
			return;
		}

		$urls = apply_filters( 'taplang_hreflang_urls', $urls, get_queried_object_id() );

		foreach ( $urls as $lang_code => $url ) {
			$language = $this->language_manager->get_language( $lang_code );
			$hreflang = $language ? $language->locale : $lang_code;
			printf(
				'<link rel="alternate" hreflang="%s" href="%s">' . "\n",
				esc_attr( str_replace( '_', '-', $hreflang ) ),
				esc_url( $url )
			);
		}

		// x-default wskazuje na wersję w języku domyślnym
		$default_lang = (string) get_option( 'taplang_default_language', '' );
		if ( $default_lang && isset( $urls[ $default_lang ] ) ) {
			printf(
				'<link rel="alternate" hreflang="x-default" href="%s">' . "\n",
				esc_url( $urls[ $default_lang ] )
			);
		}
	}
}
