<?php

namespace TapLang\Translation\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Provider, którego pola mają strukturę (wiersze) i wartości nietekstowe.
 *
 * Opcjonalne rozszerzenie FieldProviderInterface. collect() może wtedy zwracać, obok
 * tekstów, liście z `'copy' => true`: obraz, opcja z listy, liczba wierszy. Takie liście
 * nie idą do API tłumaczeń — apply() przenosi ich wartość z oryginału 1:1 — ale tak samo
 * jak teksty trafiają na listę „Zmiany w oryginale”.
 */
interface StructuredFieldProviderInterface extends FieldProviderInterface {

	/**
	 * Liście oryginału leżące w wierszach, których tłumaczenie nie ma.
	 *
	 * @param array<string,array<string,mixed>> $source_leaves collect() oryginału
	 * @param array<string,array<string,mixed>> $target_leaves collect() tłumaczenia
	 * @return array<string,string> leaf_id => leaf_id liścia z liczbą wierszy, w którym brakuje miejsca
	 */
	public function missing_leaves( array $source_leaves, array $target_leaves ): array;

	/** HTML wartości kopiowanej (np. miniatura obrazu) na listę zmian; musi przejść przez wp_kses_post(). */
	public function preview( string $leaf_id, string $value ): string;
}
