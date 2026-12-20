<?php

namespace TapLang\Integrations\Elementor;

use TapLang\Core\Loader;
use TapLang\Core\PostRelationManager;
use TapLang\Core\SyncTracker;
use TapLang\Helpers\SecurityHelper;
use TapLang\Translation\PostTranslator;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

/**
 * „Przetłumacz ponownie z oryginału” dla pojedynczego widżetu w edytorze Elementora.
 *
 * Serwer tylko tłumaczy teksty widżetu z oryginału i mówi, gdzie je wstawić —
 * nic nie zapisuje. Edytor podmienia ustawienia widżetu (Ctrl+Z działa), a zapis
 * idzie zwykłym „Aktualizuj”. Po zapisie pola, w których zapisany tekst jest naszym
 * tłumaczeniem, schodzą z listy zmian (snapshot_fields); jeśli tłumacz coś po
 * swojemu zmienił, pole zostaje na liście.
 */
class ElementorRetranslate {

	public const ROUTE = '/elementor-retranslate';

	/** Przetłumaczone w edytorze, a jeszcze niezapisane: leaf_id => tekst. */
	private const PENDING_TRANSIENT = 'taplang_el_retranslated_';

	public function register( Loader $loader ): void {
		$loader->add_action( 'rest_api_init', $this, 'register_route' );
		$loader->add_action( 'elementor/document/after_save', $this, 'sync_saved_fields', 10, 2 );
		$loader->add_action( 'elementor/element/common/_section_style/after_section_end', $this, 'add_panel_section' );
		$loader->add_action( 'elementor/element/common-optimized/_section_style/after_section_end', $this, 'add_panel_section' );
	}

