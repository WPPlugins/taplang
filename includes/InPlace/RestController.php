<?php

namespace TapLang\InPlace;

use TapLang\Core\LanguageManager;
use TapLang\Helpers\LanguageHelper;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

/**
 * POST taplang/v1/inplace/translate — tłumaczy maszynowo pola obiektu w miejscu
 * i zwraca wyniki do zakładki. Niczego nie zapisuje: tłumacz przegląda tekst
 * i zapisuje go zwykłym „Aktualizuj”.
 */
final class RestController {

	private const NAMESPACE = 'taplang/v1';

	public function __construct(
		private readonly LanguageManager $languages,
		private readonly ?Translator $translator = null
	) {}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/inplace/translate',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'translate' ],
				'permission_callback' => [ $this, 'can_edit' ],
				'args'                => [
					'object_type' => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [ 'post', 'term' ],
					],
					'object_id'   => [
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
					'lang'        => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					],
					'extra_keys'  => [
						'type'    => 'array',
						'items'   => [ 'type' => 'string' ],
						'default' => [],
					],
				],
			]
		);
	}

	public function can_edit( \WP_REST_Request $request ): bool {
		$id = (int) $request['object_id'];

		if ( 'term' === $request['object_type'] ) {
			$term = get_term( $id );

			return $term instanceof \WP_Term && LanguageHelper::is_inplace_taxonomy( (string) $term->taxonomy ) && current_user_can( 'edit_term', $id );
		}

		$type = (string) get_post_type( $id );

		return LanguageHelper::is_inplace_post_type( $type ) && current_user_can( 'edit_post', $id );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public function translate( \WP_REST_Request $request ) {
		$object_type = (string) $request['object_type'];
		$id          = (int) $request['object_id'];
		$lang        = (string) $request['lang'];
		$default     = $this->languages->get_default_language();

		if ( ! $default || $lang === $default->code || ! $this->languages->get_language( $lang ) ) {
			return new \WP_Error( 'taplang_invalid_language', __( 'Unknown target language.', 'taplang' ), [ 'status' => 400 ] );
		}

		$translator = $this->translator;
		if ( null === $translator ) {
			$service = new TranslationService();

			// Tryb ręczny „tłumaczy” na ten sam tekst — wpisanie oryginału do zakładki tylko by zmyliło.
			if ( 'manual' === $service->get_provider()->get_provider_name() ) {
				return new \WP_Error(
					'taplang_manual_provider',
					__( 'Automatic translation is turned off. Choose a translation provider in TapLang settings.', 'taplang' ),
					[ 'status' => 400 ]
				);
			}

			$translator = new Translator( $service );
		}

		$fields = 'term' === $object_type
			? FieldRegistry::term_fields( (string) get_term( $id )->taxonomy )
			: FieldRegistry::post_fields( (string) get_post_type( $id ) );

		$items = [];
		foreach ( $fields as $key => $field ) {
			if ( false !== $field['mt'] ) {
				$items[ $key ] = [
					'value' => (string) call_user_func( $field['source'], $id ),
					'mt'    => (string) $field['mt'],
				];
			}
		}

		$extra_keys = array_values( array_filter( array_map( 'strval', (array) $request['extra_keys'] ) ) );
		if ( ! empty( $extra_keys ) ) {
			/**
			 * Dodatkowe teksty do przetłumaczenia razem z obiektem — np. opisy wariantów
			 * produktu (klucze `variation:{id}:description`). Integracja MUSI sama sprawdzić,
			 * czy klucz należy do obiektu i czy użytkownik może go edytować.
			 *
			 * @param array<string,array{value:string,mt:string}> $extra
			 * @param string[]                                    $extra_keys klucze, o które prosi panel
			 * @param string                                      $object_type
			 * @param int                                         $id
			 */
			$extra = (array) apply_filters( 'taplang_inplace_translate_extra', [], $extra_keys, $object_type, $id );
			foreach ( $extra as $key => $item ) {
				if ( in_array( $key, $extra_keys, true ) && is_array( $item ) && isset( $item['value'] ) ) {
					$items[ (string) $key ] = [
						'value' => (string) $item['value'],
						'mt'    => 'html' === ( $item['mt'] ?? '' ) ? 'html' : 'text',
					];
				}
			}
		}

		$result = $translator->translate( $items, $default->code, $lang );

		$name_key = 'term' === $object_type ? 'name' : 'title';
		$slug     = isset( $fields['slug'], $result['values'][ $name_key ] ) ? sanitize_title( $result['values'][ $name_key ] ) : '';

		return rest_ensure_response(
			[
				'values' => (object) $result['values'],
				'errors' => (object) $result['errors'],
				'slug'   => $slug,
			]
		);
	}
}
