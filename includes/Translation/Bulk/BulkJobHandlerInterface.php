<?php

namespace TapLang\Translation\Bulk;

defined( 'ABSPATH' ) || exit;

/**
 * Wykonawca zadań kolejki własnego typu, wnoszonego przez źródło masowe.
 */
interface BulkJobHandlerInterface {

	/** Wartość kolumny `object_type` w kolejce — najwyżej 20 znaków. */
	public function get_job_type(): string;

	/**
	 * Wykonuje jedno zadanie. Błąd = wyjątek; jego komunikat trafia do kolejki.
	 *
	 * @throws \RuntimeException
	 */
	public function process( int $object_id, string $lang ): void;
}
