<?php

namespace TapLang\Core;

use TapLang\Database\TranslationStatusQuery;
use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Dane przeglądu statusu tłumaczeń (strona „Przegląd” i widżet w Kokpicie).
 * Zakres — włączone typy treści i aktywne języki — jest czytany z ustawień przy
 * każdym żądaniu, więc widok od razu podąża za zmianami w Ustawieniach.
 */
class TranslationStatusService {

	/** @var array<string,mixed>|null wynik TranslationStatusMatrix::build() na czas żądania */
	private ?array $status = null;

	public function __construct( private readonly LanguageManager $language_manager ) {}

	/** @return array<string,Language> aktywne języki poza domyślnym */
	public function get_target_languages(): array {
		$default = (string) get_option( 'taplang_default_language', '' );

		return array_diff_key( $this->language_manager->get_languages(), [ $default => true ] );
	}

	/** Kreator nieukończony i brak języka docelowego — puste stany prowadzą wtedy do kreatora. */
	public function needs_setup(): bool {
		return $this->language_manager->needs_setup();
	}

	/** @return array<string,\WP_Post_Type> */
	public function get_post_types(): array {
		return array_filter(
			LanguageHelper::get_enabled_post_types(),
			static fn( $post_type ): bool => $post_type instanceof \WP_Post_Type
		);
	}

	/** @return array<string,mixed> patrz TranslationStatusMatrix::build() */
	public function get_status(): array {
		if ( null !== $this->status ) {
			return $this->status;
		}

		$target_langs = array_map( 'strval', array_keys( $this->get_target_languages() ) );
		$post_types   = $this->get_post_types();

		/**
		 * Statusy oryginałów objętych przeglądem. Szkice i oczekujące to praca
		 * w toku — ich brakujące tłumaczenia nie są jeszcze zaległością.
		 *
		 * @param string[] $statuses
		 */
		$statuses = (array) apply_filters( 'taplang_overview_source_statuses', [ 'publish', 'future', 'private' ] );
		$statuses = array_values( array_intersect( array_map( 'strval', $statuses ), get_post_stati() ) );

		// Typy bez publicznego widoku (np. formularze CF7) — ich klony zostają szkicami
		// i nikt ich nie publikuje, więc „do opublikowania” nie miałoby tam sensu.
		$non_viewable = array_keys(
			array_filter( $post_types, static fn( \WP_Post_Type $post_type ): bool => ! is_post_type_viewable( $post_type ) )
		);

		$rows = TranslationStatusQuery::fetch_rows(
			array_keys( $post_types ),
			$statuses,
			$target_langs,
			(string) get_option( 'taplang_default_language', '' )
		);

		$rows = TranslationStatusMatrix::fill_missing_gmt( $rows, 'get_gmt_from_date' );

		$this->status = TranslationStatusMatrix::build( $rows, $target_langs, $non_viewable );

		return $this->status;
	}

	/**
	 * Uzupełnia komórki z TranslationStatusMatrix::items() o dane do wyświetlenia.
	 * Liczba zmienionych pól jest liczona na żywo tylko dla tych (wyświetlanych)
	 * wierszy — pełny odczyt pól źródła (m.in. ACF) jest drogi.
	 *
	 * @param array<int,array<string,mixed>> $items
	 * @return array<int,array<string,mixed>>
	 */
	public function decorate( array $items ): array {
		if ( empty( $items ) ) {
			return [];
		}

		$ids = [];
		foreach ( $items as $item ) {
			$ids[] = (int) $item['source_id'];
			if ( $item['translation_id'] ) {
				$ids[] = (int) $item['translation_id'];
			}
		}
		_prime_post_caches( array_unique( $ids ), false, true );

		$outdated_ids = array_map(
			static fn( array $item ): int => (int) $item['translation_id'],
			array_filter( $items, static fn( array $item ): bool => TranslationStatusMatrix::OUTDATED === $item['state'] )
		);
		$changed_counts = $this->count_changed_fields( $outdated_ids );

		$languages  = $this->language_manager->get_languages();
		$post_types = $this->get_post_types();

		foreach ( $items as &$item ) {
			$source      = get_post( (int) $item['source_id'] );
			$status_obj  = '' !== $item['translation_status'] ? get_post_status_object( $item['translation_status'] ) : null;
			$language    = $languages[ $item['lang'] ] ?? null;
			$type_object = $post_types[ $item['type'] ] ?? null;

			$item['title']                = $source ? _draft_or_post_title( $source ) : '';
			$item['type_label']           = $type_object ? (string) $type_object->labels->singular_name : (string) $item['type'];
			$item['source_edit_url']      = LanguageHelper::get_edit_url( (int) $item['source_id'] );
			$item['translation_edit_url'] = $item['translation_id'] ? LanguageHelper::get_edit_url( (int) $item['translation_id'] ) : '';
			$item['language_name']        = $language ? $language->native_name : strtoupper( (string) $item['lang'] );
			$item['flag_img']             = Language::get_flag_img( (string) $item['lang'] );
			$item['flag_url']             = Language::get_flag_url( (string) $item['lang'] );
			$item['status_label']         = $status_obj ? (string) $status_obj->label : '';
			$item['changed_count']        = $changed_counts[ (int) $item['translation_id'] ] ?? null;
		}
		unset( $item );

		return $items;
	}

	/**
	 * Pola źródła są zbierane raz na źródło i porównywane ze wszystkimi jego
	 * tłumaczeniami. Źródło bierzemy z meta tłumaczenia (jak SyncTracker), a nie
	 * z grupy relacji — po klonowaniu przez REST z tłumaczenia mogą się różnić.
	 *
	 * Meta `needs_update` nigdy nie wraca sama do `translated` (np. gdy oryginał
	 * przywrócono do poprzedniej treści) — jeśli porównanie nie znajduje żadnej
	 * różnicy, poprawiamy ją tutaj, dokładnie tak, jak zapisałby ją PostTranslator.
	 *
	 * @param int[] $translation_ids
	 * @return array<int,int|null> translation_id => liczba zmienionych pól (null = nie da się ustalić)
	 */
	private function count_changed_fields( array $translation_ids ): array {
		$tracker   = new SyncTracker();
		$by_source = [];
		foreach ( $translation_ids as $translation_id ) {
			$source_id                 = (int) get_post_meta( $translation_id, '_taplang_source_post_id', true );
			$by_source[ $source_id ][] = $translation_id;
		}

		$counts = [];
		foreach ( $by_source as $source_id => $ids ) {
			$source_leaves = $source_id ? $tracker->collect_source_leaves( $source_id ) : [];

			foreach ( $ids as $translation_id ) {
				if ( empty( $source_leaves ) ) {
					$counts[ $translation_id ] = null;
					continue;
				}

				$count = count( $tracker->get_changed_fields( $translation_id, $source_leaves ) );
				if ( 0 === $count ) {
					update_post_meta( $translation_id, '_taplang_translation_status', 'translated' );
				}
				$counts[ $translation_id ] = $count;
			}
		}

		return $counts;
	}
}
