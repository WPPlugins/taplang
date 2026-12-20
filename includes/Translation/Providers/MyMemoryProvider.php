<?php

namespace TapLang\Translation\Providers;

use TapLang\Translation\Contracts\TranslationProviderInterface;
use TapLang\Translation\TranslationResult;
use TapLang\Translation\UsageTracker;

defined( 'ABSPATH' ) || exit;

class MyMemoryProvider implements TranslationProviderInterface {

	private const API_URL    = 'https://api.mymemory.translated.net/get';
	public const DAILY_LIMIT = 1000;
	private const RATE_SLEEP  = 300000; // 0.3s microsleep między zapytaniami w batch

	// MyMemory odrzuca zapytania z 'q' dłuższym niż ok. 500 znaków (limit liczony w
	// bajtach zapytania GET, nie w znakach UTF-8) — zostawiamy zapas na resztę URL-a.
	private const MAX_CHUNK_BYTES = 450;

	private string $email;

	public function __construct() {
		$this->email = (string) get_option( 'taplang_mymemory_email', '' );
	}

	public function translate( string $text, string $source_lang, string $target_lang ): TranslationResult {
		if ( empty( trim( $text ) ) ) {
			return TranslationResult::success( $text, $this->get_provider_name() );
		}

		$cached = $this->get_from_memory( $text, $source_lang, $target_lang );
		if ( null !== $cached ) {
			// Pamięć zapisana przed odcinaniem obwódek też ich nie zwraca.
			return TranslationResult::success( self::strip_foreign_wrapper( $text, $cached ), $this->get_provider_name() );
		}

		if ( strlen( $text ) > self::MAX_CHUNK_BYTES ) {
			$result = $this->translate_in_chunks( $text, $source_lang, $target_lang );
		} else {
			$result = $this->translate_single( $text, $source_lang, $target_lang );
		}

		if ( $result->success ) {
			$this->save_to_memory( $text, $source_lang, $target_lang, $result->translated_text );
		}

		return $result;
	}

	/**
	 * Tekst przekraczający limit API dzielimy na fragmenty wg granic zdań
	 * (fallback: granic słów) i tłumaczymy każdy osobno, po czym łączymy wynik.
	 * Cache całościowy zapisuje wywołujący translate() — tu nie cache'ujemy
	 * pojedynczych fragmentów, by uniknąć niespójności przy różnym podziale.
	 */
	private function translate_in_chunks( string $text, string $source_lang, string $target_lang ): TranslationResult {
		$chunks = self::split_into_chunks( $text, self::MAX_CHUNK_BYTES );

		$translated_parts = [];
		$confidence_sum    = 0.0;
		$confidence_count  = 0;

		foreach ( $chunks as $chunk ) {
			$result = $this->translate_single( $chunk, $source_lang, $target_lang );
			if ( ! $result->success ) {
				return $result;
			}
			$translated_parts[] = $result->translated_text;
			$confidence_sum    += $result->confidence_score;
			++$confidence_count;
			usleep( self::RATE_SLEEP );
		}

		$confidence = $confidence_count > 0 ? $confidence_sum / $confidence_count : 1.0;

		return TranslationResult::success( implode( ' ', $translated_parts ), $this->get_provider_name(), $confidence );
	}

	/** @return string[] */
	private static function split_into_chunks( string $text, int $max_bytes ): array {
		$sentences = preg_split( '/(?<=[.!?])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $sentences ) || empty( $sentences ) ) {
			$sentences = [ $text ];
		}

		$chunks  = [];
		$current = '';

		foreach ( $sentences as $sentence ) {
			// Pojedyncze "zdanie" wciąż za długie — dziel po słowach.
			if ( strlen( $sentence ) > $max_bytes ) {
				if ( '' !== $current ) {
					$chunks[] = $current;
					$current  = '';
				}
				foreach ( self::split_by_words( $sentence, $max_bytes ) as $word_chunk ) {
					$chunks[] = $word_chunk;
				}
				continue;
			}

			$candidate = '' === $current ? $sentence : $current . ' ' . $sentence;
			if ( strlen( $candidate ) > $max_bytes ) {
				$chunks[] = $current;
				$current  = $sentence;
			} else {
				$current = $candidate;
			}
		}

		if ( '' !== $current ) {
			$chunks[] = $current;
		}

		return $chunks;
	}

