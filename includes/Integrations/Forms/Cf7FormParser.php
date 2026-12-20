<?php

namespace TapLang\Integrations\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Rozbija definicję formularza Contact Form 7 na kawałki tłumaczalne i nietykalne.
 *
 * Treść formularza to mieszanka HTML-a i tagów CF7 (`[text* your-name "Jan"]`).
 * Tłumaczyć wolno wyłącznie tekst widoczny dla użytkownika: węzły tekstowe HTML
 * oraz wartość opcji `placeholder`. Nazwy pól (`your-name`) muszą zostać —
 * to po nich szablon maila podstawia dane, a ich zmiana cicho psuje wysyłkę.
 *
 * Klasa jest czysta (bez WP) — testowalna jednostkowo.
 */
class Cf7FormParser {

	/**
	 * Znane typy pól CF7 — zweryfikowane w źródle CF7 6.1.7 (wywołania
	 * `wpcf7_add_form_tag()` we wszystkich `modules/*.php`). Tylko `[` zaczynające
	 * jeden z tych typów jest traktowane jako granica znacznika CF7; dowolny inny
	 * `[...]` (np. literalny nawias w etykiecie: "Imię [opcjonalnie]") zostaje
	 * zwykłym, tłumaczalnym tekstem HTML.
	 *
	 * Wołający może rozszerzyć listę (np. o typy z dodatków CF7 jak reCAPTCHA)
	 * i przekazać ją jako `$tag_types` — ta klasa nie zna WP, więc filtrowanie
	 * (`taplang_cf7_tag_types`) stosuje `Cf7FieldProvider`, nie ona sama.
	 *
	 * @var string[]
	 */
	public const DEFAULT_TAG_TYPES = [
		'text', 'text*', 'email', 'email*', 'url', 'url*', 'tel', 'tel*',
		'textarea', 'textarea*', 'checkbox', 'checkbox*', 'radio',
		'date', 'date*', 'file', 'file*', 'number', 'number*', 'range', 'range*',
		'select', 'select*', 'acceptance', 'quiz', 'captchac', 'captchar',
		'hidden', 'submit', 'response',
	];

	/** Znacznik HTML. */
	private const HTML_TAG = '/(<[^>]*>)/';

	/**
	 * Wartości w tagu CF7, które są wyłącznie tekstem wyświetlanym.
	 *
	 * Świadomie NIE ma tu opcji list wyboru (`[select]`, `[radio]`, `[checkbox]`) —
	 * ich wartości trafiają do wysłanego maila i są dopasowywane w szablonie,
	 * więc przetłumaczenie ich po cichu zmienia dane zgłoszenia.
	 */
	private const DISPLAY_VALUE_PATTERNS = [
		'/placeholder\s+"([^"]+)"/i',   // podpowiedź w polu
		'/^\[submit\b[^"]*"([^"]+)"/i', // etykieta przycisku wysyłki
	];

	/**
	 * @param string[]|null $tag_types własna lista typów zamiast DEFAULT_TAG_TYPES
	 * @return array<int,array{text:string,translatable:bool}> kawałki w kolejności występowania
	 */
	public static function tokenize( string $form, ?array $tag_types = null ): array {
		$tokens  = [];
		$pattern = self::tag_pattern( $tag_types ?? self::DEFAULT_TAG_TYPES );

		foreach ( self::split_keep( $pattern, $form ) as $part ) {
			if ( 1 === preg_match( $pattern, $part ) ) {
				foreach ( self::tokenize_cf7_tag( $part ) as $token ) {
					$tokens[] = $token;
				}
				continue;
			}

			foreach ( self::split_keep( self::HTML_TAG, $part ) as $html_part ) {
				$is_tag = 1 === preg_match( self::HTML_TAG, $html_part );

				$tokens[] = [
					'text'         => $html_part,
					'translatable' => ! $is_tag && self::has_words( $html_part ),
				];
			}
		}

		return $tokens;
	}

