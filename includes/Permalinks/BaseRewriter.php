<?php

namespace TapLang\Permalinks;

defined( 'ABSPATH' ) || exit;

/**
 * Czysta logika przetłumaczonych baz adresów (bez WordPressa poza sanitize_title).
 *
 * „Prefiks” to dosłowna część bazy przed pierwszym tagiem przepisywania:
 * `sklep/%product_cat%` → `sklep`, baza kategorii z frontem `/blog/` → `blog/category`.
 * Słownik tłumaczeń jest kluczowany prefiksem źródłowym, nie typem treści — dwie bazy
 * zaczynające się tym samym prefiksem dzielą jedno tłumaczenie.
 */
final class BaseRewriter {

	/**
	 * Dosłowne segmenty bazy przed pierwszym tagiem.
	 *
	 * @param string[] $tags Tagi przepisywania (`$wp_rewrite->rewritecode`), np. `%product_cat%`.
	 */
	public static function literal_prefix( string $slug, string $front, array $tags ): string {
		$segments = [];
		foreach ( explode( '/', trim( $front, '/' ) . '/' . trim( $slug, '/' ) ) as $segment ) {
			if ( '' === $segment ) {
				continue;
			}
			foreach ( $tags as $tag ) {
				if ( '' !== $tag && str_contains( $segment, $tag ) ) {
					break 2;
				}
			}
			$segments[] = $segment;
		}

		return implode( '/', $segments );
	}

	/** Każdy segment przez sanitize_title; puste segmenty i ukośniki na brzegach znikają. */
	public static function sanitize( string $value ): string {
		$segments = [];
		foreach ( explode( '/', $value ) as $segment ) {
			$segment = sanitize_title( $segment );
			if ( '' !== $segment ) {
				$segments[] = $segment;
			}
		}

		return implode( '/', $segments );
	}

	/**
	 * Obok każdej reguły zaczynającej się prefiksem źródłowym dokłada jej kopię
	 * z prefiksem przetłumaczonym (to samo zapytanie). Kolejność reguł zostaje
	 * zachowana, a istniejących wzorców nic nie nadpisuje.
	 *
	 * @param array<string,string>   $rules wzorzec => zapytanie
	 * @param array<string,string[]> $map   prefiks źródłowy => przetłumaczone prefiksy
	 * @return array<string,string>
	 */
	public static function translate_rules( array $rules, array $map ): array {
		$sources = self::longest_first( array_keys( $map ) );
		if ( ! $sources ) {
			return $rules;
		}

		$result = [];
		foreach ( $rules as $pattern => $query ) {
			$result[ $pattern ] = $query;

			$pattern = (string) $pattern;
			$caret   = str_starts_with( $pattern, '^' ) ? '^' : '';
			$body    = substr( $pattern, strlen( $caret ) );

			foreach ( $sources as $source ) {
				if ( ! str_starts_with( $body, $source . '/' ) ) {
					continue;
				}
				$rest = substr( $body, strlen( $source ) );
				foreach ( $map[ $source ] as $translated ) {
					$copy = $caret . $translated . $rest;
					if ( ! isset( $rules[ $copy ] ) && ! isset( $result[ $copy ] ) ) {
						$result[ $copy ] = $query;
					}
				}
				break;
			}
		}

		return $result;
	}

	/**
	 * Podmienia prefiks na początku ścieżki (najdłuższy pasujący). Ścieżka bez
	 * ukośnika na początku; reszta, z końcowym ukośnikiem, zostaje bez zmian.
	 *
	 * @param array<string,string> $pairs prefiks źródłowy => prefiks docelowy
	 */
	public static function replace_prefix( string $path, array $pairs ): string {
		foreach ( self::longest_first( array_keys( $pairs ) ) as $source ) {
			if ( self::starts_with_segment( $path, $source ) ) {
				return $pairs[ $source ] . substr( $path, strlen( $source ) );
			}
		}

		return $path;
	}

	/**
	 * Adres z podmienionym prefiksem bazy. Ścieżka liczona od katalogu instalacji,
	 * a w trybie katalogów — po segmencie języka (`$lang_segment`, np. `en`).
	 *
	 * @param array<string,string> $pairs prefiks źródłowy => prefiks docelowy
	 */
	public static function localize_url( string $url, string $home_path, string $lang_segment, array $pairs ): string {
		if ( ! $pairs || ! preg_match( '#^((?:[a-z][a-z0-9+.-]*:)?//[^/?\#]*)?([^?\#]*)(.*)$#i', $url, $m ) ) {
			return $url;
		}

		[ , $origin, $path, $tail ] = $m;

		$split = self::split_path( $path, $home_path, $lang_segment );
		if ( null === $split ) {
			return $url;
		}

		[ $base, $rest ] = $split;
		$replaced        = self::replace_prefix( $rest, $pairs );

		return $replaced === $rest ? $url : $origin . $base . $replaced . $tail;
	}

