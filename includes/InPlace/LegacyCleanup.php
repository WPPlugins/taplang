<?php

namespace TapLang\InPlace;

use TapLang\Core\LanguageManager;
use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Porządek po przejściu typu na tłumaczenie w miejscu.
 *
 * Wcześniejsze wersje oznaczały oryginały metą języka domyślnego (np. przy pierwszym
 * klonie). Obiekt w miejscu istnieje we wszystkich językach, więc taka meta tylko
 * szkodzi — w zapytaniach mieszanych (wyszukiwarka) chowałaby produkt w innych
 * językach. Zdejmujemy ją partiami, raz na zestaw typów.
 *
 * Kopie (klony) z wcześniejszych wersji zostają nietknięte — to cudza treść;
 * administrator dostaje komunikat, żeby przeniósł teksty do zakładek i usunął kopie.
 */
final class LegacyCleanup {

	public const OPTION = 'taplang_inplace_cleanup';

	private const BATCH = 500;

	public function __construct( private readonly LanguageManager $languages ) {}

	/** admin_init (20) */
	public function maybe_run(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$post_types = LanguageHelper::get_inplace_post_types();
		$taxonomies = LanguageHelper::get_inplace_taxonomies();
		$default    = $this->languages->get_default_language();

		if ( ( empty( $post_types ) && empty( $taxonomies ) ) || ! $default ) {
			return;
		}

		$signature = md5( (string) wp_json_encode( [ $post_types, $taxonomies, $default->code ] ) );
		$state     = (array) get_option( self::OPTION, [] );

		if ( ( $state['signature'] ?? '' ) === $signature && ! empty( $state['done'] ) ) {
			return;
		}

		$language_clause = [
			'key'     => '_taplang_language_code',
			'value'   => [ $default->code, '' ],
			'compare' => 'IN',
		];

		$post_ids = empty( $post_types ) ? [] : get_posts(
			[
				'post_type'        => $post_types,
				'post_status'      => 'any',
				'posts_per_page'   => self::BATCH,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'meta_query'       => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- jednorazowe sprzątanie w panelu
					'relation' => 'AND',
					$language_clause,
					[
						'key'     => '_taplang_source_post_id',
						'compare' => 'NOT EXISTS',
					],
				],
			]
		);

		foreach ( $post_ids as $post_id ) {
			delete_post_meta( (int) $post_id, '_taplang_language_code' );
		}

		$term_ids = empty( $taxonomies ) ? [] : get_terms(
			[
				'taxonomy'   => $taxonomies,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => self::BATCH,
				'meta_query' => [ $language_clause ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- jednorazowe sprzątanie w panelu
			]
		);
		$term_ids = is_array( $term_ids ) ? $term_ids : [];

		foreach ( $term_ids as $term_id ) {
			delete_term_meta( (int) $term_id, '_taplang_language_code' );
		}

		$clones = empty( $post_types ) ? [] : get_posts(
			[
				'post_type'        => $post_types,
				'post_status'      => 'any',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'meta_key'         => '_taplang_source_post_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- jednorazowe sprzątanie w panelu
			]
		);

		update_option(
			self::OPTION,
			[
				'signature' => $signature,
				'done'      => count( $post_ids ) < self::BATCH && count( $term_ids ) < self::BATCH,
				'clones'    => count( $clones ),
			],
			false
		);
	}

	/** admin_notices */
	public function notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$clones = (int) ( ( (array) get_option( self::OPTION, [] ) )['clones'] ?? 0 );
		if ( $clones < 1 ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: number of translated copies */
					_n(
						'TapLang: %d translated copy of a product (or other content now translated in place) remains from an earlier version. Move its texts to the Translations tab of the original and delete the copy — otherwise it shows up as a separate item.',
						'TapLang: %d translated copies of products (or other content now translated in place) remain from an earlier version. Move their texts to the Translations tab of the originals and delete the copies — otherwise they show up as separate items.',
						$clones,
						'taplang'
					),
					$clones
				)
			)
		);
	}
}