	/**
	 * Tłumaczalne fragmenty formularza, kluczowane pozycją tokenu. Indeks jest
	 * stabilny, dopóki źródłowy formularz się nie zmieni — a gdy się zmieni,
	 * SyncTracker i tak pokazuje pole jako wymagające aktualizacji.
	 *
	 * @param string[]|null $tag_types własna lista typów zamiast DEFAULT_TAG_TYPES
	 * @return array<string,string> "form.<index>" => tekst
	 */
	public static function translatable_parts( string $form, ?array $tag_types = null ): array {
		$parts = [];

		foreach ( self::tokenize( $form, $tag_types ) as $index => $token ) {
			if ( $token['translatable'] ) {
				// Do tłumaczenia idzie sam tekst — wcięcia i przełamania wierszy
				// wokół niego wracają nietknięte przy składaniu formularza,
				// bo silnik tłumaczeń zwraca tekst przycięty.
				$parts[ 'form.' . $index ] = trim( $token['text'] );
			}
		}

		return $parts;
	}

	/**
	 * Odtwarza formularz ze ŹRÓDŁA, podstawiając przetłumaczone fragmenty.
	 * Bazą jest zawsze źródło, żeby częściowe tłumaczenie nie sklejało formularza
	 * z niespójnych kawałków.
	 *
	 * @param array<string,string> $translated "form.<index>" => tekst
	 * @param string[]|null        $tag_types  własna lista typów zamiast DEFAULT_TAG_TYPES
	 */
	public static function rebuild( string $source_form, array $translated, ?array $tag_types = null ): string {
		$out = '';

		foreach ( self::tokenize( $source_form, $tag_types ) as $index => $token ) {
			$key = 'form.' . $index;

			if ( ! $token['translatable'] || ! isset( $translated[ $key ] ) || '' === trim( $translated[ $key ] ) ) {
				$out .= $token['text'];
				continue;
			}

			// Przywracamy oryginalne otoczenie tekstu, żeby tłumaczenie nie sklejało
			// etykiety z polem formularza (`<label>Nazwa[text* ...]`).
			$out .= self::leading_space( $token['text'] )
				. trim( $translated[ $key ] )
				. self::trailing_space( $token['text'] );
		}

		return $out;
	}

	/**
	 * Tag CF7 jest nietykalny poza jedną wartością: tekstem podpowiedzi.
	 *
	 * @return array<int,array{text:string,translatable:bool}>
	 */
	private static function tokenize_cf7_tag( string $tag ): array {
		$value  = null;
		$offset = 0;

		foreach ( self::DISPLAY_VALUE_PATTERNS as $pattern ) {
			if ( preg_match( $pattern, $tag, $matches, PREG_OFFSET_CAPTURE ) ) {
				[ $value, $offset ] = $matches[1];
				break;
			}
		}

		if ( null === $value ) {
			return [ [ 'text' => $tag, 'translatable' => false ] ];
		}

		return [
			[ 'text' => substr( $tag, 0, $offset ), 'translatable' => false ],
			[ 'text' => $value, 'translatable' => true ],
			[ 'text' => substr( $tag, $offset + strlen( $value ) ), 'translatable' => false ],
		];
	}

	/**
	 * Buduje wzorzec granicy znacznika CF7 z listy typów — od `[typ` do
	 * najbliższego `]` (CF7 nie zagnieżdża tagów). Typy sortowane od
	 * najdłuższych, żeby np. "select" nie ucięło dopasowania przed "select*".
	 *
	 * @param string[] $tag_types
	 */
	private static function tag_pattern( array $tag_types ): string {
		$escaped = array_map( static fn( string $t ): string => preg_quote( $t, '/' ), $tag_types );

		usort( $escaped, static fn( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );

		return '/(\[(?:' . implode( '|', $escaped ) . ')\b[^\]]*\])/i';
	}

	/**
	 * @param string $pattern wzorzec z DOKŁADNIE jedną grupą przechwytującą wokół separatora
	 * @return string[] tekst i separatory w kolejności występowania
	 */
	private static function split_keep( string $pattern, string $subject ): array {
		$parts = preg_split( $pattern, $subject, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );

		return is_array( $parts ) ? $parts : [ $subject ];
	}

	private static function leading_space( string $text ): string {
		preg_match( '/^\s*/u', $text, $m );

		return $m[0] ?? '';
	}

	private static function trailing_space( string $text ): string {
		preg_match( '/\s*$/u', $text, $m );

		return $m[0] ?? '';
	}

	/** Czy fragment zawiera cokolwiek do przetłumaczenia — litery, nie same spacje i znaki? */
	private static function has_words( string $text ): bool {
		return 1 === preg_match( '/\p{L}/u', $text );
	}
}
