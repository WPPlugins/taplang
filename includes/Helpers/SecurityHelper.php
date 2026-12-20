<?php

namespace TapLang\Helpers;

defined( 'ABSPATH' ) || exit;

class SecurityHelper {

	/** @param mixed $input */
	public static function sanitize_array( $input ): array {
		if ( ! is_array( $input ) ) {
			return [];
		}
		return array_map( 'sanitize_text_field', $input );
	}

	/**
	 * Czy bieżący użytkownik może utworzyć tłumaczenie (kopię) wpisu: musi móc
	 * edytować oryginał ORAZ tworzyć wpisy tego typu — kopia powstaje przez
	 * wp_insert_post() jako nowy szkic.
	 */
	public static function can_clone_post( int $post_id ): bool {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof \WP_Post || 'revision' === $post->post_type ) {
			return false;
		}

		$type = get_post_type_object( $post->post_type );
		if ( ! $type || empty( $type->cap->create_posts ) ) {
			return false;
		}

		return current_user_can( 'edit_post', $post->ID ) && current_user_can( $type->cap->create_posts );
	}

	/**
	 * Czy bieżący użytkownik może utworzyć tłumaczenie termu: term musi należeć do
	 * podanej taksonomii, a użytkownik — móc go edytować i dodawać termy tej
	 * taksonomii (to samo sprawdza rdzeń przy dodawaniu termu, wp_ajax_add_tag).
	 */
	public static function can_clone_term( int $term_id, string $taxonomy ): bool {
		$term = $term_id > 0 ? get_term( $term_id ) : null;
		if ( ! $term instanceof \WP_Term || $term->taxonomy !== $taxonomy ) {
			return false;
		}

		$tax = get_taxonomy( $taxonomy );
		if ( ! $tax || empty( $tax->cap->edit_terms ) ) {
			return false;
		}

		return current_user_can( 'edit_term', $term->term_id ) && current_user_can( $tax->cap->edit_terms );
	}

	/** Oryginał tłumaczenia: podany wprost albo zapisany w meta (0 = wpis nie jest tłumaczeniem). */
	public static function source_post_id( int $post_id, int $explicit = 0 ): int {
		if ( $explicit > 0 ) {
			return $explicit;
		}

		return $post_id > 0 ? (int) get_post_meta( $post_id, '_taplang_source_post_id', true ) : 0;
	}

	/**
	 * Czy bieżący użytkownik może czytać oryginał wpisu. Edycja tłumaczenia tego nie
	 * daje — oryginał może być np. cudzym wpisem prywatnym, a diff zmian, tłumaczenie
	 * czy dane Elementora pokazują jego treść. Brak oryginału (albo usunięty) = true:
	 * nie ma czego chronić, a wywołujący zgłasza wtedy własny błąd „brak oryginału”.
	 */
	public static function can_read_source( int $post_id, int $explicit = 0 ): bool {
		$source_post_id = self::source_post_id( $post_id, $explicit );

		if ( $source_post_id <= 0 || ! get_post( $source_post_id ) ) {
			return true;
		}

		return current_user_can( 'read_post', $source_post_id );
	}

	/**
	 * Znaczniki flagi i etykiety języka (Language::get_flag_img(),
	 * LanguageSwitcher::flag_img() i label_html()) — dla wp_kses() przy wypisywaniu.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function flag_allowed_html(): array {
		return [
			'img'  => [
				'src'     => true,
				'width'   => true,
				'height'  => true,
				'alt'     => true,
				'style'   => true,
				'class'   => true,
				'loading' => true,
			],
			'span' => [ 'class' => true ],
		];
	}

	/**
	 * Cały przełącznik języków: HTML dozwolony we wpisie (tak escapujemy też HTML
	 * z filtra taplang_language_switcher_html) plus hreflang linków, który
	 * wp_kses_post() by usunął.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function switcher_allowed_html(): array {
		$allowed = wp_kses_allowed_html( 'post' );

		$allowed['a']             = (array) ( $allowed['a'] ?? [] );
		$allowed['a']['hreflang'] = true;

		return $allowed;
	}
}
