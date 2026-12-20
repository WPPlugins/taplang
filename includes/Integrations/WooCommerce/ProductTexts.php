<?php

namespace TapLang\Integrations\WooCommerce;

use TapLang\InPlace\RenderContext;
use TapLang\InPlace\TranslationStore;

defined( 'ABSPATH' ) || exit;

/**
 * Teksty produktów i wariantów w języku gościa — przez gettery CRUD WooCommerce
 * (kontekst „view”), z których korzystają szablony, koszyk, bloki i Store API.
 *
 * Kontekst „edit” (panel, REST wc/v3) nie przechodzi przez te filtry, a RenderContext
 * i tak wyklucza panel, cron i język domyślny. Brak tłumaczenia = tekst źródłowy.
 */
final class ProductTexts {

	/** woocommerce_product_get_name */
	public function product_name( $value, $product ) {
		return $this->translated( $value, $product, 'title' );
	}

	/** woocommerce_product_get_description */
	public function product_description( $value, $product ) {
		return $this->translated( $value, $product, 'content' );
	}

	/** woocommerce_product_get_short_description */
	public function product_short_description( $value, $product ) {
		return $this->translated( $value, $product, 'excerpt' );
	}

	/** woocommerce_product_get_purchase_note */
	public function purchase_note( $value, $product ) {
		return $this->translated( $value, $product, 'purchase_note' );
	}

	/** woocommerce_product_get_button_text */
	public function button_text( $value, $product ) {
		return $this->translated( $value, $product, 'button_text' );
	}

	/** woocommerce_product_variation_get_description */
	public function variation_description( $value, $variation ) {
		return $this->translated( $value, $variation, 'description' );
	}

	/**
	 * woocommerce_product_title — dla wariantu WooCommerce podaje surowy tytuł rodzica
	 * (koszyk w Store API, tytuł wariantu), z pominięciem get_name().
	 */
	public function product_title( $title, $product ) {
		if ( ! is_string( $title ) || ! $this->is_variation( $product ) ) {
			return $title;
		}

		$lang = RenderContext::language();
		if ( null === $lang ) {
			return $title;
		}

		$parent_id  = (int) $product->get_parent_id();
		$raw_parent = (string) get_post_field( 'post_title', $parent_id, 'raw' );
		$translated = TranslationStore::get( 'post', $parent_id, $lang, 'title' );

		return '' !== $translated && $title === $raw_parent ? $translated : $title;
	}

