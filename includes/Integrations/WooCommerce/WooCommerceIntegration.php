<?php

namespace TapLang\Integrations\WooCommerce;

use TapLang\Core\LanguageManager;
use TapLang\Core\Loader;
use TapLang\Core\PostRelationManager;
use TapLang\Frontend\UrlRouter;
use TapLang\InPlace\Bulk\InPlacePostsSource;
use TapLang\InPlace\Bulk\InPlaceTermsSource;
use TapLang\InPlace\LinkLocalizer;
use TapLang\Integrations\Contracts\BulkSourceProviderInterface;
use TapLang\Integrations\Contracts\IntegrationInterface;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce — produkty tłumaczone w miejscu.
 *
 * Produkt nie dostaje kopii na każdy język: cena, stan, SKU, warianty i atrybuty
 * istnieją raz, a nazwa, opisy i slug w innych językach siedzą w meta produktu
 * (zakładki „Tłumaczenia” pod opisem). Koszyk, zamówienia, raporty i feedy widzą
 * jeden produkt. Tak samo kategorie, tagi, marki i wartości atrybutów.
 *
 * Strony sklepu, koszyka i kasy to zwykłe strony — tłumaczone kopiami jak dotąd.
 */
class WooCommerceIntegration implements IntegrationInterface, BulkSourceProviderInterface {

	public const POST_TYPES = [ 'product', 'product_variation' ];

	public const TAXONOMIES = [ 'product_cat', 'product_tag', 'product_brand' ];

	public function get_id(): string {
		return 'woocommerce';
	}

	public function get_label(): string {
		return 'WooCommerce';
	}

	public function get_description(): string {
		return __( 'Translates products, variations, categories and attribute values in place — one product with shared price, stock and SKU, plus per-language shop, cart and checkout pages.', 'taplang' );
	}

	public function is_available(): bool {
		return class_exists( 'WooCommerce' );
	}

