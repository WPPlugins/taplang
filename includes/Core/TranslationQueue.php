<?php

namespace TapLang\Core;

use TapLang\Database\QueueTable;
use TapLang\Helpers\LanguageHelper;
use TapLang\Translation\Bulk\BulkSourceRegistry;
use TapLang\Translation\MenuItemTranslator;
use TapLang\Translation\PostTranslator;
use TapLang\Translation\TermTranslator;
use TapLang\Translation\TranslationService;
use TapLang\Translation\UsageTracker;

defined( 'ABSPATH' ) || exit;

class TranslationQueue {

	private PostRelationManager $relation_manager;
	private TaxonomyRelationManager $taxonomy_relation_manager;

	public function __construct() {
		$this->relation_manager          = new PostRelationManager();
		$this->taxonomy_relation_manager = new TaxonomyRelationManager();
	}

	public function enqueue( int $source_post_id, string $target_lang, string $batch_id, bool $skip_up_to_date = false ): bool {
		if ( QueueTable::has_pending( $source_post_id, $target_lang ) ) {
			return false;
		}

		if ( $skip_up_to_date && $this->relation_manager->translation_exists( $source_post_id, $target_lang ) ) {
			$translation_id = $this->relation_manager->get_translation( $source_post_id, $target_lang );
			if ( $translation_id && ! ( new SyncTracker() )->is_outdated( $translation_id ) ) {
				return false;
			}
		}

		return false !== QueueTable::insert( $source_post_id, $target_lang, $batch_id );
	}

	public function enqueue_term( int $term_id, string $target_lang, string $batch_id ): bool {
		if ( QueueTable::has_pending( 0, $target_lang, 'term', $term_id ) ) {
			return false;
		}

		if ( $this->taxonomy_relation_manager->translation_exists( $term_id, $target_lang ) ) {
			return false;
		}

		return false !== QueueTable::insert( 0, $target_lang, $batch_id, 'term', $term_id );
	}

	/**
	 * Obiekt tłumaczony w miejscu (produkt, kategoria produktu, wartość atrybutu…) —
	 * zadanie uzupełnia brakujące tłumaczenia jego pól, bez tworzenia kopii.
	 *
	 * @param string $object_type 'inplace_post' albo 'inplace_term'
	 */
	public function enqueue_inplace( string $object_type, int $object_id, string $target_lang, string $batch_id ): bool {
		if ( ! in_array( $object_type, [ 'inplace_post', 'inplace_term' ], true ) || $object_id <= 0 ) {
			return false;
		}

		// Produkt jest też „postem źródłowym” — strona postępu pokaże jego nazwę.
		$source_post_id = 'inplace_post' === $object_type ? $object_id : 0;

		if ( QueueTable::has_pending( $source_post_id, $target_lang, $object_type, $object_id ) ) {
			return false;
		}

		return false !== QueueTable::insert( $source_post_id, $target_lang, $batch_id, $object_type, $object_id );
	}

	/**
	 * Zadanie własnego typu wniesionego przez źródło masowe (BulkJobHandlerInterface).
	 */
	public function enqueue_job( string $object_type, int $object_id, string $target_lang, string $batch_id ): bool {
		if ( '' === $object_type || strlen( $object_type ) > 20 || $object_id <= 0 ) {
			return false;
		}

		if ( QueueTable::has_pending( 0, $target_lang, $object_type, $object_id ) ) {
			return false;
		}

		return false !== QueueTable::insert( 0, $target_lang, $batch_id, $object_type, $object_id );
	}

	public function enqueue_menu( int $menu_id, string $target_lang, string $batch_id, bool $skip_up_to_date = false ): bool {
		if ( QueueTable::has_pending( 0, $target_lang, 'menu', $menu_id ) ) {
			return false;
		}

		if ( $skip_up_to_date && $this->taxonomy_relation_manager->translation_exists( $menu_id, $target_lang ) ) {
			return false;
		}

		return false !== QueueTable::insert( 0, $target_lang, $batch_id, 'menu', $menu_id );
	}

