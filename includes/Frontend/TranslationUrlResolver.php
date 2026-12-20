<?php

namespace TapLang\Frontend;

use TapLang\Core\FrontPageContext;
use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;
use TapLang\Core\TaxonomyRelationManager;

defined( 'ABSPATH' ) || exit;

/**
 * Rozstrzyga, pod jakim URL-em dostępne jest bieżące żądanie w każdym z języków.
 *
 * Wspólne źródło prawdy dla przełącznika języków i tagów hreflang — obie ścieżki
 * pytały wcześniej wyłącznie o relacje POSTÓW, więc na archiwum taksonomii
 * `get_queried_object_id()` (czyli term_id) trafiał do tabeli relacji postów.
 */
class TranslationUrlResolver {

	private LanguageManager $language_manager;
	private UrlRouter        $url_router;

	public function __construct(
		private readonly PostRelationManager     $post_relation_manager,
		private readonly TaxonomyRelationManager $term_relation_manager,
		?LanguageManager                          $language_manager = null,
		?UrlRouter                                 $url_router = null,
	) {
		$this->language_manager = $language_manager ?? new LanguageManager();
		$this->url_router       = $url_router ?? new UrlRouter( $this->language_manager );
	}

	/** @return array<string,string> kod języka => URL */
	public function get_urls_for_current_request(): array {
		$queried = get_queried_object();

		if ( $queried instanceof \WP_Post && is_singular() ) {
			$urls = $this->get_post_urls( $queried->ID );
		} elseif ( $queried instanceof \WP_Post && is_home() ) {
			// Strona wpisów: tłumaczenie, jeśli jest — to lista, więc bez niego nie ma martwego linku, tylko strona główna języka.
			$urls = $this->get_post_urls( $queried->ID ) + $this->get_home_urls();
		} elseif ( $queried instanceof \WP_Term ) {
			$urls = $this->get_term_urls( $queried->term_id );
		} else {
			// Strona główna, archiwum CPT, archiwum dat, wyszukiwarka, 404 — brak
			// odpowiednika 1:1 w innym języku. Zamiast blokować przełącznik (martwy
			// <span> bez linku), przenosimy na stronę główną danego języka — tak jak
			// robi to Polylang/WPML, gdy nie ma dokładnego dopasowania.
			$urls = $this->get_home_urls();
		}

		/**
		 * Adresy bieżącej strony w każdym języku — dla przełącznika, hreflangów i przełącznika
		 * w menu. Pozwala integracjom podać odpowiednik tam, gdzie relacje postów i termów
		 * go nie znają: archiwum sklepu WooCommerce, treści tłumaczone w miejscu.
		 *
		 * Języki niepubliczne i tak zostaną odsiane po tym filtrze.
		 *
		 * @param array<string,string> $urls    kod języka => URL
		 * @param mixed                $queried get_queried_object()
		 */
		$urls = (array) apply_filters( 'taplang_translation_urls', $urls, $queried );

		// Jedno wspólne sito dla przełącznika i hreflangów: język wyłączony publicznie
		// nie ma prawa pojawić się w żadnym z nich, także wtedy, gdy tłumaczenie
		// istnieje i jest opublikowane.
		$public = $this->language_manager->get_public_languages();

		return array_intersect_key( $urls, $public );
	}

	/** @return array<string,string> */
	private function get_home_urls(): array {
		$urls = [];
		foreach ( $this->language_manager->get_public_languages() as $code => $language ) {
			$urls[ (string) $code ] = $this->url_router->get_home_url( $language );
		}
		return $urls;
	}

	/** @return array<string,string> */
	private function get_post_urls( int $post_id ): array {
		$urls = [];

		foreach ( $this->post_relation_manager->get_all_translations( $post_id ) as $lang_code => $translation_id ) {
			$post = get_post( (int) $translation_id );

			// Szkic/prywatne tłumaczenie dałoby anonimowemu użytkownikowi 404.
			if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
				continue;
			}

			// Strona główna (lub jej tłumaczenie) — get_permalink() zwraca "surowy"
			// URL wg sluga (np. /home/), który WP i tak przekierowuje 301 na czysty
			// home_url() przez redirect_canonical(). Linkujemy bezpośrednio na cel,
			// żeby przełącznik nie robił zbędnego dodatkowego przeskoku.
			if ( null !== FrontPageContext::resolve_front_page_id_for_post( $post->ID ) ) {
				$language = $this->language_manager->get_language( (string) $lang_code );
				if ( $language ) {
					$urls[ (string) $lang_code ] = $this->url_router->get_home_url( $language );
					continue;
				}
			}

			$url = get_permalink( $post );
			if ( $url ) {
				$urls[ (string) $lang_code ] = $url;
			}
		}

		return $urls;
	}

	/** @return array<string,string> */
	private function get_term_urls( int $term_id ): array {
		$urls = [];

		foreach ( $this->term_relation_manager->get_all_translations( $term_id ) as $lang_code => $translation_id ) {
			$term = get_term( (int) $translation_id );
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}

			// get_term_link() przechodzi przez UrlRouter::modify_term_link(),
			// więc prefiks językowy dokłada się sam — i słusznie nie ma go dla
			// języka domyślnego.
			$url = get_term_link( $term );
			if ( ! is_wp_error( $url ) && $url ) {
				$urls[ (string) $lang_code ] = $url;
			}
		}

		return $urls;
	}
}
