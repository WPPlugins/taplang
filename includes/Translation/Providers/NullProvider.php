<?php

namespace TapLang\Translation\Providers;

use TapLang\Translation\Contracts\TranslationProviderInterface;
use TapLang\Translation\TranslationResult;

defined( 'ABSPATH' ) || exit;

class NullProvider implements TranslationProviderInterface {

	public function translate( string $text, string $source_lang, string $target_lang ): TranslationResult {
		return TranslationResult::success( $text, $this->get_provider_name() );
	}

	public function translate_batch( array $texts, string $source_lang, string $target_lang ): array {
		$results = [];
		foreach ( $texts as $key => $text ) {
			$results[ $key ] = $this->translate( $text, $source_lang, $target_lang );
		}
		return $results;
	}

	public function get_supported_languages(): array {
		return [];
	}

	public function is_available(): bool {
		return true;
	}

	public function get_provider_name(): string {
		return 'manual';
	}
}
