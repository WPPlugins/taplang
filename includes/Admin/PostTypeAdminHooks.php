<?php

namespace TapLang\Admin;

use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Hooki ekranów list wpisów i termów, nazwane od typu treści / taksonomii
 * (`manage_{typ}_posts_columns`, `{taksonomia}_edit_form_fields` itd.).
 *
 * Rejestrowane na `admin_init`, a nie przy starcie wtyczki: na `plugins_loaded` istnieją
 * tylko wpisy i strony, więc każdy typ rejestrowany na `init` (produkty WooCommerce,
 * CPT motywu, ich taksonomie) zostawał bez kolumny „Tłumaczenia”, akcji masowych
 * i pól języka termu. `admin_init` działa też w admin-ajax.php (Quick Edit, dodawanie
 * termu), gdzie wiersz listy renderuje się ponownie.
 */
class PostTypeAdminHooks {

	private bool $registered = false;

	public function __construct(
		private readonly PostListColumns $columns,
		private readonly BulkTranslateController $bulk,
		private readonly TaxonomyListColumns $tax_columns,
		private readonly TaxonomyTranslationController $tax_controller
	) {}

	public function register(): void {
		if ( $this->registered ) {
			return;
		}
		$this->registered = true;

		$post_types = array_keys( LanguageHelper::get_enabled_post_types() );

		foreach ( $post_types as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", [ $this->columns, 'add_columns' ] );
			add_action( "manage_{$post_type}_posts_custom_column", [ $this->columns, 'render_column' ], 10, 2 );
			add_filter( "bulk_actions-edit-{$post_type}", [ $this->bulk, 'add_bulk_actions' ] );
			add_filter( "handle_bulk_actions-edit-{$post_type}", [ $this->bulk, 'handle_bulk_action' ], 10, 3 );
		}

		// Tłumaczenie taksonomii — kolumna na liście termów + pola na ekranie termu
		$taxonomy_slugs = [];
		foreach ( $post_types as $post_type ) {
			foreach ( get_object_taxonomies( $post_type, 'objects' ) as $tax_slug => $tax_object ) {
				// Taksonomie tłumaczone w miejscu mają własne pola (bez klonów termów).
				if ( $tax_object->show_ui && ! LanguageHelper::is_inplace_taxonomy( (string) $tax_slug ) ) {
					$taxonomy_slugs[ $tax_slug ] = true;
				}
			}
		}

		foreach ( array_keys( $taxonomy_slugs ) as $tax_slug ) {
			add_filter( "manage_edit-{$tax_slug}_columns", [ $this->tax_columns, 'add_columns' ] );
			add_filter( "manage_{$tax_slug}_custom_column", [ $this->tax_columns, 'render_column' ], 10, 3 );
			add_action( "{$tax_slug}_edit_form_fields", [ $this->tax_controller, 'render_edit_form_fields' ], 10, 2 );
			add_action( "{$tax_slug}_add_form_fields", [ $this->tax_controller, 'render_add_form_fields' ], 10, 1 );
		}
	}
}
