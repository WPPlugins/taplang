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
 * Tłumaczenia w miejscu na ekranie edycji termu (kategorie produktów, wartości
 * atrybutów…). Tylko formularz edycji — przy dodawaniu termu nie ma jeszcze źródła,
 * z którego dałoby się tłumaczyć.
 */
final class TermTranslationsFields {

	public function __construct(
		private readonly LanguageManager $languages,
		private readonly LinkLocalizer $links
	) {}

	/** {taksonomia}_edit_form_fields */
	public function render( $term, $taxonomy = '' ): void {
		if ( ! $term instanceof \WP_Term || ! LanguageHelper::is_inplace_taxonomy( (string) $term->taxonomy ) ) {
			return;
		}

		$taplang_languages = $this->secondary_languages();
		if ( empty( $taplang_languages ) ) {
			return;
		}

		$taplang_fields    = FieldRegistry::term_fields( (string) $term->taxonomy );
		$taplang_source    = TranslationStore::source_values( (int) $term->term_id, $taplang_fields );
		$taplang_default   = $this->languages->get_default_language();
		$taplang_values    = [];
		$taplang_status    = [];
		$taplang_view_urls = [];

		foreach ( array_keys( $taplang_languages ) as $taplang_code ) {
			$taplang_values[ $taplang_code ]    = TranslationStore::get_all( 'term', (int) $term->term_id, $taplang_code, array_keys( $taplang_fields ) );
			$taplang_status[ $taplang_code ]    = TranslationStore::status( 'term', (int) $term->term_id, $taplang_code, $taplang_fields );
			$taplang_view_urls[ $taplang_code ] = $this->links->term_url( $term, $taplang_code );
		}

		$taplang_object_type = 'term';
		$taplang_object_id   = (int) $term->term_id;
		?>
		<tr class="form-field taplang-inplace-term">
			<th scope="row"><?php esc_html_e( 'Translations', 'taplang' ); ?></th>
			<td>
				<?php
				wp_nonce_field( 'taplang_inplace_save_term_' . $term->term_id, 'taplang_inplace_nonce' );
				include TAPLANG_DIR . 'templates/admin/inplace/translations-tabs.php';
				?>
			</td>
		</tr>
		<?php
	}

	/** edited_term */
	public function save( $term_id, $tt_id = 0, $taxonomy = '' ): void {
		$term_id  = (int) $term_id;
		$taxonomy = (string) $taxonomy;

		if ( ! isset( $_POST['taplang_inplace_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['taplang_inplace_nonce'] ) ), 'taplang_inplace_save_term_' . $term_id ) ) {
			return;
		}

		if ( ! LanguageHelper::is_inplace_taxonomy( $taxonomy ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- każde pole oczyszczane wg typu w TranslationsSaver
		$posted = isset( $_POST['taplang_i18n'] ) && is_array( $_POST['taplang_i18n'] ) ? wp_unslash( $_POST['taplang_i18n'] ) : [];
		$mark   = isset( $_POST['taplang_i18n_mark_current'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['taplang_i18n_mark_current'] ) ) : [];

		TranslationsSaver::save(
			'term',
			$term_id,
			FieldRegistry::term_fields( $taxonomy ),
			(array) $posted,
			$mark,
			static fn( string $slug, string $lang ): string => SlugService::unique_term_slug( $slug, $term_id, $taxonomy, $lang ),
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
