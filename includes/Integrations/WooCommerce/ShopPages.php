<?php

namespace TapLang\Integrations\WooCommerce;

use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;
use TapLang\InPlace\LinkLocalizer;
use TapLang\InPlace\RenderContext;

defined( 'ABSPATH' ) || exit;

/**
 * Strony WooCommerce (sklep, koszyk, kasa, moje konto, regulamin) w języku gościa.
 *
 * To zwykłe strony tłumaczone kopiami — WooCommerce zna jednak tylko jedno ID
 * na każdą rolę. Na froncie podajemy mu tłumaczenie w bieżącym języku, więc
 * is_cart()/is_checkout(), linki „Wróć do sklepu”, przekierowania kasy i bloki
 * Koszyk/Zamówienie działają na angielskich stronach.
 *
 * Archiwum produktów: WooCommerce zamienia na archiwum tylko oryginalną stronę
 * sklepu (jej adres siedzi w regułach rewrite). Przetłumaczoną stronę sklepu
 * przerabiamy na archiwum sami, na etapie `request`.
 */
final class ShopPages {

	public const PAGES = [ 'shop', 'cart', 'checkout', 'myaccount', 'terms' ];

	/** @var array<string,int> klucz „rola:język” => ID */
	private array $cache = [];

	public function __construct(
		private readonly LanguageManager $languages,
		private readonly PostRelationManager $relations,
		private readonly LinkLocalizer $links
	) {}

	/** woocommerce_get_{rola}_page_id — callback wspólny, rola z bieżącego filtra. */
	public function filter_page_id( $page_id ) {
		$lang = RenderContext::language();
		if ( null === $lang || ! is_numeric( $page_id ) || (int) $page_id <= 0 ) {
			return $page_id;
		}

		$translated = $this->translation( (int) $page_id, $lang );

		return $translated > 0 ? $translated : $page_id;
	}

	/**
	 * woocommerce_register_post_type_product — adres archiwum z ORYGINALNEJ strony sklepu.
	 * Inaczej reguły zbudowane przy flushu w angielskim żądaniu wskazywałyby angielski slug.
	 *
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public function pin_archive_slug( $args ) {
		if ( ! is_array( $args ) || empty( $args['has_archive'] ) ) {
			return $args;
		}

		$shop = (int) get_option( 'woocommerce_shop_page_id' );
		if ( $shop > 0 && get_post( $shop ) ) {
			$args['has_archive'] = urldecode( (string) get_page_uri( $shop ) );
		}

		return $args;
	}

	/**
	 * request (20, po UrlRouter::fix_language_route) — przetłumaczona strona sklepu
	 * staje się archiwum produktów (ze stronicowaniem i sortowaniem).
	 *
	 * @param array<string,mixed> $vars
	 * @return array<string,mixed>
	 */
	public function convert_shop_request( $vars ) {
		if ( ! is_array( $vars ) || null === RenderContext::language() ) {
			return $vars;
		}

		$page_id = 0;
		if ( ! empty( $vars['page_id'] ) ) {
			$page_id = (int) $vars['page_id'];
		} elseif ( ! empty( $vars['pagename'] ) && is_string( $vars['pagename'] ) ) {
			$page    = get_page_by_path( $vars['pagename'] );
			$page_id = $page instanceof \WP_Post ? $page->ID : 0;
		}

		if ( $page_id <= 0 || ! $this->is_shop_translation( $page_id ) ) {
			return $vars;
		}

		// Strona główna języka obsługuje WooCommerce (sklep na stronie głównej) — zostawiamy.
		if ( (int) get_option( 'page_on_front' ) === $page_id ) {
			return $vars;
		}

		$paged = (int) ( $vars['paged'] ?? 0 );
		if ( $paged < 2 && isset( $vars['page'] ) && (int) $vars['page'] > 1 ) {
			$paged = (int) $vars['page'];
		}

		unset( $vars['page_id'], $vars['pagename'], $vars['name'], $vars['page'], $vars['error'] );
		$vars['post_type'] = 'product';
		if ( $paged > 1 ) {
			$vars['paged'] = $paged;
		}

		return $vars;
	}

	/** post_type_archive_link (25 — po prefiksie z LinkLocalizer) */
	public function archive_link( $link, $post_type = '' ) {
		$lang = RenderContext::language();
		if ( 'product' !== $post_type || null === $lang || ! is_string( $link ) ) {
			return $link;
		}

		$translated = $this->translation( (int) get_option( 'woocommerce_shop_page_id' ), $lang );
		if ( $translated <= 0 ) {
			return $link;
		}

		$permalink = get_permalink( $translated );

		return is_string( $permalink ) && '' !== $permalink ? $permalink : $link;
	}

	/** post_type_archive_title — tytuł archiwum = tytuł przetłumaczonej strony sklepu. */
	public function archive_title( $title, $post_type = '' ) {
		$lang = RenderContext::language();
		if ( 'product' !== $post_type || null === $lang ) {
			return $title;
		}

		$translated = $this->translation( (int) get_option( 'woocommerce_shop_page_id' ), $lang );

		return $translated > 0 ? get_the_title( $translated ) : $title;
	}

	/**
	 * taplang_translation_urls (20) — na archiwum sklepu przełącznik prowadzi do sklepu
	 * w innym języku, a nie na stronę główną.
	 *
	 * @param array<string,string> $urls
	 * @return array<string,string>
	 */
	public function switcher_urls( $urls, $queried = null ) {
		if ( ! is_array( $urls ) || ! is_post_type_archive( 'product' ) ) {
			return $urls;
		}

		foreach ( array_keys( $this->languages->get_public_languages() ) as $code ) {
			$url = $this->links->archive_url( 'product', (string) $code );
			if ( '' !== $url ) {
				$urls[ (string) $code ] = $url;
			}
		}

		return $urls;
	}

	private function is_shop_translation( int $page_id ): bool {
		$original = (int) get_option( 'woocommerce_shop_page_id' );
		if ( $original <= 0 || $original === $page_id ) {
			return false;
		}

		return in_array( $page_id, array_map( 'intval', $this->relations->get_all_translations( $original ) ), true );
	}

	/** Opublikowane tłumaczenie strony w języku $lang; 0 gdy brak. */
	private function translation( int $page_id, string $lang ): int {
		$key = $page_id . ':' . $lang;
		if ( isset( $this->cache[ $key ] ) ) {
			return $this->cache[ $key ];
		}

		$translated = (int) $this->relations->get_translation( $page_id, $lang );
		if ( $translated > 0 && 'publish' !== get_post_status( $translated ) ) {
			$translated = 0;
		}

		return $this->cache[ $key ] = $translated;
	}
}
