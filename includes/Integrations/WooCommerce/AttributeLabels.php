<?php

namespace TapLang\Integrations\WooCommerce;

use TapLang\Core\Language;
use TapLang\Core\LanguageManager;
use TapLang\Database\StringsTable;
use TapLang\InPlace\RenderContext;

defined( 'ABSPATH' ) || exit;

/**
 * Nazwy atrybutów globalnych („Kolor”, „Rozmiar”) w innych językach.
 *
 * Definicje atrybutów siedzą we własnej tabeli WooCommerce, nie w postach ani termach —
 * tłumaczenia nazw trzymamy w opcji, kluczowane slugiem atrybutu (przetrwają zmianę
 * nazwy), a edytujemy je na ekranie Produkty → Atrybuty, obok samej nazwy.
 * Na froncie podmienia je filtr woocommerce_attribute_label. Wartości atrybutów
 * (termy pa_*) mają własne zakładki na ekranach termów.
 */
final class AttributeLabels {

	public const OPTION = 'taplang_wc_attribute_labels';

	/** Kontekst stringów z wcześniejszej wersji (tłumaczenie w panelu „Stringi”) — zapas. */
	public const CONTEXT = 'taplang:wc_attribute_label';

	private const NONCE = 'taplang_attr_i18n_nonce';

	public function __construct( private readonly LanguageManager $languages ) {}

	/** woocommerce_attribute_label */
	public function translate_label( $label, $name = '', $product = null ) {
		$lang = RenderContext::language();
		if ( ! is_string( $label ) || '' === $label || null === $lang ) {
			return $label;
		}

		$slug = is_string( $name ) && str_starts_with( $name, 'pa_' ) ? substr( $name, 3 ) : '';
		if ( '' !== $slug ) {
			$translated = (string) ( self::all()[ $slug ][ $lang ] ?? '' );
			if ( '' !== $translated ) {
				return $translated;
			}
		}

		$map = StringsTable::map_for_language( $lang );

		return $map[ StringsTable::hash( $label, self::CONTEXT ) ] ?? $label;
	}

	/** woocommerce_after_add_attribute_fields — formularz dodawania (bloki .form-field). */
	public function render_add_fields(): void {
		$languages = $this->secondary_languages();
		if ( empty( $languages ) ) {
			return;
		}

		wp_nonce_field( 'taplang_attr_i18n', self::NONCE );
		foreach ( $languages as $code => $language ) {
			printf(
				'<div class="form-field"><label for="taplang-attr-%1$s">%2$s</label><input type="text" id="taplang-attr-%1$s" name="taplang_attr_i18n[%1$s]" value=""></div>',
				esc_attr( (string) $code ),
				esc_html( $this->field_label( $language ) )
			);
		}
	}

	/** woocommerce_after_edit_attribute_fields — formularz edycji (wiersze tabeli). */
	public function render_edit_fields(): void {
		$languages = $this->secondary_languages();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko odczyt ID edytowanego atrybutu (jak w WooCommerce)
		$attribute = function_exists( 'wc_get_attribute' ) ? wc_get_attribute( absint( $_GET['edit'] ?? 0 ) ) : null;
		if ( empty( $languages ) || ! $attribute ) {
			return;
		}

		$slug   = (string) preg_replace( '/^pa_/', '', (string) $attribute->slug );
		$values = self::all()[ $slug ] ?? [];

		wp_nonce_field( 'taplang_attr_i18n', self::NONCE );
		foreach ( $languages as $code => $language ) {
			printf(
				'<tr class="form-field"><th scope="row" valign="top"><label for="taplang-attr-%1$s">%2$s</label></th><td><input type="text" id="taplang-attr-%1$s" name="taplang_attr_i18n[%1$s]" value="%3$s" placeholder="%4$s"></td></tr>',
				esc_attr( (string) $code ),
				esc_html( $this->field_label( $language ) ),
				esc_attr( (string) ( $values[ $code ] ?? '' ) ),
				esc_attr( (string) $attribute->name )
			);
		}
	}

	/**
	 * woocommerce_attribute_added / woocommerce_attribute_updated — tylko gdy formularz
	 * przyszedł z naszymi polami (nie przy zmianach przez REST czy CLI).
	 *
	 * @param array<string,mixed> $data
	 */
	public function save( $id, $data = [], $old_slug = '' ): void {
		$slug = is_array( $data ) ? (string) ( $data['attribute_name'] ?? '' ) : '';
		if ( '' === $slug ) {
			return;
		}

		$all = self::all();

		// Zmiana sluga atrybutu: tłumaczenia przechodzą na nowy klucz.
		$old_slug = (string) $old_slug;
		if ( '' !== $old_slug && $old_slug !== $slug && isset( $all[ $old_slug ] ) ) {
			$all[ $slug ] = $all[ $old_slug ];
			unset( $all[ $old_slug ] );
		}

		if ( isset( $_POST[ self::NONCE ] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), 'taplang_attr_i18n' )
			&& current_user_can( 'manage_product_terms' ) ) {
			$posted = isset( $_POST['taplang_attr_i18n'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['taplang_attr_i18n'] ) ) : [];
			foreach ( array_keys( $this->secondary_languages() ) as $code ) {
				$value = (string) ( $posted[ $code ] ?? '' );
				if ( '' === $value ) {
					unset( $all[ $slug ][ $code ] );
				} else {
					$all[ $slug ][ $code ] = $value;
				}
			}
			if ( empty( $all[ $slug ] ) ) {
				unset( $all[ $slug ] );
			}
		}

		update_option( self::OPTION, $all, false );
	}

	/** woocommerce_attribute_deleted */
	public function delete( $id, $name = '', $taxonomy = '' ): void {
		$all = self::all();
		if ( isset( $all[ (string) $name ] ) ) {
			unset( $all[ (string) $name ] );
			update_option( self::OPTION, $all, false );
		}
	}

	/**
	 * Zapisuje nazwę atrybutu w jednym języku (tłumaczenie masowe). Istniejącej nazwy
	 * nie nadpisuje — zwraca wtedy false.
	 */
	public static function add_label( string $slug, string $lang, string $label ): bool {
		$label = sanitize_text_field( $label );
		$all   = self::all();
		if ( '' === $slug || '' === $lang || '' === $label || '' !== (string) ( $all[ $slug ][ $lang ] ?? '' ) ) {
			return false;
		}

		$all[ $slug ][ $lang ] = $label;

		return update_option( self::OPTION, $all, false );
	}

	/** @return array<string,array<string,string>> slug atrybutu => język => nazwa */
	public static function all(): array {
		$value = get_option( self::OPTION, [] );

		return is_array( $value ) ? $value : [];
	}

	private function field_label( Language $language ): string {
		return sprintf(
			/* translators: %s: language name */
			__( 'Name (%s)', 'taplang' ),
			$language->native_name
		);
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
