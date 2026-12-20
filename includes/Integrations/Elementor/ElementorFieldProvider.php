<?php

namespace TapLang\Integrations\Elementor;

use TapLang\Translation\Contracts\FieldProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Teksty widżetów Elementora (meta `_elementor_data`) jako FieldProvider.
 *
 * Zapis idzie prosto do meta, a nie przez `Document::save()` — ten w WP-Cron
 * (kolejka, brak zalogowanego użytkownika) kończy się po cichu na
 * `is_editable_by_current_user()`. Dlatego po zapisie sami unieważniamy cache
 * Elementora i odświeżamy tekstową kopię strony w `post_content`.
 *
 * Struktura tłumaczenia odtwarza się zawsze ze źródła (jak w ACF i CF7): nowy
 * widżet w oryginale pojawia się na tłumaczeniu, usunięty znika. Ręczne zmiany
 * nietekstowe zrobione w Elementorze na tłumaczeniu (np. inny obrazek) zostaną
 * nadpisane przy kolejnym tłumaczeniu tej strony.
 */
class ElementorFieldProvider implements FieldProviderInterface {

	public const DATA_META_KEY = '_elementor_data';

	public const EDIT_MODE_META_KEY = '_elementor_edit_mode';

	/**
	 * Cache, które Elementor sam odbudowuje przy wyświetleniu strony. Skopiowane
	 * z oryginału są błędne: CSS wskazuje plik `post-{id}.css`, który dla nowego
	 * posta nie istnieje, a cache elementów pokazałby HTML w języku źródła.
	 */
	public const CACHE_META_KEYS = [ '_elementor_css', '_elementor_element_cache', '_elementor_page_assets' ];

	/** Meta, które Elementor zapisuje jako tablice — klony z TapLang ≤ 1.6.0 mają je podwójnie zserializowane. */
	private const ARRAY_META_KEYS = [ '_elementor_page_settings', '_elementor_controls_usage' ];

	/** Meta dokumentu, bez których Elementor nie potraktuje tłumaczenia jako swojej strony. */
	private const DOCUMENT_META_KEYS = [ self::EDIT_MODE_META_KEY, '_elementor_template_type', '_elementor_version' ];

	public static function is_elementor_loaded(): bool {
		return defined( 'ELEMENTOR_VERSION' ) || did_action( 'elementor/loaded' ) > 0;
	}

	/** Czy stronę zbudowano w Elementorze (a nie np. tylko kiedyś w nim otwarto). */
	public static function is_builder_post( int $post_id ): bool {
		return 'builder' === get_post_meta( $post_id, self::EDIT_MODE_META_KEY, true );
	}

	public function get_id(): string {
		return 'elementor';
	}

	public function get_label(): string {
		return __( 'Elementor', 'taplang' );
	}

	public function is_available(): bool {
		return self::is_elementor_loaded();
	}

	public function supports( int $post_id ): bool {
		return self::is_builder_post( $post_id );
	}

	public function collect( int $post_id ): array {
		$data = ElementorDataWalker::decode( get_post_meta( $post_id, self::DATA_META_KEY, true ) );
		if ( null === $data ) {
			return [];
		}

		return array_map(
			static fn( string $text ): array => [ 'value' => $text ],
			ElementorDataWalker::collect( $data, $this->widget_fields() )
		);
	}

	public function apply( int $target_post_id, int $source_post_id, array $translated, array $leaves ): void {
		$translated = array_filter( $translated, static fn( $text ): bool => '' !== trim( (string) $text ) );
		if ( empty( $translated ) ) {
			return;
		}

		// Bez czytelnego źródła nie wiadomo, gdzie wstawić teksty — lepiej nic nie zapisać.
		$source = ElementorDataWalker::decode( get_post_meta( $source_post_id, self::DATA_META_KEY, true ) );
		if ( null === $source ) {
			return;
		}

		$fields = $this->widget_fields();

		// Częściowe tłumaczenie (paczki pól) nadbudowuje się na tym, co poprzednie paczki
		// już zapisały na tłumaczeniu. Zepsute dane celu (klon sprzed poprawki ukośników)
		// traktujemy jak brak — wtedy wszystko poza tą paczką wraca do tekstu źródła.
		$target  = ElementorDataWalker::decode( get_post_meta( $target_post_id, self::DATA_META_KEY, true ) );
		$already = null !== $target ? ElementorDataWalker::collect( $target, $fields ) : [];

		// Tekst z API trafia do HTML-a widżetów — tak samo jak treść bloków Gutenberga.
		$chunk = array_map( static fn( $text ): string => wp_kses_post( (string) $text ), $translated );

		$json = wp_json_encode( ElementorDataWalker::rebuild( $source, array_merge( $already, $chunk ), $fields ) );
		if ( false === $json ) {
			return;
		}

		// update_post_meta() robi wp_unslash() — Elementor zapisuje JSON dokładnie tak samo.
		update_post_meta( $target_post_id, self::DATA_META_KEY, wp_slash( $json ) );

		$this->ensure_document_meta( $target_post_id, $source_post_id );
		$this->repair_double_serialized_meta( $target_post_id, $source_post_id );
		$this->flush_caches( $target_post_id );
		$this->refresh_plain_text( $target_post_id );
	}

