<?php

namespace TapLang\Admin;

use TapLang\Core\TranslationStatusMatrix;
use TapLang\Core\TranslationStatusService;
use TapLang\Permalinks\PermalinkBaseRegistry;
use TapLang\Permalinks\PermalinkBaseStore;

defined( 'ABSPATH' ) || exit;

/**
 * Strona startowa wtyczki: zbiorczy status tłumaczeń wszystkich treści objętych
 * TapLangiem — co jest gotowe, co zostało do przetłumaczenia i opublikowania,
 * a w których tłumaczeniach oryginał się zmienił.
 */
class OverviewPage {

	public const SLUG = 'taplang';

	private const PER_PAGE = 20;

	public function __construct( private readonly TranslationStatusService $status_service ) {}

	/**
	 * Link do Przeglądu z filtrami. Celowo `ptype`, a nie `post_type` — ten drugi
	 * wp-admin/admin.php interpretuje sam (ustawia $typenow i hook strony).
	 *
	 * @param array<string,string|int> $args view, lang, ptype, paged
	 */
	public static function url( array $args = [] ): string {
		$args = array_filter( $args, static fn( $value ): bool => '' !== $value && null !== $value );

		return add_query_arg( array_merge( [ 'page' => self::SLUG ], $args ), admin_url( 'admin.php' ) );
	}

	/** @return array<string,string> stan komórki => etykieta pigułki */
	public static function state_labels(): array {
		return [
			TranslationStatusMatrix::MISSING      => __( 'No translation', 'taplang' ),
			TranslationStatusMatrix::UNTRANSLATED => __( 'Not translated yet', 'taplang' ),
			TranslationStatusMatrix::OUTDATED     => __( 'Original changed', 'taplang' ),
			TranslationStatusMatrix::UNPUBLISHED  => __( 'To publish', 'taplang' ),
			TranslationStatusMatrix::DONE         => __( 'Done', 'taplang' ),
		];
	}

	/** @return array<string,string> widok listy => etykieta (kafelki, zakładki) */
	public static function view_labels(): array {
		return [
			TranslationStatusMatrix::VIEW_TODO      => __( 'To do', 'taplang' ),
			TranslationStatusMatrix::VIEW_TRANSLATE => __( 'To translate', 'taplang' ),
			TranslationStatusMatrix::OUTDATED       => __( 'Changed in original', 'taplang' ),
			TranslationStatusMatrix::UNPUBLISHED    => __( 'To publish', 'taplang' ),
			TranslationStatusMatrix::DONE           => __( 'Done', 'taplang' ),
		];
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$languages   = $this->status_service->get_target_languages();
		$post_types  = $this->status_service->get_post_types();
		$needs_setup = $this->status_service->needs_setup();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- wyłącznie odczyt filtrów widoku
		$view = sanitize_key( wp_unslash( $_GET['view'] ?? '' ) );
		if ( ! in_array( $view, TranslationStatusMatrix::VIEWS, true ) ) {
			$view = TranslationStatusMatrix::VIEW_TODO;
		}

		$lang = sanitize_key( wp_unslash( $_GET['lang'] ?? '' ) );
		if ( ! isset( $languages[ $lang ] ) ) {
			$lang = '';
		}

		$ptype = sanitize_key( wp_unslash( $_GET['ptype'] ?? '' ) );
		if ( ! isset( $post_types[ $ptype ] ) ) {
			$ptype = '';
		}

		$paged               = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$onboarding_complete = 'complete' === sanitize_key( wp_unslash( $_GET['onboarding'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$status = $this->status_service->get_status();
		$list   = TranslationStatusMatrix::items( $status['cells'], $view, $lang, $ptype, $paged, self::PER_PAGE );
		$items  = $this->status_service->decorate( $list['items'] );

		// Bazy adresów (Ustawienia → Bezpośrednie odnośniki) — poza macierzą wpisów.
		$permalink_bases  = PermalinkBaseRegistry::all();
		$permalink_values = PermalinkBaseStore::all();

		require TAPLANG_DIR . 'templates/admin/overview-page.php';
	}
}
