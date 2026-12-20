<?php

namespace TapLang\Frontend;

use TapLang\Core\HreflangManager;
use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;
use TapLang\Core\TaxonomyRelationManager;
use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

class FrontendController {

	private HreflangManager  $hreflang;
	private LanguageSwitcher $switcher;

	public function __construct( private readonly LanguageManager $language_manager ) {
		$url_resolver   = new TranslationUrlResolver( new PostRelationManager(), new TaxonomyRelationManager() );
		$this->hreflang = new HreflangManager( $language_manager, $url_resolver );
		$this->switcher = new LanguageSwitcher( $language_manager, $url_resolver );
	}

	public function output_hreflang_tags(): void {
		$this->hreflang->output_tags();
	}

	/**
	 * Każde zapytanie frontu o wpisy (główne, Query Loop, widżety, `get_posts()` motywu)
	 * pokazuje treści bieżącego języka. Zapytania o konkretny wpis, typy spoza wtyczki
	 * i te z `taplang_lang => 'all'` zostają bez zmian.
	 */
	public function filter_query_by_language( \WP_Query $query ): void {
		if ( ! self::is_frontend_request() || $query->get( 'taplang_lang_applied' ) ) {
			return;
		}

		// Obiekty tłumaczone w miejscu istnieją we wszystkich językach naraz (archiwum produktów,
		// kategorie produktów) — klauzula języka nic by nie dała poza kosztownym złączeniem,
		// a przy zabłąkanej mecie języka ukryłaby produkty.
		if ( self::is_inplace_query( $query ) ) {
			return;
		}

		$language = QueryLanguageScope::for_posts(
			$query->is_posts_page ? QueryLanguageScope::posts_page_vars( $query->query_vars ) : $query->query_vars,
			$this->language_manager->get_current_language()->code,
			$this->language_codes(),
			array_keys( LanguageHelper::get_enabled_post_types() )
		);

		/**
		 * Język, do którego zawęzić zapytanie o wpisy; null = bez filtrowania.
		 *
		 * @param string|null $language
		 * @param \WP_Query   $query
		 */
		$language = apply_filters( 'taplang_query_language', $language, $query );
		if ( ! is_string( $language ) || '' === $language ) {
			return;
		}

		$meta_query   = (array) $query->get( 'meta_query' );
		$meta_query[] = QueryLanguageScope::meta_clause( $language );

		$query->set( 'meta_query', $meta_query );
		$query->set( 'taplang_lang_applied', true );
	}

	/**
	 * To samo dla termów: lista kategorii, chmura tagów, blok „Terminy” pokazują termy
	 * bieżącego języka. `get_term_by()` i termy konkretnego wpisu — bez zmian.
	 *
	 * @param array<string,mixed> $args
	 * @param string[]            $taxonomies
	 * @return array<string,mixed>
	 */
	public function filter_terms_by_language( array $args, array $taxonomies ): array {
		if ( ! self::is_frontend_request() || ! empty( $args['taplang_lang_applied'] ) ) {
			return $args;
		}

		$language = QueryLanguageScope::for_terms(
			array_merge( $args, [ 'taxonomy' => $taxonomies ] ),
			$this->language_manager->get_current_language()->code,
			$this->language_codes(),
			$this->translatable_taxonomies()
		);

		/**
		 * Język, do którego zawęzić zapytanie o termy; null = bez filtrowania.
		 *
		 * @param string|null         $language
		 * @param array<string,mixed> $args
		 * @param string[]            $taxonomies
		 */
		$language = apply_filters( 'taplang_terms_query_language', $language, $args, $taxonomies );
		if ( ! is_string( $language ) || '' === $language ) {
			return $args;
		}

		$meta_query   = is_array( $args['meta_query'] ?? null ) ? $args['meta_query'] : [];
		$meta_query[] = QueryLanguageScope::meta_clause( $language );

		$args['meta_query']            = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$args['taplang_lang_applied'] = true;

		return $args;
	}

