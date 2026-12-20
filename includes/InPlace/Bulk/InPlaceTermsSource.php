<?php

namespace TapLang\InPlace\Bulk;

use TapLang\Core\TranslationQueue;
use TapLang\InPlace\BulkTranslator;
use TapLang\Translation\Bulk\BulkSourceInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Termy taksonomii tłumaczonych w miejscu (kategorie produktów, wartości atrybutów…)
 * na stronie „Tłumaczenie masowe”. Kilka taksonomii może dzielić jeden checkbox —
 * np. wszystkie atrybuty `pa_*`.
 */
final class InPlaceTermsSource implements BulkSourceInterface {

	/** @param string[] $taxonomies */
	public function __construct(
		private readonly string $id,
		private readonly string $group,
		private readonly string $label,
		private readonly array $taxonomies,
	) {}

	public function get_id(): string {
		return $this->id;
	}

	public function get_group(): string {
		return $this->group;
	}

	public function get_label(): string {
		return $this->label;
	}

	public function enqueue( TranslationQueue $queue, array $langs, string $batch_id, bool $only_missing ): int {
		$taxonomies = array_values( array_filter( $this->taxonomies, 'taxonomy_exists' ) );
		if ( empty( $taxonomies ) ) {
			return 0;
		}

		$term_ids = get_terms(
			[
				'taxonomy'   => $taxonomies,
				'hide_empty' => false,
				'fields'     => 'ids',
			]
		);
		if ( ! is_array( $term_ids ) ) {
			return 0;
		}

		$term_ids = array_map( 'intval', $term_ids );
		update_termmeta_cache( $term_ids );

		$queued = 0;
		foreach ( $term_ids as $term_id ) {
			foreach ( $langs as $lang ) {
				if ( BulkTranslator::needs_translation( 'term', $term_id, (string) $lang )
					&& $queue->enqueue_inplace( 'inplace_term', $term_id, (string) $lang, $batch_id ) ) {
					++$queued;
				}
			}
		}

		return $queued;
	}
}
