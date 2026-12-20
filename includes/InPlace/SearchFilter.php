<?php

namespace TapLang\InPlace;

use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Wyszukiwarka frontu w języku gościa znajduje obiekty tłumaczone w miejscu (produkty)
 * także po przetłumaczonej nazwie, opisie i zajawce — bez tego angielski gość szukający
 * „cottage” nie znajdzie produktu, którego źródłowa nazwa to „Domek”.
 *
 * Trafienie: wszystkie słowa w polach źródłowych (warunek rdzenia) albo wszystkie
 * w tłumaczeniach na język gościa — każde słowo w dowolnym z przetłumaczonych pól.
 */
final class SearchFilter {

	private const FIELDS = [ 'title', 'content', 'excerpt' ];

	/**
	 * @param mixed $search fragment WHERE zbudowany przez WP_Query
	 * @param mixed $query
	 * @return mixed
	 */
	public function filter_search( $search, $query ) {
		if ( ! is_string( $search ) || '' === $search || ! $query instanceof \WP_Query || ! $query->is_search() ) {
			return $search;
		}

		$lang = RenderContext::language();
		if ( null === $lang || ! $this->covers_inplace_type( $query ) ) {
			return $search;
		}

		$terms = array_filter(
			array_map( 'strval', (array) $query->get( 'search_terms' ) ),
			static fn( string $term ): bool => '' !== $term && ! str_starts_with( $term, '-' )
		);
		if ( empty( $terms ) ) {
			return $search;
		}

		global $wpdb;

		$keys = array_map( static fn( string $field ): string => TranslationStore::meta_key( $lang, $field ), self::FIELDS );

		$translated = [];
		foreach ( $terms as $term ) {
			$translated[] = $wpdb->prepare(
				"{$wpdb->posts}.ID IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ( %s, %s, %s ) AND meta_value LIKE %s )",
				$keys[0],
				$keys[1],
				$keys[2],
				'%' . $wpdb->esc_like( $term ) . '%'
			);
		}

		// Rdzeń dokleja warunek hasła dla niezalogowanych — musi objąć też nasze trafienia.
		$password = '';
		$needle   = " AND ({$wpdb->posts}.post_password = '') ";
		if ( str_contains( $search, $needle ) ) {
			$password = $needle;
			$search   = str_replace( $needle, '', $search );
		}

		$core = preg_replace( '/^\s*AND\s*/i', '', $search, 1 );

		return ' AND ( ' . $core . ' OR ( ' . implode( ' AND ', $translated ) . ' ) )' . $password;
	}

	private function covers_inplace_type( \WP_Query $query ): bool {
		$types = array_filter( array_map( 'strval', (array) $query->get( 'post_type' ) ) );

		if ( empty( $types ) || in_array( 'any', $types, true ) ) {
			return ! empty( LanguageHelper::get_inplace_post_types() );
		}

		return (bool) array_intersect( $types, LanguageHelper::get_inplace_post_types() );
	}
}
