<?php

namespace TapLang\InPlace;

defined( 'ABSPATH' ) || exit;

/**
 * Magazyn tłumaczeń w miejscu: jeden wiersz meta na język i pole
 * (`_taplang_i18n_{język}_{pole}`) oraz hash źródła z chwili tłumaczenia
 * (`_taplang_i18n_{język}_source_hash`).
 *
 * Osobne wiersze, nie jedna tablica na język: slug i tytuł muszą dać się znaleźć
 * zapytaniem (routing, wyszukiwarka), meta jest ładowane do cache razem z pętlą,
 * a całość przeżywa eksport/import WordPressa.
 *
 * $object_type to typ metadanych WordPressa: 'post' albo 'term'.
 */
final class TranslationStore {

	public const META_PREFIX = '_taplang_i18n_';

	public const STATUS_MISSING  = 'missing';
	public const STATUS_PARTIAL  = 'partial';
	public const STATUS_OUTDATED = 'outdated';
	public const STATUS_CURRENT  = 'current';

	public static function meta_key( string $lang, string $field ): string {
		return self::META_PREFIX . $lang . '_' . $field;
	}

	public static function get( string $object_type, int $id, string $lang, string $field ): string {
		$value = get_metadata( $object_type, $id, self::meta_key( $lang, $field ), true );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * @param string[] $fields
	 * @return array<string,string> pole => tłumaczenie ('' gdy brak)
	 */
	public static function get_all( string $object_type, int $id, string $lang, array $fields ): array {
		$values = [];
		foreach ( $fields as $field ) {
			$values[ $field ] = self::get( $object_type, $id, $lang, $field );
		}

		return $values;
	}

	/**
	 * Zapisuje tłumaczenia pól; pusta wartość kasuje wiersz (wraca tekst źródłowy).
	 *
	 * @param array<string,string> $values pole => wartość (już oczyszczona)
	 * @return bool czy cokolwiek się zmieniło
	 */
	public static function save( string $object_type, int $id, string $lang, array $values ): bool {
		$changed = false;

		foreach ( $values as $field => $value ) {
			$key     = self::meta_key( $lang, (string) $field );
			$current = self::get( $object_type, $id, $lang, (string) $field );
			$value   = (string) $value;

			if ( $value === $current ) {
				continue;
			}

			if ( '' === trim( $value ) ) {
				delete_metadata( $object_type, $id, $key );
			} else {
				// update_metadata() zdejmuje ukośniki — wartość z formularza jest już odslashowana.
				update_metadata( $object_type, $id, $key, wp_slash( $value ) );
			}
			$changed = true;
		}

		return $changed;
	}

	/**
	 * @param array<string,array{source:callable}> $fields definicje z FieldRegistry
	 * @return array<string,string>
	 */
	public static function source_values( int $id, array $fields ): array {
		$values = [];
		foreach ( $fields as $key => $field ) {
			$values[ $key ] = (string) call_user_func( $field['source'], $id );
		}

		return $values;
	}

	/**
	 * Hash pól źródłowych, których zmiana unieważnia tłumaczenie.
	 *
	 * @param array<string,string>          $source wartości źródłowe
	 * @param array<string,array{hash:bool}> $fields definicje z FieldRegistry
	 */
	public static function source_hash( array $source, array $fields ): string {
		$hashable = [];
		foreach ( $fields as $key => $field ) {
			if ( $field['hash'] ) {
				$hashable[ $key ] = self::normalize_for_hash( (string) ( $source[ $key ] ?? '' ) );
			}
		}
		ksort( $hashable );

		return md5( (string) wp_json_encode( $hashable ) );
	}

	public static function stored_hash( string $object_type, int $id, string $lang ): string {
		return self::get( $object_type, $id, $lang, 'source_hash' );
	}

	public static function mark_current( string $object_type, int $id, string $lang, string $hash ): void {
		update_metadata( $object_type, $id, self::meta_key( $lang, 'source_hash' ), $hash );
	}

	/**
	 * Status tłumaczenia obiektu w danym języku.
	 *
	 * @param array<string,array> $fields definicje z FieldRegistry
	 */
	public static function status( string $object_type, int $id, string $lang, array $fields ): string {
		$source     = self::source_values( $id, $fields );
		$translated = self::get_all( $object_type, $id, $lang, array_keys( $fields ) );

		return self::compute_status(
			$source,
			$translated,
			self::stored_hash( $object_type, $id, $lang ),
			self::source_hash( $source, $fields ),
			$fields
		);
	}

	/**
	 * Czysta logika statusu (testowalna bez bazy):
	 * - missing  — żadne pole nie jest przetłumaczone,
	 * - outdated — źródło zmieniło się od ostatniego tłumaczenia,
	 * - partial  — część pól ze źródłem nie ma tłumaczenia,
	 * - current  — reszta.
	 *
	 * @param array<string,string>          $source
	 * @param array<string,string>          $translated
	 * @param array<string,array{hash:bool}> $fields
	 */
	public static function compute_status( array $source, array $translated, string $stored_hash, string $current_hash, array $fields ): string {
		$any_translated = false;
		$missing_some   = false;

		foreach ( $fields as $key => $field ) {
			$has_translation = '' !== trim( (string) ( $translated[ $key ] ?? '' ) );
			$any_translated  = $any_translated || $has_translation;

			if ( $field['hash'] && '' !== trim( (string) ( $source[ $key ] ?? '' ) ) && ! $has_translation ) {
				$missing_some = true;
			}
		}

		if ( ! $any_translated ) {
			return self::STATUS_MISSING;
		}

		if ( '' === $stored_hash || $stored_hash !== $current_hash ) {
			return self::STATUS_OUTDATED;
		}

		return $missing_some ? self::STATUS_PARTIAL : self::STATUS_CURRENT;
	}

	/**
	 * Edytor potrafi przepisać znaczniki bez zmiany treści (TinyMCE: <p>, encje,
	 * białe znaki) — hash liczony jest z samego tekstu, żeby takie zapisy nie
	 * oznaczały tłumaczeń jako nieaktualnych.
	 */
	public static function normalize_for_hash( string $value ): string {
		$text = html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
