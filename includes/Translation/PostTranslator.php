<?php

namespace TapLang\Translation;

use TapLang\Core\ContentCloner;
use TapLang\Core\SyncTracker;
use TapLang\Core\TranslationStateSync;
use TapLang\Database\SyncStateTable;
use TapLang\Strings\PlaceholderGuard;
use TapLang\Translation\Contracts\FieldProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Jedno miejsce tłumaczenia treści posta (tytuł, treść, zajawka + pola wnoszone
 * przez FieldProviderRegistry, m.in. ACF) — używane przez klonowanie, przycisk
 * "Przetłumacz stronę", bulk i kolejkę.
 */
class PostTranslator {

	/** Pola rdzenia WordPressa (kategoria => kolumna posta), zawsze dostępne niezależnie od zainstalowanych wtyczek. */
	public const CORE_FIELD_KEYS = [
		'title'   => 'post_title',
		'content' => 'post_content',
		'excerpt' => 'post_excerpt',
	];

	/**
	 * Domyślny zestaw kategorii pól: rdzeń + identyfikatory wszystkich aktywnych
	 * providerów. Nie da się tego zapisać jako domyślnej wartości argumentu, bo
	 * lista providerów jest znana dopiero w runtime.
	 *
	 * @return string[]
	 */
	public static function default_fields(): array {
		return array_merge( array_keys( self::CORE_FIELD_KEYS ), FieldProviderRegistry::ids() );
	}

	/**
	 * Kategorie pól, które w ogóle wchodzą w grę dla tego posta. Jedno miejsce dla
	 * tłumaczenia, wykrywania zmian (SyncTracker) i listy pól w REST — inaczej pole
	 * wyłączone z tłumaczenia wisiałoby na liście zmian bez możliwości aktualizacji.
	 *
	 * @param string[] $fields         puste = default_fields()
	 * @param int      $target_post_id 0, gdy tłumaczenie nie jest znane (SyncTracker, REST)
	 * @return string[]
	 */
	public static function translatable_fields( \WP_Post $source, int $target_post_id = 0, array $fields = [] ): array {
		if ( empty( $fields ) ) {
			$fields = self::default_fields();
		}

		/**
		 * Pozwala integracjom zawęzić kategorie pól dla konkretnego posta — np.
		 * Elementor wyłącza `content`, bo treść trzyma builder. Działa na tłumaczenie,
		 * na listę zmian w oryginale i na listę pól paska postępu.
		 *
		 * @param string[] $fields         kategorie: title, content, excerpt + id providerów
		 * @param \WP_Post $source         oryginał
		 * @param int      $target_post_id tłumaczenie albo 0, gdy nieznane
		 */
		return array_values( (array) apply_filters( 'taplang_translatable_fields', $fields, $source, $target_post_id ) );
	}

	/** @var array<int,array{field:string,message:string}> pola pominięte przy ostatnim translate_into() (np. porażka API) */
	private array $last_errors = [];

	public function __construct( private readonly TranslationService $translation_service ) {}

	/** @return array<int,array{field:string,message:string}> */
	public function get_last_errors(): array {
		return $this->last_errors;
	}

