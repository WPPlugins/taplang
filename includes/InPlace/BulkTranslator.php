<?php

namespace TapLang\InPlace;

use TapLang\Core\LanguageManager;
use TapLang\Helpers\LanguageHelper;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

/**
 * Tłumaczenie maszynowe obiektu w miejscu z kolejki (akcja masowa na liście produktów,
 * kategorii, wartości atrybutów…).
 *
 * Wypełnia wyłącznie BRAKUJĄCE pola — tekstów wpisanych lub poprawionych ręcznie nie
 * nadpisuje. Pusty slug powstaje z przetłumaczonej nazwy. Status „aktualne” ustawiany
 * jest tylko wtedy, gdy tłumaczenie nie było nieaktualne — inaczej ostrzeżenie
 * o zmianach w oryginale musi zostać, bo stare pola nie zostały ponownie przetłumaczone.
 */
final class BulkTranslator {

	private ?Translator $translator;

	public function __construct( ?Translator $translator = null, private readonly ?LanguageManager $languages = null ) {
		$this->translator = $translator;
	}

	/**
	 * Czy obiekt ma czego brakować w danym języku — wszystko poza statusem „aktualne”.
	 * Produkt aktualny, ale z nieprzetłumaczonym wariantem, też się liczy.
	 *
	 * @param string $object_type 'post' albo 'term'
	 */
	public static function needs_translation( string $object_type, int $id, string $lang ): bool {
		if ( 'term' === $object_type ) {
			$term   = get_term( $id );
			$fields = $term instanceof \WP_Term ? FieldRegistry::term_fields( (string) $term->taxonomy ) : [];
		} else {
			$fields = FieldRegistry::post_fields( (string) get_post_type( $id ) );
		}

		if ( TranslationStore::STATUS_CURRENT !== TranslationStore::status( $object_type, $id, $lang, $fields ) ) {
			return true;
		}

		$post = 'post' === $object_type ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		/** Ten sam filtr co w translate_post() — obiekty tłumaczone razem z postem. */
		foreach ( (array) apply_filters( 'taplang_inplace_bulk_children', [], $post ) as $child_id ) {
			$child_type = (string) get_post_type( (int) $child_id );
			if ( TranslationStore::STATUS_CURRENT !== TranslationStore::status( 'post', (int) $child_id, $lang, FieldRegistry::post_fields( $child_type ) ) ) {
				return true;
			}
		}

		return false;
	}

	public function translate_post( int $post_id, string $lang ): void {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || ! LanguageHelper::is_inplace_post_type( $post->post_type ) ) {
			throw new \RuntimeException( esc_html__( 'The source post does not exist.', 'taplang' ) );
		}

		$errors = $this->translate_post_object( $post, $lang );

		/**
		 * Obiekty tłumaczone razem z postem w akcji masowej — np. warianty produktu.
		 *
		 * @param int[]    $children
		 * @param \WP_Post $post
		 */
		foreach ( (array) apply_filters( 'taplang_inplace_bulk_children', [], $post ) as $child_id ) {
			$child = get_post( (int) $child_id );
			if ( $child instanceof \WP_Post && LanguageHelper::is_inplace_post_type( $child->post_type ) ) {
				$errors = array_merge( $errors, $this->translate_post_object( $child, $lang ) );
			}
		}

		$this->fail_on( $errors );
	}

	public function translate_term( int $term_id, string $lang ): void {
		$term = get_term( $term_id );
		if ( ! $term instanceof \WP_Term || ! LanguageHelper::is_inplace_taxonomy( (string) $term->taxonomy ) ) {
			throw new \RuntimeException( esc_html__( 'The source term does not exist.', 'taplang' ) );
		}

		$taxonomy = (string) $term->taxonomy;
		$this->fail_on(
			$this->translate_object(
				'term',
				$term_id,
				FieldRegistry::term_fields( $taxonomy ),
				$lang,
				static fn( string $slug ): string => SlugService::unique_term_slug( $slug, $term_id, $taxonomy, $lang )
			)
		);
	}

	/** @return string[] błędy */
	private function translate_post_object( \WP_Post $post, string $lang ): array {
		$post_id   = $post->ID;
		$post_type = $post->post_type;

		return $this->translate_object(
			'post',
			$post_id,
			FieldRegistry::post_fields( $post_type ),
			$lang,
			static fn( string $slug ): string => SlugService::unique_post_slug( $slug, $post_id, $post_type, $lang )
		);
	}

	/**
	 * @param array<string,array{type:string,source:callable,hash:bool,mt:string|false}> $fields
	 * @param callable(string):string                                                   $unique_slug
	 * @return string[] błędy dostawcy tłumaczeń
	 */
	private function translate_object( string $object_type, int $id, array $fields, string $lang, callable $unique_slug ): array {
		$source   = TranslationStore::source_values( $id, $fields );
		$existing = TranslationStore::get_all( $object_type, $id, $lang, array_keys( $fields ) );

		$items = [];
		foreach ( $fields as $key => $field ) {
			if ( false !== $field['mt'] && '' !== trim( $source[ $key ] ) && '' === trim( $existing[ $key ] ) ) {
				$items[ $key ] = [
					'value' => $source[ $key ],
					'mt'    => (string) $field['mt'],
				];
			}
		}

		$needs_slug = isset( $fields['slug'] ) && '' === trim( $existing['slug'] );
		if ( empty( $items ) && ! $needs_slug ) {
			return [];
		}

		$result = empty( $items ) ? [ 'values' => [], 'errors' => [] ] : $this->translator()->translate( $items, $this->default_language(), $lang );

		$values = [];
		foreach ( $result['values'] as $key => $value ) {
			$values[ $key ] = TranslationsSaver::sanitize( $fields[ $key ]['type'], (string) $value );
		}

		if ( $needs_slug ) {
			$name_key = isset( $fields['title'] ) ? 'title' : 'name';
			$base     = (string) ( $values[ $name_key ] ?? $existing[ $name_key ] ?? '' );
			if ( '' !== trim( $base ) ) {
				$values['slug'] = $unique_slug( $base );
			}
		}

		$stored_hash  = TranslationStore::stored_hash( $object_type, $id, $lang );
		$current_hash = TranslationStore::source_hash( $source, $fields );

		if ( TranslationStore::save( $object_type, $id, $lang, $values )
			&& ( '' === $stored_hash || $stored_hash === $current_hash ) ) {
			TranslationStore::mark_current( $object_type, $id, $lang, $current_hash );
		}

		return array_values( $result['errors'] );
	}

	/** @param string[] $errors */
	private function fail_on( array $errors ): void {
		$errors = array_values( array_unique( array_filter( $errors ) ) );
		if ( ! empty( $errors ) ) {
			throw new \RuntimeException( esc_html( implode( '; ', $errors ) ) );
		}
	}

	private function translator(): Translator {
		if ( null === $this->translator ) {
			$service = new TranslationService();
			if ( 'manual' === $service->get_provider()->get_provider_name() ) {
				throw new \RuntimeException( esc_html__( 'Automatic translation is turned off. Choose a translation provider in TapLang settings.', 'taplang' ) );
			}
			$this->translator = new Translator( $service );
		}

		return $this->translator;
	}

	private function default_language(): string {
		$default = ( $this->languages ?? new LanguageManager() )->get_default_language();

		return $default ? $default->code : (string) get_option( 'taplang_default_language', '' );
	}
}
