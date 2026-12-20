<?php

namespace TapLang\Frontend;

use TapLang\Core\LanguageManager;

defined( 'ABSPATH' ) || exit;

/**
 * Automatyczne wykrywanie języka gościa na podstawie nagłówka Accept-Language,
 * z zapamiętaniem wyboru w cookie i przekierowaniem 302 na wersję językową.
 *
 * Cookie ma pierwszeństwo przed nagłówkiem — raz ustalony język (ręcznie albo
 * automatycznie) obowiązuje przy kolejnych wizytach, dopóki gość sam nie
 * przejdzie na inną wersję językową.
 */
class LanguageDetector {

	private const COOKIE_NAME = 'taplang_lang';

	public function __construct(
		private readonly LanguageManager $language_manager,
		private readonly UrlRouter $url_router,
	) {}

	public function maybe_redirect(): void {
		if ( ! $this->should_run() ) {
			return;
		}

		$public_languages = $this->language_manager->get_public_languages();
		if ( count( $public_languages ) < 2 ) {
			return;
		}

		$default_lang   = (string) get_option( 'taplang_default_language', '' );
		$url_lang       = $this->detect_language_from_url();
		$cookie_lang    = $this->get_cookie_language();

		// URL już niesie jawny język — to on wygrywa, a cookie tylko go zapamiętuje
		// na potrzeby kolejnych wizyt bez prefiksu.
		if ( $url_lang ) {
			if ( $url_lang !== $cookie_lang ) {
				$this->set_cookie( $url_lang );
			}
			return;
		}

		// Gość przeszedł tu z innej strony tej witryny (np. „Polski” w przełączniku na /en/),
		// więc sam wybrał wersję domyślną. Jej adres nie niesie języka — bez tego cookie
		// odsyłałoby go z powrotem i nie dałoby się wrócić do języka domyślnego.
		if ( $this->is_internal_navigation() ) {
			if ( $cookie_lang !== $default_lang ) {
				$this->set_cookie( $default_lang );
			}
			return;
		}

		// Cookie wskazuje inny język niż aktualnie serwowany (domyślny, bo URL
		// go nie niesie) — przenosimy gościa na zapamiętaną wersję.
		if ( $cookie_lang && $cookie_lang !== $default_lang && isset( $public_languages[ $cookie_lang ] ) ) {
			$this->redirect_to( $cookie_lang );
			return;
		}

		if ( $cookie_lang ) {
			// Cookie już istnieje (np. wskazuje domyślny język) — nie zgadujemy dalej.
			return;
		}

		$detected = $this->match_accept_language( array_keys( $public_languages ) );
		$detected = (string) apply_filters( 'taplang_detected_language', $detected );

		if ( ! $detected || $detected === $default_lang ) {
			return;
		}

		$this->redirect_to( $detected );
	}

	private function should_run(): bool {
		if ( ! get_option( 'taplang_auto_detect' ) ) {
			return false;
		}

		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}

		if ( 'GET' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
			return false;
		}

		if ( is_robots() || is_feed() || is_404() ) {
			return false;
		}

		// Redaktorzy/administratorzy pracują na treści we wszystkich językach —
		// przerzucanie ich na wersję "widza" tylko przeszkadza.
		if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return false;
		}

		return (bool) apply_filters( 'taplang_auto_detect_should_run', true );
	}

	/**
	 * Zwraca kod języka, gdy bieżący URL niesie go jawnie (prefiks katalogu, ?lang=,
	 * subdomena — wg wybranej struktury URL). Język domyślny traktujemy tak samo, jak
	 * gdyby URL nic nie niósł — w trybie "directory" i tak nie ma własnego prefiksu.
	 */
	private function detect_language_from_url(): ?string {
		$default_lang = (string) get_option( 'taplang_default_language', '' );
		$current_code = $this->language_manager->get_current_language()->code;

		return $current_code !== $default_lang ? $current_code : null;
	}

	private function is_internal_navigation(): bool {
		$referer = wp_get_raw_referer();

		return is_string( $referer ) && null !== $this->language_manager->get_language_from_url( $referer );
	}

	private function get_cookie_language(): ?string {
		$code = sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ?? '' ) );
		return $code && $this->language_manager->get_language( $code ) ? $code : null;
	}

	/** @param string[] $available_codes */
	private function match_accept_language( array $available_codes ): ?string {
		$header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '' ) );
		if ( ! $header ) {
			return null;
		}

		$weighted = [];
		foreach ( explode( ',', $header ) as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}

			$pieces = explode( ';q=', $part );
			$tag    = strtolower( trim( $pieces[0] ) );
			$q      = isset( $pieces[1] ) ? (float) $pieces[1] : 1.0;

			if ( '' === $tag ) {
				continue;
			}

			$weighted[] = [ 'tag' => $tag, 'q' => $q ];
		}

		usort( $weighted, static fn( $a, $b ) => $b['q'] <=> $a['q'] );

		foreach ( $weighted as $entry ) {
			$two_letter = substr( $entry['tag'], 0, 2 );
			if ( in_array( $two_letter, $available_codes, true ) ) {
				return $two_letter;
			}
		}

		return null;
	}

	private function redirect_to( string $code ): void {
		$language = $this->language_manager->get_language( $code );
		if ( ! $language || headers_sent() ) {
			return;
		}

		$this->set_cookie( $code );

		$target_url  = $this->url_router->build_prefixed_url( $this->current_url(), $language->url_slug );
		$target_host = (string) wp_parse_url( $target_url, PHP_URL_HOST );

		// Tryb subdomen: wp_safe_redirect() zna tylko host witryny, więc en.example.com
		// uznałby za obcy i odesłał gościa do wp-admin.
		add_filter( 'allowed_redirect_hosts', static fn( array $hosts ): array => [ ...$hosts, $target_host ] );

		nocache_headers();
		wp_safe_redirect( $target_url, 302 );
		exit;
	}

	/**
	 * Pełny adres bieżącego żądania. Z home_url() bierzemy sam host: REQUEST_URI zawiera
	 * już katalog instalacji, więc home_url( REQUEST_URI ) dublowałby go (/sklep/sklep/).
	 */
	private function current_url(): string {
		$home = wp_parse_url( home_url() );
		$port = isset( $home['port'] ) ? ':' . $home['port'] : '';

		return $home['scheme'] . '://' . $home['host'] . $port . add_query_arg( null, null );
	}

	private function set_cookie( string $code ): void {
		if ( headers_sent() ) {
			return;
		}

		$days = (int) get_option( 'taplang_auto_detect_cookie_days', 30 );

		setcookie( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_setcookie -- brak API rdzenia do zapisu cookie z opcją SameSite
			self::COOKIE_NAME,
			$code,
			[
				'expires'  => time() + $days * DAY_IN_SECONDS,
				'path'     => ( defined( 'COOKIEPATH' ) && COOKIEPATH ) ? COOKIEPATH : '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			]
		);
	}
}
