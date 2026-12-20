<?php

namespace TapLang\Integrations;

use TapLang\Core\LanguageManager;
use TapLang\Core\TaxonomyRelationManager;
use TapLang\Frontend\LanguageSwitcher;
use TapLang\Frontend\UrlRouter;

defined( 'ABSPATH' ) || exit;

class MenuIntegration {

	public function __construct(
		private readonly LanguageManager $language_manager,
		private readonly LanguageSwitcher $switcher,
		private readonly UrlRouter $url_router,
	) {}

	/** Rejestruje {location}-{lang} warianty każdej lokalizacji motywu (priority 20) */
	public function register_language_menu_locations(): void {
		$base      = get_registered_nav_menus();
		$languages = $this->language_manager->get_languages();

		if ( empty( $base ) || empty( $languages ) ) {
			return;
		}

		$new = [];
		foreach ( $base as $slug => $description ) {
			if ( preg_match( '/-[a-z]{2}$/', $slug ) ) {
				continue; // pomijaj już-suffixed slugi
			}
			foreach ( $languages as $code => $lang ) {
				$new["{$slug}-{$code}"] = "{$description} ({$lang->native_name})";
			}
		}

		if ( ! empty( $new ) ) {
			register_nav_menus( $new );
		}
	}

	/** Frontend: zamień theme_location na {location}-{current_lang} jeśli ma przypisane menu */
	public function filter_nav_menu_args( array $args ): array {
		if ( is_admin() || empty( $args['theme_location'] ) ) {
			return $args;
		}

		$current = $this->language_manager->get_current_language();
		if ( ! $current ) {
			return $args;
		}

		$lang_location = $args['theme_location'] . '-' . $current->code;
		$locations     = get_nav_menu_locations();

		$base_menu_id = (int) ( $locations[ $args['theme_location'] ] ?? 0 );
		$lang_menu_id = (int) ( $locations[ $lang_location ] ?? 0 );

		// Przypisanie językowe honorujemy tylko wtedy, gdy wskazuje INNE menu niż
		// lokalizacja bazowa. Starsze wersje wtyczki zasiewały {location}-{lang}
		// identycznym ID co lokalizacja bazowa, co dawało to samo menu w każdym
		// języku i blokowało fallback poniżej.
		if ( $lang_menu_id && $lang_menu_id !== $base_menu_id ) {
			$args['theme_location'] = $lang_location;
			return $args;
		}

		// Brak (użytecznego) przypisania — jeśli menu z lokalizacji bazowej ma
		// tłumaczenie w bieżącym języku, użyj go bezpośrednio.
		if ( ! $base_menu_id ) {
			return $args;
		}

		$translated = ( new TaxonomyRelationManager() )->get_translation( $base_menu_id, $current->code );
		if ( $translated && wp_get_nav_menu_object( $translated ) ) {
			$args['menu'] = $translated;
		}

		return $args;
	}

	/**
	 * Przypisuje sklonowane menu do wariantów {location}-{lang} tych lokalizacji,
	 * w których osadzone jest menu źródłowe. Nie nadpisuje istniejących przypisań.
	 */
	public static function assign_menu_to_language_locations( int $source_menu_id, int $new_menu_id, string $lang ): void {
		$locations = get_nav_menu_locations();
		$updated   = false;

		foreach ( $locations as $slug => $assigned_menu_id ) {
			if ( (int) $assigned_menu_id !== $source_menu_id || preg_match( '/-[a-z]{2}$/', (string) $slug ) ) {
				continue;
			}

			$lang_location = "{$slug}-{$lang}";
			if ( ! empty( $locations[ $lang_location ] ) ) {
				continue;
			}

			$locations[ $lang_location ] = $new_menu_id;
			$updated                     = true;
		}

		if ( $updated ) {
			set_theme_mod( 'nav_menu_locations', $locations );
		}
	}

	/** Rejestruje lokalizacje menu dla jednego języka natychmiast (bez czekania na after_setup_theme) */
	public function register_single_language_locations( string $code ): void {
		$base = get_registered_nav_menus();
		$lang = $this->language_manager->get_languages()[ $code ] ?? null;
		if ( ! $lang ) {
			return;
		}
		$new = [];
		foreach ( $base as $slug => $description ) {
			if ( preg_match( '/-[a-z]{2}$/', $slug ) ) {
				continue;
			}
			$new["{$slug}-{$code}"] = "{$description} ({$lang->native_name})";
		}
		if ( ! empty( $new ) ) {
			register_nav_menus( $new );
		}
	}

