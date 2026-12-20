<?php

namespace TapLang\Admin;

use TapLang\Core\LanguageManager;
use TapLang\Core\TaxonomyRelationManager;

defined( 'ABSPATH' ) || exit;

class TaxonomyListColumns {

	private TaxonomyRelationManager $relation_manager;

	public function __construct( private readonly LanguageManager $language_manager ) {
		$this->relation_manager = new TaxonomyRelationManager();
	}

	/** @param array<string,string> $columns
	 *  @return array<string,string> */
	public function add_columns( array $columns ): array {
		return LanguageBadges::insert_column( $columns, 'taplang_translations', __( 'Translations', 'taplang' ) );
	}

	public function render_column( string $content, string $column_name, int $term_id ): string {
		if ( 'taplang_translations' !== $column_name ) {
			return $content;
		}

		$languages = $this->language_manager->get_languages();
		if ( empty( $languages ) ) {
			return '<span class="taplang-not-configured">' . esc_html__( 'Configure languages', 'taplang' ) . '</span>';
		}

		$term = get_term( $term_id );
		if ( ! $term instanceof \WP_Term ) {
			return $content;
		}

		$translations = $this->relation_manager->get_all_translations( $term_id );
		$term_lang    = $this->relation_manager->get_term_language( $term_id );
		$default_lang = (string) get_option( 'taplang_default_language', '' );
		$source_id    = (int) ( $translations[ $default_lang ] ?? 0 ) ?: $term_id;

		// Jak na liście wpisów: stan całej grupy, język bieżącego wiersza z obwódką.
		// Termy nie mają śledzenia zmian — istniejące tłumaczenie jest aktualne.
		$items = [];
		foreach ( $languages as $code => $language ) {
			$is_source      = $code === $default_lang;
			$translation_id = (int) ( $translations[ $code ] ?? 0 );
			if ( $is_source && ! $translation_id && ( ! $term_lang || $term_lang === $default_lang ) ) {
				// Term w języku domyślnym bez tłumaczeń (brak wiersza relacji) albo bez języka = oryginał.
				$translation_id = $term_id;
			}
			$t_term = $translation_id ? get_term( $translation_id, $term->taxonomy ) : null;

			if ( $t_term instanceof \WP_Term ) {
				$status  = $is_source ? TranslationStatus::SOURCE : TranslationStatus::CURRENT;
				$item    = [
					'code'   => (string) $code,
					'status' => $status,
					'title'  => $language->native_name . ': ' . ( $is_source ? TranslationStatus::label( $status ) : __( 'Edit translation', 'taplang' ) ),
					'url'    => (string) get_edit_term_link( $translation_id, $term->taxonomy ),
					'self'   => $translation_id === $term_id,
				];
				// Oryginał idzie pierwszy.
				$is_source ? array_unshift( $items, $item ) : $items[] = $item;
				continue;
			}

			$items[] = [
				'code'   => (string) $code,
				'status' => TranslationStatus::MISSING,
				/* translators: %s: language name */
				'title'  => sprintf( __( 'Create translation: %s', 'taplang' ), $language->native_name ),
				'create' => [
					'kind'      => 'term',
					'id'        => $source_id,
					'taxonomy'  => $term->taxonomy,
					'lang_name' => $language->native_name,
				],
			];
		}

		return LanguageBadges::render( $items );
	}
}
