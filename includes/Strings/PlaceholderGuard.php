<?php

namespace TapLang\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * Chroni placeholdery (`%s`, `%1$d`, `%%`, `{name}`) i znaczniki HTML przed silnikiem
 * tłumaczeń. MyMemory potrafi je przetłumaczyć, przestawić albo zjeść, a string z
 * uszkodzonym `%s` wywala `sprintf()` w motywie — dlatego przed wysłaniem podmieniamy je
 * na neutralne tokeny, a po powrocie przywracamy i weryfikujemy komplet.
 *
 * Klasa jest czysta (bez WP) — testowalna jednostkowo.
 */
class PlaceholderGuard {

	/**
	 * Token musi przetrwać tłumaczenie: bez cyfr sklejonych z literami, bez znaków
	 * specjalnych, które API mogłoby usunąć. Format „SNPXX" (np. SNPAA, SNPAB).
	 */
	private const TOKEN_PREFIX = 'SNP';

	private const PATTERNS = [
		'/%(?:\d+\$)?[+-]?(?:\d+)?(?:\.\d+)?[bcdeEfFgGosuxX%]/', // sprintf
		'/\{[a-zA-Z0-9_.-]+(?:="[^"{}]*")?\}/',                 // {name}, {field_id="2"} (WPForms)
		'/<[^<>]+>/',                                             // znaczniki HTML
	];

	/** @var string[] */
	private array $placeholders = [];

	/** @var string[] wzorce użyte przez tę instancję */
	private array $patterns;

	/**
	 * @param string[]|null $patterns Własny zestaw wzorców zamiast domyślnego —
	 *                                np. zmienne tytułów SEO (`%%title%%`, `%sep%`),
	 *                                których domyślny wzorzec sprintf rozerwałby w środku.
	 */
	public function __construct( ?array $patterns = null ) {
		$this->patterns = $patterns ?? self::PATTERNS;
	}

	/** Zamienia placeholdery na tokeny; zapamiętuje oryginały do przywrócenia. */
	public function mask( string $text ): string {
		$this->placeholders = [];
		$guard              = $this;

		foreach ( $this->patterns as $pattern ) {
			$text = (string) preg_replace_callback(
				$pattern,
				static function ( array $matches ) use ( $guard ): string {
					return $guard->store( $matches[0] );
				},
				$text
			);
		}

		return $text;
	}

	/** @internal wywoływane z callbacku preg_replace_callback w mask() */
	public function store( string $placeholder ): string {
		$index                = count( $this->placeholders );
		$this->placeholders[] = $placeholder;
		return self::token( $index );
	}

	/**
	 * Przywraca oryginalne placeholdery. API bywa kreatywne z wielkością liter i
	 * spacjami wokół tokenu, więc dopasowujemy bez rozróżniania wielkości liter.
	 */
	public function unmask( string $text ): string {
		// Placeholdery bywają zagnieżdżone — `<a href="%s">` maskuje się jako token
		// zawierający w środku token po `%s`. Powtarzamy przebieg, aż nic się nie zmieni.
		for ( $pass = 0; $pass < 5; $pass++ ) {
			$before = $text;

			foreach ( $this->placeholders as $index => $placeholder ) {
				// Callback, nie zwykły replacement — placeholder typu `%1$05d` zawiera `$0`,
				// co w łańcuchu zastępującym preg_replace() byłoby wsteczną referencją.
				$text = (string) preg_replace_callback(
					'/' . preg_quote( self::token( $index ), '/' ) . '/i',
					static fn(): string => $placeholder,
					$text
				);
			}

			if ( $before === $text ) {
				break;
			}
		}

		return $text;
	}

	/**
	 * Czy tłumaczenie zawiera dokładnie ten sam zestaw placeholderów co oryginał?
	 * Kolejność bywa inna (języki mają inny szyk zdania) i to jest w porządku dla
	 * `%1$s`, ale liczba i rodzaj muszą się zgadzać.
	 */
	/** @param string[]|null $patterns własny zestaw wzorców (patrz konstruktor) */
	public static function is_valid( string $source, string $translated, ?array $patterns = null ): bool {
		$expected = self::extract( $source, $patterns );
		$actual   = self::extract( $translated, $patterns );

		sort( $expected );
		sort( $actual );

		return $expected === $actual;
	}

	/**
	 * @param string[]|null $patterns własny zestaw wzorców (patrz konstruktor)
	 * @return string[]
	 */
	public static function extract( string $text, ?array $patterns = null ): array {
		$found = [];

		foreach ( $patterns ?? self::PATTERNS as $pattern ) {
			if ( preg_match_all( $pattern, $text, $matches ) ) {
				foreach ( $matches[0] as $match ) {
					$found[] = $match;
				}
			}
		}

		return $found;
	}

	private static function token( int $index ): string {
		$letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$first   = $letters[ intdiv( $index, 26 ) % 26 ];
		$second  = $letters[ $index % 26 ];

		return self::TOKEN_PREFIX . $first . $second;
	}
}
