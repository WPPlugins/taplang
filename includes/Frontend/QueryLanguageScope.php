<?php

namespace TapLang\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Czy dane zapytanie o wpisy albo termy zawęzić do jednego języka — i do którego.
 *
 * Czysta logika bez WordPressa: kontekst żądania (panel, cron, REST, mapa witryny)
 * rozstrzyga wywołujący, tutaj liczą się wyłącznie argumenty zapytania.
 */
final class QueryLanguageScope {

	/** Wartość argumentu `taplang_lang`, która wyłącza filtrowanie zapytania. */
	public const ALL = 'all';

	/** Argument zapytania wskazujący język albo `all`. */
	public const QUERY_ARG = 'taplang_lang';

	/** Argumenty wskazujące konkretne wpisy — wynik jest już przesądzony, język go tylko psuje. */
	private const POST_EXPLICIT_ARGS = [ 'p', 'page_id', 'name', 'pagename', 'attachment', 'attachment_id', 'post__in', 'post_name__in' ];

	/** Argumenty wskazujące konkretne termy (get_term_by, termy jednego wpisu). */
	private const TERM_EXPLICIT_ARGS = [ 'include', 'slug', 'name', 'term_taxonomy_id', 'object_ids' ];

	/**
	 * Język, do którego zawęzić zapytanie o wpisy, albo null — bez filtrowania.
	 *
	 * @param array<string,mixed> $vars                  Argumenty WP_Query.
	 * @param string              $current               Kod bieżącego języka.
	 * @param string[]            $languages             Kody wszystkich języków.
	 * @param string[]            $translatable_types    Typy treści tłumaczone klonami.
	 */
	public static function for_posts( array $vars, string $current, array $languages, array $translatable_types ): ?string {
		// Konkretny wpis wygrywa także z jawnym językiem — główne zapytanie strony ma
		// `taplang_lang` z adresu, a stronę wskazał już UrlRouter.
		if ( self::has_any( $vars, self::POST_EXPLICIT_ARGS ) ) {
			return null;
		}

		$explicit = self::explicit_language( $vars, $languages );
		if ( null !== $explicit ) {
			return self::ALL === $explicit ? null : $explicit;
		}

		$post_types = array_filter( array_map( 'strval', (array) ( $vars['post_type'] ?? [] ) ) );
		if ( empty( $post_types ) ) {
			// WP_Query bez typu szuka wpisów, a z warunkiem taksonomii albo wyszukiwaniem — wszystkich typów.
			$post_types = self::has_any( $vars, [ 'tax_query', 'category_name', 'cat', 'tag', 'tag_id', 's' ] ) ? [ 'any' ] : [ 'post' ];
		}

		if ( in_array( 'any', $post_types, true ) ) {
			return '' !== $current ? $current : null;
		}

		return array_intersect( $post_types, $translatable_types ) && '' !== $current ? $current : null;
	}

	/**
	 * Argumenty głównego zapytania strony wpisów bez wskazania samej strony.
	 *
	 * Strona wpisów przychodzi jako `pagename` albo `page_id`, ale pokazuje listę wpisów —
	 * te argumenty nie przesądzają tu wyniku, więc nie mogą zdejmować filtra języka.
	 *
	 * @param array<string,mixed> $vars Argumenty WP_Query.
	 * @return array<string,mixed>
	 */
	public static function posts_page_vars( array $vars ): array {
		return array_diff_key( $vars, array_flip( [ 'p', 'page_id', 'name', 'pagename' ] ) );
	}

	/**
	 * Język, do którego zawęzić zapytanie o termy, albo null.
	 *
	 * @param array<string,mixed> $args                  Argumenty WP_Term_Query.
	 * @param string              $current               Kod bieżącego języka.
	 * @param string[]            $languages             Kody wszystkich języków.
	 * @param string[]            $translatable_taxonomies Taksonomie tłumaczone klonami termów.
	 */
	public static function for_terms( array $args, string $current, array $languages, array $translatable_taxonomies ): ?string {
		if ( self::has_any( $args, self::TERM_EXPLICIT_ARGS ) ) {
			return null;
		}

		$explicit = self::explicit_language( $args, $languages );
		if ( null !== $explicit ) {
			return self::ALL === $explicit ? null : $explicit;
		}

		$taxonomies = array_filter( array_map( 'strval', (array) ( $args['taxonomy'] ?? [] ) ) );

		return array_intersect( $taxonomies, $translatable_taxonomies ) && '' !== $current ? $current : null;
	}

	/**
	 * Klauzula meta_query: wpis/term w danym języku albo bez przypisanego języka
	 * (treści sprzed instalacji wtyczki i typy, których wtyczka nie tłumaczy).
	 *
	 * @return array<string|int,mixed>
	 */
	public static function meta_clause( string $language ): array {
		return [
			'relation' => 'OR',
			[
				'key'     => '_taplang_language_code',
				'value'   => $language,
				'compare' => '=',
			],
			[
				'key'     => '_taplang_language_code',
				'compare' => 'NOT EXISTS',
			],
		];
	}

	/**
	 * Jawny język z argumentu `taplang_lang`: kod języka, ALL albo null (brak/nieznany).
	 *
	 * @param array<string,mixed> $vars
	 * @param string[]            $languages
	 */
	private static function explicit_language( array $vars, array $languages ): ?string {
		$value = $vars[ self::QUERY_ARG ] ?? '';
		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}

		if ( self::ALL === $value || in_array( $value, $languages, true ) ) {
			return $value;
		}

		return null;
	}

	/**
	 * @param array<string,mixed> $vars
	 * @param string[]            $keys
	 */
	private static function has_any( array $vars, array $keys ): bool {
		foreach ( $keys as $key ) {
			if ( ! empty( $vars[ $key ] ) ) {
				return true;
			}
		}

		return false;
	}
}
