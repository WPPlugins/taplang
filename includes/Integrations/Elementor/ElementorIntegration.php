<?php

namespace TapLang\Integrations\Elementor;

use TapLang\Core\Loader;
use TapLang\Integrations\Contracts\IntegrationInterface;

defined( 'ABSPATH' ) || exit;

class ElementorIntegration implements IntegrationInterface {

	public function get_id(): string {
		return 'elementor';
	}

	public function get_label(): string {
		return __( 'Elementor', 'taplang' );
	}

	public function get_description(): string {
		return __( 'Translates texts in Elementor widgets — headings, text, buttons, tabs, accordions, lists and more — and skips the post content on pages built with Elementor, which Elementor regenerates itself.', 'taplang' );
	}

	public function is_available(): bool {
		return ElementorFieldProvider::is_elementor_loaded();
	}

	public function register( Loader $loader ): void {
		$loader->add_filter( 'taplang_translatable_fields', $this, 'exclude_elementor_content', 10, 2 );
		$loader->add_filter( 'taplang_sync_translation_on_save', $this, 'keep_changes_on_save', 10, 2 );
		$loader->add_action( 'elementor/widgets/register', $this, 'register_widgets' );

		( new ElementorEditorPanel() )->register( $loader );
		( new ElementorRetranslate() )->register( $loader );
	}

	/** @param \Elementor\Widgets_Manager $widgets_manager */
	public function register_widgets( $widgets_manager ): void {
		$widgets_manager->register( new LanguageSwitcherWidget() );
	}

	public function get_field_providers(): array {
		return [ new ElementorFieldProvider() ];
	}

	/**
	 * Gdy post jest zbudowany w Elementorze, `post_content` zawiera wygenerowaną
	 * przez builder tekstową kopię strony, a nie tekst pisany przez redaktora —
	 * tłumaczenie go i tak zostałoby nadpisane przy następnym zapisie w Elementorze.
	 *
	 * Właściwe teksty siedzą w meta `_elementor_data` i tłumaczy je
	 * ElementorFieldProvider (on też odświeża kopię tekstową na tłumaczeniu).
	 *
	 * @param string[] $fields kategorie pól: title, content, excerpt, id providerów
	 * @return string[]
	 */
	public function exclude_elementor_content( array $fields, \WP_Post $post ): array {
		if ( ! ElementorFieldProvider::is_builder_post( $post->ID ) ) {
			return $fields;
		}

		return array_values( array_diff( $fields, [ 'content' ] ) );
	}

	/**
	 * Zapis tłumaczenia w Elementorze to zwykle drobna poprawka, a nie „przetłumaczyłem
	 * wszystkie zmiany oryginału” — więc nie czyści listy zmian. Robią to jawne akcje
	 * panelu TapLang: „Przetłumacz zaznaczone” i „Zostaw jak jest”.
	 */
	public function keep_changes_on_save( bool $sync, int $post_id ): bool {
		return $sync && ! ElementorFieldProvider::is_builder_post( $post_id );
	}
}
