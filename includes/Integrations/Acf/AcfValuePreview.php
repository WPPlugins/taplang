<?php

namespace TapLang\Integrations\Acf;

defined( 'ABSPATH' ) || exit;

/**
 * Wartość nietekstowego pola ACF w postaci czytelnej na liście „Zmiany w oryginale”:
 * miniatura zamiast ID załącznika, etykieta opcji zamiast jej klucza.
 */
final class AcfValuePreview {

	/** Galeria potrafi mieć dziesiątki zdjęć — na liście zmian wystarczy początek. */
	private const MAX_IMAGES = 6;

	/** @param string $value wartość liścia z AcfFieldWalker (tablice jako JSON) */
	public static function render( string $leaf_id, string $value ): string {
		$segments = explode( '.', str_replace( ':', '.', $leaf_id ) );
		$last     = (string) end( $segments );

		if ( AcfFieldWalker::ROWS === $last ) {
			return '' === $value ? '0' : esc_html( str_replace( ',', ', ', $value ) );
		}

		$field = function_exists( 'acf_get_field' ) ? acf_get_field( $last ) : null;
		$type  = is_array( $field ) ? (string) ( $field['type'] ?? '' ) : '';

		if ( 'true_false' === $type ) {
			return '1' === $value ? esc_html__( 'Yes', 'taplang' ) : esc_html__( 'No', 'taplang' );
		}

		if ( '' === $value ) {
			return '<em>' . esc_html__( 'empty', 'taplang' ) . '</em>';
		}

		$decoded = in_array( $value[0], [ '[', '{' ], true ) ? json_decode( $value, true ) : null;
		$items   = is_array( $decoded ) ? $decoded : [ $value ];

		return match ( $type ) {
			'image', 'gallery' => self::images( $items ),
			'file'             => esc_html( self::file_name( (int) $value ) ),
			'select', 'checkbox', 'radio', 'button_group' => esc_html( implode( ', ', self::choice_labels( (array) ( $field['choices'] ?? [] ), $items ) ) ),
			'google_map'       => esc_html( (string) ( $items['address'] ?? $value ) ),
			default            => esc_html( $value ),
		};
	}

	/** @param array<mixed> $ids */
	private static function images( array $ids ): string {
		$html = '';
		foreach ( array_slice( $ids, 0, self::MAX_IMAGES ) as $id ) {
			$image = wp_get_attachment_image( (int) $id, 'thumbnail' );
			// Załącznik usunięty z Mediów nie ma miniatury.
			$html .= '' !== $image ? $image : esc_html( '#' . (int) $id );
		}

		if ( 1 === count( $ids ) ) {
			return $html . '<br>' . esc_html( self::file_name( (int) reset( $ids ) ) );
		}

		$hidden = count( $ids ) - self::MAX_IMAGES;

		return $hidden > 0 ? $html . ' +' . $hidden : $html;
	}

	private static function file_name( int $attachment_id ): string {
		$file = (string) get_attached_file( $attachment_id );

		return '' !== $file ? wp_basename( $file ) : '#' . $attachment_id;
	}

	/**
	 * @param array<mixed> $choices
	 * @param array<mixed> $values
	 * @return string[]
	 */
	private static function choice_labels( array $choices, array $values ): array {
		return array_map( static fn( $value ): string => wp_strip_all_tags( (string) ( $choices[ $value ] ?? $value ) ), array_values( $values ) );
	}
}
