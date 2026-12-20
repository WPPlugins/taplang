<?php

namespace TapLang\Admin;

use TapLang\Admin\Onboarding\OnboardingController;
use TapLang\Core\ContentCloner;
use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;
use TapLang\Core\TranslationStatusService;
use TapLang\Helpers\SecurityHelper;
use TapLang\Translation\Providers\NullProvider;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

class AdminController {

	private OnboardingController $onboarding;
	private PostListColumns $post_list_columns;
	private MetaBoxController $meta_box;
	private ChangesMetaBoxController $changes_meta_box;
	private SettingsPage $settings_page;
	private BulkTranslateController $bulk_translate_controller;
	private BulkTranslatePage $bulk_translate_page;
	private StringsPage $strings_page;
	private IntegrationsPage $integrations_page;
	private TranslationStatusService $status_service;
	private OverviewPage $overview_page;
	private DashboardWidget $dashboard_widget;

	public function __construct( private readonly LanguageManager $language_manager ) {
		$this->onboarding                = new OnboardingController( $language_manager );
		$this->post_list_columns         = new PostListColumns( $language_manager );
		$this->meta_box                  = new MetaBoxController( $language_manager );
		$this->changes_meta_box          = new ChangesMetaBoxController();
		$this->settings_page             = new SettingsPage( $language_manager );
		$this->bulk_translate_controller = new BulkTranslateController( $language_manager );
		$this->bulk_translate_page       = new BulkTranslatePage( $language_manager );
		$this->strings_page              = new StringsPage( $language_manager );
		$this->integrations_page         = new IntegrationsPage();
		$this->status_service            = new TranslationStatusService( $language_manager );
		$this->overview_page             = new OverviewPage( $this->status_service );
		$this->dashboard_widget          = new DashboardWidget( $this->status_service );
	}

	public function get_integrations_page(): IntegrationsPage {
		return $this->integrations_page;
	}

	public function register_menu_pages(): void {
		add_menu_page(
			__( 'TapLang', 'taplang' ),
			__( 'TapLang', 'taplang' ),
			'manage_options',
			OverviewPage::SLUG,
			[ $this->overview_page, 'render' ],
			'dashicons-translation',
			80
		);

		add_submenu_page(
			OverviewPage::SLUG,
			__( 'Overview', 'taplang' ),
			__( 'Overview', 'taplang' ),
			'manage_options',
			OverviewPage::SLUG,
			[ $this->overview_page, 'render' ]
		);

		add_submenu_page(
			'taplang',
			__( 'Settings', 'taplang' ),
			__( 'Settings', 'taplang' ),
			'manage_options',
			SettingsPage::SLUG,
			[ $this->settings_page, 'render' ]
		);

		add_submenu_page(
			'taplang',
			__( 'Bulk Translate', 'taplang' ),
			__( 'Bulk Translate', 'taplang' ),
			'manage_options',
			'taplang-bulk',
			[ $this->bulk_translate_page, 'render' ]
		);

		add_submenu_page(
			'taplang',
			__( 'String Translations', 'taplang' ),
			__( 'String Translations', 'taplang' ),
			'manage_options',
			'taplang-strings',
			[ $this->strings_page, 'render' ]
		);

		add_submenu_page(
			'taplang',
			__( 'Integrations', 'taplang' ),
			__( 'Integrations', 'taplang' ),
			'manage_options',
			'taplang-integrations',
			[ $this->integrations_page, 'render' ]
		);

		$onboarding_hook = add_submenu_page(
			null,
			__( 'TapLang – Setup', 'taplang' ),
			'',
			'manage_options',
			'taplang-onboarding',
			[ $this->onboarding, 'render_page' ]
		);

		// Strona bez pozycji w menu: rdzeń nie znajdzie jej tytułu i admin-header.php dostałby null.
		add_action(
			'load-' . $onboarding_hook,
			static function (): void {
				$GLOBALS['title'] = __( 'TapLang – Setup', 'taplang' );
			}
		);
	}

