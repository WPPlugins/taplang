<?php

namespace TapLang\Translation\Bulk;

use TapLang\Core\TranslationQueue;

defined( 'ABSPATH' ) || exit;

/**
 * Pozycja na stronie „Tłumaczenie masowe” spoza klonowanych typów treści — np. produkty
 * WooCommerce, meta SEO istniejących tłumaczeń, teksty motywu.
 *
 * Źródło wie, które obiekty czegoś brakuje, i dodaje dla nich zadania do kolejki.
 * Gdy zadania są nowego typu, źródło implementuje też BulkJobHandlerInterface.
 */
interface BulkSourceInterface {

	/** Klucz checkboxa — unikalny, małe litery, cyfry i podkreślenia (sanitize_key). */
	public function get_id(): string;

	/** Nagłówek wiersza na stronie — zwykle nazwa integracji. */
	public function get_group(): string;

	/** Etykieta checkboxa. */
	public function get_label(): string;

	/**
	 * Dodaje do kolejki zadania dla obiektów, którym brakuje tłumaczenia.
	 *
	 * @param string[] $langs        języki docelowe (bez domyślnego)
	 * @param bool     $only_missing „Tylko brakujące lub nieaktualne” na stronie
	 * @return int liczba dodanych zadań
	 */
	public function enqueue( TranslationQueue $queue, array $langs, string $batch_id, bool $only_missing ): int;
}
