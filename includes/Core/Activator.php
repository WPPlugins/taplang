<?php

namespace TapLang\Core;

use TapLang\Database\Schema;
use TapLang\Core\Language;
use TapLang\Core\LanguageManager;

defined( 'ABSPATH' ) || exit;

class Activator {

	public static function activate(): void {
		Schema::create_tables();
		self::set_default_options();
		self::auto_init_language();
		update_option( 'taplang_db_version', TAPLANG_DB_VERSION );
		self::schedule_queue_cron();
		flush_rewrite_rules();
		// Następne żądanie panelu raz przeniesie do kreatora (jeśli jest co konfigurować).
		set_transient( \TapLang\Admin\Onboarding\OnboardingController::REDIRECT_TRANSIENT, 1, 30 );
	}

	/**
	 * Uruchamiane na plugins_loaded — dogania schemat DB dla instalacji
	 * zaktualizowanych bez deaktywacji (aktywacja odpala się tylko raz).
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'taplang_db_version' ) === TAPLANG_DB_VERSION ) {
			self::schedule_queue_cron();
			return;
		}

		$previous_db_version = (string) get_option( 'taplang_db_version', '' );

		Schema::create_tables();

		if ( $previous_db_version && version_compare( $previous_db_version, '4', '<' ) ) {
			self::backfill_queue_object_id();
		}

		update_option( 'taplang_db_version', TAPLANG_DB_VERSION );
		update_option( 'taplang_version', TAPLANG_VERSION );
		// Bez wiersza w bazie `get_option()` odpytuje ją przy każdym żądaniu — a tę opcję
		// czyta filtr gettext. Autoloadowana wartość domyślna zdejmuje to zapytanie.
		add_option( 'taplang_strings_discovery', 0 );
		self::schedule_queue_cron();
	}

	/**
	 * Kolejka sprzed v4 nie znała object_type/object_id — istniejące wiersze
	 * dotyczyły wyłącznie postów, więc object_id = source_post_id.
	 */
	private static function backfill_queue_object_id(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare(
			"UPDATE %i SET object_id = source_post_id, object_type = 'post' WHERE object_id = 0",
			$wpdb->prefix . 'taplang_queue'
		) );
	}

	public static function schedule_queue_cron(): void {
		if ( wp_next_scheduled( 'taplang_process_queue' ) ) {
			return;
		}

		// Rejestrujemy interwał tuż przed planowaniem — ta metoda bywa wywoływana
		// przed Plugin::run(), zanim Plugin zarejestruje filtr cron_schedules na stałe.
		add_filter(
			'cron_schedules', // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
			static function ( array $schedules ): array {
				$schedules['taplang_five_minutes'] = [
					'interval' => 5 * MINUTE_IN_SECONDS,
					'display'  => __( 'Every 5 minutes (TapLang)', 'taplang' ),
				];
				return $schedules;
			}
		);

		wp_schedule_event( time() + 300, 'taplang_five_minutes', 'taplang_process_queue' );
	}

	private static function set_default_options(): void {
		if ( ! get_option( 'taplang_version' ) ) {
			add_option( 'taplang_version', TAPLANG_VERSION );
			add_option( 'taplang_onboarding_complete', 0 );
			add_option( 'taplang_url_structure', 'directory' );
			add_option( 'taplang_provider', 'mymemory' );
			add_option( 'taplang_strings_discovery', 0 );
		} else {
			update_option( 'taplang_version', TAPLANG_VERSION );
		}
	}

	private static function auto_init_language(): void {
		if ( get_option( 'taplang_active_languages' ) ) {
			return;
		}

		$locale     = get_locale();
		$code       = strtolower( substr( $locale, 0, 2 ) );
		$predefined = Language::get_predefined();

		if ( ! isset( $predefined[ $code ] ) ) {
			$code = 'en';
		}

		$lang_data = [ array_merge( $predefined[ $code ], [ 'code' => $code ] ) ];
		$manager   = new LanguageManager();
		$manager->save_from_wizard( $code, $lang_data, '' );
		update_option( 'taplang_onboarding_complete', 0 );
	}
}
