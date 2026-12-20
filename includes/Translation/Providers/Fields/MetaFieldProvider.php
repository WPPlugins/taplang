<?php

namespace TapLang\Translation\Providers\Fields;

use TapLang\Core\ContentCloner;
use TapLang\Translation\Contracts\FieldProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Provider pól oparty na prostej mapie kluczy postmeta: klucz => etykieta.
 *
 * Pokrywa większość wtyczek trzymających teksty w postmeta jako zwykłe stringi
 * (wtyczki SEO, opisy dodatkowe itp.). Wtyczki ze strukturami zagnieżdżonymi
 * (tablice, JSON) potrzebują własnego providera.
 */
class MetaFieldProvider implements FieldProviderInterface {

	/**
	 * @param string               $id         prefiks pól, np. `rankmath`
	 * @param string               $label      nazwa dla użytkownika
	 * @param array<string,string> $meta_map   klucz postmeta => etykieta pola
	 * @param string[]             $skip_meta  klucze pomijane przy klonowaniu (np. wyniki analizy)
	 * @param string[]             $patterns   wzorce chronionych zmiennych (PlaceholderGuard)
	 * @param callable():bool      $available  test dostępności wtyczki
	 */
	public function __construct(
		private readonly string $id,
		private readonly string $label,
		private readonly array $meta_map,
		private readonly array $skip_meta,
		private readonly array $patterns,
		private readonly \Closure $available,
	) {}

	public function get_id(): string {
		return $this->id;
	}

	public function get_label(): string {
		return $this->label;
	}

	public function is_available(): bool {
		return (bool) ( $this->available )();
	}

	public function supports( int $post_id ): bool {
		return true;
	}

	public function collect( int $post_id ): array {
		$leaves = [];

		foreach ( array_keys( $this->meta_map ) as $meta_key ) {
			$value = get_post_meta( $post_id, $meta_key, true );

			if ( ! is_string( $value ) || '' === trim( $value ) ) {
				continue;
			}

			// leaf_id to nazwa meta — liść potrzebuje tylko wartości.
			$leaves[ $meta_key ] = [ 'value' => $value ];
		}

		return $leaves;
	}

	public function apply( int $target_post_id, int $source_post_id, array $translated, array $leaves ): void {
		foreach ( $translated as $meta_key => $value ) {
			if ( ! isset( $this->meta_map[ $meta_key ] ) || '' === trim( (string) $value ) ) {
				continue;
			}

			update_post_meta( $target_post_id, $meta_key, ContentCloner::slash( $value ) );
		}
	}

	public function label_for( string $leaf_id ): string {
		$name = $this->meta_map[ $leaf_id ] ?? $leaf_id;

		return sprintf( '%s: %s', $this->label, $name );
	}

	public function get_skipped_meta_keys(): array {
		return $this->skip_meta;
	}

	public function get_placeholder_patterns(): array {
		return $this->patterns;
	}
}
