<?php

namespace TapLang\Frontend;

use TapLang\Core\FrontPageContext;
use TapLang\Core\Language;
use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;

defined( 'ABSPATH' ) || exit;

class UrlRouter {

	public function __construct( private readonly LanguageManager $language_manager ) {}

	/** URL strony głównej w danym języku, zgodny z wybraną strukturą URL */
	public function get_home_url( Language $language ): string {
		$default = (string) get_option( 'taplang_default_language', '' );
		if ( $language->code === $default ) {
			return $this->raw_home_url( '/' );
		}

		return $this->build_prefixed_url( $this->raw_home_url( '/' ), $language->url_slug );
	}

	/**
	 * home_url() z pominięciem filtra 'home_url' (patrz filter_home_url()) — potrzebne
	 * wszędzie tam, gdzie liczy się "czysta" baza bez prefiksu bieżącego języka, żeby
	 * uniknąć podwójnego prefiksowania albo zepsutego parsowania ścieżki.
	 */
	private function raw_home_url( string $path = '' ): string {
		$url = set_url_scheme( (string) get_option( 'home' ) );
		if ( '' !== $path ) {
			$url .= '/' . ltrim( $path, '/' );
		}

		return $url;
	}

	/**
	 * Dopisuje prefiks bieżącego (niedomyślnego) języka do "gołych" linków do strony
	 * głównej (home_url() / home_url('/')) — np. logo motywu, link "Strona główna"
	 * w menu zbudowany na home_url(), breadcrumbs. Bez tego kliknięcie takiego linku
	 * ląduje na URL-u bez markera języka i wykrywanie języka spada do domyślnego.
	 * Nie dotyka wywołań z niepustą ścieżką (np. home_url('wp-json/...') dla REST).
	 */
	public function filter_home_url( string $url, string $path, $orig_scheme, $blog_id = null ): string {
		if ( '' !== trim( $path, '/' ) || $blog_id ) {
			return $url;
		}

		if ( is_admin() || wp_doing_ajax() || wp_doing_cron()
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
		) {
			return $url;
		}

		$current = $this->language_manager->get_current_language();
		$default = $this->language_manager->get_default_language();

		if ( ! $current || ! $default || $current->code === $default->code ) {
			return $url;
		}

		return $this->build_prefixed_url( $url, $current->url_slug );
	}

	/** @param string[] $vars */
	public function add_query_vars( array $vars ): array {
		$vars[] = 'taplang_lang';
		return $vars;
	}

	/**
	 * Duplikuje wszystkie już wygenerowane reguły WP (posty, strony, kategorie, tagi,
	 * custom taxonomy, archiwa CPT...) z prefiksem językowym, dla każdego aktywnego
	 * nie-domyślnego języka. Dzięki temu przychodzące żądanie pod /en/... trafia
	 * dokładnie w te same query vary co jego odpowiednik bez prefiksu.
	 */
	public function register_rewrite_rules( \WP_Rewrite $wp_rewrite ): void {
		if ( 'directory' !== get_option( 'taplang_url_structure', 'directory' ) ) {
			return;
		}

		$default    = (string) get_option( 'taplang_default_language', '' );
		$new_rules  = [];

		foreach ( $this->language_manager->get_languages() as $code => $lang ) {
			if ( $code === $default ) {
				continue;
			}

			$slug = preg_quote( $lang->url_slug, '#' );

			// /en/ — strona główna wersji językowej
			$new_rules[ '^' . $slug . '/?$' ] = 'index.php?taplang_lang=' . rawurlencode( $code );

			// Zduplikuj każdą istniejącą regułę WP z prefiksem językowym.
			foreach ( $wp_rewrite->rules as $pattern => $query ) {
				$prefixed_pattern             = '^' . $slug . '/' . ltrim( $pattern, '^' );
				$new_rules[ $prefixed_pattern ] = $query . '&taplang_lang=' . rawurlencode( $code );
			}
		}

		$wp_rewrite->rules = $new_rules + $wp_rewrite->rules;
	}

