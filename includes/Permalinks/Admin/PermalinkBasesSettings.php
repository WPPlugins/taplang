<?php

namespace TapLang\Permalinks\Admin;

use TapLang\Core\Language;
use TapLang\Core\LanguageManager;
use TapLang\Permalinks\BaseRewriter;
use TapLang\Permalinks\PermalinkBaseRegistry;
use TapLang\Permalinks\PermalinkBaseStore;
use TapLang\Permalinks\PermalinkBaseTranslator;

defined( 'ABSPATH' ) || exit;

/**
 * Tłumaczenia baz na Ustawienia → Bezpośrednie odnośniki, pod polami WordPressa
 * i WooCommerce. Zapis razem z formularzem rdzenia (ten sam nonce i przycisk).
 */
final class PermalinkBasesSettings {

	public const SECTION = 'taplang-permalink-bases';

	private const FIELD = 'taplang_permalink_bases';

	private const AJAX_NONCE = 'taplang_permalink_bases_translate';

	public function __construct( private readonly LanguageManager $languages ) {}

	/** Adres sekcji — z Przeglądu. */
	public static function url(): string {
		return admin_url( 'options-permalink.php#' . self::SECTION );
	}

	/** load-options-permalink.php — przed obsługą formularza przez rdzeń. */
	public function on_load(): void {
		$this->maybe_save();

		if ( ! PermalinkBaseRegistry::all() || ! $this->secondary_languages() ) {
			return;
		}

		add_settings_section( self::SECTION, __( 'URL bases in other languages', 'taplang' ), [ $this, 'render' ], 'permalink' );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
	}

