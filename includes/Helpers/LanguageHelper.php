<?php

namespace TapLang\Helpers;

use TapLang\Core\Language;
use TapLang\Core\LanguageManager;
use TapLang\Core\Plugin;

defined( 'ABSPATH' ) || exit;

class LanguageHelper {

	public static function get_manager(): LanguageManager {
		return Plugin::get_instance()->get_language_manager();
	}

	/**
	 * Link edycji posta, który zawsze wymusza właściwy edytor (Classic/Gutenberg) —
	 * niezależnie od tego, czy postmeta "classic-editor-remember" jest aktualne.
	 * Decyzja opiera się na oryginale (source), jeśli $post_id jest tłumaczeniem,
	 * żeby wynik był spójny bez względu na historię tego konkretnego posta.
	 */
	public static function get_edit_url( int $post_id ): string {
		$edit_url = (string) get_edit_post_link( $post_id, 'raw' );

		$reference_id = (int) get_post_meta( $post_id, '_taplang_source_post_id', true ) ?: $post_id;

		if ( function_exists( 'use_block_editor_for_post' ) && ! use_block_editor_for_post( $reference_id ) ) {
			$edit_url = add_query_arg( 'classic-editor', '', $edit_url );
		}

		/**
		 * Pozwala integracjom nadpisać link edycji dla typów treści, które nie mają
		 * standardowego edytora `post.php` — get_edit_post_link() dla nich zwraca
		 * pusty string (np. wpcf7_contact_form, `public => false`, brak `show_ui`).
		 *
		 * @param string $edit_url
		 */
		return (string) apply_filters( 'taplang_edit_url', $edit_url, $post_id );
	}

	/**
	 * Publiczne post types, dla których TapLang ma być aktywny (kolumny, metaboksy, bulk).
	 * Brak opcji `taplang_enabled_post_types` w bazie = wszystkie włączone (kompatybilność wsteczna).
	 *
	 * @return array<string,\WP_Post_Type>
	 */
	public static function get_enabled_post_types(): array {
		$all = get_post_types( [ 'public' => true ], 'objects' );
		unset( $all['attachment'] );

		$enabled = get_option( 'taplang_enabled_post_types', null );

		$selected = is_array( $enabled ) ? array_intersect_key( $all, array_flip( $enabled ) ) : $all;

		/**
		 * Pozwala integracjom dołożyć typ treści spoza listy publicznych — np. CF7
		 * trzyma formularze w niepublicznym `wpcf7_contact_form`, którego
		 * get_post_types(['public' => true]) nigdy nie zwróci.
		 *
		 * Filtr działa PO przecięciu z ustawieniami, bo typ dołożony przez integrację
		 * nie figuruje na liście checkboxów i inaczej zostałby natychmiast odcięty.
		 *
		 * @param array<string,\WP_Post_Type> $selected
		 */
		$filtered = apply_filters( 'taplang_enabled_post_types', $selected );
		$filtered = is_array( $filtered ) ? $filtered : $selected;

		// Typy tłumaczone w miejscu nie należą do modelu klonów: bez metaboksu klonowania,
		// akcji masowych, kolejki i „Przeglądu”. Odejmowane po filtrze, żeby żadna
		// integracja nie dołożyła ich z powrotem.
		return array_diff_key( $filtered, array_flip( self::get_inplace_post_types() ) );
	}

	/** @var array{post_types:string[],taxonomies:string[]}|null */
	private static ?array $inplace_cache = null;

	/**
	 * Typy treści tłumaczone „w miejscu”: jeden obiekt, tłumaczenia w meta zamiast klonów
	 * (np. produkty WooCommerce — wspólna cena, stan i warianty dla wszystkich języków).
	 *
	 * @return string[]
	 */
	public static function get_inplace_post_types(): array {
		return self::inplace_lists()['post_types'];
	}

	/**
	 * Taksonomie tłumaczone „w miejscu” — nazwy, opisy i slugi termów w meta.
	 *
	 * @return string[]
	 */
	public static function get_inplace_taxonomies(): array {
		return self::inplace_lists()['taxonomies'];
	}

	public static function is_inplace_post_type( string $post_type ): bool {
		return '' !== $post_type && in_array( $post_type, self::get_inplace_post_types(), true );
	}

	public static function is_inplace_taxonomy( string $taxonomy ): bool {
		return '' !== $taxonomy && in_array( $taxonomy, self::get_inplace_taxonomies(), true );
	}

	/** Do testów i po zmianie listy integracji w trakcie żądania. */
	public static function reset_inplace_cache(): void {
		self::$inplace_cache = null;
	}

	/** @return array{post_types:string[],taxonomies:string[]} */
	private static function inplace_lists(): array {
		if ( null !== self::$inplace_cache ) {
			return self::$inplace_cache;
		}

		/**
		 * Typy treści tłumaczone w miejscu.
		 *
		 * @param string[] $post_types
		 */
		$post_types = array_values( array_unique( array_filter( (array) apply_filters( 'taplang_inplace_post_types', [] ), 'is_string' ) ) );

		/**
		 * Taksonomie tłumaczone w miejscu.
		 *
		 * @param string[] $taxonomies
		 */
		$taxonomies = array_values( array_unique( array_filter( (array) apply_filters( 'taplang_inplace_taxonomies', [] ), 'is_string' ) ) );

		$lists = [
			'post_types' => $post_types,
			'taxonomies' => $taxonomies,
		];

		// Przed init integracje mogą jeszcze nie znać pełnej listy (np. taksonomii atrybutów),
		// więc zapamiętujemy dopiero później.
		if ( did_action( 'init' ) ) {
			self::$inplace_cache = $lists;
		}

		return $lists;
	}
}
