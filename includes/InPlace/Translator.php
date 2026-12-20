<?php

namespace TapLang\InPlace;

use TapLang\Translation\FieldTranslator;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

/**
 * Tłumaczenie maszynowe pól obiektu w miejscu — ta sama ścieżka co przy klonowaniu:
 * krótkie teksty paczką przez TranslationService, HTML przez FieldTranslator
 * (bloki Gutenberga po kolei, klasyczny HTML w całości).
 */
final class Translator {

	public function __construct( private readonly TranslationService $service ) {}

	/**
	 * @param array<string,array{value:string,mt:string}> $items klucz => tekst źródłowy i rodzaj ('text'|'html')
	 * @return array{values:array<string,string>,errors:array<string,string>}
	 */
	public function translate( array $items, string $source_lang, string $target_lang ): array {
		$values = [];
		$errors = [];
		$texts  = [];

		foreach ( $items as $key => $item ) {
			$value = (string) $item['value'];
			if ( '' === trim( $value ) ) {
				continue;
			}

			if ( 'html' === $item['mt'] ) {
				$this->service->take_last_error();
				$translated = FieldTranslator::translate_gutenberg_content( $value, $source_lang, $target_lang, $this->service );
				$error      = $this->service->take_last_error();

				// Tekst identyczny ze źródłem to też porażka, nie „tłumaczenie” do zapisania.
				if ( null !== $error ) {
					$errors[ $key ] = $error;
				} elseif ( trim( $translated ) === trim( $value ) ) {
					$errors[ $key ] = __( 'The text came back untranslated.', 'taplang' );
				} else {
					$values[ $key ] = $translated;
				}
			} else {
				$texts[ $key ] = $value;
			}
		}

		if ( ! empty( $texts ) ) {
			foreach ( $this->service->translate_fields( $texts, $source_lang, $target_lang ) as $key => $result ) {
				if ( $result->success ) {
					$values[ $key ] = $result->translated_text;
				} else {
					$errors[ $key ] = $result->error_message;
				}
			}
		}

		return [
			'values' => $values,
			'errors' => $errors,
		];
	}
}
