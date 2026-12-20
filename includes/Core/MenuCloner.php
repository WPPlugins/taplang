<?php

namespace TapLang\Core;

use TapLang\Integrations\MenuIntegration;
use TapLang\Translation\MenuItemTranslator;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

/**
 * Klonuje menu nawigacyjne do innego języka: kopiuje pozycje, przemapowuje ich
 * cele na istniejące tłumaczenia postów/termów i odtwarza hierarchię.
 */
class MenuCloner {

	/** Meta obsługiwane przez wp_update_nav_menu_item() lub własne wtyczki — nie kopiujemy ich ręcznie. */
	private const META_BLACKLIST = [
		'_menu_item_type',
		'_menu_item_menu_item_parent',
		'_menu_item_object_id',
		'_menu_item_object',
		'_menu_item_target',
		'_menu_item_classes',
		'_menu_item_xfn',
		'_menu_item_url',
		'_taplang_language_code',
		'_taplang_source_post_id',
	];

	public function __construct(
		private readonly TaxonomyRelationManager $relation_manager,
		private readonly PostRelationManager     $post_relation_manager,
		private readonly TranslationService      $translation_service,
	) {}

	public function clone_menu( int $menu_id, string $target_lang, bool $auto_translate = true ): int|\WP_Error {
		$source = wp_get_nav_menu_object( $menu_id );

		if ( ! $source instanceof \WP_Term ) {
			return new \WP_Error( 'invalid_menu', __( 'The menu does not exist.', 'taplang' ) );
		}

		if ( $this->relation_manager->translation_exists( $menu_id, $target_lang ) ) {
			return new \WP_Error( 'translation_exists', __( 'A translation of this menu already exists.', 'taplang' ) );
		}

		$source_lang = $this->relation_manager->get_term_language( $menu_id );
		if ( ! $source_lang ) {
			$source_lang = (string) get_option( 'taplang_default_language', 'en' );
		}

		if ( $source_lang === $target_lang ) {
			return new \WP_Error( 'same_language', __( 'The menu is already in this language.', 'taplang' ) );
		}

		// Nazwy menu muszą być unikalne — sufiks językowy zostaje na stałe.
		$new_menu_id = wp_create_nav_menu( $source->name . ' (' . strtoupper( $target_lang ) . ')' );

		if ( is_wp_error( $new_menu_id ) ) {
			return $new_menu_id;
		}

		$new_menu_id = (int) $new_menu_id;

		$this->relation_manager->link_terms( $menu_id, $source_lang, $new_menu_id, $target_lang );

		$this->copy_items( $menu_id, $new_menu_id, $target_lang );

		MenuIntegration::assign_menu_to_language_locations( $menu_id, $new_menu_id, $target_lang );

		if ( $auto_translate ) {
			( new MenuItemTranslator( $this->translation_service ) )->translate_menu( $new_menu_id, $source_lang, $target_lang );
		}

		return $new_menu_id;
	}

	/** Kopiuje pozycje w dwóch przebiegach: najpierw płasko, potem hierarchia. */
	private function copy_items( int $source_menu_id, int $new_menu_id, string $target_lang ): void {
		$items = wp_get_nav_menu_items( $source_menu_id, [ 'orderby' => 'menu_order' ] );

		if ( ! is_array( $items ) || empty( $items ) ) {
			return;
		}

		$id_map = [];

		foreach ( $items as $item ) {
			$new_item_id = wp_update_nav_menu_item( $new_menu_id, 0, [
				'menu-item-title'       => $item->title,
				'menu-item-description' => $item->description,
				'menu-item-attr-title'  => $item->attr_title,
				'menu-item-type'        => $item->type,
				'menu-item-object'      => $item->object,
				'menu-item-object-id'   => $this->map_object_id( $item, $target_lang ),
				'menu-item-url'         => $item->url,
				'menu-item-target'      => $item->target,
				'menu-item-classes'     => implode( ' ', (array) $item->classes ),
				'menu-item-xfn'         => $item->xfn,
				'menu-item-position'    => $item->menu_order,
				'menu-item-parent-id'   => 0,
				'menu-item-status'      => 'publish',
			] );

			if ( is_wp_error( $new_item_id ) || ! $new_item_id ) {
				continue;
			}

			$new_item_id                = (int) $new_item_id;
			$id_map[ (int) $item->ID ] = $new_item_id;

			$this->copy_item_meta( (int) $item->ID, $new_item_id );

			update_post_meta( $new_item_id, '_taplang_language_code', $target_lang );
			update_post_meta( $new_item_id, '_taplang_source_post_id', (int) $item->ID );
		}

		// Drugi przebieg — hierarchia. Nie polegamy na kolejności menu_order,
		// bo rodzic może wystąpić po dziecku po ręcznych przestawieniach.
		foreach ( $items as $item ) {
			$parent = (int) $item->menu_item_parent;

			if ( ! $parent || empty( $id_map[ $parent ] ) || empty( $id_map[ (int) $item->ID ] ) ) {
				continue;
			}

			wp_update_nav_menu_item( $new_menu_id, $id_map[ (int) $item->ID ], [
				'menu-item-parent-id' => $id_map[ $parent ],
				'menu-item-status'    => 'publish',
			] );
		}
	}

	/** Wskazuje na tłumaczenie celu, jeśli istnieje; w przeciwnym razie na oryginał. */
	private function map_object_id( object $item, string $target_lang ): int {
		$object_id = (int) $item->object_id;

		if ( 'post_type' === $item->type && 'taplang_switcher' !== $item->object ) {
			return $this->post_relation_manager->get_translation( $object_id, $target_lang ) ?? $object_id;
		}

		if ( 'taxonomy' === $item->type ) {
			return $this->relation_manager->get_translation( $object_id, $target_lang ) ?? $object_id;
		}

		return $object_id;
	}

	private function copy_item_meta( int $from_id, int $to_id ): void {
		$all_meta = get_post_meta( $from_id );

		if ( ! is_array( $all_meta ) ) {
			return;
		}

		foreach ( $all_meta as $meta_key => $values ) {
			if ( in_array( $meta_key, self::META_BLACKLIST, true ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				add_post_meta( $to_id, $meta_key, maybe_unserialize( $value ) );
			}
		}
	}
}
