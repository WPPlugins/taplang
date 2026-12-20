<?php

namespace TapLang\Strings;

use TapLang\Database\StringsTable;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

/**
 * Tłumaczy stringi z rejestru przez `TranslationService` (ten sam provider co treść),
 * pilnując placeholderów. Wspólny kod dla panelu admina i WP-CLI.
 */
class StringAutoTranslator {

	private TranslationService $translation_service;

	public function __construct( ?TranslationService $translation_service = null ) {
		$this->translation_service = $translation_service ?? new TranslationService();
	}

	/**
	 * @return array{ok:bool,translated?:string,message?:string}
	 */
	public function translate_hash( string $hash, string $target_lang, bool $persist = true ): array {
		$string = StringsTable::get_string( $hash );

		if ( null === $string ) {
			return [
				'ok'      => false,
				'message' => __( 'This string was not found in the registry.', 'taplang' ),
			];
		}

		$source_lang = (string) get_option( 'taplang_default_language', '' );
		if ( '' === $source_lang || $source_lang === $target_lang ) {
			return [
				'ok'      => false,
				'message' => __( 'Choose a language other than the default.', 'taplang' ),
			];
		}

		$source_text = (string) $string['source_text'];
		$guard       = new PlaceholderGuard();
		$masked      = $guard->mask( $source_text );

		$result = $this->translation_service->translate( $masked, $source_lang, $target_lang );

		if ( ! $result->success ) {
			return [
				'ok'      => false,
				'message' => $result->error_message ?: __( 'Translation failed.', 'taplang' ),
			];
		}

		$translated = $guard->unmask( $result->translated_text );

		if ( ! PlaceholderGuard::is_valid( $source_text, $translated ) ) {
			return [
				'ok'      => false,
				'message' => __( 'The translation lost or corrupted one of the placeholders — fix it manually.', 'taplang' ),
			];
		}

		if ( $persist ) {
			StringsTable::upsert_translation( $hash, $target_lang, $translated, 'auto' );
		}

		return [
			'ok'         => true,
			'translated' => $translated,
		];
	}
}
