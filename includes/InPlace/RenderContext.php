<?php

namespace TapLang\InPlace;

use TapLang\Core\LanguageManager;

defined( 'ABSPATH' ) || exit;

/**
 * Czy w tym żądaniu teksty obiektów tłumaczonych w miejscu mają być podmieniane —
 * a jeśli tak, to na który język.
 *
 * Tylko tam, gdzie ogląda je gość: front, AJAX wywołany ze strony frontu i REST
 * z białej listy (Store API WooCommerce). Nigdy w panelu, cronie, WP-CLI, przy
 * `context=edit` i w języku domyślnym — tam obiekt ma pozostać sobą, bo zapisany
 * tekst trafiłby z powrotem do bazy jako źródło.
 */
final class RenderContext {

	private static ?LanguageManager $manager = null;

	private static bool $resolved = false;

	private static ?string $cached = null;

	private static int $suspended = 0;

	private static ?string $override = null;

	/** @var array<int,?string> poprzednie wartości $override z begin_language() */
	private static array $stack = [];

	/** Kod języka do wyświetlenia albo null, gdy nic nie podmieniamy. */
	public static function language(): ?string {
		if ( self::$suspended > 0 ) {
			return null;
		}

		if ( null !== self::$override ) {
			return '' === self::$override ? null : self::$override;
		}

		if ( self::$resolved ) {
			return self::$cached;
		}

		$language = self::determine();

		// Język zależy od adresu i referera, stałych w obrębie żądania — ale przed init
		// integracje mogły jeszcze nie zarejestrować swoich typów.
		if ( did_action( 'init' ) ) {
			self::$resolved = true;
			self::$cached   = $language;
		}

		return $language;
	}

	/**
	 * Wykonuje $callback z wyłączoną podmianą — np. przy zapisie nazwy pozycji zamówienia,
	 * która ma zostać w języku źródłowym.
	 *
	 * @template T
	 * @param callable():T $callback
	 * @return T
	 */
	public static function suspend( callable $callback ) {
		++self::$suspended;
		try {
			return $callback();
		} finally {
			--self::$suspended;
		}
	}

	/**
	 * Wstrzymanie podmiany na odcinek wyznaczony dwoma hookami (np. przed i po zapisie
	 * obiektu WooCommerce), gdzie nie da się owinąć kodu w suspend().
	 */
	public static function begin_suspend(): void {
		++self::$suspended;
	}

	public static function end_suspend(): void {
		if ( self::$suspended > 0 ) {
			--self::$suspended;
		}
	}

	/**
	 * Wykonuje $callback tak, jakby oglądany był język $lang (np. budowa adresów
	 * dla przełącznika języków). Pusty kod lub język domyślny = bez podmiany.
	 *
	 * @template T
	 * @param callable():T $callback
	 * @return T
	 */
	public static function with_language( string $lang, callable $callback ) {
		self::begin_language( $lang );

		try {
			return $callback();
		} finally {
			self::end_language();
		}
	}

	/**
	 * Początek odcinka w języku $lang wyznaczonego dwoma hookami, gdzie nie da się owinąć
	 * kodu w with_language() — np. wysyłka e-maila WooCommerce. Wywołania się zagnieżdżają.
	 */
	public static function begin_language( string $lang ): void {
		self::$stack[]  = self::$override;
		$default        = self::manager()->get_default_language();
		self::$override = ( '' === $lang || ( $default && $default->code === $lang ) ) ? '' : $lang;
	}

	public static function end_language(): void {
		if ( ! empty( self::$stack ) ) {
			self::$override = array_pop( self::$stack );
		}
	}

	/** Do testów. */
	public static function reset( ?LanguageManager $manager = null ): void {
		self::$manager   = $manager;
		self::$resolved  = false;
		self::$cached    = null;
		self::$suspended = 0;
		self::$override  = null;
		self::$stack     = [];
	}

	private static function determine(): ?string {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return null;
		}

		$manager = self::manager();

		if ( is_admin() ) {
			// admin-ajax.php: tylko gdy wywołała go strona frontu (np. wtyczka ładująca
			// produkty), nigdy ekran panelu — tam edytujemy źródło.
			if ( ! wp_doing_ajax() ) {
				return null;
			}

			$referer = wp_get_raw_referer();
			if ( ! is_string( $referer ) || null === $manager->get_language_from_url( $referer ) ) {
				return null;
			}
		} elseif ( self::is_rest() && ! self::is_allowed_rest() ) {
			return null;
		}

		$current = $manager->get_current_language();
		$default = $manager->get_default_language();

		if ( ! $default || $current->code === $default->code ) {
			return null;
		}

		return $current->code;
	}

	private static function is_rest(): bool {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko rozpoznanie rodzaju żądania
		if ( isset( $_GET['rest_route'] ) ) {
			return true;
		}

		$prefix = '/' . trim( rest_get_url_prefix(), '/' ) . '/';

		return str_contains( self::request_path(), $prefix );
	}

	private static function is_allowed_rest(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko odczyt kontekstu żądania
		if ( 'edit' === sanitize_key( wp_unslash( $_GET['context'] ?? '' ) ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko rozpoznanie trasy
		$route = isset( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : self::request_path();

		/**
		 * Trasy REST, w których teksty obiektów w miejscu podawane są w języku gościa.
		 * Domyślnie tylko Store API WooCommerce (bloki sklepu, koszyka i kasy) — `wc/v3`
		 * służy integracjom (feedy, ERP) i ma zostać w języku źródłowym.
		 *
		 * @param string[] $prefixes
		 */
		$prefixes = (array) apply_filters( 'taplang_inplace_rest_prefixes', [ '/wc/store/' ] );

		foreach ( $prefixes as $prefix ) {
			if ( is_string( $prefix ) && '' !== $prefix && str_contains( $route, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	private static function request_path(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return (string) wp_parse_url( $uri, PHP_URL_PATH );
	}

	private static function manager(): LanguageManager {
		return self::$manager ??= new LanguageManager();
	}
}