	public function enqueue(): void {
		wp_enqueue_script(
			'taplang-permalink-bases',
			TAPLANG_URL . 'assets/js/permalink-bases.js',
			[ 'jquery' ],
			TAPLANG_VERSION,
			true
		);
		wp_localize_script( 'taplang-permalink-bases', 'tapLangPermalinkBases', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( self::AJAX_NONCE ),
			'i18n'    => [
				'working' => __( 'Translating…', 'taplang' ),
				/* translators: %d: number of fields filled in by automatic translation */
				'done'    => __( 'Filled in: %d. Check the bases and click "Save Changes".', 'taplang' ),
				'nothing' => __( 'Every base already has a translation.', 'taplang' ),
				'error'   => __( 'Connection error. Please try again.', 'taplang' ),
			],
		] );
	}

	public function render(): void {
		$languages = $this->secondary_languages();
		$stored    = PermalinkBaseStore::all();

		$groups = [];
		foreach ( PermalinkBaseRegistry::all() as $prefix => $entry ) {
			$groups[ $entry['group'] ][ (string) $prefix ] = $entry;
		}

		echo '<div id="' . esc_attr( self::SECTION ) . '" class="taplang-permalink-bases">';
		echo '<p>' . esc_html__( 'The beginning of product, category and tag addresses in each language. Leave a field empty to use the base above.', 'taplang' ) . '</p>';

		foreach ( $groups as $group => $entries ) {
			echo '<h3>' . esc_html( (string) $group ) . '</h3>';
			echo '<table class="form-table" role="presentation"><tbody>';

			foreach ( $entries as $prefix => $entry ) {
				$labels = implode( ', ', array_column( $entry['objects'], 'label' ) );

				echo '<tr><th scope="row">' . esc_html( $labels ) . '<br><code>/' . esc_html( rawurldecode( $prefix ) ) . '/</code></th><td>';
				foreach ( $languages as $code => $language ) {
					$id = 'taplang-base-' . md5( $prefix ) . '-' . $code;
					printf(
						'<p><label for="%1$s" style="display:inline-block;min-width:9em">%2$s</label> <input type="text" id="%1$s" class="regular-text code taplang-permalink-base" name="%3$s" value="%4$s" placeholder="%5$s" data-prefix="%6$s" data-lang="%7$s"></p>',
						esc_attr( $id ),
						esc_html( $this->language_label( $language ) ),
						esc_attr( self::FIELD . '[' . $prefix . '][' . $code . ']' ),
						esc_attr( rawurldecode( $stored[ $prefix ][ $code ] ?? '' ) ),
						esc_attr( rawurldecode( $prefix ) ),
						esc_attr( $prefix ),
						esc_attr( (string) $code )
					);
				}
				echo '</td></tr>';
			}

			echo '</tbody></table>';
		}

		echo '<p><button type="button" class="button" id="taplang-permalink-bases-auto">' . esc_html__( 'Fill in empty fields automatically', 'taplang' ) . '</button> ';
		echo '<span class="spinner" style="float:none"></span> <span class="description" id="taplang-permalink-bases-status" aria-live="polite"></span></p>';
		echo '</div>';
	}

	/** wp_ajax_taplang_translate_permalink_base — tłumaczy jedną bazę, niczego nie zapisuje. */
	public function handle_translate(): void {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ], 403 );
		}

		$prefix = isset( $_POST['prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['prefix'] ) ) : '';
		$lang   = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '';
		if ( ! in_array( $prefix, PermalinkBaseRegistry::prefixes(), true ) || ! isset( $this->secondary_languages()[ $lang ] ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid request.', 'taplang' ) ], 400 );
		}

		try {
			$value = ( new PermalinkBaseTranslator( null, $this->languages ) )->translate( $prefix, $lang );
		} catch ( \RuntimeException $e ) {
			wp_send_json_error( [ 'message' => $e->getMessage() ] );
		}

		wp_send_json_success( [ 'value' => rawurldecode( $value ) ] );
	}

	/** Zapis razem z formularzem rdzenia — tylko gdy przyszły nasze pola. */
	private function maybe_save(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce sprawdzany niżej, tym samym kluczem co rdzeń
		if ( ! isset( $_POST[ self::FIELD ] ) || ! ( isset( $_POST['permalink_structure'] ) || isset( $_POST['category_base'] ) ) ) {
			return;
		}

		check_admin_referer( 'update-permalink' );
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$posted = map_deep( wp_unslash( (array) $_POST[ self::FIELD ] ), 'sanitize_text_field' );
		$codes  = array_keys( $this->secondary_languages() );

		$translations = [];
		foreach ( PermalinkBaseRegistry::prefixes() as $prefix ) {
			$row = isset( $posted[ $prefix ] ) && is_array( $posted[ $prefix ] ) ? $posted[ $prefix ] : [];
			foreach ( $codes as $code ) {
				$translations[ $prefix ][ $code ] = BaseRewriter::sanitize( (string) ( $row[ $code ] ?? '' ) );
			}
		}

		$reserved = array_values( array_filter( array_map(
			static fn( Language $language ) => $language->url_slug,
			$this->languages->get_languages()
		) ) );

		$errors = BaseRewriter::validate( $translations, PermalinkBaseRegistry::prefixes(), $reserved );
		foreach ( $errors as $error ) {
			// Wartość odrzucona — zostaje poprzednia.
			$translations[ $error['source'] ][ $error['lang'] ] = PermalinkBaseStore::get( $error['source'], $error['lang'] );
			add_settings_error( 'taplang_permalink_bases', 'taplang_permalink_base_' . $error['code'], $this->error_message( $error ) );
		}

		// Rdzeń pokazuje „zaktualizowano” tylko bez żadnych błędów — a pozostałe pola zapisał.
		if ( $errors ) {
			add_settings_error( 'taplang_permalink_bases', 'taplang_permalink_bases_saved', __( 'The other permalink settings have been saved.', 'taplang' ), 'success' );
		}

		PermalinkBaseStore::save( $translations );
	}

	/** @param array{source:string,lang:string,value:string,code:string,other:string} $error */
	private function error_message( array $error ): string {
		$language = $this->languages->get_language( $error['lang'] );
		$name     = $language ? $language->name : $error['lang'];

		if ( 'reserved' === $error['code'] ) {
			return sprintf(
				/* translators: 1: translated URL base, 2: language name, 3: language slug used in addresses */
				__( 'The base "%1$s" (%2$s) was not saved: it starts with "%3$s", which is a language prefix in addresses.', 'taplang' ),
				rawurldecode( $error['value'] ),
				$name,
				$error['other']
			);
		}

		return sprintf(
			/* translators: 1: translated URL base, 2: language name, 3: another URL base */
			__( 'The base "%1$s" (%2$s) was not saved: it is already used by the base "%3$s". Each base needs its own address in every language.', 'taplang' ),
			rawurldecode( $error['value'] ),
			$name,
			rawurldecode( $error['other'] )
		);
	}

	/** @return array<string,Language> */
	private function secondary_languages(): array {
		$default = (string) get_option( 'taplang_default_language', '' );

		return array_filter(
			$this->languages->get_languages(),
			static fn( $language, $code ) => $code !== $default,
			ARRAY_FILTER_USE_BOTH
		);
	}

	private function language_label( Language $language ): string {
		return $language->native_name ?: $language->name;
	}
}
