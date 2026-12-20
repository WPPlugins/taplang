<?php

namespace TapLang\Integrations\Acf;

defined( 'ABSPATH' ) || exit;

/**
 * Surowe wartości pól ACF (bez format_value) — zawsze ze WSZYSTKIMI wierszami.
 *
 * Od ACF 6.5 layout w Flexible Content można wyłączyć i poza panelem ACF go pomija.
 * Nasz kod działa też w REST i w cronie, więc widziałby wtedy krótszą listę niż
 * w panelu, a zapis takiej wartości skasowałby wyłączony layout na tłumaczeniu.
 * Dlatego wczytujemy wszystkie layouty, a stan „wyłączony” i własną etykietę
 * dopisujemy do wiersza w tej samej postaci, w jakiej wysyła je formularz ACF —
 * update_field() odtwarza je z powrotem.
 */
final class AcfRawValues {

	/** @return array<string,array<string,mixed>> nazwa pola => definicja z surową wartością w `value` */
	public static function fields( int $post_id ): array {
		$fields = self::with_all_layouts( static fn() => get_field_objects( $post_id, false, true ) );
		if ( ! is_array( $fields ) ) {
			return [];
		}

		foreach ( $fields as $name => $field ) {
			$fields[ $name ]['value'] = self::with_layout_state( $field, $field['value'] ?? null, $post_id );
		}

		return $fields;
	}

	public static function value( string $field_key, int $post_id ): mixed {
		$value = self::with_all_layouts( static fn() => get_field( $field_key, $post_id, false ) );
		$field = function_exists( 'acf_get_field' ) ? acf_get_field( $field_key ) : null;

		return is_array( $field ) ? self::with_layout_state( $field, $value, $post_id ) : $value;
	}

	/**
	 * ACF czyta listę wyłączonych layoutów z meta `_{pole}_layout_meta` — na czas odczytu jest
	 * pusta. Motyw albo inna wtyczka mogły odczytać to pole wcześniej w tym samym żądaniu, więc
	 * z drogi muszą zejść także obie pamięci podręczne ACF: wartości i listy layoutów.
	 */
	private static function with_all_layouts( callable $read ): mixed {
		$hide_layout_meta = static fn( $pre, $post_id = 0, $name = '' ) => is_string( $name ) && str_starts_with( $name, '_' ) && str_ends_with( $name, '_layout_meta' ) ? [] : $pre;

		$flexible    = function_exists( 'acf_get_field_type' ) ? acf_get_field_type( 'flexible_content' ) : null;
		$layout_meta = is_object( $flexible ) && property_exists( $flexible, 'layout_meta' ) ? $flexible->layout_meta : null;

		if ( ! empty( $layout_meta ) ) {
			$flexible->layout_meta = [];
			if ( function_exists( 'acf_get_store' ) ) {
				acf_get_store( 'values' )->reset();
			}
		}

		add_filter( 'acf/pre_load_metadata', $hide_layout_meta, 10, 3 );

		try {
			return $read();
		} finally {
			remove_filter( 'acf/pre_load_metadata', $hide_layout_meta, 10 );
			if ( ! empty( $layout_meta ) ) {
				$flexible->layout_meta = $layout_meta;
			}
		}
	}

	/** @param array<string,mixed> $field */
	private static function with_layout_state( array $field, mixed $value, int $post_id ): mixed {
		$marked = self::mark_layouts( $field, $value, (string) ( $field['name'] ?? '' ), $post_id );

		// ACF zapamiętał wartość razem z wyłączonymi layoutami — szablon czytający to pole
		// w tym samym żądaniu pokazałby je na stronie.
		if ( $marked !== $value && function_exists( 'acf_flush_value_cache' ) ) {
			acf_flush_value_cache( $post_id, (string) ( $field['name'] ?? '' ) );
		}

		return $marked;
	}

	/**
	 * @param array<string,mixed> $field
	 * @param string              $name pełna nazwa meta (w repeaterze `{pole}_{wiersz}_{podpole}`)
	 */
	private static function mark_layouts( array $field, mixed $value, string $name, int $post_id ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$type = $field['type'] ?? '';

		if ( 'group' === $type ) {
			return self::mark_sub_fields( (array) ( $field['sub_fields'] ?? [] ), $value, $name, $post_id );
		}

		if ( 'repeater' !== $type && 'flexible_content' !== $type ) {
			return $value;
		}

		$meta = 'flexible_content' === $type ? get_post_meta( $post_id, '_' . $name . '_layout_meta', true ) : [];
		$meta = is_array( $meta ) ? $meta : [];

		foreach ( $value as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$row = self::mark_sub_fields( AcfFieldWalker::row_sub_fields( $field, $row ), $row, $name . '_' . $index, $post_id );

			if ( in_array( (int) $index, array_map( 'intval', (array) ( $meta['disabled'] ?? [] ) ), true ) ) {
				$row['acf_fc_layout_disabled'] = 1;
			}
			if ( ! empty( $meta['renamed'][ $index ] ) ) {
				$row['acf_fc_layout_custom_label'] = (string) $meta['renamed'][ $index ];
			}

			$value[ $index ] = $row;
		}

		return $value;
	}

	/**
	 * @param array<int,array<string,mixed>> $sub_fields
	 * @param array<string,mixed>            $row
	 * @return array<string,mixed>
	 */
	private static function mark_sub_fields( array $sub_fields, array $row, string $name, int $post_id ): array {
		foreach ( $sub_fields as $sub_field ) {
			$key = $sub_field['key'] ?? '';
			if ( '' !== $key && isset( $row[ $key ] ) ) {
				$row[ $key ] = self::mark_layouts( $sub_field, $row[ $key ], $name . '_' . ( $sub_field['name'] ?? '' ), $post_id );
			}
		}

		return $row;
	}
}