	/**
	 * woocommerce_product_variation_get_name — nazwa wariantu to zapisane przy zapisie
	 * „Nazwa produktu – Kolor, Rozmiar”. Składamy ją na nowo: przetłumaczona nazwa produktu
	 * plus wartości atrybutów (ich nazwy tłumaczy już filtr termów).
	 */
	public function variation_name( $value, $variation ) {
		if ( ! is_string( $value ) || ! $this->is_variation( $variation ) ) {
			return $value;
		}

		$lang = RenderContext::language();
		if ( null === $lang ) {
			return $value;
		}

		$parent_id  = (int) $variation->get_parent_id();
		$raw_parent = (string) get_post_field( 'post_title', $parent_id, 'raw' );
		$translated = TranslationStore::get( 'post', $parent_id, $lang, 'title' );

		if ( '' === $raw_parent || ! str_starts_with( $value, $raw_parent ) ) {
			return $value;
		}

		$rest = substr( $value, strlen( $raw_parent ) );
		$base = '' !== $translated ? $translated : $raw_parent;

		if ( '' === $rest ) {
			return $base;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- filtr WooCommerce: ten sam separator, którego Woo użył w nazwie wariantu
		$separator = (string) apply_filters( 'woocommerce_product_variation_title_attributes_separator', ' - ', $variation );
		if ( '' !== $separator && str_starts_with( $rest, $separator ) && function_exists( 'wc_get_formatted_variation' ) && ! $this->building_name ) {
			// wc_get_formatted_variation() sama woła get_name() wariantu — bez blokady filtr
			// wywoływałby się w nieskończoność (fatal: wyczerpana pamięć na stronie produktu).
			$this->building_name = true;
			try {
				$attributes = (string) wc_get_formatted_variation( $variation, true, false );
			} finally {
				$this->building_name = false;
			}

			if ( '' !== $attributes ) {
				return $base . $separator . $attributes;
			}
		}

		return $base . $rest;
	}

	/** Trwa składanie nazwy wariantu — zagnieżdżone get_name() dostaje wartość bez zmian. */
	private bool $building_name = false;

	/**
	 * woocommerce_product_variation_title — tytuł wariantu, który WooCommerce ZAPISUJE.
	 *
	 * Przy każdym odczycie wariantu Woo generuje tytuł („Produkt – Kolor, Rozmiar”) z nazw
	 * termów i nadpisuje nim post_title, gdy się różni. Na stronie w innym języku nazwy termów
	 * są przetłumaczone, więc do bazy trafiałby tytuł mieszany („Bluza z kapturem – Red”).
	 * Tu podajemy Woo część z atrybutami w języku źródłowym; wyświetlaną nazwę i tak
	 * tłumaczy variation_name().
	 */
	public function source_variation_title( $title, $variation = null, $title_base = '', $title_suffix = '' ) {
		$title_suffix = (string) $title_suffix;
		if ( ! is_string( $title ) || '' === $title_suffix || null === RenderContext::language()
			|| ! function_exists( 'wc_get_formatted_variation' ) || ! str_ends_with( $title, $title_suffix ) ) {
			return $title;
		}

		$source_suffix = (string) RenderContext::suspend( static fn() => wc_get_formatted_variation( $variation, true, false ) );

		return substr( $title, 0, -strlen( $title_suffix ) ) . $source_suffix;
	}

	/**
	 * woocommerce_before_{product,product_variation}_object_save — zapis produktu (np. zmiana
	 * stanu przy zamówieniu złożonym po angielsku) generuje tytuł i podsumowanie atrybutów
	 * wariantu z nazw termów. Na czas zapisu tłumaczenia są wstrzymane, żeby do bazy szły
	 * teksty źródłowe.
	 */
	public function begin_object_save(): void {
		RenderContext::begin_suspend();
	}

	/** woocommerce_after_{product,product_variation}_object_save */
	public function end_object_save(): void {
		RenderContext::end_suspend();
	}

	/**
	 * woocommerce_short_description (1) — Woo puszcza tym filtrem też inny HTML
	 * (wc_format_content: opisy wariantów, Store API), więc podmieniamy wyłącznie
	 * surową zajawkę bieżącego produktu.
	 */
	public function short_description( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		$lang = RenderContext::language();
		$post = get_post();
		if ( null === $lang || ! $post instanceof \WP_Post || 'product' !== $post->post_type || $value !== $post->post_excerpt ) {
			return $value;
		}

		$translated = TranslationStore::get( 'post', $post->ID, $lang, 'excerpt' );

		return '' !== $translated ? $translated : $value;
	}

	/**
	 * woocommerce_checkout_create_order_line_item — nazwa pozycji zamówienia w języku
	 * źródłowym, żeby panel zamówień i raporty były spójne niezależnie od języka kasy.
	 */
	public function order_item_name( $item, $cart_item_key = '', $values = [], $order = null ): void {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_product' ) || ! method_exists( $item, 'set_name' ) ) {
			return;
		}

		$product = $item->get_product();
		if ( is_object( $product ) && method_exists( $product, 'get_name' ) ) {
			$item->set_name( (string) RenderContext::suspend( static fn() => $product->get_name() ) );
		}
	}

	/** @param mixed $product */
	private function translated( $value, $product, string $field ) {
		if ( ! is_string( $value ) || ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return $value;
		}

		$lang = RenderContext::language();
		if ( null === $lang ) {
			return $value;
		}

		$translated = TranslationStore::get( 'post', (int) $product->get_id(), $lang, $field );

		return '' !== $translated ? $translated : $value;
	}

	/** @param mixed $product */
	private function is_variation( $product ): bool {
		return is_object( $product ) && method_exists( $product, 'is_type' ) && method_exists( $product, 'get_parent_id' )
			&& $product->is_type( 'variation' );
	}
}
