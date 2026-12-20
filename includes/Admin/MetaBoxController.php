<?php

namespace TapLang\Admin;

use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;
use TapLang\Helpers\LanguageHelper;
use TapLang\Helpers\SecurityHelper;

defined( 'ABSPATH' ) || exit;

class MetaBoxController {

	private PostRelationManager $relation_manager;

	public function __construct( private readonly LanguageManager $language_manager ) {
		$this->relation_manager = new PostRelationManager();
	}

	public function register_meta_boxes(): void {
		$post_types = array_keys( LanguageHelper::get_enabled_post_types() );

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'taplang_translations',
				__( 'TapLang – Translations', 'taplang' ),
				[ $this, 'render_meta_box' ],
				$post_type,
				'side',
				'high'
			);
		}
	}

	public function render_meta_box( \WP_Post $post ): void {
		$this->render_panel( $post );
	}

	/**
	 * Rdzeń metaboksu „TapLang – Translations": lista języków, przyciski
	 * tworzenia/edycji tłumaczenia, wybór języka posta i panel „Zmiany w oryginale".
	 *
	 * Publiczne, żeby integracje z wtyczkami mającymi WŁASNY ekran edycji (bez
	 * metaboksów WordPressa, np. Contact Form 7) mogły osadzić dokładnie ten sam
	 * panel na swoim ekranie zamiast duplikować logikę.
	 */
	public function render_panel( \WP_Post $post ): void {
		$languages    = $this->language_manager->get_languages();
		$translations = $this->relation_manager->get_all_translations( $post->ID );
		$post_lang    = $this->relation_manager->get_post_language( $post->ID );
		$default_lang = (string) get_option( 'taplang_default_language', '' );

		// Blok „Zmiany w oryginale" mieszka w tym metaboksie, a nie w osobnym pod
		// edytorem — tamten użytkownik może mieć schowany w Opcjach ekranu.
		$source_post_id    = (int) get_post_meta( $post->ID, '_taplang_source_post_id', true );

		// Fallback do domyślnego języka tylko dla oryginałów — dla tłumaczeń pusty
		// $post_lang to sygnał desynchronizacji danych, a nie stan do cichego
		// „naprawienia" (patrz handle_save_post_language()).
		if ( ! $post_lang && ! $source_post_id ) {
			$post_lang = $default_lang;
		}

		// Diff pokazuje teksty oryginału — tylko komuś, kto może go czytać.
		$can_read_source   = $source_post_id && SecurityHelper::can_read_source( $post->ID );
		$rows              = $can_read_source ? ChangesDiffRenderer::build( $post->ID ) : [];
		$template_mismatch = $can_read_source && $this->has_template_mismatch( $post->ID, $source_post_id );

		require TAPLANG_DIR . 'templates/admin/metabox/translations-metabox.php';
	}

	/**
	 * Szablon strony nie jest tłumaczony, tylko kopiowany — jeśli rozjechał się z
	 * oryginałem, tłumaczenie renderuje się innym layoutem niż źródło.
	 */
	private function has_template_mismatch( int $post_id, int $source_post_id ): bool {
		$source_template = (string) get_post_meta( $source_post_id, '_wp_page_template', true ) ?: 'default';
		$target_template = (string) get_post_meta( $post_id, '_wp_page_template', true ) ?: 'default';

		return $source_template !== $target_template;
	}
}
