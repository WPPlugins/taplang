<?php

namespace TapLang\Core;

use TapLang\Admin\AdminController;
use TapLang\Frontend\FrontendController;
use TapLang\Frontend\LanguageDetector;
use TapLang\Frontend\LocaleFilter;
use TapLang\Frontend\UrlRouter;
use TapLang\Frontend\RewriteGuard;
use TapLang\REST\TranslationEndpoint;
use TapLang\REST\RelationsEndpoint;
use TapLang\Integrations\GutenbergIntegration;
use TapLang\Integrations\IntegrationRegistry;
use TapLang\Integrations\MenuIntegration;

defined( 'ABSPATH' ) || exit;

class Plugin {

	private static ?self $instance = null;
	private Loader $loader;
	private LanguageManager $language_manager;

	private function __construct() {
		$this->loader           = new Loader();
		$this->language_manager = new LanguageManager();
	}

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function run(): void {
		// Integracje rejestrują się pierwsze i od razu (własny Loader): ich filtry, np.
		// taplang_enabled_post_types z Cf7Integration, muszą działać przy każdym odczycie
		// listy typów treści — Loader zwykłych hooków rejestruje je dopiero na końcu.
		$this->define_integration_hooks();
		$this->define_admin_hooks();
		$this->define_frontend_hooks();
		$this->define_inplace_hooks();
		$this->define_permalink_hooks();
		$this->define_rest_hooks();
		$this->loader->run();
	}