	/**
	 * Fallback dla URL-i bez własnej reguły rewrite (np. gdy reguły nie zostały jeszcze
	 * odświeżone po zmianie ustawień). Rozpoznaje wyłącznie pojedyncze posty/strony po slug-u.
	 */
	public function fix_language_route( array $query_vars ): array {
		$lang_code = $query_vars['taplang_lang'] ?? '';

		if ( ! $lang_code ) {
			// Bez query var w ogóle znaczy, że dla tego URL-a nie ma (jeszcze) własnej
			// reguły rewrite — np. reguły nie zdążyły się przebudować po dodaniu języka.
			// Zamiast poddać się od razu, sprawdzamy sam URL: jeśli zaczyna się od znanego
			// prefiksu językowego, WP i tak zwykle błędnie coś dopasował (np. pagename
			// złożone z całej ścieżki razem z prefiksem) — te zgadywanki trzeba odrzucić.
			$lang_code = $this->detect_language_prefix_from_uri();
			if ( ! $lang_code ) {
				return $query_vars;
			}

			// WP mogło mimo to poprawnie rozpoznać sam wpis/stronę/załącznik — np.
			// permastruktura z segmentem przed postname (%category%/%postname%/)
			// trafiła w regułę RDZENIA bez prefiksu, bo /en/ zostało po drodze
			// wchłonięte jako część ścieżki instalacji przez filtr home_url()
			// (WP::parse_request() przycina je z REQUEST_URI, zanim dopasuje
			// jakąkolwiek regułę). post_name jest unikalny per język (tłumaczenie
			// ma inny slug niż oryginał), więc taki wynik jest już poprawny —
			// kasowanie go niżej i zgadywanie z całej ścieżki tylko by go zepsuło
			// (np. zamieniając pojedynczy wpis w archiwum jego kategorii).
			if ( ! empty( $query_vars['pagename'] ) || ! empty( $query_vars['name'] )
				|| ! empty( $query_vars['p'] ) || ! empty( $query_vars['page_id'] )
				|| ! empty( $query_vars['attachment'] ) ) {
				return $query_vars;
			}

			foreach ( [ 'pagename', 'name', 'p', 'page_id', 'attachment', 'error' ] as $key ) {
				unset( $query_vars[ $key ] );
			}
		} elseif ( ! empty( $query_vars['pagename'] ) || ! empty( $query_vars['name'] )
			|| ! empty( $query_vars['p'] ) || ! empty( $query_vars['page_id'] )
			|| ! empty( $query_vars['attachment'] ) ) {
			return $query_vars;
		}

		$language = $this->language_manager->get_language( $lang_code );
		if ( ! $language ) {
			return $query_vars;
		}

		$relative = $this->get_relative_request_path();
		$prefix   = $language->url_slug . '/';

		if ( ! str_starts_with( $relative, $prefix ) ) {
			return $query_vars;
		}

		$post_path = rtrim( substr( $relative, strlen( $prefix ) ), '/' );
		if ( ! $post_path ) {
			// /en/ — sam prefiks językowy, bez dalszej ścieżki: to strona główna tego
			// języka. WP rozpoznaje statyczną stronę główną wyłącznie wtedy, gdy
			// zapytanie nie ma NIC poza preview/page/paged/cpage (class-wp-query.php),
			// więc bez ustawienia page_id tutaj żądanie trafiało w listę wpisów (blog)
			// zamiast w front-page.php.
			return $this->resolve_front_page_query_vars( $query_vars, $lang_code );
		}

		$posts = get_posts( [
			'name'           => $post_path,
			'post_status'    => [ 'publish', 'draft', 'pending', 'private', 'future' ],
			'post_type'      => 'any',
			'posts_per_page' => 1,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- post_name (indeks) zawęża do kilku wierszy, meta wybiera wersję językową
			'meta_query'     => [ [
				'key'   => '_taplang_language_code',
				'value' => $lang_code,
			] ],
		] );

		if ( ! empty( $posts ) ) {
			$post = $posts[0];
			if ( 'page' === $post->post_type ) {
				$query_vars['page_id'] = $post->ID;
			} else {
				$query_vars['p']         = $post->ID;
				$query_vars['post_type'] = $post->post_type;
			}
			unset( $query_vars['error'] );
		}

		return $query_vars;
	}