	/**
	 * Ścieżka adresu podzielona na część do katalogu instalacji i segmentu języka
	 * (z ukośnikiem na końcu) oraz resztę. Null dla ścieżki spoza witryny.
	 *
	 * @return array{0:string,1:string}|null
	 */
	public static function split_path( string $path, string $home_path, string $lang_segment ): ?array {
		$base = '/' . trim( $home_path, '/' );
		$base = '/' === $base ? '/' : $base . '/';
		if ( ! str_starts_with( $path . '/', $base ) ) {
			return null;
		}

		if ( '' !== $lang_segment && str_starts_with( substr( $path, strlen( $base ) ) . '/', $lang_segment . '/' ) ) {
			$base .= $lang_segment . '/';
		}

		if ( strlen( $base ) > strlen( $path ) ) {
			return null;
		}

		return [ $base, (string) substr( $path, strlen( $base ) ) ];
	}

	/**
	 * Ścieżka z właściwym wariantem bazy albo null, gdy już jest właściwa (lub nie
	 * zaczyna się żadną znaną bazą).
	 *
	 * @param array<string,string[]> $variants prefiks źródłowy => wszystkie warianty
	 * @param array<string,string>   $desired  prefiks źródłowy => wariant dla bieżącego języka
	 */
	public static function canonical_path( string $path, array $variants, array $desired ): ?string {
		$match = self::match_variant( $path, $variants );
		if ( null === $match ) {
			return null;
		}

		$want = $desired[ $match['source'] ] ?? $match['source'];

		return $want === $match['variant'] ? null : $want . substr( $path, strlen( $match['variant'] ) );
	}

	/**
	 * Wariant prefiksu na początku ścieżki: najdłuższy z wariantów (źródło
	 * i wszystkie tłumaczenia) któregokolwiek prefiksu.
	 *
	 * @param array<string,string[]> $variants prefiks źródłowy => warianty
	 * @return array{source:string,variant:string}|null
	 */
	public static function match_variant( string $path, array $variants ): ?array {
		$best = null;
		foreach ( $variants as $source => $list ) {
			foreach ( $list as $variant ) {
				if ( self::starts_with_segment( $path, $variant )
					&& ( null === $best || strlen( $variant ) > strlen( $best['variant'] ) ) ) {
					$best = [ 'source' => (string) $source, 'variant' => $variant ];
				}
			}
		}

		return $best;
	}

	/**
	 * Błędy tłumaczeń, które zepsułyby routing. Reguły przetłumaczonych baz nie
	 * znają języka, więc wariant jednej bazy nie może się powtórzyć w żadnej innej —
	 * w żadnym języku — ani zaczynać się od sluga języka.
	 *
	 * @param array<string,array<string,string>> $translations prefiks źródłowy => język => prefiks (po sanitize)
	 * @param string[]                           $sources      wszystkie prefiksy źródłowe
	 * @param string[]                           $reserved     slugi języków w adresach
	 * @return array<int,array{source:string,lang:string,value:string,code:string,other:string}>
	 */
	public static function validate( array $translations, array $sources, array $reserved ): array {
		$owner = [];
		foreach ( $sources as $source ) {
			$owner[ (string) $source ] = (string) $source;
		}

		$errors = [];
		foreach ( $translations as $source => $langs ) {
			$source = (string) $source;
			foreach ( $langs as $lang => $value ) {
				$value = (string) $value;
				if ( '' === $value || $value === $source ) {
					continue;
				}

				$first = explode( '/', $value )[0];
				if ( in_array( $first, $reserved, true ) ) {
					$errors[] = [ 'source' => $source, 'lang' => (string) $lang, 'value' => $value, 'code' => 'reserved', 'other' => $first ];
					continue;
				}

				if ( isset( $owner[ $value ] ) && $owner[ $value ] !== $source ) {
					$errors[] = [ 'source' => $source, 'lang' => (string) $lang, 'value' => $value, 'code' => 'taken', 'other' => $owner[ $value ] ];
					continue;
				}

				$owner[ $value ] = $source;
			}
		}

		return $errors;
	}

	private static function starts_with_segment( string $path, string $prefix ): bool {
		return '' !== $prefix && ( $path === $prefix || str_starts_with( $path, $prefix . '/' ) );
	}

	/**
	 * @param string[] $prefixes
	 * @return string[]
	 */
	private static function longest_first( array $prefixes ): array {
		$prefixes = array_values( array_filter( array_map( 'strval', $prefixes ), static fn( $p ) => '' !== $p ) );
		usort( $prefixes, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );

		return $prefixes;
	}
}
