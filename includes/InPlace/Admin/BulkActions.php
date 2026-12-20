<?php

namespace TapLang\InPlace\Admin;

use TapLang\Core\Language;
use TapLang\Core\LanguageManager;
use TapLang\Core\TranslationQueue;
use TapLang\InPlace\BulkTranslator;

defined( 'ABSPATH' ) || exit;

/**
 * Akcje masowe „TapLang: przetłumacz na …” na listach obiektów i termów tłumaczonych
 * w miejscu (produkty, kategorie, tagi, wartości atrybutów).
 *
 * Zaznaczone pozycje trafiają do kolejki tłumaczeń; każde zadanie uzupełnia brakujące
 * pola (BulkTranslator). Pozycje w pełni przetłumaczone są pomijane od razu.
 */
final class BulkActions {

	private const PREFIX = 'taplang_inplace_to_';

	private const ALL = 'taplang_inplace_to_all';

	public function __construct( private readonly LanguageManager $languages ) {}

	/**
	 * bulk_actions-edit-{typ|taksonomia}
	 *
	 * @param array<string,string> $actions
	 * @return array<string,string>
	 */
	public function add_actions( $actions ) {
		if ( ! is_array( $actions ) ) {
			return $actions;
		}

		$languages = $this->secondary_languages();
		foreach ( $languages as $code => $language ) {
			$actions[ self::PREFIX . $code ] = sprintf(
				/* translators: %s: language name */
				__( 'TapLang: translate missing texts to %s', 'taplang' ),
				$language->native_name
			);
		}

		if ( count( $languages ) > 1 ) {
			$actions[ self::ALL ] = __( 'TapLang: translate missing texts to all languages', 'taplang' );
		}

		return $actions;
	}

	/** handle_bulk_actions-edit-{typ} */
	public function handle_posts( $redirect, $action, $ids ) {
		return $this->handle( (string) $redirect, (string) $action, (array) $ids, 'post' );
	}

	/** handle_bulk_actions-edit-{taksonomia} */
	public function handle_terms( $redirect, $action, $ids ) {
		return $this->handle( (string) $redirect, (string) $action, (array) $ids, 'term' );
	}

	/** admin_notices */
	public function notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko komunikat po przekierowaniu
		if ( ! isset( $_GET['taplang_inplace_queued'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$queued = absint( $_GET['taplang_inplace_queued'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$skipped = absint( $_GET['taplang_inplace_skipped'] ?? 0 );

		$text = sprintf(
			/* translators: %d: number of queued translation jobs */
			_n( 'Added %d translation to the queue.', 'Added %d translations to the queue.', $queued, 'taplang' ),
			$queued
		);
		if ( $skipped > 0 ) {
			$text .= ' ' . sprintf(
				/* translators: %d: number of skipped items */
				_n( 'Skipped %d already translated.', 'Skipped %d already translated.', $skipped, 'taplang' ),
				$skipped
			);
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html( $text ),
			esc_url( admin_url( 'admin.php?page=taplang-bulk' ) ),
			esc_html__( 'View progress', 'taplang' )
		);
	}

	/** @param array<int|string> $ids */
	private function handle( string $redirect, string $action, array $ids, string $object_type ): string {
		if ( self::ALL === $action ) {
			$langs = array_keys( $this->secondary_languages() );
		} elseif ( str_starts_with( $action, self::PREFIX ) ) {
			$lang  = substr( $action, strlen( self::PREFIX ) );
			$langs = isset( $this->secondary_languages()[ $lang ] ) ? [ $lang ] : [];
		} else {
			return $redirect;
		}

		$queue    = new TranslationQueue();
		$batch_id = wp_generate_uuid4();
		$queued   = 0;
		$skipped  = 0;

		foreach ( array_map( 'intval', $ids ) as $id ) {
			if ( $id <= 0 || ! $this->can_edit( $object_type, $id ) ) {
				continue;
			}

			foreach ( $langs as $lang ) {
				if ( ! BulkTranslator::needs_translation( $object_type, $id, (string) $lang ) ) {
					++$skipped;
					continue;
				}

				if ( $queue->enqueue_inplace( 'inplace_' . $object_type, $id, (string) $lang, $batch_id ) ) {
					++$queued;
				}
			}
		}

		// Ekran termów (edit-tags.php) podaje filtrowi false zamiast adresu — bez tego „?…”
		// wracałoby na listę tagów wpisów zamiast na listę, z której przyszła akcja.
		if ( '' === $redirect ) {
			$redirect = (string) ( wp_get_referer() ?: admin_url( 'edit-tags.php' ) );
		}

		return add_query_arg(
			[
				'taplang_inplace_queued'  => $queued,
				'taplang_inplace_skipped' => $skipped,
			],
			remove_query_arg( [ 'taplang_inplace_queued', 'taplang_inplace_skipped' ], $redirect )
		);
	}

	private function can_edit( string $object_type, int $id ): bool {
		return 'term' === $object_type ? current_user_can( 'edit_term', $id ) : current_user_can( 'edit_post', $id );
	}

	/** @return array<string,Language> */
	private function secondary_languages(): array {
		$default = $this->languages->get_default_language();

		return array_filter(
			$this->languages->get_languages(),
			static fn( Language $language ): bool => ! $default || $language->code !== $default->code
		);
	}
}