	/**
	 * @param string[] $target_langs
	 * @param string[] $post_types
	 * @param string[] $taxonomies
	 * @param int[]    $menu_ids
	 * @param bool     $all_types_if_empty pusta lista typów = wszystkie włączone (WP-CLI); strona
	 *                                     „Tłumaczenie masowe” podaje false — odznaczone typy znaczą „żadne”
	 * @param string   $batch_id           wspólna partia z zadaniami źródeł masowych; pusty = nowa
	 * @return array{batch_id:string,queued:int}
	 */
	public function enqueue_all(
		array $target_langs,
		array $post_types,
		bool $skip_up_to_date = true,
		array $taxonomies = [],
		array $menu_ids = [],
		bool $all_types_if_empty = true,
		string $batch_id = ''
	): array {
		$batch_id = '' !== $batch_id ? $batch_id : wp_generate_uuid4();
		$queued   = 0;

		// Typy i taksonomie tłumaczone w miejscu nie mają kopii do utworzenia. Lista, z której
		// po odsianiu nic nie zostało, nie może się zamienić w „wszystkie typy” (pusta = wszystkie).
		$requested_types = $post_types;
		$post_types      = array_values( array_filter( $post_types, static fn( $type ) => ! LanguageHelper::is_inplace_post_type( (string) $type ) ) );
		$taxonomies      = array_values( array_filter( $taxonomies, static fn( $tax ) => ! LanguageHelper::is_inplace_taxonomy( (string) $tax ) ) );

		if ( ( empty( $requested_types ) && $all_types_if_empty ) || ! empty( $post_types ) ) {
			$queued += $this->enqueue_posts( $target_langs, $post_types, $batch_id, $skip_up_to_date );
		}

		if ( ! empty( $taxonomies ) ) {
			$queued += $this->enqueue_terms( $target_langs, $taxonomies, $batch_id );
		}

		if ( ! empty( $menu_ids ) ) {
			$queued += $this->enqueue_menus( $target_langs, $menu_ids, $batch_id, $skip_up_to_date );
		}

		return [
			'batch_id' => $batch_id,
			'queued'   => $queued,
		];
	}

	private function enqueue_posts( array $target_langs, array $post_types, string $batch_id, bool $skip_up_to_date ): int {
		$default_lang = (string) get_option( 'taplang_default_language', '' );
		$queued       = 0;

		$query = new \WP_Query(
			[
				'post_type'      => ! empty( $post_types ) ? $post_types : array_keys( LanguageHelper::get_enabled_post_types() ),
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					[
						'key'     => '_taplang_language_code',
						'value'   => $default_lang,
						'compare' => '=',
					],
					[
						'key'     => '_taplang_language_code',
						'compare' => 'NOT EXISTS',
					],
				],
			]
		);

		foreach ( $query->posts as $post_id ) {
			foreach ( $target_langs as $lang ) {
				if ( $lang === $default_lang ) {
					continue;
				}
				if ( $this->enqueue( (int) $post_id, $lang, $batch_id, $skip_up_to_date ) ) {
					++$queued;
				}
			}
		}

