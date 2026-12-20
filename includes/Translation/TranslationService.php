<?php

namespace TapLang\Translation;

use TapLang\Translation\Contracts\TranslationProviderInterface;
use TapLang\Translation\Providers\MyMemoryProvider;
use TapLang\Translation\Providers\NullProvider;

defined( 'ABSPATH' ) || exit;

class TranslationService {

	private TranslationProviderInterface $provider;

	private ?string $last_error = null;

	public function __construct( ?TranslationProviderInterface $provider = null ) {
		$this->provider = $provider ?? $this->create_default_provider();
	}

	private function create_default_provider(): TranslationProviderInterface {
		$slug = (string) get_option( 'taplang_provider', 'mymemory' );

		return match ( $slug ) {
			'mymemory' => new MyMemoryProvider(),
			default    => new NullProvider(),
		};
	}

	public function translate( string $text, string $source_lang, string $target_lang ): TranslationResult {
		$text = apply_filters( 'taplang_before_translate', $text, $source_lang, $target_lang );
		$result = self::has_words( $text )
			? $this->provider->translate( $text, $source_lang, $target_lang )
			: TranslationResult::success( $text, $this->provider->get_provider_name() );
		$result = apply_filters( 'taplang_translation_result', $result, $text, $source_lang, $target_lang );

		if ( ! $result->success ) {
			$this->last_error = $result->error_message;
		}

		return $result;
	}

	/**
	 * Komunikat ostatniego nieudanego translate() od poprzedniego odczytu; null = wszystko się udało.
	 * Dla tekstów składanych z wielu wywołań (treść z bloków), gdzie kawałek bez tłumaczenia
	 * zostaje w języku oryginału i po samym wyniku nie widać, że coś poszło źle.
	 */
	public function take_last_error(): ?string {
		$error            = $this->last_error;
		$this->last_error = null;

		return $error;
	}

	/**
	 * @param array<string,string> $fields  ['field_key' => 'text to translate']
	 * @return array<string,TranslationResult>
	 */
	public function translate_fields( array $fields, string $source_lang, string $target_lang ): array {
		$with_words = array_filter( $fields, [ self::class, 'has_words' ] );
		$translated = empty( $with_words ) ? [] : $this->provider->translate_batch( $with_words, $source_lang, $target_lang );

		$results = [];
		foreach ( $fields as $key => $text ) {
			if ( isset( $translated[ $key ] ) ) {
				$results[ $key ] = $translated[ $key ];
			} elseif ( ! isset( $with_words[ $key ] ) ) {
				$results[ $key ] = TranslationResult::success( $text, $this->provider->get_provider_name() );
			}
		}

		return apply_filters( 'taplang_translated_fields', $results, $source_lang, $target_lang );
	}

	/**
	 * Liczby, ceny i same znaki zostają bez zmian. Pamięć tłumaczeń MyMemory ma dla nich
	 * przypadkowe wpisy innych osób: „-100%” wracało jako „100% Case”, a „-90%” jako „90%”.
	 */
	private static function has_words( string $text ): bool {
		// 0 = na pewno bez liter; false (zepsute UTF-8) niech oceni provider.
		return 0 !== preg_match( '/\p{L}/u', (string) preg_replace( '/<[^>]*>|&#?\w+;/', '', $text ) );
	}

	public function switch_provider( TranslationProviderInterface $provider ): void {
		$this->provider = $provider;
	}

	public function get_provider(): TranslationProviderInterface {
		return $this->provider;
	}
}
