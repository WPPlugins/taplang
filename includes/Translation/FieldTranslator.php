<?php

namespace TapLang\Translation;

use TapLang\Integrations\Acf\AcfBlockData;

defined( 'ABSPATH' ) || exit;

class FieldTranslator {

	/**
	 * Parsuje bloki Gutenberga i tłumaczy tylko teksty, zachowując strukturę.
	 */
	public static function translate_gutenberg_content( string $content, string $src, string $tgt, TranslationService $service ): string {
		if ( ! function_exists( 'parse_blocks' ) || ! has_blocks( $content ) ) {
			$result = $service->translate( $content, $src, $tgt );
			return $result->success ? $result->translated_text : $content;
		}

		$blocks = parse_blocks( $content );
		$blocks = self::translate_blocks_recursive( $blocks, $src, $tgt, $service );

		return serialize_blocks( $blocks );
	}

	/** @param array<mixed> $blocks
	 *  @return array<mixed> */
	private static function translate_blocks_recursive( array $blocks, string $src, string $tgt, TranslationService $service ): array {
		foreach ( $blocks as &$block ) {
			if ( ! empty( $block['innerContent'] ) ) {
				$html_attrs = self::html_attributes_for_block( $block['blockName'] ?? '' );

				foreach ( $block['innerContent'] as &$chunk ) {
					if ( ! is_string( $chunk ) ) {
						continue;
					}

					foreach ( $html_attrs as $attr ) {
						$chunk = self::translate_html_attribute( $chunk, $attr, $src, $tgt, $service );
					}

					$chunk = self::translate_html_chunk( $chunk, $src, $tgt, $service );
				}
				unset( $chunk );
				$block['innerHTML'] = implode( '', array_filter( $block['innerContent'], 'is_string' ) );
			}

			$attr_paths = self::attribute_paths_for_block( (string) ( $block['blockName'] ?? '' ) );
			if ( ! empty( $attr_paths ) && ! empty( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
				foreach ( $attr_paths as $path ) {
					$block['attrs'] = self::translate_attribute_path( $block['attrs'], (array) $path, $src, $tgt, $service );
				}
			}

			if ( ! empty( $block['attrs'] ) && str_starts_with( (string) ( $block['blockName'] ?? '' ), 'acf/' ) && ! empty( $block['attrs']['data'] ) && is_array( $block['attrs']['data'] ) ) {
				$block['attrs']['data'] = AcfBlockData::translate(
					$block['attrs']['data'],
					static fn( string $text ): ?string => self::translate_preserving_space( $text, $src, $tgt, $service )
				);
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = self::translate_blocks_recursive( $block['innerBlocks'], $src, $tgt, $service );
			}
		}
		return $blocks;
	}

	/** Znaczniki formatowania wewnątrz zdania — tłumaczone razem z tekstem, żeby zdanie nie rozpadło się na kawałki. */
	private const INLINE_TAGS = [ 'a', 'abbr', 'b', 'bdi', 'bdo', 'br', 'cite', 'code', 'del', 'dfn', 'em', 'i', 'ins', 'kbd', 'mark', 'q', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var' ];

	/**
	 * Tłumaczy fragment HTML bloku (`innerContent`), zostawiając znaczniki na miejscu.
	 *
	 * Akapit z formatowaniem (`Ala <strong>ma</strong> kota`) idzie do API w całości —
	 * osobno tłumaczone kawałki gubią sens zdania. Gdy API zgubi albo dołoży znacznik,
	 * albo fragment ma strukturę blokową (tabela, lista), każdy węzeł tekstu tłumaczy
	 * się osobno.
	 */
	public static function translate_html_chunk( string $chunk, string $src, string $tgt, TranslationService $service ): string {
		if ( '' === trim( wp_strip_all_tags( $chunk ) ) ) {
			return $chunk;
		}

		// Zewnętrzny znacznik bloku (`<p class="…">` … `</p>`) zostaje nietknięty.
		$open  = '';
		$inner = $chunk;
		$close = '';
		if ( preg_match( '#^(\s*<([a-z][a-z0-9-]*)\b[^>]*>)(.*)(</\2>\s*)$#is', $chunk, $m ) ) {
			$open  = $m[1];
			$inner = $m[3];
			$close = $m[4];
		}

		$tags = self::tag_names( $inner );
		if ( ! array_diff( $tags, self::INLINE_TAGS ) ) {
			$translated = self::translate_preserving_space( $inner, $src, $tgt, $service );
			if ( null !== $translated && self::tag_list( $translated ) === self::tag_list( $inner ) ) {
				return wp_kses_post( $open . $translated . $close );
			}
		}

		$result = preg_replace_callback(
			'/>([^<]+)</',
			static function ( array $matches ) use ( $src, $tgt, $service ): string {
				$translated = self::translate_preserving_space( $matches[1], $src, $tgt, $service );
				return null === $translated ? $matches[0] : '>' . $translated . '<';
			},
			'>' . $chunk . '<'
		);

		return wp_kses_post( substr( (string) $result, 1, -1 ) );
	}

	/** Tłumaczy tekst bez białych znaków na brzegach i odkłada je z powrotem; null = nic do tłumaczenia albo błąd. */
	private static function translate_preserving_space( string $text, string $src, string $tgt, TranslationService $service ): ?string {
		$trimmed = trim( $text );
		if ( '' === $trimmed || ! preg_match( '/\p{L}/u', wp_strip_all_tags( $trimmed ) ) ) {
			return null;
		}

		$result = $service->translate( $trimmed, $src, $tgt );
		if ( ! $result->success || '' === trim( $result->translated_text ) ) {
			return null;
		}

		$lead  = substr( $text, 0, strlen( $text ) - strlen( ltrim( $text ) ) );
		$trail = substr( $text, strlen( rtrim( $text ) ) );

		return $lead . trim( $result->translated_text ) . $trail;
	}

	/** @return string[] nazwy znaczników (małymi literami, bez powtórzeń) */
	private static function tag_names( string $html ): array {
		preg_match_all( '#</?([a-z][a-z0-9-]*)#i', $html, $m );

		return array_values( array_unique( array_map( 'strtolower', $m[1] ) ) );
	}

	/** Posortowana lista znaczników (z atrybutami) — do sprawdzenia, czy API ich nie zmieniło. */
	private static function tag_list( string $html ): array {
		preg_match_all( '#<[^<>]+>#', $html, $m );
		$tags = $m[0];
		sort( $tags );

		return $tags;
	}

	/**
	 * Atrybuty bloku (komentarz `<!-- wp:… {…} -->`) z tekstem widocznym na stronie —
	 * np. etykieta pola formularza, której nie ma w HTML-u bloku. Ścieżka to lista
	 * kluczy, `*` = każdy element tablicy.
	 *
	 * @return array<int,string[]>
	 */
	private static function attribute_paths_for_block( string $block_name ): array {
		static $map = null;
		if ( null === $map ) {
			/**
			 * @param array<string,string[][]> $map nazwa bloku => ścieżki atrybutów, np.
			 *                                      [ 'jetpack/field-select' => [ [ 'label' ], [ 'options', '*' ] ] ]
			 */
			$map = (array) apply_filters( 'taplang_translatable_block_attrs', [] );
		}

		return '' !== $block_name && isset( $map[ $block_name ] ) ? (array) $map[ $block_name ] : [];
	}

	/**
	 * @param array<mixed> $data
	 * @param string[]     $path
	 * @return array<mixed>
	 */
	public static function translate_attribute_path( array $data, array $path, string $src, string $tgt, TranslationService $service ): array {
		$key = array_shift( $path );
		if ( null === $key ) {
			return $data;
		}

		$keys = '*' === $key ? array_keys( $data ) : ( array_key_exists( $key, $data ) ? [ $key ] : [] );

		foreach ( $keys as $k ) {
			if ( ! empty( $path ) ) {
				if ( is_array( $data[ $k ] ) ) {
					$data[ $k ] = self::translate_attribute_path( $data[ $k ], $path, $src, $tgt, $service );
				}
				continue;
			}

			if ( is_string( $data[ $k ] ) ) {
				$translated = self::translate_preserving_space( $data[ $k ], $src, $tgt, $service );
				if ( null !== $translated ) {
					$data[ $k ] = $translated;
				}
			}
		}

		return $data;
	}

	/** @return string[] */
	private static function html_attributes_for_block( string $block_name ): array {
		$defaults = [
			'core/image' => [ 'alt' ],
		];
		$map = apply_filters( 'taplang_translatable_block_attributes', $defaults );
		return $map[ $block_name ] ?? [];
	}

	private static function translate_html_attribute( string $html, string $attr, string $src, string $tgt, TranslationService $service ): string {
		return preg_replace_callback(
			'/\b' . preg_quote( $attr, '/' ) . '="([^"]*)"/',
			static function ( array $matches ) use ( $src, $tgt, $service ): string {
				$value = trim( $matches[1] );
				if ( '' === $value ) {
					return $matches[0];
				}
				$result = $service->translate( $value, $src, $tgt );
				if ( ! $result->success ) {
					return $matches[0];
				}
				return str_replace( $matches[1], esc_attr( $result->translated_text ), $matches[0] );
			},
			$html
		) ?? $html;
	}
}