	public function register( Loader $loader ): void {
		$loader->add_filter( 'taplang_inplace_post_types', $this, 'add_post_types' );
		$loader->add_filter( 'taplang_inplace_taxonomies', $this, 'add_taxonomies' );
		$loader->add_filter( 'taplang_inplace_post_fields', $this, 'filter_post_fields', 10, 2 );
		$loader->add_filter( 'taplang_permalink_base_group', $this, 'permalink_base_group', 10, 3 );

		$texts = new ProductTexts();
		$loader->add_filter( 'woocommerce_product_get_name', $texts, 'product_name', 10, 2 );
		$loader->add_filter( 'woocommerce_product_get_description', $texts, 'product_description', 10, 2 );
		$loader->add_filter( 'woocommerce_product_get_short_description', $texts, 'product_short_description', 10, 2 );
		$loader->add_filter( 'woocommerce_product_get_purchase_note', $texts, 'purchase_note', 10, 2 );
		$loader->add_filter( 'woocommerce_product_get_button_text', $texts, 'button_text', 10, 2 );
		$loader->add_filter( 'woocommerce_product_variation_get_description', $texts, 'variation_description', 10, 2 );
		$loader->add_filter( 'woocommerce_product_variation_get_name', $texts, 'variation_name', 10, 2 );
		$loader->add_filter( 'woocommerce_product_title', $texts, 'product_title', 10, 2 );
		$loader->add_filter( 'woocommerce_short_description', $texts, 'short_description', 1 );
		$loader->add_action( 'woocommerce_checkout_create_order_line_item', $texts, 'order_item_name', 10, 4 );
		// Woo zapisuje w bazie tytuł i podsumowanie wariantu generowane z nazw termów —
		// zawsze w języku źródłowym, niezależnie od języka strony.
		$loader->add_filter( 'woocommerce_product_variation_title', $texts, 'source_variation_title', 10, 4 );
		foreach ( [ 'product', 'product_variation' ] as $object_type ) {
			$loader->add_action( "woocommerce_before_{$object_type}_object_save", $texts, 'begin_object_save' );
			$loader->add_action( "woocommerce_after_{$object_type}_object_save", $texts, 'end_object_save' );
		}

		$languages = new LanguageManager();

		// Nazwy atrybutów — tłumaczone na ekranie Produkty → Atrybuty.
		$labels = new AttributeLabels( $languages );
		$loader->add_filter( 'woocommerce_attribute_label', $labels, 'translate_label', 10, 3 );
		$loader->add_action( 'woocommerce_after_add_attribute_fields', $labels, 'render_add_fields' );
		$loader->add_action( 'woocommerce_after_edit_attribute_fields', $labels, 'render_edit_fields' );
		$loader->add_action( 'woocommerce_attribute_added', $labels, 'save', 10, 2 );
		$loader->add_action( 'woocommerce_attribute_updated', $labels, 'save', 10, 3 );
		$loader->add_action( 'woocommerce_attribute_deleted', $labels, 'delete', 10, 3 );

		$shop = new ShopPages( $languages, new PostRelationManager(), new LinkLocalizer( $languages, new UrlRouter( $languages ) ) );
		foreach ( ShopPages::PAGES as $page ) {
			$loader->add_filter( "woocommerce_get_{$page}_page_id", $shop, 'filter_page_id' );
		}
		$loader->add_filter( 'woocommerce_register_post_type_product', $shop, 'pin_archive_slug' );
		$loader->add_filter( 'request', $shop, 'convert_shop_request', 20 );
		$loader->add_filter( 'post_type_archive_link', $shop, 'archive_link', 25, 2 );
		$loader->add_filter( 'post_type_archive_title', $shop, 'archive_title', 10, 2 );
		$loader->add_filter( 'taplang_translation_urls', $shop, 'switcher_urls', 20, 2 );

		$cache = new CacheKeys();
		$loader->add_filter( 'woocommerce_cached_widget_id', $cache, 'widget_id' );
		$loader->add_filter( 'woocommerce_cart_fragment_name', $cache, 'fragment_name' );

		// Język zamówienia i e-maile do klienta w tym języku.
		$orders = new OrderLanguage( $languages );
		$loader->add_action( 'woocommerce_checkout_create_order', $orders, 'remember' );
		$loader->add_action( 'woocommerce_store_api_checkout_update_order_meta', $orders, 'remember' );
		$loader->add_filter( 'woocommerce_allow_switching_email_locale', $orders, 'arm_email', 10, 2 );
		$loader->add_filter( 'woocommerce_email_get_option', $orders, 'email_option', 10, 4 );
		$loader->add_filter( 'woocommerce_allow_restoring_email_locale', $orders, 'end_email', 10, 2 );
		$loader->add_action( 'woocommerce_email_sent', $orders, 'end_email_after_send', 10, 3 );
		$loader->add_filter( 'woocommerce_order_item_name', $orders, 'item_name', 10, 2 );
		$loader->add_filter( 'woocommerce_email_footer_text', $orders, 'footer_text' );

		// Teksty z ustawień: płatności, wysyłka, e-maile, kasa — na ekranie „Teksty”.
		$loader->add_filter( 'taplang_option_string_paths', $this, 'option_string_paths' );

		$variations = new VariationFields( $languages );
		$loader->add_action( 'woocommerce_product_after_variable_attributes', $variations, 'render', 10, 3 );
		$loader->add_action( 'woocommerce_save_product_variation', $variations, 'save', 10, 2 );
		$loader->add_filter( 'taplang_inplace_translate_extra', $variations, 'translate_extra', 10, 4 );
		$loader->add_filter( 'taplang_inplace_bulk_children', $variations, 'bulk_children', 10, 2 );
	}

	/**
	 * Teksty dla klienta z ustawień WooCommerce: nazwy, opisy i instrukcje metod płatności
	 * (`woocommerce_bacs_settings`…), nazwy metod wysyłki w strefach
	 * (`woocommerce_flat_rate_3_settings`…), temat/nagłówek/treść e-maili, stopka e-maili,
	 * informacja w sklepie i teksty polityki prywatności na kasie.
	 *
	 * @param array<string,array<mixed>> $paths
	 * @return array<string,array<mixed>>
	 */
	public function option_string_paths( $paths ): array {
		$texts = [];
		foreach ( [ 'title', 'description', 'instructions', 'subject', 'subject_full', 'subject_partial', 'subject_paid', 'heading', 'heading_full', 'heading_partial', 'heading_paid', 'additional_content' ] as $key ) {
			$texts[ $key ] = [];
		}

		return (array) $paths + [
			'woocommerce_*_settings'                                  => $texts,
			'woocommerce_email_footer_text'                           => [],
			'woocommerce_demo_store_notice'                           => [],
			'woocommerce_checkout_privacy_policy_text'                => [],
			'woocommerce_registration_privacy_policy_text'            => [],
			'woocommerce_checkout_terms_and_conditions_checkbox_text' => [],
		];
	}

