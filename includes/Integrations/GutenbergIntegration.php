<?php

namespace TapLang\Integrations;

use TapLang\Admin\ChangesDiffRenderer;
use TapLang\Core\Language;
use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;
use TapLang\Helpers\LanguageHelper;
use TapLang\Helpers\SecurityHelper;
use TapLang\Translation\UsageTracker;

defined( 'ABSPATH' ) || exit;

class GutenbergIntegration {

	private PostRelationManager $relation_manager;

	public function __construct( private readonly LanguageManager $language_manager ) {
		$this->relation_manager = new PostRelationManager();
	}

	public function register_post_meta(): void {
		register_post_meta(
			'',
			'_taplang_language_code',
			[
				'show_in_rest'  => true,
				'single'        => true,
				'type'          => 'string',
				'auth_callback' => static fn( $allowed, $meta_key, $post_id ): bool => current_user_can( 'edit_post', (int) $post_id ),
			]
		);

		register_post_meta(
			'',
			'_taplang_translation_status',
			[
				'show_in_rest'  => true,
				'single'        => true,
				'type'          => 'string',
				'auth_callback' => static fn( $allowed, $meta_key, $post_id ): bool => current_user_can( 'edit_post', (int) $post_id ),
			]
		);
	}

	public function enqueue_editor_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! $screen->is_block_editor() ) {
			return;
		}

		// Panel klonowania nie dotyczy typów tłumaczonych w miejscu.
		if ( LanguageHelper::is_inplace_post_type( (string) $screen->post_type ) ) {
			return;
		}

		wp_enqueue_script(
			'taplang-translate-runner',
			TAPLANG_URL . 'assets/js/translate-runner.js',
			[],
			TAPLANG_VERSION,
			true
		);
		wp_enqueue_script(
			'taplang-gutenberg-sidebar',
			TAPLANG_URL . 'assets/js/gutenberg/sidebar-panel.js',
			[ 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n', 'wp-api-fetch', 'wp-rich-text', 'wp-block-editor', 'wp-blocks', 'wp-url', 'taplang-translate-runner' ],
			TAPLANG_VERSION,
			true
		);

		// Markup wp_text_diff() w modalu zmian stylują klasy .diff z wp-admin/css/common.css,
		// której ekran blokowy sam z siebie nie ładuje; admin.css dokłada style listy zmian.
		wp_enqueue_style( 'common' );
		wp_enqueue_style( 'taplang-admin', TAPLANG_URL . 'assets/css/admin.css', [], TAPLANG_VERSION );

		$post_id        = get_the_ID();
		$translations   = $post_id ? $this->relation_manager->get_all_translations( $post_id ) : [];
		$source_post_id = $post_id ? (int) get_post_meta( $post_id, '_taplang_source_post_id', true ) : 0;
		$current_lang   = $post_id ? (string) get_post_meta( $post_id, '_taplang_language_code', true ) : '';
		$default_lang   = (string) get_option( 'taplang_default_language', 'en' );
		$usage_today    = UsageTracker::get_usage();
		$usage_limit    = UsageTracker::get_limit();
		$languages      = [];
		// Diff pokazuje teksty oryginału — tylko komuś, kto może go czytać.
		$changed_fields = $post_id && SecurityHelper::can_read_source( $post_id ) ? ChangesDiffRenderer::build( $post_id ) : [];

		foreach ( $this->language_manager->get_languages() as $code => $lang ) {
			$translation_id = $translations[ $code ] ?? null;
			$languages[]    = [
				'code'          => $code,
				'name'          => $lang->native_name,
				'flagUrl'       => Language::get_flag_url( $code ),
				'translationId' => $translation_id,
				'editUrl'       => $translation_id ? LanguageHelper::get_edit_url( $translation_id ) : null,
			];
		}

		wp_localize_script(
			'taplang-gutenberg-sidebar',
			'tapLangGutenberg',
			[
				'languages'     => $languages,
				'postId'        => $post_id,
				'sourcePostId'  => $source_post_id ?: null,
				'currentLang'   => $current_lang ?: $default_lang,
				'defaultLang'   => $default_lang,
				'usageToday'    => $usage_today,
				'usageLimit'    => $usage_limit,
				'nonce'         => wp_create_nonce( 'taplang_clone' ),
				'restNonce'     => wp_create_nonce( 'wp_rest' ),
				'restUrl'       => rest_url(),
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'changedFields' => $changed_fields,
				'chunkSize'     => (int) apply_filters( 'taplang_translate_chunk_size', 5 ),
				'i18n'          => [
					'panelTitle'          => __( 'TapLang – Translations', 'taplang' ),
					'createLink'          => __( 'Create', 'taplang' ),
					'editLink'            => __( 'Edit', 'taplang' ),
					'noLanguages'         => __( 'No languages configured.', 'taplang' ),
					'translatePage'       => __( 'Translate the whole page', 'taplang' ),
					'translating'         => __( 'Translating...', 'taplang' ),
					'translateSelection'  => __( 'Translate selection', 'taplang' ),
					'translateTitle'      => __( 'Translate title', 'taplang' ),
					'apiUsage'            => __( 'MyMemory API:', 'taplang' ),
					'currentLang'         => __( 'Now editing', 'taplang' ),
					'translateError'      => __( 'TapLang: Translation error. Check the console.', 'taplang' ),
					'changesTitle'        => __( 'Changes in original', 'taplang' ),
					'changesNone'         => __( 'The translation is up to date.', 'taplang' ),
					'changesIntro'        => __( 'The original has changed since the last sync. Select the fields you want to re-translate:', 'taplang' ),
					'translateSelected'   => __( 'Translate selected', 'taplang' ),
					'leaveAsIs'           => __( 'Leave as is', 'taplang' ),
					'close'               => __( 'Close', 'taplang' ),
					/* translators: 1: number of translated fields, 2: total number of fields */
					'translatingCount'   => __( 'Translating… %1$d of %2$d fields', 'taplang' ),
					/* translators: 1: number of saved fields, 2: total number of fields */
					'partialSaved'       => __( 'Translated and saved %1$d of %2$d fields. The rest remained on the changes list.', 'taplang' ),
					'retryRemaining'     => __( 'Retry remaining', 'taplang' ),
					'reloadPage'         => __( 'Reload page', 'taplang' ),
					'cancel'             => __( 'Cancel', 'taplang' ),
					/* translators: %1$d: number of fields to translate */
					'translatePageConfirm' => __( '%1$d fields from the original will be translated.', 'taplang' ),
					'translatePageWarning' => __( 'The existing content of this translation will be overwritten by machine translation.', 'taplang' ),
				],
			]
		);
	}
}
