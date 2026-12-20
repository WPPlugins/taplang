<?php

namespace TapLang\Integrations\Seo;

use TapLang\Core\LanguageManager;
use TapLang\Core\Loader;
use TapLang\InPlace\SeoTexts;

defined( 'ABSPATH' ) || exit;

/**
 * Rank Math SEO.
 *
 * Rank Math nie generuje własnych tagów hreflang (robi to tylko przy WPML, przez
 * samo WPML — sprawdzone w jego kodzie), więc nie ma tu konfliktu z
 * HreflangManagerem TapLanga i nic nie trzeba wyłączać.
 */
class RankMathIntegration extends AbstractSeoIntegration {

	public function get_id(): string {
		return 'rankmath';
	}

	public function get_label(): string {
		return __( 'Rank Math SEO', 'taplang' );
	}

	public function get_description(): string {
		return __( 'Translates the SEO title, meta description, Open Graph/Twitter text, and breadcrumb title. Excludes content in hidden languages from the sitemap.', 'taplang' );
	}

	public function is_available(): bool {
		return defined( 'RANK_MATH_VERSION' ) || class_exists( '\RankMath' );
	}

	public function register( Loader $loader ): void {
		$loader->add_filter( 'rank_math/sitemap/get_posts/join', $this, 'sitemap_join_clause' );
		$loader->add_filter( 'rank_math/sitemap/get_posts/where', $this, 'sitemap_where_clause' );
		// Zapytanie liczące też potrzebuje złączenia — bez niego warunek WHERE kończy się błędem SQL.
		$loader->add_filter( 'rank_math/sitemap/post_count/join', $this, 'sitemap_join_clause' );
		$loader->add_filter( 'rank_math/sitemap/post_count/where', $this, 'sitemap_where_clause' );
		$loader->add_filter( 'rank_math/sitemap/entry', $this, 'sitemap_entry', 10, 3 );

		// Produkty i inne obiekty tłumaczone w miejscu (nazwy filtrów sprawdzone w Rank Math 1.0).
		$seo = new SeoTexts(
			$this->get_label(),
			static fn( int $id ): string => (string) get_post_meta( $id, 'rank_math_title', true ),
			static fn( int $id ): string => (string) get_post_meta( $id, 'rank_math_description', true ),
			static fn( string $text, int $id ): string => class_exists( '\\RankMath\\Helper' ) ? (string) \RankMath\Helper::replace_vars( $text, get_post( $id ) ) : $text
		);
		$loader->add_filter( 'taplang_inplace_post_fields', $seo, 'add_fields', 20, 2 );
		foreach ( [ 'rank_math/frontend/title', 'rank_math/opengraph/facebook/og_title', 'rank_math/opengraph/twitter/twitter_title' ] as $hook ) {
			$loader->add_filter( $hook, $seo, 'title', 20 );
		}
		foreach ( [ 'rank_math/frontend/description', 'rank_math/opengraph/facebook/og_description', 'rank_math/opengraph/twitter/twitter_description' ] as $hook ) {
			$loader->add_filter( $hook, $seo, 'description', 20 );
		}
	}

	protected function get_meta_map(): array {
		return [
			'rank_math_title'                => __( 'SEO title', 'taplang' ),
			'rank_math_description'          => __( 'Meta description', 'taplang' ),
			'rank_math_facebook_title'       => __( 'Facebook title', 'taplang' ),
			'rank_math_facebook_description' => __( 'Facebook description', 'taplang' ),
			'rank_math_twitter_title'        => __( 'Twitter title', 'taplang' ),
			'rank_math_twitter_description'  => __( 'Twitter description', 'taplang' ),
			'rank_math_breadcrumb_title'     => __( 'Breadcrumb title', 'taplang' ),
			'rank_math_focus_keyword'        => __( 'Focus keyword', 'taplang' ),
		];
	}

	protected function get_skipped_meta_keys(): array {
		// Wyniki analizy dotyczą treści oryginału — na świeżej kopii są mylące.
		return [
			'rank_math_seo_score',
			'rank_math_internal_links_processed',
		];
	}

	/**
	 * Zapytania mapy witryny Rank Math budują `FROM wp_posts as p`, a filtry
	 * doklejają gotowe fragmenty SQL (patrz Sitemap\Providers\Post_Type::get_posts()).
	 *
	 * @param string $sql dotychczasowy fragment JOIN
	 */
	public function sitemap_join_clause( $sql ): string {
		global $wpdb;

		if ( empty( $this->get_hidden_language_codes() ) ) {
			return (string) $sql;
		}

		return (string) $sql . " LEFT JOIN {$wpdb->postmeta} AS taplang_lang ON ( p.ID = taplang_lang.post_id AND taplang_lang.meta_key = '_taplang_language_code' ) ";
	}

	/**
	 * Treści w językach niepublicznych są na froncie blokowane przez
	 * FrontendController::block_hidden_language(), więc nie mogą figurować
	 * w mapie witryny — inaczej Google dostaje listę adresów zwracających 404.
	 *
	 * @param string $sql dotychczasowy fragment WHERE
	 */
	public function sitemap_where_clause( $sql ): string {
		global $wpdb;

		$hidden = $this->get_hidden_language_codes();
		if ( empty( $hidden ) ) {
			return (string) $sql;
		}

		// Każdy kod przez osobne prepare() — bez sklejania listy placeholderów w zapytaniu.
		$excluded = array_map(
			static fn( string $code ): string => (string) $wpdb->prepare( 'taplang_lang.meta_value <> %s', $code ),
			$hidden
		);

		// Brak meta = treść bez przypisanego języka (np. sprzed instalacji TapLanga) — zostaje.
		return (string) $sql . ' AND ( taplang_lang.meta_value IS NULL OR ( ' . implode( ' AND ', $excluded ) . ' ) ) ';
	}

	/**
	 * Termy w językach niepublicznych — Rank Math nie ma dla nich filtra zapytania,
	 * ale pusty wpis pomija.
	 *
	 * @param mixed $url  dane adresu
	 * @param mixed $type `post`, `term`, `user`…
	 * @param mixed $term
	 * @return mixed
	 */
	public function sitemap_entry( $url, $type = '', $term = null ) {
		if ( 'term' !== $type || ! $term instanceof \WP_Term ) {
			return $url;
		}

		$code = (string) get_term_meta( $term->term_id, '_taplang_language_code', true );

		return in_array( $code, $this->get_hidden_language_codes(), true ) ? [] : $url;
	}

	/** @return string[] kody języków oznaczonych jako niepubliczne */
	private function get_hidden_language_codes(): array {
		return ( new LanguageManager() )->get_hidden_codes();
	}
}
