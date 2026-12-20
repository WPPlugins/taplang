<?php

namespace TapLang\Database;

defined( 'ABSPATH' ) || exit;

class TaxonomyRelationsTable {

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'taplang_term_relations';
	}

	/** @return array<string,mixed>|null */
	public static function find_by_term_and_lang( int $term_id, string $lang ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT * FROM %i WHERE term_id = %d AND language_code = %s',
				self::table_name(),
				$term_id,
				$lang
			),
			ARRAY_A
		);
		return $row ?: null;
	}

	/** @return array<array<string,mixed>> */
	public static function find_by_group( string $group_id ): array {
		global $wpdb;
		$cache_key = 'term_rel_group_' . $group_id;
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

	public static function insert( int $term_id, string $lang, string $group_id ): int|false {
		global $wpdb;
		$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table_name(),
			[
				'term_id'       => $term_id,
				'language_code' => $lang,
				'group_id'      => $group_id,
			],
			[ '%d', '%s', '%s' ]
		);
		wp_cache_delete( 'term_rel_group_' . $group_id, 'taplang' );
		return $result ? $wpdb->insert_id : false;
	}

	public static function delete_by_term( int $term_id ): void {
		global $wpdb;
		$groups = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( 'SELECT group_id FROM %i WHERE term_id = %d', self::table_name(), $term_id )
		);
		foreach ( (array) $groups as $group_id ) {
			wp_cache_delete( 'term_rel_group_' . $group_id, 'taplang' );
		}

		$wpdb->delete( self::table_name(), [ 'term_id' => $term_id ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
