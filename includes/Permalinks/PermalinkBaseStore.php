<?php

namespace TapLang\Permalinks;

defined( 'ABSPATH' ) || exit;

/**
 * Tłumaczenia baz adresów: jedna opcja `[prefiks źródłowy][język] => prefiks`.
 *
 * Brak wpisu = baza źródłowa (wpis równy źródłu też, ale liczy się jako przetłumaczony —
 * np. `tag` po angielsku). Opcje WordPressa i WooCommerce (`category_base`,
 * `woocommerce_permalinks`) zostają nietknięte — filtrowane w żądaniu w innym języku
 * trafiłyby do reguł przepisywania przy flushu.
 */
final class PermalinkBaseStore {

	public const OPTION = 'taplang_permalink_bases';

	/** @var array<string,array<string,string>>|null */
	private static ?array $cache = null;

	/** @return array<string,array<string,string>> */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$data = [];
		foreach ( (array) get_option( self::OPTION, [] ) as $source => $langs ) {
			if ( ! is_array( $langs ) ) {
				continue;
			}
			foreach ( $langs as $lang => $value ) {
				if ( is_string( $value ) && '' !== $value ) {
					$data[ (string) $source ][ (string) $lang ] = $value;
				}
			}
		}

		self::$cache = $data;

		return $data;
	}

	public static function get( string $source, string $lang ): string {
		return self::all()[ $source ][ $lang ] ?? '';
	}

	/**
	 * Zastępuje tłumaczenia podanych prefiksów (pusta wartość usuwa tłumaczenie),
	 * pozostałych nie rusza.
	 *
	 * @param array<string,array<string,string>> $translations
	 * @return bool czy coś się zmieniło
	 */
	public static function save( array $translations ): bool {
		$data = self::all();
		foreach ( $translations as $source => $langs ) {
			$clean = [];
			foreach ( $langs as $lang => $value ) {
				$value = (string) $value;
				if ( '' !== $value ) {
					$clean[ (string) $lang ] = $value;
				}
			}

			if ( $clean ) {
				ksort( $clean );
				$data[ (string) $source ] = $clean;
			} else {
				unset( $data[ (string) $source ] );
			}
		}

		return self::write( $data );
	}

	/** Dopisuje tłumaczenie, jeśli w tym języku jeszcze go nie ma (tłumaczenie masowe). */
	public static function add( string $source, string $lang, string $value ): bool {
		if ( '' === $value || '' !== self::get( $source, $lang ) ) {
			return false;
		}

		$data                     = self::all();
		$data[ $source ][ $lang ] = $value;
		ksort( $data[ $source ] );

		return self::write( $data );
	}

	public static function reset_cache(): void {
		self::$cache = null;
	}

	/** @param array<string,array<string,string>> $data */
	private static function write( array $data ): bool {
		if ( $data === self::all() ) {
			return false;
		}

		// Czytana przy każdym linku na froncie — autoload.
		update_option( self::OPTION, $data, true );
		self::$cache = $data;

		// Reguły z nowymi bazami powstaną przy najbliższym wp_loaded (RewriteGuard).
		update_option( 'taplang_rewrite_flush_needed', 1 );

		return true;
	}
}
