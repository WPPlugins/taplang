<?php

namespace TapLang\Permalinks;

use TapLang\Core\Language;
use TapLang\Core\LanguageManager;
use TapLang\Core\TranslationQueue;
use TapLang\Translation\Bulk\BulkJobHandlerInterface;
use TapLang\Translation\Bulk\BulkSourceInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Bazy adresów (Ustawienia → Bezpośrednie odnośniki) na stronie „Tłumaczenie masowe”.
 *
 * Tłumaczy tylko bazy bez tłumaczenia w danym języku; wpisanych ręcznie nie nadpisuje,
 * a wynik kolidujący z inną bazą odrzuca (zadanie kończy się błędem).
 */
final class PermalinkBasesSource implements BulkSourceInterface, BulkJobHandlerInterface {

	public const JOB_TYPE = 'permalink_base';

	public function __construct(
		private readonly ?PermalinkBaseTranslator $translator = null,
		private readonly ?LanguageManager $languages = null,
	) {}

	public function get_id(): string {
		return 'permalink_bases';
	}

	public function get_group(): string {
		return __( 'Addresses', 'taplang' );
	}

	public function get_label(): string {
		return __( 'URL bases (Settings → Permalinks)', 'taplang' );
	}

	public function get_job_type(): string {
		return self::JOB_TYPE;
	}

	/** Identyfikator zadania w kolejce — kolejka przyjmuje tylko liczby. */
	public static function object_id( string $prefix ): int {
		return ( crc32( $prefix ) & 0x7fffffff ) ?: 1;
	}

	public function enqueue( TranslationQueue $queue, array $langs, string $batch_id, bool $only_missing ): int {
		$queued = 0;
		foreach ( PermalinkBaseRegistry::prefixes() as $prefix ) {
			foreach ( $langs as $lang ) {
				if ( '' === PermalinkBaseStore::get( $prefix, (string) $lang )
					&& $queue->enqueue_job( self::JOB_TYPE, self::object_id( $prefix ), (string) $lang, $batch_id ) ) {
					++$queued;
				}
			}
		}

		return $queued;
	}

	public function process( int $object_id, string $lang ): void {
		$prefix = $this->prefix_for( $object_id );
		if ( null === $prefix ) {
			throw new \RuntimeException( esc_html__( 'This URL base no longer exists.', 'taplang' ) );
		}

		if ( '' !== PermalinkBaseStore::get( $prefix, $lang ) ) {
			return;
		}

		$value = ( $this->translator ?? new PermalinkBaseTranslator( null, $this->languages ) )->translate( $prefix, $lang );

		$translations                    = PermalinkBaseStore::all();
		$translations[ $prefix ][ $lang ] = $value;
		foreach ( BaseRewriter::validate( $translations, PermalinkBaseRegistry::prefixes(), $this->reserved() ) as $error ) {
			if ( $error['source'] === $prefix && $error['lang'] === $lang ) {
				throw new \RuntimeException( esc_html( sprintf(
					/* translators: 1: translated URL base, 2: URL base or language prefix it collides with */
					__( 'The translation "%1$s" collides with "%2$s" — enter this base by hand in Settings → Permalinks.', 'taplang' ),
					rawurldecode( $value ),
					rawurldecode( $error['other'] )
				) ) );
			}
		}

		PermalinkBaseStore::add( $prefix, $lang, $value );
	}

	private function prefix_for( int $object_id ): ?string {
		foreach ( PermalinkBaseRegistry::prefixes() as $prefix ) {
			if ( self::object_id( $prefix ) === $object_id ) {
				return $prefix;
			}
		}

		return null;
	}

	/** @return string[] */
	private function reserved(): array {
		return array_values( array_filter( array_map(
			static fn( Language $language ) => $language->url_slug,
			( $this->languages ?? new LanguageManager() )->get_languages()
		) ) );
	}
}
