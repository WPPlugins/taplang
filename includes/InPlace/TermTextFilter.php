<?php

namespace TapLang\InPlace;

use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Nazwa i opis termów tłumaczonych w miejscu na front-endzie (kategorie produktów,
 * wartości atrybutów itd.).
 *
 * Nigdy slug: WooCommerce porównuje slugi termów z meta wariantów (`attribute_pa_*`),
 * więc zmieniony slug wyłączyłby wybór wariantu. Adresy termów buduje osobno
 * LinkLocalizer. Zawsze na kopii obiektu — get_term() oddaje instancję z cache.
 */
final class TermTextFilter {

	public function filter_term( $term, $taxonomy = '' ) {
		return $term instanceof \WP_Term ? $this->translate( $term ) : $term;
	}

	/**
	 * get_terms / get_object_terms — tablice termów (przy `fields` innym niż obiekty
	 * zostają bez zmian).
	 */
	public function filter_terms( $terms ) {
		if ( ! is_array( $terms ) || null === RenderContext::language() ) {
			return $terms;
		}

		foreach ( $terms as $key => $term ) {
			if ( $term instanceof \WP_Term ) {
				$terms[ $key ] = $this->translate( $term );
			}
		}

		return $terms;
	}

	private function translate( \WP_Term $term ): \WP_Term {
		$lang = RenderContext::language();
		if ( null === $lang || ! LanguageHelper::is_inplace_taxonomy( (string) $term->taxonomy ) ) {
			return $term;
		}

		$name        = TranslationStore::get( 'term', (int) $term->term_id, $lang, 'name' );
		$description = TranslationStore::get( 'term', (int) $term->term_id, $lang, 'description' );

		if ( '' === $name && '' === $description ) {
			return $term;
		}

		$copy = clone $term;
		if ( '' !== $name ) {
			$copy->name = $name;
		}
		if ( '' !== $description ) {
			$copy->description = $description;
		}

		return $copy;
	}
}
