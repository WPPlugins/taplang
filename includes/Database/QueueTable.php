<?php

namespace TapLang\Database;

defined( 'ABSPATH' ) || exit;

class QueueTable {

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'taplang_queue';
	}

	public static function insert(
		int $source_post_id,
		string $target_lang,
		string $batch_id,
		string $object_type = 'post',
		int $object_id = 0
	): int|false {
		global $wpdb;
		if ( 0 === $object_id ) {
			$object_id = $source_post_id;
		}

		$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table_name(),
			[
				'source_post_id' => $source_post_id,
				'object_type'    => $object_type,
				'object_id'      => $object_id,
				'target_lang'    => $target_lang,
				'status'         => 'pending',
				'batch_id'       => $batch_id,
			],
			[ '%d', '%s', '%d', '%s', '%s', '%s' ]
		);
		return $result ? $wpdb->insert_id : false;
	}

	public static function has_pending(
		int $source_post_id,
		string $target_lang,
		string $object_type = 'post',
		int $object_id = 0
	): bool {
		global $wpdb;
		if ( 0 === $object_id ) {
			$object_id = $source_post_id;
		}

		$row = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT id FROM %i WHERE object_type = %s AND object_id = %d AND target_lang = %s AND status IN ('pending','running')",
				self::table_name(),
				$object_type,
				$object_id,
				$target_lang
			)
		);
		return null !== $row;
	}

	/** @return array<array<string,mixed>> */
	public static function find_pending( int $limit ): array {
		global $wpdb;
		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status = 'pending' ORDER BY id ASC LIMIT %d",
				self::table_name(),
				$limit
			),
			ARRAY_A
		) ?: [];
	}

	/** @return array<array<string,mixed>> */
	public static function find_by_batch( string $batch_id ): array {
		global $wpdb;
		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT * FROM %i WHERE batch_id = %s ORDER BY id ASC',
				self::table_name(),
				$batch_id
			),
			ARRAY_A
		) ?: [];
	}

	/** @return array<string,int> counts by status */
	public static function count_by_status(): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( 'SELECT status, COUNT(*) AS cnt FROM %i GROUP BY status', self::table_name() ),
			ARRAY_A
		) ?: [];

		$counts = [];
		foreach ( $rows as $row ) {
			$counts[ $row['status'] ] = (int) $row['cnt'];
		}
		return $counts;
	}

	public static function mark_status( int $id, string $status, string $error = '' ): void {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'UPDATE %i SET status = %s, attempts = attempts + 1, last_error = %s, processed_at = NOW() WHERE id = %d',
				self::table_name(),
				$status,
				$error,
				$id
			)
		);
	}

	public static function clear_finished(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status IN ('done','failed','skipped')", self::table_name() ) );
	}

	public static function requeue_failed(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'pending' WHERE status = 'failed'", self::table_name() ) );
	}
}
