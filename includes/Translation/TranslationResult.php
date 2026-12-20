<?php

namespace TapLang\Translation;

defined( 'ABSPATH' ) || exit;

class TranslationResult {

	public function __construct(
		public readonly string $translated_text,
		public readonly bool   $success,
		public readonly string $error_message    = '',
		public readonly float  $confidence_score = 0.0,
		public readonly string $provider_used    = '',
	) {}

	public static function success( string $text, string $provider = '', float $confidence = 1.0 ): self {
		return new self(
			translated_text:  $text,
			success:          true,
			confidence_score: $confidence,
			provider_used:    $provider,
		);
	}

	public static function failure( string $error, string $original_text = '' ): self {
		return new self(
			translated_text: $original_text,
			success:         false,
			error_message:   $error,
		);
	}
}