	/**
	 * @param string[] $fields       kategorie do tłumaczenia: title, content, excerpt + id providerów (np. acf); puste = default_fields()
	 * @param string[] $only_fields  ogranicz do konkretnych pól (np. ['post_content','acf:field_xxx:0.caption']); puste = wszystkie z $fields
	 * @return array<string,string> id_pola => przetłumaczona wartość
	 */
	public function translate_into( int $source_post_id, int $target_post_id, string $src, string $tgt, array $fields = [], array $only_fields = [] ): array {
		$this->last_errors = [];

		$source = get_post( $source_post_id );
		if ( ! $source ) {
			return [];
		}

		$fields  = self::translatable_fields( $source, $target_post_id, $fields );
		$tracker = new SyncTracker();
		$leaves  = $tracker->collect_source_leaves( $source_post_id );

		// Stan sprzed zapisu: co skopiować bez tłumaczenia i których tekstów tłumaczenie nie ma.
		$copy_fields = empty( $only_fields ) ? $tracker->full_translation_fields( $target_post_id, $leaves ) : $only_fields;
		$absent      = $tracker->texts_absent_in_translation( $target_post_id, $leaves );

		// Zapisy w trakcie tłumaczenia odpalają post_updated — bez wstrzymania
		// TranslationStateSync uznałby je za ręczną synchronizację i zrobił pełny
		// snapshot, kasując listę zmian przy aktualizacji pojedynczego pola.
		$summary = TranslationStateSync::suspended(
			fn(): array => $this->write_fields( $source, $target_post_id, $src, $tgt, $fields, $only_fields, $copy_fields )
		);

		if ( empty( $only_fields ) ) {
			// Pełne tłumaczenie (klonowanie, "Przetłumacz całą stronę") — zsynchronizuj wszystkie pola.
			$undecided = array_filter(
				$tracker->get_changed_fields( $target_post_id, $leaves ),
				static fn( array $change, string $field_key ): bool => $change['copy'] && ! isset( $summary[ $field_key ] ),
				ARRAY_FILTER_USE_BOTH
			);
			// Pole, którego API nie przetłumaczyło (np. limit dnia), też nie jest zsynchronizowane.
			$failed = array_column( $this->last_errors, 'field' );
			$tracker->snapshot( $target_post_id, $source_post_id, array_merge( array_keys( $undecided ), $failed ) );
		} else {
			// Aktualizacja pojedynczych pól — dotknij tylko to, co faktycznie przetłumaczono,
			// żeby reszta listy zmian pozostała widoczna zamiast zniknąć w całości.
			$tracker->snapshot_fields( $target_post_id, $source_post_id, array_keys( $summary ) );
		}

		// Wiersz dołożony ze źródła ma już wszystkie teksty, ale w języku oryginału. Te, których
		// teraz nie przetłumaczono, muszą zostać na liście zmian — także gdy stary snapshot
		// twierdzi, że są aktualne. Tak samo teksty zgubione przez wersje do 1.8.3.
		$untranslated = array_diff( $absent, array_keys( $summary ) );
		if ( ! empty( $untranslated ) ) {
			foreach ( array_diff( $untranslated, $tracker->texts_absent_in_translation( $target_post_id, $leaves ) ) as $field_key ) {
				SyncStateTable::delete_field( $target_post_id, $field_key );
			}
		}

		update_post_meta( $target_post_id, '_taplang_translation_status', $tracker->is_outdated( $target_post_id ) ? 'needs_update' : 'translated' );
		update_post_meta( $target_post_id, '_taplang_last_translated', time() );

		self::purge_page_cache( $target_post_id );

		return $summary;
	}

