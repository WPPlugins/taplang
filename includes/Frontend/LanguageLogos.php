<?php

namespace TapLang\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Logo witryny per język. Motywy pobierają je przez `the_custom_logo()`, które
 * czyta theme mod `custom_logo` — podmieniamy więc tę jedną wartość na froncie.
 */
class LanguageLogos {

	private const OPTION = 'taplang_language_logos';

	/** @return array<string,int> kod języka => ID załącznika */
	public static function get_all(): array {
		$stored = get_option( self::OPTION, [] );

		if ( ! is_array( $stored ) ) {
			return [];
		}

		$logos = [];
		foreach ( $stored as $code => $attachment_id ) {
			$attachment_id = (int) $attachment_id;
			if ( $attachment_id > 0 ) {
				$logos[ sanitize_key( (string) $code ) ] = $attachment_id;
			}
		}

		return $logos;
	}

	/** @param array<string,int|string> $logos */
	public static function save( array $logos ): void {
		$clean = [];

		foreach ( $logos as $code => $attachment_id ) {
			$code          = sanitize_key( (string) $code );
			$attachment_id = (int) $attachment_id;

			if ( '' === $code || $attachment_id <= 0 ) {
				continue;
			}

			// Bez tego dałoby się zapisać ID posta, który nie jest obrazkiem — motyw
			// wyrenderowałby wtedy pusty <img>.
			if ( 'attachment' !== get_post_type( $attachment_id ) ) {
				continue;
			}

			$clean[ $code ] = $attachment_id;
		}

		update_option( self::OPTION, $clean );
	}

	public static function get_for_language( string $code ): int {
		return self::get_all()[ $code ] ?? 0;
	}
}
