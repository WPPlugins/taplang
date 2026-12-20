<?php

namespace TapLang\REST;

use TapLang\Admin\ChangesDiffRenderer;
use TapLang\Core\ContentCloner;
use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;
use TapLang\Core\SyncTracker;
use TapLang\Helpers\SecurityHelper;
use TapLang\Translation\PostTranslator;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

class TranslationEndpoint {

	private const NAMESPACE = 'taplang/v1';

	public function __construct( private readonly LanguageManager $language_manager ) {}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/clone',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'clone_post' ],
				'permission_callback' => [ $this, 'can_clone' ],
				'args'                => [
					'post_id'     => [
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
					'target_lang' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					],
					'auto_translate' => [
						'type'    => 'boolean',
						'default' => true,
					],
					'fields' => [
						'type'    => 'array',
						'items'   => [ 'type' => 'string' ],
						// Pusta lista = rdzeń + wszyscy aktywni providerzy pól (PostTranslator::default_fields()).
						'default' => [],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/translate',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'translate_text' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => [
					'text'        => [ 'required' => true, 'type' => 'string' ],
					'source_lang' => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ],
					'target_lang' => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/translate-post',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'translate_post' ],
				'permission_callback' => [ $this, 'can_translate_post' ],
				'args'                => [
					'post_id'        => [
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
					'source_post_id' => [
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'default'           => 0,
					],
					'fields'         => [
						'type'    => 'array',
						'items'   => [ 'type' => 'string' ],
						// Pusta lista = rdzeń + wszyscy aktywni providerzy pól (PostTranslator::default_fields()).
						'default' => [],
					],
					'only_fields'    => [
						'type'    => 'array',
						'items'   => [ 'type' => 'string' ],
						'default' => [],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/translatable-fields/(?P<post_id>\d+)',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_translatable_fields' ],
				'permission_callback' => [ $this, 'can_list_fields' ],
				'args'                => [
					'post_id'        => [
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
					// Istniejące tłumaczenie — lista obejmie wtedy także wartości do skopiowania.
					'translation_id' => [
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'default'           => 0,
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/changes/(?P<post_id>\d+)',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_changes' ],
				'permission_callback' => [ $this, 'can_view_changes' ],
				'args'                => [
					'post_id' => [
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
				],
			]
		);
	}

	public function clone_post( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post_id     = $request->get_param( 'post_id' );
		$target_lang = $request->get_param( 'target_lang' );

		$cloner      = new ContentCloner( new PostRelationManager(), new TranslationService() );
		$new_post_id = $cloner->clone_post(
			$post_id,
			$target_lang,
			(bool) $request->get_param( 'auto_translate' ),
			(array) $request->get_param( 'fields' )
		);

		if ( is_wp_error( $new_post_id ) ) {
			return $new_post_id;
		}

		return new \WP_REST_Response( [
			'post_id'  => $new_post_id,
			'edit_url' => \TapLang\Helpers\LanguageHelper::get_edit_url( $new_post_id ),
		], 201 );
	}

	public function translate_text( \WP_REST_Request $request ): \WP_REST_Response {
		$service = new TranslationService();
		$result  = $service->translate(
			(string) $request->get_param( 'text' ),
			(string) $request->get_param( 'source_lang' ),
			(string) $request->get_param( 'target_lang' )
		);

		return new \WP_REST_Response( [
			'success'         => $result->success,
			'translated_text' => $result->translated_text,
			'error'           => $result->error_message,
			'provider'        => $result->provider_used,
		] );
	}

	public function translate_post( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post_id = (int) $request->get_param( 'post_id' );

		// To samo ustalenie oryginału co w can_translate_post().
		$source_post_id = SecurityHelper::source_post_id( $post_id, (int) $request->get_param( 'source_post_id' ) );

		if ( ! $source_post_id || ! get_post( $source_post_id ) ) {
			return new \WP_Error( 'no_source', __( 'Original to translate from was not found.', 'taplang' ), [ 'status' => 400 ] );
		}

		$source_lang = ( new PostRelationManager() )->get_post_language( $source_post_id ) ?: (string) get_option( 'taplang_default_language', '' );
		$target_lang = ( new PostRelationManager() )->get_post_language( $post_id ) ?: $source_lang;

		$translator = new PostTranslator( new TranslationService() );
		$summary    = $translator->translate_into(
			$source_post_id,
			$post_id,
			$source_lang,
			$target_lang,
			(array) $request->get_param( 'fields' ),
			(array) $request->get_param( 'only_fields' )
		);

		return new \WP_REST_Response( [ 'fields' => $summary, 'errors' => $translator->get_last_errors() ] );
	}

	/**
	 * Lista pól posta źródłowego, jakie „Przetłumacz całą stronę" wyśle do API —
	 * potrzebna klientowi wyłącznie po to, by podzielić pracę na paczki i pokazać
	 * postęp (X z N) zamiast jednego długiego, niemego żądania.
	 */
	public function get_translatable_fields( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post_id = (int) $request->get_param( 'post_id' );

		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'not_found', __( 'Post not found.', 'taplang' ), [ 'status' => 404 ] );
		}

		// Ta sama lista co w wykrywaniu zmian — w tym pominięcie kategorii wyłączonych
		// filtrem `taplang_translatable_fields` (np. treść strony z Elementora).
		$tracker        = new SyncTracker();
		$leaves         = $tracker->collect_source_leaves( $post_id );
		$translation_id = (int) $request->get_param( 'translation_id' );

		$keys = $translation_id
			? $tracker->full_translation_fields( $translation_id, $leaves )
			: array_keys( array_filter( $leaves, static fn( array $leaf ): bool => empty( $leaf['copy'] ) ) );

		$fields = array_map(
			static fn( string $field_key ): array => [ 'key' => $field_key, 'label' => ChangesDiffRenderer::label_for( $field_key ) ],
			$keys
		);

		return new \WP_REST_Response( [ 'fields' => $fields ] );
	}

	public function get_changes( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post_id = (int) $request->get_param( 'post_id' );

		$changed = ( new SyncTracker() )->get_changed_fields( $post_id );

		return new \WP_REST_Response( [ 'changed_fields' => $changed ] );
	}

	/**
	 * /clone tworzy nowy szkic (wp_insert_post) — wymaga edycji oryginału
	 * i prawa tworzenia wpisów jego typu.
	 */
	public function can_clone( \WP_REST_Request $request ): bool|\WP_Error {
		return SecurityHelper::can_clone_post( (int) $request['post_id'] ) ? true : self::forbidden();
	}

	/**
	 * /translate-post zapisuje przetłumaczone pola we wpisie docelowym. Tekst
	 * oryginału trafia do wpisu, który wołający może czytać — więc oryginał musi być
	 * dla niego czytelny: zarówno podany wprost, jak i zapisany w meta tłumaczenia
	 * (inaczej odczytałby np. cudzy wpis prywatny).
	 */
	public function can_translate_post( \WP_REST_Request $request ): bool|\WP_Error {
		$post_id = (int) $request['post_id'];

		return current_user_can( 'edit_post', $post_id ) && SecurityHelper::can_read_source( $post_id, (int) $request['source_post_id'] )
			? true
			: self::forbidden();
	}

	/** /changes zwraca teksty oryginału (stare i nowe) — edycja tłumaczenia i odczyt oryginału. */
	public function can_view_changes( \WP_REST_Request $request ): bool|\WP_Error {
		$post_id = (int) $request['post_id'];

		return current_user_can( 'edit_post', $post_id ) && SecurityHelper::can_read_source( $post_id ) ? true : self::forbidden();
	}

	/**
	 * Lista pól (same klucze i etykiety) konkretnego wpisu — tylko dla kogoś, kto może go
	 * edytować. Przy podanym tłumaczeniu lista zdradza, czego w nim brakuje, więc trzeba
	 * móc edytować także je.
	 */
	public function can_list_fields( \WP_REST_Request $request ): bool|\WP_Error {
		$translation_id = (int) $request['translation_id'];

		return current_user_can( 'edit_post', (int) $request['post_id'] ) && ( ! $translation_id || current_user_can( 'edit_post', $translation_id ) )
			? true
			: self::forbidden();
	}

	/**
	 * /translate tłumaczy podany tekst i niczego nie czyta ani nie zapisuje
	 * w bazie, więc wystarcza rola, która może pisać wpisy.
	 */
	public function check_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	private static function forbidden(): \WP_Error {
		return new \WP_Error(
			'rest_forbidden',
			__( 'You do not have permission to do this.', 'taplang' ),
			[ 'status' => rest_authorization_required_code() ]
		);
	}
}
