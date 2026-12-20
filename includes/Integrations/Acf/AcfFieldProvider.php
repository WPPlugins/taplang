<?php

namespace TapLang\Integrations\Acf;

use TapLang\Translation\Contracts\StructuredFieldProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Pola Advanced Custom Fields jako FieldProvider.
 *
 * Cała logika chodzenia po repeaterach/group/flexible/clone zostaje w
 * AcfFieldWalker — tutaj jest wyłącznie adapter do wspólnego interfejsu.
 * Prefiks `acf:` jest ten sam co przed wprowadzeniem providerów, więc istniejące
 * wiersze w `taplang_sync_state` pozostają ważne.
 */
class AcfFieldProvider implements StructuredFieldProviderInterface {

	public function get_id(): string {
		return 'acf';
	}

	public function get_label(): string {
		return __( 'Advanced Custom Fields', 'taplang' );
	}

	public function is_available(): bool {
		return function_exists( 'get_field_objects' );
	}

	public function supports( int $post_id ): bool {
		return true;
	}

	public function collect( int $post_id ): array {
		return AcfFieldWalker::collect( $post_id );
	}

	public function apply( int $target_post_id, int $source_post_id, array $translated, array $leaves ): void {
		AcfFieldWalker::apply( $target_post_id, $source_post_id, $translated, $leaves );
	}

	public function missing_leaves( array $source_leaves, array $target_leaves ): array {
		return AcfFieldWalker::missing( $source_leaves, $target_leaves );
	}

	public function preview( string $leaf_id, string $value ): string {
		return AcfValuePreview::render( $leaf_id, $value );
	}

	public function get_skipped_meta_keys(): array {
		return [];
	}

	public function get_placeholder_patterns(): array {
		return [];
	}

	public function label_for( string $leaf_id ): string {
		return sprintf(
			/* translators: %s: human-readable ACF field path */
			__( 'ACF field: %s', 'taplang' ),
			self::path_label( $leaf_id )
		);
	}

	/**
	 * Leaf id z AcfFieldWalker ma postać `field_abc` albo `field_abc:0.field_def.title`.
	 * Zamieniamy field keys na etykiety z ACF, a indeksy wierszy repeatera na "#1".
	 */
	private static function path_label( string $leaf_id ): string {
		[ $top_key, $path ] = array_pad( explode( ':', $leaf_id, 2 ), 2, '' );

		$parts = [ self::field_label( $top_key ) ];

		foreach ( array_filter( explode( '.', $path ), static fn( string $s ): bool => '' !== $s ) as $segment ) {
			$parts[] = match ( true ) {
				AcfFieldWalker::ROWS === $segment => __( 'number of rows', 'taplang' ),
				is_numeric( $segment )            => '#' . ( (int) $segment + 1 ),
				default                           => self::field_label( $segment ),
			};
		}

		return implode( ' › ', $parts );
	}

	private static function field_label( string $key_or_name ): string {
		if ( ! function_exists( 'acf_get_field' ) || ! str_starts_with( $key_or_name, 'field_' ) ) {
			return $key_or_name;
		}

		$field = acf_get_field( $key_or_name );

		return is_array( $field ) && ! empty( $field['label'] ) ? (string) $field['label'] : $key_or_name;
	}
}
