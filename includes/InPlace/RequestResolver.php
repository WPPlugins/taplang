<?php

namespace TapLang\InPlace;

use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Rozwiązuje przetłumaczone slugi w żądaniu i przekierowuje 301 z adresu
 * w języku źródłowym na adres przetłumaczony.
 *
 * Na /en/produkt/red-shirt/ WordPress (po przycięciu prefiksu języka przez filtr
 * home_url) dopasowuje zwykłą regułę produktu z `name=red-shirt`. Takiego post_name
 * nie ma — „red-shirt” to slug tłumaczenia — więc podmieniamy go na prawdziwy
 * post_name, zanim zapytanie trafi do WP_Query. To samo dla termów.
 */
final class RequestResolver {

	/** @var callable(string,string,string):int */
	private $find_post;

	/** @var callable(string,string,string):int */
	private $find_term;

	public function __construct( ?callable $find_post = null, ?callable $find_term = null ) {
		$this->find_post = $find_post ?? [ SlugService::class, 'find_post_id' ];
		$this->find_term = $find_term ?? [ SlugService::class, 'find_term_id' ];
	}

	/** request (20 — po UrlRouter::fix_language_route) */
	public function resolve_request( $vars ) {
		$lang = RenderContext::language();
		if ( ! is_array( $vars ) || null === $lang ) {
			return $vars;
		}

		$post_type = $vars['post_type'] ?? '';
		$name      = $vars['name'] ?? '';

		if ( is_string( $post_type ) && '' !== $name && is_string( $name ) && LanguageHelper::is_inplace_post_type( $post_type ) ) {
			$slug    = sanitize_title( rawurldecode( $name ) );
			$post_id = (int) call_user_func( $this->find_post, $slug, $post_type, $lang );

			if ( $post_id > 0 ) {
				$real         = (string) get_post_field( 'post_name', $post_id, 'raw' );
				$vars['name'] = $real;

				$type_object = get_post_type_object( $post_type );
				$query_var   = $type_object && is_string( $type_object->query_var ) ? $type_object->query_var : '';
				if ( '' !== $query_var && isset( $vars[ $query_var ] ) ) {
					$vars[ $query_var ] = $real;
				}
			}
		}

		foreach ( LanguageHelper::get_inplace_taxonomies() as $taxonomy ) {
			$tax_object = get_taxonomy( $taxonomy );
			$query_var  = $tax_object && is_string( $tax_object->query_var ) ? $tax_object->query_var : '';
			if ( '' === $query_var || empty( $vars[ $query_var ] ) || ! is_string( $vars[ $query_var ] ) ) {
				continue;
			}

			// Hierarchiczne adresy niosą całą ścieżkę — WP_Query i tak bierze ostatni segment.
			$segments = explode( '/', trim( $vars[ $query_var ], '/' ) );
			$slug     = sanitize_title( rawurldecode( (string) end( $segments ) ) );
			$term_id  = (int) call_user_func( $this->find_term, $slug, $taxonomy, $lang );

			if ( $term_id > 0 ) {
				$real = (string) get_term_field( 'slug', $term_id, $taxonomy, 'raw' );
				if ( '' !== $real ) {
					$vars[ $query_var ] = $real;
				}
			}
		}

		return $vars;
	}

	/**
	 * template_redirect (2 — przed redirect_canonical): obiekt ma przetłumaczony slug,
	 * a gość przyszedł po slugu źródłowym (stary link, ręcznie wpisany adres) → 301.
	 */
	public function redirect_to_localized(): void {
		$lang = RenderContext::language();
		if ( null === $lang || is_preview() ) {
			return;
		}

		$target = $this->localized_target( $lang, $this->request_last_segment() );
		if ( '' !== $target ) {
			wp_safe_redirect( $target, 301 );
			exit;
		}
	}

	/** Adres docelowy przekierowania albo '' — wydzielone dla testów. */
	public function localized_target( string $lang, string $requested_segment ): string {
		if ( '' === $requested_segment ) {
			return '';
		}

		$queried = get_queried_object();

		if ( $queried instanceof \WP_Post && is_singular() && LanguageHelper::is_inplace_post_type( $queried->post_type ) ) {
			$translated = TranslationStore::get( 'post', $queried->ID, $lang, 'slug' );
			if ( '' !== $translated && rawurldecode( $translated ) !== rawurldecode( $requested_segment ) && rawurldecode( $queried->post_name ) === rawurldecode( $requested_segment ) ) {
				return (string) get_permalink( $queried );
			}
		}

		if ( $queried instanceof \WP_Term && LanguageHelper::is_inplace_taxonomy( (string) $queried->taxonomy ) ) {
			$translated = TranslationStore::get( 'term', (int) $queried->term_id, $lang, 'slug' );
			if ( '' !== $translated && rawurldecode( $translated ) !== rawurldecode( $requested_segment ) && rawurldecode( $queried->slug ) === rawurldecode( $requested_segment ) ) {
				$link = get_term_link( $queried );
				return is_string( $link ) ? $link : '';
			}
		}

		return '';
	}

	private function request_last_segment(): string {
		// esc_url_raw, nie sanitize_text_field — ten drugi usuwa sekwencje %xx ze slugów z polskimi znakami.
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = trim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );

		// Stronicowanie archiwum (/page/2/) nie jest slugiem.
		$path = (string) preg_replace( '#/page/\d+$#', '', $path );

		$segments = explode( '/', $path );

		return (string) end( $segments );
	}
}