	public function enqueue_assets( string $hook ): void {
		/**
		 * Hooki adminowe wtyczek z własnym, niestandardowym ekranem edycji, na
		 * których ma działać klonowanie/tłumaczenie posta (np. CF7 —
		 * `toplevel_page_wpcf7`, ten sam hook obsługuje u niego i listę, i edycję).
		 * Pozwala integracji dołożyć się tutaj bez AdminController na stałe
		 * znającego każdą wtyczkę z osobna.
		 *
		 * @param string[] $hooks
		 */
		$post_translate_hooks = (array) apply_filters( 'taplang_post_translate_hooks', [] );

		$allowed_hooks = array_merge(
			[
				'toplevel_page_taplang',
				'taplang_page_taplang-settings',
				'taplang_page_taplang-bulk',
				'taplang_page_taplang-strings',
				'taplang_page_taplang-integrations',
				'admin_page_taplang-onboarding',
				'index.php',
				'edit.php',
				'post.php',
				'post-new.php',
				'edit-tags.php',
				'term.php',
				'nav-menus.php',
			],
			$post_translate_hooks
		);

		if ( ! in_array( $hook, $allowed_hooks, true ) ) {
			return;
		}

		// Kokpit: tylko style widżetu statusu tłumaczeń, który widzą wyłącznie administratorzy.
		if ( 'index.php' === $hook && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_style(
			'taplang-admin',
			TAPLANG_URL . 'assets/css/admin.css',
			[],
			TAPLANG_VERSION
		);

		if ( 'taplang_page_taplang-settings' === $hook ) {
			wp_enqueue_media();
			wp_enqueue_script(
				'taplang-settings-logo',
				TAPLANG_URL . 'assets/js/settings-logo.js',
				[ 'jquery' ],
				TAPLANG_VERSION,
				true
			);
			wp_localize_script( 'taplang-settings-logo', 'tapLangLogos', [
				'i18n' => [
					'selectTitle'  => __( 'Select a logo for this language', 'taplang' ),
					'selectButton' => __( 'Use this logo', 'taplang' ),
				],
			] );
		}

		if ( 'taplang_page_taplang-bulk' === $hook ) {
			wp_enqueue_script(
				'taplang-bulk-translate',
				TAPLANG_URL . 'assets/js/bulk-translate.js',
				[ 'jquery' ],
				TAPLANG_VERSION,
				true
			);
			wp_localize_script( 'taplang-bulk-translate', 'tapLangBulk', [
				'i18n' => [
					/* translators: 1: number of items processed, 2: number of items in the queue at the start */
					'progress'        => __( 'Processed %1$d of %2$d…', 'taplang' ),
					'finished'        => __( 'Queue emptied.', 'taplang' ),
					'stopped'         => __( 'Stopped at your request — the rest of the queue is waiting.', 'taplang' ),
					'apiLimit'        => __( 'Daily API limit reached — the queue is paused. Come back tomorrow or provide a MyMemory email in the settings.', 'taplang' ),
					'stalled'         => __( 'Nothing more can be processed right now — check the items with "failed" status.', 'taplang' ),
					/* translators: %d: number of failed items */
					'failedInfo'      => __( 'Failed: %d.', 'taplang' ),
					'error'           => __( 'Connection error. Please try again.', 'taplang' ),
					'enqueuing'       => __( 'Looking for missing translations…', 'taplang' ),
					/* translators: %d: number of jobs added to the translation queue */
					'queued'          => __( 'Added to the queue: %d. Click "Process now" or wait for WP-Cron.', 'taplang' ),
					'nothingQueued'   => __( 'Nothing to add — everything selected is already translated or waiting in the queue.', 'taplang' ),
					'nothingSelected' => __( 'Select at least one item to translate.', 'taplang' ),
				],
			] );
		}

		if ( 'taplang_page_taplang-strings' === $hook ) {
			wp_enqueue_script(
				'taplang-strings-translate',
				TAPLANG_URL . 'assets/js/strings-translate.js',
				[ 'jquery' ],
				TAPLANG_VERSION,
				true
			);
			wp_localize_script( 'taplang-strings-translate', 'tapLangStrings', [
				'i18n' => [
					/* translators: 1: number of strings processed, 2: number of strings selected */
					'progress'        => __( 'Translated %1$d of %2$d…', 'taplang' ),
					'finished'        => __( 'Done. Remember to click "Save translations" if you still make manual edits.', 'taplang' ),
					'stopped'         => __( 'Stopped — the translated strings have already been saved.', 'taplang' ),
					/* translators: %d: number of failed strings */
					'failedInfo'      => __( 'Failed: %d — check the messages next to the rows.', 'taplang' ),
					'error'           => __( 'Connection error. Please try again.', 'taplang' ),
					'translating'     => __( 'Translating…', 'taplang' ),
					'selectSomething' => __( 'Select some strings to translate first.', 'taplang' ),
					'leaveWarning'    => __( 'Translation is still in progress. Are you sure you want to leave the page?', 'taplang' ),
				],
			] );
		}

		if ( in_array( $hook, [ 'edit-tags.php', 'term.php' ], true ) ) {
			wp_enqueue_script(
				'taplang-taxonomy-translate',
				TAPLANG_URL . 'assets/js/taxonomy-translate.js',
				[ 'jquery' ],
				TAPLANG_VERSION,
				true
			);
			wp_localize_script( 'taplang-taxonomy-translate', 'tapLangData', $this->get_translate_script_data() );
		}

		if ( 'nav-menus.php' === $hook ) {
			wp_enqueue_script(
				'taplang-menu-translate',
				TAPLANG_URL . 'assets/js/menu-translate.js',
				[ 'jquery' ],
				TAPLANG_VERSION,
				true
			);
			wp_localize_script( 'taplang-menu-translate', 'tapLangData', $this->get_translate_script_data() );
		}

		if ( 'admin_page_taplang-onboarding' === $hook ) {
			wp_enqueue_style(
				'taplang-onboarding',
				TAPLANG_URL . 'assets/css/onboarding.css',
				[],
				TAPLANG_VERSION
			);
			wp_enqueue_script(
				'taplang-onboarding',
				TAPLANG_URL . 'assets/js/onboarding.js',
				[ 'jquery' ],
				TAPLANG_VERSION,
				true
			);
			wp_localize_script( 'taplang-onboarding', 'tapLangOnboarding', [
				'selectLanguageError' => __( 'Select at least one target language.', 'taplang' ),
			] );
		}

		// Ekrany z przyciskami „Utwórz” tłumaczenie (kolumna, metaboks, term, Przegląd, menu).
		if ( in_array( $hook, array_merge( [ 'toplevel_page_taplang', 'edit.php', 'post.php', 'post-new.php', 'edit-tags.php', 'term.php', 'nav-menus.php' ], $post_translate_hooks ), true ) ) {
			$this->enqueue_create_translation_script();
		}

		// Przegląd korzysta z tych samych skryptów co lista wpisów.
		if ( 'toplevel_page_taplang' === $hook ) {
			$this->enqueue_post_list_scripts();
		}

		if ( in_array( $hook, array_merge( [ 'edit.php', 'post.php', 'post-new.php' ], $post_translate_hooks ), true ) ) {
			$this->enqueue_post_list_scripts();

			if ( in_array( $hook, array_merge( [ 'post.php', 'post-new.php' ], $post_translate_hooks ), true ) ) {
				wp_enqueue_script(
					'taplang-changes-panel',
					TAPLANG_URL . 'assets/js/changes-panel.js',
					[ 'jquery', 'taplang-post-list', 'taplang-translate-runner' ],
					TAPLANG_VERSION,
					true
				);
			}

		}
	}

	/** Modal „Utwórz tłumaczenie” — obsługuje każdy przycisk `.taplang-create-btn`. */
	private function enqueue_create_translation_script(): void {
		wp_enqueue_script(
			'taplang-translate-runner',
			TAPLANG_URL . 'assets/js/translate-runner.js',
			[],
			TAPLANG_VERSION,
			true
		);
		wp_enqueue_script(
			'taplang-create-translation',
			TAPLANG_URL . 'assets/js/create-translation.js',
			[ 'jquery', 'taplang-translate-runner' ],
			TAPLANG_VERSION,
			true
		);
		wp_localize_script(
			'taplang-create-translation',
			'tapLangCreate',
			[
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'taplang_clone' ),
				'restUrl'      => rest_url(),
				'restNonce'    => wp_create_nonce( 'wp_rest' ),
				'chunkSize'    => (int) apply_filters( 'taplang_translate_chunk_size', 5 ),
				'canTranslate' => self::can_machine_translate(),
				'defaultLang'  => (string) get_option( 'taplang_default_language', '' ),
				'i18n'         => [
					/* translators: %s: language name */
					'title'               => __( 'Create translation: %s', 'taplang' ),
					'creating'            => __( 'Creating a copy…', 'taplang' ),
					'creatingTranslating' => __( 'Creating and translating…', 'taplang' ),
					/* translators: 1: number of fields translated, 2: total number of fields */
					'translatingCount'    => __( 'Translating… %1$d of %2$d fields', 'taplang' ),
					/* translators: 1: number of fields saved, 2: total number of fields */
					'partialSaved'        => __( 'The translation was created. Translated %1$d of %2$d fields — retry the rest or translate them in the editor.', 'taplang' ),
					'error'               => __( 'Error. Please try again.', 'taplang' ),
				],
			]
		);
	}