	private function get_relative_request_path(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';
		$path      = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		$home_path = (string) ( wp_parse_url( $this->raw_home_url(), PHP_URL_PATH ) ?: '' );

		return ltrim( substr( $path, strlen( $home_path ) ), '/' );
	}

	private function detect_language_prefix_from_uri(): ?string {
		$relative = $this->get_relative_request_path();
		$slug     = explode( '/', $relative )[0] ?? '';

		if ( ! $slug ) {
			return null;
		}

		return $this->language_manager->get_language_by_slug( $slug )?->code;
	}

	/**
	 * /<slug>/ (sam prefiks językowy, bez ścieżki) — jeśli witryna ma ustawioną
	 * statyczną stronę główną, wskaż query'ego jej tłumaczenie w $lang_code
	 * (fallback: oryginał, gdy tłumaczenia jeszcze nie ma — lepiej pokazać PL
	 * niż wylądować na liście wpisów).
	 */
	private function resolve_front_page_query_vars( array $query_vars, string $lang_code ): array {
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			return $query_vars;
		}

		$front_id = (int) get_option( 'page_on_front' );
		if ( ! $front_id ) {
			return $query_vars;
		}

		$translations = ( new PostRelationManager() )->get_all_translations( $front_id );
		$target_id    = $translations[ $lang_code ] ?? $front_id;

		$query_vars['page_id'] = $target_id;
		unset( $query_vars['error'] );

