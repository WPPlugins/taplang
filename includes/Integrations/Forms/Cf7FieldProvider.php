<?php

namespace TapLang\Integrations\Forms;

use TapLang\Core\ContentCloner;
use TapLang\Translation\Contracts\FieldProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Pola formularza Contact Form 7.
 *
 * CF7 (sprawdzone w 6.1.7) trzyma właściwości formularza w postmeta z podkreśleniem:
 * `_form` (definicja pól), `_mail`/`_mail_2` (szablony wiadomości), `_messages`
 * (komunikaty walidacji). `post_content` jest tylko kopią na potrzeby wyszukiwarki,
 * więc źródłem prawdy są meta.
 */
class Cf7FieldProvider implements FieldProviderInterface {

	public const POST_TYPE = 'wpcf7_contact_form';

	/** Pola szablonu wiadomości, które są tekstem dla człowieka. */
	private const MAIL_PARTS = [ 'subject', 'body' ];

	/** Szablony wiadomości: podstawowy i „mail 2" (autoodpowiedź). */
	private const MAIL_KEYS = [ '_mail', '_mail_2' ];

	public function get_id(): string {
		return 'cf7';
	}

	public function get_label(): string {
		return __( 'Contact Form 7', 'taplang' );
	}

	public function is_available(): bool {
		return defined( 'WPCF7_VERSION' );
	}

	public function supports( int $post_id ): bool {
		return self::POST_TYPE === get_post_type( $post_id );
	}

	public function collect( int $post_id ): array {
		$leaves = [];

		$form = get_post_meta( $post_id, '_form', true );
		if ( is_string( $form ) && '' !== $form ) {
			foreach ( Cf7FormParser::translatable_parts( $form, $this->tag_types() ) as $key => $text ) {
				$leaves[ $key ] = [ 'value' => $text ];
			}
		}

		foreach ( self::MAIL_KEYS as $meta_key ) {
			$mail = get_post_meta( $post_id, $meta_key, true );
			if ( ! is_array( $mail ) ) {
				continue;
			}

			foreach ( self::MAIL_PARTS as $part ) {
				$value = $mail[ $part ] ?? '';
				if ( is_string( $value ) && '' !== trim( $value ) ) {
					$leaves[ ltrim( $meta_key, '_' ) . '.' . $part ] = [ 'value' => $value ];
				}
			}
		}

		$messages = get_post_meta( $post_id, '_messages', true );
		if ( is_array( $messages ) ) {
			foreach ( $messages as $key => $value ) {
				if ( is_string( $value ) && '' !== trim( $value ) ) {
					$leaves[ 'messages.' . $key ] = [ 'value' => $value ];
				}
			}
		}

		return $leaves;
	}

	public function apply( int $target_post_id, int $source_post_id, array $translated, array $leaves ): void {
		$this->apply_form( $target_post_id, $source_post_id, $translated );
		$this->apply_mail( $target_post_id, $source_post_id, $translated );
		$this->apply_messages( $target_post_id, $source_post_id, $translated );
	}

	/** @param array<string,string> $translated */
	private function apply_form( int $target_post_id, int $source_post_id, array $translated ): void {
		$source_form = get_post_meta( $source_post_id, '_form', true );
		if ( ! is_string( $source_form ) || '' === $source_form ) {
			return;
		}

		$form_parts = array_filter(
			$translated,
			static fn( string $key ): bool => str_starts_with( $key, 'form.' ),
			ARRAY_FILTER_USE_KEY
		);

		if ( empty( $form_parts ) ) {
			return;
		}

		// Częściowe tłumaczenie (paczki pól) musi nadbudowywać się na tym, co już
		// zapisano na tłumaczeniu — inaczej każda paczka cofałaby poprzednie.
		$current = get_post_meta( $target_post_id, '_form', true );
		$base    = is_string( $current ) && '' !== $current ? $current : $source_form;

		$tag_types = $this->tag_types();
		$already   = Cf7FormParser::translatable_parts( $base, $tag_types );

		update_post_meta( $target_post_id, '_form', ContentCloner::slash( Cf7FormParser::rebuild( $source_form, array_merge( $already, $form_parts ), $tag_types ) ) );
	}

