<?php

namespace TapLang\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Rejestr stringów z motywu/wtyczek + ich tłumaczenia.
 *
 * String jest identyfikowany hashem liczonym w PHP (bez zapytania SQL) z tekstu
 * źródłowego i kontekstu gettext — dzięki temu filtr `gettext` na froncie robi
 * wyłącznie odczyt z tablicy w pamięci.
 */
class StringsTable {

	public static function strings_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'taplang_strings';
	}

	public static function translations_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'taplang_string_translations';
	}

	/** Separator nie występujący w normalnym tekście — rozdziela tekst od kontekstu. */
	public static function hash( string $text, string $context = '' ): string {
		return md5( $text . "\x04" . $context );
	}

	/**
	 * Zapisuje wiele stringów naraz (jeden INSERT). Istniejące wiersze tylko odświeżają
	 * `last_seen` — nie nadpisujemy `source_type`, żeby string znaleziony skanem nie tracił
	 * tej informacji po pierwszej wizycie na froncie.
	 *
	 * @param array<array{text:string,context:string,group:string,type:string}> $strings
	 * @return int liczba wstawionych/dotkniętych wierszy
	 */
	public static function insert_many( array $strings ): int {
		global $wpdb;

		if ( empty( $strings ) ) {
			return 0;
		}

		$rows         = [];
		$placeholders = [];

		foreach ( $strings as $string ) {
			$text = (string) ( $string['text'] ?? '' );
			if ( '' === trim( $text ) ) {
				continue;
			}

			$context = (string) ( $string['context'] ?? '' );

			$placeholders[] = '(%s, %s, %s, %s, %s, NOW())';
			array_push(
				$rows,
				self::hash( $text, $context ),
				$text,
				$context,
				(string) ( $string['group'] ?? '' ),
				(string) ( $string['type'] ?? 'scan' )
			);
		}

		if ( empty( $placeholders ) ) {
			return 0;
		}

		$sql = 'INSERT INTO %i (string_hash, source_text, context, string_group, source_type, last_seen) VALUES '
			. implode( ', ', $placeholders )
			. ' ON DUPLICATE KEY UPDATE last_seen = NOW()';

		array_unshift( $rows, self::strings_table() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- $sql to wyłącznie literały/placeholdery %i/%s, przekazywane do $wpdb->prepare() w tej samej instrukcji
		return (int) $wpdb->query( $wpdb->prepare( $sql, $rows ) );
	}

	/**
	 * @param 'manual'|'auto' $status
	 */
	public static function upsert_translation( string $hash, string $language_code, string $translated, string $status = 'manual' ): void {
		global $wpdb;

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'INSERT INTO %i (string_hash, language_code, translated, status, updated_at)
				VALUES (%s, %s, %s, %s, NOW())
				ON DUPLICATE KEY UPDATE translated = VALUES(translated), status = VALUES(status), updated_at = NOW()',
				self::translations_table(),
				$hash,
				$language_code,
				$translated,
				$status
			)
		);

		self::flush_cache( $language_code );
	}

	public static function delete_translation( string $hash, string $language_code ): void {
		global $wpdb;
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::translations_table(),
			[
				'string_hash'   => $hash,
				'language_code' => $language_code,
			],
			[ '%s', '%s' ]
		);
		self::flush_cache( $language_code );
	}

	/**
	 * Mapa hash => tłumaczenie dla jednego języka. Jedno zapytanie na żądanie,
	 * wynik trzymany w object cache — to jest ścieżka gorąca filtra `gettext`.
	 *
	 * @return array<string,string>
	 */
	public static function map_for_language( string $language_code ): array {
		$cache_key = 'strings_' . $language_code;
		$cached    = wp_cache_get( $cache_key, 'taplang' );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prepare(
				"SELECT string_hash, translated FROM %i WHERE language_code = %s AND translated <> ''",
				self::translations_table(),
				$language_code
			),
			ARRAY_A
		) ?: [];

		$map = [];
		foreach ( $rows as $row ) {
			$map[ $row['string_hash'] ] = (string) $row['translated'];
		}

		wp_cache_set( $cache_key, $map, 'taplang' );

		return $map;
	}

	public static function flush_cache( string $language_code ): void {
		wp_cache_delete( 'strings_' . $language_code, 'taplang' );
		wp_cache_delete( 'string_counts_' . $language_code, 'taplang' );
	}

	/**
	 * `wp_cache_flush_group()` nie jest wspierane przez wszystkie backendy object cache,
	 * więc czyścimy jawnie klucz każdego aktywnego języka.
	 */
	public static function flush_all_cache(): void {
		$codes = (array) json_decode( (string) get_option( 'taplang_active_languages', '[]' ), true );
		foreach ( $codes as $code ) {
			self::flush_cache( (string) $code );
		}
		wp_cache_delete( 'string_groups', 'taplang' );
	}

	/**
	 * Lista stringów do panelu admina wraz z tłumaczeniem w wybranym języku.
	 *
	 * @param array{group?:string,search?:string,only_untranslated?:bool,per_page?:int,page?:int} $args
	 * @return array{items:array<array<string,mixed>>,total:int}
	 */
	public static function search( string $language_code, array $args = [] ): array {
		global $wpdb;

		$per_page = max( 1, (int) ( $args['per_page'] ?? 50 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );

		// Każdy filtr jest w zapytaniu na stałe, a pusty parametr go wyłącza (`%s = ''`) —
		// SQL zostaje literałem, a wszystkie wartości idą przez prepare().
		$group             = empty( $args['group'] ) ? '' : (string) $args['group'];
		$search            = empty( $args['search'] ) ? '' : (string) $args['search'];
		$like              = '%' . $wpdb->esc_like( $search ) . '%';
		$only_untranslated = empty( $args['only_untranslated'] ) ? 0 : 1;

		$total = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i s LEFT JOIN %i t ON t.string_hash = s.string_hash AND t.language_code = %s'
				. " WHERE ( %s = '' OR s.string_group = %s )"
				. " AND ( %s = '' OR s.source_text LIKE %s OR t.translated LIKE %s )"
				. " AND ( %d = 0 OR t.translated IS NULL OR t.translated = '' )",
				self::strings_table(),
				self::translations_table(),
				$language_code,
				$group,
				$group,
				$search,
				$like,
				$like,
				$only_untranslated
			)
		);

		$items = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT s.string_hash, s.source_text, s.context, s.string_group, s.source_type, t.translated, t.status'
				. ' FROM %i s LEFT JOIN %i t ON t.string_hash = s.string_hash AND t.language_code = %s'
				. " WHERE ( %s = '' OR s.string_group = %s )"
				. " AND ( %s = '' OR s.source_text LIKE %s OR t.translated LIKE %s )"
				. " AND ( %d = 0 OR t.translated IS NULL OR t.translated = '' )"
				. ' ORDER BY s.string_group ASC, s.id ASC LIMIT %d OFFSET %d',
				self::strings_table(),
				self::translations_table(),
				$language_code,
				$group,
				$group,
				$search,
				$like,
				$like,
				$only_untranslated,
				$per_page,
				( $page - 1 ) * $per_page
			),
			ARRAY_A
		) ?: [];

		return [
			'items' => $items,
			'total' => $total,
		];
	}

	/**
	 * ID stringów bez tłumaczenia w danym języku — do tłumaczenia masowego.
	 *
	 * @return int[]
	 */
	public static function untranslated_ids( string $language_code, string $group = '' ): array {
		global $wpdb;

		// Pusta grupa wyłącza filtr (`%s = ''`) — jedno stałe zapytanie zamiast sklejanego SQL.
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT s.id FROM %i s LEFT JOIN %i t ON t.string_hash = s.string_hash AND t.language_code = %s'
				. " WHERE ( t.translated IS NULL OR t.translated = '' ) AND ( %s = '' OR s.string_group = %s )"
				. ' ORDER BY s.id ASC',
				self::strings_table(),
				self::translations_table(),
				$language_code,
				$group,
				$group
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/** Hash stringu o danym ID albo null, gdy już go nie ma w rejestrze. */
	public static function hash_for_id( int $id ): ?string {
		global $wpdb;
		$hash = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( 'SELECT string_hash FROM %i WHERE id = %d', self::strings_table(), $id )
		);

		return is_string( $hash ) && '' !== $hash ? $hash : null;
	}

	/** @return array<string,mixed>|null */
	public static function get_string( string $hash ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( 'SELECT * FROM %i WHERE string_hash = %s', self::strings_table(), $hash ),
			ARRAY_A
		);
		return $row ?: null;
	}

	/** @return string[] */
	public static function get_groups(): array {
		global $wpdb;
		$cached = wp_cache_get( 'string_groups', 'taplang' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$groups = array_map(
			'strval',
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			(array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT string_group FROM %i ORDER BY string_group ASC', self::strings_table() ) )
		);

		wp_cache_set( 'string_groups', $groups, 'taplang' );

		return $groups;
	}

	/** @return array{total:int,translated:int} */
	public static function counts( string $language_code ): array {
		global $wpdb;
		$cache_key = 'string_counts_' . $language_code;
		$cached    = wp_cache_get( $cache_key, 'taplang' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$total      = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::strings_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$translated = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE language_code = %s AND translated <> ''",
				self::translations_table(),
				$language_code
			)
		);

		$counts = [
			'total'      => $total,
			'translated' => $translated,
		];

		wp_cache_set( $cache_key, $counts, 'taplang' );

		return $counts;
	}

	/**
	 * Usuwa stringi niewidziane od `$days` dni RAZEM z ich tłumaczeniami.
	 * Chroni wpisy zarejestrowane ręcznie (`registered`) — te nie muszą pojawiać się
	 * przy każdym skanie, a ich utrata oznaczałaby utratę pracy tłumacza.
	 */
	public static function delete_stale( int $days = 90 ): int {
		global $wpdb;

		$hashes = (array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- wynik służy wyłącznie do natychmiastowego skasowania poniżej, cache'owanie nie ma tu sensu
			$wpdb->prepare(
				"SELECT string_hash FROM %i WHERE source_type <> 'registered' AND last_seen < DATE_SUB(NOW(), INTERVAL %d DAY)",
				self::strings_table(),
				$days
			)
		);

		if ( empty( $hashes ) ) {
			return 0;
		}

		// $in to wyłącznie tokeny placeholderów %s (z implode/array_fill) — nigdy realne wartości;
		// prawdziwe hashe trafiają do $wpdb->prepare() poniżej przez array_merge().
		$in = implode( ', ', array_fill( 0, count( $hashes ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE string_hash IN ($in)", array_merge( [ self::translations_table() ], $hashes ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE string_hash IN ($in)", array_merge( [ self::strings_table() ], $hashes ) ) );

		self::flush_all_cache();

		return $deleted;
	}
}
