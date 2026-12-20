<?php

namespace TapLang\Translation\Bulk;

use TapLang\Integrations\Contracts\BulkSourceProviderInterface;
use TapLang\Integrations\IntegrationRegistry;
use TapLang\Permalinks\PermalinkBaseRegistry;
use TapLang\Permalinks\PermalinkBasesSource;
use TapLang\Strings\BulkStringsSource;

defined( 'ABSPATH' ) || exit;

/**
 * Źródła masowe aktywnych integracji i rdzenia (teksty motywu). Wyłączona integracja
 * znika ze strony, a jej zadania czekające w kolejce kończą się błędem zamiast
 * trafić do niewłaściwego wykonawcy.
 */
final class BulkSourceRegistry {

	/** @return array<string,BulkSourceInterface> id => źródło */
	public static function all(): array {
		$sources = [];

		foreach ( IntegrationRegistry::instance()->active() as $integration ) {
			if ( $integration instanceof BulkSourceProviderInterface ) {
				foreach ( $integration->get_bulk_sources() as $source ) {
					$sources[] = $source;
				}
			}
		}

		$sources[] = new BulkStringsSource();

		if ( PermalinkBaseRegistry::all() ) {
			$sources[] = new PermalinkBasesSource();
		}

		/**
		 * Pozwala dołożyć własne pozycje do strony „Tłumaczenie masowe”.
		 *
		 * @param BulkSourceInterface[] $sources
		 */
		$filtered = apply_filters( 'taplang_bulk_sources', $sources );

		$result = [];
		foreach ( is_array( $filtered ) ? $filtered : $sources as $source ) {
			if ( $source instanceof BulkSourceInterface ) {
				$result[ $source->get_id() ] = $source;
			}
		}

		return $result;
	}

	public static function handler_for( string $job_type ): ?BulkJobHandlerInterface {
		foreach ( self::all() as $source ) {
			if ( $source instanceof BulkJobHandlerInterface && $source->get_job_type() === $job_type ) {
				return $source;
			}
		}

		return null;
	}
}
