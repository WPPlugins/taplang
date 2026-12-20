<?php

namespace TapLang\InPlace;

use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Podmienia tytuł, zajawkę i treść obiektów tłumaczonych w miejscu na front-endzie.
 *
 * Wyłącznie filtrami — obiekt WP_Post i cache zostają nietknięte (przy trwałym cache
 * obiektów zmieniony post wyciekłby do innych języków). Brak tłumaczenia = tekst źródłowy.
 * Priorytet 1: przed formatowaniem rdzenia (wptexturize, wpautop, do_blocks).
 */
final class PostTextFilter {

	public function filter_title( $title, $post_id = 0 ) {
		$post = $this->inplace_post( (int) $post_id );
		if ( ! $post || ! is_string( $title ) ) {
			return $title;
		}

		return $this->swap( $title, $post->post_title, $this->translation( $post, 'title' ) );
	}

	public function filter_single_post_title( $title, $post = null ) {
		$post = $post instanceof \WP_Post ? $this->inplace_post( $post->ID ) : null;
		if ( ! $post || ! is_string( $title ) ) {
			return $title;
		}

		return $this->swap( $title, $post->post_title, $this->translation( $post, 'title' ) );
	}

	public function filter_excerpt( $excerpt, $post = null ) {
		$post = $post instanceof \WP_Post ? $this->inplace_post( $post->ID ) : null;
		if ( ! $post || ! is_string( $excerpt ) ) {
			return $excerpt;
		}

		// Tylko surowa zajawka — tekst wygenerowany z treści (wp_trim_excerpt) zostaje.
		if ( $excerpt !== $post->post_excerpt ) {
			return $excerpt;
		}

		$translated = $this->translation( $post, 'excerpt' );

		return '' !== $translated ? $translated : $excerpt;
	}

	public function filter_content( $content ) {
		$post = get_post();
		$post = $post instanceof \WP_Post ? $this->inplace_post( $post->ID ) : null;
		if ( ! $post || ! is_string( $content ) ) {
			return $content;
		}

		// the_content nie mówi, czyja to treść — podmieniamy tylko, gdy to dokładnie treść
		// bieżącego posta (np. zakładka „Opis” produktu), a nie dowolny HTML puszczony
		// przez ten filtr.
		if ( $content !== $post->post_content ) {
			return $content;
		}

		$translated = $this->translation( $post, 'content' );

		return '' !== $translated ? $translated : $content;
	}

	private function inplace_post( int $post_id ): ?\WP_Post {
		if ( $post_id <= 0 || null === RenderContext::language() ) {
			return null;
		}

		$post = get_post( $post_id );

		return $post instanceof \WP_Post && LanguageHelper::is_inplace_post_type( $post->post_type ) ? $post : null;
	}

	private function translation( \WP_Post $post, string $field ): string {
		$lang = RenderContext::language();

		return null === $lang ? '' : TranslationStore::get( 'post', $post->ID, $lang, $field );
	}

	/**
	 * Podmiana surowego tytułu wewnątrz już sformatowanego (np. „Prywatne: Koszulka”).
	 */
	private function swap( string $value, string $source, string $translated ): string {
		if ( '' === $translated || '' === $source ) {
			return $value;
		}

		return $value === $source ? $translated : str_replace( $source, $translated, $value );
	}
}