	/** Rejestruje prywatny CPT przełącznika — automatycznie pojawia się w nav-menus.php */
	public function register_switcher_post_type(): void {
		register_post_type( 'taplang_switcher', [
			'label'             => __( 'Language switcher', 'taplang' ),
			'public'            => false,
			'show_ui'           => false,
			'show_in_nav_menus' => true,
			'query_var'         => false,
			'rewrite'           => false,
		] );
	}

	/** Tworzy wirtualny post przełącznika (jeden, trwały w opcjach) */
	public function ensure_switcher_post(): void {
		$post_id = (int) get_option( 'taplang_switcher_post_id' );
		if ( $post_id && get_post( $post_id ) ) {
			return;
		}

		$post_id = wp_insert_post( [
			'post_type'   => 'taplang_switcher',
			'post_title'  => __( 'Language switcher', 'taplang' ),
			'post_status' => 'publish',
			'post_name'   => 'taplang-switcher',
		] );

		if ( ! is_wp_error( $post_id ) ) {
			update_option( 'taplang_switcher_post_id', $post_id );
		}
	}

	/**
	 * Zamienia pozycję menu CPT taplang_switcher w prawdziwy element z dziećmi —
	 * po jednym dla każdego pozostałego języka — zanim motyw zwalcuje menu.
	 *
	 * Dzięki temu przełącznik przechodzi przez ten sam Walker_Nav_Menu (lub jego
	 * podklasę z motywu) co zwykłe pozycje z podmenu: dostaje ich klasy, markup
	 * strzałki/aria, i CSS dropdownu — zamiast własnego markupu, który nie pasował
	 * do wyglądu reszty menu.
	 *
	 * @param array<int|string,object> $items
	 * @return array<int|string,object>
	 */
	public function inject_switcher_children( array $items, object $args ): array {
		$languages = $this->language_manager->get_public_languages();
		$current   = $this->language_manager->get_current_language();

		if ( empty( $languages ) || ! $current ) {
			return $items;
		}

		$urls = $this->switcher->get_urls_for_current_request();

		foreach ( $items as $item ) {
			if ( $item->object !== 'taplang_switcher' ) {
				continue;
			}

			$item->title      = $this->switcher_label( $current->code, $current->native_name );
			$item->url        = '#';
			$item->classes    = array_merge( (array) $item->classes, [ 'menu-item-has-children', 'taplang-switcher-trigger' ] );

			$others = array_filter( $languages, static fn( string $code ) => $code !== $current->code, ARRAY_FILTER_USE_KEY );
			$i      = 0;
			foreach ( $others as $code => $language ) {
				$i++;
				$items[] = $this->build_menu_item(
					9000000 + ( (int) $item->ID * 1000 ) + $i,
					(int) $item->ID,
					$this->switcher_label( (string) $code, $language->native_name ),
					$urls[ $code ] ?? $this->url_router->get_home_url( $language ),
					$code
				);
			}
		}

		return $items;
	}

	/**
	 * Tytuł pozycji przełącznika wg ustawienia „Flagi" — dokładnie te same reguły co
	 * w szablonach shortcode'u. Walker_Nav_Menu przepuszcza tytuł przez filtr
	 * 'the_title', więc <img> przechodzi do wyjścia.
	 */
	private function switcher_label( string $code, string $native_name ): string {
		$mode = LanguageSwitcher::resolve_flag_mode();

		$text = match ( $mode ) {
			'flag'      => '',
			'flag_code' => strtoupper( $code ),
			default     => $native_name,
		};

		if ( 'none' === $mode ) {
			return $text;
		}

		return LanguageSwitcher::flag_img( $code ) . $text;
	}

	/** Tworzy obiekt pozycji menu zgodny z tym, czego oczekuje Walker_Nav_Menu */
	private function build_menu_item( int $id, int $parent_id, string $title, string $url, string $lang_code ): object {
		return (object) [
			'ID'                   => $id,
			'db_id'                => $id,
			'menu_item_parent'     => $parent_id,
			'object_id'            => $id,
			'object'               => 'taplang_switcher_lang',
			'type'                 => 'custom',
			'type_label'           => __( 'Language', 'taplang' ),
			'title'                => $title,
			'url'                  => $url,
			'target'               => '',
			'attr_title'           => '',
			'description'          => '',
			'classes'              => [ 'taplang-switcher-item' ],
			'xfn'                  => '',
			'current'              => false,
			'current_item_ancestor' => false,
			'current_item_parent'  => false,
			'menu_order'           => $id,
			'lang'                 => $lang_code,
		];
	}
}
