<?php

namespace TapLang\Integrations\Seo;

use TapLang\Integrations\Contracts\BulkSourceProviderInterface;
use TapLang\Integrations\Contracts\IntegrationInterface;
use TapLang\Translation\Bulk\MissingMetaFieldsSource;
use TapLang\Translation\Contracts\FieldProviderInterface;
use TapLang\Translation\Providers\Fields\MetaFieldProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Wspólna część integracji z wtyczkami SEO: tłumaczenie meta tytułu/opisu/OG
 * zapisanych w postmeta oraz pomijanie przy klonowaniu meta czysto analitycznych.
 *
 * Podklasa dostarcza tylko mapę kluczy i test dostępności wtyczki; hooki
 * specyficzne (sitemapa, canonical) dokłada we własnym register().
 */
abstract class AbstractSeoIntegration implements IntegrationInterface, BulkSourceProviderInterface {

	/**
	 * Zmienne w szablonach tytułów: `%%title%%` (Yoast) i `%title%`,
	 * `%customfield(nazwa)%` (Rank Math). Bez maskowania MyMemory tłumaczy je
	 * jak zwykły tekst i szablon przestaje działać.
	 */
	protected const VARIABLE_PATTERNS = [
		'/%%?[a-zA-Z0-9_\-]+(?:\([^)]*\))?%%?/',
	];

	/** @return array<string,string> klucz postmeta => etykieta pola */
	abstract protected function get_meta_map(): array;

	/** @return string[] klucze postmeta pomijane przy klonowaniu */
	abstract protected function get_skipped_meta_keys(): array;

	public function get_field_providers(): array {
		return [ $this->build_field_provider() ];
	}

	/**
	 * Strona „Tłumaczenie masowe”: puste meta SEO istniejących tłumaczeń. Nowe tłumaczenia
	 * dostają je przy klonowaniu, więc ta pozycja dotyczy tylko tych, które już są.
	 */
	public function get_bulk_sources(): array {
		return [
			new MissingMetaFieldsSource(
				$this->build_field_provider(),
				'seo_' . $this->get_id(),
				$this->get_label(),
				__( 'Empty SEO titles and descriptions in existing translations', 'taplang' )
			),
		];
	}

	protected function build_field_provider(): FieldProviderInterface {
		return new MetaFieldProvider(
			$this->get_id(),
			$this->get_label(),
			$this->get_meta_map(),
			$this->get_skipped_meta_keys(),
			static::VARIABLE_PATTERNS,
			fn(): bool => $this->is_available(),
		);
	}
}
