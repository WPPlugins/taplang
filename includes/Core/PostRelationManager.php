<?php

namespace TapLang\Core;

use TapLang\Database\PostRelationsTable;

defined( 'ABSPATH' ) || exit;

class PostRelationManager {

	private const CACHE_GROUP = 'taplang_relations';

	public function link_posts( int $original_post_id, string $lang_1, int $new_post_id, string $lang_2 ): bool {
		$existing = PostRelationsTable::find_by_post_id( $original_post_id );
		$group_id = $existing ? $existing['group_id'] : wp_generate_uuid4();

		if ( ! $existing ) {
			PostRelationsTable::insert( $original_post_id, $original_post_id, $lang_1, $group_id );
			update_post_meta( $original_post_id, '_taplang_language_code', $lang_1 );
		} else {
			// Usuń przestarzały wiersz dla tego języka (np. wcześniej usunięte tłumaczenie)
			$all = $this->get_all_translations( $original_post_id );
			if ( isset( $all[ $lang_2 ] ) && $all[ $lang_2 ] !== $new_post_id ) {
				PostRelationsTable::delete_by_post( $all[ $lang_2 ] );
				$this->clear_cache( $all[ $lang_2 ] );
			}
		}

		// Tłumaczenie bywa jeszcze w innej grupie (np. osierocone po usunięciu oryginału).
		// Unikalny klucz (post, język) zablokowałby wtedy wstawienie i powiązanie po cichu
		// by się nie udało — przenosimy je do grupy oryginału.
		$current = PostRelationsTable::find_by_post_id( $new_post_id );
		if ( $current && $current['group_id'] !== $group_id ) {
			PostRelationsTable::delete_by_post( $new_post_id );
			$this->clear_cache( $new_post_id );
		}

		$result = PostRelationsTable::insert( $original_post_id, $new_post_id, $lang_2, $group_id );
		update_post_meta( $new_post_id, '_taplang_language_code', $lang_2 );

		$this->clear_cache( $original_post_id );
		$this->clear_cache( $new_post_id );

		return false !== $result;
	}

	public function get_translation( int $post_id, string $target_lang ): ?int {
		$all = $this->get_all_translations( $post_id );
		return $all[ $target_lang ] ?? null;
	}

	/** @return array<string,int> ['lang_code' => post_id] */
	public function get_all_translations( int $post_id ): array {
		$cache_key = 'translations_' . $post_id;
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( false !== $cached ) {
			return (array) $cached;
		}

		$rows   = PostRelationsTable::find_by_post( $post_id );
		$result = [];

		foreach ( $rows as $row ) {
			$result[ $row['language_code'] ] = (int) $row['post_id'];
		}

		wp_cache_set( $cache_key, $result, self::CACHE_GROUP, 5 * MINUTE_IN_SECONDS );
		return $result;
	}

	public function get_original_post( int $post_id ): ?int {
		$row = PostRelationsTable::find_by_post_id( $post_id );
		return $row ? (int) $row['original_post_id'] : null;
	}

	public function translation_exists( int $post_id, string $target_lang ): bool {
		$translation_id = $this->get_translation( $post_id, $target_lang );
		if ( null === $translation_id ) {
			return false;
		}
		$post = get_post( $translation_id );
		return null !== $post && 'trash' !== $post->post_status;
	}

	public function get_post_language( int $post_id ): ?string {
		$meta = get_post_meta( $post_id, '_taplang_language_code', true );
		if ( $meta ) {
			return $meta;
		}

		// Meta może się rozjechać (np. błędny zapis metaboksa) — tabela relacji
		// jest ustawiana raz przy tworzeniu tłumaczenia i nie jest tym podatna.
		$row = PostRelationsTable::find_by_post_id( $post_id );
		return $row['language_code'] ?? null;
	}

	public function unlink_post( int $post_id ): void {
		PostRelationsTable::delete_by_post( $post_id );
		delete_post_meta( $post_id, '_taplang_language_code' );
		delete_post_meta( $post_id, '_taplang_translation_status' );
		delete_post_meta( $post_id, '_taplang_source_post_id' );
		$this->clear_cache( $post_id );
	}

	private function clear_cache( int $post_id ): void {
		wp_cache_delete( 'translations_' . $post_id, self::CACHE_GROUP );
	}
}
