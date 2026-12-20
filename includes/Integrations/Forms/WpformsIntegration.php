<?php

namespace TapLang\Integrations\Forms;

use TapLang\Core\Loader;
use TapLang\Database\StringsTable;
use TapLang\Helpers\LanguageHelper;
use TapLang\Integrations\Contracts\BulkSourceProviderInterface;
use TapLang\Integrations\Contracts\IntegrationInterface;
use TapLang\Strings\StringRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * WPForms.
 *
 * Formularz zostaje jeden — wspólne pola, ustawienia, wpisy i integracje dla wszystkich
 * języków. Jego teksty trafiają na ekran „Teksty” (grupa `wpforms`) i tam się je
 * tłumaczy, ręcznie albo maszynowo; na stronie i przy wysyłce (walidacja, potwierdzenie,
 * powiadomienia e-mail) podmieniane są na wersję w języku odwiedzającego. Tak samo
 * działa WPML String Translation — klony formularzy rozbiłyby listę wpisów, a WPForms
 * nie ma hooka, którym dałoby się podmienić osadzony formularz na inny.
 */
class WpformsIntegration implements IntegrationInterface, BulkSourceProviderInterface {

	public const GROUP   = 'wpforms';
	public const CONTEXT = 'wpforms';

	public function get_id(): string {
		return 'wpforms';
	}

	public function get_label(): string {
		return __( 'WPForms', 'taplang' );
	}

	public function get_description(): string {
		return __( 'Form labels, placeholders, choices, buttons, confirmation messages, and notification emails are translated on the Strings screen and shown in the visitor’s language. The form, its settings, and its entries stay shared by all languages.', 'taplang' );
	}

	public function is_available(): bool {
		return defined( 'WPFORMS_VERSION' );
	}

	public function register( Loader $loader ): void {
		$loader->add_filter( 'wpforms_frontend_form_data', $this, 'translate_form_data', 20 );
		$loader->add_filter( 'wpforms_process_before_form_data', $this, 'translate_form_data', 20 );
		$loader->add_action( 'wpforms_save_form', $this, 'register_saved_form', 10, 2 );
	}

	public function get_field_providers(): array {
		return [];
	}

	public function get_bulk_sources(): array {
		return [ new WpformsBulkSource() ];
	}

	/**
	 * Teksty formularza w języku odwiedzającego. Przy okazji formularz jest „widziany”
	 * — jego teksty nie wypadną z rejestru jako nieużywane.
	 *
	 * @param mixed $form_data
	 * @return mixed
	 */
	public function translate_form_data( $form_data ) {
		if ( ! is_array( $form_data ) ) {
			return $form_data;
		}

		self::register_texts( $form_data );

		$manager = LanguageHelper::get_manager();
		$current = $manager->get_current_language()->code;
		$default = $manager->get_default_language()?->code;
		if ( $current === $default ) {
			return $form_data;
		}

		$map = StringsTable::map_for_language( $current );
		if ( empty( $map ) ) {
			return $form_data;
		}

		return WpformsFormTexts::apply(
			$form_data,
			static function ( string $path, string $text ) use ( $map ): string {
				$translated = $map[ StringsTable::hash( $text, self::CONTEXT ) ] ?? '';
				return '' !== trim( $translated ) ? $translated : $text;
			}
		);
	}

	/**
	 * Zapis w kreatorze — nowe teksty od razu widać na ekranie „Teksty”.
	 *
	 * @param mixed $form_id
	 * @param mixed $form    tablica z `post_content` (JSON) albo dane formularza
	 */
	public function register_saved_form( $form_id, $form ): void {
		$content   = is_array( $form ) ? ( $form['post_content'] ?? '' ) : '';
		$form_data = is_string( $content ) && '' !== $content ? json_decode( wp_unslash( $content ), true ) : null;

		if ( ! is_array( $form_data ) ) {
			$form_data = self::load_form_data( (int) $form_id );
		}

		if ( is_array( $form_data ) ) {
			self::register_texts( $form_data );
			StringRegistry::flush();
		}
	}

	/** @param array<string,mixed> $form_data */
	public static function register_texts( array $form_data ): void {
		foreach ( WpformsFormTexts::collect( $form_data ) as $text ) {
			StringRegistry::register( $text, self::GROUP, self::CONTEXT );
		}
	}

	/** @return array<string,mixed>|null */
	public static function load_form_data( int $form_id ): ?array {
		$content = (string) get_post_field( 'post_content', $form_id );
		$data    = '' !== $content ? json_decode( $content, true ) : null;

		return is_array( $data ) ? $data : null;
	}
}
