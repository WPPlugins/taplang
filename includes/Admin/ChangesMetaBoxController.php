<?php

namespace TapLang\Admin;

use TapLang\Core\SyncTracker;
use TapLang\Helpers\SecurityHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Akcje AJAX bloku „Zmiany w oryginale". Sam blok renderuje się w metaboksie
 * TapLang – Tłumaczenia (MetaBoxController) — osobnego metaboksu pod edytorem
 * już nie ma, bo użytkownik mógł go mieć schowanego w Opcjach ekranu.
 */
class ChangesMetaBoxController {

	public function handle_sync_template(): void {
		check_ajax_referer( 'taplang_clone', 'nonce' );

		$post_id = absint( wp_unslash( $_POST['post_id'] ?? 0 ) );
		// Działa na danych oryginału — poza edycją tłumaczenia potrzebny odczyt oryginału.
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! SecurityHelper::can_read_source( $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		$source_post_id = (int) get_post_meta( $post_id, '_taplang_source_post_id', true );
		if ( ! $source_post_id ) {
			wp_send_json_error( [ 'message' => __( 'Original not found.', 'taplang' ) ] );
		}

		$source_template = get_post_meta( $source_post_id, '_wp_page_template', true );
		if ( $source_template ) {
			update_post_meta( $post_id, '_wp_page_template', $source_template );
		} else {
			delete_post_meta( $post_id, '_wp_page_template' );
		}

		wp_send_json_success();
	}

	public function handle_mark_synced(): void {
		check_ajax_referer( 'taplang_clone', 'nonce' );

		$post_id = absint( wp_unslash( $_POST['post_id'] ?? 0 ) );
		// Działa na danych oryginału — poza edycją tłumaczenia potrzebny odczyt oryginału.
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! SecurityHelper::can_read_source( $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		$source_post_id = (int) get_post_meta( $post_id, '_taplang_source_post_id', true );
		if ( ! $source_post_id ) {
			wp_send_json_error( [ 'message' => __( 'Original not found.', 'taplang' ) ] );
		}

		( new SyncTracker() )->snapshot( $post_id, $source_post_id );
		update_post_meta( $post_id, '_taplang_translation_status', 'translated' );

		wp_send_json_success();
	}
}
