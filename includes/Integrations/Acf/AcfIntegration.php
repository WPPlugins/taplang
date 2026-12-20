<?php

namespace TapLang\Integrations\Acf;

use TapLang\Core\Loader;
use TapLang\Core\TranslationStateSync;
use TapLang\Integrations\Contracts\IntegrationInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Advanced Custom Fields.
 *
 * Cała logika zbierania/zapisywania pól zostaje w AcfFieldWalker (dorobek fixów
 * z historii wtyczki — repeater/group/flexible/clone) — tutaj wpina się to, co
 * do niedawna siedziało na sztywno w rdzeniu: przeliczanie statusu tłumaczenia
 * po zapisie ACF (ACF nie odpala zwykłego `post_updated`, tylko własny hook) oraz
 * skrypt przycisku „przetłumacz" przy polach ACF w edytorze.
 */
class AcfIntegration implements IntegrationInterface {

	public function get_id(): string {
		return 'acf';
	}

	public function get_label(): string {
		return __( 'Advanced Custom Fields', 'taplang' );
	}

	public function get_description(): string {
		return __( 'Translates ACF fields — including repeaters, groups, flexible content, and clone fields — and tracks their changes against the original.', 'taplang' );
	}

	public function is_available(): bool {
		return function_exists( 'get_field_objects' );
	}

	public function register( Loader $loader ): void {
		$loader->add_action( 'acf/save_post', $this, 'handle_acf_save_post', 20 );
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_editor_script' );
	}

	public function get_field_providers(): array {
		return [ new AcfFieldProvider() ];
	}

	/** @param int|string $post_id ACF wywołuje ten hook także dla 'options' itp. */
	public function handle_acf_save_post( $post_id ): void {
		if ( ! is_numeric( $post_id ) ) {
			return;
		}

		( new TranslationStateSync() )->sync( (int) $post_id );
	}

	public function enqueue_editor_script( string $hook ): void {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko odczyt ID posta do wzbogacenia danych skryptu
		$post_id      = absint( wp_unslash( $_GET['post'] ?? 0 ) );
		$source_id    = $post_id ? (int) get_post_meta( $post_id, '_taplang_source_post_id', true ) : 0;
		$current_lang = $post_id ? (string) get_post_meta( $post_id, '_taplang_language_code', true ) : '';
		$default_lang = (string) get_option( 'taplang_default_language', '' );

		$acf_deps = wp_script_is( 'acf-input', 'registered' ) ? [ 'jquery', 'acf-input' ] : [ 'jquery' ];
		wp_enqueue_script(
			'taplang-acf-translate',
			TAPLANG_URL . 'assets/js/acf-translate.js',
			$acf_deps,
			TAPLANG_VERSION,
			true
		);
		wp_localize_script( 'taplang-acf-translate', 'tapLangAcf', [
			'active'          => (bool) ( $current_lang && $current_lang !== $default_lang ),
			'restUrl'         => rest_url(),
			'restNonce'       => wp_create_nonce( 'wp_rest' ),
			'sourceLang'      => $default_lang,
			'targetLang'      => $current_lang ?: $default_lang,
			'sourcePostId'    => $source_id,
			'translateLabel'  => __( 'Translate', 'taplang' ),
			'translateTitle'  => __( 'Translate field', 'taplang' ),
		] );
	}
}
