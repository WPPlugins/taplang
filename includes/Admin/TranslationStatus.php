<?php

namespace TapLang\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Wspólny słownik statusów tłumaczenia w adminie — te same cztery stany dla
 * wpisów klonowanych, termów i obiektów tłumaczonych w miejscu, z jedną
 * etykietą i jedną klasą CSS na stan.
 */
final class TranslationStatus {

	public const CURRENT  = 'current';
	public const OUTDATED = 'outdated';
	public const PARTIAL  = 'partial';
	public const MISSING  = 'missing';

	/** Wersja w języku domyślnym — źródło, z którego tłumaczymy. */
	public const SOURCE = 'source';

	/**
	 * Stan tłumaczenia-klonu (wpisu lub termu) — bez wywołań WordPressa.
	 *
	 * @param string $meta_status `_taplang_translation_status` — „draft” to kopia, której nikt jeszcze nie przetłumaczył.
	 */
	public static function for_clone( bool $exists, string $meta_status = '', int $changed_count = 0 ): string {
		if ( ! $exists ) {
			return self::MISSING;
		}

		if ( 'draft' === $meta_status ) {
			return self::PARTIAL;
		}

		return $changed_count > 0 ? self::OUTDATED : self::CURRENT;
	}

	public static function label( string $status ): string {
		switch ( $status ) {
			case self::CURRENT:
				return __( 'Up to date', 'taplang' );
			case self::OUTDATED:
				return __( 'Original changed', 'taplang' );
			case self::PARTIAL:
				return __( 'Partly translated', 'taplang' );
			case self::SOURCE:
				return __( 'Original', 'taplang' );
			default:
				return __( 'Not translated', 'taplang' );
		}
	}

	public static function css_class( string $status ): string {
		return 'taplang-status taplang-status--' . sanitize_html_class( $status );
	}
}
