<?php

namespace TapLang\Core;

use TapLang\Database\TaxonomyRelationsTable;

defined( 'ABSPATH' ) || exit;

class TaxonomyRelationManager {

	public function link_terms( int $term_id_1, string $lang_1, int $term_id_2, string $lang_2 ): bool {
		$existing = TaxonomyRelationsTable::find_by_term_and_lang( $term_id_1, $lang_1 );
		$group_id = $existing ? $existing['group_id'] : wp_generate_uuid4();

		if ( ! $existing ) {
			TaxonomyRelationsTable::insert( $term_id_1, $lang_1, $group_id );
			update_term_meta( $term_id_1, '_taplang_language_code', $lang_1 );
		}

		$result = TaxonomyRelationsTable::insert( $term_id_2, $lang_2, $group_id );
		update_term_meta( $term_id_2, '_taplang_language_code', $lang_2 );

		return false !== $result;
	}

	public function get_translation( int $term_id, string $target_lang ): ?int {
		$all = $this->get_all_translations( $term_id );
		return $all[ $target_lang ] ?? null;
	}

	public function translation_exists( int $term_id, string $target_lang ): bool {
		$translation_id = $this->get_translation( $term_id, $target_lang );
		if ( null === $translation_id ) {
			return false;
		}
		$term = get_term( $translation_id );
		return $term instanceof \WP_Term;
	}

	/** @return array<string,int> ['lang_code' => term_id] */
	public function get_all_translations( int $term_id ): array {
		$row = TaxonomyRelationsTable::find_by_term_and_lang(
			$term_id,
			(string) get_term_meta( $term_id, '_taplang_language_code', true )
		);

		if ( ! $row ) {
			$row = $this->find_row_by_term_id( $term_id );
		}

		if ( ! $row ) {
			return [];
		}

		$rows   = TaxonomyRelationsTable::find_by_group( $row['group_id'] );
		$result = [];
		foreach ( $rows as $r ) {
			// Relacje usuniętych termów (sprzed sprzątania na delete_term) nie są tłumaczeniami —
			// inaczej ekran termu linkował do nieistniejącego termu, a utworzenie nowego się mieszało.
			if ( (int) $r['term_id'] !== $term_id && ! get_term( (int) $r['term_id'] ) instanceof \WP_Term ) {
				continue;
			}
			$result[ $r['language_code'] ] = (int) $r['term_id'];
		}
		return $result;
	}

	/** @return array<string,mixed>|null */
	private function find_row_by_term_id( int $term_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT * FROM %i WHERE term_id = %d',
				TaxonomyRelationsTable::table_name(),
				$term_id
			),
			ARRAY_A
		);
		return $row ?: null;
	}

	public function unlink_term( int $term_id ): void {
		TaxonomyRelationsTable::delete_by_term( $term_id );
		delete_term_meta( $term_id, '_taplang_language_code' );
	}

	public function get_term_language( int $term_id ): ?string {
		$meta = get_term_meta( $term_id, '_taplang_language_code', true );
		return $meta ?: null;
	}
}
