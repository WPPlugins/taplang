<?php

namespace TapLang\Strings;

use TapLang\Core\TranslationQueue;
use TapLang\Database\StringsTable;
use TapLang\Translation\Bulk\BulkJobHandlerInterface;
use TapLang\Translation\Bulk\BulkSourceInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Teksty motywu i wtyczek (String Translation) na stronie „Tłumaczenie masowe”.
 *
 * Do kolejki trafiają wyłącznie stringi bez tłumaczenia w danym języku — istniejących
 * (także ręcznych) nie tłumaczymy od nowa, niezależnie od opcji „tylko brakujące”.
 */
final class BulkStringsSource implements BulkSourceInterface, BulkJobHandlerInterface {

	public const JOB_TYPE = 'string';

	public function __construct( private readonly ?StringAutoTranslator $translator = null ) {}

	public function get_id(): string {
		return 'strings';
	}

	public function get_group(): string {
		return __( 'Theme and plugin texts', 'taplang' );
	}

	public function get_label(): string {
		return __( 'Untranslated strings (String Translations screen)', 'taplang' );
	}

	public function get_job_type(): string {
		return self::JOB_TYPE;
	}

	public function enqueue( TranslationQueue $queue, array $langs, string $batch_id, bool $only_missing ): int {
		// Teksty z ustawień (opcje wskazane ręcznie i przez integracje) mogły się zmienić
		// od ostatniego „Wczytaj wartości opcji” — rejestr musi je znać przed kolejką.
		OptionStrings::collect_all();

		$queued = 0;

		foreach ( $langs as $lang ) {
			foreach ( StringsTable::untranslated_ids( (string) $lang ) as $id ) {
				if ( $queue->enqueue_job( self::JOB_TYPE, $id, (string) $lang, $batch_id ) ) {
					++$queued;
				}
			}
		}

		return $queued;
	}

	public function process( int $object_id, string $lang ): void {
		$hash = StringsTable::hash_for_id( $object_id );
		if ( null === $hash ) {
			throw new \RuntimeException( esc_html__( 'This string was not found in the registry.', 'taplang' ) );
		}

		// Przetłumaczony ręcznie, zanim kolejka do niego doszła — nie nadpisujemy.
		if ( '' !== ( StringsTable::map_for_language( $lang )[ $hash ] ?? '' ) ) {
			return;
		}

		$result = ( $this->translator ?? new StringAutoTranslator() )->translate_hash( $hash, $lang );
		if ( empty( $result['ok'] ) ) {
			throw new \RuntimeException( esc_html( (string) ( $result['message'] ?? __( 'Translation failed.', 'taplang' ) ) ) );
		}
	}
}