	public function label_for( string $leaf_id ): string {
		// `{element}.{widget}.{ustawienie}` albo `{element}.{widget}.{repeater}.{wiersz}.{pole}`,
		// ewentualnie z sufiksem kolizji `~n`.
		$parts = explode( '.', (string) preg_replace( '/~\d+$/', '', $leaf_id ) );

		if ( count( $parts ) < 3 ) {
			return $leaf_id;
		}

		$labels = self::field_labels();
		$field  = (string) end( $parts );

		return sprintf(
			/* translators: 1: Elementor widget name (e.g. Heading), 2: widget setting name (e.g. Title) */
			__( 'Elementor: %1$s › %2$s', 'taplang' ),
			self::widget_title( $parts[1] ),
			$labels[ $field ] ?? self::humanize( $field )
		);
	}

	public function get_skipped_meta_keys(): array {
		// Bez `_elementor_data` — klon bez automatycznego tłumaczenia musi mieć kopię strony.
		return self::CACHE_META_KEYS;
	}

	public function get_placeholder_patterns(): array {
		// Shortcode'y w edytorze tekstu (np. formularz CF7) muszą przetrwać nietknięte.
		// Tylko zarejestrowane — zwykły tekst w nawiasach kwadratowych idzie do tłumaczenia.
		$tags = array_keys( (array) ( $GLOBALS['shortcode_tags'] ?? [] ) );
		if ( empty( $tags ) ) {
			return [];
		}

		$names = implode( '|', array_map( static fn( $tag ): string => preg_quote( (string) $tag, '/' ), $tags ) );

		return [ '/\[\/?(?:' . $names . ')(?![\w-])[^\]]*\]/' ];
	}

	/**
	 * Lista dozwolonych ustawień widżetów. Widżety Elementora Pro i innych wtyczek
	 * dopisuje się filtrem, np.:
	 *
	 *     add_filter( 'taplang_elementor_widget_fields', function ( $fields ) {
	 *         $fields['call-to-action'] = [ 'title', 'description', 'button' ];
	 *         $fields['price-list']     = [ 'price_list' => [ 'title', 'item_description' ] ];
	 *         return $fields;
	 *     } );
	 *
	 * (nazwy ustawień Pro w przykładzie są poglądowe — sprawdź je w JSON-ie strony).
	 *
	 * @return array<string,array<mixed>>
	 */
	public function widget_fields(): array {
		/** @param array<string,array<mixed>> $fields widgetType => ustawienia (format ElementorDataWalker::DEFAULT_WIDGET_FIELDS) */
		return (array) apply_filters( 'taplang_elementor_widget_fields', ElementorDataWalker::DEFAULT_WIDGET_FIELDS );
	}

	/**
	 * Tłumaczenie podpięte ręcznie (a nie sklonowane) może nie mieć meta dokumentu
	 * Elementora — bez nich zapisane `_elementor_data` w ogóle by się nie wyświetliło.
	 */
	private function ensure_document_meta( int $target_post_id, int $source_post_id ): void {
		foreach ( self::DOCUMENT_META_KEYS as $key ) {
			if ( '' !== (string) get_post_meta( $target_post_id, $key, true ) ) {
				continue;
			}

			$value = (string) get_post_meta( $source_post_id, $key, true );
			if ( '' !== $value ) {
				update_post_meta( $target_post_id, $key, $value );
			}
		}
	}

