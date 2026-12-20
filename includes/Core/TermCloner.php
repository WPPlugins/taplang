<?php

namespace TapLang\Core;

use TapLang\Translation\TermTranslator;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

class TermCloner {

	private const META_BLACKLIST = [ '_taplang_language_code' ];

	public function __construct(
		private readonly TaxonomyRelationManager $relation_manager,
		private readonly TranslationService      $translation_service,
	) {}

	public function clone_term( int $term_id, string $taxonomy, string $target_lang, bool $auto_translate = true ): int|\WP_Error {
		$original = get_term( $term_id, $taxonomy );

		if ( ! $original instanceof \WP_Term ) {
			return new \WP_Error( 'invalid_term', __( 'The term does not exist.', 'taplang' ) );
		}

		// Taksonomia tłumaczona w miejscu (np. kategorie produktów) nie dostaje kopii termów.
		if ( \TapLang\Helpers\LanguageHelper::is_inplace_taxonomy( $taxonomy ) ) {
			return new \WP_Error( 'taplang_inplace_type', __( 'This taxonomy is translated in place and cannot be cloned.', 'taplang' ) );
		}

		if ( $this->relation_manager->translation_exists( $term_id, $target_lang ) ) {
			return new \WP_Error( 'translation_exists', __( 'A translation for this language already exists.', 'taplang' ) );
		}

		$source_lang = $this->relation_manager->get_term_language( $term_id );
		if ( ! $source_lang ) {
			$source_lang = get_option( 'taplang_default_language', 'en' );
		}

		$parent_id = 0;
		if ( $original->parent ) {
			$translated_parent = $this->relation_manager->get_translation( $original->parent, $target_lang );
			if ( $translated_parent ) {
				$parent_id = $translated_parent;
			}
		}

		// wp_insert_term() odrzuca term o nazwie identycznej z już istniejącym w tej
		// taksonomii/rodzicu (a oryginał ma dokładnie taką nazwę) — wstawiamy więc z
		// unikalnym placeholderem, po czym natychmiast przywracamy właściwą nazwę
		// przez wp_update_term(), które nie egzekwuje tej samej reguły unikalności.
		// Slug podajemy jawnie, żeby nie był pochodną placeholdera.
		$slug = wp_unique_term_slug(
			sanitize_title( $original->slug . '-' . $target_lang ),
			(object) [
				'taxonomy' => $taxonomy,
				'parent'   => $parent_id,
			]
		);

		$new_term = wp_insert_term(
			wp_slash( $original->name ) . ' [' . strtoupper( $target_lang ) . ']',
			$taxonomy,
			[
				'description' => wp_slash( $original->description ),
				'parent'      => $parent_id,
				'slug'        => $slug,
			]
		);

		if ( is_wp_error( $new_term ) ) {
			return $new_term;
		}

		$new_term_id = (int) $new_term['term_id'];

		// Przywrócenie nazwy MUSI się udać — inaczej w bazie zostaje „Nazwa [XX]”,
		// która trafia potem do tłumaczenia jako tekst źródłowy.
		$restored = wp_update_term( $new_term_id, $taxonomy, [
			'name' => wp_slash( $original->name ),
			'slug' => $slug,
		] );

		if ( is_wp_error( $restored ) ) {
			wp_delete_term( $new_term_id, $taxonomy );
			return $restored;
		}

		$this->copy_term_meta( $term_id, $new_term_id );

		update_term_meta( $new_term_id, '_taplang_language_code', $target_lang );

		$this->relation_manager->link_terms( $term_id, $source_lang, $new_term_id, $target_lang );

		if ( $auto_translate ) {
			( new TermTranslator( $this->translation_service ) )->translate_into( $term_id, $new_term_id, $source_lang, $target_lang );
		}

		return $new_term_id;
	}

	private function copy_term_meta( int $from_id, int $to_id ): void {
		$all_meta = get_term_meta( $from_id );
		if ( ! is_array( $all_meta ) ) {
			return;
		}

		foreach ( $all_meta as $meta_key => $values ) {
			if ( in_array( $meta_key, self::META_BLACKLIST, true ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				add_term_meta( $to_id, $meta_key, ContentCloner::slash( maybe_unserialize( $value ) ) );
			}
		}
	}
}
