<?php

namespace TapLang\Integrations\Acf;

defined( 'ABSPATH' ) || exit;

/**
 * Pola bloków ACF, zapisane w atrybucie `data` bloku zamiast w postmeta. Obok wartości
 * (`title`) leży odwołanie do definicji pola (`_title` => `field_…`), a wiersze repeatera
 * są spłaszczone (`rows_0_title`). Po samej wartości nie widać, co jest tekstem: numer
 * obrazu, opcja z listy i klucz pola też są napisami, a przetłumaczone przestają działać.
 */
final class AcfBlockData {

	/**
	 * @param array<int|string,mixed>   $data
	 * @param callable(string): ?string $translate null = zostaw oryginał
	 * @return array<int|string,mixed>
	 */
	public static function translate( array $data, callable $translate ): array {
		foreach ( $data as $key => $value ) {
			if ( 'acf_fc_layout' === $key || ( str_starts_with( (string) $key, '_' ) && self::is_field_key( $value ) ) ) {
				continue;
			}

			$type = self::field_type( $data, (string) $key );

			if ( 'link' === $type ) {
				if ( is_array( $value ) && is_string( $value['title'] ?? null ) ) {
					$data[ $key ]['title'] = $translate( $value['title'] ) ?? $value['title'];
				}
			} elseif ( is_array( $value ) ) {
				if ( null === $type || in_array( $type, [ 'repeater', 'flexible_content', 'group', 'clone' ], true ) ) {
					$data[ $key ] = self::translate( $value, $translate );
				}
			} elseif ( is_string( $value ) && ( null === $type ? self::looks_like_text( $value ) : AcfFieldWalker::is_translatable_type( $type ) ) ) {
				$data[ $key ] = $translate( $value ) ?? $value;
			}
		}

		return $data;
	}

	/** @param array<int|string,mixed> $data */
	private static function field_type( array $data, string $key ): ?string {
		// Dopóki blok nie został ponownie zapisany w edytorze, kluczem bywa od razu field key.
		$field_key = self::is_field_key( $key ) ? $key : ( $data[ '_' . $key ] ?? null );
		if ( ! self::is_field_key( $field_key ) || ! function_exists( 'acf_get_field' ) ) {
			return null;
		}

		$field = acf_get_field( $field_key );

		return is_array( $field ) && isset( $field['type'] ) ? (string) $field['type'] : null;
	}

	private static function is_field_key( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^field_\w+$/', $value );
	}

	/** Pole bez definicji (np. grupa usunięta z ACF): wszystko poza adresami i kluczami. */
	private static function looks_like_text( string $value ): bool {
		return ! self::is_field_key( $value ) && 1 !== preg_match( '#^\s*(https?://|mailto:|tel:|/|\#)\S*\s*$#i', $value ) && ! is_email( $value );
	}
}
