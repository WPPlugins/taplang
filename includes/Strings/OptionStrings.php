<?php

namespace TapLang\Strings;

use TapLang\Integrations\WpmlConfig\WpmlConfigParser;

defined( 'ABSPATH' ) || exit;

/**
 * Wartości z `wp_options` objęte tłumaczeniem — tekst wpisany przez administratora
 * na własnej stronie ustawień motywu/wtyczki (np. „Ustawienia stopki").
 *
 * Skaner stringów widzi tylko literały gettext w kodzie; treść z bazy trzeba
 * wskazać ręcznie kluczem opcji. Klucz może kończyć się `*` — `options_*` obejmuje
 * całą stronę opcji ACF, bo ACF trzyma każde pole jako osobną opcję.
 */
class OptionStrings {

	private const OPT_KEYS      = 'taplang_translated_options';
	private const CACHE_KEY     = 'taplang_resolved_option_keys';
	private const GROUP         = 'options';
	private const MAX_TEXT_LEN  = 5000;
	private const MAX_DEPTH     = 10;
	private const MIN_PATTERN_LEN = 4;

	/**
	 * Opcje, których wartość nigdy nie trafi do rejestru stringów — niezależnie od
	 * tego, jaki klucz/wzorzec administrator wskaże. Wzorzec typu `a*` mógłby wciągnąć
	 * dowolną opcję zaczynającą się na tę literę, w tym takie z sekretami, a wartości
	 * są wysyłane do zewnętrznego API tłumaczeń (MyMemory).
	 */
	private const BLOCKED_OPTIONS = [ 'admin_email', 'siteurl', 'home', 'users_can_register' ];

	/** Fragmenty nazw opcji, których wartość jest z reguły sekretem/tokenem, nie tekstem do tłumaczenia. */
	private const BLOCKED_NAME_PATTERN = '/(_key|_secret|_token|_password|_pass|_salt|_hash|_nonce|_credential|_api|_auth|^mailserver_|^auth_)/i';

	/** Klucze i wzorce zapisane przez administratora. @return string[] */
	public static function get_keys(): array {
		$keys = get_option( self::OPT_KEYS, [] );

		return is_array( $keys ) ? array_values( array_filter( array_map( 'strval', $keys ) ) ) : [];
	}

	/** @param string[] $keys */
	public static function save_keys( array $keys ): void {
		$clean = [];

		foreach ( $keys as $key ) {
			$key = trim( (string) $key );
			// Nazwy opcji WordPressa to w praktyce [a-z0-9_-], gwiazdka na końcu to nasz wzorzec.
			if ( '' === $key || ! preg_match( '/^[A-Za-z0-9_\-.:]+\*?$/', $key ) ) {
				continue;
			}

			// Wzorzec typu "a*" rozwija się na wszystkie opcje zaczynające się na tę
			// literę — za szeroki, żeby bezpiecznie wysyłać wynik do zewnętrznego API.
			$prefix = rtrim( $key, '*' );
			if ( str_ends_with( $key, '*' ) && strlen( $prefix ) < self::MIN_PATTERN_LEN ) {
				continue;
			}

			$clean[ $key ] = true;
		}

		update_option( self::OPT_KEYS, array_keys( $clean ) );
		delete_transient( self::CACHE_KEY );
	}

	public static function add_key( string $key ): bool {
		$keys = self::get_keys();

		if ( in_array( $key, $keys, true ) ) {
			return false;
		}

		$keys[] = $key;
		self::save_keys( $keys );

		return true;
	}

	public static function remove_key( string $key ): void {
		self::save_keys( array_values( array_diff( self::get_keys(), [ $key ] ) ) );
	}

	/**
	 * Rozwija wzorce na konkretne nazwy opcji istniejące w bazie. Wołane na każdym
	 * żądaniu frontu, więc wynik siedzi w transiencie czyszczonym przy zapisie listy.
	 *
	 * @return string[]
	 */
	public static function resolve_keys(): array {
		$patterns  = array_values( array_unique( array_merge( self::get_keys(), array_keys( self::config_paths() ) ) ) );
		$signature = md5( implode( '|', $patterns ) );

		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && ( $cached['signature'] ?? null ) === $signature && is_array( $cached['keys'] ?? null ) ) {
			return $cached['keys'];
		}

		global $wpdb;

		$resolved = [];

		foreach ( $patterns as $key ) {
			if ( ! str_contains( $key, '*' ) ) {
				$resolved[ $key ] = true;
				continue;
			}

			// `*` może stać też w środku nazwy (np. `woocommerce_*_settings` z integracji).
			$like = implode( '%', array_map( [ $wpdb, 'esc_like' ], explode( '*', $key ) ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$names = $wpdb->get_col(
				$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like )
			);

			foreach ( (array) $names as $name ) {
				$resolved[ (string) $name ] = true;
			}
		}

		foreach ( array_keys( $resolved ) as $name ) {
			if ( in_array( $name, self::BLOCKED_OPTIONS, true ) || preg_match( self::BLOCKED_NAME_PATTERN, $name ) ) {
				unset( $resolved[ $name ] );
			}
		}

		$list = array_map( 'strval', array_keys( $resolved ) );
		set_transient( self::CACHE_KEY, [ 'signature' => $signature, 'keys' => $list ], HOUR_IN_SECONDS );

		return $list;
	}