	/** @param array<string,string> $translated */
	private function apply_mail( int $target_post_id, int $source_post_id, array $translated ): void {
		foreach ( self::MAIL_KEYS as $meta_key ) {
			$mail = get_post_meta( $target_post_id, $meta_key, true );
			if ( ! is_array( $mail ) ) {
				$mail = get_post_meta( $source_post_id, $meta_key, true );
			}
			if ( ! is_array( $mail ) ) {
				continue;
			}

			$changed = false;

			foreach ( self::MAIL_PARTS as $part ) {
				$key = ltrim( $meta_key, '_' ) . '.' . $part;

				if ( isset( $translated[ $key ] ) && '' !== trim( $translated[ $key ] ) ) {
					$mail[ $part ] = $translated[ $key ];
					$changed       = true;
				}
			}

			if ( $changed ) {
				update_post_meta( $target_post_id, $meta_key, ContentCloner::slash( $mail ) );
			}
		}
	}

	/** @param array<string,string> $translated */
	private function apply_messages( int $target_post_id, int $source_post_id, array $translated ): void {
		$messages = get_post_meta( $target_post_id, '_messages', true );
		if ( ! is_array( $messages ) ) {
			$messages = get_post_meta( $source_post_id, '_messages', true );
		}
		if ( ! is_array( $messages ) ) {
			return;
		}

		$changed = false;

		foreach ( $translated as $key => $value ) {
			if ( ! str_starts_with( $key, 'messages.' ) || '' === trim( $value ) ) {
				continue;
			}

			$messages[ substr( $key, strlen( 'messages.' ) ) ] = $value;
			$changed                                           = true;
		}

		if ( $changed ) {
			update_post_meta( $target_post_id, '_messages', ContentCloner::slash( $messages ) );
		}
	}

	public function label_for( string $leaf_id ): string {
		if ( str_starts_with( $leaf_id, 'form.' ) ) {
			return __( 'Form: text', 'taplang' );
		}

		if ( str_starts_with( $leaf_id, 'messages.' ) ) {
			return sprintf(
				/* translators: %s: CF7 validation message key */
				__( 'Message: %s', 'taplang' ),
				str_replace( '_', ' ', substr( $leaf_id, strlen( 'messages.' ) ) )
			);
		}

		if ( str_starts_with( $leaf_id, 'mail' ) ) {
			$is_subject = str_ends_with( $leaf_id, '.subject' );
			$is_second  = str_starts_with( $leaf_id, 'mail_2.' );

			if ( $is_second ) {
				return $is_subject
					? __( 'Autoresponder: subject', 'taplang' )
					: __( 'Autoresponder: body', 'taplang' );
			}

			return $is_subject
				? __( 'Email: subject', 'taplang' )
				: __( 'Email: body', 'taplang' );
		}

		return $leaf_id;
	}

	public function get_skipped_meta_keys(): array {
		// Hash identyfikuje konkretny formularz — kopia musi dostać własny.
		return [ '_hash' ];
	}

	public function get_placeholder_patterns(): array {
		// Tagi maili CF7 (`[your-name]`, `[_site_title]`) muszą przetrwać nietknięte.
		return [ '/\[[^\]\r\n]*\]/' ];
	}

	/**
	 * Typy pól CF7 rozpoznawane jako granica znacznika w `_form` (patrz
	 * Cf7FormParser::DEFAULT_TAG_TYPES). Filtr pozwala dopisać typy z dodatków
	 * CF7 (np. reCAPTCHA), których treść walker też ma traktować jako nietykalną.
	 *
	 * @return string[]
	 */
	private function tag_types(): array {
		/** @param string[] $tag_types */
		return (array) apply_filters( 'taplang_cf7_tag_types', Cf7FormParser::DEFAULT_TAG_TYPES );
	}
}
