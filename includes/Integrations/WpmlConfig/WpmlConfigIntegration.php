<?php

namespace TapLang\Integrations\WpmlConfig;

use TapLang\Core\Loader;
use TapLang\Integrations\Contracts\BulkSourceProviderInterface;
use TapLang\Integrations\Contracts\IntegrationInterface;
use TapLang\Translation\Bulk\MissingMetaFieldsSource;

defined( 'ABSPATH' ) || exit;

/**
 * Pliki `wpml-config.xml` dołączane przez motywy i wtyczki — jeden mechanizm dla
 * wielu wtyczek naraz (tak robi też Polylang):
 *
 * - `custom-fields` (translate) → pola tłumaczone przy klonie, w diffie i w kolejce,
 *   `ignore` → niekopiowane na tłumaczenie,
 * - `custom-term-fields` (translate) → meta termów tłumaczone razem z nazwą,
 * - `custom-types` (translate=1) → niepubliczne typy treści objęte wtyczką (publiczne
 *   włącza się w Ustawieniach),
 * - `admin-texts` → teksty opcji na liście „Teksty” (tylko wskazane podklucze),
 * - `gutenberg-blocks` → atrybuty bloków (treść HTML bloku tłumaczy się i tak),
 * - `elementor-widgets` → pola widżetów Elementora innych wtyczek.
 *
 * Sekcje `taxonomies`, `shortcodes` i `language-switcher-settings` nie są czytane —
 * taksonomie wynikają z typów treści, a reszta nie ma odpowiednika w TapLang.
 */
class WpmlConfigIntegration implements IntegrationInterface, BulkSourceProviderInterface {

	public function get_id(): string {
		return 'wpml_config';
	}

	public function get_label(): string {
		return __( 'wpml-config.xml files', 'taplang' );
	}

	public function get_description(): string {
		$description = __( 'Reads the translation settings that themes and plugins ship in wpml-config.xml: custom fields, option texts, block attributes, and Elementor widgets.', 'taplang' );

		$sources = array_keys( WpmlConfigLoader::sources() );
		if ( empty( $sources ) ) {
			return $description;
		}

		/* translators: %s: comma-separated list of plugin or theme folders */
		return $description . ' ' . sprintf( __( 'Found in: %s.', 'taplang' ), implode( ', ', $sources ) );
	}

	public function is_available(): bool {
		return WpmlConfigLoader::has_any();
	}

	public function register( Loader $loader ): void {
		$loader->add_filter( 'taplang_elementor_widget_fields', $this, 'filter_elementor_widget_fields' );
		$loader->add_filter( 'taplang_translatable_block_attrs', $this, 'filter_block_attrs' );
		$loader->add_filter( 'taplang_translatable_term_meta', $this, 'filter_term_meta' );
		$loader->add_filter( 'taplang_option_string_paths', $this, 'filter_option_paths' );
		$loader->add_filter( 'taplang_enabled_post_types', $this, 'filter_enabled_post_types' );
	}

	public function get_field_providers(): array {
		$fields = WpmlConfigLoader::config()['custom_fields'];

		return [ new WpmlConfigFieldProvider( $fields['translate'], $fields['ignore'] ) ];
	}

	public function get_bulk_sources(): array {
		$providers = $this->get_field_providers();
		if ( ! $providers[0]->is_available() ) {
			return [];
		}

		return [
			new MissingMetaFieldsSource(
				$providers[0],
				'wpml_config_fields',
				$this->get_label(),
				__( 'Empty custom fields in existing translations', 'taplang' )
			),
		];
	}

	/**
	 * Widżety z plików dochodzą do listy; pól zdefiniowanych już w TapLang (widżety
	 * rdzenia Elementora) nie nadpisują.
	 *
	 * @param array<string,array<mixed>> $fields
	 * @return array<string,array<mixed>>
	 */
	public function filter_elementor_widget_fields( $fields ): array {
		return (array) $fields + WpmlConfigLoader::config()['elementor_widgets'];
	}

	/**
	 * @param array<string,string[][]> $attrs nazwa bloku => ścieżki atrybutów
	 * @return array<string,string[][]>
	 */
	public function filter_block_attrs( $attrs ): array {
		return (array) $attrs + WpmlConfigLoader::config()['blocks'];
	}

	/**
	 * @param string[] $keys
	 * @return string[]
	 */
	public function filter_term_meta( $keys ): array {
		return array_values( array_unique( array_merge( (array) $keys, WpmlConfigLoader::config()['custom_term_fields']['translate'] ) ) );
	}

	/**
	 * @param array<string,array<mixed>> $paths
	 * @return array<string,array<mixed>>
	 */
	public function filter_option_paths( $paths ): array {
		return (array) $paths + WpmlConfigLoader::config()['admin_texts'];
	}

	/**
	 * Niepubliczne typy oznaczone do tłumaczenia (np. treść banera cookies). Publiczne
	 * zostają pod kontrolą przełączników w Ustawieniach.
	 *
	 * @param array<string,\WP_Post_Type> $types
	 * @return array<string,\WP_Post_Type>
	 */
	public function filter_enabled_post_types( $types ): array {
		$types = (array) $types;

		foreach ( WpmlConfigLoader::config()['post_types'] as $slug => $mode ) {
			if ( $mode < 1 || isset( $types[ $slug ] ) ) {
				continue;
			}

			$object = get_post_type_object( (string) $slug );
			if ( $object instanceof \WP_Post_Type && ! $object->public ) {
				$types[ $slug ] = $object;
			}
		}

		return $types;
	}
}
