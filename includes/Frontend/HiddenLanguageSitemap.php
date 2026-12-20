<?php

namespace TapLang\Frontend;

use TapLang\Core\LanguageManager;

defined( 'ABSPATH' ) || exit;

/**
 * Mapy witryny bez treści w językach niepublicznych. Takie strony dają gościowi 404
 * (FrontendController::block_hidden_language()), więc ich adresy w mapie to błędy
 * w Google Search Console.
 *
 * Rdzeń WordPressa filtrowany jest warunkiem w zapytaniu, a wtyczki SEO dostają listę
 * ID do pominięcia. Treść bez przypisanego języka zostaje w mapie. Obiekty tłumaczone
 * w miejscu też, bo mają tylko adres w języku domyślnym.
 */
class HiddenLanguageSitemap {

	private const META_KEY = '_taplang_language_code';

	/** @var array<string,int[]> `post`|`term` => ID w ukrytych językach */
	private array $ids = [];

	public function __construct( private readonly LanguageManager $language_manager ) {}

	/**
	 * Mapa rdzenia: `wp_sitemaps_posts_query_args` i `wp_sitemaps_taxonomies_query_args`.
	 *
	 * @param mixed $args
	 * @return mixed
	 */
	public function filter_core_query_args( $args ) {
		$hidden = $this->language_manager->get_hidden_codes();
		if ( empty( $hidden ) || ! is_array( $args ) ) {
			return $args;
		}

		$clause = [
			'relation' => 'OR',
			[
				'key'     => self::META_KEY,
				'value'   => $hidden,
				'compare' => 'NOT IN',
			],
			[
				'key'     => self::META_KEY,
				'compare' => 'NOT EXISTS',
			],
		];

		$args['meta_query'] = empty( $args['meta_query'] ) // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			? [ $clause ]
			: [ 'relation' => 'AND', $args['meta_query'], $clause ];

		return $args;
	}

	/**
	 * Lista ID wpisów wykluczonych z mapy (Yoast, AIOSEO).
	 *
	 * @param mixed $ids
	 * @return mixed
	 */
	public function exclude_posts( $ids ) {
		return $this->exclude( $ids, 'post' );
	}

	/**
	 * Lista ID termów wykluczonych z mapy (Yoast, AIOSEO).
	 *
	 * @param mixed $ids
	 * @return mixed
	 */
	public function exclude_terms( $ids ) {
		return $this->exclude( $ids, 'term' );
	}

	/**
	 * @param mixed $ids
	 * @return mixed
	 */
	private function exclude( $ids, string $type ) {
		if ( ! is_array( $ids ) ) {
			return $ids;
		}

		return array_values( array_unique( array_merge( $ids, $this->hidden_ids( $type ) ) ) );
	}

	/** @return int[] */
	private function hidden_ids( string $type ): array {
		if ( isset( $this->ids[ $type ] ) ) {
			return $this->ids[ $type ];
		}

		global $wpdb;

		$ids = [];
		foreach ( $this->language_manager->get_hidden_codes() as $code ) {
			$query = 'term' === $type
				? $wpdb->prepare( 'SELECT term_id FROM %i WHERE meta_key = %s AND meta_value = %s', $wpdb->termmeta, self::META_KEY, $code )
				: $wpdb->prepare( 'SELECT post_id FROM %i WHERE meta_key = %s AND meta_value = %s', $wpdb->postmeta, self::META_KEY, $code );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $query to wynik prepare() tuż wyżej
			$ids = array_merge( $ids, array_map( 'intval', (array) $wpdb->get_col( $query ) ) );
		}

		$this->ids[ $type ] = $ids;

		return $ids;
	}
}
