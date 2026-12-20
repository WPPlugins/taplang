<?php

namespace TapLang\Integrations\WpmlConfig;

use TapLang\Strings\OptionStrings;
use TapLang\Translation\Contracts\FieldProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Pola własne wpisów oznaczone w `wpml-config.xml` jako `translate`. Klucze mogą
 * zawierać `*`, więc zamiast stałej mapy przegląda się meta konkretnego wpisu.
 *
 * Wtyczki oznaczają tak też wartości techniczne (np. `noindex`, adres obrazka) —
 * do API trafia tylko to, co wygląda na tekst do przeczytania.
 */
class WpmlConfigFieldProvider implements FieldProviderInterface {

	public const ID = 'wpmlcfg';

	/**
	 * @param string[] $translate klucze/wzorce meta do tłumaczenia
	 * @param string[] $ignore    klucze pomijane przy klonowaniu
	 */
	public function __construct(
		private readonly array $translate,
		private readonly array $ignore,
	) {}

	public function get_id(): string {
		return self::ID;
	}

	public function get_label(): string {
		return __( 'Custom fields (wpml-config.xml)', 'taplang' );
	}

	public function is_available(): bool {
		return ! empty( $this->translate );
	}

	public function supports( int $post_id ): bool {
		return ! empty( $this->translate );
	}

	public function collect( int $post_id ): array {
		$leaves = [];

		foreach ( (array) get_post_meta( $post_id ) as $meta_key => $values ) {
			$meta_key = (string) $meta_key;
			if ( ! $this->is_translated_key( $meta_key ) || 1 !== count( (array) $values ) ) {
				continue;
			}

			$value = get_post_meta( $post_id, $meta_key, true );
			if ( ! self::is_text( $value ) ) {
				continue;
			}

			// leaf_id to nazwa meta — liść potrzebuje tylko wartości.
			$leaves[ $meta_key ] = [ 'value' => (string) $value ];
		}

		ksort( $leaves );

		return $leaves;
	}

	public function apply( int $target_post_id, int $source_post_id, array $translated, array $leaves ): void {
		foreach ( $translated as $meta_key => $value ) {
			if ( ! isset( $leaves[ $meta_key ] ) || '' === trim( (string) $value ) ) {
				continue;
			}

			update_post_meta( $target_post_id, (string) $meta_key, wp_slash( (string) $value ) );
		}
	}

	public function label_for( string $leaf_id ): string {
		/* translators: %s: custom field (post meta) key */
		return sprintf( __( 'Custom field: %s', 'taplang' ), $leaf_id );
	}

	public function get_skipped_meta_keys(): array {
		return array_values( array_filter( $this->ignore, static fn( string $key ): bool => ! str_contains( $key, '*' ) ) );
	}

	public function get_placeholder_patterns(): array {
		return [];
	}

	private function is_translated_key( string $meta_key ): bool {
		foreach ( $this->translate as $pattern ) {
			if ( WpmlConfigParser::matches( $pattern, $meta_key ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Tekst dla człowieka, a nie wartość techniczna: odrzuca to, co odrzucają teksty
	 * opcji (liczby, adresy, kolory, tak/nie), oraz pojedyncze identyfikatory typu
	 * `noindex`, `max-image-preview`.
	 *
	 * @param mixed $value
	 */
	public static function is_text( $value ): bool {
		if ( ! OptionStrings::is_translatable_text( $value ) ) {
			return false;
		}

		return ! preg_match( '/^[a-z0-9_\-:]+$/', trim( (string) $value ) );
	}
}