	private function define_admin_hooks(): void {
		if ( ! is_admin() ) {
			return;
		}

		$admin = new AdminController( $this->language_manager );
		$this->loader->add_action( 'admin_menu', $admin, 'register_menu_pages' );
		$this->loader->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_assets' );
		$this->loader->add_action( 'admin_footer', $admin, 'render_create_translation_modal' );
		$this->loader->add_action( 'admin_init', $admin, 'handle_onboarding_redirect' );
		$this->loader->add_action( 'admin_init', $admin, 'register_settings' );
		$this->loader->add_action( 'load-post.php', $this, 'handle_load_post_screen' );
		$this->loader->add_action( 'wp_ajax_taplang_clone_post', $admin, 'handle_ajax_clone' );
		$this->loader->add_action( 'wp_ajax_taplang_translate_fields', $admin, 'handle_ajax_translate_fields' );
		$this->loader->add_action( 'save_post', $admin, 'handle_save_post_language' );
		$this->loader->add_action( 'admin_post_taplang_add_language', $admin, 'handle_add_language' );
		$this->loader->add_action( 'admin_post_taplang_remove_language', $admin, 'handle_remove_language' );
		$this->loader->add_action( 'admin_post_taplang_set_default_language', $admin, 'handle_set_default_language' );
		$this->loader->add_action( 'admin_post_taplang_toggle_language_public', $admin, 'handle_toggle_language_public' );
		$this->loader->add_action( 'admin_post_taplang_save_logos', $admin, 'handle_save_logos' );
		$this->loader->add_action( 'admin_bar_menu', $admin, 'add_admin_bar_nodes', 100 );
		$this->loader->add_action( 'wp_dashboard_setup', $admin->get_dashboard_widget(), 'register' );

		$columns = $admin->get_post_list_columns();
		$bulk    = $admin->get_bulk_translate_controller();
		$this->loader->add_action( 'restrict_manage_posts', $columns, 'render_language_filter', 10, 1 );
		$this->loader->add_action( 'pre_get_posts',         $columns, 'filter_admin_query_by_language' );
		$this->loader->add_action( 'admin_notices',         $bulk, 'show_admin_notice' );

		$meta_box = $admin->get_meta_box_controller();
		$this->loader->add_action( 'add_meta_boxes', $meta_box, 'register_meta_boxes' );

		$changes_meta_box = $admin->get_changes_meta_box_controller();
		$this->loader->add_action( 'wp_ajax_taplang_mark_synced', $changes_meta_box, 'handle_mark_synced' );
		$this->loader->add_action( 'wp_ajax_taplang_sync_template', $changes_meta_box, 'handle_sync_template' );

		// Tłumaczenie taksonomii — kolumna na liście termów + pola na ekranie termu
		$tax_columns    = new \TapLang\Admin\TaxonomyListColumns( $this->language_manager );
		$tax_controller = new \TapLang\Admin\TaxonomyTranslationController( $this->language_manager );

		// Hooki nazwane od typu treści i taksonomii — dopiero na admin_init, gdy istnieją już
		// typy rejestrowane na init (produkty WooCommerce, CPT motywu).
		$type_hooks = new \TapLang\Admin\PostTypeAdminHooks( $columns, $bulk, $tax_columns, $tax_controller );
		$this->loader->add_action( 'admin_init', $type_hooks, 'register', 1 );
		$this->loader->add_action( 'created_term', $tax_controller, 'handle_save_term_language', 10, 3 );
		$this->loader->add_action( 'edited_term', $tax_controller, 'handle_save_term_language', 10, 3 );
		$this->loader->add_action( 'wp_ajax_taplang_clone_term', $tax_controller, 'handle_ajax_clone_term' );
		$this->loader->add_action( 'wp_ajax_taplang_translate_term', $tax_controller, 'handle_ajax_translate_term' );

		// Tłumaczenie menu — panel na nav-menus.php + przyciski przy pozycjach
		$menu_controller = new \TapLang\Admin\MenuTranslationController( $this->language_manager );
		$this->loader->add_action( 'admin_notices', $menu_controller, 'render_menu_panel' );
		$this->loader->add_action( 'wp_nav_menu_item_custom_fields', $menu_controller, 'render_item_field', 10, 4 );
		$this->loader->add_action( 'wp_update_nav_menu', $menu_controller, 'handle_save_menu_language' );
		$this->loader->add_action( 'wp_delete_nav_menu', $menu_controller, 'handle_delete_menu' );
		$this->loader->add_action( 'wp_ajax_taplang_clone_menu', $menu_controller, 'handle_ajax_clone_menu' );
		$this->loader->add_action( 'wp_ajax_taplang_translate_menu_item', $menu_controller, 'handle_ajax_translate_menu_item' );

		$strings_page = $admin->get_strings_page();
		$this->loader->add_action( 'admin_post_taplang_scan_strings',        $strings_page, 'handle_scan' );
		$this->loader->add_action( 'admin_post_taplang_save_strings',        $strings_page, 'handle_save' );
		$this->loader->add_action( 'wp_ajax_taplang_translate_string',       $strings_page, 'handle_ajax_translate' );
		$this->loader->add_action( 'wp_ajax_taplang_translate_strings_batch', $strings_page, 'handle_ajax_translate_batch' );
		$this->loader->add_action( 'admin_post_taplang_add_option_key',      $strings_page, 'handle_add_option_key' );
		$this->loader->add_action( 'admin_post_taplang_remove_option_key',   $strings_page, 'handle_remove_option_key' );
		$this->loader->add_action( 'admin_post_taplang_collect_options',     $strings_page, 'handle_collect_options' );
		$this->loader->add_action( 'wp_ajax_taplang_search_options',         $strings_page, 'handle_ajax_search_options' );

		$integrations_page = $admin->get_integrations_page();
		$this->loader->add_action( 'admin_post_taplang_save_integrations', $integrations_page, 'handle_save' );

		$bulk_page = $admin->get_bulk_translate_page();
		$this->loader->add_action( 'wp_ajax_taplang_enqueue_all',            $bulk_page, 'handle_enqueue_all' );
		$this->loader->add_action( 'wp_ajax_taplang_process_queue_now',      $bulk_page, 'handle_process_now' );
		$this->loader->add_action( 'wp_ajax_taplang_queue_clear_finished',   $bulk_page, 'handle_clear_finished' );
		$this->loader->add_action( 'wp_ajax_taplang_queue_requeue_failed',   $bulk_page, 'handle_requeue_failed' );
		$this->loader->add_action( 'wp_ajax_taplang_queue_status',           $bulk_page, 'handle_status' );
	}

	/**
	 * Integracje z wtyczkami third-party (Elementor, SEO, formularze…).
	 * Rejestr sam pomija te, których wtyczka nie jest aktywna, oraz te wyłączone
	 * przez użytkownika na ekranie "Integracje".
	 */
	private function define_integration_hooks(): void {
		// Osobny Loader, uruchamiany od razu — w przeciwieństwie do $this->loader
		// (buforowany, run() na końcu), integracje muszą mieć swoje filtry AKTYWNE
		// w WP zanim define_admin_hooks() zdąży je odpytać.
		$loader = new Loader();
		IntegrationRegistry::instance()->register_all( $loader );
		$loader->run();
	}

