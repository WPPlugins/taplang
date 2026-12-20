<?php

namespace TapLang\InPlace;

defined( 'ABSPATH' ) || exit;

/**
 * Zapis tłumaczeń w miejscu z formularza (panel produktu, ekran termu, wariant).
 *
 * Formularz wysyła wszystkie zakładki naraz, a edytor potrafi przepisać znaczniki
 * w nietkniętej treści. Dlatego hash źródła („tłumaczenie aktualne”) ustawiany jest
 * tylko wtedy, gdy tłumacz faktycznie zmienił tekst pola albo zaznaczył „Oznacz jako
 * aktualne” — inaczej każdy zapis produktu kasowałby ostrzeżenie o zmianach w oryginale.
 */
final class TranslationsSaver {

	/**
	 * @param array<string,array{type:string,hash:bool}> $fields        definicje z FieldRegistry
	 * @param array<mixed>                               $posted        język => pole => wartość (odslashowana)
	 * @param string[]                                   $mark_current  języki z zaznaczonym „Oznacz jako aktualne”
	 * @param callable(string,string):string             $unique_slug   ( slug, język ) => wolny slug
	 * @param string[]                                   $allowed_langs języki, które wolno zapisać
	 */
	public static function save( string $object_type, int $id, array $fields, array $posted, array $mark_current, callable $unique_slug, array $allowed_langs ): void {
		$hash = TranslationStore::source_hash( TranslationStore::source_values( $id, $fields ), $fields );

		foreach ( $posted as $lang => $values ) {
			$lang = (string) $lang;
			if ( ! in_array( $lang, $allowed_langs, true ) || ! is_array( $values ) ) {
				continue;
			}

			$clean = [];
			foreach ( $fields as $key => $field ) {
				if ( array_key_exists( $key, $values ) && is_scalar( $values[ $key ] ) ) {
					$clean[ $key ] = self::sanitize( $field['type'], (string) $values[ $key ] );
				}
			}

			if ( array_key_exists( 'slug', $clean ) ) {
				$clean['slug'] = self::slug_value( $clean, $lang, $unique_slug );
			}

			$stored       = TranslationStore::get_all( $object_type, $id, $lang, array_keys( $clean ) );
			$user_changed = false;
			foreach ( $clean as $key => $value ) {
				if ( $fields[ $key ]['hash']
					&& TranslationStore::normalize_for_hash( $value ) !== TranslationStore::normalize_for_hash( $stored[ $key ] ?? '' ) ) {
					$user_changed = true;
				}
			}

			TranslationStore::save( $object_type, $id, $lang, $clean );

			if ( $user_changed || in_array( $lang, $mark_current, true ) ) {
				TranslationStore::mark_current( $object_type, $id, $lang, $hash );
			}
		}
	}

	public static function sanitize( string $type, string $value ): string {
		switch ( $type ) {
			case 'text':
				return sanitize_text_field( $value );

			case 'slug':
				return trim( $value );

			default:
				// Te same zasady co treść wpisu: pełny HTML tylko z unfiltered_html.
				return current_user_can( 'unfiltered_html' ) ? trim( $value ) : trim( wp_kses_post( $value ) );
		}
	}

	/**
	 * Pusty slug = z przetłumaczonego tytułu/nazwy; brak tytułu = brak slugu (adres źródłowy).
	 *
	 * @param array<string,string>           $clean
	 * @param callable(string,string):string $unique_slug
	 */
	private static function slug_value( array $clean, string $lang, callable $unique_slug ): string {
		$base = (string) $clean['slug'];
		if ( '' === $base ) {
			$base = (string) ( $clean['title'] ?? $clean['name'] ?? '' );
		}

		return '' === trim( $base ) ? '' : (string) $unique_slug( $base, $lang );
	}
}
