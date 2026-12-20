<?php
/**
 * Globalne funkcje pomocnicze dla deweloperów motywów i wtyczek.
 *
 * Plik celowo bez przestrzeni nazw — inaczej funkcje nie byłyby dostępne globalnie.
 *
 * Użycie w szablonie:
 *   $lang = taplang_get_current_language();
 *   taplang_the_languages_list();
 */

use TapLang\Core\Language;

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'taplang_get_current_language' ) ) {
	function taplang_get_current_language(): Language {
		return TapLang\Helpers\LanguageHelper::get_manager()->get_current_language();
	}
}

if ( ! function_exists( 'taplang_get_default_language' ) ) {
	function taplang_get_default_language(): ?Language {
		return TapLang\Helpers\LanguageHelper::get_manager()->get_default_language();
	}
}

if ( ! function_exists( 'taplang_get_languages' ) ) {
	/** @return Language[] */
	function taplang_get_languages(): array {
		return TapLang\Helpers\LanguageHelper::get_manager()->get_languages();
	}
}

if ( ! function_exists( 'taplang_get_post_language' ) ) {
	function taplang_get_post_language( int $post_id ): ?string {
		return get_post_meta( $post_id, '_taplang_language_code', true ) ?: null;
	}
}

if ( ! function_exists( 'taplang_get_translations' ) ) {
	/** @return array<string,int> ['lang_code' => post_id] */
	function taplang_get_translations( int $post_id ): array {
		$manager = new TapLang\Core\PostRelationManager();
		return $manager->get_all_translations( $post_id );
	}
}

if ( ! function_exists( 'taplang_register_string' ) ) {
	/**
	 * Zgłasza tekst z motywu do panelu „Tłumaczenia stringów". Używaj dla tekstów,
	 * których skan plików nie znajdzie — np. składanych dynamicznie albo pochodzących
	 * z opcji motywu (Customizer).
	 *
	 * Wywołuj przy każdym ładowaniu strony (np. na `init`) — string musi być widziany,
	 * żeby nie został uznany za nieużywany.
	 */
	function taplang_register_string( string $text, string $group = 'theme', string $context = '' ): void {
		TapLang\Strings\StringRegistry::register( $text, $group, $context );
	}
}

if ( ! function_exists( 'taplang_translate_string' ) ) {
	/**
	 * Zwraca tłumaczenie tekstu zarejestrowanego przez taplang_register_string()
	 * w bieżącym języku (albo tekst źródłowy, gdy tłumaczenia brak).
	 */
	function taplang_translate_string( string $text, string $context = '' ): string {
		$language = TapLang\Helpers\LanguageHelper::get_manager()->get_current_language();
		$map      = TapLang\Database\StringsTable::map_for_language( $language->code );
		$hash     = TapLang\Database\StringsTable::hash( $text, $context );

		return $map[ $hash ] ?? $text;
	}
}

if ( ! function_exists( 'taplang_the_languages_list' ) ) {
	/** @param array<string,mixed> $args */
	function taplang_the_languages_list( array $args = [] ): void {
		$switcher = new TapLang\Frontend\LanguageSwitcher(
			TapLang\Helpers\LanguageHelper::get_manager()
		);
		echo wp_kses( $switcher->render( $args ), TapLang\Helpers\SecurityHelper::switcher_allowed_html() );
	}
}
