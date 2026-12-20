<?php

namespace TapLang\Core;

use TapLang\Translation\FieldProviderRegistry;
use TapLang\Translation\PostTranslator;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

class ContentCloner {

	private const META_BLACKLIST = [
		'_taplang_language_code',
		'_taplang_translation_status',
		'_taplang_last_translated',
		'_taplang_source_post_id',
		'_edit_lock',
		'_edit_last',
	];

	public function __construct(
		private readonly PostRelationManager $relation_manager,
		private readonly TranslationService  $translation_service,
	) {}

	/**
	 * @param string[]  $fields_to_translate  kategorie pól; puste = PostTranslator::default_fields()
	 * @param bool|null $translate_terms      tłumaczyć termy tworzone dla kopii; null = jak $auto_translate.
	 *                                        Modal „Utwórz tłumaczenie” tłumaczy pola wpisu osobno, paczkami,
	 *                                        a termy muszą przetłumaczyć się już tutaj.
	 * @return int|\WP_Error
	 */
	public function clone_post( int $post_id, string $target_lang, bool $auto_translate = true, array $fields_to_translate = [], ?bool $translate_terms = null ): int|\WP_Error {
		$original = get_post( $post_id );

		if ( ! $original || 'revision' === $original->post_type ) {
			return new \WP_Error( 'invalid_post', __( 'The post does not exist or is a revision.', 'taplang' ) );
		}

		// Typ tłumaczony w miejscu (np. produkt WooCommerce) nie dostaje kopii — tłumaczenia
		// siedzą w meta tego samego obiektu. Dotyczy też CLI, REST i kolejki.
		if ( \TapLang\Helpers\LanguageHelper::is_inplace_post_type( $original->post_type ) ) {
			return new \WP_Error( 'taplang_inplace_type', __( 'This content type is translated in place and cannot be cloned.', 'taplang' ) );
		}

		if ( $this->relation_manager->translation_exists( $post_id, $target_lang ) ) {
			return new \WP_Error( 'translation_exists', __( 'A translation for this language already exists.', 'taplang' ) );
		}

		$source_lang = $this->relation_manager->get_post_language( $post_id );
		if ( ! $source_lang ) {
			$source_lang = get_option( 'taplang_default_language', 'en' );
		}

		do_action( 'taplang_before_clone_post', $post_id, $target_lang, $auto_translate );

		// wp_insert_post() robi wp_unslash() — bez ochrony atrybuty bloków (`\u003cstrong\u003e`)
		// i każdy `\` w treści psułyby się na kopii.
		$new_post_id = wp_insert_post(
			self::slash( [
				'post_title'   => $original->post_title,
				'post_content' => $original->post_content,
				'post_excerpt' => $original->post_excerpt,
				'post_status'  => 'draft',
				'post_type'    => $original->post_type,
				'post_author'  => get_current_user_id(),
				'menu_order'   => $original->menu_order,
				'post_parent'  => 0,
			] ),
			true
		);

		if ( is_wp_error( $new_post_id ) ) {
			return $new_post_id;
		}

		$this->copy_post_meta( $post_id, $new_post_id, $target_lang );
		$this->copy_taxonomies( $post_id, $new_post_id, $target_lang, $translate_terms ?? $auto_translate );
		$this->copy_thumbnail( $post_id, $new_post_id );

		// Zachowaj wybór edytora — jeśli oryginał używał Classic Editor, klon też powinien
		if ( function_exists( 'use_block_editor_for_post' ) && ! use_block_editor_for_post( $post_id ) ) {
			update_post_meta( $new_post_id, 'classic-editor-remember', 'classic-editor' );
		}

		update_post_meta( $new_post_id, '_taplang_language_code', $target_lang );
		update_post_meta( $new_post_id, '_taplang_translation_status', 'draft' );
		update_post_meta( $new_post_id, '_taplang_last_translated', time() );
		update_post_meta( $new_post_id, '_taplang_source_post_id', $post_id );

		$this->relation_manager->link_posts( $post_id, $source_lang, $new_post_id, $target_lang );

		if ( $auto_translate ) {
			$translator = new PostTranslator( $this->translation_service );
			$translator->translate_into( $post_id, $new_post_id, $source_lang, $target_lang, $fields_to_translate );
		}

		do_action( 'taplang_after_clone_post', $new_post_id, $post_id, $target_lang );

		return $new_post_id;
	}

