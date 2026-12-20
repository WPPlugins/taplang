<?php

namespace TapLang\Translation\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Źródło dodatkowych pól do tłumaczenia dla posta — poza tytułem, treścią i zajawką
 * rdzenia WordPressa. Implementuje je ACF oraz integracje z wtyczkami third-party
 * (SEO, formularze, buildery).
 *
 * Pola identyfikowane są w całej wtyczce jako `{provider_id}:{leaf_id}` — ten sam
 * format trafia do tabeli `taplang_sync_state`, do REST-a i do modala postępu,
 * więc provider dostaje za darmo diff zmian, licznik "do aktualizacji", kolejkę
 * masową i pasek postępu.
 */
interface FieldProviderInterface {

	/** Prefiks identyfikatorów pól i zarazem klucz kategorii w `$fields_to_translate` (np. `acf`). */
	public function get_id(): string;

	/** Nazwa widoczna dla użytkownika (ustawienia, ekran Integracje). */
	public function get_label(): string;

	/** Czy obsługiwana wtyczka jest w ogóle dostępna w tej instalacji. */
	public function is_available(): bool;

	/** Czy provider ma cokolwiek do roboty przy tym konkretnym poście (np. filtr po typie treści). */
	public function supports( int $post_id ): bool;

	/**
	 * Zbiera przetłumaczalne wartości ze źródła.
	 *
	 * @return array<string,array{value:string,...}> leaf_id (bez prefiksu) => dane pola
	 */
	public function collect( int $post_id ): array;

	/**
	 * Zapisuje przetłumaczone wartości na tłumaczeniu.
	 *
	 * @param array<string,string>                 $translated leaf_id => przetłumaczony tekst
	 * @param array<string,array{value:string,...}> $leaves     pełny wynik collect() ze źródła
	 */
	public function apply( int $target_post_id, int $source_post_id, array $translated, array $leaves ): void;

	/** Czytelna etykieta pola do diffu zmian; dostaje leaf_id BEZ prefiksu providera. */
	public function label_for( string $leaf_id ): string;

	/**
	 * Klucze postmeta, których ContentCloner nie ma kopiować przy klonowaniu —
	 * np. wyniki analiz SEO, bezsensowne na kopii.
	 *
	 * @return string[]
	 */
	public function get_skipped_meta_keys(): array;

	/**
	 * Wzorce fragmentów, które muszą przetrwać tłumaczenie nietknięte — np. zmienne
	 * tytułów SEO (`%%title%%`, `%sep%`). Pusta tablica = brak maskowania.
	 *
	 * @return string[] wyrażenia regularne dla PlaceholderGuard
	 */
	public function get_placeholder_patterns(): array;
}
