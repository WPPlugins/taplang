<?php

namespace TapLang\Frontend;

use TapLang\Core\LanguageManager;

defined( 'ABSPATH' ) || exit;

/**
 * Ustawia locale WordPressa zgodnie z językiem oglądanej strony.
 *
 * Bez tego `get_locale()` na froncie zawsze zwraca locale witryny, niezależnie od
 * tego, którą wersję językową ogląda gość. Psuje to wszystko, co z locale wynika:
 * `<html lang>` z `language_attributes()`, `og:locale` (wtyczki SEO czytają
 * `get_locale()` wprost, bez własnego filtra), formaty dat oraz wybór pliku `.mo`
 * dla motywu i pozostałych wtyczek.
 *
 * Zakres celowo wąski: podmieniamy locale WYŁĄCZNIE na froncie i wyłącznie wtedy,
 * gdy oglądany język nie jest językiem domyślnym. Strony w języku domyślnym
 * zachowują się dokładnie jak dotąd, więc zmiana nie może zepsuć witryny
 * jednojęzycznej ani domyślnej wersji witryny wielojęzycznej.
 *
 * W panelu filtr nic nie zmienia — tam teksty TapLanga (jak całego WordPressa)
 * są w języku użytkownika z jego profilu.
 */
class LocaleFilter {

	/** Ustalone locale dla tego żądania; `false` = ustalono, że nie zmieniamy nic. */
	private string|false|null $resolved = null;

	/** Zabezpieczenie przed rekurencją, gdyby coś w ścieżce wykrywania wołało get_locale(). */
	private bool $resolving = false;

	public function __construct( private readonly LanguageManager $language_manager ) {}

	/**
	 * @param mixed $locale locale ustalone przez WordPressa
	 * @return mixed
	 */
	public function filter_locale( $locale ) {
		if ( is_admin() || ! is_string( $locale ) ) {
			return $locale;
		}

		$resolved = $this->resolve();

		return false === $resolved ? $locale : $resolved;
	}

	/**
	 * @return string|false locale do użycia albo false, gdy zostawiamy locale WordPressa
	 */
	private function resolve(): string|false {
		if ( null !== $this->resolved ) {
			return $this->resolved;
		}

		if ( $this->resolving ) {
			return false;
		}

		$this->resolving = true;

		try {
			$this->resolved = $this->determine();
		} finally {
			$this->resolving = false;
		}

		return $this->resolved;
	}

	private function determine(): string|false {
		$current = $this->language_manager->get_current_language();
		$default = (string) get_option( 'taplang_default_language', '' );

		// Język domyślny = zachowanie sprzed tej funkcji, bez żadnej podmiany.
		if ( '' === $default || $current->code === $default ) {
			return false;
		}

		return '' !== trim( $current->locale ) ? $current->locale : false;
	}
}
