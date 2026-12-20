<?php

namespace TapLang\Admin;

use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;
use TapLang\Core\TranslationQueue;
use TapLang\Helpers\SecurityHelper;

defined( 'ABSPATH' ) || exit;

class BulkTranslateController {

	private const ACTION_PREFIX = 'taplang_translate_';
	private const ACTION_ALL    = 'taplang_translate_all';

	public function __construct( private readonly LanguageManager $language_manager ) {}

	/** @param array<string,string> $actions
	 *  @return array<string,string> */
	public function add_bulk_actions( array $actions ): array {
		$default_lang = (string) get_option( 'taplang_default_language', '' );

		foreach ( $this->language_manager->get_languages() as $code => $language ) {
			if ( $code === $default_lang ) {
				continue;
			}
			$actions[ self::ACTION_PREFIX . $code ] = sprintf(
				/* translators: %s: language name */
				__( 'TapLang: translate to %s', 'taplang' ),
				$language->native_name
			);
		}

		if ( count( $this->language_manager->get_languages() ) > 1 ) {
			$actions[ self::ACTION_ALL ] = __( 'TapLang: translate to all languages', 'taplang' );
		}

		return $actions;
	}

	public function handle_bulk_action( string $redirect_to, string $action, array $post_ids ): string {
		$is_all    = self::ACTION_ALL === $action;
		$is_single = str_starts_with( $action, self::ACTION_PREFIX ) && ! $is_all;

		if ( ! $is_all && ! $is_single ) {
			return $redirect_to;
		}

		if ( empty( $post_ids ) ) {
			return $redirect_to;
		}

		$target_langs = $is_all
			? array_diff( array_keys( $this->language_manager->get_languages() ), [ (string) get_option( 'taplang_default_language', '' ) ] )
			: [ substr( $action, strlen( self::ACTION_PREFIX ) ) ];

		$queue     = new TranslationQueue();
		$relations = new PostRelationManager();
		$batch_id  = wp_generate_uuid4();
		$queued    = 0;

		foreach ( array_map( 'intval', $post_ids ) as $post_id ) {
			foreach ( $target_langs as $lang ) {
				if ( ! self::can_queue( $relations, $post_id, (string) $lang ) ) {
					continue;
				}
				if ( $queue->enqueue( $post_id, (string) $lang, $batch_id, true ) ) {
					++$queued;
				}
			}
		}

		return add_query_arg(
			[
				'taplang_queued' => $queued,
				'taplang_batch'  => $batch_id,
			],
			$redirect_to
		);
	}

	/**
	 * Kolejka działa w cronie bez zalogowanego użytkownika, więc uprawnienia sprawdzamy
	 * przy dodawaniu zadania: istniejące tłumaczenie zadanie tylko aktualizuje,
	 * a brakujące tworzy jako nowy szkic.
	 */
	private static function can_queue( PostRelationManager $relations, int $post_id, string $lang ): bool {
		$translation_id = (int) $relations->get_translation( $post_id, $lang );

		if ( $translation_id ) {
			return current_user_can( 'edit_post', $post_id ) && current_user_can( 'edit_post', $translation_id );
		}

		return SecurityHelper::can_clone_post( $post_id );
	}

	public function show_admin_notice(): void {
		if ( ! isset( $_GET['taplang_queued'] ) || ! isset( $_GET['taplang_batch'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$queued = (int) $_GET['taplang_queued']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %d: liczba dodanych stron */
					_n( 'Added %d page to the translation queue.', 'Added %d pages to the translation queue.', $queued, 'taplang' ),
					$queued
				)
			),
			esc_url( admin_url( 'admin.php?page=taplang-bulk' ) ),
			esc_html__( 'View progress', 'taplang' )
		);
	}
}
