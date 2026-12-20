<?php

namespace TapLang\Admin;

use TapLang\Core\LanguageManager;
use TapLang\Database\StringsTable;
use TapLang\Strings\OptionStrings;
use TapLang\Strings\StringAutoTranslator;
use TapLang\Strings\StringScanner;
use TapLang\Translation\UsageTracker;

defined( 'ABSPATH' ) || exit;

/**
 * Panel „Tłumaczenia stringów" — lista tekstów wykrytych w motywie i pola tłumaczeń
 * per język, z tłumaczeniem automatycznym przez ten sam provider co treść.
 */
class StringsPage {

	private const PER_PAGE = 50;

	public function __construct( private readonly LanguageManager $language_manager ) {}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$languages = $this->language_manager->get_languages();
		$default   = (string) get_option( 'taplang_default_language', '' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filtry listy, tylko odczyt
		$target = sanitize_key( wp_unslash( $_GET['lang'] ?? '' ) );
		if ( ! isset( $languages[ $target ] ) || $target === $default ) {
			$target = (string) array_key_first( array_diff_key( $languages, [ $default => null ] ) );
		}

		$group             = sanitize_text_field( wp_unslash( $_GET['group'] ?? '' ) );
		$search            = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$only_untranslated = ! empty( $_GET['untranslated'] );
		$page_number       = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) );
		// phpcs:enable

		$result = $target
			? StringsTable::search(
				$target,
				[
					'group'             => $group,
					'search'            => $search,
					'only_untranslated' => $only_untranslated,
					'per_page'          => self::PER_PAGE,
					'page'              => $page_number,
				]
			)
			: [
				'items' => [],
				'total' => 0,
			];

		$items       = $result['items'];
		$total       = $result['total'];
		$total_pages = (int) ceil( $total / self::PER_PAGE );
		$groups      = StringsTable::get_groups();
		$counts      = $target ? StringsTable::counts( $target ) : [
			'total'      => 0,
			'translated' => 0,
		];
		$per_page    = self::PER_PAGE;
		$option_keys = OptionStrings::get_keys();

		require TAPLANG_DIR . 'templates/admin/strings-page.php';
	}

	/** Skan motywu — uruchamiany przyciskiem, wraca na listę z komunikatem. */
	public function handle_scan(): void {
		check_admin_referer( 'taplang_scan_strings' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'taplang' ) );
		}

		$stats = ( new StringScanner() )->scan_theme();

		wp_safe_redirect(
			add_query_arg(
				[
					'page'    => 'taplang-strings',
					'scanned' => (int) $stats['found'],
					'lang'    => sanitize_key( wp_unslash( $_POST['lang'] ?? '' ) ),
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handle_add_option_key(): void {
		check_admin_referer( 'taplang_option_keys' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'taplang' ) );
		}

		$key       = sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) );
		$collected = 0;

		if ( '' !== $key ) {
			// Dodanie klucza samo w sobie nic nie pokazuje na liście — wciągamy wartości
			// od razu, żeby admin nie musiał pamiętać o osobnym "Load option values".
			OptionStrings::add_key( $key );
			$collected = OptionStrings::collect_all();
		}

		$this->redirect_to_list( sanitize_key( wp_unslash( $_POST['lang'] ?? '' ) ), [ 'collected' => $collected ] );
	}

	public function handle_remove_option_key(): void {
		check_admin_referer( 'taplang_option_keys' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'taplang' ) );
		}

		$key = sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) );
		if ( '' !== $key ) {
			OptionStrings::remove_key( $key );
		}

		$this->redirect_to_list( sanitize_key( wp_unslash( $_GET['lang'] ?? '' ) ) );
	}

	/** Wciąga bieżące wartości wskazanych opcji na listę stringów. */
	public function handle_collect_options(): void {
		check_admin_referer( 'taplang_collect_options' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'taplang' ) );
		}

		$collected = OptionStrings::collect_all();

		$this->redirect_to_list( sanitize_key( wp_unslash( $_POST['lang'] ?? '' ) ), [ 'collected' => $collected ] );
	}

	/** AJAX: podpowiadanie nazw opcji w formularzu dodawania klucza. */
	public function handle_ajax_search_options(): void {
		check_ajax_referer( 'taplang_strings', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		$term = sanitize_text_field( wp_unslash( $_POST['term'] ?? '' ) );

		wp_send_json_success( [ 'names' => OptionStrings::search_option_names( $term ) ] );
	}

	/** @param array<string,int|string> $extra */
	private function redirect_to_list( string $lang, array $extra = [] ): void {
		wp_safe_redirect(
			add_query_arg(
				array_merge(
					[
						'page' => 'taplang-strings',
						'lang' => $lang,
					],
					$extra
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** Zapis całej strony tłumaczeń jednym POST-em. */
	public function handle_save(): void {
		check_admin_referer( 'taplang_save_strings' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'taplang' ) );
		}

		$lang = sanitize_key( wp_unslash( $_POST['lang'] ?? '' ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitizacja per element niżej (kses w pętli)
		$translations = wp_unslash( (array) ( $_POST['translations'] ?? [] ) );
		$saved        = 0;
		$rejected     = 0;

		foreach ( $translations as $hash => $value ) {
			$hash = sanitize_key( (string) $hash );
			if ( ! preg_match( '/^[a-f0-9]{32}$/', $hash ) ) {
				continue;
			}

			// $translations już przeszło wp_unslash() wyżej — kolejne wywołanie na
			// pojedynczej wartości gubiłoby ukośniki wpisane w tłumaczeniu.
			$value  = trim( (string) $value );
			$string = StringsTable::get_string( $hash );

			if ( null === $string ) {
				continue;
			}

			if ( '' === $value ) {
				StringsTable::delete_translation( $hash, $lang );
				continue;
			}

			// Tłumaczenie z założenia może nieść znaczniki HTML (np. <strong> w tekście
			// motywu) — sanitize_text_field() by je zepsuł. Bez unfiltered_html tniemy
			// przez wp_kses_post(), tak jak WordPress robi to z treścią postów.
			if ( ! current_user_can( 'unfiltered_html' ) ) {
				$value = wp_kses_post( $value );
			}

			// Tłumaczenie z uszkodzonym placeholderem wywali sprintf() w motywie —
			// lepiej je odrzucić z komunikatem niż zapisać i zepsuć front.
			if ( ! \TapLang\Strings\PlaceholderGuard::is_valid( (string) $string['source_text'], $value ) ) {
				++$rejected;
				continue;
			}

			StringsTable::upsert_translation( $hash, $lang, $value, 'manual' );
			++$saved;
		}

		wp_safe_redirect(
			add_query_arg(
				array_filter(
					[
						'page'     => 'taplang-strings',
						'lang'     => $lang,
						'saved'    => $saved,
						'rejected' => $rejected ?: null,
						'paged'    => absint( wp_unslash( $_POST['paged'] ?? 1 ) ),
					]
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** AJAX: tłumaczenie jednego stringu (przycisk przy wierszu). */
	public function handle_ajax_translate(): void {
		check_ajax_referer( 'taplang_strings', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		$hash = sanitize_key( wp_unslash( $_POST['hash'] ?? '' ) );
		$lang = sanitize_key( wp_unslash( $_POST['lang'] ?? '' ) );

		$result = ( new StringAutoTranslator() )->translate_hash( $hash, $lang );

		if ( ! $result['ok'] ) {
			wp_send_json_error( [ 'message' => $result['message'] ] );
		}

		wp_send_json_success(
			[
				'hash'       => $hash,
				'translated' => $result['translated'],
			]
		);
	}

	/**
	 * AJAX: tłumaczenie partii stringów. JS woła to w pętli po 10 hashy,
	 * żeby pasek postępu ruszał i żeby jedno zapytanie nie wisiało minutami.
	 */
	public function handle_ajax_translate_batch(): void {
		check_ajax_referer( 'taplang_strings', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'taplang' ) ] );
		}

		$lang   = sanitize_key( wp_unslash( $_POST['lang'] ?? '' ) );
		$hashes = array_map( 'sanitize_key', wp_unslash( (array) ( $_POST['hashes'] ?? [] ) ) );

		$translator = new StringAutoTranslator();
		$done       = [];
		$failed     = [];

		foreach ( $hashes as $hash ) {
			$result = $translator->translate_hash( $hash, $lang );

			if ( $result['ok'] ) {
				$done[ $hash ] = $result['translated'];
			} else {
				$failed[ $hash ] = $result['message'];
			}
		}

		wp_send_json_success(
			[
				'done'       => $done,
				'failed'     => $failed,
				'usageToday' => UsageTracker::get_usage(),
				'usageLimit' => UsageTracker::get_limit(),
			]
		);
	}
}
