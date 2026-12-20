<?php

namespace TapLang\Integrations\WpmlConfig;

defined( 'ABSPATH' ) || exit;

/**
 * Czyta plik `wpml-config.xml` — format, w którym motywy i wtyczki opisują, co
 * w nich jest do tłumaczenia (ten sam plik czyta WPML i Polylang).
 *
 * Wynik (tablica, wszystkie sekcje zawsze obecne):
 * - `custom_fields` / `custom_term_fields`: akcja => klucze meta (`translate`, `copy`, `copy-once`, `ignore`),
 * - `post_types` / `taxonomies`: slug => 0|1|2 (atrybut `translate`),
 * - `admin_texts`: drzewo nazw opcji i podkluczy; liść = [], `*` = dowolny klucz,
 * - `blocks`: nazwa bloku => ścieżki atrybutów (np. `[ 'options', '*' ]`),
 * - `elementor_widgets`: widgetType => pola w formacie ElementorDataWalker::DEFAULT_WIDGET_FIELDS.
 *
 * Klasa jest czysta (bez WP) — testowalna jednostkowo. Odczyt bez sieci i encji zewnętrznych.
 */
final class WpmlConfigParser {

	private const MAX_DEPTH = 8;

	/** Akcje pól własnych, które coś dla nas znaczą. */
	private const FIELD_ACTIONS = [ 'translate', 'copy', 'copy-once', 'ignore' ];

	/** Rodzaje kluczy/pól, które nie są tekstem do przeczytania (adresy, obrazki). */
	private const NON_TEXT_TYPES = [ 'link', 'media' ];

	/** @return array<string,mixed> pusta konfiguracja */
	public static function empty(): array {
		return [
			'custom_fields'      => array_fill_keys( self::FIELD_ACTIONS, [] ),
			'custom_term_fields' => array_fill_keys( self::FIELD_ACTIONS, [] ),
			'post_types'         => [],
			'taxonomies'         => [],
			'admin_texts'        => [],
			'blocks'             => [],
			'elementor_widgets'  => [],
		];
	}

	/** @return array<string,mixed>|null null = to nie jest poprawny wpml-config.xml */
	public static function parse( string $xml ): ?array {
		if ( '' === trim( $xml ) || ! function_exists( 'simplexml_load_string' ) ) {
			return null;
		}

		$previous = libxml_use_internal_errors( true );
		$root     = simplexml_load_string( $xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $root instanceof \SimpleXMLElement || 'wpml-config' !== $root->getName() ) {
			return null;
		}

		$config = self::empty();

		$config['custom_fields']      = self::fields( (array) $root->xpath( 'custom-fields/custom-field' ) );
		$config['custom_term_fields'] = self::fields( (array) $root->xpath( 'custom-term-fields/custom-term-field' ) );
		$config['post_types']         = self::switches( (array) $root->xpath( 'custom-types/custom-type' ) );
		$config['taxonomies']         = self::switches( (array) $root->xpath( 'taxonomies/taxonomy' ) );

		foreach ( $root->{'admin-texts'} as $section ) {
			$config['admin_texts'] = self::merge_trees( $config['admin_texts'], self::key_tree( $section, 0 ) );
		}

		foreach ( $root->{'gutenberg-blocks'} as $section ) {
			foreach ( $section->{'gutenberg-block'} as $block ) {
				$type = trim( (string) $block['type'] );
				if ( '' === $type || '1' !== trim( (string) $block['translate'] ) ) {
					continue;
				}

				$paths = self::key_paths( $block, [], 0 );
				if ( ! empty( $paths ) ) {
					$config['blocks'][ $type ] = $paths;
				}
			}
		}

		foreach ( $root->{'elementor-widgets'} as $section ) {
			foreach ( $section->widget as $widget ) {
				$type   = self::widget_type( $widget );
				$fields = self::widget_fields( $widget );
				if ( '' !== $type && ! empty( $fields ) ) {
					$config['elementor_widgets'][ $type ] = $fields;
				}
			}
		}

		return $config;
	}

	/**
	 * Skleja konfiguracje wielu plików. Przy konflikcie akcji pola wygrywa `translate`
	 * (lepiej przetłumaczyć za dużo niż zostawić tekst w języku oryginału).
	 *
	 * @param array<string,mixed>[] $configs
	 * @return array<string,mixed>
	 */
	public static function merge( array $configs ): array {
		$merged = self::empty();

		foreach ( $configs as $config ) {
			foreach ( [ 'custom_fields', 'custom_term_fields' ] as $section ) {
				foreach ( self::FIELD_ACTIONS as $action ) {
					$merged[ $section ][ $action ] = array_values( array_unique( array_merge( $merged[ $section ][ $action ], $config[ $section ][ $action ] ?? [] ) ) );
				}
			}

			foreach ( [ 'post_types', 'taxonomies' ] as $section ) {
				foreach ( (array) ( $config[ $section ] ?? [] ) as $slug => $mode ) {
					$merged[ $section ][ $slug ] = max( (int) ( $merged[ $section ][ $slug ] ?? 0 ), (int) $mode );
				}
			}

			$merged['admin_texts']       = self::merge_trees( $merged['admin_texts'], (array) ( $config['admin_texts'] ?? [] ) );
			$merged['blocks']            = array_merge( $merged['blocks'], (array) ( $config['blocks'] ?? [] ) );
			$merged['elementor_widgets'] = array_merge( $merged['elementor_widgets'], (array) ( $config['elementor_widgets'] ?? [] ) );
		}

		foreach ( [ 'custom_fields', 'custom_term_fields' ] as $section ) {
			$translate = $merged[ $section ]['translate'];
			foreach ( [ 'copy', 'copy-once', 'ignore' ] as $action ) {
				$merged[ $section ][ $action ] = array_values( array_diff( $merged[ $section ][ $action ], $translate ) );
			}
		}

		return $merged;
	}