	/**
	 * Strona oglądana przez gościa: front i jego AJAX. Panel, cron, WP-CLI, REST i mapy
	 * witryny potrzebują wszystkich języków naraz.
	 */
	private static function is_frontend_request(): bool {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}

		if ( wp_doing_ajax() ) {
			// AJAX z frontu („wczytaj więcej”, filtry motywu) — ale nie z panelu.
			$referer = wp_get_raw_referer();
			return is_string( $referer ) && '' !== $referer && ! str_starts_with( $referer, admin_url() );
		}

		if ( is_admin() ) {
			return false;
		}

		global $wp_query;
		return ! ( $wp_query instanceof \WP_Query && $wp_query->get( 'sitemap' ) );
	}

	/** @return string[] */
	private function language_codes(): array {
		return array_map( static fn( $language ) => $language->code, $this->language_manager->get_languages() );
	}

	/**
	 * Taksonomie typów objętych wtyczką, bez tłumaczonych w miejscu.
	 *
	 * @return string[]
	 */
	private function translatable_taxonomies(): array {
		$taxonomies = [];
		foreach ( array_keys( LanguageHelper::get_enabled_post_types() ) as $post_type ) {
			$taxonomies = array_merge( $taxonomies, get_object_taxonomies( $post_type ) );
		}

		return array_values( array_diff( array_unique( $taxonomies ), LanguageHelper::get_inplace_taxonomies() ) );
	}

	/** Zapytanie wyłącznie o typy lub taksonomie tłumaczone w miejscu. */
	public static function is_inplace_query( \WP_Query $query ): bool {
		$post_types = array_filter( (array) $query->get( 'post_type' ) );
		if ( ! empty( $post_types ) && ! in_array( 'any', $post_types, true ) ) {
			foreach ( $post_types as $post_type ) {
				if ( ! LanguageHelper::is_inplace_post_type( (string) $post_type ) ) {
					return false;
				}
			}
			return true;
		}

		if ( $query->is_tax() && isset( $query->tax_query->queries ) ) {
			$taxonomies = [];
			foreach ( (array) $query->tax_query->queries as $clause ) {
				if ( is_array( $clause ) && isset( $clause['taxonomy'] ) ) {
					$taxonomies[] = (string) $clause['taxonomy'];
				}
			}

			if ( ! empty( $taxonomies ) ) {
				foreach ( $taxonomies as $taxonomy ) {
					if ( ! LanguageHelper::is_inplace_taxonomy( $taxonomy ) ) {
						return false;
					}
				}
				return true;
			}
		}

		return false;
	}

	/**
	 * Język wyłączony publicznie nie ma prawa się otworzyć dla gościa — ale redaktor
	 * musi móc podejrzeć, co przygotował, zanim go włączy.
	 */
	public function block_hidden_language(): void {
		if ( is_admin() || current_user_can( 'edit_posts' ) ) {
			return;
		}

		$current = $this->language_manager->get_current_language();

		if ( $this->language_manager->is_language_public( $current->code ) ) {
			return;
		}

		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Logo przypisane do bieżącego języka. Brak przypisania = zostaje logo motywu.
	 *
	 * @param mixed $logo_id
	 * @return mixed
	 */
	public function filter_custom_logo( $logo_id ) {
		// W adminie (Personalizacja, ustawienia motywu) musi być widoczne logo motywu,
		// inaczej edycja pokazywałaby wariant językowy zamiast oryginału.
		if ( is_admin() ) {
			return $logo_id;
		}

		$own = LanguageLogos::get_for_language( $this->language_manager->get_current_language()->code );

		return $own ?: $logo_id;
	}

	public function register_shortcodes(): void {
		$this->switcher->register_shortcode();
	}

	public function enqueue_switcher_style(): void {
		$this->switcher->enqueue_style();
	}

	public function get_switcher(): LanguageSwitcher {
		return $this->switcher;
	}
}
