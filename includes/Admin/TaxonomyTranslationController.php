<?php

namespace TapLang\Admin;

use TapLang\Core\LanguageManager;
use TapLang\Core\TaxonomyRelationManager;
use TapLang\Core\TermCloner;
use TapLang\Helpers\SecurityHelper;
use TapLang\Translation\TermTranslator;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

class TaxonomyTranslationController {

	private TaxonomyRelationManager $relation_manager;

	public function __construct( private readonly LanguageManager $language_manager ) {
		$this->relation_manager = new TaxonomyRelationManager();
	}

	public function render_edit_form_fields( \WP_Term $term, string $taxonomy ): void {
		$languages    = $this->language_manager->get_languages();
		$translations = $this->relation_manager->get_all_translations( $term->term_id );
		$term_lang    = $this->relation_manager->get_term_language( $term->term_id );
		$default_lang = (string) get_option( 'taplang_default_language', '' );

		if ( ! $term_lang ) {
			$term_lang = $default_lang;
		}

		require TAPLANG_DIR . 'templates/admin/taxonomy/term-translations.php';
	}

	public function render_add_form_fields( string $taxonomy ): void {
		$languages    = $this->language_manager->get_languages();
		$default_lang = (string) get_option( 'taplang_default_language', '' );

		require TAPLANG_DIR . 'templates/admin/taxonomy/term-language-field.php';
	}

	public function handle_save_term_language( int $term_id, int $tt_id, string $taxonomy ): void {
		if ( ! isset( $_POST['taplang_term_lang_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['taplang_term_lang_nonce'] ) ), 'taplang_save_term_lang' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		$lang = sanitize_key( wp_unslash( $_POST['taplang_term_language'] ?? '' ) );
		if ( $lang ) {
			update_term_meta( $term_id, '_taplang_language_code', $lang );
		}
	}

	public function handle_ajax_clone_term(): void {
		check_ajax_referer( 'taplang_clone', 'nonce' );

		$term_id     = absint( wp_unslash( $_POST['term_id'] ?? 0 ) );
		$taxonomy    = sanitize_key( wp_unslash( $_POST['taxonomy'] ?? '' ) );
		$target_lang = sanitize_key( wp_unslash( $_POST['target_lang'] ?? '' ) );

		if ( ! $term_id || ! $taxonomy || ! $target_lang ) {
			wp_send_json_error( [ 'message' => __( 'Invalid parameters.', 'taplang' ) ] );
		}

		// Nowy term w tej taksonomii — jej własna capability, nie zawsze manage_categories.
		if ( ! SecurityHelper::can_clone_term( $term_id, $taxonomy ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		// O tłumaczeniu maszynowym decyduje wybór w modalu „Utwórz tłumaczenie”;
		// bez parametru powstaje sama kopia.
		$auto_translate = isset( $_POST['auto_translate'] )
			? (bool) absint( wp_unslash( $_POST['auto_translate'] ) )
			: false;

		// Klon w języku domyślnym zostaje kopią 1:1 — tłumaczenie na język źródłowy nie ma sensu.
		if ( $target_lang === (string) get_option( 'taplang_default_language', '' ) ) {
			$auto_translate = false;
		}

		$cloner      = new TermCloner( new TaxonomyRelationManager(), new TranslationService() );
		$new_term_id = $cloner->clone_term( $term_id, $taxonomy, $target_lang, $auto_translate );

		if ( is_wp_error( $new_term_id ) ) {
			wp_send_json_error( [ 'message' => $new_term_id->get_error_message() ] );
		}

		$new_term = get_term( $new_term_id, $taxonomy );

		wp_send_json_success( [
			'term_id'     => $new_term_id,
			'edit_url'    => get_edit_term_link( $new_term_id, $taxonomy ),
			'name'        => $new_term instanceof \WP_Term ? $new_term->name : '',
			'description' => $new_term instanceof \WP_Term ? $new_term->description : '',
			'message'     => __( 'The term translation has been created.', 'taplang' ),
		] );
	}

	/**
	 * Tłumaczy maszynowo istniejący term na podstawie jego odpowiednika w języku
	 * źródłowym. Z `persist=0` zwraca same wartości — ekran edycji termu wypełnia
	 * nimi pola formularza, a zapis należy do użytkownika.
	 */
	public function handle_ajax_translate_term(): void {
		check_ajax_referer( 'taplang_clone', 'nonce' );

		$term_id  = absint( wp_unslash( $_POST['term_id'] ?? 0 ) );
		$taxonomy = sanitize_key( wp_unslash( $_POST['taxonomy'] ?? '' ) );
		$persist  = isset( $_POST['persist'] ) ? (bool) absint( wp_unslash( $_POST['persist'] ) ) : true;

		if ( ! $term_id || ! $taxonomy ) {
			wp_send_json_error( [ 'message' => __( 'Invalid parameters.', 'taplang' ) ] );
		}

		// Zapisuje tłumaczenie w tym termie — capability jego taksonomii przez edit_term.
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		$target_lang = $this->relation_manager->get_term_language( $term_id );
		if ( ! $target_lang ) {
			wp_send_json_error( [ 'message' => __( 'The term has no assigned language.', 'taplang' ) ] );
		}

		// Term w języku domyślnym jest źródłem tłumaczeń — nadpisanie go tłumaczeniem
		// maszynowym zniszczyłoby oryginał, więc nie tłumaczymy na język domyślny.
		if ( $target_lang === (string) get_option( 'taplang_default_language', '' ) ) {
			wp_send_json_error( [ 'message' => __( 'We do not translate a term in the default language — it is the source.', 'taplang' ) ] );
		}

		$source = $this->find_source_term( $term_id, $target_lang );
		if ( ! $source ) {
			wp_send_json_error( [ 'message' => __( 'No source term found to translate from.', 'taplang' ) ] );
		}

		$translator = new TermTranslator( new TranslationService() );
		$summary    = $translator->translate_into( $source['term_id'], $term_id, $source['lang'], $target_lang, $persist );

		if ( empty( $summary ) ) {
			wp_send_json_error( [ 'message' => __( 'Translation failed.', 'taplang' ) ] );
		}

		wp_send_json_success( $summary );
	}

	/**
	 * Szuka termu, z którego należy tłumaczyć: najpierw odpowiednik w języku
	 * domyślnym, w razie jego braku dowolny inny term z tej samej grupy.
	 *
	 * @return array{term_id:int,lang:string}|null
	 */
	private function find_source_term( int $term_id, string $target_lang ): ?array {
		$translations = $this->relation_manager->get_all_translations( $term_id );
		$default_lang = (string) get_option( 'taplang_default_language', '' );

		if ( $default_lang && $default_lang !== $target_lang && ! empty( $translations[ $default_lang ] ) ) {
			return [
				'term_id' => (int) $translations[ $default_lang ],
				'lang'    => $default_lang,
			];
		}

		foreach ( $translations as $lang => $id ) {
			if ( $lang !== $target_lang && (int) $id !== $term_id ) {
				return [
					'term_id' => (int) $id,
					'lang'    => (string) $lang,
				];
			}
		}

		return null;
	}
}