	private function define_frontend_hooks(): void {
		$frontend = new FrontendController( $this->language_manager );
		$this->loader->add_action( 'wp_head', $frontend, 'output_hreflang_tags' );
		$this->loader->add_action( 'pre_get_posts', $frontend, 'filter_query_by_language' );
		$this->loader->add_filter( 'get_terms_args', $frontend, 'filter_terms_by_language', 10, 2 );
		$this->loader->add_action( 'template_redirect', $frontend, 'block_hidden_language' );
		$this->loader->add_filter( 'theme_mod_custom_logo', $frontend, 'filter_custom_logo' );

		// Mapa witryny rdzenia bez języków niepublicznych; wtyczki SEO podpinają się w swoich integracjach.
		$sitemap = new \TapLang\Frontend\HiddenLanguageSitemap( $this->language_manager );
		$this->loader->add_filter( 'wp_sitemaps_posts_query_args', $sitemap, 'filter_core_query_args' );
		$this->loader->add_filter( 'wp_sitemaps_taxonomies_query_args', $sitemap, 'filter_core_query_args' );
		$this->loader->add_action( 'init', $frontend, 'register_shortcodes' );
		$this->loader->add_action( 'wp_enqueue_scripts', $frontend, 'enqueue_switcher_style' );

		// Locale zgodne z oglądanym językiem — steruje <html lang>, og:locale,
		// formatami dat i wyborem plików .mo motywu oraz pozostałych wtyczek.
		$locale_filter = new LocaleFilter( $this->language_manager );
		$this->loader->add_filter( 'locale', $locale_filter, 'filter_locale' );

		// URL routing — generowanie permalinków + rewrite rules + detekcja języka
		$url_router = new UrlRouter( $this->language_manager );
		$this->loader->add_filter( 'query_vars',            $url_router, 'add_query_vars' );
		$this->loader->add_action( 'generate_rewrite_rules', $url_router, 'register_rewrite_rules' );
		$this->loader->add_filter( 'post_link',             $url_router, 'modify_permalink', 10, 2 );
		$this->loader->add_filter( 'page_link',             $url_router, 'modify_permalink', 10, 2 );
		$this->loader->add_filter( 'post_type_link',        $url_router, 'modify_permalink', 10, 2 );
		$this->loader->add_filter( 'term_link',             $url_router, 'modify_term_link', 10, 3 );
		$this->loader->add_filter( 'request',               $url_router, 'fix_language_route' );
		$this->loader->add_filter( 'redirect_canonical',    $url_router, 'fix_front_page_canonical', 10, 2 );
		$this->loader->add_filter( 'home_url',              $url_router, 'filter_home_url', 10, 4 );

		// Auto-detekcja języka gościa (Accept-Language + cookie) — musi zdążyć przed
		// resztą template_redirect (m.in. block_hidden_language, priorytet domyślny 10).
		$language_detector = new LanguageDetector( $this->language_manager, $url_router );
		$this->loader->add_action( 'template_redirect', $language_detector, 'maybe_redirect', 1 );

		// Flush rewrite rules gdy zmieni się struktura URL
		add_action( 'update_option_taplang_url_structure', static function (): void {
			flush_rewrite_rules();
		} );

		// Strażnik reguł rewrite: flushuje leniwie po dodaniu/usunięciu języka
		// (flaga taplang_rewrite_flush_needed) i samonaprawia instalacje, w których
		// reguła dla aktywnego języka nigdy nie powstała.
		$rewrite_guard = new RewriteGuard( $this->language_manager );
		$this->loader->add_action( 'wp_loaded', $rewrite_guard, 'maybe_flush' );

		// Tłumaczenie stringów motywu/wtyczek (gettext). Na `init` znamy już bieżący język
		// (detekcja z URL-a nie wymaga query varów), a większość tekstów motywu leci później.
		$strings = new \TapLang\Strings\StringTranslator( $this->language_manager );
		$this->loader->add_action( 'init', $strings, 'maybe_hook', 5 );
		$this->loader->add_action( 'shutdown', $this, 'handle_flush_string_registry' );

		// Integracje edytorów
		$gutenberg = new GutenbergIntegration( $this->language_manager );
		$this->loader->add_action( 'init', $gutenberg, 'register_post_meta' );
		$this->loader->add_action( 'enqueue_block_editor_assets', $gutenberg, 'enqueue_editor_assets' );

		// Bloki przełącznika języków dla motywów blokowych (samodzielny i w bloku Nawigacja)
		$switcher_blocks = new \TapLang\Frontend\LanguageSwitcherBlocks( $frontend->get_switcher() );
		$this->loader->add_action( 'init', $switcher_blocks, 'register' );
		$this->loader->add_action( 'enqueue_block_editor_assets', $switcher_blocks, 'localize_editor_data' );
		$this->loader->add_action( 'enqueue_block_assets', $switcher_blocks, 'enqueue_editor_preview_style' );

		// Menu locations per language + nav menu language switcher
		$menu = new MenuIntegration( $this->language_manager, $frontend->get_switcher(), $url_router );
		$this->loader->add_action( 'after_setup_theme',   $menu, 'register_language_menu_locations', 20 );
		// Motywy rejestrujące lokalizacje dopiero na 'init' (np. green-leaf-wp) nie mają
		// jeszcze żadnych lokalizacji w momencie 'after_setup_theme' — powtarzamy późno.
		$this->loader->add_action( 'init',                $menu, 'register_language_menu_locations', 99 );
		$this->loader->add_action( 'init',                $menu, 'register_switcher_post_type' );
		$this->loader->add_action( 'init',                $menu, 'ensure_switcher_post' );
		$this->loader->add_filter( 'wp_nav_menu_args',    $menu, 'filter_nav_menu_args' );
		$this->loader->add_filter( 'wp_nav_menu_objects', $menu, 'inject_switcher_children', 10, 2 );

		// Śledzenie zmian: oryginał -> "do aktualizacji" na tłumaczeniach; tłumaczenie -> synchronizacja
		// (analogiczna synchronizacja dla ACF, które zapisuje pola poza tym hookiem,
		// żyje w Integrations\Acf\AcfIntegration — obie wołają TranslationStateSync)
		$this->loader->add_action( 'post_updated', $this, 'handle_post_updated', 10, 3 );
		$this->loader->add_action( 'before_delete_post', $this, 'handle_before_delete_post' );
		$this->loader->add_action( 'delete_term', $this, 'handle_delete_term' );
		// Priorytet 1 — musi wykonać się przed rdzeniowym _reset_front_page_settings_for_post()
		// (podpiętym pod oba te hooki w wp-includes/default-filters.php na priorytecie 10),
		// inaczej ten sam filtr fałszywie uruchamia jego czyszczenie page_on_front/show_on_front.
		$this->loader->add_action( 'wp_trash_post',      $this, 'remove_front_page_filter', 1 );
		$this->loader->add_action( 'before_delete_post', $this, 'remove_front_page_filter', 1 );

		// Kolejka tłumaczeń masowych
		$this->loader->add_filter( 'cron_schedules', $this, 'register_cron_interval' );
		$this->loader->add_action( 'taplang_process_queue', $this, 'handle_process_queue' );

		// Strona główna per język — is_front_page() i logika oparta na page_on_front
		// (rdzeń WP, motyw, inne wtyczki) mają rozpoznawać tłumaczenie strony głównej
		// jako pełnoprawny odpowiednik oryginału pod jej językowym URL-em.
		$this->loader->add_action( 'wp', $this, 'handle_front_page_context' );
		// Po UrlRouter::fix_language_route (10), które dopiero ustala stronę z adresu.
		$this->loader->add_filter( 'request', $this, 'handle_posts_page_context', 20 );
	}

