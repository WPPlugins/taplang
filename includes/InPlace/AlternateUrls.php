<?php

namespace TapLang\InPlace;

use TapLang\Core\LanguageManager;
use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Odpowiedniki stron obiektów tłumaczonych w miejscu w innych językach — dla
 * przełącznika języków i hreflangów.
 *
 * Obiekt in place istnieje we wszystkich językach naraz, więc przełącznik prowadzi
 * zawsze do tego samego obiektu (z tekstem źródłowym, gdy brak tłumaczenia).
 * Hreflang wskazuje tylko języki, w których coś przetłumaczono — strona z samym
 * tekstem źródłowym pod innym adresem byłaby dla wyszukiwarki duplikatem.
 */
final class AlternateUrls {

	public function __construct(
		private readonly LanguageManager $languages,
		private readonly LinkLocalizer $links
	) {}

	/**
	 * taplang_translation_urls
	 *
	 * @param array<string,string> $urls
	 * @param mixed                $queried
	 * @return array<string,string>
	 */
	public function filter_translation_urls( $urls, $queried ) {
		if ( ! is_array( $urls ) ) {
			return $urls;
		}

		$codes = array_keys( $this->languages->get_public_languages() );

		if ( $queried instanceof \WP_Post && LanguageHelper::is_inplace_post_type( $queried->post_type ) && is_singular() ) {
			foreach ( $codes as $code ) {
				$urls[ (string) $code ] = $this->links->post_url( $queried, (string) $code );
			}
		} elseif ( $queried instanceof \WP_Term && LanguageHelper::is_inplace_taxonomy( (string) $queried->taxonomy ) ) {
			foreach ( $codes as $code ) {
				$url = $this->links->term_url( $queried, (string) $code );
				if ( '' !== $url ) {
					$urls[ (string) $code ] = $url;
				}
			}
		} elseif ( $queried instanceof \WP_Post_Type && LanguageHelper::is_inplace_post_type( $queried->name ) ) {
			foreach ( $codes as $code ) {
				$urls[ (string) $code ] = $this->links->archive_url( $queried->name, (string) $code );
			}
		}

		return $urls;
	}

	/**
	 * taplang_hreflang_urls — bez języków, w których obiekt nie ma żadnego tłumaczenia.
	 *
	 * @param array<string,string> $urls
	 * @return array<string,string>
	 */
	public function filter_hreflang_urls( $urls, $queried_id = 0 ) {
		if ( ! is_array( $urls ) ) {
			return $urls;
		}

		$queried = get_queried_object();
		$default = $this->languages->get_default_language();

		if ( $queried instanceof \WP_Post && LanguageHelper::is_inplace_post_type( $queried->post_type ) ) {
			$type   = 'post';
			$id     = $queried->ID;
			$fields = FieldRegistry::post_fields( $queried->post_type );
		} elseif ( $queried instanceof \WP_Term && LanguageHelper::is_inplace_taxonomy( (string) $queried->taxonomy ) ) {
			$type   = 'term';
			$id     = (int) $queried->term_id;
			$fields = FieldRegistry::term_fields( (string) $queried->taxonomy );
		} else {
			return $urls;
		}

		foreach ( array_keys( $urls ) as $code ) {
			if ( $default && $code === $default->code ) {
				continue;
			}

			if ( TranslationStore::STATUS_MISSING === TranslationStore::status( $type, $id, (string) $code, $fields ) ) {
				unset( $urls[ $code ] );
			}
		}

		return $urls;
	}
}