		return $queued;
	}

	/**
	 * @param string[] $target_langs
	 * @param string[] $taxonomies
	 */
	private function enqueue_terms( array $target_langs, array $taxonomies, string $batch_id ): int {
		$default_lang = (string) get_option( 'taplang_default_language', '' );
		$queued       = 0;

		$term_ids = get_terms(
			[
				'taxonomy'   => $taxonomies,
				'hide_empty' => false,
				'fields'     => 'ids',
			]
		);

		if ( is_wp_error( $term_ids ) ) {
			return 0;
		}

		foreach ( $term_ids as $term_id ) {
			$term_lang = $this->taxonomy_relation_manager->get_term_language( (int) $term_id );
			if ( $term_lang && $term_lang !== $default_lang ) {
				continue;
			}

			foreach ( $target_langs as $lang ) {
				if ( $lang === $default_lang ) {
					continue;
				}
				if ( $this->enqueue_term( (int) $term_id, $lang, $batch_id ) ) {
					++$queued;
				}
			}
		}

		return $queued;
	}

	/**
	 * @param string[] $target_langs
	 * @param int[]    $menu_ids
	 */
	private function enqueue_menus( array $target_langs, array $menu_ids, string $batch_id, bool $skip_up_to_date ): int {
		$default_lang = (string) get_option( 'taplang_default_language', '' );
		$queued       = 0;

		foreach ( $menu_ids as $menu_id ) {
			$menu_lang = $this->taxonomy_relation_manager->get_term_language( (int) $menu_id );
			if ( $menu_lang && $menu_lang !== $default_lang ) {
				continue;
			}

			foreach ( $target_langs as $lang ) {
				if ( $lang === $default_lang ) {
					continue;
				}
				if ( $this->enqueue_menu( (int) $menu_id, $lang, $batch_id, $skip_up_to_date ) ) {
					++$queued;
				}
			}
		}

		return $queued;
	}

	/** @return array{processed:int,done:int,failed:int,stopped_reason:string} */
	public function process_batch( int $limit = 5 ): array {
		$processed = 0;
		$done      = 0;
		$failed    = 0;
		$stopped   = '';

		foreach ( QueueTable::find_pending( $limit ) as $job ) {
			if ( $this->is_api_limit_reached() ) {
				$stopped = 'api_limit';
				break;
			}

			++$processed;
			$object_type = $job['object_type'] ?: 'post';

			try {
				$this->process_job( (int) $job['object_id'], $object_type, $job['target_lang'] );
				QueueTable::mark_status( (int) $job['id'], 'done' );
				++$done;
			} catch ( \Throwable $e ) {
				QueueTable::mark_status( (int) $job['id'], 'failed', $e->getMessage() );
				++$failed;
			}

			// Tłumaczenie całego menu to potencjalnie wiele wywołań API na jeden
			// wiersz kolejki — kończymy batch po nim, żeby nie przestrzelić limitu dnia.
			if ( 'menu' === $object_type ) {
				break;
			}
		}

		return [
			'processed'      => $processed,
			'done'           => $done,
			'failed'         => $failed,
			'stopped_reason' => $stopped,
		];
	}

	private function process_job( int $object_id, string $object_type, string $target_lang ): void {
		match ( $object_type ) {
			'term'         => $this->process_term_job( $object_id, $target_lang ),
			'menu'         => $this->process_menu_job( $object_id, $target_lang ),
			'inplace_post' => ( new \TapLang\InPlace\BulkTranslator() )->translate_post( $object_id, $target_lang ),
			'inplace_term' => ( new \TapLang\InPlace\BulkTranslator() )->translate_term( $object_id, $target_lang ),
			'post'         => $this->process_post_job( $object_id, $target_lang ),
			default        => $this->process_custom_job( $object_id, $object_type, $target_lang ),
		};
	}

	/**
	 * Zadanie wniesione przez źródło masowe integracji. Gdy integracja jest wyłączona,
	 * zadanie kończy się błędem — wcześniej nieznany typ szedł do tłumaczenia wpisu
	 * o tym samym ID.
	 */
	private function process_custom_job( int $object_id, string $object_type, string $target_lang ): void {
		$handler = BulkSourceRegistry::handler_for( $object_type );
		if ( null === $handler ) {
			throw new \RuntimeException( esc_html__( 'The integration that handles this item is turned off or not installed.', 'taplang' ) );
		}

		$handler->process( $object_id, $target_lang );
	}

	private function process_post_job( int $source_post_id, string $target_lang ): void {
		if ( ! get_post( $source_post_id ) ) {
			throw new \RuntimeException( esc_html__( 'The source post does not exist.', 'taplang' ) );
		}

		$translation_id = $this->relation_manager->get_translation( $source_post_id, $target_lang );

		if ( ! $translation_id || ! $this->relation_manager->translation_exists( $source_post_id, $target_lang ) ) {
			$cloner = new ContentCloner( $this->relation_manager, new TranslationService() );
			$result = $cloner->clone_post( $source_post_id, $target_lang, true );
			if ( is_wp_error( $result ) ) {
				throw new \RuntimeException( esc_html( $result->get_error_message() ) );
			}
			return;
		}

		$source_lang = $this->relation_manager->get_post_language( $source_post_id ) ?: (string) get_option( 'taplang_default_language', '' );
		$translator  = new PostTranslator( new TranslationService() );
		$translator->translate_into( $source_post_id, $translation_id, $source_lang, $target_lang );
	}

	private function process_term_job( int $term_id, string $target_lang ): void {
		$term = get_term( $term_id );
		if ( ! $term instanceof \WP_Term ) {
			throw new \RuntimeException( esc_html__( 'The source term does not exist.', 'taplang' ) );
		}

		$translation_id = $this->taxonomy_relation_manager->get_translation( $term_id, $target_lang );

		if ( ! $translation_id || ! $this->taxonomy_relation_manager->translation_exists( $term_id, $target_lang ) ) {
			$cloner = new TermCloner( $this->taxonomy_relation_manager, new TranslationService() );
			$result = $cloner->clone_term( $term_id, $term->taxonomy, $target_lang, true );
			if ( is_wp_error( $result ) ) {
				throw new \RuntimeException( esc_html( $result->get_error_message() ) );
			}
			return;
		}

		$source_lang = $this->taxonomy_relation_manager->get_term_language( $term_id ) ?: (string) get_option( 'taplang_default_language', '' );
		$translator  = new TermTranslator( new TranslationService() );
		$translator->translate_into( $term_id, $translation_id, $source_lang, $target_lang );
	}

	private function process_menu_job( int $menu_id, string $target_lang ): void {
		if ( ! wp_get_nav_menu_object( $menu_id ) ) {
			throw new \RuntimeException( esc_html__( 'The source menu does not exist.', 'taplang' ) );
		}

		$translation_id = $this->taxonomy_relation_manager->get_translation( $menu_id, $target_lang );

		if ( ! $translation_id || ! $this->taxonomy_relation_manager->translation_exists( $menu_id, $target_lang ) ) {
			$cloner = new MenuCloner( $this->taxonomy_relation_manager, $this->relation_manager, new TranslationService() );
			$result = $cloner->clone_menu( $menu_id, $target_lang, true );
			if ( is_wp_error( $result ) ) {
				throw new \RuntimeException( esc_html( $result->get_error_message() ) );
			}
			return;
		}

		$source_lang = $this->taxonomy_relation_manager->get_term_language( $menu_id ) ?: (string) get_option( 'taplang_default_language', '' );
		$this->resync_menu_translation( $translation_id, $source_lang, $target_lang );
	}

	/** Retłumaczy istniejące pozycje docelowego menu na podstawie ich pozycji źródłowych. */
	private function resync_menu_translation( int $translation_menu_id, string $source_lang, string $target_lang ): void {
		$items = wp_get_nav_menu_items( $translation_menu_id, [ 'orderby' => 'menu_order' ] );
		if ( ! is_array( $items ) ) {
			return;
		}

		$translator = new MenuItemTranslator( new TranslationService() );
		foreach ( $items as $item ) {
			$source_item_id = (int) get_post_meta( $item->ID, '_taplang_source_post_id', true );
			$translator->translate_item( (int) $item->ID, $source_lang, $target_lang, true, $source_item_id ?: null );
		}
	}

	private function is_api_limit_reached(): bool {
		return UsageTracker::is_limit_reached();
	}
}
