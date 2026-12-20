<?php

namespace TapLang\Translation;

use TapLang\Integrations\WpmlConfig\WpmlConfigFieldProvider;
use TapLang\Integrations\WpmlConfig\WpmlConfigParser;

defined( 'ABSPATH' ) || exit;

/**
 * Tłumaczy nazwę, opis i slug termu taksonomii — analogicznie do PostTranslator,
 * ale bez ACF/bloków (termy nie mają takich pól).
 */
class TermTranslator {

	public function __construct( private readonly TranslationService $translation_service ) {}

	/**
	 * @param bool $persist Gdy false — zwraca tłumaczenia bez zapisu (tryb inline w formularzu termu).
	 * @return array<string,string> pole => przetłumaczona wartość
	 */
	public function translate_into( int $source_term_id, int $target_term_id, string $src, string $tgt, bool $persist = true ): array {
		$source = get_term( $source_term_id );
		if ( ! $source instanceof \WP_Term ) {
			return [];
		}

		$summary = [];
		$update  = [];

		$source_name = $this->strip_language_marker( (string) $source->name );

		if ( '' !== $source_name ) {
			$result = $this->translation_service->translate( $source_name, $src, $tgt );
			if ( $result->success ) {
				$name = $this->strip_language_marker( $result->translated_text );

				$update['name']  = $name;
				$summary['name'] = $name;

				$slug              = $this->build_slug( $name, $target_term_id, $source->taxonomy );
				$update['slug']    = $slug;
				$summary['slug']   = $slug;
			}
		}

		if ( ! empty( $source->description ) ) {
			$result = $this->translation_service->translate( $source->description, $src, $tgt );
			if ( $result->success ) {
				$update['description']  = $result->translated_text;
				$summary['description'] = $result->translated_text;
			}
		}

		if ( $persist && ! empty( $update ) ) {
			wp_update_term( $target_term_id, $source->taxonomy, wp_slash( $update ) );
		}

		if ( $persist ) {
			$this->translate_meta( $source_term_id, $target_term_id, $src, $tgt );
		}

		return $summary;
	}

	/**
	 * Meta termu z tekstem (np. wstęp kategorii zapisany przez motyw). Klucze podaje
	 * filtr — m.in. pliki wpml-config.xml (`custom-term-fields`).
	 */
	private function translate_meta( int $source_term_id, int $target_term_id, string $src, string $tgt ): void {
		/** @param string[] $keys klucze term meta do tłumaczenia (`*` = dowolny ciąg) */
		$patterns = array_filter( (array) apply_filters( 'taplang_translatable_term_meta', [] ), 'is_string' );
		if ( empty( $patterns ) ) {
			return;
		}

		foreach ( (array) get_term_meta( $source_term_id ) as $meta_key => $values ) {
			$meta_key = (string) $meta_key;
			if ( 1 !== count( (array) $values ) || ! self::matches_any( $patterns, $meta_key ) ) {
				continue;
			}

			$value = get_term_meta( $source_term_id, $meta_key, true );
			if ( ! WpmlConfigFieldProvider::is_text( $value ) ) {
				continue;
			}

			$result = $this->translation_service->translate( (string) $value, $src, $tgt );
			if ( $result->success && '' !== trim( $result->translated_text ) ) {
				update_term_meta( $target_term_id, $meta_key, wp_slash( $result->translated_text ) );
			}
		}
	}

	/** @param string[] $patterns */
	private static function matches_any( array $patterns, string $key ): bool {
		foreach ( $patterns as $pattern ) {
			if ( WpmlConfigParser::matches( $pattern, $key ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Usuwa końcowy znacznik języka typu „Nazwa [EN]” / „Nazwa (EN)”. Takie nazwy
	 * zostawiały w bazie starsze wersje wtyczki oraz nieudane przywrócenie nazwy
	 * w TermCloner; bez tego znacznik trafia do API jako tekst źródłowy i wraca
	 * w tłumaczeniu.
	 *
	 * Dopasowujemy wyłącznie kody aktywnych języków, żeby nie obciąć prawdziwego
	 * nawiasu w nazwie (np. „Kemping (USA)”).
	 */
	private function strip_language_marker( string $text ): string {
		$codes = $this->get_language_codes();
		if ( empty( $codes ) ) {
			return trim( $text );
		}

		$pattern = '/\s*[\[(](?:' . implode( '|', array_map( 'preg_quote', $codes ) ) . ')[\])]\s*$/iu';

		return trim( (string) preg_replace( $pattern, '', trim( $text ) ) );
	}

	/** @return string[] kody aktywnych języków */
	private function get_language_codes(): array {
		$active = ( new \TapLang\Core\LanguageManager() )->get_active_codes();

		return array_filter( array_map( 'strval', $active ) );
	}

	/** Slug pochodny przetłumaczonej nazwy, unikalny w obrębie taksonomii. */
	private function build_slug( string $name, int $term_id, string $taxonomy ): string {
		$term = get_term( $term_id, $taxonomy );
		$slug = sanitize_title( $name );

		if ( '' === $slug ) {
			return $term instanceof \WP_Term ? $term->slug : '';
		}

		return wp_unique_term_slug(
			$slug,
			(object) [
				'term_id'  => $term_id,
				'taxonomy' => $taxonomy,
				'parent'   => $term instanceof \WP_Term ? $term->parent : 0,
			]
		);
	}
}
