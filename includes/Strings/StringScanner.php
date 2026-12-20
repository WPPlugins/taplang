<?php

namespace TapLang\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * Wyszukuje wywołania gettext w plikach PHP i wyciąga z nich literały.
 *
 * Parsujemy tokenami (`token_get_all`), nie wyrażeniami regularnymi — regex nie odróżnia
 * `__( 'Tekst' )` od tego samego ciągu w komentarzu albo w innym stringu, a przy
 * apostrofach w treści (`__( "To jest 'cytat'" )`) po prostu się gubi.
 *
 * Wyrażenia zmienne (`__( $label, 'domain' )`) są z definicji poza zasięgiem skanu
 * statycznego — od nich jest tryb wykrywania w czasie działania witryny.
 */
class StringScanner {

	/**
	 * Funkcje gettext → pozycje argumentów (0-indeksowane).
	 * `text` – tekst źródłowy, `context` – kontekst, `domain` – textdomain.
	 *
	 * @var array<string,array{text:int,context:?int,domain:?int}>
	 */
	private const FUNCTIONS = [
		'__'                      => [ 'text' => 0, 'context' => null, 'domain' => 1 ],
		'_e'                      => [ 'text' => 0, 'context' => null, 'domain' => 1 ],
		'esc_attr__'              => [ 'text' => 0, 'context' => null, 'domain' => 1 ],
		'esc_attr_e'              => [ 'text' => 0, 'context' => null, 'domain' => 1 ],
		'esc_html__'              => [ 'text' => 0, 'context' => null, 'domain' => 1 ],
		'esc_html_e'              => [ 'text' => 0, 'context' => null, 'domain' => 1 ],
		'_x'                      => [ 'text' => 0, 'context' => 1, 'domain' => 2 ],
		'_ex'                     => [ 'text' => 0, 'context' => 1, 'domain' => 2 ],
		'esc_attr_x'              => [ 'text' => 0, 'context' => 1, 'domain' => 2 ],
		'esc_html_x'              => [ 'text' => 0, 'context' => 1, 'domain' => 2 ],
		'_n'                      => [ 'text' => 0, 'context' => null, 'domain' => 3 ],
		'_n_noop'                 => [ 'text' => 0, 'context' => null, 'domain' => 2 ],
		'_nx'                     => [ 'text' => 0, 'context' => 3, 'domain' => 4 ],
		'_nx_noop'                => [ 'text' => 0, 'context' => 2, 'domain' => 3 ],
		'translate'               => [ 'text' => 0, 'context' => null, 'domain' => 1 ],
		'translate_with_gettext_context' => [ 'text' => 0, 'context' => 1, 'domain' => 2 ],
	];

	/** Funkcje z formą mnogą — drugi argument też jest stringiem do przetłumaczenia. */
	private const PLURAL_FUNCTIONS = [ '_n' => 1, '_n_noop' => 1, '_nx' => 1, '_nx_noop' => 1 ];

	/**
	 * Skanuje aktywny motyw (wraz z motywem nadrzędnym, jeśli to motyw potomny).
	 *
	 * @return array{found:int,saved:int}
	 */
	public function scan_theme(): array {
		$paths = [ get_stylesheet_directory() ];

		$parent = get_template_directory();
		if ( $parent !== $paths[0] ) {
			$paths[] = $parent;
		}

		$strings = [];
		foreach ( $paths as $path ) {
			$strings = array_merge( $strings, $this->scan_path( $path ) );
		}

		// Ten sam string może wystąpić w motywie potomnym i nadrzędnym.
		$unique = [];
		foreach ( $strings as $string ) {
			$unique[ $string['text'] . "\x04" . $string['context'] ] = $string;
		}

		$saved = StringRegistry::save_many( array_values( $unique ) );

		return [
			'found' => count( $unique ),
			'saved' => $saved,
		];
	}

	/**
	 * @return array<array{text:string,context:string,group:string,type:string}>
	 */
	public function scan_path( string $directory ): array {
		if ( ! is_dir( $directory ) ) {
			return [];
		}

		$strings = [];

		foreach ( $this->php_files( $directory ) as $file ) {
			$contents = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $contents ) {
				continue;
			}

			foreach ( $this->scan_source( $contents ) as $string ) {
				$strings[] = $string;
			}
		}

