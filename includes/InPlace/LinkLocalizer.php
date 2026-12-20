<?php

namespace TapLang\InPlace;

use TapLang\Core\LanguageManager;
use TapLang\Frontend\UrlRouter;
use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Adresy obiektów tłumaczonych w miejscu w języku gościa: prefiks języka
 * i przetłumaczony slug (`/en/produkt/red-shirt/` zamiast `/produkt/czerwona-koszulka/`).
 *
 * Obiekty in place nie mają mety języka, więc UrlRouter::modify_permalink() ich nie
 * prefiksuje — robimy to tutaj, po filtrach WooCommerce (priorytet 20).
 */
final class LinkLocalizer {

	public function __construct(
		private readonly LanguageManager $languages,
		private readonly UrlRouter $router
	) {}

	/** post_type_link */
	public function filter_post_link( $link, $post ) {
		$post = get_post( $post );
		$lang = RenderContext::language();

		if ( ! is_string( $link ) || null === $lang || ! $post instanceof \WP_Post
			|| ! LanguageHelper::is_inplace_post_type( $post->post_type ) || str_contains( $link, '%' ) ) {
			return $link;
		}

		$translated = TranslationStore::get( 'post', $post->ID, $lang, 'slug' );
		if ( '' !== $translated && '' !== $post->post_name && get_option( 'permalink_structure' ) ) {
			$link = self::replace_path_segments( $link, [ $post->post_name => $translated ], true );
		}

		return $this->prefix( $link, $lang );
	}

	/** term_link */
	public function filter_term_link( $link, $term, $taxonomy = '' ) {
		$lang = RenderContext::language();

		if ( ! is_string( $link ) || null === $lang || ! $term instanceof \WP_Term
			|| ! LanguageHelper::is_inplace_taxonomy( (string) $term->taxonomy ) ) {
			return $link;
		}

		if ( get_option( 'permalink_structure' ) ) {
			// Hierarchiczne adresy (rodzic/dziecko) — każdy segment w swoim tłumaczeniu.
			$map = [];
			foreach ( array_merge( [ (int) $term->term_id ], get_ancestors( (int) $term->term_id, (string) $term->taxonomy, 'taxonomy' ) ) as $term_id ) {
				$translated = TranslationStore::get( 'term', (int) $term_id, $lang, 'slug' );
				if ( '' === $translated ) {
					continue;
				}

				$original = $term_id === (int) $term->term_id ? $term->slug : (string) get_term_field( 'slug', (int) $term_id, (string) $term->taxonomy, 'raw' );
				if ( '' !== $original ) {
					$map[ $original ] = $translated;
				}
			}

			if ( ! empty( $map ) ) {
				$link = self::replace_path_segments( $link, $map, false );
			}
		}

		return $this->prefix( $link, $lang );
	}

	/** post_type_archive_link */
	public function filter_archive_link( $link, $post_type = '' ) {
		$lang = RenderContext::language();

		if ( ! is_string( $link ) || null === $lang || ! LanguageHelper::is_inplace_post_type( (string) $post_type ) ) {
			return $link;
		}

		return $this->prefix( $link, $lang );
	}

	public function post_url( \WP_Post $post, string $lang ): string {
		return (string) RenderContext::with_language( $lang, static fn() => get_permalink( $post ) );
	}

	public function term_url( \WP_Term $term, string $lang ): string {
		$url = RenderContext::with_language( $lang, static fn() => get_term_link( $term ) );

		return is_string( $url ) ? $url : '';
	}

	public function archive_url( string $post_type, string $lang ): string {
		return (string) RenderContext::with_language( $lang, static fn() => get_post_type_archive_link( $post_type ) );
	}

	/** Prefiks języka, chyba że adres już jest w tym języku (inny filtr zdążył go dodać). */
	private function prefix( string $link, string $lang ): string {
		$language = $this->languages->get_language( $lang );
		if ( ! $language || $this->languages->get_language_from_url( $link ) === $lang ) {
			return $link;
		}

		return $this->router->build_prefixed_url( $link, $language->url_slug );
	}

	/**
	 * Podmienia segmenty ścieżki URL wg mapy oryginał => tłumaczenie. Przy $last_only
	 * zmieniany jest tylko ostatni pasujący segment (slug wpisu), żeby nie ruszyć
	 * przypadkiem identycznego segmentu bazy czy kategorii.
	 *
	 * @param array<string,string> $map
	 */
	public static function replace_path_segments( string $url, array $map, bool $last_only ): string {
		$parts = wp_parse_url( $url );
		$path  = (string) ( $parts['path'] ?? '' );
		if ( '' === $path || empty( $map ) ) {
			return $url;
		}

		$segments = explode( '/', $path );
		$indexes  = $last_only ? array_reverse( array_keys( $segments ) ) : array_keys( $segments );

		foreach ( $indexes as $index ) {
			$segment = $segments[ $index ];
			$decoded = rawurldecode( $segment );

			$replacement = $map[ $segment ] ?? $map[ $decoded ] ?? null;
			if ( null === $replacement ) {
				continue;
			}

			$segments[ $index ] = $replacement;
			if ( $last_only ) {
				break;
			}
		}

		$new_path = implode( '/', $segments );
		if ( $new_path === $path ) {
			return $url;
		}

		$position = strpos( $url, $path );

		return false === $position ? $url : substr_replace( $url, $new_path, $position, strlen( $path ) );
	}
}
