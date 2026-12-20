<?php

namespace TapLang\Integrations\WpmlConfig;

defined( 'ABSPATH' ) || exit;

/**
 * Zbiera pliki `wpml-config.xml` aktywnych wtyczek i motywu, scala je i trzyma wynik
 * w transiencie. Sygnatura (ścieżki + czasy modyfikacji) unieważnia cache po
 * aktywacji, aktualizacji albo usunięciu wtyczki.
 */
class WpmlConfigLoader {

	private const TRANSIENT = 'taplang_wpml_config';
	private const FILE_NAME = 'wpml-config.xml';
	private const MAX_SIZE  = 1048576;

	/**
	 * Katalogi wtyczek obsługiwanych przez własne integracje TapLang — ich plik
	 * powieliłby (albo rozjechał) to, co integracja robi dokładniej.
	 */
	private const COVERED_PLUGINS = [
		'wordpress-seo',
		'wordpress-seo-premium',
		'seo-by-rank-math',
		'seo-by-rank-math-pro',
		'all-in-one-seo-pack',
		'all-in-one-seo-pack-pro',
		'woocommerce',
		'elementor',
		'elementor-pro',
		'contact-form-7',
		'advanced-custom-fields',
		'advanced-custom-fields-pro',
		'wpforms-lite',
		'wpforms',
	];

	/** @var array{config:array<string,mixed>,sources:array<string,string>}|null */
	private static ?array $memo = null;

	/** @return array<string,mixed> scalona konfiguracja (WpmlConfigParser::empty() gdy brak plików) */
	public static function config(): array {
		return self::load()['config'];
	}

	/** @return array<string,string> etykieta źródła (katalog wtyczki/motywu) => ścieżka pliku */
	public static function sources(): array {
		return self::load()['sources'];
	}

	public static function has_any(): bool {
		return ! empty( self::sources() );
	}

	/** Do testów i po zmianie listy wtyczek w trakcie żądania. */
	public static function reset(): void {
		self::$memo = null;
	}

	/** @return array{config:array<string,mixed>,sources:array<string,string>} */
	private static function load(): array {
		if ( null !== self::$memo ) {
			return self::$memo;
		}

		$files     = self::files();
		$signature = md5( (string) wp_json_encode( array_map( static fn( string $path ): int => (int) @filemtime( $path ), $files ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		$cached = get_transient( self::TRANSIENT );
		if ( is_array( $cached ) && ( $cached['signature'] ?? '' ) === $signature && isset( $cached['config'], $cached['sources'] ) ) {
			self::$memo = [ 'config' => $cached['config'], 'sources' => $cached['sources'] ];
			return self::$memo;
		}

		$configs = [];
		$sources = [];
		foreach ( $files as $label => $path ) {
			$size = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( $size <= 0 || $size > self::MAX_SIZE ) {
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokalny plik wtyczki, nie URL
			$parsed = WpmlConfigParser::parse( (string) file_get_contents( $path ) );
			if ( null !== $parsed ) {
				$configs[]         = $parsed;
				$sources[ $label ] = $path;
			}
		}

		self::$memo = [
			'config'  => WpmlConfigParser::merge( $configs ),
			'sources' => $sources,
		];

		set_transient( self::TRANSIENT, [ 'signature' => $signature ] + self::$memo, WEEK_IN_SECONDS );

		return self::$memo;
	}

	/** @return array<string,string> etykieta => ścieżka istniejącego pliku */
	private static function files(): array {
		$files = [];

		$plugins = (array) get_option( 'active_plugins', [] );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) ) );
		}

		foreach ( array_unique( array_map( 'strval', $plugins ) ) as $plugin ) {
			$dir = dirname( $plugin );
			if ( '.' === $dir || in_array( $dir, self::COVERED_PLUGINS, true ) || 'taplang' === $dir ) {
				continue;
			}

			$path = WP_PLUGIN_DIR . '/' . $dir . '/' . self::FILE_NAME;
			if ( is_readable( $path ) ) {
				$files[ $dir ] = $path;
			}
		}

		foreach ( array_unique( [ get_template_directory(), get_stylesheet_directory() ] ) as $theme_dir ) {
			$path = $theme_dir . '/' . self::FILE_NAME;
			if ( is_readable( $path ) ) {
				$files[ basename( $theme_dir ) ] = $path;
			}
		}

		/**
		 * Lista plików wpml-config.xml czytanych przez TapLang (np. własny plik
		 * w mu-plugins albo wyłączenie konkretnej wtyczki).
		 *
		 * @param array<string,string> $files etykieta => ścieżka
		 */
		$filtered = apply_filters( 'taplang_wpml_config_files', $files );

		return is_array( $filtered ) ? array_filter( $filtered, 'is_string' ) : $files;
	}
}