	/**
	 * Klony stron z Elementora zrobione przez TapLang ≤ 1.6.0 mają meta Elementora
	 * zserializowane dwukrotnie — np. `_elementor_page_settings` czyta się jako string
	 * i Elementor wywala się przy renderowaniu (TypeError w Settings\Page\Manager).
	 * Tłumaczenie strony przywraca im postać tablicy.
	 *
	 * Druga warstwa to coś, czego WordPress celowo nie rozpakowuje (ochrona przed
	 * wstrzyknięciem obiektu, trac #12930) — dlatego tylko znane klucze, które Elementor
	 * zapisuje jako tablice, bez żadnych klas i tylko gdy w środku nie ma obiektów.
	 * Gdy tego nie da się bezpiecznie rozpakować (np. tamto klonowanie zjadło `\`
	 * i rozjechały się długości), bierzemy wartość ze źródła — struktura tłumaczenia
	 * i tak idzie za oryginałem, a string w tym miejscu zawsze wywala Elementora.
	 */
	private function repair_double_serialized_meta( int $target_post_id, int $source_post_id ): void {
		foreach ( self::ARRAY_META_KEYS as $key ) {
			$value = get_post_meta( $target_post_id, $key, true );
			if ( ! is_string( $value ) || ! is_serialized( $value ) ) {
				continue;
			}

			$inner = @unserialize( trim( $value ), [ 'allowed_classes' => false ] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- bez klas, tylko tablice
			if ( ! is_array( $inner ) || self::contains_object( $inner ) ) {
				$inner = get_post_meta( $source_post_id, $key, true );
			}

			if ( is_array( $inner ) ) {
				update_post_meta( $target_post_id, $key, wp_slash( $inner ) );
			} else {
				delete_post_meta( $target_post_id, $key );
			}
		}
	}

	/** @param array<mixed> $value */
	private static function contains_object( array $value ): bool {
		foreach ( $value as $item ) {
			if ( is_object( $item ) || ( is_array( $item ) && self::contains_object( $item ) ) ) {
				return true;
			}
		}
		return false;
	}

	private function flush_caches( int $post_id ): void {
		// API Elementora usuwa też sam plik CSS; meta kasujemy niezależnie — pusty status
		// wystarczy, żeby Elementor przebudował CSS przy najbliższym wyświetleniu.
		if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			try {
				\Elementor\Core\Files\CSS\Post::create( $post_id )->delete();
			} catch ( \Throwable ) {
				// Wystarczy usunięcie meta poniżej.
			}
		}

		foreach ( self::CACHE_META_KEYS as $key ) {
			delete_post_meta( $post_id, $key );
		}
	}

	/**
	 * Elementor trzyma w `post_content` tekstową kopię strony (wyszukiwarka, kanały RSS,
	 * wtyczki SEO). Bez odświeżenia tłumaczenie miałoby tam tekst w języku źródła.
	 * `save_plain_text()` robi wp_update_post() — bezpieczne, bo PostTranslator woła
	 * providerów z wstrzymanym TranslationStateSync.
	 */
	private function refresh_plain_text( int $post_id ): void {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->db ) ) {
			return;
		}

		$db = \Elementor\Plugin::$instance->db;
		if ( ! method_exists( $db, 'save_plain_text' ) || ! method_exists( $db, 'switch_to_post' ) || ! method_exists( $db, 'restore_current_post' ) ) {
			return;
		}

		$level = ob_get_level();

		$db->switch_to_post( $post_id );

		try {
			$db->save_plain_text( $post_id );
		} catch ( \Throwable ) {
			// Widżet innej wtyczki wywalił się przy renderowaniu — dane Elementora są już
			// zapisane, zostaje tylko stara kopia tekstowa. Sprzątamy po jego ob_start().
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		} finally {
			$db->restore_current_post();
		}
	}

	/**
	 * Elementor poza edytorem nie ładuje etykiet kontrolek, więc nazwy ustawień
	 * z DEFAULT_WIDGET_FIELDS mamy własne.
	 *
	 * @return array<string,string>
	 */
	private static function field_labels(): array {
		return [
			'title'               => __( 'Title', 'taplang' ),
			'editor'              => __( 'Text', 'taplang' ),
			'text'                => __( 'Text', 'taplang' ),
			'caption'             => __( 'Caption', 'taplang' ),
			'title_text'          => __( 'Title', 'taplang' ),
			'description_text'    => __( 'Description', 'taplang' ),
			'testimonial_content' => __( 'Content', 'taplang' ),
			'testimonial_name'    => __( 'Name', 'taplang' ),
			'testimonial_job'     => __( 'Job title', 'taplang' ),
			'alert_title'         => __( 'Title', 'taplang' ),
			'alert_description'   => __( 'Description', 'taplang' ),
			'inner_text'          => __( 'Inner text', 'taplang' ),
			'link_text'           => __( 'Link text', 'taplang' ),
			'carousel_name'       => __( 'Carousel name', 'taplang' ),
			'tab_title'           => __( 'Tab title', 'taplang' ),
			'tab_content'         => __( 'Tab content', 'taplang' ),
			'item_title'          => __( 'Item title', 'taplang' ),
		];
	}

	/** Nazwa widżetu z samego Elementora (w języku panelu), w razie braku — z identyfikatora. */
	private static function widget_title( string $type ): string {
		static $titles = [];

		if ( isset( $titles[ $type ] ) ) {
			return $titles[ $type ];
		}

		$title = '';

		if ( class_exists( '\Elementor\Plugin' ) && did_action( 'elementor/init' ) && isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
			try {
				$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $type );
				$title  = $widget ? (string) $widget->get_title() : '';
			} catch ( \Throwable ) {
				$title = '';
			}
		}

		$titles[ $type ] = '' !== $title ? $title : self::humanize( $type );

		return $titles[ $type ];
	}

	private static function humanize( string $key ): string {
		return ucfirst( str_replace( [ '_', '-' ], ' ', $key ) );
	}
}
