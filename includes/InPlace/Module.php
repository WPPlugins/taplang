<?php

namespace TapLang\InPlace;

use TapLang\Core\LanguageManager;
use TapLang\Core\Loader;
use TapLang\Frontend\UrlRouter;

defined( 'ABSPATH' ) || exit;

/**
 * Hooki mechanizmu tłumaczeń w miejscu. Same w sobie nic nie robią, dopóki żadna
 * integracja nie zgłosi typów przez `taplang_inplace_post_types` /
 * `taplang_inplace_taxonomies` — każdy callback najpierw sprawdza typ obiektu.
 */
final class Module {

	public function __construct( private readonly LanguageManager $languages ) {}

	public function register( Loader $loader ): void {
		$posts = new PostTextFilter();
		$loader->add_filter( 'the_title', $posts, 'filter_title', 1, 2 );
		$loader->add_filter( 'single_post_title', $posts, 'filter_single_post_title', 1, 2 );
		$loader->add_filter( 'get_the_excerpt', $posts, 'filter_excerpt', 1, 2 );
		$loader->add_filter( 'the_content', $posts, 'filter_content', 1 );

		$terms = new TermTextFilter();
		$loader->add_filter( 'get_term', $terms, 'filter_term', 10, 2 );
		$loader->add_filter( 'get_terms', $terms, 'filter_terms', 10, 1 );
		$loader->add_filter( 'get_object_terms', $terms, 'filter_terms', 10, 1 );

		// Adresy: po filtrach WooCommerce i UrlRouter (10).
		$links = new LinkLocalizer( $this->languages, new UrlRouter( $this->languages ) );
		$loader->add_filter( 'post_type_link', $links, 'filter_post_link', 20, 2 );
		$loader->add_filter( 'term_link', $links, 'filter_term_link', 20, 3 );
		$loader->add_filter( 'post_type_archive_link', $links, 'filter_archive_link', 20, 2 );

		// Slugi w żądaniu: po UrlRouter::fix_language_route (10); 301 przed redirect_canonical (10).
		$resolver = new RequestResolver();
		$loader->add_filter( 'request', $resolver, 'resolve_request', 20 );
		$loader->add_action( 'template_redirect', $resolver, 'redirect_to_localized', 2 );

		// Wyszukiwarka frontu także po tłumaczeniach (nazwa, opis, zajawka).
		$loader->add_filter( 'posts_search', new SearchFilter(), 'filter_search', 10, 2 );

		$alternates = new AlternateUrls( $this->languages, $links );
		$loader->add_filter( 'taplang_translation_urls', $alternates, 'filter_translation_urls', 10, 2 );
		$loader->add_filter( 'taplang_hreflang_urls', $alternates, 'filter_hreflang_urls', 10, 2 );

		$loader->add_action( 'rest_api_init', new RestController( $this->languages ), 'register_routes' );

		// Panel z zakładkami, pola termów, kolumny — gdy znane są już typy i taksonomie atrybutów.
		$loader->add_action( 'admin_init', new Admin\AdminHooks( $this->languages, $links ), 'register', 1 );

		$cleanup = new LegacyCleanup( $this->languages );
		$loader->add_action( 'admin_init', $cleanup, 'maybe_run', 20 );
		$loader->add_action( 'admin_notices', $cleanup, 'notice' );
	}
}
