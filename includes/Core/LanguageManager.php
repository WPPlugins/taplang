<?php

namespace TapLang\Core;

defined( 'ABSPATH' ) || exit;

class LanguageManager {

	private const OPT_DEFAULT  = 'taplang_default_language';
	private const OPT_ACTIVE   = 'taplang_active_languages';
	private const OPT_DATA     = 'taplang_language_data';

	/** @var Language[]|null */
	private ?array $languages_cache = null;

	/** @return Language[] */
	public function get_languages(): array {
		if ( null !== $this->languages_cache ) {
			return $this->languages_cache;
		}

		$active = $this->get_active_codes();
		$data   = (array) json_decode( (string) get_option( self::OPT_DATA, '{}' ), true );

		$languages = [];
		foreach ( $active as $code ) {
			if ( isset( $data[ $code ] ) ) {
				$languages[ $code ] = Language::from_array( $data[ $code ] );
			}
		}

		$this->languages_cache = $languages;
		return $languages;
	}

	/**
	 * Języki widoczne dla gościa na froncie. Język domyślny zostaje zawsze — bez niego
	 * witryna nie miałaby żadnej publicznej wersji.
	 *
	 * @return Language[]
	 */
	public function get_public_languages(): array {
		$default = (string) get_option( self::OPT_DEFAULT, '' );

		return array_filter(
			$this->get_languages(),
			static fn( Language $language, string $code ): bool => $language->is_public || $code === $default,
			ARRAY_FILTER_USE_BOTH
		);
	}

	/** @return string[] kody języków niewidocznych dla gościa */
	public function get_hidden_codes(): array {
		return array_map( 'strval', array_keys( array_diff_key( $this->get_languages(), $this->get_public_languages() ) ) );
	}

	public function is_language_public( string $code ): bool {
		return isset( $this->get_public_languages()[ $code ] );
	}

	public function set_language_public( string $code, bool $is_public ): void {
		$data = (array) json_decode( (string) get_option( self::OPT_DATA, '{}' ), true );

		if ( ! isset( $data[ $code ] ) ) {
			return;
		}

		$data[ $code ]['is_public'] = $is_public;
		update_option( self::OPT_DATA, wp_json_encode( $data ) );

		$this->languages_cache = null;
	}

	public function get_default_language(): ?Language {
		$code = (string) get_option( self::OPT_DEFAULT, '' );
		return $this->get_language( $code );
	}

	public function get_language( string $code ): ?Language {
		return $this->get_languages()[ $code ] ?? null;
	}

	public function get_language_by_slug( string $slug ): ?Language {
		foreach ( $this->get_languages() as $language ) {
			if ( $slug === $language->url_slug ) {
				return $language;
			}
		}

		return null;
	}

	public function get_current_language(): Language {
		$lang = $this->detect_current_language();
		return $lang ?? $this->get_default_language() ?? $this->get_fallback_language();
	}

	private function detect_current_language(): ?Language {
		$code = null;

		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			// Ajax z frontu (np. wc-ajax WooCommerce) idzie pod adres z prefiksem języka, a gdy go
			// nie ma — liczy się strona, z której przyszło żądanie. Cookie zostaje ostatnią deską.
			$code = $this->detect_from_url()
				?? $this->detect_from_referer()
				?? ( sanitize_key( wp_unslash( $_COOKIE['taplang_lang'] ?? '' ) ) ?: null );
		} elseif ( is_admin() ) {
			$code = sanitize_key( wp_unslash( $_COOKIE['taplang_admin_lang'] ?? '' ) );
		} elseif ( $this->is_rest_uri() ) {
			// REST (np. Store API bloków WooCommerce) nie ma prefiksu w adresie — jawny parametr
			// języka ma pierwszeństwo, potem strona, z której wywołano API.
			$code = $this->detect_from_url() ?? $this->detect_from_referer();
		} else {
			$code = $this->detect_from_url();
		}

