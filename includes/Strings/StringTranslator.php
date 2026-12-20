<?php

namespace TapLang\Strings;

use TapLang\Core\LanguageManager;
use TapLang\Database\StringsTable;

defined( 'ABSPATH' ) || exit;

/**
 * Podmienia teksty motywu/wtyczek na froncie przez filtry gettext.
 *
 * Ścieżka gorąca: `translate()` wykonuje wyłącznie odczyt z tablicy w pamięci
 * (mapa hash => tłumaczenie ładowana raz na żądanie). Gdy bieżący język jest
 * językiem domyślnym albo mapa jest pusta i wykrywanie jest wyłączone — filtry
 * w ogóle się nie rejestrują.
 */
class StringTranslator {

	/** @var array<string,string>|null */
	private ?array $map = null;

	private string $current_lang = '';

	private bool $discovery = false;

	public function __construct( private readonly LanguageManager $language_manager ) {}

	/**
	 * Rejestruje filtry, o ile jest co robić. Wołane na `init` — wcześniej nie znamy
	 * jeszcze bieżącego języka (query vars / rewrite).
	 */
	public function maybe_hook(): void {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		$this->current_lang = $this->language_manager->get_current_language()->code;
		$default            = (string) get_option( 'taplang_default_language', '' );
		$discovery          = StringRegistry::is_discovery_enabled();
		$this->discovery    = $discovery;

		// W języku domyślnym oryginalne teksty są już poprawne — tłumaczyć nie ma czego.
		// Filtry zakładamy tylko wtedy, gdy trzeba coś podmienić albo zebrać.
		if ( $this->current_lang === $default && ! $discovery ) {
			return;
		}

		if ( $this->current_lang !== $default ) {
			$this->map = StringsTable::map_for_language( $this->current_lang );

			if ( empty( $this->map ) && ! $discovery ) {
				return;
			}
		} else {
			$this->map = [];
		}

		add_filter( 'gettext', [ $this, 'filter_gettext' ], 10, 3 );
		add_filter( 'gettext_with_context', [ $this, 'filter_gettext_with_context' ], 10, 4 );
		add_filter( 'ngettext', [ $this, 'filter_ngettext' ], 10, 5 );
		add_filter( 'ngettext_with_context', [ $this, 'filter_ngettext_with_context' ], 10, 6 );

		// Teksty spoza gettext: nazwa i opis witryny oraz tytuły widgetów.
		add_filter( 'option_blogname', [ $this, 'filter_option' ] );
		add_filter( 'option_blogdescription', [ $this, 'filter_option' ] );
		add_filter( 'widget_title', [ $this, 'filter_widget_title' ] );

		// Wartości z własnych stron ustawień motywu/wtyczki wskazane w TapLang.
		foreach ( OptionStrings::resolve_keys() as $option_name ) {
			add_filter( "option_{$option_name}", [ $this, 'filter_option' ] );
		}
	}

	public function filter_gettext( string $translation, string $text, string $domain ): string {
		return $this->translate( $translation, $text, '', $domain );
	}

	public function filter_gettext_with_context( string $translation, string $text, string $context, string $domain ): string {
		return $this->translate( $translation, $text, $context, $domain );
	}

	public function filter_ngettext( string $translation, string $single, string $plural, $number, string $domain ): string {
		// `$translation` to już wybrana przez gettext forma — tłumaczymy dokładnie ją,
		// żeby liczba mnoga języka źródłowego nie zniknęła po drodze.
		$source = ( 1 === (int) $number ) ? $single : $plural;
		return $this->translate( $translation, $source, '', $domain );
	}

	public function filter_ngettext_with_context( string $translation, string $single, string $plural, $number, string $context, string $domain ): string {
		$source = ( 1 === (int) $number ) ? $single : $plural;
		return $this->translate( $translation, $source, $context, $domain );
	}

	/**
	 * Opcja bywa tablicą (cała strona ustawień zapisana jednym kluczem) — schodzimy
	 * po niej rekurencyjnie i podmieniamy każdy tekstowy liść, resztę zostawiając
	 * bez zmian.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public function filter_option( $value, int $depth = 0 ) {
		if ( is_string( $value ) ) {
			return OptionStrings::is_translatable_text( $value )
				? $this->translate( $value, $value, '', 'wp' )
				: $value;
		}

		if ( is_array( $value ) && $depth < 10 ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = $this->filter_option( $item, $depth + 1 );
			}
		}

		return $value;
	}

	public function filter_widget_title( $title ) {
		if ( ! is_string( $title ) || '' === trim( $title ) ) {
			return $title;
		}

		return $this->translate( $title, $title, '', 'widget' );
	}

	/**
	 * @param string $translation tekst, który WordPress zwróciłby bez nas (może już być
	 *                            przetłumaczony przez plik .mo motywu — wtedy zostawiamy go)
	 * @param string $source      tekst źródłowy z kodu — po nim liczymy hash
	 */
	private function translate( string $translation, string $source, string $context, string $domain ): string {
		if ( '' === $source ) {
			return $translation;
		}

		if ( $this->discovery ) {
			StringRegistry::collect( $source, $domain, $context, 'runtime' );
		}

		if ( empty( $this->map ) ) {
			return $translation;
		}

		$hash = StringsTable::hash( $source, $context );

		return $this->map[ $hash ] ?? $translation;
	}
}
