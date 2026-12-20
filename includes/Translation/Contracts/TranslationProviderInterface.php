<?php

namespace TapLang\Translation\Contracts;

use TapLang\Translation\TranslationResult;

defined( 'ABSPATH' ) || exit;

interface TranslationProviderInterface {

	public function translate( string $text, string $source_lang, string $target_lang ): TranslationResult;

	/** @param array<string,string> $texts
	 *  @return array<string,TranslationResult> */
	public function translate_batch( array $texts, string $source_lang, string $target_lang ): array;

	/** @return string[] */
	public function get_supported_languages(): array;

	public function is_available(): bool;

	public function get_provider_name(): string;
}
