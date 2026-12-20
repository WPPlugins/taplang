<?php

namespace TapLang\InPlace\Bulk;

use TapLang\Core\TranslationQueue;
use TapLang\InPlace\BulkTranslator;
use TapLang\Translation\Bulk\BulkSourceInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Wszystkie obiekty typu tłumaczonego w miejscu (np. produkty) na stronie „Tłumaczenie
 * masowe”. Zadania to te same `inplace_post`, co z akcji masowej na liście — uzupełniają
 * tylko brakujące pola, więc obiekty w pełni przetłumaczone są pomijane zawsze.
 */
final class InPlacePostsSource implements BulkSourceInterface {

	private const CHUNK = 200;

	public function __construct(
		private readonly string $id,
		private readonly string $group,
		private readonly string $label,
		private readonly string $post_type,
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
		$all_ids = get_posts(
			[
				'post_type'              => $this->post_type,
				'post_status'            => 'any',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			]
		);

		$queued = 0;
		foreach ( array_chunk( array_map( 'intval', (array) $all_ids ), self::CHUNK ) as $ids ) {
			// Status liczony jest z meta — jedna paczka zapytań zamiast kilku na produkt.
			_prime_post_caches( $ids, false, true );

			foreach ( $ids as $id ) {
				foreach ( $langs as $lang ) {
					if ( BulkTranslator::needs_translation( 'post', $id, (string) $lang )
						&& $queue->enqueue_inplace( 'inplace_post', $id, (string) $lang, $batch_id ) ) {
						++$queued;
					}
				}
			}
		}

		return $queued;
	}
}