		return $code ? $this->get_language( $code ) : null;
	}

	/**
	 * Kod języka strony pod adresem $url (prefiks katalogu, ?lang= albo subdomena).
	 *
	 * Adres frontu bez znacznika języka to język domyślny. Null dla obcego hosta, panelu
	 * (wp-admin, wp-login.php) i pustego adresu — wtedy o języku nie da się nic powiedzieć.
	 */
	public function get_language_from_url( string $url ): ?string {
		if ( '' === trim( $url ) ) {
			return null;
		}

		$parsed    = wp_parse_url( $url );
		$home      = wp_parse_url( (string) get_option( 'home', '' ) );
		$home_host = strtolower( (string) ( $home['host'] ?? '' ) );
		$host      = strtolower( (string) ( $parsed['host'] ?? $home_host ) );
		$structure = (string) get_option( 'taplang_url_structure', 'directory' );

		$host_language = null;
		if ( $host !== $home_host ) {
			$label = strstr( $host, '.', true );
			if ( 'subdomain' !== $structure || false === $label || substr( $host, strlen( $label ) + 1 ) !== $home_host ) {
				return null;
			}
			$host_language = $this->get_language_by_slug( $label );
			if ( ! $host_language ) {
				return null;
			}
		}

		$home_path = trim( (string) ( $home['path'] ?? '' ), '/' );
		$path      = trim( (string) ( $parsed['path'] ?? '' ), '/' );
		if ( '' !== $home_path && str_starts_with( $path . '/', $home_path . '/' ) ) {
			$path = trim( substr( $path, strlen( $home_path ) ), '/' );
		}

		$first = explode( '/', $path )[0];
		if ( 'wp-admin' === $first || 'wp-login.php' === $first ) {
			return null;
		}

		parse_str( (string) ( $parsed['query'] ?? '' ), $query );
		$default = (string) get_option( self::OPT_DEFAULT, '' );

		switch ( $structure ) {
			case 'parameter':
				$value    = sanitize_key( (string) ( $query['lang'] ?? '' ) );
				$language = '' !== $value ? ( $this->get_language( $value ) ?? $this->get_language_by_slug( $value ) ) : null;
				return $language?->code ?? ( '' !== $default ? $default : null );

			case 'subdomain':
				return $host_language?->code ?? ( '' !== $default ? $default : null );

			case 'directory':
			default:
				$value = sanitize_key( (string) ( $query['taplang_lang'] ?? '' ) );
				if ( '' !== $value && $this->get_language( $value ) ) {
					return $value;
				}

				$language = $this->get_language_by_slug( sanitize_key( $first ) );
				return $language?->code ?? ( '' !== $default ? $default : null );
		}
	}

	private function detect_from_referer(): ?string {
		$referer = wp_get_raw_referer();

		return is_string( $referer ) ? $this->get_language_from_url( $referer ) : null;
	}

	/**
	 * Czy żądanie idzie do REST API. Stała REST_REQUEST powstaje dopiero przy parsowaniu
	 * żądania — za późno dla filtrów locale i stringów, które pytają o język na `init`.
	 */
	private function is_rest_uri(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko rozpoznanie rodzaju żądania
		if ( isset( $_GET['rest_route'] ) ) {
			return true;
		}

		return str_starts_with( $this->relative_request_path() . '/', trim( rest_get_url_prefix(), '/' ) . '/' );
	}

	/** Ścieżka żądania względem ścieżki instalacji (bez ukośników na brzegach). */
	private function relative_request_path(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = trim( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );
		$home_path   = trim( (string) wp_parse_url( (string) get_option( 'home', '' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home_path && str_starts_with( $path . '/', $home_path . '/' ) ) {
			$path = trim( substr( $path, strlen( $home_path ) ), '/' );
		}

		return $path;
	}

	private function detect_from_url(): ?string {
		$url_structure = (string) get_option( 'taplang_url_structure', 'directory' );

		switch ( $url_structure ) {
			case 'parameter':
				// ?lang=en  lub  ?lang=en (przekazany przez rewrite rule jako query var)
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko odczyt języka do wyświetlenia, brak zmiany stanu
				$lang = sanitize_key( wp_unslash( $_GET['lang'] ?? '' ) );
				return $lang ?: null;

			case 'subdomain':
				// en.example.com → 'en'
				$host  = sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) );
				$parts = explode( '.', $host );
				if ( count( $parts ) >= 3 ) {
					$candidate = sanitize_key( $parts[0] );
					$language  = $this->get_language_by_slug( $candidate );
					if ( $language ) {
						return $language->code;
					}
				}
				return null;

			case 'directory':
			default:
				// /en/strona/ → 'en';  sprawdza też query var ustawiony przez rewrite rule
				// get_query_var() przed utworzeniem $wp_query to fatal — a home_url() (który pyta tu
				// o język) wołają wcześnie inne wtyczki, np. uwierzytelnianie REST WooCommerce.
				$query_var = isset( $GLOBALS['wp_query'] ) ? get_query_var( 'taplang_lang', '' ) : '';
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko odczyt języka do wyświetlenia, brak zmiany stanu
				$from_qv   = sanitize_key( wp_unslash( $_GET['taplang_lang'] ?? $query_var ) );
				if ( $from_qv ) {
					return $from_qv;
				}

				// Pierwszy segment ZA ścieżką instalacji (example.com/sklep/en/… → en).
				$parts = explode( '/', $this->relative_request_path() );
				$slug  = $parts[0] ?? '';

				$language = $this->get_language_by_slug( $slug );
				return $language?->code;
		}
	}

	private function get_fallback_language(): Language {
		$languages = $this->get_languages();
		if ( ! empty( $languages ) ) {
			return reset( $languages );
		}

		return new Language( 'en', 'English', 'English', 'en_US', '' );
	}

	/** @return string[] */
	public function get_active_codes(): array {
		$raw = get_option( self::OPT_ACTIVE, '[]' );
		return (array) json_decode( (string) $raw, true );
	}

	public function add_language( Language $language ): bool {
		$this->languages_cache = null;
		$codes = $this->get_active_codes();

		if ( in_array( $language->code, $codes, true ) ) {
			return false;
		}

		$codes[] = $language->code;
		update_option( self::OPT_ACTIVE, wp_json_encode( $codes ) );

		$data                      = (array) json_decode( (string) get_option( self::OPT_DATA, '{}' ), true );
		$data[ $language->code ]   = $language->to_array();
		update_option( self::OPT_DATA, wp_json_encode( $data ) );

		// Nowy język potrzebuje własnych reguł rewrite (np. ^de/?$) — flushujemy poza
		// tym miejscem (RewriteGuard), żeby nie budować reguł z niekompletnego stanu
		// (kod już aktywny, ale ta metoda dopiero co zapisuje jego url_slug).
		update_option( 'taplang_rewrite_flush_needed', 1 );

		return true;
	}

	public function remove_language( string $code ): bool {
		$this->languages_cache = null;
		$codes  = array_values( array_filter( $this->get_active_codes(), fn( $c ) => $c !== $code ) );
		update_option( self::OPT_ACTIVE, wp_json_encode( $codes ) );

		$data = (array) json_decode( (string) get_option( self::OPT_DATA, '{}' ), true );
		unset( $data[ $code ] );
		update_option( self::OPT_DATA, wp_json_encode( $data ) );

		update_option( 'taplang_rewrite_flush_needed', 1 );

		return true;
	}

	public function set_default_language( string $code ): void {
		update_option( self::OPT_DEFAULT, sanitize_key( $code ) );
	}

	public function is_configured(): bool {
		return (bool) get_option( 'taplang_onboarding_complete', 0 );
	}

	/**
	 * Kreator nie został ukończony i nie ma jeszcze żadnego języka docelowego —
	 * aktywacja zakłada tylko język domyślny (z ustawień witryny). Same języki dodane
	 * ręcznie w Ustawieniach nie oznaczają kreatora jako ukończonego, więc o tym,
	 * czy jest co konfigurować, decyduje też liczba języków.
	 */
	public function needs_setup(): bool {
		return ! $this->is_configured() && count( $this->get_languages() ) < 2;
	}

	public function save_from_wizard( string $default_code, array $language_data_list, string $provider_email ): void {
		$this->languages_cache = null;

		$codes = [];
		$data  = [];

		foreach ( $language_data_list as $item ) {
			$code          = sanitize_key( $item['code'] );
			$codes[]       = $code;
			$data[ $code ] = [
				'code'        => $code,
				'name'        => sanitize_text_field( $item['name'] ),
				'native_name' => sanitize_text_field( $item['native_name'] ),
				'locale'      => sanitize_text_field( $item['locale'] ),
				'flag_url'    => esc_url_raw( $item['flag_url'] ?? '' ),
				'direction'   => in_array( $item['direction'] ?? 'ltr', [ 'ltr', 'rtl' ], true ) ? $item['direction'] : 'ltr',
				'url_slug'    => sanitize_key( $item['url_slug'] ?? $code ),
				'is_public'   => true,
			];
		}

		update_option( self::OPT_DEFAULT, sanitize_key( $default_code ) );
		update_option( self::OPT_ACTIVE, wp_json_encode( $codes ) );
		update_option( self::OPT_DATA, wp_json_encode( $data ) );
		update_option( 'taplang_mymemory_email', sanitize_email( $provider_email ) );
		update_option( 'taplang_onboarding_complete', 1 );
		update_option( 'taplang_rewrite_flush_needed', 1 );
	}
}