	/**
	 * Zapis samych pól (np. ACF) nie przechodzi przez wp_update_post(), a na nim wtyczki
	 * cache opierają czyszczenie strony — bez tego gość dalej widziałby starą wersję.
	 */
	private static function purge_page_cache( int $post_id ): void {
		clean_post_cache( $post_id );

		// LiteSpeed Cache nie słucha clean_post_cache, ma własną akcję. Bez tej wtyczki nic nie robi.
		do_action( 'litespeed_purge_post', $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- publiczna akcja LiteSpeed Cache
	}

	/**
	 * Tłumaczy i zapisuje pola na tłumaczeniu (rdzeń + providerzy).
	 *
	 * @param string[] $fields
	 * @param string[] $only_fields
	 * @param string[] $copy_fields pola nietekstowe do przeniesienia z oryginału
	 * @return array<string,string> id_pola => przetłumaczona wartość
	 */
	private function write_fields( \WP_Post $source, int $target_post_id, string $src, string $tgt, array $fields, array $only_fields, array $copy_fields ): array {
		$source_post_id = $source->ID;
		$summary        = [];
		$update         = [ 'ID' => $target_post_id ];

		$want = static fn( string $field_key ) => empty( $only_fields ) || in_array( $field_key, $only_fields, true );

		if ( in_array( 'title', $fields, true ) && $want( 'post_title' ) && ! empty( $source->post_title ) ) {
			$result = $this->translation_service->translate( $source->post_title, $src, $tgt );
			if ( $result->success ) {
				$update['post_title']    = $result->translated_text;
				$summary['post_title']   = $result->translated_text;
			} else {
				$this->last_errors[] = [
					'field'   => 'post_title',
					'message' => $result->error_message,
				];
			}
		}

		if ( in_array( 'content', $fields, true ) && $want( 'post_content' ) && ! empty( $source->post_content ) ) {
			$this->translation_service->take_last_error();
			$translated = FieldTranslator::translate_gutenberg_content( $source->post_content, $src, $tgt, $this->translation_service );
			$error      = $this->translation_service->take_last_error();

			if ( null === $error ) {
				$update['post_content']  = $translated;
				$summary['post_content'] = $translated;
			} else {
				$this->last_errors[] = [
					'field'   => 'post_content',
					'message' => $error,
				];

				// Część akapitów została w języku oryginału. Na świeżej kopii to i tak krok
				// naprzód, ale gotowego tłumaczenia nie wolno nimi nadpisać.
				$target = get_post( $target_post_id );
				if ( $target && $target->post_content === $source->post_content ) {
					$update['post_content'] = $translated;
				}
			}
		}

		if ( in_array( 'excerpt', $fields, true ) && $want( 'post_excerpt' ) && ! empty( $source->post_excerpt ) ) {
			$result = $this->translation_service->translate( $source->post_excerpt, $src, $tgt );
			if ( $result->success ) {
				$update['post_excerpt']  = $result->translated_text;
				$summary['post_excerpt'] = $result->translated_text;
			} else {
				$this->last_errors[] = [
					'field'   => 'post_excerpt',
					'message' => $result->error_message,
				];
			}
		}

		if ( count( $update ) > 1 ) {
			wp_update_post( ContentCloner::slash( $update ) ); // wp_update_post() robi wp_unslash()
		}

		foreach ( FieldProviderRegistry::for_post( $source_post_id ) as $provider_id => $provider ) {
			if ( ! in_array( $provider_id, $fields, true ) ) {
				continue;
			}
			$summary = array_merge( $summary, $this->translate_provider( $provider, $source_post_id, $target_post_id, $src, $tgt, $only_fields, $copy_fields ) );
		}

		return $summary;
	}

	/**
	 * Tłumaczy liście providera (bez zapisu). Fragmenty, które muszą przetrwać
	 * nietknięte (np. zmienne tytułów SEO `%%title%%`, shortcode'y), są maskowane
	 * na czas wysyłki do API. Niepowodzenia trafiają do get_last_errors().
	 *
	 * @param array<string,array{value:string}> $leaves leaf_id => dane pola (wynik collect())
	 * @return array<string,string> leaf_id => przetłumaczony tekst (tylko udane)
	 */
	public function translate_leaves( FieldProviderInterface $provider, array $leaves, string $src, string $tgt ): array {
		$prefix   = $provider->get_id() . ':';
		$patterns = $provider->get_placeholder_patterns();
		$guards   = [];

		$texts = [];
		foreach ( $leaves as $leaf_id => $leaf ) {
			$text = (string) ( $leaf['value'] ?? '' );

			if ( ! empty( $patterns ) ) {
				$guards[ $leaf_id ] = new PlaceholderGuard( $patterns );
				$text               = $guards[ $leaf_id ]->mask( $text );
			}

			$texts[ $leaf_id ] = $text;
		}

		$results = $this->translation_service->translate_fields( $texts, $src, $tgt );

		$translated_map = [];
		foreach ( $results as $leaf_id => $result ) {
			if ( ! $result->success ) {
				$this->last_errors[] = [
					'field'   => $prefix . $leaf_id,
					'message' => $result->error_message,
				];
				continue;
			}

			$translated = $result->translated_text;

			if ( isset( $guards[ $leaf_id ] ) ) {
				$translated  = $guards[ $leaf_id ]->unmask( $translated );
				$source_text = (string) ( $leaves[ $leaf_id ]['value'] ?? '' );

				// Zgubiona lub rozmnożona zmienna zepsułaby tytuł SEO bardziej niż
				// pozostawienie oryginału — lepiej nie zapisać nic i zgłosić błąd.
				if ( ! PlaceholderGuard::is_valid( $source_text, $translated, $patterns ) ) {
					$this->last_errors[] = [
						'field'   => $prefix . $leaf_id,
						'message' => __( 'The translation corrupted variables in the text — field skipped.', 'taplang' ),
					];
					continue;
				}
			}

			$translated_map[ $leaf_id ] = $translated;
		}

		return $translated_map;
	}

	/**
	 * @param string[] $only_fields
	 * @param string[] $copy_fields
	 * @return array<string,string>
	 */
	private function translate_provider( FieldProviderInterface $provider, int $source_post_id, int $target_post_id, string $src, string $tgt, array $only_fields, array $copy_fields ): array {
		$prefix = $provider->get_id() . ':';
		$leaves = [];
		$copied = [];

		foreach ( $provider->collect( $source_post_id ) as $leaf_id => $leaf ) {
			$field_key = $prefix . $leaf_id;

			if ( ! empty( $leaf['copy'] ) ) {
				if ( in_array( $field_key, $copy_fields, true ) ) {
					$copied[ $leaf_id ] = $leaf;
				}
			} elseif ( empty( $only_fields ) || in_array( $field_key, $only_fields, true ) ) {
				$leaves[ $leaf_id ] = $leaf;
			}
		}

		if ( empty( $leaves ) && empty( $copied ) ) {
			return [];
		}

		// Wartości kopiowane (obraz, opcja z listy) omijają API i licznik znaków. Idą pierwsze:
		// zmiana liczby wierszy przygotowuje miejsce na teksty.
		$written = array_map( static fn( array $leaf ): string => (string) ( $leaf['value'] ?? '' ), $copied );
		if ( ! empty( $leaves ) ) {
			$written += $this->translate_leaves( $provider, $leaves, $src, $tgt );
		}

		$provider->apply( $target_post_id, $source_post_id, $written, $copied + $leaves );

		$summary = [];
		foreach ( $written as $leaf_id => $value ) {
			$summary[ $prefix . $leaf_id ] = $value;
		}

		return $summary;
	}
}