	/** @return string[] */
	private static function split_by_words( string $text, int $max_bytes ): array {
		$words   = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: [ $text ];
		$chunks  = [];
		$current = '';

		foreach ( $words as $word ) {
			$candidate = '' === $current ? $word : $current . ' ' . $word;
			if ( strlen( $candidate ) > $max_bytes && '' !== $current ) {
				$chunks[] = $current;
				$current  = $word;
			} else {
				$current = $candidate;
			}
		}

		if ( '' !== $current ) {
			$chunks[] = $current;
		}

		return $chunks;
	}

	private function translate_single( string $text, string $source_lang, string $target_lang ): TranslationResult {
		$response = wp_remote_get(
			$this->build_url( $text, $source_lang, $target_lang ),
			[
				'timeout'    => 15,
				'user-agent' => 'TapLang WordPress Plugin/' . TAPLANG_VERSION,
			]
		);

		if ( is_wp_error( $response ) ) {
			return TranslationResult::failure(
				sprintf(
					/* translators: %s: error message */
					__( 'Connection error: %s', 'taplang' ),
					$response->get_error_message()
				),
				$text
			);
		}

		$code = wp_remote_retrieve_response_code( $response );

		if ( 429 === $code ) {
			return TranslationResult::failure( __( 'Daily MyMemory API limit exceeded. Try again tomorrow.', 'taplang' ), $text );
		}

		if ( 200 !== $code ) {
			return TranslationResult::failure(
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'The API returned HTTP error %d.', 'taplang' ),
					$code
				),
				$text
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || ! isset( $body['responseData']['translatedText'] ) ) {
			return TranslationResult::failure( __( 'Invalid API response.', 'taplang' ), $text );
		}

		if ( isset( $body['responseStatus'] ) && 200 !== (int) $body['responseStatus'] ) {
			$message = $body['responseDetails'] ?? __( 'Unknown API error.', 'taplang' );
			return TranslationResult::failure( (string) $message, $text );
		}

		$translated  = self::strip_foreign_wrapper( $text, (string) $body['responseData']['translatedText'] );
		$confidence  = (float) ( $body['responseData']['match'] ?? 1.0 );

		$this->increment_usage_counter();

