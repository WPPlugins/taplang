<?php

namespace TapLang\Admin;

use TapLang\Core\Language;

defined( 'ABSPATH' ) || exit;

/**
 * Plakietki języków w kolumnie „Tłumaczenia” — jeden wygląd dla list wpisów,
 * termów i obiektów tłumaczonych w miejscu: flaga + kod w kolorze statusu.
 */
final class LanguageBadges {

	/**
	 * Wstawia kolumnę zaraz po nazwie — tam, gdzie wzrok szuka statusu pozycji.
	 *
	 * @param array<string,string> $columns
	 * @return array<string,string>
	 */
	public static function insert_column( array $columns, string $key, string $label ): array {
		$result = [];
		foreach ( $columns as $column => $title ) {
			$result[ $column ] = $title;
			if ( in_array( $column, [ 'name', 'title' ], true ) ) {
				$result[ $key ] = $label;
			}
		}

		if ( ! isset( $result[ $key ] ) ) {
			$result[ $key ] = $label;
		}

		return $result;
	}

	/**
	 * @param array<int,array{
	 *     code:string,
	 *     status:string,
	 *     title:string,
	 *     url?:string,
	 *     self?:bool,
	 *     draft?:bool,
	 *     create?:array{kind:string,id:int,taxonomy?:string,lang_name:string}|null
	 * }> $items
	 */
	public static function render( array $items ): string {
		$html = '';
		foreach ( $items as $item ) {
			$html .= self::badge( $item );
		}

		return '' === $html ? '' : '<div class="taplang-badges">' . $html . '</div>';
	}

	/** @param array<string,mixed> $item */
	private static function badge( array $item ): string {
		$code    = (string) $item['code'];
		$classes = 'taplang-badge ' . TranslationStatus::css_class( (string) $item['status'] );
		if ( ! empty( $item['self'] ) ) {
			$classes .= ' is-self';
		}
		if ( ! empty( $item['draft'] ) ) {
			$classes .= ' is-draft';
		}

		$inner = Language::get_flag_img( $code ) . '<span>' . esc_html( strtoupper( $code ) ) . '</span>';
		$title = (string) $item['title'];
		$url   = (string) ( $item['url'] ?? '' );

		if ( '' !== $url ) {
			return sprintf(
				'<a class="%1$s" href="%2$s" title="%3$s" aria-label="%3$s">%4$s</a>',
				esc_attr( $classes ),
				esc_url( $url ),
				esc_attr( $title ),
				$inner
			);
		}

		$create = $item['create'] ?? null;
		if ( is_array( $create ) ) {
			return sprintf(
				'<button type="button" class="%1$s taplang-create-btn" data-kind="%2$s" data-object-id="%3$d" data-taxonomy="%4$s" data-target-lang="%5$s" data-lang-name="%6$s" title="%7$s" aria-label="%7$s">%8$s</button>',
				esc_attr( $classes ),
				esc_attr( (string) $create['kind'] ),
				(int) $create['id'],
				esc_attr( (string) ( $create['taxonomy'] ?? '' ) ),
				esc_attr( $code ),
				esc_attr( (string) $create['lang_name'] ),
				esc_attr( $title ),
				$inner
			);
		}

		return sprintf(
			'<span class="%1$s" title="%2$s" aria-label="%2$s">%3$s</span>',
			esc_attr( $classes ),
			esc_attr( $title ),
			$inner
		);
	}
}