	private function copy_post_meta( int $from_id, int $to_id, string $target_lang ): void {
		$all_meta = get_post_meta( $from_id );
		if ( ! is_array( $all_meta ) ) {
			return;
		}

		/**
		 * Klucze postmeta pomijane przy klonowaniu. Domyślnie czarna lista TapLanga
		 * plus klucze zgłoszone przez providerów pól (np. wyniki analizy SEO czy cache
		 * CSS Elementora, które na kopii i tak nic nie znaczą).
		 *
		 * @param string[] $skip
		 */
		$skip = apply_filters(
			'taplang_clone_skip_meta_keys',
			array_merge( self::META_BLACKLIST, FieldProviderRegistry::skipped_meta_keys() ),
			$from_id,
			$target_lang
		);

		foreach ( $all_meta as $meta_key => $values ) {
			// Tłumaczenia w miejscu należą do oryginału — kopia ma własny język.
			if ( in_array( $meta_key, (array) $skip, true ) || str_starts_with( (string) $meta_key, '_taplang_i18n_' ) ) {
				continue;
			}

			// Single-value meta — update aby uniknąć duplikatów z wartością domyślną wp_insert_post
			static $single_keys = [ '_wp_page_template', '_thumbnail_id', 'classic-editor-remember' ];
			if ( in_array( $meta_key, $single_keys, true ) ) {
				update_post_meta( $to_id, $meta_key, self::slash( maybe_unserialize( $values[0] ) ) );
				continue;
			}

			foreach ( $values as $value ) {
				add_post_meta( $to_id, $meta_key, self::slash( maybe_unserialize( $value ) ) );
			}
		}
	}

	/**
	 * add/update_post_meta() robią wp_unslash() także na wartościach wziętych prosto
	 * z bazy — bez tego JSON Elementora (`\u017c`, `\"`) i każda inna meta z `\`
	 * zmieniałyby się na kopii. map_deep zamiast wp_slash(): wp_slash() nie wchodzi
	 * w obiekty, a stripslashes_deep() tak — tylko taka para jest symetryczna.
	 */
	public static function slash( mixed $value ): mixed {
		return map_deep( $value, static fn( $item ) => is_string( $item ) ? addslashes( $item ) : $item );
	}

	private function copy_taxonomies( int $from_id, int $to_id, string $target_lang, bool $auto_translate ): void {
		/**
		 * Taksonomie pomijane przy klonowaniu — techniczne taksonomie wtyczek
		 * (np. WooCommerce `product_type`, `product_visibility`) nie mają wersji
		 * językowych i klonowanie ich termów tylko śmieci w bazie.
		 *
		 * @param string[] $taxonomies
		 */
		$skip = (array) apply_filters( 'taplang_clone_skip_taxonomies', [], $from_id );

		$taxonomies = array_diff( get_object_taxonomies( get_post_type( $from_id ) ), $skip );

		$tax_manager = new TaxonomyRelationManager();
		$term_cloner = new TermCloner( $tax_manager, $this->translation_service );

		foreach ( $taxonomies as $taxonomy ) {
			$terms = get_the_terms( $from_id, $taxonomy );
			if ( ! is_array( $terms ) ) {
				continue;
			}

			$translated_term_ids = [];

			foreach ( $terms as $term ) {
				$translated_id = $tax_manager->get_translation( $term->term_id, $target_lang );

				if ( $translated_id ) {
					$translated_term_ids[] = $translated_id;
					continue;
				}

				$new_term_id = $term_cloner->clone_term( $term->term_id, $taxonomy, $target_lang, $auto_translate );

				if ( ! is_wp_error( $new_term_id ) ) {
					$translated_term_ids[] = $new_term_id;
				}
			}

			if ( ! empty( $translated_term_ids ) ) {
				wp_set_post_terms( $to_id, $translated_term_ids, $taxonomy );
			}
		}
	}

	private function copy_thumbnail( int $from_id, int $to_id ): void {
		$thumbnail_id = get_post_thumbnail_id( $from_id );
		if ( $thumbnail_id ) {
			set_post_thumbnail( $to_id, $thumbnail_id );
		}
	}
}
