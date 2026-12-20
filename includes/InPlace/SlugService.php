<?php

namespace TapLang\InPlace;

defined( 'ABSPATH' ) || exit;

/**
 * Slugi tłumaczeń w miejscu: unikalność i wyszukiwanie obiektu po slugu w danym języku.
 *
 * Slug tłumaczenia musi być wolny wśród slugów tego języka ORAZ wśród zwykłych
 * `post_name`/slugów termów tego samego typu — nieprzetłumaczony obiekt jest pod
 * `/en/…/<post_name>/`, więc kolizja dałaby dwa obiekty pod jednym adresem.
 */
final class SlugService {

	/**
	 * Dokleja -2, -3… aż slug przestanie być zajęty.
	 *
	 * @param callable(string):bool $is_taken
	 */
	public static function make_unique( string $slug, callable $is_taken ): string {
		if ( '' === $slug || ! $is_taken( $slug ) ) {
			return $slug;
		}

		$suffix = 2;
		do {
			$candidate = $slug . '-' . $suffix;
			++$suffix;
		} while ( $is_taken( $candidate ) );

		return $candidate;
	}

	public static function unique_post_slug( string $slug, int $post_id, string $post_type, string $lang ): string {
		$slug = sanitize_title( $slug );

		return self::make_unique(
			$slug,
			static function ( string $candidate ) use ( $post_id, $post_type, $lang ): bool {
				$owner = self::find_post_id( $candidate, $post_type, $lang );
				if ( $owner && $owner !== $post_id ) {
					return true;
				}

				return self::post_name_taken( $candidate, $post_id, $post_type );
			}
		);
	}

	public static function unique_term_slug( string $slug, int $term_id, string $taxonomy, string $lang ): string {
		$slug = sanitize_title( $slug );

		return self::make_unique(
			$slug,
			static function ( string $candidate ) use ( $term_id, $taxonomy, $lang ): bool {
				$owner = self::find_term_id( $candidate, $taxonomy, $lang );
				if ( $owner && $owner !== $term_id ) {
					return true;
				}

				$term = get_term_by( 'slug', $candidate, $taxonomy );

				return $term instanceof \WP_Term && (int) $term->term_id !== $term_id;
			}
		);
	}

	/** ID posta danego typu, który w języku $lang ma przetłumaczony slug $slug; 0 gdy brak. */
	public static function find_post_id( string $slug, string $post_type, string $lang ): int {
		global $wpdb;

		if ( '' === $slug ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
				WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type = %s
				AND p.post_status NOT IN ( 'trash', 'auto-draft' ) ORDER BY p.ID ASC LIMIT 1",
				TranslationStore::meta_key( $lang, 'slug' ),
				$slug,
				$post_type
			)
		);

		return (int) $id;
	}

	/** ID termu taksonomii, który w języku $lang ma przetłumaczony slug $slug; 0 gdy brak. */
	public static function find_term_id( string $slug, string $taxonomy, string $lang ): int {
		global $wpdb;

		if ( '' === $slug ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT tt.term_id FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->termmeta} m ON m.term_id = tt.term_id
				WHERE m.meta_key = %s AND m.meta_value = %s AND tt.taxonomy = %s ORDER BY tt.term_id ASC LIMIT 1",
				TranslationStore::meta_key( $lang, 'slug' ),
				$slug,
				$taxonomy
			)
		);

		return (int) $id;
	}

	private static function post_name_taken( string $slug, int $exclude, string $post_type ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND ID <> %d
				AND post_status NOT IN ( 'trash', 'auto-draft' ) LIMIT 1",
				$slug,
				$post_type,
				$exclude
			)
		);

		return (bool) $id;
	}
}