	public function handle_load_post_screen(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko odczyt ID edytowanego posta
		$post_id = absint( wp_unslash( $_GET['post'] ?? 0 ) );
		FrontPageContext::filter_for_request( $post_id );
	}

	/**
	 * Jeden zapis zebranych stringów na koniec żądania — w trakcie żądania rejestr
	 * trzyma je wyłącznie w pamięci, żeby filtr `gettext` nie dotykał bazy.
	 */
	public function handle_flush_string_registry(): void {
		\TapLang\Strings\StringRegistry::flush();
	}

	public function handle_front_page_context(): void {
		FrontPageContext::filter_for_request( (int) get_queried_object_id() );
	}

	/**
	 * @param array<string,mixed> $query_vars
	 * @return array<string,mixed>
	 */
	public function handle_posts_page_context( array $query_vars ): array {
		FrontPageContext::filter_posts_page_for_query( $query_vars );
		return $query_vars;
	}

	public function handle_post_updated( int $post_id, \WP_Post $post_after, \WP_Post $post_before ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'auto-draft' === $post_after->post_status ) {
			return;
		}

		( new TranslationStateSync() )->sync( $post_id );
	}

	/**
	 * FrontPageContext mógł na czas tego żądania podmienić page_on_front na ID
	 * usuwanego posta (żeby edytor/front rozpoznawały tłumaczenie jako front page).
	 * Zdejmujemy ten filtr PRZED rdzeniowym _reset_front_page_settings_for_post()
	 * (wp-includes/default-filters.php, priorytet 10 na 'wp_trash_post' i
	 * 'before_delete_post'), żeby ono widziało prawdziwą, zapisaną wartość opcji —
	 * inaczej usunięcie/przeniesienie do kosza samego tłumaczenia kasowałoby realne
	 * ustawienia Czytania (show_on_front/page_on_front) całej witryny.
	 */
	public function remove_front_page_filter(): void {
		remove_all_filters( 'pre_option_page_on_front' );
	}

	/** Usunięty term przestaje być tłumaczeniem — bez tego relacja zostawała w grupie. */
	public function handle_delete_term( int $term_id ): void {
		( new TaxonomyRelationManager() )->unlink_term( $term_id );
	}

	public function handle_before_delete_post( int $post_id ): void {
		// Rewizje i autozapisy nie mają własnych tłumaczeń, a delete_post_meta() dla ID
		// rewizji kasuje meta posta NADRZĘDNEGO — usunięcie autozapisu (Elementor robi to
		// przy każdym zapisie) odłączało tłumaczenie od oryginału.
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		( new PostRelationManager() )->unlink_post( $post_id );
		\TapLang\Database\SyncStateTable::delete_by_translation( $post_id );
	}

	/** @param array<string,array<string,mixed>> $schedules
	 *  @return array<string,array<string,mixed>> */
	public function register_cron_interval( array $schedules ): array {
		$schedules['taplang_five_minutes'] = [
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 minutes (TapLang)', 'taplang' ),
		];
		return $schedules;
	}

	public function handle_process_queue(): void {
		( new TranslationQueue() )->process_batch( (int) apply_filters( 'taplang_queue_batch_size', 5 ) );
	}

	/**
	 * Tłumaczenia w miejscu (jeden obiekt, tłumaczenia w meta) — dla typów zgłoszonych
	 * przez integracje, np. produktów WooCommerce.
	 */
	private function define_inplace_hooks(): void {
		( new \TapLang\InPlace\Module( $this->language_manager ) )->register( $this->loader );
	}

	/**
	 * Przetłumaczone bazy adresów (Ustawienia → Bezpośrednie odnośniki): reguły, linki
	 * i przekierowanie. Po filtrach UrlRouter (10) i LinkLocalizer (20), które dodają prefiks języka.
	 */
	private function define_permalink_hooks(): void {
		$router = new \TapLang\Permalinks\PermalinkBaseRouter( $this->language_manager );
		$this->loader->add_action( 'generate_rewrite_rules', $router, 'register_rewrite_rules', 5 );
		$this->loader->add_filter( 'post_type_link', $router, 'filter_post_link', 30, 2 );
		$this->loader->add_filter( 'term_link', $router, 'filter_term_link', 30, 3 );
		$this->loader->add_filter( 'post_type_archive_link', $router, 'filter_archive_link', 30, 2 );
		$this->loader->add_action( 'template_redirect', $router, 'redirect_to_translated_base', 3 );

		if ( is_admin() ) {
			$settings = new \TapLang\Permalinks\Admin\PermalinkBasesSettings( $this->language_manager );
			$this->loader->add_action( 'load-options-permalink.php', $settings, 'on_load' );
			$this->loader->add_action( 'wp_ajax_taplang_translate_permalink_base', $settings, 'handle_translate' );
		}
	}

	private function define_rest_hooks(): void {
		$translation = new TranslationEndpoint( $this->language_manager );
		$relations   = new RelationsEndpoint( $this->language_manager );
		$this->loader->add_action( 'rest_api_init', $translation, 'register_routes' );
		$this->loader->add_action( 'rest_api_init', $relations, 'register_routes' );
	}

	public function get_language_manager(): LanguageManager {
		return $this->language_manager;
	}
}
