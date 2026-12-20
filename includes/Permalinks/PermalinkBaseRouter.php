<?php

namespace TapLang\Permalinks;

use TapLang\Core\LanguageManager;

defined( 'ABSPATH' ) || exit;

/**
 * Przetłumaczone bazy w adresach: reguły przepisywania, linki i przekierowanie
 * z wariantu innego języka (`/en/produkt/x/` → `/en/product/x/`).
 *
 * Działa tak samo dla klonów i obiektów tłumaczonych w miejscu — język linku bierze
 * z gotowego adresu (prefiks dodały już wcześniejsze filtry).
 */
final class PermalinkBaseRouter {

	public function __construct( private readonly LanguageManager $languages ) {}

	/**
	 * generate_rewrite_rules (5 — przed UrlRouter, żeby kopie `^en/…` też je miały).
	 *
	 * WP::parse_request() obcina prefiks języka przed dopasowaniem, więc wystarczą
	 * reguły bez prefiksu i bez znacznika języka: `product/…` → to samo zapytanie co `produkt/…`.
	 */
	public function register_rewrite_rules( \WP_Rewrite $wp_rewrite ): void {
		$map = [];
		foreach ( $this->variants( PermalinkBaseRegistry::prefixes() ) as $source => $variants ) {
			$translated = array_values( array_diff( $variants, [ $source ] ) );
			if ( $translated ) {
				$map[ $source ] = $translated;
			}
		}

		if ( $map ) {
			$wp_rewrite->rules = BaseRewriter::translate_rules( (array) $wp_rewrite->rules, $map );
		}
	}

	/** post_type_link (30) */
	public function filter_post_link( $link, $post ) {
		$post = get_post( $post );

		return is_string( $link ) && $post instanceof \WP_Post ? $this->localize( $link, 'post_type', $post->post_type ) : $link;
	}

	/** term_link (30) */
	public function filter_term_link( $link, $term, $taxonomy = '' ) {
		return is_string( $link ) && $term instanceof \WP_Term ? $this->localize( $link, 'taxonomy', (string) $term->taxonomy ) : $link;
	}

	/** post_type_archive_link (30) */
	public function filter_archive_link( $link, $post_type = '' ) {
		return is_string( $link ) ? $this->localize( $link, 'post_type', (string) $post_type ) : $link;
	}

	/** template_redirect (3 — po przekierowaniu slugów obiektów w miejscu) */
	public function redirect_to_translated_base(): void {
		if ( is_admin() || is_preview() || ! PermalinkBaseStore::all() ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
		$object = $this->queried_object();
		if ( 'get' !== $method || null === $object ) {
			return;
		}

		// esc_url_raw, nie sanitize_text_field — ten drugi usuwa sekwencje %xx.
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$target = $this->redirect_target( $uri, $this->languages->get_current_language()->code, PermalinkBaseRegistry::prefixes_for( ...$object ) );
		if ( '' !== $target ) {
			wp_safe_redirect( $target, 301 );
			exit;
		}
	}

	/**
	 * Adres z bazą właściwą dla języka albo '' — wydzielone dla testów.
	 *
	 * @param string[] $prefixes prefiksy obiektu zapytania
	 */
	public function redirect_target( string $uri, string $lang, array $prefixes ): string {
		if ( ! $prefixes || ! preg_match( '#^([^?\#]*)(.*)$#', $uri, $m ) ) {
			return '';
		}

		$split = BaseRewriter::split_path( $m[1], $this->home_path(), $this->lang_segment( $lang ) );
		if ( null === $split ) {
			return '';
		}

		$desired = [];
		foreach ( $prefixes as $prefix ) {
			$desired[ $prefix ] = PermalinkBaseStore::get( $prefix, $lang ) ?: $prefix;
		}

		$path = BaseRewriter::canonical_path( $split[1], $this->variants( $prefixes ), $desired );
		if ( null === $path ) {
			return '';
		}

		$home = wp_parse_url( (string) get_option( 'home', '' ) );
		if ( empty( $home['host'] ) ) {
			return '';
		}

		$origin = ( $home['scheme'] ?? 'http' ) . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );

		return $origin . $split[0] . $path . $m[2];
	}

	private function localize( string $url, string $kind, string $name ): string {
		if ( ! PermalinkBaseStore::all() ) {
			return $url;
		}

		$prefixes = PermalinkBaseRegistry::prefixes_for( $kind, $name );
		if ( ! $prefixes ) {
			return $url;
		}

		$lang = $this->languages->get_language_from_url( $url );
		if ( null === $lang || $lang === (string) get_option( 'taplang_default_language', '' ) ) {
			return $url;
		}

		$pairs = [];
		foreach ( $prefixes as $prefix ) {
			$translated = PermalinkBaseStore::get( $prefix, $lang );
			if ( '' !== $translated ) {
				$pairs[ $prefix ] = $translated;
			}
		}

		return $pairs ? BaseRewriter::localize_url( $url, $this->home_path(), $this->lang_segment( $lang ), $pairs ) : $url;
	}

	/**
	 * Warianty prefiksów: źródło i tłumaczenia w aktywnych językach.
	 *
	 * @param string[] $prefixes
	 * @return array<string,string[]>
	 */
	private function variants( array $prefixes ): array {
		$codes    = array_keys( $this->languages->get_languages() );
		$variants = [];
		foreach ( $prefixes as $prefix ) {
			$list = [ $prefix ];
			foreach ( $codes as $code ) {
				$translated = PermalinkBaseStore::get( $prefix, (string) $code );
				if ( '' !== $translated ) {
					$list[] = $translated;
				}
			}
			$variants[ $prefix ] = array_values( array_unique( $list ) );
		}

		return $variants;
	}

	/** @return array{0:string,1:string}|null rodzaj i nazwa obiektu zapytania */
	private function queried_object(): ?array {
		$queried = get_queried_object();

		if ( $queried instanceof \WP_Post && is_singular() ) {
			return [ 'post_type', $queried->post_type ];
		}
		if ( $queried instanceof \WP_Term ) {
			return [ 'taxonomy', (string) $queried->taxonomy ];
		}
		if ( $queried instanceof \WP_Post_Type ) {
			return [ 'post_type', $queried->name ];
		}

		return null;
	}

	private function home_path(): string {
		return (string) wp_parse_url( (string) get_option( 'home', '' ), PHP_URL_PATH );
	}

	/** Segment języka w ścieżce — tylko w trybie katalogów i poza językiem domyślnym. */
	private function lang_segment( string $lang ): string {
		if ( 'directory' !== get_option( 'taplang_url_structure', 'directory' )
			|| $lang === (string) get_option( 'taplang_default_language', '' ) ) {
			return '';
		}

		return (string) ( $this->languages->get_language( $lang )?->url_slug ?? '' );
	}
}
