<?php

namespace TapLang\Integrations\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Chodzenie po drzewie `_elementor_data` — bez WordPressa, żeby dało się to
 * testować na samym JSON-ie (jak Cf7FormParser).
 *
 * Elementor trzyma stronę jako drzewo elementów: `{id, elType, settings, elements}`
 * plus `widgetType` dla widżetów. Teksty siedzą w `settings` widżetu, część
 * w repeaterach (`settings.tabs[]`, każdy wiersz z własnym `_id`). Do tłumaczenia
 * idą wyłącznie ustawienia z listy dozwolonych — reszta to style, linki,
 * identyfikatory i liczby, których zmiana zepsułaby stronę.
 *
 * Identyfikatory liści opierają się na `id` elementu i `_id` wiersza repeatera,
 * a nie na pozycji w drzewie — przestawienie sekcji nie unieważnia tłumaczeń
 * ani listy zmian.
 */
final class ElementorDataWalker {

	/**
	 * Przetłumaczalne ustawienia widżetów darmowego Elementora (sprawdzone w 4.3.5).
	 * Pole proste: `'setting'`; repeater: `'repeater' => [ 'pole', … ]`.
	 *
	 * Celowo pominięte: prefiks/sufiks licznika (jednostki i symbole), adres mapy
	 * (zmienia geokodowanie), adresy URL, kotwice i identyfikatory CSS.
	 */
	public const DEFAULT_WIDGET_FIELDS = [
		'heading'          => [ 'title' ],
		'text-editor'      => [ 'editor' ],
		'button'           => [ 'text' ],
		'image'            => [ 'caption' ],
		'image-box'        => [ 'title_text', 'description_text' ],
		'icon-box'         => [ 'title_text', 'description_text' ],
		'testimonial'      => [ 'testimonial_content', 'testimonial_name', 'testimonial_job' ],
		'alert'            => [ 'alert_title', 'alert_description' ],
		'counter'          => [ 'title' ],
		'progress'         => [ 'title', 'inner_text' ],
		'star-rating'      => [ 'title' ],
		'divider'          => [ 'text' ],
		'text-path'        => [ 'text' ],
		'read-more'        => [ 'link_text' ],
		'image-carousel'   => [ 'carousel_name' ],
		'tabs'             => [ 'tabs' => [ 'tab_title', 'tab_content' ] ],
		'accordion'        => [ 'tabs' => [ 'tab_title', 'tab_content' ] ],
		'toggle'           => [ 'tabs' => [ 'tab_title', 'tab_content' ] ],
		'icon-list'        => [ 'icon_list' => [ 'text' ] ],
		'nested-tabs'      => [ 'tabs' => [ 'tab_title' ] ],
		'nested-accordion' => [ 'items' => [ 'item_title' ] ],
	];

	/** Pełny klucz pola (`elementor:` + leaf id) musi zmieścić się w VARCHAR(191) tabeli sync_state. */
	private const MAX_LEAF_ID_LENGTH = 170;

	/**
	 * Meta `_elementor_data` → drzewo elementów. Importery potrafią zapisać ją od razu
	 * jako tablicę; zepsuty JSON (np. klon z utraconymi ukośnikami) daje null.
	 *
	 * @return array<mixed>|null
	 */
	public static function decode( mixed $raw ): ?array {
		if ( is_array( $raw ) ) {
			return $raw;
		}

		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}

		$data = json_decode( $raw, true );

