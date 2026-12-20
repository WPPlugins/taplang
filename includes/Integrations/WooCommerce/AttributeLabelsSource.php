<?php

namespace TapLang\Integrations\WooCommerce;

use TapLang\Core\LanguageManager;
use TapLang\Core\TranslationQueue;
use TapLang\Database\StringsTable;
use TapLang\Translation\Bulk\BulkJobHandlerInterface;
use TapLang\Translation\Bulk\BulkSourceInterface;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

/**
 * Nazwy atrybutów globalnych („Kolor”, „Rozmiar”) na stronie „Tłumaczenie masowe”.
 *
 * Tłumaczy tylko nazwy, których w danym języku brak — wpisanych na ekranie
 * Produkty → Atrybuty (ani starszych z panelu „Teksty”) nie nadpisuje.
 */
final class AttributeLabelsSource implements BulkSourceInterface, BulkJobHandlerInterface {

	public const JOB_TYPE = 'wc_attr_label';

	public function __construct(
		private readonly ?TranslationService $service = null,
		private readonly ?LanguageManager $languages = null,
	) {}

	public function get_id(): string {
		return 'woocommerce_attribute_labels';
	}

	public function get_group(): string {
		return 'WooCommerce';
	}

	public function get_label(): string {
		return __( 'Attribute names', 'taplang' );
	}

	public function get_job_type(): string {
		return self::JOB_TYPE;
	}

	public function enqueue( TranslationQueue $queue, array $langs, string $batch_id, bool $only_missing ): int {
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return 0;
		}

		$queued = 0;
		foreach ( (array) wc_get_attribute_taxonomies() as $attribute ) {
			$id    = (int) ( $attribute->attribute_id ?? 0 );
			$slug  = (string) ( $attribute->attribute_name ?? '' );
			$label = (string) ( $attribute->attribute_label ?? '' );

			foreach ( $langs as $lang ) {
				if ( $this->is_missing( $slug, $label, (string) $lang )
					&& $queue->enqueue_job( self::JOB_TYPE, $id, (string) $lang, $batch_id ) ) {
					++$queued;
				}
			}
		}

		return $queued;
	}

	public function process( int $object_id, string $lang ): void {
		$attribute = function_exists( 'wc_get_attribute' ) ? wc_get_attribute( $object_id ) : null;
		if ( ! $attribute ) {
			throw new \RuntimeException( esc_html__( 'This attribute no longer exists.', 'taplang' ) );
		}

		$slug  = (string) preg_replace( '/^pa_/', '', (string) $attribute->slug );
		$label = (string) $attribute->name;
		if ( ! $this->is_missing( $slug, $label, $lang ) ) {
			return;
		}

		$service = $this->service ?? new TranslationService();
		if ( 'manual' === $service->get_provider()->get_provider_name() ) {
			throw new \RuntimeException( esc_html__( 'Automatic translation is turned off. Choose a translation provider in TapLang settings.', 'taplang' ) );
		}

		$result = $service->translate( $label, $this->default_language(), $lang );
		if ( ! $result->success || '' === trim( $result->translated_text ) ) {
			throw new \RuntimeException( esc_html( $result->error_message ?: __( 'Translation failed.', 'taplang' ) ) );
		}

		AttributeLabels::add_label( $slug, $lang, $result->translated_text );
	}

	private function is_missing( string $slug, string $label, string $lang ): bool {
		if ( '' === $slug || '' === trim( $label ) ) {
			return false;
		}

		if ( '' !== (string) ( AttributeLabels::all()[ $slug ][ $lang ] ?? '' ) ) {
			return false;
		}

		return '' === ( StringsTable::map_for_language( $lang )[ StringsTable::hash( $label, AttributeLabels::CONTEXT ) ] ?? '' );
	}

	private function default_language(): string {
		$default = ( $this->languages ?? new LanguageManager() )->get_default_language();

		return $default ? $default->code : (string) get_option( 'taplang_default_language', '' );
	}
}
