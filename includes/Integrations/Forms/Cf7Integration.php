<?php

namespace TapLang\Integrations\Forms;

use TapLang\Core\Loader;
use TapLang\Core\PostRelationManager;
use TapLang\Integrations\Contracts\IntegrationInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Contact Form 7.
 *
 * Formularz jest zwykłym wpisem (CPT `wpcf7_contact_form`), więc tłumaczy się go
 * tak jak stronę — klonowaniem. Dochodzą dwie rzeczy, których rdzeń nie zrobi sam:
 * udostępnienie tego niepublicznego typu treści interfejsowi TapLanga oraz
 * przestawienie odwołań do formularza w przetłumaczonej stronie na jego tłumaczenie.
 */
class Cf7Integration implements IntegrationInterface {

	/** Screen id CF7 dla listy I edycji formularzy — jeden hook obsługuje oba widoki. */
	public const SCREEN_ID = 'toplevel_page_wpcf7';

	public function get_id(): string {
		return 'cf7';
	}

	public function get_label(): string {
		return __( 'Contact Form 7', 'taplang' );
	}

	public function get_description(): string {
		return __( 'Translates form labels and placeholders, email message templates, and validation messages. After a page is translated, swaps its form for the version in the same language.', 'taplang' );
	}

	public function is_available(): bool {
		return defined( 'WPCF7_VERSION' );
	}

	public function register( Loader $loader ): void {
		$loader->add_filter( 'taplang_enabled_post_types', $this, 'enable_form_post_type' );
		$loader->add_action( 'taplang_after_clone_post', $this, 'swap_form_references', 10, 3 );
		$loader->add_action( 'taplang_after_clone_post', $this, 'finish_form_clone', 10, 3 );
		$loader->add_filter( 'taplang_edit_url', $this, 'filter_edit_url', 10, 2 );

		// CF7 ma własny, niestandardowy ekran edycji (bez metaboksów WP i bez
		// standardowej listy wpisów) — AdminController::enqueue_assets() musi
		// wiedzieć, że jego skrypty klonowania/tłumaczenia mają się tam załadować.
		$loader->add_filter( 'taplang_post_translate_hooks', $this, 'add_translate_hook' );

		$panel = new Cf7AdminPanel();
		$loader->add_action( 'wpcf7_admin_misc_pub_section', $panel, 'render_form_panel' );
		$loader->add_action( 'wpcf7_admin_notices', $panel, 'render_list_panel', 10, 3 );
	}

	/** @param string[] $hooks
	 *  @return string[] */
	public function add_translate_hook( array $hooks ): array {
		$hooks[] = self::SCREEN_ID;
		return $hooks;
	}

	public function filter_edit_url( string $edit_url, int $post_id ): string {
		if ( Cf7FieldProvider::POST_TYPE !== get_post_type( $post_id ) ) {
			return $edit_url;
		}

		return admin_url( 'admin.php?page=wpcf7&post=' . $post_id . '&action=edit' );
	}

	public function get_field_providers(): array {
		return [ new Cf7FieldProvider() ];
	}

	/**
	 * @param array<string,\WP_Post_Type> $post_types
	 * @return array<string,\WP_Post_Type>
	 */
	public function enable_form_post_type( array $post_types ): array {
		$object = get_post_type_object( Cf7FieldProvider::POST_TYPE );

		if ( $object ) {
			$post_types[ Cf7FieldProvider::POST_TYPE ] = $object;
		}

		return $post_types;
	}

	/**
	 * Po sklonowaniu strony jej treść wciąż wskazuje formularz w języku oryginału.
	 * Jeśli ten formularz ma już tłumaczenie w docelowym języku, przestawiamy
	 * odwołanie — inaczej angielska strona pokazywałaby polski formularz.
	 */
	public function swap_form_references( int $new_post_id, int $source_post_id, string $target_lang ): void {
		$post = get_post( $new_post_id );

		if ( ! $post || Cf7FieldProvider::POST_TYPE === $post->post_type || '' === $post->post_content ) {
			return;
		}

		$relations = new PostRelationManager();
		$content   = $this->replace_form_ids( $post->post_content, $relations, $target_lang );

		if ( $content !== $post->post_content ) {
			wp_update_post(
				[
					'ID'           => $new_post_id,
					'post_content' => wp_slash( $content ), // wp_update_post() robi wp_unslash()
				]
			);
		}
	}

	/**
	 * ContentCloner tworzy klon surowym wp_insert_post() — CF7 nigdy nie widzi
	 * tego zapisu przez własne WPCF7_ContactForm::save(), więc dwie rzeczy, które
	 * CF7 normalnie robi przy zapisie formularza, trzeba dorobić ręcznie:
	 *
	 * 1. Hash identyfikujący formularz w shortcode'zie. CF7 buduje `id=` w
	 *    shortcode'zie z postmeta `_hash` (ContactForm::hash()/shortcode()), nie
	 *    z numerycznego ID posta — ta meta jest mintowana WYŁĄCZNIE w save()
	 *    (Cf7FieldProvider::get_skipped_meta_keys() słusznie jej nie kopiuje, bo
	 *    musi być unikalna per formularz). Bez tego kroku klon zostaje bez
	 *    żadnego hasha i shortcode wychodzi z pustym id="".
	 * 2. Tytuł formularza to wewnętrzna etykieta administracyjna (nie treść
	 *    publiczna jak tytuł strony) — dopisujemy język w nawiasie, żeby dało się
	 *    odróżnić klon od oryginału na liście "Formularze kontaktowe".
	 */
	public function finish_form_clone( int $new_post_id, int $source_post_id, string $target_lang ): void {
		if ( Cf7FieldProvider::POST_TYPE !== get_post_type( $new_post_id ) ) {
			return;
		}

		if ( function_exists( 'wpcf7_generate_contact_form_hash' ) ) {
			add_post_meta( $new_post_id, '_hash', wpcf7_generate_contact_form_hash( $new_post_id ), true );
		}

		$post = get_post( $new_post_id );
		if ( $post ) {
			wp_update_post( [
				'ID'         => $new_post_id,
				'post_title' => wp_slash( $post->post_title ) . ' (' . strtoupper( $target_lang ) . ')',
			] );
		}
	}

	/**
	 * Obsługuje shortcode `[contact-form-7 id="12"]` (z cudzysłowami i bez) oraz blok
	 * Gutenberga. Osadzenia po haszu zamiast ID są pomijane — hasz jest unikalny dla
	 * formularza i nie da się go wyliczyć z identyfikatora tłumaczenia.
	 */
	private function replace_form_ids( string $content, PostRelationManager $relations, string $target_lang ): string {
		$patterns = [
			'/(\[contact-form-7[^\]]*?\bid=")(\d+)(")/i',
			'/(\[contact-form-7[^\]]*?\bid=)(\d+)(\b)/i',
			'#(wp:contact-form-7/[^{]*\{[^}]*?"id"\s*:\s*")(\d+)(")#i',
			'#(wp:contact-form-7/[^{]*\{[^}]*?"id"\s*:\s*)(\d+)()#i',
		];

		foreach ( $patterns as $pattern ) {
			$content = (string) preg_replace_callback(
				$pattern,
				static function ( array $matches ) use ( $relations, $target_lang ): string {
					$form_id = (int) $matches[2];

					if ( Cf7FieldProvider::POST_TYPE !== get_post_type( $form_id ) ) {
						return $matches[0];
					}

					$translation = $relations->get_translation( $form_id, $target_lang );

					return $translation
						? $matches[1] . $translation . $matches[3]
						: $matches[0];
				},
				$content
			);
		}

		return $content;
	}
}