		return $strings;
	}

	/**
	 * @return array<array{text:string,context:string,group:string,type:string}>
	 */
	public function scan_source( string $source ): array {
		$tokens  = @token_get_all( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- niepoprawny plik PHP pomijamy zamiast przerywać skan
		$strings = [];
		$count   = count( $tokens );

		for ( $i = 0; $i < $count; $i++ ) {
			$token = $tokens[ $i ];

			if ( ! is_array( $token ) || T_STRING !== $token[0] ) {
				continue;
			}

			$function = $token[1];
			if ( ! isset( self::FUNCTIONS[ $function ] ) ) {
				continue;
			}

			// Wykluczamy metody i wywołania z przestrzeni nazw (`$obj->__()`, `Foo\__()`) —
			// to nie są funkcje gettext WordPressa.
			$previous = $this->previous_meaningful( $tokens, $i );
			if ( null !== $previous && in_array( $previous, [ T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NAME_QUALIFIED, T_FUNCTION ], true ) ) {
				continue;
			}

			$next = $this->next_meaningful_index( $tokens, $i );
			if ( null === $next || '(' !== $tokens[ $next ] ) {
				continue;
			}

			$arguments = $this->read_arguments( $tokens, $next );
			if ( null === $arguments ) {
				continue;
			}

			$spec = self::FUNCTIONS[ $function ];
			$text = $arguments[ $spec['text'] ] ?? null;

			if ( null === $text || '' === trim( $text ) ) {
				continue;
			}

			$context = ( null !== $spec['context'] ) ? ( $arguments[ $spec['context'] ] ?? '' ) : '';
			$domain  = ( null !== $spec['domain'] ) ? ( $arguments[ $spec['domain'] ] ?? '' ) : '';

			$strings[] = [
				'text'    => $text,
				'context' => (string) $context,
				'group'   => (string) $domain,
				'type'    => 'scan',
			];

			// Forma mnoga jest osobnym stringiem do przetłumaczenia.
			if ( isset( self::PLURAL_FUNCTIONS[ $function ] ) ) {
				$plural = $arguments[ self::PLURAL_FUNCTIONS[ $function ] ] ?? null;
				if ( null !== $plural && '' !== trim( $plural ) ) {
					$strings[] = [
						'text'    => $plural,
						'context' => (string) $context,
						'group'   => (string) $domain,
						'type'    => 'scan',
					];
				}
			}
		}

		return $strings;
	}

	/**
	 * Czyta argumenty wywołania zaczynającego się nawiasem pod indeksem `$open`.
	 * Zwraca tylko argumenty będące pojedynczym literałem — pozostałe (zmienne,
	 * konkatenacje, wywołania) dostają `null` i są pomijane przez wywołującego.
	 *
	 * @param array<int,array{0:int,1:string,2:int}|string> $tokens
	 * @return array<int,string|null>|null
	 */
	private function read_arguments( array $tokens, int $open ): ?array {
		$count     = count( $tokens );
		$depth     = 0;
		$arguments = [];
		$current   = [];

		for ( $i = $open; $i < $count; $i++ ) {
			$token = $tokens[ $i ];

			if ( is_string( $token ) ) {
				if ( '(' === $token || '[' === $token ) {
					++$depth;
					if ( 1 === $depth ) {
						continue;
					}
				} elseif ( ')' === $token || ']' === $token ) {
					--$depth;
					if ( 0 === $depth ) {
						$arguments[] = $this->literal_from( $current );
						return $arguments;
					}
				} elseif ( ',' === $token && 1 === $depth ) {
					$arguments[] = $this->literal_from( $current );
					$current     = [];
					continue;
				}
			}

			if ( $depth >= 1 ) {
				$current[] = $token;
			}
		}

		return null;
	}

	/**
	 * @param array<int,array{0:int,1:string,2:int}|string> $argument_tokens
	 */
	private function literal_from( array $argument_tokens ): ?string {
		$meaningful = array_values(
			array_filter(
				$argument_tokens,
				static fn( $token ): bool => ! is_array( $token ) || ! in_array( $token[0], [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true )
			)
		);

		if ( 1 !== count( $meaningful ) ) {
			return null;
		}

		$token = $meaningful[0];
		if ( ! is_array( $token ) || T_CONSTANT_ENCAPSED_STRING !== $token[0] ) {
			return null;
		}

		return self::unquote( $token[1] );
	}

	/** Zdejmuje cudzysłowy i rozwija sekwencje ucieczki dokładnie tak, jak zrobiłby PHP. */
	public static function unquote( string $literal ): string {
		$quote = $literal[0] ?? '';
		$inner = substr( $literal, 1, -1 );

		if ( "'" === $quote ) {
			return str_replace( [ "\\'", '\\\\' ], [ "'", '\\' ], $inner );
		}

		return str_replace(
			[ '\\"', '\\n', '\\t', '\\r', '\\$', '\\\\' ],
			[ '"', "\n", "\t", "\r", '$', '\\' ],
			$inner
		);
	}

	/** @param array<int,array{0:int,1:string,2:int}|string> $tokens */
	private function previous_meaningful( array $tokens, int $index ): ?int {
		for ( $i = $index - 1; $i >= 0; $i-- ) {
			$token = $tokens[ $i ];
			if ( is_array( $token ) && in_array( $token[0], [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) {
				continue;
			}
			return is_array( $token ) ? $token[0] : null;
		}

		return null;
	}

	/** @param array<int,array{0:int,1:string,2:int}|string> $tokens */
	private function next_meaningful_index( array $tokens, int $index ): ?int {
		$count = count( $tokens );

		for ( $i = $index + 1; $i < $count; $i++ ) {
			$token = $tokens[ $i ];
			if ( is_array( $token ) && in_array( $token[0], [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) {
				continue;
			}
			return $i;
		}

		return null;
	}

	/** @return \Generator<string> */
	private function php_files( string $directory ): \Generator {
		$skip = [ 'node_modules', 'vendor', '.git', 'tests', 'dist', 'build' ];

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $directory, \FilesystemIterator::SKIP_DOTS ),
				static function ( \SplFileInfo $file ) use ( $skip ): bool {
					if ( $file->isDir() ) {
						return ! in_array( $file->getFilename(), $skip, true );
					}
					return 'php' === strtolower( $file->getExtension() );
				}
			)
		);

		foreach ( $iterator as $file ) {
			if ( $file instanceof \SplFileInfo && $file->isFile() ) {
				yield $file->getPathname();
			}
		}
	}
}
