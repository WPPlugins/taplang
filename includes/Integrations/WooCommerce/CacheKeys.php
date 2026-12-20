<?php

namespace TapLang\Integrations\WooCommerce;

use TapLang\InPlace\RenderContext;

defined( 'ABSPATH' ) || exit;

/**
 * Osobne klucze cache WooCommerce dla każdego języka.
 *
 * Gotowy HTML z nazwami produktów trzymają: cache widżetów WooCommerce (po ID widżetu)
 * i sessionStorage przeglądarki z fragmentami mini-koszyka. Wspólny klucz podałby
 * na stronie EN polskie nazwy zapisane wcześniej na stronie PL — i odwrotnie.
 */
final class CacheKeys {

	/** woocommerce_cached_widget_id */
	public function widget_id( $widget_id ) {
		return $this->suffixed( $widget_id, '-' );
	}

	/** woocommerce_cart_fragment_name */
	public function fragment_name( $name ) {
		return $this->suffixed( $name, '_' );
	}

	private function suffixed( $key, string $separator ) {
		$lang = RenderContext::language();

		return is_string( $key ) && '' !== $key && null !== $lang ? $key . $separator . $lang : $key;
	}
}
