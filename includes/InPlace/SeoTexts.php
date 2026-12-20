<?php

namespace TapLang\InPlace;

use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Tytuł i opis SEO obiektów tłumaczonych w miejscu (produkty) w języku gościa.
 *
 * Wtyczka SEO zna tylko teksty źródłowe: własny tytuł/opis z jej pól albo szablon
 * (`%%title%%`, `#post_excerpt`), który wstawia surowe pola wpisu. Dlatego:
 * 1. panel „Tłumaczenia” dostaje pola „Tytuł SEO” i „Opis SEO” — przetłumaczony własny
 *    tekst zastępuje wynik wtyczki (ze zmiennymi rozwiniętymi przez nią samą),
 * 2. w wyniku wtyczki źródłowa nazwa, zajawka i treść są podmieniane na tłumaczenia —
 *    to obsługuje szablony bez własnego tekstu.
 *
 * Integracja SEO podaje źródła własnych tekstów i funkcję rozwijania zmiennych,
 * po czym podpina title()/description() pod swoje filtry wyjścia.
 */
final class SeoTexts {

	/** Minimalna długość uciętego opisu, przy której szukamy go jako początku tekstu źródłowego. */
	private const MIN_PREFIX = 20;

	/**
	 * @param callable(int):string        $title_source       własny tytuł SEO źródła (pusty = szablon)
	 * @param callable(int):string        $description_source własny opis SEO źródła
	 * @param callable(string,int):string $replace_vars       rozwinięcie zmiennych wtyczki
	 */
	public function __construct(
		private readonly string $label,
		private $title_source,
		private $description_source,
		private $replace_vars,
	) {}

	/**
	 * `taplang_inplace_post_fields` — pola SEO w panelu tłumaczeń (bez wariantów).
	 *
	 * @param mixed $fields
	 * @param mixed $post_type
	 * @return mixed
	 */
	public function add_fields( $fields, $post_type = '' ) {
		if ( ! is_array( $fields ) || ! isset( $fields['title'] ) ) {
			return $fields;
		}

		// Bez udziału w hashu źródła: hash liczy też puste pola, więc nowe pole zmieniłoby
		// go wszystkim istniejącym tłumaczeniom i oznaczyło je jako nieaktualne.

		$fields['seo_title'] = [
			/* translators: %s: SEO plugin name */
			'label'  => sprintf( __( 'SEO title (%s)', 'taplang' ), $this->label ),
			'type'   => 'text',
			'source' => fn( int $id ): string => (string) ( $this->title_source )( $id ),
			'hash'   => false,
			'mt'     => 'text',
		];
		$fields['seo_description'] = [
			/* translators: %s: SEO plugin name */
			'label'  => sprintf( __( 'Meta description (%s)', 'taplang' ), $this->label ),
			'type'   => 'textarea',
			'source' => fn( int $id ): string => (string) ( $this->description_source )( $id ),
			'hash'   => false,
			'mt'     => 'text',
		];

		return $fields;
	}

	/**
	 * Filtr tytułu wtyczki SEO (także Open Graph i Twitter).
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public function title( $value ) {
		return is_string( $value ) ? $this->localize( $value, 'seo_title' ) : $value;
	}

	/**
	 * Filtr opisu wtyczki SEO (także Open Graph i Twitter).
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public function description( $value ) {
		return is_string( $value ) ? $this->localize( $value, 'seo_description' ) : $value;
	}

	/**
	 * Tablica znaczników `właściwość => treść` (AIOSEO: `aioseo_facebook_tags`, `aioseo_twitter_tags`).
	 *
	 * @param mixed $tags
	 * @return mixed
	 */
	public function social_tags( $tags ) {
		if ( ! is_array( $tags ) ) {
			return $tags;
		}

		foreach ( [ 'og:title', 'twitter:title' ] as $key ) {
			if ( isset( $tags[ $key ] ) ) {
				$tags[ $key ] = $this->title( $tags[ $key ] );
			}
		}
		foreach ( [ 'og:description', 'twitter:description' ] as $key ) {
			if ( isset( $tags[ $key ] ) ) {
				$tags[ $key ] = $this->description( $tags[ $key ] );
			}
		}

		return $tags;
	}

