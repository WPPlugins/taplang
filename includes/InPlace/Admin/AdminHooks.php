<?php

namespace TapLang\InPlace\Admin;

use TapLang\Core\LanguageManager;
use TapLang\Helpers\LanguageHelper;
use TapLang\InPlace\LinkLocalizer;

defined( 'ABSPATH' ) || exit;

/**
 * Panel tłumaczeń, pola termów i kolumny dla typów tłumaczonych w miejscu.
 *
 * Rejestrowane na admin_init: lista typów pochodzi od integracji, a taksonomie
 * atrybutów WooCommerce (pa_*) istnieją dopiero po init.
 */
final class AdminHooks {

	private bool $registered = false;

	private PostTranslationsBox $box;

	private TermTranslationsFields $term_fields;

	private ListColumns $columns;

	private BulkActions $bulk;

	public function __construct( private readonly LanguageManager $languages, LinkLocalizer $links ) {
		$this->box         = new PostTranslationsBox( $languages, $links );
		$this->term_fields = new TermTranslationsFields( $languages, $links );
		$this->columns     = new ListColumns( $languages );
		$this->bulk        = new BulkActions( $languages );
	}

	/** admin_init (1) */
	public function register(): void {
		if ( $this->registered ) {
			return;
		}
		$this->registered = true;

		$post_types = LanguageHelper::get_inplace_post_types();
		$taxonomies = LanguageHelper::get_inplace_taxonomies();

		if ( empty( $post_types ) && empty( $taxonomies ) ) {
			return;
		}

		add_action( 'add_meta_boxes', [ $this->box, 'register_box' ], 40, 2 );
		add_action( 'save_post', [ $this->box, 'save' ], 20, 3 );

		foreach ( $post_types as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", [ $this->columns, 'add_column' ], 20 );
			add_action( "manage_{$post_type}_posts_custom_column", [ $this->columns, 'render_post_column' ], 10, 2 );
			add_filter( "bulk_actions-edit-{$post_type}", [ $this->bulk, 'add_actions' ] );
			add_filter( "handle_bulk_actions-edit-{$post_type}", [ $this->bulk, 'handle_posts' ], 10, 3 );
		}

		foreach ( $taxonomies as $taxonomy ) {
			add_action( "{$taxonomy}_edit_form_fields", [ $this->term_fields, 'render' ], 10, 2 );
			add_filter( "manage_edit-{$taxonomy}_columns", [ $this->columns, 'add_column' ], 20 );
			add_filter( "manage_{$taxonomy}_custom_column", [ $this->columns, 'render_term_column' ], 10, 3 );
			add_filter( "bulk_actions-edit-{$taxonomy}", [ $this->bulk, 'add_actions' ] );
			add_filter( "handle_bulk_actions-edit-{$taxonomy}", [ $this->bulk, 'handle_terms' ], 10, 3 );
		}
		add_action( 'admin_notices', [ $this->bulk, 'notice' ] );
		add_action( 'edited_term', [ $this->term_fields, 'save' ], 10, 3 );

		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
	}

	public function enqueue( $hook ): void {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php', 'term.php', 'edit.php', 'edit-tags.php' ], true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$relevant = LanguageHelper::is_inplace_post_type( (string) $screen->post_type ) && in_array( $hook, [ 'post.php', 'post-new.php', 'edit.php' ], true )
			|| LanguageHelper::is_inplace_taxonomy( (string) $screen->taxonomy );

		if ( ! $relevant ) {
			return;
		}

		// Style panelu siedzą w admin.css (ładowanym przez AdminController na tych ekranach).
		wp_enqueue_style( 'taplang-admin', TAPLANG_URL . 'assets/css/admin.css', [], TAPLANG_VERSION );

		wp_enqueue_script( 'taplang-inplace', TAPLANG_URL . 'assets/js/inplace-tabs.js', [ 'jquery', 'wp-api-fetch' ], TAPLANG_VERSION, true );
		wp_localize_script(
			'taplang-inplace',
			'tapLangInPlace',
			[
				'path' => '/taplang/v1/inplace/translate',
				'i18n' => [
					'translate'   => __( 'Translate automatically', 'taplang' ),
					'translating' => __( 'Translating…', 'taplang' ),
					'done'        => __( 'Done — review the text and click Update to save.', 'taplang' ),
					'partial'     => __( 'Some fields could not be translated and were left unchanged.', 'taplang' ),
					'failed'      => __( 'Automatic translation failed.', 'taplang' ),
					'overwrite'   => __( 'Replace the texts already entered in this tab with an automatic translation?', 'taplang' ),
				],
			]
		);
	}
}
