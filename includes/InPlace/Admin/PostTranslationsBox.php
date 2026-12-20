<?php

namespace TapLang\InPlace\Admin;

use TapLang\Core\Language;
use TapLang\Core\LanguageManager;
use TapLang\Helpers\LanguageHelper;
use TapLang\InPlace\FieldRegistry;
use TapLang\InPlace\LinkLocalizer;
use TapLang\InPlace\SlugService;
use TapLang\InPlace\TranslationStore;
use TapLang\InPlace\TranslationsSaver;

defined( 'ABSPATH' ) || exit;

/**
 * Panel „Tłumaczenia” na ekranie edycji obiektu tłumaczonego w miejscu (np. produktu):
 * pełna szerokość pod opisem, zakładka na każdy język poza domyślnym.
 */
final class PostTranslationsBox {

	public const BOX_ID = 'taplang_inplace_translations';

	public function __construct(
		private readonly LanguageManager $languages,
		private readonly LinkLocalizer $links
	) {}

	/** add_meta_boxes (40 — po panelu „Dane produktu” WooCommerce) */
	public function register_box( $post_type, $post = null ): void {
		if ( ! is_string( $post_type ) || ! LanguageHelper::is_inplace_post_type( $post_type ) || empty( $this->secondary_languages() ) ) {
			return;
		}

		add_meta_box( self::BOX_ID, __( 'Translations', 'taplang' ), [ $this, 'render' ], $post_type, 'normal', 'high' );
	}

	public function render( \WP_Post $post ): void {
		$taplang_languages = $this->secondary_languages();
		$taplang_fields    = FieldRegistry::post_fields( $post->post_type );
		$taplang_source    = TranslationStore::source_values( $post->ID, $taplang_fields );
		$taplang_default   = $this->languages->get_default_language();
		$taplang_values    = [];
		$taplang_status    = [];
		$taplang_view_urls = [];

		foreach ( array_keys( $taplang_languages ) as $taplang_code ) {
			$taplang_values[ $taplang_code ] = TranslationStore::get_all( 'post', $post->ID, $taplang_code, array_keys( $taplang_fields ) );
			$taplang_status[ $taplang_code ] = TranslationStore::status( 'post', $post->ID, $taplang_code, $taplang_fields );
			if ( 'publish' === $post->post_status ) {
				$taplang_view_urls[ $taplang_code ] = $this->links->post_url( $post, $taplang_code );
			}
		}

		$taplang_object_type = 'post';
		$taplang_object_id   = $post->ID;

		wp_nonce_field( 'taplang_inplace_save_post_' . $post->ID, 'taplang_inplace_nonce' );

		include TAPLANG_DIR . 'templates/admin/inplace/translations-tabs.php';
	}

	/** save_post (20 — po zapisie meta przez WooCommerce na priorytecie 1) */
	public function save( $post_id, $post = null, $update = false ): void {
		$post_id = (int) $post_id;

		if ( ! isset( $_POST['taplang_inplace_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['taplang_inplace_nonce'] ) ), 'taplang_inplace_save_post_' . $post_id ) ) {
			return;
		}

		// Zagnieżdżone zapisy (np. wariantów) w trakcie zapisu produktu mają własne ID.
		if ( absint( $_POST['post_ID'] ?? 0 ) !== $post_id ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! $post instanceof \WP_Post || ! LanguageHelper::is_inplace_post_type( $post->post_type ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- każde pole oczyszczane wg typu w TranslationsSaver
		$posted = isset( $_POST['taplang_i18n'] ) && is_array( $_POST['taplang_i18n'] ) ? wp_unslash( $_POST['taplang_i18n'] ) : [];
		$mark   = isset( $_POST['taplang_i18n_mark_current'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['taplang_i18n_mark_current'] ) ) : [];

		$post_type = $post->post_type;

		TranslationsSaver::save(
			'post',
			$post_id,
			FieldRegistry::post_fields( $post_type ),
			(array) $posted,
			$mark,
			static fn( string $slug, string $lang ): string => SlugService::unique_post_slug( $slug, $post_id, $post_type, $lang ),
			array_keys( $this->secondary_languages() )
		);
	}

	/** @return array<string,Language> */
	private function secondary_languages(): array {
		$default = $this->languages->get_default_language();

		return array_filter(
			$this->languages->get_languages(),
			static fn( Language $language ): bool => ! $default || $language->code !== $default->code
		);
	}
}
