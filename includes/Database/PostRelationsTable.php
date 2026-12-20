<?php

namespace TapLang\Database;

defined( 'ABSPATH' ) || exit;

class PostRelationsTable {

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'taplang_post_relations';
	}

	/** @return array<string,mixed>|null */
	public static function find_by_post_and_lang( int $post_id, string $lang ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT * FROM %i WHERE post_id = %d AND language_code = %s',
				self::table_name(),
				$post_id,
				$lang
			),
			ARRAY_A
		);
		return $row ?: null;
	}

	/** @return array<array<string,mixed>> */
	public static function find_by_group( string $group_id ): array {
		global $wpdb;
		$cache_key = 'post_rel_group_' . $group_id;
		$cached    = wp_cache_get( $cache_key, 'taplang' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prepare(
				'SELECT * FROM %i WHERE group_id = %s',
				self::table_name(),
				$group_id
			),
			ARRAY_A
		) ?: [];

		wp_cache_set( $cache_key, $rows, 'taplang' );

		return $rows;
	}

	/** @return array<array<string,mixed>> */
	public static function find_by_post( int $post_id ): array {
		global $wpdb;
		$row = self::find_by_post_id( $post_id );
		if ( ! $row ) {
			return [];
		}
		return self::find_by_group( $row['group_id'] );
	}

	/** @return array<string,mixed>|null */
	public static function find_by_post_id( int $post_id ): ?array {
		global $wpdb;
		$cache_key = 'post_rel_post_' . $post_id;
		$cached    = wp_cache_get( $cache_key, 'taplang' );
		if ( false !== $cached ) {
			return $cached ?: null;
		}

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prepare(
				'SELECT * FROM %i WHERE post_id = %d',
				self::table_name(),
				$post_id
			),
			ARRAY_A
		);

		wp_cache_set( $cache_key, $row ?: null, 'taplang' );

		return $row ?: null;
	}

	public static function insert( int $original_post_id, int $post_id, string $lang, string $group_id ): int|false {
		global $wpdb;
		$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table_name(),
			[
				'original_post_id' => $original_post_id,
				'post_id'          => $post_id,
				'language_code'    => $lang,
				'group_id'         => $group_id,
			],
			[ '%d', '%d', '%s', '%s' ]
		);
		self::flush_cache( $post_id, $group_id );
		return $result ? $wpdb->insert_id : false;
	}

	public static function delete_by_post( int $post_id ): void {
		global $wpdb;
		$row = self::find_by_post_id( $post_id );
		$wpdb->delete( self::table_name(), [ 'post_id' => $post_id ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		self::flush_cache( $post_id, $row['group_id'] ?? '' );
	}

	private static function flush_cache( int $post_id, string $group_id ): void {
		wp_cache_delete( 'post_rel_post_' . $post_id, 'taplang' );
		if ( '' !== $group_id ) {
			wp_cache_delete( 'post_rel_group_' . $group_id, 'taplang' );
		}
	}

}
