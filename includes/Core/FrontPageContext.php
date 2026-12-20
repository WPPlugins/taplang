<?php

namespace TapLang\Core;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress ma tylko JEDNĄ globalną opcję page_on_front — więc żaden kod
 * (rdzeń przez is_front_page(), motyw, inne wtyczki) nie rozpoznaje tłumaczenia
 * strony głównej jako pełnoprawnego odpowiednika oryginału. Ta klasa podmienia
 * (filtruje) tę opcję na czas obsługi jednego żądania, gdy aktualnie
 * edytowany/renderowany post jest stroną główną lub jej tłumaczeniem —
 * dokładnie tak, jak Polylang/WPML implementują "front page per language".
 */
class FrontPageContext {

	/**
	 * Zwraca $post_id, jeśli jest on stroną główną witryny lub jej tłumaczeniem
	 * (czyli page_on_front powinno dla niego "wskazywać na siebie"), inaczej null.
	 */
	public static function resolve_front_page_id_for_post( int $post_id ): ?int {
		return self::resolve_for_option( 'page_on_front', $post_id );
	}

	/**
	 * Jeśli $post_id jest stroną główną lub jej tłumaczeniem, filtruje
	 * page_on_front tak, by przez resztę bieżącego żądania wskazywało na $post_id.
	 */
	public static function filter_for_request( int $post_id ): void {
		$resolved = self::resolve_front_page_id_for_post( $post_id );
		if ( null === $resolved ) {
			return;
		}

		add_filter(
			'pre_option_page_on_front',
			static fn() => $resolved
		);
	}

	/**
	 * To samo dla strony wpisów. Główne zapytanie rozpoznaje ją już w parse_query(), więc
	 * opcję trzeba podmienić przed nim — stąd argumenty żądania zamiast queried object.
	 *
	 * @param array<string,mixed> $query_vars
	 */
	public static function filter_posts_page_for_query( array $query_vars ): void {
		if ( ! (int) get_option( 'page_for_posts' ) ) {
			return;
		}

		$post_id = (int) ( $query_vars['page_id'] ?? 0 );
		if ( ! $post_id && ! empty( $query_vars['pagename'] ) ) {
			$page    = get_page_by_path( (string) $query_vars['pagename'] );
			$post_id = $page ? (int) $page->ID : 0;
		}

		$resolved = self::resolve_for_option( 'page_for_posts', $post_id );
		if ( null === $resolved ) {
			return;
		}

		add_filter(
			'pre_option_page_for_posts',
			static fn() => $resolved
		);
	}

	private static function resolve_for_option( string $option, int $post_id ): ?int {
		if ( ! $post_id ) {
			return null;
		}

		$original_id = (int) get_option( $option );
		if ( ! $original_id ) {
			return null;
		}

		if ( $post_id === $original_id ) {
			return $post_id;
		}

		$translations = ( new PostRelationManager() )->get_all_translations( $original_id );
		return in_array( $post_id, $translations, true ) ? $post_id : null;
	}
}