	/**
	 * Czy klucz pasuje do wzorca z pliku (`*` = dowolny ciąg, jak w WPML).
	 */
	public static function matches( string $pattern, string $key ): bool {
		if ( ! str_contains( $pattern, '*' ) ) {
			return $pattern === $key;
		}

		$regex = '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '$/';

		return (bool) preg_match( $regex, $key );
	}

	/**
	 * @param \SimpleXMLElement[] $nodes
	 * @return array<string,string[]> akcja => klucze
	 */
	private static function fields( array $nodes ): array {
		$out = array_fill_keys( self::FIELD_ACTIONS, [] );

		foreach ( $nodes as $node ) {
			$key    = trim( (string) $node );
			$action = strtolower( trim( (string) $node['action'] ) );
			if ( '' === $key || preg_match( '/\s/', $key ) || ! in_array( $action, self::FIELD_ACTIONS, true ) ) {
				continue;
			}

			$out[ $action ][] = $key;
		}

		return array_map( static fn( array $keys ): array => array_values( array_unique( $keys ) ), $out );
	}

	/**
	 * @param \SimpleXMLElement[] $nodes
	 * @return array<string,int> slug => tryb
	 */
	private static function switches( array $nodes ): array {
		$out = [];

		foreach ( $nodes as $node ) {
			$slug = trim( (string) $node );
			if ( '' !== $slug ) {
				$out[ $slug ] = (int) trim( (string) $node['translate'] );
			}
		}

		return $out;
	}

	/** @return array<string,array<mixed>> nazwa => poddrzewo (liść = []) */
	private static function key_tree( \SimpleXMLElement $parent, int $depth ): array {
		$tree = [];
		if ( $depth > self::MAX_DEPTH ) {
			return $tree;
		}

		foreach ( $parent->key as $key ) {
			$name = trim( (string) $key['name'] );
			if ( '' === $name ) {
				continue;
			}

			$tree[ $name ] = self::merge_trees( $tree[ $name ] ?? [], self::key_tree( $key, $depth + 1 ) );
		}

		return $tree;
	}

	/**
	 * @param array<string,array<mixed>> $a
	 * @param array<string,array<mixed>> $b
	 * @return array<string,array<mixed>>
	 */
	private static function merge_trees( array $a, array $b ): array {
		foreach ( $b as $name => $children ) {
			if ( ! isset( $a[ $name ] ) ) {
				$a[ $name ] = $children;
			} elseif ( [] === $a[ $name ] || [] === $children ) {
				// Liść = cała wartość — szerszy zakres wygrywa.
				$a[ $name ] = [];
			} else {
				$a[ $name ] = self::merge_trees( $a[ $name ], $children );
			}
		}

		return $a;
	}

	/**
	 * Ścieżki atrybutów bloku z zagnieżdżonych `<key>`; klucze adresów i obrazków pomijane.
	 *
	 * @param string[] $prefix
	 * @return string[][]
	 */
	private static function key_paths( \SimpleXMLElement $parent, array $prefix, int $depth ): array {
		$paths = [];
		if ( $depth > self::MAX_DEPTH ) {
			return $paths;
		}

		foreach ( $parent->key as $key ) {
			$name = trim( (string) $key['name'] );
			if ( '' === $name || in_array( strtolower( trim( (string) $key['type'] ) ), self::NON_TEXT_TYPES, true ) ) {
				continue;
			}

			$path     = array_merge( $prefix, [ $name ] );
			$children = self::key_paths( $key, $path, $depth + 1 );
			if ( count( $key->key ) > 0 ) {
				$paths = array_merge( $paths, $children );
			} else {
				$paths[] = $path;
			}
		}

		return $paths;
	}

	private static function widget_type( \SimpleXMLElement $widget ): string {
		foreach ( $widget->conditions->condition ?? [] as $condition ) {
			if ( 'widgetType' === trim( (string) $condition['key'] ) && '' !== trim( (string) $condition ) ) {
				return trim( (string) $condition );
			}
		}

		return trim( (string) $widget['name'] );
	}

	/** @return array<int|string,mixed> */
	private static function widget_fields( \SimpleXMLElement $widget ): array {
		$fields = [];

		foreach ( $widget->fields->field ?? [] as $field ) {
			$name = self::text_field_name( $field );
			if ( null !== $name ) {
				$fields[] = $name;
			}
		}

		foreach ( $widget->{'fields-in-item'} as $item ) {
			$repeater = trim( (string) $item['items_of'] );
			if ( '' === $repeater ) {
				continue;
			}

			$sub = [];
			foreach ( $item->field as $field ) {
				$name = self::text_field_name( $field );
				if ( null !== $name ) {
					$sub[] = $name;
				}
			}

			if ( ! empty( $sub ) ) {
				$fields[ $repeater ] = array_values( array_unique( array_merge( (array) ( $fields[ $repeater ] ?? [] ), $sub ) ) );
			}
		}

		return $fields;
	}

	/**
	 * Nazwa ustawienia z tekstem albo null. `key_of` wskazuje podklucz kontrolki
	 * (np. `url` linku albo `id` obrazka) — to nigdy nie jest tekst do tłumaczenia.
	 */
	private static function text_field_name( \SimpleXMLElement $field ): ?string {
		$name   = trim( (string) $field );
		$editor = strtoupper( trim( (string) $field['editor_type'] ) );

		if ( '' === $name || '' !== trim( (string) $field['key_of'] ) || in_array( $editor, [ 'LINK', 'MEDIA' ], true ) ) {
			return null;
		}

		return $name;
	}
}
