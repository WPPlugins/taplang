<?php

namespace TapLang\Core;

defined( 'ABSPATH' ) || exit;

class Deactivator {

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'taplang_process_queue' );

		// Nie flush_rewrite_rules(): w żądaniu dezaktywacji UrlRouter wciąż siedzi na generate_rewrite_rules,
		// więc flush zapisałby reguły językowe z powrotem. Skasowaną opcję WP odbuduje przy następnym
		// żądaniu, już bez wtyczki.
		delete_option( 'rewrite_rules' );
	}
}