	/** Provider „Ręcznie” (NullProvider) tylko kopiuje — nie ma czym tłumaczyć. */
	private static function can_machine_translate(): bool {
		return ! ( ( new TranslationService() )->get_provider() instanceof NullProvider );
	}

	/** admin_footer: modal jest potrzebny tylko tam, gdzie załadował się jego skrypt. */
	public function render_create_translation_modal(): void {
		if ( ! wp_script_is( 'taplang-create-translation', 'enqueued' ) ) {
			return;
		}

		$taplang_can_translate = self::can_machine_translate();
		include TAPLANG_DIR . 'templates/admin/create-translation-modal.php';
	}

	/**
	 * Tłumaczenie z edytora („Przetłumacz całą stronę”, tytuł) — używane też
	 * na liście wpisów i na stronie Przeglądu.
	 */
	private function enqueue_post_list_scripts(): void {
		wp_enqueue_script(
			'taplang-translate-runner',
			TAPLANG_URL . 'assets/js/translate-runner.js',
			[],
			TAPLANG_VERSION,
			true
		);
		wp_enqueue_script(
			'taplang-post-list',
			TAPLANG_URL . 'assets/js/post-list.js',
			[ 'jquery', 'taplang-translate-runner' ],
			TAPLANG_VERSION,
			true
		);
		wp_localize_script(
			'taplang-post-list',
			'tapLangData',
			[
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'taplang_clone' ),
				'restUrl'   => rest_url(),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'chunkSize' => (int) apply_filters( 'taplang_translate_chunk_size', 5 ),
				'i18n'      => [
					'translating'      => __( 'Translating...', 'taplang' ),
					'error'            => __( 'Error. Please try again.', 'taplang' ),
					'translateTitle'   => __( 'Translate title', 'taplang' ),
					/* translators: 1: number of fields translated, 2: total number of fields */
					'translatingCount' => __( 'Translating… %1$d of %2$d fields', 'taplang' ),
					/* translators: 1: number of fields saved, 2: total number of fields */
					'partialSaved'     => __( 'Translated and saved %1$d of %2$d fields. The rest remain on the changes list.', 'taplang' ),
					/* translators: %1$d: number of fields to translate */
					'translatePageConfirm' => __( '%1$d fields from the original will be translated.', 'taplang' ),
				],
			]
		);
	}

	/**
	 * Shared data for the term and menu cloning/translation scripts.
	 *
	 * @return array<string,mixed>
	 */
	private function get_translate_script_data(): array {
		return [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'taplang_clone' ),
			'i18n'    => [
				'translating'      => __( 'Translating...', 'taplang' ),
				'translated'       => __( 'Translated', 'taplang' ),
				'retranslate'      => __( 'Translate again', 'taplang' ),
				'confirmOverwrite' => __( 'The existing content will be overwritten with a machine translation. Continue?', 'taplang' ),
				'error'            => __( 'Error. Please try again.', 'taplang' ),
			],
		];
	}

	public function handle_onboarding_redirect(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->onboarding->maybe_redirect();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce jest weryfikowany wewnątrz handle_step_submission()
		if ( isset( $_POST['taplang_onboarding_nonce'] ) ) {
			$this->onboarding->handle_step_submission();
		}

		$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) );
		if ( isset( $_GET['back'] ) && 'taplang-onboarding' === $page ) {
			check_admin_referer( 'taplang_onboarding_back' );
			$current = $this->onboarding->get_current_step();
			if ( $current > 1 ) {
				update_option( 'taplang_onboarding_step', $current - 1 );
				wp_safe_redirect( admin_url( 'admin.php?page=taplang-onboarding' ) );
				exit;
			}
		}
	}

	public function handle_ajax_clone(): void {
		check_ajax_referer( 'taplang_clone', 'nonce' );

		$post_id     = absint( wp_unslash( $_POST['post_id'] ?? 0 ) );
		$target_lang = sanitize_key( wp_unslash( $_POST['target_lang'] ?? '' ) );

		if ( ! $post_id || ! $target_lang ) {
			wp_send_json_error( [ 'message' => __( 'Invalid parameters.', 'taplang' ) ] );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'taplang' ) ] );
		}

		// Klonowanie z tłumaczenia (nie z oryginału) tworzyłoby nowy język jako
		// pochodną innego tłumaczenia zamiast oryginału — wymuś źródło.
		$source_post_id = (int) get_post_meta( $post_id, '_taplang_source_post_id', true );
		if ( $source_post_id && get_post( $source_post_id ) ) {
			$post_id = $source_post_id;
		}

		// Kopia powstaje z oryginału jako nowy szkic: potrzebna edycja oryginału
		// i prawo tworzenia wpisów jego typu.
		if ( ! SecurityHelper::can_clone_post( $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'taplang' ) ] );
		}

		// O tłumaczeniu decyduje wybór w modalu „Utwórz tłumaczenie”. Kopia w języku
		// domyślnym zostaje 1:1 — tłumaczenie na język źródłowy nie ma sensu.
		$to_default      = $target_lang === (string) get_option( 'taplang_default_language', '' );
		$auto_translate  = ! $to_default && ! empty( $_POST['auto_translate'] );
		$translate_terms = ! $to_default && ! empty( $_POST['translate_terms'] );
		$fields_to_translate = array_map(
			'sanitize_key',
			// Brak 'fields' w żądaniu = wszystko, co da się przetłumaczyć
			// (rdzeń + aktywni providerzy pól) — patrz PostTranslator::default_fields().
			(array) ( $_POST['fields'] ?? [] )
		);

		$relation_manager = new PostRelationManager();
		$translation      = new TranslationService();
		$cloner           = new ContentCloner( $relation_manager, $translation );

		$new_post_id = $cloner->clone_post( $post_id, $target_lang, $auto_translate, $fields_to_translate, $auto_translate || $translate_terms );

		if ( is_wp_error( $new_post_id ) ) {
			wp_send_json_error( [ 'message' => $new_post_id->get_error_message() ] );
		}

		wp_send_json_success( [
			'post_id'   => $new_post_id,
			'source_id' => $post_id,
			'edit_url'  => \TapLang\Helpers\LanguageHelper::get_edit_url( $new_post_id ),
			'message'   => __( 'The translation was created as a draft.', 'taplang' ),
		] );
	}

	public function add_admin_bar_nodes( \WP_Admin_Bar $bar ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$switcher = new AdminBarSwitcher( $this->language_manager );
		$switcher->add_nodes( $bar );
	}

	public function handle_add_language(): void {
		check_admin_referer( 'taplang_add_language', 'taplang_add_lang_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'taplang' ) );
		}

		$code       = sanitize_key( wp_unslash( $_POST['new_language_code'] ?? '' ) );
		$predefined = \TapLang\Core\Language::get_predefined();

		if ( $code && isset( $predefined[ $code ] ) ) {
			$lang_data = array_merge( $predefined[ $code ], [ 'code' => $code ] );
			$language  = \TapLang\Core\Language::from_array( $lang_data );
			$this->language_manager->add_language( $language );

			$menu = new \TapLang\Integrations\MenuIntegration(
				$this->language_manager,
				new \TapLang\Frontend\LanguageSwitcher( $this->language_manager ),
				new \TapLang\Frontend\UrlRouter( $this->language_manager )
			);
			// Lokalizacji {location}-{lang} celowo nie przypisujemy do menu języka
			// domyślnego — dopóki nie ma tłumaczenia menu, lokalizacja bazowa i tak
			// renderuje menu domyślne, a zasiane przypisanie blokowałoby podmianę
			// na sklonowane menu (MenuIntegration::filter_nav_menu_args()).
			$menu->register_single_language_locations( $code );
		}

		$this->redirect_to_settings();
	}

	public function handle_remove_language(): void {
		check_admin_referer( 'taplang_remove_lang' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'taplang' ) );
		}

		$code    = sanitize_key( wp_unslash( $_GET['lang'] ?? '' ) );
		$default = (string) get_option( 'taplang_default_language', '' );

		if ( $code && $code === $default ) {
			$this->redirect_to_settings( [ 'taplang_error' => 'cannot_remove_default' ] );
		}

		if ( $code ) {
			$this->language_manager->remove_language( $code );
		}

		$this->redirect_to_settings();
	}

	public function handle_set_default_language(): void {
		check_admin_referer( 'taplang_set_default' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'taplang' ) );
		}

		$code = sanitize_key( $_GET['lang'] ?? '' );

		if ( $code && $this->language_manager->get_language( $code ) ) {
			$this->language_manager->set_default_language( $code );
			// Język domyślny jest bezprefiksowy, więc zmiana przestawia prefiksy
			// wszystkich pozostałych języków — reguły muszą się przebudować.
			flush_rewrite_rules();
		}

		$this->redirect_to_settings();
	}

	public function handle_save_logos(): void {
		check_admin_referer( 'taplang_save_logos' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'taplang' ) );
		}

		// Kod języka => ID załącznika. Klucze czyści i waliduje LanguageLogos::save() (sanitize_key,
		// sprawdzenie, że ID to załącznik).
		$logos = array_map( 'absint', wp_unslash( (array) ( $_POST['taplang_logos'] ?? [] ) ) );
		\TapLang\Frontend\LanguageLogos::save( $logos );

		$this->redirect_to_settings();
	}

	public function handle_toggle_language_public(): void {
		check_admin_referer( 'taplang_toggle_public' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'taplang' ) );
		}

		$code    = sanitize_key( wp_unslash( $_GET['lang'] ?? '' ) );
		$default = (string) get_option( 'taplang_default_language', '' );

		if ( $code && $code !== $default && $this->language_manager->get_language( $code ) ) {
			$this->language_manager->set_language_public(
				$code,
				! $this->language_manager->is_language_public( $code )
			);
		}

		$this->redirect_to_settings();
	}

	/** @param array<string,string|int> $args */
	private function redirect_to_settings( array $args = [ 'settings-updated' => 1 ] ): void {
		wp_safe_redirect( add_query_arg( array_merge( [ 'page' => SettingsPage::SLUG ], $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function handle_save_post_language( int $post_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! isset( $_POST['taplang_post_lang_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_key( $_POST['taplang_post_lang_nonce'] ), 'taplang_save_post_lang' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Język tłumaczenia jest ustalany raz przy tworzeniu klona i powiązany z
		// wierszem w tabeli relacji — nie wolno go nadpisywać przez ten select,
		// bo to rozjeżdża post z jego wpisem w PostRelationsTable.
		if ( get_post_meta( $post_id, '_taplang_source_post_id', true ) ) {
			return;
		}

		$lang = sanitize_key( wp_unslash( $_POST['taplang_post_language'] ?? '' ) );
		if ( $lang ) {
			update_post_meta( $post_id, '_taplang_language_code', $lang );
		}
	}

	public function handle_ajax_translate_fields(): void {
		check_ajax_referer( 'taplang_clone', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'taplang' ) ] );
		}

		$source_post_id = absint( wp_unslash( $_POST['post_id'] ?? 0 ) );
		$target_post_id = absint( wp_unslash( $_POST['target_post_id'] ?? 0 ) ) ?: $source_post_id;
		$source_lang    = sanitize_key( wp_unslash( $_POST['source_lang'] ?? '' ) );
		$target_lang    = sanitize_key( wp_unslash( $_POST['target_lang'] ?? '' ) );

		if ( ! $source_post_id || ! $target_post_id || ! $source_lang || ! $target_lang ) {
			wp_send_json_error( [ 'message' => __( 'Invalid parameters.', 'taplang' ) ] );
		}

		// Tekst źródła trafia do wpisu docelowego — źródło musi być czytelne dla wołającego.
		if ( ! current_user_can( 'edit_post', $target_post_id ) || ! get_post( $source_post_id ) || ! current_user_can( 'read_post', $source_post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'The post does not exist or you lack permission.', 'taplang' ) ] );
		}

		$translator = new \TapLang\Translation\PostTranslator( new TranslationService() );
		$summary    = $translator->translate_into( $source_post_id, $target_post_id, $source_lang, $target_lang );

		wp_send_json_success( [
			'fields' => $summary,
			'errors' => $translator->get_last_errors(),
		] );
	}

	public function register_settings(): void {
		register_setting( 'taplang_options', 'taplang_provider', [
			'type'              => 'string',
			'sanitize_callback' => static fn( $v ) => in_array( $v, [ 'mymemory', 'manual' ], true ) ? $v : 'mymemory',
			'default'           => 'mymemory',
		] );
		register_setting( 'taplang_options', 'taplang_mymemory_email', [
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_email',
			'default'           => '',
		] );
		register_setting( 'taplang_options', 'taplang_url_structure', [
			'type'              => 'string',
			'sanitize_callback' => static fn( $v ) => in_array( $v, [ 'directory', 'subdomain', 'parameter' ], true ) ? $v : 'directory',
			'default'           => 'directory',
		] );
		register_setting( 'taplang_options', 'taplang_strings_discovery', [
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		] );
		register_setting( 'taplang_options', 'taplang_enabled_post_types', [
			'type'              => 'array',
			'sanitize_callback' => static function ( $v ): array {
				$known = array_keys( get_post_types( [ 'public' => true ] ) );
				return array_values( array_intersect( (array) $v, $known ) );
			},
			'default'           => array_keys( get_post_types( [ 'public' => true ] ) ),
		] );
		register_setting( 'taplang_options', 'taplang_switcher_style', [
			'type'              => 'string',
			'sanitize_callback' => static fn( $v ) => in_array( $v, [ 'theme', 'plugin' ], true ) ? $v : 'theme',
			'default'           => 'theme',
		] );
		register_setting( 'taplang_options', 'taplang_switcher_show_flags', [
			'type'              => 'string',
			'sanitize_callback' => static fn( $v ) => in_array( $v, [ 'none', 'flag', 'flag_name', 'flag_code' ], true ) ? $v : 'flag_name',
			'default'           => 'flag_name',
		] );
		register_setting( 'taplang_options', 'taplang_auto_detect', [
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		] );
		register_setting( 'taplang_options', 'taplang_auto_detect_cookie_days', [
			'type'              => 'integer',
			'sanitize_callback' => static fn( $v ) => max( 1, (int) $v ),
			'default'           => 30,
		] );
		register_setting( 'taplang_options', 'taplang_remove_data_on_uninstall', [
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		] );
	}

	public function get_post_list_columns(): PostListColumns {
		return $this->post_list_columns;
	}

	public function get_dashboard_widget(): DashboardWidget {
		return $this->dashboard_widget;
	}

	public function get_meta_box_controller(): MetaBoxController {
		return $this->meta_box;
	}

	public function get_changes_meta_box_controller(): ChangesMetaBoxController {
		return $this->changes_meta_box;
	}

	public function get_bulk_translate_controller(): BulkTranslateController {
		return $this->bulk_translate_controller;
	}

	public function get_strings_page(): StringsPage {
		return $this->strings_page;
	}

	public function get_bulk_translate_page(): BulkTranslatePage {
		return $this->bulk_translate_page;
	}
}
