<?php

namespace TapLang\InPlace\Admin;

use TapLang\Admin\LanguageBadges;
use TapLang\Admin\TranslationStatus;
use TapLang\Core\LanguageManager;
use TapLang\InPlace\FieldRegistry;
use TapLang\InPlace\TranslationStore;

defined( 'ABSPATH' ) || exit;

/** Kolumna „Tłumaczenia” na liście obiektów i termów tłumaczonych w miejscu. */
final class ListColumns {

	public const COLUMN = 'taplang_inplace';

	public function __construct( private readonly LanguageManager $languages ) {}

	/**
	 * @param array<string,string> $columns
	 * @return array<string,string>
	 */
	public function add_column( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}

		return LanguageBadges::insert_column( $columns, self::COLUMN, __( 'Translations', 'taplang' ) );
	}

	/** manage_{typ}_posts_custom_column */
	public function render_post_column( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$post = get_post( (int) $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		echo wp_kses_post( $this->badges( 'post', $post->ID, FieldRegistry::post_fields( $post->post_type ), (string) get_edit_post_link( $post->ID ) ) );
	}

	/** manage_{taksonomia}_custom_column (filtr) */
	public function render_term_column( $content, $column, $term_id ) {
		if ( self::COLUMN !== $column ) {
			return $content;
		}

		$term = get_term( (int) $term_id );
		if ( ! $term instanceof \WP_Term ) {
			return $content;
		}

		return $this->badges( 'term', (int) $term->term_id, FieldRegistry::term_fields( (string) $term->taxonomy ), (string) get_edit_term_link( $term ) );
	}

	/** @param array<string,array> $fields */
	private function badges( string $object_type, int $id, array $fields, string $edit_link ): string {
		$default = $this->languages->get_default_language();
		$items   = [];

		foreach ( $this->languages->get_languages() as $code => $language ) {
			// Oryginał to ten sam obiekt — plakietka mówi tylko, w jakim języku jest tekst główny.
			if ( $default && $code === $default->code ) {
				array_unshift( $items, [
					'code'   => (string) $code,
					'status' => TranslationStatus::SOURCE,
					'title'  => sprintf( '%s: %s', $language->native_name, TranslationStatus::label( TranslationStatus::SOURCE ) ),
					'url'    => $edit_link,
					'self'   => true,
				] );
				continue;
			}

			$status  = TranslationStore::status( $object_type, $id, (string) $code, $fields );
			$items[] = [
				'code'   => (string) $code,
				'status' => $status,
				'title'  => sprintf( '%s: %s', $language->native_name, TranslationStatus::label( $status ) ),
				'url'    => '' !== $edit_link ? $edit_link . '#taplang-inplace-' . $code : '',
			];
		}

		return LanguageBadges::render( $items );
	}
}