		return is_array( $data ) ? $data : null;
	}

	/**
	 * @param array<mixed>               $elements
	 * @param array<string,array<mixed>> $widget_fields widgetType => ustawienia (format DEFAULT_WIDGET_FIELDS)
	 * @return array<string,string> leaf_id => tekst, w kolejności drzewa
	 */
	public static function collect( array $elements, array $widget_fields ): array {
		$out  = [];
		$seen = [];
		$meta = [];

		self::walk( $elements, $widget_fields, null, $out, $seen, '', $meta );

		return $out;
	}

	/**
	 * To samo co collect(), ale z położeniem każdego liścia w drzewie — potrzebne,
	 * żeby edytor Elementora mógł podmienić tekst bezpośrednio w ustawieniach widżetu.
	 *
	 * @param array<mixed>               $elements
	 * @param array<string,array<mixed>> $widget_fields
	 * @return array<string,array{text:string,element:?string,setting?:string,repeater?:string,index?:int|string,item?:?string,field?:string}>
	 */
	public static function collect_meta( array $elements, array $widget_fields ): array {
		$out  = [];
		$seen = [];
		$meta = [];

		self::walk( $elements, $widget_fields, null, $out, $seen, '', $meta );

		foreach ( $meta as $leaf_id => $location ) {
			$meta[ $leaf_id ] = [ 'text' => $out[ $leaf_id ] ] + $location;
		}

		return $meta;
	}

	/**
	 * Drzewo $elements z podmienionymi tekstami. Podmieniane są wyłącznie wskazane
	 * liście — style, `__globals__`, `isInner` i wszystko inne zostaje nietknięte.
	 * Pusty (po trim) przekład zostawia oryginał.
	 *
	 * @param array<mixed>               $elements
	 * @param array<string,string>       $translated    leaf_id => tekst
	 * @param array<string,array<mixed>> $widget_fields
	 * @return array<mixed>
	 */
	public static function rebuild( array $elements, array $translated, array $widget_fields ): array {
		$out  = [];
		$seen = [];
		$meta = [];

		return self::walk( $elements, $widget_fields, $translated, $out, $seen, '', $meta );
	}

	/**
	 * Wspólne przejście dla collect() i rebuild() — dzięki temu oba nadają te same
	 * identyfikatory (także sufiksy kolizji `~n`) przy tym samym drzewie.
	 *
	 * @param array<mixed>               $elements
	 * @param array<string,array<mixed>> $widget_fields
	 * @param array<string,string>|null  $translated null = tylko zbieranie
	 * @param array<string,string>       $out
	 * @param array<string,int>          $seen
	 * @param array<string,array<string,mixed>> $meta położenie liści (collect_meta)
	 * @return array<mixed>
	 */
	private static function walk( array $elements, array $widget_fields, ?array $translated, array &$out, array &$seen, string $path, array &$meta ): array {
		foreach ( $elements as $index => $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			$element_path = '' === $path ? (string) $index : $path . '-' . $index;
			$type         = isset( $element['widgetType'] ) && is_string( $element['widgetType'] ) ? $element['widgetType'] : '';
			$fields       = '' !== $type && isset( $widget_fields[ $type ] ) ? (array) $widget_fields[ $type ] : [];

			if ( ! empty( $fields ) && isset( $element['settings'] ) && is_array( $element['settings'] ) ) {
				$prefix              = self::element_key( $element, $element_path ) . '.' . self::sanitize( $type );
				$element_id          = isset( $element['id'] ) && is_string( $element['id'] ) ? $element['id'] : null;
				$element['settings'] = self::walk_settings( $element['settings'], $fields, $prefix, $element_id, $translated, $out, $seen, $meta );
			}

			// Dzieci mają nie tylko sekcje, kolumny i kontenery — także widżety nested-tabs
			// i nested-accordion trzymają w `elements` całe kontenery z treścią zakładek.
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = self::walk( $element['elements'], $widget_fields, $translated, $out, $seen, $element_path, $meta );
			}

			$elements[ $index ] = $element;
		}

		return $elements;
	}

	/**
	 * @param array<mixed>              $settings
	 * @param array<mixed>              $fields
	 * @param string|null               $element_id `id` elementu (do położenia liści)
	 * @param array<string,string>|null $translated
	 * @param array<string,string>      $out
	 * @param array<string,int>         $seen
	 * @param array<string,array<string,mixed>> $meta
	 * @return array<mixed>
	 */
	private static function walk_settings( array $settings, array $fields, string $prefix, ?string $element_id, ?array $translated, array &$out, array &$seen, array &$meta ): array {
		$dynamic = isset( $settings['__dynamic__'] ) && is_array( $settings['__dynamic__'] ) ? $settings['__dynamic__'] : [];

		foreach ( $fields as $key => $spec ) {
			if ( ! is_array( $spec ) ) {
				$setting = (string) $spec;

				if ( array_key_exists( $setting, $settings ) ) {
					$settings[ $setting ] = self::leaf(
						$settings[ $setting ],
						! empty( $dynamic[ $setting ] ),
						$prefix . '.' . self::sanitize( $setting ),
						$translated,
						$out,
						$seen,
						$meta,
						[
							'element' => $element_id,
							'setting' => $setting,
						]
					);
				}
				continue;
			}

			$repeater = (string) $key;
			if ( ! isset( $settings[ $repeater ] ) || ! is_array( $settings[ $repeater ] ) ) {
				continue;
			}

			foreach ( $settings[ $repeater ] as $i => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				$item_key     = isset( $item['_id'] ) && is_string( $item['_id'] ) && 1 === preg_match( '/^[A-Za-z0-9_-]+$/', $item['_id'] ) ? $item['_id'] : '#' . $i;
				$item_dynamic = isset( $item['__dynamic__'] ) && is_array( $item['__dynamic__'] ) ? $item['__dynamic__'] : [];
				$item_prefix  = $prefix . '.' . self::sanitize( $repeater ) . '.' . $item_key;

				foreach ( $spec as $field ) {
					$field = (string) $field;
					if ( array_key_exists( $field, $item ) ) {
						$item[ $field ] = self::leaf(
							$item[ $field ],
							! empty( $item_dynamic[ $field ] ),
							$item_prefix . '.' . self::sanitize( $field ),
							$translated,
							$out,
							$seen,
							$meta,
							[
								'element'  => $element_id,
								'repeater' => $repeater,
								'index'    => $i,
								'item'     => isset( $item['_id'] ) && is_string( $item['_id'] ) ? $item['_id'] : null,
								'field'    => $field,
							]
						);
					}
				}

				$settings[ $repeater ][ $i ] = $item;
			}
		}

		return $settings;
	}

	/**
	 * Zbiera jedną wartość albo zwraca ją podmienioną na przekład.
	 *
	 * @param array<string,string>|null $translated
	 * @param array<string,string>      $out
	 * @param array<string,int>         $seen
	 * @param array<string,array<string,mixed>> $meta
	 * @param array<string,mixed>       $location gdzie leży wartość: element + pole albo repeater/wiersz/pole
	 */
	private static function leaf( mixed $value, bool $is_dynamic, string $leaf_id, ?array $translated, array &$out, array &$seen, array &$meta, array $location ): mixed {
		// Tag dynamiczny (np. tytuł wpisu) nadpisuje wartość przy renderowaniu —
		// tłumaczenie jej nic by nie zmieniło na stronie.
		if ( $is_dynamic || ! is_string( $value ) || ! self::has_text( $value ) ) {
			return $value;
		}

		$leaf_id          = self::unique( self::shorten( $leaf_id ), $seen );
		$out[ $leaf_id ]  = $value;
		$meta[ $leaf_id ] = $location;

		if ( null !== $translated && isset( $translated[ $leaf_id ] ) && '' !== trim( (string) $translated[ $leaf_id ] ) ) {
			return (string) $translated[ $leaf_id ];
		}

		return $value;
	}

	/** Same cyfry, `&nbsp;` czy pusty akapit to nie tekst do tłumaczenia. */
	private static function has_text( string $value ): bool {
		$plain = html_entity_decode( strip_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- czysta klasa bez WP, wynik służy tylko do szukania liter

		return 1 === preg_match( '/\p{L}/u', $plain );
	}

	/** @param array<mixed> $element */
	private static function element_key( array $element, string $element_path ): string {
		if ( isset( $element['id'] ) && is_string( $element['id'] ) && 1 === preg_match( '/^[A-Za-z0-9_-]+$/', $element['id'] ) ) {
			return $element['id'];
		}

		// Element bez poprawnego id (ręcznie spreparowany JSON) — pozycja w drzewie.
		return 'p' . $element_path;
	}

	/** Identyfikatory trafiają do `data-field-key="…"` w JS — bez cudzysłowów i ukośników. */
	private static function sanitize( string $part ): string {
		return (string) preg_replace( '/[^A-Za-z0-9_-]/', '_', $part );
	}

	private static function shorten( string $leaf_id ): string {
		if ( strlen( $leaf_id ) <= self::MAX_LEAF_ID_LENGTH ) {
			return $leaf_id;
		}

		return substr( $leaf_id, 0, self::MAX_LEAF_ID_LENGTH - 12 ) . '.h' . substr( md5( $leaf_id ), 0, 10 );
	}

	/**
	 * Zduplikowane id elementów (np. JSON sklejony ręcznie) dostają sufiks `~n`,
	 * żeby dwa liście nie nadpisywały sobie nawzajem przekładu.
	 *
	 * @param array<string,int> $seen
	 */
	private static function unique( string $leaf_id, array &$seen ): string {
		if ( ! isset( $seen[ $leaf_id ] ) ) {
			$seen[ $leaf_id ] = 1;
			return $leaf_id;
		}

		++$seen[ $leaf_id ];

		return $leaf_id . '~' . $seen[ $leaf_id ];
	}
}
