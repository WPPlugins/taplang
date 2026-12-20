<?php

namespace TapLang\Integrations\WooCommerce;

use TapLang\Core\Language;
use TapLang\Core\LanguageManager;
use TapLang\InPlace\FieldRegistry;
use TapLang\InPlace\TranslationStore;
use TapLang\InPlace\TranslationsSaver;

defined( 'ABSPATH' ) || exit;

/**
 * Opis wariantu w innych językach — pola w panelu wariantu na ekranie produktu.
 *
 * Panele wariantów WooCommerce ładuje i zapisuje AJAX-em (woocommerce_load_variations,
 * woocommerce_save_variations — z własnym nonce i sprawdzeniem uprawnień), więc pola
 * żyją w panelu wariantu, a nie w zakładkach produktu. Przycisk „Przetłumacz
 * automatycznie” w zakładce języka wypełnia je razem z resztą (atrybut
 * data-taplang-i18n-key).
 */
final class VariationFields {

	public function __construct( private readonly LanguageManager $languages ) {}

	/** woocommerce_product_after_variable_attributes */
	public function render( $loop, $variation_data = [], $variation = null ): void {
		if ( ! $variation instanceof \WP_Post ) {
			return;
		}

		$languages = $this->secondary_languages();
		if ( empty( $languages ) ) {
			return;
		}

		$source = (string) get_post_meta( $variation->ID, '_variation_description', true );

		echo '<div class="taplang-variation-i18n form-row form-row-full">';
		foreach ( $languages as $code => $language ) {
			$value = TranslationStore::get( 'post', $variation->ID, (string) $code, 'description' );
			$id    = 'taplang_variation_i18n_' . $variation->ID . '_' . preg_replace( '/[^a-z0-9_]/', '_', strtolower( (string) $code ) );

			printf(
				'<p class="form-field"><label for="%1$s">%2$s</label><textarea id="%1$s" name="%3$s" rows="2" placeholder="%4$s" data-taplang-i18n-key="%5$s" data-lang="%6$s">%7$s</textarea></p>',
				esc_attr( $id ),
				esc_html(
					sprintf(
						/* translators: %s: language name */
						__( 'Description (%s)', 'taplang' ),
						$language->native_name
					)
				),
				esc_attr( 'taplang_variation_i18n[' . $variation->ID . '][' . $code . ']' ),
				esc_attr( wp_strip_all_tags( $source ) ),
				esc_attr( 'variation:' . $variation->ID . ':description' ),
				esc_attr( (string) $code ),
				esc_textarea( $value )
			);
		}
		echo '</div>';
	}

	/** woocommerce_save_product_variation — wewnątrz zapisu AJAX WooCommerce (nonce i uprawnienia sprawdza Woo). */
	public function save( $variation_id, $index = 0 ): void {
		$variation_id = (int) $variation_id;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce zapisu wariantów weryfikuje WooCommerce przed tym hookiem
		if ( ! isset( $_POST['taplang_variation_i18n'][ $variation_id ] ) || ! current_user_can( 'edit_post', $variation_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- jw.; wartość oczyszczana wg typu pola w TranslationsSaver
		$posted = (array) wp_unslash( $_POST['taplang_variation_i18n'][ $variation_id ] );

		$by_lang = [];
		foreach ( $posted as $lang => $value ) {
			if ( is_scalar( $value ) ) {
				$by_lang[ sanitize_key( (string) $lang ) ] = [ 'description' => (string) $value ];
			}
		}

		TranslationsSaver::save(
			'post',
			$variation_id,
			FieldRegistry::post_fields( 'product_variation' ),
			$by_lang,
			[],
			static fn( string $slug ): string => $slug,
			array_keys( $this->secondary_languages() )
		);
	}

	/**
	 * taplang_inplace_translate_extra — opisy wariantów do tłumaczenia razem z produktem.
	 * Tylko warianty tego produktu i tylko te, które użytkownik może edytować.
	 *
	 * @param array<string,array{value:string,mt:string}> $extra
	 * @param string[]                                    $keys
	 * @return array<string,array{value:string,mt:string}>
	 */
	public function translate_extra( $extra, $keys = [], $object_type = '', $object_id = 0 ) {
		if ( ! is_array( $extra ) || 'post' !== $object_type ) {
			return $extra;
		}

		foreach ( (array) $keys as $key ) {
			if ( ! is_string( $key ) || ! preg_match( '/^variation:(\d+):description$/', $key, $match ) ) {
				continue;
			}

			$variation_id = (int) $match[1];
			if ( 'product_variation' !== get_post_type( $variation_id )
				|| (int) wp_get_post_parent_id( $variation_id ) !== (int) $object_id
				|| ! current_user_can( 'edit_post', $variation_id ) ) {
				continue;
			}

			$extra[ $key ] = [
				'value' => (string) get_post_meta( $variation_id, '_variation_description', true ),
				'mt'    => 'html',
			];
		}

		return $extra;
	}

	/**
	 * taplang_inplace_bulk_children — warianty tłumaczą się w akcji masowej razem z produktem.
	 *
	 * @param int[] $children
	 * @return int[]
	 */
	public function bulk_children( $children, $post = null ) {
		if ( ! $post instanceof \WP_Post || 'product' !== $post->post_type ) {
			return $children;
		}

		$variations = get_children(
			[
				'post_parent' => $post->ID,
				'post_type'   => 'product_variation',
				'post_status' => [ 'publish', 'private' ],
				'fields'      => 'ids',
			]
		);

		return array_merge( (array) $children, array_map( 'intval', (array) $variations ) );
	}

	/** @return array<string,Language> */
	private function secondary_languages(): array {
		$default = $this->languages->get_default_language();

		return array_filter(
			$this->languages->get_languages(),
			static fn( Language $language ): bool => ! $default || $language->code !== $default->code
		);
	}
}
