<?php

namespace TapLang\Strings;

use TapLang\Database\StringsTable;

defined( 'ABSPATH' ) || exit;

/**
 * Zbiera stringi do rejestru. Nigdy nie pisze do bazy w trakcie żądania — filtr
 * `gettext` odpala się setki razy na stronę, więc wszystko ląduje w buforze w pamięci
 * i idzie jednym INSERT-em na `shutdown`.
 */
class StringRegistry {

	private const OPT_DISCOVERY = 'taplang_strings_discovery';
	private const MAX_BUFFER    = 500;

	/** @var array<string,array{text:string,context:string,group:string,type:string}> */
	private static array $buffer = [];

	/** @var string[]|null */
	private static ?array $ignored_groups = null;

	/** Czy zbierać stringi napotkane w czasie działania witryny (opcja w Ustawieniach). */
	public static function is_discovery_enabled(): bool {
		return (bool) get_option( self::OPT_DISCOVERY, false );
	}

	/**
	 * Domeny pomijane przy wykrywaniu runtime. Rdzeń WordPressa (`default`) ma własne
	 * pliki .mo dla każdego języka — zbieranie go zalewa listę setkami stringów, których
	 * nikt nie będzie tłumaczył ręcznie. Motyw lub wtyczka mogą to zmienić filtrem.
	 *
	 * @return string[]
	 */
	public static function get_ignored_groups(): array {
		// Statyczny cache — `collect()` woła to z filtra gettext, czyli setki razy na stronę.
		if ( null === self::$ignored_groups ) {
			self::$ignored_groups = array_map( 'strval', (array) apply_filters( 'taplang_strings_ignored_groups', [ 'default' ] ) );
		}

		return self::$ignored_groups;
	}

	/**
	 * @param 'scan'|'runtime'|'registered' $type
	 */
	public static function collect( string $text, string $group = '', string $context = '', string $type = 'runtime' ): void {
		if ( '' === trim( $text ) || count( self::$buffer ) >= self::MAX_BUFFER ) {
			return;
		}

		if ( 'runtime' === $type && in_array( $group, self::get_ignored_groups(), true ) ) {
			return;
		}

		// Stringi dłuższe niż typowy tekst UI to zwykle zrzuty HTML albo dane — pomijamy,
		// żeby nie zaśmiecać listy tłumacza.
		if ( strlen( $text ) > 5000 ) {
			return;
		}

		$hash = StringsTable::hash( $text, $context );

		self::$buffer[ $hash ] = [
			'text'    => $text,
			'context' => $context,
			'group'   => $group,
			'type'    => $type,
		];
	}

	/** Rejestracja jawna z motywu — zapis natychmiastowy, bo to pojedyncze wywołania. */
	public static function register( string $text, string $group = 'theme', string $context = '' ): void {
		if ( '' === trim( $text ) ) {
			return;
		}

		self::collect( $text, $group, $context, 'registered' );
	}

	/** @param array<array{text:string,context:string,group:string,type:string}> $strings */
	public static function save_many( array $strings ): int {
		return StringsTable::insert_many( $strings );
	}

	public static function flush(): void {
		if ( empty( self::$buffer ) ) {
			return;
		}

		$buffer       = self::$buffer;
		self::$buffer = [];

		StringsTable::insert_many( array_values( $buffer ) );
	}

	/** @return array<string,array{text:string,context:string,group:string,type:string}> */
	public static function get_buffer(): array {
		return self::$buffer;
	}
}
