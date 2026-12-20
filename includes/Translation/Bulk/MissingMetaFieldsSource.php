<?php

namespace TapLang\Translation\Bulk;

use TapLang\Core\PostRelationManager;
use TapLang\Core\TranslationQueue;
use TapLang\Helpers\LanguageHelper;
use TapLang\Translation\Contracts\FieldProviderInterface;
use TapLang\Translation\PostTranslator;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

/**
 * Uzupełnia pola jednego providera (np. meta SEO) w ISTNIEJĄCYCH tłumaczeniach.
 *
 * Brakujące pole = oryginał ma tekst, a tłumaczenie nie ma nic (provider pomija puste
 * wartości w collect()). Pola wpisane na tłumaczeniu — także ręcznie — zostają, a reszta
 * strony nie jest tłumaczona od nowa. Tłumaczenia, których jeszcze nie ma, tworzy pozycja
 * „Typy treści” (klon tłumaczy pola wszystkich providerów).
 *
 * Nadaje się dla providerów, których liście mają te same identyfikatory w oryginale
 * i w tłumaczeniu (MetaFieldProvider: klucz meta = liść).
 */
final class MissingMetaFieldsSource implements BulkSourceInterface, BulkJobHandlerInterface {

	private const CHUNK = 200;

	public function __construct(
		private readonly FieldProviderInterface $provider,
		private readonly string $job_type,
		private readonly string $group,
		private readonly string $label,
		private readonly ?PostRelationManager $relations = null,
		private readonly ?TranslationService $service = null,
		private readonly ?PostTranslator $translator = null,
	) {}

	public function get_id(): string {
		return $this->job_type;
	}

	public function get_group(): string {
		return $this->group;
	}

	public function get_label(): string {
		return $this->label;
	}

	public function get_job_type(): string {
		return $this->job_type;
	}

	public function enqueue( TranslationQueue $queue, array $langs, string $batch_id, bool $only_missing ): int {
		$post_types = array_keys( LanguageHelper::get_enabled_post_types() );
		if ( empty( $post_types ) || empty( $langs ) ) {
			return 0;
		}

		$all_ids = get_posts(
			[
				'post_type'              => $post_types,
				'post_status'            => 'any',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					[
						'key'     => '_taplang_language_code',
						'value'   => array_values( array_map( 'strval', $langs ) ),
						'compare' => 'IN',
					],
				],
			]
		);

		$queued = 0;
		foreach ( array_chunk( array_map( 'intval', (array) $all_ids ), self::CHUNK ) as $ids ) {
			$pairs = [];
			foreach ( $ids as $translation_id ) {
				$source_id = $this->source_of( $translation_id );
				if ( $source_id ) {
					$pairs[ $translation_id ] = $source_id;
				}
			}

			// Meta oryginałów i tłumaczeń jednym zapytaniem na paczkę.
			_prime_post_caches( array_merge( array_keys( $pairs ), array_values( $pairs ) ), false, true );

			foreach ( $pairs as $translation_id => $source_id ) {
				$lang = (string) get_post_meta( $translation_id, '_taplang_language_code', true );
				if ( ! empty( $this->missing_fields( $source_id, $translation_id ) )
					&& $queue->enqueue_job( $this->job_type, $translation_id, $lang, $batch_id ) ) {
					++$queued;
				}
			}
		}

		return $queued;
	}

	public function process( int $object_id, string $lang ): void {
		$source_id = $this->source_of( $object_id );
		if ( ! $source_id ) {
			throw new \RuntimeException( esc_html__( 'The source post does not exist.', 'taplang' ) );
		}

		$only_fields = $this->missing_fields( $source_id, $object_id );
		if ( empty( $only_fields ) ) {
			return;
		}

		$service = $this->service ?? new TranslationService();
		if ( 'manual' === $service->get_provider()->get_provider_name() ) {
			throw new \RuntimeException( esc_html__( 'Automatic translation is turned off. Choose a translation provider in TapLang settings.', 'taplang' ) );
		}

		$source_lang = $this->relations()->get_post_language( $source_id ) ?: (string) get_option( 'taplang_default_language', '' );
		$translator  = $this->translator ?? new PostTranslator( $service );
		$translator->translate_into( $source_id, $object_id, $source_lang, $lang, [ $this->provider->get_id() ], $only_fields );

		$errors = array_unique( array_filter( array_column( $translator->get_last_errors(), 'message' ) ) );
		if ( ! empty( $errors ) ) {
			throw new \RuntimeException( esc_html( implode( '; ', $errors ) ) );
		}
	}

	/**
	 * Pola oryginału z tekstem, których tłumaczenie nie ma.
	 *
	 * @return string[] identyfikatory `{provider}:{liść}` dla PostTranslator::translate_into()
	 */
	private function missing_fields( int $source_id, int $translation_id ): array {
		if ( ! $this->provider->supports( $source_id ) ) {
			return [];
		}

		$missing = array_diff_key( $this->provider->collect( $source_id ), $this->provider->collect( $translation_id ) );
		$prefix  = $this->provider->get_id() . ':';

		return array_map( static fn( $leaf_id ): string => $prefix . $leaf_id, array_keys( $missing ) );
	}

	private function source_of( int $translation_id ): ?int {
		$source_id = $this->relations()->get_original_post( $translation_id );

		return $source_id && $source_id !== $translation_id && get_post( $source_id ) ? $source_id : null;
	}

	private function relations(): PostRelationManager {
		return $this->relations ?? new PostRelationManager();
	}
}