	/**
	 * Opcje wskazane przez integracje (np. sekcje `admin-texts` plików wpml-config.xml)
	 * razem z podkluczami, które mają tekst. Nazwa i podklucz mogą zawierać `*`; liść
	 * (pusta tablica) = cała wartość.
	 *
	 * @return array<string,array<mixed>>
	 */
	public static function config_paths(): array {
		/** @param array<string,array<mixed>> $paths nazwa opcji => drzewo podkluczy */
		$paths = apply_filters( 'taplang_option_string_paths', [] );

		return is_array( $paths ) ? array_filter( $paths, 'is_array' ) : [];
	}

	/**
	 * Wciąga bieżące wartości wskazanych opcji do rejestru stringów, żeby dało się
	 * je przetłumaczyć na liście. Zwraca liczbę zebranych tekstów.
	 */
	public static function collect_all(): int {
		$collected = 0;
		$manual    = self::get_keys();
		$config    = self::config_paths();

		foreach ( self::resolve_keys() as $key ) {
			$value = get_option( $key, null );

			if ( null === $value ) {
				continue;
			}

			$tree = self::matching_tree( $key, $manual, $config );
			$collected += null === $tree ? self::collect_value( $value ) : self::collect_tree( $value, $tree );

			// Bufor rejestru ma twardy limit 500 pozycji — przy większym zestawie opcji
			// bez zrzutu po każdym kluczu reszta przepadłaby po cichu.
			StringRegistry::flush();
		}

		return $collected;
	}

	/**
	 * Drzewo podkluczy dla opcji albo null = cała wartość (opcja wskazana ręcznie
	 * albo liść w konfiguracji integracji).
	 *
	 * @param string[]                   $manual
	 * @param array<string,array<mixed>> $config
	 * @return array<mixed>|null
	 */
	private static function matching_tree( string $option, array $manual, array $config ): ?array {
		foreach ( $manual as $pattern ) {
			if ( $pattern === $option || ( str_ends_with( $pattern, '*' ) && str_starts_with( $option, rtrim( $pattern, '*' ) ) ) ) {
				return null;
			}
		}

		foreach ( $config as $pattern => $tree ) {
			if ( WpmlConfigParser::matches( (string) $pattern, $option ) ) {
				return [] === $tree ? null : $tree;
			}
		}

		return null;
	}

	/**
	 * Zbiera tylko wartości pod wskazanymi podkluczami.
	 *
	 * @param mixed        $value
	 * @param array<mixed> $tree
	 */
	private static function collect_tree( $value, array $tree, int $depth = 0 ): int {
		if ( $depth > self::MAX_DEPTH || ! ( is_array( $value ) || is_object( $value ) ) ) {
			return 0;
		}

		$collected = 0;
		foreach ( (array) $value as $key => $item ) {
			foreach ( $tree as $pattern => $children ) {
				if ( ! WpmlConfigParser::matches( (string) $pattern, (string) $key ) ) {
					continue;
				}

				$collected += [] === $children ? self::collect_value( $item, $depth + 1 ) : self::collect_tree( $item, (array) $children, $depth + 1 );
				break;
			}
		}

		return $collected;
	}

	/** @param mixed $value */
	private static function collect_value( $value, int $depth = 0 ): int {
		if ( $depth > self::MAX_DEPTH ) {
			return 0;
		}

		if ( is_array( $value ) || is_object( $value ) ) {
			$collected = 0;
			foreach ( (array) $value as $item ) {
				$collected += self::collect_value( $item, $depth + 1 );
			}
			return $collected;
		}

		if ( ! self::is_translatable_text( $value ) ) {
			return 0;
		}

		StringRegistry::register( (string) $value, self::GROUP );

		return 1;
	}

	/**
	 * Odsiewa to, co wygląda na dane, a nie na tekst do przeczytania: liczby, ID,
	 * adresy URL, kolory hex, wartości logiczne i zrzuty dłuższe niż limit rejestru.
	 *
	 * @param mixed $value
	 */
	public static function is_translatable_text( $value ): bool {
		if ( ! is_string( $value ) ) {
			return false;
		}

		$text = trim( $value );

		if ( '' === $text || strlen( $text ) > self::MAX_TEXT_LEN ) {
			return false;
		}

		if ( is_numeric( $text ) ) {
			return false;
		}

		if ( in_array( strtolower( $text ), [ 'yes', 'no', 'true', 'false', 'on', 'off' ], true ) ) {
			return false;
		}

		if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $text ) ) {
			return false;
		}

		if ( preg_match( '#^(https?:)?//#i', $text ) || str_starts_with( $text, 'data:' ) ) {
			return false;
		}

		// Pojedynczy ciąg bez spacji dłuższy niż typowe słowo to zwykle token/klucz
		// API, hash albo base64 — nie zdanie do przetłumaczenia i wysłania dalej.
		if ( ! str_contains( $text, ' ' ) && strlen( $text ) > 40 ) {
			return false;
		}

		// Tekst bez ani jednej litery (same znaki interpunkcyjne, separatory itp.)
		// nie ma czego tłumaczyć.
		return (bool) preg_match( '/\p{L}/u', $text );
	}

	/**
	 * Podpowiadanie kluczy w formularzu — nazwy opcji pasujące do wpisanego fragmentu.
	 *
	 * @return string[]
	 */
	public static function search_option_names( string $term, int $limit = 30 ): array {
		global $wpdb;

		$term = trim( $term );
		if ( '' === $term ) {
			return [];
		}

		$like = '%' . $wpdb->esc_like( $term ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options}
				 WHERE option_name LIKE %s AND option_name NOT LIKE %s
				 ORDER BY option_name ASC LIMIT %d",
				$like,
				$wpdb->esc_like( '_transient' ) . '%',
				$limit
			)
		);

		return array_map( 'strval', (array) $names );
	}
}
