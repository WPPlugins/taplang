<?php

namespace TapLang\Integrations\Seo;

use TapLang\Translation\Contracts\FieldProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Teksty All in One SEO (sprawdzone w 5.0.3). AIOSEO trzyma dane wpisu we własnej
 * tabeli `aioseo_posts`; meta `_aioseo_*` są tylko kopią dla wtyczek wielojęzycznych,
 * więc czytamy i zapisujemy przez model AIOSEO (`Post::getPost()` / `Post::savePost()`),
 * który aktualizuje oba miejsca.
 */
class AioseoFieldProvider implements FieldProviderInterface {

	private const MODEL = '\\AIOSEO\\Plugin\\Common\\Models\\Post';

	/**
	 * Kolumny `aioseo_posts` niekopiowane na tłumaczenie: identyfikatory, wyniki analizy
	 * treści oryginału, jego adres kanoniczny, główny term (ID termu w języku oryginału)
	 * i skany obrazów/filmów — AIOSEO policzy je dla tłumaczenia od nowa.
	 */
	private const NOT_COPIED = [
		'id', 'post_id', 'created', 'updated', 'canonical_url', 'og_custom_url', 'primary_term',
		'keyphrases', 'focus_keyword', 'additional_keywords', 'truseo', 'truseo_locale', 'page_analysis', 'seo_score',
		'images', 'image_scan_date', 'videos', 'video_thumbnail', 'video_scan_date', 'seo_analyzer_scan_date', 'ai',
	];

	/**
	 * Zmienne AIOSEO w tytułach i opisach (`#post_title`, `#separator_sa`,
	 * `#custom_field-podtytul`) — muszą przetrwać tłumaczenie nietknięte.
	 */
	public const VARIABLE_PATTERNS = [ '/#[a-z_]+(?:-[a-z0-9_\-]+)?/i' ];

	public function get_id(): string {
		return 'aioseo';
	}

	public function get_label(): string {
		return __( 'All in One SEO', 'taplang' );
	}

	public function is_available(): bool {
		return defined( 'AIOSEO_VERSION' ) && class_exists( self::MODEL );
	}

	public function supports( int $post_id ): bool {
		return true;
	}

	/** @return array<string,string> kolumna => etykieta */
	private function columns(): array {
		return [
			'title'               => __( 'SEO title', 'taplang' ),
			'description'         => __( 'Meta description', 'taplang' ),
			'og_title'            => __( 'Open Graph title', 'taplang' ),
			'og_description'      => __( 'Open Graph description', 'taplang' ),
			'og_article_section'  => __( 'Article section', 'taplang' ),
			'twitter_title'       => __( 'Twitter title', 'taplang' ),
			'twitter_description' => __( 'Twitter description', 'taplang' ),
		];
	}

	public function collect( int $post_id ): array {
		$row = self::row( $post_id );
		if ( null === $row ) {
			return [];
		}

		$leaves = [];
		foreach ( array_keys( $this->columns() ) as $column ) {
			$value = $row[ $column ] ?? null;
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$leaves[ $column ] = [ 'value' => $value ];
			}
		}

		return $leaves;
	}

	public function apply( int $target_post_id, int $source_post_id, array $translated, array $leaves ): void {
		$data = [];
		foreach ( $translated as $column => $value ) {
			if ( isset( $this->columns()[ $column ] ) && '' !== trim( (string) $value ) ) {
				$data[ $column ] = (string) $value;
			}
		}

		if ( empty( $data ) || ! $this->is_available() ) {
			return;
		}

		self::copy_row( $source_post_id, $target_post_id );

		$model = self::MODEL;
		$model::savePost( $target_post_id, $data );
	}

	public function label_for( string $leaf_id ): string {
		return sprintf( '%s: %s', $this->get_label(), $this->columns()[ $leaf_id ] ?? $leaf_id );
	}

	public function get_skipped_meta_keys(): array {
		return [];
	}

	public function get_placeholder_patterns(): array {
		return self::VARIABLE_PATTERNS;
	}

	/**
	 * Ustawienia nietekstowe oryginału (robots, schema, obrazki OG/Twittera, priorytet
	 * w mapie witryny) na tłumaczenie, które nie ma jeszcze własnego wiersza. Istniejący
	 * wiersz tłumaczenia zostaje — mógł być ustawiony ręcznie.
	 */
	public static function copy_row( int $source_post_id, int $target_post_id ): void {
		global $wpdb;

		$table = $wpdb->prefix . 'aioseo_posts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE post_id = %d', $table, $target_post_id ) ) ) {
			return;
		}

		$source = self::row( $source_post_id );
		if ( null === $source ) {
			return;
		}

		$row = array_diff_key( $source, array_flip( self::NOT_COPIED ) );

		$now                = current_time( 'mysql', true );
		$row['post_id']     = $target_post_id;
		$row['created']     = $now;
		$row['updated']     = $now;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $table, $row );
	}

	/** Własny tekst SEO wpisu (`title`/`description`); pusty = szablon z ustawień AIOSEO. */
	public static function source_text( int $post_id, string $column ): string {
		$value = self::row( $post_id )[ $column ] ?? '';

		return is_string( $value ) ? $value : '';
	}

	/** @return array<string,mixed>|null wiersz `aioseo_posts` albo null */
	private static function row( int $post_id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', $wpdb->prefix . 'aioseo_posts', $post_id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}
}
