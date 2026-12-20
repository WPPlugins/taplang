<?php

namespace TapLang\Database;

defined( 'ABSPATH' ) || exit;

class SyncStateTable {

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'taplang_sync_state';
	}

	/** @return array<array<string,mixed>> */
	public static function find_by_translation( int $translation_post_id ): array {
		global $wpdb;
		$cache_key = 'sync_state_' . $translation_post_id;
		$cached    = wp_cache_get( $cache_key, 'taplang' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prepare(
				'SELECT * FROM %i WHERE translation_post_id = %d',
				self::table_name(),
				$translation_post_id
			),
			ARRAY_A
		) ?: [];

		wp_cache_set( $cache_key, $rows, 'taplang' );

		return $rows;
	}

	public static function upsert( int $translation_post_id, int $source_post_id, string $field_key, string $hash, string $value ): void {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'INSERT INTO %i (translation_post_id, source_post_id, field_key, source_hash, source_value, synced_at)
				VALUES (%d, %d, %s, %s, %s, NOW())
				ON DUPLICATE KEY UPDATE source_post_id = VALUES(source_post_id), source_hash = VALUES(source_hash), source_value = VALUES(source_value), synced_at = NOW()',
				self::table_name(),
				$translation_post_id,
				$source_post_id,
				$field_key,
				$hash,
				$value
			)
		);
		wp_cache_delete( 'sync_state_' . $translation_post_id, 'taplang' );
	}

	public static function delete_by_translation( int $translation_post_id ): void {
		global $wpdb;
		$wpdb->delete( self::table_name(), [ 'translation_post_id' => $translation_post_id ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		wp_cache_delete( 'sync_state_' . $translation_post_id, 'taplang' );
	}

	public static function delete_field( int $translation_post_id, string $field_key ): void {
		global $wpdb;
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table_name(),
			[
				'translation_post_id' => $translation_post_id,
				'field_key'           => $field_key,
			],
			[ '%d', '%s' ]
		);
		wp_cache_delete( 'sync_state_' . $translation_post_id, 'taplang' );
	}
}
