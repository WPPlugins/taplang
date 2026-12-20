<?php

namespace TapLang\Permalinks;

use TapLang\Core\LanguageManager;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

/**
 * Maszynowe tłumaczenie bazy: każdy segment osobno, myślniki jako spacje
 * (`kategoria-produktu` → „kategoria produktu” → „product category” → `product-category`).
 */
final class PermalinkBaseTranslator {

	public function __construct(
		private readonly ?TranslationService $service = null,
		private readonly ?LanguageManager $languages = null,
	) {}

	/** @throws \RuntimeException gdy tłumaczenie jest wyłączone albo się nie udało */
	public function translate( string $prefix, string $lang ): string {
		$service = $this->service ?? new TranslationService();
		if ( 'manual' === $service->get_provider()->get_provider_name() ) {
			throw new \RuntimeException( esc_html__( 'Automatic translation is turned off. Choose a translation provider in TapLang settings.', 'taplang' ) );
		}

		$from     = $this->default_language();
		$segments = [];
		foreach ( explode( '/', $prefix ) as $segment ) {
			$text   = str_replace( [ '-', '_' ], ' ', rawurldecode( $segment ) );
			$result = $service->translate( $text, $from, $lang );
			if ( ! $result->success || '' === trim( $result->translated_text ) ) {
				throw new \RuntimeException( esc_html( $result->error_message ?: __( 'Translation failed.', 'taplang' ) ) );
			}
			$segments[] = $result->translated_text;
		}

		$value = BaseRewriter::sanitize( implode( '/', $segments ) );
		if ( '' === $value ) {
			throw new \RuntimeException( esc_html__( 'Translation failed.', 'taplang' ) );
		}

		return $value;
	}

	private function default_language(): string {
		$default = ( $this->languages ?? new LanguageManager() )->get_default_language();

		return $default ? $default->code : (string) get_option( 'taplang_default_language', '' );
	}
}
