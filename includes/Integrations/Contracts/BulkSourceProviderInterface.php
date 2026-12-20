<?php

namespace TapLang\Integrations\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Integracja, która wnosi pozycje na stronę „Tłumaczenie masowe”. Opcjonalny dodatek
 * do IntegrationInterface — brane są pod uwagę tylko integracje aktywne.
 */
interface BulkSourceProviderInterface {

	/** @return \TapLang\Translation\Bulk\BulkSourceInterface[] */
	public function get_bulk_sources(): array;
}