	private function localize( string $value, string $field ): string {
		$lang    = RenderContext::language();
		$post_id = null !== $lang ? self::current_post_id() : 0;
		if ( 0 === $post_id ) {
			return $value;
		}

		$own = TranslationStore::get( 'post', $post_id, (string) $lang, $field );
		if ( '' !== trim( $own ) ) {
			$value = (string) ( $this->replace_vars )( $own, $post_id );
		}

		$pairs = [];
		foreach ( [ 'title' => 'post_title', 'excerpt' => 'post_excerpt', 'content' => 'post_content' ] as $key => $column ) {
			$translated = TranslationStore::get( 'post', $post_id, (string) $lang, $key );
			if ( '' !== trim( $translated ) ) {
				$pairs[ (string) get_post_field( $column, $post_id, 'raw' ) ] = $translated;
			}
		}

		return self::swap( $value, $pairs );
	}

	/** Oglądany pojedynczy obiekt typu tłumaczonego w miejscu albo 0. */
	private static function current_post_id(): int {
		if ( ! is_singular() ) {
			return 0;
		}

		$post = get_queried_object();

		return $post instanceof \WP_Post && LanguageHelper::is_inplace_post_type( $post->post_type ) ? (int) $post->ID : 0;
	}

	/**
	 * Podmienia w wyniku wtyczki SEO teksty źródłowe na tłumaczenia. Porównuje wersje
	 * „czyste” (bez HTML-a, encji i nadmiarowych spacji), bo tak wtyczki SEO je wypisują;
	 * opis ucięty przez wtyczkę („Ciepła bluza z…”) dostaje tak samo ucięte tłumaczenie.
	 *
	 * @param array<string,string> $pairs tekst źródłowy => tłumaczenie
	 */
	public static function swap( string $value, array $pairs ): string {
		$normalized = [];
		foreach ( $pairs as $source => $translated ) {
			$source = self::plain( (string) $source );
			if ( '' !== $source ) {
				$normalized[ $source ] = self::plain( (string) $translated );
			}
		}

		// Najdłuższe najpierw — nazwa produktu bywa częścią opisu.
		uksort( $normalized, static fn( string $a, string $b ): int => mb_strlen( $b ) <=> mb_strlen( $a ) );

		$changed = false;
		foreach ( $normalized as $source => $translated ) {
			if ( str_contains( $value, $source ) ) {
				$value   = str_replace( $source, $translated, $value );
				$changed = true;
			}
		}
		if ( $changed ) {
			return $value;
		}

		$stem = preg_replace( '/\s*(?:…|\.\.\.|&hellip;)\s*$/u', '', trim( $value ) );
		if ( $stem !== trim( $value ) && mb_strlen( (string) $stem ) >= self::MIN_PREFIX ) {
			foreach ( $normalized as $source => $translated ) {
				if ( str_starts_with( $source, (string) $stem ) ) {
					return self::cut( $translated, mb_strlen( (string) $stem ) ) . '…';
				}
			}
		}

		return $value;
	}

	private static function plain( string $text ): string {
		$text = html_entity_decode( wp_strip_all_tags( strip_shortcodes( $text ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/** Tekst ucięty na granicy słowa do około $length znaków. */
	private static function cut( string $text, int $length ): string {
		if ( mb_strlen( $text ) <= $length ) {
			return $text;
		}

		$cut   = mb_substr( $text, 0, $length );
		$space = mb_strrpos( $cut, ' ' );

		return rtrim( false !== $space && $space > $length / 2 ? mb_substr( $cut, 0, $space ) : $cut, ' ,;:' );
	}
}
