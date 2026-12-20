<?php

namespace TapLang\InPlace;

defined( 'ABSPATH' ) || exit;

/**
 * Pola tłumaczone w miejscu — dla posta i dla termu.
 *
 * Każde pole opisuje:
 * - `label`  — etykieta w panelu,
 * - `type`   — rodzaj kontrolki: text | slug | textarea | editor,
 * - `source` — callable( int $id ): string, wartość w języku źródłowym,
 * - `hash`   — czy zmiana źródła ma oznaczać tłumaczenie jako nieaktualne,
 * - `mt`     — tłumaczenie maszynowe: 'text', 'html' albo false (np. slug — wynika z tytułu).
 *
 * @phpstan-type Field array{label:string,type:string,source:callable,hash:bool,mt:string|false}
 */
final class FieldRegistry {

	/** @return array<string,array{label:string,type:string,source:callable,hash:bool,mt:string|false}> */
	public static function post_fields( string $post_type ): array {
		$fields = [
			'title'   => [
				'label'  => __( 'Title', 'taplang' ),
				'type'   => 'text',
				'source' => static fn( int $id ): string => (string) get_post_field( 'post_title', $id, 'raw' ),
				'hash'   => true,
				'mt'     => 'text',
			],
			'slug'    => [
				'label'  => __( 'Slug (URL)', 'taplang' ),
				'type'   => 'slug',
				'source' => static fn( int $id ): string => urldecode( (string) get_post_field( 'post_name', $id, 'raw' ) ),
				'hash'   => false,
				'mt'     => false,
			],
			'excerpt' => [
				'label'  => __( 'Excerpt', 'taplang' ),
				'type'   => 'editor',
				'source' => static fn( int $id ): string => (string) get_post_field( 'post_excerpt', $id, 'raw' ),
				'hash'   => true,
				'mt'     => 'html',
			],
			'content' => [
				'label'  => __( 'Content', 'taplang' ),
				'type'   => 'editor',
				'source' => static fn( int $id ): string => (string) get_post_field( 'post_content', $id, 'raw' ),
				'hash'   => true,
				'mt'     => 'html',
			],
		];

		/**
		 * Pola tłumaczone w miejscu dla danego typu treści. Integracja może zmienić etykiety,
		 * usunąć pola (np. warianty produktu mają tylko opis) albo dodać własne z meta.
		 *
		 * @param array<string,array> $fields
		 * @param string              $post_type
		 */
		return self::normalize( (array) apply_filters( 'taplang_inplace_post_fields', $fields, $post_type ) );
	}

	/** @return array<string,array{label:string,type:string,source:callable,hash:bool,mt:string|false}> */
	public static function term_fields( string $taxonomy ): array {
		$fields = [
			'name'        => [
				'label'  => __( 'Name', 'taplang' ),
				'type'   => 'text',
				'source' => static fn( int $id ): string => (string) get_term_field( 'name', $id, '', 'raw' ),
				'hash'   => true,
				'mt'     => 'text',
			],
			'slug'        => [
				'label'  => __( 'Slug (URL)', 'taplang' ),
				'type'   => 'slug',
				'source' => static fn( int $id ): string => urldecode( (string) get_term_field( 'slug', $id, '', 'raw' ) ),
				'hash'   => false,
				'mt'     => false,
			],
			'description' => [
				'label'  => __( 'Description', 'taplang' ),
				'type'   => 'textarea',
				'source' => static fn( int $id ): string => (string) get_term_field( 'description', $id, '', 'raw' ),
				'hash'   => true,
				'mt'     => 'html',
			],
		];

		/**
		 * Pola tłumaczone w miejscu dla termów danej taksonomii.
		 *
		 * @param array<string,array> $fields
		 * @param string              $taxonomy
		 */
		return self::normalize( (array) apply_filters( 'taplang_inplace_term_fields', $fields, $taxonomy ) );
	}

	/**
	 * Odrzuca pola bez źródła i uzupełnia brakujące klucze — filtr jest publiczny.
	 *
	 * @param array<mixed> $fields
	 * @return array<string,array{label:string,type:string,source:callable,hash:bool,mt:string|false}>
	 */
	private static function normalize( array $fields ): array {
		$clean = [];

		foreach ( $fields as $key => $field ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z0-9_]+$/', $key ) || ! is_array( $field ) || ! is_callable( $field['source'] ?? null ) ) {
				continue;
			}

			$type = (string) ( $field['type'] ?? 'text' );
			$mt   = $field['mt'] ?? 'text';

			$clean[ $key ] = [
				'label'  => (string) ( $field['label'] ?? $key ),
				'type'   => in_array( $type, [ 'text', 'slug', 'textarea', 'editor' ], true ) ? $type : 'text',
				'source' => $field['source'],
				'hash'   => (bool) ( $field['hash'] ?? ( 'slug' !== $type ) ),
				'mt'     => in_array( $mt, [ 'text', 'html' ], true ) ? $mt : false,
			];
		}

		return $clean;
	}
}