	public function get_field_providers(): array {
		// Produkty nie są klonowane — ich pola obsługuje mechanizm „w miejscu”.
		return [];
	}

	/**
	 * Produkty (z wariantami), kategorie, tagi, marki, wartości i nazwy atrybutów
	 * na stronie „Tłumaczenie masowe”.
	 */
	public function get_bulk_sources(): array {
		$group   = $this->get_label();
		$sources = [
			new InPlacePostsSource( 'woocommerce_products', $group, self::post_type_label( 'product', __( 'Products', 'taplang' ) ), 'product' ),
		];

		foreach ( self::TAXONOMIES as $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			if ( $object instanceof \WP_Taxonomy ) {
				$sources[] = new InPlaceTermsSource( 'woocommerce_' . $taxonomy, $group, (string) $object->labels->name, [ $taxonomy ] );
			}
		}

		$attributes = function_exists( 'wc_get_attribute_taxonomy_names' ) ? (array) wc_get_attribute_taxonomy_names() : [];
		if ( ! empty( $attributes ) ) {
			$sources[] = new InPlaceTermsSource( 'woocommerce_attribute_terms', $group, __( 'Attribute values', 'taplang' ), $attributes );
			$sources[] = new AttributeLabelsSource();
		}

		return $sources;
	}

	/** Bazy adresów produktów, ich taksonomii i atrybutów — w grupie „WooCommerce”. */
	public function permalink_base_group( $group, $kind = '', $name = '' ) {
		$name = (string) $name;
		$ours = 'post_type' === $kind
			? 'product' === $name
			: in_array( $name, self::TAXONOMIES, true ) || str_starts_with( $name, 'pa_' );

		return $ours ? $this->get_label() : $group;
	}

	private static function post_type_label( string $post_type, string $fallback ): string {
		$object = get_post_type_object( $post_type );

		return $object instanceof \WP_Post_Type ? (string) $object->labels->name : $fallback;
	}

	/**
	 * @param string[] $post_types
	 * @return string[]
	 */
	public function add_post_types( $post_types ): array {
		return array_merge( (array) $post_types, self::POST_TYPES );
	}

	/**
	 * Kategorie, tagi, marki (rdzeń Woo od 9.6) i wszystkie taksonomie atrybutów globalnych (pa_*).
	 *
	 * @param string[] $taxonomies
	 * @return string[]
	 */
	public function add_taxonomies( $taxonomies ): array {
		$attributes = function_exists( 'wc_get_attribute_taxonomy_names' ) ? (array) wc_get_attribute_taxonomy_names() : [];

		return array_merge( (array) $taxonomies, self::TAXONOMIES, $attributes );
	}

	/**
	 * Etykiety i pola specyficzne dla produktów. Warianty mają tylko opis — ich nazwę
	 * WooCommerce składa z nazwy produktu i wartości atrybutów.
	 *
	 * @param array<string,array> $fields
	 * @return array<string,array>
	 */
	public function filter_post_fields( $fields, $post_type ) {
		if ( 'product_variation' === $post_type ) {
			return [
				'description' => [
					'label'  => __( 'Variation description', 'taplang' ),
					'type'   => 'textarea',
					'source' => static fn( int $id ): string => (string) get_post_meta( $id, '_variation_description', true ),
					'hash'   => true,
					'mt'     => 'html',
				],
			];
		}

		if ( 'product' !== $post_type || ! is_array( $fields ) ) {
			return $fields;
		}

		if ( isset( $fields['title'] ) ) {
			$fields['title']['label'] = __( 'Product name', 'taplang' );
		}
		if ( isset( $fields['excerpt'] ) ) {
			$fields['excerpt']['label'] = __( 'Product short description', 'taplang' );
		}
		if ( isset( $fields['content'] ) ) {
			$fields['content']['label'] = __( 'Product description', 'taplang' );
		}

		$fields['purchase_note'] = [
			'label'  => __( 'Purchase note', 'taplang' ),
			'type'   => 'textarea',
			'source' => static fn( int $id ): string => (string) get_post_meta( $id, '_purchase_note', true ),
			'hash'   => true,
			'mt'     => 'html',
		];

		$fields['button_text'] = [
			'label'  => __( 'Button text (external products)', 'taplang' ),
			'type'   => 'text',
			'source' => static fn( int $id ): string => (string) get_post_meta( $id, '_button_text', true ),
			'hash'   => true,
			'mt'     => 'text',
		];

		return $fields;
	}
}
