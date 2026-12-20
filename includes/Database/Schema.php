<?php

namespace TapLang\Database;

class Schema {

	public static function create_tables(): void {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();

		$post_relations = "CREATE TABLE {$wpdb->prefix}taplang_post_relations (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			original_post_id BIGINT(20) UNSIGNED NOT NULL,
			post_id BIGINT(20) UNSIGNED NOT NULL,
			language_code VARCHAR(10) NOT NULL,
			group_id CHAR(36) NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY uq_post_lang (post_id, language_code),
			KEY idx_original (original_post_id),
			KEY idx_group (group_id),
			KEY idx_language (language_code)
		) $charset;";

		$term_relations = "CREATE TABLE {$wpdb->prefix}taplang_term_relations (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			term_id BIGINT(20) UNSIGNED NOT NULL,
			language_code VARCHAR(10) NOT NULL,
			group_id CHAR(36) NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY uq_term_lang (term_id, language_code),
			KEY idx_group (group_id),
			KEY idx_language (language_code)
		) $charset;";

		$translation_memory = "CREATE TABLE {$wpdb->prefix}taplang_translation_memory (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			source_hash CHAR(32) NOT NULL,
			source_lang VARCHAR(10) NOT NULL,
			target_lang VARCHAR(10) NOT NULL,
			translated LONGTEXT NOT NULL,
			provider VARCHAR(50) DEFAULT NULL,
			used_count INT UNSIGNED NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY uq_hash_langs (source_hash, source_lang, target_lang)
		) $charset;";

		$sync_state = "CREATE TABLE {$wpdb->prefix}taplang_sync_state (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			translation_post_id BIGINT(20) UNSIGNED NOT NULL,
			source_post_id BIGINT(20) UNSIGNED NOT NULL,
			field_key VARCHAR(191) NOT NULL,
			source_hash CHAR(32) NOT NULL,
			source_value LONGTEXT,
			synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY uq_translation_field (translation_post_id, field_key),
			KEY idx_source (source_post_id)
		) $charset;";

		$queue = "CREATE TABLE {$wpdb->prefix}taplang_queue (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			source_post_id BIGINT(20) UNSIGNED NOT NULL,
			object_type VARCHAR(20) NOT NULL DEFAULT 'post',
			object_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			target_lang VARCHAR(10) NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
			last_error TEXT,
			batch_id CHAR(36) NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			processed_at DATETIME DEFAULT NULL,
			PRIMARY KEY (id),
			KEY idx_status (status, id),
			KEY idx_batch (batch_id),
			KEY idx_object (object_type, object_id, target_lang)
		) $charset;";

		// Rejestr stringów wykrytych w motywie/wtyczkach (gettext) — źródło listy w adminie.
		$strings = "CREATE TABLE {$wpdb->prefix}taplang_strings (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			string_hash CHAR(32) NOT NULL,
			source_text LONGTEXT NOT NULL,
			context VARCHAR(191) NOT NULL DEFAULT '',
			string_group VARCHAR(191) NOT NULL DEFAULT '',
			source_type VARCHAR(20) NOT NULL DEFAULT 'scan',
			last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY uq_hash (string_hash),
			KEY idx_group (string_group)
		) $charset;";

		$string_translations = "CREATE TABLE {$wpdb->prefix}taplang_string_translations (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			string_hash CHAR(32) NOT NULL,
			language_code VARCHAR(10) NOT NULL,
			translated LONGTEXT NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'manual',
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY uq_hash_lang (string_hash, language_code),
			KEY idx_lang (language_code)
		) $charset;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $post_relations );
		dbDelta( $term_relations );
		dbDelta( $translation_memory );
		dbDelta( $sync_state );
		dbDelta( $queue );
		dbDelta( $strings );
		dbDelta( $string_translations );
	}

	public static function drop_tables(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}taplang_string_translations" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}taplang_strings" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}taplang_queue" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}taplang_sync_state" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}taplang_translation_memory" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}taplang_term_relations" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}taplang_post_relations" );
		// phpcs:enable
	}
}
