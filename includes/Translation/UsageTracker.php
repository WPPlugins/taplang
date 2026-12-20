<?php

namespace TapLang\Translation;

use TapLang\Translation\Providers\MyMemoryProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Jedno miejsce odczytu/zapisu dziennego licznika zapytań do API tłumaczeń.
 */
class UsageTracker {

	private static function transient_key(): string {
		return 'taplang_api_usage_' . gmdate( 'Y-m-d' );
	}

	public static function get_usage(): int {
		return (int) get_transient( self::transient_key() );
	}

	/**
	 * Zwiększa dzienny licznik o 1 i zwraca nową wartość.
	 */
	public static function increment(): int {
		$key     = self::transient_key();
		$current = (int) get_transient( $key );
		$next    = $current + 1;
		set_transient( $key, $next, DAY_IN_SECONDS );
		return $next;
	}

	public static function get_limit(): int {
		$limit = get_option( 'taplang_mymemory_email' ) ? MyMemoryProvider::DAILY_LIMIT : 100;
		return (int) apply_filters( 'taplang_api_daily_limit', $limit );
	}

	public static function get_percent(): int {
		return min( 100, (int) round( self::get_usage() / max( 1, self::get_limit() ) * 100 ) );
	}

	public static function is_limit_reached(): bool {
		return self::get_usage() >= self::get_limit();
	}

	public static function get_provider_label(): string {
		$provider = (string) get_option( 'taplang_provider', 'mymemory' );
		return 'mymemory' === $provider ? __( 'MyMemory', 'taplang' ) : __( 'Manual translation', 'taplang' );
	}
}