	public function register_route(): void {
		register_rest_route(
			'taplang/v1',
			self::ROUTE,
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle' ],
				'permission_callback' => [ $this, 'can_retranslate' ],
				'args'                => [
					'post_id'    => [
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
					'element_id' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => static fn( $value ): string => (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $value ),
					],
				],
			]
		);
	}

	public function handle( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post_id    = (int) $request->get_param( 'post_id' );
		$element_id = (string) $request->get_param( 'element_id' );

		$source_post_id = (int) get_post_meta( $post_id, '_taplang_source_post_id', true );
		if ( ! $source_post_id || ! get_post( $source_post_id ) || ! ElementorFieldProvider::is_builder_post( $post_id ) ) {
			return new \WP_Error( 'no_source', __( 'Original to translate from was not found.', 'taplang' ), [ 'status' => 400 ] );
		}

		$provider = new ElementorFieldProvider();
		$tree     = ElementorDataWalker::decode( get_post_meta( $source_post_id, ElementorFieldProvider::DATA_META_KEY, true ) );
		$meta     = null !== $tree ? self::element_leaves( ElementorDataWalker::collect_meta( $tree, $provider->widget_fields() ), $element_id ) : [];

		if ( empty( $meta ) ) {
			return new \WP_REST_Response(
				[
					'fields'  => [],
					'errors'  => [],
					'message' => __( 'This widget has no texts to translate in the original.', 'taplang' ),
				]
			);
		}

		$relations  = new PostRelationManager();
		$src        = $relations->get_post_language( $source_post_id ) ?: (string) get_option( 'taplang_default_language', '' );
		$tgt        = $relations->get_post_language( $post_id ) ?: $src;
		$translator = new PostTranslator( new TranslationService() );

		$leaves     = array_map( static fn( array $location ): array => [ 'value' => $location['text'] ], $meta );
		$translated = $translator->translate_leaves( $provider, $leaves, $src, $tgt );

		$fields = [];
		foreach ( $translated as $leaf_id => $text ) {
			// Tekst z API trafia do HTML-a widżetu — tak samo jak przy tłumaczeniu całej strony.
			$text     = wp_kses_post( $text );
			$location = $meta[ $leaf_id ];
			unset( $location['text'] );

			$fields[] = [ 'key' => 'elementor:' . $leaf_id, 'value' => $text ] + $location;
			$translated[ $leaf_id ] = $text;
		}

		self::remember_pending( $post_id, $translated );

		return new \WP_REST_Response( [ 'fields' => $fields, 'errors' => $translator->get_last_errors() ] );
	}

	/**
	 * Tłumaczy teksty widżetu z danych Elementora oryginału do tego wpisu — potrzebna
	 * edycja wpisu i prawo odczytu oryginału.
	 */
	public function can_retranslate( \WP_REST_Request $request ): bool|\WP_Error {
		$post_id = (int) $request['post_id'];

		if ( current_user_can( 'edit_post', $post_id ) && SecurityHelper::can_read_source( $post_id ) ) {
			return true;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'You do not have permission to do this.', 'taplang' ),
			[ 'status' => rest_authorization_required_code() ]
		);
	}

	/**
	 * Po zapisie tłumaczenia w Elementorze: pola przetłumaczone ponownie w edytorze,
	 * które zostały zapisane w tej postaci, schodzą z listy zmian.
	 *
	 * @param object             $document \Elementor\Core\Base\Document
	 * @param array<string,mixed> $data
	 */
	public function sync_saved_fields( $document, $data = [] ): void {
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) || ! method_exists( $document, 'get_post' ) ) {
			return;
		}

		$post = $document->get_post();
		if ( ! $post || 'revision' === $post->post_type ) {
			return; // autozapis — tłumaczenie jeszcze nie zapisane
		}

		$post_id = (int) $document->get_main_id();
		$pending = get_transient( self::PENDING_TRANSIENT . $post_id );
		if ( ! is_array( $pending ) || empty( $pending ) ) {
			return;
		}
		delete_transient( self::PENDING_TRANSIENT . $post_id );

		$source_post_id = (int) get_post_meta( $post_id, '_taplang_source_post_id', true );
		if ( ! $source_post_id ) {
			return;
		}

		$saved = ( new ElementorFieldProvider() )->collect( $post_id );
		$keys  = [];
		foreach ( $pending as $leaf_id => $text ) {
			if ( isset( $saved[ $leaf_id ] ) && self::same_text( (string) $saved[ $leaf_id ]['value'], (string) $text ) ) {
				$keys[] = 'elementor:' . $leaf_id;
			}
		}

		if ( empty( $keys ) ) {
			return;
		}

		$tracker = new SyncTracker();
		$tracker->snapshot_fields( $post_id, $source_post_id, $keys );
		update_post_meta( $post_id, '_taplang_translation_status', $tracker->is_outdated( $post_id ) ? 'needs_update' : 'translated' );
	}

	/**
	 * Sekcja „TapLang” z przyciskiem w zakładce Zaawansowane każdego widżetu —
	 * tylko w edytorze tłumaczenia strony z Elementora.
	 *
	 * @param object $element \Elementor\Widget_Common_Base
	 */
	public function add_panel_section( $element ): void {
		if ( ! is_object( $element ) || ! method_exists( $element, 'start_controls_section' ) || ! self::editing_translation() ) {
			return;
		}

		$element->start_controls_section(
			'taplang_retranslate_section',
			[
				'label' => __( 'TapLang – Translations', 'taplang' ),
				'tab'   => \Elementor\Controls_Manager::TAB_ADVANCED,
			]
		);
		$element->add_control(
			'taplang_retranslate',
			[
				'type'        => \Elementor\Controls_Manager::BUTTON,
				'text'        => __( 'Retranslate from original', 'taplang' ),
				'event'       => 'taplang:retranslate',
				'button_type' => 'default',
				'show_label'  => false,
				'description' => __( 'Translates all texts of this widget again from the original page. You can undo it with Ctrl+Z; save the page to keep the result.', 'taplang' ),
			]
		);
		$element->end_controls_section();
	}

	/**
	 * @param array<string,array<string,mixed>> $meta wynik ElementorDataWalker::collect_meta()
	 * @return array<string,array<string,mixed>>
	 */
	public static function element_leaves( array $meta, string $element_id ): array {
		return array_filter( $meta, static fn( array $location ): bool => '' !== $element_id && ( $location['element'] ?? null ) === $element_id );
	}

	/** Elementor przy zapisie potrafi przeformatować HTML (encje, białe znaki) — porównujemy treść. */
	public static function same_text( string $a, string $b ): bool {
		$normalize = static fn( string $text ): string => trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );

		return $normalize( $a ) === $normalize( $b );
	}

	/** @param array<string,string> $translated */
	private static function remember_pending( int $post_id, array $translated ): void {
		if ( empty( $translated ) ) {
			return;
		}

		$pending = get_transient( self::PENDING_TRANSIENT . $post_id );
		$pending = is_array( $pending ) ? $pending : [];

		set_transient( self::PENDING_TRANSIENT . $post_id, array_merge( $pending, $translated ), DAY_IN_SECONDS );
	}

	/** Edytor Elementora (strona lub jego AJAX) otwarty na tłumaczeniu strony z buildera. */
	private static function editing_translation(): bool {
		if ( ! is_admin() || ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}

		$post_id = isset( \Elementor\Plugin::$instance->editor ) ? (int) \Elementor\Plugin::$instance->editor->get_post_id() : 0;
		if ( ! $post_id && isset( $_REQUEST['editor_post_id'] ) && is_scalar( $_REQUEST['editor_post_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko wybór kontekstu, bez zapisu
			$post_id = absint( $_REQUEST['editor_post_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		return $post_id > 0
			&& (int) get_post_meta( $post_id, '_taplang_source_post_id', true ) > 0
			&& ElementorFieldProvider::is_builder_post( $post_id );
	}
}
