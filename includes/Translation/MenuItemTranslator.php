<?php

namespace TapLang\Translation;

use TapLang\Core\ContentCloner;

defined( 'ABSPATH' ) || exit;

/**
 * Tłumaczy teksty pozycji menu (post typu nav_menu_item): etykietę nawigacji,
 * opis i atrybut title. Analogicznie do TermTranslator — bez ACF/bloków.
 */
class MenuItemTranslator {

	/** pole odpowiedzi => kolumna posta */
	private const FIELDS = [
		'title'       => 'post_title',
		'description' => 'post_content',
		'attr_title'  => 'post_excerpt',
	];

	public function __construct( private readonly TranslationService $translation_service ) {}

	/**
	 * @param bool $persist Gdy false — zwraca tłumaczenia bez zapisu (tryb inline w nav-menus.php).
	 * @return array<string,string> pole => przetłumaczona wartość
	 */
	public function translate_item( int $item_id, string $src, string $tgt, bool $persist = true, ?int $source_item_id = null ): array {
		$source = get_post( $source_item_id ?: $item_id );

		if ( ! $source instanceof \WP_Post || 'nav_menu_item' !== $source->post_type ) {
			return [];
		}

		$summary = [];
		$update  = [];

		foreach ( self::FIELDS as $key => $column ) {
			$value = (string) $source->{$column};

			// Pusta etykieta = WP renderuje tytuł celu, który jest już przemapowany
			// na tłumaczenie — nie ma czego tłumaczyć.
			if ( '' === trim( $value ) ) {
				continue;
			}

			$result = $this->translation_service->translate( $value, $src, $tgt );
			if ( $result->success ) {
				$update[ $column ] = $result->translated_text;
				$summary[ $key ]   = $result->translated_text;
			}
		}

		if ( $persist && ! empty( $update ) ) {
			wp_update_post( ContentCloner::slash( array_merge( [ 'ID' => $item_id ], $update ) ) ); // wp_update_post() robi wp_unslash()
		}

		return $summary;
	}

	/**
	 * Tłumaczy wszystkie pozycje menu (używane przy klonowaniu z auto-translate).
	 *
	 * @return array<int,array<string,string>> item_id => podsumowanie
	 */
	public function translate_menu( int $menu_id, string $src, string $tgt ): array {
		$items = wp_get_nav_menu_items( $menu_id, [ 'orderby' => 'menu_order' ] );

		if ( ! is_array( $items ) ) {
			return [];
		}

		$summary = [];
		foreach ( $items as $item ) {
			$result = $this->translate_item( (int) $item->ID, $src, $tgt );
			if ( ! empty( $result ) ) {
				$summary[ (int) $item->ID ] = $result;
			}
		}

		return $summary;
	}
}