		return TranslationResult::success( $translated, $this->get_provider_name(), $confidence );
	}

	/**
	 * Pamięć tłumaczeń MyMemory zwraca czasem segment innego użytkownika razem z jego
	 * obwódką — „Zarezerwuj pobyt” → „[Book your stay]”, bo ktoś zapisał „[Zarezerwuj pobyt]”.
	 * Nawias, cudzysłów albo gwiazdki obejmujące CAŁE tłumaczenie, których nie było
	 * w tekście źródłowym, są zdejmowane.
	 */
	public static function strip_foreign_wrapper( string $source, string $translated ): string {
		$pairs = [ '[' => ']', '(' => ')', '{' => '}', '"' => '"', '„' => '”', '«' => '»', '*' => '*' ];

		$source = trim( $source );
		$text   = trim( $translated );

		foreach ( $pairs as $open => $close ) {
			if ( mb_strlen( $text ) < 3 || ! str_starts_with( $text, $open ) || ! str_ends_with( $text, $close ) ) {
				continue;
			}

			if ( str_starts_with( $source, $open ) || str_ends_with( $source, $close ) ) {
				continue;
			}

			$inner = trim( mb_substr( $text, mb_strlen( $open ), mb_strlen( $text ) - mb_strlen( $open ) - mb_strlen( $close ) ) );

			// Tylko obwódka całości — „[a] i [b]” to dwa osobne nawiasy, nie obwódka.
			if ( '' !== $inner && ! str_contains( $inner, $open ) && ! str_contains( $inner, $close ) ) {
				return $inner;
			}
		}

		return $translated;
	}

	public function translate_batch( array $texts, string $source_lang, string $target_lang ): array {
		$results = [];
		foreach ( $texts as $key => $text ) {
			$results[ $key ] = $this->translate( $text, $source_lang, $target_lang );
			usleep( self::RATE_SLEEP );
		}
		return $results;
	}

	public function get_supported_languages(): array {
		return array_keys( \TapLang\Core\Language::get_predefined() );
	}

	public function is_available(): bool {
		$transient = get_transient( 'taplang_mymemory_available' );
		if ( false !== $transient ) {
			return (bool) $transient;
		}

		$result = $this->translate( 'test', 'en', 'pl' );
		$available = $result->success;
		set_transient( 'taplang_mymemory_available', $available ? 1 : 0, HOUR_IN_SECONDS );

		return $available;
	}

	public function get_provider_name(): string {
		return 'mymemory';
	}

	private function build_url( string $text, string $source_lang, string $target_lang ): string {
		$params = [
			'q'        => $text,
			'langpair' => $source_lang . '|' . $target_lang,
		];

		if ( ! empty( $this->email ) ) {
			$params['de'] = $this->email;
		}

		return self::API_URL . '?' . http_build_query( $params );
	}

	private function get_from_memory( string $text, string $src, string $tgt ): ?string {
		global $wpdb;

		$hash      = md5( $text );
		$cache_key = 'translation_memory_' . $hash . '_' . $src . '_' . $tgt;
		$cached    = wp_cache_get( $cache_key, 'taplang' );
		if ( false !== $cached ) {
			return $cached ?: null;
		}

		$table_name = $wpdb->prefix . 'taplang_translation_memory';
		$row        = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prepare(
				'SELECT translated FROM %i WHERE source_hash = %s AND source_lang = %s AND target_lang = %s',
				$table_name,
				$hash,
				$src,
				$tgt
			)
		);

		if ( $row ) {
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					'UPDATE %i SET used_count = used_count + 1 WHERE source_hash = %s AND source_lang = %s AND target_lang = %s',
					$table_name,
					$hash,
					$src,
					$tgt
				)
			);
			wp_cache_set( $cache_key, $row->translated, 'taplang' );
			return $row->translated;
		}

		wp_cache_set( $cache_key, false, 'taplang' );

		return null;
	}

	private function save_to_memory( string $text, string $src, string $tgt, string $translated ): void {
		global $wpdb;

		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- nadpisuje/wstawia pojedynczy wpis pamięci tłumaczeń, cache czyszczony poniżej
			$wpdb->prefix . 'taplang_translation_memory',
			[
				'source_hash' => md5( $text ),
				'source_lang' => $src,
				'target_lang' => $tgt,
				'translated'  => $translated,
				'provider'    => $this->get_provider_name(),
			],
			[ '%s', '%s', '%s', '%s', '%s' ]
		);

		wp_cache_set( 'translation_memory_' . md5( $text ) . '_' . $src . '_' . $tgt, $translated, 'taplang' );
	}

	private function increment_usage_counter(): void {
		$current = UsageTracker::increment();

		$threshold = (int) ( self::DAILY_LIMIT * 0.8 );
		if ( $current >= $threshold ) {
			add_action( 'admin_notices', static function () use ( $current ) {
				$message = sprintf(
					/* translators: %d: number of API calls used today */
					__( 'TapLang: You have already used %d of your 1000 daily MyMemory translations (80%% of the limit).', 'taplang' ),
					$current
				);
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
			} );
		}
	}
}
