<?php

namespace TapLang\Integrations\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Teksty formularza WPForms w jego danych (`post_content` jako JSON, sprawdzone
 * w WPForms Lite 2.0): ustawienia (tytuł, przyciski, potwierdzenia, powiadomienia
 * e-mail) i pola (etykiety, opisy, placeholdery, opcje wyboru).
 *
 * Klasa jest czysta (bez WP) — testowalna jednostkowo.
 */
final class WpformsFormTexts {

	/** Ustawienia formularza z tekstem dla odwiedzającego. */
	private const SETTINGS_KEYS = [ 'form_title', 'form_desc', 'submit_text', 'submit_text_processing' ];

	/** Teksty jednego potwierdzenia / powiadomienia. */
	private const CONFIRMATION_KEYS = [ 'message' ];
	private const NOTIFICATION_KEYS = [ 'subject', 'message', 'sender_name' ];

	/** Teksty pola; dochodzą do nich wszystkie klucze `*_placeholder` (imię, adres, data…). */
	private const FIELD_KEYS = [ 'label', 'description', 'placeholder', 'code', 'content', 'title', 'next', 'prev', 'value_display' ];

	/**
	 * Znaczniki WPForms (`{admin_email}`, `{field_id="2"}`) — tekst złożony tylko
	 * z nich nie ma czego tłumaczyć.
	 */
	public const SMART_TAG_PATTERN = '/\{[a-z0-9_]+(?:="[^"]*")?\}/i';

	/**
	 * @param array<string,mixed> $form_data
	 * @return array<string,string> ścieżka (np. `fields.3.label`) => tekst
	 */
	public static function collect( array $form_data ): array {
		$texts = [];
		self::walk( $form_data, static function ( string $path, string $text ) use ( &$texts ): string {
			$texts[ $path ] = $text;
			return $text;
		} );

		return $texts;
	}

	/**
	 * @param array<string,mixed>           $form_data
	 * @param callable(string,string):string $translate (ścieżka, tekst) => tekst do wstawienia
	 * @return array<string,mixed>
	 */
	public static function apply( array $form_data, callable $translate ): array {
		return self::walk( $form_data, $translate );
	}

	public static function is_text( string $text ): bool {
		$plain = trim( (string) preg_replace( self::SMART_TAG_PATTERN, '', strip_tags( $text ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- czysta klasa bez WP, wynik służy tylko do szukania liter

		return '' !== $plain && (bool) preg_match( '/\p{L}/u', $plain );
	}

	/**
	 * @param array<string,mixed>           $data
	 * @param callable(string,string):string $visit
	 * @return array<string,mixed>
	 */
	private static function walk( array $data, callable $visit ): array {
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$settings = $data['settings'];

			$settings = self::visit_keys( $settings, self::SETTINGS_KEYS, 'settings', $visit );

			foreach ( [ 'confirmations' => self::CONFIRMATION_KEYS, 'notifications' => self::NOTIFICATION_KEYS ] as $group => $keys ) {
				if ( ! isset( $settings[ $group ] ) || ! is_array( $settings[ $group ] ) ) {
					continue;
				}

				foreach ( $settings[ $group ] as $id => $item ) {
					if ( is_array( $item ) ) {
						$settings[ $group ][ $id ] = self::visit_keys( $item, $keys, "settings.{$group}.{$id}", $visit );
					}
				}
			}

			$data['settings'] = $settings;
		}

		if ( isset( $data['fields'] ) && is_array( $data['fields'] ) ) {
			foreach ( $data['fields'] as $id => $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}

				$keys = self::FIELD_KEYS;
				foreach ( array_keys( $field ) as $key ) {
					if ( is_string( $key ) && str_ends_with( $key, '_placeholder' ) ) {
						$keys[] = $key;
					}
				}

				$field = self::visit_keys( $field, $keys, "fields.{$id}", $visit );

				if ( isset( $field['choices'] ) && is_array( $field['choices'] ) ) {
					foreach ( $field['choices'] as $choice_id => $choice ) {
						if ( is_array( $choice ) ) {
							$field['choices'][ $choice_id ] = self::visit_keys( $choice, [ 'label' ], "fields.{$id}.choices.{$choice_id}", $visit );
						}
					}
				}

				$data['fields'][ $id ] = $field;
			}
		}

		return $data;
	}

	/**
	 * @param array<string,mixed>           $item
	 * @param string[]                      $keys
	 * @param callable(string,string):string $visit
	 * @return array<string,mixed>
	 */
	private static function visit_keys( array $item, array $keys, string $prefix, callable $visit ): array {
		foreach ( $keys as $key ) {
			if ( isset( $item[ $key ] ) && is_string( $item[ $key ] ) && self::is_text( $item[ $key ] ) ) {
				$item[ $key ] = $visit( "{$prefix}.{$key}", $item[ $key ] );
			}
		}

		return $item;
	}
}
