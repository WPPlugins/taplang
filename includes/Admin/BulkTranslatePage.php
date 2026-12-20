<?php

namespace TapLang\Admin;

use TapLang\Core\LanguageManager;
use TapLang\Core\TaxonomyRelationManager;
use TapLang\Core\TranslationQueue;
use TapLang\Database\QueueTable;
use TapLang\Helpers\LanguageHelper;
use TapLang\Translation\Bulk\BulkSourceRegistry;
use TapLang\Translation\UsageTracker;

defined( 'ABSPATH' ) || exit;

class BulkTranslatePage {

	public function __construct( private readonly LanguageManager $language_manager ) {}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$languages   = $this->language_manager->get_languages();
		$default     = (string) get_option( 'taplang_default_language', '' );
		$post_types  = LanguageHelper::get_enabled_post_types();
		$taxonomies  = $this->get_enabled_taxonomies( $post_types );
		$menus       = $this->get_default_language_menus( $default );
		$sources     = $this->group_sources( BulkSourceRegistry::all() );
		$counts      = QueueTable::count_by_status();
		$usage_today = UsageTracker::get_usage();
		$usage_limit = UsageTracker::get_limit();

		require TAPLANG_DIR . 'templates/admin/bulk-translate.php';
	}

	/**
	 * @param array<string,\WP_Post_Type> $post_types
	 * @return array<string,\WP_Taxonomy>
	 */
	private function get_enabled_taxonomies( array $post_types ): array {
		$taxonomies = [];
		foreach ( array_keys( $post_types ) as $post_type ) {
			foreach ( get_object_taxonomies( $post_type, 'objects' ) as $slug => $taxonomy ) {
				if ( $taxonomy->show_ui ) {
					$taxonomies[ $slug ] = $taxonomy;
				}
			}
		}
		return $taxonomies;
	}

	/**
	 * @param \TapLang\Translation\Bulk\BulkSourceInterface[] $sources
	 * @return array<string,\TapLang\Translation\Bulk\BulkSourceInterface[]> nagłówek wiersza => źródła
	 */
	private function group_sources( array $sources ): array {
		$groups = [];
		foreach ( $sources as $source ) {
			$groups[ $source->get_group() ][] = $source;
		}
		return $groups;
	}

	/** @return \WP_Term[] menu w języku domyślnym (lub bez przypisanego języka) */
	private function get_default_language_menus( string $default_lang ): array {
		$relation_manager = new TaxonomyRelationManager();
		$menus            = wp_get_nav_menus();

		return array_values(
			array_filter(
				$menus,
				static function ( \WP_Term $menu ) use ( $relation_manager, $default_lang ) {
					$lang = $relation_manager->get_term_language( $menu->term_id );
					return ! $lang || $lang === $default_lang;
				}
			)
		);
	}

	public function handle_enqueue_all(): void {
		check_ajax_referer( 'taplang_bulk', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		$default    = (string) get_option( 'taplang_default_language', '' );
		$langs      = array_values(
			array_filter(
				array_map( 'sanitize_key', (array) ( $_POST['langs'] ?? [] ) ),
				fn( string $lang ) => $lang !== $default && isset( $this->language_manager->get_languages()[ $lang ] )
			)
		);
		$post_types = array_map( 'sanitize_key', (array) ( $_POST['post_types'] ?? [] ) );
		$source_ids = array_map( 'sanitize_key', (array) ( $_POST['sources'] ?? [] ) );
		$only_new   = ! empty( $_POST['only_missing'] );

		$taxonomies = array_filter(
			array_map( 'sanitize_key', (array) ( $_POST['taxonomies'] ?? [] ) ),
			'taxonomy_exists'
		);

		$menu_ids = array_filter(
			array_map( 'absint', (array) ( $_POST['menus'] ?? [] ) ),
			static fn( int $menu_id ) => (bool) wp_get_nav_menu_object( $menu_id )
		);

		if ( empty( $langs ) ) {
			wp_send_json_error( [ 'message' => __( 'Choose at least one language.', 'taplang' ) ] );
		}

		$queue    = new TranslationQueue();
		$batch_id = wp_generate_uuid4();
		$queued   = 0;

		if ( ! empty( $post_types ) || ! empty( $taxonomies ) || ! empty( $menu_ids ) ) {
			// Odznaczone wszystkie typy treści znaczą „żadne”, nie „wszystkie”.
			$result  = $queue->enqueue_all( $langs, $post_types, $only_new, array_values( $taxonomies ), array_values( $menu_ids ), false, $batch_id );
			$queued += $result['queued'];
		}

		$sources = BulkSourceRegistry::all();
		foreach ( array_unique( $source_ids ) as $source_id ) {
			if ( isset( $sources[ $source_id ] ) ) {
				$queued += $sources[ $source_id ]->enqueue( $queue, $langs, $batch_id, $only_new );
			}
		}

		wp_send_json_success(
			[
				'batch_id' => $batch_id,
				'queued'   => $queued,
				'counts'   => QueueTable::count_by_status(),
			]
		);
	}

	public function handle_process_now(): void {
		check_ajax_referer( 'taplang_bulk', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		$queue  = new TranslationQueue();
		$result = $queue->process_batch( (int) apply_filters( 'taplang_queue_batch_size', 5 ) );

		wp_send_json_success( array_merge( $result, [ 'counts' => QueueTable::count_by_status() ] ) );
	}

	public function handle_clear_finished(): void {
		check_ajax_referer( 'taplang_bulk', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		QueueTable::clear_finished();
		wp_send_json_success( [ 'counts' => QueueTable::count_by_status() ] );
	}

	public function handle_requeue_failed(): void {
		check_ajax_referer( 'taplang_bulk', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		$requeued = QueueTable::requeue_failed();
		wp_send_json_success( [ 'requeued' => $requeued, 'counts' => QueueTable::count_by_status() ] );
	}

	public function handle_status(): void {
		check_ajax_referer( 'taplang_bulk', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		wp_send_json_success( [
			'counts'     => QueueTable::count_by_status(),
			'usageToday' => UsageTracker::get_usage(),
			'usageLimit' => UsageTracker::get_limit(),
		] );
	}
}
