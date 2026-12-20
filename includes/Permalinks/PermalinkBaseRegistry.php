<?php

namespace TapLang\Permalinks;

use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Bazy adresów typów treści i taksonomii objętych TapLang — to, co ustawia się na
 * Ustawienia → Bezpośrednie odnośniki (kategoria, tag, produkt WooCommerce…) albo
 * w `rewrite['slug']` typu z innej wtyczki.
 *
 * Wpis = jeden prefiks dosłowny i obiekty, które go używają.
 */
final class PermalinkBaseRegistry {

	/** Typy i taksonomie bez bazy do tłumaczenia (adresy wpisów i stron są z permastruktury). */
	private const SKIP = [ 'post', 'page', 'attachment', 'post_format', 'nav_menu', 'link_category', 'wp_pattern_category' ];

	/** @var array<string,array{prefix:string,group:string,objects:array<int,array{kind:string,name:string,label:string}>}>|null */
	private static ?array $cache = null;

	/**
	 * @return array<string,array{prefix:string,group:string,objects:array<int,array{kind:string,name:string,label:string}>}> prefiks => wpis
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		global $wp_rewrite;
		if ( ! $wp_rewrite instanceof \WP_Rewrite || ! get_option( 'permalink_structure' ) ) {
			return [];
		}

		$entries = [];
		foreach ( self::objects() as [ $kind, $object ] ) {
			$rewrite = $object->rewrite;
			if ( ! is_array( $rewrite ) || '' === trim( (string) ( $rewrite['slug'] ?? '' ), '/' ) ) {
				continue;
			}

			$front  = ! empty( $rewrite['with_front'] ) ? (string) $wp_rewrite->front : '';
			$prefix = BaseRewriter::literal_prefix( (string) $rewrite['slug'], $front, (array) $wp_rewrite->rewritecode );
			if ( '' === $prefix ) {
				continue;
			}

			if ( ! isset( $entries[ $prefix ] ) ) {
				$entries[ $prefix ] = [
					'prefix'  => $prefix,
					'group'   => self::group( $kind, (string) $object->name ),
					'objects' => [],
				];
			}

			$entries[ $prefix ]['objects'][] = [
				'kind'  => $kind,
				'name'  => (string) $object->name,
				'label' => (string) ( $object->labels->name ?? $object->name ),
			];
		}

		/**
		 * Bazy adresów do tłumaczenia (Ustawienia → Bezpośrednie odnośniki, Przegląd).
		 *
		 * @param array<string,array> $entries prefiks => {prefix, group, objects}
		 */
		$filtered = apply_filters( 'taplang_permalink_bases', $entries );
		$entries  = is_array( $filtered ) ? $filtered : $entries;

		// Typy rejestrują się na init — wcześniej lista byłaby niepełna.
		if ( did_action( 'wp_loaded' ) ) {
			self::$cache = $entries;
		}

		return $entries;
	}

	/** @return string[] */
	public static function prefixes(): array {
		return array_map( 'strval', array_keys( self::all() ) );
	}

	/**
	 * Prefiksy obiektu (zwykle jeden).
	 *
	 * @param string $kind post_type|taxonomy
	 * @return string[]
	 */
	public static function prefixes_for( string $kind, string $name ): array {
		$prefixes = [];
		foreach ( self::all() as $prefix => $entry ) {
			foreach ( $entry['objects'] as $object ) {
				if ( $object['kind'] === $kind && $object['name'] === $name ) {
					$prefixes[] = (string) $prefix;
				}
			}
		}

		return $prefixes;
	}

	public static function reset_cache(): void {
		self::$cache = null;
	}

	/** @return array<int,array{0:string,1:\WP_Post_Type|\WP_Taxonomy}> */
	private static function objects(): array {
		$post_types = array_unique( array_merge(
			array_keys( LanguageHelper::get_enabled_post_types() ),
			LanguageHelper::get_inplace_post_types()
		) );

		$taxonomies = LanguageHelper::get_inplace_taxonomies();
		foreach ( $post_types as $post_type ) {
			$taxonomies = array_merge( $taxonomies, get_object_taxonomies( $post_type ) );
		}

		$objects = [];
		foreach ( $post_types as $post_type ) {
			$object = get_post_type_object( $post_type );
			if ( $object instanceof \WP_Post_Type && ! in_array( $post_type, self::SKIP, true ) && $object->publicly_queryable ) {
				$objects[] = [ 'post_type', $object ];
			}
		}

		foreach ( array_unique( $taxonomies ) as $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			if ( $object instanceof \WP_Taxonomy && ! in_array( $taxonomy, self::SKIP, true ) && $object->publicly_queryable ) {
				$objects[] = [ 'taxonomy', $object ];
			}
		}

		return $objects;
	}

	private static function group( string $kind, string $name ): string {
		$group = 'taxonomy' === $kind && in_array( $name, [ 'category', 'post_tag' ], true )
			? 'WordPress'
			: __( 'Other', 'taplang' );

		/**
		 * Nagłówek grupy bazy na stronie Bezpośrednich odnośników (np. „WooCommerce”).
		 *
		 * @param string $group
		 * @param string $kind  post_type|taxonomy
		 * @param string $name
		 */
		return (string) apply_filters( 'taplang_permalink_base_group', $group, $kind, $name );
	}
}