		return $query_vars;
	}

	public function modify_permalink( string $url, $post ): string {
		static $processing = false;
		if ( $processing ) {
			return $url;
		}

		$post_id = $post instanceof \WP_Post ? $post->ID : (int) $post;
		if ( ! $post_id ) {
			return $url;
		}

		$lang_code = (string) get_post_meta( $post_id, '_taplang_language_code', true );
		if ( ! $lang_code ) {
			return $url;
		}

		$default_lang = (string) get_option( 'taplang_default_language', '' );
		if ( $lang_code === $default_lang ) {
			return $url; // Język domyślny — czyste URL bez prefiksu
		}

		$language = $this->language_manager->get_language( $lang_code );
		if ( ! $language ) {
			return $url;
		}

		// Strona główna języka ma jeden adres: /en/. Rdzeń daje tu albo home_url( '/' ), który na
		// froncie ma już prefiks (drugi dawał canonical /en/en/), albo link ze sluga, gdy
		// page_on_front wskazuje oryginał (mapa witryny, menu) — a ten kończy się 301 na /en/.
		if ( 'page' === get_option( 'show_on_front' )
			&& null !== FrontPageContext::resolve_front_page_id_for_post( $post_id )
		) {
			return $this->get_home_url( $language );
		}

		$processing = true;
		$result     = $this->build_prefixed_url( $url, $language->url_slug );
		$processing = false;

		return $result;
	}

	/**
	 * Filtruje permalink termu (kategoria, tag, custom taxonomy) — dodaje prefiks
	 * językowy wg wybranej struktury URL. Wywoływany przez term_link.
	 */
	public function modify_term_link( string $url, \WP_Term $term, string $taxonomy ): string {
		static $processing = false;
		if ( $processing ) {
			return $url;
		}

		$lang_code = (string) get_term_meta( $term->term_id, '_taplang_language_code', true );
		if ( ! $lang_code ) {
			return $url;
		}

		$default_lang = (string) get_option( 'taplang_default_language', '' );
		if ( $lang_code === $default_lang ) {
			return $url; // Język domyślny — czyste URL bez prefiksu
		}

		$language = $this->language_manager->get_language( $lang_code );
		if ( ! $language ) {
			return $url;
		}

		$processing = true;
		$result     = $this->build_prefixed_url( $url, $language->url_slug );
		$processing = false;

		return $result;
	}

	/**
	 * WP_Query rozpoznaje tłumaczenie strony głównej jako "prawdziwą" stronę główną
	 * dzięki FrontPageContext (filtruje page_on_front na czas żądania) — ale to samo
	 * sprawia, że rdzeniowy redirect_canonical() (wp-includes/canonical.php) widzi
	 * is_page() && queried_object_id === page_on_front i przekierowuje 301 na goły
	 * home_url('/'), gubiąc prefiks językowy. Naprawiamy to jedynym oficjalnie
	 * wspieranym sposobem — filtrem 'redirect_canonical'.
	 *
	 * Rdzeń dokleja do celu parametry żądania (?fbclid=…, ?utm_…), więc porównujemy
	 * adres bez nich, a w wyniku je zachowujemy.
	 */
	public function fix_front_page_canonical( $redirect_url, string $requested_url ) {
		if ( ! $redirect_url || ! is_page() || ! is_front_page() ) {
			return $redirect_url;
		}

		$current_lang = $this->language_manager->get_current_language();
		$default_lang = $this->language_manager->get_default_language();

		if ( ! $current_lang || ! $default_lang || $current_lang->code === $default_lang->code ) {
			return $redirect_url;
		}

		$target = explode( '?', $redirect_url, 2 )[0];
		if ( untrailingslashit( $target ) !== untrailingslashit( $this->raw_home_url( '/' ) ) ) {
			return $redirect_url;
		}

		return $this->build_prefixed_url( $redirect_url, $current_lang->url_slug );
	}

	/** Odmiana adresu $url z prefiksem/parametrem/subdomeną języka $slug, wg wybranej struktury URL. */
	public function build_prefixed_url( string $url, string $slug ): string {
		$url_structure = (string) get_option( 'taplang_url_structure', 'directory' );

		switch ( $url_structure ) {
			case 'directory':
				$parsed = wp_parse_url( $url );
				$path   = $parsed['path'] ?? '/';
				$query  = isset( $parsed['query'] ) ? '?' . $parsed['query'] : '';
				$frag   = isset( $parsed['fragment'] ) ? '#' . $parsed['fragment'] : '';

				// Instalacja w podkatalogu (example.com/sklep/): prefiks języka idzie ZA ścieżką
				// instalacji — /sklep/en/…, nie /en/sklep/… (tego WordPress nie rozpozna).
				$home_path = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
				if ( '' !== $home_path && ( $path === $home_path || str_starts_with( $path, $home_path . '/' ) ) ) {
					$new_path = $home_path . '/' . $slug . '/' . ltrim( substr( $path, strlen( $home_path ) ), '/' );
				} else {
					$new_path = '/' . $slug . '/' . ltrim( $path, '/' );
				}

				// Względny URL (home_url( '/', 'relative' ) — np. endpoint wc-ajax WooCommerce)
				// zostaje względny; doklejenie schematu bez hosta dawało „https:///en/”.
				if ( empty( $parsed['host'] ) ) {
					return $new_path . $query . $frag;
				}

				$scheme = ( $parsed['scheme'] ?? 'https' ) . '://';
				$port   = isset( $parsed['port'] ) ? ':' . $parsed['port'] : '';
				return $scheme . $parsed['host'] . $port . $new_path . $query . $frag;

			case 'parameter':
				return add_query_arg( 'lang', $slug, $url );

			case 'subdomain':
				$parsed = wp_parse_url( $url );
				$host   = $parsed['host'] ?? '';
				// Względny URL i tak rozwiąże się względem subdomeny języka, na której jesteśmy.
				if ( '' === $host ) {
					return $url;
				}
				return str_replace( '://' . $host, '://' . $slug . '.' . $host, $url );

			default:
				return $url;
		}
	}
}
