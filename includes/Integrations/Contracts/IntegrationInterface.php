<?php

namespace TapLang\Integrations\Contracts;

use TapLang\Core\Loader;

defined( 'ABSPATH' ) || exit;

/**
 * Integracja z konkretną wtyczką lub podsystemem WordPressa.
 *
 * Rejestrowana automatycznie przez IntegrationRegistry — nie trzeba dopisywać
 * niczego ręcznie w Plugin.php. Integracja może dodatkowo dostarczać pola do
 * tłumaczenia, implementując FieldProviderInterface w osobnej klasie i zwracając
 * ją z get_field_providers().
 */
interface IntegrationInterface {

	/** Stabilny identyfikator (np. `elementor`, `rankmath`) — klucz w opcji włącz/wyłącz. */
	public function get_id(): string;

	/** Nazwa widoczna na ekranie "Integracje". */
	public function get_label(): string;

	/** Jednozdaniowy opis: co ta integracja robi. */
	public function get_description(): string;

	/** Czy obsługiwana wtyczka jest aktywna w tej instalacji. */
	public function is_available(): bool;

	/** Podpina hooki. Wołane tylko gdy is_available() i integracja nie jest wyłączona przez użytkownika. */
	public function register( Loader $loader ): void;

	/**
	 * Providerzy pól wnoszeni przez tę integrację.
	 *
	 * @return \TapLang\Translation\Contracts\FieldProviderInterface[]
	 */
	public function get_field_providers(): array;
}
